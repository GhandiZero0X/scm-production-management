# PT Jatim Food Nusantara
## Produksi Snack Kentang
### Enterprise Supply Chain Management (SCM) & Production Management System
#### Software Requirements Specification (SRS)

| Atribut | Keterangan |
| :--- | :--- |
| **Prepared by** | Tim Magang IT |
| **Prepared for** | Manajemen PT Jatim Food Nusantara |
| **Date Submitted** | 16 Desember 2026 |
| **Document Number** | SRS-SCMPROD-001 |
| **Version** | v12 |
| **Revised from** | v11 |
| **Last Updated** | 16 Desember 2026 |
| **Creation Date** | 7 Desember 2026 |
| **Cakupan Dokumen** | 32 UC, 65 FR, 28 NFR, 35 BR, 180 test case, 53 tabel, 33 kontrak API |

---

### Catatan Revisi v12 (dari v11): Rilis PRO serentak, antrean SPBB seluruh WO di awal (per WO), dan pemisahan gatekeeper QC ke tahap eksekusi

| Bagian yang Direvisi | Revisi |
| :--- | :--- |
| **Alur Rilis PRO & SPBB Awal (2.2, FR-D2-06, FR-D2-08, FR-D3-05, FR-D3-06, UC-11, UC-12, UC-16)** | Pembuatan 1 PRO membentuk seluruh WO (`L1`, `L2`, `L3`, `WO-QC`) berstatus `Draft`. Saat Production Staff merilis PRO/seluruh WO di awal, sistem mengecek stok RM gabungan (`WH-PROD` + `WH-RM`) seluruh WO sekaligus (alokasi sisa aktif `WH-PROD` berurutan `L1 -> L2 -> L3` dalam 1 DB Transaction), mengubah WO yang stoknya cukup menjadi `Released` (kurang $\rightarrow$ `Pending Material`), dan langsung menampilkan antrean SPBB Awal seluruh WO ke Gudang untuk dikirim **per WO** ke `WH-PROD`. |
| **Gatekeeper QC Berpindah ke Tahap Eksekusi (FR-D3-06, FR-D4-15*, UC-12, UC-32, VAL-061, BR-18c, BR-18d)** | Inspeksi QC *in-process* (`UC-32`) tetap wajib di setiap lini WO (`L1`, `L2`, `L3`, `WO-QC`), tetapi pemblokirannya dipindahkan dari aksi *Release WO* ke aksi **Mulai Eksekusi (`In Progress`)** WO tahap berikutnya dan input `PRO Result`. Bahan seluruh WO sudah siap di `WH-PROD` sejak awal, sementara pengerjaan tetap berjalan berjenjang (`L1 -> QC L1 LULUS -> mulai L2 -> QC L2 LULUS -> mulai L3 -> QC L3 LULUS -> mulai WO-QC -> QC WO-QC LULUS -> PRO Result`). |
| **Kebutuhan WO-QC (FR-D4-12*, UC-20, VAL-098)** | Kebutuhan `QC_CONSUMABLE` pada `WO-QC` dapat terisi dari Master BOM Level 4 maupun disesuaikan QC Inspector pada `wo_qc_requirements` sebelum `WO-QC` dirilis di awal (terkunci setelah `Released` untuk dasar SPBB `WO_QC`). |
| **Diagram Alur Kerja (5.4) & Kontrak API (Lampiran C)** | Narasi alur kerja (`5.4.4`, `5.4.8`, `5.4.9`) dan kontrak integrasi (`Lampiran C` — 33 kontrak selaras dengan `kontrak_api_pt_jatim_food_nusantara_v4.md`) diselaraskan agar seluruh WO dirilis dan diproses SPBB per WO di awal, sementara gatekeeper QC menahan transisi `Released -> In Progress` tahap berikutnya. |
| **Validasi, Business Rules & Test Case (Bab 6, 7, Lampiran B)** | Penyesuaian `VAL-060`, `VAL-061`, `VAL-062`, `VAL-081`, `BR-18c`, `BR-18d`, serta skenario uji `TC-D2-06-2`, `TC-D2-06-3`, `TC-D3-06-1`, `TC-D3-06-2`, `TC-D3-06-2a`, dan `TC-D4-15-1..3`. |
| **Pembersihan Duplikasi Redaksi & Konsistensi ERD (53 Tabel)** | Membersihkan duplikasi paragraf sisa v11 pada `FR-D3-07`, `FR-D3-08`, `UC-12`, `UC-14`, dan `TC-D3-04-2`. Struktur 53 tabel dan 29 relasi logis ERD v8 tetap utuh tanpa perubahan kolom atau constraint. |

---

## 1. Pendahuluan

### 1.1 Tujuan Dokumen
Dokumen Spesifikasi Kebutuhan Perangkat Lunak (*Software Requirements Specification*, SRS) ini mendeskripsikan kebutuhan fungsional, kebutuhan nonfungsional, dan perilaku sistem dari **Enterprise Supply Chain Management (SCM) & Production Management System** milik PT Jatim Food Nusantara. Dokumen ini menerjemahkan kebutuhan bisnis pada *Business Requirements Document* (BRD) versi 1.1 menjadi spesifikasi yang dapat dirancang, dikembangkan, dan diuji.

Dokumen ini menjadi acuan bersama bagi tim pengembang, penguji, dan pihak perusahaan dalam memahami batas serta perilaku sistem yang dibangun. Dokumen ini juga menjadi dasar penyusunan desain sistem, skenario pengujian, dan evaluasi hasil pengembangan.

### 1.2 Ruang Lingkup Produk
Produk yang dispesifikasikan bernama **Sistem SCM & Production PT Jatim Food Nusantara**. Sistem berbasis web ini mengintegrasikan proses *Make-to-Order* (MTO) produksi snack kentang secara *end-to-end*, mulai dari Sales Order, produksi, pengendalian mutu (QC), pergudangan, pengiriman, hingga retur dan penggantian barang. Sistem dibangun sebagai prototype/MVP terbatas yang teruji dan terdokumentasi, bukan sistem siap go-live produksi.

Sistem mencakup empat domain berikut:
1. **D1, Sales & Procurement**: master satuan, konversi satuan jual (Pack/Dus/Karton/Pallet), customer dan item terpadu (`FG`, `RM`, `JASA`, `QC_CONSUMABLE`), skema diskon bertingkat (1 tabel), harga khusus Reject, Sales Order (Reguler dan Reject), retur penjualan, Laporan Penjualan dan Laba Rugi, ekspor laporan/master/dokumen (CSV/PDF), Auth/RBAC, serta Master Log Activity.
2. **D2, Warehouse & Inventory**: Receiving bahan baku, Batch/Lot dan `expired_date`, monitoring umur stok, SPBB dengan prioritas FEFO, IR Receipt, Return Receipt, pengeluaran barang untuk DO, Stock Ledger, dan Kartu Stok.
3. **D3, Production**: Master Harga Standar Item (`RM` & `JASA` utilitas listrik, air, gas dalam satu tabel `item_standard_costs`), Master BOM per level (bahan baku fisik `RM` yang takarannya sudah dilebihkan sebagai cadangan perbaikan QC & utilitas `JASA` dalam satu tabel `bom_items`), Preset Overhead Utilitas, Production Order (PRO), Work Order (WO) berlevel dengan rilis serentak di awal dan gatekeeper kelulusan QC pada tahap eksekusi setiap lini, perhitungan HPP beserta snapshot-nya (`wo_bom_snapshots`), dan PRO Result.
4. **D4, Quality & Logistics**: Master Parameter QC (`qc_parameters`), inspeksi QC in-process wajib di setiap lini WO (L1, L2, L3, dan WO-QC), Inspection Report akhir 3 parameter mutu baku (Kerapatan Segel, Berat per Pak $\ge 100$ gram, dan Visual Kemasan & Integritas Gas), penyelesaian Hold, disposisi barang Reject, Delivery Order (Reguler, Reject, dan Pengganti sesuai satuan pesanan), pencatatan `received_at`, serta verifikasi retur.

**Manfaat yang diharapkan:**
- (a) Margin penjualan terjaga melalui Pengaman HPP 3 Zona;
- (b) Stok dapat ditelusuri per Batch/Lot dan dikeluarkan dengan prinsip FEFO sehingga dead stock berkurang;
- (c) HPP dihitung otomatis per level dan tersimpan sebagai snapshot historis;
- (d) Barang Hold dan Rejected tidak bercampur dengan stok jual reguler;
- (e) Seluruh aktivitas tercatat dalam audit trail terpusat;
- (f) Laporan, daftar data master, serta dokumen operasional (SPBB, IR, dan DO/surat jalan) dapat diekspor ke format CSV dan/atau PDF sesuai hak akses peran dan tercatat dalam audit trail.

**Di luar ruang lingkup:** modul PR/PO (backlog fase 2), PPN/PPh, invoicing dan piutang, pembatalan SO, klaim retur di atas 24 jam, Incoming QC, stock opname, penjadwalan kapasitas mesin, perhitungan biaya tenaga kerja, scrap disposal, serta manajemen armada pengiriman. Perbaikan WO yang gagal QC (Rework) memakai bahan yang sudah dilebihkan di Master BOM masuk dalam cakupan sistem.

### 1.3 Target Pembaca dan Gambaran Dokumen

**Tabel 1.1 Target Pembaca Dokumen**

| Pembaca | Kepentingan terhadap Dokumen | Bagian yang Dianjurkan |
| :--- | :--- | :--- |
| Tim pengembang (D1 sampai D4) | Memahami fungsi, batasan, dan aturan sistem sebagai dasar perancangan dan implementasi | Seluruh bab |
| Penguji (QA) | Menyusun skenario dan kasus uji berdasarkan kebutuhan dan perilaku sistem | Bab 3, 4, dan 5 |
| Pembimbing dan pihak perusahaan | Memastikan kebutuhan bisnis telah tercakup dan disetujui | Bab 1, 2, dan 5 |
| Pengguna akhir (calon pengguna sistem) | Memahami peran dan hak akses masing-masing | Bab 2 dan 5 |

Dokumen ini disusun dalam tujuh bab dan tiga lampiran:
- **Bab 1 Pendahuluan**: tujuan, ruang lingkup produk, target pembaca, serta definisi istilah.
- **Bab 2 Deskripsi Umum**: perspektif produk, fungsi produk, serta aktor beserta matriks hak aksesnya.
- **Bab 3 Kebutuhan Fungsional**: daftar fungsi yang wajib disediakan sistem per modul.
- **Bab 4 Kebutuhan Nonfungsional**: keamanan, integritas data, keandalan, arsitektur, kegunaan, kinerja, serta pengujian dan dokumentasi.
- **Bab 5 Kebutuhan Perilaku Sistem**: use case diagram, daftar use case, spesifikasi use case, dan alur kerja sistem.
- **Bab 6 Aturan Validasi Input dan Pesan Kesalahan**: daftar aturan validasi sisi server beserta pesan kesalahan baku.
- **Bab 7 Pemetaan Requirement**: matriks ketertelusuran kebutuhan fungsional (FR), use case (UC), aturan bisnis (BR), fitur, dan skenario pengujian.
- **Lampiran A ERD dan Data Dictionary**: diagram relasi entitas (53 tabel) dan kamus data lengkap.
- **Lampiran B Test Case**: 180 skenario pengujian fungsional dan aturan bisnis beserta langkah uji dan hasil yang diharapkan.
- **Lampiran C Kontrak Integrasi Service Contract & REST API v1 Antar-Domain**: 33 kontrak integrasi lintas domain (selaras dengan `kontrak_api_pt_jatim_food_nusantara_v4.md`).

### 1.4 Definisi, Akronim, dan Singkatan

**Tabel 1.2 Definisi, Akronim, dan Singkatan**

| Istilah | Definisi |
| :--- | :--- |
| **SRS** | Software Requirements Specification, dokumen spesifikasi kebutuhan perangkat lunak |
| **BRD** | Business Requirements Document, dokumen kebutuhan bisnis yang menjadi dasar SRS ini |
| **MVP** | Minimum Viable Product, prototype terbatas yang teruji dan terdokumentasi |
| **MTO** | Make-to-Order, produksi baru dimulai setelah SO disetujui |
| **SCM** | Supply Chain Management |
| **FG** | Finished Goods, barang jadi (snack kentang) |
| **RM** | Raw Material, bahan baku |
| **SO** | Sales Order, pesanan penjualan (`SO-YYYYMM-XXXX`) |
| **SO-REJ** | Sales Order khusus penjualan barang Reject (`SO-REJ-YYYYMM-XXXX`) |
| **RET** | Form Pengajuan Retur berbasis DO (`RET-YYYYMM-XXXX`) |
| **RR** | Return Receipt, penerimaan fisik barang retur defect ke WH-DEFECT (`RR-YYYYMM-XXXX`) |
| **PRO** | Production Order, perintah produksi dari satu SO atau konsolidasi beberapa SO |
| **PRO Tambahan** | PRO untuk memproduksi barang pengganti retur defect atau sisa SO |
| **PRO Result** | Hasil akhir produksi berstatus Pending QC setelah seluruh WO Completed dan lulus QC |
| **WO** | Work Order, perintah kerja per level produksi (L1 Penggorengan, L2 Pembumbuan, L3 Pengemasan) |
| **WO-QC** | Work Order untuk kebutuhan inspeksi mutu |
| **BOM** | Bill of Materials, resep standar produk beserta takaran bahan per unit, takaran bahan fisiknya sudah dilebihkan sebagai cadangan perbaikan bila QC tidak lulus |
| **HPP** | Harga Pokok Produksi, yaitu material BOM ditambah Preset Overhead Utilitas (tanpa tenaga kerja) |
| **Preset Overhead Utilitas** | Tarif biaya utilitas (item bertipe `JASA`: listrik, air, dan gas; tanpa tenaga kerja) per unit dasar FG per Level WO yang dihitung otomatis dari rincian pemakaian `bom_items[item_type=JASA] × harga standar aktif item_standard_costs` |
| **Master Item Terpadu & Item Lain-Lain (Tipe JASA)** | Master identitas item tunggal pada tabel `items` (`FG`, `RM`, `JASA`, `QC_CONSUMABLE`). Item lain-lain/utilitas (listrik, air, gas) menggunakan `item_type = JASA` tanpa kolom harga, bersifat non-inventori (tidak masuk gudang WH-RM/SPBB/Stock Ledger), dan langsung masuk perhitungan BOM & HPP D3 |
| **Master Harga Standar Item (RM & JASA)** | Master harga/tarif standar per satuan dasar untuk bahan baku (`RM`) sekaligus utilitas/jasa (`JASA`: listrik, air, gas) dalam satu tabel `item_standard_costs`, dikelola pada UC-30 |
| **Snapshot HPP** | Salinan nilai BOM (bahan baku fisik RM & utilitas JASA) dan harga/tarif standar aktif pada transaksi PRO/WO (tabel `wo_bom_snapshots`) agar HPP historis tidak berubah |
| **Floor Price** | Batas bawah harga jual = $\text{HPP per Unit} \times (1 + \text{Margin Minimum})$, dengan $\text{Margin Jual Standar} \ge \text{Margin Minimum}$ |
| **Pengaman HPP 3 Zona** | Validasi harga netto terhadap HPP dan Floor Price: Zona Aman, Zona Peringatan, Zona Bahaya |
| **Auto-Cap** | Aksi Zona Bahaya yang memangkas diskon otomatis ke Diskon Maksimal Aman |
| **Hard Block** | Aksi Zona Bahaya yang menolak transaksi hingga diskon disesuaikan |
| **Graduated Tier (Progresif)** | Diskon bertingkat yang hanya berlaku pada unit di tiap lapisan tier |
| **Near-Expiry** | Status batch bahan baku (WH-RM maupun sisa bahan baku di WH-PROD) dengan sisa umur $\le 14$ hari sebagai peringatan prioritas FEFO pada Dashboard Gudang (D2) dan Halaman Produksi (D3) |
| **Sisa Bahan Baku WH-PROD** | Sisa bahan baku layak pakai hasil eksekusi WO yang tetap mengendap di Gudang Produksi (WH-PROD) membawa Batch/Lot dan `expired_date` asli, menjadi pengurang HPP PRO sebelum PRO Result dikunci, serta otomatis memotong kebutuhan SPBB PRO berikutnya secara FEFO |
| **FEFO** | First Expired, First Out, prinsip pengeluaran stok dengan kedaluwarsa terdekat lebih dahulu |
| **Batch/Lot** | Nomor kelompok bahan atau produk yang unik untuk penelusuran dan pengurutan FEFO |
| **expired_date** | Tanggal kedaluwarsa pada Batch/Lot |
| **Dead Stock** | Stok yang tidak terpakai hingga kedaluwarsa |
| **SPBB** | Surat permintaan/pengeluaran bahan baku dari gudang ke produksi |
| **WH-RM, WH-PROD, WH-FG, WH-DEFECT** | Gudang bahan baku, gudang produksi, gudang barang jadi, dan gudang barang cacat/reject |
| **Stock Ledger** | Catatan append-only seluruh mutasi stok IN/OUT yang diperbarui secara atomik bersama Stock Balances sebagai acuan saldo dan Kartu Stok |
| **Stock Balances** | Tabel ringkasan saldo stok per (item, gudang, lokasi, batch, `so_id`) yang dikunci dengan `SELECT ... FOR UPDATE` saat posting mutasi untuk mencegah race condition saldo minus |
| **Kartu Stok** | Tampilan riwayat mutasi dan saldo stok yang bersumber dari Stock Ledger |
| **IR** | Inspection Report, hasil inspeksi QC dengan pembagian Accepted, Hold, dan Rejected |
| **IR Receipt** | Penerimaan hasil IR oleh gudang: Accepted ke WH-FG, Rejected ke WH-DEFECT, Hold tidak diposting |
| **IR Retur** | Inspection Report atas barang fisik retur |
| **DO** | Delivery Order, dokumen pengiriman barang jadi ke customer |
| **DO-REJ** | Delivery Order khusus penjualan barang Reject |
| **DO Pengganti** | Delivery Order pengganti barang retur tanpa tagihan baru (ref: `return_id`) |
| **received_at** | Timestamp DO berstatus Diterima, patokan batas retur 24 jam |
| **RBAC** | Role-Based Access Control, pengendalian hak akses berdasarkan peran |
| **MFA Hybrid (Email OTP & PIN Sandi)** | Autentikasi multi-faktor yang otomatis menyala setelah pengguna menyelesaikan login pertama dan membuat PIN sandi 6 digit; menggunakan kode Email OTP (SMTP) saat mode online atau PIN sandi (`pin_hash`) saat mode offline, dilengkapi recovery code sekali pakai dan anti-replay |
| **CSRF / XSS** | Cross-Site Request Forgery / Cross-Site Scripting, jenis serangan web yang harus dicegah |
| **REST API v1** | Antarmuka pertukaran data eksternal versi 1; komunikasi transaksi internal di dalam Modular Monolith memakai Service Contract dalam 1 DB Transaction |
| **Service Contract** | Interface / Service Class internal antar-domain di dalam Modular Monolith CodeIgniter 4 agar transaksi lintas domain berjalan atomik dalam 1 DB Transaction tanpa self-HTTP call ke localhost |
| **Modular Monolith** | Arsitektur satu aplikasi yang dibagi menjadi modul domain |
| **DB Transaction** | Mekanisme database agar rangkaian perubahan data berhasil seluruhnya atau dibatalkan seluruhnya (rollback) |
| **Master Log Activity** | Tabel audit trail terpusat yang bersifat append-only |
| **UC / FR / NFR / BR** | Use Case / Functional Requirement / Non-Functional Requirement / Business Rule |
| **CSV / PDF** | Comma-Separated Values (UTF-8) / Portable Document Format (siap cetak) |
| **CSV Injection** | Serangan injeksi formula spreadsheet (nilai diawali `=`, `+`, `-`, `@`, tab, atau carriage return) yang wajib dinetralisasi saat ekspor CSV |
| **Harga Jual Normal (HPP + Margin)** | Harga jual dasar FG reguler per satuan pesanan customer: $(\text{Estimasi HPP dasar} \times \text{conversion\_factor}) \times (1 + \text{Margin Standar})$ |
| **SMTP** | Simple Mail Transfer Protocol, layanan pengiriman email untuk kode OTP login |
| **Master Satuan (UoM)** | Master satuan ukur standar (tabel `units`: PCS, PACK, DUS, KARTON, PALLET, KG, GRAM, LITER, KWH, M3) beserta konversi satuan jual per item FG pada `item_unit_conversions` (UC-03) |
| **Konversi Satuan Jual (Multi-UoM)** | Pemetaan variasi satuan jual per item FG pada tabel `item_unit_conversions` (mis. 1 Pack = 10 PCS, 1 Dus/Karton = 40 PCS, 1 Pallet = 800 PCS) sehingga customer memesan & membayar sesuai satuan pilihannya di D1/D4 sementara produksi (D3), QC (D4), dan gudang (D2) beroperasi dalam satuan dasar (PCS) |
| **Master Parameter QC (`qc_parameters`)** | Master parameter mutu QC (UC-31) per tahap inspeksi (`WO_L1`, `WO_L2`, `WO_L3`, `WO_QC`, `FINAL_IR`) dengan tipe uji `BOOLEAN_STATUS`, `NUMERIC_MIN`, `NUMERIC_MAX`, dan `NUMERIC_RANGE` |
| **QC In-Process per Lini WO (QCI)** | Pemeriksaan mutu wajib oleh QC Inspector pada setiap lini WO (`QCI-YYYYMM-XXXX`). Bila tidak lulus, WO masuk status Rework dan diperbaiki memakai bahan yang sudah dilebihkan di Master BOM, lalu diperiksa ulang sampai lulus sebelum memulai eksekusi (`In Progress`) lini WO berikutnya maupun menginput PRO Result (UC-32) |
| **Cadangan Bahan** | Takaran bahan fisik di Master BOM yang dilebihkan oleh PPIC Manager sebagai cadangan perbaikan bila QC tidak lulus, tanpa kolom cadangan tersendiri. Kebutuhan bahan = takaran Master BOM $\times$ qty target, dan takaran itu sudah termasuk cadangan. SPBB Awal seluruh WO dirilis di awal dan dikirim per WO supaya seluruh bahan termasuk cadangan sudah ada di gudang produksi (`WH-PROD`) sebelum eksekusi berjalan |
| **Rework** | Status WO yang hasil QC-nya tidak lulus dan sedang diperbaiki Production Staff memakai bahan yang sudah dilebihkan di Master BOM, lalu diperiksa ulang QC Inspector tanpa batas pengulangan sampai lulus; histori tiap inspeksi dan perbaikan tidak ditimpa |

