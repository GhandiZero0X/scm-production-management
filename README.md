<div align="center">
  <img src="docs/assets/logo.svg" alt="Logo Sistem SCM &amp; Production PT Jatim Food Nusantara" width="120" />

  <h1>Sistem SCM &amp; Production Management</h1>
  <p><strong>PT Jatim Food Nusantara</strong></p>

  <p>
    Aplikasi web <em>Enterprise Supply Chain Management (SCM) &amp; Production Management</em> berbasis
    <strong>Make-to-Order (MTO)</strong> untuk mengintegrasikan proses produksi snack kentang secara <em>end-to-end</em>
    — mulai dari <em>Sales Order</em>, perencanaan dan eksekusi produksi, pengendalian mutu (QC),
    pergudangan (FEFO &amp; <em>Stock Ledger</em>), pengiriman, hingga retur dan penggantian barang.
  </p>

  <p>
    <img src="https://img.shields.io/badge/PHP-8.5%2B%20(min%208.2)-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.5+" />
    <img src="https://img.shields.io/badge/CodeIgniter-4.7%2B-EE4323?style=flat-square&logo=codeigniter&logoColor=white" alt="CodeIgniter 4.7+" />
    <img src="https://img.shields.io/badge/PostgreSQL-18-4169E1?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL 18" />
    <img src="https://img.shields.io/badge/Bootstrap-5.3.9-7952B3?style=flat-square&logo=bootstrap&logoColor=white" alt="Bootstrap 5.3.9" />
    <img src="https://img.shields.io/badge/Arsitektur-Modular%20Monolith-0F766E?style=flat-square" alt="Arsitektur Modular Monolith" />
    <img src="https://img.shields.io/badge/Status-Prototype%20%2F%20MVP-F59E0B?style=flat-square" alt="Status Prototype / MVP" />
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

**Sistem SCM & Production Management — PT Jatim Food Nusantara** menerjemahkan spesifikasi *Business Requirements Document (BRD) v1.1* dan *Software Requirements Specification (SRS)* ke dalam satu platform terpadu untuk menggantikan proses penjualan, gudang, produksi, *quality control*, dan logistik yang sebelumnya berjalan terpisah.

> **Status Pengembangan:** Proyek ini dibangun sebagai **Prototype / MVP terbatas** yang teruji dan terdokumentasi menggunakan data *development/dummy* (bukan sistem siap *go-live* produksi). Saat ini repositori berada pada fondasi awal CodeIgniter 4 (*starter*) dan dikembangkan bertahap mengikuti arsitektur modul pada SRS.

### Arsitektur Modular Monolith

Sistem dirancang sebagai **Modular Monolith** dengan **46 tabel PostgreSQL 18** yang terbagi ke dalam **Core System** dan **4 modul domain (`D1`–`D4`)**. Pertukaran data lintas domain wajib melalui **REST API v1** atau *service contract* — penulisan langsung ke tabel transaksi domain lain dilarang.

| Kode | Modul / Domain | Kepemilikan Data Utama | Layanan Utama ke Domain Lain |
| :--- | :--- | :--- | :--- |
| **Core** | Core System & Shared Master | `users`, `roles`, `permissions`, `email_otp_codes`, `document_sequences`, `master_log_activities`, `items`, `customers` | Autentikasi MFA Email OTP, RBAC, penomoran dokumen, Audit Log *append-only* |
| **D1** | Sales & Procurement | Margin jual standar, skema diskon & harga reject, `sales_orders`, `sales_returns`, laporan penjualan & laba rugi | Data SO *Approved/Partially Delivered*, status retur, pembaruan progres kirim |
| **D2** | Warehouse & Inventory | `warehouses`, `batches`, `rm_receivings`, `spbb_documents`, `ir_receipts`, `return_receipts`, `stock_ledger` | Cek ketersediaan stok RM aktif, saldo gudang & kartu stok |
| **D3** | Production | `rm_standard_prices`, `bom_headers`, `production_orders`, `work_orders`, `wo_material_snapshots`, `pro_results` | Estimasi HPP *real-time*, rekap HPP historis, daftar WO *Released* |
| **D4** | Quality & Logistics | `wo_qc_requirements`, `inspection_reports`, `ir_hold_resolutions`, `return_inspections`, `reject_dispositions`, `delivery_orders` | Antrean PRO Result *Pending QC*, status & timestamp penerimaan DO (`received_at`) |

### Alur Proses Bisnis End-to-End (Make-to-Order)

