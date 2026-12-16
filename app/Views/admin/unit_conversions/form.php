<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $conversion
 * @var list<array<string, mixed>> $fgItems
 * @var list<array<string, mixed>> $units
 */
$mode       = $mode ?? 'create';
$conversion = $conversion ?? null;
$fgItems    = $fgItems ?? [];
$units      = $units ?? [];
$isEdit     = ($mode === 'edit' && is_array($conversion));
$errors     = session()->getFlashdata('errors');
$errors     = is_array($errors) ? $errors : [];

$actionUrl = $isEdit
    ? site_url('admin/unit-conversions/' . ($conversion['id'] ?? 0))
    : site_url('admin/unit-conversions');

$oldItemId  = (string) old('item_id', (string) ($conversion['item_id'] ?? ($fgItems[0]['id'] ?? '')));
$oldUnitId  = (string) old('unit_id', (string) ($conversion['unit_id'] ?? ''));
$oldFactor  = (string) old('conversion_factor', isset($conversion['conversion_factor']) ? rtrim(rtrim((string) $conversion['conversion_factor'], '0'), '.') : '40');
$oldDefaultRaw = old('is_default_sales') !== null ? old('is_default_sales') : ($conversion['is_default_sales'] ?? false);
$oldDefault    = is_bool($oldDefaultRaw)
    ? $oldDefaultRaw
    : in_array(strtolower(trim((string) $oldDefaultRaw)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
$oldActRaw = old('is_active') !== null ? old('is_active') : ($conversion['is_active'] ?? true);
$oldAct    = is_bool($oldActRaw)
    ? $oldActRaw
    : in_array(strtolower(trim((string) $oldActRaw)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Konversi Satuan Jual' : 'Tambah Konversi Satuan Jual' ?></h1>
        <p class="jfn-caption mt-1 mb-0">Tetapkan satuan kemasan penjualan dan jumlah satuan dasar (PCS) per satuan untuk item Barang Jadi (FG)</p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/unit-conversions') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> Kembali ke daftar
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong>Periksa kembali isian formulir:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $err): ?>
                    <li><?= esc((string) $err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div class="jfn-card">
    <form method="post" action="<?= $actionUrl ?>" data-jfn-lock-submit>
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-6">
                <label for="item_id" class="form-label jfn-label">Barang Jadi (FG) <span class="text-danger">*</span></label>
                <select id="item_id" name="item_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?>>
                    <?php foreach ($fgItems as $fg): ?>
                        <option value="<?= esc((string) $fg['id']) ?>"
                            data-base-unit="<?= esc((string) $fg['base_unit_code']) ?> — <?= esc((string) $fg['base_unit_name']) ?>"
                            data-base-code="<?= esc((string) $fg['base_unit_code']) ?>"
                            <?= (string) $fg['id'] === $oldItemId ? 'selected' : '' ?>>
                            <?= esc((string) $fg['code']) ?> &mdash; <?= esc((string) $fg['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="item_id" value="<?= esc($oldItemId) ?>">
                <?php endif; ?>
                <div class="form-text">Hanya menampilkan item bertipe Barang Jadi (FG).</div>
            </div>

            <div class="col-md-6">
                <label for="baseUnitDisplay" class="form-label jfn-label">Satuan Dasar Item</label>
                <input type="text" id="baseUnitDisplay" class="form-control jfn-mono" value="PCS — Pieces" readonly>
                <div class="form-text">Otomatis mengikuti satuan dasar dari item FG terpilih.</div>
            </div>

            <div class="col-md-6">
                <label for="unit_id" class="form-label jfn-label">Satuan Jual <span class="text-danger">*</span></label>
                <select id="unit_id" name="unit_id" class="form-select <?= isset($errors['unit_id']) ? 'is-invalid' : '' ?>" required>
                    <option value="">-- Pilih Satuan Jual --</option>
                    <?php foreach ($units as $u): ?>
                        <option value="<?= esc((string) $u['id']) ?>"
                            data-unit-code="<?= esc((string) $u['code']) ?>"
                            <?= (string) $u['id'] === $oldUnitId ? 'selected' : '' ?>>
                            <?= esc((string) $u['code']) ?> &mdash; <?= esc((string) $u['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Kombinasi item dan satuan jual harus unik.</div>
            </div>

            <div class="col-md-6">
                <label for="conversion_factor" class="form-label jfn-label">Faktor Konversi ke Satuan Dasar <span class="text-danger">*</span></label>
                <div class="input-group">
                    <input type="number" step="0.0001" min="0.0001" id="conversion_factor" name="conversion_factor"
                        class="form-control jfn-mono <?= isset($errors['conversion_factor']) ? 'is-invalid' : '' ?>"
                        value="<?= esc($oldFactor) ?>" required>
                    <span class="input-group-text jfn-mono" id="factorSuffix">PCS / UNIT</span>
                </div>
                <div class="form-text">Nilai harus lebih dari 0.</div>
            </div>

            <!-- Ringkasan Konversi Live -->
            <div class="col-12">
                <div class="p-3 jfn-detail-box">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="jfn-caption">Ringkasan Konversi</div>
                            <div class="fw-bold fs-5 jfn-mono" id="conversionSummaryText">1 UNIT = 40 PCS</div>
                        </div>
                        <div class="col-md-6">
                            <div class="jfn-caption">Acuan Stok &amp; Produksi</div>
                            <div class="fw-semibold text-primary" id="baseStockNote">Tetap dalam Satuan Dasar (PCS)</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <input type="hidden" name="is_default_sales" value="0">
                <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between">
                    <div>
                        <div class="fw-semibold">Jadikan Satuan Default Penjualan</div>
                        <div class="jfn-caption">Otomatis terpilih saat Sales Staff membuat Sales Order untuk item FG ini</div>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_default_sales" name="is_default_sales" value="1" <?= $oldDefault ? 'checked' : '' ?>>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between">
                    <div>
                        <div class="fw-semibold">Status Konversi Aktif</div>
                        <div class="jfn-caption">Konversi yang dinonaktifkan tidak muncul pada SO baru, namun histori SO lama tetap utuh</div>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $oldAct ? 'checked' : '' ?>>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= site_url('admin/unit-conversions') ?>" class="btn-jfn-secondary">Batal</a>
            <button type="submit" class="btn-jfn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Konversi' ?></button>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    (function() {
        const itemSel = document.getElementById('item_id');
        const unitSel = document.getElementById('unit_id');
        const factorInput = document.getElementById('conversion_factor');
        const baseDisplay = document.getElementById('baseUnitDisplay');
        const suffixEl = document.getElementById('factorSuffix');
        const summaryEl = document.getElementById('conversionSummaryText');
        const baseNoteEl = document.getElementById('baseStockNote');

        function syncPreview() {
            const itemOpt = itemSel.options[itemSel.selectedIndex];
            const unitOpt = unitSel.options[unitSel.selectedIndex];
            const baseText = itemOpt?.dataset?.baseUnit || 'PCS — Pieces';
            const baseCode = itemOpt?.dataset?.baseCode || 'PCS';
            const unitCode = unitOpt?.dataset?.unitCode || 'UNIT';
            const factor = factorInput.value || '0';

            baseDisplay.value = baseText;
            suffixEl.textContent = `${baseCode} / ${unitCode}`;
            summaryEl.textContent = `1 ${unitCode} = ${factor} ${baseCode}`;
            baseNoteEl.textContent = `Tetap dalam Satuan Dasar (${baseCode})`;
        }

        itemSel.addEventListener('change', syncPreview);
        unitSel.addEventListener('change', syncPreview);
        factorInput.addEventListener('input', syncPreview);
        syncPreview();
    })();
</script>
<?php $this->endSection(); ?>
