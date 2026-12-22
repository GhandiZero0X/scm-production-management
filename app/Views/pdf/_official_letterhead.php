<?php

declare(strict_types=1);

/**
 * Komponen Kop Surat Resmi Terpusat PT Jatim Food Nusantara (Offline-Safe Dompdf/mPDF).
 *
 * Parameter:
 * @var string|null $logoDataUri  Data URI logo resmi (opsional; otomatis resolve bila kosong).
 * @var string|null $divisionName Subjudul unit/divisi dinamis per modul/dokumen.
 * @var string|null $docTitle     Judul dokumen resmi di kolom kanan (opsional).
 * @var string|null $docNumber    Nomor dokumen resmi di kolom kanan (opsional).
 * @var string|null $docSubtitle  Keterangan/subjudul tambahan dokumen di kolom kanan (opsional).
 * @var string|null $companyMeta  Baris alamat & kontak resmi (opsional).
 */
if (! isset($__jfnEsc)) {
    $__jfnEsc = static fn (mixed $val): string => htmlspecialchars((string) ($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$__lhLogo = isset($logoDataUri) && is_string($logoDataUri) ? trim($logoDataUri) : '';
if ($__lhLogo === '') {
    $__logoCandidates = [];
    if (defined('FCPATH')) {
        $__logoCandidates[] = rtrim((string) FCPATH, '/\\') . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';
    }
    if (defined('ROOTPATH')) {
        $__logoCandidates[] = rtrim((string) ROOTPATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';
    }
    $__logoCandidates[] = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';

    foreach ($__logoCandidates as $__candidatePath) {
        if (! is_file($__candidatePath)) {
            continue;
        }
        $__rawBytes = @file_get_contents($__candidatePath);
        if ($__rawBytes === false || $__rawBytes === '') {
            continue;
        }
        if (function_exists('imagecreatefrompng')) {
            $__lhLogo = 'data:image/png;base64,' . base64_encode($__rawBytes);
        }
        break;
    }

    if ($__lhLogo === '') {
        $__fallbackSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
            . '<circle cx="32" cy="32" r="30" fill="#F9B115"/>'
            . '<circle cx="32" cy="32" r="24" fill="#FFF8E6"/>'
            . '<text x="32" y="37" font-family="DejaVu Sans, sans-serif" font-size="16" font-weight="bold" text-anchor="middle" fill="#3E2723">JFN</text>'
            . '</svg>';
        $__lhLogo = 'data:image/svg+xml;base64,' . base64_encode($__fallbackSvg);
    }
}

$__lhDivision = isset($divisionName) && is_string($divisionName) && trim($divisionName) !== ''
    ? trim($divisionName)
    : 'MANUFACTURING & SUPPLY CHAIN MANAGEMENT — DIVISI OPERASIONAL';

$__lhAddress = isset($companyMeta) && is_string($companyMeta) && trim($companyMeta) !== ''
    ? trim($companyMeta)
    : 'Kawasan Industri Sidoarjo, Jawa Timur, Indonesia • Telp. (031) 890-XXXX • Email: operasional@jatimfoodnusantara.co.id';

$__lhDocTitle  = isset($docTitle) && is_string($docTitle) ? trim($docTitle) : '';
$__lhDocNumber = isset($docNumber) && is_string($docNumber) ? trim($docNumber) : '';
$__lhDocSub    = isset($docSubtitle) && is_string($docSubtitle) ? trim($docSubtitle) : '';
$__hasDocCol   = $__lhDocTitle !== '' || $__lhDocNumber !== '' || $__lhDocSub !== '';
?>
<div class="jfn-letterhead-wrap" data-component="official-letterhead">
  <table class="jfn-letterhead">
    <tr>
      <td class="jfn-lh-logo-cell">
        <img src="<?= $__jfnEsc($__lhLogo) ?>" alt="Logo PT Jatim Food Nusantara" class="jfn-lh-logo-img">
      </td>
      <td class="jfn-lh-company-cell">
        <div class="jfn-lh-company-name">PT JATIM FOOD NUSANTARA</div>
        <div class="jfn-lh-division"><?= $__jfnEsc($__lhDivision) ?></div>
        <div class="jfn-lh-address"><?= $__jfnEsc($__lhAddress) ?></div>
      </td>
      <?php if ($__hasDocCol): ?>
      <td class="jfn-lh-doc-cell">
        <?php if ($__lhDocTitle !== ''): ?>
          <div class="jfn-lh-doc-title"><?= $__jfnEsc($__lhDocTitle) ?></div>
        <?php endif; ?>
        <?php if ($__lhDocNumber !== ''): ?>
          <div class="jfn-lh-doc-number"><?= $__jfnEsc($__lhDocNumber) ?></div>
        <?php endif; ?>
        <?php if ($__lhDocSub !== ''): ?>
          <div class="jfn-lh-doc-sub"><?= $__jfnEsc($__lhDocSub) ?></div>
        <?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
  </table>
  <div class="jfn-lh-rule-top"></div>
  <div class="jfn-lh-rule-bottom"></div>
</div>
