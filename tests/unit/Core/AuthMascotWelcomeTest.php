<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

final class AuthMascotWelcomeTest extends CIUnitTestCase
{
    public function testWelcomeIsArmedOnlyWhenFullSessionIsFinalized(): void
    {
        $controller = file_get_contents(APPPATH . 'Controllers/Auth.php');

        $this->assertIsString($controller);
        $this->assertSame(1, substr_count($controller, "set('auth_mascot_welcome_at'"));
        $this->assertStringContainsString(
            "private function finalizeFullSession(array \$sessionData): void",
            $controller
        );
    }

    public function testWelcomeIsConsumedOnceAndCanBeSkipped(): void
    {
        $layout = file_get_contents(APPPATH . 'Views/layouts/main.php');
        $script = file_get_contents(FCPATH . 'assets/js/mascot-welcome.js');
        $styles = file_get_contents(FCPATH . 'assets/css/mascot-welcome.css');

        $this->assertIsString($layout);
        $this->assertIsString($script);
        $this->assertIsString($styles);
        $this->assertStringContainsString("session()->remove('auth_mascot_welcome_at')", $layout);
        $this->assertStringContainsString('data-mascot-welcome', $layout);
        $this->assertStringContainsString("addEventListener('pointerdown', skip)", $script);
        $this->assertStringContainsString("addEventListener('keydown', skip, true)", $script);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $script);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $styles);
        $this->assertStringContainsString('1050ms', $styles);
        $this->assertStringContainsString('@keyframes mascotJumpscarePop', $styles);
        $this->assertStringContainsString('scale(2.22)', $styles);
        $this->assertStringContainsString('rgba(5, 3, 2, 0.94)', $styles);
        $this->assertStringContainsString('reducedMotion ? 240 : 1050', $script);
    }

    public function testLoginChoreographyCoversSceneMascotFormAndReducedMotion(): void
    {
        $layout = file_get_contents(APPPATH . 'Views/auth/layout.php');
        $styles = file_get_contents(FCPATH . 'assets/css/auth.css');
        $script = file_get_contents(FCPATH . 'assets/js/auth.js');

        $this->assertIsString($layout);
        $this->assertIsString($styles);
        $this->assertIsString($script);
        $this->assertStringContainsString('auth-showcase', $layout);
        $this->assertStringContainsString('mascot-stage', $layout);
        $this->assertStringContainsString('@keyframes authSceneIn', $styles);
        $this->assertStringContainsString('@keyframes authMascotIn', $styles);
        $this->assertStringContainsString('@keyframes authCardIn', $styles);
        $this->assertStringContainsString('.auth-card form > :not(input[type="hidden"]):nth-child(8)', $styles);
        $this->assertStringContainsString('@media (max-width: 1023px)', $styles);
        $this->assertStringContainsString('@media (max-width: 759px)', $styles);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $styles);
        $this->assertStringContainsString("matchMedia('(prefers-reduced-motion: reduce)')", $script);
        $this->assertStringContainsString("setProperty('--mascot-x'", $script);
    }
}
