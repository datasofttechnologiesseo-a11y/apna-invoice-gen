<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\BroadcastMail;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\Invoice;
use App\Models\User;
use App\Models\UserConsent;
use App\Services\BroadcastSender;
use App\Support\AdminList;
use App\Support\MessageAudience;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Messages to all users or to chosen ones, by email or WhatsApp. */
class MessageController extends Controller
{
    public function index(): View
    {
        $messages = Broadcast::with('author:id,name')->withCount(['recipients',
            'recipients as sent_count' => fn ($q) => $q->where('status', 'sent'),
            'recipients as failed_count' => fn ($q) => $q->whereIn('status', ['failed', 'unsure']),
        ])->latest('id')->paginate(20);

        return view('admin.messages.index', compact('messages'));
    }

    public function create(Request $request): View
    {
        $message = new Broadcast(['channel' => $request->query('channel') === 'whatsapp' ? 'whatsapp' : 'email', 'kind' => 'account', 'audience' => ['who' => 'all']]);
        if ($id = $request->integer('user')) {
            $message->audience = ['who' => 'users', 'users' => [$id]];
        }

        return $this->form($message);
    }

    public function edit(Broadcast $message): View|RedirectResponse
    {
        return $message->isDraft() ? $this->form($message)
            : redirect()->route('admin.messages.show', $message)->with('error', 'This message has been sent, so it cannot be changed.');
    }

    private function form(Broadcast $message): View
    {
        $ids = array_map('intval', (array) old('users', $message->audience['users'] ?? []));

        return view('admin.messages.form', [
            'message' => $message,
            'states' => AdminList::states(),
            'chosen' => User::whereNull('erased_at')->whereIn('id', $ids)->get()->map(fn ($u) => $this->person($u))->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Broadcast(['created_by' => $request->user()->id]));
    }

    public function update(Request $request, Broadcast $message): RedirectResponse
    {
        if (! $message->isDraft()) {
            return redirect()->route('admin.messages.show', $message)->with('error', 'This message has been sent, so it cannot be changed.');
        }

        return $this->save($request, $message);
    }

    private function save(Request $request, Broadcast $message): RedirectResponse
    {
        $email = $request->input('channel') === 'email';
        // Browsers send each new line as two letters; the page counts it as one.
        if (is_string($request->input('body'))) {
            $request->merge(['body' => str_replace(["\r\n", "\r"], "\n", $request->input('body'))]);
        }
        $data = $request->validate([
            ...$this->audienceRules(),
            'subject' => [$email ? 'required' : 'nullable', 'string', 'max:120'],
            // WhatsApp gets the text inside a link, which cannot be very long.
            'body' => ['required', 'string', $email ? 'max:5000' : 'max:1000'],
            'button_label' => ['nullable', 'string', 'max:40', 'required_with:button_url'],
            'button_url' => ['nullable', 'url:https', 'max:500', 'required_with:button_label'],
        ], [
            'subject.required' => 'Write a subject.',
            'body.required' => 'Write the message.',
            'group.required_if' => 'Choose a group.',
            'users.required_if' => 'Choose at least one user.',
            'button_url.url' => 'The button link must start with https://',
            'button_url.required_with' => 'Add the link the button opens.',
            'button_label.required_with' => 'Add the words on the button.',
        ]);

        $message->fill([
            'channel' => $data['channel'], 'kind' => $data['kind'],
            'subject' => $email ? trim(preg_replace('/\s+/', ' ', $data['subject'])) : null,
            'body' => trim($data['body']),
            'button_label' => $email ? ($data['button_label'] ?? null) : null,
            'button_url' => $email ? ($data['button_url'] ?? null) : null,
            'audience' => $this->audience($data),
        ]);
        // Sent from another tab in the meantime: leave it and its list alone.
        $n = DB::transaction(function () use ($message) {
            if ($message->exists && Broadcast::whereKey($message->id)->lockForUpdate()->value('status') !== 'draft') {
                return null;
            }
            $message->save();

            return $message->fillRecipients();
        });
        if ($n === null) {
            return redirect()->route('admin.messages.show', $message)->with('error', 'This message has been sent, so it cannot be changed.');
        }

        return redirect()->route('admin.messages.show', $message)
            ->with($n ? 'status' : 'error', $n ? 'Draft saved. Check it, then send.' : 'Draft saved, but nobody in this choice can get it. Change who it goes to.');
    }

    /** @return array<string, mixed> */
    private function audienceRules(): array
    {
        return [
            'channel' => ['required', Rule::in(array_keys(Broadcast::CHANNELS))],
            'kind' => ['required', Rule::in(array_keys(Broadcast::KINDS))],
            'who' => ['required', Rule::in(['all', 'group', 'users'])],
            'group' => ['nullable', 'required_if:who,group', Rule::in(array_keys(MessageAudience::GROUPS))],
            'state' => ['nullable', 'integer', 'exists:states,id'],
            'users' => ['nullable', 'required_if:who,users', 'array', 'max:500'],
            'users.*' => ['integer'],
        ];
    }

    private function audience(array $data): array
    {
        return match ($data['who']) {
            'users' => ['who' => 'users', 'users' => array_values(array_unique(array_map('intval', $data['users'])))],
            'group' => ['who' => 'group', 'group' => $data['group'], 'state' => (int) ($data['state'] ?? 0) ?: null],
            default => ['who' => 'all', 'state' => (int) ($data['state'] ?? 0) ?: null],
        };
    }

    /** How many the choice on screen reaches. */
    public function count(Request $request): JsonResponse
    {
        $data = validator($request->all(), $this->audienceRules())->validate();

        return response()->json(MessageAudience::counts($this->audience($data), $data['channel'], $data['kind']));
    }

    /** Users to tick, by name, email, mobile or business. */
    public function people(Request $request): JsonResponse
    {
        $search = new Request(['search' => trim((string) $request->query('search'))]);

        return response()->json(AdminList::users(User::query()->whereNull('users.erased_at'), $search)
            ->with('companies')->orderBy('users.name')->orderBy('users.id')->limit(30)->get()->map(fn ($u) => $this->person($u)));
    }

    private function person(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => (string) $u->phone, 'business' => (string) $u->companies->sortBy('id')->first()?->name];
    }

