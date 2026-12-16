<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Modules\D1\Exceptions\DomainValidationException;
use Config\Database;

class SalesOrderPricingService
{
    private const MIN_FLOOR_MARGIN_RATIO = '1.1500'; // Margin min. 15% untuk Floor Price
    private const DEFAULT_NORMAL_MARGIN  = '0.4000'; // Margin standar 40% jika master margin belum diatur

    /**
     * Menghitung harga normal, diskon bertingkat progresif berbasis PCS,
     * pengaman Auto-Cap (VAL-040), Zona Peringatan (VAL-038), & Hard Block Zona Bahaya (VAL-039).
     *
     * @param array<int, array<string, mixed>> $rawLines
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   subtotal_gross: string,
     *   total_discount: string,
     *   total_net: string,
     *   total_qty_base: string,
     *   document_zone: string,
     *   has_autocap: bool,
     *   has_warning: bool,
     *   has_danger: bool
     * }
     */
    public function evaluateRegulerOrder(array $rawLines): array
    {
        if ($rawLines === []) {
            throw DomainValidationException::unprocessable('VAL-035', 'Minimal satu item Finished Goods (FG) wajib diisi.');
        }

        $db = Database::connect();
        $evaluated = [];
        $subtotalGross = '0.00';
        $totalDiscount = '0.00';
        $totalNet = '0.00';
        $totalQtyBase = '0.0000';

        $hasAutocap = false;
        $hasWarning = false;
        $hasDanger = false;

        foreach ($rawLines as $idx => $line) {
            $itemId = (int) ($line['item_id'] ?? 0);
            $unitId = (int) ($line['unit_id'] ?? 0);
            $qtyOrdered = $this->normalizeDecimal((string) ($line['qty_ordered'] ?? '0'), 4);

            if ($itemId <= 0 || $unitId <= 0 || bccomp($qtyOrdered, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-036',
                    'Item FG, satuan jual, dan kuantitas (> 0) wajib diisi dengan benar.',
                    ["items.{$idx}.qty_ordered" => ['Kuantitas harus lebih dari 0.']]
                );
            }

            $item = $db->table('items')->where('id', $itemId)->where('item_type', 'FG')->get()->getRowArray();
            if ($item === null) {
                throw DomainValidationException::unprocessable('VAL-036', 'Item yang dipilih bukan Finished Goods (FG) aktif.');
            }

            $convFactor = $this->resolveConversionFactor($db, $itemId, $unitId);
            $qtyBase = bcmul($qtyOrdered, $convFactor, 4);

            // API-19: Estimasi HPP per 1 satuan dasar (PCS) dari D3
            $hppPerBaseUnit = $this->fetchLatestUnitHppFromD3($itemId);
            $hppPerSaleUnit = bcmul($hppPerBaseUnit, $convFactor, 2);

            $marginRatio = $this->resolveStandardMarginRatio($db, $itemId);
            $normalMultiplier = bcadd('1.0000', $marginRatio, 4);

            // Harga Jual Normal = (Estimasi HPP dasar x Konversi Satuan) x (1 + Margin Standar)
            $normalPriceBase = bcmul($hppPerBaseUnit, $normalMultiplier, 2);
            $normalPriceSaleUnit = bcmul($normalPriceBase, $convFactor, 2);

            // Floor Price (Margin Min. 15%)
            $floorPriceBase = bcmul($hppPerBaseUnit, self::MIN_FLOOR_MARGIN_RATIO, 2);
            $floorPriceSaleUnit = bcmul($floorPriceBase, $convFactor, 2);

            $lineGross = bcmul($qtyOrdered, $normalPriceSaleUnit, 2);

            // Diskon bertingkat progresif berbasis total PCS + promo manual opsional
            $tierCalc = $this->calculateProgressiveTierDiscount($db, $qtyBase, $normalPriceBase);
            $manualDiscount = $this->normalizeDecimal((string) ($line['manual_discount'] ?? '0'), 2);
            if (bccomp($manualDiscount, '0.00', 2) < 0) {
                $manualDiscount = '0.00';
            }

            $rawDiscount = bcadd($tierCalc['total_discount'], $manualDiscount, 2);
            if (bccomp($rawDiscount, $lineGross, 2) > 0) {
                $rawDiscount = $lineGross;
            }

            $autoCapEnabled = ! empty($line['auto_cap_enabled']);
            $maxSafeDiscount = bcsub($lineGross, bcmul($qtyOrdered, $floorPriceSaleUnit, 2), 2);
            if (bccomp($maxSafeDiscount, '0.00', 2) < 0) {
                $maxSafeDiscount = '0.00';
            }

            $autocapAdjustment = '0.00';
            $finalDiscount = $rawDiscount;

            if ($autoCapEnabled && bccomp($rawDiscount, $maxSafeDiscount, 2) > 0) {
                $autocapAdjustment = bcsub($rawDiscount, $maxSafeDiscount, 2);
                $finalDiscount = $maxSafeDiscount;
                $hasAutocap = true;
            }

            $lineNet = bcsub($lineGross, $finalDiscount, 2);
            $netPriceSaleUnit = bcdiv($lineNet, $qtyOrdered, 2);
            $netPriceBaseUnit = bcdiv($lineNet, $qtyBase, 2);

            // Klasifikasi 3 Zona HPP
            if (bccomp($netPriceBaseUnit, $hppPerBaseUnit, 2) < 0) {
                $itemZone = 'ZONA_BAHAYA';
                $hasDanger = true;
            } elseif (bccomp($netPriceBaseUnit, $floorPriceBase, 2) < 0) {
                $itemZone = 'ZONA_PERINGATAN';
                $hasWarning = true;
            } else {
                $itemZone = $autocapAdjustment !== '0.00' ? 'AUTO_CAP_AKTIF' : 'ZONA_AMAN';
            }

            $subtotalGross = bcadd($subtotalGross, $lineGross, 2);
            $totalDiscount = bcadd($totalDiscount, $finalDiscount, 2);
            $totalNet = bcadd($totalNet, $lineNet, 2);
            $totalQtyBase = bcadd($totalQtyBase, $qtyBase, 4);

            $evaluated[] = [
                'item_id'                     => $itemId,
                'item_sku'                    => (string) $item['sku'],
                'item_name'                   => (string) $item['name'],
                'unit_id'                     => $unitId,
                'conversion_factor_snapshot'  => $convFactor,
                'qty_ordered'                 => $qtyOrdered,
                'qty_ordered_base'            => $qtyBase,
                'hpp_unit_snapshot'           => $hppPerBaseUnit,
                'hpp_sale_unit'               => $hppPerSaleUnit,
                'margin_pct_snapshot'         => bcmul($marginRatio, '100', 2),
                'floor_price_unit_snapshot'   => $floorPriceBase,
                'floor_price_sale_unit'       => $floorPriceSaleUnit,
                'normal_price_unit_snapshot'  => $normalPriceBase,
                'normal_price_sale_unit'      => $normalPriceSaleUnit,
                'discount_tier_amount'        => $rawDiscount,
                'discount_autocap_adjustment' => $autocapAdjustment,
                'discount_final_amount'       => $finalDiscount,
                'net_unit_price'              => $netPriceSaleUnit,
                'net_base_price'              => $netPriceBaseUnit,
                'line_subtotal_gross'         => $lineGross,
                'line_subtotal_net'           => $lineNet,
                'item_zone'                   => $itemZone,
                'breakdown'                   => [
                    'tiers'              => $tierCalc['tiers'],
                    'raw_discount'       => $rawDiscount,
                    'autocap_adjustment' => $autocapAdjustment,
                    'max_safe_discount'  => $maxSafeDiscount,
                    'final_discount'     => $finalDiscount,
                ],
            ];
        }

        $docZone = $hasDanger
            ? 'ZONA_BAHAYA'
            : ($hasWarning ? 'ZONA_PERINGATAN' : ($hasAutocap ? 'AUTO_CAP_AKTIF' : 'ZONA_AMAN'));

        return [
            'items'          => $evaluated,
            'subtotal_gross' => $subtotalGross,
            'total_discount' => $totalDiscount,
            'total_net'      => $totalNet,
            'total_qty_base' => $totalQtyBase,
            'document_zone'  => $docZone,
            'has_autocap'    => $hasAutocap,
            'has_warning'    => $hasWarning,
            'has_danger'     => $hasDanger,
        ];
    }

