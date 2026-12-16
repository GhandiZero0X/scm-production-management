<?php

declare(strict_types=1);

namespace Modules\Core\Traits;

trait CsvSanitizerTrait
{
    protected function sanitizeCsvValue(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }
}
