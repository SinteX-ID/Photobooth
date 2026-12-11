export const STORAGE_KEYS = {
  cameraDeviceId: 'photobooth.cameraDeviceId',
};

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
  settings: {
    countdown_seconds: 3,
    business_name: 'Nama Usaha',
    video_enabled: false,
    video_max_seconds: 20,
    video_audio: false,
    require_voucher: false,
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

export function resetPhotos() {
  state.photos = [];
  state.capture.targetIndex = null;
  state.composed = null;
}
