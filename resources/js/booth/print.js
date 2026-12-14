/**
 * 4x6 printing for screen 5.
 *
 * The composed canvas becomes an <img> inside `.print-root`, which is the only
 * element CSS lets reach the printer (see the `@media print` block in
 * resources/css/app.css). Every copy is its own 4x6 page, so a single
 * `window.print()` call sends N sheets to the kiosk printer - Chrome's
 * `--kiosk-printing` mode prints them without opening a dialog.
 *
 * `print_two_up` only applies to single-strip frames: the strip is duplicated
 * side by side into a full 4x6 sheet. Mode 4 frames already compose twin
 * strips on one sheet, so they are printed as-is.
 */

import { resolveLayout } from './compose.js';
import { state } from './state.js';

export const MAX_PRINT_COPIES = 4;

const PRINT_TIMEOUT_MS = 30000;

let afterPrintHandler = null;
let cleanupTimer = null;

function isOn(value) {
  return value === true || value === 1 || value === '1' || value === 'true';
}

export function clampCopies(copies) {
  return Math.min(MAX_PRINT_COPIES, Math.max(1, Math.round(Number(copies)) || 1));
}

/**
 * Single strip = every slot in one column, or a composed canvas that is
 * already strip-shaped (narrower than 3:4).
 */
export function isSingleStripFrame(frame) {
  if (!frame) return false;

  const { canvas, slots } = resolveLayout(frame);
  const columns = new Set(slots.map((slot) => Math.round(slot.x)));

  return columns.size <= 1 || canvas.width / canvas.height <= 0.75;
}

export function isTwoUp(frame = state.frame) {
  return isOn(state.settings?.print_two_up) && isSingleStripFrame(frame);
}

/**
 * Part of the composed canvas that holds the actual strip.
 * A properly designed single-strip frame composes at 2x6 in (e.g. 600x1800),
 * so the whole canvas is the strip. A single-column frame still composed at
 * 4x6 keeps the strip in the left half of the sheet.
 */
function stripRegion(canvas, frame) {
  if (canvas.width / canvas.height <= 0.75) {
    return { x: 0, y: 0, width: canvas.width, height: canvas.height };
  }

  const { slots } = resolveLayout(frame);
  const columns = new Set(slots.map((slot) => Math.round(slot.x)));
  if (columns.size > 1) return null;

  return { x: 0, y: 0, width: Math.round(canvas.width / 2), height: canvas.height };
}

/** Duplicate the strip side by side when print_two_up applies; otherwise keep the sheet. */
export function buildPrintSheet(canvas, { frame = state.frame } = {}) {
  if (!canvas || !isTwoUp(frame)) return canvas;

  const region = stripRegion(canvas, frame);
  if (!region) return canvas;

  const stripWidth = Math.max(1, Math.round(region.width));
  const stripHeight = Math.max(1, Math.round(region.height));

  const sheet = document.createElement('canvas');
  sheet.width = stripWidth * 2;
  sheet.height = stripHeight;

  const ctx = sheet.getContext('2d');
  if (!ctx) return canvas;

  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, sheet.width, sheet.height);
  ctx.drawImage(canvas, region.x, region.y, region.width, region.height, 0, 0, stripWidth, stripHeight);
  ctx.drawImage(canvas, region.x, region.y, region.width, region.height, stripWidth, 0, stripWidth, stripHeight);

  return sheet;
}

function printRoot() {
  return typeof document === 'undefined' ? null : document.querySelector('[data-print-root]');
}

function detachPrintListeners() {
  if (cleanupTimer) {
    clearTimeout(cleanupTimer);
    cleanupTimer = null;
  }

  if (afterPrintHandler) {
    window.removeEventListener('afterprint', afterPrintHandler);
    afterPrintHandler = null;
  }
}

export function clearPrintLayer() {
  detachPrintListeners();

  const root = printRoot();
  if (root) root.replaceChildren();
}

/** Render one 4x6 page per copy and return the images that must load first. */
export function renderPrintPages(canvas, copies) {
  const root = printRoot();
  if (!root) throw new Error('Area cetak tidak tersedia.');

  const total = clampCopies(copies);
  const source = canvas.toDataURL('image/jpeg', 0.95);

  root.replaceChildren();
  const images = [];

  for (let page = 1; page <= total; page += 1) {
    const wrapper = document.createElement('div');
    wrapper.className = 'print-page';
    wrapper.dataset.printPage = String(page);

    const img = document.createElement('img');
    img.src = source;
    img.alt = '';
    img.decoding = 'sync';

    wrapper.appendChild(img);
    root.appendChild(wrapper);
    images.push(img);
  }

  return images;
}

function waitForImage(img) {
  if (img.complete && img.naturalWidth > 0) {
    return typeof img.decode === 'function' ? img.decode().catch(() => {}) : Promise.resolve();
  }

  return new Promise((resolve) => {
    img.addEventListener('load', () => resolve(), { once: true });
    img.addEventListener('error', () => resolve(), { once: true });
  });
}

async function waitForImages(images) {
  await Promise.all(images.map(waitForImage));

  // One frame so the browser lays the pages out before the print job starts.
  await new Promise((resolve) => {
    if (typeof requestAnimationFrame === 'function') requestAnimationFrame(() => resolve());
    else setTimeout(resolve, 0);
  });
}

/**
 * Print `copies` 4x6 sheets on the default printer.
 * Only call once the composed canvas exists; images are awaited before print.
 */
export async function runPrintJob(canvas, { copies, frame = state.frame } = {}) {
  if (!canvas) throw new Error('Foto belum siap dicetak.');

  const total = clampCopies(copies);
  const sheet = buildPrintSheet(canvas, { frame });
  const images = renderPrintPages(sheet, total);

  await waitForImages(images);

  // A previous job's timer/listener must not clear this job's pages.
  detachPrintListeners();

  afterPrintHandler = () => clearPrintLayer();
  window.addEventListener('afterprint', afterPrintHandler, { once: true });
  // Kiosk printing does not always fire `afterprint`; keep memory bounded anyway.
  cleanupTimer = setTimeout(clearPrintLayer, PRINT_TIMEOUT_MS);

  window.print();

  return { copies: total, twoUp: sheet !== canvas };
}

/** Record printed sheets so the server counter matches the physical output. */
export async function recordPrint(code, copies = 1) {
  if (!code) return null;

  const response = await fetch(`/api/v1/booth-sessions/${encodeURIComponent(code)}/print`, {
    method: 'POST',
    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ copies: clampCopies(copies) }),
  });

  const payload = await response.json().catch(() => null);

  if (!response.ok || !payload || payload.ok !== true) {
    throw new Error(payload?.error?.message || `Gagal mencatat cetak (${response.status}).`);
  }

  return payload.data;
}
