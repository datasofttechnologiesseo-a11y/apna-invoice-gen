<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The mobile app shows fewer fields than the website and works on weak
 * connections: saving from it must not lose what it does not show, and must
 * not save the same thing twice.
 */
class AppSavesSafelyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private Customer $customer;
    private State $state;

    protected function setUp(): void
    {
        parent::setUp();
        $this->state = State::firstOrCreate(['gst_code' => '27'], ['code' => 'MH', 'name' => 'Maharashtra']);
        $this->user = User::factory()->create(['email_verified_at' => now()]);
        $this->company = Company::forceCreate(['user_id' => $this->user->id, 'name' => 'Sharma Electricals', 'state_id' => $this->state->id, 'country' => 'India', 'invoice_prefix' => 'SE']);
        $this->customer = $this->customer('Deshmukh Builders');
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        Sanctum::actingAs($this->user);
    }

    private function customer(string $name): Customer
    {
        return Customer::forceCreate(['user_id' => $this->user->id, 'company_id' => $this->company->id, 'name' => $name, 'state_id' => $this->state->id, 'country' => 'India']);
    }

    private function line(array $with = []): array
    {
        return $with + ['description' => 'Wiring', 'hsn_sac' => '9954', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18];
    }

    private function body(array $with = []): array
    {
        return $with + ['customer_id' => $this->customer->id, 'invoice_date' => now()->toDateString(), 'items' => [$this->line()]];
    }

    private function fullDraft(): Invoice
    {
        $id = $this->postJson('/api/invoices', $this->body([
            'due_date' => now()->addDays(45)->toDateString(), 'reverse_charge' => true, 'notes' => 'Second floor', 'terms' => 'Net 45',
            'transporter_name' => 'VRL Logistics', 'vehicle_number' => 'MH12AB1234', 'transport_mode' => 'Road',
            'ship_to_name' => 'Site office', 'ship_to_city' => 'Pune', 'ship_to_state_id' => $this->state->id,
            'paid_amount' => 300, 'paid_method' => 'upi', 'paid_reference' => 'UPI-77',
        ]))->assertCreated()->json('data.id');

        return Invoice::findOrFail($id);
    }

    public function test_fields_the_app_does_not_send_stay_on_the_draft(): void
    {
        $draft = $this->fullDraft();
        $this->putJson("/api/invoices/{$draft->id}", $this->body(['items' => [$this->line(['rate' => 1200.50])]]))->assertOk();

        $draft->refresh();
        $this->assertSame('1200.50', $draft->subtotal);
        $this->assertTrue((bool) $draft->reverse_charge);
        $this->assertSame(['VRL Logistics', 'MH12AB1234', 'Road', 'Site office', 'Pune', 'Second floor', 'Net 45'],
            [$draft->transporter_name, $draft->vehicle_number, $draft->transport_mode, $draft->ship_to_name, $draft->ship_to_city, $draft->notes, $draft->terms]);
        $this->assertEquals(300, $draft->paid_amount);
        $this->assertSame('UPI-77', $draft->paid_reference);
        $this->assertEquals((float) $draft->grand_total - 300, (float) $draft->balance);
        $this->assertSame(now()->addDays(45)->toDateString(), $draft->due_date->toDateString());
    }

    public function test_a_field_sent_empty_is_cleared_and_a_new_customer_drops_the_old_delivery_address(): void
    {
        $draft = $this->fullDraft();
        $this->putJson("/api/invoices/{$draft->id}", $this->body([
            'customer_id' => $this->customer('Patil Stores')->id, 'notes' => null, 'due_date' => null, 'paid_amount' => 0,
        ]))->assertOk();

        $draft->refresh();
        $this->assertNull($draft->notes);
        $this->assertNull($draft->due_date);
        $this->assertNull($draft->ship_to_name);
        $this->assertNull($draft->ship_to_city);
        $this->assertEquals(0, $draft->paid_amount);
        $this->assertSame('Net 45', $draft->terms);
    }

    public function test_an_exempt_item_stays_exempt_and_cess_is_charged_when_the_app_does_not_say(): void
    {
        $base = ['user_id' => $this->user->id, 'company_id' => $this->company->id, 'unit' => 'NOS', 'rate' => 100, 'kind' => 'goods', 'is_active' => true];
        $milk = Product::forceCreate($base + ['name' => 'Milk', 'hsn_sac' => '0401', 'gst_rate' => 0, 'tax_category' => 'exempt']);
        $cola = Product::forceCreate($base + ['name' => 'Cola', 'hsn_sac' => '2202', 'gst_rate' => 40, 'cess_rate' => 12]);

        $res = $this->postJson('/api/invoices', $this->body(['items' => [
            ['product_id' => $milk->id, 'description' => 'Milk', 'hsn_sac' => '0401', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 0],
            ['product_id' => $cola->id, 'description' => 'Cola', 'hsn_sac' => '2202', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 40],
        ]]))->assertCreated();

        $this->assertSame('exempt', $res->json('data.items.0.tax_category'));
        $this->assertEquals(12, $res->json('data.items.1.cess_amount'));
        $this->assertEquals(252, $res->json('data.grand_total'));

        // What the API returned can be sent back as it is.
        $again = $this->putJson('/api/invoices/' . $res->json('data.id'), $this->body(['items' => $res->json('data.items')]))->assertOk();
        $this->assertSame('exempt', $again->json('data.items.0.tax_category'));
        $this->assertEquals(252, $again->json('data.grand_total'));
    }

    public function test_the_same_save_sent_again_is_saved_once(): void
    {
        $key = ['Idempotency-Key' => 'app-1'];
        $first = $this->postJson('/api/invoices', $this->body(), $key)->assertCreated();
        $second = $this->postJson('/api/invoices', $this->body(), $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Invoice::count());

        // Different contents, a different key, or no key: a new invoice.
        $this->postJson('/api/invoices', $this->body(['notes' => 'x']), $key)->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
        $this->postJson('/api/invoices', $this->body(), ['Idempotency-Key' => 'app-2'])->assertCreated();
        $this->postJson('/api/invoices', $this->body())->assertCreated();
        $this->assertSame(4, Invoice::count());
    }

    public function test_a_payment_sent_again_is_one_receipt_and_a_refused_save_can_be_retried(): void
    {
        $id = $this->postJson('/api/invoices', $this->body())->json('data.id');
        $pay = ['amount' => 400, 'method' => 'cash', 'received_at' => now()->toDateString()];
        $key = ['Idempotency-Key' => 'pay-1'];

        // Refused: still a draft. The refusal is not remembered.
        $this->postJson("/api/invoices/{$id}/payments", $pay, $key)->assertStatus(422);
        $this->postJson("/api/invoices/{$id}/finalize")->assertOk();
        $receipt = $this->postJson("/api/invoices/{$id}/payments", $pay, $key)->assertCreated()->json('data.receipt_number');
        $this->assertSame($receipt, $this->postJson("/api/invoices/{$id}/payments", $pay, $key)->assertCreated()->json('data.receipt_number'));
        $this->assertSame(1, Payment::count());
    }

    public function test_one_users_key_never_answers_another_user(): void
    {
        $key = ['Idempotency-Key' => 'shared'];
        $this->postJson('/api/customers', ['name' => 'Asha', 'state_id' => $this->state->id, 'country' => 'India'], $key)->assertCreated();
        $other = User::factory()->create(['email_verified_at' => now()]);
        $other->ensureCompany();
        Sanctum::actingAs($other->fresh());
        $this->postJson('/api/customers', ['name' => 'Asha', 'state_id' => $this->state->id, 'country' => 'India'], $key)
            ->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(1, $other->fresh()->customers()->count());
    }

    public function test_a_draft_can_be_previewed_as_a_pdf(): void
    {
        $id = $this->postJson('/api/invoices', $this->body())->json('data.id');
        $this->getJson("/api/invoices/{$id}/pdf")->assertStatus(422);
        $this->get("/api/invoices/{$id}/pdf?preview=1")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
