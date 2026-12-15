# Kesepakatan Awal Struktur Folder & Aturan Pengembangan Aplikasi

**Proyek:** SCM Production Management — PT Jatim Food Nusantara  
**Stack:** CodeIgniter 4 (PHP 8.5, PostgreSQL 18)  
**Arsitektur:** Modular Monolith (5 Domain: `SYS`, `D1`, `D2`, `D3`, `D4`)

Dokumen ini menjadi acuan bersama seluruh tim agar penempatan file, batas antar-domain, transaksi database, dan standar kode tetap konsisten selama pengembangan.

---

## 1. Tujuan & Arsitektur Modular Monolith

Aplikasi dibagi menjadi 5 domain bisnis sesuai `SRS v11` dan `Kontrak API v3`:

| Kode | Nama Domain | Cakupan Utama |
| :--- | :--- | :--- |
| **`SYS`** | Core System | Auth/MFA, RBAC, Master Data, Audit Log (`API-01`/`02`), Document Sequence (`API-03`) |
| **`D1`** | Sales & Procurement | Sales Order, Delivery Progress, Sales Return (`API-04`..`07`) |
| **`D2`** | Warehouse & Inventory | Gudang, Batch/Lot FEFO, Receiving RM, SPBB, IR Receipt, Retur Gudang, Saldo & Kartu Stok (`API-08`..`18`) |
| **`D3`** | Production | BOM, Production Order (PRO), Work Order (WO), Alokasi SO, Hasil Produksi & HPP (`API-19`..`27`) |
| **`D4`** | Quality & Logistics | QC Parameter, WO QC, Inspection Report (IR), Delivery Order (DO) & Pengiriman (`API-28`..`33`) |

### Prinsip Batas Antar-Domain
1. **Dilarang *cross-domain direct model/table write*** — Sebuah domain tidak boleh langsung memanggil `Model` atau menulis ke tabel milik domain lain secara sembarangan.
2. **Komunikasi lintas domain wajib lewat Kontrak (`app/Contracts/`)** yang di-resolve melalui `Config\Services::<namaLayanan>()`.
3. **Jika modul pemilik belum selesai**, pemanggil menggunakan adapter sementara di `app/Services/Bridge/`. Saat modul pemilik selesai, tim cukup mengganti binding di `app/Config/Services.php` tanpa mengubah pemanggil.

---

## 2. Struktur & Kegunaan Folder Root

