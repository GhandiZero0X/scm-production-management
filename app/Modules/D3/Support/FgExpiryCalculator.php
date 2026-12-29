<?php

declare(strict_types=1);

namespace App\Modules\D3\Support;

use App\Libraries\AppClock;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Kalkulator terpusat tanggal kedaluwarsa (expired_date) Produk Jadi (FG).
 * Sumber kebenaran: DATE(work_orders_L3.completed_at dalam WIB) + items.shelf_life_months
 * (fallback 6 bulan bila data lama kosong) dengan perhitungan kalender aman akhir bulan.
 */
final class FgExpiryCalculator
{
    public const DEFAULT_SHELF_LIFE_MONTHS = 6;

    /**
     * Normalisasi masa simpan (bulan) menjadi bilangan bulat positif >= 1.
     * Fallback ke 6 bulan bila nilai kosong atau tidak valid (data lama).
     */
    public static function resolveShelfLifeMonths(mixed $raw): int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : self::DEFAULT_SHELF_LIFE_MONTHS;
        }
        if (is_string($raw) && preg_match('/^\d+$/', trim($raw)) === 1) {
            $val = (int) trim($raw);

            return $val > 0 ? $val : self::DEFAULT_SHELF_LIFE_MONTHS;
        }
        if (is_float($raw) && $raw > 0 && floor($raw) === $raw) {
            return (int) $raw;
        }

        return self::DEFAULT_SHELF_LIFE_MONTHS;
    }

    /**
     * Ambil tanggal pengemasan (YYYY-MM-DD WIB) dari timestamp completed_at WO L3.
     */
    public static function packagingDate(string|DateTimeInterface|null $completedAt): ?string
    {
        $dt = AppClock::parseWib($completedAt);

        return $dt?->format('Y-m-d');
    }

    /**
     * Hitung tanggal kedaluwarsa (YYYY-MM-DD) yang aman terhadap akhir bulan.
     * Contoh: 2026-08-31 + 6 bulan -> 2027-02-28 (bukan 2027-03-03).
     */
    public static function calculate(string|DateTimeInterface $woL3CompletedAt, mixed $shelfLifeMonths = null): string
    {
        $baseDt = AppClock::parseWib($woL3CompletedAt);
        if ($baseDt === null) {
            throw new InvalidArgumentException('Tanggal selesai WO L3 (completed_at) tidak valid untuk kalkulasi kedaluwarsa FG.');
        }

        $months = self::resolveShelfLifeMonths($shelfLifeMonths);
        $tz     = AppClock::timezone();

        $year  = (int) $baseDt->format('Y');
        $month = (int) $baseDt->format('n');
        $day   = (int) $baseDt->format('j');

        $totalMonths       = ($year * 12 + ($month - 1)) + $months;
        $targetYear        = intdiv($totalMonths, 12);
        $targetMonth       = ($totalMonths % 12) + 1;
        $firstOfTarget     = new DateTimeImmutable(sprintf('%04d-%02d-01', $targetYear, $targetMonth), $tz);
        $daysInTargetMonth = (int) $firstOfTarget->format('t');
        $targetDay         = min($day, $daysInTargetMonth);

        return sprintf('%04d-%02d-%02d', $targetYear, $targetMonth, $targetDay);
    }

    /**
     * Versi aman yang mengembalikan null bila completed_at belum terisi.
     */
    public static function calculateOrNull(string|DateTimeInterface|null $woL3CompletedAt, mixed $shelfLifeMonths = null): ?string
    {
        if ($woL3CompletedAt === null || (is_string($woL3CompletedAt) && trim($woL3CompletedAt) === '')) {
            return null;
        }

        $baseDt = AppClock::parseWib($woL3CompletedAt);
        if ($baseDt === null) {
            return null;
        }

        return self::calculate($baseDt, $shelfLifeMonths);
    }
}
