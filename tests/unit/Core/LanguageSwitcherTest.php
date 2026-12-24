<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Filters\LocaleFilter;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App as AppConfig;
use Config\Filters as FiltersConfig;
use Config\Services;
use Modules\Core\Controllers\AccountSecurityController;
use Modules\Core\Repositories\UserMfaRepositoryInterface;
use Modules\Core\Services\AuthService;
use Modules\Core\Services\TotpService;

final class LanguageSwitcherTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper(['locale', 'datetime']);
        session()->remove(LocaleFilter::SESSION_KEY);
        unset($_COOKIE[LocaleFilter::COOKIE_NAME]);
        LocaleFilter::applyLocale(LocaleFilter::DEFAULT_LOCALE);
    }

    protected function tearDown(): void
    {
        session()->remove(LocaleFilter::SESSION_KEY);
        unset($_COOKIE[LocaleFilter::COOKIE_NAME]);
        LocaleFilter::applyLocale(LocaleFilter::DEFAULT_LOCALE);
        parent::tearDown();
    }

    public function testAppAndFiltersLocalizationConfiguration(): void
    {
        $appConfig = new AppConfig();
        $this->assertSame('default', $appConfig->defaultLocale);
        $this->assertFalse($appConfig->negotiateLocale);
        $this->assertSame(['default', 'id', 'en'], $appConfig->supportedLocales);

        $filtersConfig = new FiltersConfig();
        $this->assertArrayHasKey('locale', $filtersConfig->aliases);
        $this->assertSame(LocaleFilter::class, $filtersConfig->aliases['locale']);
        $this->assertContains('locale', $filtersConfig->globals['before']);
    }

    public function testLocaleFilterResolvesFromSessionCookieAndFallsBackToDefault(): void
    {
        $filter = new LocaleFilter();
        $appCfg = new AppConfig();

        // 1. Default ketika session dan cookie kosong
        $req1 = new IncomingRequest($appCfg, new SiteURI($appCfg, 'login'), null, new UserAgent());
        $filter->before($req1);
        $this->assertSame('default', $req1->getLocale());
        $this->assertSame('default', Services::language()->getLocale());

        // 2. Halaman publik membaca cookie scm_ui_locale saat belum login (session kosong)
        $req2 = new IncomingRequest($appCfg, new SiteURI($appCfg, 'login'), null, new UserAgent());
        $req2->setGlobal('cookie', [LocaleFilter::COOKIE_NAME => 'en']);
        $filter->before($req2);
        $this->assertSame('en', $req2->getLocale());
        $this->assertSame('en', Services::language()->getLocale());

        // 3. Halaman /auth/verify dan /auth/lock-screen membaca cookie scm_ui_locale
        foreach (['auth/verify', 'auth/lock-screen'] as $path) {
            $reqPub = new IncomingRequest($appCfg, new SiteURI($appCfg, $path), null, new UserAgent());
            $reqPub->setGlobal('cookie', [LocaleFilter::COOKIE_NAME => 'id']);
            $filter->before($reqPub);
            $this->assertSame('id', $reqPub->getLocale(), "Locale gagal diterapkan pada {$path}");
            $this->assertSame('id', Services::language()->getLocale(), "Language service gagal pada {$path}");
        }

        // 4. Session ui_locale menang atas cookie
        session()->set(LocaleFilter::SESSION_KEY, 'id');
        $req3 = new IncomingRequest($appCfg, new SiteURI($appCfg, 'dashboard'), null, new UserAgent());
        $req3->setGlobal('cookie', [LocaleFilter::COOKIE_NAME => 'en']);
        $filter->before($req3);
        $this->assertSame('id', $req3->getLocale());
        $this->assertSame('id', Services::language()->getLocale());

        // 5. Nilai tidak valid jatuh kembali ke default
        session()->set(LocaleFilter::SESSION_KEY, 'fr');
        $req4 = new IncomingRequest($appCfg, new SiteURI($appCfg, 'login'), null, new UserAgent());
        $req4->setGlobal('cookie', [LocaleFilter::COOKIE_NAME => 'jp']);
        $filter->before($req4);
        $this->assertSame('default', $req4->getLocale());
        $this->assertSame('default', Services::language()->getLocale());
    }

    public function testUpdateLocaleEndpointPersistsSessionCookieAndLocalizedToast(): void
    {
        $totpStub = $this->createMock(TotpService::class);
        $repoStub = $this->createMock(UserMfaRepositoryInterface::class);
        $appCfg   = new AppConfig();

        $cases = [
            'en'      => 'Interface language changed to English.',
            'id'      => 'Bahasa antarmuka berhasil diubah ke Bahasa Indonesia.',
            'default' => 'Bahasa antarmuka berhasil diubah ke Default Sistem (Indonesia + Standar ERP).',
        ];

        foreach ($cases as $targetLocale => $expectedToast) {
            $request = new IncomingRequest($appCfg, new SiteURI($appCfg, 'account/security/locale'), null, new UserAgent());
            $request->setMethod('post');
            $request->setGlobal('post', ['ui_locale' => $targetLocale]);

            $response   = Services::response();
            $controller = new AccountSecurityController($totpStub, $repoStub);
            $controller->initController($request, $response, Services::logger());

            $result = $controller->updateLocale();

            $this->assertSame($targetLocale, session()->get(LocaleFilter::SESSION_KEY));
            $this->assertSame($targetLocale, Services::language()->getLocale());
            $this->assertSame($expectedToast, session()->getFlashdata('success'));
            $this->assertStringContainsString('account/security#bahasa-antarmuka', (string) $result->getHeaderLine('Location'));

            $cookie = $result->getCookie(LocaleFilter::COOKIE_NAME);
            $this->assertInstanceOf(Cookie::class, $cookie);
            $this->assertSame($targetLocale, $cookie->getValue());
            $this->assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
            $this->assertGreaterThan(time() + 31000000, $cookie->getExpiresTimestamp());
        }

        // Nilai tidak valid ditolak dengan flash error
        LocaleFilter::applyLocale('en');
        $badReq = new IncomingRequest($appCfg, new SiteURI($appCfg, 'account/security/locale'), null, new UserAgent());
        $badReq->setMethod('post');
        $badReq->setGlobal('post', ['ui_locale' => 'invalid_locale']);
        $controller = new AccountSecurityController($totpStub, $repoStub);
        $controller->initController($badReq, Services::response(), Services::logger());
        $controller->updateLocale();

        $this->assertSame('Invalid interface language selection.', session()->getFlashdata('error'));
    }

    public function testViewsRenderDistinctTextAcrossDefaultIdAndEnAndPreserveAdminCreditHiding(): void
    {
        $authMock = $this->createMock(AuthService::class);
        $authMock->method('getIdleLockSeconds')->willReturn(3600);
        $authMock->method('getSessionMaxLifetimeSeconds')->willReturn(86400);
        Services::injectMock('authService', $authMock);

        // Sidebar & Topbar & Login & Lock Screen & Settings
        $expectations = [
            'default' => [
                'login'    => 'Selamat Datang',
                'lock'     => 'Sesi Terkunci',
                'sidebar'  => 'Production Order (PRO)',
                'topbar'   => 'Pengaturan',
                'settings' => 'Bahasa Antarmuka',
            ],
            'id' => [
                'login'    => 'Nama Pengguna atau Surel',
                'lock'     => 'PIN 6 Angka',
                'sidebar'  => 'Perintah Produksi',
                'topbar'   => 'Pengaturan',
                'settings' => 'Bahasa Antarmuka',
            ],
            'en' => [
                'login'    => 'Welcome Back',
                'lock'     => 'Session Locked',
                'sidebar'  => 'Production Orders (PRO)',
                'topbar'   => 'Settings',
                'settings' => 'Interface Language',
            ],
        ];

        foreach ($expectations as $locale => $exp) {
            LocaleFilter::applyLocale($locale);

            $loginHtml = view('auth/login', ['title' => lang('Auth.meta.login_title')]);
            $this->assertStringContainsString($exp['login'], $loginHtml, "Login view mismatch for {$locale}");
            $this->assertStringContainsString('data-ui-locale="' . $locale . '"', $loginHtml);

            $lockHtml = view('auth/lock_screen', [
                'title'             => lang('Auth.meta.lock_screen_title'),
                'fullName'          => 'Budi Produksi',
                'username'          => 'prod_jfn',
                'roleName'          => 'Production Staff',
                'idleDurationLabel' => '1 jam',
            ]);
            $this->assertStringContainsString($exp['lock'], $lockHtml, "Lock screen mismatch for {$locale}");

            $sidebarHtml = view('layouts/partials/sidebar', [
                'roleCode'      => 'production',
                'activeMenu'    => 'd3_pro',
                'sidebarBadges' => ['d3.pro_queue' => 2],
            ]);
            $this->assertStringContainsString($exp['sidebar'], $sidebarHtml, "Sidebar mismatch for {$locale}");
            $this->assertStringContainsString('data-sidebar-badge="d3.pro_queue"', $sidebarHtml);

            $topbarHtml = view('layouts/partials/topbar', [
                'roleCode' => 'sales',
                'userName' => 'Siti Sales',
            ]);
            $this->assertStringContainsString($exp['topbar'], $topbarHtml, "Topbar mismatch for {$locale}");

            $settingsHtml = view('account/security', [
                'user'         => ['full_name' => 'Andi Pratama', 'username' => 'admin_jfn', 'role_code' => 'admin_master'],
                'hasPin'       => true,
                'totpActive'   => false,
                'activeLocale' => $locale,
            ]);
            $this->assertStringContainsString($exp['settings'], $settingsHtml, "Settings mismatch for {$locale}");
            $this->assertStringContainsString('name="ui_locale"', $settingsHtml);
            $this->assertStringContainsString('value="default"', $settingsHtml);
            $this->assertStringContainsString('value="id"', $settingsHtml);
            $this->assertStringContainsString('value="en"', $settingsHtml);

            // Guardrail: kolom Batas Kredit / Credit Limit tetap tersembunyi untuk admin_master di semua bahasa
            session()->set('role_code', 'admin_master');
            $custHtml = view('admin/customers/index', [
                'customers' => [
                    [
                        'id'                => 1,
                        'code'              => 'CUST-001',
                        'name'              => 'PT Sumber Makmur',
                        'contact_info'      => '08123456789',
                        'shipping_address'  => 'Surabaya',
                        'credit_limit'      => 50000000,
                        'payment_term_days' => 14,
                        'is_active'         => true,
                    ],
                ],
                'filters' => ['q' => '', 'status' => ''],
            ]);
            $this->assertStringNotContainsString('Batas Kredit', $custHtml, "Batas Kredit bocor untuk admin_master di locale {$locale}");
            $this->assertStringNotContainsString('Credit Limit', $custHtml, "Credit Limit bocor untuk admin_master di locale {$locale}");
        }

        session()->remove('role_code');
    }

    public function testAllLanguageFilesHaveFullKeyParityAndZeroInternalReferenceCodes(): void
    {
        $modules = [
            'Common',
            'Auth',
            'Nav',
            'Admin',
            'Sales',
            'Warehouse',
            'Production',
            'QualityLogistics',
            'Security',
        ];
        $locales = LocaleFilter::SUPPORTED_LOCALES;

        $flatten = static function (array $arr, string $prefix = '') use (&$flatten): array {
            $out = [];
            foreach ($arr as $k => $v) {
                $full = $prefix === '' ? (string) $k : $prefix . '.' . $k;
                if (is_array($v)) {
                    $out += $flatten($v, $full);
                } else {
                    $out[$full] = (string) $v;
                }
            }

            return $out;
        };

        $forbiddenPattern = '/\b(BR|FR|VAL|UC|TC)-\d+[A-Z0-9_-]*\b/i';

        foreach ($modules as $module) {
            $baselineKeys = null;
            foreach ($locales as $locale) {
                $filePath = APPPATH . 'Language/' . $locale . '/' . $module . '.php';
                $this->assertFileExists($filePath, "File bahasa tidak ditemukan: {$filePath}");

                $data = require $filePath;
                $this->assertIsArray($data, "File bahasa harus mengembalikan array: {$filePath}");

                $flat = $flatten($data);
                $keys = array_keys($flat);
                sort($keys);

                if ($baselineKeys === null) {
                    $baselineKeys = $keys;
                } else {
                    $this->assertSame(
                        $baselineKeys,
                        $keys,
                        "Struktur key tidak sinkron antara default dan {$locale} pada modul {$module}."
                    );
                }

                foreach ($flat as $k => $text) {
                    $this->assertNotSame('', trim($text), "Nilai kosong pada {$locale}/{$module}.php key {$k}");
                    $this->assertDoesNotMatchRegularExpression(
                        $forbiddenPattern,
                        $text,
                        "Kode referensi teknis internal terdeteksi di {$locale}/{$module}.php ({$k}): {$text}"
                    );
                }
            }
        }
    }

    public function testEveryLangKeyUsedInAppResolvesAcrossAllThreeLocales(): void
    {
        $dirs = [
            APPPATH . 'Views',
            APPPATH . 'Controllers',
            APPPATH . 'Modules',
            APPPATH . 'Helpers',
        ];

        $keys = [];
        foreach ($dirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
            foreach ($it as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $src = (string) file_get_contents($file->getPathname());
                if (preg_match_all("/\blang\(\s*'([A-Za-z0-9_]+\.[A-Za-z0-9_.-]+)'\s*[,)]/", $src, $matches)) {
                    foreach ($matches[1] as $k) {
                        $keys[$k] = true;
                    }
                }
            }
        }

        $this->assertNotEmpty($keys, 'Harus ada pemanggilan helper lang() di aplikasi.');

        foreach (LocaleFilter::SUPPORTED_LOCALES as $locale) {
            LocaleFilter::applyLocale($locale);
            foreach (array_keys($keys) as $key) {
                $resolved = lang($key);
                $this->assertIsString($resolved, "Key {$key} bukan string pada locale {$locale}");
                $this->assertNotSame($key, $resolved, "Key lang() hilang pada locale {$locale}: {$key}");
                $this->assertNotSame('', trim($resolved), "Key lang() kosong pada locale {$locale}: {$key}");
            }
        }
    }
}
