/**
 * Voucher gate for the welcome screen.
 *
 * When "require_voucher" is on, the decorative strips are replaced by an
 * on-screen keypad. Redeeming a code reserves it on the server and stores a
 * short-lived token in memory; the upload endpoint requires that token, so the
 * code cannot be shared or reused.
 */

import { state, setAccessToken, getAccessToken } from './state.js';
import { postJson, errorMessage } from './api.js';

const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const CODE_LENGTH = 8;

function isSettingOn(value) {
  return value === true || value === 1 || value === '1' || value === 'true';
}

export function boothRequiresVoucher() {
  return isSettingOn(state.settings.require_voucher);
}

function normalize(value) {
  return String(value || '')
    .toUpperCase()
    .split('')
    .filter((char) => ALPHABET.includes(char))
    .slice(0, CODE_LENGTH)
    .join('');
}

function createKey(label, onPress, extraClass = '') {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = `voucher-key ${extraClass}`.trim();
  button.textContent = label;
  button.addEventListener('click', onPress);
  return button;
}

export function initVoucherGate({ onUnlocked } = {}) {
  const card = document.querySelector('[data-voucher-card]');
  const strips = document.querySelector('[data-welcome-strips]');
  const display = document.querySelector('[data-voucher-display]');
  const keypad = document.querySelector('[data-voucher-keypad]');
  const message = document.querySelector('[data-voucher-message]');
  const submit = document.querySelector('[data-voucher-submit]');
  const clear = document.querySelector('[data-voucher-clear]');

  if (!card || !display || !keypad || !submit) {
    return { refresh() {}, showHint() {} };
  }

  let code = normalize(state.voucherCode);
  let busy = false;

  const slots = Array.from({ length: CODE_LENGTH }, () => {
    const slot = document.createElement('span');
    slot.className = 'voucher-slot';
    return slot;
  });
  display.replaceChildren(...slots);

  function setMessage(text, tone = 'error') {
    if (!message) return;
    message.hidden = !text;
    message.textContent = text || '';
    message.dataset.state = tone;
  }

  function render() {
    slots.forEach((slot, index) => {
      const char = code[index] || '';
      slot.textContent = char || '·';
      slot.classList.toggle('is-filled', char !== '');
    });

    submit.disabled = busy || code.length !== CODE_LENGTH;
    if (clear) clear.disabled = busy || code.length === 0;
  }

  function press(char) {
    if (busy || code.length >= CODE_LENGTH) return;
    code += char;
    setMessage('');
    render();
  }

  function backspace() {
    if (busy) return;
    code = code.slice(0, -1);
    setMessage('');
    render();
  }

  function reset() {
    if (busy) return;
    code = '';
    setMessage('');
    render();
  }

  async function redeem() {
    if (busy || code.length !== CODE_LENGTH) return;

    busy = true;
    setMessage('Memeriksa kode...', 'info');
    render();

    const { response, json, error } = await postJson('/api/v1/vouchers/redeem', { code });

    busy = false;

    if (error || !response) {
      setMessage('Koneksi ke server gagal. Coba lagi.', 'error');
      render();
      return;
    }

    if (response.ok && json?.ok === true && json.data?.token) {
      setAccessToken('voucher', json.data.token, json.data.expires_in);
      // The raw code is reserved now; keep the upload on the token path only.
      state.voucherCode = '';
      setMessage('Kode diterima.', 'success');
      code = '';
      render();
      if (typeof onUnlocked === 'function') onUnlocked(json.data);
      return;
    }

    const text = response.status === 429
      ? 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.'
      : errorMessage(json, 'code') || 'Kode voucher tidak valid.';

    setMessage(text, 'error');
    code = '';
    render();
  }

  ALPHABET.split('').forEach((char) => {
    keypad.appendChild(createKey(char, () => press(char)));
  });
  keypad.appendChild(createKey('⌫', backspace, 'voucher-key-action voucher-key-wide'));
  keypad.appendChild(createKey('Hapus', reset, 'voucher-key-action voucher-key-wide'));

  submit.addEventListener('click', redeem);
  clear?.addEventListener('click', reset);

  card.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.repeat) {
      event.preventDefault();
      redeem();
    }
  });

  /**
   * Show the keypad only while it is needed: vouchers on and no operator token.
   * With vouchers off (or an operator unlocked) the normal welcome returns.
   */
  function refresh() {
    const required = boothRequiresVoucher() && !getAccessToken('operator');
    card.hidden = !required;
    if (strips) strips.hidden = required;

    if (!required && code !== '') {
      code = '';
    }

    setMessage('');
    render();
  }

  /** Explain why "Mulai" did nothing (e.g. tapped before redeeming). */
  function showHint(text) {
    refresh();
    setMessage(text, 'error');
  }

  render();

  return { refresh, showHint };
}
