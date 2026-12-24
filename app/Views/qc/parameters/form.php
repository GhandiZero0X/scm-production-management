<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $detail
 * @var array<string, string> $suggestedCodes
 * @var array<string, mixed> $old
 * @var list<string> $errors
 * @var bool $canDeactivate
 */
$units          = $units ?? [];
$mode           = $mode ?? 'create';
$detail         = $detail ?? null;
$suggestedCodes = $suggestedCodes ?? [];
$old            = $old ?? [];
$errors         = $errors ?? [];
$canDeactivate  = $canDeactivate ?? false;
$isEdit         = ($mode === 'edit' && is_array($detail));

$actionUrl = $isEdit
    ? site_url('qc/parameters/' . ($detail['id'] ?? 0))
    : site_url('qc/parameters');
$method    = $isEdit ? 'PUT' : 'POST';

$selectedStage = (string) ($old['inspection_stage'] ?? ($detail['inspection_stage'] ?? 'WO_L1'));
$defaultCode   = $suggestedCodes[$selectedStage] ?? 'QCP-L1-01';
$codeValue     = (string) ($old['code'] ?? ($detail['code'] ?? $defaultCode));
$nameValue     = (string) ($old['name'] ?? ($detail['name'] ?? ''));
$dataType      = (string) ($old['data_type'] ?? ($detail['data_type'] ?? 'BOOLEAN_STATUS'));
$minValue      = (string) ($old['min_value'] ?? ($detail['min_value'] ?? ''));
$maxValue      = (string) ($old['max_value'] ?? ($detail['max_value'] ?? ''));
$unitLabel     = (string) ($old['unit_label'] ?? ($detail['unit_label'] ?? ''));
$passLabel     = (string) ($old['pass_label'] ?? ($detail['pass_label'] ?? 'Lulus'));
$failLabel     = (string) ($old['fail_label'] ?? ($detail['fail_label'] ?? 'Tidak Lulus'));
$description   = (string) ($old['description'] ?? ($detail['description'] ?? ''));
$isMandatory   = array_key_exists('is_mandatory', $old)
    ? (bool) $old['is_mandatory']
    : ($isEdit ? ! empty($detail['is_mandatory']) : true);
$isActive      = array_key_exists('is_active', $old)
    ? (bool) $old['is_active']
    : ($isEdit ? ! empty($detail['is_active']) : true);
