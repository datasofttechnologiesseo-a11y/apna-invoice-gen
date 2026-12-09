<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring invoices: an invoice repeated as a new draft on a schedule
 * (rent, retainers, AMC). Drafts only: the business checks and issues each,
 * so numbering and GST stay in its hands.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('recurring_invoices')) {
            return;
        }
        Schema::create('recurring_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('source_invoice_id')->index();
            $table->string('frequency', 12);
            $table->date('next_on');
            // Day of the month the schedule keeps to (31 = the month's end).
            $table->unsignedTinyInteger('anchor_day')->nullable();
            $table->date('ends_on')->nullable();
            $table->date('last_run_on')->nullable();
            $table->unsignedInteger('runs')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['active', 'next_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_invoices');
    }
};
