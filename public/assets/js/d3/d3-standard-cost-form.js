(function () {
  'use strict';
  var itemSelect = document.getElementById('item_id');
  var unitDisplay = document.getElementById('unit_display');
  function syncUnit() {
    if (!itemSelect || !unitDisplay) return;
    var option = itemSelect.options[itemSelect.selectedIndex];
    unitDisplay.value = option ? (option.dataset.unit || '') : '';
  }
  if (itemSelect) {
    itemSelect.addEventListener('change', syncUnit);
    syncUnit();
  }

})();

(function () {
    const form         = document.getElementById('standardCostForm');
    const itemSelect   = document.getElementById('sc_item_id');
    const typeUnitEl   = document.getElementById('sc_type_unit_display');
    const unitSuffixEl = document.getElementById('sc_unit_suffix');
    const costInput    = document.getElementById('sc_standard_cost');
    const dateInput    = document.getElementById('sc_effective_date');
    const activeInput  = document.getElementById('sc_is_active');
    const statusLabel  = document.getElementById('sc_status_label');
    const cmpCostEl    = document.getElementById('cmpActiveCost');
    const cmpDateEl    = document.getElementById('cmpActiveDate');
    const historyBody  = document.getElementById('itemHistoryBody');
    const historyCap   = document.getElementById('historyItemCaption');
    const saveBtn      = document.getElementById('btnSaveStandardCost');

    if (!itemSelect || !form) return;

    const I18N = window.D3_SC_I18N || {
        active: 'Aktif',
        inactive: 'Nonaktif',
        noHistory: 'Belum ada riwayat tarif untuk item ini.',
        loadHistoryError: 'Tidak dapat memuat riwayat tarif.',
        noActiveCost: 'Belum ada tarif aktif',
        typeRm: 'Bahan Baku',
        typeJasa: 'Jasa Utilitas',
        typeQc: 'Perlengkapan QC',
        byActor: 'oleh {name}',
        historyCaption: 'Menampilkan riwayat tarif untuk {item}',
        savedOk: 'Harga standar item berhasil disimpan.',
    };

    function syncStatusLabel() {
        if (!activeInput || !statusLabel) return;
        const on = activeInput.checked;
        statusLabel.textContent = on ? I18N.active : I18N.inactive;
        statusLabel.className = 'jfn-toggle-status ' + (on ? 'is-active' : 'is-inactive');
    }

    function createCell(text, cls) {
        const td = document.createElement('td');
        if (cls) td.className = cls;
        td.textContent = text;
        return td;
    }

    async function loadItemHistory(itemId) {
        if (!historyBody || !itemId) return;
        const url = (document.getElementById('standardCostForm')?.dataset.itemHistoryUrl || '') + encodeURIComponent(itemId) + '/history';

        try {
            const res = await JfnERP.apiFetch(url, { method: 'GET', domain: 'D3', silentError: true });
            const rows = (res.data && Array.isArray(res.data.history)) ? res.data.history : [];
            if (rows.length === 0) {
                const tr = document.createElement('tr');
                const td = createCell(I18N.noHistory, 'jfn-empty-state');
                td.colSpan = 4;
                tr.appendChild(td);
                historyBody.replaceChildren(tr);
                return;
            }

            const frag = document.createDocumentFragment();
            rows.forEach((r) => {
                const tr = document.createElement('tr');
                const unit = r.unit_code ? ' / ' + r.unit_code : '';
                tr.appendChild(createCell(JfnERP.formatDate(r.effective_date), 'jfn-num jfn-nowrap'));
                tr.appendChild(createCell(window.D3Format.rupiah(r.standard_cost) + unit, 'jfn-num fw-bold jfn-nowrap'));
                const byText = String(I18N.byActor || 'oleh {name}').replace('{name}', r.actor_name || '-');
                tr.appendChild(createCell((window.JfnERP && window.JfnERP.formatDateTimeWib ? window.JfnERP.formatDateTimeWib(r.updated_at, true) + ' WIB' : (r.updated_at || '-')) + ' ' + byText, 'jfn-nowrap'));

                const statusTd = document.createElement('td');
                statusTd.className = 'jfn-nowrap';
                const chip = document.createElement('span');
                chip.className = r.is_active ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-gray';
                chip.textContent = r.is_active ? I18N.active : I18N.inactive;
                statusTd.appendChild(chip);
                tr.appendChild(statusTd);

                frag.appendChild(tr);
            });
            historyBody.replaceChildren(frag);
        } catch (_) {
            const tr = document.createElement('tr');
            const td = createCell(I18N.loadHistoryError, 'jfn-empty-state');
            td.colSpan = 4;
            tr.appendChild(td);
            historyBody.replaceChildren(tr);
        }
    }

    function syncSelectedItem() {
        const opt = itemSelect.options[itemSelect.selectedIndex];
        if (!opt || !opt.value) {
            if (typeUnitEl) typeUnitEl.value = '';
            if (unitSuffixEl) unitSuffixEl.textContent = '/ -';
            if (cmpCostEl) cmpCostEl.textContent = '-';
            if (cmpDateEl) cmpDateEl.textContent = '-';
            return;
        }

        const type     = opt.dataset.type || '';
        const unitCode = opt.dataset.unitCode || '';
        const unitName = opt.dataset.unitName || '';
        const actCost  = opt.dataset.activeCost || '';
        const actDate  = opt.dataset.activeDate || '';

        const typeDesc = type === 'JASA' ? I18N.typeJasa : (type === 'QC_CONSUMABLE' ? I18N.typeQc : I18N.typeRm);
        if (typeUnitEl) {
            typeUnitEl.value = typeDesc + ' • ' + unitCode + (unitName ? ' - ' + unitName : '');
        }
        if (unitSuffixEl) {
            unitSuffixEl.textContent = unitCode ? '/ ' + unitCode : '/ -';
        }
        if (cmpCostEl) {
            cmpCostEl.textContent = actCost !== '' ? window.D3Format.rupiah(actCost) + ' / ' + unitCode : I18N.noActiveCost;
        }
        if (cmpDateEl) {
            cmpDateEl.textContent = actDate !== '' ? JfnERP.formatDate(actDate) : '-';
        }
        if (historyCap) {
            historyCap.textContent = String(I18N.historyCaption || 'Menampilkan riwayat tarif untuk {item}').replace('{item}', opt.textContent.trim());
        }

        loadItemHistory(opt.value);
    }

    if (activeInput) {
        activeInput.addEventListener('change', syncStatusLabel);
    }
    syncStatusLabel();

    itemSelect.addEventListener('change', syncSelectedItem);
    syncSelectedItem();

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        // Harga wajib dan lebih dari 0 sudah divalidasi inline oleh
        // d3-forms (min 0.01), jadi tidak diulang toast di sini.
        if (saveBtn) saveBtn.disabled = true;

        try {
            const payload = {
                item_id: itemSelect.value,
                standard_cost: costInput ? costInput.value : '0',
                effective_date: dateInput ? dateInput.value : '',
                is_active: activeInput ? (activeInput.checked ? 1 : 0) : 1,
            };

            const res = await JfnERP.apiFetch(document.getElementById('standardCostForm')?.dataset.actionUrl || '', {
                method: document.getElementById('standardCostForm')?.dataset.method || 'POST',
                domain: 'D3',
                body: payload,
                form,
            });

            JfnERP.toast(res.message || I18N.savedOk, 'success');
            setTimeout(() => {
                window.location.href = (res.meta && res.meta.redirect_url) || document.getElementById('standardCostForm')?.dataset.indexUrl || '';
            }, 400);
        } catch (_) {
            if (saveBtn) saveBtn.disabled = false;
        }
    });
})();
