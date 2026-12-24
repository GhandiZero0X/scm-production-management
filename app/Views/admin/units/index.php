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
        <h1 class="jfn-h1"><?= esc(lang('Admin.units.title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.units.subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('admin/export/units') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
        </a>
        <a href="<?= site_url('admin/units/create') ?>" class="btn-jfn-primary">
            <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.units.add_btn')) ?>
        </a>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/units') ?>" class="row g-2 mb-3">
        <div class="col-lg-8">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="<?= esc(lang('Admin.units.search_ph'), 'attr') ?>">
        </div>
        <div class="col-lg-3">
            <select name="status" class="form-select">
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
                    <th><?= esc(lang('Admin.units.col_code')) ?></th>
                    <th><?= esc(lang('Admin.units.col_name')) ?></th>
                    <th><?= esc(lang('Common.labels.description')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Common.labels.item')) ?></th>
                    <th><?= esc(lang('Common.labels.status')) ?></th>
                    <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($units === []): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state"><?= esc(lang('Admin.units.empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($units as $u): ?>
                        <?php $isActive = (bool) ($u['is_active'] ?? false); ?>
                        <tr>
                            <td><span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $u['code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $u['name']) ?></td>
                            <td><?= esc((string) ($u['description'] ?? '—')) ?></td>
                            <td class="jfn-num"><?= esc(lang('Admin.units.item_count_unit', ['count' => (int) ($u['item_count'] ?? 0)])) ?></td>
                            <td>
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.status.active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Common.status.inactive')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= site_url('admin/units/' . $u['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.edit')) ?></a>
                                    <form method="post" action="<?= site_url('admin/units/' . $u['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                        data-confirm-title="<?= esc($isActive ? lang('Common.actions.deactivate') : lang('Common.actions.activate'), 'attr') ?>"
                                        data-confirm-msg="<?= esc(lang('Common.confirm.default_message'), 'attr') ?>">
                                        <?= csrf_field() ?>
                                        <?php if ($isActive): ?>
                                            <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm"><?= esc(lang('Common.actions.deactivate')) ?></button>
                                        <?php else: ?>
                                            <button type="submit" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.activate')) ?></button>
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
    <div class="jfn-caption mt-3"><?= esc(lang('Admin.units.showing_count', ['count' => count($units)])) ?></div>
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
                confirmText: <?= json_encode(lang('Admin.common.confirm_continue')) ?>,
                variant: 'danger'
            });
            if (ok) form.submit();
        });
    });
</script>
<?php $this->endSection(); ?>