```mermaid
flowchart LR
    RM["Receiving RM (WH-RM, Batch/Lot + Expiry)"] --> SO["Sales Order & Approval (Manager SO)"]
    SO -->|"SO Reguler (MTO)"| PRO["PRO & WO Berlevel (L1-L3, WO-QC)"]
    SO -->|"SO-REJ (Bypass Produksi)"| DOREJ["DO-REJ (WH-DEFECT)"]
    PRO -->|"WO Released"| SPBB["SPBB FEFO (WH-RM ke WH-PROD)"]
    SPBB --> PROD["Eksekusi WO, HPP Snapshot & PRO Result"]
    PROD --> QC["Inspection Report (3 Parameter Mutu)"]
    QC -->|"Accepted"| WHFG["IR Receipt ke WH-FG (Terkunci so_id)"]
    QC -->|"Rejected"| WHDEF["IR Receipt ke WH-DEFECT"]
    QC -->|"Hold"| HOLD["Karantina QC (Release / Confirm)"]
    WHFG --> DO["Delivery Order & Konfirmasi Diterima (received_at)"]
    DOREJ --> DO
    DO -->|"Klaim <= 24 Jam"| RET["Retur, Return Receipt & PRO/DO Pengganti"]
    DO -->|"Selesai"| RPT["Laporan Penjualan, HPP, Laba Rugi & Master Log"]
    RET --> RPT
```

### Di Luar Ruang Lingkup MVP

Hal-hal berikut berada di luar cakupan MVP saat ini: modul PR/PO (*backlog* fase 2), perhitungan PPN/PPh, *invoicing* dan piutang, pembatalan SO (*Cancel / Partial Cancel*), klaim retur di atas 24 jam, *Incoming QC*, *stock opname*, penjadwalan kapasitas mesin, perhitungan biaya tenaga kerja, proses *rework* & *scrap disposal*, pencetakan label barcode/QR fisik, serta manajemen armada/tracking kurir pihak ketiga.

---

## Fitur

### 1. Core System (Lintas Domain)
- **Autentikasi MFA Email OTP & RBAC**: Login dengan *username* dan kata sandi ter-hash (`bcrypt`/`argon2id`), verifikasi kode OTP sekali pakai via SMTP berbatas waktu (anti-*replay*) serta *recovery code* sekali pakai, *idle session timeout* 30 menit, dan validasi hak akses di sisi server untuk 9 peran.
- **Keamanan Aplikasi Web**: Proteksi token CSRF pada form & AJAX, *output escaping* anti-XSS, *mass assignment protection*, pencegahan *open redirect*, dan penguncian akun (*lockout*).
- **Penomoran Dokumen Otomatis & Unik**: Generator nomor berurutan aman konkurensi (`SO-YYYYMM-XXXX`, `SO-REJ-YYYYMM-XXXX`, `RET-YYYYMM-XXXX`, `RR-YYYYMM-XXXX`, `PRO-YYYYMM-XXXX`, `WO-YYYYMM-XXXX-L1/L2/L3/QC`, `SPBB-YYYYMM-XXXX`, `IR-YYYYMM-XXXX`, `IRR-YYYYMM-XXXX`, `IRR-RCV-YYYYMM-XXXX`, `DO-YYYYMM-XXXX`, `DO-REJ-YYYYMM-XXXX`, `RCV-YYYYMM-XXXX`).
- **Master Log Activity (*Append-Only*) & Log Viewer**: Pencatatan otomatis seluruh aktivitas autentikasi, keamanan, master data, transaksi, API lintas domain, dan ekspor data tanpa kemampuan ubah maupun hapus.
- **Layanan Ekspor PDF & CSV Terpusat**: Ekspor laporan, daftar master data, dan dokumen operasional (SPBB, IR, DO/surat jalan) sesuai matriks peran, lengkap dengan sanitasi *CSV Injection* (`=`, `+`, `-`, `@`, tab, CR), eksklusi kolom kredensial, serta kop & metadata cetak pada PDF.

### 2. D1 — Sales & Procurement
- **Master Customer & Item FG**: Pengelolaan data customer dan item barang jadi beserta persentase **Margin Jual Standar** sebagai dasar harga jual dinamis berbasis HPP.
- **Skema Diskon Bertingkat & Harga Reject**: Konfigurasi diskon metode **Progresif (*Graduated Tier*)** atau **All-Unit (*Flat Volume*)**, batas *Margin Minimum* (*Floor Price*), aksi Zona Bahaya (**Auto-Cap** atau **Hard Block**), serta harga khusus barang Reject.
- **Sales Order (Reguler & `SO-REJ`)**: Perhitungan otomatis Harga Jual Normal (`Estimasi HPP D3 × (1 + Margin Standar)`), kalkulasi diskon bertingkat di sisi server, **Validasi Pengaman HPP 3 Zona** (*Zona Aman*, *Zona Peringatan*, *Zona Bahaya*), dan `SO-REJ` yang memvalidasi saldo `WH-DEFECT` tanpa memicu produksi.
- **Approval SO Tanpa Pembatalan**: Persetujuan SO oleh Manager SO (*Approve* atau *Return for Revision* ke *Draft* dengan catatan revisi wajib) dan pelacakan pemenuhan (`qty_ordered`, `qty_delivered`, `qty_remaining`).
- **Retur Penjualan (≤ 24 Jam) & Pelaporan**: Pengajuan retur berbasis DO berstatus *Diterima* dalam batas 24 jam dari `received_at`, ACC retur *Verified Defect*, Laporan Penjualan, Laporan Status & Pemenuhan SO, serta Laporan Laba Rugi (khusus Manager SO & Manajemen).

