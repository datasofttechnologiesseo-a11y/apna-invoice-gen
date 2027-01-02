<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suppliers restart their invoice numbers every April, so "1" from the same
 * supplier is a new invoice in a new financial year. PurchaseBook checks the
 * number within the year; the index only has to make that check quick.
 */
return new class extends Migration
{
    private const COLUMNS = ['company_id', 'vendor_id', 'bill_number'];

    public function up(): void
    {
        // The plain index first: MySQL may be using the unique one for a foreign key.
        if (! Schema::hasIndex('purchase_bills', 'purchase_bills_vendor_number_index')) {
            Schema::table('purchase_bills', fn (Blueprint $t) => $t->index(self::COLUMNS, 'purchase_bills_vendor_number_index'));
        }
        if (Schema::hasIndex('purchase_bills', self::COLUMNS, 'unique')) {
            Schema::table('purchase_bills', fn (Blueprint $t) => $t->dropUnique(self::COLUMNS));
        }
    }

    public function down(): void
    {
        // Not made unique again: numbers that repeat across years may exist by now.
    }
};
