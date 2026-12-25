<?php

/**
 * Global helper functions auto-loaded via composer.json's "autoload.files".
 *
 * Keep this file tiny — only true cross-cutting helpers belong here. Anything
 * with state or testable logic should live in its own class under App\Support.
 */

if (! function_exists('inr')) {
    /**
     * Format a money amount in the Indian (lakh / crore) grouping convention.
     *
     *   inr(1137520)     → "11,37,520"
     *   inr(964000.00)   → "9,64,000"
     *   inr(0)           → "0"
     *   inr(-12345.5)    → "-12,345.50"
     *   inr(4461.89)     → "4,461.89"
     *
     * A whole amount prints without ".00"; real paise are kept, so the tax on
     * an invoice still equals rate × value. The value itself is never rounded.
     *
     * Returns the bare number string — caller adds the ₹ symbol where needed.
     * Use this for ALL money on customer-facing surfaces (PDFs, emails, web).
     */
    function inr(float|int|string|null $value, int $decimals = 2): string
    {
        $s = \App\Support\IndianNumber::format($value ?? 0, $decimals);

        return $decimals > 0 ? preg_replace('/\.0+$/', '', $s) : $s;
    }
}

if (! function_exists('inr_col')) {
    /** A money figure in a table column: always two decimals, so the paise line up. inr_col(37180) → "37,180.00" */
    function inr_col(float|int|string|null $value): string
    {
        return \App\Support\IndianNumber::format($value ?? 0, 2);
    }
}

if (! function_exists('place_line')) {
    /**
     * The last line of an Indian address: city, state and PIN code.
     *
     *   place_line('Faridabad', 'Haryana', '121004') → "Faridabad, Haryana 121004"
     *   place_line(null, 'Haryana', null)            → "Haryana"
     *
     * The GST state code is not part of an address. Documents print it on
     * its own labelled line ("State code: 06"), never between the state and
     * the PIN code.
     */
    function place_line(?string $city, ?string $state, ?string $pin = null): string
    {
        $place = implode(', ', array_filter([trim((string) $city), trim((string) $state)], fn ($part) => $part !== ''));

        return trim($place . ' ' . trim((string) $pin));
    }
}

if (! function_exists('rupees')) {
    /**
     * A money amount in whole rupees, for screens: lists, dashboard, reports,
     * GST summaries. rupees(118000.4) → "1,18,000", rupees(1180.5) → "1,181".
     *
     * Documents (invoice/quotation/credit note/receipt PDFs and their on-screen
     * copies), GST return files and exports keep paise: use inr() there.
     * Unit rates are prices, not amounts: they keep paise too.
     */
    function rupees(float|int|string|null $value): string
    {
        return \App\Support\IndianNumber::format($value ?? 0, 0);
    }
}

if (! function_exists('plain_amount')) {
    /**
     * An amount for an <input> box: "58500" not "58500.00", "49576.27" as is.
     * No grouping commas (the box must parse it). Anything not numeric, such
     * as what the user typed into a form that failed validation, is returned
     * unchanged.
     */
    function plain_amount(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return (string) $value;
        }
        $v = round((float) $value, 2);

        return $v == floor($v) ? (string) (int) $v : number_format($v, 2, '.', '');
    }
}

if (! function_exists('csv_put')) {
    /**
     * fputcsv() for exports: user text that Excel would run as a formula is
     * written inert (see App\Support\SafeExport). Use for every CSV we produce.
     */
    function csv_put($handle, array $fields): int|false
    {
        // No escape character (RFC 4180): with PHP's default backslash escape
        // a value such as 'Shop 4\"A" Wing' was written so Excel split it.
        return fputcsv($handle, \App\Support\SafeExport::csvRow($fields), ',', '"', '');
    }
}
