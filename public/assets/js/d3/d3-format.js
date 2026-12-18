(function () {
  'use strict';
  var rupiahFormat = new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', minimumFractionDigits: 2, maximumFractionDigits: 2
  });
  function rawNumber(value) {
    var num = typeof value === 'number' ? value : parseFloat(String(value == null ? '' : value));
    return Number.isFinite(num) ? num : 0;
  }
  window.D3Format = {
    raw: rawNumber,
    rupiah: function (value) { return rupiahFormat.format(rawNumber(value)); },
    qty: function (value, decimals) {
      return rawNumber(value).toLocaleString('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: typeof decimals === 'number' ? decimals : 4
      });
    },
    percent: function (value, decimals) {
      return rawNumber(value).toLocaleString('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: typeof decimals === 'number' ? decimals : 1
      }) + '%';
    },
    date: function (value) {
      if (!value) return '-';
      var date = new Date(value);
      return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleDateString('id-ID');
    }
  };
  window.D3Ui = {
    skeletonRow: function (colspan, label) {
      var tr = document.createElement('tr');
      var td = document.createElement('td');
      td.colSpan = colspan;
      td.setAttribute('aria-label', label || 'Memuat data');
      var wrap = document.createElement('div');
      wrap.className = 'd3-skeleton';
      wrap.setAttribute('aria-hidden', 'true');
      for (var i = 0; i < 3; i++) {
        var row = document.createElement('div');
        row.className = 'd3-skeleton__row';
        wrap.appendChild(row);
      }
      td.appendChild(wrap);
      tr.appendChild(td);
      return tr;
    }
  };
})();