### 3. D2 — Warehouse & Inventory
- **Master Warehouse & Location**: Pengelolaan 4 gudang terpisah (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) dan rak/lokasi penyimpanan.
- **Receiving Bahan Baku (RM)**: Pencatatan penerimaan bahan baku mandiri (tanpa PO) ke `WH-RM` dengan pembuatan nomor **Batch/Lot** unik dan `expired_date` wajib.
- **Monitoring Umur Stok & FEFO**: Klasifikasi otomatis batch bahan baku `WH-RM` menjadi **Aktif**, **Near-Expiry** (sisa umur ≤ 14 hari), dan **Expired** (diblokir otomatis dari pengeluaran produksi).
- **SPBB Bertahap Berprioritas FEFO**: Penerbitan SPBB saat WO berstatus *Released* (SPBB Awal, SPBB Lanjutan terhubung ke `parent_spbb_id`, dan SPBB `WO-QC`) dengan rekomendasi urutan kedaluwarsa terdekat serta *split batch*.
- **IR Receipt, Return Receipt (`RR`) & Barang Keluar DO**: Posting hasil inspeksi QC (`Accepted` terkunci per `so_id` ke `WH-FG`, `Rejected` ke `WH-DEFECT`, `Hold` tetap di karantina), penerimaan barang retur defect ke `WH-DEFECT`, dan pengeluaran fisik DO dalam satu *DB Transaction* atomik.
- **Stock Ledger (*Append-Only*) & Kartu Stok**: Acuan tunggal saldo *real-time* per item, gudang, lokasi, Batch/Lot, `expired_date`, dan alokasi `so_id`.

### 4. D3 — Production
- **Master BOM per Level & Preset Overhead Utilitas**: Pengelolaan resep bahan baku per level (`L1 Penggorengan`, `L2 Pembumbuan`, `L3 Pengemasan`), harga standar RM (`rm_standard_prices`), serta tarif tetap **Preset Overhead Utilitas** (listrik, air, gas; tanpa biaya tenaga kerja).
- **Production Order (PRO) & Work Order (WO) Berlevel**: Pembuatan PRO tunggal, PRO konsolidasi beberapa SO berstatus *Partially Delivered* dengan item FG sama, dan PRO Tambahan untuk penggantian retur; pemecahan menjadi `WO-L1`, `WO-L2`, `WO-L3`, dan `WO-QC`.
- **Rilis Berurutan & Eksekusi WO**: Pengecekan stok RM aktif via API D2 sebelum rilis (status *Pending Material* bila kurang), pencatatan `qty_target`, `qty_output`, waktu mulai/selesai, operator, dan catatan eksekusi.
- **Perhitungan HPP Otomatis & Snapshot Historis**: Akumulasi HPP per level, HPP Total PRO (termasuk material SPBB Lanjutan), dan HPP per unit dengan *snapshot* nilai master saat transaksi agar data historis tidak berubah.
- **PRO Result & API HPP**: Penyerahan hasil produksi berstatus *Pending QC* ke D4, API Estimasi HPP Terbaru untuk D1, API Rekap HPP untuk Laporan Laba Rugi, serta Laporan Produksi & HPP.

### 5. D4 — Quality & Logistics
- **Kebutuhan Inspeksi (`WO-QC`)**: Penginputan daftar *consumable* uji mutu pada `WO-QC` saat PRO masih berstatus *Draft*.
- **Inspection Report (IR) 3 Parameter Mutu**: Pemeriksaan *Seal Integrity* (`LULUS`/`BOCOR`), *Net Weight* (minimal `100 gram`), dan *Visual & Kerenyahan*, dengan pembagian kuantitas `Accepted + Hold + Rejected = Qty PRO Result`.
- **Penyelesaian Hold & Disposisi Reject**: Aksi *Release* ke *Accepted* atau *Confirm* ke *Rejected* untuk stok karantina Hold, serta penetapan disposisi **Dijual Kembali** (`SIAP_JUAL_REJECT`) pada stok `WH-DEFECT`.
- **Verifikasi Retur & IR Fisik Retur**: Pemeriksaan IR historis sebagai *gatekeeper* klaim retur (tanpa foto/video) dan pencatatan kondisi fisik barang retur di `WH-DEFECT`.
- **Delivery Order (DO) & Konfirmasi Diterima**: Penerbitan **DO Reguler**, **DO-REJ**, dan **DO Pengganti** (`is_billable = false`, `ref: return_id`), pencatatan `received_at` saat status berubah menjadi *Diterima*, serta ekspor PDF Surat Jalan.

