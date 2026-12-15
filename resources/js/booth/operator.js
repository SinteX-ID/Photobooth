/**
 * Operator mode: a hidden long-press on the welcome brandmark opens a PIN pad.
 * A correct PIN returns a 30 minute token that lets the operator start sessions
 * without a voucher and exposes a small maintenance menu.
 */

import {
  setAccessToken,
  getAccessToken,
  accessExpiry,
  clearAccessToken,
} from './state.js';
import { postJson, errorMessage } from './api.js';
import { listCameras } from './camera.js';
import { pendingUploadCount } from './upload.js';

const LONG_PRESS_MS = 1500;
const PIN_MIN = 4;
const PIN_MAX = 8;

function openDialog(dialog) {
  if (!dialog) return;
  if (typeof dialog.showModal === 'function') {
    if (!dialog.open) dialog.showModal();
  } else {
    dialog.setAttribute('open', '');
  }
}

function closeDialog(dialog) {
  if (!dialog) return;
  if (typeof dialog.close === 'function' && dialog.open) dialog.close();
  else dialog.removeAttribute('open');
}

function createKey(label, onPress, extraClass = '') {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = `operator-key ${extraClass}`.trim();
  button.textContent = label;
  button.addEventListener('click', onPress);
  return button;
}

export function initOperatorMode({ session, onStartSession, onRestartSession, onLocked } = {}) {
  const trigger = document.querySelector('[data-operator-trigger]');
  const pinDialog = document.querySelector('[data-operator-pin-dialog]');
  const menu = document.querySelector('[data-operator-menu]');

  if (!trigger || !pinDialog || !menu) {
    return { refresh() {} };
  }

  const pinDisplay = pinDialog.querySelector('[data-operator-pin-display]');
  const pinMessage = pinDialog.querySelector('[data-operator-message]');
  const pinKeypad = pinDialog.querySelector('[data-operator-keypad]');
  const pinSubmit = pinDialog.querySelector('[data-operator-pin-submit]');
  const pinCancel = pinDialog.querySelector('[data-operator-pin-cancel]');

  const status = menu.querySelector('[data-operator-status]');
  const pending = menu.querySelector('[data-operator-pending]');
  const cameraSelect = menu.querySelector('[data-operator-camera]');
  const closeMenu = menu.querySelector('[data-operator-close]');
  const lockButton = menu.querySelector('[data-operator-lock]');

  let pin = '';
  let busy = false;
  let pressTimer = null;

  function setPinMessage(text, tone = 'error') {
    if (!pinMessage) return;
    pinMessage.hidden = !text;
    pinMessage.textContent = text || '';
    pinMessage.dataset.state = tone;
  }

  function renderPin() {
    if (pinDisplay) {
      pinDisplay.textContent = pin === '' ? '' : '•'.repeat(pin.length);
      pinDisplay.dataset.filled = String(pin.length);
    }
    if (pinSubmit) pinSubmit.disabled = busy || pin.length < PIN_MIN;
  }

  function appendPin(digit) {
    if (busy || pin.length >= PIN_MAX) return;
    pin += digit;
    setPinMessage('');
    renderPin();
  }

  function backspacePin() {
    if (busy) return;
    pin = pin.slice(0, -1);
    setPinMessage('');
    renderPin();
  }

  function resetPin() {
    pin = '';
    setPinMessage('');
    renderPin();
  }

  function openPinDialog() {
    resetPin();
    openDialog(pinDialog);
  }

  async function verifyPin() {
    if (busy || pin.length < PIN_MIN) return;

    busy = true;
    setPinMessage('Memeriksa PIN...', 'info');
    renderPin();

    const { response, json, error } = await postJson('/api/v1/operator/verify', { pin });

    busy = false;

    if (error || !response) {
      setPinMessage('Koneksi ke server gagal. Coba lagi.');
      renderPin();
      return;
    }

    if (response.ok && json?.ok === true && json.data?.token) {
      setAccessToken('operator', json.data.token, json.data.expires_in);
      closeDialog(pinDialog);
      resetPin();
      openMenu();
      return;
    }

    const text = response.status === 429
      ? 'Terlalu banyak percobaan. Tunggu satu menit lalu coba lagi.'
      : errorMessage(json, 'pin') || 'PIN salah. Coba lagi.';

    setPinMessage(text);
    pin = '';
    renderPin();
  }

  async function refreshCameraList() {
    if (!cameraSelect) return;

    try {
      const cameras = await listCameras();
      const current = session?.getCameraDeviceId?.() || cameraSelect.value || '';

      cameraSelect.innerHTML = '';
      const auto = document.createElement('option');
      auto.value = '';
      auto.textContent = cameras.length ? 'Kamera otomatis' : 'Tidak ada kamera terdeteksi';
      cameraSelect.appendChild(auto);

      cameras.forEach((camera, index) => {
        const option = document.createElement('option');
        option.value = camera.deviceId;
        option.textContent = camera.label || `Kamera ${index + 1}`;
        cameraSelect.appendChild(option);
      });

      cameraSelect.value = current && Array.from(cameraSelect.options).some((o) => o.value === current)
        ? current
        : '';
    } catch {
      // Labels need camera permission; the select stays on "otomatis".
    }
  }

  function openMenu() {
    const expiry = accessExpiry('operator');
    if (status) {
      status.textContent = expiry
        ? `Mode operator aktif sampai ${expiry.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}.`
        : 'Mode operator aktif.';
    }
    if (pending) pending.textContent = String(pendingUploadCount());
    refreshCameraList();
    openDialog(menu);
  }

  // Long press: pointer events cover mouse and touch, keydown covers keyboards.
  function startPress(event) {
    if (event?.type === 'keydown' && event.repeat) return;
    if (event?.type === 'pointerdown' && event.button !== 0) return;

    clearTimeout(pressTimer);
    pressTimer = setTimeout(() => {
      pressTimer = null;
      if (getAccessToken('operator')) openMenu();
      else openPinDialog();
    }, LONG_PRESS_MS);
  }

  function cancelPress() {
    if (pressTimer) {
      clearTimeout(pressTimer);
      pressTimer = null;
    }
  }

  trigger.addEventListener('pointerdown', startPress);
  ['pointerup', 'pointerleave', 'pointercancel'].forEach((type) => {
    trigger.addEventListener(type, cancelPress);
  });
  trigger.addEventListener('keydown', startPress);
  trigger.addEventListener('keyup', cancelPress);
  trigger.addEventListener('contextmenu', (event) => event.preventDefault());

  [1, 2, 3, 4, 5, 6, 7, 8, 9].forEach((digit) => {
    pinKeypad?.appendChild(createKey(String(digit), () => appendPin(String(digit))));
  });
  pinKeypad?.appendChild(createKey('⌫', backspacePin, 'operator-key-action'));
  pinKeypad?.appendChild(createKey('0', () => appendPin('0')));
  pinKeypad?.appendChild(createKey('C', resetPin, 'operator-key-action'));

  pinSubmit?.addEventListener('click', verifyPin);
  pinCancel?.addEventListener('click', () => closeDialog(pinDialog));

  menu.querySelectorAll('[data-operator-action]').forEach((button) => {
    button.addEventListener('click', () => {
      const action = button.getAttribute('data-operator-action');

      if (action === 'start') {
        closeDialog(menu);
        if (typeof onStartSession === 'function') onStartSession();
        return;
      }

      if (action === 'restart') {
        if (!window.confirm('Mulai ulang sesi? Foto dan video yang belum tersimpan akan dibuang.')) return;
        const done = typeof onRestartSession === 'function' ? onRestartSession() : true;
        if (done !== false) closeDialog(menu);
        return;
      }

      if (action === 'refresh-pending' && pending) {
        pending.textContent = String(pendingUploadCount());
      }
    });
  });

  cameraSelect?.addEventListener('change', () => {
    session?.setCamera?.(cameraSelect.value);
  });

  lockButton?.addEventListener('click', () => {
    clearAccessToken('operator');
    closeDialog(menu);
    if (typeof onLocked === 'function') onLocked();
  });

  closeMenu?.addEventListener('click', () => closeDialog(menu));

  // Clicking the backdrop closes the menu (same pattern as the video modal).
  menu.addEventListener('click', (event) => {
    if (event.target === menu) closeDialog(menu);
  });

  pinDialog.addEventListener('click', (event) => {
    if (event.target === pinDialog) closeDialog(pinDialog);
  });

  renderPin();

  return { openPinDialog, openMenu, refresh: openMenu };
}
