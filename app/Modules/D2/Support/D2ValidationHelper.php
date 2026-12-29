<?php

declare(strict_types=1);

namespace App\Modules\D2\Support;

use App\Modules\D2\Exceptions\DomainValidationException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Centralized input validation & localized error helper for Domain D2 (Warehouse & Inventory).
 *
 * Aligns with SRS v14 (VAL-001..004, VAL-077..095b, VAL-123..129, NFR-USA-02)
 * and PostgreSQL 18 schema constraints (numeric(15,4), varchar limits, date checks).
 */
final class D2ValidationHelper
{
    /**
     * Discrete counting units that must strictly be positive integers (NFR-USA-02, VAL-002).
     *
     * @var list<string>
     */
    public const DISCRETE_UNITS = [
        'PCS',
        'PACK',
        'DUS',
        'KARTON',
        'PALLET',
    ];

    /**
     * Continuous measurement units supporting up to 4 decimal places (numeric(15,4)).
     *
     * @var list<string>
     */
    public const CONTINUOUS_UNITS = [
        'KG',
        'GRAM',
        'G',
        'LITER',
        'L',
        'ML',
    ];

    public const MAX_SUPPLIER_DOC_REF_LENGTH = 100;
    public const MAX_LEDGER_NOTES_LENGTH     = 255;
    public const MAX_TEXT_NOTES_LENGTH       = 1000;
    public const MAX_IDEMPOTENCY_KEY_LENGTH  = 80;
    public const MAX_NUMERIC_15_4            = '99999999999.9999';

    public static function isDiscreteUnit(?string $unitCode): bool
    {
        if ($unitCode === null) {
            return false;
        }

        return in_array(strtoupper(trim($unitCode)), self::DISCRETE_UNITS, true);
    }

    public static function isValidDateYmd(string $value): bool
    {
        $trimmed = trim($value);
        if ($trimmed === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, new DateTimeZone('Asia/Jakarta'));

        return $parsed !== false && $parsed->format('Y-m-d') === $trimmed;
    }

    /**
     * Validates a quantity value against numeric(15,4) bounds and discrete-unit integer rules.
     *
     * @return array{valid: bool, value: ?string, reason: ?string}
     *   reason is one of: 'invalid', 'non_positive', 'precision', 'overflow', 'discrete', or null when valid.
     */
    public static function validateQuantity(mixed $rawQty, ?string $unitCode = null, bool $allowZero = false): array
    {
        if (is_int($rawQty)) {
            $str = (string) $rawQty;
        } elseif (is_float($rawQty)) {
            if (! is_finite($rawQty)) {
                return ['valid' => false, 'value' => null, 'reason' => 'invalid'];
            }
            $str = rtrim(rtrim(number_format($rawQty, 6, '.', ''), '0'), '.');
            if ($str === '' || $str === '-0') {
                $str = '0';
            }
        } elseif (is_string($rawQty)) {
            $str = trim($rawQty);
        } else {
            return ['valid' => false, 'value' => null, 'reason' => 'invalid'];
        }

        if ($str === '' || preg_match('/^\d+(\.\d+)?$/', $str) !== 1) {
            return ['valid' => false, 'value' => null, 'reason' => 'invalid'];
        }

        if (str_contains($str, '.')) {
            $decPart = explode('.', $str, 2)[1] ?? '';
            $trimmedDec = rtrim($decPart, '0');
            if (strlen($trimmedDec) > 4) {
                return ['valid' => false, 'value' => null, 'reason' => 'precision'];
            }
        }

        $normalized = bcadd($str, '0', 4);
        $cmpZero    = bccomp($normalized, '0.0000', 4);
        if ($allowZero ? ($cmpZero < 0) : ($cmpZero <= 0)) {
            return ['valid' => false, 'value' => null, 'reason' => 'non_positive'];
        }

        if (bccomp($normalized, self::MAX_NUMERIC_15_4, 4) > 0) {
            return ['valid' => false, 'value' => null, 'reason' => 'overflow'];
        }

        if (self::isDiscreteUnit($unitCode)) {
            $intFloor = bcadd(explode('.', $normalized, 2)[0], '0', 4);
            if (bccomp($normalized, $intFloor, 4) !== 0) {
                return ['valid' => false, 'value' => null, 'reason' => 'discrete'];
            }
        }

        return ['valid' => true, 'value' => $normalized, 'reason' => null];
    }

    /**
     * Validates optional text field length against PostgreSQL column limits.
     */
    public static function normalizeOptionalText(
        mixed $raw,
        int $maxLength,
        string $fieldKey,
        string $langKey,
        string $fallbackMessage,
        string $errorCode = 'VAL-002'
    ): ?string {
        if ($raw === null) {
            return null;
        }

        if (! is_scalar($raw)) {
            $msg = self::msg($langKey, ['max' => $maxLength], $fallbackMessage);
            throw DomainValidationException::unprocessable($errorCode, $msg, [$fieldKey => [$msg]]);
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        if (mb_strlen($trimmed) > $maxLength) {
            $msg = self::msg($langKey, ['max' => $maxLength], $fallbackMessage);
            throw DomainValidationException::unprocessable($errorCode, $msg, [$fieldKey => [$msg]]);
        }

        return $trimmed;
    }

    /**
     * Resolves a localized Warehouse validation message safely across HTTP and isolated unit-test runtimes.
     *
     * @param array<string, int|string> $args
     */
    public static function msg(string $key, array $args = [], string $fallback = ''): string
    {
        $fullKey = 'Warehouse.validation.' . $key;
        if (function_exists('lang')) {
            try {
                $translated = lang($fullKey, $args);
                if (is_string($translated) && $translated !== '' && $translated !== $fullKey) {
                    return $translated;
                }
            } catch (\Throwable) {
                // Fall back cleanly in isolated unit tests
            }
        }

        $resolved = $fallback !== '' ? $fallback : $key;
        foreach ($args as $k => $v) {
            $resolved = str_replace('{' . $k . '}', (string) $v, $resolved);
        }

        return $resolved;
    }

    /**
     * Returns a user-friendly quantity validation message for a failed validateQuantity() reason.
     */
    public static function quantityErrorMessage(
        string $reason,
        ?string $unitCode,
        string $defaultLangKey,
        string $defaultFallback
    ): string {
        $unit = strtoupper(trim((string) $unitCode));

        return match ($reason) {
            'discrete' => self::msg(
                'qty_discrete_integer',
                ['unit' => $unit !== '' ? $unit : 'PCS'],
                'Kuantitas untuk satuan ' . ($unit !== '' ? $unit : 'PCS') . ' wajib berupa bilangan bulat lebih besar dari 0 (tidak boleh desimal).'
            ),
            'precision' => self::msg(
                'qty_max_precision',
                [],
                'Kuantitas maksimal memiliki 4 angka di belakang koma.'
            ),
            'overflow' => self::msg(
                'qty_overflow',
                [],
                'Kuantitas melebihi batas maksimum yang diizinkan sistem.'
            ),
            default => self::msg($defaultLangKey, [], $defaultFallback),
        };
    }
}
