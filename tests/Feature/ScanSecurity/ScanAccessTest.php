<?php

namespace Tests\Feature\ScanSecurity;

use App\Models\{CompanyMember, Invoice, Product, StockMovement, User};
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Audit\Money\MoneyAuditBase;

class ScanAccessTest extends MoneyAuditBase
{
    private function line(array $x = []): array
    {
        return $x + ['description' => 'Fan', 'hsn_sac' => '8414', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18];
    }

    public function test_mobile_starting_with_91_is_stored_whole(): void
    {
        $this->assertSame('+919123456780', app(\App\Services\Otp\OtpService::class)->normalizeIndianMobile('9123456780'));
    }

    public function test_debit_note_issued_from_the_app_keeps_its_own_series(): void
    {
        $p = Product::create(['user_id' => $this->user->id, 'company_id' => $this->company->id, 'name' => 'Fan', 'kind' => 'goods', 'hsn_sac' => '8414', 'unit' => 'NOS', 'rate' => 1000, 'gst_rate' => 18, 'is_active' => true]);
        $p->forceFill(['track_stock' => true, 'opening_stock' => 10])->save();
        $inv = $this->issue([$this->line(['product_id' => $p->id])]);
        $this->post(route('invoices.store'), ['customer_id' => $this->customer->id, 'invoice_date' => '2026-09-10', 'document_type' => 'debit_note',
            'original_invoice_id' => $inv->id, 'items' => [$this->line(['product_id' => $p->id, 'rate' => 100])]])->assertSessionHasNoErrors();
        $dn = Invoice::latest('id')->first();
        $this->assertTrue($dn->isDebitNote());
        Sanctum::actingAs($this->user);
        $this->postJson("/api/invoices/{$dn->id}/finalize")->assertOk();
        $this->assertStringStartsWith('DN/', $dn->fresh()->invoice_number, 'got ' . $dn->fresh()->invoice_number . ' stock moves ' . StockMovement::count());
        $this->assertSame(0, $dn->stockMovements()->count());
    }

    public function test_app_ledger_agrees_with_web_on_opening_balance(): void
    {
        $this->customer->forceFill(['opening_balance' => 5000, 'opening_balance_on' => '2026-04-01'])->save();
        $this->issue([$this->line()]);
        Sanctum::actingAs($this->user);
        $r = $this->getJson("/api/customers/{$this->customer->id}/ledger")->assertOk();
        $this->assertEqualsWithDelta(6180, $r->json('totals.outstanding'), 0.01);
    }

    public function test_wrong_codes_do_not_use_up_the_resend_limit(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5']);
        $this->post('/register', ['name' => 'A', 'phone' => '9876543210', 'email' => 'a@b.in', 'password' => 'Str0ng!pass99', 'password_confirmation' => 'Str0ng!pass99', 'terms_accepted' => 1])->assertSessionHasNoErrors();
        for ($i = 0; $i < 4; $i++) $this->post('/register/verify', ['code' => '000000'])->assertRedirect();
        $this->travel(35)->seconds();
        $this->post('/register/resend')->assertRedirect();
    }

    public function test_admin_can_stop_impersonating_a_team_member(): void
    {
        $boss = User::factory()->create(['email' => 'boss@x.in']);
        $boss->forceFill(['is_super_admin' => true])->save();
        $this->assertTrue($boss->isSuperAdmin());
        $m = User::factory()->create();
        CompanyMember::create(['company_id' => $this->company->id, 'user_id' => $m->id, 'email' => $m->email, 'role' => 'staff', 'token' => 'x', 'accepted_at' => now()]);
        $m->forceFill(['active_company_id' => $this->company->id])->save();
        $this->actingAs($m)->withSession(['impersonator_id' => $boss->id])->from('/invoices')->post(route('admin.impersonation.stop'))->assertRedirect(route('admin.users'));
    }

    public function test_forwarded_for_from_a_visitor_does_not_reset_login_limit(): void
    {
        $codes = [];
        for ($i = 0; $i < 14; $i++) $codes[] = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->postJson('/api/auth/login', ['email' => $this->user->email, 'password' => 'bad'], ['X-Forwarded-For' => "10.9.8.$i"])->status();
        $this->assertContains(429, $codes);
    }

    public function test_huge_rate_is_a_form_error(): void
    {
        $this->actingAs($this->user)->post(route('invoices.store'), ['customer_id' => $this->customer->id, 'invoice_date' => '2026-09-20', 'items' => [$this->line(['rate' => 9999999999999])]])->assertSessionHasErrors();
    }

    public function test_saving_a_draft_never_rewrites_an_invoice_issued_meanwhile(): void
    {
        $this->actingAs($this->user)->post(route('invoices.store'), ['customer_id' => $this->customer->id, 'invoice_date' => '2026-09-20', 'items' => [$this->line()]]);
        $inv = Invoice::first();
        $done = false;
        // The other request issues the invoice after this one has checked "is it a draft?".
        DB::listen(function ($q) use (&$done, $inv) {
            if (! $done && str_contains(str_replace('`', '"', $q->sql), 'from "customers"')) {
                $done = true;
                DB::table('invoices')->where('id', $inv->id)->update(['status' => 'final', 'finalized_at' => now(), 'invoice_number' => 'INV-0001']);
            }
        });
        $this->put(route('invoices.update', $inv), ['customer_id' => $this->customer->id, 'invoice_date' => '2026-09-20', 'items' => [$this->line(['rate' => 7777])]]);
        $this->assertTrue($done);
        $f = $inv->fresh();
        $this->assertSame(['1180.00', 'INV-0001', 'final'], [(string) $f->grand_total, $f->invoice_number, $f->status]);
    }

    public function test_app_password_change_ends_browser_sessions(): void
    {
        config(['session.driver' => 'database']);
        $this->user->forceFill(['password' => bcrypt('Old!pass123')])->save();
        DB::table('sessions')->insert(['id' => 'thief', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);
        $t = $this->user->createToken('m')->plainTextToken;
        $this->withToken($t)->putJson('/api/profile/password', ['current_password' => 'Old!pass123', 'password' => 'New!pass123', 'password_confirmation' => 'New!pass123'])->assertOk();
        $this->assertSame(0, DB::table('sessions')->where('id', 'thief')->count());
    }
}
