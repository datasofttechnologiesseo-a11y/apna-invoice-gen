<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sign-up dropped a leading 91 even from a 10-digit number that starts with
 * it, so 91234 56789 was kept as +91 234 56789. Only 10-digit numbers were
 * ever accepted, so +91 with eight digits can only be such a number: the 91
 * goes back in. No other number is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('phone', 'like', '+91________')->orderBy('id')->get(['id', 'phone'])
            ->filter(fn ($u) => preg_match('/^\+91\d{8}$/', $u->phone))
            ->each(fn ($u) => DB::table('users')->where('id', $u->id)->update(['phone' => '+9191' . substr($u->phone, 3)]));
    }

    public function down(): void
    {
        // Nothing to undo: the number is now right.
    }
};
