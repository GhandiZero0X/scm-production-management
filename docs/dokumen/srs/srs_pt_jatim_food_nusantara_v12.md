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
| **Last Updated** | 22 Desember 2026 |
| **Creation Date** | 7 Desember 2026 |
| **Cakupan Dokumen** | 32 UC, 65 FR, 28 NFR, 35 BR, 177 test case, 55 tabel, 33 kontrak API |

---

### Catatan Revisi 22 Desember 2026: Batch BTH-PRO, variansi hasil dan pemeriksaan QC tiap WO, cadangan WH-PROD, export D3, warna nomor dokumen, Master BOM versi baru, dan data contoh realistis

| Bagian yang Direvisi | Revisi |
| :--- | :--- |
| **Batch produksi BTH-PRO dan sub-batch reject** | Nomor batch produksi BTH-PRO dibuat saat WO pertama pada PRO dirilis dan dicatat pada production_orders.batch_number beserta batch_started_at. Formatnya BTH-PRO-YYYYMM-XXXXXX. Nomor yang sama dipakai pada PRO, seluruh WO, PRO Result, IR, IR Receipt, dan batch gudang hasil yang diterima di WH-FG sampai penelusuran pengiriman, sehingga batch tidak berganti nomor di tengah jalan. Bagian reject memakai sub-batch turunan dengan akhiran -RJ, contoh BTH-PRO-202612-000012-RJ. Batch reject tertelusur ke batch induknya melalui batches.parent_batch_id dan ke PRO melalui batches.pro_id. Nilai batches.batch_kind membedakan STANDARD untuk batch biasa, GOOD untuk hasil yang diterima, dan REJECT untuk sub-batch reject. |
| **Variansi hasil, pemeriksaan QC, dan berat sampel** | Hasil jadi, pemeriksaan QC, dan berat sampel. Target dan hasil tidak harus sama. Target L1 dan L2 dalam KG dan target L3 dalam PCS adalah sasaran, bukan nilai yang dipaksa sama dengan hasil. Production Staff mencatat hasil jadi aktual pada qty_output, yang boleh kurang atau lebih dari target, beserta alasan selisih pada variance_reason bila hasil jadi berbeda dari target. QC Inspector memeriksa seluruh hasil jadi batch pada tiap WO. Hasil pemeriksaan hanya lulus atau tidak lulus untuk seluruh batch tahap itu. Bila lulus, semua hasil jadi tahap itu lanjut ke tahap berikutnya. Bila tidak lulus, semua hasil tahap itu dikerjakan ulang (Rework) memakai cadangan WH-PROD, lalu diperiksa ulang sampai lulus. Reject hanya ditentukan pada Inspection Report akhir melalui qty accepted, hold, dan rejected, dan qty rejected masuk stok WH-DEFECT. Pada L3, QC Inspector mencatat berat sampel minimum sample_weight_min_g dan berat sampel rata-rata sample_weight_avg_g dalam gram. Berat sampel minimum standar adalah 100 gram sesuai berat bersih FG, rata-rata tidak boleh lebih kecil dari minimum, dan batch L3 tidak boleh dinyatakan lulus bila berat sampel minimum di bawah standar. |
| **Cadangan WH-PROD, rework, dan SPBB Lanjutan** | Cadangan Rework bahan fisik dialokasikan sejak awal di WH-PROD dan ditampilkan sebagai cadangan awal qty_reserve, cadangan terpakai qty_reserve_used, dan cadangan sisa yaitu qty_reserve dikurangi qty_reserve_used. Rework memakai cadangan WH-PROD yang masih ada secara langsung tanpa persetujuan PPIC. SPBB Lanjutan hanya boleh diajukan bila cadangan item yang diminta sudah habis, dan backend menolak pengajuan selama cadangan masih tersisa. Pengajuan SPBB Lanjutan wajib menyertakan alasan kenapa bahan yang sudah dilebihkan habis, terhubung ke SPBB Awal sebagai parent_spbb_id, dan memicu notifikasi ke PPIC serta Gudang. PPIC menerima notifikasi dan memantau, bukan memberi persetujuan sebelum rework berjalan. |
| **Pemeriksaan QC tiap WO** | WO hanya terdiri dari L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan. Sesudah Production Staff menyelesaikan satu tahap dan mencatat hasil jadi aktual, QC Inspector memeriksa seluruh hasil jadi batch tahap itu. Tahap berikutnya hanya dibuka sesudah tahap sebelumnya lulus QC. Bila tidak lulus, seluruh hasil tahap itu masuk Rework memakai cadangan WH-PROD dan diperiksa ulang sampai lulus. Sesudah L3 lulus QC, qty PRO Result sama dengan hasil jadi L3 yang lulus itu. |
| **Konsep QC dan jumlah tabel** | WO hanya L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan. Master BOM hanya L1 sampai L3, PPIC mengisi ketiga level itu, dan versi yang sudah ada tidak diedit di tempat melainkan dibuat versi baru. QC Inspector memeriksa tiap WO dengan hasil lulus atau tidak lulus untuk seluruh batch tahap itu. Bila lulus semua hasil jadi lanjut, bila tidak lulus semua hasil tahap itu dikerjakan ulang memakai cadangan WH-PROD lalu diperiksa ulang sampai lulus. Reject hanya pada Inspection Report akhir. PPIC hanya memantau PRO, WO, status QC, dan HPP, sedangkan Production Staff tidak melihat HPP atau harga. Kelebihan hasil yang diterima IR masuk stok bebas WH-FG dengan batch yang sama. Data Dictionary Lampiran A memuat 55 tabel dengan rincian Core 13, D1 8, D2 14, D3 9, dan D4 11. |
| **Export D3 CSV dan PDF** | Export D3 dalam format CSV dan PDF hanya tersedia untuk dua laporan, yaitu Laporan Produksi dan HPP serta Laporan Pemakaian Bahan. Export dokumen operasional D3 dihapus, jadi tidak ada export operasional D3 di luar dua laporan tersebut. Nama file memuat jenis laporan, periode filter, lalu tanggal, jam, menit, dan detik waktu file dibuat dalam WIB, contoh Laporan_Produksi_Hpp_Periode_2026-12-01_sampai_2026-12-22_Dibuat_2026-12-22_09-38-30_WIB.csv dan Laporan_Pemakaian_Bahan_Baku dengan pola yang sama untuk PDF. Isi file adalah data laporan nyata sesuai filter aktif, bukan contoh atau data kosong. Laporan Produksi dan HPP memuat antara lain nomor PRO, batch, target, qty hasil L3 yang lulus QC, selisih dari target, alasan selisih, rincian HPP, total HPP, dan HPP per qty hasil. Laporan Pemakaian Bahan memuat antara lain nomor WO, nomor PRO, batch, tahap, item, takaran resep, cadangan awal, cadangan terpakai, cadangan sisa, pemakaian dari WH-PROD, sisa akhir, meter utilitas, dan qty terpakai. Kolom biaya pada Laporan Pemakaian Bahan hanya tampil bagi peran yang berhak melihat nilai keuangan, sedangkan Production Staff menerima laporan qty tanpa biaya dan tanpa HPP. |
| **Warna nomor dokumen D3** | Warna nomor dokumen D3 dibedakan agar mudah dikenali. Nomor IRR memakai latar badge #462C7D dengan teks putih. Nomor WO memakai latar badge #FE8504 dengan teks gelap #1F1300 agar tetap terbaca. Nomor BATCH memakai latar badge #533416 dengan teks putih. Kombinasi latar dan teks tersebut dipilih agar kontras dan nomor tetap jelas dibaca. |
| **Master BOM versi baru** | Versi Master BOM yang sudah ada tidak diedit di tempat. Perubahan resep dilakukan lewat aksi Buat Versi Baru yang menyalin versi sumber menjadi versi baru berstatus BELUM_DEFAULT dan is_active false, sedangkan versi lama tetap utuh dan tetap dipakai sampai versi baru diaktifkan. Daftar Master BOM hanya menampilkan kolom Dibuat dan tidak menampilkan kolom Diperbarui, karena versi tidak berubah sesudah dibuat. PPIC memeriksa kelayakan versi L1 sampai L3 yang belum jadi Default lalu menjadikannya Default Aktif. Status internal versi itu BELUM_DEFAULT dengan label Belum Jadi Default. |
| **Data contoh realistis** | Data contoh atau seeder dibuat realistis dengan sedikit keadaan nyata yang mudah ditunjukkan. Master BOM tetap banyak, yaitu 22 versi Master BOM untuk beragam varian dan riwayat versi. Data transaksi produksi dibuat ringkas, yaitu 12 PRO dan 36 WO, dengan keadaan nyata seperti PRO selesai, PRO sedang berjalan di L2, PRO rework L2 memakai cadangan WH-PROD, PRO menunggu bahan, dan PRO siap PRO Result dengan selisih kecil dari target. PRO aktif yang belum sampai L3 menunjukkan tahap yang sedang berjalan dan status QC tahap itu. Jumlah ringkas ini membuat demo mudah ditelusuri tanpa mengorbankan kelengkapan Master BOM. |
| **Perlengkapan QC di dalam tiap tahap** | Perlengkapan QC ada sebagai bagian kecil di dalam tiap tahap L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan, bukan level tersendiri. PPIC mengisi takaran standar per pemeriksaan atau per batch beserta cadangan qty tetap, dan mengelola harga standar item QC. Saat PRO dirilis kebutuhan itu ikut snapshot WO dan SPBB Awal dari WH-RM ke WH-PROD, tidak dikali qty target. QC Inspector satu-satunya yang mencatat qty terpakai nyata saat inspeksi. Pemakaian mengurangi WH-PROD secara FEFO dan tercatat per inspeksi dan batch produksi. Pemeriksaan ulang memakai cadangan yang ada. SPBB Lanjutan hanya diajukan bila cadangan dan sisa alokasi habis, wajib alasan, memberi notifikasi ke PPIC, dan tidak perlu persetujuan PPIC. HPP memakai qty terpakai nyata dikali snapshot harga. Sisa yang layak tetap di WH-PROD. Production tidak mengisi pemakaian Perlengkapan QC dan tidak melihat harga atau HPP. Data Dictionary Lampiran A kini memuat tabel wo_qc_consumable_usages pada D4 dan payment_confirmations pada D1 sehingga jumlahnya 55 tabel dengan rincian Core 13, D1 8, D2 14, D3 9, dan D4 11. Gambar ERD dan gambar alur 5.4 tidak diganti pada revisi teks ini. Jumlah kontrak tetap 33. Test case D3 tetap 30 dan total test case tetap 177. |
| **Test case D3 diringkas** | Skenario test case D3 diringkas dari 37 menjadi 30 dengan menggabungkan skenario yang tumpang tindih dan memindahkan langkah serta hasil uniknya ke skenario gabungan. Gate QC berurutan dan menunggu SPBB tetap dipisah. Total test case menjadi 177 skenario. |

---

### Catatan Revisi 17 Desember 2026 (PR #54 sampai #57): Master BOM tiga level, cadangan Rework eksplisit, output WIP KG, SPBB stok kurang, laporan Sales, dan pemeriksaan QC tiap WO

| Bagian yang Direvisi | Revisi |
| :--- | :--- |
| **Master BOM tiga level dan mode input (1.2, 1.4, 2.2, 2.3, FR-D3-01, FR-D3-02b, UC-06, UC-20, VAL-030 sampai VAL-033a, Lampiran A, Lampiran C)** | PPIC Manager mengisi Level 1 Penggorengan, Level 2 Pembumbuan, dan Level 3 Pengemasan dengan Mode Input Takaran Per 1 PCS atau Per Batch. Mode Per Batch dibagi batch_qty dan disimpan sebagai qty_per_unit per 1 PCS. Nilai qty_input_mode persis pcs atau batch dan batch_qty adalah integer minimal 1. Buat baru dan Buat Versi Baru Master BOM menghasilkan status BELUM_DEFAULT dan is_active false tanpa langsung menjadi Default. PPIC menerima notifikasi Master BOM Belum Jadi Default dan menjadikan versi L1 sampai L3 itu Default Aktif berstatus ACTIVE dan is_active true. Versi aktif lama untuk FG yang sama menjadi INACTIVE dan is_active false. |
| **Takaran resep dan cadangan Rework (1.4, 2.2, FR-D3-01, FR-D3-03, FR-D3-06 sampai FR-D3-09, FR-D3-11, UC-06, UC-12, UC-13, UC-14, VAL-033a, VAL-068a, Lampiran A, Lampiran B, Lampiran C)** | Aturan takaran langsung dilebihkan diganti pemisahan eksplisit. bom_items.qty_per_unit adalah takaran resep murni, reserve_pct adalah persen cadangan 0 sampai 100, dan qty_reserve_per_unit adalah hasil kali keduanya dibagi 100. Item JASA selalu 0 persen. Snapshot menyimpan qty_recipe sebagai Takaran Masak, qty_reserve sebagai Cadangan Rework, dan qty_required sebagai total keduanya. Detail BOM menampilkan Plafon HPP per PCS dan HPP Resep Murni per PCS. Detail WO menampilkan Takaran Masak, Cadangan Rework, dan Total Dialokasikan secara terpisah. |
| **Satuan output WIP dan FG (1.4, 2.2, FR-D1-01, FR-D3-03, FR-D3-04, FR-D3-07, FR-D3-10, UC-11, UC-12, UC-14, VAL-059, VAL-063, VAL-070, Lampiran A, Lampiran C)** | items.net_weight_grams menyimpan berat bersih FG dengan nilai data lama dan fallback 100,00 gram. work_orders.output_uom dan output_item_name membedakan output L1 dan L2 dalam KG sebagai WIP-L1 Keripik Kentang Tawar dan WIP-L2 Keripik Kentang Berbumbu, sedangkan L3 dan PRO Result tetap PCS bilangan bulat. Target L1 dan L2 sama dengan qty target PRO dalam PCS dikali net_weight_grams dibagi 1000. |
| **Rilis SPBB Awal dan stok kurang (2.2, FR-D2-06, FR-D2-08, FR-D3-05, FR-D3-06, UC-11, UC-12, UC-16, VAL-060 sampai VAL-062, VAL-081, Lampiran B, Lampiran C)** | Rilis SPBB Awal dilakukan sekaligus untuk L1, L2, dan L3. Bila stok WH-RM kurang, WO tetap Released dan SPBB Draft tetap diterbitkan ke Gudang agar item Stok Kurang atau Stok Kosong terlihat dan dapat ditindaklanjuti dengan tombol + Terima / Restok RM. Bila kebutuhan level sudah 100 persen tertutup saldo WH-PROD, SPBB Awal level itu tidak diterbitkan. Gate eksekusi tetap berlaku bila SPBB Awal diterbitkan dan belum Posted, dan PROD_CONSUME tetap dicatat saat WO selesai dan lulus QC. |
| **Retur, laporan Sales, dan stok DO (2.2, 2.3, FR-D1-10, FR-D1-11, FR-D1-13, FR-D1-14, FR-D3-12, FR-D4-06, FR-D4-07, UC-11, UC-24, UC-26, VAL-049, VAL-109, VAL-110, Lampiran B, Lampiran C)** | Daftar retur siap produksi menerima status Approved dan Replacement In Progress selama masih ada sisa qty yang belum dialokasikan ke PRO. Form retur mengurangi qty terkirim dengan retur sebelumnya pada item DO yang sama. Laporan penjualan reports/sales dan laporan status pemenuhan SO reports/so-status tersedia untuk sales, manager_so, manajemen, dan admin_master dengan filter yang ditetapkan, tanpa export baru. Item daftar SO terbuka untuk DO membawa stock_fg, stock_fg_base, stock_defect, dan stock_defect_base. Nilai tanpa _base memakai satuan pesanan dan nilai _base memakai PCS. Form DO menampilkan Stok Tersedia dan peringatan tampilan Stok Kurang. |
| **Pemeriksaan QC tiap WO dan validasi input (2.2, FR-D3-07, FR-D4-12, FR-D4-15, UC-12, UC-20, UC-32, VAL-002, VAL-063, VAL-098, VAL-136, Lampiran B, Lampiran C)** | Pemeriksaan QC dilakukan pada tiap WO L1, L2, dan L3 sesudah tahap itu selesai. Hasilnya lulus atau tidak lulus untuk seluruh batch tahap itu, dan tahap berikutnya hanya dibuka sesudah tahap sebelumnya lulus. Utilitas JSA-LST-01 KWH, JSA-AIR-01 M3, dan JSA-GAS-01 KG memakai meter kumulatif dengan Meter Akhir lebih besar atau sama dengan Meter Awal dan pemakaian sama dengan selisihnya. Meter awal tahap berikutnya disarankan dari meter akhir tahap sebelumnya. Input desimal standar memakai langkah 0,01 dan field PCS atau satuan hitung dikunci bilangan bulat. Input Tarif Overhead Utilitas Preset dihilangkan dari form Master BOM karena utilitas diinput sebagai item JASA. |
| **Pemetaan, test case, kontrak, dan gambar alur (Bab 5.4, Bab 7, Lampiran A, Lampiran B, Lampiran C)** | Pemetaan requirement, ringkasan test case, Data Dictionary, dan kontrak integrasi diselaraskan tanpa menambah atau menghapus test case. Teks alur 5.4 diperbarui di sekitar gambar. Cakupan sinkronisasi tetap PR #54 sampai #57. Gambar activity diagram pada SRS tidak diganti pada revisi ini dan tetap perlu diekspor ulang lalu dimasukkan manual sesudah file diagram diperbarui. |

---

### Catatan Revisi v12 (dari v11): Rilis PRO serentak, antrean SPBB seluruh WO di awal (per WO), dan pemisahan gatekeeper QC ke tahap eksekusi

