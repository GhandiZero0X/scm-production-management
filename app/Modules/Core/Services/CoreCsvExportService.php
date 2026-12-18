<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Traits\CsvSanitizerTrait;

class CoreCsvExportService
{
    use CsvSanitizerTrait;

    private AuditLogServiceInterface $audit;

    public function __construct(?AuditLogServiceInterface $audit = null)
    {
        $this->audit = $audit ?? Services::auditLog();
    }

    /**
     * @param list<string>              $headers
     * @param list<list<mixed>>         $rows
     * @param array<string, mixed>|null $actor
     * @param array<string, mixed>      $extraPayload
     *
     * @return array{filename: string, content: string}
     */
    public function buildCsv(
        string $entityType,
        string $entityLabel,
        string $filenamePrefix,
        array $headers,
        array $rows,
        ?array $actor = null,
        array $extraPayload = []
    ): array {
        if ($rows === []) {
            throw DomainValidationException::unprocessable(
                'VAL-126',
                'Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.'
            );
        }

        if (count($rows) > 10000) {
            throw DomainValidationException::unprocessable(
                'VAL-127',
                'Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.'
            );
        }

        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new DomainValidationException('VAL-129', 'Gagal membuat berkas ekspor. Silakan coba kembali.', 500);
        }

        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headers);

        foreach ($rows as $row) {
            $sanitized = [];
            foreach ($row as $cell) {
                if (is_int($cell)) {
                    $sanitized[] = $cell;
                } else {
                    $sanitized[] = $this->sanitizeCsvValue($cell);
                }
            }
            fputcsv($stream, $sanitized);
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        if ($content === false) {
            throw new DomainValidationException('VAL-129', 'Gagal membuat berkas ekspor. Silakan coba kembali.', 500);
        }

        $userId   = $actor['user_id'] ?? null;
        $username = $actor['actor_username'] ?? null;
        $roleCode = $actor['role_code'] ?? null;

        if ($userId === null) {
            try {
                $session  = session();
                $userId   = $session->get('user_id');
                $username = $session->get('username');
                $roleCode = $session->get('role_code');
            } catch (\Throwable) {
                // CLI or isolated test context
            }
        }

        $this->audit->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => $entityType,
            'entity_label'   => $entityLabel,
            'user_id'        => $userId,
            'actor_username' => $username,
            'role_code'      => $roleCode,
            'payload'        => array_merge(['format' => 'CSV', 'row_count' => count($rows)], $extraPayload),
        ]);

        return [
            'filename' => $filenamePrefix . '_' . \App\Libraries\AppClock::fileTimestampWib() . '.csv',
            'content'  => $content,
        ];
    }
}
