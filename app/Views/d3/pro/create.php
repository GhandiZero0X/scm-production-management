<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$selectedType = strtoupper((string) ($old['pro_type'] ?? 'TUNGGAL'));
if (! in_array($selectedType, ['TUNGGAL', 'KONSOLIDASI', 'TAMBAHAN_RETUR'], true)) {
    $selectedType = 'TUNGGAL';
}
$preselectedSoItemId = (int) ($preselectedSoItemId ?? 0);
$preselectedReturnId = (int) ($preselectedReturnId ?? 0);
$preselectedSo = null;
foreach ($openOrders as $openOrder) {
    if ((int) $openOrder['sales_order_item_id'] === $preselectedSoItemId) {
        $preselectedSo = $openOrder;
        break;
    }
}
$preselectedReturn = null;
foreach ($returns as $retItem) {
    if ((int) ($retItem['sales_return_id'] ?? 0) === $preselectedReturnId) {
        $preselectedReturn = $retItem;
        break;
    }
}
if (empty($old['pro_type']) && $preselectedReturn !== null) {
    $selectedType = 'TAMBAHAN_RETUR';
}
$selectedFgId = (int) ($old['item_fg_id'] ?? ($preselectedReturn['item_fg_id'] ?? ($preselectedSo['item_fg_id'] ?? 0)));
$selectedBomId = (int) ($old['bom_header_id'] ?? 0);
$bomExceptionReason = (string) ($old['bom_exception_reason'] ?? '');
$bomOptionsJson = json_encode(array_map(static fn (array $bom): array => [
    'id' => (int) $bom['id'],
    'item_fg_id' => (int) $bom['item_fg_id'],
    'version' => (int) $bom['version'],
    'status' => (string) ($bom['status'] ?? ''),
    'status_label' => (string) ($bom['status_label'] ?? ''),
], $bomOptions ?? []), JSON_HEX_TAG | JSON_HEX_AMP);
$oldAllocations = [];
foreach ((is_array($old['allocations'] ?? null) ? $old['allocations'] : []) as $allocation) {
    if (is_array($allocation)) {
        $oldAllocations[(int) ($allocation['sales_order_item_id'] ?? 0)] = $allocation;
    }
}
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/orders') ?>"><?= esc(lang('Common.actions.back')) ?></a>
    <h1 class="jfn-h1"><?= esc(lang('Production.pro.create_title')) ?></h1>
  </div>
</div>

<?php if ($preselectedSo !== null): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>SO terpilih:</strong> <?= esc($preselectedSo['so_number']) ?> (<?= esc($preselectedSo['customer_name']) ?>)<?php if (! empty($preselectedSo['created_at'])): ?> &bull; Dibuat <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($preselectedSo['created_at'])) ?><?php endif; ?> &bull; Produk dan target sudah diisi.</span>
  </div>
<?php elseif ($preselectedReturn !== null): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>Retur terpilih:</strong> <?= esc($preselectedReturn['return_number']) ?> (<?= esc($preselectedReturn['customer_name']) ?>)<?php if (! empty($preselectedReturn['created_at'])): ?> &bull; Dibuat <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($preselectedReturn['created_at'])) ?><?php endif; ?><?php if (! empty($preselectedReturn['approved_at'])): ?> &bull; Disetujui <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($preselectedReturn['approved_at'])) ?><?php endif; ?> &bull; Produk dan target sudah diisi.</span>
  </div>
<?php endif; ?>

<?php if (! empty($errors)): ?>
  <?= view('d3/partials/ui/error_summary', ['errors' => $errors]) ?>
<?php endif; ?>

