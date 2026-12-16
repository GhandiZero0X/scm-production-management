<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $unit
 */
$mode   = $mode ?? 'create';
$unit   = $unit ?? null;
$isEdit = ($mode === 'edit' && is_array($unit));
$errors = session()->getFlashdata('errors');
$errors = is_array($errors) ? $errors : [];

$actionUrl = $isEdit
    ? site_url('admin/units/' . ($unit['id'] ?? 0))
    : site_url('admin/units');

$oldCode = (string) old('code', $unit['code'] ?? '');
$oldName = (string) old('name', $unit['name'] ?? '');
$oldDesc = (string) old('description', $unit['description'] ?? '');
$oldActRaw = old('is_active') !== null ? old('is_active') : ($unit['is_active'] ?? true);
$oldAct    = is_bool($oldActRaw)
    ? $oldActRaw
    : in_array(strtolower(trim((string) $oldActRaw)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Satuan Ukur' : 'Tambah Satuan Baru' ?></h1>
        <p class="jfn-caption mt-1 mb-0">Tambahkan atau perbarui satuan ukur baku agar tersedia pada pilihan dropdown Master Item</p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/units') ?>" class="btn-jfn-secondary">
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
                <label for="code" class="form-label jfn-label">Kode Satuan <span class="text-danger">*</span></label>
                <input type="text" id="code" name="code" class="form-control jfn-mono text-uppercase <?= isset($errors['code']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldCode) ?>" maxlength="20" required placeholder="Contoh: BALL">
                <div class="form-text">Harus unik (tidak membedakan huruf besar/kecil).</div>
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label jfn-label">Nama Satuan <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldName) ?>" maxlength="60" required placeholder="Contoh: Bal / Karung Besar">
            </div>
            <div class="col-12">
                <label for="description" class="form-label jfn-label">Keterangan Penggunaan (Opsional)</label>
                <textarea id="description" name="description" rows="2" class="form-control" maxlength="255"
                    placeholder="Satuan penerimaan bahan baku kentang curah dalam karung"><?= esc($oldDesc) ?></textarea>
            </div>
            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between">
                    <div>
                        <div class="fw-semibold">Status Satuan Aktif</div>
                        <div class="jfn-caption">Satuan aktif dapat dipilih saat pendaftaran Master Item baru</div>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $oldAct ? 'checked' : '' ?>>
                    </div>
                </div>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= site_url('admin/units') ?>" class="btn-jfn-secondary">Batal</a>
            <button type="submit" class="btn-jfn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Satuan' ?></button>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>
