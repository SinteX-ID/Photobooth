import { state, STORAGE_KEYS } from './state.js';

const DEFAULT_CONSTRAINTS = {
  audio: false,
  video: {
    facingMode: 'user',
    width: { ideal: 1920 },
    height: { ideal: 1080 },
  },
};

export function getRememberedDeviceId() {
  return localStorage.getItem(STORAGE_KEYS.cameraDeviceId) || '';
}

export function rememberDeviceId(deviceId) {
  if (deviceId) {
    localStorage.setItem(STORAGE_KEYS.cameraDeviceId, deviceId);
    state.cameraDeviceId = deviceId;
  }
}

/** Forget the stored camera so the next take uses the browser default. */
export function forgetDeviceId() {
  localStorage.removeItem(STORAGE_KEYS.cameraDeviceId);
  state.cameraDeviceId = '';
}

export function stopCamera(videoEl, streamRef) {
  const stream = streamRef?.current || videoEl?.srcObject;
  if (stream && typeof stream.getTracks === 'function') {
    stream.getTracks().forEach((track) => track.stop());
  }
  if (videoEl) {
    videoEl.srcObject = null;
  }
  if (streamRef) {
    streamRef.current = null;
  }
}

export async function listCameras() {
  if (!navigator.mediaDevices?.enumerateDevices) return [];
  const devices = await navigator.mediaDevices.enumerateDevices();
  return devices
    .filter((d) => d.kind === 'videoinput')
    .map((d, index) => ({
      deviceId: d.deviceId,
      label: d.label || `Kamera ${index + 1}`,
    }));
}

export async function startCamera({ videoEl, streamRef, deviceId = '' }) {
  if (!navigator.mediaDevices?.getUserMedia) {
    const err = new Error('UNSUPPORTED');
    err.name = 'NotSupportedError';
    throw err;
  }

  stopCamera(videoEl, streamRef);

  const constraints = {
    audio: false,
    video: {
      ...DEFAULT_CONSTRAINTS.video,
      ...(deviceId ? { deviceId: { exact: deviceId } } : {}),
    },
  };

  let stream;
  try {
    stream = await navigator.mediaDevices.getUserMedia(constraints);
  } catch (error) {
    // If a remembered device is stale/busy in exact mode, retry with default camera.
    if (deviceId && (error?.name === 'OverconstrainedError' || error?.name === 'NotFoundError')) {
      stream = await navigator.mediaDevices.getUserMedia(DEFAULT_CONSTRAINTS);
    } else {
      throw error;
    }
  }

  videoEl.srcObject = stream;
  videoEl.muted = true;
  videoEl.playsInline = true;
  await videoEl.play();

  if (streamRef) streamRef.current = stream;

  const track = stream.getVideoTracks()[0];
  const actualDeviceId = track?.getSettings?.().deviceId || deviceId || '';
  if (actualDeviceId) {
    rememberDeviceId(actualDeviceId);
  }

  return { stream, deviceId: actualDeviceId, track };
}

export function mapCameraError(error) {
  const name = error?.name || '';
  if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') {
    return {
      title: 'Izin kamera ditolak',
      message: 'Akses kamera ditolak. Izinkan kamera di browser, lalu klik Coba lagi.',
    };
  }
  if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || name === 'OverconstrainedError') {
    return {
      title: 'Kamera tidak ditemukan',
      message: 'Kamera tidak ditemukan. Sambungkan kamera, lalu klik Coba lagi.',
    };
  }
  if (name === 'NotReadableError' || name === 'TrackStartError' || name === 'AbortError') {
    return {
      title: 'Kamera sedang dipakai',
      message: 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi lain, lalu klik Coba lagi.',
    };
  }
  if (name === 'NotSupportedError') {
    return {
      title: 'Kamera tidak didukung',
      message: 'Browser ini tidak mendukung akses kamera. Coba browser lain, lalu klik Coba lagi.',
    };
  }
  return {
    title: 'Kamera tidak bisa dibuka',
    message: 'Kamera tidak bisa dibuka. Periksa perangkat Anda, lalu klik Coba lagi.',
  };
}
