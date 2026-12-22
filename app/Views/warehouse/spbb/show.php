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
        'WO_QC'    => ['jfn-chip-bluegray', 'WO-QC'],
        default    => ['jfn-chip jfn-doc-ret', 'AWAL'],
    };
};

[$spbbTypeClass, $spbbTypeLabel] = $typeBadge((string) ($spbb['spbb_type'] ?? 'AWAL'));
$proCount   = (int) ($pro['spbb_count'] ?? 1);
$minDateStr = $fmtDate($pro['min_posted_at'] ?? null);
$maxDateStr = $fmtDate($pro['max_posted_at'] ?? null);
$periodText = $minDateStr === $maxDateStr ? $minDateStr : ($minDateStr . ' – ' . $maxDateStr);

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
      <h1 class="jfn-h1">Pratinjau Cetak SPBB &mdash; <?= esc($pro['pro_number']) ?></h1>
      <span class="jfn-chip jfn-chip-amber">Gabungan <?= $proCount ?> SPBB (Semua WO)</span>
    <?php elseif ($isProOrigin): ?>
      <h1 class="jfn-h1">Pratinjau Cetak SPBB &mdash; <?= esc($pro['pro_number']) ?></h1>
      <span class="jfn-chip jfn-chip-amber"><?= $proCount ?> Lembar Satuan (Per SPBB)</span>
    <?php else: ?>
      <h1 class="jfn-h1">Pratinjau Cetak SPBB &mdash; <?= esc($spbb['spbb_number']) ?></h1>
      <span class="jfn-chip <?= esc($spbbTypeClass) ?>"><?= esc($spbbTypeLabel) ?></span>
    <?php endif; ?>
    <span class="jfn-chip jfn-chip-green">Posted / Selesai</span>
  </div>

  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/spbb?tab=history') ?>" class="btn-jfn-secondary">
      &larr; Kembali
    </a>
    <?php if (($roleCode ?? '') === 'warehouse'): ?>
      <a href="<?= esc($exportUrl) ?>" class="btn-jfn-primary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><polyline points="9 15 12 18 15 15"/>
        </svg>
        <span>Export PDF</span>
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
<section class="jfn-info-card mb-3 jfn-no-print" aria-label="Mode Cetak & Metadata SPBB">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pb-3 mb-3 border-bottom">
    <div class="jfn-spbb-mode-pill" role="tablist" aria-label="Mode Pratinjau Cetak SPBB">
      <a href="<?= site_url("warehouse/spbb/{$spbbId}?mode=pro{$originQuery}") ?>"
         role="tab"
         aria-selected="<?= $isPro ? 'true' : 'false' ?>"
         class="jfn-spbb-mode-tab <?= $isPro ? 'is-active' : '' ?>">
        Rekap Gabungan 1 PRO (Semua WO)
      </a>
      <a href="<?= site_url("warehouse/spbb/{$spbbId}?mode=single{$originQuery}") ?>"
         role="tab"
         aria-selected="<?= ! $isPro ? 'true' : 'false' ?>"
         class="jfn-spbb-mode-tab <?= ! $isPro ? 'is-active' : '' ?>">
        Dokumen Satuan (Per SPBB)
      </a>
    </div>

    <?php if ($isPro): ?>
      <span class="jfn-caption">
        Seluruh pengeluaran bahan baku pada PRO ini digabung dalam 1 lembar tanda tangan.
      </span>
    <?php else: ?>
      <div class="d-flex align-items-center gap-2">
        <label for="selectSpbbDoc" class="jfn-caption fw-semibold mb-0 jfn-nowrap">Pilih SPBB:</label>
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
        <div class="jfn-kv-label">No. PRO</div>
        <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($pro['pro_number']) ?></div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label">Produk Target</div>
        <div class="jfn-kv-value fw-semibold">
          <?= esc($pro['fg_code'] . ' • ' . $pro['fg_name']) ?> (<?= esc(number_format((float) $pro['pro_qty_target'], 0, ',', '.')) ?> PCS)
        </div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label">Cakupan WO</div>
        <div class="jfn-kv-value fw-semibold"><?= esc($pro['wo_scope_label'] . ' (' . $proCount . ' SPBB)') ?></div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label">Periode Pengeluaran</div>
        <div class="jfn-kv-value fw-semibold"><?= esc($periodText . ' • ' . $signers['warehouse']) ?></div>
      </div>
    </div>
  <?php else: ?>
    <div class="row g-3">
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label">No. PRO</div>
        <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($pro['pro_number']) ?></div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label">No. WO &amp; Level</div>
        <div class="jfn-kv-value">
          <span class="jfn-mono fw-semibold"><?= esc($spbb['wo_number']) ?></span>
          <span class="jfn-caption">(<?= esc($spbb['wo_type'] . ' ' . $spbb['level_name']) ?>)</span>
        </div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <?php if ($spbb['spbb_type'] === 'LANJUTAN'): ?>
          <div class="jfn-kv-label">SPBB Induk</div>
          <div class="jfn-kv-value">
            <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) ($spbb['parent_spbb_number'] ?? '-')) ?></span>
          </div>
        <?php else: ?>
          <div class="jfn-kv-label">Produk Target</div>
          <div class="jfn-kv-value fw-semibold"><?= esc($pro['fg_code'] . ' • ' . $pro['fg_name']) ?></div>
        <?php endif; ?>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label">Waktu Posting &amp; Petugas</div>
        <div class="jfn-kv-value fw-semibold"><?= esc($fmtDate($spbb['posted_at'], true) . ' • ' . ($spbb['posted_by_name'] ?? '-')) ?></div>
      </div>
    </div>

    <?php if (! empty($spbb['request_notes'])): ?>
      <div class="mt-3 px-3 py-2 border" style="background-color: #F8FAFC; border-radius: 4px; font-size:14px;">
        <strong><?= $spbb['spbb_type'] === 'LANJUTAN' ? 'Alasan SPBB Lanjutan:' : 'Catatan:' ?></strong>
        <?= esc($spbb['request_notes']) ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- 3. MAIN CARD — Official A4 Paper Print Preview -->
