{{--
    Receivables: advances received and not yet set against an invoice. They
    are money already with you, so they reduce what each customer owes.
--}}
@php
    $openAdv = app(\App\Services\CustomerAdvances::class)->openByCustomer($company)->sortByDesc('remaining')->values();
@endphp
@if ($openAdv->isNotEmpty())
    <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="open-advances">
        <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200 flex items-baseline justify-between gap-2">
            <h2 id="open-advances" class="font-display text-base font-bold text-gray-900">Advances not yet adjusted</h2>
            <span class="text-sm text-gray-600">₹{{ inr($openAdv->sum('remaining')) }} in your favour</span>
        </div>
        <table class="min-w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                @foreach ($openAdv as $row)
                    <tr>
                        <td class="px-4 py-2.5">
                            @if ($row['customer'])
                                <a href="{{ route('customers.ledger', $row['customer']) }}" class="text-brand-700 hover:underline">{{ $row['customer']->name }}</a>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-gray-500">{{ $row['count'] }} {{ \Illuminate\Support\Str::plural('voucher', $row['count']) }}</td>
                        <td class="px-4 py-2.5 text-right font-mono tabular-nums">₹{{ inr($row['remaining']) }} Cr</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="px-4 sm:px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-500">Set them against the customer's invoices from the invoice page. The amounts above the table are before these advances.</p>
    </section>
@endif
