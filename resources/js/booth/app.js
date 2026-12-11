import { state, setState, resetPhotos, totalPhotos } from './state.js';
import { createCaptureSession } from './session.js';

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
    onLeaveToNext: () => {
      showScreen('next');
    },
  });
}

function wireNavigation(session) {
  qs('[data-action="start"]')?.addEventListener('click', () => {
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

  qs('[data-action="back-to-review"]')?.addEventListener('click', async () => {
    showScreen('camera');
    await session.open();
    session.showReview();
  });
}

async function bootstrap() {
  scaleStage();
  window.addEventListener('resize', scaleStage);
  window.addEventListener('orientationchange', scaleStage);

  renderBusinessName();
  setSelectedMode(state.mode);

  const session = wireCameraSession();
  wireNavigation(session);
  await loadBootData();

  window.__photobooth = { state, session, showScreen };
  document.documentElement.dataset.appReady = 'true';
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootstrap);
} else {
  bootstrap();
}