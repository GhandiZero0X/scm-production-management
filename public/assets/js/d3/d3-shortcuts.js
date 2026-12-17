(function () {
  'use strict';
  document.addEventListener('keydown', function (event) {
    var target = event.target;
    var typing = target && (target.isContentEditable ||
      ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(target.tagName) !== -1);

    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
      var form = document.querySelector('form[data-d3-draft]');
      if (!form) return;
      event.preventDefault();
      form.dispatchEvent(new Event('d3:save-draft'));
      return;
    }

    if (event.key === '/' && !typing && !event.ctrlKey && !event.metaKey && !event.altKey) {
      var search = document.querySelector('[data-d3-search], input[type="search"], input[name="q"]');
      if (!search) return;
      event.preventDefault();
      search.focus();
      if (search.select) search.select();
    }
  });
})();