---

## 2. Deskripsi Umum

### 2.1 Perspektif Produk
Sistem ini merupakan produk baru yang berdiri sendiri dan menggantikan proses yang sebelumnya berjalan terpisah antara bagian penjualan, gudang, produksi, QC, dan pengiriman. Sistem dibangun dengan arsitektur **Modular Monolith**, yaitu satu aplikasi yang terbagi menjadi empat modul domain (D1 sampai D4).

- **Antarmuka pengguna**: aplikasi web responsif berbasis Bootstrap 5.3.9 dan JavaScript.
- **Antarmuka perangkat lunak**: PHP 8.5 dan CodeIgniter 4, basis data PostgreSQL 18, layanan SMTP untuk Email OTP, serta pustaka pembangkitan berkas ekspor sisi server (CSV UTF-8 dan generator PDF kompatibel PHP 8.5).
- **Antarmuka antar-domain**: komunikasi internal antar-domain menggunakan **Service Contract / Interface** di dalam satu DB Transaction, sedangkan **REST API v1** diekspos untuk kontrak integrasi eksternal dan pengujian Postman. Penulisan langsung ke tabel transaksi domain lain dilarang.
- **Antarmuka perangkat keras**: tidak ada perangkat khusus. Cetak laporan/dokumen melalui ekspor PDF/CSV standar via peramban web.
- **Pihak eksternal**: customer tidak memiliki akun dan berinteraksi secara tidak langsung melalui Sales Staff.

**Tabel 2.1 Pembagian Modul Domain**

| Kode | Domain | Data yang Dimiliki | Penyedia Layanan Utama ke Domain Lain |
| :--- | :--- | :--- | :--- |
| **D1** | Sales & Procurement | SO (multi-satuan jual & ekuivalen satuan dasar), skema margin/harga reject/diskon (1 tabel `discount_schemes` + `tiers` jsonb), retur, laporan, Auth/RBAC, Master Log | Data SO (`qty_ordered_base`), status retur, pencatatan log |
| **D2** | Warehouse & Inventory | Receiving RM, Stock Balances (row-lock, satuan dasar), Stock Ledger, SPBB (khusus item fisik RM/QC_CONSUMABLE), IR Receipt, RR, Alokasi Picking & Pengeluaran DO | Ketersediaan stok RM, saldo gudang (satuan dasar) |
| **D3** | Production | Master Harga Standar Item (`item_standard_costs` untuk RM & JASA), Master BOM (`bom_items` menampung RM & JASA), PRO, WO (`qc_status`), `wo_bom_snapshots`, HPP, PRO Result | Estimasi HPP satuan dasar, rekap HPP, daftar WO Released & status kelulusan QC WO |
| **D4** | Quality & Logistics | Master Parameter QC (`qc_parameters`), QC In-Process per Lini WO (`wo_qc_inspections` & detail), WO-QC Requirements, IR & hasil parameter (`ir_parameter_results`), penyelesaian Hold, disposisi Reject, DO (multi-satuan + `*_base`), `received_at` | Status kelulusan QC per lini WO (`work_orders.qc_status`), hasil IR, status DO |

### 2.2 Fungsi Produk
Fungsi utama sistem meliputi:
1. **Autentikasi dan otorisasi**: login dengan MFA Hybrid (PIN sandi 6 digit pada login pertama, Email OTP via SMTP saat online atau PIN sandi saat offline) serta RBAC.
2. **Pengelolaan master data**: user & level, satuan ukur & konversi satuan jual, customer & master item terpadu, warehouse & location, skema diskon & harga Reject, Master Harga Standar Item (RM & JASA), Master BOM, serta Master Parameter QC.
3. **Pengelolaan penjualan**: pembuatan SO Reguler dan SO-REJ dengan kalkulasi diskon bertingkat progresif berbasis satuan dasar dan Pengaman HPP 3 Zona, serta persetujuan SO oleh Manager SO tanpa fitur pembatalan.
4. **Pengelolaan retur penjualan**: pengajuan retur berbasis DO Diterima dalam batas 24 jam, verifikasi dokumen IR, persetujuan retur defect, Return Receipt, dan penggantian barang tanpa penagihan ganda.
5. **Pengelolaan produksi**: pembuatan PRO (tunggal, konsolidasi, tambahan) yang membentuk seluruh WO (`L1`, `L2`, `L3`, dan `WO-QC`), **rilis PRO/seluruh WO di awal** untuk pengecekan stok RM gabungan (`WH-PROD` + `WH-RM`) dan pengiriman permintaan SPBB Awal **per WO** ke Gudang agar seluruh bahan siap di `WH-PROD`, **eksekusi WO secara berjenjang dengan gatekeeper kelulusan QC di setiap lini** (`L1 -> QC L1 -> mulai L2 -> QC L2 -> mulai L3 -> QC L3 -> mulai WO-QC -> QC WO-QC -> PRO Result`), pemotongan otomatis saldo sisa aktif `WH-PROD`, pencatatan sisa bahan baku layak pakai, perbaikan berulang (Rework) memakai bahan yang sudah dilebihkan di Master BOM sampai lulus QC, request SPBB Lanjutan hanya sebagai pengecualian bila bahan yang sudah dilebihkan sudah habis, dan perhitungan HPP bersih otomatis dengan snapshot terpadu (`wo_bom_snapshots`).
6. **Pengelolaan gudang dan stok**: Receiving RM (Batch/Lot & `expired_date`), SPBB FEFO per WO (memperhitungkan saldo sisa aktif `WH-PROD`), IR Receipt, Return Receipt, pengeluaran barang DO (picking batch & rak), monitoring umur stok, dan Kartu Stok.
7. **Pengendalian mutu**: Master Parameter QC, inspeksi QC in-process wajib di setiap lini WO (`WO L1`, `WO L2`, `WO L3`, `WO QC`), input kebutuhan WO-QC, Inspection Report akhir 3 parameter mutu baku (Kerapatan Segel, Berat per Pak $\ge 100$ gram, Visual Kemasan & Integritas Gas), penyelesaian Hold, dan disposisi Reject.
8. **Pengelolaan pengiriman**: Delivery Order (Reguler, Reject, Pengganti) sesuai satuan pesanan dan pencatatan `received_at`.
9. **Pelaporan, ekspor data, dan audit**: Laporan Penjualan & Laba Rugi, Laporan Produksi & HPP, Master Log Activity, serta ekspor PDF/CSV sesuai matriks hak akses.

### 2.3 Pengguna dan Karakteristik

#### 2.3.1 Daftar Aktor

**Tabel 2.2 Daftar Aktor**

| ID | Aktor | Deskripsi dan Karakteristik | Domain Utama |
| :--- | :--- | :--- | :--- |
| **A-01** | Admin Master Data | Pengelola seluruh data master perusahaan (User/Level, Satuan & Konversi Satuan Jual, Customer & Master Item terpadu, Warehouse & Location, Skema Diskon, Master Harga Standar Item RM & JASA, serta Master Parameter QC). | D1, D2, D3, D4 |
| **A-02** | Sales Staff | Staf penjualan yang menghubungkan customer dengan perusahaan (pembuatan SO dan pengajuan retur). | D1 |
| **A-03** | Manager SO | Pejabat penyetuju transaksi penjualan (SO, Zona Peringatan, dan retur Verified Defect). | D1 |
| **A-04** | PPIC Manager | Pengelola perencanaan dan pengendalian produksi. Mengelola Master Harga Standar Item & Master BOM (termasuk melebihkan takaran bahan sebagai cadangan perbaikan QC), memantau produksi, dan menerima notifikasi pending material serta SPBB Lanjutan. Hanya melihat PRO, tidak membuat/mengubah PRO. | D3 |
| **A-05** | Production Staff | Pelaksana produksi di lantai pabrik. Membuat PRO, merilis PRO/seluruh WO di awal, mencatat eksekusi WO, melakukan Rework memakai bahan cadangan bila QC tidak lulus sampai lulus QC, dan mencatat PRO Result. Master BOM dan Preset Overhead bersifat read-only. | D3 |
| **A-06** | Warehouse Staff | Petugas gudang (WH-RM, WH-PROD, WH-FG, WH-DEFECT). | D2 |
| **A-07** | QC Inspector | Pemeriksa mutu in-process setiap lini WO maupun hasil akhir produksi & barang retur. Mengelola Master Parameter QC, inspeksi/inspeksi ulang WO, membuat IR, menyelesaikan Hold, dan disposisi Reject. | D4 |
| **A-08** | Logistics Staff | Petugas pengiriman. Menerbitkan DO dan mencatat status Diterima beserta `received_at`. | D4 |
| **A-09** | Manajemen / Pimpinan | Pengguna hasil laporan dan pengawas proses (read-only). | D1 |

#### 2.3.2 Matriks Hak Akses
Keterangan: `C` = Create, `R` = Read, `U` = Update, `D` = Delete, `A` = Approve/memutuskan, `X` = Eksekusi/memproses transaksi, `-` = tidak ada akses.

**Tabel 2.3 Matriks Hak Akses Aktor terhadap Use Case**

| UC | Fungsi / Use Case | ADM | SLS | MSO | PPIC | PRD | WH | QC | LOG | MGT |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **UC-01** | Login & Verifikasi MFA | X | X | X | X | X | X | X | X | X |
| **UC-02** | Kelola Master User & Level | CRUD | - | - | - | - | - | - | - | - |
| **UC-03** | Kelola Master Satuan, Konversi Satuan, Customer & Item (FG, RM, JASA, QC) | CRUD | R | R | R | R | R | R | R | - |
| **UC-04** | Kelola Master Warehouse & Location | CRUD | - | - | R | - | R | - | - | - |
| **UC-05** | Kelola Skema Diskon & Harga Reject | CRUD | R | CRU | - | - | - | - | - | - |
| **UC-06** | Kelola Master BOM (RM & Jasa/Utilitas) | - | - | - | CRU | R | - | - | - | - |
| **UC-30** | Kelola Master Harga Standar Item (RM & Jasa) | CRUD | - | - | CRU | R | - | - | - | - |
| **UC-31** | Kelola Master Parameter QC | CRUD | - | - | R | R | - | CRU | - | - |
| **UC-32** | Inspeksi QC In-Process per Lini WO (L1, L2, L3, WO-QC) | - | - | - | R | R | - | CR | - | - |
| **UC-07** | Kelola Sales Order (Reguler & Reject) | - | CRU | R | R | R | - | - | R | - |
| **UC-08** | Approval SO & Zona Peringatan | - | R | A | - | - | - | - | - | - |
| **UC-09** | Ajukan Retur Penjualan ($\le$ 24 Jam) | - | CR | R | - | - | R | R | - | - |
| **UC-10** | Approval Retur Verified Defect | - | - | A | - | - | - | - | - | - |
| **UC-11** | Kelola Production Order (PRO) | - | - | - | R | CRU | R | - | - | - |
| **UC-12** | Rilis & Eksekusi Work Order (L1 sampai L3) | - | - | - | R | X | R | - | - | - |
| **UC-13** | Ajukan Request SPBB Lanjutan | - | - | - | - | CR | R | - | - | - |
| **UC-14** | Input PRO Result & HPP | - | - | - | R | CR | - | R | - | - |
| **UC-15** | Kelola Receiving RM (Batch/Lot & Expiry) | - | - | - | R | - | CR | - | - | - |
| **UC-16** | Kelola SPBB FEFO (Awal, Lanjutan, WO-QC) | - | - | - | - | R | X | R | - | - |
| **UC-17** | Kelola IR Receipt & Return Receipt | - | - | - | - | - | X | R | - | - |
| **UC-18** | Monitor Umur Stok & Kartu Stok (Ledger) | - | - | - | R | R | R | - | - | - |
| **UC-19** | Barang Keluar DO | - | - | - | - | - | X | - | R | - |
| **UC-20** | Input Kebutuhan Inspeksi (WO-QC) | - | - | - | - | R | R | CRU | - | - |
| **UC-21** | Kelola Inspection Report (3 Parameter Mutu) | - | - | - | R | - | R | CR | - | - |
| **UC-22** | Selesaikan Hold & Disposisi Reject | - | R | - | - | - | R | X | - | - |
| **UC-23** | Verifikasi IR Retur & Buat IR Retur | - | R | R | - | - | R | X | - | - |
| **UC-24** | Kelola Delivery Order (Reguler, REJ, Pengganti) | - | R | - | - | - | R | - | CRU | - |
| **UC-25** | Konfirmasi DO Diterima (`received_at`) | - | R | - | - | - | - | - | X | - |
| **UC-26** | Lihat Laporan Penjualan & Laba Rugi | - | R | R | - | - | - | - | - | R |
| **UC-27** | Lihat Laporan Produksi & HPP | - | - | R | R | R | - | - | - | R |
| **UC-28** | Lihat Master Log Activity | R | - | R | - | - | - | - | - | R |
| **UC-29** | Export Laporan, Master Data & Dokumen (CSV/PDF) | X | X | X | X | X | X | X | X | X |

**Tabel 2.4 Matriks Hak Akses Export Laporan, Master Data, dan Dokumen (CSV/PDF)**

| PIC (Aktor) | Export yang Didapat | Format |
| :--- | :--- | :--- |
| **Manajemen / Pimpinan** | Laporan Penjualan, Status SO, Laba Rugi (UC-26), Laporan Produksi dan HPP (UC-27), Master Log (UC-28) | PDF, CSV |
| **Manager SO** | Semua milik Manajemen, ditambah daftar SO (UC-07), Customer dan Item FG (UC-03), Skema Diskon dan Harga Reject (UC-05) | PDF, CSV |
| **Sales Staff** | Laporan Penjualan dan Status SO (UC-26, tanpa Laba Rugi), daftar SO (UC-07), Customer dan Item FG (UC-03) | PDF, CSV |
| **PPIC Manager** | Laporan Produksi dan HPP (UC-27), Kartu Stok dan Dashboard Gudang (UC-18), Master BOM (UC-06), Master Harga Standar Item RM & Jasa (UC-30), Warehouse dan Location (UC-04) | PDF, CSV |
| **Production Staff** | Laporan Produksi dan HPP (UC-27), Kartu Stok (UC-18, baca), Master BOM (UC-06, baca) | PDF, CSV |
| **Warehouse Staff** | Kartu Stok, saldo, Near-Expiry/Expired (UC-18), Warehouse dan Location (UC-04), dokumen SPBB satuan maupun rekap 1 PDF per PRO (UC-16) | PDF, CSV (dokumen SPBB satuan & rekap per PRO: PDF) |
| **QC Inspector** | Master Parameter QC (UC-31), Riwayat Inspeksi QC Lini WO (UC-32), Daftar IR dan Dashboard Status QC (UC-21), dokumen IR per transaksi | PDF, CSV (dokumen IR per transaksi: PDF) |
| **Logistics Staff** | Dokumen DO/surat jalan (UC-24) | PDF |
| **Admin Master Data** | Semua master data: User dan Level (UC-02), Master Satuan & Konversi Satuan Jual, Customer dan Master Item terpadu (UC-03), Warehouse dan Location (UC-04), Skema Diskon & Harga Reject (UC-05), Master Harga Standar Item RM & Jasa (UC-30), Master Parameter QC (UC-31) | CSV |

---

## 3. Kebutuhan Fungsional

### 3.1 Kebutuhan Fungsional Lintas Domain (Sistem)

**Tabel 3.1 Kebutuhan Fungsional Lintas Domain**

| Kode | Kebutuhan | Prioritas | UC |
| :--- | :--- | :--- | :--- |
| **FR-SYS-01** | Sistem harus menyediakan autentikasi dan otorisasi berbasis peran (RBAC) pada seluruh modul, dan server memvalidasi permission pada setiap aksi. | Tinggi | UC-01 |
| **FR-SYS-02** | Sistem harus menerapkan MFA Hybrid yang aktif pasca login pertama: akun baru dibuat dengan `mfa_enabled = false` dan pada login pertama pengguna wajib membuat PIN sandi 6 digit (`pin_hash`) yang otomatis mengaktifkan MFA (`mfa_enabled = true`); pada login berikutnya sistem memverifikasi Email OTP sekali pakai berbatas waktu (via SMTP) saat mode online atau PIN sandi saat mode offline, menyediakan recovery code sekali pakai, menerapkan lockout (`failed_login_count` & `locked_until`), serta mencegah replay OTP dan bypass MFA. | Tinggi | UC-01 |
| **FR-SYS-03** | Sistem harus menyediakan layanan pencatatan Master Log Activity (append-only) yang dipanggil seluruh domain pada setiap aksi transaksi, serta dashboard Log Viewer untuk penelusuran. | Tinggi | UC-28 |
| **FR-SYS-04** | Setiap domain harus berkomunikasi lintas domain internal monolith melalui Service Contract / Interface di dalam satu DB Transaction (bukan self-HTTP call ke localhost) serta mengekspos REST API v1 sesuai kontrak integrasi, tanpa menulis langsung ke tabel transaksi domain lain. | Tinggi | Lintas UC |
| **FR-SYS-05** | Sistem harus membuat nomor dokumen otomatis dan unik untuk SO, SO-REJ, RET, RR, PRO, WO, SPBB, QCI, IR, IRR, DO, DO-REJ, dan RCV sesuai format yang ditetapkan. | Sedang | UC-07, UC-09, UC-11, UC-15, UC-16, UC-17, UC-21, UC-23, UC-24, UC-32 |
| **FR-SYS-06** | Sistem harus menyediakan pengelolaan akun pengguna dan level/peran (RBAC) oleh Admin Master Data. | Tinggi | UC-02 |
| **FR-SYS-07*** | Sistem harus menyediakan layanan ekspor seluruh jenis laporan ke format PDF dan CSV (CSV UTF-8 dengan proteksi CSV Injection; PDF berkop PT Jatim Food Nusantara, ringkasan filter aktif, nama pengunduh, dan timestamp cetak), serta ekspor daftar data master dan dokumen operasional (SPBB, IR, DO/surat jalan) yang divalidasi RBAC per peran dan format di sisi server (Tabel 2.4), mencakup ekspor Master Log Activity, serta mencatat setiap aktivitas ekspor ke `master_log_activities` (`action = EXPORT`). | Tinggi | UC-28, UC-29 |
| **FR-SYS-08*** | Sistem harus menyediakan ekspor daftar master data dalam format CSV (dan PDF bagi peran berwenang sesuai Tabel 2.4) dengan mengecualikan seluruh kolom rahasia/kredensial (`password_hash`, `pin_hash`, rahasia/token OTP, dan recovery code). | Sedang | UC-02 s.d. UC-06, UC-29 s.d. UC-31 |

