import { state, setState, resetPhotos, totalPhotos, hasBoothAccess, clearAccessToken } from './state.js';
import { createCaptureSession } from './session.js';
import { composeFinal, createDummyPhotos, checkFrameOverlay, checkMode4Duplication } from './compose.js';
import { FILTERS, filterCss, normalizeFilter, setForcePixelFallback } from './filters.js';
import { uploadSession, retryUpload, hasPendingUpload } from './upload.js';
import { renderQr, clearQr } from './qr.js';
import { runPrintJob, recordPrint, isTwoUp, buildPrintSheet, clearPrintLayer } from './print.js';
import { initVoucherGate, boothRequiresVoucher } from './voucher.js';
import { initOperatorMode } from './operator.js';

const SCREENS = ['welcome', 'count', 'frame', 'camera', 'next'];

function qs(sel, root = document) { return root.querySelector(sel); }
function qsa(sel, root = document) { return Array.from(root.querySelectorAll(sel)); }

function scaleStage() {
  const stage = qs('[data-kiosk-stage]');
  if (!stage) return;
  const baseWidth = 1280;
  const baseHeight = 720;
  const scale = Math.min(window.innerWidth / baseWidth, window.innerHeight / baseHeight);
  stage.style.setProperty('--stage-scale', String(scale));
}

function showScreen(name) {
  SCREENS.forEach((screen) => {
    const el = qs(`[data-screen="${screen}"]`);
    if (!el) return;
    const active = screen === name;
    el.hidden = !active;
    el.classList.toggle('is-active', active);
  });
  document.body.dataset.screen = name;
}

async function fetchJson(url) {
  const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
  const json = await res.json().catch(() => null);
  if (!res.ok || !json || json.ok !== true) {
    throw new Error(json?.error?.message || `Request gagal (${res.status})`);
  }
  return json.data;
}

function renderBusinessName() {
  qsa('[data-bind="business-name"]').forEach((el) => {
    el.textContent = state.settings.business_name || 'Nama Usaha';
  });
}

/**
 * Show the uploaded business logo in the welcome brandmark. Without a logo the
 * pink dot stays visible, so the screen never looks empty.
 */
function renderLogo() {
  const image = document.querySelector('[data-bind="logo"]');
  if (!image) return;

  const url = state.settings.logo_url || '';
  const brandmark = image.closest('.welcome-brandmark');

  if (!url) {
    image.hidden = true;
    image.removeAttribute('src');
    if (brandmark) brandmark.classList.remove('has-logo');
    return;
  }

  image.src = url;
  image.hidden = false;
  if (brandmark) brandmark.classList.add('has-logo');
}

function setSelectedMode(mode) {
  setState({ mode: Number(mode) === 8 ? 8 : 4 });
  qsa('[data-mode]').forEach((card) => {
    const selected = Number(card.dataset.mode) === state.mode;
    card.classList.toggle('card-selected', selected);
    card.setAttribute('aria-pressed', selected ? 'true' : 'false');
    const old = card.querySelector('.card-check');
    if (selected && !old) {
      const badge = document.createElement('span');
      badge.className = 'card-check';
      badge.setAttribute('aria-hidden', 'true');
      badge.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.2 4.2L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
      card.appendChild(badge);
    } else if (!selected && old) {
      old.remove();
    }
  });
  const next = qs('[data-action="to-frame"]');
  if (next) next.disabled = !state.mode;
}

function getFrameById(id) {
  return state.frames.find((f) => Number(f.id) === Number(id)) || null;
}