| Path | Kegunaan |
| :--- | :--- |
| `app/` | Seluruh kode sumber aplikasi (domain modules, contracts, models, filters, config, migrations, views). |
| `public/` | *Document root* web server (`index.php`, aset statis CSS/JS/gambar publik). |
| `tests/` | Unit test dan feature test PHPUnit (`tests/unit/`, dll.). |
| `docs/` | Dokumen referensi proyek (`ERD_code_schema`, `Kontrak_API_v3`, `SRS_v11`, aset dokumen). |
| `writable/` | Cache, log, session, debugbar, dan file upload runtime (tidak di-commit). |
| `build/` | Output cache/log build & PHPUnit (tidak di-commit). |
| `vendor/` | Dependensi Composer (CodeIgniter 4, PHPUnit, dll. — tidak di-commit). |
| `.env` | Konfigurasi environment lokal (database, `CI_ENVIRONMENT`, `APP_DEV_AUTO_AUTH`). **Dilarang di-commit.** |
| `env` | Template `.env` yang aman di-commit untuk panduan developer baru. |
| `composer.json` | Definisi dependensi PHP dan PSR-4 autoload (`App\` → `app/`, `Config\` → `app/Config/`). |
| `phpunit.dist.xml` | Konfigurasi standar runner PHPUnit. |
| `spark` | CLI CodeIgniter 4 (`php spark routes`, `php spark migrate`, dll.). |

---

## 3. Struktur & Kegunaan Folder di Dalam `app/`

### 3.1 `app/Config/`
Konfigurasi global CodeIgniter 4.
- **`Services.php`**: Pusat *Dependency Injection* (DI) seluruh kontrak lintas domain (`auditLog`, `documentSequence`, `stockMutation`, `idempotencyGuard`, layanan D1–D4, dan Bridge adapter).
- **`Filters.php`**: Pendaftaran alias filter global & per-rute (mis. `'warehouse_rbac'`).
- **`Routes.php`**: Entry point routing yang me-require file rute modular dari `app/Modules/<Domain>/Config/Routes.php`.

### 3.2 `app/Contracts/{Sys,D1,D2,D3,D4}/`
Berisi **33 interface kontrak lintas domain** sesuai `Kontrak_API_v3.docx`.
- **Aturan:** Hanya berisi `interface` + PHPDoc tipe parameter/return. **Dilarang** menaruh implementasi, query DB, atau logika bisnis di folder ini.

### 3.3 `app/Modules/<Domain>/`
Rumah utama logika bisnis per domain (contoh aktif: `app/Modules/D2/`). Struktur standar tiap modul:

```text
app/Modules/D2/
├── Config/
│   └── Routes.php              # Rute khusus domain (di-require oleh app/Config/Routes.php)
├── Controllers/
│   └── Api/                    # Thin controller API (validasi input HTTP, panggil Service, kembalikan ApiResponseTrait)
├── Exceptions/
│   └── DomainValidationException.php  # Exception terstruktur kode VAL-* & HTTP status (400/401/403/404/409/422)
├── Repositories/               # Abstraksi query/lock PostgreSQL khusus domain (memudahkan unit testing)
├── Services/                   # Core engine & implementasi kontrak bisnis domain
└── Traits/
    └── ApiResponseTrait.php    # Envelope JSON baku (Tabel C.2) tanpa membocorkan stack trace
```

- **Aturan Controller:** Controller harus tipis (*thin controller*). Semua transaksi DB, kalkulasi stok/uang, dan validasi bisnis wajib berada di `Services/`.

### 3.4 `app/Models/<Domain>/`
Berisi CI4 `Model` untuk tabel-tabel milik domain tersebut (mis. `app/Models/D2/` berisi 14 model tabel D2).
- **Wajib** mendefinisikan `$table`, `$primaryKey`, `$allowedFields` (*mass-assignment protection*), dan `$returnType = 'array'`.
- Tabel *append-only* (seperti `stock_ledger`) wajib menimpa `update()` dan `delete()` agar melempar `DomainValidationException::forbidden('VAL-003', ...)`.

### 3.5 `app/Services/Bridge/{D1,D3,D4}/`
Berisi **adapter sementara** untuk kontrak domain lain yang sudah dibutuhkan oleh modul yang sedang dikerjakan (misalnya D2 membutuhkan `API-05..07` dari D1, `API-21/23/24/25/26` dari D3, `API-29/31/32/33` dari D4).
- **Aturan:** Tetap harus menjalankan operasi dalam 1 transaksi DB yang valid (`SELECT ... FOR UPDATE`), menghormati `CHECK` constraint PostgreSQL, dan mencatat `AuditLogServiceInterface`. Begitu domain pemilik selesai, adapter Bridge dilepas dari `app/Config/Services.php`.

### 3.6 `app/Filters/`
Berisi middleware/filter HTTP CI4 untuk autentikasi & RBAC server-side (mis. `WarehouseRbacFilter.php`).
- **Aturan Dev Fallback:** Fallback sesi dev otomatis hanya boleh aktif jika `ENVIRONMENT === 'development'` **dan** `APP_DEV_AUTO_AUTH=true` di `.env`. Pada `production`/`testing`, wajib mati dan menegakkan `VAL-023` (401), `VAL-003` (403), dan `VAL-092` (403).

### 3.7 `app/Database/{Migrations,Seeds}/`
- **`Migrations/`**: Definisi skema 53 tabel PostgreSQL, constraint `CHECK`, `UNIQUE NULLS NOT DISTINCT`, index, dan trigger *append-only*. **Jangan ubah migrasi yang sudah dijalankan di tim;** buat migrasi baru jika ada perubahan skema.
- **`Seeds/`**: Seeder master data & histori transaksi untuk environment development/testing.

### 3.8 `app/Controllers/` & `app/Views/`
- **`app/Controllers/`**: Menyimpan `BaseController` dan controller lintas/global (Home, Auth, Dashboard). Controller fitur domain baru disarankan masuk ke `app/Modules/<Domain>/Controllers/`.
- **`app/Views/`**: Menyimpan template UI (`layouts/`, `auth/`, `dashboard/`, `errors/`, dll.). Jangan menaruh logika bisnis atau query DB di view.

### 3.9 Folder Pendukung Lainnya
- **`app/Helpers/`**: Fungsi helper statis murni tanpa state/DB.
- **`app/Libraries/`**: Library eksternal atau utilitas non-domain yang reusable.
- **`app/Language/`**: File pesan lokalisasi/validasi multi-bahasa.
- **`app/ThirdParty/`**: Paket pihak ketiga manual di luar Composer (hindari jika tersedia di Composer).

---

## 4. Kesepakatan Aturan Coding, Transaksi & Keamanan

1. **Strict Types:** Setiap file PHP baru wajib diawali `<?php` dan `declare(strict_types=1);`.
2. **Presisi Numerik (Tanpa Float):** Semua perhitungan kuantitas wajib memakai `bcmath` skala 4 (`bcadd`, `bcsub`, `bcmul`, `bccomp(..., 4)`), dan nilai uang/HPP memakai skala 2.
3. **Transaksi Atomik:** Seluruh proses mutasi multi-tabel dijalankan dalam **1 transaksi DB** (`transBegin()` / `transCommit()` / `transRollback()`). Gunakan `SELECT ... FOR UPDATE` untuk baris saldo/sequence yang rentan *race condition*.
4. **Satu Pintu Mutasi Stok:** Semua penambahan/pengurangan stok (`IN`/`OUT`) wajib melalui `StockMutationService` (menolak item `JASA`, menjaga `qty_on_hand >= 0`, menegakkan kunci `sales_order_id` untuk `WH-FG`, dan menulis `stock_ledger` secara atomik).
5. **Audit Trail Baku (`API-01`):** Pemanggilan `AuditLogServiceInterface::record(array $dto)` wajib mengirim 1 argumen array DTO lengkap (`event_category`, `domain_code`, `action`, `status`, `entity_type`, `entity_id`, `entity_label`, `user_id`, dll.) — **bukan** argumen posisional.
6. **Idempotency:** Endpoint mutasi/posting wajib memeriksa `Idempotency-Key` melalui `IdempotencyGuard` untuk mencegah duplikasi transaksi (`VAL-086`).
7. **Error Handling Aman:** Gunakan `DomainValidationException` dengan kode `VAL-*` dan format respons melalui `ApiResponseTrait`. **Dilarang** membocorkan stack trace, kredensial, atau pesan SQL mentah ke respons JSON.
8. **Sinkron dengan Constraint DB:** Pastikan nilai enum/status di PHP selalu cocok dengan `CHECK` constraint PostgreSQL (mis. `batches.reject_disposition` ∈ `{'NONE', 'SIAP_JUAL_REJECT'}`, `delivery_orders.status` ∈ `{'Siap Kirim', 'Kirim', 'Diterima'}`).

---

## 5. Aturan Testing & Alur Integrasi Antar Tim

### 5.1 Unit Testing (`tests/unit/`)
- Setiap service inti (terutama engine kalkulasi, mutasi stok, sequence, dan state machine) wajib memiliki unit test PHPUnit di `tests/unit/`.
- Karena environment sandbox/CI bisa berjalan tanpa koneksi DB langsung (dan tanpa ekstensi `sqlite3`), pisahkan akses DB di balik *Repository Interface* (contoh: `StockMutationRepositoryInterface`) agar unit test dapat memakai *in-memory repository double*.

### 5.2 Cara Menukar Bridge ke Modul Asli
Ketika tim D1, D3, atau D4 selesai mengimplementasikan modulnya di `app/Modules/<Domain>/Services/`:
1. Pastikan class baru mengimplementasikan interface yang sama di `app/Contracts/<Domain>/`.
2. Buka `app/Config/Services.php` dan ubah method factory terkait dari `App\Services\Bridge\...` ke `App\Modules\<Domain>\Services\...`.
3. Jalankan test integrasi/unit tanpa perlu mengubah kode pemanggil di domain lain.

### 5.3 Checklist Wajib Sebelum Commit / PR
1. `php -l` pada seluruh file PHP yang dibuat atau diubah harus lulus tanpa syntax error.
2. `php spark routes` harus berjalan bersih tanpa error dan menampilkan filter RBAC pada rute baru.
3. `php vendor/phpunit/phpunit/phpunit` pada test suite terkait harus lulus tanpa failure/error.
4. Pastikan file `.env` dan kredensial tidak ikut ter-commit (`git status`).
