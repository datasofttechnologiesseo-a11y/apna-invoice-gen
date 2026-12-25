<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * An app on a weak connection sends the same "save" again when no reply came,
 * although the first one was saved. With an Idempotency-Key header the second
 * send gets the first one's answer and nothing is saved twice: no second
 * invoice, payment, purchase bill or credit note.
 *
 * Only a success is remembered, so a refused save can be corrected and sent
 * again. The key counts together with who sent it, where to and exactly what,
 * so it can never answer for a different request. Without the header (app
 * versions already in use) nothing changes.
 */
class ReplayRepeatedRequest
{
    /** Thirty days: the phone app sends entries made without internet later, under the key of the first try. */
    private const KEEP_HOURS = 24 * 30;

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key', '');
        $user = $request->user();
        if (! $request->isMethod('post') || ! $user || $key === '' || strlen($key) > 100 || $request->allFiles()) {
            return $next($request);
        }

        $name = 'api:once:' . hash('sha256', implode('|', [
            $user->id, $user->active_company_id, $request->path(), $key, json_encode($request->all()),
        ]));

        if ($saved = Cache::get($name)) {
            return $this->replay($saved);
        }

        // A repeat can arrive while the first is still being saved: it waits.
        $lock = Cache::lock($name . ':lock', 60);
        try {
            $lock->block(15);
        } catch (LockTimeoutException) {
            return response()->json(['message' => 'This is still being saved. Wait a moment, then check the list before trying again.'], 409);
        }

        try {
            if ($saved = Cache::get($name)) {
                return $this->replay($saved);
            }

            $response = $next($request);
            if ($response instanceof JsonResponse && $response->isSuccessful()) {
                Cache::put($name, ['status' => $response->getStatusCode(), 'body' => $response->getContent()], now()->addHours(self::KEEP_HOURS));
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function replay(array $saved): JsonResponse
    {
        return JsonResponse::fromJsonString($saved['body'], $saved['status'], ['Idempotent-Replayed' => 'true']);
    }
}
