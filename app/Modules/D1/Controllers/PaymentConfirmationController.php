<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Modules\D1\Services\PaymentConfirmationService;

class PaymentConfirmationController extends BaseController
{
    public function __construct(
        private readonly PaymentConfirmationService $service = new PaymentConfirmationService()
    ) {}

    public function confirmOrderDp(int $soId)
    {
        $role = strtolower(trim((string) session()->get('role_code')));
        if ($role !== 'sales') {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Konfirmasi DP hanya dapat dilakukan oleh Sales Staff.');
        }

        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            $file    = $this->request->getFile('proof_file');
            $res     = $this->service->confirmOrderDp($soId, $this->request->getPost(), $file, $actorId, $role);
            $dpFmt   = number_format((float) $res['total_dp'], 0, ',', '.');

            return redirect()->to(site_url('sales/orders/' . $soId))
                ->with('success', "DP berhasil dikonfirmasi. Total DP terkonfirmasi untuk SO ini: Rp {$dpFmt}.");
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function confirmDoPayment(int $doId)
    {
        $role = strtolower(trim((string) session()->get('role_code')));
        if ($role !== 'sales') {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Konfirmasi pelunasan DO hanya dapat dilakukan oleh Sales Staff.');
        }

        $returnSoId = (int) ($this->request->getPost('return_so_id') ?? 0);
        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            $file    = $this->request->getFile('proof_file');
            $this->service->confirmDoPayment($doId, $this->request->getPost(), $file, $actorId, $role);

            $redirectUrl = $returnSoId > 0 ? site_url('sales/orders/' . $returnSoId) : site_url('logistics/delivery-orders');
            return redirect()->to($redirectUrl)
                ->with('success', 'Pelunasan DO berhasil dikonfirmasi (LUNAS). Limit kredit tersedia telah diperbarui.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function refundOrderDp(int $soId)
    {
        $role = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($role, ['sales', 'manager_sales', 'manajemen'], true)) {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Anda tidak memiliki hak akses untuk refund DP.');
        }

        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            $notes   = trim((string) ($this->request->getPost('refund_notes') ?? ''));
            $count   = $this->service->refundOrderDp($soId, $notes, $actorId, $role);

            return redirect()->to(site_url('sales/orders/' . $soId))
                ->with('success', $count > 0 ? "DP ({$count} pembayaran) telah ditandai REFUNDED." : 'Tidak ada DP aktif untuk direfund.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function downloadProof(int $paymentId)
    {
        $role = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($role, ['sales', 'manager_sales', 'manajemen', 'admin_master'], true)) {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Anda tidak berhak membuka bukti transfer ini.');
        }

        try {
            $data   = $this->service->getProofFile($paymentId);
            $record = $data['record'];
            $path   = $data['full_path'];
            $mime   = (string) ($record['proof_mime_type'] ?? 'application/octet-stream');
            $name   = (string) ($record['proof_original_name'] ?? ('bukti_' . $paymentId));

            return $this->response
                ->setHeader('Content-Type', $mime)
                ->setHeader('Content-Disposition', 'inline; filename="' . addslashes(basename($name)) . '"')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setBody((string) file_get_contents($path));
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(404)->setBody($e->getMessage());
        }
    }
}
