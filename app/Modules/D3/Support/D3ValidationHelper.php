<?php

declare(strict_types=1);

namespace App\Modules\D3\Support;

use App\Modules\D3\Exceptions\DomainValidationException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Centralized input validation for Domain D3 (Production and PPIC).
 *
 * Mirrors the D2 validation boundary: numeric(15,4) quantities, integer
 * discrete units, strict dates, bounded text, and localized messages.
 */
final class D3ValidationHelper
{
    /** @var list<string> */
    public const DISCRETE_UNITS = [
        'PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH',
        'BOTOL', 'SAK', 'LEMBAR', 'SET', 'ROLL', 'BAG', 'CTN',
    ];

    public const MAX_SEARCH_LENGTH      = 100;
    public const MAX_REASON_LENGTH      = 500;
    public const MAX_NOTES_LENGTH       = 1000;
    public const MAX_OPERATOR_LENGTH    = 100;
    public const MAX_IDEMPOTENCY_LENGTH = 80;
    public const MAX_NUMERIC_15_4       = '99999999999.9999';
    public const MAX_MONEY              = '9999999999999.99';

    public static function isDiscreteUnit(?string $unitCode): bool
    {
        return $unitCode !== null
            && in_array(strtoupper(trim($unitCode)), self::DISCRETE_UNITS, true);
    }

    public static function msg(string $key, array $args = [], string $fallback = ''): string
    {
        $fullKey = 'Production.validation.' . $key;
        if (function_exists('lang')) {
            try {
                $translated = lang($fullKey, $args);
                if (is_string($translated) && $translated !== '' && $translated !== $fullKey) {
                    return $translated;
                }
            } catch (\Throwable) {
            }
        }
        $resolved = $fallback !== '' ? $fallback : $key;
        foreach ($args as $name => $value) {
            $resolved = str_replace('{' . $name . '}', (string) $value, $resolved);
        }

        return $resolved;
    }

    private static function fail(string $field, string $message): never
    {
        throw DomainValidationException::unprocessable('VAL-002', $message, [$field => [$message]]);
    }

    /**
     * Strict decimal string. Rejects scientific notation, non-finite floats,
     * excess precision, and overflow instead of truncating silently.
     */
    public static function decimal(
        mixed $value,
        string $field,
        string $label,
        int $scale = 4,
        bool $allowZero = true,
        bool $allowNegative = false,
        ?string $unitCode = null,
        ?string $max = null
    ): string {
        if (is_int($value)) {
            $str = (string) $value;
        } elseif (is_float($value)) {
            if (! is_finite($value)) {
                self::fail($field, self::msg('number_invalid', ['field' => $label], $label . ' harus berupa angka yang valid.'));
            }
            // Render with enough digits so excess precision is detected, not rounded away.
            $str = rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
            if ($str === '' || $str === '-0') {
                $str = '0';
            }
        } elseif (is_string($value)) {
            $str = str_replace(',', '.', trim($value));
        } else {
            self::fail($field, self::msg('number_invalid', ['field' => $label], $label . ' harus berupa angka yang valid.'));
        }

        $pattern = $allowNegative ? '/^-?\d+(\.\d+)?$/' : '/^\d+(\.\d+)?$/';
        if (preg_match($pattern, $str) !== 1) {
            self::fail($field, self::msg('number_invalid', ['field' => $label], $label . ' harus berupa angka yang valid.'));
        }

        if (str_contains($str, '.')) {
            $decimals = rtrim(explode('.', $str, 2)[1], '0');
            if (strlen($decimals) > $scale) {
                self::fail($field, self::msg('number_precision', ['field' => $label, 'scale' => $scale], $label . ' maksimal memiliki ' . $scale . ' angka di belakang koma.'));
            }
        }

        $normalized = bcadd($str, '0', $scale);
        $zero       = bcadd('0', '0', $scale);
        if (! $allowNegative && bccomp($normalized, $zero, $scale) < 0) {
            self::fail($field, self::msg('number_positive', ['field' => $label], $label . ' tidak boleh negatif.'));
        }
        if (! $allowZero && bccomp($normalized, $zero, $scale) <= 0) {
            self::fail($field, self::msg('number_positive', ['field' => $label], $label . ' harus lebih besar dari 0.'));
        }

        $limit = $max ?? ($scale === 2 ? self::MAX_MONEY : self::MAX_NUMERIC_15_4);
        if (bccomp($normalized, $limit, $scale) > 0) {
            self::fail($field, self::msg('number_overflow', ['field' => $label], $label . ' melebihi batas maksimum yang diizinkan sistem.'));
        }

        if (self::isDiscreteUnit($unitCode)) {
            $floor = bcadd(explode('.', $normalized, 2)[0], '0', $scale);
            if (bccomp($normalized, $floor, $scale) !== 0) {
                $unit = strtoupper(trim((string) $unitCode));
                self::fail($field, self::msg('qty_discrete', ['field' => $label, 'unit' => $unit], $label . ' untuk satuan ' . $unit . ' wajib berupa bilangan bulat, tidak boleh desimal.'));
            }
        }

        return $normalized;
    }

