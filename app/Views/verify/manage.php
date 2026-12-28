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
        <h1 class="jfn-h1"><?= esc(lang('Admin.verify.title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.verify.subtitle')) ?></p>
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
                    <h2 class="jfn-h3 mb-0"><i class="bi bi-file-earmark-check me-1"></i> <?= esc(lang('Admin.verify.upload_card_title')) ?></h2>
                    <p class="jfn-caption mb-0 mt-1"><?= esc(lang('Admin.verify.upload_card_desc')) ?></p>
                </div>
            </div>
            <form method="post" action="<?= site_url('verify-documents/check') ?>" enctype="multipart/form-data" class="js-clear-verify-result" data-jfn-lock-submit>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="pdf_file" class="form-label jfn-label"><?= esc(lang('Admin.verify.upload_label')) ?> <span class="text-danger">*</span></label>
                    <input type="file" id="pdf_file" name="pdf_file" class="form-control" accept="application/pdf,.pdf" required>
                    <div class="form-text"><?= esc(lang('Admin.verify.upload_hint')) ?></div>
                </div>
                <button type="submit" class="btn-jfn-primary">
                    <i class="bi bi-shield-check"></i> <?= esc(lang('Admin.verify.upload_btn')) ?>
                </button>
            </form>
        </div>
    </div>

    <!-- Pencarian berdasarkan nomor dokumen -->
    <div class="col-lg-6">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <div>
                    <h2 class="jfn-h3 mb-0"><i class="bi bi-search me-1"></i> <?= esc(lang('Admin.verify.search_card_title')) ?></h2>
                    <p class="jfn-caption mb-0 mt-1"><?= esc(lang('Admin.verify.search_card_desc')) ?></p>
                </div>
            </div>
            <form method="get" action="<?= site_url('verify-documents') ?>" class="js-clear-verify-result">
                <div class="mb-3">
                    <label for="doc_query" class="form-label jfn-label"><?= esc(lang('Admin.verify.search_label')) ?></label>
                    <input type="text" id="doc_query" name="doc" class="form-control jfn-mono"
                           value="<?= esc($docQuery) ?>"
                           placeholder="<?= esc(lang('Admin.verify.search_ph'), 'attr') ?>" required>
                </div>
                <button type="submit" class="btn-jfn-secondary">
                    <i class="bi bi-search"></i> <?= esc(lang('Admin.verify.search_btn')) ?>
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
                <div class="fw-semibold fs-5"><?= esc($isMatched ? (string) ($verifyResult['status_label'] ?? lang('Admin.verify.valid_badge')) : lang('Admin.verify.invalid_badge')) ?></div>
                <div><?= esc($isMatched ? (string) ($verifyResult['message'] ?? '') : lang('Admin.verify.invalid_msg')) ?></div>
            </div>
        </div>

        <?php if ($isMatched && $doc !== null): ?>
            <div class="mt-3 small text-muted">
                <?= esc(lang('Admin.verify.uploaded_hash_label')) ?>
                <div class="jfn-mono text-break mt-1"><?= esc((string) ($verifyResult['uploaded_sha256'] ?? '-')) ?></div>
            </div>

            <div class="row g-3 mt-2">
                <div class="col-md-4">
                    <div class="jfn-caption"><?= esc(lang('Admin.verify.field_doc_number')) ?></div>
                    <div class="fw-semibold jfn-mono"><?= esc((string) $doc['document_number']) ?></div>
                    <div class="small text-muted"><?= esc((string) $doc['entity_label']) ?></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption"><?= esc(lang('Admin.verify.field_customer')) ?></div>
                    <div class="fw-semibold"><?= esc((string) $doc['customer_name']) ?></div>
                    <?php if (! empty($doc['customer_code'])): ?>
                        <div class="small jfn-mono text-muted"><?= esc((string) $doc['customer_code']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption"><?= esc(lang('Admin.verify.field_doc_date')) ?></div>
                    <div class="fw-semibold jfn-mono"><?= esc((string) $doc['doc_date']) ?></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption"><?= esc(lang('Admin.verify.field_total')) ?></div>
                    <div class="fw-semibold jfn-num"><?= esc($fmtRp($doc['total_amount'])) ?></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption"><?= esc(lang('Admin.verify.field_status')) ?></div>
                    <div><span class="jfn-chip jfn-chip-green"><?= esc((string) $doc['status']) ?></span></div>
                </div>
                <div class="col-md-4">
                    <div class="jfn-caption"><?= esc(lang('Admin.verify.field_issuer')) ?></div>
                    <div class="fw-semibold"><?= esc((string) $doc['issuer_name']) ?></div>
                    <div class="small text-muted"><?= esc(lang('Admin.verify.issued_prefix')) ?> <?= esc((string) $doc['pdf_issued_at']) ?></div>
                </div>
            </div>
            <?php if (! empty($doc['has_official_pdf'])): ?>
                <div class="mt-3 pt-3 border-top">
                    <a href="<?= site_url('verify-documents/pdf/' . $doc['entity_type'] . '/' . $doc['entity_id']) ?>"
                       target="_blank" rel="noopener" class="btn-jfn-secondary btn-jfn-sm">
                        <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Admin.verify.btn_open_compare_pdf')) ?>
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
        <?= esc(lang('Admin.verify.search_not_found', ['doc' => $docQuery])) ?>
    </div>
<?php elseif ($searchResult !== null): ?>
    <div class="jfn-card">
        <div class="jfn-card-header">
            <div>
                <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.verify.search_result_title')) ?> <span class="jfn-mono"><?= esc((string) $searchResult['document_number']) ?></span></h2>
                <p class="jfn-caption mb-0 mt-1"><?= esc((string) $searchResult['entity_label']) ?></p>
            </div>
            <?php if (! empty($searchResult['has_official_pdf'])): ?>
                <a href="<?= site_url('verify-documents/pdf/' . $searchResult['entity_type'] . '/' . $searchResult['entity_id']) ?>"
                   target="_blank" rel="noopener" class="btn-jfn-primary btn-jfn-sm">
                    <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Admin.verify.btn_open_official_pdf')) ?>
                </a>
            <?php else: ?>
                <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.verify.pdf_not_issued')) ?></span>
            <?php endif; ?>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <div class="jfn-caption"><?= esc(lang('Admin.verify.field_doc_number')) ?></div>
                <div class="fw-semibold jfn-mono"><?= esc((string) $searchResult['document_number']) ?></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption"><?= esc(lang('Admin.verify.field_customer')) ?></div>
                <div class="fw-semibold"><?= esc((string) $searchResult['customer_name']) ?></div>
                <?php if (! empty($searchResult['customer_code'])): ?>
                    <div class="small jfn-mono text-muted"><?= esc((string) $searchResult['customer_code']) ?></div>
                <?php endif; ?>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption"><?= esc(lang('Admin.verify.field_doc_date')) ?></div>
                <div class="fw-semibold jfn-mono"><?= esc((string) $searchResult['doc_date']) ?></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption"><?= esc(lang('Admin.verify.field_total')) ?></div>
                <div class="fw-semibold jfn-num"><?= esc($fmtRp($searchResult['total_amount'])) ?></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption"><?= esc(lang('Admin.verify.field_status')) ?></div>
                <div><span class="jfn-chip jfn-chip-blue"><?= esc((string) $searchResult['status']) ?></span></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-caption"><?= esc(lang('Admin.verify.field_issuer')) ?></div>
                <div class="fw-semibold"><?= esc((string) $searchResult['issuer_name']) ?></div>
                <div class="small text-muted"><?= esc(lang('Admin.verify.issued_prefix')) ?> <?= esc((string) $searchResult['pdf_issued_at']) ?></div>
            </div>
            <?php if (! empty($searchResult['pdf_sha256'])): ?>
                <div class="col-12">
                    <div class="jfn-caption"><?= esc(lang('Admin.verify.archive_hash_label')) ?></div>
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
