<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The monthly plan, paid by UPI and confirmed by hand.
 *
 * Who may go without a plan at first is worked out from the day the account
 * was made (App\Services\PlanService), so nothing is stored for it here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('plan_ends_on')->nullable();
            $table->timestamp('plan_notice_sent_at')->nullable();
        });

        Schema::create('plan_payments', function (Blueprint $table) {
            $table->id();
            // Kept for our own accounts after an account is erased.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('months');
            $table->decimal('amount', 10, 2);
            $table->string('upi_reference', 12)->unique();
            $table->string('status', 12)->default('pending')->index();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_payments');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['plan_ends_on', 'plan_notice_sent_at']);
        });
    }
};
