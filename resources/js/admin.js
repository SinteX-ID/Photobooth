/**
 * Admin panel behaviour: async confirmations, frame ordering, the overlay slot
 * checker and gallery bulk selection. No framework, no dependencies.
 */

const CANVAS_WIDTH = 1200;
const CANVAS_HEIGHT = 1800;
const SLOT_TOLERANCE = 128; // alpha below this counts as "hole"

function csrfToken() {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta ? meta.content : '';
}

function postJson(url, payload) {
  return fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-CSRF-TOKEN': csrfToken(),
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: JSON.stringify(payload),
  });
}

/* ---------------------------------------------------------------------------
   Destructive actions: forms with data-confirm ask before submitting.
--------------------------------------------------------------------------- */

function initConfirm() {
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      const message = form.getAttribute('data-confirm');
      if (message && !window.confirm(message)) {
        event.preventDefault();
      }
    });
  });
}

/* ---------------------------------------------------------------------------
   Frame ordering: HTML5 drag and drop plus keyboard-friendly arrow buttons.
   The final order is persisted as a list of ids.
--------------------------------------------------------------------------- */

function initFrameReorder() {
  const list = document.querySelector('[data-frame-list]');
  if (!list) return;

  const url = list.getAttribute('data-reorder-url');
  let dragged = null;

  const rows = () => Array.from(list.querySelectorAll('[data-frame-id]'));

  async function persist() {
    const ids = rows().map((row) => Number(row.getAttribute('data-frame-id')));
    try {
      const response = await postJson(url, { ids });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);

      // Keep the visible order labels in sync with what was just saved.
      rows().forEach((row, index) => {
        const label = row.querySelector('[data-frame-sort-label]');
        if (label) label.textContent = `Urutan ${index + 1}`;
      });
    } catch (error) {
      console.error('Gagal menyimpan urutan frame:', error);
      window.alert('Urutan frame gagal disimpan. Muat ulang halaman lalu coba lagi.');
    }
  }

  rows().forEach((row) => {
    row.addEventListener('dragstart', () => {
      dragged = row;
      row.classList.add('is-dragging');
    });

    row.addEventListener('dragend', () => {
      row.classList.remove('is-dragging');
      dragged = null;
    });

    row.addEventListener('dragover', (event) => {
      if (!dragged || dragged === row) return;
      event.preventDefault();

      const box = row.getBoundingClientRect();
      const after = event.clientY > box.top + box.height / 2;
      list.insertBefore(dragged, after ? row.nextSibling : row);
    });

    row.addEventListener('drop', (event) => {
      event.preventDefault();
      if (dragged) persist();
    });

    row.querySelectorAll('[data-move]').forEach((button) => {
      button.addEventListener('click', () => {
        if (button.dataset.move === 'up' && row.previousElementSibling) {
          list.insertBefore(row, row.previousElementSibling);
        } else if (button.dataset.move === 'down' && row.nextElementSibling) {
          list.insertBefore(row.nextElementSibling, row);
        }
        persist();
      });
    });
  });
}

/* ---------------------------------------------------------------------------
   Overlay slot checker.
   Mirrors the server-side GD rule: every standard slot centre must be fully
   transparent. Everything is client-side, so a wrong overlay is visible before
   the form is submitted.
--------------------------------------------------------------------------- */

function readLayout() {
  const node = document.querySelector('[data-slot-layout]');
  if (!node) return { slots: [] };

  try {
    return JSON.parse(node.textContent);
  } catch (error) {
    console.warn('Layout frame tidak terbaca:', error);
    return { slots: [] };
  }
}

function drawCheckerboard(ctx, width, height, size = 24) {
  ctx.clearRect(0, 0, width, height);
  ctx.fillStyle = 'rgba(15, 11, 34, 0.9)';
  ctx.fillRect(0, 0, width, height);

  for (let y = 0; y < height; y += size) {
    for (let x = 0; x < width; x += size) {
      if ((Math.floor(x / size) + Math.floor(y / size)) % 2 === 0) continue;
      ctx.fillStyle = 'rgba(184, 176, 217, 0.14)';
      ctx.fillRect(x, y, size, size);
    }
  }
}

