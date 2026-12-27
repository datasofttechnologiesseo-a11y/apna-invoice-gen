<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * The largest figures the database columns hold: rates and totals are
 * decimal(14,2), quantities decimal(12,3). Anything above is a form error, not
 * a database error (500) on save.
 */
final class AmountLimits
{
    public const MONEY = 999999999999.99;

    public const QUANTITY = 999999999.999;

    /** Two allowed figures can still multiply past what a total can hold. */
    public static function guardTotals(array $totals): void
    {
        foreach ($totals as $value) {
            if (is_numeric($value) && abs((float) $value) > self::MONEY) {
                throw ValidationException::withMessages(['items' => 'The total is too large. Check the quantity and rate on each row.']);
            }
        }
    }
}
