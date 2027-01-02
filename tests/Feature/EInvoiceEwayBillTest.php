<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\State;
use App\Models\User;
use App\Services\EInvoiceJson;
use App\Services\EwayBillJson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * E-invoice (IRP bulk upload JSON, IRN recorded back and printed with its
 * QR) and e-way bill (portal bulk JSON, number recorded back), both through
 * the free government portals.
 */
class EInvoiceEwayBillTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private State $mh;
    private State $ka;
    private Customer $local;
    private Customer $outstation;
    private Customer $walkIn;
    private Customer $abroad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-28 11:00:00'));
        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->ka = State::factory()->create(['gst_code' => '29', 'name' => 'Karnataka']);
        $foreign = State::factory()->create(['gst_code' => '96', 'name' => 'Foreign Country']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id, 'state_id' => $this->mh->id, 'gstin' => '27ABCDE1234F1Z5', 'name' => 'Sharma Electricals',
            'address_line1' => 'Shop 4, Laxmi Road', 'city' => 'Pune', 'postal_code' => '411030', 'phone' => '+91 98220 12345',
            'email' => 'accounts@sharma.test', 'invoice_prefix' => 'INV', 'invoice_counter' => 0, 'composition_dealer' => false,
            'einvoice_enabled' => true, 'lut_number' => 'AD270326012345X',
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $make = fn (State $s, ?string $gstin, string $name, ?string $pin, string $country = 'India') => Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $s->id, 'gstin' => $gstin,
            'name' => $name, 'address_line1' => 'Plot 12, MIDC', 'city' => 'Mumbai', 'postal_code' => $pin, 'country' => $country,
            'phone' => null, 'email' => null,
        ]);
        $this->local = $make($this->mh, '27AAACR5055K1Z7', 'Raj Traders', '400093');
        $this->outstation = $make($this->ka, '29AAACB1234C1Z5', 'Bengaluru Wires', '560058');
        $this->walkIn = $make($this->mh, null, 'Walk-in buyer', '411001');
        $this->abroad = $make($foreign, null, 'Acme Inc', null, 'United States');
    }

    private function issue(Customer $c, array $items, array $extra = []): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), array_merge([
            'customer_id' => $c->id, 'invoice_date' => '2026-09-10', 'items' => $items,
        ], $extra))->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('invoices.finalize', $inv))->assertSessionHasNoErrors();

        return $inv->fresh(['items', 'company.state', 'customer.state', 'placeOfSupply', 'shipToState']);
    }

    private function goods(float $qty = 10, float $rate = 1234.5, float $gst = 18, float $discount = 0): array
    {
        return ['description' => 'Copper wire 2.5 sq mm', 'hsn_sac' => '85444999', 'quantity' => $qty, 'unit' => 'MTR', 'rate' => $rate, 'gst_rate' => $gst, 'discount' => $discount];
    }

    private function signedQr(string $docNo, string $irn): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $data = json_encode(['SellerGstin' => '27ABCDE1234F1Z5', 'BuyerGstin' => '27AAACR5055K1Z7', 'DocNo' => $docNo, 'DocTyp' => 'INV',
            'DocDt' => '10/09/2026', 'TotInvVal' => 1000, 'ItemCnt' => 1, 'MainHsnCode' => '85444999', 'Irn' => $irn, 'IrnDt' => '2026-09-10 14:05:00']);

        return $b64('{"alg":"RS256","typ":"JWT"}') . '.' . $b64(json_encode(['data' => $data, 'iss' => 'NIC'])) . '.' . $b64(str_repeat('s', 64));
    }

    public function test_a_b2b_invoice_becomes_an_irp_schema_file_whose_figures_add_up(): void
    {
        $inv = $this->issue($this->local, [$this->goods(10, 1234.5, 18, 345), [
            'description' => 'Installation charges', 'hsn_sac' => '998719', 'quantity' => 1, 'rate' => 999.99, 'gst_rate' => 18,
        ]]);

        $this->assertSame([], app(EInvoiceJson::class)->check($inv)['errors']);
        $res = $this->actingAs($this->user)->post(route('invoices.einvoice.json', $inv))->assertOk();
        $file = json_decode($res->streamedContent(), true);

        $this->assertIsList($file, 'the bulk upload file is a JSON array');
        $e = $file[0];
        $this->assertSame('1.1', $e['Version']);
        $this->assertSame(['TaxSch' => 'GST', 'SupTyp' => 'B2B', 'RegRev' => 'N', 'IgstOnIntra' => 'N'], $e['TranDtls']);
        $this->assertSame(['Typ' => 'INV', 'No' => $inv->invoice_number, 'Dt' => '10/09/2026'], $e['DocDtls']);
        $this->assertSame(411030, $e['SellerDtls']['Pin']);
        $this->assertSame('27', $e['SellerDtls']['Stcd']);
        $this->assertSame('9822012345', $e['SellerDtls']['Ph']);
        $this->assertSame('27AAACR5055K1Z7', $e['BuyerDtls']['Gstin']);
        $this->assertSame('27', $e['BuyerDtls']['Pos']);
        $this->assertSame(400093, $e['BuyerDtls']['Pin']);
        $this->assertArrayNotHasKey('ShipDtls', $e);

        [$wire, $service] = $e['ItemList'];
        $this->assertSame('N', $wire['IsServc']);
        $this->assertSame('MTR', $wire['Unit']);
        $this->assertEqualsWithDelta(12345.0, $wire['TotAmt'], 0.001);
        $this->assertEqualsWithDelta(345.0, $wire['Discount'], 0.001);
        $this->assertEqualsWithDelta(12000.0, $wire['AssAmt'], 0.001);
        $this->assertEqualsWithDelta(1080.0, $wire['CgstAmt'], 0.001);
        $this->assertEqualsWithDelta(1080.0, $wire['SgstAmt'], 0.001);
        $this->assertEqualsWithDelta(0.0, $wire['IgstAmt'], 0.001);
        $this->assertEqualsWithDelta(14160.0, $wire['TotItemVal'], 0.001);
        $this->assertSame('Y', $service['IsServc']);
        $this->assertArrayNotHasKey('Unit', $service);

        // The IRP's own checks: item and invoice totals tie, and the invoice
        // value is the grand total printed on the invoice.
        foreach ($e['ItemList'] as $it) {
            $this->assertEqualsWithDelta($it['TotAmt'] - $it['Discount'], $it['AssAmt'], 0.001);
            $this->assertEqualsWithDelta(round($it['AssAmt'] * $it['GstRt'] / 200, 2), $it['CgstAmt'], 0.001);
            $this->assertEqualsWithDelta($it['AssAmt'] + $it['CgstAmt'] + $it['SgstAmt'] + $it['IgstAmt'], $it['TotItemVal'], 0.001);
        }
        $v = $e['ValDtls'];
        $this->assertEqualsWithDelta(array_sum(array_column($e['ItemList'], 'AssAmt')), $v['AssVal'], 0.001);
        $this->assertEqualsWithDelta($v['AssVal'] + $v['CgstVal'] + $v['SgstVal'] + $v['IgstVal'] + $v['RndOffAmt'], $v['TotInvVal'], 0.001);
        $this->assertEqualsWithDelta((float) $inv->grand_total, $v['TotInvVal'], 0.001);
    }

    public function test_interstate_ship_to_and_export_details_follow_the_schema(): void
    {
        $inv = $this->issue($this->outstation, [$this->goods()], [
            'ship_to_name' => 'Hosur warehouse', 'ship_to_address_line1' => 'SIPCOT Phase 2', 'ship_to_city' => 'Hosur',
            'ship_to_state_id' => $this->ka->id, 'ship_to_postal_code' => '635109',
        ]);
        $e = app(EInvoiceJson::class)->build($inv);
        $this->assertSame('29', $e['BuyerDtls']['Pos']);
        $this->assertGreaterThan(0, $e['ItemList'][0]['IgstAmt']);
        $this->assertEqualsWithDelta(0.0, $e['ItemList'][0]['CgstAmt'], 0.001);
        $this->assertSame(['LglNm' => 'Hosur warehouse', 'Addr1' => 'SIPCOT Phase 2', 'Loc' => 'Hosur', 'Pin' => 635109, 'Stcd' => '29'], $e['ShipDtls']);

        $exp = $this->issue($this->abroad, [$this->goods(1, 50000, 18)], [
            'supply_type' => 'export_lut', 'export_port_code' => 'INNSA1', 'shipping_bill_number' => '1234567', 'shipping_bill_date' => '2026-09-12',
        ]);
        $this->assertSame([], app(EInvoiceJson::class)->check($exp)['errors'], 'an export needs no PIN code from the buyer');
        $x = app(EInvoiceJson::class)->build($exp);
        $this->assertSame('EXPWOP', $x['TranDtls']['SupTyp']);
        $this->assertSame('URP', $x['BuyerDtls']['Gstin']);
        $this->assertSame('96', $x['BuyerDtls']['Pos']);
        $this->assertSame('96', $x['BuyerDtls']['Stcd']);
        $this->assertSame(999999, $x['BuyerDtls']['Pin']);
        $this->assertSame(18, $x['ItemList'][0]['GstRt']);
        $this->assertEqualsWithDelta(0.0, $x['ValDtls']['IgstVal'], 0.001, 'no IGST under LUT');
        $this->assertSame(['ShipBNo' => '1234567', 'ShipBDt' => '12/09/2026', 'Port' => 'INNSA1'], $x['ExpDtls']);
    }

    public function test_b2c_invoices_and_incomplete_details_are_stopped_with_the_reason(): void
    {
        $b2c = $this->issue($this->walkIn, [$this->goods()]);
        $this->assertFalse(EInvoiceJson::covers($b2c));
        $this->actingAs($this->user)->post(route('invoices.einvoice.json', $b2c))
            ->assertRedirect(route('invoices.einvoice', $b2c));
        $this->actingAs($this->user)->get(route('invoices.einvoice', $b2c))->assertOk()
            ->assertSee('This customer has no GSTIN.');

        $this->local->update(['postal_code' => null]);
        $inv = $this->issue($this->local, [['description' => 'Cable', 'hsn_sac' => '8544', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 18]]);
        $inv->items->first()->forceFill(['hsn_sac' => '85'])->save(); // an older line saved before HSN was required
        $inv->refresh();
        $errors = app(EInvoiceJson::class)->check($inv)['errors'];
        $this->assertContains("Add the customer's six-digit PIN code.", $errors);
        $this->assertContains('Line 1 needs an HSN or SAC code of 4, 6 or 8 digits.', $errors);
    }

    public function test_the_irn_is_recorded_from_a_pasted_signed_qr_and_printed_with_its_qr(): void
    {
        $inv = $this->issue($this->local, [$this->goods()]);
        $irn = str_repeat('ab12', 16);

        $this->actingAs($this->user)->post(route('invoices.einvoice.store', $inv), ['irn' => 'not-an-irn'])
            ->assertSessionHasErrors('irn');
        $this->actingAs($this->user)->post(route('invoices.einvoice.store', $inv), ['irn_signed_qr' => $this->signedQr('OTHER-9', $irn)])
            ->assertSessionHasErrors('irn_signed_qr');

        $this->actingAs($this->user)->post(route('invoices.einvoice.store', $inv), [
            'irn_ack_number' => '112610036563310', 'irn_signed_qr' => $this->signedQr($inv->invoice_number, $irn),
        ])->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertSame($irn, $inv->irn, 'the IRN comes from the signed QR');
        $this->assertSame('2026-09-10 14:05:00', $inv->irn_ack_date->format('Y-m-d H:i:s'));
        $this->assertSame('112610036563310', $inv->irn_ack_number);

        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()
            ->assertSee($irn)->assertSee('E-invoice QR code', false);
        $pdf = $this->actingAs($this->user)->get(route('invoices.pdf', $inv))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // The same IRN cannot go on a second invoice.
        $other = $this->issue($this->local, [$this->goods()]);
        $this->actingAs($this->user)->post(route('invoices.einvoice.store', $other), ['irn' => $irn])
            ->assertSessionHasErrors('irn');
    }

    public function test_the_portals_result_file_records_irns_for_the_whole_month(): void
    {
        $a = $this->issue($this->local, [$this->goods()]);
        $b = $this->issue($this->outstation, [$this->goods(2, 500)]);
        $this->issue($this->walkIn, [$this->goods()]); // B2C: not listed

        $page = $this->actingAs($this->user)->get(route('finance.einvoices', ['month' => '2026-09']))->assertOk();
        $page->assertSee($a->invoice_number)->assertSee($b->invoice_number)->assertSee('JSON for 2 invoices');

        $file = json_decode($this->actingAs($this->user)->get(route('finance.einvoices.json', ['month' => '2026-09']))->streamedContent(), true);
        $this->assertSame([$a->invoice_number, $b->invoice_number], array_column(array_column($file, 'DocDtls'), 'No'));

        $irnA = str_repeat('a1', 32);
        $irnB = str_repeat('b2', 32);
        $result = json_encode([
            ['AckNo' => 112610036563310, 'AckDt' => '2026-09-11 10:00:00', 'Irn' => $irnA, 'SignedQRCode' => $this->signedQr($a->invoice_number, $irnA)],
            ['Data' => ['AckNo' => 112610036563311, 'AckDt' => '2026-09-11 10:01:00', 'Irn' => $irnB, 'DocDtls' => ['No' => $b->invoice_number]]],
            ['Irn' => str_repeat('c3', 32), 'DocNo' => 'NOT-OURS'],
        ]);
        $upload = UploadedFile::fake()->createWithContent('result.json', $result);
        $this->actingAs($this->user)->post(route('finance.einvoices.import', ['month' => '2026-09']), ['result_file' => $upload])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '2 IRNs recorded.') && str_contains($m, 'NOT-OURS'));

        $this->assertSame($irnA, $a->fresh()->irn);
        $this->assertNotNull($a->fresh()->irn_signed_qr);
        $this->assertSame($irnB, $b->fresh()->irn);
        $this->assertSame('112610036563311', $b->fresh()->irn_ack_number);
    }

    public function test_an_e_way_bill_file_saves_part_b_and_follows_the_bulk_format(): void
    {
        $inv = $this->issue($this->outstation, [$this->goods(100, 600, 18), [
            'description' => 'Freight', 'hsn_sac' => '996511', 'quantity' => 1, 'rate' => 1500, 'gst_rate' => 18,
        ]]);

        // Road needs a vehicle or the transporter's ID.
        $this->actingAs($this->user)->post(route('invoices.eway-bill.json', $inv), ['transport_mode' => 'Road'])
            ->assertRedirect(route('invoices.eway-bill', $inv))->assertSessionHas('error');

        $res = $this->actingAs($this->user)->post(route('invoices.eway-bill.json', $inv), [
            'transport_mode' => 'Road', 'vehicle_number' => 'mh 12 ab 1234', 'transport_distance_km' => 840, 'transporter_name' => 'VRL Logistics',
        ])->assertOk();
        $inv->refresh();
        $this->assertSame('MH12AB1234', $inv->vehicle_number);
        $this->assertSame(840, $inv->transport_distance_km);

        $file = json_decode($res->streamedContent(), true);
        $this->assertSame(EwayBillJson::VERSION, $file['version']);
        $bill = $file['billLists'][0];
        $this->assertSame('O', $bill['supplyType']);
        $this->assertSame(1, $bill['subSupplyType']);
        $this->assertSame('INV', $bill['docType']);
        $this->assertSame('10/09/2026', $bill['docDate']);
        $this->assertSame(1, $bill['transType']);
        $this->assertSame(411030, $bill['fromPincode']);
        $this->assertSame(27, $bill['fromStateCode']);
        $this->assertSame('29AAACB1234C1Z5', $bill['toGstin']);
        $this->assertSame(560058, $bill['toPincode']);
        $this->assertSame(29, $bill['toStateCode']);
        $this->assertSame(1, $bill['transMode']);
        $this->assertSame(840, $bill['transDistance']);
        $this->assertSame('MH12AB1234', $bill['vehicleNo']);
        $this->assertSame('85444999', $bill['mainHsnCode']);

        // Only goods are listed; the freight line rides in OthValue, so the
        // bill still adds up to the invoice total.
        $this->assertCount(1, $bill['itemList']);
        $this->assertSame(['itemNo', 'productName', 'productDesc', 'hsnCode', 'quantity', 'qtyUnit', 'taxableAmount', 'sgstRate', 'cgstRate', 'igstRate', 'cessRate', 'cessNonAdvol'], array_keys($bill['itemList'][0]));
        $this->assertSame(18, $bill['itemList'][0]['igstRate']);
        $this->assertEqualsWithDelta(60000.0, $bill['totalValue'], 0.001);
        $this->assertEqualsWithDelta(10800.0, $bill['igstValue'], 0.001);
        $this->assertEqualsWithDelta(1770.0, $bill['OthValue'], 0.001);
        $this->assertEqualsWithDelta((float) $inv->grand_total, $bill['totInvValue'], 0.001);
        $this->assertEqualsWithDelta($bill['totalValue'] + $bill['cgstValue'] + $bill['sgstValue'] + $bill['igstValue'] + $bill['OthValue'], $bill['totInvValue'], 0.001);

        // The number the portal gave comes back onto the invoice and its print.
        $this->actingAs($this->user)->post(route('invoices.eway-bill.store', $inv), ['eway_bill_number' => '1234 5678'])
            ->assertSessionHasErrors('eway_bill_number');
        $this->actingAs($this->user)->post(route('invoices.eway-bill.store', $inv), [
            'eway_bill_number' => '3410 1234 5678', 'eway_bill_date' => '2026-09-10T15:30', 'eway_bill_valid_until' => '2026-09-15T23:59',
        ])->assertSessionHasNoErrors();
        $this->assertSame('341012345678', $inv->fresh()->eway_bill_number);
        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->assertSee('341012345678');

        $other = $this->issue($this->outstation, [$this->goods()]);
        $this->actingAs($this->user)->post(route('invoices.eway-bill.store', $other), ['eway_bill_number' => '341012345678'])
            ->assertSessionHasErrors('eway_bill_number');

        // From 1 January 2027 a number has 14 digits. 13 is a typing mistake.
        $this->actingAs($this->user)->post(route('invoices.eway-bill.store', $other), ['eway_bill_number' => '3410 1234 5678 9'])
            ->assertSessionHasErrors('eway_bill_number');
        $this->actingAs($this->user)->post(route('invoices.eway-bill.store', $other), ['eway_bill_number' => '3410 1234 5678 90'])
            ->assertSessionHasNoErrors();
        $this->assertSame('34101234567890', $other->fresh()->eway_bill_number);
        $this->actingAs($this->user)->get(route('invoices.show', $other))->assertOk()->assertSee('34101234567890');
    }

    public function test_rail_needs_the_transport_document_and_services_need_no_e_way_bill(): void
    {
        $inv = $this->issue($this->local, [$this->goods()]);
        $inv->forceFill(['transport_mode' => 'Rail'])->save();
        $this->assertContains('By rail, enter the transport document number and date.', app(EwayBillJson::class)->check($inv->fresh())['errors']);

        $services = $this->issue($this->local, [['description' => 'AMC visit', 'hsn_sac' => '998719', 'quantity' => 1, 'rate' => 5000, 'gst_rate' => 18]]);
        $this->assertFalse(EwayBillJson::hasGoods($services));
        $this->actingAs($this->user)->get(route('invoices.show', $services))->assertOk()->assertDontSee('Prepare e-way bill', false);
    }

    public function test_closed_books_and_billing_staff_cannot_change_irn_details(): void
    {
        $inv = $this->issue($this->local, [$this->goods()]);
        $irn = str_repeat('ef', 32);
        $this->actingAs($this->user)->post(route('invoices.einvoice.store', $inv), ['irn' => $irn])->assertSessionHasNoErrors();

        $staff = User::factory()->create();
        CompanyMember::create(['company_id' => $this->company->id, 'user_id' => $staff->id, 'email' => $staff->email, 'role' => 'staff', 'token' => 'tok-1', 'accepted_at' => now()]);
        $staff->forceFill(['active_company_id' => $this->company->id])->save();
        $this->actingAs($staff)->from(route('invoices.einvoice', $inv))->post(route('invoices.einvoice.destroy', $inv));
        $this->assertSame($irn, $inv->fresh()->irn, 'billing staff cannot remove an IRN');

        $this->company->forceFill(['books_locked_until' => '2026-09-30'])->save();
        $this->actingAs($this->user)->post(route('invoices.einvoice.destroy', $inv))->assertSessionHasErrors('irn');
        $this->actingAs($this->user)->post(route('invoices.eway-bill.store', $inv), ['eway_bill_number' => '341012345678'])
            ->assertSessionHasErrors('eway_bill_number');
        $this->assertSame($irn, $inv->fresh()->irn);
        $this->assertNull($inv->fresh()->eway_bill_number);
    }

    public function test_nothing_changes_for_a_business_that_has_not_turned_e_invoicing_on(): void
    {
        $this->company->forceFill(['einvoice_enabled' => false])->save();
        $inv = $this->issue($this->local, [['description' => 'AMC visit', 'hsn_sac' => '998719', 'quantity' => 1, 'rate' => 5000, 'gst_rate' => 18]]);

        $page = $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk();
        $page->assertDontSee('E-invoice and e-way bill')->assertDontSee('IRN');
        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->assertDontSee(route('finance.einvoices'), false);

        $this->actingAs($this->user)->patch(route('companies.update', $this->company), array_merge(
            $this->company->only(['name', 'state_id', 'country', 'invoice_prefix', 'invoice_number_padding']),
            ['default_currency' => 'INR', 'einvoice_enabled' => '1'],
        ))->assertSessionHasNoErrors();
        $this->assertTrue($this->company->fresh()->einvoice_enabled);
    }

    /**
     * Found by using the app (December 2026): the page said "add the
     * customer's PIN code", but an issued invoice reads the customer as
     * frozen at issue, so adding the PIN changed nothing and the file could
     * never be made.
     */
    public function test_a_pin_code_added_to_the_customer_after_issue_completes_the_portal_files(): void
    {
        $this->local->update(['postal_code' => null, 'city' => null]);
        $inv = $this->issue($this->local, [$this->goods()]);
        $this->assertContains("Add the customer's six-digit PIN code.", app(EInvoiceJson::class)->check($inv)['errors']);
        $this->assertContains("Add the customer's six-digit PIN code.", app(EwayBillJson::class)->check($inv)['errors']);

        $this->local->update(['postal_code' => '400093', 'city' => 'Mumbai', 'name' => 'Renamed Later', 'address_line1' => 'New address']);
        $inv = $inv->fresh(['items', 'company.state', 'customer.state', 'placeOfSupply', 'shipToState']);

        $this->assertSame([], app(EInvoiceJson::class)->check($inv)['errors']);
        $this->assertNotContains("Add the customer's six-digit PIN code.", app(EwayBillJson::class)->check($inv)['errors']);
        $buyer = app(EInvoiceJson::class)->build($inv)['BuyerDtls'];
        $this->assertSame(400093, $buyer['Pin']);
        $this->assertSame('Mumbai', $buyer['Loc']);
        // What was filled in at issue is not replaced.
        $this->assertSame('Raj Traders', $buyer['LglNm']);
        $this->assertSame('Plot 12, MIDC', $buyer['Addr1']);
        // And the issued invoice itself still reads as issued.
        $this->assertNull($inv->billedCustomer()->postal_code);
        $this->assertSame('Raj Traders', $inv->billedCustomer()->name);

        // A customer who has since moved state gives nothing to the file.
        $this->local->update(['state_id' => $this->ka->id]);
        $this->assertNull($inv->fresh()->portalCustomer()->postal_code);
    }
}
