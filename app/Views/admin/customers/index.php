<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $customers
 * @var array<string, string> $filters
 */
$customers        = $customers ?? [];
$filters          = $filters ?? ['q' => '', 'status' => ''];
$currentRole      = strtolower(trim((string) session()->get('role_code')));
$showCreditColumn = ($currentRole !== 'admin_master');
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Master Data Customer</h1>
        <p class="jfn-caption mt-1 mb-0">Daftar pelanggan resmi untuk kebutuhan pemesanan Sales Order dan pengiriman Delivery Order</p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <?php if ($currentRole !== 'sales'): ?>
            <a href="<?= site_url('admin/export/customers') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
        <?php endif; ?>
        <?php if (in_array($currentRole, ['manager_sales', 'manajemen'], true)): ?>
            <a href="<?= site_url('master/export/customers/pdf') . ($qs !== '' ? '?' . $qs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> Unduh PDF
            </a>
        <?php endif; ?>
        <?php if ($currentRole === 'admin_master'): ?>
            <a href="<?= site_url('admin/customers/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> Tambah Customer
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/customers') ?>" class="row g-2 mb-3">
        <div class="col-lg-8">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="Cari kode, nama customer, atau kota...">
        </div>
        <div class="col-lg-3">
            <select name="status" class="form-select">
                <option value="">Semua Status</option>
                <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Aktif</option>
                <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary">Filter</button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Kode Customer</th>
                    <th>Nama Customer</th>
                    <th>Kontak / Telepon</th>
                    <th>Alamat Pengiriman</th>
                    <?php if ($showCreditColumn): ?>
                        <th class="jfn-num">Batas Kredit</th>
                    <?php endif; ?>
                    <th class="jfn-num">Termin</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($customers === []): ?>
                    <tr>
                        <td colspan="<?= $showCreditColumn ? 8 : 7 ?>" class="jfn-empty-state">Tidak ada data customer sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($customers as $c): ?>
                        <?php $isActive = (bool) ($c['is_active'] ?? false); ?>
                        <tr>
                            <td><span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $c['code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $c['name']) ?></td>
                            <td class="jfn-mono jfn-nowrap"><?= esc((string) $c['contact_info']) ?></td>
                            <td><?= esc((string) $c['shipping_address']) ?></td>
                            <?php if ($showCreditColumn): ?>
                                <td class="jfn-num jfn-nowrap fw-semibold">Rp <?= number_format((float) ($c['credit_limit'] ?? 0), 0, ',', '.') ?></td>
                            <?php endif; ?>
                            <td class="jfn-num jfn-nowrap"><?= (int) ($c['payment_term_days'] ?? 14) ?> hari</td>
                            <td>
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <?php if ($currentRole === 'admin_master'): ?>
                                        <a href="<?= site_url('admin/customers/' . $c['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">Ubah</a>
                                        <form method="post" action="<?= site_url('admin/customers/' . $c['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                            data-confirm-title="<?= $isActive ? 'Nonaktifkan Customer' : 'Aktifkan Customer' ?>"
                                            data-confirm-msg="Yakin ingin <?= $isActive ? 'menonaktifkan' : 'mengaktifkan' ?> customer <?= esc((string) $c['name']) ?>?">
                                            <?= csrf_field() ?>
                                            <?php if ($isActive): ?>
                                                <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">Nonaktifkan</button>
                                            <?php else: ?>
                                                <button type="submit" class="btn-jfn-secondary btn-jfn-sm">Aktifkan</button>
                                            <?php endif; ?>
                                        </form>
                                    <?php elseif (in_array(strtolower(trim((string) ($roleCode ?? session('role_code') ?? ''))), ['manager_sales', 'manajemen'], true)): ?>
                                        <a href="<?= site_url('master/customers/' . $c['id'] . '/credit') ?>" class="btn-jfn-secondary btn-jfn-sm">Detail Kredit</a>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="jfn-caption mt-3">Menampilkan <?= count($customers) ?> customer</div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    document.querySelectorAll('.js-confirm-form').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const ok = await JfnERP.confirm({
                title: form.dataset.confirmTitle,
                message: form.dataset.confirmMsg,
                confirmText: 'Ya, Lanjutkan',
                variant: 'danger'
            });
            if (ok) form.submit();
        });
    });
</script>
<?php $this->endSection(); ?>
