import qrcode from '../vendor/qrcode.mjs';

const QR_CELL_SIZE = 4;
const QR_MARGIN = 16;

/** Render `text` as an inline SVG QR code (dark modules, white background). */
export function createQrSvg(text) {
  const qr = qrcode(0, 'M');
  qr.addData(text);
  qr.make();

  return qr.createSvgTag({
    cellSize: QR_CELL_SIZE,
    margin: QR_MARGIN,
    scalable: true,
    alt: 'QR kode unduhan',
  });
}

/** Replace the contents of `container` with a QR code for `text`. */
export function renderQr(container, text) {
  if (!container) return;
  container.innerHTML = createQrSvg(text);
  container.dataset.qrText = text;
}

export function clearQr(container) {
  if (!container) return;
  container.replaceChildren();
  delete container.dataset.qrText;
}