function slotPath(ctx, slot, scale) {
  const radius = (slot.radius || 12) * scale;
  const x = slot.x * scale;
  const y = slot.y * scale;
  const width = slot.width * scale;
  const height = slot.height * scale;
  const r = Math.min(radius, width / 2, height / 2);

  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.lineTo(x + width - r, y);
  ctx.quadraticCurveTo(x + width, y, x + width, y + r);
  ctx.lineTo(x + width, y + height - r);
  ctx.quadraticCurveTo(x + width, y + height, x + width - r, y + height);
  ctx.lineTo(x + r, y + height);
  ctx.quadraticCurveTo(x, y + height, x, y + height - r);
  ctx.lineTo(x, y + r);
  ctx.quadraticCurveTo(x, y, x + r, y);
  ctx.closePath();
}

function renderOverlay(canvas, image, slots) {
  const scale = canvas.width / CANVAS_WIDTH;
  canvas.height = Math.round(CANVAS_HEIGHT * scale);

  const ctx = canvas.getContext('2d');
  drawCheckerboard(ctx, canvas.width, canvas.height);

  // Slot hints under the overlay so the operator sees what must stay empty.
  slots.forEach((slot) => {
    slotPath(ctx, slot, scale);
    ctx.fillStyle = 'rgba(255, 77, 141, 0.14)';
    ctx.fill();
  });

  ctx.drawImage(image, 0, 0, canvas.width, canvas.height);

  // Outlines and numbers stay on top, whatever the overlay looks like.
  slots.forEach((slot, index) => {
    slotPath(ctx, slot, scale);
    ctx.lineWidth = 2;
    ctx.setLineDash([8, 6]);
    ctx.strokeStyle = 'rgba(255, 200, 87, 0.95)';
    ctx.stroke();
    ctx.setLineDash([]);

    const label = String(index + 1);
    const cx = (slot.x + slot.width / 2) * scale;
    const cy = (slot.y + slot.height / 2) * scale;

    ctx.beginPath();
    ctx.arc(cx, cy, 22, 0, Math.PI * 2);
    ctx.fillStyle = 'rgba(20, 16, 42, 0.78)';
    ctx.fill();
    ctx.lineWidth = 2;
    ctx.strokeStyle = 'rgba(255, 200, 87, 0.95)';
    ctx.stroke();

    ctx.fillStyle = '#FFC857';
    ctx.font = 'bold 26px Poppins, system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(label, cx, cy);
  });
}

function slotAlphaStatus(image, slots) {
  const probe = document.createElement('canvas');
  probe.width = CANVAS_WIDTH;
  probe.height = CANVAS_HEIGHT;

  const ctx = probe.getContext('2d', { willReadFrequently: true });
  ctx.drawImage(image, 0, 0, CANVAS_WIDTH, CANVAS_HEIGHT);

  return slots.map((slot) => {
    const x = Math.round(slot.x + slot.width / 2);
    const y = Math.round(slot.y + slot.height / 2);
    const alpha = ctx.getImageData(x, y, 1, 1).data[3];
    return alpha < SLOT_TOLERANCE;
  });
}

function renderSlotStatus(list, statuses) {
  list.textContent = '';

  statuses.forEach((transparent, index) => {
    const item = document.createElement('li');
    item.className = transparent ? 'is-ok' : 'is-bad';
    item.textContent = `Slot ${index + 1}: ${transparent ? 'transparan' : 'tidak transparan'}`;
    list.appendChild(item);
  });

  const summary = document.createElement('li');
  const bad = statuses.filter((transparent) => !transparent).length;
  summary.className = bad === 0 ? 'is-ok admin-slot-summary' : 'is-bad admin-slot-summary';
  summary.textContent = bad === 0
    ? 'Semua slot siap dipakai.'
    : `${bad} slot belum transparan di tengah. Perbaiki overlay sebelum mengaktifkan.`;
  list.appendChild(summary);
}

