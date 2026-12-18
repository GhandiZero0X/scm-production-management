<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\App;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Sumber kebenaran terpusat untuk zona waktu aplikasi (Asia/Jakarta / WIB / +07:00).
 */
final class AppClock
{
    private const DEFAULT_TIMEZONE = 'Asia/Jakarta';

    private static ?DateTimeImmutable $testNow = null;

    public static function setTestNow(DateTimeInterface|string|null $now): void
    {
        if ($now === null) {
            self::$testNow = null;

            return;
        }

        if ($now instanceof DateTimeInterface) {
            self::$testNow = DateTimeImmutable::createFromInterface($now)->setTimezone(self::timezone());

            return;
        }

        self::$testNow = new DateTimeImmutable(trim($now), self::timezone());
        self::$testNow = self::$testNow->setTimezone(self::timezone());
    }

    public static function resetTestNow(): void
    {
        self::$testNow = null;
    }

    public static function timezoneName(): string
    {
        $configured = self::DEFAULT_TIMEZONE;

        if (function_exists('config')) {
            try {
                $appConfig = config(App::class);
                if ($appConfig instanceof App && trim($appConfig->appTimezone) !== '') {
                    $configured = trim($appConfig->appTimezone);
                }
            } catch (Throwable) {
                $configured = self::DEFAULT_TIMEZONE;
            }
        }

        return $configured;
    }

    public static function timezone(): DateTimeZone
    {
        try {
            return new DateTimeZone(self::timezoneName());
        } catch (Throwable) {
            return new DateTimeZone(self::DEFAULT_TIMEZONE);
        }
    }

    public static function syncPhpTimezone(): string
    {
        $target = self::timezoneName();

        if (date_default_timezone_get() !== $target) {
            @date_default_timezone_set($target);
        }

        return date_default_timezone_get();
    }

    public static function nowWib(): DateTimeImmutable
    {
        $tz = self::timezone();

        if (self::$testNow !== null) {
            return self::$testNow->setTimezone($tz);
        }

        return new DateTimeImmutable('now', $tz);
    }

    public static function todayWib(): string
    {
        return self::nowWib()->format('Y-m-d');
    }

    public static function currentPeriodYmWib(): string
    {
        return self::nowWib()->format('Ym');
    }

    public static function isoNowWib(): string
    {
        return self::nowWib()->format(DateTimeInterface::ATOM);
    }

    public static function dbNowWib(): string
    {
        return self::nowWib()->format('Y-m-d H:i:sP');
    }

    public static function fromTimestampWib(int $unixTimestamp): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $unixTimestamp))->setTimezone(self::timezone());
    }

    public static function dbFromTimestampWib(int $unixTimestamp): string
    {
        return self::fromTimestampWib($unixTimestamp)->format('Y-m-d H:i:sP');
    }

    public static function parseWib(string|DateTimeInterface|null $value): ?DateTimeImmutable
    {
        $tz = self::timezone();

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone($tz);
        }

        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($trimmed, $tz))->setTimezone($tz);
        } catch (Throwable) {
            return null;
        }
    }

    public static function toIsoWib(string|DateTimeInterface|null $value): ?string
    {
        $dt = self::parseWib($value);

        return $dt?->format(DateTimeInterface::ATOM);
    }

    public static function formatDisplayWib(
        string|DateTimeInterface|null $value,
        string $format = 'd/m/Y H:i',
        string $fallback = '—'
    ): string {
        $dt = self::parseWib($value);

        return $dt !== null ? $dt->format($format) : $fallback;
    }

    public static function fileTimestampWib(): string
    {
        return self::nowWib()->format('Ymd_His');
    }
}
