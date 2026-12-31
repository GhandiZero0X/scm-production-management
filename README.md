<div align="center">
  <img src="docs/assets/logo.svg" alt="Logo Sistem SCM &amp; Production PT Jatim Food Nusantara" width="120" />

  <h1>Sistem SCM &amp; Production Management</h1>
  <p><strong>PT Jatim Food Nusantara</strong></p>

  <p>
    Aplikasi web <em>Enterprise Supply Chain Management (SCM) &amp; Production Management</em> berbasis
    <strong>Make-to-Order (MTO)</strong> untuk mengintegrasikan proses produksi snack kentang secara <em>end-to-end</em>
    — mulai dari <em>Sales Order</em> multi-satuan, batas kredit &amp; pembayaran, perencanaan dan eksekusi produksi
    berlevel (L1–L3) dengan <em>gatekeeper</em> QC di setiap lini, penguncian HPP &amp; tanggal kedaluwarsa otomatis,
    pengendalian mutu akhir, pergudangan (FEFO, <em>Stock Balances</em>, &amp; <em>Stock Ledger</em>), pengiriman,
    hingga retur dan penggantian barang.
  </p>

  <p>
    <img src="https://img.shields.io/badge/PHP-8.5%2B%20(min%208.2)-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.5+" />
    <img src="https://img.shields.io/badge/CodeIgniter-4.7%2B-EE4323?style=flat-square&logo=codeigniter&logoColor=white" alt="CodeIgniter 4.7+" />
    <img src="https://img.shields.io/badge/PostgreSQL-18-4169E1?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL 18" />
    <img src="https://img.shields.io/badge/Bootstrap-5.3.9-7952B3?style=flat-square&logo=bootstrap&logoColor=white" alt="Bootstrap 5.3.9" />
    <img src="https://img.shields.io/badge/Timezone-Asia%2FJakarta-334155?style=flat-square" alt="Timezone Asia/Jakarta" />
    <img src="https://img.shields.io/badge/Arsitektur-Modular%20Monolith-0F766E?style=flat-square" alt="Arsitektur Modular Monolith" />
    <img src="https://img.shields.io/badge/Status-Active%20Development%20%2F%20UAT%20Ready-2563EB?style=flat-square" alt="Status Active Development / UAT Ready" />
    <img src="https://img.shields.io/badge/Lisensi-MIT-10B981?style=flat-square" alt="Lisensi MIT" />
    <img src="https://img.shields.io/badge/Database-55%20Tabel-1E40AF?style=flat-square" alt="Database 55 Tabel" />
    <img src="https://img.shields.io/badge/Bahasa-ID%20%7C%20EN%20%7C%20JA-0284C7?style=flat-square" alt="Bahasa ID | EN | JA" />
    <img src="https://img.shields.io/badge/Pengujian-224%20PHPUnit-16A34A?style=flat-square" alt="Pengujian 224 PHPUnit" />
  </p>

  <p>
    <a href="#visual-walkthrough">Visual Walkthrough</a> &middot;
    <a href="#tentang-aplikasi">Tentang Aplikasi</a> &middot;
    <a href="#fitur">Fitur</a> &middot;
    <a href="#instalasi">Instalasi</a> &middot;
    <a href="#akun-awal">Akun Awal</a> &middot;
    <a href="#hak-akses-per-peran">Hak Akses</a> &middot;
    <a href="#pengujian">Pengujian</a> &middot;
    <a href="#roadmap">Roadmap</a> &middot;
    <a href="#pemecahan-masalah">Pemecahan Masalah</a>
  </p>
</div>

---

## Navigasi Cepat

