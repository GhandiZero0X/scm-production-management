<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Atur Ulang Kata Sandi - <?= esc($companyName ?? 'PT Jatim Food Nusantara') ?></title>
</head>
<body style="margin:0;padding:0;background-color:#FAFAF8;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#2B2622;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAFAF8;padding:28px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background-color:#FFFFFF;border:1px solid #EADECA;border-radius:16px;overflow:hidden;">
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

          <tr>
            <td style="padding:30px 28px 24px;">
              <h1 style="margin:0 0 12px;font-size:20px;font-weight:800;color:#2B2622;line-height:1.3;">
                Permintaan Atur Ulang Kata Sandi
              </h1>
              <p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#2B2622;">
                Halo <strong><?= esc($fullName ?? 'Pengguna') ?></strong>,
              </p>
              <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#6B645C;">
                Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda. Klik tombol di bawah ini untuk membuat kata sandi baru:
              </p>

              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px;">
                <tr>
                  <td align="center">
                    <a href="<?= esc($resetUrl ?? '#', 'attr') ?>" style="display:inline-block;background-color:#E07A15;color:#FFFFFF;text-decoration:none;font-size:15px;font-weight:700;padding:14px 28px;border-radius:12px;">
                      Atur Ulang Kata Sandi
                    </a>
                  </td>
                </tr>
              </table>

              <p style="margin:0 0 14px;font-size:13px;line-height:1.6;color:#6B645C;">
                Tautan ini berlaku selama <strong><?= (int) ($ttlMinutes ?? 30) ?> menit</strong> dan hanya dapat digunakan satu kali. Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di peramban Anda:
              </p>
              <p style="margin:0 0 18px;font-size:12px;line-height:1.5;color:#9A5A12;word-break:break-all;background-color:#FFF6E3;padding:10px 12px;border-radius:8px;border:1px solid #F0DCB8;">
                <?= esc($resetUrl ?? '') ?>
              </p>

              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FFF6E3;border:1px solid #F0DCB8;border-radius:12px;">
                <tr>
                  <td style="padding:14px 16px;font-size:13px;line-height:1.55;color:#7A4A12;">
                    Abaikan email ini apabila Anda tidak pernah meminta atur ulang kata sandi.
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <tr>
            <td style="padding:16px 28px 24px;border-top:1px solid #F0E6D6;text-align:center;font-size:12px;line-height:1.5;color:#6B645C;">
              &copy; <?= date('Y') ?> <?= esc($companyName ?? 'PT Jatim Food Nusantara') ?>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
