/**
 * Photo filters (photos only - never the frame overlay).
 *
 * Each entry is the single source of truth for:
 *  - the UI label (Indonesian),
 *  - the CSS filter used for GPU previews on thumbnails,
 *  - the pixel fallback used when CanvasRenderingContext2D.filter is missing
 *    (older Safari).
 *
 * To add a filter: append an entry here and add a chip button with
 * data-filter="<key>" on the review screen. Nothing else needs changing.
 */

function clampChannel(value) {
  if (value < 0) return 0;
  if (value > 255) return 255;
  return Math.round(value);
}

function pixelBW(data) {
  for (let i = 0; i < data.length; i += 4) {
    const value = (0.299 * data[i]) + (0.587 * data[i + 1]) + (0.114 * data[i + 2]);
    data[i] = value;
    data[i + 1] = value;
    data[i + 2] = value;
  }
}

function pixelSepia(data) {
  for (let i = 0; i < data.length; i += 4) {
    const r = data[i];
    const g = data[i + 1];
    const b = data[i + 2];
    data[i] = clampChannel((0.393 * r) + (0.769 * g) + (0.189 * b));
    data[i + 1] = clampChannel((0.349 * r) + (0.686 * g) + (0.168 * b));
    data[i + 2] = clampChannel((0.272 * r) + (0.534 * g) + (0.131 * b));
  }
}

function pixelBright(data) {
  for (let i = 0; i < data.length; i += 4) {
    data[i] = clampChannel((data[i] * 1.12) + 10);
    data[i + 1] = clampChannel((data[i + 1] * 1.12) + 10);
    data[i + 2] = clampChannel((data[i + 2] * 1.12) + 10);
  }
}

function pixelWarm(data) {
  for (let i = 0; i < data.length; i += 4) {
    data[i] = clampChannel((data[i] * 1.1) + 8);
    data[i + 1] = clampChannel(data[i + 1] * 1.02);
    data[i + 2] = clampChannel(data[i + 2] * 0.88);
  }
}

function pixelCool(data) {
  for (let i = 0; i < data.length; i += 4) {
    data[i] = clampChannel(data[i] * 0.92);
    data[i + 1] = clampChannel(data[i + 1] * 1.02);
    data[i + 2] = clampChannel((data[i + 2] * 1.12) + 6);
  }
}

export const FILTERS = [
  { key: 'normal', label: 'Normal', css: 'none', pixel: null },
  { key: 'bw', label: 'Hitam Putih', css: 'grayscale(1)', pixel: pixelBW },
  { key: 'sepia', label: 'Sepia', css: 'sepia(0.85)', pixel: pixelSepia },
  { key: 'bright', label: 'Cerah', css: 'brightness(1.12) contrast(1.05)', pixel: pixelBright },
  { key: 'warm', label: 'Hangat', css: 'sepia(0.25) saturate(1.25) hue-rotate(-8deg)', pixel: pixelWarm },
  { key: 'cool', label: 'Dingin', css: 'saturate(1.1) hue-rotate(12deg) brightness(1.05)', pixel: pixelCool },
];

const FILTER_BY_KEY = new Map(FILTERS.map((filter) => [filter.key, filter]));

let cachedCanvasFilterSupport = null;
let forcePixelFallback = false;

/** Unknown/stale keys always fall back to 'normal'. */
export function normalizeFilter(name) {
  return FILTER_BY_KEY.has(name) ? name : 'normal';
}

export function filterCss(name) {
  return FILTER_BY_KEY.get(normalizeFilter(name))?.css || 'none';
}

export function filterLabel(name) {
  return FILTER_BY_KEY.get(normalizeFilter(name))?.label || 'Normal';
}

/** Debug hook: force the pixel loop even where ctx.filter exists. */
export function setForcePixelFallback(value) {
  forcePixelFallback = Boolean(value);
}

export function supportsCanvasFilter() {
  if (forcePixelFallback) return false;
  if (cachedCanvasFilterSupport !== null) return cachedCanvasFilterSupport;
  try {
    const ctx = document.createElement('canvas').getContext('2d');
    cachedCanvasFilterSupport = Boolean(ctx) && typeof ctx.filter === 'string';
  } catch {
    cachedCanvasFilterSupport = false;
  }
  return cachedCanvasFilterSupport;
}

/**
 * Mutates RGBA data in place. Returns the same array.
 * Idempotency caveat: applying the same pixel filter twice compounds.
 */
export function applyPixelFilterToData(data, name) {
  const filter = FILTER_BY_KEY.get(normalizeFilter(name));
  if (filter?.pixel) filter.pixel(data);
  return data;
}

/** Pixel-loop fallback for browsers without CanvasRenderingContext2D.filter. */
export function applyPixelFilterToContext(ctx, name, width, height) {
  const normalized = normalizeFilter(name);
  if (normalized === 'normal') return;

  let image;
  try {
    image = ctx.getImageData(0, 0, width, height);
  } catch (error) {
    console.warn('[filters] Pixel fallback could not read pixels', error);
    return;
  }

  applyPixelFilterToData(image.data, normalized);
  ctx.putImageData(image, 0, 0);
}

/** Live preview on an <img> (GPU, no pixel work). */
export function applyFilterPreview(img, name) {
  if (!img?.style) return;
  img.style.filter = filterCss(name);
}
