<?php

namespace Modules\Core\Services;

use Config\Database;
use Modules\Core\Contracts\AuditLogContractInterface;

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
            'ip_address'      => $request->getIPAddress(),
            'user_agent'      => substr((string) $request->getUserAgent(), 0, 255),
        ]);
    }
}