| Bagian yang Direvisi | Revisi |
| :--- | :--- |
| **Alur Rilis PRO & SPBB Awal (2.2, FR-D2-06, FR-D2-08, FR-D3-05, FR-D3-06, UC-11, UC-12, UC-16)** | Pembuatan 1 PRO membentuk seluruh WO (`L1`, `L2`, `L3`) berstatus `Draft`. Saat Production Staff merilis PRO/seluruh WO di awal, sistem mengecek stok RM gabungan (`WH-PROD` + `WH-RM`) seluruh WO sekaligus (alokasi sisa aktif `WH-PROD` berurutan `L1 -> L2 -> L3` dalam 1 DB Transaction), mengubah WO yang stoknya cukup menjadi `Released` (kurang $\rightarrow$ `Pending Material`), dan langsung menampilkan antrean SPBB Awal seluruh WO ke Gudang untuk dikirim **per WO** ke `WH-PROD`. |
| **Gatekeeper QC Berpindah ke Tahap Eksekusi (FR-D3-06, FR-D4-15*, UC-12, UC-32, VAL-061, BR-18c, BR-18d)** | Inspeksi QC *in-process* (`UC-32`) tetap wajib di setiap lini WO (`L1`, `L2`, `L3`), tetapi pemblokirannya dipindahkan dari aksi *Release WO* ke aksi **Mulai Eksekusi (`In Progress`)** WO tahap berikutnya dan input `PRO Result`. Bahan seluruh WO sudah siap di `WH-PROD` sejak awal, sementara pengerjaan tetap berjalan berjenjang (`L1 -> QC L1 LULUS -> mulai L2 -> QC L2 LULUS -> mulai L3 -> QC L3 LULUS -> PRO Result`). |
| **Antrean pemeriksaan QC WO (FR-D4-12*, UC-20, VAL-098)** | Antrean pemeriksaan QC berisi WO L1, L2, dan L3 yang sudah selesai dikerjakan dan menunggu hasil QC Inspector. Antrean itu menampilkan Perlengkapan QC tahap WO tanpa harga. |
| **Diagram Alur Kerja (5.4) & Kontrak API (Lampiran C)** | Narasi alur kerja (`5.4.4`, `5.4.8`, `5.4.9`) dan kontrak integrasi (`Lampiran C` - 33 kontrak selaras dengan `kontrak_api_pt_jatim_food_nusantara_v4.md`) diselaraskan agar seluruh WO dirilis dan diproses SPBB per WO di awal, sementara gatekeeper QC menahan transisi `Released -> In Progress` tahap berikutnya. |
| **Validasi, Business Rules & Test Case (Bab 6, 7, Lampiran B)** | Penyesuaian `VAL-060`, `VAL-061`, `VAL-062`, `VAL-081`, `BR-18c`, `BR-18d`, serta skenario uji `TC-D2-06-2`, `TC-D2-06-3`, `TC-D3-06-1`, `TC-D3-06-2`, `TC-D3-06-2a`, dan `TC-D4-15-1..3`. |
| **Pembersihan Duplikasi Redaksi & Konsistensi ERD (55 Tabel)** | Membersihkan duplikasi paragraf sisa v11 pada `FR-D3-07`, `FR-D3-08`, `UC-12`, `UC-14`, dan `TC-D3-04-2`. Struktur 55 tabel dan relasi logis ERD v8 tetap utuh tanpa perubahan kolom atau constraint. |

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
3. **D3, Production**: Master Harga Standar Item (`RM`, `JASA` utilitas listrik, air, gas, dan Perlengkapan QC dalam satu tabel `item_standard_costs`), Master BOM per level (bahan baku fisik `RM` yang takaran resep murni dan cadangan Rework dicatat terpisah, utilitas `JASA`, dan Perlengkapan QC dalam satu tabel `bom_items`), item JASA utilitas, Production Order (PRO), Work Order (WO) berlevel dengan rilis serentak di awal dan gatekeeper kelulusan QC pada tahap eksekusi setiap lini, perhitungan HPP beserta snapshot-nya (`wo_bom_snapshots`), dan PRO Result. Di dalam tiap tahap Master BOM ada bagian kecil Perlengkapan QC dengan takaran per pemeriksaan atau per batch.
4. **D4, Quality & Logistics**: Master Parameter QC (`qc_parameters`), inspeksi QC in-process wajib di setiap lini WO (L1, L2, dan L3), Inspection Report akhir 3 parameter mutu baku (Kerapatan Segel, Berat per Pak $\ge 100$ gram, dan Visual Kemasan & Integritas Gas), penyelesaian Hold, disposisi barang Reject, Delivery Order (Reguler, Reject, dan Pengganti sesuai satuan pesanan), pencatatan `received_at`, serta verifikasi retur.

**Manfaat yang diharapkan:**
- (a) Margin penjualan terjaga melalui Pengaman HPP 3 Zona;
- (b) Stok dapat ditelusuri per Batch/Lot dan dikeluarkan dengan prinsip FEFO sehingga dead stock berkurang;
- (c) HPP dihitung otomatis per level dan tersimpan sebagai snapshot historis;
- (d) Barang Hold dan Rejected tidak bercampur dengan stok jual reguler;
- (e) Seluruh aktivitas tercatat dalam audit trail terpusat;
- (f) Laporan, daftar data master, serta dokumen operasional (SPBB, IR, dan DO/surat jalan) dapat diekspor ke format CSV dan/atau PDF sesuai hak akses peran dan tercatat dalam audit trail.

**Di luar ruang lingkup:** modul PR/PO (backlog fase 2), PPN/PPh, invoicing dan piutang, pembatalan SO, klaim retur di atas 24 jam, Incoming QC, stock opname, penjadwalan kapasitas mesin, perhitungan biaya tenaga kerja, scrap disposal, serta manajemen armada pengiriman. Perbaikan WO yang gagal QC (Rework) memakai cadangan Rework yang dialokasikan dari Master BOM masuk dalam cakupan sistem.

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
- **Lampiran A ERD dan Data Dictionary**: diagram relasi entitas (55 tabel) dan kamus data lengkap.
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
| **PRO Tambahan** | PRO untuk barang pengganti retur `Approved` atau `Replacement In Progress` yang masih mempunyai sisa belum teralokasi, atau untuk sisa SO |
| **PRO Result** | Hasil akhir produksi berstatus Pending QC setelah seluruh WO Completed dan lulus QC |
| **WO** | Work Order, perintah kerja per level produksi (L1 Penggorengan, L2 Pembumbuan, L3 Pengemasan) |
| **Pemeriksaan QC tiap WO** | Pemeriksaan QC Inspector pada WO L1, L2, dan L3 sesudah tahap itu selesai. Hasilnya lulus atau tidak lulus untuk seluruh batch tahap itu |
| **BELUM_DEFAULT** | Status internal versi Master BOM baru yang belum jadi Default. Label tampilannya Belum Jadi Default. |
| **Cadangan Rework** | Cadangan bahan fisik dengan `reserve_pct` dan `qty_reserve_per_unit`, dicatat terpisah dari takaran resep murni |
| **WIP** | Barang setengah jadi hasil L1 dan L2 dalam KG, yaitu `WIP-L1 Keripik Kentang Tawar` dan `WIP-L2 Keripik Kentang Berbumbu` |
| **BOM** | Bill of Materials, resep standar produk beserta takaran bahan per unit, takaran resep murni dan cadangan Rework dicatat terpisah bila QC tidak lulus |
| **HPP** | Harga Pokok Produksi dari material dan item JASA utilitas tanpa tenaga kerja. Detail BOM membedakan Plafon HPP per PCS dan HPP Resep Murni per PCS |
| **item JASA utilitas** | Tarif biaya utilitas (item bertipe `JASA`: listrik, air, dan gas; tanpa tenaga kerja) per unit dasar FG per Level WO yang dihitung otomatis dari rincian pemakaian `bom_items[item_type=JASA] × harga standar aktif item_standard_costs` |
| **Master Item Terpadu & Item Lain-Lain (Tipe JASA)** | Master identitas item tunggal pada tabel `items` (`FG`, `RM`, `JASA`, `QC_CONSUMABLE`). Item lain-lain/utilitas (listrik, air, gas) menggunakan `item_type = JASA` tanpa kolom harga, bersifat non-inventori (tidak masuk gudang WH-RM/SPBB/Stock Ledger), dan langsung masuk perhitungan BOM & HPP D3 |
| **Master Harga Standar Item (RM, JASA, dan Perlengkapan QC)** | Master harga/tarif standar per satuan dasar untuk bahan baku (`RM`) sekaligus utilitas/jasa (`JASA`: listrik, air, gas) dalam satu tabel `item_standard_costs`, dikelola pada UC-30 |
| **Snapshot HPP** | Salinan nilai BOM (bahan baku fisik RM & utilitas JASA) dan harga/tarif standar aktif pada transaksi PRO/WO (tabel `wo_bom_snapshots`) agar HPP historis tidak berubah Snapshot menyimpan `qty_recipe`, `qty_reserve`, dan `qty_required`. |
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
| **SPBB** | Surat permintaan/pengeluaran bahan baku dari gudang ke produksi SPBB Awal L1 sampai L3 dirilis sekaligus. Stok kurang tetap menghasilkan SPBB Draft dan WO tetap `Released`. |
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
| **Master Parameter QC (`qc_parameters`)** | Master parameter mutu QC (UC-31) per tahap inspeksi (`WO_L1`, `WO_L2`, `WO_L3`, `FINAL_IR`) dengan tipe uji `BOOLEAN_STATUS`, `NUMERIC_MIN`, `NUMERIC_MAX`, dan `NUMERIC_RANGE` |
| **QC In-Process per Lini WO (QCI)** | Pemeriksaan mutu wajib oleh QC Inspector pada setiap lini WO (`QCI-YYYYMM-XXXX`). Bila tidak lulus, WO masuk status Rework dan diperbaiki memakai cadangan Rework yang dialokasikan dari Master BOM, lalu diperiksa ulang sampai lulus sebelum memulai eksekusi (`In Progress`) lini WO berikutnya maupun menginput PRO Result (UC-32) |
| **Cadangan Bahan** | Cadangan Rework eksplisit dengan `reserve_pct` dan `qty_reserve_per_unit`, dicatat terpisah dari takaran resep murni. Cadangan terpakai masuk HPP dan sisa layak mengurangi HPP sebagai stok WH-PROD |
| **Rework** | Status WO yang hasil QC-nya tidak lulus dan sedang diperbaiki Production Staff memakai cadangan Rework yang dialokasikan dari Master BOM, lalu diperiksa ulang QC Inspector tanpa batas pengulangan sampai lulus; histori tiap inspeksi dan perbaikan tidak ditimpa |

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
| **D2** | Warehouse & Inventory | Receiving RM, Stock Balances (row-lock, satuan dasar), Stock Ledger, SPBB (khusus item fisik RM), IR Receipt, RR, Alokasi Picking & Pengeluaran DO | Ketersediaan stok RM, saldo gudang (satuan dasar) |
| **D3** | Production | Master Harga Standar Item (`item_standard_costs` untuk RM, JASA, dan Perlengkapan QC), Master BOM (`bom_items` menampung RM, JASA, dan Perlengkapan QC), PRO, WO (`qc_status`), `wo_bom_snapshots`, HPP, PRO Result | Estimasi HPP satuan dasar, rekap HPP, daftar WO Released & status kelulusan QC WO |
| **D4** | Quality & Logistics | Master Parameter QC (`qc_parameters`), QC In-Process per Lini WO (`wo_qc_inspections` & detail), Antrean Pemeriksaan QC WO, IR & hasil parameter (`ir_parameter_results`), penyelesaian Hold, disposisi Reject, DO (multi-satuan + `*_base`), `received_at` | Status kelulusan QC per lini WO (`work_orders.qc_status`), hasil IR, status DO |

### 2.2 Fungsi Produk
Fungsi utama sistem meliputi:
1. **Autentikasi dan otorisasi**: login dengan MFA Hybrid (PIN sandi 6 digit pada login pertama, Email OTP via SMTP saat online atau PIN sandi saat offline) serta RBAC.
2. **Pengelolaan master data**: user & level, satuan ukur & konversi satuan jual, customer & master item terpadu, warehouse & location, skema diskon & harga Reject, Master Harga Standar Item (RM, JASA, dan Perlengkapan QC), Master BOM, serta Master Parameter QC.
3. **Pengelolaan penjualan**: pembuatan SO Reguler dan SO-REJ dengan kalkulasi diskon bertingkat progresif berbasis satuan dasar dan Pengaman HPP 3 Zona, serta persetujuan SO oleh Manager SO tanpa fitur pembatalan.
4. **Pengelolaan retur penjualan**: pengajuan retur berbasis DO Diterima dalam batas 24 jam, verifikasi dokumen IR, persetujuan retur defect, Return Receipt, dan penggantian barang tanpa penagihan ganda.
5. **Pengelolaan produksi**: pembuatan PRO (tunggal, konsolidasi, tambahan) yang membentuk seluruh WO (`L1`, `L2`, dan `L3`), **rilis PRO/seluruh WO di awal** untuk pengecekan stok RM gabungan (`WH-PROD` + `WH-RM`) dan pengiriman permintaan SPBB Awal **per WO** ke Gudang agar kebutuhan bahan diproses Gudang menuju `WH-PROD`, **eksekusi WO secara berjenjang dengan gatekeeper kelulusan QC di setiap lini** (`L1 -> QC L1 -> mulai L2 -> QC L2 -> mulai L3 -> QC L3 -> PRO Result`), pemotongan otomatis saldo sisa aktif `WH-PROD`, pencatatan sisa bahan baku layak pakai, perbaikan berulang (Rework) memakai cadangan Rework yang dialokasikan dari Master BOM sampai lulus QC, request SPBB Lanjutan hanya sebagai pengecualian bila cadangan Rework yang dialokasikan sudah habis, dan perhitungan HPP bersih otomatis dengan snapshot terpadu (`wo_bom_snapshots`). Master BOM tiga level berstatus `BELUM_DEFAULT`, `ACTIVE`, atau `INACTIVE`. Output L1 dan L2 dalam KG, sedangkan L3 dan PRO Result dalam PCS.
6. **Pengelolaan gudang dan stok**: Receiving RM (Batch/Lot & `expired_date`), SPBB FEFO per WO (memperhitungkan saldo sisa aktif `WH-PROD`), IR Receipt, Return Receipt, pengeluaran barang DO (picking batch & rak), monitoring umur stok, dan Kartu Stok. SPBB Draft stok kurang tetap masuk Gudang dengan tanda Stok Kurang atau Stok Kosong dan tombol + Terima / Restok RM.
7. **Pengendalian mutu**: Master Parameter QC, inspeksi QC in-process wajib di setiap lini WO (`WO L1`, `WO L2`, `WO L3`), Inspection Report akhir 3 parameter mutu baku (Kerapatan Segel, Berat per Pak $\ge 100$ gram, Visual Kemasan & Integritas Gas), penyelesaian Hold, dan disposisi Reject.
8. **Pengelolaan pengiriman**: Delivery Order (Reguler, Reject, Pengganti) sesuai satuan pesanan dan pencatatan `received_at`. Form DO menampilkan Stok Tersedia dan peringatan Stok Kurang. Field stock_fg, stock_fg_base, stock_defect, dan stock_defect_base ada pada item daftar SO terbuka untuk DO. Nilai tanpa _base memakai satuan pesanan dan nilai _base memakai PCS. Peringatan Stok Kurang hanya tampilan.
9. **Pelaporan, ekspor data, dan audit**: Laporan Penjualan & Laba Rugi, Laporan Produksi & HPP, Master Log Activity, serta ekspor PDF/CSV sesuai matriks hak akses. Laporan penjualan `reports/sales` dan pemenuhan SO `reports/so-status` tersedia untuk `sales`, `manager_so`, `manajemen`, dan `admin_master`.

### 2.3 Pengguna dan Karakteristik

#### 2.3.1 Daftar Aktor

**Tabel 2.2 Daftar Aktor**

| ID | Aktor | Deskripsi dan Karakteristik | Domain Utama |
| :--- | :--- | :--- | :--- |
| **A-01** | Admin Master Data | Pengelola seluruh data master perusahaan (User/Level, Satuan & Konversi Satuan Jual, Customer & Master Item terpadu, Warehouse & Location, Skema Diskon, Master Harga Standar Item RM, JASA, dan Perlengkapan QC, serta Master Parameter QC). | D1, D2, D3, D4 Admin Master Data dapat membaca laporan penjualan dan pemenuhan SO. |
| **A-02** | Sales Staff | Staf penjualan yang menghubungkan customer dengan perusahaan (pembuatan SO dan pengajuan retur). | D1 |
| **A-03** | Manager SO | Pejabat penyetuju transaksi penjualan (SO, Zona Peringatan, dan retur Verified Defect). | D1 |
| **A-04** | PPIC Manager | Pengelola perencanaan dan pengendalian produksi. Mengelola Master Harga Standar Item & Master BOM (termasuk mengatur takaran resep murni dan persen cadangan Rework), memantau PRO, WO, status QC, dan HPP, serta menerima notifikasi pending material dan SPBB Lanjutan. PPIC hanya memantau PRO dan WO, tidak membuat atau mengubah PRO dan WO. | D3 PPIC hanya mengisi L1 sampai L3 mode Per 1 PCS atau Per Batch dan `reserve_pct`. Hasil simpan selalu `BELUM_DEFAULT`. |
| **A-05** | Production Staff | Pelaksana produksi di lantai pabrik. Membuat PRO, merilis PRO/seluruh WO di awal, mencatat eksekusi WO, melakukan Rework memakai bahan cadangan bila QC tidak lulus sampai lulus QC, dan mencatat PRO Result. Master BOM dan item JASA utilitas bersifat read-only. Production Staff tidak melihat HPP, harga standar, biaya, atau margin di halaman, laporan, export, maupun API operasional. | D3 |
| **A-06** | Warehouse Staff | Petugas gudang (WH-RM, WH-PROD, WH-FG, WH-DEFECT). | D2 |
| **A-07** | QC Inspector | Pemeriksa mutu in-process setiap lini WO maupun hasil akhir produksi & barang retur. Mengelola Master Parameter QC, inspeksi/inspeksi ulang WO, membuat IR, menyelesaikan Hold, dan disposisi Reject. | PPIC menerima notifikasi Master BOM Belum Jadi Default dan menjadikan versi yang layak sebagai Default Aktif. |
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
| **UC-06** | Mengelola Master BOM tiga level | - | - | - | CR | R | - | U | - | - Di dalam tiap tahap L1, L2, dan L3 ada bagian kecil Perlengkapan QC. PPIC menetapkan takaran standar per pemeriksaan atau per batch beserta cadangan qty tetap dan harga standar item QC. Kebutuhan itu ikut snapshot WO dan SPBB Awal ke WH-PROD tanpa dikali qty target. QC Inspector satu-satunya yang mencatat qty terpakai nyata saat inspeksi, dan HPP memakai qty terpakai nyata dikali snapshot harga. |
| **UC-30** | Kelola Master Harga Standar Item (RM, Jasa, dan Perlengkapan QC) | CRUD | - | - | CRU | - | - | - | - | - |
| **UC-31** | Kelola Master Parameter QC | CRUD | - | - | R | R | - | CRU | - | - |
| **UC-32** | Inspeksi QC In-Process per Lini WO (L1, L2, L3) | - | - | - | R | R | - | CR | - | - Saat inspeksi, QC Inspector wajib mengisi qty terpakai nyata tiap Perlengkapan QC pada tahap itu, termasuk 0 bila tidak terpakai. Pemakaian itu mengurangi WH-PROD secara FEFO dan tercatat per inspeksi dan batch produksi BTH-PRO yang sama. Pemeriksaan ulang memakai cadangan yang ada. Bila cadangan dan sisa alokasi habis, SPBB Lanjutan diajukan dengan alasan dan notifikasi ke PPIC tanpa persetujuan PPIC, lalu Gudang mempostingnya sebelum inspeksi berikutnya dicatat. Production tidak mengisi pemakaian ini dan tidak melihat harga atau HPP. |
| **UC-07** | Kelola Sales Order (Reguler & Reject) | - | CRU | R | R | R | - | - | R | - |
| **UC-08** | Approval SO & Zona Peringatan | - | R | A | - | - | - | - | - | - |
| **UC-09** | Ajukan Retur Penjualan ($\le$ 24 Jam) | - | CR | R | - | - | R | R | - | - |
| **UC-10** | Approval Retur Verified Defect | - | - | A | - | - | - | - | - | - |
| **UC-11** | Kelola Production Order (PRO) | - | - | - | R | CRU | R | - | - | - |
| **UC-12** | Rilis & Eksekusi Work Order (L1 sampai L3) | - | - | - | R | X | R | - | - | - |
| **UC-13** | Ajukan Request SPBB Lanjutan | - | - | - | - | CR | R | - | - | - |
| **UC-14** | Input PRO Result | - | - | - | R | CR | - | R | - | - |
| **UC-15** | Kelola Receiving RM (Batch/Lot & Expiry) | - | - | - | R | - | CR | - | - | - |
| **UC-16** | Kelola SPBB FEFO (Awal dan Lanjutan) | - | - | - | - | R | X | R | - | - |
| **UC-17** | Kelola IR Receipt & Return Receipt | - | - | - | - | - | X | R | - | - |
| **UC-18** | Monitor Umur Stok & Kartu Stok (Ledger) | - | - | - | R | R | R | - | - | - |
| **UC-19** | Barang Keluar DO | - | - | - | - | - | X | - | R | - |
| **UC-20** | Lihat Antrean WO Menunggu Pemeriksaan QC | - | - | - | R | R | - | R | - | - |
| **UC-21** | Kelola Inspection Report (3 Parameter Mutu) | - | - | - | R | - | R | CR | - | - |
| **UC-22** | Selesaikan Hold & Disposisi Reject | - | R | - | - | - | R | X | - | - |
| **UC-23** | Verifikasi IR Retur & Buat IR Retur | - | R | R | - | - | R | X | - | - |
| **UC-24** | Kelola Delivery Order (Reguler, REJ, Pengganti) | - | R | - | - | - | R | - | CRU | - |
| **UC-25** | Konfirmasi DO Diterima (`received_at`) | - | R | - | - | - | - | - | X | - |
| **UC-26** | Melihat Laporan Penjualan dan Pemenuhan SO | R | R | R | - | - | - | - | - | R |
| **UC-27** | Lihat Laporan Produksi & HPP | - | - | R | R | - | - | - | - | R |
| **UC-28** | Lihat Master Log Activity | R | - | R | - | - | - | - | - | R |
| **UC-29** | Export Laporan, Master Data & Dokumen (CSV/PDF) | X | X | X | X | X | X | X | X | X |

