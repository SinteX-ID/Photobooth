/**
 * Booth kiosk entrypoint.
 * Scales the 1280x720 stage to fit the current viewport.
 */
function scaleStage() {
    const stage = document.querySelector('[data-kiosk-stage]');
    if (!stage) return;

    const baseWidth = 1280;
    const baseHeight = 720;
    const scale = Math.min(
        window.innerWidth / baseWidth,
        window.innerHeight / baseHeight
    );

    stage.style.setProperty('--stage-scale', String(scale));
}

document.addEventListener('DOMContentLoaded', () => {
    scaleStage();
    window.addEventListener('resize', scaleStage);
});
