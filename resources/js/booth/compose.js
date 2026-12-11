/**
 * Compose the final 1200x1800 photo sheet.
 *
 * Geometry comes from the selected frame's `layout` (canonical values are in
 * App\Support\FrameLayout). Photos are cover-cropped into rounded slots, then
 * the frame overlay PNG is drawn on top.
 *
 * Filtering lives in filters.js and is applied to photos only - never to the
 * overlay. Thumbnails preview it with CSS; only this final compose does the
 * expensive work.
 */

import {
  FILTERS,
  normalizeFilter,
  filterCss,
  supportsCanvasFilter,
  applyPixelFilterToContext,
} from './filters.js';

export { FILTERS };

const DEFAULT_CANVAS = { width: 1200, height: 1800 };
const DEFAULT_FOOTER = { x: 0, y: 1640, width: 1200, height: 160 };
const DEFAULT_SLOT = { width: 540, height: 380, radius: 12 };
const SLOT_COLUMNS = 2;
const SLOT_ROWS = 4;
const SLOT_STEP_X = 600;
const SLOT_STEP_Y = 410;
const SLOT_OFFSET_X = 30;
const SLOT_OFFSET_Y = 30;

/** Photo filters live in filters.js; overlay is never filtered. */
const overlayCache = new Map();

function defaultSlots() {
  const slots = [];
  for (let row = 0; row < SLOT_ROWS; row += 1) {
    for (let col = 0; col < SLOT_COLUMNS; col += 1) {
      slots.push({
        index: (row * SLOT_COLUMNS) + col,
        x: (col * SLOT_STEP_X) + SLOT_OFFSET_X,
        y: SLOT_OFFSET_Y + (row * SLOT_STEP_Y),
        width: DEFAULT_SLOT.width,
        height: DEFAULT_SLOT.height,
        radius: DEFAULT_SLOT.radius,
      });
    }
  }
  return slots;
}

function toNumber(value, fallback) {
  const number = Number(value);
  return Number.isFinite(number) ? number : fallback;
}

/** Normalize frame.layout into { canvas, footer, slots }. */
export function resolveLayout(frame) {
  const layout = frame?.layout || {};

  const canvas = {
    width: Math.max(1, toNumber(layout.canvas?.width, DEFAULT_CANVAS.width)),
    height: Math.max(1, toNumber(layout.canvas?.height, DEFAULT_CANVAS.height)),
  };

  const footer = {
    x: toNumber(layout.footer?.x, DEFAULT_FOOTER.x),
    y: toNumber(layout.footer?.y, DEFAULT_FOOTER.y),
    width: toNumber(layout.footer?.width, DEFAULT_FOOTER.width),
    height: toNumber(layout.footer?.height, DEFAULT_FOOTER.height),
  };

  const rawSlots = Array.isArray(layout.slots) ? layout.slots : [];
  const slots = rawSlots.length
    ? rawSlots.map((slot, position) => ({
      index: toNumber(slot?.index, position),
      x: toNumber(slot?.x, 0),
      y: toNumber(slot?.y, 0),
      width: Math.max(1, toNumber(slot?.width, DEFAULT_SLOT.width)),
      height: Math.max(1, toNumber(slot?.height, DEFAULT_SLOT.height)),
      radius: Math.max(0, toNumber(slot?.radius, DEFAULT_SLOT.radius)),
    })).sort((a, b) => a.index - b.index)
    : defaultSlots();

  return { canvas, footer, slots };
}

/** mode 4: photo[row] in both columns; mode 8: photo[row * 2 + col]. */
export function photoIndexForSlot(slotIndex, mode) {
  return Number(mode) === 8 ? slotIndex : Math.floor(slotIndex / 2);
}

