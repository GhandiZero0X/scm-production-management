<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Email extends BaseConfig
{
    public const MAX_OTP_TTL_SECONDS = 60;

    public string $fromEmail  = '';
    public int $otpTtlSeconds = self::MAX_OTP_TTL_SECONDS;
    public string $fromName   = 'PT Jatim Food Nusantara';
    public string $recipients = '';

    /**
     * The "user agent"
     */
    public string $userAgent = 'CodeIgniter';

    /**
     * The mail sending protocol: mail, sendmail, smtp
     */
    public string $protocol = 'smtp';

    /**
     * The server path to Sendmail.
     */
    public string $mailPath = '/usr/sbin/sendmail';

    /**
     * SMTP Server Hostname
     */
    public string $SMTPHost = '';

    /**
     * Which SMTP authentication method to use: login, plain
     */
    public string $SMTPAuthMethod = 'login';

    /**
     * SMTP Username
     */
    public string $SMTPUser = '';

    /**
     * SMTP Password
     */
    public string $SMTPPass = '';

    /**
     * SMTP Port
     */
    public int $SMTPPort = 587;

    /**
     * SMTP Timeout (in seconds)
     */
    public int $SMTPTimeout = 10;

    /**
     * Optional custom CA bundle path for SMTP TLS peer verification.
     */
    public string $SMTPCaFile = '';

    /**
     * Verify peer SSL/TLS certificate for SMTP connections.
     */
    public bool $SMTPVerifyPeer = true;

    /**
     * Verify peer hostname against SSL/TLS certificate for SMTP connections.
     */
    public bool $SMTPVerifyPeerName = true;

    /**
     * Allow self-signed certificates for SMTP connections.
     */
    public bool $SMTPAllowSelfSigned = false;

    /**
     * Enable persistent SMTP connections
     */
    public bool $SMTPKeepAlive = false;

    /**
     * SMTP Encryption.
     *
     * @var string '', 'tls' or 'ssl'. 'tls' will issue a STARTTLS command
     *             to the server. 'ssl' means implicit SSL. Connection on port
     *             465 should set this to ''.
     */
    public string $SMTPCrypto = 'tls';

    /**
     * Enable word-wrap
     */
    public bool $wordWrap = true;

    /**
     * Character count to wrap at
     */
    public int $wrapChars = 76;

    /**
     * Type of mail, either 'text' or 'html'
     */
    public string $mailType = 'html';

    /**
     * Character set (utf-8, iso-8859-1, etc.)
     */
    public string $charset = 'UTF-8';

    /**
     * Whether to validate the email address
     */
    public bool $validate = false;

    /**
     * Email Priority. 1 = highest. 5 = lowest. 3 = normal
     */
    public int $priority = 3;

    /**
     * Newline character. (Use “\r\n” to comply with RFC 822)
     */
    public string $CRLF = "\r\n";

    /**
     * Newline character. (Use “\r\n” to comply with RFC 822)
     */
    public string $newline = "\r\n";

    /**
     * Enable BCC Batch Mode.
     */
    public bool $BCCBatchMode = false;

    /**
     * Number of emails in each BCC batch
     */
    public int $BCCBatchSize = 200;

    /**
     * Enable notify message from server
     */
    public bool $DSN = false;

    public function __construct()
    {
        parent::__construct();

        $this->fromEmail   = (string) env('email.fromEmail', $this->fromEmail);
        $this->fromName    = (string) env('email.fromName', $this->fromName);
        $this->protocol    = (string) env('email.protocol', $this->protocol);
        $this->SMTPHost    = (string) env('email.SMTPHost', $this->SMTPHost);
        $this->SMTPUser    = (string) env('email.SMTPUser', $this->SMTPUser);
        $this->SMTPPass    = (string) env('email.SMTPPass', $this->SMTPPass);
        $this->SMTPPort    = (int) env('email.SMTPPort', $this->SMTPPort);
        $this->SMTPCrypto  = (string) env('email.SMTPCrypto', $this->SMTPCrypto);
        $this->SMTPTimeout         = max(1, (int) env('email.SMTPTimeout', $this->SMTPTimeout));
        $this->SMTPCaFile          = $this->resolveCaFilePath((string) env('email.SMTPCaFile', $this->SMTPCaFile));
        $this->SMTPVerifyPeer      = filter_var(env('email.SMTPVerifyPeer', $this->SMTPVerifyPeer), FILTER_VALIDATE_BOOLEAN);
        $this->SMTPVerifyPeerName  = filter_var(env('email.SMTPVerifyPeerName', $this->SMTPVerifyPeerName), FILTER_VALIDATE_BOOLEAN);
        $this->SMTPAllowSelfSigned = filter_var(env('email.SMTPAllowSelfSigned', $this->SMTPAllowSelfSigned), FILTER_VALIDATE_BOOLEAN);
        $this->mailType    = (string) env('email.mailType', $this->mailType);
        $this->charset     = (string) env('email.charset', $this->charset);
        $this->CRLF        = $this->normalizeNewline((string) env('email.CRLF', $this->CRLF));
        $this->newline     = $this->normalizeNewline((string) env('email.newline', $this->newline));

        $rawTtlSeconds = env('AUTH_EMAIL_OTP_TTL_SECONDS', null);
        if ($rawTtlSeconds !== null && trim((string) $rawTtlSeconds) !== '') {
            $this->otpTtlSeconds = min(self::MAX_OTP_TTL_SECONDS, max(1, (int) $rawTtlSeconds));
        } else {
            $rawTtlMinutes = env('AUTH_EMAIL_OTP_TTL_MINUTES', null);
            if ($rawTtlMinutes !== null && trim((string) $rawTtlMinutes) !== '') {
                $this->otpTtlSeconds = min(self::MAX_OTP_TTL_SECONDS, max(1, (int) $rawTtlMinutes * 60));
            } else {
                $this->otpTtlSeconds = self::MAX_OTP_TTL_SECONDS;
            }
        }
    }

    private function normalizeNewline(string $value): string
    {
        $trimmed    = trim($value, " \t\"'");
        $normalized = str_replace(['\\r\\n', '\\n', '\\r'], ["\r\n", "\n", "\r"], $trimmed);

        return in_array($normalized, ["\r\n", "\n", "\r"], true) ? $normalized : "\r\n";
    }

    private function resolveCaFilePath(string $path): string
    {
        $trimmed = trim($path, " \t\"'");
        if ($trimmed === '') {
            return '';
        }

        if (is_file($trimmed)) {
            return $trimmed;
        }

        $rootCandidate = ROOTPATH . ltrim($trimmed, '/\\');
        if (is_file($rootCandidate)) {
            return $rootCandidate;
        }

        return $trimmed;
    }
}
