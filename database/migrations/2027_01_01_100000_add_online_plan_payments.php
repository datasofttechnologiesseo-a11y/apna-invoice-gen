<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Subscriptions paid on the page through Razorpay, which start by themselves. */
return new class extends Migration
{
    public function up(): void
    {
        // One row each time someone opens the payment window. Most of the unpaid
        // ones are simply people who closed it, so they are not plan payments.
        Schema::create('plan_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('months');
            $table->decimal('amount', 10, 2);
            $table->string('gateway_order_id', 40)->unique();
            // Set once Razorpay has told us, signed, that it was paid.
            $table->string('gateway_payment_id', 40)->nullable();
            $table->string('status', 12)->default('open'); // open / paid / no_account
            $table->foreignId('plan_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::table('plan_payments', function (Blueprint $table) {
            $table->string('gateway_payment_id', 40)->nullable()->unique();
            $table->string('gateway_method', 20)->nullable(); // upi / card / netbanking / wallet
        });
    }

    public function down(): void
    {
        Schema::table('plan_payments', function (Blueprint $table) {
            $table->dropUnique(['gateway_payment_id']);
            $table->dropColumn(['gateway_payment_id', 'gateway_method']);
        });
        Schema::dropIfExists('plan_orders');
    }
};
