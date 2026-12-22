<?php
$customers   = $customers ?? [];
$conversions = $conversions ?? [];
$rejectItems = $rejectItems ?? [];
$selectedCust = (string) old('customer_id', '');
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div
    id="soRejectFormRoot"
    data-reject-items="<?= esc(json_encode($rejectItems, JSON_UNESCAPED_UNICODE), 'attr') ?>"
    data-conversions="<?= esc(json_encode($conversions, JSON_UNESCAPED_UNICODE), 'attr') ?>">

    <div class="jfn-page-header">
        <div>
            <a href="<?= site_url('sales/orders') ?>" class="jfn-back-link"><i class="bi bi-arrow-left"></i> Kembali ke Daftar SO</a>
            <div class="jfn-so-title-row">
                <h1 class="jfn-h1">Buat Sales Order Reject (SO-REJ)</h1>
                <span class="jfn-chip jfn-chip-amber">Bypass Produksi D3</span>
            </div>
            <p class="jfn-caption mt-1 mb-0">Penjualan stok <code>WH-DEFECT</code> berstatus Siap Jual Reject memakai Harga Khusus Reject (tanpa PRO/WO).</p>
        </div>
    </div>

    <form method="post" action="<?= site_url('sales/orders/reject') ?>" data-jfn-lock-submit class="mt-3 d-flex flex-column gap-3">
        <?= csrf_field() ?>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <h2 class="jfn-section-title">
                    <span class="jfn-step-num" aria-hidden="true">1</span>
                    <span>Informasi Header SO Reject</span>
                </h2>
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label jfn-label">No. Dokumen</label>
                    <div class="jfn-so-lock-field">
                        <span class="jfn-doc-pill jfn-doc-so">SO-REJ-<?= currentPeriodYmWib() ?>-00xx</span>
                        <span class="jfn-caption">Otomatis</span>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label jfn-label jfn-required">Tanggal SO</label>
                    <input type="date" name="so_date" class="form-control" value="<?= esc((string) old('so_date', todayWib())) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label jfn-label">Tipe SO</label>
                    <div class="jfn-so-lock-field">
                        <span class="jfn-chip jfn-chip-amber">REJECT (WH-DEFECT)</span>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label jfn-label jfn-required mb-0">Customer</label>
                        <span id="rejCustCodePill" class="jfn-doc-pill jfn-doc-code">CUST</span>
                    </div>
                    <select name="customer_id" id="rejCustomerSelect" class="form-select" required>
                        <option value="">Pilih Customer...</option>
                        <?php foreach ($customers as $c): ?>
                            <option
                                value="<?= esc((string) $c['id']) ?>"
                                data-code="<?= esc((string) ($c['code'] ?? '')) ?>"
                                data-address="<?= esc((string) ($c['shipping_address'] ?? '')) ?>"
                                data-contact="<?= esc((string) ($c['contact_info'] ?? '')) ?>"
                                <?= (string) $c['id'] === $selectedCust ? 'selected' : '' ?>>
                                <?= esc((string) ($c['code'] ?? '')) ?> — <?= esc((string) ($c['name'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label jfn-label">Alamat Pengiriman</label>
                    <input type="text" id="rejShippingAddress" class="form-control" readonly placeholder="Otomatis mengikuti customer">
                </div>
                <div class="col-md-3">
                    <label class="form-label jfn-label">Kontak</label>
                    <input type="text" id="rejCustomerContact" class="form-control" readonly placeholder="Kontak customer">
                </div>
            </div>
        </div>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <div>
                    <h2 class="jfn-section-title">
                        <span class="jfn-step-num" aria-hidden="true">2</span>
                        <span>Detail Item Barang Reject</span>
                    </h2>
                    <p class="jfn-caption mb-0">Qty pesanan dalam PCS tidak boleh melebihi saldo <code>WH-DEFECT</code> Siap Jual Reject.</p>
                </div>
                <button type="button" id="btnAddRejRow" class="btn-jfn-secondary btn-jfn-sm">
                    <i class="bi bi-plus-lg"></i> Tambah Item
                </button>
            </div>

            <div class="jfn-table-wrap">
                <table class="jfn-table">
                    <thead>
                        <tr>
                            <th>Item FG Reject *</th>
                            <th>Satuan Jual *</th>
                            <th class="jfn-num">Stok WH-DEFECT</th>
                            <th class="jfn-num">Qty *</th>
                            <th class="jfn-num">Harga Reject / Unit</th>
                            <th class="jfn-num">Subtotal</th>
                            <th class="text-center">Hapus</th>
                        </tr>
                    </thead>
                    <tbody id="rejItemsBody"></tbody>
                </table>
            </div>

            <div class="row g-3 mt-2 align-items-center">
                <div class="col-md-7">
                    <span id="rejTotalBasePill" class="jfn-so-unit-pill">Total Ekuivalen Dasar: 0 PCS (WH-DEFECT)</span>
                </div>
                <div class="col-md-5">
                    <div class="jfn-so-totals-box">
                        <div class="jfn-so-totals-row is-grand">
                            <span>Total Tagihan SO-REJ</span>
                            <span id="rejGrandTotal" class="jfn-mono fs-5">Rp 0</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="jfn-card-footer">
                <a href="<?= site_url('sales/orders') ?>" class="btn-jfn-ghost">Batal</a>
                <button type="submit" name="submit_action" value="draft" class="btn-jfn-secondary">Simpan Draft</button>
                <button type="submit" id="btnSubmitRej" name="submit_action" value="submit" class="btn-jfn-primary">Simpan &amp; Ajukan SO-REJ</button>
            </div>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>
<?php $this->section('scripts'); ?>
<script>
    (function() {
        const root = document.getElementById('soRejectFormRoot');
        if (!root) return;

        const items = JSON.parse(root.dataset.rejectItems || '[]');
        const conversions = JSON.parse(root.dataset.conversions || '[]');
        const tbody = document.getElementById('rejItemsBody');
        const custSelect = document.getElementById('rejCustomerSelect');
        let rowIdx = 0;

        const syncCustomer = () => {
            const opt = custSelect.options[custSelect.selectedIndex];
            document.getElementById('rejCustCodePill').textContent = opt && opt.value ? (opt.dataset.code || 'CUST') : 'CUST';
            document.getElementById('rejShippingAddress').value = opt && opt.value ? (opt.dataset.address || '') : '';
            document.getElementById('rejCustomerContact').value = opt && opt.value ? (opt.dataset.contact || '') : '';
        };
        custSelect.addEventListener('change', syncCustomer);
        syncCustomer();

        const formatRp = (n) => 'Rp ' + Math.round(Number(n || 0)).toLocaleString('id-ID');
        const formatQty = (n) => Number(Number(n || 0).toFixed(4)).toLocaleString('id-ID');

        const recalc = () => {
            let grandTotal = 0;
            let grandBase = 0;
            let hasOverStock = false;

            tbody.querySelectorAll('tr').forEach((tr) => {
                const itemOpt = tr.querySelector('.js-rej-item').selectedOptions[0];
                const unitOpt = tr.querySelector('.js-rej-unit').selectedOptions[0];
                const qty = Math.max(0, Number(tr.querySelector('.js-rej-qty').value || 0));

                const basePrice = Number(itemOpt?.dataset.price || 0);
                const availPcs = Number(itemOpt?.dataset.stock || 0);
                const factor = Number(unitOpt?.dataset.factor || 1);
                const unitCode = unitOpt?.dataset.code || 'PCS';

                const qtyBase = qty * factor;
                const unitPrice = Math.round(basePrice * factor);
                const subtotal = qty * unitPrice;

                tr.querySelector('.js-rej-stock').textContent = `${formatQty(availPcs)} PCS`;
                tr.querySelector('.js-rej-base-note').textContent = `= ${formatQty(qtyBase)} PCS`;
                tr.querySelector('.js-rej-price').textContent = `${formatRp(unitPrice)}/${unitCode}`;
                tr.querySelector('.js-rej-subtotal').textContent = formatRp(subtotal);

                if (qtyBase > availPcs) {
                    hasOverStock = true;
                    tr.classList.add('is-danger-row');
                } else {
                    tr.classList.remove('is-danger-row');
                }

                grandTotal += subtotal;
                grandBase += qtyBase;
            });

            document.getElementById('rejTotalBasePill').textContent = `Total Ekuivalen Dasar: ${formatQty(grandBase)} PCS (WH-DEFECT)`;
            document.getElementById('rejGrandTotal').textContent = formatRp(grandTotal);
            document.getElementById('btnSubmitRej').disabled = hasOverStock;
        };

        const addRow = () => {
            const idx = rowIdx++;
            const tr = document.createElement('tr');
            const opts = items.map((it) =>
                `<option value="${it.item_id}" data-price="${it.reject_price_base}" data-stock="${it.available_pcs}">${it.item_code} — ${it.item_name}</option>`
            ).join('');

            tr.innerHTML = `
            <td style="min-width:220px;">
                <select name="items[${idx}][item_id]" class="form-select js-rej-item" required>${opts}</select>
            </td>
            <td style="min-width:155px;">
                <select name="items[${idx}][unit_id]" class="form-select js-rej-unit" required></select>
            </td>
            <td class="jfn-num jfn-mono js-rej-stock">0 PCS</td>
            <td style="min-width:120px;">
                <input type="number" step="1" min="1" name="items[${idx}][qty_ordered]" value="1" class="form-control text-end jfn-mono js-rej-qty" required>
                <span class="jfn-so-submeta text-end js-rej-base-note">= 1 PCS</span>
            </td>
            <td class="jfn-num jfn-mono js-rej-price">Rp 0</td>
            <td class="jfn-num fw-bold jfn-mono js-rej-subtotal">Rp 0</td>
            <td class="text-center">
                <button type="button" class="btn-jfn-ghost btn-jfn-sm text-danger js-rej-del"><i class="bi bi-trash"></i></button>
            </td>
        `;
            tbody.appendChild(tr);

            const itemSel = tr.querySelector('.js-rej-item');
            const unitSel = tr.querySelector('.js-rej-unit');

            const syncUnits = () => {
                const list = conversions.filter((c) => Number(c.item_id) === Number(itemSel.value));
                const rows = list.length > 0 ? list : [{
                    unit_id: 1,
                    unit_code: 'PCS',
                    conversion_factor: 1
                }];
                unitSel.innerHTML = rows.map((c) =>
                    `<option value="${c.unit_id}" data-factor="${Number(c.conversion_factor)}" data-code="${c.unit_code}">${c.unit_code} (${Number(c.conversion_factor)} PCS)</option>`
                ).join('');
            };

            syncUnits();
            itemSel.addEventListener('change', () => {
                syncUnits();
                recalc();
            });
            unitSel.addEventListener('change', recalc);
            tr.querySelector('.js-rej-qty').addEventListener('input', recalc);
            tr.querySelector('.js-rej-del').addEventListener('click', () => {
                if (tbody.querySelectorAll('tr').length <= 1) return;
                tr.remove();
                recalc();
            });
            recalc();
        };

        document.getElementById('btnAddRejRow').addEventListener('click', addRow);
        addRow();
    })();
</script>
<?php $this->endSection(); ?>