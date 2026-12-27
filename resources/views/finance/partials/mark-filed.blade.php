{{-- Filed status of one return, and the small form that records it.
     Params: $type (GstReturnFiling::TYPES key), $month (Y-m of the period's
     first month, or of the FY's April for an annual return), $frequency
     (monthly|quarterly|null), $filing (GstReturnFiling|null), $minDate. --}}
@php
    $uid = 'mf-' . $type . '-' . $month;
@endphp
@if ($filing)
    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <div class="inline-flex items-center gap-1.5 text-money-800">
            <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            <span><span class="font-semibold">Filed on {{ $filing->filed_on->format('d M Y') }}</span>@if ($filing->arn)<span class="text-gray-600"> · ARN <span class="font-mono">{{ $filing->arn }}</span></span>@endif</span>
        </div>
        <form method="POST" action="{{ route('finance.returns.unfiled', $filing) }}"
              onsubmit="return confirm('Mark {{ $filing->label() }} as not filed? Only the record here changes, nothing on the GST portal.')">
            @csrf
            <button type="submit" class="text-xs font-semibold text-gray-500 hover:text-gray-800 hover:underline">Undo</button>
        </form>
    </div>
@else
    <div x-data="{ open: {{ old('return_type') === $type && old('month') === $month ? 'true' : 'false' }} }">
        <button type="button" x-show="!open" @click="open = true; $nextTick(() => $refs.date.focus())"
                class="inline-flex items-center gap-1.5 min-h-[40px] sm:min-h-0 text-sm font-semibold text-brand-700 hover:underline">
            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            Mark as filed
        </button>
        <form x-show="open" x-cloak method="POST" action="{{ route('finance.returns.filed') }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <input type="hidden" name="return_type" value="{{ $type }}">
            <input type="hidden" name="month" value="{{ $month }}">
            @if ($frequency)<input type="hidden" name="frequency" value="{{ $frequency }}">@endif
            <div>
                <label for="{{ $uid }}-date" class="block text-xs font-medium text-gray-600">Filed on</label>
                <input id="{{ $uid }}-date" x-ref="date" type="date" name="filed_on" required
                       value="{{ old('return_type') === $type ? old('filed_on') : now()->toDateString() }}"
                       min="{{ $minDate }}" max="{{ now()->toDateString() }}"
                       class="mt-0.5 h-9 w-40 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600">
            </div>
            <div>
                <label for="{{ $uid }}-arn" class="block text-xs font-medium text-gray-600">ARN <span class="font-normal text-gray-500">(optional)</span></label>
                <input id="{{ $uid }}-arn" type="text" name="arn" maxlength="20" autocomplete="off" spellcheck="false"
                       value="{{ old('return_type') === $type ? old('arn') : '' }}" placeholder="AA2711260012345"
                       class="mt-0.5 h-9 w-48 border-gray-300 rounded-md shadow-sm text-sm font-mono uppercase focus:border-brand-600 focus:ring-brand-600">
            </div>
            <button type="submit" class="h-9 px-3 rounded-md bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold">Save</button>
            <button type="button" @click="open = false" class="h-9 px-2 text-sm font-semibold text-gray-600 hover:text-gray-900">Cancel</button>
        </form>
    </div>
@endif
