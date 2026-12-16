<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\D3\BomHeaderModel;
use App\Models\D3\ItemStandardCostModel;
use App\Models\D3\ProductionOrderModel;
use App\Models\D3\ProResultModel;
use App\Models\D3\WorkOrderModel;
use Throwable;

class RoleDashboardService
{
    private array $definitions = [
        'admin_master' => [
            'slug' => 'admin', 'label' => 'Admin Master Data', 'domain' => 'SYS',
            'description' => 'Mengelola akun pengguna, hak akses, dan master data sistem.',
            'menus' => [
                ['User dan Level RBAC', 'Kelola akun, role, dan permission pengguna.', 'Kelola', 'admin/users'],
                ['Master Satuan dan Konversi Jual', 'Satuan dasar dan konversi PCS, Pack, Dus, Karton, Pallet.', 'Kelola', 'admin/units'],
                ['Master Customer dan Item', 'Data customer serta item barang jadi, bahan baku, dan jasa.', 'Kelola', 'admin/items'],
                ['Warehouse, Location, dan Parameter QC', 'Master gudang, lokasi, dan parameter inspeksi.', 'Kelola', 'master/warehouses'],
                ['Master Log Activity', 'Pantau catatan aktivitas sistem.', 'Lihat', 'admin/logs'],
            ],
        ],
        'sales' => [
            'slug' => 'sales', 'label' => 'Sales Staff', 'domain' => 'D1',
            'description' => 'Membuat Sales Order, mengajukan retur, dan memantau pemenuhan pesanan.',
            'menus' => [
                ['Sales Order', 'Buat dan ajukan SO Reguler atau SO Reject.', 'Buat dan ubah'],
                ['Retur Penjualan', 'Ajukan retur berdasarkan DO yang sudah diterima customer.', 'Buat dan pantau'],
                ['Status dan Pemenuhan SO', 'Pantau status pesanan sampai terkirim.', 'Lihat dan ekspor'],
                ['Laporan Penjualan', 'Lihat dan ekspor laporan penjualan.', 'Lihat dan ekspor'],
            ],
        ],
        'manager_so' => [
            'slug' => 'manager-so', 'label' => 'Manager SO', 'domain' => 'D1',
            'description' => 'Menyetujui Sales Order dan retur defect, lalu memantau laba rugi.',
            'menus' => [
                ['Approval Sales Order', 'Setujui SO atau kembalikan untuk revisi.', 'Setujui atau kembalikan'],
                ['Approval Retur Defect', 'Setujui retur yang sudah terverifikasi defect.', 'Setujui atau kembalikan'],
                ['Status dan Pemenuhan SO', 'Pantau pemenuhan pesanan customer.', 'Lihat dan ekspor'],
                ['Laporan Laba Rugi', 'Pantau penjualan, HPP, dan laba rugi.', 'Lihat dan ekspor'],
                ['Master Log Activity', 'Pantau catatan aktivitas terkait persetujuan.', 'Lihat', 'audit/logs'],
            ],
        ],
        'ppic_manager' => [
            'slug' => 'ppic', 'label' => 'PPIC Manager', 'domain' => 'D3',
            'description' => 'Mengelola Master BOM dan harga standar, lalu memantau PRO, WO, QC, dan HPP.',
            'menus' => [
                ['Master BOM', 'Kelola takaran bahan dan jasa. Takaran bahan sudah dilebihkan sebagai cadangan.', 'Tambah, ubah, lihat', 'production/bom'],
                ['Master Harga Standar Item', 'Kelola harga standar bahan, jasa, dan bahan QC.', 'Tambah, ubah, lihat', 'master/standard-costs'],
                ['Pantau PRO dan Work Order', 'Lihat PRO, WO, status QC, Pending Material, dan Rework.', 'Hanya lihat'],
                ['Laporan Produksi dan HPP', 'Pantau hasil produksi, pemakaian bahan, dan HPP.', 'Lihat dan ekspor'],
                ['Notifikasi Produksi', 'Pending material dan pengecualian SPBB lanjutan.', 'Lihat'],
            ],
        ],
        'production' => [
            'slug' => 'production', 'label' => 'Production Staff', 'domain' => 'D3',
            'description' => 'Membuat PRO, menjalankan Work Order, dan mencatat hasil produksi.',
            'menus' => [
                ['Production Order', 'Buat PRO tunggal, konsolidasi SO, dan tambahan retur.', 'Buat, ubah, lihat'],
                ['Work Order', 'Rilis dan eksekusi WO L1, L2, L3, WO-QC, termasuk Rework.', 'Eksekusi'],
                ['SPBB Lanjutan', 'Ajukan hanya bila bahan yang sudah dilebihkan habis, wajib alasan.', 'Ajukan pengecualian'],
                ['PRO Result dan HPP', 'Input hasil produksi dan rekap HPP sesudah QC lulus.', 'Input dan lihat'],
                ['Master BOM dan Harga Standar', 'Lihat takaran dan harga yang dipakai produksi.', 'Hanya lihat', 'production/bom'],
            ],
        ],
        'warehouse' => [
            'slug' => 'warehouse', 'label' => 'Warehouse Staff', 'domain' => 'D2',
            'description' => 'Mengelola penerimaan, stok, pengeluaran bahan, dan barang keluar.',
            'menus' => [
                ['Receiving Bahan Baku', 'Terima bahan baku dengan batch dan tanggal kedaluwarsa.', 'Posting'],
                ['SPBB FEFO', 'Keluarkan bahan ke gudang produksi berdasarkan FEFO.', 'Posting'],
                ['IR dan Return Receipt', 'Catat hasil inspeksi dan penerimaan retur.', 'Posting'],
                ['Kartu Stok dan Umur Batch', 'Pantau saldo, batch, dan bahan mendekati kedaluwarsa.', 'Lihat dan ekspor', 'warehouse/stock-card'],
                ['Barang Keluar DO', 'Picking dan pengeluaran barang jadi untuk pengiriman.', 'Posting'],
            ],
        ],
        'qc_inspector' => [
            'slug' => 'qc', 'label' => 'QC Inspector', 'domain' => 'D4',
            'description' => 'Melakukan inspeksi QC lini, IR akhir, hold, dan disposisi reject.',
            'menus' => [
                ['Master Parameter QC', 'Kelola parameter inspeksi tiap lini.', 'Kelola', 'qc/parameters'],
                ['Kebutuhan Inspeksi WO-QC', 'Pantau kebutuhan barang untuk inspeksi.', 'Lihat dan inspeksi'],
                ['Inspeksi QC Lini WO', 'Inspeksi WO L1, L2, L3, dan WO-QC.', 'Inspeksi'],
                ['Inspection Report', 'Catat hasil akhir Accepted, Hold, dan Rejected.', 'Inspeksi'],
                ['Hold, Reject, dan IR Retur', 'Tangani hold, disposisi reject, dan verifikasi retur.', 'Inspeksi dan disposisi'],
            ],
        ],
        'logistics' => [
            'slug' => 'logistics', 'label' => 'Logistics Staff', 'domain' => 'D4',
            'description' => 'Menerbitkan Delivery Order dan mengonfirmasi barang diterima customer.',
            'menus' => [
                ['Delivery Order', 'Terbitkan DO Reguler, DO Pengganti, dan DO Reject.', 'Buat dan pantau'],
                ['Barang Keluar DO', 'Pantau picking dan pengeluaran barang dari gudang.', 'Lihat'],
                ['Sales Order', 'Lihat pesanan yang siap dikirim.', 'Hanya lihat'],
            ],
        ],
        'manajemen' => [
            'slug' => 'manajemen', 'label' => 'Manajemen / Pimpinan', 'domain' => 'SYS',
            'description' => 'Memantau ringkasan penjualan, produksi, HPP, dan laba rugi.',
            'menus' => [
                ['Laporan Penjualan', 'Pantau hasil penjualan perusahaan.', 'Lihat dan ekspor'],
                ['Status dan Pemenuhan SO', 'Pantau pemenuhan pesanan customer.', 'Lihat dan ekspor'],
                ['Laporan Produksi dan HPP', 'Pantau produksi dan biaya pokok.', 'Lihat dan ekspor'],
                ['Laporan Laba Rugi', 'Pantau laba rugi perusahaan.', 'Lihat dan ekspor'],
                ['Master Log Activity', 'Pantau catatan aktivitas sistem.', 'Lihat', 'audit/logs'],
            ],
        ],
    ];

