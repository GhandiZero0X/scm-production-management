<?php
$mode    = $mode ?? 'create';
$order             = isset($order) && is_array($order) ? $order : [];
$catalog           = $catalog ?? ['customers' => [], 'items' => [], 'units' => [], 'conversions' => [], 'margins' => [], 'tiers' => [], 'hppMap' => []];
$customerCreditMap = isset($customerCreditMap) && is_array($customerCreditMap) ? $customerCreditMap : [];
$isEdit            = $mode === 'edit' && is_array($order);

$actionUrl          = $isEdit ? site_url('sales/orders/' . $order['id'] . '/update') : site_url('sales/orders');
$selectedCustomerId = (string) old('customer_id', (string) ($order['customer_id'] ?? ''));
$soDateValue        = (string) old('so_date', (string) ($order['so_date'] ?? $order['order_date'] ?? todayWib()));
$oldNonProfitReason = (string) old('non_profit_reason', (string) ($order['non_profit_reason'] ?? ''));
$oldNonProfitNotes  = (string) old('non_profit_notes', (string) ($order['non_profit_notes'] ?? ''));
$oldSettlement      = (string) old('settlement_option', (string) ($order['settlement_option'] ?? ''));
$oldGuaranteeType   = (string) old('guarantee_type', (string) ($order['guarantee_type'] ?? ''));
$oldGuaranteeValue  = (string) old('guarantee_value', (string) ($order['guarantee_value'] ?? ''));
$oldGuaranteeDoc    = (string) old('guarantee_doc_number', (string) ($order['guarantee_doc_number'] ?? ''));
$oldGuaranteeDue    = (string) old('guarantee_due_date', (string) ($order['guarantee_due_date'] ?? ''));
$oldGuaranteeNotes  = (string) old('guarantee_notes', (string) ($order['guarantee_notes'] ?? ''));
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
            <a href="<?= site_url('sales/orders') ?>" class="jfn-back-link"><i class="bi bi-arrow-left"></i> Kembali ke Daftar</a>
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
                <h2 class="jfn-section-title"><span class="jfn-step-num" aria-hidden="true">1</span><span>Informasi Header Sales Order</span></h2>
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
                    <h2 class="jfn-section-title"><span class="jfn-step-num" aria-hidden="true">2</span><span>Detail Item Finished Goods (FG)</span></h2>
                    <p class="jfn-caption mb-0">Harga Jual Normal = (Estimasi HPP dasar &times; Konversi Satuan) &times; (1 + Margin Standar). Tier diskon &amp; pengaman HPP dievaluasi berdasarkan total satuan dasar (PCS).</p>
                </div>
                <button type="button" id="btnAddSoItem" class="btn-jfn-secondary btn-jfn-sm">
                    <i class="bi bi-plus-lg"></i> Tambah Item
                </button>
            </div>

            <div class="jfn-so-fit-wrap">
                <table class="jfn-table jfn-so-fit-table w-100 mb-0">
                    <thead>
                        <tr>
                            <th style="width:16%;">Item FG *</th>
                            <th style="width:10%;">Satuan *</th>
                            <th class="jfn-num" style="width:6.5%;">Qty *</th>
                            <th class="jfn-num" style="width:9%;">Est. HPP</th>
                            <th class="jfn-num" style="width:9%;">Floor Price</th>
                            <th class="jfn-num" style="width:9%;">Harga Normal</th>
                            <th class="jfn-num" style="width:10.5%;">Diskon</th>
                            <th class="jfn-num" style="width:9%;">Netto/Unit</th>
                            <th class="jfn-num" style="width:9.5%;">Subtotal Netto</th>
                            <th class="text-center" style="width:7.5%;">Zona</th>
                            <th class="text-center" style="width:4%;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="soItemsBody"></tbody>
                </table>
            </div>
        </div>

        <!-- Indikator Kredit & Tunggakan Customer (ERD v3) -->
        <div class="jfn-card" id="soCreditCard">
            <div class="jfn-card-header">
                <h2 class="jfn-h3 mb-0">Indikator Kredit &amp; Tunggakan Customer</h2>
                <span id="soCreditStatusChip" class="jfn-chip jfn-chip-gray">Pilih Customer</span>
            </div>
            <div class="row g-3" id="soCreditMetrics">
                <div class="col-md-3">
                    <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius:4px;">
                        <div class="jfn-caption">Batas Kredit (Limit)</div>
                        <div class="fw-bold jfn-mono" id="soCredLimit">Rp 0</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius:4px;">
                        <div class="jfn-caption">Limit Terpakai Saat Ini (Piutang)</div>
                        <div class="fw-bold jfn-mono" id="soCredExposure">Rp 0</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius:4px;">
                        <div class="jfn-caption">Limit Terpakai Setelah SO Ini</div>
                        <div class="fw-bold jfn-mono" id="soCredProjected">Rp 0</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius:4px;">
                        <div class="jfn-caption">Tunggakan DO Jatuh Tempo</div>
                        <div class="fw-bold jfn-mono" id="soCredArrears">Rp 0</div>
                    </div>
                </div>
            </div>

            <div id="soCreditOptionBox" class="mt-3 pt-3 border-top <?= ($oldSettlement !== '') ? '' : 'd-none' ?>">
                <div class="jfn-alert jfn-alert-warning py-2 mb-3">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    <span id="soCreditAlertText" style="font-size:14.5px;">Customer melebihi batas kredit atau memiliki tunggakan DO lewat jatuh tempo. Pilih opsi penyelesaian di bawah ini (SO diteruskan ke approval Direksi).</span>
                </div>
                <div class="row g-3">
                    <div class="col-md-4" id="soSettlementSelectWrap">
                        <label for="settlement_option" class="form-label jfn-label">Opsi Penyelesaian Kredit <span class="text-danger">*</span></label>
                        <select name="settlement_option" id="settlement_option" class="form-select">
                            <option value="">Pilih Opsi...</option>
                            <option value="LUNAS_DULU" <?= $oldSettlement === 'LUNAS_DULU' ? 'selected' : '' ?>>LUNAS_DULU (Lunasi tunggakan terlebih dahulu)</option>
                            <option value="JAMINAN" <?= $oldSettlement === 'JAMINAN' ? 'selected' : '' ?>>JAMINAN (DP / Down Payment)</option>
                        </select>
                    </div>
                </div>

                <div id="soGuaranteeFields" class="row g-3 mt-1 <?= $oldSettlement === 'JAMINAN' ? '' : 'd-none' ?>">
                    <div class="col-md-4">
                        <label class="form-label jfn-label">Jenis Jaminan</label>
                        <input type="hidden" name="guarantee_type" id="guarantee_type" value="DP">
                        <div class="form-control bg-light fw-semibold">DP (Down Payment)</div>
                    </div>
                    <div class="col-md-4">
                        <label for="guarantee_value" class="form-label jfn-label">Rencana Nominal DP (Rp)</label>
                        <input type="text" inputmode="numeric" name="guarantee_value" id="guarantee_value" class="form-control jfn-num jfn-rp-input" value="<?= esc($oldGuaranteeValue !== '' && is_numeric($oldGuaranteeValue) ? number_format((float) $oldGuaranteeValue, 0, ',', '.') : $oldGuaranteeValue) ?>" placeholder="0">
                        <div class="form-text">Pembayaran &amp; bukti transfer DP dikonfirmasi di halaman Detail SO setelah Draft tersimpan.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="guarantee_notes" class="form-label jfn-label">Catatan Rencana DP</label>
                        <input type="text" name="guarantee_notes" id="guarantee_notes" class="form-control" value="<?= esc($oldGuaranteeNotes) ?>" placeholder="Opsional: keterangan rencana DP">
                    </div>
                </div>
            </div>
        </div>

        <!-- Alasan Non-Profit (wajib saat hpp_zone = BAHAYA) -->
        <div class="jfn-card <?= ($oldNonProfitReason !== '' || ($order['hpp_zone'] ?? '') === 'BAHAYA') ? '' : 'd-none' ?>" id="soNonProfitCard">
            <div class="jfn-card-header">
                <h2 class="jfn-h3 mb-0 text-danger"><i class="bi bi-shield-exclamation me-1"></i>Alasan Penjualan di Bawah HPP (Zona Bahaya)</h2>
                <span class="jfn-chip jfn-chip-red">Perlu Approval Direksi</span>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="non_profit_reason" class="form-label jfn-label">Alasan Non-Profit <span class="text-danger">*</span></label>
                    <select name="non_profit_reason" id="non_profit_reason" class="form-select">
                        <option value="">Pilih Alasan...</option>
                        <option value="SAMPEL" <?= $oldNonProfitReason === 'SAMPEL' ? 'selected' : '' ?>>Sampel</option>
                        <option value="PROMO" <?= $oldNonProfitReason === 'PROMO' ? 'selected' : '' ?>>Promo</option>
                        <option value="MENDEKATI_KEDALUWARSA" <?= $oldNonProfitReason === 'MENDEKATI_KEDALUWARSA' ? 'selected' : '' ?>>Mendekati Kedaluwarsa</option>
                        <option value="CUSTOMER_STRATEGIS" <?= $oldNonProfitReason === 'CUSTOMER_STRATEGIS' ? 'selected' : '' ?>>Customer Strategis</option>
                        <option value="LAINNYA" <?= $oldNonProfitReason === 'LAINNYA' ? 'selected' : '' ?>>Lainnya</option>
                    </select>
                </div>
                <div class="col-md-8">
                    <label for="non_profit_notes" class="form-label jfn-label">Catatan Alasan Non-Profit <span class="text-danger">*</span></label>
                    <textarea name="non_profit_notes" id="non_profit_notes" rows="2" class="form-control" placeholder="Jelaskan alasan penjualan di bawah HPP untuk ditinjau Direksi..."><?= esc($oldNonProfitNotes) ?></textarea>
                </div>
            </div>
        </div>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <h2 class="jfn-section-title"><span class="jfn-step-num" aria-hidden="true">3</span><span>Ringkasan &amp; Validasi 3 Zona</span></h2>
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
                            <span style="color:var(--jfn-text-secondary);">Penjualan Kotor (Bruto)</span>
                            <span id="soSummaryGross" class="jfn-mono fw-semibold">Rp 0</span>
                        </div>
                        <div class="jfn-so-totals-row">
                            <span style="color:var(--jfn-text-secondary);">Total Diskon</span>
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
                <button type="submit" id="btnSubmitSo" name="submit_action" value="submit" class="btn-jfn-primary" style="min-height: 46px; padding: 0 24px;">
                    <?= $isEdit ? 'Simpan & Ajukan Ulang' : 'Simpan & Ajukan SO' ?>
                </button>
            </div>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>
