(function () {
  'use strict';

  function fieldLabel(field) {
    if (field.dataset.d3Label) return field.dataset.d3Label;
    if (field.id) {
      var label = document.querySelector('label[for="' + CSS.escape(field.id) + '"]');
      if (label) return label.textContent.replace(/\*/g, '').trim();
    }
    var row = field.closest('tr');
    var cell = row ? row.querySelector('td') : null;
    if (cell) return cell.textContent.trim().split('\n')[0].slice(0, 60);
    return field.name || 'Kolom';
  }

  function errorElement(field) {
    var describedBy = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
    for (var i = 0; i < describedBy.length; i++) {
      var el = document.getElementById(describedBy[i]);
      if (el && el.hasAttribute('data-d3-field-error')) return el;
    }
    var anchor = field.closest('.input-group') || field;
    var sibling = anchor.nextElementSibling && anchor.nextElementSibling.hasAttribute('data-d3-field-error')
      ? anchor.nextElementSibling
      : (anchor.parentElement ? anchor.parentElement.querySelector('[data-d3-field-error]') : null);
    if (sibling && anchor === field && field.parentElement !== sibling.parentElement) sibling = null;
    if (sibling && sibling.id === (field.id ? field.id + '-error' : '')) return sibling;
    var created = document.createElement('div');
    created.className = 'invalid-feedback d3-field-error';
    created.setAttribute('data-d3-field-error', '');
    created.setAttribute('aria-live', 'polite');
    if (!field.id) field.id = 'd3-field-' + Math.random().toString(36).slice(2, 9);
    created.id = field.id + '-error';
    anchor.insertAdjacentElement('afterend', created);
    field.setAttribute('aria-describedby', ((field.getAttribute('aria-describedby') || '') + ' ' + created.id).trim());
    return created;
  }

  function validateField(field) {
    // Field dengan validasi khusus sendiri (mis. pemakaian bahan WO,
    // pesannya cukup "Maks. 88") tidak divalidasi ulang di sini supaya
    // pesan maksimalnya tidak dobel.
    if (field.dataset.d3SkipValidate !== undefined) return '';
    if (field.disabled || field.readOnly || field.type === 'hidden') return '';
    var value = String(field.value == null ? '' : field.value).trim();
    var message = '';
    var custom = field.dataset.d3Message || '';
    if (field.required && value === '') {
      message = custom || fieldLabel(field) + ' wajib diisi.';
    } else if (value !== '' && (field.type === 'number' || field.dataset.d3Number === 'true')) {
      var num = Number(value.replace(',', '.'));
      var min = field.dataset.d3Min !== undefined ? Number(field.dataset.d3Min)
        : (field.min !== '' && field.min !== undefined ? Number(field.min) : null);
      var max = field.dataset.d3Max !== undefined ? Number(field.dataset.d3Max)
        : (field.max !== '' && field.max !== undefined ? Number(field.max) : null);
      var decimals = field.dataset.d3Decimals !== undefined ? parseInt(field.dataset.d3Decimals, 10) : null;
      if (!Number.isFinite(num)) message = custom || fieldLabel(field) + ' harus berupa angka.';
      else if (min !== null && Number.isFinite(min) && num < min) {
        message = custom || fieldLabel(field) + ' minimal ' + min.toLocaleString('id-ID') + '.';
      } else if (max !== null && Number.isFinite(max) && num > max) {
        message = custom || fieldLabel(field) + ' maksimal ' + max.toLocaleString('id-ID') + '.';
      } else if (decimals !== null && Number.isFinite(decimals)) {
        var parts = value.replace(',', '.').split('.');
        if (parts[1] && parts[1].length > decimals) {
          message = custom || fieldLabel(field) + ' maksimal ' + decimals + ' angka desimal.';
        }
      }
    } else if (value !== '' && field.maxLength > 0 && value.length > field.maxLength) {
      message = custom || fieldLabel(field) + ' maksimal ' + field.maxLength + ' karakter.';
    }
    field.classList.toggle('is-invalid', message !== '');
    field.setAttribute('aria-invalid', message !== '' ? 'true' : 'false');
    var errorEl = errorElement(field);
    errorEl.textContent = message;
    errorEl.classList.toggle('d-block', message !== '');
    errorEl.classList.toggle('d-none', message === '');
    return message;
  }

  function showSummary(form, errors) {
    var summary = form.querySelector('[data-d3-error-summary]');
    if (!summary) {
      summary = document.createElement('div');
      summary.className = 'jfn-alert jfn-alert-danger d3-error-summary mb-3';
      summary.setAttribute('role', 'alert');
      summary.setAttribute('tabindex', '-1');
      summary.setAttribute('data-d3-error-summary', '');
      form.insertBefore(summary, form.firstChild);
    }
    summary.textContent = '';
    var strong = document.createElement('strong');
    strong.textContent = 'Periksa lagi:';
    summary.appendChild(strong);
    var list = document.createElement('ul');
    list.className = 'mb-0';
    errors.forEach(function (item) {
      var li = document.createElement('li');
      var link = document.createElement('a');
      link.href = '#' + item.field.id;
      link.textContent = item.message;
      link.addEventListener('click', function (event) {
        event.preventDefault();
        revealField(item.field);
      });
      li.appendChild(link);
      list.appendChild(li);
    });
    summary.appendChild(list);
    summary.hidden = errors.length === 0;
    return summary;
  }

  function revealField(field) {
    var panel = field.closest('[data-step-panel]');
    if (panel && panel.classList.contains('d-none')) {
      var step = panel.getAttribute('data-step-panel');
      var button = document.querySelector('[data-step-target="' + step + '"]');
      if (button) button.click();
    }
    field.scrollIntoView({ behavior: 'smooth', block: 'center' });
    field.focus({ preventScroll: true });
  }

  function validateForm(form) {
    var fields = Array.from(form.querySelectorAll('input, select, textarea'))
      .filter(function (field) { return !field.disabled && field.type !== 'hidden' && !field.readOnly; });
    var errors = [];
    fields.forEach(function (field) {
      var message = validateField(field);
      if (message) errors.push({ field: field, message: message });
    });
    if (errors.length) showSummary(form, errors);
    return errors;
  }

  document.addEventListener('input', function (event) {
    var field = event.target.closest('form[data-d3-validate] input, form[data-d3-validate] select, form[data-d3-validate] textarea');
    if (field && field.classList.contains('is-invalid')) validateField(field);
  });
  document.addEventListener('change', function (event) {
    var field = event.target.closest('form[data-d3-validate] input, form[data-d3-validate] select, form[data-d3-validate] textarea');
    if (field && field.classList.contains('is-invalid')) validateField(field);
  });

  document.querySelectorAll('form[data-d3-validate]').forEach(function (form) {
    form.setAttribute('novalidate', 'novalidate');
    form.addEventListener('submit', function (event) {
      if (form.dataset.d3Submitting === 'true') {
        event.preventDefault();
        return;
      }
      var errors = validateForm(form);
      if (errors.length) {
        event.preventDefault();
        event.stopImmediatePropagation();
        form.dataset.jfnSubmitting = 'false';
        revealField(errors[0].field);
        return;
      }
      if (form.classList.contains('js-confirm-form')) return;
      form.dataset.d3Submitting = 'true';
      form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
        button.setAttribute('aria-busy', 'true');
        if (button.dataset.d3SubmitLabel) {
          button.dataset.d3OriginalLabel = button.textContent;
          button.textContent = button.dataset.d3SubmitLabel;
        }
        window.setTimeout(function () { button.disabled = true; }, 0);
      });
    }, true);
  });

  window.D3Forms = { validateField: validateField, validateForm: validateForm, revealField: revealField };
})();