Pada UC-06, PPIC Manager hanya mengisi L1 sampai L3 dan PPIC menjadikan versi Master BOM L1 sampai L3 yang belum jadi Default sebagai Default Aktif. Pada UC-26, Admin Master Data mempunyai hak baca laporan penjualan dan pemenuhan SO. Laporan PR #55 tidak menambah export baru.

**Tabel 2.4 Matriks Hak Akses Export Laporan, Master Data, dan Dokumen (CSV/PDF)**

| PIC (Aktor) | Export yang Didapat | Format |
| :--- | :--- | :--- |
| **Manajemen / Pimpinan** | Laporan Penjualan, Status SO, Laba Rugi (UC-26), Laporan Produksi dan HPP (UC-27), Master Log (UC-28) | PDF, CSV |
| **Manager SO** | Semua milik Manajemen, ditambah daftar SO (UC-07), Customer dan Item FG (UC-03), Skema Diskon dan Harga Reject (UC-05) | PDF, CSV |
| **Sales Staff** | Laporan Penjualan dan Status SO (UC-26, tanpa Laba Rugi), daftar SO (UC-07), Customer dan Item FG (UC-03) | PDF, CSV |
| **PPIC Manager** | Laporan Produksi dan HPP (UC-27), Kartu Stok dan Dashboard Gudang (UC-18), Master BOM (UC-06), Master Harga Standar Item RM & Jasa (UC-30), Warehouse dan Location (UC-04) | PDF, CSV |
| **Production Staff** | Laporan Pemakaian Bahan dalam qty tanpa HPP dan tanpa harga, Kartu Stok (UC-18, baca), Master BOM (UC-06, baca tanpa harga) | PDF, CSV |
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
| **FR-D1-01** | Sistem menyediakan CRUD Master Customer dan Master Item FG, termasuk `net_weight_grams` sebagai berat bersih FG. Data lama dan seeder diisi 100,00 gram dan fallback memakai 100 gram bila kosong. | Tinggi | UC-03 |
| **FR-D1-02** | Sistem harus menyediakan konfigurasi Skema Diskon Bertingkat dalam satu tabel (`discount_schemes` dengan kolom `tiers` jsonb) dengan metode Progresif (Graduated Tier) atau All-Unit (Flat Volume), rentang kuantitas tier dalam satuan dasar (PCS), Margin Minimum/Floor Price ($\le$ Margin Jual Standar), dan aksi Zona Bahaya (Auto-Cap atau Hard Block). | Tinggi | UC-05 |
| **FR-D1-04** | Sistem harus menyediakan master Skema Harga Khusus Reject (`reject_price_schemes`) per 1 satuan dasar (PCS) yang terpisah dari harga jual reguler FG dan otomatis dikalikan faktor konversi satuan pesanan pada SO-REJ. | Sedang | UC-05 |
| **FR-D1-05** | Sistem harus membuat SO Reguler dengan nomor otomatis `SO-YYYYMM-XXXX`, mendukung pilihan satuan jual customer (`unit_id`), menyimpan `conversion_factor_snapshot` dan `qty_ordered_base`, serta menghitung Harga Jual Normal per satuan pesanan secara otomatis: $(\text{Estimasi HPP dasar API D3} \times \text{conversion\_factor\_snapshot}) \times (1 + \text{Margin Jual Standar})$. | Tinggi | UC-07 |
| **FR-D1-06** | Sistem harus menghitung di sisi server Harga Jual Normal per satuan pesanan, Subtotal, dan Diskon Bertingkat Progresif (dievaluasi dari `discount_schemes.tiers` berdasarkan `qty_ordered_base`) untuk menghasilkan Harga Netto Akhir per satuan pesanan. | Tinggi | UC-07 |
| **FR-D1-07** | Sistem harus mengambil estimasi HPP terbaru melalui API D3 dan menjalankan Validasi 3 Zona: Zona Aman auto-approve, Zona Peringatan berstatus Pending Approval Manajemen, Zona Bahaya terkena Auto-Cap atau Hard Block sesuai konfigurasi. | Tinggi | UC-07, UC-08 |
| **FR-D1-08** | Sistem harus membuat SO-REJ (`SO-REJ-YYYYMM-XXXX`) dengan Harga Khusus Reject sesuai satuan pesanan, memvalidasi `qty_ordered_base <= saldo WH-DEFECT (PCS)` melalui API D2, dan tidak memicu PRO/WO di D3. | Sedang | UC-07 |
| **FR-D1-09** | Sistem harus menjalankan alur status Draft, Submitted, Approved. Persetujuan hanya oleh Manager SO. SO tidak dapat dibatalkan. Bila terdapat kekeliruan saat Submitted, Manager SO mengembalikan SO ke Draft (Returned for Revision) dengan catatan revisi yang wajib diisi. | Tinggi | UC-08 |
| **FR-D1-10** | Sistem melacak pemenuhan SO dan menyediakan laporan `reports/so-status` untuk `sales`, `manager_so`, `manajemen`, dan `admin_master` dengan filter periode, pelanggan, item, tipe SO, dan status SO. Qty tampil dalam satuan pesanan dan PCS dasar. | Tinggi | UC-07, UC-26 |
| **FR-D1-11** | Sales Staff membuat pengajuan retur berbasis DO Diterima. Form mengurangi qty terkirim dengan retur sebelumnya pada item DO yang sama. | Tinggi | UC-09 |
| **FR-D1-12** | Sistem harus membatalkan RET secara otomatis (Cancelled) bila QC menyatakan barang yang diterima, dan meneruskan RET Verified Defect ke Manager SO untuk ACC (Approved). Setelah Return Receipt status RET menjadi Replacement In Progress, kemudian Completed setelah DO Pengganti terkirim. | Tinggi | UC-10, UC-23 |
| **FR-D1-13** | Sistem menyajikan laporan penjualan `reports/sales`, pemenuhan SO `reports/so-status`, laba rugi, dan retur. Akses dua laporan pertama untuk `sales`, `manager_so`, `manajemen`, dan `admin_master`. Laporan penjualan mengambil SO `Approved`, `Partially Delivered`, dan `Fully Delivered`. Tidak ada export baru. | Tinggi | UC-26 |
| **FR-D1-14** | Sistem menyediakan data SO dan retur untuk domain lain. Daftar retur siap produksi menerima `Approved` dan `Replacement In Progress` selama sisa qty belum dialokasikan ke PRO. | Tinggi | Lintas UC |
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
| **FR-D2-06** | Sistem memproses SPBB Awal L1 sampai L3 yang dirilis sekaligus dan SPBB Lanjutan dengan FEFO. Stok kurang membuat WO tetap `Released` dan SPBB Draft tetap masuk Gudang dengan tanda Stok Kurang atau Stok Kosong serta tombol + Terima / Restok RM. Bila WH-PROD menutup 100 persen kebutuhan level, SPBB Awal level itu tidak diterbitkan. | Tinggi | UC-16 |
| **FR-D2-07** | Sistem harus mengurutkan Batch/Lot berdasarkan `expired_date` terdekat, merekomendasikan alokasi qty, dan memecah alokasi ke batch berikutnya (split batch) bila saldo batch terdekat kurang. | Tinggi | UC-16 |
| **FR-D2-08** | Sistem menyediakan pengecekan stok dan data saldo. Data DO membawa `stock_fg`, `stock_fg_base`, `stock_defect`, dan `stock_defect_base`. | Tinggi | UC-12 |
| **FR-D2-09** | Sistem harus menerima hasil IR dari D4 (`POST /api/v1/inventory/qc-receipt`): qty Accepted masuk WH-FG beserta `so_id` dan `expired_date`, qty Rejected masuk WH-DEFECT, dan qty Hold tidak diposting. | Tinggi | UC-17 |
| **FR-D2-10** | Sistem harus mengalokasikan hasil Accepted per `so_id` pada PRO konsolidasi sesuai urutan prioritas (`priority_order`, FIFO SO) dan melacak realisasi (`qty_fulfilled <= qty_allocated`) pada `pro_so_allocations`; jika `qty_accepted < qty_target`, pemenuhan didahulukan pada prioritas pertama dan sisa kekurangannya memicu PRO Tambahan. | Sedang | UC-17 |
| **FR-D2-11** | Warehouse Staff harus dapat memposting Return Receipt (`RR-YYYYMM-XXXX`) hanya untuk RET berstatus Approved sesuai barang fisik yang diterima kembali di gudang dalam satuan dasar ($0 < \text{qty\_received} \le \text{qty\_return\_base}$, mencatat `source_batch_id` dan `expired_date` wajib). Barang selalu masuk WH-DEFECT, lalu sistem memicu Service Contract D1 menurunkan `qty_delivered_base` & `qty_delivered` SO. | Tinggi | UC-17 |
| **FR-D2-12** | Warehouse Staff mengeluarkan barang untuk DO. Form DO menampilkan Stok Tersedia dan peringatan Stok Kurang bila qty kirim melebihi stok. | Tinggi | UC-19 |
| **FR-D2-13** | Seluruh posting (Receiving, SPBB, IR Receipt, RR, DO) harus berjalan dalam DB Transaction dengan rollback penuh bila gagal, mencegah request ganda, dan mengirim log ke Master Log Activity. | Tinggi | UC-15, UC-16, UC-17, UC-19 |
| **FR-D2-14*** | Sistem harus menyediakan ekspor PDF dan CSV untuk Kartu Stok, saldo stok, dan daftar Near-Expiry/Expired (bagi Warehouse Staff, PPIC Manager, dan Production Staff sesuai hak akses baca), serta menyediakan ekspor PDF dokumen SPBB (Awal dan Lanjutan) bagi Warehouse Staff baik dalam format satuan per dokumen SPBB maupun opsi Rekap 1 PDF per PRO. | Tinggi | UC-16, UC-18, UC-29 |

### 3.4 Domain D3: Production

**Tabel 3.4 Kebutuhan Fungsional D3**

| Kode | Kebutuhan | Prioritas | UC |
| :--- | :--- | :--- | :--- |
| **FR-D3-01** | PPIC Manager mengisi Master BOM L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan dengan Mode Input Takaran Per 1 PCS atau Per Batch. Mode Per Batch dibagi `batch_qty`, dibulatkan empat desimal, dan disimpan sebagai `qty_per_unit`. `qty_per_unit` adalah resep murni, `reserve_pct` bahan fisik 0 sampai 100, dan `qty_reserve_per_unit` adalah hasil kali keduanya dibagi 100. Item JASA selalu 0 persen. Simpan menghasilkan `BELUM_DEFAULT` dan `is_active` false. PPIC menjadikan versi L1 sampai L3 itu Default Aktif berstatus `ACTIVE`. Versi lama menjadi `INACTIVE`. | Tinggi | UC-06 Di dalam tiap tahap L1, L2, dan L3 ada bagian kecil Perlengkapan QC. PPIC menetapkan takaran standar per pemeriksaan atau per batch beserta cadangan qty tetap dan harga standar item QC. Kebutuhan itu ikut snapshot WO dan SPBB Awal ke WH-PROD tanpa dikali qty target. QC Inspector satu-satunya yang mencatat qty terpakai nyata saat inspeksi, dan HPP memakai qty terpakai nyata dikali snapshot harga. |
| **FR-D3-02** | Sistem harus menyediakan CRUD Master Harga Standar Item (`item_standard_costs`) yang terpisah dari tabel `items`, mencakup harga standar bahan baku fisik (RM) sekaligus tarif standar utilitas/jasa (JASA: listrik, air, gas; 1 tarif aktif per item). Hak kelola hanya Admin Master Data (CRUD) dan PPIC Manager (CRU), sedangkan staf produksi read-only (R). | Tinggi | UC-30 Harga standar Perlengkapan QC juga dikelola PPIC di sini. |
| **FR-D3-02b*** | Sistem menghitung biaya utilitas dari item JASA `JSA-LST-01` KWH, `JSA-AIR-01` M3, dan `JSA-GAS-01` KG. Form Master BOM tidak menyediakan input Tarif Overhead Utilitas Preset. `overhead_utility_rate` adalah kolom legacy, tidak digunakan UI, dan form mengirim 0. | Tinggi | UC-06 |
| **FR-D3-03** | Production Staff membuat PRO dari SO yang memenuhi syarat memakai BOM `ACTIVE`. Snapshot menyimpan `qty_recipe`, `qty_reserve`, dan `qty_required`. Target L1 dan L2 dalam KG sama dengan qty target PRO PCS dikali `net_weight_grams` dibagi 1000. | Tinggi | UC-11 |
| **FR-D3-04** | Sistem membentuk WO L1, L2, dan L3 dengan `output_uom` dan `output_item_name`. L1 adalah WIP-L1 Keripik Kentang Tawar dalam KG, L2 adalah WIP-L2 Keripik Kentang Berbumbu dalam KG, sedangkan L3 memakai nama FG dalam PCS. | Tinggi | UC-11 |
| **FR-D3-05** | Kekurangan stok WH-RM tidak membuat WO menjadi `Pending Material`. WO tetap `Released`, SPBB Draft diterbitkan ke Gudang, dan halaman proses menampilkan Stok Kurang atau Stok Kosong. | Tinggi | UC-12 |
| **FR-D3-06** | Sistem merilis SPBB Awal sekaligus untuk L1, L2, dan L3 melalui `releaseAllForPro`. Bila WH-PROD menutup 100 persen kebutuhan level, SPBB Awal level itu tidak diterbitkan. Gate eksekusi berlaku bila SPBB Awal diterbitkan dan belum Posted. `PROD_CONSUME` tetap dicatat saat WO selesai dan lulus QC. | Tinggi | UC-12, UC-16 SPBB Awal juga membawa Perlengkapan QC ke WH-PROD. |
| **FR-D3-07** | Production Staff mencatat eksekusi WO dan utilitas meter kumulatif. Output L1 dan L2 boleh desimal KG, sedangkan L3 dan PRO Result wajib PCS bilangan bulat. Meter Akhir harus lebih besar atau sama dengan Meter Awal dan pemakaian sama dengan selisihnya. pemeriksaan QC dilakukan pada tiap WO sesudah tahap itu selesai. | Tinggi | UC-12 |
| **FR-D3-08** | Sistem menghitung HPP dari snapshot resep, cadangan, harga standar, dan pemakaian aktual. Detail BOM menampilkan Plafon HPP per PCS dan HPP Resep Murni per PCS. Cadangan terpakai masuk HPP dan sisa layak mengurangi HPP. | Tinggi | UC-14, UC-27 HPP Perlengkapan QC memakai qty terpakai nyata dikali snapshot harga. |
| **FR-D3-09** | Sistem menyimpan snapshot `qty_recipe`, `qty_reserve`, `qty_required`, `output_uom`, dan `output_item_name` agar HPP historis tidak berubah. | Tinggi | UC-11, UC-14 |
| **FR-D3-10** | PRO Result tetap PCS bilangan bulat dan hanya sesudah semua WO `Completed` dan lulus QC. | Tinggi | UC-14 |
| **FR-D3-11** | API HPP menyediakan `estimated_hpp_per_unit` sebagai plafon, `estimated_hpp_recipe_per_unit`, status BOM, `net_weight_grams`, `reserve_pct`, `qty_reserve_per_unit`, `qty_recipe`, `qty_reserve`, dan `qty_required`. | Tinggi | UC-27 |
| **FR-D3-12** | Production Staff membuat PRO Tambahan dari retur `Approved` atau `Replacement In Progress` yang masih mempunyai sisa belum teralokasi. Validasi backend memakai aturan yang sama. | Sedang | UC-11 |
| **FR-D3-13*** | Export D3 CSV dan PDF hanya untuk Laporan Produksi dan HPP serta Laporan Pemakaian Bahan, export dokumen operasional D3 dihapus. Export D3 dalam format CSV dan PDF hanya tersedia untuk dua laporan, yaitu Laporan Produksi dan HPP serta Laporan Pemakaian Bahan. Export dokumen operasional D3 dihapus, jadi tidak ada export operasional D3 di luar dua laporan tersebut. Nama file memuat jenis laporan, periode filter, lalu tanggal, jam, menit, dan detik waktu file dibuat dalam WIB, contoh Laporan_Produksi_Hpp_Periode_2026-12-01_sampai_2026-12-22_Dibuat_2026-12-22_09-38-30_WIB.csv dan Laporan_Pemakaian_Bahan_Baku dengan pola yang sama untuk PDF. Isi file adalah data laporan nyata sesuai filter aktif, bukan contoh atau data kosong. Laporan Produksi dan HPP memuat antara lain nomor PRO, batch, target, qty hasil L3 yang lulus QC, selisih dari target, alasan selisih, rincian HPP, total HPP, dan HPP per qty hasil. Laporan Pemakaian Bahan memuat antara lain nomor WO, nomor PRO, batch, tahap, item, takaran resep, cadangan awal, cadangan terpakai, cadangan sisa, pemakaian dari WH-PROD, sisa akhir, meter utilitas, dan qty terpakai. Kolom biaya pada Laporan Pemakaian Bahan hanya tampil bagi peran yang berhak melihat nilai keuangan, sedangkan Production Staff menerima laporan qty tanpa biaya dan tanpa HPP. | Tinggi | UC-27, UC-29, UC-30 |