function renderFrames() {
  const grid = qs('#frameGrid');
  if (!grid) return;
  grid.innerHTML = '';
  if (!state.frames.length) {
    grid.innerHTML = '<div class="frame-loading text-muted">Belum ada frame aktif.</div>';
    return;
  }

  state.frames.forEach((frame) => {
    const card = document.createElement('div');
    card.className = 'card card-selectable frame-card';
    card.dataset.frameId = String(frame.id);
    card.setAttribute('role', 'button');
    card.setAttribute('tabindex', '0');
    card.setAttribute('aria-pressed', state.frame?.id === frame.id ? 'true' : 'false');
    if (state.frame?.id === frame.id) card.classList.add('card-selected');

    const preview = document.createElement('div');
    preview.className = 'frame-preview';
    const img = document.createElement('img');
    img.className = 'frame-preview-image';
    img.alt = frame.name || 'Frame';
    img.loading = 'lazy';
    img.src = frame.overlay_url || frame.thumb_url || '';
    preview.appendChild(img);

    const body = document.createElement('div');
    body.className = 'frame-card-body';
    const name = document.createElement('h3');
    name.className = 'card-title frame-name';
    name.textContent = frame.name || 'Frame';
    const meta = document.createElement('p');
    meta.className = 'card-desc';
    meta.textContent = (frame.photo_mode || 'both').toString().toUpperCase();
    body.append(name, meta);

    card.append(preview, body);

    const select = () => selectFrame(frame.id);
    card.addEventListener('click', select);
    card.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(); }
    });

    grid.appendChild(card);
  });

  updateFrameNextButton();
}

function updateFrameNextButton() {
  const btn = qs('[data-action="to-camera"]');
  if (btn) btn.disabled = !state.frame;
}

function selectFrame(id) {
  const frame = getFrameById(id);
  state.frame = frame;
  qsa('[data-frame-id]').forEach((card) => {
    const selected = Number(card.dataset.frameId) === Number(id);
    card.classList.toggle('card-selected', selected);
    card.setAttribute('aria-pressed', selected ? 'true' : 'false');
    let check = card.querySelector('.card-check');
    if (selected && !check) {
      check = document.createElement('span');
      check.className = 'card-check';
      check.setAttribute('aria-hidden', 'true');
      check.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.2 4.2L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
      card.appendChild(check);
    } else if (!selected && check) {
      check.remove();
    }
  });
  updateFrameNextButton();
}

async function loadBootData() {
  try {
    const settings = await fetchJson('/api/v1/settings');
    state.settings = { ...state.settings, ...settings };
  } catch (error) {
    console.warn('Gagal memuat settings:', error);
  }
  renderBusinessName();
  renderLogo();

  try {
    const frames = await fetchJson('/api/v1/frames');
    state.frames = Array.isArray(frames) ? frames : [];
  } catch (error) {
    console.warn('Gagal memuat frames:', error);
    state.frames = [];
  }
  renderFrames();
}

function wireCameraSession() {
  const ui = {
    root: qs('[data-screen="camera"]'),
    cameraStage: qs('[data-camera-stage]'),
    reviewStage: qs('[data-review-stage]'),
    video: qs('[data-camera-video]'),
    flash: qs('[data-camera-flash]'),
    countdownWrap: qs('[data-countdown-wrap]'),
    countdownNumber: qs('[data-countdown-number]'),
    progressCircle: qs('[data-countdown-ring]'),
    photoPill: qs('[data-photo-pill]'),
    hint: qs('[data-camera-hint]'),
    slots: qs('[data-photo-slots]'),
    reviewGrid: qs('[data-review-grid]'),
    filterChips: qsa('[data-filter]'),
    shutterBtn: qs('[data-action="shutter"]'),
    tapArea: qs('[data-capture-area]'),
    retryBtn: qs('[data-action="retry-camera"]'),
    errorBox: qs('[data-camera-error]'),
    errorTitle: qs('[data-error-title]'),
    errorMessage: qs('[data-error-message]'),
    retakeAllBtn: qs('[data-action="retake-all"]'),
    nextBtn: qs('[data-action="next-after-review"]'),
    cameraSelect: qs('[data-camera-select]'),
    operatorToggle: qs('[data-action="toggle-operator"]'),
    operatorPanel: qs('[data-operator-panel]'),
    videoDebug: qs('[data-video-debug]'),
    videoDebugMeta: qs('[data-video-debug-meta]'),
    videoDebugPreview: qs('[data-video-debug-preview]'),
  };

  return createCaptureSession(ui, {
    onLeaveToNext: async () => {
      showScreen('next');
      const canvas = await renderResultPreview();
      if (canvas) uploadComposed(canvas);
    },
  });
}