### 3.2 Domain D1: Sales & Procurement

**Tabel 3.2 Kebutuhan Fungsional D1**

| Kode | Kebutuhan | Prioritas | UC |
| :--- | :--- | :--- | :--- |
| **FR-D1-01** | Sistem harus menyediakan CRUD Master Satuan (`units`), Master Konversi Satuan Jual FG (`item_unit_conversions`), Master Customer, Master Item terpadu (`items`: FG, RM, JASA, QC_CONSUMABLE), serta persentase Margin Jual Standar item FG (`item_selling_prices`). Akses tulis hanya untuk Admin Master Data. | Tinggi | UC-03 |
| **FR-D1-02** | Sistem harus menyediakan konfigurasi Skema Diskon Bertingkat dalam satu tabel (`discount_schemes` dengan kolom `tiers` jsonb) dengan metode Progresif (Graduated Tier) atau All-Unit (Flat Volume), rentang kuantitas tier dalam satuan dasar (PCS), Margin Minimum/Floor Price ($\le$ Margin Jual Standar), dan aksi Zona Bahaya (Auto-Cap atau Hard Block). | Tinggi | UC-05 |
| **FR-D1-04** | Sistem harus menyediakan master Skema Harga Khusus Reject (`reject_price_schemes`) per 1 satuan dasar (PCS) yang terpisah dari harga jual reguler FG dan otomatis dikalikan faktor konversi satuan pesanan pada SO-REJ. | Sedang | UC-05 |
| **FR-D1-05** | Sistem harus membuat SO Reguler dengan nomor otomatis `SO-YYYYMM-XXXX`, mendukung pilihan satuan jual customer (`unit_id`), menyimpan `conversion_factor_snapshot` dan `qty_ordered_base`, serta menghitung Harga Jual Normal per satuan pesanan secara otomatis: $(\text{Estimasi HPP dasar API D3} \times \text{conversion\_factor\_snapshot}) \times (1 + \text{Margin Jual Standar})$. | Tinggi | UC-07 |
| **FR-D1-06** | Sistem harus menghitung di sisi server Harga Jual Normal per satuan pesanan, Subtotal, dan Diskon Bertingkat Progresif (dievaluasi dari `discount_schemes.tiers` berdasarkan `qty_ordered_base`) untuk menghasilkan Harga Netto Akhir per satuan pesanan. | Tinggi | UC-07 |
| **FR-D1-07** | Sistem harus mengambil estimasi HPP terbaru melalui API D3 dan menjalankan Validasi 3 Zona: Zona Aman auto-approve, Zona Peringatan berstatus Pending Approval Manajemen, Zona Bahaya terkena Auto-Cap atau Hard Block sesuai konfigurasi. | Tinggi | UC-07, UC-08 |
| **FR-D1-08** | Sistem harus membuat SO-REJ (`SO-REJ-YYYYMM-XXXX`) dengan Harga Khusus Reject sesuai satuan pesanan, memvalidasi `qty_ordered_base <= saldo WH-DEFECT (PCS)` melalui API D2, dan tidak memicu PRO/WO di D3. | Sedang | UC-07 |
| **FR-D1-09** | Sistem harus menjalankan alur status Draft, Submitted, Approved. Persetujuan hanya oleh Manager SO. SO tidak dapat dibatalkan. Bila terdapat kekeliruan saat Submitted, Manager SO mengembalikan SO ke Draft (Returned for Revision) dengan catatan revisi yang wajib diisi. | Tinggi | UC-08 |
| **FR-D1-10** | Sistem harus melacak `qty_ordered`, `qty_delivered`, `qty_remaining` (satuan pesanan) serta `qty_ordered_base`, `qty_delivered_base`, `qty_remaining_base` (satuan dasar PCS) per item, memperbarui status SO berdasarkan DO, serta menyediakan Laporan Status & Pemenuhan SO. | Tinggi | UC-07, UC-26 |
| **FR-D1-11** | Sales Staff harus dapat membuat Form Pengajuan Retur (`RET-YYYYMM-XXXX`) berdasarkan DO berstatus Diterima sesuai item dan kuantitas barang yang diterima pada DO tersebut ($0 < \text{qty\_return\_base} \le \text{sisa qty diterima base}$) dalam batas $\le 24$ jam dari `received_at` (tanpa unggah foto/video), lalu RET berstatus Pending QC. | Tinggi | UC-09 |
| **FR-D1-12** | Sistem harus membatalkan RET secara otomatis (Cancelled) bila QC menyatakan barang bagus, dan meneruskan RET Verified Defect ke Manager SO untuk ACC (Approved). Setelah Return Receipt status RET menjadi Replacement In Progress, kemudian Completed setelah DO Pengganti terkirim. | Tinggi | UC-10, UC-23 |
| **FR-D1-13** | Sistem harus menyajikan Laporan Penjualan dan Laporan Laba Rugi: $\text{Net Sales} = \text{Penjualan Kotor} - \text{Retur} - \text{Diskon} + \text{Penjualan Reject}$; $\text{Laba/Rugi Kotor} = \text{Net Sales} - \text{Total HPP Produksi dari API D3}$. | Tinggi | UC-26 |
| **FR-D1-14** | Sistem harus menyediakan endpoint baca SO Approved/Partially Delivered beserta sisa qty untuk D3 dan D4, serta endpoint pembaruan `qty_delivered` dan status SO dari D2/D4. | Tinggi | Lintas UC |
| **FR-D1-15*** | Sistem harus menyediakan ekspor PDF dan CSV untuk Laporan Penjualan, Laporan Status & Pemenuhan SO, Daftar SO, serta (khusus Manager SO dan Manajemen/Pimpinan) Laporan Laba Rugi; permintaan ekspor Laporan Laba Rugi oleh Sales Staff wajib ditolak oleh RBAC di sisi server. | Tinggi | UC-07, UC-26, UC-29 |

### 3.3 Domain D2: Warehouse & Inventory

**Tabel 3.3 Kebutuhan Fungsional D2**

| Kode | Kebutuhan | Prioritas | UC |
| :--- | :--- | :--- | :--- |
| **FR-D2-01** | Sistem harus menyediakan Master Warehouse (WH-RM, WH-PROD, WH-FG, WH-DEFECT) dan Location yang dikelola Admin Master Data. Staf gudang hanya membaca. | Sedang | UC-04 |
| **FR-D2-02** | Warehouse Staff harus dapat mencatat Receiving RM mandiri tanpa PO khusus untuk item fisik bertipe RM (menolak item bertipe JASA) beserta qty, referensi dokumen supplier, tanggal terima, dan `expired_date`. Sistem memvalidasi input dan membuat nomor Batch/Lot unik. | Tinggi | UC-15 |
| **FR-D2-03** | Sistem harus mencatat seluruh mutasi IN dan OUT barang fisik inventori dalam satuan dasar (PCS/KG) secara append-only pada Stock Ledger yang diperbarui atomik bersama Stock Balances (dikunci via `SELECT ... FOR UPDATE` dengan `qty_on_hand >= 0`). Item bertipe JASA tidak dicatat pada stok gudang. | Tinggi | UC-18 |
| **FR-D2-04** | Sistem harus menampilkan Kartu Stok dan saldo yang terbarui real-time bersama status umur batch. | Tinggi | UC-18 |
| **FR-D2-05** | Sistem harus mengklasifikasikan batch bahan baku (di WH-RM maupun sisa bahan baku di WH-PROD) secara otomatis menjadi Aktif, Near-Expiry ($\le 14$ hari), atau Expired, menampilkan peringatan pada Dashboard Gudang (D2) dan Halaman Produksi (D3), serta memblokir batch Expired dari pengeluaran SPBB maupun pemakaian produksi. | Tinggi | UC-18 |
| **FR-D2-06** | Sistem harus membuat antrean dan dokumen SPBB dari `WH-RM` khusus untuk komponen BOM bertipe fisik (`RM`/`QC_CONSUMABLE`; melewati komponen bertipe `JASA`) untuk **setiap WO (`L1`, `L2`, `L3`, dan `WO-QC`) yang berstatus `Released` sekaligus di awal saat PRO/WO dirilis** setelah mengurangi kebutuhan bahan dengan saldo sisa aktif `WH-PROD` secara FEFO (berurutan `L1 -> L2 -> L3` dalam 1 transaksi); Gudang memproses pengiriman SPBB **per WO**; bila kebutuhan RM suatu WO 100% tercukupi `WH-PROD`, SPBB Awal untuk WO tersebut tidak diterbitkan. | Tinggi | UC-16 |
| **FR-D2-07** | Sistem harus mengurutkan Batch/Lot berdasarkan `expired_date` terdekat, merekomendasikan alokasi qty, dan memecah alokasi ke batch berikutnya (split batch) bila saldo batch terdekat kurang. | Tinggi | UC-16 |
| **FR-D2-08** | Sistem harus menyediakan Service Contract/API pengecekan ketersediaan stok RM aktif bagi D3 **sebelum PRO/WO dirilis di awal** dengan memperhitungkan gabungan saldo aktif (belum Expired) di `WH-PROD` (prioritas FEFO) ditambah `WH-RM` untuk seluruh WO dalam PRO terkait. | Tinggi | UC-12 |
| **FR-D2-09** | Sistem harus menerima hasil IR dari D4 (`POST /api/v1/inventory/qc-receipt`): qty Accepted masuk WH-FG beserta `so_id` dan `expired_date`, qty Rejected masuk WH-DEFECT, dan qty Hold tidak diposting. | Tinggi | UC-17 |
| **FR-D2-10** | Sistem harus mengalokasikan hasil Accepted per `so_id` pada PRO konsolidasi sesuai urutan prioritas (`priority_order`, FIFO SO) dan melacak realisasi (`qty_fulfilled <= qty_allocated`) pada `pro_so_allocations`; jika `qty_accepted < qty_target`, pemenuhan didahulukan pada prioritas pertama dan sisa kekurangannya memicu PRO Tambahan. | Sedang | UC-17 |
| **FR-D2-11** | Warehouse Staff harus dapat memposting Return Receipt (`RR-YYYYMM-XXXX`) hanya untuk RET berstatus Approved sesuai barang fisik yang diterima kembali di gudang dalam satuan dasar ($0 < \text{qty\_received} \le \text{qty\_return\_base}$, mencatat `source_batch_id` dan `expired_date` wajib). Barang selalu masuk WH-DEFECT, lalu sistem memicu Service Contract D1 menurunkan `qty_delivered_base` & `qty_delivered` SO. | Tinggi | UC-17 |
| **FR-D2-12** | Warehouse Staff harus dapat mengeluarkan barang fisik dalam satuan dasar (PCS) untuk DO Reguler dan DO Pengganti (dari WH-FG) maupun DO-REJ (dari WH-DEFECT) dengan detail picking batch & lokasi rak pada `do_dispatch_allocations` sebesar $\sum \text{qty\_picked} = \text{delivery\_order\_items.qty\_delivered\_base}$, mengubah status DO menjadi Kirim, memperbarui Stock Balances & Stock Ledger, serta memanggil Service Contract D1. | Tinggi | UC-19 |
| **FR-D2-13** | Seluruh posting (Receiving, SPBB, IR Receipt, RR, DO) harus berjalan dalam DB Transaction dengan rollback penuh bila gagal, mencegah request ganda, dan mengirim log ke Master Log Activity. | Tinggi | UC-15, UC-16, UC-17, UC-19 |
| **FR-D2-14*** | Sistem harus menyediakan ekspor PDF dan CSV untuk Kartu Stok, saldo stok, dan daftar Near-Expiry/Expired (bagi Warehouse Staff, PPIC Manager, dan Production Staff sesuai hak akses baca), serta menyediakan ekspor PDF dokumen SPBB (Awal, Lanjutan, dan WO-QC) bagi Warehouse Staff baik dalam format satuan per dokumen SPBB maupun opsi Rekap 1 PDF per PRO. | Tinggi | UC-16, UC-18, UC-29 |

### 3.4 Domain D3: Production

**Tabel 3.4 Kebutuhan Fungsional D3**

| Kode | Kebutuhan | Prioritas | UC |
| :--- | :--- | :--- | :--- |
| **FR-D3-01** | Sistem harus menyediakan Master BOM per Level WO (L1 Penggorengan, L2 Pembumbuan, L3 Pengemasan) pada satu tabel `bom_items` (mengacu ke `items.id`) yang memetakan bahan baku fisik RM maupun komponen utilitas non-inventori JASA (listrik, air, gas) beserta takaran qty per 1 unit dasar FG. Takaran bahan fisik di Master BOM sudah dilebihkan oleh PPIC Manager sebagai cadangan perbaikan bila QC tidak lulus, tanpa kolom cadangan tersendiri. Kebutuhan bahan fisik = $\text{takaran Master BOM} \times \text{qty target}$, dan takaran itu sudah termasuk cadangan. Hak ubah oleh PPIC Manager (CRU), Production Staff read-only (R). | Tinggi | UC-06 |
| **FR-D3-02** | Sistem harus menyediakan CRUD Master Harga Standar Item (`item_standard_costs`) yang terpisah dari tabel `items`, mencakup harga standar bahan baku fisik (RM) sekaligus tarif standar utilitas/jasa (JASA: listrik, air, gas; 1 tarif aktif per item). Hak kelola hanya Admin Master Data (CRUD) dan PPIC Manager (CRU), sedangkan staf produksi read-only (R). | Tinggi | UC-30 |
| **FR-D3-02b*** | Sistem harus menghitung secara otomatis tarif Overhead Utilitas per unit dasar FG per Level WO dari rincian item bertipe JASA pada `bom_items`: `bom_levels.overhead_utility_rate = SUM(bom_items[item_type=JASA].qty_per_unit × item_standard_costs.standard_cost)`; tanpa tenaga kerja. | Tinggi | UC-06 |
| **FR-D3-03** | Sistem harus membuat PRO dalam satuan dasar (PCS) dari satu SO Approved atau konsolidasi beberapa SO Partially Delivered dengan item FG sama (mengacu `sales_order_items.qty_ordered_base`) dan menghitung kebutuhan komponen RM & JASA per level. Kebutuhan bahan fisik dihitung dari takaran Master BOM yang sudah dilebihkan sebagai cadangan. | Tinggi | UC-11 |
| **FR-D3-04** | Sistem harus memecah PRO menjadi WO terpisah per level (`WO-YYYYMM-XXXX-L1/L2/L3` dan `WO-QC`) dengan siklus status `Draft`, `Pending Material`, `Released`, `In Progress`, `Rework`, `Completed` serta status mutu `qc_status` (`PENDING`, `LULUS`, `TIDAK_LULUS`). Status `Rework` dipakai saat hasil QC tidak lulus dan WO sedang diperbaiki, lalu WO kembali `Completed` untuk diperiksa ulang sampai lulus. | Tinggi | UC-11 |
| **FR-D3-05** | **Sebelum PRO/WO dirilis di awal**, sistem harus memeriksa ketersediaan stok RM aktif gabungan `WH-PROD` (saldo sisa belum Expired) dan `WH-RM` melalui Service Contract/API D2 sebesar kebutuhan bahan dari takaran Master BOM yang sudah dilebihkan untuk **setiap WO (`L1`–`L3`)**. WO yang stoknya cukup langsung menjadi `Released` (memicu antrean SPBB Awal ke Gudang), sedangkan WO yang stoknya kurang tetap `Draft` atau berstatus `Pending Material` disertai notifikasi ke PPIC/Gudang. | Tinggi | UC-12 |
| **FR-D3-06** | **Seluruh WO dalam 1 PRO (`L1`, `L2`, `L3`, dan `WO-QC` setelah kebutuhan inspeksi terisi) dapat dirilis di awal** untuk mengalokasikan saldo sisa aktif `WH-PROD` secara FEFO (berurutan `L1 -> L2 -> L3` dalam 1 DB Transaction) dan mengirim antrean SPBB Awal **per WO** ke D2 sebesar selisih netto kebutuhan dari takaran yang sudah dilebihkan sehingga seluruh bahan (termasuk cadangan perbaikan) sudah tersedia di `WH-PROD` sebelum eksekusi berjalan. **Eksekusi (`In Progress`) tetap berjalan berjenjang dengan gatekeeper QC**: WO tahap berikutnya (`L2`, `L3`, `WO-QC`) hanya dapat dimulai (`In Progress`) setelah SPBB WO tersebut diposting Gudang (atau 100% tercukupi `WH-PROD`) DAN WO tahap sebelumnya berstatus `Completed` serta dinyatakan `LULUS` QC (`qc_status = LULUS`) oleh D4. | Tinggi | UC-12, UC-16 |
| **FR-D3-07** | Sistem harus mencatat eksekusi WO (`qty_target`, `qty_output`, waktu mulai/selesai, operator, catatan eksekusi), pemakaian jasa utilitas aktual (termasuk angka meteran awal/akhir), dan sisa bahan layak pakai (`qty_leftover`) di `WH-PROD`. Bila hasil QC tidak lulus, WO berstatus `Rework` dan Production Staff memperbaiki memakai bahan yang sudah dilebihkan yang tersedia di `WH-PROD`, mencatat `qty_output`, waktu, operator, catatan perbaikan, pemakaian jasa utilitas selama perbaikan, dan sisa bahan akhir, lalu WO kembali `Completed` untuk inspeksi ulang. Perbaikan diulang tanpa batas jumlah pengulangan sampai lulus QC dan histori tiap inspeksi serta perbaikan tidak ditimpa. Qty terpakai akhir bahan fisik (`qty_consumed`) = `qty_from_wh_prod + total qty SPBB (Awal + Lanjutan bila ada) - qty_leftover`. Mutasi `PROD_CONSUME` sebesar `qty_consumed` diposting otomatis via Service Contract D2 secara FEFO setelah WO `Completed` dan `LULUS` QC, sehingga sisa bahan layak pakai tetap mengendap sebagai saldo aktif `WH-PROD` pada `batch_id` & `expired_date` aslinya. Halaman Produksi wajib menampilkan `expired_date` bahan sisa dan memblokir pemakaian bahan Expired. | Tinggi | UC-12 |
| **FR-D3-08** | Sistem harus menghitung HPP per level dan HPP total PRO secara otomatis dari `qty_consumed` akhir bahan fisik (termasuk pemakaian cadangan selama perbaikan) dikali `standard_cost_snapshot`, ditambah pemakaian jasa utilitas (`JASA`) aktual termasuk selama perbaikan dikali tarif standar snapshot, ditambah biaya material SPBB Lanjutan (bila ada), dikurangi nilai sisa bahan layak pakai di `WH-PROD` (`total_hpp_leftover_deduction = SUM(qty_leftover × standard_cost_snapshot)`). HPP per unit dasar final pada PRO Result = $\text{Total HPP Bersih Snapshot} / \text{qty\_produced aktual}$. HPP tidak diinput manual dan tidak memuat biaya tenaga kerja. | Tinggi | UC-14, UC-27 |
| **FR-D3-09** | Sistem harus menyalin (snapshot) takaran BOM bahan baku (RM) & utilitas (JASA) beserta harga/tarif standarnya dari `item_standard_costs` ke satu tabel transaksi `wo_bom_snapshots` saat PRO dibuat dan diselesaikan. Qty kebutuhan pada snapshot (`qty_required`) = $\text{takaran snapshot} \times \text{qty target}$, dan takaran bahan fisiknya sudah termasuk cadangan. | Tinggi | UC-11, UC-14 |
| **FR-D3-10** | Setelah seluruh WO (`L1`, `L2`, `L3`, dan `WO-QC`) berstatus `Completed` DAN seluruhnya dinyatakan `LULUS` QC (`qc_status = LULUS`) serta kebutuhan bahan terpenuhi, sistem harus mencatat PRO Result berstatus `Pending QC`, mengunci snapshot HPP bersih beserta sisa bahan baku PRO secara permanen, dan mengirimkannya ke D4. WO yang masih berstatus `Rework` atau belum lulus QC menahan PRO Result. | Tinggi | UC-14 |
| **FR-D3-11** | Sistem harus menyediakan endpoint Service Contract/REST API v1 Estimasi HPP Terbaru per 1 Unit Dasar FG (real-time dari Master BOM aktif: `bom_items[RM & JASA] × item_standard_costs terkini`) sebagai dasar Harga Jual Normal & Floor Price D1, serta API rekap HPP untuk Laporan Laba Rugi D1. | Tinggi | UC-27 |
| **FR-D3-12** | Sistem harus membuat PRO Tambahan (beserta WO Level 1 sampai 3) untuk SO yang kembali Partially Delivered akibat retur defect. HPP tambahan mengalir otomatis ke Laporan Laba Rugi D1. | Sedang | UC-11 |
| **FR-D3-13*** | Sistem harus menyediakan ekspor Laporan Produksi (PRO dan WO) serta Laporan Rekap HPP berbasis snapshot historis ke format PDF dan CSV bagi PPIC Manager, Production Staff, Manager SO, dan Manajemen/Pimpinan. | Tinggi | UC-27, UC-29, UC-30 |