function roundedRectPath(ctx, x, y, width, height, radius) {
  const r = Math.max(0, Math.min(radius, width / 2, height / 2));
  ctx.beginPath();
  if (typeof ctx.roundRect === 'function') {
    ctx.roundRect(x, y, width, height, r);
    return;
  }
  ctx.moveTo(x + r, y);
  ctx.lineTo(x + width - r, y);
  ctx.arcTo(x + width, y, x + width, y + r, r);
  ctx.lineTo(x + width, y + height - r);
  ctx.arcTo(x + width, y + height, x + width - r, y + height, r);
  ctx.lineTo(x + r, y + height);
  ctx.arcTo(x, y + height, x, y + height - r, r);
  ctx.lineTo(x, y + r);
  ctx.arcTo(x, y, x + r, y, r);
  ctx.closePath();
}

/** Cover-fit draw (center crop, no distortion). */
function drawCover(ctx, source, x, y, width, height) {
  const sourceWidth = Number(source.width || source.videoWidth) || 0;
  const sourceHeight = Number(source.height || source.videoHeight) || 0;
  if (!sourceWidth || !sourceHeight) return false;

  const scale = Math.max(width / sourceWidth, height / sourceHeight);
  const cropWidth = width / scale;
  const cropHeight = height / scale;
  const sourceX = (sourceWidth - cropWidth) / 2;
  const sourceY = (sourceHeight - cropHeight) / 2;

  ctx.drawImage(source, sourceX, sourceY, cropWidth, cropHeight, x, y, width, height);
  return true;
}

function renderSlotPhoto(photo, slot, filterName) {
  const width = Math.max(1, Math.round(slot.width));
  const height = Math.max(1, Math.round(slot.height));
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  if (!ctx) return null;

  ctx.fillStyle = '#14102A';
  ctx.fillRect(0, 0, width, height);

  const filter = filterCss(filterName);

  if (supportsCanvasFilter()) {
    if (filter !== 'none') ctx.filter = filter;
    drawCover(ctx, photo, 0, 0, width, height);
    ctx.filter = 'none';
  } else {
    drawCover(ctx, photo, 0, 0, width, height);
    // Pixel loop runs only on the small slot canvas, never the full photo.
    applyPixelFilterToContext(ctx, filterName, width, height);
  }

  return canvas;
}

/**
 * Load + decode a same-origin overlay. Cached per URL.
 * Resolves to null when the asset is missing/unusable.
 */
export function loadOverlay(url) {
  if (!url) return Promise.resolve(null);
  if (overlayCache.has(url)) return overlayCache.get(url);

  const promise = new Promise((resolve) => {
    const image = new Image();
    image.decoding = 'async';
    image.onload = async () => {
      try {
        if (typeof image.decode === 'function') await image.decode();
      } catch {
        // Some Safari builds reject decode() for already-decoded images.
      }
      resolve(image);
    };
    image.onerror = () => {
      // Drop the cache entry so generating/adding assets later can retry.
      overlayCache.delete(url);
      console.warn(`[compose] Overlay gagal dimuat: ${url}`);
      resolve(null);
    };
    image.src = url;
  });

  overlayCache.set(url, promise);
  return promise;
}

function drawBusinessName(ctx, text, footer, canvas) {
  const maxWidth = Math.max(120, Math.min(footer.width - 100, canvas.width - 100));
  let size = Math.max(24, Math.round(Math.min(58, footer.height * 0.36)));
  const fontFor = (px) => `600 ${px}px Poppins, "Segoe UI", system-ui, sans-serif`;

  ctx.save();
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillStyle = 'rgba(255,255,255,0.96)';
  ctx.shadowColor = 'rgba(0,0,0,0.35)';
  ctx.shadowBlur = 8;
  ctx.font = fontFor(size);
  while (size > 16 && ctx.measureText(text).width > maxWidth) {
    size -= 2;
    ctx.font = fontFor(size);
  }
  ctx.fillText(text, canvas.width / 2, footer.y + (footer.height / 2));
  ctx.restore();
}

