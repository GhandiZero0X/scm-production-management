<?php
/**
 * @var array<string, mixed> $result
 */
$isValid = ! empty($result['valid']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Dokumen — PT Jatim Food Nusantara</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: #F4F5F7;
            color: #1F2937;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .verify-card {
            max-width: 560px;
            width: 100%;
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(17, 24, 39, 0.06);
            overflow: hidden;
        }
        .verify-head {
            padding: 20px 24px;
            border-bottom: 1px solid #E5E7EB;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .verify-logo {
            width: 46px;
            height: 46px;
            object-fit: contain;
        }
        .verify-badge {
            padding: 16px 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .verify-badge.is-valid {
            background-color: #ECFDF5;
            color: #065F46;
            border-bottom: 1px solid #A7F3D0;
        }
        .verify-badge.is-invalid {
            background-color: #FEF2F2;
            color: #991B1B;
            border-bottom: 1px solid #FECACA;
        }
        .kv-row {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 10px 0;
            border-bottom: 1px dashed #E5E7EB;
            font-size: 0.92rem;
        }
        .kv-row:last-child { border-bottom: 0; }
        .kv-label { color: #6B7280; }
        .kv-val { font-weight: 600; text-align: right; color: #111827; }
    </style>
</head>
<body>
    <div class="verify-card">
        <div class="verify-head">
            <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara" class="verify-logo">
            <div>
                <div class="fw-bold" style="font-size: 1rem;">PT JATIM FOOD NUSANTARA</div>
                <div class="text-muted" style="font-size: 0.78rem;">Sistem Verifikasi Tanda Tangan Elektronik ERP</div>
            </div>
        </div>

        <div class="verify-badge <?= $isValid ? 'is-valid' : 'is-invalid' ?>">
            <i class="bi <?= $isValid ? 'bi-patch-check-fill' : 'bi-x-octagon-fill' ?> fs-3"></i>
            <div>
                <div class="fw-bold"><?= $isValid ? 'DOKUMEN TERDAFTAR DI SISTEM' : 'Dokumen Tidak Valid' ?></div>
                <div style="font-size: 0.82rem;"><?= esc($isValid ? (string) ($result['reason'] ?? '') : 'File tidak dapat diverifikasi oleh sistem.') ?></div>
            </div>
        </div>

        <?php if ($isValid): ?>
            <div class="px-4 pt-3">
                <div class="alert alert-info py-2 px-3 mb-0" style="font-size: 0.82rem;">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    Halaman QR ini hanya memastikan dokumen <strong>terdaftar</strong> di sistem.
                    Keaslian isi file PDF (pencocokan hash SHA-256) dicek melalui halaman
                    <strong><a href="<?= site_url('verify-documents') ?>" class="alert-link">Verifikasi Dokumen</a></strong>
                    (khusus Manager Sales &amp; Direksi/Manajemen).
                </div>
            </div>

            <div class="p-4">
                <div class="kv-row">
                    <span class="kv-label">Jenis Dokumen</span>
                    <span class="kv-val"><?= esc((string) ($result['entity_label'] ?? '-')) ?></span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Nomor Dokumen</span>
                    <span class="kv-val font-monospace"><?= esc((string) ($result['document_number'] ?? '-')) ?></span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Status Dokumen</span>
                    <span class="kv-val"><?= esc((string) ($result['document_status'] ?? '-')) ?></span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Ditandatangani Oleh</span>
                    <span class="kv-val"><?= esc((string) ($result['signer_name'] ?? '-')) ?></span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Peran / Jabatan</span>
                    <span class="kv-val"><?= esc((string) ($result['sign_role_title'] ?? '-')) ?></span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Waktu Tanda Tangan</span>
                    <span class="kv-val font-monospace"><?= esc((string) ($result['signed_at'] ?? '-')) ?></span>
                </div>
                <?php if (! empty($result['verify_code'])): ?>
                    <div class="kv-row">
                        <span class="kv-label">Kode Verifikasi</span>
                        <span class="kv-val font-monospace"><?= esc((string) $result['verify_code']) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="px-4 py-3 bg-light border-top text-center text-muted" style="font-size: 0.75rem;">
            Waktu verifikasi dicek secara real-time dari basis data PT Jatim Food Nusantara (Asia/Jakarta).
        </div>
    </div>
</body>
</html>
