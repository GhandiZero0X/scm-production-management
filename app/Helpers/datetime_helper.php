<?php

declare(strict_types=1);

use App\Libraries\AppClock;

if (! function_exists('nowWib')) {
    function nowWib(): \DateTimeImmutable
    {
        return AppClock::nowWib();
    }
}

if (! function_exists('todayWib')) {
    function todayWib(): string
    {
        return AppClock::todayWib();
    }
}

if (! function_exists('currentPeriodYmWib')) {
    function currentPeriodYmWib(): string
    {
        return AppClock::currentPeriodYmWib();
    }
}

if (! function_exists('toIsoWib')) {
    function toIsoWib(string|\DateTimeInterface|null $value): ?string
    {
        return AppClock::toIsoWib($value);
    }
}

if (! function_exists('formatDisplayWib')) {
    function formatDisplayWib(
        string|\DateTimeInterface|null $value,
        string $format = 'd/m/Y H:i',
        string $fallback = '—'
    ): string {
        return AppClock::formatDisplayWib($value, $format, $fallback);
    }
}

if (! function_exists('fileTimestampWib')) {
    function fileTimestampWib(): string
    {
        return AppClock::fileTimestampWib();
    }
}

AppClock::syncPhpTimezone();