let composeRun = 0;
let captureSession = null;
let voucherGate = null;
let operatorMode = null;
let printCopies = 1;
let printing = false;
let pendingPrintCount = 0;

function setResultStatus(message) {
  const el = qs('[data-result-status]');
  if (!el) return;
  el.textContent = Array.isArray(message) ? message.join('\n') : String(message);
}

function showComposedResult(canvas) {
  const preview = qs('[data-result-preview]');
  if (!preview) return;
  preview.replaceChildren(canvas);
  state.composed = canvas;
  setPrintStatus(null);
  setResultStatus([
    `Kanvas: ${canvas.width}x${canvas.height}`,
    `Mode: ${state.mode} · Filter: ${state.filter}`,
    `Frame: ${state.frame?.name || '-'}`,
  ]);
}

async function renderResultPreview() {
  const preview = qs('[data-result-preview]');
  if (!preview) return null;
  const run = ++composeRun;
  renderUploadUi();

  if (!state.frame) {
    preview.innerHTML = '<p class="result-loading">Pilih frame dulu.</p>';
    setResultStatus('Frame belum dipilih.');
    return null;
  }

  preview.innerHTML = '<p class="result-loading">Menyusun hasil...</p>';

  try {
    const canvas = await composeFinal(state.photos, state.frame, {
      mode: state.mode,
      filter: state.filter,
      businessName: state.settings.business_name || '',
    });
    if (run !== composeRun) return null;
    showComposedResult(canvas);
    return canvas;
  } catch (error) {
    console.error('[compose] Gagal menyusun hasil', error);
    if (run !== composeRun) return null;
    preview.innerHTML = '<p class="result-loading">Gagal menyusun hasil. Coba lagi.</p>';
    setResultStatus(`Error: ${error?.message || error}`);
    return null;
  }
}

function uploadProgressHandler(revision) {
  return (progress) => {
    if (state.upload.revision !== revision || state.upload.status !== 'uploading') return;
    state.upload = { ...state.upload, progress };
    renderUploadUi();
  };
}

function applyUploadSuccess(revision, data) {
  if (state.upload.revision !== revision) return;

  // A voucher token is single-use: the server just consumed it.
  clearAccessToken('voucher');

  state.upload = {
    ...state.upload,
    status: 'saved',
    progress: 100,
    error: null,
    code: data?.code || null,
    downloadUrl: data?.download_url || null,
    videoStatus: data?.video_status || null,
  };
  renderUploadUi();
  setResultStatus([
    `Tersimpan: ${state.upload.code || '-'}`,
    `Video: ${state.upload.videoStatus || 'none'}`,
    `Kedaluwarsa: ${data?.expires_at || '-'}`,
  ]);

  if (data?.code && pendingPrintCount > 0) flushPendingPrints(data.code);
}

function applyUploadFailure(revision, error) {
  if (state.upload.revision !== revision) return;

  state.upload = {
    ...state.upload,
    status: 'failed',
    error: error?.message || 'Gagal menyimpan.',
  };
  renderUploadUi();
  setResultStatus(`Upload gagal: ${state.upload.error}`);
}

async function uploadComposed(canvas) {
  if (!canvas || state.upload.status === 'uploading' || state.upload.status === 'saved') return;

  const revision = state.upload.revision;
  state.upload = { ...state.upload, status: 'uploading', progress: 0, error: null };
  renderUploadUi();

  try {
    const data = await uploadSession(canvas, { onProgress: uploadProgressHandler(revision) });
    applyUploadSuccess(revision, data);
  } catch (error) {
    console.error('[upload] Gagal menyimpan sesi', error);
    applyUploadFailure(revision, error);
  }
}

