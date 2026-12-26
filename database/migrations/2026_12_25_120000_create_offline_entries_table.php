<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Entries made without internet and sent later: one row each, so none is saved twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('entry_id', 64);
            $table->text('answer')->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->unique(['user_id', 'entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_entries');
    }
};
