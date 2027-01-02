<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every email the site sends, for Admin, Emails. Codes and secret links are never stored. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            // Who it was for, or for a bill sent to a customer, whose bill it was. Empty before the account exists.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->string('to_email', 255);
            $table->string('copies', 500)->nullable();
            $table->string('subject', 255);
            $table->mediumText('body')->nullable();
            $table->string('attachments', 500)->nullable();
            $table->string('status', 10)->default('sending'); // sending | sent | failed | local
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('created_at');
            $table->index(['kind', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index('to_email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};
