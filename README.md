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

**Sistem SCM & Production Management — PT Jatim Food Nusantara** menerjemahkan spesifikasi *Business Requirements Document (BRD) v1.1* dan *Software Requirements Specification (SRS) v11* ke dalam satu platform terpadu untuk menggantikan proses penjualan, gudang, produksi, *quality control*, dan logistik yang sebelumnya berjalan terpisah.

> **Status Pengembangan:** Proyek ini dibangun sebagai **Prototype / MVP terbatas** yang teruji dan terdokumentasi menggunakan data *development/dummy* (bukan sistem siap *go-live* produksi). Saat ini repositori berada pada fondasi awal CodeIgniter 4 (*starter*) dan dikembangkan bertahap mengikuti arsitektur modul pada SRS v11 dan ERD schema terbaru.

### Arsitektur Modular Monolith

Sistem dirancang sebagai **Modular Monolith** dengan **53 tabel PostgreSQL 18** (`12` Core, `7` D1, `14` D2, `9` D3, `11` D4). Komunikasi transaksi internal antar-domain di dalam Modular Monolith wajib menggunakan **Service Contract / Interface** dalam **1 DB Transaction** (menghindari *self-HTTP call* ke `localhost`), sedangkan **REST API v1** diekspos terdokumentasi untuk integrasi eksternal dan pengujian (mis. Postman). Penulisan langsung ke tabel transaksi domain lain dilarang.

| Kode | Modul / Domain | Kepemilikan Data Utama | Layanan Utama ke Domain Lain |
| :--- | :--- | :--- | :--- |
| **Core** *(12 Tabel)* | Core System & Shared Master | `users` (MFA Hybrid), `roles`, `permissions`, `email_otp_codes`, `document_sequences` (termasuk `QCI`), `master_log_activities`, `units`, `items` (`FG`/`RM`/`JASA`/`QC_CONSUMABLE`), `item_unit_conversions`, `customers` | Autentikasi MFA Hybrid (Email OTP & PIN 6 digit), RBAC, penomoran dokumen, Audit Log *append-only* |
| **D1** *(7 Tabel)* | Sales & Procurement | Margin jual standar, skema diskon 1 tabel (`discount_schemes` + `tiers jsonb`), harga reject, `sales_orders` & `sales_order_items` (multi-satuan jual & `*_base`), `sales_returns`, laporan | Data SO *Approved/Partially Delivered* (`qty_ordered_base`), status retur, pembaruan progres kirim |
| **D2** *(14 Tabel)* | Warehouse & Inventory | `warehouses`, `batches`, `rm_receivings`, `spbb_documents` (khusus item fisik `RM`/`QC_CONSUMABLE`), `ir_receipts`, `return_receipts`, `do_dispatch_allocations`, `stock_balances` (*row-lock* `SELECT ... FOR UPDATE`), `stock_ledger` | Cek ketersediaan stok RM aktif gabungan (`WH-PROD` + `WH-RM`), saldo gudang & kartu stok (satuan dasar) |
| **D3** *(9 Tabel)* | Production | `item_standard_costs` (`RM` & `JASA`), `bom_headers`, `bom_levels`, `bom_items` (`RM` & `JASA`), `production_orders` (HPP bersih + pengurang sisa `WH-PROD`), `work_orders` (`qc_status`), `wo_bom_snapshots`, `pro_results` | Estimasi HPP satuan dasar *real-time*, rekap HPP historis, daftar WO *Released* & status kelulusan QC WO |
| **D4** *(11 Tabel)* | Quality & Logistics | `qc_parameters`, `wo_qc_inspections` & `wo_qc_inspection_details` (QC In-Process per lini WO), `wo_qc_requirements`, `inspection_reports` (3 parameter baru + `hold_notes`), `ir_parameter_results`, `ir_hold_resolutions`, `return_inspections`, `reject_dispositions`, `delivery_orders` (multi-satuan & `*_base`) | Status kelulusan QC per lini WO (`work_orders.qc_status`), hasil IR, status & timestamp penerimaan DO (`received_at`) |

### Alur Proses Bisnis End-to-End (Make-to-Order)

```mermaid
flowchart LR
    RM["Receiving RM (WH-RM, Batch/Lot + Expiry)"] --> SO["Sales Order Multi-Satuan & Approval (Manager SO)"]
    SO -->|"SO Reguler (MTO)"| PRO["PRO & WO Berlevel (L1-L3, WO-QC)"]
    SO -->|"SO-REJ (Bypass Produksi)"| DOREJ["DO-REJ (WH-DEFECT)"]
    PRO -->|"WO Released"| SPBB["SPBB FEFO Netto (Potong Sisa WH-PROD)"]
    SPBB --> QCI["Eksekusi WO & Gatekeeper QC Lini WO (QCI)"]
    QCI -->|"Semua Lini Lulus QC"| QC["PRO Result & Final IR (3 Parameter Mutu)"]
    QC -->|"Accepted"| WHFG["IR Receipt ke WH-FG (Terkunci so_id)"]
    QC -->|"Rejected"| WHDEF["IR Receipt ke WH-DEFECT"]
    QC -->|"Hold + hold_notes"| HOLD["Karantina QC (Release / Confirm)"]
    WHFG --> DO["Delivery Order Multi-Satuan & Diterima (received_at)"]
    DOREJ --> DO
    DO -->|"Klaim <= 24 Jam"| RET["Retur, Return Receipt & PRO/DO Pengganti"]
    DO -->|"Selesai"| RPT["Laporan Penjualan, HPP, Laba Rugi & Master Log"]
    RET --> RPT
```

### Di Luar Ruang Lingkup MVP

