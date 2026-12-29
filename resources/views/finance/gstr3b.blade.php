<x-app-layout title="GSTR-3B summary">
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'GST returns', 'href' => route('finance.returns')],
            ['label' => 'GSTR-3B summary'],
        ]" />
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">GSTR-3B summary</h1>
                <p class="text-sm text-gray-500 mt-1">{{ $periodLabel }} · {{ $company->name }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 print:hidden">
                @include('finance.partials.portal-button', ['href' => \App\Support\GstPortal::RETURNS_DASHBOARD, 'label' => 'File on GST portal'])
                <x-export-toolbar
                    :pdf="route('finance.gstr3b.export.pdf', $period->query())"
                    :csv="route('finance.gstr3b.export.csv', $period->query())"
                    print="window" />
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Finance section tabs --}}
            <div class="print:hidden">
                @include('finance.partials.tabs')
            </div>

            {{-- Period selector --}}
            @include('finance.partials.return-period', ['period' => $period, 'due' => $dueDate, 'return' => 'GSTR-3B'])

            {{-- ─── Cash to pay: the figure the return is filed for ─── --}}
            @php
                // Figures to enter on the portal: rupees and paise, as the portal takes them.
                $amt = fn ($v) => \App\Support\IndianNumber::format((float) $v, 2);
                $cashTotal = (float) $netCash['total'];
                $carriedTotal = (float) ($itc_carried['total'] ?? 0);
                $split = fn (array $v) => 'IGST ₹' . $amt($v['igst']) . ' · CGST ₹' . $amt($v['cgst']) . ' · SGST ₹' . $amt($v['sgst']);
                $docLine = collect([
                    [$invoiceCount, 'invoice'],
                    [$expenseCount, 'expense'],
                    [$cashMemoCount, 'cash memo'],
                ])->map(fn ($d) => $d[0] . ' ' . \Illuminate\Support\Str::plural($d[1], $d[0]))->join(', ', ' and ');
            @endphp
            <section class="bg-white rounded-xl ring-1 {{ $cashTotal > 0 ? 'ring-brand-200' : 'ring-money-200' }} overflow-hidden" aria-labelledby="g3b-cash">
                <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                    <div class="min-w-0">
                        @if ($cashTotal > 0)
                            <h2 id="g3b-cash" class="text-sm font-semibold text-gray-600">Cash to pay</h2>
                            <div class="mt-0.5 font-display text-3xl sm:text-4xl font-extrabold text-gray-900 tabular-nums">₹{{ $amt($cashTotal) }}</div>
                            <div class="mt-1 text-sm text-gray-600 tabular-nums">{{ $split($netCash) }}</div>
                        @else
                            <h2 id="g3b-cash" class="font-display text-xl sm:text-2xl font-extrabold text-money-800">Nothing to pay in cash</h2>
                            @if ($carriedTotal > 0)
                                <div class="mt-1 text-sm text-gray-700 tabular-nums">ITC carried forward to next period <strong class="text-gray-900">₹{{ $amt($carriedTotal) }}</strong></div>
                                <div class="text-sm text-gray-600 tabular-nums">{{ $split($itc_carried) }}</div>
                            @else
                                <div class="mt-1 text-sm text-gray-600">Credit covers the tax for this period.</div>
                            @endif
                        @endif
                    </div>
                    <div class="text-sm sm:text-right shrink-0">
                        <div class="text-gray-600">Due by <strong class="text-gray-900">{{ $dueDate->format('d M Y') }}</strong></div>
                        <a href="#section-61" class="inline-flex items-center min-h-[40px] sm:min-h-0 font-semibold text-brand-700 hover:underline print:hidden">See how it is worked out (Table 6.1)</a>
                    </div>
                </div>
                <div class="px-4 sm:px-5 py-2.5 bg-gray-50 border-t border-gray-100 text-xs text-gray-600 flex flex-col sm:flex-row sm:flex-wrap sm:justify-between gap-x-4 gap-y-1">
                    <span>From {{ $docLine }} in the period.</span>
                    <span>Ties to GSTR-1: outward supplies come from the same figures.
                        <a href="{{ route('finance.gstr1', $period->query()) }}" class="font-semibold text-brand-700 hover:underline print:hidden">Open GSTR-1 for {{ $periodLabel }}</a></span>
                </div>
            </section>

            {{-- Notice - what this is, and what it isn't --}}
            <div class="p-4 rounded-xl bg-brand-50 border border-brand-200 text-sm text-brand-900 leading-relaxed">
                <div class="flex items-start gap-3">
                    <svg class="w-5 h-5 shrink-0 text-brand-700 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        Computed from your invoices, expenses and cash memos for the period, in the GSTR-3B layout.
                        Nothing is filed with GSTN. Verify against GSTR-1 and your ITC ledger before filing on the portal.
                    </div>
                </div>
            </div>

            {{-- ═══ Section 3.1 - Outward + RCM supplies ═══ --}}
            @php
                // [label, note, taxable, igst, cgst, sgst, cess]; null = not applicable (shown as –).
                $rows31 = [
                    ['(a)', 'Outward taxable supplies', 'other than zero rated, nil rated and exempted', $outward['taxable'], $outward['igst'], $outward['cgst'], $outward['sgst'], $outward_cess ?? 0],
                    ['(b)', 'Outward taxable supplies', 'zero rated: exports, SEZ', $outward_zero['taxable'], $outward_zero['igst'], 0, 0, $outward_zero_cess ?? 0],
                    ['(c)', 'Other outward supplies', 'nil rated, exempted', $outward_nil, null, null, null, null],
                    ['(d)', 'Inward supplies', 'liable to reverse charge', $rcm_inward['taxable'], $rcm_inward['igst'], $rcm_inward['cgst'], $rcm_inward['sgst'], 0],
                    ['(e)', 'Non-GST outward supplies', null, $outward_non_gst ?? 0, null, null, null, null],
                ];
                $heads31 = ['Taxable value', 'IGST', 'CGST', 'SGST', 'Cess'];
                $show = fn ($v) => $v === null ? '–' : $amt($v);
            @endphp
            <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="g3b-31">
                <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                    <div class="text-xs font-semibold text-brand-700">Table 3.1</div>
                    <h2 id="g3b-31" class="font-display text-base sm:text-lg font-bold text-gray-900">Details of outward supplies and inward supplies liable to reverse charge</h2>
                </div>
                <div class="hidden sm:block overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Nature of supplies</th>
                                @foreach ($heads31 as $h)
                                    <th class="px-4 py-3 text-right whitespace-nowrap">{{ $h }} (₹)</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($rows31 as [$code, $label, $note, $taxable, $igst, $cgst, $sgst, $cess])
                                <tr>
                                    <td class="px-4 py-3"><strong>{{ $code }}</strong> {{ $label }} @if ($note)<span class="text-xs text-gray-500">({{ $note }})</span>@endif</td>
                                    @foreach ([$taxable, $igst, $cgst, $sgst, $cess] as $i => $v)
                                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap {{ $v === null || (float) $v == 0.0 ? 'text-gray-500' : ($i === 0 ? 'font-semibold text-gray-900' : 'text-gray-900') }}">{{ $show($v) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{-- Phones: one block per row, every amount visible without scrolling. --}}
                <ul class="sm:hidden divide-y divide-gray-100">
                    @foreach ($rows31 as [$code, $label, $note, $taxable, $igst, $cgst, $sgst, $cess])
                        <li class="px-4 py-3">
                            <div class="text-sm"><strong>{{ $code }}</strong> {{ $label }}</div>
                            @if ($note)<div class="text-xs text-gray-500">{{ ucfirst($note) }}</div>@endif
                            <dl class="mt-2 grid grid-cols-1 min-[340px]:grid-cols-2 gap-x-4 gap-y-1 text-sm">
                                @foreach (array_slice([$taxable, $igst, $cgst, $sgst, $cess], 0, (float) $cess != 0.0 ? 5 : 4) as $i => $v)
                                    <div class="flex items-baseline justify-between gap-2">
                                        <dt class="text-xs text-gray-500">{{ $heads31[$i] }}</dt>
                                        <dd class="tabular-nums {{ $v === null || (float) $v == 0.0 ? 'text-gray-500' : 'font-medium text-gray-900' }}">{{ $show($v) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </li>
                    @endforeach
                </ul>
                <div class="px-4 sm:px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-500">
                    Matches GSTR-1: issued invoices less credit notes dated in the period, excluding drafts and cancelled invoices. Lines at 0% are in (c) as nil rated or exempt, or in (e) when marked non-GST; exports and SEZ supplies are in (b).
                    Sales where your <strong>customer</strong> pays tax under reverse charge are not part of 3.1 and go in GSTR-1 only.
                    Cess is the compensation cess charged on invoice lines.
                    @if ((float) ($cess_cash ?? 0) > 0)
                        Cess of ₹{{ inr($cess_cash) }} is paid in cash: the books record no cess credit on purchases.
                    @endif
                </div>
            </section>

            {{-- ═══ Section 4 - Eligible ITC ═══ --}}
            <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="g3b-4">
                <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                    <div class="text-xs font-semibold text-brand-700">Table 4</div>
                    <h2 id="g3b-4" class="font-display text-base sm:text-lg font-bold text-gray-900">Eligible ITC</h2>
                </div>
                <div class="overflow-x-auto">
                    {{-- Phones: tighter cells and no Cess column (always zero), so
                         the three tax heads fit without scrolling. Frame only:
                         the rows below are unchanged. --}}
                    <table class="w-full text-sm [&_th]:px-2.5 [&_td]:px-2.5 sm:[&_th]:px-5 sm:[&_td]:px-5 [&_th:last-child]:hidden [&_td:last-child]:hidden sm:[&_th:last-child]:table-cell sm:[&_td:last-child]:table-cell [&_td]:align-top">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-5 py-3 text-left font-semibold">Details</th>
                                <th class="px-5 py-3 text-right font-semibold">IGST (₹)</th>
                                <th class="px-5 py-3 text-right font-semibold">CGST (₹)</th>
                                <th class="px-5 py-3 text-right font-semibold">SGST (₹)</th>
                                <th class="px-5 py-3 text-right font-semibold">Cess (₹)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            {{-- (A)(1), (A)(2) and (A)(4): shown when the period has them. --}}
                            @php
                                $impGoods = $itc_import_goods ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0];
                                $impServices = $itc_import_services ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0];
                                $isdCredit = $itc_isd ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0];
                                $supNotes = $itc_supplier_notes ?? null;
                                $notesReversed = $itc_reversed_notes ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0, 'total' => 0];
                            @endphp
                            @if ((float) ($impGoods['igst'] ?? 0) + (float) ($impGoods['cgst'] ?? 0) + (float) ($impGoods['sgst'] ?? 0) != 0)
                                <tr>
                                    <td class="px-5 py-3"><strong>(A)(1)</strong> Import of goods <span class="text-xs text-gray-500">(IGST paid at customs, from bills of entry)</span></td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($impGoods['igst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($impGoods['cgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($impGoods['sgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">0</td>
                                </tr>
                            @endif
                            @if ((float) ($impServices['igst'] ?? 0) + (float) ($impServices['cgst'] ?? 0) + (float) ($impServices['sgst'] ?? 0) != 0)
                                <tr>
                                    <td class="px-5 py-3"><strong>(A)(2)</strong> Import of services <span class="text-xs text-gray-500">(IGST you paid under reverse charge)</span></td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($impServices['igst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($impServices['cgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($impServices['sgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">0</td>
                                </tr>
                            @endif
                            <tr>
                                <td class="px-5 py-3"><strong>(A)(3)</strong> Inward supplies liable to reverse charge <span class="text-xs text-gray-500">(tax you paid on reverse-charge purchase invoices)</span></td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_rcm['igst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_rcm['cgst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_rcm['sgst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">0</td>
                            </tr>
                            @if ((float) ($isdCredit['igst'] ?? 0) + (float) ($isdCredit['cgst'] ?? 0) + (float) ($isdCredit['sgst'] ?? 0) != 0)
                                <tr>
                                    <td class="px-5 py-3"><strong>(A)(4)</strong> Inward supplies from ISD <span class="text-xs text-gray-500">(ISD invoices)</span></td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($isdCredit['igst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($isdCredit['cgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($isdCredit['sgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">0</td>
                                </tr>
                            @endif
                            @php
                                $reversed = $itc_reversed ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0, 'total' => 0];
                                $reclaimedTotal = (float) ($itc_reclaimed['total'] ?? 0);
                                $barred = $itc_time_barred ?? ['total' => 0, 'count' => 0];
                                // Net credit below nil in a head is shown with a minus sign.
                                $signed = fn ($v) => (float) $v < 0 ? '−' . $amt(-(float) $v) : $amt($v);
                            @endphp
                            <tr class="bg-money-50/30">
                                <td class="px-5 py-3"><strong>(A)(5)</strong> All other ITC <span class="text-xs text-gray-500">(purchase invoices, expenses and cash memos)</span>
                                    @if ($reclaimedTotal > 0)
                                        <span class="block text-xs text-gray-500">Includes ₹{{ inr($reclaimedTotal) }} re-claimed under Rule 37 on bills paid after 180 days</span>
                                    @endif
                                    @if ($supNotes && ((float) $supNotes['credit']['total'] > 0 || (float) $supNotes['debit']['total'] > 0))
                                        <span class="block text-xs text-gray-500">Net of suppliers' credit notes ₹{{ inr($supNotes['credit']['total']) }}@if ((float) $supNotes['debit']['total'] > 0), plus debit notes ₹{{ inr($supNotes['debit']['total']) }}@endif</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_other['igst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_other['cgst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_other['sgst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">0</td>
                            </tr>
                            @if ((float) ($itc_reversed_rule42['total'] ?? 0) > 0)
                                <tr>
                                    <td class="px-5 py-3"><strong>(B)(1)</strong> ITC reversed <span class="text-xs text-gray-500">({{ ($rule43['accepted'] ?? null) ? 'Rules 42 and 43' : 'Rule 42' }}: credit for exempt sales, accepted below)</span></td>
                                    @foreach (['igst', 'cgst', 'sgst'] as $head)
                                        <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_reversed_rule42[$head]) }}</td>
                                    @endforeach
                                    <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">-</td>
                                </tr>
                            @endif
                            <tr>
                                <td class="px-5 py-3"><strong>(B)(2)</strong> ITC reversed <span class="text-xs text-gray-500">(Rule 37: supplier not paid within 180 days of the invoice)</span></td>
                                @foreach (['igst', 'cgst', 'sgst'] as $head)
                                    <td class="px-5 py-3 text-right font-mono tabular-nums {{ (float) $reversed[$head] > 0 ? '' : 'text-gray-500' }}">{{ $amt($reversed[$head]) }}</td>
                                @endforeach
                                <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">-</td>
                            </tr>
                            @if ((float) $notesReversed['total'] > 0)
                                <tr>
                                    <td class="px-5 py-3"><strong>(B)(2)</strong> ITC reversed <span class="text-xs text-gray-500">(suppliers' credit notes larger than this month's other credit; add to the row above on the portal)</span></td>
                                    @foreach (['igst', 'cgst', 'sgst'] as $head)
                                        <td class="px-5 py-3 text-right font-mono tabular-nums {{ (float) $notesReversed[$head] > 0 ? '' : 'text-gray-500' }}">{{ $amt($notesReversed[$head]) }}</td>
                                    @endforeach
                                    <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">-</td>
                                </tr>
                            @endif
                            <tr class="bg-money-100/50 border-t-2 border-money-300">
                                <td class="px-5 py-3 font-bold">(C) Net ITC available <span class="text-xs font-normal text-gray-500">(A − B)</span></td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums font-bold">{{ $signed($itc['igst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums font-bold">{{ $signed($itc['cgst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums font-bold">{{ $signed($itc['sgst']) }}</td>
                                <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">0</td>
                            </tr>
                            @if ($reclaimedTotal > 0)
                                <tr class="text-gray-600">
                                    <td class="px-5 py-3"><strong>(D)(1)</strong> ITC reclaimed that was reversed earlier <span class="text-xs text-gray-500">(Rule 37; already in (A)(5), shown here as the form asks)</span></td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_reclaimed['igst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_reclaimed['cgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($itc_reclaimed['sgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">-</td>
                                </tr>
                            @endif
                            @if ($supNotes && (float) $supNotes['time_barred']['total'] > 0)
                                <tr class="text-gray-600">
                                    <td class="px-5 py-3"><strong>(D)(2)</strong> Ineligible ITC, Section 16(4) <span class="text-xs text-gray-500">(suppliers' debit notes booked after the time limit for credit; not in (A))</span></td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($supNotes['time_barred']['igst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($supNotes['time_barred']['cgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($supNotes['time_barred']['sgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">-</td>
                                </tr>
                            @endif
                            @if ((float) $barred['total'] > 0)
                                <tr class="text-gray-600">
                                    <td class="px-5 py-3"><strong>(D)(2)</strong> Ineligible ITC, Section 16(4) <span class="text-xs text-gray-500">({{ $barred['count'] }} {{ \Illuminate\Support\Str::plural('purchase invoice', $barred['count']) }} booked after the time limit for credit; not in (A))</span></td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($barred['igst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($barred['cgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $amt($barred['sgst']) }}</td>
                                    <td class="px-5 py-3 text-right font-mono tabular-nums text-gray-500">-</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
                @if ((float) $reversed['total'] > 0)
                    <div class="px-5 py-3 border-t border-gray-200 text-sm text-gray-700">
                        ₹{{ inr($reversed['total']) }} of credit is reversed on {{ $itc_rule37_bills ?? 0 }} {{ \Illuminate\Support\Str::plural('purchase invoice', $itc_rule37_bills ?? 0) }} not paid within 180 days.
                        It is claimed again in the month you pay the supplier. If you have already paid, record the payment on the purchase invoice and this figure updates.
                        @if ($itc['igst'] < 0 || $itc['cgst'] < 0 || $itc['sgst'] < 0)
                            Where it is more than this month's credit, the rest is added to the tax payable below.
                        @endif
                    </div>
                @endif
                @if (($itc_no_gstin ?? 0) > 0)
                    <div class="px-5 py-3 bg-accent-50 border-t border-accent-200 text-sm text-accent-900" role="alert">
                        <strong>Check ₹{{ $amt($itc_no_gstin) }} of this credit.</strong>
                        The supplier has no GSTIN on these purchase invoices or cash memos, so the credit cannot appear in GSTR-2B or be claimed.
                        Add the supplier's GSTIN, or untick "ITC eligible" on those entries.
                        IGST paid on imported goods is the exception: claim it in 4(A)(1) on the portal against the bill of entry.
                    </div>
                @endif
                {{-- s.16(2)(aa): credit on a supplier's invoice can be claimed only once it
                     appears in GSTR-2B. The figures above are from the books; this says
                     how much of that 2B confirms, so the books figure is not copied
                     into the return as it is. --}}
                @php $g2b = $itc_2b ?? null; @endphp
                @if ($g2b)
                    <div class="px-4 sm:px-5 py-4 border-t border-gray-200" aria-labelledby="g3b-2b">
                        <h3 id="g3b-2b" class="text-sm font-semibold text-gray-900">Checked against GSTR-2B</h3>
                        <p class="mt-0.5 text-xs text-gray-600">
                            From the GSTR-2B uploaded for {{ collect($g2b['uploaded'])->map(fn ($m) => \Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->format('M Y'))->join(', ', ' and ') }}.
                            @if ($g2b['not_uploaded'])
                                Not uploaded yet for {{ collect($g2b['not_uploaded'])->map(fn ($m) => \Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->format('M Y'))->join(', ', ' and ') }}.
                            @endif
                        </p>
                        <dl class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-sm">
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-gray-700">Supplier invoices found in 2B</dt>
                                <dd class="font-mono tabular-nums text-money-800 font-semibold">₹{{ inr($g2b['in_2b']['total']) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-gray-700">Reverse charge you paid <span class="text-xs text-gray-500">(not in 2B, claimable)</span></dt>
                                <dd class="font-mono tabular-nums">₹{{ inr($g2b['rcm']['total']) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-gray-700">In your books, not in 2B yet <span class="text-xs text-gray-500">(hold until the supplier files)</span></dt>
                                <dd class="font-mono tabular-nums {{ $g2b['not_in_2b']['total'] > 0 ? 'text-accent-800 font-semibold' : '' }}">₹{{ inr($g2b['not_in_2b']['total']) }}</dd>
                            </div>
                            @if (($g2b['not_available']['total'] ?? 0) > 0)
                                <div class="flex items-baseline justify-between gap-3">
                                    <dt class="text-gray-700">In 2B, ITC not available <span class="text-xs text-gray-500">(2B says this credit cannot be claimed)</span></dt>
                                    <dd class="font-mono tabular-nums text-danger-700 font-semibold">₹{{ inr($g2b['not_available']['total']) }}</dd>
                                </div>
                            @endif
                            @if (($g2b['held_earlier']['total'] ?? 0) > 0)
                                <div class="flex items-baseline justify-between gap-3">
                                    <dt class="text-gray-700">Held in an earlier return, now in 2B <span class="text-xs text-gray-500">(included above, claim it in this return)</span></dt>
                                    <dd class="font-mono tabular-nums">₹{{ inr($g2b['held_earlier']['total']) }}</dd>
                                </div>
                            @endif
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-gray-700">Expenses and cash memos <span class="text-xs text-gray-500">(check on the GST portal)</span></dt>
                                <dd class="font-mono tabular-nums">₹{{ inr($g2b['unchecked']['total']) }}</dd>
                            </div>
                        </dl>
                        <div class="mt-3 rounded-lg ring-1 ring-money-200 bg-money-50 px-4 py-3 text-sm text-gray-800">
                            <strong>Credit confirmed for this return: ₹{{ inr($g2b['confirmed']['total']) }}</strong>
                            <span class="text-gray-600">(IGST ₹{{ inr($g2b['confirmed']['igst']) }} · CGST ₹{{ inr($g2b['confirmed']['cgst']) }} · SGST ₹{{ inr($g2b['confirmed']['sgst']) }})</span>.
                            Claiming only this, tax payable in cash would be <strong>₹{{ inr($g2b['cash_if_2b_only']['total']) }}</strong>@if (($itc_carry_in['total'] ?? 0) > 0)<span>, before the ₹{{ inr($itc_carry_in['total']) }} of credit brought forward</span>@endif.
                            @if ($g2b['unchecked']['total'] > 0)
                                Add the credit on expenses and cash memos only for the bills you can see in 2B on the portal.
                            @endif
                        </div>
                        @if ($g2b['missing']['count'] > 0)
                            <p class="mt-2 text-xs text-gray-600">
                                {{ $g2b['missing']['count'] }} {{ \Illuminate\Support\Str::plural('document', $g2b['missing']['count']) }} in 2B
                                (₹{{ inr($g2b['missing']['tax']) }} of tax) {{ $g2b['missing']['count'] === 1 ? 'is' : 'are' }} not in your books.
                                <a href="{{ route('finance.gstr2b', ['month' => $g2b['uploaded'][0]]) }}" class="font-semibold text-brand-700 hover:underline">Review in GSTR-2B match</a>
                            </p>
                        @endif
                    </div>
                @else
                    <div class="px-4 sm:px-5 py-3 border-t border-gray-200 text-sm text-gray-700">
                        Credit can be claimed only once it appears in GSTR-2B (Section 16(2)(aa)).
                        <a href="{{ route('finance.gstr2b', ['month' => $periodStart->format('Y-m')]) }}" class="font-semibold text-brand-700 hover:underline">Upload GSTR-2B for {{ $periodStart->format('M Y') }}</a>
                        to see how much of this credit it confirms.
                    </div>
                @endif
                @include('finance.partials.rule42-panel')
                @include('finance.partials.rule43-panel')
                @if (! ($rule42['applies'] ?? false) && ! ($rule42['accepted'] ?? null) && (float) $outward_nil > 0 && (float) ($itc['igst'] + $itc['cgst'] + $itc['sgst']) > 0)
                    <div class="px-4 sm:px-5 py-3 bg-accent-50 border-t border-accent-200 text-sm text-accent-900" role="alert">
                        <strong>You made exempt or nil-rated sales this period.</strong>
                        Credit on purchases used for both taxable and exempt sales is reversed in part under Rules 42 and 43, in 4(B)(1).
                        Work out that share with your CA; it is not deducted here.
                    </div>
                @endif
                <div class="px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-500">
                    Includes cash memos with a seller GSTIN and expenses with GST input. Claim only ITC that matches GSTR-2B.
                    On the portal, 4(A) fills from GSTR-2B with blocked credit included; report blocked credit (Section 17(5)) in 4(B)(1).
                    <span class="block mt-1">Excludes entries marked <strong>not eligible for ITC</strong>, such as blocked credit under Section 17(5) (motor vehicles, staff food and catering, personal use). Mark these on the expense or cash memo.</span>
                </div>
            </section>

            {{-- ═══ Section 5 - Exempt, nil and non-GST inward supplies ═══ --}}
            @php $ex = $inward_exempt ?? ['inter' => 0, 'intra' => 0]; @endphp
            <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="g3b-5">
                <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                    <div class="text-xs font-semibold text-brand-700">Table 5</div>
                    <h2 id="g3b-5" class="font-display text-base sm:text-lg font-bold text-gray-900">Values of exempt, nil-rated and non-GST inward supplies</h2>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                        <tr>
                            <th class="px-4 sm:px-5 py-3 text-left">Nature of supplies</th>
                            <th class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">Inter-State (₹)</th>
                            <th class="px-4 sm:px-5 py-3 text-right whitespace-nowrap">Intra-State (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="px-4 sm:px-5 py-3">From a supplier under composition scheme, exempt and nil rated supply</td>
                            <td class="px-4 sm:px-5 py-3 text-right font-mono tabular-nums {{ (float) $ex['inter'] > 0 ? '' : 'text-gray-500' }}">{{ $amt($ex['inter']) }}</td>
                            <td class="px-4 sm:px-5 py-3 text-right font-mono tabular-nums {{ (float) $ex['intra'] > 0 ? '' : 'text-gray-500' }}">{{ $amt($ex['intra']) }}</td>
                        </tr>
                    </tbody>
                </table>
                <div class="px-4 sm:px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-500">
                    Purchase invoices that carry no GST and are not under reverse charge. Non-GST supplies (such as petrol) go on the second row on the portal.
                </div>
            </section>

            {{-- ═══ Section 6.1 - Payment of tax ═══ --}}
            @php
                // Which credit paid which tax. Shown only while it adds up to
                // the "paid through ITC" row above it.
                // The builder's own set-off first: it includes net credit below
                // nil (Rule 37 reversals), which a set-off on 4(C) alone misses.
                $matrix = $set_off_matrix ?? $setOffMatrix ?? null;
                $matrixOk = is_array($matrix) && collect(['igst', 'cgst', 'sgst'])->every(fn ($h) =>
                    abs(($matrix['igst'][$h] ?? 0) + ($matrix['cgst'][$h] ?? 0) + ($matrix['sgst'][$h] ?? 0) - (float) $itc_used[$h]) < 0.01);
                $paise = fn ($v) => \App\Support\IndianNumber::format((float) $v, 2);
                $cellNum = 'px-1 sm:px-5 py-3 text-right tabular-nums whitespace-nowrap max-sm:text-xs';
                $cellLabel = 'pl-2.5 pr-1 sm:px-5 py-3';
            @endphp
            <section id="section-61" class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden scroll-mt-20" aria-labelledby="g3b-61">
                <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                    <div class="text-xs font-semibold text-brand-700">Table 6.1</div>
                    <h2 id="g3b-61" class="font-display text-base sm:text-lg font-bold text-gray-900">Payment of tax</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="{{ $cellLabel }} text-left">Description</th>
                                <th class="{{ $cellNum }}">IGST (₹)</th>
                                <th class="{{ $cellNum }}">CGST (₹)</th>
                                <th class="{{ $cellNum }}">SGST (₹)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr>
                                <td class="{{ $cellLabel }} text-gray-700">Tax on outward supplies <span class="text-xs text-gray-500">(3.1(a) + (b))</span></td>
                                <td class="{{ $cellNum }}">{{ $amt($liability['igst']) }}</td>
                                <td class="{{ $cellNum }}">{{ $amt($liability['cgst']) }}</td>
                                <td class="{{ $cellNum }}">{{ $amt($liability['sgst']) }}</td>
                            </tr>
                            @if (array_sum($negative_carry_in ?? []) < 0)
                                <tr>
                                    <td class="{{ $cellLabel }} text-gray-700">Less: negative liability from earlier periods <span class="text-xs text-gray-500">(credit notes that exceeded that period's sales)</span></td>
                                    @foreach (['igst', 'cgst', 'sgst'] as $head)
                                        <td class="{{ $cellNum }} text-gray-900">{{ $negative_carry_in[$head] < 0 ? '−' . $amt(-$negative_carry_in[$head]) : $amt(0) }}</td>
                                    @endforeach
                                </tr>
                            @endif
                            @if ($itc['igst'] < 0 || $itc['cgst'] < 0 || $itc['sgst'] < 0)
                                <tr>
                                    <td class="{{ $cellLabel }} text-gray-700">Add: net ITC below nil <span class="text-xs text-gray-500">(4(C), credit reversed beyond this month's credit)</span></td>
                                    @foreach (['igst', 'cgst', 'sgst'] as $head)
                                        <td class="{{ $cellNum }}">+{{ $amt(max(0, -(float) $itc[$head])) }}</td>
                                    @endforeach
                                </tr>
                            @endif
                            @if (($itc_carry_in['total'] ?? 0) > 0)
                                <tr>
                                    <td class="{{ $cellLabel }} text-gray-700">ITC brought forward <span class="text-xs text-gray-500">(unused credit from earlier periods, used before cash)</span></td>
                                    @foreach (['igst', 'cgst', 'sgst'] as $head)
                                        <td class="{{ $cellNum }} text-gray-700">{{ $amt($itc_carry_in[$head]) }}</td>
                                    @endforeach
                                </tr>
                            @endif
                            <tr>
                                <td class="{{ $cellLabel }} text-gray-700">Less: paid through ITC <span class="text-xs text-gray-500">(Section 49(5): IGST credit first)</span></td>
                                <td class="{{ $cellNum }} text-gray-900">−{{ $amt($itc_used['igst']) }}</td>
                                <td class="{{ $cellNum }} text-gray-900">−{{ $amt($itc_used['cgst']) }}</td>
                                <td class="{{ $cellNum }} text-gray-900">−{{ $amt($itc_used['sgst']) }}</td>
                            </tr>
                            @if ($matrixOk && array_sum(array_map('array_sum', $matrix)) > 0)
                                @foreach (['igst' => 'IGST', 'cgst' => 'CGST', 'sgst' => 'SGST'] as $credit => $creditLabel)
                                    @continue(array_sum($matrix[$credit]) <= 0)
                                    <tr class="bg-gray-50/60 text-xs text-gray-600">
                                        <td class="{{ $cellLabel }} py-2 pl-5 sm:pl-10">from {{ $creditLabel }} credit</td>
                                        @foreach (['igst', 'cgst', 'sgst'] as $head)
                                            <td class="{{ $cellNum }} py-2 {{ $matrix[$credit][$head] > 0 ? '' : 'text-gray-500' }}">{{ $matrix[$credit][$head] > 0 ? '−' . $paise($matrix[$credit][$head]) : '–' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endif
                            <tr>
                                <td class="{{ $cellLabel }} text-gray-700">Add: reverse charge on inward supplies <span class="text-xs text-gray-500">(3.1(d), payable in cash only)</span></td>
                                <td class="{{ $cellNum }}">+{{ $amt($rcm_inward['igst']) }}</td>
                                <td class="{{ $cellNum }}">+{{ $amt($rcm_inward['cgst']) }}</td>
                                <td class="{{ $cellNum }}">+{{ $amt($rcm_inward['sgst']) }}</td>
                            </tr>
                            <tr class="bg-gray-50 border-t-2 border-gray-300">
                                <td class="{{ $cellLabel }} font-bold text-gray-900">Net cash payable</td>
                                <td class="{{ $cellNum }} font-bold text-gray-900">{{ $amt($netCash['igst']) }}</td>
                                <td class="{{ $cellNum }} font-bold text-gray-900">{{ $amt($netCash['cgst']) }}</td>
                                <td class="{{ $cellNum }} font-bold text-gray-900">{{ $amt($netCash['sgst']) }}</td>
                            </tr>
                            @if ($itc_carried['total'] > 0)
                                <tr>
                                    <td class="{{ $cellLabel }} text-gray-600">ITC carried forward <span class="text-xs text-gray-500">(unused credit, available next month)</span></td>
                                    <td class="{{ $cellNum }} text-gray-700">{{ $amt($itc_carried['igst']) }}</td>
                                    <td class="{{ $cellNum }} text-gray-700">{{ $amt($itc_carried['cgst']) }}</td>
                                    <td class="{{ $cellNum }} text-gray-700">{{ $amt($itc_carried['sgst']) }}</td>
                                </tr>
                            @endif
                            @if (array_sum($negative_carry_out ?? []) < 0)
                                <tr>
                                    <td class="{{ $cellLabel }} text-gray-600">Negative liability carried forward <span class="text-xs text-gray-500">(credit notes above this period's sales, comes off next period's tax)</span></td>
                                    @foreach (['igst', 'cgst', 'sgst'] as $head)
                                        <td class="{{ $cellNum }} text-gray-700">{{ $amt(-$negative_carry_out[$head]) }}</td>
                                    @endforeach
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
                @if ($matrixOk && array_sum(array_map('array_sum', $matrix)) > 0)
                    <div class="px-4 sm:px-5 py-2.5 border-t border-gray-100 text-xs text-gray-500">
                        The "from … credit" lines show which credit paid each tax, in rupees and paise. IGST credit is used first, on IGST and then on CGST and SGST; CGST and SGST credit go to their own head, then to IGST.
                    </div>
                @endif

                {{-- Total --}}
                <div class="px-4 sm:px-5 py-4 bg-gray-50 border-t border-gray-200 flex items-center justify-between flex-wrap gap-3">
                    <div>
                        <div class="text-sm font-semibold text-gray-900">Total cash to deposit</div>
                        <div class="text-xs text-gray-500 mt-0.5">IGST + CGST + SGST · pay by PMT-06 challan on the GST portal</div>
                    </div>
                    <div class="font-display text-2xl sm:text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ $amt($netCash['total']) }}</div>
                </div>
            </section>

            {{-- Filing reminder --}}
            <div class="p-4 rounded-xl bg-accent-50 border border-accent-200 text-sm text-accent-900 print:hidden">
                <div class="flex items-start gap-3">
                    <svg class="w-5 h-5 shrink-0 text-accent-700 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        <strong>Due date:</strong> GSTR-3B for {{ $periodLabel }} is due by <strong>{{ $dueDate->format('d M Y') }}</strong>{{ $period->quarterly ? ' (quarterly filers: 22nd or 24th after the quarter, by state; pay PMT-06 by the 25th in the first two months)' : ' (20th of the next month)' }}. Late fee ₹50 a day (₹25 CGST + ₹25 SGST; ₹20 a day for a nil return), capped by turnover under Notification 19/2021-CT (₹500 for a nil return, ₹2,000 up to ₹1.5 crore, ₹5,000 up to ₹5 crore, ₹10,000 above), plus 18% a year interest on tax paid late (Section 50).
                        @if ($period->quarterly)
                            Tax deposited by PMT-06 in the first two months is in your cash ledger and is used first.
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