- [Visual Walkthrough](#visual-walkthrough)
- [Tentang Aplikasi](#tentang-aplikasi)
- [Fitur](#fitur)
- [Teknologi](#teknologi)
- [Kebutuhan Sistem](#kebutuhan-sistem)
- [Instalasi](#instalasi)
- [Akun Awal](#akun-awal)
- [Hak Akses per Peran](#hak-akses-per-peran)
- [Aturan Bisnis Penting](#aturan-bisnis-penting)
- [Struktur Proyek](#struktur-proyek)
- [Dokumentasi](#dokumentasi)
- [Pengujian](#pengujian)
- [Backup dan Restore Database](#backup-dan-restore-database)
- [Pemecahan Masalah](#pemecahan-masalah)
- [Roadmap](#roadmap)
- [Lisensi](#lisensi)

---

## Visual Walkthrough

> Direkam langsung dari lingkungan `localhost` resolusi **1280×800** ke format animasi **WebP** teroptimasi menggunakan data *seeder* terbaru lintas seluruh peran operasional dan manajemen.

<table>
  <tr>
    <td width="50%" align="center" valign="top">
      <strong>1. Admin Master Data (<code>admin_jfn</code>)</strong><br /><br />
      <img src="docs/media/demo-01-admin.webp" alt="Visual Walkthrough Admin Master Data" width="100%" /><br />
      <sub>Login MFA PIN 6 digit, Admin Dashboard, Master Item FG (<code>net_weight_grams</code> &amp; <code>shelf_life_months</code>), Master Role beserta matriks 12 <em>permission</em>, serta Pengaturan 3 mode tema dan multi-bahasa (<code>ID</code>/<code>EN</code>/<code>JA</code>).</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <strong>2. Sales Staff (<code>sales_jfn</code>)</strong><br /><br />
      <img src="docs/media/demo-02-sales.webp" alt="Visual Walkthrough Sales Staff" width="100%" /><br />
      <sub>Sales Dashboard, Daftar &amp; Form Sales Order multi-satuan (<code>PCS/Pack/Dus/Karton/Pallet</code>) dengan diskon bertingkat dan indikator 3 Zona HPP, detail SO konfirmasi pembayaran DP/DO, serta halaman Retur Penjualan.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center" valign="top">
      <strong>3. Manager Sales &amp; Manajemen / Pimpinan (<code>mgr_sales</code> &amp; <code>mgmt_jfn</code>)</strong><br /><br />
      <img src="docs/media/demo-03-manager-management.webp" alt="Visual Walkthrough Manager Sales dan Manajemen Pimpinan" width="100%" /><br />
      <sub>Antrean Approval SO berjenjang, Skema Diskon Bertingkat, Laporan Laba Rugi, pengelolaan Batas Kredit Permanen/Sementara Customer (<code>UC-33</code>), dan Verifikasi Dokumen PDF SHA-256 (<code>/verify-documents</code>).</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <strong>4. PPIC Manager (<code>ppic_jfn</code>)</strong><br /><br />
      <img src="docs/media/demo-04-ppic.webp" alt="Visual Walkthrough PPIC Manager" width="100%" /><br />
      <sub>PPIC Dashboard, Master BOM 3 Level (L1–L3) dengan pemisahan <em>Takaran Masak</em>, <em>Cadangan Rework</em>, Perlengkapan QC, serta aksi <em>Jadikan Default</em>, Master Harga Standar (<code>RM</code>/<code>JASA</code>/<code>QC_CONSUMABLE</code>), dan Laporan Produksi &amp; HPP.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center" valign="top">
      <strong>5. Production Staff (<code>prod_jfn</code>)</strong><br /><br />
      <img src="docs/media/demo-05-production.webp" alt="Visual Walkthrough Production Staff" width="100%" /><br />
      <sub>Production Dashboard, detail PRO (<code>BTH-PRO</code>) &amp; Work Order berlevel L1–L3 (KG/PCS, meteran utilitas, cadangan <code>WH-PROD</code>), serta PRO Result dengan penguncian <code>expired_date</code> otomatis dari WO L3 tanpa kolom harga/HPP.</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <strong>6. Warehouse Staff (<code>wh_jfn</code>)</strong><br /><br />
      <img src="docs/media/demo-06-warehouse.webp" alt="Visual Walkthrough Warehouse Staff" width="100%" /><br />
      <sub>Warehouse Dashboard dengan peringatan Near-Expiry/Expired, proses SPBB FEFO netto, IR Receipt dengan <code>expired_date</code> FG <em>read-only</em>, serta Kartu Stok &amp; Rekap Saldo per Item (kolom <code>Satuan</code>, <code>Masuk (IN)</code>, dan <code>Keluar (OUT)</code> bernilai <code>0</code>).</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center" valign="top">
      <strong>7. QC Inspector (<code>qc_jfn</code>)</strong><br /><br />
      <img src="docs/media/demo-07-qc.webp" alt="Visual Walkthrough QC Inspector" width="100%" /><br />
      <sub>QC Dashboard dengan grafik tren &amp; <em>pass rate</em> per lini, Line QC Inspections (<code>QCI</code> L1–L3 + pencatatan pemakaian Perlengkapan QC), serta Final IR dinamis &amp; Master Parameter QC (verifikasi label/batch/<code>expired_date</code> resmi <code>QCP-FIN-01</code>).</sub>
    </td>
    <td width="50%" align="center" valign="top">
      <strong>8. Logistics Staff (<code>log_jfn</code>)</strong><br /><br />
      <img src="docs/media/demo-08-logistics.webp" alt="Visual Walkthrough Logistics Staff" width="100%" /><br />
      <sub>Logistics Dashboard, Antrean &amp; Riwayat Delivery Order (Reguler, <code>DO-REJ</code>, Pengganti) beserta indikator stok tersedia dan penonaktifan tombol saat stok 0, serta detail DO (alamat kirim <em>read-only</em>, PIC customer, dan status <em>Diterima</em> / <code>received_at</code>).</sub>
    </td>
  </tr>
</table>

---

## Tentang Aplikasi

**Sistem SCM & Production Management — PT Jatim Food Nusantara** menerjemahkan spesifikasi *Business Requirements Document (BRD) v2*, *Software Requirements Specification (SRS) v14*, serta *Lampiran C — Kontrak Integrasi Service Contract & REST API* (melengkapi *Kontrak API v4*) ke dalam satu platform terpadu untuk menggantikan proses penjualan, gudang, produksi, *quality control*, dan logistik yang sebelumnya berjalan terpisah.

> **Status Pengembangan:** Repositori berada pada tahap **Active Development / UAT Ready**. Skema basis data **55 tabel PostgreSQL 18** (`155` *CHECK constraint*, `3` fungsi & `6` *trigger*), **34 Use Case (`UC-01`–`UC-34`)**, **77 FR**, **28 NFR**, **39 BR**, seluruh modul **Modular Monolith** (`app/Modules/{Core,D1,D2,D3,D4}`), *seeder* master & histori transaksi, rangkaian pengujian PHPUnit (**167** test case di `tests/testing/`, **50** unit test, dan **7** feature test), serta koleksi **Postman E2E API** telah terimplementasi dan siap untuk pengujian penerimaan pengguna (*User Acceptance Testing* / UAT) menggunakan data *development/dummy*.

### Arsitektur Modular Monolith

Sistem diimplementasikan sebagai **Modular Monolith** dengan **55 tabel PostgreSQL 18** (`13` Core, `8` D1, `14` D2, `9` D3, `11` D4) dan zona waktu standar **`Asia/Jakarta`**. Komunikasi transaksi internal antar-domain wajib menggunakan **Service Contract / Interface** (`app/Contracts/`) dalam **1 DB Transaction** (tanpa *self-HTTP call*), sedangkan **REST API v1** diekspos terdokumentasi untuk integrasi eksternal dan pengujian (mis. Postman). Penulisan langsung ke tabel transaksi domain lain dilarang.

| Kode | Modul (`app/Modules/`) | Kepemilikan Data Utama | Layanan & Implementasi Utama |
| :--- | :--- | :--- | :--- |
| **Core** *(13 Tabel)* | `app/Modules/Core` — Core System & Shared Master | `users` (MFA Hybrid, TOTP, Single Session), `roles`, `permissions`, `role_permissions`, `email_otp_codes`, `user_recovery_codes`, `user_auth_tokens` (Remember-Me & Reset Password), `document_sequences`, `master_log_activities`, `units` (11 satuan termasuk `BAR` untuk Gas LPG), `items` (`FG`/`RM`/`JASA`/`QC_CONSUMABLE`, `net_weight_grams`, & `shelf_life_months` khusus FG), `item_unit_conversions`, `customers` (Batas Kredit Permanen, Batas Kredit Sementara, & Termin 14 hari) | MFA Hybrid 3 faktor (**Email OTP**, **TOTP Authenticator RFC 6238**, **PIN 6 digit**), Remember-Me & Reset Password, Recovery Code khusus `admin_master`, Single Active Session, Lock Screen idle (`auth.idleLockSeconds`), Master Role dinamis (`UC-34`, 12 permission), tema 3 mode, multi-bahasa (`default`, `id`, `en`, serta `ja` eksperimental), verifikasi keaslian PDF resmi (QR HMAC-SHA256 & arsip SHA-256), Audit Trail *append-only* |
| **D1** *(8 Tabel)* | `app/Modules/D1` — Sales & Procurement | `item_selling_prices`, `discount_schemes` (1 tabel + `tiers jsonb`), `reject_price_schemes`, `sales_orders`, `sales_order_items` (multi-satuan jual & `*_base`), `payment_confirmations` (DP & pelunasan DO), `sales_returns`, `sales_return_items` | Approval berjenjang (**Manager Sales** untuk zona Aman/Peringatan & kasus batas kredit/DP; **Manajemen/Pimpinan** untuk zona Bahaya dengan `non_profit_reason` & `non_profit_notes`), batas kredit permanen & sementara (`UC-33`), konfirmasi DP/pelunasan DO, retur minimal 1.000 PCS & batas kumulatif 20% + `exception_notes` (berbasis durasi sejak `received_at`), laporan penjualan, status SO & laba rugi |
| **D2** *(14 Tabel)* | `app/Modules/D2` — Warehouse & Inventory | `warehouses`, `warehouse_locations`, `batches` (`pro_id`, `parent_batch_id`, `batch_kind`), `rm_receivings` & `rm_receiving_items`, `spbb_documents` & `spbb_items` (hanya `AWAL` & `LANJUTAN`), `ir_receipts` & `ir_receipt_items`, `return_receipts` & `return_receipt_items`, `do_dispatch_allocations`, `stock_balances` (*row-lock* `SELECT ... FOR UPDATE`), `stock_ledger` (termasuk `QC_CONSUME`) | Receiving RM (`PERUSAHAAN` & `UMKM`, input manual `expired_date` untuk `RM`/`QC_CONSUMABLE`), SPBB Awal berstatus `Requested` tetap terbit meski stok kurang (+ tombol `+ Terima / Restok RM`), SPBB FEFO netto (potong sisa `WH-PROD`), **IR Receipt dengan `expired_date` produk jadi (`FG`) bersifat *read-only*** mengikuti `pro_results.expired_date`, Rekap Saldo per Item, Export PDF SPBB A4 Landscape |
| **D3** *(9 Tabel)* | `app/Modules/D3` — Production | `item_standard_costs` (`RM`, `JASA`, `QC_CONSUMABLE`), `bom_headers`, `bom_levels` (`L1`, `L2`, `L3`), `bom_items` (pemisahan `qty_recipe` & `qty_reserve` + Perlengkapan QC per level), `production_orders` (`batch_number` `BTH-PRO`), `pro_so_allocations`, `work_orders` (**L1 Penggorengan KG**, **L2 Pembumbuan KG**, **L3 Pengemasan PCS**), `wo_bom_snapshots`, `pro_results` (`shelf_life_months_snapshot`, `expired_date`) | Master BOM `Jadikan Default` / `Buat Versi Baru` (versi non-default boleh dipilih saat buat PRO untuk pesanan khusus dengan alasan wajib), pemisahan takaran masak & cadangan Rework, Perlengkapan QC di tiap level L1–L3, batch induk `BTH-PRO` & sub-batch `-RJ`, alasan selisih pemakaian wajib (`FR-D3-14`), pembatasan harga/HPP hanya peran berwenang (`FR-D3-15`), kalkulasi & penguncian otomatis `expired_date` FG pada `pro_results` (`DATE(WO L3 completed_at) + shelf_life_months`) |
| **D4** *(11 Tabel)* | `app/Modules/D4` — Quality & Logistics | `qc_parameters` (10 parameter aktif: `WO_L1`, `WO_L2`, `WO_L3`, `FINAL_IR`), `wo_qc_inspections`, `wo_qc_inspection_details`, `wo_qc_consumable_usages` (pemakaian nyata Perlengkapan QC oleh QC Inspector), `inspection_reports`, `ir_parameter_results`, `ir_hold_resolutions`, `return_inspections`, `reject_dispositions`, `delivery_orders` (status bayar & jatuh tempo), `delivery_order_items` | Gatekeeper QC In-Process per lini WO L1–L3 (`QCI-YYYYMM-XXXX`, termasuk berat sampel min & rata-rata ≥ 100g di L3) + alur Rework, Final IR dinamis dari `qc_parameters` + verifikasi label/batch/`expired_date` resmi (`QCP-FIN-01`), penyelesaian Hold & disposisi Reject, DO multi-satuan (stok tersedia, alamat *read-only* + PIC customer, tombol nonaktif bila stok 0), status pembayaran & jatuh tempo DO |

### Alur Proses Bisnis End-to-End (Make-to-Order)

```mermaid
flowchart TD
    RM["Receiving RM (PERUSAHAAN / UMKM, Input Expiry Manual, WH-RM)"] --> SO["Sales Order Multi-Satuan, Kredit & Approval Berjenjang"]
    SO -->|"SO Reguler MTO"| PRO["PRO (BTH-PRO) & Rilis WO L1-L3 (KG / PCS)"]
    SO -->|"SO-REJ Bypass Produksi"| DOREJ["DO-REJ (WH-DEFECT)"]
    PRO -->|"SPBB Awal Requested ke Posted"| SPBB["SPBB FEFO Netto (Potong Sisa WH-PROD)"]
    SPBB --> EXEC["Eksekusi WO L1-L3, Meteran Utilitas & Sisa WH-PROD"]
    EXEC --> QCI["Gatekeeper QC Lini WO L1-L3 (QCI) & Pemakaian Perlengkapan QC"]
    QCI -->|"TIDAK_LULUS"| REWORK["Alur Rework (Cadangan WH-PROD) & Cek Ulang"]
    REWORK --> QCI
    QCI -->|"L1-L3 LULUS"| PRORES["PRO Result (Kunci HPP & expired_date Otomatis dari WO L3)"]
    PRORES --> QC["Final IR (Parameter Dinamis & Verifikasi Label/Batch/Expiry)"]
    QC -->|"Accepted"| WHFG["IR Receipt ke WH-FG (Terkunci so_id, Expiry Read-Only)"]
    QC -->|"Rejected"| WHDEF["IR Receipt ke WH-DEFECT (Sub-batch RJ, Expiry Read-Only) & Disposisi"]
    QC -->|"Hold dengan hold_notes"| HOLD["Karantina QC (Release / Confirm)"]
    WHFG --> DO["Delivery Order Multi-Satuan, Diterima (received_at) & Pelunasan"]
    DOREJ --> DO
    DO -->|"Retur Min 1.000 PCS, Batas 20%"| RET["Retur, Return Receipt & PRO/DO Pengganti"]
    DO -->|"Selesai"| RPT["Laporan Penjualan, HPP, Laba Rugi, Verifikasi PDF & Master Log"]
    RET --> RPT
```

### Di Luar Ruang Lingkup MVP

Hal-hal berikut berada di luar cakupan rilis saat ini: modul PR/PO (*backlog* fase 2), perhitungan PPN/PPh, *invoicing* dan modul piutang akuntansi penuh, pembatalan SO (*Cancel / Partial Cancel*), *Incoming QC*, *stock opname*, penjadwalan kapasitas mesin, perhitungan biaya tenaga kerja, *scrap disposal*, pencetakan label barcode/QR fisik pada kemasan, serta manajemen armada/tracking kurir pihak ketiga.

---

## Fitur

### 1. Core System (Lintas Domain)
- **MFA Hybrid 3 Faktor & Token Autentikasi**:
  - **Email OTP (Mode Online)**: Kode OTP sekali pakai dikirim via SMTP dengan batas masa berlaku maksimal **1 menit (60 detik)** (`AUTH_EMAIL_OTP_TTL_SECONDS = 60`), *cooldown* kirim ulang 60 detik, dan indikator durasi koneksi server.
  - **TOTP Authenticator (RFC 6238)**: Kode 6 digit berbasis waktu **30 detik** menggunakan pustaka `spomky-labs/otphp` + QR Code (`chillerlan/php-qrcode` / `bacon/bacon-qr-code`), jendela verifikasi maksimal 60 detik, aktivasi QR & nonaktivasi mandiri, reset oleh Admin Master Data, serta mekanisme *anti-replay* (`totp_last_used_timestep`).
  - **PIN 6 Digit (Mode Offline / Fallback)**: Akun baru (`mfa_enabled = false`) wajib melakukan *setup* awal **PIN** 6 digit pada login pertama yang otomatis mengaktifkan MFA (`mfa_enabled = true`). Tersedia pula fitur **Ubah PIN** mandiri di halaman **Keamanan Akun**.
  - **Remember-Me & Lupa/Atur Ulang Kata Sandi (`user_auth_tokens`)**: *Remember-Me* berbasis cookie 24 jam (tetap mewajibkan verifikasi MFA) serta atur ulang kata sandi melalui tautan token ter-hash SHA-256 berbatas waktu 30 menit.
  - **Recovery Code Khusus `admin_master`**: Kode pemulihan darurat sekali pakai (8 kode yang dapat diregenerasi, disimpan ter-hash pada `user_recovery_codes`) khusus peran `admin_master`.
- **Kebijakan Sesi**:
  - **Single Active Session** (`active_session_token`): satu akun hanya dapat memiliki 1 sesi aktif pada satu waktu.
  - **Batas Sesi Absolut**: maksimal **1 hari (24 jam / 86.400 detik)** melalui `AUTH_SESSION_MAX_LIFETIME_SECONDS = 86400`.
  - **Lock Screen Idle**: dapat dikonfigurasi melalui `.env` (`auth.idleLockSeconds`, default `3600` detik / 1 jam). Saat batas idle tercapai, layar dikunci di sisi server tanpa memutus sesi dan dibuka menggunakan PIN 6 digit (pengguna juga dapat menyalakan/mematikan fitur ini secara mandiri di menu **Pengaturan**).
- **Master Role & Hak Akses Dinamis (`UC-34`)**: CRUD Master Role beserta matriks 12 *permission* dinamis oleh Admin Master Data. Sembilan peran inti tidak dapat dihapus, hak inti Admin tidak dapat dicabut, dan Admin tidak memiliki hak tulis Master BOM.
- **Pengaturan Terpadu (Tema 3 Mode & Multi-Bahasa)**:
  - **Tema 3 Mode Persisten**: *High Contrast Light / Outdoor* (bawaan peran lapangan: Production, Warehouse, QC, Logistics), *Dark / Office Dark Mode*, dan *Standard Light*.
  - **Pilihan Bahasa Antarmuka (`app/Language/`)**: mendukung `default`, `id` (Bahasa Indonesia baku), `en` (English), serta `ja` (日本語 — eksperimental) pada seluruh modul antarmuka dan dokumen cetak.
- **Verifikasi Keaslian PDF Resmi (`FR-SYS-15`)**:
  - **QR Tanda Tangan HMAC-SHA256** (halaman verifikasi publik `/verify/doc/{type}/{id}/{token}`) untuk dokumen PDF resmi lintas domain (SO, Retur, SPBB, PRO, QCI, IR, IRR, DO).
  - **Arsip & Pengecekan Hash SHA-256** (`/verify-documents`, unggah berkas PDF maks. 5 MB tanpa disimpan ke server) khusus **Manager Sales** dan **Manajemen/Pimpinan** untuk memverifikasi integritas PDF Sales Order dan Retur; bila tidak valid, data dokumen tidak ditampilkan.
- **Keamanan Aplikasi 6 Pilar**: CSRF Protection (`X-CSRF-TOKEN`), Anti-XSS (`esc()` & `textContent`), Anti Mass Assignment (`$allowedFields` & whitelist DTO), Anti Open Redirect (`SafeRedirect`), RBAC Server-Side & Anti-IDOR, serta Audit Trail *append-only* (`master_log_activities`) dengan redaksi kredensial otomatis.
- **Master Satuan (`units`), Konversi Satuan Jual (`item_unit_conversions`) & Master Item Terpadu (`items`)**: 11 satuan standar (`PCS`, `PACK`, `DUS`, `KARTON`, `PALLET`, `KG`, `GRAM`, `LITER`, `KWH`, `M3`, dan **`BAR`** untuk Gas LPG), konversi satuan jual per item FG, dan tipe item `FG` (menyimpan `net_weight_grams` & `shelf_life_months`), `RM`, `JASA` (utilitas non-inventori), serta `QC_CONSUMABLE`.
- **Penomoran Dokumen Otomatis & Ekspor Terpusat (Excel `.xlsx` & PDF)**: Generator aman konkurensi (`SELECT ... FOR UPDATE`) untuk 14 jenis dokumen (`SO`, `SO-REJ`, `RET`, `RR`, `PRO`, `WO`, `SPBB`, `QCI`, `IR`, `IRR`, `IRR-RCV`, `DO`, `DO-REJ`, `RCV`), serta layanan ekspor **Excel (`.xlsx`)** berbasis `phpoffice/phpspreadsheet` (dengan proteksi *Excel Formula Injection*) dan **PDF** (`dompdf/dompdf`) berkop resmi.

### 2. D1 — Sales & Procurement
- **Master Customer, Batas Kredit & Termin Pembayaran (`UC-03`, `UC-33`)**: Identitas customer dikelola Admin Master Data (tanpa akses data kredit), sedangkan **Batas Kredit Permanen**, **Batas Kredit Sementara** (periode berlaku + alasan wajib + dapat diakhiri manual tanpa menimpa limit normal), dan **Termin Pembayaran** (default 14 hari) dikelola khusus oleh **Manajemen/Pimpinan (Direksi)**.
- **Margin Jual Standar, Skema Diskon 1 Tabel & Harga Reject (`UC-05`)**: `item_selling_prices`, `discount_schemes` (`tiers jsonb`, metode Progresif / All-Unit berbasis `qty_ordered_base`, batas *Floor Price*), serta `reject_price_schemes` dikelola oleh **Manager Sales**.
- **Sales Order Multi-Satuan, Kredit/DP & Approval Berjenjang (`UC-07`, `UC-08`)**: Pemesanan `PCS/Pack/Dus/Karton/Pallet`, harga normal otomatis dari API estimasi HPP D3, validasi **Pengaman HPP 3 Zona** (zona Aman/Peringatan ke **Manager Sales**; zona Bahaya di bawah HPP wajib mengisi `non_profit_reason` & `non_profit_notes` lalu masuk approval **Manajemen/Pimpinan**). SO yang melebihi batas kredit efektif disimpan sebagai *Draft* dengan opsi `LUNAS_DULU` atau `JAMINAN` (DP) dan konfirmasi pembayaran dicatat pada `payment_confirmations` (termasuk unggah bukti transfer maks. 2 MB & dukungan *refund* DP).
- **Retur Penjualan & Laporan (`UC-09`, `UC-10`, `UC-26`)**: Pengajuan retur berbasis DO berstatus *Diterima* dengan tampilan durasi sejak `received_at`, minimal pesanan **1.000 PCS**, batas kumulatif **20%** per item SO (pelampauan wajib `exception_notes`), pengurangan otomatis atas retur sebelumnya pada item DO yang sama, serta Laporan Penjualan (`reports/sales`), Laporan Status SO (`reports/so-status`), dan Laporan Laba Rugi.

### 3. D2 — Warehouse & Inventory
- **Master Warehouse & Location (`UC-04`)**: 4 gudang terpisah (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) dan lokasi rak penyimpanan.
- **Receiving Bahan Baku (RM) — `PERUSAHAAN` & `UMKM` (`UC-15`)**: Pencatatan penerimaan mandiri item `RM` & `QC_CONSUMABLE` ke `WH-RM` dengan nomor Batch/Lot unik dan **input manual `expired_date`** oleh Warehouse Staff, mendukung supplier `PERUSAHAAN` (wajib nomor dokumen supplier) maupun `UMKM` (tanpa dokumen supplier).
- **Monitoring Umur Stok, FEFO & Rekap Saldo per Item (`UC-18`)**: Klasifikasi otomatis **Aktif**, **Near-Expiry** (≤ 14 hari), dan **Expired** (diblokir otomatis dari SPBB & produksi), serta Rekap Saldo terkelompok per Item.
- **SPBB FEFO Netto (`AWAL` & `LANJUTAN`) & Export PDF A4 Landscape (`UC-16`)**: Rilis SPBB Awal L1–L3 sekaligus berstatus `Requested` setelah memotong sisa aktif `WH-PROD` secara FEFO (tetap terbit meski stok `WH-RM` kurang, menampilkan indikator *Stok Kurang*/*Stok Kosong* beserta tombol **`+ Terima / Restok RM`**). SPBB Lanjutan hanya untuk pengecualian bila cadangan habis (wajib `parent_spbb_id` berstatus `Posted` & alasan). Mendukung cetak PDF berkop resmi format **A4 Landscape** satuan maupun rekap 1 PDF per PRO.
- **IR Receipt (*Read-Only Expiry FG*), Return Receipt (`RR`) & Picking DO (`UC-17`, `UC-19`)**: Posting hasil QC (`Accepted` terkunci per `so_id` ke `WH-FG`, `Rejected` ke `WH-DEFECT` dengan sub-batch `-RJ`, `Hold` tidak diposting) menggunakan **`expired_date` resmi yang terkunci (*read-only*) dari Produksi (`pro_results.expired_date`)**, penerimaan fisik retur (`RR`), serta pengeluaran DO via `do_dispatch_allocations` dengan *row-lock* `SELECT ... FOR UPDATE` pada `stock_balances` & mutasi atomik `stock_ledger` (termasuk mutasi `QC_CONSUME`).

### 4. D3 — Production
- **Master Harga Standar (`item_standard_costs`) & Master BOM L1–L3 (`UC-06`, `UC-30`)**: Pengelolaan harga/tarif standar `RM`, utilitas `JASA` (`KWH`, `M3`, `BAR`), dan `QC_CONSUMABLE` eksklusif oleh **PPIC Manager** (`FR-D3-15`). Master BOM terdiri dari 3 level (`L1 Penggorengan`, `L2 Pembumbuan`, `L3 Pengemasan`) dengan mode input *Per 1 PCS* atau *Per Batch*, pemisahan `qty_recipe` & `qty_reserve` (`reserve_pct`), serta bagian **Perlengkapan QC** di tiap level. Perubahan resep memakai **`Buat Versi Baru`** dan aktivasi via **`Jadikan Default`** (tanpa menunggu QC; Production Staff dapat memilih versi non-default untuk pesanan khusus dengan alasan wajib).
- **PRO, Batch Induk `BTH-PRO`, & WO Berlevel L1–L3 (`UC-11`, `UC-12`, `UC-13`)**: Pembuatan PRO (Tunggal, Konsolidasi multi-SO, Tambahan Retur) membentuk batch induk `BTH-PRO-YYYYMM-XXXXXX` dan 3 WO: **L1 Penggorengan (KG)**, **L2 Pembumbuan (KG)**, dan **L3 Pengemasan (PCS)**. Eksekusi WO mencatat pemakaian aktual, meteran utilitas kumulatif (`meter_start`/`meter_end`), sisa bahan `WH-PROD`, serta **alasan selisih wajib** bila pemakaian/output menyimpang dari standar (`FR-D3-14`).
- **PRO Result, Kunci HPP & Tanggal Kedaluwarsa FG Otomatis (`UC-14`)**: Setelah seluruh WO L1–L3 *Completed* dan lulus QC, `PRO Result` mengunci snapshot HPP bersih serta **menghitung dan mengunci otomatis** `shelf_life_months_snapshot` dan `expired_date` produk jadi dari `DATE(WO L3 completed_at) + items.shelf_life_months` (pada WO L3 ditampilkan pula referensi tanggal kedaluwarsa cetak kemasan; bila L3 menjalani Rework, tanggal mengikuti `completed_at` L3 terbaru yang lulus QC). Production Staff tidak melihat harga standar maupun HPP (`FR-D3-15`).

### 5. D4 — Quality & Logistics
- **Master Parameter QC (`qc_parameters`, `UC-31`)**: 10 parameter mutu aktif pada 4 tahap (`WO_L1`, `WO_L2`, `WO_L3`, `FINAL_IR`) dengan tipe uji `BOOLEAN_STATUS`, `NUMERIC_MIN`, `NUMERIC_MAX`, dan `NUMERIC_RANGE`.
- **Gatekeeper QC In-Process per Lini WO L1–L3 (`QCI`) & Perlengkapan QC (`UC-20`, `UC-32`)**: Inspeksi mutu wajib pada tiap tahap WO setelah selesai (pada L3 mencakup pencatatan berat sampel minimum & rata-rata ≥ 100g). **QC Inspector** adalah satu-satunya peran yang mencatat pemakaian nyata Perlengkapan QC (`wo_qc_consumable_usages` → `QC_CONSUME` FEFO dari `WH-PROD`). Kegagalan parameter wajib memicu **Rework** memakai cadangan `WH-PROD` hingga lulus inspeksi ulang (`check_sequence + 1`).
- **Final Inspection Report (IR) Dinamis, Verifikasi Label/Expiry, Hold & Disposisi Reject (`UC-21`, `UC-22`, `UC-23`)**: Evaluasi parameter `FINAL_IR` secara dinamis dengan tampilan menonjol `Batch Produksi` dan `Tanggal Kedaluwarsa Resmi` terkunci dari PRO Result untuk verifikasi kemasan (`QCP-FIN-01`), kewajiban `hold_notes` saat `qty_hold > 0`, penyelesaian Hold (*Release* / *Confirm*), disposisi Reject (`SIAP_JUAL_REJECT`), serta verifikasi IR Retur & pembuatan IR Retur.
- **Delivery Order (DO) Multi-Satuan & Pelunasan (`UC-24`, `UC-25`)**: Penerbitan **DO Reguler**, **DO-REJ**, dan **DO Pengganti** (`is_billable = false`) dengan tampilan stok tersedia (`WH-FG` / `WH-DEFECT`), alamat kirim *read-only* dari SO + PIC/Kontak customer, penonaktifan tombol **Buat DO** saat stok 0, pencatatan `received_at`, status pembayaran & jatuh tempo DO, serta cetak PDF Surat Jalan.

### 6. Real-Time UX & Standar Antarmuka
- **Live Auto-Refresh DOM & Live Sidebar Badges**: Pembaruan parsial `data-live-refresh-zone` tanpa *reload* penuh (`LiveSyncService`) serta pembaruan angka indikator antrean pada sidebar lintas domain D1–D4.
- **Pop-up Toast Notifikasi Real-Time & Lonceng Topbar**: Polling berbasis kursor ke `GET /notifications/poll` (`NOTIF_POLL_INTERVAL_SECONDS` & `NOTIF_POPUP_DURATION_SECONDS`) untuk 8 peran operasional & manajemen (`RoleNotificationService`).
- **Antarmuka Enterprise 3 Mode Tema & Ramah Pengguna Senior**: Sudut tegas `4px`, kontras tinggi, kompatibel penuh di 3 mode tema (*High Contrast Light / Outdoor*, *Dark*, *Standard Light*), warna pembeda nomor dokumen D3/D4, serta pemisahan tegas kolom **`Satuan`**, **`Masuk (IN)`**, dan **`Keluar (OUT)`** dengan menampilkan **`0`** (bukan `-`).

---

## Teknologi

| Komponen | Teknologi / Package | Keterangan |
| :--- | :--- | :--- |
| **Bahasa Pemrograman** | PHP `8.5.x` *(minimal `^8.2` di `composer.json`)* | Ekstensi wajib: `intl`, `mbstring`, `pgsql`, `pdo_pgsql`, `json`, `curl`, `openssl`, `gd`, `dom`, `xml`, `zip` |
| **Framework Backend** | `codeigniter4/framework: ^4.7` | Modular Monolith (`app/Modules/{Core,D1,D2,D3,D4}`), Service Contract (`app/Contracts/`) & REST API v1 |
| **Basis Data** | PostgreSQL `18` | **55 tabel**, `155` *CHECK constraint*, `6` *trigger*, tipe `numeric` presisi, `jsonb`, *row-locking* `SELECT ... FOR UPDATE` |
| **Zona Waktu** | `Asia/Jakarta` (`WIB` / `UTC+7`) | Dikonfigurasi konsisten di `app/Config/App.php` & `.env` |
| **Antarmuka Pengguna** | Bootstrap `5.3.9` + Vanilla JS | Responsif, 3 mode tema, 4 locale (`default`, `id`, `en`, `ja`), *live partial refresh*, notifikasi *toast* real-time |
| **MFA & QR Code** | `spomky-labs/otphp`, `chillerlan/php-qrcode: ^6.0`, `bacon/bacon-qr-code` | TOTP Authenticator (RFC 6238), QR Enrollment, QR Verifikasi PDF (HMAC-SHA256), Email OTP via SMTP, & PIN 6 digit |
| **Ekspor Dokumen** | `phpoffice/phpspreadsheet: ^5.13` & `dompdf/dompdf: ^3.1` | Pembangkitan **Excel (`.xlsx`)** tersanitasi *Formula Injection* & **PDF** berkop resmi (A4 Portrait/Landscape) |
| **Pengujian** | `phpunit/phpunit: ^10.5.16`, `fakerphp/faker: ^1.9`, `mikey179/vfsstream: ^1.6` | Unit test, feature/contract test, security audit test, 167 test case `tests/testing/`, & Postman E2E |
| **Dependency Manager** | Composer `2.x` | Manajemen paket PHP & autoloading PSR-4 |

---

## Kebutuhan Sistem

Pastikan lingkungan lokal atau server memenuhi prasyarat berikut sebelum menjalankan proyek:

1. **PHP `8.5.x`** (minimal `8.2` sesuai `composer.json`) dengan ekstensi aktif:
   - `intl`, `mbstring`, `pgsql`, `pdo_pgsql`, `json`, `curl`, `openssl`, `gd`, `dom`, `xml`, `zip` *(ekstensi `zip` & `xml` dibutuhkan oleh PhpSpreadsheet untuk ekspor `.xlsx`)*.
2. **Composer `2.x`** untuk instalasi dependensi PHP.
3. **PostgreSQL `18.x`** lengkap dengan utilitas CLI (`psql`, `pg_dump`, `pg_restore`).
4. **Layanan SMTP** untuk mode online MFA Email OTP dan Reset Kata Sandi (mis. Mailpit, Mailtrap, atau SMTP Gmail dengan App Password). Untuk mode offline setelah *onboarding* login pertama, pengguna dapat masuk menggunakan **PIN** 6 digit atau **TOTP Authenticator**.
5. **Web Server**: Apache (dengan `mod_rewrite` aktif), Nginx, atau server development `php spark serve`.
6. **Peramban Web Modern**: Chrome, Edge, atau Firefox versi terbaru.

---

## Instalasi

Ikuti langkah-langkah berikut untuk menyiapkan proyek pada lingkungan *development* lokal:

### 1. Clone Repositori

```bash
git clone https://github.com/GhandiZero0X/scm-production-management.git
cd scm-production-management
```

### 2. Instal Dependensi Composer

```bash
composer install
```

### 3. Siapkan Database PostgreSQL 18

Buat database untuk lingkungan *development* dan *testing* melalui `psql` atau pgAdmin:

```sql
CREATE DATABASE scm_production_jfn;
CREATE DATABASE scm_production_jfn_test;
```

### 4. Konfigurasi Environment (`.env`)

Salin berkas template `env` menjadi `.env`:

- **Linux / macOS / Git Bash:**
  ```bash
  cp env .env
  ```
- **Windows PowerShell:**
  ```powershell
  Copy-Item env .env
  ```

Generate *encryption key* aplikasi (diperlukan untuk enkripsi *secret* TOTP dan tanda tangan HMAC-SHA256 QR verifikasi PDF):

```bash
php spark key:generate
```

Sesuaikan konfigurasi berikut di dalam berkas `.env` sesuai template `env` aktual (jangan pernah menyalin kredensial asli ke repositori):

```ini
CI_ENVIRONMENT = development

# APP
app.baseURL = 'http://localhost:8080/'
app.appTimezone = 'Asia/Jakarta'
app.forceGlobalSecureRequests = false

# ENCRYPTION (diisi otomatis oleh "php spark key:generate" untuk TOTP & QR HMAC-SHA256)
encryption.key =

# AUTENTIKASI & KEAMANAN (CORE / SYS)
APP_DEV_AUTO_AUTH = false
AUTH_EMAIL_OTP_ENABLED = false
AUTH_EMAIL_OTP_TTL_SECONDS = 60
AUTH_EMAIL_OTP_COOLDOWN_SECONDS = 60
AUTH_SESSION_MAX_LIFETIME_SECONDS = 86400
auth.idleLockSeconds = 3600               # Default 3600 detik (1 jam) sebelum Lock Screen idle

# NOTIFIKASI REAL-TIME LINTAS PERAN
NOTIF_POLL_INTERVAL_SECONDS = 10
NOTIF_POPUP_DURATION_SECONDS = 15

# DATABASE DEVELOPMENT (PostgreSQL 18)
database.default.hostname = localhost
database.default.database = scm_production_jfn
database.default.username = postgres
database.default.password = your_postgres_password
database.default.DBDriver = Postgre
database.default.DBPrefix =
database.default.port = 5432
database.default.charset = utf8
database.default.DBCollat =

# DATABASE TESTING (Opsional, Terisolasi dari Development)
database.tests.hostname = localhost
database.tests.database = scm_production_jfn_test
database.tests.username = postgres
database.tests.password = your_postgres_password
database.tests.DBDriver = Postgre
database.tests.DBPrefix =
database.tests.port = 5432

# SESSION
session.expiration = 86400

# EMAIL OTP DAN RESET KATA SANDI (SMTP)
email.fromEmail = 'your-email@example.com'
email.fromName  = 'PT Jatim Food Nusantara'
email.protocol  = 'smtp'
email.SMTPHost  = 'smtp.gmail.com'
email.SMTPUser  = 'your-email@example.com'
email.SMTPPass  = 'your-16-char-app-password'
email.SMTPPort  = 587
email.SMTPCrypto = 'tls'
email.SMTPTimeout = 10
email.mailType = 'html'
email.charset = 'UTF-8'
email.CRLF = "\r\n"
email.newline = "\r\n"
```

> **Catatan Konfigurasi Tambahan:**
> - **Tema & Bahasa:** Preferensi tema (*High Contrast Light / Outdoor*, *Dark*, *Standard Light*) dan bahasa (`default`, `id`, `en`, `ja` di `app/Config/App.php`) disimpan per sesi/cookie melalui menu **Pengaturan** tanpa memerlukan variabel `.env` terpisah.
> - **Verifikasi PDF:** Tanda tangan QR HMAC-SHA256 menggunakan `encryption.key`; arsip hash SHA-256 tersimpan di kolom `pdf_sha256` pada 8 tabel dokumen dan berkasnya di `writable/`.
> - **Peringatan Keamanan:** Berkas `.env` sudah masuk dalam `.gitignore`. Jangan pernah meng-*commit* `.env`, `encryption.key`, password database, atau `SMTPPass` ke repositori Git.

### 5. Jalankan Migrasi & Seeder Database

```bash
php spark migrate:refresh
php spark db:seed DatabaseSeeder
```

Perintah `DatabaseSeeder` otomatis menjalankan `MasterDataSeeder`, `TransactionHistorySeeder`, serta menyinkronkan *sequence* `SERIAL`/`BIGSERIAL` PostgreSQL agar penambahan data baru dari aplikasi tidak bentrok dengan Primary Key.

### 6. Jalankan Aplikasi

```bash
php spark serve
```

Lalu buka `http://localhost:8080` pada peramban.

> **Penting untuk Apache / Nginx:** Arahkan `DocumentRoot` / `root` web server ke folder `public/` (bukan root proyek) agar `app/`, `.env`, dan `writable/` tidak terekspos ke publik.

### 7. Verifikasi Cepat Setelah Instalasi

Setelah server berjalan, lakukan pemeriksaan singkat berikut untuk memastikan seluruh komponen siap digunakan:

1. **Verifikasi Login & Pengalihan Peran:** Masuk menggunakan akun awal (`admin_jfn` atau `wh_jfn`, kata sandi `Password123!`, PIN 6 digit `123456`) dan pastikan pengalihan otomatis ke dashboard masing-masing peran beserta menu sidebar berjalan normal.
2. **Verifikasi Konsistensi Database & Log:** Pastikan seluruh migrasi dan *seeder* **55 tabel PostgreSQL 18** selesai tanpa galat dan tidak terdapat error pada berkas log di `writable/logs/`.
3. **Verifikasi Rangkaian Pengujian:** Jalankan perintah berikut untuk memastikan seluruh test suite lulus:
   ```bash
   php vendor/phpunit/phpunit/phpunit --no-coverage
   ```

---

## Akun Awal

Sesuai [app/Database/Seeds/MasterDataSeeder.php](app/Database/Seeds/MasterDataSeeder.php), sistem menyiapkan **9 peran inti** ditambah 1 akun *onboarding* (`sales_baru`) untuk pengujian *development/dummy*:

| ID Aktor | Peran | Username | Password Seeder | PIN 6 Digit | Email Development | Status Awal MFA |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `A-01` | **Admin Master Data** | `admin_jfn` | `Password123!` | `123456` | `admin@jfn.co.id` | Aktif (`mfa_enabled = true`, Recovery Code: `REC-ADMIN-001`, TOTP aktif jika `encryption.key` terisi) |
| `A-02` | **Sales Staff** | `sales_jfn` | `Password123!` | `123456` | `sales@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-02` | **Sales Staff *(Uji Onboarding)*** | `sales_baru` | `Password123!` | *(belum diatur)* | `nadia.sales@jfn.co.id` | Belum onboarding (`mfa_enabled = false`) |
| `A-03` | **Manager Sales** | `mgr_sales` | `Password123!` | `123456` | `managerso@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-04` | **PPIC Manager** | `ppic_jfn` | `Password123!` | `123456` | `ppic@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-05` | **Production Staff** | `prod_jfn` | `Password123!` | `123456` | `prod@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-06` | **Warehouse Staff** | `wh_jfn` | `Password123!` | `123456` | `warehouse@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-07` | **QC Inspector** | `qc_jfn` | `Password123!` | `123456` | `qc@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-08` | **Logistics Staff** | `log_jfn` | `Password123!` | `123456` | `logistics@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-09` | **Manajemen / Pimpinan** | `mgmt_jfn` | `Password123!` | `123456` | `manajemen@jfn.co.id` | Aktif (`mfa_enabled = true`) |

> **Catatan Autentikasi & Keamanan (MFA Hybrid):**
> - Seluruh password, **PIN**, *recovery code*, dan kode OTP di basis data disimpan dalam bentuk hash `bcrypt`, token Remember-Me & Reset Password disimpan ter-hash `SHA-256` pada `user_auth_tokens`, sedangkan rahasia TOTP dienkripsi dengan `encryption.key`.
> - **Uji Onboarding Akun Baru (`sales_baru`, `mfa_enabled = false`)**: saat login pertama kali, pengguna wajib mengatur **PIN** 6 digit sebelum masuk ke dashboard; setelah tersimpan, `mfa_enabled` otomatis menjadi `true`.
> - **Login Berikutnya (`mfa_enabled = true`)**: mendukung **Email OTP** (TTL 60 detik), **TOTP Authenticator** (30 detik, anti-replay), atau **PIN** 6 digit. Khusus peran `admin_master` tersedia **Recovery Code** sekali pakai (`REC-ADMIN-001` pada data *seeder*, dapat diregenerasi menjadi 8 kode baru).
> - Pengguna dapat mengganti **PIN**, mengelola **Authenticator (TOTP)**, serta menyetel **Tema & Bahasa** melalui halaman **Keamanan Akun / Pengaturan**.

---

## Hak Akses per Peran

Pemeriksaan hak akses (RBAC) dan izin format ekspor dijalankan secara ketat di **sisi server** pada setiap *endpoint* dan aksi transaksi (mengacu pada **SRS v14 Tabel 2.3 & Tabel 2.4**):

| Peran | Domain Utama | Hak Akses Fungsional Utama | Hak Ekspor & Format yang Diizinkan |
| :--- | :--- | :--- | :--- |
| **Admin Master Data** | Core, D1–D4 | CRUD Master User & Level (`UC-02`), CRUD Master Role & matriks 12 permission (`UC-34`), Master Satuan & Konversi Satuan Jual, Customer *(tanpa data kredit limit)* & Master Item Terpadu (`FG`/`RM`/`JASA`/`QC_CONSUMABLE`, `UC-03`), Warehouse & Location (`UC-04`), baca Skema Diskon & Harga Reject (`UC-05`), CRUD Master Parameter QC (`UC-31`), baca Master Log (`UC-28`). **Tidak** memiliki akses Master BOM, Harga Standar Item, Kredit Limit Customer, maupun Laporan Penjualan/Laba Rugi | Semua Master Data *(User/Level, Role, Satuan/Konversi, Customer tanpa data kredit limit, Item, Warehouse/Location, Skema Diskon & Harga Reject, Parameter QC — tanpa kolom rahasia)* → **Excel (`.xlsx`)** |
| **Sales Staff** | D1 | Buat/ubah SO Reguler & `SO-REJ` multi-satuan (`UC-07`), catat konfirmasi pembayaran DP & pelunasan DO, ajukan Retur (`UC-09`, min. 1.000 PCS, batas 20%), baca Laporan Penjualan & Status SO *(tanpa Laporan Laba Rugi)* | Laporan Penjualan & Status SO *(tanpa Laba Rugi)*, Daftar SO, Customer & Item FG → **PDF, Excel (`.xlsx`)** |
| **Manager Sales** | D1 | *Approve* / *Return for Revision* SO zona Aman/Peringatan & kasus kredit/DP (`UC-08`), ACC Retur *Verified Defect* (`UC-10`), kelola Skema Diskon & Harga Reject (`UC-05`), cek hash PDF SO & Retur (`/verify-documents`), baca Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, serta Master Log | Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Master Log, Daftar SO, Customer/FG, Skema Diskon & Harga Reject → **PDF, Excel (`.xlsx`)** |
| **PPIC Manager** | D3 | Kelola Master BOM L1–L3 (`Jadikan Default` / `Buat Versi Baru`, `UC-06`) dan Master Harga Standar Item (`RM`, `JASA`, `QC_CONSUMABLE` — `UC-30`), pantau (*read-only*) PRO, WO, status QC lini WO, Kartu Stok & Umur Stok, Laporan Produksi & HPP | Laporan Produksi & HPP, Kartu Stok & Dashboard Gudang, Master BOM, Master Harga Standar Item, Warehouse/Location → **PDF, Excel (`.xlsx`)** |
| **Production Staff** | D3 | Buat PRO (`UC-11`, dapat memilih versi BOM non-default untuk pesanan khusus dengan alasan wajib), rilis & eksekusi WO L1–L3 (`UC-12`) + meteran utilitas & sisa `WH-PROD`, Rework memakai cadangan `WH-PROD`, ajukan SPBB Lanjutan pengecualian (`UC-13`), input PRO Result (kunci HPP & `expired_date`, `UC-14`). **Tidak melihat harga standar maupun HPP** (`FR-D3-15`) | Laporan Pemakaian Bahan *(tanpa kolom biaya & tanpa HPP)*, Kartu Stok *(baca)*, Master BOM *(baca)* → **PDF, Excel (`.xlsx`)** |
| **Warehouse Staff** | D2 | Receiving RM (`PERUSAHAAN`/`UMKM`, input manual `expired_date` RM & `QC_CONSUMABLE`, `UC-15`), proses SPBB FEFO (`AWAL` & `LANJUTAN`, `UC-16`), posting IR Receipt (*read-only* `expired_date` FG) & Return Receipt (`UC-17`), Barang Keluar DO (`do_dispatch_allocations`, `UC-19`), Rekap Saldo & Kartu Stok (`UC-18`) | Kartu Stok, Saldo, Near-Expiry/Expired, Warehouse/Location → **PDF, Excel (`.xlsx`)**; Dokumen SPBB *(satuan / rekap 1 PDF per PRO)* → **PDF A4 Landscape** |
| **QC Inspector** | D4 | Kelola Master Parameter QC (`UC-31`), inspeksi QC In-Process per lini WO L1–L3 (`QCI`) + catat pemakaian nyata Perlengkapan QC & alur Rework (`UC-32`), buat Final IR dinamis & verifikasi label/batch/`expired_date` (`UC-21`), selesaikan Hold & disposisi Reject (`UC-22`), verifikasi IR Retur & buat IR Retur (`UC-23`) | Master Parameter QC, Riwayat Inspeksi QC Lini WO, Daftar IR & Dashboard Status QC → **PDF, Excel (`.xlsx`)**; Dokumen IR per transaksi → **PDF** |
| **Logistics Staff** | D4 | Terbitkan DO multi-satuan (Reguler, `DO-REJ`, DO Pengganti — tombol nonaktif bila stok 0, alamat *read-only* + PIC customer, `UC-24`), konfirmasi DO *Diterima* (`received_at`, `UC-25`) | Dokumen DO / Surat Jalan → **PDF** |
| **Manajemen / Pimpinan** | Core, D1 | Approval SO zona Bahaya (di bawah HPP dengan alasan non-profit, `UC-08`), kelola **Batas Kredit Permanen & Sementara Customer** (`UC-33`), cek hash PDF SO & Retur (`/verify-documents`), akses *read-only* seluruh Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, serta Master Log | Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Master Log Activity → **PDF, Excel (`.xlsx`)** |

> **Aturan Penting RBAC:**
> - **Customer** adalah pihak eksternal dan tidak memiliki akun sistem.
> - Data transaksi dan Master Log Activity tidak dapat dihapus (*no hard delete*); master data yang sudah dipakai transaksi hanya dapat dinonaktifkan, dan 9 peran inti tidak dapat dihapus.
> - Permintaan ekspor di luar cakupan peran atau format yang diizinkan otomatis ditolak server (`HTTP 403`) dan dicatat ke `master_log_activities`.

---

## Aturan Bisnis Penting

Ringkasan aturan bisnis inti (*Business Rules*) yang ditegakkan di sisi server:

1. **Make-to-Order (MTO) & SO Final (`BR-02`, `BR-07`, `BR-09`)**
   - Produksi (`PRO`) hanya dapat dibuat dari SO Reguler berstatus `Approved` atau `Partially Delivered` (mengacu `qty_ordered_base` dalam PCS), atau dari retur berstatus `Approved` / `Replacement In Progress` yang masih memiliki sisa qty belum teralokasi.
   - SO yang sudah `Approved` bersifat final dan **tidak memiliki fitur Cancel / Partial Cancel**. Bila ada kekeliruan saat `Submitted`, Manager Sales mengembalikan SO ke *Draft* (*Returned for Revision*) dengan catatan revisi wajib.
   - `SO-REJ` (penjualan barang Reject) melewati modul produksi dan langsung diproses ke `DO-REJ`.

2. **Harga Jual Normal Multi-Satuan, Approval Berjenjang, Kredit & DP (`BR-15a`, `BR-15c`, `BR-16`, `FR-D1-16`–`18`)**
   - Harga Jual Normal FG Reguler per satuan pesanan (`unit_id`) dihitung otomatis di server:

     | Rumus Harga Jual Normal |
     | :--- |
     | $`\text{Harga Jual Normal} = \left(\text{Estimasi HPP dasar (API D3)} \times \text{conversion\_factor\_snapshot}\right) \times (1 + \text{Margin Jual Standar})`$ |

   - Rentang tier diskon pada `discount_schemes.tiers` (`jsonb`) selalu dievaluasi terhadap kuantitas satuan dasar (`qty_ordered_base` dalam PCS), dengan batas bawah aman:

     | Rumus Floor Price |
     | :--- |
     | $`\text{Floor Price} = \text{Estimasi HPP per Satuan Pesanan} \times (1 + \text{Margin Minimum})`$ |

   - **Pengaman HPP 3 Zona & Approval Berjenjang**:
     - **Zona Aman** ($\ge$ *Floor Price*) dan **Zona Peringatan** ($\text{HPP} \le \text{Harga Netto} < \text{Floor Price}$), termasuk kasus batas kredit atau DP, diproses melalui persetujuan **Manager Sales**.
     - **Zona Bahaya** ($\text{Harga Netto} < \text{HPP}$) wajib mengisi **`non_profit_reason`** (`SAMPEL`, `PROMO`, `MENDEKATI_KEDALUWARSA`, `CUSTOMER_STRATEGIS`, `LAINNYA`) dan **`non_profit_notes`**, lalu diteruskan ke persetujuan **Manajemen/Pimpinan (Direksi)**.
   - **Batas Kredit & DP**: SO yang melampaui batas kredit efektif customer (limit permanen atau limit sementara aktif yang dikelola Manajemen) disimpan sebagai *Draft* dengan mekanisme penyelesaian **`LUNAS_DULU`** atau **`JAMINAN` (DP)** yang dicatat beserta bukti transfer pada `payment_confirmations`.

3. **FEFO, Monitoring Umur Stok (`WH-RM` & `WH-PROD`) & SPBB Netto (`BR-17`, `BR-18d`, `BR-S01`–`BR-S03`)**
   - Bahan baku (`RM`) dan `QC_CONSUMABLE` di `WH-RM` maupun sisa aktif di `WH-PROD` diklasifikasikan otomatis: **Aktif**, **Near-Expiry** (sisa umur $\le$ 14 hari), dan **Expired** (diblokir otomatis). Tanggal kedaluwarsa `RM` & `QC_CONSUMABLE` diinput manual oleh Warehouse Staff saat *Receiving RM*.
   - Pengeluaran RM mengikuti prinsip **FEFO** (*First Expired, First Out*) dengan dukungan *split batch*. Tipe SPBB hanya **`AWAL`** dan **`LANJUTAN`**. Saat PRO dirilis, SPBB Awal L1–L3 diterbitkan sekaligus berstatus `Requested` untuk kebutuhan neto (setelah dipotong sisa aktif `WH-PROD`); bila stok `WH-RM` kurang, WO tetap `Released` dan SPBB Awal tetap muncul di Gudang disertai tombol `+ Terima / Restok RM`. Item bertipe `JASA` tidak memicu SPBB.

4. **Stock Balances (*Row-Lock*), Stock Ledger & Transaksi Atomik (`BR-05`, `BR-S04`, `BR-S07`, `BR-S09`)**
   - `stock_ledger` (*append-only*, mencakup `QC_CONSUME`) dan `stock_balances` (dikunci via `SELECT ... FOR UPDATE` dengan `qty_on_hand >= 0`) adalah acuan tunggal saldo dan Kartu Stok dalam satuan dasar (`PCS`/`KG`).
   - Hasil QC `Accepted` masuk ke `WH-FG` dan **terkunci per `so_id`**; `Rejected` masuk ke `WH-DEFECT` dengan sub-batch `-RJ`; `Hold` tetap di karantina QC hingga diselesaikan.

5. **HPP Bersih Otomatis, Pemisahan Resep/Cadangan, Batch `BTH-PRO`, & Perlengkapan QC (`BR-18a`–`BR-18g`)**
   - Master BOM memisahkan **Takaran Masak (`qty_recipe`)** dan **Cadangan Rework (`qty_reserve` / `reserve_pct`)**; item `JASA` selalu memiliki cadangan `0%` dan pemakaiannya dicatat via meteran kumulatif (`meter_start`/`meter_end`) dalam satuan `KWH`, `M3`, dan `BAR`.
   - Setiap PRO membentuk batch induk **`BTH-PRO-YYYYMM-XXXXXX`** (sub-batch reject berakhiran **`-RJ`**) yang konsisten dari PRO, WO L1–L3, PRO Result, Final IR, hingga IR Receipt & pengiriman DO.
   - Pemakaian nyata **Perlengkapan QC (`QC_CONSUMABLE`)** pada tiap level L1–L3 hanya dicatat oleh **QC Inspector** (`wo_qc_consumable_usages`), memotong `WH-PROD` secara FEFO (`QC_CONSUME`), dan masuk ke HPP aktual berdasarkan `qty terpakai nyata × snapshot harga`.

     | Rumus HPP Total Bersih PRO |
     | :--- |
     | $`\displaystyle \text{HPP Total Bersih PRO} = \sum_{n=1}^{3} \text{HPP Level } n + \text{Material SPBB Lanjutan} - \text{total\_hpp\_leftover\_deduction}`$ |

   - Harga standar dan HPP hanya dapat dilihat oleh peran berwenang (**PPIC Manager**, **Manager Sales**, **Manajemen/Pimpinan**); **Production Staff** tidak melihat data harga maupun HPP (`FR-D3-15`).

6. **Gatekeeper QC Lini WO L1–L3 (`QCI`), Alur Rework & Tanggal Kedaluwarsa FG Otomatis (`BR-12`, `BR-S05`, `BR-S06`)**
   - Setiap lini WO (**L1 Penggorengan KG**, **L2 Pembumbuan KG**, **L3 Pengemasan PCS**) wajib lulus pemeriksaan **QC In-Process (`QCI-YYYYMM-XXXX`)** berdasarkan 10 parameter aktif di `qc_parameters` (termasuk berat sampel min & rata-rata ≥ 100g pada L3). Kegagalan memicu **Rework** memakai cadangan `WH-PROD` (tanpa persetujuan PPIC; SPBB Lanjutan hanya boleh diajukan bila cadangan habis) hingga lulus inspeksi ulang (`check_sequence + 1`).
   - **Tanggal Kedaluwarsa Produk Jadi (`FG`) Otomatis & Terkunci**: ditentukan sejak **WO L3 Pengemasan** (`DATE(WO L3 completed_at) + items.shelf_life_months`, default `6` bulan, mengikuti tanggal selesai L3 terbaru yang lulus QC bila terjadi Rework) → **dikunci permanen** oleh server di `pro_results` (`shelf_life_months_snapshot` & `expired_date`) → **diverifikasi QC Inspector** pada Final IR (`QCP-FIN-01`) → **diterima *read-only* oleh Warehouse** saat posting IR Receipt ke `ir_receipt_items` dan `batches` (`GOOD` maupun sub-batch `-RJ`). Manipulasi manual ditolak server (`422` / `VAL-087`).
   - Evaluasi **Final IR** dinamis dari `qc_parameters` (`ir_parameter_results`), dengan total $\text{Accepted} + \text{Hold} + \text{Rejected} = \text{Qty PRO Result}$ dan kewajiban mengisi `hold_notes` bila `qty_hold > 0`.

7. **Retur Penjualan Berbasis Durasi, Minimal 1.000 PCS, Batas 20% & DO Pengganti Gratis (`BR-22a`–`BR-22d`)**
   - Retur (`RET`) diajukan dari DO berstatus `Diterima` dengan tampilan durasi sejak `received_at` (tanpa blokir 24 jam), syarat minimal pesanan **1.000 PCS**, dan batas retur kumulatif **20%** per item SO (pengajuan yang melampaui syarat wajib mencantumkan `exception_notes`).
   - Penggantian barang dilakukan melalui **PRO Tambahan** (wajib Final IR baru) dan **DO Pengganti** (`is_billable = false`).

8. **Laba Rugi, Audit Trail, Sanitasi Excel & Verifikasi Keaslian PDF (`BR-S10`–`BR-S13*`, `FR-SYS-15`)**

   | Rumus Laba Rugi |
   | :--- |
   | $`\text{Net Sales} = \text{Penjualan Kotor} - \text{Retur} - \text{Diskon} + \text{Penjualan Reject}`$ |
   | $`\text{Laba/Rugi Kotor} = \text{Net Sales} - \text{Total HPP Produksi (API D3)}`$ |

   - Seluruh aktivitas dicatat ke `master_log_activities` (*append-only*) dengan redaksi kredensial otomatis.
   - Ekspor **Excel (`.xlsx`)** menerapkan proteksi *Excel Formula Injection* (menetralisasi awalan `=`, `+`, `-`, `@`, tab, CR).
   - Dokumen PDF resmi dilindungi QR bertanda tangan **HMAC-SHA256** (verifikasi publik) serta arsip hash **SHA-256** (verifikasi unggah file PDF maks. 5 MB tanpa disimpan untuk SO & Retur).

---

## Struktur Proyek

Struktur direktori aktual repositori:

```text
scm-production-management/
├── app/
│   ├── Config/                        # Konfigurasi CI4 (App, Database, Email, Filters, Routes, Security, dll.)
│   ├── Contracts/                     # Interface Service Contract internal lintas domain (Core/Sys, D1–D4)
│   ├── Controllers/                   # Base controller & entry HTTP
│   ├── Database/
│   │   ├── Migrations/                # 7 file migrasi PostgreSQL 18 (55 tabel, 155 CHECK, 6 trigger)
│   │   └── Seeds/                     # DatabaseSeeder, MasterDataSeeder, TransactionHistorySeeder
│   ├── Filters/                       # Middleware Auth, MFA Hybrid, Idle Lock, RBAC, CSRF, & Locale
│   ├── Helpers/                       # Helper penomoran, waktu WIB, format, & konversi
│   ├── Language/                      # Lokalisasi multi-bahasa (default/, id/, en/, ja/)
│   ├── Libraries/                     # Pustaka internal (AppClock WIB, dll.)
│   ├── Models/                        # Model CI4 per domain (Core/, D1/, D2/, D3/, D4/)
│   ├── Modules/
│   │   ├── Core/                      # Auth (Email OTP, TOTP, PIN, Remember-Me, Reset), Master Role, Tema/Bahasa, Verifikasi PDF, LiveSync, Notifikasi, Audit Log
│   │   ├── D1/                        # Sales Order, Kredit Limit, Pembayaran DP/DO, Diskon, Margin, Harga Reject, Retur, & Laba Rugi
│   │   ├── D2/                        # Warehouse, Receiving RM (PERUSAHAAN/UMKM), SPBB FEFO, Rekap Saldo, IR/Return Receipt, DO Dispatch
│   │   ├── D3/                        # BOM L1–L3, Harga Standar, PRO/WO (BTH-PRO), Meteran Utilitas, Sisa WH-PROD, HPP, FgExpiryCalculator & PRO Result
│   │   └── D4/                        # Parameter QC, QCI Lini WO L1–L3 & Consumable QC, Rework, Final IR, Hold/Reject, DO Multi-Satuan
│   ├── Services/                      # Layanan lintas modul (DocumentQrSignatureService, dll.)
│   └── Views/                         # Antarmuka Bootstrap 5.3.9 (3 mode tema) & template cetak PDF
├── docs/
│   ├── assets/
│   │   └── logo.svg                   # Logo vektor proyek
│   ├── media/                         # 8 animasi WebP Visual Walkthrough per peran (demo-01..08.webp)
│   └── dokumen/
│       ├── activity diagram/          # 11 Activity Diagram (.drawio)
│       ├── brd/                       # BRD_PT_Jatim_Food_Nusantara_v2.docx
│       ├── erd/                       # erd_code_schema_v2_totp_ready_2.txt & diagram ERD (.png)
│       ├── kontrak api/               # Kontrak API v4 (.docx & .md)
│       ├── srs/                       # SRS v14 (.md & .docx), Lampiran B (Test Case), Lampiran C (Kontrak Integrasi), & Data Dictionary
│       ├── test case/                 # Test Case SCM_PT_Jatim_Food_Nusantara_v1.xlsx
│       ├── Ui/                        # Mockup HTML UI (admin/ & warehouse/)
│       └── use case/                  # Use Case Diagram (.drawio & .png)
├── postman/
│   ├── collections/                   # Koleksi 33 Kontrak REST API v1 & skenario E2E (Normal MTO, Reject, Retur)
│   ├── environments/                  # Environment lokal Postman tersinkronisasi dengan seeder
│   └── globals/                       # Workspace globals Postman
├── public/
│   └── assets/
│       ├── css/                       # Stylesheet utama, 3 mode tema, & per modul
│       ├── img/                       # Aset gambar & logo aplikasi
│       ├── js/                        # Script utama, live sync, notifications, & modul (d3/, qc-*, warehouse-*, logistics-*, sales, auth)
│       └── notif/                     # Aset suara/media notifikasi real-time
├── tests/
│   ├── _support/                      # Fixture, mock, & fake repository/DB helper
│   ├── database/                      # Pengujian database
│   ├── feature/                       # 7 integration/contract test (Core/, D2/)
│   ├── session/                       # Pengujian sesi
│   ├── testing/                       # 167 test case PHPUnit lintas 6 folder (admin, warehouse, production, qc, sales, delivery_order) + TestingSupport
│   └── unit/                          # 50 unit test lintas domain (Core/, D1/, D2/, D3/, D4/, & service root)
├── writable/                          # Cache, logs, session, uploads (bukti bayar & arsip PDF resmi), debugbar
├── composer.json                      # Dependensi PHP (CI4, PhpSpreadsheet, Dompdf, OTPHP, QR Code, PHPUnit)
├── env                                # Template konfigurasi environment (.env)
├── LICENSE                            # Lisensi MIT
├── phpunit.dist.xml                   # Konfigurasi PHPUnit 10
├── rules.md                           # Panduan & aturan pengembangan tim
└── spark                              # CLI CodeIgniter 4
```

---

## Dokumentasi

Dokumen spesifikasi dan perancangan yang tersedia di dalam repositori:

| Dokumen / Artefak | Cakupan | Lokasi |
| :--- | :--- | :--- |
| **BRD v2** | Kebutuhan bisnis, aturan bisnis (`BR`), dan *acceptance criteria* | [BRD_PT_Jatim_Food_Nusantara_v2.docx](docs/dokumen/brd/BRD_PT_Jatim_Food_Nusantara_v2.docx) |
| **SRS v14** | Spesifikasi kebutuhan perangkat lunak terbaru (**34 UC**, **77 FR**, **28 NFR**, **39 BR**, matriks RBAC & ekspor Tabel 2.3–2.4) | [srs_pt_jatim_food_nusantara_v14.md](docs/dokumen/srs/srs_pt_jatim_food_nusantara_v14.md) / [.docx](docs/dokumen/srs/SRS_PT_Jatim_Food_Nusantara_v14.docx) |
| **Lampiran C — Kontrak Integrasi** | Spesifikasi terbaru Service Contract internal & REST API v1 lengkap lintas domain (`SYS`, `D1`–`D4`) | [Perbaikan_Lampiran_C_Kontrak Integrasi Service Contract & REST API_Lengkap.docx](docs/dokumen/srs/Perbaikan_Lampiran_C_Kontrak%20Integrasi%20Service%20Contract%20%26%20REST%20API_Lengkap.docx) |
| **Kontrak API v4** | Referensi ringkas 33 Kontrak REST API v1 dalam format Markdown & Word | [kontrak_api_pt_jatim_food_nusantara_v4.md](docs/dokumen/kontrak%20api/kontrak_api_pt_jatim_food_nusantara_v4.md) / [.docx](docs/dokumen/kontrak%20api/Kontrak_API_PT_Jatim_Food_Nusantara_v4.docx) |
| **Lampiran Data Dictionary & Test Case** | Kamus data lengkap 55 tabel & perbaikan daftar skenario uji | [Data Dictionary (.docx)](docs/dokumen/srs/Perbaikan_Lampiran_Data_Dictionary.docx) · [Lampiran B Test Case (.docx)](docs/dokumen/srs/Perbaikan_Lampiran_B_Test_Case_Lengkap.docx) |
| **ERD Schema (55 Tabel)** | Skema PostgreSQL 18 siap TOTP (`13` Core, `8` D1, `14` D2, `9` D3, `11` D4; `155` CHECK, `6` trigger) & diagram ERD per domain | [erd_code_schema_v2_totp_ready_2.txt](docs/dokumen/erd/erd_code_schema_v2_totp_ready_2.txt) & `docs/dokumen/erd/*.png` |
| **Test Case Spreadsheet v1** | Matriks skenario uji fungsional & negatif lintas domain | [Test Case SCM_PT_Jatim_Food_Nusantara_v1.xlsx](docs/dokumen/test%20case/Test%20Case%20SCM_PT_Jatim_Food_Nusantara_v1.xlsx) |
| **Activity & Use Case Diagram** | 11 Activity Diagram alur proses MTO & Use Case Diagram sistem | `docs/dokumen/activity diagram/` & [Use Case Diagram (.png)](docs/dokumen/use%20case/Use%20Case.drawio.png) |
| **Referensi UI Mockup** | Referensi desain antarmuka domain Admin Master Data & Warehouse | `docs/dokumen/Ui/admin/` & `docs/dokumen/Ui/warehouse/` |
| **Rules Pengembangan** | Panduan & standar kerja repositori tim | [rules.md](rules.md) |

---

## Pengujian

### A. PHPUnit (Unit, Feature, Integration & Security Test)

Proyek ini menggunakan **PHPUnit 10** (`phpunit.dist.xml`). Pastikan database testing (`database.tests.*`) sudah dikonfigurasi di `.env` agar terpisah dari database *development* (atau biarkan terarah ke PostgreSQL development sesuai catatan `TestingSupport`).

```bash
# Menjalankan seluruh test suite melalui Composer
composer test

# Menjalankan PHPUnit secara langsung tanpa driver code coverage (direkomendasikan bila Xdebug/PCOV tidak aktif)
php vendor/phpunit/phpunit/phpunit --no-coverage

# Menjalankan kelompok pengujian unit & feature
php vendor/phpunit/phpunit/phpunit --no-coverage tests/unit
php vendor/phpunit/phpunit/phpunit --no-coverage tests/unit/Core
php vendor/phpunit/phpunit/phpunit --no-coverage tests/unit/D1
php vendor/phpunit/phpunit/phpunit --no-coverage tests/unit/D2
php vendor/phpunit/phpunit/phpunit --no-coverage tests/unit/D3
php vendor/phpunit/phpunit/phpunit --no-coverage tests/unit/D4
php vendor/phpunit/phpunit/phpunit --no-coverage tests/feature
php vendor/phpunit/phpunit/phpunit --no-coverage tests/unit/Core/SecurityAuditComplianceTest.php

# Menjalankan 167 test case lintas domain pada tests/testing/
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/admin
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/sales
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/warehouse
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/production
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/qc
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/delivery_order
php vendor/phpunit/phpunit/phpunit --no-coverage --group whitebox tests/testing
php vendor/phpunit/phpunit/phpunit --no-coverage --group blackbox tests/testing
```

Laporan hasil uji dan *code coverage* (jika *driver coverage* seperti Xdebug/PCOV aktif) akan dihasilkan pada direktori `build/logs/`. Gunakan flag `--no-coverage` jika driver coverage tidak terpasang karena `phpunit.dist.xml` mengaktifkan `failOnWarning="true"`. Panduan lengkap folder test case tersedia di [tests/testing/README_TESTING.md](tests/testing/README_TESTING.md).

#### Kategori Pengujian yang Dicakup
1. **Unit Test (`tests/unit/` — 50 file test)**: Multi-satuan & konversi, skema diskon & harga jual (`D1`), Receiving RM `PERUSAHAAN`/`UMKM`, Rekap Saldo per Item, SPBB FEFO & IR Receipt (*read-only* `expired_date` FG) (`D2`), BOM L1–L3, harga standar, PRO/WO, meteran utilitas, kalkulator `FgExpiryCalculator`, HPP & PRO Result (`D3`), evaluasi dinamis `qc_parameters` (`D4`), serta `Core` (Auth, Email OTP, TOTP, Tema 3 mode, Bahasa/Locale, LiveSync, RoleNotification, Timezone `Asia/Jakarta`, Master Log append-only, & Ekspor Excel/PDF).
2. **Feature / Contract Test (`tests/feature/` — 7 file test)**: Kontrak API Core Admin (`CoreAdminApiContractTest.php`) dan alur Gudang D2 (`ReceivingRmTest.php`, `SpbbFefoTest.php`, `ReceiptsTest.php`, `DoDispatchTest.php`, `WarehouseApiContractTest.php`, `WarehouseExportTest.php`).
3. **Security Test (`tests/unit/Core/SecurityAuditComplianceTest.php`)**: Verifikasi kepatuhan 6 pilar keamanan aplikasi (CSRF, XSS, Mass Assignment, `SafeRedirect`, RBAC/anti-IDOR, redaksi audit log & sanitasi ekspor Excel).
4. **Test Case Lintas Domain (`tests/testing/` — 167 file test)**: Terdiri dari **Admin (29)**, **Warehouse (39)**, **Production (32)**, **QC (27)**, **Sales (23)**, dan **Delivery Order (17)**, dilengkapi tag `@group whitebox` (56 test) dan `@group blackbox` (110 test) menggunakan helper `Tests\Testing\TestingSupport`.

### B. Pengujian End-to-End API via Postman

Repositori menyediakan koleksi & *environment* Postman siap pakai di dalam folder `postman/`:

- **Koleksi (`postman/collections/`):**
  - `JfnERP - 33 Kontrak REST API v1` (serta varian `JfnERP - 33 Kontrak REST API v1 (Synced Seeder)-1`) — pengujian kontrak lengkap 33 endpoint API v1 (`SYS`, `D1`–`D4`) termasuk folder `00 - Auth (Session & MFA)` (Login, PIN, TOTP).
  - `SCM Alur Awal API Murni-1` — skenario **Alur Normal MTO** *end-to-end* dari SO hingga pengiriman & konfirmasi diterima.
  - `SCM Alur Reject API Murni` — skenario **Alur Reject (`SO-REJ` → `DO-REJ`)** melewati produksi langsung dari `WH-DEFECT`.
  - `SCM Alur Retur API Murni` — skenario **Alur Retur** hingga `Return Receipt`, `PRO` tambahan, dan `DO` pengganti.
- **Environment (`postman/environments/`):**
  - `JfnERP Local (Synced Seeder).environment.yaml` / `JfnERP Local (Synced Seeder)-1.environment.yaml`
  - `SCM Lokal Alur Awal.environment.yaml`

#### Langkah Menjalankan via Postman
1. Pastikan aplikasi berjalan (`php spark serve` di `http://localhost:8080/`) dan database sudah terisi *seeder* terbaru (`php spark migrate:refresh` & `php spark db:seed DatabaseSeeder`).
2. Buka **Postman** → **Import** → pilih folder koleksi yang diinginkan dari `postman/collections/` beserta file *environment* terkait dari `postman/environments/`.
3. Pilih *environment* lokal pada sudut kanan atas Postman (pastikan `base_url` mengarah ke `http://localhost:8080`).
4. Jalankan menggunakan **Collection Runner** secara berurutan agar variabel sesi, token CSRF, dan ID dokumen antar-request otomatis diteruskan dari langkah awal hingga selesai.

---

## Backup dan Restore Database

Gunakan utilitas resmi PostgreSQL 18 (`pg_dump`, `pg_restore`, `psql`) untuk mencadangkan dan memulihkan database `scm_production_jfn`:

### Backup Database

```bash
# Format custom terkompresi (.dump) — direkomendasikan
pg_dump -U postgres -h localhost -p 5432 -F c -b -v -f scm_production_jfn_backup.dump scm_production_jfn

# Format plain SQL (.sql)
pg_dump -U postgres -h localhost -p 5432 -F p -v -f scm_production_jfn_backup.sql scm_production_jfn
```

### Restore Database

```bash
# Restore dari format custom (.dump) ke database tujuan yang sudah dibuat
pg_restore -U postgres -h localhost -p 5432 -d scm_production_jfn --clean --if-exists -v scm_production_jfn_backup.dump

# Restore dari format plain SQL (.sql)
psql -U postgres -h localhost -p 5432 -d scm_production_jfn -f scm_production_jfn_backup.sql
```

> **Catatan:** Jangan menyimpan berkas hasil backup (`*.dump`, `*.sql`) di dalam repositori Git. Simpan pada direktori terpisah di luar proyek atau pastikan polanya tercantum di `.gitignore`.

---

## Pemecahan Masalah

| Gejala / Masalah | Penyebab Umum | Solusi |
| :--- | :--- | :--- |
| **Koneksi PostgreSQL gagal (`could not find driver`)** | Ekstensi `pgsql` dan `pdo_pgsql` belum aktif di `php.ini` | Aktifkan `extension=pgsql` dan `extension=pdo_pgsql` pada `php.ini`, lalu restart web server / terminal. |
| **Error saat `composer install` atau `spark` (`Class "Locale" not found` / `mbstring`)** | Ekstensi `intl` atau `mbstring` belum aktif | Aktifkan `extension=intl` dan `extension=mbstring` di `php.ini`. |
| **Kode MFA Email OTP / Reset Kata Sandi tidak masuk atau kedaluwarsa** | `AUTH_EMAIL_OTP_ENABLED` masih `false`, kredensial SMTP salah, atau melewati TTL **60 detik** (OTP) / **30 menit** (reset password) | Pastikan konfigurasi SMTP di `.env` benar dan `AUTH_EMAIL_OTP_ENABLED = true`. Untuk mode offline/alternatif, gunakan **PIN** 6 digit atau **TOTP Authenticator** (serta Recovery Code khusus `admin_master`). |
| **Kode TOTP Authenticator atau QR Verifikasi PDF gagal** | `encryption.key` kosong, jam perangkat selisih, atau kode TOTP sudah dipakai (*anti-replay*) | Jalankan `php spark key:generate` lalu jalankan ulang *seeder* bila memakai `admin_jfn`. Pastikan waktu server & perangkat sinkron dalam zona **`Asia/Jakarta`** dan tunggu jendela 30 detik berikutnya bila kode TOTP sama baru saja digunakan. |
| **Waktu transaksi / notifikasi meleset 7 jam** | Konfigurasi timezone aplikasi atau PHP masih `UTC` | Pastikan `app.appTimezone = 'Asia/Jakarta'` aktif di `.env` dan `app/Config/App.php`, serta `date.timezone = Asia/Jakarta` pada `php.ini`. |
| **Layar tiba-tiba terkunci (Lock Screen) atau sesi berakhir saat pengujian** | `auth.idleLockSeconds` disetel singkat, melewati batas absolut **1 hari (86.400 detik)**, atau login di perangkat lain (*Single Active Session*) | Masukkan PIN 6 digit pada halaman Lock Screen untuk melanjutkan, matikan sementara di menu **Pengaturan**, atau sesuaikan `auth.idleLockSeconds` di `.env` (default `3600` detik untuk operasional). |
| **Error izin tulis pada `writable/`** | Folder `writable/cache`, `logs`, `session`, atau `uploads` (bukti bayar & arsip PDF) tidak dapat ditulis web server | Berikan izin tulis yang sesuai pada direktori `writable/` (misalnya `chmod -R 775 writable/` pada Linux). |
| **Halaman 404 atau struktur folder `app/` terekspos** | `DocumentRoot` web server mengarah ke root proyek, bukan ke `public/` | Ubah `DocumentRoot` Apache atau `root` Nginx agar menunjuk langsung ke folder `public/` dan aktifkan `mod_rewrite`. |
| **Error validasi CSRF / Cookie tidak tersimpan di lokal** | Atribut `Secure` cookie aktif saat mengakses lewat `http://localhost` atau header `X-CSRF-TOKEN` hilang pada AJAX | Pastikan `app.forceGlobalSecureRequests = false` di `.env` untuk HTTP lokal dan sertakan token CSRF pada setiap form maupun header `X-CSRF-TOKEN` request AJAX. |
| **Ekspor Excel (`.xlsx`) / PDF gagal atau ditolak (`403`)** | Ekstensi PHP `zip`/`xml`/`gd`/`dom` belum aktif, batas baris terlampaui, atau peran tidak memiliki hak format tersebut | Aktifkan ekstensi `zip` & `xml` (untuk PhpSpreadsheet `.xlsx`) serta `gd` & `dom` (untuk Dompdf PDF), persempit filter tanggal, dan pastikan format ekspor (termasuk PDF **A4 Landscape** khusus SPBB dan **Excel saja** untuk Master Data Admin) sesuai tabel Hak Akses per Peran. |

---

## Roadmap

### Terimplementasi (Rilis MVP / UAT Ready)
- [x] **Core System, Auth, MFA Hybrid & RBAC Dinamis**: Login + Email OTP (TTL 60 detik), TOTP Authenticator (RFC 6238, anti-replay), PIN 6 digit, Remember-Me, Reset Password, Recovery Code (`admin_master`), Single Active Session, Lock Screen idle, Master Role & matriks 12 *permission* (`UC-34`), serta Audit Trail *append-only*.
- [x] **Tema 3 Mode & Multi-Bahasa**: Preferensi tema persisten (*High Contrast Light / Outdoor*, *Dark*, *Standard Light*) dan lokalisasi 4 *locale* (`default`, `id`, `en`, `ja` eksperimental).
- [x] **Verifikasi Keaslian Dokumen PDF**: QR tanda tangan HMAC-SHA256 (verifikasi publik) & arsip pengecekan hash SHA-256 (`/verify-documents`, maks. 5 MB tanpa disimpan ke server).
- [x] **Domain D1–D4 End-to-End (Make-to-Order)**: Sales Order multi-satuan, batas kredit permanen/sementara (`UC-33`), pembayaran DP/DO, approval berjenjang & retur (`D1`); Receiving RM `PERUSAHAAN`/`UMKM`, SPBB FEFO netto, Rekap Saldo, IR/Return Receipt & DO Dispatch (`D2`); Master BOM L1–L3, Harga Standar, PRO/WO (`BTH-PRO`), meteran utilitas, HPP & PRO Result (`D3`); Master Parameter QC, Gatekeeper QCI L1–L3 + Perlengkapan QC, Final IR dinamis, Hold/Reject & Delivery Order multi-satuan (`D4`).
- [x] **Penguncian `expired_date` FG Otomatis dari WO L3**: Kalkulasi dan penguncian otomatis tanggal kedaluwarsa FG di `pro_results`, diverifikasi di Final IR (`QCP-FIN-01`), dan diterima *read-only* di IR Receipt Warehouse.
- [x] **Ekspor Excel (`.xlsx`) & PDF Terpusat**: Ekspor Excel tersanitasi *Formula Injection* dan dokumen PDF berkop resmi (termasuk A4 Landscape SPBB).
- [x] **Pengujian Otomatis & E2E API**: Rangkaian **224** berkas pengujian PHPUnit (`tests/testing/`, `tests/unit/`, `tests/feature/`) serta koleksi **Postman E2E API** (33 kontrak REST API v1, Normal MTO, Reject, Retur).

### Rencana Pengembangan (Backlog Fase 2)
- [ ] **Modul PR/PO (*Purchase Requisition* & *Purchase Order*)**: Pengadaan bahan baku terintegrasi dengan pemasok dan penerimaan RM.
- [ ] **Perhitungan PPN / PPh**: Dukungan perpajakan otomatis pada transaksi penjualan dan pengadaan.
- [ ] **Invoicing & Piutang Akuntansi Penuh**: Penerbitan faktur resmi, jurnal piutang, dan rekonsiliasi buku besar.
- [ ] **Incoming QC**: Inspeksi mutu khusus penerimaan bahan baku sebelum masuk stok siap pakai `WH-RM`.
- [ ] **Stock Opname**: Fitur penyesuaian stok fisik berkala dengan persetujuan berjenjang dan pencatatan selisih.
- [ ] **Cetak Label Barcode / QR Fisik**: Pencetakan label kemasan batch & kedaluwarsa untuk pemindaian lantai produksi dan gudang.
- [ ] **Manajemen Armada & Tracking Kurir**: Penjadwalan kendaraan pengiriman serta integrasi pelacakan ekspedisi pihak ketiga.

---

## Lisensi

Proyek ini menggunakan lisensi **MIT** sebagaimana tercantum pada berkas [LICENSE](LICENSE), dikembangkan untuk Sistem SCM & Production Management **PT Jatim Food Nusantara**.