### 3.5 Domain D4: Quality & Logistics

**Tabel 3.5 Kebutuhan Fungsional D4**

| Kode | Kebutuhan | Prioritas | UC |
| :--- | :--- | :--- | :--- |
| **FR-D4-01** | QC Inspector harus dapat membuat IR akhir untuk PRO Result berstatus Pending QC (satu PRO Result hanya satu IR aktif) dengan tiga parameter mutu baku (terhubung ke master `qc_parameters` melalui `ir_parameter_results`): (1) Kerapatan Segel (`LULUS` / `BOCOR`), (2) Berat per Pak $\ge 100,00$ gram (`MEMENUHI_STANDAR` / `DI_BAWAH_STANDAR`), dan (3) Visual Kemasan & Integritas Gas (`OK` / `TIDAK_OK`). | Tinggi | UC-21 |
| **FR-D4-02** | Sistem harus membagi qty menjadi Accepted, Hold, dan Rejected dengan total sama dengan qty PRO Result, mewajibkan pengisian catatan alasan karantina Hold (`hold_notes`) apabila `qty_hold > 0`, serta memposting hasil IR ke D2. | Tinggi | UC-21 |
| **FR-D4-03** | Sistem harus menampilkan daftar dan dashboard status QC. | Sedang | UC-21 |
| **FR-D4-04** | QC Inspector harus dapat menyelesaikan status Hold melalui Release ke Accepted atau Confirm ke Rejected. | Tinggi | UC-22 |
| **FR-D4-05** | QC Inspector harus dapat menetapkan disposisi Dijual Kembali pada barang Rejected agar sah menjadi stok jual khusus reject. | Sedang | UC-22 |
| **FR-D4-06** | Logistics Staff harus dapat membuat DO Reguler dari SO Approved/Partially Delivered dalam satuan pesanan customer (`unit_id`) beserta konversi `qty_delivered_base` (PCS) dengan validasi $0 < \text{qty\_delivered\_base} \le \min(\text{Sisa Qty SO Base}, \text{Saldo WH-FG milik SO})$. | Tinggi | UC-24 |
| **FR-D4-07** | Logistics Staff harus dapat membuat DO-REJ dari SO-REJ Approved sesuai satuan pesanan dengan validasi $0 < \text{qty\_delivered\_base} \le \min(\text{Sisa Qty SO-REJ Base}, \text{Saldo WH-DEFECT Tersedia})$. | Sedang | UC-24 |
| **FR-D4-08** | Logistics Staff harus dapat mengubah status DO dari Kirim menjadi Diterima, dan sistem mencatat timestamp `received_at` sebagai patokan batas retur 24 jam. | Tinggi | UC-25 |
| **FR-D4-09** | QC Inspector harus dapat memeriksa dokumen IR historis yang berelasi dengan DO/SO asal. Bila barang bagus, sistem mengirim Dokumen Bukti IR ke D1. Bila defect, QC menetapkan Verified Defect untuk ACC Manager SO. | Tinggi | UC-23 |
| **FR-D4-10** | Setelah Return Receipt, QC Inspector harus dapat membuat IR Retur untuk mencatat kondisi fisik berdasarkan parameter mutu baku beserta klasifikasi kerusakan, serta menetapkan disposisi lanjutan stok WH-DEFECT. | Sedang | UC-23 |
| **FR-D4-11** | Logistics Staff harus dapat menerbitkan DO Pengganti (ref: `return_id`, tanpa tagihan baru) setelah stok pengganti siap di WH-FG. IR juga wajib dibuat untuk PRO Result dari PRO Tambahan. | Tinggi | UC-24 |
| **FR-D4-12*** | Sistem harus mendukung penetapan daftar kebutuhan inspeksi (`QC_CONSUMABLE`) pada `WO-QC` saat PRO Awal dibuat (otomatis terisi dari Master BOM Level 4 bila tersedia dan/atau diinput/disesuaikan oleh QC Inspector pada `wo_qc_requirements` **sebelum `WO-QC` dirilis di awal**) sebagai dasar penerbitan SPBB `WO-QC`. | Sedang | UC-20 |
| **FR-D4-13*** | Sistem harus menyediakan ekspor PDF dan CSV untuk Daftar IR dan Dashboard Status QC, ekspor PDF dokumen Inspection Report (IR) per transaksi bagi QC Inspector, serta ekspor PDF dokumen Delivery Order (DO Reguler, DO-REJ, dan DO Pengganti / surat jalan) bagi Logistics Staff. | Tinggi | UC-21, UC-24, UC-29 |
| **FR-D4-14*** | Sistem harus menyediakan CRUD Master Parameter Mutu QC (`qc_parameters`) yang dikelompokkan per tahap pemeriksaan (`WO_L1`, `WO_L2`, `WO_L3`, `WO_QC`, `FINAL_IR`), mendukung tipe uji `BOOLEAN_STATUS`, `NUMERIC_MIN`, `NUMERIC_MAX`, dan `NUMERIC_RANGE`. Hak kelola hanya Admin Master Data (CRUD) dan QC Inspector (CRU). | Tinggi | UC-31 |
| **FR-D4-15*** | QC Inspector harus melakukan inspeksi mutu in-process pada setiap lini Work Order (`WO-L1`, `WO-L2`, `WO-L3`, dan `WO-QC`) menggunakan parameter aktif dari `qc_parameters` (`QCI-YYYYMM-XXXX`). Apabila terdapat $\ge 1$ parameter wajib gagal, sistem otomatis menetapkan `TIDAK_LULUS` (wajib catatan temuan), mengubah status WO menjadi `Rework`, dan **menahan mulai eksekusi (`In Progress`) lini WO berikutnya maupun input PRO Result** sampai perbaikan dan inspeksi ulang dinyatakan lulus. | Tinggi | UC-32 |

---

## 4. Kebutuhan Nonfungsional

### 4.1 Keamanan

**Tabel 4.1 Kebutuhan Keamanan**

| Kode | Kebutuhan | Verifikasi |
| :--- | :--- | :--- |
| **NFR-SEC-01** | Kata sandi dan PIN sandi harus disimpan dalam bentuk hash menggunakan bcrypt atau argon2id. | Inspeksi basis data |
| **NFR-SEC-02** | Session harus diregenerasi setelah login dan saat session dibuat, memiliki timeout idle 30 menit, dan logout harus menghapus session dan cookie. | AC-SYS-03 |
| **NFR-SEC-03** | Cookie harus menggunakan atribut `HttpOnly`, `Secure`, dan `SameSite`. | Inspeksi respons HTTP |
| **NFR-SEC-04** | Sistem harus menerapkan MFA Hybrid yang otomatis aktif setelah login pertama & setup PIN sandi 6 digit (Email OTP online / PIN sandi offline), recovery code sekali pakai, anti-replay OTP, proteksi brute-force lockout, serta tanpa bypass MFA setelah aktif. | AC-SYS-03 |
| **NFR-SEC-05** | Seluruh field form harus divalidasi di sisi server. Kuantitas dan nilai uang harus divalidasi numerik serta menolak nilai negatif atau nol. | AC-D1-01, AC-D2-01 |
| **NFR-SEC-06** | Sistem harus mencegah serangan web: anti-XSS (seluruh output di-escape), token CSRF pada form dan AJAX, mass assignment protection (`$allowedFields`), pencegahan open redirect (whitelist), dan validasi file upload bila ada. | AC-SYS-03 |
| **NFR-SEC-07** | Pemeriksaan permission wajib dilakukan di sisi server, bukan hanya di antarmuka. | AC-D1-05 |
| **NFR-SEC-08** | Kredensial harus disimpan di environment (`.env`), tidak masuk repository, dan pengembangan hanya memakai data development/dummy. | Inspeksi repository |
| **NFR-SEC-09*** | Berkas ekspor CSV wajib menerapkan sanitasi CSV/Formula Injection, mengecualikan seluruh kolom kredensial/rahasia, serta memvalidasi izin peran dan format ekspor di sisi server sesuai Tabel 2.4. | Pengujian keamanan & AC-SYS-03 |

### 4.2 Integritas Data dan Transaksi

**Tabel 4.2 Kebutuhan Integritas Data dan Transaksi**

| Kode | Kebutuhan | Verifikasi |
| :--- | :--- | :--- |
| **NFR-INT-01** | Seluruh proses posting (termasuk transaksi lintas domain via Service Contract) harus berjalan dalam satu database transaction dengan rollback penuh bila gagal, serta menggunakan row-level locking (`SELECT ... FOR UPDATE` pada `stock_balances` dan `document_sequences`). | AC-D2-03 |
| **NFR-INT-02** | Operasi penting harus mencegah request ganda sehingga tidak menggandakan stok atau dokumen. | AC-D2-02 |
| **NFR-INT-03** | Kuantitas dan nilai uang harus memakai tipe `numeric`, bukan floating point. | Inspeksi skema basis data |
| **NFR-INT-04** | Master Log Activity harus bersifat append-only dan tidak dapat diubah atau dihapus. | AC-D1-11 |
| **NFR-INT-05** | Nilai BOM (RM & JASA), harga/tarif standar item (`item_standard_costs`), faktor konversi satuan jual (`conversion_factor_snapshot`), dan nominal HPP harus disalin (snapshot) ke transaksi sehingga data historis tidak berubah akibat perubahan master. | AC-D3-07 |
| **NFR-INT-06*** | Nilai angka dan daftar baris pada hasil ekspor CSV/PDF wajib konsisten dengan tampilan layar serta filter aktif, memakai tipe numerik presisi tanpa pembulatan keliru, mencantumkan metadata waktu cetak dan nama pengguna pada PDF, serta tercatat di `master_log_activities` (`action = EXPORT`). | Pengujian integritas laporan |

### 4.3 Keandalan dan Penanganan Kesalahan

**Tabel 4.3 Kebutuhan Keandalan dan Penanganan Kesalahan**

| Kode | Kebutuhan | Verifikasi |
| :--- | :--- | :--- |
| **NFR-REL-01** | Setiap proses harus memiliki penanganan error dengan pesan yang jelas bagi pengguna tanpa membocorkan detail teknis atau stack trace. | Pengujian negatif |
| **NFR-REL-02** | Kegagalan pemanggilan API lintas domain tidak boleh meninggalkan data yang tersimpan setengah jalan. | AC-SYS-01 |

### 4.4 Arsitektur, Kompatibilitas, dan Pemeliharaan

**Tabel 4.4 Kebutuhan Arsitektur, Kompatibilitas, dan Pemeliharaan**

| Kode | Kebutuhan | Verifikasi |
| :--- | :--- | :--- |
| **NFR-ARC-01** | Sistem harus dibangun dengan PHP 8.5.x, CodeIgniter 4, Bootstrap 5.3.9, JavaScript, PostgreSQL 18, layanan SMTP untuk Email OTP, serta pustaka pembangkitan ekspor CSV/PDF sisi server (misalnya Dompdf/mPDF). | AC-SYS-04 |
| **NFR-ARC-02** | Sistem harus berarsitektur Modular Monolith, dengan setiap domain memiliki migration, service, API, UI, test, dan dokumentasi sendiri. | Inspeksi struktur kode |
| **NFR-ARC-03** | Integrasi transaksi internal antar-domain di dalam Modular Monolith harus melalui Service Contract / Interface dalam 1 DB Transaction, sementara REST API v1 diekspos terdokumentasi untuk konsumsi eksternal/pengujian. | AC-SYS-01 |
| **NFR-ARC-04** | Perubahan database hanya boleh melalui migration yang dapat dijalankan pada database development baru. | AC-SYS-04 |
| **NFR-ARC-05** | Pengembangan harus memakai Git feature branch dan Merge/Pull Request. | Riwayat repository |

### 4.5 Kegunaan dan Kinerja

**Tabel 4.5 Kebutuhan Kegunaan dan Kinerja**

| Kode | Kebutuhan | Verifikasi |
| :--- | :--- | :--- |
| **NFR-USA-01** | Antarmuka harus responsif berbasis Bootstrap 5.3.9, dengan AJAX atau datagrid yang sesuai untuk daftar data. | Uji antarmuka |
| **NFR-USA-02** | Status transaksi, peringatan (misalnya Near-Expiry dan Pending Material), serta pesan validasi harus tampil jelas. | Uji antarmuka |
| **NFR-PER-01** | Halaman daftar dan detail transaksi harus termuat dalam waktu wajar (target usulan $\le 3$ detik) pada data development. | Pengujian kinerja |
| **NFR-PER-02*** | Pembangkitan dan unduhan berkas ekspor pada data development (hingga 5.000 baris) harus selesai dalam waktu wajar (target usulan $\le 5$ detik untuk CSV dan $\le 10$ detik untuk PDF), dengan batas aman baris (maks. 10.000 baris CSV dan maks. 1.000 baris tabel PDF). | Pengujian kinerja |

### 4.6 Pengujian dan Dokumentasi

**Tabel 4.6 Kebutuhan Pengujian dan Dokumentasi**

| Kode | Kebutuhan | Verifikasi |
| :--- | :--- | :--- |
| **NFR-QA-01** | Harus tersedia unit test untuk business rule dan integration test untuk alur lintas domain, tanpa defect blocker atau critical pada fitur yang didemonstrasikan. | AC-SYS-04 |
| **NFR-QA-02** | Harus tersedia README (cara menjalankan), ERD, data dictionary, API contract, test case beserta bukti hasil, serta daftar known issues dan backlog. | AC-SYS-05 |

---

## 5. Kebutuhan Perilaku Sistem

### 5.1 Use Case Diagram
> *[Gambar 5.1: Use Case Diagram Sistem SCM & Production PT Jatim Food Nusantara — 9 Aktor, 32 Use Case (UC-01 s.d. UC-32)]*

### 5.2 Daftar Use Case

**Tabel 5.1 Daftar Use Case**

