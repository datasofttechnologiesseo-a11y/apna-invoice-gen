<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * On a slow connection the reply to Save can be lost and the same form sent
 * again. That must leave one draft, not two.
 */
class InvoiceSentTwiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $state = State::firstOrCreate(['gst_code' => '27'], ['code' => 'MH', 'name' => 'Maharashtra']);
        $this->user = User::factory()->create(['email_verified_at' => now()]);
        $company = Company::forceCreate(['user_id' => $this->user->id, 'name' => 'Sharma Electricals', 'state_id' => $state->id, 'country' => 'India', 'invoice_prefix' => 'SE']);
        $this->customer = Customer::forceCreate(['user_id' => $this->user->id, 'company_id' => $company->id, 'name' => 'Deshmukh Builders', 'state_id' => $state->id, 'country' => 'India']);
    }

    private function form(array $with = []): array
    {
        return $with + [
            'form_key' => 'a1b2', 'customer_id' => $this->customer->id, 'invoice_date' => now()->toDateString(), 'currency' => 'INR',
            'items' => [['description' => 'Wiring', 'hsn_sac' => '9954', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18]],
        ];
    }

    public function test_the_same_form_sent_twice_is_saved_once(): void
    {
        $this->actingAs($this->user)->post(route('invoices.store'), $this->form())->assertSessionHasNoErrors();
        $first = Invoice::sole();
        $this->post(route('invoices.store'), $this->form())
            ->assertRedirect(route('invoices.show', $first))
            ->assertSessionHas('status', 'This was already saved the first time. No second copy was made.');

        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, $first->items()->count());
    }

    public function test_a_changed_or_a_new_form_is_a_new_invoice(): void
    {
        $this->actingAs($this->user)->post(route('invoices.store'), $this->form());
        $this->post(route('invoices.store'), $this->form(['notes' => 'Second visit']));
        $this->post(route('invoices.store'), $this->form(['form_key' => 'c3d4']));
        $this->assertSame(3, Invoice::count());

        // A form without the key (an old open tab) works as it always did.
        $this->post(route('invoices.store'), array_diff_key($this->form(), ['form_key' => 1]));
        $this->post(route('invoices.store'), array_diff_key($this->form(), ['form_key' => 1]));
        $this->assertSame(5, Invoice::count());
    }

    public function test_a_draft_deleted_since_does_not_block_saving_again(): void
    {
        $this->actingAs($this->user)->post(route('invoices.store'), $this->form());
        Invoice::sole()->delete();
        $this->post(route('invoices.store'), $this->form());
        $this->assertSame(1, Invoice::count());
    }

    public function test_the_form_offers_the_kept_copy_and_the_saved_page_clears_it(): void
    {
        $this->actingAs($this->user)->get(route('invoices.create'))->assertOk()
            ->assertSee('id="kept-invoice"', false)->assertSee('name="form_key"', false);
        $this->followingRedirects()->post(route('invoices.store'), $this->form())->assertOk()
            ->assertSee("localStorage.removeItem(k)", false)->assertSee('"keptInvoice:' . $this->user->id . ':', false);
        // Only on the page right after saving.
        $this->get(route('invoices.show', Invoice::sole()))->assertDontSee('keptInvoice:' . $this->user->id . ':', false);
    }
}
