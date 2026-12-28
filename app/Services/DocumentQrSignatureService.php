<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AppClock;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Global Stateless HMAC-SHA256 QR Digital Signature Service (D1, D2, D4).
 *
 * Tanpa tabel baru & tanpa upload gambar TTD:
 * - Tanda tangan dihitung deterministik dengan HMAC-SHA256 memakai encryption.key (.env).
 * - QR Code dirender sebagai SVG Base64 Data URI (tidak membutuhkan ekstensi PHP GD).
 */
final class DocumentQrSignatureService
{
    /**
     * Allowlist dokumen resmi & peran penandatangan yang sah untuk verifikasi publik.
     *
     * @var array<string, array{
     *   table: string,
     *   doc_col: string,
     *   label: string,
     *   roles: array<string, array{user_col: string, time_col: string, title: string}>
     * }>
     */
    private const ALLOWED_ENTITIES = [
        'sales_orders' => [
            'table'   => 'sales_orders',
            'doc_col' => 'so_number',
            'label'   => 'Sales Order',
            'roles'   => [
                'CREATOR'  => ['user_col' => 'created_by', 'time_col' => 'created_at', 'title' => 'Sales Staff (Pembuat)'],
                'APPROVED' => ['user_col' => 'approved_by', 'time_col' => 'approved_at', 'title' => 'Manager Sales / Direksi (Penyetuju)'],
            ],
        ],
        'sales_returns' => [
            'table'   => 'sales_returns',
            'doc_col' => 'return_number',
            'label'   => 'Retur Penjualan',
            'roles'   => [
                'CREATOR'  => ['user_col' => 'created_by', 'time_col' => 'submitted_at', 'title' => 'Sales Staff (Pengaju)'],
                'QC'       => ['user_col' => 'qc_verified_by', 'time_col' => 'qc_verified_at', 'title' => 'QC Inspector (Verifikator)'],
                'APPROVED' => ['user_col' => 'approved_by', 'time_col' => 'approved_at', 'title' => 'Manager Sales (Penyetuju)'],
            ],
        ],
        'spbb_documents' => [
            'table'   => 'spbb_documents',
            'doc_col' => 'spbb_number',
            'label'   => 'Surat Pengeluaran Bahan Baku (SPBB)',
            'roles'   => [
                'REQUESTER' => ['user_col' => 'requested_by', 'time_col' => 'created_at', 'title' => 'Production Staff (Peminta)'],
                'POSTED'    => ['user_col' => 'posted_by', 'time_col' => 'posted_at', 'title' => 'Warehouse Staff (Pengeluar)'],
            ],
        ],
        'delivery_orders' => [
            'table'   => 'delivery_orders',
            'doc_col' => 'do_number',
            'label'   => 'Surat Jalan / Delivery Order (DO)',
            'roles'   => [
                'CREATED'    => ['user_col' => 'created_by', 'time_col' => 'created_at', 'title' => 'Logistics Staff (Penerbit)'],
                'DISPATCHED' => ['user_col' => 'dispatched_by', 'time_col' => 'dispatched_at', 'title' => 'Warehouse Staff (Pengirim)'],
                'RECEIVED'   => ['user_col' => 'received_confirmed_by', 'time_col' => 'received_at', 'title' => 'Konfirmasi Diterima'],
            ],
        ],
        'inspection_reports' => [
            'table'   => 'inspection_reports',
            'doc_col' => 'ir_number',
            'label'   => 'Inspeksi Barang Jadi (IR)',
            'roles'   => [
                'INSPECTOR'  => ['user_col' => 'inspector_id', 'time_col' => 'inspected_at', 'title' => 'QC Inspector (Pemeriksa)'],
                'PRODUCTION' => ['user_col' => '', 'time_col' => '', 'resolver' => 'linked_production', 'title' => 'Production (Mengetahui)'],
            ],
        ],
        'wo_qc_inspections' => [
            'table'   => 'wo_qc_inspections',
            'doc_col' => 'inspection_number',
            'label'   => 'Inspeksi QC Lini WO',
            'roles'   => [
                'INSPECTOR'  => ['user_col' => 'inspector_id', 'time_col' => 'inspected_at', 'title' => 'QC Inspector (Pemeriksa)'],
                'PRODUCTION' => ['user_col' => '', 'time_col' => '', 'resolver' => 'linked_production', 'title' => 'Production (Mengetahui)'],
            ],
        ],
        'return_inspections' => [
            'table'   => 'return_inspections',
            'doc_col' => 'ir_return_number',
            'label'   => 'Inspeksi Barang Retur (IRR)',
            'roles'   => [
                'INSPECTOR'  => ['user_col' => 'inspector_id', 'time_col' => 'inspected_at', 'title' => 'QC Inspector (Pemeriksa)'],
                'PRODUCTION' => ['user_col' => '', 'time_col' => '', 'resolver' => 'linked_production', 'title' => 'Manager Sales (Penyetuju)'],
            ],
        ],
    ];