| ID | Nama Use Case | Aktor | Deskripsi Singkat | FR Terkait |
| :--- | :--- | :--- | :--- | :--- |
| **UC-01** | Login & Verifikasi MFA | Seluruh aktor | Login username & kata sandi; login pertama wajib buat PIN 6 digit (aktifkan MFA); login berikutnya Email OTP (online) / PIN sandi (offline) / recovery code. | FR-SYS-01, FR-SYS-02 |
| **UC-02** | Kelola Master User & Level | Admin Master Data | Mengelola akun pengguna dan level/peran (RBAC). | FR-SYS-06* |
| **UC-03** | Kelola Master Satuan, Konversi Satuan, Customer & Item | Admin Master Data | Mengelola Master Satuan (`units`), Konversi Satuan Jual FG (`item_unit_conversions`), customer, dan Master Item terpadu (`items`) beserta Margin Jual Standar FG. | FR-D1-01 |
| **UC-04** | Kelola Master Warehouse & Location | Admin Master Data | Mengelola master gudang (WH-RM, WH-PROD, WH-FG, WH-DEFECT) dan lokasi. | FR-D2-01 |
| **UC-05** | Kelola Skema Diskon & Harga Reject | Admin Master Data, Manager SO | Mengonfigurasi Skema Diskon Bertingkat (`discount_schemes` + `tiers` jsonb berbasis PCS), Margin Minimum, aksi Zona Bahaya, dan Harga Khusus Reject. | FR-D1-02, FR-D1-04 |
| **UC-06** | Kelola Master BOM (RM & Jasa/Utilitas) | PPIC Manager | Mengelola resep bahan baku fisik (RM, takaran dilebihkan sebagai cadangan QC) dan utilitas non-inventori (JASA) per level WO pada `bom_items`. | FR-D3-01, FR-D3-02b* |
| **UC-07** | Kelola Sales Order (Reguler & Reject) | Sales Staff | Membuat dan mengajukan SO Reguler/SO-REJ dengan kalkulasi diskon dan Validasi 3 Zona, serta memantau pemenuhan SO. | FR-D1-05 s.d. FR-D1-08, FR-D1-10 |
| **UC-08** | Approval Sales Order & Zona Peringatan | Manager SO | Menyetujui SO atau mengembalikannya ke Draft dengan catatan revisi, serta memutuskan transaksi Pending Zona Peringatan. | FR-D1-07, FR-D1-09 |
| **UC-09** | Ajukan Retur Penjualan ($\le 24$ Jam) | Sales Staff | Mengajukan RET berdasarkan DO berstatus Diterima sesuai item dan qty diterima, dalam batas 24 jam dari `received_at`. | FR-D1-11 |
| **UC-10** | Approval Retur Verified Defect | Manager SO | Memberi ACC pada RET yang telah berstatus Verified Defect untuk diteruskan ke gudang. | FR-D1-12 |
| **UC-11** | Kelola Production Order (PRO) | Production Staff (PPIC hanya melihat) | Membuat PRO dari satu SO atau konsolidasi SO, termasuk PRO Tambahan, memecahnya menjadi seluruh WO (`L1`, `L2`, `L3`, `WO-QC`), dan **merilis PRO/seluruh WO di awal** agar antrean SPBB Awal tampil semua di Gudang per WO. | FR-D3-03, FR-D3-04, FR-D3-09, FR-D3-12 |
| **UC-12** | Rilis & Eksekusi Work Order (L1 sampai L3) | Production Staff | **Merilis seluruh WO di awal** (memotong saldo sisa aktif `WH-PROD` secara FEFO berurutan `L1 -> L2 -> L3` sebelum memicu SPBB Awal per WO untuk selisih netto), lalu menjalankan **eksekusi WO secara berurutan** memakai bahan yang sudah siap di `WH-PROD` (tahap berikutnya hanya dimulai setelah tahap sebelumnya `Completed` & `LULUS` QC), mencatat eksekusi & sisa bahan layak pakai, serta melakukan Rework memakai bahan cadangan sampai lulus QC. | FR-D3-05, FR-D3-06, FR-D3-07, FR-D2-08 |
| **UC-13** | Ajukan Request SPBB Lanjutan | Production Staff | Mengajukan tambahan bahan baku sebagai pengecualian bila bahan cadangan Master BOM habis, wajib alasan dan notifikasi ke PPIC (`parent_spbb_id`). | FR-D2-06 |
| **UC-14** | Input PRO Result & HPP | Production Staff | Mencatat hasil akhir produksi berstatus Pending QC setelah seluruh WO Completed dan lulus QC, mengunci snapshot HPP bersih dan sisa bahan PRO. | FR-D3-08, FR-D3-09, FR-D3-10 |
| **UC-15** | Kelola Receiving RM (Batch/Lot & Expiry) | Warehouse Staff | Mencatat penerimaan bahan baku ke WH-RM dengan Batch/Lot unik dan `expired_date` wajib. | FR-D2-02, FR-D2-13 |
| **UC-16** | Kelola SPBB FEFO (Awal, Lanjutan, WO-QC) | Warehouse Staff | **Memproses antrean SPBB seluruh WO yang telah dirilis di awal** (pengeluaran **per WO** dari `WH-RM` ke `WH-PROD`) serta SPBB Lanjutan dan WO-QC dengan prioritas FEFO, blokir batch Expired, dan split batch. | FR-D2-06, FR-D2-07, FR-D2-13 |
| **UC-17** | Kelola IR Receipt & Return Receipt | Warehouse Staff | Memposting hasil IR (Accepted ke WH-FG, Rejected ke WH-DEFECT, Hold tidak diposting) dan menerima barang retur defect ke WH-DEFECT. | FR-D2-09, FR-D2-10, FR-D2-11 |
| **UC-18** | Monitor Umur Stok & Kartu Stok (Ledger) | Warehouse Staff, PPIC Manager, Production Staff | Melihat status umur batch bahan baku di WH-RM & sisa WH-PROD (Aktif, Near-Expiry, Expired), saldo, dan riwayat mutasi dari Stock Ledger. | FR-D2-03, FR-D2-04, FR-D2-05 |
| **UC-19** | Barang Keluar DO | Warehouse Staff | Mengeluarkan barang fisik sesuai alokasi `so_id` untuk DO, mengubah status DO menjadi Kirim, dan memperbarui progres SO. | FR-D2-12, FR-D2-13 |
| **UC-20** | Input Kebutuhan Inspeksi (WO-QC) | QC Inspector | Menetapkan atau menyesuaikan daftar kebutuhan inspeksi (`QC_CONSUMABLE`) pada `WO-QC` saat PRO Awal dibuat **sebelum `WO-QC` dirilis di awal**. | FR-D4-12* |
| **UC-21** | Kelola Inspection Report (3 Parameter Mutu) | QC Inspector | Membuat IR atas PRO Result dengan 3 parameter mutu (Kerapatan Segel, Berat per Pak $\ge 100$ g, Visual Kemasan & Integritas Gas), membagi qty Accepted, Hold (wajib catatan), dan Rejected. | FR-D4-01, FR-D4-02, FR-D4-03 |
| **UC-22** | Selesaikan Hold & Disposisi Reject | QC Inspector | Menyelesaikan status Hold (Release/Confirm) dan menetapkan disposisi Dijual Kembali pada barang Rejected. | FR-D4-04, FR-D4-05 |
| **UC-23** | Verifikasi IR Retur & Buat IR Retur | QC Inspector | Memverifikasi dokumen IR historis untuk klaim retur dan membuat IR Retur atas barang fisik yang kembali. | FR-D4-09, FR-D4-10, FR-D1-12 |
| **UC-24** | Kelola Delivery Order (Reguler, REJ, Pengganti) | Logistics Staff | Membuat DO Reguler, DO-REJ, dan DO Pengganti sesuai batas saldo dan sisa qty SO. | FR-D4-06, FR-D4-07, FR-D4-11 |
| **UC-25** | Konfirmasi DO Diterima (`received_at`) | Logistics Staff | Mengubah status DO dari Kirim menjadi Diterima dan mencatat `received_at`. | FR-D4-08 |
| **UC-26** | Lihat Laporan Penjualan & Laba Rugi | Sales Staff, Manager SO, Manajemen | Melihat Laporan Penjualan, Laporan Status SO, dan Laporan Laba Rugi (Sales Staff tanpa Laba Rugi). | FR-D1-10, FR-D1-13 |
| **UC-27** | Lihat Laporan Produksi & HPP | PPIC Manager, Production Staff, Manager SO, Manajemen | Melihat status PRO/WO dan rekap HPP per level beserta HPP per unit. | FR-D3-08, FR-D3-11 |
| **UC-28** | Lihat Master Log Activity | Admin Master Data, Manajemen, Manager SO | Menelusuri jejak audit append-only dengan filter periode, domain, user, atau nomor dokumen. | FR-SYS-03 |
| **UC-29** | Export Laporan, Master Data & Dokumen (CSV/PDF) | Seluruh aktor (Tabel 2.4) | Mengekspor laporan, daftar data master, dan dokumen operasional (SPBB, IR, DO) ke PDF/CSV sesuai filter aktif dan RBAC. | FR-SYS-07*, FR-SYS-08*, FR-D1-15*, FR-D2-14*, FR-D3-13*, FR-D4-13* |
| **UC-30** | Kelola Master Harga Standar Item (RM & Jasa) | Admin Master Data, PPIC Manager | Mengelola Master Harga/Tarif Standar Item (`item_standard_costs`) mencakup RM sekaligus JASA (listrik, air, gas). | FR-D3-02 |
| **UC-31** | Kelola Master Parameter QC | Admin Master Data, QC Inspector | Mengelola Master Parameter Mutu QC (`qc_parameters`) per tahap inspeksi (`WO_L1`, `WO_L2`, `WO_L3`, `WO_QC`, `FINAL_IR`). | FR-D4-14* |
| **UC-32** | Inspeksi QC In-Process per Lini WO (L1, L2, L3, WO-QC) | QC Inspector | Pengecekan mutu wajib di setiap lini WO (`QCI-YYYYMM-XXXX`), menetapkan `LULUS`/`TIDAK_LULUS` sebagai gatekeeper **mulai eksekusi (`In Progress`)** WO berikutnya atau input `PRO Result`. Gagal mengubah WO menjadi `Rework` sampai lulus. | FR-D4-15* |

### 5.3 Spesifikasi Use Case (Ringkasan Teknis UC-01 s.d. UC-32)

> *Catatan: Setiap Use Case mencakup Aktor, Precondition, Postcondition, Alur Normal, Alur Alternatif/Kegagalan, serta Validasi & Pesan Kesalahan baku yang dirangkum secara lengkap pada Bab 6 (`VAL-001` s.d. `VAL-137`).*

- **UC-01 (Login & Verifikasi MFA)**: Login pertama (`mfa_enabled = false`) wajib membuat PIN sandi 6 digit (`pin_hash`) yang otomatis menyalakan MFA. Login berikutnya memakai Email OTP (SMTP) saat online atau PIN sandi saat offline, atau recovery code sekali pakai. Lockout (`failed_login_count` & `locked_until`) melindungi dari brute-force; session idle 30 menit.
- **UC-02 (Master User & Level)**: Admin mengelola user dan RBAC. User baru dibuat dengan `mfa_enabled = false`. User yang sudah dipakai dinonaktifkan, bukan dihapus permanen.
- **UC-03 (Master Satuan, Konversi Satuan, Customer & Item)**: Admin mengelola `units`, `item_unit_conversions` (PCS/PACK/DUS/KARTON/PALLET), `customers`, `items` (`FG`, `RM`, `JASA`, `QC_CONSUMABLE`), dan Margin Jual Standar FG (`item_selling_prices`).
- **UC-04 (Master Warehouse & Location)**: Admin mengelola gudang (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) dan lokasi rak. Lokasi bersaldo tidak dapat dinonaktifkan.
- **UC-05 (Skema Diskon & Harga Reject)**: Admin/Manager SO mengelola `discount_schemes` (`tiers` jsonb berbasis PCS, metode Progresif/All-Unit, Margin Minimum, aksi Zona Bahaya Auto-Cap/Hard Block) dan `reject_price_schemes`.
- **UC-06 (Master BOM RM & Jasa/Utilitas)**: PPIC Manager mengelola `bom_items` (RM dengan takaran dilebihkan sebagai cadangan QC & JASA non-inventori) per level WO (L1–L3) dengan kalkulasi otomatis `bom_levels.overhead_utility_rate`.
- **UC-07 (Sales Order Reguler & Reject)**: Sales membuat SO Reguler (multi-satuan, Harga Jual Normal = Estimasi HPP D3 $\times$ faktor konversi + Margin Standar, Diskon Progresif berbasis `qty_ordered_base`, Validasi 3 Zona) atau SO-REJ (validasi saldo WH-DEFECT Siap Jual, bypass produksi).
- **UC-08 (Approval SO & Zona Peringatan)**: Manager SO menyetujui SO (final, tanpa Cancel) atau mengembalikan ke Draft dengan catatan revisi wajib.
- **UC-09 (Ajukan Retur Penjualan $\le$ 24 Jam)**: Sales mengajukan RET dari DO Diterima dalam $\le 24$ jam sejak `received_at`, tanpa foto/video, sesuai item dan sisa qty diterima DO.
- **UC-10 (Approval Retur Verified Defect)**: Manager SO memberi ACC atas RET berstatus Verified Defect agar lanjut ke Return Receipt.
- **UC-11 (Production Order / PRO)**: Production Staff membuat PRO (Tunggal, Konsolidasi FG sama dengan `priority_order`, atau PRO Tambahan Retur) dalam PCS, memecah menjadi seluruh WO (`L1`, `L2`, `L3`, dan `WO-QC`) berstatus `Draft`, menyimpan snapshot pada `wo_bom_snapshots`, dan **merilis PRO/seluruh WO di awal** setelah kebutuhan `WO-QC` terisi (`UC-20`). PPIC Manager hanya membaca.
- **UC-12 (Rilis & Eksekusi WO)**: Production Staff **merilis seluruh WO (`L1`, `L2`, `L3`, `WO-QC`) di awal** setelah cek stok gabungan (`WH-PROD` + `WH-RM`), memotong saldo sisa aktif `WH-PROD` secara FEFO (berurutan `L1 -> L2 -> L3`) sebelum mengirim permintaan SPBB Awal **per WO** ke D2. Setelah SPBB diposting Gudang dan bahan siap di `WH-PROD`, eksekusi (`In Progress`) dijalankan berurutan (mulai tahap berikutnya terkunci hingga SPBB WO terkait `Posted` dan tahap sebelumnya `Completed` & `LULUS` QC). Bila QC gagal, WO masuk `Rework` memakai bahan cadangan di `WH-PROD` tanpa SPBB baru, diulang sampai lulus QC. `PROD_CONSUME` diposting setelah WO `Completed` & lulus QC.
- **UC-13 (Request SPBB Lanjutan)**: Pengecualian oleh Production Staff bila bahan cadangan Master BOM habis. Wajib mengacu `parent_spbb_id`, mengisi alasan bahan habis, dan mengirim notifikasi ke PPIC Manager.
- **UC-14 (Input PRO Result & HPP)**: Production Staff menginput hasil produksi aktual setelah seluruh WO Completed & LULUS QC, mengunci snapshot HPP bersih (termasuk pengurang sisa bahan WH-PROD) dan mengirim ke D4.
- **UC-15 (Receiving RM)**: Warehouse Staff menerima RM mandiri tanpa PO ke WH-RM, menghasilkan Batch/Lot unik dengan `expired_date > receipt_date`. Menolak item JASA.
- **UC-16 (SPBB FEFO)**: Warehouse Staff memproses seluruh antrean SPBB Awal yang langsung tampil saat PRO/WO dirilis di awal (**per WO** dari `WH-RM` ke `WH-PROD`), SPBB Lanjutan, dan SPBB `WO-QC` dengan urutan FEFO, blokir batch Expired, dan split batch.
- **UC-17 (IR Receipt & Return Receipt)**: Warehouse Staff memposting IR (Accepted ke WH-FG terkunci `so_id` sesuai `priority_order`, Rejected ke WH-DEFECT, Hold tidak diposting) dan Return Receipt (`RR-YYYYMM-XXXX`, wajib `expired_date` & `source_batch_id`) ke WH-DEFECT yang menurunkan `qty_delivered` SO.
- **UC-18 (Monitor Umur Stok & Kartu Stok)**: Pemantauan status Aktif, Near-Expiry ($\le 14$ hari), dan Expired di WH-RM & WH-PROD serta Kartu Stok berbasis Stock Ledger.
- **UC-19 (Barang Keluar DO)**: Warehouse Staff melakukan picking batch & rak (`do_dispatch_allocations`) sebesar `qty_delivered_base` (PCS), mengunci `stock_balances` (`SELECT ... FOR UPDATE`), mengubah DO menjadi Kirim, dan memperbarui progres SO.
- **UC-20 (Input Kebutuhan Inspeksi WO-QC)**: QC Inspector menetapkan/menyesuaikan kebutuhan consumable uji mutu pada `WO-QC` saat PRO Draft **sebelum `WO-QC` dirilis di awal**.
- **UC-21 (Inspection Report Akhir)**: QC Inspector membuat 1 IR aktif per PRO Result dengan parameter mutu baku, membagi qty Accepted + Hold (wajib `hold_notes`) + Rejected = Qty PRO Result, lalu memposting ke D2.
- **UC-22 (Selesaikan Hold & Disposisi Reject)**: QC Inspector melakukan Release (Accepted) / Confirm (Rejected) atas Hold, dan menetapkan disposisi Dijual Kembali agar stok WH-DEFECT berstatus Siap Jual Reject.
- **UC-23 (Verifikasi IR Retur & Buat IR Retur)**: QC Inspector memverifikasi IR historis (bagus $\rightarrow$ Cancelled + Bukti IR; defect $\rightarrow$ Verified Defect) dan membuat IR Retur setelah Return Receipt diposting.
- **UC-24 (Delivery Order)**: Logistics Staff membuat DO Reguler, DO-REJ, dan DO Pengganti (`return_id`, `is_billable = false`) sesuai satuan pesanan dan batas saldo.
- **UC-25 (Konfirmasi DO Diterima)**: Logistics Staff mengubah DO Kirim menjadi Diterima dan mencatat `received_at`.
- **UC-26 (Laporan Penjualan & Laba Rugi)**: Laporan Penjualan, Status SO, dan Laba Rugi (Net Sales $-$ Total HPP Produksi D3; Sales Staff dilarang melihat Laba Rugi).
- **UC-27 (Laporan Produksi & HPP)**: Status PRO/WO dan Rekap HPP berbasis snapshot historis.
- **UC-28 (Master Log Activity)**: Log Viewer append-only dengan filter periode, domain, user, dan nomor dokumen.
- **UC-29 (Export CSV/PDF)**: Ekspor laporan, master data, dan dokumen operasional sesuai Tabel 2.4, sanitasi CSV Injection, kop/metadata PDF, dan tercatat di log (`action = EXPORT`).
- **UC-30 (Master Harga Standar Item RM & Jasa)**: Admin/PPIC mengelola `item_standard_costs` (1 tarif aktif per item RM/JASA).
- **UC-31 (Master Parameter QC)**: Admin/QC mengelola `qc_parameters` untuk 4 tahap WO & `FINAL_IR`.
- **UC-32 (Inspeksi QC In-Process per Lini WO)**: QC Inspector memeriksa setiap lini WO (`QCI-YYYYMM-XXXX`). Gagal $\ge 1$ parameter wajib otomatis `TIDAK_LULUS` (wajib notes) dan mengubah WO ke `Rework`, menahan mulai eksekusi (`In Progress`) lini WO berikutnya atau input `PRO Result`. Inspeksi ulang menambah `check_sequence` tanpa menimpa histori.

### 5.4 Alur Kerja Sistem
Dokumen ini mencakup 11 diagram alur kerja (*swimlane flowchart*):
- **5.4.1** Alur Keseluruhan dari Pesanan sampai Pengiriman
- **5.4.2** Alur Pesanan Penjualan
- **5.4.3** Alur Penerimaan Bahan Baku
- **5.4.4** Alur Permintaan Bahan ke Gudang (SPBB — seluruh WO dirilis di awal dan diproses per WO)
- **5.4.5** Alur Penerimaan Hasil QC (IR Receipt)
- **5.4.6** Alur Pengeluaran Barang untuk Pengiriman (DO)
- **5.4.7** Alur Penerimaan Barang Retur (Return Receipt)
- **5.4.8** Alur Produksi dan HPP (rilis PRO serentak di awal, eksekusi berurutan dengan gatekeeper QC di setiap lini)
- **5.4.9** Alur QC dan Pengiriman (SPBB WO-QC terbit saat rilis awal PRO, inspeksi berjenjang)
- **5.4.10** Alur Retur Barang Maksimal 24 Jam
- **5.4.11** Alur Export Laporan dan Dokumen (CSV/PDF)

---

## 6. Aturan Validasi Input dan Pesan Kesalahan

Seluruh validasi dijalankan di sisi server, pesan kesalahan ditampilkan dalam Bahasa Indonesia tanpa membocorkan detail teknis.

