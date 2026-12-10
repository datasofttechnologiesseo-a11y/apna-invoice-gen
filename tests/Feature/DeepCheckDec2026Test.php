<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Faults found by driving the app in a real browser (December 2026).
 */
class DeepCheckDec2026Test extends TestCase
{
    use RefreshDatabase;

    /**
     * Alpine keeps only the first element of a repeated or conditional
     * template. The invoice form had four hidden fields in one, so a line's
     * tax category and cess never reached the server: an exempt line was saved
     * as nil rated and cess was not charged. Posting the form from a test did
     * not show it, because the test sends the fields itself.
     */
    public function test_every_repeated_template_has_one_root_element(): void
    {
        $void = ['input', 'br', 'img', 'hr', 'path', 'circle', 'rect', 'line', 'meta', 'link', 'source', 'col', 'polyline', 'polygon', 'ellipse', 'use', 'stop', 'area', 'wbr'];
        $tag = '/<(\/?)([a-zA-Z][\w:.-]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)(\/?)>/s';
        $checked = 0;

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            // Blank out comments and echoes so a ">" inside them is not read as a tag end.
            $source = preg_replace_callback('/\{\{--.*?--\}\}|\{\{.*?\}\}|\{!!.*?!!\}/s', fn ($m) => str_repeat('x', strlen($m[0])), $source);

            preg_match_all('/<template\b/', $source, $starts, PREG_OFFSET_CAPTURE);
            foreach ($starts[0] as [, $at]) {
                if (! preg_match($tag, $source, $open, 0, $at) || ! preg_match('/\bx-for\b/', $open[3])) {
                    continue;
                }
                $checked++;
                $depth = 1;
                $roots = 0;
                $pos = $at + strlen($open[0]);
                while ($depth > 0 && preg_match($tag, $source, $t, PREG_OFFSET_CAPTURE, $pos)) {
                    $pos = $t[0][1] + strlen($t[0][0]);
                    if ($t[1][0] === '/') {
                        $depth--;
                        continue;
                    }
                    if ($depth === 1) {
                        $roots++;
                    }
                    if (! in_array(strtolower($t[2][0]), $void, true) && $t[4][0] !== '/') {
                        $depth++;
                    }
                }
                $line = substr_count($source, "\n", 0, $at) + 1;
                $this->assertSame(1, $roots, $file->getFilename() . " line {$line}: a repeated template needs exactly one root element");
            }
        }

