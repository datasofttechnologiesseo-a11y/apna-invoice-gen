<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_orders', function (Blueprint $table) {
            // Whom the GST invoice is for, as the page said when the payment window was opened.
            $table->json('billing')->nullable();
            $table->timestamp('opened_at')->nullable();  // the payment window, last time
            $table->timestamp('signed_at')->nullable();  // Razorpay's signature for a payment reached us
            $table->timestamp('alerted_at')->nullable(); // we were emailed that it needs a look
        });
    }

    public function down(): void
    {
        Schema::table('plan_orders', fn (Blueprint $table) => $table->dropColumn(['billing', 'opened_at', 'signed_at', 'alerted_at']));
    }
};
