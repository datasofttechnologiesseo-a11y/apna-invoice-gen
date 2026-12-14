<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A place of supply chosen on the draft instead of the automatic one (the
 * customer's state). Null, as on every existing invoice, means automatic:
 * nothing already saved or issued changes. place_of_supply_state_id stays
 * the column every document and return reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('invoices', 'place_of_supply_override_id')) {
            return;
        }
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('place_of_supply_override_id')->nullable()->after('place_of_supply_state_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'place_of_supply_override_id')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('place_of_supply_override_id');
            });
        }
    }
};
