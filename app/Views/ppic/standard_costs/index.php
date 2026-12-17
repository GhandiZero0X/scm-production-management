<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $filters
 * @var array<string, int> $pagination
 * @var bool $canWrite
 * @var bool $canDelete
 * @var bool $canExportCsv
 * @var bool $canExportPdf
 */
$rows         = $rows ?? [];
$filters      = $filters ?? ['q' => '', 'item_type' => '', 'status' => 'active'];
$pagination   = $pagination ?? ['page' => 1, 'per_page' => 10, 'total' => count($rows), 'total_pages' => 1, 'from' => 0, 'to' => 0];
$canWrite     = $canWrite ?? false;
$canDelete    = $canDelete ?? false;
$canExportCsv = $canExportCsv ?? false;
$canExportPdf = $canExportPdf ?? false;
$status       = $filters['status'] ?? 'active';
$itemType     = $filters['item_type'] ?? '';
$qs           = http_build_query(array_filter($filters, static fn (string $v): bool => $v !== ''));
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('styles'); ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>"><?php $this->endSection(); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h1 class="jfn-h1 mb-0">Master Harga Standar Item (RM &amp; Jasa)</h1>
            <?php if (! $canWrite): ?>
                <span class="jfn-chip jfn-chip-gray">Hanya Baca</span>
            <?php endif; ?>
        </div>
        <p class="jfn-caption mt-1 mb-0">
            Pengaturan harga standar bahan baku (RM) dan tarif standar utilitas non-inventori (Jasa: listrik, air, gas) untuk perhitungan BOM &amp; HPP
        </p>
    </div>
    <div class="jfn-page-actions">
        <?php if ($canExportCsv): ?>
            <a href="<?= site_url('master/export/standard_costs') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-download"></i> Export CSV
            </a>
        <?php endif; ?>
        <?php if ($canExportPdf): ?>
            <a href="<?= site_url('master/standard-costs/export.pdf') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> Unduh PDF
            </a>
        <?php endif; ?>
        <?php if ($canWrite): ?>
            <a href="<?= site_url('master/standard-costs/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> Atur Harga / Tarif Baru
            </a>
        <?php endif; ?>
    </div>
</div>