/**
 * @param {Array<HTMLCanvasElement|null>} photoCanvases state.photos (canvases)
 * @param {{overlay_url?: string|null, layout?: object}|null} frame state.frame
 * @param {{mode?: number, filter?: string, businessName?: string}} [options]
 * @returns {Promise<HTMLCanvasElement>} 1200x1800 composed canvas
 */
export async function composeFinal(photoCanvases, frame, options = {}) {
  const mode = Number(options.mode) === 8 ? 8 : 4;
  const filter = normalizeFilter(options.filter);
  const businessName = String(options.businessName || '').trim();
  const { canvas, footer, slots } = resolveLayout(frame);

  const output = document.createElement('canvas');
  output.width = Math.round(canvas.width);
  output.height = Math.round(canvas.height);
  const ctx = output.getContext('2d');
  if (!ctx) throw new Error('Canvas 2D context unavailable');

  // Start the overlay request before the photo loop so decode overlaps rendering.
  const overlayPromise = loadOverlay(frame?.overlay_url);

  ctx.fillStyle = '#0E0B1E';
  ctx.fillRect(0, 0, output.width, output.height);

  const photos = Array.from(photoCanvases || []);
  // Mode 4 draws each row twice, so filter each photo/size once and reuse it.
  const renderedCache = new Map();

  slots.forEach((slot) => {
    const photoIndex = photoIndexForSlot(slot.index, mode);
    const photo = photos[photoIndex] || null;
    ctx.save();
    roundedRectPath(ctx, slot.x, slot.y, slot.width, slot.height, slot.radius);
    ctx.clip();

    if (photo) {
      const key = `${photoIndex}:${Math.round(slot.width)}x${Math.round(slot.height)}:${filter}`;
      let rendered = renderedCache.get(key);
      if (rendered === undefined) {
        rendered = renderSlotPhoto(photo, slot, filter);
        renderedCache.set(key, rendered);
      }
      if (rendered) ctx.drawImage(rendered, slot.x, slot.y, rendered.width, rendered.height);
    } else {
      ctx.fillStyle = '#1B1533';
      ctx.fillRect(slot.x, slot.y, slot.width, slot.height);
    }

    ctx.restore();
  });

  const overlay = await overlayPromise;
  if (overlay) {
    ctx.drawImage(overlay, 0, 0, output.width, output.height);
  }

  if (businessName) drawBusinessName(ctx, businessName, footer, output);

  return output;
}

/** Colored, numbered photos for testing frames without a camera. */
export function createDummyPhotos(mode = 4) {
  const count = Number(mode) === 8 ? 8 : 4;
  const colors = ['#FF4D8D', '#2CE6C6', '#FFC93C', '#7A5CFF', '#FF7A45', '#35B6FF', '#B45CFF', '#7DDC4A'];

  return Array.from({ length: count }, (_, index) => {
    const canvas = document.createElement('canvas');
    canvas.width = 1200;
    canvas.height = 900;
    const ctx = canvas.getContext('2d');

    ctx.fillStyle = colors[index % colors.length];
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    // Crosshair makes the cover crop obvious.
    ctx.strokeStyle = 'rgba(0,0,0,0.22)';
    ctx.lineWidth = 8;
    ctx.beginPath();
    ctx.moveTo(canvas.width / 2, 0);
    ctx.lineTo(canvas.width / 2, canvas.height);
    ctx.moveTo(0, canvas.height / 2);
    ctx.lineTo(canvas.width, canvas.height / 2);
    ctx.stroke();

    ctx.fillStyle = 'rgba(0,0,0,0.55)';
    ctx.font = '700 320px Poppins, "Segoe UI", sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(String(index + 1), canvas.width / 2, canvas.height / 2);

    return canvas;
  });
}

/**
 * Verify that a frame overlay covers the sheet and has transparent holes that
 * match layout.slots (sample alpha at each slot centre / edge / row gap).
 */
