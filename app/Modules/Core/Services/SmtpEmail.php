<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use CodeIgniter\Email\Email;

/**
 * Custom CodeIgniter Email transport with:
 * - Configurable CA bundle & explicit TLS stream context (supporting corporate SSL inspection CAs)
 * - IPv4 fallback when hostname resolution prefers unreachable IPv6
 * - Safe port 465 implicit TLS vs port 587 STARTTLS handling
 * - Proper socket teardown on TLS failure (preventing QUIT over corrupt TLS streams)
 * - Detailed OpenSSL/socket error capture for server-side printDebugger() logs
 */
class SmtpEmail extends Email
{
    public string $SMTPCaFile = '';

    public bool $SMTPVerifyPeer = true;

    public bool $SMTPVerifyPeerName = true;

    public bool $SMTPAllowSelfSigned = false;

    /**
     * @return bool|string
     */
    protected function SMTPConnect()
    {
        if ($this->isSMTPConnected()) {
            return true;
        }

        $timeout    = max(1, (int) $this->SMTPTimeout);
        $cryptoMode = strtolower(trim((string) $this->SMTPCrypto));

        $useImplicitTls = ((int) $this->SMTPPort === 465) || ($cryptoMode === 'ssl');
        $useStartTls    = (! $useImplicitTls) && ($cryptoMode === 'tls');
        $scheme         = $useImplicitTls ? ($cryptoMode === 'ssl' ? 'ssl://' : 'tls://') : 'tcp://';

        $sslOptions = [
            'verify_peer'       => $this->SMTPVerifyPeer,
            'verify_peer_name'  => $this->SMTPVerifyPeerName,
            'allow_self_signed' => $this->SMTPAllowSelfSigned,
            'peer_name'         => $this->SMTPHost,
            'SNI_enabled'       => true,
        ];

        $caFile = $this->resolveEffectiveCaFile();
        if ($caFile !== '') {
            $sslOptions['cafile'] = $caFile;
        }

        $context = stream_context_create(['ssl' => $sslOptions]);

        $errno       = 0;
        $errstr      = '';
        $streamError = '';

        $socket = $this->openSmtpSocket(
            $scheme . $this->SMTPHost . ':' . $this->SMTPPort,
            $timeout,
            $context,
            $errno,
            $errstr,
            $streamError
        );

        // IPv4 fallback if DNS/IPv6 initial connect fails for a hostname
        if (! is_resource($socket) && filter_var($this->SMTPHost, FILTER_VALIDATE_IP) === false) {
            $ipv4 = gethostbyname($this->SMTPHost);
            if (is_string($ipv4) && $ipv4 !== $this->SMTPHost && filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $errno       = 0;
                $errstr      = '';
                $streamError = '';
                $socket      = $this->openSmtpSocket(
                    $scheme . $ipv4 . ':' . $this->SMTPPort,
                    $timeout,
                    $context,
                    $errno,
                    $errstr,
                    $streamError
                );
            }
        }

        if (! is_resource($socket)) {
            $detail = trim($errno . ' ' . $errstr . ($streamError !== '' ? ' | ' . $streamError : ''));
            $this->setErrorMessage('SMTP connect failed: ' . ($detail !== '' ? $detail : 'unknown error'));

            return false;
        }

        $this->SMTPConnect = $socket;
        stream_set_timeout($this->SMTPConnect, $timeout);
        $this->setErrorMessage($this->getSMTPData());

        if ($useStartTls) {
            if (! $this->sendCommand('hello')) {
                $this->closeSmtpSocket();

                return false;
            }

            if (! $this->sendCommand('starttls')) {
                $this->closeSmtpSocket();

                return false;
            }

            $cryptoError = '';
            $crypto      = $this->enableStartTls($this->SMTPConnect, $cryptoError);

            if ($crypto !== true) {
                // Close immediately so __destruct() never sends QUIT over a broken TLS socket
                $this->closeSmtpSocket();
                $this->setErrorMessage(
                    'SMTP STARTTLS failed: ' . ($cryptoError !== '' ? $cryptoError : 'unable to enable TLS encryption')
                );

                return false;
            }
        }

        if (! $this->sendCommand('hello')) {
            $this->closeSmtpSocket();

            return false;
        }

        return true;
    }

    /**
     * @param resource $context
     *
     * @return false|resource
     */
    private function openSmtpSocket(
        string $remoteSocket,
        int $timeout,
        $context,
        int &$errno,
        string &$errstr,
        string &$capturedError
    ) {
        $this->drainOpenSslErrors();

        set_error_handler(static function (int $severity, string $message) use (&$capturedError): bool {
            $capturedError = trim($capturedError . ' ' . $message);

            return true;
        });

        try {
            $socket = stream_socket_client(
                $remoteSocket,
                $errno,
                $errstr,
                $timeout,
                STREAM_CLIENT_CONNECT,
                $context
            );
        } finally {
            restore_error_handler();
        }

        $sslErrors = $this->drainOpenSslErrors();
        if ($sslErrors !== '') {
            $capturedError = trim($capturedError . ' | ' . $sslErrors);
        }

        return $socket;
    }

    /**
     * @param resource $socket
     */
    private function enableStartTls($socket, string &$capturedError): bool|int
    {
        $this->drainOpenSslErrors();

        set_error_handler(static function (int $severity, string $message) use (&$capturedError): bool {
            $capturedError = trim($capturedError . ' ' . $message);

            return true;
        });

        try {
            $crypto = stream_socket_enable_crypto(
                $socket,
                true,
                STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
            );
        } finally {
            restore_error_handler();
        }

        $sslErrors = $this->drainOpenSslErrors();
        if ($sslErrors !== '') {
            $capturedError = trim($capturedError . ' | ' . $sslErrors);
        }

        return $crypto;
    }

    private function resolveEffectiveCaFile(): string
    {
        $configured = trim($this->SMTPCaFile, " \t\"'");
        if ($configured !== '') {
            if (is_file($configured)) {
                return $configured;
            }

            if (defined('ROOTPATH')) {
                $rootCandidate = ROOTPATH . ltrim($configured, '/\\');
                if (is_file($rootCandidate)) {
                    return $rootCandidate;
                }
            }
        }

        $iniCa = trim((string) ini_get('openssl.cafile'));
        if ($iniCa !== '' && is_file($iniCa)) {
            return $iniCa;
        }

        return '';
    }

    private function drainOpenSslErrors(): string
    {
        $errors = [];
        while (($err = openssl_error_string()) !== false) {
            $errors[] = $err;
        }

        return implode('; ', $errors);
    }

    protected function closeSmtpSocket(): void
    {
        if (is_resource($this->SMTPConnect)) {
            @fclose($this->SMTPConnect);
        }

        $this->SMTPConnect = null;
    }
}