Hal-hal berikut berada di luar cakupan MVP saat ini: modul PR/PO (*backlog* fase 2), perhitungan PPN/PPh, *invoicing* dan piutang, pembatalan SO (*Cancel / Partial Cancel*), klaim retur di atas 24 jam, *Incoming QC*, *stock opname*, penjadwalan kapasitas mesin, perhitungan biaya tenaga kerja, *scrap disposal*, pencetakan label barcode/QR fisik, serta manajemen armada/tracking kurir pihak ketiga.

---

## Fitur

### 1. Core System (Lintas Domain)
- **Autentikasi MFA Hybrid (Online Email OTP & Offline PIN Sandi 6 Digit) & RBAC**: Akun baru dibuat dengan `mfa_enabled = false`; saat login pertama pengguna wajib membuat **PIN sandi 6 digit** (`pin_hash` di-hash `bcrypt`/`argon2id`) yang otomatis mengaktifkan MFA (`mfa_enabled = true`). Login berikutnya diverifikasi dengan **Email OTP** sekali pakai berbatas waktu via SMTP saat mode online atau **PIN sandi 6 digit** saat mode offline, dilengkapi *recovery code* sekali pakai, anti-*replay*, *idle session timeout* 30 menit, *brute-force lockout* (`failed_login_count` & `locked_until` mencakup password, OTP, dan PIN), serta validasi RBAC sisi server untuk 9 peran.
- **Keamanan Aplikasi Web**: Proteksi token CSRF pada form & AJAX, *output escaping* anti-XSS, *mass assignment protection*, pencegahan *open redirect*, dan penguncian akun (*lockout*).
- **Master Satuan (`units`), Konversi Satuan Jual (`item_unit_conversions`) & Master Item Terpadu (`items`)**: Pengelolaan satuan standar (`PCS`, `PACK`, `DUS`, `KARTON`, `PALLET`, `KG`, `GRAM`, `LITER`, `KWH`, `M3`), konversi satuan jual per item FG (mis. `1 PACK = 10 PCS`, `1 DUS/KARTON = 40 PCS`, `1 PALLET = 800 PCS`), serta identitas item terpadu bertipe `FG`, `RM`, **`JASA`** (listrik, air, gas — non-inventori tanpa gudang/SPBB/Stock Ledger), dan `QC_CONSUMABLE`.
- **Penomoran Dokumen Otomatis & Unik**: Generator nomor berurutan aman konkurensi (`SELECT ... FOR UPDATE`) untuk 14 jenis dokumen (`SO`, `SO-REJ`, `RET`, `RR`, `PRO`, `WO`, `SPBB`, **`QCI`**, `IR`, `IRR`, `IRR-RCV`, `DO`, `DO-REJ`, `RCV`).
- **Master Log Activity (*Append-Only*) & Log Viewer**: Pencatatan otomatis seluruh aktivitas autentikasi (`PIN_SETUP`, `PIN_FAILED`, `LOGIN_SUCCESS`), keamanan, master data, transaksi (`RECORD_LEFTOVER`, `QC_PASS`, `QC_FAIL`), API lintas domain, dan ekspor data tanpa kemampuan ubah maupun hapus.
- **Layanan Ekspor PDF & CSV Terpusat**: Ekspor laporan, daftar master data, dan dokumen operasional (SPBB, IR, DO/surat jalan) sesuai matriks peran, lengkap dengan sanitasi *CSV Injection* (`=`, `+`, `-`, `@`, tab, CR), eksklusi seluruh kolom kredensial (`password_hash`, `pin_hash`, hash OTP, *recovery code*), serta kop & metadata cetak pada PDF.

### 2. D1 — Sales & Procurement
- **Master Customer & Item FG**: Pengelolaan data customer dan item barang jadi beserta persentase **Margin Jual Standar** (`item_selling_prices`) sebagai dasar harga jual dinamis berbasis HPP.
- **Skema Diskon Bertingkat 1 Tabel & Harga Reject**: Konfigurasi diskon dalam satu tabel (`discount_schemes` + kolom `tiers jsonb`) dengan metode **Progresif (*Graduated Tier*)** atau **All-Unit (*Flat Volume*)** yang dievaluasi terhadap kuantitas satuan dasar (`qty_ordered_base` dalam PCS), batas *Margin Minimum* (*Floor Price*), aksi Zona Bahaya (**Auto-Cap** atau **Hard Block**), serta harga khusus barang Reject per satuan dasar.
- **Sales Order Multi-Satuan (Reguler & `SO-REJ`)**: Mendukung pemesanan dalam satuan `PCS/Pack/Dus/Karton/Pallet` dengan `conversion_factor_snapshot` dan ekuivalen `qty_ordered_base`. Perhitungan otomatis Harga Jual Normal per satuan pesanan (`(Estimasi HPP dasar API D3 × conversion_factor_snapshot) × (1 + Margin Standar)`), kalkulasi diskon bertingkat di sisi server, **Validasi Pengaman HPP 3 Zona**, dan `SO-REJ` yang memvalidasi saldo `WH-DEFECT` (PCS) tanpa memicu produksi.
- **Approval SO Tanpa Pembatalan**: Persetujuan SO oleh Manager SO (*Approve* atau *Return for Revision* ke *Draft* dengan catatan revisi wajib) dan pelacakan pemenuhan (`qty_ordered`, `qty_delivered`, `qty_remaining` beserta versi `*_base`).
- **Retur Penjualan (≤ 24 Jam) & Pelaporan**: Pengajuan retur multi-satuan berbasis DO berstatus *Diterima* dalam batas 24 jam dari `received_at`, ACC retur *Verified Defect*, Laporan Penjualan, Laporan Status & Pemenuhan SO, serta Laporan Laba Rugi (khusus Manager SO & Manajemen).