$lockToggleOn  = $isEdit && ! empty($detail['is_active']) && ! $canDeactivate;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('QualityLogistics.parameters.edit_title') : lang('QualityLogistics.parameters.create_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0">
            Definisikan parameter pengujian mutu, batas standar numerik atau status, serta label kelulusan untuk tahap inspeksi terkait
        </p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('qc/parameters') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> Kembali ke Daftar
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong>Periksa kembali input Anda:</strong>
            <ul class="mb-0 mt-1">
                <?php foreach ($errors as $error): ?>
                    <li><?= esc((string) $error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form id="qcParameterForm" method="post" action="<?= $actionUrl ?>" class="d-flex flex-column gap-3">
    <?= csrf_field() ?>

    <!-- Card 1: Identitas & Tahap Inspeksi -->
    <section class="jfn-info-card">
        <div class="jfn-card-header">
            <div>
                <h2 class="jfn-section-title">
                    <span class="jfn-step-num" aria-hidden="true">1</span>
                    <span>Identitas &amp; Tahap Inspeksi</span>
                </h2>
                <div class="jfn-caption">Tentukan tahap inspeksi, kode unik parameter, nama pengujian mutu, dan tipe pengukurannya</div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="qcp_stage" class="form-label jfn-label jfn-required">Tahap Inspeksi</label>
                <select id="qcp_stage" name="inspection_stage" class="form-select" required>
                    <option value="WO_L1" <?= $selectedStage === 'WO_L1' ? 'selected' : '' ?>>WO L1 - Penggorengan</option>
                    <option value="WO_L2" <?= $selectedStage === 'WO_L2' ? 'selected' : '' ?>>WO L2 - Pembumbuan</option>
                    <option value="WO_L3" <?= $selectedStage === 'WO_L3' ? 'selected' : '' ?>>WO L3 - Pengemasan</option>
                    <option value="FINAL_IR" <?= $selectedStage === 'FINAL_IR' ? 'selected' : '' ?>>QC Akhir / Final IR</option>
                </select>
            </div>

            <div class="col-md-6">
                <label for="qcp_code" class="form-label jfn-label jfn-required">Kode Parameter</label>
                <input type="text"
                       id="qcp_code"
                       name="code"
                       maxlength="30"
                       class="form-control jfn-mono fw-semibold text-uppercase"
                       value="<?= esc($codeValue) ?>"
                       placeholder="Contoh: QCP-L1-01"
                       required>
                <div class="jfn-caption mt-1">Kode unik parameter mutu (otomatis disarankan sesuai tahap saat tambah baru).</div>
            </div>

            <div class="col-md-6">
                <label for="qcp_name" class="form-label jfn-label jfn-required">Nama Parameter Mutu</label>
                <input type="text"
                       id="qcp_name"
                       name="name"
                       maxlength="120"
                       class="form-control"
                       value="<?= esc($nameValue) ?>"
                       placeholder="Contoh: Suhu Minyak Penggorengan, Kadar Air Keripik (%)"
                       required>
            </div>

            <div class="col-md-6">
                <label for="qcp_data_type" class="form-label jfn-label jfn-required">Tipe Pengujian</label>
                <select id="qcp_data_type" name="data_type" class="form-select" required>
                    <option value="BOOLEAN_STATUS" <?= $dataType === 'BOOLEAN_STATUS' ? 'selected' : '' ?>>Status Lulus / Tidak Lulus (Boolean)</option>
                    <option value="NUMERIC_MIN" <?= $dataType === 'NUMERIC_MIN' ? 'selected' : '' ?>>Batas Minimal (≥ Min)</option>
                    <option value="NUMERIC_MAX" <?= $dataType === 'NUMERIC_MAX' ? 'selected' : '' ?>>Batas Maksimal (≤ Maks)</option>
                    <option value="NUMERIC_RANGE" <?= $dataType === 'NUMERIC_RANGE' ? 'selected' : '' ?>>Rentang Numerik (Min – Maks)</option>
                </select>
            </div>
        </div>
    </section>

    <!-- Card 2: Standar Batas & Label Hasil Uji -->
    <section class="jfn-card">
        <div class="jfn-card-header">
            <div>
                <h2 class="jfn-section-title">
                    <span class="jfn-step-num" aria-hidden="true">2</span>
                    <span>Standar Batas &amp; Label Hasil Uji</span>
                </h2>
                <div class="jfn-caption">Atur ambang batas numerik (bila tipe numerik) serta label status lulus dan gagal</div>
            </div>
        </div>

        <!-- Boolean Info Box -->
        <div id="booleanInfoBox" class="jfn-alert jfn-alert-info mb-3 d-none">
            <span>Parameter bertipe <strong>Status Lulus / Tidak Lulus</strong> tidak memerlukan batas minimum, batas maksimum, maupun satuan ukur.</span>
        </div>

        <!-- Numeric Standards Row -->
        <div id="numericBoundsRow" class="row g-3 mb-3">
            <div class="col-md-4" id="minValueWrap">
                <label for="qcp_min_value" class="form-label jfn-label jfn-required">Batas Minimum</label>
                <input type="number"
                       step="0.01"
                       id="qcp_min_value"
                       name="min_value"
                       class="form-control jfn-num fw-semibold"
                       value="<?= esc($minValue) ?>"
                       placeholder="Contoh: 160.00">
                <div class="jfn-caption mt-1">Wajib untuk tipe Batas Minimal &amp; Rentang Numerik.</div>
            </div>

            <div class="col-md-4" id="maxValueWrap">
                <label for="qcp_max_value" class="form-label jfn-label jfn-required">Batas Maksimum</label>
                <input type="number"
                       step="0.01"
                       id="qcp_max_value"
                       name="max_value"
                       class="form-control jfn-num fw-semibold"
                       value="<?= esc($maxValue) ?>"
                       placeholder="Contoh: 180.00">
                <div class="jfn-caption mt-1" id="maxValueHint">Harus lebih besar atau sama dengan Batas Minimum.</div>
            </div>

            <div class="col-md-4" id="unitLabelWrap">
                <label for="qcp_unit_label" class="form-label jfn-label">Satuan Pengukuran</label>
                <select id="qcp_unit_label" name="unit_label" class="form-select">
                    <option value="">-- Pilih Satuan --</option>
                    <?php
                    $unitCodes = array_map(static fn (array $u): string => (string) ($u['code'] ?? ''), $units);
                    if ($unitLabel !== '' && ! in_array($unitLabel, $unitCodes, true)):
                    ?>
                        <option value="<?= esc($unitLabel) ?>" selected><?= esc($unitLabel) ?></option>
                    <?php endif; ?>
                    <?php foreach ($units as $u): ?>
                        <?php $uCode = (string) ($u['code'] ?? ''); $uName = (string) ($u['name'] ?? ''); ?>
                        <option value="<?= esc($uCode) ?>" <?= $unitLabel === $uCode ? 'selected' : '' ?>>
                            <?= esc($uCode) ?> — <?= esc($uName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Result Labels Row -->
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                    <label for="qcp_pass_label" class="form-label jfn-label jfn-required mb-0">Label Hasil Lulus</label>
                    <span class="jfn-chip jfn-chip-green" id="passLabelPreview"><?= esc($passLabel !== '' ? $passLabel : 'Lulus') ?></span>
                </div>
                <input type="text"
                       id="qcp_pass_label"
                       name="pass_label"
                       maxlength="40"
                       class="form-control"
                       value="<?= esc($passLabel) ?>"
                       placeholder="Contoh: Memenuhi Standar, Lulus, OK"
                       required>
            </div>

            <div class="col-md-6">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                    <label for="qcp_fail_label" class="form-label jfn-label jfn-required mb-0">Label Hasil Gagal</label>
                    <span class="jfn-chip jfn-chip-red" id="failLabelPreview"><?= esc($failLabel !== '' ? $failLabel : 'Tidak Lulus') ?></span>
                </div>
                <input type="text"
                       id="qcp_fail_label"
                       name="fail_label"
                       maxlength="40"
                       class="form-control"
                       value="<?= esc($failLabel) ?>"
                       placeholder="Contoh: Di Luar Standar, Bocor, Tidak OK"
                       required>
            </div>
        </div>

        <!-- Description -->
        <div class="mb-3">
            <label for="qcp_description" class="form-label jfn-label">Deskripsi Standar Operasional (Opsional)</label>
            <textarea id="qcp_description"
                      name="description"
                      rows="2"
                      class="form-control"
                      placeholder="Jelaskan panduan singkat pemeriksaan mutu untuk parameter ini..."><?= esc($description) ?></textarea>
        </div>

        <!-- Switches -->
        <div class="d-flex flex-column gap-2 mb-3">
            <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
                <div>
                    <div class="fw-semibold">Parameter Wajib Lulus (Gatekeeper)</div>
                    <div class="jfn-caption">Jika parameter wajib ini gagal saat inspeksi lini Work Order, sistem otomatis menetapkan Tidak Lulus dan menahan lanjut hingga cek ulang lulus</div>
                </div>
                <div class="d-inline-flex align-items-center gap-2 shrink-0">
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input"
                               type="checkbox"
                               role="switch"
                               id="qcp_is_mandatory"
                               name="is_mandatory"
                               value="1"
                               <?= $isMandatory ? 'checked' : '' ?>>
                    </div>
                    <span id="qcp_mandatory_label" class="jfn-toggle-status <?= $isMandatory ? 'is-active' : 'is-inactive' ?>">
                        <?= $isMandatory ? 'Wajib' : 'Opsional' ?>
                    </span>
                </div>
            </div>

            <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
                <div>
                    <div class="fw-semibold">Status Parameter Aktif</div>
                    <div class="jfn-caption">
                        <?= $lockToggleOn
                            ? 'Menonaktifkan parameter QC hanya dapat dilakukan oleh Admin Master Data.'
                            : 'Parameter yang sudah dipakai pada histori inspeksi tidak dapat dihapus, hanya dinonaktifkan' ?>
                    </div>
                </div>
                <div class="d-inline-flex align-items-center gap-2 shrink-0">
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input"
                               type="checkbox"
                               role="switch"
                               id="qcp_is_active"
                               name="is_active"
                               value="1"
                               <?= $isActive ? 'checked' : '' ?>
                               <?= $lockToggleOn ? 'disabled' : '' ?>>
                        <?php if ($lockToggleOn): ?>
                            <input type="hidden" name="is_active" value="1">
                        <?php endif; ?>
                    </div>
                    <span id="qcp_status_label" class="jfn-toggle-status <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                        <?= $isActive ? 'Aktif' : 'Nonaktif' ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="jfn-card-footer">
            <a href="<?= site_url('qc/parameters') ?>" class="btn-jfn-secondary">Batal</a>
            <button type="submit" class="btn-jfn-primary" id="btnSaveQcParam">
                <i class="bi bi-check2-circle"></i> Simpan Parameter QC
            </button>
        </div>
    </section>
</form>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    const form            = document.getElementById('qcParameterForm');
    const stageSelect     = document.getElementById('qcp_stage');
    const codeInput       = document.getElementById('qcp_code');
    const nameInput       = document.getElementById('qcp_name');
    const dataTypeSelect  = document.getElementById('qcp_data_type');
    const booleanInfoBox  = document.getElementById('booleanInfoBox');
    const numericRow      = document.getElementById('numericBoundsRow');
    const minWrap         = document.getElementById('minValueWrap');
    const maxWrap         = document.getElementById('maxValueWrap');
    const unitWrap        = document.getElementById('unitLabelWrap');
    const minInput        = document.getElementById('qcp_min_value');
    const maxInput        = document.getElementById('qcp_max_value');
    const unitInput       = document.getElementById('qcp_unit_label');
    const passInput       = document.getElementById('qcp_pass_label');
    const failInput       = document.getElementById('qcp_fail_label');
    const passPreview     = document.getElementById('passLabelPreview');
    const failPreview     = document.getElementById('failLabelPreview');
    const descInput       = document.getElementById('qcp_description');
    const mandatoryInput  = document.getElementById('qcp_is_mandatory');
    const mandatoryLabel  = document.getElementById('qcp_mandatory_label');
    const activeInput     = document.getElementById('qcp_is_active');
    const statusLabel     = document.getElementById('qcp_status_label');
    const saveBtn         = document.getElementById('btnSaveQcParam');

    if (!form || !dataTypeSelect) return;

    const isEdit = <?= $isEdit ? 'true' : 'false' ?>;
    const suggestedCodes = <?= json_encode($suggestedCodes, JSON_UNESCAPED_UNICODE) ?>;
    let codeManuallyEdited = isEdit;

    if (codeInput && !isEdit) {
        codeInput.addEventListener('input', () => {
            codeManuallyEdited = true;
        });
    }

    if (stageSelect && codeInput && !isEdit) {
        stageSelect.addEventListener('change', () => {
            if (!codeManuallyEdited && suggestedCodes[stageSelect.value]) {
                codeInput.value = suggestedCodes[stageSelect.value];
            }
        });
    }

    function syncDataTypeVisibility() {
        const dt = dataTypeSelect.value;
        const isBool  = dt === 'BOOLEAN_STATUS';
        const showMin = dt === 'NUMERIC_MIN' || dt === 'NUMERIC_RANGE';
        const showMax = dt === 'NUMERIC_MAX' || dt === 'NUMERIC_RANGE';

        if (booleanInfoBox) booleanInfoBox.classList.toggle('d-none', !isBool);
        if (numericRow) numericRow.classList.toggle('d-none', isBool);

        if (minWrap) minWrap.classList.toggle('d-none', !showMin);
        if (maxWrap) maxWrap.classList.toggle('d-none', !showMax);
        if (unitWrap) unitWrap.classList.toggle('d-none', isBool);

        if (minInput) {
            minInput.required = showMin;
            minInput.disabled = !showMin;
        }
        if (maxInput) {
            maxInput.required = showMax;
            maxInput.disabled = !showMax;
        }
        if (unitInput) {
            unitInput.disabled = isBool;
        }
    }

    function syncLabelPreviews() {
        if (passInput && passPreview) {
            passPreview.textContent = passInput.value.trim() || 'Lulus';
        }
        if (failInput && failPreview) {
            failPreview.textContent = failInput.value.trim() || 'Tidak Lulus';
        }
    }

    function syncSwitches() {
        if (mandatoryInput && mandatoryLabel) {
            const m = mandatoryInput.checked;
            mandatoryLabel.textContent = m ? 'Wajib' : 'Opsional';
            mandatoryLabel.className = 'jfn-toggle-status ' + (m ? 'is-active' : 'is-inactive');
        }
        if (activeInput && statusLabel) {
            const a = activeInput.checked;
            statusLabel.textContent = a ? 'Aktif' : 'Nonaktif';
            statusLabel.className = 'jfn-toggle-status ' + (a ? 'is-active' : 'is-inactive');
        }
    }

    dataTypeSelect.addEventListener('change', syncDataTypeVisibility);
    if (passInput) passInput.addEventListener('input', syncLabelPreviews);
    if (failInput) failInput.addEventListener('input', syncLabelPreviews);
    if (mandatoryInput) mandatoryInput.addEventListener('change', syncSwitches);
    if (activeInput) activeInput.addEventListener('change', syncSwitches);

    syncDataTypeVisibility();
    syncLabelPreviews();
    syncSwitches();

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (saveBtn) saveBtn.disabled = true;

        const dt = dataTypeSelect.value;
        const payload = {
            inspection_stage: stageSelect ? stageSelect.value : '',
            code: codeInput ? codeInput.value.trim().toUpperCase() : '',
            name: nameInput ? nameInput.value.trim() : '',
            data_type: dt,
            min_value: (dt === 'NUMERIC_MIN' || dt === 'NUMERIC_RANGE') && minInput ? minInput.value : null,
            max_value: (dt === 'NUMERIC_MAX' || dt === 'NUMERIC_RANGE') && maxInput ? maxInput.value : null,
            unit_label: dt !== 'BOOLEAN_STATUS' && unitInput ? unitInput.value.trim() : null,
            pass_label: passInput ? passInput.value.trim() : '',
            fail_label: failInput ? failInput.value.trim() : '',
            description: descInput ? descInput.value.trim() : '',
            is_mandatory: mandatoryInput ? (mandatoryInput.checked ? 1 : 0) : 1,
            is_active: activeInput ? (activeInput.checked ? 1 : 0) : 1,
        };

        try {
            const res = await JfnERP.apiFetch('<?= $actionUrl ?>', {
                method: '<?= $method ?>',
                domain: 'D4',
                body: payload,
                form,
            });

            JfnERP.toast(res.message || 'Parameter QC berhasil disimpan.', 'success');
            setTimeout(() => {
                window.location.href = (res.meta && res.meta.redirect_url) || '<?= site_url('qc/parameters') ?>';
            }, 400);
        } catch (_) {
            if (saveBtn) saveBtn.disabled = false;
        }
    });
})();
</script>
<?php $this->endSection(); ?>
