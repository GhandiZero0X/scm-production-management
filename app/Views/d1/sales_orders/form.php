<?php
$mode    = $mode ?? 'create';
$order   = isset($order) && is_array($order) ? $order : [];
$catalog = $catalog ?? ['customers' => [], 'items' => [], 'units' => [], 'conversions' => [], 'margins' => [], 'tiers' => [], 'hppMap' => []];
$isEdit  = $mode === 'edit' && is_array($order);

$actionUrl          = $isEdit ? site_url('sales/orders/' . $order['id'] . '/update') : site_url('sales/orders');
$selectedCustomerId = (string) old('customer_id', (string) ($order['customer_id'] ?? ''));
$soDateValue        = (string) old('so_date', (string) ($order['so_date'] ?? $order['order_date'] ?? todayWib()));
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div
    data-jfn-so-reguler-form
    data-jfn-sales-catalog="<?= esc(json_encode($catalog, JSON_UNESCAPED_UNICODE), 'attr') ?>"
    data-jfn-initial-items="<?= esc(json_encode($order['items'] ?? [], JSON_UNESCAPED_UNICODE), 'attr') ?>">

    <div class="jfn-page-header">
        <div>
            <a href="<?= site_url('sales/orders') ?>" class="jfn-back-link"><i class="bi bi-arrow-left"></i> Kembali ke Daftar SO</a>
            <div class="jfn-so-title-row">
                <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Sales Order Draft' : 'Buat Sales Order Reguler' ?></h1>
                <?php if ($isEdit): ?>
                    <span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $order['so_number']) ?></span>
                    <span class="jfn-chip <?= ($order['status'] ?? '') === 'Draft' ? 'jfn-chip-amber' : 'jfn-chip-gray' ?>">
                        <?= esc((string) ($order['status'] ?? 'Draft')) ?>
                    </span>
                <?php endif; ?>
            </div>
            <p class="jfn-caption mt-1 mb-0">Harga Jual Normal dihitung otomatis: (Estimasi HPP dasar &times; Konversi Satuan) &times; (1 + Margin Standar). Tier diskon dievaluasi dari total PCS.</p>
        </div>
    </div>

    <?php if ($isEdit && ! empty($order['revision_notes'])): ?>
        <div class="jfn-so-banner-note mt-3">
            <i class="bi bi-chat-square-text-fill fs-5"></i>
            <div>
                <strong>Catatan Revisi Manager SO:</strong> <?= esc((string) $order['revision_notes']) ?>
            </div>
        </div>
    <?php endif; ?>

    <div id="soZoneTopBanner" class="jfn-alert jfn-alert-warning d-none mt-3"></div>

    <form method="post" action="<?= $actionUrl ?>" data-jfn-lock-submit class="mt-3 d-flex flex-column gap-3">
        <?= csrf_field() ?>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <h2 class="jfn-h3">Informasi Header Sales Order</h2>
                <?php if ($isEdit): ?>
                    <span class="jfn-caption"><i class="bi bi-lock me-1"></i>Nomor &amp; tipe dokumen tidak dapat diubah</span>
                <?php endif; ?>
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label jfn-label">No. SO <?= $isEdit ? '(Terkunci)' : '' ?></label>
                    <div class="jfn-so-lock-field">
                        <span class="jfn-doc-pill jfn-doc-so"><?= $isEdit ? esc((string) $order['so_number']) : 'SO-' . currentPeriodYmWib() . '-00xx' ?></span>
                        <span class="jfn-caption"><?= $isEdit ? '<i class="bi bi-lock"></i>' : 'Otomatis' ?></span>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label jfn-label jfn-required">Tanggal SO</label>
                    <input type="date" name="so_date" class="form-control" value="<?= esc($soDateValue) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label jfn-label">Tipe SO <?= $isEdit ? '(Terkunci)' : '' ?></label>
                    <div class="jfn-so-lock-field">
                        <span class="jfn-chip jfn-chip-gray">Reguler</span>
                        <?php if ($isEdit): ?><i class="bi bi-lock"></i><?php endif; ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label jfn-label jfn-required mb-0">Customer</label>
                        <span id="soCustomerCodePill" class="jfn-doc-pill jfn-doc-code"><?= esc((string) ($order['customer_code'] ?? 'CUST')) ?></span>
                    </div>
                    <select name="customer_id" id="soCustomerSelect" class="form-select" required>
                        <option value="">Pilih Customer...</option>
                        <?php foreach ($catalog['customers'] as $c): ?>
                            <?php
                            $addrVal    = (string) ($c['shipping_address'] ?? $c['address'] ?? '');
                            $contactVal = (string) ($c['contact_info'] ?? $c['phone'] ?? '');
                            ?>
                            <option
                                value="<?= esc((string) $c['id']) ?>"
                                data-code="<?= esc((string) ($c['code'] ?? '')) ?>"
                                data-address="<?= esc($addrVal) ?>"
                                data-contact="<?= esc($contactVal) ?>"
                                <?= (string) $c['id'] === $selectedCustomerId ? 'selected' : '' ?>>
                                <?= esc((string) ($c['code'] ?? '')) ?> — <?= esc((string) ($c['name'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label jfn-label">Alamat Pengiriman</label>
                    <input type="text" name="shipping_address" id="soShippingAddress" class="form-control" value="<?= esc((string) old('shipping_address', (string) ($order['shipping_address'] ?? ''))) ?>" placeholder="Alamat tujuan pengiriman">
                </div>
                <div class="col-md-3">
                    <label class="form-label jfn-label">Kontak</label>
                    <input type="text" name="customer_contact" id="soCustomerContact" class="form-control" value="<?= esc((string) old('customer_contact', (string) ($order['customer_contact'] ?? $order['customer_phone'] ?? ''))) ?>" placeholder="Kontak customer" readonly>
                </div>
            </div>
        </div>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <div>
                    <h2 class="jfn-h3">Detail Item Finished Goods (FG)</h2>
                    <p class="jfn-caption mb-0">Harga Jual Normal = (Estimasi HPP dasar &times; Konversi Satuan) &times; (1 + Margin Standar). Tier diskon &amp; pengaman HPP dievaluasi berdasarkan total satuan dasar (PCS).</p>
                </div>
                <button type="button" id="btnAddSoItem" class="btn-jfn-secondary btn-jfn-sm">
                    <i class="bi bi-plus-lg"></i> Tambah Item
                </button>
            </div>

            <div class="jfn-table-wrap">
                <table class="jfn-table">
                    <thead>
                        <tr>
                            <th>Item FG *</th>
                            <th>Satuan Jual *</th>
                            <th class="jfn-num">Qty *</th>
                            <th class="jfn-num">Est. HPP</th>
                            <th class="jfn-num">Floor Price</th>
                            <th class="jfn-num">Harga Normal</th>
                            <th class="jfn-num">Diskon &amp; Auto-Cap</th>
                            <th class="jfn-num">Harga Netto/Unit</th>
                            <th class="jfn-num">Subtotal Netto</th>
                            <th>Zona</th>
                            <th class="text-center">Hapus</th>
                        </tr>
                    </thead>
                    <tbody id="soItemsBody"></tbody>
                </table>
            </div>
        </div>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <h2 class="jfn-h3">Ringkasan &amp; Validasi 3 Zona</h2>
            </div>

            <div class="row g-3 align-items-stretch">
                <div class="col-lg-7 d-flex flex-column justify-content-between gap-2">
                    <div id="soZoneSummaryBox" class="jfn-so-zone-box">
                        <strong>Zona Aman</strong> — Seluruh harga netto berada di atas Floor Price (Margin Min. 15%). Lolos validasi otomatis.
                    </div>
                    <div>
                        <span id="soSummaryBaseQty" class="jfn-so-unit-pill">Total Ekuivalen Dasar: 0 PCS (acuan PRO D3)</span>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="jfn-so-totals-box">
                        <div class="jfn-so-totals-row">
                            <span class="text-muted">Penjualan Kotor (Bruto)</span>
                            <span id="soSummaryGross" class="jfn-mono fw-semibold">Rp 0</span>
                        </div>
                        <div class="jfn-so-totals-row">
                            <span class="text-muted">Total Diskon</span>
                            <span id="soSummaryDisc" class="jfn-mono text-danger">- Rp 0</span>
                        </div>
                        <div id="soGrandNetRow" class="jfn-so-totals-row is-grand">
                            <span>Total Netto</span>
                            <span id="soSummaryNet" class="jfn-mono fs-5">Rp 0</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="jfn-card-footer">
                <a href="<?= site_url('sales/orders') ?>" class="btn-jfn-ghost">Batal</a>
                <button type="submit" name="submit_action" value="draft" class="btn-jfn-secondary">Simpan Draft</button>
                <button type="submit" id="btnSubmitSo" name="submit_action" value="submit" class="btn-jfn-primary">
                    <?= $isEdit ? 'Simpan & Ajukan Ulang' : 'Simpan & Ajukan SO' ?>
                </button>
            </div>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>
<?php $this->section('scripts'); ?>
<script src="<?= base_url('assets/js/sales.js') ?>"></script>
<?php $this->endSection(); ?>