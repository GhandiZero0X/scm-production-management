<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $record
 * @var list<array<string, mixed>> $fgItems
 */
$mode    = $mode ?? 'create';
$record  = $record ?? null;
$fgItems = $fgItems ?? [];
$isEdit  = ($mode === 'edit' && is_array($record));

$actionUrl = $isEdit
    ? site_url('master/reject-prices/' . ($record['id'] ?? 0))
    : site_url('master/reject-prices');
$method    = $isEdit ? 'PUT' : 'POST';

$selectedItemId = (string) old('item_id', (string) ($record['item_id'] ?? ($fgItems[0]['id'] ?? '')));
$rejectPrice    = (string) old('reject_price', (string) ($record['reject_price'] ?? '3500.00'));
$isActive       = $isEdit ? ! empty($record['is_active']) : true;
$defaultUnit    = 'PCS';
foreach ($fgItems as $fg) {
    if ((string) $fg['id'] === $selectedItemId) {
        $defaultUnit = (string) ($fg['unit_code'] ?? 'PCS');
        break;
    }
}
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.pricing.reject_edit_title') : lang('Admin.pricing.reject_create_title')) ?></h1>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('master/reject-prices') ?>" class="btn-jfn-secondary">
            &larr; <?= esc(lang('Admin.pricing.back_to_list')) ?>
        </a>
    </div>
</div>

<form id="rejectPriceForm" class="jfn-card d-flex flex-column gap-3">
    <?= csrf_field() ?>

    <div class="row g-3">
        <div class="col-md-6">
            <label for="rp_item_id" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.pricing.reject_label_item')) ?></label>
            <select id="rp_item_id" name="item_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?>>
                <?php foreach ($fgItems as $fg): ?>
                    <option value="<?= esc((string) $fg['id']) ?>"
                            data-unit-code="<?= esc((string) ($fg['unit_code'] ?? 'PCS')) ?>"
                            <?= (string) $fg['id'] === $selectedItemId ? 'selected' : '' ?>>
                        <?= esc((string) $fg['code']) ?> &mdash; <?= esc((string) $fg['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($isEdit): ?>
                <input type="hidden" name="item_id" value="<?= esc($selectedItemId) ?>">
            <?php endif; ?>
        </div>

        <div class="col-md-6">
            <label for="rp_price" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.pricing.reject_label_price')) ?></label>
            <div class="jfn-input-affix-wrap">
                <span class="jfn-affix-left">Rp</span>
                <input type="number" step="0.01" min="0.01" id="rp_price" name="reject_price"
                       class="form-control jfn-num fw-semibold jfn-input-has-prefix" value="<?= esc($rejectPrice) ?>" required>
            </div>
            <div class="jfn-caption mt-1" id="rp_unit_hint">
                <?= esc(lang('Admin.pricing.reject_unit_hint', ['unit' => $defaultUnit])) ?>
            </div>
        </div>
    </div>

    <!-- Status Toggle Row -->
    <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
        <div>
            <div class="fw-semibold"><?= esc(lang('Admin.pricing.reject_switch_title')) ?></div>
            <div class="jfn-caption"><?= esc(lang('Admin.pricing.reject_switch_desc')) ?></div>
        </div>
        <div class="d-inline-flex align-items-center gap-2 shrink-0">
            <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" role="switch" id="rp_is_active" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
            </div>
            <span id="rp_status_label" class="jfn-toggle-status <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                <?= esc($isActive ? lang('Admin.pricing.status_active') : lang('Admin.pricing.status_inactive')) ?>
            </span>
        </div>
    </div>

    <p class="jfn-caption mb-0">
        <?= esc(lang('Admin.pricing.reject_conversion_note')) ?>
    </p>

    <div class="jfn-card-footer mt-0">
        <a href="<?= site_url('master/reject-prices') ?>" class="btn-jfn-secondary"><?= esc(lang('Admin.pricing.btn_cancel')) ?></a>
        <button type="submit" class="btn-jfn-primary" id="btnSaveReject"><?= esc(lang('Admin.pricing.reject_save_btn')) ?></button>
    </div>
</form>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    const I18N = <?= json_encode([
        'status_active'   => lang('Admin.pricing.status_active'),
        'status_inactive' => lang('Admin.pricing.status_inactive'),
        'unit_hint_tpl'   => lang('Admin.pricing.reject_unit_hint', ['unit' => '__UNIT__']),
        'saved'           => lang('Admin.pricing.reject_flash_created'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const form        = document.getElementById('rejectPriceForm');
    const itemSelect  = document.getElementById('rp_item_id');
    const priceInput  = document.getElementById('rp_price');
    const activeInput = document.getElementById('rp_is_active');
    const statusLabel = document.getElementById('rp_status_label');
    const unitHint    = document.getElementById('rp_unit_hint');
    const saveBtn     = document.getElementById('btnSaveReject');

    function syncStatusLabel() {
        const on = activeInput.checked;
        statusLabel.textContent = on ? I18N.status_active : I18N.status_inactive;
        statusLabel.className = 'jfn-toggle-status ' + (on ? 'is-active' : 'is-inactive');
    }

    function syncUnitHint() {
        const opt  = itemSelect.options[itemSelect.selectedIndex];
        const unit = (opt && opt.dataset.unitCode) ? opt.dataset.unitCode : 'PCS';
        unitHint.textContent = I18N.unit_hint_tpl.replace('__UNIT__', unit);
    }

    activeInput.addEventListener('change', syncStatusLabel);
    itemSelect.addEventListener('change', syncUnitHint);
    syncStatusLabel();

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        saveBtn.disabled = true;
        try {
            const payload = {
                item_id: itemSelect.value,
                reject_price: priceInput.value,
                is_active: activeInput.checked ? 1 : 0,
            };
            const res = await JfnERP.apiFetch('<?= $actionUrl ?>', {
                method: '<?= $method ?>',
                domain: 'D1',
                body: payload,
            });
            JfnERP.toast(res.message || I18N.saved, 'success');
            setTimeout(() => {
                window.location.href = (res.meta && res.meta.redirect_url) || '<?= site_url('master/reject-prices') ?>';
            }, 400);
        } catch (_) {
            saveBtn.disabled = false;
        }
    });
})();
</script>
<?php $this->endSection(); ?>
