<?php
/**
 * Pratinjau Cetak SPBB A4 Resmi (Mode Gabungan 1 PRO & Dokumen Satuan Per SPBB — Domain D2 / UC-16)
 * Lokasi: app/Views/warehouse/spbb/show.php
 */

$mode     = $preview['mode'] ?? 'single';
$isPro    = $mode === 'pro';
$spbb     = $preview['spbb'] ?? [];
$pro      = $preview['pro'] ?? [];
$signers  = $preview['signers'] ?? ['warehouse' => 'Staf Gudang', 'production' => 'Staf Produksi', 'qc' => 'Tim QC'];
$spbbId   = (int) ($spbb['id'] ?? 0);
$proId    = (int) ($pro['pro_id'] ?? 0);

$embeddedLogoPath = defined('FCPATH') ? FCPATH . 'assets/img/logo-snack-kentang.png' : '';
$logoUrl          = ($embeddedLogoPath !== '' && is_file($embeddedLogoPath))
    ? base_url('assets/img/logo-snack-kentang.png')
    : base_url('assets/img/maskot.png');

$fmtQty = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
};

$fmtDate = static function (?string $ts, bool $withTime = false): string {
    if ($ts === null || trim($ts) === '') {
        return '-';
    }
    try {
        $dt = (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Jakarta'));

        return $dt->format($withTime ? 'd/m/Y H:i' : 'd/m/Y');
    } catch (Throwable) {
        return $ts;
    }
};

$typeBadge = static function (string $type): array {
    return match ($type) {
        'LANJUTAN' => ['jfn-chip-amber', 'LANJUTAN'],
        default    => ['jfn-chip jfn-doc-ret', 'AWAL'],
    };
};

[$spbbTypeClass, $spbbTypeLabel] = $typeBadge((string) ($spbb['spbb_type'] ?? 'AWAL'));
$proCount   = (int) ($pro['spbb_count'] ?? 1);
$minDateStr = $fmtDate($pro['min_posted_at'] ?? null);
$maxDateStr = $fmtDate($pro['max_posted_at'] ?? null);
$periodText = $minDateStr === $maxDateStr ? $minDateStr : ($minDateStr . ' - ' . $maxDateStr);

$selectorRows = $pro['spbb_selector'] ?? [];
$isProOrigin  = ! empty($isProOrigin);
$originQuery  = $isProOrigin ? '&origin=pro' : '';
if ($isPro) {
    $exportUrl = site_url("warehouse/spbb/pro/{$proId}/export/pdf");
} elseif ($isProOrigin) {
    $exportUrl = site_url("warehouse/spbb/pro/{$proId}/export/pdf?mode=per_spbb");
} else {
    $exportUrl = site_url("warehouse/spbb/{$spbbId}/export/pdf?mode=single");
}
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-spbb.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <?php if ($isPro): ?>
      <h1 class="jfn-h1"><?= esc(lang('Warehouse.spbb.show_heading', ['doc' => $pro['pro_number']])) ?></h1>
      <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.spbb.show_badge_pro', ['count' => $proCount])) ?></span>
    <?php elseif ($isProOrigin): ?>
      <h1 class="jfn-h1"><?= esc(lang('Warehouse.spbb.show_heading', ['doc' => $pro['pro_number']])) ?></h1>
      <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.spbb.show_badge_per_spbb', ['count' => $proCount])) ?></span>
    <?php else: ?>
      <h1 class="jfn-h1"><?= esc(lang('Warehouse.spbb.show_heading', ['doc' => $spbb['spbb_number']])) ?></h1>
      <span class="jfn-chip <?= esc($spbbTypeClass) ?>"><?= esc($spbbTypeLabel) ?></span>
    <?php endif; ?>
    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.spbb.show_badge_posted')) ?></span>
  </div>

  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/spbb?tab=history') ?>" class="btn-jfn-secondary">
      <?= esc(lang('Warehouse.spbb.back_btn')) ?>
    </a>
    <?php if (($roleCode ?? '') === 'warehouse'): ?>
      <a href="<?= esc($exportUrl) ?>" class="btn-jfn-primary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><polyline points="9 15 12 18 15 15"/>
        </svg>
        <span><?= esc(lang('Common.actions.export_pdf')) ?></span>
      </a>
    <?php endif; ?>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-danger jfn-no-print" role="alert">
    <span><?= esc($error) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info jfn-no-print" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<!-- 2. TOP METADATA & MODE SWITCHER CARD -->
<section class="jfn-info-card mb-3 jfn-no-print" aria-label="<?= esc(lang('Warehouse.spbb.show_preview_title'), 'attr') ?>">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pb-3 mb-3 border-bottom">
    <div class="jfn-spbb-mode-pill" role="tablist" aria-label="<?= esc(lang('Warehouse.spbb.show_preview_title'), 'attr') ?>">
      <a href="<?= site_url("warehouse/spbb/{$spbbId}?mode=pro{$originQuery}") ?>"
         role="tab"
         aria-selected="<?= $isPro ? 'true' : 'false' ?>"
         class="jfn-spbb-mode-tab <?= $isPro ? 'is-active' : '' ?>">
        <?= esc(lang('Warehouse.spbb.show_tab_pro')) ?>
      </a>
      <a href="<?= site_url("warehouse/spbb/{$spbbId}?mode=single{$originQuery}") ?>"
         role="tab"
         aria-selected="<?= ! $isPro ? 'true' : 'false' ?>"
         class="jfn-spbb-mode-tab <?= ! $isPro ? 'is-active' : '' ?>">
        <?= esc(lang('Warehouse.spbb.show_tab_single')) ?>
      </a>
    </div>

    <?php if ($isPro): ?>
      <span class="jfn-caption">
        <?= esc(lang('Warehouse.spbb.show_pro_hint')) ?>
      </span>
    <?php else: ?>
      <div class="d-flex align-items-center gap-2">
        <label for="selectSpbbDoc" class="jfn-caption fw-semibold mb-0 jfn-nowrap"><?= esc(lang('Warehouse.spbb.show_select_spbb')) ?></label>
        <select id="selectSpbbDoc" class="form-select form-select-sm jfn-mono" data-jfn-native="true" style="min-width:260px;">
          <?php foreach ($selectorRows as $sel): ?>
            <option value="<?= site_url('warehouse/spbb/' . (int) $sel['spbb_id'] . '?mode=single' . $originQuery) ?>"
                    <?= (int) $sel['spbb_id'] === $spbbId ? 'selected' : '' ?>>
              <?= esc($sel['spbb_number'] . ' • ' . $sel['spbb_type'] . ' (WO-' . $sel['wo_type'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($isPro): ?>
    <div class="row g-3">
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.col_pro_no')) ?></div>
        <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($pro['pro_number']) ?></div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.field_target_product')) ?></div>
        <div class="jfn-kv-value fw-semibold">
          <?= esc($pro['fg_code'] . ' • ' . $pro['fg_name']) ?> (<?= esc(number_format((float) $pro['pro_qty_target'], 0, ',', '.')) ?> PCS)
        </div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.show_wo_scope')) ?></div>
        <div class="jfn-kv-value fw-semibold"><?= esc($pro['wo_scope_label'] . ' (' . $proCount . ' SPBB)') ?></div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.show_issue_period')) ?></div>
        <div class="jfn-kv-value fw-semibold"><?= esc($periodText . ' • ' . $signers['warehouse']) ?></div>
      </div>
    </div>
  <?php else: ?>
    <div class="row g-3">
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.col_pro_no')) ?></div>
        <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($pro['pro_number']) ?></div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.show_wo_level')) ?></div>
        <div class="jfn-kv-value">
          <span class="jfn-mono fw-semibold"><?= esc($spbb['wo_number']) ?></span>
          <span class="jfn-caption">(<?= esc($spbb['wo_type'] . ' ' . $spbb['level_name']) ?>)</span>
        </div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <?php if ($spbb['spbb_type'] === 'LANJUTAN'): ?>
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.col_parent_spbb')) ?></div>
          <div class="jfn-kv-value">
            <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) ($spbb['parent_spbb_number'] ?? '-')) ?></span>
          </div>
        <?php else: ?>
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.field_target_product')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc($pro['fg_code'] . ' • ' . $pro['fg_name']) ?></div>
        <?php endif; ?>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.show_posted_actor')) ?></div>
        <div class="jfn-kv-value fw-semibold"><?= esc($fmtDate($spbb['posted_at'], true) . ' • ' . ($spbb['posted_by_name'] ?? '-')) ?></div>
      </div>
    </div>

    <?php if (! empty($spbb['request_notes'])): ?>
      <div class="mt-3 px-3 py-2 border" style="background-color: var(--bg-surface-alt); border-radius: 4px; font-size:14px;">
        <strong><?= esc($spbb['spbb_type'] === 'LANJUTAN' ? lang('Warehouse.spbb.show_reason_lanjutan') : lang('Warehouse.spbb.show_note_label')) ?></strong>
        <?= esc($spbb['request_notes']) ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- 3. MAIN CARD — Official A4 Paper Print Preview -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.spbb.show_preview_title'), 'attr') ?>">
  <div class="jfn-a4-stage">
    <div class="w-100 d-flex flex-wrap align-items-center justify-content-between jfn-no-print" style="max-width:920px;">
      <h2 class="jfn-h3"><?= esc(lang('Warehouse.spbb.show_preview_title')) ?></h2>
      <span class="jfn-caption">
        <?php if ($isPro): ?>
          <?= esc(lang('Warehouse.spbb.show_format_pro')) ?>
        <?php elseif ($isProOrigin): ?>
          <?= esc(lang('Warehouse.spbb.show_format_per_spbb', ['count' => $proCount])) ?>
        <?php else: ?>
          <?= esc(lang('Warehouse.spbb.show_format_single')) ?>
        <?php endif; ?>
      </span>
    </div>

    <article class="jfn-a4-paper">
      <!-- Letterhead -->
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
          <img src="<?= esc($logoUrl) ?>" alt="Logo PT Jatim Food Nusantara" width="52" height="52" style="width:52px;height:52px;object-fit:contain;flex-shrink:0;">
          <div>
            <div class="jfn-h3" style="letter-spacing:-0.01em;">PT JATIM FOOD NUSANTARA</div>
            <div class="jfn-caption" style="font-size:13px;"><?= esc(lang('Warehouse.spbb.pdf_division')) ?></div>
          </div>
        </div>

        <div class="text-end">
          <div class="jfn-h3">
            <?= esc($isPro ? lang('Warehouse.spbb.pdf_title_recap') : lang('Warehouse.spbb.pdf_title_single')) ?>
          </div>
          <div class="jfn-mono fw-semibold"><?= esc($isPro ? $pro['pro_number'] : $spbb['spbb_number']) ?></div>
          <div class="fw-semibold" style="font-size:12px;color:#B45309;">
            <?= esc($isPro ? lang('Warehouse.spbb.pdf_badge_recap') : lang('Warehouse.spbb.pdf_badge_single', ['type' => $spbbTypeLabel])) ?>
          </div>
        </div>
      </div>

      <div class="jfn-a4-divider"></div>

      <!-- 2-Column Document Summary -->
      <div class="row g-3" style="font-size:13.5px;">
        <?php if ($isPro): ?>
          <div class="col-12 col-md-6 d-flex flex-column gap-1">
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.col_pro_no')) ?>:</span> <strong class="jfn-mono"><?= esc($pro['pro_number']) ?></strong></div>
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_fg_label')) ?></span> <strong><?= esc($pro['fg_code'] . ' • ' . $pro['fg_name']) ?></strong></div>
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_target_label')) ?></span> <strong class="jfn-num"><?= esc($fmtQty($pro['pro_qty_target'])) ?> PCS</strong></div>
          </div>
          <div class="col-12 col-md-6 d-flex flex-column gap-1 text-md-end">
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_total_docs_label')) ?></span> <strong><?= esc(lang('Warehouse.spbb.pdf_total_docs_val', ['count' => $proCount])) ?></strong></div>
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_posting_period')) ?></span> <strong><?= esc($periodText) ?></strong></div>
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_origin_wh')) ?></span> <strong class="jfn-mono">WH-RM</strong></div>
          </div>
        <?php else: ?>
          <div class="col-12 col-md-6 d-flex flex-column gap-1">
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.col_pro_no')) ?>:</span> <strong class="jfn-mono"><?= esc($pro['pro_number']) ?></strong></div>
            <div>
              <span class="text-secondary"><?= esc(lang('Warehouse.spbb.col_wo_no')) ?>:</span>
              <strong class="jfn-mono"><?= esc($spbb['wo_number']) ?></strong>
              <span>(<?= esc($spbb['level_name']) ?>)</span>
            </div>
            <?php if ($spbb['spbb_type'] === 'LANJUTAN'): ?>
              <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_parent_spbb')) ?></span> <strong class="jfn-mono"><?= esc((string) ($spbb['parent_spbb_number'] ?? '-')) ?></strong></div>
            <?php else: ?>
              <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_requester')) ?></span> <strong><?= esc((string) ($spbb['requested_by_name'] ?? '-')) ?></strong></div>
            <?php endif; ?>
          </div>
          <div class="col-12 col-md-6 d-flex flex-column gap-1 text-md-end">
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_posting_date')) ?></span> <strong><?= esc($fmtDate($spbb['posted_at'], true)) ?></strong></div>
            <div>
              <span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_wh_flow')) ?></span>
              <strong class="jfn-mono">WH-RM &rarr; WH-PROD</strong>
            </div>
            <div><span class="text-secondary"><?= esc(lang('Warehouse.spbb.pdf_target_prod')) ?></span> <strong><?= esc($pro['fg_code'] . ' • ' . $pro['fg_name']) ?></strong></div>
          </div>
        <?php endif; ?>
      </div>

      <!-- 8-Column Detail Table -->
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <?php if ($isPro): ?>
              <tr>
                <th>No</th>
                <th><?= esc(lang('Warehouse.spbb.pdf_col_spbb_type')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.col_wo_level')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.col_item')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.pdf_col_batch_exp')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.pdf_col_flow_loc')) ?></th>
                <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_qty_out')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.col_unit')) ?></th>
              </tr>
            <?php else: ?>
              <tr>
                <th>No</th>
                <th><?= esc(lang('Warehouse.spbb.pdf_col_raw_material')) ?></th>
                <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.pdf_col_origin')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.pdf_col_dest')) ?></th>
                <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_qty_out')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.col_unit')) ?></th>
              </tr>
            <?php endif; ?>
          </thead>
          <tbody>
            <?php if ($isPro): ?>
              <?php foreach (($pro['consolidated_rows'] ?? []) as $idx => $crow): ?>
                <?php [$ctClass, $ctLabel] = $typeBadge((string) $crow['spbb_type']); ?>
                <tr>
                  <td class="jfn-num"><?= $idx + 1 ?></td>
                  <td>
                    <div class="jfn-mono fw-semibold jfn-nowrap"><?= esc($crow['spbb_number']) ?></div>
                    <span class="jfn-chip <?= esc($ctClass) ?> mt-1" style="font-size:12px;padding:2px 7px;">
                      <?= esc($ctLabel) ?><?= ! empty($crow['parent_spbb_number']) ? ' • ' . esc(lang('Warehouse.spbb.pdf_parent_prefix')) . ' ' . esc($crow['parent_spbb_number']) : '' ?>
                    </span>
                  </td>
                  <td>
                    <div class="fw-semibold">WO-<?= esc($crow['wo_type']) ?></div>
                    <div class="jfn-caption"><?= esc($crow['level_name']) ?></div>
                  </td>
                  <td class="fw-medium"><?= esc($crow['item_code'] . ' • ' . $crow['item_name']) ?></td>
                  <td>
                    <div class="jfn-mono jfn-nowrap"><?= esc((string) ($crow['batch_number'] ?? '-')) ?></div>
                    <?php if (! empty($crow['expired_date'])): ?>
                      <div class="jfn-caption">Exp: <?= esc($fmtDate($crow['expired_date'])) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="jfn-mono jfn-nowrap">
                    <?= esc((string) ($crow['source_location_code'] ?? '-')) ?> &rarr;
                    <?= esc((string) ($crow['dest_location_code'] ?? '-')) ?>
                  </td>
                  <td class="jfn-num fw-bold"><?= esc($fmtQty($crow['qty_issued'])) ?></td>
                  <td class="jfn-mono jfn-nowrap"><?= esc($crow['unit_code']) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <?php foreach (($spbb['items'] ?? []) as $idx => $sitem): ?>
                <tr>
                  <td class="jfn-num"><?= $idx + 1 ?></td>
                  <td class="fw-medium"><?= esc($sitem['item_code'] . ' • ' . $sitem['item_name']) ?></td>
                  <td class="jfn-mono jfn-nowrap"><?= esc((string) ($sitem['batch_number'] ?? '-')) ?></td>
                  <td class="jfn-nowrap"><?= esc($fmtDate($sitem['expired_date'] ?? null)) ?></td>
                  <td class="jfn-mono jfn-nowrap"><?= esc((string) ($sitem['source_location_code'] ?? '-')) ?></td>
                  <td class="jfn-mono jfn-nowrap">
                    <?= esc((string) ($sitem['dest_location_code'] ?? '-')) ?>
                  </td>
                  <td class="jfn-num fw-bold"><?= esc($fmtQty($sitem['qty_issued'])) ?></td>
                  <td class="jfn-mono jfn-nowrap"><?= esc($sitem['unit_code']) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Compact Notes Box -->
      <?php if ($isPro && ! empty($pro['notes'])): ?>
        <div class="px-3 py-2 rounded border" style="background-color: var(--jfn-surface-subtle); font-size:12.5px;">
          <?php foreach ($pro['notes'] as $n): ?>
            <div>
              <strong><?= esc(lang('Warehouse.spbb.pdf_notes_recap', ['type' => $n['spbb_type']])) ?> (<span class="jfn-mono"><?= esc($n['spbb_number']) ?></span>):</strong>
              <?= esc($n['notes']) ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php elseif (! $isPro && ! empty($spbb['request_notes'])): ?>
        <div class="px-3 py-2 rounded border" style="background-color: var(--jfn-surface-subtle); font-size:12.5px;">
          <strong><?= esc(lang('Warehouse.spbb.pdf_notes_issue')) ?></strong> <?= esc($spbb['request_notes']) ?>
        </div>
      <?php endif; ?>

      <!-- Signature Block -->
      <?php if ($isPro): ?>
        <?php
        $proDocsForSig = ! empty($pro['spbb_documents']) ? $pro['spbb_documents'] : ($pro['consolidated_rows'] ?? []);
        $hasProdSpbb   = false;
        $hasQcSpbb     = false;
        foreach ($proDocsForSig as $dItem) {
            if (strtoupper(trim((string) ($dItem['spbb_type'] ?? ''))) === 'WO_QC') {
                $hasQcSpbb = true;
            } else {
                $hasProdSpbb = true;
            }
        }
        if (! $hasProdSpbb && ! $hasQcSpbb) {
            $hasProdSpbb = true;
        }
        $recapSigners = [
            ['label' => lang('Warehouse.spbb.pdf_sig_wh'), 'name' => (string) ($signers['warehouse'] ?? lang('Warehouse.spbb.pdf_sig_unit_wh'))],
        ];
        if ($hasProdSpbb) {
            $recapSigners[] = ['label' => lang('Warehouse.spbb.pdf_sig_prod'), 'name' => (string) ($signers['production'] ?? lang('Warehouse.spbb.pdf_sig_unit_prod'))];
        }
        if ($hasQcSpbb) {
            $rawQcName = trim((string) ($signers['qc'] ?? ''));
            $qcDisplay = ($rawQcName === '' || strtolower($rawQcName) === 'tim qc' || strtolower($rawQcName) === 'tim quality control')
                ? lang('Warehouse.spbb.pdf_sig_unit_qc')
                : $rawQcName;
            $recapSigners[] = ['label' => lang('Warehouse.spbb.pdf_sig_qc'), 'name' => $qcDisplay];
        }
        $sigColClass = count($recapSigners) === 3 ? 'col-sm-4' : 'col-sm-6';
        ?>
        <div class="row g-4 pt-4 text-center">
          <?php foreach ($recapSigners as $sig): ?>
            <div class="col-12 <?= $sigColClass ?> d-flex flex-column align-items-center gap-5">
              <span class="text-secondary" style="font-size:13px;"><?= esc($sig['label']) ?></span>
              <div class="jfn-a4-signature-line"><?= esc($sig['name']) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="row g-4 pt-4 text-center">
          <div class="col-12 col-sm-6 d-flex flex-column align-items-center gap-5">
            <span class="text-secondary" style="font-size:13px;"><?= esc(lang('Warehouse.spbb.pdf_sig_wh')) ?></span>
            <div class="jfn-a4-signature-line"><?= esc((string) ($spbb['posted_by_name'] ?? $signers['warehouse'])) ?></div>
          </div>
          <div class="col-12 col-sm-6 d-flex flex-column align-items-center gap-5">
            <span class="text-secondary" style="font-size:13px;">
              <?= esc(lang('Warehouse.spbb.pdf_sig_prod')) ?>
            </span>
            <div class="jfn-a4-signature-line"><?= esc((string) ($spbb['requested_by_name'] ?? $signers['production'])) ?></div>
          </div>
        </div>
      <?php endif; ?>

      <!-- Print Footer -->
      <div class="border-top pt-2 jfn-caption">
        <?= esc(lang('Warehouse.spbb.pdf_printed_by')) ?> <?= esc((string) ($userName ?? $signers['warehouse'])) ?> &bull; <?= esc((string) ($preview['printed_at'] ?? '')) ?>
      </div>
    </article>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-spbb.js') ?>"></script>
<?= $this->endSection() ?>
