<?php

declare(strict_types=1);

namespace App\Modules\D3\Support;

/**
 * Presentation only helpers for D3 Production and PPIC views.
 * No business rule, query, route, or permission decision lives here.
 */
final class D3Presenter
{
    public static function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $version = is_file(FCPATH . $path) ? substr(md5_file(FCPATH . $path), 0, 12) : '1';

        return base_url($path) . '?v=' . $version;
    }

    public static function rupiah(mixed $value, int $decimals = 2): string
    {
        return 'Rp ' . number_format((float) ($value ?? 0), $decimals, ',', '.');
    }

    public static function qty(mixed $value, int $decimals = 0): string
    {
        $formatted = number_format((float) ($value ?? 0), $decimals, ',', '.');
        if ($decimals > 0 && str_contains($formatted, ',')) {
            $formatted = rtrim(rtrim($formatted, '0'), ',');
        }

        return $formatted;
    }

    public static function percent(mixed $value, int $decimals = 1): string
    {
        return self::qty($value, $decimals) . '%';
    }

    public static function date(mixed $value, string $format = 'd/m/Y'): string
    {
        if ($value === null || $value === '') {
            return '-';
        }
        $timestamp = strtotime((string) $value);

        return $timestamp === false ? (string) $value : date($format, $timestamp);
    }

    public static function dateTime(mixed $value): string
    {
        return self::dateTimeSeconds($value);
    }

    public static function dateTimeSeconds(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return \App\Libraries\AppClock::formatDisplayWib(
            is_string($value) || $value instanceof \DateTimeInterface ? $value : (string) $value,
            'd/m/Y H:i:s',
            '-'
        ) . ' WIB';
    }

    /** @return array{label: string, chip: string, rail: string} */
    public static function woStatus(string $status, ?string $displayStatus = null): array
    {
        if ($displayStatus !== null && $displayStatus !== '') {
            return ['label' => $displayStatus, 'chip' => 'jfn-chip-blue', 'rail' => 'waiting'];
        }
        return match ($status) {
            'Draft' => ['label' => lang('Production.wo.status_draft'), 'chip' => 'jfn-chip-gray', 'rail' => 'waiting'],
            'Pending Material' => ['label' => lang('Production.wo.status_pending_mat'), 'chip' => 'jfn-chip-amber', 'rail' => 'waiting'],
            'Released' => ['label' => lang('Production.wo.status_released'), 'chip' => 'jfn-chip-blue', 'rail' => 'active'],
            'In Progress' => ['label' => lang('Production.wo.status_in_progress'), 'chip' => 'jfn-chip-blue', 'rail' => 'active'],
            'Rework' => ['label' => lang('Production.wo.status_rework'), 'chip' => 'jfn-chip-red', 'rail' => 'fail'],
            'Completed' => ['label' => lang('Production.wo.status_completed'), 'chip' => 'jfn-chip-green', 'rail' => 'done'],
            default => ['label' => $status, 'chip' => 'jfn-chip-gray', 'rail' => 'waiting'],
        };
    }

    /** @return array{label: string, chip: string, rail: string} */
    public static function qcStatus(string $status, string $woStatus = ''): array
    {
        return match ($status) {
            'LULUS' => ['label' => lang('Production.wo.qc_pass'), 'chip' => 'jfn-chip-green', 'rail' => 'done'],
            'TIDAK_LULUS' => ['label' => lang('Production.wo.qc_fail'), 'chip' => 'jfn-chip-red', 'rail' => 'fail'],
            'PENDING' => [
                'label' => $woStatus === 'Completed' ? lang('Production.wo.qc_waiting') : lang('Production.wo.qc_unchecked'),
                'chip' => 'jfn-chip-amber',
                'rail' => 'waiting',
            ],
            default => ['label' => $status !== '' ? $status : '-', 'chip' => 'jfn-chip-gray', 'rail' => 'waiting'],
        };
    }

    /** @return array{label: string, chip: string, rail: string} */
    public static function proStatus(string $status): array
    {
        return match ($status) {
            'Draft' => ['label' => lang('Production.pro.status_draft'), 'chip' => 'jfn-chip-gray', 'rail' => 'waiting'],
            'In Progress' => ['label' => lang('Production.pro.status_in_progress_label'), 'chip' => 'jfn-chip-blue', 'rail' => 'active'],
            'Completed' => ['label' => lang('Production.pro.status_completed'), 'chip' => 'jfn-chip-green', 'rail' => 'done'],
            default => ['label' => $status, 'chip' => 'jfn-chip-gray', 'rail' => 'waiting'],
        };
    }

    /**
     * Label status PRO untuk tampilan. Keadaan WO yang menahan pekerjaan
     * menggantikan label umum, bukan ditampilkan lagi di bawah progres.
     *
     * @return array{label: string, chip: string, rail: string}
     */
    public static function proDisplayStatus(string $status, mixed $hasRework = false, mixed $hasPendingMaterial = false): array
    {
        if ($status === 'In Progress') {
            $rework = (int) $hasRework > 0;
            $pending = (int) $hasPendingMaterial > 0;
            if ($rework && $pending) {
                return ['label' => lang('Production.pro.status_rework_pending'), 'chip' => 'jfn-chip-red', 'rail' => 'fail'];
            }
            if ($rework) {
                return ['label' => lang('Production.wo.status_rework'), 'chip' => 'jfn-chip-red', 'rail' => 'fail'];
            }
            if ($pending) {
                return ['label' => lang('Production.wo.status_pending_mat'), 'chip' => 'jfn-chip-amber', 'rail' => 'waiting'];
            }
        }

        return self::proStatus($status);
    }

    /** Translated stage label like "L1 - Frying" / "L1 - Penggorengan". */
    public static function stageLabel(string $woType, string $fallback = ''): string
    {
        $raw = match (strtoupper(trim($woType))) {
            'L1' => lang('Production.wo.stage_l1'),
            'L2' => lang('Production.wo.stage_l2'),
            'L3' => lang('Production.wo.stage_l3'),
            default => '',
        };
        if ($raw === '') {
            return trim($woType . ($fallback !== '' ? ' - ' . $fallback : ''));
        }
        return preg_replace('/^(L[123])\s+/', '$1 - ', $raw) ?? $raw;
    }

    /** Translated stage name only (e.g. "Frying" / "Penggorengan"). */
    public static function stageName(string $woType, string $fallback = ''): string
    {
        $raw = match (strtoupper(trim($woType))) {
            'L1' => lang('Production.wo.stage_l1'),
            'L2' => lang('Production.wo.stage_l2'),
            'L3' => lang('Production.wo.stage_l3'),
            default => '',
        };
        if ($raw === '') {
            return $fallback;
        }
        return trim(preg_replace('/^L[123]\s+/', '', $raw) ?? $raw);
    }
}
