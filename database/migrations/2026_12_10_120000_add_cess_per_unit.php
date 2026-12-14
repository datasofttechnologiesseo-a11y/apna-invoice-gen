<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compensation cess at a fixed amount per unit (coal per tonne, cigarettes
 * per thousand sticks), on top of or instead of the ad valorem rate. Default
 * 0 on every row, so nothing existing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'invoice_items'] as $t) {
            if (! Schema::hasColumn($t, 'cess_per_unit')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->decimal('cess_per_unit', 12, 4)->default(0)->after('cess_rate');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['products', 'invoice_items'] as $t) {
            if (Schema::hasColumn($t, 'cess_per_unit')) {
                Schema::table($t, fn (Blueprint $table) => $table->dropColumn('cess_per_unit'));
            }
        }
    }
};
