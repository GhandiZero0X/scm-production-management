<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var list<array<string, mixed>> $items
 * @var array<string, mixed>|null $detail
 * @var array<string, mixed> $old
 * @var list<string> $errors
 * @var bool $canDelete
 */
$mode      = $mode ?? 'create';
$items     = $items ?? [];
$detail    = $detail ?? null;
$old       = $old ?? [];
$errors    = $errors ?? [];
$canDelete = $canDelete ?? false;
$isEdit    = ($mode === 'edit' && is_array($detail));

$actionUrl = $isEdit
    ? site_url('master/standard-costs/' . ($detail['id'] ?? 0))
    : site_url('master/standard-costs');
$method    = $isEdit ? 'PUT' : 'POST';

$rmItems   = array_values(array_filter($items, static fn (array $i): bool => ($i['item_type'] ?? '') === 'RM'));
$jasaItems = array_values(array_filter($items, static fn (array $i): bool => ($i['item_type'] ?? '') === 'JASA'));

$selectedItemId = (string) ($old['item_id'] ?? ($detail['item_id'] ?? ($items[0]['id'] ?? '')));
$costValue      = (string) ($old['standard_cost'] ?? ($detail['standard_cost'] ?? '0.00'));
$effectiveDate  = (string) ($old['effective_date'] ?? ($detail['effective_date'] ?? todayWib()));
$isActive       = array_key_exists('is_active', $old)
    ? (bool) $old['is_active']
    : ($isEdit ? ! empty($detail['is_active']) : true);
$lockToggleOn   = $isEdit && ! empty($detail['is_active']) && ! $canDelete;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('styles'); ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?php $this->endSection(); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Harga / Tarif Standar Item (RM &amp; Jasa)' : 'Atur Harga / Tarif Standar Item (RM &amp; Jasa)' ?></h1>
        <p class="jfn-caption mt-1 mb-0">
            Tetapkan harga standar per satuan dasar untuk bahan baku (RM) atau tarif utilitas (Jasa) sebagai acuan HPP produksi
        </p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-secondary">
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

