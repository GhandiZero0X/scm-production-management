<?php

declare(strict_types=1);

namespace Modules\Core\Services\Contracts;

interface OtpMailerInterface
{
    public function sendOtpCode(string $toEmail, string $fullName, string $otpCode, int $ttlMinutes): void;

    public function sendPasswordResetLink(string $toEmail, string $fullName, string $resetUrl, int $ttlMinutes): void;
}
