<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The referral offer is now a month of the plan for every ten friends, in
 * place of lifetime access for one friend. Friends who signed up while the old offer
 * was on the site still count under it, and lifetime access already earned stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Friends who have counted. Kept here, not counted from the
            // referrals, so a friend who closes their account takes nothing away.
            $table->unsignedInteger('referred_friends')->default(0);
            $table->unsignedInteger('referral_months_used')->default(0);
        });
        Schema::table('referrals', function (Blueprint $table) {
            $table->string('offer', 10)->default('month'); // month / lifetime
        });
        Schema::table('plan_payments', function (Blueprint $table) {
            // A month earned by referring friends is listed with the payments, without a UPI reference.
            $table->string('upi_reference', 12)->nullable()->change();
        });

        DB::table('referrals')->update(['offer' => 'lifetime']);
        DB::table('referrals')->where('reward_status', 'rewarded')
            ->select('referrer_user_id', DB::raw('count(*) as friends'))
            ->groupBy('referrer_user_id')->get()
            ->each(fn ($r) => DB::table('users')->where('id', $r->referrer_user_id)->update(['referred_friends' => $r->friends]));
    }

    public function down(): void
    {
        DB::table('plan_payments')->whereNull('upi_reference')->delete();
        Schema::table('plan_payments', fn (Blueprint $table) => $table->string('upi_reference', 12)->nullable(false)->change());
        Schema::table('referrals', fn (Blueprint $table) => $table->dropColumn('offer'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['referred_friends', 'referral_months_used']));
    }
};
