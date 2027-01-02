<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GSTR-2B amendments (B2BA, CDNRA) name the document they replace. Kept, so
 * an amended invoice is matched to the bill already booked and its credit is
 * not counted a second time. Rows uploaded before stay blank and read as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gstr2b_entries', function (Blueprint $table) {
            $table->boolean('is_amendment')->default(false)->after('kind');
            $table->string('original_number', 40)->nullable()->after('document_date');
            $table->date('original_date')->nullable()->after('original_number');
        });
    }

    public function down(): void
    {
        Schema::table('gstr2b_entries', function (Blueprint $table) {
            $table->dropColumn(['is_amendment', 'original_number', 'original_date']);
        });
    }
};