function loadImage(src) {
  return new Promise((resolve, reject) => {
    const image = new Image();
    image.onload = () => resolve(image);
    image.onerror = () => reject(new Error('Gambar tidak dapat dimuat.'));
    image.src = src;
  });
}

async function checkOverlay(canvas, statusList, src) {
  const layout = readLayout();
  const slots = layout.slots || [];
  if (slots.length === 0) return;

  try {
    const image = await loadImage(src);
    renderOverlay(canvas, image, slots);
    renderSlotStatus(statusList, slotAlphaStatus(image, slots));
  } catch (error) {
    console.warn('Pemeriksaan overlay gagal:', error);
  }
}

function initSlotChecker() {
  const input = document.querySelector('[data-slot-input]');
  const inlinePanel = document.querySelector('.admin-slot-checker');
  const modal = document.querySelector('[data-slot-modal]');

  if (input && inlinePanel) {
    const canvas = inlinePanel.querySelector('[data-slot-canvas]');
    const statusList = inlinePanel.querySelector('[data-slot-status]');

    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      if (!file) {
        inlinePanel.hidden = true;
        return;
      }

      const url = URL.createObjectURL(file);
      inlinePanel.hidden = false;
      checkOverlay(canvas, statusList, url).finally(() => URL.revokeObjectURL(url));
    });
  }

  if (!modal) return;

  const canvas = modal.querySelector('[data-slot-canvas]');
  const statusList = modal.querySelector('[data-slot-status]');
  const title = modal.querySelector('[data-slot-modal-title]');
  const close = modal.querySelector('[data-slot-close]');

  document.querySelectorAll('[data-check-frame]').forEach((button) => {
    button.addEventListener('click', () => {
      const src = button.getAttribute('data-overlay-src');
      if (!src) return;

      title.textContent = `Cek slot: ${button.getAttribute('data-frame-name') || 'frame'}`;
      if (!modal.open) modal.showModal();
      checkOverlay(canvas, statusList, src);
    });
  });

  if (close) {
    close.addEventListener('click', () => modal.close());
  }
}

/* ---------------------------------------------------------------------------
   Bulk selection (gallery and voucher tables).
--------------------------------------------------------------------------- */

function initBulkSelection() {
  const selectAll = document.querySelector('[data-bulk-select-all]');
  if (!selectAll) return;

  const boxes = () => Array.from(document.querySelectorAll('[data-bulk-checkbox]')).filter((box) => !box.disabled);

  selectAll.addEventListener('change', () => {
    boxes().forEach((box) => { box.checked = selectAll.checked; });
  });

  boxes().forEach((box) => {
    box.addEventListener('change', () => {
      const all = boxes();
      selectAll.checked = all.length > 0 && all.every((item) => item.checked);
      selectAll.indeterminate = !selectAll.checked && all.some((item) => item.checked);
    });
  });
}

/* ---------------------------------------------------------------------------
   Voucher print sheet: the toolbar print button is the only JS it needs.
--------------------------------------------------------------------------- */

function initPrintSheet() {
  document.querySelectorAll('[data-print-now]').forEach((button) => {
    button.addEventListener('click', () => window.print());
  });
}

/* ---------------------------------------------------------------------------
   Frame upload: stop double submits while a multi-megabyte PNG is in flight.
--------------------------------------------------------------------------- */

function initFrameUpload() {
  const form = document.querySelector('[data-frame-upload]');
  if (!form) return;

  form.addEventListener('submit', () => {
    const button = form.querySelector('button[type="submit"]');
    if (!button) return;

    button.disabled = true;
    button.textContent = 'Mengunggah…';
  });
}

document.addEventListener('DOMContentLoaded', () => {
  initConfirm();
  initFrameReorder();
  initSlotChecker();
  initBulkSelection();
  initFrameUpload();
  initPrintSheet();
});
