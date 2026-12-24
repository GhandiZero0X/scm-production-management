<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Services\MasterDataExportService;
use Modules\Core\Traits\ApiResponseTrait;
use Throwable;

class MasterDataExportController extends BaseController
{
    use ApiResponseTrait;

    private MasterDataExportService $exportService;

    public function __construct(?MasterDataExportService $exportService = null)
    {
        $this->exportService = $exportService ?? Services::masterDataExport();
    }

    public function export(string $type): ResponseInterface
    {
        $format = trim((string) ($this->request->getGet('format') ?? 'xlsx'));

        return $this->runExport($type, $format);
    }

    public function exportWithFormat(string $type, string $format): ResponseInterface
    {
        return $this->runExport($type, $format);
    }

    private function runExport(string $type, string $format): ResponseInterface
    {
        $query = $this->request->getGet();
        $filters = is_array($query) ? $query : [];
        unset($filters['format']);

        $actor = [
            'user_id'        => session()->get('user_id') !== null ? (int) session()->get('user_id') : null,
            'actor_username' => session()->get('username') !== null ? (string) session()->get('username') : null,
            'role_code'      => (string) (session()->get('role_code') ?? ''),
            'ip_address'     => $this->request->getIPAddress(),
        ];

        try {
            $result = $this->exportService->export($type, $format, $filters, $actor);

            $disposition = ($result['mime'] === 'application/pdf') ? 'inline' : 'attachment';

            return $this->response
                ->setStatusCode(200)
                ->setHeader('Content-Type', $result['mime'])
                ->setHeader('Content-Disposition', $disposition . '; filename="' . $result['filename'] . '"')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->setBody($result['content']);
        } catch (DomainValidationException $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            if ($e->getHttpStatus() === 403) {
                $escapedMsg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
                $html = <<<HTML
                <!DOCTYPE html>
                <html lang="id">
                <head><meta charset="UTF-8"><title>403 Akses Ditolak</title></head>
                <body style="font-family:sans-serif;padding:40px;color:#2B2622;">
                  <h1>403 — Akses Ditolak</h1>
                  <p>{$escapedMsg}</p>
                </body>
                </html>
                HTML;

                return $this->response
                    ->setStatusCode(403)
                    ->setContentType('text/html', 'utf-8')
                    ->setBody($html);
            }

            return redirect()->back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->back()->with('error', 'Gagal membuat berkas ekspor. Silakan coba kembali.');
        }
    }

    private function wantsJson(): bool
    {
        $path = trim($this->request->getUri()->getPath(), '/');
        if (str_starts_with($path, 'api/v1/') || str_starts_with($path, 'index.php/api/v1/')) {
            return true;
        }

        if ($this->request->isAJAX()) {
            return true;
        }

        return str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
    }
}
