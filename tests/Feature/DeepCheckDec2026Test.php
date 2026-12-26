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
        $state = State::factory()->create(['name' => 'Maharashtra', 'gst_code' => '27']);
        $company = Company::factory()->recycle([$user, $state])->create(['default_due_days' => 15]);
        $user->forceFill(['active_company_id' => $company->id])->save();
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

    /**
     * The item list is moved to <body> so the table cannot clip it. A click
     * inside it then counted as a click away from the item box, so the
     * "+ New item" form closed the moment it was clicked.
     */
    public function test_a_click_inside_the_item_list_is_not_a_click_away_from_it(): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();

        $html = $this->actingAs($user)->get(route('invoices.create'))->assertOk()->getContent();

        $this->assertStringContainsString('@click.outside="clickedAway($event)"', $html);
        $this->assertStringNotContainsString('@click.outside="combo.open = false', $html);
        $this->assertMatchesRegularExpression('/<template x-teleport="body">\s*<div x-show="combo\.open" x-cloak data-item-list/', $html);
        $this->assertStringContainsString("e.target.closest('[data-item-list]')", $html);
        // The new-item form gets the height it needs, so "Save item" is on screen.
        $this->assertStringContainsString('max-height: ${panel.maxHeight}px;', $html);
        $this->assertStringContainsString('fitQuickAdd()', $html);
    }

    /**
     * A customer added from inside the invoice form came back with its state
     * as text. The form compares states as numbers, so a customer in the
     * business's own state was shown, and totalled, as inter-state (IGST).
     */
    public function test_a_customer_added_inside_the_invoice_form_keeps_its_state_as_a_number(): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();
        $state = State::factory()->create(['name' => 'Maharashtra', 'gst_code' => '27']);

        // The form sends the state as text, as a browser does.
        $reply = $this->actingAs($user)->postJson(route('customers.quick-create'), ['name' => 'Same State Stores', 'state_id' => (string) $state->id])
            ->assertStatus(201);
        $this->assertSame($state->id, $reply->json('state_id'));

        $html = $this->get(route('invoices.create'))->assertOk()->getContent();
        $this->assertStringContainsString('const stateId = Number(c.state_id) || null;', $html);
        $this->assertStringContainsString('this.customerStates[id] = stateId;', $html);
    }

    /** Date rules used to answer "The received at field must be a date after or equal to ...". */
    public function test_a_payment_dated_before_its_invoice_is_refused_in_plain_words(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 11:00:00'));
        $user = User::factory()->create();
        $state = State::factory()->create(['name' => 'Maharashtra', 'gst_code' => '27']);
        $company = Company::factory()->recycle($user)->create(['state_id' => $state->id]);
        $user->forceFill(['active_company_id' => $company->id])->save();
        $customer = $user->customers()->create(['name' => 'Patel Stores', 'state_id' => $state->id, 'country' => 'India', 'company_id' => $company->id]);

        $this->actingAs($user)->post(route('invoices.store'), [
            'customer_id' => $customer->id, 'invoice_date' => '2026-12-05',
            'items' => [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 1, 'unit' => 'MTR', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $invoice = \App\Models\Invoice::latest('id')->firstOrFail();
        $this->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();

        $payment = ['amount' => 100, 'method' => array_key_first(config('payment_methods.methods'))];
        $this->post(route('invoices.payments', $invoice), $payment + ['received_at' => '2026-12-01'])
            ->assertSessionHasErrors(['received_at' => 'Payment date cannot be before 05 Dec 2026.']);
        $this->post(route('invoices.payments', $invoice), $payment + ['received_at' => '2026-12-20'])
            ->assertSessionHasErrors(['received_at' => 'Payment date cannot be after today.']);
    }

    /** Over the API too, a saved GSTIN that fails today's check does not block other edits. */
    public function test_the_api_lets_a_customer_with_an_old_gstin_be_corrected(): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();
        $state = State::factory()->create(['name' => 'Maharashtra', 'gst_code' => '27']);
        $customer = $user->customers()->create([
            'name' => 'Old Record Traders', 'gstin' => '27AAACO1234A1Z9', 'state_id' => $state->id, 'country' => 'India', 'phone' => '9820000001', 'company_id' => $company->id,
        ]);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $payload = ['name' => 'Old Record Traders', 'state_id' => $state->id];
        $this->putJson(route('api.customers.update', $customer), $payload + ['gstin' => '27AAACO1234A1Z9', 'phone' => '9820000002'])->assertOk();
        $this->assertSame('9820000002', $customer->fresh()->phone);
        $this->putJson(route('api.customers.update', $customer), $payload + ['gstin' => '27AAACO1234A1Z8', 'phone' => '9820000003'])
            ->assertStatus(422)->assertJsonValidationErrors('gstin');
    }

    /**
     * The address used to read "Faridabad, Haryana (06) 121004" on the invoice
     * and "Faridabad, Haryana · State 06 121004" on the PDF: the GST state
     * code sat between the state and the PIN code. It is a figure of its own.
     */
    public function test_the_state_code_is_not_printed_inside_the_address(): void
    {
        $this->assertSame('Faridabad, Haryana 121004', place_line('Faridabad', 'Haryana', '121004'));
        $this->assertSame('Haryana', place_line(null, 'Haryana', null));
        $this->assertSame('Faridabad 121004', place_line(' Faridabad ', '', '121004'));
        $this->assertSame('', place_line(null, null, null));

        $user = User::factory()->create();
        $hr = State::factory()->create(['name' => 'Haryana', 'gst_code' => '06']);
        $mh = State::factory()->create(['name' => 'Maharashtra', 'gst_code' => '27']);
        $ka = State::factory()->create(['name' => 'Karnataka', 'gst_code' => '29']);
        $company = Company::factory()->recycle($user)->create([
            'state_id' => $hr->id, 'city' => 'Faridabad', 'postal_code' => '121004', 'gstin' => '06AWZPK0657L3ZR',
        ]);
        $user->forceFill(['active_company_id' => $company->id])->save();
        $customer = $user->customers()->create([
            'name' => 'Patel Stores', 'state_id' => $mh->id, 'city' => 'Pune', 'postal_code' => '411001', 'country' => 'India', 'company_id' => $company->id,
        ]);

        $this->actingAs($user)->post(route('invoices.store'), [
            'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(),
            'ship_to_name' => 'Patel Stores godown', 'ship_to_address_line1' => 'Plot 4', 'ship_to_city' => 'Bengaluru',
            'ship_to_state_id' => $ka->id, 'ship_to_postal_code' => '560001',
            'items' => [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 1, 'unit' => 'MTR', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $invoice = \App\Models\Invoice::latest('id')->firstOrFail();

        $flat = fn (string $html) => html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags($html))));
        $page = $flat($this->get(route('invoices.show', $invoice))->assertOk()->getContent());
        $pdf = $flat(view('invoices.pdf', [
            'invoice' => $invoice->fresh(['items.product', 'customer.state', 'company.state', 'placeOfSupply', 'shipToState']),
            'amountInWords' => \App\Support\NumberToWords::indianRupees((float) $invoice->grand_total, $invoice->currency),
            'style' => 'classic', 'print' => true, 'copyLabels' => $invoice->copyLabels(1),
        ])->render());

        foreach (['invoice page' => $page, 'invoice PDF' => $pdf] as $where => $text) {
            $this->assertStringContainsString('Faridabad, Haryana 121004', $text, $where);
            $this->assertStringContainsString('Pune, Maharashtra 411001', $text, $where);
            $this->assertStringContainsString('Bengaluru, Karnataka 560001', $text, $where);
            $this->assertStringNotContainsString('Haryana (06)', $text, $where);
            $this->assertStringNotContainsString('· State 06', $text, $where);
            $this->assertStringNotContainsString('State 27 411001', $text, $where);
            // Rule 46: the State and its code are still on the document, as a labelled figure.
            $this->assertMatchesRegularExpression('/State code:? 06/i', $text, $where);
            $this->assertMatchesRegularExpression('/State code:? 27/i', $text, $where);
            $this->assertMatchesRegularExpression('/State code:? 29/i', $text, $where);
        }
    }

    /**
     * "Linkzie web (final testing & Delivery)" was saved as "Linkzie web (final
     * testing,": the item box copied what was typed into the description on the
     * first click away and never again, so text finished later was lost.
     */
    public function test_the_item_box_keeps_the_description_in_step_with_what_is_typed(): void
    {
        $user = User::factory()->create();
        $state = State::factory()->create(['name' => 'Haryana', 'gst_code' => '06']);
        $company = Company::factory()->recycle($user)->create(['state_id' => $state->id]);
        $user->forceFill(['active_company_id' => $company->id])->save();

        $html = $this->actingAs($user)->get(route('invoices.create'))->assertOk()->getContent();
        // The description follows the box while it is still the box's own copy,
        $this->assertStringContainsString('const descIsOurCopy = !! item._typedDesc && desc === item._typedDesc;', $html);
        // on every keystroke and on leaving the box,
        $this->assertGreaterThanOrEqual(1, substr_count($html, '@input="commitTypedText()"'));
        $this->assertGreaterThanOrEqual(1, substr_count($html, '@blur="commitTypedText()"'));
        // and a saved free-text line opened again is treated the same way.
        $this->assertStringContainsString('item._typedDesc = item.description.toString().trim();', $html);

        // What is typed is what is saved and printed, "&" included.
        $customer = $user->customers()->create(['name' => 'Patel Stores', 'state_id' => $state->id, 'country' => 'India', 'company_id' => $company->id]);
        $this->post(route('invoices.store'), [
            'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Linkzie web (final testing & Delivery)', 'hsn_sac' => '998314', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $invoice = \App\Models\Invoice::latest('id')->firstOrFail();
        $this->assertSame('Linkzie web (final testing & Delivery)', $invoice->items->first()->description);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Linkzie web (final testing & Delivery)');
        $this->get(route('invoices.print', $invoice) . '?format=thermal')->assertOk()->assertSee('Linkzie web (final testing & Delivery)');
    }

    /** The bill's dates and the amount owed stand under their own labels, on the PDF and on screen. */
    public function test_the_bill_shows_its_dates_and_amount_due_in_a_labelled_band(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 11:00:00'));
        $user = User::factory()->create();
        $state = State::factory()->create(['name' => 'Haryana', 'gst_code' => '06']);
        $company = Company::factory()->recycle($user)->create(['state_id' => $state->id, 'gstin' => '06AWZPK0657L3ZR']);
        $user->forceFill(['active_company_id' => $company->id])->save();
        $customer = $user->customers()->create(['name' => 'Patel Stores', 'state_id' => $state->id, 'country' => 'India', 'company_id' => $company->id]);
        $this->actingAs($user)->post(route('invoices.store'), [
            'customer_id' => $customer->id, 'invoice_date' => '2026-12-10', 'due_date' => '2026-12-25',
            'items' => [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 1, 'unit' => 'MTR', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $invoice = \App\Models\Invoice::latest('id')->firstOrFail();
        $this->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();
        $invoice->refresh();

        $flat = fn (string $html) => html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<style.*?<\/style>/s', '', $html)))));
        $pdfHtml = fn (bool $print) => view('invoices.pdf', [
            'invoice' => $invoice->fresh(['items.product', 'customer.state', 'company.state', 'placeOfSupply', 'shipToState']),
            'amountInWords' => \App\Support\NumberToWords::indianRupees((float) $invoice->grand_total, $invoice->currency),
            'style' => 'classic', 'print' => $print, 'copyLabels' => $invoice->copyLabels(1),
        ])->render();
        $pdf = $flat($pdfHtml(true));
        $page = $flat($this->get(route('invoices.show', $invoice))->assertOk()->getContent());

        foreach (['PDF' => $pdf, 'page' => $page] as $where => $text) {
            $this->assertStringContainsStringIgnoringCase('Invoice date 10 Dec 2026', $text, $where);
            $this->assertStringContainsStringIgnoringCase('Due date 25 Dec 2026', $text, $where);
            $this->assertStringContainsStringIgnoringCase('Place of supply Haryana (06)', $text, $where);
            $this->assertStringContainsStringIgnoringCase('Reverse charge No', $text, $where);
            $this->assertStringContainsStringIgnoringCase('Amount due ₹1,180', $text, $where);
        }

        // Part paid: the band says what is left. Paid in full: it says nothing is owed by leaving it out.
        $this->post(route('invoices.payments', $invoice), ['amount' => 180, 'method' => array_key_first(config('payment_methods.methods')), 'received_at' => '2026-12-10'])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertStringContainsStringIgnoringCase('Balance due ₹1,000', $flat($pdfHtml(true)));
        $this->post(route('invoices.payments', $invoice), ['amount' => 1000, 'method' => array_key_first(config('payment_methods.methods')), 'received_at' => '2026-12-10'])->assertSessionHasNoErrors();
        $invoice->refresh();
        // (The totals box still shows "Balance due ₹0"; only the band's cell goes.)
        $this->assertStringNotContainsString('class="fact-due"', $pdfHtml(true));
        $this->assertStringNotContainsStringIgnoringCase('Amount due', $flat($pdfHtml(true)));

        // Every sheet has margins of its own (a second sheet used to start at the paper's edge),
        // and the ink-saving version carries no coloured band.
        $this->assertStringContainsString('@page { size: A4; margin: 11mm 12mm 10mm; }', $pdfHtml(true));
        $this->assertStringNotContainsString('<div class="top-band">', $pdfHtml(true));
        $this->assertStringContainsString('<div class="top-band">', $pdfHtml(false));
        // The real PDF builds, on one sheet.
        $bytes = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($pdfHtml(true))->setPaper('A4')->output();
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $bytes));
    }

    /** "size: 80mm auto" is not a paper size a browser accepts: the slip names its own length. */
    public function test_the_80mm_slip_sets_its_own_paper_length_and_labels_its_dates(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 11:00:00'));
        $user = User::factory()->create();
        $state = State::factory()->create(['name' => 'Haryana', 'gst_code' => '06']);
        $company = Company::factory()->recycle($user)->create(['state_id' => $state->id]);
        $user->forceFill(['active_company_id' => $company->id])->save();
        $customer = $user->customers()->create(['name' => 'Patel Stores', 'state_id' => $state->id, 'country' => 'India', 'company_id' => $company->id]);
        $this->actingAs($user)->post(route('invoices.store'), [
            'customer_id' => $customer->id, 'invoice_date' => '2026-12-10', 'due_date' => '2026-12-25',
            'items' => [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 1, 'unit' => 'MTR', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $invoice = \App\Models\Invoice::latest('id')->firstOrFail();
        $this->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();

        $html = $this->get(route('invoices.print', $invoice) . '?format=thermal')->assertOk()->getContent();
        $this->assertStringContainsString("'@page { size: 80mm ' + Math.max(mm, 40) + 'mm; margin: 0; }'", $html);
        $this->assertStringContainsString("window.addEventListener('beforeprint', fitPaper);", $html);
        $text = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<(style|script).*?<\/\1>/s', '', $html))));
        $this->assertStringContainsString('Date: 10/12/2026', $text);
        $this->assertStringContainsString('Due: 25/12/2026', $text);
    }
}
