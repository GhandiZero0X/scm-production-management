# Kontrak Integrasi Service Contract & REST API v1 Antar-Domain

Lampiran ini mendefinisikan secara lengkap seluruh kontrak pertukaran data lintas domain (**Core System/SYS** serta **Domain D1 sampai D4**) pada **Sistem SCM & Production PT Jatim Food Nusantara**. Seluruh **33 kontrak** di bawah ini telah diaudit dan diselaraskan penuh dengan spesifikasi kebutuhan pada **SRS v12** (32 Use Case, Tabel 2.3 Matriks Hak Akses, Tabel 2.4 Matriks Ekspor, serta Bab 6 Aturan Validasi), skema basis data **PostgreSQL 18 pada ERD v8** (55 tabel dengan rincian Core 13, D1 8, D2 14, D3 9, dan D4 11), dan implementasi Production dan PPIC terbaru sampai PR #57. Cakupan sinkronisasi meliputi Master BOM tiga level dengan status `BELUM_DEFAULT`, `ACTIVE`, dan `INACTIVE`, mode input takaran per PCS atau per batch, pemisahan takaran resep asli dan cadangan Rework, output WIP L1 dan L2 dalam KG serta FG L3 dalam PCS, rilis SPBB Awal L1 sampai L3 sekaligus termasuk keadaan stok kurang, PRO Tambahan Retur dari status `Approved` dan `Replacement In Progress`, inspeksi pemeriksaan QC tiap WO sesudah WO L3 `Completed`, stok FG dan stok defect untuk DO, serta validasi meter utilitas dan bilangan bulat PCS. Jumlah penomoran kontrak tetap 33 dan nomor API-29 dipertahankan sebagai nomor cadangan karena endpointnya tidak tersedia pada implementasi saat ini. Tidak ada endpoint baru untuk Master BOM atau laporan Sales karena perilaku tersebut memakai service dan route web yang sudah ada.


---

## C.1 Arsitektur Komunikasi Antar-Domain & Standar Global

Pembaruan perilaku 22 Desember 2026 pada kontrak yang sudah ada, tanpa endpoint baru. Export D3 dalam format CSV dan PDF hanya tersedia untuk dua laporan, yaitu Laporan Produksi dan HPP serta Laporan Pemakaian Bahan. Export dokumen operasional D3 dihapus, jadi tidak ada export operasional D3 di luar dua laporan tersebut. Nama file memuat jenis laporan, periode filter, lalu tanggal, jam, menit, dan detik waktu file dibuat dalam WIB, contoh Laporan_Produksi_Hpp_Periode_2026-12-01_sampai_2026-12-22_Dibuat_2026-12-22_09-38-30_WIB.csv dan Laporan_Pemakaian_Bahan_Baku dengan pola yang sama untuk PDF. Isi file adalah data laporan nyata sesuai filter aktif, bukan contoh atau data kosong. Laporan Produksi dan HPP memuat antara lain nomor PRO, batch, target, qty hasil L3 yang lulus QC, selisih dari target, alasan selisih, rincian HPP, total HPP, dan HPP per qty hasil. Laporan Pemakaian Bahan memuat antara lain nomor WO, nomor PRO, batch, tahap, item, takaran resep, cadangan awal, cadangan terpakai, cadangan sisa, pemakaian dari WH-PROD, sisa akhir, meter utilitas, dan qty terpakai. Kolom biaya pada Laporan Pemakaian Bahan hanya tampil bagi peran yang berhak melihat nilai keuangan, sedangkan Production Staff menerima laporan qty tanpa biaya dan tanpa HPP. Versi Master BOM yang sudah ada tidak diedit di tempat. Perubahan resep dilakukan lewat aksi Buat Versi Baru yang menyalin versi sumber menjadi versi baru berstatus BELUM_DEFAULT dan is_active false, sedangkan versi lama tetap utuh dan tetap dipakai sampai versi baru diaktifkan. Daftar Master BOM hanya menampilkan kolom Dibuat dan tidak menampilkan kolom Diperbarui, karena versi tidak berubah sesudah dibuat. PPIC memeriksa kelayakan versi L1 sampai L3 yang belum jadi Default lalu menjadikannya Default Aktif. Status internal versi itu BELUM_DEFAULT dengan label Belum Jadi Default. Data contoh atau seeder dibuat realistis dengan sedikit keadaan nyata yang mudah ditunjukkan. Master BOM tetap banyak, yaitu 22 versi Master BOM untuk beragam varian dan riwayat versi. Data transaksi produksi dibuat ringkas, yaitu 12 PRO dan 36 WO, dengan keadaan nyata seperti PRO selesai, PRO sedang berjalan di L2, PRO rework L2 memakai cadangan WH-PROD, PRO menunggu bahan, dan PRO siap PRO Result dengan selisih kecil dari target. PRO aktif yang belum sampai L3 menunjukkan tahap yang sedang berjalan dan status QC tahap itu. Jumlah ringkas ini membuat demo mudah ditelusuri tanpa mengorbankan kelengkapan Master BOM.

Sesuai kebutuhan arsitektur **Modular Monolith** (`FR-SYS-04`, `NFR-ARC-03`, dan `NFR-INT-01`), penulisan maupun pembacaan langsung ke tabel transaksi milik domain lain dilarang. Setiap kontrak pada lampiran ini diimplementasikan melalui dua lapisan yang identik secara kontrak data:

1. **Lapisan Internal Monolith (Service Contract / PHP Interface):** digunakan untuk seluruh eksekusi transaksi lintas domain di dalam aplikasi CodeIgniter 4 agar rangkaian operasi berjalan atomik dalam satu PostgreSQL DB Transaction (didukung row-level locking `SELECT ... FOR UPDATE` pada `stock_balances` dan `document_sequences`) tanpa melakukan self-HTTP call ke localhost.
2. **Lapisan Eksternal / Pengujian (REST API v1):** berupa controller tipis yang membungkus Service Contract yang sama untuk dokumentasi kontrak tim (D1 sampai D4), pengujian integrasi otomatis pada Postman, serta kesiapan konsumsi eksternal.

### Tabel C.1 Standar Global Header, Tipe Data, dan Keamanan Kontrak API v1

| Aspek Standar | Ketentuan Wajib Implementasi | Acuan SRS / ERD |
| :--- | :--- | :--- |
| **Base URL & Versi** | Seluruh endpoint eksternal menggunakan awalan `/api/v1/` dengan format pertukaran JSON UTF-8 (`Content-Type: application/json` dan `Accept: application/json`). | FR-SYS-04, NFR-ARC-03 |
| **Autentikasi, MFA & RBAC** | Wajib membawa header `Authorization: Bearer <token>` atau sesi aktif yang telah lolos login pertama (setup PIN 6 digit) dan verifikasi MFA Hybrid (Email OTP online / PIN offline). Permission peran dicek di sisi server pada setiap aksi. | FR-SYS-01, FR-SYS-02, NFR-SEC-04, NFR-SEC-07 |
| **Anti Double-Posting** | Seluruh operasi tulis (`POST`/`PATCH`) wajib menyertakan header `Idempotency-Key` (UUID v4 / kunci unik dokumen). Permintaan ulang dengan kunci sama wajib ditolak (`HTTP 409`) tanpa menggandakan stok atau dokumen. | FR-D2-13, NFR-INT-02, BR-S09 |
| **Header Pelacakan Domain** | Header `X-Request-Domain` (`SYS` \| `D1` \| `D2` \| `D3` \| `D4`) dan `X-Correlation-Id` dikirim untuk pencatatan otomatis pada `master_log_activities.payload`. | FR-SYS-03, BR-S10 |
| **Presisi Numerik & Satuan** | Seluruh nilai kuantitas (`numeric(15,4)`) dan uang (`numeric(15,2)`) dikirim sebagai string desimal presisi tetap (mis. `"9800000.00"`, `"0.2500"`) agar bebas galat floating-point. Inventori D2, produksi D3, dan QC D4 beroperasi pada satuan dasar (`PCS`/`KG`). Nilai `PCS` dan satuan hitung diskret wajib bilangan bulat. Output L1 dan L2 memakai KG desimal. `reserve_pct` memakai persen desimal 0 sampai 100. `net_weight_grams` memakai gram desimal dua angka di belakang koma. | NFR-INT-03, ERD v8 |
| **Format Tanggal & Waktu** | Tanggal memakai ISO-8601 (`YYYY-MM-DD`) dan timestamp memakai ISO-8601 berzona waktu WIB (`YYYY-MM-DDTHH:MM:SS+07:00`), selaras dengan tipe `timestamptz` PostgreSQL 18. | ERD v8, BR-22a |
| **Aturan Payload Master BOM dan Utilitas** | Master BOM tidak mempunyai endpoint lintas domain baru pada dokumen ini. Aturan inputnya dibawa pada API-19 dan API-20 sebagai aturan service dan web. `qty_input_mode` bernilai persis `pcs` atau `batch`. Mode `batch` hanya untuk L1 sampai L3 dan wajib membawa `batch_qty` berupa integer minimal 1. Qty input dibagi `batch_qty`, dibulatkan empat desimal, lalu disimpan sebagai `qty_per_unit` resep murni per 1 PCS. `qty_input_mode` dan `batch_qty` tidak disimpan sebagai kolom baru. Utilitas `JSA-LST-01` satuan KWH, `JSA-AIR-01` satuan M3, dan `JSA-GAS-01` satuan KG memakai meter kumulatif. Meter Akhir wajib lebih besar atau sama dengan Meter Awal dan pemakaian sama dengan Meter Akhir dikurangi Meter Awal. Meter awal tahap berikutnya disarankan dari meter akhir tahap sebelumnya. | FR-D3-02, FR-D3-07, FR-D3-11 |
| **Atomisitas Transaksi** | Kegagalan salah satu Service Contract di tengah transaksi wajib memicu rollback penuh tanpa meninggalkan data setengah jadi (*partial commit*). | NFR-INT-01, NFR-REL-02 |

### Tabel C.2 Konvensi Kode Status HTTP dan Penanganan Kesalahan Baku

| Kode HTTP | Kondisi Penggunaan | Contoh Kode & Pesan Kesalahan (Bab 6) |
| :--- | :--- | :--- |
| **200 OK / 201 Created** | Permintaan baca/ubah berhasil (`200`) atau sumber daya transaksi/antrean baru berhasil dibuat (`201`). | `status: "success"`, `data: {...}` |
| **400 Bad Request** | Format JSON rusak, parameter query tidak dikenal, atau rentang tanggal filter terbalik. | `VAL-091` / `VAL-116`: *"Tanggal awal filter tidak boleh lebih besar dari tanggal akhir."* |
| **401 Unauthorized** | Sesi habis (idle > 30 menit), token tidak valid, atau MFA belum diselesaikan (anti bypass). | `VAL-009`: *"Sesi berakhir karena tidak aktif. Silakan login kembali."* |
| **403 Forbidden** | Pelanggaran RBAC server-side (mis. Sales akses Laba Rugi, format ekspor di luar Tabel 2.4, atau ubah log). | `VAL-003` / `VAL-115` / `VAL-122`: *"Anda tidak memiliki hak akses untuk aksi ini."* |
| **404 Not Found** | ID dokumen, master item, batch, atau referensi lintas domain tidak ditemukan. | *"Data dokumen atau referensi yang diminta tidak ditemukan."* |
| **409 Conflict** | Double-submit (`Idempotency-Key` duplikat), dokumen sudah diposting/disetujui, atau konflik row-lock stok. | `VAL-082` / `VAL-086` / `VAL-093`: *"Dokumen IR atau RET ini sudah pernah diposting sebelumnya."* |
| **422 Unprocessable** | Pelanggaran aturan bisnis: Hard Block Zona Bahaya, batch Expired, retur > 24 jam, atau WO belum Lulus QC. | `VAL-039` / `VAL-048` / `VAL-061` / `VAL-084`: *"WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC."* |
| **500 Internal Error** | Kegagalan internal sistem/transaksi, seluruh perubahan di-rollback tanpa membocorkan stack trace/SQL. | `VAL-004`: *"Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi."* |

#### Format Envelope Respons Baku (Sukses dan Gagal - NFR-REL-01)

Respons sukses memakai bentuk berikut.

```json
{
  "status": "success",
  "message": "Operasi berhasil diproses.",
  "data": {
    "document_number": "SPBB-202612-0004",
    "status": "Draft"
  },
  "meta": {
    "timestamp": "2026-12-17T08:40:00+07:00",
    "domain": "D2"
  }
}
```

Respons gagal memakai bentuk berikut tanpa stack trace.

```json
{
  "status": "error",
  "error_code": "VAL-061",
  "message": "WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC.",
  "errors": {
    "work_order_id": ["WO-202612-0001-L1 masih berstatus qc_status = TIDAK_LULUS"]
  }
}
```

---

## C.2 Ringkasan Kontrak REST API v1 & Service Contract Antar-Domain

Tabel C.3 merangkum seluruh **33 kontrak integrasi antar-domain** yang dikelompokkan berdasarkan domain pemilik data (**3 Core System/SYS**, **4 Domain D1**, **11 Domain D2**, **9 Domain D3**, dan **6 Domain D4**). Kolom kedua menampilkan endpoint REST API v1 sekaligus nama method Service Contract internal pada CodeIgniter 4 agar tim pengembang dapat langsung memetakan implementasi layanan maupun koleksi pengujian Postman.

### Tabel C.3 Daftar Lengkap Kontrak REST API v1 & Service Contract Antar-Domain (33 Kontrak)

