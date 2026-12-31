# PT Jatim Food Nusantara
## Produksi Snack Kentang
### Enterprise Supply Chain Management (SCM) & Production Management System
#### Software Requirements Specification (SRS)

| **Prepared by** | **Tim Magang IT** |
| --- | --- |
| **Prepared for** | **Manajemen PT Jatim Food Nusantara** |
| **Date Submitted** | **16 Desember 2026** |
| **Document Number** | **SRS-SCMPROD-001** |
| **Version** | **v13** |
| **Revised from** | **v12** |
| **Last Updated** | **28 Desember 2026** |
| **Creation Date** | **7 Desember 2026** |
| **Cakupan Dokumen** | **32 UC, 77 FR, 28 NFR, 39 BR, 177 test case, 55 tabel** |

### Catatan Revisi v13 (dari v12), 28 Desember 2026

| **Bagian yang Direvisi** | **Revisi** |
| --- | --- |
| **Autentikasi & RBAC** | Menambah TOTP, Remember-Me, atur ulang kata sandi, Single Active Session, Idle Lock Screen, Master Role dinamis; recovery code khusus Admin (FR-SYS-09 sampai FR-SYS-12). |
| **Lintas domain** | Menambah tema 3 mode, 3 locale, notifikasi real-time, verifikasi dokumen PDF; ekspor Excel diganti Excel (.xlsx) dan PDF (FR-SYS-13 sampai FR-SYS-15). |
| **D1: Harga & approval** | Menghapus Auto-Cap dan Hard Block; approval berjenjang, alasan non-profit zona Bahaya; Manager Sales menjadi Manager Sales. |
| **D1: Kredit & pembayaran** | Menambah batas kredit permanen/sementara, termin 14 hari, DP, pelunasan DO, dan konfirmasi pembayaran. |
| **D1: Retur** | Blokir 24 jam diganti tampilan durasi; minimal 1.000 PCS; batas kumulatif 20% dengan catatan pengecualian. |
| **D2: Gudang & SPBB** | SPBB Awal berstatus Requested; tipe SPBB hanya AWAL dan LANJUTAN. |
| **D3: Produksi** | PPIC memilih versi default Master BOM; tanpa WAITING_QC dan WO-QC; LPG satuan BAR; alasan selisih wajib; harga hanya untuk PPIC. |
| **D4: QC & Pengiriman** | Parameter IR dinamis dari qc_parameters; alamat kirim read-only dan PIC customer; DO nonaktif bila stok 0. |
| **Di luar revisi ini** | ERD, Data Dictionary, dan gambar belum diperbarui. |

### Catatan Revisi 22 Desember 2026: Batch BTH-PRO, variansi hasil dan pemeriksaan QC tiap WO, cadangan WH-PROD, export D3, warna nomor dokumen, Master BOM versi baru, dan data contoh realistis

Perlengkapan QC di dalam tiap tahap L1, L2, dan L3 juga diselaraskan pada revisi ini.

| **Bagian yang Direvisi** | **Revisi** |
| --- | --- |
| **Batch produksi BTH-PRO dan sub-batch reject** | Nomor batch produksi BTH-PRO dibuat saat WO pertama pada PRO dirilis dan dicatat pada production_orders.batch_number beserta batch_started_at. Formatnya BTH-PRO-YYYYMM-XXXXXX. Nomor yang sama dipakai pada PRO, seluruh WO, PRO Result, IR, IR Receipt, dan batch gudang hasil yang diterima di WH-FG sampai penelusuran pengiriman, sehingga batch tidak berganti nomor di tengah jalan. Bagian reject memakai sub-batch turunan dengan akhiran -RJ, contoh BTH-PRO-202612-000012-RJ. Batch reject tertelusur ke batch induknya melalui batches.parent_batch_id dan ke PRO melalui batches.pro_id. Nilai batches.batch_kind membedakan STANDARD untuk batch biasa, GOOD untuk hasil yang diterima, dan REJECT untuk sub-batch reject. |
| **Variansi hasil, disposition QC, dan berat sampel** | Hasil jadi, pemeriksaan QC, dan berat sampel. Target dan hasil tidak harus sama. Target L1 dan L2 dalam KG dan target L3 dalam PCS adalah sasaran, bukan nilai yang dipaksa sama dengan hasil. Production Staff mencatat hasil jadi aktual pada qty_output, yang boleh kurang atau lebih dari target, beserta alasan selisih pada variance_reason bila hasil jadi berbeda dari target. QC Inspector memeriksa seluruh hasil jadi batch pada tiap WO. Hasil pemeriksaan hanya lulus atau tidak lulus untuk seluruh batch tahap itu. Bila lulus, semua hasil jadi tahap itu lanjut ke tahap berikutnya. Bila tidak lulus, semua hasil tahap itu dikerjakan ulang (Rework) memakai cadangan WH-PROD, lalu diperiksa ulang sampai lulus. Reject hanya ditentukan pada Inspection Report akhir melalui qty accepted, hold, dan rejected, dan qty rejected masuk stok WH-DEFECT. Pada L3, QC Inspector mencatat berat sampel minimum sample_weight_min_g dan berat sampel rata-rata sample_weight_avg_g dalam gram. Berat sampel minimum standar adalah 100 gram sesuai berat bersih FG, rata-rata tidak boleh lebih kecil dari minimum. Berat sampel minimum di bawah standar tetap dicatat dan tidak mengubah hasil QC pilihan QC Inspector, lulus tetap lulus dan tidak lulus tetap tidak lulus. |
| **Cadangan WH-PROD, rework, dan SPBB Lanjutan** | Cadangan Rework bahan fisik dialokasikan sejak awal di WH-PROD dan ditampilkan sebagai cadangan awal qty_reserve, cadangan terpakai qty_reserve_used, dan cadangan sisa yaitu qty_reserve dikurangi qty_reserve_used. Rework memakai cadangan WH-PROD yang masih ada secara langsung tanpa persetujuan PPIC. SPBB Lanjutan hanya boleh diajukan bila cadangan item yang diminta sudah habis, dan backend menolak pengajuan selama cadangan masih tersisa. Pengajuan SPBB Lanjutan wajib menyertakan alasan kenapa bahan yang sudah dilebihkan habis, terhubung ke SPBB Awal sebagai parent_spbb_id, dan memicu notifikasi ke PPIC serta Gudang. PPIC menerima notifikasi dan memantau, bukan memberi persetujuan sebelum rework berjalan. |
| **Pemeriksaan QC tiap WO** | WO hanya terdiri dari L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan. Sesudah Production Staff menyelesaikan satu tahap dan mencatat hasil jadi aktual, QC Inspector memeriksa seluruh hasil jadi batch tahap itu. Tahap berikutnya hanya dibuka sesudah tahap sebelumnya lulus QC. Bila tidak lulus, seluruh hasil tahap itu masuk Rework memakai cadangan WH-PROD dan diperiksa ulang sampai lulus. Sesudah L3 lulus QC, qty PRO Result sama dengan hasil jadi L3 yang lulus itu. |
| **Export D3 Excel dan PDF** | Export D3 dalam format Excel dan PDF hanya tersedia untuk dua laporan, yaitu Laporan Produksi dan HPP serta Laporan Pemakaian Bahan. Export dokumen operasional D3 dihapus, jadi tidak ada export operasional D3 di luar dua laporan tersebut. Nama file memuat jenis laporan, periode filter, lalu tanggal, jam, menit, dan detik waktu file dibuat dalam WIB, contoh Laporan_Produksi_Hpp_Periode_2026-12-01_sampai_2026-12-22_Dibuat_2026-12-22_09-38-30_WIB.Excel dan Laporan_Pemakaian_Bahan_Baku dengan pola yang sama untuk PDF. Isi file adalah data laporan nyata sesuai filter aktif, bukan contoh atau data kosong. Laporan Produksi dan HPP memuat antara lain nomor PRO, batch, target, qty hasil L3 yang lulus QC, selisih dari target, alasan selisih, rincian HPP, total HPP, dan HPP per qty hasil. Laporan Pemakaian Bahan memuat antara lain nomor WO, nomor PRO, batch, tahap, item, takaran resep, cadangan awal, cadangan terpakai, cadangan sisa, pemakaian dari WH-PROD, sisa akhir, meter utilitas, dan qty terpakai. Kolom biaya pada Laporan Pemakaian Bahan hanya tampil bagi peran yang berhak melihat nilai keuangan, sedangkan Production Staff menerima laporan qty tanpa biaya dan tanpa HPP. |
| **Warna nomor dokumen D3** | Warna nomor dokumen D3 dibedakan agar mudah dikenali. Nomor IRR memakai latar badge #462C7D dengan teks putih. Nomor WO memakai latar badge #FE8504 dengan teks gelap #1F1300 agar tetap terbaca. Nomor BATCH memakai latar badge #533416 dengan teks putih. Kombinasi latar dan teks tersebut dipilih agar kontras dan nomor tetap jelas dibaca. |
| **Master BOM versi baru** | Versi Master BOM yang sudah ada tidak diedit di tempat. Perubahan resep dilakukan lewat aksi Buat Versi Baru yang menyalin versi sumber menjadi versi baru berstatus WAITING_QC dan is_active false, sedangkan versi lama tetap utuh dan tetap dipakai sampai versi baru diaktifkan. Daftar Master BOM hanya menampilkan kolom Dibuat dan tidak menampilkan kolom Diperbarui, karena versi tidak berubah sesudah dibuat. PPIC memeriksa kelayakan versi L1 sampai L3 yang menunggu aktivasi lalu menjadikannya Default Aktif. Status internal versi itu WAITING_QC dengan label Menunggu Aktivasi. |
| Data contoh realistis | Data contoh atau seeder dibuat realistis dengan sedikit keadaan nyata yang mudah ditunjukkan. Master BOM tetap banyak, yaitu 22 versi Master BOM untuk beragam varian dan riwayat versi. Data transaksi produksi dibuat ringkas, yaitu 12 PRO dan 36 WO, dengan keadaan nyata seperti PRO selesai, PRO sedang berjalan di L2, PRO rework L2 memakai cadangan WH-PROD, PRO menunggu bahan, dan PRO siap PRO Result dengan selisih kecil dari target. PRO aktif yang belum sampai L3 menunjukkan tahap yang sedang berjalan dan status QC tahap itu. Jumlah ringkas ini membuat demo mudah ditelusuri tanpa mengorbankan kelengkapan Master BOM. |
| Konsep QC dan jumlah tabel | WO hanya L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan. Master BOM hanya L1 sampai L3, PPIC mengisi ketiga level itu, dan versi yang sudah ada tidak diedit di tempat melainkan dibuat versi baru. QC Inspector memeriksa tiap WO dengan hasil lulus atau tidak lulus untuk seluruh batch tahap itu. Bila lulus semua hasil jadi lanjut, bila tidak lulus semua hasil tahap itu dikerjakan ulang memakai cadangan WH-PROD lalu diperiksa ulang sampai lulus. Reject hanya pada Inspection Report akhir. PPIC hanya memantau PRO, WO, status QC, dan HPP, sedangkan Production Staff tidak melihat HPP atau harga. Kelebihan hasil yang diterima IR masuk stok bebas WH-FG dengan batch yang sama. Data Dictionary Lampiran A memuat 55 tabel dengan rincian Core 13, D1 8, D2 14, D3 9, dan D4 11. |
| Test case D3 diringkas | Skenario test case D3 diringkas dari 37 menjadi 30 dengan menggabungkan skenario yang tumpang tindih, yaitu snapshot dan HPP historis, validasi konsolidasi, validasi eksekusi WO, penolakan PRO Result, dan nilai sisa bahan pada HPP aktual, serta menghapus skenario snapshot dan utilitas yang isinya sudah tercakup skenario lain. Langkah dan hasil uniknya dipindahkan ke skenario gabungan. Gate QC berurutan dan menunggu SPBB tetap dipisah. Total test case menjadi 177 skenario. |
| Perlengkapan QC di dalam tiap tahap | Perlengkapan QC ada sebagai bagian kecil di dalam tiap tahap L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan, bukan level tersendiri. PPIC mengisi takaran standar per pemeriksaan atau per batch beserta cadangan qty tetap, dan mengelola harga standar item QC. Saat PRO dirilis kebutuhan itu ikut snapshot WO dan SPBB Awal dari WH-RM ke WH-PROD, tidak dikali qty target. QC Inspector satu-satunya yang mencatat qty terpakai nyata saat inspeksi. Pemakaian mengurangi WH-PROD secara FEFO dan tercatat per inspeksi dan batch produksi. Pemeriksaan ulang memakai cadangan yang ada. SPBB Lanjutan hanya diajukan bila cadangan dan sisa alokasi habis, wajib alasan, memberi notifikasi ke PPIC, dan tidak perlu persetujuan PPIC. HPP memakai qty terpakai nyata dikali snapshot harga. Sisa yang layak tetap di WH-PROD. Production tidak mengisi pemakaian Perlengkapan QC dan tidak melihat harga atau HPP. Data Dictionary Lampiran A kini memuat tabel wo_qc_consumable_usages pada D4 dan payment_confirmations pada D1 sehingga jumlahnya 55 tabel dengan rincian Core 13, D1 8, D2 14, D3 9, dan D4 11. Gambar ERD dan gambar alur 5.4 tidak diganti pada revisi teks ini. Jumlah kontrak tetap 33. Test case D3 tetap 30 dan total test case tetap 177. |

| **Bagian yang Direvisi** | **Revisi** |
| --- | --- |
| **Master BOM tiga level dan mode input (1.2, 1.4, 2.2, 2.3, FR-D3-01, FR-D3-02b, UC-06, UC-20, VAL-030 sampai VAL-033a, Lampiran A, Lampiran C)** | PPIC Manager mengisi Level 1 Penggorengan, Level 2 Pembumbuan, dan Level 3 Pengemasan dengan Mode Input Takaran Per 1 PCS atau Per Batch. Mode Per Batch dibagi batch_qty dan disimpan sebagai qty_per_unit per 1 PCS. Nilai qty_input_mode persis pcs atau batch dan batch_qty adalah integer minimal 1. Buat baru dan Buat Versi Baru Master BOM menghasilkan status WAITING_QC, versi lama tidak diedit di tempat dan tetap utuh dan is_active false tanpa opsi lewati tunggu QC. QC Inspector menerima notifikasi Master BOM Menunggu Aktivasi, menjadikan versi L1 sampai L3 itu Default Aktif berstatus ACTIVE dan is_active true. Versi aktif lama untuk FG yang sama menjadi INACTIVE dan is_active false. |
| **Takaran resep dan cadangan Rework (1.4, 2.2, FR-D3-01, FR-D3-03, FR-D3-06 sampai FR-D3-09, FR-D3-11, UC-06, UC-12, UC-13, UC-14, VAL-033a, VAL-068a, Lampiran A, Lampiran B, Lampiran C)** | Aturan takaran langsung dilebihkan diganti pemisahan eksplisit. bom_items.qty_per_unit adalah takaran resep murni, reserve_pct adalah persen cadangan 0 sampai 100, dan qty_reserve_per_unit adalah hasil kali keduanya dibagi 100. Item JASA selalu 0 persen. Snapshot menyimpan qty_recipe sebagai Takaran Masak, qty_reserve sebagai Cadangan Rework, dan qty_required sebagai total keduanya. Detail BOM menampilkan Plafon HPP per PCS dan HPP Resep Murni per PCS. Detail WO menampilkan Takaran Masak, Cadangan Rework, dan Total Dialokasikan secara terpisah. |
| **Satuan output WIP dan FG (1.4, 2.2, FR-D1-01, FR-D3-03, FR-D3-04, FR-D3-07, FR-D3-10, UC-11, UC-12, UC-14, VAL-059, VAL-063, VAL-070, Lampiran A, Lampiran C)** | items.net_weight_grams menyimpan berat bersih FG dengan nilai data lama dan fallback 100,00 gram. work_orders.output_uom dan output_item_name membedakan output L1 dan L2 dalam KG sebagai WIP-L1 Keripik Kentang Tawar dan WIP-L2 Keripik Kentang Berbumbu, sedangkan L3 dan PRO Result tetap PCS bilangan bulat. Target L1 dan L2 sama dengan qty target PRO dalam PCS dikali net_weight_grams dibagi 1000. |
| **Rilis SPBB Awal dan stok kurang (2.2, FR-D2-06, FR-D2-08, FR-D3-05, FR-D3-06, UC-11, UC-12, UC-16, VAL-060 sampai VAL-062, VAL-081, Lampiran B, Lampiran C)** | Rilis SPBB Awal dilakukan sekaligus untuk L1, L2, dan L3. Bila stok WH-RM kurang, WO tetap Released dan SPBB Draft tetap diterbitkan ke Gudang agar item Stok Kurang atau Stok Kosong terlihat dan dapat ditindaklanjuti dengan tombol + Terima / Restok RM. Bila kebutuhan level sudah 100 persen tertutup saldo WH-PROD, SPBB Awal level itu tidak diterbitkan. Gate eksekusi tetap berlaku bila SPBB Awal diterbitkan dan belum Posted, dan PROD_CONSUME tetap dicatat saat WO selesai dan lulus QC. |
| **Retur, laporan Sales, dan stok DO (2.2, 2.3, FR-D1-10, FR-D1-11, FR-D1-13, FR-D1-14, FR-D3-12, FR-D4-06, FR-D4-07, UC-11, UC-24, UC-26, VAL-049, VAL-109, VAL-110, Lampiran B, Lampiran C)** | Daftar retur siap produksi menerima status Approved dan Replacement In Progress selama masih ada sisa qty yang belum dialokasikan ke PRO. Form retur mengurangi qty terkirim dengan retur sebelumnya pada item DO yang sama. Laporan penjualan reports/sales dan laporan status pemenuhan SO reports/so-status tersedia untuk sales, Manager Sales, manajemen, dan admin_master dengan filter yang ditetapkan, tanpa export baru. Item daftar SO terbuka untuk DO membawa stock_fg, stock_fg_base, stock_defect, dan stock_defect_base. Nilai tanpa _base memakai satuan pesanan dan nilai _base memakai PCS. Form DO menampilkan Stok Tersedia dan peringatan tampilan Stok Kurang. |
| **pemeriksaan QC tiap WO dan validasi input (2.2, FR-D3-07, FR-D4-12, FR-D4-15, UC-12, UC-20, UC-32, VAL-002, VAL-063, VAL-098, VAL-136, Lampiran B, Lampiran C)** | Pemeriksaan QC dilakukan pada tiap WO L1, L2, dan L3 sesudah tahap itu selesai. Hasilnya lulus atau tidak lulus untuk seluruh batch tahap itu, dan tahap berikutnya hanya dibuka sesudah tahap sebelumnya lulus. Utilitas JSA-LST-01 KWH, JSA-AIR-01 M3, dan JSA-GAS-01 BAR memakai meter kumulatif dengan Meter Akhir lebih besar atau sama dengan Meter Awal dan pemakaian sama dengan selisihnya. Meter awal tahap berikutnya disarankan dari meter akhir tahap sebelumnya. Input desimal standar memakai langkah 0,01 dan field PCS atau satuan hitung dikunci bilangan bulat. Input Tarif Overhead Utilitas Preset dihilangkan dari form Master BOM karena utilitas diinput sebagai item JASA. |
| **Pemetaan, test case, kontrak, dan gambar alur (Bab 5.4, Bab 7, Lampiran A, Lampiran B, Lampiran C)** | Pemetaan requirement, ringkasan test case, Data Dictionary, dan kontrak integrasi diselaraskan tanpa menambah atau menghapus test case. Teks alur 5.4 diperbarui di sekitar gambar. Cakupan sinkronisasi tetap PR #54 sampai #57. Gambar activity diagram pada SRS tidak diganti pada revisi ini dan tetap perlu diekspor ulang lalu dimasukkan manual sesudah file diagram diperbarui. |

### Catatan Revisi v12 (dari v11): Rilis PRO serentak, antrean SPBB seluruh WO di awal (per WO), dan pemisahan gatekeeper QC ke tahap eksekusi

| **Bagian yang Direvisi** | **Revisi** |
| --- | --- |
| **Alur Rilis PRO & SPBB Awal (2.2, FR-D2-06, FR-D2-08, FR-D3-05, FR-D3-06, UC-11, UC-12, UC-16)** | Pembuatan 1 PRO membentuk seluruh WO (L1, L2, L3) berstatus Draft. Saat Production Staff merilis PRO/seluruh WO di awal, sistem mengecek stok RM gabungan (WH-PROD + WH-RM) seluruh WO sekaligus (alokasi sisa aktif WH-PROD berurutan L1 -> L2 -> L3 dalam 1 DB Transaction), mengubah WO yang stoknya cukup menjadi Released (kurang -> Pending Material), dan langsung menampilkan antrean SPBB Awal seluruh WO ke Gudang untuk dikirim per WO ke WH-PROD. |
| **Gatekeeper QC Berpindah ke Tahap Eksekusi (FR-D3-06, FR-D4-15\*, UC-12, UC-32, VAL-061, BR-18c, BR-18d)** | Inspeksi QC in-process (UC-32) tetap wajib di setiap lini WO (L1, L2, L3), tetapi pemblokirannya dipindahkan dari aksi Release WO ke aksi Mulai Eksekusi (In Progress) WO tahap berikutnya dan input PRO Result. kebutuhan seluruh WO diterbitkan ke Gudang sejak awal, sementara pengerjaan tetap berjalan berjenjang (L1 -> QC L1 LULUS -> mulai L2 -> QC L2 LULUS -> mulai L3 -> QC L3 LULUS -> mulai pemeriksaan QC tiap WO -> QC pemeriksaan QC tiap WO LULUS -> PRO Result). |
| **pemeriksaan QC tiap WO (FR-D4-12\*, UC-20, VAL-098)** | Antrean pemeriksaan QC berisi WO L1, L2, dan L3 yang sudah selesai dikerjakan dan menunggu hasil QC Inspector. |
| **Diagram Alur Kerja (5.4) & Kontrak API (Lampiran C)** | Narasi alur kerja (5.4.4, 5.4.8, 5.4.9) dan kontrak API-06, API-07, API-16, API-17, serta API-23 diselaraskan agar seluruh WO dirilis dan diproses SPBB per WO di awal, sementara gatekeeper QC menahan transisi Released -> In Progress tahap berikutnya. |
| **Validasi, Business Rules & Test Case (Bab 6, 7, Lampiran B)** | Penyesuaian VAL-060, VAL-061, VAL-062, VAL-081, BR-18c, BR-18d, serta skenario uji TC-D2-06-2, TC-D2-06-3, TC-D3-06-1, TC-D3-06-2, TC-D3-06-2a, dan TC-D4-15-1..3. |
| **Pembersihan Duplikasi Redaksi & Konsistensi ERD (55 Tabel)** | Membersihkan duplikasi paragraf sisa v11 pada FR-D3-07, FR-D3-08, UC-12, UC-14, dan TC-D3-04-2. Struktur 55 tabel dan relasi ERD v8 tetap utuh tanpa perubahan kolom atau constraint. |

## 1. Pendahuluan

### 1.1 Tujuan Dokumen

Dokumen Spesifikasi Kebutuhan Perangkat Lunak (Software Requirements Specification, SRS) ini mendeskripsikan kebutuhan fungsional, kebutuhan nonfungsional, dan perilaku sistem dari Enterprise Supply Chain Management (SCM) & Production Management System milik PT Jatim Food Nusantara. Dokumen ini menerjemahkan kebutuhan bisnis pada Business Requirements Document (BRD) versi 1.1 menjadi spesifikasi yang dapat dirancang, dikembangkan, dan diuji.

Dokumen ini menjadi acuan bersama bagi tim pengembang, penguji, dan pihak perusahaan dalam memahami batas serta perilaku sistem yang dibangun. Dokumen ini juga menjadi dasar penyusunan desain sistem, skenario pengujian, dan evaluasi hasil pengembangan.

### 1.2 Ruang Lingkup Produk

Produk yang dispesifikasikan bernama **Sistem SCM & Production PT Jatim Food Nusantara**. Sistem berbasis web ini mengintegrasikan proses Make-to-Order (MTO) produksi snack kentang secara end-to-end, mulai dari Sales Order, produksi, pengendalian mutu (QC), pergudangan, pengiriman, hingga retur dan penggantian barang. Sistem dibangun sebagai prototype/MVP terbatas yang teruji dan terdokumentasi, bukan sistem siap go-live produksi.

Sistem mencakup empat domain berikut.

1. D1, Sales & Procurement: master satuan, konversi satuan jual (Pack/Dus/Karton/Pallet), customer dan item terpadu (FG, RM, JASA, QC_CONSUMABLE), batas kredit, konfirmasi pembayaran, skema diskon bertingkat (1 tabel), harga khusus Reject, Sales Order (Reguler dan Reject), retur penjualan, Laporan Penjualan dan Laba Rugi, ekspor laporan/master/dokumen (Excel/PDF), Auth/RBAC, serta Master Log Activity.<br>
2. D2, Warehouse & Inventory: Receiving bahan baku, Batch/Lot dan expired_date, monitoring umur stok, SPBB dengan prioritas FEFO, IR Receipt, Return Receipt, pengeluaran barang untuk DO, Stock Ledger, dan Kartu Stok.<br>
3. D3, Production: Master Harga Standar Item (RM, JASA utilitas listrik, air, gas, dan Perlengkapan QC dalam satu tabel item_standard_costs), Master BOM per level (bahan baku fisik RM yang takaran resep murni dan cadangan Rework dicatat terpisah, utilitas JASA, dan Perlengkapan QC dalam satu tabel bom_items), item JASA utilitas, Production Order (PRO), Work Order (WO) berlevel dengan gatekeeper kelulusan QC setiap lini, perhitungan HPP beserta snapshot-nya (wo_bom_snapshots), dan PRO Result. Di dalam tiap tahap Master BOM ada bagian kecil Perlengkapan QC dengan takaran per pemeriksaan atau per batch.<br>
4. D4, Quality & Logistics: Master Parameter QC (qc_parameters), inspeksi QC in-process wajib di setiap lini WO (L1, L2, dan L3), Inspection Report akhir dengan parameter dinamis (contoh: Kode Produksi & Label Kemasan: Sesuai/Tidak Sesuai, serta Deteksi Benda Asing / Metal Detector: Lulus/Terdeteksi), penyelesaian Hold, disposisi barang Reject, Delivery Order (Reguler, Reject, dan Pengganti sesuai satuan pesanan), pencatatan received_at, serta verifikasi retur. QC Inspector juga satu-satunya yang mencatat qty terpakai nyata Perlengkapan QC saat inspeksi tiap WO.<br>

Manfaat yang diharapkan: (a) margin penjualan terjaga melalui Pengaman HPP 3 Zona; (b) stok dapat ditelusuri per Batch/Lot dan dikeluarkan dengan prinsip FEFO sehingga dead stock berkurang; (c) HPP dihitung otomatis per level dan tersimpan sebagai snapshot historis; (d) barang Hold dan Rejected tidak bercampur dengan stok jual reguler; (e) seluruh aktivitas tercatat dalam audit trail terpusat; (f) laporan, daftar data master, serta dokumen operasional (SPBB, IR, dan DO/surat jalan) dapat diekspor ke format Excel dan/atau PDF sesuai hak akses peran dan tercatat dalam audit trail. Revisi 17 Desember 2026 menyelaraskan Master BOM tiga level, pemisahan resep dan cadangan Rework, output WIP KG, rilis SPBB stok kurang, laporan Sales, stok DO, dan gate inspeksi pemeriksaan QC tiap WO.

Hal-hal yang berada di luar ruang lingkup sistem ini antara lain modul PR/PO (backlog fase 2), PPN/PPh, invoicing dan modul piutang penuh, pembatalan SO, Incoming QC, stock opname, penjadwalan kapasitas mesin, perhitungan biaya tenaga kerja, scrap disposal, serta manajemen armada pengiriman. Perbaikan WO yang gagal QC (Rework) memakai cadangan Rework yang dialokasikan dari Master BOM masuk dalam cakupan sistem. Perubahan Master BOM tidak lagi memakai opsi lewati tunggu QC dan tidak memakai input Tarif Overhead Utilitas Preset pada form.

### 1.3 Target Pembaca dan Gambaran Dokumen

**Tabel 1.1 Target Pembaca Dokumen**

| Pembaca | Kepentingan terhadap Dokumen | Bagian yang Dianjurkan |
| --- | --- | --- |
| Tim pengembang (D1 sampai D4) | Memahami fungsi, batasan, dan aturan sistem sebagai dasar perancangan dan implementasi | Seluruh bab |
| Penguji (QA) | Menyusun skenario dan kasus uji berdasarkan kebutuhan dan perilaku sistem | Bab 3, 4, dan 5 |
| Pembimbing dan pihak perusahaan | Memastikan kebutuhan bisnis telah tercakup dan disetujui | Bab 1, 2, dan 5 |
| Pengguna akhir (calon pengguna sistem) | Memahami peran dan hak akses masing-masing | Bab 2 dan 5 |

Dokumen ini disusun dalam tujuh bab dan dua lampiran dengan urutan sebagai berikut.

- Bab 1 Pendahuluan: tujuan, ruang lingkup produk, target pembaca, serta definisi istilah.<br>
- Bab 2 Deskripsi Umum: perspektif produk, fungsi produk, serta aktor beserta matriks hak aksesnya.<br>
- Bab 3 Kebutuhan Fungsional: daftar fungsi yang wajib disediakan sistem per modul.<br>
- Bab 4 Kebutuhan Nonfungsional: keamanan, integritas data, keandalan, arsitektur, kegunaan, kinerja, serta pengujian dan dokumentasi.<br>
- Bab 5 Kebutuhan Perilaku Sistem: use case diagram dan daftar use case.<br>
- Bab 6 Aturan Validasi Input dan Pesan Kesalahan: daftar aturan validasi sisi server beserta pesan kesalahan baku.<br>
- Bab 7 Pemetaan Requirement: matriks ketertelusuran kebutuhan fungsional (FR), use case (UC), aturan bisnis (BR), fitur, dan skenario pengujian.<br>
- Lampiran A ERD dan Data Dictionary: diagram relasi entitas (55 tabel), kamus data, serta peta lengkap alur tabel dan mutasi stok.<br>
- Lampiran B Test Case: skenario pengujian fungsional dan aturan bisnis beserta langkah uji dan hasil yang diharapkan.<br>

### 1.4 Definisi, Akronim, dan Singkatan

**Tabel 1.2 Definisi, Akronim, dan Singkatan**

| Istilah | Definisi |
| --- | --- |
| SRS | Software Requirements Specification, dokumen spesifikasi kebutuhan perangkat lunak |
| BRD | Business Requirements Document, dokumen kebutuhan bisnis yang menjadi dasar SRS ini |
| MVP | Minimum Viable Product, prototype terbatas yang teruji dan terdokumentasi |
| MTO | Make-to-Order, produksi baru dimulai setelah SO disetujui |
| SCM | Supply Chain Management |
| FG | Finished Goods, barang jadi (snack kentang) |
| RM | Raw Material, bahan baku |
| SO | Sales Order, pesanan penjualan (SO-YYYYMM-XXXX) |
| SO-REJ | Sales Order khusus penjualan barang Reject (SO-REJ-YYYYMM-XXXX) |
| RET | Form Pengajuan Retur berbasis DO (RET-YYYYMM-XXXX) |
| RR | Return Receipt, penerimaan fisik barang retur defect ke WH-DEFECT (RR-YYYYMM-XXXX) |
| PRO | Production Order, perintah produksi dari satu SO atau konsolidasi beberapa SO |
| PRO Tambahan | PRO untuk barang pengganti retur Approved atau Replacement In Progress yang masih mempunyai sisa belum teralokasi, atau untuk sisa SO. |
| PRO Result | Hasil akhir produksi berstatus Pending QC setelah seluruh WO Completed dan lulus QC |
| WO | Work Order, perintah kerja per level produksi (L1 Penggorengan, L2 Pembumbuan, L3 Pengemasan) |
| pemeriksaan QC tiap WO | Pemeriksaan QC Inspector pada WO L1, L2, dan L3 sesudah tahap itu selesai. Hasilnya lulus atau tidak lulus untuk seluruh batch tahap itu. |
| BOM | Resep standar produk jadi yang disusun tiga level. PPIC Manager mengisi Level 1 Penggorengan, Level 2 Pembumbuan, dan Level 3 Pengemasan. PPIC menjadikan versi Master BOM yang dipakai melalui aksi Jadikan Default. Versi lama tidak diubah; perubahan resep dibuat sebagai versi baru. Production Staff dapat memilih versi BOM non-default saat membuat PRO baru, hanya untuk pesanan khusus, dengan alasan wajib yang tercatat. BOM tidak menunggu pemeriksaan QC, dan versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. |
| HPP | Biaya produksi per unit dari material dan item JASA utilitas tanpa tenaga kerja. Detail BOM membedakan Plafon HPP per PCS yang termasuk cadangan dan HPP Resep Murni per PCS. HPP aktual memakai pemakaian material dan meter utilitas aktual. |
| item JASA utilitas | Istilah lama. Input Tarif Overhead Utilitas Preset tidak dipakai pada form Master BOM. Utilitas diinput sebagai item JASA dan overhead_utility_rate adalah kolom legacy yang tidak digunakan UI. |
| Master Item Terpadu & Item Lain-Lain (Tipe JASA) | Master identitas item tunggal pada tabel items (FG, RM, JASA, QC_CONSUMABLE). Item lain-lain/utilitas (listrik, air, gas) menggunakan item_type = JASA tanpa kolom harga, bersifat non-inventori (tidak masuk gudang WH-RM/SPBB/Stock Ledger), dan langsung masuk perhitungan BOM & HPP D3 |
| Master Harga Standar Item (RM, JASA, dan Perlengkapan QC) | Master harga/tarif standar per satuan dasar untuk bahan baku (RM) sekaligus utilitas/jasa (JASA: listrik, air, gas) dalam satu tabel item_standard_costs (menggantikan rm_standard_prices & overhead_standard_rates), dikelola pada UC-30 |
| Snapshot HPP | Salinan takaran resep, cadangan Rework, harga standar, dan data biaya pada PRO atau WO saat transaksi dibuat. Snapshot menyimpan qty_recipe, qty_reserve, dan qty_required agar HPP historis tidak berubah. |
| Floor Price | Batas bawah harga jual = HPP per Unit × (1 + Margin Minimum), dengan Margin Jual Standar ≥ Margin Minimum |
| Pengaman HPP 3 Zona | Validasi harga netto terhadap HPP dan Floor Price: Zona Aman, Zona Peringatan, Zona Bahaya |
| Auto-Cap | Dihapus pada v13. Zona Bahaya diproses lewat approval Manajemen/Pimpinan (Direksi). |
| Hard Block | Dihapus pada v13. Zona Bahaya diproses lewat approval Manajemen/Pimpinan (Direksi). |
| Graduated Tier (Progresif) | Diskon bertingkat yang hanya berlaku pada unit di tiap lapisan tier |
| Near-Expiry | Status batch bahan baku (WH-RM maupun sisa bahan baku di WH-PROD) dengan sisa umur ≤ 14 hari sebagai peringatan prioritas FEFO pada Dashboard Gudang (D2) dan Halaman Produksi (D3) |
| Sisa Bahan Baku WH-PROD | Sisa bahan baku layak pakai hasil eksekusi WO yang tetap mengendap di Gudang Produksi (WH-PROD) membawa Batch/Lot dan expired_date asli, menjadi pengurang HPP PRO sebelum PRO Result dikunci, serta otomatis memotong kebutuhan SPBB PRO berikutnya secara FEFO |
| FEFO | First Expired, First Out, prinsip pengeluaran stok dengan kedaluwarsa terdekat lebih dahulu |
| Batch/Lot | Nomor kelompok bahan atau produk yang unik untuk penelusuran dan pengurutan FEFO |
| expired_date | Tanggal kedaluwarsa pada Batch/Lot |
| Dead Stock | Stok yang tidak terpakai hingga kedaluwarsa |
| SPBB | Surat permintaan/pengeluaran bahan baku dari gudang ke produksi SPBB Awal L1 sampai L3 dirilis sekaligus. Bila stok kurang, SPBB Awal berstatus Requested tetap diterbitkan ke Gudang dan WO tetap Released. |
| WH-RM, WH-PROD, WH-FG, WH-DEFECT | Gudang bahan baku, gudang produksi, gudang barang jadi, dan gudang barang cacat/reject |
| Stock Ledger | Catatan append-only seluruh mutasi stok IN/OUT yang diperbarui secara atomik bersama Stock Balances sebagai acuan saldo dan Kartu Stok |
| Stock Balances | Tabel ringkasan saldo stok per (item, gudang, lokasi, batch, so_id) yang dikunci dengan SELECT ... FOR UPDATE saat posting mutasi untuk mencegah race condition saldo minus |
| Kartu Stok | Tampilan riwayat mutasi dan saldo stok yang bersumber dari Stock Ledger |
| IR | Inspection Report, hasil inspeksi QC dengan pembagian Accepted, Hold, dan Rejected |
| IR Receipt | Penerimaan hasil IR oleh gudang: Accepted ke WH-FG, Rejected ke WH-DEFECT, Hold tidak diposting |
| IR Retur | Inspection Report atas barang fisik retur |
| DO | Delivery Order, dokumen pengiriman barang jadi ke customer |
| DO-REJ | Delivery Order khusus penjualan barang Reject |
| DO Pengganti | Delivery Order pengganti barang retur tanpa tagihan baru (ref: return_id) |
| received_at | Timestamp DO berstatus Diterima, patokan durasi retur |
| RBAC | Role-Based Access Control, pengendalian hak akses berdasarkan peran |
| MFA Hybrid (Email OTP & PIN Sandi) | Sistem menerapkan MFA dengan PIN 6 digit (dibuat saat login pertama), Email OTP (online) atau PIN (offline), serta opsi TOTP 6 digit dari Authenticator App (RFC 6238, secret terenkripsi, jendela verifikasi maksimal 60 detik, anti-replay, aktivasi QR dan nonaktivasi mandiri, reset oleh Admin Master Data). Recovery code hanya untuk Admin Master Data (8 kode, dapat diregenerasi). Lockout berlaku atas kegagalan berulang. |
| CSRF / XSS | Cross-Site Request Forgery / Cross-Site Scripting, jenis serangan web yang harus dicegah |
| REST API v1 | Antarmuka pertukaran data eksternal versi 1; komunikasi transaksi internal di dalam Modular Monolith memakai Service Contract dalam 1 DB Transaction |
| Service Contract | Interface / Service Class internal antar-domain di dalam Modular Monolith CodeIgniter 4 agar transaksi lintas domain berjalan atomik dalam 1 DB Transaction tanpa self-HTTP call ke localhost |
| Modular Monolith | Arsitektur satu aplikasi yang dibagi menjadi modul domain |
| DB Transaction | Mekanisme database agar rangkaian perubahan data berhasil seluruhnya atau dibatalkan seluruhnya (rollback) |
| Master Log Activity | Tabel audit trail terpusat yang bersifat append-only |
| UC | Use Case |
| FR / NFR / BR | Functional Requirement / Non-Functional Requirement / Business Rule |
| Excel | Format berkas lembar sebar Microsoft Excel (.xlsx) berbasis PhpSpreadsheet |
| PDF | Portable Document Format, format dokumen siap cetak untuk laporan resmi dan dokumen operasional (SPBB, IR, DO/surat jalan) |
| Excel Formula Injection | Serangan injeksi formula spreadsheet (nilai diawali =, +, -, @, tab, atau carriage return) yang wajib dinetralisasi saat ekspor Excel |
| Harga Jual Normal (HPP + Margin) | Harga jual dasar FG reguler per satuan pesanan customer yang dihitung otomatis dari Estimasi HPP dasar (API D3) dikali faktor konversi satuan pesanan ditambah Margin Jual Standar: (Estimasi HPP dasar × conversion_factor) × (1 + Margin Standar) |
| SMTP | Simple Mail Transfer Protocol, layanan pengiriman email yang digunakan sistem untuk mengirim kode OTP login ke email terdaftar pengguna |
| Master Satuan (UoM) | Master satuan ukur standar (tabel units: PCS, PACK, DUS, KARTON, PALLET, KG, GRAM, LITER, KWH, M3) beserta konversi satuan jual per item FG pada item_unit_conversions (UC-03) |
| Konversi Satuan Jual (Multi-UoM) | Pemetaan variasi satuan jual per item FG pada tabel item_unit_conversions (mis. 1 Pack = 10 PCS, 1 Dus/Karton = 40 PCS, 1 Pallet = 800 PCS) sehingga customer memesan & membayar sesuai satuan pilihannya di D1/D4 sementara produksi (D3), QC (D4), dan gudang (D2) beroperasi dalam satuan dasar (PCS) |
| Master Parameter QC (qc_parameters) | Master parameter mutu QC (dikelola pada UC-31) per tahap inspeksi (WO_L1, WO_L2, WO_L3, pemeriksaan QC, FINAL_IR) dengan dukungan tipe uji BOOLEAN_STATUS, NUMERIC_MIN, NUMERIC_MAX, dan NUMERIC_RANGE |
| QC In-Process per Lini WO (QCI) | Inspeksi QC pada tiap tahap WO. WO L1 dan L2 memakai hasil KG, L3 memakai hasil PCS. QC Inspector memeriksa tiap WO L1, L2, dan L3 sesudah tahap itu selesai; tahap berikutnya hanya dibuka setelah tahap sebelumnya lulus. |
| Cadangan Bahan | Cadangan Rework eksplisit untuk bahan fisik. bom_items.reserve_pct menyimpan persen cadangan dan qty_reserve_per_unit menyimpan qty cadangan per 1 PCS. Cadangan dipakai untuk perbaikan bila QC tidak lulus, terpakai masuk HPP, dan sisa layak mengurangi HPP sebagai stok WH-PROD. |
| Rework | Perbaikan hasil WO yang tidak lulus QC. Perbaikan memakai cadangan Rework dan saldo WH-PROD terlebih dahulu. SPBB Lanjutan hanya diterbitkan bila cadangan dan saldo yang dialokasikan habis, wajib alasan, dan PPIC diberi notifikasi. |
| Perlengkapan QC | Item QC_CONSUMABLE pada bagian kecil di dalam tahap L1, L2, atau L3. Takaran standarnya per pemeriksaan atau per batch beserta cadangan qty tetap. Qty terpakai nyata hanya dicatat QC Inspector saat inspeksi. |

## 2. Deskripsi Umum

### 2.1 Perspektif Produk

Sistem ini merupakan produk baru yang berdiri sendiri dan menggantikan proses yang sebelumnya berjalan terpisah antara bagian penjualan, gudang, produksi, QC, dan pengiriman. Sistem tidak menjadi komponen dari sistem lain yang sudah ada. Sistem dibangun dengan arsitektur Modular Monolith, yaitu satu aplikasi yang terbagi menjadi empat modul domain (D1 sampai D4). Masing-masing modul memiliki tabel transaksi, layanan, API, antarmuka, pengujian, dan dokumentasinya sendiri. Hubungan antar-modul dan antarmuka sistem dijelaskan sebagai berikut.

- Antarmuka pengguna: aplikasi web responsif berbasis Bootstrap 5.3.9 dan JavaScript. Pengguna mengaksesnya melalui peramban web.<br>
- Antarmuka perangkat lunak: dibangun dengan PHP 8.5 dan CodeIgniter 4, basis data PostgreSQL 18, layanan pengiriman email (SMTP) untuk distribusi kode OTP login, serta pustaka pembangkitan berkas ekspor sisi server (Excel (.xlsx) dan generator PDF kompatibel PHP 8.5).<br>
- Antarmuka antar-domain: komunikasi internal antar-domain di dalam Modular Monolith CodeIgniter 4 menggunakan Service Contract / Interface (pemanggilan Service Class di dalam satu DB Transaction, bukan self-HTTP call ke localhost), sedangkan REST API v1 diekspos untuk kontrak integrasi eksternal dan pengujian Postman. Penulisan langsung ke tabel transaksi domain lain dilarang.<br>
- Antarmuka perangkat keras: tidak ada perangkat khusus. Pencetakan label barcode/QR dan integrasi perangkat fisik tidak termasuk ruang lingkup, sedangkan cetak laporan, daftar data master, dan dokumen operasional (SPBB, IR, DO/surat jalan) disediakan melalui ekspor PDF/Excel standar via peramban web.<br>
- Pihak eksternal: customer tidak memiliki akun dan berinteraksi secara tidak langsung melalui Sales Staff.<br>

Alur utama produk, dari kiri ke kanan: Receiving RM, Sales Order (mendukung satuan PCS/Pack/Dus/Karton/Pallet) dan persetujuan, PRO dan WO berlevel, SPBB (FEFO), eksekusi WO disertai inspeksi QC in-process di setiap lini (L1, L2, dan L3), PRO Result, Inspection Report (QC Akhir), IR Receipt ke WH-FG atau WH-DEFECT, Delivery Order (sesuai satuan pesanan), konfirmasi Diterima, lalu retur dan penggantian bila diperlukan. Seluruh langkah direkam oleh Master Log Activity. Master BOM hanya dapat dipakai produksi setelah berstatus ACTIVE. PPIC memilih versi resep yang dipakai melalui aksi Jadikan Default tanpa menunggu QC (untuk pesanan khusus, Production Staff dapat memilih versi non-default saat membuat PRO baru, dengan alasan wajib); versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. Status INACTIVE adalah versi lama yang sudah digantikan.

**Tabel 2.1 Pembagian Modul Domain**

| Kode | Domain | Data yang Dimiliki | Penyedia Layanan Utama ke Domain Lain |
| --- | --- | --- | --- |
| D1 | Sales & Procurement | SO (multi-satuan jual & ekuivalen satuan dasar), skema margin/harga reject/diskon (1 tabel discount_schemes + tiers jsonb), retur, laporan, Auth/RBAC, Master Log Laporan penjualan dan laporan status pemenuhan SO tersedia untuk sales, manager_sales, manajemen, dan admin_master. Form retur mengurangi retur sebelumnya pada item DO yang sama. | Data SO (qty_ordered_base), status retur, pencatatan log |
| D2 | Warehouse & Inventory | Receiving RM, Stock Balances (row-lock, satuan dasar), Stock Ledger, SPBB (khusus item fisik RM), IR Receipt, RR, Alokasi Picking & Pengeluaran DO Halaman proses SPBB menampilkan Stok Kurang atau Stok Kosong dan tombol + Terima / Restok RM. SPBB Awal berstatus Requested hasil rilis stok kurang tetap diproses Gudang. | Ketersediaan stok RM, saldo gudang (satuan dasar) |
| D3 | Production | Master Harga Standar Item (item_standard_costs untuk RM, JASA, dan Perlengkapan QC), Master BOM (bom_items menampung RM, JASA, dan Perlengkapan QC), PRO, WO (qc_status), wo_bom_snapshots, HPP, PRO Result PPIC Manager mengisi L1 sampai L3. PPIC memilih versi resep yang dipakai melalui aksi Jadikan Default tanpa menunggu QC (untuk pesanan khusus, Production Staff dapat memilih versi non-default saat membuat PRO baru, dengan alasan wajib); versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. Output L1 dan L2 dalam KG, sedangkan L3 dalam PCS. | Estimasi HPP satuan dasar, rekap HPP, daftar WO Released & status kelulusan QC WO |
| D4 | Quality & Logistics | Master Parameter QC (qc_parameters), QC In-Process per Lini WO (wo_qc_inspections & detail), Antrean Pemeriksaan QC WO, IR & hasil parameter (ir_parameter_results: Kode Produksi & Label Kemasan, Deteksi Benda Asing / Metal Detector), penyelesaian Hold, disposisi Reject, DO (multi-satuan + \*_base), received_at Pemeriksaan QC dilakukan pada tiap WO sesudah tahap itu selesai. Form DO menampilkan stok tersedia dan peringatan stok kurang. | Status kelulusan QC per lini WO (work_orders.qc_status), hasil IR, status DO |

**Asumsi dan ketergantungan.** (a) Pengembangan hanya memakai data development/dummy. (b) Receiving RM dicatat mandiri tanpa nomor PO. (c) Seluruh domain wajib memanggil Master Log Activity pada setiap aksi transaksi. (d) Estimasi HPP terbaru dari D3 menjadi dasar validasi harga pada D1.

### 2.2 Fungsi Produk

Fungsi utama sistem diringkas sebagai berikut.

1. Autentikasi dan otorisasi: Sistem menerapkan MFA dengan PIN 6 digit (dibuat saat login pertama), Email OTP (online) atau PIN (offline), serta opsi TOTP 6 digit dari Authenticator App (RFC 6238, secret terenkripsi, jendela verifikasi maksimal 60 detik, anti-replay, aktivasi QR dan nonaktivasi mandiri, reset oleh Admin Master Data). Recovery code hanya untuk Admin Master Data (8 kode, dapat diregenerasi). Lockout berlaku atas kegagalan berulang. Tersedia Remember-Me, atur ulang kata sandi, Single Active Session, Idle Lock Screen, Master Role dengan matriks hak akses dinamis, tema 3 mode, 3 locale, dan notifikasi real-time.<br>
2. Pengelolaan master data: user dan level, master satuan ukur (UoM) & konversi satuan jual per item FG (Pack, Dus, Karton, Pallet), customer dan master item terpadu (FG, RM, JASA non-inventori untuk listrik/air/gas, serta QC_CONSUMABLE), warehouse dan location, skema diskon (1 tabel discount_schemes + tiers jsonb) dan harga Reject, Master Harga Standar Item (RM, JASA, dan Perlengkapan QC), Master BOM, serta Master Parameter QC (qc_parameters). PPIC memilih versi resep yang dipakai melalui aksi Jadikan Default tanpa menunggu QC (untuk pesanan khusus, Production Staff dapat memilih versi non-default saat membuat PRO baru, dengan alasan wajib); versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. Versi default sebelumnya untuk FG yang sama menjadi INACTIVE.<br>
3. Pengelolaan penjualan: pembuatan SO Reguler (mendukung satuan PCS/Pack/Dus/Karton/Pallet dengan harga jual otomatis dari Estimasi HPP D3 × faktor konversi + Margin Jual Standar) dan SO-REJ dengan kalkulasi diskon bertingkat progresif berbasis kuantitas satuan dasar (qty_ordered_base) dan Pengaman HPP 3 Zona, batas kredit, DP dan konfirmasi pembayaran, serta approval berjenjang (Manager Sales, atau Manajemen/Pimpinan (Direksi) untuk zona Bahaya) tanpa fitur pembatalan.<br>
4. Pengelolaan retur penjualan: pengajuan retur berbasis DO berstatus Diterima sesuai item dan kuantitas barang yang diterima pada DO tersebut dengan minimal pesanan 1.000 PCS dan batas kumulatif 20% per item SO, verifikasi dokumen IR, persetujuan retur defect, penerimaan fisik retur (Return Receipt) sesuai jumlah barang yang diterima kembali, dan penggantian barang tanpa penagihan ganda.<br>
5. Pengelolaan produksi: pembuatan PRO (termasuk konsolidasi SO dan PRO Tambahan dalam satuan dasar PCS) yang membentuk seluruh WO (L1, L2, dan L3), rilis PRO/seluruh WO di awal untuk pengecekan stok RM gabungan (WH-PROD + WH-RM) dan pengiriman permintaan SPBB Awal per WO ke Gudang agar kebutuhan bahan diproses Gudang menuju WH-PROD, eksekusi WO secara berjenjang dengan gatekeeper kelulusan QC di setiap lini (L1 -> QC L1 -> mulai L2 -> QC L2 -> mulai L3 -> QC L3 -> PRO Result), pemotongan otomatis saldo sisa aktif WH-PROD, pencatatan sisa bahan baku layak pakai, perbaikan berulang (Rework) memakai cadangan Rework yang dialokasikan dari Master BOM sampai lulus QC, request SPBB Lanjutan hanya sebagai pengecualian bila cadangan Rework yang dialokasikan sudah habis, dan perhitungan HPP bersih otomatis dengan snapshot terpadu (wo_bom_snapshots). Output L1 dan L2 dicatat dalam KG sebagai WIP, sedangkan L3 dan PRO Result dicatat dalam PCS.<br>
6. Pengelolaan gudang dan stok: Receiving RM dengan Batch/Lot dan expired_date, SPBB berprioritas FEFO (memperhitungkan saldo sisa aktif WH-PROD), IR Receipt, Return Receipt, pengeluaran barang untuk DO (dengan picking batch & rak), serta monitoring umur stok (WH-RM & sisa WH-PROD) dan Kartu Stok berbasis Stock Ledger & Stock Balances. SPBB Awal diterbitkan sekaligus untuk L1, L2, dan L3. Stok WH-RM yang kurang tidak menahan WO di Pending Material karena WO tetap Released dan SPBB Awal berstatus Requested tetap terlihat Gudang.<br>
7. Pengendalian mutu: pengelolaan Master Parameter QC (qc_parameters), inspeksi QC in-process wajib di setiap lini WO (WO L1, WO L2, WO L3 - parameter mutu dinamis), Antrean WO Menunggu Pemeriksaan QC, Inspection Report akhir dengan parameter dinamis dari qc_parameters (contoh: Kode Produksi & Label Kemasan: Sesuai/Tidak Sesuai; Deteksi Benda Asing / Metal Detector: Lulus/Terdeteksi), penyelesaian status Hold, dan disposisi barang Reject (Dijual Kembali).<br>
8. Pengelolaan pengiriman: Delivery Order (Reguler, Reject, dan Pengganti) sesuai satuan pesanan customer beserta ekuivalen satuan dasar (qty_delivered_base) untuk picking gudang, serta pencatatan received_at.<br>
9. Pelaporan, ekspor data, dan audit: Laporan Penjualan dan Laba Rugi, Laporan Produksi dan HPP, Master Log Activity (Log Viewer), serta ekspor setiap laporan ke format PDF dan Excel (ditambah ekspor daftar data master dan dokumen operasional SPBB, IR, dan DO/surat jalan) sesuai matriks hak akses peran. Form DO menampilkan stok tersedia WH-FG dan WH-DEFECT serta peringatan Stok Kurang (tombol Buat DO nonaktif bila stok 0). Laporan penjualan dan laporan status pemenuhan SO tersedia pada route reports/sales dan reports/so-status.<br>

### 2.3 Pengguna dan Karakteristik

Pengguna sistem adalah aktor internal PT Jatim Food Nusantara yang memiliki akun dengan hak akses sesuai perannya. Seluruh pengguna diasumsikan mampu mengoperasikan aplikasi web dasar melalui peramban. Pelatihan singkat diperlukan terutama pada fitur yang memiliki aturan bisnis khusus, seperti validasi 3 Zona, FEFO, dan syarat retur (durasi sejak received_at, minimal 1.000 PCS, batas kumulatif 20%).

#### 2.3.1 Daftar Aktor

**Tabel 2.2 Daftar Aktor**

| ID | Aktor | Deskripsi dan Karakteristik | Domain Utama |
| --- | --- | --- | --- |
| A-01 | Admin Master Data | Pengelola seluruh data master perusahaan (User/Level, Satuan & Konversi Satuan Jual, Customer & Master Item terpadu FG/RM/JASA/QC, Warehouse & Location, serta Master Parameter QC). Pengguna dengan wewenang tulis tertinggi atas master data. Admin Master Data dapat membaca laporan penjualan dan laporan status pemenuhan SO. | D1, D2, D3, D4 |
| A-02 | Sales Staff | Staf penjualan yang menghubungkan customer dengan perusahaan. Intensitas penggunaan tinggi pada pembuatan SO dan pengajuan retur. Sales Staff dapat membuka laporan penjualan dan laporan status pemenuhan SO sesuai hak reports/sales dan reports/so-status. | D1 |
| A-03 | Manager Sales | Pejabat penyetuju transaksi penjualan. Memutuskan SO zona Aman/Peringatan, batas kredit sementara, dan retur Verified Defect. Penggunaan berkala sesuai antrean persetujuan. | D1 |
| A-04 | PPIC Manager | Pengelola perencanaan dan pengendalian produksi. Mengelola Master Harga Standar Item (RM, JASA, dan Perlengkapan QC) serta Master BOM (RM, JASA, dan Perlengkapan QC) termasuk mengatur takaran resep murni dan persen cadangan Rework sesuai otorisasi, memantau produksi, dan menerima notifikasi pending material serta SPBB Lanjutan. Hanya melihat PRO, tidak membuat atau mengubah PRO. PPIC mengisi Master BOM L1 sampai L3 dengan mode Per 1 PCS atau Per Batch dan mengatur reserve_pct bahan fisik. PPIC memilih versi resep yang dipakai melalui aksi Jadikan Default tanpa menunggu QC (untuk pesanan khusus, Production Staff dapat memilih versi non-default saat membuat PRO baru, dengan alasan wajib); versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. | D3 |
| A-05 | Production Staff | Pelaksana produksi di lantai pabrik. Membuat PRO, mencatat eksekusi WO, melakukan perbaikan (Rework) memakai cadangan Rework yang dialokasikan dari Master BOM bila QC tidak lulus sampai lulus QC, dan mencatat PRO Result. Master BOM dan item JASA utilitas bersifat read-only. Output L1 dan L2 dicatat dalam KG, sedangkan L3 dalam PCS. | D3 |
| A-06 | Warehouse Staff | Petugas gudang (WH-RM, WH-PROD, WH-FG, WH-DEFECT). Intensitas penggunaan tinggi pada seluruh transaksi stok. SPBB Awal berstatus Requested stok kurang tetap terlihat dan dapat ditindaklanjuti dengan penerimaan RM dari halaman proses SPBB. | D2 |
| A-07 | QC Inspector | Pemeriksa mutu in-process setiap lini WO (L1, L2, L3) maupun hasil akhir produksi & barang retur. Mengelola Master Parameter QC, melakukan inspeksi dan inspeksi ulang lini WO sampai lulus, membuat IR, menyelesaikan Hold, dan menetapkan disposisi Reject. Inspeksi QC tiap WO dilakukan sesudah tahap itu Completed. | D4 |
| A-08 | Logistics Staff | Petugas pengiriman. Menerbitkan DO dan mencatat status Diterima beserta received_at. | D4 |
| A-09 | Manajemen / Pimpinan | Pengguna hasil laporan dan pengawas proses. Akses terbatas pada tampilan laporan dan log (read-only), kecuali menyetujui SO zona Bahaya. | D1 |

Customer adalah pihak eksternal. Customer tidak memiliki akun dan tidak berinteraksi langsung dengan sistem, sehingga tidak digambarkan sebagai aktor pada use case diagram.

#### 2.3.2 Matriks Hak Akses

Keterangan: **C** = Create (membuat), **R** = Read (melihat), **U** = Update (mengubah), **D** = Delete (menghapus), **A** = Approve/memutuskan, **X** = Eksekusi/memproses transaksi, - = tidak ada akses. Kolom aktor: **ADM** = Admin Master Data, **SLS** = Sales Staff, **MSO** = Manager Sales, **PPIC** = PPIC Manager, **PRD** = Production Staff, **WH** = Warehouse Staff, **QC** = QC Inspector, **LOG** = Logistics Staff, **MGT** = Manajemen/Pimpinan.

**Tabel 2.3 Matriks Hak Akses Aktor terhadap Use Case**

| **UC** | **Fungsi / Use Case** | **ADM** | **SLS** | **MSO** | **PPIC** | **PRD** | **WH** | **QC** | **LOG** | **MGT** |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| **UC-01** | Login & Verifikasi MFA | X | X | X | X | X | X | X | X | X |
| **UC-02** | Kelola Master User & Level | CRUD | - | - | - | - | - | - | - | - |
| **UC-03** | Kelola Master Satuan, Konversi Satuan, Customer & Item (FG, RM, JASA, QC) | CRUD | R | R | R | R | R | R | R | - |
| **UC-04** | Kelola Master Warehouse & Location | CRUD | - | - | R | - | R | - | - | - |
| **UC-05** | Kelola Skema Diskon & Harga Reject | R | R | CRU | - | - | - | - | - | - |
| **UC-06** | Kelola Master BOM (RM & Jasa/Utilitas) | - | - | - | CRU | R | - | - | - | - |
| **UC-30** | Kelola Master Harga Standar Item (RM, Jasa, dan Perlengkapan QC) | - | - | - | CRU | - | - | - | - | - |
| **UC-31** | Kelola Master Parameter QC | CRUD | - | - | R | R | - | CRU | - | - |
| **UC-32** | Inspeksi QC In-Process per Lini WO (L1, L2, L3) | - | - | - | R | R | - | CR | - | - |
| **UC-07** | Kelola Sales Order (Reguler & Reject) | - | CRU | R | R | R | - | - | R | - |
| **UC-08** | Approval Sales Order & Approval Berjenjang | - | R | A | - | - | - | - | - | A |
| **UC-09** | Ajukan Retur Penjualan | - | CR | R | - | - | R | R | - | - |
| **UC-10** | Approval Retur Verified Defect | - | - | A | - | - | - | - | - | - |
| **UC-11** | Kelola Production Order (PRO) | - | - | - | R | CRU | R | - | - | - |
| **UC-12** | Rilis & Eksekusi Work Order (L1, L2, L3) | - | - | - | R | X | R | - | - | - |
| **UC-13** | Ajukan Request SPBB Lanjutan | - | - | - | - | CR | R | - | - | - |
| **UC-14** | Input PRO Result | - | - | - | R | CR | - | R | - | - |
| **UC-15** | Kelola Receiving RM (Batch/Lot & Expiry) | - | - | - | R | - | CR | - | - | - |
| **UC-16** | Kelola SPBB FEFO (Awal dan Lanjutan) | - | - | - | - | R | X | R | - | - |
| **UC-17** | Kelola IR Receipt & Return Receipt | - | - | - | - | - | X | R | - | - |
| **UC-18** | Monitor Umur Stok & Kartu Stok (Ledger) | - | - | - | R | R | R | - | - | - |
| **UC-19** | Barang Keluar DO | - | - | - | - | - | X | - | R | - |
| **UC-20** | Lihat Antrean WO Menunggu Pemeriksaan QC | - | - | - | - | R | R | R | - | - |
| **UC-21** | Kelola Inspection Report (Parameter Mutu Dinamis) | - | - | - | R | - | R | CR | - | - |
| **UC-22** | Selesaikan Hold & Disposisi Reject | - | R | - | - | - | R | X | - | - |
| **UC-23** | Verifikasi IR Retur & Buat IR Retur | - | R | R | - | - | R | X | - | - |
| **UC-24** | Kelola Delivery Order (Reguler, REJ, Pengganti) | - | R | - | - | - | R | - | CRU | - |
| **UC-25** | Konfirmasi DO Diterima (received_at) | - | R | - | - | - | - | - | X | - |
| **UC-26** | Lihat Laporan Penjualan & Laba Rugi | - | R | R | - | - | - | - | - | R |
| **UC-27** | Lihat Laporan Produksi & HPP | - | - | R | R | - | - | - | - | R |
| **UC-28** | Lihat Master Log Activity | R | - | R | - | - | - | - | - | R |
| **UC-29** | Export Laporan, Master Data & Dokumen (Excel/PDF) | X | X | X | X | X | X | X | X | X |
| **UC-33** | Kelola Kredit Limit Customer | - | - | - | - | - | - | - | - | CRU |
| **UC-34** | Kelola Role User | CRUD | - | - | - | - | - | - | - | - |

Catatan: (1) Sales Staff hanya mengakses Laporan Penjualan dan Laporan Status SO, tidak termasuk Laporan Laba Rugi; Admin Master Data tidak memiliki akses pada UC-26 sesuai diagram use case. (2) Transaksi tidak dapat dihapus (D tidak diberikan pada data transaksi), dan Master Log Activity bersifat append-only. (3) Pemeriksaan hak akses wajib dilakukan di sisi server pada setiap aksi, bukan hanya di antarmuka. (4) Ekspor laporan, daftar master data, dan dokumen operasional (Excel/PDF) mengikuti pembatasan jenis data dan format per peran pada Tabel 2.4. (5) Pada UC-06, PPIC Manager hanya mengisi L1 sampai L3 dan memilih versi resep yang dipakai melalui aksi Jadikan Default tanpa menunggu QC (untuk pesanan khusus, Production Staff dapat memilih versi non-default saat membuat PRO baru, dengan alasan wajib); versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. (6) Pada UC-27, Production Staff tidak memiliki akses Laporan Produksi & HPP sesuai FR-D3-15 (Production Staff hanya melihat data produksi dan pemakaian bahan tanpa biaya serta tanpa HPP). (7) Pada UC-33, pengelolaan Batas Kredit Permanen dan Batas Kredit Sementara customer hanya dimiliki oleh Manajemen/Pimpinan (Direksi). (8) Pada UC-34, Admin Master Data mengelola CRUD Master Role dan matriks hak akses dinamis (9 peran inti tidak dapat dihapus).

**Tabel 2.4 Matriks Hak Akses Export Laporan, Master Data, dan Dokumen (Excel/PDF)**

| **PIC (Aktor)** | **Export yang Didapat** | **Format** |
| --- | --- | --- |
| **Manajemen / Pimpinan** | Laporan Penjualan, Status SO, Laba Rugi (UC-26), Laporan Produksi dan HPP (UC-27), Master Log (UC-28) | PDF, Excel |
| **Manager Sales** | Semua milik Manajemen, ditambah daftar SO (UC-07), Customer dan Item FG (UC-03), Skema Diskon dan Harga Reject (UC-05) | PDF, Excel |
| **Sales Staff** | Laporan Penjualan dan Status SO (UC-26, tanpa Laba Rugi), daftar SO (UC-07), Customer dan Item FG (UC-03) | PDF, Excel |
| **PPIC Manager** | Laporan Produksi dan HPP (UC-27), Kartu Stok dan Dashboard Gudang (UC-18), Master BOM (UC-06), Master Harga Standar Item RM, Jasa, dan Perlengkapan QC (UC-30), Warehouse dan Location (UC-04) | PDF, Excel |
| **Production Staff** | Laporan Pemakaian Bahan tanpa biaya dan tanpa HPP (UC-12), Kartu Stok (UC-18, baca), Master BOM (UC-06, baca) | PDF, Excel |
| **Warehouse Staff** | Kartu Stok, saldo, Near-Expiry/Expired (UC-18), Warehouse dan Location (UC-04), dokumen SPBB satuan maupun rekap 1 PDF per PRO (UC-16) | PDF, Excel (dokumen SPBB satuan & rekap per PRO: PDF) |
| **QC Inspector** | Master Parameter QC (UC-31), Riwayat Inspeksi QC Lini WO (UC-32), Daftar IR dan Dashboard Status QC (UC-21), dokumen IR per transaksi | PDF, Excel (dokumen IR per transaksi: PDF) |
| **Logistics Staff** | Dokumen DO/surat jalan (UC-24) | PDF |
| **Admin Master Data** | Semua master data: User dan Level (UC-02), Master Role User (UC-34), Master Satuan & Konversi Satuan Jual, Customer (tanpa data kredit limit) dan Master Item terpadu (UC-03), Warehouse dan Location (UC-04), Skema Diskon & Harga Reject (UC-05), Master Parameter QC (UC-31) | Excel |

Catatan Tabel 2.4: Seluruh jenis laporan pada setiap domain (Laporan Penjualan, Status SO, Laba Rugi, Produksi & HPP, Pemakaian Bahan, Kartu Stok & Monitoring Umur Stok, Daftar IR & Dashboard Status QC, serta Master Log Activity) mendukung ekspor ke kedua format (PDF dan Excel) bagi peran yang berwenang. Validasi jenis data maupun format dilakukan di sisi server; permintaan di luar cakupan peran (misalnya Sales Staff mengekspor Laporan Laba Rugi, Production Staff mengekspor Laporan Produksi & HPP, Admin Master Data mengekspor Laporan Penjualan/Laba Rugi atau data kredit limit customer, Logistics Staff meminta format Excel untuk dokumen DO, atau Admin Master Data meminta format PDF untuk daftar Master Data) wajib ditolak oleh RBAC server. Khusus Production Staff, ekspor laporan produksi dibatasi pada Laporan Pemakaian Bahan tanpa kolom biaya dan tanpa HPP.

## 3. Kebutuhan Fungsional

Kebutuhan fungsional dikelompokkan per modul. Kode kebutuhan mengikuti BRD agar dapat ditelusuri. Kolom UC menunjukkan use case yang menaungi kebutuhan tersebut (lihat Bab 5). Prioritas: **Tinggi** (wajib agar MVP berjalan end-to-end), **Sedang** (penting untuk kelengkapan alur), **Rendah** (dikerjakan bila waktu mencukupi). Kode bertanda \* adalah usulan tambahan yang belum ada pada BRD.

### 3.1 Kebutuhan Fungsional Lintas Domain (Sistem)

**Tabel 3.1 Kebutuhan Fungsional Lintas Domain**

| Kode | Kebutuhan | Prioritas | UC |
| --- | --- | --- | --- |
| FR-SYS-01 | Sistem harus menyediakan autentikasi dan otorisasi berbasis peran (RBAC) pada seluruh modul, dan server memvalidasi permission pada setiap aksi. | Tinggi | UC-01 |
| FR-SYS-02 | Sistem menerapkan MFA dengan PIN 6 digit (dibuat saat login pertama), Email OTP (online) atau PIN (offline), serta opsi TOTP 6 digit dari Authenticator App (RFC 6238, secret terenkripsi, jendela verifikasi maksimal 60 detik, anti-replay, aktivasi QR dan nonaktivasi mandiri, reset oleh Admin Master Data). Recovery code hanya untuk Admin Master Data (8 kode, dapat diregenerasi). Lockout berlaku atas kegagalan berulang. | Tinggi | UC-01 |
| FR-SYS-03 | Sistem harus menyediakan layanan pencatatan Master Log Activity (append-only) yang dipanggil seluruh domain pada setiap aksi transaksi, serta dashboard Log Viewer untuk penelusuran. | Tinggi | UC-28 |
| FR-SYS-04 | Setiap domain harus berkomunikasi lintas domain internal monolith melalui Service Contract / Interface di dalam satu DB Transaction (bukan self-HTTP call ke localhost) serta mengekspos REST API v1 sesuai kontrak integrasi, tanpa menulis langsung ke tabel transaksi domain lain. | Tinggi | Lintas UC |
| FR-SYS-05 | Sistem harus membuat nomor dokumen otomatis dan unik untuk SO, SO-REJ, RET, RR, PRO, WO, SPBB, QCI, IR, IRR, DO, DO-REJ, dan RCV sesuai format yang ditetapkan. | Sedang | UC-07, UC-09, UC-11, UC-15, UC-16, UC-17, UC-21, UC-23, UC-24, UC-32 |
| FR-SYS-06 | Sistem harus menyediakan pengelolaan akun pengguna dan penetapan level/peran akun oleh Admin Master Data. | Tinggi | UC-02 |
| FR-SYS-07\* | Sistem harus menyediakan layanan ekspor seluruh jenis laporan ke format PDF dan Excel (Excel (.xlsx) dengan proteksi Excel Formula Injection; PDF berkop PT Jatim Food Nusantara, ringkasan filter aktif, nama pengunduh, dan timestamp cetak), serta ekspor daftar data master dan dokumen operasional (SPBB, IR, DO/surat jalan) yang divalidasi RBAC per peran dan format di sisi server (Tabel 2.4), mencakup ekspor Master Log Activity (PDF/Excel) bagi Manajemen/Pimpinan dan Manager Sales, serta mencatat setiap aktivitas ekspor ke tabel master_log_activities (action = EXPORT, metadata filter dan format pada kolom payload JSON) tanpa menambah tabel baru. | Tinggi | UC-28, UC-29 |
| FR-SYS-08\* | Sistem harus menyediakan ekspor daftar master data (User & Level, Master Role User, Master Satuan/units & Konversi Satuan Jual, Customer tanpa data kredit limit & Master Item terpadu, Warehouse & Location, Skema Diskon & Harga Reject, Master Harga Standar Item RM, Jasa, dan Perlengkapan QC, Master BOM, dan Master Parameter QC) dalam format Excel (dan PDF bagi peran berwenang sesuai Tabel 2.4) dengan mengecualikan seluruh kolom rahasia/kredensial (password_hash, pin_hash, rahasia/token OTP, dan recovery code). | Sedang | UC-02 s.d. UC-06, UC-29 s.d. UC-31, UC-34 |
| FR-SYS-09 | Sistem harus melengkapi MFA dengan PIN 6 digit (dibuat saat login pertama), Email OTP (online) atau PIN (offline), serta opsi TOTP 6 digit dari Authenticator App (RFC 6238, secret terenkripsi, jendela verifikasi maksimal 60 detik, anti-replay, aktivasi QR dan nonaktivasi mandiri, reset oleh Admin Master Data). Recovery code hanya untuk Admin Master Data (8 kode, dapat diregenerasi). Lockout berlaku atas kegagalan berulang. | Tinggi | UC-01 |
| FR-SYS-10 | Sistem harus menyediakan Remember-Me (cookie 24 jam, tetap wajib MFA) dan Lupa/Atur Ulang Kata Sandi melalui tautan token berbatas 30 menit. | Tinggi | UC-01 |
| FR-SYS-11 | Sistem harus menerapkan Single Active Session dan Idle Lock Screen (dapat diaktifkan per pengguna, dibuka dengan PIN 6 digit) dengan batas sesi absolut 24 jam. | Tinggi | UC-01 |
| FR-SYS-12 | Sistem harus menyediakan CRUD Master Role dan matriks hak akses dinamis (12 permission). Sembilan peran inti tidak dapat dihapus, hak inti Admin tidak dapat dicabut, dan Admin tidak memiliki hak tulis Master BOM. | Tinggi | UC-34 |
| FR-SYS-13 | Sistem harus menyediakan pengaturan akun terpadu, tema Light, Outdoor (bawaan peran lapangan), dan Dark yang persisten, serta 3 locale (default, id, en) pada seluruh modul dan dokumen cetak. | Tinggi | Lintas UC |
| FR-SYS-14 | Sistem harus menampilkan notifikasi pop-up real-time (polling berbasis kursor) untuk 8 peran operasional beserta badge sidebar. | Tinggi | Lintas UC |
| FR-SYS-15 | Sistem harus menyediakan verifikasi keaslian PDF: QR bertanda tangan HMAC-SHA256 (halaman publik, 7 jenis dokumen) serta arsip dan pengecekan hash SHA-256 untuk Sales Order dan Retur (unggah PDF maksimal 5 MB tanpa disimpan) khusus Manager Sales dan Manajemen/Pimpinan (Direksi). Bila tidak valid, informasi dokumen tidak ditampilkan. | Tinggi | UC-29 |

### 3.2 Domain D1: Sales & Procurement

**Tabel 3.2 Kebutuhan Fungsional D1**

| Kode | Kebutuhan | Prioritas | UC |
| --- | --- | --- | --- |
| FR-D1-01 | Sistem menyediakan CRUD Master Customer dan Master Item FG, termasuk net_weight_grams sebagai berat bersih FG. Data FG lama dan seeder diisi 100,00 gram dan fallback perhitungan memakai 100 gram bila kosong. Akses tulis hanya Admin Master Data. | Tinggi | UC-03 |
| FR-D1-02 | Sistem harus menyediakan Skema Diskon Bertingkat (discount_schemes, tiers jsonb) Progresif atau All-Unit dalam satuan PCS dan Margin Minimum/Floor Price (&lt;= Margin Jual Standar), tanpa aksi Auto-Cap atau Hard Block. | Tinggi | UC-05 |
| FR-D1-04 | Sistem harus menyediakan master Skema Harga Khusus Reject (reject_price_schemes) per 1 satuan dasar (PCS) yang terpisah dari harga jual reguler FG dan otomatis dikalikan faktor konversi satuan pesanan pada SO-REJ. | Sedang | UC-05 |
| FR-D1-05 | Sistem harus membuat SO Reguler dengan nomor otomatis SO-YYYYMM-XXXX, mendukung pilihan satuan jual customer (unit_id dari item_unit_conversions: PCS/PACK/DUS/KARTON/PALLET), menyimpan conversion_factor_snapshot dan qty_ordered_base, serta menghitung Harga Jual Normal per satuan pesanan secara otomatis: (Estimasi HPP dasar API D3 × conversion_factor_snapshot) × (1 + Margin Jual Standar). | Tinggi | UC-07 |
| FR-D1-06 | Sistem harus menghitung di sisi server Harga Jual Normal per satuan pesanan, Subtotal, dan Diskon Bertingkat Progresif (dievaluasi dari discount_schemes.tiers berdasarkan kuantitas satuan dasar qty_ordered_base) untuk menghasilkan Harga Netto Akhir per satuan pesanan. | Tinggi | UC-07 |
| FR-D1-07 | Sistem harus mengambil estimasi HPP terbaru melalui API D3 dan menjalankan Validasi 3 Zona. Tidak ada Auto-Cap maupun Hard Block. SO zona Aman dan Peringatan, termasuk kasus batas kredit atau DP, masuk approval Manager Sales (approval_level = Manager Sales). SO zona Bahaya (netto di bawah Estimasi HPP) wajib mengisi non_profit_reason (SAMPEL, PROMO, MENDEKATI_KEDALUWARSA, CUSTOMER_STRATEGIS, LAINNYA) dan non_profit_notes, lalu disetujui Manajemen/Pimpinan (Direksi) (approval_level = DIREKSI). | Tinggi | UC-07, UC-08 |
| FR-D1-16 | Master Customer menyimpan Batas Kredit Permanen, Batas Kredit Sementara (di atas limit normal, periode mulai sampai selesai, alasan wajib, dapat diakhiri manual tanpa menimpa limit normal), dan Termin Pembayaran (bawaan 14 hari). Pengelolaan Batas Kredit Permanen maupun Batas Kredit Sementara hanya dapat dilakukan oleh Manajemen/Pimpinan (Direksi); peran lain (termasuk Admin Master Data dan Manager Sales) tidak memiliki akses kelola kredit limit (HTTP 403); seluruh perubahan tercatat di Master Log Activity. | Tinggi | UC-33 |
| FR-D1-17 | SO yang melebihi batas kredit efektif tidak ditolak, tetapi disimpan sebagai Draft berstatus Menunggu Pelunasan, Menunggu DP, atau Siap Dilanjutkan, dengan jaminan LUNAS_DULU atau JAMINAN (DP). Sales mencatat DP dan pelunasan DO pada payment_confirmations: nominal > 0, referensi unik, bukti JPG/PNG/PDF maksimal 2 MB wajib untuk TRANSFER, status CONFIRMED atau REFUNDED (refund DP bila draft dibatalkan). | Tinggi | UC-07 |
| FR-D1-18 | Tidak ada Auto-Cap maupun Hard Block. SO zona Aman dan Peringatan, termasuk kasus batas kredit atau DP, masuk approval Manager Sales (approval_level = Manager Sales). SO zona Bahaya (netto di bawah Estimasi HPP) wajib mengisi non_profit_reason (SAMPEL, PROMO, MENDEKATI_KEDALUWARSA, CUSTOMER_STRATEGIS, LAINNYA) dan non_profit_notes, lalu disetujui Manajemen/Pimpinan (Direksi) (approval_level = DIREKSI). | Tinggi | UC-08 |
| FR-D1-08 | Sistem harus membuat SO-REJ (SO-REJ-YYYYMM-XXXX) dengan Harga Khusus Reject sesuai satuan pesanan, memvalidasi qty_ordered_base &lt;= saldo WH-DEFECT (PCS) melalui API D2, dan tidak memicu PRO/WO di D3. | Sedang | UC-07 |
| FR-D1-09 | Sistem harus menjalankan alur status Draft, Submitted, Approved. Persetujuan oleh Manager Sales, atau Manajemen/Pimpinan (Direksi) untuk zona Bahaya. SO tidak dapat dibatalkan. Bila terdapat kekeliruan saat Submitted, Manager Sales mengembalikan SO ke Draft (Returned for Revision) dengan catatan revisi yang wajib diisi. | Tinggi | UC-08 |
| FR-D1-10 | Sistem harus melacak qty_ordered, qty_delivered, qty_remaining (satuan pesanan) serta qty_ordered_base, qty_delivered_base, qty_remaining_base (satuan dasar PCS) per item, memperbarui status SO berdasarkan DO, serta menyediakan Laporan Status & Pemenuhan SO. Route laporan status pemenuhan SO adalah reports/so-status. Filter mencakup periode, pelanggan, item, tipe SO, dan status SO. Laporan menampilkan qty dipesan, terkirim, dan sisa dalam satuan pesanan serta PCS dasar. | Tinggi | UC-07, UC-26 |
| FR-D1-11 | Sistem menyediakan pengajuan retur berbasis DO berstatus Diterima dengan minimal pesanan 1.000 PCS dan batas kumulatif 20% per item SO, tanpa blokir 24 jam. Form retur mengurangi qty terkirim dengan retur sebelumnya pada item DO yang sama agar qty yang masih dapat diretur tidak dihitung ganda. | Tinggi | UC-09 |
| FR-D1-12 | Sistem harus membatalkan RET secara otomatis (Cancelled) bila QC menyatakan barang yang diterima, dan meneruskan RET Verified Defect ke Manager Sales untuk ACC (Approved). Setelah Return Receipt status RET menjadi Replacement In Progress, kemudian Completed setelah DO Pengganti terkirim. | Tinggi | UC-10, UC-23 |
| FR-D1-13 | Sistem menyediakan Laporan Penjualan pada reports/sales, Laporan Status dan Pemenuhan SO pada reports/so-status, Laporan Laba Rugi, dan laporan retur. Akses reports/sales dan reports/so-status diberikan kepada Sales Staff, Manager Sales, dan Manajemen/Pimpinan, sedangkan Laporan Laba Rugi khusus Manager Sales dan Manajemen/Pimpinan (Admin Master Data tidak memiliki akses UC-26). Filter laporan mencakup periode, pelanggan, item, dan tipe SO, ditambah status SO untuk laporan pemenuhan. Laporan penjualan mengambil SO Approved, Partially Delivered, dan Fully Delivered. | Tinggi | UC-26 |
| FR-D1-14 | Sistem harus menyediakan endpoint baca SO Approved/Partially Delivered beserta sisa qty untuk D3 dan D4, serta endpoint pembaruan qty_delivered dan status SO dari D2/D4. Daftar retur siap produksi untuk D3 menerima status Approved dan Replacement In Progress selama masih ada sisa qty yang belum dialokasikan ke PRO. | Tinggi | Lintas UC |
| FR-D1-15\* | Sistem harus menyediakan ekspor PDF dan Excel untuk Laporan Penjualan, Laporan Status & Pemenuhan SO, Daftar SO, serta (khusus Manager Sales dan Manajemen/Pimpinan) Laporan Laba Rugi; permintaan ekspor Laporan Laba Rugi oleh Sales Staff wajib ditolak oleh RBAC di sisi server. | Tinggi | UC-07, UC-26, UC-29 |

### 3.3 Domain D2: Warehouse & Inventory

**Tabel 3.3 Kebutuhan Fungsional D2**

| Kode | Kebutuhan | Prioritas | UC |
| --- | --- | --- | --- |
| FR-D2-01 | Sistem harus menyediakan Master Warehouse (WH-RM, WH-PROD, WH-FG, WH-DEFECT) dan Location yang dikelola Admin Master Data. Staf gudang hanya membaca. | Sedang | UC-04 |
| FR-D2-02 | Warehouse Staff harus dapat mencatat Receiving mandiri tanpa PO untuk item RM dan QC_CONSUMABLE ke WH-RM (menolak item JASA) beserta qty, jenis supplier, tanggal terima, dan expired_date. Supplier PERUSAHAAN wajib mengisi nomor dokumen supplier; supplier UMKM tanpa nomor dokumen. Sistem memvalidasi input dan membuat nomor Batch/Lot unik. | Tinggi | UC-15 |
| FR-D2-03 | Sistem harus mencatat seluruh mutasi IN dan OUT barang fisik inventori dalam satuan dasar (PCS/KG) secara append-only pada Stock Ledger yang diperbarui atomik bersama Stock Balances (dikunci via SELECT ... FOR UPDATE dengan qty_on_hand >= 0). Item bertipe JASA tidak dicatat pada stok gudang. | Tinggi | UC-18 |
| FR-D2-04 | Sistem harus menampilkan Kartu Stok dan saldo yang terbarui real-time bersama status umur batch. | Tinggi | UC-18 |
| FR-D2-05 | Sistem harus mengklasifikasikan batch bahan baku (di WH-RM maupun sisa bahan baku di WH-PROD) secara otomatis menjadi Aktif, Near-Expiry (≤ 14 hari), atau Expired, menampilkan peringatan pada Dashboard Gudang (D2) dan Halaman Produksi (D3), serta memblokir batch Expired dari pengeluaran SPBB maupun pemakaian produksi. | Tinggi | UC-18 |
| FR-D2-06 | SPBB Awal L1 sampai L3 diterbitkan sekaligus berstatus Requested untuk kebutuhan neto setelah dikurangi sisa aktif WH-PROD yang belum terkomitmen. WO tetap Released meskipun stok WH-RM kurang; kekurangan tampil per item dengan tombol + Terima / Restok RM. SPBB berstatus Posted setelah diproses Gudang. Batch Expired diblokir, split batch otomatis. SPBB Lanjutan hanya bila cadangan habis, wajib parent_spbb_id berstatus Posted dan alasan. Tipe SPBB hanya AWAL dan LANJUTAN. | Tinggi | UC-16 |
| FR-D2-07 | Sistem harus mengurutkan Batch/Lot berdasarkan expired_date terdekat, merekomendasikan alokasi qty, dan memecah alokasi ke batch berikutnya (split batch) bila saldo batch terdekat kurang. | Tinggi | UC-16 |
| FR-D2-08 | Sistem harus menyediakan Service Contract/API pengecekan ketersediaan stok RM aktif bagi D3 sebelum PRO/WO dirilis di awal dengan memperhitungkan gabungan saldo aktif (belum Expired) di WH-PROD (prioritas FEFO) ditambah WH-RM untuk seluruh WO dalam PRO terkait. Data stok pada item daftar SO terbuka untuk DO membawa stock_fg, stock_fg_base, stock_defect, dan stock_defect_base. Nilai tanpa _base memakai satuan pesanan dan nilai _base memakai PCS. Peringatan Stok Kurang hanya tampilan. | Tinggi | UC-12 |
| FR-D2-09 | Sistem harus menerima hasil IR dari D4 (POST /api/v1/inventory/qc-receipt): qty Accepted masuk WH-FG beserta so_id dan expired_date, qty Rejected masuk WH-DEFECT, dan qty Hold tidak diposting. | Tinggi | UC-17 |
| FR-D2-10 | Sistem harus mengalokasikan hasil Accepted per so_id pada PRO konsolidasi sesuai urutan prioritas (priority_order, FIFO SO) dan melacak realisasi (qty_fulfilled &lt;= qty_allocated) pada pro_so_allocations; jika qty_accepted &lt; qty_target, pemenuhan didahulukan pada prioritas pertama dan sisa kekurangannya memicu PRO Tambahan. | Sedang | UC-17 |
| FR-D2-11 | Warehouse Staff harus dapat memposting Return Receipt (RR-YYYYMM-XXXX, batch BTH-RET) hanya untuk RET berstatus Approved sesuai barang fisik yang diterima kembali di gudang dalam satuan dasar (0 &lt; qty_received &lt;= qty_return_base, mencatat source_batch_id dan expired_date wajib). Barang selalu masuk WH-DEFECT, lalu sistem memicu Service Contract D1 menurunkan qty_delivered_base & qty_delivered SO. | Tinggi | UC-17 |
| FR-D2-12 | Warehouse Staff harus dapat mengeluarkan barang fisik dalam satuan dasar (PCS) untuk DO Reguler dan DO Pengganti (dari WH-FG) maupun DO-REJ (dari WH-DEFECT) dengan detail picking batch & lokasi rak pada do_dispatch_allocations sebesar SUM(qty_picked) = delivery_order_items.qty_delivered_base, mengubah status DO menjadi Kirim, memperbarui Stock Balances & Stock Ledger, serta memanggil Service Contract D1. Form DO menampilkan Stok Tersedia dari WH-FG atau WH-DEFECT dan menonaktifkan pembuatan DO bila stok 0. | Tinggi | UC-19 |
| FR-D2-13 | Seluruh posting (Receiving, SPBB, IR Receipt, RR, DO) harus berjalan dalam DB Transaction dengan rollback penuh bila gagal, mencegah request ganda, dan mengirim log ke Master Log Activity. | Tinggi | UC-15, UC-16, UC-17, UC-19 |
| FR-D2-14\* | Sistem harus menyediakan ekspor PDF dan Excel untuk Kartu Stok, saldo stok, dan daftar Near-Expiry/Expired (bagi Warehouse Staff, PPIC Manager, dan Production Staff sesuai hak akses baca), serta menyediakan ekspor PDF dokumen SPBB (Awal dan Lanjutan) bagi Warehouse Staff baik dalam format satuan per dokumen SPBB maupun opsi Rekap 1 PDF per PRO. | Tinggi | UC-16, UC-18, UC-29 |

### 3.4 Domain D3: Production

**Tabel 3.4 Kebutuhan Fungsional D3**

| Kode | Kebutuhan | Prioritas | UC |
| --- | --- | --- | --- |
| FR-D3-01 | PPIC Manager membuat Master BOM L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan dengan mode Per 1 PCS atau Per Batch (tidak dicampur), persen cadangan per bahan (JASA 0%), dan daftar Perlengkapan QC per tahap. PPIC menjadikan versi Master BOM yang dipakai melalui aksi Jadikan Default. Versi lama tidak diubah; perubahan resep dibuat sebagai versi baru. Production Staff dapat memilih versi BOM non-default saat membuat PRO baru, hanya untuk pesanan khusus, dengan alasan wajib yang tercatat. BOM tidak menunggu pemeriksaan QC, dan versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. QC Inspector mencatat pemakaian nyata Perlengkapan QC saat inspeksi. | Tinggi | UC-06 |
| FR-D3-02 | Sistem harus menyediakan CRUD Master Harga Standar Item (item_standard_costs) yang terpisah dari tabel items, mencakup harga standar bahan baku fisik (RM) sekaligus tarif standar utilitas/jasa (JASA: listrik, air, gas; 1 tarif aktif per item). Hak kelola hanya PPIC Manager (CRU); Admin Master Data dan Production Staff tidak memiliki akses.<br>Harga standar juga dikelola untuk item Perlengkapan QC. PPIC mengelola harga itu dan Production tidak melihatnya. | Tinggi | UC-30 |
| FR-D3-02b\* | Sistem menghitung biaya utilitas dari item JASA pada Master BOM, termasuk JSA-LST-01 satuan KWH, JSA-AIR-01 satuan M3, dan JSA-GAS-01 satuan BAR. Form Master BOM dan detail BOM tidak menyediakan input Tarif Overhead Utilitas Preset. Kolom overhead_utility_rate hanya kolom legacy di database dan backend, tidak dipakai sebagai input form, dan nilai yang dikirim form adalah 0. Utilitas aktual dicatat dari meter kumulatif pada eksekusi WO. | Tinggi | UC-06 |
| FR-D3-03 | Production Staff membuat PRO dari SO Approved atau konsolidasi SO yang memenuhi syarat. Sistem memakai Master BOM default; Production Staff dapat memilih versi BOM non-default saat membuat PRO baru, hanya untuk pesanan khusus, dengan alasan wajib. Sistem menyimpan snapshot qty_recipe sebagai Takaran Masak, qty_reserve sebagai Cadangan Rework, dan qty_required sebagai total keduanya. Target PRO tetap PCS. Target WO L1 dan L2 dalam KG dihitung dari qty target PRO dalam PCS dikali net_weight_grams dibagi 1000. Target L3 tetap PCS.<br>Snapshot Perlengkapan QC menyimpan takaran standar, cadangan qty tetap, dasar takaran, dan snapshot harga tanpa dikali qty target. | Tinggi | UC-11 |
| FR-D3-04 | Sistem membentuk WO L1 Penggorengan, WO L2 Pembumbuan, WO L3 Pengemasan, dan pemeriksaan QC tiap WO dari Master BOM ACTIVE. work_orders.output_uom dan output_item_name menyimpan satuan dan nama output. L1 adalah WIP-L1 Keripik Kentang Tawar dalam KG, L2 adalah WIP-L2 Keripik Kentang Berbumbu dalam KG, sedangkan L3 memakai nama item FG dalam PCS. | Tinggi | UC-11 |
| FR-D3-05 | Sistem memvalidasi rilis WO dan kebutuhan bahan dari snapshot. Kekurangan stok WH-RM tidak membuat WO menjadi Pending Material. WO tetap Released, SPBB Awal berstatus Requested diterbitkan ke Gudang, dan halaman proses menampilkan Stok Kurang atau Stok Kosong beserta tombol + Terima / Restok RM.<br>Kebutuhan Perlengkapan QC ikut dicek dan disiapkan dari WH-PROD dan WH-RM seperti bahan fisik tahap itu. | Tinggi | UC-12 |
| FR-D3-06 | Sistem merilis SPBB Awal sekaligus untuk L1, L2, dan L3 melalui releaseAllForPro. Bila kebutuhan level sudah 100 persen tertutup saldo WH-PROD, SPBB Awal level itu tidak diterbitkan dan WO tetap dapat dieksekusi bila tidak ada SPBB Awal yang belum Posted. Bila SPBB Awal diterbitkan, eksekusi menunggu status Posted. Pengurangan WH-PROD melalui PROD_CONSUME tetap dicatat saat WO selesai dan lulus QC.<br>SPBB Awal tiap WO juga membawa Perlengkapan QC tahap itu dari WH-RM ke WH-PROD sebesar takaran standar ditambah cadangan. | Tinggi | UC-12, UC-16 |
| FR-D3-07 | Production Staff mengeksekusi WO dan mencatat pemakaian bahan serta utilitas aktual. Output L1 dan L2 boleh desimal KG dengan input UI dua desimal, sedangkan output L3 dan PRO Result wajib PCS bilangan bulat. Utilitas memakai meter kumulatif. Meter Akhir harus lebih besar atau sama dengan Meter Awal dan pemakaian sama dengan selisihnya. Meter awal tahap berikutnya disarankan dari meter akhir tahap sebelumnya. QC Inspector memeriksa tiap WO L1, L2, dan L3 sesudah tahap itu selesai; tahap berikutnya hanya dibuka setelah tahap sebelumnya lulus.<br>Production tidak mengisi pemakaian Perlengkapan QC. Pemakaian itu hanya dicatat QC Inspector saat inspeksi. | Tinggi | UC-12 |
| FR-D3-08 | Sistem menghitung Estimasi HPP dan HPP aktual dari snapshot resep, cadangan, harga standar, dan pemakaian aktual. Detail BOM menampilkan Plafon HPP per PCS termasuk cadangan dan HPP Resep Murni per PCS. Cadangan terpakai masuk HPP dan sisa layak mengurangi HPP sebagai stok WH-PROD.<br>HPP Perlengkapan QC memakai qty terpakai nyata dikali snapshot harga. Sisa yang layak tetap di WH-PROD dan tidak masuk HPP. Estimasi per PCS tidak memasukkan alokasi tetap Perlengkapan QC, total estimasinya ditampilkan terpisah. | Tinggi | UC-14, UC-27 |
| FR-D3-09 | Sistem menyimpan snapshot Master BOM, harga standar, qty_recipe, qty_reserve, qty_required, output_uom, dan output_item_name agar perhitungan historis tidak berubah. Snapshot HPP tidak memakai input Tarif Overhead Utilitas Preset dari form.<br>Snapshot juga menyimpan usage_basis_snapshot, qty_additional dari SPBB Lanjutan yang sudah diposting, dan pemakaian per inspeksi pada wo_qc_consumable_usages. | Tinggi | UC-11, UC-14 |
| FR-D3-14 | Production wajib mengisi alasan bila pemakaian bahan atau utilitas lebih besar dari standar, atau bahan lebih sedikit dari resep saat WO selesai. PPIC melihat selisih dan alasannya pada report. | Tinggi | UC-12 |
| FR-D3-15 | Harga standar dikelola dan dilihat PPIC Manager. HPP hanya ditampilkan kepada PPIC Manager, Manager Sales, dan Manajemen/Pimpinan. Production Staff tidak melihat harga maupun HPP, dan server menolak pengiriman data tersebut. | Tinggi | UC-27, UC-30 |
| FR-D3-10 | Setelah seluruh WO (L1, L2, dan L3) berstatus Completed DAN seluruhnya dinyatakan LULUS QC (qc_status = LULUS) serta kebutuhan bahan terpenuhi, sistem harus mencatat PRO Result berstatus Pending QC, mengunci snapshot HPP bersih beserta sisa bahan baku PRO secara permanen, dan mengirimkannya ke D4. WO yang masih berstatus Rework atau belum lulus QC menahan PRO Result. | Tinggi | UC-14 |
| FR-D3-11 | API estimasi dan ringkasan HPP menyediakan estimated_hpp_per_unit sebagai plafon, estimated_hpp_recipe_per_unit, status BOM, net_weight_grams, reserve_pct, qty_reserve_per_unit, qty_recipe, qty_reserve, dan qty_required sesuai kontrak integrasi.<br>Respons estimasi membawa estimated_qc_consumable_standard_total, estimated_qc_consumable_reserve_total, estimated_qc_consumable_total, dan estimated_hpp_total_including_qc_consumables secara terpisah dari estimated_hpp_per_unit. | Tinggi | UC-27 |
| FR-D3-12 | Production Staff membuat PRO Tambahan dari retur berstatus Approved atau Replacement In Progress yang masih mempunyai sisa qty belum dialokasikan ke PRO. Validasi backend memakai aturan yang sama dengan daftar retur siap produksi. | Sedang | UC-11 |
| FR-D3-13\* | Sistem harus menyediakan ekspor Laporan Produksi (PRO dan WO) serta Laporan Rekap HPP berbasis snapshot historis ke format PDF dan Excel bagi PPIC Manager, Manager Sales, dan Manajemen/Pimpinan, serta ekspor Laporan Pemakaian Bahan (tanpa kolom biaya dan tanpa HPP) bagi PPIC Manager dan Production Staff. | Tinggi | UC-12, UC-27, UC-29, UC-30 |

### 3.5 Domain D4: Quality & Logistics

**Tabel 3.5 Kebutuhan Fungsional D4**

| Kode | Kebutuhan | Prioritas | UC |
| --- | --- | --- | --- |
| FR-D4-01 | QC Inspector harus dapat membuat IR akhir untuk PRO Result Pending QC (satu IR aktif) dengan parameter mutu aktif dari qc_parameters (FINAL_IR), contoh Kode Produksi & Label Kemasan serta Deteksi Benda Asing (Metal Detector). | Tinggi | UC-21 |
| FR-D4-02 | Sistem harus membagi qty menjadi Accepted, Hold, dan Rejected dengan total sama dengan qty PRO Result, mewajibkan pengisian catatan alasan karantina Hold (hold_notes) apabila qty_hold > 0, serta memposting hasil IR ke D2. | Tinggi | UC-21 |
| FR-D4-03 | Sistem harus menampilkan daftar dan dashboard status QC. | Sedang | UC-21 |
| FR-D4-04 | QC Inspector harus dapat menyelesaikan status Hold melalui Release ke Accepted atau Confirm ke Rejected. | Tinggi | UC-22 |
| FR-D4-05 | QC Inspector harus dapat menetapkan disposisi Dijual Kembali pada barang Rejected agar sah menjadi stok jual khusus reject. | Sedang | UC-22 |
| FR-D4-06 | Logistics Staff harus dapat membuat DO Reguler dari SO Approved/Partially Delivered dalam satuan pesanan customer (unit_id) beserta konversi qty_delivered_base (PCS) dengan validasi 0 &lt; qty_delivered_base &lt;= MIN(Sisa Qty SO Base, Saldo WH-FG milik SO). Daftar SO terbuka membawa stok tersedia WH-FG dan WH-DEFECT. Form DO menampilkan Stok Tersedia sesuai SO; bila stok 0 tombol Buat DO dinonaktifkan. Alamat kirim read-only dari SO dan memuat PIC/Kontak customer. | Tinggi | UC-24 |
| FR-D4-07 | Logistics Staff harus dapat membuat DO-REJ dari SO-REJ Approved sesuai satuan pesanan dengan validasi 0 &lt; qty_delivered_base &lt;= MIN(Sisa Qty SO-REJ Base, Saldo WH-DEFECT Tersedia). Form DO Reject menampilkan stok WH-DEFECT yang tersedia dan peringatan Stok Kurang bila qty kirim melebihi stok. | Sedang | UC-24 |
| FR-D4-08 | Logistics Staff harus dapat mengubah status DO dari Kirim menjadi Diterima, dan sistem mencatat timestamp received_at sebagai patokan durasi retur. | Tinggi | UC-25 |
| FR-D4-09 | QC Inspector harus dapat memeriksa dokumen IR historis yang berelasi dengan DO/SO asal. Bila barang yang diterima, sistem mengirim Dokumen Bukti IR ke D1. Bila defect, QC menetapkan Verified Defect untuk ACC Manager Sales. | Tinggi | UC-23 |
| FR-D4-10 | Setelah Return Receipt, QC Inspector harus dapat membuat IR Retur untuk mencatat kondisi fisik berdasarkan parameter mutu aktif beserta klasifikasi kerusakan, serta menetapkan disposisi lanjutan stok WH-DEFECT. | Sedang | UC-23 |
| FR-D4-11 | Logistics Staff harus dapat menerbitkan DO Pengganti (ref: return_id, tanpa tagihan baru, mendukung satuan klaim retur maupun satuan dasar PCS) setelah stok pengganti siap di WH-FG. IR juga wajib dibuat untuk PRO Result dari PRO Tambahan. Sesudah verifikasi dan inspeksi retur, UI kembali ke tab daftar. | Tinggi | UC-24 |
| FR-D4-12\* | PPIC memilih versi resep yang dipakai melalui aksi Jadikan Default tanpa menunggu QC (untuk pesanan khusus, Production Staff dapat memilih versi non-default saat membuat PRO baru, dengan alasan wajib); versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. QC Inspector juga melihat antrean WO yang menunggu pemeriksaan QC dan memeriksa tiap WO sesudah tahap itu Completed, dengan hasil lulus atau tidak lulus untuk seluruh batch tahap itu.<br>Antrean itu juga menampilkan Perlengkapan QC tahap WO beserta takaran standar, cadangan, dan sisa alokasi tanpa harga. | Sedang | UC-20 |
| FR-D4-13\* | Sistem harus menyediakan ekspor PDF dan Excel untuk Daftar IR dan Dashboard Status QC, ekspor PDF dokumen Inspection Report (IR) per transaksi bagi QC Inspector, serta ekspor PDF dokumen Delivery Order (DO Reguler, DO-REJ, dan DO Pengganti / surat jalan) bagi Logistics Staff. | Tinggi | UC-21, UC-24, UC-29 |
| FR-D4-14\* | Sistem harus menyediakan CRUD Master Parameter Mutu QC (qc_parameters) yang dikelompokkan per tahap pemeriksaan (WO_L1, WO_L2, WO_L3, FINAL_IR), mendukung tipe uji BOOLEAN_STATUS, NUMERIC_MIN, NUMERIC_MAX, dan NUMERIC_RANGE beserta batas minimum/maksimum, satuan ukur, label lulus/gagal, serta flag is_mandatory. Hak kelola hanya Admin Master Data (CRUD) dan QC Inspector (CRU). | Tinggi | UC-31 |
| FR-D4-15\* | QC Inspector harus melakukan inspeksi mutu in-process pada setiap lini Work Order (WO-L1 Penggorengan, WO-L2 Pembumbuan, dan WO-L3 Pengemasan) menggunakan parameter aktif dari qc_parameters (wo_qc_inspections berformat QCI-YYYYMM-XXXX & wo_qc_inspection_details). Apabila terdapat >= 1 parameter wajib gagal, sistem otomatis menetapkan TIDAK_LULUS (wajib catatan temuan), memperbarui work_orders.qc_status dan mengubah status WO menjadi Rework via Service Contract D3, serta menahan mulai eksekusi (In Progress) lini WO berikutnya maupun input PRO Result. Production Staff memperbaiki WO memakai cadangan Rework yang dialokasikan di WH-PROD, WO kembali Completed, lalu QC Inspector menginspeksi ulang (check_sequence + 1). Siklus perbaikan dan inspeksi ulang diulang tanpa batas jumlah pengulangan sampai lulus, dan histori tiap inspeksi tidak ditimpa.<br>Saat inspeksi, QC Inspector wajib mengisi qty terpakai nyata tiap Perlengkapan QC pada tahap itu, termasuk 0 bila tidak terpakai. Pemakaian itu mengurangi WH-PROD secara FEFO dan tercatat per inspeksi dan batch produksi BTH-PRO yang sama. Pemeriksaan ulang memakai cadangan yang ada. Bila cadangan dan sisa alokasi habis, SPBB Lanjutan diajukan dengan alasan dan notifikasi ke PPIC tanpa persetujuan PPIC, lalu Gudang mempostingnya sebelum inspeksi berikutnya dicatat. Production tidak mengisi pemakaian ini dan tidak melihat harga atau HPP. | Tinggi | UC-32 |

## 4. Kebutuhan Nonfungsional

Kebutuhan nonfungsional berikut berlaku bagi seluruh domain (D1 sampai D4). Kolom Verifikasi merujuk pada kriteria penerimaan (AC) yang terdapat pada BRD.

### 4.1 Keamanan

**Tabel 4.1 Kebutuhan Keamanan**

| Kode | Kebutuhan | Verifikasi |
| --- | --- | --- |
| NFR-SEC-01 | Kata sandi dan PIN sandi harus disimpan dalam bentuk hash menggunakan bcrypt atau argon2id. | Inspeksi basis data |
| NFR-SEC-02 | Session harus diregenerasi setelah login. Setelah periode tidak aktif, layar terkunci tanpa memutus sesi dan dibuka dengan PIN 6 digit; bila Idle Lock dinonaktifkan pengguna, sesi tetap aktif. Batas sesi absolut 24 jam; logout menghapus session dan cookie. | AC-SYS-03 |
| NFR-SEC-03 | Cookie harus menggunakan atribut HttpOnly, Secure, dan SameSite. | Inspeksi respons HTTP |
| NFR-SEC-04 | Sistem menerapkan MFA dengan PIN 6 digit (dibuat saat login pertama), Email OTP (online) atau PIN (offline), serta opsi TOTP 6 digit dari Authenticator App (RFC 6238, secret terenkripsi, jendela verifikasi maksimal 60 detik, anti-replay, aktivasi QR dan nonaktivasi mandiri, reset oleh Admin Master Data). Recovery code hanya untuk Admin Master Data (8 kode, dapat diregenerasi). Lockout berlaku atas kegagalan berulang. | AC-SYS-03 |
| NFR-SEC-05 | Seluruh field form harus divalidasi di sisi server. Kuantitas dan nilai uang harus divalidasi numerik serta menolak nilai negatif atau nol. Backend juga menolak Jadikan Default bila ada item tanpa harga standar aktif dan menolak inspeksi QC pada WO yang belum Completed. | AC-D1-01, AC-D2-01 |
| NFR-SEC-06 | Sistem harus mencegah serangan web: anti-XSS (seluruh output di-escape), token CSRF pada form dan AJAX, mass assignment protection ($allowedFields), pencegahan open redirect (whitelist), dan validasi file upload bila ada. | AC-SYS-03 |
| NFR-SEC-07 | Pemeriksaan permission wajib dilakukan di sisi server, bukan hanya di antarmuka. | AC-D1-05 |
| NFR-SEC-08 | Kredensial harus disimpan di environment (.env), tidak masuk repository, dan pengembangan hanya memakai data development/dummy. | Inspeksi repository |
| NFR-SEC-09\* | Berkas ekspor Excel wajib menerapkan sanitasi Excel Formula Injection (menetralisasi awalan =, +, -, @, tab, atau carriage return), mengecualikan seluruh kolom kredensial/rahasia (password_hash, pin_hash, hash OTP, dan recovery code), serta memvalidasi izin peran dan format ekspor di sisi server sesuai Tabel 2.4. | Pengujian keamanan & AC-SYS-03 |

### 4.2 Integritas Data dan Transaksi

**Tabel 4.2 Kebutuhan Integritas Data dan Transaksi**

| Kode | Kebutuhan | Verifikasi |
| --- | --- | --- |
| NFR-INT-01 | Seluruh proses posting (termasuk transaksi lintas domain via Service Contract) harus berjalan dalam satu database transaction dengan rollback penuh bila gagal, serta menggunakan row-level locking (SELECT ... FOR UPDATE pada stock_balances dan document_sequences) untuk mencegah race condition saldo minus maupun duplikasi nomor. | AC-D2-03 |
| NFR-INT-02 | Operasi penting harus mencegah request ganda sehingga tidak menggandakan stok atau dokumen. | AC-D2-02 |
| NFR-INT-03 | Kuantitas dan nilai uang harus memakai tipe numeric, bukan floating point. | Inspeksi skema basis data |
| NFR-INT-04 | Master Log Activity harus bersifat append-only dan tidak dapat diubah atau dihapus. | AC-D1-11 |
| NFR-INT-05 | Nilai BOM (RM, JASA, dan Perlengkapan QC), harga/tarif standar item (item_standard_costs), faktor konversi satuan jual (conversion_factor_snapshot), dan nominal HPP harus disalin (snapshot) ke transaksi sehingga data historis tidak berubah akibat perubahan master. Kontrak membawa status BOM, reserve_pct, qty_recipe, qty_reserve, output_uom, output_item_name, dan field stok DO. | AC-D3-07 |
| NFR-INT-06\* | Nilai angka dan daftar baris pada hasil ekspor Excel/PDF wajib konsisten dengan tampilan layar serta filter aktif, memakai tipe numerik presisi tanpa pembulatan keliru, mencantumkan metadata waktu cetak dan nama pengguna pada PDF, serta tercatat di master_log_activities (action = EXPORT). | Pengujian integritas laporan |

### 4.3 Keandalan dan Penanganan Kesalahan

**Tabel 4.3 Kebutuhan Keandalan dan Penanganan Kesalahan**

| Kode | Kebutuhan | Verifikasi |
| --- | --- | --- |
| NFR-REL-01 | Setiap proses harus memiliki penanganan error dengan pesan yang jelas bagi pengguna tanpa membocorkan detail teknis atau stack trace. | Pengujian negatif |
| NFR-REL-02 | Kegagalan pemanggilan API lintas domain tidak boleh meninggalkan data yang tersimpan setengah jalan. | AC-SYS-01 |

### 4.4 Arsitektur, Kompatibilitas, dan Pemeliharaan

**Tabel 4.4 Kebutuhan Arsitektur, Kompatibilitas, dan Pemeliharaan**

| Kode | Kebutuhan | Verifikasi |
| --- | --- | --- |
| NFR-ARC-01 | Sistem harus dibangun dengan PHP 8.5.x, CodeIgniter 4, Bootstrap 5.3.9, JavaScript, PostgreSQL 18, layanan pengiriman email (SMTP) untuk Email OTP, TOTP (RFC 6238), PhpSpreadsheet, Dompdf, serta pustaka pembangkitan ekspor Excel/PDF sisi server (misalnya Dompdf/mPDF). Versi CodeIgniter 4, paket Composer, ekstensi PHP, pustaka PDF, konfigurasi SMTP, dan driver PostgreSQL harus diverifikasi sebelum dependency dikunci. | AC-SYS-04 |
| NFR-ARC-02 | Sistem harus berarsitektur Modular Monolith, dengan setiap domain memiliki migration, service, API, UI, test, dan dokumentasi sendiri. | Inspeksi struktur kode |
| NFR-ARC-03 | Integrasi transaksi internal antar-domain di dalam Modular Monolith harus melalui Service Contract / Interface dalam 1 DB Transaction (menghindari self-HTTP call ke localhost), sementara REST API v1 diekspos terdokumentasi untuk konsumsi eksternal/pengujian. | AC-SYS-01 |
| NFR-ARC-04 | Perubahan database hanya boleh melalui migration yang dapat dijalankan pada database development baru. | AC-SYS-04 |
| NFR-ARC-05 | Pengembangan harus memakai Git feature branch dan Merge/Pull Request. | Riwayat repository |

### 4.5 Kegunaan dan Kinerja

**Tabel 4.5 Kebutuhan Kegunaan dan Kinerja**

| Kode | Kebutuhan | Verifikasi |
| --- | --- | --- |
| NFR-USA-01 | Antarmuka harus responsif berbasis Bootstrap 5.3.9, dengan AJAX atau datagrid yang sesuai untuk daftar data. | Uji antarmuka |
| NFR-USA-02 | Status transaksi, peringatan (misalnya Near-Expiry dan Stok Kurang), serta pesan validasi harus tampil jelas. Input desimal standar memakai langkah 0,01, field presisi tinggi dapat memakai empat desimal, dan field PCS atau satuan hitung dikunci bilangan bulat. | Uji antarmuka |
| NFR-PER-01 | Halaman daftar dan detail transaksi harus termuat dalam waktu wajar (target usulan ≤ 3 detik) pada data development. Angka final disepakati saat review. | Pengujian kinerja |
| NFR-PER-02\* | Pembangkitan dan unduhan berkas ekspor pada data development (hingga 5.000 baris) harus selesai dalam waktu wajar (target usulan ≤ 5 detik untuk Excel dan ≤ 10 detik untuk PDF), dengan pembatasan batas aman baris (maks. 10.000 baris Excel dan maks. 1.000 baris tabel PDF). | Pengujian kinerja |

### 4.6 Pengujian dan Dokumentasi

**Tabel 4.6 Kebutuhan Pengujian dan Dokumentasi**

| Kode | Kebutuhan | Verifikasi |
| --- | --- | --- |
| NFR-QA-01 | Harus tersedia unit test untuk business rule dan integration test untuk alur lintas domain, tanpa defect blocker atau critical pada fitur yang didemonstrasikan. | AC-SYS-04 |
| NFR-QA-02 | Harus tersedia README (cara menjalankan), ERD, data dictionary, API contract, test case beserta bukti hasil, serta daftar known issues dan backlog. | AC-SYS-05 |

## 5. Kebutuhan Perilaku Sistem

### 5.1 Use Case Diagram

Use case diagram pada Gambar 5.1 menggambarkan interaksi antara sembilan aktor dan Sistem SCM & Production PT Jatim Food Nusantara. Diagram memuat 32 use case (UC-01 sampai UC-32) yang terbagi ke dalam beberapa kelompok: autentikasi, pengelolaan master data (termasuk Master Harga Standar Item RM & Jasa pada UC-30 serta Master Parameter QC pada UC-31), penjualan dan retur multi-satuan, produksi, gudang dan stok, pengendalian mutu in-process per lini WO (UC-32) & QC akhir, pengiriman, serta pelaporan dan audit.

Use case Login & Verifikasi MFA (UC-01) digunakan oleh seluruh aktor sebagai syarat sebelum mengakses fungsi lain. Pada diagram, setiap aktor terhubung ke UC-01 dengan garis berwarna sesuai aktornya. Seluruh aktor juga dapat mengakses UC-29 (Export Laporan, Master Data & Dokumen Excel/PDF) sesuai pembatasan data dan format pada Tabel 2.4.

*[Gambar: lihat file .docx]*

*Gambar 5.1 Use Case Diagram Sistem SCM & Production PT Jatim Food Nusantara*

*[Gambar: lihat file .docx]*

### 5.2 Daftar Use Case

**Tabel 5.1 Daftar Use Case**

| ID | Nama Use Case | Aktor | Deskripsi Singkat | FR Terkait |
| --- | --- | --- | --- | --- |
| UC-01 | Login & Verifikasi MFA | Seluruh aktor | Pengguna masuk ke sistem dengan username & kata sandi. Pada login pertama akun baru wajib membuat PIN sandi 6 digit untuk mengaktifkan MFA; login berikutnya diverifikasi dengan Email OTP (online) atau PIN sandi (offline), atau recovery code (khusus Admin Master Data). Layar terkunci setelah tidak aktif tanpa memutus sesi; batas sesi absolut 24 jam. | FR-SYS-01, FR-SYS-02 |
| UC-02 | Kelola Master User & Level | Admin Master Data | Mengelola akun pengguna (tambah, ubah, nonaktifkan, unlock, reset TOTP, regenerasi recovery code) dan penetapan level/peran akun; pengelolaan Master Role & matriks permission dipisahkan pada UC-34. | FR-SYS-06 |
| UC-03 | Kelola Master Satuan, Konversi Satuan, Customer & Item | Admin Master Data | Mengelola Master Satuan (units), Konversi Satuan Jual FG (item_unit_conversions: Pack/Dus/Karton/Pallet), data customer, dan Master Item terpadu (items: FG, RM, JASA, QC_CONSUMABLE) beserta Margin Jual Standar FG. Role lain hanya membaca. Berat bersih FG dipakai untuk target WIP KG L1 dan L2. | FR-D1-01 |
| UC-04 | Kelola Master Warehouse & Location | Admin Master Data | Mengelola master gudang (WH-RM, WH-FG, WH-DEFECT) dan lokasi. | FR-D2-01 |
| UC-05 | Kelola Skema Diskon & Harga Reject | Manager Sales | Mengonfigurasi Skema Diskon Bertingkat (1 tabel discount_schemes + tiers jsonb berbasis satuan dasar PCS), Margin Minimum, dan Harga Khusus Reject (per satuan dasar PCS). | FR-D1-02, FR-D1-04 |
| UC-06 | Kelola Master BOM (RM & Jasa/Utilitas) | PPIC Manager | PPIC Manager mengisi L1 sampai L3 dengan mode Per 1 PCS atau Per Batch dan reserve_pct, lalu memilih versi default melalui Jadikan Default. | FR-D3-01, FR-D3-02b\* |
| UC-07 | Kelola Sales Order (Reguler & Reject) | Sales Staff | Membuat dan mengajukan SO Reguler/SO-REJ dengan kalkulasi diskon dan Validasi 3 Zona, serta memantau pemenuhan SO. | FR-D1-05 sampai FR-D1-08, FR-D1-10 |
| UC-08 | Approval Sales Order & Approval Berjenjang | Manager Sales, Manajemen / Pimpinan | Manager Sales menyetujui atau mengembalikan SO zona Aman/Peringatan; Manajemen/Pimpinan (Direksi) memutuskan SO zona Bahaya. | FR-D1-07, FR-D1-09, FR-D1-18 |
| UC-09 | Ajukan Retur Penjualan | Sales Staff | Mengajukan RET berdasarkan DO berstatus Diterima sesuai item dan kuantitas barang yang diterima pada DO tersebut, dengan minimal 1.000 PCS, batas kumulatif 20%, dan tampilan durasi sejak received_at. | FR-D1-11 |
| UC-10 | Approval Retur Verified Defect | Manager Sales | Memberi ACC pada RET yang telah berstatus Verified Defect untuk diteruskan ke gudang. | FR-D1-12 |
| UC-11 | Kelola Production Order (PRO) | Production Staff (PPIC Manager hanya melihat) | Production Staff membuat PRO dari satu SO atau konsolidasi SO, termasuk PRO Tambahan, memecahnya menjadi seluruh WO (L1, L2, L3), dan merilis PRO/seluruh WO di awal agar antrean SPBB Awal tampil semua di Gudang per WO. Snapshot membedakan qty_recipe dan qty_reserve. Target L1 dan L2 dalam KG, sedangkan L3 dalam PCS. | FR-D3-03, FR-D3-04, FR-D3-09, FR-D3-12 |
| UC-12 | Rilis & Eksekusi Work Order (L1, L2, L3) | Production Staff | Production Staff merilis seluruh WO di awal (memotong saldo sisa aktif WH-PROD secara FEFO berurutan L1 -> L2 -> L3 sebelum memicu SPBB Awal per WO untuk selisih netto), lalu menjalankan eksekusi WO secara berurutan memakai bahan yang sudah siap di WH-PROD (tahap berikutnya hanya dimulai setelah tahap sebelumnya Completed & LULUS QC), mencatat eksekusi, utilitas, dan sisa bahan layak pakai, serta melakukan Rework memakai bahan cadangan sampai lulus QC. SPBB Awal L1 sampai L3 dirilis sekaligus. Stok kurang tetap Released dengan SPBB Awal berstatus Requested ke Gudang. | FR-D3-05, FR-D3-06, FR-D3-07, FR-D2-08 |
| UC-13 | Ajukan Request SPBB Lanjutan | Production Staff | Mengajukan tambahan bahan baku hanya sebagai pengecualian bila cadangan Rework yang dialokasikan dari Master BOM sudah habis dan bahan tetap kurang, wajib alasan kenapa bahan tersebut habis dan PPIC diberi notifikasi, terhubung ke SPBB Awal (parent_spbb_id). Bukan jalur biasa untuk perbaikan QC. Output L1 dan L2 dalam KG. Utilitas dicatat dari meter kumulatif. | FR-D2-06 |
| UC-14 | Input PRO Result | Production Staff | Mencatat hasil akhir produksi berstatus Pending QC setelah seluruh WO Completed dan lulus QC, mengunci snapshot HPP bersih (setelah pengurang sisa bahan WH-PROD, termasuk sisa bahan cadangan yang tidak terpakai) dan mengunci perubahan sisa bahan PRO. Plafon HPP dan HPP Resep Murni ditampilkan terpisah. | FR-D3-08, FR-D3-09, FR-D3-10 |
| UC-15 | Kelola Receiving RM (Batch/Lot & Expiry) | Warehouse Staff | Mencatat penerimaan bahan baku ke WH-RM dengan Batch/Lot unik dan expired_date wajib. | FR-D2-02, FR-D2-13 |
| UC-16 | Kelola SPBB FEFO (Awal dan Lanjutan) | Warehouse Staff | Warehouse Staff memproses antrean SPBB seluruh WO yang telah dirilis di awal (pengeluaran per WO dari WH-RM ke WH-PROD) serta SPBB Lanjutan dengan prioritas FEFO, blokir batch Expired, dan split batch. SPBB Awal berstatus Requested stok kurang tetap diproses Gudang dan tersedia tombol + Terima / Restok RM. | FR-D2-06, FR-D2-07, FR-D2-13 |
| UC-17 | Kelola IR Receipt & Return Receipt | Warehouse Staff | Memposting hasil IR (Accepted ke WH-FG, Rejected ke WH-DEFECT, Hold tidak diposting) dan menerima barang retur defect ke WH-DEFECT. | FR-D2-09, FR-D2-10, FR-D2-11 |
| UC-18 | Monitor Umur Stok & Kartu Stok (Ledger) | Warehouse Staff, PPIC Manager, Production Staff | Melihat status umur batch bahan baku di WH-RM & sisa WH-PROD (Aktif, Near-Expiry, Expired), saldo, dan riwayat mutasi dari Stock Ledger. | FR-D2-03, FR-D2-04, FR-D2-05 |
| UC-19 | Barang Keluar DO | Warehouse Staff | Mengeluarkan barang fisik sesuai alokasi so_id untuk DO, mengubah status DO menjadi Kirim, dan memperbarui progres SO. | FR-D2-12, FR-D2-13 |
| UC-20 | Lihat Antrean WO Menunggu Pemeriksaan QC | QC Inspector | Melihat antrean WO L1, L2, dan L3 yang selesai dikerjakan dan menunggu pemeriksaan QC. pemeriksaan QC dilakukan pada tiap WO sesudah tahap itu selesai. | FR-D4-12\* |
| UC-21 | Kelola Inspection Report (Parameter Mutu Dinamis) | QC Inspector | Membuat IR atas PRO Result dengan parameter mutu aktif (FINAL_IR), membagi qty Accepted, Hold (wajib disertai catatan alasan Hold), dan Rejected. | FR-D4-01, FR-D4-02, FR-D4-03 |
| UC-22 | Selesaikan Hold & Disposisi Reject | QC Inspector | Menyelesaikan status Hold (Release/Confirm) dan menetapkan disposisi Dijual Kembali pada barang Rejected. | FR-D4-04, FR-D4-05 |
| UC-23 | Verifikasi IR Retur & Buat IR Retur | QC Inspector | Memverifikasi dokumen IR historis untuk klaim retur dan membuat IR Retur atas barang fisik yang kembali. | FR-D4-09, FR-D4-10, FR-D1-12 |
| UC-24 | Kelola Delivery Order (Reguler, REJ, Pengganti) | Logistics Staff | Membuat DO Reguler, DO-REJ, dan DO Pengganti sesuai batas saldo dan sisa qty SO. Form DO menampilkan Stok Tersedia dan tombol Buat DO nonaktif bila stok 0. Field stock_fg, stock_fg_base, stock_defect, dan stock_defect_base ada pada item daftar SO terbuka untuk DO. Nilai tanpa _base memakai satuan pesanan dan nilai _base memakai PCS. Peringatan Stok Kurang hanya tampilan. | FR-D4-06, FR-D4-07, FR-D4-11 |
| UC-25 | Konfirmasi DO Diterima (received_at) | Logistics Staff | Mengubah status DO dari Kirim menjadi Diterima dan mencatat received_at. | FR-D4-08 |
| UC-26 | Lihat Laporan Penjualan & Laba Rugi | Sales Staff, Manager Sales, Manajemen / Pimpinan | Melihat Laporan Penjualan (reports/sales), Laporan Status & Pemenuhan SO (reports/so-status), dan Laporan Laba Rugi dengan filter periode, pelanggan, item, tipe SO, dan status SO. Sales Staff hanya melihat Laporan Penjualan & Status SO (tanpa Laba Rugi). | FR-D1-10, FR-D1-13 |
| UC-27 | Lihat Laporan Produksi & HPP | PPIC Manager, Manager Sales, Manajemen / Pimpinan | Melihat status PRO/WO dan rekap HPP per level beserta HPP per unit. | FR-D3-08, FR-D3-11, FR-D3-15 |
| UC-28 | Lihat Master Log Activity | Admin Master Data, Manajemen, Manager Sales | Menelusuri jejak audit append-only dengan filter periode, domain, user, atau nomor dokumen. | FR-SYS-03 |
| UC-29 | Export Laporan, Master Data & Dokumen (Excel/PDF) | Seluruh aktor (sesuai matriks Tabel 2.4) | Mengekspor setiap laporan ke format PDF dan Excel, serta mengekspor daftar data master dan dokumen operasional (SPBB, IR, DO/surat jalan) sesuai filter aktif dan matriks hak akses peran. | FR-SYS-07\*, FR-SYS-08\*, FR-D1-15\*, FR-D2-14\*, FR-D3-13\*, FR-D4-13\* |
| UC-30 | Kelola Master Harga Standar Item | PPIC Manager | Mengelola Master Harga/Tarif Standar Item (item_standard_costs) secara terpisah dari tabel items, mencakup bahan baku fisik (RM), utilitas/jasa (JASA: listrik, air, gas), dan Perlengkapan QC. Hanya PPIC Manager yang memiliki akses. | FR-D3-02 |
| UC-31 | Kelola Master Parameter QC | Admin Master Data, QC Inspector | Mengelola Master Parameter Mutu QC (qc_parameters) per tahap inspeksi (WO_L1, WO_L2, WO_L3, pemeriksaan QC, FINAL_IR), meliputi tipe uji (BOOLEAN_STATUS, NUMERIC_MIN, NUMERIC_MAX, NUMERIC_RANGE), batas standar, dan label hasil. | FR-D4-14\* |
| UC-32 | Inspeksi QC In-Process per Lini WO (L1, L2, L3) | QC Inspector | Melakukan pengecekan mutu wajib pada setiap lini WO (L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan) berdasarkan qc_parameters, menerbitkan QCI-YYYYMM-XXXX, dan menetapkan LULUS/TIDAK_LULUS sebagai gatekeeper mulai eksekusi (In Progress) WO berikutnya atau input PRO Result. Hasil tidak lulus mengubah WO menjadi Rework untuk diperbaiki memakai cadangan Rework yang dialokasikan di WH-PROD, lalu diinspeksi ulang sampai lulus. | FR-D4-15\* |
| UC-33 | Kelola Kredit Limit Customer | Manajemen / Pimpinan | Mengelola Batas Kredit Permanen, Batas Kredit Sementara (periode mulai sampai selesai, alasan wajib, serta pengakhiran manual tanpa menimpa limit normal), dan Termin Pembayaran customer. Hanya dapat diakses Manajemen/Pimpinan (Direksi). | FR-D1-16 |
| UC-34 | Kelola Role User | Admin Master Data | Mengelola CRUD Master Role dan matriks hak akses dinamis (12 permission). Sembilan peran inti tidak dapat dihapus, hak inti Admin tidak dapat dicabut, dan Admin tidak memiliki hak tulis Master BOM. | FR-SYS-12 |

### 5.2 Spesifikasi Use Case

#### 5.3.1 UC-01 Login & Verifikasi MFA

| **UC-01 Login & Verifikasi MFA** |  |
| --- | --- |
| **Aktor** | Seluruh aktor: Admin Master Data, Sales Staff, Manager Sales, PPIC Manager, Production Staff, Warehouse Staff, QC Inspector, Logistics Staff, dan Manajemen/Pimpinan. |
| **Deskripsi singkat** | Pengguna masuk ke sistem dengan username dan kata sandi. Pada login pertama kali (mfa_enabled = false), pengguna wajib mengatur PIN sandi 6 digit yang otomatis mengaktifkan MFA (mfa_enabled = true). Pada login berikutnya, sistem memverifikasi dengan Email OTP (mode online via SMTP) atau PIN sandi (mode offline), atau recovery code sekali pakai (khusus Admin Master Data). Layar terkunci setelah tidak aktif tanpa memutus sesi; batas sesi absolut 24 jam. |
| **Precondition** | Akun pengguna sudah dibuat oleh Admin Master Data dan berstatus aktif. Level/peran pengguna sudah ditetapkan. Alamat email pengguna terdaftar aktif pada akun (untuk mode online SMTP) dan server terkonfigurasi dalam mode MFA online (Email OTP) atau offline (PIN sandi). |
| **Postcondition** | Berhasil: session baru terbentuk (diregenerasi), permission sesuai peran termuat, pengguna masuk ke dashboard, dan login tercatat di Master Log Activity.<br>Gagal: session tidak terbentuk dan akses ke sistem ditolak. |
| **Alur normal** | 1. Pengguna membuka halaman login dan mengisi username serta kata sandi. 2. Sistem memvalidasi kredensial terhadap hash kata sandi.<br>3. Jika login pertama kali (first_login_completed_at IS NULL / mfa_enabled = false): sistem langsung menampilkan form Buat PIN Sandi (6 digit angka) tanpa meminta OTP. Pengguna menginput PIN & konfirmasi PIN; sistem menyimpan pin_hash, pin_set_at, first_login_completed_at, menyalakan mfa_enabled = true, mencatat log PIN_SETUP, lalu melanjutkan ke langkah 6.<br>4. Jika sudah pernah login pertama (mfa_enabled = true): pada mode online (SMTP aktif), sistem membangkitkan kode Email OTP (masa berlaku mis. 5 menit), menyimpan hash ke email_otp_codes, dan mengirim ke email terdaftar; pada mode offline, sistem langsung menampilkan form input PIN Sandi.<br>5. Pengguna memasukkan kode Email OTP (online) atau PIN Sandi 6 digit (offline); sistem memvalidasi kecocokan hash, masa berlaku, dan anti-replay. 6.Sistem meregenerasi session, memuat permission sesuai peran, memperbarui last_login_at, dan menampilkan dashboard. 7. Sistem mencatat aktivitas login ke Master Log Activity (payload mencatat metode: FIRST_LOGIN, EMAIL_OTP, atau OFFLINE_PIN). |
| **Alur alternatif / kegagalan** | A1. Kredensial salah: login ditolak, failed_login_count bertambah, dan pengguna kembali ke form login.<br>A2. Mode offline atau layanan SMTP tidak tersedia/gagal kirim OTP pada akun yang sudah aktif MFA: sistem menyediakan jalur verifikasi menggunakan PIN Sandi 6 digit (pin_hash) atau recovery code sekali pakai (khusus Admin Master Data) agar operasional tetap berjalan.<br>A3. Pengguna tidak menerima email OTP pada mode online: pengguna dapat meminta kirim ulang OTP (dengan jeda cooldown), memakai PIN Sandi, atau memasukkan recovery code sekali pakai.<br>A4. Kode OTP salah/kedaluwarsa/sudah dipakai, atau PIN Sandi salah: login ditolak, failed_login_count bertambah (bila mencapai batas percobaan gagal, akun dikunci sementara via locked_until untuk mencegah brute-force PIN 6 digit/OTP), tercatat di log (OTP_FAILED/PIN_FAILED), dan sesi tidak terbentuk.<br>A5. Format PIN awal bukan 6 digit angka atau konfirmasi PIN tidak cocok: penyimpanan ditolak dan pengguna memperbaiki input.<br>A6. Tidak aktif: layar terkunci dan dibuka dengan PIN; setelah 24 jam sesi berakhir dan pengguna diarahkan ke halaman login.<br>A7. Pengguna logout: session dan cookie dihapus; form tanpa token CSRF ditolak. |
| **Validasi & pesan kesalahan** | Username atau kata sandi kosong: “Username dan kata sandi wajib diisi.” Kredensial tidak cocok: “Username atau kata sandi salah.” Format PIN awal tidak valid: “PIN sandi wajib berupa 6 digit angka dan konfirmasi PIN harus sesuai.” PIN sandi salah (mode offline): “PIN sandi tidak valid. Silakan coba kembali.” Kode OTP salah, kedaluwarsa, atau sudah dipakai: “Kode OTP tidak valid, sudah kedaluwarsa, atau sudah digunakan.” Recovery code tidak valid atau sudah dipakai: “Recovery code tidak valid atau sudah digunakan.” Sesi melewati 24 jam: “Sesi berakhir. Silakan login kembali.” Token CSRF tidak valid: “Sesi form tidak valid. Muat ulang halaman dan coba lagi.”Akun terkunci sementara (brute-force password/OTP/PIN): “Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.” |
| **Catatan / keputusan** | FR: FR-SYS-01, FR-SYS-02. NFR: NFR-SEC-01 sampai NFR-SEC-04, NFR-SEC-06. AC: AC-SYS-03. MFA (Email OTP / PIN offline / TOTP) hanya menyala setelah akun berhasil menyelesaikan login pertama dan membuat PIN sandi 6 digit (users.mfa_enabled berubah dari false menjadi true). Setelah aktif, MFA tidak boleh di-bypass; mode online memakai Email OTP (SMTP / Mailpit lokal), sedangkan mode offline memakai PIN sandi (users.pin_hash). |

#### 5.3.2 UC-02 Kelola Master User & Level

| **UC-02 Kelola Master User & Level** |  |
| --- | --- |
| **Aktor** | Admin Master Data. |
| **Deskripsi singkat** | Admin Master Data mengelola akun pengguna: menambah, mengubah, menonaktifkan, membuka kunci akun terkunci, reset TOTP Authenticator, regenerasi recovery code, serta menetapkan level/peran pengguna (sedangkan CRUD Master Role & matriks permission dikelola terpisah pada UC-34). |
| **Precondition** | Admin Master Data sudah login melalui UC-01.<br>Level/peran dasar sesuai sembilan aktor sudah tersedia. |
| **Postcondition** | Data user dan level tersimpan.<br>Perubahan hak akses berlaku pada login berikutnya milik user terkait.<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Admin membuka menu Master User & Level.<br>2. Admin memilih tambah/ubah user atau aksi keamanan akun (nonaktifkan, unlock, reset TOTP, regenerasi recovery code).<br>3. Admin mengisi data user (nama, username, email aktif, level/role yang sudah terdaftar pada UC-34, status).<br>4. Sistem memvalidasi data (username dan email unik, role valid, field wajib terisi).<br>5. Sistem menyimpan data. Kata sandi disimpan dalam bentuk hash.<br>6. Untuk user baru, akun dibuat dengan status mfa_enabled = false (pin_hash = NULL, first_login_completed_at = NULL) dan recovery code sekali pakai disiapkan (khusus Admin Master Data); MFA akan aktif otomatis setelah pengguna menyelesaikan login pertama dan membuat PIN sandi 6 digit.<br>7. Sistem mencatat aksi ke Master Log Activity. |
| **Alur alternatif / kegagalan** | A1. Username sudah dipakai: data ditolak dan Admin memperbaiki input.<br>A2. Level yang dipilih tidak valid: data ditolak.<br>A3. Admin menonaktifkan user: user tidak dapat login, riwayat transaksi dan log tetap utuh.<br>A4. Pengguna selain Admin mencoba mengakses menu: akses ditolak. |
| **Validasi & pesan kesalahan** | Field wajib kosong: “Field [nama field] wajib diisi.”<br>Username duplikat: “Username sudah digunakan.”<br>Level tidak valid: “Level tidak valid.”<br>Kata sandi tidak memenuhi ketentuan: “Kata sandi tidak memenuhi ketentuan.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk aksi ini.” |
| **Catatan / keputusan** | FR: FR-SYS-06. NFR: NFR-SEC-01, NFR-SEC-07. Keputusan: user tidak dihapus permanen, tetapi dinonaktifkan, agar jejak Master Log Activity tetap utuh. Pengelolaan CRUD Master Role dan matriks hak akses dinamis (FR-SYS-12) dipisahkan ke UC-34 (Kelola Role User). |

#### 5.3.3 UC-03 Kelola Master Satuan, Konversi Satuan, Customer & Item

| UC-03 Kelola Master Satuan, Konversi Satuan, Customer & Item |  |
| --- | --- |
| **Aktor** | Admin Master Data (membuat, mengubah, melihat).<br>Sales Staff, Manager Sales, PPIC Manager, Production Staff, Warehouse Staff, QC Inspector, dan Logistics Staff (hanya membaca). |
| **Deskripsi singkat** | Admin mengelola Master Satuan (units), Konversi Satuan Jual FG (item_unit_conversions: PCS, PACK, DUS, KARTON, PALLET), data customer, dan Master Item terpadu (items: FG, RM, JASA non-inventori untuk listrik/air/gas, serta QC_CONSUMABLE) beserta Margin Jual Standar FG. Role lain hanya dapat membaca. |
| **Precondition** | Admin Master Data sudah login melalui UC-01.<br>Untuk item FG, relasi dengan Master BOM dikelola oleh D3 melalui UC-06. |
| **Postcondition** | Data customer atau item FG tersimpan atau berubah.<br>Transaksi yang sudah ada tidak berubah.<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Admin membuka menu Master Satuan (units), Master Konversi Satuan Jual, Master Customer, atau Master Item.<br>2. Untuk satuan, Admin mengisi kode unik (PCS, PACK, DUS, KARTON, PALLET, KG, GRAM, LITER, KWH, M3) dan nama satuan.<br>3. Untuk Master Item, Admin mengisi kode unik, nama, memilih tipe item (FG, RM, JASA non-inventori untuk listrik/air/gas, atau QC_CONSUMABLE), serta satuan dasar (unit_id) dari dropdown Master Satuan — tanpa input harga pada form identitas item. Khusus FG, Admin mengisi Margin Jual Standar pada item_selling_prices.<br>4. Untuk Konversi Satuan Jual FG (item_unit_conversions), Admin memilih item FG, memilih satuan jual (PACK, DUS, KARTON, PALLET, PCS), mengisi conversion_factor (> 0, jumlah satuan dasar per 1 satuan jual), dan menandai satuan default penjualan.<br>5. Sistem memvalidasi kelengkapan, keunikan kode/kombinasi, validitas unit_id aktif, dan menyimpan data beserta log aktivitas. |
| **Alur alternatif / kegagalan** | A1. Kode sudah dipakai: data ditolak.<br>A2. Role selain Admin mencoba menambah/mengubah: ditolak, hanya dapat membaca.<br>A3. Customer atau item yang sudah dipakai transaksi: tidak dapat dihapus, hanya dinonaktifkan. |
| **Validasi & pesan kesalahan** | Kode kosong atau duplikat: “Kode sudah digunakan atau belum diisi.”<br>Nama kosong: “Nama wajib diisi.”<br>Satuan tidak valid: “Satuan wajib dipilih dari daftar Master Satuan yang aktif.”<br>Konversi satuan tidak valid: “Faktor konversi satuan jual harus lebih dari 0 dan kombinasi item-satuan tidak boleh duplikat.”<br>Margin Jual Standar tidak valid: “Margin jual standar harus berupa angka lebih dari 0 dan tidak lebih kecil dari margin minimum.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk aksi ini.” |
| **Catatan / keputusan** | FR: FR-D1-01. BR: BR-01. Harga jual reguler tidak lagi diinput sebagai nominal statis, melainkan dihitung otomatis dari Estimasi HPP per Unit (API D3) ditambah Margin Jual Standar agar selalu selaras dengan Floor Price (Margin Minimum), diskon bertingkat, dan Laporan Laba Rugi. Data yang sudah dipakai transaksi dinonaktifkan, bukan dihapus. Pengelolaan Batas Kredit Permanen dan Batas Kredit Sementara customer dikelola terpisah pada UC-33 oleh Manajemen/Pimpinan; data kredit disembunyikan dan diblokir (HTTP 403) bagi Admin Master Data. |

#### 5.3.4 UC-04 Kelola Master Warehouse & Location

| **UC-04 Kelola Master Warehouse & Location** |  |
| --- | --- |
| **Aktor** | Admin Master Data (membuat, mengubah, melihat).<br>Warehouse Staff dan PPIC Manager (hanya membaca). |
| **Deskripsi singkat** | Admin mengelola master gudang (WH-RM, WH-FG, WH-DEFECT) dan lokasi penyimpanan di dalam gudang. |
| **Precondition** | Admin Master Data sudah login melalui UC-01. |
| **Postcondition** | Master gudang dan lokasi tersimpan dan dapat dipilih pada transaksi gudang (Receiving, SPBB, IR Receipt, Return Receipt, DO).<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Admin membuka menu Master Warehouse & Location.<br>2. Admin memilih tambah/ubah gudang atau lokasi.<br>3. Admin mengisi kode dan nama gudang, atau kode lokasi beserta gudang induknya.<br>4. Sistem memvalidasi keunikan kode dan kelengkapan data.<br>5. Sistem menyimpan data dan mencatat log. |
| **Alur alternatif / kegagalan** | A1. Kode gudang atau lokasi sudah dipakai: ditolak.<br>A2. Lokasi masih memiliki saldo stok: tidak dapat dinonaktifkan.<br>A3. Warehouse Staff mencoba mengubah master: ditolak, hanya dapat membaca. |
| **Validasi & pesan kesalahan** | Kode duplikat: “Kode gudang atau lokasi sudah digunakan.”<br>Gudang induk belum dipilih: “Gudang induk wajib dipilih untuk lokasi.”<br>Lokasi masih berisi stok: “Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk aksi ini.” |
| **Catatan / keputusan** | FR: FR-D2-01. BR: BR-01, BR-05.<br>Catatan: WH-PROD dipakai pada alur SPBB, tetapi FR-D2-01 hanya menyebut WH-RM, WH-FG, dan WH-DEFECT. Disarankan WH-PROD ditambahkan pada master gudang. |

#### 5.3.5 UC-05 Kelola Skema Diskon & Harga Reject

| **UC-05 Kelola Skema Diskon & Harga Reject** |  |
| --- | --- |
| **Aktor** | Manager Sales (membuat, mengubah, melihat).<br>Admin Master Data (hanya membaca).<br>Sales Staff (hanya membaca). |
| **Deskripsi singkat** | Mengonfigurasi Skema Diskon Bertingkat dalam satu tabel (discount_schemes dengan kolom tiers jsonb berbasis satuan dasar PCS, metode Progresif atau All-Unit, Margin Minimum) dan Skema Harga Khusus Reject (per satuan dasar PCS). |
| **Precondition** | Manager Sales sudah login melalui UC-01.<br>Master Item FG sudah tersedia (UC-03). |
| **Postcondition** | 1. Skema diskon atau harga khusus Reject tersimpan dan dipakai pada kalkulasi SO baru.<br>2. SO yang sudah Approved tidak berubah.<br>3. Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Pengguna membuka menu Skema Diskon & Harga Reject.<br>2. Memilih metode Progresif atau All-Unit, mengisi tier kuantitas (PCS), persen diskon, dan Margin Minimum.<br>3. Mengisi Harga Khusus Reject per 1 PCS.<br>4. Sistem memvalidasi, menyimpan, dan mencatat log. |
| **Alur alternatif / kegagalan** | A1. Rentang tier tumpang tindih atau tidak berurutan: ditolak.<br>A2. Persentase di luar batas: ditolak.<br>A3. Harga khusus Reject &lt;= 0: ditolak.<br>A4. Role selain Manager Sales mencoba mengubah: ditolak oleh RBAC server. |
| **Validasi & pesan kesalahan** | Rentang tier tidak valid: “Rentang tier tidak boleh tumpang tindih.”<br>Persentase diskon di luar batas: “Persentase diskon harus antara 0 dan 100.”<br>Margin Minimum tidak valid: “Margin minimum harus berupa angka dan tidak boleh negatif.”<br>Persen diskon tidak valid: ditolak dengan pesan validasi.<br>Harga reject tidak valid: “Harga khusus Reject harus lebih dari 0.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk aksi ini.” |
| **Catatan / keputusan** | FR: FR-D1-02, FR-D1-04. BR: BR-15a, BR-15c. AC: AC-D1-02, AC-D1-03.<br>Rumus: Harga Jual Normal = Estimasi HPP per unit × (1 + Margin Jual Standar); Floor Price = HPP per unit × (1 + Margin Minimum), dengan Margin Jual Standar ≥ Margin Minimum. Contoh AC-D1-03: HPP Rp 7.000 dengan Harga Jual Normal Rp 10.000 (HPP + Margin Standar ~42,86%) dan Margin Minimum 15% menghasilkan Floor Price Rp 8.050 serta Diskon Maksimal Aman 19,5%.<br>Asumsi: perubahan skema berlaku untuk SO baru atau rekalkulasi, tidak mengubah SO yang sudah Approved (final). |

#### 5.3.6 UC-06 Kelola Master BOM (RM & Jasa/Utilitas)

| UC-06 Kelola Master BOM (RM & Jasa/Utilitas) |  |
| --- | --- |
| **Aktor** | PPIC Manager (membuat, mengubah, melihat).<br>Production Staff (hanya membaca). |
| **Deskripsi singkat** | Mengelola resep bahan baku fisik (RM) dan rincian pemakaian utilitas non-inventori (JASA: listrik, air, gas) per level WO untuk setiap FG pada satu tabel bom_items, sehingga tarif Overhead Utilitas per unit dasar FG per level terhitung otomatis dari harga standar (UC-30) tanpa masuk gudang WH-RM maupun memicu SPBB. |
| **Precondition** | PPIC Manager sudah login melalui UC-01.<br>Master Item FG, RM, & JASA (UC-03) serta Master Harga Standar Item aktif pada item_standard_costs (UC-30) sudah tersedia. |
| **Postcondition** | Master BOM (RM, JASA, Perlengkapan QC) tersimpan sebagai versi; estimasi HPP memakai versi default. Transaksi PRO/WO lama tidak berubah (snapshot). Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. PPIC membuka menu Master BOM dan memilih item FG.<br>2. Pada L1, L2, L3 menambahkan RM, JASA, dan Perlengkapan QC beserta takaran dan cadangan.<br>3. Sistem memvalidasi dan menyimpan versi baru.<br>4. PPIC memilih Jadikan Default (ditolak bila ada item tanpa harga standar aktif). |
| **Alur alternatif / kegagalan** | A1. RM tidak ditemukan pada master item atau komponen utilitas tidak aktif/belum memiliki tarif standar aktif: ditolak.<br>A2. Takaran ≤ 0 atau tarif utilitas negatif/bukan angka: ditolak.<br>A3. Kode komponen utilitas duplikat atau satuan tidak dipilih dari Master Satuan (units) aktif: ditolak.<br>A4. Production Staff mencoba mengubah: ditolak, hanya dapat membaca.<br>A5. BOM, harga standar RM, atau tarif utilitas diubah setelah PRO/WO dibuat: HPP PRO/WO yang sudah tercatat tidak berubah karena menggunakan snapshot. |
| **Validasi & pesan kesalahan** | Takaran tidak valid: “Takaran harus berupa angka lebih dari 0.”RM tidak ada: “Bahan baku tidak ditemukan pada master item.”Komponen utilitas tidak valid: “Komponen utilitas tidak ditemukan, tidak aktif, atau belum memiliki tarif standar aktif.”Kode utilitas duplikat / satuan salah: “Kode komponen utilitas sudah digunakan atau satuan tidak valid.”Tarif overhead tidak valid: “Tarif overhead harus berupa angka dan tidak boleh negatif.”Tanpa hak akses: “Anda tidak memiliki hak untuk mengubah BOM dan Preset Overhead.” |
| **Catatan / keputusan** | FR: FR-D3-01, FR-D3-02b\*. BR: BR-18a, BR-18b, BR-18g. AC: AC-D3-01, AC-D3-07, AC-D3-08.<br>Catatan: Identitas item JASA (listrik, air, gas) didaftarkan pada Master Item (UC-03), sedangkan harga/tarif standar RM dan JASA dikelola pada Master Harga Standar Item (UC-30). |

#### 5.3.7 UC-07 Kelola Sales Order (Reguler & Reject)

| **UC-07 Kelola Sales Order (Reguler & Reject)** |  |
| --- | --- |
| **Aktor** | Sales Staff (membuat, mengubah, mengajukan).<br>Manager Sales, PPIC Manager, Production Staff, dan Logistics Staff (membaca). |
| **Deskripsi singkat** | Sales Staff membuat dan mengajukan SO Reguler atau SO-REJ dengan kalkulasi diskon dan Validasi Pengaman HPP 3 Zona, batas kredit efektif, serta memantau pemenuhan SO. |
| **Precondition** | Sales Staff sudah login melalui UC-01.<br>Customer dan item FG tersedia, skema diskon aktif.<br>SO Reguler: API estimasi HPP D3 tersedia.<br>SO-REJ: ada saldo WH-DEFECT berstatus Siap Jual Reject dan Skema Harga Khusus Reject aktif. |
| **Postcondition** | SO tersimpan berstatus Draft dengan nomor unik, lalu Submitted setelah diajukan.<br>SO Approved bersifat final dan dapat dibaca D3 dan D4 melalui API.<br>qty_delivered, qty_remaining, dan status SO selalu mengikuti DO.<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Sales memilih tipe SO: Reguler atau Reject.<br>2. Sales memilih customer, memilih item FG, memilih satuan pesanan customer (unit_id dari item_unit_conversions: PCS, PACK, DUS, KARTON, atau PALLET), dan mengisi qty_ordered.<br>3. Sistem mengunci conversion_factor_snapshot dan menghitung qty_ordered_base = qty_ordered × conversion_factor_snapshot.<br>4. SO Reguler: sistem mengambil estimasi HPP dasar terbaru via API D3, menghitung Harga Jual Normal per satuan pesanan = (Estimasi HPP dasar × conversion_factor_snapshot) × (1 + Margin Jual Standar), lalu mengevaluasi Diskon Bertingkat Progresif dari discount_schemes.tiers berdasarkan qty_ordered_base (PCS) dan menjalankan Validasi 3 Zona serta pengecekan batas kredit efektif.<br>5. SO-REJ: sistem menghitung Harga Reject per satuan pesanan = reject_price × conversion_factor_snapshot dan memvalidasi qty_ordered_base &lt;= saldo WH-DEFECT (PCS) via API D2.<br>6. Sistem menyimpan SO Draft (SO-YYYYMM-XXXX atau SO-REJ-YYYYMM-XXXX), lalu Sales mengajukan menjadi Submitted. |
| **Alur alternatif / kegagalan** | A1. Data dasar tidak valid: SO tidak tersimpan dan sistem menampilkan pesan.<br>A2. Melebihi batas kredit: SO tetap Draft (Menunggu Pelunasan, Menunggu DP, atau Siap Dilanjutkan); Sales mencatat DP pada payment_confirmations.<br>A3. Zona Bahaya: Sales wajib mengisi non_profit_reason dan non_profit_notes; SO diteruskan ke Manajemen/Pimpinan (Direksi).<br>A4. SO dikembalikan Manager Sales ke Draft: Sales merevisi sesuai catatan lalu mengajukan ulang.<br>A5. API D3 atau D2 tidak dapat dipanggil: SO tidak tersimpan setengah jadi dan sistem menampilkan pesan kegagalan.<br>A6. SO tidak dapat dibatalkan karena tidak ada fitur Cancel. |
| **Validasi & pesan kesalahan** | Customer tidak valid: “Customer tidak valid. Pilih customer dari daftar master.”<br>Tidak ada item: “SO harus memiliki minimal satu item.”<br>Qty tidak valid: “Qty harus berupa angka lebih dari 0.”<br>Harga tidak valid: “Harga harus berupa angka lebih dari 0.”<br>Zona Peringatan: “Harga netto di bawah batas margin minimum. SO menunggu keputusan Manager Sales.”<br>Zona Bahaya tanpa alasan: “Alasan dan catatan non-profit wajib diisi.”<br>Melebihi batas kredit: SO disimpan sebagai Draft menunggu pelunasan atau DP.<br>SO-REJ melebihi saldo: “Qty melebihi saldo stok Reject yang tersedia.”<br>API gagal: “Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.” |
| **Catatan / keputusan** | FR: FR-D1-05, FR-D1-06, FR-D1-07, FR-D1-08, FR-D1-10. BR: BR-02, BR-09, BR-15a, BR-15c, BR-16. AC: AC-D1-01 sampai AC-D1-04, AC-D1-06, AC-D1-07.Contoh AC-D1-02: pembelian 2.500 pcs pada Harga Jual Normal Rp 10.000 (hasil Estimasi HPP + Margin Standar) dengan tier 0%, 3%, 5% menghasilkan total Rp 24.450.000 atau Rp 9.780 per pcs.SO-REJ melewati produksi (bypass D3) dan tidak memicu PRO/WO.Laporan Status & Pemenuhan SO ditampilkan melalui UC-26. |

#### 5.3.8 UC-08 Approval Sales Order & Approval Berjenjang

| **UC-08 Approval Sales Order & Approval Berjenjang** |  |
| --- | --- |
| **Aktor** | Manager Sales; Manajemen/Pimpinan (Direksi) untuk zona Bahaya. |
| **Deskripsi singkat** | Manager Sales menyetujui SO zona Aman/Peringatan atau mengembalikannya ke Draft; Manajemen/Pimpinan (Direksi) memutuskan SO zona Bahaya. |
| **Precondition** | Manager Sales atau Manajemen/Pimpinan sudah login melalui UC-01.<br>Ada SO berstatus Submitted atau Pending Approval (sesuai jenjang approval). |
| **Postcondition** | SO Approved: bersifat final, dapat dibaca D3 dan D4 melalui API.<br>SO dikembalikan: status Draft (Returned for Revision) beserta catatan revisi.<br>Keputusan tercatat di Master Log Activity. |
| **Alur normal** | 1. Manager Sales membuka antrean SO Submitted dan Pending Approval (zona Aman/Peringatan); untuk SO zona Bahaya (netto di bawah Estimasi HPP), antrean tampil pada Manajemen/Pimpinan (Direksi).<br>2. Penyetuju meninjau detail SO: item, qty, diskon, Harga Netto Akhir, zona HPP, status batas kredit/DP, serta non_profit_reason & non_profit_notes (khusus zona Bahaya).<br>3. Penyetuju memutuskan Approve sehingga status SO menjadi Approved.<br>4. Atau penyetuju mengembalikan SO ke Draft (Returned for Revision) dengan mengisi catatan revisi yang wajib diisi.<br>5. Sistem menyimpan keputusan dan mencatat log ke Master Log Activity.<br>6. SO Approved tersedia bagi D3 dan D4 melalui Service Contract/API baca SO. |
| **Alur alternatif / kegagalan** | A1. Pengguna di luar Manager Sales dan Manajemen/Pimpinan, atau di luar jenjangnya, mencoba menyetujui: ditolak.<br>A2. Pengembalian ke Draft tanpa catatan revisi: gagal disimpan.<br>A3. Rekalkulasi HPP mengubah zona: jenjang approval disesuaikan.<br>A4. SO yang sudah Approved: tidak dapat dikembalikan atau dibatalkan.<br>A5. Persetujuan ganda pada SO yang sama: hanya satu keputusan yang diproses. |
| **Validasi & pesan kesalahan** | Bukan penyetuju yang berwenang: “Anda tidak memiliki hak akses untuk menyetujui SO.”<br>Catatan revisi kosong: “Catatan revisi wajib diisi.”<br>SO sudah diproses: “SO ini sudah diproses dan tidak dapat diubah.”<br>Penyetuju tidak sesuai jenjang: ditolak (HTTP 403). |
| **Catatan / keputusan** | FR: FR-D1-07, FR-D1-09, FR-D1-18. BR: BR-02. AC: AC-D1-04, AC-D1-05, AC-D1-12. Tidak ada Cancel maupun Partial Cancel. Pilihan penyetuju hanya Approve atau kembalikan ke Draft. Untuk SO-REJ, SO Approved langsung menjadi dasar DO-REJ tanpa produksi. |

#### 5.3.9 UC-09 Ajukan Retur Penjualan

| **UC-09 Ajukan Retur Penjualan** |  |
| --- | --- |
| **Aktor** | Sales Staff. |
| **Deskripsi singkat** | Sales Staff mengajukan Form Retur (RET) berdasarkan DO berstatus Diterima sesuai item dan kuantitas barang yang diterima pada DO tersebut, dengan minimal 1.000 PCS dan batas kumulatif 20% per item SO. |
| **Precondition** | Sales Staff sudah login melalui UC-01.DO berstatus Diterima dan received_at tercatat (UC-25).Item memiliki pesanan minimal 1.000 PCS. |
| **Postcondition** | RET (RET-YYYYMM-XXXX) tersimpan berstatus Pending QC dan masuk antrean verifikasi QC (UC-23).<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Sales membuka Form Pengajuan Retur.<br>2. Sales memilih DO berstatus Diterima. Sistem menampilkan do_id, so_id, daftar item FG, dan kuantitas barang yang diterima pada DO tersebut.<br>3. Sales memilih item yang benar-benar diterima pada DO tersebut dan mengisi qty_return sesuai barang yang diterima (maksimal sebesar sisa kuantitas diterima pada DO yang belum pernah diretur). Tidak perlu mengunggah foto atau video.<br>5. Sistem menyimpan RET berstatus Pending QC dengan nomor otomatis.<br>6. QC memverifikasi dokumen IR historis (UC-23). Bila barang yang diterima, RET otomatis Cancelled dan Sales mengirim Dokumen Bukti IR ke customer. Bila Verified Defect, RET dilanjutkan ke UC-10.4. Sistem memvalidasi status DO (Diterima), menampilkan durasi sejak received_at, minimal 1.000 PCS, batas kumulatif 20%, kesesuaian item terhadap DO acuan, serta 0 &lt; qty_return ≤ sisa qty diterima pada DO. |
| **Alur alternatif / kegagalan** | A1. Retur kumulatif di atas 20%: exception_notes wajib diisi.<br>A2. DO belum berstatus Diterima: ditolak.<br>A3. Item tidak terdapat pada DO acuan atau qty_return melebihi kuantitas barang yang diterima pada DO: ditolak.<br>A4. Kegagalan penyimpanan: seluruh perubahan dibatalkan. |
| **Validasi & pesan kesalahan** | DO belum Diterima: “Retur hanya dapat diajukan untuk DO berstatus Diterima.”<br>Di bawah 1.000 PCS: item dinonaktifkan. Melebihi 20% tanpa catatan: “Catatan pengecualian wajib diisi.”<br>Item tidak sesuai DO: “Item yang diretur harus sesuai dengan item yang diterima pada DO.”<br>Qty tidak valid: “Qty retur harus lebih dari 0 dan tidak melebihi kuantitas barang yang diterima pada DO.”<br>Tidak ada item: “Pilih minimal satu item retur yang sesuai dengan barang yang diterima pada DO.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk aksi ini.” |
| **Catatan / keputusan** | FR: FR-D1-11, FR-D1-12 (bagian pembatalan otomatis). BR: BR-22a, BR-22b. AC: AC-D1-08, AC-D1-09.<br>Durasi dihitung dari received_at yang dicatat Logistics Staff pada UC-25.<br>Retur wajib sesuai item dan kuantitas barang yang benar-benar diterima pada DO acuan (termasuk memperhitungkan akumulasi retur sebelumnya bila ada). |

#### 5.3.10 UC-10 Approval Retur Verified Defect

| **UC-10 Approval Retur Verified Defect** |  |
| --- | --- |
| **Aktor** | Manager Sales. |
| **Deskripsi singkat** | Manager Sales memberi ACC pada RET berstatus Verified Defect agar dapat diteruskan ke gudang untuk Return Receipt. |
| **Precondition** | Manager Sales sudah login melalui UC-01.<br>RET berstatus Verified Defect hasil verifikasi dokumen IR oleh QC (UC-23). |
| **Postcondition** | RET berstatus Approved dan tersedia bagi D2 melalui API.<br>Setelah Return Receipt, status RET menjadi Replacement In Progress, lalu Completed setelah DO Pengganti terkirim.<br>Keputusan tercatat di Master Log Activity. |
| **Alur normal** | 1. Manager Sales membuka antrean RET berstatus Verified Defect.<br>2. Manager Sales meninjau DO asal, item, qty_return, dan hasil verifikasi IR.<br>3. Manager Sales memberi ACC. Status RET menjadi Approved.<br>4. Sistem menyimpan keputusan dan mencatat log.<br>5. Sistem menyediakan RET Approved bagi gudang (GET /api/v1/returns?status=approved). |
| **Alur alternatif / kegagalan** | A1. Pengguna non-Manager mencoba memberi ACC: ditolak.<br>A2. RET sudah Approved atau Cancelled: tidak dapat diputuskan ulang.<br>A3. RET Cancelled otomatis karena barang yang diterima: tidak masuk antrean Manager Sales.<br>A4. ACC ganda pada RET yang sama: hanya satu yang diproses. |
| **Validasi & pesan kesalahan** | Bukan Manager Sales: “Anda tidak memiliki hak akses untuk menyetujui retur.”<br>Status RET belum sesuai: “RET belum berstatus Verified Defect.”<br>RET sudah diproses: “RET ini sudah diproses dan tidak dapat diubah.” |
| **Catatan / keputusan** | FR: FR-D1-12. BR: BR-22b, BR-22c, BR-22d. AC: AC-D1-09.<br>Keputusan terbuka: BRD hanya mengatur ACC. Jalur penolakan retur oleh Manager Sales belum didefinisikan.<br>Diskon progresif awal tetap dipertahankan karena retur defect bukan pembatalan SO. |

#### 5.3.11 UC-11 Kelola Production Order (PRO)

| **UC-11 Kelola Production Order (PRO)** |  |
| --- | --- |
| **Aktor** | Production Staff.<br>PPIC Manager (hanya melihat). |
| **Deskripsi singkat** | Production Staff membuat PRO dari satu SO atau konsolidasi beberapa SO, termasuk PRO Tambahan untuk penggantian retur, memecahnya menjadi WO berlevel dan pemeriksaan QC tiap WO, serta merilis PRO/seluruh WO di awal. |
| **Precondition** | Production Staff sudah login melalui UC-01.Ada SO berstatus Approved atau Partially Delivered (dibaca melalui API D1).FG memiliki Master BOM per Level aktif dan item JASA utilitas (UC-06). |
| **Postcondition** | PRO tersimpan berstatus Draft dalam satuan dasar (PCS).WO-YYYYMM-XXXX-L1, L2, L3 terbentuk berstatus Draft dengan qc_status = PENDING.Kebutuhan RM fisik per level dan HPP standar per level (RM + JASA) terhitung; snapshot BOM RM, JASA, dan Perlengkapan QC tersimpan pada satu tabel wo_bom_snapshots. Komponen JASA tidak memicu SPBB maupun mutasi gudang.Aksi tercatat di Master Log Activity. Kebutuhan bahan fisik dihitung dari total takaran resep dan cadangan Rework pada Master BOM sebagai cadangan. |
| **Alur normal** | 1. Production Staff menarik daftar SO Approved/Partially Delivered melalui Service Contract/API D1 (mengacu qty_ordered_base dalam satuan dasar PCS).<br>2. Production Staff memilih jenis PRO: dari satu SO, konsolidasi beberapa SO Partially Delivered dengan item FG sama (qty_allocated & priority_order per SO disimpan), atau PRO Tambahan untuk SO yang kembali Partially Delivered akibat retur defect.<br>3. Sistem memvalidasi status SO serta ketersediaan Master BOM berstatus ACTIVE (komponen RM, JASA, dan Perlengkapan QC pada bom_items serta harga aktif pada item_standard_costs).<br>4. Sistem menghitung kebutuhan RM fisik per level dari total takaran resep dan cadangan Rework pada Master BOM (takaran per unit x qty target), pemakaian utilitas non-inventori JASA per level, dan HPP standar per level.<br>5. Sistem menyimpan PRO berstatus Draft dan memecahnya menjadi WO-L1 (Penggorengan), WO-L2 (Pembumbuan), WO-L3 (Pengemasan), dan pemeriksaan QC tiap WO (masing-masing berstatus Draft dengan qc_status = PENDING).<br>6. Sistem menyalin (snapshot) takaran BOM RM, JASA, dan Perlengkapan QC beserta harga/tarif standar dari item_standard_costs ke satu tabel wo_bom_snapshots.<br>7. QC Inspector memeriksa tiap WO sesudah tahap itu selesai (UC-20 dan UC-32). |
| **Alur alternatif / kegagalan** | A1. SO bukan Approved/Partially Delivered: PRO ditolak.<br>A2. FG tanpa Master BOM atau item JASA utilitas aktif: PRO ditolak.<br>A3. Konsolidasi dengan total qty_allocated tidak sama dengan qty PRO: ditolak.<br>A4. Konsolidasi dengan item FG berbeda: ditolak.<br>A5. Kegagalan penyimpanan: seluruh perubahan dibatalkan. |
| **Validasi & pesan kesalahan** | SO tidak memenuhi syarat: “PRO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered.”BOM belum ada: “Master BOM atau item JASA utilitas untuk item ini belum tersedia.”Alokasi tidak sama: “Total alokasi per SO harus sama dengan qty PRO.”Item FG berbeda: “Konsolidasi hanya dapat dilakukan untuk item FG yang sama.”Qty tidak valid: “Qty harus berupa angka lebih dari 0.”Hak akses: “Anda tidak memiliki hak untuk membuat atau mengubah PRO.” Retur Approved dan Replacement In Progress yang masih mempunyai sisa belum teralokasi dapat dipilih untuk PRO Tambahan. |
| **Catatan / keputusan** | FR: FR-D3-03, FR-D3-04, FR-D3-09, FR-D3-12. BR: BR-07, BR-08, BR-09, BR-18g. AC: AC-D3-02, AC-D3-03, AC-D3-09.HPP PRO Tambahan mengalir otomatis ke Laporan Laba Rugi (UC-26 dan UC-27).Format nomor WO: WO-YYYYMM-XXXX-L1/L2/L3. Target L1 dan L2 dihitung dalam KG dari berat bersih FG. Snapshot menyimpan qty_recipe, qty_reserve, dan qty_required. |

#### 5.3.12 UC-12 Rilis & Eksekusi Work Order (L1, L2, L3)

| **UC-12 Rilis & Eksekusi Work Order (L1, L2, L3)** |  |
| --- | --- |
| **Aktor** | Production Staff.<br>PPIC Manager dan Warehouse Staff (hanya membaca). |
| **Deskripsi singkat** | Production Staff merilis PRO/seluruh WO (L1, L2, dan L3) di awal setelah pengecekan stok RM gabungan (saldo sisa aktif WH-PROD + WH-RM) sebesar kebutuhan dari total takaran resep dan cadangan Rework, sehingga seluruh antrean SPBB Awal tampil di Gudang dan dikirim per WO ke WH-PROD. Produksi kemudian menjalankan eksekusi WO secara berurutan memakai bahan yang sudah tersedia di WH-PROD, mencatat eksekusi (qty, waktu, operator, utilitas) serta sisa bahan baku layak pakai di WH-PROD. Bila hasil QC tidak lulus, WO berstatus Rework dan diperbaiki memakai bahan cadangan, lalu diperiksa ulang berulang sampai lulus QC. |
| **Precondition** | Production Staff sudah login melalui UC-01.<br>PRO dan seluruh WO (L1, L2, L3) berstatus Draft sudah dibuat (UC-11) dan pemeriksaan QC tiap WO sudah terisi (UC-20).<br>Stok RM aktif tersedia (diperiksa melalui API D2 untuk seluruh WO).<br>Khusus untuk memulai eksekusi (In Progress) pada WO-L2, WO-L3, dan pemeriksaan QC tiap WO: SPBB Awal WO terkait sudah berstatus Posted (atau kebutuhan 100% tercukupi WH-PROD) DAN WO tahap sebelumnya sudah berstatus Completed DAN dinyatakan LULUS QC (work_orders.qc_status = LULUS) melalui UC-32. |
| **Postcondition** | Seluruh WO pada PRO yang stoknya cukup langsung berstatus Released di awal, sehingga permintaan SPBB Awal per WO terkirim ke D2 dan tampil sekaligus di antrean Gudang (atau tanpa SPBB bila 100% tercukupi saldo aktif WH-PROD).Setelah Gudang memposting SPBB per WO, seluruh bahan fisik (termasuk cadangan) tersedia di WH-PROD.Eksekusi WO berjalan berurutan (In Progress -> Completed) setelah tahap sebelumnya Completed & LULUS QC. Bila tidak lulus, WO berstatus Rework, diperbaiki memakai cadangan Rework yang dialokasikan di WH-PROD, lalu kembali Completed untuk inspeksi ulang sampai lulus QC.qty_target, qty_output, qty_from_wh_prod, qty_leftover, qty_consumed, pemakaian jasa utilitas aktual, waktu mulai/selesai, operator, catatan eksekusi dan catatan perbaikan tersimpan. Histori tiap inspeksi dan perbaikan tidak ditimpa.Setelah masing-masing WO Completed dan LULUS QC, Service Contract D2 mencatat mutasi PROD_CONSUME sebesar qty_consumed akhir secara FEFO, sehingga sisa bahan termasuk sisa cadangan yang tidak terpakai tetap mengendap sebagai saldo aktif bebas di WH-PROD pada batch_id dan expired_date aslinya.Setelah seluruh WO Completed dan LULUS QC, PRO Result dapat diinput (UC-14). |
| **Alur normal** | 1. Production Staff membuka PRO berstatus Draft dan menekan Rilis PRO (atau merilis WO L1, L2, dan L3 di awal).<br>2. Dalam satu DB Transaction, sistem memeriksa ketersediaan stok RM aktif gabungan WH-PROD dan WH-RM sebesar kebutuhan bahan dari total takaran resep dan cadangan Rework untuk setiap WO. WO yang stoknya kurang tetap Released dan SPBB Awal berstatus Requested diterbitkan ke Gudang.<br>3. Untuk setiap WO yang stoknya cukup, sistem mengalokasikan saldo sisa aktif WH-PROD secara FEFO berurutan (L1 -> L2 -> L3 agar tidak terjadi pemotongan ganda pada item RM sama), mengubah status WO menjadi Released, dan mengirimkan permintaan SPBB Awal per WO ke D2 untuk selisih netto (qty_required - qty_from_wh_prod > 0) yang diproses pada UC-16.<br>4. Warehouse Staff melihat seluruh antrean WO Released pada menu SPBB dan memposting pengiriman bahan per WO dari WH-RM ke WH-PROD secara FEFO sehingga kebutuhan bahan diproses Gudang menuju WH-PROD.<br>5. Production Staff memulai eksekusi WO-L1 (Released -> In Progress) memakai bahan yang sudah ada di WH-PROD, lalu menyelesaikan WO-L1 (Completed) dengan mencatat qty_output, waktu mulai/selesai, operator, catatan eksekusi, pemakaian jasa utilitas (termasuk meteran awal/akhir), dan sisa bahan layak pakai (qty_leftover) di WH-PROD.<br>6. QC Inspector menginspeksi WO-L1 (UC-32). Bila LULUS, mutasi PROD_CONSUME sebesar qty terpakai akhir diposting otomatis ke D2 dan tombol Mulai Eksekusi (In Progress) pada WO-L2 terbuka.<br>7. Bila TIDAK_LULUS, WO berstatus Rework dengan catatan temuan QC. Production Staff memperbaiki memakai cadangan Rework yang dialokasikan di WH-PROD tanpa SPBB baru, mencatat qty_output, waktu, operator, catatan perbaikan, pemakaian jasa utilitas selama perbaikan, dan sisa bahan akhir, lalu WO kembali Completed. QC Inspector menginspeksi ulang dengan check_sequence berikutnya sampai LULUS.<br>8. Langkah 5 sampai 7 dijalankan berurutan untuk WO-L2, WO-L3, dan pemeriksaan QC tiap WO. Mulai eksekusi (In Progress) tahap berikutnya dan input PRO Result tertahan selama tahap sebelumnya belum Completed dan LULUS QC. |
| **Alur alternatif / kegagalan** | A1. Stok RM gabungan (WH-PROD aktif + WH-RM aktif) kurang dari kebutuhan total takaran resep dan cadangan Rework: WO terkait tetap Released dan SPBB Awal berstatus Requested diterbitkan ke Gudang.<br>A2. Batch sisa di WH-PROD berstatus Expired: sistem memblokir batch tersebut dari perhitungan saldo aktif dan pemakaian produksi.<br>A3. WO level sebelumnya belum Completed dan LULUS QC atau SPBB WO belum diposting Gudang: aksi Mulai Eksekusi (In Progress) WO berikutnya ditolak.<br>A4. Hasil QC tidak lulus: WO berstatus Rework, diperbaiki memakai cadangan Rework yang dialokasikan dari Master BOM yang ada di WH-PROD, lalu diinspeksi ulang sampai lulus. Perbaikan QC bukan alasan mengajukan SPBB Lanjutan selama cadangan masih ada.<br>A5. cadangan Rework yang dialokasikan sudah habis dan bahan tetap kurang saat eksekusi atau perbaikan: Production Staff mengajukan Request SPBB Lanjutan (UC-13) dengan alasan kenapa bahan tersebut habis, dan PPIC diberi notifikasi.<br>A6. Pencatatan/perubahan qty_leftover setelah PRO Result tersimpan atau melebihi total bahan tersedia WO: ditolak.<br>A7. Service Contract/API D2 gagal: status WO dan saldo tidak berubah (rollback penuh).<br>A8. Rilis ganda pada PRO/WO yang sama: hanya satu yang diproses. |
| **Validasi & pesan kesalahan** | Stok kurang: “Stok bahan baku kurang. WO tetap Released dan SPBB Awal berstatus Requested diterbitkan ke Gudang.”Level sebelumnya belum selesai/lulus QC saat mulai eksekusi: “WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC.”SPBB belum diposting Gudang saat mulai eksekusi: “WO belum dapat dijalankan karena SPBB Awal untuk WO ini belum diposting Gudang.”Status WO tidak sesuai saat rilis: “WO tidak dapat dirilis karena statusnya bukan Draft atau Pending Material.”qty_output tidak valid: “Qty output harus berupa angka dan tidak boleh negatif.”qty_leftover tidak valid: “Qty sisa bahan baku tidak boleh negatif dan tidak boleh melebihi total bahan yang diterima WO.”Sisa bahan sudah terkunci: “Sisa bahan baku tidak dapat diubah karena PRO Result dan snapshot HPP sudah dikunci.”Batch WH-PROD Expired: “Batch bahan sisa di Gudang Produksi sudah kedaluwarsa (Expired) dan tidak dapat digunakan.”Waktu tidak valid: “Waktu selesai tidak boleh lebih awal dari waktu mulai.” / Perbaikan tanpa catatan: “Catatan perbaikan wajib diisi untuk WO berstatus Rework.” Stok WH-RM kurang tidak menjadi Pending Material. WO tetap Released dan SPBB Awal berstatus Requested diterbitkan ke Gudang. Bila WH-PROD menutup 100 persen kebutuhan level, SPBB Awal level itu tidak diterbitkan. |
| **Catatan / keputusan** | FR: FR-D3-04, FR-D3-05, FR-D3-06, FR-D3-07, FR-D2-08. BR: BR-18c, BR-18d, BR-18f. AC: AC-D3-05.Keputusan v12: Seluruh WO pada PRO dapat dirilis di awal sehingga antrean SPBB Awal tampil semua di Gudang dan bahan dikirim per WO ke WH-PROD sejak awal, sedangkan gerbang kelulusan QC (UC-32) mengunci aksi Mulai Eksekusi (In Progress) tahap berikutnya. Perbaikan QC memakai cadangan Rework yang dialokasikan sejak awal dari Master BOM tanpa SPBB Lanjutan selama cadangan masih ada. SPBB Awal L1, L2, dan L3 dirilis sekaligus. Halaman Gudang menampilkan Stok Kurang atau Stok Kosong dan tombol + Terima / Restok RM. |

#### 5.3.13 UC-13 Ajukan Request SPBB Lanjutan

| **UC-13 Ajukan Request SPBB Lanjutan** |  |
| --- | --- |
| **Aktor** | Production Staff (mengajukan).<br>Warehouse Staff (memproses pada UC-16). |
| **Deskripsi singkat** | Production Staff mengajukan tambahan bahan baku hanya sebagai pengecualian bila cadangan Rework yang dialokasikan dari Master BOM sudah habis dan kebutuhan pada PRO/WO yang berjalan tetap kurang. Request wajib berisi alasan kenapa bahan tersebut habis, PPIC diberi notifikasi, dan request terhubung ke SPBB Awal melalui parent_spbb_id. SPBB Lanjutan bukan jalur biasa untuk perbaikan QC selama cadangan masih ada. |
| **Precondition** | Production Staff sudah login melalui UC-01.WO berstatus In Progress atau Rework dan SPBB Awal untuk level tersebut sudah terbit.cadangan Rework yang dialokasikan dari Master BOM dan ada di WH-PROD sudah habis dan bahan tetap tidak mencukupi kebutuhan WO. |
| **Postcondition** | Request SPBB Lanjutan tersimpan membawa pro_id, wo_id, parent_spbb_id, dan alasan kenapa cadangan Rework sudah habis (request_notes), lalu masuk antrean D2 dan PPIC diberi notifikasi.Setelah diproses D2, tambahan bahan masuk WH-PROD dan biayanya terakumulasi pada HPP Total PRO.Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Production Staff membuka WO yang sedang berjalan atau berstatus Rework dan memilih Request SPBB Lanjutan.<br>2. Sistem menampilkan SPBB Awal terkait sebagai acuan (parent_spbb_id) dan sisa bahan WO tersebut di WH-PROD.<br>3. Production Staff mengisi item RM, qty tambahan, dan alasan kenapa cadangan Rework sudah habis.<br>4. Sistem memvalidasi acuan, qty, dan alasan. Request tanpa alasan tersebut ditolak.<br>5. Sistem menyimpan request, mengirimkannya ke D2 melalui API, dan memberi notifikasi ke PPIC.<br>6. Warehouse Staff memproses request secara FEFO pada UC-16.<br>7. Sistem mencatat log, dan material SPBB Lanjutan diakumulasi ke HPP Total PRO. |
| **Alur alternatif / kegagalan** | A1. SPBB Awal tidak valid atau tidak sesuai pro_id dan wo_id: ditolak.<br>A2. WO tidak sedang berjalan atau tidak berstatus Rework: ditolak.<br>A3. cadangan Rework yang dialokasikan masih ada di WH-PROD: request ditolak, perbaikan memakai bahan itu dulu.<br>A4. Alasan kenapa cadangan Rework sudah habis kosong: ditolak.<br>A5. Saldo WH-RM tidak mencukupi: Warehouse Staff tidak dapat memproses dan request tetap menunggu. |
| **Validasi & pesan kesalahan** | Acuan tidak valid: “Request SPBB Lanjutan harus mengacu pada SPBB Awal yang valid.”Qty tidak valid: “Qty tambahan harus berupa angka lebih dari 0.”WO tidak berjalan: “Request hanya dapat diajukan untuk WO yang sedang berjalan.”Item tidak ada pada BOM: “Item tidak terdaftar pada BOM level ini.” / Alasan cadangan habis kosong: “Alasan kenapa cadangan Rework yang dialokasikan habis wajib diisi untuk SPBB Lanjutan.” / Bahan masih ada: “cadangan Rework yang dialokasikan masih tersedia di Gudang Produksi, gunakan bahan itu dulu sebelum mengajukan SPBB Lanjutan.” Meter Akhir utilitas harus lebih besar atau sama dengan Meter Awal. Output L3 wajib PCS bilangan bulat. |
| **Catatan / keputusan** | FR: FR-D2-06 (keterkaitan). BR: BR-05, BR-17, BR-18d, BR-18e.Keputusan (usulan): pengajuan Request SPBB Lanjutan oleh D3 belum memiliki FR khusus di BRD (hanya dijelaskan pada alur D2), sehingga perlu FR baru di sisi D3.Asumsi: item pada request dibatasi pada RM yang terdaftar di BOM level terkait. Keputusan mentor: SPBB Lanjutan hanya pengecualian bila cadangan Rework yang dialokasikan dari Master BOM sudah habis, bukan jalur biasa untuk perbaikan QC. Output L1 dan L2 dicatat dalam KG. Pemakaian utilitas sama dengan Meter Akhir dikurangi Meter Awal. |

#### 5.3.14 UC-14 Input PRO Result

| **UC-14 Input PRO Result** |  |
| --- | --- |
| **Aktor** | Production Staff.<br>PPIC Manager dan QC Inspector (hanya membaca). |
| **Deskripsi singkat** | Mencatat hasil akhir produksi berstatus Pending QC setelah seluruh WO Completed dan lulus QC, beserta rekap HPP yang dihitung otomatis dari qty terpakai akhir termasuk pemakaian cadangan selama perbaikan. |
| **Precondition** | Production Staff sudah login melalui UC-01.<br>Seluruh WO pada PRO (L1, L2, dan L3) sudah berstatus Completed DAN seluruhnya berstatus qc_status = LULUS (UC-32), pencatatan sisa bahan baku WH-PROD (bila ada) sudah selesai diinput, serta kebutuhan bahan terpenuhi. |
| **Postcondition** | PRO Result tersimpan berstatus Pending QC dan masuk antrean QC D4.HPP Level, Pengurang HPP Sisa Bahan (total_hpp_leftover_deduction), HPP Total Bersih PRO, dan HPP per unit final terkunci permanen sebagai snapshot (sisa bahan baku PRO tidak dapat diubah lagi) dan tersedia melalui Service Contract/API rekap HPP.Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Production Staff membuka form PRO Result setelah seluruh WO (L1, L2, dan L3) berstatus Completed dan LULUS QC (tidak ada WO berstatus Rework), seluruh SPBB telah diposting, dan pencatatan sisa bahan baku layak pakai di WH-PROD selesai.<br>2. Sistem menghitung HPP per level dari qty_consumed akhir bahan fisik (termasuk pemakaian cadangan selama perbaikan) dikali harga standar snapshot, ditambah pemakaian jasa utilitas aktual (termasuk selama perbaikan) dikali tarif standar snapshot, ditambah biaya SPBB Lanjutan (bila ada), dikurangi nilai sisa bahan layak pakai di WH-PROD (total_hpp_leftover_deduction).<br>3. Production Staff mengisi qty hasil produksi aktual (qty_produced) dan menyimpan.<br>4. Sistem mengunci snapshot HPP bersih (HPP per unit final = Total HPP Bersih / qty_produced) dan mengunci pencatatan sisa bahan PRO secara permanen, lalu mengirim PRO Result berstatus Pending QC ke D4 dalam satu DB Transaction dan mencatat log aktivitas. |
| **Alur alternatif / kegagalan** | A1. Ada WO yang belum Completed atau SPBB belum terbit: PRO Result ditolak.<br>A2. PRO Result untuk PRO yang sama sudah ada: ditolak.<br>A3. Pengiriman ke D4 gagal: seluruh perubahan dibatalkan dan tidak ada data setengah tersimpan. |
| **Validasi & pesan kesalahan** | Syarat belum terpenuhi: “PRO Result belum dapat diinput. Seluruh WO (L1 sampai L3) harus Completed, Lulus QC, dan kebutuhan bahan terpenuhi.”<br>Qty tidak valid: “Qty hasil produksi harus berupa angka lebih dari 0.”<br>Sudah ada PRO Result: “PRO Result untuk PRO ini sudah dibuat.”<br>Kegagalan sistem: “Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.” |
| **Catatan / keputusan** | FR: FR-D3-08, FR-D3-09, FR-D3-10. BR: BR-10, BR-18e, BR-18g. AC: AC-D3-04, AC-D3-06, AC-D3-07.<br>HPP tidak diinput manual dan tidak memuat biaya tenaga kerja.<br>Qty PRO Result menjadi dasar total Accepted + Hold + Rejected pada Inspection Report (BR-12). Sisa cadangan yang tidak terpakai tetap saldo aktif WH-PROD dan menjadi pengurang HPP, baru dibebankan saat dipakai PRO berikutnya. Detail BOM menampilkan Plafon HPP per PCS dan HPP Resep Murni per PCS. Cadangan terpakai masuk HPP dan sisa layak mengurangi HPP. |

#### 5.3.15 UC-15 Kelola Receiving RM (Batch/Lot & Expiry)

| **UC-15 Kelola Receiving RM (Batch/Lot & Expiry)** |  |
| --- | --- |
| **Aktor** | Warehouse Staff (membuat, memposting, melihat). |
| **Deskripsi singkat** | Warehouse Staff mencatat penerimaan bahan baku (RM) secara mandiri tanpa PO ke gudang WH-RM dengan pembuatan nomor Batch/Lot unik dan pencatatan tanggal kedaluwarsa (expired_date) wajib. |
| **Precondition** | Warehouse Staff sudah login melalui UC-01.<br>Master Item RM serta Master Warehouse (WH-RM) dan Location sudah tersedia. |
| **Postcondition** | Dokumen Receiving tersimpan beserta nomor Batch/Lot unik.<br>Mutasi IN tercatat di Stock Ledger WH-RM dalam satu DB Transaction; saldo WH-RM, Kartu Stok, dan status umur batch (Aktif, Near-Expiry, Expired) terbarui real-time.<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Warehouse Staff membuka menu Receiving RM.<br>2. Staff mengisi item RM atau QC_CONSUMABLE, qty, jenis supplier (PERUSAHAAN wajib nomor dokumen; UMKM tanpa nomor dokumen), lokasi pada WH-RM, tanggal terima, dan expired_date.<br>3. Sistem memvalidasi master item, gudang/lokasi WH-RM, qty > 0, dan expired_date > tanggal terima.<br>4. Sistem menghasilkan nomor Batch/Lot unik secara otomatis.<br>5. Dalam satu DB Transaction, sistem menyimpan dokumen Receiving, mencatat mutasi IN pada Stock Ledger WH-RM, dan mencatat log aktivitas.<br>6. Sistem memperbarui saldo WH-RM, Kartu Stok, dan status umur batch secara real-time. |
| **Alur alternatif / kegagalan** | A1. Input tidak valid (item tidak ditemukan, qty ≤ 0, atau expired_date ≤ tanggal terima): ditolak dan kembali ke form.<br>A2. Double-submit (klik berulang atau request ganda): ditolak agar tidak terjadi duplikasi dokumen dan stok.<br>A3. Kegagalan di tengah proses posting: DB Transaction melakukan rollback penuh tanpa menyisakan dokumen atau mutasi. |
| **Validasi & pesan kesalahan** | Item tidak valid: “Item bahan baku tidak ditemukan atau tidak aktif.”<br>Gudang bukan WH-RM: “Penerimaan bahan baku hanya diperbolehkan masuk ke gudang WH-RM.”<br>Qty tidak valid: “Kuantitas penerimaan harus berupa angka lebih besar dari 0.”<br>Expired date tidak valid: “Tanggal kedaluwarsa wajib diisi dan harus lebih besar dari tanggal terima.” |
| **Catatan / keputusan** | FR: FR-D2-02, FR-D2-13. BR: BR-04, BR-05, BR-06, BR-17, BR-20.<br>Catatan: Modul PR/PO dan Incoming QC masuk backlog fase 2 sehingga Receiving RM dicatat mandiri tanpa referensi PO. |

#### 5.3.16 UC-16 Kelola SPBB FEFO (Awal dan Lanjutan)

| **UC-16 Kelola SPBB FEFO (Awal dan Lanjutan)** |  |
| --- | --- |
| **Aktor** | Warehouse Staff (membuat, memposting, melihat). |
| **Deskripsi singkat** | Warehouse Staff memproses pengeluaran bahan baku dari WH-RM ke WH-PROD per WO atas seluruh antrean WO berstatus Released yang langsung tampil sejak PRO dirilis di awal (SPBB Awal sebesar selisih netto setelah dipotong saldo sisa aktif WH-PROD, serta SPBB Lanjutan pengecualian) dengan prioritas FEFO, blokir batch Expired, dan split batch. |
| **Precondition** | Warehouse Staff sudah login melalui UC-01.<br>Terdapat antrean permintaan aktif dari API D3 (seluruh WO L1/L2/L3 yang telah berstatus Released di awal PRO, atau Request SPBB Lanjutan dengan parent_spbb_id valid).<br>Tersedia saldo Batch/Lot aktif (belum kedaluwarsa) di gudang sumber. |
| **Postcondition** | Dokumen SPBB tersimpan dengan referensi pro_id, wo_id (serta parent_spbb_id untuk SPBB Lanjutan).<br>Untuk SPBB Awal & Lanjutan: mutasi ganda OUT WH-RM dan IN WH-PROD tercatat di Stock Ledger dalam satu DB Transaction.<br>Saldo gudang dan Kartu Stok terbarui real-time; aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Warehouse Staff membuka menu SPBB; sistem menarik antrean permintaan aktif dari API D3 dan D4.<br>2. Staff memilih nomor WO (SPBB Awal), Request dan SPBB Lanjutan.<br>3. Sistem memvalidasi status dokumen acuan dan memastikan SPBB belum pernah diterbitkan untuk level/request tersebut.<br>4.Sistem mengurutkan Batch/Lot aktif berdasarkan expired_date terdekat (FEFO), otomatis memblokir batch Expired, dan merekomendasikan alokasi qty (termasuk split batch bila batch terlama tidak mencukupi).<br>5. Staff mengonfirmasi alokasi batch dan qty keluar, lalu menekan Posting.<br>6. Dalam satu DB Transaction, sistem menyimpan dokumen SPBB, mencatat mutasi Stock Ledger, memperbarui Kartu Stok, dan mencatat log aktivitas. |
| **Alur alternatif / kegagalan** | A1. WO belum berstatus Released atau SPBB untuk level WO sama sudah terbit: ditolak.<br>A2. Batch kedaluwarsa (Expired) dipilih atau stok batch aktif tidak mencukupi: sistem memblokir batch Expired dan menolak posting.<br>A3. Kegagalan di tengah proses posting: DB Transaction melakukan rollback penuh. |
| **Validasi & pesan kesalahan** | WO belum Released: “SPBB Awal hanya dapat dibuat untuk Work Order berstatus Released.”<br>SPBB ganda: “SPBB untuk level Work Order ini sudah pernah diterbitkan.”<br>Tanpa parent_spbb_id: “SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid.”<br>Batch Expired: “Batch/Lot sudah kedaluwarsa (Expired) dan tidak dapat dikeluarkan.”<br>Qty tidak valid: “Kuantitas keluar harus > 0 dan tidak boleh melebihi saldo Batch/Lot tersedia.” |
| **Catatan / keputusan** | FR: FR-D2-06, FR-D2-07, FR-D2-13, FR-D2-14\*. BR: BR-04, BR-05, BR-06, BR-17, BR-18d, BR-18h, BR-20. Catatan: Seluruh WO yang dirilis di awal langsung tampil pada daftar antrean SPBB Gudang untuk diproses per WO. Bila kebutuhan suatu WO 100% tercukupi saldo sisa aktif WH-PROD, SPBB Awal untuk WO tersebut tidak diterbitkan. Ekspor PDF SPBB (UC-29) mendukung cetak satuan per SPBB (serah terima fisik) maupun opsi Rekap 1 PDF per PRO (pengesahan/arsip akhir). SPBB Awal berstatus Requested hasil stok kurang tetap masuk daftar proses Gudang. |

#### 5.3.17 UC-17 Kelola IR Receipt & Return Receipt

| **UC-17 Kelola IR Receipt & Return Receipt** |  |
| --- | --- |
| **Aktor** | Warehouse Staff (memposting, melihat). |
| **Deskripsi singkat** | Warehouse Staff memposting hasil Inspection Report (IR Receipt) ke WH-FG (Accepted) dan WH-DEFECT (Rejected) tanpa memposting Hold, serta memposting penerimaan fisik barang retur defect (Return Receipt / RR-YYYYMM-XXXX) ke WH-DEFECT. |
| **Precondition** | Warehouse Staff sudah login melalui UC-01.<br>Untuk IR Receipt: hasil IR sudah dikirim dari D4 via API (POST /api/v1/inventory/qc-receipt) dan belum pernah diposting.<br>Untuk Return Receipt: dokumen RET dari D1 berstatus Approved dan barang fisik defect telah tiba di gudang. |
| **Postcondition** | Untuk IR Receipt: qty Accepted tercatat mutasi IN di WH-FG (terkunci so_id dan expired_date FG; dialokasikan per so_id sesuai qty_allocated untuk PRO konsolidasi), qty Rejected tercatat mutasi IN di WH-DEFECT, dan qty Hold tidak diposting.<br>Untuk Return Receipt: dokumen RR-YYYYMM-XXXX tersimpan, mutasi IN tercatat di WH-DEFECT, API D1 terpanggil untuk menurunkan qty_delivered SO (kembali Partially Delivered) dan mengubah status RET menjadi Replacement In Progress.<br>Saldo gudang dan Kartu Stok terbarui real-time; aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Jalur IR Receipt: Warehouse Staff membuka daftar hasil IR dari D4, memverifikasi qty Accepted/Hold/Rejected, memastikan expired_date produk jadi (FG), lalu menekan Posting. Untuk PRO konsolidasi bila qty Accepted &lt; qty_target, sistem mendistribusikan alokasi ke WH-FG sesuai urutan priority_order pada pro_so_allocations dan memperbarui qty_fulfilled.<br>2. Sistem memvalidasi IR belum pernah diposting, so_id valid, dan expired_date FG > tanggal terima.<br>3. Dalam satu DB Transaction, sistem menyimpan IR Receipt, mengunci dan memperbarui Stock Balances (SELECT ... FOR UPDATE), mencatat mutasi IN pada Stock Ledger WH-FG/WH-DEFECT, dan mencatat log aktivitas.<br>4. Jalur Return Receipt: Warehouse Staff membuka form Return Receipt, memilih nomor RET berstatus Approved, memverifikasi kesesuaian item, batch asal pengiriman DO (source_batch_id dari do_dispatch_allocations), expired_date wajib, dan jumlah fisik barang defect (0 &lt; qty_received &lt;= qty_return), memilih lokasi pada WH-DEFECT, lalu menekan Posting.<br>5. Dalam satu DB Transaction, sistem menyimpan RR-YYYYMM-XXXX, membuat batch baru di batches (expired_date terisi valid), memperbarui Stock Balances & Stock Ledger WH-DEFECT, mencatat log aktivitas, dan memanggil Service Contract D1 untuk menurunkan qty_delivered SO sebesar qty yang diterima kembali serta mengubah status RET. |
| **Alur alternatif / kegagalan** | A1. IR atau RET sudah pernah diposting: ditolak (anti double-posting).<br>A2. Dokumen RET berstatus selain Approved (misalnya Pending QC atau Cancelled): ditolak.<br>A3. Kegagalan DB Transaction atau pemanggilan API D1: rollback penuh sehingga saldo dan status tetap konsisten. |
| **Validasi & pesan kesalahan** | Posting ganda: “Dokumen IR atau RET ini sudah pernah diposting sebelumnya.”<br>Expired date FG tidak valid: “Tanggal kedaluwarsa produk jadi wajib diisi dan harus lebih besar dari tanggal terima.”<br>Status RET tidak valid: “Return Receipt hanya dapat diposting untuk dokumen RET berstatus Approved.”<br>Qty retur tidak valid: “Kuantitas diterima harus > 0 dan tidak boleh melebihi qty_return.”<br>Gudang tujuan salah: “Barang retur defect wajib masuk ke gudang WH-DEFECT dan dilarang masuk WH-FG.” |
| **Catatan / keputusan** | FR: FR-D2-09, FR-D2-10, FR-D2-11, FR-D2-13. BR: BR-05, BR-22c, BR-S04, BR-S09.<br>Catatan: Posting IR Receipt dan Return Receipt bersifat atomik dalam satu DB Transaction dan tidak dapat diposting ganda. |

#### 5.3.18 UC-18 Monitor Umur Stok & Kartu Stok (Ledger)

| **UC-18 Monitor Umur Stok & Kartu Stok (Ledger)** |  |
| --- | --- |
| **Aktor** | Warehouse Staff, PPIC Manager, Production Staff (hanya membaca). |
| **Deskripsi singkat** | Pengguna memantau klasifikasi umur stok batch bahan baku di WH-RM maupun sisa bahan baku di WH-PROD (Aktif, Near-Expiry ≤ 14 hari, Expired) pada Dashboard Gudang & Halaman Produksi serta melihat saldo berjalan dan riwayat mutasi IN/OUT dari Stock Ledger melalui Kartu Stok. |
| **Precondition** | Pengguna sudah login melalui UC-01 dengan salah satu role yang berwenang.<br>Data mutasi Stock Ledger tersedia di sistem. |
| **Postcondition** | Tampilan saldo stok, riwayat mutasi IN/OUT, dan daftar peringatan Near-Expiry / Expired tampil real-time sesuai filter tanpa mengubah data transaksi. |
| **Alur normal** | 1. Pengguna membuka menu Dashboard Gudang (Monitoring Umur Stok) atau Kartu Stok.<br>2.Pengguna memilih filter (item, gudang WH-RM/WH-FG/WH-DEFECT, lokasi, Batch/Lot, so_id, status umur batch, atau rentang tanggal).<br>3. Sistem menghitung saldo berjalan (total mutasi IN dikurangi total mutasi OUT) dari Stock Ledger dan mengklasifikasikan status umur batch secara otomatis.<br>4. Sistem menampilkan Kartu Stok, saldo per lokasi/batch/alokasi so_id, serta daftar peringatan Near-Expiry dan Expired. |
| **Alur alternatif / kegagalan** | A1. Data tidak ditemukan untuk filter terpilih: sistem menampilkan tabel kosong dengan keterangan informatif.<br>A2. Rentang tanggal filter tidak valid: sistem menolak pencarian dan meminta perbaikan tanggal. |
| **Validasi & pesan kesalahan** | Rentang tanggal salah: “Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk melihat informasi stok ini.” |
| **Catatan / keputusan** | FR: FR-D2-03, FR-D2-04, FR-D2-05. BR: BR-04, BR-17. Catatan: Data Near-Expiry (≤ 14 hari) dan pemblokiran Expired berlaku untuk seluruh batch bahan baku baik di WH-RM maupun sisa bahan baku yang mengendap di WH-PROD (peringatan tampil di Dashboard Gudang D2 dan Halaman Produksi D3). Barang jadi (WH-FG) diproduksi secara Make-to-Order dan terkunci per so_id sehingga tidak memiliki peringatan Near-Expiry. |

#### 5.3.19 UC-19 Barang Keluar DO

| **UC-19 Barang Keluar DO** |  |
| --- | --- |
| **Aktor** | Warehouse Staff (memproses, memposting, melihat). |
| **Deskripsi singkat** | Warehouse Staff mengeluarkan barang fisik untuk Delivery Order (DO Reguler, DO Pengganti, dan DO-REJ), mengubah status DO menjadi Kirim, memperbarui progres SO ke D1. |
| **Precondition** | Warehouse Staff sudah login melalui UC-01.<br>Untuk Barang Keluar DO: dokumen DO dari D4 berstatus Siap Kirim dan saldo gudang sumber (WH-FG milik so_id terkait atau WH-DEFECT Siap Jual) mencukupi. |
| **Postcondition** | Untuk Barang Keluar DO: status DO berubah menjadi Kirim, mutasi OUT tercatat di Stock Ledger (WH-FG atau WH-DEFECT), qty_delivered dan status SO/RET diperbarui di D1. Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Jalur Barang Keluar DO: Warehouse Staff membuka daftar DO Siap Kirim dan memilih dokumen DO (DO Reguler, DO Pengganti, atau DO-REJ).<br>2. Sistem memvalidasi status DO masih Siap Kirim, menentukan gudang sumber (WH-FG milik so_id untuk DO Reguler/Pengganti; WH-DEFECT Siap Jual untuk DO-REJ), dan menampilkan daftar batch serta lokasi rak bersaldo.<br>3. Staff memilih alokasi picking batch & rak (mendukung split batch/rak) dengan total qty_picked = qty_delivered per item DO, lalu menekan Posting Kirim.<br>4. Dalam satu DB Transaction, sistem mengunci baris terkait pada stock_balances (SELECT ... FOR UPDATE) agar bebas race condition, memvalidasi 0 &lt; qty_picked &lt;= qty_on_hand, menyimpan detail picking ke do_dispatch_allocations, mengubah status DO menjadi Kirim, memperbarui stock_balances & mencatat mutasi OUT pada stock_ledger, mencatat log aktivitas, dan memanggil Service Contract D1 untuk memperbarui qty_delivered serta status SO (dan status RET menjadi Completed khusus DO Pengganti). |
| **Alur alternatif / kegagalan** | A1. DO sudah berstatus Kirim atau Diterima: ditolak (anti double-posting).<br>A2. Qty keluar melebihi saldo tersedia atau mencoba mengambil stok milik SO lain: ditolak.<br>A3. Kegagalan DB Transaction atau pemanggilan API D1/D4: rollback penuh. |
| **Validasi & pesan kesalahan** | Status DO tidak valid: “Dokumen DO sudah berstatus Kirim/Diterima dan tidak dapat diposting ulang.”<br>Saldo tidak cukup: “Kuantitas keluar melebihi saldo tersedia pada gudang sumber.”<br>Pelanggaran kunci so_id: “Stok WH-FG terkunci untuk SO lain dan tidak dapat digunakan untuk DO ini.” |
| **Catatan / keputusan** | FR: FR-D2-12, FR-D2-13. BR: BR-03, BR-04, BR-05, BR-06, BR-14, BR-16b, BR-16c, BR-20, BR-21, BR-22d. |

#### 5.3.20 UC-20 Lihat Antrean WO Menunggu Pemeriksaan QC

| **UC-20 Lihat Antrean WO Menunggu Pemeriksaan QC** |  |
| --- | --- |
| **Aktor** | QC Inspector (melihat antrean WO menunggu pemeriksaan QC). Production Staff dan Warehouse Staff (hanya membaca). |
| **Deskripsi singkat** | QC Inspector melihat antrean WO L1, L2, dan L3 yang selesai dan menunggu pemeriksaan, beserta Perlengkapan QC (takaran standar, cadangan, sisa alokasi) tanpa harga. |
| **Precondition** | QC Inspector sudah login melalui UC-01 dan ada WO berstatus Completed yang belum diperiksa. |
| **Postcondition** | WO terpilih diteruskan ke inspeksi (UC-32). Cek ulang berbadge Menunggu Cek Ulang. |
| **Alur normal** | 1. QC Inspector membuka antrean pemeriksaan QC.<br>2. Sistem menampilkan WO, tahap, batch, target (kg untuk L1/L2, pcs untuk L3), dan Perlengkapan QC.<br>3. QC Inspector memfilter atau mencari WO.<br>4. QC Inspector memilih WO dan membuka form inspeksi (UC-32). |
| **Alur alternatif / kegagalan** | A1. Daftar item kosong atau qty ≤ 0: ditolak dan kembali ke form.<br>A2. Tidak ada WO menunggu: antrean kosong. |
| **Validasi & pesan kesalahan** | WO belum Completed tidak muncul di antrean.<br>Qty tidak valid: “Kuantitas kebutuhan inspeksi harus berupa angka lebih besar dari 0.”<br>Peran selain yang berhak ditolak (HTTP 403). |
| **Catatan / keputusan** | **Catatan / keputusan**<br>FR: FR-D4-12\*. BR: BR-06, BR-20.<br>Catatan: Tidak ada WO-QC; pemeriksaan hanya pada WO L1 sampai L3. |

#### 5.3.21 UC-21 Kelola Inspection Report (Parameter Mutu Dinamis)

| **UC-21 Kelola Inspection Report (Parameter Mutu Dinamis)** |  |
| --- | --- |
| **Aktor** | QC Inspector (membuat, memposting, melihat). |
| **Deskripsi singkat** | QC Inspector membuat Inspection Report (IR) atas PRO Result berstatus Pending QC dengan memeriksa parameter mutu aktif (FINAL_IR), membagi qty ke Accepted, Hold (dengan catatan alasan wajib bila qty_hold > 0), dan Rejected, lalu memposting hasilnya ke D2. |
| **Precondition** | QC Inspector sudah login melalui UC-01.<br>Terdapat PRO Result berstatus Pending QC yang diterima dari D3 dan belum memiliki IR aktif. |
| **Postcondition** | Satu dokumen IR aktif tersimpan untuk PRO Result terkait (berlaku untuk PRO Reguler maupun PRO Tambahan pengganti retur).<br>Hasil IR terkirim ke D2 dan tampil pada Dashboard Status QC.<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. QC Inspector membuka antrean PRO Result berstatus Pending QC (setelah seluruh lini WO L1-L3 lulus inspeksi in-process pada UC-32) dan memilih data yang akan diperiksa.<br>2. QC Inspector menginput hasil pemeriksaan<br>3. QC Inspector menginput pembagian qty Accepted, Hold (wajib mengisi hold_notes bila qty_hold > 0), dan Rejected dalam satuan dasar (PCS).<br>4. Sistem memvalidasi total Accepted + Hold + Rejected = Qty PRO Result, kelengkapan hold_notes, serta memastikan Accepted > 0 hanya bila<br>5. Dalam satu DB Transaction, sistem menyimpan IR & ir_parameter_results, memposting hasil ke D2 melalui Service Contract, dan mencatat log aktivitas.seluruh parameter mutu wajib lulus.parameter mutu aktif dari qc_parameters (FINAL_IR) (tersimpan pada inspection_reports dan detail per parameter pada ir_parameter_results): contoh: (1) Kode Produksi & Label Kemasan (Sesuai / Tidak Sesuai), dan (2) Deteksi Benda Asing / Metal Detector (Lulus / Terdeteksi). |
| **Alur alternatif / kegagalan** | A1. PRO Result sudah memiliki IR aktif: pembuatan IR kedua ditolak.<br>A2. Total pembagian qty tidak sama dengan Qty PRO Result, parameter mutu tidak lulus namun Accepted > 0, atau qty_hold > 0 tanpa catatan alasan Hold (hold_notes): ditolak.<br>A3. Kegagalan kirim Service Contract/API ke D2: transaksi di-rollback. |
| **Validasi & pesan kesalahan** | IR ganda: “PRO Result ini sudah memiliki Inspection Report aktif.”<br>Total qty tidak cocok: “Jumlah Accepted + Hold + Rejected harus sama dengan Qty PRO Result.”<br>Syarat mutu tidak terpenuhi: “Qty tidak dapat dinyatakan Accepted karena kedua parameter mutu (Kode Produksi & Label Kemasan [Sesuai], dan Deteksi Benda Asing / Metal Detector [Lulus]) belum terpenuhi.”<br>Catatan Hold kosong: “Catatan alasan barang Hold wajib diisi apabila kuantitas Hold lebih dari 0.”<br>Qty negatif: “Nilai Accepted, Hold, dan Rejected tidak boleh bernilai negatif.” |
| **Catatan / keputusan** | FR: FR-D4-01, FR-D4-02, FR-D4-03. BR: BR-11, BR-12, BR-13, BR-20.<br>Catatan: Aturan satu PRO Result maksimal satu IR aktif berlaku sama untuk PRO Reguler maupun PRO Tambahan pengganti retur. |

#### 5.3.22 UC-22 Selesaikan Hold & Disposisi Reject

| **UC-22 Selesaikan Hold & Disposisi Reject** |  |
| --- | --- |
| **Aktor** | QC Inspector (mengubah status, menetapkan disposisi, melihat). |
| **Deskripsi singkat** | QC Inspector menyelesaikan status Hold di karantina QC (Release ke Accepted atau Confirm ke Rejected) serta menetapkan disposisi Dijual Kembali pada barang Rejected agar sah menjadi stok jual khusus reject di WH-DEFECT. |
| **Precondition** | QC Inspector sudah login melalui UC-01. Terdapat IR dengan qty berstatus Hold (untuk penyelesaian Hold) atau barang Rejected di WH-DEFECT yang belum berdisposisi Dijual Kembali. |
| **Postcondition** | Qty Hold yang diputuskan diposting ke D2 sesuai keputusan final (Accepted masuk WH-FG terkunci so_id; Rejected masuk WH-DEFECT).<br>Barang Rejected yang ditetapkan berdisposisi Dijual Kembali berstatus Siap Jual Reject di WH-DEFECT untuk transaksi SO-REJ dan DO-REJ.<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Jalur Penyelesaian Hold: QC Inspector membuka Dashboard QC, memilih IR dengan qty Hold, menginput jumlah yang di-Release ke Accepted dan/atau di-Confirm ke Rejected, lalu menyimpan.<br>2. Sistem memvalidasi qty penyelesaian ≤ sisa Hold, memposting keputusan final ke D2 melalui API qc-receipt, dan mencatat log aktivitas.<br>3. Jalur Disposisi Reject: QC Inspector memilih barang Rejected pada IR / WH-DEFECT, menetapkan disposisi Dijual Kembali (contoh: Pakan Ternak / Grade B), lalu menyimpan.<br>4. Sistem memperbarui status stok WH-DEFECT menjadi Siap Jual Reject dan mencatat log aktivitas. |
| **Alur alternatif / kegagalan** | A1. Qty penyelesaian Hold ≤ 0 atau melebihi sisa qty Hold: ditolak.<br>A2. Status Hold sudah habis / final: perubahan ditolak. |
| **Validasi & pesan kesalahan** | Qty Hold tidak valid: “Kuantitas Release/Confirm harus > 0 dan tidak boleh melebihi sisa qty Hold.”<br>Disposisi belum dipilih: “Disposisi tindak lanjut barang Rejected wajib dipilih.”<br>Hold sudah selesai: “Status Hold pada dokumen IR ini sudah diselesaikan sebelumnya.” |
| **Catatan / keputusan** | FR: FR-D4-04, FR-D4-05. BR: BR-13, BR-16, BR-16a, BR-20.<br>Catatan: Tanpa disposisi Dijual Kembali dari QC, saldo WH-DEFECT tidak dapat digunakan pada SO-REJ maupun DO-REJ. Rework dan scrap disposal berada di luar cakupan MVP. |

#### 5.3.23 UC-23 Verifikasi IR Retur

| **UC-23 Verifikasi IR Retur** |  |
| --- | --- |
| **Aktor** | QC Inspector (memverifikasi, menetapkan disposisi). |
| **Deskripsi singkat** | QC Inspector memverifikasi klaim retur penjualan berdasarkan dokumen IR historis tanpa bukti foto/video, serta membuat IR Retur untuk mencatat kondisi fisik dan disposisi barang retur yang telah diterima di WH-DEFECT. |
| **Precondition** | QC Inspector sudah login melalui UC-01.<br>Untuk Verifikasi IR Retur: terdapat dokumen RET dari D1 berstatus Pending QC.<br>Untuk Buat IR Retur: Gudang (D2) telah memposting Return Receipt (RR-YYYYMM-XXXX) ke WH-DEFECT. |
| **Postcondition** | Bila hasil verifikasi menyatakan barang bagus: status RET otomatis menjadi Cancelled di D1 dan Dokumen Bukti IR terkirim ke Sales (tanpa mutasi gudang).<br>Bila terbukti defect: status RET menjadi Verified Defect dan diteruskan ke Manager Sales untuk ACC.<br>Untuk IR Retur: kondisi fisik aktual (parameter mutu aktif & klasifikasi kerusakan) serta disposisi lanjutan stok WH-DEFECT tersimpan.<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Jalur Verifikasi Retur: QC Inspector membuka antrean RET berstatus Pending QC dan memeriksa dokumen IR historis yang berelasi dengan DO/SO asal.<br>2. Jika barang terbukti bagus, QC memilih Tolak Klaim; sistem mengirim Dokumen Bukti IR ke D1 dan mengubah status RET menjadi Cancelled<br>3. Jika barang benar defect, QC memilih Verified Defect; sistem memperbarui status RET di D1 agar masuk antrean ACC Manager Sales.<br>4. Jalur Buat IR Retur: setelah Return Receipt diposting D2, QC Inspector membuka form IR Retur, menginput hasil pemeriksaan fisik (parameter mutu aktif, serta klasifikasi kerusakan), menetapkan disposisi stok WH-DEFECT (misalnya Dijual Kembali), lalu menyimpan.<br>5. Sistem mencatat seluruh aksi pada Master Log Activity. |
| **Alur alternatif / kegagalan** | A1. Dokumen RET bukan berstatus Pending QC: verifikasi ditolak.<br>A2. Return Receipt belum diposting oleh Gudang (D2): pembuatan IR Retur ditolak. |
| **Validasi & pesan kesalahan** | Status RET tidak valid: “Verifikasi hanya dapat dilakukan pada dokumen RET berstatus Pending QC.” Catatan verifikasi kosong: “Hasil pemeriksaan atau klasifikasi kerusakan wajib diisi.” Return Receipt belum ada: “IR Retur baru dapat dibuat setelah Return Receipt diposting ke WH-DEFECT.” |
| **Catatan / keputusan** | FR: FR-D4-09, FR-D4-10. BR: BR-16, BR-20, BR-22b, BR-22c. Catatan: Cek dokumen IR historis oleh QC berperan sebagai gatekeeper awal tanpa memerlukan unggahan foto/video dari customer. |

#### 5.3.24 UC-24 Kelola Delivery Order (Reguler, REJ, Pengganti)

| **UC-24 Kelola Delivery Order (Reguler, REJ, Pengganti)** |  |
| --- | --- |
| **Aktor** | Logistics Staff (membuat, melihat). |
| **Deskripsi singkat** | Logistics Staff menerbitkan dokumen Delivery Order untuk DO Reguler, DO-REJ (barang reject), dan DO Pengganti (pengganti retur defect tanpa tagihan ganda) sesuai batas sisa qty SO dan saldo gudang tersedia. |
| **Precondition** | Logistics Staff sudah login melalui UC-01.<br>Untuk DO Reguler: SO Reguler berstatus Approved atau Partially Delivered dan saldo WH-FG milik so_id tersedia.<br>Untuk DO-REJ: SO-REJ berstatus Approved dan saldo WH-DEFECT Siap Jual tersedia.<br>Untuk DO Pengganti: RET berstatus Replacement In Progress dan stok pengganti telah lulus IR serta masuk WH-FG milik so_id. |
| **Postcondition** | Dokumen DO tersimpan berstatus Siap Kirim (khusus DO Pengganti memuat referensi return_id dengan nilai tagihan baru Rp 0).<br>DO tersedia pada antrean pengiriman Gudang (D2)<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1. Logistics Staff membuka menu Delivery Order dan memilih jenis DO (DO Reguler, DO-REJ, atau DO Pengganti).<br>2. Staff memilih SO acuan (serta return_id untuk DO Pengganti); sistem memuat satuan pengiriman (unit_id, conversion_factor_snapshot), sisa qty SO, dan saldo tersedia dari API D2 (dalam satuan dasar PCS).<br>3. Staff mengisi kuantitas pengiriman dalam satuan pesanan (qty_delivered) dan informasi pengiriman.<br>4. Sistem menghitung qty_delivered_base = qty_delivered × conversion_factor_snapshot, memvalidasi 0 &lt; qty_delivered_base &lt;= MIN(Sisa Qty SO Base, Saldo Gudang PCS), serta memastikan DO Pengganti tidak menimbulkan tagihan baru.<br>5. Sistem menyimpan DO berstatus Siap Kirim dan mencatat log aktivitas. |
| **Alur alternatif / kegagalan** | A1. Qty DO melebihi sisa qty SO atau melebihi saldo gudang tersedia: ditolak.<br>A2. Stok pengganti belum tersedia di WH-FG milik SO: pembuatan DO Pengganti ditolak.<br>A3. SO berstatus Draft, Submitted, Cancelled, atau Fully Delivered: ditolak. |
| **Validasi & pesan kesalahan** | Batas DO Reguler/Pengganti: “Qty DO harus > 0 dan tidak boleh melebihi MIN(Sisa Qty SO, Saldo WH-FG milik SO).”<br>Batas DO-REJ: “Qty DO-REJ harus > 0 dan tidak boleh melebihi MIN(Sisa Qty SO-REJ, Saldo WH-DEFECT Tersedia).”<br>Status SO tidak valid: “DO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered.”<br>Tanpa return_id: “DO Pengganti wajib mengacu pada dokumen Retur (return_id) yang valid.” |
| **Catatan / keputusan** | FR: FR-D4-06, FR-D4-07, FR-D4-11, FR-D4-13\*. BR: BR-14, BR-16b, BR-16c, BR-20, BR-22d.<br>Catatan: Ekspor PDF dokumen DO/surat jalan disediakan melalui UC-29, sedangkan manajemen armada, rute kurir, dan tracking resi pihak ketiga berada di luar cakupan MVP. |

#### 5.3.25 UC-25 Konfirmasi DO Diterima (received_at)

| **UC-25 Konfirmasi DO Diterima (received_at)** |  |
| --- | --- |
| **Aktor** | Logistics Staff (mengubah status, melihat). |
| **Deskripsi singkat** | Logistics Staff mengubah status Delivery Order dari Kirim menjadi Diterima setelah barang sampai ke customer dan mencatat timestamp received_at sebagai patokan resmi perhitungan durasi retur. |
| **Precondition** | Logistics Staff sudah login melalui UC-01. Dokumen DO berstatus Kirim (sudah dikeluarkan secara fisik oleh Gudang / D2). |
| **Postcondition** | Status DO berubah menjadi Diterima beserta timestamp received_at tersimpan permanen.<br>Durasi retur untuk DO Reguler mulai dihitung sejak received_at.<br>Aksi tercatat di Master Log Activity. |
| **Alur normal** | 1.Logistics Staff membuka daftar Delivery Order berstatus Kirim.<br>2.Staff memilih DO yang telah diterima customer dan menekan tombol Konfirmasi Diterima.<br>3.Sistem memvalidasi bahwa status DO saat ini adalah Kirim.<br>4.Sistem memperbarui status DO menjadi Diterima, menyimpan timestamp received_at, dan mencatat log aktivitas. |
| **Alur alternatif / kegagalan** | A1. Status DO masih Siap Kirim atau sudah Diterima: perubahan status ditolak. |
| **Validasi & pesan kesalahan** | Status bukan Kirim: “Konfirmasi Diterima hanya dapat dilakukan pada DO yang berstatus Kirim.” Sudah Diterima: “Dokumen DO ini sudah berstatus Diterima sebelumnya.” |
| **Catatan / keputusan** | FR: FR-D4-08. BR: BR-20, BR-22a. Catatan: Tanda tangan digital kurir saat serah terima berada di luar cakupan MVP. |

#### 5.3.26 UC-26 Lihat Laporan Penjualan & Laba Rugi

| **UC-26 Lihat Laporan Penjualan & Laba Rugi** |  |
| --- | --- |
| **Aktor** | Manager Sales dan Manajemen / Pimpinan (melihat Laporan Penjualan, Status SO, dan Laba Rugi).<br>Sales Staff (hanya melihat Laporan Penjualan dan Laporan Status SO). |
| **Deskripsi singkat** | Pengguna meninjau Laporan Penjualan, Laporan Status & Pemenuhan SO, serta Laporan Laba Rugi (Net Sales dikurangi Total HPP Produksi dari API D3) sesuai hak akses peran. |
| **Precondition** | Pengguna sudah login melalui UC-01 dengan role Sales Staff, Manager Sales, atau Manajemen / Pimpinan.<br>Data transaksi penjualan (D1/D2/D4) dan API Rekap HPP D3 tersedia. |
| **Postcondition** | Ringkasan dan rincian Laporan Penjualan, Status SO, atau Laba Rugi tampil akurat sesuai filter tanpa mengubah data transaksi. |
| **Alur normal** | 1. Pengguna membuka menu Laporan Penjualan, Laporan Status SO, atau Laporan Laba Rugi.<br>2. Pengguna memilih filter (periode tanggal, customer, item FG, atau status SO).<br>3. Sistem menarik data transaksi D1 dan (khusus Laba Rugi) menarik Total HPP Produksi melalui API D3 (termasuk SPBB Awal, SPBB Lanjutan, biaya utilitas, dan PRO Tambahan pengganti retur).<br>4. Sistem menghitung Net Sales (Penjualan Kotor FG − Diskon Progresif − Retur/Refund + Penjualan Reject) dan Laba/Rugi Kotor (Net Sales − Total HPP Produksi), lalu menampilkannya. |
| **Alur alternatif / kegagalan** | A1. Sales Staff mencoba mengakses Laporan Laba Rugi, atau peran di luar Sales Staff/Manager Sales/Manajemen (termasuk Admin Master Data) mencoba mengakses UC-26: ditolak oleh otorisasi RBAC server.<br>A2. API Rekap HPP D3 gagal diakses: sistem menampilkan pesan error aman tanpa menampilkan angka laba rugi yang tidak lengkap.<br>A3. Tidak ada data pada periode terpilih: sistem menampilkan nilai Rp 0 dan keterangan data kosong. |
| **Validasi & pesan kesalahan** | Tanpa hak akses: “Anda tidak memiliki hak akses untuk melihat Laporan Laba Rugi.” Rentang tanggal salah: “Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.” Gagal ambil HPP D3: “Gagal memuat data Rekap HPP dari modul Produksi. Silakan coba kembali.” |
| **Catatan / keputusan** | FR: FR-D1-10, FR-D1-13, FR-D1-15\*. BR: BR-19, BR-S11. Catatan: Nilai Retur/Refund bernilai Rp 0 untuk retur defect yang diselesaikan melalui DO Pengganti; biaya tambahannya tercermin pada Total HPP PRO Tambahan. Ekspor PDF/Excel diatur pada UC-29. |

#### 5.3.27 UC-27 Lihat Laporan Produksi & HPP

| **UC-27 Lihat Laporan Produksi & HPP** |  |
| --- | --- |
| **Aktor** | PPIC Manager, Manager Sales, dan Manajemen / Pimpinan (hanya membaca). |
| **Deskripsi singkat** | Pengguna melihat Laporan Produksi (status PRO dan WO per level L1–L3 beserta perbandingan qty_target vs qty_output) dan Laporan Rekap HPP per level beserta HPP per unit berbasis snapshot historis. |
| **Precondition** | Pengguna sudah login melalui UC-01 dengan salah satu role berwenang (PPIC Manager, Manager Sales, atau Manajemen / Pimpinan).<br>Data transaksi PRO, WO berlevel, dan snapshot HPP tersedia di D3. |
| **Postcondition** | Laporan status PRO/WO dan rincian Rekap HPP (termasuk PRO Tambahan pengganti retur) tampil sesuai filter tanpa mengubah data transaksi. |
| **Alur normal** | 1. Pengguna membuka menu Laporan Produksi (PRO & WO) atau Laporan Rekap HPP.<br>2. Pengguna memilih filter (periode, nomor PRO/WO, item FG, atau status WO).<br>3. Sistem mengambil data transaksi PRO/WO beserta snapshot historis (takaran BOM, harga standar RM, dan tarif utilitas per level).<br>4. Sistem menampilkan status WO (Draft, Released, In Progress, Completed), qty_target vs qty_output, waktu mulai/selesai, operator, HPP per Level WO (L1–L3), HPP Total PRO, dan HPP per unit. |
| **Alur alternatif / kegagalan** | A1. Data tidak ditemukan pada filter terpilih: sistem menampilkan tabel kosong dengan keterangan informatif.<br>A2. Production Staff atau role lain tanpa izin mencoba mengakses Laporan Produksi & HPP: ditolak oleh RBAC server sesuai FR-D3-15 (Production Staff hanya melihat/mengekspor Laporan Pemakaian Bahan tanpa biaya dan tanpa HPP). |
| **Validasi & pesan kesalahan** | Rentang tanggal salah: “Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk melihat Laporan Produksi dan HPP.” |
| **Catatan / keputusan** | FR: FR-D3-08, FR-D3-09, FR-D3-11, FR-D3-13\*, FR-D3-15. BR: BR-18e, BR-18g. Catatan: Karena menggunakan snapshot historis (BR-18g), perubahan Master BOM atau tarif utilitas di kemudian hari tidak mengubah angka HPP historis pada laporan. Production Staff tidak memiliki akses pada UC-27 agar data biaya/HPP tetap terlindungi. Ekspor PDF/Excel diatur pada UC-29. |

#### 5.3.28 UC-28 Lihat Master Log Activity

| **UC-28 Lihat Master Log Activity** |  |
| --- | --- |
| **Aktor** | Admin Master Data, Manajemen / Pimpinan dan Manager Sales (hanya membaca). |
| **Deskripsi singkat** | Pengguna menelusuri jejak audit terpusat (master_log_activities) yang bersifat append-only dari seluruh domain (D1–D4) melalui dashboard Log Viewer dengan filter periode, domain, user, atau nomor dokumen. |
| **Precondition** | Pengguna sudah login melalui UC-01 dengan role Admin Master Data, Manajemen / Pimpinan, atau Manager Sales.Aktivitas transaksi lintas domain telah tercatat di tabel master_log_activities. |
| **Postcondition** | Riwayat jejak audit tampil secara kronologis dan bersifat read-only tanpa perubahan atau penghapusan baris log. |
| **Alur normal** | 1. Pengguna membuka menu Master Log Activity (Log Viewer).<br>2. Pengguna mengisi filter pencarian (periode tanggal, domain D1–D4, user/role, atau nomor dokumen).<br>3. Sistem mengambil baris log yang sesuai dari tabel master_log_activities.<br>4. Sistem menampilkan daftar log meliputi timestamp, user, role, domain, nomor dokumen, parent_spbb_id (jika ada), aksi, dan payload JSON. |
| **Alur alternatif / kegagalan** | A1. Role operasional tanpa otorisasi mencoba mengakses Log Viewer: ditolak oleh RBAC server.<br>A2. Percobaan mengubah atau menghapus baris log: ditolak karena sifat append-only.<br>A3. Data log tidak ditemukan untuk filter terpilih: sistem menampilkan daftar kosong. |
| **Validasi & pesan kesalahan** | Rentang tanggal salah: “Tanggal mulai tidak boleh lebih besar dari tanggal selesai.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk melihat Master Log Activity.”<br>Modifikasi/hapus log: “Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.” |
| **Catatan / keputusan** | FR: FR-SYS-03. BR: BR-20. NFR: NFR-INT-04.<br>Catatan: Role Pembimbing/Auditor juga dapat mengakses Log Viewer untuk keperluan evaluasi atau audit MVP. |

#### 5.3.29 UC-29 Export Laporan, Master Data & Dokumen (Excel/PDF)

| **UC-29 Export Laporan, Master Data & Dokumen (Excel/PDF)** |  |
| --- | --- |
| **Aktor** | Seluruh 9 aktor internal (Admin Master Data, Sales Staff, Manager Sales, PPIC Manager, Production Staff, Warehouse Staff, QC Inspector, Logistics Staff, dan Manajemen/Pimpinan) sesuai cakupan data dan format pada Tabel 2.4. |
| **Deskripsi singkat** | Pengguna mengunduh setiap laporan dalam format PDF maupun Excel, serta mengunduh daftar data master atau dokumen operasional (SPBB, IR per transaksi, dan DO/surat jalan) sesuai format yang ditentukan pada Tabel 2.4 berdasarkan filter aktif. |
| **Precondition** | Pengguna sudah login melalui UC-01.<br>Peran pengguna memiliki izin ekspor atas jenis data dan format yang diminta sesuai Tabel 2.4.<br>Data transaksi/master sesuai filter atau dokumen acuan (SPBB, IR, DO) tersedia di sistem. |
| **Postcondition** | Berkas Excel atau PDF terunduh ke perangkat pengguna dengan penamaan baku ([jenis]_[YYYYMMDD_HHMMSS].[xlsx\|pdf]).<br>Data transaksi dan saldo stok tidak berubah (read-only).<br>Aktivitas ekspor tercatat pada tabel master_log_activities (action = EXPORT, metadata filter dan format pada kolom payload JSON). |
| **Alur normal** | 1. Pengguna membuka halaman laporan, daftar master data, atau detail dokumen operasional (SPBB, IR, atau DO) dan mengatur filter aktif.<br>2. Pengguna menekan tombol Export Excel atau Export PDF.<br>3. Sistem memvalidasi hak akses peran terhadap jenis data dan format ekspor di sisi server (Tabel 2.4) serta memvalidasi rentang tanggal filter.<br>4. Sistem menarik data sumber (termasuk panggilan API lintas domain, misalnya API Rekap HPP D3 untuk Laporan Laba Rugi) dan memeriksa ketersediaan serta batas maksimum baris.<br>5. Untuk Excel: sistem menyusun berkas UTF-8, melakukan sanitasi Excel Formula Injection, dan mengecualikan kolom kredensial/rahasia. Untuk PDF: sistem merender dokumen berkop PT Jatim Food Nusantara beserta ringkasan filter, nama pengunduh, dan timestamp cetak.<br>6. Sistem mencatat aktivitas ekspor ke master_log_activities (status = SUCCESS, action = EXPORT) dan mengirimkan berkas unduhan ke peramban pengguna. |
| **Alur alternatif / kegagalan** | A1. Akses peran atau format tidak diizinkan: server menolak permintaan (HTTP 403), mencatat log ACCESS_DENIED ke master_log_activities, dan menampilkan pesan penolakan.<br>A2. Rentang tanggal tidak valid atau data kosong: ekspor dibatalkan dan sistem menampilkan pesan validasi.<br>A3. Jumlah baris melebihi batas maksimum ekspor: server menolak ekspor dan meminta pengguna mempersempit filter.<br>A4. Pemanggilan API lintas domain gagal (misalnya API Rekap HPP D3 gagal saat ekspor Laporan Laba Rugi): sistem membatalkan ekspor agar tidak menghasilkan dokumen dengan angka tidak lengkap dan mencatat kegagalan ke log. |
| **Validasi & pesan kesalahan** | Tanpa hak akses jenis data: “Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini.”<br>Format tidak diizinkan: “Format ekspor [format] tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda.”<br>Rentang tanggal salah: “Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.”<br>Data kosong: “Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.”<br>Melebihi batas baris: “Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.”<br>Gagal API lintas domain: “Gagal memuat data lintas domain yang diperlukan untuk ekspor. Silakan coba kembali.”<br>Gagal render berkas: “Gagal membuat berkas ekspor. Silakan coba kembali.” |
| **Catatan / keputusan** | FR: FR-SYS-07\*, FR-SYS-08\*, FR-D1-15\*, FR-D2-14\*, FR-D3-13\*, FR-D4-13\*. BR: BR-S11, BR-S13\*. NFR: NFR-SEC-09\*, NFR-INT-06\*, NFR-PER-02\*.Pencatatan riwayat ekspor memanfaatkan tabel master_log_activities (tanpa menambah tabel baru pada basis data sehingga skema tetap 55 tabel). Khusus dokumen SPBB, Warehouse Staff dapat mencetak PDF satuan per SPBB (scope = SINGLE_SPBB) maupun Rekap 1 PDF per PRO (scope = RECAP_BY_PRO). |

#### 5.3.30 UC-30 Kelola Master Harga Standar Item

| UC-30 Kelola Master Harga Standar Item |  |
| --- | --- |
| Aktor | PPIC Manager (CRU: membuat, mengubah, melihat sesuai otorisasi). |
| Deskripsi singkat | PPIC Manager mengelola Master Harga / Tarif Standar Item (item_standard_costs) secara terpisah dari tabel items, mencakup bahan baku fisik (item_type = RM), komponen utilitas/jasa non-inventori (item_type = JASA: listrik, air, gas), serta Perlengkapan QC (item_type = QC_CONSUMABLE). Admin Master Data dan Production Staff tidak memiliki akses. |
| Precondition | Master Item (RM, JASA, dan Perlengkapan QC) sudah terdaftar melalui UC-03.PPIC Manager sudah login melalui UC-01. |
| Postcondition | Harga/tarif standar item (RM maupun JASA) tersimpan pada item_standard_costs (1 harga aktif per item).<br>Estimasi HPP terbaru yang diberikan Service Contract/API D3 (sebagai dasar Harga Jual Normal & Floor Price D1) otomatis mengikuti harga/tarif aktif terkini.<br>Transaksi PRO/WO yang sudah ada tidak berubah (snapshot pada wo_bom_snapshots).<br>Aksi tercatat di Master Log Activity. |
| Alur normal | 1. PPIC Manager membuka menu Master Harga Standar Item.<br>2. Pengguna memilih item aktif bertipe RM (bahan baku fisik), JASA (utilitas listrik, air, gas), atau QC_CONSUMABLE (Perlengkapan QC) yang terdaftar pada tabel items melalui UC-03.<br>3. Pengguna mengisi harga/tarif standar per 1 satuan dasar item (standard_cost >= 0) dan tanggal berlaku (effective_date).<br>4. Sistem memvalidasi keberadaan & status aktif item, nilai numerik >= 0, serta memastikan hanya ada 1 harga standar aktif per item (harga lama otomatis dinonaktifkan saat harga baru diaktifkan).<br>5. Sistem menyimpan data ke item_standard_costs (untuk item JASA bersifat non-inventori: tidak membuat stok di WH-RM, tidak membuat batch, dan tidak menulis stock_ledger) serta mencatat audit trail ke Master Log Activity. |
| Alur alternatif / kegagalan | A1. Item tidak ditemukan, tidak aktif, atau bertipe FG: ditolak.<br>A2. Harga/tarif standar negatif atau bukan angka: ditolak.<br>A3. Harga standar yang sudah dirujuk snapshot PRO/WO: tidak dihapus permanen, hanya dinonaktifkan.<br>A4. Admin Master Data, Production Staff, atau role lain tanpa hak akses mencoba mengakses/mengubah: ditolak oleh RBAC server (HTTP 403). |
| Validasi & pesan kesalahan | Item tidak valid: “Item bahan baku (RM) atau jasa/utilitas (JASA) tidak ditemukan atau tidak aktif.”<br>Tarif/harga tidak valid: “Harga atau tarif standar harus berupa angka dan tidak boleh negatif.”<br>Tanpa hak akses: “Anda tidak memiliki hak untuk mengubah Master Harga Standar Item.” |
| Catatan / keputusan | FR: FR-D3-02, FR-D3-15, FR-SYS-08\*. BR: BR-01, BR-18b, BR-18g. AC: AC-D3-07, AC-D3-08. Keputusan arsitektur: Identitas item RM, JASA, dan QC_CONSUMABLE disatukan ke tabel items (UC-03), dan seluruh harga/tarif standar disatukan ke tabel item_standard_costs yang hanya dikelola dan dilihat oleh PPIC Manager. |

#### 5.3.31 UC-31 Kelola Master Parameter QC

| UC-31 Kelola Master Parameter QC |  |
| --- | --- |
| Aktor | Admin Master Data (CRUD: membuat, mengubah, menonaktifkan, melihat).<br>QC Inspector (CRU: membuat, mengubah, melihat sesuai otorisasi).<br>PPIC Manager & Production Staff (R: hanya membaca). |
| Deskripsi singkat | Admin Master Data dan QC Inspector mengelola daftar Master Parameter Mutu QC (qc_parameters) yang digunakan sebagai acuan pemeriksaan in-process pada setiap lini WO (WO_L1, WO_L2, WO_L3, pemeriksaan QC) maupun QC akhir (FINAL_IR). |
| Precondition | Admin Master Data atau QC Inspector sudah login melalui UC-01. |
| Postcondition | Master Parameter QC tersimpan/diperbarui pada qc_parameters.<br>Riwayat inspeksi QC yang sudah tercatat tidak berubah.<br>Aksi tercatat di Master Log Activity. |
| Alur normal | 1. Pengguna membuka menu Master Parameter QC.<br>2. Pengguna memilih tambah atau ubah parameter mutu.<br>3. Pengguna mengisi kode unik (mis. QCP-L1-01..03, QCP-L2-01..02, QCP-L3-01..03, QCP-QC-01..02, QCP-FIN-01..03), nama parameter, tahap inspeksi (WO_L1, WO_L2, WO_L3, pemeriksaan QC, atau FINAL_IR), tipe uji (BOOLEAN_STATUS, NUMERIC_MIN, NUMERIC_MAX, atau NUMERIC_RANGE), nilai batas (min_value dan/atau max_value beserta unit_label °C/%/gram bila numerik), label lulus (pass_label), label gagal (fail_label), deskripsi standar, dan flag is_mandatory.<br>4. Sistem memvalidasi keunikan kode (case-insensitive) dan kelengkapan batas numerik sesuai tipe uji.<br>5. Sistem menyimpan parameter ke qc_parameters dan mencatat log aktivitas. |
| Alur alternatif / kegagalan | A1. Kode parameter duplikat atau kosong: ditolak.<br>A2. Tipe NUMERIC_MIN tanpa min_value, NUMERIC_MAX tanpa max_value, atau NUMERIC_RANGE dengan max_value &lt; min_value: ditolak.<br>A3. Parameter yang sudah dipakai pada inspeksi WO atau IR: tidak dapat dihapus permanen, hanya dinonaktifkan (is_active = false).<br>A4. Role tanpa izin mencoba menambah/mengubah: ditolak oleh RBAC server. |
| Validasi & pesan kesalahan | Kode duplikat / batas tidak valid: “Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.”<br>Tanpa hak akses: “Anda tidak memiliki hak akses untuk mengubah Master Parameter QC.” |
| Catatan / keputusan | FR: FR-D4-14\*, FR-SYS-08\*. BR: BR-01.<br>Contoh parameter standar per lini WO: WO L1 (Suhu Minyak Penggorengan 160–180 °C, Kadar Air Keripik &lt;= 2,00%, Warna & Kematangan), WO L2 (Kerataan Bumbu, Organoleptik Rasa & Kerenyahan), WO L3 (Kerapatan Segel, Berat per Pak >= 100,00 g, Visual Kemasan & Integritas Gas), WO QC (Kode Produksi & Label Kemasan, Deteksi Benda Asing / Metal Detector). |

#### 5.3.32 UC-32 Inspeksi QC In-Process per Lini WO (L1, L2, L3)

| UC-32 Inspeksi QC In-Process per Lini WO (L1, L2, L3) |  |
| --- | --- |
| Aktor | QC Inspector (CR: membuat inspeksi & inspeksi ulang, melihat).<br>PPIC Manager & Production Staff (R: hanya membaca status kelulusan QC WO). |
| Deskripsi singkat | QC Inspector melakukan pemeriksaan mutu in-process pada setiap lini Work Order (WO-L1 Penggorengan, WO-L2 Pembumbuan, dan WO-L3 Pengemasan) menggunakan seluruh parameter aktif dari qc_parameters, menerbitkan dokumen QCI-YYYYMM-XXXX, dan memutuskan kelulusan (LULUS / TIDAK_LULUS) sebagai gatekeeper untuk memulai eksekusi (In Progress) WO berikutnya atau input PRO Result. Hasil tidak lulus mengubah WO menjadi Rework untuk diperbaiki memakai bahan cadangan Master BOM di WH-PROD, lalu diinspeksi ulang berulang sampai lulus. |
| Precondition | QC Inspector sudah login melalui UC-01.<br>Work Order terkait (L1, L2, L3, atau QC) berstatus Completed dan qc_status masih PENDING atau TIDAK_LULUS.<br>Master Parameter QC aktif tersedia pada tahap terkait (UC-31). |
| Postcondition | Dokumen inspeksi tersimpan pada wo_qc_inspections (QCI-YYYYMM-XXXX, check_sequence berurutan) beserta rincian per parameter pada wo_qc_inspection_details.<br>Service Contract memperbarui work_orders.qc_status menjadi LULUS (membuka tombol Mulai Eksekusi WO tahap berikutnya / input PRO Result dan memicu posting PROD_CONSUME qty terpakai akhir) atau TIDAK_LULUS dan mengubah status WO menjadi Rework (menahan mulai eksekusi tahap berikutnya sampai perbaikan dan inspeksi ulang lulus).<br>Aktivitas tercatat pada Master Log Activity (action = QC_PASS atau QC_FAIL). |
| Alur normal | 1. QC Inspector membuka antrean Inspeksi QC Lini WO dan memilih WO berstatus Completed (qc_status = PENDING atau TIDAK_LULUS).<br>2. Sistem memuat daftar seluruh parameter aktif dari qc_parameters sesuai inspection_stage WO tersebut (WO_L1, WO_L2, atau WO_L3).<br>3. QC Inspector menginput hasil pemeriksaan untuk setiap parameter (nilai pengukuran numerik untuk Suhu Minyak, Kadar Air, Berat per Pak; atau pilihan status untuk Warna & Kematangan, Kerataan Bumbu, Organoleptik, Kerapatan Segel, Visual Kemasan, Kode Produksi & Label, dan Metal Detector).<br>4. Server mengevaluasi kelulusan tiap parameter (is_passed) dan memeriksa seluruh parameter wajib (is_mandatory = true).<br>5. Jika seluruh parameter wajib lulus, sistem menetapkan result_status = LULUS; jika terdapat >= 1 parameter wajib gagal, sistem otomatis menetapkan result_status = TIDAK_LULUS dan mewajibkan pengisian catatan temuan (notes).<br>6. Dalam satu DB Transaction, sistem menyimpan wo_qc_inspections & wo_qc_inspection_details, memanggil Service Contract D3 memperbarui work_orders.qc_status, dan mencatat log aktivitas. |
| Alur alternatif / kegagalan | A1. Ada parameter wajib yang belum diisi: penyimpanan ditolak.<br>A2. Hasil TIDAK_LULUS tanpa catatan temuan (notes): ditolak.<br>A3. WO belum berstatus Completed atau sudah berstatus qc_status = LULUS: ditolak.<br>A4. Apabila hasil TIDAK_LULUS, WO berstatus Rework dan Production Staff memperbaikinya memakai cadangan Rework yang dialokasikan dari Master BOM dan sudah ada di WH-PROD tanpa SPBB baru selama bahan itu masih ada, mencatat qty output, waktu, operator, catatan perbaikan, pemakaian jasa utilitas, dan sisa bahan akhir. WO kembali Completed lalu QC menginput inspeksi ulang pada WO yang sama dengan check_sequence berikutnya (2, 3, ...) tanpa menimpa histori kegagalan dan perbaikan sebelumnya. Siklus ini diulang tanpa batas jumlah pengulangan sampai lulus. |
| Validasi & pesan kesalahan | WO belum selesai: “Inspeksi QC lini hanya dapat dilakukan setelah Work Order berstatus Completed.” WO sudah lulus: “Work Order ini sudah dinyatakan Lulus QC sebelumnya.” Parameter wajib kosong / catatan gagal kosong: “Seluruh parameter wajib harus diisi, dan catatan temuan wajib diisi apabila terdapat parameter yang tidak lulus.” Blokir mulai eksekusi WO berikutnya (pada UC-12/UC-14): “WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC.” |
| Catatan / keputusan | FR: FR-D4-15\*. BR: BR-18c, BR-10, BR-S05. Keputusan ketat: Apabila 1 saja parameter wajib pada lini WO dinyatakan tidak lulus, server otomatis mengunci result_status = TIDAK_LULUS (tidak dapat di-override manual menjadi LULUS) sehingga eksekusi lini WO berikutnya tidak dapat dimulai sebelum perbaikan dan cek ulang dinyatakan LULUS. Perbaikan QC memakai cadangan Rework yang dialokasikan sejak awal dari Master BOM dan tersedia di WH-PROD. |

#### 5.3.33 UC-33 Kelola Kredit Limit Customer

| UC-33 Kelola Kredit Limit Customer |  |
| --- | --- |
| Aktor | Manajemen / Pimpinan (CRU: menetapkan, mengubah, mengakhiri limit sementara, dan melihat data kredit limit customer). |
| Deskripsi singkat | Manajemen / Pimpinan (Direksi) mengelola Batas Kredit Permanen (credit_limit), Batas Kredit Sementara (temp_credit_limit beserta periode mulai sampai selesai dan alasan wajib, serta pengakhiran manual tanpa menimpa limit normal), dan Termin Pembayaran (payment_term_days, bawaan 14 hari) untuk setiap customer. Peran lain (termasuk Admin Master Data dan Manager Sales) tidak memiliki akses kelola kredit limit (HTTP 403). |
| Precondition | Manajemen / Pimpinan sudah login melalui UC-01.<br>Data Master Customer sudah terdaftar pada tabel customers melalui UC-03. |
| Postcondition | Batas Kredit Permanen, Batas Kredit Sementara (beserta temp_limit_start, temp_limit_end, temp_limit_reason, temp_limit_set_by, temp_limit_set_at), atau Termin Pembayaran customer tersimpan pada tabel customers.<br>Batas kredit efektif langsung diterapkan pada validasi kredit Sales Order baru (UC-07) tanpa mengubah snapshot kredit pada SO yang sudah diajukan atau Approved.<br>Seluruh perubahan tercatat pada Master Log Activity (old_values dan new_values). |
| Alur normal | 1. Manajemen / Pimpinan membuka daftar customer dan memilih halaman pengelolaan Kredit Limit Customer.<br>2. Sistem menampilkan identitas customer, Batas Kredit Permanen saat ini, status dan periode Batas Kredit Sementara (bila aktif), Termin Pembayaran, serta ringkasan eksposur piutang berjalan.<br>3. Untuk mengatur Batas Kredit Permanen dan Termin Pembayaran: Manajemen / Pimpinan mengisi nilai credit_limit (>= 0), payment_term_days (>= 0), dan alasan perubahan (wajib), lalu menekan Simpan.<br>4. Untuk menetapkan Batas Kredit Sementara: Manajemen / Pimpinan mengisi temp_credit_limit (harus > Batas Kredit Permanen), tanggal mulai (temp_limit_start), tanggal selesai (temp_limit_end >= temp_limit_start), dan alasan pemberian (temp_limit_reason, wajib), lalu menekan Simpan.<br>5. Untuk mengakhiri Batas Kredit Sementara secara manual sebelum masa berlakunya habis: Manajemen / Pimpinan memilih aksi Akhiri Limit Sementara disertai alasan; sistem menonaktifkan limit sementara tanpa menimpa nilai Batas Kredit Permanen.<br>6. Sistem memvalidasi otorisasi peran (hanya Manajemen / Pimpinan) dan seluruh aturan input di sisi server, menyimpan perubahan pada tabel customers dalam satu DB Transaction, serta mencatat jejak audit ke Master Log Activity. |
| Alur alternatif / kegagalan | A1. Pengguna selain Manajemen / Pimpinan (termasuk Admin Master Data dan Manager Sales) mencoba mengakses atau mengubah data kredit limit: ditolak oleh RBAC server (HTTP 403) dan dicatat sebagai ACCESS_DENIED di Master Log Activity.<br>A2. Nilai credit_limit atau payment_term_days negatif, bukan angka, atau alasan perubahan kosong: penyimpanan ditolak.<br>A3. Batas Kredit Sementara &lt;= Batas Kredit Permanen, tanggal selesai lebih awal dari tanggal mulai, atau alasan kosong: penyimpanan ditolak.<br>A4. Kegagalan penyimpanan basis data: seluruh perubahan di-rollback. |
| Validasi & pesan kesalahan | Tanpa hak akses: “Anda tidak memiliki hak akses untuk mengelola kredit limit customer.”<br>Limit permanen / termin tidak valid: “Batas kredit permanen dan termin pembayaran harus berupa angka dan tidak boleh negatif.”<br>Alasan perubahan kosong: “Alasan perubahan batas kredit wajib diisi.”<br>Limit sementara tidak valid: “Batas kredit sementara harus lebih besar dari batas kredit permanen dan tanggal selesai tidak boleh lebih awal dari tanggal mulai.” |
| Catatan / keputusan | FR: FR-D1-16. NFR: NFR-SEC-05, NFR-SEC-07, NFR-INT-01, NFR-INT-04. Sesuai diagram Use Case, pengelolaan Batas Kredit Permanen maupun Batas Kredit Sementara pada UC-33 hanya diberikan kepada Manajemen / Pimpinan (Direksi). Data kredit limit disembunyikan dan diblokir (HTTP 403) bagi Admin Master Data pada UC-03. |

#### 5.3.34 UC-34 Kelola Role User

| UC-34 Kelola Role User |  |
| --- | --- |
| Aktor | Admin Master Data (CRUD: membuat, melihat, mengubah, menghapus role non-inti, dan mengatur matriks hak akses/permission). |
| Deskripsi singkat | Admin Master Data mengelola CRUD Master Role pada tabel roles dan mengatur matriks hak akses dinamis (12 permission pada tabel permissions dan role_permissions). Sembilan peran inti sistem tidak dapat dihapus, hak inti Admin Master Data tidak dapat dicabut, dan Admin Master Data tidak memiliki hak tulis Master BOM. |
| Precondition | Admin Master Data sudah login melalui UC-01.<br>Sembilan peran inti sistem dan daftar permission baku telah tersedia pada tabel roles dan permissions. |
| Postcondition | Data role baru atau perubahan role tersimpan pada tabel roles dan konfigurasi permission tersimpan pada tabel role_permissions.<br>Perubahan hak akses berlaku pada validasi RBAC server bagi pengguna dengan role terkait.<br>Seluruh aksi tercatat pada Master Log Activity. |
| Alur normal | 1. Admin Master Data membuka menu Master Role & Hak Akses.<br>2. Sistem menampilkan daftar seluruh role beserta kode, nama, deskripsi, jumlah pengguna, dan ringkasan permission yang ditetapkan.<br>3. Untuk menambah atau mengubah role: Admin mengisi kode role unik (huruf kecil, angka, garis bawah; maks. 30 karakter), nama role (maks. 60 karakter), deskripsi, serta memilih permission yang diberikan pada matriks hak akses.<br>4. Untuk memperbarui matriks hak akses dinamis: Admin membuka halaman matriks permission role terkait, mencentang atau melepas permission sesuai kebutuhan, lalu menekan Simpan.<br>5. Untuk menghapus role non-inti: Admin memilih aksi Hapus pada role kustom yang tidak sedang digunakan oleh akun pengguna.<br>6. Sistem memvalidasi keunikan kode role, proteksi 9 peran inti, proteksi hak inti Admin Master Data, dan larangan hak tulis Master BOM bagi Admin Master Data, lalu menyimpan perubahan dalam satu DB Transaction dan mencatat log ke Master Log Activity. |
| Alur alternatif / kegagalan | A1. Pengguna selain Admin Master Data mencoba mengakses atau mengubah Master Role: ditolak oleh RBAC server (HTTP 403).<br>A2. Kode role kosong, duplikat, atau format tidak sesuai ([a-z0-9_]): penyimpanan ditolak.<br>A3. Percobaan menghapus salah satu dari 9 peran inti sistem atau role yang masih dipakai oleh akun pengguna: ditolak.<br>A4. Percobaan mencabut hak inti Admin Master Data atau memberikan hak tulis Master BOM kepada Admin Master Data: ditolak oleh validasi server. |
| Validasi & pesan kesalahan | Tanpa hak akses: “Anda tidak memiliki hak akses untuk aksi ini.”<br>Kode role tidak valid atau duplikat: “Kode role wajib diisi, harus unik, dan hanya boleh berisi huruf kecil, angka, atau garis bawah.”<br>Hapus peran inti / role terpakai: “Peran inti sistem atau role yang masih digunakan pengguna tidak dapat dihapus.”<br>Proteksi hak Admin: “Hak inti Admin Master Data tidak dapat dicabut dan Admin tidak diperbolehkan memiliki hak tulis Master BOM.” |
| Catatan / keputusan | FR: FR-SYS-12, FR-SYS-08\*. NFR: NFR-SEC-07, NFR-INT-01, NFR-INT-04. Catatan: Pengelolaan akun pengguna dan penetapan role ke user berada pada UC-02, sedangkan CRUD Master Role dan matriks hak akses dinamis dipisahkan ke UC-34. Daftar Master Role dapat diekspor ke format Excel oleh Admin Master Data melalui UC-29 (Tabel 2.4). |

### 5.3 Alur Kerja Sistem

Bagian ini menjelaskan alur kerja sistem dalam bentuk gambar. Setiap gambar memakai kolom untuk tiap peran. Kotak persegi panjang adalah langkah kerja. Belah ketupat adalah pertanyaan keputusan. Kotak berwarna adalah hasil dari pilihan jawaban. Singkatan nama dokumen dijelaskan artinya saat pertama kali disebut. Gambar alur pada bagian ini tidak diganti pada revisi 17 Desember 2026. Gambar perlu diekspor ulang dan dimasukkan manual sesudah file diagram diperbarui.

#### 5.4.1 Alur Keseluruhan dari Pesanan sampai Pengiriman

*[Gambar: lihat file .docx]*

*Gambar 5.4.1 Alur Keseluruhan dari Pesanan sampai Pengiriman*

Gambar ini merangkum seluruh alur kerja, dari penerimaan bahan baku sampai laporan. Alurnya mulai dari bahan baku masuk ke gudang bahan baku, pesanan penjualan (SO) dibuat dengan satuan pcs, pack, dus, karton, atau palet, persetujuan Manajer Penjualan, produksi dengan pemeriksaan mutu (QC) yang wajib di tiap WO, laporan pemeriksaan mutu (IR) akhir, pengiriman dengan surat jalan (DO) sesuai satuan pesanan, sampai laporan. Pesanan barang reject (SO-REJ) langsung dibuatkan DO reject (DO-REJ) dan melewati produksi. Setiap tahap dicatat otomatis di log aktivitas. Master BOM disusun tiga level dan hanya versi berstatus ACTIVE yang dipakai produksi. Hasil L1 dan L2 dicatat dalam KG, sedangkan hasil akhir tetap PCS.

Pesanan ada dua jenis. SO reguler masuk ke produksi. Pesanan barang reject langsung dibuatkan DO barang reject dan melewati produksi. Setiap tahap dicatat otomatis di log aktivitas.

#### 5.4.2 Alur Pesanan Penjualan

Gambar ini menjelaskan cara membuat SO, baik SO reguler maupun pesanan barang reject. Staf Penjualan memilih jenis pesanan dan satuan jual customer, yaitu pcs, pack, dus, karton, atau palet. Jumlah pesanan dihitung dalam pcs: jumlah pesanan dikali isi satuan yang dipilih, contohnya 1 pack isi 10 pcs, 1 dus isi 40 pcs, dan 1 palet isi 800 pcs. Harga netto SO reguler dihitung dari estimasi HPP per pcs dikali isi satuan, lalu ditambah margin standar, kemudian dikurangi diskon bertingkat yang dinilai dari jumlah dalam pcs. Pesanan barang reject memakai harga khusus reject.

Sistem memeriksa input yang dimasukkan. Customer harus terdaftar, minimal ada satu barang, dan jumlah serta harga harus lebih dari nol. Kalau tidak benar, input ditolak dan Staf Penjualan memperbaikinya. Setelah itu, harga SO reguler diperiksa dalam pengaman HPP 3 zona. Zona aman lolos otomatis. Zona peringatan ditahan untuk persetujuan Manajer Penjualan. Zona bahaya membuat diskon diturunkan ke batas aman atau pesanan ditolak, sesuai aturan yang dipilih.

Pesanan yang sudah diajukan diperiksa oleh Manajer Penjualan. Manajer hanya bisa menyetujui atau mengembalikannya menjadi draft. Pesanan tidak bisa dibatalkan. Setelah DO terkirim, sales memperbarui jumlah terkirim dan status pesanan, lalu menyusun laporan penjualan serta laba rugi untuk dibaca pimpinan.

*[Gambar: lihat file .docx]*

*Gambar 5.4.2 Alur Pesanan Penjualan*

#### 5.4.3 Alur Penerimaan Bahan Baku

*[Gambar: lihat file .docx]*

*Gambar 5.4.3 Alur Penerimaan Bahan Baku*

Gambar ini menjelaskan cara mencatat penerimaan bahan baku ke gudang bahan baku. Staf Gudang mengisi form penerimaan berisi bahan, jumlah, nomor surat supplier, tanggal terima, dan tanggal expired.

Sistem memeriksa kelengkapan input dan memastikan nomor batch bahan belum pernah dipakai. Input yang tidak benar ditolak dan dikembalikan ke form. Setelah tersimpan, sistem menghitung sisa umur bahan dari tanggal expired-nya. Batch bahan yang masih baik siap dipakai untuk produksi. Bahan yang hampir expired diberi notifikasi di dashboard gudang dan dipakai lebih dulu. Bahan yang sudah expired dilarang dipakai untuk produksi.

#### 5.4.4 Alur Permintaan Bahan ke Gudang

*[Gambar: lihat file .docx]*

*Gambar 5.4.4 Alur Permintaan Bahan ke Gudang*

Gambar ini menjelaskan cara menerbitkan surat permintaan bahan ke gudang (SPBB) untuk memindahkan bahan baku ke gudang produksi. Ada dua jenis SPBB ini: SPBB Awal untuk seluruh WO L1, L2, dan L3 yang dirilis di awal saat PRO dirilis (diproses per WO), dan SPBB Lanjutan untuk tambahan bahan bila cadangan WH-PROD sudah habis. Bila stok gudang bahan baku kurang, pekerjaan tetap dirilis dan dokumen permintaan tetap masuk ke Gudang agar kekurangan terlihat dan dapat diterima atau direstok. Bila saldo gudang produksi sudah menutup seluruh kebutuhan satu level, permintaan awal level itu tidak diterbitkan.

Staf Gudang mengambil daftar SPBB yang menunggu, memilih surat referensi, lalu memeriksanya. Batch bahan dipilih dengan aturan yang paling cepat expired dipakai dulu. SPBB disimpan dan catatan bahan keluar dari gudang bahan baku serta masuk ke gudang produksi dibuat bersamaan. Kalau pencatatan gagal, semua perubahan dibatalkan. Bila permintaan bahan awal diterbitkan, tahap produksi menunggu dokumen itu selesai diproses Gudang. Bila kebutuhan sudah tertutup saldo gudang produksi, tahap dapat berjalan tanpa dokumen awal.

Kalau bahan di gudang produksi tidak cukup saat produksi berjalan, Staf Produksi mengajukan SPBB lanjutan yang mengacu ke SPBB awal. Gudang lalu menerbitkan SPBB lanjutan dan mengirim bahan tambahan ke gudang produksi. Cadangan perbaikan dipakai terlebih dahulu. Permintaan bahan lanjutan hanya dibuat bila cadangan dan saldo yang dialokasikan habis.

#### 5.4.5 Alur Penerimaan Hasil QC

*[Gambar: lihat file .docx]*

*Gambar 5.4.5 Alur Penerimaan Hasil QC*

Gambar ini menjelaskan cara mencatat hasil QC ke gudang. QC Inspector mengirim laporan berisi PRO Result, pesanan yang terkait, jumlah yang diterima, ditahan, dan ditolak, serta alasan hold bila ada barang hold.

Staf Gudang memastikan penerimaan laporan itu dan memeriksa tanggal expired produk jadi. Sistem memeriksa laporan IR. Laporan yang tidak benar ditolak dan dikembalikan ke QC Inspector.

Hasil yang benar dicatat bersamaan. Barang yang diterima masuk ke gudang barang jadi dan khusus untuk pesanan itu. Barang yang ditolak masuk ke gudang reject dan bisa ditandai dijual lagi. Barang yang ditahan tetap di area hold. Kalau barang reject ditandai dijual lagi, stok di gudang reject bisa dipakai untuk pesanan barang reject.

#### 5.4.6 Alur Pengeluaran Barang untuk Pengiriman

*[Gambar: lihat file .docx]*

*Gambar 5.4.6 Alur Pengeluaran Barang untuk Pengiriman*

Gambar ini menjelaskan cara mengeluarkan barang untuk pengiriman. Staf Pengiriman menerbitkan DO sesuai satuan pesanan customer, yaitu pcs, pack, dus, karton, atau palet. Jumlah kirim juga dihitung dalam pcs: jumlah kirim dikali isi satuan yang dipilih. Staf Gudang mengambil barang dari batch dan rak yang dicatat, lalu mencatat barang keluar dari stok dalam pcs. Sistem kemudian memperbarui jumlah terkirim dalam satuan pesanan dan dalam pcs pada pesanan di sales. Form pengiriman menampilkan stok tersedia dan memberi peringatan bila jumlah kirim melebihi stok.

Staf Gudang membuka daftar DO yang siap kirim dan memilih satu DO. Sistem memeriksa statusnya masih siap kirim. Gudang asal ditentukan dari jenis DO: DO biasa dan DO pengganti dari gudang barang jadi, DO barang reject dari gudang reject. Sistem juga memeriksa jumlah barang tidak melebihi stok gudang, dan Staf Gudang memeriksa barang fisik sudah sesuai DO dan pesanan yang terkait.

Kalau semua benar, status DO diubah menjadi Kirim dan catatan barang keluar dari stok dibuat. Kalau pencatatan gagal di tengah jalan, semua perubahan dibatalkan dan stok kembali seperti semula. Sistem lalu memperbarui jumlah terkirim dan status pesanan di sales.

#### 5.4.7 Alur Penerimaan Barang Retur

*[Gambar: lihat file .docx]*

*Gambar 5.4.7 Alur Penerimaan Barang Retur*

Gambar ini menjelaskan cara menerima kembali barang retur yang cacat dari customer. Staf Penjualan mengirim daftar retur yang sudah disetujui.

Staf Gudang membuka form penerimaan retur dan memilih nomor retur (RET) yang sudah disetujui. Sistem memeriksa pengajuan itu dan kesesuaian barang reject dengan dokumennya. Barang yang tidak sesuai ditolak.

Penerimaan retur disimpan dan catatan barang masuk ke gudang reject dibuat bersamaan. Sistem lalu menurunkan jumlah terkirim di sales, jadi pesanan kembali terkirim sebagian dan retur menjadi penggantian sedang berjalan. Penggantian dilanjutkan lewat PRO tambahan di produksi dan DO pengganti di pengiriman. Setelah barang tiba di gudang reject, QC Inspector membuat laporan IR barang retur untuk memeriksa ulang kerapatan segel, berat per pak minimal 100 gram, visual kemasan dan integritas gas, serta jenis kerusakannya, lalu menentukan disposisi, misalnya dijual lagi. PRO tambahan hanya dibuat kalau hasil pemeriksaan membuktikan barang memang cacat.

#### 5.4.8 Alur Produksi dan HPP

Batch produksi BTH-PRO dan sub-batch reject. Nomor batch produksi BTH-PRO dibuat saat WO pertama pada PRO dirilis dan dicatat pada production_orders.batch_number beserta batch_started_at. Formatnya BTH-PRO-YYYYMM-XXXXXX. Nomor yang sama dipakai pada PRO, seluruh WO, PRO Result, IR, IR Receipt, dan batch gudang hasil yang diterima di WH-FG sampai penelusuran pengiriman, sehingga batch tidak berganti nomor di tengah jalan. Bagian reject memakai sub-batch turunan dengan akhiran -RJ, contoh BTH-PRO-202612-000012-RJ. Batch reject tertelusur ke batch induknya melalui batches.parent_batch_id dan ke PRO melalui batches.pro_id. Nilai batches.batch_kind membedakan STANDARD untuk batch biasa, GOOD untuk hasil yang diterima, dan REJECT untuk sub-batch reject.

Hasil jadi, pemeriksaan QC, dan berat sampel. Target dan hasil tidak harus sama. Target L1 dan L2 dalam KG dan target L3 dalam PCS adalah sasaran, bukan nilai yang dipaksa sama dengan hasil. Production Staff mencatat hasil jadi aktual pada qty_output, yang boleh kurang atau lebih dari target, beserta alasan selisih pada variance_reason bila hasil jadi berbeda dari target. QC Inspector memeriksa seluruh hasil jadi batch pada tiap WO. Hasil pemeriksaan hanya lulus atau tidak lulus untuk seluruh batch tahap itu. Bila lulus, semua hasil jadi tahap itu lanjut ke tahap berikutnya. Bila tidak lulus, semua hasil tahap itu dikerjakan ulang (Rework) memakai cadangan WH-PROD, lalu diperiksa ulang sampai lulus. Reject hanya ditentukan pada Inspection Report akhir melalui qty accepted, hold, dan rejected, dan qty rejected masuk stok WH-DEFECT. Pada L3, QC Inspector mencatat berat sampel minimum sample_weight_min_g dan berat sampel rata-rata sample_weight_avg_g dalam gram. Berat sampel minimum standar adalah 100 gram sesuai berat bersih FG, rata-rata tidak boleh lebih kecil dari minimum. Berat sampel minimum di bawah standar tetap dicatat dan tidak mengubah hasil QC pilihan QC Inspector, lulus tetap lulus dan tidak lulus tetap tidak lulus.

Cadangan WH-PROD, rework, dan SPBB Lanjutan. Cadangan Rework bahan fisik dialokasikan sejak awal di WH-PROD dan ditampilkan sebagai cadangan awal qty_reserve, cadangan terpakai qty_reserve_used, dan cadangan sisa yaitu qty_reserve dikurangi qty_reserve_used. Rework memakai cadangan WH-PROD yang masih ada secara langsung tanpa persetujuan PPIC. SPBB Lanjutan hanya boleh diajukan bila cadangan item yang diminta sudah habis, dan backend menolak pengajuan selama cadangan masih tersisa. Pengajuan SPBB Lanjutan wajib menyertakan alasan kenapa bahan yang sudah dilebihkan habis, terhubung ke SPBB Awal sebagai parent_spbb_id, dan memicu notifikasi ke PPIC serta Gudang. PPIC menerima notifikasi dan memantau, bukan memberi persetujuan sebelum rework berjalan.

Pemeriksaan QC tiap WO. WO hanya terdiri dari L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan. Sesudah Production Staff menyelesaikan satu tahap dan mencatat hasil jadi aktual, QC Inspector memeriksa seluruh hasil jadi batch tahap itu. Tahap berikutnya hanya dibuka sesudah tahap sebelumnya lulus QC. Bila tidak lulus, seluruh hasil tahap itu masuk Rework memakai cadangan WH-PROD dan diperiksa ulang sampai lulus. Sesudah L3 lulus QC, qty PRO Result sama dengan hasil jadi L3 yang lulus itu.

Perlengkapan QC pada pemeriksaan itu. Perlengkapan QC ada sebagai bagian kecil di dalam tiap tahap L1 Penggorengan, L2 Pembumbuan, dan L3 Pengemasan, bukan level tersendiri. PPIC mengisi takaran standar per pemeriksaan atau per batch beserta cadangan qty tetap, dan mengelola harga standar item QC. Saat PRO dirilis kebutuhan itu ikut snapshot WO dan SPBB Awal dari WH-RM ke WH-PROD, tidak dikali qty target. QC Inspector satu-satunya yang mencatat qty terpakai nyata saat inspeksi. Pemakaian mengurangi WH-PROD secara FEFO dan tercatat per inspeksi dan batch produksi. Pemeriksaan ulang memakai cadangan yang ada. SPBB Lanjutan hanya diajukan bila cadangan dan sisa alokasi habis, wajib alasan, memberi notifikasi ke PPIC, dan tidak perlu persetujuan PPIC. HPP memakai qty terpakai nyata dikali snapshot harga. Sisa yang layak tetap di WH-PROD. Production tidak mengisi pemakaian Perlengkapan QC dan tidak melihat harga atau HPP.

Master BOM versi baru. PPIC menjadikan versi yang dipakai melalui Jadikan Default. Versi lama tidak diubah dan BOM tidak menunggu pemeriksaan QC.

*[Gambar: lihat file .docx]*

*Gambar 5.4.8 Alur Produksi dan HPP*

Gambar ini menjelaskan cara membuat perintah produksi (PRO) dan menghitung HPP. Staf Produksi mengambil pesanan yang sudah disetujui dari sales. Satu PRO bisa dibuat dari satu pesanan atau gabungan beberapa pesanan. Berat bersih produk jadi dipakai untuk menghitung target hasil setengah jadi L1 dan L2 dalam KG. Target L1 dan L2 dihitung dalam KG dari target PCS dan berat bersih produk. Kebutuhan bahan dibedakan menjadi takaran masak, cadangan perbaikan, dan total yang dialokasikan.

Sistem memeriksa resep bahan (BOM) untuk produk itu, berisi bahan fisik dan jasa utilitas seperti listrik, air, dan gas yang tidak disimpan di gudang, beserta harga standar bahan dan jasanya. Takaran resep murni dan cadangan Rework dicatat terpisah, jadi kebutuhan bahan merupakan gabungan keduanya kalau QC tidak lulus. Kalau resepnya tidak ada, PRO tidak bisa dibuat. Pekerjaan dipecah menjadi WO L1 penggorengan, L2 pembumbuan, L3 pengemasan, dan pemeriksaan QC tiap WO. Seluruh WO dirilis di awal untuk penyiapan bahan, sedangkan pada tahap eksekusi setiap lini wajib selesai dan dinyatakan lulus QC sebelum mulai mengerjakan tahap berikutnya maupun menginput PRO Result. Jasa utilitas tidak masuk gudang bahan baku dan tidak membuat SPBB, tetapi nilainya tetap dihitung dalam biaya produksi (HPP) dan snapshot resep serta harga saat itu dikunci. PPIC Manager mengisi Level 1 sampai Level 3 dengan takaran Per 1 PCS atau Per Batch. Takaran resep dan persen cadangan bahan dicatat terpisah, lalu PPIC memilih versi resep yang dipakai melalui aksi Jadikan Default tanpa menunggu QC (untuk pesanan khusus, Production Staff dapat memilih versi non-default saat membuat PRO baru, dengan alasan wajib); versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. Versi default sebelumnya menjadi tidak aktif.

Seluruh WO pada PRO (L1, L2, dan L3) dapat direlease sekaligus di awal. Sebelum direlease, sistem memeriksa stok bahan baku gabungan (WH-PROD aktif + WH-RM aktif) sebesar kebutuhan dari total takaran resep dan cadangan Rework untuk setiap WO. Kalau stok kurang, WO tetap Released, SPBB Awal berstatus Requested diterbitkan ke Gudang, dan kekurangan ditandai Stok Kurang atau Stok Kosong. Kalau stok cukup, WO berubah menjadi Released dan langsung muncul di antrean Gudang; Gudang menerbitkan SPBB awal per WO sebesar selisih netto kebutuhan tersebut dan memindahkan seluruh bahan dari gudang bahan baku ke gudang produksi sejak awal. Produksi kemudian menjalankan tiap WO secara berurutan (mulai WO berikutnya hanya setelah tahap sebelumnya selesai dan lulus QC). Kalau hasil QC tidak lulus, WO masuk status perbaikan (Rework) dan Staf Produksi memperbaikinya memakai cadangan Rework yang dialokasikan dan sudah ada di gudang produksi, lalu QC Inspector memeriksa ulang. Itu diulang sampai lulus, tanpa batas jumlah pengulangan. SPBB lanjutan hanya diajukan sebagai pengecualian kalau cadangan sudah habis dan bahan tetap kurang, wajib ada alasan kenapa cadangan Rework sudah habis dan Manajer PPIC diberi tahu.

Setelah kebutuhan bahan diproses Gudang menuju WH-PROD, tahap 1 sampai 3 dikerjakan berurutan dan tiap tahap diperiksa QC Inspector sesudah selesai. Tahap berikutnya hanya dibuka sesudah tahap sebelumnya lulus QC. HPP total adalah jumlah biaya ketiga tahap dari bahan yang benar-benar terpakai, termasuk bahan cadangan yang terpakai selama perbaikan dan jasa utilitas selama perbaikan, dikurangi nilai sisa bahan yang masih layak pakai. Sisa cadangan yang tidak terpakai tetap di gudang produksi. HPP dikunci supaya tidak berubah walaupun BOM diubah belakangan. PRO Result dikirim ke QC Inspector untuk diperiksa. Hasil L1 dan L2 dicatat dalam KG. Pemakaian listrik, air, dan gas dicatat dari angka meter awal dan meter akhir.

#### 5.4.9 Alur QC dan Pengiriman

Gambar ini menjelaskan QC dan penerbitan DO. QC Inspector memeriksa setiap WO L1, L2, dan L3, dengan parameter dari master parameter QC. Kalau ada tahap yang tidak lulus, tahap itu diperbaiki memakai bahan cadangan lalu diperiksa ulang sampai lulus. Setelah seluruh tahap lulus, QC Inspector menerima PRO Result dan membuat laporan IR akhir dengan parameter mutu aktif dari master parameter QC.

QC Inspector memeriksa tiap WO L1, L2, dan L3 sesudah tahap itu selesai. Setelah L3 lulus QC, QC Inspector menerima PRO Result untuk membuat laporan IR akhir. Satu PRO Result hanya punya satu laporan yang berlaku. Hasil L3 dicatat dalam PCS bilangan bulat. Pemeriksaan QC dilakukan pada tiap WO sesudah tahap itu selesai.

Jumlah PRO Result dibagi menjadi diterima, ditahan, dan ditolak. Jumlah ketiganya harus sama dengan jumlah PRO Result, dan bila ada yang ditahan, QC Inspector wajib mengisi catatan alasan hold. Kalau tidak sesuai, penyimpanan ditolak dan QC Inspector memperbaikinya. Hasil pemeriksaan dikirim ke gudang dan dicatat di stok. Barang yang diterima masuk gudang barang jadi dan khusus untuk pesanan itu. Barang yang ditolak masuk gudang reject dan bisa ditandai dijual lagi. Barang yang ditahan tetap di area hold sampai ada keputusan akhir: dilepas menjadi diterima atau ditetapkan reject. Hasil akhir produksi tetap dalam PCS dan hanya dicatat sesudah semua tahap selesai dan lulus pemeriksaan.

Setelah itu, Staf Pengiriman menerbitkan DO. DO biasa dan DO pengganti dari gudang barang jadi. DO barang reject dari gudang reject. Gudang mengirim barang dan mencatat barang keluar dari stok. Setelah barang sampai, Staf Pengiriman mencatat DO diterima beserta waktu terimanya, dan waktu itu menjadi awal perhitungan durasi retur. Tidak ada blokir 24 jam; sistem menghitung durasi sejak received_at, mensyaratkan minimal pesanan 1.000 PCS, dan membatasi retur kumulatif 20% per item SO (di atas 20% wajib mengisi exception_notes).

*[Gambar: lihat file .docx]*

*Gambar 5.4.9 Alur QC dan Pengiriman*

#### 5.4.10 Alur Retur Barang Berdasarkan Durasi sejak received_at

*[Gambar: lihat file .docx]*

*Gambar 5.4.10 Alur Retur Barang Berdasarkan Durasi sejak received_at*

Gambar ini menjelaskan alur retur penjualan dengan minimal pesanan 1.000 PCS. Staf Penjualan membuat form retur dari DO yang sudah diterima. Tidak perlu foto atau video. Sistem menampilkan lama sejak barang diterima tanpa memblokir pengajuan, dan retur kumulatif di atas 20% wajib diberi catatan pengecualian. Jumlah retur yang masih dapat diajukan dikurangi retur sebelumnya pada item pengiriman yang sama. Sesudah verifikasi dan pemeriksaan retur, tampilan kembali ke daftar.

QC Inspector memeriksa laporan IR lama. Kalau barang terbukti baik, klaim ditolak dan retur dibatalkan. Kalau barang terbukti cacat, QC Inspector meneruskannya ke Manajer Penjualan untuk disetujui.

Setelah disetujui, gudang mencatat penerimaan retur saat barang reject tiba dan barang masuk ke gudang reject. QC Inspector membuat laporan IR barang retur untuk mencatat kondisi barang sebenarnya. Sales menurunkan jumlah terkirim, jadi pesanan kembali terkirim sebagian dan retur menjadi penggantian sedang berjalan.

Produksi membuat PRO tambahan sampai jumlah yang diterima mencukupi sisa pesanan. Setelah cukup, Staf Pengiriman menerbitkan DO pengganti. DO pengganti gratis dan tidak ditagih dua kali. Setelah barang pengganti terkirim, pesanan kembali terkirim semua dan retur selesai. Retur yang sudah disetujui atau sedang dalam proses penggantian dapat dipilih selama masih ada sisa yang belum dibuatkan perintah produksi.

#### 5.4.11 Alur Export Laporan dan Dokumen

Export D3 Excel dan PDF. Export D3 dalam format Excel dan PDF hanya tersedia untuk dua laporan, yaitu Laporan Produksi dan HPP serta Laporan Pemakaian Bahan. Export dokumen operasional D3 dihapus, jadi tidak ada export operasional D3 di luar dua laporan tersebut. Nama file memuat jenis laporan, periode filter, lalu tanggal, jam, menit, dan detik waktu file dibuat dalam WIB, contoh Laporan_Produksi_Hpp_Periode_2026-12-01_sampai_2026-12-22_Dibuat_2026-12-22_09-38-30_WIB.xlsx dan Laporan_Pemakaian_Bahan_Baku dengan pola yang sama untuk PDF. Isi file adalah data laporan nyata sesuai filter aktif, bukan contoh atau data kosong. Laporan Produksi dan HPP memuat antara lain nomor PRO, batch, target, qty hasil L3 yang lulus QC, selisih dari target, alasan selisih, rincian HPP, total HPP, dan HPP per qty hasil. Laporan Pemakaian Bahan memuat antara lain nomor WO, nomor PRO, batch, tahap, item, takaran resep, cadangan awal, cadangan terpakai, cadangan sisa, pemakaian dari WH-PROD, sisa akhir, meter utilitas, dan qty terpakai. Kolom biaya pada Laporan Pemakaian Bahan hanya tampil bagi peran yang berhak melihat nilai keuangan, sedangkan Production Staff menerima laporan qty tanpa biaya dan tanpa HPP.

Warna nomor dokumen D3. Warna nomor dokumen D3 dibedakan agar mudah dikenali. Nomor IRR memakai latar badge #462C7D dengan teks putih. Nomor WO memakai latar badge #FE8504 dengan teks gelap #1F1300 agar tetap terbaca. Nomor BATCH memakai latar badge #533416 dengan teks putih. Kombinasi latar dan teks tersebut dipilih agar kontras dan nomor tetap jelas dibaca.

Data contoh realistis. Data contoh atau seeder dibuat realistis dengan sedikit keadaan nyata yang mudah ditunjukkan. Master BOM tetap banyak, yaitu 22 versi Master BOM untuk beragam varian dan riwayat versi. Data transaksi produksi dibuat ringkas, yaitu 12 PRO dan 36 WO, dengan keadaan nyata seperti PRO selesai, PRO sedang berjalan di L2, PRO rework L2 memakai cadangan WH-PROD, PRO menunggu bahan, dan PRO siap PRO Result dengan selisih kecil dari target. PRO aktif yang belum sampai L3 menunjukkan tahap yang sedang berjalan dan status QC tahap itu. Jumlah ringkas ini membuat demo mudah ditelusuri tanpa mengorbankan kelengkapan Master BOM.

*[Gambar: lihat file .docx]*

*5.4.11 Alur Export Laporan dan Dokumen (Excel/PDF)*

Gambar 5.4.11 Alur Export Laporan dan Dokumen (Excel/PDF)

Gambar ini menjelaskan alur export laporan, daftar master data, dan dokumen operasional seperti SPBB, laporan IR, dan DO, ke format file Excel atau PDF. User membuka halaman terkait, mengatur filter, lalu klik tombol Export Excel atau Export PDF. Laporan penjualan dan laporan pemenuhan pesanan dapat difilter menurut periode, pelanggan, item, dan tipe pesanan. Laporan pemenuhan juga dapat difilter menurut status pesanan.

Sistem memeriksa hak akses user sesuai perannya untuk jenis data dan format file yang diminta menurut Tabel 2.4. Pemeriksaan dilakukan oleh sistem, bukan hanya di layar user. Sistem juga memeriksa filter dan mengambil data sumber, termasuk dari modul lain bila diperlukan. Untuk Excel, isi file diamankan dan data sensitif tidak disertakan. Untuk PDF, tampilan dibuat dengan kop PT Jatim Food Nusantara dan ditambah keterangan cetak. Semua kegiatan export dicatat di log aktivitas sebelum file didownload user.

## 6. Aturan Validasi Input dan Pesan Kesalahan

Aturan validasi berikut dirangkum dari spesifikasi use case (Bab 5.3) dan kebutuhan nonfungsional (Bab 4). Seluruh validasi dijalankan di sisi server, pesan kesalahan ditampilkan dalam Bahasa Indonesia tanpa membocorkan detail teknis, dan teks di dalam kurung siku [ ] pada pesan merupakan placeholder yang diganti nilai sebenarnya saat ditampilkan. Kolom Acuan merujuk pada use case (UC), kebutuhan fungsional (FR), aturan bisnis (BR), dan kebutuhan nonfungsional (NFR); tanda \* menandakan usulan yang belum ada pada BRD.

| **ID** | **Form / field** | **Aturan validasi** | **Pesan kesalahan** | **Acuan** |
| --- | --- | --- | --- | --- |
| **Lintas Domain (Sistem)** |  |  |  |  |
| VAL-001 | Seluruh form dan permintaan AJAX / Token CSRF | Setiap form dan permintaan AJAX wajib membawa token CSRF yang valid; permintaan tanpa token atau dengan token tidak valid ditolak. | “Sesi form tidak valid. Muat ulang halaman dan coba lagi.” | UC-01; NFR-SEC-06 |
| VAL-002 | Seluruh form / Field kuantitas dan nilai uang | Angka desimal standar memakai langkah 0,01. Field presisi tinggi dapat memakai empat desimal. Field PCS dan satuan hitung diskret wajib bilangan bulat dengan langkah 1 dan validasi backend. | “Qty harus berupa angka lebih dari 0.” | NFR-SEC-05; NFR-INT-03 |
| VAL-003 | Seluruh aksi / Permission | Hak akses diperiksa di sisi server pada setiap aksi, bukan hanya disembunyikan di antarmuka. | “Anda tidak memiliki hak akses untuk aksi ini.” | FR-SYS-01; NFR-SEC-07 |
| VAL-004 | Seluruh proses posting / Kegagalan sistem atau API lintas domain | Posting berjalan dalam DB Transaction. Bila gagal, seluruh perubahan dibatalkan (rollback) dan tidak ada data setengah jalan; pesan tidak memuat detail teknis atau stack trace. | “Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.” | FR-D2-13; NFR-INT-01; NFR-REL-01; NFR-REL-02 |
| **UC-01 Login & Verifikasi MFA** |  |  |  |  |
| VAL-005 | Form Login / Username, Kata sandi | Kedua field wajib diisi. | “Username dan kata sandi wajib diisi.” | UC-01; FR-SYS-01 |
| VAL-006 | Form Login / Username, Kata sandi | Kredensial dicocokkan dengan hash kata sandi. Pesan sengaja dibuat umum agar tidak mengungkap apakah username terdaftar. | “Username atau kata sandi salah.” | UC-01; FR-SYS-01; NFR-SEC-01 |
| VAL-007 | Verifikasi MFA / Kode OTP (Online) atau PIN Sandi (Offline) | Pada akun dengan mfa_enabled = true: mode online memvalidasi kode Email OTP (valid, belum kedaluwarsa, anti-replay); mode offline memvalidasi kecocokan PIN sandi 6 digit (pin_hash). MFA tidak boleh di-bypass setelah aktif. | “Kode OTP tidak valid, sudah kedaluwarsa, atau sudah digunakan.” / “PIN sandi tidak valid. Silakan coba kembali.” | UC-01; FR-SYS-02; NFR-SEC-04 |
| VAL-007b | Onboarding Login Pertama / PIN Sandi Awal | Pada login pertama kali (mfa_enabled = false), pengguna wajib membuat PIN sandi tepat 6 digit angka dan konfirmasi PIN harus sama sebelum masuk dashboard; setelah tersimpan mfa_enabled otomatis true. | “PIN sandi wajib berupa 6 digit angka dan konfirmasi PIN harus sesuai.” | UC-01; FR-SYS-02; NFR-SEC-01 |
| VAL-007c | Form Login / OTP / PIN Sandi Offline (Brute-Force Lockout) | Kegagalan password, Email OTP, maupun PIN sandi 6 digit offline sama-sama menambah failed_login_count; bila mencapai batas gagal (mis. 5 kali), akun dikunci sementara via locked_until. | “Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.” | UC-01; FR-SYS-02; NFR-SEC-04 |
| VAL-008 | Verifikasi MFA / Recovery code | Recovery code hanya untuk Admin Master Data, sekali pakai dan disimpan hash; kode tidak valid atau terpakai ditolak. | “Recovery code tidak valid atau sudah digunakan.” | UC-01; FR-SYS-02 |
| VAL-009 | Session / Idle Lock dan batas sesi | Layar terkunci setelah tidak aktif tanpa memutus sesi; sesi berakhir setelah 24 jam dan pengguna diarahkan ke halaman login. | “Sesi berakhir. Silakan login kembali.” | UC-01; NFR-SEC-02 |
| **UC-02 Kelola Master User & Level** |  |  |  |  |
| VAL-010 | Form User & Level / Field wajib (nama, username, email, level, status) | Seluruh field wajib harus terisi. | “Field [nama field] wajib diisi.” | UC-02; FR-SYS-06\* |
| VAL-011 | Form User / Username | Username harus unik. | “Username sudah digunakan.” | UC-02; FR-SYS-06\* |
| VAL-012 | Form User / Level | Level yang dipilih harus terdaftar pada master level. | “Level tidak valid.” | UC-02; FR-SYS-06\* |
| VAL-013 | Form User / Kata sandi | Kata sandi harus memenuhi ketentuan dan disimpan dalam bentuk hash (bcrypt atau argon2id). Detail kebijakan kata sandi belum ditetapkan di BRD dan perlu disepakati tim. | “Kata sandi tidak memenuhi ketentuan.” | UC-02; NFR-SEC-01 |
| VAL-014 | Menu Master User & Level / Hak akses | Hanya Admin Master Data yang dapat mengakses dan mengubah. | “Anda tidak memiliki hak akses untuk aksi ini.” | UC-02; NFR-SEC-07 |
| **UC-03 Kelola Master Customer & Item FG** |  |  |  |  |
| VAL-015 | Form Customer / Item FG / Kode | Kode wajib diisi dan unik. | “Kode sudah digunakan atau belum diisi.” | UC-03; FR-D1-01; BR-01 |
| VAL-016 | Form Customer / Item FG / Nama | Nama wajib diisi. | “Nama wajib diisi.” | UC-03; FR-D1-01 |
| VAL-017 | Form Customer / Alamat pengiriman, Kontak | Alamat pengiriman dan kontak wajib diisi. | “Alamat pengiriman dan kontak wajib diisi.” | UC-03; FR-D1-01 |
| VAL-018 | Form Item FG / Margin Jual Standar (HPP + Margin) | Harus berupa angka lebih dari 0 dan ≥ Margin Minimum agar Harga Jual Normal (Estimasi HPP × (1 + Margin Standar)) berada di atas HPP dan Floor Price. | “Margin jual standar harus berupa angka lebih dari 0 dan tidak lebih kecil dari margin minimum.” | UC-03; NFR-SEC-05 |
| VAL-018b | Form Master Satuan, Konversi Satuan & Item / unit_id, conversion_factor | Kode satuan pada units unik (case-insensitive); satuan pada form item & konversi wajib dipilih dari Master Satuan aktif; kombinasi (item_id, unit_id) pada item_unit_conversions unik dan conversion_factor > 0. | “Satuan wajib dipilih dari daftar Master Satuan yang aktif.” / “Faktor konversi satuan jual harus lebih dari 0 dan kombinasi item-satuan tidak boleh duplikat.” | UC-03; FR-D1-01; BR-01 |
| VAL-019 | Menu Master Customer & Item FG / Hak akses | Akses tulis hanya untuk Admin Master Data. Data yang sudah dipakai transaksi dinonaktifkan, bukan dihapus. | “Anda tidak memiliki hak akses untuk aksi ini.” | UC-03; BR-01 |
| **UC-04 Kelola Master Warehouse & Location** |  |  |  |  |
| VAL-020 | Form Warehouse / Location / Kode | Kode gudang atau lokasi harus unik. | “Kode gudang atau lokasi sudah digunakan.” | UC-04; FR-D2-01; BR-01 |
| VAL-021 | Form Location / Gudang induk | Gudang induk wajib dipilih untuk setiap lokasi. | “Gudang induk wajib dipilih untuk lokasi.” | UC-04; FR-D2-01 |
| VAL-022 | Form Location / Status aktif | Lokasi yang masih memiliki saldo stok tidak dapat dinonaktifkan. | “Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.” | UC-04; BR-05 |
| VAL-023 | Menu Master Warehouse & Location / Hak akses | Akses tulis hanya untuk Admin Master Data; staf gudang hanya membaca. | “Anda tidak memiliki hak akses untuk aksi ini.” | UC-04; FR-D2-01 |
| **UC-05 Kelola Skema Diskon & Harga Reject** |  |  |  |  |
| VAL-024 | Form Skema Diskon / Rentang tier (discount_schemes.tiers jsonb) | Daftar tier disimpan pada kolom jsonb tiers dalam satu tabel discount_schemes (minimal 1 tier), dievaluasi terhadap kuantitas satuan dasar (PCS), dan rentang tier tidak boleh tumpang tindih. | “Rentang tier tidak boleh tumpang tindih.” | UC-05; FR-D1-02; BR-15a |
| VAL-025 | Form Skema Diskon / Persentase diskon (discount_schemes.tiers) | Nilai harus berada pada rentang 0 sampai 100. | “Persentase diskon harus antara 0 dan 100.” | UC-05; FR-D1-02 |
| VAL-026 | Form Skema Diskon / Margin Minimum | Harus berupa angka dan tidak boleh negatif. | “Margin minimum harus berupa angka dan tidak boleh negatif.” | UC-05; FR-D1-02; BR-16 |
| VAL-027 | Form Skema Diskon / Rentang tier | Rentang tier tidak boleh tumpang tindih. | “Rentang tier tidak boleh tumpang tindih.” | UC-05; FR-D1-02; BR-16 |
| VAL-028 | Form Harga Khusus Reject / Harga | Harga harus lebih dari 0 dan terpisah dari harga jual reguler FG. | “Harga khusus Reject harus lebih dari 0.” | UC-05; FR-D1-04; BR-15c |
| VAL-029 | Menu Skema Diskon & Harga Reject / Hak akses | Hanya peran berwenang yang dapat mengubah skema. | “Anda tidak memiliki hak akses untuk aksi ini.” | UC-05; NFR-SEC-07 |
| **UC-06 Kelola Master BOM & item JASA utilitas** |  |  |  |  |
| VAL-030 | Form Master BOM / Takaran per unit FG | Master BOM wajib mempunyai Level 1, Level 2, dan Level 3 dari PPIC Manager dan PPIC wajib menjadikan versi itu Default sebelum BOM dipakai PRO.<br>Bagian Perlengkapan QC di tiap tahap wajib memakai dasar per pemeriksaan atau per batch dengan takaran standar lebih dari nol dan cadangan qty tetap tidak negatif. | “Takaran harus berupa angka lebih dari 0.” | UC-06; FR-D3-01; BR-18a |
| VAL-031 | Form Master BOM / Komponen BOM (bom_items.item_id) | Mode Input Takaran adalah Per 1 PCS atau Per Batch. Mode Per Batch hanya untuk L1 sampai L3 dan batch_qty harus lebih dari 0. Qty Per Batch dibagi batch_qty, dibulatkan empat desimal, lalu disimpan sebagai qty_per_unit per 1 PCS.<br>Item Perlengkapan QC hanya boleh masuk bagian Perlengkapan QC tahap itu dan tidak boleh dobel dalam satu tahap. | “Mode input harus pcs atau batch dan batch_qty harus integer minimal 1.” | UC-06; FR-D3-01 |
| VAL-032 | Form Master BOM / Overhead Utilitas Otomatis (bom_levels.overhead_utility_rate) | qty_per_unit adalah takaran resep murni per 1 PCS dan harus lebih dari 0. Master BOM hanya L1 sampai L3 dengan item RM, JASA, dan Perlengkapan QC yang mempunyai harga standar aktif.<br>Komponen Perlengkapan QC wajib mempunyai harga standar aktif sebelum versi BOM layak diaktifkan PPIC. | “biaya utilitas JASA harus berupa angka dan tidak boleh negatif.” | UC-06; FR-D3-02; BR-18b |
| VAL-032b | Form Master BOM / Ketersediaan Harga Standar Komponen | reserve_pct bahan fisik bernilai 0 sampai 100. Item JASA selalu 0 persen. qty_reserve_per_unit sama dengan qty_per_unit dikali reserve_pct dibagi 100. | “Komponen BOM tidak aktif atau belum memiliki harga/tarif standar aktif.” | UC-06; FR-D3-01; FR-D3-02b\*; BR-18b |
| VAL-033 | Halaman Master BOM / Hak akses | PPIC menjadikan versi Master BOM yang dipakai melalui aksi Jadikan Default. Versi lama tidak diubah; perubahan resep dibuat sebagai versi baru. Production Staff dapat memilih versi BOM non-default saat membuat PRO baru, hanya untuk pesanan khusus, dengan alasan wajib yang tercatat. BOM tidak menunggu pemeriksaan QC, dan versi dengan item tanpa harga standar aktif tidak dapat dijadikan default. | “Anda tidak memiliki hak untuk mengubah BOM dan item JASA utilitas.” | UC-06; FR-D3-02; BR-18b |
| VAL-033a | Form Master BOM / Takaran bahan termasuk cadangan | Detail BOM menampilkan Plafon HPP per PCS termasuk cadangan dan HPP Resep Murni per PCS. Form tidak menyediakan input Tarif Overhead Utilitas Preset. | “Takaran bahan harus berupa angka lebih dari 0.” | UC-06; FR-D3-01; BR-18a |
| **UC-07 Kelola Sales Order (Reguler & Reject)** |  |  |  |  |
| VAL-034 | Form SO / Customer | Customer harus dipilih dari master customer. | “Customer tidak valid. Pilih customer dari daftar master.” | UC-07; FR-D1-05 |
| VAL-035 | Form SO / Detail item | SO harus memiliki minimal satu item. | “SO harus memiliki minimal satu item.” | UC-07; FR-D1-05 |
| VAL-036 | Form SO / Satuan Pesanan (unit_id) & Qty | Satuan pesanan wajib terdaftar aktif pada item_unit_conversions untuk item FG terkait dan qty_ordered > 0 (menghasilkan qty_ordered_base > 0). | “Satuan pesanan tidak terdaftar atau tidak aktif untuk item ini.” / “Qty harus berupa angka lebih dari 0.” | UC-07; FR-D1-05 |
| VAL-037 | Form SO / Harga Jual Normal (HPP + Margin) | Hasil kalkulasi otomatis (Estimasi HPP dasar API D3 × conversion_factor_snapshot) × (1 + Margin Jual Standar) harus > 0. | “Harga harus berupa angka lebih dari 0.” | UC-07; FR-D1-05 |
| VAL-038 | Validasi 3 Zona / Harga netto (Zona Peringatan) | Harga netto di bawah Floor Price: masuk approval Manager Sales. | “Harga netto di bawah batas margin minimum. SO menunggu keputusan Manager Sales.” | UC-07; FR-D1-07; BR-16 |
| VAL-039 | Validasi 3 Zona / Harga netto (Zona Bahaya) | non_profit_reason dan non_profit_notes wajib; approval Manajemen/Pimpinan (Direksi). | “Alasan dan catatan non-profit wajib diisi.” | UC-07; FR-D1-07; BR-16 |
| VAL-040 | Form Sales Order / Batas kredit efektif | Melebihi batas kredit efektif: SO tetap Draft menunggu pelunasan atau DP. | “SO melebihi batas kredit dan menunggu pelunasan atau DP.” | UC-07; FR-D1-07; BR-16 |
| VAL-041 | Form SO-REJ / Qty | Qty tidak boleh melebihi saldo WH-DEFECT yang tersedia (dicek melalui API D2). | “Qty melebihi saldo stok Reject yang tersedia.” | UC-07; FR-D1-08; BR-S07 |
| VAL-042 | Simpan SO / Pemanggilan API D3 atau D2 | Bila API estimasi HPP atau saldo stok gagal dipanggil, SO tidak tersimpan setengah jadi. | “Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.” | UC-07; NFR-REL-02 |
| **UC-08 Approval Sales Order & Zona Peringatan** |  |  |  |  |
| VAL-043 | Aksi Approve / Return / Hak akses | Persetujuan oleh Manager Sales, atau Manajemen/Pimpinan (Direksi) untuk zona Bahaya. | “Anda tidak memiliki hak akses untuk menyetujui SO.” | UC-08; FR-D1-09; BR-02 |
| VAL-044 | Form Return for Revision / Catatan revisi | Catatan revisi wajib diisi saat SO dikembalikan ke Draft. | “Catatan revisi wajib diisi.” | UC-08; FR-D1-09; BR-02 |
| VAL-045 | Aksi Approve / Return / Status SO | SO yang sudah diproses tidak dapat diubah. Tidak ada fitur Cancel; persetujuan ganda hanya diproses sekali. | “SO ini sudah diproses dan tidak dapat diubah.” | UC-08; BR-02 |
| VAL-046 | Rekalkulasi saat Approve / Harga netto | Bila rekalkulasi HPP mengubah zona menjadi BAHAYA (di bawah Estimasi HPP), jenjang approval dialihkan ke Manajemen/Pimpinan (Direksi) dan non_profit_reason serta non_profit_notes wajib diisi. | “Harga di bawah Estimasi HPP. Isi alasan dan catatan non-profit; SO memerlukan approval Manajemen/Pimpinan (Direksi).” | UC-08; FR-D1-07; BR-16 |
| **UC-09 Ajukan Retur Penjualan** |  |  |  |  |
| VAL-047 | Form Retur / DO acuan | Retur hanya dapat diajukan dari DO berstatus Diterima. | “Retur hanya dapat diajukan untuk DO berstatus Diterima.” | UC-09; FR-D1-11; BR-22a |
| VAL-048 | Form Retur / Batas retur | Pesanan item minimal 1.000 PCS; di atas 20% kumulatif wajib exception_notes; durasi hanya informasi. | “Catatan pengecualian wajib diisi.” | UC-09; FR-D1-11; BR-22a |
| VAL-049 | Form Retur / Item & Qty retur | Qty retur tidak boleh melebihi qty terkirim dikurangi retur sebelumnya pada item DO yang sama. | “Qty retur harus lebih dari 0 dan tidak melebihi kuantitas barang yang diterima pada DO.” | UC-09; FR-D1-11 |
| VAL-050 | Form Retur / Item retur | Minimal satu item yang terdapat pada DO berstatus Diterima harus dipilih; item di luar DO ditolak. | “Pilih minimal satu item retur yang sesuai dengan barang yang diterima pada DO.” | UC-09; FR-D1-11 |
| VAL-051 | Menu Retur / Hak akses | Pengajuan hanya oleh Sales Staff. | “Anda tidak memiliki hak akses untuk aksi ini.” | UC-09; NFR-SEC-07 |
| **UC-10 Approval Retur Verified Defect** |  |  |  |  |
| VAL-052 | Aksi ACC Retur / Hak akses | ACC hanya oleh Manager Sales. | “Anda tidak memiliki hak akses untuk menyetujui retur.” | UC-10; FR-D1-12; BR-22c |
| VAL-053 | Aksi ACC Retur / Status RET | RET harus berstatus Verified Defect. | “RET belum berstatus Verified Defect.” | UC-10; FR-D1-12; BR-22c |
| VAL-054 | Aksi ACC Retur / Status RET | RET yang sudah diproses tidak dapat diubah. | “RET ini sudah diproses dan tidak dapat diubah.” | UC-10; BR-22c |
| **UC-11 Kelola Production Order (PRO)** |  |  |  |  |
| VAL-055 | Form PRO / SO acuan | PRO memakai Master BOM default; versi non-default hanya untuk pesanan khusus dan wajib beralasan. Snapshot menyimpan qty_recipe, qty_reserve, dan qty_required. | “PRO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered.” | UC-11; FR-D3-03; BR-07 |
| VAL-056 | Form PRO / Item FG | Target PRO dalam PCS harus bilangan bulat dan lebih dari 0. Target L1 dan L2 dalam KG sama dengan qty target PRO dikali net_weight_grams dibagi 1000. | “Master BOM atau item JASA utilitas untuk item ini belum tersedia.” | UC-11; FR-D3-01; BR-18a |
| VAL-057 | Form PRO / Qty alokasi per SO | Total qty_allocated per SO harus sama dengan qty PRO. | “Total alokasi per SO harus sama dengan qty PRO.” | UC-11; FR-D3-03; BR-08 |
| VAL-058 | Form PRO konsolidasi / Item FG | Konsolidasi hanya untuk SO dengan item FG yang sama. | “Konsolidasi hanya dapat dilakukan untuk item FG yang sama.” | UC-11; FR-D3-03; BR-08 |
| VAL-059 | Form PRO / Qty | net_weight_grams FG harus lebih dari 0 bila diisi. Data lama dan fallback memakai 100,00 gram. Output L1 dan L2 dalam KG, sedangkan L3 dan PRO Result dalam PCS. | “Qty harus berupa angka lebih dari 0.” | UC-11; NFR-SEC-05 |
| VAL-059a | Form PRO / Hak akses | PRO hanya dapat dibuat dan diubah oleh Production Staff (CRU). PPIC Manager hanya melihat (R) dan ditolak bila mencoba membuat atau mengubah PRO. | “Anda tidak memiliki hak untuk membuat atau mengubah PRO.” | UC-11; NFR-SEC-07 |
| **UC-12 Rilis & Eksekusi Work Order (L1 sampai L3)** |  |  |  |  |
| VAL-060 | Aksi Rilis PRO / Release WO / Ketersediaan stok RM | Rilis SPBB Awal dilakukan sekaligus untuk L1, L2, dan L3. Stok WH-RM kurang tidak mengubah WO menjadi Pending Material.<br>Kebutuhan Perlengkapan QC ikut disiapkan pada rilis yang sama. | “Stok bahan baku kurang. WO tetap Released dan SPBB Awal berstatus Requested diterbitkan ke Gudang.” | UC-12; FR-D3-05; BR-18f |
| VAL-061 | Aksi Mulai Eksekusi WO (In Progress) / Prasyarat Tahap Sebelumnya, SPBB, & Kelulusan QC | Bila stok kurang, WO tetap Released dan SPBB Awal berstatus Requested tetap diterbitkan ke Gudang dengan tanda Stok Kurang atau Stok Kosong. | “WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC.” / “WO belum dapat dijalankan karena SPBB Awal untuk WO ini belum diposting Gudang.” | UC-12; UC-32; FR-D3-04; FR-D3-06; BR-18c |
| VAL-062 | Aksi Rilis PRO / Release WO / Status WO | Bila kebutuhan level sudah 100 persen tertutup WH-PROD, SPBB Awal level itu tidak diterbitkan. Bila SPBB Awal diterbitkan dan belum Posted, eksekusi WO ditahan. | “WO tidak dapat dirilis karena statusnya bukan Draft.” | UC-12; FR-D3-04 |
| VAL-063 | Form Eksekusi WO / qty_output | Output L1 dan L2 boleh desimal KG. Output L3 dan PRO Result wajib PCS bilangan bulat. | “Qty output harus berupa angka dan tidak boleh negatif.” | UC-12; FR-D3-07 |
| VAL-063b | Form Eksekusi WO / qty_leftover (Sisa Bahan WH-PROD) & Status Expired | Meter Akhir utilitas harus lebih besar atau sama dengan Meter Awal. Pemakaian sama dengan Meter Akhir dikurangi Meter Awal. | “Qty sisa bahan baku tidak boleh negatif dan tidak boleh melebihi total bahan yang diterima WO.” / “Sisa bahan baku tidak dapat diubah karena PRO Result dan snapshot HPP sudah dikunci.” / “Batch bahan sisa di Gudang Produksi sudah kedaluwarsa (Expired) dan tidak dapat digunakan.” | UC-12; UC-14; FR-D3-07; FR-D2-05 |
| VAL-063c | Form Perbaikan WO (Rework) / Catatan dan sisa bahan akhir | Meter awal tahap berikutnya disarankan dari meter akhir tahap sebelumnya dan tetap dapat dikoreksi sesuai pembacaan aktual. | “Catatan perbaikan wajib diisi untuk WO berstatus Rework.” / “Perbaikan hanya dapat dilakukan pada Work Order berstatus Rework.” | UC-12; UC-32; FR-D3-07; FR-D4-15\* |
| VAL-064 | Form Eksekusi WO / Waktu mulai dan selesai | Pemakaian bahan aktual dicatat terhadap snapshot qty_recipe, qty_reserve, dan qty_required. Cadangan terpakai masuk HPP. | “Waktu selesai tidak boleh lebih awal dari waktu mulai.” | UC-12; FR-D3-07 |
| **UC-13 Ajukan Request SPBB Lanjutan** |  |  |  |  |
| VAL-065 | Form Request SPBB Lanjutan / Acuan SPBB Awal | Rework memakai cadangan dan saldo WH-PROD terlebih dahulu. SPBB Lanjutan hanya bila keduanya habis. | “Request SPBB Lanjutan harus mengacu pada SPBB Awal yang valid.” | UC-13; BR-17 |
| VAL-066 | Form Request SPBB Lanjutan / Qty tambahan | SPBB Lanjutan wajib mempunyai alasan dan memicu notifikasi PPIC. | “Qty tambahan harus berupa angka lebih dari 0.” | UC-13; NFR-SEC-05 |
| VAL-067 | Form Request SPBB Lanjutan / WO | Sisa cadangan yang layak mengurangi HPP sebagai stok WH-PROD. Sisa tidak layak mengikuti disposisi QC.<br>Untuk Perlengkapan QC, SPBB Lanjutan juga boleh diajukan saat WO Completed menunggu inspeksi, khusus item Perlengkapan QC. | “Request hanya dapat diajukan untuk WO yang sedang berjalan atau berstatus Rework.” | UC-13; BR-18d |
| VAL-068 | Form Request SPBB Lanjutan / Item | Estimasi HPP membedakan Plafon HPP termasuk cadangan dan HPP Resep Murni.<br>Item Perlengkapan QC hanya dapat diajukan bila cadangan dan sisa alokasinya sudah habis. | “Item tidak terdaftar pada BOM level ini.” | UC-13; BR-18a |
| VAL-068a | Form Request SPBB Lanjutan / Alasan bahan habis | qty_required sama dengan qty_recipe ditambah qty_reserve pada snapshot WO.<br>Alasan wajib diisi dan PPIC menerima notifikasi tanpa persetujuan. | “Alasan kenapa cadangan Rework yang dialokasikan habis wajib diisi untuk SPBB Lanjutan.” / “cadangan Rework yang dialokasikan masih tersedia di Gudang Produksi, gunakan bahan itu dulu sebelum mengajukan SPBB Lanjutan.” | UC-13; FR-D3-07; BR-18d |
| **UC-14 Input PRO Result** |  |  |  |  |
| VAL-069 | Form PRO Result / Prasyarat | HPP aktual memakai pemakaian material dan meter utilitas aktual, bukan input Tarif Overhead Utilitas Preset. | “PRO Result belum dapat diinput. Seluruh WO (L1 sampai L3) harus Completed, Lulus QC, dan kebutuhan bahan terpenuhi.” | UC-14; FR-D3-10; BR-10 |
| VAL-070 | Form PRO Result / Qty hasil produksi | PRO Result wajib PCS bilangan bulat dan hanya sesudah semua WO Completed dan lulus QC. | “Qty hasil produksi harus berupa angka lebih dari 0.” | UC-14; FR-D3-10 |
| VAL-071 | Form PRO Result / Duplikasi | Satu PRO hanya memiliki satu PRO Result. | “PRO Result untuk PRO ini sudah dibuat.” | UC-14; BR-10 |
| VAL-072 | Simpan PRO Result / Kegagalan sistem | Penyimpanan dan pengiriman ke D4 berjalan dalam satu transaksi; bila gagal, seluruh perubahan dibatalkan. | “Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.” | UC-14; BR-10; NFR-INT-01 |
| **UC-15 Kelola Receiving RM (Batch/Lot & Expiry)** |  |  |  |  |
| VAL-077 | Form Receiving RM / Item | Item harus bahan baku fisik yang terdaftar aktif dengan item_type = RM (item bertipe JASA ditolak masuk gudang). | “Item bahan baku tidak ditemukan, tidak aktif, atau bertipe non-inventori (Jasa).” | UC-15; FR-D2-02 |
| VAL-078 | Form Receiving RM / Gudang tujuan | Gudang tujuan hanya WH-RM. | “Penerimaan bahan baku hanya diperbolehkan masuk ke gudang WH-RM.” | UC-15; FR-D2-02; BR-05 |
| VAL-079 | Form Receiving RM / Qty | Halaman proses SPBB menampilkan Stok Kurang atau Stok Kosong dan tombol + Terima / Restok RM menuju warehouse/receiving/create dengan item dan qty kebutuhan. | “Kuantitas penerimaan harus berupa angka lebih besar dari 0.” | UC-15; FR-D2-02 |
| VAL-080 | Form Receiving RM / expired_date | Wajib diisi dan harus lebih besar dari tanggal terima. Nomor Batch/Lot dibuat unik oleh sistem. | “Tanggal kedaluwarsa wajib diisi dan harus lebih besar dari tanggal terima.” | UC-15; FR-D2-02; BR-S03 |
| **UC-16 Kelola SPBB FEFO (Awal dan Lanjutan)** |  |  |  |  |
| VAL-081 | Form SPBB Awal / Status WO | SPBB Awal berstatus Requested hasil stok kurang tetap dapat diproses Gudang. Posting tetap mengikuti ketersediaan batch FEFO dan aturan Stock Ledger. | “SPBB Awal hanya dapat dibuat untuk Work Order berstatus Released.” | UC-16; FR-D2-06; BR-18d |
| VAL-082 | Form SPBB Awal / Duplikasi per level WO | Pengurangan saldo WH-PROD melalui PROD_CONSUME dicatat saat WO selesai dan lulus QC, termasuk bila SPBB Awal tidak diterbitkan karena WH-PROD cukup. | “SPBB untuk level Work Order ini sudah pernah diterbitkan.” | UC-16; FR-D2-06 |
| VAL-083 | Form SPBB Lanjutan / parent_spbb_id | Wajib terhubung ke dokumen SPBB Awal yang valid. | “SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid.” | UC-16; BR-17 |
| VAL-084 | Alokasi Batch/Lot / Status batch | Batch/Lot berstatus Expired diblokir dan tidak dapat dikeluarkan. | “Batch/Lot sudah kedaluwarsa (Expired) dan tidak dapat dikeluarkan.” | UC-16; FR-D2-05; BR-S02 |
| VAL-085 | Alokasi Batch/Lot / Qty keluar | Daftar SO terbuka untuk DO membawa stok WH-FG dan WH-DEFECT. Form DO menampilkan Stok Tersedia dan peringatan Stok Kurang bila qty kirim melebihi stok. | “Kuantitas keluar harus > 0 dan tidak boleh melebihi saldo Batch/Lot tersedia.” | UC-16; FR-D2-07; BR-S01 |
| **UC-17 Kelola IR Receipt & Return Receipt** |  |  |  |  |
| VAL-086 | Posting IR Receipt / Return Receipt / Duplikasi | Dokumen IR atau RET yang sudah diposting tidak dapat diposting ulang. | “Dokumen IR atau RET ini sudah pernah diposting sebelumnya.” | UC-17; FR-D2-13; BR-S09 |
| VAL-087 | Posting IR Receipt / expired_date FG | Wajib diisi dan harus lebih besar dari tanggal terima. | “Tanggal kedaluwarsa produk jadi wajib diisi dan harus lebih besar dari tanggal terima.” | UC-17; FR-D2-09 |
| VAL-088 | Return Receipt / Status RET | Hanya untuk RET berstatus Approved. | “Return Receipt hanya dapat diposting untuk dokumen RET berstatus Approved.” | UC-17; FR-D2-11; BR-22c |
| VAL-089 | Return Receipt / qty_received | Harus sesuai fisik barang yang diterima kembali di gudang (0 &lt; qty_received ≤ qty_return). | “Kuantitas diterima harus > 0 dan tidak boleh melebihi qty_return.” | UC-17; FR-D2-11; BR-22c |
| VAL-089b | Return Receipt / expired_date & source_batch_id | expired_date wajib diisi (diambil dari batch asal pengiriman DO pada do_dispatch_allocations atau kemasan fisik retur) agar pencatatan batch baru pada tabel batches valid. | “Tanggal kedaluwarsa barang retur wajib diisi sesuai batch asal atau kemasan fisik.” | UC-17; FR-D2-11; BR-22c |
| VAL-090 | Return Receipt / Gudang tujuan | Barang retur defect selalu masuk WH-DEFECT dan dilarang masuk WH-FG. | “Barang retur defect wajib masuk ke gudang WH-DEFECT dan dilarang masuk WH-FG.” | UC-17; FR-D2-11; BR-22c |
| **UC-18 Monitor Umur Stok & Kartu Stok (Ledger)** |  |  |  |  |
| VAL-091 | Filter Kartu Stok / Rentang tanggal | Tanggal awal tidak boleh lebih besar dari tanggal akhir. | “Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.” | UC-18; FR-D2-04 |
| VAL-092 | Halaman Stok / Hak akses | Hanya peran berwenang yang dapat melihat informasi stok. | “Anda tidak memiliki hak akses untuk melihat informasi stok ini.” | UC-18; NFR-SEC-07 |
| **UC-19 Barang Keluar DO** |  |  |  |  |
| VAL-093 | Posting Barang Keluar / Status DO | DO yang sudah berstatus Kirim atau Diterima tidak dapat diposting ulang. | “Dokumen DO sudah berstatus Kirim/Diterima dan tidak dapat diposting ulang.” | UC-19; FR-D2-12; BR-S08 |
| VAL-094 | Posting Barang Keluar / Qty keluar | Qty keluar tidak boleh melebihi saldo tersedia pada gudang sumber. | “Kuantitas keluar melebihi saldo tersedia pada gudang sumber.” | UC-19; FR-D2-12; BR-S07 |
| VAL-095 | Posting Barang Keluar / so_id | Stok WH-FG terkunci per so_id dan tidak boleh dipakai untuk DO milik SO lain. | “Stok WH-FG terkunci untuk SO lain dan tidak dapat digunakan untuk DO ini.” | UC-19; FR-D2-10 |
| VAL-095b | Posting Barang Keluar DO / Alokasi Picking Batch & Rak | Setiap baris item DO wajib memiliki alokasi picking lokasi rak & batch pada do_dispatch_allocations dengan total SUM(qty_picked) = delivery_order_items.qty_delivered_base (satuan dasar PCS) serta qty_picked &lt;= stock_balances.qty_on_hand (row-locked). | “Total kuantitas alokasi batch dan lokasi rak harus sama dengan kuantitas Delivery Order dan tidak melebihi saldo rak terkait.” | UC-19; FR-D2-12; NFR-INT-01 |
| **UC-20 Lihat Antrean WO Menunggu Pemeriksaan QC** |  |  |  |  |
| VAL-096 | Pemeriksaan QC WO / Status WO | WO harus Completed sebelum diperiksa QC.<br>Qty terpakai nyata Perlengkapan QC wajib diisi QC Inspector pada inspeksi yang sama, termasuk 0 bila tidak terpakai. | “Pemeriksaan QC hanya dapat dilakukan sesudah WO selesai dikerjakan.” | UC-20; FR-D4-12\* |
| VAL-097 | Pemeriksaan QC WO / Hasil | Hasil pemeriksaan hanya LULUS atau TIDAK_LULUS untuk seluruh batch tahap itu. Production Staff tidak dapat mengisi inspeksi QC.<br>Production dan PPIC tidak dapat mengisi qty terpakai nyata Perlengkapan QC. Harga dan HPP tidak boleh dikirim pada payload inspeksi. | “Hasil pemeriksaan QC harus lulus atau tidak lulus untuk seluruh batch tahap ini.” | UC-20; FR-D4-12\* |
| VAL-098 | Pemeriksaan QC WO / Rework | PPIC memilih versi resep yang dipakai melalui aksi Jadikan Default tanpa menunggu QC (untuk pesanan khusus, Production Staff dapat memilih versi non-default saat membuat PRO baru, dengan alasan wajib); versi dengan item tanpa harga standar aktif tidak dapat dijadikan default.<br>Pemeriksaan ulang memakai cadangan Perlengkapan QC yang ada. Bila cadangan dan sisa alokasi habis, SPBB Lanjutan harus diposting Gudang dulu sebelum qty terpakai dicatat. | “WO yang tidak lulus harus dikerjakan ulang memakai cadangan WH-PROD lalu diperiksa ulang.” | UC-20; FR-D4-12\* |
| **UC-21 Kelola Inspection Report (Parameter Mutu Dinamis)** |  |  |  |  |
| VAL-099 | Form IR / PRO Result | Satu PRO Result hanya memiliki satu IR aktif. | “PRO Result ini sudah memiliki Inspection Report aktif.” | UC-21; FR-D4-01; BR-S05 |
| VAL-100 | Form IR / Qty Accepted, Hold, Rejected | Total Accepted + Hold + Rejected harus sama dengan qty PRO Result. | “Jumlah Accepted + Hold + Rejected harus sama dengan Qty PRO Result.” | UC-21; FR-D4-02; BR-12 |
| VAL-101 | Form IR / Parameter mutu | Qty hanya dapat Accepted bila seluruh parameter mutu wajib yang aktif di qc_parameters (FINAL_IR) lulus. | “Qty tidak dapat dinyatakan Accepted karena ada parameter mutu wajib yang tidak lulus.” | UC-21; FR-D4-01; BR-S05 |
| VAL-102 | Form IR / Qty Accepted, Hold, Rejected | Nilai tidak boleh negatif. | “Nilai Accepted, Hold, dan Rejected tidak boleh bernilai negatif.” | UC-21; FR-D4-02 |
| VAL-102b | Form IR / Catatan Alasan Hold (hold_notes) | Apabila qty_hold > 0, kolom hold_notes wajib diisi untuk menjelaskan alasan spesifik barang dimasukkan ke karantina Hold (CHECK qty_hold = 0 OR hold_notes IS NOT NULL). | “Catatan alasan barang Hold wajib diisi apabila kuantitas Hold lebih dari 0.” | UC-21; FR-D4-02; BR-12 |
| **UC-22 Selesaikan Hold & Disposisi Reject** |  |  |  |  |
| VAL-103 | Form Release/Confirm Hold / Qty | Harus > 0 dan tidak melebihi sisa qty Hold. | “Kuantitas Release/Confirm harus > 0 dan tidak boleh melebihi sisa qty Hold.” | UC-22; FR-D4-04; BR-S06 |
| VAL-104 | Form Disposisi Reject / Disposisi | Disposisi tindak lanjut barang Rejected wajib dipilih (mis. Dijual Kembali). | “Disposisi tindak lanjut barang Rejected wajib dipilih.” | UC-22; FR-D4-05; BR-S06 |
| VAL-105 | Form Release/Confirm Hold / Status Hold | Hold yang sudah diselesaikan tidak dapat diproses ulang. | “Status Hold pada dokumen IR ini sudah diselesaikan sebelumnya.” | UC-22; FR-D4-04 |
| **UC-23 Verifikasi IR Retur & Buat IR Retur** |  |  |  |  |
| VAL-106 | Verifikasi Retur / Status RET | Verifikasi hanya untuk RET berstatus Pending QC. | “Verifikasi hanya dapat dilakukan pada dokumen RET berstatus Pending QC.” | UC-23; FR-D4-09; BR-22b |
| VAL-107 | Verifikasi Retur dan IR Retur / Hasil pemeriksaan, klasifikasi kerusakan | Hasil pemeriksaan atau klasifikasi kerusakan wajib diisi. | “Hasil pemeriksaan atau klasifikasi kerusakan wajib diisi.” | UC-23; FR-D4-09; FR-D4-10 |
| VAL-108 | Form IR Retur / Return Receipt | IR Retur hanya dapat dibuat setelah Return Receipt diposting ke WH-DEFECT. | “IR Retur baru dapat dibuat setelah Return Receipt diposting ke WH-DEFECT.” | UC-23; FR-D4-10; BR-22c |
| **UC-24 Kelola Delivery Order (Reguler, REJ, Pengganti)** |  |  |  |  |
| VAL-109 | Form DO Reguler / Pengganti / Qty DO | Laporan penjualan reports/sales dan laporan pemenuhan reports/so-status hanya untuk sales, manager_sales, manajemen, dan admin_master. | “Qty DO harus > 0 dan tidak boleh melebihi MIN(Sisa Qty SO, Saldo WH-FG milik SO).” | UC-24; FR-D4-06; BR-S07 |
| VAL-110 | Form DO-REJ / Qty DO-REJ | Filter laporan mencakup periode, pelanggan, item, dan tipe SO. Laporan pemenuhan juga memakai filter status SO dan menampilkan qty dalam satuan pesanan serta PCS dasar. | “Qty DO-REJ harus > 0 dan tidak boleh melebihi MIN(Sisa Qty SO-REJ, Saldo WH-DEFECT Tersedia).” | UC-24; FR-D4-07; BR-S07 |
| VAL-111 | Form DO / Status SO | Laporan penjualan mengambil SO Approved, Partially Delivered, dan Fully Delivered. PR #55 tidak menambah export baru. | “DO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered.” | UC-24; FR-D4-06 |
| VAL-112 | Form DO Pengganti / return_id | Wajib mengacu pada dokumen Retur yang valid (tanpa tagihan baru). | “DO Pengganti wajib mengacu pada dokumen Retur (return_id) yang valid.” | UC-24; FR-D4-11; BR-22d |
| **UC-25 Konfirmasi DO Diterima (received_at)** |  |  |  |  |
| VAL-113 | Aksi Konfirmasi Diterima / Status DO | Hanya DO berstatus Kirim yang dapat dikonfirmasi. | “Konfirmasi Diterima hanya dapat dilakukan pada DO yang berstatus Kirim.” | UC-25; FR-D4-08; BR-S08 |
| VAL-114 | Aksi Konfirmasi Diterima / Duplikasi | DO yang sudah Diterima tidak dapat dikonfirmasi ulang (received_at tidak berubah). | “Dokumen DO ini sudah berstatus Diterima sebelumnya.” | UC-25; FR-D4-08; BR-22a |
| **UC-26 Lihat Laporan Penjualan & Laba Rugi** |  |  |  |  |
| VAL-115 | Laporan Laba Rugi / Hak akses | Daftar retur siap produksi menerima Approved dan Replacement In Progress selama sisa qty belum dialokasikan ke PRO. | “Anda tidak memiliki hak akses untuk melihat Laporan Laba Rugi.” | UC-26; BR-S11 |
| VAL-116 | Filter Laporan / Periode tanggal | Validasi backend PRO Tambahan memakai aturan status dan sisa retur yang sama dengan daftar siap produksi. | “Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.” | UC-26; FR-D1-13 |
| VAL-117 | Laporan Laba Rugi / API Rekap HPP D3 | Bila API Rekap HPP gagal, sistem tidak menampilkan angka laba rugi yang tidak lengkap. | “Gagal memuat data Rekap HPP dari modul Produksi. Silakan coba kembali.” | UC-26; FR-D1-13; BR-S11 |
| **UC-27 Lihat Laporan Produksi & HPP** |  |  |  |  |
| VAL-118 | Filter Laporan / Rentang tanggal | Tanggal awal tidak boleh lebih besar dari tanggal akhir. | “Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.” | UC-27; FR-D3-11 |
| VAL-119 | Laporan Produksi & HPP / Hak akses | Hanya peran berwenang yang dapat melihat laporan. | “Anda tidak memiliki hak akses untuk melihat Laporan Produksi dan HPP.” | UC-27; NFR-SEC-07 |
| **UC-28 Lihat Master Log Activity** |  |  |  |  |
| VAL-120 | Filter Log / Rentang tanggal | Tanggal mulai tidak boleh lebih besar dari tanggal selesai. | “Tanggal mulai tidak boleh lebih besar dari tanggal selesai.” | UC-28; FR-SYS-03 |
| VAL-121 | Log Viewer / Hak akses | Hanya Admin Master Data, Manajemen/Pimpinan, Manager Sales (dan Pembimbing/Auditor) yang dapat melihat log. | “Anda tidak memiliki hak akses untuk melihat Master Log Activity.” | UC-28; FR-SYS-03 |
| VAL-122 | Master Log Activity / Ubah atau hapus | Log bersifat append-only; operasi ubah atau hapus ditolak. | “Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.” | UC-28; NFR-INT-04; BR-S10 |
| **UC-29 Export Laporan, Master Data & Dokumen (Excel/PDF)** |  |  |  |  |
| VAL-123 | Aksi Export / Hak akses jenis data | Server memeriksa izin peran atas jenis laporan/master/dokumen sesuai Tabel 2.4 (mis. Sales Staff dilarang ekspor Laporan Laba Rugi). | “Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini.” | UC-29; FR-SYS-07\*; NFR-SEC-07 |
| VAL-124 | Aksi Export / Format (Excel / PDF) | Setiap laporan mendukung format PDF dan Excel; format untuk dokumen operasional dan master data harus sesuai matriks peran pada Tabel 2.4 (mis. Logistics Staff hanya PDF DO; Admin Master Data hanya Excel). | “Format ekspor [format] tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda.” | UC-29; FR-SYS-07\*; BR-S13\* |
| VAL-125 | Filter Export / Periode tanggal | Tanggal awal tidak boleh lebih besar dari tanggal akhir. | “Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.” | UC-29; FR-SYS-07\* |
| VAL-126 | Aksi Export / Ketersediaan data | Dataset hasil filter tidak boleh kosong dan dokumen operasional (SPBB/IR/DO) harus ditemukan. | “Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.” | UC-29; FR-SYS-07\* |
| VAL-127 | Aksi Export / Batas maksimum baris | Jumlah baris tidak melebihi batas aman (maks. 10.000 baris untuk Excel; maks. 1.000 baris untuk tabel PDF). | “Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.” | UC-29; NFR-PER-02\* |
| VAL-128 | Export Lintas Domain / Ketergantungan API | Bila API lintas domain (mis. API Rekap HPP D3 untuk Laporan Laba Rugi) gagal, ekspor dibatalkan agar angka tidak timpang. | “Gagal memuat data lintas domain yang diperlukan untuk ekspor. Silakan coba kembali.” | UC-29; FR-D1-15\*; NFR-REL-02 |
| VAL-129 | Generator Berkas / Render & Sanitasi | Sanitasi Excel Formula Injection dan eksklusi kolom rahasia berjalan otomatis; bila proses render PDF/Excel gagal di server, pesan error aman ditampilkan tanpa stack trace. | “Gagal membuat berkas ekspor. Silakan coba kembali.” | UC-29; NFR-SEC-09\*; NFR-REL-01 |
| UC-30 Kelola Master Harga Standar Item (RM, Jasa, dan Perlengkapan QC) |  |  |  |  |
| VAL-130 | Form Master Harga Standar Item / Pilihan Item (item_standard_costs.item_id) | Kontrak Master BOM membawa qty_input_mode, batch_qty, reserve_pct, status, net_weight_grams, qty_reserve_per_unit, qty_recipe, qty_reserve, qty_required, estimated_hpp_per_unit, dan estimated_hpp_recipe_per_unit. | “Item bahan baku (RM) atau jasa/utilitas (JASA) tidak ditemukan atau tidak aktif.” | UC-30; FR-D3-02; BR-01 |
| VAL-131 | Form Master Harga Standar Item / Nilai Harga & Tarif (standard_cost) | Nilai standard_cost per 1 satuan dasar item harus numerik dan tidak boleh negatif (>= 0). | “Harga atau tarif standar harus berupa angka dan tidak boleh negatif.” | UC-30; FR-D3-02; BR-01 |
| VAL-132 | Form Master Harga Standar Item / Keunikan Tarif Aktif | Hanya diperbolehkan 1 harga/tarif standar aktif per item pada item_standard_costs (tarif lama otomatis dinonaktifkan saat tarif baru diaktifkan). | “Konfigurasi harga standar aktif untuk item ini gagal diperbarui.” | UC-30; FR-D3-02; BR-18b |
| VAL-133 | Menu Master Harga Standar Item / Hak akses | Hanya PPIC Manager (CRU) yang dapat menambah/mengubah; Admin Master Data dan Production Staff tidak memiliki akses. | “Anda tidak memiliki hak untuk mengubah Master Harga Standar Item.” | UC-30; FR-D3-02; BR-01; NFR-SEC-07 |
| UC-31 Kelola Master Parameter QC |  |  |  |  |
| VAL-134 | Form Master Parameter QC / Kode, Tahap & Batas Numerik (qc_parameters) | Kode wajib unik (case-insensitive); inspection_stage valid (WO_L1, WO_L2, WO_L3, pemeriksaan QC, FINAL_IR); tipe NUMERIC_MIN wajib min_value, NUMERIC_MAX wajib max_value, dan NUMERIC_RANGE wajib min_value &lt;= max_value. | “Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.” | UC-31; FR-D4-14\*; BR-01 |
| VAL-135 | Menu Master Parameter QC / Hak akses & Nonaktif | Hanya Admin Master Data (CRUD) dan QC Inspector (CRU) yang dapat menambah/mengubah; parameter yang sudah dipakai inspeksi dinonaktifkan, bukan dihapus. | “Anda tidak memiliki hak akses untuk mengubah Master Parameter QC.” | UC-31; FR-D4-14\*; NFR-SEC-07 |
| UC-32 Inspeksi QC In-Process per Lini WO (L1, L2, L3) |  |  |  |  |
| VAL-136 | Form Inspeksi QC Lini WO / Status WO & Duplikasi Lulus | Field PCS dan satuan hitung diskret dikunci bilangan bulat di UI dan backend. Input desimal standar memakai langkah 0,01.<br>Qty terpakai Perlengkapan QC tidak boleh negatif, tidak boleh dobel, dan tidak boleh melebihi sisa alokasi. Satuan hitung diskret wajib bilangan bulat. | “Inspeksi QC lini hanya dapat dilakukan pada Work Order berstatus Completed yang belum Lulus QC.” | UC-32; FR-D4-15\* |
| VAL-137 | Form Inspeksi QC Lini WO / Kelengkapan Parameter Wajib & Otomatisasi Gagal | Sesudah verifikasi dan inspeksi retur, UI kembali ke tab daftar. | “Seluruh parameter wajib harus diisi, dan catatan temuan wajib diisi apabila terdapat parameter yang tidak lulus.” | UC-32; FR-D4-15\* |

## 7. Pemetaan Requirement

### 7.1 Functional Requirement → Use Case → Fitur → Test Case

| **FR** | **Use Case** | **Fitur / Halaman** | **Test Case** | **AC** |
| --- | --- | --- | --- | --- |
| **FR-SYS-01** | UC-01 | Halaman Login; pembatasan menu dan aksi berdasarkan peran (RBAC) | TC-SYS-01-1<br>TC-SYS-01-2 | AC-SYS-03 |
| **FR-SYS-02** | UC-01 | Halaman Setup PIN Awal (Login Pertama), Verifikasi Email OTP (Online) / PIN Sandi (Offline), TOTP, dan Recovery Code (Admin) | TC-SYS-02-1TC-SYS-02-2TC-SYS-02-3TC-SYS-02-4TC-SYS-02-5TC-SYS-02-6TC-SYS-02-7 | AC-SYS-03 |
| **FR-SYS-03** | UC-28 | Layanan Master Log Activity; Log Viewer | TC-SYS-03-1<br>TC-SYS-03-2<br>TC-SYS-03-3 | AC-D1-11 |
| **FR-SYS-04** | Lintas UC | Service Contract internal antar-domain (1 DB Transaction) & REST API v1 | TC-SYS-04-1<br>TC-SYS-04-2 | AC-SYS-01 |
| **FR-SYS-05** | UC-07, UC-09, UC-11, UC-15, UC-16, UC-17, UC-21, UC-23, UC-24, UC-32 | Penomoran dokumen otomatis (SO, SO-REJ, RET, RR, PRO, WO, SPBB, QCI, IR, IRR, DO, DO-REJ, RCV) | TC-SYS-05-1<br>TC-SYS-05-2 | — |
| **FR-SYS-06\*** | UC-02 | Halaman Master User & Level | TC-SYS-06-1<br>TC-SYS-06-2<br>TC-SYS-06-3<br>TC-SYS-06-4 | — |
| **FR-D1-01** | UC-03 | Master Satuan (units); Konversi Satuan Jual (item_unit_conversions); Master Customer; Master Item Terpadu (FG/RM/JASA/QC) | TC-D1-01-1<br>TC-D1-01-2<br>TC-D1-01-3<br>TC-D1-01-4<br>TC-D1-01-5<br>TC-D1-01-6 | — |
| **FR-D1-02** | UC-05 | Skema Diskon Bertingkat (1 tabel discount_schemes + tiers jsonb) | TC-D1-02-1<br>TC-D1-02-2<br>TC-D1-02-3<br>TC-D1-02-4 | AC-D1-02, AC-D1-03 |
| **FR-D1-04** | UC-05 | Skema Diskon & Harga Reject (bagian Harga Khusus Reject) | TC-D1-04-1<br>TC-D1-04-2 | — |
| **FR-D1-05** | UC-07 | Form Sales Order (Reguler) | TC-D1-05-1<br>TC-D1-05-2 | AC-D1-01 |
| **FR-D1-06** | UC-07 | Form Sales Order (kalkulasi harga multi-satuan & diskon berbasis satuan dasar) | TC-D1-06-1<br>TC-D1-06-2 | AC-D1-02 |
| **FR-D1-07** | UC-07, UC-08 | Form Sales Order (Validasi 3 Zona); Antrean Approval SO | TC-D1-07-1<br>TC-D1-07-2<br>TC-D1-07-3<br>TC-D1-07-4<br>TC-D1-07-5 | AC-D1-03, AC-D1-04 |
| **FR-SYS-09** | UC-01 | Pengaturan Akun & TOTP | TC-SYS-09-1 | AC-SYS-07 |
| **FR-SYS-10** | UC-01 | Halaman Login (Remember-Me) & Lupa/Atur Ulang Kata Sandi | TC-SYS-10-1 | - |
| **FR-SYS-11** | UC-01 | Manajemen Sesi & Idle Lock Screen | TC-SYS-11-1 | AC-SYS-07 |
| **FR-SYS-12** | UC-02 | Master Role & Matriks Hak Akses | TC-SYS-12-1 | - |
| **FR-SYS-13** | Lintas UC | Pengaturan Akun (Tema & Bahasa) | TC-SYS-13-1 | - |
| **FR-SYS-14** | Lintas UC | Notifikasi Pop-up & Badge Sidebar | TC-SYS-14-1 | - |
| **FR-SYS-15** | UC-29 | Verifikasi Dokumen & Halaman Scan QR | TC-SYS-15-1 | AC-SYS-08 |
| **FR-D1-16** | UC-03 | Master Customer (Kredit) | TC-D1-16-1 | AC-D1-13 |
| **FR-D1-17** | UC-07 | Form Pembayaran DP & Pelunasan DO | TC-D1-17-1 | AC-D1-13, AC-D1-14 |
| **FR-D1-18** | UC-08 | Form Sales Order & Antrean Approval SO | TC-D1-18-1 | AC-D1-03 |
| **FR-D3-14** | UC-12 | Eksekusi WO & Laporan Selisih Produksi | TC-D3-14-1 | - |
| **FR-D3-15** | UC-27 | Laporan Produksi & HPP (Akses PPIC) | TC-D3-15-1 | - |
| **FR-D1-08** | UC-07 | Form Sales Order Reject (SO-REJ) | TC-D1-08-1<br>TC-D1-08-2 | AC-D1-06, AC-D1-07 |
| **FR-D1-09** | UC-08 | Antrean Approval SO | TC-D1-09-1<br>TC-D1-09-2<br>TC-D1-09-3<br>TC-D1-09-4<br>TC-D1-09-5 | AC-D1-04, AC-D1-05, AC-D1-12 |
| **FR-D1-10** | UC-07, UC-26 | Detail SO (pemenuhan); Laporan Status & Pemenuhan SO | TC-D1-10-1<br>TC-D1-10-2 | AC-D1-06, AC-D1-07 |
| **FR-D1-11** | UC-09 | Form Pengajuan Retur | TC-D1-11-1<br>TC-D1-11-2<br>TC-D1-11-3<br>TC-D1-11-4 | AC-D1-08, AC-D1-09 |
| **FR-D1-12** | UC-10, UC-23 | Antrean Approval Retur; Status RET | TC-D1-12-1<br>TC-D1-12-2<br>TC-D1-12-3<br>TC-D1-12-4 | AC-D1-09 |
| **FR-D1-13** | UC-26 | Laporan Penjualan; Laporan Laba Rugi | TC-D1-13-1<br>TC-D1-13-2<br>TC-D1-13-3 | — |
| **FR-D1-14** | Lintas UC | Endpoint API SO (baca SO dan pembaruan progres kirim) | TC-D1-14-1<br>TC-D1-14-2 | AC-SYS-01 |
| **FR-D2-01** | UC-04 | Master Warehouse & Location | TC-D2-01-1<br>TC-D2-01-2<br>TC-D2-01-3<br>TC-D2-01-4 | — |
| **FR-D2-02** | UC-15 | Form Receiving RM | TC-D2-02-1<br>TC-D2-02-2 | AC-D2-01 |
| **FR-D2-03** | UC-18 | Stock Ledger (append-only) & Stock Balances (row-lock) | TC-D2-03-1<br>TC-D2-03-2 | — |
| **FR-D2-04** | UC-18 | Kartu Stok dan Saldo | TC-D2-04-1<br>TC-D2-04-2 | — |
| **FR-D2-05** | UC-18 | Dashboard Gudang (D2) & Halaman Produksi (D3); Monitor Umur Stok (WH-RM & WH-PROD) | TC-D2-05-1TC-D2-05-2TC-D2-05-3 | — |
| **FR-D2-06** | UC-16 | Form SPBB (Awal) | TC-D2-06-1TC-D2-06-2TC-D2-06-3 | — |
| **FR-D2-07** | UC-16 | Form SPBB (alokasi Batch/Lot FEFO) | TC-D2-07-1<br>TC-D2-07-2<br>TC-D2-07-3 | — |
| **FR-D2-08** | UC-12 | API ketersediaan stok RM aktif | TC-D2-08-1<br>TC-D2-08-2 | AC-D3-05 |
| **FR-D2-09** | UC-17 | IR Receipt | TC-D2-09-1<br>TC-D2-09-2 | — |
| **FR-D2-10** | UC-17 | IR Receipt | TC-D2-10-1TC-D2-10-2 | — |
| **FR-D2-11** | UC-17 | Form Return Receipt | TC-D2-11-1TC-D2-11-2TC-D2-11-3TC-D2-11-4 | — |
| **FR-D2-12** | UC-19 | Barang Keluar DO & Alokasi Picking Batch/Rak (do_dispatch_allocations) | TC-D2-12-1TC-D2-12-2TC-D2-12-3TC-D2-12-4 | — |
| **FR-D2-13** | UC-15, UC-16, UC-17, UC-19 | Seluruh posting gudang (Receiving, SPBB, IR Receipt, RR, DO) | TC-D2-13-1TC-D2-13-2TC-D2-13-3TC-D2-13-4 | AC-D2-02, AC-D2-03 |
| **FR-D3-01** | UC-06 | Master BOM (bom_items RM & JASA per level WO) | TC-D3-01-1<br>TC-D3-01-2<br>TC-D3-01-3 | AC-D3-01 |
| **FR-D3-02** | UC-30 | Master Harga Standar Item RM & JASA (item_standard_costs) | TC-D3-02-1TC-D3-02-2TC-D3-02-3TC-D3-02-4 | AC-D3-08 |
| FR-D3-02b\* | UC-06 | Master BOM (Overhead Utilitas JASA Otomatis pada bom_levels) | TC-D3-02-1TC-D3-02-5 | AC-D3-07, AC-D3-08 |
| **FR-D3-03** | UC-11 | Form Production Order (PRO) | TC-D3-03-1<br>TC-D3-03-2<br>TC-D3-03-3<br>TC-D3-03-4<br>TC-D3-03-5 | AC-D3-02, AC-D3-03 |
| **FR-D3-04** | UC-11, UC-12 | Pemecahan PRO menjadi WO; Daftar WO | TC-D3-04-1<br>TC-D3-04-2 | AC-D3-05 |
| **FR-D3-05** | UC-12 | Rilis PRO / Release WO (awal) | TC-D3-05-1<br>TC-D3-05-2 | AC-D3-05 |
| **FR-D3-06** | UC-12, UC-16 | Rilis WO Awal (antrean SPBB per WO) & Gatekeeper Eksekusi | TC-D3-06-1<br>TC-D3-06-2<br>TC-D3-06-3 | AC-D3-05 |
| **FR-D3-07** | UC-12 | Eksekusi WO & Pencatatan Sisa Bahan Baku WH-PROD | TC-D3-07-1TC-D3-07-2TC-D3-07-3TC-D3-07-4 | AC-D3-05 |
| **FR-D3-08** | UC-14, UC-27 | Input PRO Result (rekap HPP); Laporan Produksi & HPP | TC-D3-08-1TC-D3-08-2TC-D3-08-3 | AC-D3-04, AC-D3-06 |
| **FR-D3-09** | UC-11, UC-14 | Snapshot BOM RM & JASA (wo_bom_snapshots) dan HPP pada PRO/WO | TC-D3-09-1<br>TC-D3-09-2 | AC-D3-07 |
| **FR-D3-10** | UC-14 | Input PRO Result | TC-D3-10-1<br>TC-D3-10-2<br>TC-D3-10-3 | AC-D3-06 |
| **FR-D3-11** | UC-27 | API Estimasi HPP Terbaru; Laporan Produksi & HPP | TC-D3-11-1<br>TC-D3-11-2 | — |
| **FR-D3-12** | UC-11 | Form PRO Tambahan | TC-D3-12-1<br>TC-D3-12-2 | AC-D3-09 |
| **FR-D4-01** | UC-21 | Form Inspection Report (IR) | TC-D4-01-1<br>TC-D4-01-2<br>TC-D4-01-3 | — |
| **FR-D4-02** | UC-21 | Form IR (pembagian qty & catatan alasan Hold) | TC-D4-02-1TC-D4-02-2TC-D4-02-3 | — |
| **FR-D4-03** | UC-21 | Daftar IR; Dashboard Status QC | TC-D4-03-1 | — |
| **FR-D4-04** | UC-22 | Penyelesaian Hold | TC-D4-04-1<br>TC-D4-04-2 | — |
| **FR-D4-05** | UC-22 | Disposisi Reject | TC-D4-05-1 | — |
| **FR-D4-06** | UC-24 | Form DO Reguler | TC-D4-06-1<br>TC-D4-06-2<br>TC-D4-06-3<br>TC-D4-06-4 | — |
| **FR-D4-07** | UC-24 | Form DO-REJ | TC-D4-07-1<br>TC-D4-07-2 | — |
| **FR-D4-08** | UC-25 | Konfirmasi DO Diterima | TC-D4-08-1<br>TC-D4-08-2 | — |
| **FR-D4-09** | UC-23 | Verifikasi IR Retur (dokumen IR historis) | TC-D4-09-1<br>TC-D4-09-2 | — |
| **FR-D4-10** | UC-23 | Form IR Retur | TC-D4-10-1 | — |
| **FR-D4-11** | UC-24 | Form DO Pengganti; IR untuk PRO Tambahan | TC-D4-11-1<br>TC-D4-11-2 | — |
| **FR-D4-12\*** | UC-20 | Antrean Pemeriksaan QC WO | TC-D4-12-1<br>TC-D4-12-2 | — |
| **FR-SYS-07\*** | UC-28, UC-29 | Layanan Export Excel/PDF lintas domain; Export Master Log Activity | TC-SYS-07-1<br>TC-SYS-07-2<br>TC-SYS-07-3<br>TC-SYS-07-4 | AC-SYS-03 |
| **FR-SYS-08\*** | UC-02 s.d. UC-06, UC-29 s.d. UC-31 | Export Master Data (Excel/PDF sesuai peran) | TC-SYS-08-1<br>TC-SYS-08-2 | — |
| **FR-D1-15\*** | UC-07, UC-26, UC-29 | Export Laporan Penjualan, Status SO, Daftar SO, Laba Rugi (PDF/Excel) | TC-D1-15-1<br>TC-D1-15-2 | — |
| **FR-D2-14\*** | UC-16, UC-18, UC-29 | Export Kartu Stok/Near-Expiry (PDF/Excel) & Dokumen SPBB (PDF) | TC-D2-14-1<br>TC-D2-14-2 | — |
| **FR-D3-13\*** | UC-27, UC-29, UC-30 | Export Laporan Produksi & Rekap HPP (PDF/Excel) | TC-D3-13-1TC-D3-13-2 | — |
| **FR-D4-13\*** | UC-21, UC-24, UC-29 | Export Daftar IR/Dashboard QC (PDF/Excel), Dokumen IR (PDF), Dokumen DO/Surat Jalan (PDF) | TC-D4-13-1<br>TC-D4-13-2 | — |
| FR-D4-14\* | UC-31 | Master Parameter QC (qc_parameters) | TC-D4-14-1<br>TC-D4-14-2 | — |
| FR-D4-15\* | UC-32 | Inspeksi QC In-Process per Lini WO (wo_qc_inspections & detail) | TC-D4-15-1<br>TC-D4-15-2<br>TC-D4-15-3 | — |

Pemetaan perubahan PR #54 sampai #57 memakai requirement lama tanpa menambah kode FR, UC, BR, atau test case. Master BOM tiga level dipetakan ke FR-D3-01, FR-D3-02b, FR-D4-12, UC-06, UC-20, dan BR-18a sampai BR-18g. Resep dan cadangan Rework dipetakan ke FR-D3-03, FR-D3-06 sampai FR-D3-09, FR-D3-11, UC-11 sampai UC-14, dan test case D3 yang relevan. Output WIP KG dipetakan ke FR-D1-01, FR-D3-03, FR-D3-04, FR-D3-07, dan FR-D3-10.

Catatan AC: kolom AC mengikuti baris "Catatan / keputusan" pada spesifikasi use case dan Bab 4. Tanda "-" berarti BRD v1.1 belum merujuk AC secara eksplisit untuk kebutuhan tersebut. Pada FR yang dinaungi satu UC bersama FR lain (misalnya FR-D1-08 dan FR-D1-10), AC mengikuti himpunan AC milik UC tersebut. Rilis SPBB stok kurang dipetakan ke FR-D2-06, FR-D2-08, FR-D3-05, FR-D3-06, UC-12, dan UC-16. Retur siap produksi dipetakan ke FR-D1-14, FR-D3-12, dan UC-11. Laporan Sales dipetakan ke FR-D1-10, FR-D1-13, dan UC-26. Stok DO dipetakan ke FR-D2-08, FR-D2-12, FR-D4-06, FR-D4-07, dan UC-24. pemeriksaan QC tiap WO dipetakan ke FR-D3-07, FR-D4-12, dan UC-20.

### 7.2 Business Rule → Mekanisme Penerapan → Test Case

| **BR** | **Aturan (ringkas)** | **Mekanisme penerapan** | **Test Case** |
| --- | --- | --- | --- |
| **BR-01** | Data master (satuan/units, konversi satuan jual item_unit_conversions, customer, master item terpadu FG/RM/JASA/QC_CONSUMABLE, warehouse & location, harga standar item_standard_costs, serta parameter QC qc_parameters) dikelola sesuai otorisasi. Kode wajib unik. Data terpakai dinonaktifkan, bukan dihapus. | Pemeriksaan permission di sisi server pada menu master; validasi keunikan kode; status nonaktif sebagai pengganti hapus. | TC-D1-01-2<br>TC-D1-01-3<br>TC-D1-01-4<br>TC-D2-01-4<br>TC-SYS-01-2 |
| **BR-02** | SO yang Approved bersifat final. Tidak ada Cancel maupun Partial Cancel. Persetujuan oleh Manager Sales, atau Manajemen/Pimpinan (Direksi) untuk zona Bahaya, yang hanya dapat Approve atau mengembalikan ke Draft dengan catatan revisi wajib. | Alur status Draft, Submitted, Approved tanpa aksi pembatalan; cek peran pada aksi approval; catatan revisi wajib; penguncian agar persetujuan ganda hanya diproses sekali. | TC-D1-09-1<br>TC-D1-09-2<br>TC-D1-09-3<br>TC-D1-09-4<br>TC-D1-09-5 |
| **BR-05** | Perpindahan stok hanya melalui gudang terdefinisi (WH-RM, WH-PROD, WH-FG, WH-DEFECT), dicatat pada Stock Ledger append-only dan disinkronkan secara atomik dengan Stock Balances (row-lock) sebagai acuan tunggal saldo. | Setiap posting menulis mutasi IN/OUT ke Stock Ledger; saldo dan Kartu Stok dihitung dari ledger; gudang tujuan ditentukan oleh jenis transaksi. | TC-D2-03-1<br>TC-D2-03-2<br>TC-D2-13-1 |
| **BR-07** | PRO hanya dapat dibuat dari SO berstatus Approved atau Partially Delivered. | Daftar SO dibaca melalui API D1; validasi status SO saat PRO disimpan. | TC-D3-03-1<br>TC-D3-03-5 |
| **BR-08** | Konsolidasi PRO hanya untuk item FG yang sama, total qty_allocated per SO harus sama dengan qty PRO, dan pemenuhan stok WH-FG bila qty_accepted &lt; qty_target mengikuti urutan priority_order (FIFO SO) dengan pelacakan qty_fulfilled. | Validasi item FG, penjumlahan qty_allocated saat simpan PRO, serta pemenuhan bertahap berdasarkan priority_order & qty_fulfilled saat IR Receipt. | TC-D3-03-2TC-D3-03-3TC-D3-03-4TC-D2-10-2 |
| **BR-09** | Produksi bersifat Make-to-Order: PRO hanya setelah SO Approved. SO-REJ tidak memicu PRO/WO dan langsung ke DO-REJ. | PRO hanya membaca SO Approved/Partially Delivered; alur SO-REJ tidak memanggil D3. | TC-D1-08-1<br>TC-D3-03-5 |
| **BR-10** | PRO Result hanya dapat dibuat setelah seluruh WO (L1, L2, dan L3) berstatus Completed DAN dinyatakan LULUS QC (qc_status = LULUS) serta kebutuhan bahan terpenuhi; penyimpanan PRO Result mengunci HPP bersih dan sisa bahan secara permanen. | Validasi status seluruh WO dan SPBB; pengecekan duplikasi PRO Result; pengiriman ke D4 dalam satu transaksi. | TC-D3-10-1<br>TC-D3-10-2<br>TC-D3-10-3 |
| **BR-12** | Total qty Accepted + Hold + Rejected pada IR harus sama dengan qty PRO Result, dan bila qty_hold > 0 wajib disertai catatan alasan masuk karantina Hold (hold_notes). | Validasi penjumlahan qty serta kelengkapan hold_notes pada form IR sebelum disimpan dan diposting ke D2. | TC-D4-02-1TC-D4-02-2TC-D4-02-3 |
| **BR-15a** | Diskon bertingkat memakai metode Progresif atau All-Unit yang disimpan dalam satu tabel discount_schemes (kolom tiers jsonb) dan dievaluasi terhadap kuantitas satuan dasar (qty_ordered_base dalam PCS). Rentang tier tidak boleh tumpang tindih. | Konfigurasi tier pada master skema; kalkulasi di sisi server saat SO dibuat atau direkalkulasi. | TC-D1-02-1<br>TC-D1-02-2<br>TC-D1-06-1 |
| **BR-15c** | Harga Khusus Reject terpisah dari harga jual reguler FG dan dipakai pada SO-REJ. | Master skema harga Reject tersendiri; SO-REJ memuat harga tersebut. | TC-D1-04-1<br>TC-D1-04-2<br>TC-D1-08-1 |
| **BR-16** | Harga jual reguler = Estimasi HPP + Margin Jual Standar. Floor Price = HPP × (1 + Margin Minimum). Tidak ada Auto-Cap maupun Hard Block. SO zona Aman dan Peringatan, termasuk kasus batas kredit atau DP, masuk approval Manager Sales (approval_level = Manager Sales). SO zona Bahaya (netto di bawah Estimasi HPP) wajib mengisi non_profit_reason (SAMPEL, PROMO, MENDEKATI_KEDALUWARSA, CUSTOMER_STRATEGIS, LAINNYA) dan non_profit_notes, lalu disetujui Manajemen/Pimpinan (Direksi) (approval_level = DIREKSI). | Estimasi HPP terbaru diambil dari API D3, lalu harga netto dibandingkan dengan HPP dan Floor Price pada saat SO disimpan dan direkalkulasi. | TC-D1-02-3<br>TC-D1-07-1<br>TC-D1-07-2<br>TC-D1-07-3<br>TC-D1-07-4 |
| **BR-17** | Request SPBB Lanjutan wajib mengacu ke SPBB Awal (parent_spbb_id), dan material tambahan terakumulasi ke HPP Total PRO. | Validasi acuan SPBB Awal, pro_id, dan wo_id; akumulasi biaya material ke HPP PRO. | TC-BR17-1<br>TC-BR17-2<br>TC-BR17-3 |
| **BR-18a** | Resep produksi berupa Master BOM per Level WO (L1 Penggorengan, L2 Pembumbuan, L3 Pengemasan) pada satu tabel bom_items yang menampung bahan baku fisik RM maupun komponen utilitas non-inventori JASA. | Master BOM per level pada halaman Master BOM; PRO ditolak bila FG tidak punya BOM aktif. | TC-D3-01-1<br>TC-D3-01-2<br>TC-D3-03-5 |
| **BR-18b** | Utilitas (listrik, air, gas; tanpa tenaga kerja) didaftarkan pada items dengan item_type = JASA (non-inventori, tanpa WH-RM/SPBB) dan tarif standarnya dikelola pada item_standard_costs (UC-30), otomatis menghitung Overhead Utilitas per Level WO pada Master BOM (UC-06). | Master Komponen & Tarif Standar Utilitas terpisah dari gudang; kalkulasi otomatis bom_levels.overhead_utility_rate; permission ubah dicek di server; staf produksi read-only. | TC-D3-02-1TC-D3-02-2TC-D3-02-3TC-D3-02-4TC-D3-02-5 |
| **BR-18c** | Seluruh WO dapat dirilis di awal untuk penyiapan bahan, tetapi eksekusi WO (In Progress) dijalankan berurutan; WO tahap berikutnya (L2, L3) hanya dapat dimulai setelah SPBB-nya diposting (atau tercukupi WH-PROD) DAN WO tahap sebelumnya Completed serta dinyatakan LULUS QC (qc_status = LULUS pada UC-32). | Validasi status SPBB, status WO sebelumnya, dan qc_status = LULUS pada transisi Released -> In Progress di server. | TC-D3-04-2<br>TC-D3-06-1<br>TC-D3-06-2 |
| **BR-18d** | Saat PRO/seluruh WO dirilis di awal, sistem memotong kebutuhan dengan saldo sisa aktif WH-PROD secara FEFO (berurutan L1 -> L2 -> L3) dan menerbitkan antrean SPBB Awal per WO sekaligus ke Gudang untuk selisih netto RM; Gudang mengirimkan bahan per WO ke WH-PROD; bila kebutuhan suatu WO 100% tercukupi WH-PROD, SPBB Awal untuk WO tersebut tidak diterbitkan. | Rilis PRO/WO memicu pembuatan antrean SPBB Awal per WO ke D2 melalui Service Contract dalam 1 DB Transaction. | TC-D2-06-1TC-D2-06-2TC-D2-06-3TC-D3-06-1 |
| **BR-18e** | HPP Level n = SUM(Qty BOM RM Level n × Harga Standar RM) + SUM(Qty BOM Utilitas Level n × Tarif Standar Utilitas × Qty Target). HPP Total Bersih PRO = jumlah HPP seluruh level + material SPBB Lanjutan − Pengurang HPP Sisa Bahan WH-PROD (total_hpp_leftover_deduction); HPP per unit final pada PRO Result = Total HPP Bersih ÷ qty_produced aktual (menyerap susut produksi). | Perhitungan otomatis di D3 saat PRO dibuat, SPBB Lanjutan diposting, dan PRO Result diinput. | TC-D3-08-1TC-D3-08-2TC-D3-08-3TC-BR17-3 |
| **BR-18f** | Sebelum PRO/WO dirilis di awal, ketersediaan stok RM aktif gabungan WH-PROD (sisa belum Expired) dan WH-RM harus dicek untuk seluruh WO. Bila kurang pada suatu WO, WO tetap Released, SPBB Awal berstatus Requested, dan kekurangan ditampilkan per item. | Pemanggilan API stok D2 sebelum Release; notifikasi ke PPIC/Gudang bila kurang. | TC-D2-08-1<br>TC-D2-08-2<br>TC-D3-05-1<br>TC-D3-05-2 |
| **BR-18g** | Takaran BOM RM & JASA, harga/tarif standar dari item_standard_costs, dan nominal HPP disalin (snapshot) ke transaksi PRO/WO pada satu tabel wo_bom_snapshots sehingga HPP historis tidak berubah. | Penyalinan nilai master ke tabel transaksi saat PRO dibuat dan diselesaikan. | TC-D3-09-1<br>TC-D3-09-2 |
| **BR-22a** | Retur dapat diajukan dari DO berstatus Diterima untuk item dengan pesanan minimal 1.000 PCS. Tidak ada blokir 24 jam; sistem menampilkan durasi sejak received_at (hari, jam, menit) sebagai pertimbangan QC dan Manager Sales. Batas retur kumulatif 20% per item SO; bila melampaui, catatan pengecualian (exception_notes) wajib diisi untuk ditinjau Manager Sales. | Validasi status DO dan selisih waktu terhadap received_at (dicatat Logistics Staff); durasi ditampilkan sebagai pertimbangan, pengajuan tidak diblokir. | TC-D1-11-1<br>TC-D1-11-2<br>TC-D1-11-3<br>TC-D4-08-2 |
| **BR-22b** | Pengajuan retur tanpa foto/video. QC memverifikasi dokumen IR historis. Barang bagus: RET otomatis Cancelled dan Dokumen Bukti IR dikirim. Barang defect: Verified Defect. | Form retur tanpa unggah berkas; QC memeriksa IR historis; sistem mengubah status RET sesuai hasil verifikasi. | TC-D4-09-1<br>TC-D4-09-2<br>TC-D1-12-1 |
| **BR-22c** | Retur Verified Defect memerlukan ACC Manager Sales. Return Receipt hanya untuk RET Approved, qty_received ≤ qty_return, dan barang selalu masuk WH-DEFECT. | Antrean ACC khusus Manager Sales; validasi status RET dan qty pada RR; gudang tujuan dikunci ke WH-DEFECT. | TC-D1-12-2<br>TC-D1-12-4<br>TC-D2-11-1<br>TC-D2-11-2<br>TC-D2-11-3 |
| **BR-23** | D1 – Kredit | Master Customer menyimpan Batas Kredit Permanen, Batas Kredit Sementara (di atas limit normal, periode mulai sampai selesai, alasan wajib, dapat diakhiri manual tanpa menimpa limit normal), dan Termin Pembayaran (bawaan 14 hari). Limit permanen hanya diubah Manajemen/Pimpinan (Direksi); limit sementara oleh Manager Sales atau Manajemen/Pimpinan (Direksi); data kredit disembunyikan dan diblokir (HTTP 403) bagi Admin Master Data; perubahan tercatat di audit log. DP terkonfirmasi mengurangi eksposur open SO. | TC-D1-12-2<br>TC-D1-12-4<br>TC-D2-11-1<br>TC-D2-11-2<br>TC-D2-11-3 |
| **BR-24** | D1 – Pembayaran | SO yang melebihi batas kredit efektif tidak ditolak, tetapi disimpan sebagai Draft berstatus Menunggu Pelunasan, Menunggu DP, atau Siap Dilanjutkan, dengan jaminan LUNAS_DULU atau JAMINAN (DP). Sales mencatat DP dan pelunasan DO pada payment_confirmations: nominal > 0, referensi unik, bukti JPG/PNG/PDF maksimal 2 MB wajib untuk TRANSFER, status CONFIRMED atau REFUNDED (refund DP bila draft dibatalkan). | TC-D1-12-2<br>TC-D1-12-4<br>TC-D2-11-1<br>TC-D2-11-2<br>TC-D2-11-3 |
| **BR-25** | D1 – Retur | Retur dapat diajukan dari DO berstatus Diterima untuk item dengan pesanan minimal 1.000 PCS. Tidak ada blokir 24 jam; sistem menampilkan durasi sejak received_at (hari, jam, menit) sebagai pertimbangan QC dan Manager Sales. Batas retur kumulatif 20% per item SO; bila melampaui, catatan pengecualian (exception_notes) wajib diisi untuk ditinjau Manager Sales. | TC-D1-12-2<br>TC-D1-12-4<br>TC-D2-11-1<br>TC-D2-11-2<br>TC-D2-11-3 |
| **BR-26** | Umum – Verifikasi Dokumen | Unduhan ulang PDF SO dan Retur mengembalikan file dan hash yang sama; perubahan data menerbitkan versi baru dan membatalkan hash lama. | TC-D1-12-2<br>TC-D1-12-4<br>TC-D2-11-1<br>TC-D2-11-2<br>TC-D2-11-3 |
| **BR-22d** | Penggantian retur defect melalui PRO Tambahan dan DO Pengganti (ref: return_id) tanpa tagihan baru. SO kembali Partially Delivered lalu Fully Delivered, RET menjadi Replacement In Progress lalu Completed. Diskon progresif awal tetap dipertahankan. | D1 menurunkan qty_delivered setelah RR; D3 membuat PRO Tambahan; D4 menerbitkan DO Pengganti; status SO dan RET diperbarui otomatis. | TC-D1-12-3<br>TC-D3-12-1<br>TC-D4-11-1 |
| **BR-S01** | Pengeluaran RM mengikuti FEFO (expired_date terdekat lebih dahulu). Batch dipecah bila saldo batch terdekat kurang. | Alokasi SPBB mengurutkan Batch/Lot berdasarkan expired_date dan menyarankan split batch. | TC-D2-07-1<br>TC-D2-07-2 |
| **BR-S02** | Batch bahan baku (di WH-RM maupun sisa di WH-PROD) diklasifikasikan Aktif, Near-Expiry (≤ 14 hari), atau Expired. Batch Expired diblokir dan tidak dapat dipakai produksi. | Status umur dihitung otomatis dari expired_date; peringatan tampil di Dashboard Gudang (D2) dan Halaman Produksi (D3); blokir saat alokasi SPBB maupun pemakaian sisa WH-PROD. | TC-D2-05-1TC-D2-05-2TC-D2-05-3TC-D2-07-3 |
| **BR-S03** | Receiving RM dicatat mandiri tanpa PO. expired_date wajib dan nomor Batch/Lot unik. | Validasi form Receiving; sistem membuat nomor Batch/Lot unik. | TC-D2-02-1<br>TC-D2-02-2 |
| **BR-S04** | Hasil IR diposting ke gudang: Accepted ke WH-FG (terkunci per so_id), Rejected ke WH-DEFECT, Hold tidak diposting. | API IR Receipt dalam satu DB Transaction; alokasi Accepted per so_id. | TC-D2-09-1<br>TC-D2-09-2<br>TC-D2-10-1 |
| **BR-S05** | QC in-process wajib di WO L1, L2, L3 dan QC akhir (IR) memakai parameter aktif dari qc_parameters. | Form IR dengan parameter dinamis; validasi satu IR aktif per PRO Result. | TC-D4-01-1<br>TC-D4-01-2<br>TC-D4-01-3<br>TC-D4-11-2 |
| **BR-S06** | Hold diselesaikan melalui Release (ke Accepted) atau Confirm (ke Rejected). Barang Rejected sah menjadi stok jual khusus reject hanya dengan disposisi Dijual Kembali. | Aksi penyelesaian Hold oleh QC Inspector; disposisi menandai saldo WH-DEFECT sebagai Siap Jual Reject. | TC-D4-04-1<br>TC-D4-04-2<br>TC-D4-05-1 |
| **BR-S07** | Qty DO Reguler: 0 &lt; qty ≤ MIN(sisa qty SO, saldo WH-FG milik SO). Qty DO-REJ dan SO-REJ dibatasi saldo WH-DEFECT yang tersedia. | Validasi qty pada form DO dan SO-REJ serta saat barang keluar, dengan saldo dari D2 melalui API. | TC-D4-06-2<br>TC-D4-06-3<br>TC-D4-07-2<br>TC-D1-08-2<br>TC-D2-12-2 |
| **BR-S08** | Status DO bergerak Siap Kirim, Kirim, Diterima. received_at dicatat saat Diterima. Status SO mengikuti qty_delivered. | Posting Kirim di D2 dan konfirmasi Diterima di D4; D1 diperbarui melalui API delivery-progress. | TC-D2-12-1<br>TC-D2-12-3<br>TC-D4-08-1<br>TC-D1-10-1 |
| **BR-S09** | Seluruh posting bersifat atomik (1 DB Transaction via Service Contract), tidak boleh ganda, dan mengunci baris stock_balances (SELECT ... FOR UPDATE) agar anti race condition. | DB Transaction dengan rollback penuh; pencegahan request ganda; kegagalan API lintas domain tidak menyisakan data setengah jalan. | TC-D2-13-1TC-D2-13-2TC-D2-13-4TC-SYS-04-2 |
| **BR-S10** | Setiap aksi transaksi tercatat pada Master Log Activity yang append-only dan tidak dapat diubah atau dihapus. | Seluruh domain memanggil layanan log; tabel log hanya menerima penambahan. | TC-SYS-03-1<br>TC-SYS-03-3<br>TC-D2-13-3 |
| **BR-S11** | Net Sales = Penjualan Kotor − Retur − Diskon + Penjualan Reject. Laba/Rugi Kotor = Net Sales − Total HPP Produksi. Sales Staff tidak mengakses Laporan Laba Rugi. | Laporan D1 mengambil rekap HPP dari API D3; akses laporan dibatasi menurut peran. | TC-D1-13-1<br>TC-D1-13-2<br>TC-D1-13-3 |
| **BR-S12** | Nomor dokumen otomatis dan unik: SO-YYYYMM-XXXX, SO-REJ-YYYYMM-XXXX, RET-YYYYMM-XXXX, RR-YYYYMM-XXXX, PRO-YYYYMM-XXXX, WO-YYYYMM-XXXX-L1/L2/L3/QC, SPBB-YYYYMM-XXXX, QCI-YYYYMM-XXXX, IR-YYYYMM-XXXX, IRR-YYYYMM-XXXX, DO-YYYYMM-XXXX, DO-REJ-YYYYMM-XXXX, RCV-YYYYMM-XXXX. | Penomoran dibuat sistem saat dokumen disimpan, dijaga keunikannya. | TC-SYS-05-1<br>TC-SYS-05-2 |
| **BR-S13\*** | Seluruh jenis laporan mendukung ekspor ke format PDF dan Excel; ekspor laporan, daftar master data, dan dokumen operasional wajib mematuhi matriks hak akses peran (Tabel 2.4), menerapkan sanitasi Excel Formula Injection serta eksklusi kolom kredensial, mencantumkan metadata cetak pada PDF, dan mencatat setiap aktivitas ekspor pada master_log_activities (action = EXPORT). | Validasi RBAC jenis & format di sisi server, sanitasi formula Excel, template PDF berkop + metadata cetak, pencatatan append-only ke master_log_activities tanpa menambah tabel baru. | TC-SYS-07-1 s.d. TC-SYS-07-4<br>TC-SYS-08-1<br>TC-D1-15-2<br>TC-D4-13-2 |

## Lampiran A ERD dan Data Dictionary

Schema ERD:

*[Gambar: lihat file .docx]*

*[Gambar: lihat file .docx]*

*[Gambar: lihat file .docx]*

*[Gambar: lihat file .docx]*

*[Gambar: lihat file .docx]*

*[Gambar: lihat file .docx]*

1. Core System dan Master Data Bersama (13 tabel)

| **No** | **Nama Tabel** | **Kolom Tabel** | **Kegunaan** |
| --- | --- | --- | --- |
| 1 | roles | id (PK), code, name, description, created_at, updated_at | Menyimpan peran pengguna sebagai dasar hak akses (RBAC). |
| 2 | permissions | id (PK), code, domain_code, description | Menyimpan daftar hak akses per domain. |
| 3 | role_permissions | role_id (PK, FK), permission_id (PK, FK) | Menghubungkan peran dengan hak aksesnya (relasi many-to-many). |
| 4 | users | id (PK), full_name, username, email, password_hash, role_id (FK), is_active, pin_hash, pin_set_at, totp_secret_encrypted, totp_enabled_at, totp_last_used_timestep, first_login_completed_at, mfa_enabled, failed_login_count, locked_until, last_login_at, active_session_token, active_session_updated_at, auto_logout_enabled, created_at, updated_at | Menyimpan akun pengguna, kredensial, MFA, dan sesi login aktif. |
| 5 | user_recovery_codes | id (PK), user_id (FK), code_hash, used_at, created_at | Menyimpan kode pemulihan sekali pakai dalam bentuk hash. |
| 6 | email_otp_codes | id (PK), user_id (FK), otp_hash, expires_at, used_at, created_at | Menyimpan hash kode OTP email beserta masa berlakunya. |
| 7 | user_auth_tokens | id (PK), user_id (FK), token_type, token_hash, expires_at, used_at, revoked_at, created_at | Menyimpan hash token remember-me dan reset password. |
| 8 | document_sequences | id (PK), doc_type, period_ym, last_number, updated_at | Mengatur nomor urut dokumen per jenis dan periode. |
| 9 | master_log_activities | id (PK), event_category, domain_code, action, status, entity_type, entity_id, entity_label, document_number, parent_spbb_id (FK), old_values, new_values, payload, source, user_id (FK), actor_username, role_code, ip_address, user_agent, created_at | Mencatat jejak audit seluruh aktivitas sistem (hanya boleh ditambah). |
| 10 | units | id (PK), code, name, description, is_active, created_at, updated_at | Master satuan ukur. |
| 11 | items | id (PK), code, name, item_type, unit_id (FK), net_weight_grams, shelf_life_months, is_active, created_at, updated_at | Master item: produk jadi, bahan baku, jasa, dan perlengkapan QC. |
| 12 | item_unit_conversions | id (PK), item_id (FK), unit_id (FK), conversion_factor, is_default_sales, is_active, created_at, updated_at | Menyimpan faktor konversi satuan jual ke satuan dasar. |
| 13 | customers | id (PK), code, name, shipping_address, contact_info, credit_limit, payment_term_days, temp_credit_limit, temp_limit_start, temp_limit_end, temp_limit_reason, temp_limit_set_by (FK), temp_limit_set_at, is_active, created_at, updated_at | Master pelanggan beserta limit kredit dan termin pembayaran. |

2. D1: Sales & Procurement (8 tabel)

| **No** | **Nama Tabel** | **Kolom Tabel** | **Kegunaan** |
| --- | --- | --- | --- |
| 1 | item_selling_prices | id (PK), item_id (FK), standard_margin_pct, effective_date, is_active, created_by (FK), created_at, updated_at | Menyimpan margin jual standar produk jadi. |
| 2 | discount_schemes | id (PK), name, item_id (FK), method, min_margin_pct, tiers, is_active, created_at, updated_at | Menyimpan skema diskon bertingkat. |
| 3 | reject_price_schemes | id (PK), item_id (FK), reject_price, is_active, created_at, updated_at | Menyimpan harga jual barang reject. |
| 4 | sales_orders | id (PK), so_number, so_type, customer_id (FK), so_date, status, hpp_zone, gross_amount, total_discount_amount, net_amount, revision_notes, approval_level, approval_reasons, non_profit_reason, non_profit_notes, credit_limit_snapshot, credit_exposure_snapshot, arrears_amount_snapshot, required_guarantee_amount, settlement_option, guarantee_type, guarantee_value, guarantee_doc_number, guarantee_due_date, guarantee_status, guarantee_notes, pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by (FK), pdf_data_fingerprint, created_by (FK), approved_by (FK), approved_at, created_at, updated_at | Header pesanan penjualan, termasuk approval, kredit, dan jaminan. |
| 5 | sales_order_items | id (PK), sales_order_id (FK), item_id (FK), unit_id (FK), conversion_factor_snapshot, qty_ordered, qty_ordered_base, qty_delivered, qty_delivered_base, base_unit_price, standard_margin_pct_snapshot, tiered_discount_amount, net_unit_price, subtotal_net, estimated_hpp_unit_snapshot, floor_price_snapshot, hpp_zone, selling_price_id (FK), discount_scheme_id (FK), reject_price_scheme_id (FK) | Rincian item, kuantitas, dan harga pada pesanan penjualan. |
| 6 | sales_returns | id (PK), return_number, delivery_order_id (FK), sales_order_id (FK), status, do_received_at_snapshot, submitted_at, claim_notes, exception_notes, ir_evidence_id (FK), qc_verification_notes, qc_verified_by (FK), qc_verified_at, approved_by (FK), approved_at, pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by (FK), pdf_data_fingerprint, created_by (FK), created_at, updated_at | Header pengajuan retur dari pelanggan. |
| 7 | sales_return_items | id (PK), sales_return_id (FK), delivery_order_item_id (FK), sales_order_item_id (FK), item_id (FK), unit_id (FK), conversion_factor_snapshot, qty_return, qty_return_base, exceeds_qty_limit, below_min_order_qty, qty_received_defect, qty_received_defect_base, qty_replaced, qty_replaced_base | Rincian item dan kuantitas yang diretur. |
| 8 | payment_confirmations | id (PK), customer_id (FK), sales_order_id (FK), delivery_order_id (FK), payment_type, payment_method, amount, payment_date, payment_reference, proof_path, proof_original_name, proof_mime_type, proof_size_bytes, status, notes, confirmed_by (FK), confirmed_at, refunded_by (FK), refunded_at, refund_notes, created_at, updated_at | Mencatat konfirmasi pelunasan, uang muka (DP), dan refund. |

3. D2: Warehouse & Inventory (14 tabel)

| **No** | **Nama Tabel** | **Kolom Tabel** | **Kegunaan** |
| --- | --- | --- | --- |
| 1 | warehouses | id (PK), code, name, is_active, created_at, updated_at | Master gudang. |
| 2 | warehouse_locations | id (PK), warehouse_id (FK), code, name, is_active, created_at, updated_at | Master lokasi atau rak di dalam gudang. |
| 3 | batches | id (PK), batch_number, item_id (FK), source_type, expired_date, reject_disposition, pro_id (FK), parent_batch_id (FK), batch_kind, created_at, updated_at | Menyimpan identitas batch, kedaluwarsa, dan asal-usulnya untuk FEFO dan penelusuran. |
| 4 | rm_receivings | id (PK), receiving_number, supplier_type, supplier_doc_ref, receipt_date, warehouse_id (FK), notes, idempotency_key, created_by (FK), created_at | Header penerimaan bahan baku dari pemasok. |
| 5 | rm_receiving_items | id (PK), rm_receiving_id (FK), item_id (FK), location_id (FK), batch_id (FK), qty_received, expired_date | Rincian bahan baku yang diterima per batch dan lokasi. |
| 6 | spbb_documents | id (PK), spbb_number, spbb_type, pro_id (FK), wo_id (FK), parent_spbb_id (FK), status, request_notes, idempotency_key, requested_by (FK), posted_by (FK), posted_at, pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by (FK), pdf_data_fingerprint, created_at, updated_at | Header surat permintaan dan pengeluaran bahan untuk produksi. |
| 7 | spbb_items | id (PK), spbb_id (FK), item_id (FK), batch_id (FK), source_location_id (FK), dest_location_id (FK), qty_requested, qty_issued, standard_cost_snapshot | Rincian bahan yang diminta dan dikeluarkan. |
| 8 | ir_receipts | id (PK), ir_receipt_number, inspection_report_id (FK), hold_resolution_id (FK), receipt_date, idempotency_key, posted_by (FK), created_at | Header penerimaan barang hasil inspeksi akhir ke gudang. |
| 9 | ir_receipt_items | id (PK), ir_receipt_id (FK), item_id (FK), qc_category, sales_order_id (FK), warehouse_id (FK), location_id (FK), batch_id (FK), qty_received, expired_date | Rincian barang accepted atau rejected yang masuk gudang. |
| 10 | return_receipts | id (PK), rr_number, sales_return_id (FK), receipt_date, warehouse_id (FK), notes, idempotency_key, posted_by (FK), created_at | Header penerimaan fisik barang retur. |
| 11 | return_receipt_items | id (PK), return_receipt_id (FK), sales_return_item_id (FK), item_id (FK), location_id (FK), source_batch_id (FK), batch_id (FK), qty_received, expired_date | Rincian barang retur yang diterima. |
| 12 | do_dispatch_allocations | id (PK), delivery_order_id (FK), delivery_order_item_id (FK), item_id (FK), warehouse_id (FK), location_id (FK), batch_id (FK), sales_order_id (FK), qty_picked, dispatched_by (FK), dispatched_at | Mencatat batch dan lokasi yang diambil untuk pengiriman. |
| 13 | stock_balances | id (PK), item_id (FK), warehouse_id (FK), location_id (FK), batch_id (FK), sales_order_id (FK), qty_on_hand, updated_at | Menyimpan saldo stok terkini per item, lokasi, dan batch. |
| 14 | stock_ledger | id (PK), movement_type, item_id (FK), warehouse_id (FK), location_id (FK), batch_id (FK), sales_order_id (FK), qty_change, reference_type, reference_id, reference_number, notes, created_by (FK), created_at | Riwayat mutasi stok (hanya boleh ditambah), sumber Kartu Stok. |

4. D3: Production (9 tabel)

| **No** | **Nama Tabel** | **Kolom Tabel** | **Kegunaan** |
| --- | --- | --- | --- |
| 1 | item_standard_costs | id (PK), item_id (FK), standard_cost, effective_date, is_active, created_by (FK), updated_by (FK), created_at, updated_at | Master harga standar bahan baku, jasa, dan perlengkapan QC. |
| 2 | bom_headers | id (PK), item_fg_id (FK), version, is_active, status, notes, created_by (FK), updated_by (FK), created_at, updated_at | Header resep produksi (Bill of Materials) per produk jadi dan versinya. |
| 3 | bom_levels | id (PK), bom_header_id (FK), level_no, level_name, overhead_utility_rate | Membagi BOM ke tahap produksi L1 sampai L3. |
| 4 | bom_items | id (PK), bom_level_id (FK), item_id (FK), qty_per_unit, usage_basis, reserve_pct, qty_reserve_per_unit | Rincian bahan dan takaran pada setiap tahap BOM. |
| 5 | production_orders | id (PK), pro_number, pro_type, item_fg_id (FK), bom_header_id (FK), qty_target, status, total_hpp_material, total_hpp_overhead, total_hpp_spbb_lanjutan, total_hpp_leftover_deduction, total_hpp, hpp_per_unit, batch_number, batch_started_at, pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by (FK), pdf_data_fingerprint, created_by (FK), created_at, updated_at | Perintah produksi beserta target, batch induk, dan HPP. |
| 6 | pro_so_allocations | id (PK), pro_id (FK), sales_order_id (FK), sales_order_item_id (FK), sales_return_id (FK), priority_order, qty_allocated, qty_fulfilled | Menghubungkan hasil produksi dengan pesanan penjualan menurut prioritas. |
| 7 | work_orders | id (PK), pro_id (FK), wo_number, wo_type, level_name, status, qc_status, qty_target, qty_output, output_uom, output_item_name, overhead_rate_snapshot, hpp_material_snapshot, hpp_overhead_snapshot, hpp_level_total, started_at, completed_at, operator_name, execution_notes, released_by (FK), released_at, created_at, updated_at | Perintah kerja per tahap produksi. |
| 8 | wo_bom_snapshots | id (PK), work_order_id (FK), item_id (FK), item_type_snapshot, item_standard_cost_id (FK), qty_per_unit_snapshot, usage_basis_snapshot, qty_required, qty_additional, qty_recipe, qty_reserve, qty_reserve_used, qty_from_wh_prod, qty_leftover, meter_start, meter_end, qty_consumed, qty_consumed_posted, standard_cost_snapshot, subtotal_cost | Mengunci salinan takaran, harga, dan pemakaian bahan per perintah kerja. |
| 9 | pro_results | id (PK), pro_id (FK), qty_produced, qty_good, qty_reject, qty_rework, variance_reason, status, total_hpp_snapshot, hpp_per_unit_snapshot, shelf_life_months_snapshot, expired_date, created_by (FK), created_at | Mencatat hasil produksi, HPP final, dan tanggal kedaluwarsa produk. |

5. D4: Quality & Logistics (11 tabel)

| **No** | **Nama Tabel** | **Kolom Tabel** | **Kegunaan** |
| --- | --- | --- | --- |
| 1 | qc_parameters | id (PK), code, name, inspection_stage, data_type, min_value, max_value, unit_label, pass_label, fail_label, description, is_mandatory, is_active, created_at, updated_at | Master parameter pemeriksaan mutu. |
| 2 | wo_qc_inspections | id (PK), inspection_number, pro_id (FK), work_order_id (FK), wo_type, check_sequence, result_status, sample_weight_min_g, sample_weight_avg_g, notes, inspector_id (FK), inspected_at, pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by (FK), pdf_data_fingerprint, created_at, updated_at | Header pemeriksaan mutu pada setiap tahap produksi. |
| 3 | wo_qc_inspection_details | id (PK), wo_qc_inspection_id (FK), qc_parameter_id (FK), measured_value, result_label, is_passed, notes | Hasil pemeriksaan per parameter pada tahap produksi. |
| 4 | wo_qc_consumable_usages | id (PK), wo_qc_inspection_id (FK), wo_bom_snapshot_id (FK), work_order_id (FK), item_id (FK), batch_number, usage_basis_snapshot, qty_standard, qty_used, standard_cost_snapshot, subtotal_cost, created_by (FK), created_at | Mencatat pemakaian aktual perlengkapan QC. |
| 5 | inspection_reports | id (PK), ir_number, pro_result_id (FK), qty_inspected, qty_accepted, qty_hold, hold_notes, qty_rejected, qty_hold_remaining, status, inspector_id (FK), inspected_at, pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by (FK), pdf_data_fingerprint, created_at, updated_at | Laporan inspeksi akhir: jumlah diterima, ditahan, dan ditolak. |
| 6 | ir_parameter_results | id (PK), inspection_report_id (FK), qc_parameter_id (FK), measured_value, result_label, is_passed, notes | Hasil pemeriksaan akhir per parameter. |
| 7 | ir_hold_resolutions | id (PK), inspection_report_id (FK), resolution_type, qty_resolved, notes, resolved_by (FK), resolved_at | Mencatat penyelesaian barang yang berstatus hold. |
| 8 | return_inspections | id (PK), ir_return_number, sales_return_id (FK), return_receipt_id (FK), defect_classification, physical_condition_notes, inspector_id (FK), inspected_at, pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by (FK), pdf_data_fingerprint, created_at | Laporan pemeriksaan fisik barang retur. |
| 9 | reject_dispositions | id (PK), inspection_report_id (FK), return_inspection_id (FK), batch_id (FK), item_id (FK), qty_disposed, disposition_type, disposition_notes, decided_by (FK), decided_at | Mencatat keputusan penanganan barang reject. |
| 10 | delivery_orders | id (PK), do_number, do_type, sales_order_id (FK), sales_return_id (FK), is_billable, status, shipping_address, delivery_notes, dispatched_by (FK), dispatched_at, received_at, received_confirmed_by (FK), payment_status, payment_due_date, payment_reference, paid_at, paid_confirmed_by (FK), pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by (FK), pdf_data_fingerprint, created_by (FK), created_at, updated_at | Header surat jalan pengiriman beserta status pembayarannya. |
| 11 | delivery_order_items | id (PK), delivery_order_id (FK), sales_order_item_id (FK), item_id (FK), unit_id (FK), conversion_factor_snapshot, qty_delivered, qty_delivered_base | Rincian item dan kuantitas yang dikirim. |

1. Core System dan Master Data Bersama (13 Tabel)

1.1 roles

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| code | varchar(30) | UNIQUE, NOT NULL | 9 aktor tetap sesuai SRS Tabel 2.2 |
| name | varchar(60) | NOT NULL | - |
| description | varchar(255) | - | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |

1.2 permissions

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| code | varchar(80) | UNIQUE, NOT NULL | Mis. d1.so.create, d1.so.approve, d1.report.laba_rugi, d1.export.pdf |
| domain_code | varchar(10) | NOT NULL | SYS \| D1 \| D2 \| D3 \| D4 |
| description | varchar(200) | NOT NULL | - |
| (constraint) | - | CHECK | Aturan: domain_code IN ('SYS','D1','D2','D3','D4') |

1.3 role_permissions

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| role_id | integer | PK, FK -> roles.id, NOT NULL | - |
| permission_id | integer | PK, FK -> permissions.id, NOT NULL | - |

1.4 users

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| full_name | varchar(100) | NOT NULL | - |
| username | varchar(50) | UNIQUE, NOT NULL | Unik, tidak dihapus permanen (UC-02) |
| email | varchar(120) | UNIQUE, NOT NULL | Email aktif tujuan pengiriman kode MFA Email OTP saat mode online (FR-SYS-02) |
| password_hash | varchar(255) | NOT NULL | bcrypt / argon2id (NFR-SEC-01); dikecualikan saat export CSV |
| role_id | integer | FK -> roles.id, NOT NULL | - |
| is_active | boolean | NOT NULL, DEFAULT true | Dinonaktifkan bila tidak dipakai agar log tetap utuh |
| pin_hash | varchar(255) | - | Hash PIN (6 digit) yang diinput user pada login pertama; digunakan untuk verifikasi mode offline (bcrypt/argon2id); dikecualikan saat export CSV |
| pin_set_at | timestamptz | - | Timestamp saat PIN pertama kali dibuat atau diperbarui user |
| totp_secret_encrypted | text | - | Secret key Base32 TOTP Authenticator (RFC 6238) terenkripsi memakai encryption.key CI4 agar dapat didekripsi server saat verifikasi 30 detik; dikecualikan saat export CSV |
| totp_enabled_at | timestamptz | - | NULL = TOTP Authenticator belum aktif/belum lolos verifikasi kode QR pertama; terisi = TOTP aktif |
| totp_last_used_timestep | bigint | - | Timestep 30-detik terakhir floor(time()/30) yang berhasil diverifikasi untuk anti-replay TOTP |
| first_login_completed_at | timestamptz | - | NULL = akun baru belum pernah login pertama & belum set faktor MFA awal; terisi = sudah melewati onboarding login pertama |
| mfa_enabled | boolean | NOT NULL, DEFAULT false | Default false untuk akun baru; otomatis menyala (true) setelah login pertama & setup PIN/TOTP selesai (Email OTP online, TOTP Authenticator 30 detik, PIN offline) |
| failed_login_count | smallint | NOT NULL, DEFAULT 0 | Menghitung akumulasi gagal password, Email OTP, TOTP Authenticator, Recovery Code, DAN PIN 6 digit offline (anti brute-force); reset ke 0 saat login berhasil atau dibuka Admin |
| locked_until | timestamptz | - | Terkunci sementara (mis. 15-30 menit setelah 5x gagal password/OTP/TOTP/PIN) bila NOT NULL dan > now() (UC-01) |
| last_login_at | timestamptz | - | - |
| active_session_token | varchar(64) | - | SINGLE ACTIVE SESSION: Hash SHA-256 (64 char hex) dari token sesi aktif saat ini; di-overwrite pada setiap login penuh baru agar sesi perangkat lama otomatis ditolak, dan di-set NULL saat logout / reset password / akun dinonaktifkan; dikecualikan saat export CSV |
| active_session_updated_at | timestamptz | - | SINGLE ACTIVE SESSION: Waktu penerbitan atau pembaruan terakhir active_session_token |
| auto_logout_enabled | boolean | NOT NULL, DEFAULT true | Preferensi per user untuk auto-logout saat tidak ada aktivitas (idle timeout default 30 detik via env); dapat dinonaktifkan di Keamanan Akun, namun batas sesi absolut 1 hari (24 jam) & Single Active Session tetap aktif |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: failed_login_count >= 0 |
| (constraint) | - | CHECK | Aturan: mfa_enabled = false OR (first_login_completed_at IS NOT NULL AND (pin_hash IS NOT NULL OR (totp_secret_encrypted IS NOT NULL AND totp_enabled_at IS NOT NULL))) |
| (constraint) | - | CHECK | Aturan: totp_enabled_at IS NULL OR totp_secret_encrypted IS NOT NULL |
| (constraint) | - | CHECK | Aturan: totp_last_used_timestep IS NULL OR totp_last_used_timestep >= 0 |

1.5 user_recovery_codes

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| user_id | integer | FK -> users.id, NOT NULL | - |
| code_hash | varchar(255) | NOT NULL | Disimpan dalam bentuk hash, sekali pakai khusus peran admin_master (FR-SYS-02); dikecualikan saat export |
| used_at | timestamptz | - | NULL = belum dipakai; terisi = hangus |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |

1.6 email_otp_codes

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | bigint | PK | - |
| user_id | integer | FK -> users.id, NOT NULL | - |
| otp_hash | varchar(255) | NOT NULL | Hash kode Email OTP acak berbatas waktu saat mode online (FR-SYS-02, NFR-SEC-04) |
| expires_at | timestamptz | NOT NULL | Batas masa berlaku OTP maksimal 1 menit (60 detik) sejak dikirim |
| used_at | timestamptz | - | NULL = aktif/belum dipakai; terisi = sudah terpakai untuk anti-replay (TC-SYS-02-2) |
| created_at | timestamptz | NOT NULL, DEFAULT now() | Digunakan juga untuk validasi jeda cooldown kirim ulang OTP (UC-01) |
| (constraint) | - | UNIQUE (user_id, otp_hash) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: expires_at > created_at |

1.7 document_sequences

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| doc_type | varchar(20) | NOT NULL | SO \| SO-REJ \| RET \| RR \| PRO \| WO \| SPBB \| QCI \| IR \| IRR \| IRR-RCV \| DO \| DO-REJ \| RCV |
| period_ym | char(6) | NOT NULL | Format YYYYMM |
| last_number | integer | NOT NULL, DEFAULT 0 | Dikunci SELECT ... FOR UPDATE saat generate (TC-SYS-05-2) |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | UNIQUE (doc_type, period_ym) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: last_number >= 0 |

1.8 master_log_activities

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | bigint | PK | - |
| event_category | varchar(20) | NOT NULL | AUTH \| SECURITY \| MASTER \| TRANSACTION \| API \| EXPORT |
| domain_code | varchar(10) | NOT NULL | SYS \| D1 \| D2 \| D3 \| D4 |
| action | varchar(60) | NOT NULL | LOGIN_FAILED \| OTP_FAILED \| TOTP_SETUP \| TOTP_FAILED \| TOTP_DISABLED \| PIN_SETUP \| PIN_FAILED \| LOGIN_SUCCESS \| LOGOUT \| ACCESS_DENIED \| CREATE \| UPDATE \| DEACTIVATE \| APPROVE \| RETURN_REVISION \| RELEASE \| RECORD_LEFTOVER \| QC_PASS \| QC_FAIL \| POST \| DISPATCH \| CONFIRM_RECEIVED \| EXPORT |
| status | varchar(10) | NOT NULL, DEFAULT 'SUCCESS' | SUCCESS \| FAILED (mencatat kegagalan login, validasi kritis, export ditolak, maupun gagal API) |
| entity_type | varchar(50) | NOT NULL | auth_session, users, units, items, item_unit_conversions, item_selling_prices, item_standard_costs, qc_parameters, wo_qc_inspections, sales_orders, rm_receivings, spbb_documents, work_orders, delivery_orders, report_export, dll. |
| entity_id | bigint | - | Nullable & BUKAN FK: tetap utuh meski data tak ada (gagal login/export laporan) atau dinonaktifkan |
| entity_label | varchar(150) | NOT NULL | Snapshot label saat kejadian (kode/nama master, nomor dokumen, jenis export, atau username yang dicoba) |
| document_number | varchar(40) | - | Nomor dokumen resmi (SO/PRO/WO/SPBB/QCI/IR/DO/RET/RR) untuk filter Log Viewer (UC-28) |
| parent_spbb_id | integer | FK -> spbb_documents.id (logis) | Khusus aksi SPBB Lanjutan untuk penelusuran BR-17 |
| old_values | jsonb | - | Snapshot data sebelum berubah; diisi oleh AuditLogService saat UPDATE (tidak dikunci hard CHECK DB agar tidak menggagalkan transaksi bisnis) |
| new_values | jsonb | - | Snapshot data sesudah berubah; diisi oleh AuditLogService saat CREATE/UPDATE |
| payload | jsonb | NOT NULL, DEFAULT '{}' | Konteks tambahan: metode verifikasi (FIRST_LOGIN/EMAIL_OTP/TOTP/OFFLINE_PIN/RECOVERY_CODE), detail sisa bahan WH-PROD, hasil QC lini WO, alasan gagal login/OTP/TOTP/PIN, pesan validasi, endpoint API, metadata filter & format export CSV/PDF |
| source | varchar(20) | NOT NULL, DEFAULT 'app' | app \| api \| seeder \| system |
| user_id | integer | FK -> users.id | Nullable FK ke users.id; NULL bila gagal login dengan username tidak terdaftar atau aksi system/seeder |
| actor_username | varchar(50) | - | Snapshot username pelaku atau username yang dicoba saat LOGIN_FAILED |
| role_code | varchar(30) | - | Snapshot peran saat kejadian; NULL bila belum terautentikasi |
| ip_address | varchar(45) | - | IPv4/IPv6 pengakses untuk jejak audit keamanan login, RBAC, & export |
| user_agent | varchar(255) | - | Informasi browser/client pengakses |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: event_category IN ('AUTH','SECURITY','MASTER','TRANSACTION','API','EXPORT') |
| (constraint) | - | CHECK | Aturan: domain_code IN ('SYS','D1','D2','D3','D4') |
| (constraint) | - | CHECK | Aturan: status IN ('SUCCESS','FAILED') |
| (constraint) | - | CHECK | Aturan: source IN ('app','api','seeder','system') |
| (constraint) | - | CHECK | Aturan: user_id IS NULL OR role_code IS NOT NULL |
| (constraint) | - | CHECK | Aturan: (event_category IN ('AUTH','SECURITY','API') AND status = 'FAILED') OR source IN ('seeder','system') OR user_id IS NOT NULL |

1.9 units

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| code | varchar(20) | UNIQUE, NOT NULL | Kode singkat unik satuan: PCS, PACK, DUS, KARTON, PALLET, KG, GRAM, LITER, KWH, M3, BAR, dll. |
| name | varchar(60) | NOT NULL | Nama lengkap satuan: Pieces, Pack, Dus, Karton, Pallet, Kilogram, Gram, Liter, Kilowatt-hour, Meter Kubik, Bar |
| description | varchar(255) | - | - |
| is_active | boolean | NOT NULL, DEFAULT true | Nonaktifkan, bukan hard delete bila sudah dipakai item (BR-01) |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |

1.10 items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| code | varchar(30) | UNIQUE, NOT NULL | Kode unik item (BR-01) |
| name | varchar(150) | NOT NULL | - |
| item_type | varchar(20) | NOT NULL | FG \| RM \| JASA (listrik, air, gas — non-inventori, tidak masuk gudang/SPBB, langsung masuk HPP) \| QC_CONSUMABLE |
| unit_id | integer | FK -> units.id, NOT NULL | Satuan dasar (Base UoM) untuk inventori, BOM, & HPP (mis. PCS untuk FG, KG untuk RM, KWH/M3/KG untuk JASA) — dipilih via dropdown units |
| net_weight_grams | numeric(10,2) | - | Berat bersih per unit (gram), khusus FG |
| shelf_life_months | smallint | - | Masa simpan dalam bulan (mis. 6 bulan), khusus FG (item_type = FG); non-FG wajib NULL |
| is_active | boolean | NOT NULL, DEFAULT true | Tidak dihapus bila sudah dipakai transaksi (BR-01) |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: item_type IN ('FG','RM','JASA','QC_CONSUMABLE') |
| (constraint) | - | CHECK | Aturan: shelf_life_months IS NULL OR shelf_life_months > 0 |
| (constraint) | - | CHECK | Aturan: item_type = 'FG' OR shelf_life_months IS NULL |

1.11 item_unit_conversions

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| item_id | integer | FK -> items.id, NOT NULL | Item FG yang memiliki variasi satuan jual (item_type = FG) |
| unit_id | integer | FK -> units.id, NOT NULL | FK ke master satuan units.id (mis. PCS, PACK, DUS, KARTON, PALLET) |
| conversion_factor | numeric(15,4) | NOT NULL | Jumlah satuan dasar (items.unit_id, mis. PCS) dalam 1 satuan jual ini (mis. 1 PCS = 1, 1 PACK = 10, 1 DUS = 40, 1 PALLET = 800) |
| is_default_sales | boolean | NOT NULL, DEFAULT false | Satuan default yang otomatis terpilih saat Sales membuat SO |
| is_active | boolean | NOT NULL, DEFAULT true | Dinonaktifkan bila satuan jual tidak lagi ditawarkan, bukan hard delete (BR-01) |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | UNIQUE (item_id, unit_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: conversion_factor > 0 |

1.12 customers

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| code | varchar(30) | UNIQUE, NOT NULL | Kode unik customer (FR-D1-01) |
| name | varchar(150) | NOT NULL | - |
| shipping_address | text | NOT NULL | Wajib diisi (VAL-017) |
| contact_info | varchar(100) | NOT NULL | Kontak wajib diisi (VAL-017) |
| credit_limit | numeric(15,2) | NOT NULL, DEFAULT 0 | Batas kredit piutang customer; 0 = tanpa plafon kredit (khusus tunai/reject) |
| payment_term_days | smallint | NOT NULL, DEFAULT 14 | Termin pembayaran (hari) sejak DO diterima untuk hitung payment_due_date |
| temp_credit_limit | numeric(15,2) | - | Batas kredit sementara yang menggantikan credit_limit selama periode temp_limit_start..temp_limit_end |
| temp_limit_start | date | - | Tanggal mulai berlakunya batas kredit sementara |
| temp_limit_end | date | - | Tanggal berakhirnya batas kredit sementara (>= temp_limit_start) |
| temp_limit_reason | text | - | Alasan pemberian batas kredit sementara oleh Manajemen |
| temp_limit_set_by | integer | FK -> users.id | FK ke users.id — akun Manajemen yang menetapkan batas kredit sementara |
| temp_limit_set_at | timestamptz | - | Waktu penetapan batas kredit sementara |
| is_active | boolean | NOT NULL, DEFAULT true | Nonaktifkan, bukan hapus (BR-01) |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: credit_limit >= 0 |
| (constraint) | - | CHECK | Aturan: payment_term_days >= 0 |
| (constraint) | - | CHECK | Aturan: temp_credit_limit IS NULL OR temp_credit_limit > 0 |
| (constraint) | - | CHECK | Aturan: temp_limit_start IS NULL OR temp_limit_end IS NULL OR temp_limit_end >= temp_limit_start |

1.13 user_auth_tokens

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | bigint | PK | - |
| user_id | integer | FK -> users.id, NOT NULL | - |
| token_type | varchar(20) | NOT NULL | remember \| reset |
| token_hash | varchar(64) | UNIQUE, NOT NULL | Hash SHA-256 token remember-me atau reset password (unik) |
| expires_at | timestamptz | NOT NULL | - |
| used_at | timestamptz | - | Diisi saat token reset password telah dipakai |
| revoked_at | timestamptz | - | Diisi saat token dicabut sebelum kedaluwarsa |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: token_type IN ('remember', 'reset') |

2. Domain D1: Sales & Procurement (8 Tabel)

2.1 item_selling_prices

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| item_id | integer | FK -> items.id, NOT NULL | Item FG (item_type = FG) |
| standard_margin_pct | numeric(5,2) | NOT NULL | Persentase Margin Jual Standar (> 0 dan >= min_margin_pct) untuk hitung Harga Jual Normal per satuan pesanan = (Estimasi HPP dasar x conversion_factor) x (1 + Margin Standar) (FR-D1-01, UC-03, VAL-018) |
| effective_date | date | NOT NULL, DEFAULT current_date | - |
| is_active | boolean | NOT NULL, DEFAULT true | Hanya 1 konfigurasi Margin Jual Standar aktif per item FG (partial unique index di migration) |
| created_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: standard_margin_pct > 0 |

2.2 discount_schemes

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| name | varchar(120) | NOT NULL | - |
| item_id | integer | FK -> items.id | NULL = berlaku global semua FG; terisi = khusus FG tertentu |
| method | varchar(20) | NOT NULL | PROGRESIF (Graduated Tier) \| ALL_UNIT (Flat Volume) |
| min_margin_pct | numeric(5,2) | NOT NULL | Margin minimum untuk Floor Price = HPP x (1 + margin); harus &lt;= standard_margin_pct |
| tiers | jsonb | NOT NULL | Array JSON lapisan tier dalam satuan dasar (PCS): [{"tier_order":1,"min_qty":0,"max_qty":1000,"discount_pct":0}, ...]; dievaluasi terhadap sales_order_items.qty_ordered_base agar adil lintas Pack/Dus/Karton/Pallet |
| is_active | boolean | NOT NULL, DEFAULT true | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: method IN ('PROGRESIF','ALL_UNIT') |
| (constraint) | - | CHECK | Aturan: min_margin_pct >= 0 |
| (constraint) | - | CHECK | Aturan: jsonb_typeof(tiers) = 'array' AND jsonb_array_length(tiers) > 0 |

2.3 reject_price_schemes

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| item_id | integer | FK -> items.id, NOT NULL | Item FG khusus penjualan stok WH-DEFECT Siap Jual Reject |
| reject_price | numeric(15,2) | NOT NULL | Harga khusus Reject per 1 satuan dasar (PCS), dikalikan conversion_factor_snapshot bila dijual per Pack/Dus/Karton/Pallet (FR-D1-04, BR-15c) |
| is_active | boolean | NOT NULL, DEFAULT true | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: reject_price > 0 |

2.4 sales_orders

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| so_number | varchar(30) | UNIQUE, NOT NULL | SO-YYYYMM-XXXX atau SO-REJ-YYYYMM-XXXX |
| so_type | varchar(15) | NOT NULL | REGULER \| REJECT |
| customer_id | integer | FK -> customers.id, NOT NULL | - |
| so_date | date | NOT NULL, DEFAULT current_date | - |
| status | varchar(25) | NOT NULL, DEFAULT 'Draft' | Draft \| Submitted \| Pending Approval \| Approved \| Partially Delivered \| Fully Delivered |
| hpp_zone | varchar(15) | - | AMAN \| PERINGATAN \| BAHAYA (NULL untuk SO-REJ) |
| gross_amount | numeric(15,2) | NOT NULL, DEFAULT 0 | - |
| total_discount_amount | numeric(15,2) | NOT NULL, DEFAULT 0 | - |
| net_amount | numeric(15,2) | NOT NULL, DEFAULT 0 | - |
| revision_notes | text | - | Wajib diisi saat Manager SO mengembalikan ke Draft (FR-D1-09) |
| approval_level | varchar(12) | - | AUTO \| MANAGER_SO \| DIREKSI (tingkat approval berdasarkan zona HPP, tunggakan, & batas kredit) |
| approval_reasons | jsonb | - | Array JSON alasan approval, mis. ["ZONA_PERINGATAN","TUNGGAKAN","LEBIH_BATAS_KREDIT"] |
| non_profit_reason | varchar(25) | - | Wajib bila hpp_zone = BAHAYA dan status &lt;> Draft: SAMPEL \| PROMO \| MENDEKATI_KEDALUWARSA \| CUSTOMER_STRATEGIS \| LAINNYA |
| non_profit_notes | text | - | Catatan penjelasan tambahan untuk penjualan non-profit / di bawah HPP |
| credit_limit_snapshot | numeric(15,2) | - | Snapshot customers.credit_limit saat SO diajukan |
| credit_exposure_snapshot | numeric(15,2) | - | Snapshot total eksposur piutang berjalan + nilai SO saat diajukan |
| arrears_amount_snapshot | numeric(15,2) | NOT NULL, DEFAULT 0 | Snapshot nilai tunggakan DO lewat jatuh tempo saat SO diajukan |
| required_guarantee_amount | numeric(15,2) | NOT NULL, DEFAULT 0 | Nilai jaminan minimum yang dibutuhkan untuk menutup kelebihan batas kredit |
| settlement_option | varchar(10) | - | LUNAS_DULU \| JAMINAN |
| guarantee_type | varchar(20) | - | DP (uang muka sebagai jaminan kelebihan batas kredit) |
| guarantee_value | numeric(15,2) | - | Nominal jaminan DP |
| guarantee_doc_number | varchar(50) | - | Nomor referensi bukti jaminan DP |
| guarantee_due_date | date | - | Tanggal jatuh tempo jaminan |
| guarantee_status | varchar(15) | - | AKTIF \| DICAIRKAN \| DIKEMBALIKAN |
| guarantee_notes | text | - | - |
| pdf_path | varchar(255) | - | Path arsip PDF resmi dokumen terverifikasi |
| pdf_sha256 | char(64) | - | Hash SHA-256 file PDF resmi untuk verifikasi keaslian dokumen |
| pdf_issued_at | timestamptz | - | Waktu penerbitan arsip PDF resmi |
| pdf_issued_by | integer | FK -> users.id | FK ke users.id — penerbit arsip PDF resmi |
| pdf_data_fingerprint | char(64) | - | Hash SHA-256 fingerprint data dokumen saat PDF diterbitkan |
| created_by | integer | FK -> users.id, NOT NULL | - |
| approved_by | integer | FK -> users.id | Diisi Manager Sales atau Direksi/Manajemen saat Approved (UC-08) |
| approved_at | timestamptz | - | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: so_type IN ('REGULER','REJECT') |
| (constraint) | - | CHECK | Aturan: status IN ('Draft','Submitted','Pending Approval','Approved','Partially Delivered','Fully Delivered') |
| (constraint) | - | CHECK | Aturan: hpp_zone IS NULL OR hpp_zone IN ('AMAN','PERINGATAN','BAHAYA') |
| (constraint) | - | CHECK | Aturan: gross_amount >= 0 AND total_discount_amount >= 0 AND net_amount >= 0 |
| (constraint) | - | CHECK | Aturan: approval_level IS NULL OR approval_level IN ('AUTO','MANAGER_SO','DIREKSI') |
| (constraint) | - | CHECK | Aturan: approval_reasons IS NULL OR jsonb_typeof(approval_reasons) = 'array' |
| (constraint) | - | CHECK | Aturan: non_profit_reason IS NULL OR non_profit_reason IN ('SAMPEL','PROMO','MENDEKATI_KEDALUWARSA','CUSTOMER_STRATEGIS','LAINNYA') |
| (constraint) | - | CHECK | Aturan: hpp_zone IS DISTINCT FROM 'BAHAYA' OR status = 'Draft' OR non_profit_reason IS NOT NULL |
| (constraint) | - | CHECK | Aturan: arrears_amount_snapshot >= 0 AND required_guarantee_amount >= 0 |
| (constraint) | - | CHECK | Aturan: settlement_option IS NULL OR settlement_option IN ('LUNAS_DULU','JAMINAN') |
| (constraint) | - | CHECK | Aturan: guarantee_type IS NULL OR guarantee_type IN ('DP') |
| (constraint) | - | CHECK | Aturan: guarantee_status IS NULL OR guarantee_status IN ('AKTIF','DICAIRKAN','DIKEMBALIKAN') |
| (constraint) | - | CHECK | Aturan: settlement_option IS DISTINCT FROM 'JAMINAN' OR (guarantee_type IS NOT NULL AND guarantee_value > 0 AND guarantee_status IS NOT NULL) |

2.5 sales_order_items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| sales_order_id | integer | FK -> sales_orders.id, NOT NULL | - |
| item_id | integer | FK -> items.id, NOT NULL | - |
| unit_id | integer | FK -> units.id, NOT NULL | Satuan pesanan pilihan customer (PCS, PACK, DUS, KARTON, PALLET) dari item_unit_conversions |
| conversion_factor_snapshot | numeric(15,4) | NOT NULL, DEFAULT 1 | Snapshot faktor konversi ke satuan dasar item (mis. 1 Dus = 40 PCS, 1 Pallet = 800 PCS) saat SO dibuat |
| qty_ordered | numeric(15,4) | NOT NULL | Kuantitas pesanan dalam satuan unit_id (> 0, VAL-036) |
| qty_ordered_base | numeric(15,4) | NOT NULL | Kuantitas pesanan dalam satuan dasar = qty_ordered x conversion_factor_snapshot (untuk tier diskon & target PRO D3) |
| qty_delivered | numeric(15,4) | NOT NULL, DEFAULT 0 | Kuantitas terkirim dalam satuan unit_id; diperbarui via Service/API D2/D4; turun saat Return Receipt |
| qty_delivered_base | numeric(15,4) | NOT NULL, DEFAULT 0 | Kuantitas terkirim dalam satuan dasar (PCS) yang sinkron dengan mutasi DO_OUT D2 |
| base_unit_price | numeric(15,2) | NOT NULL | Snapshot Harga Jual Normal per satuan pesanan (unit_id) = (Estimasi HPP dasar x conversion_factor_snapshot) x (1 + Margin Standar) untuk SO Reguler, atau (Harga Reject dasar x conversion_factor_snapshot) untuk SO-REJ (FR-D1-05, VAL-037) |
| standard_margin_pct_snapshot | numeric(5,2) | - | Snapshot Margin Jual Standar (%) saat SO Reguler dibuat (NULL untuk SO-REJ) |
| tiered_discount_amount | numeric(15,2) | NOT NULL, DEFAULT 0 | Dihitung dari discount_schemes.tiers berdasarkan qty_ordered_base (PCS) |
| net_unit_price | numeric(15,2) | NOT NULL | Harga Netto Akhir per satuan pesanan (unit_id) setelah diskon bertingkat |
| subtotal_net | numeric(15,2) | NOT NULL | - |
| estimated_hpp_unit_snapshot | numeric(15,2) | - | Snapshot estimasi HPP per satuan pesanan (Estimasi HPP dasar x conversion_factor_snapshot) saat kalkulasi harga & validasi 3 Zona |
| floor_price_snapshot | numeric(15,2) | - | Snapshot Floor Price per satuan pesanan = estimated_hpp_unit_snapshot x (1 + Margin Minimum) |
| hpp_zone | varchar(15) | - | AMAN \| PERINGATAN \| BAHAYA |
| selling_price_id | integer | FK -> item_selling_prices.id | Ref ke item_selling_prices (Margin Jual Standar) saat SO Reguler dibuat |
| discount_scheme_id | integer | FK -> discount_schemes.id | - |
| reject_price_scheme_id | integer | FK -> reject_price_schemes.id | Ref ke reject_price_schemes saat SO-REJ dibuat |
| (constraint) | - | UNIQUE (sales_order_id, item_id, unit_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: conversion_factor_snapshot > 0 |
| (constraint) | - | CHECK | Aturan: qty_ordered > 0 AND qty_ordered_base > 0 |
| (constraint) | - | CHECK | Aturan: qty_delivered >= 0 AND qty_delivered &lt;= qty_ordered |
| (constraint) | - | CHECK | Aturan: qty_delivered_base >= 0 AND qty_delivered_base &lt;= qty_ordered_base |
| (constraint) | - | CHECK | Aturan: base_unit_price > 0 AND net_unit_price > 0 |
| (constraint) | - | CHECK | Aturan: standard_margin_pct_snapshot IS NULL OR standard_margin_pct_snapshot > 0 |
| (constraint) | - | CHECK | Aturan: hpp_zone IS NULL OR hpp_zone IN ('AMAN','PERINGATAN','BAHAYA') |

2.6 sales_returns

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| return_number | varchar(30) | UNIQUE, NOT NULL | Format RET-YYYYMM-XXXX |
| delivery_order_id | integer | FK -> delivery_orders.id (logis), NOT NULL | Ref lintas domain ke D4 delivery_orders (harus Diterima) |
| sales_order_id | integer | FK -> sales_orders.id, NOT NULL | - |
| status | varchar(30) | NOT NULL, DEFAULT 'Pending QC' | Pending QC \| Cancelled \| Verified Defect \| Approved \| Replacement In Progress \| Completed |
| do_received_at_snapshot | timestamptz | NOT NULL | Salinan do.received_at untuk validasi SLA &lt;= 24 jam di Service Layer aplikasi (VAL-048, BR-22a) |
| submitted_at | timestamptz | NOT NULL, DEFAULT now() | - |
| claim_notes | text | - | Keluhan customer, tanpa unggah foto/video (BR-22b) |
| exception_notes | text | - | Catatan pengecualian kebijakan retur (mis. di bawah minimal order qty) bila disetujui Manager SO |
| ir_evidence_id | integer | FK -> inspection_reports.id (logis) | Ref lintas domain ke D4 inspection_reports historis sebagai bukti verifikasi |
| qc_verification_notes | text | - | Wajib diisi QC saat verifikasi (VAL-107) |
| qc_verified_by | integer | FK -> users.id | - |
| qc_verified_at | timestamptz | - | - |
| approved_by | integer | FK -> users.id | Manager Sales ACC saat status Verified Defect -> Approved (UC-10) |
| approved_at | timestamptz | - | - |
| pdf_path | varchar(255) | - | Path arsip PDF resmi dokumen terverifikasi |
| pdf_sha256 | char(64) | - | Hash SHA-256 file PDF resmi untuk verifikasi keaslian dokumen |
| pdf_issued_at | timestamptz | - | Waktu penerbitan arsip PDF resmi |
| pdf_issued_by | integer | FK -> users.id | FK ke users.id — penerbit arsip PDF resmi |
| pdf_data_fingerprint | char(64) | - | Hash SHA-256 fingerprint data dokumen saat PDF diterbitkan |
| created_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: status IN ('Pending QC','Cancelled','Verified Defect','Approved','Replacement In Progress','Completed') |

2.7 sales_return_items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| sales_return_id | integer | FK -> sales_returns.id, NOT NULL | - |
| delivery_order_item_id | integer | FK -> delivery_order_items.id (logis), NOT NULL | Ref lintas domain ke D4 delivery_order_items agar item & qty retur divalidasi langsung terhadap barang yang diterima pada DO (FR-D1-11, VAL-049) |
| sales_order_item_id | integer | FK -> sales_order_items.id, NOT NULL | - |
| item_id | integer | FK -> items.id, NOT NULL | - |
| unit_id | integer | FK -> units.id, NOT NULL | Satuan klaim retur (mengikuti satuan DO acuan atau satuan ekuivalen pada item_unit_conversions) |
| conversion_factor_snapshot | numeric(15,4) | NOT NULL, DEFAULT 1 | Snapshot faktor konversi ke satuan dasar (PCS) saat pengajuan retur dibuat |
| qty_return | numeric(15,4) | NOT NULL | Kuantitas retur dalam satuan unit_id (> 0 dan &lt;= sisa qty yang diterima pada DO acuan, VAL-049) |
| qty_return_base | numeric(15,4) | NOT NULL | Kuantitas retur ekuivalen dalam satuan dasar (qty_return x conversion_factor_snapshot) untuk Return Receipt D2 & PRO Tambahan D3 |
| exceeds_qty_limit | boolean | NOT NULL, DEFAULT false | Penanda jika qty klaim retur melebihi batas kuota retur standar |
| below_min_order_qty | boolean | NOT NULL, DEFAULT false | Penanda jika pesanan awal di bawah minimal order qty untuk retur standar |
| qty_received_defect | numeric(15,4) | NOT NULL, DEFAULT 0 | Diisi dalam satuan unit_id setelah Return Receipt D2 |
| qty_received_defect_base | numeric(15,4) | NOT NULL, DEFAULT 0 | Diisi dalam satuan dasar (PCS) setelah Return Receipt D2 |
| qty_replaced | numeric(15,4) | NOT NULL, DEFAULT 0 | Diisi dalam satuan unit_id setelah DO Pengganti terkirim |
| qty_replaced_base | numeric(15,4) | NOT NULL, DEFAULT 0 | Diisi dalam satuan dasar (PCS) setelah DO Pengganti terkirim |
| (constraint) | - | UNIQUE (sales_return_id, sales_order_item_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: conversion_factor_snapshot > 0 |
| (constraint) | - | CHECK | Aturan: qty_return > 0 AND qty_return_base > 0 |
| (constraint) | - | CHECK | Aturan: qty_received_defect >= 0 AND qty_received_defect &lt;= qty_return |
| (constraint) | - | CHECK | Aturan: qty_received_defect_base >= 0 AND qty_received_defect_base &lt;= qty_return_base |
| (constraint) | - | CHECK | Aturan: qty_replaced >= 0 AND qty_replaced &lt;= qty_received_defect |
| (constraint) | - | CHECK | Aturan: qty_replaced_base >= 0 AND qty_replaced_base &lt;= qty_received_defect_base |

2.8 payment_confirmations

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| customer_id | integer | FK -> customers.id, NOT NULL | Customer pemilik pembayaran |
| sales_order_id | integer | FK -> sales_orders.id | Wajib terisi bila payment_type = DP |
| delivery_order_id | integer | FK -> delivery_orders.id (logis) | Ref lintas domain ke D4 delivery_orders; wajib terisi bila payment_type = PELUNASAN_DO |
| payment_type | varchar(20) | NOT NULL | PELUNASAN_DO \| DP |
| payment_method | varchar(20) | NOT NULL | TRANSFER \| TUNAI \| GIRO \| LAINNYA |
| amount | numeric(15,2) | NOT NULL | Nominal pembayaran yang dikonfirmasi |
| payment_date | date | NOT NULL | Tanggal pembayaran |
| payment_reference | varchar(80) | UNIQUE, NOT NULL | Nomor referensi bukti bayar unik |
| proof_path | varchar(255) | - | Wajib terisi bila payment_method = TRANSFER |
| proof_original_name | varchar(255) | - | Nama asli berkas bukti pembayaran |
| proof_mime_type | varchar(100) | - | Tipe MIME berkas bukti pembayaran |
| proof_size_bytes | integer | - | Ukuran berkas bukti pembayaran dalam byte |
| status | varchar(20) | NOT NULL, DEFAULT 'CONFIRMED' | CONFIRMED \| REFUNDED |
| notes | text | - | Catatan konfirmasi pembayaran |
| confirmed_by | integer | FK -> users.id, NOT NULL | Sales Staff yang mengonfirmasi pembayaran |
| confirmed_at | timestamptz | NOT NULL, DEFAULT now() | Waktu pembayaran dikonfirmasi |
| refunded_by | integer | FK -> users.id | Pengguna yang mencatat refund |
| refunded_at | timestamptz | - | Waktu refund dicatat |
| refund_notes | text | - | Catatan refund |
| created_at | timestamptz | NOT NULL, DEFAULT now() | Waktu baris dibuat |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | Waktu baris terakhir diubah |
| (index) | - | INDEX customer_id, sales_order_id, delivery_order_id, (payment_type, status) | Index pencarian konfirmasi pembayaran |
| (constraint) | - | CHECK | Aturan: payment_type IN ('PELUNASAN_DO','DP') |
| (constraint) | - | CHECK | Aturan: payment_method IN ('TRANSFER','TUNAI','GIRO','LAINNYA') |
| (constraint) | - | CHECK | Aturan: amount > 0 |
| (constraint) | - | CHECK | Aturan: status IN ('CONFIRMED','REFUNDED') |
| (constraint) | - | CHECK | Aturan: (payment_type = 'DP' AND sales_order_id IS NOT NULL) OR (payment_type = 'PELUNASAN_DO' AND delivery_order_id IS NOT NULL) |
| (constraint) | - | CHECK | Aturan: payment_method &lt;> 'TRANSFER' OR proof_path IS NOT NULL |

3. Domain D2: Warehouse & Inventory (14 Tabel)

3.1 warehouses

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| code | varchar(20) | UNIQUE, NOT NULL | WH-RM \| WH-PROD \| WH-FG \| WH-DEFECT |
| name | varchar(100) | NOT NULL | - |
| is_active | boolean | NOT NULL, DEFAULT true | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |

3.2 warehouse_locations

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| warehouse_id | integer | FK -> warehouses.id, NOT NULL | - |
| code | varchar(30) | UNIQUE, NOT NULL | Kode lokasi unik (VAL-020) |
| name | varchar(100) | NOT NULL | - |
| is_active | boolean | NOT NULL, DEFAULT true | Tidak dapat dinonaktifkan bila saldo > 0 (VAL-022) |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |

3.3 batches

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| batch_number | varchar(40) | UNIQUE, NOT NULL | Nomor Batch/Lot unik otomatis (FR-D2-02) |
| item_id | integer | FK -> items.id, NOT NULL | Hanya item fisik inventori (RM/FG/QC_CONSUMABLE); dilarang item_type = JASA |
| source_type | varchar(20) | NOT NULL | RECEIVING_RM \| IR_RECEIPT \| RETURN_RECEIPT |
| expired_date | date | NOT NULL | Wajib untuk klasifikasi Aktif/Near-Expiry (&lt;=14h)/Expired & FEFO bahan baku (WH-RM & sisa WH-PROD) serta masa simpan kemasan FG/Retur |
| reject_disposition | varchar(25) | NOT NULL, DEFAULT 'NONE' | NONE \| SIAP_JUAL_REJECT (diubah setelah disposisi QC UC-22/23) |
| pro_id | integer | FK -> production_orders.id | Ref fisik ke D3 production_orders untuk batch produksi FG/Reject (fk_batches_pro di Migrasi 000006) |
| parent_batch_id | integer | FK -> batches.id | Self-ref ke batch induk (khusus sub-batch REJECT turunan batch GOOD) |
| batch_kind | varchar(15) | NOT NULL, DEFAULT 'STANDARD' | STANDARD \| GOOD \| REJECT |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: source_type IN ('RECEIVING_RM','IR_RECEIPT','RETURN_RECEIPT') |
| (constraint) | - | CHECK | Aturan: reject_disposition IN ('NONE','SIAP_JUAL_REJECT') |
| (constraint) | - | CHECK | Aturan: batch_kind IN ('STANDARD','GOOD','REJECT') |

3.4 rm_receivings

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| receiving_number | varchar(30) | UNIQUE, NOT NULL | RCV-YYYYMM-XXXX |
| supplier_type | varchar(20) | NOT NULL, DEFAULT 'PERUSAHAAN' | PERUSAHAAN (wajib isi supplier_doc_ref) \| UMKM (Toko Kelontong / UMKM tanpa dokumen supplier) |
| supplier_doc_ref | varchar(100) | - | Referensi dokumen supplier; wajib diisi bila supplier_type = PERUSAHAAN, dan dikosongkan (NULL) bila supplier_type = UMKM; mandiri tanpa PO (FR-D2-02) |
| receipt_date | date | NOT NULL, DEFAULT current_date | - |
| warehouse_id | integer | FK -> warehouses.id, NOT NULL | Wajib WH-RM (VAL-078) |
| notes | text | - | - |
| idempotency_key | varchar(80) | UNIQUE | Pencegahan double-submit (NFR-INT-02) |
| created_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: supplier_type IN ('PERUSAHAAN','UMKM') |
| (constraint) | - | CHECK | Aturan: supplier_type &lt;> 'PERUSAHAAN' OR (supplier_doc_ref IS NOT NULL AND btrim(supplier_doc_ref) &lt;> '') |
| (constraint) | - | CHECK | Aturan: supplier_type &lt;> 'UMKM' OR supplier_doc_ref IS NULL |

3.5 rm_receiving_items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| rm_receiving_id | integer | FK -> rm_receivings.id, NOT NULL | - |
| item_id | integer | FK -> items.id, NOT NULL | Harus item_type = RM (item JASA ditolak masuk gudang) |
| location_id | integer | FK -> warehouse_locations.id, NOT NULL | - |
| batch_id | integer | FK -> batches.id, UNIQUE, NOT NULL | 1 baris penerimaan menghasilkan 1 Batch/Lot unik |
| qty_received | numeric(15,4) | NOT NULL | - |
| expired_date | date | NOT NULL | Wajib > receipt_date (VAL-080) |
| (constraint) | - | CHECK | Aturan: qty_received > 0 |

3.6 spbb_documents

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| spbb_number | varchar(30) | UNIQUE, NOT NULL | SPBB-YYYYMM-XXXX |
| spbb_type | varchar(15) | NOT NULL | AWAL \| LANJUTAN |
| pro_id | integer | FK -> production_orders.id (logis), NOT NULL | Ref lintas domain ke D3 production_orders |
| wo_id | integer | FK -> work_orders.id (logis), NOT NULL | Ref lintas domain ke D3 work_orders (L1/L2/L3) |
| parent_spbb_id | integer | FK -> spbb_documents.id | Self-ref wajib ke SPBB Awal bila spbb_type = LANJUTAN (BR-17) |
| status | varchar(15) | NOT NULL, DEFAULT 'Requested' | Requested \| Posted |
| request_notes | text | - | Wajib untuk SPBB Lanjutan: alasan bahan yang sudah dilebihkan di Master BOM sudah habis (UC-13) |
| idempotency_key | varchar(80) | UNIQUE | Anti double-posting (NFR-INT-02) |
| requested_by | integer | FK -> users.id, NOT NULL | - |
| posted_by | integer | FK -> users.id | - |
| posted_at | timestamptz | - | - |
| pdf_path | varchar(255) | - | Path arsip PDF resmi dokumen terverifikasi |
| pdf_sha256 | char(64) | - | Hash SHA-256 file PDF resmi untuk verifikasi keaslian dokumen |
| pdf_issued_at | timestamptz | - | Waktu penerbitan arsip PDF resmi |
| pdf_issued_by | integer | FK -> users.id | FK ke users.id — penerbit arsip PDF resmi |
| pdf_data_fingerprint | char(64) | - | Hash SHA-256 fingerprint data dokumen saat PDF diterbitkan |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: spbb_type IN ('AWAL','LANJUTAN') |
| (constraint) | - | CHECK | Aturan: status IN ('Requested','Posted') |
| (constraint) | - | CHECK | Aturan: spbb_type &lt;> 'LANJUTAN' OR parent_spbb_id IS NOT NULL |
| (constraint) | - | CHECK | Aturan: spbb_type &lt;> 'LANJUTAN' OR (request_notes IS NOT NULL AND btrim(request_notes) &lt;> '') |

3.7 spbb_items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| spbb_id | integer | FK -> spbb_documents.id, NOT NULL | - |
| item_id | integer | FK -> items.id, NOT NULL | Hanya item_type = RM atau QC_CONSUMABLE (dilarang JASA) |
| batch_id | integer | FK -> batches.id | Diisi saat posting FEFO; 1 item dapat split ke beberapa batch (FR-D2-07) |
| source_location_id | integer | FK -> warehouse_locations.id | Lokasi asal di WH-RM |
| dest_location_id | integer | FK -> warehouse_locations.id | Lokasi tujuan di WH-PROD |
| qty_requested | numeric(15,4) | NOT NULL | Netto kebutuhan dari WH-RM = qty_required - qty_from_wh_prod (> 0) |
| qty_issued | numeric(15,4) | NOT NULL, DEFAULT 0 | - |
| standard_cost_snapshot | numeric(15,2) | NOT NULL, DEFAULT 0 | Snapshot biaya RM dari item_standard_costs untuk akumulasi HPP SPBB Lanjutan (BR-17) |
| (constraint) | - | CHECK | Aturan: qty_requested > 0 |
| (constraint) | - | CHECK | Aturan: qty_issued >= 0 |

3.8 ir_receipts

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| ir_receipt_number | varchar(30) | UNIQUE, NOT NULL | IRR-RCV-YYYYMM-XXXX |
| inspection_report_id | integer | FK -> inspection_reports.id (logis), NOT NULL | Ref lintas domain ke D4 inspection_reports |
| hold_resolution_id | integer | FK -> ir_hold_resolutions.id (logis), UNIQUE | NULL = posting awal IR; terisi = posting hasil penyelesaian Hold (UC-22) |
| receipt_date | date | NOT NULL, DEFAULT current_date | - |
| idempotency_key | varchar(80) | UNIQUE | Anti double-posting (VAL-086) |
| posted_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |

3.9 ir_receipt_items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| ir_receipt_id | integer | FK -> ir_receipts.id, NOT NULL | - |
| item_id | integer | FK -> items.id, NOT NULL | Item FG hasil produksi |
| qc_category | varchar(15) | NOT NULL | ACCEPTED (WH-FG) \| REJECTED (WH-DEFECT); Hold tidak pernah diposting |
| sales_order_id | integer | FK -> sales_orders.id (logis) | Wajib untuk ACCEPTED agar terkunci per so_id (FR-D2-09, FR-D2-10) |
| warehouse_id | integer | FK -> warehouses.id, NOT NULL | - |
| location_id | integer | FK -> warehouse_locations.id, NOT NULL | - |
| batch_id | integer | FK -> batches.id, NOT NULL | - |
| qty_received | numeric(15,4) | NOT NULL | Dalam satuan dasar (PCS) |
| expired_date | date | NOT NULL | Wajib > receipt_date (VAL-087) |
| (constraint) | - | CHECK | Aturan: qc_category IN ('ACCEPTED','REJECTED') |
| (constraint) | - | CHECK | Aturan: qc_category &lt;> 'REJECTED' OR sales_order_id IS NULL |
| (constraint) | - | CHECK | Aturan: qty_received > 0 |

3.10 return_receipts

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| rr_number | varchar(30) | UNIQUE, NOT NULL | Format RR-YYYYMM-XXXX (FR-D2-11) |
| sales_return_id | integer | FK -> sales_returns.id (logis), UNIQUE, NOT NULL | Ref lintas domain ke D1 sales_returns (Approved, anti posting ganda) |
| receipt_date | date | NOT NULL, DEFAULT current_date | - |
| warehouse_id | integer | FK -> warehouses.id, NOT NULL | Dikunci hanya WH-DEFECT (VAL-090) |
| notes | text | - | - |
| idempotency_key | varchar(80) | UNIQUE | - |
| posted_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |

3.11 return_receipt_items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| return_receipt_id | integer | FK -> return_receipts.id, NOT NULL | - |
| sales_return_item_id | integer | FK -> sales_return_items.id (logis), NOT NULL | Ref lintas domain ke D1 sales_return_items |
| item_id | integer | FK -> items.id, NOT NULL | - |
| location_id | integer | FK -> warehouse_locations.id, NOT NULL | - |
| source_batch_id | integer | FK -> batches.id | Ref ke batch asal pengiriman DO (dari do_dispatch_allocations) untuk penelusuran mutu & default expired_date |
| batch_id | integer | FK -> batches.id, NOT NULL | Batch/Lot baru (source_type = RETURN_RECEIPT) yang masuk ke WH-DEFECT |
| qty_received | numeric(15,4) | NOT NULL | Dalam satuan dasar (PCS): > 0 dan &lt;= sales_return_items.qty_return_base (VAL-089) |
| expired_date | date | NOT NULL | Wajib diisi (diambil dari source_batch_id atau kemasan fisik retur) agar insert ke batches.expired_date NOT NULL selalu valid |
| (constraint) | - | CHECK | Aturan: qty_received > 0 |

3.12 do_dispatch_allocations

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| delivery_order_id | integer | FK -> delivery_orders.id (logis), NOT NULL | Ref lintas domain ke D4 delivery_orders |
| delivery_order_item_id | integer | FK -> delivery_order_items.id (logis), NOT NULL | Ref lintas domain ke D4 delivery_order_items |
| item_id | integer | FK -> items.id, NOT NULL | - |
| warehouse_id | integer | FK -> warehouses.id, NOT NULL | WH-FG (DO Reguler/Pengganti) atau WH-DEFECT (DO-REJ) |
| location_id | integer | FK -> warehouse_locations.id, NOT NULL | Rak asal pengambilan barang saat Barang Keluar DO (UC-19) |
| batch_id | integer | FK -> batches.id, NOT NULL | Batch/Lot spesifik yang diambil (mendukung split batch & traceability klaim retur ke batch/IR asal) |
| sales_order_id | integer | FK -> sales_orders.id (logis) | Wajib NOT NULL untuk pengambilan WH-FG (kunci alokasi so_id); NULL untuk DO-REJ dari WH-DEFECT |
| qty_picked | numeric(15,4) | NOT NULL | Dalam satuan dasar (PCS): total SUM(qty_picked) per delivery_order_item_id = delivery_order_items.qty_delivered_base |
| dispatched_by | integer | FK -> users.id, NOT NULL | - |
| dispatched_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | UNIQUE (delivery_order_item_id, location_id, batch_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: qty_picked > 0 |

3.13 stock_balances

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | bigint | PK | - |
| item_id | integer | FK -> items.id, NOT NULL | - |
| warehouse_id | integer | FK -> warehouses.id, NOT NULL | - |
| location_id | integer | FK -> warehouse_locations.id, NOT NULL | - |
| batch_id | integer | FK -> batches.id, NOT NULL | - |
| sales_order_id | integer | FK -> sales_orders.id (logis) | Wajib NOT NULL untuk WH-FG; NULL khusus WH-RM, WH-PROD (termasuk sisa bahan bebas), dan WH-DEFECT |
| qty_on_hand | numeric(15,4) | NOT NULL, DEFAULT 0 | Saldo real-time terkini dalam satuan dasar (PCS/KG); dikunci SELECT ... FOR UPDATE saat posting mutasi agar anti race condition & anti saldo minus |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | UNIQUE (item_id, warehouse_id, location_id, batch_id, sales_order_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: qty_on_hand >= 0 |

3.14 stock_ledger

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | bigint | PK | - |
| movement_type | varchar(10) | NOT NULL | IN \| OUT |
| item_id | integer | FK -> items.id, NOT NULL | - |
| warehouse_id | integer | FK -> warehouses.id, NOT NULL | - |
| location_id | integer | FK -> warehouse_locations.id, NOT NULL | - |
| batch_id | integer | FK -> batches.id, NOT NULL | - |
| sales_order_id | integer | FK -> sales_orders.id (logis) | Wajib terisi (NOT NULL) untuk seluruh mutasi di WH-FG; NULL khusus WH-RM, WH-PROD, dan WH-DEFECT (FR-D2-03) |
| qty_change | numeric(15,4) | NOT NULL | Dalam satuan dasar (+ untuk IN, - untuk OUT); SUM(qty_change) selalu sama dengan stock_balances.qty_on_hand |
| reference_type | varchar(30) | NOT NULL | RECEIVING_RM \| SPBB_OUT_RM \| SPBB_IN_PROD \| PROD_CONSUME \| QC_CONSUME \| IR_RECEIPT \| RETURN_RECEIPT \| DO_OUT |
| reference_id | integer | NOT NULL | - |
| reference_number | varchar(40) | NOT NULL | - |
| notes | varchar(255) | - | - |
| created_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: movement_type IN ('IN','OUT') |
| (constraint) | - | CHECK | Aturan: qty_change &lt;> 0 |
| (constraint) | - | CHECK | Aturan: movement_type &lt;> 'IN' OR qty_change > 0 |
| (constraint) | - | CHECK | Aturan: movement_type &lt;> 'OUT' OR qty_change &lt; 0 |

4. Domain D3: Production (9 Tabel)

4.1 item_standard_costs

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| item_id | integer | FK -> items.id, NOT NULL | Item bahan baku (item_type = RM), utilitas/jasa (item_type = JASA: listrik, air, gas), maupun consumable QC (item_type = QC_CONSUMABLE) dari tabel items |
| standard_cost | numeric(15,2) | NOT NULL | Harga/tarif standar per 1 satuan dasar item untuk rumus HPP & Estimasi HPP D3 (UC-06, FR-D3-08) |
| effective_date | date | NOT NULL, DEFAULT current_date | - |
| is_active | boolean | NOT NULL, DEFAULT true | Hanya 1 harga standar aktif per item (partial unique index di migration) |
| created_by | integer | FK -> users.id, NOT NULL | - |
| updated_by | integer | FK -> users.id | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: standard_cost >= 0 |

4.2 bom_headers

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| item_fg_id | integer | FK -> items.id, NOT NULL | Item FG pemilik resep dalam satuan dasar (FR-D3-01) |
| version | integer | NOT NULL, DEFAULT 1 | - |
| is_active | boolean | NOT NULL, DEFAULT true | Hanya 1 BOM aktif per FG |
| status | varchar(20) | NOT NULL, DEFAULT 'BELUM_DEFAULT' | BELUM_DEFAULT \| ACTIVE \| INACTIVE |
| notes | text | - | - |
| created_by | integer | FK -> users.id, NOT NULL | - |
| updated_by | integer | FK -> users.id | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | UNIQUE (item_fg_id, version) | Kombinasi kolom harus unik. |

4.3 bom_levels

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| bom_header_id | integer | FK -> bom_headers.id, NOT NULL | - |
| level_no | smallint | NOT NULL | 1 = Penggorengan, 2 = Pembumbuan, 3 = Pengemasan |
| level_name | varchar(50) | NOT NULL | - |
| overhead_utility_rate | numeric(15,2) | NOT NULL, DEFAULT 0 | Total tarif Overhead Utilitas per unit dasar FG pada level ini (tanpa tenaga kerja, FR-D3-02) |
| (constraint) | - | UNIQUE (bom_header_id, level_no) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: level_no IN (1, 2, 3) |
| (constraint) | - | CHECK | Aturan: overhead_utility_rate >= 0 |

4.4 bom_items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| bom_level_id | integer | FK -> bom_levels.id, NOT NULL | - |
| item_id | integer | FK -> items.id, NOT NULL | Komponen resep dari tabel items pada Level 1-3: RM (bahan baku fisik), JASA (listrik/air/gas), atau QC_CONSUMABLE (perlengkapan QC) |
| qty_per_unit | numeric(15,4) | NOT NULL | Takaran RM/JASA per unit FG, atau takaran standar tetap QC_CONSUMABLE per inspeksi/batch (> 0, VAL-030) |
| usage_basis | varchar(20) | NOT NULL, DEFAULT 'PER_UNIT' | PER_UNIT (wajib untuk RM & JASA) \| PER_INSPECTION \| PER_BATCH (wajib untuk QC_CONSUMABLE) |
| reserve_pct | numeric(5,2) | NOT NULL, DEFAULT 0 | Persentase cadangan rework bahan baku per unit |
| qty_reserve_per_unit | numeric(15,4) | NOT NULL, DEFAULT 0 | Qty cadangan rework per 1 unit dasar FG (atau cadangan pemeriksaan ulang QC_CONSUMABLE) |
| (constraint) | - | UNIQUE (bom_level_id, item_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: qty_per_unit > 0 |
| (constraint) | - | CHECK | Aturan: usage_basis IN ('PER_UNIT','PER_INSPECTION','PER_BATCH') |
| (constraint) | - | CHECK | Aturan: reserve_pct >= 0 AND qty_reserve_per_unit >= 0 |

4.5 production_orders

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| pro_number | varchar(30) | UNIQUE, NOT NULL | PRO-YYYYMM-XXXX |
| pro_type | varchar(20) | NOT NULL | TUNGGAL \| KONSOLIDASI \| TAMBAHAN_RETUR |
| item_fg_id | integer | FK -> items.id, NOT NULL | - |
| bom_header_id | integer | FK -> bom_headers.id, NOT NULL | Referensi Master BOM sumber snapshot |
| qty_target | numeric(15,4) | NOT NULL | Target produksi dalam satuan dasar (PCS); harus = SUM(pro_so_allocations.qty_allocated) (BR-08) |
| status | varchar(20) | NOT NULL, DEFAULT 'Draft' | Draft \| In Progress \| Completed |
| total_hpp_material | numeric(15,2) | NOT NULL, DEFAULT 0 | Akumulasi komponen RM pada wo_bom_snapshots L1-L3 (snapshot) |
| total_hpp_overhead | numeric(15,2) | NOT NULL, DEFAULT 0 | Akumulasi komponen JASA/utilitas pada wo_bom_snapshots L1-L3 (snapshot) |
| total_hpp_spbb_lanjutan | numeric(15,2) | NOT NULL, DEFAULT 0 | Akumulasi biaya RM dari SPBB Lanjutan (BR-17) |
| total_hpp_leftover_deduction | numeric(15,2) | NOT NULL, DEFAULT 0 | Pengurang HPP dari sisa bahan baku RM layak pakai di WH-PROD = SUM(qty_leftover x standard_cost_snapshot); wajib dicatat sebelum PRO Result dikunci |
| total_hpp | numeric(15,2) | NOT NULL, DEFAULT 0 | total_hpp_material + total_hpp_overhead + total_hpp_spbb_lanjutan - total_hpp_leftover_deduction (otomatis, tanpa input manual, BR-18e) |
| hpp_per_unit | numeric(15,2) | NOT NULL, DEFAULT 0 | Estimasi awal per satuan dasar (PCS): total_hpp / qty_target; saat PRO Result diinput, HPP per unit final pada pro_results dibagi qty_produced aktual |
| batch_number | varchar(40) | - | Nomor batch produksi induk unik (BTH-PRO-YYYYMM-XXXXXX); partial unique index uq_pro_batch_number WHERE batch_number IS NOT NULL |
| batch_started_at | timestamptz | - | Waktu nomor batch produksi induk mulai digunakan |
| pdf_path | varchar(255) | - | Path arsip PDF resmi dokumen terverifikasi |
| pdf_sha256 | char(64) | - | Hash SHA-256 file PDF resmi untuk verifikasi keaslian dokumen |
| pdf_issued_at | timestamptz | - | Waktu penerbitan arsip PDF resmi |
| pdf_issued_by | integer | FK -> users.id | FK ke users.id — penerbit arsip PDF resmi |
| pdf_data_fingerprint | char(64) | - | Hash SHA-256 fingerprint data dokumen saat PDF diterbitkan |
| created_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: batch_number IS NULL OR BTRIM(batch_number) &lt;> '' |
| (constraint) | - | CHECK | Aturan: pro_type IN ('TUNGGAL','KONSOLIDASI','TAMBAHAN_RETUR') |
| (constraint) | - | CHECK | Aturan: status IN ('Draft','In Progress','Completed') |
| (constraint) | - | CHECK | Aturan: qty_target > 0 |
| (constraint) | - | CHECK | Aturan: total_hpp_leftover_deduction >= 0 |
| (constraint) | - | CHECK | Aturan: total_hpp >= 0 AND hpp_per_unit >= 0 |
| (constraint) | - | CHECK | Aturan: total_hpp_material >= 0 AND total_hpp_overhead >= 0 AND total_hpp_spbb_lanjutan >= 0 |

4.6 pro_so_allocations

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| pro_id | integer | FK -> production_orders.id, NOT NULL | - |
| sales_order_id | integer | FK -> sales_orders.id (logis), NOT NULL | Ref lintas domain ke D1 sales_orders (Approved/Partially Delivered) |
| sales_order_item_id | integer | FK -> sales_order_items.id (logis), NOT NULL | Ref lintas domain ke D1 sales_order_items |
| sales_return_id | integer | FK -> sales_returns.id (logis) | Diisi bila PRO bertipe TAMBAHAN_RETUR (FR-D3-12) |
| priority_order | smallint | NOT NULL, DEFAULT 1 | Urutan prioritas pemenuhan SO pada PRO konsolidasi bila qty_accepted QC &lt; qty_target (1 = prioritas pertama / FIFO SO) |
| qty_allocated | numeric(15,4) | NOT NULL | Target alokasi PRO dalam satuan dasar (PCS) mengacu sales_order_items.qty_ordered_base (FR-D2-10) |
| qty_fulfilled | numeric(15,4) | NOT NULL, DEFAULT 0 | Akumulasi qty ACCEPTED (PCS) yang sudah masuk WH-FG untuk SO ini (&lt;= qty_allocated); kekurangan memicu PRO Tambahan |
| (constraint) | - | UNIQUE (pro_id, sales_order_item_id) | Kombinasi kolom harus unik. |
| (constraint) | - | UNIQUE (pro_id, priority_order) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: priority_order >= 1 |
| (constraint) | - | CHECK | Aturan: qty_allocated > 0 |
| (constraint) | - | CHECK | Aturan: qty_fulfilled >= 0 AND qty_fulfilled &lt;= qty_allocated |

4.7 work_orders

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| pro_id | integer | FK -> production_orders.id, NOT NULL | - |
| wo_number | varchar(35) | UNIQUE, NOT NULL | WO-YYYYMM-XXXX-L1 / -L2 / -L3 |
| wo_type | varchar(10) | NOT NULL | L1 \| L2 \| L3 |
| level_name | varchar(50) | NOT NULL | Penggorengan \| Pembumbuan \| Pengemasan |
| status | varchar(20) | NOT NULL, DEFAULT 'Draft' | Draft \| Pending Material \| Released \| In Progress \| Rework \| Completed. QC tidak lulus masuk Rework dan diperbaiki memakai bahan cadangan sampai lulus |
| qc_status | varchar(20) | NOT NULL, DEFAULT 'PENDING' | PENDING \| LULUS \| TIDAK_LULUS (berlaku untuk L1, L2, dan L3). Diperbarui oleh D4 (wo_qc_inspections); mulai eksekusi (In Progress) WO berikutnya & input PRO Result diblokir selama WO sebelumnya belum Completed & qc_status = LULUS |
| qty_target | numeric(15,4) | NOT NULL | Dalam satuan dasar (KG untuk WIP L1/L2, PCS untuk FG L3) |
| qty_output | numeric(15,4) | NOT NULL, DEFAULT 0 | >= 0 (VAL-063) |
| output_uom | varchar(15) | NOT NULL, DEFAULT 'PCS' | Satuan output WO (KG untuk L1/L2, PCS untuk L3) |
| output_item_name | varchar(120) | - | Nama produk output WO (mis. WIP-L1 Keripik Kentang Tawar, WIP-L2 Keripik Kentang Berbumbu, atau NULL untuk FG L3) |
| overhead_rate_snapshot | numeric(15,2) | NOT NULL, DEFAULT 0 | Total tarif utilitas (JASA) per unit dasar FG dari wo_bom_snapshots (UC-20) |
| hpp_material_snapshot | numeric(15,2) | NOT NULL, DEFAULT 0 | SUM(wo_bom_snapshots.subtotal_cost) untuk item_type_snapshot = RM |
| hpp_overhead_snapshot | numeric(15,2) | NOT NULL, DEFAULT 0 | SUM(wo_bom_snapshots.subtotal_cost) untuk item_type_snapshot = JASA |
| hpp_level_total | numeric(15,2) | NOT NULL, DEFAULT 0 | - |
| started_at | timestamptz | - | - |
| completed_at | timestamptz | - | - |
| operator_name | varchar(100) | - | - |
| execution_notes | text | - | - |
| released_by | integer | FK -> users.id | - |
| released_at | timestamptz | - | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | UNIQUE (pro_id, wo_type) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: wo_type IN ('L1','L2','L3') |
| (constraint) | - | CHECK | Aturan: status IN ('Draft','Pending Material','Released','In Progress','Rework','Completed') |
| (constraint) | - | CHECK | Aturan: qc_status IN ('PENDING','LULUS','TIDAK_LULUS') |
| (constraint) | - | CHECK | Aturan: qty_target > 0 AND qty_output >= 0 |
| (constraint) | - | CHECK | Aturan: completed_at IS NULL OR started_at IS NULL OR completed_at >= started_at |
| (constraint) | - | CHECK | Aturan: overhead_rate_snapshot >= 0 AND hpp_material_snapshot >= 0 AND hpp_overhead_snapshot >= 0 AND hpp_level_total >= 0 |

4.8 wo_bom_snapshots

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| work_order_id | integer | FK -> work_orders.id, NOT NULL | - |
| item_id | integer | FK -> items.id, NOT NULL | Komponen RM, JASA, atau QC_CONSUMABLE dari tabel items |
| item_type_snapshot | varchar(20) | NOT NULL | RM (bahan baku fisik -> SPBB & sisa WH-PROD) \| JASA (listrik/air/gas -> non-inventori, langsung HPP) \| QC_CONSUMABLE (perlengkapan QC L1-L3) |
| item_standard_cost_id | integer | FK -> item_standard_costs.id | Ref ke item_standard_costs aktif saat PRO dibuat |
| qty_per_unit_snapshot | numeric(15,4) | NOT NULL, DEFAULT 0 | Snapshot takaran bom_items.qty_per_unit saat PRO dibuat (0 diperbolehkan khusus JASA non-BOM pada level WO terkait, BR-18g) |
| usage_basis_snapshot | varchar(20) | NOT NULL, DEFAULT 'PER_UNIT' | Snapshot bom_items.usage_basis: PER_UNIT \| PER_INSPECTION \| PER_BATCH |
| qty_required | numeric(15,4) | NOT NULL, DEFAULT 0 | Total alokasi awal (resep + cadangan rework); 0 diperbolehkan khusus JASA non-BOM |
| qty_additional | numeric(15,4) | NOT NULL, DEFAULT 0 | Tambahan alokasi dari SPBB Lanjutan saat konsumsi + sisa melewati alokasi awal |
| qty_recipe | numeric(15,4) | NOT NULL, DEFAULT 0 | Takaran resep pokok sebelum cadangan rework |
| qty_reserve | numeric(15,4) | NOT NULL, DEFAULT 0 | Qty cadangan rework / pemeriksaan ulang yang dialokasikan |
| qty_reserve_used | numeric(15,4) | NOT NULL, DEFAULT 0 | Qty cadangan rework yang terpakai aktual (&lt;= qty_reserve) |
| qty_from_wh_prod | numeric(15,4) | NOT NULL, DEFAULT 0 | Khusus RM: porsi kebutuhan yang dipenuhi dari saldo sisa aktif WH-PROD (FEFO, belum Expired) saat WO dirilis; selalu 0 untuk JASA |
| qty_leftover | numeric(15,4) | NOT NULL, DEFAULT 0 | Qty sisa layak pakai di WH-PROD saat WO selesai (sebelum PRO Result dikunci); selalu 0 untuk JASA |
| meter_start | numeric(15,4) | - | Khusus JASA: angka meteran awal sebelum eksekusi WO (NULL untuk RM & QC_CONSUMABLE) |
| meter_end | numeric(15,4) | - | Khusus JASA: angka meteran akhir setelah eksekusi WO; selisih meter_end - meter_start menjadi pemakaian aktual (NULL untuk RM & QC_CONSUMABLE) |
| qty_consumed | numeric(15,4) | NOT NULL, DEFAULT 0 | Qty terpakai aktual (RM via PROD_CONSUME, JASA via selisih meteran, QC_CONSUMABLE via wo_qc_consumable_usages / QC_CONSUME) |
| qty_consumed_posted | numeric(15,4) | NOT NULL, DEFAULT 0 | Qty konsumsi aktual yang sudah ter-posting ke stock_ledger |
| standard_cost_snapshot | numeric(15,2) | NOT NULL | Snapshot harga standar RM, tarif standar JASA, atau harga standar QC_CONSUMABLE saat PRO dibuat (NFR-INT-05) |
| subtotal_cost | numeric(15,2) | NOT NULL | Biaya snapshot kebutuhan, diperbarui dari qty_consumed akhir x standard_cost_snapshot untuk HPP aktual |
| (constraint) | - | UNIQUE (work_order_id, item_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: item_type_snapshot IN ('RM','JASA','QC_CONSUMABLE') |
| (constraint) | - | CHECK | Aturan: qty_per_unit_snapshot >= 0 AND qty_required >= 0 |
| (constraint) | - | CHECK | Aturan: item_type_snapshot = 'JASA' OR (qty_per_unit_snapshot > 0 AND qty_required > 0) |
| (constraint) | - | CHECK | Aturan: qty_from_wh_prod >= 0 AND qty_from_wh_prod &lt;= qty_required |
| (constraint) | - | CHECK | Aturan: qty_reserve_used >= 0 AND qty_reserve_used &lt;= qty_reserve |
| (constraint) | - | CHECK | Aturan: qty_leftover >= 0 AND qty_consumed >= 0 |
| (constraint) | - | CHECK | Aturan: usage_basis_snapshot IN ('PER_UNIT','PER_INSPECTION','PER_BATCH') |
| (constraint) | - | CHECK | Aturan: qty_additional >= 0 |
| (constraint) | - | CHECK | Aturan: item_type_snapshot &lt;> 'JASA' OR (qty_from_wh_prod = 0 AND qty_leftover = 0) |
| (constraint) | - | CHECK | Aturan: item_type_snapshot = 'JASA' OR (meter_start IS NULL AND meter_end IS NULL) |
| (constraint) | - | CHECK | Aturan: (meter_start IS NULL OR meter_start >= 0) AND (meter_end IS NULL OR meter_end >= 0) |
| (constraint) | - | CHECK | Aturan: meter_start IS NULL OR meter_end IS NULL OR meter_end >= meter_start |
| (constraint) | - | CHECK | Aturan: standard_cost_snapshot >= 0 AND subtotal_cost >= 0 |

4.9 pro_results

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| pro_id | integer | FK -> production_orders.id, UNIQUE, NOT NULL | 1 PRO hanya memiliki 1 PRO Result (BR-10, VAL-071) |
| qty_produced | numeric(15,4) | NOT NULL | Output aktual hasil produksi dalam satuan dasar (PCS); dasar pembagian Accepted + Hold + Rejected di IR (BR-12) |
| qty_good | numeric(15,4) | NOT NULL, DEFAULT 0 | Jumlah unit baik dari hasil produksi |
| qty_reject | numeric(15,4) | NOT NULL, DEFAULT 0 | Jumlah unit reject dari hasil produksi |
| qty_rework | numeric(15,4) | NOT NULL, DEFAULT 0 | Jumlah unit rework dari hasil produksi |
| variance_reason | text | - | Penjelasan jika terdapat selisih qty_produced terhadap qty_target |
| status | varchar(20) | NOT NULL, DEFAULT 'Pending QC' | Pending QC \| Inspected |
| total_hpp_snapshot | numeric(15,2) | NOT NULL | Snapshot final HPP bersih PRO (Material RM + SPBB Lanjutan - Pengurang Sisa WH-PROD + Utilitas JASA); mengunci pencatatan sisa bahan |
| hpp_per_unit_snapshot | numeric(15,2) | NOT NULL | Dihitung dari total_hpp_snapshot / qty_produced aktual per satuan dasar (menyerap susut produksi bila qty_produced &lt; qty_target) |
| shelf_life_months_snapshot | smallint | NOT NULL, DEFAULT 6 | Snapshot masa simpan (bulan) dari items.shelf_life_months saat PRO Result dicatat agar tidak berubah bila master item diubah di kemudian hari |
| expired_date | date | NOT NULL | Tanggal kedaluwarsa resmi produk jadi yang terkunci (DATE(work_orders_L3.completed_at) + shelf_life_months_snapshot), diverifikasi QC di Final IR dan diterima read-only oleh Warehouse saat IR Receipt |
| created_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: status IN ('Pending QC','Inspected') |
| (constraint) | - | CHECK | Aturan: qty_produced > 0 |
| (constraint) | - | CHECK | Aturan: qty_good >= 0 AND qty_reject >= 0 AND qty_rework >= 0 |
| (constraint) | - | CHECK | Aturan: total_hpp_snapshot >= 0 AND hpp_per_unit_snapshot >= 0 |
| (constraint) | - | CHECK | Aturan: shelf_life_months_snapshot > 0 |

5. Domain D4: Quality & Logistics (11 Tabel)

5.1 qc_parameters

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| code | varchar(30) | UNIQUE, NOT NULL | Kode unik parameter QC: QCP-L1-01..03, QCP-L2-01..02, QCP-L3-01..03, QCP-FIN-01..02 |
| name | varchar(120) | NOT NULL | Nama parameter mutu, mis. Suhu Minyak Penggorengan, Kadar Air Keripik (%), Berat per Pak (gram), Deteksi Benda Asing (Metal Detector) |
| inspection_stage | varchar(15) | NOT NULL | WO_L1 \| WO_L2 \| WO_L3 \| FINAL_IR |
| data_type | varchar(20) | NOT NULL, DEFAULT 'BOOLEAN_STATUS' | BOOLEAN_STATUS \| NUMERIC_MIN (>= min) \| NUMERIC_MAX (&lt;= max) \| NUMERIC_RANGE (min &lt;= val &lt;= max) |
| min_value | numeric(10,2) | - | Batas minimum untuk NUMERIC_MIN atau NUMERIC_RANGE (mis. 100.00 gram, 160.00 °C) |
| max_value | numeric(10,2) | - | Batas maksimum untuk NUMERIC_MAX atau NUMERIC_RANGE (mis. 2.00 %, 180.00 °C) |
| unit_label | varchar(20) | - | Satuan pengukuran (mis. °C, %, gram) bila bertipe numerik |
| pass_label | varchar(40) | NOT NULL | Label lulus: Lulus \| Memenuhi Standar \| OK \| Merata \| Sesuai |
| fail_label | varchar(40) | NOT NULL | Label gagal: Tidak Lulus \| Bocor \| Di Atas Standar \| Di Bawah Standar \| Di Luar Standar \| Tidak OK \| Tidak Merata \| Tidak Sesuai \| Terdeteksi |
| description | text | - | Standar operasional pemeriksaan parameter mutu |
| is_mandatory | boolean | NOT NULL, DEFAULT true | Jika true, wajib lulus agar WO/IR dinyatakan LULUS |
| is_active | boolean | NOT NULL, DEFAULT true | Dinonaktifkan bila tidak dipakai, bukan hard delete (BR-01) |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: inspection_stage IN ('WO_L1','WO_L2','WO_L3','FINAL_IR') |
| (constraint) | - | CHECK | Aturan: data_type IN ('BOOLEAN_STATUS','NUMERIC_MIN','NUMERIC_MAX','NUMERIC_RANGE') |
| (constraint) | - | CHECK | Aturan: data_type &lt;> 'NUMERIC_MIN' OR min_value IS NOT NULL |
| (constraint) | - | CHECK | Aturan: data_type &lt;> 'NUMERIC_MAX' OR max_value IS NOT NULL |
| (constraint) | - | CHECK | Aturan: data_type &lt;> 'NUMERIC_RANGE' OR (min_value IS NOT NULL AND max_value IS NOT NULL AND max_value >= min_value) |

5.2 wo_qc_inspections

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| inspection_number | varchar(30) | UNIQUE, NOT NULL | Format QCI-YYYYMM-XXXX |
| pro_id | integer | FK -> production_orders.id (logis), NOT NULL | Ref lintas domain ke D3 production_orders |
| work_order_id | integer | FK -> work_orders.id (logis), NOT NULL | Ref lintas domain ke D3 work_orders (L1, L2, atau L3 yang diperiksa) |
| wo_type | varchar(10) | NOT NULL | L1 \| L2 \| L3 |
| check_sequence | smallint | NOT NULL, DEFAULT 1 | Urutan pengecekan pada WO yang sama (1 = cek pertama, 2 = cek ulang setelah perbaikan jika sebelumnya TIDAK_LULUS) |
| result_status | varchar(15) | NOT NULL | LULUS \| TIDAK_LULUS (otomatis dihitung server dari seluruh parameter wajib di wo_qc_inspection_details; memperbarui work_orders.qc_status via Service Contract D3) |
| sample_weight_min_g | numeric(10,2) | - | 100.50 |
| sample_weight_avg_g | numeric(10,2) | - | 102.25 |
| notes | text | - | Catatan temuan QC pada lini WO (wajib diisi bila result_status = TIDAK_LULUS) |
| inspector_id | integer | FK -> users.id, NOT NULL | - |
| inspected_at | timestamptz | NOT NULL, DEFAULT now() | - |
| pdf_path | varchar(255) | - | Path arsip PDF resmi dokumen terverifikasi |
| pdf_sha256 | char(64) | - | Hash SHA-256 file PDF resmi untuk verifikasi keaslian dokumen |
| pdf_issued_at | timestamptz | - | Waktu penerbitan arsip PDF resmi |
| pdf_issued_by | integer | FK -> users.id | FK ke users.id — penerbit arsip PDF resmi |
| pdf_data_fingerprint | char(64) | - | Hash SHA-256 fingerprint data dokumen saat PDF diterbitkan |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | UNIQUE (work_order_id, check_sequence) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: wo_type IN ('L1','L2','L3') |
| (constraint) | - | CHECK | Aturan: check_sequence >= 1 |
| (constraint) | - | CHECK | Aturan: result_status IN ('LULUS','TIDAK_LULUS') |
| (constraint) | - | CHECK | Aturan: result_status &lt;> 'TIDAK_LULUS' OR notes IS NOT NULL |
| (constraint) | - | CHECK | Aturan: (sample_weight_min_g IS NULL OR sample_weight_min_g > 0) AND (sample_weight_avg_g IS NULL OR sample_weight_avg_g > 0) AND (sample_weight_min_g IS NULL OR sample_weight_avg_g IS NULL OR sample_weight_avg_g >= sample_weight_min_g) |

5.3 wo_qc_inspection_details

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| wo_qc_inspection_id | integer | FK -> wo_qc_inspections.id, NOT NULL | - |
| qc_parameter_id | integer | FK -> qc_parameters.id, NOT NULL | FK ke master qc_parameters (sesuai stage WO_L1/WO_L2/WO_L3) |
| measured_value | numeric(10,2) | - | Diisi bila data_type parameter = NUMERIC_MIN, NUMERIC_MAX, atau NUMERIC_RANGE |
| result_label | varchar(40) | NOT NULL | Hasil pemeriksaan sesuai pass_label/fail_label pada qc_parameters |
| is_passed | boolean | NOT NULL | true = memenuhi standar, false = gagal (otomatis dievaluasi server untuk tipe numerik) |
| notes | text | - | - |
| (constraint) | - | UNIQUE (wo_qc_inspection_id, qc_parameter_id) | Kombinasi kolom harus unik. |

5.4 wo_qc_consumable_usages

Tabel ini mencatat qty terpakai nyata Perlengkapan QC per inspeksi WO dan batch produksi. Satu baris untuk satu item Perlengkapan QC pada satu inspeksi. Pemakaian mengurangi WH-PROD secara FEFO. HPP memakai qty_used dikali standard_cost_snapshot.

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| wo_qc_inspection_id | integer | FK -> wo_qc_inspections.id, NOT NULL | Inspeksi tempat pemakaian dicatat |
| wo_bom_snapshot_id | integer | FK -> wo_bom_snapshots.id, NOT NULL | Snapshot Perlengkapan QC pada WO itu |
| work_order_id | integer | FK -> work_orders.id, NOT NULL | WO L1, L2, atau L3 pemilik tahap itu |
| item_id | integer | FK -> items.id, NOT NULL | Item Perlengkapan QC |
| batch_number | varchar(40) | NOT NULL | Nomor batch produksi induk (sama dengan production_orders.batch_number) |
| usage_basis_snapshot | varchar(20) | NOT NULL | PER_INSPECTION \| PER_BATCH |
| qty_standard | numeric(15,4) | NOT NULL | Takaran standar snapshot tahap itu |
| qty_used | numeric(15,4) | NOT NULL, DEFAULT 0 | Qty terpakai nyata yang dicatat QC Inspector pada inspeksi ini |
| standard_cost_snapshot | numeric(15,2) | NOT NULL | Snapshot harga standar Perlengkapan QC |
| subtotal_cost | numeric(15,2) | NOT NULL, DEFAULT 0 | qty_used dikali standard_cost_snapshot |
| created_by | integer | FK -> users.id, NOT NULL | QC Inspector yang mencatat pemakaian |
| created_at | timestamptz | NOT NULL, DEFAULT now() | Waktu pemakaian dicatat |
| (constraint) | - | UNIQUE (wo_qc_inspection_id, wo_bom_snapshot_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: usage_basis_snapshot IN ('PER_INSPECTION','PER_BATCH') |
| (constraint) | - | CHECK | Aturan: qty_standard > 0 AND qty_used >= 0 |
| (constraint) | - | CHECK | Aturan: standard_cost_snapshot >= 0 AND subtotal_cost >= 0 |

5.5 inspection_reports

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| ir_number | varchar(30) | UNIQUE, NOT NULL | IR-YYYYMM-XXXX |
| pro_result_id | integer | FK -> pro_results.id (logis), UNIQUE, NOT NULL | Ref lintas domain ke D3 pro_results; 1 PRO Result = 1 IR aktif (BR-S05) |
| qty_inspected | numeric(15,4) | NOT NULL | Sama dengan pro_results.qty_produced (satuan dasar PCS) |
| qty_accepted | numeric(15,4) | NOT NULL, DEFAULT 0 | - |
| qty_hold | numeric(15,4) | NOT NULL, DEFAULT 0 | - |
| hold_notes | text | - | Wajib diisi bila qty_hold > 0: alasan spesifik barang dimasukkan ke karantina Hold untuk ditindaklanjuti QC |
| qty_rejected | numeric(15,4) | NOT NULL, DEFAULT 0 | - |
| qty_hold_remaining | numeric(15,4) | NOT NULL, DEFAULT 0 | Berkurang saat penyelesaian Hold (UC-22) |
| status | varchar(20) | NOT NULL, DEFAULT 'Posted' | Posted \| Hold Pending \| Closed |
| inspector_id | integer | FK -> users.id, NOT NULL | - |
| inspected_at | timestamptz | NOT NULL, DEFAULT now() | - |
| pdf_path | varchar(255) | - | Path arsip PDF resmi dokumen terverifikasi |
| pdf_sha256 | char(64) | - | Hash SHA-256 file PDF resmi untuk verifikasi keaslian dokumen |
| pdf_issued_at | timestamptz | - | Waktu penerbitan arsip PDF resmi |
| pdf_issued_by | integer | FK -> users.id | FK ke users.id — penerbit arsip PDF resmi |
| pdf_data_fingerprint | char(64) | - | Hash SHA-256 fingerprint data dokumen saat PDF diterbitkan |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: qty_accepted >= 0 AND qty_hold >= 0 AND qty_rejected >= 0 |
| (constraint) | - | CHECK | Aturan: qty_accepted + qty_hold + qty_rejected = qty_inspected |
| (constraint) | - | CHECK | Aturan: qty_hold_remaining >= 0 AND qty_hold_remaining &lt;= qty_hold |
| (constraint) | - | CHECK | Aturan: qty_hold = 0 OR hold_notes IS NOT NULL |
| (constraint) | - | CHECK | Aturan: status IN ('Posted','Hold Pending','Closed') |

5.6 ir_parameter_results

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| inspection_report_id | integer | FK -> inspection_reports.id, NOT NULL | - |
| qc_parameter_id | integer | FK -> qc_parameters.id, NOT NULL | FK ke master qc_parameters (stage = FINAL_IR) |
| measured_value | numeric(10,2) | - | Nilai terukur bila data_type = NUMERIC_MIN (mis. 102.50 gram) |
| result_label | varchar(40) | NOT NULL | Sesuai / Tidak Sesuai \| Lulus / Terdeteksi (mengikuti pass_label/fail_label qc_parameters stage FINAL_IR) |
| is_passed | boolean | NOT NULL | - |
| notes | text | - | - |
| (constraint) | - | UNIQUE (inspection_report_id, qc_parameter_id) | Kombinasi kolom harus unik. |

5.7 ir_hold_resolutions

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| inspection_report_id | integer | FK -> inspection_reports.id, NOT NULL | - |
| resolution_type | varchar(20) | NOT NULL | RELEASE_ACCEPTED \| CONFIRM_REJECTED (FR-D4-04) |
| qty_resolved | numeric(15,4) | NOT NULL | > 0 dan &lt;= qty_hold_remaining (VAL-103) |
| notes | text | - | Catatan hasil pemeriksaan ulang / keputusan final penyelesaian Hold |
| resolved_by | integer | FK -> users.id, NOT NULL | - |
| resolved_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: resolution_type IN ('RELEASE_ACCEPTED','CONFIRM_REJECTED') |
| (constraint) | - | CHECK | Aturan: qty_resolved > 0 |

5.8 return_inspections

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| ir_return_number | varchar(30) | UNIQUE, NOT NULL | IRR-YYYYMM-XXXX |
| sales_return_id | integer | FK -> sales_returns.id (logis), NOT NULL | Ref lintas domain ke D1 sales_returns |
| return_receipt_id | integer | FK -> return_receipts.id (logis), UNIQUE, NOT NULL | Ref lintas domain ke D2 return_receipts; wajib ada sebelum IR Retur (FR-D4-10, VAL-108) |
| defect_classification | varchar(100) | NOT NULL | Wajib diisi (VAL-107) |
| physical_condition_notes | text | NOT NULL | - |
| inspector_id | integer | FK -> users.id, NOT NULL | - |
| inspected_at | timestamptz | NOT NULL, DEFAULT now() | - |
| pdf_path | varchar(255) | - | Path arsip PDF resmi dokumen terverifikasi |
| pdf_sha256 | char(64) | - | Hash SHA-256 file PDF resmi untuk verifikasi keaslian dokumen |
| pdf_issued_at | timestamptz | - | Waktu penerbitan arsip PDF resmi |
| pdf_issued_by | integer | FK -> users.id | FK ke users.id — penerbit arsip PDF resmi |
| pdf_data_fingerprint | char(64) | - | Hash SHA-256 fingerprint data dokumen saat PDF diterbitkan |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |

5.9 reject_dispositions

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| inspection_report_id | integer | FK -> inspection_reports.id | Diisi bila berasal dari IR Produksi (UC-22) |
| return_inspection_id | integer | FK -> return_inspections.id | Diisi bila berasal dari IR Retur (UC-23) |
| batch_id | integer | FK -> batches.id (logis), NOT NULL | Ref lintas domain ke D2 batches di WH-DEFECT |
| item_id | integer | FK -> items.id, NOT NULL | - |
| qty_disposed | numeric(15,4) | NOT NULL | Dalam satuan dasar (PCS) |
| disposition_type | varchar(25) | NOT NULL, DEFAULT 'DIJUAL_KEMBALI' | MVP hanya mendukung DIJUAL_KEMBALI (FR-D4-05) |
| disposition_notes | varchar(255) | - | Mis. Pakan Ternak / Grade B |
| decided_by | integer | FK -> users.id, NOT NULL | - |
| decided_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: disposition_type IN ('DIJUAL_KEMBALI') |
| (constraint) | - | CHECK | Aturan: qty_disposed > 0 |
| (constraint) | - | CHECK | Aturan: (inspection_report_id IS NOT NULL AND return_inspection_id IS NULL) OR (inspection_report_id IS NULL AND return_inspection_id IS NOT NULL) |

5.10 delivery_orders

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| do_number | varchar(30) | UNIQUE, NOT NULL | DO-YYYYMM-XXXX atau DO-REJ-YYYYMM-XXXX |
| do_type | varchar(15) | NOT NULL | REGULER \| REJECT \| PENGGANTI |
| sales_order_id | integer | FK -> sales_orders.id (logis), NOT NULL | Ref lintas domain ke D1 sales_orders |
| sales_return_id | integer | FK -> sales_returns.id (logis) | Ref lintas domain ke D1 sales_returns; wajib bila do_type = PENGGANTI (VAL-112) |
| is_billable | boolean | NOT NULL, DEFAULT true | false untuk DO Pengganti (tanpa tagihan baru, BR-22d) |
| status | varchar(20) | NOT NULL, DEFAULT 'Siap Kirim' | Siap Kirim \| Kirim \| Diterima |
| shipping_address | text | NOT NULL | - |
| delivery_notes | text | - | - |
| dispatched_by | integer | FK -> users.id | Warehouse Staff saat posting barang keluar D2 (UC-19) |
| dispatched_at | timestamptz | - | - |
| received_at | timestamptz | - | Patokan resmi waktu terima customer & hitung jatuh tempo pembayaran (FR-D4-08, UC-25) |
| received_confirmed_by | integer | FK -> users.id | Logistics Staff saat konfirmasi Diterima |
| payment_status | varchar(10) | - | BELUM \| LUNAS; NULL untuk DO non-billable (DO Pengganti) |
| payment_due_date | date | - | Jatuh tempo pembayaran (received_at + customers.payment_term_days) |
| payment_reference | varchar(50) | - | Nomor referensi bukti bayar saat payment_status = LUNAS |
| paid_at | timestamptz | - | - |
| paid_confirmed_by | integer | FK -> users.id | Sales Staff saat menandai pembayaran DO Lunas |
| pdf_path | varchar(255) | - | Path arsip PDF resmi dokumen terverifikasi |
| pdf_sha256 | char(64) | - | Hash SHA-256 file PDF resmi untuk verifikasi keaslian dokumen |
| pdf_issued_at | timestamptz | - | Waktu penerbitan arsip PDF resmi |
| pdf_issued_by | integer | FK -> users.id | FK ke users.id — penerbit arsip PDF resmi |
| pdf_data_fingerprint | char(64) | - | Hash SHA-256 fingerprint data dokumen saat PDF diterbitkan |
| created_by | integer | FK -> users.id, NOT NULL | - |
| created_at | timestamptz | NOT NULL, DEFAULT now() | - |
| updated_at | timestamptz | NOT NULL, DEFAULT now() | - |
| (constraint) | - | CHECK | Aturan: do_type IN ('REGULER','REJECT','PENGGANTI') |
| (constraint) | - | CHECK | Aturan: status IN ('Siap Kirim','Kirim','Diterima') |
| (constraint) | - | CHECK | Aturan: do_type &lt;> 'PENGGANTI' OR (sales_return_id IS NOT NULL AND is_billable = false) |
| (constraint) | - | CHECK | Aturan: status &lt;> 'Diterima' OR (received_at IS NOT NULL AND received_confirmed_by IS NOT NULL) |
| (constraint) | - | CHECK | Aturan: payment_status IS NULL OR payment_status IN ('BELUM','LUNAS') |
| (constraint) | - | CHECK | Aturan: is_billable = true OR payment_status IS NULL |
| (constraint) | - | CHECK | Aturan: payment_status IS DISTINCT FROM 'LUNAS' OR (paid_at IS NOT NULL AND paid_confirmed_by IS NOT NULL AND payment_reference IS NOT NULL) |

5.11 delivery_order_items

| Nama Kolom | Tipe Data | PK / FK / Constraint | Keterangan |
| --- | --- | --- | --- |
| id | integer | PK | - |
| delivery_order_id | integer | FK -> delivery_orders.id, NOT NULL | - |
| sales_order_item_id | integer | FK -> sales_order_items.id (logis), NOT NULL | Ref lintas domain ke D1 sales_order_items |
| item_id | integer | FK -> items.id, NOT NULL | - |
| unit_id | integer | FK -> units.id, NOT NULL | Satuan pengiriman pada surat jalan DO (mengikuti satuan pesanan sales_order_items.unit_id, mis. DUS/PALLET/PCS) |
| conversion_factor_snapshot | numeric(15,4) | NOT NULL, DEFAULT 1 | Snapshot faktor konversi ke satuan dasar (PCS) dari sales_order_items |
| qty_delivered | numeric(15,4) | NOT NULL | Kuantitas kirim dalam satuan unit_id (> 0 dan &lt;= sisa qty pesanan SO) |
| qty_delivered_base | numeric(15,4) | NOT NULL | Kuantitas kirim ekuivalen dalam satuan dasar (qty_delivered x conversion_factor_snapshot) untuk validasi saldo WH-FG/WH-DEFECT & picking D2 do_dispatch_allocations (BR-S07) |
| (constraint) | - | UNIQUE (delivery_order_id, sales_order_item_id) | Kombinasi kolom harus unik. |
| (constraint) | - | CHECK | Aturan: conversion_factor_snapshot > 0 |
| (constraint) | - | CHECK | Aturan: qty_delivered > 0 AND qty_delivered_base > 0 |

## Lampiran B Test Case

Lampiran ini memuat skenario uji untuk seluruh kebutuhan fungsional dan aturan bisnis. ID test case mengikuti pemetaan pada Bab 7 (TC-[domain]-[nomor FR]-[urutan]); kolom Hasil yang diharapkan merujuk pada pesan kesalahan di Bab 6. Data uji memakai data development/dummy, dan pengujian dijalankan sesuai peran pengguna yang disebutkan pada langkah uji.

| **ID** | **Skenario** | **Langkah uji singkat** | **Hasil yang diharapkan** |
| --- | --- | --- | --- |
| **Lintas Domain (Sistem)** |  |  |  |
| TC-SYS-01-1 | Login valid dengan Email OTP, PIN, atau TOTP | 1) Login sebagai Sales Staff (username, password). 2) Verifikasi dengan Email OTP, PIN, atau TOTP (coba satu per satu). 3) Login sebagai Manager Sales, buka Log Viewer, cek catatan login Sales tadi. | Ketiga cara berhasil masuk ke dashboard Sales. Manager Sales melihat login tercatat di log beserta metode verifikasinya. |
| TC-SYS-01-2 | Aksi di luar peran ditolak server (akses URL/API langsung) | 1) Login sebagai Sales Staff. 2) Akses langsung URL atau endpoint API milik peran lain (mis. Master User, approval SO) tanpa lewat menu. | Server menolak dengan pesan “Anda tidak memiliki hak akses untuk aksi ini.” dan data tidak berubah. |
| TC-SYS-02-1 | Kode verifikasi salah, kedaluwarsa, atau terpakai ditolak | 1) Login sebagai Sales Staff (username, password). 2) Masukkan OTP, PIN, atau TOTP yang salah. 3) Untuk OTP, coba juga kode yang kedaluwarsa atau sudah dipakai. | Semua kode tidak valid ditolak dan sesi tidak terbentuk. |
| TC-SYS-02-2 | Akses halaman sistem setelah password tanpa menyelesaikan setup PIN awal / verifikasi MFA ditolak (tanpa bypass) | 1) Login sebagai Sales Staff, berhenti di halaman verifikasi (atau Setup PIN untuk akun baru). 2) Ketik URL dashboard atau menu lain di address bar. | Akses ditolak dan dialihkan kembali ke halaman verifikasi atau Setup PIN. |
| TC-SYS-02-3 | Login pertama akun baru (mfa_enabled = false) tanpa OTP wajib membuat PIN sandi 6 digit, lalu MFA otomatis menyala (mfa_enabled = true) | 1) Login sebagai Sales Staff dengan akun baru. 2) Isi PIN bukan 6 digit, lalu isi PIN 6 digit yang valid. 3) Login sebagai Manager Sales, buka Log Viewer, cek event PIN_SETUP. | Input bukan 6 digit ditolak “PIN sandi wajib berupa 6 digit angka dan konfirmasi PIN harus sesuai.” Setelah PIN valid disimpan, pin_hash, pin_set_at, first_login_completed_at terisi, mfa_enabled berubah menjadi true, log PIN_SETUP tercatat, dan pengguna masuk dashboard. |
| TC-SYS-03-1 | Aksi transaksi di setiap domain tercatat pada log | 1) Lakukan satu aksi transaksi di tiap domain (mis. simpan SO, Receiving RM, rilis WO, buat IR). 2) Login sebagai Manager Sales, buka Log Viewer. | Setiap aksi tercatat di Master Log Activity lengkap dengan pengguna, waktu, domain, aksi, dan nomor dokumen. |
| TC-SYS-03-2 | Filter log berdasarkan periode, domain, user, atau nomor dokumen | 1) Login sebagai Manajemen/Pimpinan. 2) Buka Log Viewer dan filter berdasarkan periode, domain, user, atau nomor dokumen secara bergantian. | Daftar log yang tampil sesuai filter yang dipilih. Rentang tanggal terbalik ditolak dengan pesan “Tanggal mulai tidak boleh lebih besar dari tanggal selesai.” |
| TC-SYS-03-3 | Log tidak dapat diubah atau dihapus (append-only) | 1) Coba ubah atau hapus satu baris log melalui antarmuka atau API. 2) Coba UPDATE/DELETE langsung pada tabel log di database development. | Operasi ditolak: “Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.” Data log tetap utuh. |
| TC-SYS-04-1 | Pertukaran data lintas domain internal berjalan melalui Service Contract (1 DB Transaction) & REST API v1, bukan tulis langsung ke tabel domain lain | 1) Telusuri kode dan permintaan jaringan saat D1 membaca estimasi HPP D3 dan saldo stok D2. 2) Periksa query yang dijalankan. | Transaksi internal antar-domain memakai Service Contract dalam 1 DB Transaction (tanpa self-HTTP call ke localhost) dan REST API v1 terdokumentasi; tidak ada penulisan langsung ke tabel milik domain lain. |
| TC-SYS-04-2 | Panggilan API gagal tidak meninggalkan data setengah tersimpan | 1) Login sebagai Sales Staff. 2) Matikan atau paksa gagal API D3 saat SO disimpan. 3) Periksa tabel SO dan log. | Muncul pesan “Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.”; tidak ada SO atau data setengah tersimpan. |
| TC-SYS-05-1 | Nomor dokumen sesuai format dan berurutan | 1) Buat beberapa SO, SO-REJ, RET, RR, dan WO secara berurutan pada bulan yang sama. | Nomor sesuai format (SO-YYYYMM-XXXX, SO-REJ-YYYYMM-XXXX, RET-YYYYMM-XXXX, RR-YYYYMM-XXXX, WO-YYYYMM-XXXX-L1/L2/L3), berurutan, dan unik. |
| TC-SYS-05-2 | Dua pembuatan dokumen bersamaan tidak menghasilkan nomor kembar | 1) Dua pengguna (atau dua request paralel) menyimpan dokumen sejenis pada waktu yang sama. | Kedua dokumen tersimpan dengan nomor berbeda; tidak ada nomor kembar. |
| TC-SYS-06-1 | Admin menambah user valid, kata sandi tersimpan hash, mfa_enabled = false, auto_logout_enabled = true, & recovery code hanya untuk admin_master | 1) Login sebagai Admin Master Data. 2) Tambah user baru dengan peran non-admin (mis. Sales/Warehouse) dan 1 user dengan peran admin_master. 3) Periksa basis data pada tabel users dan user_recovery_codes. | User tersimpan; kata sandi tersimpan sebagai hash (bcrypt/argon2id); mfa_enabled = false, pin_hash = NULL, first_login_completed_at = NULL, auto_logout_enabled = true. Recovery code HANYA disiapkan untuk role admin_master (user non-admin tidak memiliki recovery code); aksi tercatat di master_log_activities. |
| TC-SYS-06-2 | Username duplikat atau level tidak valid ditolak | 1) Tambah user dengan username yang sudah ada. 2) Tambah user dengan level yang tidak valid. | Ditolak dengan pesan “Username sudah digunakan.” dan “Level tidak valid.”; data tidak tersimpan. |
| TC-SYS-06-3 | User dinonaktifkan tidak dapat login, riwayat transaksi dan log tetap utuh | 1) Nonaktifkan satu user yang sudah punya transaksi. 2) Coba login dengan user tersebut. 3) Periksa riwayat transaksi dan log. | User tidak dapat login. Riwayat transaksi dan log tetap utuh (user tidak dihapus permanen). |
| TC-SYS-06-4 | Pengguna selain Admin tidak dapat membuka menu | 1) Login sebagai pengguna non-Admin. 2) Buka menu Master User & Level atau akses URL-nya langsung. | Akses ditolak dengan pesan “Anda tidak memiliki hak akses untuk aksi ini.” Hanya role admin_master yang memiliki permission modul SYS; permintaan langsung dari role lain ditolak server. |
| TC-SYS-06-5 | Onboarding login pertama menampilkan label "PIN" (tanpa kata "Sandi") & fitur Recovery Code ditolak 403 untuk non-admin | 1) Login pertama memakai akun baru non-admin (mfa_enabled = false) dan amati label UI. 2) Simpan PIN 6 digit valid. 3) Cek halaman Keamanan Akun dan coba akses endpoint verifikasi/regenerasi recovery code sebagai non-admin. | Halaman aktivasi keamanan hanya menampilkan label "PIN" (tanpa "PIN Sandi"). Non-admin tidak melihat menu/kartu Kode Pemulihan dan akses langsung ke endpoint recovery code ditolak server (403 Forbidden) serta dicatat ACCESS_DENIED di log. |
| TC-SYS-06-6 | Keamanan Akun Mandiri: TOTP Authenticator (maks 1 menit), Ubah PIN dengan verifikasi password, & Toggle Auto-Logout Idle (sesi absolut 1 hari tetap aktif) | 1) Buka /account/security: aktifkan TOTP Authenticator (uji jendela validasi maks 60 detik & anti-replay) dan uji Email OTP TTL maks 60 detik dengan indikator durasi koneksi server. 2) Uji Ubah PIN Mandiri (password lama salah ditolak; password benar + PIN 6 digit baru berhasil). 3) Nonaktifkan toggle Auto-Logout Idle (auto_logout_enabled = false), diamkan melebihi batas idle, lalu uji juga batas sesi absolut 1 hari (86.400 detik) & Single Active Session. | TOTP dan Email OTP berlaku maksimal 60 detik dengan anti-replay (totp_last_used_timestep). Ubah PIN memvalidasi password lama serta memperbarui pin_hash dan pin_set_at tanpa mencatat PIN di log. Saat auto_logout_enabled = false, user tidak logout karena idle, tetapi tetap logout pada batas sesi absolut 1 hari (86.400 detik) atau saat login di perangkat lain. |
| TC-SYS-06-7 | Audit Keamanan 6 Pilar: CSRF Form/AJAX, Anti-XSS, $allowedFields, SafeRedirect Whitelist, RBAC Server-Side, & Redaksi Kredensial Audit Trail | 1) Kirim POST form tanpa token CSRF dan uji URL redirect eksternal (https://evil.com atau //evil.com) pada parameter redirect. 2) Uji input skrip XSS (&lt;script>alert(1)&lt;/script>) pada form master & payload mass assignment (role_id/is_active). 3) Periksa master_log_activities atas aksi ubah password/PIN/TOTP. | Filter CSRF aktif, keluaran di-escape dengan esc() sehingga XSS tidak berjalan, mass assignment dibatasi $protectFields dan $allowedFields, URL redirect eksternal (https://evil.com, //evil.com) ditolak, RBAC server-side membatasi akses non-admin, dan kredensial tidak bocor di master_log_activities. |
| TC-SYS-08-3 | Live Auto-Refresh DOM, Live Sidebar Badges lintas D1–D4, & Pop-up Toast Notifikasi tanpa mereset timer Auto-Logout Idle | 1) Buka 2 jendela browser berbeda peran (mis. Admin/Manager Sales/Warehouse dan Sales/Produksi). 2) Buat transaksi baru di jendela pertama dan amati sidebar badge, pop-up toast, dan daftar transaksi di jendela kedua tanpa F5. 3) Biarkan jendela diam dengan auto-logout aktif dan pastikan polling tidak memperpanjang last_activity. | Badge sidebar D1–D4, daftar transaksi, dan pop-up toast diperbarui otomatis sesuai peran tanpa F5. Permintaan polling (GET /notifications/poll, header X-Live-Refresh: 1) tidak memperpanjang last_activity sehingga timer auto-logout tetap berjalan. |
| **Domain D1: Sales & Procurement** |  |  |  |
| TC-D1-01-1 | Admin menambah dan mengubah master satuan, customer, dan item FG valid (satuan dipilih via dropdown) | 1) Login sebagai Admin Master Data. 2) Tambah satuan valid di Master Satuan (units). 3) Tambah customer dan item FG valid dengan memilih satuan dari dropdown Master Satuan serta mengisi Margin Jual Standar. 4) Ubah salah satu datanya. | Data satuan, customer, dan item FG (terhubung via unit_id) tersimpan dan perubahan tampil pada daftar; aksi tercatat di log. |
| TC-D1-01-2 | Kode duplikat ditolak | 2) Simpan dengan kode customer/item yang sudah ada. | Ditolak dengan pesan “Kode sudah digunakan.” |
| TC-D1-01-3 | Role selain Admin hanya dapat membaca | 1) Login sebagai Sales Staff (atau role selain Admin). 2) Buka master customer dan item FG, coba tambah/ubah. | Data dapat dibaca; tombol/aksi tulis tidak tersedia dan permintaan tulis langsung ditolak server. |
| TC-D1-01-4 | Data yang sudah dipakai transaksi tidak dapat dihapus, hanya dinonaktifkan | 1) Pilih customer/item FG yang sudah dipakai di SO. 2) Coba hapus, lalu nonaktifkan. | Penghapusan tidak diizinkan; data hanya dapat dinonaktifkan dan riwayat transaksi tetap utuh. |
| TC-D1-01-5 | Master Satuan (units) mencegah kode duplikat dan form item wajib memilih satuan dari dropdown satuan aktif | 1) Tambah satuan dengan kode duplikat (beda huruf besar/kecil, mis. pcs saat PCS sudah ada). 2) Coba simpan item FG/RM dengan unit_id tidak valid atau satuan nonaktif. | Kode satuan duplikat ditolak “Kode sudah digunakan atau belum diisi.”; item dengan satuan tidak valid ditolak “Satuan wajib dipilih dari daftar Master Satuan yang aktif.” |
| TC-D1-01-6 | Admin mendaftarkan konversi satuan jual FG (PCS, PACK, DUS, KARTON, PALLET) pada item_unit_conversions & item bertipe JASA pada items | 1) Login sebagai Admin Master Data, tambah item JASA (Listrik/KWH) pada items tanpa kolom harga. 2) Tambahkan konversi pada item_unit_conversions (1 PACK = 10, 1 DUS = 40, 1 PALLET = 800) untuk item FG. | Item JASA dan konversi satuan jual valid tersimpan |
| TC-D1-02-1 | Simpan skema Progresif atau All-Unit dalam 1 tabel discount_schemes (tiers jsonb) dengan tier valid | 1) Buka Skema Diskon. 2) Simpan skema metode Progresif dengan tier 0–1.000 (0%), 1.001–2.000 (3%), >2.000 (5%). 3) Ulangi dengan metode All-Unit. | Skema Progresif dan All-Unit tersimpan dalam satu tabel discount_schemes (kolom tiers jsonb) berisi 3 tier valid (0–1.000: 0%, 1.001–2.000: 3%, >2.000: 5%); constraint chk_disc_method dan chk_disc_tiers_array aktif. |
| TC-D1-02-2 | Rentang tier tumpang tindih atau persen di luar 0 sampai 100 ditolak | 1) Simpan skema dengan rentang tier yang tumpang tindih. 2) Simpan skema dengan persen diskon 120% atau negatif. | Ditolak dengan pesan “Rentang tier tidak boleh tumpang tindih.” dan “Persentase diskon harus antara 0 dan 100.” |
| TC-D1-02-3 | Floor Price HPP Rp 7.000 dan margin 15% menjadi Rp 8.050, Diskon Maksimal Aman 19,5% | 1) Atur HPP per unit Rp 7.000 dan Margin Minimum 15%. 2) Lihat Floor Price dan Diskon Maksimal Aman. | HPP Rp 7.000 dengan margin minimum 15% menghasilkan Floor Price Rp 8.050 dan Diskon Maksimal Aman 19,5% (harga normal Rp 10.000); klasifikasi 3 zona harga sesuai. |
| TC-D1-02-4 | Aksi Zona Bahaya (Auto-Cap/Hard Block) kosong ditolak | 1) Simpan skema tanpa memilih Aksi Zona Bahaya. | Ditolak dengan pesan “Aksi Zona Bahaya wajib dipilih (Auto-Cap atau Hard Block).” |
| TC-D1-04-1 | Harga Khusus Reject tersimpan terpisah dari harga jual reguler FG | 1) Simpan Skema Harga Khusus Reject untuk item FG. 2) Bandingkan dengan harga jual normal item. | Harga Reject tersimpan terpisah dan tidak mengubah harga jual reguler FG. |
| TC-D1-04-2 | Harga Reject nol atau negatif ditolak | 1) Simpan Harga Khusus Reject bernilai 0. 2) Simpan dengan nilai negatif. | Ditolak dengan pesan “Harga khusus Reject harus lebih dari 0.” |
| TC-D1-05-1 | SO valid tersimpan Draft dengan nomor SO-YYYYMM-XXXX | 1) Login sebagai Sales Staff. 2) Buat SO Reguler dengan customer valid, satu item, qty > 0; sistem otomatis menghitung Harga Jual Normal dari Estimasi HPP D3 + Margin Standar. 3) Simpan. | SO tersimpan berstatus Draft dengan nomor SO-YYYYMM-XXXX dan masih dapat diedit. |
| TC-D1-05-2 | Customer tidak valid, tanpa item, qty ≤ 0, atau harga ≤ 0 ditolak | 1) Login sebagai Sales Staff. 2) Simpan SO dengan customer tidak dipilih. 3) Tanpa item. 4) Qty 0 atau negatif. 5) Harga 0 atau negatif. | Setiap kasus ditolak dengan pesan yang sesuai (mis. “SO harus memiliki minimal satu item.”, “Qty harus berupa angka lebih dari 0.”, “Harga harus berupa angka lebih dari 0.”); SO tidak tersimpan. |
| TC-D1-06-1 | 2.000 pcs, harga Rp 10.000, tier progresif 0%/5%/10% menghasilkan Rp 19.000.000 (Rp 9.500 per pcs) | 1) Login sebagai Sales Staff. 2) Buat SO 2.000 pcs (50 x 40 pcs) dengan Harga Jual Normal Rp 10.000 (hasil Estimasi HPP + Margin Standar), Skema Diskon Progresif Reguler: 0-500 = 0%, 501-1.500 = 5%, di atas 1.500 = 10%. 3) Lihat hasil kalkulasi server. | Total diskon Rp 1.000.000; total Rp 19.000.000 atau Rp 9.500 per pcs. |
| TC-D1-06-2 | Pemesanan multi-satuan (3 PALLET = 2.400 PCS) menghitung harga per Pallet dan mengevaluasi diskon bertingkat berdasarkan qty_ordered_base (PCS) | 1) Login sebagai Sales Staff. 2) Buat SO Reguler 3 PALLET (2.400 PCS), item FG-KTG-AYB (harga normal Rp 12.410/PCS), Skema Diskon Progresif Reguler. 3) Periksa harga per Pallet, diskon, dan total netto. | Harga normal Rp 9.928.000/PALLET; diskon Rp 1.737.400; total netto Rp 28.046.600 (Zona Aman). |
| TC-D1-07-1 | Zona Aman tetap wajib approval: SO berstatus Submitted ke Manager Sales | 1) Login sebagai Sales Staff. 2) Buat SO Reguler dengan harga netto di atas Floor Price dan tidak terkena limit kredit. 3) Simpan dan ajukan. 4) Periksa status dan approval_level. | SO tidak otomatis Approved. Status menjadi Submitted dengan approval_level = Manager Sales dan masuk antrean Manager Sales. |
| TC-D1-07-2 | Zona Peringatan: SO berstatus Submitted ke Manager Sales | 1) Login sebagai Admin Master Data, pasang skema diskon uji All-Unit 20% untuk item FG-KTG-AYB. 2) Login sebagai Sales Staff, pilih customer limit Rp 25 jt tanpa transaksi. 3) Buat SO 1 PALLET (800 PCS), simpan dan ajukan. | Harga netto Rp 9.928/PCS (total Rp 7.942.400), di bawah Floor Price Rp 10.194 dan di atas HPP Rp 8.864. Tampil peringatan Zona Peringatan, SO berstatus Submitted dengan approval_level = Manager Sales. |
| TC-D1-07-3 | SO Zona Bahaya tanpa non_profit_reason / non_profit_notes ditolak saat submit | 1) Login sebagai Sales Staff. 2) Buat SO dengan harga netto di Zona Bahaya. 3) Submit tanpa non_profit_reason atau non_profit_notes. 4) Isi keduanya lalu submit ulang. | Submit tanpa alasan/catatan ditolak. Setelah lengkap, SO berstatus Submitted dengan approval_level = DIREKSI. |
| TC-D1-07-4 | SO DIREKSI (Zona Bahaya) hanya bisa di-approve Manajemen; Manager Sales ditolak 403 | 1) Siapkan SO Submitted dengan approval_level = DIREKSI. 2) Coba Approve sebagai Manager Sales (UI dan API). 3) Approve sebagai Manajemen (d1.so.approve_direksi). 4) Login sebagai Manager Sales, buka Log Viewer, cek catatannya. | Manager Sales ditolak 403 dan status tidak berubah. Manajemen berhasil Approve dan tercatat di log. |
| TC-D1-07-5 | API estimasi HPP D3 gagal: SO tidak tersimpan setengah jadi | 1) Login sebagai Sales Staff. 2) Matikan atau paksa gagal API estimasi HPP D3. 3) Simpan SO Reguler. | SO tidak tersimpan setengah jadi dan muncul pesan “Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.” |
| TC-D1-08-1 | SO-REJ valid bernomor SO-REJ-YYYYMM-XXXX dan tidak memicu PRO/WO | 1) Login sebagai Sales Staff. 2) Pastikan ada saldo WH-DEFECT Siap Jual Reject dan Harga Reject aktif. 3) Buat dan simpan SO-REJ dengan qty ≤ saldo. | SO-REJ tersimpan dengan nomor SO-REJ-YYYYMM-XXXX memakai Harga Khusus Reject; PRO/WO tidak terbentuk di D3. |
| TC-D1-08-2 | Qty melebihi saldo WH-DEFECT ditolak | 1) Login sebagai Sales Staff. 2) Buat SO-REJ dengan qty melebihi saldo WH-DEFECT tersedia. | Ditolak dengan pesan “Qty melebihi saldo stok Reject yang tersedia.” |
| TC-D1-09-1 | Manager Sales menyetujui SO menjadi Approved | 1) Login sebagai Manager Sales. 2) Buka SO berstatus Submitted (Zona Aman/Peringatan) dan pilih Approve. 3) Login sebagai Manager Sales, buka Log Viewer, cek catatannya. | Status SO menjadi Approved dan SO dapat dibaca D3 dan D4; aksi tercatat di log. |
| TC-D1-09-2 | Manager Sales mengembalikan SO ke Draft dengan catatan revisi | 1) Pilih SO Submitted. 2) Pilih Kembalikan ke Draft dengan mengisi catatan revisi. | SO kembali berstatus Draft (Returned for Revision) beserta catatan revisi; Sales dapat merevisi dan mengajukan ulang. |
| TC-D1-09-3 | Pengembalian ke Draft tanpa catatan revisi ditolak | 1) Pilih Kembalikan ke Draft tanpa mengisi catatan revisi. | Ditolak dengan pesan “Catatan revisi wajib diisi.”; status SO tidak berubah. |
| TC-D1-09-4 | Hak approve SO sesuai peran: hanya Manager Sales atau Manajemen (Direksi) | 1) Login sebagai Sales Staff atau role lain, coba Approve SO berstatus Submitted (UI dan API langsung). 2) Login sebagai Manajemen, Approve SO Manager Sales lainnya. | Role selain Manager Sales/Manajemen ditolak dengan pesan “Anda tidak memiliki hak akses untuk menyetujui SO.” Manajemen berhasil Approve. |
| TC-D1-09-5 | SO Approved tidak dapat dibatalkan atau dikembalikan; persetujuan ganda hanya diproses sekali | 1) Buka SO berstatus Approved. 2) Cari aksi Cancel atau kembalikan ke Draft. 3) Kirim dua request Approve bersamaan pada SO Submitted. | Tidak ada aksi pembatalan/pengembalian untuk SO Approved. Persetujuan ganda hanya diproses sekali; yang kedua ditolak “SO ini sudah diproses dan tidak dapat diubah.” |
| TC-D1-10-1 | qty_delivered, qty_remaining, dan status SO mengikuti DO serta tampil pada laporan pemenuhan dalam satuan pesanan dan PCS dasar | 1) Buat DO parsial dan DO penuh dari SO Approved hingga diterima. 2) Buka Laporan Status Pemenuhan SO dan pantau qty dipesan, terkirim, dan sisa. | Status SO berubah Approved ke Partially Delivered lalu Fully Delivered. Laporan menampilkan qty dipesan, terkirim, dan sisa dalam satuan pesanan serta PCS dasar sesuai DO. |
| TC-D1-10-2 | Laporan Status Pemenuhan SO memakai filter periode, pelanggan, item, tipe SO, dan status SO dengan akses role yang benar | 1) Login bergantian sebagai Sales Staff, Manager Sales, Manajemen, dan Admin Master Data. 2) Buka reports/so-status dan terapkan filter periode, pelanggan, item, tipe SO, dan status SO. 3) Bandingkan hasilnya dengan data SO dan DO. | Keempat role yang berhak dapat membuka laporan. Hasil filter menampilkan qty dipesan, terkirim, dan sisa dalam satuan pesanan dan PCS dasar secara akurat. |
| TC-D1-11-1 | RET dari DO Diterima tersimpan Pending QC dengan nomor RET-YYYYMM-XXXX | 1) Login sebagai Sales Staff. 2) Pilih DO berstatus Diterima. 3) Ajukan retur dengan item dan qty valid. | RET tersimpan berstatus Pending QC dengan nomor RET-YYYYMM-XXXX, tanpa unggah foto/video. |
| TC-D1-11-2 | Retur untuk pesanan di bawah 1.000 PCS ditolak | 1) Login sebagai Sales Staff. 2) Buka Ajukan Retur, pilih DO-202612-0002 (pesanan 20 PCS). 3) Isi qty retur dan keluhan customer, lalu ajukan. | Retur ditolak karena pesanan item di bawah 1.000 PCS, dan data retur tidak tersimpan. |
| TC-D1-11-3 | DO belum berstatus Diterima ditolak | 1) Login sebagai Sales Staff. 2) Pastikan ada DO berstatus Siap Kirim atau Kirim. 3) Buka Ajukan Retur, lalu cek daftar dropdown No. DO. | DO berstatus Siap Kirim atau Kirim tidak muncul di dropdown, sehingga retur tidak dapat diajukan. Hanya DO berstatus Diterima yang bisa dipilih. |
| TC-D1-11-4 | Retur > 20% kumulatif per item di SO atau pesanan &lt; 1.000 PCS wajib exception_notes | 1) Login sebagai Sales Staff. 2) Ajukan retur yang total kumulatifnya > 20% qty item SO atau berasal dari SO &lt; 1.000 PCS tanpa mengisi exception_notes. 3) Isi exception_notes lalu ajukan. | Tanpa catatan ditolak. Dengan catatan, retur tersimpan dengan flag exceeds_qty_limit = true / below_min_order_qty = true dan tampil di antrean approval Manager Sales. |
| TC-D1-12-1 | QC menolak klaim: status RET yang dilihat Sales menjadi Cancelled | 1) Login sebagai Sales Staff, ajukan retur sampai berstatus Pending QC. 2) Login sebagai QC Inspector, periksa IR historis, nyatakan barang bagus (Tolak Klaim). 3) Login kembali sebagai Sales Staff, buka Detail Retur. | Status RET di sisi Sales menjadi Cancelled dan Dokumen Bukti IR tampil di Detail Retur. |
| TC-D1-12-2 | Verified Defect diteruskan ke Manager Sales dan di-ACC menjadi Approved | 1) QC menetapkan RET sebagai Verified Defect. 2) Login sebagai Manager Sales, buka antrean ACC dan setujui. | RET masuk antrean ACC Manager Sales dan setelah di-ACC berstatus Approved. |
| TC-D1-12-3 | RET Approved dan Replacement In Progress yang masih punya sisa tampil untuk PRO Tambahan Retur, lalu Completed sesudah DO Pengganti terkirim | 1) Periksa daftar retur siap produksi saat RET Approved dan masih ada sisa belum dialokasikan. 2) Warehouse Staff memposting Return Receipt sehingga RET menjadi Replacement In Progress. 3) Terbitkan PRO Tambahan dan DO Pengganti hingga terkirim. | RET tampil di D3 pada status Approved maupun Replacement In Progress selama sisa qty belum dialokasikan ke PRO. Sesudah DO Pengganti terkirim status menjadi Completed dan SO kembali Fully Delivered. |
| TC-D1-13-1 | Laporan Penjualan hanya mengambil SO Approved, Partially Delivered, dan Fully Delivered serta menghitung Net Sales dengan benar | 1) Siapkan SO Draft, Approved, Partially Delivered, dan Fully Delivered beserta retur, diskon, dan penjualan reject pada satu periode. 2) Buka reports/sales sebagai Sales Staff, Manager Sales, Manajemen, dan Admin Master Data dengan filter periode, pelanggan, item, dan tipe SO. | SO Draft tidak masuk laporan. Net Sales sama dengan Penjualan Kotor dikurangi Retur dan Diskon lalu ditambah Penjualan Reject, sesuai hitungan manual untuk data yang lolos filter. |
| TC-D1-13-2 | Sales Staff tidak dapat membuka Laporan Laba Rugi | 1) Login sebagai Sales Staff. 2) Buka menu atau URL Laporan Laba Rugi. | Akses ditolak dengan pesan “Anda tidak memiliki hak akses untuk melihat Laporan Laba Rugi.” |
| TC-D1-14-1 | GET SO Approved/Partially Delivered mengembalikan sisa qty | 1) Panggil GET endpoint SO Approved/Partially Delivered dari D3/D4. | Respons memuat SO berstatus Approved/Partially Delivered beserta sisa qty (qty_remaining); SO berstatus lain tidak ikut. |
| TC-D1-16-1 | Admin Master membuat Customer: credit_limit diabaikan backend, default 0 & TOP 14 hari | 1) Login sebagai Admin Master Data. 2) Buat Customer baru (coba sisipkan field credit_limit lewat form/POST). 3) Periksa data Customer di DB. | Customer tersimpan dengan credit_limit = 0.00 dan payment_term_days = 14; input credit_limit dari Admin diabaikan. |
| TC-D1-16-2 | Perubahan credit_limit hanya oleh Manager Sales / Manajemen dengan alasan wajib dan tercatat di log | 1) Login sebagai Admin Master / Sales, coba ubah credit_limit. 2) Login sebagai Manager Sales atau Manajemen, buka Detail Customer, ubah credit_limit + isi alasan lalu simpan. 3) Login sebagai Manager Sales, buka Log Viewer, cek catatannya. | Admin Master dan Sales ditolak 403 (read-only). Manager Sales/Manajemen berhasil mengubah limit dan event CREDIT_LIMIT_UPDATE tercatat di Master Log Activity. |
| TC-D1-17-1 | Limit kredit a: piutang cukup, opsi LUNAS_DULU dan DP aktif | 1) Login sebagai Sales Staff. 2) Pakai customer limit Rp 25 jt tanpa transaksi. Siapkan piutang dari 1 DO belum lunas 1 PALLET (Rp 9.741.850) dan 1 SO aktif belum terkirim 1 PALLET, item FG-KTG-AYB (harga normal Rp 12.410/PCS). 3) Buat SO baru 1 PALLET. | Limit tersedia Rp 5.516.300, kurang Rp 4.225.550. Opsi LUNAS_DULU dan DP aktif. SO tersimpan sebagai Draft. |
| TC-D1-17-2 | Limit kredit b: tanpa piutang, hanya opsi DP aktif | 1) Login sebagai Sales Staff. 2) Pilih customer limit Rp 25 jt, piutang Rp 0, eksposur berjalan Rp 22.395.324. 3) Buat SO baru 3 PALLET, item FG-KTG-AYB (harga normal Rp 12.410/PCS). | Limit tersedia Rp 2.604.676, kurang Rp 25.441.924, proyeksi Rp 50.441.924. Hanya opsi DP aktif. SO tersimpan sebagai Draft. |
| TC-D1-17-3 | Limit kredit c: piutang belum cukup, LUNAS_DULU nonaktif | 1) Login sebagai Sales Staff. 2) Pakai customer limit Rp 25 jt tanpa transaksi. Siapkan 1 DO belum lunas 40 PCS (Rp 496.400) dan 2 SO aktif belum terkirim @ 1 PALLET, item FG-KTG-AYB (harga normal Rp 12.410/PCS). 3) Buat SO baru 1 PALLET. | Limit tersedia Rp 5.019.900, kurang Rp 4.721.950. Hanya opsi DP aktif; LUNAS_DULU nonaktif. SO tersimpan sebagai Draft. |
| TC-D1-17-4 | Kredit aman (kurang &lt;= 0) menyembunyikan panel jaminan/DP tanpa error validasi | 1) Login sebagai Sales Staff. 2) Pilih customer dengan limit tersedia >= total SO baru. 3) Simpan dan ajukan SO tanpa mengisi DP. | Panel opsi kredit/DP tersembunyi, tidak muncul error “Nilai jaminan harus lebih dari 0”, dan SO langsung masuk Submitted (Manager Sales). |
| TC-D1-17-5 | Validasi backend menolak LUNAS_DULU jika dipaksa saat piutang &lt; kurang atau piutang = 0 | 1) Login sebagai Sales Staff. 2) Pada Skenario b atau c, kirim POST/request langsung dengan settlement_option = LUNAS_DULU. | Backend menolak dengan error VAL-040 (pelunasan tidak mencukupi / tidak ada piutang); SO tidak lolos. |
| TC-D1-17-6 | Draft tidak memotong limit & SO kena limit selalu tersimpan sebagai Draft | 1) Login sebagai Sales Staff. 2) Buat SO baru yang melebihi limit tersedia lalu klik tombol simpan/ajukan. 3) Periksa status SO dan cek open_so_exposure customer saat membuat SO lain. | SO tersimpan berstatus Draft (Menunggu pelunasan / Menunggu DP). Nilai Draft tersebut tidak menambah open_so_exposure. |
| TC-D1-17-7 | Minimal DP dan total netto sama antara tampilan dan server | 1) Login sebagai Sales Staff. 2) Buat SO yang melebihi limit kredit customer. 3) Catat total netto dan minimal DP yang tampil di layar. 4) Isi DP di bawah minimal, lalu simpan. 5) Ganti dengan DP sesuai minimal, lalu simpan. | Angka DP otomatis memakai titik ribuan. DP di bawah minimal ditolak dengan nominal minimal yang sama seperti di layar. DP sesuai minimal tersimpan, dan total netto di Detail SO sama dengan di form. |
| TC-D1-18-1 | Rencana DP di Create SO belum memotong limit sampai dikonfirmasi di Detail SO | 1) Login sebagai Sales Staff. 2) Pada SO skenario 17-2 (kurang Rp 25.441.924), isi Rencana Nominal DP Rp 25.441.924, simpan. 3) Buka Detail SO. | DP Terkonfirmasi masih Rp 0, status tetap Menunggu DP, dan tampil keterangan rencana DP belum dikonfirmasi. |
| TC-D1-18-2 | Konfirmasi DP memotong limit efektif SO dan menandai Siap dilanjutkan (tidak auto-submit) | 1) Login sebagai Sales Staff. 2) Pada Draft SO skenario 17-2 (nilai Rp 28.046.600), klik Konfirmasi DP Rp 25.441.924, isi data wajib dan bukti transfer. 3) Simpan lalu cek status SO. | DP tersimpan CONFIRMED di payment_confirmations. Nilai efektif SO menjadi Rp 2.604.676, status Draft menjadi Siap dilanjutkan, SO tidak terkirim otomatis; tombol Submit SO ke Approval muncul. |
| TC-D1-18-3 | SO yang hanya terkena limit kredit / DP (bukan Zona Bahaya) masuk approval Manager Sales | 1) Login sebagai Sales Staff. 2) Submit Draft SO Siap dilanjutkan dengan hpp_zone = AMAN (sebelumnya kena limit/DP). | approval_level ditetapkan Manager Sales (bukan DIREKSI) dan masuk antrean Manager Sales. |
| TC-D1-18-4 | Refund DP saat Draft SO ber-DP dibatalkan | 1) Login sebagai Sales Staff. 2) Pada Draft SO yang sudah memiliki DP CONFIRMED, klik Refund DP. 3) Periksa payment_confirmations, sales_orders, dan audit log. 4) Login sebagai Manager Sales, buka Log Viewer, cek catatannya. | Status pembayaran menjadi REFUNDED, refunded_by/at terisi, guarantee_status = DIKEMBALIKAN, dan event PAYMENT_DP_REFUNDED tercatat di log. |
| TC-D1-18-5 | Skenario d: Dua Draft SO Siap dilanjutkan bersamaan, limit hanya cukup satu (row lock customers) | 1) Login sebagai Sales Staff. 2) Siapkan 2 Draft SO yang sama-sama cukup bila hanya salah satu yang diajukan. 3) Submit keduanya bersamaan / berurutan. | Transaksi mengunci baris customers (FOR UPDATE). Submit pertama berhasil; submit kedua (dan/atau approve kedua) ditolak VAL-040 karena limit sudah terpakai. |
| TC-D1-18-6 | Notifikasi Draft SO kena limit tampil di Dashboard Sales dan Daftar SO | 1) Login sebagai Sales Staff. 2) Pastikan ada Draft SO berstatus Menunggu pelunasan, Menunggu DP, atau Siap dilanjutkan. 3) Buka Dashboard Sales dan Daftar SO. | Notifikasi menampilkan nama customer, nomor SO, label status, nominal kurang (jika ada), dan tombol Buka SO yang menuju detail SO. |
| TC-D1-19-1 | Tandai Lunas DO / Konfirmasi DP wajib data lengkap + bukti transfer + checkbox konfirmasi dana | 1) Login sebagai Sales Staff. 2) Buka Detail SO dengan DO BELUM LUNAS, klik Tandai Lunas. 3) Coba submit tanpa bukti (metode TRANSFER) atau tanpa centang "Pastikan dana sudah diterima". 4) Isi lengkap (nominal, tanggal bayar, metode, nomor referensi unik, bukti) & submit. 5) Login sebagai Manager Sales, buka Log Viewer, cek catatannya. | Submit tidak lengkap ditolak backend. Saat lengkap, payment_confirmations tersimpan (confirmed_by/at), DO menjadi LUNAS, dan event PAYMENT_PAID tercatat di log. |
| TC-D1-19-2 | Pelunasan DO dengan nominal kurang dari total tagihan ditolak backend | 1) Login sebagai Sales Staff. 2) Pada DO tagihan Rp 19 jt, coba input nominal pelunasan Rp 18 jt lalu submit. | Backend menolak dengan pesan nominal pembayaran kurang dari total tagihan DO; status DO tetap BELUM. |
| TC-D1-19-3 | Skenario e: Nomor referensi pembayaran duplikat ditolak lintas DO dan DP | 1) Login sebagai Sales Staff. 2) Konfirmasi DP atau pelunasan DO dengan referensi TRF-DUP-001. 3) Gunakan lagi TRF-DUP-001 (termasuk huruf besar/kecil berbeda) pada pembayaran lain. | Ditolak backend karena nomor referensi sudah pernah dipakai (UNIQUE). |
| TC-D1-19-4 | Validasi file bukti transfer (tipe & ukuran) dan akses file berproteksi login/role | 1) Login sebagai Sales Staff. 2) Upload file non-JPG/PNG/PDF atau ukuran > 2 MB. 3) Upload JPG/PNG/PDF &lt;= 2 MB. 4) Coba buka URL sales/payments/{id}/proof tanpa login / dengan role tidak berhak, lalu dengan Sales/Manager Sales/Manajemen. | Tipe salah / > 2 MB ditolak. File valid tersimpan dengan nama acak di writable/uploads/payment_proofs/. Akses tanpa login/role tidak berhak ditolak; Sales/Manager Sales/Manajemen berhasil membuka. |
| TC-D1-19-5 | DO PENGGANTI punya payment_status & payment_due_date NULL; DO LUNAS & SO Fully Delivered menurunkan eksposur live | 1) Login sebagai Sales Staff. 2) Buat & terima DO PENGGANTI, cek kolom pembayaran. 3) Lunasi DO billable hingga SO Fully Delivered. 4) Cek credit_exposure di Detail Customer / Create SO dan bandingkan dengan Snapshot di Detail SO lama. | DO PENGGANTI bernilai NULL pada status & jatuh tempo bayar. Eksposur live turun (limit tersedia naik), sedangkan Snapshot di Detail SO tetap historis. |
| TC-D1-20-1 | Dashboard Manajemen (mgmt_jfn) dan akses seluruh laporan | 1) Login sebagai mgmt_jfn (role manajemen). 2) Buka Dashboard Manajemen, Laporan Penjualan, Status SO, Laba Rugi, dan Audit Log. | Seluruh halaman dan fitur ekspor PDF/Excel dapat diakses tanpa error 403. |
| TC-D1-20-2 | Export PDF Detail SO (Reguler & Reject) & Detail Retur berkop resmi dengan 2 kolom tanda tangan | 1) Login sebagai Sales Staff. 2) Buka Detail SO dan Detail Retur, klik Cetak / Export PDF. 3) Periksa kop surat, isi dokumen, dan blok tanda tangan. | PDF terunduh rapi berkop PT Jatim Food Nusantara. Area tanda tangan SO hanya 2 kolom (Dibuat Oleh (Sales) & Disetujui Oleh dengan QR, tanpa Diperiksa Manager Sales). |
| TC-D1-20-3 | Verifikasi QR dokumen publik (verify/doc/{type}/{id}/{token}) valid & anti-tamper | 1) Buka URL dari QR pada PDF SO/Retur tanpa login. 2) Ubah 1 karakter token pada URL lalu buka kembali. | Token asli menampilkan status VALID beserta metadata dokumen tanpa perlu login. Token yang diubah menampilkan TIDAK VALID. |
| TC-D1-20-4 | Master Log Activity menampilkan event baru pembayaran, jaminan, dan limit kredit | 1) Lakukan konfirmasi pelunasan DO, konfirmasi DP, refund DP, submit SO ber-DP, dan ubah credit_limit. 2) Login sebagai Manager Sales, buka Log Viewer. | Muncul event PAYMENT_PAID, PAYMENT_DP_CONFIRMED, PAYMENT_DP_REFUNDED, SUBMIT_WITH_GUARANTEE, dan CREDIT_LIMIT_UPDATE lengkap dengan aktor dan waktu WIB. |
| **Domain D2: Warehouse & Inventory** |  |  |  |
| TC-D2-01-1 | Admin menambah gudang dan lokasi valid | 1) Login sebagai Admin Master Data. 2) Tambah gudang (WH-RM/WH-FG/WH-DEFECT) dan lokasi dengan gudang induk valid. | Gudang dan lokasi tersimpan dan tampil pada daftar master. |
| TC-D2-01-2 | Kode gudang atau lokasi duplikat ditolak | 1) Simpan gudang atau lokasi dengan kode yang sudah ada. | Ditolak dengan pesan “Kode gudang atau lokasi sudah digunakan.” |
| TC-D2-01-3 | Lokasi yang masih bersaldo tidak dapat dinonaktifkan | 1) Pilih lokasi yang masih memiliki saldo stok. 2) Coba nonaktifkan. | Ditolak dengan pesan “Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.” |
| TC-D2-01-4 | Warehouse Staff hanya dapat membaca master | 1) Login sebagai Warehouse Staff. 2) Buka master gudang/lokasi dan coba tambah atau ubah. | Data hanya dapat dibaca; aksi tulis tidak tersedia dan ditolak server. |
| TC-D2-02-1 | Receiving valid tipe Perusahaan (wajib No. Dokumen Supplier) menghasilkan Batch/Lot unik dan stok WH-RM bertambah | 1) Login sebagai Warehouse Staff dan buka form Receiving RM. 2) Pilih Jenis Supplier = Perusahaan, isi No. Dokumen Supplier, item RM, lokasi WH-RM, qty, tanggal terima, dan expired_date valid lalu posting. | Receiving tersimpan dengan supplier_type = PERUSAHAAN, nomor Batch/Lot unik terbentuk, stok WH-RM bertambah, mutasi IN tercatat di stock_ledger dan master_log_activities. |
| TC-D2-02-2 | expired_date kosong atau qty ≤ 0 ditolak | 1) Posting Receiving RM dengan expired_date kosong. 2) Posting dengan qty 0 atau negatif. | Ditolak dengan pesan “Tanggal kedaluwarsa wajib diisi dan harus lebih besar dari tanggal terima.” dan “Kuantitas penerimaan harus berupa angka lebih besar dari 0.” |
| TC-D2-02-3 | Receiving RM tipe UMKM / Toko Kelontong menyembunyikan input No. Dokumen Supplier dan menyimpan supplier_doc_ref = NULL | 1) Login sebagai Warehouse Staff dan buka form Receiving RM. 2) Pilih Jenis Supplier = UMKM / Toko Kelontong, amati input No. Dokumen Supplier, lalu simpan penerimaan RM valid. 3) Uji juga submit tipe Perusahaan tanpa No. Dokumen Supplier. 4) Periksa tabel rm_receivings di PostgreSQL. | Saat UMKM dipilih, kolom No. Dokumen Supplier disembunyikan di form dan tersimpan supplier_type = UMKM dengan supplier_doc_ref = NULL; saat Perusahaan dipilih tanpa No. Dokumen Supplier, server menolak dengan validasi wajib isi dokumen supplier. |
| TC-D2-02-4 | Daftar Receiving RM menampilkan tabel ringkas dengan dropdown rincian per baris (No. Batch/Lot, Bahan Baku, Lokasi WH-RM, Qty, Satuan) & tombol Buka/Tutup Semua | 1) Buka halaman daftar Receiving RM (/warehouse/receiving) yang memiliki dokumen multi-item (mis. 9 bahan baku di LOC-RM-A1 & LOC-RM-A2). 2) Klik baris RCV atau tombol Rincian, serta uji tombol Buka Semua / Tutup Semua. | Baris utama tabel tampil ringkas 1 baris tanpa menumpuk teks panjang sehingga tombol Lihat Detail di kanan utuh; saat dropdown dibuka tampil sub-tabel berisi No. Batch/Lot, Bahan Baku, Lokasi WH-RM, Qty Diterima, Satuan terpisah, dan Status Umur per baris. |
| TC-D2-03-1 | Setiap mutasi IN/OUT tercatat per item, gudang, lokasi, Batch/Lot, expired_date, dan so_id | 1) Lakukan Receiving RM, SPBB, IR Receipt, dan DO. 2) Periksa Stock Ledger. | Setiap mutasi IN/OUT tercatat per item, gudang, lokasi, Batch/Lot, expired_date, dan so_id. |
| TC-D2-03-2 | Saldo stok sama dengan total mutasi pada ledger | 1) Jumlahkan seluruh mutasi IN dan OUT suatu item/batch pada ledger. 2) Bandingkan dengan saldo yang ditampilkan. | Saldo stok sama dengan total mutasi pada ledger. |
| TC-D2-04-1 | Kartu Stok menampilkan riwayat dan saldo terbaru | 1) Buka Kartu Stok untuk satu item dan filter periode. | Riwayat mutasi dan saldo terbaru tampil real-time. Rentang tanggal terbalik ditolak dengan pesan “Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.” |
| TC-D2-04-2 | Rekap Saldo Gudang menampilkan status umur batch bersama saldo (Masuk IN, Keluar OUT, Saldo Akhir, & Satuan terpisah) | 1) Buka Kartu Stok/saldo untuk batch dengan expired_date berbeda. | Status umur batch (Aktif, Near-Expiry, Expired) tampil bersama saldo. |
| TC-D2-04-3 | Rekap Saldo Gudang dikelompokkan per Item (Accordion) dengan agregasi Total Masuk (IN), Total Keluar (OUT), Total Saldo Akhir, & Satuan terpisah | 1) Buka halaman Rekap Saldo Gudang dengan item yang memiliki lebih dari 1 batch. 2) Periksa angka agregat pada header grup item sebelum dibuka, lalu buka accordion (dan uji tombol Buka Semua / Tutup Semua). | Header grup menampilkan Total Masuk (IN), Total Keluar (OUT), Total Saldo Akhir, dan kolom Satuan terpisah (nilai nol tampil 0 bukan -); saat dibuka menampilkan rincian seluruh batch item tersebut beserta baris subtotal. |
| TC-D2-05-1 | Batch bahan baku (WH-RM) ≤ 14 hari berstatus Near-Expiry dan muncul peringatan | 1) Buat batch bahan baku (WH-RM) dengan expired_date ≤ 14 hari dari hari ini. 2) Buka Dashboard Gudang. | Batch berstatus Near-Expiry dan peringatan muncul di Dashboard Gudang. |
| TC-D2-05-2 | Batch Expired diblokir dari pemakaian | 1) Buat batch dengan expired_date yang sudah lewat. 2) Coba pakai pada SPBB/alokasi. | Batch berstatus Expired dan diblokir dengan pesan “Batch/Lot sudah kedaluwarsa (Expired) dan tidak dapat dikeluarkan.” |
| TC-D2-05-3 | Bahan sisa di WH-PROD menampilkan expired_date & peringatan Near-Expiry di halaman Produksi (D3) dan diblokir bila sudah Expired | 1) Siapkan 2 batch bahan sisa di WH-PROD: satu berstatus Near-Expiry (≤ 14 hari) dan satu Expired. 2) Buka halaman Produksi (D3) dan coba rilis WO baru menggunakan bahan tersebut. | Halaman Produksi menampilkan expired_date dan peringatan Near-Expiry untuk batch sisa ≤ 14 hari, serta memblokir batch Expired agar tidak dipakai produksi maupun dihitung sebagai pengurang SPBB. |
| TC-D2-06-1 | Rilis SPBB Awal L1 sampai L3 sekaligus membentuk SPBB Draft ke D2 dan tetap Released saat stok WH-RM kurang | 1) Buat PRO dengan stok salah satu item WH-RM kurang. 2) Jalankan rilis semua SPBB Awal L1 sampai L3. 3) Buka dokumen SPBB di D2 dan halaman prosesnya. | WO tetap Released. SPBB Draft tetap diterbitkan untuk level yang membutuhkan dan menyimpan pro_id serta wo_id. Item tampil Stok Kurang atau Stok Kosong dan tersedia tombol + Terima / Restok RM ke warehouse/receiving/create dengan item dan qty kebutuhan. |
| TC-D2-06-2 | SPBB Awal diterbitkan sekaligus untuk L1, L2, dan L3 saat PRO dimulai | 1) Mulai PRO dan jalankan rilis semua SPBB Awal. 2) Amati dokumen SPBB untuk L1, L2, dan L3 sebelum eksekusi WO berjalan. | Nomor batch produksi terbentuk saat PRO dimulai, 3 SPBB Awal (L1, L2, L3) terbit serentak berstatus Requested sebelum eksekusi WO, duplikasi SPBB Awal per WO ditolak, dan WO berikutnya menunggu WO sebelumnya Completed dan lulus QC. |
| TC-D2-06-3 | Kebutuhan yang 100 persen tertutup WH-PROD tidak menerbitkan SPBB Awal dan PROD_CONSUME tetap tercatat | 1) Pastikan saldo sisa aktif WH-PROD cukup 100 persen untuk kebutuhan satu level dan belum Expired. 2) Rilis semua SPBB Awal PRO. 3) Selesaikan WO level tersebut dan pastikan lulus QC, lalu periksa ledger. | Tidak ada SPBB Awal untuk level yang tertutup penuh oleh WH-PROD dan WO tetap dapat dieksekusi. Sesudah WO Completed dan lulus QC, PROD_CONSUME tetap mengurangi saldo WH-PROD secara FEFO. Level lain yang belum tertutup tetap mendapat SPBB sesuai selisih kebutuhannya. |
| TC-D2-07-1 | Batch diurutkan berdasarkan expired_date terdekat | 1) Siapkan beberapa batch RM yang sama dengan expired_date berbeda. 2) Buat SPBB. | Batch diurutkan berdasarkan expired_date terdekat (FEFO) dan rekomendasi alokasi mengikuti urutan itu. |
| TC-D2-07-2 | Saldo batch terdekat kurang: alokasi dipecah ke batch berikutnya (split batch) | 1) Buat SPBB dengan qty lebih besar dari saldo batch terdekat. | Alokasi dipecah (split batch): batch terdekat dihabiskan, sisanya diambil dari batch berikutnya. |
| TC-D2-07-3 | Batch Expired tidak dialokasikan | 1) Siapkan batch Expired dengan saldo. 2) Buat SPBB yang membutuhkan item tersebut. | Batch Expired tidak dialokasikan dan tidak muncul sebagai pilihan. |
| TC-D2-08-1 | Stok RM aktif cukup dan API menyatakan tersedia untuk kebutuhan resep ditambah cadangan | 1) Pastikan saldo RM aktif cukup untuk qty_required yang berasal dari qty_recipe ditambah qty_reserve. 2) Panggil API ketersediaan stok dari D3. | Kueri ketersediaan RM D2 menjumlahkan saldo aktif gabungan WH-PROD dan WH-RM (mengecualikan batch Expired) dan menyatakan tersedia (shortage = 0) untuk total kebutuhan qty_recipe + qty_reserve (Cadangan Rework). |
| TC-D2-08-2 | Stok RM aktif kurang dan API memberi rincian kekurangan tanpa menahan WO menjadi Pending Material | 1) Pastikan saldo RM aktif kurang dari qty_required. 2) Panggil API ketersediaan stok lalu jalankan rilis semua SPBB Awal. | API menyatakan stok tidak tersedia beserta rincian kekurangan (contoh stok 10 dari kebutuhan 35, kurang 25). WO tetap Released, SPBB Awal tetap terbit lengkap dengan pro_id dan wo_id, dan tombol restok menuju receiving/create tersedia pada SPBB Gudang. |
| TC-D2-09-1 | Accepted masuk WH-FG (dengan so_id dan expired_date), Rejected masuk WH-DEFECT, Hold tidak diposting | 1) Kirim hasil IR dari D4 ke POST /api/v1/inventory/qc-receipt dengan Accepted, Rejected, dan Hold terisi. | Accepted masuk WH-FG (terkunci sales_order_id, dengan expired_date), Rejected masuk WH-DEFECT dengan sub-batch -RJ, dan Hold tidak diposting; semuanya dalam satu DB Transaction. |
| TC-D2-09-2 | Dokumen IR tidak valid ditolak dan dikembalikan ke QC | 1) Kirim dokumen IR yang tidak valid (mis. expired_date kosong atau sudah diposting). | IR dengan expired_date kosong maupun IR yang sudah pernah diposting ditolak; stock_balances dan stock_ledger tidak berubah. |
| TC-D2-10-1 | Hasil Accepted PRO konsolidasi dialokasikan per so_id sesuai qty_allocated | 1) Selesaikan IR untuk PRO konsolidasi dari dua SO dengan qty_allocated berbeda. | Hasil Accepted dialokasikan ke WH-FG per so_id sesuai qty_allocated masing-masing SO. |
| TC-D2-10-2 | PRO konsolidasi dengan qty_accepted &lt; qty_target dialokasikan ke WH-FG mengikuti urutan priority_order & memperbarui qty_fulfilled | 1) Buat PRO konsolidasi 800 pcs (mis. PRO-202612-0011, batch BTH-PRO-202612-000016) untuk Prioritas #1 SO-202612-0016 (priority_order = 1, qty_allocated = 400) dan Prioritas #2 SO-202612-0008 (priority_order = 2, qty_allocated = 400), lalu rilis & posting seluruh SPBB Awal di Gudang (D2). 2) Eksekusi WO L1 (Penggorengan), L2 (Pembumbuan), dan L3 (Pengemasan) secara berjenjang hingga masing-masing lulus QC lini, lalu input PRO Result dengan qty_produced = 800 pcs. 3) Login sebagai QC Inspector dan simpan Final Inspection Report (IR) dengan Accepted = 700 pcs dan Rejected = 100 pcs. 4) Login sebagai Warehouse Staff dan posting IR Receipt, lalu periksa tabel pro_so_allocations, stock_balances, stock_ledger, serta halaman Detail PRO. | Stok Accepted (700 pcs) masuk ke WH-FG menggunakan batch produksi BTH-PRO-202612-000016 dan dialokasikan berurutan mengikuti priority_order: Prioritas #1 SO-202612-0016 terpenuhi penuh 400 pcs (qty_fulfilled = 400) dan Prioritas #2 SO-202612-0008 menerima sisa 300 pcs (qty_fulfilled = 300) masing-masing terkunci sesuai sales_order_id di WH-FG. Sisa kekurangan 100 pcs pada SO-202612-0008 tetap terbuka untuk PRO Tambahan berikutnya, sedangkan 100 pcs Rejected masuk ke WH-DEFECT memakai sub-batch turunan BTH-PRO-202612-000016-RJ tanpa sales_order_id. |
| TC-D2-11-1 | RR untuk RET Approved masuk WH-DEFECT dan qty_delivered SO turun | 1) Login sebagai Warehouse Staff. 2) Posting Return Receipt untuk RET Approved dengan qty_received ≤ qty_return. | RR-YYYYMM-XXXX tersimpan, barang masuk WH-DEFECT, dan qty_delivered SO turun melalui API D1. |
| TC-D2-11-2 | RET belum Approved tidak dapat diposting | 1) Posting Return Receipt untuk RET berstatus selain Approved. | Return Receipt hanya dapat diposting untuk dokumen RET berstatus Approved; RET berstatus lain tidak muncul pada antrean. |
| TC-D2-11-3 | qty_received melebihi qty_return ditolak | 1) Posting Return Receipt dengan qty_received lebih besar dari qty_return. | Ditolak dengan pesan “Kuantitas diterima harus > 0 dan tidak boleh melebihi qty_return.” |
| TC-D2-11-4 | Return Receipt wajib mengisi expired_date (acuan source_batch_id DO) sehingga batch baru di batches tidak gagal NOT NULL | 1) Posting Return Receipt tanpa mengisi expired_date. 2) Isi source_batch_id (dari do_dispatch_allocations) dan expired_date valid lalu posting. | Tanpa expired_date ditolak “Tanggal kedaluwarsa barang retur wajib diisi sesuai batch asal atau kemasan fisik.” Dengan expired_date valid, batch baru (source_type = RETURN_RECEIPT) terbentuk di batches dan masuk WH-DEFECT tanpa error constraint. |
| TC-D2-12-1 | DO Reguler atau Pengganti memakai WH-FG dan DO-REJ memakai WH-DEFECT dengan stok tersedia yang terlihat sebelum posting | 1) Buka daftar SO terbuka dan form DO Reguler, DO Pengganti, serta DO-REJ. 2) Periksa stok tersedia WH-FG dan WH-DEFECT dalam satuan pesanan dan PCS dasar. 3) Posting barang keluar yang valid. | Form menampilkan Stok Tersedia dari gudang sumber yang benar. DO valid menjadi Kirim, mutasi OUT tercatat, dan API D1 PATCH delivery-progress dipanggil. |
| TC-D2-12-2 | Qty DO melebihi stok tersedia memberi peringatan Stok Kurang dan posting ditolak | 1) Isi qty DO Reguler melebihi stok WH-FG milik SO. 2) Isi qty DO-REJ melebihi stok WH-DEFECT. 3) Coba simpan dan posting keduanya. | Form menampilkan peringatan Stok Kurang. Penyimpanan atau posting yang melebihi saldo gudang sumber ditolak dan tidak ada mutasi OUT yang tercatat. |
| TC-D2-12-3 | DO yang bukan Siap Kirim ditolak | 1) Posting ulang DO yang sudah berstatus Kirim atau Diterima. | DO berstatus Kirim atau Diterima tidak muncul pada antrean sehingga tidak dapat diposting ulang oleh Warehouse Staff. |
| TC-D2-12-4 | Barang Keluar DO mencatat detail picking batch & lokasi rak pada do_dispatch_allocations (mendukung split batch & traceability retur) | 1) Siapkan stok WH-FG milik SO pada dua batch/rak berbeda (mis. 500 + 450 pcs). 2) Posting Barang Keluar DO 950 pcs dengan split picking 2 batch/rak; coba juga total picking tidak sama dengan qty DO. | Total picking tidak cocok ditolak VAL-095b. Picking valid tersimpan pada do_dispatch_allocations (2 baris), tercatat mutasi OUT per batch/rak di stock_ledger, dan batch asal dapat ditelusuri saat retur. |
| TC-D2-13-1 | Kegagalan di tengah posting membatalkan seluruh perubahan (rollback penuh) | 1) Paksa kegagalan di tengah posting (mis. API D1 mati saat posting DO). 2) Periksa ledger, status dokumen, dan saldo. | Seluruh perubahan dibatalkan (rollback penuh); tidak ada data setengah jalan dan muncul pesan kegagalan. |
| TC-D2-13-2 | Kirim ganda (double submit) tidak menggandakan stok atau dokumen | 1) Klik tombol Posting dua kali cepat atau kirim request yang sama dua kali. | Hanya satu posting yang diproses; stok dan dokumen tidak ganda, request kedua ditolak. |
| TC-D2-13-3 | Setiap posting terkirim ke Master Log Activity | 1) Lakukan posting Receiving, SPBB, IR Receipt, RR, dan DO. 2) Periksa Master Log Activity. | Setiap posting terkirim dan tercatat di Master Log Activity. |
| TC-D2-13-4 | Dua transaksi keluar paralel atas item/rak sama dikunci via stock_balances (SELECT ... FOR UPDATE) sehingga tidak terjadi saldo minus | 1) Siapkan saldo 100 pcs di stock_balances. 2) Jalankan dua request posting pengeluaran (SPBB/DO) masing-masing 80 pcs secara paralel terhadap item/lokasi/batch yang sama. | Baris stock_balances dikunci (SELECT ... FOR UPDATE): transaksi pertama berhasil (qty_on_hand menjadi 20), transaksi kedua membaca saldo 20 dan ditolak karena saldo tidak cukup; tidak pernah terjadi saldo minus. |
| TC-D2-14-3 | Pop-up Toast Notifikasi Real-time, Lonceng Topbar, Live Sidebar Badges, & Live Auto-Refresh DOM saat ada data baru masuk ke Warehouse (D2) | 1) Login sebagai Warehouse Staff di Jendela 1 (buka Dashboard Gudang atau Antrean SPBB). 2) Login sebagai Production Staff / QC / Logistics di Jendela 2 lalu rilis PRO/SPBB baru atau buat DO Siap Kirim baru. 3) Amati Jendela 1 tanpa menekan Refresh (F5) selama &lt;= 15 detik. | Pop-up toast muncul otomatis di pojok kanan bawah (dengan progress bar & pause-on-hover), badge lonceng topbar & badge sidebar SPBB/DO bertambah live, dan tabel antrean terbarui otomatis tanpa reload browser. |
| **Domain D3: Production** |  |  |  |
| TC-D3-01-1 | PPIC membuat versi BOM baru Keripik Kentang Original 100g dari versi 2 yang sudah jalan | 1) Login sebagai PPIC, buka Master BOM, cari Keripik Kentang Original 100g versi 2 yang berstatus Default Aktif, lalu klik Buat Versi Baru. 2) Di bagian L1 ubah takaran Kentang Dieng Segar dari 0,25 kg per PCS menjadi 0,27 kg per PCS, cadangan tetap 10 persen, lalu simpan. 3) Periksa daftar BOM, lalu buka versi 3 yang baru disimpan dan klik Jadikan Default. | 1. Setelah disimpan, resep baru muncul sebagai versi 3 dan statusnya masih Belum Jadi Default. 2. Setelah tombol Jadikan Default ditekan, versi 3 yang dipakai untuk PRO berikutnya. Takaran kentangnya sudah 0,27 kg per PCS, sedangkan versi 2 berubah jadi Nonaktif. |
| TC-D3-02-1 | PPIC memeriksa harga standar bahan, utilitas, dan Perlengkapan QC Keripik Kentang Original 100g | 1) Login sebagai PPIC, buka Harga Standar Item, periksa harga aktif Kentang Dieng Segar Rp16.000 per kg, Minyak Goreng Sawit Rp20.000 per kg, Bumbu Original Rp50.000 per kg, dan Plastik Kemasan Metalized Rp1.000 per PCS. 2) Periksa juga Listrik Produksi Rp2.000, Air Bersih Produksi Rp10.000, Gas LPG Industri Rp20.000, Plastik Sampel Uji Mutu Rp800, Label Karantina Rp500, dan Segel Stiker Lulus QC Rp350. 3) Buka detail BOM Keripik Kentang Original 100g versi 2 dan periksa angka HPP di bawah takaran L1, L2, dan L3. | Di detail BOM versi 2, hitungan resepnya harus terbaca jelas. HPP Resep Murni Rp8.000 per PCS, sedangkan Plafon HPP Rp8.600 per PCS karena ada cadangan bahan 10 persen. Biaya Perlengkapan QC tidak dicampur ke angka per PCS itu. Plastik Sampel Uji Mutu 2 x Rp800, Label Karantina 2 x Rp500, dan Segel Stiker Lulus QC 1 x Rp350 ditampilkan terpisah. Harga-harga ini hanya boleh dilihat PPIC dan Admin. Production dan QC Inspector tidak boleh melihatnya. |
| TC-D3-02-2 | Harga standar Rp0 ditolak | 1) Login sebagai PPIC, lalu buka Harga Standar Item. 2) Ubah harga Kentang Dieng Segar dari Rp16.000 menjadi Rp0 per kg, lalu simpan. | Sistem harus menolak penyimpanan karena harga standar tidak boleh diisi Rp0 per kg. |
| TC-D3-02-3 | Tes Perbedaan Tampilan BOM Keripik Kentang Original 100g antara Akun Production dan PPIC | 1) Login sebagai Production, buka Master BOM Keripik Kentang Original 100g, lalu periksa takaran L1, L2, dan L3 serta tombol yang tersedia. 2) Keluar, login sebagai PPIC, buka BOM yang sama, lalu periksa tombol Buat Versi Baru dan menu Harga Standar Item. | Production hanya boleh membaca resepnya. Takaran L1, L2, dan L3 terlihat, tetapi harga bahan dan HPP tidak ikut ditampilkan, dan tidak ada tombol untuk mengubah BOM. Kalau login sebagai PPIC, tombol Buat Versi Baru dan menu Harga Standar Item muncul. Jadi yang bisa membuat versi baru dan menjadikannya Default memang hanya PPIC. |
| TC-D3-02-4 | Admin Master Data mengelola Master Harga Standar Item (item_standard_costs) untuk komponen RM, JASA (Listrik, Air, Gas), dan QC_CONSUMABLE | 1) Login sebagai Admin Master Data dan buka menu Harga Standar Item. 2) Input harga standar valid untuk item RM, JASA (KWH/M3/KG), dan QC_CONSUMABLE. 3) Coba input harga negatif atau item bertipe FG. | Harga standar RM, JASA, dan QC_CONSUMABLE tersimpan aktif dan tercatat di log. Nilai negatif (hanya menerima 0 ke atas) dan item bertipe FG tidak dapat dimasukkan ke form. |
| TC-D3-03-1 | Production membuat PRO Tunggal Keripik Kentang Original 100g dari SO-202612-0008 yang jumlah pesanannya 400 PCS | 1) Login sebagai Production, klik Buat PRO, pilih tipe Tunggal. 2) Pilih SO-202612-0008 Keripik Kentang Original 100g yang sudah Approved dengan jumlah pesanan 400 PCS, periksa versi BOM yang terpilih adalah versi 2 Default Aktif, lalu simpan. | 1. PRO baru harus tersimpan dengan target produksi 400 PCS dan memakai BOM versi 2. 2. Target WO L1 dan L2 masing-masing 40 kg, sedangkan target WO L3 adalah 400 PCS. Perlengkapan QC tetap 2 Plastik Sampel Uji Mutu di L1, 2 Label Karantina di L2, dan 1 Segel Stiker Lulus QC di L3. |
| TC-D3-03-2 | Production menggabungkan SO-202612-0008 dan SO-202612-0009 Keripik Kentang Original 100g jadi satu PRO Konsolidasi | 1) Login sebagai Production, klik Buat PRO, pilih tipe Konsolidasi, lalu pilih produk Keripik Kentang Original 100g. 2) Centang SO-202612-0008 yang jumlah pesanannya 400 PCS dan SO-202612-0009 yang jumlah pesanannya 320 PCS, lalu isi jumlah tiap pesanan sesuai sisa pesanannya, yaitu 400 PCS dan 320 PCS, lalu simpan. 3) Buka detail PRO Konsolidasi yang baru tersimpan dan periksa rincian dua pesanan serta target WO-nya. | Dua pesanan itu harus masuk ke satu PRO dengan target 720 PCS, hasil dari 400 ditambah 320. Rinciannya tidak boleh hilang, SO-202612-0008 tetap tercatat 400 PCS dan SO-202612-0009 tetap 320 PCS. Target WO L1 dan L2 masing-masing 72 kg, sedangkan target WO L3 adalah 720 PCS. Kebutuhan Kentang Dieng Segar 180 kg. |
| TC-D3-03-3 | Membuat PRO Konsolidasi Keripik Kentang Original 100g dengan hanya satu pesanan | 1) Login sebagai Production, klik Buat PRO tipe Konsolidasi, pilih Keripik Kentang Original 100g, lalu periksa daftar pesanan yang muncul. 2) Centang hanya SO-202612-0009, isi jumlahnya 400 PCS, lalu klik simpan. | 1. Konsolidasi yang hanya memilih satu pesanan harus ditolak. 2. PRO tidak boleh tersimpan. |
| TC-D3-03-4 | PRO hanya dari pesanan Approved dan BOM yang siap pakai, PRO tanpa SO ditolak | 1) Login sebagai Production, klik Buat PRO tipe Tunggal, kosongkan pilihan pesanan, lalu klik simpan. 2) Buka lagi pilihan pesanan dan cari SO-202612-0003 Keripik Kentang Balado 100g dengan jumlah pesanan 2.400 PCS yang masih Pending Approval, serta SO-202612-0001 Original dengan jumlah pesanan 400 PCS yang sudah Fully Delivered. 3) Pilih SO-202612-0004 Keripik Kentang Original 100g yang sudah Approved dengan jumlah pesanan 480 PCS, ganti versi BOM dari versi 2 Default Aktif ke versi 1 Nonaktif, kosongkan alasan, lalu simpan, sesudah itu isi alasan memakai resep lama versi 1 dan simpan lagi. | 1. PRO tanpa pesanan harus ditolak dan tidak tersimpan. 2. SO-202612-0003 yang masih Pending Approval dan SO-202612-0001 yang sudah Fully Delivered tidak boleh muncul di pilihan. Versi BOM yang Belum Jadi Default juga tidak boleh dipilih. 3. BOM versi 1 yang Nonaktif hanya boleh dipakai kalau alasannya diisi. Itu pun hanya untuk PRO 480 PCS tersebut, Default untuk PRO berikutnya tidak ikut berubah. |
| TC-D3-04-1 | PRO-202612-0007 Keripik Kentang Original 100g dengan target produksi 400 PCS membentuk tiga WO satu batch | 1) Login sebagai Production, buka PRO-202612-0007 Keripik Kentang Original 100g dengan target produksi 400 PCS yang berstatus In Progress. 2) Periksa daftar WO di detail PRO dan nomor batch pada PRO serta ketiga WO-nya. | WO-nya hanya ada tiga. L1 targetnya 40 kg, L2 targetnya 40 kg, dan L3 targetnya 400 PCS. PRO dan ketiga WO itu memakai nomor batch yang sama, yaitu BTH-PRO-202612-000012. Jadi dari awal sampai pengemasan, batchnya tidak ganti-ganti. |
| TC-D3-04-2 | QC tidak lulus, Production mengerjakan ulang WO L2 Keripik Kentang Original 100g dan WO L3 menunggu | 1) Login sebagai Production, buka WO-202612-0004-L2 Keripik Kentang Original 100g dengan target 48 kg yang hasil pemeriksaannya tidak lulus, lalu buka tab Status QC dan baca catatan pemeriksaannya. 2) Coba buka dan kerjakan WO L3 dengan target 480 PCS sebelum L2 diperiksa ulang. 3) Keluar, login sebagai PPIC, lalu buka WO L2 yang sama untuk memantau statusnya. | 1. WO L2 harus berstatus Rework, bukan Selesai. Alasannya terbaca jelas, bumbu Original menggumpal dan kurang merata, jadi seluruh hasil 48 kg dikerjakan ulang, bukan hanya sebagian. 2. Bahan untuk mengulang diambil dari cadangan Bumbu Original di WH-PROD. Production tidak perlu menunggu persetujuan PPIC untuk memakai cadangan itu. 3. WO L3 belum boleh dikerjakan selama L2 belum lulus pemeriksaan ulang. PPIC hanya melihat status dan catatannya, yang mengerjakan ulang tetap Production. |
| TC-D3-05-2 | WO-202612-0006-L2 Keripik Kentang Keju Cheddar 100g berstatus Pending Material, lalu Gudang diminta menyiapkan bahan | 1) Login sebagai Production, buka PRO-202612-0006 Keripik Kentang Keju Cheddar 100g dengan target produksi 800 PCS, lalu buka WO-202612-0006-L2 dengan target 80 kg yang berstatus Pending Material. 2) Periksa SPBB Awal WO itu dan coba mulai pengerjaan L2 sebelum SPBB diposting Gudang. 3) Minta Gudang memposting SPBB Awal itu, lalu periksa lagi status WO-nya. | WO tetap terbit, tetapi statusnya Pending Material. SPBB Awal masuk ke antrean Gudang dengan tanda bahwa bahannya belum cukup. Selama SPBB belum diposting Gudang, WO L2 belum bisa dikerjakan. Setelah diposting dan bahan masuk WH-PROD, barulah WO bisa mulai. |
| TC-D3-06-1 | Rilis SPBB Awal PRO-202612-0007 menyiapkan bahan L1, L2, dan L3 sekaligus | 1) Login sebagai Production, buka PRO-202612-0007 Keripik Kentang Original 100g dengan target produksi 400 PCS dan nomor batch BTH-PRO-202612-000012, lalu periksa SPBB Awal WO L1, L2, dan L3. 2) Bandingkan isi SPBB dengan kebutuhan resep, yaitu Kentang Dieng Segar 100 kg, Minyak Goreng Sawit 20 kg, Bumbu Original 8 kg, Plastik Kemasan Metalized 400 PCS, ditambah cadangan 10 persen untuk kentang, minyak, dan bumbu. 3) Periksa apakah Listrik Produksi, Air Bersih Produksi, dan Gas LPG Industri ikut masuk SPBB. | Ketiga WO harus menjadi Released dan SPBB Awal ketiganya berstatus Posted. SPBB hanya meminta kekurangan bahan dari WH-PROD. Jadi kalau WH-PROD sudah punya sebagian stok, jumlah yang dikirim Gudang bisa lebih kecil dari kebutuhan penuh. Listrik, air, dan gas tidak ikut masuk SPBB. Nomor batch PRO dan ketiga WO tetap sama, BTH-PRO-202612-000012. |
| TC-D3-06-2 | WO hanya bisa dikerjakan kalau tahap sebelumnya lulus QC dan SPBB sudah diposting | 1) Login sebagai Production, coba kerjakan WO L3 padahal WO L2 tahap sebelumnya masih Rework dan belum lulus QC. 2) Coba kerjakan WO L2 yang masih Pending Material karena SPBB Awal belum diposting Gudang. 3) Sesudah Gudang memposting SPBB Awal WO itu, coba kerjakan lagi. | Dua percobaan pertama harus ditolak, dan alasannya harus jelas. Yang pertama karena tahap sebelumnya belum lulus QC, yang kedua karena bahannya belum siap. Setelah Gudang memposting SPBB Awal, WO itu baru boleh dikerjakan. |
| TC-D3-06-3 | Kalau rilis SPBB Awal gagal di tengah, WO yang sudah Released tidak ikut batal | 1) Login sebagai Production, buat PRO Tunggal dari SO-202612-0009 Keripik Kentang Original 100g yang sudah Approved dengan jumlah pesanan 320 PCS. 2) Simulasikan kegagalan saat sistem membuat SPBB Awal WO L2 dengan target 32 kg, lalu klik Rilis Semua SPBB Awal. 3) Perbaiki penyebab gagalnya, lalu klik Rilis Semua SPBB Awal sekali lagi dan periksa status ketiga WO serta nomor batchnya. | WO yang sudah berhasil dirilis tidak boleh ikut batal hanya karena WO lain gagal. WO L1 dengan target 32 kg dan WO L3 dengan target 320 PCS tetap Released. Saat rilis diulang, sistem cukup mengurus WO L2 yang belum beres. Setelah berhasil, ketiga WO menjadi Released dan nomor batch PRO tidak berubah. |
| TC-D3-07-1 | Production mencatat hasil WO dan bahan yang terpakai, hasil boleh kurang dari target | 1) Login sebagai Production, buka WO-202612-0003-L2 Keripik Kentang BBQ 100g dengan target 64 kg, lalu buka tab Bahan. Isi jumlah Bumbu BBQ yang terpakai, yaitu 12,8 kg dari total yang dialokasikan sebesar 14,08 kg, lalu periksa Sisa Akhirnya. 2) Periksa meter Listrik Produksi di tab Utilitas, lalu periksa hasil jadi WO itu di tab Pelaksanaan. 3) Buka WO L3 PRO-202612-0007 Keripik Kentang Original 100g dengan target 400 PCS, lalu periksa hasil yang tercatat, yaitu 398 PCS, beserta Catatannya. | Bumbu BBQ yang dialokasikan 14,08 kg dan yang terpakai 12,8 kg, jadi Sisa Akhirnya harus terhitung sendiri menjadi 1,28 kg. Sisa itu tetap berada di WH-PROD. Production sekarang mencatat bahan yang terpakai, bukan mengisi sisa bahan secara manual. Hasil L3 yang tercatat adalah 398 PCS, kurang 2 PCS dari target 400 PCS, tetap boleh disimpan asalkan selisihnya dijelaskan di Catatan. |
| TC-D3-07-2 | Isian hasil WO yang tidak masuk akal ditolak | 1) Login sebagai Production, buka WO-202612-0004-L2 Keripik Kentang Original 100g dengan target 48 kg yang berstatus Rework, lalu coba selesaikan WO itu dengan hasil 0 kg. 2) Coba selesaikan L2 itu dengan hasil 47 kg tanpa mengisi Catatan. 3) Coba isi hasil WO L3 dengan jumlah 398,5 PCS. | Isian hasil 0 kg harus ditolak dengan pesan yang mudah dipahami. Status WO-202612-0004-L2 tetap Rework dan targetnya tetap 48 kg. Kalau hasilnya 47 kg, berarti berbeda dari target, jadi alasannya wajib ditulis di Catatan. Hasil L3 juga harus bilangan bulat karena satuannya PCS. |
| TC-D3-07-3 | Bahan yang terpakai mengurangi WH-PROD, sisa akhirnya tetap bisa dipakai PRO berikutnya | 1) Login sebagai Production, buka WO L3 PRO-202612-0007 Original dengan target produksi 400 PCS dan nomor batch BTH-PRO-202612-000012, lalu buka tab Bahan dan periksa jumlah Plastik Kemasan Metalized yang terpakai serta Sisa Akhirnya. 2) Periksa Perlengkapan QC Segel Stiker Lulus QC, yang standarnya 1, cadangannya 1, jumlah terpakainya 1, dan sisa alokasinya. 3) Buka tab Status QC dan daftar PRO Result untuk PRO itu. | Plastik Kemasan yang dialokasikan 400 PCS dan terpakai 400 PCS, jadi Sisa Akhirnya 0. Bahan yang terpakai mengurangi stok WH-PROD saat WO selesai. Kalau masih ada sisa yang layak, sisa itu tetap di WH-PROD dan tidak dihitung sebagai biaya. Status QC harus lulus dan PRO Result tercatat. |
| TC-D3-08-1 | HPP Keripik Kentang Original 100g dihitung dari bahan yang benar-benar terpakai | 1) Login sebagai PPIC, buka detail BOM Keripik Kentang Original 100g versi 2, hitung Kentang Dieng Segar 0,2500 kg kali Rp16.000 sama dengan Rp4.000, Bumbu Original 0,0200 kg kali Rp50.000 sama dengan Rp1.000, dan Plastik Kemasan Metalized 1 kali Rp1.000 sama dengan Rp1.000. 2) Jumlahkan semua bahan dan utilitas L1, L2, L3, lalu bandingkan dengan HPP Resep Murni dan Plafon HPP yang tampil. 3) Buka PRO-202612-0007 Original dengan target produksi 400 PCS dan hasil L3 398 PCS, lalu bandingkan HPP sistem dengan hitungan manual bahan terpakai dikali harga standar. | HPP Resep Murni harus tampil Rp8.000 per PCS karena dihitung dari takaran resep saja. Plafon HPP menjadi Rp8.600 per PCS karena kentang, minyak, dan bumbu ditambah cadangan 10 persen. Biaya Perlengkapan QC sebesar Rp1.600 + Rp1.000 + Rp350 ditampilkan terpisah untuk satu batch. HPP akhir PRO dihitung dari bahan yang benar-benar terpakai. Sisa bahan yang masih layak tidak boleh ikut menjadi biaya. |
| TC-D3-08-2 | Tes Perbedaan Respon API Pengiriman Nilai HPP Manual antara Akun PPIC dan Production | 1) Login sebagai PPIC, buka detail PRO Keripik Kentang Original 100g, WO L3, dan form PRO Result, lalu cari kolom isian HPP. 2) Login sebagai Production, buka form eksekusi WO dan PRO Result yang sama, lalu cari kolom isian HPP dan harga. 3) Lewat API, coba kirim nilai HPP dan harga bahan secara manual pada eksekusi WO dan PRO Result, pertama sebagai PPIC lalu sebagai Production. | Tidak boleh ada kolom untuk mengetik HPP manual di form mana pun. Kalau nilai HPP atau harga dikirim lewat API, sistem juga harus menolaknya, baik dikirim sebagai PPIC maupun Production. HPP tetap dihitung sistem dari takaran, bahan yang terpakai, meter utilitas, dan Perlengkapan QC yang terpakai. |
| TC-D3-09-1 | Production bisa menggunakan versi BOM tertentu selain BOM versi default pada pesanan PRO tertentu | 1) Login sebagai Production, buka PRO-202612-0007 Keripik Kentang Original 100g, lalu catat versi BOM dan takaran yang dipakai PRO itu. 2) Login sebagai PPIC, buat versi BOM baru, simpan, lalu klik Jadikan Default sehingga versi default untuk PRO berikutnya berubah. 3) Buka lagi PRO-202612-0007, lalu buat PRO baru dan periksa versi BOM yang terpilih. | PRO tertentu tetap memakai versi BOM yang sudah ditentukan untuk PRO itu, walaupun versi defaultnya sudah diganti. Takaran dan harga yang tersimpan saat PRO dibuat tidak ikut berubah, jadi HPP-nya tetap sama. PRO baru memakai versi BOM yang sekarang menjadi default. |
| TC-D3-10-1 | Production tidak bisa mengubah atau melakukan inputan hasil aktual di bagian PRO Result | 1) Login sebagai Production, buka menu PRO Result, klik Buat, lalu pilih PRO Keripik Kentang Original 100g yang WO L3-nya sudah selesai dan lulus QC. 2) Periksa kolom Jumlah Lolos QC, lalu coba ketik atau ubah jumlah hasil aktualnya sendiri. 3) Simpan PRO Result itu. | Jumlah hasil aktual di PRO Result harus terisi sendiri mengikuti hasil WO L3 yang lulus QC. Production tidak bisa mengetik atau mengubah jumlah itu. Setelah disimpan, PRO Result berstatus Pending QC dan masuk antrean pemeriksaan akhir QC Inspector. |
| TC-D3-10-2 | PRO Result belum bisa dibuat kalau WO belum beres atau jumlahnya beda dari hasil L3 | 1) Login sebagai Production, buka form Buat PRO Result dan cari PRO-202612-0004 Original dengan target produksi 480 PCS yang WO-202612-0004-L2 dengan target 48 kg masih Rework. 2) Lewat API, coba kirim PRO Result untuk PRO-202612-0004 dengan jumlah 480 PCS, lalu coba kirim PRO Result PRO-202612-0007 dengan jumlah 400 PCS padahal hasil L3-nya 398 PCS. 3) Simpan PRO Result PRO-202612-0007 dengan jumlah yang benar, yaitu 398 PCS, lalu coba buat PRO Result kedua untuk PRO yang sama. | PRO-202612-0004 tidak boleh muncul di pilihan karena WO L2-nya masih Rework. Kalau PRO Result tetap dikirim lewat API, sistem harus menolaknya. Jumlah 400 PCS juga harus ditolak karena hasil L3 hanya 398 PCS. PRO Result 398 PCS boleh tersimpan, tetapi PRO Result kedua untuk PRO yang sama tidak boleh dibuat lagi. |
| TC-D3-11-1 | Tes Perbedaan Respon API Estimasi HPP Keripik Kentang Original 100g antara Akun PPIC dan Production | 1) Panggil API estimasi HPP Keripik Kentang Original 100g untuk jumlah produksi 400 PCS sebagai PPIC, lalu sebagai Sales, lalu sebagai Manager Sales. 2) Panggil API yang sama dengan produk dan jumlah yang sama sebagai Production. | PPIC, Sales, dan Manager Sales boleh menerima estimasi HPP-nya. HPP Resep Murninya Rp8.000 per PCS, atau Rp3.200.000 untuk 400 PCS. Plafon HPP-nya Rp8.600 per PCS, atau Rp3.440.000 untuk 400 PCS. Perlengkapan QC Rp2.950 untuk satu batch ditampilkan terpisah. Production harus ditolak karena tidak boleh melihat HPP. |
| TC-D3-12-1 | Produksi barang yang akan diretur dengan opsi PRO Tambahan Retur | 1) Login sebagai Production, klik Buat PRO, lalu pilih opsi Tambahan Retur untuk memproduksi barang pengganti retur. 2) Periksa retur yang bisa dipilih, lalu buka PRO Tambahan Retur yang sudah terbentuk dari retur yang selesai diganti dan periksa WO L1, L2, dan L3-nya. 3) Coba buat PRO Tambahan Retur lagi dari retur yang sama. | Barang pengganti retur diproduksi lewat PRO Tambahan Retur. PRO-202612-0002 tersimpan dengan target produksi 20 PCS, WO L1 dan L2 targetnya masing-masing 2 kg, dan WO L3 targetnya 20 PCS. Retur yang sudah Completed dan sisanya habis tidak boleh dipilih lagi untuk PRO tambahan baru. |
| TC-D3-12-2 | HPP PRO Tambahan Retur PRO-202612-0002 tercatat di Laporan Produksi dan HPP | 1) Login sebagai PPIC, buka Laporan Produksi dan HPP, pilih filter tipe Tambahan Retur, lalu cari PRO-202612-0002 Keripik Kentang Original 100g dengan target produksi 20 PCS. 2) Periksa batch, hasil akhir, dan total HPP PRO itu, lalu bandingkan patokan resepnya, yaitu HPP Resep Murni Rp8.000 per PCS kali 20 PCS sama dengan Rp160.000. 3) Keluar, login sebagai Production, lalu coba buka Laporan Produksi dan HPP yang sama. | PRO-202612-0002 harus tampil di laporan dengan batch BTH-PRO-202612-000007, hasil akhir 20 PCS, dan total HPP dari bahan yang benar-benar terpakai. Production tidak boleh membuka Laporan Produksi dan HPP tersebut. |
| TC-D3-15-1 | Production tidak bisa mengubah inputan WO L2 Keripik Kentang BBQ 100g yang sedang menunggu pemeriksaan QC | 1) Login sebagai Production, selesaikan WO L2 Keripik Kentang BBQ 100g sampai statusnya Menunggu QC Inspector. 2) Buka lagi WO yang sama, lalu coba ubah isian di tab Bahan, Utilitas, dan Pelaksanaan, termasuk Hasil Produksi, waktu, operator, dan Catatan. 3) Keluar, login sebagai PPIC, lalu buka WO yang sama. | 1. Sesudah WO diselesaikan, statusnya Menunggu QC Inspector dan langkah berikutnya adalah menunggu pemeriksaan QC. 2. Semua isian Production harus terkunci selama QC memeriksa. Production tidak bisa mengubah inputan yang sudah dikirim untuk diperiksa. 3. PPIC hanya memantau WO itu. PPIC tidak mengerjakan WO dan tidak mengisi hasil pemeriksaan QC. |
| **Domain D4: Quality & Logistics** |  |  |  |
| TC-D4-01-1 | Daftar, filter tab tahap, pencarian, filter tipe uji/status, dan reset Master Parameter QC | 1) Login sebagai Admin Master Data atau QC Inspector dan buka /qc/parameters. 2) Klik tab tahap (WO L1 Penggorengan, WO L2 Pembumbuan, WO L3 Pengemasan, QC Akhir (IR)). 3) Isi kata kunci pencarian, pilih filter Tipe Uji dan Status, klik Filter, lalu klik Reset. | Daftar parameter tampil sesuai tab tahap dengan jumlah yang akurat, data tersaring sesuai kombinasi filter, dan tombol Reset mengembalikan tampilan ke filter bawaan (Semua tahap, status Aktif). |
| TC-D4-01-2 | Tambah Parameter QC baru tipe BOOLEAN_STATUS dengan kode saran otomatis dan pratinjau label | 1) Login sebagai Admin Master Data atau QC Inspector dan klik Tambah Parameter QC (/qc/parameters/create). 2) Pilih Tahap Inspeksi (mis. WO L1 - Penggorengan), isi Nama Parameter Mutu, pilih Tipe Pengujian = Status Lulus / Gagal (Boolean). 3) Isi Label Hasil Lulus dan Label Hasil Gagal, atur switch Parameter Wajib Lulus, lalu klik Simpan Parameter QC. | Kode parameter otomatis disarankan sesuai tahap, kolom batas numerik & satuan disembunyikan dengan info tipe Boolean tampil, pratinjau chip label berubah langsung, parameter tersimpan aktif dan tampil pada daftar. |
| TC-D4-01-3 | Tambah Parameter QC baru tipe numerik (NUMERIC_MIN, NUMERIC_MAX, NUMERIC_RANGE) dengan satuan ukur | 1) Buka form Tambah Parameter QC. 2) Pilih Tahap Inspeksi, isi Kode Parameter dan Nama Parameter Mutu, lalu pilih Tipe Pengujian = Rentang Numerik (Min – Maks). 3) Isi Batas Minimum (mis. 160), Batas Maksimum (mis. 180), pilih Satuan Pengukuran, lalu klik Simpan Parameter QC. | Kolom batas menyesuaikan tipe uji secara dinamis, parameter numerik tersimpan, dan kolom Standar Batas pada tabel daftar menampilkan rentang batas beserta satuannya. |
| TC-D4-01-4 | Validasi penolakan tambah/ubah Parameter QC dengan data tidak valid | 1) Buka form Tambah Parameter QC. 2) Masukkan Kode Parameter yang sudah terdaftar atau kosongkan Nama Parameter Mutu. 3) Pada tipe Rentang Numerik, isi Batas Maksimum &lt; Batas Minimum, lalu klik Simpan Parameter QC. | Sistem menolak penyimpanan dan menampilkan pesan kesalahan validasi yang jelas tanpa menyimpan data tidak valid. |
| TC-D4-01-5 | Ubah Parameter QC oleh QC Inspector dengan pembatasan nonaktifkan parameter aktif | 1) Login sebagai QC Inspector dan buka /qc/parameters. 2) Klik Ubah pada salah satu parameter berstatus Aktif. 3) Ubah Nama Parameter Mutu atau Deskripsi, periksa switch Status Parameter Aktif, lalu klik Simpan Parameter QC. | Switch Status Parameter Aktif terkunci (disabled) dengan keterangan hanya Admin Master Data yang dapat menonaktifkan; perubahan data selain status aktif berhasil disimpan. |
| TC-D4-01-6 | Nonaktifkan dan aktifkan kembali Parameter QC oleh Admin Master Data | 1) Login sebagai Admin Master Data dan buka /qc/parameters. 2) Klik Nonaktifkan pada salah satu parameter aktif lalu konfirmasi Ya, Lanjutkan. 3) Ubah filter status menjadi Nonaktif, klik Aktifkan pada parameter tersebut, lalu konfirmasi. | Status parameter berubah menjadi Nonaktif tanpa menghapus histori inspeksi yang pernah menggunakannya, dan dapat diaktifkan kembali menjadi Aktif. |
| TC-D4-02-1 | Tampilan KPI, daftar Work Order siap inspeksi, filter tahap, dan pencarian | 1) Login sebagai QC Inspector dan buka /qc/line-inspections. 2) Periksa 4 kartu KPI (WO Siap Inspeksi, Perlu Inspeksi Ulang, Inspeksi QCI Lulus, Total Riwayat QCI). 3) Pada tab Daftar Work Order Lini, pilih filter tahap (L1, L2, L3) dan cari nomor WO/PRO/Produk. | Kartu KPI menampilkan angka sesuai data sistem, dan tabel menampilkan WO yang belum lulus QC serta tersaring akurat sesuai tahap dan kata kunci pencarian. |
| TC-D4-02-2 | Input inspeksi QC lini (L1/L2/L3) dengan seluruh parameter wajib lulus menghasilkan status LULUS | 1) Klik salah satu WO selesai produksi pada tab Daftar Work Order Lini untuk membuka halaman input inspeksi. 2) Isi seluruh parameter mutu sesuai standar lulus, isi Qty Terpakai pada Perlengkapan QC (jika tersedia), dan khusus L3 isi Berat Sampel Minimum (g) serta Berat Sampel Rata-rata (g). 3) Klik Posting Hasil Inspeksi WO lalu klik Ya, Posting Sekarang pada modal konfirmasi. | Evaluasi otomatis menampilkan LULUS, modal konfirmasi memuat ringkasan parameter & perlengkapan QC, dokumen QCI baru tersimpan di tab Daftar & Riwayat QCI berstatus LULUS, dan WO keluar dari antrean siap inspeksi. |
| TC-D4-02-3 | Input inspeksi QC lini dengan >= 1 parameter wajib gagal otomatis TIDAK LULUS dan wajib Catatan Temuan | 1) Buka form inspeksi pada WO siap inspeksi. 2) Isi minimal satu parameter bertanda Wajib di luar standar. 3) Coba klik Posting Hasil Inspeksi WO tanpa Catatan Temuan QC, lalu isi catatan dan posting ulang. | Banner peringatan merah tampil dan status otomatis TIDAK LULUS; posting tanpa Catatan Temuan QC ditolak; setelah catatan diisi dan diposting, WO berstatus Rework dan masuk ke tab Perlu Inspeksi Ulang. |
| TC-D4-02-4 | Inspeksi ulang (Cek ke-2) pada WO Rework hingga LULUS tanpa menimpa riwayat Cek ke-1 | 1) Buka tab Perlu Inspeksi Ulang dan klik WO yang sebelumnya TIDAK LULUS. 2) Pastikan banner Mode Inspeksi Ulang (Cek ke-2) tampil. 3) Isi seluruh parameter wajib hingga lulus lalu klik Posting Hasil Inspeksi WO dan konfirmasi. | Status otomatis menjadi LULUS, dokumen QCI Cek ke-2 tersimpan di Daftar & Riwayat QCI tanpa menimpa histori Cek ke-1, dan WO keluar dari tab Perlu Inspeksi Ulang. |
| TC-D4-02-5 | Penguncian form inspeksi untuk Work Order yang belum selesai dikerjakan Production | 1) Login sebagai QC Inspector dan buka halaman inspeksi (/qc/line-inspections/inspect/{id}) untuk WO yang belum selesai dikerjakan Production. 2) Periksa banner peringatan dan status tombol posting. | Banner Belum bisa diinspeksi tampil, input form terkunci, dan tombol Posting Hasil Inspeksi WO dalam kondisi nonaktif (disabled). |
| TC-D4-02-6 | Pembatasan mode Tinjau (Read-Only) pada Inspeksi QC Lini untuk PPIC / Production | 1) Login sebagai PPIC Manager atau Production dan buka /qc/line-inspections. 2) Buka salah satu halaman inspeksi WO. | Banner Mode Tinjau (Read-Only) tampil; pengguna hanya dapat melihat daftar dan riwayat QCI, sedangkan tombol Posting Hasil Inspeksi WO dinonaktifkan. |
| TC-D4-02-7 | Filter riwayat QCI, modal detail, cetak dokumen (QR tanda tangan), dan ekspor Excel/PDF | 1) Buka tab Daftar & Riwayat QCI, uji filter Tahap, Status (LULUS/TIDAK LULUS), dan pencarian. 2) Klik detail pada salah satu dokumen QCI lalu klik Cetak Hasil Inspeksi. 3) Klik Unduh Excel dan Unduh PDF di header halaman. | Modal Detail Dokumen Inspeksi QCI tampil akurat, halaman cetak menampilkan dokumen resmi dengan QR tanda tangan, dan berkas Excel serta PDF berhasil diunduh. |
| TC-D4-03-1 | Tampilan KPI, antrean PRO Result (Pending QC), dan filter daftar Laporan Inspeksi (IR) | 1) Login sebagai QC Inspector dan buka /qc/inspection-reports. 2) Periksa 4 kartu KPI (Total IR Bulan Ini, Posted, Hold Pending, Closed) dan tabel Antrean Hasil Produksi (PRO Result · Pending QC). 3) Uji filter Status IR, rentang tanggal, dan pencarian. | Kartu KPI dan badge antrean menampilkan angka akurat, serta daftar IR tersaring sesuai status, rentang tanggal, dan kata kunci pencarian. |
| TC-D4-03-2 | Pembuatan Laporan Inspeksi (IR) baru lolos penuh menghasilkan status Posted | 1) Klik Input IR pada salah satu PRO Result Pending QC. 2) Pastikan seluruh parameter FINAL_IR lulus. 3) Isi Qty Accepted sama dengan Qty Produksi (Qty Hold = 0, Qty Rejected = 0), klik Posting Laporan Inspeksi (IR), lalu konfirmasi. | Indikator keseimbangan qty valid, IR tersimpan berstatus Posted di daftar IR, dan PRO Result keluar dari antrean Pending QC. |
| TC-D4-03-3 | Pembuatan IR dengan pembagian qty Accepted, Hold, dan Rejected menghasilkan status Hold Pending | 1) Pilih PRO Result Pending QC dengan qty > 1 dan pastikan parameter FINAL_IR lulus. 2) Bagi kuantitas ke Qty Accepted, Qty Hold (> 0), dan Qty Rejected sehingga total sama dengan Qty Produksi. 3) Isi Catatan Alasan Hold, klik Posting Laporan Inspeksi (IR), lalu konfirmasi. | Kolom Catatan Alasan Hold otomatis tampil saat Qty Hold > 0, IR tersimpan berstatus Hold Pending, dan otomatis muncul di tab Penyelesaian Hold. |
| TC-D4-03-4 | Penyelesaian stok Hold (Release Accepted dan/atau Confirm Rejected) hingga status IR menjadi Closed | 1) Buka tab Penyelesaian Hold dan pilih salah satu IR Hold Pending. 2) Lakukan verifikasi ulang seluruh parameter FINAL_IR hingga lulus. 3) Isi Release Accepted dan/atau Confirm Rejected hingga sisa Hold = 0, isi Catatan Hasil Verifikasi Hold, lalu klik Simpan Penyelesaian Hold dan konfirmasi. | Sisa Hold berkurang menjadi 0, riwayat penyelesaian tercatat pada timeline, status IR otomatis berubah menjadi Closed, dan keluar dari antrean Penyelesaian Hold. |
| TC-D4-03-5 | Validasi penolakan penyelesaian Hold (parameter gagal, qty melebihi sisa Hold, catatan kosong) | 1) Pada tab Penyelesaian Hold, ubah salah satu parameter verifikasi ulang FINAL_IR menjadi gagal. 2) Coba isi jumlah penyelesaian melebihi Sisa Hold atau kosongkan Catatan Hasil Verifikasi Hold, lalu klik Simpan Penyelesaian Hold. | Saat parameter gagal, peringatan tampil dan Release Accepted dikunci ke 0 (hanya bisa Confirm Rejected); sistem menolak penyimpanan jika qty melebihi sisa Hold atau catatan kosong. |
| TC-D4-04-1 | Tampilan KPI, filter cepat Tahap 1/Tahap 2, filter status/disposisi, pencarian, dan reset Daftar & Status IRR | 1) Login sebagai QC Inspector dan buka /qc/return-inspections. 2) Periksa 4 kartu KPI (Total Dokumen Retur, Menunggu Verifikasi (Tahap 1), Siap Inspeksi Fisik (Tahap 2), IRR Selesai & Disposisi). 3) Uji tombol filter cepat (Semua Retur, Tahap 1, Tahap 2), filter Status Retur, filter Disposisi, pencarian, lalu klik Reset. | KPI menampilkan jumlah dokumen retur per tahap secara akurat, tabel tersaring sesuai filter aktif, dan klik Reset mengembalikan tampilan ke daftar awal. |
| TC-D4-04-2 | Tahap 1 — Verifikasi IR historis menyetujui penarikan barang mengubah status menjadi Verified Defect | 1) Pilih retur berstatus Pending QC untuk membuka form Tahap 1: Verifikasi IR Historis. 2) Tinjau Ringkasan Bukti IR Produksi Historis. 3) Isi Catatan Verifikasi QC, klik Setujui Penarikan Barang (Verified Defect), lalu konfirmasi. | Status retur berubah dari Pending QC menjadi Verified Defect, catatan verifikasi QC tersimpan, dan dokumen siap ditindaklanjuti ke persetujuan retur. |
| TC-D4-04-3 | Tahap 1 — Verifikasi IR historis menolak klaim retur (barang bagus) mengubah status menjadi Cancelled | 1) Buka form Tahap 1 untuk retur Pending QC yang bukti IR historisnya menunjukkan barang bagus. 2) Isi Catatan Verifikasi QC, klik Tolak Klaim Retur (Cancelled), lalu konfirmasi. | Status retur berubah menjadi Cancelled dan klaim retur ditutup beserta catatan verifikasi QC. |
| TC-D4-04-4 | Validasi penolakan Tahap 1 saat catatan kosong dan mode arsip baca untuk retur selesai Tahap 1 | 1) Pada retur Pending QC, kosongkan Catatan Verifikasi QC lalu klik tombol setujui atau tolak. 2) Buka form Tahap 1 untuk retur yang sudah berstatus Verified Defect / Cancelled. | Sistem menolak aksi saat Catatan Verifikasi QC kosong; untuk retur yang sudah melewati Tahap 1, banner arsip baca tampil dan aksi tidak dapat dijalankan ulang. |
| TC-D4-04-5 | Tahap 2 — Pemeriksaan fisik retur (IRR) & rekomendasi disposisi stok WH-DEFECT | 1) Pilih retur yang sudah memiliki Tanda Terima Retur (RR) di WH-DEFECT untuk membuka form Tahap 2. 2) Isi hasil parameter FINAL_IR, pilih Klasifikasi Kerusakan, dan isi Catatan Kondisi Fisik. 3) Pilih Rekomendasi Tindak Lanjut (Layak Jual Produk Reject / DIJUAL_KEMBALI atau NONE), isi Jumlah Disposisi & catatan, lalu klik Simpan Inspeksi Retur (IRR) dan konfirmasi. | Nomor dokumen IRR terbit otomatis, hasil parameter, klasifikasi kerusakan, catatan fisik, dan disposisi stok WH-DEFECT tersimpan, serta KPI IRR Selesai & Disposisi bertambah. |
| TC-D4-04-6 | Validasi penolakan Tahap 2 saat Tanda Terima Retur (RR) belum ada atau catatan fisik kosong | 1) Buka form Tahap 2 untuk retur yang belum memiliki Tanda Terima Retur (RR). 2) Pada retur yang sudah memiliki RR, kosongkan Catatan Kondisi Fisik lalu klik Simpan Inspeksi Retur (IRR). | Jika RR belum tersedia, banner penguncian tampil dan penyimpanan IRR diblokir; jika Catatan Kondisi Fisik kosong, sistem menolak simpan dengan pesan validasi. |
| TC-D4-04-7 | Modal detail IRR, cetak dokumen Inspeksi Retur (QR tanda tangan), dan ekspor Excel/PDF | 1) Klik aksi detail pada salah satu baris IRR selesai. 2) Klik Cetak Inspeksi Retur pada modal detail. 3) Klik Unduh Excel dan Unduh PDF pada halaman daftar. | Modal Detail Inspeksi Retur (IRR) menampilkan rincian lengkap, halaman cetak menampilkan dokumen resmi dengan QR tanda tangan, dan berkas Excel serta PDF berhasil diunduh. |
| TC-D4-05-1 | Penetapan otomatis Tipe DO mengikuti tipe Sales Order yang dipilih secara readonly | 1) Pada tab Daftar & Status DO, klik tombol Buat DO pada salah satu SO terbuka. 2) Periksa field Tipe DO pada form Buat Surat Jalan (DO) Baru. | Field Tipe DO otomatis terisi mengikuti tipe SO (mis. REGULER (Gudang Barang Jadi)) dan bersifat readonly sehingga tidak dapat diubah manual. |
| TC-D4-05-2 | Pembuatan Surat Jalan (DO) tipe REGULER valid dari SO terbuka dengan stok WH-FG tersedia | 1) Klik Buat DO pada SO tipe REGULER. 2) Pastikan Alamat Pengiriman terisi, centang item yang dikirim, isi Jml Kirim valid (> 0, &lt;= Sisa Jml SO, &lt;= Stok Tersedia), lalu klik Simpan Surat Jalan (Siap Kirim). | Validasi baris item valid, DO tipe REGULER tersimpan berstatus Siap Kirim, KPI Siap Kirim bertambah, dan DO tampil pada tab Riwayat Surat Jalan. |
| TC-D4-05-3 | Pembuatan Surat Jalan tipe REJECT valid dari SO Reject dengan stok WH-DEFECT | 1) Klik Buat DO pada SO tipe REJECT berstatus Approved. 2) Pastikan Tipe DO terisi REJECT dan stok tersedia menampilkan saldo WH-DEFECT. 3) Isi Jml Kirim valid lalu klik Simpan Surat Jalan (Siap Kirim). | DO tipe REJECT berhasil dibuat berstatus Siap Kirim dengan gudang asal WH-DEFECT. |
| TC-D4-05-4 | Validasi penolakan pembuatan DO jika Jml Kirim &lt;= 0, melebihi sisa SO, atau melebihi stok tersedia | 1) Pada form Buat DO, isi Jml Kirim = 0 atau angka negatif. 2) Isi Jml Kirim > Sisa Jml SO. 3) Isi Jml Kirim > Stok Tersedia (WH-FG maupun WH-DEFECT). | Kolom Validasi pada baris item menampilkan peringatan kesalahan dan tombol Simpan Surat Jalan (Siap Kirim) dinonaktifkan / penyimpanan ditolak. |
| TC-D4-05-5 | Validasi penolakan pembuatan DO jika alamat pengiriman kosong atau belum memilih item | 1) Kosongkan Alamat Pengiriman pada form Buat DO lalu coba simpan. 2) Isi alamat pengiriman tetapi tidak mencentang satu pun item, lalu coba simpan. | Sistem menolak pembuatan DO dan menampilkan pesan bahwa alamat pengiriman serta minimal satu item valid wajib diisi. |
| TC-D4-06-1 | Pembatalan Surat Jalan berstatus Siap Kirim melalui modal Detail Surat Jalan | 1) Pada tab Riwayat Surat Jalan, buka modal Detail Surat Jalan untuk DO berstatus Siap Kirim. 2) Klik Batalkan DO lalu konfirmasi pembatalan. | DO berhasil dibatalkan, daftar riwayat & antrean diperbarui, dan pembatalan tercatat pada riwayat log aktivitas. |
| TC-D4-06-2 | Pembatasan pembatalan untuk Surat Jalan berstatus Kirim atau Diterima | 1) Buka modal Detail Surat Jalan untuk DO berstatus Kirim. 2) Buka modal Detail Surat Jalan untuk DO berstatus Diterima. | Tombol Batalkan DO tidak ditampilkan (tersembunyi) sehingga DO yang sudah dikirim atau diterima tidak dapat dibatalkan. |
| TC-D4-07-1 | Konfirmasi penerimaan barang pada DO berstatus Kirim mengubah status menjadi Diterima | 1) Buka tab Konfirmasi Diterima dan klik salah satu DO berstatus Kirim. 2) Periksa rincian item dan keterangan Tanpa Blokir 24 Jam. 3) Isi Nama Penerima, Waktu Diterima, dan Catatan Penerima (opsional), lalu klik Konfirmasi Diterima. | Status DO berubah dari Kirim menjadi Diterima, Waktu Diterima tercatat, DO keluar dari antrean konfirmasi, serta KPI Dalam Pengiriman dan Diterima diperbarui. |
| TC-D4-07-2 | Validasi penolakan konfirmasi diterima saat Nama Penerima atau Waktu Diterima kosong | 1) Pada detail Konfirmasi Diterima DO berstatus Kirim, kosongkan Nama Penerima atau Waktu Diterima. 2) Klik Konfirmasi Diterima. | Sistem menolak konfirmasi dan menampilkan pesan peringatan bahwa nama penerima serta waktu diterima wajib diisi. |
| TC-D4-08-1 | Pratinjau & cetak Surat Jalan (QR tanda tangan) serta ekspor Excel dan PDF riwayat DO | 1) Buka modal Detail Surat Jalan lalu klik Cetak Surat Jalan (/delivery-orders/{id}/print). 2) Periksa kop perusahaan, data pelanggan, gudang asal, rincian item, total qty, QR tanda tangan Pengirim & Penerima, lalu klik Cetak Surat Jalan (PDF). 3) Pada halaman daftar DO, klik Unduh Excel dan Unduh PDF. | Halaman pratinjau cetak menampilkan seluruh data DO beserta QR tanda tangan dengan lengkap, dan berkas PDF Surat Jalan, ekspor Excel, serta ekspor PDF riwayat DO berhasil diunduh. |
| TC-D4-09-1 | Keamanan Auth & CSRF pada delivery-orders | 1) Cek filter pada route group delivery-orders. 2) Cek penggunaan JfnERP.apiFetch di logistics-delivery-order.js. | Route group delivery-orders terlindungi filter => 'auth' dan request mutasi memakai JfnERP.apiFetch (CSRF-safe). |
| **Aturan Bisnis Lintas Domain (SPBB Lanjutan, BR-17)** |  |  |  |
| TC-BR17-1 | Bahan tambahan melalui SPBB Lanjutan hanya bisa diminta kalau cadangan sudah habis | 1) Login sebagai Production, buka PRO-202611-0001 Keripik Kentang Original 100g tipe Konsolidasi dengan target produksi 1.000 PCS, lalu periksa SPBB Lanjutan pada WO L1-nya yang berstatus Posted. 2) Periksa antrean Gudang untuk SPBB Lanjutan itu dan notifikasi yang masuk ke PPIC. | SPBB Lanjutan hanya boleh terbit setelah cadangan bahan WO itu habis. Pengajuannya masuk antrean Gudang, dan PPIC menerima notifikasi, tetapi PPIC tidak perlu menyetujuinya. Aturan yang sama berlaku untuk Perlengkapan QC. Tambahan baru boleh diminta setelah alokasinya habis, misalnya Plastik Sampel Uji Mutu alokasi 2 di L1 sudah terpakai semua. |
| TC-BR17-2 | Permintaan SPBB Lanjutan yang belum diperlukan ditolak | 1) Login sebagai Production, buka WO L1 PRO-202612-0007 Keripik Kentang Original 100g dengan target 40 kg, lalu ajukan SPBB Lanjutan Kentang Dieng Segar dengan jumlah 5 kg padahal cadangan kentang 10 kg dari kebutuhan 100 kg belum habis. 2) Ajukan lagi SPBB Lanjutan kentang dengan jumlah 5 kg yang sama tanpa mengisi alasan. 3) Ajukan SPBB Lanjutan untuk WO L3 PRO-202612-0004 yang belum bisa dikerjakan karena WO-202612-0004-L2 dengan target 48 kg masih Rework. | Ketiga pengajuan itu harus ditolak dengan pesan yang jelas dan tidak boleh masuk antrean Gudang. SPBB Lanjutan baru boleh diajukan kalau cadangannya sudah habis, alasannya diisi, dan WO-nya memang sedang dikerjakan. |
| TC-BR17-3 | Biaya bahan tambahan SPBB Lanjutan mengikuti yang benar-benar terpakai | 1) Login sebagai PPIC, buka tab HPP WO L1 Keripik Kentang Original 100g yang memakai SPBB Lanjutan Kentang Dieng Segar dengan jumlah 5 kg, lalu periksa nilai SPBB Lanjutannya. 2) Buka tab Bahan WO itu dan periksa kentang yang terpakai serta Sisa Akhirnya. 3) Buka Laporan Produksi dan HPP, lalu periksa total HPP dan pengurang sisanya. | SPBB Lanjutan kentang dengan jumlah 5 kg harus tampil sebesar Rp80.000, dari harga standar Rp16.000 per kg. Biaya bersihnya mengikuti kentang yang benar-benar terpakai. Sisa akhir yang masih layak mengurangi HPP melalui pengurang sisa. |
| **Export Laporan, Master Data & Dokumen (Excel/PDF) (UC-29, BR-S13\*)** |  |  |  |
| TC-D1-15-1 | Angka hasil ekspor laporan identik dengan tampilan layar | 1) Login sebagai Manager Sales. 2) Ekspor keempat jenis laporan atau daftar ke PDF dan Excel. 3) Cocokkan qty satuan pesanan, qty PCS dasar, Net Sales, HPP, dan Laba/Rugi dengan layar. | Seluruh berkas terunduh dengan angka identik terhadap tampilan layar dan rekap HPP D3. Laporan web baru tidak menambah jenis export di luar yang sudah ada. |
| TC-D1-15-2 | Sales Staff ditolak mengakses dan mengekspor Laporan Laba Rugi | 1) Login sebagai Sales Staff. 2) Akses langsung halaman dan endpoint ekspor Laba Rugi (PDF dan Excel). | Halaman serta ekspor Laporan Laba Rugi ditolak server. |
| TC-D2-14-1 | Warehouse Staff dan PPIC Manager ekspor Kartu Stok/Near-Expiry & Warehouse/Location ke PDF dan Excel | 1) Login sebagai Warehouse Staff, ekspor PDF dan Excel Kartu Stok, saldo, Near-Expiry/Expired, dan Master Warehouse/Location. 2) Login sebagai PPIC Manager, ekspor PDF dan Excel Kartu Stok/Dashboard Gudang. | Berkas PDF dan Excel terunduh akurat mengikuti stock_ledger sesuai filter aktif. |
| TC-D2-14-2 | Warehouse Staff ekspor PDF SPBB (Satuan, Satuan per PRO, & Rekap 1 PDF per PRO) berformat A4 Landscape, kop surat resmi, jarak TTD lega (>= 75px), & penerima Tim QC akurat | 1) Login sebagai Warehouse Staff. 2) Buka dokumen SPBB Posted dan klik Export PDF satuan. 3) Pada Riwayat SPBB, pilih No. PRO tertentu dan klik Export PDF per SPBB maupun Export Rekap PDF (Per PRO). 4) Periksa orientasi kertas, kop surat resmi, jarak ruang tanda tangan, dan nama penerima pada SPBB WO_QC. | Seluruh PDF SPBB terunduh dalam orientasi A4 Landscape dengan kop surat resmi PT Jatim Food Nusantara (logo tanpa border), jarak vertikal ruang tanda tangan minimal 75px (tidak sempit), nama penerima Tim QC tidak salah mencetak nama staf produksi, tanpa teks teknis internal, dan tercatat di master_log_activities (action = EXPORT). |
| TC-D3-13-1 | PPIC bisa melakukan export Excel dan PDF pada halaman Laporan Produksi dan HPP dan Pemakaian Bahan Baku | 1) Login sebagai PPIC, buka Laporan Produksi dan HPP periode Desember 2026, lalu unduh Excel dan unduh PDF. 2) Buka Laporan Pemakaian Bahan Baku periode Desember 2026, lalu unduh Excel dan unduh PDF. 3) Periksa nama dan isi file yang terunduh. | Laporan Produksi dan HPP serta Laporan Pemakaian Bahan Baku sama-sama bisa diunduh PPIC sebagai Excel dan PDF. Nama filenya memuat periode laporan dan waktu file dibuat. |
| TC-D3-13-2 | Production hanya mengunduh Laporan Pemakaian Bahan Baku, dan isinya tanpa harga | 1) Login sebagai Production, buka Laporan Pemakaian Bahan Baku periode Desember 2026, unduh Excel lalu unduh PDF. 2) Periksa isi file-nya, cari kolom harga bahan dan kolom HPP. 3) Coba buka Laporan Produksi dan HPP serta menu Harga Standar Item. | Laporan pemakaian bahan untuk Production hanya berisi nama bahan dan jumlah yang terpakai. Kolom harga dan HPP tidak boleh ada. Laporan Produksi dan HPP serta menu Harga Standar Item juga tidak boleh bisa dibuka oleh Production. |
| TC-D4-14-1 | Admin/QC mengelola Master Parameter QC (BOOLEAN_STATUS, NUMERIC_MIN, NUMERIC_MAX, NUMERIC_RANGE) untuk tahap WO_L1, WO_L2, WO_L3, WO_QC, dan FINAL_IR | 1) Login sebagai Admin Master Data atau QC Inspector, buka menu Master Parameter QC (UC-31). 2) Simpan parameter aktif: WO_L1 (3), WO_L2 (2), WO_L3 (3), WO_QC (2: Kode Produksi & Label Kemasan, Metal Detector), dan FINAL_IR (3: Kerapatan Segel, Berat per Pak >= 100,00 g, Visual Kemasan & Integritas Gas). | Seluruh parameter mutu tersimpan di qc_parameters dengan batas standar dan label lulus/gagal sesuai tiap tahap inspeksi; perubahan tercatat di master_log_activities. |
| TC-D4-14-2 | Penolakan kode duplikat, batas numerik tidak valid (max &lt; min), dan pembatasan hak akses Master Parameter QC | 1) Simpan parameter dengan kode duplikat atau NUMERIC_RANGE dengan max_value &lt; min_value. 2) Login sebagai Production Staff lalu coba tambah/ubah parameter QC. | Input tidak valid ditolak dengan pesan “Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.”; Production Staff ditolak RBAC server (VAL-135). |
| TC-SYS-07-1 | Export Excel UTF-8 & PDF berkop/metadata sesuai filter dan tercatat di Master Log Activity | 1) Login sebagai Manajemen/Pimpinan. 2) Filter Laporan Penjualan pada periode tertentu lalu ekspor Excel dan PDF. 3) Periksa isi berkas. 4) Buka Log Viewer (masih sebagai Manajemen), cek event EXPORT. | Berkas Excel dan PDF terunduh sesuai filter; PDF memuat kop PT Jatim Food Nusantara, periode, nama user, dan timestamp cetak; aktivitas tercatat di master_log_activities (action = EXPORT). |
| TC-SYS-08-1 | Admin Master Data ekspor seluruh master data (termasuk Master Satuan & Master Komponen/Tarif Utilitas) ke Excel tanpa kolom rahasia | 1) Login sebagai Admin Master Data. 2) Ekspor Excel untuk Master User & Level, Master Satuan (units), Customer & Item FG, Warehouse & Location, Skema Diskon, Master Komponen & Tarif Utilitas, serta BOM & Overhead. | Seluruh Excel terunduh lengkap; kolom password_hash, pin_hash, rahasia/token OTP, dan recovery code tidak muncul pada berkas Excel Master User. |
| TC-SYS-08-2 | Data kosong atau melebihi batas baris maksimum ditolak | 1) Ekspor laporan dengan filter tanpa data. 2) Simulasikan dataset melebihi batas baris maksimum. | Ekspor dibatalkan dengan pesan “Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.” dan “Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.” |

## Lampiran C. Kontrak Integrasi Service Contract & REST API v1 Antar-Domain

Lampiran ini mendefinisikan kontrak integrasi pertukaran data lintas domain (Core System/SYS serta Domain D1 sampai D4) pada Sistem SCM & Production PT Jatim Food Nusantara berdasarkan hasil audit kode sumber aktual (CodeIgniter 4 + PostgreSQL 18, SRS v13/v14 dengan 32 Use Case, dan skema basis data 55 tabel pada Migrations 000001–000007). Penomoran baku kontrak integrasi antar-domain terdiri atas 33 kontrak (API-01 sampai API-33, dengan 32 kontrak aktif dan API-29 dipertahankan sebagai nomor cadangan agar penomoran tidak bergeser), disertai ringkasan endpoint REST API v1 operasional/intra-domain dan layanan pendukung aktual (Auth MFA/TOTP, RBAC dinamis, Notifikasi, Master Data, Operasional D1–D4, Kredit/DP/Pelunasan DO, serta Verifikasi PDF SHA-256 & QR HMAC-SHA256).

### C.1 Arsitektur Komunikasi Antar-Domain & Standar Global

Sesuai kebutuhan arsitektur Modular Monolith (FR-SYS-04, NFR-ARC-03, dan NFR-INT-01), penulisan langsung ke tabel transaksi milik domain lain dilarang. Setiap kontrak integrasi pada lampiran ini diimplementasikan melalui dua lapisan yang terikat pada interface PHP di direktori app/Contracts/ (31 interface lintas domain):

- Lapisan Internal Monolith (Service Contract / PHP Interface di app/Contracts/{Sys,D1,D2,D3,D4}): digunakan untuk seluruh eksekusi transaksi lintas domain di dalam aplikasi CodeIgniter 4 agar rangkaian operasi berjalan atomik dalam satu PostgreSQL DB Transaction (didukung row-level locking SELECT ... FOR UPDATE pada stock_balances, document_sequences, sales_orders, customers, work_orders, dan delivery_orders) tanpa melakukan self-HTTP call ke localhost.<br>
- Lapisan Eksternal / Pengujian (REST API v1 di /api/v1/\*): berupa controller tipis pada masing-masing modul (Core, D1, D2, D3, D4 di app/Modules/\*/Controllers/Api/ serta app/Controllers/Api/AuthController.php) yang membungkus Service Contract yang sama untuk pengujian integrasi otomatis, dokumentasi kontrak tim, serta kesiapan konsumsi eksternal.<br>

**Tabel C.1 Standar Global Header, Tipe Data, dan Keamanan Kontrak API v1**

| **Aspek Standar** | **Ketentuan Wajib Implementasi** | **Acuan SRS / ERD** |
| --- | --- | --- |
| **Base URL & Versi** | Seluruh endpoint eksternal menggunakan awalan /api/v1/ dengan pertukaran JSON UTF-8 (Content-Type: application/json; Accept: application/json). Filter CSRF global CodeIgniter 4 dikecualikan khusus untuk pola api/v1/\* (app/Config/Filters.php). | FR-SYS-04, NFR-ARC-03 |
| **Autentikasi, MFA Hybrid, TOTP & Single Active Session** | Autentikasi aktual berjalan berbasis Session Cookie CI4 (ci_session) hasil login 2 tahap: kredensial (username/email + bcrypt, lockout 15 menit setelah 5x gagal) diikuti onboarding wajib Setup PIN 6 digit (login pertama) atau verifikasi MFA Hybrid (Offline PIN 6 digit, TOTP 6 digit RFC 6238 jendela maks. 60 detik anti-replay dengan secret terenkripsi, Email OTP 60 detik saat AUTH_EMAIL_OTP_ENABLED=true, atau Recovery Code 8 kode khusus admin_master). Mendukung Remember-Me (cookie jfn_remember 24 jam, tetap wajib MFA), Single Active Session (users.active_session_token SHA-256), Idle Lock Screen (default 1 jam, dapat diatur per user via auto_logout_enabled; mengembalikan HTTP 423 Locked tanpa memutus sesi), dan batas sesi absolut 24 jam (86.400 detik -> HTTP 401 VAL-009). Catatan audit: konstanta BEARER_TOKEN_TTL_SECONDS ada pada AuthService, namun seluruh filter autentikasi aktual memvalidasi session cookie CI4. | FR-SYS-01, FR-SYS-02, FR-SYS-09 s.d. FR-SYS-11, NFR-SEC-02, NFR-SEC-04 |
| **Otorisasi RBAC Server-Side (9 Peran Inti)** | Hak akses diperiksa di sisi server pada setiap route melalui filter: auth (berbasis permission dinamis, mendukung auth:&lt;perm> dan auth:any,&lt;p1>,&lt;p2> -> 403 VAL-003), admin_master (403 VAL-014), d1_pricing_rbac (403 VAL-029/VAL-019/VAL-003), warehouse_rbac (403 VAL-003/VAL-023/VAL-092), d3_standard_cost_rbac (403 VAL-133), dan d4_qc_parameter_rbac (403 VAL-135). Sembilan peran inti: admin_master, sales, manager_sales, ppic_manager, production, warehouse, qc_inspector, logistics, dan manajemen (Direksi/Pimpinan). Di D3, FinancialVisibility::sanitize() otomatis menyembunyikan seluruh field harga/biaya/HPP bagi peran non-finansial (production, warehouse, qc_inspector, sales, logistics) dan menolak input finansial dengan 403 VAL-003. | FR-SYS-01, FR-SYS-12, FR-D3-15, NFR-SEC-07 |
| **Anti Double-Posting (Idempotency-Key)** | Operasi tulis lintas domain dan operasional (POST/PUT/PATCH) menyertakan header Idempotency-Key (maks. 80 karakter, mis. UUID v4 / kunci unik dokumen). D2/D3 menerapkan IdempotencyGuard berbasis kolom unik DB (rm_receivings, spbb_documents, ir_receipts, return_receipts) serta pg_advisory_xact_lock + partial unique index uq_master_log_idempotency pada master_log_activities (kunci kosong/>80 karakter -> 400 VAL-002; duplikat -> 409 VAL-086/VAL-082). Core/D1 menerapkan IdempotencyGuard berbasis cache (kosong -> 400 VAL-001; duplikat -> 409 VAL-086). | FR-D2-13, NFR-INT-02, BR-S09 |
| **Header Pelacakan Domain & Polling Live-Refresh** | Header X-Request-Domain (SYS \| D1 \| D2 \| D3 \| D4) dan X-Correlation-Id otomatis ditangkap oleh AuditLogService::record() ke dalam master_log_activities.payload (request_domain, correlation_id). Header X-Live-Refresh: 1 atau X-Jfn-Background-Poll: 1 menandai polling latar (tidak memperpanjang last_activity agar timer Idle Lock Screen tetap akurat, menonaktifkan DebugToolbar, dan mengirim Cache-Control: no-store). | FR-SYS-03, FR-SYS-14, BR-S10 |
| **Format Ekspor Laporan, Master Data & Dokumen Resmi** | Ekspor laporan dan daftar data master menggunakan Microsoft Excel (.xlsx berbasis PhpSpreadsheet) dengan sanitasi Excel Formula Injection (netralisasi awalan =, +, -, @, tab, CR) serta eksklusi seluruh kolom kredensial/rahasia (password_hash, pin_hash, totp_secret_encrypted, active_session_token, otp_hash, code_hash), dan PDF (berbasis Dompdf) berkop PT Jatim Food Nusantara + metadata cetak. Rute /export-csv tetap dipertahankan sebagai alias kompatibilitas yang menghasilkan berkas .xlsx. Dokumen resmi (SO, Retur, SPBB, PRO, QCI, IR, IRR, DO) mendukung verifikasi QR HMAC-SHA256 (/verify/doc/{entity}/{id}/{role}?sig=...) serta arsip PDF SHA-256 pada 8 tabel berkolom pdf_sha256. | FR-SYS-07\*, FR-SYS-08\*, FR-SYS-15, NFR-SEC-09\*, NFR-INT-06\* |
| **Presisi Numerik, Satuan & Meter Utilitas** | Seluruh nilai kuantitas (numeric(15,4)) dan nominal uang (numeric(15,2)) dikirim sebagai string desimal presisi tetap (mis. "9800000.00", "0.2500") agar bebas galat floating-point; perhitungan server menggunakan ekstensi BCMath. Inventori D2, produksi D3, dan QC D4 beroperasi pada satuan dasar (PCS/KG). PCS dan satuan hitung diskret wajib bilangan bulat; output WO L1 & L2 memakai KG desimal; output WO L3 & PRO Result wajib PCS bilangan bulat; net_weight_grams memakai numeric(10,2) (default 100.00 gram); reserve_pct memakai numeric(5,2) (0–100%). Utilitas JASA pada Master BOM & eksekusi WO memakai meter kumulatif: JSA-LST-01 (KWH), JSA-AIR-01 (M3), dan JSA-GAS-01 (BAR) dengan aturan meter_end >= meter_start >= 0. | NFR-INT-03, FR-D3-02b\*, FR-D3-07, Migrations 000001–000006 |
| **Format Tanggal, Waktu & Atomisitas Transaksi** | Tanggal memakai ISO-8601 (YYYY-MM-DD) dan timestamp memakai ISO-8601 berzona waktu WIB (YYYY-MM-DDTHH:MM:SS+07:00) via AppClock::isoNowWib(), selaras dengan tipe timestamptz PostgreSQL 18. Kegagalan salah satu Service Contract di tengah transaksi wajib memicu rollback penuh tanpa meninggalkan data setengah jadi (partial commit). | NFR-INT-01, NFR-REL-02, BR-22a |

**Tabel C.2 Konvensi Kode Status HTTP dan Penanganan Kesalahan Baku**

| **Kode HTTP** | **Kondisi Penggunaan** | **Contoh Kode & Pesan Kesalahan (Bab 6 & Backend Aktual)** |
| --- | --- | --- |
| **200 OK / 201 Created** | Permintaan baca/ubah berhasil (200) atau sumber daya transaksi/antrean baru berhasil dibuat (201). | status: "success" (atau "ok" pada QcApiController & DeliveryOrderApiController), data: {...} |
| **400 Bad Request** | Format JSON rusak/kosong, header Idempotency-Key tidak dikirim atau > 80 karakter, parameter query tidak dikenal, atau format tanggal tidak valid. | VAL-001 / VAL-002 / VAL-091 / VAL-400: "Header Idempotency-Key wajib diisi." / "Parameter status tidak valid." |
| **401 Unauthorized** | Belum terautentikasi, tahap MFA belum diselesaikan, login gagal/akun terkunci sementara (5x gagal), sesi melewati batas absolut 24 jam, atau Single Active Session dicabut karena login di perangkat lain. | VAL-006 / VAL-007c / VAL-009: "Sesi berakhir. Silakan login kembali." |
| **403 Forbidden** | Pelanggaran RBAC server-side, upaya peran non-finansial mengirim/mengakses field harga/HPP, non-admin menggunakan recovery code, atau upaya mengubah/menghapus Master Log Activity (append-only). | VAL-003 / VAL-014 / VAL-019 / VAL-023 / VAL-029 / VAL-033 / VAL-092 / VAL-121 / VAL-122 / VAL-133 / VAL-135: "Anda tidak memiliki hak akses untuk aksi ini." |
| **404 Not Found** | ID dokumen, master item, customer, batch, atau referensi lintas domain tidak ditemukan. | VAL-004 / VAL-404 / VAL-077: "Data dokumen atau referensi yang diminta tidak ditemukan." |
| **405 Method Not Allowed** | Penghapusan permanen data master yang dilarang (DELETE /api/v1/inventory/warehouses\*). | VAL-003: "Data master gudang dan lokasi tidak dapat dihapus permanen; gunakan nonaktifkan status." |
| **409 Conflict** | Double-submit (Idempotency-Key duplikat), dokumen sudah diposting/disetujui/diinspeksi, SPBB Awal ganda pada WO yang sama, atau konflik unik tarif aktif. | VAL-043 / VAL-044 / VAL-054 / VAL-071 / VAL-082 / VAL-086 / VAL-093 / VAL-104 / VAL-132 / VAL-136 / ST-001: "Dokumen IR atau RET ini sudah pernah diposting sebelumnya." |
| **422 Unprocessable Entity** | Pelanggaran aturan bisnis: zona Bahaya tanpa non_profit_reason/notes, batas kredit/DP tidak valid, retur &lt; 1.000 PCS atau > 20% tanpa exception_notes, batch Expired, cadangan Rework masih ada saat SPBB Lanjutan, atau WO belum Completed/Lulus QC. | VAL-002 / VAL-032b / VAL-039 / VAL-040 / VAL-041 / VAL-047 / VAL-049 / VAL-050 / VAL-056 / VAL-061 / VAL-063b / VAL-067 / VAL-068a / VAL-070 / VAL-077..090 / VAL-102b / VAL-106..108 / VAL-116 / VAL-120 / VAL-134 / VAL-137 |
| **423 Locked** | Layar terkunci otomatis oleh server-enforced Idle Lock Screen tanpa memutus sesi; respons memuat locked: true dan lock_url untuk membuka kunci memakai PIN 6 digit. | VAL-009: "Layar terkunci karena tidak ada aktivitas. Masukkan PIN 6 digit untuk melanjutkan." |
| **429 Too Many Requests** | Permintaan kirim ulang Email OTP masih berada dalam masa jeda cooldown 60 detik. | VAL-007 (errors.retry_after_seconds): "Tunggu sebelum meminta kode OTP baru." |
| **500 Internal Error** | Kegagalan internal sistem/transaksi; seluruh perubahan di-rollback tanpa membocorkan stack trace atau query SQL. | VAL-004 / SYS-500: "Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi." |

| **Format Envelope Respons Baku (Sukses, Gagal, & Layar Terkunci — NFR-REL-01)** |
| --- |
| // Respons Sukses Baku (HTTP 200 / 201 — Core/SYS, D1, D2, D3, & D4/QcParameters)<br>{<br>"status": "success",<br>"message": "Operasi berhasil diproses.",<br>"data": { ... },<br>"meta": { "timestamp": "2026-12-28T08:40:00+07:00", "domain": "D2" }<br>}<br>// Catatan audit: D1 menyertakan field opsional "csrf_hash" & header X-CSRF-TOKEN;<br>// QcApiController & DeliveryOrderApiController (D4) memakai "status": "ok" tanpa field "message".<br>// Respons Gagal Baku (HTTP 400 / 401 / 403 / 404 / 405 / 409 / 422 / 429 / 500 — Tanpa Stack Trace)<br>{<br>"status": "error",<br>"error_code": "VAL-061",<br>"message": "WO belum dapat dijalankan karena WO tahap sebelumnya belum Completed dan Lulus QC.",<br>"errors": { "work_order_id": ["WO-202612-0001-L1 masih berstatus qc_status = TIDAK_LULUS"] }<br>}<br>// Respons Layar Terkunci (HTTP 423 Locked — Idle Lock Screen tanpa memutus sesi)<br>{<br>"status": "error",<br>"error_code": "VAL-009",<br>"locked": true,<br>"message": "Layar terkunci karena tidak ada aktivitas.",<br>"lock_url": "https://&lt;host>/auth/lock-screen",<br>"errors": {}<br>} |

### C.2 Ringkasan Kontrak REST API v1 & Service Contract Antar-Domain

Tabel C.3 merangkum seluruh 26 kontrak integrasi antar-domain yang dikelompokkan berdasarkan domain pemilik data. Kolom kedua menampilkan endpoint REST API v1 sekaligus nama method Service Contract internal pada CodeIgniter 4 agar tim pengembang dapat langsung memetakan implementasi layanan maupun koleksi pengujian Postman.

**Tabel C.3 Daftar Lengkap Kontrak REST API v1 & Service Contract Antar-Domain**

| **Kode** | **Endpoint REST API v1 & Service Contract** | **Konsumen** | **Fungsi Integrasi Utama** | **Status / UC** |
| --- | --- | --- | --- | --- |
| **Pemilik: Core System & Master Data Bersama (SYS) 3 Kontrak (API-01 s.d. API-03)** |  |  |  |  |
| **API-01** | POST /api/v1/logs/activities<br>*Service: AuditLogService::record(array $dto)* | D1, D2, D3, D4 | Mencatat seluruh jejak audit (AUTH, SECURITY, MASTER, TRANSACTION, API, EXPORT) secara append-only ke master_log_activities dengan redaksi 21 key sensitif otomatis. | Aktif / UC-28, UC-29 |
| **API-02** | GET /api/v1/logs/activities (+ /{id})<br>*Service: AuditLogService::search(array $filter)* | D1 (Manager Sales, Manajemen), SYS | Menyediakan pencarian, filter, detail perubahan (changes), ringkasan KPI, serta data sumber ekspor Excel (.xlsx)/PDF Master Log Activity. | Aktif / UC-28, UC-29 |
| **API-03** | POST /api/v1/system/document-sequences/next<br>*Service: DocumentSequenceService::generateNext()* | D1, D2, D3, D4 | Menghasilkan nomor dokumen & batch otomatis per bulan (YYYYMM) secara atomik via SELECT ... FOR UPDATE pada document_sequences (18 tipe dokumen/batch). | Aktif / UC-07, 09, 11, 15–17, 21, 23, 24, 32 |
| **Pemilik: Domain D1: Sales & Procurement 4 Kontrak (API-04 s.d. API-07)** |  |  |  |  |
| **API-04** | GET /api/v1/sales-orders (+ /{id})<br>*Service: SalesOrderQueryService::getOpenOrders() / getOrderDetail()* | D3, D4 | Menyediakan daftar SO Approved/Partially Delivered (Multi-Satuan Jual, conversion_factor_snapshot, qty_\*_base, hpp_zone) bagi PRO (D3) & DO (D4); detail /{id} mendukung fallback seluruh status SO. | Aktif / UC-11, UC-24 |
| **API-05** | PATCH /api/v1/sales-orders/{id}/delivery-progress<br>*Service: SalesOrderProgressService::adjustProgress()* | D2 | Memperbarui qty_delivered & qty_delivered_base serta status SO (Approved / Partially Delivered / Fully Delivered) secara atomik saat Barang Keluar DO (INCREASE) atau Return Receipt (DECREASE). | Aktif / UC-17, UC-19 |
| **API-06** | GET /api/v1/returns (+ /{id})<br>*Service: SalesReturnQueryService::listByStatus() / getById()* | D2, D3, D4 | Menyediakan daftar dan detail Retur (RET) multi-satuan per status untuk verifikasi QC (D4), Return Receipt (D2), PRO Tambahan (D3: Approved & Replacement In Progress), dan DO Pengganti (D4). | Aktif / UC-11, 17, 23, 24 |
| **API-07** | PATCH /api/v1/returns/{id}/status<br>*Service: SalesReturnStateService::updateStatus()* | D2, D4 | Memperbarui siklus status RET (Pending QC -> Verified Defect/Cancelled -> Approved -> Replacement In Progress -> Completed), bukti IR historis, serta realisasi qty_received_defect(_base) & qty_replaced(_base). | Aktif / UC-17, 19, 23 |
| **Pemilik: Domain D2: Warehouse & Inventory 11 Kontrak (API-08 s.d. API-18)** |  |  |  |  |
| **API-08** | GET /api/v1/inventory/warehouses<br>*Service: WarehouseQueryService::listWithLocations()* | D2, D3 (PPIC) | Menyediakan daftar Master Warehouse (WH-RM, WH-PROD, WH-FG, WH-DEFECT) & lokasi rak beserta status has_active_stock secara read-only bagi PPIC & Gudang. | Aktif / UC-04, UC-29 |
| **API-09** | GET /api/v1/inventory/rm-availability<br>*Service: InventoryAvailabilityService::checkRmStock()* | D3 | Memeriksa ketersediaan stok aktif gabungan WH-PROD (dikurangi komitmen WO aktif, FEFO) + WH-RM untuk item RM & QC_CONSUMABLE, mengecualikan batch Expired, dan mengembalikan peringatan Near-Expiry. | Aktif / UC-12, UC-18 |
| **API-10** | POST /api/v1/inventory/spbb-requests<br>*Service: SpbbRequestService::createRequest()* | D3 | Membuat antrean dokumen SPBB berstatus Requested (hanya tipe AWAL atau LANJUTAN) untuk item RM & QC_CONSUMABLE; memvalidasi cadangan habis & parent_spbb_id Posted pada SPBB Lanjutan. | Aktif / UC-12, 13, 16 |
| **API-11** | GET /api/v1/inventory/spbb-documents (alias /spbb)<br>*Service: SpbbQueryService::listByWorkOrder()* | D3, D4 | Menyediakan daftar dokumen SPBB (status Requested \| Posted) beserta item qty_requested & qty_issued tanpa field harga (standard_cost_snapshot disembunyikan) untuk gate eksekusi WO & acuan parent_spbb_id. | Aktif / UC-12, 13, 14, 16 |
| **API-12** | POST /api/v1/inventory/wh-prod/consume<br>*Service: WhProdConsumptionService::consumeNet()* | D3, D4 (via D3) | Memotong saldo WH-PROD secara FEFO (blokir batch Expired) dalam 3 mode: default neto RM (PROD_CONSUME), RM_DELTA (PROD_CONSUME delta), dan QC_INSPECTION (QC_CONSUME untuk QC_CONSUMABLE per inspeksi). | Aktif / UC-12, UC-32 |
| **API-13** | POST /api/v1/inventory/qc-receipt<br>*Service: IrReceiptQueueService::enqueueOrPost()* | D4 | Memvalidasi dan mendaftarkan antrean hasil Inspection Report akhir maupun penyelesaian Hold (hold_resolution_id) dari D4 ke Gudang D2 tanpa langsung memutasi stok (posting stok lewat ir-receipts/{id}/post). | Aktif / UC-17, 21, 22 |
| **API-14** | PATCH /api/v1/inventory/batches/{id}/reject-disposition<br>*Service: BatchDispositionService::markSellableReject()* | D4 | Mengubah batches.reject_disposition menjadi SIAP_JUAL_REJECT untuk batch bersaldo di WH-DEFECT setelah QC menetapkan disposisi DIJUAL_KEMBALI. | Aktif / UC-22, UC-23 |
| **API-15** | GET /api/v1/inventory/balances<br>*Service: StockBalanceQueryService::getAvailableBalances()* | D1, D3, D4 | Menyediakan saldo stok real-time satuan dasar (PCS/KG) berpaginasi dari stock_balances (selalu mengecualikan item JASA) untuk WH-FG per so_id, WH-DEFECT (NONE/SIAP_JUAL_REJECT), WH-PROD, dan WH-RM. | Aktif / UC-07, 18, 22, 24 |
| **API-16** | GET /api/v1/inventory/stock-ledger<br>*Service: StockLedgerQueryService::getStockCard()* | D3 (PPIC, Production) | Menyediakan riwayat mutasi append-only Kartu Stok (RECEIVING_RM, SPBB_OUT_RM, SPBB_IN_PROD, PROD_CONSUME, QC_CONSUME, IR_RECEIPT, RETURN_RECEIPT, DO_OUT) beserta running_balance & umur batch. | Aktif / UC-18, UC-29 |
| **API-17** | GET /api/v1/inventory/return-receipts<br>*Service: ReturnReceiptQueryService::listPosted()* | D4 | Menyediakan daftar Return Receipt (RR, batch BTH-RET) yang telah diposting ke WH-DEFECT beserta flag is_inspected sebagai prasyarat pembuatan IR Retur (IRR) di D4. | Aktif / UC-23 |
| **API-18** | GET /api/v1/inventory/do-dispatch-allocations<br>*Service: DispatchTraceService::getByDeliveryOrder()* | D1, D4 | Menyediakan jejak picking batch & lokasi rak pada DO hingga origin_inspection_report_id (langsung dari ir_receipt_items atau tidak langsung via return_receipt_items) untuk verifikasi retur tanpa foto/video. | Aktif / UC-17, UC-23 |
| **Pemilik: Domain D3: Production 9 Kontrak (API-19 s.d. API-27)** |  |  |  |  |
| **API-19** | GET /api/v1/production/hpp-estimate<br>*Service: HppEstimateService::getLatestUnitHpp()* | D1 | Menghitung Estimasi HPP per 1 PCS dari Master BOM ACTIVE (RM resep + cadangan + utilitas JASA): mengembalikan estimated_hpp_per_unit (plafon), estimated_hpp_recipe_per_unit, serta estimasi QC_CONSUMABLE terpisah. | Aktif / UC-07, UC-08 |
| **API-20** | GET /api/v1/production/hpp-summary<br>*Service: HppReportService::getPeriodSummary()* | D1 (Manager Sales, Manajemen) | Menyediakan Rekap HPP bersih historis per periode (material, cadangan terpakai, utilitas JASA, SPBB Lanjutan, pemakaian QC_CONSUMABLE, pengurang sisa WH-PROD, dan breakdown per PRO termasuk PRO Tambahan Retur). | Aktif / UC-26, UC-29 |
| **API-21** | GET /api/v1/production/work-orders<br>*Service: WorkOrderQueryService::listByFilter() / getById()* | D2, D4 | Menyediakan daftar WO (L1, L2, L3 — tanpa WO-QC) dengan batch_number BTH-PRO, output_uom (KG/PCS), output_item_name, rm_bom_snapshots, dan qc_consumables tanpa field biaya/HPP untuk SPBB D2 & antrean QC D4. | Aktif / UC-16, 20, 32 |
| **API-22** | PATCH /api/v1/production/work-orders/{id}/qc-status<br>*Service: WorkOrderQcGateService::updateQcStatus()* | D4 | Gatekeeper kelulusan QC per lini WO (LULUS/TIDAK_LULUS): mencatat pemakaian nyata QC_CONSUMABLE ke wo_qc_consumable_usages & memotong WH-PROD (QC_CONSUME via API-12), memvalidasi berat sampel L3, dan mengubah status ke Rework bila tidak lulus. | Aktif / UC-12, 14, 32 |
| **API-23** | PATCH /api/v1/production/work-orders/{id}/spbb-sync<br>*Service: WorkOrderMaterialSyncService::syncPostedSpbb()* | D2 | Menyinkronkan SPBB Posted (AWAL/LANJUTAN) ke WO & PRO berdasarkan data otoritatif DB, memperbarui qty_additional untuk QC_CONSUMABLE, serta mengakumulasi total_hpp_spbb_lanjutan & total_hpp PRO. | Aktif / UC-13, 14, 16 |
| **API-24** | GET /api/v1/production/pro/{id}/so-allocations<br>*Service: ProAllocationService::getOrderedAllocations()* | D2 | Menyediakan daftar alokasi SO milik PRO terurut priority_order (FIFO SO) beserta qty_allocated, qty_fulfilled, qty_open, dan sales_return_status untuk distribusi stok Accepted ke WH-FG pada IR Receipt. | Aktif / UC-17 |
| **API-25** | PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment<br>*Service: ProAllocationService::recordFulfillment()* | D2 | Memperbarui pro_so_allocations.qty_fulfilled secara atomik setelah D2 memposting stok Accepted ke WH-FG (IR Receipt awal maupun hasil Release Hold). | Aktif / UC-17 |
| **API-26** | GET /api/v1/production/pro-results (+ /{id})<br>*Service: ProResultQueryService::listPendingQc() / getById()* | D2, D4 | Menyediakan antrean & detail PRO Result (Pending QC / Inspected) mencakup batch_number BTH-PRO, qty_produced, qty_good, qty_reject, qty_rework, dan variance_reason (dari execution_notes WO L3) bagi QC Akhir & IR Receipt. | Aktif / UC-14, 17, 21 |
| **API-27** | PATCH /api/v1/production/pro-results/{id}/status<br>*Service: ProResultService::markInspected()* | D4 | Menutup status pro_results dari Pending QC menjadi Inspected setelah Inspection Report aktif terverifikasi diterbitkan oleh D4 (idempoten bila IR sama). | Aktif / UC-21 |
| **Pemilik: Domain D4: Quality & Logistics 6 Kontrak (API-28 s.d. API-33)** |  |  |  |  |
| **API-28** | POST /api/v1/qc/pro-results<br>*Service: QcQueueService::registerProResult()* | D3 | Mendaftarkan PRO Result berstatus Pending QC ke antrean inspeksi akhir D4 dan memastikan belum ada IR aktif ganda pada pro_result_id terkait. | Aktif / UC-14, UC-21 |
| **API-29** | CADANGAN Nomor cadangan (tidak diimplementasikan)<br>*Service: Tidak ada service contract* | - | Nomor dipertahankan agar penomoran API-30 s.d. API-33 tidak bergeser. Antrean QC WO memakai API-21, detail WO & qc_consumables memakai GET /api/v1/production/work-orders/{id}, dan riwayat/inspeksi memakai API-30. | Cadangan / UC-20, UC-32 |
| **API-30** | GET /api/v1/qc/wo-inspections<br>*Service: WoQcInspectionQueryService::listByWorkOrder()* | D3 (PPIC, Production), D4 | Menyediakan riwayat inspeksi QC in-process per lini WO (QCI-YYYYMM-XXXX, check_sequence 1..n), rincian hasil qc_parameters, dan pemakaian qc_consumables tanpa harga/HPP. | Aktif / UC-12, 31, 32 |
| **API-31** | GET /api/v1/qc/inspection-reports (+ /{id})<br>*Service: InspectionReportQueryService::listOrGetEvidence() / getEvidence()* | D1, D2 | Menyediakan antrean IR & Hold Resolution siap posting (pending_receipt=true) bagi D2 serta detail Dokumen Bukti IR dengan parameter dinamis FINAL_IR (ir_parameter_results) dan metadata arsip PDF SHA-256 (pada /{id}). | Aktif / UC-09, 17, 22, 23 |
| **API-32** | GET /api/v1/delivery-orders (+ /{id})<br>*Service: DeliveryOrderQueryService::listByStatus() / getById()* | D1, D2 | Menyediakan daftar & detail DO (Siap Kirim / Kirim / Diterima) multi-satuan, received_at, 5 kolom status pembayaran DO (payment_status, payment_due_date, payment_reference, paid_at, paid_confirmed_by), dan metadata PDF SHA-256 (pada /{id}). | Aktif / UC-09, UC-19, UC-25 |
| **API-33** | PATCH /api/v1/delivery-orders/{id}/status<br>*Service: DeliveryOrderDispatchService::markDispatched()* | D2 | Memperbarui status DO dari Siap Kirim menjadi Kirim (mencatat dispatched_by & dispatched_at) setelah Gudang D2 menyelesaikan picking do_dispatch_allocations & mutasi DO_OUT, dengan opsi sinkronisasi otomatis ke D1. | Aktif / UC-19 |

### C.3 Spesifikasi Detail Kontrak API per Domain

Bagian ini merinci spesifikasi teknis setiap kontrak (API-01 sampai API-26) menggunakan format tabel dua kolom yang selaras dengan spesifikasi Use Case pada Bab 5.3 SRS, sehingga mempermudah penelusuran struktur payload JSON, respons, aturan validasi server, serta relasi tabel pada ERD v8.

#### C.3.1 Core System & Master Data Bersama (SYS)

**API-01 - POST /api/v1/logs/activities** *(Revisi)*

| **API-01 \| POST /api/v1/logs/activities** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\Sys\AuditLogServiceInterface<br>Class: Modules\Core\Services\AuditLogService::record(array $dto): array<br>Controller: Modules\Core\Controllers\Api\V1\AuditLogApiController::store() [filter: auth] |
| **Pemilik / Konsumen / Acuan** | Pemilik: SYS \| Konsumen: D1, D2, D3, D4 \| Acuan: UC-28, UC-29 / FR-SYS-03, FR-SYS-07\*<br>Pemicu: Seluruh aksi transaksi, perubahan data master, autentikasi MFA/TOTP/PIN/Single Active Session/Lock Screen, konfirmasi pembayaran & batas kredit, serta ekspor Excel (.xlsx)/PDF pada seluruh domain. |
| **Tujuan & Perilaku Bisnis** | Menyimpan jejak audit terpusat bersifat append-only (dilarang UPDATE/DELETE oleh trigger DB trg_master_log_activities_append_only serta route match PUT/PATCH/DELETE yang mengembalikan 403 VAL-122). Mencatat snapshot old_values, new_values, payload JSON, document_number, dan parent_spbb_id (BR-17). AuditLogService otomatis meredaksi 21 key rahasia (password, pin, totp_secret, otp, recovery_code, active_session_token, token, dll.) menjadi "[REDACTED]" dan menyisipkan header X-Request-Domain serta X-Correlation-Id ke payload. |
| **Parameter / Request Payload** | {<br>"event_category": "TRANSACTION",<br>"domain_code": "D3",<br>"action": "EXECUTE_WO",<br>"status": "SUCCESS",<br>"entity_type": "work_orders",<br>"entity_id": 1,<br>"entity_label": "WO-202612-0001-L1",<br>"document_number": "WO-202612-0001-L1",<br>"parent_spbb_id": null,<br>"old_values": null,<br>"new_values": { "qty_leftover": "2.0000", "qty_consumed": "253.0000" },<br>"payload": { "warehouse": "WH-PROD", "batch": "BTH-RM-202612-001" },<br>"source": "api",<br>"user_id": 5,<br>"actor_username": "prod_jfn",<br>"role_code": "production"<br>} |
| **Respons Sukses** | 201 Created:<br>{<br>"status": "success",<br>"message": "Aktivitas log berhasil dicatat.",<br>"data": { "log_id": 1045, "created_at": "2026-12-28T12:00:05+07:00" },<br>"meta": { "timestamp": "2026-12-28T12:00:05+07:00", "domain": "SYS" }<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): payload JSON kosong/bukan array. 422 (VAL-002): event_category bukan AUTH\|SECURITY\|MASTER\|TRANSACTION\|API\|EXPORT, domain_code bukan SYS\|D1\|D2\|D3\|D4, status bukan SUCCESS\|FAILED, source bukan app\|api\|seeder\|system, entity_type/entity_label/action kosong, atau user_id kosong pada aksi sukses aplikasi (chk_log_actor_required). 403 (VAL-122): upaya PUT/PATCH/DELETE pada /api/v1/logs/activities\* selalu ditolak. |
| **Relasi Tabel ERD (55 Tabel)** | Write: master_log_activities (append-only; partial unique index uq_master_log_idempotency). Read: users. |

**API-02 - GET /api/v1/logs/activities (+ /{id})** *(Baru / Sinkronisasi 33 Kontrak)*

| **API-02 \| GET /api/v1/logs/activities (+ /{id})** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\Sys\AuditLogServiceInterface<br>Class: Modules\Core\Services\AuditLogService::search(array $filter = []): array / findById(int $id): ?array<br>Controller: Modules\Core\Controllers\Api\V1\AuditLogApiController::index() & show(int $id) [filter: auth] |
| **Pemilik / Konsumen / Acuan** | Pemilik: SYS \| Konsumen: SYS (Admin Master Data), D1 (Manager Sales, Manajemen/Pimpinan) \| Acuan: UC-28, UC-29 / FR-SYS-03, FR-SYS-07\*<br>Pemicu: Pembukaan Log Viewer (UC-28), peninjauan diff perubahan (show/{id}), serta ekspor Master Log ke Excel (.xlsx) & PDF (UC-29). |
| **Tujuan & Perilaku Bisnis** | Menyediakan pembacaan jejak audit lintas domain secara kronologis, read-only, dan berpaginasi beserta ringkasan KPI (summary) dan rincian perubahan per field (changes) pada endpoint detail /{id}. Hanya dapat diakses oleh peran pada VIEWER_ROLES (admin_master, manager_sales, manajemen). |
| **Parameter / Request Payload** | Query Params (GET /api/v1/logs/activities):<br>?start_date=2026-12-01&end_date=2026-12-31&domain_code=D2&event_category=TRANSACTION<br>&action=&status=SUCCESS&user_id=&role_code=&actor_username=&document_number=&parent_spbb_id=<br>&q=&page=1&per_page=50 (maks. per_page = 200)<br>Detail satuan: GET /api/v1/logs/activities/{id} |
| **Respons Sukses** | 200 OK:<br>{<br>"items": [{<br>"id": 1045, "event_category": "EXPORT", "domain_code": "D1", "action": "EXPORT",<br>"status": "SUCCESS", "document_number": null, "parent_spbb_id": null,<br>"actor_username": "mgr_sales_jfn", "role_code": "manager_sales",<br>"payload": { "format": "xlsx", "report": "profit_loss" },<br>"created_at": "2026-12-28T12:05:00+07:00"<br>}],<br>"pagination": { "page": 1, "per_page": 50, "total": 124 },<br>"summary": { "total_logs": 124, "today_total": 18, "master_changes": 9, "auth_total": 22, "auth_success": 20, "auth_failed": 2, "failed_total": 4 }<br>} |
| **Validasi & Kode Error** | 403 (VAL-121): peran di luar admin_master, manager_sales, dan manajemen ditolak. 422 (VAL-120): start_date > end_date. 404 (VAL-004): log id pada /{id} tidak ditemukan. Ekspor dibatasi maks. 10.000 baris Excel / 1.000 baris PDF (VAL-127). |
| **Relasi Tabel ERD (55 Tabel)** | Read: master_log_activities, users. |

**API-03 - POST /api/v1/system/document-sequences/next** *(Baru / Sinkronisasi 33 Kontrak)*

| **API-03 \| POST /api/v1/system/document-sequences/next** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\Sys\DocumentSequenceServiceInterface<br>Class: App\Modules\D2\Services\DocumentSequenceService::generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array<br>Controller: Modules\Core\Controllers\Api\V1\DocumentSequenceApiController::next() [filter: auth] |
| **Pemilik / Konsumen / Acuan** | Pemilik: SYS (implementasi engine di D2/Services/DocumentSequenceService) \| Konsumen: D1, D2, D3, D4 \| Acuan: UC-07, 09, 11, 15–17, 21, 23, 24, 32 / FR-SYS-05, BR-S12<br>Pemicu: Setiap pembuatan dokumen transaksi atau batch baru di D1–D4 di dalam satu PostgreSQL DB Transaction. |
| **Tujuan & Perilaku Bisnis** | Menghasilkan nomor dokumen dan nomor batch unik berurutan per bulan (YYYYMM) secara atomik melalui upsert + SELECT ... FOR UPDATE pada document_sequences. Mendukung 18 tipe: 14 tipe dokumen 4 digit (SO, SO-REJ, RET, RR, PRO, WO, SPBB, QCI, IR, IRR, IRR-RCV, DO, DO-REJ, RCV) dan 4 tipe batch 3 digit (BTH-RM, BTH-FG, BTH-DEF, BTH-RET), dengan sinkronisasi floor otomatis terhadap tabel transaksi terkait. Catatan: batch produksi BTH-PRO-YYYYMM-XXXXXX dibentuk oleh WorkOrderService::ensureProductionBatch() memakai pro_id 6 digit. |
| **Parameter / Request Payload** | {<br>"doc_type": "SO",<br>"period_ym": "202612",<br>"suffix": null<br>}<br>// period_ym opsional (default bulan berjalan WIB format YYYYMM); suffix opsional (mis. "L1" untuk WO) |
| **Respons Sukses** | 200 OK:<br>{<br>"doc_type": "SO",<br>"period_ym": "202612",<br>"sequence_number": 2,<br>"document_number": "SO-202612-0002"<br>} |
| **Validasi & Kode Error** | 422 (VAL-002): doc_type tidak termasuk 18 tipe valid atau period_ym bukan format YYYYMM (bulan 01–12). 500 (VAL-004): kegagalan transaksi me-rollback kenaikan nomor urut. Catatan audit kode: pada DocumentSequenceApiController baris 44 terdapat pemanggilan $e->getStatusCode() (seharusnya $e->getHttpStatus() pada D2\Exceptions\DomainValidationException) saat menangkap error validasi via REST. |
| **Relasi Tabel ERD (55 Tabel)** | Write: document_sequences (SELECT ... FOR UPDATE). Read (sinkronisasi floor): batches, rm_receivings, spbb_documents, ir_receipts, return_receipts. |

#### C.3.2 Domain D1: Sales & Procurement

**API-04 - GET /api/v1/sales-orders (+ /{id})** *(Revisi)*

| **API-04 \| GET /api/v1/sales-orders (+ /{id})** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D1\SalesOrderQueryServiceInterface<br>Class: App\Modules\D1\Services\SalesOrderQueryService::getOpenOrders(array $filter = []): array & getOrderDetail(int $soId): array<br>Controller: App\Modules\D1\Controllers\Api\SalesOrderApiController::index() & show(int $id) [filter: auth] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D1 \| Konsumen: D3, D4 \| Acuan: UC-11, UC-24 / FR-D1-14, FR-D3-03, FR-D4-06<br>Pemicu: Pembuatan PRO Tunggal/Konsolidasi/Tambahan (D3) dan pembuatan DO Reguler/DO-REJ/DO Pengganti (D4). |
| **Tujuan & Perilaku Bisnis** | Menarik daftar SO berstatus Approved atau Partially Delivered lengkap dengan Multi-Satuan Jual (unit_id, unit_code, conversion_factor_snapshot), kuantitas pesanan/terkirim/sisa dalam satuan pesanan maupun satuan dasar PCS (\*_base), harga & hpp_zone. Untuk D3 wajib memakai filter so_type=REGULER karena SO-REJ melewati produksi (BR-09). Endpoint detail GET /api/v1/sales-orders/{id} mencoba getOrderDetail() terlebih dahulu dan otomatis fallback ke SalesOrderRepository::findDetailById() sehingga SO berstatus Draft, Submitted, Pending Approval, atau Fully Delivered (termasuk approval_level, non_profit_reason, kredit/DP, pdf_sha256, related_docs) tetap dapat dibaca. |
| **Parameter / Request Payload** | Query Params (GET /api/v1/sales-orders):<br>?status=Approved,Partially%20Delivered&so_type=REGULER&item_fg_id=1&customer_id=&sales_order_id=&order=created_desc<br>(Untuk D4 DO-REJ gunakan so_type=REJECT; detail: GET /api/v1/sales-orders/{id}) |
| **Respons Sukses** | 200 OK:<br>[{<br>"sales_order_id": 1, "so_number": "SO-202612-0001", "so_type": "REGULER",<br>"so_date": "2026-12-01", "status": "Partially Delivered", "hpp_zone": "AMAN",<br>"customer_id": 1, "customer_code": "CUST-001", "customer_name": "PT Maju Jaya",<br>"shipping_address": "Jl. Raya Darmo No. 45, Surabaya",<br>"items": [{<br>"sales_order_item_id": 1, "item_id": 1, "item_code": "FG-KTG-ORI", "item_name": "Keripik Kentang Original 100g",<br>"unit_id": 6, "unit_code": "DUS", "conversion_factor_snapshot": "40.0000",<br>"qty_ordered": "25.0000", "qty_ordered_base": "1000.0000",<br>"qty_delivered": "24.0000", "qty_delivered_base": "960.0000",<br>"qty_remaining": "1.0000", "qty_remaining_base": "40.0000",<br>"base_unit_price": "496400.00", "net_unit_price": "496400.00", "subtotal_net": "12410000.00", "hpp_zone": "AMAN"<br>}]<br>}] |
| **Validasi & Kode Error** | 400 (VAL-400): parameter status (hanya Approved / Partially Delivered pada list terbuka) atau so_type (hanya REGULER / REJECT) tidak valid. 404 (VAL-404): sales_order_id pada /{id} tidak ditemukan. Catatan: informasi stok tersedia WH-FG/WH-DEFECT (stock_fg, stock_fg_base, stock_defect, stock_defect_base) pada form DO digabung oleh DeliveryOrderService D4 melalui API-15 (StockBalanceQueryService). |
| **Relasi Tabel ERD (55 Tabel)** | Read: sales_orders, sales_order_items, customers, items, units (+ users, pro_so_allocations, production_orders, delivery_orders, sales_returns, master_log_activities pada fallback detail). |

**API-05 - PATCH /api/v1/sales-orders/{id}/delivery-progress** *(Revisi)*

| **API-05 \| PATCH /api/v1/sales-orders/{id}/delivery-progress** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D1\SalesOrderProgressServiceInterface<br>Class: App\Modules\D1\Services\SalesOrderProgressService::adjustProgress(int $soId, array $payload, ?string $idempotencyKey = ''): array<br>Controller: App\Modules\D1\Controllers\Api\SalesOrderApiController::updateDeliveryProgress(int $id) [filter: auth] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D1 \| Konsumen: D2 \| Acuan: UC-17, UC-19 / FR-D1-10, FR-D1-14, FR-D2-11, FR-D2-12<br>Pemicu: Dipanggil secara atomik dalam 1 DB Transaction oleh D2 saat posting Barang Keluar DO (direction=INCREASE) dan saat Return Receipt (direction=DECREASE). |
| **Tujuan & Perilaku Bisnis** | Menjaga sinkronisasi pemenuhan SO baik pada satuan pesanan (qty_delivered) maupun satuan dasar PCS (qty_delivered_base) dengan row-level lock SELECT ... FOR UPDATE pada sales_orders & sales_order_items. Otomatis mengubah status SO antar Approved, Partially Delivered, dan Fully Delivered (saat Return Receipt diposting, qty_delivered turun sehingga SO kembali Partially Delivered; saat DO Pengganti terkirim, SO kembali Fully Delivered). |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-do-out-202612-0001<br>{<br>"direction": "INCREASE",<br>"reference_type": "DO_OUT",<br>"reference_id": 1,<br>"reference_number": "DO-202612-0001",<br>"items": [<br>{ "sales_order_item_id": 1, "qty_delta": "24.0000", "qty_delta_base": "960.0000" }<br>]<br>} |
| **Respons Sukses** | 200 OK:<br>{<br>"sales_order_id": 1, "so_number": "SO-202612-0001",<br>"previous_status": "Approved", "new_status": "Partially Delivered",<br>"items": [{<br>"sales_order_item_id": 1, "qty_delivered": "24.0000",<br>"qty_delivered_base": "960.0000", "qty_remaining_base": "40.0000"<br>}]<br>} |
| **Validasi & Kode Error** | 409 (VAL-086): Idempotency-Key sudah pernah diproses pada master_log_activities untuk sales_orders terkait. 404 (VAL-404): SO atau sales_order_item_id tidak ditemukan. 422 (VAL-049): direction bukan INCREASE/DECREASE. 422 (VAL-050): status SO masih Draft/Submitted/Pending Approval. 422 (VAL-051): hasil qty_delivered_base &lt; 0 atau > qty_ordered_base (chk_soi_qty_del_base). |
| **Relasi Tabel ERD (55 Tabel)** | Write: sales_orders, sales_order_items (FOR UPDATE). Write Log: master_log_activities (action=POST). |

**API-06 - GET /api/v1/returns (+ /{id})** *(Revisi)*

| **API-06 \| GET /api/v1/returns (+ /{id})** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D1\SalesReturnQueryServiceInterface<br>Class: App\Modules\D1\Services\SalesReturnQueryService::listByStatus(array $filter = []): array & getById(int $retId): array<br>Controller: App\Modules\D1\Controllers\Api\SalesOrderApiController::returnsIndex() & returnShow(int $id) [filter: auth] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D1 \| Konsumen: D2, D3, D4 \| Acuan: UC-11, UC-17, UC-23, UC-24 / FR-D1-11, FR-D1-12<br>Pemicu: D4 menarik status=Pending QC (verifikasi IR historis) dan Replacement In Progress (DO Pengganti); D2 menarik status=Approved (Return Receipt); D3 menarik status=Approved,Replacement In Progress untuk PRO Tambahan Retur (selama sisa qty belum teralokasi ke PRO > 0). |
| **Tujuan & Perilaku Bisnis** | Menyediakan informasi retur lengkap multi-satuan (delivery_order_id, sales_order_id, do_received_at_snapshot, claim_notes, ir_evidence_id, qc_verification_notes, qty_return(_base), qty_received_defect(_base), qty_replaced(_base)) tanpa akses langsung tabel D1. Aturan pengajuan retur aktual (SalesReturnService): minimal pesanan item 1.000 PCS, batas kumulatif 20% per item SO (wajib exception_notes bila melebihi), dan tampilan durasi sejak received_at tanpa blokir 24 jam. |
| **Parameter / Request Payload** | Query Params (GET /api/v1/returns):<br>?status=Approved,Replacement%20In%20Progress&sales_order_id=&delivery_order_id=&customer_id=&return_number=<br>(Status valid: Pending QC \| Verified Defect \| Approved \| Replacement In Progress \| Completed \| Cancelled;<br>detail: GET /api/v1/returns/{id}) |
| **Respons Sukses** | 200 OK:<br>[{<br>"sales_return_id": 1, "return_number": "RET-202612-0001", "status": "Approved",<br>"delivery_order_id": 1, "do_number": "DO-202612-0001",<br>"sales_order_id": 1, "so_number": "SO-202612-0001",<br>"customer_id": 1, "customer_code": "CUST-001", "customer_name": "PT Maju Jaya",<br>"do_received_at_snapshot": "2026-12-05T10:00:00+07:00",<br>"items": [{<br>"sales_return_item_id": 1, "delivery_order_item_id": 1, "sales_order_item_id": 1,<br>"item_id": 1, "unit_id": 1, "unit_code": "PCS", "conversion_factor_snapshot": "1.0000",<br>"qty_return": "20.0000", "qty_return_base": "20.0000",<br>"qty_received_defect": "0.0000", "qty_received_defect_base": "0.0000",<br>"qty_replaced": "0.0000", "qty_replaced_base": "0.0000"<br>}]<br>}] |
| **Validasi & Kode Error** | 400 (VAL-400): filter status tidak valid. 404 (VAL-404): sales_return_id pada /{id} tidak ditemukan. Di D3 (ProService), sisa qty retur siap produksi dihitung terhadap pro_so_allocations dan divalidasi ulang saat PRO Tambahan dibuat. |
| **Relasi Tabel ERD (55 Tabel)** | Read: sales_returns, sales_return_items, delivery_orders, sales_orders, customers, items, units. |

**API-07 - PATCH /api/v1/returns/{id}/status** *(Revisi)*

| **API-07 \| PATCH /api/v1/returns/{id}/status** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D1\SalesReturnStateServiceInterface<br>Class: App\Modules\D1\Services\SalesReturnStateService::updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D1\Controllers\Api\SalesOrderApiController::updateReturnStatus(int $id) [filter: auth] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D1 \| Konsumen: D2, D4 \| Acuan: UC-17, UC-19, UC-23 / FR-D1-12, FR-D4-09<br>Pemicu: D4 Tahap 1 Verifikasi Retur (Pending QC -> Verified Defect / Cancelled), D2 Return Receipt (Approved -> Replacement In Progress), dan D2 Barang Keluar DO Pengganti (Replacement In Progress -> Completed). |
| **Tujuan & Perilaku Bisnis** | Menjaga transisi status retur tetap valid (Pending QC -> Verified Defect\|Cancelled; Verified Defect -> Approved\|Cancelled; Approved -> Replacement In Progress\|Completed\|Cancelled; Replacement In Progress -> Completed) dan mengakumulasi (bcadd) qty_received_defect(_base) serta qty_replaced(_base) secara atomik via FOR UPDATE. Jika Idempotency-Key yang sama pernah sukses pada entity sales_returns yang sama, layanan mengembalikan HTTP 200 dengan idempotent: true secara aman. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-ret-verify-1<br>{<br>"target_status": "Verified Defect",<br>"ir_evidence_id": 1,<br>"qc_verification_notes": "Terverifikasi defect segel & gas dari batch BTH-PRO-202612-000001",<br>"items_progress": []<br>}<br>// Return Receipt D2: target_status="Replacement In Progress" + items_progress: [{"sales_return_item_id":1,"qty_received_defect":"20.0000","qty_received_defect_base":"20.0000"}]<br>// DO Pengganti D2: target_status="Completed" + items_progress: [{"sales_return_item_id":1,"qty_replaced":"20.0000","qty_replaced_base":"20.0000"}] |
| **Respons Sukses** | 200 OK:<br>{<br>"sales_return_id": 1, "return_number": "RET-202612-0001",<br>"previous_status": "Pending QC", "status": "Verified Defect",<br>"updated_at": "2026-12-05T17:00:00+07:00", "idempotent": false<br>} |
| **Validasi & Kode Error** | 400/422 (VAL-400): retId &lt;= 0 atau target_status kosong. 404 (VAL-404): dokumen retur atau sales_return_item_id tidak ditemukan. 409 (VAL-054): status tujuan sama dengan status saat ini tanpa items_progress. 422 (VAL-053): transisi status tidak diizinkan oleh state machine. |
| **Relasi Tabel ERD (55 Tabel)** | Write: sales_returns, sales_return_items (FOR UPDATE). Write Log: master_log_activities. |

#### C.3.3 Domain D2: Warehouse & Inventory

**API-08 - GET /api/v1/inventory/warehouses** *(Baru / Sinkronisasi 33 Kontrak)*

| **API-08 \| GET /api/v1/inventory/warehouses** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\WarehouseQueryServiceInterface<br>Class: App\Modules\D2\Services\WarehouseQueryService::listWithLocations(array $filter = []): array<br>Controller: App\Modules\D2\Controllers\Api\InventoryQueryController::warehouses() [filter: warehouse_rbac:err=VAL-023,admin_master,warehouse,ppic_manager] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D2, D3 (PPIC Manager) \| Acuan: UC-04, UC-29 / FR-D2-01, FR-SYS-08\*<br>Pemicu: Pembacaan & ekspor Master Warehouse dan Location oleh Admin Master Data, Warehouse Staff, dan PPIC Manager. |
| **Tujuan & Perilaku Bisnis** | Menyediakan struktur Master Warehouse (WH-RM, WH-PROD, WH-FG, WH-DEFECT) beserta lokasi rak dan indikator has_active_stock (dasar aturan VAL-022 larangan nonaktifkan lokasi bersaldo). Akses tulis (CRUD) pada Master Warehouse & Location dibatasi khusus admin_master via WarehouseMasterApiController. |
| **Parameter / Request Payload** | Query Params:<br>?is_active=true&include_locations=true&warehouse_code=WH-RM |
| **Respons Sukses** | 200 OK:<br>[{<br>"warehouse_id": 1, "code": "WH-RM", "name": "Gudang Bahan Baku",<br>"is_active": true, "has_active_stock": true, "active_location_count": 2,<br>"locations": [{<br>"location_id": 1, "warehouse_id": 1, "code": "LOC-RM-A1",<br>"name": "Rak Bahan Baku A1", "is_active": true, "has_active_stock": true, "active_batch_count": 4<br>}]<br>}] |
| **Validasi & Kode Error** | 400 (VAL-002): format warehouse_code tidak valid (regex ^[A-Z0-9][A-Z0-9_-]\*$, maks. 20 karakter). 403 (VAL-023): peran di luar admin_master, warehouse, dan ppic_manager ditolak. |
| **Relasi Tabel ERD (55 Tabel)** | Read: warehouses, warehouse_locations, stock_balances. |

**API-09 - GET /api/v1/inventory/rm-availability** *(Revisi)*

| **API-09 \| GET /api/v1/inventory/rm-availability** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\InventoryAvailabilityServiceInterface<br>Class: App\Modules\D2\Services\InventoryAvailabilityService::checkRmStock(array $requiredItems): array<br>Controller: App\Modules\D2\Controllers\Api\InventoryQueryController::rmAvailability() [filter: warehouse_rbac:admin_master,warehouse,ppic_manager,production] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D3 \| Acuan: UC-12, UC-18 / FR-D2-05, FR-D2-08, FR-D3-05<br>Pemicu: Sebelum Production Staff merilis PRO / seluruh WO L1–L3 di awal (releaseAllForPro) dan saat mengecek sisa bahan WH-PROD. |
| **Tujuan & Perilaku Bisnis** | Menghitung saldo bahan fisik aktif (belum Expired) gabungan WH-PROD (prioritas FEFO, otomatis dikurangi wh_prod_committed_qty milik WO aktif lain agar tidak terjadi pemotongan ganda) ditambah saldo aktif WH-RM. Mendukung item bertipe RM maupun QC_CONSUMABLE (menolak JASA dan FG). Menghitung recommended_from_wh_prod, net_spbb_qty, shortage_qty, serta peringatan Near-Expiry (&lt;= 14 hari). Bila is_sufficient = false, D3 tetap merilis WO (Released) dan menerbitkan SPBB Awal berstatus Requested ke Gudang agar item kurang terlihat untuk restok. |
| **Parameter / Request Payload** | Query Params:<br>?items[0][item_id]=2&items[0][qty_required]=250.0000&items[1][item_id]=9&items[1][qty_required]=3.0000<br>(Atau bentuk tunggal: ?item_id=2&qty_required=250.0000; hanya item_type RM atau QC_CONSUMABLE) |
| **Respons Sukses** | 200 OK:<br>{<br>"is_sufficient": false, "has_near_expiry_warning": true,<br>"items": [{<br>"item_id": 2, "item_code": "RM-KTG-01", "item_name": "Kentang Dieng Segar", "unit_base": "KG",<br>"qty_required": "250.0000", "wh_prod_active_qty": "10.0000", "wh_prod_committed_qty": "8.0000",<br>"wh_rm_active_qty": "245.0000", "expired_qty_blocked": "0.0000",<br>"recommended_from_wh_prod": "2.0000", "net_spbb_qty": "248.0000", "shortage_qty": "3.0000",<br>"has_near_expiry_warning": true, "near_expiry_warnings": [...],<br>"wh_prod_batches": [{"batch_id": 1, "batch_number": "BTH-RM-202612-001", "expired_date": "2026-12-20", "age_status": "NEAR_EXPIRY", "qty_on_hand": "2.0000"}],<br>"wh_rm_batches": [...]<br>}]<br>} |
| **Validasi & Kode Error** | 422 (VAL-002): daftar items kosong atau qty_required &lt;= 0. 404 (VAL-077): item_id tidak ditemukan. 422 (VAL-077): item nonaktif atau item_type bukan RM/QC_CONSUMABLE (item JASA/FG ditolak). |
| **Relasi Tabel ERD (55 Tabel)** | Read: items, units, stock_balances, warehouses, batches, wo_bom_snapshots, work_orders. |

**API-10 - POST /api/v1/inventory/spbb-requests** *(Revisi)*

| **API-10 \| POST /api/v1/inventory/spbb-requests** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\SpbbRequestServiceInterface<br>Class: App\Modules\D2\Services\SpbbRequestService::createRequest(array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D2\Controllers\Api\SpbbApiController::createRequest() [filter: warehouse_rbac:admin_master,production,warehouse,qc_inspector] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D3 \| Acuan: UC-12, UC-13, UC-16 / FR-D2-06, FR-D3-06, VAL-067, VAL-068a<br>Pemicu: Saat Production Staff merilis seluruh WO L1–L3 di awal (spbb_type=AWAL untuk net_spbb_qty > 0) atau mengajukan SPBB Lanjutan sebagai pengecualian (spbb_type=LANJUTAN). |
| **Tujuan & Perilaku Bisnis** | Mencatat dokumen SPBB berstatus Requested pada spbb_documents (hanya mendukung spbb_type AWAL atau LANJUTAN; tanpa WO-QC) beserta item RM & QC_CONSUMABLE pada spbb_items. Untuk SPBB Lanjutan, backend menolak pengajuan selama cadangan item di snapshot masih tersisa (qty_reserve - qty_reserve_used > 0 untuk RM, atau (qty_required + qty_additional) - qty_consumed > 0 untuk QC_CONSUMABLE), mewajibkan parent_spbb_id berstatus Posted dan request_notes (alasan habis). Untuk QC_CONSUMABLE, SPBB Lanjutan juga diperbolehkan saat WO berstatus Completed & qc_status = PENDING. |
| **Parameter / Request Payload** | Header: Idempotency-Key: spbb-awal-wo-5<br>{<br>"spbb_type": "AWAL",<br>"pro_id": 2,<br>"wo_id": 5,<br>"parent_spbb_id": null,<br>"request_notes": "Kebutuhan netto setelah saldo WH-PROD",<br>"requested_by": 5,<br>"items": [<br>{ "item_id": 2, "qty_requested": "248.0000", "standard_cost_snapshot": "16000.00" },<br>{ "item_id": 9, "qty_requested": "3.0000", "standard_cost_snapshot": "800.00" }<br>]<br>} |
| **Respons Sukses** | 201 Created:<br>{<br>"spbb_id": 4,<br>"spbb_number": "SPBB-202612-0004",<br>"spbb_type": "AWAL",<br>"status": "Requested"<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): Idempotency-Key kosong/>80 karakter. 409 (VAL-082): duplikasi Idempotency-Key atau SPBB AWAL untuk wo_id sudah ada (partial unique index uq_spbb_awal_per_wo). 422 (VAL-081): SPBB AWAL pada WO bukan Released. 422 (VAL-067): SPBB LANJUTAN pada status WO tidak valid. 422 (VAL-083): parent_spbb_id kosong/bukan AWAL Posted milik pro_id & wo_id sama. 422 (VAL-068a): request_notes kosong pada LANJUTAN. 422 (VAL-077): item bukan RM/QC_CONSUMABLE. 422 (VAL-002): cadangan masih tersedia atau item tidak ada di wo_bom_snapshots. |
| **Relasi Tabel ERD (55 Tabel)** | Write: spbb_documents (status=Requested), spbb_items, document_sequences (via API-03), master_log_activities. Read: work_orders (via API-21), wo_bom_snapshots, items. |

**API-11 - GET /api/v1/inventory/spbb-documents (alias /spbb)** *(Baru / Sinkronisasi 33 Kontrak)*

| **API-11 \| GET /api/v1/inventory/spbb-documents (alias /spbb)** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\SpbbQueryServiceInterface<br>Class: App\Modules\D2\Services\SpbbQueryService::listByWorkOrder(array $filter = []): array<br>Controller: App\Modules\D2\Controllers\Api\InventoryQueryController::spbbList() [filter: warehouse_rbac:admin_master,warehouse,ppic_manager,production,qc_inspector] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D3, D4 \| Acuan: UC-12, UC-13, UC-14, UC-16 / FR-D2-06, FR-D3-06, BR-17<br>Pemicu: Validasi kesiapan SPBB Awal Posted sebelum eksekusi WO (VAL-061), pemilihan parent_spbb_id pada Request SPBB Lanjutan, serta validasi PRO Result. |
| **Tujuan & Perilaku Bisnis** | Mengembalikan daftar dokumen SPBB (AWAL \| LANJUTAN) beserta status aktual (Requested \| Posted), parent_spbb_id, request_notes, posted_at, dan rincian spbb_items (item_id, batch_id, source_location_id, dest_location_id, qty_requested, qty_issued). Kolom standard_cost_snapshot sengaja dikecualikan agar peran non-finansial (Production, Warehouse, QC) tidak melihat harga bahan. |
| **Parameter / Request Payload** | Query Params:<br>?pro_id=1&wo_id=1&spbb_type=AWAL&status=Posted<br>(spbb_type: AWAL \| LANJUTAN; status: Requested \| Posted) |
| **Respons Sukses** | 200 OK:<br>[{<br>"spbb_id": 1, "spbb_number": "SPBB-202612-0001", "spbb_type": "AWAL",<br>"pro_id": 1, "wo_id": 1, "parent_spbb_id": null, "status": "Posted",<br>"request_notes": null, "posted_at": "2026-12-02T08:30:00+07:00",<br>"items": [{<br>"item_id": 2, "batch_id": 1, "source_location_id": 1,<br>"dest_location_id": 3, "qty_requested": "250.0000", "qty_issued": "250.0000"<br>}]<br>}] |
| **Validasi & Kode Error** | 400 (VAL-002): nilai spbb_type bukan AWAL/LANJUTAN atau status bukan Requested/Posted. 403 (VAL-003): peran tidak diizinkan. |
| **Relasi Tabel ERD (55 Tabel)** | Read: spbb_documents, spbb_items. |

**API-12 - POST /api/v1/inventory/wh-prod/consume** *(Revisi — 3 Mode: PROD_CONSUME Neto, RM_DELTA, & QC_CONSUME)*

| **API-12 \| POST /api/v1/inventory/wh-prod/consume** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\WhProdConsumptionServiceInterface<br>Class: App\Modules\D2\Services\WhProdConsumptionService::consumeNet(array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D2\Controllers\Api\SpbbApiController::consumeWhProd() [filter: warehouse_rbac:admin_master,production,warehouse] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D3 (dan D4 melalui Service Contract D3 API-22) \| Acuan: UC-12, UC-32 / FR-D3-07, FR-D2-03, FR-D2-05, FR-D4-15\*<br>Pemicu: Dipanggil dalam 1 DB Transaction saat WO selesai/lulus QC (mode default atau RM_DELTA -> mutasi PROD_CONSUME) dan saat QC Inspector mencatat pemakaian nyata Perlengkapan QC pada inspeksi lini WO (mode QC_INSPECTION -> mutasi QC_CONSUME). |
| **Tujuan & Perilaku Bisnis** | Mengurangi saldo stock_balances pada WH-PROD (row-locked SELECT ... FOR UPDATE, prioritas FEFO, blokir batch Expired) dan menulis mutasi OUT ke stock_ledger sesuai 3 mode consumption_type: (1) Default (kosong): konsumsi neto RM (PROD_CONSUME) setelah WO Completed & LULUS QC; (2) RM_DELTA: pemotongan delta RM (qty_consumed - qty_consumed_posted) saat WO Completed (termasuk siklus Rework) lalu memperbarui wo_bom_snapshots.qty_consumed_posted; (3) QC_INSPECTION: pemotongan nyata item QC_CONSUMABLE (QC_CONSUME) per inspeksi QCI dengan validasi actor_role_code = qc_inspector dan WO Completed & PENDING. Sisa layak pakai tetap mengendap berbatch asli di WH-PROD. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-prod-consume-wo-1<br>// Mode 1 (Default PROD_CONSUME):<br>{<br>"pro_id": 1, "work_order_id": 1, "wo_number": "WO-202612-0001-L1", "consumed_by": 5,<br>"items": [{ "item_id": 2, "qty_from_wh_prod": "0.0000", "qty_spbb_issued": "255.0000", "qty_leftover": "2.0000", "qty_consumed": "253.0000" }]<br>}<br>// Mode 2 (RM_DELTA): { "consumption_type": "RM_DELTA", "work_order_id": 1, "wo_number": "WO-202612-0001-L1" }<br>// Mode 3 (QC_INSPECTION -> QC_CONSUME):<br>{<br>"consumption_type": "QC_INSPECTION", "work_order_id": 1, "wo_number": "WO-202612-0001-L1",<br>"wo_qc_inspection_id": 1, "inspection_number": "QCI-202612-0001", "batch_number": "BTH-PRO-202612-000001",<br>"consumed_by": 7, "actor_role_code": "qc_inspector",<br>"items": [{ "item_id": 9, "qty_used": "2.0000" }]<br>} |
| **Respons Sukses** | 200 OK:<br>{<br>"wo_number": "WO-202612-0001-L1",<br>"consumed_batches": [{<br>"item_id": 2, "batch_id": 1, "batch_number": "BTH-RM-202612-001",<br>"qty_consumed": "253.0000", "remaining_wh_prod_qty": "2.0000", "expired_date": "2026-12-20"<br>}]<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): Idempotency-Key kosong/>80 karakter. 403 (VAL-003): mode QC_INSPECTION bukan oleh qc_inspector. 409 (VAL-086): double-consume / Idempotency-Key duplikat. 422 (VAL-061): status WO belum memenuhi syarat mode (Completed+LULUS untuk default, Completed+PENDING untuk QC_INSPECTION). 422 (VAL-063b): saldo aktif WH-PROD tidak mencukupi atau hanya tersisa batch Expired. 422 (VAL-077): item pada QC_INSPECTION bukan QC_CONSUMABLE. Catatan audit: route HTTP memakai filter admin_master,production,warehouse, sehingga mode QC_INSPECTION dipanggil internal melalui Service Contract dari D3/D4. |
| **Relasi Tabel ERD (55 Tabel)** | Write: stock_balances (FOR UPDATE), stock_ledger (PROD_CONSUME / QC_CONSUME), wo_bom_snapshots (qty_consumed_posted pada RM_DELTA), master_log_activities. Read: work_orders, wo_qc_inspections, batches, warehouses, items. |

**API-13 - POST /api/v1/inventory/qc-receipt** *(Revisi)*

| **API-13 \| POST /api/v1/inventory/qc-receipt** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\IrReceiptQueueServiceInterface<br>Class: App\Modules\D2\Services\IrReceiptQueueService::enqueueOrPost(array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D2\Controllers\Api\ReceiptApiController::qcReceipt() [filter: warehouse_rbac:admin_master,qc_inspector,warehouse] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D4 \| Acuan: UC-17, UC-21, UC-22 / FR-D2-09, FR-D2-10, FR-D4-02, FR-D4-04<br>Pemicu: Saat QC Inspector menerbitkan IR akhir (hold_resolution_id = null) atau menyelesaikan karantina Hold (hold_resolution_id terisi). |
| **Tujuan & Perilaku Bisnis** | Memvalidasi pembagian kuantitas hasil inspeksi akhir (Accepted, Hold, Rejected) dan mendaftarkan antrean penerimaan Gudang (receipt_queue_status = READY_FOR_WAREHOUSE) melalui pencatatan audit ENQUEUE_QC_RECEIPT tanpa langsung memutasi stok. Posting fisik ke WH-FG (terkunci per sales_order_id sesuai priority_order FIFO SO, serta sales_order_id = NULL untuk kelebihan hasil bebas / unallocated_excess) dan WH-DEFECT (sub-batch -RJ, batch_kind = REJECT) dijalankan oleh Gudang melalui IrReceiptPostingService::postIrReceipt() (POST /api/v1/inventory/ir-receipts/{id}/post). Barang Hold tidak pernah diposting ke stok gudang. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-ir-1-initial<br>{<br>"inspection_report_id": 1,<br>"ir_number": "IR-202612-0001",<br>"hold_resolution_id": null,<br>"resolution_type": null,<br>"qty_accepted": "910.0000",<br>"qty_hold": "50.0000",<br>"qty_rejected": "40.0000",<br>"hold_notes": "50 pcs tekanan gas kurang kencang, perlu uji ulang"<br>} |
| **Respons Sukses** | 201 Created:<br>{<br>"receipt_queue_status": "READY_FOR_WAREHOUSE",<br>"inspection_report_id": 1,<br>"hold_resolution_id": null,<br>"postable_accepted": "910.0000",<br>"postable_rejected": "40.0000",<br>"quarantined_hold": "50.0000"<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): Idempotency-Key kosong. 404 (VAL-004): inspection_report_id tidak ditemukan. 409 (VAL-086): duplikasi Idempotency-Key atau IR/hold_resolution_id sudah pernah diposting di ir_receipts. 422 (VAL-102): nilai qty negatif/bukan angka. 422 (VAL-102b): qty_hold > 0 tanpa hold_notes. 422 (VAL-002): ketidakcocokan kuantitas terhadap inspection_reports atau resolution_type bukan RELEASE_ACCEPTED/CONFIRM_REJECTED. |
| **Relasi Tabel ERD (55 Tabel)** | Read: inspection_reports, ir_receipts. Write: master_log_activities (ENQUEUE_QC_RECEIPT). (Saat posting fisik oleh Gudang: ir_receipts, ir_receipt_items [sales_order_id nullable untuk kelebihan bebas], batches [BTH-PRO / -RJ], stock_balances, stock_ledger IR_RECEIPT). |

**API-14 - PATCH /api/v1/inventory/batches/{id}/reject-disposition** *(Revisi)*

| **API-14 \| PATCH /api/v1/inventory/batches/{id}/reject-disposition** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\BatchDispositionServiceInterface<br>Class: App\Modules\D2\Services\BatchDispositionService::markSellableReject(int $batchId, array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D2\Controllers\Api\ReceiptApiController::rejectDisposition(int $batchId) [filter: warehouse_rbac:admin_master,qc_inspector,warehouse] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D4 \| Acuan: UC-22, UC-23 / FR-D4-05, FR-D4-10, BR-S06<br>Pemicu: Dipanggil dalam 1 DB Transaction saat QC Inspector menyimpan reject_dispositions dari IR Produksi (UC-22) maupun IR Retur (UC-23). |
| **Tujuan & Perilaku Bisnis** | Mengubah status batches.reject_disposition dari NONE menjadi SIAP_JUAL_REJECT (dengan row lock FOR UPDATE) setelah memverifikasi bahwa batch tersebut memiliki saldo positif di WH-DEFECT. Tanpa disposisi ini, saldo WH-DEFECT berstatus NONE dan tidak dapat dijual pada SO-REJ maupun DO-REJ. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-disp-batch-5<br>{<br>"reject_disposition_id": 1,<br>"source_type": "IR_PRODUKSI",<br>"disposition_type": "DIJUAL_KEMBALI",<br>"disposition_notes": "Grade B / Pakan Ternak",<br>"decided_by": 7<br>} |
| **Respons Sukses** | 200 OK:<br>{<br>"batch_id": 5,<br>"batch_number": "BTH-PRO-202612-000001-RJ",<br>"item_id": 1,<br>"reject_disposition": "SIAP_JUAL_REJECT",<br>"updated_at": "2026-12-03T14:00:00+07:00"<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): Idempotency-Key kosong. 404 (VAL-004): batch tidak ditemukan. 409 (VAL-104): batch sudah berstatus SIAP_JUAL_REJECT. 409 (VAL-086): duplikasi Idempotency-Key. 422 (VAL-104): disposition_type bukan DIJUAL_KEMBALI atau batch tidak memiliki saldo positif di WH-DEFECT. |
| **Relasi Tabel ERD (55 Tabel)** | Write: batches (reject_disposition, FOR UPDATE), master_log_activities (DISPOSE_BATCH_SIAP_JUAL_REJECT). Read: stock_balances, warehouses. |

**API-15 - GET /api/v1/inventory/balances** *(Revisi)*

| **API-15 \| GET /api/v1/inventory/balances** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\StockBalanceQueryServiceInterface<br>Class: App\Modules\D2\Services\StockBalanceQueryService::getAvailableBalances(array $filter = []): array<br>Controller: App\Modules\D2\Controllers\Api\InventoryQueryController::balances() [filter: warehouse_rbac (9 peran)] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D1, D3, D4 \| Acuan: UC-07, UC-18, UC-22, UC-24 / FR-D1-08, FR-D2-04, FR-D4-05..07<br>Pemicu: Validasi stok SO-REJ (D1), validasi & tampilan stok tersedia DO Reguler/Pengganti/DO-REJ (D4), pemilihan batch WH-DEFECT (D4), serta monitoring umur stok sisa WH-PROD (D3). |
| **Tujuan & Perilaku Bisnis** | Menjadi acuan tunggal saldo real-time berpaginasi dari tabel stock_balances (selalu mengecualikan item_type = JASA dan terurut FEFO berdasarkan expired_date ASC). Mendukung penyaringan berdasarkan warehouse_code, sales_order_id (kunci WH-FG per SO), reject_disposition (SIAP_JUAL_REJECT / NONE), age_status (AKTIF / NEAR_EXPIRY / EXPIRED), dan exclude_expired. |
| **Parameter / Request Payload** | Query Params:<br>?warehouse_code=WH-FG&item_id=1&sales_order_id=1&page=1&per_page=25<br>atau ?warehouse_code=WH-DEFECT&item_id=1&reject_disposition=SIAP_JUAL_REJECT<br>atau ?warehouse_code=WH-PROD&include_expiry_status=true&exclude_expired=true |
| **Respons Sukses** | 200 OK:<br>{<br>"warehouse_code": "WH-FG", "item_id": 1, "unit_base": "PCS", "sales_order_id": 1,<br>"total_qty_on_hand": "960.0000",<br>"details": [{<br>"balance_id": 12, "item_id": 1, "item_code": "FG-KTG-ORI", "item_type": "FG", "unit_code": "PCS",<br>"warehouse_code": "WH-FG", "location_code": "LOC-FG-A1",<br>"batch_id": 4, "batch_number": "BTH-PRO-202612-000001", "source_type": "IR_RECEIPT",<br>"reject_disposition": "NONE", "sales_order_id": 1, "so_number": "SO-202612-0001",<br>"expired_date": "2027-06-03", "age_status": "AKTIF",<br>"qty_in": "960.0000", "qty_out": "0.0000", "qty_on_hand": "960.0000"<br>}]<br>}<br>// meta.pagination: { "page": 1, "per_page": 25, "total": 1, "total_pages": 1 } |
| **Validasi & Kode Error** | 400 (VAL-002): warehouse_code bukan WH-RM\|WH-PROD\|WH-FG\|WH-DEFECT, atau reject_disposition/age_status tidak valid. Konsumen D1/D4 memakai total_qty_on_hand untuk menegakkan VAL-041/VAL-109/VAL-110. |
| **Relasi Tabel ERD (55 Tabel)** | Read: stock_balances, items, units, warehouses, warehouse_locations, batches, sales_orders, stock_ledger. |

**API-16 - GET /api/v1/inventory/stock-ledger** *(Baru / Sinkronisasi 33 Kontrak)*

| **API-16 \| GET /api/v1/inventory/stock-ledger** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\StockLedgerQueryServiceInterface<br>Class: App\Modules\D2\Services\StockLedgerQueryService::getStockCard(array $filter = []): array<br>Controller: App\Modules\D2\Controllers\Api\InventoryQueryController::stockLedger() [filter: warehouse_rbac:err=VAL-092,warehouse,ppic_manager,production] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D3 (PPIC Manager, Production Staff), D2 (Warehouse Staff) \| Acuan: UC-18, UC-29 / FR-D2-03, FR-D2-04, FR-D2-14\*<br>Pemicu: Pembukaan Kartu Stok & ekspor Excel (.xlsx)/PDF Kartu Stok. |
| **Tujuan & Perilaku Bisnis** | Menampilkan riwayat mutasi stok append-only (RECEIVING_RM, SPBB_OUT_RM, SPBB_IN_PROD, PROD_CONSUME, QC_CONSUME, IR_RECEIPT, RETURN_RECEIPT, DO_OUT) beserta saldo berjalan (running_balance via window function SUM(qty_change) OVER) dan klasifikasi umur batch. |
| **Parameter / Request Payload** | Query Params:<br>?item_id=2&warehouse_code=WH-PROD&start_date=2026-12-01&end_date=2026-12-31<br>&movement_type=&reference_type=&age_status=NEAR_EXPIRY&page=1&per_page=25 |
| **Respons Sukses** | 200 OK:<br>{<br>"item_id": 2, "unit_base": "KG",<br>"movements": [{<br>"ledger_id": 6, "movement_type": "OUT", "warehouse_code": "WH-PROD", "location_code": "LOC-PROD-A1",<br>"batch_number": "BTH-RM-202612-001", "expired_date": "2026-12-20", "age_status": "NEAR_EXPIRY",<br>"qty_in": "0.0000", "qty_out": "253.0000", "qty_change": "-253.0000", "running_balance": "2.0000",<br>"reference_type": "PROD_CONSUME", "reference_id": 1, "reference_number": "WO-202612-0001-L1",<br>"created_at": "2026-12-02T12:00:00+07:00"<br>}]<br>} |
| **Validasi & Kode Error** | 400 (VAL-091): format tanggal salah. 422 (VAL-091): start_date > end_date. 400 (VAL-002): warehouse_code/age_status tidak valid. 403 (VAL-092): hanya warehouse, ppic_manager, dan production yang diizinkan. |
| **Relasi Tabel ERD (55 Tabel)** | Read: stock_ledger, items, units, warehouses, warehouse_locations, batches, sales_orders. |

**API-17 - GET /api/v1/inventory/return-receipts** *(Revisi)*

| **API-17 \| GET /api/v1/inventory/return-receipts** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\ReturnReceiptQueryServiceInterface<br>Class: App\Modules\D2\Services\ReturnReceiptQueryService::listPosted(array $filter = []): array<br>Controller: App\Modules\D2\Controllers\Api\InventoryQueryController::returnReceipts() [filter: warehouse_rbac:admin_master,warehouse,qc_inspector,manager_sales,sales] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D4 (serta baca D1/D2) \| Acuan: UC-23 / FR-D4-10, VAL-108<br>Pemicu: Saat QC Inspector membuka antrean pembuatan IR Retur (IRR-YYYYMM-XXXX) pada UC-23. |
| **Tujuan & Perilaku Bisnis** | Mengembalikan daftar dokumen Return Receipt (RR-YYYYMM-XXXX) yang sudah diposting ke WH-DEFECT lengkap dengan batch retur baru (BTH-RET-YYYYMM-XXX, source_type = RETURN_RECEIPT), source_batch_id asal DO, expired_date, dan flag is_inspected untuk memastikan IR Retur hanya dibuat setelah barang retur benar-benar diterima fisik di gudang. |
| **Parameter / Request Payload** | Query Params:<br>?sales_return_id=1&uninspected_only=true&start_date=&end_date=&limit=50 |
| **Respons Sukses** | 200 OK:<br>[{<br>"return_receipt_id": 1, "rr_number": "RR-202612-0001", "sales_return_id": 1,<br>"receipt_date": "2026-12-06", "warehouse_code": "WH-DEFECT", "is_inspected": false,<br>"items": [{<br>"return_receipt_item_id": 1, "sales_return_item_id": 1, "item_id": 1,<br>"location_code": "LOC-DEF-A1", "source_batch_id": 4,<br>"batch_id": 6, "batch_number": "BTH-RET-202612-001",<br>"qty_received": "20.0000", "expired_date": "2027-06-03"<br>}]<br>}] |
| **Validasi & Kode Error** | 400/422 (VAL-091): format tanggal salah atau start_date > end_date. Di D4 (ReturnInspectionService), bila belum ada Return Receipt untuk sales_return_id terkait, pembuatan IRR ditolak dengan 422 VAL-108. |
| **Relasi Tabel ERD (55 Tabel)** | Read: return_receipts, return_receipt_items, warehouses, warehouse_locations, return_inspections, batches, items, units. |

**API-18 - GET /api/v1/inventory/do-dispatch-allocations** *(Revisi)*

| **API-18 \| GET /api/v1/inventory/do-dispatch-allocations** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D2\DispatchTraceServiceInterface<br>Class: App\Modules\D2\Services\DispatchTraceService::getByDeliveryOrder(int $deliveryOrderId): array<br>Controller: App\Modules\D2\Controllers\Api\InventoryQueryController::dispatchAllocations() [filter: warehouse_rbac:admin_master,warehouse,qc_inspector,logistics,sales,manager_sales] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D2 \| Konsumen: D1, D4 \| Acuan: UC-17, UC-23 / FR-D2-12, FR-D4-09<br>Pemicu: Saat QC Inspector memverifikasi klaim retur terhadap IR historis (UC-23 Tahap 1) dan saat Gudang menelusuri source_batch_id untuk Return Receipt. |
| **Tujuan & Perilaku Bisnis** | Menghubungkan delivery_order_id dengan seluruh alokasi batch dan lokasi rak pada do_dispatch_allocations (mendukung split batch) hingga ke origin_inspection_report_id (ditelusuri langsung via ir_receipt_items atau tidak langsung via return_receipt_items.source_batch_id) agar QC dapat memverifikasi klaim retur tanpa unggahan foto/video. |
| **Parameter / Request Payload** | Query Params:<br>?delivery_order_id=1 |
| **Respons Sukses** | 200 OK:<br>[{<br>"allocation_id": 1, "delivery_order_id": 1, "delivery_order_item_id": 1,<br>"item_id": 1, "item_code": "FG-KTG-ORI", "unit_code": "PCS",<br>"batch_id": 4, "batch_number": "BTH-PRO-202612-000001",<br>"warehouse_code": "WH-FG", "location_code": "LOC-FG-A1",<br>"sales_order_id": 1, "expired_date": "2027-06-03",<br>"qty_picked": "960.0000", "origin_inspection_report_id": 1,<br>"dispatched_by": 6, "dispatched_at": "2026-12-04T09:00:00+07:00"<br>}] |
| **Validasi & Kode Error** | 400 (VAL-002): delivery_order_id &lt;= 0. 404 (VAL-004): DO belum pernah diposting keluar oleh Gudang (belum ada catatan picking di do_dispatch_allocations). |
| **Relasi Tabel ERD (55 Tabel)** | Read: do_dispatch_allocations, items, units, batches, warehouses, warehouse_locations, ir_receipt_items, ir_receipts, return_receipt_items. |

#### C.3.4 Domain D3: Production

**API-19 - GET /api/v1/production/hpp-estimate** *(Revisi)*

| **API-19 \| GET /api/v1/production/hpp-estimate** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\HppEstimateServiceInterface<br>Class: App\Modules\D3\Services\HppEstimateService::getLatestUnitHpp(int $itemFgId): array (delegasi ke PpicMasterService::getLatestUnitHpp)<br>Controller: App\Modules\D3\Controllers\Api\ProductionContractController::hppEstimate() [filter: auth:any,d1.so.create,d1.so.approve,d3.ppic.manage] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D1 (serta PPIC) \| Acuan: UC-06, UC-07, UC-08 / FR-D1-05, FR-D1-07, FR-D3-11<br>Pemicu: Saat Sales membuat/mengubah SO Reguler dan saat Manager Sales/Direksi merekalkulasi & menyetujui SO. |
| **Tujuan & Perilaku Bisnis** | Menghitung Estimasi HPP Terbaru real-time per 1 PCS dari Master BOM berstatus ACTIVE (default; tanpa menunggu QC, diaktifkan PPIC lewat aksi Jadikan Default) dikali item_standard_costs aktif (RM + JASA utilitas listrik KWH, air M3, gas BAR; tanpa tenaga kerja; bom_levels.overhead_utility_rate selalu 0.00). Mengembalikan plafon HPP per unit (estimated_hpp_per_unit = resep + cadangan + JASA) dan HPP resep murni (estimated_hpp_recipe_per_unit) secara terpisah, serta total estimasi QC_CONSUMABLE (per pemeriksaan/batch, tidak dikali qty target) pada field estimated_qc_consumable_\* dan estimated_hpp_total_including_qc_consumables. |
| **Parameter / Request Payload** | Query Params:<br>?item_fg_id=1 |
| **Respons Sukses** | 200 OK:<br>{<br>"item_fg_id": 1, "item_code": "FG-KTG-ORI", "item_name": "Keripik Kentang Original 100g",<br>"bom_id": 2, "bom_header_id": 2, "bom_version": 2, "bom_status": "ACTIVE", "is_active": true,<br>"net_weight_grams": "100.00", "unit_base": "PCS",<br>"hpp_material_recipe_unit": "7000.00", "hpp_material_reserve_unit": "600.00",<br>"hpp_material_unit": "7600.00", "hpp_overhead_jasa_unit": "1000.00",<br>"estimated_hpp_recipe_per_unit": "8000.00", "estimated_hpp_per_unit": "8600.00",<br>"estimated_qc_consumable_standard_total": "2950.00", "estimated_qc_consumable_reserve_total": "2950.00",<br>"estimated_qc_consumable_total": "5900.00", "estimated_hpp_total_including_qc_consumables": "14500.00",<br>"calculated_at": "2026-12-28T10:15:00+07:00", "requirements": [...]<br>} |
| **Validasi & Kode Error** | 422 (VAL-002): item_fg_id kosong/&lt;=0. 404 (VAL-056): FG belum memiliki Master BOM ACTIVE (masih BELUM_DEFAULT atau INACTIVE). 422 (VAL-032b): ada komponen RM/JASA/QC_CONSUMABLE yang belum memiliki harga standar aktif. 403 (VAL-003): Production Staff tidak memiliki permission untuk endpoint HPP ini. |
| **Relasi Tabel ERD (55 Tabel)** | Read: bom_headers, bom_levels, bom_items, item_standard_costs, items, units, production_orders. |

**API-20 - GET /api/v1/production/hpp-summary** *(Revisi)*

| **API-20 \| GET /api/v1/production/hpp-summary** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\HppReportServiceInterface<br>Class: App\Modules\D3\Services\HppReportService::getPeriodSummary(string $startDate, string $endDate, ?int $itemFgId = null): array<br>Controller: App\Modules\D3\Controllers\Api\ProController::hppSummary() [filter: auth:any,d3.ppic.manage,d1.so.approve,d1.report.laba_rugi] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D1 (Manager Sales, Manajemen/Pimpinan) & PPIC \| Acuan: UC-26, UC-27, UC-29 / FR-D1-13, FR-D1-15\*, FR-D3-08, FR-D3-11, FR-D3-15<br>Pemicu: Pembukaan & ekspor Excel (.xlsx)/PDF Laporan Laba Rugi (D1) dan Laporan Produksi & HPP (D3). |
| **Tujuan & Perilaku Bisnis** | Mengembalikan rekapitulasi HPP bersih historis yang telah terkunci pada wo_bom_snapshots & pro_results sehingga perubahan Master BOM/tarif di masa depan tidak menggeser angka historis. Memisahkan komponen total_hpp_recipe, total_hpp_reserve_used, total_hpp_material, total_hpp_overhead_jasa (berbasis meteran aktual KWH/M3/BAR), total_hpp_spbb_lanjutan, total_hpp_qc (qty terpakai nyata QC_CONSUMABLE dikali snapshot harga), dan total_hpp_leftover_deduction (pengurang sisa layak pakai di WH-PROD), serta breakdown per PRO termasuk PRO Tambahan Retur. |
| **Parameter / Request Payload** | Query Params:<br>?start_date=2026-12-01&end_date=2026-12-31&item_fg_id=<br>(start_date default tanggal 1 bulan berjalan WIB; end_date default hari ini WIB) |
| **Respons Sukses** | 200 OK:<br>{<br>"period": { "start": "2026-12-01", "end": "2026-12-31" },<br>"total_qty_recipe": "2327.2727", "total_qty_reserve": "232.7273", "total_qty_reserve_used": "45.0000",<br>"total_qty_required": "2560.0000", "total_qty_consumed_qc": "14.0000", "total_hpp_qc": "9800.00",<br>"total_hpp_recipe": "5610000.00", "total_hpp_reserve_used": "510000.00", "total_hpp_material": "6120000.00",<br>"total_hpp_overhead_jasa": "1020000.00", "total_hpp_spbb_lanjutan": "80000.00",<br>"total_hpp_leftover_deduction": "32000.00", "total_hpp_net": "7188000.00",<br>"breakdown_by_pro": [{"pro_id": 1, "pro_number": "PRO-202612-0001", "pro_type": "TUNGGAL", "total_hpp": "7048000.00"}],<br>"summary": { "total_pro": 2, "total_hpp": "7188000.00", "total_output": "1020.0000", "avg_hpp_per_unit": "7047.06" },<br>"rows": [...], "row_limit": 1000, "truncated": false<br>} |
| **Validasi & Kode Error** | 422 (VAL-002): format tanggal atau item_fg_id tidak valid. 422 (VAL-116): start_date > end_date. 403 (VAL-003): Sales Staff & Production Staff dilarang mengakses endpoint Rekap HPP/Laba Rugi. |
| **Relasi Tabel ERD (55 Tabel)** | Read: production_orders, pro_results, work_orders, wo_bom_snapshots, items. |

**API-21 - GET /api/v1/production/work-orders** *(Revisi)*

| **API-21 \| GET /api/v1/production/work-orders** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\WorkOrderQueryServiceInterface<br>Class: App\Modules\D3\Services\WorkOrderQueryService::listByFilter(array $filter = []): array & getById(int $woId): array<br>Controller: App\Modules\D3\Controllers\Api\ProductionContractController::workOrders() [filter: auth:any,d2.inventory.post,d4.qc.inspect,d3.ppic.manage,d3.production.manage] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D2, D4 (serta D3) \| Acuan: UC-16, UC-20, UC-32 / FR-D2-06, FR-D3-04, FR-D4-12\*, FR-D4-15\*<br>Pemicu: D2 menarik WO Released untuk SPBB; D4 menarik WO Completed (qc_status=PENDING / TIDAK_LULUS) untuk antrean inspeksi QC lini L1–L3. |
| **Tujuan & Perilaku Bisnis** | Endpoint baca terpadu untuk Work Order (hanya wo_type L1, L2, L3 — tanpa WO-QC). Mengembalikan batch_number induk (BTH-PRO-YYYYMM-XXXXXX), output_uom (KG untuk L1/L2, PCS untuk L3), output_item_name, qty_target, qty_output, variance_qty, variance_reason, rm_bom_snapshots (RM saja beserta qty_recipe, qty_reserve, qty_reserve_used, qty_reserve_remaining, qty_required, qty_from_wh_prod, net_spbb_qty), serta qc_consumables (QC_CONSUMABLE). Seluruh field harga/biaya/HPP dihapus di lapisan service dan FinancialVisibility::sanitize(). |
| **Parameter / Request Payload** | Query Params:<br>- D2 SPBB: ?status=Released<br>- D4 Antrean QC Awal: ?status=Completed&qc_status=PENDING<br>- D4 Antrean QC + Ulang: ?status=Completed&qc_status=PENDING,TIDAK_LULUS<br>Filter opsional: &wo_type=L1,L2,L3&pro_id=1&limit=100 (maks. 500) |
| **Respons Sukses** | 200 OK:<br>[{<br>"work_order_id": 1, "pro_id": 1, "pro_number": "PRO-202612-0001", "batch_number": "BTH-PRO-202612-000001",<br>"wo_number": "WO-202612-0001-L1", "wo_type": "L1", "level_name": "Penggorengan",<br>"status": "Completed", "qc_status": "PENDING", "inspection_ready": true,<br>"net_weight_grams": "100.00", "output_uom": "KG", "output_item_name": "WIP-L1 Keripik Kentang Tawar",<br>"qty_target": "100.0000", "qty_output": "99.5000", "variance_qty": "-0.5000", "variance_reason": "Susut goreng",<br>"rm_bom_snapshots": [{"item_id": 2, "qty_recipe": "227.2727", "qty_reserve": "22.7273", "qty_reserve_used": "0.0000", "qty_reserve_remaining": "22.7273", "qty_required": "250.0000", "qty_from_wh_prod": "0.0000", "net_spbb_qty": "250.0000"}],<br>"qc_consumables": [{"wo_bom_snapshot_id": 21, "item_id": 9, "qty_recipe": "2.0000", "qty_reserve": "1.0000", "qty_required": "3.0000", "qty_additional": "0.0000", "qty_consumed": "0.0000", "qty_leftover": "3.0000"}]<br>}] |
| **Validasi & Kode Error** | 400 (VAL-002): nilai filter status (Draft\|Pending Material\|Released\|In Progress\|Rework\|Completed), wo_type (L1\|L2\|L3), qc_status (PENDING\|LULUS\|TIDAK_LULUS), atau pro_id tidak valid. 404 (VAL-004): pada getById() bila WO tidak ditemukan. |
| **Relasi Tabel ERD (55 Tabel)** | Read: work_orders, production_orders, items, wo_bom_snapshots (+ units pada getById). |

**API-22 - PATCH /api/v1/production/work-orders/{id}/qc-status** *(Revisi — Gatekeeper QC L1–L3 & Pemakaian QC_CONSUMABLE)*

| **API-22 \| PATCH /api/v1/production/work-orders/{id}/qc-status** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\WorkOrderQcGateServiceInterface<br>Class: App\Modules\D3\Services\WorkOrderQcGateService::updateQcStatus(int $woId, array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D3\Controllers\Api\ProductionContractController::updateQcStatus(int $id) [filter: auth:d4.qc.inspect] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D4 (QC Inspector) \| Acuan: UC-12, UC-14, UC-32 / FR-D3-06, FR-D4-15\*<br>Pemicu: Dipanggil secara atomik dalam 1 DB Transaction oleh D4 (QcLineInspectionService::postInspection) setiap kali QC Inspector memposting inspeksi lini WO (L1, L2, atau L3). |
| **Tujuan & Perilaku Bisnis** | Memperbarui work_orders.qc_status (LULUS / TIDAK_LULUS) untuk mengunci atau membuka tahap berikutnya (L1 -> QC L1 -> L2 -> QC L2 -> L3 -> QC L3 -> PRO Result). Jika WO memiliki snapshot QC_CONSUMABLE, payload wajib memuat qc_consumables (qty_used nyata per item, termasuk 0) yang disimpan ke wo_qc_consumable_usages dan memotong WH-PROD secara FEFO melalui API-12 (consumption_type=QC_INSPECTION -> QC_CONSUME). Pada L3, sample_weight_min_g di bawah net_weight_grams FG (default 100g) tetap dicatat dan tidak mengubah hasil QC pilihan QC Inspector. Bila TIDAK_LULUS, status WO diubah menjadi Rework; bila LULUS, sisa delta RM (jika ada) dipotong via RM_DELTA dan HPP PRO direkalkulasi. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-qci-202612-0001<br>{<br>"wo_qc_inspection_id": 1,<br>"inspection_number": "QCI-202612-0001",<br>"check_sequence": 1,<br>"qc_status": "LULUS",<br>"sample_weight_min_g": "100.50",<br>"sample_weight_avg_g": "102.25",<br>"notes": "Lulus seluruh parameter L3",<br>"qc_consumables": [{ "wo_bom_snapshot_id": 21, "item_id": 9, "qty_used": "2.0000" }]<br>}<br>// Field harga/standard_cost/hpp/margin/subtotal_cost pada qc_consumables ditolak 403 VAL-003. |
| **Respons Sukses** | 200 OK:<br>{<br>"work_order_id": 1, "wo_number": "WO-202612-0001-L1",<br>"wo_status": "Completed", "qc_status": "LULUS",<br>"batch_number": "BTH-PRO-202612-000001", "output_uom": "KG", "output_item_name": "WIP-L1 Keripik Kentang Tawar",<br>"qty_output": "99.5000", "variance_qty": "-0.5000", "next_stage_unlocked": "WO-202612-0001-L2",<br>"qc_consumables": [{"wo_bom_snapshot_id": 21, "item_id": 9, "qty_standard": "2.0000", "qty_used": "2.0000", "qty_consumed_total": "2.0000", "qty_leftover": "1.0000", "qty_reserve_remaining": "1.0000", "qty_allocation_remaining": "1.0000"}],<br>"wh_prod_qc_consume": { "wo_number": "WO-202612-0001-L1", "consumed_batches": [...] }<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): Idempotency-Key kosong. 403 (VAL-003): aktor bukan qc_inspector atau payload menyertakan field finansial (hpp/price/standard_cost/margin). 404 (VAL-004): WO tidak ditemukan. 409 (VAL-136): WO sudah LULUS atau wo_qc_inspection_id sudah terpakai. 409 (VAL-086): duplikasi Idempotency-Key. 422 (VAL-137): qc_status=TIDAK_LULUS dengan notes kosong. 422 (VAL-002): WO belum Completed, qty_output &lt;= 0, mismatch wo_qc_inspections, atau qc_consumables kosong/negatif/melebihi sisa alokasi. |
| **Relasi Tabel ERD (55 Tabel)** | Write: work_orders, production_orders (batch_number & recalc HPP), wo_qc_consumable_usages, wo_bom_snapshots, master_log_activities (QC_PASS/QC_FAIL & WO_QC_GATE), serta stock_balances & stock_ledger via API-12. Read: wo_qc_inspections, items, units. |

**API-23 - PATCH /api/v1/production/work-orders/{id}/spbb-sync** *(Revisi)*

| **API-23 \| PATCH /api/v1/production/work-orders/{id}/spbb-sync** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\WorkOrderMaterialSyncServiceInterface<br>Class: App\Modules\D3\Services\WorkOrderMaterialSyncService::syncPostedSpbb(int $woId, array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D3\Controllers\Api\ProductionContractController::syncPostedSpbb(int $id) [filter: auth:d2.inventory.post] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D2 \| Acuan: UC-12, UC-13, UC-14, UC-16 / FR-D3-06, FR-D3-08, BR-10, BR-17<br>Pemicu: Dipanggil secara atomik dalam 1 DB Transaction oleh D2 (SpbbPostingService::postSpbb) saat Warehouse Staff memposting SPBB (AWAL atau LANJUTAN). |
| **Tujuan & Perilaku Bisnis** | Menyinkronkan SPBB Posted ke WO & PRO menggunakan nilai otoritatif DB (spbb_items & standard_cost_snapshot). Untuk SPBB LANJUTAN: menambah qty_additional & qty_leftover pada wo_bom_snapshots (khusus QC_CONSUMABLE menjaga net HPP netral hingga benar-benar terpakai oleh QC), serta memperbarui production_orders.total_hpp_spbb_lanjutan, total_hpp, dan hpp_per_unit. Pada respons HTTP untuk peran warehouse, field finansial otomatis disanitasi oleh FinancialVisibility. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-spbb-sync-2<br>{<br>"spbb_id": 2,<br>"spbb_number": "SPBB-202612-0002",<br>"spbb_type": "LANJUTAN",<br>"parent_spbb_id": 1,<br>"items": [{ "item_id": 2, "qty_issued": "5.0000" }]<br>} |
| **Respons Sukses** | 200 OK (nilai finansial hanya tampil untuk peran finansial / internal service):<br>{<br>"pro_id": 1, "work_order_id": 1, "wo_number": "WO-202612-0001-L1",<br>"total_hpp_spbb_lanjutan": "80000.00", "updated_total_hpp": "7080000.00",<br>"synced_at": "2026-12-02T10:00:05+07:00"<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): Idempotency-Key kosong. 404 (VAL-004): WO atau PRO tidak ditemukan. 409 (VAL-086): spbb_id sudah pernah disinkronkan atau duplikasi Idempotency-Key. 422 (VAL-071): PRO Result sudah dikunci, atau SPBB Lanjutan RM pada WO yang sudah Completed & LULUS. 422 (VAL-002): SPBB belum Posted atau item tidak cocok dengan spbb_items/wo_bom_snapshots. |
| **Relasi Tabel ERD (55 Tabel)** | Write: production_orders (total_hpp_spbb_lanjutan, total_hpp, hpp_per_unit), wo_bom_snapshots (qty_additional/qty_leftover QC), work_orders (updated_at), master_log_activities (SPBB_SYNC). Read: spbb_documents, spbb_items, pro_results, items. |

**API-24 - GET /api/v1/production/pro/{id}/so-allocations** *(Revisi)*

| **API-24 \| GET /api/v1/production/pro/{id}/so-allocations** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\ProAllocationServiceInterface<br>Class: App\Modules\D3\Services\ProAllocationService::getOrderedAllocations(int $proId): array<br>Controller: App\Modules\D3\Controllers\Api\ProController::allocations(int $id) [filter: auth:any,d3.production.manage,d3.ppic.manage,d2.inventory.post] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D2 (serta D3) \| Acuan: UC-17 / FR-D2-10, BR-08<br>Pemicu: Saat Gudang D2 membuka & memposting IR Receipt untuk PRO Tunggal, Konsolidasi, maupun Tambahan Retur. |
| **Tujuan & Perilaku Bisnis** | Mengembalikan daftar alokasi SO milik PRO terurut berdasarkan priority_order ASC (FIFO SO) lengkap dengan sales_order_id, so_number, customer_name, sales_return_id, sales_return_status, qty_allocated, qty_fulfilled, dan qty_open agar D2 dapat mendistribusikan stok Accepted ke WH-FG per SO secara tepat (kelebihan di atas total qty_open masuk WH-FG bebas dengan sales_order_id = NULL). |
| **Parameter / Request Payload** | Path Param:<br>{id} = pro_id (contoh: GET /api/v1/production/pro/1/so-allocations) |
| **Respons Sukses** | 200 OK:<br>{<br>"pro_id": 1, "pro_number": "PRO-202612-0001", "pro_type": "KONSOLIDASI",<br>"item_fg_id": 1, "item_id": 1, "qty_target": "800.0000",<br>"allocations": [{<br>"pro_so_allocation_id": 1, "sales_order_id": 1, "so_number": "SO-202612-0001",<br>"customer_name": "PT Maju Jaya", "sales_order_item_id": 1,<br>"sales_return_id": null, "sales_return_status": null,<br>"priority_order": 1, "qty_allocated": "400.0000", "qty_fulfilled": "0.0000", "qty_open": "400.0000",<br>"so_qty_ordered": "10.0000", "so_qty_ordered_base": "400.0000", "so_unit_code": "DUS"<br>}]<br>} |
| **Validasi & Kode Error** | 422 (VAL-002): pro_id &lt;= 0 atau mismatch sales_order_item. 404 (VAL-004): PRO tidak ditemukan. |
| **Relasi Tabel ERD (55 Tabel)** | Read: production_orders, pro_so_allocations, sales_orders, customers, sales_order_items, units, sales_returns. |

**API-25 - PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment** *(Revisi)*

| **API-25 \| PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\ProAllocationServiceInterface<br>Class: App\Modules\D3\Services\ProAllocationService::recordFulfillment(int $proId, array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D3\Controllers\Api\ProController::recordFulfillment(int $id) [filter: auth:d2.inventory.post] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D2 (Warehouse Staff) \| Acuan: UC-17 / FR-D2-10, BR-08<br>Pemicu: Dipanggil atomik dalam 1 DB Transaction oleh D2 (IrReceiptPostingService::postIrReceipt) setelah memposting stok Accepted ke WH-FG. |
| **Tujuan & Perilaku Bisnis** | Memperbarui pro_so_allocations.qty_fulfilled berdasarkan realisasi penerimaan barang jadi Accepted (awal maupun hasil Release Hold) agar sisa kekurangan alokasi (qty_allocated - qty_fulfilled) terlihat jelas sebagai dasar PRO Tambahan. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-fulfill-irrcv-1<br>{<br>"ir_receipt_id": 1,<br>"allocations": [<br>{ "pro_so_allocation_id": 1, "sales_order_id": 1, "qty_fulfilled_delta": "400.0000" }<br>]<br>} |
| **Respons Sukses** | 200 OK:<br>{<br>"pro_id": 1,<br>"updated_allocations": [{<br>"allocation_id": 1, "pro_so_allocation_id": 1, "sales_order_id": 1,<br>"qty_allocated": "400.0000", "qty_fulfilled": "400.0000", "qty_remaining_to_fulfill": "0.0000"<br>}]<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): Idempotency-Key kosong. 403 (VAL-003): aktor bukan role warehouse. 404 (VAL-004): baris alokasi tidak ditemukan. 409 (VAL-086): duplikasi Idempotency-Key. 422 (VAL-002): qty_fulfilled_delta &lt;= 0, mismatch sales_order_id, atau qty_fulfilled baru > qty_allocated (chk_pro_alloc_fulf). |
| **Relasi Tabel ERD (55 Tabel)** | Write: pro_so_allocations (qty_fulfilled), master_log_activities (PRO_SO_FULFILLMENT). |

**API-26 - GET /api/v1/production/pro-results (+ /{id})** *(Baru / Sinkronisasi 33 Kontrak)*

| **API-26 \| GET /api/v1/production/pro-results (+ /{id})** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\ProResultQueryServiceInterface<br>Class: App\Modules\D3\Services\ProResultQueryService::listPendingQc(array $filter = []): array & getById(int $proResultId): array<br>Controller: App\Modules\D3\Controllers\Api\ProductionContractController::proResults() & proResultDetail(int $id) [filter: auth:any,d2.inventory.post,d4.qc.inspect,d3.ppic.manage,d3.production.manage] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D2, D4 (serta D3) \| Acuan: UC-14, UC-17, UC-21 / FR-D3-10, FR-D4-01, BR-12<br>Pemicu: QC Inspector membuka antrean PRO Result (Pending QC) untuk membuat IR akhir, serta Gudang D2 memverifikasi pro_id pada IR Receipt. |
| **Tujuan & Perilaku Bisnis** | Sumber otoritatif antrean hasil akhir produksi dari tabel pro_results (tidak diduplikasi di D4). Mengembalikan batch_number BTH-PRO, qty_produced (bilangan bulat PCS = output L3 lulus QC), qty_good, qty_reject, qty_rework, variance_qty, dan variance_reason (bersumber dari WO L3 execution_notes). Field HPP (\*_hpp_\*, overhead, deduction) otomatis dihapus bagi peran non-finansial oleh FinancialVisibility::sanitize(). |
| **Parameter / Request Payload** | Query Params (GET /api/v1/production/pro-results):<br>?status=Pending%20QC&limit=100&offset=0&page=1<br>(status: Pending QC \| Inspected; detail: GET /api/v1/production/pro-results/{id}) |
| **Respons Sukses** | 200 OK:<br>[{<br>"pro_result_id": 1, "pro_id": 1, "pro_number": "PRO-202612-0001",<br>"batch_number": "BTH-PRO-202612-000001", "pro_type": "TUNGGAL",<br>"item_fg_id": 1, "item_code": "FG-KTG-ORI", "item_name": "Keripik Kentang Original 100g",<br>"net_weight_grams": "100.00", "output_uom": "PCS", "unit_base": "PCS",<br>"qty_target": "1000.0000", "qty_produced": "992.0000", "qty_good": "992.0000",<br>"qty_reject": "0.0000", "qty_rework": "0.0000", "variance_qty": "-8.0000",<br>"variance_reason": "Hasil L3 lulus QC kurang 8 pcs dari target",<br>"status": "Pending QC", "created_at": "2026-12-03T10:00:00+07:00"<br>}]<br>// meta: { "timestamp": "...", "domain": "D3", "total": 1, "limit": 100, "offset": 0, "page": 1, "truncated": false } |
| **Validasi & Kode Error** | 400 (VAL-002): status bukan Pending QC/Inspected atau proResultId &lt;= 0. 404 (VAL-004): PRO Result tidak ditemukan. |
| **Relasi Tabel ERD (55 Tabel)** | Read: pro_results, production_orders, work_orders, pro_so_allocations, sales_orders, items, units, users. |

**API-27 - PATCH /api/v1/production/pro-results/{id}/status** *(Revisi)*

| **API-27 \| PATCH /api/v1/production/pro-results/{id}/status** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D3\ProResultServiceInterface<br>Class: App\Modules\D3\Services\ProResultService::markInspected(int $proResultId, int $irId, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D3\Controllers\Api\ProductionContractController::updateProResultStatus(int $id) [filter: auth:d4.qc.inspect] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D3 \| Konsumen: D4 (QC Inspector) \| Acuan: UC-21 / FR-D3-10, FR-D4-01, BR-S05<br>Pemicu: Dipanggil secara atomik dalam 1 DB Transaction oleh D4 (InspectionReportService::createIr) saat Inspection Report akhir disimpan. |
| **Tujuan & Perilaku Bisnis** | Menutup status antrean pro_results dari Pending QC menjadi Inspected setelah memverifikasi keberadaan dan keterkaitan inspection_report_id pada D4 (via InspectionReportQueryService::getEvidence). Replay terhadap PRO Result yang sudah Inspected untuk IR yang sama mengembalikan HTTP 200 dengan already_done: true. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-prores-inspected-1<br>{<br>"status": "Inspected",<br>"inspection_report_id": 1<br>} |
| **Respons Sukses** | 200 OK:<br>{<br>"pro_result_id": 1, "pro_id": 1,<br>"previous_status": "Pending QC", "new_status": "Inspected", "status": "Inspected",<br>"ir_id": 1, "already_done": false<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): Idempotency-Key kosong. 404 (VAL-004): PRO Result atau IR tidak ditemukan. 409 (VAL-086): duplikasi Idempotency-Key. 409 (VAL-002): status saat ini bukan Pending QC/Inspected. 422 (VAL-002): status selain Inspected, inspection_report_id tidak valid, atau IR tidak tertaut ke pro_result_id ini. |
| **Relasi Tabel ERD (55 Tabel)** | Write: pro_results (status=Inspected), master_log_activities (MARK_PRO_RESULT_INSPECTED). Read: inspection_reports (via API-31), production_orders. |

#### C.3.5 Domain D4: Quality & Logistics

**API-28 - POST /api/v1/qc/pro-results** *(Revisi)*

| **API-28 \| POST /api/v1/qc/pro-results** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D4\QcQueueServiceInterface<br>Class: App\Modules\D4\Services\QcQueueService::registerProResult(array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D4\Controllers\Api\QcApiController::registerProResult() [filter: auth:any,d3.production.manage,d4.qc.inspect] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D4 \| Konsumen: D3 \| Acuan: UC-14, UC-21 / FR-D3-10, FR-D4-01, FR-D4-11<br>Pemicu: Dipanggil secara atomik dalam 1 DB Transaction oleh D3 (ProResultService::recordResult) setelah seluruh WO L1–L3 Completed dan LULUS QC. |
| **Tujuan & Perilaku Bisnis** | Memvalidasi bahwa pro_result_id belum memiliki Inspection Report aktif pada D4 (anti IR ganda BR-S05) dan mencatat registrasi antrean inspeksi akhir pada audit log (QC_QUEUE_REGISTERED). Aktor created_by pada endpoint REST selalu ditimpa dari session user_id. |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-prores-send-1 (opsional, dicatat ke audit payload)<br>{<br>"pro_result_id": 1,<br>"pro_id": 1,<br>"pro_number": "PRO-202612-0001",<br>"pro_type": "TUNGGAL",<br>"item_fg_id": 1,<br>"qty_produced": "992.0000"<br>} |
| **Respons Sukses** | 201 Created (envelope QcApiController memakai status="ok"):<br>{<br>"status": "ok",<br>"data": {<br>"pro_result_id": 1,<br>"qc_queue_status": "Pending QC",<br>"registered_at": "2026-12-03T10:00:00+07:00"<br>},<br>"meta": { "timestamp": "2026-12-03T10:00:00+07:00", "domain": "D4" }<br>} |
| **Validasi & Kode Error** | 409 (VAL-071): pro_result_id sudah memiliki dokumen aktif di inspection_reports. 422 (VAL-070): pro_result_id &lt;= 0, qty_produced &lt;= 0 / bukan numerik valid, atau actor_id tidak valid. 500 (SYS-500): kegagalan sistem. |
| **Relasi Tabel ERD (55 Tabel)** | Read/Check: inspection_reports. Write Log: master_log_activities (QC_QUEUE_REGISTERED). |

**API-29 - Nomor cadangan — endpoint tidak tersedia pada implementasi saat ini** *(Cadangan)*

| **API-29 \| Nomor cadangan — endpoint tidak tersedia pada implementasi saat ini** |  |
| --- | --- |
| **Service Contract (CI4)** | Tidak ada PHP interface maupun service contract untuk API-29 di app/Contracts/D4/ maupun app/Modules/D4/Config/Routes.php. |
| **Pemilik / Konsumen / Acuan** | Pemilik nomor: D4 \| Konsumen: Tidak ada \| Acuan: UC-16, UC-20, UC-32<br>Keterangan: Nomor API-29 dipertahankan sebagai nomor cadangan agar penomoran API-30 sampai API-33 pada app/Contracts/D4/ tidak bergeser. |
| **Tujuan & Perilaku Bisnis** | Pada implementasi aktual, tidak ada WO-QC maupun endpoint antrean WO QC terpisah. Antrean pemeriksaan QC lini WO (L1, L2, L3) dilayani langsung oleh API-21 (GET /api/v1/production/work-orders?status=Completed&qc_status=PENDING,TIDAK_LULUS), detail WO termasuk qc_consumables tanpa harga dilayani oleh GET /api/v1/production/work-orders/{id}, dan riwayat/pencatatan inspeksi lini WO dilayani oleh API-30 (GET / POST /api/v1/qc/wo-inspections). |
| **Parameter / Request Payload** | Tidak ada parameter (endpoint tidak diimplementasikan). |
| **Respons Sukses** | Tidak ada respons (gunakan API-21 untuk antrean WO siap inspeksi dan API-30 untuk riwayat/pencatatan QCI). |
| **Validasi & Kode Error** | Pemanggilan alamat lama tidak tersedia (404). |
| **Relasi Tabel ERD (55 Tabel)** | Tidak ada relasi yang dilayani nomor ini. Data antrean dibaca dari work_orders & production_orders via API-21. |

**API-30 - GET /api/v1/qc/wo-inspections (+ POST intra-domain QC)** *(Baru / Sinkronisasi 33 Kontrak)*

| **API-30 \| GET /api/v1/qc/wo-inspections (+ POST intra-domain QC)** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D4\WoQcInspectionQueryServiceInterface<br>Class: App\Modules\D4\Services\WoQcInspectionQueryService::listByWorkOrder(array $filter = []): array<br>Controller: App\Modules\D4\Controllers\Api\QcApiController::woInspections() [filter: auth:any,d4.qc.inspect,d3.production.manage,d3.ppic.manage]<br>(Penulisan QCI: POST /api/v1/qc/wo-inspections -> QcLineInspectionService::postInspection() [filter: auth:d4.qc.inspect]) |
| **Pemilik / Konsumen / Acuan** | Pemilik: D4 \| Konsumen: D3 (PPIC Manager, Production Staff), D4 (QC Inspector) \| Acuan: UC-12, UC-31, UC-32 / FR-D4-14\*, FR-D4-15\*<br>Pemicu: Peninjauan riwayat & catatan temuan inspeksi QC lini WO (L1, L2, L3) termasuk cek ulang pasca Rework, serta pencatatan inspeksi baru oleh QC Inspector. |
| **Tujuan & Perilaku Bisnis** | Mengembalikan seluruh histori pengecekan (QCI-YYYYMM-XXXX, check_sequence berurutan tanpa menimpa riwayat sebelumnya), rincian hasil evaluasi dinamis dari qc_parameters (wo_qc_inspection_details), serta riwayat pemakaian Perlengkapan QC dari wo_qc_consumable_usages tanpa field harga/biaya. Pada aksi POST /api/v1/qc/wo-inspections, khusus wo_type = L3 wajib mengisi sample_weight_min_g & sample_weight_avg_g (sample_weight_avg_g >= sample_weight_min_g > 0; bila min &lt; 100g tetap dicatat dan tidak mengubah hasil QC pilihan QC Inspector) dan otomatis memanggil API-22 (D3) dalam 1 transaksi. Catatan audit: field sample_weight_min_g dan sample_weight_avg_g tersimpan di wo_qc_inspections & dikembalikan pada respons POST (201) serta web history, namun belum dipetakan pada respons array GET API-30 (listByWorkOrder). |
| **Parameter / Request Payload** | Query Params (GET /api/v1/qc/wo-inspections):<br>?work_order_id=1&pro_id=1&wo_type=L1&limit=100 (maks. 200)<br>// Payload POST /api/v1/qc/wo-inspections:<br>{ "work_order_id": 3, "parameters": [{"qc_parameter_id": 6, "value": "OK", "notes": ""}], "sample_weight_min_g": "100.50", "sample_weight_avg_g": "102.25", "notes": "Lulus L3", "qc_consumables": [{"wo_bom_snapshot_id": 25, "item_id": 11, "qty_used": "1.0000"}] } |
| **Respons Sukses** | 200 OK (GET):<br>[{<br>"wo_qc_inspection_id": 1, "inspection_number": "QCI-202612-0001",<br>"work_order_id": 1, "pro_id": 1, "wo_number": "WO-202612-0001-L1", "wo_type": "L1",<br>"check_sequence": 1, "result_status": "LULUS", "notes": "Lulus seluruh parameter L1",<br>"inspected_at": "2026-12-02T12:15:00+07:00",<br>"details": [{"qc_parameter_id": 1, "parameter_code": "QCP-L1-01", "parameter_name": "Suhu Minyak Penggorengan", "measured_value": "172.50", "unit_label": "°C", "result_label": "Memenuhi Standar", "is_passed": true}],<br>"qc_consumables": [{"wo_bom_snapshot_id": 21, "item_id": 9, "item_code": "QC-001", "item_name": "Plastik Sampel Uji Mutu", "unit_code": "PCS", "batch_number": "BTH-PRO-202612-000001", "usage_basis_snapshot": "PER_INSPECTION", "qty_standard": "2.0000", "qty_used": "2.0000", "created_at": "2026-12-02T12:15:00+07:00"}]<br>}] |
| **Validasi & Kode Error** | 403 (VAL-003): peran di luar qc_inspector, ppic_manager, production, admin_master ditolak pada GET; POST khusus qc_inspector. 422 (VAL-002): WO belum Completed/sudah LULUS, parameter aktif tidak lengkap, sample_weight L3 tidak valid, atau notes kosong saat TIDAK_LULUS. |
| **Relasi Tabel ERD (55 Tabel)** | Read (GET): wo_qc_inspections, work_orders, wo_qc_inspection_details, qc_parameters, wo_qc_consumable_usages, items, units. Write (POST): document_sequences (QCI), wo_qc_inspections, wo_qc_inspection_details (+ API-22). |

**API-31 - GET /api/v1/qc/inspection-reports (+ /{id})** *(Revisi — Parameter Dinamis FINAL_IR & Arsip PDF SHA-256)*

| **API-31 \| GET /api/v1/qc/inspection-reports (+ /{id})** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D4\InspectionReportQueryServiceInterface<br>Class: App\Modules\D4\Services\InspectionReportQueryService::listOrGetEvidence(array $filter = []): array & getEvidence(int $irId): array<br>Controller: App\Modules\D4\Controllers\Api\QcApiController::inspectionReports() & inspectionReportDetail(int $id) [filter: auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D4 \| Konsumen: D1, D2 (serta D3 PPIC & D4) \| Acuan: UC-09, UC-17, UC-21, UC-22, UC-23 / FR-D1-12, FR-D2-09, FR-D4-01, FR-D4-09<br>Pemicu: D2 menarik antrean IR & Hold Resolution siap posting (?pending_receipt=true); D1 & D2 menarik detail Dokumen Bukti IR (/{id}). |
| **Tujuan & Perilaku Bisnis** | Mengembalikan data Inspection Report akhir dengan 100% parameter mutu dinamis dari qc_parameters tahap FINAL_IR melalui tabel ir_parameter_results (kolom statis lama seperti seal_integrity/packaging_gas_integrity tidak lagi digunakan pada database maupun kode aktual). Mendukung mode queue (?pending_receipt=true) yang menggabungkan antrean IR_INITIAL dan HOLD_RESOLUTION belum diposting, serta detail /{id} yang turut mengembalikan metadata arsip PDF SHA-256 (pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by, pdf_data_fingerprint). |
| **Parameter / Request Payload** | Query Params (GET /api/v1/qc/inspection-reports):<br>- Antrean D2 IR Receipt: ?pending_receipt=true<br>- Filter normal: ?status=Posted&limit=100 (status: Posted \| Hold Pending \| Closed)<br>- Detail Bukti IR: GET /api/v1/qc/inspection-reports/{id} |
| **Respons Sukses** | 200 OK (Detail /{id}):<br>{<br>"inspection_report_id": 1, "ir_number": "IR-202612-0001", "pro_result_id": 1,<br>"pro_id": 1, "pro_number": "PRO-202612-0001", "item_code": "FG-KTG-ORI",<br>"qty_inspected": "992.0000", "qty_accepted": "910.0000", "qty_hold": "50.0000",<br>"qty_hold_remaining": "0.0000", "qty_rejected": "32.0000", "hold_notes": "50 pcs uji ulang",<br>"status": "Closed", "inspector_name": "QC Inspector", "inspected_at": "2026-12-03T11:00:00+07:00",<br>"pdf_path": "uploads/verified_pdfs/inspection_reports/IR-202612-0001_a1b2c3d4e5f6.pdf",<br>"pdf_sha256": "&lt;64-hex>", "pdf_issued_at": "2026-12-03T11:05:00+07:00",<br>"parameters": [{"qc_parameter_id": 9, "param_code": "QCP-FIN-01", "param_name": "Kode Produksi & Label Kemasan", "data_type": "BOOLEAN_STATUS", "measured_value": null, "result_label": "Sesuai", "is_passed": true}],<br>"hold_resolutions": [{"hold_resolution_id": 1, "resolution_type": "RELEASE_ACCEPTED", "qty_resolved": "50.0000", "is_posted": true}]<br>} |
| **Validasi & Kode Error** | 422 (VAL-002): irId &lt;= 0. 404 (VAL-004): dokumen IR tidak ditemukan. 500 (SYS-500): kegagalan sistem. |
| **Relasi Tabel ERD (55 Tabel)** | Read: inspection_reports, ir_parameter_results, qc_parameters, ir_hold_resolutions, ir_receipts, pro_results, production_orders, items, units, users. |

**API-32 - GET /api/v1/delivery-orders (+ /{id})** *(Revisi — Pembayaran DO & Arsip PDF SHA-256)*

| **API-32 \| GET /api/v1/delivery-orders (+ /{id})** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D4\DeliveryOrderQueryServiceInterface<br>Class: App\Modules\D4\Services\DeliveryOrderQueryService::listByStatus(array $filter = []): array & getById(int $doId): array<br>Controller: App\Modules\D4\Controllers\Api\DeliveryOrderApiController::index() & show(int $id) [filter: auth:any,d4.do.manage,d4.qc.inspect,sys.master.manage,d1.so.create,d2.inventory.post] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D4 \| Konsumen: D1, D2 (serta D4 Logistics/QC & Admin) \| Acuan: UC-09, UC-19, UC-24, UC-25 / FR-D1-11, FR-D1-17, FR-D2-12, FR-D4-08<br>Pemicu: D2 menarik ?status=Siap Kirim untuk pengeluaran fisik; D1 menarik ?status=Diterima untuk pengajuan retur (tampilan durasi sejak received_at tanpa blokir 24 jam) serta pemantauan tagihan/pelunasan DO. |
| **Tujuan & Perilaku Bisnis** | Menyediakan daftar dan detail Delivery Order (REGULER \| REJECT \| PENGGANTI) beserta item Multi-Satuan (unit_id, conversion_factor_snapshot, qty_delivered, qty_delivered_base), is_billable, received_at, serta 5 kolom pembayaran DO (payment_status [BELUM\|LUNAS\|NULL], payment_due_date, payment_reference, paid_at, paid_confirmed_by + paid_confirmed_by_name). Endpoint detail /{id} juga menyertakan metadata arsip PDF SHA-256 (pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by, pdf_data_fingerprint). Catatan audit: parameter query opsional within_24h masih didukung di DeliveryOrderQueryService untuk kebutuhan filter cepat, namun pengajuan retur di D1 (SalesReturnService) tidak lagi memblokir > 24 jam. |
| **Parameter / Request Payload** | Query Params (GET /api/v1/delivery-orders):<br>?status=Siap%20Kirim&do_type=&warehouse_code=&sales_order_id=&within_24h=&start_date=&end_date=&q=&limit=50<br>(status valid: Siap Kirim \| Kirim \| Diterima; detail: GET /api/v1/delivery-orders/{id}) |
| **Respons Sukses** | 200 OK (Detail /{id}):<br>{<br>"delivery_order_id": 1, "do_number": "DO-202612-0001", "do_type": "REGULER",<br>"sales_order_id": 1, "so_number": "SO-202612-0001", "sales_return_id": null,<br>"is_billable": true, "status": "Diterima",<br>"shipping_address": "Jl. Raya Darmo No. 45, Surabaya", "received_at": "2026-12-05T10:00:00+07:00",<br>"payment_status": "BELUM", "payment_due_date": "2026-12-19",<br>"payment_reference": null, "paid_at": null, "paid_confirmed_by": null,<br>"pdf_path": "uploads/verified_pdfs/delivery_orders/DO-202612-0001_f1e2d3c4b5a6.pdf",<br>"pdf_sha256": "&lt;64-hex>", "pdf_issued_at": "2026-12-04T08:30:00+07:00",<br>"items": [{"delivery_order_item_id": 1, "sales_order_item_id": 1, "item_id": 1, "unit_id": 6, "unit_code": "DUS", "conversion_factor_snapshot": "40.0000", "qty_delivered": "24.0000", "qty_delivered_base": "960.0000"}]<br>} |
| **Validasi & Kode Error** | 400 (VAL-002): nilai parameter status di luar Siap Kirim\|Kirim\|Diterima. 404 (VAL-004): DO tidak ditemukan pada /{id}. 500 (SYS-500): kegagalan sistem. |
| **Relasi Tabel ERD (55 Tabel)** | Read: delivery_orders, delivery_order_items, sales_orders, customers, sales_returns, items, units, users. |

**API-33 - PATCH /api/v1/delivery-orders/{id}/status** *(Revisi)*

| **API-33 \| PATCH /api/v1/delivery-orders/{id}/status** |  |
| --- | --- |
| **Service Contract (CI4)** | Interface: App\Contracts\D4\DeliveryOrderDispatchServiceInterface<br>Class: App\Modules\D4\Services\DeliveryOrderDispatchService::markDispatched(int $doId, array $payload, ?string $idempotencyKey = null): array<br>Controller: App\Modules\D4\Controllers\Api\DeliveryOrderApiController::updateStatus(int $id) [filter: auth:any,d4.do.manage,d2.inventory.post] |
| **Pemilik / Konsumen / Acuan** | Pemilik: D4 \| Konsumen: D2 (Warehouse Staff) \| Acuan: UC-19 / FR-D2-12, FR-D2-13, BR-S08<br>Pemicu: Dipanggil secara atomik dalam 1 DB Transaction oleh D2 (DoDispatchService::postDispatch) setelah picking do_dispatch_allocations & mutasi DO_OUT selesai. |
| **Tujuan & Perilaku Bisnis** | Mengubah status DO dari Siap Kirim menjadi Kirim (dengan row lock FOR UPDATE pada delivery_orders), mencatat dispatched_by & dispatched_at, serta membuka fase Konfirmasi Diterima (UC-25) bagi Logistics Staff. Bila skip_downstream_sync tidak bernilai true, layanan otomatis memanggil API-05 (SalesOrderProgressService::adjustProgress INCREASE) dan untuk DO PENGGANTI memanggil API-07 (SalesReturnStateService::updateStatus -> Completed). |
| **Parameter / Request Payload** | Header: Idempotency-Key: idem-do-dispatch-1<br>{<br>"target_status": "Kirim",<br>"skip_downstream_sync": true<br>}<br>// dispatched_by & actor_id otomatis diisi dari session user_id oleh controller. |
| **Respons Sukses** | 200 OK:<br>{<br>"delivery_order_id": 1, "do_number": "DO-202612-0001",<br>"previous_status": "Siap Kirim", "new_status": "Kirim", "status": "Kirim",<br>"dispatched_at": "2026-12-04T09:00:00+07:00"<br>} |
| **Validasi & Kode Error** | 404 (VAL-004): DO tidak ditemukan. 409 (VAL-093): DO sudah berstatus Kirim atau Diterima (anti double-posting). 422 (VAL-002): doId &lt;= 0 atau target_status selain Kirim (konfirmasi Diterima memakai POST /api/v1/delivery-orders/{id}/confirm-received). |
| **Relasi Tabel ERD (55 Tabel)** | Write: delivery_orders (status, dispatched_by, dispatched_at, updated_at — FOR UPDATE), master_log_activities (BRIDGE_DO_DISPATCHED), serta opsional API-05 & API-07. |

#### C.3.6 Endpoint REST API v1 Operasional / Intra-Domain & Layanan Pendukung Aktual

Selain 33 nomor kontrak integrasi lintas domain baku di atas, audit berkas app/Config/Routes.php dan seluruh app/Modules/\*/Config/Routes.php mengidentifikasi endpoint REST API v1 operasional/intra-domain serta layanan web/internal pendukung (kredit, konfirmasi DP/pelunasan DO, dan verifikasi PDF SHA-256) yang aktif pada implementasi saat ini. Tabel C.3b merangkum peta lengkapnya agar tidak terjadi kesenjangan antara dokumentasi SRS dan kode sumber.

**Tabel C.3b Peta Endpoint REST API v1 Operasional & Layanan Pendukung di Luar 33 Kontrak Lintas Domain**

| **Modul / Area** | **Route Aktual (REST API v1 / Web)** | **Controller & Service Aktual** | **Fungsi & Aturan Bisnis Utama** |
| --- | --- | --- | --- |
| **SYS — Auth MFA, TOTP & Sesi** | POST /api/v1/auth/login, setup-pin, verify, otp/send, verify-otp, verify-totp, verify-recovery, logout<br>GET /api/v1/auth/me | App\Controllers\Api\AuthController -> AuthService, TotpService, EmailOtpService | Autentikasi 2 tahap (PIN 6 digit, TOTP RFC 6238, Email OTP 60 dtk, Recovery Code khusus admin_master), Single Active Session, Remember-Me, dan info profil/permission sesi aktif. |
| **SYS — RBAC Dinamis, Notifikasi & Master Data** | GET\|PUT /api/v1/roles/{id}/permissions<br>GET /api/v1/notifications<br>GET\|POST /api/v1/customers, GET /customers/{id}<br>GET /api/v1/master/items-fg, /unit-conversions | RbacApiController (RbacServiceInterface), NotificationApiController, MasterDataApiController | Sinkronisasi matriks permission peran dinamis (admin_master), polling notifikasi & badge lintas 8 peran, serta baca/buat master customer, item FG, dan konversi multi-satuan. |
| **SYS — Verifikasi PDF SHA-256 & QR HMAC-SHA256 (Web/Internal)** | Web: GET /verify/doc/{entity}/{id}/{role}?sig=...<br>Web: GET /verify-documents, POST /verify-documents/check, GET /verify-documents/pdf/{type}/{id} | DocumentQrSignatureService::verify()<br>DocumentVerificationService::issueOrGetPdf() / verifyByUploadedFile() / verifyByHash() | Verifikasi QR publik HMAC-SHA256 (7 entitas dokumen) dan arsip/pengecekan hash SHA-256 PDF (maks. 5 MB tanpa disimpan, khusus manager_sales & manajemen) pada 8 tabel berkolom pdf_sha256. (Belum diekspos di /api/v1/\*). |
| **D1 Operasional SO, Approval Berjenjang & Retur** | POST /api/v1/sales-orders, POST /sales-orders/{id}/submit, POST /sales-orders/reject<br>GET /api/v1/sales-orders/approval-queue, POST\|PATCH /sales-orders/{id}/approve\|decide<br>POST /api/v1/returns, GET /returns/approval-queue, POST\|PATCH /returns/{id}/approve | SalesOrderApiController -> SalesOrderService, SalesOrderRejectService, SalesOrderApprovalService, SalesReturnService | Pembuatan & pengajuan SO Reguler/Reject (3 zona tanpa Auto-Cap/Hard Block; approval_level Manager Sales vs DIREKSI), pengajuan retur (min. 1.000 PCS, >20% wajib exception_notes, tanpa blokir 24 jam), dan ACC retur Manager Sales. |
| **D1 Kredit Permanen/Sementara, DP & Pelunasan DO (Web/Internal)** | Web: POST /master/customers/{id}/credit-limit, temp-credit-limit, temp-credit-limit/end<br>Web: POST /sales/orders/{id}/confirm-dp, refund-dp<br>Web: POST /sales/payments/do/{id}/confirm, GET /sales/payments/{id}/proof<br>Web (D4): POST /delivery-orders/{id}/confirm-payment | CreditExposureService, PaymentConfirmationService, DeliveryOrderService::confirmPayment() | Limit kredit permanen (manajemen) & sementara (manager_sales/manajemen), jaminan LUNAS_DULU / DP, pencatatan & refund DP serta pelunasan DO pada payment_confirmations (bukti JPG/PNG/PDF maks. 2 MB untuk TRANSFER). (Berjalan via web route, belum diekspos di /api/v1/\*). |
| **D2 Master Gudang, Receiving RM, Posting SPBB & Receipts** | POST\|PUT\|PATCH\|DELETE /api/v1/inventory/warehouses\* & /locations\*<br>GET\|POST /api/v1/inventory/receiving (+ /{id})<br>GET /api/v1/inventory/spbb/{id}, POST /spbb/{id}/post<br>GET /api/v1/inventory/ir-receipts (+ /{id}), POST /ir-receipts/{id}/post<br>GET /api/v1/inventory/return-receipts/{id}, POST /return-receipts/{id}/post<br>GET /api/v1/inventory/batch-recap & /exports/{type}/{format} | WarehouseMasterApiController, ReceivingApiController (ReceivingRmService), SpbbApiController (SpbbPostingService), ReceiptApiController (IrReceiptPostingService, ReturnReceiptPostingService) | Receiving mandiri (supplier_type PERUSAHAAN\|UMKM; item RM\|QC_CONSUMABLE), posting SPBB FEFO + sync D3, posting IR Receipt (BTH-PRO / -RJ & kelebihan bebas sales_order_id NULL) + sync D3, posting Return Receipt (BTH-RET) + sync D1, rekap batch, dan ekspor Excel/PDF. |
| **D3 Master Harga Standar, Master BOM & Eksekusi PRO/WO** | GET\|POST\|PUT\|PATCH\|DELETE /api/v1/ppic/standard-costs\*<br>GET\|POST\|PUT\|PATCH /api/v1/ppic/bom\* (+ /product/{id}/estimate)<br>GET\|POST /api/v1/production/orders (+ /{id}, /{id}/release-all)<br>GET /api/v1/production/work-orders/{id}, POST /work-orders/{id}/execute<br>POST /api/v1/production/pro-results | PpicController (ItemStandardCostService, PpicMasterService), ProController (ProService), ProductionContractController (WorkOrderService, ProResultService) | CRUD Harga Standar (RM/JASA/QC_CONSUMABLE), versi baru Master BOM 3 level (BELUM_DEFAULT; Jadikan Default via web POST /production/bom/{id}/toggle), buat PRO (termasuk override BOM INACTIVE dengan bom_exception_reason), rilis serentak L1–L3, eksekusi WO (meter KWH/M3/BAR), & rekam PRO Result. |
| **D4 — Operasional QC, Parameter Mutu & Delivery Order** | GET /api/v1/qc/dashboard<br>POST /api/v1/qc/wo-inspections<br>POST /api/v1/qc/inspection-reports (+ /{id}/resolve-hold)<br>GET\|POST /api/v1/qc/return-inspections (+ /{id}, /stage-1/{id})<br>GET\|POST\|PUT\|PATCH\|DELETE /api/v1/qc/parameters\*<br>POST /api/v1/delivery-orders, POST /delivery-orders/{id}/confirm-received | QcApiController (QcLineInspectionService, InspectionReportService, ReturnInspectionService), QcParameters (QcParameterService), DeliveryOrderApiController (DeliveryOrderService) | Dashboard KPI QC, inspeksi lini WO (sample_weight L3 & qc_consumables), pembuatan IR & penyelesaian Hold (parameter dinamis FINAL_IR), verifikasi retur Tahap 1 & IRR Tahap 2, CRUD Master Parameter QC, serta pembuatan DO & konfirmasi Diterima (mengisi received_at & payment_due_date). |

**Tabel C.4 Ketertelusuran Relasi Lintas Domain Basis Data (55 Tabel) ke Kontrak API v1**

| **Jalur Integrasi** | **Relasi Logis Tabel Lintas Domain (PostgreSQL 18)** | **Kontrak API Terkait** |
| --- | --- | --- |
| **Core SYS &lt;-> D1..D4 (Audit & Penomoran)** | master_log_activities.parent_spbb_id -> spbb_documents; document_sequences -> seluruh dokumen & batch | **API-01, API-02, API-03** |
| **D1 &lt;-> D4 (Retur, Bukti IR & Pembayaran DO)** | sales_returns / sales_return_items -> delivery_orders, delivery_order_items, inspection_reports; payment_confirmations.delivery_order_id -> delivery_orders | **API-07, API-31, API-32 (+ C.3.6)** |
| **D3 &lt;-> D1 (PRO, Konsolidasi & PRO Tambahan Retur)** | pro_so_allocations -> sales_orders, sales_order_items, sales_returns; Estimasi & Rekap HPP D3 -> D1 | **API-04, API-06, API-19, API-20** |
| **D2 &lt;-> D3 (SPBB, WH-PROD, QC_CONSUMABLE & Ledger)** | spbb_documents -> production_orders, work_orders; stock_balances/stock_ledger (PROD_CONSUME, QC_CONSUME) &lt;-> wo_bom_snapshots; baca warehouses & ledger | **API-08, 09, 10, 11, 12, 16, 21, 23** |
| **D4 &lt;-> D3 (QC Lini WO, Perlengkapan QC & IR Akhir)** | wo_qc_inspections & wo_qc_consumable_usages -> production_orders, work_orders, wo_bom_snapshots; inspection_reports -> pro_results | **API-21, 22, 26, 27, 28, 30** |
| **D2 &lt;-> D4 & D1 (IR Receipt & Alokasi FIFO SO)** | ir_receipts / ir_receipt_items -> inspection_reports, ir_hold_resolutions, sales_orders (nullable untuk kelebihan bebas); batches.pro_id -> production_orders | **API-13, 24, 25, 31** |
| **D2 &lt;-> D1 (Return Receipt & Progres SO)** | return_receipts / return_receipt_items -> sales_returns, sales_return_items; adjustProgress DECREASE & updateStatus | **API-05, API-06, API-07, API-17** |
| **D2 &lt;-> D4 & D1 (Picking DO, Saldo & Disposisi Reject)** | do_dispatch_allocations -> delivery_orders, delivery_order_items, sales_orders; reject_dispositions -> batches; delivery_orders -> sales_orders, sales_returns | **API-04, 05, 14, 15, 18, 32, 33** |