<section class="jfn-card" aria-label="Pratinjau Cetak PDF">
  <div class="jfn-a4-stage">
    <div class="w-100 d-flex flex-wrap align-items-center justify-content-between jfn-no-print" style="max-width:920px;">
      <h2 class="jfn-h3">Pratinjau Cetak PDF</h2>
      <span class="jfn-caption">
        <?php if ($isPro): ?>
          Format Resmi A4 Portrait &bull; Rekap 1 PRO
        <?php elseif ($isProOrigin): ?>
          Format Resmi A4 Portrait &bull; Export PDF mengunduh <?= $proCount ?> SPBB terpisah per lembar
        <?php else: ?>
          Format Resmi A4 Portrait &bull; Dokumen Satuan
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
            <div class="jfn-caption" style="font-size:13px;">Divisi Gudang &amp; Inventaris</div>
          </div>
        </div>

        <div class="text-end">
          <div class="jfn-h3">
            <?= $isPro ? 'REKAP SURAT PENGELUARAN BAHAN BAKU' : 'SURAT PENGELUARAN BAHAN BAKU' ?>
          </div>
          <div class="jfn-mono fw-semibold"><?= esc($isPro ? $pro['pro_number'] : $spbb['spbb_number']) ?></div>
          <div class="fw-semibold" style="font-size:12px;color:#B45309;">
            <?= $isPro ? 'GABUNGAN SEMUA LEVEL WO' : ('TIPE: ' . esc($spbbTypeLabel)) ?>
          </div>
        </div>
      </div>

      <div class="jfn-a4-divider"></div>

      <!-- 2-Column Document Summary -->
      <div class="row g-3" style="font-size:13.5px;">
        <?php if ($isPro): ?>
          <div class="col-12 col-md-6 d-flex flex-column gap-1">
            <div><span class="text-secondary">No. PRO:</span> <strong class="jfn-mono"><?= esc($pro['pro_number']) ?></strong></div>
            <div><span class="text-secondary">Produk Jadi:</span> <strong><?= esc($pro['fg_code'] . ' • ' . $pro['fg_name']) ?></strong></div>
            <div><span class="text-secondary">Target Produksi:</span> <strong class="jfn-num"><?= esc($fmtQty($pro['pro_qty_target'])) ?> PCS</strong></div>
          </div>
          <div class="col-12 col-md-6 d-flex flex-column gap-1 text-md-end">
            <div><span class="text-secondary">Total Dokumen SPBB:</span> <strong><?= $proCount ?> Dokumen</strong></div>
            <div><span class="text-secondary">Periode Posting:</span> <strong><?= esc($periodText) ?></strong></div>
            <div><span class="text-secondary">Gudang Asal:</span> <strong class="jfn-mono">WH-RM</strong></div>
          </div>
        <?php else: ?>
          <div class="col-12 col-md-6 d-flex flex-column gap-1">
            <div><span class="text-secondary">No. PRO:</span> <strong class="jfn-mono"><?= esc($pro['pro_number']) ?></strong></div>
            <div>
              <span class="text-secondary">No. WO:</span>
              <strong class="jfn-mono"><?= esc($spbb['wo_number']) ?></strong>
              <span>(<?= esc($spbb['level_name']) ?>)</span>
            </div>
            <?php if ($spbb['spbb_type'] === 'LANJUTAN'): ?>
              <div><span class="text-secondary">SPBB Induk:</span> <strong class="jfn-mono"><?= esc((string) ($spbb['parent_spbb_number'] ?? '-')) ?></strong></div>
            <?php else: ?>
              <div><span class="text-secondary">Pemohon:</span> <strong><?= esc((string) ($spbb['requested_by_name'] ?? '-')) ?></strong></div>
            <?php endif; ?>
          </div>
          <div class="col-12 col-md-6 d-flex flex-column gap-1 text-md-end">
            <div><span class="text-secondary">Tanggal Posting:</span> <strong><?= esc($fmtDate($spbb['posted_at'], true)) ?></strong></div>
            <div>
              <span class="text-secondary">Alur Gudang:</span>
              <strong class="jfn-mono"><?= $spbb['spbb_type'] === 'WO_QC' ? 'WH-RM → Tim QC' : 'WH-RM → WH-PROD' ?></strong>
            </div>
            <div><span class="text-secondary">Produk Target:</span> <strong><?= esc($pro['fg_code'] . ' • ' . $pro['fg_name']) ?></strong></div>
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
                <th>No. SPBB &amp; Tipe</th>
                <th>Level WO</th>
                <th>Bahan / Item</th>
                <th>Batch/Lot &amp; Exp</th>
                <th>Alur &amp; Lokasi</th>
                <th class="jfn-num">Qty Keluar</th>
                <th>Satuan</th>
              </tr>
            <?php else: ?>
              <tr>
                <th>No</th>
                <th>Bahan Baku</th>
                <th>Batch/Lot</th>
                <th>Tgl Kedaluwarsa</th>
                <th>Asal (WH-RM)</th>
                <th><?= $spbb['spbb_type'] === 'WO_QC' ? 'Tujuan' : 'Tujuan (WH-PROD)' ?></th>
                <th class="jfn-num">Qty Keluar</th>
                <th>Satuan</th>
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
                      <?= esc($ctLabel) ?><?= ! empty($crow['parent_spbb_number']) ? ' • Induk: ' . esc($crow['parent_spbb_number']) : '' ?>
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
                    <?= $crow['spbb_type'] === 'WO_QC' ? 'Tim QC' : esc((string) ($crow['dest_location_code'] ?? '-')) ?>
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
                    <?= $spbb['spbb_type'] === 'WO_QC' ? 'Tim QC' : esc((string) ($sitem['dest_location_code'] ?? '-')) ?>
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
              <strong>Catatan <?= esc($n['spbb_type']) ?> (<span class="jfn-mono"><?= esc($n['spbb_number']) ?></span>):</strong>
              <?= esc($n['notes']) ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php elseif (! $isPro && ! empty($spbb['request_notes'])): ?>
        <div class="px-3 py-2 rounded border" style="background-color: var(--jfn-surface-subtle); font-size:12.5px;">
          <strong>Catatan Pengeluaran:</strong> <?= esc($spbb['request_notes']) ?>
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
            ['label' => 'Diserahkan Oleh (Gudang)', 'name' => (string) ($signers['warehouse'] ?? 'Staf Gudang')],
        ];
        if ($hasProdSpbb) {
            $recapSigners[] = ['label' => 'Diterima Oleh (Produksi)', 'name' => (string) ($signers['production'] ?? 'Staf Produksi')];
        }
        if ($hasQcSpbb) {
            $rawQcName = trim((string) ($signers['qc'] ?? ''));
            $qcDisplay = ($rawQcName === '' || strtolower($rawQcName) === 'tim qc' || strtolower($rawQcName) === 'tim quality control')
                ? 'Tim Quality Control'
                : $rawQcName;
            $recapSigners[] = ['label' => 'Diterima Oleh (Tim QC)', 'name' => $qcDisplay];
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
            <span class="text-secondary" style="font-size:13px;">Diserahkan Oleh (Gudang)</span>
            <div class="jfn-a4-signature-line"><?= esc((string) ($spbb['posted_by_name'] ?? $signers['warehouse'])) ?></div>
          </div>
          <div class="col-12 col-sm-6 d-flex flex-column align-items-center gap-5">
            <span class="text-secondary" style="font-size:13px;">
              <?= $spbb['spbb_type'] === 'WO_QC' ? 'Diterima Oleh (Tim QC)' : 'Diterima Oleh (Produksi)' ?>
            </span>
            <div class="jfn-a4-signature-line"><?= esc((string) ($spbb['requested_by_name'] ?? ($spbb['spbb_type'] === 'WO_QC' ? $signers['qc'] : $signers['production']))) ?></div>
          </div>
        </div>
      <?php endif; ?>

      <!-- Print Footer -->
      <div class="border-top pt-2 jfn-caption">
        Dicetak oleh: <?= esc((string) ($userName ?? $signers['warehouse'])) ?> &bull; <?= esc((string) ($preview['printed_at'] ?? '')) ?>
      </div>
    </article>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-spbb.js') ?>"></script>
<?= $this->endSection() ?>
