<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The GST invoice we give for a subscription payment. Kept as it was issued. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_payments', function (Blueprint $table) {
            $table->string('invoice_number', 16)->nullable()->unique();
            $table->date('invoice_date')->nullable();
            // Buyer, seller and tax as printed, so later changes never alter an issued invoice.
            $table->json('billing')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plan_payments', function (Blueprint $table) {
            $table->dropUnique(['invoice_number']);
            $table->dropColumn(['invoice_number', 'invoice_date', 'billing']);
        });
    }
};
