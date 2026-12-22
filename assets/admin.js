/**
 * Caravel Pay for Easy Digital Downloads:
 * - hides the review notice once its WordPress.org link is clicked;
 * - persists WordPress's native notice dismiss button via the nonce-verified AJAX snooze URL.
 */
(function () {
  'use strict';
  document.addEventListener('click', function (event) {
    var link = event.target && event.target.closest ? event.target.closest('.caravel-pay-edd-rating__review') : null;
    var notice = link && link.closest ? link.closest('.caravel-pay-edd-rating') : null;
    if (notice) {
      window.setTimeout(function () { notice.style.display = 'none'; }, 0);
    }
  });
  document.addEventListener('click', function (event) {
    var button = event.target && event.target.closest ? event.target.closest('.caravel-pay-edd-rating .notice-dismiss') : null;
    var notice = button && button.closest ? button.closest('.caravel-pay-edd-rating') : null;
    var url = notice ? notice.getAttribute('data-dismiss-url') : '';
    if (!url || !window.fetch) return;
    window.fetch(url, { method: 'GET', credentials: 'same-origin', keepalive: true }).catch(function () {});
  });
})();