async function retryUploadNow() {
  if (!state.composed || state.upload.status === 'uploading' || state.upload.status === 'saved') return;

  const revision = state.upload.revision;
  state.upload = { ...state.upload, status: 'uploading', progress: 0, error: null };
  renderUploadUi();

  try {
    const data = hasPendingUpload()
      ? await retryUpload({ onProgress: uploadProgressHandler(revision) })
      : await uploadSession(state.composed, { onProgress: uploadProgressHandler(revision) });
    applyUploadSuccess(revision, data);
  } catch (error) {
    console.error('[upload] Retry gagal', error);
    applyUploadFailure(revision, error);
  }
}

function downloadBaseUrl() {
  const configured = String(state.settings.public_base_url || '').trim().replace(/\/+$/, '');
  if (configured) return configured;
  if (typeof window !== 'undefined' && window.location?.origin) return window.location.origin;
  return '';
}

function downloadUrlFor(code) {
  const base = downloadBaseUrl();
  return code && base ? `${base}/d/${code}` : '';
}

function currentVideoStatus() {
  const fromServer = state.upload?.videoStatus;
  if (fromServer) return fromServer;
  // The browser records the final file; the server stores it as-is, so a
  // recorded video is downloadable immediately (no processing step).
  return state.video ? 'ready' : 'none';
}

function videoPlaybackUrl() {
  try {
    return captureSession?.recorder?.getInfo()?.url || '';
  } catch {
    return '';
  }
}

function videoSecondsLabel() {
  const seconds = Math.round(Number(state.videoInfo?.duration) || 0);
  return seconds > 0 ? `${seconds} dtk` : '';
}

function setPrintCopies(next) {
  printCopies = Math.min(4, Math.max(1, Number(next) || 1));

  const value = qs('[data-print-copies]');
  if (value) value.textContent = String(printCopies);

  const modalCopies = qs('[data-print-modal-copies]');
  if (modalCopies) modalCopies.textContent = String(printCopies);

  qsa('[data-action="copies-minus"]').forEach((btn) => { btn.disabled = printCopies <= 1; });
  qsa('[data-action="copies-plus"]').forEach((btn) => { btn.disabled = printCopies >= 4; });
}

function setPrintStatus(message, tone = 'info') {
  const el = qs('[data-print-status]');
  if (!el) return;
  el.hidden = !message;
  el.textContent = message || '';
  el.dataset.state = tone;
}

function isSettingOn(value) {
  return value === true || value === 1 || value === '1' || value === 'true';
}

function renderResultQr(saved, code) {
  const qr = qs('[data-result-qr]');
  if (!qr) return;

  const target = saved ? downloadUrlFor(code) : '';

  if (target) {
    if (qr.dataset.qrText !== target) renderQr(qr, target);
    return;
  }

  clearQr(qr);
  const placeholder = document.createElement('span');
  placeholder.className = 'result-qr-placeholder';
  placeholder.dataset.resultQrPlaceholder = '';
  placeholder.textContent = state.upload.status === 'failed' ? 'QR belum tersedia' : 'Menyiapkan QR...';
  qr.appendChild(placeholder);
}

