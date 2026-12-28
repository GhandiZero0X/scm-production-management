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
    ? site_url('master/selling-prices/' . ($record['id'] ?? 0))
    : site_url('master/selling-prices');
$method    = $isEdit ? 'PUT' : 'POST';

$selectedItemId = (string) old('item_id', (string) ($record['item_id'] ?? ($fgItems[0]['id'] ?? '')));
$marginValue    = (string) old('standard_margin_pct', (string) ($record['standard_margin_pct'] ?? '40.00'));
$effectiveDate  = (string) old('effective_date', (string) ($record['effective_date'] ?? todayWib()));
$isActive       = $isEdit ? ! empty($record['is_active']) : true;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.pricing.selling_edit_title') : lang('Admin.pricing.selling_create_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.pricing.selling_form_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('master/selling-prices') ?>" class="btn-jfn-secondary">
            &larr; <?= esc(lang('Admin.pricing.back_to_list')) ?>
        </a>
    </div>
</div>

<form id="sellingPriceForm" class="d-flex flex-column gap-3">
    <?= csrf_field() ?>

    <!-- TOP CARD -->
    <section class="jfn-card">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.pricing.selling_section_input')) ?></h2>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label for="sp_item_id" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.pricing.selling_label_item')) ?></label>
                <select id="sp_item_id" name="item_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?>>
                    <?php foreach ($fgItems as $fg): ?>
                        <option value="<?= esc((string) $fg['id']) ?>" <?= (string) $fg['id'] === $selectedItemId ? 'selected' : '' ?>>
                            <?= esc((string) $fg['code']) ?> &mdash; <?= esc((string) $fg['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="item_id" value="<?= esc($selectedItemId) ?>">
                <?php endif; ?>
            </div>

            <div class="col-md-4">
                <label for="sp_margin" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.pricing.selling_label_margin')) ?></label>
                <div class="jfn-input-affix-wrap">
                    <input type="number" step="0.01" min="0.01" max="999.99" id="sp_margin" name="standard_margin_pct"
                           class="form-control jfn-num fw-semibold jfn-input-has-suffix" value="<?= esc($marginValue) ?>" required>
                    <span class="jfn-affix-right">%</span>
                </div>
                <div class="jfn-caption mt-1" id="sp_min_margin_hint"><?= esc(lang('Admin.pricing.selling_hint_margin')) ?></div>
            </div>

            <div class="col-md-4">
                <label for="sp_effective_date" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.pricing.selling_label_effective_date')) ?></label>
                <input type="date" id="sp_effective_date" name="effective_date" class="form-control jfn-num" value="<?= esc($effectiveDate) ?>" required>
            </div>
        </div>

        <!-- Status Toggle Box -->
        <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
            <div>
                <div class="fw-semibold"><?= esc(lang('Admin.pricing.selling_switch_title')) ?></div>
                <div class="jfn-caption"><?= esc(lang('Admin.pricing.selling_switch_desc')) ?></div>
            </div>
            <div class="d-inline-flex align-items-center gap-2 shrink-0">
                <div class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="sp_is_active" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                </div>
                <span id="sp_status_label" class="jfn-toggle-status <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                    <?= esc($isActive ? lang('Admin.pricing.status_active') : lang('Admin.pricing.status_inactive')) ?>
                </span>
            </div>
        </div>
    </section>

    <!-- BOTTOM CARD -->
    <section class="jfn-card">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.pricing.selling_sim_title')) ?></h2>
        </div>

        <div class="p-3 jfn-detail-box mb-3">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="jfn-caption"><?= esc(lang('Admin.pricing.selling_sim_hpp_label')) ?></div>
                    <div class="fs-6 fw-semibold jfn-num" id="simHppText"><?= esc(lang('Admin.pricing.selling_sim_loading')) ?></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption" id="simFloorLabel"><?= esc(lang('Admin.pricing.selling_sim_floor_label')) ?></div>
                    <div class="fs-6 fw-semibold jfn-num" id="simFloorText">—</div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption" id="simNormalLabel"><?= esc(lang('Admin.pricing.selling_sim_normal_label')) ?></div>
                    <div class="fs-6 fw-semibold text-success jfn-num" id="simNormalText">—</div>
                </div>
            </div>
        </div>

        <p class="jfn-caption mb-0">
            <?= esc(lang('Admin.pricing.selling_formula_note')) ?>
        </p>

        <div class="jfn-card-footer">
            <a href="<?= site_url('master/selling-prices') ?>" class="btn-jfn-secondary"><?= esc(lang('Admin.pricing.btn_cancel')) ?></a>
            <button type="submit" class="btn-jfn-primary" id="btnSaveMargin"><?= esc(lang('Admin.pricing.selling_save_btn')) ?></button>
        </div>
    </section>
</form>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    const I18N = <?= json_encode([
        'status_active'   => lang('Admin.pricing.status_active'),
        'status_inactive' => lang('Admin.pricing.status_inactive'),
        'no_bom'          => lang('Admin.pricing.selling_no_bom'),
        'hpp_error'       => lang('Admin.pricing.selling_sim_hpp_error'),
        'floor_label'     => lang('Admin.pricing.selling_sim_floor_label'),
        'floor_min_tpl'   => lang('Admin.pricing.selling_sim_floor_min_label', ['min' => '__MIN__']),
        'hint_margin'     => lang('Admin.pricing.selling_hint_margin'),
        'hint_margin_tpl' => lang('Admin.pricing.selling_hint_margin_val', ['min' => '__MIN__']),
        'normal_pct_tpl'  => lang('Admin.pricing.selling_sim_normal_pct_label', ['pct' => '__PCT__']),
        'saved'           => lang('Admin.pricing.selling_flash_created'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const itemSelect   = document.getElementById('sp_item_id');
    const marginInput  = document.getElementById('sp_margin');
    const dateInput    = document.getElementById('sp_effective_date');
    const activeInput  = document.getElementById('sp_is_active');
    const statusLabel  = document.getElementById('sp_status_label');
    const hppEl        = document.getElementById('simHppText');
    const floorLabelEl = document.getElementById('simFloorLabel');
    const floorEl      = document.getElementById('simFloorText');
    const normalLabelEl = document.getElementById('simNormalLabel');
    const normalEl     = document.getElementById('simNormalText');
    const hintEl       = document.getElementById('sp_min_margin_hint');
    const form         = document.getElementById('sellingPriceForm');
    const saveBtn      = document.getElementById('btnSaveMargin');

    let timer = null;

    function syncStatusLabel() {
        const on = activeInput.checked;
        statusLabel.textContent = on ? I18N.status_active : I18N.status_inactive;
        statusLabel.className = 'jfn-toggle-status ' + (on ? 'is-active' : 'is-inactive');
    }

    activeInput.addEventListener('change', syncStatusLabel);
    syncStatusLabel();

    async function refreshPreview() {
        const itemId = itemSelect.value;
        const margin = marginInput.value || '0';
        if (!itemId) return;

        try {
            const url = `<?= site_url('master/selling-prices/preview') ?>?item_id=${encodeURIComponent(itemId)}&standard_margin_pct=${encodeURIComponent(margin)}`;
            const res = await JfnERP.apiFetch(url, { method: 'GET', domain: 'D1', silentError: true });
            const d   = res.data || {};
            const unit = JfnERP.escapeHtml(d.unit_code || 'PCS');

            if (d.has_active_bom && d.estimated_hpp_per_unit !== null) {
                hppEl.textContent = `${JfnERP.formatRupiah(d.estimated_hpp_per_unit)} / ${unit}`;
            } else {
                hppEl.textContent = I18N.no_bom;
            }

            if (d.min_margin_pct !== null) {
                const minFmt = JfnERP.formatNumber(d.min_margin_pct, 2);
                floorLabelEl.textContent = I18N.floor_min_tpl.replace('__MIN__', minFmt);
                hintEl.textContent = I18N.hint_margin_tpl.replace('__MIN__', minFmt);
            } else {
                floorLabelEl.textContent = I18N.floor_label;
                hintEl.textContent = I18N.hint_margin;
            }

            floorEl.textContent = d.floor_price !== null
                ? `${JfnERP.formatRupiah(d.floor_price)} / ${unit}`
                : '—';

            const marginFmt = JfnERP.formatNumber(margin, 2);
            normalLabelEl.textContent = I18N.normal_pct_tpl.replace('__PCT__', marginFmt);
            normalEl.textContent = d.normal_selling_price !== null
                ? `${JfnERP.formatRupiah(d.normal_selling_price)} / ${unit}`
                : '—';
        } catch (_) {
            hppEl.textContent = I18N.hpp_error;
        }
    }

    function schedulePreview() {
        clearTimeout(timer);
        timer = setTimeout(refreshPreview, 200);
    }

    itemSelect.addEventListener('change', refreshPreview);
    marginInput.addEventListener('input', schedulePreview);
    refreshPreview();

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        saveBtn.disabled = true;
        try {
            const payload = {
                item_id: itemSelect.value,
                standard_margin_pct: marginInput.value,
                effective_date: dateInput.value,
                is_active: activeInput.checked ? 1 : 0,
            };
            const res = await JfnERP.apiFetch('<?= $actionUrl ?>', {
                method: '<?= $method ?>',
                domain: 'D1',
                body: payload,
            });
            JfnERP.toast(res.message || I18N.saved, 'success');
            setTimeout(() => {
                window.location.href = (res.meta && res.meta.redirect_url) || '<?= site_url('master/selling-prices') ?>';
            }, 400);
        } catch (_) {
            saveBtn.disabled = false;
        }
    });
})();
</script>
<?php $this->endSection(); ?>