<section class="jfn-card">
    <form method="get" action="<?= site_url('master/standard-costs') ?>" class="row g-2 mb-3">
        <div class="col-lg-5">
            <input type="search"
                   name="q"
                   class="form-control"
                   value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                   placeholder="Cari kode atau nama item RM / Jasa...">
        </div>
        <div class="col-lg-3">
            <select name="item_type" aria-label="Filter Tipe Item" class="form-select">
                <option value="" <?= $itemType === '' ? 'selected' : '' ?>>Semua Tipe</option>
                <option value="RM" <?= $itemType === 'RM' ? 'selected' : '' ?>>Bahan Baku (RM)</option>
                <option value="JASA" <?= $itemType === 'JASA' ? 'selected' : '' ?>>Jasa / Utilitas (JASA)</option>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="status" aria-label="Filter Status" class="form-select">
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Riwayat / Nonaktif</option>
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua Status</option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary">Filter</button>
        </div>
        <div class="col-lg-1 d-grid">
            <a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-secondary text-center">Reset</a>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Kode Item</th>
                    <th>Nama Item</th>
                    <th>Tipe</th>
                    <th>Satuan Dasar</th>
                    <th class="jfn-num">Harga / Tarif Standar (Rp)</th>
                    <th>Tgl Berlaku</th>
                    <th>Diperbarui Oleh</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="9" class="jfn-empty-state">Tidak ada data harga standar item sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive   = ! empty($row['is_active']);
                        $typeCode   = (string) ($row['item_type'] ?? '');
                        $typeChip   = $typeCode === 'JASA' ? 'jfn-chip-indigo' : 'jfn-chip-blue';
                        $effDateRaw = (string) ($row['effective_date'] ?? '');
                        $effDateFmt = $effDateRaw !== '' ? date('d/m/Y', strtotime($effDateRaw)) : '—';
                        $costFmt    = 'Rp ' . number_format((float) ($row['standard_cost'] ?? 0), 2, ',', '.');
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <a href="<?= site_url('master/standard-costs/' . $row['id']) ?>" class="jfn-doc-pill jfn-doc-code text-decoration-none">
                                    <?= esc((string) $row['item_code']) ?>
                                </a>
                            </td>
                            <td class="fw-semibold"><?= esc((string) $row['item_name']) ?></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $typeChip ?>"><?= esc($typeCode) ?></span>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= esc((string) ($row['unit_code'] ?? '-')) ?></td>
                            <td class="jfn-num fw-bold jfn-nowrap"><?= esc($costFmt) ?></td>
                            <td class="jfn-num text-muted jfn-nowrap"><?= esc($effDateFmt) ?></td>
                            <td class="jfn-nowrap"><?= esc((string) ($row['actor_name'] ?? '-')) ?></td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Riwayat</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn-jfn-ghost btn-jfn-sm js-item-history"
                                            data-url="<?= site_url('master/standard-costs/item/' . $row['item_id'] . '/history') ?>"
                                            data-item-label="<?= esc((string) $row['item_code'] . ' — ' . (string) $row['item_name']) ?>">
                                        Riwayat
                                    </button>
                                    <?php if ($canWrite): ?>
                                        <a href="<?= site_url('master/standard-costs/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">
                                            Ubah Harga
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <button type="button"
                                                class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-standard-cost"
                                                data-url="<?= site_url('master/standard-costs/' . $row['id'] . '/toggle-status') ?>"
                                                data-title="<?= $isActive ? 'Nonaktifkan Harga Standar' : 'Aktifkan Harga Standar' ?>"
                                                data-msg="Yakin ingin <?= $isActive ? 'menonaktifkan' : 'mengaktifkan' ?> tarif standar untuk <?= esc((string) $row['item_code']) ?>?<?= $isActive ? '' : ' Tarif aktif sebelumnya akan otomatis menjadi riwayat.' ?>"
                                                data-variant="<?= $isActive ? 'danger' : 'primary' ?>">
                                            <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p class="jfn-caption mt-3 mb-0">
        Hanya satu harga/tarif standar yang aktif per item. Perubahan hanya berlaku untuk Production Order baru dan tidak mengubah snapshot HPP transaksi lama.
    </p>

    <?php if ($pagination['total'] > 0): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
            <div class="jfn-caption">
                Menampilkan <?= (int) $pagination['from'] ?>–<?= (int) $pagination['to'] ?> dari <?= (int) $pagination['total'] ?> data harga standar
            </div>
            <?php if ($pagination['total_pages'] > 1): ?>
                <div class="d-flex align-items-center gap-1">
                    <?php
                    $buildPageUrl = static function (int $p) use ($filters): string {
                        $params = array_filter($filters, static fn (string $v): bool => $v !== '');
                        $params['page'] = $p;
                        return site_url('master/standard-costs') . '?' . http_build_query($params);
                    };
                    ?>
                    <?php if ($pagination['page'] > 1): ?>
                        <a href="<?= $buildPageUrl($pagination['page'] - 1) ?>" class="btn-jfn-secondary btn-jfn-sm">Sebelumnya</a>
                    <?php endif; ?>
                    <?php for ($p = 1; $p <= $pagination['total_pages']; $p++): ?>
                        <a href="<?= $buildPageUrl($p) ?>"
                           class="<?= $p === $pagination['page'] ? 'btn-jfn-primary' : 'btn-jfn-secondary' ?> btn-jfn-sm">
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($pagination['page'] < $pagination['total_pages']): ?>
                        <a href="<?= $buildPageUrl($pagination['page'] + 1) ?>" class="btn-jfn-secondary btn-jfn-sm">Berikutnya</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Modal Riwayat Perubahan Tarif Item -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="historyModalLabel">Riwayat Perubahan Tarif Item</h5>
                    <div class="jfn-caption" id="historyModalSubtitle">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="jfn-table-wrap">
                    <table class="jfn-table">
                        <thead>
                            <tr>
                                <th>Tanggal Berlaku</th>
                                <th class="jfn-num">Harga / Tarif Standar</th>
                                <th>Diperbarui Oleh</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="historyModalBody">
                            <tr><td colspan="4" class="jfn-empty-state">Memuat riwayat...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    document.querySelectorAll('.js-toggle-standard-cost').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const ok = await JfnERP.confirm({
                title: btn.dataset.title,
                message: btn.dataset.msg,
                confirmText: 'Ya, Lanjutkan',
                variant: btn.dataset.variant || 'danger',
            });
            if (!ok) return;

            try {
                const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D3' });
                JfnERP.toast(res.message || 'Status harga standar berhasil diperbarui.', 'success');
                setTimeout(() => window.location.reload(), 400);
            } catch (_) {}
        });
    });

    const modalEl = document.getElementById('historyModal');
    const modalSubtitle = document.getElementById('historyModalSubtitle');
    const modalBody = document.getElementById('historyModalBody');
    const bsModal = modalEl && window.bootstrap ? new window.bootstrap.Modal(modalEl) : null;

    function createCell(text, cls) {
        const td = document.createElement('td');
        if (cls) td.className = cls;
        td.textContent = text;
        return td;
    }

    document.querySelectorAll('.js-item-history').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!bsModal || !modalBody) return;
            if (modalSubtitle) modalSubtitle.textContent = btn.dataset.itemLabel || '-';

            const loadingTr = document.createElement('tr');
            const loadingTd = createCell('Memuat riwayat perubahan tarif...', 'jfn-empty-state');
            loadingTd.colSpan = 4;
            loadingTr.appendChild(loadingTd);
            modalBody.replaceChildren(loadingTr);
            bsModal.show();

            try {
                const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'GET', domain: 'D3' });
                const rows = (res.data && Array.isArray(res.data.history)) ? res.data.history : [];
                if (rows.length === 0) {
                    const emptyTr = document.createElement('tr');
                    const emptyTd = createCell('Belum ada riwayat perubahan tarif untuk item ini.', 'jfn-empty-state');
                    emptyTd.colSpan = 4;
                    emptyTr.appendChild(emptyTd);
                    modalBody.replaceChildren(emptyTr);
                    return;
                }

                const frag = document.createDocumentFragment();
                rows.forEach((r) => {
                    const tr = document.createElement('tr');
                    const unit = r.unit_code ? ' / ' + r.unit_code : '';
                    tr.appendChild(createCell(JfnERP.formatDate(r.effective_date), 'jfn-num jfn-nowrap'));
                    tr.appendChild(createCell(JfnERP.formatRupiah(r.standard_cost) + unit, 'jfn-num fw-bold jfn-nowrap'));
                    tr.appendChild(createCell(r.actor_name || '-', 'jfn-nowrap'));

                    const statusTd = document.createElement('td');
                    statusTd.className = 'jfn-nowrap';
                    const chip = document.createElement('span');
                    chip.className = r.is_active ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-gray';
                    chip.textContent = r.is_active ? 'Aktif' : 'Riwayat';
                    statusTd.appendChild(chip);
                    tr.appendChild(statusTd);

                    frag.appendChild(tr);
                });
                modalBody.replaceChildren(frag);
            } catch (_) {
                const errTr = document.createElement('tr');
                const errTd = createCell('Gagal memuat riwayat tarif item.', 'jfn-empty-state text-danger');
                errTd.colSpan = 4;
                errTr.appendChild(errTd);
                modalBody.replaceChildren(errTr);
            }
        });
    });
})();
</script>
<?php $this->endSection(); ?>