### 3.5 Domain D4: Quality & Logistics

**Tabel 3.5 Kebutuhan Fungsional D4**

| Kode | Kebutuhan | Prioritas | UC |
| :--- | :--- | :--- | :--- |
| **FR-D4-01** | QC Inspector harus dapat membuat IR akhir untuk PRO Result berstatus Pending QC (satu PRO Result hanya satu IR aktif) dengan tiga parameter mutu baku (terhubung ke master `qc_parameters` melalui `ir_parameter_results`): (1) Kerapatan Segel (`LULUS` / `BOCOR`), (2) Berat per Pak $\ge 100,00$ gram (`MEMENUHI_STANDAR` / `DI_BAWAH_STANDAR`), dan (3) Visual Kemasan & Integritas Gas (`OK` / `TIDAK_OK`). | Tinggi | UC-21 |
| **FR-D4-02** | Sistem harus membagi qty menjadi Accepted, Hold, dan Rejected dengan total sama dengan qty PRO Result, mewajibkan pengisian catatan alasan karantina Hold (`hold_notes`) apabila `qty_hold > 0`, serta memposting hasil IR ke D2. | Tinggi | UC-21 |
| **FR-D4-03** | Sistem harus menampilkan daftar dan dashboard status QC. | Sedang | UC-21 |
| **FR-D4-04** | QC Inspector harus dapat menyelesaikan status Hold melalui Release ke Accepted atau Confirm ke Rejected. | Tinggi | UC-22 |
| **FR-D4-05** | QC Inspector harus dapat menetapkan disposisi Dijual Kembali pada barang Rejected agar sah menjadi stok jual khusus reject. | Sedang | UC-22 |
| **FR-D4-06** | Logistics Staff membuat DO Reguler dengan Stok Tersedia WH-FG dan peringatan Stok Kurang bila qty kirim melebihi stok. | Tinggi | UC-24 |
| **FR-D4-07** | Logistics Staff membuat DO-REJ dengan Stok Tersedia WH-DEFECT dan peringatan Stok Kurang bila qty kirim melebihi stok. | Sedang | UC-24 |
| **FR-D4-08** | Logistics Staff harus dapat mengubah status DO dari Kirim menjadi Diterima, dan sistem mencatat timestamp `received_at` sebagai patokan batas retur 24 jam. | Tinggi | UC-25 |
| **FR-D4-09** | QC Inspector harus dapat memeriksa dokumen IR historis yang berelasi dengan DO/SO asal. Bila barang yang diterima, sistem mengirim Dokumen Bukti IR ke D1. Bila defect, QC menetapkan Verified Defect untuk ACC Manager SO. | Tinggi | UC-23 |
| **FR-D4-10** | Setelah Return Receipt, QC Inspector harus dapat membuat IR Retur untuk mencatat kondisi fisik berdasarkan parameter mutu baku beserta klasifikasi kerusakan, serta menetapkan disposisi lanjutan stok WH-DEFECT. | Sedang | UC-23 |
| **FR-D4-11** | Logistics Staff menerbitkan DO Pengganti. Sesudah verifikasi dan inspeksi retur, UI kembali ke tab daftar. | Tinggi | UC-24 |
| **FR-D4-12*** | QC Inspector melihat antrean WO L1, L2, dan L3 yang menunggu pemeriksaan QC dan memeriksa tiap WO sesudah tahap itu `Completed`. Hasil pemeriksaan hanya lulus atau tidak lulus untuk seluruh batch tahap itu. Bila tidak lulus, seluruh hasil tahap itu masuk Rework memakai cadangan WH-PROD dan diperiksa ulang sampai lulus. | Sedang | UC-20 Antrean menampilkan Perlengkapan QC tahap itu tanpa harga. |
| **FR-D4-13*** | Sistem harus menyediakan ekspor PDF dan CSV untuk Daftar IR dan Dashboard Status QC, ekspor PDF dokumen Inspection Report (IR) per transaksi bagi QC Inspector, serta ekspor PDF dokumen Delivery Order (DO Reguler, DO-REJ, dan DO Pengganti / surat jalan) bagi Logistics Staff. | Tinggi | UC-21, UC-24, UC-29 |
| **FR-D4-14*** | Sistem harus menyediakan CRUD Master Parameter Mutu QC (`qc_parameters`) yang dikelompokkan per tahap pemeriksaan (`WO_L1`, `WO_L2`, `WO_L3`, `FINAL_IR`), mendukung tipe uji `BOOLEAN_STATUS`, `NUMERIC_MIN`, `NUMERIC_MAX`, dan `NUMERIC_RANGE`. Hak kelola hanya Admin Master Data (CRUD) dan QC Inspector (CRU). | Tinggi | UC-31 |
| **FR-D4-15*** | QC Inspector melakukan inspeksi lini WO. Notifikasi Master BOM Belum Jadi Default tampil untuk PPIC selama ada BOM `BELUM_DEFAULT`. | Tinggi | UC-32 Saat inspeksi, QC Inspector wajib mengisi qty terpakai nyata tiap Perlengkapan QC pada tahap itu, termasuk 0 bila tidak terpakai. Pemakaian itu mengurangi WH-PROD secara FEFO dan tercatat per inspeksi dan batch produksi BTH-PRO yang sama. Pemeriksaan ulang memakai cadangan yang ada. Bila cadangan dan sisa alokasi habis, SPBB Lanjutan diajukan dengan alasan dan notifikasi ke PPIC tanpa persetujuan PPIC, lalu Gudang mempostingnya sebelum inspeksi berikutnya dicatat. Production tidak mengisi pemakaian ini dan tidak melihat harga atau HPP. |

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
| **NFR-SEC-05** | Seluruh field form harus divalidasi di sisi server. Kuantitas dan nilai uang harus divalidasi numerik serta menolak nilai negatif atau nol. | AC-D1-01, AC-D2-01 Backend menolak aktivasi BOM yang belum diperiksa QC Inspector dan pemeriksaan QC pada WO yang belum Completed. |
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
| **NFR-INT-05** | Nilai BOM (RM, JASA, dan Perlengkapan QC), harga/tarif standar item (`item_standard_costs`), faktor konversi satuan jual (`conversion_factor_snapshot`), dan nominal HPP harus disalin (snapshot) ke transaksi sehingga data historis tidak berubah akibat perubahan master. | AC-D3-07 Kontrak membawa status BOM, reserve, output UOM, dan stok DO. |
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
| **NFR-USA-02** | Status transaksi, peringatan (misalnya Near-Expiry dan Stok Kurang), serta pesan validasi harus tampil jelas. | Uji antarmuka Input desimal standar langkah 0,01 dan field PCS dikunci bilangan bulat. |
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
> *[Gambar 5.1: Use Case Diagram Sistem SCM & Production PT Jatim Food Nusantara - 9 Aktor, 32 Use Case (UC-01 s.d. UC-32)]*

### 5.2 Daftar Use Case

**Tabel 5.1 Daftar Use Case**

| ID | Nama Use Case | Aktor | Deskripsi Singkat | FR Terkait |
| :--- | :--- | :--- | :--- | :--- |
| **UC-01** | Login & Verifikasi MFA | Seluruh aktor | Login username & kata sandi; login pertama wajib buat PIN 6 digit (aktifkan MFA); login berikutnya Email OTP (online) / PIN sandi (offline) / recovery code. | FR-SYS-01, FR-SYS-02 |
| **UC-02** | Kelola Master User & Level | Admin Master Data | Mengelola akun pengguna dan level/peran (RBAC). | FR-SYS-06* |
| **UC-03** | Kelola Master Satuan, Konversi Satuan, Customer & Item | Admin Master Data | Mengelola Master Satuan (`units`), Konversi Satuan Jual FG (`item_unit_conversions`), customer, dan Master Item terpadu (`items`) beserta Margin Jual Standar FG. | FR-D1-01 |
| **UC-04** | Kelola Master Warehouse & Location | Admin Master Data | Mengelola master gudang (WH-RM, WH-PROD, WH-FG, WH-DEFECT) dan lokasi. | FR-D2-01 |
| **UC-05** | Kelola Skema Diskon & Harga Reject | Admin Master Data, Manager SO | Mengonfigurasi Skema Diskon Bertingkat (`discount_schemes` + `tiers` jsonb berbasis PCS), Margin Minimum, aksi Zona Bahaya, dan Harga Khusus Reject. | FR-D1-02, FR-D1-04 |
| **UC-06** | Mengelola Master BOM tiga level | PPIC Manager | Mengelola resep bahan baku fisik (RM, cadangan Rework eksplisit), utilitas non-inventori (JASA), dan Perlengkapan QC per level WO pada `bom_items`. PPIC Manager mengisi L1 sampai L3 mode Per 1 PCS atau Per Batch dan `reserve_pct`. BOM menjadi `BELUM_DEFAULT`. PPIC menjadikan versi itu Default Aktif. | FR-D3-01, FR-D3-02b* |
| **UC-07** | Kelola Sales Order (Reguler & Reject) | Sales Staff | Membuat dan mengajukan SO Reguler/SO-REJ dengan kalkulasi diskon dan Validasi 3 Zona, serta memantau pemenuhan SO. | FR-D1-05 s.d. FR-D1-08, FR-D1-10 |
| **UC-08** | Approval Sales Order & Zona Peringatan | Manager SO | Menyetujui SO atau mengembalikannya ke Draft dengan catatan revisi, serta memutuskan transaksi Pending Zona Peringatan. | FR-D1-07, FR-D1-09 |
| **UC-09** | Ajukan Retur Penjualan ($\le 24$ Jam) | Sales Staff | Mengajukan RET berdasarkan DO berstatus Diterima sesuai item dan qty diterima, dalam batas 24 jam dari `received_at`. | FR-D1-11 |
| **UC-10** | Approval Retur Verified Defect | Manager SO | Memberi ACC pada RET yang telah berstatus Verified Defect untuk diteruskan ke gudang. | FR-D1-12 |
| **UC-11** | Kelola Production Order (PRO) | Production Staff (PPIC hanya melihat) | Membuat PRO dari satu SO atau konsolidasi SO, termasuk PRO Tambahan, memecahnya menjadi seluruh WO (`L1`, `L2`, `L3`), dan **merilis PRO/seluruh WO di awal** agar antrean SPBB Awal tampil semua di Gudang per WO. Snapshot membedakan `qty_recipe` dan `qty_reserve`. Target L1 dan L2 dalam KG. | FR-D3-03, FR-D3-04, FR-D3-09, FR-D3-12 |
| **UC-12** | Rilis & Eksekusi Work Order (L1 sampai L3) | Production Staff | **Merilis seluruh WO di awal** (memotong saldo sisa aktif `WH-PROD` secara FEFO berurutan `L1 -> L2 -> L3` sebelum memicu SPBB Awal per WO untuk selisih netto), lalu menjalankan **eksekusi WO secara berurutan** memakai bahan yang sudah siap di `WH-PROD` (tahap berikutnya hanya dimulai setelah tahap sebelumnya `Completed` & `LULUS` QC), mencatat eksekusi & sisa bahan layak pakai, serta melakukan Rework memakai bahan cadangan sampai lulus QC. SPBB Awal L1 sampai L3 dirilis sekaligus. Stok kurang tetap `Released` dengan SPBB Draft. | FR-D3-05, FR-D3-06, FR-D3-07, FR-D2-08 |
| **UC-13** | Ajukan Request SPBB Lanjutan | Production Staff | Mengajukan tambahan bahan baku sebagai pengecualian bila bahan cadangan Master BOM habis, wajib alasan dan notifikasi ke PPIC (`parent_spbb_id`). | FR-D2-06 |
| **UC-14** | Input PRO Result | Production Staff | Mencatat hasil akhir produksi berstatus Pending QC setelah seluruh WO Completed dan lulus QC, mengunci snapshot hasil dan sisa bahan PRO, sedangkan HPP hanya dilihat PPIC. | FR-D3-08, FR-D3-09, FR-D3-10 |
| **UC-15** | Kelola Receiving RM (Batch/Lot & Expiry) | Warehouse Staff | Mencatat penerimaan bahan baku ke WH-RM dengan Batch/Lot unik dan `expired_date` wajib. | FR-D2-02, FR-D2-13 |
| **UC-16** | Kelola SPBB FEFO (Awal dan Lanjutan) | Warehouse Staff | **Memproses antrean SPBB seluruh WO yang telah dirilis di awal** (pengeluaran **per WO** dari `WH-RM` ke `WH-PROD`) serta SPBB Lanjutan dengan prioritas FEFO, blokir batch Expired, dan split batch. SPBB Draft stok kurang tetap diproses Gudang dan tersedia tombol + Terima / Restok RM. | FR-D2-06, FR-D2-07, FR-D2-13 |
| **UC-17** | Kelola IR Receipt & Return Receipt | Warehouse Staff | Memposting hasil IR (Accepted ke WH-FG, Rejected ke WH-DEFECT, Hold tidak diposting) dan menerima barang retur defect ke WH-DEFECT. | FR-D2-09, FR-D2-10, FR-D2-11 |
| **UC-18** | Monitor Umur Stok & Kartu Stok (Ledger) | Warehouse Staff, PPIC Manager, Production Staff | Melihat status umur batch bahan baku di WH-RM & sisa WH-PROD (Aktif, Near-Expiry, Expired), saldo, dan riwayat mutasi dari Stock Ledger. | FR-D2-03, FR-D2-04, FR-D2-05 |
| **UC-19** | Barang Keluar DO | Warehouse Staff | Mengeluarkan barang fisik sesuai alokasi `so_id` untuk DO, mengubah status DO menjadi Kirim, dan memperbarui progres SO. | FR-D2-12, FR-D2-13 |
| **UC-20** | Lihat Antrean WO Menunggu Pemeriksaan QC | QC Inspector | Melihat antrean WO L1, L2, dan L3 yang menunggu pemeriksaan QC. pemeriksaan QC dilakukan pada tiap WO sesudah tahap itu selesai. | FR-D4-12* |
| **UC-21** | Kelola Inspection Report (3 Parameter Mutu) | QC Inspector | Membuat IR atas PRO Result dengan 3 parameter mutu (Kerapatan Segel, Berat per Pak $\ge 100$ g, Visual Kemasan & Integritas Gas), membagi qty Accepted, Hold (wajib catatan), dan Rejected. | FR-D4-01, FR-D4-02, FR-D4-03 |
| **UC-22** | Selesaikan Hold & Disposisi Reject | QC Inspector | Menyelesaikan status Hold (Release/Confirm) dan menetapkan disposisi Dijual Kembali pada barang Rejected. | FR-D4-04, FR-D4-05 |
| **UC-23** | Verifikasi IR Retur & Buat IR Retur | QC Inspector | Memverifikasi dokumen IR historis untuk klaim retur dan membuat IR Retur atas barang fisik yang kembali. | FR-D4-09, FR-D4-10, FR-D1-12 |
| **UC-24** | Kelola Delivery Order (Reguler, REJ, Pengganti) | Logistics Staff | Membuat DO Reguler, DO-REJ, dan DO Pengganti sesuai batas saldo dan sisa qty SO. Form DO menampilkan Stok Tersedia dan peringatan Stok Kurang. Field stock_fg, stock_fg_base, stock_defect, dan stock_defect_base ada pada item daftar SO terbuka untuk DO. Nilai tanpa _base memakai satuan pesanan dan nilai _base memakai PCS. Peringatan Stok Kurang hanya tampilan. | FR-D4-06, FR-D4-07, FR-D4-11 |
| **UC-25** | Konfirmasi DO Diterima (`received_at`) | Logistics Staff | Mengubah status DO dari Kirim menjadi Diterima dan mencatat `received_at`. | FR-D4-08 |
| **UC-26** | Melihat Laporan Penjualan dan Pemenuhan SO | Sales Staff, Manager SO, Manajemen, Admin Master Data | Melihat Laporan Penjualan, Laporan Status SO, dan Laporan Laba Rugi (Sales Staff tanpa Laba Rugi). Laporan `reports/sales` dan `reports/so-status` untuk `sales`, `manager_so`, `manajemen`, dan `admin_master`. | FR-D1-10, FR-D1-13 |
| **UC-27** | Lihat Laporan Produksi & HPP | PPIC Manager, Manager SO, Manajemen | Melihat status PRO/WO dan rekap HPP per level beserta HPP per unit. | FR-D3-08, FR-D3-11 |
| **UC-28** | Lihat Master Log Activity | Admin Master Data, Manajemen, Manager SO | Menelusuri jejak audit append-only dengan filter periode, domain, user, atau nomor dokumen. | FR-SYS-03 |
| **UC-29** | Export Laporan, Master Data & Dokumen (CSV/PDF) | Seluruh aktor (Tabel 2.4) | Mengekspor laporan, daftar data master, dan dokumen operasional (SPBB, IR, DO) ke PDF/CSV sesuai filter aktif dan RBAC. | FR-SYS-07*, FR-SYS-08*, FR-D1-15*, FR-D2-14*, FR-D3-13*, FR-D4-13* |
| **UC-30** | Kelola Master Harga Standar Item (RM, Jasa, dan Perlengkapan QC) | Admin Master Data, PPIC Manager | Mengelola Master Harga/Tarif Standar Item (`item_standard_costs`) mencakup RM sekaligus JASA (listrik, air, gas). | FR-D3-02 |
| **UC-31** | Kelola Master Parameter QC | Admin Master Data, QC Inspector | Mengelola Master Parameter Mutu QC (`qc_parameters`) per tahap inspeksi (`WO_L1`, `WO_L2`, `WO_L3`, `FINAL_IR`). | FR-D4-14* |
| **UC-32** | Inspeksi QC In-Process per Lini WO (L1, L2, L3) | QC Inspector | Pengecekan mutu wajib di setiap lini WO (`QCI-YYYYMM-XXXX`), menetapkan `LULUS`/`TIDAK_LULUS` sebagai gatekeeper **mulai eksekusi (`In Progress`)** WO berikutnya atau input `PRO Result`. Gagal mengubah WO menjadi `Rework` sampai lulus. Notifikasi Master BOM Belum Jadi Default tampil untuk PPIC selama ada BOM `BELUM_DEFAULT`. | FR-D4-15* |

### 5.3 Spesifikasi Use Case (Ringkasan Teknis UC-01 s.d. UC-32)

> *Catatan: Setiap Use Case mencakup Aktor, Precondition, Postcondition, Alur Normal, Alur Alternatif/Kegagalan, serta Validasi & Pesan Kesalahan baku yang dirangkum secara lengkap pada Bab 6 (`VAL-001` s.d. `VAL-137`).*

