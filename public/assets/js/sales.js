/*!
 * PT JATIM FOOD NUSANTARA — Domain D1 Sales Order Reguler Interactive Engine
 * Acuan SRS v11 (UC-07, FR-D1-05..07, VAL-034..040, TC-D1-06-1..2)
 */
(function (window, document) {
    'use strict';

    const JfnSalesForm = {
        catalog: { items: [], conversions: [], margins: [], schemes: [], hppMap: {} },
        rowCounter: 0,

        cleanNum(val, fallback = 0) {
            if (val === null || val === undefined || val === '') return fallback;
            const n = Number(String(val).replace(/,/g, '.').trim());
            return Number.isFinite(n) ? n : fallback;
        },

        formatQty(num) {
            const clean = Number(Number(num || 0).toFixed(4));
            const parts = String(clean).split('.');
            const intFormatted = Number(parts[0]).toLocaleString('id-ID');
            if (!parts[1]) return intFormatted;
            return `${intFormatted},${parts[1]}`;
        },

        formatMoney(num) {
            if (window.JfnERP && typeof window.JfnERP.formatRupiah === 'function') {
                return window.JfnERP.formatRupiah(Math.round(Number(num || 0)));
            }
            return `Rp ${Math.round(Number(num || 0)).toLocaleString('id-ID')}`;
        },

        escapeText(str) {
            if (window.JfnERP && typeof window.JfnERP.escapeHtml === 'function') {
                return window.JfnERP.escapeHtml(String(str ?? ''));
            }
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        },

        syncCustomerFields(root, custSelect, force = false) {
            if (!root || !custSelect) return;

            const opt = custSelect.options[custSelect.selectedIndex];
            const addrInput = root.querySelector('#soShippingAddress');
            const contactInput = root.querySelector('#soCustomerContact') || root.querySelector('#soCustomerPhone');
            const codePill = root.querySelector('#soCustomerCodePill');

            if (!opt || !opt.value) {
                if (codePill) codePill.textContent = 'CUST';
                if (force) {
                    if (addrInput) addrInput.value = '';
                    if (contactInput) contactInput.value = '';
                }
                return;
            }

            const address = opt.dataset.address ?? '';
            const contact = opt.dataset.contact ?? opt.dataset.phone ?? '';
            const code = opt.dataset.code ?? 'CUST';

            if (codePill) codePill.textContent = code || 'CUST';
            if (addrInput && (force || addrInput.value.trim() === '')) {
                addrInput.value = address;
            }
            if (contactInput) {
                contactInput.value = contact;
            }
        },

        init(root) {
            if (!root) return;
            try {
                this.catalog = JSON.parse(root.dataset.jfnSalesCatalog || '{}');
            } catch (_) {
                this.catalog = { items: [], conversions: [], margins: [], schemes: [], hppMap: {} };
            }

            const tbody = root.querySelector('#soItemsBody');
            const addBtn = root.querySelector('#btnAddSoItem');
            const custSelect = root.querySelector('#soCustomerSelect');

            if (custSelect) {
                custSelect.addEventListener('change', () => this.syncCustomerFields(root, custSelect, true));
                this.syncCustomerFields(root, custSelect, false);
            }

            if (addBtn && tbody) {
                addBtn.addEventListener('click', () => {
                    this.appendRow(root, tbody, null);
                    this.recalculateAll(root);
                });
            }

            let initialItems = [];
            try {
                initialItems = JSON.parse(root.dataset.jfnInitialItems || '[]');
            } catch (_) {
                initialItems = [];
            }

            if (tbody) {
                if (Array.isArray(initialItems) && initialItems.length > 0) {
                    initialItems.forEach((it) => this.appendRow(root, tbody, it));
                } else {
                    this.appendRow(root, tbody, null);
                }
                this.recalculateAll(root);
            }
        },

        getConversionsForItem(itemId) {
            const list = (this.catalog.conversions || []).filter((c) => Number(c.item_id) === Number(itemId));
            if (list.length > 0) return list;
            return [{ unit_id: 1, unit_code: 'PCS', unit_name: 'Pieces', conversion_factor: 1, is_default_sales: true }];
        },

        getMarginRatio(itemId) {
            const found = (this.catalog.margins || []).find((m) => Number(m.item_id) === Number(itemId));
            const pct = found ? this.cleanNum(found.standard_margin_pct ?? found.margin_pct, 40) : 40;
            return pct / 100;
        },

        getBaseHpp(itemId) {
            const map = this.catalog.hppMap || {};
            return this.cleanNum(map[String(itemId)], 7000);
        },

        getSchemeForItem(itemId) {
            const schemes = Array.isArray(this.catalog.schemes) ? this.catalog.schemes : [];
            const specific = schemes.find((s) => Number(s.item_id) === Number(itemId));
            if (specific) return specific;
            const globalScheme = schemes.find((s) => s.item_id === null || s.item_id === '' || s.item_id === undefined);
            if (globalScheme) return globalScheme;

            return {
                name: 'Skema Diskon Progresif Reguler',
                method: 'PROGRESIF',
                min_margin_pct: 15,
                danger_zone_action: 'AUTO_CAP',
                tiers: [
                    { tier_order: 1, min_qty: 0, max_qty: 1000, discount_pct: 0 },
                    { tier_order: 2, min_qty: 1001, max_qty: 2000, discount_pct: 3 },
                    { tier_order: 3, min_qty: 2001, max_qty: null, discount_pct: 5 },
                ],
            };
        },

        appendRow(root, tbody, preset) {
            const idx = this.rowCounter++;
            const tr = document.createElement('tr');
            tr.dataset.rowIndex = String(idx);

            const itemsOptions = (this.catalog.items || [])
                .map((it) => {
                    const sel = preset && Number(preset.item_id) === Number(it.id) ? 'selected' : '';
                    const labelCode = it.code || it.sku || '';
                    return `<option value="${this.escapeText(it.id)}" ${sel}>${this.escapeText(labelCode)} — ${this.escapeText(it.name)}</option>`;
                })
                .join('');

            const qtyVal = preset ? this.cleanNum(preset.qty_ordered, 1) : 1;

            tr.innerHTML = `
        <td style="min-width:210px;">
          <select name="items[${idx}][item_id]" class="form-select form-select-sm js-so-item" required>
            ${itemsOptions}
          </select>
        </td>
        <td style="min-width:155px;">
          <select name="items[${idx}][unit_id]" class="form-select form-select-sm js-so-unit" required></select>
          <span class="jfn-so-submeta js-unit-conv-note" style="white-space:nowrap;">1 PCS = 1 PCS</span>
        </td>
        <td style="min-width:120px; width:130px;">
          <input
            type="number"
            step="1"
            min="1"
            name="items[${idx}][qty_ordered]"
            value="${this.escapeText(qtyVal)}"
            class="form-control form-control-sm text-end jfn-mono js-so-qty"
            style="min-width:90px; width:100%; color:#111827; background-color:#ffffff;"
            required
          >
          <span class="jfn-so-submeta text-end js-qty-base-note" style="white-space:nowrap;">= 1 PCS</span>
        </td>
        <td class="jfn-num">
          <div class="fw-semibold jfn-mono js-cell-hpp">Rp 0</div>
          <span class="jfn-so-submeta js-cell-hpp-base">Rp 0/PCS</span>
        </td>
        <td class="jfn-num">
          <div class="fw-semibold jfn-mono js-cell-floor">Rp 0</div>
          <span class="jfn-so-submeta js-cell-floor-base">Rp 0/PCS</span>
        </td>
        <td class="jfn-num">
          <div class="fw-semibold jfn-mono js-cell-normal">Rp 0</div>
          <span class="jfn-so-submeta js-cell-normal-base">Rp 0/PCS</span>
        </td>
        <td class="jfn-num" style="min-width:150px;">
          <div class="d-flex flex-column align-items-end gap-1">
            <button type="button" class="jfn-chip jfn-chip-amber jfn-mono js-tier-pop-btn" data-jfn-popover-target="tierPop_${idx}">
              - Rp 0 <i class="bi bi-chevron-down small"></i>
            </button>
            <span class="jfn-so-submeta js-scheme-badge-note">Otomatis (Skema)</span>
          </div>
          <div class="jfn-popover-panel" id="tierPop_${idx}">
            <div class="fw-semibold mb-2">Rincian Diskon Otomatis</div>
            <div class="js-tier-breakdown-body"></div>
          </div>
        </td>
        <td class="jfn-num">
          <div class="fw-semibold jfn-mono js-cell-net-unit">Rp 0</div>
          <span class="jfn-so-submeta js-cell-net-base">Rp 0/PCS</span>
        </td>
        <td class="jfn-num fw-bold jfn-mono js-cell-subtotal">Rp 0</td>
        <td class="jfn-nowrap js-cell-zone">
          <span class="jfn-chip jfn-chip-green">Zona Aman</span>
        </td>
        <td class="text-center">
          <button type="button" class="btn-jfn-ghost btn-jfn-sm text-danger js-remove-row" title="Hapus baris">
            <i class="bi bi-trash"></i>
          </button>
        </td>
      `;

            tbody.appendChild(tr);

            const itemSel = tr.querySelector('.js-so-item');
            const unitSel = tr.querySelector('.js-so-unit');

            const syncUnitDropdown = (preferredUnitId) => {
                const convs = this.getConversionsForItem(itemSel.value);
                const defaultConv = convs.find((c) => c.is_default_sales === true || c.is_default_sales === 't' || Number(c.is_default_sales) === 1);
                const targetUnitId = preferredUnitId ?? (defaultConv ? defaultConv.unit_id : convs[0]?.unit_id);

                unitSel.innerHTML = convs
                    .map((c) => {
                        const factorClean = this.cleanNum(c.conversion_factor, 1);
                        const sel = Number(targetUnitId) === Number(c.unit_id) ? 'selected' : '';
                        const unitLabel = `${this.escapeText(c.unit_code)} (${this.formatQty(factorClean)} PCS)`;
                        return `<option value="${this.escapeText(c.unit_id)}" data-factor="${this.escapeText(factorClean)}" data-code="${this.escapeText(c.unit_code)}" ${sel}>${unitLabel}</option>`;
                    })
                    .join('');
            };

            syncUnitDropdown(preset ? preset.unit_id : null);

            itemSel.addEventListener('change', () => {
                syncUnitDropdown(null);
                this.recalculateAll(root);
            });
            unitSel.addEventListener('change', () => this.recalculateAll(root));
            tr.querySelector('.js-so-qty').addEventListener('input', () => this.recalculateAll(root));

            tr.querySelector('.js-remove-row').addEventListener('click', () => {
                if (tbody.querySelectorAll('tr').length <= 1) {
                    if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
                        window.JfnERP.toast('Minimal satu item FG wajib ada pada Sales Order.', 'warning');
                    }
                    return;
                }
                const pop = document.getElementById(`tierPop_${idx}`);
                if (pop) pop.remove();
                tr.remove();
                this.recalculateAll(root);
            });

            if (window.JfnERP && typeof window.JfnERP.initPopovers === 'function') {
                window.JfnERP.initPopovers(tr);
            }
        },

        calcSchemeDiscount(scheme, qtyBase, normalPriceBase) {
            const method = String(scheme?.method || 'PROGRESIF').toUpperCase();
            let tiers = scheme?.tiers;
            if (typeof tiers === 'string') {
                try {
                    tiers = JSON.parse(tiers);
                } catch (_) {
                    tiers = [];
                }
            }
            if (!Array.isArray(tiers)) tiers = [];

            let total = 0;
            const lines = [];

            if (method === 'ALL_UNIT') {
                let matchedPct = 0;
                let matchedLabel = 'All-Unit';
                tiers.forEach((t) => {
                    const min = this.cleanNum(t.min_qty ?? t.min_qty_base, 0);
                    const maxRaw = t.max_qty ?? t.max_qty_base;
                    const max = maxRaw !== null && maxRaw !== '' && maxRaw !== undefined ? this.cleanNum(maxRaw, null) : null;
                    const pct = this.cleanNum(t.discount_pct, 0);
                    if (qtyBase >= min && (max === null || qtyBase <= max)) {
                        matchedPct = pct;
                        matchedLabel = `Tier ${t.tier_order || ''} (${this.formatQty(min)}–${max === null ? '∞' : this.formatQty(max)} PCS · ${pct}%)`;
                    }
                });
                total = Math.round(qtyBase * normalPriceBase * (matchedPct / 100));
                if (total > 0) {
                    lines.push({ label: matchedLabel, disc: total });
                }
                return { total, lines };
            }

            tiers.forEach((t) => {
                const min = this.cleanNum(t.min_qty ?? t.min_qty_base, 0);
                const maxRaw = t.max_qty ?? t.max_qty_base;
                const max = maxRaw !== null && maxRaw !== '' && maxRaw !== undefined ? this.cleanNum(maxRaw, null) : null;
                const pct = this.cleanNum(t.discount_pct, 0);

                const lowerBound = min > 0 ? min - 1 : 0;
                if (qtyBase <= lowerBound) return;

                const upper = max !== null && qtyBase > max ? max : qtyBase;
                const slice = Math.max(0, upper - lowerBound);
                if (slice <= 0) return;

                const disc = Math.round(slice * normalPriceBase * (pct / 100));
                total += disc;
                const rangeLabel = `Tier ${t.tier_order || ''} (${this.formatQty(min)}–${max === null ? '∞' : this.formatQty(max)} PCS · ${pct}%)`;
                lines.push({ label: rangeLabel, disc });
            });

            return { total, lines };
        },

        recalculateAll(root) {
            const rows = Array.from(root.querySelectorAll('#soItemsBody tr'));
            let grandGross = 0;
            let grandDisc = 0;
            let grandNet = 0;
            let grandBaseQty = 0;

            let hasDanger = false;
            let hasWarning = false;
            let hasAutocap = false;

            rows.forEach((tr) => {
                const idx = tr.dataset.rowIndex;
                const itemId = Number(tr.querySelector('.js-so-item').value || 0);
                const unitOpt = tr.querySelector('.js-so-unit').selectedOptions[0];
                const factor = this.cleanNum(unitOpt?.dataset.factor, 1);
                const unitCode = unitOpt?.dataset.code || 'PCS';
                const qty = Math.max(0, this.cleanNum(tr.querySelector('.js-so-qty').value, 0));

                const qtyBase = qty * factor;
                const hppBase = this.getBaseHpp(itemId);
                const margin = this.getMarginRatio(itemId);
                const scheme = this.getSchemeForItem(itemId);

                const minMarginPct = this.cleanNum(scheme.min_margin_pct, 15);
                const dangerAction = String(scheme.danger_zone_action || 'AUTO_CAP').toUpperCase();

                const hppUnit = Math.round(hppBase * factor);
                const floorBase = Math.round(hppBase * (1 + minMarginPct / 100));
                const floorUnit = Math.round(floorBase * factor);
                const normalBase = Math.round(hppBase * (1 + margin));
                const normalUnit = Math.round(normalBase * factor);

                const lineGross = qty * normalUnit;
                const tierRes = this.calcSchemeDiscount(scheme, qtyBase, normalBase);
                const rawDisc = Math.min(lineGross, tierRes.total);
                const rawNet = Math.max(0, lineGross - rawDisc);
                const rawNetBase = qtyBase > 0 ? Math.round(rawNet / qtyBase) : 0;

                let autocapAdj = 0;
                let finalDisc = rawDisc;

                if (rawNetBase < hppBase && dangerAction === 'AUTO_CAP') {
                    const maxSafeDisc = Math.max(0, lineGross - qty * floorUnit);
                    autocapAdj = Math.max(0, rawDisc - maxSafeDisc);
                    finalDisc = maxSafeDisc;
                    hasAutocap = true;
                }

                const lineNet = Math.max(0, lineGross - finalDisc);
                const netUnit = qty > 0 ? Math.round(lineNet / qty) : 0;
                const netBase = qtyBase > 0 ? Math.round(lineNet / qtyBase) : 0;

                tr.querySelector('.js-unit-conv-note').textContent = `1 ${unitCode} = ${this.formatQty(factor)} PCS`;
                tr.querySelector('.js-qty-base-note').textContent = `= ${this.formatQty(qtyBase)} PCS`;
                tr.querySelector('.js-cell-hpp').textContent = `${this.formatMoney(hppUnit)}/${unitCode}`;
                tr.querySelector('.js-cell-hpp-base').textContent = `${this.formatMoney(hppBase)}/PCS`;
                tr.querySelector('.js-cell-floor').textContent = `${this.formatMoney(floorUnit)}/${unitCode}`;
                tr.querySelector('.js-cell-floor-base').textContent = `${this.formatMoney(floorBase)}/PCS`;
                tr.querySelector('.js-cell-normal').textContent = `${this.formatMoney(normalUnit)}/${unitCode}`;
                tr.querySelector('.js-cell-normal-base').textContent = `${this.formatMoney(normalBase)}/PCS`;
                tr.querySelector('.js-tier-pop-btn').innerHTML = `- ${this.formatMoney(finalDisc)} <i class="bi bi-chevron-down small"></i>`;
                tr.querySelector('.js-scheme-badge-note').textContent = `${scheme.method || 'PROGRESIF'} · ${dangerAction}`;
                tr.querySelector('.js-cell-net-unit').textContent = `${this.formatMoney(netUnit)}/${unitCode}`;
                tr.querySelector('.js-cell-net-base').textContent = `${this.formatMoney(netBase)}/PCS`;
                tr.querySelector('.js-cell-subtotal').textContent = this.formatMoney(lineNet);

                const zoneCell = tr.querySelector('.js-cell-zone');
                tr.classList.remove('is-danger-row');
                if (netBase < hppBase) {
                    hasDanger = true;
                    tr.classList.add('is-danger-row');
                    zoneCell.innerHTML = `<span class="jfn-chip jfn-chip-red">Zona Bahaya</span>`;
                } else if (netBase < floorBase) {
                    hasWarning = true;
                    zoneCell.innerHTML = `<span class="jfn-chip jfn-chip-amber">Zona Peringatan</span>`;
                } else if (autocapAdj > 0) {
                    zoneCell.innerHTML = `<span class="jfn-chip jfn-chip-amber">Auto-Cap Aktif</span>`;
                } else {
                    zoneCell.innerHTML = `<span class="jfn-chip jfn-chip-green">Zona Aman</span>`;
                }

                const popBody = document.querySelector(`#tierPop_${idx} .js-tier-breakdown-body`);
                if (popBody) {
                    const tierHtml = tierRes.lines
                        .map(
                            (l) =>
                                `<div class="jfn-so-tier-line"><span>${this.escapeText(l.label)}</span><span class="jfn-mono">- ${this.formatMoney(l.disc)}</span></div>`
                        )
                        .join('');
                    popBody.innerHTML =
                        (tierHtml || '<div class="jfn-caption">Kuantitas masih pada tier 0% diskon.</div>') +
                        (autocapAdj > 0
                            ? `<div class="jfn-so-tier-line"><span>Pemangkasan Auto-Cap (VAL-040)</span><span class="jfn-mono text-warning">+ ${this.formatMoney(autocapAdj)}</span></div>`
                            : '') +
                        `<div class="jfn-so-tier-line fw-bold pt-2"><span>Total Diskon Otomatis</span><span class="jfn-mono">- ${this.formatMoney(finalDisc)}</span></div>`;
                }

                grandGross += lineGross;
                grandDisc += finalDisc;
                grandNet += lineNet;
                grandBaseQty += qtyBase;
            });

            const topBanner = root.querySelector('#soZoneTopBanner');
            const zoneBox = root.querySelector('#soZoneSummaryBox');
            const submitBtn = root.querySelector('#btnSubmitSo');
            const netRow = root.querySelector('#soGrandNetRow');

            root.querySelector('#soSummaryGross').textContent = this.formatMoney(grandGross);
            root.querySelector('#soSummaryDisc').textContent = `- ${this.formatMoney(grandDisc)}`;
            root.querySelector('#soSummaryNet').textContent = this.formatMoney(grandNet);
            root.querySelector('#soSummaryBaseQty').textContent = `Total Ekuivalen Dasar: ${this.formatQty(grandBaseQty)} PCS (acuan PRO D3)`;

            zoneBox.classList.remove('is-warning', 'is-danger');
            netRow.classList.remove('is-blocked');
            if (submitBtn) submitBtn.disabled = false;

            if (hasDanger) {
                topBanner.className = 'jfn-alert jfn-alert-danger';
                topBanner.innerHTML = '<div><i class="bi bi-shield-x me-2"></i><strong>Harga netto di bawah HPP. Transaksi ditolak, sesuaikan diskon. (VAL-039)</strong></div>';
                topBanner.classList.remove('d-none');

                zoneBox.classList.add('is-danger');
                zoneBox.innerHTML = '<strong>Hard Block (Zona Bahaya — VAL-039):</strong> Harga netto berada di bawah Estimasi HPP. Pengajuan SO diblokir sistem sampai kuantitas/skema diskon disesuaikan.';
                netRow.classList.add('is-blocked');
                if (submitBtn) submitBtn.disabled = true;
            } else if (hasWarning) {
                topBanner.className = 'jfn-alert jfn-alert-warning';
                topBanner.innerHTML = '<div><i class="bi bi-exclamation-triangle me-2"></i><strong>Harga netto di bawah batas margin minimum. SO berstatus Pending Approval dan menunggu keputusan Manager SO. (VAL-038)</strong></div>';
                topBanner.classList.remove('d-none');

                zoneBox.classList.add('is-warning');
                zoneBox.innerHTML = '<strong>Zona HPP Dokumen: Zona Peringatan (VAL-038)</strong> — Harga netto berada di antara HPP dan Floor Price. Memerlukan persetujuan Manager SO.';
            } else if (hasAutocap) {
                topBanner.className = 'jfn-alert jfn-alert-warning';
                topBanner.innerHTML = '<div><i class="bi bi-magic me-2"></i><strong>Diskon dipangkas otomatis ke batas maksimal aman. (VAL-040)</strong></div>';
                topBanner.classList.remove('d-none');

                zoneBox.classList.add('is-warning');
                zoneBox.innerHTML = '<strong>Auto-Cap Aktif (VAL-040):</strong> Diskon berlebih dipangkas otomatis sesuai skema sehingga harga netto berhenti tepat di Floor Price.';
            } else {
                topBanner.classList.add('d-none');
                zoneBox.innerHTML = '<strong>Zona Aman</strong> — Seluruh harga netto berada di atas Floor Price. Lolos validasi otomatis.';
            }
        },
    };

    document.addEventListener('DOMContentLoaded', () => {
        const formRoot = document.querySelector('[data-jfn-so-reguler-form]');
        if (formRoot) {
            JfnSalesForm.init(formRoot);
        }
    });
})(window, document);