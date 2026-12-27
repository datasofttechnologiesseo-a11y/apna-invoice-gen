<?php

namespace Tests\Feature\Audit\Money;

use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Quotation;
use App\Support\SavedOnce;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

class SavedOnceAndProxyTest extends MoneyAuditBase
{
    private array $expense = ['entry_date' => '2026-09-20', 'category' => 'rent', 'description' => 'Tea', 'amount' => 20, 'payment_method' => 'cash'];

    public function test_a_repeat_is_said_to_be_saved_and_a_newly_opened_form_saves_another(): void
    {
        $this->actingAs($this->user);
        $this->post(route('finance.expenses.store'), $this->expense + ['form_key' => 'a']);
        $this->post(route('finance.expenses.store'), $this->expense + ['form_key' => 'a'])->assertSessionHas('status', SavedOnce::MESSAGE);
        $this->assertSame(1, Expense::count());
        $this->post(route('finance.expenses.store'), $this->expense + ['form_key' => 'b']);
        $this->assertSame(2, Expense::count());
    }

    public function test_without_a_form_key_the_same_details_can_be_saved_again_later(): void
    {
        $this->actingAs($this->user)->post(route('finance.expenses.store'), $this->expense);
        $this->travel(3)->minutes();
        $this->post(route('finance.expenses.store'), $this->expense);
        $this->assertSame(2, Expense::count());
    }

    public function test_a_deleted_entry_can_be_entered_again(): void
    {
        $this->actingAs($this->user)->post(route('finance.expenses.store'), $this->expense + ['form_key' => 'a']);
        Expense::query()->delete();
        $this->post(route('finance.expenses.store'), $this->expense + ['form_key' => 'a']);
        $this->assertSame(1, Expense::count());
    }

    public function test_the_forms_carry_a_key(): void
    {
        $inv = $this->issue([['description' => 'Fan', 'hsn_sac' => '8414', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18]]);
        $this->get(route('finance.expenses.create'))->assertOk()->assertSee('name="form_key"', false);
        $this->get(route('quotations.create'))->assertOk()->assertSee('name="form_key"', false);
        $this->get(route('credit-notes.create', $inv))->assertOk()->assertSee('name="form_key"', false);
        foreach (['a', 'b'] as $key) {
            $this->creditNote($inv->fresh(), ['amount' => 100, 'form_key' => $key])->assertSessionHasNoErrors();
        }
        $this->assertSame(2, CreditNote::count());
        $this->assertSame(0, Quotation::count());
    }

    public function test_only_the_local_proxy_is_believed_unless_env_says_otherwise(): void
    {
        Route::get('/_who', fn () => [request()->ip(), request()->isSecure()]);
        $headers = ['X-Forwarded-For' => '198.51.100.7', 'X-Forwarded-Proto' => 'https'];
        $from = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->getJson('http://localhost/_who', $headers)->json();

        $this->assertSame(['198.51.100.7', true], $from('127.0.0.1'));
        $this->assertSame(['203.0.113.5', false], $from('203.0.113.5'));
        config(['trustedproxy.proxies' => '127.0.0.1, 203.0.113.0/24']);
        $this->assertSame(['198.51.100.7', true], $from('203.0.113.5'));
        // nginx with php-fpm passes the scheme itself, with no header needed.
        $this->assertTrue($this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9', 'HTTPS' => 'on'])->getJson('https://localhost/_who')->json()[1]);
    }

    public function test_the_app_ledger_sends_only_entry_types_that_installed_apps_know(): void
    {
        $this->customer->forceFill(['opening_balance' => 5000, 'opening_balance_on' => '2026-04-01'])->save();
        $this->actingAs($this->user)->post(route('advances.store'), ['customer_id' => $this->customer->id, 'amount' => 1000, 'received_on' => '2026-08-20', 'method' => 'neft', 'supply_kind' => 'goods', 'gst_rate' => 18])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->user);
        $r = $this->getJson("/api/customers/{$this->customer->id}/ledger")->assertOk();
        $this->assertSame(['invoice', 'payment'], array_column($r->json('entries'), 'type'));
        $this->assertEqualsWithDelta(4000, $r->json('totals.outstanding'), 0.01);
        $this->assertEqualsWithDelta(4000, $r->json('entries.1.balance'), 0.01);
    }
}
