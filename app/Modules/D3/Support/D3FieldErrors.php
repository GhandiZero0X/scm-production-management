<?php

declare(strict_types=1);

namespace App\Modules\D3\Support;

use App\Modules\D3\Exceptions\DomainValidationException;

/**
 * Pemetaan pesan error D3 ke field isian yang sebenarnya salah.
 *
 * Kunci field memakai nama input persis seperti yang dikirim form/API,
 * misalnya `rm[12][qty_consumed]` atau `items[2][0][qty_per_unit]`, supaya
 * view dan klien AJAX bisa menunjuk input dan tab/langkah yang benar tanpa
 * menebak dari isi pesan. Satu field hanya membawa satu pesan: pesan
 * pertama menang, sisanya tidak diulang di ringkasan.
 */
final class D3FieldErrors
{
    /**
     * Pisahkan error exception menjadi error per field dan error umum.
     *
     * Error umum adalah pesan `validation` yang tidak menunjuk field mana
     * pun (misalnya status WO atau SPBB belum diposting). Pesan `validation`
     * yang sama persis dengan pesan field tidak diulang sebagai error umum.
     *
     * @return array{fields: array<string, string>, general: list<string>}
     */
    public static function fromException(DomainValidationException $e): array
    {
        $fields  = [];
        $general = [];

        foreach ($e->getErrors() as $key => $messages) {
            $messages = is_array($messages) ? $messages : [$messages];
            foreach ($messages as $message) {
                $message = trim((string) $message);
                if ($message === '') {
                    continue;
                }
                if ($key === 'validation' || $key === '_general' || is_int($key)) {
                    if (! in_array($message, $general, true)) {
                        $general[] = $message;
                    }
                    continue;
                }
                // Satu pesan per field.
                $fields[(string) $key] ??= $message;
            }
        }

        if ($fields !== []) {
            $fieldMessages = array_values($fields);
            $general       = array_values(array_filter(
                $general,
                static fn (string $message): bool => ! in_array($message, $fieldMessages, true)
            ));
        } elseif ($general === [] && trim($e->getMessage()) !== '') {
            $general[] = trim($e->getMessage());
        }

        return ['fields' => $fields, 'general' => $general];
    }

    /**
     * Bentuk `errors` untuk respons JSON API/AJAX: kunci field dengan satu
     * pesan, error umum tetap di bawah `validation`.
     *
     * @return array<string, list<string>>
     */
    public static function forApi(DomainValidationException $e): array
    {
        ['fields' => $fields, 'general' => $general] = self::fromException($e);

        $errors = [];
        foreach ($fields as $field => $message) {
            $errors[$field] = [$message];
        }
        if ($general !== []) {
            $errors['validation'] = $general;
        }

        return $errors;
    }

    /**
     * Tab detail WO yang memuat field tersebut, atau null bila field tidak
     * berada di tab isian mana pun.
     */
    public static function woTabForField(string $field): ?string
    {
        if (preg_match('/^rm\[/', $field) === 1 || $field === 'rm') {
            return 'bahan';
        }
        if (preg_match('/^jasa\[/', $field) === 1 || $field === 'jasa') {
            return 'utilitas';
        }
        if (in_array($field, ['qty_output', 'started_at', 'completed_at', 'operator_name', 'execution_notes', 'variance_reason', 'submit_action'], true)) {
            return 'pelaksanaan';
        }
        if (str_starts_with($field, 'qc')) {
            return 'qc';
        }

        return null;
    }

    /**
     * Langkah wizard Master BOM yang memuat field tersebut: 0 untuk info
     * produk, 1 sampai 3 untuk Level 1 sampai 3.
     */
    public static function bomStepForField(string $field): ?int
    {
        if (preg_match('/^(?:items|qc_items|levels)\[([123])\]/', $field, $matches) === 1) {
            return (int) $matches[1];
        }
        if (in_array($field, ['item_fg_id', 'qty_input_mode', 'batch_qty', 'notes', 'is_active'], true)) {
            return 0;
        }

        return null;
    }

    /**
     * Jumlah error per tab WO, untuk lencana pada tombol tab.
     *
     * @param array<string, string> $fieldErrors
     * @return array<string, int>
     */
    public static function woTabCounts(array $fieldErrors): array
    {
        $counts = [];
        foreach (array_keys($fieldErrors) as $field) {
            $tab = self::woTabForField((string) $field);
            if ($tab !== null) {
                $counts[$tab] = ($counts[$tab] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * Jumlah error per langkah wizard BOM, untuk lencana pada tombol langkah.
     *
     * @param array<string, string> $fieldErrors
     * @return array<int, int>
     */
    public static function bomStepCounts(array $fieldErrors): array
    {
        $counts = [];
        foreach (array_keys($fieldErrors) as $field) {
            $step = self::bomStepForField((string) $field);
            if ($step !== null) {
                $counts[$step] = ($counts[$step] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