    public function definitionForRole(?string $roleCode): ?array
    {
        return $this->definitions[$roleCode ?? ''] ?? null;
    }

    public function pathForRole(?string $roleCode): string
    {
        $definition = $this->definitionForRole($roleCode);

        return $definition === null ? 'login' : 'dashboard/' . $definition['slug'];
    }

    public function urlForRole(?string $roleCode): string
    {
        return site_url($this->pathForRole($roleCode));
    }

    public function roleForSlug(string $slug): ?string
    {
        foreach ($this->definitions as $roleCode => $definition) {
            if ($definition['slug'] === $slug) {
                return $roleCode;
            }
        }

        return null;
    }

    public function metricsForRole(?string $roleCode): array
    {
        try {
            if ($roleCode === 'ppic_manager') {
                return [
                    ['label' => 'Production Order', 'value' => (new ProductionOrderModel())->countAllResults(), 'caption' => 'Semua PRO tercatat', 'tone' => 'gold'],
                    ['label' => 'WO Pending Material', 'value' => (new WorkOrderModel())->where('status', 'Pending Material')->countAllResults(), 'caption' => 'Menunggu bahan tersedia', 'tone' => 'amber'],
                    ['label' => 'WO Rework', 'value' => (new WorkOrderModel())->where('status', 'Rework')->countAllResults(), 'caption' => 'Perbaikan sesudah QC tidak lulus', 'tone' => 'red'],
                    ['label' => 'Master BOM Aktif', 'value' => (new BomHeaderModel())->where('is_active', true)->countAllResults(), 'caption' => (new ItemStandardCostModel())->where('is_active', true)->countAllResults() . ' harga standar aktif', 'tone' => 'green'],
                ];
            }

            if ($roleCode === 'production') {
                return [
                    ['label' => 'PRO Berjalan', 'value' => (new ProductionOrderModel())->where('status', 'In Progress')->countAllResults(), 'caption' => 'Production Order aktif', 'tone' => 'gold'],
                    ['label' => 'WO Berjalan', 'value' => (new WorkOrderModel())->where('status', 'In Progress')->countAllResults(), 'caption' => 'Sedang dieksekusi', 'tone' => 'blue'],
                    ['label' => 'WO Rework', 'value' => (new WorkOrderModel())->where('status', 'Rework')->countAllResults(), 'caption' => 'Perlu diperbaiki lalu inspeksi ulang', 'tone' => 'red'],
                    ['label' => 'PRO Result', 'value' => (new ProResultModel())->countAllResults(), 'caption' => 'Hasil produksi tercatat', 'tone' => 'green'],
                ];
            }
        } catch (Throwable) {
            return [];
        }

        return [];
    }
}
