<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\State;
use App\Models\User;
use App\Models\Vendor;
use App\Services\SpokenBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Speaking a quotation, a purchase invoice and a cash memo: the same
 * sentence reading as "Speak the bill", with the supplier matched against
 * the vendors and the saved purchase price used on what is bought.
 */
class SpokenDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private State $mh;
    private Customer $patil;
    private Vendor $punePipes;
    private Product $pipe;
    private Product $panel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra', 'code' => 'MH']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->recycle($this->user)->create(['state_id' => $this->mh->id, 'gstin' => '27ABCDE1234F1Z0', 'composition_dealer' => false]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();

        $this->patil = Customer::factory()->recycle($this->user)->recycle($this->company)->create(['name' => 'Patil Constructions', 'state_id' => $this->mh->id, 'gstin' => null]);
        $vendor = fn (string $name) => Vendor::create(['user_id' => $this->user->id, 'company_id' => $this->company->id, 'name' => $name, 'state_id' => $this->mh->id]);
        $this->punePipes = $vendor('Pune Pipes');
        $vendor('Ganesh Hardware');

        $item = fn (string $name, float $rate, ?float $buy, float $gst, string $hsn, string $kind = 'goods') => Product::create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'name' => $name, 'kind' => $kind, 'rate' => $rate,
            'purchase_rate' => $buy, 'gst_rate' => $gst, 'hsn_sac' => $hsn, 'unit' => 'NOS', 'is_active' => true,
        ]);
        $this->pipe = $item('PVC pipe', 420, 320, 18, '39172390');
        $this->panel = $item('LED panel', 1450, 1100, 12, '94054900');
    }

    private function read(string $said, string $kind): array
    {
        return app(SpokenBill::class)->read($said, $this->company->fresh(), [], $kind);
    }

    public function test_a_purchase_finds_the_supplier_and_the_purchase_price(): void
    {
        $r = $this->read('Bought 50 PVC pipes from Pune Pipes plus 18% GST', 'purchase');
        $this->assertTrue($r['ok']);
        $this->assertSame($this->punePipes->id, $r['customer']['id']);
        $this->assertSame($this->pipe->id, $r['lines'][0]['product_id']);
        $this->assertEqualsWithDelta(50, $r['lines'][0]['quantity'], 0.001);
        // No price said: what it was last bought for, not the selling price.
        $this->assertEqualsWithDelta(320, $r['lines'][0]['rate'], 0.001);

        $r = $this->read('maine Pune Pipes se 20 PVC pipe kharide 300 rupaye each', 'purchase');
        $this->assertSame($this->punePipes->id, $r['customer']['id']);
        $this->assertEqualsWithDelta(300, $r['lines'][0]['rate'], 0.001);
        $this->assertEqualsWithDelta(20, $r['lines'][0]['quantity'], 0.001);

        // A supplier not saved yet is named as heard.
        $r = $this->read('purchased 10 bags cement from Shree Balaji Traders at 380 each', 'purchase');
        $this->assertTrue($r['customer']['is_new']);
        $this->assertSame('Shree Balaji Traders', $r['customer']['name']);
        $this->assertEqualsWithDelta(380, $r['lines'][0]['rate'], 0.001);

        // A customer's name is not a supplier.
        $r = $this->read('bought 5 PVC pipes from Patil Constructions', 'purchase');
        $this->assertNull($r['customer']['id']);
    }

    public function test_a_quotation_reads_like_a_bill(): void
    {
        $r = $this->read('Make a quotation for Patil Constructions, 20 LED panels at 1400 each with 12% GST', 'quotation');
        $this->assertTrue($r['ok']);
        $this->assertSame($this->patil->id, $r['customer']['id']);
        $this->assertSame($this->panel->id, $r['lines'][0]['product_id']);
        $this->assertEqualsWithDelta(1400, $r['lines'][0]['rate'], 0.001);
        $this->assertEqualsWithDelta(12, $r['lines'][0]['gst_rate'], 0.001);
    }

    public function test_a_cash_memo_carries_no_gst_unless_it_is_said(): void
    {
        $r = $this->read('Ganesh kirana se 5 kg chai patti 400 rupaye kilo, cash memo banao', 'cash_memo');
        $this->assertSame('Ganesh Kirana', $r['customer']['name']);
        $line = $r['lines'][0];
        $this->assertSame('Chai patti', $line['description']);
        $this->assertSame('KGS', $line['unit']);
        // "400 rupaye kilo" is the price of one kilo.
        $this->assertSame('each', $line['amount_is']);
        $this->assertEqualsWithDelta(400, $line['rate'], 0.001);
        $this->assertEqualsWithDelta(0, $line['gst_rate'], 0.001);
        $this->assertNotContains('"chai patti" is not a saved item. It is on the bill as said. Enter its HSN code before saving.', $r['notes']);
        $this->assertEqualsWithDelta(5, $this->read('bought 2 brooms from Laxmi Stores at 150 each plus 5% GST', 'cash_memo')['lines'][0]['gst_rate'], 0.001);
    }

    public function test_a_composition_dealer_still_pays_gst_on_purchases(): void
    {
        $this->company->forceFill(['composition_dealer' => true])->save();
        $this->assertEqualsWithDelta(18, $this->read('bought 5 PVC pipes from Pune Pipes at 320 each plus 18% GST', 'purchase')['lines'][0]['gst_rate'], 0.001);
        $this->assertEqualsWithDelta(0, $this->read('quotation for Patil Constructions 5 PVC pipes at 420 each 18% GST', 'quotation')['lines'][0]['gst_rate'], 0.001);
    }

    public function test_each_form_opens_filled_in(): void
    {
        $this->actingAs($this->user);

        // Quotation.
        $url = $this->postJson(route('invoices.spoken'), ['text' => 'quotation for Patil Constructions 20 LED panels at 1400 each', 'kind' => 'quotation'])
            ->assertOk()->json('url');
        $this->assertStringContainsString('/quotations/create?spoken=', $url);
        $page = $this->get($url)->assertOk()->assertSee('Quotation filled from what you said')->getContent();
        $this->assertMatchesRegularExpression('/<option value="' . $this->patil->id . '"\s+selected/', $page);
        $this->assertStringContainsString('"description":"LED panel"', $page);

        // Purchase invoice, supplier on the books.
        $res = $this->postJson(route('invoices.spoken'), ['text' => 'bought 50 PVC pipes from Pune Pipes at 320 each plus 18% GST', 'kind' => 'purchase'])->assertOk();
        $this->assertSame('Pune Pipes', $res->json('summary.customer'));
        $page = $this->get($res->json('url'))->assertOk()->assertSee('Purchase invoice filled from what you said')->getContent();
        $this->assertStringContainsString('name="vendor_id" value="' . $this->punePipes->id . '"', $page);
        $this->assertStringContainsString('"product_id":"' . $this->pipe->id . '"', $page);

        // Purchase invoice, new supplier: the new vendor box opens with the name.
        $url = $this->postJson(route('invoices.spoken'), ['text' => 'bought 10 cement bags from Shree Balaji Traders at 380 each', 'kind' => 'purchase'])->json('url');
        $page = $this->get($url)->assertOk()->assertSee('Shree Balaji Traders is not in your vendors yet.')->getContent();
        $this->assertStringContainsString('"prefillVendor":{"name":"Shree Balaji Traders","open":true}', $page);

        // Cash memo: the seller is written in, GST as said.
        $url = $this->postJson(route('invoices.spoken'), ['text' => 'bought 4 brooms from Laxmi Stores for 600 rupees including 5% GST', 'kind' => 'cash_memo'])
            ->assertOk()->json('url');
        $this->assertStringContainsString('/cash-memos/create?spoken=', $url);
        $page = $this->get($url)->assertOk()->assertSee('Cash memo filled from what you said')->getContent();
        $this->assertStringContainsString('value="Laxmi Stores"', $page);
        $this->assertStringContainsString('"description":"Brooms"', $page);
        // ₹600 for 4 including 5%: ₹142.86 each before GST.
        $this->assertStringContainsString('"rate":142.86', $page);

        // Something that is not a purchase.
        $this->postJson(route('invoices.spoken'), ['text' => 'hello can you hear me', 'kind' => 'purchase'])->assertStatus(422)
            ->assertJson(['message' => 'That did not sound like a purchase. Say what was bought, how many and the price.']);
        // An unknown kind is refused.
        $this->postJson(route('invoices.spoken'), ['text' => 'bought 2 pipes', 'kind' => 'salary'])->assertStatus(422);
    }

    public function test_each_new_form_has_the_speak_button(): void
    {
        $this->actingAs($this->user);
        $this->get(route('quotations.create'))->assertOk()->assertSee('Speak the quotation');
        $this->get(route('quotations.create', ['type' => 'proforma']))->assertOk();
        $this->get(route('purchases.create'))->assertOk()->assertSee('Speak the purchase')->assertSee('Bought 50 PVC pipes from Pune Pipes');
        $this->get(route('finance.cash-memos.create'))->assertOk()->assertSee('Speak the cash memo');
        $this->get(route('purchases.index'))->assertOk()->assertSee('Speak a purchase');
        $this->get(route('quotations.index'))->assertOk()->assertSee('Speak a quotation');
        $this->get(route('finance.cash-memos.index'))->assertOk()->assertSee('Speak a cash memo');
    }
}
