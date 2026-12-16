<?php

namespace Modules\Core\Services;

use Config\Database;
use App\Contracts\Admin\AuditLogContractInterface;

class AuditLogService implements AuditLogContractInterface
{
    public function record(array $entry): void
    {
        $db      = Database::connect();
        $session = session();
        $request = service('request');

        $db->table('master_log_activities')->insert([
            'event_category'  => $entry['event_category'] ?? 'MASTER',
            'domain_code'     => $entry['domain_code'] ?? 'SYS',
            'action'          => $entry['action'],
            'status'          => $entry['status'] ?? 'SUCCESS',
            'entity_type'     => $entry['entity_type'],
            'entity_id'       => $entry['entity_id'] ?? null,
            'entity_label'    => $entry['entity_label'],
            'document_number' => $entry['document_number'] ?? null,
            'parent_spbb_id'  => $entry['parent_spbb_id'] ?? null,
            'old_values'      => isset($entry['old_values']) ? json_encode($entry['old_values']) : null,
            'new_values'      => isset($entry['new_values']) ? json_encode($entry['new_values']) : null,
            'payload'         => json_encode($entry['payload'] ?? []),
            'source'          => $entry['source'] ?? 'app',
            'user_id'         => $entry['user_id'] ?? $session->get('user_id'),
            'actor_username'  => $entry['actor_username'] ?? $session->get('username'),
            'role_code'       => $entry['role_code'] ?? $session->get('role_code'),
            'ip_address'      => $entry['ip_address'] ?? $this->resolveRealIp($request),
            'user_agent'      => substr((string) $request->getUserAgent(), 0, 255),
        ]);
    }

    private function resolveRealIp(mixed $request): string
    {
        $candidates = [];
        if (method_exists($request, 'getServer')) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $header) {
                $val = (string) $request->getServer($header);
                if ($val !== '') {
                    foreach (explode(',', $val) as $part) {
                        $candidates[] = trim($part);
                    }
                }
            }
        }
        if (method_exists($request, 'getIPAddress')) {
            $candidates[] = (string) $request->getIPAddress();
        }

        foreach ($candidates as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) && ! in_array($ip, ['127.0.0.1', '::1', '0.0.0.0'], true)) {
                return substr($ip, 0, 45);
            }
        }

        $hostIp = gethostbyname((string) gethostname());
        if (filter_var($hostIp, FILTER_VALIDATE_IP) && $hostIp !== '127.0.0.1') {
            return substr($hostIp, 0, 45);
        }

        return substr((string) ($candidates[0] ?? '127.0.0.1'), 0, 45);
    }
}
