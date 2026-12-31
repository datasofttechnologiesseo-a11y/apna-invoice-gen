<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Months an admin adds by hand: paid in cash or by bank transfer, or given at no charge. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_payments', function (Blueprint $table) {
            // cash / bank / none. Empty: paid by UPI, or earned by referring friends.
            $table->string('paid_by', 10)->nullable();
            $table->string('admin_note', 120)->nullable(); // for us only, never shown to the customer
        });
    }

    public function down(): void
    {
        Schema::table('plan_payments', fn (Blueprint $table) => $table->dropColumn(['paid_by', 'admin_note']));
    }
};