    public function show(Request $request, Broadcast $message): View
    {
        $status = array_key_exists((string) $request->query('status'), BroadcastRecipient::LABELS) ? $request->query('status') : null;
        $recipients = $message->recipients()->with('user.companies')
            ->when($status, fn ($q) => $q->where('status', $status))->orderBy('id')->paginate(50)->withQueryString();
        $sample = $message->recipients()->with('user.companies')->orderBy('id')->first()?->user ?? $request->user();

        return view('admin.messages.show', [
            'message' => $message, 'recipients' => $recipients, 'status' => $status, 'totals' => $message->totals(), 'sample' => $sample,
            'preview' => $message->isEmail() ? (new BroadcastMail($message, $sample))->render() : null,
            // Someone may have taken their yes back after a WhatsApp offer was started.
            'agreed' => $message->isEmail() ? collect() : MessageAudience::reachable(User::query()->whereNull('users.erased_at')->whereIn('users.id', $recipients->pluck('user_id')), 'whatsapp', $message->kind)->pluck('users.id'),
            'counts' => $message->isDraft() ? MessageAudience::counts($message->audience, $message->channel, $message->kind) : null,
            'leftToday' => BroadcastSender::leftToday(),
            // The server's clock job sends the emails: say so when it does not run.
            'stuck' => $message->isEmail() && $message->status === 'sending' && BroadcastSender::leftToday() > 0
                && $message->started_at?->lt(now()->subMinutes(5)) && ! BroadcastRecipient::where('sent_at', '>=', now()->subMinutes(5))->whereHas('broadcast', fn ($q) => $q->where('channel', 'email'))->exists(),
        ]);
    }

