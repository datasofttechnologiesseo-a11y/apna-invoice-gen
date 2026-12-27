<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Services\SpokenBill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The mobile app's side of "Speak the bill": it sends the sentence and gets
 * back the customer, lines and notes to fill its own invoice screen with.
 * Nothing is saved here.
 */
class SpokenBillController extends Controller
{
    public function read(Request $request, SpokenBill $spoken): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:' . SpokenBill::MAX_LENGTH],
            // The phone's other guesses at the same words. The one that reads best as a bill is used.
            'alternatives' => ['nullable', 'array', 'max:4'],
            'alternatives.*' => ['string', 'max:' . SpokenBill::MAX_LENGTH],
            'amount' => ['nullable', 'in:each,total'],
            'gst' => ['nullable', 'in:included,extra'],
        ], ['text.required' => 'Nothing was heard. Speak or type the sentence.', 'text.max' => 'That is too long for one bill. Say it in one sentence.']);

        $company = $request->user()->ensureCompany();
        $draft = $spoken->best(array_merge([$data['text']], $data['alternatives'] ?? []), $company, array_filter([
            'amount' => $data['amount'] ?? null, 'gst' => $data['gst'] ?? null,
        ]));

        // The app's form works with whole records: the customer heard, the ones
        // the name may be, and the cess of a saved item.
        $ids = array_filter(array_merge([$draft['customer']['id']], array_column($draft['customer']['suggestions'], 'id')));
        $customers = $ids ? $company->customers()->with('state')->whereKey($ids)->get()->keyBy('id') : collect();
        $products = $company->products()->whereKey(array_filter(array_column($draft['lines'], 'product_id')))->get()->keyBy('id');
        $record = fn (?int $id) => $id && $customers->has($id) ? new CustomerResource($customers[$id]) : null;
        $draft['customer']['record'] = $record($draft['customer']['id']);
        $draft['customer']['suggested'] = array_values(array_filter(array_map(fn ($s) => $record($s['id']), $draft['customer']['suggestions'])));
        $draft['lines'] = array_map(fn (array $l) => $l + [
            'cess_rate' => (float) ($products->get($l['product_id'])->cess_rate ?? 0),
            'cess_per_unit' => (float) ($products->get($l['product_id'])->cess_per_unit ?? 0),
        ], $draft['lines']);

        return response()->json(['data' => $draft + ['summary' => $spoken->summary($draft)]]);
    }
}
