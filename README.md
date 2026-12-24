<div align="center">
  <img src="docs/assets/logo.svg" alt="Logo Sistem SCM &amp; Production PT Jatim Food Nusantara" width="120" />

  <h1>Sistem SCM &amp; Production Management</h1>
  <p><strong>PT Jatim Food Nusantara</strong></p>

  <p>
    Aplikasi web <em>Enterprise Supply Chain Management (SCM) &amp; Production Management</em> berbasis
    <strong>Make-to-Order (MTO)</strong> untuk mengintegrasikan proses produksi snack kentang secara <em>end-to-end</em>
    — mulai dari <em>Sales Order</em> multi-satuan, perencanaan dan eksekusi produksi dengan <em>gatekeeper</em> QC di setiap lini,
    pengendalian mutu akhir, pergudangan (FEFO, <em>Stock Balances</em>, &amp; <em>Stock Ledger</em>), pengiriman, hingga retur dan penggantian barang.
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
  </p>
</div>

---

## Navigasi Cepat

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
- [Lisensi](#lisensi)

---

## Tentang Aplikasi

**Sistem SCM & Production Management — PT Jatim Food Nusantara** menerjemahkan spesifikasi *Business Requirements Document (BRD) v2*, *Software Requirements Specification (SRS) v12*, dan *Kontrak API v4* ke dalam satu platform terpadu untuk menggantikan proses penjualan, gudang, produksi, *quality control*, dan logistik yang sebelumnya berjalan terpisah.

> **Status Pengembangan:** Repositori berada pada tahap **Active Development / UAT Ready**. Skema basis data **53 tabel PostgreSQL 18**, seluruh modul **Modular Monolith** (`app/Modules/{Core,D1,D2,D3,D4}`), *seeder* master & histori transaksi, rangkaian pengujian PHPUnit, serta koleksi **Postman E2E API** telah terimplementasi dan siap untuk pengujian penerimaan pengguna (*User Acceptance Testing* / UAT) menggunakan data *development/dummy*.

### Arsitektur Modular Monolith

Sistem diimplementasikan sebagai **Modular Monolith** dengan **53 tabel PostgreSQL 18** (`12` Core, `7` D1, `14` D2, `9` D3, `11` D4) dan zona waktu standar **`Asia/Jakarta`**. Komunikasi transaksi internal antar-domain wajib menggunakan **Service Contract / Interface** dalam **1 DB Transaction** (tanpa *self-HTTP call*), sedangkan **REST API v1** diekspos terdokumentasi untuk integrasi eksternal dan pengujian (mis. Postman). Penulisan langsung ke tabel transaksi domain lain dilarang.

| Kode | Modul (`app/Modules/`) | Kepemilikan Data Utama | Layanan & Implementasi Utama |
| :--- | :--- | :--- | :--- |
| **Core** *(12 Tabel)* | `app/Modules/Core` — Core System & Shared Master | `users` (MFA Hybrid, TOTP, Single Session), `roles`, `permissions`, `email_otp_codes`, `user_recovery_codes`, `document_sequences` (termasuk `QCI`), `master_log_activities`, `units`, `items` (`FG`/`RM`/`JASA`/`QC_CONSUMABLE`), `item_unit_conversions`, `customers` | MFA Hybrid 3 faktor (**Email OTP**, **TOTP Authenticator RFC 6238**, **PIN 6 digit**), Recovery Code khusus `admin_master`, Single Active Session (`active_session_token`), Lock Screen idle 1 jam (`auth.idleLockSeconds`), Timezone `Asia/Jakarta`, RBAC 9 peran, Audit Trail *append-only* |
| **D1** *(7 Tabel)* | `app/Modules/D1` — Sales & Procurement | Margin jual standar (`item_selling_prices`), skema diskon 1 tabel (`discount_schemes` + `tiers jsonb`), harga reject (`reject_price_schemes`), `sales_orders` & `sales_order_items` (multi-satuan jual & `*_base`), `sales_returns`, laporan | Data SO *Approved/Partially Delivered* (`qty_ordered_base`), approval berjenjang & batas kredit, status retur, pembaruan progres kirim, laporan penjualan & laba rugi |
| **D2** *(14 Tabel)* | `app/Modules/D2` — Warehouse & Inventory | `warehouses`, `batches`, `rm_receivings`, `spbb_documents` (item fisik `RM`/`QC_CONSUMABLE`), `ir_receipts`, `return_receipts`, `do_dispatch_allocations`, `stock_balances` (*row-lock* `SELECT ... FOR UPDATE`), `stock_ledger` | RM Receiving mendukung tipe supplier **`PERUSAHAAN`** & **`UMKM`** (tanpa dokumen supplier), SPBB FEFO netto (potong sisa `WH-PROD`), Rekap Saldo terkelompok per Item, Export PDF berkop resmi (A4 Landscape untuk SPBB satuan/per PRO/rekap PRO) |
| **D3** *(9 Tabel)* | `app/Modules/D3` — Production | `item_standard_costs` (`RM` & `JASA`), `bom_headers`, `bom_levels`, `bom_items` (`RM` & `JASA`), `production_orders`, `work_orders` (`qc_status`), `wo_bom_snapshots`, `pro_results` | Rilis PRO/SPBB awal per WO, pencatatan meteran utilitas awal/akhir (`meter_start`/`meter_end`), pencatatan sisa bahan `WH-PROD`, estimasi & rekap HPP bersih *real-time* |
| **D4** *(11 Tabel)* | `app/Modules/D4` — Quality & Logistics | `qc_parameters`, `wo_qc_inspections` & `wo_qc_inspection_details`, `wo_qc_requirements`, `inspection_reports` (`hold_notes`), `ir_parameter_results`, `ir_hold_resolutions`, `return_inspections`, `reject_dispositions`, `delivery_orders` (multi-satuan & `*_base`) | Gatekeeper QC In-Process per lini WO (`QCI-YYYYMM-XXXX`) + alur **Rework**, Final IR dinamis dari `qc_parameters`, Hold (`hold_notes`), Disposisi Reject, dan DO multi-satuan |

### Alur Proses Bisnis End-to-End (Make-to-Order)

```mermaid
flowchart LR
    RM["Receiving RM (PERUSAHAAN / UMKM, WH-RM)"] --> SO["Sales Order Multi-Satuan & Approval"]
    SO -->|"SO Reguler (MTO)"| PRO["PRO & Rilis WO Berlevel (L1-L3, WO-QC)"]
    SO -->|"SO-REJ (Bypass Produksi)"| DOREJ["DO-REJ (WH-DEFECT)"]
    PRO -->|"SPBB Awal per WO"| SPBB["SPBB FEFO Netto (Potong Sisa WH-PROD)"]
    SPBB --> EXEC["Eksekusi WO, Meteran Utilitas & Sisa WH-PROD"]
    EXEC --> QCI["Gatekeeper QC Lini WO (QCI-YYYYMM-XXXX)"]
    QCI -->|"TIDAK_LULUS"| REWORK["Alur Rework & Inspeksi Ulang"]
    REWORK --> QCI
    QCI -->|"Semua Lini LULUS"| QC["PRO Result & Final IR (Dinamis qc_parameters)"]
    QC -->|"Accepted"| WHFG["IR Receipt ke WH-FG (Terkunci so_id)"]
    QC -->|"Rejected"| WHDEF["IR Receipt ke WH-DEFECT & Disposisi"]
    QC -->|"Hold + hold_notes"| HOLD["Karantina QC (Release / Confirm)"]
    WHFG --> DO["Delivery Order Multi-Satuan & Diterima (received_at)"]
    DOREJ --> DO
    DO -->|"Klaim <= 24 Jam"| RET["Retur, Return Receipt & PRO/DO Pengganti"]
    DO -->|"Selesai"| RPT["Laporan Penjualan, HPP, Laba Rugi & Master Log"]
    RET --> RPT
```

### Di Luar Ruang Lingkup MVP

Hal-hal berikut berada di luar cakupan rilis saat ini: modul PR/PO (*backlog* fase 2), perhitungan PPN/PPh, *invoicing* dan piutang penuh, pembatalan SO (*Cancel / Partial Cancel*), klaim retur di atas 24 jam, *Incoming QC*, *stock opname*, penjadwalan kapasitas mesin, perhitungan biaya tenaga kerja, *scrap disposal*, pencetakan label barcode/QR fisik, serta manajemen armada/tracking kurir pihak ketiga.

---

## Fitur

### 1. Core System (Lintas Domain)
- **MFA Hybrid 3 Faktor**:
  - **Email OTP (Mode Online)**: Kode OTP sekali pakai dikirim via SMTP dengan batas masa berlaku maksimal **1 menit (60 detik)** (`AUTH_EMAIL_OTP_TTL_SECONDS = 60`), *cooldown* kirim ulang 60 detik, dan indikator durasi koneksi server.
  - **TOTP Authenticator (RFC 6238)**: Kode 6 digit berbasis waktu **30 detik** menggunakan pustaka `spomky-labs/otphp` + QR Code (`chillerlan/php-qrcode` / `bacon/bacon-qr-code`), dilengkapi mekanisme *anti-replay* (`totp_last_used_timestep`).
  - **PIN 6 Digit (Mode Offline / Fallback)**: Akun baru (`mfa_enabled = false`) wajib melakukan *setup* awal **PIN** 6 digit pada login pertama yang otomatis mengaktifkan MFA (`mfa_enabled = true`). Tersedia pula fitur **Ubah PIN** mandiri di halaman **Keamanan Akun**.
  - **Recovery Code Khusus `admin_master`**: Kode pemulihan darurat sekali pakai yang disimpan ter-hash (`user_recovery_codes`) khusus untuk peran `admin_master`.
- **Kebijakan Sesi**:
  - **Single Active Session** (`active_session_token`): satu akun hanya dapat memiliki 1 sesi aktif pada satu waktu (login baru memvalidasi ulang/menggantikan token sesi sebelumnya).
  - **Batas Sesi Absolut**: maksimal **1 hari (24 jam / 86.400 detik)** melalui `AUTH_SESSION_MAX_LIFETIME_SECONDS = 86400`.
  - **Lock Screen Idle (1 Jam)**: dapat dikonfigurasi melalui `.env` (`auth.idleLockSeconds`, default `3600` detik / 1 jam; dapat disetel mis. `10` detik untuk pengujian cepat). Saat batas idle tercapai, layar dikunci di sisi server tanpa menghapus sesi pengguna dan hanya dapat dibuka dengan PIN 6 digit (atau pengguna memilih Keluar / Ganti Akun). Pengguna juga dapat mematikan fitur ini secara mandiri di menu **Pengaturan**.
- **Keamanan Aplikasi 6 Pilar**:
  1. **CSRF Protection**: Token CSRF wajib pada seluruh form HTML & request AJAX (`X-CSRF-TOKEN`).
  2. **Anti-XSS**: *Output escaping* konsisten menggunakan `esc()` di sisi server (PHP/View) dan manipulasi DOM aman via `textContent` di sisi klien (JavaScript).
  3. **Anti Mass Assignment**: Penerapan `$allowedFields` ketat pada Model serta *whitelist* DTO pada layer Service.
  4. **Anti Open Redirect**: Validasi tujuan pengalihan URL melalui `SafeRedirect` whitelist (`app/Modules/Core/Security/SafeRedirect.php`).
  5. **RBAC Server-Side 9 Peran & Anti-IDOR**: Verifikasi peran, izin (`permissions`), dan kepemilikan sumber daya di sisi server pada setiap *endpoint* web maupun REST API.
  6. **Audit Trail *Append-Only***: Pencatatan seluruh aktivitas autentikasi, keamanan, master data, transaksi, API, dan ekspor ke `master_log_activities` (tanpa ubah/hapus) disertai **redaksi kredensial otomatis** (`password_hash`, `pin_hash`, hash OTP, *recovery code*, TOTP secret).
- **Master Satuan (`units`), Konversi Satuan Jual (`item_unit_conversions`) & Master Item Terpadu (`items`)**: Satuan standar (`PCS`, `PACK`, `DUS`, `KARTON`, `PALLET`, `KG`, `GRAM`, `LITER`, `KWH`, `M3`), konversi satuan jual per item FG, dan tipe item `FG`, `RM`, **`JASA`** (utilitas non-inventori), serta `QC_CONSUMABLE`.
- **Penomoran Dokumen Otomatis & Unik**: Generator aman konkurensi (`SELECT ... FOR UPDATE`) untuk 14 jenis dokumen (`SO`, `SO-REJ`, `RET`, `RR`, `PRO`, `WO`, `SPBB`, **`QCI`**, `IR`, `IRR`, `IRR-RCV`, `DO`, `DO-REJ`, `RCV`).
- **Layanan Ekspor PDF & CSV Terpusat**: Ekspor laporan, master data, dan dokumen operasional (SPBB, IR, DO/surat jalan) sesuai matriks peran, sanitasi *CSV Injection* (`=`, `+`, `-`, `@`, tab, CR), eksklusi seluruh kolom kredensial, serta kop & metadata cetak resmi pada PDF (Dompdf).

### 2. D1 — Sales & Procurement
- **Master Customer & Item FG**: Pengelolaan customer (termasuk batas kredit & termin pembayaran) serta **Margin Jual Standar** (`item_selling_prices`) sebagai dasar harga jual dinamis berbasis HPP.
- **Skema Diskon Bertingkat 1 Tabel & Harga Reject**: `discount_schemes` (`tiers jsonb`) mendukung metode **Progresif (*Graduated Tier*)** atau **All-Unit (*Flat Volume*)** berbasis `qty_ordered_base`, batas *Margin Minimum* (*Floor Price*), aksi Zona Bahaya (**Auto-Cap** atau **Hard Block**), serta harga khusus barang Reject.
- **Sales Order Multi-Satuan (Reguler & `SO-REJ`)**: Pemesanan `PCS/Pack/Dus/Karton/Pallet` dengan `conversion_factor_snapshot` dan `qty_ordered_base`. Perhitungan harga normal otomatis dari API estimasi HPP D3, kalkulasi diskon di server, **Validasi Pengaman HPP 3 Zona**, dan `SO-REJ` langsung ke `DO-REJ`.
- **Approval SO & Retur Penjualan (≤ 24 Jam)**: Approval Manager SO (*Approve* / *Return for Revision* dengan catatan wajib), persetujuan Direksi/Manajemen untuk pengecualian di bawah HPP/tunggakan/batas kredit, retur multi-satuan ≤ 24 jam sejak `received_at`, serta Laporan Penjualan, Status SO, dan Laba Rugi.

### 3. D2 — Warehouse & Inventory
- **Master Warehouse & Location**: 4 gudang terpisah (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) dan lokasi rak penyimpanan.
- **Receiving Bahan Baku (RM) — `PERUSAHAAN` & `UMKM`**: Pencatatan penerimaan bahan baku mandiri ke `WH-RM` dengan nomor Batch/Lot unik & `expired_date` wajib, mendukung supplier **`PERUSAHAAN`** maupun **`UMKM`** (tanpa kewajiban dokumen surat jalan/faktur supplier).
- **Monitoring Umur Stok, FEFO & Rekap Saldo per Item**: Klasifikasi otomatis **Aktif**, **Near-Expiry** (≤ 14 hari), dan **Expired** (diblokir otomatis), serta **Rekap Saldo terkelompok per Item** untuk mempermudah pembacaan stok lintas batch.
- **SPBB FEFO Netto & Export PDF A4 Landscape**: Penerbitan SPBB awal per WO, SPBB Lanjutan (`parent_spbb_id`), dan SPBB `WO-QC` khusus item fisik (`RM`/`QC_CONSUMABLE`) setelah memotong sisa aktif `WH-PROD` secara FEFO. Mendukung **Export PDF berkop resmi format A4 Landscape** untuk dokumen SPBB satuan, per PRO, maupun rekap per PRO.
- **IR Receipt, Return Receipt (`RR`) & Picking DO (`do_dispatch_allocations`)**: Posting hasil QC (`Accepted` terkunci per `so_id` ke `WH-FG`, `Rejected` ke `WH-DEFECT`, `Hold` tetap di karantina), penerimaan barang retur, serta pengeluaran fisik DO dengan *row-lock* `SELECT ... FOR UPDATE` pada `stock_balances` & mutasi atomik `stock_ledger`.

### 4. D3 — Production
- **Master Harga Standar (`item_standard_costs`) & BOM Terpadu (`bom_items`)**: Pengelolaan tarif standar `RM` dan utilitas `JASA` (listrik, air, gas) terpisah dari tabel `items`, serta resep BOM per level (`L1 Penggorengan`, `L2 Pembumbuan`, `L3 Pengemasan`).
- **Rilis PRO & SPBB Awal per WO**: Pembuatan PRO (Tunggal, Konsolidasi multi-SO, dan Tambahan Retur), pemecahan ke `WO-L1`, `WO-L2`, `WO-L3`, dan `WO-QC`, serta pemicuan **SPBB awal per WO** setelah validasi ketersediaan stok RM gabungan (`WH-PROD` + `WH-RM`) melalui Service Contract D2.
- **Meteran Utilitas & Sisa Bahan `WH-PROD`**: Pencatatan angka **meteran utilitas awal/akhir (`meter_start` / `meter_end`)** saat eksekusi WO serta pencatatan sisa bahan (`qty_leftover`) agar `PROD_CONSUME` hanya memotong pemakaian bersih dan menyisakan saldo aktif di `WH-PROD`.
- **Perhitungan HPP Bersih & Snapshot Terpadu**: Akumulasi material `RM`, utilitas `JASA`, dan SPBB Lanjutan dikurangi nilai sisa `WH-PROD`, dikunci pada `wo_bom_snapshots` & `pro_results`, lengkap dengan API Estimasi HPP & Laporan Produksi/HPP.

### 5. D4 — Quality & Logistics
- **Master Parameter QC (`qc_parameters`)**: Pengelolaan parameter mutu dinamis per tahap (`WO_L1`, `WO_L2`, `WO_L3`, `WO_QC`, `FINAL_IR`) dengan tipe uji `BOOLEAN_STATUS`, `NUMERIC_MIN`, `NUMERIC_MAX`, dan `NUMERIC_RANGE`.
- **Gatekeeper QC In-Process per Lini WO (`QCI-YYYYMM-XXXX`) + Alur Rework**: Pemeriksaan mutu wajib pada setiap lini WO (`wo_qc_inspections` & `wo_qc_inspection_details`). Apabila terdapat parameter wajib yang gagal (`TIDAK_LULUS`), lini diarahkan ke **alur Rework** dan wajib menjalani inspeksi ulang (`check_sequence + 1`) hingga berstatus `LULUS`.
- **Final Inspection Report (IR) Dinamis, Hold & Disposisi Reject**: Evaluasi parameter akhir secara dinamis langsung dari `qc_parameters` (`ir_parameter_results`), kewajiban `hold_notes` saat `qty_hold > 0`, penyelesaian Hold (*Release* / *Confirm*), disposisi barang Reject (`SIAP_JUAL_REJECT`) sebelum dijual via `SO-REJ`/`DO-REJ`, serta verifikasi IR Retur.
- **Delivery Order (DO) Multi-Satuan**: Penerbitan **DO Reguler**, **DO-REJ**, dan **DO Pengganti** (`is_billable = false`), pencatatan `received_at` saat status *Diterima*, dan cetak PDF Surat Jalan.

### 6. Real-Time UX & Standar Antarmuka
- **Live Auto-Refresh DOM**: Pembaruan data halaman secara otomatis melalui mekanisme *partial swap* pada elemen `data-live-refresh-zone` tanpa perlu melakukan *reload* penuh di peramban (`LiveSyncService`).
- **Live Sidebar Badges**: Pembaruan angka indikator antrean kerja secara langsung pada menu sidebar lintas domain **D1–D4**.
- **Pop-up Toast Notifikasi Real-time & Lonceng Topbar**: Polling berkala ke `GET /notifications/poll` (`NOTIF_POLL_INTERVAL_SECONDS` & `NOTIF_POPUP_DURATION_SECONDS`) untuk **8 peran operasional & manajemen** (`RoleNotificationService` & `public/assets/js/notifications.js`).
- **Standar UI Enterprise Klasik & Ramah Pengguna Senior**: Desain antarmuka bersih dengan sudut tegas `4px`, kontras warna tinggi, tipografi mudah dibaca, serta pemisahan tegas kolom **`Satuan`**, **`Masuk (IN)`**, dan **`Keluar (OUT)`** dengan menampilkan nilai **`0`** (bukan `-`) pada tabel mutasi dan kartu stok. Referensi desain layar tersedia di `docs/dokumen/Ui/` dan panduan proyek di [rules.md](rules.md).

---

## Teknologi

| Komponen | Teknologi / Package | Keterangan |
| :--- | :--- | :--- |
| **Bahasa Pemrograman** | PHP `8.5.x` *(minimal `^8.2` di `composer.json`)* | Ekstensi wajib: `intl`, `mbstring`, `pgsql`, `pdo_pgsql`, `json`, `curl`, `openssl`, `gd`/`dom`/`xml` |
| **Framework Backend** | `codeigniter4/framework: ^4.7` | Modular Monolith (`app/Modules/{Core,D1,D2,D3,D4}`), Service Contract internal & REST API v1 |
| **Basis Data** | PostgreSQL `18` | **53 tabel**, tipe `numeric` presisi, `jsonb`, *row-locking* `SELECT ... FOR UPDATE`, transaksi atomik |
| **Zona Waktu** | `Asia/Jakarta` (`WIB` / `UTC+7`) | Dikonfigurasi konsisten di `app/Config/App.php` & `.env` |
| **Antarmuka Pengguna** | Bootstrap `5.3.9` + Vanilla JS | Responsif, *live partial refresh*, notifikasi *toast* real-time |
| **MFA & QR Code** | `spomky-labs/otphp`, `chillerlan/php-qrcode: ^6.0`, `bacon/bacon-qr-code` | TOTP Authenticator (RFC 6238), QR Enrollment, Email OTP via SMTP, & PIN 6 digit |
| **Ekspor Dokumen** | `dompdf/dompdf: ^3.1` & CSV UTF-8 | Pembangkitan PDF berkop resmi (A4 Portrait/Landscape) & CSV tersanitasi |
| **Pengujian** | `phpunit/phpunit: ^10.5.16`, `fakerphp/faker: ^1.9`, `mikey179/vfsstream: ^1.6` | Unit, integration, feature, security audit test, & Postman E2E |
| **Dependency Manager** | Composer `2.x` | Manajemen paket PHP & autoloading PSR-4 |

---

## Kebutuhan Sistem

Pastikan lingkungan lokal atau server memenuhi prasyarat berikut sebelum menjalankan proyek:

1. **PHP `8.5.x`** (minimal `8.2` sesuai `composer.json`) dengan ekstensi aktif:
   - `intl`, `mbstring`, `pgsql`, `pdo_pgsql`, `json`, `curl`, `openssl`, `gd` / `dom` / `xml`.
2. **Composer `2.x`** untuk instalasi dependensi PHP.
3. **PostgreSQL `18.x`** lengkap dengan utilitas CLI (`psql`, `pg_dump`, `pg_restore`).
4. **Layanan SMTP** untuk mode online MFA Email OTP (mis. Mailpit, Mailtrap, atau SMTP Gmail dengan App Password). Untuk mode offline setelah *onboarding* login pertama, pengguna dapat masuk menggunakan **PIN** 6 digit atau **TOTP Authenticator**.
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
CREATE DATABASE scm_jfn_dev;
CREATE DATABASE scm_jfn_test;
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

Generate *encryption key* aplikasi (diperlukan untuk enkripsi *secret* TOTP):

```bash
php spark key:generate
```

Sesuaikan konfigurasi berikut di dalam berkas `.env` (jangan pernah menyalin kredensial asli ke repositori):

```ini
CI_ENVIRONMENT = development

app.baseURL = 'http://localhost:8080/'
app.appTimezone = 'Asia/Jakarta'

# Encryption Key (diisi otomatis oleh "php spark key:generate")
encryption.key =

# Autentikasi & Kebijakan Sesi (Core / SYS)
APP_DEV_AUTO_AUTH = false
AUTH_EMAIL_OTP_ENABLED = false
AUTH_EMAIL_OTP_TTL_SECONDS = 60
AUTH_EMAIL_OTP_COOLDOWN_SECONDS = 60
AUTH_SESSION_MAX_LIFETIME_SECONDS = 86400
auth.idleLockSeconds = 3600               # Default 3600 detik (1 jam) sebelum layar terkunci

# Notifikasi Real-Time Lintas Peran
NOTIF_POLL_INTERVAL_SECONDS = 10
NOTIF_POPUP_DURATION_SECONDS = 15

# Database Development (PostgreSQL 18)
database.default.hostname = localhost
database.default.database = scm_jfn_dev
database.default.username = postgres
database.default.password = your_postgres_password
database.default.DBDriver = Postgre
database.default.DBPrefix =
database.default.port = 5432

# Database Testing (Terisolasi dari Development)
database.tests.hostname = localhost
database.tests.database = scm_jfn_test
database.tests.username = postgres
database.tests.password = your_postgres_password
database.tests.DBDriver = Postgre
database.tests.DBPrefix =
database.tests.port = 5432

# Session
session.expiration = 86400

# Konfigurasi SMTP untuk MFA Email OTP (Mode Online)
email.fromEmail = 'your-email@example.com'
email.fromName  = 'PT Jatim Food Nusantara'
email.protocol  = 'smtp'
email.SMTPHost  = 'smtp.gmail.com'
email.SMTPPort  = 587
email.SMTPUser  = 'your-email@example.com'
email.SMTPPass  = 'your-16-char-app-password'
email.SMTPCrypto = 'tls'
```

> **Peringatan Keamanan:** Berkas `.env` sudah masuk dalam `.gitignore`. Jangan pernah meng-*commit* `.env`, `encryption.key`, password database, atau `SMTPPass` ke repositori Git.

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

---

## Akun Awal

Sesuai `app/Database/Seeds/MasterDataSeeder.php`, sistem menyiapkan **9 peran internal tetap** ditambah 1 akun *onboarding* (`sales_baru`) untuk pengujian *development/dummy*:

| ID Aktor | Peran | Username | Password Seeder | PIN 6 Digit | Email Development | Status Awal MFA |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `A-01` | **Admin Master Data** | `admin_jfn` | `Password123!` | `123456` | `admin@jfn.co.id` | Aktif (`mfa_enabled = true`, Recovery Code: `REC-ADMIN-001`, TOTP aktif jika `encryption.key` terisi) |
| `A-02` | **Sales Staff** | `sales_jfn` | `Password123!` | `123456` | `sales@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-02` | **Sales Staff *(Uji Onboarding)*** | `sales_baru` | `Password123!` | *(belum diatur)* | `nadia.sales@jfn.co.id` | Belum onboarding (`mfa_enabled = false`) |
| `A-03` | **Manager SO** | `mgr_so` | `Password123!` | `123456` | `managerso@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-04` | **PPIC Manager** | `ppic_jfn` | `Password123!` | `123456` | `ppic@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-05` | **Production Staff** | `prod_jfn` | `Password123!` | `123456` | `prod@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-06` | **Warehouse Staff** | `wh_jfn` | `Password123!` | `123456` | `warehouse@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-07` | **QC Inspector** | `qc_jfn` | `Password123!` | `123456` | `qc@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-08` | **Logistics Staff** | `log_jfn` | `Password123!` | `123456` | `logistics@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-09` | **Manajemen / Pimpinan** | `mgmt_jfn` | `Password123!` | `123456` | `manajemen@jfn.co.id` | Aktif (`mfa_enabled = true`) |

> **Catatan Autentikasi & Keamanan (MFA Hybrid):**
> - Seluruh password, **PIN**, *recovery code*, dan kode OTP di basis data disimpan dalam bentuk hash `bcrypt`, sedangkan rahasia TOTP dienkripsi dengan `encryption.key`.
> - **Uji Onboarding Akun Baru (`sales_baru`, `mfa_enabled = false`)**: saat login pertama kali, pengguna wajib mengatur **PIN** 6 digit sebelum masuk ke dashboard; setelah tersimpan, `mfa_enabled` otomatis menjadi `true`.
> - **Login Berikutnya (`mfa_enabled = true`)**: mendukung **Email OTP** (TTL 60 detik), **TOTP Authenticator** (30 detik, anti-replay), atau **PIN** 6 digit. Khusus peran `admin_master` tersedia **Recovery Code** sekali pakai (`REC-ADMIN-001` pada data *seeder*).
> - Pengguna dapat mengganti **PIN** secara mandiri dan mengelola **Authenticator (TOTP)** melalui menu **Keamanan Akun**.

---

## Hak Akses per Peran

Pemeriksaan hak akses (RBAC) dan izin format ekspor dijalankan secara ketat di **sisi server** pada setiap *endpoint* dan aksi transaksi (mengacu pada **SRS v12**):

| Peran | Domain Utama | Hak Akses Fungsional Utama | Hak Ekspor & Format yang Diizinkan |
| :--- | :--- | :--- | :--- |
| **Admin Master Data** | Core, D1–D4 | CRUD Master User & Level, Master Satuan (`units`) & Konversi Satuan Jual, Customer & Master Item Terpadu (`FG`/`RM`/`JASA`/`QC_CONSUMABLE`), Warehouse & Location, Skema Diskon & Harga Reject, Master Harga Standar Item, Master Parameter QC, serta baca Master Log Activity *(tanpa akses transaksi)* | Semua Master Data termasuk Satuan, Harga Standar & Parameter QC *(tanpa kolom rahasia)* → **CSV** |
| **Sales Staff** | D1 | Buat/ubah SO Reguler & `SO-REJ` (multi-satuan), konfirmasi pembayaran DO, ajukan Retur (≤ 24 jam), lihat Laporan Penjualan & Status SO *(tanpa Laporan Laba Rugi)* | Laporan Penjualan, Status SO, Daftar SO, Customer & Item FG → **PDF, CSV** |
| **Manager SO** | D1 | *Approve* / *Return for Revision* SO & Zona Peringatan, ACC Retur *Verified Defect*, kelola Skema Diskon & Harga Reject, lihat semua Laporan Penjualan, Laba Rugi, Produksi & Log | Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Master Log, Daftar SO, Customer/FG, Skema Diskon → **PDF, CSV** |
| **PPIC Manager** | D3 | Kelola Master BOM (`RM` & `JASA`) dan Master Harga Standar Item `RM` & `JASA`, pantau (*read-only*) PRO, WO, status QC lini WO & Master Parameter QC, Kartu Stok & Umur Stok, Laporan Produksi & HPP | Laporan Produksi & HPP, Kartu Stok & Dashboard Gudang, Master BOM, Master Harga Standar Item, Warehouse/Location → **PDF, CSV** |
| **Production Staff** | D3 | Buat PRO, rilis & eksekusi WO (`L1`–`L3`, `WO-QC`) + catat meteran utilitas awal/akhir & sisa bahan `WH-PROD`, ajukan Request SPBB Lanjutan, input PRO Result & HPP *(Master BOM, Harga Standar & inspeksi QC bersifat read-only)* | Laporan Produksi & HPP, Kartu Stok *(baca)*, Master BOM *(baca)* → **PDF, CSV** |
| **Warehouse Staff** | D2 | Receiving RM (`PERUSAHAAN` / `UMKM`, Batch/Lot & Expiry), proses SPBB FEFO (Awal, Lanjutan, WO-QC), posting IR Receipt & Return Receipt, Barang Keluar DO (`do_dispatch_allocations`), Rekap Saldo per Item & Kartu Stok | Kartu Stok, Saldo, Near-Expiry/Expired, Warehouse/Location → **PDF, CSV**; Dokumen SPBB *(satuan / per PRO / rekap PRO)* → **PDF A4 Landscape** |
| **QC Inspector** | D4 | Kelola Master Parameter QC, lakukan Inspeksi QC In-Process per lini WO (`QCI`) & alur Rework, input kebutuhan `WO-QC`, buat Inspection Report akhir dinamis, selesaikan Hold & disposisi Reject, verifikasi IR retur | Master Parameter QC, Riwayat Inspeksi QC Lini WO, Daftar IR & Dashboard Status QC → **PDF, CSV**; Dokumen IR per transaksi → **PDF** |
| **Logistics Staff** | D4 | Terbitkan DO multi-satuan (Reguler, `DO-REJ`, DO Pengganti), konfirmasi DO *Diterima* (`received_at`) | Dokumen DO / Surat Jalan → **PDF** |
| **Manajemen / Pimpinan** | D1 | Approval khusus Direksi (di bawah HPP / tunggakan / batas kredit), akses *read-only* Laporan Penjualan, Status SO, Laba Rugi, Laporan Produksi & HPP, serta Master Log Activity | Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Master Log Activity → **PDF, CSV** |

> **Aturan Penting RBAC:**
> - **Customer** adalah pihak eksternal dan tidak memiliki akun sistem.
> - Data transaksi dan Master Log Activity tidak dapat dihapus (*no hard delete*); master data yang sudah dipakai transaksi hanya dapat dinonaktifkan.
> - Permintaan ekspor di luar cakupan peran atau format yang diizinkan otomatis ditolak server (`HTTP 403`) dan dicatat ke `master_log_activities`.

---

## Aturan Bisnis Penting

Ringkasan aturan bisnis inti (*Business Rules*) yang ditegakkan di sisi server:

1. **Make-to-Order (MTO) & SO Final (`BR-02`, `BR-07`, `BR-09`)**
   - Produksi (`PRO`) hanya dapat dibuat dari SO Reguler berstatus `Approved` atau `Partially Delivered` (mengacu `qty_ordered_base` dalam PCS).
   - SO yang sudah `Approved` bersifat final dan **tidak memiliki fitur Cancel / Partial Cancel**. Manager SO hanya dapat menyetujui (*Approve*) atau mengembalikan ke *Draft* (*Returned for Revision*) dengan catatan revisi wajib.
   - `SO-REJ` (penjualan barang Reject) melewati modul produksi dan langsung diproses ke `DO-REJ`.

2. **Harga Jual Normal Multi-Satuan & Pengaman HPP 3 Zona (`BR-15a`, `BR-15c`, `BR-16`)**
   - Harga Jual Normal FG Reguler per satuan pesanan (`unit_id`) dihitung otomatis di server:

     | Rumus Harga Jual Normal |
     | :--- |
     | $`\text{Harga Jual Normal} = \left(\text{Estimasi HPP dasar (API D3)} \times \text{conversion\_factor\_snapshot}\right) \times (1 + \text{Margin Jual Standar})`$ |

   - Rentang tier diskon pada `discount_schemes.tiers` (`jsonb`) selalu dievaluasi terhadap kuantitas satuan dasar (`qty_ordered_base` dalam PCS).
   - Batas bawah aman dihitung dari *Margin Minimum* ($\le$ *Margin Jual Standar*):

     | Rumus Floor Price |
     | :--- |
     | $`\text{Floor Price} = \text{Estimasi HPP per Satuan Pesanan} \times (1 + \text{Margin Minimum})`$ |

   - Validasi **3 Zona**: **Zona Aman** ($\ge$ *Floor Price*), **Zona Peringatan** (HPP $\le$ Harga Netto $<$ *Floor Price*, perlu *approval*), dan **Zona Bahaya** ($<$ HPP, dikenakan **Auto-Cap** atau **Hard Block**).

3. **FEFO, Monitoring Umur Stok (`WH-RM` & `WH-PROD`) & SPBB Netto (`BR-17`, `BR-18d`, `BR-S01`–`BR-S03`)**
   - Bahan baku di `WH-RM` maupun sisa di `WH-PROD` diklasifikasikan otomatis: **Aktif**, **Near-Expiry** (sisa umur $\le$ 14 hari), dan **Expired** (diblokir otomatis).
   - Pengeluaran RM mengikuti prinsip **FEFO** (*First Expired, First Out*) dengan dukungan *split batch*. Saat WO dirilis, sistem memotong kebutuhan dengan saldo sisa aktif `WH-PROD` terlebih dahulu dan menerbitkan SPBB Awal untuk **selisih netto**. Komponen bertipe `JASA` tidak memicu SPBB.

4. **Stock Balances (*Row-Lock*), Stock Ledger & Transaksi Atomik (`BR-05`, `BR-S04`, `BR-S07`, `BR-S09`)**
   - `stock_ledger` (*append-only*) dan `stock_balances` (dikunci via `SELECT ... FOR UPDATE` dengan `qty_on_hand >= 0`) adalah acuan tunggal saldo dan Kartu Stok dalam satuan dasar (`PCS`/`KG`).
   - Hasil QC `Accepted` masuk ke `WH-FG` dan **terkunci per `so_id`**; `Rejected` masuk ke `WH-DEFECT`; `Hold` tetap di karantina QC hingga diselesaikan.

5. **HPP Bersih Otomatis, Utilitas & Sisa Bahan `WH-PROD` (`BR-18a`–`BR-18g`)**
   - HPP dihitung otomatis tanpa biaya tenaga kerja; utilitas listrik, air, dan gas (`item_type = JASA`) dicatat berdasarkan meteran (`meter_start`/`meter_end`) dan tarif pada `item_standard_costs`:

     | Rumus HPP Total Bersih PRO |
     | :--- |
     | $`\displaystyle \text{HPP Total Bersih PRO} = \sum_{n=1}^{3} \text{HPP Level } n + \text{Material SPBB Lanjutan} - \text{total\_hpp\_leftover\_deduction}`$ |

6. **Gatekeeper QC Lini WO (`QCI`), Alur Rework & Disposisi Reject (`BR-12`, `BR-S05`, `BR-S06`)**
   - Setiap lini WO (`L1`, `L2`, `L3`, `WO-QC`) wajib lulus pemeriksaan **QC In-Process (`QCI-YYYYMM-XXXX`)** berdasarkan `qc_parameters`. Kegagalan memicu **alur Rework** dan inspeksi ulang (`check_sequence + 1`).
   - Evaluasi **Final IR** dilakukan dinamis dari `qc_parameters` (`ir_parameter_results`), dengan total $\text{Accepted} + \text{Hold} + \text{Rejected} = \text{Qty PRO Result}$ dan kewajiban mengisi `hold_notes` bila `qty_hold > 0`.

7. **Retur Penjualan ≤ 24 Jam & DO Pengganti Gratis (`BR-22a`–`BR-22d`)**
   - Klaim retur (`RET`) hanya sah diajukan dari DO berstatus `Diterima` paling lambat **24 jam** sejak `received_at`. Penggantian dilakukan melalui **PRO Tambahan** (wajib IR baru) dan **DO Pengganti** (`is_billable = false`).

8. **Laba Rugi, Audit Trail & Keamanan Ekspor (`BR-S10`–`BR-S13*`)**

   | Rumus Laba Rugi |
   | :--- |
   | $`\text{Net Sales} = \text{Penjualan Kotor} - \text{Retur} - \text{Diskon} + \text{Penjualan Reject}`$ |
   | $`\text{Laba/Rugi Kotor} = \text{Net Sales} - \text{Total HPP Produksi (API D3)}`$ |

   - Seluruh aktivitas dicatat ke `master_log_activities` (*append-only*) dengan redaksi kredensial otomatis, dan ekspor CSV menerapkan sanitasi *CSV Injection*.

---

## Struktur Proyek

Struktur direktori aktual repositori:

```text
scm-production-management/
├── app/
│   ├── Config/                        # Konfigurasi CI4 (App, Database, Email, Filters, Routes, dll.)
│   ├── Controllers/                   # Base controller & entry HTTP
│   ├── Database/
│   │   ├── Migrations/                # 7 file migrasi PostgreSQL 18 (53 tabel + constraint/index/trigger + auth tokens)
│   │   └── Seeds/                     # DatabaseSeeder, MasterDataSeeder, TransactionHistorySeeder
│   ├── Filters/                       # Middleware Auth, MFA Hybrid, RBAC, CSRF, & Sesi
│   ├── Helpers/                       # Helper penomoran, format, & konversi
│   ├── Modules/
│   │   ├── Core/                      # Auth (Email OTP, TOTP, PIN), SafeRedirect, LiveSync, Notifikasi, Master Data, Audit Log
│   │   ├── D1/                        # Sales Order, Skema Diskon, Margin, Harga Reject, Retur, & Laba Rugi
│   │   ├── D2/                        # Warehouse, Receiving RM (PERUSAHAAN/UMKM), SPBB FEFO, Rekap Saldo, Receipts, DO Dispatch
│   │   ├── D3/                        # BOM, Harga Standar, PRO/WO, Meteran Utilitas, Sisa WH-PROD, HPP & PRO Result
│   │   └── D4/                        # Parameter QC, QCI Lini WO & Rework, Final IR Dinamis, Hold/Reject, DO Multi-Satuan
│   └── Views/                         # Antarmuka Bootstrap 5.3.9 & template cetak PDF
├── docs/
│   ├── assets/
│   │   └── logo.svg                   # Logo vektor proyek
│   └── dokumen/
│       ├── activity diagram/          # 11 Activity Diagram (.drawio)
│       ├── brd/                       # BRD_PT_Jatim_Food_Nusantara_v2.docx
│       ├── erd/                       # erd_code_schema_v2_totp_ready_2.txt & diagram ERD (.png)
│       ├── kontrak api/               # Kontrak API v4 (.docx & .md)
│       ├── srs/                       # SRS v12 (.docx & .md)
│       ├── test case/                 # Test Case SCM_PT_Jatim_Food_Nusantara_v1.xlsx
│       ├── Ui/                        # Mockup HTML UI (admin/ & warehouse/)
│       └── use case/                  # Use Case Diagram (.drawio & .png)
├── postman/
│   ├── collections/                   # Koleksi 33 Kontrak REST API v1 & skenario E2E (Normal MTO, Reject, Retur)
│   └── environments/                  # Environment lokal Postman tersinkronisasi dengan seeder
├── public/
│   └── assets/
│       ├── css/                       # Stylesheet utama & per modul (main, auth, admin, sales, ppic, warehouse-*, qc-*, logistics-*)
│       ├── img/                       # Aset gambar aplikasi
│       └── js/                        # Script utama, live sync, notifications, & modul (d3/, qc-*, warehouse-*, logistics-*, sales, auth)
├── tests/
│   ├── _support/                      # Fixture, mock, & fake repository/DB helper
│   ├── database/                      # Pengujian database
│   ├── feature/                       # Integration/contract test (Core/, D2/)
│   ├── session/                       # Pengujian sesi
│   ├── testing/                       # 67 test case PHPUnit Admin (28) & Warehouse (39) + TestingSupport & README_TESTING.md
│   └── unit/                          # Unit test lintas domain (Core/, D1/, D2/, D3/, D4/, & service root)
├── writable/                          # Cache, logs, session, uploads, debugbar
├── composer.json                      # Dependensi PHP (CI4, Dompdf, OTPHP, QR Code, PHPUnit)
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
| **SRS v12** | Spesifikasi kebutuhan perangkat lunak lengkap, *Use Case*, aturan validasi, matriks RBAC & ekspor | [srs_pt_jatim_food_nusantara_v12.md](docs/dokumen/srs/srs_pt_jatim_food_nusantara_v12.md) / [.docx](docs/dokumen/srs/SRS_PT_Jatim_Food_Nusantara_v12.docx) |
| **Kontrak API v4** | Spesifikasi Service Contract internal & **33 Kontrak REST API v1** (`SYS`, `D1`–`D4`) | [kontrak_api_pt_jatim_food_nusantara_v4.md](docs/dokumen/kontrak%20api/kontrak_api_pt_jatim_food_nusantara_v4.md) / [.docx](docs/dokumen/kontrak%20api/Kontrak_API_PT_Jatim_Food_Nusantara_v4.docx) |
| **ERD Schema (53 Tabel)** | Skema PostgreSQL 18 siap TOTP (`12` Core, `7` D1, `14` D2, `9` D3, `11` D4) & diagram ERD per domain | [erd_code_schema_v2_totp_ready_2.txt](docs/dokumen/erd/erd_code_schema_v2_totp_ready_2.txt) & `docs/dokumen/erd/*.png` |
| **Test Case v1** | Daftar skenario uji fungsional & negatif lintas domain | [Test Case SCM_PT_Jatim_Food_Nusantara_v1.xlsx](docs/dokumen/test%20case/Test%20Case%20SCM_PT_Jatim_Food_Nusantara_v1.xlsx) |
| **Activity & Use Case Diagram** | 11 Activity Diagram alur proses MTO & Use Case Diagram sistem | `docs/dokumen/activity diagram/` & `docs/dokumen/use case/` |
| **Referensi UI Mockup** | Referensi desain antarmuka domain Admin Master Data & Warehouse | `docs/dokumen/Ui/admin/` & `docs/dokumen/Ui/warehouse/` |
| **Rules Pengembangan** | Panduan & standar kerja repositori tim | [rules.md](rules.md) |

---

## Pengujian

### A. PHPUnit (Unit, Feature, & Security Test)

Proyek ini menggunakan **PHPUnit 10** (`phpunit.dist.xml`). Pastikan database testing (`database.tests.*`) sudah dikonfigurasi di `.env` agar terpisah dari database *development*.

```bash
# Menjalankan seluruh test suite melalui Composer
composer test

# Menjalankan PHPUnit secara langsung (Linux / macOS)
vendor/bin/phpunit

# Menjalankan PHPUnit secara langsung (Windows PowerShell / CMD)
vendor\bin\phpunit

# Menjalankan kelompok pengujian tertentu
vendor/bin/phpunit tests/unit
vendor/bin/phpunit tests/unit/Core
vendor/bin/phpunit tests/unit/D1
vendor/bin/phpunit tests/unit/D2
vendor/bin/phpunit tests/unit/D3
vendor/bin/phpunit tests/unit/D4
vendor/bin/phpunit tests/feature
vendor/bin/phpunit tests/unit/Core/SecurityAuditComplianceTest.php

# Menjalankan 67 test case Admin & Warehouse di tests/testing/ (tanpa coverage driver)
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/admin/TC_SYS_06_6Test.php
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/warehouse/TC_D2_02_4Test.php
php vendor/phpunit/phpunit/phpunit --no-coverage --group whitebox tests/testing
php vendor/phpunit/phpunit/phpunit --no-coverage --group blackbox tests/testing
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/admin
php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/warehouse
```

Laporan hasil uji dan *code coverage* (jika *driver coverage* seperti Xdebug/PCOV aktif) akan dihasilkan pada direktori `build/logs/`. Gunakan flag `--no-coverage` jika driver coverage tidak terpasang karena `phpunit.dist.xml` mengaktifkan `failOnWarning="true"`. Panduan lengkap folder test case tersedia di [tests/testing/README_TESTING.md](tests/testing/README_TESTING.md).

#### Kategori Pengujian yang Dicakup
1. **Unit Test (`tests/unit/`)**: Multi-satuan & konversi, skema diskon & harga jual (`D1`), Receiving RM `PERUSAHAAN`/`UMKM`, Rekap Saldo terkelompok per Item & SPBB FEFO (`D2`), BOM, harga standar, PRO/WO, meteran utilitas & HPP (`D3`), evaluasi dinamis `qc_parameters` (`D4`), serta `Core` (Auth, Email OTP, TOTP, LiveSync, RoleNotification, Timezone `Asia/Jakarta`, Master Log append-only).
2. **Feature / Integration Test (`tests/feature/`)**: Kontrak API Core Admin (`CoreAdminApiContractTest.php`) dan alur Gudang D2 (`ReceivingRmTest.php`, `SpbbFefoTest.php`, `ReceiptsTest.php`, `DoDispatchTest.php`, `WarehouseApiContractTest.php`, `WarehouseExportTest.php`).
3. **Security Test (`tests/unit/Core/SecurityAuditComplianceTest.php`)**: Verifikasi kepatuhan 6 pilar keamanan aplikasi (CSRF, XSS, Mass Assignment, `SafeRedirect`, RBAC/anti-IDOR, redaksi audit log & sanitasi ekspor CSV).
4. **Test Case Admin & Warehouse (`tests/testing/`)**: 67 test case berbasis ID dokumen uji (**28 Admin** di `tests/testing/admin/` dan **39 Warehouse** di `tests/testing/warehouse/`), dilengkapi tag `@group whitebox` (16 test) dan `@group blackbox` (51 test) menggunakan helper `Tests\Testing\TestingSupport`.

### B. Pengujian End-to-End API via Postman

Repositori menyediakan koleksi & *environment* Postman siap pakai di dalam folder `postman/`:

- **Koleksi (`postman/collections/`):**
  - `JfnERP - 33 Kontrak REST API v1` (serta varian `JfnERP - 33 Kontrak REST API v1 (Synced Seeder)-1`) — pengujian kontrak lengkap 33 endpoint API v1 (`SYS`, `D1`–`D4`) termasuk folder `00 - Auth (Session & MFA)` (Login, PIN, TOTP).
  - `SCM Alur Awal API Murni` (serta varian `SCM Alur Awal API Murni-1`) — skenario **Alur Normal MTO** *end-to-end* dari SO hingga pengiriman & konfirmasi diterima.
  - `SCM Alur Reject API Murni` — skenario **Alur Reject (`SO-REJ` → `DO-REJ`)** melewati produksi langsung dari `WH-DEFECT`.
  - `SCM Alur Retur API Murni` — skenario **Alur Retur ≤ 24 jam** hingga `PRO` tambahan & `DO` pengganti.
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

Gunakan utilitas resmi PostgreSQL 18 (`pg_dump`, `pg_restore`, `psql`) untuk mencadangkan dan memulihkan database `scm_jfn_dev`:

### Backup Database

```bash
# Format custom terkompresi (.dump) — direkomendasikan
pg_dump -U postgres -h localhost -p 5432 -F c -b -v -f scm_jfn_dev_backup.dump scm_jfn_dev

# Format plain SQL (.sql)
pg_dump -U postgres -h localhost -p 5432 -F p -v -f scm_jfn_dev_backup.sql scm_jfn_dev
```

### Restore Database

```bash
# Restore dari format custom (.dump) ke database tujuan yang sudah dibuat
pg_restore -U postgres -h localhost -p 5432 -d scm_jfn_dev --clean --if-exists -v scm_jfn_dev_backup.dump

# Restore dari format plain SQL (.sql)
psql -U postgres -h localhost -p 5432 -d scm_jfn_dev -f scm_jfn_dev_backup.sql
```

> **Catatan:** Jangan menyimpan berkas hasil backup (`*.dump`, `*.sql`) di dalam repositori Git. Simpan pada direktori terpisah di luar proyek atau pastikan polanya tercantum di `.gitignore`.

---

## Pemecahan Masalah

| Gejala / Masalah | Penyebab Umum | Solusi |
| :--- | :--- | :--- |
| **Koneksi PostgreSQL gagal (`could not find driver`)** | Ekstensi `pgsql` dan `pdo_pgsql` belum aktif di `php.ini` | Aktifkan `extension=pgsql` dan `extension=pdo_pgsql` pada `php.ini`, lalu restart web server / terminal. |
| **Error saat `composer install` atau `spark` (`Class "Locale" not found` / `mbstring`)** | Ekstensi `intl` atau `mbstring` belum aktif | Aktifkan `extension=intl` dan `extension=mbstring` di `php.ini`. |
| **Kode MFA Email OTP tidak masuk / kedaluwarsa** | `AUTH_EMAIL_OTP_ENABLED` masih `false`, kredensial SMTP salah, atau melewati TTL **60 detik** | Pastikan konfigurasi SMTP di `.env` benar dan `AUTH_EMAIL_OTP_ENABLED = true`. Untuk mode offline/alternatif, gunakan **PIN** 6 digit atau **TOTP Authenticator** (serta Recovery Code khusus `admin_master`). |
| **Kode TOTP Authenticator selalu gagal / tidak aktif** | `encryption.key` kosong, jam perangkat selisih, atau kode sudah dipakai (*anti-replay*) | Jalankan `php spark key:generate` lalu jalankan ulang *seeder* bila memakai `admin_jfn`. Pastikan waktu server & perangkat sinkron dalam zona **`Asia/Jakarta`** dan tunggu jendela 30 detik berikutnya bila kode sama baru saja digunakan. |
| **Waktu transaksi / notifikasi meleset 7 jam** | Konfigurasi timezone aplikasi atau PHP masih `UTC` | Pastikan `app.appTimezone = 'Asia/Jakarta'` aktif di `.env` dan `app/Config/App.php`, serta `date.timezone = Asia/Jakarta` pada `php.ini`. |
| **Layar tiba-tiba terkunci (Lock Screen) atau sesi berakhir saat pengujian** | `auth.idleLockSeconds` disetel singkat (mis. `10` detik), melewati batas absolut **1 hari (86.400 detik)**, atau login di perangkat lain (*Single Active Session*) | Masukkan PIN 6 digit pada halaman Lock Screen untuk melanjutkan, matikan sementara di menu **Pengaturan**, atau sesuaikan `auth.idleLockSeconds` di `.env` (default `3600` detik untuk operasional). |
| **Error izin tulis pada `writable/`** | Folder `writable/cache`, `logs`, `session`, atau `uploads` tidak dapat ditulis web server | Berikan izin tulis yang sesuai pada direktori `writable/` (misalnya `chmod -R 775 writable/` pada Linux). |
| **Halaman 404 atau struktur folder `app/` terekspos** | `DocumentRoot` web server mengarah ke root proyek, bukan ke `public/` | Ubah `DocumentRoot` Apache atau `root` Nginx agar menunjuk langsung ke folder `public/` dan aktifkan `mod_rewrite`. |
| **Error validasi CSRF / Cookie tidak tersimpan di lokal** | Atribut `Secure` cookie aktif saat mengakses lewat `http://localhost` atau header `X-CSRF-TOKEN` hilang pada AJAX | Sesuaikan `cookie.secure` di `.env` untuk HTTP lokal dan sertakan token CSRF pada setiap form maupun header `X-CSRF-TOKEN` request AJAX. |
| **Ekspor PDF / CSV gagal atau ditolak (`403`)** | Ekstensi `gd`/`dom`/`xml` belum aktif, batas baris terlampaui, atau peran tidak memiliki hak format tersebut | Aktifkan ekstensi PDF PHP (`gd`, `dom`, `xml`), persempit filter tanggal, dan pastikan format ekspor (termasuk PDF **A4 Landscape** khusus SPBB) sesuai tabel Hak Akses per Peran. |

---

## Lisensi

Proyek ini menggunakan lisensi **MIT** sebagaimana tercantum pada berkas [LICENSE](LICENSE), dikembangkan untuk Sistem SCM & Production Management **PT Jatim Food Nusantara**.