function renderResultUi() {
  const upload = state.upload;
  const saved = upload.status === 'saved' && Boolean(upload.code);
  const status = currentVideoStatus();
  const hasVideo = Boolean(state.video) || status !== 'none';

  qsa('[data-action="result-retake"], [data-action="result-done"]').forEach((btn) => {
    btn.disabled = !saved;
  });

  const printBtn = qs('[data-action="print"]');
  if (printBtn) printBtn.disabled = !state.composed || printing;

  const printNote = qs('[data-print-note]');
  if (printNote) {
    if (isTwoUp(state.frame)) printNote.textContent = 'Strip dicetak 2× berdampingan.';
    else if (Number(state.mode) === 8) printNote.textContent = 'Satu lembar 8 pose tanpa margin.';
    else printNote.textContent = 'Satu lembar berisi 2 strip kembar.';
  }

  const codeEl = qs('[data-result-code]');
  if (codeEl) codeEl.textContent = upload.code || '—';

  const hint = qs('[data-result-qr-hint]');
  if (hint) {
    if (saved) hint.textContent = 'Buka kamera ponsel lalu arahkan ke QR.';
    else if (upload.status === 'failed') hint.textContent = 'Foto belum tersimpan. Coba lagi.';
    else hint.textContent = 'Tautan aktif setelah foto tersimpan.';
  }

  renderResultQr(saved, upload.code);

  const retention = qs('[data-result-retention-days]');
  if (retention) {
    const days = Math.max(1, Number(state.settings.retention_days) || 7);
    retention.textContent = String(days);
  }

  const videoChip = qs('[data-result-video-chip]');
  if (videoChip) {
    videoChip.hidden = !hasVideo;
    const duration = videoSecondsLabel();
    videoChip.textContent = duration ? `Video ${duration}` : 'Video sesi';
  }

  const videoCard = qs('[data-result-video-card]');
  if (videoCard) videoCard.hidden = !hasVideo;

  const thumb = qs('[data-result-video-thumb]');
  if (thumb) {
    if (!hasVideo) {
      thumb.removeAttribute('src');
    } else if (!thumb.getAttribute('src')) {
      const source = state.photos.find(Boolean) || state.composed;
      if (source && typeof source.toDataURL === 'function') {
        thumb.src = source.toDataURL('image/jpeg', 0.72);
      }
    }
  }

  const meta = qs('[data-result-video-meta]');
  if (meta) meta.textContent = videoSecondsLabel() || 'Video sesi';

  const videoState = qs('[data-result-video-status]');
  if (videoState) {
    if (status === 'ready') videoState.textContent = 'Siap diunduh lewat tautan.';
    else videoState.textContent = 'Siap diputar.';
  }

  const playBtn = qs('[data-action="play-video"]');
  if (playBtn) playBtn.disabled = !videoPlaybackUrl();
}

function goToReview() {
  captureSession?.leave();
  captureSession?.showReview();
  showScreen('camera');
}

function closeVideoModal() {
  const modal = qs('[data-video-modal]');
  const player = qs('[data-video-player]');

  if (player) {
    player.pause();
    player.removeAttribute('src');
    player.load();
  }

  if (modal?.open) modal.close();
}

function openVideoModal() {
  const modal = qs('[data-video-modal]');
  const player = qs('[data-video-player]');
  const url = videoPlaybackUrl();

  if (!modal || !player || !url) return;

  player.src = url;
  if (typeof modal.showModal === 'function') modal.showModal();
  else modal.hidden = false;

  player.play().catch(() => {});
}

/** Shared reset: stop media, drop the session, return to the welcome screen. */
function resetBoothState() {
  closeVideoModal();
  closePrintReview();
  clearPrintLayer();
  pendingPrintCount = 0;
  setPrintStatus(null);
  captureSession?.leave();
  captureSession?.recorder?.cancel();
  captureSession?.setFilter('normal');

  setState({
    mode: 4,
    frame: null,
    photos: [],
    video: null,
    videoInfo: null,
    composed: null,
  });
  resetPhotos();
  setSelectedMode(4);
  setPrintCopies(state.settings.print_copies_default || 1);

  const preview = qs('[data-result-preview]');
  if (preview) preview.innerHTML = '<p class="result-loading">Menyusun hasil...</p>';

  setResultStatus('Belum ada hasil.');
  renderUploadUi();
  showScreen('welcome');
}

function finishSession() {
  if (state.upload.status !== 'saved') return;

  clearAccessToken('voucher');
  resetBoothState();
  voucherGate?.refresh();
}

/** Operator "mulai ulang": same reset without requiring a saved upload. */
function restartSession() {
  // Never throw away a session that is still uploading.
  if (state.upload.status === 'uploading') return false;

  resetBoothState();
  voucherGate?.refresh();
  return true;
}

