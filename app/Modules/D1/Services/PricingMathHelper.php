<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Modules\D1\Exceptions\DomainValidationException;

final class PricingMathHelper
{
    /** @var list<string> Satuan hitung diskrit, qty wajib bilangan bulat. */
    public const DISCRETE_UNITS = ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR', 'SET', 'ROLL', 'BAG', 'CTN'];

    public static function isDiscreteUnit(?string $unitCode): bool
    {
        return $unitCode !== null
            && in_array(strtoupper(trim($unitCode)), self::DISCRETE_UNITS, true);
    }

    /**
     * Qty satuan diskrit (PCS/PACK/DUS/...) tidak boleh desimal.
     * $qty sudah ternormalisasi skala 4.
     */
    public static function assertDiscreteQty(string $qty, ?string $unitCode, string $field): void
    {
        if (self::isDiscreteUnit($unitCode) && preg_match('/\.[0-9]*[1-9]/', $qty) === 1) {
            $unit = strtoupper(trim((string) $unitCode));
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "Qty untuk satuan {$unit} wajib berupa bilangan bulat, tidak boleh desimal.",
                [$field => ["Qty untuk satuan {$unit} wajib berupa bilangan bulat, tidak boleh desimal."]]
            );
        }
    }

    public static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
    }

    /**
     * Normalisasi string angka ke format desimal bcmath tanpa floating-point.
     * Mendukung input lokal Indonesia ("3.500,50" / "40,00") maupun internasional ("3500.50").
     */
    public static function normalizeDecimal(
        mixed $raw,
        int $scale,
        string $errorCode,
        string $errorMessage
    ): string {
        if (is_int($raw)) {
            return bcadd((string) $raw, '0', $scale);
        }

        if (! is_string($raw) && ! is_float($raw)) {
            throw DomainValidationException::unprocessable($errorCode, $errorMessage);
        }

        $str = trim((string) $raw);
        if ($str === '') {
            throw DomainValidationException::unprocessable($errorCode, $errorMessage);
        }

        // Bersihkan pemisah ribuan / spasi / simbol Rp bila ada
        $str = preg_replace('/\s+/', '', $str) ?? $str;
        $str = preg_replace('/^Rp/i', '', $str) ?? $str;

        if (str_contains($str, ',') && str_contains($str, '.')) {
            // Contoh: 1.500,25 (format ID) vs 1,500.25 (format US)
            if (strrpos($str, ',') > strrpos($str, '.')) {
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            } else {
                $str = str_replace(',', '', $str);
            }
        } elseif (str_contains($str, ',')) {
            $str = str_replace(',', '.', $str);
        } elseif (preg_match('/^-?[1-9]\d{0,2}(?:\.\d{3})+$/', $str) === 1) {
            // Format ribuan murni tanpa desimal: 3.500 -> 3500
            $str = str_replace('.', '', $str);
        }

        if (preg_match('/^[+-]?\d+(?:\.\d+)?$/', $str) !== 1) {
            throw DomainValidationException::unprocessable($errorCode, $errorMessage);
        }

        return bcadd($str, '0', $scale);
    }

    /**
     * Pembulatan half-up murni dengan bcmath tanpa cast ke float.
     */
    public static function bcRound(string $value, int $scale = 2): string
    {
        $normalized = bcadd($value, '0', $scale + 4);
        $isNegative = str_starts_with($normalized, '-');
        $abs        = $isNegative ? substr($normalized, 1) : $normalized;

        $step = '0.' . str_repeat('0', $scale) . '5';
        $sum  = bcadd($abs, $step, $scale + 4);
        $trunc = bcadd($sum, '0', $scale);

        if ($isNegative && bccomp($trunc, '0', $scale) !== 0) {
            return '-' . $trunc;
        }

        return $trunc;
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array{user_id: int, actor_username: string, role_code: string}
     */
    public static function resolveActor(array $actor = []): array
    {
        $userId   = (int) ($actor['user_id'] ?? 0);
        $username = trim((string) ($actor['actor_username'] ?? $actor['username'] ?? ''));
        $roleCode = trim((string) ($actor['role_code'] ?? ''));

        if ($userId <= 0 || $roleCode === '') {
            try {
                $session = session();
                if ($userId <= 0) {
                    $userId = (int) ($session->get('user_id') ?? 0);
                }
                if ($username === '') {
                    $username = trim((string) ($session->get('username') ?? ''));
                }
                if ($roleCode === '') {
                    $roleCode = trim((string) ($session->get('role_code') ?? ''));
                }
            } catch (\Throwable) {
                // Isolated CLI / unit test context
            }
        }

        return [
            'user_id'        => $userId,
            'actor_username' => $username !== '' ? $username : 'system',
            'role_code'      => $roleCode,
        ];
    }
}
