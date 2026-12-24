<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $actors
 * @var string $apiBaseUrl
 * @var string $exportUrl
 * @var string $exportExcelUrl
 * @var string $exportCsvUrl
 * @var string $exportPdfUrl
 * @var bool $canExportExcel
 * @var bool $canExportCsv
 * @var bool $canExportPdf
 */
$actors         = $actors ?? [];
$apiBaseUrl     = $apiBaseUrl ?? site_url('api/v1/logs/activities');
$exportExcelUrl = $exportExcelUrl ?? ($exportCsvUrl ?? ($exportUrl ?? site_url('admin/logs/export/xlsx')));
$exportPdfUrl   = $exportPdfUrl ?? site_url('admin/logs/export/pdf');
$canExportExcel = $canExportExcel ?? ($canExportCsv ?? true);
$canExportPdf   = $canExportPdf ?? true;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<?php if ($flashErr = session()->getFlashdata('error')): ?>
    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div><?= esc((string) $flashErr) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= esc(lang('Common.actions.close'), 'attr') ?>"></button>
    </div>
<?php endif; ?>
<?php if ($flashWarn = session()->getFlashdata('warning')): ?>
    <div class="alert alert-warning alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
        <i class="bi bi-exclamation-circle-fill"></i>
        <div><?= esc((string) $flashWarn) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= esc(lang('Common.actions.close'), 'attr') ?>"></button>
    </div>
<?php endif; ?>

<div class="jfn-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="jfn-h1 mb-0"><?= esc(lang('Admin.logs.title')) ?></h1>
            <span class="jfn-chip jfn-chip-gray">
                <i class="bi bi-lock me-1"></i><?= esc(lang('Admin.logs.append_only_badge')) ?>
            </span>
        </div>
        <p class="jfn-caption mt-1 mb-0">
            <?= esc(lang('Admin.logs.subtitle')) ?>
        </p>
    </div>
    <div class="jfn-page-actions">
        <button type="button" id="btnRefreshLogs" class="btn-jfn-secondary">
            <i class="bi bi-arrow-clockwise"></i> <?= esc(lang('Common.actions.refresh')) ?>
        </button>
        <?php if ($canExportExcel): ?>
            <a href="<?= esc($exportExcelUrl) ?>" id="btnExportExcel" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canExportPdf): ?>
            <a href="<?= esc($exportPdfUrl) ?>" id="btnExportPdf" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 4 KPI SUMMARY CARDS -->
<div class="row g-3">
    <div class="col-md-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--blue h-100">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.logs.kpi_total_title')) ?></div>
            <div class="jfn-kpi-value" id="kpiTotalLogs"><?= esc(lang('Admin.logs.kpi_activities_unit', ['count' => 0])) ?></div>
            <div class="jfn-kpi-caption" id="kpiTodayLogs"><?= esc(lang('Admin.logs.kpi_today', ['count' => 0])) ?></div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--green h-100">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.logs.kpi_master_title')) ?></div>
            <div class="jfn-kpi-value" id="kpiMasterLogs"><?= esc(lang('Admin.logs.kpi_activities_unit', ['count' => 0])) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Admin.logs.kpi_master_caption')) ?></div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--gold h-100">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.logs.kpi_auth_title')) ?></div>
            <div class="jfn-kpi-value" id="kpiAuthLogs"><?= esc(lang('Admin.logs.kpi_activities_unit', ['count' => 0])) ?></div>
            <div class="jfn-kpi-caption" id="kpiAuthBreakdown"><?= esc(lang('Admin.logs.kpi_auth_breakdown', ['success' => 0, 'failed' => 0])) ?></div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--red h-100">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.logs.kpi_failed_title')) ?></div>
            <div class="jfn-kpi-value" id="kpiFailedLogs"><?= esc(lang('Admin.logs.kpi_events_unit', ['count' => 0])) ?></div>
            <div><span class="jfn-chip jfn-chip-red"><?= esc(lang('Admin.logs.kpi_failed_chip')) ?></span></div>
        </div>
    </div>
</div>

