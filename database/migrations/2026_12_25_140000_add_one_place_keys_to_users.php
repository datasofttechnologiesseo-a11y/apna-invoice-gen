<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One login works on one computer and one phone at a time (App\Support\OnePlace).
 * Each column holds the key of the place signed in last. Someone signed in on
 * several phones with the app stays signed in on the one used last.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('computer_key', 40)->nullable();
            $table->string('phone_key', 40)->nullable();
        });

        DB::table('personal_access_tokens')->where('tokenable_type', \App\Models\User::class)
            ->select('id', 'tokenable_id', 'last_used_at', 'created_at')->orderBy('id')->get()
            ->groupBy('tokenable_id')->each(function ($tokens, $userId) {
                $keep = $tokens->sortBy(fn ($t) => [(string) ($t->last_used_at ?? $t->created_at), $t->id])->last();
                DB::table('personal_access_tokens')->whereIn('id', $tokens->pluck('id')->reject(fn ($id) => $id === $keep->id)->all())->delete();
                DB::table('users')->where('id', $userId)->update(['phone_key' => 'app:' . $keep->id]);
            });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['computer_key', 'phone_key']));
    }
};