- **UC-01 (Login & Verifikasi MFA)**: Login pertama (`mfa_enabled = false`) wajib membuat PIN sandi 6 digit (`pin_hash`) yang otomatis menyalakan MFA. Login berikutnya memakai Email OTP (SMTP) saat online atau PIN sandi saat offline, atau recovery code sekali pakai. Lockout (`failed_login_count` & `locked_until`) melindungi dari brute-force; session idle 30 menit.
- **UC-02 (Master User & Level)**: Admin mengelola user dan RBAC. User baru dibuat dengan `mfa_enabled = false`. User yang sudah dipakai dinonaktifkan, bukan dihapus permanen.
- **UC-03 (Master Satuan, Konversi Satuan, Customer & Item)**: Admin mengelola `units`, `item_unit_conversions` (PCS/PACK/DUS/KARTON/PALLET), `customers`, `items` (`FG`, `RM`, `JASA`, `QC_CONSUMABLE`), dan Margin Jual Standar FG (`item_selling_prices`).
- **UC-04 (Master Warehouse & Location)**: Admin mengelola gudang (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) dan lokasi rak. Lokasi bersaldo tidak dapat dinonaktifkan.
- **UC-05 (Skema Diskon & Harga Reject)**: Admin/Manager SO mengelola `discount_schemes` (`tiers` jsonb berbasis PCS, metode Progresif/All-Unit, Margin Minimum, aksi Zona Bahaya Auto-Cap/Hard Block) dan `reject_price_schemes`.
- **UC-06 (Master BOM RM, Jasa/Utilitas, dan Perlengkapan QC)**: PPIC Manager mengelola `bom_items` (RM dengan cadangan Rework eksplisit, JASA non-inventori, dan Perlengkapan QC) per level WO (L1 sampai L3) dengan kalkulasi otomatis `bom_levels.overhead_utility_rate`. PPIC Manager mengisi L1 sampai L3 mode Per 1 PCS atau Per Batch dan `reserve_pct`. BOM menjadi `BELUM_DEFAULT`. PPIC menjadikan versi itu Default Aktif.
- **UC-07 (Sales Order Reguler & Reject)**: Sales membuat SO Reguler (multi-satuan, Harga Jual Normal = Estimasi HPP D3 $\times$ faktor konversi + Margin Standar, Diskon Progresif berbasis `qty_ordered_base`, Validasi 3 Zona) atau SO-REJ (validasi saldo WH-DEFECT Siap Jual, bypass produksi).
- **UC-08 (Approval SO & Zona Peringatan)**: Manager SO menyetujui SO (final, tanpa Cancel) atau mengembalikan ke Draft dengan catatan revisi wajib.
- **UC-09 (Ajukan Retur Penjualan $\le$ 24 Jam)**: Sales mengajukan RET dari DO Diterima dalam $\le 24$ jam sejak `received_at`, tanpa foto/video, sesuai item dan sisa qty diterima DO.
- **UC-10 (Approval Retur Verified Defect)**: Manager SO memberi ACC atas RET berstatus Verified Defect agar lanjut ke Return Receipt.
- **UC-11 (Production Order / PRO)**: Production Staff membuat PRO (Tunggal, Konsolidasi FG sama dengan `priority_order`, atau PRO Tambahan Retur) dalam PCS, memecah menjadi seluruh WO (`L1`, `L2`, dan `L3`) berstatus `Draft`, menyimpan snapshot pada `wo_bom_snapshots`, dan **merilis PRO/seluruh WO di awal** setelah kebutuhan `pemeriksaan QC tiap WO` terisi (`UC-20`). PPIC Manager hanya membaca. Snapshot membedakan `qty_recipe` dan `qty_reserve`. Target L1 dan L2 dalam KG.
- **UC-12 (Rilis & Eksekusi WO)**: Production Staff **merilis seluruh WO (`L1`, `L2`, `L3`) di awal** setelah cek stok gabungan (`WH-PROD` + `WH-RM`), memotong saldo sisa aktif `WH-PROD` secara FEFO (berurutan `L1 -> L2 -> L3`) sebelum mengirim permintaan SPBB Awal **per WO** ke D2. Setelah SPBB diposting Gudang dan bahan siap di `WH-PROD`, eksekusi (`In Progress`) dijalankan berurutan (mulai tahap berikutnya terkunci hingga SPBB WO terkait `Posted` dan tahap sebelumnya `Completed` & `LULUS` QC). Bila QC gagal, WO masuk `Rework` memakai bahan cadangan di `WH-PROD` tanpa SPBB baru, diulang sampai lulus QC. `PROD_CONSUME` diposting setelah WO `Completed` & lulus QC. SPBB Awal L1 sampai L3 dirilis sekaligus. Stok kurang tetap `Released` dengan SPBB Draft.
- **UC-13 (Request SPBB Lanjutan)**: Pengecualian oleh Production Staff bila bahan cadangan Master BOM habis. Wajib mengacu `parent_spbb_id`, mengisi alasan bahan habis, dan mengirim notifikasi ke PPIC Manager.
- **UC-14 (Input PRO Result)**: Production Staff menginput hasil produksi aktual setelah seluruh WO Completed & LULUS QC, mengunci snapshot hasil (termasuk pengurang sisa bahan WH-PROD) dan mengirim ke D4, sedangkan HPP hanya dilihat PPIC.
- **UC-15 (Receiving RM)**: Warehouse Staff menerima RM mandiri tanpa PO ke WH-RM, menghasilkan Batch/Lot unik dengan `expired_date > receipt_date`. Menolak item JASA.
- **UC-16 (SPBB FEFO)**: Warehouse Staff memproses seluruh antrean SPBB Awal yang langsung tampil saat PRO/WO dirilis di awal (**per WO** dari `WH-RM` ke `WH-PROD`), dan SPBB Lanjutan dengan urutan FEFO, blokir batch Expired, dan split batch. SPBB Draft stok kurang tetap diproses Gudang dan tersedia tombol + Terima / Restok RM.
- **UC-17 (IR Receipt & Return Receipt)**: Warehouse Staff memposting IR (Accepted ke WH-FG terkunci `so_id` sesuai `priority_order`, Rejected ke WH-DEFECT, Hold tidak diposting) dan Return Receipt (`RR-YYYYMM-XXXX`, wajib `expired_date` & `source_batch_id`) ke WH-DEFECT yang menurunkan `qty_delivered` SO.
- **UC-18 (Monitor Umur Stok & Kartu Stok)**: Pemantauan status Aktif, Near-Expiry ($\le 14$ hari), dan Expired di WH-RM & WH-PROD serta Kartu Stok berbasis Stock Ledger.
- **UC-19 (Barang Keluar DO)**: Warehouse Staff melakukan picking batch & rak (`do_dispatch_allocations`) sebesar `qty_delivered_base` (PCS), mengunci `stock_balances` (`SELECT ... FOR UPDATE`), mengubah DO menjadi Kirim, dan memperbarui progres SO.
- **UC-20 (Antrean WO Menunggu Pemeriksaan QC)**: QC Inspector melihat antrean WO yang menunggu pemeriksaan QC. pemeriksaan QC dilakukan pada tiap WO sesudah tahap itu selesai.
- **UC-21 (Inspection Report Akhir)**: QC Inspector membuat 1 IR aktif per PRO Result dengan parameter mutu baku, membagi qty Accepted + Hold (wajib `hold_notes`) + Rejected = Qty PRO Result, lalu memposting ke D2.
- **UC-22 (Selesaikan Hold & Disposisi Reject)**: QC Inspector melakukan Release (Accepted) / Confirm (Rejected) atas Hold, dan menetapkan disposisi Dijual Kembali agar stok WH-DEFECT berstatus Siap Jual Reject.
- **UC-23 (Verifikasi IR Retur & Buat IR Retur)**: QC Inspector memverifikasi IR historis (bagus $\rightarrow$ Cancelled + Bukti IR; defect $\rightarrow$ Verified Defect) dan membuat IR Retur setelah Return Receipt diposting.
- **UC-24 (Delivery Order)**: Logistics Staff membuat DO Reguler, DO-REJ, dan DO Pengganti (`return_id`, `is_billable = false`) sesuai satuan pesanan dan batas saldo. Form DO menampilkan Stok Tersedia dan peringatan Stok Kurang. Field stock_fg, stock_fg_base, stock_defect, dan stock_defect_base ada pada item daftar SO terbuka untuk DO. Nilai tanpa _base memakai satuan pesanan dan nilai _base memakai PCS. Peringatan Stok Kurang hanya tampilan.
- **UC-25 (Konfirmasi DO Diterima)**: Logistics Staff mengubah DO Kirim menjadi Diterima dan mencatat `received_at`.
- **UC-26 (Laporan Penjualan & Laba Rugi)**: Laporan Penjualan, Status SO, dan Laba Rugi (Net Sales $-$ Total HPP Produksi D3; Sales Staff dilarang melihat Laba Rugi). Laporan `reports/sales` dan `reports/so-status` untuk `sales`, `manager_so`, `manajemen`, dan `admin_master`.
- **UC-27 (Laporan Produksi & HPP)**: Status PRO/WO dan Rekap HPP berbasis snapshot historis.
- **UC-28 (Master Log Activity)**: Log Viewer append-only dengan filter periode, domain, user, dan nomor dokumen.
- **UC-29 (Export CSV/PDF)**: Ekspor laporan, master data, dan dokumen operasional sesuai Tabel 2.4, sanitasi CSV Injection, kop/metadata PDF, dan tercatat di log (`action = EXPORT`).
- **UC-30 (Master Harga Standar Item RM & Jasa)**: Admin/PPIC mengelola `item_standard_costs` (1 tarif aktif per item RM/JASA).
- **UC-31 (Master Parameter QC)**: Admin/QC mengelola `qc_parameters` untuk 4 tahap WO & `FINAL_IR`.
- **UC-32 (Inspeksi QC In-Process per Lini WO)**: QC Inspector memeriksa setiap lini WO (`QCI-YYYYMM-XXXX`). Gagal $\ge 1$ parameter wajib otomatis `TIDAK_LULUS` (wajib notes) dan mengubah WO ke `Rework`, menahan mulai eksekusi (`In Progress`) lini WO berikutnya atau input `PRO Result`. Inspeksi ulang menambah `check_sequence` tanpa menimpa histori. Notifikasi Master BOM Belum Jadi Default tampil untuk PPIC selama ada BOM `BELUM_DEFAULT`.

### 5.4 Alur Kerja Sistem
Dokumen ini mencakup 11 diagram alur kerja (*swimlane flowchart*):
- **5.4.1** Alur Keseluruhan dari Pesanan sampai Pengiriman
- **5.4.2** Alur Pesanan Penjualan
- **5.4.3** Alur Penerimaan Bahan Baku
- **5.4.4** Alur Permintaan Bahan ke Gudang (SPBB - seluruh WO dirilis di awal dan diproses per WO)
- **5.4.5** Alur Penerimaan Hasil QC (IR Receipt)
- **5.4.6** Alur Pengeluaran Barang untuk Pengiriman (DO)
- **5.4.7** Alur Penerimaan Barang Retur (Return Receipt)
- **5.4.8** Alur Produksi dan HPP (rilis PRO serentak di awal, eksekusi berurutan dengan gatekeeper QC di setiap lini)
- **5.4.9** Alur QC dan Pengiriman (pemeriksaan QC tiap WO dan IR akhir)
- **5.4.10** Alur Retur Barang Maksimal 24 Jam
- **5.4.11** Alur Export Laporan dan Dokumen (CSV/PDF)

Narasi pembaruan 17 Desember 2026 untuk teks alur 5.4. Master BOM disusun tiga level dan hanya versi ACTIVE yang dipakai produksi. PPIC mengisi L1 sampai L3, PPIC mengaktifkan versi yang belum jadi Default. Takaran resep dan cadangan Rework dipisahkan. Hasil L1 dan L2 dalam KG, sedangkan L3 dan PRO Result dalam PCS. SPBB Awal L1 sampai L3 diterbitkan sekaligus. Stok kurang tetap Released dengan SPBB Draft ke Gudang. pemeriksaan QC dilakukan pada tiap WO sesudah tahap itu selesai. Form DO menampilkan stok tersedia dan peringatan stok kurang. Gambar diagram tidak diganti pada revisi ini dan perlu diekspor ulang lalu dimasukkan manual.

Narasi pembaruan 22 Desember 2026 untuk teks alur 5.4. Nomor batch produksi BTH-PRO dibuat saat WO pertama pada PRO dirilis dan dicatat pada production_orders.batch_number beserta batch_started_at. Formatnya BTH-PRO-YYYYMM-XXXXXX. Nomor yang sama dipakai pada PRO, seluruh WO, PRO Result, IR, IR Receipt, dan batch gudang hasil yang diterima di WH-FG sampai penelusuran pengiriman, sehingga batch tidak berganti nomor di tengah jalan. Bagian reject memakai sub-batch turunan dengan akhiran -RJ, contoh BTH-PRO-202612-000012-RJ. Batch reject tertelusur ke batch induknya melalui batches.parent_batch_id dan ke PRO melalui batches.pro_id. Nilai batches.batch_kind membedakan STANDARD untuk batch biasa, GOOD untuk hasil yang diterima, dan REJECT untuk sub-batch reject. Hasil jadi, pemeriksaan QC, dan berat sampel. Target dan hasil tidak harus sama. Target L1 dan L2 dalam KG dan target L3 dalam PCS adalah sasaran, bukan nilai yang dipaksa sama dengan hasil. Production Staff mencatat hasil jadi aktual pada qty_output, yang boleh kurang atau lebih dari target, beserta alasan selisih pada variance_reason bila hasil jadi berbeda dari target. QC Inspector memeriksa seluruh hasil jadi batch pada tiap WO. Hasil pemeriksaan hanya lulus atau tidak lulus untuk seluruh batch tahap itu. Bila lulus, semua hasil jadi tahap itu lanjut ke tahap berikutnya. Bila tidak lulus, semua hasil tahap itu dikerjakan ulang (Rework) memakai cadangan WH-PROD, lalu diperiksa ulang sampai lulus. Reject hanya ditentukan pada Inspection Report akhir melalui qty accepted, hold, dan rejected, dan qty rejected masuk stok WH-DEFECT. Pada L3, QC Inspector mencatat berat sampel minimum sample_weight_min_g dan berat sampel rata-rata sample_weight_avg_g dalam gram. Berat sampel minimum standar adalah 100 gram sesuai berat bersih FG, rata-rata tidak boleh lebih kecil dari minimum, dan batch L3 tidak boleh dinyatakan lulus bila berat sampel minimum di bawah standar. Cadangan Rework bahan fisik dialokasikan sejak awal di WH-PROD dan ditampilkan sebagai cadangan awal qty_reserve, cadangan terpakai qty_reserve_used, dan cadangan sisa yaitu qty_reserve dikurangi qty_reserve_used. Rework memakai cadangan WH-PROD yang masih ada secara langsung tanpa persetujuan PPIC. SPBB Lanjutan hanya boleh diajukan bila cadangan item yang diminta sudah habis, dan backend menolak pengajuan selama cadangan masih tersisa. Pengajuan SPBB Lanjutan wajib menyertakan alasan kenapa bahan yang sudah dilebihkan habis, terhubung ke SPBB Awal sebagai parent_spbb_id, dan memicu notifikasi ke PPIC serta Gudang. PPIC menerima notifikasi dan memantau, bukan memberi persetujuan sebelum rework berjalan. WO hanya terdiri dari L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan. Sesudah Production Staff menyelesaikan satu tahap dan mencatat hasil jadi aktual, QC Inspector memeriksa seluruh hasil jadi batch tahap itu. Tahap berikutnya hanya dibuka sesudah tahap sebelumnya lulus QC. Bila tidak lulus, seluruh hasil tahap itu masuk Rework memakai cadangan WH-PROD dan diperiksa ulang sampai lulus. Sesudah L3 lulus QC, qty PRO Result sama dengan hasil jadi L3 yang lulus itu. Export D3 dalam format CSV dan PDF hanya tersedia untuk dua laporan, yaitu Laporan Produksi dan HPP serta Laporan Pemakaian Bahan. Export dokumen operasional D3 dihapus, jadi tidak ada export operasional D3 di luar dua laporan tersebut. Nama file memuat jenis laporan, periode filter, lalu tanggal, jam, menit, dan detik waktu file dibuat dalam WIB, contoh Laporan_Produksi_Hpp_Periode_2026-12-01_sampai_2026-12-22_Dibuat_2026-12-22_09-38-30_WIB.csv dan Laporan_Pemakaian_Bahan_Baku dengan pola yang sama untuk PDF. Isi file adalah data laporan nyata sesuai filter aktif, bukan contoh atau data kosong. Laporan Produksi dan HPP memuat antara lain nomor PRO, batch, target, qty hasil L3 yang lulus QC, selisih dari target, alasan selisih, rincian HPP, total HPP, dan HPP per qty hasil. Laporan Pemakaian Bahan memuat antara lain nomor WO, nomor PRO, batch, tahap, item, takaran resep, cadangan awal, cadangan terpakai, cadangan sisa, pemakaian dari WH-PROD, sisa akhir, meter utilitas, dan qty terpakai. Kolom biaya pada Laporan Pemakaian Bahan hanya tampil bagi peran yang berhak melihat nilai keuangan, sedangkan Production Staff menerima laporan qty tanpa biaya dan tanpa HPP. Warna nomor dokumen D3 dibedakan agar mudah dikenali. Nomor IRR memakai latar badge #462C7D dengan teks putih. Nomor WO memakai latar badge #FE8504 dengan teks gelap #1F1300 agar tetap terbaca. Nomor BATCH memakai latar badge #533416 dengan teks putih. Kombinasi latar dan teks tersebut dipilih agar kontras dan nomor tetap jelas dibaca. Versi Master BOM yang sudah ada tidak diedit di tempat. Perubahan resep dilakukan lewat aksi Buat Versi Baru yang menyalin versi sumber menjadi versi baru berstatus BELUM_DEFAULT dan is_active false, sedangkan versi lama tetap utuh dan tetap dipakai sampai versi baru diaktifkan. Daftar Master BOM hanya menampilkan kolom Dibuat dan tidak menampilkan kolom Diperbarui, karena versi tidak berubah sesudah dibuat. PPIC memeriksa kelayakan versi L1 sampai L3 yang belum jadi Default lalu menjadikannya Default Aktif. Status internal versi itu BELUM_DEFAULT dengan label Belum Jadi Default. Data contoh atau seeder dibuat realistis dengan sedikit keadaan nyata yang mudah ditunjukkan. Master BOM tetap banyak, yaitu 22 versi Master BOM untuk beragam varian dan riwayat versi. Data transaksi produksi dibuat ringkas, yaitu 12 PRO dan 36 WO, dengan keadaan nyata seperti PRO selesai, PRO sedang berjalan di L2, PRO rework L2 memakai cadangan WH-PROD, PRO menunggu bahan, dan PRO siap PRO Result dengan selisih kecil dari target. PRO aktif yang belum sampai L3 menunjukkan tahap yang sedang berjalan dan status QC tahap itu. Jumlah ringkas ini membuat demo mudah ditelusuri tanpa mengorbankan kelengkapan Master BOM. Gambar diagram pada 5.4 tidak dihapus dan tidak diganti pada pembaruan ini.

---

## 6. Aturan Validasi Input dan Pesan Kesalahan

Seluruh validasi dijalankan di sisi server, pesan kesalahan ditampilkan dalam Bahasa Indonesia tanpa membocorkan detail teknis.

