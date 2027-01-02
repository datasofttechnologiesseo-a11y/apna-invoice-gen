<x-layouts.admin title="Emails" subtitle="Every email the site sent: codes, notices, reminders and bills">
    @if (in_array(config('mail.mailers.' . config('mail.default') . '.transport'), ['log', 'array'], true))
        <p role="alert" class="mb-4 rounded-2xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm text-danger-800"><strong>Emails are not going out.</strong> This server only writes them to its log file. Fill in the mail settings in the server's .env file.</p>
    @endif

    <x-admin.figures class="mb-4" :rows="array_map(fn ($f) => [$f[0], number_format($f[1]), $f[2], route('admin.emails.index', $f[3]), $f[0] === 'Not sent' && $f[1] > 0], $figures)" />

    <x-admin.filters route="admin.emails.index" placeholder="Email address, name or subject" :selects="[
        'kind' => ['All kinds', array_map(fn ($k) => $k[0], \App\Models\EmailLog::KINDS)],
        'status' => ['Sent or not', ['sent' => 'Sent', 'failed' => 'Not sent']],
        'account' => ['All people', ['none' => 'Code sent, no account']],
        'period' => ['Any time', \App\Support\AdminList::PERIODS],
    ]" />

    <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white">
        <ul class="divide-y divide-gray-100">
            @forelse ($emails as $e)
                @php $who = $e->toCustomer() ? $e->user : ($accounts[mb_strtolower($e->to_email)] ?? $e->user); @endphp
                <li>
                    <a href="{{ route('admin.emails.show', $e) }}" class="grid gap-x-5 gap-y-1.5 px-4 py-3.5 text-sm transition hover:bg-brand-50/50 sm:px-5 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1.5fr)_9.5rem_7rem] lg:items-center">
                        <span class="flex min-w-0 items-center gap-3">
                            <x-admin.avatar :name="$e->toCustomer() ? $e->to_email : ($who?->name ?? $e->to_email)" />
                            <span class="min-w-0">
                                <span class="block break-all font-semibold text-gray-900">{{ $e->to_email }}</span>
                                <span class="block text-xs text-gray-500">@if ($e->toCustomer())From {{ $who?->name ?? 'a removed account' }}@elseif ($who){{ $who->name }}@elseif ($e->kind === 'code')<span class="font-semibold text-accent-800">No account yet</span>@else No account @endif</span>
                            </span>
                        </span>
                        <span class="min-w-0 max-lg:pl-12">
                            <span class="block break-words text-gray-900">{{ $e->subject }}</span>
                            <span class="block text-xs text-gray-500">{{ $e->kindLabel() }}{{ $e->attachments ? ', with a file' : '' }}</span>
                        </span>
                        <span class="flex flex-wrap items-center gap-x-3 gap-y-1 max-lg:pl-12 lg:contents">
                            <span><x-admin.email-status :email="$e" /></span>
                            <span class="text-xs text-gray-600 lg:hidden"><x-admin.when :at="$e->created_at" inline /></span>
                            <span class="hidden text-right lg:block"><x-admin.when :at="$e->created_at" /></span>
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-4 py-14 text-center">
                    <p class="font-semibold text-gray-900">{{ request()->hasAny(['search', 'kind', 'status', 'account', 'period']) ? 'No emails match' : 'No emails yet' }}</p>
                    <p class="mt-1 text-sm text-gray-600">Each email appears here as soon as it is sent.</p>
                </li>
            @endforelse
        </ul>
    </div>
    <p class="mt-3 text-xs text-gray-500">Kept for {{ config('admin.email_days') }} days. Codes and links that open an account are never stored.</p>
    <div class="mt-4">{{ $emails->links() }}</div>
</x-layouts.admin>
