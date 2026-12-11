<?php

namespace App\Http\Controllers;

use App\Services\SpokenBill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Speak the bill": a sentence, spoken into the browser or typed, is read
 * into party, items, price and GST and opens the new invoice, quotation,
 * purchase invoice or cash memo form filled in. Nothing is saved until the
 * user saves that form.
 */
class SpokenBillController extends Controller
{
    /** How long a sentence stays readable by its link: long enough to add a new customer and come back. */
    public const KEEP_MINUTES = 60;

    /** The new-document form each kind opens. */
    public const FORMS = [
        'invoice' => 'invoices.create',
        'quotation' => 'quotations.create',
        'purchase' => 'purchases.create',
        'cash_memo' => 'finance.cash-memos.create',
    ];

    public function store(Request $request, SpokenBill $spoken): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:' . SpokenBill::MAX_LENGTH],
            // The listening's other guesses at the same words. The one that reads best as a bill is used.
            'alternatives' => ['nullable', 'array', 'max:4'],
            'alternatives.*' => ['string', 'max:' . SpokenBill::MAX_LENGTH],
            'kind' => ['nullable', 'string', 'in:' . implode(',', SpokenBill::KINDS)],
        ], ['text.required' => 'Nothing was heard. Speak or type the sentence.', 'text.max' => 'That is too long for one bill. Say it in one sentence.']);
        $user = $request->user();
        $kind = $data['kind'] ?? 'invoice';
        $draft = $spoken->best(array_merge([$data['text']], $data['alternatives'] ?? []), $user->ensureCompany(), [], $kind);
        if (! $draft['ok']) {
            return response()->json([
                'message' => in_array($kind, ['purchase', 'cash_memo'], true)
                    ? 'That did not sound like a purchase. Say what was bought, how many and the price.'
                    : 'That did not sound like a bill. Say what was sold, how many and the price.',
                'heard' => $draft['heard'],
            ], 422);
        }

        $token = Str::random(24);
        Cache::put(self::key($user->id, $token), $draft['heard'], now()->addMinutes(self::KEEP_MINUTES));

        return response()->json([
            'url' => route(self::FORMS[$kind], ['spoken' => $token]),
            'heard' => $draft['heard'],
            'summary' => $spoken->summary($draft),
        ]);
    }

    /**
     * The sentence behind ?spoken=… on a new-document form, read again for
     * that form (so a party or item added a moment ago is found), or null.
     * The price can be read the other way with ?amount=each|total and
     * ?gst=included|extra.
     */
    public static function draftFor(Request $request, \App\Models\Company $company, string $kind): ?array
    {
        $token = $request->query('spoken');
        $sentence = is_string($token) ? Cache::get(self::key($request->user()->id, $token)) : null;
        if (! is_string($sentence)) {
            return null;
        }
        $draft = app(SpokenBill::class)->read($sentence, $company, array_filter([
            'amount' => in_array($request->query('amount'), ['each', 'total'], true) ? $request->query('amount') : null,
            'gst' => in_array($request->query('gst'), ['included', 'extra'], true) ? $request->query('gst') : null,
        ]), $kind);

        return $draft + ['token' => $token, 'kind' => $kind];
    }

    public static function key(int $userId, string $token): string
    {
        return "spoken-bill:{$userId}:{$token}";
    }
}
