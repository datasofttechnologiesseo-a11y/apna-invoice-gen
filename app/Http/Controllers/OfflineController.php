<?php

namespace App\Http\Controllers;

use App\Support\Offline;
use App\Support\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OfflineController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids', ''))), 0, 200);
        $done = $ids === [] ? [] : DB::table('offline_entries')->where('user_id', Team::realUser()->id)->whereIn('entry_id', $ids)
            ->pluck('answer', 'entry_id')->map(fn ($a) => json_decode((string) $a, true) ?: [])->all();

        return response()->json(['key' => Offline::key($request), 'token' => csrf_token(), 'done' => (object) $done])
            ->header('Cache-Control', 'no-store');
    }
}