### 3. D2 — Warehouse & Inventory
- **Master Warehouse & Location**: Pengelolaan 4 gudang terpisah (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) dan rak/lokasi penyimpanan.
- **Receiving Bahan Baku (RM)**: Pencatatan penerimaan bahan baku mandiri (tanpa PO) khusus item fisik bertipe `RM` (menolak item `JASA`) ke `WH-RM` dengan pembuatan nomor **Batch/Lot** unik dan `expired_date` wajib.
- **Monitoring Umur Stok & FEFO (`WH-RM` & Sisa `WH-PROD`)**: Klasifikasi otomatis batch bahan baku di `WH-RM` maupun sisa bahan baku layak pakai yang mengendap di `WH-PROD` menjadi **Aktif**, **Near-Expiry** (sisa umur ≤ 14 hari), dan **Expired** (diblokir otomatis pada Dashboard Gudang D2 maupun Halaman Produksi D3).
- **SPBB Bertahap Berprioritas FEFO & Potong Sisa `WH-PROD`**: Penerbitan SPBB khusus item fisik (`RM`/`QC_CONSUMABLE`, melewati item `JASA`) saat WO berstatus *Released* setelah otomatis memotong saldo sisa aktif `WH-PROD` secara FEFO (tanpa menerbitkan SPBB Awal jika 100% tercukupi). Mendukung SPBB Awal, SPBB Lanjutan (`parent_spbb_id`), SPBB `WO-QC`, *split batch*, serta cetak PDF satuan maupun **Rekap 1 PDF per PRO**.
- **IR Receipt, Return Receipt (`RR`) & Picking DO (`do_dispatch_allocations`)**: Posting hasil inspeksi QC (`Accepted` terkunci per `so_id` ke `WH-FG` mengikuti `priority_order` PRO konsolidasi, `Rejected` ke `WH-DEFECT`, `Hold` tetap di karantina), penerimaan barang retur defect ke `WH-DEFECT` (mencatat `source_batch_id` & `expired_date` wajib), dan pengeluaran fisik DO beserta detail *picking* batch & rak pada `do_dispatch_allocations`.
- **Stock Balances (*Row-Lock*) & Stock Ledger (*Append-Only*)**: `stock_balances` dikunci menggunakan `SELECT ... FOR UPDATE` untuk mencegah *race condition* dan saldo minus, diperbarui atomik bersama `stock_ledger` dalam satuan dasar.

### 4. D3 — Production
- **Master Harga Standar Item (`item_standard_costs`) & Master BOM Terpadu (`bom_items`)**: Pengelolaan harga/tarif standar bahan baku `RM` sekaligus komponen utilitas non-inventori `JASA` (listrik, air, gas) secara terpisah dari tabel `items`. Resep BOM per level (`L1 Penggorengan`, `L2 Pembumbuan`, `L3 Pengemasan`) menampung `RM` dan `JASA` dalam satu tabel `bom_items`, dengan kalkulasi otomatis `bom_levels.overhead_utility_rate` tanpa biaya tenaga kerja.
- **Production Order (PRO) & Work Order (WO) Berlevel**: Pembuatan PRO dalam satuan dasar (`PCS`) untuk tipe Tunggal, Konsolidasi multi-SO (*priority_order* FIFO SO & `qty_fulfilled`), dan Tambahan Retur; pemecahan menjadi `WO-L1`, `WO-L2`, `WO-L3`, dan `WO-QC` dengan kolom `qc_status` (`PENDING` | `LULUS` | `TIDAK_LULUS`).
- **Rilis Berjenjang dengan Gatekeeper QC & Sisa Bahan `WH-PROD`**: Cek stok RM aktif gabungan (`WH-PROD` + `WH-RM`) via Service Contract D2 sebelum rilis. WO berikutnya hanya boleh dirilis setelah WO sebelumnya berstatus `Completed` **DAN** `qc_status = LULUS`. Setelah WO `Completed` dan lulus QC, `qty_leftover` dicatat sehingga `PROD_CONSUME` hanya memotong `qty_consumed` secara FEFO dan menyisakan saldo aktif ber-`batch_id` & `expired_date` asli di `WH-PROD`.
- **Perhitungan HPP Bersih & Snapshot Terpadu (`wo_bom_snapshots`)**: Akumulasi HPP material `RM`, utilitas `JASA`, dan SPBB Lanjutan dikurangi pengurang sisa bahan `WH-PROD` (`total_hpp_leftover_deduction`), dikunci permanen sebagai snapshot terpadu pada `wo_bom_snapshots` & `pro_results` (HPP per unit final dibagi `qty_produced` aktual).
- **PRO Result & API HPP**: Penyerahan hasil produksi berstatus *Pending QC* ke D4 setelah seluruh WO `Completed` & `LULUS` QC, API Estimasi HPP dasar Terbaru untuk D1, API Rekap HPP untuk Laporan Laba Rugi, serta Laporan Produksi & HPP.

