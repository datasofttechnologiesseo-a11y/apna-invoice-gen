<x-app-layout title="Annual return">
    @php
        $money = fn ($v) => \App\Support\IndianNumber::format((float) $v, 2);
        $fyLabel = 'FY ' . $fy . '-' . substr((string) ($fy + 1), -2);
        $returnLabel = $type === 'gstr4' ? 'GSTR-4' : 'GSTR-9';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $external = '<svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
        $data = $gstr9 ?? $gstr4;
        $dueDate = $data['due'];
        $th = 'px-3 sm:px-4 py-2.5 text-right whitespace-nowrap';
        $td = 'px-3 sm:px-4 py-2.5 text-right tabular-nums whitespace-nowrap';
        $tdLabel = 'px-3 sm:px-4 py-2.5';
        $cell = fn ($v) => (float) $v == 0.0 ? '<span class="text-gray-500">0.00</span>' : e($money($v));
    @endphp

    <x-slot name="header">
        <div class="print:hidden">
            <x-breadcrumbs :items="[
                ['label' => 'GST returns', 'href' => route('finance.returns')],
                ['label' => 'GST filing centre', 'href' => route('finance.returns')],
                ['label' => 'Annual return'],
            ]" />
        </div>
        @php $pdfQuery = array_filter(['fy' => $fy, 'frequency' => $quarterly ? 'quarterly' : null]); @endphp
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">{{ $returnLabel }} for {{ $fyLabel }}</h1>
                <p class="text-sm text-gray-500 mt-1">Annual return · {{ $company->name }}@if ($company->gstin) · <span class="font-mono">{{ $company->gstin }}</span>@endif</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 print:hidden">
                <a href="{{ route('finance.returns.annual.pdf', $pdfQuery) }}" class="{{ $btnSecondary }}" title="Download these figures as a PDF">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                    PDF
                </a>
                <a href="{{ route('finance.returns.annual.pdf', $pdfQuery + ['inline' => 1]) }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Print<span class="sr-only"> (opens in a new tab)</span>
                </a>
                <a href="{{ \App\Support\GstPortal::RETURNS_DASHBOARD }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">Open Returns Dashboard {!! $external !!}</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />
            @if ($errors->any())
                <x-flash type="error" :message="$errors->all()[0]" :auto="false" />
            @endif

            <div class="print:hidden">@include('finance.partials.tabs')</div>

            <form method="GET" x-data @change="$el.requestSubmit ? $el.requestSubmit() : $el.submit()"
                  class="bg-white rounded-xl ring-1 ring-gray-200 p-3 sm:p-4 flex flex-wrap items-end gap-3 print:hidden">
                <div>
                    <label for="an-fy" class="text-sm font-medium text-gray-700 block mb-1">Financial year</label>
                    <select id="an-fy" name="fy" class="h-10 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600">
                        @for ($y = $latestFy; $y >= 2017; $y--)
                            <option value="{{ $y }}" @selected($y === $fy)>FY {{ $y }}-{{ substr((string) ($y + 1), -2) }}</option>
                        @endfor
                    </select>
                </div>
                @if ($type === 'gstr9')
                    <div>
                        <label for="an-freq" class="text-sm font-medium text-gray-700 block mb-1">GSTR-3B filed</label>
                        <select id="an-freq" name="frequency" class="h-10 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600">
                            <option value="monthly" @selected(! $quarterly)>Monthly</option>
                            <option value="quarterly" @selected($quarterly)>Quarterly (QRMP)</option>
                        </select>
                    </div>
                @endif
                <noscript><button type="submit" class="{{ $btnSecondary }}">Apply</button></noscript>
                <div class="w-full sm:w-auto text-sm text-gray-500 sm:ml-auto sm:text-right">
                    01 Apr {{ $fy }} to 31 Mar {{ $fy + 1 }}<br>
                    Due by <strong class="text-gray-800">{{ $dueDate->format('d M Y') }}</strong>
                </div>
            </form>

            <section class="bg-white rounded-xl ring-1 {{ $filing ? 'ring-money-200' : 'ring-gray-200' }} p-4 sm:p-5 space-y-3">
                @if ($type === 'gstr9')
                    <p class="text-sm text-gray-700">
                        Turnover for the year in these books: <strong class="text-gray-900 tabular-nums">₹{{ $money($gstr9['turnover']) }}</strong>.
                        GSTR-9 is optional when aggregate turnover is up to ₹2 crore. Above ₹5 crore, GSTR-9C (reconciliation statement) is filed with it.
                    </p>
                @else
                    <p class="text-sm text-gray-700">
                        GSTR-4 brings together the year's four CMP-08 statements and your purchases. The portal fills Table 5 from the CMP-08s you filed.
                    </p>
                @endif
                @include('finance.partials.mark-filed', ['type' => $type, 'month' => $fy . '-04', 'frequency' => null, 'filing' => $filing, 'minDate' => ($fy + 1) . '-04-01'])
            </section>

            @if ($type === 'gstr9')
                @php $t4 = $gstr9['t4']; $t5 = $gstr9['t5']; @endphp
                {{-- Table 4 --}}
                @php $hasCess = $t4['H']['cess'] + $t4['I']['cess'] + $t4['J']['cess'] > 0; @endphp
                <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="t4">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                        <div class="text-xs font-semibold text-brand-700">Table 4</div>
                        <h2 id="t4" class="font-display text-base sm:text-lg font-bold text-gray-900">Supplies on which tax is payable</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm min-w-[640px]">
                            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr><th class="px-3 sm:px-4 py-2.5 text-left">Nature of supplies</th><th class="{{ $th }}">Taxable value (₹)</th><th class="{{ $th }}">IGST (₹)</th><th class="{{ $th }}">CGST (₹)</th><th class="{{ $th }}">SGST (₹)</th>@if ($hasCess)<th class="{{ $th }}">Cess (₹)</th>@endif</tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ([
                                    'A' => 'Supplies to unregistered persons (B2C)',
                                    'B' => 'Supplies to registered persons (B2B)',
                                    'C' => 'Zero rated supplies on payment of tax (exports)',
                                    'D' => 'Supplies to SEZ on payment of tax',
                                    'E' => 'Deemed exports',
                                    'F' => 'Advances on which tax is paid, not invoiced',
                                    'G' => 'Inward supplies liable to reverse charge',
                                    'H' => 'Sub-total (A to G)',
                                    'I' => 'Credit notes issued (B to E)',
                                    'J' => 'Debit notes issued (B to E)',
                                    'N' => 'Supplies and advances on which tax is to be paid (H − I + J)',
                                ] as $k => $label)
                                    <tr class="{{ in_array($k, ['H', 'N'], true) ? 'bg-gray-50 font-semibold text-gray-900' : '' }}">
                                        <td class="{{ $tdLabel }}"><strong>{{ $k }}</strong> {{ $label }}</td>
                                        @foreach (array_merge(['taxable', 'igst', 'cgst', 'sgst'], $hasCess ? ['cess'] : []) as $h)
                                            <td class="{{ $td }}">{!! $cell($t4[$k][$h]) !!}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- Table 5 --}}
                <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="t5">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                        <div class="text-xs font-semibold text-brand-700">Table 5</div>
                        <h2 id="t5" class="font-display text-base sm:text-lg font-bold text-gray-900">Supplies on which tax is not payable</h2>
                    </div>
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr><th class="px-3 sm:px-4 py-2.5 text-left">Nature of supplies</th><th class="{{ $th }}">Taxable value (₹)</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ([
                                'A' => 'Zero rated supplies without payment of tax (exports under LUT)',
                                'B' => 'Supplies to SEZ without payment of tax',
                                'C' => 'Supplies on which the recipient pays tax (reverse charge)',
                                'D' => 'Exempted',
                                'E' => 'Nil rated',
                                'F' => 'Non-GST supplies',
                                'G' => 'Sub-total (A to F)',
                                'H' => 'Credit notes issued (A to F)',
                                'I' => 'Debit notes issued (A to F)',
                                'N' => 'Supplies on which tax is not payable (G − H + I)',
                                'O' => 'Total turnover (4N + 5N − 4G)',
                            ] as $k => $label)
                                <tr class="{{ in_array($k, ['G', 'N', 'O'], true) ? 'bg-gray-50 font-semibold text-gray-900' : '' }}">
                                    <td class="{{ $tdLabel }}"><strong>{{ $k }}</strong> {{ $label }}</td>
                                    <td class="{{ $td }}">{!! $cell($t5[$k]) !!}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="px-4 sm:px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-500">
                        Every 0% line is reported as nil rated, as in GSTR-1. Move exempt and non-GST supplies to 5D and 5F on the portal if you have them.
                    </div>
                </section>

                {{-- Tables 6, 7 and 9 --}}
                @php $itc = $gstr9['itc']; $t7 = $gstr9['t7']; $t9 = $gstr9['t9']; $givenBack = array_sum($t9['given_back'] ?? []) > 0; @endphp
                <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="t6">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                        <div class="text-xs font-semibold text-brand-700">Tables 6 and 7</div>
                        <h2 id="t6" class="font-display text-base sm:text-lg font-bold text-gray-900">Input tax credit availed and reversed</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm min-w-[560px]">
                            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr><th class="px-3 sm:px-4 py-2.5 text-left">Description</th><th class="{{ $th }}">IGST (₹)</th><th class="{{ $th }}">CGST (₹)</th><th class="{{ $th }}">SGST (₹)</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ([
                                    ['6A', 'Total ITC availed through GSTR-3B (Table 4A)', $itc['A'], true],
                                    ['6B', 'Inward supplies other than imports and reverse charge', $itc['B'], false],
                                    ['6C/6D', 'Inward supplies liable to reverse charge', $itc['CD'], false],
                                    ...(array_sum($itc['E'] ?? []) != 0 ? [['6E', 'Import of goods (IGST on bills of entry)', $itc['E'], false]] : []),
                                    ...(array_sum($itc['F'] ?? []) != 0 ? [['6F', 'Import of services', $itc['F'], false]] : []),
                                    ...(array_sum($itc['G'] ?? []) != 0 ? [['6G', 'Received from ISD', $itc['G'], false]] : []),
                                    ['7A', 'Reversed under Rule 37 (supplier not paid in 180 days)', $t7['A'], false],
                                    ...(array_sum($t7['C'] ?? []) != 0 ? [['7C', 'Reversed under Rule 42 (common credit, exempt supplies)', $t7['C'], false]] : []),
                                    ...(array_sum($t7['D'] ?? []) != 0 ? [['7D', 'Reversed under Rule 43 (capital goods, exempt supplies)', $t7['D'], false]] : []),
                                    ...(array_sum($t7['H'] ?? []) != 0 ? [['7H', "Other reversals (suppliers' credit notes above the month's credit)", $t7['H'], false]] : []),
                                    ['7J', 'Net ITC available (6A − 7A' . (array_sum($t7['C'] ?? []) != 0 ? ' − 7C' : '') . (array_sum($t7['D'] ?? []) != 0 ? ' − 7D' : '') . (array_sum($t7['H'] ?? []) != 0 ? ' − 7H' : '') . ')', $t7['net'], true],
                                ] as [$code, $label, $row, $bold])
                                    <tr class="{{ $bold ? 'bg-gray-50 font-semibold text-gray-900' : '' }}">
                                        <td class="{{ $tdLabel }}"><strong>{{ $code }}</strong> {{ $label }}</td>
                                        @foreach (['igst', 'cgst', 'sgst'] as $h)
                                            <td class="{{ $td }}">{!! $cell($row[$h]) !!}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 sm:px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-500">
                        On the portal, split 6B into inputs, capital goods and input services, and 6C/6D into unregistered and registered suppliers. Table 8 fills from GSTR-2B.
                    </div>
                </section>

                <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="t9">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                        <div class="text-xs font-semibold text-brand-700">Table 9</div>
                        <h2 id="t9" class="font-display text-base sm:text-lg font-bold text-gray-900">Tax paid during the year</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm min-w-[560px]">
                            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr><th class="px-3 sm:px-4 py-2.5 text-left">Tax</th><th class="{{ $th }}">Tax payable (₹)</th>@if ($givenBack)<th class="{{ $th }}">Credit given back (₹)</th>@endif<th class="{{ $th }}">Paid in cash (₹)</th><th class="{{ $th }}">Paid through ITC (₹)</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach (['igst' => 'Integrated tax', 'cgst' => 'Central tax', 'sgst' => 'State / UT tax'] as $h => $label)
                                    <tr>
                                        <td class="{{ $tdLabel }}">{{ $label }}</td>
                                        <td class="{{ $td }}">{!! $cell($t9['payable'][$h]) !!}</td>
                                        @if ($givenBack)<td class="{{ $td }}">{!! $cell($t9['given_back'][$h]) !!}</td>@endif
                                        <td class="{{ $td }}">{!! $cell($t9['cash'][$h]) !!}</td>
                                        <td class="{{ $td }}">{!! $cell($t9['itc'][$h]) !!}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 sm:px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-500">
                        The sum of the year's {{ $quarterly ? 'quarterly' : 'monthly' }} GSTR-3B returns as worked out here. @if ($givenBack) Credit given back is input credit reversed because suppliers' credit notes were larger than that month's credit (7H).@endif Compare with the cash and credit ledgers on the portal before you file; pay any shortfall with DRC-03.
                    </div>
                </section>

                {{-- Table 17 --}}
                <details class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                    <summary class="px-4 sm:px-5 py-3.5 cursor-pointer select-none flex items-center justify-between gap-3 hover:bg-gray-50">
                        <span><span class="text-xs font-semibold text-brand-700 block">Table 17</span><span class="font-semibold text-gray-900">HSN summary of outward supplies</span></span>
                        <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-brand-50 text-brand-800">{{ count($gstr9['hsn']) }} {{ \Illuminate\Support\Str::plural('row', count($gstr9['hsn'])) }}</span>
                    </summary>
                    <div class="overflow-x-auto border-t border-gray-100">
                        <table class="w-full text-sm min-w-[720px]">
                            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr><th class="px-3 sm:px-4 py-2.5 text-left">HSN/SAC</th><th class="px-3 py-2.5 text-left">Description</th><th class="px-3 py-2.5 text-left">UQC</th><th class="{{ $th }}">Qty</th><th class="{{ $th }}">Rate %</th><th class="{{ $th }}">Taxable (₹)</th><th class="{{ $th }}">IGST (₹)</th><th class="{{ $th }}">CGST (₹)</th><th class="{{ $th }}">SGST (₹)</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($gstr9['hsn'] as $r)
                                    <tr>
                                        <td class="px-3 sm:px-4 py-2 font-mono">{{ $r['hsn'] }}</td>
                                        <td class="px-3 py-2 max-w-[14rem] truncate" title="{{ $r['description'] }}">{{ $r['description'] }}</td>
                                        <td class="px-3 py-2">{{ $r['uqc'] }}</td>
                                        <td class="{{ $td }}">{{ 0 + $r['qty'] }}</td>
                                        <td class="{{ $td }}">{{ 0 + $r['rate'] }}</td>
                                        <td class="{{ $td }}">{{ $money($r['taxable']) }}</td>
                                        <td class="{{ $td }}">{{ $money($r['igst']) }}</td>
                                        <td class="{{ $td }}">{{ $money($r['cgst']) }}</td>
                                        <td class="{{ $td }}">{{ $money($r['sgst']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="9" class="px-4 py-4 text-gray-500">No outward supplies in the year.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </details>

                <div class="p-4 rounded-xl bg-gray-50 ring-1 ring-gray-200 text-sm text-gray-700">
                    <strong class="text-gray-900">Left at nil here:</strong> deemed exports (4E), amendments (4K, 4L, 5J, 5K), Tables 10 to 14 (changes made after the year) and Tables 15, 16 and 18. Enter them on the portal if they apply to you.
                </div>

                <section class="bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-5" aria-labelledby="gstr9-steps">
                    <h2 id="gstr9-steps" class="font-semibold text-gray-900">Filing GSTR-9 on the portal</h2>
                    <ol class="mt-3 space-y-2 text-sm text-gray-700 list-decimal pl-5 marker:text-gray-500">
                        <li>File every GSTR-1 and GSTR-3B of the year first; GSTR-9 opens only after that.</li>
                        <li>On the <a href="{{ \App\Support\GstPortal::RETURNS_DASHBOARD }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">Returns Dashboard</a> choose Annual Return, pick {{ $fyLabel }} and open GSTR-9, Prepare Online.</li>
                        <li>Answer the questionnaire, then download the system computed GSTR-9 to compare with the tables above.</li>
                        <li>Correct any table that differs from your books, then Compute Liabilities.</li>
                        <li>Pay any extra tax with DRC-03, file with DSC or EVC, and note the ARN here.</li>
                    </ol>
                </section>
            @else
                {{-- GSTR-4 --}}
                @php $g4 = $gstr4; @endphp
                <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="g4-t4">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                        <div class="text-xs font-semibold text-brand-700">Table 4</div>
                        <h2 id="g4-t4" class="font-display text-base sm:text-lg font-bold text-gray-900">Inward supplies</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm min-w-[640px]">
                            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr><th class="px-3 sm:px-4 py-2.5 text-left">Supplier</th><th class="{{ $th }}">Bills</th><th class="{{ $th }}">Taxable value (₹)</th><th class="{{ $th }}">IGST (₹)</th><th class="{{ $th }}">CGST (₹)</th><th class="{{ $th }}">SGST (₹)</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach (['4A' => 'Registered suppliers, other than reverse charge', '4B' => 'Registered suppliers, reverse charge', '4C' => 'Unregistered suppliers', '4D' => 'Import of services'] as $k => $label)
                                    <tr>
                                        <td class="{{ $tdLabel }}"><strong>{{ $k }}</strong> {{ $label }}</td>
                                        <td class="{{ $td }}">{{ $g4['inward'][$k]['count'] }}</td>
                                        @foreach (['taxable', 'igst', 'cgst', 'sgst'] as $h)
                                            <td class="{{ $td }}">{!! $cell($g4['inward'][$k][$h]) !!}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="g4-t5">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                        <div class="text-xs font-semibold text-brand-700">Table 5</div>
                        <h2 id="g4-t5" class="font-display text-base sm:text-lg font-bold text-gray-900">Tax paid through CMP-08</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm min-w-[640px]">
                            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr><th class="px-3 sm:px-4 py-2.5 text-left">Quarter</th><th class="{{ $th }}">Turnover (₹)</th><th class="{{ $th }}">IGST (₹)</th><th class="{{ $th }}">CGST (₹)</th><th class="{{ $th }}">SGST (₹)</th><th class="{{ $th }}">Total (₹)</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($g4['quarters'] as $q)
                                    <tr>
                                        <td class="{{ $tdLabel }}">{{ $q['period']->label() }}</td>
                                        <td class="{{ $td }}">{!! $cell($q['outward']['value']) !!}</td>
                                        <td class="{{ $td }}">{!! $cell($q['payable']['igst']) !!}</td>
                                        <td class="{{ $td }}">{!! $cell($q['payable']['cgst']) !!}</td>
                                        <td class="{{ $td }}">{!! $cell($q['payable']['sgst']) !!}</td>
                                        <td class="{{ $td }}">{!! $cell($q['payable']['total']) !!}</td>
                                    </tr>
                                @endforeach
                                <tr class="bg-gray-50 font-semibold text-gray-900">
                                    <td class="{{ $tdLabel }}">Year</td>
                                    <td class="{{ $td }}">{{ $money($g4['total']['value']) }}</td>
                                    <td class="{{ $td }}">{{ $money($g4['total']['igst']) }}</td>
                                    <td class="{{ $td }}">{{ $money($g4['total']['cgst']) }}</td>
                                    <td class="{{ $td }}">{{ $money($g4['total']['sgst']) }}</td>
                                    <td class="{{ $td }}">{{ $money($g4['total']['total']) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    @unless ($company->composition_scheme)
                        <div class="px-4 sm:px-5 py-3 bg-accent-50 border-t border-accent-200 text-sm text-accent-900">Choose your composition category in company settings so the tax is worked out at the right rate.</div>
                    @endunless
                </section>

                <section class="bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-5" aria-labelledby="gstr4-steps">
                    <h2 id="gstr4-steps" class="font-semibold text-gray-900">Filing GSTR-4 on the portal</h2>
                    <ol class="mt-3 space-y-2 text-sm text-gray-700 list-decimal pl-5 marker:text-gray-500">
                        <li>On the <a href="{{ \App\Support\GstPortal::RETURNS_DASHBOARD }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">Returns Dashboard</a> pick {{ $fyLabel }} and open GSTR-4 (Annual Return), Prepare Online.</li>
                        <li>Check Table 4 against the inward supplies above and Table 5 against your CMP-08s.</li>
                        <li>Enter the rate-wise outward supplies in Table 6, then pay any difference and file with DSC or EVC.</li>
                        <li>Note the ARN here.</li>
                    </ol>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