        $this->assertGreaterThan(20, $checked);
    }

    public function test_the_invoice_form_sends_the_tax_category_and_cess_of_each_line(): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();

        $html = $this->actingAs($user)->get(route('invoices.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<template x-for="\(item, idx\) in items" :key="\'disc-\' \+ item\._uid">\s*<span hidden>\s*<input type="hidden" :name="`items\[\$\{idx\}\]\[discount\]`"/',
            $html,
        );
        $this->assertStringContainsString('[tax_category]`', $html);
        $this->assertStringContainsString('[cess_rate]`', $html);
    }

    /**
     * A customer saved with a GSTIN that fails today's check (imported, or
     * entered before the check existed) could not be edited at all, even to
     * correct a phone number.
     */
    public function test_a_customer_with_an_old_gstin_can_still_have_other_details_corrected(): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();
        $state = State::factory()->create(['name' => 'Maharashtra', 'gst_code' => '27']);
        $customer = $user->customers()->create([
            'name' => 'Old Record Traders', 'gstin' => '27AAACO1234A1Z9', 'state_id' => $state->id, 'country' => 'India', 'phone' => '9820000001',
        ]);

        $payload = ['name' => 'Old Record Traders', 'state_id' => $state->id, 'country' => 'India'];

        // Unchanged GSTIN: the phone is saved.
        $this->actingAs($user)->put(route('customers.update', $customer), $payload + ['gstin' => '27AAACO1234A1Z9', 'phone' => '9820000002'])
            ->assertSessionHasNoErrors();
        $this->assertSame('9820000002', $customer->fresh()->phone);

        // A newly typed GSTIN is still checked.
        $this->actingAs($user)->put(route('customers.update', $customer), $payload + ['gstin' => '27AAACO1234A1Z8', 'phone' => '9820000003'])
            ->assertSessionHasErrors('gstin');
        $this->assertSame('9820000002', $customer->fresh()->phone);

        // And so is every new customer.
        $this->actingAs($user)->post(route('customers.store'), $payload + ['name' => 'New Traders', 'gstin' => '27AAACO1234A1Z9'])
            ->assertSessionHasErrors('gstin');
        $this->assertSame(1, Customer::count());
    }

    /**
     * The cash memo form always sends the number it offered, read-only. That
     * was treated as a number typed by hand, so the series never moved: the
     * second memo was offered the first one's number and refused, and the API
     * (which sends no number) crashed on the duplicate.
     */
    public function test_cash_memos_saved_from_the_form_one_after_another_get_the_next_numbers(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 10:00:00'));
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();
        $memo = fn (array $extra = []) => array_merge([
            'memo_date' => '2026-12-10', 'seller_name' => 'Ganesh Hardware', 'payment_mode' => 'cash',
            'items' => [['description' => 'Wall plugs', 'quantity' => 2, 'rate' => 45]],
        ], $extra);

        $numbers = [];
        foreach ([1, 2, 3] as $i) {
            // What the form does: load the page, send back the number shown.
            $offered = $company->fresh()->nextCashMemoNumber();
            $this->actingAs($user)->post(route('finance.cash-memos.store'), $memo(['memo_number' => $offered]))->assertSessionHasNoErrors();
            $numbers[] = $offered;
        }
        $this->assertSame(['CM/26-27/0001', 'CM/26-27/0002', 'CM/26-27/0003'], $numbers);
        $this->assertSame($numbers, $company->cashMemos()->orderBy('id')->pluck('memo_number')->all());
        $this->assertSame(3, (int) $company->fresh()->cash_memo_counter);

        // A number typed by hand is kept and does not move the series.
        $this->actingAs($user)->post(route('finance.cash-memos.store'), $memo(['memo_number' => 'OLD-77']))->assertSessionHasNoErrors();
        $this->assertSame(3, (int) $company->fresh()->cash_memo_counter);

        // A hand-typed number that sits in the series is stepped over, not reused.
        $this->actingAs($user)->post(route('finance.cash-memos.store'), $memo(['memo_number' => 'CM/26-27/0004']))->assertSessionHasNoErrors();
        $this->assertSame('CM/26-27/0005', $company->fresh()->nextCashMemoNumber());

        // The API sends no number and takes the next one.
        \Laravel\Sanctum\Sanctum::actingAs($user->fresh());
        $this->postJson('/api/cash-memos', $memo())->assertCreated()->assertJsonPath('data.memo_number', 'CM/26-27/0005');
    }

    public function test_an_invoice_made_from_a_quotation_over_the_api_is_due_by_the_payment_terms(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 10:00:00'));
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create(['default_due_days' => 15]);
        $user->forceFill(['active_company_id' => $company->id])->save();
        $state = State::factory()->create(['name' => 'Maharashtra', 'gst_code' => '27']);
        $company->update(['state_id' => $state->id]);
        $customer = $user->customers()->create(['name' => 'Terms Traders', 'state_id' => $state->id, 'country' => 'India', 'company_id' => $company->id]);

        \Laravel\Sanctum\Sanctum::actingAs($user->fresh());
        $quote = $this->postJson('/api/quotations', [
            'customer_id' => $customer->id, 'quote_date' => '2026-12-10',
            'items' => [['description' => 'Switch', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 18]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/quotations/{$quote}/send")->assertSuccessful();
        $this->postJson("/api/quotations/{$quote}/accept")->assertSuccessful();
        $this->postJson("/api/quotations/{$quote}/convert")->assertSuccessful()->assertJsonPath('data.due_date', '2026-12-25');

        // The customer's own credit days win over the business default.
        $customer->update(['credit_days' => 45]);
        $quote = $this->postJson('/api/quotations', [
            'customer_id' => $customer->id, 'quote_date' => '2026-12-10',
            'items' => [['description' => 'Switch', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 18]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/quotations/{$quote}/send")->assertSuccessful();
        $this->postJson("/api/quotations/{$quote}/accept")->assertSuccessful();
        $this->postJson("/api/quotations/{$quote}/convert")->assertSuccessful()->assertJsonPath('data.due_date', '2027-01-24');
    }
}
