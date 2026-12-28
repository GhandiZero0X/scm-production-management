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
    ? site_url('master/discount-schemes/' . ($record['id'] ?? 0))
    : site_url('master/discount-schemes');
$method    = $isEdit ? 'PUT' : 'POST';

$schemeName   = (string) old('name', (string) ($record['name'] ?? ''));
$selectedItem = old('item_id', $record['item_id'] ?? '');
$schemeMethod = strtoupper((string) old('method', (string) ($record['method'] ?? 'PROGRESIF')));
$minMarginPct = (string) old('min_margin_pct', (string) ($record['min_margin_pct'] ?? '15.00'));
$isActive     = $isEdit ? ! empty($record['is_active']) : true;

$tiers = is_array($record['tiers'] ?? null) && $record['tiers'] !== []
    ? $record['tiers']
    : [
        ['tier_order' => 1, 'min_qty' => '0', 'max_qty' => '1000', 'discount_pct' => '0.00'],
        ['tier_order' => 2, 'min_qty' => '1001', 'max_qty' => '2000', 'discount_pct' => '3.00'],
        ['tier_order' => 3, 'min_qty' => '2001', 'max_qty' => null, 'discount_pct' => '5.00'],
    ];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.pricing.discount_edit_title', ['name' => (string) $schemeName]) : lang('Admin.pricing.discount_create_title')) ?></h1>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('master/discount-schemes') ?>" class="btn-jfn-secondary">
            &larr; <?= esc(lang('Admin.pricing.back_to_list')) ?>
        </a>
    </div>
</div>

