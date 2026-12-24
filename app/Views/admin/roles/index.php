<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, string> $filters
 * @var array<int, array<string, mixed>> $roles
 * @var int $totalPermissions
 */
$filters          = $filters ?? ['q' => ''];
$roles            = $roles ?? [];
$totalPermissions = $totalPermissions ?? 0;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Level &amp; Hak Akses</h1>
        <p class="jfn-caption mt-1 mb-0">Daftar 9 peran internal perusahaan beserta jumlah pengguna dan cakupan izin aksesnya</p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('admin/export/roles') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> Export Excel
        </a>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/roles') ?>" class="row g-2 mb-3">
        <div class="col-lg-11">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="Cari nama atau kode peran...">
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary">Filter</button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Kode Peran</th>
                    <th>Nama Peran</th>
                    <th>Deskripsi Ringkas</th>
                    <th class="jfn-num">Jumlah Pengguna</th>
                    <th>Hak Akses Aktif</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($roles as $r): ?>
                    <tr>
                        <td><span class="jfn-mono fw-semibold"><?= esc((string) ($r['code'] ?? '')) ?></span></td>
                        <td class="fw-semibold"><?= esc((string) ($r['name'] ?? '')) ?></td>
                        <td><?= esc((string) ($r['description'] ?? '—')) ?></td>
                        <td class="jfn-num"><?= esc((string) ($r['user_count'] ?? 0)) ?></td>
                        <td>
                            <span class="jfn-chip jfn-chip-amber"><?= esc((string) ($r['perm_count'] ?? 0)) ?> / <?= esc((string) $totalPermissions) ?> Izin</span>
                        </td>
                        <td class="text-end jfn-nowrap">
                            <a href="<?= site_url('admin/roles/' . ($r['id'] ?? 0) . '/permissions') ?>" class="btn-jfn-primary btn-jfn-sm">
                                Atur Hak Akses &rarr;
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>