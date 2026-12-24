<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $record
 * @var list<array<string, mixed>> $fgItems
 */
$mode    = $mode ?? 'create';
$record  = $record ?? null;
$fgItems = $fgItems ?? [];
$isEdit  = ($mode === 'edit' && is_array($record));

$actionUrl = $isEdit
    ? site_url('master/selling-prices/' . ($record['id'] ?? 0))
    : site_url('master/selling-prices');
$method    = $isEdit ? 'PUT' : 'POST';

$selectedItemId = (string) old('item_id', (string) ($record['item_id'] ?? ($fgItems[0]['id'] ?? '')));
$marginValue    = (string) old('standard_margin_pct', (string) ($record['standard_margin_pct'] ?? '40.00'));
$effectiveDate  = (string) old('effective_date', (string) ($record['effective_date'] ?? todayWib()));
$isActive       = $isEdit ? ! empty($record['is_active']) : true;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.pricing.selling_edit_title') : lang('Admin.pricing.selling_create_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0">Tetapkan persentase margin jual reguler untuk satu produk Barang Jadi (FG)</p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('master/selling-prices') ?>" class="btn-jfn-secondary">
            &larr; Kembali ke Daftar
        </a>
    </div>
</div>

<form id="sellingPriceForm" class="d-flex flex-column gap-3">
    <?= csrf_field() ?>

    <!-- TOP CARD -->
    <section class="jfn-card">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0">Input Konfigurasi Margin</h2>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label for="sp_item_id" class="form-label jfn-label jfn-required">Pilih Barang Jadi (FG)</label>
                <select id="sp_item_id" name="item_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?>>
                    <?php foreach ($fgItems as $fg): ?>
                        <option value="<?= esc((string) $fg['id']) ?>" <?= (string) $fg['id'] === $selectedItemId ? 'selected' : '' ?>>
                            <?= esc((string) $fg['code']) ?> &mdash; <?= esc((string) $fg['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="item_id" value="<?= esc($selectedItemId) ?>">
                <?php endif; ?>
            </div>

            <div class="col-md-4">
                <label for="sp_margin" class="form-label jfn-label jfn-required">Margin Jual Standar (%)</label>
                <div class="jfn-input-affix-wrap">
                    <input type="number" step="0.01" min="0.01" max="999.99" id="sp_margin" name="standard_margin_pct"
                           class="form-control jfn-num fw-semibold jfn-input-has-suffix" value="<?= esc($marginValue) ?>" required>
                    <span class="jfn-affix-right">%</span>
                </div>
                <div class="jfn-caption mt-1" id="sp_min_margin_hint">Wajib &gt; 0% dan &ge; Margin Minimum skema diskon aktif.</div>
            </div>

            <div class="col-md-4">
                <label for="sp_effective_date" class="form-label jfn-label jfn-required">Tanggal Berlaku</label>
                <input type="date" id="sp_effective_date" name="effective_date" class="form-control jfn-num" value="<?= esc($effectiveDate) ?>" required>
            </div>
        </div>

        <!-- Status Toggle Box -->
        <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
            <div>
                <div class="fw-semibold">Jadikan Margin Aktif</div>
                <div class="jfn-caption">Menggantikan konfigurasi aktif sebelumnya untuk item ini</div>
            </div>
            <div class="d-inline-flex align-items-center gap-2 shrink-0">
                <div class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="sp_is_active" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                </div>
                <span id="sp_status_label" class="jfn-toggle-status <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                    <?= $isActive ? 'Aktif' : 'Nonaktif' ?>
                </span>
            </div>
        </div>
    </section>

    <!-- BOTTOM CARD -->
    <section class="jfn-card">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0">Simulasi Otomatis Harga Jual Normal</h2>
        </div>

        <div class="p-3 jfn-detail-box mb-3">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="jfn-caption">Est. HPP Dasar (BOM Aktif)</div>
                    <div class="fs-6 fw-bold jfn-num" id="simHppText">Memuat...</div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption" id="simFloorLabel">Floor Price (Batas Margin Minimum)</div>
                    <div class="fs-6 fw-bold jfn-num" id="simFloorText">—</div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption" id="simNormalLabel">Estimasi Harga Jual Normal</div>
                    <div class="fs-6 fw-bold text-success jfn-num" id="simNormalText">—</div>
                </div>
            </div>
        </div>

        <p class="jfn-caption mb-0">
            Harga Jual Normal per satuan pesanan dihitung otomatis saat pembuatan Sales Order: (Estimasi HPP dasar &times; Faktor Konversi Satuan) &times; (1 + Margin Jual Standar).
        </p>

        <div class="jfn-card-footer">
            <a href="<?= site_url('master/selling-prices') ?>" class="btn-jfn-secondary">Batal</a>
            <button type="submit" class="btn-jfn-primary" id="btnSaveMargin">Simpan Margin Standar</button>
        </div>
    </section>
</form>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    const itemSelect   = document.getElementById('sp_item_id');
    const marginInput  = document.getElementById('sp_margin');
    const dateInput    = document.getElementById('sp_effective_date');
    const activeInput  = document.getElementById('sp_is_active');
    const statusLabel  = document.getElementById('sp_status_label');
    const hppEl        = document.getElementById('simHppText');
    const floorLabelEl = document.getElementById('simFloorLabel');
    const floorEl      = document.getElementById('simFloorText');
    const normalLabelEl = document.getElementById('simNormalLabel');
    const normalEl     = document.getElementById('simNormalText');
    const hintEl       = document.getElementById('sp_min_margin_hint');
    const form         = document.getElementById('sellingPriceForm');
    const saveBtn      = document.getElementById('btnSaveMargin');

    let timer = null;

    function syncStatusLabel() {
        const on = activeInput.checked;
        statusLabel.textContent = on ? 'Aktif' : 'Nonaktif';
        statusLabel.className = 'jfn-toggle-status ' + (on ? 'is-active' : 'is-inactive');
    }

    activeInput.addEventListener('change', syncStatusLabel);
    syncStatusLabel();

    async function refreshPreview() {
        const itemId = itemSelect.value;
        const margin = marginInput.value || '0';
        if (!itemId) return;

        try {
            const url = `<?= site_url('master/selling-prices/preview') ?>?item_id=${encodeURIComponent(itemId)}&standard_margin_pct=${encodeURIComponent(margin)}`;
            const res = await JfnERP.apiFetch(url, { method: 'GET', domain: 'D1', silentError: true });
            const d   = res.data || {};
            const unit = JfnERP.escapeHtml(d.unit_code || 'PCS');

            if (d.has_active_bom && d.estimated_hpp_per_unit !== null) {
                hppEl.textContent = `${JfnERP.formatRupiah(d.estimated_hpp_per_unit)} / ${unit}`;
            } else {
                hppEl.textContent = 'Belum ada BOM aktif';
            }

            if (d.min_margin_pct !== null) {
                const minFmt = JfnERP.formatNumber(d.min_margin_pct, 2);
                floorLabelEl.textContent = `Floor Price (Margin Min. ${minFmt}%)`;
                hintEl.textContent = `Wajib > 0% dan ≥ Margin Minimum skema diskon (${minFmt}%)`;
            } else {
                floorLabelEl.textContent = 'Floor Price (Batas Margin Minimum)';
                hintEl.textContent = 'Wajib > 0% dan ≥ Margin Minimum skema diskon aktif';
            }

            floorEl.textContent = d.floor_price !== null
                ? `${JfnERP.formatRupiah(d.floor_price)} / ${unit}`
                : '—';

            const marginFmt = JfnERP.formatNumber(margin, 2);
            normalLabelEl.textContent = `Estimasi Harga Jual Normal (${marginFmt}%)`;
            normalEl.textContent = d.normal_selling_price !== null
                ? `${JfnERP.formatRupiah(d.normal_selling_price)} / ${unit}`
                : '—';
        } catch (_) {
            hppEl.textContent = 'Tidak dapat memuat HPP';
        }
    }

    function schedulePreview() {
        clearTimeout(timer);
        timer = setTimeout(refreshPreview, 200);
    }

    itemSelect.addEventListener('change', refreshPreview);
    marginInput.addEventListener('input', schedulePreview);
    refreshPreview();

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        saveBtn.disabled = true;
        try {
            const payload = {
                item_id: itemSelect.value,
                standard_margin_pct: marginInput.value,
                effective_date: dateInput.value,
                is_active: activeInput.checked ? 1 : 0,
            };
            const res = await JfnERP.apiFetch('<?= $actionUrl ?>', {
                method: '<?= $method ?>',
                domain: 'D1',
                body: payload,
            });
            JfnERP.toast(res.message || 'Margin jual standar berhasil disimpan.', 'success');
            setTimeout(() => {
                window.location.href = (res.meta && res.meta.redirect_url) || '<?= site_url('master/selling-prices') ?>';
            }, 400);
        } catch (_) {
            saveBtn.disabled = false;
        }
    });
})();
</script>
<?php $this->endSection(); ?>
