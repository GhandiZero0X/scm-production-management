<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $units
 * @var array<string, string> $filters
 */
$units   = $units ?? [];
$filters = $filters ?? ['q' => '', 'status' => ''];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Master Satuan Ukur</h1>
        <p class="jfn-caption mt-1 mb-0">Daftar satuan baku yang digunakan pada dropdown Master Item untuk mencegah kesalahan penulisan</p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('admin/export/units') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> Export Excel
        </a>
        <a href="<?= site_url('admin/units/create') ?>" class="btn-jfn-primary">
            <i class="bi bi-plus-lg"></i> Tambah Satuan
        </a>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/units') ?>" class="row g-2 mb-3">
        <div class="col-lg-8">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="Cari kode atau nama satuan...">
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
                    <th>Kode Satuan</th>
                    <th>Nama Satuan</th>
                    <th>Keterangan</th>
                    <th class="jfn-num">Jumlah Item Terkait</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($units === []): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state">Tidak ada data satuan ukur sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($units as $u): ?>
                        <?php $isActive = (bool) ($u['is_active'] ?? false); ?>
                        <tr>
                            <td><span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $u['code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $u['name']) ?></td>
                            <td><?= esc((string) ($u['description'] ?? '—')) ?></td>
                            <td class="jfn-num"><?= esc((string) ($u['item_count'] ?? 0)) ?> Item</td>
                            <td>
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= site_url('admin/units/' . $u['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">Ubah</a>
                                    <form method="post" action="<?= site_url('admin/units/' . $u['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                        data-confirm-title="<?= $isActive ? 'Nonaktifkan Satuan' : 'Aktifkan Satuan' ?>"
                                        data-confirm-msg="Yakin ingin <?= $isActive ? 'menonaktifkan' : 'mengaktifkan' ?> satuan <?= esc((string) $u['code']) ?>?">
                                        <?= csrf_field() ?>
                                        <?php if ($isActive): ?>
                                            <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">Nonaktifkan</button>
                                        <?php else: ?>
                                            <button type="submit" class="btn-jfn-secondary btn-jfn-sm">Aktifkan</button>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="jfn-caption mt-3">Menampilkan <?= count($units) ?> satuan ukur</div>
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
