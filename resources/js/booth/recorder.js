import { state } from './state.js';

export const MIME_CANDIDATES = [
  'video/mp4;codecs=avc1',
  'video/mp4',
  'video/webm;codecs=vp9',
  'video/webm;codecs=vp8',
  'video/webm',
];

export const MAX_RECORD_WIDTH = 1280;
export const MAX_RECORD_HEIGHT = 720;
export const VIDEO_BITS_PER_SECOND = 2_000_000;
export const AUDIO_BITS_PER_SECOND = 128_000;

const FRAME_RATE = 30;
const TIMESLICE_MS = 1000;
const FALLBACK_MAX_SECONDS = 15;

const WEBM_WARNING = '[recorder] MP4 recording is not supported by this browser; falling back to WebM. '
  + 'iPhone/iPad Safari cannot play WebM, so this video may not play on iOS. '
  + 'The file is uploaded as recorded; the server does not convert it.';

function isEnabledSetting(value) {
  return value === true || value === 1 || value === '1' || value === 'true';
}

export function extensionForMimeType(mimeType) {
  return String(mimeType || '').toLowerCase().startsWith('video/mp4') ? 'mp4' : 'webm';
}

export function isMediaRecorderSupported() {
  return typeof window !== 'undefined'
    && typeof window.MediaRecorder === 'function'
    && typeof window.MediaRecorder.isTypeSupported === 'function';
}

/**
 * First supported container/codec, in the required priority order.
 * Returns { mimeType, extension } or null when nothing is supported.
 */
export function pickRecorderMimeType() {
  if (!isMediaRecorderSupported()) return null;
  for (const mimeType of MIME_CANDIDATES) {
    let supported = false;
    try {
      supported = window.MediaRecorder.isTypeSupported(mimeType);
    } catch {
      supported = false;
    }
    if (supported) {
      return { mimeType, extension: extensionForMimeType(mimeType) };
    }
  }
  return null;
}

function stopTrack(track) {
  try {
    track.stop();
  } catch {
    // Already stopped / detached.
  }
}

/**
 * Records one continuous take of the photo session.
 * Video is drawn into a <=720p canvas (unmirrored, like the captured photos) and
 * recorded from canvas.captureStream(); the camera track is used as a fallback.
 */
