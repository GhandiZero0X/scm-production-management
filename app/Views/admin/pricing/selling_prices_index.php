<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $filters
 * @var bool $canWrite
 */
$rows     = $rows ?? [];
$filters  = $filters ?? ['q' => '', 'status' => 'active'];
$canWrite = $canWrite ?? false;
$status   = $filters['status'] ?? 'active';
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Admin.pricing.selling_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.pricing.selling_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <?php $currentRole = strtolower(trim((string) session()->get('role_code'))); ?>
        <?php if ($currentRole !== 'sales'): ?>
            <a href="<?= site_url('master/export/selling_prices') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
            </a>
        <?php endif; ?>
        <?php if (in_array($currentRole, ['manager_sales', 'manajemen'], true)): ?>
            <a href="<?= site_url('master/export/selling_prices/pdf') . ($qs !== '' ? '?' . $qs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canWrite): ?>
            <a href="<?= site_url('master/selling-prices/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.pricing.selling_add_btn')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<section class="jfn-card">
    <form method="get" action="<?= site_url('master/selling-prices') ?>" class="row g-2 mb-3">
        <div class="col-lg-8">
            <input type="search" name="q" class="form-control"
                   value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                   placeholder="<?= esc(lang('Admin.items.search_ph'), 'attr') ?>">
        </div>
        <div class="col-lg-3">
            <select name="status" aria-label="<?= esc(lang('Common.labels.status'), 'attr') ?>" class="form-select">
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>><?= esc(lang('Common.status.active')) ?></option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Common.labels.history')) ?></option>
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>><?= esc(lang('Common.labels.all_status')) ?></option>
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
                    <th class="jfn-num"><?= esc(lang('Admin.pricing.tab_selling')) ?></th>
                    <th class="jfn-num">HPP</th>
                    <th class="jfn-num"><?= esc(lang('Common.labels.price')) ?></th>
                    <th><?= esc(lang('Common.labels.date')) ?></th>
                    <th><?= esc(lang('Common.labels.status')) ?></th>
                    <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="9" class="jfn-empty-state"><?= esc(lang('Admin.pricing.empty_selling')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive   = ! empty($row['is_active']);
                        $marginFmt  = number_format((float) $row['standard_margin_pct'], 2, ',', '.') . '%';
                        $hppFmt     = $row['estimated_hpp_unit'] !== null
                            ? 'Rp ' . number_format((float) $row['estimated_hpp_unit'], 0, ',', '.')
                            : '—';
                        $normalFmt  = $row['normal_selling_price'] !== null
                            ? 'Rp ' . number_format((float) $row['normal_selling_price'], 0, ',', '.')
                            : lang('Admin.pricing.selling_no_bom');
                        $effDateRaw = (string) ($row['effective_date'] ?? '');
                        $effDateFmt = formatDisplayWib($effDateRaw !== '' ? $effDateRaw : null, 'd/m/Y', '—');
                        ?>
                        <tr>
                            <td class="jfn-nowrap"><span class="jfn-mono fw-semibold"><?= esc((string) $row['item_code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $row['item_name']) ?></td>
                            <td class="jfn-mono jfn-nowrap"><?= esc((string) ($row['unit_code'] ?? 'PCS')) ?></td>
                            <td class="jfn-num fw-semibold jfn-nowrap"><?= esc($marginFmt) ?></td>
                            <td class="jfn-num text-muted jfn-nowrap"><?= esc($hppFmt) ?></td>
                            <td class="jfn-num fw-semibold jfn-nowrap <?= $row['normal_selling_price'] !== null ? 'text-success' : 'text-muted' ?>"><?= esc($normalFmt) ?></td>
                            <td class="jfn-num text-muted jfn-nowrap"><?= esc($effDateFmt) ?></td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.pricing.status_active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.pricing.status_history')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <?php if ($canWrite): ?>
                                    <div class="d-inline-flex gap-1">
                                        <a href="<?= site_url('master/selling-prices/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Admin.pricing.btn_edit')) ?></a>
                                        <button type="button"
                                                class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-selling"
                                                data-url="<?= site_url('master/selling-prices/' . $row['id'] . '/toggle-status') ?>"
                                                data-title="<?= esc($isActive ? lang('Admin.pricing.selling_toggle_deactivate_title') : lang('Admin.pricing.selling_toggle_activate_title'), 'attr') ?>"
                                                data-msg="<?= esc(lang($isActive ? 'Admin.pricing.selling_toggle_deactivate_msg' : 'Admin.pricing.selling_toggle_activate_msg', ['code' => (string) $row['item_code']]), 'attr') ?>">
                                            <?= esc($isActive ? lang('Admin.pricing.btn_deactivate') : lang('Admin.pricing.btn_activate')) ?>
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small"><?= esc(lang('Admin.pricing.read_only')) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <p class="jfn-caption mt-3 mb-0">
        <?= esc(lang('Admin.pricing.selling_formula_note')) ?>
    </p>
</section>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    const I18N = <?= json_encode([
        'confirm_continue' => lang('Admin.pricing.btn_confirm_continue'),
        'status_updated'   => lang('Admin.pricing.selling_flash_status_updated'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    document.querySelectorAll('.js-toggle-selling').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const ok = await JfnERP.confirm({
                title: btn.dataset.title,
                message: btn.dataset.msg,
                confirmText: I18N.confirm_continue,
                variant: 'danger',
            });
            if (!ok) return;

            try {
                const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D1' });
                JfnERP.toast(res.message || I18N.status_updated, 'success');
                setTimeout(() => window.location.reload(), 400);
            } catch (_) {}
        });
    });
})();
</script>
<?php $this->endSection(); ?>
