<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kode Verifikasi Masuk - <?= esc($companyName ?? 'PT Jatim Food Nusantara') ?></title>
</head>
<body style="margin:0;padding:0;background-color:#FAFAF8;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#2B2622;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAFAF8;padding:28px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background-color:#FFFFFF;border:1px solid #EADECA;border-radius:16px;overflow:hidden;">
          <!-- Accent Top Bar -->
          <tr>
            <td style="background:linear-gradient(135deg,#F9B115 0%,#E07A15 100%);background-color:#E07A15;padding:24px 28px;text-align:left;">
              <div style="font-size:18px;font-weight:800;color:#FFFFFF;letter-spacing:-0.01em;">
                <?= esc($companyName ?? 'PT Jatim Food Nusantara') ?>
              </div>
              <div style="font-size:12px;font-weight:600;color:#FFF8EB;margin-top:4px;">
                SCM &amp; Production Management System
              </div>
            </td>
          </tr>

          <!-- Body -->
          <tr>
            <td style="padding:30px 28px 24px;">
              <h1 style="margin:0 0 12px;font-size:20px;font-weight:800;color:#2B2622;line-height:1.3;">
                Kode Verifikasi Masuk (OTP)
              </h1>
              <p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#2B2622;">
                Halo <strong><?= esc($fullName ?? 'Pengguna') ?></strong>,
              </p>
              <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#6B645C;">
                Gunakan kode verifikasi berikut untuk menyelesaikan proses masuk ke akun Anda:
              </p>

              <!-- OTP Box -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px;">
                <tr>
                  <td align="center" style="background-color:#FFF6E3;border:2px dashed #E07A15;border-radius:14px;padding:20px 16px;">
                    <div style="font-family:'Courier New',Courier,monospace;font-size:34px;font-weight:800;letter-spacing:10px;color:#2B2622;line-height:1.2;padding-left:10px;">
                      <?= esc($otpCode ?? '000000') ?>
                    </div>
                  </td>
                </tr>
              </table>

              <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#2B2622;text-align:center;">
                <?php $effectiveTtlSeconds = min(60, max(1, (int) ($ttlSeconds ?? 60))); ?>
                Kode ini berlaku selama <strong>1 menit (<?= $effectiveTtlSeconds ?> detik)</strong> dan hanya dapat digunakan <strong>satu kali</strong>.
              </p>

              <!-- Security Notice -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FFF0F0;border:1px solid #F3C2C2;border-radius:12px;">
                <tr>
                  <td style="padding:14px 16px;font-size:13px;line-height:1.55;color:#7F1D1D;">
                    <strong>Peringatan Keamanan:</strong> Jangan pernah membagikan kode OTP ini kepada siapa pun, termasuk pihak yang mengaku sebagai administrator atau tim IT perusahaan.
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="padding:16px 28px 24px;border-top:1px solid #F0E6D6;text-align:center;font-size:12px;line-height:1.5;color:#6B645C;">
              Jika Anda tidak merasa melakukan permintaan ini, segera abaikan email ini atau hubungi Admin Master Data.<br>
              &copy; <?= date('Y') ?> <?= esc($companyName ?? 'PT Jatim Food Nusantara') ?>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