    /**
     * Buat blok data tanda tangan QR untuk ditampilkan pada PDF.
     *
     * @return array{url: string, sig: string, code: string, qr_data_uri: string, signed_at_display: string}
     */
    public static function buildSignatureBlock(
        string $entityType,
        int $entityId,
        string $signRole,
        int $signerUserId,
        ?string $signedAt,
        string $docNumber = '',
        string $status = ''
    ): array {
        $normEntity = strtolower(trim($entityType));
        $normRole   = strtoupper(trim($signRole));
        $normTime   = self::normalizeTimeKey($signedAt);

        $sig  = self::computeSignature($normEntity, $entityId, $normRole, $signerUserId, $normTime, $docNumber, $status);
        $url  = site_url("verify/doc/{$normEntity}/{$entityId}/{$normRole}") . '?sig=' . $sig;
        $code = strtoupper(implode('-', str_split(substr($sig, 0, 12), 4)));

        $signedDisplay = ($signedAt !== null && trim($signedAt) !== '')
            ? AppClock::formatDisplayWib($signedAt, 'd/m/Y H:i') . ' WIB'
            : '-';

        return [
            'url'               => $url,
            'sig'               => $sig,
            'code'              => $code,
            'qr_data_uri'       => self::renderQrSvgDataUri($url),
            'signed_at_display' => $signedDisplay,
        ];
    }

    /**
     * Render snippet HTML kompak (QR + label + kode + waktu) untuk ditempatkan di kolom tanda tangan PDF.
     */
    public static function renderPdfSignatureHtml(
        string $entityType,
        int $entityId,
        string $signRole,
        ?int $signerUserId,
        ?string $signedAt,
        string $docNumber = '',
        string $status = '',
        int $sizePx = 56
    ): string {
        if ($signerUserId === null || $signerUserId <= 0 || $entityId <= 0) {
            return '<div style="height:' . $sizePx . 'px;"></div>';
        }

        $block = self::buildSignatureBlock($entityType, $entityId, $signRole, $signerUserId, $signedAt, $docNumber, $status);
        $qrUri = htmlspecialchars($block['qr_data_uri'], ENT_QUOTES, 'UTF-8');
        $code  = htmlspecialchars($block['code'], ENT_QUOTES, 'UTF-8');
        $ts    = htmlspecialchars($block['signed_at_display'], ENT_QUOTES, 'UTF-8');

        return '<div style="text-align:center;margin:4px auto 2px auto;">'
            . '<img src="' . $qrUri . '" alt="QR TTD" style="width:' . $sizePx . 'px;height:' . $sizePx . 'px;display:inline-block;border:0;">'
            . '<div style="font-size:5.8px;color:#6B7280;font-family:\'DejaVu Sans Mono\',monospace;margin-top:1px;">' . $code . '</div>'
            . '<div style="font-size:5.5px;color:#6B7280;">' . $ts . '</div>'
            . '</div>';
    }

