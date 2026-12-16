<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Modules\D1\Exceptions\DomainValidationException;
use Config\Database;

class SalesOrderPricingService
{
    /**
     * Evaluasi harga, diskon otomatis (PROGRESIF / ALL_UNIT dari discount_schemes.tiers),
     * dan Pengaman HPP 3 Zona sesuai SRS v11 (UC-07, FR-D1-05..07, VAL-034..040).
     *
     * @param array<int, array<string, mixed>> $rawLines
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   gross_amount: string,
     *   total_discount_amount: string,
     *   net_amount: string,
     *   total_qty_base: string,
     *   hpp_zone: string,
     *   has_autocap: bool,
     *   has_warning: bool,
     *   has_danger: bool
     * }
     */
    public function evaluateRegulerOrder(array $rawLines): array
    {
        if ($rawLines === []) {
            throw DomainValidationException::unprocessable('VAL-035', 'SO harus memiliki minimal satu item.');
        }

        $db = Database::connect();
        $evaluated = [];
        $grossAmount = '0.00';
        $totalDiscount = '0.00';
        $netAmount = '0.00';
        $totalQtyBase = '0.0000';

        $hasAutocap = false;
        $hasWarning = false;
        $hasDanger = false;

        foreach ($rawLines as $idx => $line) {
            $itemId = (int) ($line['item_id'] ?? 0);
            $unitId = (int) ($line['unit_id'] ?? 0);
            $qtyOrdered = $this->normalizeDecimal((string) ($line['qty_ordered'] ?? '0'), 4);

            if ($itemId <= 0 || bccomp($qtyOrdered, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-036',
                    'Qty harus berupa angka lebih dari 0.',
                    ["items.{$idx}.qty_ordered" => ['Qty harus berupa angka lebih dari 0.']]
                );
            }

            $item = $db->table('items')
                ->where('id', $itemId)
                ->where('item_type', 'FG')
                ->where('is_active', true)
                ->get()
                ->getRowArray();

            if ($item === null) {
                throw DomainValidationException::unprocessable('VAL-036', 'Item FG tidak ditemukan atau tidak aktif.');
            }

            // VAL-036: Satuan pesanan wajib terdaftar aktif pada item_unit_conversions
            $convRow = $db->table('item_unit_conversions')
                ->where('item_id', $itemId)
                ->where('unit_id', $unitId)
                ->where('is_active', true)
                ->get()
                ->getRowArray();

            if ($convRow === null || bccomp((string) $convRow['conversion_factor'], '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-036',
                    'Satuan pesanan tidak terdaftar atau tidak aktif untuk item ini.'
                );
            }

            $convFactor = $this->normalizeDecimal((string) $convRow['conversion_factor'], 4);
            $qtyBase = bcmul($qtyOrdered, $convFactor, 4);

            // FR-D1-05 & FR-D3-11: Ambil Estimasi HPP per 1 satuan dasar (PCS) dari D3
            $hppPerBaseUnit = $this->fetchLatestUnitHppFromD3($itemId);
            $hppPerSaleUnit = bcmul($hppPerBaseUnit, $convFactor, 2);

            // Ambil Margin Jual Standar aktif dari item_selling_prices
            $sellPriceRow = $db->table('item_selling_prices')
                ->where('item_id', $itemId)
                ->where('is_active', true)
                ->orderBy('effective_date', 'DESC')
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();

            $marginPct = $sellPriceRow !== null
                ? $this->normalizeDecimal((string) $sellPriceRow['standard_margin_pct'], 2)
                : '40.00';

            if (bccomp($marginPct, '0.00', 2) <= 0) {
                throw DomainValidationException::unprocessable('VAL-037', 'Harga harus berupa angka lebih dari 0.');
            }

            // Ambil Skema Diskon aktif (khusus item FG atau global item_id IS NULL)
            $schemeRow = $this->resolveActiveDiscountScheme($db, $itemId);
            $minMarginPct = $schemeRow !== null
                ? $this->normalizeDecimal((string) $schemeRow['min_margin_pct'], 2)
                : '15.00';
            $dangerAction = strtoupper((string) ($schemeRow['danger_zone_action'] ?? 'AUTO_CAP'));

            // Harga Jual Normal per satuan pesanan = (Estimasi HPP dasar × conversion_factor) × (1 + Margin Standar)
            $normalMultiplier = bcadd('1.0000', bcdiv($marginPct, '100', 4), 4);
            $baseUnitPrice = bcmul($hppPerSaleUnit, $normalMultiplier, 2);

            if (bccomp($baseUnitPrice, '0.00', 2) <= 0) {
                throw DomainValidationException::unprocessable('VAL-037', 'Harga harus berupa angka lebih dari 0.');
            }

            // Floor Price per satuan pesanan = estimated_hpp_unit_snapshot × (1 + Margin Minimum)
            $floorMultiplier = bcadd('1.0000', bcdiv($minMarginPct, '100', 4), 4);
            $floorPriceUnit = bcmul($hppPerSaleUnit, $floorMultiplier, 2);

            $lineGross = bcmul($qtyOrdered, $baseUnitPrice, 2);

            // Hitung Diskon Otomatis dari discount_schemes.tiers berdasarkan qty_ordered_base (PCS)
            $tierCalc = $this->calculateSchemeDiscount($schemeRow, $qtyBase, $baseUnitPrice, $convFactor);
            $rawDiscount = bccomp($tierCalc['total_discount'], $lineGross, 2) > 0
                ? $lineGross
                : $tierCalc['total_discount'];

            $rawNet = bcsub($lineGross, $rawDiscount, 2);
            $rawNetUnit = bcdiv($rawNet, $qtyOrdered, 2);

            $autocapAdj = '0.00';
            $finalDiscount = $rawDiscount;

            // Validasi Pengaman HPP 3 Zona (BR-16, VAL-038, VAL-039, VAL-040)
            if (bccomp($rawNetUnit, $hppPerSaleUnit, 2) < 0) {
                if ($dangerAction === 'AUTO_CAP') {
                    // VAL-040: Pangkas diskon otomatis ke Diskon Maksimal Aman (Floor Price)
                    $maxSafeDiscount = bcsub($lineGross, bcmul($qtyOrdered, $floorPriceUnit, 2), 2);
                    if (bccomp($maxSafeDiscount, '0.00', 2) < 0) {
                        $maxSafeDiscount = '0.00';
                    }
                    $autocapAdj = bcsub($rawDiscount, $maxSafeDiscount, 2);
                    $finalDiscount = $maxSafeDiscount;
                    $hasAutocap = true;
                } else {
                    // VAL-039: Hard Block — ditolak
                    $hasDanger = true;
                }
            }

            $lineNet = bcsub($lineGross, $finalDiscount, 2);
            $netUnitPrice = bcdiv($lineNet, $qtyOrdered, 2);

            if (bccomp($netUnitPrice, $hppPerSaleUnit, 2) < 0) {
                $itemZone = 'BAHAYA';
                $hasDanger = true;
            } elseif (bccomp($netUnitPrice, $floorPriceUnit, 2) < 0) {
                $itemZone = 'PERINGATAN';
                $hasWarning = true;
            } else {
                $itemZone = 'AMAN';
            }

            $grossAmount = bcadd($grossAmount, $lineGross, 2);
            $totalDiscount = bcadd($totalDiscount, $finalDiscount, 2);
            $netAmount = bcadd($netAmount, $lineNet, 2);
            $totalQtyBase = bcadd($totalQtyBase, $qtyBase, 4);

            $evaluated[] = [
                'item_id'                      => $itemId,
                'item_code'                    => (string) $item['code'],
                'item_name'                    => (string) $item['name'],
                'unit_id'                      => $unitId,
                'conversion_factor_snapshot'   => $convFactor,
                'qty_ordered'                  => $qtyOrdered,
                'qty_ordered_base'             => $qtyBase,
                'base_unit_price'              => $baseUnitPrice,
                'standard_margin_pct_snapshot' => $marginPct,
                'tiered_discount_amount'       => $finalDiscount,
                'auto_cap_adjustment'          => $autocapAdj,
                'net_unit_price'               => $netUnitPrice,
                'subtotal_net'                 => $lineNet,
                'estimated_hpp_unit_snapshot'  => $hppPerSaleUnit,
                'floor_price_snapshot'         => $floorPriceUnit,
                'hpp_zone'                     => $itemZone,
                'selling_price_id'             => $sellPriceRow !== null ? (int) $sellPriceRow['id'] : null,
                'discount_scheme_id'           => $schemeRow !== null ? (int) $schemeRow['id'] : null,
                'reject_price_scheme_id'       => null,
            ];
        }

        $docZone = $hasDanger ? 'BAHAYA' : ($hasWarning ? 'PERINGATAN' : 'AMAN');

        return [
            'items'                 => $evaluated,
            'gross_amount'          => $grossAmount,
            'total_discount_amount' => $totalDiscount,
            'net_amount'            => $netAmount,
            'total_qty_base'        => $totalQtyBase,
            'hpp_zone'              => $docZone,
            'has_autocap'           => $hasAutocap,
            'has_warning'           => $hasWarning,
            'has_danger'            => $hasDanger,
        ];
    }

