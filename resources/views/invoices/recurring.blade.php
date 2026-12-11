<x-app-layout title="Recurring invoices">
    <x-slot name="header">
        <x-breadcrumbs :items="[['label' => 'Invoices', 'href' => route('invoices.index')], ['label' => 'Recurring']]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Recurring invoices</h1>
    </x-slot>
    <div class="py-6 sm:py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />
            <p class="text-sm text-gray-600">Each schedule makes a draft copy of an invoice on its date. Check the draft and issue it; nothing is issued or sent on its own. To set one up, open an issued invoice and use Repeat this invoice.</p>
            <div class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                @if ($schedules->isEmpty())
                    <p class="p-6 text-sm text-gray-600">No recurring invoices yet.</p>
                @else
                    <ul class="divide-y divide-gray-100">
                        @foreach ($schedules as $r)
                            <li class="p-4 flex flex-col sm:flex-row sm:items-center gap-3">
                                <div class="flex-1 min-w-0">
                                    <div class="font-semibold text-gray-900">
                                        @if ($r->source)<a href="{{ route('invoices.show', $r->source) }}" class="hover:underline">{{ $r->source->customer?->name ?? 'Customer' }} · {{ $r->source->invoice_number }}</a>@else Invoice removed @endif
                                    </div>
                                    <div class="text-sm text-gray-600">
                                        {{ $r->frequencyLabel() }} · ₹{{ inr($r->source?->grand_total ?? 0) }}
                                        · {{ $r->active ? 'next on ' . $r->next_on->format('d M Y') : 'paused' }}
                                        @if ($r->ends_on) · until {{ $r->ends_on->format('d M Y') }} @endif
                                        · {{ $r->runs }} made
                                    </div>
                                </div>
                                <div class="flex gap-2">
                                    <form method="POST" action="{{ route('recurring-invoices.toggle', $r) }}">@csrf
                                        <button class="inline-flex items-center min-h-[40px] px-3 rounded-md ring-1 ring-gray-300 text-sm font-semibold text-gray-800 hover:bg-gray-50">{{ $r->active ? 'Pause' : 'Resume' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('recurring-invoices.destroy', $r) }}">@csrf @method('DELETE')
                                        <button class="inline-flex items-center min-h-[40px] px-3 rounded-md ring-1 ring-danger-300 text-sm font-semibold text-danger-700 hover:bg-danger-50">Stop</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
