<?php

namespace Tests\Feature\ScanSecurity;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

class ScanLeftoversTest extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    public function test_a_password_change_on_the_website_ends_remembered_browsers(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Old-pass-123')]);
        $user->forceFill(['remember_token' => 'old-token'])->save();
        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'Old-pass-123', 'password' => 'New-pass-4567', 'password_confirmation' => 'New-pass-4567',
        ])->assertSessionHasNoErrors();
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
        $this->assertTrue(Hash::check('New-pass-4567', $user->fresh()->password));
    }

    public function test_a_draft_issued_meanwhile_is_not_deleted(): void
    {
        $this->bootWorkflow();
        $biz = $this->makeBusiness();
        $owner = $this->ownerOf($biz);
        $inv = $this->webIssued($owner, $this->customerOf($biz, '27'));
        foreach (['web', 'api'] as $way) {
            Invoice::whereKey($inv->id)->update(['status' => 'draft']);
            // Issued in another tab after this request has read the draft.
            $done = false;
            DB::listen(function ($q) use ($inv, &$done) {
                if (! $done && str_contains(str_replace('`', '"', $q->sql), 'from "invoices"') && str_contains(str_replace('`', '"', $q->sql), 'limit 1')) {
                    $done = true;
                    DB::table('invoices')->where('id', $inv->id)->update(['status' => 'final']);
                }
            });
            $way === 'web'
                ? $this->actingAs($owner)->delete(route('invoices.destroy', $inv->id))->assertSessionHas('error')
                : $this->actingAs($owner, 'sanctum')->deleteJson("/api/invoices/{$inv->id}")->assertStatus(422);
            $this->assertNotNull(Invoice::find($inv->id), $way);
        }
    }

    public function test_cut_mobile_numbers_are_restored_and_others_left_alone(): void
    {
        $cut = User::factory()->create(['phone' => '+9123456789']);
        $cut->forceFill(['phone' => '+9123456789'])->save();
        $ok = User::factory()->create();
        $ok->forceFill(['phone' => '+919876543210'])->save();
        (require database_path('migrations/2026_12_25_110000_restore_cut_mobile_numbers.php'))->up();
        $this->assertSame('+919123456789', $cut->fresh()->phone);
        $this->assertSame('+919876543210', $ok->fresh()->phone);
    }
}