### 5. D4 — Quality & Logistics
- **Master Parameter QC (`qc_parameters`)**: Pengelolaan parameter mutu per tahap (`WO_L1`, `WO_L2`, `WO_L3`, `WO_QC`, `FINAL_IR`) dengan dukungan tipe uji `BOOLEAN_STATUS`, `NUMERIC_MIN`, `NUMERIC_MAX`, dan `NUMERIC_RANGE` (10 parameter lini WO + 3 parameter akhir).
- **Inspeksi QC In-Process Wajib per Lini WO (`QCI-YYYYMM-XXXX`)**: Pemeriksaan mutu wajib pada `L1`, `L2`, `L3`, dan `WO-QC` (`wo_qc_inspections` & `wo_qc_inspection_details`). Jika $\ge 1$ parameter wajib gagal, `result_status` otomatis `TIDAK_LULUS` dan menahan proses hingga inspeksi ulang (`check_sequence + 1`) lulus.
- **Kebutuhan Inspeksi (`WO-QC`) & Inspection Report (IR) Akhir**: Penginputan *consumable* uji mutu saat PRO *Draft*, serta pemeriksaan IR akhir dengan 3 parameter baku (`ir_parameter_results`): **(1) Kerapatan Segel** (`LULUS`/`BOCOR`), **(2) Berat per Pak** ($\ge 100,00\text{ gram}$: `MEMENUHI_STANDAR`/`DI_BAWAH_STANDAR`), dan **(3) Visual Kemasan & Integritas Gas** (`OK`/`TIDAK_OK`), dengan pembagian `Accepted + Hold + Rejected = Qty PRO Result` serta kewajiban mengisi **`hold_notes`** bila `qty_hold > 0`.
- **Penyelesaian Hold, Disposisi Reject & IR Retur**: Aksi *Release* / *Confirm* stok karantina Hold, penetapan disposisi **Dijual Kembali** (`SIAP_JUAL_REJECT`) pada stok `WH-DEFECT`, verifikasi IR historis klaim retur, serta IR Fisik Retur dengan 3 parameter baku.
- **Delivery Order (DO) Multi-Satuan & Konfirmasi Diterima**: Penerbitan **DO Reguler**, **DO-REJ**, dan **DO Pengganti** (`is_billable = false`, `ref: return_id`) yang mencetak satuan pesanan customer (`unit_id`) dan membawa ekuivalen `qty_delivered_base` (PCS) untuk *picking* D2, pencatatan `received_at` saat status berubah menjadi *Diterima*, serta ekspor PDF Surat Jalan.

---

## Teknologi

| Komponen | Teknologi / Versi | Keterangan |
| :--- | :--- | :--- |
| **Bahasa Pemrograman** | PHP `8.5.x` *(minimal `8.2` di `composer.json`)* | Ekstensi wajib: `intl`, `mbstring`, `pgsql`, `pdo_pgsql`, `json`, `curl`, `openssl` |
| **Framework Backend** | CodeIgniter `4` (`codeigniter4/framework: ^4.7`) | Modular Monolith dengan **Service Contract internal (1 DB Transaction)** & REST API v1 |
| **Basis Data** | PostgreSQL `18` | **53 tabel** terintegrasi, tipe `numeric` presisi, `jsonb` (termasuk `discount_schemes.tiers`), *row-locking* `SELECT ... FOR UPDATE`, transaksi atomik |
| **Antarmuka Pengguna** | Bootstrap `5.3.9` + JavaScript | Antarmuka web responsif & AJAX datagrid |
| **Autentikasi & Email** | MFA Hybrid (SMTP Email OTP & PIN 6 Digit) | Distribusi OTP via SMTP saat mode online & verifikasi `pin_hash` saat mode offline |
| **Ekspor Dokumen** | CSV UTF-8 & Generator PDF PHP 8.5 *(Dompdf / mPDF)* | Pembangkitan laporan, master data, dan dokumen operasional (SPBB satuan/rekap, IR, DO) |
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
4. **Layanan SMTP** untuk mode online MFA Email OTP di lokal (disarankan menggunakan **Mailpit** atau **Mailtrap** agar email OTP mudah diperiksa; untuk mode offline setelah *onboarding* login pertama, sistem memverifikasi menggunakan PIN sandi 6 digit).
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

Sesuaikan konfigurasi di dalam berkas `.env` (khususnya `app.baseURL`, koneksi **PostgreSQL**, database testing, dan **SMTP** untuk MFA Email OTP mode online):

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

# Konfigurasi SMTP untuk MFA Email OTP (Mode Online)
email.fromEmail = no-reply@jfn.co.id
email.fromName  = 'SCM PT Jatim Food Nusantara'
email.protocol  = smtp
email.SMTPHost  = 127.0.0.1
email.SMTPPort  = 1025
email.SMTPUser  =
email.SMTPPass  =
email.SMTPCrypto =
```

> **Peringatan Keamanan:** Berkas `.env` sudah masuk dalam `.gitignore`. Jangan pernah meng-*commit* `.env` atau kredensial asli ke repositori Git. Untuk pengujian tanpa SMTP (*mode offline*), akun yang sudah melewati *onboarding* login pertama dan membuat PIN sandi 6 digit tetap dapat masuk menggunakan PIN tersebut.

### 5. Jalankan Migrasi & Seeder Database

```bash
php spark migrate --all
php spark db:seed InitialSystemSeeder
```

> **Catatan Status Repositori:** Saat ini direktori `app/Database/Migrations` dan `app/Database/Seeds` masih berisi struktur *starter* CodeIgniter 4. Skema **53 tabel** beserta *seeder* data awal sedang diimplementasikan bertahap per modul (`Core`, `D1`–`D4`) sesuai dokumen SRS v11 dan ERD schema terbaru.

### 6. Jalankan Aplikasi

Jalankan server development bawaan CodeIgniter 4:

```bash
php spark serve
```

Lalu buka `http://localhost:8080` pada peramban.

> **Penting untuk Apache / Nginx:** Arahkan `DocumentRoot` / `root` web server ke folder `public/` (bukan root proyek) agar `app/`, `.env`, dan `writable/` tidak terekspos ke publik.

---

## Akun Awal

Sesuai SRS Tabel 2.2 dan data awal `ERD_Schema_v8.txt`, sistem memiliki **9 aktor internal tetap** untuk penggunaan *development/dummy* yang disiapkan melalui *seeder* pada modul `Core`:

