/*!
 * PT JATIM FOOD NUSANTARA — Domain D1 Sales Order Reguler Interactive Engine
 * Kalkulasi Multi-Satuan, Diskon Bertingkat Progresif, Auto-Cap (VAL-040),
 * Zona Peringatan (VAL-038), dan Hard Block Zona Bahaya (VAL-039).
 */
(function (window, document) {
    'use strict';

    const JfnSalesForm = {
        catalog: { items: [], conversions: [], margins: [], tiers: [], hppMap: {} },
        rowCounter: 0,

        init(root) {
            if (!root) return;
            try {
                this.catalog = JSON.parse(root.dataset.jfnSalesCatalog || '{}');
            } catch (_) {
                this.catalog = { items: [], conversions: [], margins: [], tiers: [], hppMap: {} };
            }

            const tbody = root.querySelector('#soItemsBody');
            const addBtn = root.querySelector('#btnAddSoItem');
            const custSelect = root.querySelector('#soCustomerSelect');

            if (custSelect) {
                custSelect.addEventListener('change', () => {
                    const opt = custSelect.options[custSelect.selectedIndex];
                    const addrInput = root.querySelector('#soShippingAddress');
                    const phoneInput = root.querySelector('#soCustomerPhone');
                    const codePill = root.querySelector('#soCustomerCodePill');

                    if (opt && opt.value) {
                        if (addrInput && !addrInput.dataset.userEdited) addrInput.value = opt.dataset.address || '';
                        if (phoneInput) phoneInput.value = opt.dataset.phone || '';
                        if (codePill) codePill.textContent = opt.dataset.code || '';
                    }
                });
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
                if (initialItems.length > 0) {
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
            return [{ unit_id: 1, unit_code: 'PCS', unit_name: 'Pieces', conversion_factor: 1 }];
        },

        getMarginRatio(itemId) {
            const found = (this.catalog.margins || []).find((m) => Number(m.item_id) === Number(itemId));
            return found ? Number(found.margin_pct || 40) / 100 : 0.4;
        },

        getBaseHpp(itemId) {
            const map = this.catalog.hppMap || {};
            return Number(map[String(itemId)] || 7000);
        },

        appendRow(root, tbody, preset) {
            const idx = this.rowCounter++;
            const tr = document.createElement('tr');
            tr.dataset.rowIndex = String(idx);

            const itemsOptions = (this.catalog.items || [])
                .map((it) => {
                    const sel = preset && Number(preset.item_id) === Number(it.id) ? 'selected' : '';
                    return `<option value="${it.id}" ${sel}>${window.JfnERP.escapeHtml(it.sku)} — ${window.JfnERP.escapeHtml(it.name)}</option>`;
                })
                .join('');

            const qtyVal = preset ? Number(preset.qty_ordered || 1) : 1;
            const manualDiscVal = preset ? Number(preset.manual_discount || 0) : 0;
            const autoCapChecked = preset && Number(preset.discount_autocap_adjustment || 0) > 0 ? 'checked' : '';

            tr.innerHTML = `
        <td style="min-width:210px;">
          <select name="items[${idx}][item_id]" class="form-select form-select-sm js-so-item" required>
            ${itemsOptions}
          </select>
        </td>
        <td style="min-width:155px;">
          <select name="items[${idx}][unit_id]" class="form-select form-select-sm js-so-unit" required></select>
          <span class="jfn-so-submeta js-unit-conv-note">1 PCS = 1 PCS</span>
        </td>
        <td style="width:115px;">
          <input type="number" step="1" min="1" name="items[${idx}][qty_ordered]" value="${qtyVal}" data-jfn-positive class="form-control form-control-sm text-end jfn-mono js-so-qty" required>
          <span class="jfn-so-submeta text-end js-qty-base-note">= 1 PCS</span>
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
        <td class="jfn-num" style="min-width:155px;">
          <div class="d-flex flex-column align-items-end gap-1">
            <button type="button" class="jfn-chip jfn-chip-amber jfn-mono js-tier-pop-btn" data-jfn-popover-target="tierPop_${idx}">
              - Rp 0 <i class="bi bi-chevron-down small"></i>
            </button>
            <input type="number" step="100" min="0" name="items[${idx}][manual_discount]" value="${manualDiscVal}" class="form-control form-control-sm text-end jfn-mono js-so-manual-disc" placeholder="Promo Rp">
            <label class="form-check-label small d-inline-flex align-items-center gap-1 text-muted">
              <input type="checkbox" name="items[${idx}][auto_cap_enabled]" value="1" class="form-check-input m-0 js-so-autocap" ${autoCapChecked}> Auto-Cap
            </label>
          </div>
          <div class="jfn-popover-panel" id="tierPop_${idx}">
            <div class="fw-semibold mb-2">Rincian Diskon Progresif</div>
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
                unitSel.innerHTML = convs
                    .map((c) => {
                        const sel = preferredUnitId && Number(preferredUnitId) === Number(c.unit_id) ? 'selected' : '';
                        return `<option value="${c.unit_id}" data-factor="${c.conversion_factor}" data-code="${window.JfnERP.escapeHtml(c.unit_code)}" ${sel}>${window.JfnERP.escapeHtml(c.unit_code)} (${c.conversion_factor} PCS)</option>`;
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
            tr.querySelector('.js-so-manual-disc').addEventListener('input', () => this.recalculateAll(root));
            tr.querySelector('.js-so-autocap').addEventListener('change', () => this.recalculateAll(root));

            tr.querySelector('.js-remove-row').addEventListener('click', () => {
                if (tbody.querySelectorAll('tr').length <= 1) {
                    window.JfnERP.toast('Minimal satu item FG wajib ada pada Sales Order.', 'warning');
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

        calcTierDiscount(qtyBase, normalPriceBase) {
            const tiers = (this.catalog.tiers && this.catalog.tiers.length > 0)
                ? this.catalog.tiers
                : [
                    { label: 'Tier 1 (0–1.000 PCS - 0%)', min_qty_base: 0, max_qty_base: 1000, discount_pct: 0 },
                    { label: 'Tier 2 (1.001–2.000 PCS - 3%)', min_qty_base: 1000, max_qty_base: 2000, discount_pct: 3 },
                    { label: 'Tier 3 (> 2.000 PCS - 5%)', min_qty_base: 2000, max_qty_base: null, discount_pct: 5 },
                ];

            let total = 0;
            const lines = [];

            tiers.forEach((t) => {
                const min = Number(t.min_qty_base || 0);
                const max = t.max_qty_base !== null && t.max_qty_base !== '' ? Number(t.max_qty_base) : null;
                const pct = Number(t.discount_pct || 0);
                if (qtyBase <= min) return;

                const upper = max !== null && qtyBase > max ? max : qtyBase;
                const slice = Math.max(0, upper - min);
                if (slice <= 0) return;

                const disc = Math.round(slice * normalPriceBase * (pct / 100));
                total += disc;
                lines.push({ label: t.label || 'Tier', slice, unitPrice: normalPriceBase, disc });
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
                const factor = Number(unitOpt?.dataset.factor || 1);
                const unitCode = unitOpt?.dataset.code || 'PCS';
                const qty = Math.max(0, Number(tr.querySelector('.js-so-qty').value || 0));
                const manualDisc = Math.max(0, Number(tr.querySelector('.js-so-manual-disc').value || 0));
                const autoCap = tr.querySelector('.js-so-autocap').checked;

                const qtyBase = qty * factor;
                const hppBase = this.getBaseHpp(itemId);
                const margin = this.getMarginRatio(itemId);

                const hppUnit = Math.round(hppBase * factor);
                const floorBase = Math.round(hppBase * 1.15);
                const floorUnit = Math.round(floorBase * factor);
                const normalBase = Math.round(hppBase * (1 + margin));
                const normalUnit = Math.round(normalBase * factor);

                const lineGross = qty * normalUnit;
                const tierRes = this.calcTierDiscount(qtyBase, normalBase);
                const rawDisc = Math.min(lineGross, tierRes.total + manualDisc);
                const maxSafeDisc = Math.max(0, lineGross - qty * floorUnit);

                let autocapAdj = 0;
                let finalDisc = rawDisc;
                if (autoCap && rawDisc > maxSafeDisc) {
                    autocapAdj = rawDisc - maxSafeDisc;
                    finalDisc = maxSafeDisc;
                    hasAutocap = true;
                }

                const lineNet = Math.max(0, lineGross - finalDisc);
                const netUnit = qty > 0 ? Math.round(lineNet / qty) : 0;
                const netBase = qtyBase > 0 ? Math.round(lineNet / qtyBase) : 0;

                tr.querySelector('.js-unit-conv-note').textContent = `1 ${unitCode} = ${window.JfnERP.formatNumber(factor, 0)} PCS`;
                tr.querySelector('.js-qty-base-note').textContent = `= ${window.JfnERP.formatNumber(qtyBase, 0)} PCS`;
                tr.querySelector('.js-cell-hpp').textContent = `${window.JfnERP.formatRupiah(hppUnit)}/${unitCode}`;
                tr.querySelector('.js-cell-hpp-base').textContent = `${window.JfnERP.formatRupiah(hppBase)}/PCS`;
                tr.querySelector('.js-cell-floor').textContent = `${window.JfnERP.formatRupiah(floorUnit)}/${unitCode}`;
                tr.querySelector('.js-cell-floor-base').textContent = `${window.JfnERP.formatRupiah(floorBase)}/PCS`;
                tr.querySelector('.js-cell-normal').textContent = `${window.JfnERP.formatRupiah(normalUnit)}/${unitCode}`;
                tr.querySelector('.js-cell-normal-base').textContent = `${window.JfnERP.formatRupiah(normalBase)}/PCS`;
                tr.querySelector('.js-tier-pop-btn').innerHTML = `- ${window.JfnERP.formatRupiah(finalDisc)} <i class="bi bi-chevron-down small"></i>`;
                tr.querySelector('.js-cell-net-unit').textContent = `${window.JfnERP.formatRupiah(netUnit)}/${unitCode}`;
                tr.querySelector('.js-cell-net-base').textContent = `${window.JfnERP.formatRupiah(netBase)}/PCS`;
                tr.querySelector('.js-cell-subtotal').textContent = window.JfnERP.formatRupiah(lineNet);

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
                                `<div class="jfn-so-tier-line"><span>${window.JfnERP.escapeHtml(l.label)}</span><span class="jfn-mono">- ${window.JfnERP.formatRupiah(l.disc)}</span></div>`
                        )
                        .join('');
                    popBody.innerHTML =
                        (tierHtml || '<div class="jfn-caption">Tidak ada potongan tier.</div>') +
                        `<div class="jfn-so-tier-line"><span>Penyesuaian Auto-Cap</span><span class="jfn-mono text-warning">+ ${window.JfnERP.formatRupiah(autocapAdj)}</span></div>` +
                        `<div class="jfn-so-tier-line fw-bold pt-2"><span>Total Diskon Akhir</span><span class="jfn-mono">- ${window.JfnERP.formatRupiah(finalDisc)}</span></div>`;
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

            root.querySelector('#soSummaryGross').textContent = window.JfnERP.formatRupiah(grandGross);
            root.querySelector('#soSummaryDisc').textContent = `- ${window.JfnERP.formatRupiah(grandDisc)}`;
            root.querySelector('#soSummaryNet').textContent = window.JfnERP.formatRupiah(grandNet);
            root.querySelector('#soSummaryBaseQty').textContent = `Total Ekuivalen Dasar: ${window.JfnERP.formatNumber(grandBaseQty, 0)} PCS (acuan PRO D3)`;

            zoneBox.classList.remove('is-warning', 'is-danger');
            netRow.classList.remove('is-blocked');
            if (submitBtn) submitBtn.disabled = false;

            if (hasDanger) {
                topBanner.className = 'jfn-alert jfn-alert-danger';
                topBanner.innerHTML = '<div><i class="bi bi-shield-x me-2"></i><strong>Harga netto di bawah HPP. Transaksi ditolak, sesuaikan diskon. (VAL-039)</strong></div>';
                topBanner.classList.remove('d-none');

                zoneBox.classList.add('is-danger');
                zoneBox.innerHTML = '<strong>Hard Block (Zona Bahaya — VAL-039):</strong> Harga netto berada di bawah Estimasi HPP. Pengajuan SO diblokir sistem sampai diskon dikurangi atau Auto-Cap diaktifkan.';
                netRow.classList.add('is-blocked');
                if (submitBtn) submitBtn.disabled = true;
            } else if (hasWarning) {
                topBanner.className = 'jfn-alert jfn-alert-warning';
                topBanner.innerHTML = '<div><i class="bi bi-exclamation-triangle me-2"></i><strong>Zona Peringatan (VAL-038):</strong> Harga netto berada di bawah Floor Price (Margin Min. 15%). Saat diajukan, SO berstatus <strong>Pending Approval</strong> dan menunggu keputusan Manager SO.</div>';
                topBanner.classList.remove('d-none');

                zoneBox.classList.add('is-warning');
                zoneBox.innerHTML = '<strong>Zona HPP Dokumen: Zona Peringatan</strong> — Harga netto berada di antara HPP dan Floor Price. Memerlukan persetujuan Manager SO.';
            } else if (hasAutocap) {
                topBanner.className = 'jfn-alert jfn-alert-warning';
                topBanner.innerHTML = '<div><i class="bi bi-magic me-2"></i><strong>Diskon dipangkas otomatis ke batas maksimal aman. (VAL-040)</strong> Pengaman Auto-Cap menjaga harga netto tetap berada pada Floor Price.</div>';
                topBanner.classList.remove('d-none');

                zoneBox.classList.add('is-warning');
                zoneBox.innerHTML = '<strong>Auto-Cap Aktif (VAL-040):</strong> Diskon berlebih dipangkas otomatis sehingga harga netto berhenti tepat di Floor Price.';
            } else {
                topBanner.classList.add('d-none');
                zoneBox.innerHTML = '<strong>Zona Aman</strong> — Seluruh harga netto berada di atas Floor Price (Margin Min. 15%). Lolos validasi otomatis.';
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