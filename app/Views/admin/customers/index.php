<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $customers
 * @var array<string, string> $filters
 */
$customers        = $customers ?? [];
$filters          = $filters ?? ['q' => '', 'status' => ''];
$currentRole      = strtolower(trim((string) session()->get('role_code')));
$showCreditColumn = ($currentRole !== 'admin_master');
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Admin.customers.title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.customers.subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <?php if ($currentRole !== 'sales'): ?>
            <a href="<?= site_url('admin/export/customers') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
            </a>
        <?php endif; ?>
        <?php if (in_array($currentRole, ['manager_sales', 'manajemen'], true)): ?>
            <a href="<?= site_url('master/export/customers/pdf') . ($qs !== '' ? '?' . $qs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
            </a>
        <?php endif; ?>
        <?php if ($currentRole === 'admin_master'): ?>
            <a href="<?= site_url('admin/customers/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.customers.add_btn')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/customers') ?>" class="row g-2 mb-3">
        <div class="col-lg-8">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="<?= esc(lang('Admin.customers.search_ph'), 'attr') ?>">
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
                    <th><?= esc(lang('Admin.customers.col_code')) ?></th>
                    <th><?= esc(lang('Admin.customers.col_name')) ?></th>
                    <th><?= esc(lang('Admin.customers.col_contact')) ?></th>
                    <th><?= esc(lang('Common.labels.address')) ?></th>
                    <?php if ($showCreditColumn): ?>
                        <th class="jfn-num"><?= esc(lang('Admin.customers.col_credit_limit')) ?></th>
                    <?php endif; ?>
                    <th class="jfn-num"><?= esc(lang('Admin.customers.col_term')) ?></th>
                    <th><?= esc(lang('Common.labels.status')) ?></th>
                    <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($customers === []): ?>
                    <tr>
                        <td colspan="<?= $showCreditColumn ? 8 : 7 ?>" class="jfn-empty-state"><?= esc(lang('Admin.customers.empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($customers as $c): ?>
                        <?php $isActive = (bool) ($c['is_active'] ?? false); ?>
                        <tr>
                            <td><span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $c['code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $c['name']) ?></td>
                            <td class="jfn-mono jfn-nowrap"><?= esc((string) $c['contact_info']) ?></td>
                            <td><?= esc((string) $c['shipping_address']) ?></td>
                            <?php if ($showCreditColumn): ?>
                                <td class="jfn-num jfn-nowrap fw-semibold">Rp <?= number_format((float) ($c['credit_limit'] ?? 0), 0, ',', '.') ?></td>
                            <?php endif; ?>
                            <td class="jfn-num jfn-nowrap"><?= esc(lang('Admin.customers.days_unit', ['count' => (int) ($c['payment_term_days'] ?? 14)])) ?></td>
                            <td>
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.status.active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Common.status.inactive')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <?php if ($currentRole === 'admin_master'): ?>
                                        <a href="<?= site_url('admin/customers/' . $c['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.edit')) ?></a>
                                        <form method="post" action="<?= site_url('admin/customers/' . $c['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                            data-confirm-title="<?= esc($isActive ? lang('Common.actions.deactivate') : lang('Common.actions.activate'), 'attr') ?>"
                                            data-confirm-msg="<?= esc(lang('Common.confirm.default_message'), 'attr') ?>">
                                            <?= csrf_field() ?>
                                            <?php if ($isActive): ?>
                                                <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm"><?= esc(lang('Common.actions.deactivate')) ?></button>
                                            <?php else: ?>
                                                <button type="submit" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.activate')) ?></button>
                                            <?php endif; ?>
                                        </form>
                                    <?php elseif (in_array(strtolower(trim((string) ($roleCode ?? session('role_code') ?? ''))), ['manager_sales', 'manajemen'], true)): ?>
                                        <a href="<?= site_url('master/customers/' . $c['id'] . '/credit') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Admin.customers.credit_detail')) ?></a>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="jfn-caption mt-3"><?= esc(lang('Admin.customers.showing_count', ['count' => count($customers)])) ?></div>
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