| ID Aktor | Peran | Domain Utama | Username *(Konvensi Seeder)* | Email Development *(MFA OTP)* | Status Awal MFA |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `A-01` | **Admin Master Data** | D1, D2, D3, D4 | `admin_jfn` | `admin@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-02` | **Sales Staff** | D1 | `sales_jfn` | `sales@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-02` | **Sales Staff *(Uji Onboarding)*** | D1 | `sales_baru` | `nadia.sales@jfn.co.id` | Belum onboarding (`mfa_enabled = false`) |
| `A-03` | **Manager SO** | D1 | `mgr_so` | `managerso@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-04` | **PPIC Manager** | D3 | `ppic_jfn` | `ppic@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-05` | **Production Staff** | D3 | `prod_jfn` | `prod@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-06` | **Warehouse Staff** | D2 | `wh_jfn` | `warehouse@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-07` | **QC Inspector** | D4 | `qc_jfn` | `qc@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-08` | **Logistics Staff** | D4 | `log_jfn` | `logistics@jfn.co.id` | Aktif (`mfa_enabled = true`) |
| `A-09` | **Manajemen / Pimpinan** | D1 | `mgmt_jfn` | `manajemen@jfn.co.id` | Aktif (`mfa_enabled = true`) |

> **Catatan Autentikasi & Keamanan (MFA Hybrid):**
> - Seeder akun awal disediakan bersama implementasi modul `Core Auth` (kata sandi dan PIN disimpan dalam bentuk hash `bcrypt`/`argon2id`, tidak disimpan *hardcoded* untuk lingkungan produksi).
> - **Alur Onboarding Akun Baru (`mfa_enabled = false`, mis. `sales_baru`)**: pada login pertama kali tanpa OTP, pengguna wajib mengatur **PIN sandi 6 digit** (`pin_hash`) sebelum masuk dashboard; setelah tersimpan, `mfa_enabled` otomatis menjadi `true`.
> - **Login Berikutnya (`mfa_enabled = true`)**: menggunakan **Email OTP** via SMTP/Mailpit (`http://localhost:8025`) saat mode online atau **PIN sandi 6 digit** saat mode offline, ditambah *recovery code* sekali pakai serta *lockout* sementara apabila terjadi kegagalan berulang pada password, OTP, maupun PIN.

---

## Hak Akses per Peran

Pemeriksaan hak akses (RBAC) dan izin format ekspor dijalankan secara ketat di **sisi server** pada setiap *endpoint* dan aksi transaksi (mengacu pada Tabel 2.2, Tabel 2.3, dan Tabel 2.4 SRS v11):

| Peran | Domain Utama | Hak Akses Fungsional Utama | Hak Ekspor & Format yang Diizinkan |
| :--- | :--- | :--- | :--- |
| **Admin Master Data** | D1, D2, D3, D4 | CRUD Master User & Level, Master Satuan (`units`) & Konversi Satuan Jual, Customer & Master Item Terpadu (`FG`/`RM`/`JASA`/`QC`), Warehouse & Location, Skema Diskon & Harga Reject, Master Harga Standar Item `RM` & `JASA` (`UC-30`), Master Parameter QC (`UC-31`), serta baca Master Log Activity (`UC-28`) *(tanpa akses transaksi)* | Semua Master Data termasuk Satuan, Harga Standar & Parameter QC *(tanpa kolom rahasia)* → **CSV** |
| **Sales Staff** | D1 | Buat/ubah SO Reguler & `SO-REJ` (multi-satuan), ajukan Retur (≤ 24 jam), lihat Laporan Penjualan & Status SO *(tanpa Laporan Laba Rugi)* | Laporan Penjualan, Status SO, Daftar SO, Customer & Item FG → **PDF, CSV** |
| **Manager SO** | D1 | *Approve* / *Return for Revision* SO & Zona Peringatan, ACC Retur *Verified Defect*, kelola Skema Diskon & Harga Reject, lihat semua Laporan Penjualan, Laba Rugi, Produksi & Log | Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Master Log, Daftar SO, Customer/FG, Skema Diskon → **PDF, CSV** |
| **PPIC Manager** | D3 | Kelola Master BOM (`RM` & `JASA`, `UC-06`) dan Master Harga Standar Item `RM` & `JASA` (`UC-30`), hanya lihat dan pantau PRO, WO, status QC lini WO & Master Parameter QC *(baca)*, Kartu Stok & Umur Stok, lihat Laporan Produksi & HPP | Laporan Produksi & HPP, Kartu Stok & Dashboard Gudang, Master BOM, Master Harga Standar Item `RM` & `JASA`, Warehouse/Location → **PDF, CSV** |
| **Production Staff** | D3 | Buat PRO, rilis & eksekusi WO (`L1`–`L3`) + catat sisa bahan `WH-PROD`, ajukan Request SPBB Lanjutan, input PRO Result & HPP *(Master BOM, Harga Standar Item & status QC lini WO bersifat read-only)* | Laporan Produksi & HPP, Kartu Stok *(baca)*, Master BOM *(baca)* → **PDF, CSV** |
| **Warehouse Staff** | D2 | Receiving RM (Batch/Lot & Expiry), proses SPBB FEFO (Awal, Lanjutan, WO-QC), posting IR Receipt & Return Receipt, Barang Keluar DO (`do_dispatch_allocations`), monitor Umur Stok (`WH-RM` & sisa `WH-PROD`) & Kartu Stok | Kartu Stok, Saldo, Near-Expiry/Expired, Warehouse/Location → **PDF, CSV**; Dokumen SPBB *(satuan maupun Rekap 1 PDF per PRO)* → **PDF** |
| **QC Inspector** | D4 | Kelola Master Parameter QC (`UC-31`, `CRU`), lakukan Inspeksi QC In-Process per lini WO (`UC-32`, `CR`), input kebutuhan `WO-QC`, buat Inspection Report akhir (3 parameter), selesaikan Hold & disposisi Reject, verifikasi IR retur & buat IR Fisik Retur | Master Parameter QC, Riwayat Inspeksi QC Lini WO, Daftar IR & Dashboard Status QC → **PDF, CSV**; Dokumen IR per transaksi → **PDF** |
| **Logistics Staff** | D4 | Terbitkan DO multi-satuan (Reguler, `DO-REJ`, DO Pengganti), konfirmasi DO *Diterima* (`received_at`) | Dokumen DO / Surat Jalan → **PDF** |
| **Manajemen / Pimpinan** | D1 | Akses *read-only* Laporan Penjualan, Status SO, Laba Rugi, Laporan Produksi & HPP, serta Master Log Activity | Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Master Log Activity → **PDF, CSV** |

