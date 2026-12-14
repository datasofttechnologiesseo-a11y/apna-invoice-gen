<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrections to an invoice or credit note already reported in a filed
 * GSTR-1 (Tables 9A, 9C and 10). The document itself never changes: the
 * amendment keeps what was filed ("original") and what it should have said
 * ("revised"), and is reported in the GSTR-1 of the month it is recorded in
 * (amended_on). A new table; nothing existing reads it until a row exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gstr1_amendments')) {
            return;
        }
        Schema::create('gstr1_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('credit_note_id')->nullable();
            $table->date('amended_on');
            $table->string('kind', 10);                  // details | nil
            $table->string('revised_gstin', 15)->nullable();
            $table->unsignedBigInteger('revised_pos_state_id')->nullable();
            $table->json('original');
            $table->json('revised');
            $table->string('reason', 200)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'amended_on']);
            $table->index(['credit_note_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gstr1_amendments');
    }
};