| Kode | Endpoint REST API v1 & Service Contract | Konsumen | Fungsi Integrasi Utama | Acuan UC |
| :--- | :--- | :--- | :--- | :--- |
| **Pemilik: Core System & Master Data Bersama (SYS)** | | | | |
| **API-01** | `POST /api/v1/logs/activities`<br>Service: `AuditLogService::record()` | D1, D2, D3, D4 | Mencatat seluruh jejak audit (`AUTH`, `SECURITY`, `MASTER`, `TRANSACTION`, `API`, `EXPORT`) secara append-only ke Master Log Activity. | UC-28, UC-29 |
| **API-02** | `GET /api/v1/logs/activities`<br>Service: `AuditLogService::search()` | D1 (Manager SO, Manajemen) | Menyediakan pencarian, filter, dan data sumber ekspor CSV/PDF Master Log Activity (Log Viewer) bagi peran berwenang. | UC-28, UC-29 |
| **API-03** | `POST /api/v1/system/document-sequences/next`<br>Service: `DocumentSequenceService::generateNext()` | D1, D2, D3, D4 | Menghasilkan nomor dokumen transaksi otomatis, berurutan per bulan (`YYYYMM`), dan bebas duplikasi paralel melalui row-level lock. | UC-07, UC-09, UC-11, UC-15..17, UC-21, UC-23, UC-24, UC-32 |
| **Pemilik: Domain D1: Sales & Procurement** | | | | |
| **API-04** | `GET /api/v1/sales-orders`<br>Service: `SalesOrderQueryService::getOpenOrders()` | D3, D4 | Menyediakan daftar dan detail SO Approved / Partially Delivered lengkap dengan Multi-Satuan Jual, sisa kuantitas dasar (`PCS`), `stock_fg`, `stock_fg_base`, `stock_defect`, dan `stock_defect_base` bagi PRO (D3) & DO (D4). | UC-11, UC-24 |
| **API-05** | `PATCH /api/v1/sales-orders/{id}/delivery-progress`<br>Service: `SalesOrderProgressService::adjustProgress()` | D2 | Memperbarui `qty_delivered` & `qty_delivered_base` serta status SO (Partially/Fully Delivered) saat Barang Keluar DO atau turun saat Return Receipt. | UC-17, UC-19 |
| **API-06** | `GET /api/v1/returns`<br>Service: `SalesReturnQueryService::listByStatus()` | D2, D3, D4 | Menyediakan daftar dan detail Retur (RET) berdasarkan status untuk antrean Verifikasi QC (D4), Return Receipt (D2), PRO Tambahan (D3), & DO Pengganti (D4). D3 menerima status `Approved` dan `Replacement In Progress` selama masih ada sisa qty retur yang belum dialokasikan ke PRO. | UC-11, UC-17, UC-23, UC-24 |
| **API-07** | `PATCH /api/v1/returns/{id}/status`<br>Service: `SalesReturnStateService::updateStatus()` | D2, D4 | Memperbarui siklus status RET beserta realisasi barang cacat diterima / barang pengganti terkirim dan hasil verifikasi IR historis. | UC-17, UC-19, UC-23 |
| **Pemilik: Domain D2: Warehouse & Inventory** | | | | |
| **API-08** | `GET /api/v1/inventory/warehouses`<br>Service: `WarehouseQueryService::listWithLocations()` | D2, D3 (PPIC) | Menyediakan daftar Master Warehouse (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) & lokasi rak secara read-only untuk baca/ekspor PPIC Manager (D3), CRUD dikelola khusus Admin Master Data di modul D2 (Warehouse Staff read-only). | UC-04, UC-29 |
| **API-09** | `GET /api/v1/inventory/rm-availability`<br>Service: `InventoryAvailabilityService::checkRmStock()` | D3 | Memeriksa ketersediaan stok bahan fisik aktif gabungan `WH-PROD` (sisa FEFO) + `WH-RM` untuk seluruh WO L1 sampai L3 sekaligus saat PRO dirilis, membawa `qty_recipe`, `qty_reserve`, `qty_required`, status stok kurang atau kosong, dan peringatan Near-Expiry. | UC-12, UC-18 Kebutuhan Perlengkapan QC ikut dicek tanpa dikali qty target. |
| **API-10** | `POST /api/v1/inventory/spbb-requests`<br>Service: `SpbbRequestService::createRequest()` | D3 | Membuat SPBB Awal per WO dalam rilis sekaligus L1 sampai L3, SPBB Lanjutan (wajib `parent_spbb_id`), di D2. Stok WH-RM kurang tetap menghasilkan SPBB `Draft` dan WO `Released`. Level yang kebutuhannya tertutup penuh oleh WH-PROD tidak menerbitkan SPBB Awal. | UC-12, UC-13, UC-16 Baris SPBB juga membawa Perlengkapan QC ke WH-PROD. |
| **API-11** | `GET /api/v1/inventory/spbb-documents`<br>Service: `SpbbQueryService::listByWorkOrder()` | D3, D4 | Menyediakan daftar SPBB (Awal dan Lanjutan) beserta status `Draft` atau `Posted`, `qty_recipe`, `qty_reserve`, `qty_required`, `qty_issued`, dan status stok per PRO/WO sebagai syarat mulai eksekusi WO (`VAL-061`), acuan `parent_spbb_id` (`UC-13`), & validasi PRO Result. | UC-12, UC-13, UC-14, UC-16 |
| **API-12** | `POST /api/v1/inventory/wh-prod/consume`<br>Service: `WhProdConsumptionService::consumeNet()` | D3 | Memotong mutasi OUT `PROD_CONSUME` secara FEFO pada `WH-PROD` setelah WO `Completed` dan `LULUS` QC sebesar konsumsi neto akhir, termasuk pemakaian cadangan Rework dan keadaan tanpa SPBB Awal karena kebutuhan tertutup WH-PROD, agar sisa layak pakai (`qty_leftover`) tetap mengendap berbatch asli. | UC-12 Pemakaian Perlengkapan QC per inspeksi mengurangi WH-PROD secara FEFO. |
| **API-13** | `POST /api/v1/inventory/qc-receipt`<br>Service: `IrReceiptQueueService::enqueueOrPost()` | D4 | Mengirim hasil Inspection Report akhir maupun penyelesaian Hold (Release/Confirm) dari D4 agar diposting Gudang ke `WH-FG` (kunci `so_id`) & `WH-DEFECT`. | UC-17, UC-21, UC-22 |
| **API-14** | `PATCH /api/v1/inventory/batches/{id}/reject-disposition`<br>Service: `BatchDispositionService::markSellableReject()` | D4 | Mengubah status batch di `WH-DEFECT` menjadi `SIAP_JUAL_REJECT` setelah QC menetapkan disposisi Dijual Kembali. | UC-22, UC-23 |
| **API-15** | `GET /api/v1/inventory/balances`<br>Service: `StockBalanceQueryService::getAvailableBalances()` | D1, D3, D4 | Menyediakan saldo stok real-time satuan dasar (`PCS`/`KG`) untuk `WH-FG` per `so_id`, `WH-DEFECT` (`SIAP_JUAL_REJECT` / `NONE`), dan sisa bahan `WH-PROD`. Alias stok DO tidak dibawa kontrak ini karena stok form DO ada pada item daftar SO terbuka API-04. | UC-07, UC-18, UC-22, UC-24 |
| **API-16** | `GET /api/v1/inventory/stock-ledger`<br>Service: `StockLedgerQueryService::getStockCard()` | D3 (PPIC, Production) | Menyediakan riwayat mutasi IN/OUT Kartu Stok dan status umur batch dari Stock Ledger bagi akses baca & ekspor PPIC Manager serta Production Staff. | UC-18, UC-29 |
| **API-17** | `GET /api/v1/inventory/return-receipts`<br>Service: `ReturnReceiptQueryService::listPosted()` | D4 | Menyediakan daftar Return Receipt (RR) yang sudah diposting ke `WH-DEFECT` sebagai syarat wajib pembuatan IR Fisik Retur di D4. | UC-23 |
| **API-18** | `GET /api/v1/inventory/do-dispatch-allocations`<br>Service: `DispatchTraceService::getByDeliveryOrder()` | D1, D4 | Menyediakan jejak picking batch & lokasi rak pada DO untuk penelusuran IR historis saat verifikasi retur (D4) dan acuan `source_batch_id`. | UC-17, UC-23 |
| **Pemilik: Domain D3: Production** | | | | |
| **API-19** | `GET /api/v1/production/hpp-estimate`<br>Service: `HppEstimateService::getLatestUnitHpp()` | D1 | Menghitung Estimasi HPP Terbaru real-time per 1 PCS dari BOM `ACTIVE` (RM resep murni, cadangan Rework, dan utilitas `JASA`) untuk Harga Jual Normal & Pengaman HPP 3 Zona. Kontrak ini juga membawa aturan payload Master BOM tiga level karena tidak ada endpoint Master BOM lintas domain baru. | UC-07, UC-08 Total estimasi Perlengkapan QC dikembalikan terpisah dari HPP per PCS. |
| **API-20** | `GET /api/v1/production/hpp-summary`<br>Service: `HppReportService::getPeriodSummary()` | D1 | Menyediakan Rekap HPP Total bersih berbasis snapshot historis `qty_recipe`, `qty_reserve`, dan `qty_required`, termasuk cadangan terpakai, SPBB Lanjutan, PRO Tambahan, dan pengurang sisa `WH-PROD`, untuk Laporan Laba Rugi D1. | UC-26, UC-29 HPP Perlengkapan QC memakai qty terpakai nyata dikali snapshot harga. |
| **API-21** | `GET /api/v1/production/work-orders`<br>Service: `WorkOrderQueryService::listByFilter()` | D2, D4 | Menyediakan daftar seluruh WO berstatus `Released` di awal beserta `output_uom`, `output_item_name`, snapshot `qty_recipe`, `qty_reserve`, dan `qty_required` untuk antrean SPBB per WO di D2, antrean pemeriksaan QC tiap WO (`UC-20`), dan antrean WO `Completed` untuk QC Lini (`UC-32`). | UC-16, UC-20, UC-32 Detail WO membawa snapshot Perlengkapan QC tahap itu. |
| **API-22** | `PATCH /api/v1/production/work-orders/{id}/qc-status`<br>Service: `WorkOrderQcGateService::updateQcStatus()` | D4 | Memperbarui `work_orders.qc_status` (`LULUS` / `TIDAK_LULUS`) sebagai gatekeeper WO tahap berikutnya dan PRO Result. Pemeriksaan QC pada satu WO hanya diterima sesudah WO tahap itu Completed, dengan hasil lulus atau tidak lulus untuk seluruh batch tahap itu. | UC-12, UC-14, UC-32 Payload membawa qc_consumables berisi qty terpakai nyata dari QC Inspector. |
| **API-23** | `PATCH /api/v1/production/work-orders/{id}/spbb-sync`<br>Service: `WorkOrderMaterialSyncService::syncPostedSpbb()` | D2 | Menyinkronkan kuantitas bahan aktual SPBB Posted ke WO terkait sebagai pembuka kesiapan mulai eksekusi WO (`VAL-061`) & syarat PRO Result, serta mengakumulasi biaya SPBB Lanjutan ke HPP Total PRO. | UC-13, UC-14, UC-16 |
| **API-24** | `GET /api/v1/production/pro/{id}/so-allocations`<br>Service: `ProAllocationService::getOrderedAllocations()` | D2 | Menyediakan daftar alokasi SO milik PRO terurut berdasarkan `priority_order` (FIFO SO) untuk distribusi stok Accepted ke `WH-FG` pada IR Receipt. | UC-17 |
| **API-25** | `PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment`<br>Service: `ProAllocationService::recordFulfillment()` | D2 | Memperbarui realisasi `pro_so_allocations.qty_fulfilled` setelah D2 memposting stok Accepted ke `WH-FG` pada IR Receipt. | UC-17 |
| **API-26** | `GET /api/v1/production/pro-results`<br>Service: `ProResultQueryService::listPendingQc()` | D2, D4 | Menyediakan daftar dan detail PRO Result (`Pending QC` / `Inspected`) dari tabel `pro_results` D3 sebagai antrean resmi QC Akhir (D4) dan acuan IR Receipt (D2). | UC-14, UC-17, UC-21 |
| **API-27** | `PATCH /api/v1/production/pro-results/{id}/status`<br>Service: `ProResultService::markInspected()` | D4 | Memperbarui status `pro_results` dari `Pending QC` menjadi `Inspected` setelah Inspection Report aktif diterbitkan oleh D4. | UC-21 |
| **Pemilik: Domain D4: Quality & Logistics** | | | | |
| **API-28** | `POST /api/v1/qc/pro-results`<br>Service: `QcQueueService::registerProResult()` | D3 | Mengirim notifikasi/registrasi PRO Result berstatus `Pending QC` (PRO Reguler, Konsolidasi, maupun PRO Tambahan Retur) ke antrean inspeksi akhir D4. | UC-14, UC-21 |
| **API-29** | Nomor cadangan, endpoint tidak tersedia pada implementasi saat ini | - | Nomor dipertahankan agar penomoran kontrak lain tidak bergeser. Antrean pemeriksaan QC memakai daftar WO API-21, detail WO untuk form inspeksi termasuk qc_consumables tanpa harga memakai detail WO pada keluarga API-21, dan riwayat serta pencatatan inspeksi memakai API-30. | UC-16, UC-20, UC-32 |
| **API-30** | `GET /api/v1/qc/wo-inspections`<br>Service: `WoQcInspectionQueryService::listByWorkOrder()` | D3 (PPIC, Production) | Menyediakan riwayat inspeksi QC in-process per lini WO (`QCI-YYYYMM-XXXX`) beserta `output_uom`, `output_item_name`, rincian parameter gagal, dan catatan temuan bagi tim Produksi dan PPIC. Riwayat terbentuk untuk tiap pemeriksaan WO L1, L2, dan L3, termasuk pemeriksaan ulang sesudah Rework. | UC-12, UC-31, UC-32 Riwayat membawa qc_consumables per inspeksi tanpa harga. |
| **API-31** | `GET /api/v1/qc/inspection-reports`<br>Service: `InspectionReportQueryService::listOrGetEvidence()` | D1, D2 | Menyediakan daftar antrean IR & Hold Resolution siap diposting (D2 IR Receipt) sekaligus detail Dokumen Bukti IR historis 3 parameter mutu (D1 Retur Cancelled). | UC-09, UC-17, UC-22, UC-23 |
| **API-32** | `GET /api/v1/delivery-orders`<br>Service: `DeliveryOrderQueryService::listByStatus()` | D1, D2 | Menyediakan daftar dan detail DO `Siap Kirim` (antrean Barang Keluar D2) dan DO `Diterima` beserta `received_at` dan item DO untuk Form Retur <= 24 jam D1. Stok tersedia dan peringatan tampilan Stok Kurang pada form DO berasal dari item daftar SO terbuka API-04. | UC-09, UC-19 |
| **API-33** | `PATCH /api/v1/delivery-orders/{id}/status`<br>Service: `DeliveryOrderDispatchService::markDispatched()` | D2 | Memperbarui status DO dari `Siap Kirim` menjadi `Kirim` setelah Gudang (D2) menyelesaikan alokasi picking batch/rak & mutasi `DO_OUT`. | UC-19 |

> **Catatan Kepemilikan Modul vs Hak Akses Peran:** Kolom Pemilik pada Tabel C.3 mengikuti kepemilikan tabel domain pada ERD v8 (bukan hak akses satu aktor). Peran **Admin Master Data (A-01)** bekerja lintas modul dengan wewenang tulis (CRUD) intra-domain melalui otorisasi RBAC (misalnya UC-04 Master Warehouse & Location di D2, UC-05 Skema Diskon di D1, UC-30 Harga Standar Item di D3, dan UC-31 Parameter QC di D4), sementara peran operasional seperti Warehouse Staff hanya memiliki hak baca pada master gudang/lokasi (`VAL-023`).

---

## C.3 Spesifikasi Detail Kontrak API per Domain

Bagian ini merinci spesifikasi teknis untuk seluruh **33 kontrak integrasi (`API-01` sampai `API-33`)** secara lengkap.

### C.3.1 Core System & Master Data Bersama (SYS)

