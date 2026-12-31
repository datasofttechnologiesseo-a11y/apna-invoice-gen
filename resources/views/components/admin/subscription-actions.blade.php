@props(['u', 's'])
@php $wa = \App\Support\SubscriptionList::whatsApp($u, $s); @endphp
@if ($s['can_remind'])
    <form method="POST" action="{{ route('admin.subscriptions.remind', $u) }}" x-data="{ busy: false }" @submit="if (! confirm(@js('Email a reminder to ' . $u->email . '?'))) { $event.preventDefault() } else { busy = true }">
        @csrf
        <button :disabled="busy" class="inline-flex min-h-[40px] items-center whitespace-nowrap rounded-md bg-white px-3 text-sm font-semibold text-brand-700 ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-60">Send reminder</button>
    </form>
@endif
@if ($wa)
    <a href="{{ $wa }}" target="_blank" rel="noopener" class="inline-flex min-h-[40px] items-center whitespace-nowrap rounded-md px-3 text-sm font-semibold text-money-700 ring-1 ring-gray-300 hover:bg-gray-50">WhatsApp</a>
@endif
