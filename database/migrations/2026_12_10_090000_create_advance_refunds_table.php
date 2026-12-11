<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money from an advance paid back to the customer when no invoice follows:
 * the refund voucher of Rule 51 CGST Rules. A new table only; advances and
 * their adjustments are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('advance_refunds')) {
            return;
        }
        Schema::create('advance_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_advance_id')->constrained('customer_advances')->cascadeOnDelete();
            $table->string('voucher_number', 20);
            $table->date('refunded_on');
            // Paid back, tax included, and the tax on that part, which comes
            // back off GSTR-1 Table 11 (services only).
            $table->decimal('amount', 14, 2);
            $table->string('method', 20)->default('neft');
            $table->string('reference_number', 80)->nullable();
            $table->decimal('taxable_value', 14, 2)->default(0);
            $table->decimal('igst', 14, 2)->default(0);
            $table->decimal('cgst', 14, 2)->default(0);
            $table->decimal('sgst', 14, 2)->default(0);
            $table->string('reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'voucher_number']);
            $table->index(['company_id', 'refunded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_refunds');
    }
};
