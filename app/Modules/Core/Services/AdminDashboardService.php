<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\D3\HppEstimateServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Real-time Dashboard Service for Admin Master Data (role_code = 'admin_master', domain = 'SYS').
 */
class AdminDashboardService
{
    private const DONUT_CIRCUMFERENCE = 376.99;

    private BaseConnection $db;
    private ?HppEstimateServiceInterface $hppEstimate;

    public function __construct(
        ?BaseConnection $db = null,
        ?HppEstimateServiceInterface $hppEstimate = null
    ) {
        $this->db          = $db ?? Database::connect();
        $this->hppEstimate = $hppEstimate;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDashboardData(): array
    {
        $kpis             = $this->buildKpis();
        $securityDonut    = $this->buildSecurityDonut();
        $rolePermissions  = $this->buildRolePermissionsChart();
        $pricingStructure = $this->buildPricingStructure();
        $itemComposition  = $this->buildItemComposition();
        $warehouseLocs    = $this->buildWarehouseLocations();
        $actionItems      = $this->buildActionItems();
        $masterSummary    = $this->buildMasterSummary($kpis);
        $roleDistribution = $this->buildRoleDistribution();
        $recentActivities = $this->buildRecentActivities();

        return [
            'kpis'                => $kpis,
            'security_donut'      => $securityDonut,
            'role_permissions'    => $rolePermissions,
            'pricing_structure'   => $pricingStructure,
            'item_composition'    => $itemComposition,
            'warehouse_locations' => $warehouseLocs,
            'action_items'        => $actionItems,
            'master_summary'      => $masterSummary,
            'role_distribution'   => $roleDistribution,
            'recent_activities'   => $recentActivities,
            'notif_count'         => (int) ($actionItems['total'] ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildKpis(): array
    {
        $userRow = $this->safeRow(
            <<<'SQL'
            SELECT
                COUNT(*) AS total_count,
                COUNT(*) FILTER (WHERE is_active = TRUE) AS active_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND mfa_enabled = TRUE) AS mfa_active_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND mfa_enabled = FALSE) AS pending_pin_count,
                COUNT(*) FILTER (WHERE locked_until IS NOT NULL AND locked_until > NOW()) AS locked_count
            FROM users
            SQL
        );

        $itemRow = $this->safeRow(
            <<<'SQL'
            SELECT
                COUNT(*) AS total_count,
                COUNT(*) FILTER (WHERE is_active = TRUE) AS active_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND item_type = 'FG') AS fg_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND item_type = 'RM') AS rm_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND item_type = 'JASA') AS jasa_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND item_type = 'QC_CONSUMABLE') AS qc_consumable_count
            FROM items
            SQL
        );

        $unitRow = $this->safeRow(
            <<<'SQL'
            SELECT
                COUNT(*) AS total_count,
                COUNT(*) FILTER (WHERE is_active = TRUE) AS active_count
            FROM units
            SQL
        );

        $convRow = $this->safeRow(
            <<<'SQL'
            SELECT
                COUNT(*) FILTER (WHERE is_active = TRUE) AS active_count
            FROM item_unit_conversions
            SQL
        );

        $salesUnits = $this->safeRows(
            <<<'SQL'
            SELECT DISTINCT u.name
            FROM item_unit_conversions c
            JOIN units u ON u.id = c.unit_id
            WHERE c.is_active = TRUE AND UPPER(u.code) <> 'PCS'
            ORDER BY u.name ASC
            SQL
        );

        $qcRow = $this->safeRow(
            <<<'SQL'
            SELECT
                COUNT(*) AS total_count,
                COUNT(*) FILTER (WHERE is_active = TRUE) AS active_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND inspection_stage IN ('WO_L1', 'WO_L2', 'WO_L3', 'WO_QC')) AS wo_line_count,
                COUNT(*) FILTER (WHERE is_active = TRUE AND inspection_stage = 'FINAL_IR') AS final_ir_count,
                COUNT(DISTINCT inspection_stage) FILTER (WHERE is_active = TRUE) AS stage_count
            FROM qc_parameters
            SQL
        );

        return [
            'users' => [
                'total_count'       => (int) ($userRow['total_count'] ?? 0),
                'active_count'      => (int) ($userRow['active_count'] ?? 0),
                'mfa_active_count'  => (int) ($userRow['mfa_active_count'] ?? 0),
                'pending_pin_count' => (int) ($userRow['pending_pin_count'] ?? 0),
                'locked_count'      => (int) ($userRow['locked_count'] ?? 0),
            ],
            'items' => [
                'total_count'         => (int) ($itemRow['total_count'] ?? 0),
                'active_count'        => (int) ($itemRow['active_count'] ?? 0),
                'fg_count'            => (int) ($itemRow['fg_count'] ?? 0),
                'rm_count'            => (int) ($itemRow['rm_count'] ?? 0),
                'jasa_count'          => (int) ($itemRow['jasa_count'] ?? 0),
                'qc_consumable_count' => (int) ($itemRow['qc_consumable_count'] ?? 0),
            ],
            'units' => [
                'total_count'             => (int) ($unitRow['total_count'] ?? 0),
                'active_count'            => (int) ($unitRow['active_count'] ?? 0),
                'conversion_active_count' => (int) ($convRow['active_count'] ?? 0),
                'sales_unit_names'        => array_values(array_map(static fn(array $r): string => (string) $r['name'], $salesUnits)),
            ],
            'qc_parameters' => [
                'total_count'    => (int) ($qcRow['total_count'] ?? 0),
                'active_count'   => (int) ($qcRow['active_count'] ?? 0),
                'wo_line_count'  => (int) ($qcRow['wo_line_count'] ?? 0),
                'final_ir_count' => (int) ($qcRow['final_ir_count'] ?? 0),
                'stage_count'    => (int) ($qcRow['stage_count'] ?? 0),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSecurityDonut(): array
    {
        $row = $this->safeRow(
            <<<'SQL'
            SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (
                    WHERE is_active = TRUE
                      AND (locked_until IS NULL OR locked_until <= NOW())
                      AND mfa_enabled = TRUE
                ) AS mfa_active,
                COUNT(*) FILTER (
                    WHERE is_active = TRUE
                      AND (locked_until IS NULL OR locked_until <= NOW())
                      AND mfa_enabled = FALSE
                ) AS first_login,
                COUNT(*) FILTER (
                    WHERE is_active = FALSE
                       OR (locked_until IS NOT NULL AND locked_until > NOW())
                ) AS inactive_locked
            FROM users
            SQL
        );

        $total          = (int) ($row['total'] ?? 0);
        $mfaActive      = (int) ($row['mfa_active'] ?? 0);
        $firstLogin     = (int) ($row['first_login'] ?? 0);
        $inactiveLocked = (int) ($row['inactive_locked'] ?? 0);

        $pct = static fn(int $part) => $total > 0 ? round(($part / $total) * 100, 1) : 0.0;
        $len = static fn(int $part) => $total > 0 ? round(($part / $total) * self::DONUT_CIRCUMFERENCE, 2) : 0.0;

        $mfaLen      = $len($mfaActive);
        $firstLen    = $len($firstLogin);
        $inactiveLen = $len($inactiveLocked);

        return [
            'total'                  => $total,
            'circumference'          => self::DONUT_CIRCUMFERENCE,
            'mfa_active'             => $mfaActive,
            'mfa_active_pct'         => $pct($mfaActive),
            'mfa_active_len'         => $mfaLen,
            'first_login'            => $firstLogin,
            'first_login_pct'        => $pct($firstLogin),
            'first_login_len'        => $firstLen,
            'first_login_offset'     => -$mfaLen,
            'inactive_locked'        => $inactiveLocked,
            'inactive_locked_pct'    => $pct($inactiveLocked),
            'inactive_locked_len'    => $inactiveLen,
            'inactive_locked_offset' => -($mfaLen + $firstLen),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRolePermissionsChart(): array
    {
        $permRow = $this->safeRow('SELECT COUNT(*) AS cnt FROM permissions');
        $totalPermissions = max(1, (int) ($permRow['cnt'] ?? 0));

        $rows = $this->safeRows(
            <<<'SQL'
            SELECT
                r.id,
                r.code,
                r.name,
                COUNT(DISTINCT rp.permission_id) AS perm_count
            FROM roles r
            LEFT JOIN role_permissions rp ON rp.role_id = r.id
            GROUP BY r.id
            ORDER BY perm_count DESC, r.id ASC
            SQL
        );

        $roles = [];
        foreach ($rows as $r) {
            $count = (int) ($r['perm_count'] ?? 0);
            $roles[] = [
                'id'         => (int) $r['id'],
                'code'       => (string) $r['code'],
                'name'       => (string) $r['name'],
                'perm_count' => $count,
                'width_pct'  => min(100.0, round(($count / $totalPermissions) * 100, 1)),
            ];
        }

        return [
            'total_permissions' => (int) ($permRow['cnt'] ?? 0),
            'roles'             => $roles,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPricingStructure(): array
    {
        $fgItems = $this->safeRows(
            <<<'SQL'
            SELECT i.id, i.code, i.name
            FROM items i
            WHERE i.item_type = 'FG' AND i.is_active = TRUE
            ORDER BY i.code ASC
            SQL
        );

        $margins = [];
        foreach ($this->safeRows('SELECT item_id, standard_margin_pct FROM item_selling_prices WHERE is_active = TRUE') as $row) {
            $margins[(int) $row['item_id']] = bcadd((string) $row['standard_margin_pct'], '0', 2);
        }

        $rejectPrices = [];
        foreach ($this->safeRows('SELECT item_id, reject_price FROM reject_price_schemes WHERE is_active = TRUE') as $row) {
            $rejectPrices[(int) $row['item_id']] = bcadd((string) $row['reject_price'], '0', 2);
        }

        $discountSchemes = $this->safeRows(
            'SELECT item_id, min_margin_pct FROM discount_schemes WHERE is_active = TRUE ORDER BY id ASC'
        );
        $globalMinMargin = null;
        $itemMinMargins  = [];
        foreach ($discountSchemes as $ds) {
            $pct = bcadd((string) $ds['min_margin_pct'], '0', 2);
            if ($ds['item_id'] === null) {
                $globalMinMargin ??= $pct;
            } else {
                $itemMinMargins[(int) $ds['item_id']] ??= $pct;
            }
        }

        $series   = [];
        $maxValue = '0.00';

        foreach ($fgItems as $fg) {
            $fgId = (int) $fg['id'];

            $materialCost = '0.00';
            $overheadCost = '0.00';
            $hppUnit      = '0.00';
            $hasBom       = false;

            try {
                $hppService = $this->hppEstimate ?? Services::hppEstimate();
                $estimate   = $hppService->getLatestUnitHpp($fgId);
                $hasBom     = true;
                $hppUnit    = bcadd((string) ($estimate['estimated_hpp_per_unit'] ?? '0'), '0', 2);

                foreach ((array) ($estimate['requirements'] ?? []) as $req) {
                    $sub = bcadd((string) ($req['subtotal'] ?? '0'), '0', 2);
                    if (strtoupper((string) ($req['item_type'] ?? '')) === 'JASA') {
                        $overheadCost = bcadd($overheadCost, $sub, 2);
                    } else {
                        $materialCost = bcadd($materialCost, $sub, 2);
                    }
                }

                $sumParts = bcadd($materialCost, $overheadCost, 2);
                if (bccomp($hppUnit, $sumParts, 2) !== 0 && bccomp($hppUnit, '0.00', 2) > 0) {
                    $diff = bcsub($hppUnit, $materialCost, 2);
                    if (bccomp($diff, '0.00', 2) >= 0) {
                        $overheadCost = $diff;
                    }
                }
            } catch (Throwable) {
                $hasBom = false;
            }

            $marginPct    = $margins[$fgId] ?? null;
            $normalPrice  = ($hasBom && $marginPct !== null)
                ? bcmul($hppUnit, bcadd('1', bcdiv($marginPct, '100', 6), 6), 2)
                : '0.00';

            $minMarginPct = $itemMinMargins[$fgId] ?? $globalMinMargin ?? '15.00';
            $floorPrice   = $hasBom
                ? bcmul($hppUnit, bcadd('1', bcdiv($minMarginPct, '100', 6), 6), 2)
                : '0.00';

            $rejectPrice  = $rejectPrices[$fgId] ?? '0.00';

            foreach ([$hppUnit, $normalPrice, $floorPrice, $rejectPrice] as $candidate) {
                if (bccomp($candidate, $maxValue, 2) > 0) {
                    $maxValue = $candidate;
                }
            }

            $series[] = [
                'item_id'       => $fgId,
                'item_code'     => (string) $fg['code'],
                'item_name'     => (string) $fg['name'],
                'has_bom'       => $hasBom,
                'material_cost' => $materialCost,
                'overhead_cost' => $overheadCost,
                'hpp_unit'      => $hppUnit,
                'margin_pct'    => $marginPct,
                'normal_price'  => $normalPrice,
                'min_margin_pct'=> $minMarginPct,
                'floor_price'   => $floorPrice,
                'reject_price'  => $rejectPrice,
            ];
        }

        $maxFloat = (float) $maxValue;
        if ($maxFloat <= 0) {
            $chartMax = 12000;
        } else {
            $padded   = $maxFloat * 1.15;
            $stepRaw  = $padded / 4;
            $step     = (int) (ceil($stepRaw / 1000) * 1000);
            $chartMax = max(4000, $step * 4);
        }

        return [
            'items'     => $series,
            'chart_max' => $chartMax,
            'grid_step' => (int) ($chartMax / 4),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildItemComposition(): array
    {
        $row = $this->safeRow(
            <<<'SQL'
            SELECT
                COUNT(*) FILTER (WHERE is_active = TRUE) AS total,
                COUNT(*) FILTER (WHERE is_active = TRUE AND item_type = 'FG') AS fg,
                COUNT(*) FILTER (WHERE is_active = TRUE AND item_type = 'RM') AS rm,
                COUNT(*) FILTER (WHERE is_active = TRUE AND item_type = 'JASA') AS jasa,
                COUNT(*) FILTER (WHERE is_active = TRUE AND item_type = 'QC_CONSUMABLE') AS qc
            FROM items
            SQL
        );

        $total = (int) ($row['total'] ?? 0);
        $fg    = (int) ($row['fg'] ?? 0);
        $rm    = (int) ($row['rm'] ?? 0);
        $jasa  = (int) ($row['jasa'] ?? 0);
        $qc    = (int) ($row['qc'] ?? 0);

        $pct = static fn(int $cnt): float => $total > 0 ? round(($cnt / $total) * 100, 1) : 0.0;

        return [
            'total'    => $total,
            'fg'       => $fg,
            'fg_pct'   => $pct($fg),
            'rm'       => $rm,
            'rm_pct'   => $pct($rm),
            'jasa'     => $jasa,
            'jasa_pct' => $pct($jasa),
            'qc'       => $qc,
            'qc_pct'   => $pct($qc),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildWarehouseLocations(): array
    {
        $rows = $this->safeRows(
            <<<'SQL'
            SELECT
                w.id,
                w.code,
                w.name,
                COUNT(wl.id) FILTER (WHERE wl.is_active = TRUE) AS location_count
            FROM warehouses w
            LEFT JOIN warehouse_locations wl ON wl.warehouse_id = w.id
            WHERE w.is_active = TRUE
            GROUP BY w.id
            ORDER BY CASE w.code
                WHEN 'WH-RM' THEN 1
                WHEN 'WH-PROD' THEN 2
                WHEN 'WH-FG' THEN 3
                WHEN 'WH-DEFECT' THEN 4
                ELSE 5
            END, w.id ASC
            SQL
        );

        $maxLocs   = 1;
        $totalLocs = 0;
        foreach ($rows as $r) {
            $cnt = (int) ($r['location_count'] ?? 0);
            $totalLocs += $cnt;
            if ($cnt > $maxLocs) {
                $maxLocs = $cnt;
            }
        }

        $colors = [
            'WH-RM'     => '#E07A15',
            'WH-PROD'   => '#F9B115',
            'WH-FG'     => '#15803D',
            'WH-DEFECT' => '#64748B',
        ];

        $warehouses = [];
        foreach ($rows as $r) {
            $code = (string) $r['code'];
            $cnt  = (int) ($r['location_count'] ?? 0);
            $warehouses[] = [
                'id'             => (int) $r['id'],
                'code'           => $code,
                'name'           => (string) $r['name'],
                'location_count' => $cnt,
                'width_pct'      => round(($cnt / $maxLocs) * 100, 1),
                'color'          => $colors[$code] ?? '#1D4ED8',
            ];
        }

        return [
            'warehouses'       => $warehouses,
            'total_warehouses' => count($warehouses),
            'total_locations'  => $totalLocs,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildActionItems(): array
    {
        $items = [];

        // 1. FG aktif tanpa Margin Standar aktif
        $missingMargins = $this->safeRows(
            <<<'SQL'
            SELECT i.id, i.code, i.name
            FROM items i
            WHERE i.item_type = 'FG'
              AND i.is_active = TRUE
              AND NOT EXISTS (
                  SELECT 1 FROM item_selling_prices sp
                  WHERE sp.item_id = i.id AND sp.is_active = TRUE
              )
            ORDER BY i.code ASC
            SQL
        );

        foreach ($missingMargins as $fg) {
            $items[] = [
                'category'     => 'master',
                'type_label'   => 'Margin Jual Standar',
                'code'         => (string) $fg['code'],
                'subject'      => (string) $fg['name'],
                'description'  => 'Belum memiliki Margin Jual Standar aktif sehingga belum dapat dipakai di Sales Order',
                'status_label' => 'Belum Lengkap',
                'status_chip'  => 'jfn-chip-amber',
                'action_label' => 'Lengkapi →',
                'action_url'   => site_url('master/selling-prices/create?item_id=' . (int) $fg['id']),
                'action_type'  => 'link',
                'btn_class'    => 'btn-jfn-secondary btn-jfn-sm',
            ];
        }

        // 2. RM / JASA aktif tanpa Harga Standar aktif
        $missingCosts = $this->safeRows(
            <<<'SQL'
            SELECT i.id, i.code, i.name, i.item_type
            FROM items i
            WHERE i.item_type IN ('RM', 'JASA')
              AND i.is_active = TRUE
              AND NOT EXISTS (
                  SELECT 1 FROM item_standard_costs sc
                  WHERE sc.item_id = i.id AND sc.is_active = TRUE
              )
            ORDER BY i.item_type ASC, i.code ASC
            SQL
        );

        foreach ($missingCosts as $item) {
            $items[] = [
                'category'     => 'master',
                'type_label'   => 'Harga Standar ' . (string) $item['item_type'],
                'code'         => (string) $item['code'],
                'subject'      => (string) $item['name'],
                'description'  => 'Belum memiliki tarif Harga Standar aktif untuk perhitungan Estimasi HPP',
                'status_label' => 'Belum Diatur',
                'status_chip'  => 'jfn-chip-amber',
                'action_label' => 'Atur Harga →',
                'action_url'   => site_url('master/standard-costs/create?item_id=' . (int) $item['id']),
                'action_type'  => 'link',
                'btn_class'    => 'btn-jfn-secondary btn-jfn-sm',
            ];
        }

        // 3. Akun terkunci (locked_until > NOW())
        $lockedUsers = $this->safeRows(
            <<<'SQL'
            SELECT u.id, u.full_name, u.username
            FROM users u
            WHERE u.locked_until IS NOT NULL AND u.locked_until > NOW()
            ORDER BY u.locked_until DESC
            SQL
        );

        foreach ($lockedUsers as $u) {
            $items[] = [
                'category'     => 'security',
                'type_label'   => 'Keamanan Akun',
                'code'         => (string) $u['username'],
                'subject'      => (string) $u['full_name'],
                'description'  => 'Akun terkunci sementara setelah beberapa kali gagal memasukkan kata sandi atau MFA',
                'status_label' => 'Terkunci',
                'status_chip'  => 'jfn-chip-red',
                'action_label' => 'Buka Kunci',
                'action_url'   => site_url('admin/users/' . (int) $u['id'] . '/unlock'),
                'action_type'  => 'post',
                'btn_class'    => 'btn-jfn-danger-outline btn-jfn-sm',
            ];
        }

        // 4. Akun aktif baru belum set PIN (mfa_enabled = false)
        $pendingPinUsers = $this->safeRows(
            <<<'SQL'
            SELECT u.id, u.full_name, u.username
            FROM users u
            WHERE u.is_active = TRUE
              AND u.mfa_enabled = FALSE
              AND (u.locked_until IS NULL OR u.locked_until <= NOW())
            ORDER BY u.id DESC
            SQL
        );

        foreach ($pendingPinUsers as $u) {
            $items[] = [
                'category'     => 'security',
                'type_label'   => 'Onboarding Akun',
                'code'         => (string) $u['username'],
                'subject'      => (string) $u['full_name'],
                'description'  => 'Akun baru belum menyelesaikan login pertama dan pembuatan PIN sandi 6 digit',
                'status_label' => 'Login Pertama',
                'status_chip'  => 'jfn-chip-blue',
                'action_label' => 'Lihat Akun',
                'action_url'   => site_url('admin/users?status=pending_pin'),
                'action_type'  => 'link',
                'btn_class'    => 'btn-jfn-secondary btn-jfn-sm',
            ];
        }

        $masterCount   = count(array_filter($items, static fn(array $it): bool => $it['category'] === 'master'));
        $securityCount = count(array_filter($items, static fn(array $it): bool => $it['category'] === 'security'));

        return [
            'items'          => $items,
            'total'          => count($items),
            'master_count'   => $masterCount,
            'security_count' => $securityCount,
        ];
    }

    /**
     * @param array<string, mixed> $kpis
     *
     * @return list<array<string, mixed>>
     */
    private function buildMasterSummary(array $kpis): array
    {
        $stats = [
            'users'            => $this->countAndLastUpdated('users'),
            'roles'            => $this->rolesCountAndLastUpdated(),
            'units'            => $this->countAndLastUpdated('units'),
            'unit_conversions' => $this->countAndLastUpdated('item_unit_conversions'),
            'customers'        => $this->countAndLastUpdated('customers'),
            'items'            => $this->countAndLastUpdated('items'),
            'selling_prices'   => $this->countAndLastUpdated('item_selling_prices'),
            'discount_schemes' => $this->countAndLastUpdated('discount_schemes'),
            'reject_prices'    => $this->countAndLastUpdated('reject_price_schemes'),
            'warehouses'       => $this->countWarehouseSummary(),
            'standard_costs'   => $this->countStandardCostSummary(),
            'qc_parameters'    => $this->countAndLastUpdated('qc_parameters'),
        ];

        $rmJasaTotal = (int) ($kpis['items']['rm_count'] ?? 0) + (int) ($kpis['items']['jasa_count'] ?? 0);
        $qcStages    = (int) ($kpis['qc_parameters']['stage_count'] ?? 0);

        $rows = [
            [
                'label'        => 'Master Pengguna',
                'subtitle'     => null,
                'group_key'    => 'akses',
                'group_label'  => 'Akses & Pengguna',
                'export_type'  => 'users',
                'manage_url'   => site_url('admin/users'),
            ],
            [
                'label'        => 'Level & Hak Akses',
                'subtitle'     => null,
                'group_key'    => 'akses',
                'group_label'  => 'Akses & Pengguna',
                'export_type'  => 'roles',
                'manage_url'   => site_url('admin/roles'),
            ],
            [
                'label'        => 'Master Satuan (UoM)',
                'subtitle'     => null,
                'group_key'    => 'inti',
                'group_label'  => 'Master Data Inti',
                'export_type'  => 'units',
                'manage_url'   => site_url('admin/units'),
            ],
            [
                'label'        => 'Konversi Satuan Jual',
                'subtitle'     => null,
                'group_key'    => 'inti',
                'group_label'  => 'Master Data Inti',
                'export_type'  => 'unit_conversions',
                'manage_url'   => site_url('admin/unit-conversions'),
            ],
            [
                'label'        => 'Master Customer',
                'subtitle'     => null,
                'group_key'    => 'inti',
                'group_label'  => 'Master Data Inti',
                'export_type'  => 'customers',
                'manage_url'   => site_url('admin/customers'),
            ],
            [
                'label'        => 'Master Item (FG / RM / Jasa / QC)',
                'subtitle'     => null,
                'group_key'    => 'inti',
                'group_label'  => 'Master Data Inti',
                'export_type'  => 'items',
                'manage_url'   => site_url('admin/items'),
            ],
            [
                'label'        => 'Margin Jual Standar',
                'subtitle'     => null,
                'group_key'    => 'harga',
                'group_label'  => 'Harga & Diskon',
                'export_type'  => 'selling_prices',
                'manage_url'   => site_url('master/selling-prices'),
            ],
            [
                'label'        => 'Harga Khusus Reject',
                'subtitle'     => null,
                'group_key'    => 'harga',
                'group_label'  => 'Harga & Diskon',
                'export_type'  => 'reject_prices',
                'manage_url'   => site_url('master/reject-prices'),
            ],
            [
                'label'        => 'Skema Diskon Bertingkat',
                'subtitle'     => null,
                'group_key'    => 'harga',
                'group_label'  => 'Harga & Diskon',
                'export_type'  => 'discount_schemes',
                'manage_url'   => site_url('master/discount-schemes'),
            ],
            [
                'label'        => 'Gudang & Lokasi',
                'subtitle'     => null,
                'group_key'    => 'operasional',
                'group_label'  => 'Operasional',
                'export_type'  => 'warehouses',
                'manage_url'   => site_url('master/warehouses'),
            ],
            [
                'label'        => 'Harga Standar Item (RM & Jasa)',
                'subtitle'     => $stats['standard_costs']['rm_jasa_covered'] . ' / ' . $rmJasaTotal . ' Item RM & Jasa Memiliki Tarif Aktif',
                'group_key'    => 'operasional',
                'group_label'  => 'Operasional',
                'export_type'  => 'standard_costs',
                'manage_url'   => site_url('master/standard-costs'),
            ],
            [
                'label'        => 'Master Parameter QC',
                'subtitle'     => $stats['qc_parameters']['active'] . ' Parameter Aktif (' . $qcStages . ' Tahap Inspeksi)',
                'group_key'    => 'operasional',
                'group_label'  => 'Operasional',
                'export_type'  => 'qc_parameters',
                'manage_url'   => site_url('qc/parameters'),
            ],
        ];

        foreach ($rows as &$row) {
            $key                  = $row['export_type'];
            $st                   = $stats[$key] ?? ['active' => 0, 'inactive' => 0, 'last_updated' => '-'];
            $row['active_count']   = (int) ($st['active'] ?? 0);
            $row['inactive_count'] = (int) ($st['inactive'] ?? 0);
            $row['last_updated']   = (string) ($st['last_updated'] ?? '-');
            $row['export_url']     = site_url('admin/export/' . $key . '?format=csv');
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRoleDistribution(): array
    {
        $rows = $this->safeRows(
            <<<'SQL'
            SELECT
                r.id,
                r.code,
                r.name,
                COUNT(u.id) AS total_users,
                COUNT(u.id) FILTER (
                    WHERE u.is_active = TRUE
                      AND (u.locked_until IS NULL OR u.locked_until <= NOW())
                      AND u.mfa_enabled = TRUE
                ) AS mfa_active,
                COUNT(u.id) FILTER (
                    WHERE u.is_active = TRUE
                      AND (u.locked_until IS NULL OR u.locked_until <= NOW())
                      AND u.mfa_enabled = FALSE
                ) AS first_login,
                COUNT(u.id) FILTER (
                    WHERE u.locked_until IS NOT NULL AND u.locked_until > NOW()
                ) AS locked_count,
                COUNT(u.id) FILTER (
                    WHERE u.is_active = FALSE
                ) AS inactive_count
            FROM roles r
            LEFT JOIN users u ON u.role_id = r.id
            GROUP BY r.id
            ORDER BY r.id ASC
            SQL
        );

        $result = [];
        foreach ($rows as $r) {
            $total      = (int) ($r['total_users'] ?? 0);
            $mfaActive  = (int) ($r['mfa_active'] ?? 0);
            $firstLogin = (int) ($r['first_login'] ?? 0);
            $locked     = (int) ($r['locked_count'] ?? 0);
            $inactive   = (int) ($r['inactive_count'] ?? 0);

            if ($locked > 0) {
                $statusLabel = $locked . ' Terkunci';
                $statusChip  = 'jfn-chip-red';
            } elseif ($firstLogin > 0) {
                $statusLabel = $mfaActive . ' Aktif • ' . $firstLogin . ' Baru';
                $statusChip  = 'jfn-chip-blue';
            } elseif ($total === 0) {
                $statusLabel = 'Belum Ada Akun';
                $statusChip  = 'jfn-chip-gray';
            } elseif ($inactive === $total) {
                $statusLabel = 'Nonaktif';
                $statusChip  = 'jfn-chip-gray';
            } else {
                $statusLabel = $mfaActive . ' / ' . $total . ' Aktif';
                $statusChip  = 'jfn-chip-green';
            }

            $result[] = [
                'id'              => (int) $r['id'],
                'code'            => (string) $r['code'],
                'name'            => (string) $r['name'],
                'total_users'     => $total,
                'status_label'    => $statusLabel,
                'status_chip'     => $statusChip,
                'permissions_url' => site_url('admin/roles/' . (int) $r['id'] . '/permissions'),
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRecentActivities(): array
    {
        $rows = $this->safeRows(
            <<<'SQL'
            SELECT
                l.id,
                l.event_category,
                l.action,
                l.status,
                l.entity_type,
                l.entity_label,
                l.document_number,
                l.actor_username,
                l.created_at,
                u.full_name AS actor_full_name
            FROM master_log_activities l
            LEFT JOIN users u ON u.id = l.user_id
            WHERE l.event_category IN ('MASTER', 'EXPORT', 'SECURITY')
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT 5
            SQL
        );

        if ($rows === []) {
            $rows = $this->safeRows(
                <<<'SQL'
                SELECT
                    l.id,
                    l.event_category,
                    l.action,
                    l.status,
                    l.entity_type,
                    l.entity_label,
                    l.document_number,
                    l.actor_username,
                    l.created_at,
                    u.full_name AS actor_full_name
                FROM master_log_activities l
                LEFT JOIN users u ON u.id = l.user_id
                ORDER BY l.created_at DESC, l.id DESC
                LIMIT 5
                SQL
            );
        }

        $result = [];
        foreach ($rows as $r) {
            $category = strtoupper((string) ($r['event_category'] ?? ''));
            $action   = strtoupper((string) ($r['action'] ?? ''));
            $status   = strtoupper((string) ($r['status'] ?? 'SUCCESS'));

            $badgeLabel = match (true) {
                $status === 'FAILED'         => 'Ditolak / Gagal',
                $category === 'EXPORT'       => 'Export CSV',
                $action === 'CREATE'         => 'Tambah Master',
                $action === 'UPDATE'         => 'Perbarui Master',
                $action === 'TOGGLE_STATUS'  => 'Ubah Status',
                $action === 'UNLOCK'         => 'Buka Kunci',
                $action === 'SYNC_PERMISSIONS' => 'Ubah Hak Akses',
                default                      => ucwords(strtolower(str_replace('_', ' ', $action))),
            };

            $badgeChip = match (true) {
                $status === 'FAILED'   => 'jfn-chip-red',
                $category === 'EXPORT' => 'jfn-chip-gray',
                $action === 'CREATE'   => 'jfn-chip-green',
                default                => 'jfn-chip-amber',
            };

            $result[] = [
                'id'           => (int) $r['id'],
                'timestamp'    => $this->formatWib((string) ($r['created_at'] ?? ''), 'd/m/Y H:i'),
                'actor_name'   => (string) ($r['actor_full_name'] ?: ($r['actor_username'] ?: 'Sistem')),
                'badge_label'  => $badgeLabel,
                'badge_chip'   => $badgeChip,
                'entity_label' => (string) ($r['entity_label'] ?: ($r['document_number'] ?: $r['entity_type'])),
            ];
        }

        return $result;
    }

    /**
     * @return array{active: int, inactive: int, last_updated: string}
     */
    private function countAndLastUpdated(string $table): array
    {
        $row = $this->safeRow(
            "SELECT COUNT(*) FILTER (WHERE is_active = TRUE) AS active_cnt, COUNT(*) FILTER (WHERE is_active = FALSE) AS inactive_cnt, MAX(updated_at) AS last_upd FROM {$table}"
        );

        return [
            'active'       => (int) ($row['active_cnt'] ?? 0),
            'inactive'     => (int) ($row['inactive_cnt'] ?? 0),
            'last_updated' => $this->formatWib((string) ($row['last_upd'] ?? ''), 'd/m/Y'),
        ];
    }

    /**
     * @return array{active: int, inactive: int, last_updated: string}
     */
    private function rolesCountAndLastUpdated(): array
    {
        $row = $this->safeRow('SELECT COUNT(*) AS cnt, MAX(updated_at) AS last_upd FROM roles');

        return [
            'active'       => (int) ($row['cnt'] ?? 0),
            'inactive'     => 0,
            'last_updated' => $this->formatWib((string) ($row['last_upd'] ?? ''), 'd/m/Y'),
        ];
    }

    /**
     * @return array{active: int, inactive: int, last_updated: string}
     */
    private function countWarehouseSummary(): array
    {
        $whRow  = $this->safeRow('SELECT COUNT(*) FILTER (WHERE is_active = TRUE) AS active_cnt, COUNT(*) FILTER (WHERE is_active = FALSE) AS inactive_cnt, MAX(updated_at) AS last_upd FROM warehouses');
        $locRow = $this->safeRow('SELECT COUNT(*) FILTER (WHERE is_active = TRUE) AS active_cnt, COUNT(*) FILTER (WHERE is_active = FALSE) AS inactive_cnt, MAX(updated_at) AS last_upd FROM warehouse_locations');

        $active   = (int) ($whRow['active_cnt'] ?? 0) + (int) ($locRow['active_cnt'] ?? 0);
        $inactive = (int) ($whRow['inactive_cnt'] ?? 0) + (int) ($locRow['inactive_cnt'] ?? 0);
        $latest   = max((string) ($whRow['last_upd'] ?? ''), (string) ($locRow['last_upd'] ?? ''));

        return [
            'active'       => $active,
            'inactive'     => $inactive,
            'last_updated' => $this->formatWib($latest, 'd/m/Y'),
        ];
    }

    /**
     * @return array{active: int, inactive: int, last_updated: string, rm_jasa_covered: int}
     */
    private function countStandardCostSummary(): array
    {
        $row = $this->safeRow(
            <<<'SQL'
            SELECT
                COUNT(*) FILTER (WHERE sc.is_active = TRUE) AS active_cnt,
                COUNT(*) FILTER (WHERE sc.is_active = FALSE) AS inactive_cnt,
                COUNT(DISTINCT sc.item_id) FILTER (WHERE sc.is_active = TRUE AND i.item_type IN ('RM', 'JASA') AND i.is_active = TRUE) AS rm_jasa_covered,
                MAX(sc.updated_at) AS last_upd
            FROM item_standard_costs sc
            JOIN items i ON i.id = sc.item_id
            SQL
        );

        return [
            'active'          => (int) ($row['active_cnt'] ?? 0),
            'inactive'        => (int) ($row['inactive_cnt'] ?? 0),
            'rm_jasa_covered' => (int) ($row['rm_jasa_covered'] ?? 0),
            'last_updated'    => $this->formatWib((string) ($row['last_upd'] ?? ''), 'd/m/Y'),
        ];
    }

    private function formatWib(string $timestamp, string $format): string
    {
        if (trim($timestamp) === '') {
            return '-';
        }

        try {
            return (new DateTimeImmutable($timestamp, new DateTimeZone('Asia/Jakarta')))
                ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                ->format($format);
        } catch (Throwable) {
            return '-';
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function safeRow(string $sql, array $params = []): array
    {
        try {
            $row = $this->db->query($sql, $params)->getRowArray();

            return is_array($row) ? $row : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function safeRows(string $sql, array $params = []): array
    {
        try {
            return $this->db->query($sql, $params)->getResultArray();
        } catch (Throwable) {
            return [];
        }
    }
}