    public function fetchLatestUnitHppFromD3(int $itemFgId): string
    {
        if (method_exists(\Config\Services::class, 'hppEstimate')) {
            $res = \Config\Services::hppEstimate()->getLatestUnitHpp($itemFgId);
            if (is_array($res) && isset($res['estimated_hpp_per_unit'])) {
                return $this->normalizeDecimal((string) $res['estimated_hpp_per_unit'], 2);
            }
        }

        $db = Database::connect();
        $bom = $db->table('bom_headers')
            ->where('item_fg_id', $itemFgId)
            ->where('is_active', true)
            ->orderBy('version', 'DESC')
            ->get()
            ->getRowArray();

        if ($bom === null) {
            throw DomainValidationException::unprocessable('VAL-056', 'Master BOM atau Preset Overhead untuk item ini belum tersedia.');
        }

        $lines = $db->table('bom_items bi')
            ->select('bi.qty_per_unit, bi.item_id')
            ->join('bom_levels bl', 'bl.id = bi.bom_level_id', 'inner')
            ->where('bl.bom_header_id', (int) $bom['id'])
            ->get()
            ->getResultArray();

        if ($lines === []) {
            throw DomainValidationException::unprocessable('VAL-056', 'Master BOM atau Preset Overhead untuk item ini belum tersedia.');
        }

        $totalHpp = '0.0000';
        foreach ($lines as $l) {
            $costRow = $db->table('item_standard_costs')
                ->where('item_id', (int) $l['item_id'])
                ->where('is_active', true)
                ->orderBy('effective_date', 'DESC')
                ->get()
                ->getRowArray();

            if ($costRow === null) {
                throw DomainValidationException::unprocessable(
                    'VAL-032b',
                    'Komponen BOM tidak aktif atau belum memiliki harga/tarif standar aktif.'
                );
            }

            $totalHpp = bcadd($totalHpp, bcmul((string) $l['qty_per_unit'], (string) $costRow['standard_cost'], 4), 4);
        }

        return bcadd($totalHpp, '0.00', 2);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveActiveDiscountScheme($db, int $itemId): ?array
    {
        if (! $db->tableExists('discount_schemes')) {
            return null;
        }

        $specific = $db->table('discount_schemes')
            ->where('item_id', $itemId)
            ->where('is_active', true)
            ->orderBy('id', 'ASC')
            ->get()
            ->getRowArray();

        if ($specific !== null) {
            return $specific;
        }

        return $db->table('discount_schemes')
            ->where('item_id IS NULL', null, false)
            ->where('is_active', true)
            ->orderBy('id', 'ASC')
            ->get()
            ->getRowArray();
    }

    /**
     * @param array<string, mixed>|null $schemeRow
     * @return array{total_discount: string}
     */
    private function calculateSchemeDiscount(?array $schemeRow, string $qtyBase, string $baseUnitPrice, string $convFactor): array
    {
        $tiers = [];
        $method = strtoupper((string) ($schemeRow['method'] ?? 'PROGRESIF'));

        if ($schemeRow !== null && isset($schemeRow['tiers'])) {
            $decoded = is_array($schemeRow['tiers'])
                ? $schemeRow['tiers']
                : (json_decode((string) $schemeRow['tiers'], true) ?: []);
            if (is_array($decoded)) {
                $tiers = $decoded;
            }
        }

        if ($tiers === []) {
            return ['total_discount' => '0.00'];
        }

        $unitPriceBase = bcdiv($baseUnitPrice, $convFactor, 4);
        $totalDiscount = '0.00';

        // ALL_UNIT (Flat Volume): 1 persentase berlaku untuk seluruh unit
        if ($method === 'ALL_UNIT') {
            $matchedPct = '0.00';
            foreach ($tiers as $t) {
                $min = $this->normalizeDecimal((string) ($t['min_qty'] ?? $t['min_qty_base'] ?? '0'), 4);
                $maxRaw = $t['max_qty'] ?? $t['max_qty_base'] ?? null;
                $max = ($maxRaw !== null && $maxRaw !== '') ? $this->normalizeDecimal((string) $maxRaw, 4) : null;
                $pct = $this->normalizeDecimal((string) ($t['discount_pct'] ?? '0'), 2);

                if (bccomp($qtyBase, $min, 4) >= 0 && ($max === null || bccomp($qtyBase, $max, 4) <= 0)) {
                    $matchedPct = $pct;
                }
            }
            $totalDiscount = bcmul(bcmul($qtyBase, $unitPriceBase, 4), bcdiv($matchedPct, '100', 4), 2);
            return ['total_discount' => $totalDiscount];
        }

        // PROGRESIF (Graduated Tier): berlaku bertingkat pada unit di tiap lapisan tier
        foreach ($tiers as $t) {
            $min = $this->normalizeDecimal((string) ($t['min_qty'] ?? $t['min_qty_base'] ?? '0'), 4);
            $maxRaw = $t['max_qty'] ?? $t['max_qty_base'] ?? null;
            $max = ($maxRaw !== null && $maxRaw !== '') ? $this->normalizeDecimal((string) $maxRaw, 4) : null;
            $pct = $this->normalizeDecimal((string) ($t['discount_pct'] ?? '0'), 2);

            $lowerBound = bccomp($min, '0.0000', 4) > 0 ? bcsub($min, '1.0000', 4) : '0.0000';
            if (bccomp($qtyBase, $lowerBound, 4) <= 0) {
                continue;
            }

            $upper = ($max !== null && bccomp($qtyBase, $max, 4) > 0) ? $max : $qtyBase;
            $sliceQty = bcsub($upper, $lowerBound, 4);
            if (bccomp($sliceQty, '0.0000', 4) <= 0) {
                continue;
            }

            $sliceGross = bcmul($sliceQty, $unitPriceBase, 4);
            $sliceDisc = bcmul($sliceGross, bcdiv($pct, '100', 4), 2);
            $totalDiscount = bcadd($totalDiscount, $sliceDisc, 2);
        }

        return ['total_discount' => $totalDiscount];
    }

    private function normalizeDecimal(string $value, int $scale): string
    {
        $clean = trim(str_replace(',', '.', $value));
        if ($clean === '' || ! is_numeric($clean)) {
            return bcadd('0', '0', $scale);
        }
        return bcadd($clean, '0', $scale);
    }
}
