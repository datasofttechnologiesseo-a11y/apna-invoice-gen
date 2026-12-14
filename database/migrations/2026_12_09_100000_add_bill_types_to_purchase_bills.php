<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What kind of inward document a purchase invoice is, for GSTR-3B Table 4(A):
 *
 *  - regular          a supplier's tax invoice (4(A)(3) under reverse
 *                     charge, otherwise 4(A)(5)). Every existing bill.
 *  - import_goods     a bill of entry: IGST paid at customs, claimed in
 *                     4(A)(1) (s.3(7) Customs Tariff Act, Rule 36(1)(d)).
 *  - import_services  reverse charge under s.5(3) IGST Act: the tax goes in
 *                     3.1(d) and the credit in 4(A)(2).
 *  - isd              an Input Service Distributor invoice: 4(A)(4).
 *
 * Also what the supplier's credit and debit notes (s.34) have taken off or
 * added to each bill, so its balance stays "what we owe" as payments do.
 *
 * Additive only, with defaults that read every existing bill as before:
 * 'regular', no bill of entry, nothing credited or debited.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('purchase_bills', 'bill_type')) {
            Schema::table('purchase_bills', function (Blueprint $table) {
                $table->string('bill_type', 20)->default('regular')->after('itc_eligible');
                $table->string('bill_of_entry_number', 20)->nullable()->after('bill_type');
                $table->date('bill_of_entry_date')->nullable()->after('bill_of_entry_number');
                $table->string('port_code', 6)->nullable()->after('bill_of_entry_date');
            });
        }
        if (! Schema::hasColumn('purchase_bills', 'credited_amount')) {
            Schema::table('purchase_bills', function (Blueprint $table) {
                $table->decimal('credited_amount', 14, 2)->default(0)->after('paid_amount');
                $table->decimal('debited_amount', 14, 2)->default(0)->after('credited_amount');
            });
        }
    }

    public function down(): void
    {
        foreach (['bill_type', 'bill_of_entry_number', 'bill_of_entry_date', 'port_code', 'credited_amount', 'debited_amount'] as $column) {
            if (Schema::hasColumn('purchase_bills', $column)) {
                Schema::table('purchase_bills', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
