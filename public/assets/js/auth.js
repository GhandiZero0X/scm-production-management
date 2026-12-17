document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
  button.addEventListener('click', function () {
    var input = document.getElementById(button.getAttribute('data-toggle-password'));
    if (!input) return;
    input.type = input.type === 'password' ? 'text' : 'password';
    input.focus();
  });
});

document.querySelectorAll('[data-digits]').forEach(function (group) {
  var boxes = Array.prototype.slice.call(group.querySelectorAll('input[maxlength="1"]'));
  var hidden = group.querySelector('[data-digits-value]');

  function sync() {
    if (hidden) hidden.value = boxes.map(function (box) { return box.value; }).join('');
  }

  boxes.forEach(function (box, index) {
    box.addEventListener('input', function () {
      box.value = box.value.replace(/\D/g, '').slice(-1);
      sync();
      if (box.value && index < boxes.length - 1) boxes[index + 1].focus();
    });
    box.addEventListener('keydown', function (event) {
      if (event.key === 'Backspace' && !box.value && index > 0) {
        boxes[index - 1].focus();
        boxes[index - 1].value = '';
        sync();
      }
    });
    box.addEventListener('paste', function (event) {
      event.preventDefault();
      var text = (event.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
      text.split('').forEach(function (digit, i) { if (boxes[i]) boxes[i].value = digit; });
      sync();
      var next = boxes[Math.min(text.length, boxes.length - 1)];
      if (next) next.focus();
    });
  });

  var form = group.closest('form');
  if (form) form.addEventListener('submit', sync);
  sync();
});

var copyBtn = document.querySelector('[data-copy-recovery-codes]');
if (copyBtn) {
  copyBtn.addEventListener('click', function () {
    var codes = Array.prototype.slice.call(document.querySelectorAll('#recoveryCodesList code'))
      .map(function (el) { return el.textContent.trim(); })
      .join('\n');
    if (!codes) return;

    var markCopied = function () {
      var label = copyBtn.querySelector('span');
      if (label) label.textContent = 'Berhasil Disalin';
      setTimeout(function () { if (label) label.textContent = 'Salin Semua Kode'; }, 2000);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(codes).then(markCopied).catch(function () {});
    } else {
      var ta = document.createElement('textarea');
      ta.value = codes;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); markCopied(); } catch (e) {}
      document.body.removeChild(ta);
    }
  });
}

var confirmCheckbox = document.querySelector('[data-confirm-recovery-checkbox]');
var continueLink = document.querySelector('[data-recovery-continue]');
if (confirmCheckbox && continueLink) {
  var toggleContinue = function () {
    var checked = confirmCheckbox.checked;
    continueLink.classList.toggle('is-disabled', !checked);
    continueLink.setAttribute('aria-disabled', checked ? 'false' : 'true');
    if (checked) {
      continueLink.removeAttribute('tabindex');
    } else {
      continueLink.setAttribute('tabindex', '-1');
    }
  };
  confirmCheckbox.addEventListener('change', toggleContinue);
  toggleContinue();
}
