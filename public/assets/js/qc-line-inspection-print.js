/* ============================================================================
 * D4 · Quality Control — Print / PDF View Inspeksi QC Lini Work Order
 * ============================================================================ */
(function () {
  'use strict';

  window.addEventListener('load', function () {
    const closeBtn = document.getElementById('btn-print-close');
    const printBtn = document.getElementById('btn-print-now');

    if (closeBtn) {
      closeBtn.addEventListener('click', function () {
        window.close();
      });
    }
    if (printBtn) {
      printBtn.addEventListener('click', function () {
        window.print();
      });
    }

    setTimeout(function () {
      window.print();
    }, 250);
  });
})();