<form id="standardCostForm" method="post" action="<?= esc($actionUrl, 'attr') ?>" class="d-flex flex-column gap-3" data-d3-validate data-action-url="<?= esc($actionUrl, 'attr') ?>" data-method="<?= esc($method, 'attr') ?>" data-item-history-url="<?= esc(site_url('master/standard-costs/item/'), 'attr') ?>" data-index-url="<?= esc(site_url('master/standard-costs'), 'attr') ?>">
    <?= csrf_field() ?>

    <section class="jfn-card">
        <div class="jfn-card-header">
            <div>
                <h2 class="jfn-h3 mb-0">Informasi Harga / Tarif Standar</h2>
                <div class="jfn-caption">Pilih item bahan baku (RM) atau utilitas non-inventori (Jasa) untuk menetapkan tarif standar aktif per satuan dasarnya</div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label for="sc_item_id" class="form-label jfn-label jfn-required">Item (RM / Jasa)</label>
                <select id="sc_item_id" name="item_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?>>
                    <?php
                    $renderOption = static function (array $item) use ($selectedItemId): void {
                        $id        = (string) $item['id'];
                        $type      = (string) ($item['item_type'] ?? '');
                        $unitCode  = (string) ($item['unit_code'] ?? '');
                        $unitName  = (string) ($item['unit_name'] ?? '');
                        $actCost   = $item['active_standard_cost'] ?? null;
                        $actDate   = (string) ($item['active_effective_date'] ?? '');
                        ?>
                        <option value="<?= esc($id) ?>"
                                data-type="<?= esc($type, 'attr') ?>"
                                data-unit-code="<?= esc($unitCode, 'attr') ?>"
                                data-unit-name="<?= esc($unitName, 'attr') ?>"
                                data-active-cost="<?= esc($actCost !== null ? (string) $actCost : '', 'attr') ?>"
                                data-active-date="<?= esc($actDate, 'attr') ?>"
                                <?= $id === $selectedItemId ? 'selected' : '' ?>>
                            <?= esc((string) $item['code'] . ' - ' . (string) $item['name'] . ' (' . $type . ' • ' . $unitCode . ')') ?>
                        </option>
                        <?php
                    };
                    ?>
                    <?php if ($rmItems !== []): ?>
                        <optgroup label="Bahan Baku (RM)">
                            <?php foreach ($rmItems as $item): $renderOption($item); endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if ($jasaItems !== []): ?>
                        <optgroup label="Jasa / Utilitas (Non-Inventori)">
                            <?php foreach ($jasaItems as $item): $renderOption($item); endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="item_id" value="<?= esc($selectedItemId) ?>">
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="sc_type_unit_display" class="form-label jfn-label">Tipe &amp; Satuan Dasar</label>
                <input type="text" id="sc_type_unit_display" class="form-control" readonly value="">
            </div>

            <div class="col-md-6">
                <label for="sc_standard_cost" class="form-label jfn-label jfn-required">Harga / Tarif Standar per Satuan Dasar (Rp)</label>
                <div class="input-group">
                    <span class="input-group-text fw-semibold">Rp</span>
                    <input type="number"
                           step="0.01" data-d3-decimals="2"
                           min="0"
                           id="sc_standard_cost"
                           name="standard_cost"
                           class="form-control jfn-num fw-semibold"
                           value="<?= esc($costValue) ?>"
                           required>
                    <span class="input-group-text jfn-mono" id="sc_unit_suffix">/ -</span>
                </div>
            </div>

            <div class="col-md-6">
                <label for="sc_effective_date" class="form-label jfn-label jfn-required">Tanggal Berlaku</label>
                <input type="date"
                       id="sc_effective_date"
                       name="effective_date"
                       class="form-control jfn-num"
                       value="<?= esc($effectiveDate) ?>"
                       required>
            </div>
        </div>

        <!-- Read-Only Comparison Strip -->
        <div class="p-3 jfn-detail-box mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex flex-wrap align-items-center gap-3 small">
                    <span class="text-muted">Tarif Aktif Saat Ini: <strong class="text-dark jfn-num" id="cmpActiveCost">-</strong></span>
                    <span class="text-muted d-none d-sm-inline">|</span>
                    <span class="text-muted">Berlaku Sejak: <strong class="text-dark jfn-num" id="cmpActiveDate">-</strong></span>
                </div>
                <div class="d-flex align-items-center gap-2 small">
                    <span class="text-muted">Dampak Transaksi Lama:</span>
                    <span class="jfn-chip jfn-chip-green">Snapshot HPP Historis Aman</span>
                </div>
            </div>
        </div>

        <!-- Active Toggle Box -->
        <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
            <div>
                <div class="fw-semibold">Aktifkan Harga / Tarif Ini</div>
                <div class="jfn-caption">
                    <?= $lockToggleOn
                        ? 'Menonaktifkan tarif aktif hanya dapat dilakukan oleh Admin Master Data. Simpan tarif baru untuk mengganti harga aktif.'
                        : 'Mengaktifkan tarif baru otomatis menonaktifkan tarif sebelumnya untuk item yang sama' ?>
                </div>
            </div>
            <div class="d-inline-flex align-items-center gap-2 shrink-0">
                <div class="form-check form-switch m-0">
                    <input class="form-check-input"
                           type="checkbox"
                           role="switch"
                           id="sc_is_active"
                           name="is_active"
                           value="1"
                           <?= $isActive ? 'checked' : '' ?>
                           <?= $lockToggleOn ? 'disabled' : '' ?>>
                    <?php if ($lockToggleOn): ?>
                        <input type="hidden" name="is_active" value="1">
                    <?php endif; ?>
                </div>
                <span id="sc_status_label" class="jfn-toggle-status <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                    <?= $isActive ? 'Aktif' : 'Nonaktif' ?>
                </span>
            </div>
        </div>

        <div class="jfn-card-footer">
            <a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-secondary">Batal</a>
            <button type="submit" class="btn-jfn-primary" id="btnSaveStandardCost">
                <i class="bi bi-check2-circle"></i> Simpan Harga Standar
            </button>
        </div>
    </section>
</form>

<!-- Riwayat Perubahan Tarif Item -->
<section class="jfn-card mt-3">
    <div class="jfn-card-header">
        <div>
            <h2 class="jfn-h3 mb-0">Riwayat Perubahan Tarif Item</h2>
            <div class="jfn-caption" id="historyItemCaption">Menampilkan riwayat tarif untuk item terpilih</div>
        </div>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th scope="col">Tanggal Berlaku</th>
                    <th scope="col" class="jfn-num">Harga / Tarif Standar</th>
                    <th scope="col">Diperbarui Oleh</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody id="itemHistoryBody">
                <tr><td colspan="4"><div class="d3-skeleton" role="status" aria-label="Memuat riwayat"><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div></div></td></tr>
            </tbody>
        </table>
    </div>
</section>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-standard-cost-form.js') ?>"></script>
<?php $this->endSection(); ?><script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