#### API-01 - `POST /api/v1/logs/activities`
* **Service Contract (CI4):** `AuditLogService::record(AuditLogDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `SYS` | Konsumen: `D1, D2, D3, D4` | Acuan: `UC-28, UC-29` / `FR-SYS-03, FR-SYS-07*`
* **Pemicu:** Seluruh aksi transaksi, perubahan master data, gagal/berhasil login MFA Hybrid, serta ekspor laporan/master/dokumen CSV/PDF pada seluruh domain.
* **Tujuan & Perilaku Bisnis:** Menyimpan jejak audit terpusat bersifat *append-only* (`UPDATE` dan `DELETE` ditolak trigger DB). Mencatat snapshot `old_values`, `new_values`, `payload` JSON, nomor dokumen resmi, serta `parent_spbb_id` untuk penelusuran SPBB Lanjutan (`BR-17`).
* **Parameter / Request Payload:**
```json
{
  "event_category": "TRANSACTION",
  "domain_code": "D3",
  "action": "RECORD_LEFTOVER",
  "status": "SUCCESS",
  "entity_type": "work_orders",
  "entity_id": 1,
  "entity_label": "WO-202612-0001-L1",
  "document_number": "WO-202612-0001-L1",
  "parent_spbb_id": null,
  "old_values": null,
  "new_values": {
    "qty_leftover": "2.0000",
    "qty_consumed": "253.0000"
  },
  "payload": {
    "warehouse": "WH-PROD",
    "batch": "BTH-RM-202612-001"
  },
  "source": "app",
  "user_id": 5,
  "actor_username": "prod_jfn",
  "role_code": "production"
}
```
* **Respons Sukses (`201 Created`):**
```json
{
  "log_id": 1045,
  "created_at": "2026-12-02T12:00:05+07:00"
}
```
* **Validasi & Kode Error:** `422`: `event_category` tidak valid (`AUTH|SECURITY|MASTER|TRANSACTION|API|EXPORT`), `domain_code` tidak valid, atau `user_id` kosong pada aksi sukses aplikasi (`chk_log_actor_required`). `403/405` (`VAL-122`): upaya `UPDATE`/`DELETE` log selalu ditolak.
* **Relasi Tabel ERD v8:** Write: `master_log_activities` (append-only). Read: `users`.

---

#### API-02 - `GET /api/v1/logs/activities`
* **Service Contract (CI4):** `AuditLogService::search(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `SYS` | Konsumen: `D1 (Manager SO, Manajemen)` | Acuan: `UC-28, UC-29` / `FR-SYS-03, FR-SYS-07*`
* **Pemicu:** Saat Manager SO atau Manajemen/Pimpinan membuka Log Viewer (`UC-28`) atau mengekspor Master Log ke PDF/CSV (`UC-29`), Admin Master Data mengakses secara intra-domain di SYS.
* **Tujuan & Perilaku Bisnis:** Menampilkan riwayat jejak audit lintas domain secara kronologis dan read-only berdasarkan filter periode tanggal, `domain_code`, `event_category`, user/role, nomor dokumen, atau `parent_spbb_id`.
* **Parameter / Query Params:**
  `?start_date=2026-12-01&end_date=2026-12-31&domain_code=D2&document_number=SPBB-202612-0002&page=1&per_page=50`
* **Respons Sukses (`200 OK`):**
```json
{
  "items": [
    {
      "id": 5,
      "event_category": "TRANSACTION",
      "domain_code": "D3",
      "action": "RECORD_LEFTOVER",
      "status": "SUCCESS",
      "document_number": "WO-202612-0001-L1",
      "parent_spbb_id": null,
      "actor_username": "prod_jfn",
      "role_code": "production",
      "payload": {
        "warehouse": "WH-PROD"
      },
      "created_at": "2026-12-02T12:00:05+07:00"
    }
  ],
  "pagination": {
    "page": 1,
    "per_page": 50,
    "total": 124
  }
}
```
* **Validasi & Kode Error:** `422` (`VAL-120`): `start_date > end_date`. `403` (`VAL-121`): peran operasional selain Admin Master Data, Manager SO, dan Manajemen/Pimpinan ditolak. Batas aman ekspor maks. 10.000 baris CSV / 1.000 baris PDF (`VAL-127`).
* **Relasi Tabel ERD v8:** Read: `master_log_activities`, `users`.

---

#### API-03 - `POST /api/v1/system/document-sequences/next`
* **Service Contract (CI4):** `DocumentSequenceService::generateNext(string $docType, ?string $periodYm)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `SYS` | Konsumen: `D1, D2, D3, D4` | Acuan: `UC-07, UC-09, UC-11, UC-15..17, UC-21, UC-23, UC-24, UC-32` / `FR-SYS-05, BR-S12`
* **Pemicu:** Dipanggil secara atomik di dalam 1 DB Transaction setiap kali D1–D4 membuat dokumen transaksi baru (`SO`, `SO-REJ`, `RET`, `RR`, `PRO`, `WO`, `SPBB`, `QCI`, `IR`, `IRR`, `IRR-RCV`, `DO`, `DO-REJ`, `RCV`).
* **Tujuan & Perilaku Bisnis:** Mengunci baris `(doc_type, period_ym)` pada tabel `document_sequences` menggunakan `SELECT ... FOR UPDATE`, menaikkan `last_number + 1`, dan memformat nomor baku (mis. `SO-202612-0001` atau `WO-202612-0001-L1`) sehingga dua request paralel tidak pernah menghasilkan nomor kembar (`TC-SYS-05-2`).
* **Parameter / Request Payload:**
```json
{
  "doc_type": "SO",
  "period_ym": "202612",
  "suffix": null
}
```
  Nilai `doc_type` yang valid adalah `SO`, `SO-REJ`, `RET`, `RR`, `PRO`, `WO`, `SPBB`, `QCI`, `IR`, `IRR`, `IRR-RCV`, `DO`, `DO-REJ`, dan `RCV`.
* **Respons Sukses (`200 OK`):**
```json
{
  "doc_type": "SO",
  "period_ym": "202612",
  "sequence_number": 2,
  "document_number": "SO-202612-0002"
}
```
* **Validasi & Kode Error:** `422`: `doc_type` tidak terdaftar atau `period_ym` bukan format `YYYYMM`. `500` (`VAL-004`): kegagalan transaksi otomatis me-rollback kenaikan nomor urut.
* **Relasi Tabel ERD v8:** Write: `document_sequences` (`SELECT ... FOR UPDATE`).

---

### C.3.2 Domain D1: Sales & Procurement

#### API-04 - `GET /api/v1/sales-orders`
* **Service Contract (CI4):** `SalesOrderQueryService::getOpenOrders(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D1` | Konsumen: `D3, D4` | Acuan: `UC-11, UC-24` / `FR-D1-14, FR-D3-03, FR-D4-06`
* **Pemicu:** Pembuatan PRO Tunggal/Konsolidasi/Tambahan (D3) dan pembuatan DO Reguler/DO-REJ/DO Pengganti (D4).
* **Tujuan & Perilaku Bisnis:** Menarik SO yang memenuhi syarat produksi atau pengiriman (mendukung `GET /api/v1/sales-orders` dan `GET /api/v1/sales-orders/{id}`). Untuk D3 wajib memakai filter `so_type=REGULER` karena SO-REJ melewati produksi (`BR-09`). Mengembalikan satuan pesanan customer (`unit_id`, `conversion_factor_snapshot`) sekaligus kuantitas satuan dasar (`PCS`). Untuk konsumen D4, setiap item membawa stok tersedia WH-FG pada `stock_fg` dan `stock_fg_base`, serta stok tersedia WH-DEFECT siap jual reject pada `stock_defect` dan `stock_defect_base`. Nilai tanpa akhiran `_base` memakai satuan pesanan customer, sedangkan nilai `_base` memakai PCS. Form DO membandingkan qty kirim dasar dengan `stock_fg_base` untuk DO Reguler dan DO Pengganti atau `stock_defect_base` untuk DO-REJ, lalu menampilkan peringatan Stok Kurang bila qty kirim dasar melebihi stok tersebut. Peringatan itu hanya tampilan form, bukan field atau kode error pada respons ini.
* **Parameter / Query Params:**
  `?status=Approved,Partially%20Delivered&so_type=REGULER&item_fg_id=1`
  *(Untuk D4 DO-REJ gunakan `so_type=REJECT`, detail: `GET /api/v1/sales-orders/{id}`)*
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "sales_order_id": 1,
    "so_number": "SO-202612-0001",
    "so_type": "REGULER",
    "status": "Partially Delivered",
    "customer_id": 1,
    "shipping_address": "Jl. Raya Darmo No. 45, Surabaya",
    "items": [
      {
        "sales_order_item_id": 1,
        "item_id": 1,
        "unit_id": 6,
        "unit_code": "DUS",
        "conversion_factor_snapshot": "40.0000",
        "qty_ordered": "25.0000",
        "qty_ordered_base": "1000.0000",
        "qty_delivered": "24.0000",
        "qty_delivered_base": "960.0000",
        "qty_remaining": "1.0000",
        "qty_remaining_base": "40.0000",
        "stock_fg": "24.0000",
        "stock_fg_base": "960.0000",
        "stock_defect": "0.0000",
        "stock_defect_base": "0.0000"
      }
    ]
  }
]
```
* **Validasi & Kode Error:** `400`: parameter `status`/`so_type` tidak dikenal. `403` (`VAL-003`): peran tidak berhak membaca SO. SO berstatus `Draft`/`Submitted`/`Pending Approval`/`Fully Delivered` tidak masuk antrean terbuka. Bila qty kirim dasar melebihi `stock_fg_base` untuk DO Reguler dan DO Pengganti atau melebihi `stock_defect_base` untuk DO-REJ, form DO menampilkan peringatan Stok Kurang. Tidak ada field peringatan stok dan tidak ada kode stok kurang untuk DO pada respons ini.
* **Relasi Tabel ERD v8:** Read: `sales_orders`, `sales_order_items`, `customers`, `units`, `items`.

---

#### API-05 - `PATCH /api/v1/sales-orders/{id}/delivery-progress`
* **Service Contract (CI4):** `SalesOrderProgressService::adjustProgress(int $soId, ProgressDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D1` | Konsumen: `D2` | Acuan: `UC-17, UC-19` / `FR-D1-10, FR-D1-14, FR-D2-11, FR-D2-12`
* **Pemicu:** Dipanggil secara atomik dalam 1 DB Transaction oleh D2 saat posting Barang Keluar DO (`direction=INCREASE`) dan Return Receipt (`direction=DECREASE`).
* **Tujuan & Perilaku Bisnis:** Menjaga sinkronisasi pemenuhan SO baik dalam satuan pesanan (`unit_id`) maupun satuan dasar (`PCS`). Saat Return Receipt diposting, `qty_delivered` turun sehingga SO otomatis kembali `Partially Delivered`, saat DO Pengganti terkirim, SO kembali `Fully Delivered`.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-do-out-202612-0001`
```json
{
  "reference_type": "DO_OUT",
  "reference_id": 1,
  "reference_number": "DO-202612-0001",
  "direction": "INCREASE",
  "sales_return_id": null,
  "items": [
    {
      "sales_order_item_id": 1,
      "qty_delta": "24.0000",
      "qty_delta_base": "960.0000"
    }
  ]
}
```
* **Respons Sukses (`200 OK`):**
```json
{
  "sales_order_id": 1,
  "so_number": "SO-202612-0001",
  "previous_status": "Approved",
  "new_status": "Partially Delivered",
  "items": [
    {
      "sales_order_item_id": 1,
      "qty_delivered": "24.0000",
      "qty_delivered_base": "960.0000",
      "qty_remaining_base": "40.0000"
    }
  ]
}
```
* **Validasi & Kode Error:** `409`: `Idempotency-Key` sudah pernah diproses. `422`: hasil `qty_delivered_base < 0` atau `> qty_ordered_base` (`chk_soi_qty_del_base`), atau status SO masih `Draft`/`Submitted`/`Pending Approval`.
* **Relasi Tabel ERD v8:** Write: `sales_orders`, `sales_order_items` (row-locked). Write Log: `master_log_activities`.

---

#### API-06 - `GET /api/v1/returns`
* **Service Contract (CI4):** `SalesReturnQueryService::listByStatus(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D1` | Konsumen: `D2, D3, D4` | Acuan: `UC-11, UC-17, UC-23, UC-24` / `FR-D1-11, FR-D1-12`
* **Pemicu:** D4 menarik `status=Pending QC` (verifikasi IR historis) dan `Replacement In Progress` (DO Pengganti), D2 menarik `status=Approved` (Return Receipt), D3 menarik `status=Approved,Replacement In Progress` untuk PRO Tambahan Retur.
* **Tujuan & Perilaku Bisnis:** Menyediakan informasi retur lengkap (mendukung `GET /api/v1/returns` dan `GET /api/v1/returns/{id}`) mencakup `delivery_order_id`, `sales_order_id`, satuan klaim, `qty_return(_base)`, `qty_received_defect(_base)`, `qty_replaced(_base)`, qty yang sudah dialokasikan ke PRO, dan sisa qty yang masih dapat diproduksi. Untuk D3, retur `Approved` dan `Replacement In Progress` sama sama masuk daftar siap produksi selama `qty_remaining_for_production_base` lebih besar dari 0. Aturan yang sama wajib divalidasi ulang di backend saat PRO Tambahan Retur dibuat.
* **Parameter / Query Params:**
  `?status=Approved,Replacement%20In%20Progress`
  *(Nilai valid: `Pending QC` | `Verified Defect` | `Approved` | `Replacement In Progress` | `Completed` | `Cancelled`, opsional `?sales_order_id=1`)*
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "sales_return_id": 1,
    "return_number": "RET-202612-0001",
    "status": "Approved",
    "delivery_order_id": 1,
    "sales_order_id": 1,
    "do_received_at_snapshot": "2026-12-05T10:00:00+07:00",
    "items": [
      {
        "sales_return_item_id": 1,
        "delivery_order_item_id": 1,
        "sales_order_item_id": 1,
        "item_id": 1,
        "unit_id": 1,
        "conversion_factor_snapshot": "1.0000",
        "qty_return": "20.0000",
        "qty_return_base": "20.0000",
        "qty_received_defect_base": "0.0000",
        "qty_replaced_base": "0.0000",
        "qty_allocated_to_pro_base": "0.0000",
        "qty_remaining_for_production_base": "20.0000",
        "is_ready_for_production": true
      }
    ]
  }
]
```
* **Validasi & Kode Error:** `400`: filter `status` tidak valid. `403` (`VAL-003`): peran tidak memiliki hak baca data retur. Retur `Approved` atau `Replacement In Progress` dengan `qty_remaining_for_production_base` sama dengan 0 tidak boleh dibuatkan PRO Tambahan Retur lagi.
* **Relasi Tabel ERD v8:** Read: `sales_returns`, `sales_return_items`, `sales_orders`, `units`, `items`.

---

#### API-07 - `PATCH /api/v1/returns/{id}/status`
* **Service Contract (CI4):** `SalesReturnStateService::updateStatus(int $retId, ReturnStateDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D1` | Konsumen: `D2, D4` | Acuan: `UC-17, UC-19, UC-23` / `FR-D1-12, FR-D4-09`
* **Pemicu:** D4 (`Pending QC` -> `Cancelled`/`Verified Defect`), D2 Return Receipt (`Approved` -> `Replacement In Progress`), dan D2 Barang Keluar DO Pengganti (`Replacement In Progress` -> `Completed`).
* **Tujuan & Perilaku Bisnis:** Menjaga transisi status retur tetap valid sesuai aturan bisnis `BR-22b` sampai `BR-22d`. Bila QC menolak klaim (barang yang diterima), status otomatis `Cancelled` dan menyimpan `ir_evidence_id` sebagai Bukti IR untuk Sales. Pembuatan PRO Tambahan Retur tidak memaksa perubahan status hanya untuk membuka daftar D3 karena status `Approved` dan `Replacement In Progress` sama sama dapat dipakai selama sisa qty retur masih ada.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-ret-verify-1`
```json
{
  "target_status": "Verified Defect",
  "ir_evidence_id": 1,
  "qc_verification_notes": "Terverifikasi defect segel & gas dari batch BTH-FG-202612-001",
  "actor_id": 7,
  "items_progress": []
}
```
  Untuk Return Receipt D2, `target_status` bernilai `Replacement In Progress` dan `items_progress` membawa `sales_return_item_id`, `qty_received_defect`, dan `qty_received_defect_base`. Untuk DO Pengganti D2, `target_status` bernilai `Completed` dan `items_progress` membawa `sales_return_item_id`, `qty_replaced`, dan `qty_replaced_base`.
* **Respons Sukses (`200 OK`):**
```json
{
  "sales_return_id": 1,
  "return_number": "RET-202612-0001",
  "previous_status": "Pending QC",
  "new_status": "Verified Defect",
  "updated_at": "2026-12-05T17:00:00+07:00"
}
```
* **Validasi & Kode Error:** `422` (`VAL-106`): verifikasi QC pada RET bukan `Pending QC`. `422` (`VAL-107`): `qc_verification_notes` kosong. `422` (`VAL-088`/`VAL-089`): Return Receipt bukan dari `Approved` atau `qty_received_defect_base > qty_return_base`. `409`: transisi status mundur atau duplikat.
* **Relasi Tabel ERD v8:** Write: `sales_returns`, `sales_return_items`. Write Log: `master_log_activities`.

---

### C.3.3 Domain D2: Warehouse & Inventory

#### API-08 - `GET /api/v1/inventory/warehouses`
* **Service Contract (CI4):** `WarehouseQueryService::listWithLocations(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D2, D3 (PPIC)` | Acuan: `UC-04, UC-29` / `FR-D2-01, FR-SYS-08*`
* **Pemicu:** Saat PPIC Manager (D3) membaca atau mengekspor daftar Warehouse & Location (PDF/CSV) sesuai matriks hak akses Tabel 2.3 dan Tabel 2.4.
* **Tujuan & Perilaku Bisnis:** Menyediakan akses baca (*read-only*) struktur gudang dan lokasi rak bagi domain D3 (PPIC Manager) tanpa query langsung ke tabel milik D2, sekaligus menyertakan status `has_active_stock` (acuan aturan `VAL-022`). Pengelolaan tulis (CRUD) tetap berada di modul D2 dengan otorisasi RBAC eksklusif untuk peran Admin Master Data (A-01), sedangkan Warehouse Staff (A-06) dan PPIC Manager (A-04) hanya memiliki hak baca (`UC-04`, `FR-D2-01`).
* **Parameter / Query Params:**
  `?is_active=true&include_locations=true&warehouse_code=`
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "warehouse_id": 1,
    "code": "WH-RM",
    "name": "Gudang Bahan Baku",
    "is_active": true,
    "locations": [
      {
        "location_id": 1,
        "code": "LOC-RM-A1",
        "name": "Rak Bahan Baku A1",
        "is_active": true,
        "has_active_stock": true
      }
    ]
  }
]
```
* **Validasi & Kode Error:** `403` (`VAL-023`): peran tanpa hak baca (selain Admin Master Data, Warehouse Staff, dan PPIC Manager) ditolak RBAC server, seluruh aksi tulis (CRUD) pada Master Warehouse & Location di modul D2 ditolak bagi Warehouse Staff maupun PPIC Manager.
* **Relasi Tabel ERD v8:** Read: `warehouses`, `warehouse_locations`, `stock_balances`.

---

#### API-09 - `GET /api/v1/inventory/rm-availability`

Perlengkapan QC pada kontrak ini. Item Perlengkapan QC juga dicek dengan cara yang sama. qty_recipe item itu adalah takaran standar per pemeriksaan atau per batch dan qty_reserve adalah cadangan qty tetap, keduanya tidak dikali qty target. Item JASA tetap tidak dikirim.

* **Service Contract (CI4):** `InventoryAvailabilityService::checkRmStock(array $requiredItems)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D3` | Acuan: `UC-12, UC-18` / `FR-D2-05, FR-D2-08, FR-D3-05`
* **Pemicu:** Sebelum Production Staff menekan Rilis PRO atau rilis seluruh WO L1, L2, dan L3 sekaligus di awal dan saat menampilkan sisa bahan `WH-PROD` di Halaman Produksi.
* **Tujuan & Perilaku Bisnis:** Menghitung saldo bahan fisik yang belum Expired di `WH-PROD` (diprioritaskan terpakai lebih dulu secara FEFO berurutan `L1 -> L2 -> L3` dalam 1 transaksi agar tidak terjadi pemotongan ganda) ditambah saldo aktif `WH-RM`. Setiap item permintaan membawa `qty_recipe` sebagai Takaran Masak, `qty_reserve` sebagai Cadangan Rework, dan `qty_required` sebagai Total Dialokasikan dengan rumus `qty_required = qty_recipe + qty_reserve`. Respons menghitung `recommended_from_wh_prod`, `net_spbb_qty`, `shortage_qty`, dan `stock_status`. Nilai `stock_status` adalah `STOK_CUKUP`, `STOK_KURANG`, atau `STOK_KOSONG`. Batch Expired otomatis diblokir dan dikecualikan.
* **Parameter / Query Params / JSON Payload:**
  `?items[0][item_id]=2&items[0][qty_recipe]=227.2727&items[0][qty_reserve]=22.7273&items[0][qty_required]=250.0000`
  *(Hanya `item_type = RM`, komponen `JASA` tidak dikirim oleh D3)*
* **Respons Sukses (`200 OK`):**
```json
{
  "is_sufficient": false,
  "items": [
    {
      "item_id": 2,
      "qty_recipe": "227.2727",
      "qty_reserve": "22.7273",
      "qty_required": "250.0000",
      "wh_prod_active_qty": "2.0000",
      "wh_rm_active_qty": "245.0000",
      "recommended_from_wh_prod": "2.0000",
      "net_spbb_qty": "248.0000",
      "shortage_qty": "3.0000",
      "stock_status": "STOK_KURANG",
      "wh_prod_batches": [
        {
          "batch_id": 1,
          "batch_number": "BTH-RM-202612-001",
          "expired_date": "2026-12-20",
          "age_status": "NEAR_EXPIRY",
          "qty_on_hand": "2.0000"
        }
      ]
    }
  ]
}
```
* **Validasi & Kode Error:** `422` (`VAL-077`): item bertipe `JASA` ditolak. `is_sufficient = false` bukan penolakan rilis. WO tetap berstatus `Released`, SPBB Awal berstatus `Draft` tetap diterbitkan ke Gudang D2, dan halaman proses SPBB menampilkan `STOK_KURANG` atau `STOK_KOSONG` beserta shortcut `+ Terima RM` atau `+ Terima / Restok RM` ke `warehouse/receiving/create`. Bila `recommended_from_wh_prod` menutup 100 persen `qty_required`, `net_spbb_qty` bernilai 0 dan SPBB Awal tidak diterbitkan untuk level tersebut.
* **Relasi Tabel ERD v8:** Read: `stock_balances`, `batches`, `warehouses`, `items`.

---

#### API-10 - `POST /api/v1/inventory/spbb-requests`

Perlengkapan QC pada kontrak ini. Baris item juga membawa Perlengkapan QC tahap WO itu sebesar takaran standar ditambah cadangan qty tetap. Untuk SPBB Lanjutan Perlengkapan QC, pengajuan hanya sah bila cadangan dan sisa alokasi habis, wajib alasan, dan PPIC menerima notifikasi tanpa persetujuan. Tambahan yang sudah diposting masuk qty_additional pada snapshot.


**Cadangan dan SPBB Lanjutan.** Cadangan Rework bahan fisik dialokasikan sejak awal di WH-PROD dan ditampilkan sebagai cadangan awal qty_reserve, cadangan terpakai qty_reserve_used, dan cadangan sisa yaitu qty_reserve dikurangi qty_reserve_used. Rework memakai cadangan WH-PROD yang masih ada secara langsung tanpa persetujuan PPIC. SPBB Lanjutan hanya boleh diajukan bila cadangan item yang diminta sudah habis, dan backend menolak pengajuan selama cadangan masih tersisa. Pengajuan SPBB Lanjutan wajib menyertakan alasan kenapa bahan yang sudah dilebihkan habis, terhubung ke SPBB Awal sebagai parent_spbb_id, dan memicu notifikasi ke PPIC serta Gudang. PPIC menerima notifikasi dan memantau, bukan memberi persetujuan sebelum rework berjalan.
* **Service Contract (CI4):** `SpbbRequestService::createRequest(SpbbRequestDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D3` | Acuan: `UC-12, UC-13, UC-16` / `FR-D2-06, FR-D3-06`
* **Pemicu:** Saat Production Staff merilis PRO dan seluruh WO L1, L2, dan L3 sekaligus melalui `releaseAllForPro`, atau saat Production Staff mengajukan Request SPBB Lanjutan sebagai pengecualian (`UC-13`). Kontrak ini tetap dipanggil per WO dan tidak diganti endpoint baru.
* **Tujuan & Perilaku Bisnis:** Mencatat dokumen SPBB berstatus `Draft` per WO agar seluruh WO yang dirilis di awal langsung muncul pada antrean Gudang D2 untuk alokasi batch FEFO dan pengiriman per WO ke `WH-PROD`. Payload item membawa `qty_recipe`, `qty_reserve`, `qty_required`, `qty_from_wh_prod`, `qty_requested`, `shortage_qty`, dan `stock_status`. Komponen BOM bertipe `JASA` dilewati. Bila stok WH-RM kurang atau kosong, SPBB `Draft` tetap dibuat sebesar kebutuhan netto agar Gudang melihat kekurangan dan dapat melakukan restok. WO tetap `Released`. Bila kebutuhan suatu level tertutup 100 persen oleh saldo WH-PROD, SPBB Awal tidak diterbitkan untuk level tersebut dan kontrak ini tidak dipanggil untuk level itu.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-spbb-req-wo-5`
```json
{
  "spbb_type": "AWAL",
  "pro_id": 2,
  "wo_id": 5,
  "parent_spbb_id": null,
  "request_notes": "Stok WH-RM kurang 3 kg, SPBB Draft tetap diterbitkan untuk restok Gudang",
  "requested_by": 5,
  "items": [
    {
      "item_id": 2,
      "qty_recipe": "227.2727",
      "qty_reserve": "22.7273",
      "qty_required": "250.0000",
      "qty_from_wh_prod": "2.0000",
      "qty_requested": "248.0000",
      "shortage_qty": "3.0000",
      "stock_status": "STOK_KURANG",
      "standard_cost_snapshot": "16000.00"
    }
  ]
}
```
* **Respons Sukses (`201 Created`):**
```json
{
  "spbb_id": 4,
  "spbb_number": "SPBB-202612-0004",
  "spbb_type": "AWAL",
  "status": "Draft",
  "wo_status": "Released",
  "stock_status": "STOK_KURANG",
  "shortage_qty": "3.0000"
}
```
* **Validasi & Kode Error:** `409` (`VAL-082`): satu WO L1/L2/L3 hanya boleh punya 1 SPBB `AWAL` (partial unique index). `422` (`VAL-083`): `spbb_type=LANJUTAN` wajib memiliki `parent_spbb_id` valid milik `pro_id` & `wo_id` sama. `422`: item bertipe `JASA`, `qty_requested <= 0`, atau `qty_required` tidak sama dengan `qty_recipe + qty_reserve` ditolak. Kekurangan stok WH-RM bukan alasan menolak pembuatan SPBB Awal `Draft`.
* **Relasi Tabel ERD v8:** Write: `spbb_documents`, `spbb_items`, `document_sequences` (via API-03). Read: `items`.

---

#### API-11 - `GET /api/v1/inventory/spbb-documents`
* **Service Contract (CI4):** `SpbbQueryService::listByWorkOrder(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D3, D4` | Acuan: `UC-12, UC-13, UC-14, UC-16` / `FR-D2-06, FR-D3-06, FR-D3-07, FR-D3-10, BR-17`
* **Pemicu:** Saat D3 memvalidasi kesiapan bahan sebelum memulai eksekusi WO (`Released` -> `In Progress`, `VAL-061`), saat Production Staff memilih SPBB Awal acuan (`parent_spbb_id`) pada Request SPBB Lanjutan (`UC-13`), memverifikasi `qty_spbb_issued` saat selesai WO (`UC-12`), memvalidasi pemenuhan bahan PRO Result (`UC-14`), serta akses baca SPBB bagi PRD & QC (Tabel 2.3).
* **Tujuan & Perilaku Bisnis:** Menjamin D3 dan D4 dapat menelusuri nomor SPBB, `parent_spbb_id`, status `Draft` atau `Posted`, `qty_recipe`, `qty_reserve`, `qty_required`, `qty_requested`, `qty_issued`, `shortage_qty`, dan `stock_status` tanpa mengakses tabel `spbb_documents` secara langsung. SPBB `Draft` dengan `STOK_KURANG` atau `STOK_KOSONG` tetap terlihat oleh Gudang untuk proses restok.
* **Parameter / Query Params:**
  `?pro_id=1&wo_id=1&spbb_type=AWAL&status=Posted`
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "spbb_id": 1,
    "spbb_number": "SPBB-202612-0001",
    "spbb_type": "AWAL",
    "pro_id": 1,
    "wo_id": 1,
    "parent_spbb_id": null,
    "status": "Posted",
    "stock_status": "STOK_CUKUP",
    "posted_at": "2026-12-02T08:30:00+07:00",
    "items": [
      {
        "item_id": 2,
        "batch_id": 1,
        "qty_recipe": "227.2727",
        "qty_reserve": "22.7273",
        "qty_reserve_used": "0.0000",
        "qty_reserve_remaining": "22.7273",
        "qty_required": "250.0000",
        "qty_requested": "250.0000",
        "qty_issued": "250.0000",
        "shortage_qty": "0.0000",
        "stock_status": "STOK_CUKUP",
        "standard_cost_snapshot": "16000.00"
      }
    ]
  }
]
```
* **Validasi & Kode Error:** `422` (`VAL-061`): jika SPBB Awal diterbitkan tetapi belum berstatus `Posted`, aksi Mulai Eksekusi WO (`In Progress`) ditolak. Bila SPBB Awal tidak diterbitkan karena kebutuhan level tertutup 100 persen oleh WH-PROD, WO tetap dapat dieksekusi. `422` (`VAL-065`): jika SPBB Awal belum ditemukan atau belum `Posted` untuk WO terkait, pengajuan Request SPBB Lanjutan ditolak. `422` (`VAL-069`): jika masih ada SPBB berstatus `Draft`, input PRO Result ditolak.
* **Relasi Tabel ERD v8:** Read: `spbb_documents`, `spbb_items`, `batches`, `items`.

---

#### API-12 - `POST /api/v1/inventory/wh-prod/consume`

Perlengkapan QC pada kontrak ini. Pemakaian Perlengkapan QC dicatat per inspeksi dengan consumption_type QC_INSPECTION. Qty yang dikurangi dari WH-PROD secara FEFO adalah qty_used nyata dari QC Inspector pada inspeksi itu, beserta wo_qc_inspection_id, inspection_number, dan batch_number BTH-PRO. Sisa yang layak tetap di WH-PROD.

* **Service Contract (CI4):** `WhProdConsumptionService::consumeNet(WhProdConsumeDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D3` | Acuan: `UC-12, UC-32` / `FR-D3-07, FR-D2-03, FR-D2-05`
* **Pemicu:** Dipanggil otomatis dalam 1 DB Transaction setelah WO berstatus `Completed` dan dinyatakan `LULUS` QC melalui `API-22`, dengan `qty_leftover` akhir yang dicatat Production Staff (default `0`). Tidak dipanggil saat WO berstatus `Rework`.
* **Tujuan & Perilaku Bisnis:** Mengurangi `stock_balances` `WH-PROD` (row-locked `SELECT ... FOR UPDATE`) dan mencatat mutasi OUT `PROD_CONSUME` di `stock_ledger` sebesar `qty_consumed = (qty_from_wh_prod + total qty SPBB Awal dan Lanjutan terkait WO) - qty_leftover`. Nilai ini termasuk pemakaian `qty_reserve` selama perbaikan `Rework`. Pencatatan tetap wajib dilakukan walaupun SPBB Awal tidak diterbitkan karena kebutuhan tertutup penuh oleh saldo WH-PROD. Batch Expired otomatis diblokir.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-prod-consume-wo-1`
```json
{
  "pro_id": 1,
  "work_order_id": 1,
  "wo_number": "WO-202612-0001-L1",
  "consumed_by": 5,
  "items": [
    {
      "item_id": 2,
      "qty_recipe": "227.2727",
      "qty_reserve": "22.7273",
      "qty_required": "250.0000",
      "qty_from_wh_prod": "0.0000",
      "qty_spbb_issued": "255.0000",
      "qty_leftover": "2.0000",
      "qty_consumed": "253.0000"
    }
  ]
}
```
* **Respons Sukses (`200 OK`):**
```json
{
  "wo_number": "WO-202612-0001-L1",
  "consumed_batches": [
    {
      "item_id": 2,
      "batch_id": 1,
      "batch_number": "BTH-RM-202612-001",
      "qty_consumed": "253.0000",
      "remaining_wh_prod_qty": "2.0000",
      "expired_date": "2026-12-20"
    }
  ]
}
```
* **Validasi & Kode Error:** `422` (`VAL-063b`): batch sisa `WH-PROD` berstatus Expired diblokir, atau `qty_leftover < 0` / melebihi total bahan WO, atau saldo aktif `WH-PROD` tidak mencukupi. `409`: double-consume atau kalah row-lock. `qty_required` wajib sama dengan `qty_recipe + qty_reserve`. Sisa layak pakai mengurangi HPP dan tetap menjadi stok WH-PROD.
* **Relasi Tabel ERD v8:** Write: `stock_balances` (`FOR UPDATE`), `stock_ledger` (`PROD_CONSUME`). Read: `batches`, `warehouses`.

---

#### API-13 - `POST /api/v1/inventory/qc-receipt`

**Batch gudang hasil QC.** Nomor batch produksi BTH-PRO dibuat saat WO pertama pada PRO dirilis dan dicatat pada production_orders.batch_number beserta batch_started_at. Formatnya BTH-PRO-YYYYMM-XXXXXX. Nomor yang sama dipakai pada PRO, seluruh WO, PRO Result, IR, IR Receipt, dan batch gudang hasil yang diterima di WH-FG sampai penelusuran pengiriman, sehingga batch tidak berganti nomor di tengah jalan. Bagian reject memakai sub-batch turunan dengan akhiran -RJ, contoh BTH-PRO-202612-000012-RJ. Batch reject tertelusur ke batch induknya melalui batches.parent_batch_id dan ke PRO melalui batches.pro_id. Nilai batches.batch_kind membedakan STANDARD untuk batch biasa, GOOD untuk hasil yang diterima, dan REJECT untuk sub-batch reject.
* **Service Contract (CI4):** `IrReceiptQueueService::enqueueOrPost(QcReceiptDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D4` | Acuan: `UC-17, UC-21, UC-22` / `FR-D2-09, FR-D2-10, FR-D4-02, FR-D4-04`
* **Pemicu:** Saat QC Inspector menyimpan IR akhir (`UC-21`) dan saat QC menyelesaikan karantina Hold (`UC-22`).
* **Tujuan & Perilaku Bisnis:** Menyalurkan pembagian qty `Accepted` (masuk `WH-FG` terkunci per `so_id`), `Rejected` (masuk `WH-DEFECT`), dan `Hold` (tidak diposting ke stok gudang, tetap di karantina QC). Mendukung `hold_resolution_id = null` (posting awal IR) maupun terisi (posting hasil Release/Confirm Hold).
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-ir-1-initial`
```json
{
  "pro_id": 1,
  "pro_result_id": 1,
  "inspection_report_id": 1,
  "ir_number": "IR-202612-0001",
  "hold_resolution_id": null,
  "resolution_type": null,
  "item_fg_id": 1,
  "qty_accepted": "910.0000",
  "qty_hold": "50.0000",
  "qty_rejected": "40.0000",
  "hold_notes": "50 pcs tekanan gas kurang kencang, perlu uji ulang"
}
```
* **Respons Sukses (`201 Created`):**
```json
{
  "receipt_queue_status": "READY_FOR_WAREHOUSE",
  "inspection_report_id": 1,
  "hold_resolution_id": null,
  "postable_accepted": "910.0000",
  "postable_rejected": "40.0000",
  "quarantined_hold": "50.0000"
}
```
* **Validasi & Kode Error:** `409` (`VAL-086`): IR awal atau `hold_resolution_id` yang sama sudah pernah diposting. `422` (`VAL-102b`): `qty_hold > 0` tanpa `hold_notes`. `422` (`VAL-087`): `expired_date` FG wajib `> receipt_date` saat Gudang memposting.
* **Relasi Tabel ERD v8:** Write (saat posting D2): `ir_receipts`, `ir_receipt_items`, `batches`, `stock_balances` (`FOR UPDATE`), `stock_ledger` (`IR_RECEIPT`).

---

#### API-14 - `PATCH /api/v1/inventory/batches/{id}/reject-disposition`
* **Service Contract (CI4):** `BatchDispositionService::markSellableReject(int $batchId, DispositionDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D4` | Acuan: `UC-22, UC-23` / `FR-D4-05, FR-D4-10, BR-S06`
* **Pemicu:** Dipanggil dalam 1 DB Transaction saat QC menyimpan `reject_dispositions` dari IR Produksi (`UC-22`) maupun IR Retur (`UC-23`).
* **Tujuan & Perilaku Bisnis:** Mengaktifkan saldo batch pada `WH-DEFECT` agar terbaca sebagai stok jual khusus reject oleh SO-REJ (D1) dan DO-REJ (D4). Tanpa disposisi ini, saldo `WH-DEFECT` berstatus `NONE` dan dilarang dijual.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-disp-batch-5`
```json
{
  "reject_disposition_id": 1,
  "source_type": "IR_PRODUKSI",
  "disposition_type": "DIJUAL_KEMBALI",
  "disposition_notes": "Grade B / Pakan Ternak",
  "decided_by": 7
}
```
* **Respons Sukses (`200 OK`):**
```json
{
  "batch_id": 5,
  "batch_number": "BTH-DEF-202612-001",
  "reject_disposition": "SIAP_JUAL_REJECT",
  "updated_at": "2026-12-03T14:00:00+07:00"
}
```
* **Validasi & Kode Error:** `404`: batch tidak ditemukan di `WH-DEFECT`. `422` (`VAL-104`): `disposition_type` selain `DIJUAL_KEMBALI` (MVP hanya mendukung `DIJUAL_KEMBALI`) atau batch tidak berada pada `WH-DEFECT`.
* **Relasi Tabel ERD v8:** Write: `batches` (`reject_disposition`). Read: `stock_balances`, `warehouses`.

---

#### API-15 - `GET /api/v1/inventory/balances`
* **Service Contract (CI4):** `StockBalanceQueryService::getAvailableBalances(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D1, D3, D4` | Acuan: `UC-07, UC-18, UC-22, UC-24` / `FR-D1-08, FR-D2-04, FR-D4-05..07`
* **Pemicu:** Validasi qty SO-REJ (D1), validasi batas qty DO Reguler/Pengganti/DO-REJ (D4), pemilihan batch `WH-DEFECT` untuk disposisi QC (D4), dan monitoring umur stok sisa bahan `WH-PROD` (D3).
* **Tujuan & Perilaku Bisnis:** Menjadi acuan tunggal saldo dari `stock_balances` melalui `total_qty_on_hand` dalam satuan dasar beserta rincian batch. Kontrak ini tidak membawa alias stok DO. Field `stock_fg`, `stock_fg_base`, `stock_defect`, dan `stock_defect_base` untuk form DO ada pada item daftar SO terbuka API-04, dengan nilai tanpa akhiran `_base` dalam satuan pesanan dan nilai `_base` dalam PCS. Untuk SO-REJ & DO-REJ wajib menyaring `batches.reject_disposition = SIAP_JUAL_REJECT`, untuk disposisi QC menyaring `NONE`, untuk DO Reguler/Pengganti wajib memfilter `sales_order_id` agar stok `WH-FG` antar-SO tidak tertukar.
* **Parameter / Query Params:**
  * `?warehouse_code=WH-FG&item_id=1&sales_order_id=1`
  * `?warehouse_code=WH-DEFECT&item_id=1&reject_disposition=SIAP_JUAL_REJECT`
  * `?warehouse_code=WH-PROD&include_expiry_status=true`
* **Respons Sukses (`200 OK`):**
```json
{
  "warehouse_code": "WH-FG",
  "item_id": 1,
  "unit_base": "PCS",
  "sales_order_id": 1,
  "total_qty_on_hand": "960.0000",
  "details": [
    {
      "batch_id": 4,
      "batch_number": "BTH-FG-202612-001",
      "source_type": "IR_RECEIPT",
      "reject_disposition": "NONE",
      "location_code": "LOC-FG-A1",
      "expired_date": "2027-06-03",
      "age_status": "AKTIF",
      "qty_on_hand": "960.0000"
    }
  ]
}
```
* **Validasi & Kode Error:** `400`: `warehouse_code` tidak valid (`WH-RM|WH-PROD|WH-FG|WH-DEFECT`). `422` (`VAL-041`/`VAL-109`/`VAL-110`): dipakai konsumen untuk menolak SO-REJ atau DO yang melebihi `total_qty_on_hand`. Peringatan Stok Kurang pada form DO adalah peringatan tampilan dari perbandingan qty kirim dasar dengan `stock_fg_base` atau `stock_defect_base` pada API-04 sesuai tipe DO, bukan field atau kode error pada kontrak ini.
* **Relasi Tabel ERD v8:** Read: `stock_balances`, `batches`, `warehouses`, `warehouse_locations`, `items`, `units`.

---

#### API-16 - `GET /api/v1/inventory/stock-ledger`
* **Service Contract (CI4):** `StockLedgerQueryService::getStockCard(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D3 (PPIC, Production)` | Acuan: `UC-18, UC-29` / `FR-D2-03, FR-D2-04, FR-D2-14*`
* **Pemicu:** Saat PPIC Manager atau Production Staff membuka menu Kartu Stok / Dashboard Gudang (`UC-18`) atau mengekspornya ke PDF/CSV (`UC-29`, Tabel 2.4).
* **Tujuan & Perilaku Bisnis:** Menampilkan riwayat mutasi stok append-only (`RECEIVING_RM`, `SPBB_OUT_RM`, `SPBB_IN_PROD`, `PROD_CONSUME`, `IR_RECEIPT`, `RETURN_RECEIPT`, `DO_OUT`) beserta saldo berjalan tanpa akses langsung D3 ke tabel D2.
* **Parameter / Query Params:**
  `?item_id=2&warehouse_code=WH-PROD&start_date=2026-12-01&end_date=2026-12-31&age_status=NEAR_EXPIRY`
* **Respons Sukses (`200 OK`):**
```json
{
  "item_id": 2,
  "unit_base": "KG",
  "movements": [
    {
      "ledger_id": 6,
      "movement_type": "OUT",
      "warehouse_code": "WH-PROD",
      "batch_number": "BTH-RM-202612-001",
      "expired_date": "2026-12-20",
      "qty_change": "-253.0000",
      "running_balance": "2.0000",
      "reference_type": "PROD_CONSUME",
      "reference_number": "WO-202612-0001-L1",
      "created_at": "2026-12-02T12:00:00+07:00"
    }
  ]
}
```
* **Validasi & Kode Error:** `422` (`VAL-091`): `start_date > end_date`. `403` (`VAL-092`): hanya Warehouse Staff, PPIC Manager, dan Production Staff yang berwenang membaca Kartu Stok.
* **Relasi Tabel ERD v8:** Read: `stock_ledger`, `batches`, `warehouses`, `warehouse_locations`, `items`, `units`.

---

#### API-17 - `GET /api/v1/inventory/return-receipts`
* **Service Contract (CI4):** `ReturnReceiptQueryService::listPosted(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D4` | Acuan: `UC-23` / `FR-D4-10, VAL-108`
* **Pemicu:** Saat QC Inspector membuka antrean pembuatan IR Retur (`IRR-YYYYMM-XXXX`) pada `UC-23`.
* **Tujuan & Perilaku Bisnis:** Memastikan barang retur defect benar-benar telah diterima fisik di `WH-DEFECT` sebelum QC mencatat kondisi fisik 3 parameter dan menetapkan disposisi lanjutan atas batch baru hasil retur (`source_type = RETURN_RECEIPT`).
* **Parameter / Query Params:**
  `?sales_return_id=1&uninspected_only=true`
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "return_receipt_id": 1,
    "rr_number": "RR-202612-0001",
    "sales_return_id": 1,
    "receipt_date": "2026-12-06",
    "warehouse_code": "WH-DEFECT",
    "items": [
      {
        "return_receipt_item_id": 1,
        "item_id": 1,
        "source_batch_id": 4,
        "batch_id": 6,
        "batch_number": "BTH-RET-202612-001",
        "qty_received": "20.0000",
        "expired_date": "2027-06-03"
      }
    ]
  }
]
```
* **Validasi & Kode Error:** `404`/`422` (`VAL-108`): jika `return_receipt` belum ada, D4 menolak pembuatan IR Retur dengan pesan baku `VAL-108`.
* **Relasi Tabel ERD v8:** Read: `return_receipts`, `return_receipt_items`, `batches`, `warehouses`.

---

#### API-18 - `GET /api/v1/inventory/do-dispatch-allocations`
* **Service Contract (CI4):** `DispatchTraceService::getByDeliveryOrder(int $deliveryOrderId)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D2` | Konsumen: `D1, D4` | Acuan: `UC-17, UC-23` / `FR-D2-12, FR-D4-09`
* **Pemicu:** Saat QC Inspector memeriksa IR historis pada klaim retur (`UC-23`) dan saat penelusuran batch pengiriman DO.
* **Tujuan & Perilaku Bisnis:** Menghubungkan `delivery_order_id` dengan `batch_id` yang benar-benar dikirim (termasuk bila terjadi split batch) hingga ke `ir_receipts.inspection_report_id` asalnya, sehingga QC dapat memverifikasi klaim retur secara akurat tanpa foto/video.
* **Parameter / Query Params:**
  `?delivery_order_id=1`
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "delivery_order_item_id": 1,
    "item_id": 1,
    "batch_id": 4,
    "batch_number": "BTH-FG-202612-001",
    "location_code": "LOC-FG-A1",
    "expired_date": "2027-06-03",
    "qty_picked": "960.0000",
    "origin_inspection_report_id": 1
  }
]
```
* **Validasi & Kode Error:** `404`: DO belum pernah dikeluarkan oleh gudang (belum ada catatan picking).
* **Relasi Tabel ERD v8:** Read: `do_dispatch_allocations`, `batches`, `warehouse_locations`, `ir_receipt_items`, `ir_receipts`.

---

### C.3.4 Domain D3: Production

#### API-19 - `GET /api/v1/production/hpp-estimate`

Perlengkapan QC pada kontrak ini. Perlengkapan QC tidak dimasukkan ke estimated_hpp_per_unit karena takarannya tetap per pemeriksaan atau per batch. Respons membawa estimated_qc_consumable_standard_total, estimated_qc_consumable_reserve_total, estimated_qc_consumable_total, dan estimated_hpp_total_including_qc_consumables secara terpisah. Payload Master BOM membawa bagian qc_items per tahap berisi item_id, usage_basis PER_INSPECTION atau PER_BATCH, qty_standard, dan qty_reserve. Field qty_used, qty_consumed, dan qc_consumables pada payload Master BOM ditolak.

* **Service Contract (CI4):** `HppEstimateService::getLatestUnitHpp(int $itemFgId)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D1` | Acuan: `UC-07, UC-08` / `FR-D1-05, FR-D1-07, FR-D3-11`
* **Pemicu:** Saat Sales membuat/mengedit SO Reguler dan saat Manager SO melakukan rekalkulasi/approval SO.
* **Tujuan & Perilaku Bisnis:** Menjumlahkan biaya bahan baku fisik `RM` dan utilitas non-inventori `JASA` dari `bom_items` pada BOM berstatus `ACTIVE` dikali `item_standard_costs` aktif, tanpa tenaga kerja. `qty_per_unit` adalah takaran resep murni per 1 PCS. `reserve_pct` adalah persen cadangan Rework 0 sampai 100. `qty_reserve_per_unit` sama dengan `qty_per_unit` dikali `reserve_pct` dibagi 100. Item `JASA` selalu memakai cadangan 0 persen. `estimated_hpp_per_unit` adalah Plafon HPP per PCS termasuk cadangan. `estimated_hpp_recipe_per_unit` adalah HPP Resep Murni per PCS tanpa cadangan bahan. D1 mengalikan Plafon HPP dengan `conversion_factor_snapshot` satuan pesanan customer untuk pengaman harga.
* **Aturan Payload Master BOM Terkait:** Master BOM tidak mempunyai endpoint lintas domain baru. PPIC mengisi L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan. Setiap level membawa `qty_input_mode` bernilai persis `pcs` atau `batch`. Mode `batch` hanya untuk L1 sampai L3. Pada mode `batch`, `batch_qty` wajib berupa integer minimal 1 dan qty input tiap item dibagi `batch_qty`, dibulatkan empat desimal, lalu disimpan sebagai `qty_per_unit` per 1 PCS. `qty_input_mode` dan `batch_qty` hanya payload input dan tidak disimpan sebagai kolom baru. Setiap item membawa `reserve_pct` dan hasil `qty_reserve_per_unit`. Buat baru dan Buat Versi Baru BOM selalu menghasilkan `status = BELUM_DEFAULT` dan `is_active = false`. Versi baru tidak langsung menjadi Default. Notifikasi Master BOM Belum Jadi Default tampil untuk `ppic_manager` selama ada BOM `BELUM_DEFAULT`. PPIC menjadikan versi L1 sampai L3 itu Default Aktif berstatus `ACTIVE` dan `is_active = true`. Versi aktif lama untuk FG yang sama menjadi `status = INACTIVE` dan `is_active = false`. Versi yang sudah ada tidak diedit di tempat. Perubahan resep dibuat sebagai versi baru yang kembali belum jadi Default, dan versi lama tetap utuh. Input Tarif Overhead Utilitas Preset tidak dipakai lagi. Utilitas dicatat sebagai item `JASA` dan pemakaian aktualnya mengikuti aturan meter kumulatif pada C.1.
* **Parameter / Query Params:**
  `?item_fg_id=1`
* **Respons Sukses (`200 OK`):**
```json
{
  "item_fg_id": 1,
  "bom_header_id": 1,
  "bom_version": 1,
  "bom_status": "ACTIVE",
  "is_active": true,
  "net_weight_grams": "100.00",
  "unit_base": "PCS",
  "hpp_material_recipe_unit": "5500.00",
  "hpp_material_reserve_unit": "500.00",
  "hpp_material_unit": "6000.00",
  "hpp_overhead_jasa_unit": "1000.00",
  "estimated_hpp_recipe_per_unit": "6500.00",
  "estimated_hpp_per_unit": "7000.00",
  "calculated_at": "2026-12-01T10:15:00+07:00"
}
```
* **Validasi & Kode Error:** `404`/`422` (`VAL-056`/`VAL-032b`): FG belum memiliki Master BOM `ACTIVE`, BOM masih `BELUM_DEFAULT` atau sudah `INACTIVE`, atau ada komponen RM, JASA, dan Perlengkapan QC yang belum memiliki harga standar aktif. `reserve_pct` di luar 0 sampai 100 ditolak. Mode `batch` tanpa `batch_qty` integer minimal 1 ditolak. `500` (`VAL-042`): kegagalan panggilan membatalkan penyimpanan SO (rollback).
* **Relasi Tabel ERD v8:** Read: `bom_headers`, `bom_levels`, `bom_items`, `item_standard_costs`, `items`.

---

#### API-20 - `GET /api/v1/production/hpp-summary`

Perlengkapan QC pada kontrak ini. HPP Perlengkapan QC yang masuk rekap adalah qty terpakai nyata dikali snapshot harga dari wo_qc_consumable_usages. Alokasi yang belum terpakai dan sisa layak di WH-PROD tidak masuk HPP.

* **Service Contract (CI4):** `HppReportService::getPeriodSummary(string $startDate, string $endDate, ?int $itemFgId)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D1` | Acuan: `UC-26, UC-29` / `FR-D1-13, FR-D1-15*, FR-D3-08, FR-D3-11`
* **Pemicu:** Saat Manager SO / Manajemen membuka atau mengekspor (PDF/CSV) Laporan Laba Rugi di D1.
* **Tujuan & Perilaku Bisnis:** Mengembalikan rekapitulasi HPP historis yang sudah terkunci pada `wo_bom_snapshots` dan `pro_results` sehingga perubahan Master BOM atau harga standar di masa depan tidak menggeser angka Laba Rugi historis. Snapshot membawa `qty_recipe`, `qty_reserve`, dan `qty_required`. Cadangan yang benar benar terpakai masuk HPP. Sisa layak mengurangi HPP sebagai stok WH-PROD. Rekap mencakup biaya PRO Tambahan pengganti retur defect dari status retur `Approved` dan `Replacement In Progress`.
* **Parameter / Query Params:**
  `?start_date=2026-12-01&end_date=2026-12-31&item_fg_id=`
* **Respons Sukses (`200 OK`):**
```json
{
  "period": {
    "start": "2026-12-01",
    "end": "2026-12-31"
  },
  "total_qty_recipe": "2327.2727",
  "total_qty_reserve": "232.7273",
  "total_qty_required": "2560.0000",
  "total_hpp_recipe": "5610000.00",
  "total_hpp_reserve_used": "510000.00",
  "total_hpp_material": "6120000.00",
  "total_hpp_overhead_jasa": "1020000.00",
  "total_hpp_spbb_lanjutan": "80000.00",
  "total_hpp_leftover_deduction": "32000.00",
  "total_hpp_net": "7188000.00",
  "breakdown_by_pro": [
    {
      "pro_id": 1,
      "pro_number": "PRO-202612-0001",
      "pro_type": "TUNGGAL",
      "total_hpp": "7048000.00"
    },
    {
      "pro_id": 2,
      "pro_number": "PRO-202612-0002",
      "pro_type": "TAMBAHAN_RETUR",
      "total_hpp": "140000.00"
    }
  ]
}
```
* **Validasi & Kode Error:** `422` (`VAL-116`): `start_date > end_date`. `403` (`VAL-115`): Sales Staff dilarang mengakses Laporan Laba Rugi. `500` (`VAL-117`/`VAL-128`): kegagalan API membatalkan tampilan atau ekspor Laba Rugi. Nilai historis tidak dihitung ulang dari `qty_input_mode`, `batch_qty`, atau `reserve_pct` Master BOM terbaru karena snapshot WO sudah mengunci qty dan harga.
* **Relasi Tabel ERD v8:** Read: `production_orders`, `pro_results`, `pro_so_allocations`.

---

#### API-21 - `GET /api/v1/production/work-orders`

Perlengkapan QC pada kontrak ini. Daftar WO mengembalikan rm_bom_snapshots berisi RM saja. Detail WO mengembalikan bom_snapshots berisi seluruh snapshot termasuk Perlengkapan QC dengan usage_basis_snapshot, qty_recipe sebagai takaran standar, qty_reserve sebagai cadangan qty tetap, qty_additional, qty_consumed, dan qty_leftover.


**Field batch, variansi, dan cadangan.** Respons WO menyertakan `batch_number` BTH-PRO milik PRO, `qty_target`, `qty_output`, dan `variance_reason`. Baris snapshot bahan menyertakan `qty_recipe`, `qty_reserve`, `qty_reserve_used`, cadangan sisa, dan `qty_required`. WO hanya terdiri dari L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan. Sesudah Production Staff menyelesaikan satu tahap dan mencatat hasil jadi aktual, QC Inspector memeriksa seluruh hasil jadi batch tahap itu. Tahap berikutnya hanya dibuka sesudah tahap sebelumnya lulus QC. Bila tidak lulus, seluruh hasil tahap itu masuk Rework memakai cadangan WH-PROD dan diperiksa ulang sampai lulus. Sesudah L3 lulus QC, qty PRO Result sama dengan hasil jadi L3 yang lulus itu.
* **Service Contract (CI4):** `WorkOrderQueryService::listByFilter(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D2, D4` | Acuan: `UC-16, UC-20, UC-32` / `FR-D2-06, FR-D3-04, FR-D4-12*, FR-D4-15*`
* **Pemicu:** D2 menarik seluruh WO berstatus `Released` di awal PRO untuk diproses SPBB per WO. D4 menarik WO `Completed` dengan `qc_status=PENDING` atau `TIDAK_LULUS` untuk inspeksi QC Lini (`UC-32`).
* **Tujuan & Perilaku Bisnis:** Endpoint baca terpadu lintas konsumen (mendukung detail `GET /api/v1/production/work-orders/{id}`). Untuk D2, hanya mengembalikan baris `wo_bom_snapshots` bertipe `RM` yang relevan, melewati `JASA`, beserta `qty_recipe`, `qty_reserve`, `qty_required`, dan nilai netto setelah `qty_from_wh_prod`. L1 memakai `output_uom = KG` dan `output_item_name = WIP-L1 Keripik Kentang Tawar`. L2 memakai `output_uom = KG` dan `output_item_name = WIP-L2 Keripik Kentang Berbumbu`. L3 memakai `output_uom = PCS` dan nama item FG. Target L1 dan L2 dalam KG sama dengan qty target PRO dalam PCS dikali `net_weight_grams` dibagi 1000. Output L1 dan L2 boleh desimal KG. Output L3 wajib bilangan bulat PCS.
* **Parameter / Query Params:**
  * D2 SPBB: `?status=Released`
  * D4 UC-20: `?status=Completed&qc_status=PENDING`
  * D4 UC-32: `?status=Completed&qc_status=PENDING,TIDAK_LULUS`
  * Kesiapan pemeriksaan QC dibaca dari status WO Completed dan qc_status PENDING atau TIDAK_LULUS.
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "work_order_id": 1,
    "pro_id": 1,
    "pro_number": "PRO-202612-0001",
    "wo_number": "WO-202612-0001-L1",
    "wo_type": "L1",
    "level_name": "Penggorengan",
    "status": "Completed",
    "qc_status": "PENDING",
    "net_weight_grams": "100.00",
    "output_uom": "KG",
    "output_item_name": "WIP-L1 Keripik Kentang Tawar",
    "qty_target": "100.0000",
    "qty_output": "100.0000",
    
    
    "rm_bom_snapshots": [
      {
        "item_id": 2,
        "qty_recipe": "227.2727",
        "qty_reserve": "22.7273",
        "qty_reserve_used": "0.0000",
        "qty_reserve_remaining": "22.7273",
        "qty_required": "250.0000",
        "qty_from_wh_prod": "0.0000",
        "net_spbb_qty": "250.0000",
        "standard_cost_snapshot": "16000.00"
      }
    ]
  }
]
```
* **Validasi & Kode Error:** `400`: filter `status`, `wo_type`, atau `qc_status` tidak valid. Form pemeriksaan QC hanya dibuka untuk WO Completed dengan qc_status PENDING atau TIDAK_LULUS. Nilai `qty_required` wajib sama dengan `qty_recipe + qty_reserve`.
* **Relasi Tabel ERD v8:** Read: `work_orders`, `production_orders`, `wo_bom_snapshots`, `items`.

---

#### API-22 - `PATCH /api/v1/production/work-orders/{id}/qc-status`

Perlengkapan QC pada kontrak ini. Saat inspeksi, QC Inspector wajib mengisi qty terpakai nyata tiap Perlengkapan QC pada tahap itu, termasuk 0 bila tidak terpakai. Pemakaian itu mengurangi WH-PROD secara FEFO dan tercatat per inspeksi dan batch produksi BTH-PRO yang sama. Pemeriksaan ulang memakai cadangan yang ada. Bila cadangan dan sisa alokasi habis, SPBB Lanjutan diajukan dengan alasan dan notifikasi ke PPIC tanpa persetujuan PPIC, lalu Gudang mempostingnya sebelum inspeksi berikutnya dicatat. Production tidak mengisi pemakaian ini dan tidak melihat harga atau HPP. Payload membawa qc_consumables berisi baris wo_bom_snapshot_id, item_id, dan qty_used untuk tiap Perlengkapan QC pada snapshot WO, termasuk qty_used 0 bila tidak terpakai. Field harga, standard_cost, hpp, margin, dan subtotal_cost ditolak. Respons membawa batch_number, qty_output, variance_qty, qc_consumables hasil pencatatan beserta qty_standard, qty_used, qty_consumed_total, qty_leftover, qty_reserve_remaining, dan qty_allocation_remaining, serta wh_prod_qc_consume. Pencatatan menulis wo_qc_consumable_usages dan mengurangi WH-PROD lewat API-12.


**Pemeriksaan QC dan berat sampel.** Payload dan respons qc-status membawa qc_status lulus atau tidak lulus untuk seluruh batch tahap itu. Pada L3 payload juga membawa sample_weight_min_g dan sample_weight_avg_g. Hasil jadi, pemeriksaan QC, dan berat sampel. Target dan hasil tidak harus sama. Target L1 dan L2 dalam KG dan target L3 dalam PCS adalah sasaran, bukan nilai yang dipaksa sama dengan hasil. Production Staff mencatat hasil jadi aktual pada qty_output, yang boleh kurang atau lebih dari target, beserta alasan selisih pada variance_reason bila hasil jadi berbeda dari target. QC Inspector memeriksa seluruh hasil jadi batch pada tiap WO. Hasil pemeriksaan hanya lulus atau tidak lulus untuk seluruh batch tahap itu. Bila lulus, semua hasil jadi tahap itu lanjut ke tahap berikutnya. Bila tidak lulus, semua hasil tahap itu dikerjakan ulang (Rework) memakai cadangan WH-PROD, lalu diperiksa ulang sampai lulus. Reject hanya ditentukan pada Inspection Report akhir melalui qty accepted, hold, dan rejected, dan qty rejected masuk stok WH-DEFECT. Pada L3, QC Inspector mencatat berat sampel minimum sample_weight_min_g dan berat sampel rata-rata sample_weight_avg_g dalam gram. Berat sampel minimum standar adalah 100 gram sesuai berat bersih FG, rata-rata tidak boleh lebih kecil dari minimum. Berat sampel minimum di bawah standar tetap dicatat dan tidak mengubah hasil QC pilihan QC Inspector, lulus tetap lulus dan tidak lulus tetap tidak lulus.
* **Service Contract (CI4):** `WorkOrderQcGateService::updateQcStatus(int $woId, WoQcGateDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D4` | Acuan: `UC-12, UC-14, UC-32` / `FR-D3-06, FR-D4-15*`
* **Pemicu:** Dipanggil secara atomik dalam 1 DB Transaction oleh D4 setiap kali QC Inspector menyimpan inspeksi lini WO (`QCI-YYYYMM-XXXX`) untuk `L1`, `L2`, atau `L3`.
* **Tujuan & Perilaku Bisnis:** Mengunci alur eksekusi berjenjang `L1 -> QC L1 -> mulai L2 -> QC L2 -> mulai L3 -> QC L3 -> PRO Result` untuk tahap produksi. Seluruh WO L1 sampai L3 dapat dirilis dan diproses SPBB sekaligus di awal. Pemeriksaan QC pada satu WO hanya dilakukan sesudah WO tahap itu Completed. Hasil lulus membuka tahap berikutnya, hasil tidak lulus membuat seluruh hasil tahap itu masuk Rework memakai cadangan WH-PROD dan diperiksa ulang sampai lulus. PRO Result tetap menunggu L1, L2, dan L3 selesai dan lulus QC. Bila `qc_status = TIDAK_LULUS`, D3 mengubah status WO menjadi `Rework` dan memblokir aksi Mulai Eksekusi (`In Progress`) tahap selanjutnya hingga seluruh hasil tahap itu selesai dikerjakan ulang memakai cadangan WH-PROD dan inspeksi ulang (`check_sequence + 1`) mengirim `LULUS`.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-qci-202612-0001`
```json
{
  "wo_qc_inspection_id": 1,
  "inspection_number": "QCI-202612-0001",
  "wo_type": "L1",
  "output_uom": "KG",
  "output_item_name": "WIP-L1 Keripik Kentang Tawar",
  "check_sequence": 1,
  "qc_status": "LULUS",
  "sample_weight_min_g": null,
  "sample_weight_avg_g": null,
  "inspector_id": 7,
  "inspected_at": "2026-12-02T12:15:00+07:00",
  "notes": "Lulus seluruh parameter L1"
}
```
* **Respons Sukses (`200 OK`):**
```json
{
  "work_order_id": 1,
  "wo_number": "WO-202612-0001-L1",
  "qc_status": "LULUS",
  "output_uom": "KG",
  "output_item_name": "WIP-L1 Keripik Kentang Tawar",
  "next_stage_unlocked": "WO-202612-0001-L2"
}
```
* **Validasi & Kode Error:** `422` (`VAL-136`): WO belum berstatus `Completed` atau sudah berstatus `qc_status = LULUS`. `422` (`VAL-137`): `qc_status = TIDAK_LULUS` namun `notes` kosong. `422`: pemeriksaan QC ditolak bila WO tahap itu belum Completed. Pada L3, sample_weight_min_g di bawah 100 gram tetap dicatat dan tidak mengubah hasil QC pilihan QC Inspector, dan sample_weight_avg_g tidak boleh lebih kecil dari sample_weight_min_g.
* **Relasi Tabel ERD v8:** Write: `work_orders` (`qc_status`). Write Log: `master_log_activities` (`QC_PASS`/`QC_FAIL`).

---

#### API-23 - `PATCH /api/v1/production/work-orders/{id}/spbb-sync`
* **Service Contract (CI4):** `WorkOrderMaterialSyncService::syncPostedSpbb(int $woId, SpbbSyncDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D2` | Acuan: `UC-12, UC-13, UC-14, UC-16` / `FR-D3-06, FR-D3-08, BR-10, BR-17`
* **Pemicu:** Dipanggil secara atomik dalam 1 DB Transaction oleh D2 saat Warehouse Staff memposting dokumen SPBB (`AWAL` atau `LANJUTAN`).
* **Tujuan & Perilaku Bisnis:** Memastikan D3 mengetahui kebutuhan bahan WO telah terpenuhi sebagai syarat mulai eksekusi WO pada `VAL-061` dan syarat PRO Result, serta memperbarui `production_orders.total_hpp_spbb_lanjutan` dan `total_hpp` secara otomatis tanpa input manual untuk SPBB Lanjutan. Payload membawa `qty_recipe`, `qty_reserve`, dan `qty_required` dari snapshot. Bila SPBB Awal tidak diterbitkan karena kebutuhan tertutup penuh oleh WH-PROD, tidak ada sinkronisasi SPBB untuk level tersebut dan gate eksekusi tidak menahan WO. `PROD_CONSUME` tetap dicatat melalui API-12 sesudah WO selesai dan lulus QC.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-spbb-sync-2`
```json
{
  "spbb_id": 2,
  "spbb_number": "SPBB-202612-0002",
  "spbb_type": "LANJUTAN",
  "parent_spbb_id": 1,
  "posted_at": "2026-12-02T10:00:00+07:00",
  "items": [
    {
      "item_id": 2,
      "qty_recipe": "4.5455",
      "qty_reserve": "0.4545",
      "qty_required": "5.0000",
      "qty_issued": "5.0000",
      "standard_cost_snapshot": "16000.00",
      "subtotal_cost": "80000.00"
    }
  ]
}
```
* **Respons Sukses (`200 OK`):**
```json
{
  "pro_id": 1,
  "work_order_id": 1,
  "total_hpp_spbb_lanjutan": "80000.00",
  "updated_total_hpp": "7080000.00"
}
```
* **Validasi & Kode Error:** `409`: sinkronisasi `spbb_id` duplikat. `422`: PRO Result sudah dikunci sehingga SPBB Lanjutan tidak dapat lagi mengubah HPP PRO. SPBB `Draft` yang stoknya kurang belum membuka gate eksekusi sampai Gudang selesai restok dan memposting SPBB.
* **Relasi Tabel ERD v8:** Write: `production_orders` (`total_hpp_spbb_lanjutan`, `total_hpp`, `hpp_per_unit`). Read: `work_orders`, `pro_results`.

---

#### API-24 - `GET /api/v1/production/pro/{id}/so-allocations`
* **Service Contract (CI4):** `ProAllocationService::getOrderedAllocations(int $proId)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D2` | Acuan: `UC-17` / `FR-D2-10, BR-08`
* **Pemicu:** Saat Warehouse Staff membuka dan memposting IR Receipt (`UC-17`) atas PRO Tunggal, Konsolidasi, maupun Tambahan Retur.
* **Tujuan & Perilaku Bisnis:** Menentukan pembagian `qty_accepted` ke masing-masing `sales_order_id` di `WH-FG`. Untuk PRO Tambahan Retur, `sales_return_id` dapat berasal dari retur berstatus `Approved` atau `Replacement In Progress` selama sisa qty retur belum dialokasikan penuh ke PRO. Bila `qty_accepted < qty_target` pada PRO konsolidasi, pemenuhan didahulukan pada `priority_order` terkecil sebesar `(qty_allocated - qty_fulfilled)`.
* **Parameter / Path Param:** `{id} = pro_id` (atau query `?pro_result_id=1`)
* **Respons Sukses (`200 OK`):**
```json
{
  "pro_id": 1,
  "pro_number": "PRO-202612-0001",
  "pro_type": "TUNGGAL",
  "item_fg_id": 1,
  "allocations": [
    {
      "pro_so_allocation_id": 1,
      "sales_order_id": 1,
      "sales_order_item_id": 1,
      "sales_return_id": null,
      "sales_return_status": null,
      "priority_order": 1,
      "qty_allocated": "1000.0000",
      "qty_fulfilled": "0.0000",
      "qty_open": "1000.0000"
    }
  ]
}
```
* **Validasi & Kode Error:** `404`: PRO tidak ditemukan.
* **Relasi Tabel ERD v8:** Read: `production_orders`, `pro_so_allocations`.

---

#### API-25 - `PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment`
* **Service Contract (CI4):** `ProAllocationService::recordFulfillment(int $proId, FulfillmentDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D2` | Acuan: `UC-17` / `FR-D2-10, BR-08`
* **Pemicu:** Dipanggil secara atomik dalam 1 DB Transaction oleh D2 saat posting IR Receipt awal maupun IR Receipt hasil Release Hold.
* **Tujuan & Perilaku Bisnis:** Melacak pemenuhan setiap SO pada PRO konsolidasi agar sisa kekurangan (`qty_allocated - qty_fulfilled > 0`) terlihat jelas sebagai dasar pembuatan PRO Tambahan.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-fulfill-irrcv-1`
```json
{
  "ir_receipt_id": 1,
  "allocations": [
    {
      "pro_so_allocation_id": 1,
      "sales_order_id": 1,
      "qty_fulfilled_delta": "910.0000"
    }
  ]
}
```
* **Respons Sukses (`200 OK`):**
```json
{
  "pro_id": 1,
  "updated_allocations": [
    {
      "pro_so_allocation_id": 1,
      "qty_allocated": "1000.0000",
      "qty_fulfilled": "910.0000",
      "qty_remaining_to_fulfill": "90.0000"
    }
  ]
}
```
* **Validasi & Kode Error:** `409`: `Idempotency-Key` duplikat. `422`: `qty_fulfilled` baru melebihi `qty_allocated` (`chk_pro_alloc_fulf`).
* **Relasi Tabel ERD v8:** Write: `pro_so_allocations` (`qty_fulfilled`).

---

#### API-26 - `GET /api/v1/production/pro-results`

**Field PRO Result.** Respons menyertakan `batch_number` BTH-PRO yang sama dari rilis WO pertama sampai gudang, `qty_produced` dan `variance_reason`.
* **Service Contract (CI4):** `ProResultQueryService::listPendingQc(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D2, D4` | Acuan: `UC-14, UC-17, UC-21` / `FR-D3-10, FR-D4-01, BR-12`
* **Pemicu:** Saat QC Inspector membuka antrean PRO Result berstatus `Pending QC` untuk membuat IR akhir (`UC-21`) dan saat Gudang (D2) memverifikasi `pro_id` dari `pro_result_id` pada IR Receipt (`UC-17`).
* **Tujuan & Perilaku Bisnis:** Karena tabel `pro_results` hanya dimiliki oleh D3 (tidak diduplikasi di D4), endpoint ini menjadi sumber otoritatif untuk menampilkan antrean inspeksi akhir, memvalidasi `qty_inspected = qty_produced` (`BR-12`), serta menghubungkan `pro_result_id` ke `pro_id`. PRO Result selalu memakai PCS bilangan bulat dan hanya ada sesudah L1, L2, dan L3 selesai dan lulus QC.
* **Parameter / Query Params:**
  `?status=Pending%20QC`
  *(Detail satuan: `GET /api/v1/production/pro-results/{id}`)*
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "pro_result_id": 1,
    "pro_id": 1,
    "pro_number": "PRO-202612-0001",
    "pro_type": "TUNGGAL",
    "item_fg_id": 1,
    "net_weight_grams": "100.00",
    "output_uom": "PCS",
    "output_item_name": "Kentang Chips Original Gurih",
    "unit_base": "PCS",
    "qty_produced": "992.0000",
    "batch_number": "BTH-PRO-202612-000001",
    "variance_reason": "Hasil L3 yang lulus QC di bawah target PRO",
    "status": "Pending QC",
    "created_at": "2026-12-03T10:00:00+07:00"
  }
]
```
* **Validasi & Kode Error:** `400`: parameter `status` tidak valid (`Pending QC` | `Inspected`). `404`: `pro_result_id` tidak ditemukan. `qty_produced` wajib bernilai bilangan bulat PCS walaupun dikirim sebagai string desimal.
* **Relasi Tabel ERD v8:** Read: `pro_results`, `production_orders`, `items`, `units`.

---

#### API-27 - `PATCH /api/v1/production/pro-results/{id}/status`
* **Service Contract (CI4):** `ProResultService::markInspected(int $proResultId, int $irId)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D3` | Konsumen: `D4` | Acuan: `UC-21` / `FR-D3-10, FR-D4-01`
* **Pemicu:** Dipanggil secara atomik dalam 1 DB Transaction oleh D4 saat QC Inspector menyimpan Inspection Report akhir (`UC-21`).
* **Tujuan & Perilaku Bisnis:** Menutup status antrean `Pending QC` pada sisi Produksi (D3) agar satu PRO Result tidak lagi tersedia untuk pembuatan IR kedua (`BR-S05`).
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-prores-inspected-1`
```json
{
  "status": "Inspected",
  "inspection_report_id": 1,
  "ir_number": "IR-202612-0001"
}
```
* **Respons Sukses (`200 OK`):**
```json
{
  "pro_result_id": 1,
  "pro_id": 1,
  "previous_status": "Pending QC",
  "new_status": "Inspected"
}
```
* **Validasi & Kode Error:** `409` (`VAL-099`): `pro_results` sudah berstatus `Inspected`.
* **Relasi Tabel ERD v8:** Write: `pro_results` (`status`).

---

### C.3.5 Domain D4: Quality & Logistics

#### API-28 - `POST /api/v1/qc/pro-results`
* **Service Contract (CI4):** `QcQueueService::registerProResult(ProResultQueueDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D4` | Konsumen: `D3` | Acuan: `UC-14, UC-21` / `FR-D3-10, FR-D4-01, FR-D4-11`
* **Pemicu:** Dipanggil secara atomik dalam 1 DB Transaction saat Production Staff menyimpan PRO Result (`UC-14`) setelah seluruh WO L1, L2, dan L3 `Completed` dan `LULUS` QC. PRO Result hanya dibuat sesudah L3 lulus QC dan qty PRO Result sama dengan hasil jadi L3 yang lulus itu.
* **Tujuan & Perilaku Bisnis:** Memvalidasi kesiapan inspeksi akhir pada D4 (memastikan belum ada IR aktif untuk `pro_result_id` tersebut) dan memicu pemberitahuan antrean QC akhir pada Dashboard Status QC.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-prores-send-1`
```json
{
  "pro_result_id": 1,
  "pro_id": 1,
  "pro_number": "PRO-202612-0001",
  "pro_type": "TUNGGAL",
  "item_fg_id": 1,
  "net_weight_grams": "100.00",
  "output_uom": "PCS",
  "output_item_name": "Kentang Chips Original Gurih",
  "qty_produced": "1000.0000",
  "created_by": 5
}
```
* **Respons Sukses (`201 Created`):**
```json
{
  "pro_result_id": 1,
  "qc_queue_status": "Pending QC",
  "registered_at": "2026-12-03T10:00:00+07:00"
}
```
* **Validasi & Kode Error:** `409` (`VAL-071`): `pro_result_id` sudah terdaftar / sudah memiliki IR aktif. `422` (`VAL-070`): `qty_produced <= 0` atau bukan bilangan bulat PCS.
* **Relasi Tabel ERD v8:** Read/Check: `inspection_reports`. Write Log: `master_log_activities`.

---

#### API-29 - Nomor cadangan, endpoint tidak tersedia

Nomor API-29 dipertahankan agar penomoran kontrak lain tidak bergeser. Endpoint antrean WO QC tersendiri dan service khusus untuk nomor ini tidak tersedia pada implementasi saat ini, jadi nomor ini tidak boleh dipakai sebagai alamat pemanggilan dan tidak ada payload atau respons yang dijanjikan untuk nomor ini.

Antrean pemeriksaan QC memakai API-21, yaitu daftar WO dengan filter status Completed dan qc_status PENDING atau TIDAK_LULUS sesuai kebutuhan antrean awal atau pemeriksaan ulang. Detail WO untuk form inspeksi memakai detail WO pada keluarga API-21 dan membawa qc_consumables tanpa harga atau HPP. Riwayat inspeksi dan pencatatan hasil inspeksi, termasuk qty terpakai nyata Perlengkapan QC, memakai API-30. Jumlah penomoran kontrak tetap 33.

* **Pemilik / Konsumen / Acuan:** Pemilik nomor: `D4` | Konsumen: tidak ada sampai endpoint benar-benar dibuat | Acuan: `UC-16, UC-20, UC-32`
* **Relasi Tabel ERD v8:** Tidak ada relasi yang dilayani nomor ini. Data antrean dibaca dari `work_orders` dan `production_orders` melalui API-21.

---

#### API-30 - `GET /api/v1/qc/wo-inspections`

Perlengkapan QC pada kontrak ini. Setiap riwayat membawa qc_consumables dari wo_qc_consumable_usages berisi wo_bom_snapshot_id, item_id, item_code, item_name, unit_code, batch_number, usage_basis_snapshot, qty_standard, qty_used, dan created_at, tanpa harga. Pembuatan inspeksi memakai POST pada alamat yang sama dengan payload work_order_id, notes, parameters, dan qc_consumables berisi wo_bom_snapshot_id atau item_id beserta qty_used tiap Perlengkapan QC.


**Field inspeksi QC.** Respons inspeksi menyertakan result_status lulus atau tidak lulus untuk seluruh batch tahap itu. Pada L3 respons juga menyertakan sample_weight_min_g dan sample_weight_avg_g. Warna nomor dokumen D3 dibedakan agar mudah dikenali. Nomor IRR memakai latar badge #462C7D dengan teks putih. Nomor WO memakai latar badge #FE8504 dengan teks gelap #1F1300 agar tetap terbaca. Nomor BATCH memakai latar badge #533416 dengan teks putih. Kombinasi latar dan teks tersebut dipilih agar kontras dan nomor tetap jelas dibaca.
* **Service Contract (CI4):** `WoQcInspectionQueryService::listByWorkOrder(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D4` | Konsumen: `D3 (PPIC, Production)` | Acuan: `UC-12, UC-31, UC-32` / `FR-D4-14*, FR-D4-15*`
* **Pemicu:** Saat Production Staff atau PPIC Manager meninjau alasan kegagalan QC lini WO (`qc_status = TIDAK_LULUS`) untuk melakukan perbaikan sebelum inspeksi ulang (`check_sequence + 1`). Riwayat dibuat untuk tiap pemeriksaan WO L1, L2, dan L3, termasuk pemeriksaan ulang sesudah Rework.
* **Tujuan & Perilaku Bisnis:** Mengembalikan seluruh histori pengecekan (`check_sequence` 1, 2, dan seterusnya) lengkap dengan `output_uom`, `output_item_name`, nilai pengukuran per parameter dari `qc_parameters`, label lulus atau gagal, dan catatan temuan QC secara read-only sesuai matriks Tabel 2.3.
* **Parameter / Query Params:**
  `?work_order_id=1&pro_id=1`
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "wo_qc_inspection_id": 1,
    "inspection_number": "QCI-202612-0001",
    "work_order_id": 1,
    "wo_type": "L1",
    "output_uom": "KG",
    "output_item_name": "WIP-L1 Keripik Kentang Tawar",
    
    
    "check_sequence": 1,
    "result_status": "LULUS",
    "sample_weight_min_g": null,
    "sample_weight_avg_g": null,
    "notes": "Penggorengan L1 lulus suhu, kadar air, & warna",
    "inspected_at": "2026-12-02T12:15:00+07:00",
    "details": [
      {
        "parameter_code": "QCP-L1-01",
        "parameter_name": "Suhu Minyak Penggorengan",
        "measured_value": "172.50",
        "unit_label": "°C",
        "result_label": "Memenuhi Standar",
        "is_passed": true
      }
    ]
  }
]
```
* **Validasi & Kode Error:** `403` (`VAL-003`): hanya QC Inspector, PPIC Manager, dan Production Staff yang berwenang membaca riwayat QCI. Permintaan pembuatan inspeksi sebelum WO tahap itu Completed ditolak pada kontrak penulisan QC terkait dan tidak menghasilkan riwayat baru.
* **Relasi Tabel ERD v8:** Read: `wo_qc_inspections`, `wo_qc_inspection_details`, `qc_parameters`.

---

#### API-31 - `GET /api/v1/qc/inspection-reports`
* **Service Contract (CI4):** `InspectionReportQueryService::listOrGetEvidence(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D4` | Konsumen: `D1, D2` | Acuan: `UC-09, UC-17, UC-22, UC-23` / `FR-D1-12, FR-D2-09, FR-D4-09, BR-22b`
* **Pemicu:** D2 menarik `?pending_receipt=true` (mencakup IR awal dan `ir_hold_resolutions` yang belum diposting), D1/D2 menarik detail `GET /api/v1/qc/inspection-reports/{id}` untuk Dokumen Bukti IR.
* **Tujuan & Perilaku Bisnis:** Mengembalikan nomor IR, hasil 3 parameter baku (Kerapatan Segel, Berat per Pak >= 100g, Visual Kemasan & Integritas Gas), rincian `ir_parameter_results`, pembagian qty Accepted, Hold, dan Rejected, `net_weight_grams` target item FG, `hold_notes`, serta daftar `ir_hold_resolutions`. Field hasil ukur `net_weight_gram` tetap dibedakan dari `net_weight_grams` master item.
* **Parameter / Query Params / Path:**
  * Antrean D2: `?pending_receipt=true`
  * Bukti IR D1 / Detail: `GET /api/v1/qc/inspection-reports/{id}`
* **Respons Sukses (`200 OK`):**
```json
{
  "inspection_report_id": 1,
  "ir_number": "IR-202612-0001",
  "pro_result_id": 1,
  "net_weight_grams": "100.00",
  "output_uom": "PCS",
  "seal_integrity": "LULUS",
  "net_weight_gram": "102.50",
  "net_weight_status": "MEMENUHI_STANDAR",
  "packaging_gas_integrity": "OK",
  "qty_inspected": "1000.0000",
  "qty_accepted": "910.0000",
  "qty_hold": "50.0000",
  "qty_rejected": "40.0000",
  "hold_notes": "50 pcs tekanan gas kurang kencang",
  "status": "Closed",
  "hold_resolutions": [
    {
      "hold_resolution_id": 1,
      "resolution_type": "RELEASE_ACCEPTED",
      "qty_resolved": "50.0000"
    }
  ]
}
```
* **Validasi & Kode Error:** `404`: dokumen IR tidak ditemukan.
* **Relasi Tabel ERD v8:** Read: `inspection_reports`, `ir_parameter_results`, `qc_parameters`, `ir_hold_resolutions`.

---

#### API-32 - `GET /api/v1/delivery-orders`
* **Service Contract (CI4):** `DeliveryOrderQueryService::listByStatus(array $filter)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D4` | Konsumen: `D1, D2` | Acuan: `UC-09, UC-19` / `FR-D1-11, FR-D2-12, FR-D4-08`
* **Pemicu:** D2 menarik `?status=Siap Kirim` untuk pengeluaran fisik, D1 menarik `?status=Diterima` (dan `GET /api/v1/delivery-orders/{id}`) untuk validasi pengajuan retur <= 24 jam.
* **Tujuan & Perilaku Bisnis:** Menyediakan detail pengiriman Multi-Satuan (`unit_id`, `conversion_factor_snapshot`, `qty_delivered`, `qty_delivered_base`), tipe DO (`REGULER`, `REJECT`, dan `PENGGANTI`), `sales_return_id`, `is_billable`, dan timestamp `received_at`. Kontrak ini tidak membawa stok DO. Stok Tersedia pada form DO berasal dari `stock_fg`, `stock_fg_base`, `stock_defect`, dan `stock_defect_base` pada item daftar SO terbuka API-04. Form DO membandingkan qty kirim dasar dengan `stock_fg_base` untuk DO Reguler dan DO Pengganti atau `stock_defect_base` untuk DO-REJ, lalu menampilkan peringatan Stok Kurang bila qty kirim dasar melebihi stok tersebut.
* **Parameter / Query Params:**
  * D2 Barang Keluar: `?status=Siap%20Kirim`
  * D1 Form Retur: `?status=Diterima&within_24h=true` *(detail: `GET /api/v1/delivery-orders/{id}`)*
* **Respons Sukses (`200 OK`):**
```json
[
  {
    "delivery_order_id": 1,
    "do_number": "DO-202612-0001",
    "do_type": "REGULER",
    "sales_order_id": 1,
    "sales_return_id": null,
    "is_billable": true,
    "status": "Diterima",
    "received_at": "2026-12-05T10:00:00+07:00",
    "items": [
      {
        "delivery_order_item_id": 1,
        "sales_order_item_id": 1,
        "item_id": 1,
        "unit_id": 6,
        "unit_code": "DUS",
        "conversion_factor_snapshot": "40.0000",
        "qty_delivered": "24.0000",
        "qty_delivered_base": "960.0000"
      }
    ]
  }
]
```
* **Validasi & Kode Error:** `400`: nilai `status` tidak valid (`Siap Kirim|Kirim|Diterima`). `422` (`VAL-047`/`VAL-048`): D1 menolak retur jika `status != Diterima` atau waktu pengajuan > 24 jam dari `received_at`. Peringatan Stok Kurang pada form DO hanya peringatan tampilan berdasarkan stok API-04, bukan field atau kode error pada respons ini.
* **Relasi Tabel ERD v8:** Read: `delivery_orders`, `delivery_order_items`, `units`, `items`.

---

#### API-33 - `PATCH /api/v1/delivery-orders/{id}/status`
* **Service Contract (CI4):** `DeliveryOrderDispatchService::markDispatched(int $doId, DispatchDTO $dto)`
* **Pemilik / Konsumen / Acuan:** Pemilik: `D4` | Konsumen: `D2` | Acuan: `UC-19` / `FR-D2-12, FR-D2-13, BR-S08`
* **Pemicu:** Dipanggil secara atomik dalam 1 DB Transaction oleh D2 saat Warehouse Staff memposting Barang Keluar DO (`UC-19`).
* **Tujuan & Perilaku Bisnis:** Menutup fase `Siap Kirim` pada DO Reguler, DO-REJ, maupun DO Pengganti, mencatat `dispatched_by` dan `dispatched_at`, serta membuka fase Konfirmasi Diterima (`UC-25`) bagi Logistics Staff. Sebelum status berubah, saldo WH-FG atau WH-DEFECT yang relevan dicek ulang agar peringatan tampilan Stok Kurang pada form DO tidak berubah menjadi pengiriman melebihi stok.
* **Parameter / Request Payload:**
  Header: `Idempotency-Key: idem-do-dispatch-1`
```json
{
  "target_status": "Kirim",
  "dispatched_by": 6,
  "dispatched_at": "2026-12-04T09:00:00+07:00"
}
```
* **Respons Sukses (`200 OK`):**
```json
{
  "delivery_order_id": 1,
  "do_number": "DO-202612-0001",
  "previous_status": "Siap Kirim",
  "new_status": "Kirim",
  "dispatched_at": "2026-12-04T09:00:00+07:00"
}
```
* **Validasi & Kode Error:** `409` (`VAL-093`): DO sudah berstatus `Kirim` atau `Diterima` (anti double-posting). `422`: `target_status` selain `Kirim` melalui endpoint gudang, atau qty kirim dasar melebihi saldo WH-FG untuk DO Reguler dan DO Pengganti atau melebihi saldo WH-DEFECT siap jual reject untuk DO-REJ. Konfirmasi `Diterima` dilakukan internal D4 oleh Logistics Staff pada `UC-25`.
* **Relasi Tabel ERD v8:** Write: `delivery_orders` (`status`, `dispatched_by`, `dispatched_at`). Write Log: `master_log_activities` (`DISPATCH`).

---

## C.4 Matriks Ketertelusuran Kontrak API terhadap Relasi Lintas Domain ERD v8

Tabel C.4 membuktikan bahwa seluruh **30 relasi logis antar-domain (`Ref api_*`)** yang didefinisikan pada `ERD_Schema_v8_2.txt` serta layanan penomoran dokumen dan log lintas domain telah 100% tercakup oleh 33 kontrak API pada lampiran ini.

### Tabel C.4 Pemetaan Relasi Lintas Domain ERD v8 (29 Ref) ke Kontrak API v1

| Jalur Integrasi | Nama Relasi Logis ERD v8 | Tabel Sumber -> Tabel Tujuan | Kontrak API |
| :--- | :--- | :--- | :--- |
| **D1 <-> D4 (Retur & Bukti IR)** | `api_ret_do`, `api_reti_doi`, `api_ret_ir_evidence` | `sales_returns` / `sales_return_items` -> `delivery_orders`, `delivery_order_items`, `inspection_reports` | API-07, API-31, API-32 |
| **D3 <-> D1 (PRO & PRO Tambahan)** | `api_pro_alloc_so`, `api_pro_alloc_soi`, `api_pro_alloc_ret` | `pro_so_allocations` -> `sales_orders`, `sales_order_items`, `sales_returns` | API-04, API-06 |
| **D2 <-> D3 (SPBB, WH-PROD & Akses Baca D2)** | `api_spbb_pro`, `api_spbb_wo` (+ read-only master/ledger) | `spbb_documents` -> `production_orders`, `work_orders`, `warehouses`, `warehouse_locations`, `stock_ledger` -> D3 (read-only) | API-08, API-09, API-10, API-11, API-12, API-16, API-21, API-23 |
| **D4 <-> D3 (QC Lini WO & IR)** | `api_wo_qci_pro`, `api_wo_qci_wo`, `api_ir_pro_result` | `wo_qc_inspections`, `wo_qc_consumable_usages`, `inspection_reports` -> `production_orders`, `work_orders`, `pro_results` | API-21, API-22, API-26, API-27, API-28, API-30 |
| **D2 <-> D4 & D1 (IR Receipt & Alokasi SO)** | `api_ir_rcv_ir`, `api_ir_rcv_hold`, `api_ir_rcvi_so` | `ir_receipts` / `ir_receipt_items` -> `inspection_reports`, `ir_hold_resolutions`, `sales_orders` | API-13, API-24, API-25, API-31 |
| **D2 <-> D1 (Return Receipt)** | `api_rr_ret`, `api_rri_reti` | `return_receipts` / `return_receipt_items` -> `sales_returns`, `sales_return_items` | API-05, API-06, API-07 |
| **D2 <-> D4 & D1 (DO Picking, Balances & Ledger)** | `api_do_alloc_do`, `api_do_alloc_doi`, `api_do_alloc_so`, `api_bal_so`, `api_ledger_so` | `do_dispatch_allocations`, `stock_balances`, `stock_ledger` -> `delivery_orders`, `delivery_order_items`, `sales_orders` | API-05, API-15, API-16, API-18, API-32, API-33 |
| **D4 <-> D2 & D1 (IR Retur, Disposisi Reject & DO)** | `api_ret_ir_ret`, `api_ret_ir_rr`, `api_rej_disp_batch`, `api_do_so`, `api_do_ret`, `api_doi_soi` | `return_inspections`, `reject_dispositions`, `delivery_orders` / items -> `sales_returns`, `return_receipts`, `batches`, `sales_orders` / items | API-04, API-06, API-14, API-15, API-17 |
| **Core SYS <-> D1..D4 (Audit Trail & Penomoran)** | `api_log_parent_spbb` (+ `document_sequences`) | `master_log_activities.parent_spbb_id` -> `spbb_documents`, `document_sequences` -> seluruh dokumen D1..D4 | API-01, API-02, API-03 |

Catatan sinkronisasi 17 Desember 2026: status Master BOM, `reserve_pct`, `qty_reserve_per_unit`, `net_weight_grams`, `output_uom`, dan `output_item_name` adalah field D3 yang dibawa melalui API-19 sampai API-23 dan API-30. Field tersebut tidak menambah relasi lintas domain atau endpoint baru. Laporan penjualan dan laporan status pemenuhan SO adalah route web D1 dan tidak menambah kontrak API.