    public static function positiveInt(mixed $value, string $field, string $label, int $max = 2147483647): int
    {
        if (is_int($value)) {
            $int = $value;
        } elseif (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            $trimmed = ltrim(trim($value), '0');
            if ($trimmed === '' || strlen($trimmed) > 10) {
                self::fail($field, self::msg('integer_positive', ['field' => $label], $label . ' harus berupa bilangan bulat lebih besar dari 0.'));
            }
            $int = (int) $trimmed;
        } else {
            self::fail($field, self::msg('integer_positive', ['field' => $label], $label . ' harus berupa bilangan bulat lebih besar dari 0.'));
        }
        if ($int <= 0 || $int > $max) {
            self::fail($field, self::msg('integer_positive', ['field' => $label], $label . ' harus berupa bilangan bulat lebih besar dari 0.'));
        }

        return $int;
    }

    public static function optionalPositiveInt(mixed $value, string $field, string $label, int $max = 2147483647): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return self::positiveInt($value, $field, $label, $max);
    }

    public static function strictBool(mixed $value, string $field, string $label): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 1 || $value === '1' || $value === 't' || $value === 'true' || $value === 'TRUE') {
            return true;
        }
        if ($value === 0 || $value === '0' || $value === 'f' || $value === 'false' || $value === 'FALSE') {
            return false;
        }
        self::fail($field, self::msg('boolean_invalid', ['field' => $label], $label . ' harus berupa pilihan ya atau tidak yang valid.'));
    }

    public static function text(
        mixed $value,
        string $field,
        string $label,
        int $maxLength,
        bool $required = false
    ): string {
        if ($value === null) {
            $value = '';
        }
        if (! is_scalar($value) || is_bool($value)) {
            self::fail($field, self::msg('text_invalid', ['field' => $label], $label . ' harus berupa teks.'));
        }
        $trimmed = trim((string) $value);
        if ($required && $trimmed === '') {
            self::fail($field, self::msg('required', ['field' => $label], $label . ' wajib diisi.'));
        }
        if (mb_strlen($trimmed) > $maxLength) {
            self::fail($field, self::msg('text_max', ['field' => $label, 'max' => $maxLength], $label . ' maksimal ' . $maxLength . ' karakter.'));
        }

        return $trimmed;
    }

    public static function search(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (! is_scalar($value) || is_bool($value)) {
            self::fail('q', self::msg('text_invalid', ['field' => 'Pencarian'], 'Pencarian harus berupa teks.'));
        }
        $trimmed = trim((string) $value);
        if (mb_strlen($trimmed) > self::MAX_SEARCH_LENGTH) {
            self::fail('q', self::msg('text_max', ['field' => 'Pencarian', 'max' => self::MAX_SEARCH_LENGTH], 'Pencarian maksimal ' . self::MAX_SEARCH_LENGTH . ' karakter.'));
        }

        return $trimmed;
    }

    /** @param list<string> $allowed */
    public static function enum(mixed $value, string $field, string $label, array $allowed, string $default = ''): string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return $default;
        }
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            self::fail($field, self::msg('enum_invalid', ['field' => $label], $label . ' tidak valid.'));
        }

        return $value;
    }

    public static function date(mixed $value, string $field, string $label, bool $required = false): string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            if ($required) {
                self::fail($field, self::msg('required', ['field' => $label], $label . ' wajib diisi.'));
            }

            return '';
        }
        if (! is_string($value)) {
            self::fail($field, self::msg('date_invalid', ['field' => $label], $label . ' harus berupa tanggal yang valid.'));
        }
        $trimmed = trim($value);
        $parsed  = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, new DateTimeZone('Asia/Jakarta'));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1
            || $parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            self::fail($field, self::msg('date_invalid', ['field' => $label], $label . ' harus berupa tanggal yang valid.'));
        }

        return $trimmed;
    }

    /** @return array{0: int, 1: int} page and per-page, both bounded */
    public static function pagination(mixed $page, mixed $perPage, int $defaultPerPage = 20, int $maxPerPage = 100): array
    {
        $pageInt    = $page === null || $page === '' ? 1 : self::positiveInt($page, 'page', 'Halaman', 100000);
        $perPageInt = $perPage === null || $perPage === '' ? $defaultPerPage : self::positiveInt($perPage, 'per_page', 'Jumlah per halaman', $maxPerPage);

        return [$pageInt, $perPageInt];
    }

    public static function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
