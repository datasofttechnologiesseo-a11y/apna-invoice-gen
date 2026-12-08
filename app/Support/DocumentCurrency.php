<?php

namespace App\Support;

/**
 * Quotations and invoices are in rupees: every figure on them, the GST and
 * the amount in words are worked out in INR, and billing in a foreign
 * currency is not offered. A currency sent by a client (the website's hidden
 * field, or the app) is therefore stored as INR at rate 1, the same on the
 * website and the API, so a quotation never prints "$" in front of rupee
 * figures or carries that label onto the invoice it becomes.
 */
final class DocumentCurrency
{
    public const CODE = 'INR';

    /** @return array{currency: string, exchange_rate: int} */
    public static function attributes(): array
    {
        return ['currency' => self::CODE, 'exchange_rate' => 1];
    }
}
