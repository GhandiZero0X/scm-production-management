<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $actors
 * @var string $apiBaseUrl
 * @var string $exportUrl
 * @var string $exportCsvUrl
 * @var string $exportPdfUrl
 * @var bool $canExportCsv
 * @var bool $canExportPdf
 */
$actors       = $actors ?? [];
$apiBaseUrl   = $apiBaseUrl ?? site_url('api/v1/logs/activities');
$exportCsvUrl = $exportCsvUrl ?? ($exportUrl ?? site_url('admin/logs/export/csv'));
$exportPdfUrl = $exportPdfUrl ?? site_url('admin/logs/export/pdf');
$canExportCsv = $canExportCsv ?? true;
$canExportPdf = $canExportPdf ?? true;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<?php if ($flashErr = session()->getFlashdata('error')): ?>
    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div><?= esc((string) $flashErr) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
<?php endif; ?>
<?php if ($flashWarn = session()->getFlashdata('warning')): ?>
    <div class="alert alert-warning alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
        <i class="bi bi-exclamation-circle-fill"></i>
        <div><?= esc((string) $flashWarn) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
<?php endif; ?>

<div class="jfn-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="jfn-h1 mb-0">Master Log Activity</h1>
            <span class="jfn-chip jfn-chip-gray">
                <i class="bi bi-lock me-1"></i>Baca Saja &bull; Append-Only
            </span>
        </div>
        <p class="jfn-caption mt-1 mb-0">
            Pemantauan jejak audit aktivitas pengguna, autentikasi akun, transaksi lintas modul, dan perubahan data sistem
        </p>
    </div>
    <div class="jfn-page-actions">
        <button type="button" id="btnRefreshLogs" class="btn-jfn-secondary">
            <i class="bi bi-arrow-clockwise"></i> Perbarui Log
        </button>
        <?php if ($canExportCsv): ?>
            <a href="<?= esc($exportCsvUrl) ?>" id="btnExportCsv" class="btn-jfn-secondary">
                <i class="bi bi-download"></i> Export CSV
            </a>
        <?php endif; ?>
        <?php if ($canExportPdf): ?>
            <a href="<?= esc($exportPdfUrl) ?>" id="btnExportPdf" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> Export PDF
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 4 KPI SUMMARY CARDS -->
<div class="row g-3">
    <div class="col-md-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--blue h-100">
            <div class="jfn-kpi-title">Total Log Tercatat</div>
            <div class="jfn-kpi-value" id="kpiTotalLogs">0 Aktivitas</div>
            <div class="jfn-kpi-caption" id="kpiTodayLogs">Hari ini: 0 aktivitas</div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--green h-100">
            <div class="jfn-kpi-title">Perubahan Master Data</div>
            <div class="jfn-kpi-value" id="kpiMasterLogs">0 Aktivitas</div>
            <div class="jfn-kpi-caption">Item, harga, BOM &amp; hak akses</div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--gold h-100">
            <div class="jfn-kpi-title">Aktivitas Login &amp; MFA</div>
            <div class="jfn-kpi-value" id="kpiAuthLogs">0 Aktivitas</div>
            <div class="jfn-kpi-caption" id="kpiAuthBreakdown">0 berhasil &bull; 0 gagal / ditolak</div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--red h-100">
            <div class="jfn-kpi-title">Gagal / Akses Ditolak</div>
            <div class="jfn-kpi-value" id="kpiFailedLogs">0 Kejadian</div>
            <div><span class="jfn-chip jfn-chip-red">Gagal eksekusi / akses ditolak</span></div>
        </div>
    </div>
</div>