---

## Teknologi

| Komponen | Teknologi / Versi | Keterangan |
| :--- | :--- | :--- |
| **Bahasa Pemrograman** | PHP `8.5.x` *(minimal `8.2` di `composer.json`)* | Ekstensi wajib: `intl`, `mbstring`, `pgsql`, `pdo_pgsql`, `json`, `curl`, `openssl` |
| **Framework Backend** | CodeIgniter `4` (`codeigniter4/framework: ^4.7`) | Arsitektur Modular Monolith & REST API v1 |
| **Basis Data** | PostgreSQL `18` | 46 tabel terintegrasi, tipe `numeric` presisi, `jsonb`, transaksi atomik |
| **Antarmuka Pengguna** | Bootstrap `5.3.9` + JavaScript | Antarmuka web responsif & AJAX datagrid |
| **Layanan Email** | SMTP (konfigurasi di `.env`) | Distribusi kode MFA Email OTP saat login |
| **Ekspor Dokumen** | CSV UTF-8 & Generator PDF PHP 8.5 *(Dompdf / mPDF)* | Pembangkitan laporan, master data, dan dokumen operasional (SPBB, IR, DO) |
| **Pengujian** | PHPUnit `^10.5.16`, FakerPHP `^1.9`, vfsStream `^1.6` | Unit test, database/integration test, dan laporan coverage |
| **Dependency Manager** | Composer `2.x` | Manajemen paket PHP & autoloading PSR-4 |

---

## Kebutuhan Sistem

Pastikan lingkungan lokal atau server memenuhi prasyarat berikut sebelum menjalankan proyek:

1. **PHP `8.5.x`** (atau minimal `8.2` sesuai `composer.json`) dengan ekstensi aktif:
   - `intl`
   - `mbstring`
   - `pgsql` dan `pdo_pgsql` (driver PostgreSQL)
   - `json`
   - `curl`
   - `openssl`
   - `gd` / `dom` / `xml` (dibutuhkan untuk pembangkitan PDF & PHPUnit)
2. **Composer `2.x`** untuk instalasi dependensi PHP.
3. **PostgreSQL `18.x`** lengkap dengan utilitas CLI (`psql`, `pg_dump`, `pg_restore`).
4. **Layanan SMTP** untuk pengujian MFA Email OTP di lokal (disarankan menggunakan **Mailpit** atau **Mailtrap** agar email OTP mudah diperiksa).
5. **Web Server**: Apache (dengan `mod_rewrite` aktif) atau Nginx, atau menggunakan server bawaan development `php spark serve`.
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

Generate *encryption key* aplikasi:

```bash
php spark key:generate
```

Sesuaikan konfigurasi di dalam berkas `.env` (khususnya `app.baseURL`, koneksi **PostgreSQL**, database testing, dan **SMTP**):

```ini
CI_ENVIRONMENT = development

app.baseURL = 'http://localhost:8080/'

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

# Konfigurasi SMTP untuk MFA Email OTP
email.fromEmail = no-reply@jatimfood.local
email.fromName  = 'SCM PT Jatim Food Nusantara'
email.protocol  = smtp
email.SMTPHost  = 127.0.0.1
email.SMTPPort  = 1025
email.SMTPUser  =
email.SMTPPass  =
email.SMTPCrypto =
```

> **Peringatan Keamanan:** Berkas `.env` sudah masuk dalam `.gitignore`. Jangan pernah meng-*commit* `.env` atau kredensial asli ke repositori Git.

### 5. Jalankan Migrasi & Seeder Database

```bash
php spark migrate --all
php spark db:seed InitialSystemSeeder
```

> **Catatan Status Repositori:** Saat ini direktori `app/Database/Migrations` dan `app/Database/Seeds` masih berisi struktur *starter* CodeIgniter 4. Skema 46 tabel beserta *seeder* data awal sedang diimplementasikan bertahap per modul (`Core`, `D1`–`D4`) sesuai dokumen SRS.

### 6. Jalankan Aplikasi

Jalankan server development bawaan CodeIgniter 4:

```bash
php spark serve
```

Lalu buka `http://localhost:8080` pada peramban.

> **Penting untuk Apache / Nginx:** Arahkan `DocumentRoot` / `root` web server ke folder `public/` (bukan root proyek) agar `app/`, `.env`, dan `writable/` tidak terekspos ke publik.

---

## Akun Awal

Sesuai SRS Tabel 2.2, sistem memiliki **9 aktor internal tetap** untuk penggunaan *development/dummy* yang disiapkan melalui *seeder* pada modul `Core`:

