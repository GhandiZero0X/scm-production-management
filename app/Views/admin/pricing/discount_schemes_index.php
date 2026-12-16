<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $rows
 * @var int $totalSchemes
 * @var array<string, string> $filters
 * @var array{page: int, per_page: int, total: int, total_pages: int, from: int, to: int} $pagination
 * @var bool $canWrite
 * @var bool $canDelete
 */
$rows         = $rows ?? [];
$totalSchemes = $totalSchemes ?? count($rows);
$filters      = $filters ?? ['q' => '', 'method' => '', 'danger_zone_action' => '', 'status' => ''];
$pagination   = $pagination ?? ['page' => 1, 'per_page' => 10, 'total' => count($rows), 'total_pages' => 1, 'from' => count($rows) > 0 ? 1 : 0, 'to' => count($rows)];
$canWrite     = $canWrite ?? false;
$canDelete    = $canDelete ?? false;

$buildPageUrl = static function (int $targetPage) use ($filters): string {
    $params = array_filter($filters, static fn($v): bool => $v !== '');
    $params['page'] = $targetPage;

    return site_url('master/discount-schemes') . '?' . http_build_query($params);
};
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Skema Diskon Bertingkat</h1>
        <p class="jfn-caption mt-1 mb-0">Kelola skema diskon progresif/all-unit, batas margin minimum (Floor Price), dan kebijakan Zona Bahaya</p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('master/export/discount_schemes') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-download"></i> Export CSV
        </a>
        <?php if ($canWrite): ?>
            <a href="<?= site_url('master/discount-schemes/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> Tambah Skema Diskon
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 1. Dedicated 4-Column Filter Card -->
<section aria-label="Filter Skema Diskon" class="jfn-card mb-3">
    <form id="discountFilterForm" method="get" action="<?= site_url('master/discount-schemes') ?>" class="row g-3">
        <div class="col-12 col-md-6 col-xl-3">
            <label for="filter-skema-search" class="form-label jfn-label">Cari Nama Skema / Item FG</label>
            <div class="jfn-input-icon-wrap">
                <i class="bi bi-search jfn-input-icon-left" aria-hidden="true"></i>
                <input id="filter-skema-search" type="search" name="q" class="form-control jfn-input-with-icon"
                       value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                       placeholder="Contoh: Progresif, FG-0001...">
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <label for="filter-metode-diskon" class="form-label jfn-label">Metode Diskon</label>
            <select id="filter-metode-diskon" name="method" class="form-select js-auto-submit">
                <option value="">Semua Metode</option>
                <option value="PROGRESIF" <?= ($filters['method'] ?? '') === 'PROGRESIF' ? 'selected' : '' ?>>Progresif</option>
                <option value="ALL_UNIT" <?= ($filters['method'] ?? '') === 'ALL_UNIT' ? 'selected' : '' ?>>All-Unit</option>
            </select>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <label for="filter-zona-bahaya" class="form-label jfn-label">Aksi Zona Bahaya</label>
            <select id="filter-zona-bahaya" name="danger_zone_action" class="form-select js-auto-submit">
                <option value="">Semua Aksi</option>
                <option value="AUTO_CAP" <?= ($filters['danger_zone_action'] ?? '') === 'AUTO_CAP' ? 'selected' : '' ?>>Auto-Cap</option>
                <option value="HARD_BLOCK" <?= ($filters['danger_zone_action'] ?? '') === 'HARD_BLOCK' ? 'selected' : '' ?>>Hard Block</option>
            </select>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <label for="filter-status-skema" class="form-label jfn-label">Status</label>
            <select id="filter-status-skema" name="status" class="form-select js-auto-submit">
                <option value="">Semua Status</option>
                <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Aktif</option>
                <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
    </form>
</section>

