<?php

namespace App\Support;

/**
 * What kind of supply a line is, for GST reporting.
 *
 *  - taxable: GST is charged at the line's rate. A taxable line at 0% is a
 *    nil-rated supply, which is how every line saved before categories
 *    existed is read (the column defaults to taxable).
 *  - nil:     nil rated, taxable at 0% (s.2(47) "exempt supply" includes it).
 *  - exempt:  wholly exempt by a notification under s.11 (e.g. Notfn
 *             2/2017-CT(R) for goods, 12/2017-CT(R) for services).
 *  - non_gst: outside GST altogether (s.9(1) and (2): alcohol for human
 *             consumption, and until notified petrol, diesel, ATF, natural
 *             gas and crude). A "non-taxable supply" under s.2(78).
 *
 * Zero-rated supplies (exports and SEZ, s.16 IGST Act) are not a line
 * category: they stay on the invoice's supply_type.
 *
 * GSTR-1 Table 8 and GSTR-3B 3.1(c) take nil and exempt; 3.1(e) takes
 * non-GST. Rule 42 counts all three as exempt turnover (s.17(3)).
 */
final class TaxCategory
{
    public const TAXABLE = 'taxable';
    public const NIL = 'nil';
    public const EXEMPT = 'exempt';
    public const NON_GST = 'non_gst';

    public const ALL = [self::TAXABLE, self::NIL, self::EXEMPT, self::NON_GST];

    /** How a purchase line's credit is used, for Rule 42. */
    public const ITC_COMMON = 'common';
    public const ITC_TAXABLE_ONLY = 'taxable';
    public const ITC_EXEMPT_ONLY = 'exempt';
    /** Capital goods used for both taxable and exempt sales (Rule 43). */
    public const ITC_CAPITAL = 'capital';

    public const ITC_USES = [self::ITC_COMMON, self::ITC_TAXABLE_ONLY, self::ITC_EXEMPT_ONLY, self::ITC_CAPITAL];

    /** Labels as the form and the PDF show them. */
    public static function labels(): array
    {
        return [
            self::TAXABLE => 'Taxable',
            self::NIL => 'Nil rated',
            self::EXEMPT => 'Exempt',
            self::NON_GST => 'Non-GST',
        ];
    }

    public static function label(?string $category): string
    {
        return self::labels()[$category] ?? 'Taxable';
    }

    /** A known category, or taxable. */
    public static function normalise(?string $category): string
    {
        return in_array($category, self::ALL, true) ? $category : self::TAXABLE;
    }

    /**
     * The category a line is reported under: a taxable line at 0% is nil
     * rated (as every 0% line was read before categories existed).
     */
    public static function effective(?string $category, $gstRate): string
    {
        $category = self::normalise($category);
        if ($category === self::TAXABLE && (float) $gstRate <= 0) {
            return self::NIL;
        }

        return $category;
    }

    /** No GST is charged on the line (nil, exempt, non-GST). */
    public static function chargesNoTax(?string $category): bool
    {
        return in_array(self::normalise($category), [self::NIL, self::EXEMPT, self::NON_GST], true);
    }

    public static function itcUse(?string $use): string
    {
        return in_array($use, self::ITC_USES, true) ? $use : self::ITC_COMMON;
    }

    /**
     * Compensation cess rate on a line, as a percentage of the taxable
     * value. Only ad valorem cess is supported; specific-rate cess (per
     * 1,000 sticks, per kg) is not.
     */
    public static function cessRate($value): float
    {
        return round(max(0.0, min(400.0, (float) ($value ?? 0))), 3);
    }

    /**
     * Whether the tax category and cess columns exist (the migration has
     * run). Until then lines are saved exactly as before.
     */
    public static function columnsReady(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        // Outside a booted app (plain unit tests) there is no schema to ask:
        // behave as before the migration, without caching the answer.
        if (! \Illuminate\Support\Facades\Facade::getFacadeApplication()) {
            return false;
        }

        // A facade root left over from an earlier, torn-down app (a unit test
        // run after feature tests) cannot answer either: same, uncached.
        try {
            return $ready = \Illuminate\Support\Facades\Schema::hasColumn('invoice_items', 'tax_category')
                && \Illuminate\Support\Facades\Schema::hasColumn('invoices', 'total_cess');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Whether the per-unit cess columns exist (their migration has run). */
    public static function perUnitCessReady(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        if (! \Illuminate\Support\Facades\Facade::getFacadeApplication()) {
            return false;
        }
        try {
            return $ready = \Illuminate\Support\Facades\Schema::hasColumn('invoice_items', 'cess_per_unit')
                && \Illuminate\Support\Facades\Schema::hasColumn('products', 'cess_per_unit');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Cess per unit in rupees; blank is none. */
    public static function cessPerUnit($value): float
    {
        return round(max(0.0, min(100000.0, (float) ($value ?? 0))), 4);
    }

    /** Validation rules for the line fields this adds, merged into a form's rules. */
    public static function itemRules(): array
    {
        return [
            'items.*.tax_category' => ['nullable', 'string', 'in:' . implode(',', self::ALL)],
            'items.*.cess_rate' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'items.*.cess_per_unit' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }

    /**
     * GST 2.0 (56th GST Council, rates in force from 22 September 2025)
     * folded the 12% and 28% slabs into 5%, 18% and 40% for most goods.
     * 28% (with compensation cess) stays for tobacco and pan masala until
     * the cess ends, and some items still carry 12%. So this is a warning,
     * never a block.
     */
    public const GST_2_0_FROM = '2025-09-22';

    public const RETIRED_SLABS = [12.0, 28.0];

    public static function isRetiredSlab($gstRate): bool
    {
        return in_array(round((float) $gstRate, 2), self::RETIRED_SLABS, true);
    }
}