| ID | Form / Field | Aturan Validasi | Pesan Kesalahan | Acuan |
| :--- | :--- | :--- | :--- | :--- |
| **VAL-001** | Seluruh form & AJAX / CSRF | Wajib membawa token CSRF valid. | "Sesi form tidak valid. Muat ulang halaman dan coba lagi." | UC-01; NFR-SEC-06 |
| **VAL-002** | Seluruh form / Qty & uang | Numerik, menolak nilai negatif maupun nol. | "Qty harus berupa angka lebih dari 0." | NFR-SEC-05; NFR-INT-03 |
| **VAL-003** | Seluruh aksi / Permission | Hak akses diperiksa di sisi server. | "Anda tidak memiliki hak akses untuk aksi ini." | FR-SYS-01; NFR-SEC-07 |
| **VAL-004** | Proses posting / API gagal | DB Transaction rollback penuh tanpa stack trace. | "Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi." | FR-D2-13; NFR-INT-01 |
| **VAL-005** | Login / Username & Password | Kedua field wajib diisi. | "Username dan kata sandi wajib diisi." | UC-01; FR-SYS-01 |
| **VAL-006** | Login / Kredensial | Cocok dengan hash kata sandi. | "Username atau kata sandi salah." | UC-01; NFR-SEC-01 |
| **VAL-007** | MFA / OTP atau PIN | Validasi Email OTP (online) / PIN 6 digit (offline), anti-replay. | "Kode OTP tidak valid, sudah kedaluwarsa, atau sudah digunakan." / "PIN sandi tidak valid. Silakan coba kembali." | UC-01; FR-SYS-02 |
| **VAL-007b** | Login Pertama / PIN Awal | Wajib 6 digit angka & konfirmasi cocok. | "PIN sandi wajib berupa 6 digit angka dan konfirmasi PIN harus sesuai." | UC-01; FR-SYS-02 |
| **VAL-007c** | Login / Lockout Brute-Force | Gagal password/OTP/PIN $\ge$ batas mengunci via `locked_until`. | "Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data." | UC-01; NFR-SEC-04 |
| **VAL-008** | MFA / Recovery Code | Sekali pakai (hash). | "Recovery code tidak valid atau sudah digunakan." | UC-01; FR-SYS-02 |
| **VAL-009** | Session / Idle Timeout | Berakhir setelah idle 30 menit. | "Sesi berakhir karena tidak aktif. Silakan login kembali." | UC-01; NFR-SEC-02 |
| **VAL-010** | User & Level / Field wajib | Seluruh field wajib terisi. | "Field [nama field] wajib diisi." | UC-02; FR-SYS-06* |
| **VAL-011** | User / Username | Username harus unik. | "Username sudah digunakan." | UC-02; FR-SYS-06* |
| **VAL-012** | User / Level | Level harus terdaftar. | "Level tidak valid." | UC-02; FR-SYS-06* |
| **VAL-013** | User / Kata sandi | Memenuhi ketentuan & disimpan hash. | "Kata sandi tidak memenuhi ketentuan." | UC-02; NFR-SEC-01 |
| **VAL-014** | User & Level / Hak akses | Hanya Admin Master Data. | "Anda tidak memiliki hak akses untuk aksi ini." | UC-02; NFR-SEC-07 |
| **VAL-015** | Customer & Item / Kode | Wajib diisi dan unik. | "Kode sudah digunakan atau belum diisi." | UC-03; FR-D1-01 |
| **VAL-016** | Customer & Item / Nama | Wajib diisi. | "Nama wajib diisi." | UC-03; FR-D1-01 |
| **VAL-017** | Customer / Alamat & Kontak | Wajib diisi. | "Alamat pengiriman dan kontak wajib diisi." | UC-03; FR-D1-01 |
| **VAL-018** | Item FG / Margin Standar | $> 0$ dan $\ge$ Margin Minimum. | "Margin jual standar harus berupa angka lebih dari 0 dan tidak lebih kecil dari margin minimum." | UC-03; NFR-SEC-05 |
| **VAL-018b** | Satuan & Konversi | Kode `units` unik; `unit_id` aktif; `conversion_factor > 0` & unik per `(item_id, unit_id)`. | "Satuan wajib dipilih dari daftar Master Satuan yang aktif." / "Faktor konversi satuan jual harus lebih dari 0 dan kombinasi item-satuan tidak boleh duplikat." | UC-03; FR-D1-01 |
| **VAL-019** | Customer & Item / Hak akses | Hanya Admin Master Data. | "Anda tidak memiliki hak akses untuk aksi ini." | UC-03; BR-01 |
| **VAL-020** | Warehouse/Location / Kode | Kode unik. | "Kode gudang atau lokasi sudah digunakan." | UC-04; FR-D2-01 |
| **VAL-021** | Location / Gudang induk | Wajib dipilih. | "Gudang induk wajib dipilih untuk lokasi." | UC-04; FR-D2-01 |
| **VAL-022** | Location / Nonaktif | Tidak boleh dinonaktifkan jika saldo $> 0$. | "Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok." | UC-04; BR-05 |
| **VAL-023** | Warehouse/Location / Akses | Hanya Admin Master Data. | "Anda tidak memiliki hak akses untuk aksi ini." | UC-04; FR-D2-01 |
| **VAL-024** | Skema Diskon / Tier | Rentang tier jsonb tidak tumpang tindih (berbasis PCS). | "Rentang tier tidak boleh tumpang tindih." | UC-05; FR-D1-02 |
| **VAL-025** | Skema Diskon / Persen | Rentang 0 sampai 100. | "Persentase diskon harus antara 0 dan 100." | UC-05; FR-D1-02 |
| **VAL-026** | Skema Diskon / Margin Min | Numerik, tidak negatif. | "Margin minimum harus berupa angka dan tidak boleh negatif." | UC-05; FR-D1-02 |
| **VAL-027** | Skema Diskon / Zona Bahaya | Wajib pilih Auto-Cap atau Hard Block. | "Aksi Zona Bahaya wajib dipilih (Auto-Cap atau Hard Block)." | UC-05; FR-D1-02 |
| **VAL-028** | Harga Reject / Harga | Harus $> 0$. | "Harga khusus Reject harus lebih dari 0." | UC-05; FR-D1-04 |
| **VAL-029** | Skema Diskon / Hak akses | Hanya peran berwenang. | "Anda tidak memiliki hak akses untuk aksi ini." | UC-05; NFR-SEC-07 |
| **VAL-030** | Master BOM / Takaran | Harus $> 0$. | "Takaran harus berupa angka lebih dari 0." | UC-06; FR-D3-01 |
| **VAL-031** | Master BOM / Komponen | Aktif di `items` dengan `item_type IN ('RM','JASA')`. | "Komponen bahan baku atau utilitas jasa tidak ditemukan pada master item." | UC-06; FR-D3-01 |
| **VAL-032** | Master BOM / Overhead | Otomatis $\ge 0$. | "Tarif overhead harus berupa angka dan tidak boleh negatif." | UC-06; FR-D3-02 |
| **VAL-032b** | Master BOM / Harga Standar | Setiap komponen wajib punya harga aktif di `item_standard_costs`. | "Komponen BOM tidak aktif atau belum memiliki harga/tarif standar aktif." | UC-06; FR-D3-02b* |
| **VAL-033** | Master BOM / Hak akses | Hanya PPIC Manager (CRU). | "Anda tidak memiliki hak untuk mengubah BOM dan Preset Overhead." | UC-06; FR-D3-02 |
| **VAL-033a** | Master BOM / Takaran Cadangan | Takaran dilebihkan PPIC harus $> 0$. | "Takaran bahan harus berupa angka lebih dari 0." | UC-06; FR-D3-01 |
| **VAL-034** | SO / Customer | Dipilih dari master customer. | "Customer tidak valid. Pilih customer dari daftar master." | UC-07; FR-D1-05 |
| **VAL-035** | SO / Detail item | Minimal 1 item. | "SO harus memiliki minimal satu item." | UC-07; FR-D1-05 |
| **VAL-036** | SO / Satuan & Qty | Satuan aktif di `item_unit_conversions`, `qty_ordered > 0`. | "Satuan pesanan tidak terdaftar atau tidak aktif untuk item ini." / "Qty harus berupa angka lebih dari 0." | UC-07; FR-D1-05 |
| **VAL-037** | SO / Harga Jual Normal | Hasil kalkulasi $> 0$. | "Harga harus berupa angka lebih dari 0." | UC-07; FR-D1-05 |
| **VAL-038** | SO / Zona Peringatan | Harga netto $<$ Floor Price $\rightarrow$ Pending Approval. | "Harga netto di bawah batas margin minimum. SO berstatus Pending Approval dan menunggu keputusan Manager SO." | UC-07; FR-D1-07 |
| **VAL-039** | SO / Zona Bahaya Hard Block | Harga netto $<$ HPP $\rightarrow$ ditolak. | "Harga netto di bawah HPP. Transaksi ditolak, sesuaikan diskon." | UC-07; FR-D1-07 |
| **VAL-040** | SO / Zona Bahaya Auto-Cap | Diskon dipangkas ke batas maksimal aman. | "Diskon dipangkas otomatis ke batas maksimal aman." | UC-07; FR-D1-07 |
| **VAL-041** | SO-REJ / Qty | `qty_ordered_base <= saldo WH-DEFECT`. | "Qty melebihi saldo stok Reject yang tersedia." | UC-07; FR-D1-08 |
| **VAL-042** | SO / API D2 atau D3 gagal | Rollback penuh. | "Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi." | UC-07; NFR-REL-02 |
| **VAL-043** | Approval SO / Hak akses | Hanya Manager SO. | "Anda tidak memiliki hak akses untuk menyetujui SO." | UC-08; FR-D1-09 |
| **VAL-044** | Return Revision / Catatan | Wajib diisi. | "Catatan revisi wajib diisi." | UC-08; FR-D1-09 |
| **VAL-045** | Approval SO / Status | SO sudah diproses tidak dapat diubah. | "SO ini sudah diproses dan tidak dapat diubah." | UC-08; BR-02 |
| **VAL-046** | Approval SO / Rekalkulasi | Hard Block jika harga netto $<$ HPP. | "Harga netto di bawah HPP. Transaksi ditolak, sesuaikan diskon." | UC-08; FR-D1-07 |
| **VAL-047** | Retur / Status DO | Hanya DO berstatus Diterima. | "Retur hanya dapat diajukan untuk DO berstatus Diterima." | UC-09; FR-D1-11 |
| **VAL-048** | Retur / Batas 24 Jam | Maksimal 24 jam sejak `received_at`. | "Pengajuan retur melewati batas 24 jam sejak barang diterima." | UC-09; FR-D1-11 |
| **VAL-049** | Retur / Item & Qty | Item sesuai DO; $0 < \text{qty\_return} \le \text{sisa qty diterima DO}$. | "Qty retur harus lebih dari 0 dan tidak melebihi kuantitas barang yang diterima pada DO." | UC-09; FR-D1-11 |
| **VAL-050** | Retur / Minimal item | Minimal 1 item sesuai DO. | "Pilih minimal satu item retur yang sesuai dengan barang yang diterima pada DO." | UC-09; FR-D1-11 |
| **VAL-051** | Retur / Hak akses | Hanya Sales Staff. | "Anda tidak memiliki hak akses untuk aksi ini." | UC-09; NFR-SEC-07 |
| **VAL-052** | ACC Retur / Hak akses | Hanya Manager SO. | "Anda tidak memiliki hak akses untuk menyetujui retur." | UC-10; FR-D1-12 |
| **VAL-053** | ACC Retur / Status | Harus Verified Defect. | "RET belum berstatus Verified Defect." | UC-10; FR-D1-12 |
| **VAL-054** | ACC Retur / Duplikasi | Sudah diproses tidak dapat diubah. | "RET ini sudah diproses dan tidak dapat diubah." | UC-10; BR-22c |
| **VAL-055** | PRO / Status SO | Hanya Approved / Partially Delivered. | "PRO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered." | UC-11; FR-D3-03 |
| **VAL-056** | PRO / BOM Aktif | FG wajib punya BOM & Overhead aktif. | "Master BOM atau Preset Overhead untuk item ini belum tersedia." | UC-11; FR-D3-01 |
| **VAL-057** | PRO / Alokasi SO | $\sum \text{qty\_allocated} = \text{qty PRO}$. | "Total alokasi per SO harus sama dengan qty PRO." | UC-11; FR-D3-03 |
| **VAL-058** | PRO Konsolidasi / Item FG | Harus item FG yang sama. | "Konsolidasi hanya dapat dilakukan untuk item FG yang sama." | UC-11; FR-D3-03 |
| **VAL-059** | PRO / Qty | $> 0$. | "Qty harus berupa angka lebih dari 0." | UC-11; NFR-SEC-05 |
| **VAL-059a** | PRO / Hak akses | Hanya Production Staff (CRU); PPIC hanya melihat (R). | "Anda tidak memiliki hak untuk membuat atau mengubah PRO." | UC-11; NFR-SEC-07 |
| **VAL-060** | Rilis PRO / Release WO / Stok RM | Stok RM gabungan dicek melalui API D2 untuk setiap WO yang dirilis di awal. WO dengan stok kurang tetap `Draft` atau `Pending Material` dan PPIC/Gudang diberi notifikasi. | "Stok bahan baku tidak mencukupi. WO berstatus Pending Material." | UC-12; FR-D3-05 |
| **VAL-061** | Mulai Eksekusi WO (`In Progress`) / Prasyarat Tahap Sebelumnya, SPBB, & QC | WO tahap berikutnya (`L2`, `L3`, `WO-QC`) hanya dapat dimulai (`In Progress`) setelah SPBB WO tersebut diposting Gudang (atau 100% tercukupi `WH-PROD`) DAN WO tahap sebelumnya berstatus `Completed` serta dinyatakan `LULUS` QC (`qc_status = LULUS`) melalui `UC-32`. | "WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC." / "WO belum dapat dijalankan karena SPBB Awal untuk WO ini belum diposting Gudang." | UC-12; UC-32; FR-D3-06 |
| **VAL-062** | Rilis PRO / Release WO / Status WO | Hanya WO berstatus `Draft` atau `Pending Material` (saat rilis ulang setelah stok tersedia) yang dapat dirilis menjadi `Released`. | "WO tidak dapat dirilis karena statusnya bukan Draft atau Pending Material." | UC-12; FR-D3-04 |
| **VAL-063** | Eksekusi WO / `qty_output` | Numerik $\ge 0$. | "Qty output harus berupa angka dan tidak boleh negatif." | UC-12; FR-D3-07 |
| **VAL-063b** | Eksekusi WO / `qty_leftover` & Expired | $0 \le \text{qty\_leftover} \le \text{total bahan WO}$; terkunci setelah PRO Result; blokir batch Expired. | "Qty sisa bahan baku tidak boleh negatif dan tidak boleh melebihi total bahan yang diterima WO." / "Sisa bahan baku tidak dapat diubah karena PRO Result dan snapshot HPP sudah dikunci." / "Batch bahan sisa di Gudang Produksi sudah kedaluwarsa (Expired) dan tidak dapat digunakan." | UC-12; UC-14 |
| **VAL-063c** | Rework WO / Catatan | Hanya untuk status Rework; catatan perbaikan wajib. | "Catatan perbaikan wajib diisi untuk WO berstatus Rework." / "Perbaikan hanya dapat dilakukan pada Work Order berstatus Rework." | UC-12; UC-32 |
| **VAL-064** | Eksekusi WO / Waktu | Waktu selesai $\ge$ waktu mulai. | "Waktu selesai tidak boleh lebih awal dari waktu mulai." | UC-12; FR-D3-07 |
| **VAL-065** | SPBB Lanjutan / Acuan | Wajib mengacu `parent_spbb_id` valid. | "Request SPBB Lanjutan harus mengacu pada SPBB Awal yang valid." | UC-13; BR-17 |
| **VAL-066** | SPBB Lanjutan / Qty | $> 0$. | "Qty tambahan harus berupa angka lebih dari 0." | UC-13; NFR-SEC-05 |
| **VAL-067** | SPBB Lanjutan / Status WO | Hanya untuk WO In Progress atau Rework. | "Request hanya dapat diajukan untuk WO yang sedang berjalan atau berstatus Rework." | UC-13; BR-18d |
| **VAL-068** | SPBB Lanjutan / Item | Terdaftar pada BOM level terkait. | "Item tidak terdaftar pada BOM level ini." | UC-13; BR-18a |
| **VAL-068a** | SPBB Lanjutan / Alasan | Wajib alasan cadangan habis; ditolak jika cadangan masih ada. | "Alasan kenapa bahan yang sudah dilebihkan habis wajib diisi untuk SPBB Lanjutan." / "Bahan yang sudah dilebihkan masih tersedia di Gudang Produksi, gunakan bahan itu dulu sebelum mengajukan SPBB Lanjutan." | UC-13; FR-D3-07 |
| **VAL-069** | PRO Result / Prasyarat | Seluruh WO (L1–L3 & WO-QC) Completed & LULUS QC. | "PRO Result belum dapat diinput. Seluruh WO (L1-L3 & WO-QC) harus Completed, Lulus QC, dan kebutuhan bahan terpenuhi." | UC-14; FR-D3-10 |
| **VAL-070** | PRO Result / Qty | $> 0$. | "Qty hasil produksi harus berupa angka lebih dari 0." | UC-14; FR-D3-10 |
| **VAL-071** | PRO Result / Duplikasi | 1 PRO = 1 PRO Result. | "PRO Result untuk PRO ini sudah dibuat." | UC-14; BR-10 |
| **VAL-072** | PRO Result / Gagal sistem | Rollback penuh. | "Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi." | UC-14; NFR-INT-01 |
| **VAL-077** | Receiving RM / Item | Aktif & `item_type = RM` (tolak JASA). | "Item bahan baku tidak ditemukan, tidak aktif, atau bertipe non-inventori (Jasa)." | UC-15; FR-D2-02 |
| **VAL-078** | Receiving RM / Gudang | Hanya WH-RM. | "Penerimaan bahan baku hanya diperbolehkan masuk ke gudang WH-RM." | UC-15; FR-D2-02 |
| **VAL-079** | Receiving RM / Qty | $> 0$. | "Kuantitas penerimaan harus berupa angka lebih besar dari 0." | UC-15; FR-D2-02 |
| **VAL-080** | Receiving RM / `expired_date` | Wajib & $>$ tanggal terima. | "Tanggal kedaluwarsa wajib diisi dan harus lebih besar dari tanggal terima." | UC-15; FR-D2-02 |
| **VAL-081** | SPBB Awal / Status WO | Hanya WO (`L1`, `L2`, `L3`, `WO-QC`) berstatus `Released` (seluruh WO yang dirilis di awal tampil di antrean Gudang). | "SPBB Awal hanya dapat dibuat untuk Work Order berstatus Released." | UC-16; FR-D2-06 |
| **VAL-082** | SPBB Awal / Duplikasi | 1 level WO = 1 SPBB Awal. | "SPBB untuk level Work Order ini sudah pernah diterbitkan." | UC-16; FR-D2-06 |
| **VAL-083** | SPBB Lanjutan / `parent_spbb_id` | Wajib valid. | "SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid." | UC-16; BR-17 |
| **VAL-084** | SPBB / Batch Expired | Diblokir. | "Batch/Lot sudah kedaluwarsa (Expired) dan tidak dapat dikeluarkan." | UC-16; FR-D2-05 |
| **VAL-085** | SPBB / Qty keluar | $> 0$ & $\le$ saldo batch. | "Kuantitas keluar harus > 0 dan tidak boleh melebihi saldo Batch/Lot tersedia." | UC-16; FR-D2-07 |
| **VAL-086** | IR/Return Receipt / Duplikasi | Anti double-posting. | "Dokumen IR atau RET ini sudah pernah diposting sebelumnya." | UC-17; FR-D2-13 |
| **VAL-087** | IR Receipt / `expired_date` FG | Wajib & $>$ tanggal terima. | "Tanggal kedaluwarsa produk jadi wajib diisi dan harus lebih besar dari tanggal terima." | UC-17; FR-D2-09 |
| **VAL-088** | Return Receipt / Status RET | Hanya RET Approved. | "Return Receipt hanya dapat diposting untuk dokumen RET berstatus Approved." | UC-17; FR-D2-11 |
| **VAL-089** | Return Receipt / `qty_received` | $0 < \text{qty\_received} \le \text{qty\_return}$. | "Kuantitas diterima harus > 0 dan tidak boleh melebihi qty_return." | UC-17; FR-D2-11 |
| **VAL-089b** | Return Receipt / `expired_date` | Wajib diisi dari batch asal/fisik. | "Tanggal kedaluwarsa barang retur wajib diisi sesuai batch asal atau kemasan fisik." | UC-17; FR-D2-11 |
| **VAL-090** | Return Receipt / Gudang | Wajib WH-DEFECT. | "Barang retur defect wajib masuk ke gudang WH-DEFECT dan dilarang masuk WH-FG." | UC-17; FR-D2-11 |
| **VAL-091** | Kartu Stok / Tanggal | Tanggal awal $\le$ tanggal akhir. | "Tanggal awal filter tidak boleh lebih besar dari tanggal akhir." | UC-18; FR-D2-04 |
| **VAL-092** | Halaman Stok / Hak akses | Hanya peran berwenang. | "Anda tidak memiliki hak akses untuk melihat informasi stok ini." | UC-18; NFR-SEC-07 |
| **VAL-093** | Barang Keluar DO / Status | Anti double-posting. | "Dokumen DO sudah berstatus Kirim/Diterima dan tidak dapat diposting ulang." | UC-19; FR-D2-12 |
| **VAL-094** | Barang Keluar DO / Qty | $\le$ saldo tersedia. | "Kuantitas keluar melebihi saldo tersedia pada gudang sumber." | UC-19; FR-D2-12 |
| **VAL-095** | Barang Keluar DO / `so_id` | Stok WH-FG terkunci per `so_id`. | "Stok WH-FG terkunci untuk SO lain dan tidak dapat digunakan untuk DO ini." | UC-19; FR-D2-10 |
| **VAL-095b** | Barang Keluar DO / Picking | $\sum \text{qty\_picked} = \text{qty\_delivered\_base}$ & $\le \text{qty\_on\_hand}$. | "Total kuantitas alokasi batch dan lokasi rak harus sama dengan kuantitas Delivery Order dan tidak melebihi saldo rak terkait." | UC-19; FR-D2-12 |
| **VAL-096** | WO-QC / Item | Minimal 1 item. | "Minimal satu item kebutuhan inspeksi wajib diinput pada WO-QC." | UC-20; FR-D4-12* |
| **VAL-097** | WO-QC / Qty | $> 0$. | "Kuantitas kebutuhan inspeksi harus berupa angka lebih besar dari 0." | UC-20; FR-D4-12* |
| **VAL-098** | WO-QC / Status | Terkunci setelah Released. | "Kebutuhan inspeksi tidak dapat diubah karena WO-QC sudah dirilis." | UC-20; FR-D4-12* |
| **VAL-099** | IR / Duplikasi | 1 PRO Result = 1 IR aktif. | "PRO Result ini sudah memiliki Inspection Report aktif." | UC-21; FR-D4-01 |
| **VAL-100** | IR / Pembagian Qty | Accepted + Hold + Rejected = Qty PRO Result. | "Jumlah Accepted + Hold + Rejected harus sama dengan Qty PRO Result." | UC-21; FR-D4-02 |
| **VAL-101** | IR / Parameter Mutu | Syarat Accepted: seluruh parameter mutu lulus. | "Qty tidak dapat dinyatakan Accepted karena ketiga parameter mutu (Kerapatan Segel Lulus, Berat per Pak >= 100,00 gram [Memenuhi Standar], dan Visual Kemasan & Integritas Gas OK) belum terpenuhi." | UC-21; FR-D4-01 |
| **VAL-102** | IR / Qty negatif | Tidak boleh negatif. | "Nilai Accepted, Hold, dan Rejected tidak boleh bernilai negatif." | UC-21; FR-D4-02 |
| **VAL-102b** | IR / `hold_notes` | Wajib diisi bila `qty_hold > 0`. | "Catatan alasan barang Hold wajib diisi apabila kuantitas Hold lebih dari 0." | UC-21; FR-D4-02 |
| **VAL-103** | Hold / Qty selesai | $0 < \text{qty} \le \text{sisa Hold}$. | "Kuantitas Release/Confirm harus > 0 dan tidak boleh melebihi sisa qty Hold." | UC-22; FR-D4-04 |
| **VAL-104** | Reject / Disposisi | Wajib dipilih. | "Disposisi tindak lanjut barang Rejected wajib dipilih." | UC-22; FR-D4-05 |
| **VAL-105** | Hold / Status | Sudah selesai tidak dapat diproses ulang. | "Status Hold pada dokumen IR ini sudah diselesaikan sebelumnya." | UC-22; FR-D4-04 |
| **VAL-106** | Verifikasi Retur / Status | Hanya RET Pending QC. | "Verifikasi hanya dapat dilakukan pada dokumen RET berstatus Pending QC." | UC-23; FR-D4-09 |
| **VAL-107** | Verifikasi & IR Retur / Catatan | Hasil pemeriksaan / klasifikasi kerusakan wajib diisi. | "Hasil pemeriksaan atau klasifikasi kerusakan wajib diisi." | UC-23; FR-D4-10 |
| **VAL-108** | IR Retur / Prasyarat | Return Receipt wajib sudah diposting. | "IR Retur baru dapat dibuat setelah Return Receipt diposting ke WH-DEFECT." | UC-23; FR-D4-10 |
| **VAL-109** | DO Reguler & Pengganti / Qty | $0 < \text{qty\_delivered\_base} \le \min(\text{Sisa SO Base}, \text{Saldo WH-FG SO})$. | "Qty DO harus > 0 dan tidak boleh melebihi MIN(Sisa Qty SO, Saldo WH-FG milik SO)." | UC-24; FR-D4-06 |
| **VAL-110** | DO-REJ / Qty | $0 < \text{qty\_delivered\_base} \le \min(\text{Sisa SO-REJ Base}, \text{Saldo WH-DEFECT})$. | "Qty DO-REJ harus > 0 dan tidak boleh melebihi MIN(Sisa Qty SO-REJ, Saldo WH-DEFECT Tersedia)." | UC-24; FR-D4-07 |
| **VAL-111** | DO / Status SO | Hanya SO Approved / Partially Delivered. | "DO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered." | UC-24; FR-D4-06 |
| **VAL-112** | DO Pengganti / `return_id` | Wajib valid (tanpa tagihan baru). | "DO Pengganti wajib mengacu pada dokumen Retur (return_id) yang valid." | UC-24; FR-D4-11 |
| **VAL-113** | Konfirmasi DO / Status | Hanya DO berstatus Kirim. | "Konfirmasi Diterima hanya dapat dilakukan pada DO yang berstatus Kirim." | UC-25; FR-D4-08 |
| **VAL-114** | Konfirmasi DO / Duplikasi | Sudah Diterima tidak dapat dikonfirmasi ulang. | "Dokumen DO ini sudah berstatus Diterima sebelumnya." | UC-25; FR-D4-08 |
| **VAL-115** | Laporan Laba Rugi / Akses | Sales Staff dilarang. | "Anda tidak memiliki hak akses untuk melihat Laporan Laba Rugi." | UC-26; BR-S11 |
| **VAL-116** | Laporan D1 / Tanggal | Awal $\le$ akhir. | "Tanggal awal periode tidak boleh lebih besar dari tanggal akhir." | UC-26; FR-D1-13 |
| **VAL-117** | Laporan Laba Rugi / API D3 | Gagal API D3 $\rightarrow$ pesan error aman. | "Gagal memuat data Rekap HPP dari modul Produksi. Silakan coba kembali." | UC-26; FR-D1-13 |
| **VAL-118** | Laporan D3 / Tanggal | Awal $\le$ akhir. | "Tanggal awal filter tidak boleh lebih besar dari tanggal akhir." | UC-27; FR-D3-11 |
| **VAL-119** | Laporan D3 / Hak akses | Hanya peran berwenang. | "Anda tidak memiliki hak akses untuk melihat Laporan Produksi dan HPP." | UC-27; NFR-SEC-07 |
| **VAL-120** | Log Viewer / Tanggal | Awal $\le$ akhir. | "Tanggal mulai tidak boleh lebih besar dari tanggal selesai." | UC-28; FR-SYS-03 |
| **VAL-121** | Log Viewer / Hak akses | Hanya Admin, Manajemen, Manager SO. | "Anda tidak memiliki hak akses untuk melihat Master Log Activity." | UC-28; FR-SYS-03 |
| **VAL-122** | Log / Ubah atau Hapus | Append-only, dilarang ubah/hapus. | "Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus." | UC-28; NFR-INT-04 |
| **VAL-123** | Export / Hak akses data | Sesuai Tabel 2.4. | "Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini." | UC-29; FR-SYS-07*; NFR-SEC-07 |
| **VAL-124** | Export / Format | Sesuai Tabel 2.4. | "Format ekspor [format] tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda." | UC-29; FR-SYS-07*; BR-S13* |
| **VAL-125** | Export / Tanggal | Awal $\le$ akhir. | "Tanggal awal periode tidak boleh lebih besar dari tanggal akhir." | UC-29; FR-SYS-07* |
| **VAL-126** | Export / Data kosong | Dataset tidak boleh kosong. | "Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat." | UC-29; FR-SYS-07* |
| **VAL-127** | Export / Batas baris | Maks. 10.000 CSV; maks. 1.000 PDF. | "Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu." | UC-29; NFR-PER-02* |
| **VAL-128** | Export Lintas Domain / API | Gagal API $\rightarrow$ batalkan ekspor. | "Gagal memuat data lintas domain yang diperlukan untuk ekspor. Silakan coba kembali." | UC-29; FR-D1-15*; NFR-REL-02 |
| **VAL-129** | Generator Berkas / Render | Error aman tanpa stack trace. | "Gagal membuat berkas ekspor. Silakan coba kembali." | UC-29; NFR-SEC-09*; NFR-REL-01 |
| **VAL-130** | Harga Standar / Item | Aktif dengan `item_type IN ('RM','JASA')`. | "Item bahan baku (RM) atau jasa/utilitas (JASA) tidak ditemukan atau tidak aktif." | UC-30; FR-D3-02 |
| **VAL-131** | Harga Standar / Nilai | Numerik $\ge 0$. | "Harga atau tarif standar harus berupa angka dan tidak boleh negatif." | UC-30; FR-D3-02 |
| **VAL-132** | Harga Standar / Unik Aktif | 1 tarif aktif per item. | "Konfigurasi harga standar aktif untuk item ini gagal diperbarui." | UC-30; FR-D3-02 |
| **VAL-133** | Harga Standar / Hak akses | Admin (CRUD) & PPIC (CRU). | "Anda tidak memiliki hak untuk mengubah Master Harga Standar Item." | UC-30; FR-D3-02 |
| **VAL-134** | Parameter QC / Kode & Batas | Kode unik; batas numerik valid (`max >= min`). | "Kode parameter QC sudah digunakan atau batas standar numerik tidak valid." | UC-31; FR-D4-14* |
| **VAL-135** | Parameter QC / Hak akses | Admin (CRUD) & QC Inspector (CRU). | "Anda tidak memiliki hak akses untuk mengubah Master Parameter QC." | UC-31; FR-D4-14* |
| **VAL-136** | QC Lini WO / Status WO | Hanya WO Completed yang belum `LULUS`. | "Inspeksi QC lini hanya dapat dilakukan pada Work Order berstatus Completed yang belum Lulus QC." | UC-32; FR-D4-15* |
| **VAL-137** | QC Lini WO / Parameter Wajib | Semua wajib diisi; gagal $\ge 1 \rightarrow$ otomatis `TIDAK_LULUS` + wajib `notes`. | "Seluruh parameter wajib harus diisi, dan catatan temuan wajib diisi apabila terdapat parameter yang tidak lulus." | UC-32; FR-D4-15* |

