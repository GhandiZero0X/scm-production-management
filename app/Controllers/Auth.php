<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Services;

class Auth extends BaseController
{
    private UserModel $users;
    private AuthService $auth;

    public function __construct()
    {
        $this->users = new UserModel();
        $this->auth = new AuthService();
    }

    public function login()
    {
        if (session()->get('user_id')) {
            return redirect()->to(site_url('dashboard'));
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->attemptLogin();
        }

        return view('auth/login', [
            'title' => 'Masuk - PT Jatim Food Nusantara',
            'error' => session()->getFlashdata('error'),
            'success' => session()->getFlashdata('success'),
            'oldIdentity' => session()->getFlashdata('old_identity') ?? '',
        ]);
    }

    private function attemptLogin(): RedirectResponse
    {
        $identity = trim((string) $this->request->getPost('identity'));
        $password = (string) $this->request->getPost('password');
        $remember = $this->request->getPost('remember') === '1';

        if ($identity === '' || $password === '' || strlen($identity) > 120) {
            return redirect()->back()->withInput()
                ->with('error', 'Username atau email dan kata sandi wajib diisi.');
        }

        $user = $this->users->findByUsernameOrEmail($identity);

        if ($user === null || ! $this->isActive($user) || ! password_verify($password, $user['password_hash'])) {
            if ($user !== null && $this->isActive($user)) {
                $this->registerFailedLogin($user);
            }
            $this->logActivity('LOGIN_FAILED', 'FAILED', $user, 'Login gagal');
            return redirect()->back()->withInput()
                ->with('old_identity', $identity)
                ->with('error', 'Username atau email atau kata sandi tidak sesuai.');
        }

        if ($this->isLocked($user)) {
            $this->logActivity('LOGIN_LOCKED', 'FAILED', $user, 'Login ditolak akun terkunci sementara');
            return redirect()->back()->withInput()
                ->with('old_identity', $identity)
                ->with('error', 'Akun terkunci sementara karena terlalu banyak percobaan. Coba lagi nanti atau hubungi Admin Master Data.');
        }

        return $this->startVerification($user, $remember);
    }

    private function startVerification(array $user, bool $remember = false): RedirectResponse
    {
        session()->regenerate(true);
        session()->set([
            'pending_user_id' => (int) $user['id'],
            'pending_since' => time(),
            'pending_remember' => $remember,
            'verify_attempts' => 0,
        ]);

        if (empty($user['pin_hash']) || empty($user['first_login_completed_at'])) {
            return redirect()->to(site_url('auth/create-pin'));
        }

        $this->auth->sendOtp($user);
        $this->logActivity('OTP_SENT', 'SUCCESS', $user, 'Kode OTP login dikirim');

        return redirect()->to(site_url('auth/verify'));
    }

