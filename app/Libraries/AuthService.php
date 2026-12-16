<?php

namespace App\Libraries;

use App\Models\Core\EmailOtpModel;
use App\Models\Core\MasterLogActivityModel;
use App\Models\Core\PermissionModel;
use App\Models\Core\UserAuthTokenModel;
use App\Models\Core\UserRecoveryCodeModel;
use Config\Services;

class AuthService
{
    public function __construct(
        private EmailOtpModel $otp = new EmailOtpModel(),
        private UserAuthTokenModel $tokens = new UserAuthTokenModel(),
        private UserRecoveryCodeModel $recoveryCodes = new UserRecoveryCodeModel(),
        private MasterLogActivityModel $logs = new MasterLogActivityModel(),
        private PermissionModel $permissions = new PermissionModel(),
    ) {
    }

    public function permissionsForRole(int $roleId): array
    {
        return $this->permissions->codesForRole($roleId);
    }

    public function lastOtp(int $userId): ?array
    {
        return $this->otp->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')->first();
    }

    public function sendOtp(array $user): void
    {
        $now = date('Y-m-d H:i:sP');
        $this->otp->where('user_id', $user['id'])
            ->where('used_at', null)
            ->set(['used_at' => $now])->update();

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->otp->insert([
            'user_id' => $user['id'],
            'otp_hash' => password_hash($code, PASSWORD_BCRYPT),
            'expires_at' => date('Y-m-d H:i:sP', time() + 300),
            'used_at' => null,
            'created_at' => $now,
        ]);

        $this->sendMail(
            $user['email'],
            'Kode OTP Login SCM PT Jatim Food Nusantara',
            "Halo {$user['full_name']},\n\nKode OTP login Anda: {$code}\nKode berlaku 5 menit dan hanya bisa dipakai sekali.\n\nAbaikan email ini bila Anda tidak sedang masuk ke sistem.",
            'Kode OTP login untuk ' . $user['email'] . ': ' . $code
        );
    }

    public function verifyOtp(int $userId, string $code): bool
    {
        $row = $this->otp->where('user_id', $userId)
            ->where('used_at', null)
            ->where('expires_at >', date('Y-m-d H:i:sP'))
            ->orderBy('created_at', 'DESC')->first();

        if ($row === null || ! password_verify($code, $row['otp_hash'])) {
            return false;
        }
        $this->otp->update($row['id'], ['used_at' => date('Y-m-d H:i:sP')]);

        return true;
    }

    public function createRecoveryCode(int $userId): string
    {
        $code = 'JFN-' . strtoupper(bin2hex(random_bytes(3))) . '-' . strtoupper(bin2hex(random_bytes(3)));
        $this->recoveryCodes->insert([
            'user_id' => $userId,
            'code_hash' => password_hash($code, PASSWORD_BCRYPT),
            'used_at' => null,
            'created_at' => date('Y-m-d H:i:sP'),
        ]);

        return $code;
    }

    public function verifyRecoveryCode(int $userId, string $code): bool
    {
        $rows = $this->recoveryCodes->where('user_id', $userId)
            ->where('used_at', null)->findAll();

        foreach ($rows as $row) {
            if (password_verify($code, $row['code_hash'])) {
                $this->recoveryCodes->update($row['id'], ['used_at' => date('Y-m-d H:i:sP')]);
                return true;
            }
        }

        return false;
    }

    public function createToken(int $userId, string $type, int $ttl): string
    {
        $secret = bin2hex(random_bytes(32));
        $this->tokens->insert([
            'user_id' => $userId,
            'token_type' => $type,
            'token_hash' => hash('sha256', $secret),
            'expires_at' => date('Y-m-d H:i:sP', time() + $ttl),
            'used_at' => null,
            'revoked_at' => null,
            'created_at' => date('Y-m-d H:i:sP'),
        ]);

        return $this->tokens->getInsertID() . '.' . $secret;
    }

    public function findToken(string $token, string $type): ?array
    {
        if (! preg_match('/^(\d+)\.([a-f0-9]{64})$/', $token, $matches)) {
            return null;
        }
        $row = $this->tokens->where('id', (int) $matches[1])
            ->where('token_type', $type)
            ->where('used_at', null)
            ->where('revoked_at', null)
            ->where('expires_at >', date('Y-m-d H:i:sP'))
            ->first();

        if ($row === null || ! hash_equals($row['token_hash'], hash('sha256', $matches[2]))) {
            return null;
        }

        return $row;
    }

    public function markTokenUsed(int $tokenId): void
    {
        $this->tokens->update($tokenId, ['used_at' => date('Y-m-d H:i:sP')]);
    }

    public function revokeToken(int $tokenId): void
    {
        $this->tokens->update($tokenId, ['revoked_at' => date('Y-m-d H:i:sP')]);
    }

    public function revokeTokens(int $userId, string $type): void
    {
        $this->tokens->where('user_id', $userId)
            ->where('token_type', $type)
            ->where('revoked_at', null)
            ->set(['revoked_at' => date('Y-m-d H:i:sP')])->update();
    }

    public function sendMail(string $to, string $subject, string $body, string $logFallback): void
    {
        $emailConfig = config('Email');
        $configured = $emailConfig->fromEmail !== ''
            && ($emailConfig->protocol !== 'smtp' || $emailConfig->SMTPHost !== '');

        if ($configured) {
            $email = Services::email();
            $email->setFrom($emailConfig->fromEmail, $emailConfig->fromName ?: 'PT Jatim Food Nusantara');
            $email->setTo($to);
            $email->setSubject($subject);
            $email->setMessage($body);
            if ($email->send()) {
                return;
            }
            log_message('error', 'Email auth gagal dikirim ke {to}', ['to' => $to]);
        }

        if (ENVIRONMENT !== 'production') {
            log_message('info', '[AUTH LOKAL] {message}', ['message' => $logFallback]);
        }
    }

    public function domainForRole(string $roleCode): string
    {
        return match ($roleCode) {
            'sales', 'manager_so' => 'D1',
            'warehouse' => 'D2',
            'ppic_manager', 'production' => 'D3',
            'qc_inspector', 'logistics' => 'D4',
            default => 'SYS',
        };
    }

    public function log(string $action, string $status, ?array $user, string $label, string $ip, string $userAgent): void
    {
        try {
            $this->logs->insert([
                'event_category' => 'AUTH',
                'domain_code' => $user ? $this->domainForRole($user['role_code'] ?? '') : 'SYS',
                'action' => $action,
                'status' => $status,
                'entity_type' => 'users',
                'entity_id' => $user['id'] ?? null,
                'entity_label' => $label,
                'document_number' => null,
                'parent_spbb_id' => null,
                'old_values' => null,
                'new_values' => null,
                'payload' => json_encode(['source' => 'auth']),
                'source' => 'app',
                'user_id' => $user['id'] ?? null,
                'actor_username' => $user['username'] ?? null,
                'role_code' => $user['role_code'] ?? null,
                'ip_address' => $ip,
                'user_agent' => substr($userAgent, 0, 255),
                'created_at' => date('Y-m-d H:i:sP'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Log activity auth gagal: {message}', ['message' => $e->getMessage()]);
        }
    }
}