export async function checkFrameOverlay(frame) {
  const { canvas, slots } = resolveLayout(frame);
  const name = frame?.name || frame?.slug || 'frame';
  const result = { name, ok: false, issues: [] };

  if (!frame?.overlay_url) {
    result.issues.push('overlay_url kosong');
    return result;
  }

  const overlay = await loadOverlay(frame.overlay_url);
  if (!overlay) {
    result.issues.push('overlay belum ada / gagal dimuat');
    return result;
  }

  if (overlay.width !== canvas.width || overlay.height !== canvas.height) {
    result.issues.push(`ukuran overlay ${overlay.width}x${overlay.height} != ${canvas.width}x${canvas.height}`);
  }

  const scratch = document.createElement('canvas');
  scratch.width = canvas.width;
  scratch.height = canvas.height;
  const ctx = scratch.getContext('2d');
  if (!ctx) {
    result.issues.push('canvas 2d tidak tersedia');
    return result;
  }
  ctx.drawImage(overlay, 0, 0, canvas.width, canvas.height);

  let pixels;
  try {
    pixels = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
  } catch {
    result.issues.push('overlay ter-taint CORS; piksel tidak bisa dibaca');
    return result;
  }

  const alphaAt = (x, y) => {
    const px = Math.round(x);
    const py = Math.round(y);
    if (px < 0 || py < 0 || px >= canvas.width || py >= canvas.height) return 255;
    return pixels[(((py * canvas.width) + px) * 4) + 3];
  };

  slots.forEach((slot) => {
    const center = alphaAt(slot.x + (slot.width / 2), slot.y + (slot.height / 2));
    const topEdge = alphaAt(slot.x + (slot.width / 2), slot.y + 6);
    const materialTop = alphaAt(slot.x + (slot.width / 2), slot.y - 14);
    const materialLeft = alphaAt(slot.x - 14, slot.y + (slot.height / 2));
    const materialRight = alphaAt(slot.x + slot.width + 14, slot.y + (slot.height / 2));

    if (center > 8) result.issues.push(`slot ${slot.index}: tengah lubang tidak transparan (alpha ${center})`);
    if (topEdge > 8) result.issues.push(`slot ${slot.index}: tepi atas lubang tidak transparan (alpha ${topEdge})`);
    if (materialTop < 200) result.issues.push(`slot ${slot.index}: bahan frame di atas slot transparan (alpha ${materialTop})`);
    if (materialLeft < 200) result.issues.push(`slot ${slot.index}: bahan frame di kiri slot transparan (alpha ${materialLeft})`);
    if (materialRight < 200) result.issues.push(`slot ${slot.index}: bahan frame di kanan slot transparan (alpha ${materialRight})`);
  });

  result.ok = result.issues.length === 0;
  return result;
}

/** Mode 4 guarantee: right column must be pixel-identical to the left. */
export function checkMode4Duplication(canvas, frame) {
  const { slots } = resolveLayout(frame);
  const ctx = canvas?.getContext?.('2d');
  if (!ctx) return ['canvas tidak tersedia'];

  const issues = [];
  const inset = 16; // Ignore rounded overlay edges; holes are transparent here.

  for (let row = 0; row < SLOT_ROWS; row += 1) {
    const left = slots.find((slot) => slot.index === row * 2);
    const right = slots.find((slot) => slot.index === (row * 2) + 1);
    if (!left || !right) continue;

    let diff = 0;
    try {
      const a = ctx.getImageData(left.x + inset, left.y + inset, left.width - (inset * 2), left.height - (inset * 2)).data;
      const b = ctx.getImageData(right.x + inset, right.y + inset, right.width - (inset * 2), right.height - (inset * 2)).data;
      for (let i = 0; i < a.length; i += 4) {
        if (a[i] !== b[i] || a[i + 1] !== b[i + 1] || a[i + 2] !== b[i + 2]) diff += 1;
      }
    } catch {
      issues.push(`baris ${row}: piksel tidak bisa dibaca (CORS?)`);
      continue;
    }

    if (diff > 0) issues.push(`baris ${row}: kolom kiri/kanan beda pada ${diff} piksel`);
  }

  return issues;
}
