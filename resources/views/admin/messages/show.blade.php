@php
    $total = array_sum($totals);
    $btn = 'inline-flex min-h-[44px] items-center justify-center rounded-md px-4 text-sm font-semibold';
    $plain = $btn . ' bg-white text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50';
    $people = fn (int $n) => $n . ($n === 1 ? ' person' : ' people');
    $canResume = $message->isEmail() && ! $message->isDraft() && $message->status !== 'sending' && ($totals['waiting'] + $totals['failed'] > 0);
@endphp
<x-layouts.admin :title="$message->title()" :subtitle="\App\Models\Broadcast::CHANNELS[$message->channel] . ' · ' . \App\Support\MessageAudience::describe($message->audience)">
    <x-slot:action>
        <a href="{{ route('admin.messages.index') }}" class="inline-flex min-h-[40px] items-center px-1 text-sm text-gray-600 hover:text-gray-900">← All messages</a>
    </x-slot:action>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-start">
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-display text-lg font-bold text-gray-900">{{ $message->isDraft() ? 'Check and send' : 'Progress' }}</h2>
                @include('admin.messages.status')
            </div>

            @if ($message->isDraft())
                <p class="mt-3 text-gray-700">This goes to <strong class="text-gray-900">{{ $people($total) }}</strong>.</p>
                @if ($counts['not_agreed'] || $counts['no_contact'])
                    <p class="mt-1 text-sm text-gray-600">
                        @if ($counts['not_agreed']) {{ $counts['not_agreed'] }} left out: not agreed to offers. @endif
                        @if ($counts['no_contact']) {{ $counts['no_contact'] }} left out: {{ $message->isEmail() ? 'email never confirmed' : 'no mobile number' }}. @endif
                    </p>
                @endif
                @if ($message->isEmail() && $total > $leftToday)
                    <p class="mt-2 text-sm text-gray-600">Up to {{ config('broadcasts.per_day') }} emails go out in a day, so this takes {{ 1 + (int) ceil(($total - $leftToday) / config('broadcasts.per_day')) }} days.</p>
                @endif
                <div class="mt-5 flex flex-wrap gap-2">
                    @if ($message->isEmail())
                        <form method="POST" action="{{ route('admin.messages.test', $message) }}">@csrf<button class="{{ $plain }}">Send a test to me</button></form>
                    @endif
                    <a href="{{ route('admin.messages.edit', $message) }}" class="{{ $plain }}">Change</a>
                    <form method="POST" action="{{ route('admin.messages.destroy', $message) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="{{ $btn }} text-danger-700 hover:bg-danger-50">Delete</button></form>
                </div>
                @if ($total)
                    <form method="POST" action="{{ route('admin.messages.send', $message) }}" class="mt-4"
                          onsubmit="return confirm(@js($message->isEmail() ? 'Send this email to ' . $people($total) . '? It cannot be taken back.' : 'Start sending to ' . $people($total) . ' on WhatsApp?'))">
                        @csrf
                        <input type="hidden" name="people" value="{{ $total }}">
                        <button class="{{ $btn }} w-full bg-brand-700 text-white hover:bg-brand-800 sm:w-auto">{{ $message->isEmail() ? 'Send to ' . $people($total) : 'Start sending' }}</button>
                    </form>
                @endif
            @else
                <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-brand-700" style="width: {{ $total ? round(100 * ($total - $totals['waiting'] - $totals['sending']) / $total) : 0 }}%"></div></div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    @foreach (['sent' => 'Sent', 'waiting' => 'Waiting', 'failed' => 'Failed', 'skipped' => 'Left out'] as $key => $label)
                        <div class="rounded-lg bg-gray-50 p-3"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-display text-2xl font-extrabold tabular-nums {{ $key === 'failed' && $totals['failed'] ? 'text-danger-700' : 'text-gray-900' }}">{{ $totals[$key] + ($key === 'waiting' ? $totals['sending'] : 0) + ($key === 'failed' ? $totals['unsure'] : 0) }}</dd></div>
                    @endforeach
                </dl>
                @if ($stuck)
                    <p role="alert" class="mt-4 rounded-lg border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">Nothing has gone out for 5 minutes. Check that the server's scheduler (cron) is running.</p>
                @elseif ($message->isEmail() && $message->status === 'sending' && $leftToday === 0)
                    <p class="mt-4 text-sm text-gray-700">Today's {{ config('broadcasts.per_day') }} emails are done. The rest go out tomorrow.</p>
                @elseif ($message->status === 'paused')
                    <p role="alert" class="mt-4 rounded-lg border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">The mail server refused 5 emails in a row, so sending stopped. Check the mail settings, then go on.</p>
                @endif
                <div class="mt-5 flex flex-wrap gap-2">
                    @if (in_array($message->status, ['sending', 'paused'], true))
                        <form method="POST" action="{{ route('admin.messages.stop', $message) }}" onsubmit="return confirm('Stop sending? Those already sent cannot be taken back.')">@csrf<button class="{{ $plain }}">Stop</button></form>
                        <a href="{{ request()->fullUrl() }}" class="{{ $plain }}">Refresh</a>
                    @endif
                    @if ($canResume || (! $message->isEmail() && $message->status === 'stopped'))
                        <form method="POST" action="{{ route('admin.messages.resume', $message) }}">@csrf<button class="{{ $btn }} bg-brand-700 text-white hover:bg-brand-800">{{ $message->status === 'done' ? 'Try the failed ones again' : 'Go on sending' }}</button></form>
                    @endif
                </div>
            @endif
        </section>

        <section class="min-w-0 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <h2 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-700 sm:px-5">As {{ $sample->name }} sees it</h2>
            @if ($preview !== null)
                <iframe srcdoc="{{ $preview }}" sandbox="" title="Preview of the email" class="h-[34rem] w-full"></iframe>
            @else
                <div class="bg-[#efeae2] p-4 sm:p-6"><p class="ml-auto max-w-sm whitespace-pre-line break-words rounded-lg bg-[#d9fdd3] p-3 text-sm text-gray-900 shadow-sm">{{ $message->textFor($sample) }}{{ $message->isOffer() ? "\n\nReply STOP if you do not want these messages." : '' }}</p></div>
            @endif
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-4 py-3 sm:px-5">
            <h2 class="font-display font-bold text-gray-900">{{ $message->isDraft() ? 'Who gets it' : 'Who got it' }}</h2>
            @unless ($message->isDraft())
                <form method="GET">
                    <select name="status" aria-label="Show" onchange="this.form.submit()" class="min-h-[40px] rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600">
                        <option value="">Everyone</option>
                        @foreach (\App\Models\BroadcastRecipient::LABELS as $value => $label)@if ($totals[$value])<option value="{{ $value }}" @selected($status === $value)>{{ $label }} ({{ $totals[$value] }})</option>@endif @endforeach
                    </select>
                    <noscript><button class="{{ $plain }}">Show</button></noscript>
                </form>
            @endunless
        </div>
        <ul class="divide-y divide-gray-100">
            @forelse ($recipients as $r)
                @php $link = ! $message->isEmail() && $message->status === 'sending' && $agreed->contains($r->user_id) ? $message->whatsAppLink($r->user) : null; @endphp
                <li class="flex flex-col gap-3 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between sm:px-5"
                    @if (! $message->isEmail()) x-data="{ as: @js($r->status), async mark(as) { const r = await fetch(@js(route('admin.messages.mark', [$message, $r])), { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ as }) }).catch(() => null); if (r?.ok) this.as = as === 'stop' ? (this.as === 'sent' ? 'sent' : 'skipped') : as; else alert('Not saved. Reload the page and try again.'); } }" @endif>
                    <div class="min-w-0">
                        <a href="{{ route('admin.users.show', $r->user) }}" class="break-words font-semibold text-brand-700 hover:underline">{{ $r->user->name }}</a>
                        <p class="break-all text-xs text-gray-600">{{ $message->isEmail() ? $r->user->email : $r->user->phone }}</p>
                        @if ($r->note)<p class="mt-0.5 text-xs text-gray-600">{{ $r->note }}</p>@endif
                    </div>
                    @if ($message->isDraft())
                    @elseif ($message->isEmail())
                        <span class="shrink-0 {{ in_array($r->status, ['failed', 'unsure'], true) ? 'font-semibold text-danger-700' : 'text-gray-700' }}">{{ \App\Models\BroadcastRecipient::LABELS[$r->status] ?? $r->status }}@if ($r->sent_at), {{ $r->sent_at->format('d M, h:i A') }}@endif</span>
                    @else
                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <span x-show="as === 'sent'" x-cloak class="font-semibold text-money-700">Sent</span>
                            <span x-show="as === 'skipped'" x-cloak class="text-gray-600">Left out</span>
                            @if ($link)
                                <a x-show="as === 'waiting'" href="{{ $link }}" target="_blank" rel="noopener noreferrer" @click="mark('sent')" class="{{ $btn }} bg-brand-700 text-white hover:bg-brand-800">WhatsApp</a>
                            @elseif ($message->status === 'sending')
                                <span x-show="as === 'waiting'" class="text-gray-600">{{ $message->isOffer() ? 'No longer agrees to offers' : 'No usable number' }}</span>
                                <button type="button" x-show="as === 'waiting'" @click="mark('skipped')" class="{{ $plain }}">Leave out</button>
                            @endif
                            <button type="button" x-show="as === 'sent'" x-cloak @click="mark('waiting')" class="{{ $plain }}">Not sent</button>
                            @if ($message->isOffer())<button type="button" x-show="as !== 'skipped'" @click="mark('stop')" class="{{ $plain }}">Said STOP</button>@endif
                        </div>
                    @endif
                </li>
            @empty
                <li class="px-4 py-12 text-center text-gray-600">Nobody here.</li>
            @endforelse
        </ul>
    </section>
    <div class="mt-4">{{ $recipients->links() }}</div>
</x-layouts.admin>
