<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credit and debit notes a supplier issues against one of their invoices
 * (s.34 CGST Act). The purchase side twin of credit_notes: the number and
 * date are the supplier's, typed in as printed.
 *
 *  - credit: reduces what we owe and the input tax credit, in the return
 *            for the month it is booked (GSTR-3B 4(A)(5), net).
 *  - debit:  adds to what we owe and to the credit, subject to the s.16(4)
 *            time limit counted from the debit note's own date.
 *
 * Each note mirrors into the expense ledger (expense_id) the way its bill
 * does, so the P&L expense is net of notes. booked_on: as purchase bills, a
 * note dated in a locked month is booked on the day it is entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('supplier_notes')) {
            return;
        }
        Schema::create('supplier_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_bill_id')->constrained()->cascadeOnDelete();

            $table->string('kind', 8);                       // credit | debit
            $table->string('note_number', 40);
            $table->date('note_date');
            $table->date('booked_on')->nullable();

            $table->decimal('amount', 14, 2);                // taxable + tax
            $table->decimal('taxable_value', 14, 2)->default(0);
            $table->decimal('total_cgst', 14, 2)->default(0);
            $table->decimal('total_sgst', 14, 2)->default(0);
            $table->decimal('total_igst', 14, 2)->default(0);
            $table->string('reason', 40);
            $table->text('notes')->nullable();

            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'note_date']);
            $table->index(['purchase_bill_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_notes');
    }
};