    /**
     * Resolusi penanda tangan Production (requested_by dari SPBB terkait) untuk dokumen QC (IR/QCI/IRR),
     * namun tetap mempertahankan identitas dokumen asli saat QR diverifikasi.
     *
     * @return array{signer_user_id: int, signed_at: ?string, signer_name: string, signer_role_name: string}|null
     */
    public static function findLinkedProductionSigner(BaseConnection $conn, string $entityType, int $entityId): ?array
    {
        $proId = 0;
        $woId  = 0;

        if ($entityType === 'wo_qc_inspections') {
            $src = $conn->query('SELECT pro_id, work_order_id FROM wo_qc_inspections WHERE id = ? LIMIT 1', [$entityId])->getRowArray();
            $proId = (int) ($src['pro_id'] ?? 0);
            $woId  = (int) ($src['work_order_id'] ?? 0);
        } elseif ($entityType === 'inspection_reports') {
            $src = $conn->query(
                'SELECT pr.pro_id
                 FROM inspection_reports ir
                 INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
                 WHERE ir.id = ?
                 LIMIT 1',
                [$entityId]
            )->getRowArray();
            $proId = (int) ($src['pro_id'] ?? 0);
        } elseif ($entityType === 'return_inspections') {
            $src = $conn->query(
                'SELECT sr.approved_by, sr.approved_at
                 FROM return_inspections ri
                 INNER JOIN sales_returns sr ON sr.id = ri.sales_return_id
                 WHERE ri.id = ?
                 LIMIT 1',
                [$entityId]
            )->getRowArray();
            if (! is_array($src) || empty($src['approved_by'])) {
                return null;
            }
            $mgr = $conn->query(
                'SELECT u.id, u.full_name AS signer_name, r.name AS signer_role_name
                 FROM users u
                 LEFT JOIN roles r ON r.id = u.role_id
                 WHERE u.id = ?
                 LIMIT 1',
                [(int) $src['approved_by']]
            )->getRowArray();
            if (is_array($mgr) && ! empty($mgr['id'])) {
                return [
                    'signer_user_id'   => (int) $mgr['id'],
                    'signed_at'        => isset($src['approved_at']) ? (string) $src['approved_at'] : null,
                    'signer_name'      => (string) ($mgr['signer_name'] ?? 'Manager Sales'),
                    'signer_role_name' => (string) ($mgr['signer_role_name'] ?? 'Manager Sales'),
                ];
            }
            return null;
        }

        $spbb = null;
        if ($woId > 0) {
            $spbb = $conn->query(
                'SELECT sd.requested_by, sd.created_at, u.full_name AS signer_name, r.name AS signer_role_name
                 FROM spbb_documents sd
                 INNER JOIN users u ON u.id = sd.requested_by
                 LEFT JOIN roles r ON r.id = u.role_id
                 WHERE sd.wo_id = ?
                 ORDER BY sd.id ASC
                 LIMIT 1',
                [$woId]
            )->getRowArray();
        }
        if ($spbb === null && $proId > 0) {
            $spbb = $conn->query(
                'SELECT sd.requested_by, sd.created_at, u.full_name AS signer_name, r.name AS signer_role_name
                 FROM spbb_documents sd
                 INNER JOIN users u ON u.id = sd.requested_by
                 LEFT JOIN roles r ON r.id = u.role_id
                 WHERE sd.pro_id = ?
                 ORDER BY sd.id ASC
                 LIMIT 1',
                [$proId]
            )->getRowArray();
        }

        if (! is_array($spbb) || empty($spbb['requested_by'])) {
            return null;
        }

        return [
            'signer_user_id'   => (int) $spbb['requested_by'],
            'signed_at'        => isset($spbb['created_at']) ? (string) $spbb['created_at'] : null,
            'signer_name'      => (string) ($spbb['signer_name'] ?? 'Production Staff'),
            'signer_role_name' => (string) ($spbb['signer_role_name'] ?? 'Production Staff'),
        ];
    }