<!-- 2. Table Card -->
<section aria-label="Daftar Skema Diskon &amp; Aturan 3 Zona" class="jfn-card">
    <div class="jfn-card-header">
        <div class="d-flex align-items-center gap-2">
            <h2 class="jfn-h3 mb-0">Daftar Skema Diskon &amp; Aturan 3 Zona</h2>
            <span class="jfn-chip jfn-chip-gray"><?= (int) $totalSchemes ?> Skema</span>
        </div>
    </div>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Nama Skema</th>
                    <th>Cakupan Item</th>
                    <th>Metode</th>
                    <th class="jfn-num">Jumlah Tier</th>
                    <th class="jfn-num">Margin Minimum</th>
                    <th>Aksi Zona Bahaya</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="8" class="jfn-empty-state">Tidak ada skema diskon sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive    = ! empty($row['is_active']);
                        $tiers       = is_array($row['tiers'] ?? null) ? $row['tiers'] : [];
                        $minMargin   = number_format((float) ($row['min_margin_pct'] ?? 0), 2, ',', '.') . '%';
                        $isGlobal    = ($row['item_id'] ?? null) === null;
                        $isAutoCap   = ($row['danger_zone_action'] ?? '') === 'AUTO_CAP';
                        $isProgresif = ($row['method'] ?? '') === 'PROGRESIF';
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= esc((string) $row['name']) ?></td>
                            <td class="jfn-nowrap">
                                <?php if ($isGlobal): ?>
                                    <span class="jfn-chip <?= $isActive ? 'jfn-chip-gold' : 'jfn-chip-gray' ?>">Global &mdash; Semua FG</span>
                                <?php else: ?>
                                    <span class="jfn-mono fw-semibold"><?= esc((string) ($row['item_code'] ?? ('FG#' . $row['item_id']))) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $isProgresif ? 'jfn-chip-indigo' : 'jfn-chip-bluegray' ?>">
                                    <?= $isProgresif ? 'Progresif' : 'All-Unit' ?>
                                </span>
                            </td>
                            <td class="jfn-num jfn-nowrap"><?= count($tiers) ?> Tier</td>
                            <td class="jfn-num fw-semibold jfn-nowrap"><?= esc($minMargin) ?></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $isAutoCap ? 'jfn-chip-amber' : 'jfn-chip-red' ?>">
                                    <?= $isAutoCap ? 'Auto-Cap' : 'Hard Block' ?>
                                </span>
                            </td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn-jfn-secondary btn-jfn-sm js-view-tiers"
                                            data-name="<?= esc((string) $row['name']) ?>"
                                            data-tiers="<?= esc((string) json_encode($tiers, JSON_UNESCAPED_UNICODE)) ?>">
                                        Lihat
                                    </button>
                                    <?php if ($canWrite): ?>
                                        <a href="<?= site_url('master/discount-schemes/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">Ubah</a>
                                    <?php endif; ?>
                                    <?php if ($canDelete && $isActive): ?>
                                        <button type="button"
                                                class="btn-jfn-danger-outline btn-jfn-sm js-toggle-scheme"
                                                data-url="<?= site_url('master/discount-schemes/' . $row['id'] . '/toggle-status') ?>"
                                                data-title="Nonaktifkan Skema Diskon"
                                                data-msg="Yakin ingin menonaktifkan skema <?= esc((string) $row['name']) ?>?">
                                            Nonaktifkan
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

    <p class="jfn-caption mt-3 mb-2">
        Seluruh lapisan tier kuantitas dievaluasi terhadap total kuantitas dalam satuan dasar (PCS) agar perhitungan diskon adil untuk pesanan Pack, Dus, Karton, maupun Pallet.
    </p>

    <div class="jfn-pagination-bar">
        <p class="jfn-caption mb-0 jfn-num">
            Menampilkan <?= (int) $pagination['from'] ?>&ndash;<?= (int) $pagination['to'] ?> dari <?= (int) $pagination['total'] ?> skema diskon
        </p>
        <div class="d-flex align-items-center gap-1">
            <a href="<?= $buildPageUrl(max(1, (int) $pagination['page'] - 1)) ?>"
               class="jfn-page-btn <?= $pagination['page'] <= 1 ? 'is-disabled' : '' ?>">Sebelumnya</a>
            <?php for ($p = 1; $p <= (int) $pagination['total_pages']; $p++): ?>
                <a href="<?= $buildPageUrl($p) ?>"
                   class="jfn-page-btn <?= $p === (int) $pagination['page'] ? 'is-active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <a href="<?= $buildPageUrl(min((int) $pagination['total_pages'], (int) $pagination['page'] + 1)) ?>"
               class="jfn-page-btn <?= $pagination['page'] >= $pagination['total_pages'] ? 'is-disabled' : '' ?>">Berikutnya</a>
        </div>
    </div>