    public function verify()
    {
        $user = $this->pendingUser();
        if ($user === null) {
            return redirect()->to(site_url('login'))->with('error', 'Sesi verifikasi berakhir. Silakan masuk lagi.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->attemptVerify($user);
        }

        $method = (string) ($this->request->getGet('method') ?? 'otp');
        if (! in_array($method, ['otp', 'pin', 'recovery'], true)) {
            $method = 'otp';
        }

        return view('auth/verify', [
            'title' => 'Verifikasi Login - PT Jatim Food Nusantara',
            'user' => $user,
            'method' => $method,
            'maskedEmail' => $this->maskEmail($user['email']),
            'error' => session()->getFlashdata('error'),
            'success' => session()->getFlashdata('success'),
        ]);
    }

    private function attemptVerify(array $user): RedirectResponse
    {
        $method = (string) $this->request->getPost('method');
        $code = trim((string) $this->request->getPost('code'));
        $attempts = (int) session()->get('verify_attempts');

        if ($attempts >= 5) {
            session()->remove(['pending_user_id', 'pending_since', 'pending_remember', 'verify_attempts']);
            $this->logActivity('VERIFY_LOCKED', 'FAILED', $user, 'Verifikasi login dihentikan batas percobaan');
            return redirect()->to(site_url('login'))
                ->with('error', 'Terlalu banyak percobaan verifikasi. Silakan masuk lagi.');
        }

        $valid = false;
        if ($method === 'otp' && preg_match('/^\d{6}$/', $code)) {
            $valid = $this->auth->verifyOtp((int) $user['id'], $code);
        } elseif ($method === 'pin' && preg_match('/^\d{6}$/', $code) && ! empty($user['pin_hash'])) {
            $valid = password_verify($code, $user['pin_hash']);
        } elseif ($method === 'recovery' && $code !== '') {
            $valid = $this->auth->verifyRecoveryCode((int) $user['id'], strtoupper($code));
        }

        if (! $valid) {
            session()->set('verify_attempts', $attempts + 1);
            $this->logActivity('VERIFY_FAILED', 'FAILED', $user, 'Verifikasi login gagal metode ' . $method);
            return redirect()->to(site_url('auth/verify?method=' . urlencode($method)))
                ->with('error', 'Kode verifikasi tidak sesuai atau sudah kedaluwarsa.');
        }

        $remember = (bool) session()->get('pending_remember');
        $response = $this->completeLogin($user, $remember);
        $this->logActivity('LOGIN_SUCCESS', 'SUCCESS', $user, 'Login berhasil metode ' . $method);

        return $response;
    }

    public function resendOtp(): RedirectResponse
    {
        $user = $this->pendingUser();
        if ($user === null) {
            return redirect()->to(site_url('login'))->with('error', 'Sesi verifikasi berakhir. Silakan masuk lagi.');
        }

        $last = $this->auth->lastOtp((int) $user['id']);

        if ($last && time() - strtotime($last['created_at']) < 60) {
            return redirect()->to(site_url('auth/verify'))
                ->with('error', 'Tunggu sebentar sebelum meminta kode baru.');
        }

        $this->auth->sendOtp($user);
        $this->logActivity('OTP_SENT', 'SUCCESS', $user, 'Kode OTP login dikirim');

        return redirect()->to(site_url('auth/verify'))
            ->with('success', 'Kode OTP baru sudah dikirim ke email Anda.');
    }

    public function createPin()
    {
        $user = $this->pendingUser();
        if ($user === null) {
            return redirect()->to(site_url('login'))->with('error', 'Sesi verifikasi berakhir. Silakan masuk lagi.');
        }

        if ($this->request->getMethod() === 'POST') {
            $pin = (string) $this->request->getPost('pin');
            $confirm = (string) $this->request->getPost('pin_confirm');

            if (! preg_match('/^\d{6}$/', $pin) || $pin !== $confirm) {
                return redirect()->back()->with('error', 'PIN harus 6 digit angka dan konfirmasi harus sama.');
            }
            if (in_array($pin, ['123456', '654321', '000000', '111111'], true)) {
                return redirect()->back()->with('error', 'PIN terlalu mudah ditebak. Pilih kombinasi lain.');
            }

            $now = date('Y-m-d H:i:sP');
            $this->users->update($user['id'], [
                'pin_hash' => password_hash($pin, PASSWORD_BCRYPT),
                'pin_set_at' => $now,
                'first_login_completed_at' => $now,
                'mfa_enabled' => true,
            ]);

            $recoveryCode = $this->auth->createRecoveryCode((int) $user['id']);

            $user = $this->users->findWithRole((int) $user['id']);
            $remember = (bool) session()->get('pending_remember');
            $this->completeLogin($user, $remember, false);
            session()->setTempdata('recovery_code', $recoveryCode, 600);
            $this->logActivity('PIN_CREATED', 'SUCCESS', $user, 'PIN sandi login pertama dibuat');

            return redirect()->to(site_url('auth/recovery-code'));
        }

        return view('auth/create_pin', [
            'title' => 'Buat PIN Sandi - PT Jatim Food Nusantara',
            'user' => $user,
            'error' => session()->getFlashdata('error'),
        ]);
    }

    public function recoveryCode()
    {
        if (! session()->get('user_id')) {
            return redirect()->to(site_url('login'));
        }
        $code = session()->getTempdata('recovery_code');
        if (! $code) {
            return redirect()->to(site_url('dashboard'));
        }
        session()->removeTempdata('recovery_code');

        return view('auth/recovery_code', [
            'title' => 'Kode Pemulihan - PT Jatim Food Nusantara',
            'recoveryCode' => $code,
        ]);
    }

    public function forgotPassword()
    {
        if ($this->request->getMethod() === 'POST') {
            $identity = trim((string) $this->request->getPost('identity'));
            $user = $identity !== '' ? $this->users->findByUsernameOrEmail($identity) : null;

            if ($user !== null && $this->isActive($user)) {
                $token = $this->auth->createToken((int) $user['id'], 'reset', 3600);
                $link = site_url('auth/reset-password/' . $token);
                $this->auth->sendMail(
                    $user['email'],
                    'Atur Ulang Kata Sandi SCM PT Jatim Food Nusantara',
                    "Halo {$user['full_name']},\n\nBuka tautan berikut untuk mengatur ulang kata sandi. Tautan berlaku 1 jam dan hanya bisa dipakai sekali.\n\n{$link}\n\nAbaikan email ini bila Anda tidak meminta atur ulang kata sandi.",
                    'Tautan reset kata sandi untuk ' . $user['email'] . ': ' . $link
                );
                $this->logActivity('PASSWORD_RESET_REQUESTED', 'SUCCESS', $user, 'Permintaan atur ulang kata sandi');
            }

            return redirect()->to(site_url('auth/forgot-password'))
                ->with('success', 'Bila akun ditemukan, tautan atur ulang kata sandi sudah dikirim ke email terdaftar.');
        }

        return view('auth/forgot_password', [
            'title' => 'Lupa Kata Sandi - PT Jatim Food Nusantara',
            'error' => session()->getFlashdata('error'),
            'success' => session()->getFlashdata('success'),
        ]);
    }

    public function resetPassword(string $token = '')
    {
        $row = $this->auth->findToken($token, 'reset');
        if ($row === null) {
            return view('auth/reset_password', [
                'title' => 'Atur Ulang Kata Sandi - PT Jatim Food Nusantara',
                'token' => '',
                'invalid' => true,
                'error' => 'Tautan atur ulang tidak berlaku atau sudah kedaluwarsa.',
            ]);
        }

        if ($this->request->getMethod() === 'POST') {
            $password = (string) $this->request->getPost('password');
            $confirm = (string) $this->request->getPost('password_confirm');

            if (strlen($password) < 10 || $password !== $confirm) {
                return redirect()->back()
                    ->with('error', 'Kata sandi baru minimal 10 karakter dan konfirmasi harus sama.');
            }

            $user = $this->users->findWithRole((int) $row['user_id']);
            $this->users->update($user['id'], [
                'password_hash' => password_hash($password, PASSWORD_BCRYPT),
                'failed_login_count' => 0,
                'locked_until' => null,
            ]);
            $this->auth->markTokenUsed((int) $row['id']);
            $this->auth->revokeTokens((int) $user['id'], 'remember');
            $this->logActivity('PASSWORD_RESET', 'SUCCESS', $user, 'Kata sandi diatur ulang');

            return redirect()->to(site_url('login'))
                ->with('success', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
        }

        return view('auth/reset_password', [
            'title' => 'Atur Ulang Kata Sandi - PT Jatim Food Nusantara',
            'token' => $token,
            'invalid' => false,
            'error' => session()->getFlashdata('error'),
        ]);
    }

    public function google()
    {
        $clientId = (string) env('GOOGLE_CLIENT_ID', '');
        $redirectUri = (string) env('GOOGLE_REDIRECT_URI', site_url('auth/google/callback'));

        if ($clientId === '' || (string) env('GOOGLE_CLIENT_SECRET', '') === '') {
            return redirect()->to(site_url('login'))
                ->with('error', 'Login Google belum dikonfigurasi. Hubungi Admin Master Data.');
        }

        $state = bin2hex(random_bytes(24));
        session()->set('google_state', $state);
        $params = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);

        return redirect()->to('https://accounts.google.com/o/oauth2/v2/auth?' . $params);
    }

    public function googleCallback()
    {
        $state = (string) $this->request->getGet('state');
        $code = (string) $this->request->getGet('code');
        $expected = (string) session()->get('google_state');
        session()->remove('google_state');

        if ($code === '' || $expected === '' || ! hash_equals($expected, $state)) {
            return redirect()->to(site_url('login'))->with('error', 'Login Google gagal. Silakan coba lagi.');
        }

        $client = Services::curlrequest(['timeout' => 15]);
        try {
            $tokenResponse = $client->post('https://oauth2.googleapis.com/token', [
                'form_params' => [
                    'code' => $code,
                    'client_id' => (string) env('GOOGLE_CLIENT_ID', ''),
                    'client_secret' => (string) env('GOOGLE_CLIENT_SECRET', ''),
                    'redirect_uri' => (string) env('GOOGLE_REDIRECT_URI', site_url('auth/google/callback')),
                    'grant_type' => 'authorization_code',
                ],
                'http_errors' => false,
            ]);
            $token = json_decode((string) $tokenResponse->getBody(), true);
            if (empty($token['access_token'])) {
                throw new \RuntimeException('Google token kosong');
            }

            $profileResponse = $client->get('https://openidconnect.googleapis.com/v1/userinfo', [
                'headers' => ['Authorization' => 'Bearer ' . $token['access_token']],
                'http_errors' => false,
            ]);
            $profile = json_decode((string) $profileResponse->getBody(), true);
        } catch (\Throwable $e) {
            log_message('error', 'Login Google gagal: {message}', ['message' => $e->getMessage()]);
            return redirect()->to(site_url('login'))->with('error', 'Login Google gagal. Silakan coba lagi.');
        }

        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        $verified = ($profile['email_verified'] ?? false) === true || ($profile['email_verified'] ?? '') === 'true';
        $user = $email !== '' ? $this->users->findByUsernameOrEmail($email) : null;

        if (! $verified || $user === null || ! $this->isActive($user) || strtolower($user['email']) !== $email) {
            $this->logActivity('GOOGLE_LOGIN_REJECTED', 'FAILED', $user, 'Login Google ditolak email tidak terdaftar');
            return redirect()->to(site_url('login'))
                ->with('error', 'Email Google belum terdaftar di sistem. Hubungi Admin Master Data.');
        }
        if ($this->isLocked($user)) {
            return redirect()->to(site_url('login'))
                ->with('error', 'Akun terkunci sementara. Hubungi Admin Master Data.');
        }

        $this->logActivity('GOOGLE_LOGIN', 'SUCCESS', $user, 'Login Google lolos, lanjut verifikasi OTP atau PIN');

        return $this->startVerification($user, false);
    }

    public function logout(): RedirectResponse
    {
        $userId = (int) session()->get('user_id');
        $user = $userId > 0 ? $this->users->findWithRole($userId) : null;

        $cookie = $this->request->getCookie('jfn_remember');
        if (is_string($cookie) && $cookie !== '') {
            $row = $this->auth->findToken($cookie, 'remember');
            if ($row !== null) {
                $this->auth->revokeToken((int) $row['id']);
            }
        }

        if ($user !== null) {
            $this->logActivity('LOGOUT', 'SUCCESS', $user, 'Logout');
        }
        session()->destroy();

        return redirect()->to(site_url('login'))
            ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
    }

    private function completeLogin(array $user, bool $remember, bool $redirect = true): RedirectResponse
    {
        $now = date('Y-m-d H:i:sP');
        $this->users->update($user['id'], [
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => $now,
            'mfa_enabled' => true,
        ]);

        session()->regenerate(true);
        session()->remove(['pending_user_id', 'pending_since', 'pending_remember', 'verify_attempts']);
        session()->set([
            'user_id' => (int) $user['id'],
            'full_name' => $user['full_name'],
            'username' => $user['username'],
            'email' => $user['email'],
            'role_code' => $user['role_code'],
            'role_name' => $user['role_name'],
            'domain_code' => $this->auth->domainForRole($user['role_code']),
            'permissions' => $this->auth->permissionsForRole((int) $user['role_id']),
            'last_activity' => time(),
        ]);

        $response = redirect()->to(site_url('dashboard'));
        if ($remember) {
            $token = $this->auth->createToken((int) $user['id'], 'remember', 30 * 24 * 3600);
            $response->setCookie(
                'jfn_remember', $token, 30 * 24 * 3600, '', '/', '',
                $this->isHttps(), true, 'Lax'
            );
        }

        return $response;
    }

    public function rememberLogin(): RedirectResponse
    {
        if (session()->get('user_id')) {
            return redirect()->to(site_url('dashboard'));
        }
        $cookie = $this->request->getCookie('jfn_remember');
        if (! is_string($cookie) || $cookie === '') {
            return redirect()->to(site_url('login'));
        }
        $row = $this->auth->findToken($cookie, 'remember');
        if ($row === null) {
            return redirect()->to(site_url('login'));
        }
        $user = $this->users->findWithRole((int) $row['user_id']);
        if ($user === null || ! $this->isActive($user) || $this->isLocked($user)) {
            return redirect()->to(site_url('login'));
        }

        return $this->startVerification($user, true);
    }

    private function pendingUser(): ?array
    {
        $userId = (int) session()->get('pending_user_id');
        $since = (int) session()->get('pending_since');
        if ($userId <= 0 || $since <= 0 || time() - $since > 900) {
            return null;
        }
        $user = $this->users->findWithRole($userId);

        return ($user !== null && $this->isActive($user)) ? $user : null;
    }

    private function registerFailedLogin(array $user): void
    {
        $count = (int) $user['failed_login_count'] + 1;
        $data = ['failed_login_count' => $count];
        if ($count >= 5) {
            $data['locked_until'] = date('Y-m-d H:i:sP', time() + 900);
        }
        $this->users->update($user['id'], $data);
    }

    private function isActive(array $user): bool
    {
        return in_array($user['is_active'], [true, 1, '1', 't', 'true'], true);
    }

    private function isLocked(array $user): bool
    {
        return ! empty($user['locked_until']) && strtotime($user['locked_until']) > time();
    }

    private function isHttps(): bool
    {
        return $this->request->isSecure()
            || strtolower((string) $this->request->getHeaderLine('X-Forwarded-Proto')) === 'https';
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return $email;
        }
        $name = $parts[0];
        $visible = strlen($name) > 2 ? substr($name, 0, 2) : substr($name, 0, 1);

        return $visible . str_repeat('*', max(3, strlen($name) - strlen($visible))) . '@' . $parts[1];
    }

    private function logActivity(string $action, string $status, ?array $user, string $label): void
    {
        $this->auth->log(
            $action, $status, $user, $label,
            $this->request->getIPAddress(),
            $this->request->getUserAgent()->getAgentString()
        );
    }
}