    /**
     * Respons standar saat verifikasi QR tidak valid (tanpa membocorkan data dokumen apapun).
     *
     * @return array{valid: bool, status_label: string, reason: string}
     */
    private static function invalidQrResult(): array
    {
        return [
            'valid'        => false,
            'status_label' => 'Dokumen Tidak Valid',
            'reason'       => 'File tidak dapat diverifikasi oleh sistem.',
        ];
    }

    /**
     * Verifikasi token HMAC dari URL QR scan secara real-time terhadap database.
     *
     * @return array<string, mixed>
     */
    public static function verify(string $entityType, int $entityId, string $signRole, string $providedSig, ?BaseConnection $db = null): array
    {
        $normEntity = strtolower(trim($entityType));
        $normRole   = strtoupper(trim($signRole));
        $cleanSig   = strtolower(trim($providedSig));

        if (! isset(self::ALLOWED_ENTITIES[$normEntity])) {
            return self::invalidQrResult();
        }

        $meta = self::ALLOWED_ENTITIES[$normEntity];
        if (! isset($meta['roles'][$normRole])) {
            return self::invalidQrResult();
        }

        if ($entityId <= 0 || $cleanSig === '') {
            return self::invalidQrResult();
        }

        $conn     = $db ?? Database::connect();
        $roleMeta = $meta['roles'][$normRole];
        $table    = $meta['table'];
        $docCol   = $meta['doc_col'];

        if (($roleMeta['resolver'] ?? '') === 'linked_production') {
            $row = $conn->query(
                "SELECT d.id, d.{$docCol} AS doc_number, "
                . (self::hasStatusColumn($conn, $table) ? "d.status AS doc_status " : "NULL AS doc_status ")
                . "FROM {$table} d WHERE d.id = ? LIMIT 1",
                [$entityId]
            )->getRowArray();

            if (! is_array($row)) {
                return self::invalidQrResult();
            }

            $prodSigner = self::findLinkedProductionSigner($conn, $normEntity, $entityId);
            if ($prodSigner === null) {
                return self::invalidQrResult();
            }

            $row['signer_user_id']   = $prodSigner['signer_user_id'];
            $row['signed_at']        = $prodSigner['signed_at'];
            $row['signer_name']      = $prodSigner['signer_name'];
            $row['signer_role_name'] = $prodSigner['signer_role_name'];
        } else {
            $userCol = $roleMeta['user_col'];
            $timeCol = $roleMeta['time_col'];

            $row = $conn->query(
                "SELECT d.id, d.{$docCol} AS doc_number, d.{$userCol} AS signer_user_id, d.{$timeCol} AS signed_at, "
                . (self::hasStatusColumn($conn, $table) ? "d.status AS doc_status, " : "NULL AS doc_status, ")
                . "u.full_name AS signer_name, r.name AS signer_role_name
                 FROM {$table} d
                 LEFT JOIN users u ON u.id = d.{$userCol}
                 LEFT JOIN roles r ON r.id = u.role_id
                 WHERE d.id = ?
                 LIMIT 1",
                [$entityId]
            )->getRowArray();
        }

        if (! is_array($row)) {
            return self::invalidQrResult();
        }

        $signerId = (int) ($row['signer_user_id'] ?? 0);
        if ($signerId <= 0) {
            return self::invalidQrResult();
        }

        $docNumber = (string) ($row['doc_number'] ?? '');
        $docStatus = (string) ($row['doc_status'] ?? '');
        $signedAt  = isset($row['signed_at']) ? (string) $row['signed_at'] : null;

        $expectedSig = self::computeSignature(
            $normEntity,
            $entityId,
            $normRole,
            $signerId,
            self::normalizeTimeKey($signedAt),
            $docNumber,
            $docStatus
        );

        if (! hash_equals($expectedSig, $cleanSig)) {
            return self::invalidQrResult();
        }

        return [
            'valid'            => true,
            'status_label'     => 'DOKUMEN TERDAFTAR DI SISTEM',
            'reason'           => 'Tanda tangan elektronik sah dan sesuai dengan data sistem.',
            'entity_type'      => $normEntity,
            'entity_label'     => $meta['label'],
            'document_number'  => $docNumber,
            'document_status'  => $docStatus !== '' ? $docStatus : '-',
            'sign_role'        => $normRole,
            'sign_role_title'  => $roleMeta['title'],
            'signer_name'      => (string) ($row['signer_name'] ?? '-'),
            'signer_role_name' => (string) ($row['signer_role_name'] ?? '-'),
            'signed_at'        => $signedAt !== null && trim($signedAt) !== ''
                ? AppClock::formatDisplayWib($signedAt, 'd/m/Y H:i') . ' WIB'
                : '-',
            'verify_code'      => strtoupper(implode('-', str_split(substr($expectedSig, 0, 12), 4))),
        ];
    }