> **Aturan Penting RBAC:**
> - **Customer** adalah pihak eksternal dan tidak memiliki akun sistem.
> - Data transaksi dan Master Log Activity tidak dapat dihapus (*no hard delete*); master data yang sudah dipakai transaksi hanya dapat dinonaktifkan.
> - Permintaan ekspor di luar cakupan peran atau format yang diizinkan (misalnya Sales Staff mengekspor Laporan Laba Rugi, atau Logistics Staff meminta CSV untuk dokumen DO) otomatis ditolak server (`HTTP 403`) dan dicatat ke `master_log_activities`.

---

## Aturan Bisnis Penting

Ringkasan aturan bisnis inti (*Business Rules*) yang wajib ditegakkan di sisi server:

1. **Make-to-Order (MTO) & SO Final (`BR-02`, `BR-07`, `BR-09`)**
   - Produksi (`PRO`) hanya dapat dibuat dari SO Reguler berstatus `Approved` atau `Partially Delivered` (mengacu `qty_ordered_base` dalam PCS).
   - SO yang sudah `Approved` bersifat final dan **tidak memiliki fitur Cancel / Partial Cancel**. Manager SO hanya dapat menyetujui (*Approve*) atau mengembalikan ke *Draft* (*Returned for Revision*) dengan catatan revisi wajib.
   - `SO-REJ` (penjualan barang Reject) melewati modul produksi (tidak memicu PRO/WO) dan langsung diproses ke `DO-REJ`.

2. **Harga Jual Normal Multi-Satuan & Pengaman HPP 3 Zona (`BR-15a`, `BR-15c`, `BR-16`)**
   - Harga Jual Normal FG Reguler per satuan pesanan (`unit_id`) dihitung otomatis di server:
     $$\text{Harga Jual Normal} = \left(\text{Estimasi HPP dasar (API D3)} \times \text{conversion\_factor\_snapshot}\right) \times (1 + \text{Margin Jual Standar})$$
   - Rentang tier diskon pada `discount_schemes.tiers` (`jsonb`) selalu dievaluasi terhadap kuantitas satuan dasar (`qty_ordered_base` dalam PCS) agar adil lintas Pack/Dus/Karton/Pallet.
   - Batas bawah aman dihitung dari *Margin Minimum* ($\le$ *Margin Jual Standar*):
     $$\text{Floor Price} = \text{Estimasi HPP per Satuan Pesanan} \times (1 + \text{Margin Minimum})$$
   - Validasi **3 Zona**:
     - **Zona Aman** ($\text{Harga Netto} \ge \text{Floor Price}$): lolos otomatis.
     - **Zona Peringatan** ($\text{HPP} \le \text{Harga Netto} < \text{Floor Price}$): ditahan berstatus `Pending Approval` untuk keputusan Manager SO.
     - **Zona Bahaya** ($\text{Harga Netto} < \text{HPP}$): dikenakan **Auto-Cap** (diskon dipangkas otomatis ke batas maksimal aman) atau **Hard Block** (transaksi ditolak).

3. **FEFO, Monitoring Umur Stok (`WH-RM` & `WH-PROD`) & SPBB Netto (`BR-17`, `BR-18d`, `BR-S01`–`BR-S03`)**
   - Bahan baku di `WH-RM` maupun sisa bahan baku layak pakai di `WH-PROD` diklasifikasikan otomatis: **Aktif**, **Near-Expiry** (sisa umur $\le$ 14 hari), dan **Expired**. Batch *Expired* diblokir otomatis di Dashboard Gudang (D2) maupun Halaman Produksi (D3).
   - Pengeluaran RM mengikuti prinsip **FEFO** (*First Expired, First Out*) dengan dukungan *split batch*. Saat WO dirilis, sistem memotong kebutuhan dengan saldo sisa aktif `WH-PROD` secara FEFO terlebih dahulu dan hanya memicu SPBB Awal ke D2 untuk **selisih netto** (tanpa SPBB jika 100% tercukupi). Komponen bertipe `JASA` tidak pernah memicu SPBB.
   - Kekurangan bahan saat eksekusi diajukan melalui **Request SPBB Lanjutan** yang wajib mengacu pada `parent_spbb_id` (SPBB Awal).