| ID | Form / Field | Aturan Validasi | Pesan Kesalahan | Acuan |
| :--- | :--- | :--- | :--- | :--- |
| **VAL-001** | Seluruh form & AJAX / CSRF | Wajib membawa token CSRF valid. | "Sesi form tidak valid. Muat ulang halaman dan coba lagi." | UC-01; NFR-SEC-06 |
| **VAL-002** | Seluruh form / Qty & uang | Numerik, menolak nilai negatif maupun nol. | "Qty harus berupa angka lebih dari 0." | NFR-SEC-05; NFR-INT-03 Input desimal standar langkah 0,01 dan field PCS wajib bilangan bulat. |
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
| **VAL-030** | Master BOM / Takaran | Harus $> 0$. | "Takaran harus berupa angka lebih dari 0." | UC-06; FR-D3-01 BOM L1 sampai L3 menghasilkan `BELUM_DEFAULT`. Versi L1 sampai L3 wajib layak sebelum PPIC menjadikannya Default Aktif. Mode Per Batch dibagi `batch_qty` dan disimpan per 1 PCS. `reserve_pct` bahan fisik 0 sampai 100 dan JASA 0 persen. |
| **VAL-031** | Master BOM / Komponen | Aktif di `items` dengan `item_type IN ('RM','JASA')`. | "Komponen bahan baku atau utilitas jasa tidak ditemukan pada master item." | UC-06; FR-D3-01 |
| **VAL-032** | Master BOM / Overhead | Otomatis $\ge 0$. | "biaya utilitas JASA harus berupa angka dan tidak boleh negatif." | UC-06; FR-D3-02 |
| **VAL-032b** | Master BOM / Harga Standar | Setiap komponen wajib punya harga aktif di `item_standard_costs`. | "Komponen BOM tidak aktif atau belum memiliki harga/tarif standar aktif." | UC-06; FR-D3-02b* |
| **VAL-033** | Master BOM / Hak akses | Hanya PPIC Manager yang membuat versi Master BOM. | "Anda tidak memiliki hak untuk membuat versi Master BOM dan item JASA utilitas." | UC-06; FR-D3-02 |
| **VAL-033a** | Master BOM / Takaran Cadangan | cadangan Rework eksplisit PPIC harus $> 0$. | "Takaran bahan harus berupa angka lebih dari 0." | UC-06; FR-D3-01 |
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
| **VAL-049** | Retur / Item & Qty | Item sesuai DO; $0 < \text{qty\_return} \le \text{sisa qty diterima DO}$. | "Qty retur harus lebih dari 0 dan tidak melebihi kuantitas barang yang diterima pada DO." | UC-09; FR-D1-11 Qty retur dikurangi retur sebelumnya pada item DO yang sama. |
| **VAL-050** | Retur / Minimal item | Minimal 1 item sesuai DO. | "Pilih minimal satu item retur yang sesuai dengan barang yang diterima pada DO." | UC-09; FR-D1-11 |
| **VAL-051** | Retur / Hak akses | Hanya Sales Staff. | "Anda tidak memiliki hak akses untuk aksi ini." | UC-09; NFR-SEC-07 |
| **VAL-052** | ACC Retur / Hak akses | Hanya Manager SO. | "Anda tidak memiliki hak akses untuk menyetujui retur." | UC-10; FR-D1-12 |
| **VAL-053** | ACC Retur / Status | Harus Verified Defect. | "RET belum berstatus Verified Defect." | UC-10; FR-D1-12 |
| **VAL-054** | ACC Retur / Duplikasi | Sudah diproses tidak dapat diubah. | "RET ini sudah diproses dan tidak dapat diubah." | UC-10; BR-22c |
| **VAL-055** | PRO / Status SO | Hanya Approved / Partially Delivered. | "PRO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered." | UC-11; FR-D3-03 |
| **VAL-056** | PRO / BOM berstatus ACTIVE | FG wajib punya BOM & item JASA utilitas aktif. | "Master BOM atau item JASA utilitas untuk item ini belum tersedia." | UC-11; FR-D3-01 |
| **VAL-057** | PRO / Alokasi SO | $\sum \text{qty\_allocated} = \text{qty PRO}$. | "Total alokasi per SO harus sama dengan qty PRO." | UC-11; FR-D3-03 |
| **VAL-058** | PRO Konsolidasi / Item FG | Harus item FG yang sama. | "Konsolidasi hanya dapat dilakukan untuk item FG yang sama." | UC-11; FR-D3-03 |
| **VAL-059** | PRO / Qty | $> 0$. | "Qty harus berupa angka lebih dari 0." | UC-11; NFR-SEC-05 |
| **VAL-059a** | PRO / Hak akses | Hanya Production Staff (CRU); PPIC hanya melihat (R). | "Anda tidak memiliki hak untuk membuat atau mengubah PRO." | UC-11; NFR-SEC-07 |
| **VAL-060** | Rilis PRO / Release WO / Stok RM | Stok RM gabungan dicek melalui API D2 untuk setiap WO yang dirilis di awal. WO dengan stok kurang tetap `Released` dan SPBB Draft diterbitkan ke Gudang. | "Stok bahan baku kurang. WO tetap Released dan SPBB Draft diterbitkan ke Gudang." | UC-12; FR-D3-05 SPBB Awal L1 sampai L3 dirilis sekaligus. Stok kurang tetap `Released` dengan SPBB Draft. |
| **VAL-061** | Mulai Eksekusi WO (`In Progress`) / Prasyarat Tahap Sebelumnya, SPBB, & QC | WO tahap berikutnya (`L2` dan `L3`) hanya dapat dimulai (`In Progress`) setelah SPBB WO tersebut diposting Gudang (atau 100% tercukupi `WH-PROD`) DAN WO tahap sebelumnya berstatus `Completed` serta dinyatakan `LULUS` QC (`qc_status = LULUS`) melalui `UC-32`. | "WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC." / "WO belum dapat dijalankan karena SPBB Awal untuk WO ini belum diposting Gudang." | UC-12; UC-32; FR-D3-06 Bila WH-PROD menutup 100 persen kebutuhan level, SPBB Awal level itu tidak diterbitkan. |
| **VAL-062** | Rilis PRO / Release WO / Status WO | Hanya WO berstatus `Draft` atau `Pending Material` (saat rilis ulang setelah stok tersedia) yang dapat dirilis menjadi `Released`. | "WO tidak dapat dirilis karena statusnya bukan Draft atau Pending Material." | UC-12; FR-D3-04 |
| **VAL-063** | Eksekusi WO / `qty_output` | Numerik $\ge 0$. | "Qty output harus berupa angka dan tidak boleh negatif." | UC-12; FR-D3-07 Output L1 dan L2 boleh desimal KG. L3 dan PRO Result wajib PCS bilangan bulat. Meter Akhir utilitas harus lebih besar atau sama dengan Meter Awal. |
| **VAL-063b** | Eksekusi WO / `qty_leftover` & Expired | $0 \le \text{qty\_leftover} \le \text{total bahan WO}$; terkunci setelah PRO Result; blokir batch Expired. | "Qty sisa bahan baku tidak boleh negatif dan tidak boleh melebihi total bahan yang diterima WO." / "Sisa bahan baku tidak dapat diubah karena PRO Result dan snapshot HPP sudah dikunci." / "Batch bahan sisa di Gudang Produksi sudah kedaluwarsa (Expired) dan tidak dapat digunakan." | UC-12; UC-14 |
| **VAL-063c** | Rework WO / Catatan | Hanya untuk status Rework; catatan perbaikan wajib. | "Catatan perbaikan wajib diisi untuk WO berstatus Rework." / "Perbaikan hanya dapat dilakukan pada Work Order berstatus Rework." | UC-12; UC-32 |
| **VAL-064** | Eksekusi WO / Waktu | Waktu selesai $\ge$ waktu mulai. | "Waktu selesai tidak boleh lebih awal dari waktu mulai." | UC-12; FR-D3-07 |
| **VAL-065** | SPBB Lanjutan / Acuan | Wajib mengacu `parent_spbb_id` valid. | "Request SPBB Lanjutan harus mengacu pada SPBB Awal yang valid." | UC-13; BR-17 |
| **VAL-066** | SPBB Lanjutan / Qty | $> 0$. | "Qty tambahan harus berupa angka lebih dari 0." | UC-13; NFR-SEC-05 |
| **VAL-067** | SPBB Lanjutan / Status WO | Hanya untuk WO In Progress atau Rework. | "Request hanya dapat diajukan untuk WO yang sedang berjalan atau berstatus Rework." | UC-13; BR-18d |
| **VAL-068** | SPBB Lanjutan / Item | Terdaftar pada BOM level terkait. | "Item tidak terdaftar pada BOM level ini." | UC-13; BR-18a Plafon HPP dan HPP Resep Murni dibedakan. `qty_required` sama dengan `qty_recipe` ditambah `qty_reserve`. |
| **VAL-068a** | SPBB Lanjutan / Alasan | Wajib alasan cadangan habis; ditolak jika cadangan masih ada. | "Alasan kenapa cadangan Rework yang dialokasikan habis wajib diisi untuk SPBB Lanjutan." / "cadangan Rework yang dialokasikan masih tersedia di Gudang Produksi, gunakan bahan itu dulu sebelum mengajukan SPBB Lanjutan." | UC-13; FR-D3-07 |
| **VAL-069** | PRO Result / Prasyarat | Seluruh WO (L1 sampai L3) Completed & LULUS QC. | "PRO Result belum dapat diinput. Seluruh WO (L1 sampai L3) harus Completed, Lulus QC, dan kebutuhan bahan terpenuhi." | UC-14; FR-D3-10 |
| **VAL-070** | PRO Result / Qty | $> 0$. | "Qty hasil produksi harus berupa angka lebih dari 0." | UC-14; FR-D3-10 |
| **VAL-071** | PRO Result / Duplikasi | 1 PRO = 1 PRO Result. | "PRO Result untuk PRO ini sudah dibuat." | UC-14; BR-10 |
| **VAL-072** | PRO Result / Gagal sistem | Rollback penuh. | "Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi." | UC-14; NFR-INT-01 |
| **VAL-077** | Receiving RM / Item | Aktif & `item_type = RM` (tolak JASA). | "Item bahan baku tidak ditemukan, tidak aktif, atau bertipe non-inventori (Jasa)." | UC-15; FR-D2-02 |
| **VAL-078** | Receiving RM / Gudang | Hanya WH-RM. | "Penerimaan bahan baku hanya diperbolehkan masuk ke gudang WH-RM." | UC-15; FR-D2-02 |
| **VAL-079** | Receiving RM / Qty | $> 0$. | "Kuantitas penerimaan harus berupa angka lebih besar dari 0." | UC-15; FR-D2-02 |
| **VAL-080** | Receiving RM / `expired_date` | Wajib & $>$ tanggal terima. | "Tanggal kedaluwarsa wajib diisi dan harus lebih besar dari tanggal terima." | UC-15; FR-D2-02 |
| **VAL-081** | SPBB Awal / Status WO | Hanya WO (`L1`, `L2`, `L3`) berstatus `Released` (seluruh WO yang dirilis di awal tampil di antrean Gudang). | "SPBB Awal hanya dapat dibuat untuk Work Order berstatus Released." | UC-16; FR-D2-06 SPBB Draft stok kurang tetap diproses Gudang dan tersedia tombol + Terima / Restok RM. |
| **VAL-082** | SPBB Awal / Duplikasi | 1 level WO = 1 SPBB Awal. | "SPBB untuk level Work Order ini sudah pernah diterbitkan." | UC-16; FR-D2-06 |
| **VAL-083** | SPBB Lanjutan / `parent_spbb_id` | Wajib valid. | "SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid." | UC-16; BR-17 |
| **VAL-084** | SPBB / Batch Expired | Diblokir. | "Batch/Lot sudah kedaluwarsa (Expired) dan tidak dapat dikeluarkan." | UC-16; FR-D2-05 |
| **VAL-085** | SPBB / Qty keluar | $> 0$ & $\le$ saldo batch. | "Kuantitas keluar harus > 0 dan tidak boleh melebihi saldo Batch/Lot tersedia." | UC-16; FR-D2-07 Form DO menampilkan Stok Tersedia dan peringatan Stok Kurang. Field stock_fg, stock_fg_base, stock_defect, dan stock_defect_base ada pada item daftar SO terbuka untuk DO. Nilai tanpa _base memakai satuan pesanan dan nilai _base memakai PCS. Peringatan Stok Kurang hanya tampilan. |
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
| **VAL-096** | Pemeriksaan QC WO / Status WO | WO harus Completed sebelum diperiksa QC. | "Pemeriksaan QC hanya dapat dilakukan sesudah WO selesai dikerjakan." | UC-20; FR-D4-12* |
| **VAL-097** | Pemeriksaan QC WO / Hasil | Hasil hanya LULUS atau TIDAK_LULUS untuk seluruh batch tahap itu. | "Hasil pemeriksaan QC harus lulus atau tidak lulus untuk seluruh batch tahap ini." | UC-20; FR-D4-12* |
| **VAL-098** | Pemeriksaan QC WO / Rework | WO tidak lulus masuk Rework dan diperiksa ulang sesudah perbaikan selesai. | "WO yang tidak lulus harus dikerjakan ulang memakai cadangan WH-PROD lalu diperiksa ulang." | UC-20; FR-D4-12* Notifikasi Master BOM Belum Jadi Default tampil untuk PPIC selama ada BOM `BELUM_DEFAULT`. |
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
| **VAL-109** | DO Reguler & Pengganti / Qty | $0 < \text{qty\_delivered\_base} \le \min(\text{Sisa SO Base}, \text{Saldo WH-FG SO})$. | "Qty DO harus > 0 dan tidak boleh melebihi MIN(Sisa Qty SO, Saldo WH-FG milik SO)." | UC-24; FR-D4-06 Laporan `reports/sales` dan `reports/so-status` hanya untuk `sales`, `manager_so`, `manajemen`, dan `admin_master`. |
| **VAL-110** | DO-REJ / Qty | $0 < \text{qty\_delivered\_base} \le \min(\text{Sisa SO-REJ Base}, \text{Saldo WH-DEFECT})$. | "Qty DO-REJ harus > 0 dan tidak boleh melebihi MIN(Sisa Qty SO-REJ, Saldo WH-DEFECT Tersedia)." | UC-24; FR-D4-07 |
| **VAL-111** | DO / Status SO | Hanya SO Approved / Partially Delivered. | "DO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered." | UC-24; FR-D4-06 |
| **VAL-112** | DO Pengganti / `return_id` | Wajib valid (tanpa tagihan baru). | "DO Pengganti wajib mengacu pada dokumen Retur (return_id) yang valid." | UC-24; FR-D4-11 |
| **VAL-113** | Konfirmasi DO / Status | Hanya DO berstatus Kirim. | "Konfirmasi Diterima hanya dapat dilakukan pada DO yang berstatus Kirim." | UC-25; FR-D4-08 |
| **VAL-114** | Konfirmasi DO / Duplikasi | Sudah Diterima tidak dapat dikonfirmasi ulang. | "Dokumen DO ini sudah berstatus Diterima sebelumnya." | UC-25; FR-D4-08 |
| **VAL-115** | Laporan Laba Rugi / Akses | Sales Staff dilarang. | "Anda tidak memiliki hak akses untuk melihat Laporan Laba Rugi." | UC-26; BR-S11 Retur siap produksi menerima `Approved` dan `Replacement In Progress` dengan sisa belum teralokasi. |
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
| **VAL-130** | Harga Standar / Item | Aktif dengan `item_type IN ('RM','JASA')`. | "Item bahan baku (RM) atau jasa/utilitas (JASA) tidak ditemukan atau tidak aktif." | UC-30; FR-D3-02 Kontrak membawa `qty_input_mode`, `batch_qty`, `reserve_pct`, status BOM, `net_weight_grams`, `qty_recipe`, `qty_reserve`, `output_uom`, dan `output_item_name`. |
| **VAL-131** | Harga Standar / Nilai | Numerik $\ge 0$. | "Harga atau tarif standar harus berupa angka dan tidak boleh negatif." | UC-30; FR-D3-02 |
| **VAL-132** | Harga Standar / Unik Aktif | 1 tarif aktif per item. | "Konfigurasi harga standar aktif untuk item ini gagal diperbarui." | UC-30; FR-D3-02 |
| **VAL-133** | Harga Standar / Hak akses | Admin (CRUD) & PPIC (CRU). | "Anda tidak memiliki hak untuk mengubah Master Harga Standar Item." | UC-30; FR-D3-02 |
| **VAL-134** | Parameter QC / Kode & Batas | Kode unik; batas numerik valid (`max >= min`). | "Kode parameter QC sudah digunakan atau batas standar numerik tidak valid." | UC-31; FR-D4-14* |
| **VAL-135** | Parameter QC / Hak akses | Admin (CRUD) & QC Inspector (CRU). | "Anda tidak memiliki hak akses untuk mengubah Master Parameter QC." | UC-31; FR-D4-14* |
| **VAL-136** | QC Lini WO / Status WO | Hanya WO Completed yang belum `LULUS`. | "Inspeksi QC lini hanya dapat dilakukan pada Work Order berstatus Completed yang belum Lulus QC." | UC-32; FR-D4-15* |
| **VAL-137** | QC Lini WO / Parameter Wajib | Semua wajib diisi; gagal $\ge 1 \rightarrow$ otomatis `TIDAK_LULUS` + wajib `notes`. | "Seluruh parameter wajib harus diisi, dan catatan temuan wajib diisi apabila terdapat parameter yang tidak lulus." | UC-32; FR-D4-15* Sesudah verifikasi dan inspeksi retur, UI kembali ke tab daftar. |

---

## 7. Pemetaan Requirement

### 7.1 Functional Requirement $\rightarrow$ Use Case $\rightarrow$ Fitur $\rightarrow$ Test Case
Cakupan pemetaan mencakup **65 Functional Requirements** (8 SYS, 14 D1, 14 D2, 14 D3, 15 D4) yang terhubung ke **32 Use Cases** dan **180 Test Cases** (lihat detail skenario uji pada Lampiran B).

Pemetaan perubahan PR #54 sampai #57 memakai requirement lama tanpa menambah kode FR, UC, BR, atau test case. Master BOM tiga level dipetakan ke FR-D3-01, FR-D3-02b, FR-D4-12, UC-06, dan UC-20. SPBB stok kurang dipetakan ke FR-D2-06, FR-D3-05, FR-D3-06, UC-12, dan UC-16. Laporan Sales dipetakan ke FR-D1-10, FR-D1-13, dan UC-26. Stok DO dipetakan ke FR-D2-08, FR-D4-06, FR-D4-07, dan UC-24.