    /**
     * Render URL menjadi Data URI SVG Base64 menggunakan chillerlan/php-qrcode (tanpa ekstensi GD).
     */
    public static function renderQrSvgDataUri(string $data): string
    {
        if (! class_exists(QRCode::class)) {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
                . '<rect width="64" height="64" fill="#F3F4F6" stroke="#9CA3AF" stroke-width="2"/>'
                . '<text x="32" y="36" font-family="DejaVu Sans,sans-serif" font-size="10" text-anchor="middle" fill="#374151">QR</text>'
                . '</svg>';

            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        }

        if (extension_loaded('gd') && class_exists(QRGdImagePNG::class)) {
            $options = new QROptions([
                'outputInterface' => QRGdImagePNG::class,
                'outputBase64'    => true,
                'addQuietzone'    => true,
                'quietzoneSize'   => 1,
                'scale'           => 5,
            ]);

            return (new QRCode($options))->render($data);
        }

        $options = new QROptions([
            'outputInterface'  => QRMarkupSVG::class,
            'outputBase64'     => false,
            'addQuietzone'     => true,
            'quietzoneSize'    => 1,
            'svgAddXmlHeader'  => true,
            'drawLightModules' => false,
            'connectPaths'     => true,
        ]);

        $svg = (new QRCode($options))->render($data);
        if (! str_contains($svg, 'width=')) {
            $svg = (string) preg_replace('/<svg\b([^>]*)>/i', '<svg$1 width="156" height="156">', $svg, 1);
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private static function computeSignature(
        string $entityType,
        int $entityId,
        string $signRole,
        int $signerUserId,
        string $timeKey,
        string $docNumber,
        string $status
    ): string {
        $secret = self::resolveSecretKey();
        $payload = implode('|', [
            'JFN-SIG-V1',
            $entityType,
            (string) $entityId,
            $signRole,
            (string) $signerUserId,
            $timeKey,
            trim($docNumber),
            trim($status),
        ]);

        return substr(hash_hmac('sha256', $payload, $secret), 0, 24);
    }

    private static function resolveSecretKey(): string
    {
        $key = trim((string) (env('encryption.key') ?? ''));
        if ($key !== '') {
            return $key;
        }

        return 'jfn-erp-default-hmac-key-change-in-env';
    }

    private static function normalizeTimeKey(?string $ts): string
    {
        if ($ts === null || trim($ts) === '') {
            return '';
        }

        $dt = AppClock::parseWib($ts);

        return $dt !== null ? $dt->format('Y-m-d H:i:s') : trim($ts);
    }

    private static function hasStatusColumn(BaseConnection $db, string $table): bool
    {
        return in_array($table, [
            'sales_orders',
            'sales_returns',
            'spbb_documents',
            'delivery_orders',
            'inspection_reports',
        ], true) && $db->fieldExists('status', $table);
    }
}
