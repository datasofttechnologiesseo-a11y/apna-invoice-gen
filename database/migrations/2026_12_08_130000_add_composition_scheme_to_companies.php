<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which composition category the business is in (Rule 7, CGST Rules), so the
 * CMP-08 statement can apply the right rate. Nullable: existing businesses
 * keep working as before and are asked only when they open CMP-08.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('composition_scheme', 20)->nullable()->after('composition_dealer');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('composition_scheme');
        });
    }
};