<form id="discountSchemeForm" class="d-flex flex-column gap-3">
    <?= csrf_field() ?>

    <!-- TOP CARD -->
    <section class="jfn-card">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.pricing.discount_section_header')) ?></h2>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="ds_name" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.pricing.discount_label_name')) ?></label>
                <input type="text" id="ds_name" name="name" class="form-control" maxlength="120" value="<?= esc($schemeName) ?>" required>
            </div>

            <div class="col-md-6">
                <label for="ds_item_id" class="form-label jfn-label"><?= esc(lang('Admin.pricing.discount_label_scope')) ?></label>
                <select id="ds_item_id" name="item_id" class="form-select">
                    <option value=""><?= esc(lang('Admin.pricing.discount_scope_global_form')) ?></option>
                    <?php foreach ($fgItems as $fg): ?>
                        <option value="<?= esc((string) $fg['id']) ?>" <?= (string) $fg['id'] === (string) $selectedItem ? 'selected' : '' ?>>
                            <?= esc((string) $fg['code']) ?> &mdash; <?= esc((string) $fg['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label jfn-label jfn-required"><?= esc(lang('Admin.pricing.discount_label_method')) ?></label>
                <div class="row g-2" id="methodRadioGroup">
                    <div class="col-sm-6">
                        <label class="jfn-radio-card <?= $schemeMethod === 'PROGRESIF' ? 'is-selected' : '' ?>">
                            <input type="radio" name="method" value="PROGRESIF" <?= $schemeMethod === 'PROGRESIF' ? 'checked' : '' ?>>
                            <span>
                                <strong class="d-block small"><?= esc(lang('Admin.pricing.discount_method_progresif')) ?></strong>
                                <span class="jfn-caption"><?= esc(lang('Admin.pricing.discount_method_progresif_sub')) ?></span>
                            </span>
                        </label>
                    </div>
                    <div class="col-sm-6">
                        <label class="jfn-radio-card <?= $schemeMethod === 'ALL_UNIT' ? 'is-selected' : '' ?>">
                            <input type="radio" name="method" value="ALL_UNIT" <?= $schemeMethod === 'ALL_UNIT' ? 'checked' : '' ?>>
                            <span>
                                <strong class="d-block small"><?= esc(lang('Admin.pricing.discount_method_all_unit')) ?></strong>
                                <span class="jfn-caption"><?= esc(lang('Admin.pricing.discount_method_all_unit_sub')) ?></span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <label for="ds_min_margin" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.pricing.discount_label_min_margin')) ?></label>
                <div class="jfn-input-affix-wrap">
                    <input type="number" step="0.01" min="0" max="999.99" id="ds_min_margin" name="min_margin_pct"
                           class="form-control jfn-num fw-semibold jfn-input-has-suffix" value="<?= esc($minMarginPct) ?>" required>
                    <span class="jfn-affix-right">%</span>
                </div>
            </div>

            <div class="col-md-6 d-flex flex-column justify-content-end">
                <label class="form-label jfn-label"><?= esc(lang('Admin.pricing.discount_label_status')) ?></label>
                <div class="px-3 jfn-switch-box d-flex align-items-center justify-content-between" style="min-height: 44px;">
                    <span class="jfn-caption"><?= esc(lang('Admin.pricing.discount_switch_desc')) ?></span>
                    <div class="d-inline-flex align-items-center gap-2 shrink-0">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="ds_is_active" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        </div>
                        <span id="ds_status_label" class="jfn-toggle-status <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                            <?= esc($isActive ? lang('Admin.pricing.status_active') : lang('Admin.pricing.status_inactive')) ?>
                        </span>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <div class="jfn-alert jfn-alert-info mb-0 py-2">
                    <i class="bi bi-info-circle me-1"></i>
                    <span class="small"><?= esc(lang('Admin.pricing.discount_danger_zone_info')) ?></span>
                </div>
            </div>
        </div>
    </section>

    <!-- BOTTOM CARD -->
    <section class="jfn-card">
        <div class="jfn-card-header">
            <h3 class="jfn-h3 mb-0"><?= esc(lang('Admin.pricing.discount_section_tiers')) ?></h3>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnAddTier">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.pricing.discount_add_tier_btn')) ?>
            </button>
        </div>

        <div class="jfn-table-wrap mb-3">
            <table class="jfn-table" id="tierEditorTable">
                <thead>
                    <tr>
                        <th style="width: 100px;"><?= esc(lang('Admin.pricing.discount_tier_col_order')) ?></th>
                        <th><?= esc(lang('Admin.pricing.discount_tier_col_min')) ?> <span class="text-danger">*</span></th>
                        <th><?= esc(lang('Admin.pricing.discount_tier_col_max_form')) ?></th>
                        <th style="width: 90px;"><?= esc(lang('Admin.pricing.discount_tier_col_unit')) ?></th>
                        <th style="width: 150px;"><?= esc(lang('Admin.pricing.discount_tier_col_disc')) ?> <span class="text-danger">*</span></th>
                        <th class="text-end" style="width: 76px;"><?= esc(lang('Admin.pricing.discount_col_action')) ?></th>
                    </tr>
                </thead>
                <tbody id="tierTableBody"></tbody>
            </table>
        </div>

        <p class="jfn-caption mb-3">
            <?= esc(lang('Admin.pricing.discount_tier_range_note')) ?>
        </p>

        <!-- Simulation Strip -->
        <div class="jfn-sim-strip">
            <i class="bi bi-calculator jfn-sim-strip__icon" aria-hidden="true"></i>
            <p class="mb-0" id="simResultStrip">
                <?= esc(lang('Admin.pricing.discount_sim_prefix', ['hpp' => 'Rp 7.000', 'normal' => 'Rp 10.000', 'min' => '15'])) ?>
                <strong><?= esc(lang('Admin.pricing.discount_sim_floor', ['floor' => 'Rp 8.050'])) ?></strong> &bull;
                <strong><?= esc(lang('Admin.pricing.discount_sim_max_disc', ['disc' => '19,50'])) ?></strong>.
            </p>
        </div>

        <div class="jfn-card-footer">
            <a href="<?= site_url('master/discount-schemes') ?>" class="btn-jfn-secondary"><?= esc(lang('Admin.pricing.btn_cancel')) ?></a>
            <button type="submit" class="btn-jfn-primary" id="btnSaveScheme"><?= esc(lang('Admin.pricing.discount_save_btn')) ?></button>
        </div>
    </section>
</form>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    const I18N = <?= json_encode([
        'status_active'     => lang('Admin.pricing.status_active'),
        'status_inactive'   => lang('Admin.pricing.status_inactive'),
        'tier_label_tpl'    => lang('Admin.pricing.discount_tier_label', ['n' => '__N__']),
        'unlimited'         => lang('Admin.pricing.discount_tier_unlimited'),
        'delete_aria_tpl'   => lang('Admin.pricing.discount_tier_delete_aria', ['n' => '__N__']),
        'delete_title'      => lang('Admin.pricing.discount_tier_delete_title'),
        'min_one_tier'      => lang('Admin.pricing.discount_tier_min_one'),
        'sim_prefix_tpl'    => lang('Admin.pricing.discount_sim_prefix', ['hpp' => '__HPP__', 'normal' => '__NORMAL__', 'min' => '__MIN__']),
        'sim_floor_tpl'     => lang('Admin.pricing.discount_sim_floor', ['floor' => '__FLOOR__']),
        'sim_max_disc_tpl'  => lang('Admin.pricing.discount_sim_max_disc', ['disc' => '__DISC__']),
        'saved'             => lang('Admin.pricing.discount_flash_created'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const initialTiers = <?= json_encode(array_values($tiers), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const tbody        = document.getElementById('tierTableBody');
    const addBtn       = document.getElementById('btnAddTier');
    const form         = document.getElementById('discountSchemeForm');
    const saveBtn      = document.getElementById('btnSaveScheme');
    const simStrip     = document.getElementById('simResultStrip');
    const itemSelect   = document.getElementById('ds_item_id');
    const minMarginEl  = document.getElementById('ds_min_margin');
    const activeInput  = document.getElementById('ds_is_active');
    const statusLabel  = document.getElementById('ds_status_label');

    let simTimer = null;

    function syncRadioCards(groupSelector) {
        const group = document.querySelector(groupSelector);
        if (!group) return;
        group.querySelectorAll('.jfn-radio-card').forEach((card) => {
            const radio = card.querySelector('input[type="radio"]');
            card.classList.toggle('is-selected', Boolean(radio && radio.checked));
        });
    }

    document.querySelectorAll('input[name="method"]').forEach((r) => {
        r.addEventListener('change', () => syncRadioCards('#methodRadioGroup'));
    });

    function syncStatusLabel() {
        const on = activeInput.checked;
        statusLabel.textContent = on ? I18N.status_active : I18N.status_inactive;
        statusLabel.className = 'jfn-toggle-status ' + (on ? 'is-active' : 'is-inactive');
    }

    activeInput.addEventListener('change', syncStatusLabel);
    syncStatusLabel();

    function stripTrailingZeros(val) {
        if (val === null || val === undefined || val === '') return '';
        const str = String(val);
        if (!str.includes('.')) return str;
        return str.replace(/\.?0+$/, '');
    }

    function createTierRow(tier, index) {
        const tr = document.createElement('tr');
        const tierLabel  = JfnERP.escapeHtml(I18N.tier_label_tpl.replace('__N__', String(index + 1)));
        const deleteAria = JfnERP.escapeHtml(I18N.delete_aria_tpl.replace('__N__', String(index + 1)));
        tr.innerHTML = `
            <td class="fw-semibold jfn-nowrap tier-order-cell">${tierLabel}</td>
            <td>
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm jfn-num tier-min-qty"
                       style="min-width: 110px;"
                       value="${JfnERP.escapeHtml(stripTrailingZeros(tier.min_qty ?? '0'))}" required>
            </td>
            <td>
                <input type="number" step="0.0001" min="0" class="form-control form-control-sm jfn-num tier-max-qty"
                       style="min-width: 140px;"
                       placeholder="${JfnERP.escapeHtml(I18N.unlimited)}"
                       value="${JfnERP.escapeHtml(stripTrailingZeros(tier.max_qty ?? ''))}">
            </td>
            <td class="jfn-mono jfn-nowrap">PCS</td>
            <td>
                <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm jfn-num tier-disc-pct"
                       style="min-width: 100px;"
                       value="${JfnERP.escapeHtml(tier.discount_pct ?? '0.00')}" required>
            </td>
            <td class="text-end jfn-nowrap">
                <button type="button" class="jfn-btn-icon-danger btn-remove-tier" aria-label="${deleteAria}" title="${JfnERP.escapeHtml(I18N.delete_title)}">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;
        tr.querySelector('.btn-remove-tier').addEventListener('click', () => {
            if (tbody.querySelectorAll('tr').length <= 1) {
                JfnERP.toast(I18N.min_one_tier, 'warning');
                return;
            }
            tr.remove();
            renumberTiers();
        });
        return tr;
    }

    function renumberTiers() {
        tbody.querySelectorAll('tr').forEach((tr, idx) => {
            tr.querySelector('.tier-order-cell').textContent = I18N.tier_label_tpl.replace('__N__', String(idx + 1));
            const delBtn = tr.querySelector('.btn-remove-tier');
            if (delBtn) delBtn.setAttribute('aria-label', I18N.delete_aria_tpl.replace('__N__', String(idx + 1)));
        });
    }

    function collectTiers() {
        const rows = [];
        tbody.querySelectorAll('tr').forEach((tr, idx) => {
            const minQty = tr.querySelector('.tier-min-qty').value;
            const maxRaw = tr.querySelector('.tier-max-qty').value.trim();
            const disc   = tr.querySelector('.tier-disc-pct').value;
            rows.push({
                tier_order: idx + 1,
                min_qty: minQty,
                max_qty: maxRaw === '' ? null : maxRaw,
                discount_pct: disc,
            });
        });
        return rows;
    }

    initialTiers.forEach((tier, idx) => tbody.appendChild(createTierRow(tier, idx)));

    addBtn.addEventListener('click', () => {
        const current = collectTiers();
        const last    = current[current.length - 1];
        const nextMin = last && last.max_qty !== null ? String(Number(last.max_qty) + 1) : '0';
        tbody.appendChild(createTierRow({ min_qty: nextMin, max_qty: null, discount_pct: '0.00' }, current.length));
        renumberTiers();
    });

    async function runSimulation() {
        try {
            const body = {
                min_margin_pct: minMarginEl.value || '0',
            };
            if (itemSelect.value) {
                body.item_id = itemSelect.value;
            }
            const res = await JfnERP.apiFetch('<?= site_url('master/discount-schemes/simulate') ?>', {
                method: 'POST',
                domain: 'D1',
                silentError: true,
                body: body,
            });
            const d = res.data || {};
            const hppText    = JfnERP.formatRupiah(d.hpp_per_unit);
            const normalText = JfnERP.formatRupiah(d.normal_price);
            const minPctText = JfnERP.formatNumber(d.min_margin_pct, 2);
            const floorText  = JfnERP.formatRupiah(d.floor_price);
            const maxDisc    = JfnERP.formatNumber(d.max_safe_discount_pct, 2);

            const prefixHtml = JfnERP.escapeHtml(
                I18N.sim_prefix_tpl
                    .replace('__HPP__', hppText)
                    .replace('__NORMAL__', normalText)
                    .replace('__MIN__', minPctText)
            );
            const floorHtml = JfnERP.escapeHtml(I18N.sim_floor_tpl.replace('__FLOOR__', floorText));
            const maxDiscHtml = JfnERP.escapeHtml(I18N.sim_max_disc_tpl.replace('__DISC__', maxDisc));

            simStrip.innerHTML =
                `${prefixHtml} ` +
                `<span class="fw-semibold">${floorHtml}</span> &bull; ` +
                `<span class="fw-semibold">${maxDiscHtml}</span>.`;
        } catch (_) {}
    }

    function scheduleSimulation() {
        clearTimeout(simTimer);
        simTimer = setTimeout(runSimulation, 200);
    }

    minMarginEl.addEventListener('input', scheduleSimulation);
    itemSelect.addEventListener('change', runSimulation);
    runSimulation();

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        saveBtn.disabled = true;
        try {
            const methodEl = form.querySelector('input[name="method"]:checked');
            const payload = {
                name: document.getElementById('ds_name').value,
                item_id: itemSelect.value || null,
                method: methodEl ? methodEl.value : '',
                min_margin_pct: minMarginEl.value,
                is_active: activeInput.checked ? 1 : 0,
                tiers: collectTiers(),
            };
            const res = await JfnERP.apiFetch('<?= $actionUrl ?>', {
                method: '<?= $method ?>',
                domain: 'D1',
                body: payload,
            });
            JfnERP.toast(res.message || I18N.saved, 'success');
            setTimeout(() => {
                window.location.href = (res.meta && res.meta.redirect_url) || '<?= site_url('master/discount-schemes') ?>';
            }, 400);
        } catch (_) {
            saveBtn.disabled = false;
        }
    });
})();
</script>
<?php $this->endSection(); ?>
