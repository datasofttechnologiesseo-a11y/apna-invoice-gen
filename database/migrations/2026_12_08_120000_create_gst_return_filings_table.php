<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Returns the business marks as filed on the GST portal, with the ARN and the
 * figures the books showed at that moment. Nothing here is sent to GSTN: it
 * lets the filing centre show what is done, and say when the books for a
 * filed period change afterwards. New table only; nothing existing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gst_return_filings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('return_type', 12);
            $table->date('period_start');
            $table->boolean('quarterly')->default(false);
            $table->date('filed_on');
            $table->string('arn', 20)->nullable();
            $table->json('figures')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'return_type', 'period_start', 'quarterly'], 'gst_return_filings_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gst_return_filings');
    }
};