### 7.2 Business Rule $\rightarrow$ Mekanisme Penerapan $\rightarrow$ Test Case
Mencakup **35 Business Rules**: `BR-01`, `BR-02`, `BR-05`, `BR-07`, `BR-08`, `BR-09`, `BR-10`, `BR-12`, `BR-15a`, `BR-15c`, `BR-16`, `BR-17`, `BR-18a` s.d. `BR-18g`, `BR-22a` s.d. `BR-22d`, serta `BR-S01` s.d. `BR-S13*`:
- **`BR-18c`**: Seluruh WO dapat dirilis di awal untuk penyiapan bahan, tetapi eksekusi WO (`In Progress`) dijalankan berurutan; WO tahap berikutnya (`L2` dan `L3`) hanya dapat dimulai setelah SPBB-nya diposting (atau tercukupi `WH-PROD`) DAN WO tahap sebelumnya `Completed` serta dinyatakan `LULUS` QC (`qc_status = LULUS` pada `UC-32`).
- **`BR-18d`**: Saat PRO/seluruh WO dirilis di awal, sistem memotong kebutuhan dengan saldo sisa aktif `WH-PROD` secara FEFO (berurutan `L1 -> L2 -> L3`) dan menerbitkan antrean SPBB Awal **per WO** sekaligus ke Gudang untuk selisih netto RM; Gudang mengirimkan bahan per WO ke `WH-PROD`; bila kebutuhan suatu WO 100% tercukupi `WH-PROD`, SPBB Awal untuk WO tersebut tidak diterbitkan.
- **`BR-18f`**: Sebelum PRO/WO dirilis di awal, ketersediaan stok RM aktif gabungan `WH-PROD` (sisa belum Expired) dan `WH-RM` harus dicek untuk seluruh WO. Bila stok kurang, WO tetap `Released` dan SPBB Draft diterbitkan ke Gudang.

---

## Lampiran A: ERD dan Data Dictionary (55 Tabel)

> *[Diagram ERD: Overview ERD, Domain 0 Core System (13 Tabel), Domain D1 Sales (8 Tabel), Domain D2 Warehouse (14 Tabel), Domain D3 Production (9 Tabel), Domain D4 Quality & Logistics (11 Tabel) - Total 55 Tabel PostgreSQL 18]*

### A.1 Core System & Master Data Bersama (13 Tabel)
1. **`roles`**: `id` (PK), `code` (UQ), `name`, `description`, `created_at`, `updated_at`.
2. **`permissions`**: `id` (PK), `code` (UQ), `domain_code` (`SYS|D1|D2|D3|D4`), `description`.
3. **`role_permissions`**: `role_id` (PK, FK), `permission_id` (PK, FK).
4. **`users`**: `id` (PK), `full_name`, `username` (UQ), `email` (UQ), `password_hash`, `role_id` (FK), `is_active`, `pin_hash`, `pin_set_at`, `first_login_completed_at`, `mfa_enabled` (default `false`), `failed_login_count`, `locked_until`, `last_login_at`, `created_at`, `updated_at`.
5. **`user_recovery_codes`**: `id` (PK), `user_id` (FK), `code_hash`, `used_at`, `created_at`.
6. **`email_otp_codes`**: `id` (PK), `user_id` (FK), `otp_hash`, `expires_at`, `used_at`, `created_at`.
7. **`document_sequences`**: `id` (PK), `doc_type`, `period_ym`, `last_number` (row-lock `SELECT ... FOR UPDATE`), `updated_at`.
8. **`master_log_activities`** (Append-Only): `id` (PK), `event_category`, `domain_code`, `action`, `status`, `entity_type`, `entity_id`, `entity_label`, `document_number`, `parent_spbb_id`, `old_values` (jsonb), `new_values` (jsonb), `payload` (jsonb), `source`, `user_id`, `actor_username`, `role_code`, `ip_address`, `user_agent`, `created_at`.
9. **`units`**: `id` (PK), `code` (UQ), `name`, `description`, `is_active`, `created_at`, `updated_at`.
10. **`items`**: `id` (PK), `code` (UQ), `name`, `item_type` (`FG|RM|JASA|QC_CONSUMABLE`), `unit_id` (FK), `net_weight_grams` (`numeric(10,2)` NULL, data FG lama dan fallback 100,00 gram), `is_active`, `created_at`, `updated_at`.
11. **`item_unit_conversions`**: `id` (PK), `item_id` (FK), `unit_id` (FK), `conversion_factor` (`numeric(15,4) > 0`), `is_default_sales`, `is_active`, `created_at`, `updated_at`.
12. **`customers`**: `id` (PK), `code` (UQ), `name`, `shipping_address`, `contact_info`, `is_active`, `created_at`, `updated_at`.
13. **`user_auth_tokens`**: `id` (PK), `user_id` (FK), `token_type` (`remember|reset`), `token_hash` (UQ), `expires_at`, `used_at`, `revoked_at`, `created_at`.

### A.2 Domain D1: Sales & Procurement (8 Tabel)
1. **`item_selling_prices`**: `id` (PK), `item_id`, `standard_margin_pct`, `effective_date`, `is_active`, `created_by`, `created_at`, `updated_at`.
2. **`discount_schemes`**: `id` (PK), `name`, `item_id`, `method` (`PROGRESIF|ALL_UNIT`), `min_margin_pct`, `danger_zone_action` (`AUTO_CAP|HARD_BLOCK`), `tiers` (jsonb), `is_active`, `created_at`, `updated_at`.
3. **`reject_price_schemes`**: `id` (PK), `item_id`, `reject_price`, `is_active`, `created_at`, `updated_at`.
4. **`sales_orders`**: `id` (PK), `so_number` (UQ), `so_type` (`REGULER|REJECT`), `customer_id`, `so_date`, `status`, `hpp_zone`, `gross_amount`, `total_discount_amount`, `net_amount`, `revision_notes`, `created_by`, `approved_by`, `approved_at`, `created_at`, `updated_at`.
5. **`sales_order_items`**: `id` (PK), `sales_order_id`, `item_id`, `unit_id`, `conversion_factor_snapshot`, `qty_ordered`, `qty_ordered_base`, `qty_delivered`, `qty_delivered_base`, `base_unit_price`, `standard_margin_pct_snapshot`, `tiered_discount_amount`, `auto_cap_adjustment`, `net_unit_price`, `subtotal_net`, `estimated_hpp_unit_snapshot`, `floor_price_snapshot`, `hpp_zone`, `selling_price_id`, `discount_scheme_id`, `reject_price_scheme_id`.
6. **`sales_returns`**: `id` (PK), `return_number` (UQ), `delivery_order_id`, `sales_order_id`, `status`, `do_received_at_snapshot`, `submitted_at`, `claim_notes`, `ir_evidence_id`, `qc_verification_notes`, `qc_verified_by`, `qc_verified_at`, `approved_by`, `approved_at`, `created_by`, `created_at`, `updated_at`.
7. **`sales_return_items`**: `id` (PK), `sales_return_id`, `delivery_order_item_id`, `sales_order_item_id`, `item_id`, `unit_id`, `conversion_factor_snapshot`, `qty_return`, `qty_return_base`, `qty_received_defect`, `qty_received_defect_base`, `qty_replaced`, `qty_replaced_base`.
8. **`payment_confirmations`**: `id` (PK), `customer_id` (`integer` NOT NULL, FK `customers.id` ON DELETE RESTRICT `fk_payconf_customer`), `sales_order_id` (`integer` NULL, FK `sales_orders.id` ON DELETE RESTRICT `fk_payconf_so`, diisi untuk DP Sales Order), `delivery_order_id` (`integer` NULL, ref logis ke `delivery_orders.id` tanpa FK fisik karena tabel Delivery Order dibuat pada migration D4, diisi untuk pelunasan DO), `payment_type` (`varchar(20)` NOT NULL, `PELUNASAN_DO|DP`), `payment_method` (`varchar(20)` NOT NULL, `TRANSFER|TUNAI|GIRO|LAINNYA`), `amount` (`numeric(15,2)` NOT NULL), `payment_date` (`date` NOT NULL), `payment_reference` (`varchar(80)` NOT NULL, UQ), `proof_path` (`varchar(255)` NULL, wajib untuk pembayaran TRANSFER), `proof_original_name` (`varchar(255)` NULL), `proof_mime_type` (`varchar(100)` NULL), `proof_size_bytes` (`integer` NULL), `status` (`varchar(20)` NOT NULL DEFAULT `CONFIRMED`, nilai `CONFIRMED|REFUNDED`), `notes` (`text` NULL), `confirmed_by` (`integer` NOT NULL, FK `users.id` ON DELETE RESTRICT `fk_payconf_confirmed_by`), `confirmed_at` (`timestamptz` NOT NULL DEFAULT `now()`), `refunded_by` (`integer` NULL, FK `users.id` ON DELETE RESTRICT `fk_payconf_refunded_by`), `refunded_at` (`timestamptz` NULL), `refund_notes` (`text` NULL), `created_at` (`timestamptz` NOT NULL DEFAULT `now()`), `updated_at` (`timestamptz` NOT NULL DEFAULT `now()`). Index pada `customer_id`, `sales_order_id`, `delivery_order_id`, dan gabungan (`payment_type`, `status`). Check `chk_payconf_type`, `chk_payconf_method`, `chk_payconf_amount_pos` untuk `amount > 0`, `chk_payconf_status`, `chk_payconf_target` yang mewajibkan `sales_order_id` untuk DP dan `delivery_order_id` untuk PELUNASAN_DO, serta `chk_payconf_transfer_proof` yang mewajibkan `proof_path` untuk TRANSFER.

### A.3 Domain D2: Warehouse & Inventory (14 Tabel)
1. **`warehouses`**: `id` (PK), `code` (UQ: `WH-RM|WH-PROD|WH-FG|WH-DEFECT`), `name`, `is_active`, `created_at`, `updated_at`.
2. **`warehouse_locations`**: `id` (PK), `warehouse_id`, `code` (UQ), `name`, `is_active`, `created_at`, `updated_at`.
3. **`batches`**: `id` (PK), `batch_number` (UQ), `item_id`, `source_type` (`RECEIVING_RM|IR_RECEIPT|RETURN_RECEIPT`), `expired_date`, `reject_disposition` (`NONE|SIAP_JUAL_REJECT`), `pro_id` (FK `production_orders.id` ON DELETE RESTRICT, index `idx_batches_pro`), `parent_batch_id` (FK `batches.id` ON DELETE RESTRICT, index `idx_batches_parent`), `batch_kind` (`varchar(15)` NOT NULL DEFAULT `STANDARD`, CHECK `chk_batches_kind` nilai `STANDARD|GOOD|REJECT`), `created_at`, `updated_at`. hasil yang diterima memakai nomor BTH-PRO yang sama, reject memakai sub-batch turunan berakhiran `-RJ`.
4. **`rm_receivings`**: `id` (PK), `receiving_number` (UQ), `supplier_doc_ref`, `receipt_date`, `warehouse_id`, `notes`, `idempotency_key` (UQ), `created_by`, `created_at`.
5. **`rm_receiving_items`**: `id` (PK), `rm_receiving_id`, `item_id`, `location_id`, `batch_id` (UQ), `qty_received`, `expired_date`.
6. **`spbb_documents`**: `id` (PK), `spbb_number` (UQ), `spbb_type` (`AWAL|LANJUTAN`), `pro_id`, `wo_id`, `parent_spbb_id`, `status`, `request_notes`, `idempotency_key` (UQ), `requested_by`, `posted_by`, `posted_at`, `created_at`, `updated_at`.
7. **`spbb_items`**: `id` (PK), `spbb_id`, `item_id`, `batch_id`, `source_location_id`, `dest_location_id`, `qty_requested`, `qty_issued`, `standard_cost_snapshot`.
8. **`ir_receipts`**: `id` (PK), `ir_receipt_number` (UQ), `inspection_report_id`, `hold_resolution_id` (UQ), `receipt_date`, `idempotency_key` (UQ), `posted_by`, `created_at`.
9. **`ir_receipt_items`**: `id` (PK), `ir_receipt_id`, `item_id`, `qc_category` (`ACCEPTED|REJECTED`), `sales_order_id`, `warehouse_id`, `location_id`, `batch_id`, `qty_received`, `expired_date`. Constraint `chk_ir_rcv_so_lock` adalah `qc_category <> 'REJECTED' OR sales_order_id IS NULL`, sehingga kelebihan hasil yang diterima boleh masuk stok bebas WH-FG tanpa SO dan reject tidak boleh terkunci ke SO.
10. **`return_receipts`**: `id` (PK), `rr_number` (UQ), `sales_return_id` (UQ), `receipt_date`, `warehouse_id`, `notes`, `idempotency_key` (UQ), `posted_by`, `created_at`.
11. **`return_receipt_items`**: `id` (PK), `return_receipt_id`, `sales_return_item_id`, `item_id`, `location_id`, `source_batch_id`, `batch_id`, `qty_received`, `expired_date`.
12. **`do_dispatch_allocations`**: `id` (PK), `delivery_order_id`, `delivery_order_item_id`, `item_id`, `warehouse_id`, `location_id`, `batch_id`, `sales_order_id`, `qty_picked`, `dispatched_by`, `dispatched_at`.
13. **`stock_balances`**: `id` (PK), `item_id`, `warehouse_id`, `location_id`, `batch_id`, `sales_order_id`, `qty_on_hand` (`>= 0`, row-lock), `updated_at`.
14. **`stock_ledger`** (Append-Only): `id` (PK), `movement_type` (`IN|OUT`), `item_id`, `warehouse_id`, `location_id`, `batch_id`, `sales_order_id`, `qty_change`, `reference_type`, `reference_id`, `reference_number`, `notes`, `created_by`, `created_at`.

### A.4 Domain D3: Production (9 Tabel)
1. **`item_standard_costs`**: `id` (PK), `item_id`, `standard_cost`, `effective_date`, `is_active`, `created_by`, `updated_by`, `created_at`, `updated_at`. Harga standar aktif wajib tersedia untuk item RM dan JASA pada L1 sampai L3.
2. **`bom_headers`**: `id` (PK), `item_fg_id`, `version`, `status` (`varchar(20)` NOT NULL DEFAULT `BELUM_DEFAULT`, nilai `BELUM_DEFAULT|ACTIVE|INACTIVE`), `is_active` (NOT NULL DEFAULT false dan konsisten dengan status), `notes`, `created_by`, `updated_by`, `created_at`, `updated_at`.
3. **`bom_levels`**: `id` (PK), `bom_header_id`, `level_no` (`1|2|3`), `level_name`, `overhead_utility_rate` (legacy, tidak digunakan UI, form mengirim 0).
4. **`bom_items`**: `id` (PK), `bom_level_id`, `item_id` (hanya L1 sampai L3, item `RM|JASA|QC_CONSUMABLE`), `qty_per_unit` (resep murni per 1 PCS), `reserve_pct` (`numeric(5,2)` NOT NULL DEFAULT 0), `qty_reserve_per_unit` (`numeric(15,4)` NOT NULL DEFAULT 0). `usage_basis` (`varchar(20)` NOT NULL DEFAULT `PER_UNIT`) bernilai `PER_UNIT` untuk RM dan JASA, serta `PER_INSPECTION` atau `PER_BATCH` untuk Perlengkapan QC. Untuk Perlengkapan QC, `qty_per_unit` adalah takaran standar tetap dan `qty_reserve_per_unit` adalah cadangan qty tetap, keduanya tidak dikali qty target dan `reserve_pct` selalu 0.
5. **`production_orders`**: `id` (PK), `pro_number` (UQ), `pro_type` (`TUNGGAL|KONSOLIDASI|TAMBAHAN_RETUR`), `item_fg_id`, `bom_header_id`, `qty_target`, `status`, `total_hpp_material`, `total_hpp_overhead`, `total_hpp_spbb_lanjutan`, `total_hpp_leftover_deduction`, `total_hpp`, `hpp_per_unit`, `created_by`, `batch_number` (`varchar(40)` NULL, unique sebagian `uq_pro_batch_number` bila tidak kosong, CHECK `chk_pro_batch_number` tidak boleh kosong bila terisi, format `BTH-PRO-YYYYMM-XXXXXX` dibuat saat WO pertama dirilis), `batch_started_at` (`timestamptz` NULL, waktu rilis WO pertama), `created_at`, `updated_at`.
6. **`pro_so_allocations`**: `id` (PK), `pro_id`, `sales_order_id`, `sales_order_item_id`, `sales_return_id`, `priority_order`, `qty_allocated`, `qty_fulfilled`.
7. **`work_orders`**: `id` (PK), `pro_id`, `wo_number` (UQ), `wo_type` (`L1|L2|L3`), `level_name`, `status` (`Draft|Pending Material|Released|In Progress|Rework|Completed`), `qc_status` (`PENDING|LULUS|TIDAK_LULUS` - diperbarui oleh D4; `TIDAK_LULUS` mengubah status WO menjadi `Rework` dan menahan **mulai eksekusi (`In Progress`)** WO berikutnya serta `PRO Result` sampai `Completed` & `qc_status = LULUS`), `qty_target`, `qty_output`, `overhead_rate_snapshot`, `hpp_material_snapshot`, `hpp_overhead_snapshot`, `hpp_level_total`, `started_at`, `completed_at`, `operator_name`, `execution_notes`, `released_by`, `released_at`, `created_at`, `updated_at`. Kolom `output_uom` (`varchar(15)` NOT NULL DEFAULT `PCS`) dan `output_item_name` (`varchar(120)` NULL) membedakan WIP-L1 Keripik Kentang Tawar dan WIP-L2 Keripik Kentang Berbumbu dalam KG dari L3 dalam PCS. Kekurangan stok rilis tidak menjadi `Pending Material`. Production Staff mencatat qty_output aktual yang boleh kurang atau lebih dari qty_target beserta alasan selisih bila berbeda. QC Inspector memberi hasil lulus atau tidak lulus untuk seluruh batch tahap itu pada qc_status. Bila tidak lulus, WO masuk Rework dan seluruh hasil tahap itu dikerjakan ulang memakai cadangan WH-PROD lalu diperiksa ulang sampai lulus. Bila lulus, semua hasil jadi lanjut ke tahap berikutnya.
8. **`wo_bom_snapshots`**: `id` (PK), `work_order_id`, `item_id`, `item_type_snapshot` (`RM|JASA|QC_CONSUMABLE`), `item_standard_cost_id`, `qty_per_unit_snapshot`, `qty_recipe`, `qty_reserve`, `qty_required` (`qty_recipe + qty_reserve`), `qty_from_wh_prod`, `qty_leftover`, `qty_consumed`, `standard_cost_snapshot`, `subtotal_cost`. `qty_reserve_used` (`numeric(15,4)` NOT NULL DEFAULT 0) mencatat cadangan WH-PROD terpakai, cadangan sisa adalah `qty_reserve - qty_reserve_used`, dengan constraint `chk_wo_snap_reserve_used` yaitu `qty_reserve_used >= 0 AND qty_reserve_used <= qty_reserve`. `usage_basis_snapshot` menyimpan dasar takaran snapshot. `qty_additional` (`numeric(15,4)` NOT NULL DEFAULT 0) adalah tambahan alokasi dari SPBB Lanjutan yang sudah diposting, sehingga total alokasi sama dengan `qty_required + qty_additional`. Untuk Perlengkapan QC, `qty_recipe` adalah takaran standar, `qty_reserve` adalah cadangan qty tetap, `qty_consumed` adalah total qty terpakai nyata, dan `subtotal_cost` adalah qty terpakai nyata dikali `standard_cost_snapshot`.
9. **`pro_results`**: `id` (PK), `pro_id` (UQ), `qty_produced`, `variance_reason`, `status` (`Pending QC|Inspected`), `total_hpp_snapshot`, `hpp_per_unit_snapshot`, `created_by`, `created_at`. qty_produced sama dengan hasil jadi L3 yang lulus QC. variance_reason mencatat alasan selisih qty_produced dari qty_target PRO. Reject tidak dicatat pada PRO Result, reject hanya ditentukan pada Inspection Report akhir.