<!-- CARD 1: FILTER PENCARIAN LOG -->
<div class="jfn-card">
    <form id="logFilterForm" class="d-flex flex-column gap-3">
        <div class="row g-2">
            <div class="col-md-6 col-xl-3">
                <label class="form-label jfn-label">Rentang Tanggal</label>
                <div class="d-flex align-items-center gap-1">
                    <input type="date" id="filterStartDate" name="start_date" class="form-control form-control-sm" aria-label="Tanggal Mulai">
                    <span class="text-muted small">&ndash;</span>
                    <input type="date" id="filterEndDate" name="end_date" class="form-control form-control-sm" aria-label="Tanggal Akhir">
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <label for="filterDomain" class="form-label jfn-label">Bagian / Modul</label>
                <select id="filterDomain" name="domain_code" class="form-select form-select-sm">
                    <option value="">Semua Bagian</option>
                    <option value="D1">D1 Penjualan</option>
                    <option value="D2">D2 Gudang</option>
                    <option value="D3">D3 Produksi</option>
                    <option value="D4">D4 QC &amp; Logistik</option>
                    <option value="SYS">Sistem &amp; Master (SYS)</option>
                </select>
            </div>
            <div class="col-md-6 col-xl-3">
                <label for="filterCategory" class="form-label jfn-label">Jenis Aktivitas</label>
                <select id="filterCategory" name="event_category" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    <option value="TRANSACTION">Transaksi</option>
                    <option value="MASTER">Perubahan Master</option>
                    <option value="EXPORT">Ekspor Laporan</option>
                    <option value="AUTH">Login &amp; MFA</option>
                    <option value="SECURITY">Keamanan &amp; Akses</option>
                    <option value="API">Integrasi API</option>
                </select>
            </div>
            <div class="col-md-6 col-xl-3">
                <label for="filterStatus" class="form-label jfn-label">Status</label>
                <select id="filterStatus" name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="SUCCESS">Berhasil</option>
                    <option value="FAILED">Gagal / Ditolak</option>
                </select>
            </div>
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-lg-6">
                <input type="search" id="filterQuery" name="q" class="form-control form-control-sm"
                    placeholder="Cari No. Dokumen SO / PRO / SPBB / QCI / DO, kode item, atau nama pengguna...">
            </div>
            <div class="col-lg-4">
                <select id="filterUser" name="user_id" class="form-select form-select-sm" aria-label="Pengguna / Peran">
                    <option value="">Semua Pengguna / Peran</option>
                    <?php foreach ($actors as $actor): ?>
                        <option value="<?= esc((string) $actor['id']) ?>">
                            <?= esc((string) $actor['full_name']) ?> &bull; <?= esc((string) $actor['role_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2 d-flex justify-content-lg-end gap-2">
                <button type="button" id="btnResetFilter" class="btn-jfn-ghost btn-jfn-sm">Reset</button>
                <button type="submit" class="btn-jfn-primary btn-jfn-sm">
                    <i class="bi bi-funnel"></i> Terapkan
                </button>
            </div>
        </div>
    </form>
</div>

<!-- CARD 2: RIWAYAT LOG AKTIVITAS SISTEM -->
<div class="jfn-card">
    <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0">Riwayat Log Aktivitas Sistem</h2>
        <span class="jfn-caption">Append-Only &bull; Kronologis Terbaru</span>
    </div>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th class="jfn-nowrap">Waktu</th>
                    <th class="jfn-nowrap">Pengguna &amp; Peran</th>
                    <th class="jfn-nowrap">Bagian</th>
                    <th class="jfn-nowrap">Jenis Aksi</th>
                    <th class="jfn-nowrap">Objek / No. Dokumen</th>
                    <th class="jfn-nowrap">Status</th>
                    <th>Ringkasan Aktivitas</th>
                    <th class="text-end jfn-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody id="logTableBody">
                <tr>
                    <td colspan="8" class="jfn-empty-state">Memuat data log aktivitas dari API...</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
        <span class="jfn-caption jfn-mono" id="logPaginationInfo">Menampilkan 0 aktivitas</span>
        <div class="d-flex align-items-center gap-1" id="logPaginationControls"></div>
    </div>
</div>

<!-- MODAL DETAIL LOG AKTIVITAS -->
<div class="modal fade" id="logDetailModal" tabindex="-1" aria-labelledby="logDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content jfn-modal">
            <div class="modal-header border-bottom">
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2 class="h5 fw-bold mb-0" id="logDetailTitle">Detail Log Aktivitas</h2>
                        <span class="jfn-doc-pill jfn-doc-code" id="detailLogId">#LOG-0</span>
                        <span class="jfn-chip jfn-chip-green" id="detailStatusBadge">Berhasil</span>
                    </div>
                    <div class="jfn-caption mt-1" id="detailSubtitle">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body d-flex flex-column gap-3">
                <!-- Metadata 3x2 -->
                <div class="p-3 jfn-detail-box">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="jfn-caption">Pelaku &amp; Username</div>
                            <div class="fw-semibold" id="detailActor">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-caption">Peran</div>
                            <div class="fw-semibold" id="detailRole">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-caption">Modul &amp; Sumber</div>
                            <div class="fw-semibold" id="detailModule">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-caption">Kategori &amp; Aksi</div>
                            <div class="fw-semibold" id="detailCategoryAction">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-caption">Objek / No. Dokumen</div>
                            <div class="fw-semibold" id="detailObject">-</div>
                        </div>
                        <div class="col-md-4">
                            <div class="jfn-caption">Waktu Tercatat</div>
                            <div class="fw-semibold jfn-mono" id="detailTimestamp">-</div>
                        </div>
                        <div class="col-12 border-top pt-2">
                            <div class="jfn-caption">Ringkasan</div>
                            <div class="fw-medium" id="detailSummary">-</div>
                        </div>
                    </div>
                </div>

                <!-- Perbandingan Perubahan Data -->
                <div id="detailDiffSection" class="d-none">
                    <div class="fw-semibold mb-2">Perbandingan Perubahan Data</div>
                    <div id="detailChangeSummary" class="p-3 jfn-diff-summary mb-3 small d-none"></div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="jfn-diff-card--old h-100">
                                <div class="jfn-diff-card--old-head">
                                    <i class="bi bi-dash-circle me-1"></i> Nilai Sebelum
                                </div>
                                <div class="p-3 small" id="detailOldValues"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="jfn-diff-card--new h-100">
                                <div class="jfn-diff-card--new-head">
                                    <i class="bi bi-check-circle me-1"></i> Nilai Sesudah
                                </div>
                                <div class="p-3 small" id="detailNewValues"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Informasi Akses & Perangkat -->
                <div class="p-3 jfn-detail-box">
                    <div class="jfn-caption fw-semibold text-uppercase mb-2" style="letter-spacing: 0.4px;">Informasi Akses &amp; Perangkat</div>
                    <div class="row g-2 small">
                        <div class="col-md-4">
                            <div class="jfn-caption">Alamat IP</div>
                            <div class="jfn-mono fw-semibold" id="detailIpAddress">-</div>
                        </div>
                        <div class="col-md-8">
                            <div class="jfn-caption">Peramban / Perangkat</div>
                            <div class="fw-medium" id="detailUserAgent">-</div>
                        </div>
                        <div class="col-12 mt-2" id="detailPayloadWrap">
                            <div class="jfn-caption">Keterangan / Konteks Tambahan</div>
                            <div class="fw-medium" id="detailPayload">-</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer justify-content-between border-top">
                <span class="jfn-caption">
                    <i class="bi bi-lock me-1"></i>Catatan log bersifat tetap (Append-Only) dan tidak dapat diubah atau dihapus.
                </span>
                <div class="d-flex gap-2">
                    <button type="button" id="btnCopySummary" class="btn-jfn-secondary btn-jfn-sm">Salin Ringkasan</button>
                    <button type="button" class="btn-jfn-primary btn-jfn-sm" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    (function() {
        const apiBaseUrl = <?= json_encode($apiBaseUrl) ?>;
        const exportCsvBaseUrl = <?= json_encode($exportCsvUrl) ?>;
        const exportPdfBaseUrl = <?= json_encode($exportPdfUrl) ?>;
        let currentPage = 1;
        const perPage = 15;
        let currentDetailItem = null;
        const detailModalEl = document.getElementById('logDetailModal');
        const detailModal = new bootstrap.Modal(detailModalEl);

        const DOMAIN_LABELS = {
            D1: 'D1 Penjualan',
            D2: 'D2 Gudang',
            D3: 'D3 Produksi',
            D4: 'D4 QC & Logistik',
            SYS: 'Sistem & Master',
        };

        const DOMAIN_BADGE_CLASSES = {
            D1: 'jfn-chip-blue',
            D2: 'jfn-chip-amber',
            D3: 'jfn-chip-green',
            D4: 'jfn-chip-bluegray',
            SYS: 'jfn-chip-gray',
        };

        const CATEGORY_LABELS = {
            AUTH: 'Autentikasi & MFA',
            SECURITY: 'Keamanan & Akses',
            MASTER: 'Perubahan Data',
            TRANSACTION: 'Transaksi',
            EXPORT: 'Ekspor Laporan',
            API: 'Integrasi API',
        };

        const SOURCE_LABELS = {
            app: 'Aplikasi Web',
            api: 'REST API v1',
            seeder: 'Seeder Sistem',
            system: 'Sistem Otomatis',
        };

        function escHtml(val) {
            return String(val ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function formatDateTime(isoStr, withSeconds = false) {
            if (!isoStr) return '—';
            if (window.JfnERP && typeof window.JfnERP.formatDateTimeWib === 'function') {
                return window.JfnERP.formatDateTimeWib(isoStr, withSeconds);
            }
            const d = new Date(isoStr);
            if (Number.isNaN(d.getTime())) return String(isoStr);
            const opts = {
                timeZone: 'Asia/Jakarta',
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
            };
            if (withSeconds) opts.second = '2-digit';
            const parts = new Intl.DateTimeFormat('en-GB', opts).formatToParts(d);
            const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
            const base = `${map.day}/${map.month}/${map.year} ${map.hour === '24' ? '00' : map.hour}:${map.minute}`;
            return withSeconds ? `${base}:${map.second}` : base;
        }

        function buildSummary(item) {
            const payload = item.payload || {};
            const label = item.document_number || item.entity_label || item.entity_type;
            const actionMap = {
                CREATE: `Menambahkan data baru ${item.entity_label} (${item.entity_type})`,
                UPDATE: `Memperbarui ${item.entity_label} (${item.entity_type})`,
                DEACTIVATE: `Menonaktifkan ${item.entity_label}`,
                APPROVE: `Menyetujui dokumen ${label}`,
                POST: `Memposting dokumen ${label}`,
                PAYMENT_PAID: `Konfirmasi pembayaran LUNAS untuk ${label}${payload.payment_reference ? ' (Ref: ' + payload.payment_reference + ')' : ''}`,
                SUBMIT_WITH_GUARANTEE: `Mengajukan Sales Order ${label} dengan jaminan`,
                CREDIT_LIMIT_UPDATE: `Mengubah batas kredit customer ${item.entity_label}${payload.reason ? ' — ' + payload.reason : ''}`,
                EXPORT: `Mengunduh ekspor ${item.entity_label}${payload.format ? ' (' + payload.format + ')' : ''}`,
                PIN_SETUP: `Menyelesaikan pengaturan PIN MFA pertama kali untuk ${item.actor_username || label}`,
                LOGIN: `Login pengguna ${item.actor_username || label}`,
                ACCESS_DENIED: `Akses ditolak pada ${item.entity_label}`,
                QC_PASS: `Inspeksi QC ${label} dinyatakan LULUS`,
                QC_FAIL: `Inspeksi QC ${label} dinyatakan TIDAK LULUS`,
                RECORD_LEFTOVER: `Mencatat sisa bahan produksi pada ${label}`,
                CONFIRM_RECEIVED: `Konfirmasi penerimaan pengiriman ${label}`,
                DO_CREATED: `Membuat Surat Jalan ${label}`,
                DO_CONFIRMED_RECEIVED: `Konfirmasi penerimaan Surat Jalan ${label}`,
                DO_CANCELLED: `Membatalkan Surat Jalan ${label}${payload.reason ? ' — ' + payload.reason : ''}`,
                RELEASE: `Merilis ${label}`,
            };

            if (item.action === 'DO_CANCELLED') {
                return actionMap.DO_CANCELLED;
            }
            if (payload.reason) return String(payload.reason);
            if (payload.notes) return String(payload.notes);

            if (actionMap[item.action]) {
                return actionMap[item.action];
            }

            return `${item.action} pada ${item.entity_label}`;
        }

        function getFilterParams(page = 1) {
            const params = new URLSearchParams();
            const startDate = document.getElementById('filterStartDate').value.trim();
            const endDate = document.getElementById('filterEndDate').value.trim();
            const domain = document.getElementById('filterDomain').value.trim();
            const category = document.getElementById('filterCategory').value.trim();
            const status = document.getElementById('filterStatus').value.trim();
            const q = document.getElementById('filterQuery').value.trim();
            const userId = document.getElementById('filterUser').value.trim();

            if (startDate) params.set('start_date', startDate);
            if (endDate) params.set('end_date', endDate);
            if (domain) params.set('domain_code', domain);
            if (category) params.set('event_category', category);
            if (status) params.set('status', status);
            if (q) params.set('q', q);
            if (userId) params.set('user_id', userId);
            params.set('page', String(page));
            params.set('per_page', String(perPage));
            return params;
        }

        function updateExportLink() {
            const params = getFilterParams(1);
            params.delete('page');
            params.delete('per_page');
            const qs = params.toString();
            const csvBtn = document.getElementById('btnExportCsv');
            const pdfBtn = document.getElementById('btnExportPdf');
            if (csvBtn) {
                csvBtn.href = qs ? `${exportCsvBaseUrl}?${qs}` : exportCsvBaseUrl;
            }
            if (pdfBtn) {
                pdfBtn.href = qs ? `${exportPdfBaseUrl}?${qs}` : exportPdfBaseUrl;
            }
        }

        function renderKpis(summary) {
            if (!summary) return;
            document.getElementById('kpiTotalLogs').textContent = `${summary.total_logs ?? 0} Aktivitas`;
            document.getElementById('kpiTodayLogs').textContent = `Hari ini: ${summary.today_total ?? 0} aktivitas`;
            document.getElementById('kpiMasterLogs').textContent = `${summary.master_changes ?? 0} Aktivitas`;
            document.getElementById('kpiAuthLogs').textContent = `${summary.auth_total ?? 0} Aktivitas`;
            document.getElementById('kpiAuthBreakdown').textContent = `${summary.auth_success ?? 0} berhasil \u2022 ${summary.auth_failed ?? 0} gagal / ditolak`;
            document.getElementById('kpiFailedLogs').textContent = `${summary.failed_total ?? 0} Kejadian`;
        }

        function renderTable(items) {
            const tbody = document.getElementById('logTableBody');
            if (!items || items.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="jfn-empty-state">Tidak ada data log aktivitas sesuai filter yang dipilih.</td></tr>';
                return;
            }

            tbody.innerHTML = items.map((item) => {
                const domainBadge = DOMAIN_BADGE_CLASSES[item.domain_code] || 'jfn-chip-gray';
                const domainLabel = DOMAIN_LABELS[item.domain_code] || item.domain_code;
                const statusHtml = item.status === 'SUCCESS'
                    ? '<span class="jfn-chip jfn-chip-green">Berhasil</span>'
                    : '<span class="jfn-chip jfn-chip-red">Gagal / Ditolak</span>';
                const docTarget = item.document_number || item.entity_label;
                const summaryText = buildSummary(item);

                return `
                    <tr class="${item.status === 'FAILED' ? 'is-danger-row' : ''}">
                        <td class="jfn-mono jfn-nowrap small">${escHtml(formatDateTime(item.created_at))}</td>
                        <td class="jfn-nowrap">
                            <div class="fw-semibold">${escHtml(item.actor_full_name || item.actor_username || 'Sistem')}</div>
                            <div class="jfn-caption">${escHtml(item.role_name || item.role_code || 'Sistem')}</div>
                        </td>
                        <td class="jfn-nowrap"><span class="jfn-chip ${domainBadge}">${escHtml(domainLabel)}</span></td>
                        <td class="jfn-nowrap">${escHtml(item.action)}</td>
                        <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code">${escHtml(docTarget)}</span></td>
                        <td class="jfn-nowrap">${statusHtml}</td>
                        <td>${escHtml(summaryText)}</td>
                        <td class="text-end jfn-nowrap">
                            <button type="button" class="btn-jfn-secondary btn-jfn-sm js-log-detail" data-log-id="${item.id}">
                                Detail
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderPagination(pagination) {
            const infoEl = document.getElementById('logPaginationInfo');
            const ctrlEl = document.getElementById('logPaginationControls');
            const total = pagination?.total ?? 0;
            const page = pagination?.page ?? 1;
            const limit = pagination?.per_page ?? perPage;
            const totalPages = Math.max(1, Math.ceil(total / limit));

            if (total === 0) {
                infoEl.textContent = 'Menampilkan 0 aktivitas';
                ctrlEl.innerHTML = '';
                return;
            }

            const start = (page - 1) * limit + 1;
            const end = Math.min(total, page * limit);
            infoEl.textContent = `Menampilkan ${start}\u2013${end} dari ${total} aktivitas`;

            const buttons = [];
            buttons.push(`<button type="button" class="btn-jfn-secondary btn-jfn-sm" ${page <= 1 ? 'disabled' : ''} data-page="${page - 1}">Sebelumnya</button>`);

            const startPage = Math.max(1, page - 2);
            const endPage = Math.min(totalPages, startPage + 4);
            for (let p = startPage; p <= endPage; p++) {
                const cls = p === page ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm';
                buttons.push(`<button type="button" class="${cls}" data-page="${p}">${p}</button>`);
            }

            buttons.push(`<button type="button" class="btn-jfn-secondary btn-jfn-sm" ${page >= totalPages ? 'disabled' : ''} data-page="${page + 1}">Berikutnya</button>`);
            ctrlEl.innerHTML = buttons.join('');
        }

        async function loadLogs(page = 1) {
            currentPage = page;
            updateExportLink();
            const params = getFilterParams(page);

            try {
                const res = await fetch(`${apiBaseUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await res.json();

                if (!res.ok || json.status !== 'success') {
                    const msg = json.message || 'Gagal memuat data Master Log Activity.';
                    if (window.JfnERP?.toast) JfnERP.toast(msg, 'danger');
                    document.getElementById('logTableBody').innerHTML = `<tr><td colspan="8" class="jfn-empty-state text-danger">${escHtml(msg)}</td></tr>`;
                    return;
                }

                renderKpis(json.data.summary);
                renderTable(json.data.items);
                renderPagination(json.data.pagination);
            } catch (err) {
                document.getElementById('logTableBody').innerHTML = '<tr><td colspan="8" class="jfn-empty-state text-danger">Terjadi gangguan koneksi saat memuat log aktivitas.</td></tr>';
            }
        }

        function formatUserAgent(ua) {
            if (!ua) return '—';
            let browser = 'Browser Tidak Dikenal';
            const edgeMatch = ua.match(/Edg\/([\d.]+)/);
            const chromeMatch = ua.match(/Chrome\/([\d.]+)/);
            const firefoxMatch = ua.match(/Firefox\/([\d.]+)/);
            const safariMatch = ua.match(/Version\/([\d.]+).*Safari/);

            if (edgeMatch) browser = `Edge ${edgeMatch[1].split('.')[0]}`;
            else if (chromeMatch) browser = `Chrome ${chromeMatch[1].split('.')[0]}`;
            else if (firefoxMatch) browser = `Firefox ${firefoxMatch[1].split('.')[0]}`;
            else if (safariMatch) browser = `Safari ${safariMatch[1].split('.')[0]}`;

            let os = '';
            if (ua.includes('Windows NT 10.0')) os = 'Windows 10/11';
            else if (ua.includes('Mac OS X')) os = 'macOS';
            else if (ua.includes('Linux')) os = 'Linux';
            else if (ua.includes('Android')) os = 'Android';
            else if (ua.includes('iPhone') || ua.includes('iPad')) os = 'iOS';

            return os ? `${browser} \u2022 ${os}` : browser;
        }

        function renderChangeSummary(changes) {
            if (!Array.isArray(changes) || changes.length === 0) return '';
            const lines = [];

            changes.forEach((ch) => {
                if (!ch.changed) return;
                if (ch.type === 'list_diff') {
                    const parts = [];
                    if (ch.added && ch.added.length > 0) {
                        parts.push(`<div class="mt-1"><span class="jfn-chip jfn-chip-green me-1">+ Ditambahkan</span> ${ch.added.map((x) => `<span class="fw-semibold">${escHtml(x)}</span>`).join(', ')}</div>`);
                    }
                    if (ch.removed && ch.removed.length > 0) {
                        parts.push(`<div class="mt-1"><span class="jfn-chip jfn-chip-red me-1">&minus; Dihapus</span> ${ch.removed.map((x) => `<span class="fw-semibold">${escHtml(x)}</span>`).join(', ')}</div>`);
                    }
                    if (parts.length > 0) {
                        lines.push(`<div><span class="fw-semibold">${escHtml(ch.label)}:</span>${parts.join('')}</div>`);
                    }
                } else {
                    lines.push(`<div><span class="fw-semibold">${escHtml(ch.label)}:</span> dari <span class="jfn-mono fw-semibold" style="color: var(--jfn-red-soft-text);">${escHtml(ch.before)}</span> diubah menjadi <span class="jfn-mono fw-semibold" style="color: var(--jfn-green-text);">${escHtml(ch.after)}</span></div>`);
                }
            });

            return lines.join('<hr class="my-2 opacity-25">');
        }

        function renderComparisonColumn(changes, side) {
            if (!Array.isArray(changes) || changes.length === 0) {
                return '<div class="text-muted fst-italic">Tidak ada data</div>';
            }

            const color = side === 'before' ? 'var(--jfn-red-soft-text)' : 'var(--jfn-green-text)';
            return changes.map((ch) => {
                if (ch.type === 'list_diff') {
                    const list = ch[side] || [];
                    const listHtml = list.length > 0
                        ? `<ul class="mb-0 mt-1 ps-3">${list.map((itemText) => `<li style="color: ${color};">${escHtml(itemText)}</li>`).join('')}</ul>`
                        : '<span class="text-muted fst-italic">Kosong</span>';
                    return `
                        <div class="py-1 border-bottom border-light-subtle">
                            <div class="text-muted fw-semibold">${escHtml(ch.label)} (${list.length} item)</div>
                            ${listHtml}
                        </div>
                    `;
                }

                return `
                    <div class="d-flex justify-content-between gap-2 py-1 border-bottom border-light-subtle">
                        <span class="text-muted">${escHtml(ch.label)}</span>
                        <span class="fw-semibold jfn-mono text-end" style="color: ${ch.changed ? color : 'var(--jfn-text-primary)'};">${escHtml(ch[side])}</span>
                    </div>
                `;
            }).join('');
        }

        async function openLogDetail(logId) {
            try {
                const res = await fetch(`${apiBaseUrl}/${logId}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await res.json();
                if (!res.ok || json.status !== 'success') {
                    if (window.JfnERP?.toast) JfnERP.toast(json.message || 'Gagal memuat detail log.', 'danger');
                    return;
                }

                const item = json.data;
                currentDetailItem = item;
                const catLabel = CATEGORY_LABELS[item.event_category] || item.event_category;
                const domainLabel = DOMAIN_LABELS[item.domain_code] || item.domain_code;
                const sourceLabel = SOURCE_LABELS[item.source] || item.source;
                const tsFull = formatDateTime(item.created_at, true);

                document.getElementById('detailLogId').textContent = `#LOG-${item.id}`;
                const statusBadge = document.getElementById('detailStatusBadge');
                statusBadge.textContent = item.status === 'SUCCESS' ? 'Berhasil' : 'Gagal / Ditolak';
                statusBadge.className = item.status === 'SUCCESS' ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';

                document.getElementById('detailSubtitle').textContent = `${catLabel} \u2022 ${item.action} \u2022 ${tsFull} WIB`;
                document.getElementById('detailActor').innerHTML = `${escHtml(item.actor_full_name || 'Sistem')} <span class="jfn-mono text-muted small">${escHtml(item.actor_username || '')}</span>`;
                document.getElementById('detailRole').textContent = item.role_name || item.role_code || 'Sistem';
                document.getElementById('detailModule').textContent = `${domainLabel} \u2022 ${sourceLabel}`;
                document.getElementById('detailCategoryAction').textContent = `${catLabel} \u2022 ${item.action}`;
                document.getElementById('detailObject').textContent = item.document_number
                    ? `${item.document_number} (${item.entity_type})`
                    : `${item.entity_label} (${item.entity_type})`;
                document.getElementById('detailTimestamp').textContent = tsFull;
                document.getElementById('detailSummary').textContent = buildSummary(item);

                const changes = Array.isArray(item.changes) ? item.changes : [];
                const diffSection = document.getElementById('detailDiffSection');
                const changeSummaryEl = document.getElementById('detailChangeSummary');

                if (changes.length > 0) {
                    diffSection.classList.remove('d-none');
                    const summaryHtml = renderChangeSummary(changes);
                    if (summaryHtml !== '') {
                        changeSummaryEl.innerHTML = summaryHtml;
                        changeSummaryEl.classList.remove('d-none');
                    } else {
                        changeSummaryEl.classList.add('d-none');
                    }
                    document.getElementById('detailOldValues').innerHTML = renderComparisonColumn(changes, 'before');
                    document.getElementById('detailNewValues').innerHTML = renderComparisonColumn(changes, 'after');
                } else {
                    diffSection.classList.add('d-none');
                    changeSummaryEl.classList.add('d-none');
                }

                document.getElementById('detailIpAddress').textContent = item.ip_address || '—';
                const uaEl = document.getElementById('detailUserAgent');
                uaEl.textContent = formatUserAgent(item.user_agent);
                uaEl.title = item.user_agent || '';

                const payloadEntries = Object.entries(item.payload || {});
                const payloadWrap = document.getElementById('detailPayloadWrap');
                if (payloadEntries.length > 0) {
                    payloadWrap.classList.remove('d-none');
                    document.getElementById('detailPayload').textContent = payloadEntries
                        .map(([k, v]) => `${k}: ${typeof v === 'object' ? JSON.stringify(v) : v}`)
                        .join(' \u2022 ');
                } else {
                    payloadWrap.classList.add('d-none');
                }

                detailModal.show();
            } catch (err) {
                if (window.JfnERP?.toast) JfnERP.toast('Gagal memuat detail log aktivitas.', 'danger');
            }
        }

        document.getElementById('logFilterForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const startDate = document.getElementById('filterStartDate').value.trim();
            const endDate = document.getElementById('filterEndDate').value.trim();
            if (startDate !== '' && endDate !== '' && startDate > endDate) {
                if (window.JfnERP?.toast) {
                    JfnERP.toast('Tanggal mulai tidak boleh lebih besar dari tanggal selesai.', 'danger');
                }
                return;
            }
            ['filterStartDate', 'filterEndDate', 'filterDomain', 'filterCategory', 'filterStatus', 'filterUser'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', updateExportLink);
        });
        document.getElementById('filterQuery')?.addEventListener('input', updateExportLink);

        loadLogs(1);
        });

        document.getElementById('btnResetFilter').addEventListener('click', () => {
            document.getElementById('logFilterForm').reset();
            if (window.history && typeof window.history.replaceState === 'function') {
                window.history.replaceState({}, '', window.location.pathname);
            }
            ['filterStartDate', 'filterEndDate', 'filterDomain', 'filterCategory', 'filterStatus', 'filterUser'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', updateExportLink);
        });
        document.getElementById('filterQuery')?.addEventListener('input', updateExportLink);

        loadLogs(1);
        });

        document.getElementById('btnRefreshLogs').addEventListener('click', () => loadLogs(currentPage));

        document.getElementById('logTableBody').addEventListener('click', (e) => {
            const btn = e.target.closest('.js-log-detail');
            if (btn) {
                openLogDetail(btn.getAttribute('data-log-id'));
            }
        });

        document.getElementById('logPaginationControls').addEventListener('click', (e) => {
            const btn = e.target.closest('button[data-page]');
            if (btn && !btn.disabled) {
                loadLogs(Number(btn.getAttribute('data-page')));
            }
        });

        document.getElementById('btnCopySummary').addEventListener('click', async () => {
            if (!currentDetailItem) return;
            const text = `[#LOG-${currentDetailItem.id}] ${formatDateTime(currentDetailItem.created_at, true)} | ${currentDetailItem.actor_full_name} (${currentDetailItem.actor_username}) | ${currentDetailItem.domain_code} ${currentDetailItem.action} | ${buildSummary(currentDetailItem)}`;
            try {
                await navigator.clipboard.writeText(text);
                if (window.JfnERP?.toast) JfnERP.toast('Ringkasan log disalin ke clipboard.', 'success');
            } catch (e) {
                if (window.JfnERP?.toast) JfnERP.toast('Gagal menyalin ringkasan.', 'warning');
            }
        });

        const urlParams = new URLSearchParams(window.location.search);
        const filterFieldMap = {
            start_date: 'filterStartDate',
            end_date: 'filterEndDate',
            domain_code: 'filterDomain',
            event_category: 'filterCategory',
            status: 'filterStatus',
            q: 'filterQuery',
            user_id: 'filterUser',
        };
        Object.entries(filterFieldMap).forEach(([paramKey, elId]) => {
            const val = urlParams.get(paramKey);
            const el = document.getElementById(elId);
            if (val !== null && val !== '' && el) {
                el.value = val;
                el.dispatchEvent(new Event('change'));
            }
        });

        ['filterStartDate', 'filterEndDate', 'filterDomain', 'filterCategory', 'filterStatus', 'filterUser'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', updateExportLink);
        });
        document.getElementById('filterQuery')?.addEventListener('input', updateExportLink);

        loadLogs(1);
    })();
</script>
<?php $this->endSection(); ?>
