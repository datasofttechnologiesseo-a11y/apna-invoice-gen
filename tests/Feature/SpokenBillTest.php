<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\State;
use App\Models\User;
use App\Services\SpokenBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * "Speak the bill": one sentence, spoken or typed, read into customer, items,
 * price and GST. These are the sentences the reading is held to.
 */
class SpokenBillTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private State $mh;
    private Customer $dheeraj;
    private Customer $sharma;
    private Product $laptop;
    private Product $sugar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra', 'code' => 'MH']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->recycle($this->user)->create(['state_id' => $this->mh->id, 'gstin' => '27ABCDE1234F1Z0', 'composition_dealer' => false]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();

        $make = fn (string $name) => Customer::factory()->recycle($this->user)->recycle($this->company)->create(['name' => $name, 'state_id' => $this->mh->id, 'gstin' => null]);
        $this->dheeraj = $make('Dheeraj Raj Singh');
        $this->sharma = $make('Sharma Traders');
        $make('Rajesh Kumar');

        $item = fn (string $name, float $rate, float $gst, string $hsn, string $unit = 'NOS') => Product::create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'name' => $name, 'rate' => $rate,
            'gst_rate' => $gst, 'hsn_sac' => $hsn, 'unit' => $unit, 'is_active' => true,
        ]);
        $this->laptop = $item('Laptop', 45000, 18, '84713010');
        $this->sugar = $item('Sugar', 45, 5, '17019990', 'KGS');
        $item('MCB 32 A, double pole', 640, 18, '85362030');
        $item('MCB 16 A, single pole', 210, 18, '85362030');
    }

    private function read(string $said, array $as = []): array
    {
        return app(SpokenBill::class)->read($said, $this->company->fresh(), $as);
    }

    public function test_the_owners_own_sentence_becomes_a_bill(): void
    {
        $r = $this->read('i have sold 3 computers to DHeeraj Raj singh for 230000 rupees with GST 18%, create abill');

        $this->assertTrue($r['ok']);
        $this->assertSame($this->dheeraj->id, $r['customer']['id']);
        $this->assertCount(1, $r['lines']);
        $line = $r['lines'][0];
        $this->assertSame('Computers', $line['description']);
        $this->assertNull($line['product_id']);
        $this->assertEqualsWithDelta(3.0, $line['quantity'], 0.0001);
        // "for 230000" is the price of all three, GST on top.
        $this->assertSame('total', $line['amount_is']);
        $this->assertEqualsWithDelta(76666.67, $line['rate'], 0.001);
        $this->assertEqualsWithDelta(18.0, $line['gst_rate'], 0.0001);
        $this->assertFalse($r['gst']['included']);
        $this->assertContains('"computers" is not a saved item. It is on the bill as said. Enter its HSN code before saving.', $r['notes']);
        $this->assertContains('₹230000 does not divide evenly by 3, so the line comes to ₹230000.01.', $r['notes']);
    }

    public static function sentences(): array
    {
        // sentence, customer, [[item, qty, rate, gst, unit], ...]
        return [
            'recognizer style, lakh and percent words' => [
                'Sold three computers to Dheeraj Raj Singh for 2 lakh 40 thousand rupees with 18 percent GST create a bill',
                'Dheeraj Raj Singh', [['Computers', 3, 80000, 18, null]],
            ],
            'rupee sign and commas' => [
                'Sold 3 computers to Dheeraj Raj Singh for ₹2,40,000 plus 18% GST',
                'Dheeraj Raj Singh', [['Computers', 3, 80000, 18, null]],
            ],
            'price of each, saved item' => [
                'Bill for Sharma Traders, 2 laptops at 45000 each, GST 18%',
                'Sharma Traders', [['Laptop', 2, 45000, 18, 'NOS']],
            ],
            'two items' => [
                'Bill for Sharma Traders 2 laptops at 44000 each and 5 kg sugar at 48 rupees per kg',
                'Sharma Traders', [['Laptop', 2, 44000, 18, 'NOS'], ['Sugar', 5, 48, 5, 'KGS']],
            ],
            'saved item, saved price and rate when none are said' => [
                'make an invoice for Sharma Traders for 10 kg sugar',
                'Sharma Traders', [['Sugar', 10, 45, 5, 'KGS']],
            ],
            'GST included in the price' => [
                'Sold 1 laptop to Sharma Traders for 59000 rupees including 18% GST',
                'Sharma Traders', [['Laptop', 1, 50000, 18, 'NOS']],
            ],
            'no GST' => [
                'Sold 2 chairs to Sharma Traders for 3000 rupees without GST',
                'Sharma Traders', [['Chairs', 2, 1500, 0, null]],
            ],
            'customer first, Hindi in English letters' => [
                'Dheeraj Raj Singh ko 3 computer 240000 rupaye mein beche 18% GST ke saath, bill banao',
                'Dheeraj Raj Singh', [['Computer', 3, 80000, 18, null]],
            ],
            'Hindi rate per unit' => [
                'Sharma Traders ko 5 kilo sugar 48 rupaye kilo ke hisab se diya hai bill bana do',
                'Sharma Traders', [['Sugar', 5, 48, 5, 'KGS']],
            ],
            'name said the way it sounds' => [
                'sold 2 laptops to Dhiraj Raj Singh at 45000 each',
                'Dheeraj Raj Singh', [['Laptop', 2, 45000, 18, 'NOS']],
            ],
            'customer after the price' => [
                '2 laptops for 90000 rupees to Sharma Traders with GST 18 percent',
                'Sharma Traders', [['Laptop', 2, 45000, 18, 'NOS']],
            ],
            'k for thousand, a for one' => [
                'sold a laptop to Sharma Traders for 45k',
                'Sharma Traders', [['Laptop', 1, 45000, 18, 'NOS']],
            ],
            'item with numbers in its name' => [
                'sold 10 MCB 32 A double pole to Sharma Traders at 640 rupees each',
                'Sharma Traders', [['MCB 32 A, double pole', 10, 640, 18, 'NOS']],
            ],
        ];
    }

    #[DataProvider('sentences')]
    public function test_sentences_are_read(string $said, string $customer, array $lines): void
    {
        $r = $this->read($said);

        $this->assertTrue($r['ok'], $said);
        $this->assertSame($customer, $r['customer']['name'], 'customer in: ' . $said . ' | notes: ' . implode(' / ', $r['notes']));
        $this->assertNotNull($r['customer']['id']);
        $got = array_map(fn ($l) => [$l['description'], (float) $l['quantity'], (float) $l['rate'], (float) $l['gst_rate'], $l['unit']], $r['lines']);
        $want = array_map(fn ($l) => [$l[0], (float) $l[1], (float) $l[2], (float) $l[3], $l[4]], $lines);
        $this->assertEquals($want, $got, 'lines in: ' . $said . ' | notes: ' . implode(' / ', $r['notes']));
    }

    /**
     * What the owner's own browser heard on 10 Dec 2026 when trying it: "I have
     * sold" came through as "Hi I should", the GST was worded loosely, and a
     * first try stopped at a pause with only "I can you".
     */
    public function test_what_the_browser_really_heard_is_still_read(): void
    {
        $r = $this->read('Hi I should three computers for 130000 at the percentage of 18% GST');
        $this->assertTrue($r['ok']);
        $this->assertCount(1, $r['lines']);
        $this->assertSame('Computers', $r['lines'][0]['description']);
        $this->assertEqualsWithDelta(3.0, $r['lines'][0]['quantity'], 0.0001);
        $this->assertSame('total', $r['lines'][0]['amount_is']);
        $this->assertEqualsWithDelta(43333.33, $r['lines'][0]['rate'], 0.001);
        $this->assertEqualsWithDelta(18.0, $r['lines'][0]['gst_rate'], 0.0001);
        $this->assertNull($r['customer']['name']);
        $this->assertContains('No customer name was heard. Pick the customer.', $r['notes']);

        // A fragment is not a bill.
        foreach (['I can you', 'hello', 'can you hear me', 'ok so', 'testing the microphone', 'please make a bill'] as $noise) {
            $this->assertFalse($this->read($noise)['ok'], $noise);
        }
    }

    public static function looseWordings(): array
    {
        // sentence, customer (null: none said), item, qty, rate, gst
        return [
            ['Hi I should 3 computers to Dheeraj Raj Singh for 230000 rupees with GST 18%', 'Dheeraj Raj Singh', 'Computers', 3, 76666.67, 18],
            ['I want to sell 2 laptops to Sharma Traders at 45000 each', 'Sharma Traders', 'Laptop', 2, 45000, 18],
            ['ok so I am selling 2 laptops to Sharma Traders for 90000 and GST at the rate of 18 percent', 'Sharma Traders', 'Laptop', 2, 45000, 18],
            ['can you make a bill for Sharma Traders 4 chairs 6000 rupees with a GST of 12 percent', 'Sharma Traders', 'Chairs', 4, 1500, 12],
            ['hello I sold 2 chairs for 3000 rupees plus 18 percent tax on it to Sharma Traders please', 'Sharma Traders', 'Chairs', 2, 1500, 18],
            ['I should a laptop to Sharma Traders for 45000', 'Sharma Traders', 'Laptop', 1, 45000, 18],
            ['three computers 130000 GST 18', null, 'Computers', 3, 43333.33, 18],
            ['Sharma Traders 2 laptops 90000', 'Sharma Traders', 'Laptop', 2, 45000, 18],
            ['sold 5 kg sugar 240 to Sharma Traders', 'Sharma Traders', 'Sugar', 5, 48, 5],
            ['price 45000 quantity 2 laptops for Sharma Traders', 'Sharma Traders', 'Laptop', 2, 45000, 18],
            // "to" heard as "2", "for" as "4", "Dheeraj" as "the Raj"
            ['I have sold 3 computers 2 Dheeraj Raj Singh for 230000 rupees with GST 18%', 'Dheeraj Raj Singh', 'Computers', 3, 76666.67, 18],
            ['sold 3 computers to Dheeraj Raj Singh 4 230000 rupees with GST 18%', 'Dheeraj Raj Singh', 'Computers', 3, 76666.67, 18],
            ['I have sold 3 computers to the Raj Singh for 230000 rupees with GST 18% create a bill', 'Dheeraj Raj Singh', 'Computers', 3, 76666.67, 18],
        ];
    }

    #[DataProvider('looseWordings')]
    public function test_loose_wordings_are_read(string $said, ?string $customer, string $item, float $qty, float $rate, float $gst): void
    {
        $r = $this->read($said);
        $why = $said . ' | ' . json_encode([$r['customer']['name'], array_map(fn ($l) => [$l['description'], $l['quantity'], $l['rate'], $l['gst_rate']], $r['lines']), $r['notes']]);

        $this->assertTrue($r['ok'], $why);
        $this->assertSame($customer, $r['customer']['name'], $why);
        $this->assertCount(1, $r['lines'], $why);
        $this->assertSame($item, $r['lines'][0]['description'], $why);
        $this->assertEqualsWithDelta($qty, $r['lines'][0]['quantity'], 0.0001, $why);
        $this->assertEqualsWithDelta($rate, $r['lines'][0]['rate'], 0.005, $why);
        $this->assertEqualsWithDelta($gst, $r['lines'][0]['gst_rate'], 0.0001, $why);
    }

    public function test_a_new_name_is_offered_as_a_new_customer_and_never_matched_to_a_lookalike(): void
    {
        $r = $this->read('sold 2 laptops to Ramesh Kumar at 45000 each');

        // "Rajesh Kumar" is on the books and looks alike; it is offered, not picked.
        $this->assertNull($r['customer']['id']);
        $this->assertTrue($r['customer']['is_new']);
        $this->assertSame('Ramesh Kumar', $r['customer']['name']);
        $this->assertSame($this->mh->id, $r['customer']['state_id']);
        $this->assertSame(['Rajesh Kumar'], array_column($r['customer']['suggestions'], 'name'));
    }

    public function test_a_shared_word_like_traders_is_not_enough_to_offer_a_customer(): void
    {
        Customer::factory()->recycle($this->user)->recycle($this->company)->create(['name' => 'Kolhapur Traders', 'state_id' => $this->mh->id]);

        $r = $this->read('Mehta Traders ko 5 kilo sugar 48 rupaye kilo ke hisab se diya');

        // Sharma Traders and Kolhapur Traders are on the books; only "Traders" is alike.
        $this->assertTrue($r['customer']['is_new']);
        $this->assertSame('Mehta Traders', $r['customer']['name']);
        $this->assertSame([], $r['customer']['suggestions']);
    }

    public function test_a_price_that_could_be_for_one_or_for_all_can_be_read_the_other_way(): void
    {
        $r = $this->read('sold 3 computers to Sharma Traders worth 80000 rupees with 18% GST');
        $this->assertSame('total', $r['lines'][0]['amount_is']);
        $this->assertTrue($r['amount']['can_switch']);
        $this->assertEqualsWithDelta(26666.67, $r['lines'][0]['rate'], 0.001);

        $each = $this->read('sold 3 computers to Sharma Traders worth 80000 rupees with 18% GST', ['amount' => 'each']);
        $this->assertSame('each', $each['lines'][0]['amount_is']);
        $this->assertEqualsWithDelta(80000.0, $each['lines'][0]['rate'], 0.001);

        // The saved price settles it without asking: 44000 is near one laptop, not two.
        $saved = $this->read('sold 2 laptops to Sharma Traders worth 44000 rupees');
        $this->assertSame('each', $saved['lines'][0]['amount_is']);

        $included = $this->read('sold 1 laptop to Sharma Traders for 59000 rupees with 18% GST', ['gst' => 'included']);
        $this->assertEqualsWithDelta(50000.0, $included['lines'][0]['rate'], 0.001);
    }

    public function test_what_could_not_be_read_is_said_plainly(): void
    {
        $r = $this->read('sold 2 MCB to Sharma Traders for 1000 rupees with 17% GST and 10 percent discount');
        $this->assertNull($r['lines'][0]['product_id']);
        $this->assertContains('More than one saved item matches "MCB": MCB 32 A, double pole, MCB 16 A, single pole. Pick one on the line.', $r['notes']);
        $this->assertContains('GST 17% is not a GST rate. Choose the rate on the line.', $r['notes']);
        $this->assertContains('A discount was said. Enter it in the Discount box.', $r['notes']);

        $none = $this->read('create a bill');
        $this->assertFalse($none['ok']);
        $this->assertContains('No customer name was heard. Pick the customer.', $none['notes']);
        $this->assertContains('No item was heard. Say what was sold, how many and the price.', $none['notes']);

        $this->assertFalse($this->read('')['ok']);
    }

    public function test_a_composition_dealer_gets_no_gst_whatever_is_said(): void
    {
        $this->company->forceFill(['composition_dealer' => true])->save();
        $r = $this->read('sold 2 laptops to Sharma Traders at 45000 each with 18% GST');
        $this->assertEqualsWithDelta(0.0, $r['lines'][0]['gst_rate'], 0.0001);
        $this->assertContains('This business is under the composition scheme, so the bill carries no GST.', $r['notes']);
    }

    public function test_only_this_business_customers_and_items_are_matched(): void
    {
        $other = User::factory()->create();
        $theirs = Company::factory()->recycle($other)->create(['state_id' => $this->mh->id]);
        Customer::factory()->recycle($other)->recycle($theirs)->create(['name' => 'Gupta Stores', 'state_id' => $this->mh->id]);
        Product::create(['user_id' => $other->id, 'company_id' => $theirs->id, 'name' => 'Printer', 'rate' => 9000, 'gst_rate' => 18, 'hsn_sac' => '84433210', 'unit' => 'NOS', 'is_active' => true]);

        $r = $this->read('sold 1 printer to Gupta Stores for 9000 rupees');
        $this->assertNull($r['customer']['id']);
        $this->assertTrue($r['customer']['is_new']);
        $this->assertNull($r['lines'][0]['product_id']);
    }

    // ------------------------------------------------------------ on the web

    private const OWNERS = 'i have sold 3 computers to DHeeraj Raj singh for 230000 rupees with GST 18%, create abill';

    private function speak(string $said): string
    {
        $res = $this->actingAs($this->user)->postJson(route('invoices.spoken'), ['text' => $said])->assertOk();
        $this->assertStringContainsString('/invoices/create?spoken=', $res->json('url'));

        return $res->json('url');
    }

    public function test_the_sentence_opens_the_new_invoice_form_filled_in_and_saves_nothing(): void
    {
        $url = $this->speak(self::OWNERS);

        $page = $this->actingAs($this->user)->get($url)->assertOk();
        $page->assertSee('Bill filled from what you said. Check it, then save.');
        $page->assertSee('Heard: “' . self::OWNERS . '”', false);
        $page->assertSee('GST is added on top of the price.');
        $page->assertSee('The price already includes GST');
        // "for 230000" settles that it is the price of all three, so the other reading is not offered.
        $page->assertDontSee('It is the price of each');
        $page->assertViewHas('invoice', function ($invoice) {
            $line = $invoice->items->first();

            return $invoice->customer_id === $this->dheeraj->id && $invoice->items->count() === 1
                && $line->description === 'Computers' && (float) $line->quantity === 3.0
                && abs((float) $line->rate - 76666.67) < 0.001 && (float) $line->gst_rate === 18.0;
        });
        $this->assertSame(0, \App\Models\Invoice::count());

        // The other reading, without speaking again.
        $this->actingAs($this->user)->get($url . '&gst=included')->assertOk()
            ->assertSee('The price is taken as including GST.')
            ->assertViewHas('invoice', fn ($invoice) => abs((float) $invoice->items->first()->rate - 64971.75) < 0.001);
    }

    public function test_the_dialog_is_told_what_was_understood_and_what_is_missing(): void
    {
        $res = $this->actingAs($this->user)->postJson(route('invoices.spoken'), [
            'text' => 'Hi I should three computers for 130000 at the percentage of 18% GST',
        ])->assertOk();
        $res->assertJsonPath('summary.customer', null);
        $res->assertJsonPath('summary.lines', ['3 × Computers, ₹1,30,000 for all 3']);
        $res->assertJsonPath('summary.gst', 'GST 18%, added on top');
        $res->assertJsonPath('summary.missing', ["the customer's name"]);
        $res->assertJsonPath('summary.complete', false);

        // Said in a second breath, the name completes it.
        $res = $this->actingAs($this->user)->postJson(route('invoices.spoken'), [
            'text' => 'Hi I should three computers for 130000 at the percentage of 18% GST to Dheeraj Raj Singh',
        ])->assertOk();
        $res->assertJsonPath('summary.customer', 'Dheeraj Raj Singh');
        $res->assertJsonPath('summary.customer_is_new', false);
        $res->assertJsonPath('summary.complete', true);

        $res = $this->actingAs($this->user)->postJson(route('invoices.spoken'), ['text' => 'sold 2 laptops and 5 kg sugar at 48 per kg to Ramesh Kumar'])->assertOk();
        $res->assertJsonPath('summary.customer', 'Ramesh Kumar');
        $res->assertJsonPath('summary.customer_is_new', true);
        $res->assertJsonPath('summary.lines', ['2 × Laptop, ₹45,000 each, the saved price', '5 KGS × Sugar, ₹48 each']);
        $res->assertJsonPath('summary.gst', 'GST 18% and 5%');
        $res->assertJsonPath('summary.complete', true);

        $this->actingAs($this->user)->postJson(route('invoices.spoken'), ['text' => '3 computers'])->assertOk()
            ->assertJsonPath('summary.missing', ["the customer's name", 'the price'])
            ->assertJsonPath('summary.lines', ['3 × Computers, price not heard']);
    }

    public function test_of_the_listenings_guesses_the_one_that_reads_best_as_a_bill_is_used(): void
    {
        // The first guess mishears the customer; the second names one on the books.
        $res = $this->actingAs($this->user)->postJson(route('invoices.spoken'), [
            'text' => 'sold 2 laptops to sharma readers at 45000 each',
            'alternatives' => ['sold 2 laptops to Sharma Traders at 45000 each', 'sold to laptops to sharma traitors at 45000 each'],
        ])->assertOk();
        $res->assertJsonPath('heard', 'sold 2 laptops to Sharma Traders at 45000 each');
        $res->assertJsonPath('summary.customer', 'Sharma Traders');
        $res->assertJsonPath('summary.customer_is_new', false);

        $this->actingAs($this->user)->postJson(route('invoices.spoken'), ['text' => 'x', 'alternatives' => ['a', 'b', 'c', 'd', 'e']])->assertStatus(422);
    }

    public function test_the_new_customer_form_still_opens_from_the_invoice_form(): void
    {
        // A quote mark inside this handler once ended the attribute early and the form stopped opening.
        $page = $this->actingAs($this->user)->get(route('invoices.create'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/@open-quick-customer\.window="([^"]*)"/', $page, $m));
        $this->assertStringContainsString('$nextTick(() => $refs.nameInput?.focus());', $m[1]);
        $this->assertStringContainsString('form.state_id = String($event.detail.state_id);', $m[1]);
    }

    public function test_a_price_that_is_not_settled_offers_the_other_reading_on_the_form(): void
    {
        $url = $this->speak('sold 3 computers to Sharma Traders worth 80000 rupees with 18% GST');

        $this->actingAs($this->user)->get($url)->assertOk()
            ->assertSee('₹80,000 is taken as the price of all 3.')
            ->assertSee('It is the price of each');
        $this->actingAs($this->user)->get($url . '&amount=each')->assertOk()
            ->assertSee('₹80,000 is taken as the price of each.')
            ->assertSee('It is the price of all 3')
            ->assertViewHas('invoice', fn ($invoice) => (float) $invoice->items->first()->rate === 80000.0);
    }

    public function test_a_new_name_can_be_added_or_swapped_for_a_customer_on_the_books(): void
    {
        $url = $this->speak('sold 2 laptops to Ramesh Kumar at 45000 each');
        $rajesh = Customer::where('name', 'Rajesh Kumar')->firstOrFail();

        $page = $this->actingAs($this->user)->get($url)->assertOk();
        $page->assertSee('Ramesh Kumar is not in your customers yet.');
        $page->assertSee('Add Ramesh Kumar');
        $page->assertSee('Use Rajesh Kumar');
        $page->assertViewHas('invoice', fn ($invoice) => $invoice->customer_id === null && $invoice->items->first()->product_id === $this->laptop->id);

        $this->actingAs($this->user)->get($url . '&customer_id=' . $rajesh->id)->assertOk()
            ->assertDontSee('is not in your customers yet')
            ->assertViewHas('invoice', fn ($invoice) => $invoice->customer_id === $rajesh->id);

        // Added a moment later from the form, the name is found on the next reading.
        $ramesh = Customer::factory()->recycle($this->user)->recycle($this->company)->create(['name' => 'Ramesh Kumar', 'state_id' => $this->mh->id]);
        $this->actingAs($this->user)->get($url)->assertOk()
            ->assertViewHas('invoice', fn ($invoice) => $invoice->customer_id === $ramesh->id);
    }

    public function test_a_sentence_with_nothing_sold_is_sent_back_with_a_reason(): void
    {
        $this->actingAs($this->user)->postJson(route('invoices.spoken'), ['text' => 'create a bill'])
            ->assertStatus(422)->assertJsonPath('message', 'That did not sound like a bill. Say what was sold, how many and the price.');
        // What the owner's browser heard when listening stopped at a pause.
        $this->actingAs($this->user)->postJson(route('invoices.spoken'), ['text' => 'I can you'])->assertStatus(422);
        $this->actingAs($this->user)->postJson(route('invoices.spoken'), ['text' => ''])
            ->assertStatus(422)->assertJsonPath('message', 'Nothing was heard. Speak or type the sentence.');
        $this->actingAs($this->user)->postJson(route('invoices.spoken'), ['text' => str_repeat('sold 3 computers ', 40)])
            ->assertStatus(422)->assertJsonPath('message', 'That is too long for one bill. Say it in one sentence.');
    }

    public function test_a_signed_out_visitor_cannot_use_it(): void
    {
        $this->postJson(route('invoices.spoken'), ['text' => self::OWNERS])->assertUnauthorized();
        $this->postJson(route('api.invoices.spoken'), ['text' => self::OWNERS])->assertUnauthorized();
    }

    public function test_one_users_sentence_cannot_be_opened_by_another(): void
    {
        $url = $this->speak(self::OWNERS);
        $other = User::factory()->create();
        $theirs = Company::factory()->recycle($other)->create(['state_id' => $this->mh->id]);
        $other->forceFill(['active_company_id' => $theirs->id])->save();

        $this->actingAs($other)->get($url)->assertOk()->assertDontSee('Bill filled from what you said')->assertDontSee('Computers');
        // A link that was never given out opens an ordinary empty form.
        $this->actingAs($this->user)->get(route('invoices.create', ['spoken' => 'not-a-real-one']))->assertOk()->assertDontSee('Bill filled from what you said');
    }

    public function test_the_button_is_on_the_invoice_screens_and_the_microphone_is_allowed_only_when_signed_in(): void
    {
        $list = $this->actingAs($this->user)->get(route('invoices.index'))->assertOk();
        $list->assertSee('Speak the bill');
        $list->assertSee(route('invoices.create', ['speak' => 1]), false);
        $this->assertStringContainsString('microphone=(self)', $list->headers->get('Permissions-Policy'));

        $form = $this->actingAs($this->user)->get(route('invoices.create', ['speak' => 1]))->assertOk();
        $form->assertSee('autoOpen: true', false);
        $form->assertSee('Tap and speak');
        $this->actingAs($this->user)->get(route('invoices.create'))->assertOk()->assertSee('autoOpen: false', false);

        auth()->logout();
        $this->assertStringContainsString('microphone=()', $this->get('/')->headers->get('Permissions-Policy'));
    }

    public function test_a_name_said_without_its_last_s_is_the_saved_customer(): void
    {
        $saved = \App\Models\Customer::factory()->create(['user_id' => $this->user->id, 'company_id' => $this->dheeraj->company_id, 'name' => 'Patil Constructions', 'state_id' => $this->dheeraj->state_id]);
        $draft = $this->read('Sold 3 computers to Patil Construction for 7500 rupees with GST 18%');
        $this->assertSame($saved->id, $draft['customer']['id']);
        $this->assertContains('Customer taken as Patil Constructions. You said "Patil Construction".', $draft['notes']);
        // Another first name is another customer.
        $this->assertTrue($this->read('Sold 3 computers to Pawar Construction for 7500 rupees')['customer']['is_new']);
    }

    public function test_the_mobile_app_gets_the_same_reading(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs($this->user);

        $res = $this->postJson(route('api.invoices.spoken'), ['text' => self::OWNERS])->assertOk();
        $res->assertJsonPath('data.ok', true);
        $res->assertJsonPath('data.customer.id', $this->dheeraj->id);
        $res->assertJsonPath('data.lines.0.description', 'Computers');
        $this->assertEqualsWithDelta(76666.67, $res->json('data.lines.0.rate'), 0.001);
        $this->assertEqualsWithDelta(18.0, $res->json('data.lines.0.gst_rate'), 0.001);

        $this->postJson(route('api.invoices.spoken'), ['text' => self::OWNERS, 'gst' => 'included'])->assertOk()
            ->assertJsonPath('data.gst.included', true);
        $this->postJson(route('api.invoices.spoken'), ['text' => 'create a bill'])->assertOk()->assertJsonPath('data.ok', false);
        $this->postJson(route('api.invoices.spoken'), ['text' => ''])->assertStatus(422);
        $this->assertSame(0, \App\Models\Invoice::count());
    }
}