| ID Aktor | Peran | Domain Utama | Username *(Konvensi Seeder)* | Email Development *(MFA OTP)* |
| :--- | :--- | :--- | :--- | :--- |
| `A-01` | **Admin Master Data** | D1, D2, D3 | `admin.master` | `admin.master@jatimfood.local` |
| `A-02` | **Sales Staff** | D1 | `sales.staff` | `sales.staff@jatimfood.local` |
| `A-03` | **Manager SO** | D1 | `manager.so` | `manager.so@jatimfood.local` |
| `A-04` | **PPIC Manager** | D3 | `ppic.manager` | `ppic.manager@jatimfood.local` |
| `A-05` | **Production Staff** | D3 | `production.staff` | `production.staff@jatimfood.local` |
| `A-06` | **Warehouse Staff** | D2 | `warehouse.staff` | `warehouse.staff@jatimfood.local` |
| `A-07` | **QC Inspector** | D4 | `qc.inspector` | `qc.inspector@jatimfood.local` |
| `A-08` | **Logistics Staff** | D4 | `logistics.staff` | `logistics.staff@jatimfood.local` |
| `A-09` | **Manajemen / Pimpinan** | D1 | `manajemen` | `manajemen@jatimfood.local` |

> **Catatan Autentikasi & Keamanan:**
> - Seeder akun awal disediakan bersama implementasi modul `Core Auth` (kata sandi disimpan dalam bentuk hash `bcrypt`/`argon2id`, tidak disimpan *hardcoded* untuk lingkungan produksi).
> - Seluruh akun **wajib** melewati verifikasi **MFA Email OTP** setelah memasukkan *username* dan kata sandi (tanpa *bypass* MFA). Gunakan layanan SMTP lokal seperti Mailpit (`http://localhost:8025`) untuk membaca kode OTP atau gunakan *recovery code* sekali pakai yang digenerate saat seeding.

---

## Hak Akses per Peran

Pemeriksaan hak akses (RBAC) dan izin format ekspor dijalankan secara ketat di **sisi server** pada setiap *endpoint* dan aksi transaksi (mengacu pada Tabel 2.3 dan Tabel 2.4 SRS):

| Peran | Domain Utama | Hak Akses Fungsional Utama | Hak Ekspor & Format yang Diizinkan |
| :--- | :--- | :--- | :--- |
| **Admin Master Data** | D1, D2, D3 | CRUD Master User & Level, Customer & Item FG, Warehouse & Location, Skema Diskon & Harga Reject, Master BOM & Preset Overhead *(tanpa akses transaksi)* | Semua Master Data *(tanpa kolom rahasia)* → **CSV** |
| **Sales Staff** | D1 | Buat/ubah SO Reguler & `SO-REJ`, ajukan Retur (≤ 24 jam), lihat Laporan Penjualan & Status SO *(tanpa Laporan Laba Rugi)* | Laporan Penjualan, Status SO, Daftar SO, Customer & Item FG → **PDF, CSV** |
| **Manager SO** | D1 | *Approve* / *Return for Revision* SO & Zona Peringatan, ACC Retur *Verified Defect*, kelola Skema Diskon & Harga Reject, lihat semua Laporan Penjualan, Laba Rugi, Produksi & Log | Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Master Log, Daftar SO, Customer/FG, Skema Diskon → **PDF, CSV** |
| **PPIC Manager** | D3 | Kelola Master BOM & Preset Overhead, kelola PRO, pantau WO, Kartu Stok & Umur Stok, lihat Laporan Produksi & HPP | Laporan Produksi & HPP, Kartu Stok & Dashboard Gudang, Master BOM & Overhead, Warehouse/Location → **PDF, CSV** |
| **Production Staff** | D3 | Buat PRO, rilis & eksekusi WO (`L1`–`L3`), ajukan Request SPBB Lanjutan, input PRO Result & HPP *(Master BOM & Overhead bersifat read-only)* | Laporan Produksi & HPP, Kartu Stok *(baca)*, Master BOM *(baca)* → **PDF, CSV** |
| **Warehouse Staff** | D2 | Receiving RM (Batch/Lot & Expiry), proses SPBB FEFO (Awal, Lanjutan, WO-QC), posting IR Receipt & Return Receipt, Barang Keluar DO, monitor Umur Stok & Kartu Stok | Kartu Stok, Saldo, Near-Expiry/Expired, Warehouse/Location → **PDF, CSV**; Dokumen SPBB → **PDF** |
| **QC Inspector** | D4 | Input kebutuhan `WO-QC`, buat Inspection Report (3 parameter), selesaikan Hold & disposisi Reject, verifikasi IR retur & buat IR Fisik Retur | Daftar IR & Dashboard Status QC → **PDF, CSV**; Dokumen IR per transaksi → **PDF** |
| **Logistics Staff** | D4 | Terbitkan DO (Reguler, `DO-REJ`, DO Pengganti), konfirmasi DO *Diterima* (`received_at`) | Dokumen DO / Surat Jalan → **PDF** |
| **Manajemen / Pimpinan** | D1 | Akses *read-only* Laporan Penjualan, Status SO, Laba Rugi, Laporan Produksi & HPP, serta Master Log Activity | Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Master Log Activity → **PDF, CSV** |

