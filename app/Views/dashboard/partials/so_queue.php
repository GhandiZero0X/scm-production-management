<?php
$openSos = is_array($openSos ?? null) ? $openSos : [];
$soLimit = \App\Modules\D3\Services\D3DashboardService::normalizeSoLimit($soLimit ?? 5);
$period = \App\Modules\D3\Services\D3DashboardService::normalizePeriod((string) ($period ?? 'month'));
$basePath = (string) ($basePath ?? 'dashboard/production');
$canCreatePro = ! empty($canCreatePro);
$fmtNum = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
?>
<section class="jfn-card mb-3" aria-labelledby="d3-so-queue-title">
  <div class="jfn-card-header d3-so-queue-header">
    <h2 class="jfn-h3" id="d3-so-queue-title">SO menunggu PRO</h2>
    <form method="get" action="<?= site_url($basePath) ?>" class="d3-so-limit-form">
      <input type="hidden" name="period" value="<?= esc($period, 'attr') ?>">
      <label for="d3-so-limit">Tampilkan</label>
      <select class="form-select form-select-sm" id="d3-so-limit" name="so_limit" onchange="this.form.submit()">
        <?php foreach ([5, 10, 20, 50] as $option): ?>
          <option value="<?= $option ?>" <?= $soLimit === $option ? 'selected' : '' ?>><?= $option ?> SO</option>
        <?php endforeach; ?>
      </select>
      <noscript><button type="submit" class="btn-jfn-secondary btn-jfn-sm">Terapkan</button></noscript>
    </form>
  </div>
  <?php if ($openSos === []): ?>
    <p class="jfn-caption mb-0">Tidak ada SO yang menunggu PRO.</p>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table d3-dashboard-so-table">
        <thead>
          <tr>
            <th scope="col">No. SO</th>
            <th scope="col">Dibuat</th>
            <th scope="col">Pelanggan</th>
            <th scope="col">Produk</th>
            <th scope="col" class="jfn-num">Sisa</th>
            <th scope="col">Status</th>
            <?php if ($canCreatePro): ?><th scope="col" class="no-sort">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($openSos as $so): ?>
          <?php $firstItem = $so['items'][0] ?? []; ?>
          <tr>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($so['so_number'] ?? '-') ?></span></td>
            <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($so['created_at'] ?? null)) ?></td>
            <td><?= esc($so['customer_name'] ?? '-') ?></td>
            <td><strong><?= esc($firstItem['item_code'] ?? '-') ?></strong><br><span class="jfn-caption"><?= esc($firstItem['item_name'] ?? '') ?><?= count($so['items'] ?? []) > 1 ? ' +' . (count($so['items']) - 1) . ' item lain' : '' ?></span></td>
            <td class="jfn-num"><?= esc($fmtNum($so['qty_unallocated_total'] ?? 0)) ?> pcs</td>
            <td><span class="jfn-chip jfn-chip-blue"><?= esc(($so['status'] ?? '') === 'Partially Delivered' ? 'Sebagian Terkirim' : 'Disetujui') ?></span></td>
            <?php if ($canCreatePro): ?>
              <td><?php if (! empty($firstItem['sales_order_item_id'])): ?><a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/orders/create?sales_order_item_id=' . (int) $firstItem['sales_order_item_id']) ?>">Buat PRO</a><?php endif; ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
