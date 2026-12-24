<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $filters
 * @var array{page: int, per_page: int, total: int, total_pages: int, from: int, to: int} $pagination
 * @var bool $canWrite
 * @var bool $canDelete
 */
$rows       = $rows ?? [];
$filters    = $filters ?? ['q' => '', 'status' => ''];
$pagination = $pagination ?? ['page' => 1, 'per_page' => 10, 'total' => count($rows), 'total_pages' => 1, 'from' => count($rows) > 0 ? 1 : 0, 'to' => count($rows)];
$canWrite   = $canWrite ?? false;
$canDelete  = $canDelete ?? false;

$buildPageUrl = static function (int $targetPage) use ($filters): string {
    $params = array_filter($filters, static fn($v): bool => $v !== '');
    $params['page'] = $targetPage;

    return site_url('master/reject-prices') . '?' . http_build_query($params);
};
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Admin.pricing.reject_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.pricing.reject_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <?php $currentRole = strtolower(trim((string) session()->get('role_code'))); ?>
        <?php if ($currentRole !== 'sales'): ?>
            <a href="<?= site_url('master/export/reject_prices') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
            </a>
        <?php endif; ?>
        <?php if (in_array($currentRole, ['manager_sales', 'manajemen'], true)): ?>
            <a href="<?= site_url('master/export/reject_prices/pdf') . ($qs !== '' ? '?' . $qs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canWrite): ?>
            <a href="<?= site_url('master/reject-prices/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.pricing.reject_add_btn')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<section class="jfn-card">
    <form method="get" action="<?= site_url('master/reject-prices') ?>" class="row g-2 mb-3">
        <div class="col-lg-8">
            <input type="search" name="q" class="form-control"
                   value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                   placeholder="<?= esc(lang('Admin.items.search_ph'), 'attr') ?>">
        </div>
        <div class="col-lg-3">
            <select name="status" aria-label="<?= esc(lang('Common.labels.status'), 'attr') ?>" class="form-select">
                <option value=""><?= esc(lang('Common.labels.all_status')) ?></option>
                <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>><?= esc(lang('Common.status.active')) ?></option>
                <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Common.status.inactive')) ?></option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary"><?= esc(lang('Common.actions.filter')) ?></button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Common.labels.item_code')) ?></th>
                    <th><?= esc(lang('Common.labels.item_name')) ?></th>
                    <th><?= esc(lang('Admin.items.col_base_unit')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Admin.pricing.tab_reject')) ?></th>
                    <th><?= esc(lang('Common.labels.updated_at')) ?></th>
                    <th><?= esc(lang('Common.labels.status')) ?></th>
                    <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="7" class="jfn-empty-state"><?= esc(lang('Admin.pricing.empty_reject')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive = ! empty($row['is_active']);
                        $priceFmt = 'Rp ' . number_format((float) $row['reject_price'], 0, ',', '.');
                        $updRaw   = (string) ($row['updated_at'] ?? '');
                        $updFmt   = formatDisplayWib($updRaw !== '' ? $updRaw : null, 'd/m/Y', '—');
                        ?>
                        <tr>
                            <td class="jfn-nowrap"><span class="jfn-mono fw-semibold"><?= esc((string) $row['item_code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $row['item_name']) ?></td>
                            <td class="jfn-mono jfn-nowrap"><?= esc((string) ($row['unit_code'] ?? 'PCS')) ?></td>
                            <td class="jfn-num fw-semibold jfn-nowrap"><?= esc($priceFmt) ?></td>
                            <td class="jfn-num text-muted jfn-nowrap"><?= esc($updFmt) ?></td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <?php if ($canWrite || $canDelete): ?>
                                    <div class="d-inline-flex gap-1">
                                        <?php if ($canWrite): ?>
                                            <a href="<?= site_url('master/reject-prices/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">Ubah</a>
                                        <?php endif; ?>
                                        <?php if ($canDelete): ?>
                                            <button type="button"
                                                    class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-reject"
                                                    data-url="<?= site_url('master/reject-prices/' . $row['id'] . '/toggle-status') ?>"
                                                    data-title="<?= $isActive ? 'Nonaktifkan Harga Reject' : 'Aktifkan Harga Reject' ?>"
                                                    data-msg="Yakin ingin <?= $isActive ? 'menonaktifkan' : 'mengaktifkan' ?> harga reject untuk <?= esc((string) $row['item_code']) ?>?">
                                                <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small">Baca saja</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p class="jfn-caption mt-3 mb-2">
        Nominal ditetapkan per 1 satuan dasar (PCS) dan otomatis dikalikan faktor konversi apabila dijual dalam satuan Pack, Dus, Karton, atau Pallet pada SO Reject.
    </p>

    <div class="jfn-pagination-bar">
        <p class="jfn-caption mb-0 jfn-num">
            Menampilkan <?= (int) $pagination['from'] ?>&ndash;<?= (int) $pagination['to'] ?> dari <?= (int) $pagination['total'] ?> skema harga reject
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

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
document.querySelectorAll('.js-toggle-reject').forEach((btn) => {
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
            JfnERP.toast(res.message || 'Status harga reject berhasil diperbarui.', 'success');
            setTimeout(() => window.location.reload(), 400);
        } catch (_) {}
    });
});
</script>
<?php $this->endSection(); ?>
