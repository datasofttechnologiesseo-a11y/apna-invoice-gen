<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One schedule per invoice: a double submit of "Repeat this invoice" must not
 * leave two schedules that each make a draft every period. Additive, and
 * skipped (with nothing changed) if a business already has two.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('recurring_invoices')) {
            return;
        }
        $dupes = DB::table('recurring_invoices')->select('company_id', 'source_invoice_id')
            ->groupBy('company_id', 'source_invoice_id')->havingRaw('count(*) > 1')->exists();
        if ($dupes) {
            return;
        }
        Schema::table('recurring_invoices', function (Blueprint $table) {
            $table->unique(['company_id', 'source_invoice_id'], 'recurring_invoices_company_source_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('recurring_invoices')) {
            return;
        }
        try {
            Schema::table('recurring_invoices', fn (Blueprint $table) => $table->dropUnique('recurring_invoices_company_source_unique'));
        } catch (\Throwable) {
            // Not there: the up() step skipped it.
        }
    }
};
