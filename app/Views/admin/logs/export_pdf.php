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
<html lang="<?= function_exists('ui_html_lang') ? ui_html_lang() : 'id' ?>">
<head>
    <meta charset="UTF-8">
    <title><?= $e(lang('Admin.logs.pdf_title')) ?></title>
    <?php
    $pageSize     = 'A4 landscape';
    $pageMargin   = '10mm 10mm 14mm 10mm';
    $baseFontSize = '7.8pt';
    $__sharedDir  = defined('APPPATH') ? rtrim((string) APPPATH, '/\\') . '/Views/pdf/' : dirname(__DIR__, 2) . '/pdf/';
    require $__sharedDir . '_official_styles.php';
    ?>
    <style>
        .meta-box {
            width: 100%;
            border-collapse: collapse;
            background-color: #F8FAFC;
            border: 1px solid #CBD5E1;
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
    <?php
    $divisionName = lang('Admin.logs.pdf_division');
    $docTitle     = lang('Admin.logs.pdf_doc_title');
    $docSubtitle  = lang('Admin.logs.pdf_doc_subtitle');
    $docNumber    = '';
    require $__sharedDir . '_official_letterhead.php';
    ?>

    <table class="meta-box">
        <tr>
            <td class="meta-label"><?= $e(lang('Admin.logs.pdf_active_filter')) ?></td>
            <td class="meta-val" colspan="3"><?= $e($filterSummary) ?></td>
        </tr>
        <tr>
            <td class="meta-label"><?= $e(lang('Admin.logs.pdf_total_exported')) ?></td>
            <td class="meta-val"><strong><?= $e($totalRows) ?></strong> <?= $e(lang('Admin.logs.pdf_rows_unit')) ?></td>
            <td class="meta-label"><?= $e(lang('Admin.logs.pdf_printed_at')) ?></td>
            <td class="meta-val"><?= $e($printedAt) ?></td>
        </tr>
        <tr>
            <td class="meta-label"><?= $e(lang('Admin.logs.pdf_downloaded_by')) ?></td>
            <td class="meta-val" colspan="3"><?= $e($downloader) ?> (<?= $e($downloaderRole) ?>)</td>
        </tr>
    </table>

    <table class="log-table">
        <thead>
            <tr>
                <th style="width: 5%;"><?= $e(lang('Admin.logs.pdf_col_id')) ?></th>
                <th style="width: 10%;"><?= $e(lang('Admin.logs.pdf_col_time')) ?></th>
                <th style="width: 14%;"><?= $e(lang('Admin.logs.pdf_col_actor')) ?></th>
                <th style="width: 10%;"><?= $e(lang('Admin.logs.pdf_col_domain_cat')) ?></th>
                <th style="width: 11%;"><?= $e(lang('Admin.logs.pdf_col_action_status')) ?></th>
                <th style="width: 17%;"><?= $e(lang('Admin.logs.pdf_col_object_doc')) ?></th>
                <th style="width: 23%;"><?= $e(lang('Admin.logs.pdf_col_summary')) ?></th>
                <th style="width: 10%;"><?= $e(lang('Admin.logs.pdf_col_ip_source')) ?></th>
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
                        <div class="muted"><?= $e(lang('Admin.logs.pdf_source_prefix')) ?> <?= $e($row['source']) ?></div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>
