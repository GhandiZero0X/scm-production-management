<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use RuntimeException;
use Throwable;

class MailDeliveryException extends RuntimeException
{
    public function __construct(
        string $message = 'Gagal mengirim kode OTP ke email. Periksa koneksi internet Anda atau gunakan verifikasi PIN Sandi (Offline).',
        private readonly string $technicalDetail = '',
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 503, $previous);
    }

    public function getTechnicalDetail(): string
    {
        return $this->technicalDetail;
    }
}