<?php if ($activeBoms === []): ?>
  <div class="jfn-alert jfn-alert-warning mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Belum ada BOM aktif.</strong> Aktifkan BOM dulu sebelum membuat PRO.</span>
    <?php if ($canViewBom ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/bom') ?>">Lihat BOM</a><?php endif; ?>
  </div>
<?php endif; ?>

<form method="post" action="<?= site_url('production/orders') ?>" id="createProForm" class="js-confirm-form" data-d3-validate data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit data-confirm-title="Buat PRO?" data-confirm-msg="PRO dan 3 WO (L1, L2, L3) akan dibuat. Bahan belum diminta ke gudang sampai SPBB dirilis." data-confirm-ok="Ya, Buat" data-confirm-variant="primary">
  <?= csrf_field() ?>
  <input type="hidden" name="pro_type" id="proTypeInput" value="<?= esc($selectedType) ?>">

  <?php // SO terpilih tetap bisa memilih Tunggal atau Konsolidasi selama
        // FG sama. Hanya retur yang tipenya tetap Tambahan Retur.
        $isFocusedCreate = $preselectedReturn !== null && $old === []; ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">1. Tipe PRO dan Produk Jadi</h2>
      <?php if ($isFocusedCreate): ?>
        <button type="button" class="btn-jfn-ghost btn-jfn-sm" id="btnToggleProType">Ubah Tipe PRO</button>
      <?php endif; ?>
    </div>
    <div class="pro-type-grid mb-3 <?= $isFocusedCreate ? 'd-none' : '' ?>" id="proTypeGrid">
      <label class="pro-type-card <?= $selectedType === 'TUNGGAL' ? 'is-selected' : '' ?>" data-type-card="TUNGGAL">
        <div class="fw-bold">PRO Tunggal</div>
        <div class="jfn-caption">Untuk 1 SO.</div>
      </label>
      <label class="pro-type-card <?= $selectedType === 'KONSOLIDASI' ? 'is-selected' : '' ?>" data-type-card="KONSOLIDASI">
        <div class="fw-bold">PRO Konsolidasi</div>
        <div class="jfn-caption">Gabungkan 2 SO atau lebih dengan produk yang sama.</div>
      </label>
      <label class="pro-type-card <?= $selectedType === 'TAMBAHAN_RETUR' ? 'is-selected' : '' ?>" data-type-card="TAMBAHAN_RETUR">
        <div class="fw-bold">PRO Tambahan (Retur)</div>
        <div class="jfn-caption">Pengganti untuk 1 retur.</div>
      </label>
    </div>

    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label jfn-label" for="item_fg_id">Produk Jadi <span class="jfn-required">*</span></label>
        <select class="form-select" id="item_fg_id" name="item_fg_id" required>
          <option value="">Pilih produk</option>
          <?php if ($selectedFgId > 0 && ! in_array($selectedFgId, array_map(static fn (array $bom): int => (int) $bom['item_fg_id'], $activeBoms), true)): ?><option value="<?= $selectedFgId ?>" data-bom="" selected>Produk terpilih #<?= $selectedFgId ?> (BOM aktif tidak ada)</option><?php endif; ?>
          <?php foreach ($activeBoms as $bom): ?>
            <option value="<?= esc((string) $bom['item_fg_id']) ?>"
              data-bom="v<?= esc((string) $bom['version']) ?>"
              <?= $selectedFgId === (int) $bom['item_fg_id'] ? 'selected' : '' ?>>
              <?= esc($bom['item_code'] . ' - ' . $bom['item_name'] . ' (BOM v' . $bom['version'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6 d-flex align-items-end">
        <div class="jfn-alert jfn-alert-info w-100 mb-0">
          <span>Total target: <strong id="totalTargetLabel">0 pcs</strong></span>
        </div>
      </div>
    </div>

    <div class="row g-3 mt-1">
      <div class="col-md-6">
        <div id="bomVersionSingle" class="jfn-caption" data-bom-version-single>Pilih produk dulu untuk melihat versi BOM.</div>
        <div id="bomVersionField" class="d-none">
          <label class="form-label jfn-label" for="bom_header_id">Versi BOM</label>
          <select class="form-select" id="bom_header_id" name="bom_header_id" data-selected-bom="<?= esc((string) $selectedBomId, 'attr') ?>"></select>
          <div class="jfn-caption mt-1">Versi aktif terpilih otomatis. Versi nonaktif hanya untuk PRO ini.</div>
        </div>
      </div>
      <div class="col-md-6">
        <div id="bomExceptionBox" class="d-none">
          <div class="jfn-alert jfn-alert-warning mb-2">
            <span id="bomExceptionWarning">Versi nonaktif ini hanya untuk PRO ini. BOM utama tidak berubah.</span>
          </div>
          <label class="form-label jfn-label" for="bom_exception_reason">Alasan memakai versi nonaktif <span class="jfn-required">*</span></label>
          <input class="form-control" id="bom_exception_reason" name="bom_exception_reason" type="text" maxlength="500" value="<?= esc($bomExceptionReason, 'attr') ?>" placeholder="Contoh: pelanggan meminta resep versi lama">
        </div>
      </div>
    </div>
    <script type="application/json" id="bomOptionsData"><?= $bomOptionsJson ?></script>
  </section>

  <!-- Pilih SO -->
  <section class="jfn-card mb-3" id="soSection">
    <div class="jfn-card-header">
      <h2 class="jfn-h3" id="soSectionTitle">2. Pilih SO</h2>
      <span class="jfn-caption" id="soSectionHint">Pilih 1 SO.<?= count($openOrders) >= 100 ? ' | Menampilkan 100 SO terbaru' : '' ?></span>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table" id="soTable">
        <thead>
          <tr>
            <th scope="col">Pilih</th>
            <th scope="col">No. SO</th>
            <th scope="col">Dibuat</th>
            <th scope="col">Pelanggan</th>
            <th scope="col">Produk Jadi</th>
            <th scope="col">Status SO</th>
            <th scope="col" class="jfn-num">Sisa (PCS)</th>
            <th scope="col" class="so-prio-col">Prioritas</th>
            <th scope="col" class="jfn-num">Qty Alokasi (PCS)</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($openOrders === []): ?>
          <tr><td colspan="9" class="text-center jfn-caption py-3">Belum ada SO yang siap dibuatkan PRO.</td></tr>
        <?php endif; ?>
        <?php foreach ($openOrders as $idx => $so): ?>
          <?php
          $oldAllocation = $oldAllocations[(int) $so['sales_order_item_id']] ?? null;
          $soCreated = ! empty($so['created_at']) ? \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($so['created_at']) : formatDisplayWib(! empty($so['so_date']) ? (string) $so['so_date'] : null, 'd/m/Y', '-');
          ?>
          <tr data-fg-id="<?= esc((string) $so['item_fg_id']) ?>" data-so-item-id="<?= esc((string) $so['sales_order_item_id']) ?>">
            <td>
              <input type="checkbox" class="form-check-input so-check" data-row-idx="<?= $idx ?>" <?= ($oldAllocation !== null && empty($oldAllocation['sales_return_id'])) || ($old === [] && $preselectedSoItemId === (int) $so['sales_order_item_id']) ? 'checked' : '' ?>>
              <input type="hidden" class="so-id" value="<?= esc((string) $so['sales_order_id']) ?>">
              <input type="hidden" class="so-item-id" value="<?= esc((string) $so['sales_order_item_id']) ?>">
            </td>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc($so['so_number']) ?></span></td>
            <td class="jfn-nowrap"><?= esc($soCreated) ?></td>
            <td><?= esc($so['customer_name']) ?></td>
            <td><strong><?= esc($so['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($so['item_name']) ?></span></td>
            <td><span class="jfn-chip jfn-chip-green"><?= esc(match ((string) $so['status']) { 'Approved' => 'Disetujui', 'Partially Delivered' => 'Sebagian Terkirim', default => (string) $so['status'] }) ?></span></td>
            <td class="jfn-num"><?= esc(number_format((float) $so['qty_unallocated_base'], 0, ',', '.')) ?> pcs<?php if (! empty($so['unit_code']) && strtoupper((string) $so['unit_code']) !== 'PCS'): ?><br><span class="jfn-caption">sisa <?= esc(number_format((float) ($so['qty_remaining'] ?? 0), 0, ',', '.')) ?> <?= esc($so['unit_code']) ?></span><?php endif; ?></td>
            <td class="so-prio-col d3-col-90"><input type="number" class="form-control form-control-sm so-prio" min="1" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) ($oldAllocation['priority_order'] ?? ($idx + 1)), 'attr') ?>" disabled></td>
            <td class="d3-col-140"><input type="number" class="form-control form-control-sm text-end so-qty" min="1" step="1" inputmode="numeric" data-jfn-int="1" data-qty-remaining="<?= esc((string) (int) floor((float) $so['qty_unallocated_base']), 'attr') ?>" max="<?= esc((string) (int) floor((float) $so['qty_unallocated_base'])) ?>" value="<?= esc((string) ($oldAllocation['qty_allocated'] ?? (int) floor((float) $so['qty_unallocated_base'])), 'attr') ?>" disabled></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Pilih retur -->
  <section class="jfn-card mb-3 d-none" id="returnSection">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">2. Pilih Retur</h2>
      <?php if (count($returns) >= 50): ?><span class="jfn-caption">Menampilkan 50 retur pertama.</span><?php endif; ?>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table" id="retTable">
        <thead>
          <tr>
            <th scope="col">Pilih</th>
            <th scope="col">No. Retur</th>
            <th scope="col">Dibuat</th>
            <th scope="col">Disetujui</th>
            <th scope="col">No. SO</th>
            <th scope="col">Pelanggan</th>
            <th scope="col">Produk Jadi</th>
            <th scope="col" class="jfn-num">Qty Retur (PCS)</th>
            <th scope="col" class="jfn-num">Target PRO (PCS)</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($returns === []): ?>
          <tr><td colspan="9" class="text-center jfn-caption">Belum ada retur yang siap dibuatkan PRO.</td></tr>
        <?php endif; ?>
        <?php foreach ($returns as $idx => $ret): ?>
          <?php $oldAllocation = $oldAllocations[(int) $ret['sales_order_item_id']] ?? null; $isOldReturn = ($oldAllocation !== null && (int) ($oldAllocation['sales_return_id'] ?? 0) === (int) $ret['sales_return_id']) || ($old === [] && $preselectedReturnId === (int) $ret['sales_return_id']); ?>
          <tr data-fg-id="<?= esc((string) $ret['item_fg_id']) ?>">
            <td>
              <input type="radio" name="ret_pick" class="form-check-input ret-check" data-row-idx="<?= $idx ?>" <?= $isOldReturn ? 'checked' : '' ?>>
              <input type="hidden" class="ret-id" value="<?= esc((string) $ret['sales_return_id']) ?>">
              <input type="hidden" class="ret-so-id" value="<?= esc((string) $ret['sales_order_id']) ?>">
              <input type="hidden" class="ret-so-item-id" value="<?= esc((string) $ret['sales_order_item_id']) ?>">
            </td>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc($ret['return_number']) ?></span></td>
            <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($ret['created_at'] ?? null)) ?></td>
            <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($ret['approved_at'] ?? null)) ?></td>
            <td><?= esc($ret['so_number']) ?></td>
            <td><?= esc($ret['customer_name']) ?></td>
            <td><strong><?= esc($ret['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($ret['item_name']) ?></span></td>
            <td class="jfn-num"><?= esc(number_format((float) $ret['qty_returned_base'], 0, ',', '.')) ?> pcs</td>
            <?php
            $defaultRetQty = max(1, (int) floor((float) $ret['qty_returned_base']));
            $oldRetQty = ($oldAllocation !== null && (int) ($oldAllocation['sales_return_id'] ?? 0) === (int) $ret['sales_return_id'])
                ? ($oldAllocation['qty_allocated'] ?? $defaultRetQty)
                : $defaultRetQty;
            ?>
            <td class="d3-col-140"><input type="number" class="form-control form-control-sm text-end ret-qty" min="1" max="99999999" step="1" inputmode="numeric" data-jfn-int="1" data-qty-remaining="<?= esc((string) $defaultRetQty, 'attr') ?>" value="<?= esc((string) $oldRetQty, 'attr') ?>" disabled></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <div id="allocHiddenContainer"></div>

  <section class="jfn-card mb-3" aria-labelledby="proPresaveTitle">
    <div class="jfn-card-header"><h2 class="jfn-h3" id="proPresaveTitle">Ringkasan</h2></div>
    <div class="d3-presave-summary" id="proPresaveSummary" aria-live="polite">
      <dl>
        <div><dt>Tipe PRO</dt><dd data-presave="type">-</dd></div>
        <div><dt>Produk Jadi</dt><dd data-presave="product">-</dd></div>
        <div><dt>Versi BOM</dt><dd data-presave="version">-</dd></div>
        <div><dt>Dokumen Terpilih</dt><dd data-presave="docs">Belum dipilih</dd></div>
        <div><dt>Total Target</dt><dd data-presave="target">0 pcs</dd></div>
      </dl>
      <p class="d3-presave-warning" data-presave="warning" hidden></p>
    </div>
  </section>

  <div class="d3-action-bar">
    <div class="d3-action-bar__group">
      <a class="btn-jfn-secondary" href="<?= site_url('production/orders') ?>">Batal</a>
      <button type="submit" class="btn-jfn-primary" data-d3-submit-label="Menyimpan...">Simpan PRO</button>
    </div>
  </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-pro-create.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
