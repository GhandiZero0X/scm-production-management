<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;

final class ThemeSwitcherTest extends CIUnitTestCase
{
    public function testGlobalCssDefinesRequiredTokensForAllThreeThemes(): void
    {
        $css = (string) file_get_contents(ROOTPATH . 'public/assets/css/main.css');

        $this->assertStringContainsString('html[data-theme="light"]', $css);
        $this->assertStringContainsString('html[data-theme="outdoor"]', $css);
        $this->assertStringContainsString('html[data-theme="dark"]', $css);

        $requiredTokens = [
            '--bg-app:',
            '--bg-surface:',
            '--bg-surface-alt:',
            '--bg-sidebar:',
            '--bg-header:',
            '--text-primary:',
            '--text-secondary:',
            '--text-muted:',
            '--border-color:',
            '--input-bg:',
            '--input-border:',
            '--table-header-bg:',
            '--table-row-hover:',
            '--accent-primary:',
            '--badge-success-bg:',
            '--badge-warning-bg:',
            '--badge-danger-bg:',
            '--badge-info-bg:',
        ];

        foreach ($requiredTokens as $token) {
            $this->assertGreaterThanOrEqual(
                3,
                substr_count($css, $token),
                "Token {$token} harus didefinisikan pada ketiga tema (light, outdoor, dark)."
            );
        }

        // Pastikan nilai warna utama Outdoor & Dark sesuai spesifikasi kontras.
        $this->assertStringContainsString('#0F172A', $css);
        $this->assertStringContainsString('#1E293B', $css);
        $this->assertStringContainsString('#0B1120', $css);
        $this->assertStringContainsString('#273549', $css);
        $this->assertStringContainsString('#F8FAFC', $css);
        $this->assertStringContainsString('#CBD5E1', $css);
        $this->assertStringContainsString('#334155', $css);
        $this->assertStringContainsString('#64748B', $css);
    }

    public function testLayoutsIncludeAntiFoucScriptAndOutdoorDefaultForFieldRoles(): void
    {
        $layouts = [
            ROOTPATH . 'app/Views/layouts/main.php',
            ROOTPATH . 'app/Views/auth/layout.php',
        ];

        foreach ($layouts as $path) {
            $html = (string) file_get_contents($path);
            $this->assertStringContainsString('scm_ui_theme', $html, $path);
            $this->assertStringContainsString("setAttribute('data-theme'", $html, $path);
            $this->assertStringContainsString("['production', 'warehouse', 'qc_inspector', 'logistics']", $html, $path);

            $scriptPos = strpos($html, 'scm_ui_theme');
            $headEndPos = strpos($html, '</head>');
            $this->assertNotFalse($scriptPos, $path);
            $this->assertNotFalse($headEndPos, $path);
            $this->assertLessThan($headEndPos, $scriptPos, "Anti-FOUC script harus berada di dalam <head>: {$path}");
        }
    }

    public function testSettingsViewContainsThemeSwitcherRadioCardsAndSaveButton(): void
    {
        $view = (string) file_get_contents(ROOTPATH . 'app/Views/account/security.php');

        $this->assertStringContainsString('Tampilan &amp; Tema Antarmuka', $view);
        $this->assertStringContainsString('Terang Kontras Tinggi (Lapangan / Outdoor)', $view);
        $this->assertStringContainsString('Gelap (Dark Mode Office)', $view);
        $this->assertStringContainsString('Terang Standar', $view);
        $this->assertStringContainsString('Simpan Preferensi Tema', $view);
        $this->assertStringContainsString('value="outdoor"', $view);
        $this->assertStringContainsString('value="dark"', $view);
        $this->assertStringContainsString('value="light"', $view);
    }

    public function testGlobalJsExposesThemeManagerAndCrossTabSync(): void
    {
        $js = (string) file_get_contents(ROOTPATH . 'public/assets/js/main.js');

        $this->assertStringContainsString("THEME_STORAGE_KEY: 'scm_ui_theme'", $js);
        $this->assertStringContainsString('applyTheme(', $js);
        $this->assertStringContainsString('bindThemeTabSync()', $js);
        $this->assertStringContainsString('jfn:theme-change', $js);
    }
}
