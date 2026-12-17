<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Services;
use Modules\Core\Services\AuthService as CoreAuthService;

/**
 * Thin backward-compatible wrapper delegating to Modules\Core\Services\AuthService.
 */
class AuthService
{
    private CoreAuthService $core;

    public function __construct(?CoreAuthService $core = null)
    {
        $this->core = $core ?? Services::authService();
    }

    public function domainForRole(string $roleCode): string
    {
        return $this->core->domainForRole($roleCode);
    }

    public function maskEmail(string $email): string
    {
        return $this->core->maskEmail($email);
    }

    /**
     * @param array<string, mixed>|null $user
     */
    public function log(string $action, string $status, ?array $user, string $label, string $ip, string $userAgent): void
    {
        try {
            $userId   = isset($user['id']) && (int) $user['id'] > 0 ? (int) $user['id'] : null;
            $roleCode = isset($user['role_code']) && trim((string) $user['role_code']) !== '' ? (string) $user['role_code'] : null;

            Services::auditLog()->record([
                'event_category' => 'AUTH',
                'domain_code'    => 'SYS',
                'action'         => $action,
                'status'         => $status,
                'entity_type'    => 'users',
                'entity_id'      => $userId,
                'entity_label'   => $label !== '' ? $label : 'auth',
                'payload'        => ['source' => 'auth'],
                'source'         => 'app',
                'user_id'        => $userId,
                'actor_username' => $user['username'] ?? null,
                'role_code'      => $roleCode,
                'ip_address'     => $ip,
                'user_agent'     => substr($userAgent, 0, 255),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Log activity auth gagal: {message}', ['message' => $e->getMessage()]);
        }
    }
}
