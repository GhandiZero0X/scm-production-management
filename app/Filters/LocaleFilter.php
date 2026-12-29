<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class LocaleFilter implements FilterInterface
{
    /** @var list<string> */
    public const SUPPORTED_LOCALES = ['default', 'id', 'en', 'ja'];

    public const DEFAULT_LOCALE = 'default';
    public const SESSION_KEY    = 'ui_locale';
    public const COOKIE_NAME    = 'scm_ui_locale';
    public const COOKIE_TTL     = 31536000; // 1 tahun (365 hari)

    public static function isSupported(?string $locale): bool
    {
        if (! is_string($locale)) {
            return false;
        }

        return in_array(strtolower(trim($locale)), self::SUPPORTED_LOCALES, true);
    }

    public static function normalize(?string $locale): string
    {
        if (! is_string($locale)) {
            return self::DEFAULT_LOCALE;
        }

        $clean = strtolower(trim($locale));

        return in_array($clean, self::SUPPORTED_LOCALES, true) ? $clean : self::DEFAULT_LOCALE;
    }

    public static function resolveLocale(?RequestInterface $request = null): string
    {
        try {
            $sessionLocale = Services::session()->get(self::SESSION_KEY);
            if (is_string($sessionLocale) && self::isSupported($sessionLocale)) {
                return self::normalize($sessionLocale);
            }
        } catch (\Throwable) {
            // Abaikan bila session tidak tersedia pada konteks CLI/stateless
        }

        if ($request instanceof IncomingRequest) {
            $cookieLocale = $request->getCookie(self::COOKIE_NAME);
            if (is_string($cookieLocale) && self::isSupported($cookieLocale)) {
                return self::normalize($cookieLocale);
            }
        }

        $rawCookie = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (is_string($rawCookie) && self::isSupported($rawCookie)) {
            return self::normalize($rawCookie);
        }

        return self::DEFAULT_LOCALE;
    }

    public static function applyLocale(string $locale, ?RequestInterface $request = null): string
    {
        $resolved = self::normalize($locale);

        if ($request instanceof IncomingRequest) {
            $request->setLocale($resolved);
        }

        try {
            $sharedRequest = service('request');
            if ($sharedRequest instanceof IncomingRequest && $sharedRequest !== $request) {
                $sharedRequest->setLocale($resolved);
            }
        } catch (\Throwable) {
            // Abaikan bila service request bukan IncomingRequest
        }

        Services::language()->setLocale($resolved);

        return $resolved;
    }

    public function before(RequestInterface $request, $arguments = null)
    {
        $locale = self::resolveLocale($request);
        self::applyLocale($locale, $request);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
