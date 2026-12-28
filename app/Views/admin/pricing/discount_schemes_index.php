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
$filters      = $filters ?? ['q' => '', 'method' => '', 'status' => ''];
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
        <h1 class="jfn-h1"><?= esc(lang('Admin.pricing.discount_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.pricing.discount_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <?php $currentRole = strtolower(trim((string) session()->get('role_code'))); ?>
        <?php if ($currentRole !== 'sales'): ?>
            <a href="<?= site_url('master/export/discount_schemes') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
            </a>
        <?php endif; ?>
        <?php if (in_array($currentRole, ['manager_sales', 'manajemen'], true)): ?>
            <a href="<?= site_url('master/export/discount_schemes/pdf') . ($qs !== '' ? '?' . $qs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canWrite): ?>
            <a href="<?= site_url('master/discount-schemes/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.pricing.discount_add_btn')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 1. Dedicated 4-Column Filter Card -->
<section aria-label="<?= esc(lang('Common.actions.filter'), 'attr') ?>" class="jfn-card mb-3">
    <form id="discountFilterForm" method="get" action="<?= site_url('master/discount-schemes') ?>" class="row g-3">
        <div class="col-12 col-md-6 col-xl-4">
            <label for="filter-skema-search" class="form-label jfn-label"><?= esc(lang('Common.labels.search')) ?></label>
            <div class="jfn-input-icon-wrap">
                <i class="bi bi-search jfn-input-icon-left" aria-hidden="true"></i>
                <input id="filter-skema-search" type="search" name="q" class="form-control jfn-input-with-icon"
                       value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                       placeholder="<?= esc(lang('Common.placeholders.search'), 'attr') ?>">
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <label for="filter-metode-diskon" class="form-label jfn-label"><?= esc(lang('Common.labels.type')) ?></label>
            <select id="filter-metode-diskon" name="method" class="form-select js-auto-submit">
                <option value=""><?= esc(lang('Common.labels.all')) ?></option>
                <option value="PROGRESIF" <?= ($filters['method'] ?? '') === 'PROGRESIF' ? 'selected' : '' ?>><?= esc(lang('Admin.pricing.discount_method_progresif')) ?></option>
                <option value="ALL_UNIT" <?= ($filters['method'] ?? '') === 'ALL_UNIT' ? 'selected' : '' ?>><?= esc(lang('Admin.pricing.discount_method_all_unit')) ?></option>
            </select>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <label for="filter-status-skema" class="form-label jfn-label"><?= esc(lang('Common.labels.status')) ?></label>
            <select id="filter-status-skema" name="status" class="form-select js-auto-submit">
                <option value=""><?= esc(lang('Common.labels.all_status')) ?></option>
                <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>><?= esc(lang('Common.status.active')) ?></option>
                <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Common.status.inactive')) ?></option>
            </select>
        </div>
    </form>
</section>

<!-- 2. Table Card -->
<section aria-label="<?= esc(lang('Admin.pricing.discount_card_title'), 'attr') ?>" class="jfn-card">
    <div class="jfn-card-header">
        <div class="d-flex align-items-center gap-2">
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.pricing.discount_card_title')) ?></h2>
            <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.pricing.discount_count_badge', ['count' => (string) (int) $totalSchemes])) ?></span>
        </div>
    </div>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Admin.pricing.discount_col_name')) ?></th>
                    <th><?= esc(lang('Admin.pricing.discount_col_scope')) ?></th>
                    <th><?= esc(lang('Admin.pricing.discount_col_method')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Admin.pricing.discount_col_tier_count')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Admin.pricing.discount_col_min_margin')) ?></th>
                    <th><?= esc(lang('Admin.pricing.discount_col_status')) ?></th>
                    <th class="text-end"><?= esc(lang('Admin.pricing.discount_col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="7" class="jfn-empty-state"><?= esc(lang('Admin.pricing.discount_empty_filtered')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive    = ! empty($row['is_active']);
                        $tiers       = is_array($row['tiers'] ?? null) ? $row['tiers'] : [];
                        $minMargin   = number_format((float) ($row['min_margin_pct'] ?? 0), 2, ',', '.') . '%';
                        $isGlobal    = ($row['item_id'] ?? null) === null;
                        $isProgresif = ($row['method'] ?? '') === 'PROGRESIF';
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= esc((string) $row['name']) ?></td>
                            <td class="jfn-nowrap">
                                <?php if ($isGlobal): ?>
                                    <span class="jfn-chip <?= $isActive ? 'jfn-chip-gold' : 'jfn-chip-gray' ?>"><?= esc(lang('Admin.pricing.discount_scope_global')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-mono fw-semibold"><?= esc((string) ($row['item_code'] ?? ('FG#' . $row['item_id']))) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $isProgresif ? 'jfn-chip-indigo' : 'jfn-chip-bluegray' ?>">
                                    <?= esc($isProgresif ? lang('Admin.pricing.discount_method_progresif') : lang('Admin.pricing.discount_method_all_unit')) ?>
                                </span>
                            </td>
                            <td class="jfn-num jfn-nowrap"><?= esc(lang('Admin.pricing.discount_tier_count_unit', ['count' => (string) count($tiers)])) ?></td>
                            <td class="jfn-num fw-semibold jfn-nowrap"><?= esc($minMargin) ?></td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.pricing.status_active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.pricing.status_inactive')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn-jfn-secondary btn-jfn-sm js-view-tiers"
                                            data-name="<?= esc((string) $row['name'], 'attr') ?>"
                                            data-tiers="<?= esc((string) json_encode($tiers, JSON_UNESCAPED_UNICODE), 'attr') ?>">
                                        <?= esc(lang('Admin.pricing.btn_view')) ?>
                                    </button>
                                    <?php if ($canWrite): ?>
                                        <a href="<?= site_url('master/discount-schemes/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Admin.pricing.btn_edit')) ?></a>
                                    <?php endif; ?>
                                    <?php if ($canDelete && $isActive): ?>
                                        <button type="button"
                                                class="btn-jfn-danger-outline btn-jfn-sm js-toggle-scheme"
                                                data-url="<?= site_url('master/discount-schemes/' . $row['id'] . '/toggle-status') ?>"
                                                data-title="<?= esc(lang('Admin.pricing.discount_toggle_deactivate_title'), 'attr') ?>"
                                                data-msg="<?= esc(lang('Admin.pricing.discount_toggle_deactivate_msg', ['name' => (string) $row['name']]), 'attr') ?>">
                                            <?= esc(lang('Admin.pricing.btn_deactivate')) ?>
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
        <?= esc(lang('Admin.pricing.discount_eval_note')) ?>
    </p>

    <div class="jfn-pagination-bar">
        <p class="jfn-caption mb-0 jfn-num">
            <?= esc(lang('Admin.pricing.discount_pagination_summary', [
                'from'  => (string) (int) $pagination['from'],
                'to'    => (string) (int) $pagination['to'],
                'total' => (string) (int) $pagination['total'],
            ])) ?>
        </p>
        <div class="d-flex align-items-center gap-1">
            <a href="<?= $buildPageUrl(max(1, (int) $pagination['page'] - 1)) ?>"
               class="jfn-page-btn <?= $pagination['page'] <= 1 ? 'is-disabled' : '' ?>"><?= esc(lang('Admin.pricing.page_prev')) ?></a>
            <?php for ($p = 1; $p <= (int) $pagination['total_pages']; $p++): ?>
                <a href="<?= $buildPageUrl($p) ?>"
                   class="jfn-page-btn <?= $p === (int) $pagination['page'] ? 'is-active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <a href="<?= $buildPageUrl(min((int) $pagination['total_pages'], (int) $pagination['page'] + 1)) ?>"
               class="jfn-page-btn <?= $pagination['page'] >= $pagination['total_pages'] ? 'is-disabled' : '' ?>"><?= esc(lang('Admin.pricing.page_next')) ?></a>
        </div>
    </div>
</section>

<!-- Modal Lihat Lapisan Tier -->
<div class="modal fade" id="tiersDetailModal" tabindex="-1" aria-labelledby="tiersModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content jfn-modal">
            <div class="modal-header">
                <div>
                    <h2 class="jfn-h3 modal-title" id="tiersModalTitle"><?= esc(lang('Admin.pricing.discount_modal_title')) ?></h2>
                    <div class="jfn-caption" id="tiersModalSub"><?= esc(lang('Admin.pricing.discount_modal_sub')) ?></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Admin.pricing.btn_close'), 'attr') ?>"></button>
            </div>
            <div class="modal-body">
                <div id="tiersModalEmpty" class="jfn-empty-state d-none">
                    <p class="mb-0 fw-semibold"><?= esc(lang('Admin.pricing.discount_modal_empty')) ?></p>
                </div>
                <div class="jfn-table-wrap" id="tiersModalTableWrap">
                    <table class="jfn-table">
                        <thead>
                            <tr>
                                <th><?= esc(lang('Admin.pricing.discount_tier_col_order')) ?></th>
                                <th class="jfn-num"><?= esc(lang('Admin.pricing.discount_tier_col_min')) ?></th>
                                <th class="jfn-num"><?= esc(lang('Admin.pricing.discount_tier_col_max')) ?></th>
                                <th class="jfn-num"><?= esc(lang('Admin.pricing.discount_tier_col_disc')) ?></th>
                            </tr>
                        </thead>
                        <tbody id="tiersModalBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal"><?= esc(lang('Admin.pricing.btn_close')) ?></button>
            </div>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    const I18N = <?= json_encode([
        'modal_title_tpl' => lang('Admin.pricing.discount_modal_title_prefix', ['name' => '__NAME__']),
        'modal_sub_tpl'   => lang('Admin.pricing.discount_modal_sub_count', ['count' => '__COUNT__']),
        'tier_label_tpl'  => lang('Admin.pricing.discount_tier_label', ['n' => '__N__']),
        'unlimited'       => lang('Admin.pricing.discount_tier_unlimited'),
        'confirm_continue'=> lang('Admin.pricing.btn_confirm_continue'),
        'status_updated'  => lang('Admin.pricing.discount_flash_status_updated'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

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

            title.textContent = I18N.modal_title_tpl.replace('__NAME__', btn.dataset.name || '');
            sub.textContent   = I18N.modal_sub_tpl.replace('__COUNT__', String(tiers.length));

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
                    const maxQ  = (t.max_qty === null || t.max_qty === undefined || t.max_qty === '') ? I18N.unlimited : JfnERP.formatNumber(t.max_qty, 4);
                    const disc  = JfnERP.formatNumber(t.discount_pct ?? 0, 2) + '%';
                    const lbl   = JfnERP.escapeHtml(I18N.tier_label_tpl.replace('__N__', order));
                    return `<tr>
                        <td><span class="jfn-chip jfn-chip-gold">${lbl}</span></td>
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