function renderUploadUi() {
  const root = qs('[data-upload-status]');
  if (!root) return;

  const upload = state.upload;
  root.dataset.state = upload.status;

  const text = qs('[data-upload-status-text]', root);
  const bar = qs('[data-upload-progress-bar]', root);
  const retryBtn = qs('[data-action="retry-upload"]', root);
  const code = qs('[data-upload-code]', root);

  const percent = Math.max(0, Math.min(100, Number(upload.progress) || 0));
  if (bar) bar.style.width = `${percent}%`;

  if (text) {
    if (upload.status === 'uploading') text.textContent = `Menyimpan foto... ${percent}%`;
    else if (upload.status === 'saved') text.textContent = 'Foto tersimpan. QR siap dipindai.';
    else if (upload.status === 'failed') text.textContent = `Gagal menyimpan. ${upload.error || ''}`.trim();
    else text.textContent = 'Menyiapkan hasil...';
  }

  if (retryBtn) retryBtn.hidden = upload.status !== 'failed';

  if (code) {
    const saved = upload.status === 'saved' && Boolean(upload.code);
    code.hidden = !saved;
    code.textContent = saved ? `Kode unduhan: ${upload.code}` : '';
  }

  renderResultUi();
}

function openPrintReview() {
  if (!state.composed) return;

  const modal = qs('[data-print-modal]');
  const preview = qs('[data-print-preview]');
  if (!modal || !preview) return;

  const img = document.createElement('img');
  img.src = buildPrintSheet(state.composed, { frame: state.frame }).toDataURL('image/jpeg', 0.9);
  img.alt = 'Pratinjau cetak 4×6';
  preview.replaceChildren(img);

  const copies = qs('[data-print-modal-copies]');
  if (copies) copies.textContent = String(printCopies);

  if (typeof modal.showModal === 'function') modal.showModal();
  else modal.hidden = false;
}

function closePrintReview() {
  const modal = qs('[data-print-modal]');
  const preview = qs('[data-print-preview]');
  if (preview) preview.replaceChildren();
  if (modal?.open) modal.close();
  else if (modal) modal.hidden = true;
}

/**
 * Prints that happen before the upload returns a code are queued so the
 * server counter can still be updated once the session is saved.
 */
async function flushPendingPrints(code) {
  if (!code || pendingPrintCount <= 0) return;

  let remaining = pendingPrintCount;
  pendingPrintCount = 0;

  while (remaining > 0) {
    const copies = Math.min(4, remaining);

    try {
      await recordPrint(code, copies);
      remaining -= copies;
    } catch (error) {
      console.warn('[print] Gagal mencatat cetak tertunda', error);
      pendingPrintCount += remaining;
      return;
    }
  }

  setPrintStatus('Cetak tercatat.', 'success');
}

async function startPrint() {
  if (!state.composed || printing) return;

  printing = true;
  closePrintReview();
  setPrintStatus(`Menyiapkan ${printCopies} salinan...`, 'info');
  renderResultUi();

  try {
    const { copies } = await runPrintJob(state.composed, {
      copies: printCopies,
      frame: state.frame,
    });

    if (state.upload.status === 'saved' && state.upload.code) {
      try {
        await recordPrint(state.upload.code, copies);
        setPrintStatus(`Cetak ${copies} salinan tercatat.`, 'success');
      } catch (error) {
        console.warn('[print] Gagal mencatat cetak', error);
        setPrintStatus('Cetak terkirim, tetapi penghitung gagal diperbarui.', 'error');
      }
    } else {
      pendingPrintCount += copies;
      setPrintStatus(`Mencetak ${copies} salinan.`, 'success');
    }
  } catch (error) {
    console.error('[print] Gagal mencetak', error);
    setPrintStatus(error?.message || 'Gagal mencetak.', 'error');
  } finally {
    printing = false;
    renderResultUi();
  }
}

