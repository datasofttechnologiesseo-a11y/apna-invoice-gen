<x-layouts.admin title="Messages" subtitle="Write to all users or to chosen ones, by email or WhatsApp">
    <x-slot:action>
        <a href="{{ route('admin.messages.create') }}" class="inline-flex min-h-[40px] items-center rounded-md bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">New message</a>
    </x-slot:action>

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <ul class="divide-y divide-gray-100">
            @forelse ($messages as $m)
                <li>
                    <a href="{{ route('admin.messages.show', $m) }}" class="flex flex-col gap-x-6 gap-y-2 px-4 py-4 text-sm hover:bg-gray-50 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <span class="min-w-0">
                            <span class="block break-words font-semibold text-gray-900">{{ $m->title() }}</span>
                            <span class="mt-0.5 block text-xs text-gray-600">{{ \App\Models\Broadcast::CHANNELS[$m->channel] }} · {{ \App\Support\MessageAudience::describe($m->audience) }} · {{ $m->created_at->format('d M Y, h:i A') }}</span>
                        </span>
                        <span class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-1">
                            <span class="tabular-nums text-gray-700">{{ $m->isDraft() ? $m->recipients_count . ' to send' : $m->sent_count . ' of ' . $m->recipients_count . ' sent' }}@if ($m->failed_count), <span class="text-danger-700">{{ $m->failed_count }} failed</span>@endif</span>
                            @include('admin.messages.status', ['message' => $m])
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-4 py-14 text-center">
                    <p class="font-semibold text-gray-900">No messages yet</p>
                    <p class="mt-1 text-sm text-gray-600">Write one, look at it, send yourself a test, then send it.</p>
                    <a href="{{ route('admin.messages.create') }}" class="mt-4 inline-flex min-h-[44px] items-center rounded-md bg-brand-700 px-5 text-sm font-semibold text-white hover:bg-brand-800">New message</a>
                </li>
            @endforelse
        </ul>
    </div>
    <div class="mt-4">{{ $messages->links() }}</div>
</x-layouts.admin>
