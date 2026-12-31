<?php

declare(strict_types=1);

namespace App\Modules\D3\Support;

/**
 * Batas data keuangan D3.
 *
 * Di wilayah D3 hanya PPIC Manager yang melihat HPP dan harga.
 * Admin Master Data tetap mengelola harga standar, sedangkan
 * Manajemen dan Manager SO tetap membaca laporan HPP sesuai SRS.
 * Production Staff hanya menerima angka operasional.
 */
final class FinancialVisibility
{
    /** @var list<string> */
    private const FINANCIAL_ROLES = [
        'ppic_manager',
        'admin_master',
        'manajemen',
        'manager_sales',
    ];

    /** @var list<string> */
    private const FINANCIAL_KEY_PARTS = [
        'hpp',
        'standard_cost',
        'unit_cost',
        'subtotal_cost',
        'total_cost',
        'estimated_cost',
        'active_cost',
        'overhead_rate',
        'selling_price',
        'floor_price',
        'margin',
        'harga',
        'tarif',
        'biaya',
        'cost',
        'price',
        'subtotal',
        'overhead',
        'deduction',
        'grand_total',
        'nominal',
        'rupiah',
    ];

    /** @var list<string> */
    private const FINANCIAL_EXACT_KEYS = ['amount', 'rate', 'total_amount', 'unit_amount'];

    public static function canView(?string $roleCode): bool
    {
        return in_array((string) $roleCode, self::FINANCIAL_ROLES, true);
    }

    public static function canViewCurrent(): bool
    {
        return self::canView((string) session()->get('role_code'));
    }

    /**
     * Hapus nilai keuangan dari data yang akan dikirim ke role
     * operasional. Kunci operasional seperti qty, meter, stok,
     * takaran, dan status tidak diubah.
     */
    public static function sanitize(mixed $data, ?string $roleCode = null): mixed
    {
        $roleCode ??= (string) session()->get('role_code');
        if (self::canView($roleCode)) {
            return $data;
        }
        if (is_string($data)) {
            return self::scrubFinancialText($data);
        }
        if (! is_array($data)) {
            return $data;
        }

        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isFinancialKey($key)) {
                continue;
            }
            $clean[$key] = self::sanitize($value, $roleCode);
        }

        return $clean;
    }

    /**
     * Nama field keuangan yang dikirim role operasional. Dipakai
     * untuk menolak akal-akalan harga, bukan sekadar mengabaikannya.
     *
     * @return list<string>
     */
    public static function financialInputKeys(array $input): array
    {
        $found = [];
        foreach ($input as $key => $value) {
            if (is_string($key) && self::isFinancialKey($key)) {
                $found[] = $key;
            }
            if (is_array($value)) {
                foreach (self::financialInputKeys($value) as $nested) {
                    $found[] = (is_string($key) ? $key . '.' : '') . $nested;
                }
            }
        }

        return array_values(array_unique($found));
    }

    private static function scrubFinancialText(string $value): string
    {
        $value = preg_replace('/\s*\(?\b(?:Est\.?\s*)?HPP\s*Rp\s*[0-9][0-9.,]*(?:\s*\/\s*PCS)?\)?/i', '', $value) ?? $value;
        $value = preg_replace('/\bRp\s*[0-9][0-9.,]*/', 'Rp -', $value) ?? $value;

        return trim(preg_replace('/\s{2,}/', ' ', $value) ?? $value);
    }

    private static function isFinancialKey(string $key): bool
    {
        $normalized = strtolower($key);
        if (in_array($normalized, self::FINANCIAL_EXACT_KEYS, true)) {
            return true;
        }
        foreach (self::FINANCIAL_KEY_PARTS as $part) {
            if (str_contains($normalized, $part)) {
                return true;
            }
        }

        return false;
    }
}
