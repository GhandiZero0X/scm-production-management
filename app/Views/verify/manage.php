<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $docQuery
 * @var array<string, mixed>|null $searchResult
 * @var bool $searchNotFound
 * @var array<string, mixed>|null $verifyResult
 * @var string|null $uploadError
 */
$docQuery       = $docQuery ?? '';
$searchResult   = is_array($searchResult ?? null) ? $searchResult : null;
$searchNotFound = (bool) ($searchNotFound ?? false);
$verifyResult   = is_array($verifyResult ?? null) ? $verifyResult : null;
$uploadError    = $uploadError ?? null;
$fmtRp          = static fn(?float $v): string => $v !== null ? 'Rp ' . number_format($v, 0, ',', '.') : '-';
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Verifikasi Dokumen</h1>
        <p class="jfn-caption mt-1 mb-0">Cek keaslian file PDF (SHA-256) terhadap arsip resmi sistem atau cari dokumen berdasarkan nomor sebagai pembanding.</p>
    </div>
</div>

<?php if ($uploadError !== null && $uploadError !== ''): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <i class="bi bi-exclamation-octagon-fill me-1"></i> <?= esc($uploadError) ?>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <!-- Upload PDF untuk verifikasi hash SHA-256 -->
    <div class="col-lg-6">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <div>
                    <h2 class="jfn-h3 mb-0"><i class="bi bi-file-earmark-check me-1"></i> Cek Keaslian File PDF</h2>
                    <p class="jfn-caption mb-0 mt-1">Upload PDF (maks. 5 MB). File tidak disimpan di server, hanya dihitung hash SHA-256.</p>
                </div>
            </div>
            <form method="post" action="<?= site_url('verify-documents/check') ?>" enctype="multipart/form-data" class="js-clear-verify-result" data-jfn-lock-submit>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="pdf_file" class="form-label jfn-label">Pilih File PDF <span class="text-danger">*</span></label>
                    <input type="file" id="pdf_file" name="pdf_file" class="form-control" accept="application/pdf,.pdf" required>
                    <div class="form-text">Hanya menerima format <code>.pdf</code> dengan ukuran maksimal 5 MB.</div>
                </div>
                <button type="submit" class="btn-jfn-primary">
                    <i class="bi bi-shield-check"></i> Verifikasi Hash SHA-256
                </button>
            </form>
        </div>
    </div>

    <!-- Pencarian berdasarkan nomor dokumen -->
    <div class="col-lg-6">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <div>
                    <h2 class="jfn-h3 mb-0"><i class="bi bi-search me-1"></i> Cari Nomor Dokumen</h2>
                    <p class="jfn-caption mb-0 mt-1">Lihat data asli di database dan buka PDF resminya sebagai pembanding.</p>
                </div>
            </div>
            <form method="get" action="<?= site_url('verify-documents') ?>" class="js-clear-verify-result">
                <div class="mb-3">
                    <label for="doc_query" class="form-label jfn-label">Nomor Dokumen (SO / Retur)</label>
                    <input type="text" id="doc_query" name="doc" class="form-control jfn-mono"
                           value="<?= esc($docQuery) ?>"
                           placeholder="Contoh: SO-202612-0001 atau RET-202612-0001" required>
                </div>
                <button type="submit" class="btn-jfn-secondary">
                    <i class="bi bi-search"></i> Cari Dokumen
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Hasil Verifikasi Upload PDF -->
<div id="verifyResultContainer">
<?php if ($verifyResult !== null): ?>
    <?php
    $isMatched = ! empty($verifyResult['matched']);
    $doc       = ($isMatched && is_array($verifyResult['document'] ?? null)) ? $verifyResult['document'] : null;
    ?>
    <div class="jfn-card mb-3 border <?= $isMatched ? 'border-success' : 'border-danger' ?>">
        <div class="d-flex align-items-center gap-3 p-3 rounded-3 <?= $isMatched ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' ?>">
            <i class="bi <?= $isMatched ? 'bi-patch-check-fill' : 'bi-x-octagon-fill' ?> fs-2"></i>
            <div>
                <div class="fw-bold fs-5"><?= esc($isMatched ? (string) ($verifyResult['status_label'] ?? 'ASLI') : 'Dokumen Tidak Valid') ?></div>
                <div><?= esc($isMatched ? (string) ($verifyResult['message'] ?? '') : 'File tidak dapat diverifikasi oleh sistem.') ?></div>
            </div>
        </div>

        <?php if ($isMatched && $doc !== null): ?>
            <div class="mt-3 small text-muted">
                Hash SHA-256 file yang diunggah:
                <div class="jfn-mono text-break mt-1"><?= esc((string) ($verifyResult['uploaded_sha256'] ?? '-')) ?></div>
            </div>

            <div class="row g-3 mt-2">
                <div class="col-md-4">
                    <div class="jfn-caption">Nomor Dokumen</div>
                    <div class="fw-semibold jfn-mono"><?= esc((string) $doc['document_number']) ?></div>
                    <div class="small text-muted"><?= esc((string) $doc['entity_label']) ?></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption">Customer</div>
                    <div class="fw-semibold"><?= esc((string) $doc['customer_name']) ?></div>
                    <?php if (! empty($doc['customer_code'])): ?>
                        <div class="small jfn-mono text-muted"><?= esc((string) $doc['customer_code']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption">Tanggal Dokumen</div>
                    <div class="fw-semibold jfn-mono"><?= esc((string) $doc['doc_date']) ?></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption">Total</div>
                    <div class="fw-semibold jfn-num"><?= esc($fmtRp($doc['total_amount'])) ?></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption">Status</div>
                    <div><span class="jfn-chip jfn-chip-green"><?= esc((string) $doc['status']) ?></span></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption">Penerbit PDF</div>
                    <div class="fw-semibold"><?= esc((string) $doc['issuer_name']) ?></div>
                    <div class="small text-muted">Diterbitkan: <?= esc((string) $doc['pdf_issued_at']) ?></div>
                </div>
            </div>
            <?php if (! empty($doc['has_official_pdf'])): ?>
                <div class="mt-3 pt-3 border-top">
                    <a href="<?= site_url('verify-documents/pdf/' . $doc['entity_type'] . '/' . $doc['entity_id']) ?>"
                       target="_blank" rel="noopener" class="btn-jfn-secondary btn-jfn-sm">
                        <i class="bi bi-file-earmark-pdf"></i> Buka PDF Resmi Pembanding
                    </a>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>

<!-- Hasil Pencarian Nomor Dokumen -->
<?php if ($searchNotFound): ?>
    <div class="jfn-alert jfn-alert-warning mb-3">
        Dokumen dengan nomor <strong class="jfn-mono"><?= esc($docQuery) ?></strong> tidak ditemukan di Sales Order maupun Retur Penjualan.
    </div>
<?php elseif ($searchResult !== null): ?>
    <div class="jfn-card">
        <div class="jfn-card-header">
            <div>
                <h2 class="jfn-h3 mb-0">Data Asli Dokumen: <span class="jfn-mono"><?= esc((string) $searchResult['document_number']) ?></span></h2>
                <p class="jfn-caption mb-0 mt-1"><?= esc((string) $searchResult['entity_label']) ?></p>
            </div>
            <?php if (! empty($searchResult['has_official_pdf'])): ?>
                <a href="<?= site_url('verify-documents/pdf/' . $searchResult['entity_type'] . '/' . $searchResult['entity_id']) ?>"
                   target="_blank" rel="noopener" class="btn-jfn-primary btn-jfn-sm">
                    <i class="bi bi-file-earmark-pdf"></i> Buka PDF Resmi
                </a>
            <?php else: ?>
                <span class="jfn-chip jfn-chip-gray">PDF resmi belum pernah diterbitkan</span>
            <?php endif; ?>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <div class="jfn-caption">Nomor Dokumen</div>
                <div class="fw-semibold jfn-mono"><?= esc((string) $searchResult['document_number']) ?></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption">Customer</div>
                <div class="fw-semibold"><?= esc((string) $searchResult['customer_name']) ?></div>
                <?php if (! empty($searchResult['customer_code'])): ?>
                    <div class="small jfn-mono text-muted"><?= esc((string) $searchResult['customer_code']) ?></div>
                <?php endif; ?>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption">Tanggal Dokumen</div>
                <div class="fw-semibold jfn-mono"><?= esc((string) $searchResult['doc_date']) ?></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption">Total</div>
                <div class="fw-semibold jfn-num"><?= esc($fmtRp($searchResult['total_amount'])) ?></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption">Status</div>
                <div><span class="jfn-chip jfn-chip-blue"><?= esc((string) $searchResult['status']) ?></span></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption">Penerbit PDF</div>
                <div class="fw-semibold"><?= esc((string) $searchResult['issuer_name']) ?></div>
                <div class="small text-muted">Diterbitkan: <?= esc((string) $searchResult['pdf_issued_at']) ?></div>
            </div>
            <?php if (! empty($searchResult['pdf_sha256'])): ?>
                <div class="col-12">
                    <div class="jfn-caption">Hash SHA-256 Arsip Resmi</div>
                    <div class="jfn-mono small text-break"><?= esc((string) $searchResult['pdf_sha256']) ?></div>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    (function () {
        const resultBox = document.getElementById('verifyResultContainer');
        document.querySelectorAll('.js-clear-verify-result').forEach((form) => {
            form.addEventListener('submit', () => {
                if (resultBox) {
                    resultBox.innerHTML = '';
                }
            });
        });
        const fileInput = document.getElementById('pdf_file');
        if (fileInput && resultBox) {
            fileInput.addEventListener('change', () => {
                resultBox.innerHTML = '';
            });
        }
    })();
</script>
<?php $this->endSection(); ?>