async function renderDummyResult(mode) {
  if (!state.frame) {
    setResultStatus('Pilih frame dulu di layar frame.');
    return;
  }

  const run = ++composeRun;
  const preview = qs('[data-result-preview]');
  if (preview) preview.innerHTML = '<p class="result-loading">Menyusun dummy...</p>';

  try {
    const canvas = await composeFinal(createDummyPhotos(mode), state.frame, {
      mode,
      filter: state.filter,
      businessName: state.settings.business_name || '',
    });
    if (run !== composeRun) return;
    showComposedResult(canvas);

    if (Number(mode) === 8) {
      setResultStatus([
        'Dummy 8: 8 pose unik (row*2+col).',
        `Kanvas: ${canvas.width}x${canvas.height}`,
        `Frame: ${state.frame.name}`,
      ]);
    } else {
      const issues = checkMode4Duplication(canvas, state.frame);
      setResultStatus(issues.length
        ? ['Dummy 4: GAGAL', ...issues]
        : ['Dummy 4: OK - kolom kiri = kanan.', `Kanvas: ${canvas.width}x${canvas.height}`]);
    }
  } catch (error) {
    console.error('[compose] Dummy gagal', error);
    if (run !== composeRun) return;
    setResultStatus(`Error dummy: ${error?.message || error}`);
  }
}

async function runFrameChecks() {
  if (!state.frames.length) {
    setResultStatus('Belum ada frame aktif.');
    return;
  }

  setResultStatus('Memeriksa overlay 6 frame...');

  const results = [];
  for (const frame of state.frames) {
    // Sequential keeps memory pressure low on iPad.
    results.push(await checkFrameOverlay(frame));
  }

  setResultStatus(results.map((result) => (
    result.ok ? `OK    ${result.name}` : `GAGAL ${result.name}: ${result.issues.join('; ')}`
  )));

  console.table(results.map((result) => ({
    frame: result.name,
    ok: result.ok,
    issues: result.issues.join('; '),
  })));
}

function wireResultScreen() {
  qs('[data-action="toggle-result-debug"]')?.addEventListener('click', (e) => {
    e.preventDefault();
    const panel = qs('[data-result-panel]');
    if (!panel) return;
    panel.hidden = !panel.hidden;
    if (!panel.hidden && !state.composed) setResultStatus('Belum ada hasil.');
  });

  qs('[data-action="dummy-4"]')?.addEventListener('click', (e) => { e.preventDefault(); renderDummyResult(4); });
  qs('[data-action="dummy-8"]')?.addEventListener('click', (e) => { e.preventDefault(); renderDummyResult(8); });
  qs('[data-action="compose-again"]')?.addEventListener('click', (e) => { e.preventDefault(); renderResultPreview(); });
  qs('[data-action="retry-upload"]')?.addEventListener('click', (e) => { e.preventDefault(); retryUploadNow(); });
  qs('[data-action="check-frames"]')?.addEventListener('click', (e) => { e.preventDefault(); runFrameChecks(); });

  qs('[data-action="result-retake"]')?.addEventListener('click', (e) => {
    e.preventDefault();
    if (state.upload.status !== 'saved') return;
    goToReview();
  });
  qs('[data-action="result-done"]')?.addEventListener('click', (e) => {
    e.preventDefault();
    finishSession();
  });

  qs('[data-action="copies-minus"]')?.addEventListener('click', (e) => { e.preventDefault(); setPrintCopies(printCopies - 1); });
  qs('[data-action="copies-plus"]')?.addEventListener('click', (e) => { e.preventDefault(); setPrintCopies(printCopies + 1); });

  qs('[data-action="print"]')?.addEventListener('click', (e) => {
    e.preventDefault();
    if (isSettingOn(state.settings.review_before_print)) openPrintReview();
    else startPrint();
  });
  qs('[data-action="confirm-print"]')?.addEventListener('click', (e) => { e.preventDefault(); startPrint(); });
  qs('[data-action="cancel-print"]')?.addEventListener('click', (e) => { e.preventDefault(); closePrintReview(); });

  const printModal = qs('[data-print-modal]');
  printModal?.addEventListener('click', (e) => {
    if (e.target === printModal) closePrintReview();
  });
  printModal?.addEventListener('close', () => {
    const preview = qs('[data-print-preview]');
    if (preview) preview.replaceChildren();
  });

  qs('[data-action="play-video"]')?.addEventListener('click', (e) => { e.preventDefault(); openVideoModal(); });
  qs('[data-action="close-video"]')?.addEventListener('click', (e) => { e.preventDefault(); closeVideoModal(); });

  const modal = qs('[data-video-modal]');
  modal?.addEventListener('click', (e) => {
    if (e.target === modal) closeVideoModal();
  });
  modal?.addEventListener('close', () => {
    const player = qs('[data-video-player]');
    if (!player) return;
    player.pause();
    player.removeAttribute('src');
    player.load();
  });

  setPrintCopies(printCopies);
}

