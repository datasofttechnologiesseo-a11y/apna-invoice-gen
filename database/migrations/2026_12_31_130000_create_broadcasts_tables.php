<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Messages from the admin to users, by email or WhatsApp, and who each one went to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10);   // email | whatsapp
            $table->string('kind', 10);      // offer | account
            $table->string('subject', 150)->nullable();
            $table->text('body');
            $table->string('button_label', 40)->nullable();
            $table->string('button_url', 500)->nullable();
            $table->json('audience');
            $table->string('status', 10)->default('draft'); // draft | sending | paused | stopped | done
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['channel', 'status']);
        });

        Schema::create('broadcast_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('broadcast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('waiting'); // waiting | sending | sent | failed | unsure | skipped
            $table->string('note', 150)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            // Nobody gets the same message twice.
            $table->unique(['broadcast_id', 'user_id']);
            $table->index(['broadcast_id', 'status']);
            $table->index('sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_recipients');
        Schema::dropIfExists('broadcasts');
    }
};
