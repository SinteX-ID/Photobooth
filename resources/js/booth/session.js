import { state, setCapture, totalPhotos, resetPhotos, resetUpload } from './state.js';
import {
  startCamera,
  stopCamera,
  listCameras,
  mapCameraError,
  getRememberedDeviceId,
  rememberDeviceId,
  forgetDeviceId,
} from './camera.js';
import { createSessionRecorder } from './recorder.js';
import { normalizeFilter, filterCss } from './filters.js';

const RING_CIRCUMFERENCE = 2 * Math.PI * 54;

export function createCaptureSession(ui, { onLeaveToNext } = {}) {
  const streamRef = { current: null };
  let countdownTimer = null;
  let busy = false;
  let shutterAudio = null;

  const recorder = createSessionRecorder({
    videoEl: ui.video,
    onChange: () => refreshVideoDebug(),
  });

  function clearCountdown() {
    if (countdownTimer) {
      clearInterval(countdownTimer);
      countdownTimer = null;
    }
  }

  function requiredCount() {
    return totalPhotos();
  }

  function capturedCount() {
    return state.photos.filter(Boolean).length;
  }

  function nextEmptyIndex() {
    for (let i = 0; i < requiredCount(); i += 1) {
      if (!state.photos[i]) return i;
    }
    return -1;
  }

  function setError(error) {
    const mapped = error ? mapCameraError(error) : null;
    setCapture({ status: 'error', error: mapped, countdownValue: 0 });
    render();
  }

  function clearError() {
    setCapture({ error: null });
  }

  function formatBytes(bytes) {
    const value = Number(bytes) || 0;
    if (value <= 0) return '0 KB';
    if (value < 1024 * 1024) return `${Math.max(1, Math.round(value / 1024))} KB`;
    return `${(value / (1024 * 1024)).toFixed(1)} MB`;
  }

  // Only visible from the hidden operator menu (gear icon).
  function refreshVideoDebug() {
    if (!ui.videoDebug || !ui.videoDebugMeta) return;
    const info = recorder.getInfo();
    const lines = [];

    if (info.active) {
      lines.push(`Merekam: ${info.mimeType || 'video'}`);
    } else if (!info.enabled) {
      lines.push('Video: dinonaktifkan (video_enabled=0)');
    } else if (info.status === 'unsupported' || !info.supported) {
      lines.push('Video: tidak didukung browser ini');
    } else if (info.status === 'ready' && info.mimeType) {
      const extension = info.extension ? ` (${info.extension})` : '';
      lines.push(`Mime: ${info.mimeType}${extension}`);
      lines.push(`Ukuran: ${formatBytes(info.size)} · Durasi: ${info.duration ? `${info.duration.toFixed(1)} s` : '—'}`);
      lines.push(`Audio: ${info.audio ? 'ya' : 'tidak'}`);
      if (info.capped) lines.push('Dihentikan lebih awal (batas video_max_seconds).');
    } else {
      lines.push('Video: belum ada');
    }

    ui.videoDebugMeta.textContent = lines.join('\n');

    if (ui.videoDebugPreview) {
      if (info.url) {
        if (ui.videoDebugPreview.getAttribute('src') !== info.url) {
          ui.videoDebugPreview.src = info.url;
        }
        ui.videoDebugPreview.hidden = false;
      } else {
        ui.videoDebugPreview.hidden = true;
        ui.videoDebugPreview.removeAttribute('src');
      }
    }
  }

  function updateProgressRing(secondsLeft, totalSeconds) {
    const circle = ui.progressCircle;
    if (!circle) return;
    const ratio = totalSeconds > 0 ? Math.max(0, Math.min(1, secondsLeft / totalSeconds)) : 0;
    const offset = RING_CIRCUMFERENCE * (1 - ratio);
    circle.style.strokeDasharray = String(RING_CIRCUMFERENCE);
    circle.style.strokeDashoffset = String(offset);
  }

  function renderSlots() {
    ui.slots.innerHTML = '';
    const count = requiredCount();
    for (let i = 0; i < count; i += 1) {
      const slot = document.createElement('button');
      slot.type = 'button';
      slot.className = 'thumb-slot';
      slot.dataset.index = String(i);
      const filled = Boolean(state.photos[i]);
      slot.setAttribute('aria-label', filled ? `Foto ${i + 1} sudah diambil` : `Slot foto ${i + 1} kosong`);
      if (state.capture.targetIndex === i) slot.classList.add('is-target');
      if (filled) {
        slot.classList.add('is-filled');
        const img = document.createElement('img');
        img.src = state.photos[i].toDataURL('image/jpeg', 0.88);
        img.alt = `Foto ${i + 1}`;
        img.draggable = false;
        slot.appendChild(img);
      } else {
        const span = document.createElement('span');
        span.className = 'thumb-slot-num';
        span.textContent = String(i + 1);
        slot.appendChild(span);
      }
      // Slots are indicators during capture; retake is done from review grid.
      slot.disabled = true;
      ui.slots.appendChild(slot);
    }
  }

  function renderReviewGrid() {
    ui.reviewGrid.innerHTML = '';
    const count = requiredCount();
    for (let i = 0; i < count; i += 1) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'review-photo';
      btn.dataset.index = String(i);
      btn.setAttribute('aria-label', `Ambil ulang foto ${i + 1}`);
      if (state.photos[i]) {
        const img = document.createElement('img');
        img.src = state.photos[i].toDataURL('image/jpeg', 0.92);
        img.alt = `Foto ${i + 1}`;
        img.draggable = false;
        btn.appendChild(img);
      } else {
        const empty = document.createElement('div');
        empty.className = 'review-photo-empty';
        empty.textContent = `Foto ${i + 1}`;
        btn.appendChild(empty);
      }
      const badge = document.createElement('span');
      badge.className = 'review-photo-badge';
      badge.textContent = `#${i + 1}`;
      btn.appendChild(badge);
      const hint = document.createElement('span');
      hint.className = 'review-photo-retake';
      hint.textContent = 'Ambil ulang';
      btn.appendChild(hint);
      btn.addEventListener('click', () => retakePhoto(i));
      ui.reviewGrid.appendChild(btn);
    }

    // 8-photo sessions need shorter cards so the review + chips fit the stage.
    ui.reviewGrid.classList.toggle('is-dense', count > 4);
  }

  function currentDisplayIndex() {
    const count = requiredCount();
    const next = nextEmptyIndex();
    if (state.capture.status === 'review') return count;
    if (state.capture.targetIndex != null) return state.capture.targetIndex + 1;
    if (next === -1) return count;
    return next + 1;
  }

  /**
   * Live preview only: CSS filters are GPU work, no re-render and no re-encode.
   * The pixels are only filtered once, in composeFinal().
   */
  function applyFilterPreview() {
    const css = filterCss(state.filter);

    (ui.filterChips || []).forEach((chip) => {
      const active = chip.dataset.filter === normalizeFilter(state.filter);
      chip.classList.toggle('is-active', active);
      chip.setAttribute('aria-pressed', active ? 'true' : 'false');
    });

    ui.reviewGrid?.querySelectorAll('img').forEach((img) => {
      img.style.filter = css;
    });
  }

  function setFilter(name) {
    const next = normalizeFilter(name);
    if (next !== state.filter) resetUpload();
    state.filter = next;
    applyFilterPreview();
    return state.filter;
  }

  function render() {
    const count = requiredCount();
    ui.photoPill.textContent = `Foto ${currentDisplayIndex()} dari ${count}`;
    ui.hint.textContent = state.capture.status === 'countdown'
      ? 'Tahan pose...'
      : state.capture.status === 'capturing'
        ? 'Mengambil foto...'
        : state.capture.status === 'review'
          ? 'Periksa hasil foto kamu. Ketuk foto untuk ambil ulang.'
          : state.capture.status === 'error'
            ? 'Periksa kamera lalu coba lagi.'
            : 'Ketuk layar untuk foto';

    ui.countdownWrap.hidden = state.capture.status !== 'countdown';
    ui.countdownNumber.textContent = state.capture.countdownValue > 0 ? String(state.capture.countdownValue) : '';
    ui.shutterBtn.disabled = state.capture.status !== 'ready';
    ui.tapArea.dataset.captureState = state.capture.status;
    ui.errorBox.hidden = !state.capture.error;
    ui.retryBtn.style.display = state.capture.error ? '' : 'none';
    if (state.capture.error) {
      ui.errorTitle.textContent = state.capture.error.title;
      ui.errorMessage.textContent = state.capture.error.message;
    }

    const review = state.capture.status === 'review';
    ui.cameraStage.hidden = review;
    ui.reviewStage.hidden = !review;
    ui.nextBtn.disabled = capturedCount() < count;

    renderSlots();
    renderReviewGrid();
    applyFilterPreview();
  }

  async function refreshCameraList() {
    try {
      const cameras = await listCameras();
      const current = ui.cameraSelect.value || getRememberedDeviceId() || state.cameraDeviceId || '';
      ui.cameraSelect.innerHTML = '';
      const placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = cameras.length ? 'Kamera otomatis' : 'Tidak ada kamera terdeteksi';
      ui.cameraSelect.appendChild(placeholder);
      cameras.forEach((cam, index) => {
        const opt = document.createElement('option');
        opt.value = cam.deviceId;
        opt.textContent = cam.label || `Kamera ${index + 1}`;
        ui.cameraSelect.appendChild(opt);
      });
      if (current && Array.from(ui.cameraSelect.options).some((o) => o.value === current)) {
        ui.cameraSelect.value = current;
      }
    } catch {
      // ignore (labels may be unavailable before permission)
    }
  }

  async function ensureCamera() {
    clearCountdown();
    busy = false;
    clearError();
    setCapture({ status: 'idle', countdownValue: 0 });
    render();
    try {
      await startCamera({
        videoEl: ui.video,
        streamRef,
        deviceId: ui.cameraSelect.value || getRememberedDeviceId() || state.cameraDeviceId || '',
      });
      await refreshCameraList();
      // Pre-warm the mic when video_audio=1 so the prompt does not interrupt a take.
      recorder.prepareAudio();
      setCapture({ status: 'ready', error: null });
      render();
    } catch (error) {
      stopCamera(ui.video, streamRef);
      setError(error);
    }
  }

  function playShutter() {
    try {
      if (!shutterAudio) {
        shutterAudio = new Audio('/sounds/shutter.mp3');
        shutterAudio.preload = 'auto';
      }
      shutterAudio.currentTime = 0;
      const p = shutterAudio.play();
      if (p && typeof p.catch === 'function') p.catch(() => {});
    } catch {
      // Missing/blocked audio is non-fatal.
    }
  }

  function captureFrame() {
    const video = ui.video;
    const w = video.videoWidth || 1920;
    const h = video.videoHeight || 1080;
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    if (!ctx) throw new Error('Canvas context unavailable');
    // Captured pixels are NOT mirrored (preview mirror is CSS-only).
    ctx.drawImage(video, 0, 0, w, h);
    return canvas;
  }

  function flash() {
    ui.flash.classList.remove('is-active');
    void ui.flash.offsetWidth; // reflow
    ui.flash.classList.add('is-active');
  }

  function finishCapture() {
    busy = false;
    clearCountdown();
    const count = requiredCount();
    if (capturedCount() >= count && nextEmptyIndex() === -1) {
      recorder.stop();
      showReview();
    } else {
      setCapture({ status: 'ready', countdownValue: 0, targetIndex: null });
      render();
    }
  }

  function doCapture() {
    if (state.capture.status !== 'countdown') return;
    setCapture({ status: 'capturing', countdownValue: 0 });
    render();
    try {
      flash();
      playShutter();
      const canvas = captureFrame();
      const targetIndex = state.capture.targetIndex;
      if (targetIndex != null && targetIndex >= 0 && targetIndex < requiredCount()) {
        state.photos[targetIndex] = canvas;
      } else {
        const idx = nextEmptyIndex();
        if (idx !== -1) state.photos[idx] = canvas;
      }
      resetUpload();
    } catch (error) {
      console.error(error);
      busy = false;
      setCapture({ status: 'ready', countdownValue: 0, targetIndex: null });
      render();
      return;
    }
    setTimeout(finishCapture, 180);
  }

  function startCountdown() {
    if (busy) return;
    if (state.capture.status !== 'ready') return;
    const next = nextEmptyIndex();
    if (state.capture.targetIndex == null && next === -1) {
      showReview();
      return;
    }
    busy = true;
    clearError();
    // One take per run: starts with the first countdown, stops after the last photo.
    if (state.capture.targetIndex == null && capturedCount() === 0) {
      recorder.start();
    }
    const total = Math.max(1, Number(state.settings.countdown_seconds || 3));
    let remaining = total;
    setCapture({ status: 'countdown', countdownValue: remaining });
    updateProgressRing(remaining, total);
    render();

    countdownTimer = setInterval(() => {
      remaining -= 1;
      if (remaining > 0) {
        setCapture({ status: 'countdown', countdownValue: remaining });
        updateProgressRing(remaining, total);
        render();
        return;
      }
      clearCountdown();
      updateProgressRing(0, total);
      setCapture({ countdownValue: 0 });
      render();
      doCapture();
    }, 1000);
  }

  function showReview() {
    clearCountdown();
    busy = false;
    recorder.stop();
    refreshVideoDebug();
    stopCamera(ui.video, streamRef); // stop tracks when leaving camera screen to review
    setCapture({ status: 'review', countdownValue: 0, targetIndex: null, error: null });
    render();
  }

  async function retakePhoto(index) {
    if (index < 0 || index >= requiredCount()) return;
    clearCountdown();
    busy = false;
    resetUpload();
    setCapture({ status: 'idle', targetIndex: index, countdownValue: 0, error: null });
    ui.reviewStage.hidden = true;
    ui.cameraStage.hidden = false;
    render();
    await ensureCamera();
  }

  async function retakeAll() {
    clearCountdown();
    busy = false;
    recorder.cancel();
    resetPhotos();
    state.photos = Array.from({ length: requiredCount() }, () => null);
    setCapture({ status: 'idle', targetIndex: null, countdownValue: 0, error: null });
    ui.reviewStage.hidden = true;
    ui.cameraStage.hidden = false;
    render();
    await ensureCamera();
  }

  async function open() {
    ui.cameraStage.hidden = false;
    ui.reviewStage.hidden = true;
    state.photos = Array.from({ length: requiredCount() }, (_, i) => state.photos[i] || null);
    setCapture({ status: 'idle', targetIndex: null, countdownValue: 0, error: null });
    render();
    await refreshCameraList();
    await ensureCamera();
  }

  function leave() {
    clearCountdown();
    busy = false;
    recorder.release();
    stopCamera(ui.video, streamRef);
    setCapture({ status: 'idle', countdownValue: 0, targetIndex: null, error: null });
    render();
  }

  /** Remember a camera choice and restart the preview when it is running. */
  function setCamera(deviceId) {
    const value = String(deviceId || '');
    if (value) rememberDeviceId(value);
    else forgetDeviceId();

    if (ui.cameraSelect) ui.cameraSelect.value = value;

    // Only touch the stream when the camera screen is actually live.
    if (state.capture.status === 'ready') ensureCamera();
  }

  function getCameraDeviceId() {
    return ui.cameraSelect?.value || getRememberedDeviceId() || state.cameraDeviceId || '';
  }

  function bind() {
    ui.shutterBtn.addEventListener('click', (e) => {
      e.preventDefault();
      startCountdown();
    });
    ui.tapArea.addEventListener('click', (e) => {
      if (e.target.closest('[data-action]') || e.target.closest('select') || e.target.closest('button') || e.target.closest('.camera-operator')) return;
      if (state.capture.status !== 'ready') return;
      startCountdown();
    });
    ui.retryBtn.addEventListener('click', (e) => { e.preventDefault(); ensureCamera(); });
    ui.retakeAllBtn.addEventListener('click', (e) => { e.preventDefault(); retakeAll(); });
    ui.nextBtn.addEventListener('click', (e) => {
      e.preventDefault();
      if (capturedCount() < requiredCount()) return;
      if (typeof onLeaveToNext === 'function') onLeaveToNext();
    });
    ui.cameraSelect.addEventListener('change', async () => {
      // Same persistence path as setCamera() so the operator menu and the
      // on-screen select cannot disagree.
      if (ui.cameraSelect.value) rememberDeviceId(ui.cameraSelect.value);
      else forgetDeviceId();

      if (state.capture.status !== 'countdown' && state.capture.status !== 'capturing') {
        await ensureCamera();
      }
    });
    ui.operatorToggle.addEventListener('click', (e) => {
      e.preventDefault();
      ui.operatorPanel.hidden = !ui.operatorPanel.hidden;
      if (!ui.operatorPanel.hidden) {
        refreshCameraList();
        refreshVideoDebug();
      }
    });

    (ui.filterChips || []).forEach((chip) => {
      chip.addEventListener('click', (e) => {
        e.preventDefault();
        setFilter(chip.dataset.filter);
      });
    });

    document.addEventListener('visibilitychange', () => {
      if (document.hidden && state.capture.status !== 'review') {
        clearCountdown();
        busy = false;
        recorder.release();
        stopCamera(ui.video, streamRef);
        setCapture({ status: 'idle', countdownValue: 0 });
        render();
      } else if (!document.hidden && !ui.cameraStage.hidden && state.capture.status === 'idle' && !state.capture.error) {
        ensureCamera();
      }
    });

    window.addEventListener('beforeunload', () => {
      recorder.cancel();
      stopCamera(ui.video, streamRef);
    });
  }

  bind();
  refreshVideoDebug();
  render();

  return { open, leave, ensureCamera, showReview, recorder, setFilter, setCamera, getCameraDeviceId };

}