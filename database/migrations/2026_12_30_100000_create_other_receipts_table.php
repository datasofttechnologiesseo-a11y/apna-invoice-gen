<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money received that is not from a sale: interest, capital, a loan, a
 * refund. And the bank line an invoice was made for, so its receipt is
 * recorded and matched when the invoice is issued.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('other_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('received_on');
            $table->string('category', 30);
            $table->string('party_name', 120)->nullable();
            $table->string('description');
            $table->decimal('amount', 14, 2);
            $table->string('method', 20)->default('bank');
            $table->string('reference_number', 80)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'received_on']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('bank_statement_line_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('bank_statement_line_id');
        });
        Schema::dropIfExists('other_receipts');
    }
};