<?php $this->section('scripts'); ?>
<script src="<?= base_url('assets/js/sales.js') ?>"></script>
<script>
(function () {
    const creditMap = <?= json_encode($customerCreditMap, JSON_UNESCAPED_UNICODE) ?>;
    const custSel   = document.getElementById('soCustomerSelect');
    const netEl     = document.getElementById('soSummaryNet');
    const optBox    = document.getElementById('soCreditOptionBox');
    const optSel    = document.getElementById('settlement_option');
    const guarBox   = document.getElementById('soGuaranteeFields');
    const chipEl    = document.getElementById('soCreditStatusChip');
    const npCard    = document.getElementById('soNonProfitCard');
    const zoneBox   = document.getElementById('soZoneSummaryBox');

    function parseRupiahText(txt) {
        const cleaned = String(txt || '').replace(/[^0-9,-]/g, '').replace(/\./g, '').replace(',', '.');
        const num = parseFloat(cleaned);
        return Number.isFinite(num) ? num : 0;
    }

    function fmtRp(val) {
        return 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID');
    }

    function refreshCreditPanel() {
        const cid = custSel ? custSel.value : '';
        const info = cid && creditMap[cid] ? creditMap[cid] : null;
        if (!info) {
            if (chipEl) { chipEl.textContent = 'Pilih Customer'; chipEl.className = 'jfn-chip jfn-chip-gray'; }
            return;
        }
        const limit    = Number(info.credit_limit || 0);
        const piutang  = Number(info.unpaid_do_exposure || 0);
        const openSo   = Number(info.open_so_exposure || 0);
        const exposure = piutang + openSo;
        const avail    = limit - exposure;
        const arrears  = Number(info.arrears_amount || 0);
        const orderNet = parseRupiahText(netEl ? netEl.textContent : '0');
        const proj     = exposure + orderNet;
        const kurang   = Math.max(0, orderNet - avail);

        document.getElementById('soCredLimit').textContent     = fmtRp(limit);
        document.getElementById('soCredExposure').textContent  = fmtRp(exposure);
        document.getElementById('soCredProjected').textContent = fmtRp(proj);
        document.getElementById('soCredArrears').textContent   = fmtRp(arrears);

        const over           = kurang > 0;
        const hasReceivables = piutang > 0;
        const canLunasDulu   = over && hasReceivables && piutang >= kurang;
        const alertTextEl    = document.getElementById('soCreditAlertText');
        const lunasOpt       = optSel ? optSel.querySelector('option[value="LUNAS_DULU"]') : null;
        const guarTypeSel    = document.getElementById('guarantee_type');
        const gVal           = document.getElementById('guarantee_value');

        const submitBtn      = document.getElementById('btnSubmitSo');
        if (over) {
            if (submitBtn) {
                submitBtn.textContent = 'Simpan Draft (Menunggu Pembayaran)';
            }
            optBox.classList.remove('d-none');

            if (canLunasDulu) {
                if (lunasOpt) { lunasOpt.hidden = false; lunasOpt.disabled = false; lunasOpt.textContent = 'LUNAS_DULU (Lunasi piutang terlebih dahulu)'; }
                if (alertTextEl) {
                    alertTextEl.textContent = 'Limit tersedia ' + fmtRp(avail) + ', kurang ' + fmtRp(kurang) + '. Piutang customer ' + fmtRp(piutang) + ' mencukupi. Pilih LUNAS_DULU atau DP. SO akan disimpan sebagai Draft.';
                }
                chipEl.textContent = 'Kurang ' + fmtRp(kurang);
                chipEl.className = 'jfn-chip jfn-chip-red';
            } else {
                if (lunasOpt) {
                    lunasOpt.hidden = false;
                    lunasOpt.disabled = true;
                    lunasOpt.textContent = hasReceivables
                        ? 'LUNAS_DULU (Nonaktif — pelunasan belum cukup)'
                        : 'LUNAS_DULU (Nonaktif — tidak ada piutang)';
                }
                if (optSel && optSel.value !== 'JAMINAN') {
                    optSel.value = 'JAMINAN';
                }
                if (guarTypeSel && !guarTypeSel.value) {
                    guarTypeSel.value = 'DP';
                }
                if (alertTextEl) {
                    alertTextEl.textContent = hasReceivables
                        ? 'Limit tersedia ' + fmtRp(avail) + ', kurang ' + fmtRp(kurang) + '. Piutang (' + fmtRp(piutang) + ') belum cukup untuk menutupi kekurangan. Hanya opsi DP yang aktif. SO akan disimpan sebagai Draft.'
                        : 'Limit tersedia ' + fmtRp(avail) + ', kurang ' + fmtRp(kurang) + '. Customer tidak memiliki piutang untuk dilunasi. Hanya opsi DP yang aktif. SO akan disimpan sebagai Draft.';
                }
                chipEl.textContent = 'Wajib DP (' + fmtRp(kurang) + ')';
                chipEl.className = 'jfn-chip jfn-chip-amber';
            }
            if (gVal && (!gVal.value || parseRupiahText(gVal.value) < kurang)) {
                gVal.placeholder = 'Min. ' + Math.round(kurang).toLocaleString('id-ID');
            }
            refreshGuaranteeBox();
        } else {
            if (submitBtn) {
                submitBtn.textContent = '<?= $isEdit ? 'Simpan & Ajukan Ulang' : 'Simpan & Ajukan SO' ?>';
            }
            optBox.classList.add('d-none');
            if (lunasOpt) { lunasOpt.hidden = false; lunasOpt.disabled = false; lunasOpt.textContent = 'LUNAS_DULU (Lunasi piutang terlebih dahulu)'; }
            if (optSel) optSel.value = '';
            if (guarBox) guarBox.classList.add('d-none');
            if (gVal) gVal.required = false;
            chipEl.textContent = 'Kredit Aman (Tersedia ' + fmtRp(avail) + ')';
            chipEl.className = 'jfn-chip jfn-chip-green';
        }
    }

    function refreshGuaranteeBox() {
        if (!optSel || !guarBox) return;
        guarBox.classList.toggle('d-none', optSel.value !== 'JAMINAN');
    }

    function refreshNonProfitVisibility() {
        if (!npCard || !zoneBox) return;
        const text = (zoneBox.textContent || '').toUpperCase();
        if (text.includes('BAHAYA')) {
            npCard.classList.remove('d-none');
        }
    }

    function formatRupiahInput(el) {
        const digits = String(el.value || '').replace(/\D/g, '');
        el.value = digits === '' ? '' : Number(digits).toLocaleString('id-ID');
    }

    document.querySelectorAll('.jfn-rp-input').forEach(function (el) {
        el.addEventListener('input', function () { formatRupiahInput(el); });
    });

    if (custSel) custSel.addEventListener('change', refreshCreditPanel);
    if (optSel) optSel.addEventListener('change', refreshGuaranteeBox);

    if (netEl && window.MutationObserver) {
        new MutationObserver(refreshCreditPanel).observe(netEl, { childList: true, characterData: true, subtree: true });
    }
    if (zoneBox && window.MutationObserver) {
        new MutationObserver(refreshNonProfitVisibility).observe(zoneBox, { childList: true, characterData: true, subtree: true });
    }

    refreshCreditPanel();
    refreshGuaranteeBox();
    refreshNonProfitVisibility();
})();
</script>
<?php $this->endSection(); ?>