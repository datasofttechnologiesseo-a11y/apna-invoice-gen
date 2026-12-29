<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How the account stands, for the app. Plans are not sold in the app, so no price or payment details here. */
class PlanController extends Controller
{
    public function index(Request $request, PlanService $plans): JsonResponse
    {
        $s = $plans->status($request->user());

        return response()->json([
            'state' => $s['state'],
            'early' => $s['early'],
            'can_issue' => $s['can_issue'],
            'issued' => $s['issued'],
            'included' => $s['included'],
            'left' => $s['left'],
            'ends_on' => $s['ends_on']?->toDateString(),
            'ending_soon' => $s['ending_soon'],
            'notice_until' => $s['notice_until']?->toDateString(),
            'can_quote' => $s['can_quote'],
            'quotes' => $s['quotes'],
            'quotes_included' => $s['quotes_included'],
            'quotes_left' => $s['quotes_left'],
        ]);
    }
}
