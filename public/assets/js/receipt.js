/* RateDrift Share Receipt actions */
(function () {
  'use strict';

  var RD = window.RD;
  if (!RD) {
    return;
  }

  document.addEventListener('DOMContentLoaded', function () {
    var copyBtn = document.getElementById('copy-receipt-link');
    var printBtn = document.getElementById('print-receipt-btn');

    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var path = copyBtn.getAttribute('data-share-path') || window.location.pathname;
        var fullUrl = path.indexOf('http') === 0 ? path : window.location.origin + path;
        RD.copyText(fullUrl, 'Receipt link copied to clipboard.');
      });
    }

    if (printBtn) {
      printBtn.addEventListener('click', function () {
        window.print();
      });
    }
  });
})();
