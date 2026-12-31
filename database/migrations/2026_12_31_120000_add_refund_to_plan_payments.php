<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A subscription payment we returned, and the GST credit note given for it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_payments', function (Blueprint $table) {
            $table->string('credit_note_number', 16)->nullable()->unique();
            $table->date('refunded_on')->nullable();
            $table->string('refund_reason', 120)->nullable();
            $table->string('refund_reference', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plan_payments', function (Blueprint $table) {
            $table->dropUnique(['credit_note_number']);
            $table->dropColumn(['credit_note_number', 'refunded_on', 'refund_reason', 'refund_reference']);
        });
    }
};