> **Aturan Penting RBAC:**
> - **Customer** adalah pihak eksternal dan tidak memiliki akun sistem.
> - Data transaksi dan Master Log Activity tidak dapat dihapus (*no hard delete*); master data yang sudah dipakai transaksi hanya dapat dinonaktifkan.
> - Permintaan ekspor di luar cakupan peran atau format yang diizinkan (misalnya Sales Staff mengekspor Laporan Laba Rugi, atau Logistics Staff meminta CSV untuk dokumen DO) otomatis ditolak server (`HTTP 403`) dan dicatat ke `master_log_activities`.

---

## Aturan Bisnis Penting

Ringkasan aturan bisnis inti (*Business Rules*) yang wajib ditegakkan di sisi server:

1. **Make-to-Order (MTO) & SO Final (`BR-02`, `BR-07`, `BR-09`)**
   - Produksi (`PRO`) hanya dapat dibuat dari SO Reguler berstatus `Approved` atau `Partially Delivered`.
   - SO yang sudah `Approved` bersifat final dan **tidak memiliki fitur Cancel / Partial Cancel**. Manager SO hanya dapat menyetujui (*Approve*) atau mengembalikan ke *Draft* (*Returned for Revision*) dengan catatan revisi wajib.
   - `SO-REJ` (penjualan barang Reject) melewati modul produksi (tidak memicu PRO/WO) dan langsung diproses ke `DO-REJ`.

2. **Harga Jual Normal Otomatis & Pengaman HPP 3 Zona (`BR-15a`, `BR-15c`, `BR-16`)**
   - Harga Jual Normal FG Reguler dihitung otomatis di server:
     $$\text{Harga Jual Normal} = \text{Estimasi HPP per Unit (API D3)} \times (1 + \text{Margin Jual Standar})$$
   - Batas bawah aman dihitung dari *Margin Minimum* ($\le$ *Margin Jual Standar*):
     $$\text{Floor Price} = \text{HPP per Unit} \times (1 + \text{Margin Minimum})$$
   - Validasi **3 Zona**:
     - **Zona Aman** ($\text{Harga Netto} \ge \text{Floor Price}$): lolos otomatis.
     - **Zona Peringatan** ($\text{HPP} \le \text{Harga Netto} < \text{Floor Price}$): ditahan berstatus `Pending Approval` untuk keputusan Manager SO.
     - **Zona Bahaya** ($\text{Harga Netto} < \text{HPP}$): dikenakan **Auto-Cap** (diskon dipangkas otomatis ke batas maksimal aman) atau **Hard Block** (transaksi ditolak).

3. **FEFO, Monitoring Umur Stok & SPBB Bertahap (`BR-17`, `BR-18d`, `BR-S01`–`BR-S03`)**
   - Bahan baku (`WH-RM`) diklasifikasikan otomatis: **Aktif**, **Near-Expiry** (sisa umur $\le$ 14 hari), dan **Expired**. Batch *Expired* diblokir dan tidak dapat dikeluarkan untuk produksi.
   - Pengeluaran RM dari `WH-RM` ke `WH-PROD` mengikuti prinsip **FEFO** (*First Expired, First Out*) dengan dukungan *split batch*.
   - SPBB diterbitkan **bertahap** per level WO yang berstatus *Released*, bukan ditarik sekaligus di awal. Kekurangan bahan saat eksekusi diajukan melalui **Request SPBB Lanjutan** yang wajib mengacu pada `parent_spbb_id` (SPBB Awal).

4. **Stock Ledger Tunggal, Pemisahan 4 Gudang & Transaksi Atomik (`BR-05`, `BR-S04`, `BR-S07`, `BR-S09`)**
   - `stock_ledger` (*append-only*) adalah satu-satunya sumber kebenaran saldo dan Kartu Stok.
   - Hasil QC `Accepted` masuk ke `WH-FG` dan **terkunci per `so_id`** (tidak dapat diambil oleh DO milik SO lain); `Rejected` masuk ke `WH-DEFECT`; `Hold` tetap di karantina QC tanpa mutasi gudang hingga diselesaikan.
   - Seluruh posting transaksi berjalan di dalam **DB Transaction** dengan *rollback* penuh dan *idempotency key* untuk mencegah *double-submit*.

5. **HPP Otomatis per Level & Snapshot Historis (`BR-18a`–`BR-18g`)**
   - HPP dihitung otomatis tanpa input manual dan **tidak** memasukkan biaya tenaga kerja:
     $$\text{HPP Level } n = \sum(\text{Qty BOM Level } n \times \text{Harga Standar RM}) + (\text{Preset Overhead Level } n \times \text{Qty Target})$$
     $$\text{HPP Total PRO} = \sum_{n=1}^{3} \text{HPP Level } n + \text{Material SPBB Lanjutan}$$
   - Takaran BOM, harga standar RM, tarif Preset Overhead, dan nominal HPP disalin sebagai **snapshot** pada PRO/WO agar perubahan master di masa depan tidak mengubah HPP historis.