---

## 7. Pemetaan Requirement

### 7.1 Functional Requirement $\rightarrow$ Use Case $\rightarrow$ Fitur $\rightarrow$ Test Case
Cakupan pemetaan mencakup **65 Functional Requirements** (8 SYS, 14 D1, 14 D2, 14 D3, 15 D4) yang terhubung ke **32 Use Cases** dan **180 Test Cases** (lihat detail skenario uji pada Lampiran B).

### 7.2 Business Rule $\rightarrow$ Mekanisme Penerapan $\rightarrow$ Test Case
Mencakup **35 Business Rules**: `BR-01`, `BR-02`, `BR-05`, `BR-07`, `BR-08`, `BR-09`, `BR-10`, `BR-12`, `BR-15a`, `BR-15c`, `BR-16`, `BR-17`, `BR-18a` s.d. `BR-18g`, `BR-22a` s.d. `BR-22d`, serta `BR-S01` s.d. `BR-S13*`:
- **`BR-18c`**: Seluruh WO dapat dirilis di awal untuk penyiapan bahan, tetapi eksekusi WO (`In Progress`) dijalankan berurutan; WO tahap berikutnya (`L2`, `L3`, `WO-QC`) hanya dapat dimulai setelah SPBB-nya diposting (atau tercukupi `WH-PROD`) DAN WO tahap sebelumnya `Completed` serta dinyatakan `LULUS` QC (`qc_status = LULUS` pada `UC-32`).
- **`BR-18d`**: Saat PRO/seluruh WO dirilis di awal, sistem memotong kebutuhan dengan saldo sisa aktif `WH-PROD` secara FEFO (berurutan `L1 -> L2 -> L3`) dan menerbitkan antrean SPBB Awal **per WO** sekaligus ke Gudang untuk selisih netto RM; Gudang mengirimkan bahan per WO ke `WH-PROD`; bila kebutuhan suatu WO 100% tercukupi `WH-PROD`, SPBB Awal untuk WO tersebut tidak diterbitkan.
- **`BR-18f`**: Sebelum PRO/WO dirilis di awal, ketersediaan stok RM aktif gabungan `WH-PROD` (sisa belum Expired) dan `WH-RM` harus dicek untuk seluruh WO. Bila kurang pada suatu WO, WO tersebut tetap `Draft` atau `Pending Material`.

---

## Lampiran A: ERD dan Data Dictionary (53 Tabel)

> *[Diagram ERD: Overview ERD, Domain 0 Core System (12 Tabel), Domain D1 Sales (7 Tabel), Domain D2 Warehouse (14 Tabel), Domain D3 Production (9 Tabel), Domain D4 Quality & Logistics (11 Tabel) — Total 53 Tabel PostgreSQL 18]*

### A.1 Core System & Master Data Bersama (12 Tabel)
1. **`roles`**: `id` (PK), `code` (UQ), `name`, `description`, `created_at`, `updated_at`.
2. **`permissions`**: `id` (PK), `code` (UQ), `domain_code` (`SYS|D1|D2|D3|D4`), `description`.
3. **`role_permissions`**: `role_id` (PK, FK), `permission_id` (PK, FK).
4. **`users`**: `id` (PK), `full_name`, `username` (UQ), `email` (UQ), `password_hash`, `role_id` (FK), `is_active`, `pin_hash`, `pin_set_at`, `first_login_completed_at`, `mfa_enabled` (default `false`), `failed_login_count`, `locked_until`, `last_login_at`, `created_at`, `updated_at`.
5. **`user_recovery_codes`**: `id` (PK), `user_id` (FK), `code_hash`, `used_at`, `created_at`.
6. **`email_otp_codes`**: `id` (PK), `user_id` (FK), `otp_hash`, `expires_at`, `used_at`, `created_at`.
7. **`document_sequences`**: `id` (PK), `doc_type`, `period_ym`, `last_number` (row-lock `SELECT ... FOR UPDATE`), `updated_at`.
8. **`master_log_activities`** (Append-Only): `id` (PK), `event_category`, `domain_code`, `action`, `status`, `entity_type`, `entity_id`, `entity_label`, `document_number`, `parent_spbb_id`, `old_values` (jsonb), `new_values` (jsonb), `payload` (jsonb), `source`, `user_id`, `actor_username`, `role_code`, `ip_address`, `user_agent`, `created_at`.
9. **`units`**: `id` (PK), `code` (UQ), `name`, `description`, `is_active`, `created_at`, `updated_at`.
10. **`items`**: `id` (PK), `code` (UQ), `name`, `item_type` (`FG|RM|JASA|QC_CONSUMABLE`), `unit_id` (FK), `is_active`, `created_at`, `updated_at`.
11. **`item_unit_conversions`**: `id` (PK), `item_id` (FK), `unit_id` (FK), `conversion_factor` (`numeric(15,4) > 0`), `is_default_sales`, `is_active`, `created_at`, `updated_at`.
12. **`customers`**: `id` (PK), `code` (UQ), `name`, `shipping_address`, `contact_info`, `is_active`, `created_at`, `updated_at`.

### A.2 Domain D1: Sales & Procurement (7 Tabel)
1. **`item_selling_prices`**: `id` (PK), `item_id`, `standard_margin_pct`, `effective_date`, `is_active`, `created_by`, `created_at`, `updated_at`.
2. **`discount_schemes`**: `id` (PK), `name`, `item_id`, `method` (`PROGRESIF|ALL_UNIT`), `min_margin_pct`, `danger_zone_action` (`AUTO_CAP|HARD_BLOCK`), `tiers` (jsonb), `is_active`, `created_at`, `updated_at`.
3. **`reject_price_schemes`**: `id` (PK), `item_id`, `reject_price`, `is_active`, `created_at`, `updated_at`.
4. **`sales_orders`**: `id` (PK), `so_number` (UQ), `so_type` (`REGULER|REJECT`), `customer_id`, `so_date`, `status`, `hpp_zone`, `gross_amount`, `total_discount_amount`, `net_amount`, `revision_notes`, `created_by`, `approved_by`, `approved_at`, `created_at`, `updated_at`.
5. **`sales_order_items`**: `id` (PK), `sales_order_id`, `item_id`, `unit_id`, `conversion_factor_snapshot`, `qty_ordered`, `qty_ordered_base`, `qty_delivered`, `qty_delivered_base`, `base_unit_price`, `standard_margin_pct_snapshot`, `tiered_discount_amount`, `auto_cap_adjustment`, `net_unit_price`, `subtotal_net`, `estimated_hpp_unit_snapshot`, `floor_price_snapshot`, `hpp_zone`, `selling_price_id`, `discount_scheme_id`, `reject_price_scheme_id`.
6. **`sales_returns`**: `id` (PK), `return_number` (UQ), `delivery_order_id`, `sales_order_id`, `status`, `do_received_at_snapshot`, `submitted_at`, `claim_notes`, `ir_evidence_id`, `qc_verification_notes`, `qc_verified_by`, `qc_verified_at`, `approved_by`, `approved_at`, `created_by`, `created_at`, `updated_at`.
7. **`sales_return_items`**: `id` (PK), `sales_return_id`, `delivery_order_item_id`, `sales_order_item_id`, `item_id`, `unit_id`, `conversion_factor_snapshot`, `qty_return`, `qty_return_base`, `qty_received_defect`, `qty_received_defect_base`, `qty_replaced`, `qty_replaced_base`.

### A.3 Domain D2: Warehouse & Inventory (14 Tabel)
1. **`warehouses`**: `id` (PK), `code` (UQ: `WH-RM|WH-PROD|WH-FG|WH-DEFECT`), `name`, `is_active`, `created_at`, `updated_at`.
2. **`warehouse_locations`**: `id` (PK), `warehouse_id`, `code` (UQ), `name`, `is_active`, `created_at`, `updated_at`.
3. **`batches`**: `id` (PK), `batch_number` (UQ), `item_id`, `source_type` (`RECEIVING_RM|IR_RECEIPT|RETURN_RECEIPT`), `expired_date`, `reject_disposition` (`NONE|SIAP_JUAL_REJECT`), `created_at`, `updated_at`.
4. **`rm_receivings`**: `id` (PK), `receiving_number` (UQ), `supplier_doc_ref`, `receipt_date`, `warehouse_id`, `notes`, `idempotency_key` (UQ), `created_by`, `created_at`.
5. **`rm_receiving_items`**: `id` (PK), `rm_receiving_id`, `item_id`, `location_id`, `batch_id` (UQ), `qty_received`, `expired_date`.
6. **`spbb_documents`**: `id` (PK), `spbb_number` (UQ), `spbb_type` (`AWAL|LANJUTAN|WO_QC`), `pro_id`, `wo_id`, `parent_spbb_id`, `status`, `request_notes`, `idempotency_key` (UQ), `requested_by`, `posted_by`, `posted_at`, `created_at`, `updated_at`.
7. **`spbb_items`**: `id` (PK), `spbb_id`, `item_id`, `batch_id`, `source_location_id`, `dest_location_id`, `qty_requested`, `qty_issued`, `standard_cost_snapshot`.
8. **`ir_receipts`**: `id` (PK), `ir_receipt_number` (UQ), `inspection_report_id`, `hold_resolution_id` (UQ), `receipt_date`, `idempotency_key` (UQ), `posted_by`, `created_at`.
9. **`ir_receipt_items`**: `id` (PK), `ir_receipt_id`, `item_id`, `qc_category` (`ACCEPTED|REJECTED`), `sales_order_id`, `warehouse_id`, `location_id`, `batch_id`, `qty_received`, `expired_date`.
10. **`return_receipts`**: `id` (PK), `rr_number` (UQ), `sales_return_id` (UQ), `receipt_date`, `warehouse_id`, `notes`, `idempotency_key` (UQ), `posted_by`, `created_at`.
11. **`return_receipt_items`**: `id` (PK), `return_receipt_id`, `sales_return_item_id`, `item_id`, `location_id`, `source_batch_id`, `batch_id`, `qty_received`, `expired_date`.
12. **`do_dispatch_allocations`**: `id` (PK), `delivery_order_id`, `delivery_order_item_id`, `item_id`, `warehouse_id`, `location_id`, `batch_id`, `sales_order_id`, `qty_picked`, `dispatched_by`, `dispatched_at`.
13. **`stock_balances`**: `id` (PK), `item_id`, `warehouse_id`, `location_id`, `batch_id`, `sales_order_id`, `qty_on_hand` (`>= 0`, row-lock), `updated_at`.
14. **`stock_ledger`** (Append-Only): `id` (PK), `movement_type` (`IN|OUT`), `item_id`, `warehouse_id`, `location_id`, `batch_id`, `sales_order_id`, `qty_change`, `reference_type`, `reference_id`, `reference_number`, `notes`, `created_by`, `created_at`.

