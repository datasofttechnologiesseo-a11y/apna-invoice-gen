<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Advances received from a customer before the invoice (Rule 50 receipt
 * voucher), and their later adjustment against invoices. New tables only;
 * nothing existing changes. The "paid amount" typed on a draft invoice
 * keeps working as before and is not stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_advances')) {
            Schema::create('customer_advances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
                $table->string('voucher_number', 16);
                $table->date('received_on');
                // Money received, tax included.
                $table->decimal('amount', 14, 2);
                $table->string('method', 20)->default('cash');
                $table->string('reference_number', 80)->nullable();
                // goods | services. Tax is due on an advance for services
                // only (s.13 CGST Act; Notification 66/2017-CT for goods).
                $table->string('supply_kind', 10)->default('services');
                $table->string('description', 150)->nullable();
                $table->decimal('gst_rate', 5, 2)->default(0);
                $table->unsignedBigInteger('place_of_supply_state_id')->nullable();
                $table->boolean('is_interstate')->default(false);
                $table->decimal('taxable_value', 14, 2)->default(0);
                $table->decimal('igst', 14, 2)->default(0);
                $table->decimal('cgst', 14, 2)->default(0);
                $table->decimal('sgst', 14, 2)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'voucher_number']);
                $table->index(['company_id', 'received_on']);
                $table->index('customer_id');
            });
        }

        if (! Schema::hasTable('advance_adjustments')) {
            Schema::create('advance_adjustments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('customer_advance_id')->constrained('customer_advances')->cascadeOnDelete();
                $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
                // The receipt booked on the invoice for the adjusted amount;
                // reversing that receipt removes the adjustment with it.
                $table->foreignId('payment_id')->nullable()->constrained('payments')->cascadeOnDelete();
                $table->date('adjusted_on');
                // Part of the advance used, tax included, and the tax on that
                // part (reported in GSTR-1 Table 11B for services).
                $table->decimal('amount', 14, 2);
                $table->decimal('taxable_value', 14, 2)->default(0);
                $table->decimal('igst', 14, 2)->default(0);
                $table->decimal('cgst', 14, 2)->default(0);
                $table->decimal('sgst', 14, 2)->default(0);
                $table->timestamps();

                $table->index(['company_id', 'adjusted_on']);
                $table->index('invoice_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_adjustments');
        Schema::dropIfExists('customer_advances');
    }
};