### A.5 Domain D4: Quality & Logistics (11 Tabel)
1. **`qc_parameters`**: `id` (PK), `code` (UQ), `name`, `inspection_stage` (`WO_L1|WO_L2|WO_L3|FINAL_IR`), `data_type` (`BOOLEAN_STATUS|NUMERIC_MIN|NUMERIC_MAX|NUMERIC_RANGE`), `min_value`, `max_value`, `unit_label`, `pass_label`, `fail_label`, `description`, `is_mandatory`, `is_active`, `created_at`, `updated_at`.
2. **`wo_qc_inspections`**: `id` (PK), `inspection_number` (UQ: `QCI-YYYYMM-XXXX`), `pro_id`, `work_order_id`, `wo_type` (`L1|L2|L3`), `check_sequence`, `result_status` (`LULUS|TIDAK_LULUS`), `sample_weight_min_g`, `sample_weight_avg_g`, `notes`, `inspector_id`, `inspected_at`, `created_at`, `updated_at`. wo_type hanya L1, L2, atau L3. result_status hanya LULUS atau TIDAK_LULUS untuk seluruh batch tahap itu. sample_weight_min_g dan sample_weight_avg_g (numeric(10,2) NULL) dicatat pada L3 dengan standar minimum 100 gram. Constraint chk_qci_sample_weight mewajibkan berat sampel bila terisi lebih dari 0 serta sample_weight_avg_g >= sample_weight_min_g.
3. **`wo_qc_inspection_details`**: `id` (PK), `wo_qc_inspection_id`, `qc_parameter_id`, `measured_value`, `result_label`, `is_passed`, `notes`.
4. **`wo_qc_consumable_usages`**: `id` (PK), `wo_qc_inspection_id` (FK `wo_qc_inspections.id`), `wo_bom_snapshot_id` (FK `wo_bom_snapshots.id`), `work_order_id` (FK `work_orders.id`), `item_id` (FK `items.id`), `batch_number` (`varchar(40)` NOT NULL, batch BTH-PRO yang sama sejak WO pertama dirilis sampai gudang), `usage_basis_snapshot` (`PER_INSPECTION|PER_BATCH`), `qty_standard` (`numeric(15,4)` NOT NULL), `qty_used` (`numeric(15,4)` NOT NULL DEFAULT 0, qty terpakai nyata dari QC Inspector), `standard_cost_snapshot` (`numeric(15,2)` NOT NULL), `subtotal_cost` (`numeric(15,2)` NOT NULL DEFAULT 0, `qty_used` dikali snapshot harga), `created_by` (FK `users.id`), `created_at`. Unique `uq_wo_qc_consumable_usage` pada (`wo_qc_inspection_id`, `wo_bom_snapshot_id`). Check `chk_wo_qc_usage_basis`, `chk_wo_qc_usage_qty`, dan `chk_wo_qc_usage_cost` menjaga dasar takaran, qty, dan biaya.
5. **`inspection_reports`**: `id` (PK), `ir_number` (UQ), `pro_result_id` (UQ), `qty_inspected`, `qty_accepted`, `qty_hold`, `hold_notes`, `qty_rejected`, `qty_hold_remaining`, `status`, `inspector_id`, `inspected_at`, `created_at`, `updated_at`.
6. **`ir_parameter_results`**: `id` (PK), `inspection_report_id`, `qc_parameter_id`, `measured_value`, `result_label`, `is_passed`, `notes`.
7. **`ir_hold_resolutions`**: `id` (PK), `inspection_report_id`, `resolution_type` (`RELEASE_ACCEPTED|CONFIRM_REJECTED`), `qty_resolved`, `notes`, `resolved_by`, `resolved_at`.
8. **`return_inspections`**: `id` (PK), `ir_return_number` (UQ), `sales_return_id`, `return_receipt_id` (UQ), `defect_classification`, `physical_condition_notes`, `inspector_id`, `inspected_at`, `created_at`.
9. **`reject_dispositions`**: `id` (PK), `inspection_report_id`, `return_inspection_id`, `batch_id`, `item_id`, `qty_disposed`, `disposition_type` (`DIJUAL_KEMBALI`), `disposition_notes`, `decided_by`, `decided_at`.
10. **`delivery_orders`**: `id` (PK), `do_number` (UQ), `do_type` (`REGULER|REJECT|PENGGANTI`), `sales_order_id`, `sales_return_id`, `is_billable`, `status` (`Siap Kirim|Kirim|Diterima`), `shipping_address`, `delivery_notes`, `dispatched_by`, `dispatched_at`, `received_at`, `received_confirmed_by`, `created_by`, `created_at`, `updated_at`.
11. **`delivery_order_items`**: `id` (PK), `delivery_order_id`, `sales_order_item_id`, `item_id`, `unit_id`, `conversion_factor_snapshot`, `qty_delivered`, `qty_delivered_base`.

---

## Lampiran B: Ringkasan Test Case (177 Skenario)

Revisi 22 Desember 2026 meringkas test case D3 dari 37 menjadi 30 skenario dengan menggabungkan skenario yang tumpang tindih, yaitu snapshot dan HPP historis, validasi konsolidasi, validasi eksekusi WO, penolakan PRO Result, dan nilai sisa bahan pada HPP aktual, serta menghapus skenario snapshot dan utilitas yang isinya sudah tercakup skenario lain. Langkah dan hasil uniknya dipindahkan ke skenario gabungan. Gate QC berurutan dan menunggu SPBB tetap dipisah.

Pengujian mencakup **177 skenario uji** yang terbagi ke dalam:
- **Lintas Domain (SYS)**: `TC-SYS-01-1` s.d. `TC-SYS-08-2` (Auth, MFA Hybrid Online/Offline, Lockout, Log Append-Only, Service Contract, Penomoran Dokumen, Master User, Export CSV/PDF & Sanitasi CSV Injection).
- **Domain D1 (Sales & Procurement)**: `TC-D1-01-1` s.d. `TC-D1-15-2` (Master Satuan & Konversi Multi-UoM, Skema Diskon 1 Tabel, Harga Reject, SO Reguler/Reject, Validasi 3 Zona, Approval SO, Retur $\le 24$ Jam, Laporan Penjualan & Laba Rugi, Export). Skenario laporan `reports/sales`, `reports/so-status`, dan retur sebelumnya diperbarui.
- **Domain D2 (Warehouse & Inventory)**: `TC-D2-01-1` s.d. `TC-D2-14-2` (Master Gudang, Receiving RM, Stock Ledger & Balances Row-Lock, Near-Expiry/Expired WH-RM & WH-PROD, SPBB FEFO per WO di awal PRO (`TC-D2-06-2`, `TC-D2-06-3`) & Split Batch, IR Receipt & Prioritas Konsolidasi, Return Receipt, Picking DO `do_dispatch_allocations`, Rollback & Anti Double-Submit, Export). Skenario SPBB stok kurang tetap `Released` dengan SPBB Draft diperbarui.
- **Domain D3 (Production, 30 skenario)**: `TC-D3-01-1` s.d. `TC-D3-13-2` (Master BOM RM & JASA dengan Takaran Cadangan, Master Harga Standar, PRO Tunggal/Konsolidasi/Tambahan, WO Berlevel, Rilis PRO serentak di awal & Gatekeeper QC pada tahap mulai eksekusi (`TC-D3-06-1`, `TC-D3-06-2`, `TC-D3-06-2a`) & Rework Berulang, `PROD_CONSUME` Neto & `qty_leftover`, HPP Otomatis & Snapshot, PRO Result, Export). Skenario Master BOM tiga level, mode Per Batch, reserve, WIP KG, meter utilitas, dan retur siap produksi diperbarui.
- **Domain D4 (Quality & Logistics)**: `TC-D4-01-1` s.d. `TC-D4-15-3` (IR Akhir & `hold_notes`, Release/Confirm Hold, Disposisi Reject, DO Multi-Satuan/REJ/Pengganti, `received_at`, Verifikasi Retur & IR Retur, pemeriksaan QC tiap WO, Master Parameter QC, Inspeksi QC Lini WO sebagai gatekeeper mulai eksekusi WO berikutnya (`TC-D4-15-1..3`) & Inspeksi Ulang, Export). Skenario pemeriksaan QC Master BOM, pemeriksaan QC tiap WO sesudah L3, stok DO, dan kembali ke tab daftar retur diperbarui.
- **Lintas Domain SPBB Lanjutan (BR-17)**: `TC-BR17-1`, `TC-BR17-2`, `TC-BR17-2a`, `TC-BR17-3`. Cadangan dan saldo WH-PROD dipakai sebelum SPBB Lanjutan.

---

## Lampiran C: Kontrak Integrasi Service Contract & REST API v1 Antar-Domain (33 Kontrak)

> *Catatan: Spesifikasi payload JSON, validasi HTTP status, dan pemetaan 30 relasi logis ERD v8 tercantum lengkap pada dokumen pendamping **`kontrak_api_pt_jatim_food_nusantara_v4.md`**.*

Pembaruan PR #54 sampai #57 dicatat pada kontrak yang sudah ada tanpa mengarang endpoint baru. Laporan Sales dan pemenuhan SO adalah route web `reports/sales` dan `reports/so-status`, bukan kontrak API baru.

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
| **API-04** | `GET /api/v1/sales-orders`<br>`SalesOrderQueryService::getOpenOrders()` | D1 | D3, D4 | Daftar SO Approved / Partially Delivered (multi-satuan + `*_base`). Item daftar SO terbuka untuk DO membawa `stock_fg`, `stock_fg_base`, `stock_defect`, dan `stock_defect_base`. Nilai tanpa `_base` memakai satuan pesanan dan nilai `_base` memakai PCS. Peringatan Stok Kurang hanya tampilan. |
| **API-05** | `PATCH /api/v1/sales-orders/{id}/delivery-progress`<br>`SalesOrderProgressService::adjustProgress()` | D1 | D2 | Update `qty_delivered(_base)` & status SO saat DO Out / Return Receipt. |
| **API-06** | `GET /api/v1/returns`<br>`SalesReturnQueryService::listByStatus()` | D1 | D2, D3, D4 | Daftar Retur berdasarkan status untuk QC, Gudang, Produksi, & Logistik. Retur siap produksi menerima `Approved` dan `Replacement In Progress` dengan sisa belum teralokasi. |
| **API-07** | `PATCH /api/v1/returns/{id}/status`<br>`SalesReturnStateService::updateStatus()` | D1 | D2, D4 | Update siklus status RET & realisasi barang defect/pengganti. |
| **API-08** | `GET /api/v1/inventory/warehouses`<br>`WarehouseQueryService::listWithLocations()` | D2 | D2, D3 (PPIC) | Daftar Master Warehouse (`WH-RM`, `WH-PROD`, `WH-FG`, `WH-DEFECT`) & rak secara read-only. |
| **API-09** | `GET /api/v1/inventory/rm-availability`<br>`InventoryAvailabilityService::checkRmStock()` | D2 | D3 | Cek stok RM aktif gabungan `WH-PROD` (FEFO) + `WH-RM` untuk seluruh WO saat PRO dirilis di awal. Stok kurang tetap `Released` dan SPBB Draft diterbitkan. |
| **API-10** | `POST /api/v1/inventory/spbb-requests`<br>`SpbbRequestService::createRequest()` | D2 | D3 | Buat antrean SPBB Awal per WO sekaligus saat PRO/WO dirilis di awal (selisih netto), dan SPBB Lanjutan. Kebutuhan membawa `qty_recipe`, `qty_reserve`, dan `qty_required`. Bila WH-PROD menutup 100 persen kebutuhan level, SPBB Awal level itu dapat tidak diterbitkan. |
| **API-11** | `GET /api/v1/inventory/spbb-documents`<br>`SpbbQueryService::listByWorkOrder()` | D2 | D3, D4 | Daftar SPBB beserta status `Posted` dan `qty_issued` sebagai syarat mulai eksekusi WO (`VAL-061`), acuan `parent_spbb_id`, & syarat PRO Result. |
| **API-12** | `POST /api/v1/inventory/wh-prod/consume`<br>`WhProdConsumptionService::consumeNet()` | D2 | D3 | Potong `PROD_CONSUME` FEFO setelah WO `Completed` & `LULUS` QC sebesar konsumsi neto akhir. |
| **API-13** | `POST /api/v1/inventory/qc-receipt`<br>`IrReceiptQueueService::enqueueOrPost()` | D2 | D4 | Kirim hasil IR akhir & penyelesaian Hold ke antrean Gudang. |
| **API-14** | `PATCH /api/v1/inventory/batches/{id}/reject-disposition`<br>`BatchDispositionService::markSellableReject()` | D2 | D4 | Tandai batch WH-DEFECT menjadi `SIAP_JUAL_REJECT`. |
| **API-15** | `GET /api/v1/inventory/balances`<br>`StockBalanceQueryService::getAvailableBalances()` | D2 | D1, D3, D4 | Saldo real-time satuan dasar (WH-FG per `so_id`, WH-DEFECT, WH-PROD). Saldo untuk DO membawa `stock_fg`, `stock_fg_base`, `stock_defect`, dan `stock_defect_base`. |
| **API-16** | `GET /api/v1/inventory/stock-ledger`<br>`StockLedgerQueryService::getStockCard()` | D2 | D3 (PPIC, PRD) | Riwayat mutasi IN/OUT Kartu Stok dan status umur batch dari Stock Ledger. |
| **API-17** | `GET /api/v1/inventory/return-receipts`<br>`ReturnReceiptQueryService::listPosted()` | D2 | D4 | Daftar Return Receipt Posted sebagai syarat pembuatan IR Retur. |
| **API-18** | `GET /api/v1/inventory/do-dispatch-allocations`<br>`DispatchTraceService::getByDeliveryOrder()` | D2 | D1, D4 | Jejak picking batch & rak DO untuk penelusuran IR historis retur. |
| **API-19** | `GET /api/v1/production/hpp-estimate`<br>`HppEstimateService::getLatestUnitHpp()` | D3 | D1 | Estimasi HPP real-time per unit dasar (RM + JASA) untuk Harga Normal & 3 Zona. Response membawa status BOM, `net_weight_grams`, `reserve_pct`, `qty_reserve_per_unit`, `estimated_hpp_per_unit` sebagai plafon, dan `estimated_hpp_recipe_per_unit`. Input BOM membawa `qty_input_mode` bernilai `pcs` atau `batch` dan `batch_qty` integer minimal 1. Total estimasi Perlengkapan QC dikembalikan terpisah dari HPP per PCS. |
| **API-20** | `GET /api/v1/production/hpp-summary`<br>`HppReportService::getPeriodSummary()` | D3 | D1 | Rekap HPP Total bersih berbasis snapshot untuk Laporan Laba Rugi D1. |
| **API-21** | `GET /api/v1/production/work-orders`<br>`WorkOrderQueryService::listByFilter()` | D3 | D2, D4 | Daftar seluruh WO `Released` di awal untuk antrean SPBB per WO (D2), WO menunggu pemeriksaan QC (D4), & antrean QC Lini (D4). WO membawa `output_uom`, `output_item_name`, `qty_recipe`, `qty_reserve`, dan `qty_required`. |
| **API-22** | `PATCH /api/v1/production/work-orders/{id}/qc-status`<br>`WorkOrderQcGateService::updateQcStatus()` | D3 | D4 | Update `work_orders.qc_status` (`LULUS`/`TIDAK_LULUS` $\rightarrow$ `Rework`) sebagai gatekeeper mulai eksekusi WO berikutnya & PRO Result. Payload membawa qc_consumables berisi qty terpakai nyata dari QC Inspector. |
| **API-23** | `PATCH /api/v1/production/work-orders/{id}/spbb-sync`<br>`WorkOrderMaterialSyncService::syncPostedSpbb()` | D3 | D2 | Sinkronisasi SPBB Posted sebagai pembuka kesiapan mulai eksekusi WO (`VAL-061`) & akumulasi biaya SPBB Lanjutan ke HPP PRO. |
| **API-24** | `GET /api/v1/production/pro/{id}/so-allocations`<br>`ProAllocationService::getOrderedAllocations()` | D3 | D2 | Daftar alokasi SO terurut `priority_order` untuk distribusi IR Receipt. |
| **API-25** | `PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment`<br>`ProAllocationService::recordFulfillment()` | D3 | D2 | Update `qty_fulfilled` pada `pro_so_allocations` setelah IR Receipt. |
| **API-26** | `GET /api/v1/production/pro-results`<br>`ProResultQueryService::listPendingQc()` | D3 | D2, D4 | Daftar dan detail PRO Result (`Pending QC` / `Inspected`) sebagai antrean QC Akhir (D4) & acuan IR Receipt (D2). |
| **API-27** | `PATCH /api/v1/production/pro-results/{id}/status`<br>`ProResultService::markInspected()` | D3 | D4 | Ubah status `pro_results` dari `Pending QC` menjadi `Inspected`. |
| **API-28** | `POST /api/v1/qc/pro-results`<br>`QcQueueService::registerProResult()` | D4 | D3 | Kirim PRO Result berstatus `Pending QC` ke antrean inspeksi akhir D4. |
| **API-29** | Nomor cadangan, endpoint tidak tersedia pada implementasi saat ini | D4 | - | Nomor dipertahankan agar penomoran kontrak lain tidak bergeser. Antrean pemeriksaan QC memakai daftar WO API-21, detail WO untuk form inspeksi termasuk qc_consumables tanpa harga memakai detail WO pada keluarga API-21, dan riwayat serta pencatatan inspeksi memakai API-30. |
| **API-30** | `GET /api/v1/qc/wo-inspections`<br>`WoQcInspectionQueryService::listByWorkOrder()` | D4 | D3 (PPIC, PRD) | Riwayat inspeksi QC in-process per lini WO (`QCI-YYYYMM-XXXX`) beserta rincian parameter & temuan. Riwayat membawa qc_consumables per inspeksi tanpa harga. |
| **API-31** | `GET /api/v1/qc/inspection-reports`<br>`InspectionReportQueryService::listOrGetEvidence()` | D4 | D1, D2 | Daftar antrean IR & Hold Resolution siap posting (D2) serta detail Dokumen Bukti IR historis (D1). |
| **API-32** | `GET /api/v1/delivery-orders`<br>`DeliveryOrderQueryService::listByStatus()` | D4 | D1, D2 | Daftar DO Siap Kirim (D2) dan DO Diterima beserta `received_at` (D1). Data item daftar SO terbuka untuk DO membawa `stock_fg`, `stock_fg_base`, `stock_defect`, dan `stock_defect_base`. Nilai tanpa `_base` memakai satuan pesanan dan nilai `_base` memakai PCS. Peringatan Stok Kurang hanya tampilan. |
| **API-33** | `PATCH /api/v1/delivery-orders/{id}/status`<br>`DeliveryOrderDispatchService::markDispatched()` | D4 | D2 | Ubah status DO dari `Siap Kirim` menjadi `Kirim` saat Barang Keluar DO. |
