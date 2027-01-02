<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The business as printed when the invoice was issued (name, GSTIN, address,
 * scheme), as customer_snapshot keeps the customer. Filled for invoices issued
 * from now on; older ones stay empty and read the business record, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'company_snapshot')) {
            Schema::table('invoices', fn (Blueprint $t) => $t->json('company_snapshot')->nullable()->after('customer_snapshot'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'company_snapshot')) {
            Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('company_snapshot'));
        }
    }
};