4. **Stock Balances (*Row-Lock*), Stock Ledger & Transaksi Atomik (`BR-05`, `BR-S04`, `BR-S07`, `BR-S09`)**
   - `stock_ledger` (*append-only*) dan `stock_balances` (dikunci via `SELECT ... FOR UPDATE` dengan `qty_on_hand >= 0`) adalah acuan tunggal saldo dan Kartu Stok dalam satuan dasar (`PCS`/`KG`).
   - Hasil QC `Accepted` masuk ke `WH-FG` dan **terkunci per `so_id`** (pada PRO konsolidasi dialokasikan mengikuti `priority_order` FIFO SO); `Rejected` masuk ke `WH-DEFECT`; `Hold` tetap di karantina QC tanpa mutasi gudang hingga diselesaikan.
   - *Picking* batch & rak saat Barang Keluar DO dicatat pada `do_dispatch_allocations` untuk mendukung *split batch* serta *traceability* retur. Seluruh transaksi lintas domain berjalan melalui **Service Contract dalam 1 DB Transaction** dengan *rollback* penuh dan *idempotency key*.

5. **HPP Bersih Otomatis, Sisa Bahan `WH-PROD` & Snapshot Terpadu (`BR-18a`–`BR-18g`)**
   - HPP dihitung otomatis tanpa input manual dan **tidak** memasukkan biaya tenaga kerja; utilitas listrik, air, dan gas (`item_type = JASA`) diambil dari `item_standard_costs`:
     $$\text{HPP Level } n = \sum(\text{Qty BOM RM Level } n \times \text{Harga Standar RM}) + \sum(\text{Qty BOM JASA Level } n \times \text{Tarif Standar JASA})$$
     $$\text{HPP Total Bersih PRO} = \sum_{n=1}^{3} \text{HPP Level } n + \text{Material SPBB Lanjutan} - \text{total\_hpp\_leftover\_deduction}$$
   - Setelah WO `Completed` dan lulus QC, `qty_leftover` dicatat sehingga `PROD_CONSUME` hanya memotong `qty_consumed` dan menyisakan saldo aktif di `WH-PROD`. Setelah seluruh WO `Completed` & `LULUS` QC, `PRO Result` mengunci `wo_bom_snapshots` serta menghitung HPP per unit final ($\text{Total HPP Bersih} \div \text{qty\_produced}$ aktual).

6. **Gatekeeper QC Lini WO, QC Akhir 3 Parameter & Disposisi Reject (`BR-12`, `BR-S05`, `BR-S06`)**
   - Setiap lini WO (`L1`, `L2`, `L3`, `WO-QC`) wajib lulus pemeriksaan **QC In-Process (`QCI-YYYYMM-XXXX`)** berdasarkan 10 parameter pada `qc_parameters` (`work_orders.qc_status = LULUS`) sebelum lanjut ke WO berikutnya maupun `PRO Result`.
   - Satu *PRO Result* hanya boleh memiliki satu *Inspection Report (IR)* akhir aktif (`ir_parameter_results`). Qty `Accepted` hanya sah jika ketiga parameter baku terpenuhi: **Kerapatan Segel** = `LULUS`, **Berat per Pak** $\ge 100,00\text{ gram}$ (`MEMENUHI_STANDAR`), dan **Visual Kemasan & Integritas Gas** = `OK`.
   - Total $\text{Accepted} + \text{Hold} + \text{Rejected}$ wajib sama dengan Qty *PRO Result*; jika `qty_hold > 0`, kolom **`hold_notes`** wajib diisi. Barang *Rejected* baru sah dijual melalui `SO-REJ`/`DO-REJ` setelah QC menetapkan disposisi `DIJUAL_KEMBALI`.

7. **Retur Penjualan ≤ 24 Jam & DO Pengganti Gratis (`BR-22a`–`BR-22d`)**
   - Klaim retur (`RET`) hanya dapat diajukan dari DO berstatus `Diterima` paling lambat **24 jam** sejak `received_at`, sesuai item & kuantitas yang diterima pada DO tersebut, tanpa unggah foto/video.
   - QC memverifikasi dokumen IR historis: jika barang bagus, `RET` otomatis `Cancelled`; jika *Verified Defect*, diteruskan ke ACC Manager SO lalu gudang memposting *Return Receipt* (`RR`) ke `WH-DEFECT` (wajib mengisi `source_batch_id` & `expired_date`).
   - Penggantian dilakukan melalui **PRO Tambahan** (wajib IR baru) dan **DO Pengganti** (`is_billable = false`, `ref: return_id`) tanpa tagihan baru, dengan tetap mempertahankan diskon progresif awal.

8. **Laba Rugi, Audit Trail & Keamanan Ekspor (`BR-S10`–`BR-S13*`)**
   - $\text{Net Sales} = \text{Penjualan Kotor} - \text{Retur} - \text{Diskon} + \text{Penjualan Reject}$
   - $\text{Laba/Rugi Kotor} = \text{Net Sales} - \text{Total HPP Produksi (API D3)}$
   - Seluruh aktivitas transaksi, autentikasi (`PIN_SETUP`, `PIN_FAILED`), sisa bahan (`RECORD_LEFTOVER`), QC lini (`QC_PASS`, `QC_FAIL`), dan ekspor dicatat ke `master_log_activities` (*append-only*), dan ekspor CSV menerapkan sanitasi *CSV Injection* serta mengecualikan seluruh kolom rahasia (`password_hash`, `pin_hash`, hash OTP, *recovery code*).

---

## Struktur Proyek

Berikut struktur direktori repositori saat ini beserta pemetaan rencana modul **Modular Monolith** sesuai SRS v11 (`NFR-ARC-02`, `NFR-ARC-03`):

