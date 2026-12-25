<?php

namespace Tests\Feature;

use App\Models\CompanyMember;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\User;
use App\Support\Offline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

class OfflineWorkTest extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    private $biz;
    private User $owner;
    private $customer;
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWorkflow();
        $this->biz = $this->makeBusiness(['name' => 'Counter Stores']);
        $this->owner = $this->ownerOf($this->biz);
        $this->customer = $this->customerOf($this->biz, '27', ['name' => 'Patil Constructions']);
        $this->key = $this->actingAs($this->owner)->getJson(route('offline.session'))->assertOk()->json('key');
    }

    private function entry(string $id, string $route, array $data, $param = [], ?string $key = null)
    {
        return $this->actingAs($this->owner)->withHeaders(['X-Offline-Id' => $id, 'X-Offline-Key' => $key ?? $this->key, 'Accept' => 'application/json'])
            ->post(route($route, $param), $data);
    }

    private function bill(array $more = []): array
    {
        return $more + ['customer_id' => $this->customer->id, 'invoice_date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'currency' => 'INR',
            'items' => [['description' => 'Rice 25 kg', 'hsn_sac' => '10063020', 'quantity' => 2, 'unit' => 'BAG', 'rate' => 1000, 'gst_rate' => 5]]];
    }

    public function test_a_bill_made_offline_is_saved_once_and_issued_once_however_often_it_is_sent(): void
    {
        $first = $this->entry('entry-0001', 'invoices.store', $this->bill())->assertOk();
        $invoice = Invoice::sole();
        $this->assertStringContainsString('/invoices/' . $invoice->id, $first->json('url'));
        $this->entry('entry-0001', 'invoices.store', $this->bill())->assertOk()->assertJson(['repeat' => true, 'url' => $first->json('url')]);
        $this->assertSame(1, Invoice::count());

        $said = $this->entry('entry-0001:i', 'invoices.finalize', [], $invoice)->assertOk()->json('message');
        $number = $invoice->fresh()->invoice_number;
        $this->assertStringContainsString($number, $said);
        $this->entry('entry-0001:i', 'invoices.finalize', [], $invoice)->assertOk()->assertJson(['message' => $said]);
        $this->assertSame($number, $invoice->fresh()->invoice_number);
        $this->assertSame(['entry-0001', 'entry-0001:i'],
            array_keys($this->getJson(route('offline.session', ['ids' => 'entry-0001,entry-0001:i,entry-none']))->json('done')));

        // The message was given in the answer; the next page does not repeat it.
        $this->get(route('dashboard'))->assertOk()->assertDontSee($said);
    }

    public function test_a_refused_entry_leaves_nothing_behind_and_can_be_corrected_and_sent(): void
    {
        $bad = $this->bill();
        $bad['items'][0]['quantity'] = 0;
        $this->assertNotSame('', $this->entry('entry-0002', 'invoices.store', $bad)->assertStatus(422)->json('message'));
        $this->assertSame([0, 0], [Invoice::count(), DB::table('offline_entries')->count()]);

        // A closed year answers with a redirect; it must not read as saved.
        $this->biz->update(['books_locked_until' => now()->toDateString()]);
        $this->assertStringContainsString('locked', $this->entry('entry-0002', 'invoices.store', $this->bill())->assertStatus(422)->json('message'));
        $this->biz->update(['books_locked_until' => null]);

        // Corrected on the ordinary form, which carries the id along.
        $this->flushHeaders()->actingAs($this->owner)->post(route('invoices.store'), $this->bill(['_offline_id' => 'entry-0002']))->assertRedirect(route('invoices.show', Invoice::sole()));
        $this->entry('entry-0002', 'invoices.store', $this->bill())->assertOk()->assertJson(['repeat' => true]);
        $this->assertSame(1, Invoice::count());
    }

    public function test_every_kind_of_entry_is_accepted_and_answered(): void
    {
        $this->entry('entry-cust', 'customers.quick-create', ['name' => 'Asha Stores', 'state_id' => $this->customer->state_id])->assertOk()
            ->assertJsonPath('id', Customer::where('name', 'Asha Stores')->value('id'));
        $this->entry('entry-cus2', 'customers.store', ['name' => 'Ravi', 'state_id' => $this->customer->state_id, 'country' => 'India'])->assertOk();
        $this->entry('entry-item', 'products.quick-create', ['name' => 'Salt', 'rate' => 20, 'gst_rate' => 0])->assertOk()->assertJsonStructure(['id']);
        $this->entry('entry-itm2', 'products.store', ['name' => 'Sugar', 'kind' => 'goods', 'hsn_sac' => '17019990', 'unit' => 'KGS', 'rate' => 45, 'gst_rate' => 5, 'is_active' => 1])->assertOk();
        $this->entry('entry-exp1', 'finance.expenses.store', ['entry_date' => now()->toDateString(), 'category' => 'rent', 'description' => 'Shop rent', 'amount' => 9000, 'payment_method' => 'bank'])->assertOk();
        $this->entry('entry-quot', 'quotations.store', ['customer_id' => $this->customer->id, 'quote_date' => now()->toDateString(), 'valid_until' => now()->addDays(15)->toDateString(),
            'items' => [['description' => 'Rice', 'hsn_sac' => '10063020', 'quantity' => 1, 'unit' => 'BAG', 'rate' => 1000, 'gst_rate' => 5]]])->assertOk();
        $this->assertSame(1, Quotation::count());
        $this->entry('entry-memo', 'finance.cash-memos.store', ['memo_date' => now()->toDateString(), 'seller_name' => 'Tea stall', 'payment_mode' => 'cash', 'gst_rate' => 0, 'expense_category' => 'office_supplies',
            'items' => [['description' => 'Tea', 'quantity' => 1, 'rate' => 50]]])->assertOk();

        $this->flushHeaders();
        $invoice = $this->webIssued($this->owner, $this->customer, $this->bill()['items']);
        foreach ([1, 2] as $try) {
            $this->entry('entry-paid', 'invoices.payments', ['amount' => 500, 'method' => 'cash', 'received_at' => now()->toDateString()], $invoice)->assertOk();
        }
        $this->assertSame(1, Payment::count());
    }

    public function test_an_entry_of_another_business_is_not_saved_here(): void
    {
        $this->entry('entry-0003', 'invoices.store', $this->bill(), [], 'some-other-key')->assertStatus(409);
        $this->assertSame(0, Invoice::count());
    }

    public function test_pages_say_whose_copy_they_are_and_signed_out_pages_clear_the_copies(): void
    {
        $this->actingAs($this->owner)->get(route('invoices.create'))->assertOk()->assertHeader('X-Offline-Copy', $this->key)->assertSee('name="offline"', false);
        $this->get(route('products.search', ['all' => 1]))->assertHeader('X-Offline-Copy', $this->key);
        foreach ([route('products.search', ['q' => 'a']), route('company.edit'), route('profile.edit'), route('invoices.index', ['tour' => 1])] as $url) {
            $this->get($url)->assertHeaderMissing('X-Offline-Copy');
        }
        // Every page named to keep ready opens and may be kept.
        foreach (Offline::readyPages() as $url) {
            $this->get($url)->assertOk()->assertHeader('X-Offline-Copy', $this->key);
        }
        auth()->logout();
        $this->get(route('login'))->assertOk()->assertHeader('X-Offline-Copy', 'clear');
    }

    public function test_background_requests_leave_the_messages_for_the_next_page(): void
    {
        // One browser: the same session cookie on every request.
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
        $this->actingAs($this->owner)->from(route('products.create'))->post(route('products.store'), ['name' => 'Fan regulator', 'rate' => 'abc'])->assertRedirect(route('products.create'));
        $this->getJson(route('offline.session'))->assertOk();
        $this->withHeader('X-Offline-Ready', '1')->get(route('products.create'))->assertOk()->assertDontSee('Fan regulator')->assertHeader('X-Offline-Copy', $this->key);
        // The person's own page still has what was typed, and is not the copy to keep.
        $this->flushHeaders()->get(route('products.create'))->assertOk()->assertSee('Fan regulator')->assertHeaderMissing('X-Offline-Copy');
    }

    public function test_billing_staff_work_offline_under_their_own_key(): void
    {
        $staff = User::factory()->create(['active_company_id' => $this->biz->id]);
        CompanyMember::create(['company_id' => $this->biz->id, 'user_id' => $staff->id, 'email' => $staff->email, 'role' => 'staff', 'token' => 'x', 'invited_by' => $this->owner->id, 'accepted_at' => now()]);
        $key = $this->actingAs($staff)->getJson(route('offline.session'))->assertOk()->json('key');
        $this->assertNotSame($this->key, $key);
        $this->actingAs($staff)->get(route('invoices.create'))->assertOk()->assertHeader('X-Offline-Copy', $key);
        $send = fn (string $route, array $data) => $this->actingAs($staff)->withHeaders(['X-Offline-Id' => 'entry-staff', 'X-Offline-Key' => $key, 'Accept' => 'application/json'])->post(route($route), $data);
        $send('finance.expenses.store', ['entry_date' => now()->toDateString(), 'category' => 'rent', 'amount' => 1, 'payment_method' => 'cash'])->assertStatus(403);
        $send('invoices.store', $this->bill())->assertOk();
        $this->assertSame($this->biz->id, Invoice::sole()->company_id);
    }
}
