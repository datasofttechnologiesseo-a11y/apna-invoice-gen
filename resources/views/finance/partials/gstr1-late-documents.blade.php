{{--
    GSTR-1 page: documents issued after their month's GSTR-1 was marked filed
    (see App\Services\Gstr1LateDocuments). $late = ['carried_in' => [...],
    'held_back' => [...]], each row: kind, number, date, reported_in.
--}}
@php
    $carried = collect($late['carried_in'] ?? []);
    $held = collect($late['held_back'] ?? []);
    $docName = fn ($r) => (['credit_note' => 'Credit note ', 'debit_note' => 'Debit note '][$r['kind']] ?? 'Invoice ') . $r['number'] . ' of ' . $r['date']->format('d M Y');
@endphp
@if ($carried->isNotEmpty())
    <div class="p-4 rounded-xl bg-accent-50 border border-accent-200 text-sm text-accent-900" role="note">
        <div class="font-semibold">{{ $carried->count() }} {{ \Illuminate\Support\Str::plural('document', $carried->count()) }} issued after an earlier GSTR-1 was filed</div>
        <p class="mt-1">They are in this return with their own date, as the portal takes them. The filed return is left as it was.</p>
        <ul class="mt-2 list-disc pl-5 space-y-0.5">
            @foreach ($carried->take(10) as $r)
                <li>{{ $docName($r) }}</li>
            @endforeach
            @if ($carried->count() > 10)
                <li>and {{ $carried->count() - 10 }} more</li>
            @endif
        </ul>
    </div>
@endif
@if ($held->isNotEmpty())
    <div class="p-4 rounded-xl bg-white ring-1 ring-gray-200 text-sm text-gray-700" role="note">
        <div class="font-semibold text-gray-900">{{ $held->count() }} {{ \Illuminate\Support\Str::plural('document', $held->count()) }} dated in this period are reported later</div>
        <p class="mt-1">They were issued after this period's GSTR-1 was marked filed, so they go in the next open return and are left out here.</p>
        <ul class="mt-2 list-disc pl-5 space-y-0.5">
            @foreach ($held->take(10) as $r)
                <li>{{ $docName($r) }}: in the return for {{ $r['reported_in'] }}</li>
            @endforeach
            @if ($held->count() > 10)
                <li>and {{ $held->count() - 10 }} more</li>
            @endif
        </ul>
    </div>
@endif
