<?php

declare(strict_types=1);

/**
 * @var string                   $logoDataUri
 * @var string                   $filterSummary
 * @var int                      $totalRows
 * @var string                   $downloader
 * @var string                   $downloaderRole
 * @var string                   $printedAt
 * @var list<array<string,mixed>> $rows
 */
$e = static fn(mixed $val): string => htmlspecialchars((string) ($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>PT Jatim Food Nusantara — Laporan Master Log Activity</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 11mm 10mm 15mm 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8px;
            line-height: 1.35;
            color: #1F2937;
        }

        .letterhead {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .letterhead td {
            vertical-align: middle;
            padding: 0;
        }

        .logo-cell {
            width: 52px;
        }

        .logo-img {
            width: 44px;
            height: 44px;
            border: none;
            display: block;
        }

        .doc-heading {
            font-size: 13px;
            font-weight: bold;
            color: #111827;
            margin: 0 0 2px 0;
        }

        .doc-sub {
            font-size: 8.5px;
            color: #4B5563;
            margin: 0;
        }

        .doc-badge-cell {
            text-align: right;
            vertical-align: middle;
        }

        .doc-pill {
            display: inline-block;
            padding: 3px 8px;
            font-size: 7.5px;
            font-weight: bold;
            color: #374151;
            background-color: #F3F4F6;
            border: 1px solid #D1D5DB;
            border-radius: 3px;
        }

        .divider {
            border-top: 2px solid #D97706;
            margin: 5px 0 8px 0;
        }

        .meta-box {
            width: 100%;
            border-collapse: collapse;
            background-color: #F9FAFB;
            border: 1px solid #D1D5DB;
            margin-bottom: 8px;
        }

        .meta-box td {
            padding: 4px 7px;
            border-bottom: 1px solid #E5E7EB;
            vertical-align: top;
            font-size: 7.8px;
        }

        .meta-box tr:last-child td {
            border-bottom: none;
        }

        .meta-label {
            width: 13%;
            font-weight: bold;
            color: #374151;
            white-space: nowrap;
        }

        .meta-val {
            width: 37%;
            color: #111827;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .log-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .log-table thead {
            display: table-header-group;
        }

        .log-table th {
            background-color: #1F2937;
            color: #FFFFFF;
            font-weight: bold;
            font-size: 7.3px;
            text-align: left;
            padding: 5px 4px;
            border: 1px solid #374151;
            vertical-align: middle;
        }

        .log-table td {
            padding: 4px 4px;
            border: 1px solid #D1D5DB;
            vertical-align: top;
            font-size: 7.2px;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: break-word;
        }

        .log-table tbody tr:nth-child(even) {
            background-color: #F9FAFB;
        }

        .log-table tr {
            page-break-inside: avoid;
        }

        .mono {
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 6.9px;
        }

        .muted {
            color: #6B7280;
            font-size: 6.7px;
        }

        .strong {
            font-weight: bold;
            color: #111827;
        }

        .badge {
            display: inline-block;
            padding: 1px 4px;
            font-size: 6.5px;
            font-weight: bold;
            border-radius: 2px;
            margin-top: 2px;
        }

        .badge-success {
            background-color: #DCFCE7;
            color: #166534;
            border: 1px solid #86EFAC;
        }

        .badge-failed {
            background-color: #FEE2E2;
            color: #991B1B;
            border: 1px solid #FCA5A5;
        }

        .summary-cell {
            white-space: pre-line;
            line-height: 1.3;
        }
    </style>
</head>
<body>
    <table class="letterhead">
        <tr>
            <td class="logo-cell">
                <img src="<?= $e($logoDataUri) ?>" alt="Logo PT Jatim Food Nusantara" class="logo-img">
            </td>
            <td>
                <div class="doc-heading">PT Jatim Food Nusantara — Laporan Master Log Activity</div>
                <p class="doc-sub">Sistem SCM &amp; Production Management &bull; Catatan Audit Trail Lintas Modul (Append-Only)</p>
            </td>
            <td class="doc-badge-cell">
                <span class="doc-pill">DOKUMEN AUDIT RESMI</span>
            </td>
        </tr>
    </table>

    <div class="divider"></div>

    <table class="meta-box">
        <tr>
            <td class="meta-label">Filter Aktif</td>
            <td class="meta-val" colspan="3"><?= $e($filterSummary) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Total Diekspor</td>
            <td class="meta-val"><strong><?= $e($totalRows) ?></strong> baris aktivitas</td>
            <td class="meta-label">Waktu Cetak</td>
            <td class="meta-val"><?= $e($printedAt) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Diunduh Oleh</td>
            <td class="meta-val" colspan="3"><?= $e($downloader) ?> (<?= $e($downloaderRole) ?>)</td>
        </tr>
    </table>

    <table class="log-table">
        <thead>
            <tr>
                <th style="width: 5%;">ID</th>
                <th style="width: 10%;">Waktu (WIB)</th>
                <th style="width: 14%;">Pelaku</th>
                <th style="width: 10%;">Domain &amp; Kategori</th>
                <th style="width: 11%;">Aksi &amp; Status</th>
                <th style="width: 17%;">Objek &amp; Dokumen</th>
                <th style="width: 23%;">Ringkasan Perubahan &amp; Konteks</th>
                <th style="width: 10%;">IP &amp; Sumber</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $isSuccess   = strtoupper((string) ($row['status'] ?? '')) === 'SUCCESS';
                $statusClass = $isSuccess ? 'badge-success' : 'badge-failed';
                $userIdText  = $row['user_id'] !== null ? 'UID #' . $row['user_id'] : 'UID -';
                $usernameTxt = $row['actor_username'] !== '' ? '@' . $row['actor_username'] : '-';
                $docNumber   = $row['document_number'] !== '' ? $row['document_number'] : '-';
                $entityIdTxt = $row['entity_id'] !== null ? '#' . $row['entity_id'] : '';
                ?>
                <tr>
                    <td class="mono">#<?= $e($row['id']) ?></td>
                    <td class="mono"><?= $e($row['created_at_wib']) ?></td>
                    <td>
                        <div class="strong"><?= $e($row['actor_full_name']) ?></div>
                        <div class="muted"><?= $e($userIdText) ?> &bull; <?= $e($usernameTxt) ?></div>
                        <div class="muted"><?= $e($row['role_label']) ?></div>
                    </td>
                    <td>
                        <div class="strong"><?= $e($row['domain_code']) ?></div>
                        <div class="muted"><?= $e($row['event_category']) ?></div>
                    </td>
                    <td>
                        <div class="strong"><?= $e($row['action']) ?></div>
                        <div><span class="badge <?= $statusClass ?>"><?= $e($row['status']) ?></span></div>
                    </td>
                    <td>
                        <div class="strong mono"><?= $e($docNumber) ?></div>
                        <div><?= $e($row['entity_label']) ?></div>
                        <div class="muted"><?= $e($row['entity_type']) ?> <?= $e($entityIdTxt) ?></div>
                        <?php if ($row['parent_spbb_id'] !== null): ?>
                            <div class="muted">Parent SPBB: #<?= $e($row['parent_spbb_id']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="summary-cell"><?= $e($row['summary']) ?></td>
                    <td>
                        <div class="mono"><?= $e($row['ip_address'] !== '' ? $row['ip_address'] : '-') ?></div>
                        <div class="muted">Sumber: <?= $e($row['source']) ?></div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>