6. **QC 3 Parameter Mutu & Disposisi Reject (`BR-12`, `BR-S05`, `BR-S06`)**
   - Satu *PRO Result* hanya boleh memiliki satu *Inspection Report (IR)* aktif.
   - Qty `Accepted` hanya sah jika ketiga parameter terpenuhi: **Seal Integrity** = `LULUS`, **Net Weight** $\ge 100\text{ gram}$, dan **Visual & Kerenyahan** baik.
   - Total $\text{Accepted} + \text{Hold} + \text{Rejected}$ wajib sama dengan Qty *PRO Result*. Barang *Rejected* baru sah dijual melalui `SO-REJ`/`DO-REJ` setelah QC menetapkan disposisi `DIJUAL_KEMBALI`.

7. **Retur Penjualan ≤ 24 Jam & DO Pengganti Gratis (`BR-22a`–`BR-22d`)**
   - Klaim retur (`RET`) hanya dapat diajukan dari DO berstatus `Diterima` paling lambat **24 jam** sejak `received_at`, sesuai item & kuantitas barang yang diterima pada DO tersebut, tanpa unggah foto/video.
   - QC memverifikasi dokumen IR historis: jika barang bagus, `RET` otomatis `Cancelled`; jika *Verified Defect*, diteruskan ke ACC Manager SO lalu gudang memposting *Return Receipt* (`RR`) ke `WH-DEFECT`.
   - Penggantian dilakukan melalui **PRO Tambahan** (wajib IR baru) dan **DO Pengganti** (`is_billable = false`, `ref: return_id`) tanpa tagihan baru, dengan tetap mempertahankan diskon progresif awal.

8. **Laba Rugi, Audit Trail & Keamanan Ekspor (`BR-S10`–`BR-S13*`)**
   - $\text{Net Sales} = \text{Penjualan Kotor} - \text{Retur} - \text{Diskon} + \text{Penjualan Reject}$
   - $\text{Laba/Rugi Kotor} = \text{Net Sales} - \text{Total HPP Produksi (API D3)}$
   - Seluruh aktivitas transaksi dan ekspor dicatat ke `master_log_activities` (*append-only*), dan ekspor CSV menerapkan sanitasi *CSV Injection*.

---

## Struktur Proyek

Berikut struktur direktori repositori saat ini beserta pemetaan rencana modul **Modular Monolith** sesuai SRS (`NFR-ARC-02`):

```text
scm-production-management/
├── app/
│   ├── Config/                  # Konfigurasi CI4 (App, Database, Email, Filters, Routes, dll.)
│   ├── Controllers/             # Controller HTTP & REST API v1
│   ├── Database/
│   │   ├── Migrations/          # Migrasi skema PostgreSQL 18 (46 tabel)
│   │   └── Seeds/               # Seeder master awal & akun development
│   ├── Filters/                 # Middleware Auth, MFA Email OTP, RBAC & CSRF
│   ├── Helpers/                 # Helper penomoran dokumen, sanitasi CSV, format rupiah
│   ├── Libraries/               # Service export PDF/CSV, SMTP OTP, API client internal
│   ├── Models/                  # Model per domain (Core, D1, D2, D3, D4)
│   ├── Modules/                 # (Target Modular Monolith: Core, D1_Sales, D2_Warehouse, D3_Production, D4_QualityLogistics)
│   └── Views/                   # Antarmuka Bootstrap 5.3.9 & template cetak PDF
├── docs/
│   └── assets/
│       └── logo.svg             # Logo vektor proyek
├── public/                      # DocumentRoot web server (index.php, .htaccess, aset statis)
├── tests/
│   ├── _support/                # Fixture, mock, dan helper pengujian
│   ├── database/                # Pengujian integrasi database & transaksi atomik
│   ├── session/                 # Pengujian sesi & autentikasi
│   └── unit/                    # Pengujian unit business rules
├── writable/                    # Cache, logs, session, uploads, debugbar
├── composer.json                # Konfigurasi dependensi PHP & skrip test
├── env                          # Template konfigurasi environment (.env)
├── LICENSE                      # Lisensi MIT
├── phpunit.dist.xml             # Konfigurasi PHPUnit 10
└── spark                        # CLI CodeIgniter 4
```

---

## Dokumentasi

Sesuai kebutuhan dokumentasi proyek (`NFR-QA-02`), artefak perancangan dan pengujian proyek ini mengacu pada:

