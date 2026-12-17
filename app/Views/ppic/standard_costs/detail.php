<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed> $detail
 * @var bool $canWrite
 * @var bool $canDelete
 */
$detail    = $detail ?? [];
$canWrite  = $canWrite ?? false;
$canDelete = $canDelete ?? false;
$history   = $detail['history'] ?? [];
$typeCode  = (string) ($detail['item_type'] ?? '');
$typeLabel = $typeCode === 'JASA' ? 'Jasa / Utilitas (Non-Inventori)' : 'Bahan Baku (RM)';
$typeChip  = $typeCode === 'JASA' ? 'jfn-chip-indigo' : 'jfn-chip-blue';
$isActive  = ! empty($detail['is_active']);
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('styles'); ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>"><?php $this->endSection(); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <a class="jfn-back-link" href="<?= site_url('master/standard-costs') ?>">
            <i class="bi bi-arrow-left"></i> Kembali ke Daftar Harga Standar
        </a>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h1 class="jfn-h1 mb-0"><?= esc((string) $detail['item_code']) ?> - <?= esc((string) $detail['item_name']) ?></h1>
            <span class="jfn-chip <?= $typeChip ?>"><?= esc($typeCode) ?></span>
            <span class="jfn-chip <?= $isActive ? 'jfn-chip-green' : 'jfn-chip-gray' ?>"><?= $isActive ? 'Aktif' : 'Riwayat' ?></span>
        </div>
        <p class="jfn-caption mt-1 mb-0">
            <?= esc($typeLabel) ?> &bull; Satuan dasar: <span class="jfn-mono fw-semibold"><?= esc((string) $detail['unit_code']) ?></span> (<?= esc((string) ($detail['unit_name'] ?? '')) ?>)
        </p>
    </div>
    <div class="jfn-page-actions">
        <?php if ($canWrite): ?>
            <a class="btn-jfn-primary" href="<?= site_url('master/standard-costs/' . $detail['id'] . '/edit') ?>">
                <i class="bi bi-pencil-square"></i> Ubah Harga
            </a>
        <?php endif; ?>
        <?php if ($canDelete): ?>
            <button type="button"
                    class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> js-toggle-detail-cost"
                    data-url="<?= site_url('master/standard-costs/' . $detail['id'] . '/toggle-status') ?>"
                    data-title="<?= $isActive ? 'Nonaktifkan Harga Standar' : 'Aktifkan Harga Standar' ?>"
                    data-msg="Yakin ingin <?= $isActive ? 'menonaktifkan' : 'mengaktifkan' ?> tarif standar ini?">
                <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--gold">
            <div class="jfn-kpi-title">Harga / Tarif Standar</div>
            <div class="jfn-kpi-value jfn-num">Rp <?= esc(number_format((float) $detail['standard_cost'], 2, ',', '.')) ?></div>
            <div class="jfn-kpi-caption">Per <?= esc((string) $detail['unit_code']) ?></div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
            <div class="jfn-kpi-title">Tanggal Berlaku</div>
            <div class="jfn-kpi-value jfn-num"><?= esc(date('d/m/Y', strtotime((string) $detail['effective_date']))) ?></div>
            <div class="jfn-kpi-caption">Acuan snapshot HPP saat PRO dibuat</div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--green">
            <div class="jfn-kpi-title">Diperbarui Oleh</div>
            <div class="jfn-kpi-value"><?= esc((string) ($detail['actor_name'] ?? '-')) ?></div>
            <div class="jfn-kpi-caption">Status item master: <?= ! empty($detail['item_is_active']) ? 'Aktif' : 'Nonaktif' ?></div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
            <div class="jfn-kpi-title">Riwayat Perubahan</div>
            <div class="jfn-kpi-value"><?= esc((string) count($history)) ?> Versi</div>
            <div class="jfn-kpi-caption">Snapshot HPP transaksi lama tetap terjaga</div>
        </div>
    </div>
</div>

<section class="jfn-card">
    <div class="jfn-card-header">
        <div>
            <h2 class="jfn-h3 mb-0">Riwayat Perubahan Tarif Item</h2>
            <div class="jfn-caption">Baris tersorot adalah versi tarif yang sedang dibuka</div>
        </div>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Tanggal Berlaku</th>
                    <th class="jfn-num">Harga / Tarif Standar</th>
                    <th class="jfn-num">Selisih vs Sebelumnya</th>
                    <th>Diperbarui Oleh</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($history === []): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state">Belum ada riwayat perubahan tarif.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($history as $idx => $row): ?>
                        <?php
                        $prevRow   = $history[$idx + 1] ?? null;
                        $deltaHtml = '<span class="jfn-caption">—</span>';
                        if ($prevRow !== null && (float) $prevRow['standard_cost'] > 0) {
                            $diff      = (float) $row['standard_cost'] - (float) $prevRow['standard_cost'];
                            $pct       = ($diff / (float) $prevRow['standard_cost']) * 100;
                            $sign      = $diff > 0 ? '+' : '';
                            $cls       = $diff > 0 ? 'text-danger' : ($diff < 0 ? 'text-success' : 'text-muted');
                            $deltaHtml = '<span class="' . $cls . ' fw-semibold">' . $sign . 'Rp ' . esc(number_format($diff, 2, ',', '.')) . ' (' . $sign . number_format($pct, 1, ',', '.') . '%)</span>';
                        }
                        ?>
                        <tr class="<?= (int) $row['id'] === (int) $detail['id'] ? 'is-selected' : '' ?>">
                            <td class="jfn-num jfn-nowrap"><?= esc(date('d/m/Y', strtotime((string) $row['effective_date']))) ?></td>
                            <td class="jfn-num fw-bold jfn-nowrap">Rp <?= esc(number_format((float) $row['standard_cost'], 2, ',', '.')) ?></td>
                            <td class="jfn-num jfn-nowrap"><?= $deltaHtml ?></td>
                            <td class="jfn-nowrap"><?= esc((string) ($row['actor_name'] ?? '-')) ?></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= ! empty($row['is_active']) ? 'jfn-chip-green' : 'jfn-chip-gray' ?>">
                                    <?= ! empty($row['is_active']) ? 'Aktif' : 'Riwayat' ?>
                                </span>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('master/standard-costs/' . $row['id']) ?>">Lihat</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
document.querySelectorAll('.js-toggle-detail-cost').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const ok = await JfnERP.confirm({
            title: btn.dataset.title,
            message: btn.dataset.msg,
            confirmText: 'Ya, Lanjutkan',
            variant: 'danger',
        });
        if (!ok) return;

        try {
            const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D3' });
            JfnERP.toast(res.message || 'Status harga standar berhasil diperbarui.', 'success');
            setTimeout(() => window.location.reload(), 400);
        } catch (_) {}
    });
});
</script>
<?php $this->endSection(); ?>