    /**
     * API-19: Mengambil Estimasi HPP Terbaru real-time per 1 satuan dasar (PCS) dari D3.
     */
    public function fetchLatestUnitHppFromD3(int $itemFgId): string
    {
        if (method_exists(\Config\Services::class, 'hppEstimate')) {
            $res = \Config\Services::hppEstimate()->getLatestUnitHpp($itemFgId);
            if (is_array($res) && isset($res['estimated_hpp_per_unit'])) {
                return $this->normalizeDecimal((string) $res['estimated_hpp_per_unit'], 2);
            }
        }

        $db = Database::connect();
        if (! $db->tableExists('bom_headers') || ! $db->tableExists('bom_items') || ! $db->tableExists('item_standard_costs')) {
            throw DomainValidationException::unprocessable(
                'VAL-056',
                'FG belum memiliki Master BOM aktif atau estimasi HPP dari D3 belum tersedia.'
            );
        }

        $bom = $db->table('bom_headers')
            ->where('item_fg_id', $itemFgId)
            ->where('is_active', true)
            ->orderBy('version', 'DESC')
            ->get()
            ->getRowArray();

        if ($bom === null) {
            throw DomainValidationException::unprocessable('VAL-056', 'FG belum memiliki Master BOM aktif.');
        }

        $lines = $db->table('bom_items bi')
            ->select('bi.qty_per_unit, bi.item_id')
            ->join('bom_levels bl', 'bl.id = bi.bom_level_id', 'inner')
            ->where('bl.bom_header_id', (int) $bom['id'])
            ->get()
            ->getResultArray();

        if ($lines === []) {
            throw DomainValidationException::unprocessable('VAL-056', 'Detail komponen Master BOM aktif masih kosong.');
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
                    'Ada komponen RM/JASA pada Master BOM yang belum memiliki harga standar aktif.'
                );
            }