    public function test(Request $request, Broadcast $message): RedirectResponse
    {
        abort_unless($message->isEmail(), 404);
        try {
            Mail::to($request->user()->email)->send(new BroadcastMail($message, $request->user()));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The test could not be sent. Check the mail settings on the server.');
        }

        return back()->with('status', 'Test sent to ' . $request->user()->email . '.');
    }

    public function send(Request $request, Broadcast $message): RedirectResponse
    {
        $seen = $request->integer('people', -1);
        // Locked, so pressing twice starts it once. The list is made again: a draft may be days old.
        [$started, $n] = DB::transaction(function () use ($message, $seen) {
            if (Broadcast::whereKey($message->id)->lockForUpdate()->value('status') !== 'draft') {
                return [false, null];
            }
            $n = $message->fillRecipients();
            if ($n === 0 || ($seen >= 0 && $seen !== $n)) {
                return [false, $n];
            }
            Broadcast::whereKey($message->id)->update(['status' => 'sending', 'started_at' => now()]);

            return [true, $n];
        });
        if ($n === 0) {
            return back()->with('error', 'Nobody in this choice can get it. Change who it goes to.');
        }
        if (! $started && $n !== null) {
            return back()->with('error', "The list has changed since you opened this page. It now goes to {$n}. Check it and send again.");
        }
        if ($started) {
            AuditLog::record('admin.message.sent', Broadcast::CHANNELS[$message->channel] . " to {$n}: {$message->title()}", $message);
        }

        return back()->with('status', $message->isEmail() ? 'Sending has started. You can close this page.' : 'Ready. Press WhatsApp next to each name.');
    }

    public function stop(Broadcast $message): RedirectResponse
    {
        if (Broadcast::whereKey($message->id)->whereIn('status', ['sending', 'paused'])->update(['status' => 'stopped'])) {
            AuditLog::record('admin.message.stopped', "Message stopped: {$message->title()}", $message);
        }

        return back()->with('status', 'Stopped. Those already sent cannot be taken back.');
    }

    /** Go on after a stop or a pause, and try the failed ones once more. */
    public function resume(Broadcast $message): RedirectResponse
    {
        if (in_array($message->status, ['stopped', 'paused', 'done'], true)) {
            $message->recipients()->where('status', 'failed')->update(['status' => 'waiting', 'note' => null]);
            if ($message->recipients()->where('status', 'waiting')->exists()) {
                $message->forceFill(['status' => 'sending', 'started_at' => now(), 'finished_at' => null])->save();
            }
        }

        return back()->with('status', 'Sending again to those who did not get it.');
    }

    public function destroy(Broadcast $message): RedirectResponse
    {
        if (! $message->isDraft()) {
            return back()->with('error', 'This message has been sent, so it stays in the list.');
        }
        $message->delete();

        return redirect()->route('admin.messages.index')->with('status', 'Draft deleted.');
    }

    /** WhatsApp, one person: sent, not sent after all, or asked us to stop. */
    public function mark(Request $request, Broadcast $message, BroadcastRecipient $recipient): JsonResponse|RedirectResponse
    {
        abort_unless($recipient->broadcast_id === $message->id && ! $message->isEmail() && ! $message->isDraft(), 404);
        $as = $request->validate(['as' => ['required', Rule::in(['sent', 'waiting', 'skipped', 'stop'])]])['as'];

        if ($as === 'stop') {
            UserConsent::record($recipient->user_id, User::consentType('whatsapp'), false, 'whatsapp_reply', $request);
            $recipient->forceFill(['status' => $recipient->status === 'sent' ? 'sent' : 'skipped', 'note' => 'Asked not to get offers on WhatsApp.'])->save();
        } else {
            $recipient->forceFill(['status' => $as, 'sent_at' => $as === 'sent' ? now() : null])->save();
        }
        if ($as === 'waiting' && $message->status === 'done') {
            $message->forceFill(['status' => 'sending', 'finished_at' => null])->save();
        }
        $message->finishIfDone();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