```text
scm-production-management/
├── app/
│   ├── Config/                  # Konfigurasi CI4 (App, Database, Email, Filters, Routes, dll.)
│   ├── Controllers/             # Controller HTTP & REST API v1 (eksternal / Postman)
│   ├── Database/
│   │   ├── Migrations/          # Migrasi skema PostgreSQL 18 (53 tabel: 12 Core, 7 D1, 14 D2, 9 D3, 11 D4)
│   │   └── Seeds/               # Seeder master awal, parameter QC & akun development
│   ├── Filters/                 # Middleware Auth, MFA Hybrid (OTP/PIN), RBAC & CSRF
│   ├── Helpers/                 # Helper penomoran dokumen, sanitasi CSV, format rupiah & konversi satuan
│   ├── Libraries/               # Service Contract / Interface antar-domain (1 DB Transaction), export PDF/CSV, SMTP OTP
│   ├── Models/                  # Model per domain (Core, D1, D2, D3, D4)
│   ├── Modules/                 # (Target Modular Monolith: Core, D1_Sales, D2_Warehouse, D3_Production, D4_QualityLogistics)
│   └── Views/                   # Antarmuka Bootstrap 5.3.9 & template cetak PDF
├── docs/
│   └── assets/
│       └── logo.svg             # Logo vektor proyek
├── public/                      # DocumentRoot web server (index.php, .htaccess, aset statis)
├── tests/
│   ├── _support/                # Fixture, mock, dan helper pengujian
│   ├── database/                # Pengujian integrasi database, row-lock & transaksi atomik
│   ├── session/                 # Pengujian sesi & MFA Hybrid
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
| **SRS v11 (Software Requirements Specification)** | 7 Bab, 32 *Use Case* (`UC-01`–`UC-32`), 137 aturan validasi (`VAL-001`–`VAL-137`), matriks RBAC & ekspor | Dokumen acuan tim |
| **ERD Schema & Data Dictionary** | Skema **53 tabel** PostgreSQL 18 (`12` Core, `7` D1, `14` D2, `9` D3, `11` D4), relasi fisik & logis, alur mutasi `stock_ledger` & `stock_balances` | Lampiran A SRS & `ERD_code_schema.txt` |
| **Kontrak Service & REST API v1** | Spesifikasi Service Contract internal (1 DB Transaction) & endpoint REST API v1 (`D1` ↔ `D2` ↔ `D3` ↔ `D4`) | Direkomendasikan di `docs/api-contract.md` |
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

### Kategori Pengujian yang Dicakup SRS v11 (`NFR-QA-01`)
1. **Unit Test (*Business Rules*)**: Multi-satuan jual & konversi ke satuan dasar (`*_base`), kalkulasi diskon bertingkat progresif 1 tabel, Validasi Pengaman HPP 3 Zona (*Auto-Cap* / *Hard Block*), perhitungan HPP per level (`RM` + `JASA`) & pengurang sisa `WH-PROD`, alokasi FEFO & *split batch*, validasi batas retur 24 jam, serta evaluasi parameter mutu QC lini WO & Final IR (`hold_notes` wajib saat `qty_hold > 0`).
2. **Integration Test (Lintas Domain & Transaksi)**: Alur Service Contract internal dalam 1 DB Transaction & REST API v1 (`D1`–`D4`), pembatalan penuh (*rollback*) saat *posting* atau layanan gagal, konsistensi `stock_balances` (*row-lock* `SELECT ... FOR UPDATE`) & `stock_ledger`, alokasi `do_dispatch_allocations`, serta *gatekeeper* QC lini WO (`QCI`) sebelum lanjut WO / PRO Result.
3. **Security Test**: Verifikasi MFA Hybrid (*onboarding* setup PIN 6 digit saat login pertama, Email OTP online anti-*replay*, PIN sandi 6 digit offline, *brute-force lockout*, *recovery code* sekali pakai), penolakan RBAC di sisi server (URL/API langsung), token CSRF, sanitasi *CSV Injection*, dan eksklusi kolom kredensial (`password_hash`, `pin_hash`, hash OTP, *recovery code*) pada ekspor CSV.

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
| **Kode MFA Email OTP tidak masuk saat login** | Konfigurasi SMTP di `.env` salah atau layanan SMTP lokal belum berjalan | Pastikan Mailpit/Mailtrap aktif dan konfigurasi `email.*` di `.env` sesuai. Pada mode offline / saat SMTP tidak tersedia, akun yang sudah melewati *onboarding* login pertama tetap dapat memverifikasi login menggunakan **PIN sandi 6 digit** atau *recovery code*. |
| **Error izin tulis pada `writable/`** | Folder `writable/cache`, `logs`, `session`, atau `uploads` tidak dapat ditulis web server | Berikan izin tulis yang sesuai pada direktori `writable/` (misalnya `chmod -R 775 writable/` pada Linux). |
| **Halaman 404 atau struktur folder `app/` terekspos** | `DocumentRoot` web server mengarah ke root proyek, bukan ke `public/` | Ubah `DocumentRoot` Apache atau `root` Nginx agar menunjuk langsung ke folder `public/` dan aktifkan `mod_rewrite`. |
| **Error validasi CSRF / Cookie tidak tersimpan di lokal** | Atribut `Secure` cookie aktif saat mengakses lewat `http://localhost` | Pastikan konfigurasi `cookie.secure` pada `.env` disesuaikan untuk lingkungan development HTTP lokal, dan gunakan token CSRF di setiap form/AJAX. |
| **Ekspor CSV atau PDF ditolak server** | Jumlah baris melebihi batas aman atau peran tidak memiliki izin format tersebut | Persempit filter tanggal agar data $\le 10.000$ baris (CSV) atau $\le 1.000$ baris (PDF), dan pastikan format sesuai Tabel 2.4 Hak Akses Ekspor. |

---

## Lisensi

Proyek ini menggunakan lisensi **MIT** sebagaimana tercantum pada berkas [LICENSE](LICENSE), berbasis *CodeIgniter 4 Application Starter* untuk pengembangan prototype/MVP Sistem SCM & Production Management **PT Jatim Food Nusantara**.
