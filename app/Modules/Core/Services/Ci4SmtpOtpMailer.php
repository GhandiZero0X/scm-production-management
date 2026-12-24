<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Config\Email as EmailConfig;
use Modules\Core\Exceptions\MailDeliveryException;
use Modules\Core\Services\Contracts\OtpMailerInterface;

class Ci4SmtpOtpMailer implements OtpMailerInterface
{
    public function sendOtpCode(string $toEmail, string $fullName, string $otpCode, int $ttlMinutes): void
    {
        $ttlSeconds = min(60, max(1, $ttlMinutes * 60));
        $ttlMinutes = 1;

        $htmlBody = view('emails/otp_code', [
            'fullName'    => $fullName,
            'otpCode'     => $otpCode,
            'ttlMinutes'  => $ttlMinutes,
            'ttlSeconds'  => $ttlSeconds,
            'companyName' => 'PT Jatim Food Nusantara',
        ]);

        $altBody = "Halo {$fullName},\n\n"
            . "Kode OTP login Anda: {$otpCode}\n"
            . "Kode ini berlaku selama 1 menit ({$ttlSeconds} detik) dan hanya dapat digunakan satu kali.\n"
            . "Jangan bagikan kode ini kepada siapa pun.\n\n"
            . 'PT Jatim Food Nusantara';

        $this->sendHtmlMail(
            $toEmail,
            'Kode Verifikasi Login (OTP) - PT Jatim Food Nusantara',
            $htmlBody,
            $altBody
        );
    }

    public function sendPasswordResetLink(string $toEmail, string $fullName, string $resetUrl, int $ttlMinutes): void
    {
        $htmlBody = view('emails/password_reset', [
            'fullName'    => $fullName,
            'resetUrl'    => $resetUrl,
            'ttlMinutes'  => $ttlMinutes,
            'companyName' => 'PT Jatim Food Nusantara',
        ]);

        $altBody = "Halo {$fullName},\n\n"
            . "Buka tautan berikut untuk mengatur ulang kata sandi Anda (berlaku {$ttlMinutes} menit):\n"
            . "{$resetUrl}\n\n"
            . "Abaikan email ini bila Anda tidak meminta atur ulang kata sandi.\n\n"
            . 'PT Jatim Food Nusantara';

        $this->sendHtmlMail(
            $toEmail,
            'Atur Ulang Kata Sandi - PT Jatim Food Nusantara',
            $htmlBody,
            $altBody
        );
    }

    private function sendHtmlMail(string $toEmail, string $subject, string $htmlBody, string $altBody): void
    {
        $emailConfig = config(EmailConfig::class);
        $configured  = $emailConfig->fromEmail !== ''
            && ($emailConfig->protocol !== 'smtp' || $emailConfig->SMTPHost !== '');

        if (! $configured) {
            log_message('error', 'Konfigurasi SMTP email belum lengkap untuk pengiriman ke {to}', ['to' => $toEmail]);
            throw new MailDeliveryException(
                'Gagal mengirim kode OTP ke email. Periksa koneksi internet Anda atau gunakan verifikasi PIN (Offline).',
                'SMTP configuration is incomplete.'
            );
        }

        try {
            $email = new SmtpEmail($emailConfig);
            $email->clear(true);
            $email->setCRLF($emailConfig->CRLF);
            $email->setNewline($emailConfig->newline);
            $email->setMailType('html');
            $email->setFrom($emailConfig->fromEmail, $emailConfig->fromName !== '' ? $emailConfig->fromName : 'PT Jatim Food Nusantara');
            $email->setTo($toEmail);
            $email->setSubject($subject);
            $email->setMessage($htmlBody);
            $email->setAltMessage($altBody);

            if (! $email->send(false)) {
                $rawDebug = (string) $email->printDebugger([]);
                $safeLog  = $this->sanitizeTechnicalMessage($rawDebug, $emailConfig->SMTPPass);
                log_message('error', 'Pengiriman SMTP gagal ke {to}: {detail}', [
                    'to'     => $toEmail,
                    'detail' => $safeLog,
                ]);

                throw new MailDeliveryException(
                    'Gagal mengirim kode OTP ke email. Periksa koneksi internet Anda atau gunakan verifikasi PIN (Offline).',
                    $safeLog
                );
            }
        } catch (MailDeliveryException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $safeLog = $this->sanitizeTechnicalMessage($e->getMessage(), $emailConfig->SMTPPass);
            log_message('error', 'Koneksi SMTP bermasalah saat mengirim ke {to}: {detail}', [
                'to'     => $toEmail,
                'detail' => $safeLog,
            ]);

            throw new MailDeliveryException(
                'Gagal mengirim kode OTP ke email. Periksa koneksi internet Anda atau gunakan verifikasi PIN (Offline).',
                $safeLog,
                $e
            );
        }
    }

    public function sanitizeTechnicalMessage(string $message, string $secret): string
    {
        $clean = trim(strip_tags($message));
        if ($secret !== '') {
            $clean = str_replace($secret, '***', $clean);
            $clean = str_replace(base64_encode($secret), '***', $clean);
        }

        $clean = self::sanitizeUtf8($clean);

        return mb_substr($clean, 0, 2000, 'UTF-8');
    }

    /**
     * Ensures a string contains only valid UTF-8 characters so logging and JSON encoding never fail.
     */
    public static function sanitizeUtf8(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $sanitized = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        if (! is_string($sanitized)) {
            $sanitized = (string) iconv('UTF-8', 'UTF-8//IGNORE', $value);
        }

        // Strip ASCII control characters except tab, LF, and CR
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $sanitized);

        return is_string($cleaned) ? $cleaned : $sanitized;
    }
}
