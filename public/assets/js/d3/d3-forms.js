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
    // Pakai ulang elemen error yang sudah dirender server untuk field ini,
    // supaya satu field tidak pernah punya dua pesan.
    if (field.name) {
      var serverEl = document.querySelector('[data-d3-field-error-for="' + CSS.escape(field.name) + '"]');
      if (serverEl) return serverEl;
    }
    if (field.id) {
      var byId = document.getElementById(field.id + '-error');
      if (byId && byId.hasAttribute('data-d3-field-error')) return byId;
    }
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
    if (field.name) created.setAttribute('data-d3-field-error-for', field.name);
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

  function revealField(field) {
    // Wizard BOM: buka langkah yang memuat field.
    var panel = field.closest('[data-step-panel]');
    if (panel && panel.classList.contains('d-none')) {
      var step = panel.getAttribute('data-step-panel');
      var button = document.querySelector('[data-step-target="' + step + '"]');
      if (button) button.click();
    }
    // Tab Bootstrap (detail WO): buka tab yang memuat field, jangan
    // fokus ke field di tab tersembunyi.
    var pane = field.closest('.tab-pane');
    if (pane && pane.id && !pane.classList.contains('active')) {
      var tabButton = document.querySelector('[data-bs-toggle="tab"][data-bs-target="#' + CSS.escape(pane.id) + '"]');
      if (tabButton) {
        if (window.bootstrap && window.bootstrap.Tab) window.bootstrap.Tab.getOrCreateInstance(tabButton).show();
        else tabButton.click();
      }
    }
    field.scrollIntoView({ behavior: 'smooth', block: 'center' });
    field.focus({ preventScroll: true });
  }

  function setFieldError(field, message) {
    field.classList.toggle('is-invalid', message !== '');
    field.setAttribute('aria-invalid', message !== '' ? 'true' : 'false');
    var errorEl = errorElement(field);
    errorEl.textContent = message;
    errorEl.classList.toggle('d-block', message !== '');
    errorEl.classList.toggle('d-none', message === '');
  }

  // Terapkan error dari respons AJAX/API berkunci nama input persis
  // (field_errors) ke field yang benar, satu pesan per field, lalu buka
  // tab/langkah field error pertama. Mengembalikan daftar error umum.
  function applyFieldErrors(form, fieldErrors) {
    var general = [];
    var firstField = null;
    form.querySelectorAll('[data-d3-field-error]').forEach(function (el) {
      el.textContent = '';
      el.classList.add('d-none');
      el.classList.remove('d-block');
    });
    form.querySelectorAll('.is-invalid').forEach(function (el) {
      el.classList.remove('is-invalid');
      el.setAttribute('aria-invalid', 'false');
    });
    Object.keys(fieldErrors || {}).forEach(function (name) {
      var raw = fieldErrors[name];
      var message = Array.isArray(raw) ? String(raw[0] || '') : String(raw || '');
      if (!message) return;
      if (name === 'validation' || name === '_general') {
        general.push(message);
        return;
      }
      var field = form.querySelector('[name="' + CSS.escape(name) + '"]');
      if (!field) {
        general.push(message);
        return;
      }
      setFieldError(field, message);
      if (!firstField) firstField = field;
    });
    if (firstField) revealField(firstField);
    return general;
  }

  function validateForm(form) {
    var fields = Array.from(form.querySelectorAll('input, select, textarea'))
      .filter(function (field) { return !field.disabled && field.type !== 'hidden' && !field.readOnly; });
    var errors = [];
    fields.forEach(function (field) {
      var message = validateField(field);
      if (message) errors.push({ field: field, message: message });
    });
    // Pesan cukup inline di bawah field, tanpa ringkasan yang
    // mengulang pesan yang sama di atas form.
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

  window.D3Forms = { validateField: validateField, validateForm: validateForm, revealField: revealField, setFieldError: setFieldError, applyFieldErrors: applyFieldErrors };
})();