export function createSessionRecorder({ videoEl, onChange } = {}) {
  let recorder = null;
  let chunks = [];
  let canvas = null;
  let ctx = null;
  let rafId = null;
  let capTimer = null;
  let preparedAudio = null;
  let audioPromise = null;
  let audioTrack = null;
  let audioWarned = false;
  let ownedStream = null;
  let objectUrl = '';
  let startedAt = 0;
  let selected = null;
  let capped = false;
  let hasRecorded = false;
  let status = 'idle'; // idle | starting | recording | ready | disabled | unsupported | error
  let startToken = 0;

  function notify() {
    if (typeof onChange !== 'function') return;
    try {
      onChange(getInfo());
    } catch (error) {
      console.warn('[recorder] onChange handler failed', error);
    }
  }

  function isRecording() {
    return Boolean(recorder && recorder.state !== 'inactive');
  }

  function getInfo() {
    const info = state.videoInfo || null;
    return {
      active: isRecording(),
      status,
      supported: isMediaRecorderSupported(),
      enabled: isEnabledSetting(state.settings?.video_enabled),
      mimeType: selected?.mimeType || info?.mimeType || '',
      extension: selected?.extension || info?.extension || '',
      size: info?.size || 0,
      duration: info?.duration || 0,
      capped: capped || Boolean(info?.capped),
      audio: Boolean(info?.audio),
      url: objectUrl,
    };
  }

  function clearObjectUrl() {
    if (!objectUrl) return;
    try {
      URL.revokeObjectURL(objectUrl);
    } catch {
      // Object URL already revoked.
    }
    objectUrl = '';
  }

  function clearCapTimer() {
    if (!capTimer) return;
    clearTimeout(capTimer);
    capTimer = null;
  }

  function stopDrawLoop() {
    if (rafId === null) return;
    cancelAnimationFrame(rafId);
    rafId = null;
  }

  function releaseAudio() {
    if (preparedAudio) {
      preparedAudio.getTracks().forEach(stopTrack);
      preparedAudio = null;
    }
    audioTrack = null;
  }

  function cleanupStreamResources() {
    clearCapTimer();
    stopDrawLoop();
    if (ownedStream) {
      ownedStream.getTracks().forEach(stopTrack);
      ownedStream = null;
    }
    ctx = null;
    canvas = null;
    releaseAudio();
  }

  function computeCanvasSize() {
    const sourceWidth = Number(videoEl?.videoWidth) || 0;
    const sourceHeight = Number(videoEl?.videoHeight) || 0;
    const width = sourceWidth > 0 ? sourceWidth : MAX_RECORD_WIDTH;
    const height = sourceHeight > 0 ? sourceHeight : MAX_RECORD_HEIGHT;
    const scale = Math.min(1, MAX_RECORD_WIDTH / width, MAX_RECORD_HEIGHT / height);
    // H.264 requires even dimensions.
    return {
      width: Math.max(2, Math.floor((width * scale) / 2) * 2),
      height: Math.max(2, Math.floor((height * scale) / 2) * 2),
    };
  }

  function startDrawLoop() {
    const draw = () => {
      if (!ctx || !canvas) return;
      const width = canvas.width;
      const height = canvas.height;
      ctx.fillStyle = '#000';
      ctx.fillRect(0, 0, width, height);
      if (videoEl && videoEl.readyState >= 2) {
        try {
          ctx.drawImage(videoEl, 0, 0, width, height);
        } catch {
          // Frame not readable yet; keep the black frame.
        }
      }
      rafId = requestAnimationFrame(draw);
    };
    rafId = requestAnimationFrame(draw);
  }

  /**
   * Best-effort microphone acquisition, used before the countdown so the
   * permission prompt never lands in the middle of a take.
   */
  async function prepareAudio() {
    if (!isEnabledSetting(state.settings?.video_audio)) return null;
    if (preparedAudio) return preparedAudio;
    if (isRecording()) return preparedAudio;
    if (audioPromise) return audioPromise;
    if (!navigator.mediaDevices?.getUserMedia) return null;

    audioPromise = navigator.mediaDevices
      .getUserMedia({ audio: true, video: false })
      .then((stream) => {
        preparedAudio = stream;
        return stream;
      })
      .catch((error) => {
        if (!audioWarned) {
          audioWarned = true;
          console.warn('[recorder] video_audio=1 but microphone access failed; recording video without audio.', error);
        }
        preparedAudio = null;
        return null;
      })
      .finally(() => {
        audioPromise = null;
      });

    return audioPromise;
  }

  function finalize() {
    const blobType = recorder?.mimeType || selected?.mimeType || 'video/webm';
    const durationSeconds = startedAt ? Math.max(0, (performance.now() - startedAt) / 1000) : 0;
    const blob = chunks.length ? new Blob(chunks, { type: blobType }) : null;
    const hadAudio = Boolean(audioTrack);

    if (blob && blob.size > 0) {
      clearObjectUrl();
      objectUrl = URL.createObjectURL(blob);
      state.video = blob;
      state.videoInfo = {
        mimeType: blobType,
        extension: extensionForMimeType(blobType),
        size: blob.size,
        duration: Math.round(durationSeconds * 100) / 100,
        capped,
        audio: hadAudio,
      };
      hasRecorded = true;
      status = 'ready';
      document.dispatchEvent(new CustomEvent('photobooth:video-ready', {
        detail: { blob, info: state.videoInfo },
      }));
    } else {
      state.video = null;
      state.videoInfo = null;
      status = 'error';
      console.warn('[recorder] Recording finished without any data; video skipped.');
    }

    if (recorder) {
      recorder.ondataavailable = null;
      recorder.onstop = null;
      recorder.onerror = null;
    }
    recorder = null;
    chunks = [];
    startedAt = 0;
    cleanupStreamResources();
    notify();
  }

  async function start() {
    if (isRecording() || hasRecorded) return;

    if (!isEnabledSetting(state.settings?.video_enabled)) {
      status = 'disabled';
      notify();
      return;
    }

    if (!isMediaRecorderSupported()) {
      status = 'unsupported';
      notify();
      return;
    }

    selected = pickRecorderMimeType();
    if (!selected) {
      status = 'unsupported';
      notify();
      return;
    }

    if (selected.extension === 'webm') {
      console.warn(WEBM_WARNING);
    }

    const token = startToken;
    status = 'starting';
    notify();

    const canCaptureCanvas = typeof HTMLCanvasElement !== 'undefined'
      && typeof HTMLCanvasElement.prototype.captureStream === 'function';

    let stream = null;

    if (canCaptureCanvas) {
      canvas = document.createElement('canvas');
      const size = computeCanvasSize();
      canvas.width = size.width;
      canvas.height = size.height;
      ctx = canvas.getContext('2d', { alpha: false });
      if (ctx) {
        startDrawLoop();
        stream = canvas.captureStream(FRAME_RATE);
        ownedStream = stream;
      } else {
        canvas = null;
      }
    }

    if (!stream && videoEl?.srcObject) {
      const videoTracks = videoEl.srcObject.getVideoTracks();
      if (videoTracks.length) stream = new MediaStream(videoTracks);
    }

    if (!stream) {
      status = 'error';
      cleanupStreamResources();
      notify();
      return;
    }

    if (isEnabledSetting(state.settings?.video_audio)) {
      const audio = await prepareAudio();
      if (token !== startToken) {
        // Cancelled while the microphone prompt was open.
        cleanupStreamResources();
        status = hasRecorded ? 'ready' : 'idle';
        notify();
        return;
      }
      if (audio) {
        audioTrack = audio.getAudioTracks()[0] || null;
        if (audioTrack) {
          // Mix the mic track into the recorded stream.
          stream = new MediaStream([...stream.getVideoTracks(), audioTrack]);
        }
      }
    }

    const recorderOptions = {
      videoBitsPerSecond: VIDEO_BITS_PER_SECOND,
      ...(audioTrack ? { audioBitsPerSecond: AUDIO_BITS_PER_SECOND } : {}),
    };

    let instance = null;
    try {
      instance = new MediaRecorder(stream, { mimeType: selected.mimeType, ...recorderOptions });
    } catch {
      // Some builds reject explicit codec strings; retry with the default type.
      try {
        instance = new MediaRecorder(stream, recorderOptions);
      } catch (fallbackError) {
        console.warn('[recorder] Could not create MediaRecorder; video will be skipped.', fallbackError);
        status = 'error';
        cleanupStreamResources();
        notify();
        return;
      }
    }

    recorder = instance;
    chunks = [];
    capped = false;
    startedAt = performance.now();

    instance.ondataavailable = (event) => {
      if (event.data && event.data.size > 0) chunks.push(event.data);
    };
    instance.onerror = (event) => {
      console.warn('[recorder] MediaRecorder error', event?.error || event);
    };
    instance.onstop = () => finalize();

    try {
      instance.start(TIMESLICE_MS);
    } catch (error) {
      console.warn('[recorder] Could not start recording; video will be skipped.', error);
      status = 'error';
      recorder = null;
      cleanupStreamResources();
      notify();
      return;
    }

    status = 'recording';
    // Hard 15 s ceiling: a 2 Mbps take stays a few MB, well under the 20 MB
    // validation cap. The setting may lower it, never raise it.
    const maxSeconds = Math.min(15, Math.max(1, Number(state.settings?.video_max_seconds) || FALLBACK_MAX_SECONDS));
    capTimer = setTimeout(() => {
      capped = true;
      console.warn(`[recorder] video_max_seconds (${maxSeconds}s) reached - recording stopped early. `
        + `The video covers only the first ${maxSeconds}s of this session; the file stays a complete, valid container `
        + '(no container headers are rewritten).');
      stop();
    }, maxSeconds * 1000);

    notify();
  }

  function stop() {
    if (!recorder || recorder.state === 'inactive') return;
    try {
      recorder.stop();
    } catch (error) {
      console.warn('[recorder] Failed to stop recording cleanly.', error);
    }
  }

  function cancel() {
    startToken += 1;
    clearCapTimer();

    const instance = recorder;
    recorder = null;
    if (instance) {
      instance.ondataavailable = null;
      instance.onstop = null;
      instance.onerror = null;
      try {
        if (instance.state !== 'inactive') instance.stop();
      } catch {
        // Recorder already inactive.
      }
    }

    chunks = [];
    cleanupStreamResources();
    clearObjectUrl();
    state.video = null;
    state.videoInfo = null;
    hasRecorded = false;
    capped = false;
    selected = null;
    startedAt = 0;
    status = 'idle';
    notify();
  }

  /**
   * Called when the camera screen is left / backgrounded: discards an
   * interrupted take, keeps an already completed one, and frees the mic.
   */
  function release() {
    // Abort a take that is still starting (e.g. waiting on the mic prompt).
    startToken += 1;
    if (isRecording()) {
      cancel();
      return;
    }
    cleanupStreamResources();
    if (!hasRecorded) status = 'idle';
    notify();
  }

  return {
    prepareAudio,
    start,
    stop,
    cancel,
    release,
    isRecording,
    getInfo,
    pickMimeType: pickRecorderMimeType,
  };
}