</section>

<!-- Modal Lihat Lapisan Tier -->
<div class="modal fade" id="tiersDetailModal" tabindex="-1" aria-labelledby="tiersModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content jfn-modal">
            <div class="modal-header">
                <div>
                    <h2 class="jfn-h3 modal-title" id="tiersModalTitle">Rincian Lapisan Tier</h2>
                    <div class="jfn-caption" id="tiersModalSub">Evaluasi kuantitas terhadap satuan dasar (PCS)</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div id="tiersModalEmpty" class="jfn-empty-state d-none">
                    <p class="mb-0 fw-semibold">Belum ada lapisan tier pada skema diskon ini.</p>
                </div>
                <div class="jfn-table-wrap" id="tiersModalTableWrap">
                    <table class="jfn-table">
                        <thead>
                            <tr>
                                <th>Urutan</th>
                                <th class="jfn-num">Min Qty (PCS)</th>
                                <th class="jfn-num">Max Qty (PCS)</th>
                                <th class="jfn-num">Diskon (%)</th>
                            </tr>
                        </thead>
                        <tbody id="tiersModalBody"></tbody>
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
const filterForm = document.getElementById('discountFilterForm');
document.querySelectorAll('#discountFilterForm .js-auto-submit').forEach((sel) => {
    sel.addEventListener('change', () => filterForm.submit());
});

document.querySelectorAll('.js-view-tiers').forEach((btn) => {
    btn.addEventListener('click', () => {
        const title     = document.getElementById('tiersModalTitle');
        const sub       = document.getElementById('tiersModalSub');
        const body      = document.getElementById('tiersModalBody');
        const emptyEl   = document.getElementById('tiersModalEmpty');
        const tableWrap = document.getElementById('tiersModalTableWrap');

        let tiers = [];
        try { tiers = JSON.parse(btn.dataset.tiers || '[]'); } catch (_) {}

        title.textContent = 'Lapisan Tier — ' + (btn.dataset.name || '');
        sub.textContent   = `${tiers.length} lapisan tier dievaluasi terhadap kuantitas dasar (PCS)`;

        if (!tiers.length) {
            body.innerHTML = '';
            tableWrap.classList.add('d-none');
            emptyEl.classList.remove('d-none');
        } else {
            emptyEl.classList.add('d-none');
            tableWrap.classList.remove('d-none');
            body.innerHTML = tiers.map((t, idx) => {
                const order = JfnERP.escapeHtml(t.tier_order ?? (idx + 1));
                const minQ  = JfnERP.formatNumber(t.min_qty ?? 0, 4);
                const maxQ  = (t.max_qty === null || t.max_qty === undefined || t.max_qty === '') ? 'Tanpa Batas' : JfnERP.formatNumber(t.max_qty, 4);
                const disc  = JfnERP.formatNumber(t.discount_pct ?? 0, 2) + '%';
                return `<tr>
                    <td><span class="jfn-chip jfn-chip-gold">Tier ${order}</span></td>
                    <td class="jfn-num jfn-mono">${minQ}</td>
                    <td class="jfn-num jfn-mono">${JfnERP.escapeHtml(maxQ)}</td>
                    <td class="jfn-num fw-semibold">${disc}</td>
                </tr>`;
            }).join('');
        }

        bootstrap.Modal.getOrCreateInstance(document.getElementById('tiersDetailModal')).show();
    });
});

document.querySelectorAll('.js-toggle-scheme').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const ok = await JfnERP.confirm({
            title: btn.dataset.title,
            message: btn.dataset.msg,
            confirmText: 'Ya, Lanjutkan',
            variant: 'danger',
        });
        if (!ok) return;

        try {
            const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D1' });
            JfnERP.toast(res.message || 'Status skema diskon berhasil diperbarui.', 'success');
            setTimeout(() => window.location.reload(), 400);
        } catch (_) {}
    });
});
</script>
<?php $this->endSection(); ?>
