export const STORAGE_KEYS = {
  cameraDeviceId: 'photobooth.cameraDeviceId',
  deviceId: 'photobooth.deviceId',
};

function createDeviceId() {
  const stored = localStorage.getItem(STORAGE_KEYS.deviceId);
  if (stored) return stored.slice(0, 50);

  const random = typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
    ? crypto.randomUUID()
    : Math.random().toString(36).slice(2, 14);
  const id = `web-${random}`.slice(0, 50);
  localStorage.setItem(STORAGE_KEYS.deviceId, id);
  return id;
}

function readVoucherFromUrl() {
  if (typeof window === 'undefined' || typeof window.location === 'undefined') return '';
  try {
    return new URLSearchParams(window.location.search).get('voucher') || '';
  } catch {
    return '';
  }
}

export const state = {
  mode: 4,
  frame: null,
  photos: [],
  video: null,
  // { mimeType, extension, size, duration, capped, audio } once a take is final.
  videoInfo: null,
  // Composed 1200x1800 result canvas for the result screen / upload phase.
  composed: null,
  filter: 'normal',
  // Stable kiosk identifier sent with each upload (max 50 chars).
  deviceId: createDeviceId(),
  // Legacy ?voucher=CODE prefill for the keypad; the code itself is redeemed
  // through the API and never sent with the upload.
  voucherCode: readVoucherFromUrl(),
  // Short-lived access tokens kept only in memory: { token, expiresAt } by
  // purpose ('voucher' | 'operator').
  access: { voucher: null, operator: null },
  // { status, progress, error, code, downloadUrl, videoStatus, revision }.
  upload: {
    status: 'idle',
    progress: 0,
    error: null,
    code: null,
    downloadUrl: null,
    videoStatus: null,
    revision: 0,
  },
  settings: {
    countdown_seconds: 3,
    retention_days: 7,
    business_name: 'Nama Usaha',
    video_enabled: false,
    video_max_seconds: 15,
    video_audio: false,
    public_base_url: '',
    print_copies_default: 1,
    print_two_up: false,
    review_before_print: false,
    require_voucher: false,
    logo_url: '',
  },
  frames: [],
  cameraDeviceId: localStorage.getItem(STORAGE_KEYS.cameraDeviceId) || '',
  capture: {
    status: 'idle', // idle | ready | countdown | capturing | review | error
    targetIndex: null,
    countdownValue: 0,
    error: null,
  },
};

export function setState(patch) {
  Object.assign(state, patch);
  return state;
}

export function setCapture(patch) {
  Object.assign(state.capture, patch);
  return state.capture;
}

export function totalPhotos() {
  return Number(state.mode) === 8 ? 8 : 4;
}

/** Keep a redeemed/issued token in memory until it expires. */
export function setAccessToken(purpose, token, expiresInSeconds) {
  const ttl = Math.max(0, Number(expiresInSeconds) || 0);
  state.access[purpose] = {
    token: String(token || ''),
    expiresAt: Date.now() + ttl * 1000,
  };
  return state.access[purpose];
}

/** Current token for a purpose, or '' once it has expired. */
export function getAccessToken(purpose) {
  const entry = state.access?.[purpose];
  if (!entry || !entry.token) return '';
  if (entry.expiresAt <= Date.now()) {
    state.access[purpose] = null;
    return '';
  }
  return entry.token;
}

export function accessExpiry(purpose) {
  const entry = state.access?.[purpose];
  if (!entry || !entry.token || entry.expiresAt <= Date.now()) return null;
  return new Date(entry.expiresAt);
}

export function clearAccessToken(purpose) {
  if (state.access) state.access[purpose] = null;
}

/** True when a voucher or operator token can open a session. */
export function hasBoothAccess() {
  return Boolean(getAccessToken('operator') || getAccessToken('voucher'));
}

export function resetPhotos() {
  state.photos = [];
  state.capture.targetIndex = null;
  state.composed = null;
  resetUpload();
}

/** Invalidates any upload result/retry payload tied to the previous photos. */
export function resetUpload() {
  const revision = (state.upload?.revision || 0) + 1;
  state.upload = {
    status: 'idle',
    progress: 0,
    error: null,
    code: null,
    downloadUrl: null,
    videoStatus: null,
    revision,
  };
  return revision;
}

