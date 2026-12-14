<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
            'amount' => ['nullable', 'in:each,total'],
            'gst' => ['nullable', 'in:included,extra'],
        ], ['text.required' => 'Nothing was heard. Speak or type the sentence.', 'text.max' => 'That is too long for one bill. Say it in one sentence.']);

        $draft = $spoken->read($data['text'], $request->user()->ensureCompany(), array_filter([
            'amount' => $data['amount'] ?? null, 'gst' => $data['gst'] ?? null,
        ]));

        return response()->json(['data' => $draft + ['summary' => $spoken->summary($draft)]]);
    }
}
