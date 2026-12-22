<?php

declare(strict_types=1);

/**
 * Shared print CSS for all official PT Jatim Food Nusantara PDF exports (Dompdf offline-safe).
 *
 * Optional parameters:
 * @var string $pageMargin   e.g. '10mm 10mm 14mm 10mm'
 * @var string $pageSize     e.g. 'A4 landscape' | 'A4 portrait'
 * @var string $baseFontSize e.g. '8pt' | '8.5pt' | '9pt'
 */
$__pageSize     = isset($pageSize) && is_string($pageSize) && trim($pageSize) !== '' ? trim($pageSize) : 'A4 landscape';
$__pageMargin   = isset($pageMargin) && is_string($pageMargin) && trim($pageMargin) !== '' ? trim($pageMargin) : '10mm 10mm 14mm 10mm';
$__baseFontSize = isset($baseFontSize) && is_string($baseFontSize) && trim($baseFontSize) !== '' ? trim($baseFontSize) : '8.5pt';
?>
<style>
  @page {
    size: <?= $__pageSize ?>;
    margin: <?= $__pageMargin ?>;
  }

  * {
    box-sizing: border-box;
  }

  body {
    margin: 0;
    padding: 0;
    font-family: "DejaVu Sans", sans-serif;
    font-size: <?= $__baseFontSize ?>;
    line-height: 1.38;
    color: #1E293B;
  }

  /* Official Indonesian Corporate Letterhead */
  .jfn-letterhead-wrap {
    width: 100%;
    margin-bottom: 10px;
  }

  .jfn-letterhead {
    width: 100%;
    border-collapse: collapse;
    margin: 0;
    padding: 0;
  }

  .jfn-letterhead td {
    vertical-align: middle;
    padding: 0;
    border: none;
  }

  .jfn-lh-logo-cell {
    width: 68px;
    padding-right: 10px !important;
    text-align: left;
  }

  .jfn-lh-logo-img {
    width: 58px;
    height: 58px;
    border: 0;
    padding: 0;
    margin: 0;
    background: transparent;
    display: block;
  }

  .jfn-lh-company-cell {
    text-align: left;
    vertical-align: middle;
  }

  .jfn-lh-company-name {
    font-size: 15.5pt;
    font-weight: bold;
    color: #0F172A;
    letter-spacing: 0.4px;
    line-height: 1.15;
    margin: 0;
    text-transform: uppercase;
  }

  .jfn-lh-division {
    font-size: 9pt;
    font-weight: bold;
    color: #1E293B;
    line-height: 1.25;
    margin: 2px 0 2px 0;
    text-transform: uppercase;
  }

  .jfn-lh-address {
    font-size: 7.8pt;
    color: #334155;
    line-height: 1.28;
    margin: 0;
  }

  .jfn-lh-doc-cell {
    width: 33%;
    text-align: right;
    vertical-align: middle;
    padding-left: 10px !important;
  }

  .jfn-lh-doc-title {
    font-size: 10.5pt;
    font-weight: bold;
    color: #0F172A;
    text-transform: uppercase;
    line-height: 1.2;
    margin: 0;
  }

  .jfn-lh-doc-number {
    font-family: "DejaVu Sans Mono", monospace;
    font-size: 9pt;
    font-weight: bold;
    color: #1E293B;
    margin: 2px 0 0 0;
  }

  .jfn-lh-doc-sub {
    font-size: 7.5pt;
    font-weight: bold;
    color: #92400E;
    margin: 2px 0 0 0;
  }

  /* Classic Double-Line Separator */
  .jfn-lh-rule-top {
    border: none;
    border-top: 2.5px solid #1E293B;
    margin: 6px 0 0 0;
    padding: 0;
    height: 0;
    line-height: 0;
    font-size: 0;
  }

  .jfn-lh-rule-bottom {
    border: none;
    border-top: 1px solid #1E293B;
    margin: 2px 0 0 0;
    padding: 0;
    height: 0;
    line-height: 0;
    font-size: 0;
  }

  /* Common report metadata & table helpers */
  .jfn-filter-strip {
    background-color: #F8FAFC;
    border: 1px solid #CBD5E1;
    border-radius: 2px;
    padding: 5px 8px;
    margin-bottom: 8px;
    font-size: 7.5pt;
    color: #334155;
  }

  .jfn-muted {
    color: #475569;
  }

  .jfn-muted-sm {
    color: #64748B;
    font-size: 6.8pt;
  }

  .jfn-mono {
    font-family: "DejaVu Sans Mono", monospace;
  }

  .jfn-bold {
    font-weight: bold;
  }

  .jfn-num {
    text-align: right;
  }

  .jfn-center {
    text-align: center;
  }

  /* Official SPBB Signature Block */
  .jfn-keep-together {
    page-break-inside: avoid;
  }

  .jfn-sig-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 14px;
    page-break-inside: avoid;
  }

  .jfn-sig-table td {
    text-align: center;
    vertical-align: top;
    padding: 0 12px;
    border: none;
  }

  .jfn-sig-label {
    font-size: 8.5pt;
    color: #1E293B;
    margin: 0;
  }

  .jfn-sig-unit {
    font-size: 7.8pt;
    font-weight: bold;
    color: #475569;
    margin: 2px 0 0 0;
  }

  .jfn-sig-space {
    height: 80px;
  }

  .jfn-sig-line {
    border-bottom: 1px solid #1E293B;
    width: 170px;
    margin: 0 auto 4px auto;
    height: 1px;
  }

  .jfn-sig-name {
    font-size: 8.8pt;
    font-weight: bold;
    color: #0F172A;
    margin: 0;
  }
</style>