            $lineCost = bcmul((string) $l['qty_per_unit'], (string) $costRow['standard_cost'], 4);
            $totalHpp = bcadd($totalHpp, $lineCost, 4);
        }

        return bcadd($totalHpp, '0.00', 2);
    }

    private function resolveConversionFactor($db, int $itemId, int $unitId): string
    {
        if ($db->tableExists('item_unit_conversions')) {
            $row = $db->table('item_unit_conversions')
                ->where('item_id', $itemId)
                ->where('unit_id', $unitId)
                ->where('is_active', true)
                ->get()
                ->getRowArray();

            if ($row !== null && bccomp((string) $row['conversion_factor'], '0', 4) > 0) {
                return $this->normalizeDecimal((string) $row['conversion_factor'], 4);
            }
        }

        return '1.0000';
    }

    private function resolveStandardMarginRatio($db, int $itemId): string
    {
        if ($db->tableExists('item_selling_prices')) {
            $row = $db->table('item_selling_prices')
                ->where('item_id', $itemId)
                ->where('is_active', true)
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();

            if ($row !== null && isset($row['margin_pct'])) {
                return bcdiv((string) $row['margin_pct'], '100', 4);
            }
        }

        return self::DEFAULT_NORMAL_MARGIN;
    }

    /**
     * @return array{tiers: array<int, array<string, string>>, total_discount: string}
     */
    private function calculateProgressiveTierDiscount($db, string $qtyBase, string $normalPriceBase): array
    {
        $schemes = [];
        if ($db->tableExists('discount_schemes')) {
            $schemes = $db->table('discount_schemes')
                ->where('is_active', true)
                ->orderBy('min_qty_base', 'ASC')
                ->get()
                ->getResultArray();
        }

        if ($schemes === []) {
            $schemes = [
                ['label' => 'Tier 1 (0–1.000 PCS)', 'min_qty_base' => '0.0000', 'max_qty_base' => '1000.0000', 'discount_pct' => '0.00'],
                ['label' => 'Tier 2 (1.001–2.000 PCS)', 'min_qty_base' => '1000.0000', 'max_qty_base' => '2000.0000', 'discount_pct' => '3.00'],
                ['label' => 'Tier 3 (> 2.000 PCS)', 'min_qty_base' => '2000.0000', 'max_qty_base' => null, 'discount_pct' => '5.00'],
            ];
        }

        $tiers = [];
        $totalDiscount = '0.00';

        foreach ($schemes as $sc) {
            $min = $this->normalizeDecimal((string) ($sc['min_qty_base'] ?? '0'), 4);
            $max = isset($sc['max_qty_base']) && $sc['max_qty_base'] !== '' && $sc['max_qty_base'] !== null
                ? $this->normalizeDecimal((string) $sc['max_qty_base'], 4)
                : null;
            $pct = $this->normalizeDecimal((string) ($sc['discount_pct'] ?? '0'), 2);

            if (bccomp($qtyBase, $min, 4) <= 0) {
                continue;
            }

            $upper = ($max !== null && bccomp($qtyBase, $max, 4) > 0) ? $max : $qtyBase;
            $sliceQty = bcsub($upper, $min, 4);
            if (bccomp($sliceQty, '0.0000', 4) <= 0) {
                continue;
            }

            $sliceGross = bcmul($sliceQty, $normalPriceBase, 4);
            $sliceDisc = bcmul($sliceGross, bcdiv($pct, '100', 4), 2);
            $totalDiscount = bcadd($totalDiscount, $sliceDisc, 2);

            $tiers[] = [
                'label'        => (string) ($sc['label'] ?? $sc['name'] ?? 'Tier Diskon'),
                'pct'          => $pct,
                'slice_qty'    => $sliceQty,
                'unit_price'   => $normalPriceBase,
                'discount_amt' => $sliceDisc,
            ];
        }

        return ['tiers' => $tiers, 'total_discount' => $totalDiscount];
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