| Dokumen / Artefak | Cakupan | Status / Lokasi |
| :--- | :--- | :--- |
| **BRD v1.1** | Kebutuhan bisnis, aturan bisnis (`BR`), dan *acceptance criteria* (`AC`) | Dokumen acuan tim |
| **SRS (Software Requirements Specification)** | 7 Bab, 29 *Use Case*, 129 aturan validasi (`VAL-001`–`VAL-129`), matriks RBAC & ekspor | Dokumen acuan tim |
| **ERD & Data Dictionary** | Skema 46 tabel PostgreSQL 18 (`Core`, `D1`–`D4`), relasi fisik & logis, alur mutasi `stock_ledger` | Lampiran A SRS |
| **Kontrak REST API v1** | Spesifikasi *endpoint* pertukaran data antar-domain (`D1` ↔ `D2` ↔ `D3` ↔ `D4`) | Direkomendasikan di `docs/api-contract.md` |
| **Test Case & Bukti Hasil** | Skenario uji `TC-SYS-*`, `TC-D1-*`, `TC-D2-*`, `TC-D3-*`, `TC-D4-*`, `TC-BR17-*` | Lampiran B SRS & `tests/` |
| **Known Issues & Backlog Fase 2** | Daftar isu diketahui & fitur fase berikutnya (PR/PO, PPN/PPh, *invoicing*, *stock opname*, dll.) | Direkomendasikan di `docs/known-issues.md` |

---

## Pengujian

Proyek ini menggunakan **PHPUnit 10** (`phpunit.dist.xml`). Pastikan database testing (`database.tests.*`) sudah terkonfigurasi di `.env` agar terpisah dari database *development*.

```bash
# Menjalankan seluruh test suite melalui Composer
composer test

# Menjalankan PHPUnit secara langsung (Linux / macOS)
vendor/bin/phpunit

# Menjalankan PHPUnit secara langsung (Windows PowerShell / CMD)
vendor\bin\phpunit

# Menjalankan kelompok pengujian tertentu
vendor/bin/phpunit tests/unit
vendor/bin/phpunit tests/database
vendor/bin/phpunit tests/unit/HealthTest.php
```

Laporan hasil uji dan *code coverage* (jika *driver coverage* seperti Xdebug/PCOV aktif) akan dihasilkan pada direktori `build/logs/`.

### Kategori Pengujian yang Dicakup SRS (`NFR-QA-01`)
1. **Unit Test (*Business Rules*)**: Kalkulasi diskon bertingkat progresif, Validasi Pengaman HPP 3 Zona (*Auto-Cap* / *Hard Block*), perhitungan HPP per level & *snapshot*, alokasi FEFO & *split batch*, validasi batas retur 24 jam, dan validasi 3 parameter mutu QC.
2. **Integration Test (Lintas Domain & Transaksi)**: Alur REST API v1 (`D1`–`D4`), pembatalan penuh (*rollback*) saat *posting* atau API gagal, konsistensi `stock_ledger`, dan anti *double-submit* / *double-posting*.
3. **Security Test**: Verifikasi MFA Email OTP & anti-*replay*, *recovery code* sekali pakai, penolakan RBAC di sisi server (URL/API langsung), token CSRF, sanitasi *CSV Injection*, dan eksklusi kolom kredensial pada ekspor CSV.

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
| **Kode MFA Email OTP tidak masuk saat login** | Konfigurasi SMTP di `.env` salah atau layanan SMTP lokal belum berjalan | Pastikan Mailpit/Mailtrap aktif dan `email.SMTPHost`, `email.SMTPPort`, serta kredensial di `.env` sudah sesuai. |
| **Error izin tulis pada `writable/`** | Folder `writable/cache`, `logs`, `session`, atau `uploads` tidak dapat ditulis web server | Berikan izin tulis yang sesuai pada direktori `writable/` (misalnya `chmod -R 775 writable/` pada Linux). |
| **Halaman 404 atau struktur folder `app/` terekspos** | `DocumentRoot` web server mengarah ke root proyek, bukan ke `public/` | Ubah `DocumentRoot` Apache atau `root` Nginx agar menunjuk langsung ke folder `public/` dan aktifkan `mod_rewrite`. |
| **Error validasi CSRF / Cookie tidak tersimpan di lokal** | Atribut `Secure` cookie aktif saat mengakses lewat `http://localhost` | Pastikan konfigurasi `cookie.secure` pada `.env` disesuaikan untuk lingkungan development HTTP lokal, dan gunakan token CSRF di setiap form/AJAX. |
| **Ekspor CSV atau PDF ditolak server** | Jumlah baris melebihi batas aman atau peran tidak memiliki izin format tersebut | Persempit filter tanggal agar data $\le 10.000$ baris (CSV) atau $\le 1.000$ baris (PDF), dan pastikan format sesuai Tabel 2.4 Hak Akses Ekspor. |

---

## Lisensi

Proyek ini menggunakan lisensi **MIT** sebagaimana tercantum pada berkas [LICENSE](LICENSE), berbasis *CodeIgniter 4 Application Starter* untuk pengembangan prototype/MVP Sistem SCM & Production Management **PT Jatim Food Nusantara**.