<!-- CARD 1: FILTER PENCARIAN LOG -->
<div class="jfn-card">
    <form id="logFilterForm" class="d-flex flex-column gap-3">
        <div class="row g-2">
            <div class="col-md-6 col-xl-3">
                <label class="form-label jfn-label"><?= esc(lang('Admin.logs.filter_date_range')) ?></label>
                <div class="d-flex align-items-center gap-1">
                    <input type="date" id="filterStartDate" name="start_date" class="form-control form-control-sm" aria-label="<?= esc(lang('Admin.logs.aria_start_date'), 'attr') ?>">
                    <span class="text-muted small">&ndash;</span>
                    <input type="date" id="filterEndDate" name="end_date" class="form-control form-control-sm" aria-label="<?= esc(lang('Admin.logs.aria_end_date'), 'attr') ?>">
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <label for="filterDomain" class="form-label jfn-label"><?= esc(lang('Admin.logs.filter_domain')) ?></label>
                <select id="filterDomain" name="domain_code" class="form-select form-select-sm">
                    <option value=""><?= esc(lang('Admin.logs.all_domains')) ?></option>
                    <option value="D1"><?= esc(lang('Admin.logs.domain_d1')) ?></option>
                    <option value="D2"><?= esc(lang('Admin.logs.domain_d2')) ?></option>
                    <option value="D3"><?= esc(lang('Admin.logs.domain_d3')) ?></option>
                    <option value="D4"><?= esc(lang('Admin.logs.domain_d4')) ?></option>
                    <option value="SYS"><?= esc(lang('Admin.logs.domain_sys')) ?></option>
                </select>
            </div>
            <div class="col-md-6 col-xl-3">
                <label for="filterCategory" class="form-label jfn-label"><?= esc(lang('Admin.logs.filter_category')) ?></label>
                <select id="filterCategory" name="event_category" class="form-select form-select-sm">
                    <option value=""><?= esc(lang('Admin.logs.all_categories')) ?></option>
                    <option value="TRANSACTION"><?= esc(lang('Admin.logs.cat_transaction')) ?></option>
                    <option value="MASTER"><?= esc(lang('Admin.logs.cat_master')) ?></option>
                    <option value="EXPORT"><?= esc(lang('Admin.logs.cat_export')) ?></option>
                    <option value="AUTH"><?= esc(lang('Admin.logs.cat_auth')) ?></option>
                    <option value="SECURITY"><?= esc(lang('Admin.logs.cat_security')) ?></option>
                    <option value="API"><?= esc(lang('Admin.logs.cat_api')) ?></option>
                </select>
            </div>
            <div class="col-md-6 col-xl-3">
                <label for="filterStatus" class="form-label jfn-label"><?= esc(lang('Admin.logs.filter_status')) ?></label>
                <select id="filterStatus" name="status" class="form-select form-select-sm">
                    <option value=""><?= esc(lang('Common.labels.all_status')) ?></option>
                    <option value="SUCCESS"><?= esc(lang('Admin.logs.status_success')) ?></option>
                    <option value="FAILED"><?= esc(lang('Admin.logs.status_failed')) ?></option>
                </select>
            </div>
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-lg-6">
                <input type="search" id="filterQuery" name="q" class="form-control form-control-sm"
                    placeholder="<?= esc(lang('Admin.logs.filter_search_ph'), 'attr') ?>">
            </div>
            <div class="col-lg-4">
                <select id="filterUser" name="user_id" class="form-select form-select-sm" aria-label="<?= esc(lang('Admin.logs.aria_user_role'), 'attr') ?>">
                    <option value=""><?= esc(lang('Admin.logs.all_users_roles')) ?></option>
                    <?php foreach ($actors as $actor): ?>
                        <option value="<?= esc((string) $actor['id']) ?>">
                            <?= esc((string) $actor['full_name']) ?> &bull; <?= esc(ui_role_label((string) ($actor['role_code'] ?? ''), (string) $actor['role_name'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2 d-flex justify-content-lg-end gap-2">
                <button type="button" id="btnResetFilter" class="btn-jfn-ghost btn-jfn-sm"><?= esc(lang('Common.actions.reset')) ?></button>
                <button type="submit" class="btn-jfn-primary btn-jfn-sm">
                    <i class="bi bi-funnel"></i> <?= esc(lang('Common.actions.filter')) ?>
                </button>
            </div>
        </div>
    </form>
</div>

<!-- CARD 2: RIWAYAT LOG AKTIVITAS SISTEM -->
<div class="jfn-card">
    <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.logs.history_title')) ?></h2>
        <span class="jfn-caption"><?= esc(lang('Admin.logs.history_caption')) ?></span>
    </div>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th class="jfn-nowrap"><?= esc(lang('Admin.logs.col_time_short')) ?></th>
                    <th class="jfn-nowrap"><?= esc(lang('Admin.logs.col_user_role')) ?></th>
                    <th class="jfn-nowrap"><?= esc(lang('Admin.logs.col_domain')) ?></th>
                    <th class="jfn-nowrap"><?= esc(lang('Admin.logs.col_action_type')) ?></th>
                    <th class="jfn-nowrap"><?= esc(lang('Admin.logs.col_object_doc')) ?></th>
                    <th class="jfn-nowrap"><?= esc(lang('Admin.logs.col_status')) ?></th>
                    <th><?= esc(lang('Admin.logs.col_summary')) ?></th>
                    <th class="text-end jfn-nowrap"><?= esc(lang('Admin.logs.col_action')) ?></th>
                </tr>
            </thead>
            <tbody id="logTableBody">
                <tr>
                    <td colspan="8" class="jfn-empty-state"><?= esc(lang('Admin.logs.loading_api')) ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
        <span class="jfn-caption jfn-mono" id="logPaginationInfo"><?= esc(lang('Admin.logs.showing_zero')) ?></span>
        <div class="d-flex align-items-center gap-1" id="logPaginationControls"></div>
    </div>
</div>

<!-- MODAL DETAIL LOG AKTIVITAS -->
<div class="modal fade" id="logDetailModal" tabindex="-1" aria-labelledby="logDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content jfn-modal">
            <div class="modal-header border-bottom">
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2 class="jfn-h3 mb-0" id="logDetailTitle"><?= esc(lang('Admin.logs.modal_title')) ?></h2>
                        <span class="jfn-doc-pill jfn-doc-code" id="detailLogId">#LOG-0</span>
                        <span class="jfn-chip jfn-chip-green" id="detailStatusBadge"><?= esc(lang('Admin.logs.status_success')) ?></span>
                    </div>
                    <div class="jfn-caption mt-1" id="detailSubtitle">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Common.actions.close'), 'attr') ?>"></button>
            </div>

            <div class="modal-body d-flex flex-column gap-4">
                <!-- 1. Ringkasan Informasi Utama -->
                <div class="p-3 border bg-white" style="border-radius: 4px; border-color: var(--jfn-border) !important;">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_actor')) ?></div>
                            <div class="jfn-kv-value" id="detailActor">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_role')) ?></div>
                            <div class="jfn-kv-value" id="detailRole">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_module_source')) ?></div>
                            <div class="jfn-kv-value" id="detailModule">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_category_action')) ?></div>
                            <div class="jfn-kv-value" id="detailCategoryAction">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_object')) ?></div>
                            <div class="jfn-kv-value" id="detailObject">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_timestamp')) ?></div>
                            <div class="jfn-kv-value jfn-mono" id="detailTimestamp">-</div>
                        </div>
                        <div class="col-12 border-top pt-3">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_summary')) ?></div>
                            <div class="jfn-kv-value" id="detailSummary">-</div>
                        </div>
                    </div>
                </div>

                <!-- 2. Tabel Perbandingan Nilai Sebelum & Sesudah (1 Tabel Rapi, Tanpa Duplikasi) -->
                <div id="detailDiffSection" class="d-none">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <h3 class="jfn-h3 mb-0"><?= esc(lang('Admin.logs.diff_title')) ?></h3>
                        <span class="jfn-chip jfn-chip-bluegray" id="detailDiffCount"><?= esc(lang('Admin.logs.diff_count_init')) ?></span>
                    </div>
                    <div class="jfn-table-wrap">
                        <table class="jfn-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 30%;"><?= esc(lang('Admin.logs.diff_col_field')) ?></th>
                                    <th style="width: 35%;"><?= esc(lang('Admin.logs.diff_col_before')) ?></th>
                                    <th style="width: 35%;"><?= esc(lang('Admin.logs.diff_col_after')) ?></th>
                                </tr>
                            </thead>
                            <tbody id="detailDiffTableBody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- 3. Rincian Barang & Informasi Tambahan (Parsed — Tanpa JSON Mentah) -->
                <div id="detailPayloadSection" class="d-none d-flex flex-column gap-3">
                    <div id="detailPayloadTables"></div>
                    <div id="detailPayloadMetaWrap" class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius: 4px; border-color: var(--jfn-border) !important;">
                        <div class="fw-bold mb-2" style="font-size: 15px; color: var(--jfn-text-primary);"><?= esc(lang('Admin.logs.payload_meta_title')) ?></div>
                        <div class="row g-3" id="detailPayloadMeta"></div>
                        <details id="detailTechWrap" class="mt-3 pt-2 border-top d-none">
                            <summary class="fw-semibold" style="cursor: pointer; font-size: 14px; color: var(--jfn-text-secondary);"><?= esc(lang('Admin.logs.payload_tech_summary')) ?></summary>
                            <div class="mt-2 jfn-mono" id="detailTechList" style="font-size: 13px; color: var(--jfn-text-secondary); word-break: break-all;"></div>
                        </details>
                    </div>
                </div>

                <!-- 4. Informasi Akses & Perangkat -->
                <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius: 4px; border-color: var(--jfn-border) !important;">
                    <div class="fw-bold mb-2" style="font-size: 15px; color: var(--jfn-text-primary);"><?= esc(lang('Admin.logs.access_info_title')) ?></div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_ip')) ?></div>
                            <div class="jfn-kv-value jfn-mono" id="detailIpAddress">-</div>
                        </div>
                        <div class="col-md-8">
                            <div class="jfn-kv-label"><?= esc(lang('Admin.logs.kv_browser_device')) ?></div>
                            <div class="jfn-kv-value" id="detailUserAgent">-</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer justify-content-between border-top">
                <span class="jfn-caption">
                    <i class="bi bi-lock me-1"></i><?= esc(lang('Admin.logs.modal_append_note')) ?>
                </span>
                <div class="d-flex gap-2">
                    <button type="button" id="btnCopySummary" class="btn-jfn-secondary"><?= esc(lang('Admin.logs.btn_copy_summary')) ?></button>
                    <button type="button" class="btn-jfn-primary" data-bs-dismiss="modal"><?= esc(lang('Common.actions.close')) ?></button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    (function() {
        const apiBaseUrl = <?= json_encode($apiBaseUrl) ?>;
        const exportExcelBaseUrl = <?= json_encode($exportExcelUrl) ?>;
        const exportPdfBaseUrl = <?= json_encode($exportPdfUrl) ?>;
        let currentPage = 1;
        const perPage = 15;
        let currentDetailItem = null;
        const detailModalEl = document.getElementById('logDetailModal');
        const detailModal = new bootstrap.Modal(detailModalEl);

        const I18N = <?= json_encode([
            'domains' => [
                'D1'  => lang('Admin.logs.domain_d1'),
                'D2'  => lang('Admin.logs.domain_d2'),
                'D3'  => lang('Admin.logs.domain_d3'),
                'D4'  => lang('Admin.logs.domain_d4'),
                'SYS' => lang('Admin.logs.domain_sys_short'),
            ],
            'categories' => [
                'AUTH'        => lang('Admin.logs.cat_auth_detail'),
                'SECURITY'    => lang('Admin.logs.cat_security'),
                'MASTER'      => lang('Admin.logs.cat_master_detail'),
                'TRANSACTION' => lang('Admin.logs.cat_transaction'),
                'EXPORT'      => lang('Admin.logs.cat_export'),
                'API'         => lang('Admin.logs.cat_api'),
            ],
            'sources' => [
                'app'    => lang('Admin.logs.src_app'),
                'api'    => lang('Admin.logs.src_api'),
                'seeder' => lang('Admin.logs.src_seeder'),
                'system' => lang('Admin.logs.src_system'),
            ],
            'kpi_activities'   => lang('Admin.logs.kpi_activities_unit'),
            'kpi_today'        => lang('Admin.logs.kpi_today'),
            'kpi_auth_break'   => lang('Admin.logs.kpi_auth_breakdown'),
            'kpi_events'       => lang('Admin.logs.kpi_events_unit'),
            'empty_filtered'   => lang('Admin.logs.empty_filtered'),
            'status_success'   => lang('Admin.logs.status_success'),
            'status_failed'    => lang('Admin.logs.status_failed'),
            'system_actor'     => lang('Admin.logs.system_actor'),
            'btn_detail'       => lang('Common.actions.detail'),
            'showing_zero'     => lang('Admin.logs.showing_zero'),
            'showing_range'    => lang('Admin.logs.showing_range'),
            'prev_page'        => lang('Common.pagination.previous'),
            'next_page'        => lang('Common.pagination.next'),
            'err_load_api'     => lang('Admin.logs.err_load_api'),
            'err_network'      => lang('Admin.logs.err_network'),
            'err_load_detail'  => lang('Admin.logs.err_load_detail'),
            'err_date_range'   => lang('Admin.logs.err_date_range'),
            'unknown_browser'  => lang('Admin.logs.unknown_browser'),
            'diff_empty'       => lang('Admin.logs.diff_empty'),
            'diff_added'       => lang('Admin.logs.diff_added'),
            'diff_removed'     => lang('Admin.logs.diff_removed'),
            'diff_count_data'  => lang('Admin.logs.diff_count_data'),
            'payload_rows'     => lang('Admin.logs.payload_rows_badge'),
            'copied_toast'     => lang('Admin.logs.copied_toast'),
            'copy_failed_toast'=> lang('Admin.logs.copy_failed_toast'),
            'summaries' => [
                'CREATE'                => lang('Admin.logs.sum_create'),
                'UPDATE'                => lang('Admin.logs.sum_update'),
                'DEACTIVATE'            => lang('Admin.logs.sum_deactivate'),
                'APPROVE'               => lang('Admin.logs.sum_approve'),
                'POST'                  => lang('Admin.logs.sum_post'),
                'PAYMENT_PAID'          => lang('Admin.logs.sum_payment_paid'),
                'SUBMIT_WITH_GUARANTEE' => lang('Admin.logs.sum_submit_guarantee'),
                'CREDIT_LIMIT_UPDATE'   => lang('Admin.logs.sum_credit_limit_update'),
                'EXPORT'                => lang('Admin.logs.sum_export'),
                'PIN_SETUP'             => lang('Admin.logs.sum_pin_setup'),
                'LOGIN'                 => lang('Admin.logs.sum_login'),
                'ACCESS_DENIED'         => lang('Admin.logs.sum_access_denied'),
                'QC_PASS'               => lang('Admin.logs.sum_qc_pass'),
                'QC_FAIL'               => lang('Admin.logs.sum_qc_fail'),
                'RECORD_LEFTOVER'       => lang('Admin.logs.sum_record_leftover'),
                'CONFIRM_RECEIVED'      => lang('Admin.logs.sum_confirm_received'),
                'DO_CREATED'            => lang('Admin.logs.sum_do_created'),
                'DO_CONFIRMED_RECEIVED' => lang('Admin.logs.sum_do_confirmed'),
                'DO_CANCELLED'          => lang('Admin.logs.sum_do_cancelled'),
                'RELEASE'               => lang('Admin.logs.sum_release'),
                'FALLBACK'              => lang('Admin.logs.sum_fallback'),
            ],
            'fields' => [
                'batch count'      => lang('Admin.logs.field_batch_count'),
                'batch_count'      => lang('Admin.logs.field_batch_count'),
                'receipt date'     => lang('Admin.logs.field_receipt_date'),
                'receipt_date'     => lang('Admin.logs.field_receipt_date'),
                'supplier type'    => lang('Admin.logs.field_supplier_type'),
                'supplier_type'    => lang('Admin.logs.field_supplier_type'),
                'warehouse code'   => lang('Admin.logs.field_warehouse_code'),
                'warehouse_code'   => lang('Admin.logs.field_warehouse_code'),
                'receiving number' => lang('Admin.logs.field_receiving_number'),
                'receiving_number' => lang('Admin.logs.field_receiving_number'),
                'supplier doc ref' => lang('Admin.logs.field_supplier_doc_ref'),
                'supplier_doc_ref' => lang('Admin.logs.field_supplier_doc_ref'),
                'location'         => lang('Admin.logs.field_location'),
                'location_code'    => lang('Admin.logs.field_location'),
                'item_code'        => lang('Admin.logs.field_item_code'),
                'item_name'        => lang('Admin.logs.field_item_name'),
                'batch_number'     => lang('Admin.logs.field_batch_number'),
                'expired_date'     => lang('Admin.logs.field_expired_date'),
                'qty_received'     => lang('Admin.logs.field_qty_received'),
                'qty_issued'       => lang('Admin.logs.field_qty_issued'),
                'qty_picked'       => lang('Admin.logs.field_qty_picked'),
                'qty_ordered'      => lang('Admin.logs.field_qty_ordered'),
                'qty_return'       => lang('Admin.logs.field_qty_return'),
                'unit_code'        => lang('Admin.logs.field_unit_code'),
                'request_domain'   => lang('Admin.logs.field_request_domain'),
                'status'           => lang('Admin.logs.field_status'),
                'notes'            => lang('Admin.logs.field_notes'),
                'posting_date'     => lang('Admin.logs.field_posting_date'),
                'so_number'        => lang('Admin.logs.field_so_number'),
                'do_number'        => lang('Admin.logs.field_do_number'),
                'pro_number'       => lang('Admin.logs.field_pro_number'),
                'spbb_number'      => lang('Admin.logs.field_spbb_number'),
                'ir_number'        => lang('Admin.logs.field_ir_number'),
                'return_number'    => lang('Admin.logs.field_return_number'),
                'items'            => lang('Admin.logs.field_items'),
            ],
        ]) ?>;

        function tpl(str, vars) {
            let out = String(str ?? '');
            Object.entries(vars || {}).forEach(([k, v]) => {
                out = out.replaceAll(`{${k}}`, String(v ?? ''));
            });
            return out;
        }

        const DOMAIN_LABELS = I18N.domains;

        const DOMAIN_BADGE_CLASSES = {
            D1: 'jfn-chip-blue',
            D2: 'jfn-chip-amber',
            D3: 'jfn-chip-green',
            D4: 'jfn-chip-bluegray',
            SYS: 'jfn-chip-gray',
        };

        const CATEGORY_LABELS = I18N.categories;
        const SOURCE_LABELS = I18N.sources;

        function escHtml(val) {
            return String(val ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function formatDateTime(isoStr, withSeconds = false) {
            if (!isoStr) return '—';
            if (window.JfnERP && typeof window.JfnERP.formatDateTimeWib === 'function') {
                return window.JfnERP.formatDateTimeWib(isoStr, withSeconds);
            }
            const d = new Date(isoStr);
            if (Number.isNaN(d.getTime())) return String(isoStr);
            const opts = {
                timeZone: 'Asia/Jakarta',
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
            };
            if (withSeconds) opts.second = '2-digit';
            const parts = new Intl.DateTimeFormat('en-GB', opts).formatToParts(d);
            const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
            const base = `${map.day}/${map.month}/${map.year} ${map.hour === '24' ? '00' : map.hour}:${map.minute}`;
            return withSeconds ? `${base}:${map.second}` : base;
        }

        function buildSummary(item) {
            const payload = item.payload || {};
            const label = item.document_number || item.entity_label || item.entity_type;
            const actor = item.actor_username || label;
            const vars = {
                entity: item.entity_label || '',
                type: item.entity_type || '',
                label: label || '',
                actor: actor || '',
                action: item.action || '',
            };

            if (item.action === 'DO_CANCELLED') {
                return tpl(I18N.summaries.DO_CANCELLED, vars) + (payload.reason ? ' — ' + payload.reason : '');
            }
            if (payload.reason) return String(payload.reason);
            if (payload.notes) return String(payload.notes);

            if (I18N.summaries[item.action]) {
                let text = tpl(I18N.summaries[item.action], vars);
                if (item.action === 'PAYMENT_PAID' && payload.payment_reference) {
                    text += ` (Ref: ${payload.payment_reference})`;
                } else if (item.action === 'CREDIT_LIMIT_UPDATE' && payload.reason) {
                    text += ` — ${payload.reason}`;
                } else if (item.action === 'EXPORT' && payload.format) {
                    text += ` (${payload.format})`;
                }
                return text;
            }

            return tpl(I18N.summaries.FALLBACK, vars);
        }

        function getFilterParams(page = 1) {
            const params = new URLSearchParams();
            const startDate = document.getElementById('filterStartDate').value.trim();
            const endDate = document.getElementById('filterEndDate').value.trim();
            const domain = document.getElementById('filterDomain').value.trim();
            const category = document.getElementById('filterCategory').value.trim();
            const status = document.getElementById('filterStatus').value.trim();
            const q = document.getElementById('filterQuery').value.trim();
            const userId = document.getElementById('filterUser').value.trim();

            if (startDate) params.set('start_date', startDate);
            if (endDate) params.set('end_date', endDate);
            if (domain) params.set('domain_code', domain);
            if (category) params.set('event_category', category);
            if (status) params.set('status', status);
            if (q) params.set('q', q);
            if (userId) params.set('user_id', userId);
            params.set('page', String(page));
            params.set('per_page', String(perPage));
            return params;
        }

        function updateExportLink() {
            const params = getFilterParams(1);
            params.delete('page');
            params.delete('per_page');
            const qs = params.toString();
            const excelBtn = document.getElementById('btnExportExcel');
            const pdfBtn = document.getElementById('btnExportPdf');
            if (excelBtn) {
                excelBtn.href = qs ? `${exportExcelBaseUrl}?${qs}` : exportExcelBaseUrl;
            }
            if (pdfBtn) {
                pdfBtn.href = qs ? `${exportPdfBaseUrl}?${qs}` : exportPdfBaseUrl;
            }
        }

        function renderKpis(summary) {
            if (!summary) return;
            document.getElementById('kpiTotalLogs').textContent = tpl(I18N.kpi_activities, { count: summary.total_logs ?? 0 });
            document.getElementById('kpiTodayLogs').textContent = tpl(I18N.kpi_today, { count: summary.today_total ?? 0 });
            document.getElementById('kpiMasterLogs').textContent = tpl(I18N.kpi_activities, { count: summary.master_changes ?? 0 });
            document.getElementById('kpiAuthLogs').textContent = tpl(I18N.kpi_activities, { count: summary.auth_total ?? 0 });
            document.getElementById('kpiAuthBreakdown').textContent = tpl(I18N.kpi_auth_break, { success: summary.auth_success ?? 0, failed: summary.auth_failed ?? 0 });
            document.getElementById('kpiFailedLogs').textContent = tpl(I18N.kpi_events, { count: summary.failed_total ?? 0 });
        }

        function renderTable(items) {
            const tbody = document.getElementById('logTableBody');
            if (!items || items.length === 0) {
                tbody.innerHTML = `<tr><td colspan="8" class="jfn-empty-state">${escHtml(I18N.empty_filtered)}</td></tr>`;
                return;
            }

            tbody.innerHTML = items.map((item) => {
                const domainBadge = DOMAIN_BADGE_CLASSES[item.domain_code] || 'jfn-chip-gray';
                const domainLabel = DOMAIN_LABELS[item.domain_code] || item.domain_code;
                const statusHtml = item.status === 'SUCCESS'
                    ? `<span class="jfn-chip jfn-chip-green">${escHtml(I18N.status_success)}</span>`
                    : `<span class="jfn-chip jfn-chip-red">${escHtml(I18N.status_failed)}</span>`;
                const docTarget = item.document_number || item.entity_label;
                const summaryText = buildSummary(item);

                return `
                    <tr class="${item.status === 'FAILED' ? 'is-danger-row' : ''}">
                        <td class="jfn-mono jfn-nowrap small">${escHtml(formatDateTime(item.created_at))}</td>
                        <td class="jfn-nowrap">
                            <div class="fw-semibold">${escHtml(item.actor_full_name || item.actor_username || I18N.system_actor)}</div>
                            <div class="jfn-caption">${escHtml(item.role_name || item.role_code || I18N.system_actor)}</div>
                        </td>
                        <td class="jfn-nowrap"><span class="jfn-chip ${domainBadge}">${escHtml(domainLabel)}</span></td>
                        <td class="jfn-nowrap">${escHtml(item.action)}</td>
                        <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code">${escHtml(docTarget)}</span></td>
                        <td class="jfn-nowrap">${statusHtml}</td>
                        <td>${escHtml(summaryText)}</td>
                        <td class="text-end jfn-nowrap">
                            <button type="button" class="btn-jfn-secondary btn-jfn-sm js-log-detail" data-log-id="${item.id}">
                                ${escHtml(I18N.btn_detail)}
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderPagination(pagination) {
            const infoEl = document.getElementById('logPaginationInfo');
            const ctrlEl = document.getElementById('logPaginationControls');
            const total = pagination?.total ?? 0;
            const page = pagination?.page ?? 1;
            const limit = pagination?.per_page ?? perPage;
            const totalPages = Math.max(1, Math.ceil(total / limit));

            if (total === 0) {
                infoEl.textContent = I18N.showing_zero;
                ctrlEl.innerHTML = '';
                return;
            }

            const start = (page - 1) * limit + 1;
            const end = Math.min(total, page * limit);
            infoEl.textContent = tpl(I18N.showing_range, { start, end, total });

            const buttons = [];
            buttons.push(`<button type="button" class="btn-jfn-secondary btn-jfn-sm" ${page <= 1 ? 'disabled' : ''} data-page="${page - 1}">${escHtml(I18N.prev_page)}</button>`);

            const startPage = Math.max(1, page - 2);
            const endPage = Math.min(totalPages, startPage + 4);
            for (let p = startPage; p <= endPage; p++) {
                const cls = p === page ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm';
                buttons.push(`<button type="button" class="${cls}" data-page="${p}">${p}</button>`);
            }

            buttons.push(`<button type="button" class="btn-jfn-secondary btn-jfn-sm" ${page >= totalPages ? 'disabled' : ''} data-page="${page + 1}">${escHtml(I18N.next_page)}</button>`);
            ctrlEl.innerHTML = buttons.join('');
        }

        async function loadLogs(page = 1) {
            currentPage = page;
            updateExportLink();
            const params = getFilterParams(page);

            try {
                const res = await fetch(`${apiBaseUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await res.json();

                if (!res.ok || json.status !== 'success') {
                    const msg = json.message || I18N.err_load_api;
                    if (window.JfnERP?.toast) JfnERP.toast(msg, 'danger');
                    document.getElementById('logTableBody').innerHTML = `<tr><td colspan="8" class="jfn-empty-state text-danger">${escHtml(msg)}</td></tr>`;
                    return;
                }

                renderKpis(json.data.summary);
                renderTable(json.data.items);
                renderPagination(json.data.pagination);
            } catch (err) {
                document.getElementById('logTableBody').innerHTML = `<tr><td colspan="8" class="jfn-empty-state text-danger">${escHtml(I18N.err_network)}</td></tr>`;
            }
        }

        function formatUserAgent(ua) {
            if (!ua) return '—';
            let browser = I18N.unknown_browser;
            const edgeMatch = ua.match(/Edg\/([\d.]+)/);
            const chromeMatch = ua.match(/Chrome\/([\d.]+)/);
            const firefoxMatch = ua.match(/Firefox\/([\d.]+)/);
            const safariMatch = ua.match(/Version\/([\d.]+).*Safari/);

            if (edgeMatch) browser = `Edge ${edgeMatch[1].split('.')[0]}`;
            else if (chromeMatch) browser = `Chrome ${chromeMatch[1].split('.')[0]}`;
            else if (firefoxMatch) browser = `Firefox ${firefoxMatch[1].split('.')[0]}`;
            else if (safariMatch) browser = `Safari ${safariMatch[1].split('.')[0]}`;

            let os = '';
            if (ua.includes('Windows NT 10.0')) os = 'Windows 10/11';
            else if (ua.includes('Mac OS X')) os = 'macOS';
            else if (ua.includes('Linux')) os = 'Linux';
            else if (ua.includes('Android')) os = 'Android';
            else if (ua.includes('iPhone') || ua.includes('iPad')) os = 'iOS';

            return os ? `${browser} \u2022 ${os}` : browser;
        }

        const FIELD_LABELS = I18N.fields;

        const TECH_KEYS = new Set(['idempotency_key', 'request_id', 'csrf_token', 'token', 'trace_id']);

        function humanizeLabel(raw) {
            if (!raw) return '-';
            const key = String(raw).trim();
            const lower = key.toLowerCase();
            if (FIELD_LABELS[lower]) return FIELD_LABELS[lower];
            return key.replace(/[_-]+/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
        }

        function isEmptyVal(val) {
            if (val === null || val === undefined) return true;
            const s = String(val).trim();
            return s === '' || s === '-' || s === '\u2014' || s.toLowerCase() === 'null';
        }

        function formatHumanValue(val) {
            if (isEmptyVal(val)) return I18N.diff_empty;
            const s = String(val).trim();
            // ISO date YYYY-MM-DD -> DD/MM/YYYY
            const dateMatch = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (dateMatch) return `${dateMatch[3]}/${dateMatch[2]}/${dateMatch[1]}`;
            // Numeric decimal like 100.0000 -> 100
            if (/^-?\d+\.\d{2,}$/.test(s)) {
                const n = Number(s);
                if (Number.isFinite(n)) {
                    return n.toLocaleString('id-ID', { maximumFractionDigits: 4 });
                }
            }
            return s;
        }

        function renderDiffTable(changes) {
            if (!Array.isArray(changes) || changes.length === 0) return '';
            return changes.map((ch) => {
                const label = humanizeLabel(ch.label || ch.field);
                if (ch.type === 'list_diff') {
                    const beforeList = Array.isArray(ch.before) ? ch.before : [];
                    const afterList = Array.isArray(ch.after) ? ch.after : [];
                    const added = Array.isArray(ch.added) ? ch.added : [];
                    const removed = Array.isArray(ch.removed) ? ch.removed : [];
                    const bHtml = beforeList.length > 0
                        ? `<ul class="mb-0 ps-3">${beforeList.map((x) => `<li>${escHtml(x)}</li>`).join('')}</ul>`
                        : `<span class="jfn-caption">${escHtml(I18N.diff_empty)}</span>`;
                    const aHtml = afterList.length > 0
                        ? `<ul class="mb-0 ps-3">${afterList.map((x) => `<li>${escHtml(x)}</li>`).join('')}</ul>`
                        : `<span class="jfn-caption">${escHtml(I18N.diff_empty)}</span>`;
                    const deltaNotes = [];
                    if (added.length > 0) deltaNotes.push(`<div class="mt-1"><span class="jfn-chip jfn-chip-green">${escHtml(tpl(I18N.diff_added, { count: added.length }))}</span></div>`);
                    if (removed.length > 0) deltaNotes.push(`<div class="mt-1"><span class="jfn-chip jfn-chip-red">${escHtml(tpl(I18N.diff_removed, { count: removed.length }))}</span></div>`);
                    return `
                        <tr>
                            <td class="fw-bold">${escHtml(label)}${deltaNotes.join('')}</td>
                            <td style="background-color:#FEF2F2; color:#991B1B;">${bHtml}</td>
                            <td style="background-color:#DCFCE7; color:#14532D;">${aHtml}</td>
                        </tr>
                    `;
                }

                const beforeEmpty = isEmptyVal(ch.before);
                const afterEmpty = isEmptyVal(ch.after);
                const changed = Boolean(ch.changed);

                const beforeCell = beforeEmpty
                    ? `<td class="jfn-caption" style="color: var(--jfn-text-secondary);">${escHtml(I18N.diff_empty)}</td>`
                    : `<td class="jfn-mono fw-semibold" style="${changed ? 'background-color:#FEF2F2; color:#991B1B;' : ''}">${escHtml(formatHumanValue(ch.before))}</td>`;

                const afterCell = afterEmpty
                    ? `<td class="jfn-caption" style="color: var(--jfn-text-secondary);">${escHtml(I18N.diff_empty)}</td>`
                    : `<td class="jfn-mono fw-bold" style="${changed ? 'background-color:#DCFCE7; color:#14532D;' : ''}">${escHtml(formatHumanValue(ch.after))}</td>`;

                return `
                    <tr>
                        <td class="fw-bold">${escHtml(label)}</td>
                        ${beforeCell}
                        ${afterCell}
                    </tr>
                `;
            }).join('');
        }

        function renderPayloadSections(payload) {
            const section = document.getElementById('detailPayloadSection');
            const tablesEl = document.getElementById('detailPayloadTables');
            const metaWrap = document.getElementById('detailPayloadMetaWrap');
            const metaEl = document.getElementById('detailPayloadMeta');
            const techWrap = document.getElementById('detailTechWrap');
            const techList = document.getElementById('detailTechList');

            const entries = Object.entries(payload || {});
            if (entries.length === 0) {
                section.classList.add('d-none');
                return;
            }

            const tableHtmls = [];
            const metaHtmls = [];
            const techLines = [];

            entries.forEach(([k, v]) => {
                if (TECH_KEYS.has(k.toLowerCase())) {
                    techLines.push(`<div><strong>${escHtml(k)}:</strong> ${escHtml(String(v))}</div>`);
                    return;
                }

                if (Array.isArray(v) && v.length > 0 && typeof v[0] === 'object' && v[0] !== null) {
                    const colKeys = Array.from(new Set(v.flatMap((obj) => Object.keys(obj || {}))));
                    const thead = colKeys.map((ck) => {
                        const isNum = ck.toLowerCase().startsWith('qty');
                        return `<th class="${isNum ? 'jfn-num' : ''}">${escHtml(humanizeLabel(ck))}</th>`;
                    }).join('');
                    const tbody = v.map((row) => {
                        const cells = colKeys.map((ck) => {
                            const isNum = ck.toLowerCase().startsWith('qty');
                            const rawVal = row ? row[ck] : '';
                            return `<td class="${isNum ? 'jfn-num fw-bold' : 'jfn-mono'} jfn-nowrap">${escHtml(formatHumanValue(rawVal))}</td>`;
                        }).join('');
                        return `<tr>${cells}</tr>`;
                    }).join('');

                    tableHtmls.push(`
                        <div>
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <h3 class="jfn-h3 mb-0">${escHtml(humanizeLabel(k))}</h3>
                                <span class="jfn-chip jfn-chip-bluegray">${escHtml(tpl(I18N.payload_rows, { count: v.length }))}</span>
                            </div>
                            <div class="jfn-table-wrap">
                                <table class="jfn-table mb-0">
                                    <thead><tr>${thead}</tr></thead>
                                    <tbody>${tbody}</tbody>
                                </table>
                            </div>
                        </div>
                    `);
                    return;
                }

                const displayVal = typeof v === 'object' && v !== null
                    ? Object.entries(v).map(([sk, sv]) => `${humanizeLabel(sk)}: ${formatHumanValue(sv)}`).join(', ')
                    : formatHumanValue(v);

                metaHtmls.push(`
                    <div class="col-12 col-sm-6 col-md-4">
                        <div class="jfn-kv-label">${escHtml(humanizeLabel(k))}</div>
                        <div class="jfn-kv-value jfn-mono">${escHtml(displayVal)}</div>
                    </div>
                `);
            });

            tablesEl.innerHTML = tableHtmls.join('');
            metaEl.innerHTML = metaHtmls.join('');

            if (techLines.length > 0) {
                techList.innerHTML = techLines.join('');
                techWrap.classList.remove('d-none');
            } else {
                techWrap.classList.add('d-none');
            }

            if (metaHtmls.length === 0 && techLines.length === 0) {
                metaWrap.classList.add('d-none');
            } else {
                metaWrap.classList.remove('d-none');
            }

            if (tableHtmls.length > 0 || metaHtmls.length > 0 || techLines.length > 0) {
                section.classList.remove('d-none');
            } else {
                section.classList.add('d-none');
            }
        }

        async function openLogDetail(logId) {
            try {
                const res = await fetch(`${apiBaseUrl}/${logId}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await res.json();
                if (!res.ok || json.status !== 'success') {
                    if (window.JfnERP?.toast) JfnERP.toast(json.message || I18N.err_load_detail, 'danger');
                    return;
                }

                const item = json.data;
                currentDetailItem = item;
                const catLabel = CATEGORY_LABELS[item.event_category] || item.event_category;
                const domainLabel = DOMAIN_LABELS[item.domain_code] || item.domain_code;
                const sourceLabel = SOURCE_LABELS[item.source] || item.source;
                const tsFull = formatDateTime(item.created_at, true);

                document.getElementById('detailLogId').textContent = `#LOG-${item.id}`;
                const statusBadge = document.getElementById('detailStatusBadge');
                statusBadge.textContent = item.status === 'SUCCESS' ? I18N.status_success : I18N.status_failed;
                statusBadge.className = item.status === 'SUCCESS' ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';

                document.getElementById('detailSubtitle').textContent = `${catLabel} \u2022 ${item.action} \u2022 ${tsFull} WIB`;
                document.getElementById('detailActor').innerHTML = `${escHtml(item.actor_full_name || I18N.system_actor)} <span class="jfn-mono jfn-caption">${escHtml(item.actor_username || '')}</span>`;
                document.getElementById('detailRole').textContent = item.role_name || item.role_code || I18N.system_actor;
                document.getElementById('detailModule').textContent = `${domainLabel} \u2022 ${sourceLabel}`;
                document.getElementById('detailCategoryAction').textContent = `${catLabel} \u2022 ${item.action}`;
                document.getElementById('detailObject').textContent = item.document_number
                    ? `${item.document_number} (${item.entity_type})`
                    : `${item.entity_label} (${item.entity_type})`;
                document.getElementById('detailTimestamp').textContent = tsFull;
                document.getElementById('detailSummary').textContent = buildSummary(item);

                const changes = Array.isArray(item.changes) ? item.changes : [];
                const diffSection = document.getElementById('detailDiffSection');
                const diffBody = document.getElementById('detailDiffTableBody');
                const diffCount = document.getElementById('detailDiffCount');

                if (changes.length > 0) {
                    diffSection.classList.remove('d-none');
                    const changedCnt = changes.filter((c) => c.changed).length;
                    diffCount.textContent = tpl(I18N.diff_count_data, { count: changedCnt > 0 ? changedCnt : changes.length });
                    diffBody.innerHTML = renderDiffTable(changes);
                } else {
                    diffSection.classList.add('d-none');
                    diffBody.innerHTML = '';
                }

                document.getElementById('detailIpAddress').textContent = item.ip_address || '—';
                const uaEl = document.getElementById('detailUserAgent');
                uaEl.textContent = formatUserAgent(item.user_agent);
                uaEl.title = item.user_agent || '';

                renderPayloadSections(item.payload || {});

                detailModal.show();
            } catch (err) {
                if (window.JfnERP?.toast) JfnERP.toast(I18N.err_load_detail, 'danger');
            }
        }

        document.getElementById('logFilterForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const startDate = document.getElementById('filterStartDate').value.trim();
            const endDate = document.getElementById('filterEndDate').value.trim();
            if (startDate !== '' && endDate !== '' && startDate > endDate) {
                if (window.JfnERP?.toast) {
                    JfnERP.toast(I18N.err_date_range, 'danger');
                }
                return;
            }
            ['filterStartDate', 'filterEndDate', 'filterDomain', 'filterCategory', 'filterStatus', 'filterUser'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', updateExportLink);
        });
        document.getElementById('filterQuery')?.addEventListener('input', updateExportLink);

        loadLogs(1);
        });

        document.getElementById('btnResetFilter').addEventListener('click', () => {
            document.getElementById('logFilterForm').reset();
            if (window.history && typeof window.history.replaceState === 'function') {
                window.history.replaceState({}, '', window.location.pathname);
            }
            ['filterStartDate', 'filterEndDate', 'filterDomain', 'filterCategory', 'filterStatus', 'filterUser'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', updateExportLink);
        });
        document.getElementById('filterQuery')?.addEventListener('input', updateExportLink);

        loadLogs(1);
        });

        document.getElementById('btnRefreshLogs').addEventListener('click', () => loadLogs(currentPage));

        document.getElementById('logTableBody').addEventListener('click', (e) => {
            const btn = e.target.closest('.js-log-detail');
            if (btn) {
                openLogDetail(btn.getAttribute('data-log-id'));
            }
        });

        document.getElementById('logPaginationControls').addEventListener('click', (e) => {
            const btn = e.target.closest('button[data-page]');
            if (btn && !btn.disabled) {
                loadLogs(Number(btn.getAttribute('data-page')));
            }
        });

        document.getElementById('btnCopySummary').addEventListener('click', async () => {
            if (!currentDetailItem) return;
            const text = `[#LOG-${currentDetailItem.id}] ${formatDateTime(currentDetailItem.created_at, true)} | ${currentDetailItem.actor_full_name} (${currentDetailItem.actor_username}) | ${currentDetailItem.domain_code} ${currentDetailItem.action} | ${buildSummary(currentDetailItem)}`;
            try {
                await navigator.clipboard.writeText(text);
                if (window.JfnERP?.toast) JfnERP.toast(I18N.copied_toast, 'success');
            } catch (e) {
                if (window.JfnERP?.toast) JfnERP.toast(I18N.copy_failed_toast, 'warning');
            }
        });

        const urlParams = new URLSearchParams(window.location.search);
        const filterFieldMap = {
            start_date: 'filterStartDate',
            end_date: 'filterEndDate',
            domain_code: 'filterDomain',
            event_category: 'filterCategory',
            status: 'filterStatus',
            q: 'filterQuery',
            user_id: 'filterUser',
        };
        Object.entries(filterFieldMap).forEach(([paramKey, elId]) => {
            const val = urlParams.get(paramKey);
            const el = document.getElementById(elId);
            if (val !== null && val !== '' && el) {
                el.value = val;
                el.dispatchEvent(new Event('change'));
            }
        });

        ['filterStartDate', 'filterEndDate', 'filterDomain', 'filterCategory', 'filterStatus', 'filterUser'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', updateExportLink);
        });
        document.getElementById('filterQuery')?.addEventListener('input', updateExportLink);

        loadLogs(1);
    })();
</script>
<?php $this->endSection(); ?>
