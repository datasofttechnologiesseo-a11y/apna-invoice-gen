<?php

namespace Tests\Feature\Purchases\Concerns;

use App\Models\Company;
use App\Models\PurchaseBill;
use App\Models\State;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Carbon;

/**
 * A Maharashtra business with suppliers in Maharashtra, Karnataka and
 * abroad, and helpers to book purchase invoices through the real form.
 */
trait BuildsPurchaseBooks
{
    protected User $user;
    protected Company $company;
    protected State $mh;
    protected State $ka;
    protected State $foreign;

    protected function setUpBooks(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 12:00:00'));

        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->ka = State::factory()->create(['gst_code' => '29', 'name' => 'Karnataka']);
        $this->foreign = State::factory()->create(['gst_code' => '96', 'name' => 'Foreign Country']);

        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id,
            'state_id' => $this->mh->id,
            'gstin' => '27ABCDE1234F1Z0',
            'onboarded_at' => now(),
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
    }

    protected function vendor(State $state, ?string $gstin, string $name): Vendor
    {
        return $this->company->vendors()->create([
            'user_id' => $this->user->id,
            'name' => $name,
            'state_id' => $state->id,
            'gstin' => $gstin,
        ]);
    }

    /** Book a purchase invoice through the form; one line unless given. */
    protected function bill(Vendor $vendor, array $overrides = []): PurchaseBill
    {
        $payload = array_merge([
            'vendor_id' => $vendor->id,
            'bill_number' => 'PB-' . (PurchaseBill::count() + 1),
            'bill_date' => '2026-11-05',
            'itc_eligible' => 1,
            'expense_category' => 'misc',
            'payment_method' => 'neft',
            'items' => [
                ['description' => 'Steel sheets', 'hsn_sac' => '7208', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 10000, 'gst_rate' => 18],
            ],
        ], $overrides);

        $this->actingAs($this->user)->post(route('purchases.store'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect();

        return PurchaseBill::latest('id')->firstOrFail();
    }

    protected function note(PurchaseBill $bill, array $data)
    {
        return $this->actingAs($this->user)->post(route('purchases.notes.store', $bill), array_merge([
            'kind' => 'credit',
            'note_number' => 'CN-1',
            'note_date' => '2026-11-15',
            'reason' => 'purchase_return',
        ], $data));
    }

    protected function gstr3b(string $from, string $to): array
    {
        return app(\App\Services\Gstr3bBuilder::class)->build($this->company->fresh(), Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay());
    }
}
