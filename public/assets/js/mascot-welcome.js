(function () {
  var overlay = document.querySelector('[data-mascot-welcome]');
  if (!overlay) return;

  var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var duration = reducedMotion ? 240 : 1150;
  var finished = false;
  var leaveTimer = null;
  var removeTimer = null;

  document.body.classList.add('mascot-welcome-open');

  function cleanup() {
    window.clearTimeout(leaveTimer);
    window.clearTimeout(removeTimer);
    document.removeEventListener('keydown', skip, true);
    overlay.removeEventListener('pointerdown', skip);
    document.body.classList.remove('mascot-welcome-open');
    overlay.remove();
  }

  function finish(immediate) {
    if (finished) return;
    finished = true;

    if (immediate) {
      cleanup();
      return;
    }

    overlay.classList.add('is-leaving');
    removeTimer = window.setTimeout(cleanup, reducedMotion ? 180 : 150);
  }

  function skip(event) {
    if (event && event.type === 'keydown' && (event.metaKey || event.ctrlKey || event.altKey)) {
      return;
    }
    finish(false);
  }

  overlay.addEventListener('pointerdown', skip);
  document.addEventListener('keydown', skip, true);

  var image = overlay.querySelector('img');
  if (image) {
    image.addEventListener('error', function () {
      finish(true);
    }, { once: true });
  }

  leaveTimer = window.setTimeout(function () {
    finish(true);
  }, duration);
})();
