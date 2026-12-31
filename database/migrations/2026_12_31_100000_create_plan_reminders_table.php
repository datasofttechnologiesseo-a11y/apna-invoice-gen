<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every subscription reminder emailed to an account, so the admin can see what was sent and when. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->boolean('sent');
            // The admin who pressed the button. Empty: it went out by itself.
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_reminders');
    }
};
