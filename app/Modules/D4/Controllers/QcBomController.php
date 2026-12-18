<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Services;

class QcBomController extends BaseController
{
    private PpicMasterService $bomService;

    public function __construct()
    {
        $this->bomService = Services::ppicMaster();
    }

    public function index(): string
    {
        $filters = [
            'q'       => trim((string) ($this->request->getGet('q') ?? '')),
            'status'  => trim((string) ($this->request->getGet('status') ?? '')),
            'version' => trim((string) ($this->request->getGet('version') ?? '')),
        ];

        $result = $this->bomService->listBom($filters, 1, 10, true);
        $actor  = $this->resolveActor();

        return view('qc/bom/index', [
            'title'       => 'Master BOM (Isi L4) — QC',
            'pageTitle'   => 'Master BOM (Isi Level 4 QC)',
            'breadcrumbs' => [
                ['label' => 'D4 · Quality & Logistics', 'url' => null],
                ['label' => 'Master BOM (Isi L4)', 'url' => null],
            ],
            'domainCode'  => 'D4',
            'activeMenu'  => 'qc_bom',
            'roleCode'    => $actor['role_code'],
            'userName'    => $actor['full_name'],
            'canQcBom'    => $this->canQcBom($actor['role_code']),
            'filters'     => $filters,
            'versions'    => $this->bomService->bomVersions(),
            'result'      => $result,
        ]);
    }

    public function detail(int $id): string
    {
        $qty    = (string) ($this->request->getGet('qty') ?: '1.0000');
        $detail = $this->bomService->bomDetail($id, $qty);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $qcConsumables = array_values(array_filter(
            $this->bomService->bomComponentItems(),
            static fn (array $item): bool => ($item['item_type'] ?? '') === 'QC_CONSUMABLE'
        ));

        $actor = $this->resolveActor();

        return view('qc/bom/detail', [
            'title'         => 'Detail Master BOM (Isi L4) — QC',
            'pageTitle'     => 'Detail Master BOM (Isi L4)',
            'breadcrumbs'   => [
                ['label' => 'D4 · Quality & Logistics', 'url' => null],
                ['label' => 'Master BOM (Isi L4)', 'url' => site_url('qc/bom')],
                ['label' => (string) ($detail['item_code'] ?? 'Detail'), 'url' => null],
            ],
            'domainCode'    => 'D4',
            'activeMenu'    => 'qc_bom',
            'roleCode'      => $actor['role_code'],
            'userName'      => $actor['full_name'],
            'canQcBom'      => $this->canQcBom($actor['role_code']),
            'detail'        => $detail,
            'qcConsumables' => $qcConsumables,
            'errors'        => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function saveQcItems(int $id): RedirectResponse
    {
        $actor = $this->resolveActor();
        if (! $this->canQcBom($actor['role_code'])) {
            return redirect()->to(site_url('qc/bom/' . $id))->with('error', 'Akses ditolak. Hanya QC Inspector yang dapat mengisi kebutuhan Level 4.');
        }

        try {
            $detail = $this->bomService->saveBomQcItems(
                $id,
                (array) ($this->request->getPost('items') ?? []),
                true,
                [
                    'id'        => (int) $actor['user_id'],
                    'username'  => (string) (session('username') ?? ''),
                    'full_name' => (string) $actor['full_name'],
                    'role_code' => (string) $actor['role_code'],
                ],
                'web'
            );

            return redirect()
                ->to(site_url('qc/bom'))
                ->with('success', 'Kebutuhan consumable Level 4 (WO-QC) berhasil disimpan dan Master BOM diaktifkan.');
        } catch (DomainValidationException $e) {
            return redirect()
                ->to(site_url('qc/bom/' . $id))
                ->withInput()
                ->with('errors', [$e->getMessage()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveActor(): array
    {
        return [
            'user_id'   => (int) (session('user_id') ?? 7),
            'full_name' => (string) (session('full_name') ?? 'Rina QC'),
            'role_code' => (string) (session('role_code') ?? 'qc_inspector'),
        ];
    }

    private function canQcBom(string $roleCode): bool
    {
        return strtolower(trim($roleCode)) === 'qc_inspector';
    }
}
