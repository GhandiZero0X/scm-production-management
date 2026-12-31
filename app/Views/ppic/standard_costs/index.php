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
<?php $this->section('styles'); ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?php $this->endSection(); ?>
<?php $this->section('content'); ?>
<?= view('d3/partials/toast_link') ?>

<div class="jfn-page-header">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h1 class="jfn-h1 mb-0"><?= esc(lang('Admin.standard_costs.title')) ?></h1>
        </div>
    </div>
    <div class="jfn-page-actions">
        <?php if ($canWrite): ?>
            <a href="<?= site_url('master/standard-costs/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.standard_costs.btn_add')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<section class="jfn-card">
    <form method="get" action="<?= site_url('master/standard-costs') ?>" class="ppic-filter-grid ppic-filter-grid--bom mb-3">
        <div>
            <label class="form-label jfn-label" for="standardCostSearch"><?= esc(lang('Admin.standard_costs.filter_search_label')) ?></label>
            <input type="search"
                   id="standardCostSearch" name="q" maxlength="100" data-d3-search
                   class="form-control"
                   value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                   placeholder="<?= esc(lang('Admin.standard_costs.search_ph'), 'attr') ?>">
        </div>
        <div>
            <label class="form-label jfn-label" for="standardCostType"><?= esc(lang('Admin.standard_costs.filter_type_label')) ?></label>
            <select id="standardCostType" name="item_type" aria-label="<?= esc(lang('Admin.standard_costs.filter_type_aria'), 'attr') ?>" class="form-select">
                <option value="" <?= $itemType === '' ? 'selected' : '' ?>><?= esc(lang('Admin.standard_costs.all_types')) ?></option>
                <option value="RM" <?= $itemType === 'RM' ? 'selected' : '' ?>><?= esc(lang('Admin.standard_costs.type_rm')) ?></option>
                <option value="JASA" <?= $itemType === 'JASA' ? 'selected' : '' ?>><?= esc(lang('Admin.standard_costs.type_jasa')) ?></option>
                <option value="QC_CONSUMABLE" <?= $itemType === 'QC_CONSUMABLE' ? 'selected' : '' ?>><?= esc(lang('Admin.standard_costs.type_qc')) ?></option>
            </select>
        </div>
        <div>
            <label class="form-label jfn-label" for="standardCostStatus"><?= esc(lang('Admin.standard_costs.filter_status_label')) ?></label>
            <select id="standardCostStatus" name="status" aria-label="<?= esc(lang('Admin.standard_costs.filter_status_aria'), 'attr') ?>" class="form-select">
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>><?= esc(lang('Admin.standard_costs.status_active')) ?></option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Admin.standard_costs.status_inactive')) ?></option>
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>><?= esc(lang('Admin.standard_costs.all_status')) ?></option>
            </select>
        </div>
        <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('master/standard-costs'), 'submitLabel' => lang('Admin.standard_costs.btn_filter')]) ?>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_code')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_name')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_type')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_unit')) ?></th>
                    <th scope="col" class="jfn-num"><?= esc(lang('Admin.standard_costs.col_cost')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_effective')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_updated')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_status')) ?></th>
                    <th scope="col" class="text-end"><?= esc(lang('Admin.standard_costs.col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="9" class="jfn-empty-state"><?= esc(lang('Admin.standard_costs.empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive   = ! empty($row['is_active']);
                        $typeCode   = (string) ($row['item_type'] ?? '');
                        $typeChip   = $typeCode === 'JASA' ? 'jfn-chip-indigo' : ($typeCode === 'QC_CONSUMABLE' ? 'jfn-chip-amber' : 'jfn-chip-blue');
                        $typeLabel  = match ($typeCode) {
                            'JASA'          => lang('Admin.standard_costs.type_jasa'),
                            'QC_CONSUMABLE' => lang('Admin.standard_costs.type_qc'),
                            default         => lang('Admin.standard_costs.type_rm'),
                        };
                        $effDateRaw = (string) ($row['effective_date'] ?? '');
                        $effDateFmt = formatDisplayWib($effDateRaw !== '' ? $effDateRaw : null, 'd/m/Y', '-');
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
                                <span class="jfn-chip <?= $typeChip ?>"><?= esc($typeLabel) ?></span>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= esc((string) ($row['unit_code'] ?? '-')) ?></td>
                            <td class="jfn-num d3-money fw-semibold jfn-nowrap"><?= esc($costFmt) ?></td>
                            <td class="jfn-num text-muted jfn-nowrap"><?= esc($effDateFmt) ?></td>
                            <td class="jfn-nowrap" data-order="<?= esc((string) ($row['updated_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['updated_at'] ?? null)) ?><div class="jfn-caption"><?= esc(lang('Admin.standard_costs.by_actor', ['actor' => (string) ($row['actor_name'] ?? '-')])) ?></div></td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.standard_costs.status_active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.standard_costs.status_inactive')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn-jfn-ghost btn-jfn-sm text-nowrap js-item-history ux-flex-0-0-auto ux-overflow-wrap-normal" 
                                            data-url="<?= site_url('master/standard-costs/item/' . $row['item_id'] . '/history') ?>"
                                            data-item-label="<?= esc((string) $row['item_code'] . ' - ' . (string) $row['item_name'], 'attr') ?>">
                                        <?= esc(lang('Admin.standard_costs.btn_history')) ?>
                                    </button>
                                    <?php if ($canWrite): ?>
                                        <a href="<?= site_url('master/standard-costs/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm text-nowrap ux-flex-0-0-auto ux-overflow-wrap-normal" >
                                            <?= esc(lang('Admin.standard_costs.btn_edit')) ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <button type="button"
                                                class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-standard-cost"
                                                data-url="<?= site_url('master/standard-costs/' . $row['id'] . '/toggle-status') ?>"
                                                data-title="<?= esc($isActive ? lang('Admin.standard_costs.confirm_deactivate_title') : lang('Admin.standard_costs.confirm_activate_title'), 'attr') ?>"
                                                data-msg="<?= esc(lang($isActive ? 'Admin.standard_costs.confirm_deactivate_msg' : 'Admin.standard_costs.confirm_activate_msg', ['code' => (string) $row['item_code']]), 'attr') ?>"
                                                data-variant="<?= $isActive ? 'danger' : 'primary' ?>">
                                            <?= esc($isActive ? lang('Admin.standard_costs.btn_deactivate') : lang('Admin.standard_costs.btn_activate')) ?>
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
        <?= esc(lang('Admin.standard_costs.footer_note')) ?>
    </p>

    <?php if ($pagination['total'] > 0): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
            <div class="jfn-caption">
                <?= esc(lang('Admin.standard_costs.pagination_summary', [
                    'from'  => (string) (int) $pagination['from'],
                    'to'    => (string) (int) $pagination['to'],
                    'total' => (string) (int) $pagination['total'],
                ])) ?>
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
                        <a href="<?= $buildPageUrl($pagination['page'] - 1) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Admin.standard_costs.page_prev')) ?></a>
                    <?php endif; ?>
                    <?php for ($p = 1; $p <= $pagination['total_pages']; $p++): ?>
                        <a href="<?= $buildPageUrl($p) ?>"
                           class="<?= $p === $pagination['page'] ? 'btn-jfn-primary' : 'btn-jfn-secondary' ?> btn-jfn-sm">
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($pagination['page'] < $pagination['total_pages']): ?>
                        <a href="<?= $buildPageUrl($pagination['page'] + 1) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Admin.standard_costs.page_next')) ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Modal riwayat harga -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title fs-5 fw-semibold" id="historyModalLabel"><?= esc(lang('Admin.standard_costs.modal_history_title')) ?></h2>
                    <div class="jfn-caption" id="historyModalSubtitle">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Admin.standard_costs.btn_close'), 'attr') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="jfn-table-wrap">
                    <table class="jfn-table">
                        <thead>
                            <tr>
                                <th scope="col"><?= esc(lang('Admin.standard_costs.col_effective')) ?></th>
                                <th scope="col" class="jfn-num"><?= esc(lang('Admin.standard_costs.col_cost_short')) ?></th>
                                <th scope="col"><?= esc(lang('Admin.standard_costs.col_updated')) ?></th>
                                <th scope="col"><?= esc(lang('Admin.standard_costs.col_status')) ?></th>
                            </tr>
                        </thead>
                        <tbody id="historyModalBody">
                            <tr><td colspan="4"><div class="d3-skeleton" role="status" aria-label="<?= esc(lang('Admin.standard_costs.loading_history'), 'attr') ?>"><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal"><?= esc(lang('Admin.standard_costs.btn_close')) ?></button>
            </div>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
window.SC_I18N = <?= json_encode([
    'confirm_continue' => lang('Admin.standard_costs.btn_confirm_continue'),
    'status_updated'   => lang('Admin.standard_costs.flash_status_updated'),
    'loading_history'  => lang('Admin.standard_costs.loading_history'),
    'empty_history'    => lang('Admin.standard_costs.empty_history_item'),
    'load_error'       => lang('Admin.standard_costs.history_load_error'),
    'by_actor'         => lang('Admin.standard_costs.by_actor', ['actor' => '__ACTOR__']),
    'status_active'    => lang('Admin.standard_costs.status_active'),
    'status_inactive'  => lang('Admin.standard_costs.status_inactive'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-standard-cost-index.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?php $this->endSection(); ?>