function wireNavigation(session) {
  qs('[data-action="start"]')?.addEventListener('click', () => {
    // Voucher mode blocks the start button until a code (or an operator
    // unlock) is held. The keypad sits on the same screen.
    if (boothRequiresVoucher() && !hasBoothAccess()) {
      voucherGate?.showHint('Masukkan kode voucher dulu untuk memulai sesi.');
      return;
    }
    showScreen('count');
  });

  qs('[data-action="back-to-welcome"]')?.addEventListener('click', () => showScreen('welcome'));
  qs('[data-action="back-to-count"]')?.addEventListener('click', () => showScreen('count'));

  qsa('[data-mode]').forEach((card) => {
    card.addEventListener('click', () => {
      setSelectedMode(card.dataset.mode);
    });
    card.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setSelectedMode(card.dataset.mode); }
    });
  });

  qs('[data-action="to-frame"]')?.addEventListener('click', () => {
    if (!state.mode) return;
    renderFrames();
    showScreen('frame');
  });

  qs('[data-action="back-to-frame"]')?.addEventListener('click', () => {
    session.leave();
    showScreen('frame');
  });

  qs('[data-action="to-camera"]')?.addEventListener('click', async () => {
    if (!state.frame) return;
    if (state.photos.length !== totalPhotos()) {
      resetPhotos();
      state.photos = Array.from({ length: totalPhotos() }, () => null);
    }
    showScreen('camera');
    await session.open();
  });

  qsa('[data-action="back-to-review"]').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      goToReview();
    });
  });
}

async function bootstrap() {
  scaleStage();
  window.addEventListener('resize', scaleStage);
  window.addEventListener('orientationchange', scaleStage);

  renderBusinessName();
  setSelectedMode(state.mode);

  captureSession = wireCameraSession();
  wireNavigation(captureSession);
  wireResultScreen();

  voucherGate = initVoucherGate({
    onUnlocked: () => showScreen('count'),
  });

  operatorMode = initOperatorMode({
    session: captureSession,
    onStartSession: () => {
      voucherGate?.refresh();
      showScreen('count');
    },
    onRestartSession: () => restartSession(),
    onLocked: () => voucherGate?.refresh(),
  });

  await loadBootData();
  voucherGate.refresh();
  setPrintCopies(state.settings.print_copies_default || 1);

  window.__photobooth = {
    state,
    session: captureSession,
    access: { voucher: voucherGate, operator: operatorMode },
    showScreen,
    renderResultPreview,
    setFilter: (name) => captureSession.setFilter(name),
    debug: {
      composeFinal,
      createDummyPhotos,
      checkFrameOverlay,
      checkMode4Duplication,
      renderDummy: renderDummyResult,
      checkFrames: runFrameChecks,
      print: { start: startPrint, recordPrint, isTwoUp, runPrintJob },
      filters: { FILTERS, filterCss, normalizeFilter, setForcePixelFallback },
    },
  };
  document.documentElement.dataset.appReady = 'true';
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootstrap);
} else {
  bootstrap();
}