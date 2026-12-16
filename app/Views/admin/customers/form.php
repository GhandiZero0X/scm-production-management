<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $customer
 * @var string $nextCode
 */
$mode     = $mode ?? 'create';
$customer = $customer ?? null;
$nextCode = $nextCode ?? 'CUST-001';
$isEdit   = ($mode === 'edit' && is_array($customer));
$errors   = session()->getFlashdata('errors');
$errors   = is_array($errors) ? $errors : [];

$actionUrl = $isEdit
    ? site_url('admin/customers/' . ($customer['id'] ?? 0))
    : site_url('admin/customers');

$oldCode    = (string) old('code', $customer['code'] ?? $nextCode);
$oldName    = (string) old('name', $customer['name'] ?? '');
$oldContact = (string) old('contact_info', $customer['contact_info'] ?? '');
$oldAddress = (string) old('shipping_address', $customer['shipping_address'] ?? '');
$oldActRaw = old('is_active') !== null ? old('is_active') : ($customer['is_active'] ?? true);
$oldAct    = is_bool($oldActRaw)
    ? $oldActRaw
    : in_array(strtolower(trim((string) $oldActRaw)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Data Customer' : 'Tambah Customer Baru' ?></h1>
        <p class="jfn-caption mt-1 mb-0">Daftarkan atau perbarui data pelanggan resmi untuk pemesanan Sales Order dan Delivery Order</p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/customers') ?>" class="btn-jfn-secondary">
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
                <div class="d-flex justify-content-between align-items-center">
                    <label for="code" class="form-label jfn-label">Kode Customer</label>
                    <?php if (! $isEdit): ?><span class="jfn-chip jfn-chip-gray">Otomatis</span><?php endif; ?>
                </div>
                <input type="text" id="code" name="code" class="form-control jfn-mono" value="<?= esc($oldCode) ?>" <?= $isEdit ? 'readonly' : '' ?> maxlength="30">
                <div class="form-text">Otomatis dibuat sistem jika dikosongkan.</div>
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label jfn-label">Nama Customer <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldName) ?>" maxlength="150" required placeholder="Contoh: UD Makmur Sentosa">
            </div>
            <div class="col-md-6">
                <label for="contact_info" class="form-label jfn-label">Nomor Kontak / Telepon <span class="text-danger">*</span></label>
                <input type="text" id="contact_info" name="contact_info" class="form-control jfn-mono <?= isset($errors['contact_info']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldContact) ?>" maxlength="100" required placeholder="081233445566">
            </div>
            <div class="col-md-6">
                <input type="hidden" name="is_active" value="0">
                <label class="form-label jfn-label">Status Customer</label>
                <div class="p-2 px-3 jfn-switch-box d-flex align-items-center justify-content-between">
                    <span class="jfn-caption">Pelanggan dapat dipilih di Sales Order</span>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $oldAct ? 'checked' : '' ?>>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <label for="shipping_address" class="form-label jfn-label">Alamat Pengiriman Lengkap <span class="text-danger">*</span></label>
                <textarea id="shipping_address" name="shipping_address" rows="3" class="form-control <?= isset($errors['shipping_address']) ? 'is-invalid' : '' ?>"
                    required placeholder="Jl. Diponegoro No. 88, Kec. Waru, Kab. Sidoarjo, Jawa Timur"><?= esc($oldAddress) ?></textarea>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= site_url('admin/customers') ?>" class="btn-jfn-secondary">Batal</a>
            <button type="submit" class="btn-jfn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Customer' ?></button>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>
