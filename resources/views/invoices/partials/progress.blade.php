{{-- Where the bill has reached: made, issued, due, paid. All from dates already on the invoice. --}}
@php
    $settled = $isIssued && ! $hasBalance;
    $late = $invoice->isOverdue();
    $lastPaid = $payments->sortByDesc('created_at')->first();
    $dueOn = $invoice->effectiveDueDate();
    $received = (float) $invoice->paid_amount;
    // [label, date, note, state]: done, now, late or next
    $steps = [
        ['Made', $invoice->created_at, $invoice->created_at?->format('h:i A'), 'done'],
        ['Issued', $invoice->finalized_at, $isDraft ? 'Next step' : $invoice->finalized_at?->format('h:i A'), $isDraft ? 'now' : 'done'],
        ['Due', $dueOn, $late ? $invoice->dueLabel() : null, $isDraft ? 'next' : ($settled ? 'done' : ($late ? 'late' : 'now'))],
        $invoice->isCreditedInFull()
            ? ['Credited', null, 'By credit note', 'done']
            : ['Paid', $settled ? $lastPaid?->received_at : null, $settled ? 'In full' : ($received > 0 ? '₹' . rupees($received) . ' so far' : 'Not yet'), $settled ? 'done' : 'next'],
    ];
    $dot = ['done' => 'bg-money-600 text-white', 'now' => 'bg-white text-brand-700 ring-2 ring-inset ring-brand-600', 'late' => 'bg-danger-600 text-white', 'next' => 'bg-gray-100 text-gray-400'];
@endphp
<ol class="{{ $card }} grid grid-cols-4 px-2 py-4 sm:px-4" aria-label="Progress of this {{ $invoice->docWord() }}">
    @foreach ($steps as $i => [$label, $when, $note, $state])
        <li class="relative min-w-0 px-1 text-center" @if ($state === 'now' || $state === 'late') aria-current="step" @endif>
            @if ($i > 0)
                <span class="absolute right-1/2 top-3.5 -z-0 h-0.5 w-full {{ in_array($state, ['done', 'late'], true) ? 'bg-money-600' : 'bg-gray-200' }}" aria-hidden="true"></span>
            @endif
            <span class="relative z-10 mx-auto flex h-7 w-7 items-center justify-center rounded-full ring-4 ring-white" aria-hidden="true">
                <span class="flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold {{ $dot[$state] }}">
                    @if ($state === 'done')<svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>@elseif ($state === 'late')!@else{{ $i + 1 }}@endif
                </span>
            </span>
            <p class="mt-2 text-sm font-semibold {{ $state === 'late' ? 'text-danger-700' : ($state === 'next' ? 'text-gray-500' : 'text-gray-900') }}">{{ $label }}</p>
            @if ($when)<p class="text-xs text-gray-600 tabular-nums">{{ $when->format('d M') }}<span class="max-sm:hidden"> {{ $when->format('Y') }}</span></p>@endif
            @if ($note)<p class="text-xs {{ $state === 'late' ? 'font-medium text-danger-700' : 'text-gray-500' }}">{{ $note }}</p>@endif
        </li>
    @endforeach
</ol>
