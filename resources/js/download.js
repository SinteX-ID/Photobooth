const photoLink = document.querySelector('[data-photo-download]');
const downloadStatus = document.querySelector('[data-download-status]');
const iosHint = document.querySelector('[data-ios-hint]');
const shareButton = document.querySelector('[data-share]');

const userAgent = navigator.userAgent || '';
const isIOS = /iPad|iPhone|iPod/.test(userAgent)
  || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

function showPhotoStatus() {
  if (downloadStatus) downloadStatus.hidden = false;
}

// iOS Safari ignores the `download` attribute; a scripted click would open the
// image in the same tab and lose the page. Show the long-press hint instead.
if (isIOS && iosHint) {
  iosHint.hidden = false;
}

// Only the photo starts automatically, and only once per page load.
if (photoLink && !isIOS) {
  window.setTimeout(() => {
    photoLink.click();
    showPhotoStatus();
  }, 350);
}

photoLink?.addEventListener('click', showPhotoStatus);

if (shareButton && typeof navigator.share === 'function') {
  shareButton.hidden = false;
  shareButton.addEventListener('click', async () => {
    try {
      await navigator.share({
        title: document.title,
        text: 'Foto dan video photobooth kamu',
        url: window.location.href,
      });
    } catch (error) {
      if (error?.name !== 'AbortError') {
        console.warn('[download] Share gagal', error);
      }
    }
  });
}
