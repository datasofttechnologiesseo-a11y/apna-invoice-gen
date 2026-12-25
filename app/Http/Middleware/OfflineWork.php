<?php

namespace App\Http\Middleware;

use App\Support\Offline;
use App\Support\SavedOnce;
use App\Support\Team;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Working without internet, on the web.
 *
 * Reading: pages the browser may keep are marked with whose copy they are;
 * a page seen signed out tells it to throw all copies away.
 *
 * Writing: a form filled offline is sent later by resources/js/offline.js with
 * an entry id. The id and the record are saved in one transaction, so however
 * often it is sent, it is saved once, and a repeat gets the first answer.
 */
class OfflineWork
{
    public function handle(Request $request, Closure $next): Response
    {
        $sent = (string) $request->header('X-Offline-Id', '');
        // Opened from the waiting list to be corrected: an ordinary form
        // post that carries the id along.
        $typed = is_string($request->input('_offline_id')) ? $request->input('_offline_id') : '';
        $id = $sent ?: $typed;
        if ($id !== '' && $request->isMethod('POST') && Team::realUser() && $request->routeIs(...Offline::FORMS)) {
            abort_unless(preg_match('/^[A-Za-z0-9:-]{8,64}$/', $id) === 1, 422);

            return $this->once($request, $next, $id, $sent !== '');
        }

        // Messages for the person's next page ("Invoice issued", what to
        // correct) are neither used up nor printed into a kept copy here.
        $quiet = $request->hasHeader('X-Offline-Ready') || $request->routeIs('offline.session');
        $oneTime = (array) $request->session()->get('_flash.old', []);
        if ($quiet) {
            $request->session()->forget($oneTime);
            $oneTime = [];
        }

        $response = $next($request);
        if ($quiet) {
            $this->leaveSessionAlone($request);
        }
        if ($request->isMethod('GET') && $response->getStatusCode() === 200) {
            if (! $request->user()) {
                if (str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
                    $response->headers->set('X-Offline-Copy', 'clear');
                }
            } elseif ($oneTime === [] && Offline::keepsCopy($request) && ($key = Offline::key($request))) {
                $response->headers->set('X-Offline-Copy', $key);
            }
        }

        return $response;
    }

    private function once(Request $request, Closure $next, string $id, bool $json): Response
    {
        if ($json && $request->header('X-Offline-Key') !== Offline::key($request)) {
            return response()->json(['reason' => 'account', 'message' => 'Entered under another sign-in or business.'], 409);
        }
        if ($json) {
            // A message left over from another page must not be read as this entry's answer.
            $request->session()->forget((array) $request->session()->get('_flash.old', []));
        }
        $user = Team::realUser();
        $row = fn () => DB::table('offline_entries')->where('user_id', $user->id)->where('entry_id', $id);

        DB::beginTransaction();
        try {
            // A second send of the same entry waits here until the first is done.
            $new = DB::table('offline_entries')->insertOrIgnore([
                'user_id' => $user->id, 'company_id' => $user->active_company_id, 'entry_id' => $id, 'created_at' => now(),
            ]);
            if (! $new) {
                DB::rollBack();
                $answer = json_decode((string) $row()->value('answer'), true) ?: [];

                return $json ? response()->json($answer + ['repeat' => true])
                    : redirect($answer['url'] ?? route('invoices.index'))->with('status', SavedOnce::MESSAGE);
            }

            $response = $next($request);
            [$answer, $problem] = $this->read($request, $response);
            if ($answer === null) {
                DB::rollBack();
            } else {
                $row()->update(['answer' => json_encode($answer)]);
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        if (! $json) {
            return $response;
        }
        // The messages were for the next page; they go back in the answer
        // instead, and the page the person is on keeps its own.
        $this->leaveSessionAlone($request);
        $request->session()->forget(['errors', 'error', 'warning', 'status', 'status_action', 'ask_payment', 'just_paid', 'review_invite', 'review_prompt', 'kept_invoice_done', '_old_input']);
        if ($answer !== null) {
            return response()->json($answer);
        }

        return $response->getStatusCode() >= 500 ? $response : response()->json(['message' => $problem], 422);
    }

    /** A request made in the background does not write the session (StartSession skips these). */
    private function leaveSessionAlone(Request $request): void
    {
        // Signed in again by "Remember me" just now: this session is new and must
        // be kept, or the token given out with it would belong to none (419).
        if (Auth::guard('web')->viaRemember()) {
            return;
        }
        $request->attributes->set('precognitive', true);
    }

    /** @return array{0: ?array, 1: ?string} what was saved, or why it was not */
    private function read(Request $request, Response $response): array
    {
        if ($response instanceof JsonResponse) {
            $data = (array) $response->getData(true);
            if ($response->isSuccessful()) {
                return [$data, null];
            }
            $errors = collect($data['errors'] ?? [])->flatten()->filter()->implode(' ');

            return [null, $errors ?: ($data['message'] ?? 'Not saved.')];
        }
        if (! $response instanceof RedirectResponse) {
            return [null, 'Not saved (' . $response->getStatusCode() . ').'];
        }
        $session = $request->session();
        $bag = $session->get('errors');
        if ($bag instanceof ViewErrorBag || $bag instanceof MessageBag) {
            $bag = $bag instanceof ViewErrorBag ? $bag->getBag('default') : $bag;
            if ($bag->isNotEmpty()) {
                return [null, implode(' ', array_unique($bag->all()))];
            }
        }
        if (is_string($session->get('status')) && $session->get('status') !== '') {
            return [['url' => $response->getTargetUrl(), 'message' => $session->get('status')], null];
        }

        return [null, (string) ($session->get('error') ?? $session->get('warning') ?? 'Not saved. Open it and check the details.')];
    }
}
