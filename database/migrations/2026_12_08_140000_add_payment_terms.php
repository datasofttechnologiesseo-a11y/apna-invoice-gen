<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment terms. A business sets how many days its customers get to pay
 * (15 unless changed), a customer can be given its own credit period, and
 * the invoice form works out the due date from them. Issued invoices keep
 * the due date they were issued with.
 *
 * ask_payment_on_issue: after issuing, ask whether the money was received.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedSmallInteger('default_due_days')->default(15)->after('default_terms');
            $table->boolean('ask_payment_on_issue')->default(true)->after('default_due_days');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedSmallInteger('credit_days')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['default_due_days', 'ask_payment_on_issue']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('credit_days');
        });
    }
};