### A.4 Domain D3: Production (9 Tabel)
1. **`item_standard_costs`**: `id` (PK), `item_id`, `standard_cost`, `effective_date`, `is_active`, `created_by`, `updated_by`, `created_at`, `updated_at`.
2. **`bom_headers`**: `id` (PK), `item_fg_id`, `version`, `is_active`, `notes`, `created_by`, `updated_by`, `created_at`, `updated_at`.
3. **`bom_levels`**: `id` (PK), `bom_header_id`, `level_no` (`1|2|3`), `level_name`, `overhead_utility_rate`.
4. **`bom_items`**: `id` (PK), `bom_level_id`, `item_id` (`RM|JASA`), `qty_per_unit`.
5. **`production_orders`**: `id` (PK), `pro_number` (UQ), `pro_type` (`TUNGGAL|KONSOLIDASI|TAMBAHAN_RETUR`), `item_fg_id`, `bom_header_id`, `qty_target`, `status`, `total_hpp_material`, `total_hpp_overhead`, `total_hpp_spbb_lanjutan`, `total_hpp_leftover_deduction`, `total_hpp`, `hpp_per_unit`, `created_by`, `created_at`, `updated_at`.
6. **`pro_so_allocations`**: `id` (PK), `pro_id`, `sales_order_id`, `sales_order_item_id`, `sales_return_id`, `priority_order`, `qty_allocated`, `qty_fulfilled`.
7. **`work_orders`**: `id` (PK), `pro_id`, `wo_number` (UQ), `wo_type` (`L1|L2|L3|QC`), `level_name`, `status` (`Draft|Pending Material|Released|In Progress|Rework|Completed`), `qc_status` (`PENDING|LULUS|TIDAK_LULUS` — diperbarui oleh D4; `TIDAK_LULUS` mengubah status WO menjadi `Rework` dan menahan **mulai eksekusi (`In Progress`)** WO berikutnya serta `PRO Result` sampai `Completed` & `qc_status = LULUS`), `qty_target`, `qty_output`, `overhead_rate_snapshot`, `hpp_material_snapshot`, `hpp_overhead_snapshot`, `hpp_level_total`, `started_at`, `completed_at`, `operator_name`, `execution_notes`, `released_by`, `released_at`, `created_at`, `updated_at`.
8. **`wo_bom_snapshots`**: `id` (PK), `work_order_id`, `item_id`, `item_type_snapshot` (`RM|JASA`), `item_standard_cost_id`, `qty_per_unit_snapshot`, `qty_required`, `qty_from_wh_prod`, `qty_leftover`, `qty_consumed`, `standard_cost_snapshot`, `subtotal_cost`.
9. **`pro_results`**: `id` (PK), `pro_id` (UQ), `qty_produced`, `status` (`Pending QC|Inspected`), `total_hpp_snapshot`, `hpp_per_unit_snapshot`, `created_by`, `created_at`.

### A.5 Domain D4: Quality & Logistics (11 Tabel)
1. **`qc_parameters`**: `id` (PK), `code` (UQ), `name`, `inspection_stage` (`WO_L1|WO_L2|WO_L3|WO_QC|FINAL_IR`), `data_type` (`BOOLEAN_STATUS|NUMERIC_MIN|NUMERIC_MAX|NUMERIC_RANGE`), `min_value`, `max_value`, `unit_label`, `pass_label`, `fail_label`, `description`, `is_mandatory`, `is_active`, `created_at`, `updated_at`.
2. **`wo_qc_requirements`**: `id` (PK), `work_order_id`, `item_id`, `qty_required`, `created_by`, `created_at`, `updated_at`.
3. **`wo_qc_inspections`**: `id` (PK), `inspection_number` (UQ: `QCI-YYYYMM-XXXX`), `pro_id`, `work_order_id`, `wo_type`, `check_sequence`, `result_status` (`LULUS|TIDAK_LULUS`), `notes`, `inspector_id`, `inspected_at`, `created_at`, `updated_at`.
4. **`wo_qc_inspection_details`**: `id` (PK), `wo_qc_inspection_id`, `qc_parameter_id`, `measured_value`, `result_label`, `is_passed`, `notes`.
5. **`inspection_reports`**: `id` (PK), `ir_number` (UQ), `pro_result_id` (UQ), `seal_integrity`, `net_weight_gram`, `net_weight_status`, `packaging_gas_integrity`, `packaging_gas_integrity_notes`, `qty_inspected`, `qty_accepted`, `qty_hold`, `hold_notes`, `qty_rejected`, `qty_hold_remaining`, `status`, `inspector_id`, `inspected_at`, `created_at`, `updated_at`.
6. **`ir_parameter_results`**: `id` (PK), `inspection_report_id`, `qc_parameter_id`, `measured_value`, `result_label`, `is_passed`, `notes`.
7. **`ir_hold_resolutions`**: `id` (PK), `inspection_report_id`, `resolution_type` (`RELEASE_ACCEPTED|CONFIRM_REJECTED`), `qty_resolved`, `notes`, `resolved_by`, `resolved_at`.
8. **`return_inspections`**: `id` (PK), `ir_return_number` (UQ), `sales_return_id`, `return_receipt_id` (UQ), `seal_integrity`, `net_weight_gram`, `net_weight_status`, `packaging_gas_integrity`, `defect_classification`, `physical_condition_notes`, `inspector_id`, `inspected_at`, `created_at`.
9. **`reject_dispositions`**: `id` (PK), `inspection_report_id`, `return_inspection_id`, `batch_id`, `item_id`, `qty_disposed`, `disposition_type` (`DIJUAL_KEMBALI`), `disposition_notes`, `decided_by`, `decided_at`.
10. **`delivery_orders`**: `id` (PK), `do_number` (UQ), `do_type` (`REGULER|REJECT|PENGGANTI`), `sales_order_id`, `sales_return_id`, `is_billable`, `status` (`Siap Kirim|Kirim|Diterima`), `shipping_address`, `delivery_notes`, `dispatched_by`, `dispatched_at`, `received_at`, `received_confirmed_by`, `created_by`, `created_at`, `updated_at`.
11. **`delivery_order_items`**: `id` (PK), `delivery_order_id`, `sales_order_item_id`, `item_id`, `unit_id`, `conversion_factor_snapshot`, `qty_delivered`, `qty_delivered_base`.

---

## Lampiran B: Ringkasan Test Case (180 Skenario)

Pengujian mencakup **180 skenario uji** yang terbagi ke dalam:
- **Lintas Domain (SYS)**: `TC-SYS-01-1` s.d. `TC-SYS-08-2` (Auth, MFA Hybrid Online/Offline, Lockout, Log Append-Only, Service Contract, Penomoran Dokumen, Master User, Export CSV/PDF & Sanitasi CSV Injection).
- **Domain D1 (Sales & Procurement)**: `TC-D1-01-1` s.d. `TC-D1-15-2` (Master Satuan & Konversi Multi-UoM, Skema Diskon 1 Tabel, Harga Reject, SO Reguler/Reject, Validasi 3 Zona, Approval SO, Retur $\le 24$ Jam, Laporan Penjualan & Laba Rugi, Export).
- **Domain D2 (Warehouse & Inventory)**: `TC-D2-01-1` s.d. `TC-D2-14-2` (Master Gudang, Receiving RM, Stock Ledger & Balances Row-Lock, Near-Expiry/Expired WH-RM & WH-PROD, SPBB FEFO per WO di awal PRO (`TC-D2-06-2`, `TC-D2-06-3`) & Split Batch, IR Receipt & Prioritas Konsolidasi, Return Receipt, Picking DO `do_dispatch_allocations`, Rollback & Anti Double-Submit, Export).
- **Domain D3 (Production)**: `TC-D3-01-1` s.d. `TC-D3-13-2` (Master BOM RM & JASA dengan Takaran Cadangan, Master Harga Standar, PRO Tunggal/Konsolidasi/Tambahan, WO Berlevel, Rilis PRO serentak di awal & Gatekeeper QC pada tahap mulai eksekusi (`TC-D3-06-1`, `TC-D3-06-2`, `TC-D3-06-2a`) & Rework Berulang, `PROD_CONSUME` Neto & `qty_leftover`, HPP Otomatis & Snapshot, PRO Result, Export).
- **Domain D4 (Quality & Logistics)**: `TC-D4-01-1` s.d. `TC-D4-15-3` (IR Akhir & `hold_notes`, Release/Confirm Hold, Disposisi Reject, DO Multi-Satuan/REJ/Pengganti, `received_at`, Verifikasi Retur & IR Retur, WO-QC, Master Parameter QC, Inspeksi QC Lini WO sebagai gatekeeper mulai eksekusi WO berikutnya (`TC-D4-15-1..3`) & Inspeksi Ulang, Export).
- **Lintas Domain SPBB Lanjutan (BR-17)**: `TC-BR17-1`, `TC-BR17-2`, `TC-BR17-2a`, `TC-BR17-3`.

---

## Lampiran C: Kontrak Integrasi Service Contract & REST API v1 Antar-Domain (33 Kontrak)

> *Catatan: Spesifikasi payload JSON, validasi HTTP status, dan pemetaan 29 relasi logis ERD v8 tercantum lengkap pada dokumen pendamping **`kontrak_api_pt_jatim_food_nusantara_v4.md`**.*

### C.1 Standar Global
- **Base URL**: `/api/v1/` (JSON UTF-8).
- **Internal Monolith**: Memakai PHP Service Contract / Interface dalam 1 DB Transaction (`SELECT ... FOR UPDATE`).
- **Header Wajib**: `Authorization: Bearer <token>`, `Idempotency-Key` (untuk POST/PATCH), `X-Request-Domain`, `X-Correlation-Id`.
- **Format Envelope**:

```json
// Respons Sukses (HTTP 200 / 201)
{
  "status": "success",
  "message": "Operasi berhasil diproses.",
  "data": { ... },
  "meta": { "timestamp": "2026-12-16T08:40:00+07:00", "domain": "D2" }
}

// Respons Gagal (HTTP 400 / 401 / 403 / 404 / 409 / 422 / 500)
{
  "status": "error",
  "error_code": "VAL-061",
  "message": "WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC.",
  "errors": { "work_order_id": ["WO-202612-0001-L1 masih berstatus qc_status = TIDAK_LULUS"] }
}
```

### C.2 Daftar Lengkap 33 Kontrak Integrasi (Selaras dengan Kontrak API v4)

| Kode | Endpoint REST API v1 & Service Contract | Pemilik | Konsumen | Fungsi Integrasi Utama |
| :--- | :--- | :---: | :---: | :--- |
| **API-01** | `POST /api/v1/logs/activities`<br>`AuditLogService::record()` | SYS | D1–D4 | Pencatatan jejak audit append-only ke `master_log_activities`. |
| **API-02** | `GET /api/v1/logs/activities`<br>`AuditLogService::search()` | SYS | D1 (MSO, MGT) | Pencarian, filter, dan sumber ekspor CSV/PDF Master Log Activity (Log Viewer). |
| **API-03** | `POST /api/v1/system/document-sequences/next`<br>`DocumentSequenceService::generateNext()` | SYS | D1–D4 | Penomoran dokumen transaksi otomatis berurutan per bulan (`YYYYMM`) dengan row-lock. |
| **API-04** | `GET /api/v1/sales-orders`<br>`SalesOrderQueryService::getOpenOrders()` | D1 | D3, D4 | Daftar SO Approved / Partially Delivered (multi-satuan + `*_base`). |
| **API-05** | `PATCH /api/v1/sales-orders/{id}/delivery-progress`<br>`SalesOrderProgressService::adjustProgress()` | D1 | D2 | Update `qty_delivered(_base)` & status SO saat DO Out / Return Receipt. |
| **API-06** | `GET /api/v1/returns`<br>`SalesReturnQueryService::listByStatus()` | D1 | D2, D3, D4 | Daftar Retur berdasarkan status untuk QC, Gudang, Produksi, & Logistik. |
| **API-07** | `PATCH /api/v1/returns/{id}/status`<br>`SalesReturnStateService::updateStatus()` | D1 | D2, D4 | Update siklus status RET & realisasi barang defect/pengganti. |
| **API-08** | `GET /api/v1/inventory/warehouses`<br>`WarehouseQueryService::listWithLocations()` | D2 | D2, D3 (PPIC) | Daftar Master Warehouse (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) & rak secara read-only. |
| **API-09** | `GET /api/v1/inventory/rm-availability`<br>`InventoryAvailabilityService::checkRmStock()` | D2 | D3 | Cek stok RM aktif gabungan `WH-PROD` (FEFO) + `WH-RM` untuk seluruh WO saat PRO dirilis di awal. |
| **API-10** | `POST /api/v1/inventory/spbb-requests`<br>`SpbbRequestService::createRequest()` | D2 | D3 | Buat antrean SPBB Awal per WO sekaligus saat PRO/WO dirilis di awal (selisih netto), SPBB Lanjutan, atau WO-QC. |
| **API-11** | `GET /api/v1/inventory/spbb-documents`<br>`SpbbQueryService::listByWorkOrder()` | D2 | D3, D4 | Daftar SPBB beserta status `Posted` dan `qty_issued` sebagai syarat mulai eksekusi WO (`VAL-061`), acuan `parent_spbb_id`, & syarat PRO Result. |
| **API-12** | `POST /api/v1/inventory/wh-prod/consume`<br>`WhProdConsumptionService::consumeNet()` | D2 | D3 | Potong `PROD_CONSUME` FEFO setelah WO `Completed` & `LULUS` QC sebesar konsumsi neto akhir. |
| **API-13** | `POST /api/v1/inventory/qc-receipt`<br>`IrReceiptQueueService::enqueueOrPost()` | D2 | D4 | Kirim hasil IR akhir & penyelesaian Hold ke antrean Gudang. |
| **API-14** | `PATCH /api/v1/inventory/batches/{id}/reject-disposition`<br>`BatchDispositionService::markSellableReject()` | D2 | D4 | Tandai batch WH-DEFECT menjadi `SIAP_JUAL_REJECT`. |
| **API-15** | `GET /api/v1/inventory/balances`<br>`StockBalanceQueryService::getAvailableBalances()` | D2 | D1, D3, D4 | Saldo real-time satuan dasar (WH-FG per `so_id`, WH-DEFECT, WH-PROD). |
| **API-16** | `GET /api/v1/inventory/stock-ledger`<br>`StockLedgerQueryService::getStockCard()` | D2 | D3 (PPIC, PRD) | Riwayat mutasi IN/OUT Kartu Stok dan status umur batch dari Stock Ledger. |
| **API-17** | `GET /api/v1/inventory/return-receipts`<br>`ReturnReceiptQueryService::listPosted()` | D2 | D4 | Daftar Return Receipt Posted sebagai syarat pembuatan IR Retur. |
| **API-18** | `GET /api/v1/inventory/do-dispatch-allocations`<br>`DispatchTraceService::getByDeliveryOrder()` | D2 | D1, D4 | Jejak picking batch & rak DO untuk penelusuran IR historis retur. |
| **API-19** | `GET /api/v1/production/hpp-estimate`<br>`HppEstimateService::getLatestUnitHpp()` | D3 | D1 | Estimasi HPP real-time per unit dasar (RM + JASA) untuk Harga Normal & 3 Zona. |
| **API-20** | `GET /api/v1/production/hpp-summary`<br>`HppReportService::getPeriodSummary()` | D3 | D1 | Rekap HPP Total bersih berbasis snapshot untuk Laporan Laba Rugi D1. |
| **API-21** | `GET /api/v1/production/work-orders`<br>`WorkOrderQueryService::listByFilter()` | D3 | D2, D4 | Daftar seluruh WO `Released` di awal untuk antrean SPBB per WO (D2), WO-QC Draft (D4), & antrean QC Lini (D4). |
| **API-22** | `PATCH /api/v1/production/work-orders/{id}/qc-status`<br>`WorkOrderQcGateService::updateQcStatus()` | D3 | D4 | Update `work_orders.qc_status` (`LULUS`/`TIDAK_LULUS` $\rightarrow$ `Rework`) sebagai gatekeeper mulai eksekusi WO berikutnya & PRO Result. |
| **API-23** | `PATCH /api/v1/production/work-orders/{id}/spbb-sync`<br>`WorkOrderMaterialSyncService::syncPostedSpbb()` | D3 | D2 | Sinkronisasi SPBB Posted sebagai pembuka kesiapan mulai eksekusi WO (`VAL-061`) & akumulasi biaya SPBB Lanjutan ke HPP PRO. |
| **API-24** | `GET /api/v1/production/pro/{id}/so-allocations`<br>`ProAllocationService::getOrderedAllocations()` | D3 | D2 | Daftar alokasi SO terurut `priority_order` untuk distribusi IR Receipt. |
| **API-25** | `PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment`<br>`ProAllocationService::recordFulfillment()` | D3 | D2 | Update `qty_fulfilled` pada `pro_so_allocations` setelah IR Receipt. |
| **API-26** | `GET /api/v1/production/pro-results`<br>`ProResultQueryService::listPendingQc()` | D3 | D2, D4 | Daftar dan detail PRO Result (`Pending QC` / `Inspected`) sebagai antrean QC Akhir (D4) & acuan IR Receipt (D2). |
| **API-27** | `PATCH /api/v1/production/pro-results/{id}/status`<br>`ProResultService::markInspected()` | D3 | D4 | Ubah status `pro_results` dari `Pending QC` menjadi `Inspected`. |
| **API-28** | `POST /api/v1/qc/pro-results`<br>`QcQueueService::registerProResult()` | D4 | D3 | Kirim PRO Result berstatus `Pending QC` ke antrean inspeksi akhir D4. |
| **API-29** | `GET /api/v1/qc/wo-requirements`<br>`WoQcRequirementService::getByWorkOrder()` | D4 | D2, D3 | Daftar kebutuhan consumable inspeksi pada WO-QC sebagai syarat rilis WO-QC di awal & penerbitan SPBB WO-QC. |
| **API-30** | `GET /api/v1/qc/wo-inspections`<br>`WoQcInspectionQueryService::listByWorkOrder()` | D4 | D3 (PPIC, PRD) | Riwayat inspeksi QC in-process per lini WO (`QCI-YYYYMM-XXXX`) beserta rincian parameter & temuan. |
| **API-31** | `GET /api/v1/qc/inspection-reports`<br>`InspectionReportQueryService::listOrGetEvidence()` | D4 | D1, D2 | Daftar antrean IR & Hold Resolution siap posting (D2) serta detail Dokumen Bukti IR historis (D1). |
| **API-32** | `GET /api/v1/delivery-orders`<br>`DeliveryOrderQueryService::listByStatus()` | D4 | D1, D2 | Daftar DO Siap Kirim (D2) dan DO Diterima beserta `received_at` (D1). |
| **API-33** | `PATCH /api/v1/delivery-orders/{id}/status`<br>`DeliveryOrderDispatchService::markDispatched()` | D4 | D2 | Ubah status DO dari `Siap Kirim` menjadi `Kirim` saat Barang Keluar DO. |