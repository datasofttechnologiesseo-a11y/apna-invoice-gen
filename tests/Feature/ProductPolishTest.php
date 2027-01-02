<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Small things a customer notices: a working SMS button, a dashboard that is not all zeros on the 1st, a short sign-up form. */
class ProductPolishTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $phone, string $date): array
    {
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();
        $customer = Customer::factory()->recycle($user)->recycle($company)->create(['phone' => $phone]);
        $invoice = Invoice::factory()->recycle($user)->recycle($company)->recycle($customer)->create([
            'status' => 'final', 'finalized_at' => $date, 'invoice_date' => $date, 'invoice_number' => 'A/1', 'grand_total' => 5900, 'balance' => 5900, 'currency' => 'INR',
        ]);

        return [$user, $invoice];
    }

    public function test_sms_opens_the_phones_own_messages_and_needs_a_number(): void
    {
        [$user, $invoice] = $this->invoice('98765 43210', now()->toDateString());
        $this->actingAs($user)->get(route('invoices.show', $invoice))->assertOk()->assertSee('sms:+919876543210?&amp;body=', false)->assertDontSee('SMS is not available yet');
        $invoice->customer->forceFill(['phone' => null])->save();
        $this->get(route('invoices.show', $invoice))->assertOk()->assertDontSee('sms:+', false);
    }

    public function test_the_dashboard_shows_last_month_until_this_month_has_a_sale(): void
    {
        $this->travelTo('2027-02-01 10:00:00');
        [$user, $invoice] = $this->invoice('9876543210', '2027-01-20');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('No invoices in February yet')->assertSee('January: ₹5,900');
        $invoice->forceFill(['invoice_date' => '2027-02-01'])->save();
        app()->forgetScopedInstances();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('January: ₹');
    }

    public function test_the_sign_up_form_asks_for_the_four_policies_and_nothing_optional(): void
    {
        foreach (['/', '/register'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('marketing_opt_in', false)->assertDontSee('whatsapp_opt_in', false)->assertSee(route('pages.cookies'), false)->assertSee('name="terms_accepted"', false)->assertSee('name="password_confirmation"', false);
        }
    }
}
