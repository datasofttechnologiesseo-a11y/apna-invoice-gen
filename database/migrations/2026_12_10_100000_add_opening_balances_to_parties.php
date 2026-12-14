<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opening balances for customers and vendors, for a business moving its
 * books here: what a customer owed, or what was owed to a vendor, on the
 * day it started. Two nullable columns on each party (0 for everyone who
 * has none, so nothing existing changes) and a table for money received or
 * paid against an opening balance.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['customers', 'vendors'] as $t) {
            if (! Schema::hasColumn($t, 'opening_balance')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->decimal('opening_balance', 14, 2)->default(0);
                    $table->date('opening_balance_on')->nullable();
                });
            }
        }
        if (! Schema::hasTable('opening_balance_payments')) {
            Schema::create('opening_balance_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                // customer: money received; vendor: money paid.
                $table->string('party_type', 10);
                $table->unsignedBigInteger('party_id');
                $table->date('paid_on');
                $table->decimal('amount', 14, 2);
                $table->string('method', 20)->default('neft');
                $table->string('reference_number', 80)->nullable();
                $table->timestamps();

                $table->index(['party_type', 'party_id']);
                $table->index(['company_id', 'paid_on']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_balance_payments');
        foreach (['customers', 'vendors'] as $t) {
            if (Schema::hasColumn($t, 'opening_balance')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->dropColumn(['opening_balance', 'opening_balance_on']);
                });
            }
        }
    }
};
