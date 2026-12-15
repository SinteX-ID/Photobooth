/**
 * Session upload: composed JPEG + optional video -> POST /api/v1/booth-sessions.
 *
 * Uses XHR (not fetch) for upload progress. The last FormData is kept in memory
 * so "Coba lagi" can resend exactly the same photo/video without recomposing.
 */

import { state, getAccessToken } from './state.js';

export const UPLOAD_ENDPOINT = '/api/v1/booth-sessions';
const VIDEO_WAIT_MS = 2000;
const UPLOAD_TIMEOUT_MS = 180000;
const PAYLOAD_TOO_LARGE_MESSAGE = 'Ukuran unggahan terlalu besar. Coba rekam video yang lebih pendek lalu ulangi.';

let pendingFormData = null;

function isOn(value) {
  return value === true || value === 1 || value === '1' || value === 'true';
}

function parseJson(text) {
  try {
    return JSON.parse(text || 'null');
  } catch {
    return null;
  }
}

/** Encode the composed canvas as a JPEG blob (0.85). */
export function canvasToJpegBlob(canvas, quality = 0.85) {
  return new Promise((resolve, reject) => {
    if (!canvas) {
      reject(new Error('Foto belum siap.'));
      return;
    }

    if (typeof canvas.toBlob !== 'function') {
      try {
        const dataUrl = canvas.toDataURL('image/jpeg', quality);
        const base64 = dataUrl.split(',')[1] || '';
        const binary = atob(base64);
        const bytes = new Uint8Array(binary.length);
        for (let i = 0; i < binary.length; i += 1) bytes[i] = binary.charCodeAt(i);
        resolve(new Blob([bytes], { type: 'image/jpeg' }));
      } catch (error) {
        reject(error);
      }
      return;
    }

    canvas.toBlob(
      (blob) => {
        if (blob) resolve(blob);
        else reject(new Error('Gagal membuat file JPEG.'));
      },
      'image/jpeg',
      quality,
    );
  });
}

/**
 * Recorder finalization is async; when video is enabled, give it a moment so
 * the upload does not silently drop the video.
 */
export function waitForVideo(timeoutMs = VIDEO_WAIT_MS) {
  if (state.video || !isOn(state.settings?.video_enabled)) return Promise.resolve();
  if (typeof document === 'undefined') return Promise.resolve();

  return new Promise((resolve) => {
    let settled = false;
    const finish = () => {
      if (settled) return;
      settled = true;
      clearTimeout(timer);
      document.removeEventListener('photobooth:video-ready', finish);
      resolve();
    };
    const timer = setTimeout(finish, timeoutMs);
    document.addEventListener('photobooth:video-ready', finish, { once: true });
  });
}

function buildFormData(photoBlob) {
  const form = new FormData();
  form.append('photo', photoBlob, 'photo.jpg');

  if (state.video instanceof Blob) {
    const extension = state.videoInfo?.extension || 'webm';
    form.append('video', state.video, `take.${extension}`);
  }

  form.append('photo_mode', String(state.mode));
  form.append('frame_id', String(state.frame?.id ?? ''));

  if (state.deviceId) form.append('device_id', state.deviceId);

  // A token wins over the legacy raw code: sending both would consume the same
  // voucher twice on the server.
  const accessToken = getAccessToken('voucher') || getAccessToken('operator');
  if (accessToken) {
    form.append('access_token', accessToken);
  } else {
    const voucher = String(state.voucherCode || '').trim();
    if (voucher !== '') form.append('voucher_code', voucher);
  }

  return form;
}

function send(formData, { onProgress } = {}) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', UPLOAD_ENDPOINT);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.timeout = UPLOAD_TIMEOUT_MS;

    if (typeof onProgress === 'function') {
      xhr.upload.addEventListener('progress', (event) => {
        if (!event.lengthComputable || !event.total) return;
        onProgress(Math.max(0, Math.min(100, Math.round((event.loaded / event.total) * 100))));
      });
    }

    xhr.addEventListener('load', () => {
      const payload = parseJson(xhr.responseText);
      const isTooLarge = xhr.status === 413 || payload?.error?.code === 'payload_too_large';

      if (xhr.status >= 200 && xhr.status < 300 && payload?.ok) {
        resolve(payload.data);
        return;
      }

      if (isTooLarge) {
        reject(new Error(payload?.error?.message || PAYLOAD_TOO_LARGE_MESSAGE));
        return;
      }

      reject(new Error(payload?.error?.message || `Gagal menyimpan (${xhr.status}).`));
    });

    xhr.addEventListener('error', () => {
      reject(new Error('Koneksi terputus. Periksa jaringan lalu coba lagi.'));
    });
    xhr.addEventListener('timeout', () => {
      reject(new Error('Unggahan terlalu lama. Coba lagi.'));
    });
    xhr.addEventListener('abort', () => {
      reject(new Error('Unggahan dibatalkan.'));
    });

    xhr.send(formData);
  });
}

/** Build the payload and upload it. Keeps the FormData for retry(). */
export async function uploadSession(canvas, options = {}) {
  const photoBlob = await canvasToJpegBlob(canvas);
  await waitForVideo();
  pendingFormData = buildFormData(photoBlob);

  return send(pendingFormData, options);
}

/** Resend exactly the same photo/video after a network failure. */
export function retryUpload(options = {}) {
  if (!pendingFormData) {
    return Promise.reject(new Error('Tidak ada foto untuk diunggah.'));
  }

  return send(pendingFormData, options);
}

export function hasPendingUpload() {
  return Boolean(pendingFormData);
}

/** Number of composed sessions waiting to be sent (0 or 1 on the kiosk). */
export function pendingUploadCount() {
  return pendingFormData ? 1 : 0;
}
