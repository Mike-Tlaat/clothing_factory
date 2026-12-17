/*
 * صفحة حسابات عميل خاص — مشاركة رابط الحساب.
 * يعتمد على window.SHARE_URL وwindow.SHARE_TEXT من الصفحة نفسها.
 */
(function () {
  const shareButton = document.getElementById('share_link');
  const shareUrl = window.SHARE_URL || '';
  const shareText = window.SHARE_TEXT || '';

  if (shareButton) {
    shareButton.addEventListener('click', async () => {
      if (navigator.share) {
        try {
          await navigator.share({
            title: shareText,
            text: shareText,
            url: shareUrl
          });
          return;
        } catch (error) {
          if (error?.name !== 'AbortError') {
            // Fall through to copy fallback.
          } else {
            return;
          }
        }
      }

      try {
        await navigator.clipboard.writeText(shareUrl);
        alert('تم نسخ رابط المشاركة.');
      } catch (error) {
        window.prompt('انسخ رابط المشاركة:', shareUrl);
      }
    });
  }

})();
