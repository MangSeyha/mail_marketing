<?php

namespace App\Services;

/**
 * Writes CSV rows that are safe to open in Excel / Google Sheets.
 *
 * Contact data comes from public signup forms and imports, so a value such as
 * =HYPERLINK("http://evil","Click") would otherwise run as a formula on the admin's PC
 * ("CSV injection"). Cells starting with = + - @ tab or CR are prefixed with a quote.
 */
class CsvSafe
{
    public static function put($handle, array $row): void
    {
        fputcsv($handle, array_map([self::class, 'cell'], $row));
    }

    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        // Plain numbers / phone numbers like +855 12 345 678 or -5 can't call functions: keep them as-is.
        if (preg_match('/^[+\-]?[\d\s().\-]+$/', $value)) {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
