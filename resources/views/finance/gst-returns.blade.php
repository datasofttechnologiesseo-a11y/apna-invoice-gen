<x-app-layout title="GST filing centre">
    @php
        $today = \Illuminate\Support\Carbon::parse(\App\Models\Invoice::todayInIndia());
        $money = fn ($v) => \App\Support\IndianNumber::format((float) $v, 2);
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $external = '<svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
        // Due date pill: filed, overdue, due soon or just the date.
        $duePill = function (\Illuminate\Support\Carbon $date, $filing) use ($today) {
            if ($filing) {
                return ['Filed', 'bg-money-50 text-money-800 ring-money-200'];
            }
            $days = (int) $today->copy()->startOfDay()->diffInDays($date->copy()->startOfDay(), false);
            if ($days < 0) {
                return ['Overdue by ' . -$days . ' ' . \Illuminate\Support\Str::plural('day', -$days), 'bg-danger-50 text-danger-700 ring-danger-200'];
            }
            if ($days === 0) {
                return ['Due today', 'bg-accent-50 text-accent-800 ring-accent-200'];
            }
            if ($days <= 7) {
                return ['Due in ' . $days . ' ' . \Illuminate\Support\Str::plural('day', $days), 'bg-accent-50 text-accent-800 ring-accent-200'];
            }

            return ['Due ' . $date->format('d M Y'), 'bg-gray-50 text-gray-700 ring-gray-200'];
        };
        $stops = collect($checks)->where('level', 'stop');
        $toFix = collect($checks)->where('level', 'check');
        $notes = collect($checks)->where('level', 'note');
        $frequency = $period->quarterly ? 'quarterly' : 'monthly';
        $minFiled = $period->end->copy()->addDay()->toDateString();
        $fyLabel = 'FY ' . $fy . '-' . substr((string) ($fy + 1), -2);
    @endphp

    <x-slot name="header">
        <div class="print:hidden">
            <x-breadcrumbs :items="[
                ['label' => 'GST returns'],
            ]" />
        </div>
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">GST filing centre</h1>
                <p class="text-sm text-gray-500 mt-1">
                    {{ $period->label() }} · {{ $company->name }}@if ($company->gstin) · <span class="font-mono">{{ $company->gstin }}</span>@endif
                </p>
            </div>
            <a href="{{ \App\Support\GstPortal::LOGIN }}" target="_blank" rel="noopener" class="{{ $btnSecondary }} print:hidden">
                Open GST portal {!! $external !!}
            </a>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />
            @if ($errors->any())
                <x-flash type="error" :message="$errors->all()[0]" :auto="false" />
            @endif

            <div class="print:hidden">@include('finance.partials.tabs')</div>

            @include('finance.partials.return-period', ['period' => $period])

            @isset($composition)
                {{-- ═══ Composition dealer: CMP-08 for the quarter ═══ --}}
                @php
                    $cmp = $composition;
                    $cmpFiling = $filings['cmp08'] ?? null;
                    [$pill, $pillClass] = $duePill($cmp['due'], $cmpFiling);
                @endphp
                <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="cmp08">
                    <div class="px-4 sm:px-5 py-4 border-b border-gray-200 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="text-xs font-semibold text-brand-700">Quarterly statement</div>
                            <h2 id="cmp08" class="font-display text-lg font-bold text-gray-900">CMP-08 for {{ $cmp['period']->label() }}</h2>
                            <p class="text-sm text-gray-600 mt-0.5">Tax on your turnover under the composition scheme, due by {{ $cmp['due']->format('d M Y') }}.</p>
                        </div>
                        <span class="inline-flex items-center h-7 px-2.5 rounded-full text-xs font-semibold ring-1 {{ $pillClass }}">{{ $pill }}</span>
                    </div>

                    @unless ($cmp['scheme'])
                        <div class="px-4 sm:px-5 py-4 bg-accent-50 border-b border-accent-200 text-sm text-accent-900">
                            <strong>Choose your composition category first.</strong>
                            The rate is 1% for traders and manufacturers, 5% for restaurants and 6% under Section 10(2A).
                            @if (\App\Support\Team::can('company.edit'))
                                <a href="{{ route('company.edit') }}" class="font-semibold underline underline-offset-2">Set it in company settings</a>.
                            @else
                                Ask the business owner to set it in company settings.
                            @endif
                        </div>
                    @endunless

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr>
                                    <th class="px-4 sm:px-5 py-2.5 text-left">Description</th>
                                    <th class="px-4 py-2.5 text-right whitespace-nowrap">Value (₹)</th>
                                    <th class="px-4 py-2.5 text-right whitespace-nowrap">IGST (₹)</th>
                                    <th class="px-4 py-2.5 text-right whitespace-nowrap">CGST (₹)</th>
                                    <th class="px-4 sm:px-5 py-2.5 text-right whitespace-nowrap">SGST (₹)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 tabular-nums">
                                <tr>
                                    <td class="px-4 sm:px-5 py-3"><strong>1.</strong> Outward supplies, including exempt supplies
                                        @if ($cmp['scheme'])<span class="block text-xs text-gray-500">{{ $cmp['scheme']['short'] }}: {{ 0 + $cmp['scheme']['rate'] }}% of ₹{{ $money($cmp['base']) }}{{ $cmp['scheme']['base'] === 'taxable' ? ' taxable turnover' : ' turnover' }}</span>@endif
                                    </td>
                                    <td class="px-4 py-3 text-right">{{ $money($cmp['outward']['value']) }}</td>
                                    <td class="px-4 py-3 text-right text-gray-500">0.00</td>
                                    <td class="px-4 py-3 text-right">{{ $money($cmp['outward']['cgst']) }}</td>
                                    <td class="px-4 sm:px-5 py-3 text-right">{{ $money($cmp['outward']['sgst']) }}</td>
                                </tr>
                                <tr>
                                    <td class="px-4 sm:px-5 py-3"><strong>2.</strong> Inward supplies liable to reverse charge</td>
                                    <td class="px-4 py-3 text-right">{{ $money($cmp['rcm']['taxable']) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($cmp['rcm']['igst']) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($cmp['rcm']['cgst']) }}</td>
                                    <td class="px-4 sm:px-5 py-3 text-right">{{ $money($cmp['rcm']['sgst']) }}</td>
                                </tr>
                                <tr class="bg-gray-50 font-semibold text-gray-900">
                                    <td class="px-4 sm:px-5 py-3"><strong>3.</strong> Tax payable (1 + 2)</td>
                                    <td class="px-4 py-3"></td>
                                    <td class="px-4 py-3 text-right">{{ $money($cmp['payable']['igst']) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($cmp['payable']['cgst']) }}</td>
                                    <td class="px-4 sm:px-5 py-3 text-right">{{ $money($cmp['payable']['sgst']) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 sm:px-5 py-3 border-t border-gray-100 text-xs text-gray-500">
                        Taxable turnover ₹{{ $money($cmp['taxable_turnover']) }}, exempt ₹{{ $money($cmp['exempt_turnover']) }}, from {{ $cmp['invoices'] }} {{ \Illuminate\Support\Str::plural('bill', $cmp['invoices']) }} of supply less {{ $cmp['credit_notes'] }} {{ \Illuminate\Support\Str::plural('credit note', $cmp['credit_notes']) }}. Pay the tax in cash; a composition dealer takes no input tax credit (Section 10(4)).
                    </div>
                    @if (isset($changed['cmp08']))
                        <div class="px-4 sm:px-5 py-3 bg-accent-50 border-t border-accent-200 text-sm text-accent-900" role="alert">
                            <strong>Your books changed after you filed.</strong> Tax filed ₹{{ $money($changed['cmp08']['then']['tax']) }}, now ₹{{ $money($changed['cmp08']['now']['tax']) }}. Pay or adjust the difference in the next CMP-08 or in GSTR-4.
                        </div>
                    @endif
                    <div class="px-4 sm:px-5 py-4 border-t border-gray-200 flex flex-col gap-4">
                        <div class="flex items-center justify-between gap-3 flex-wrap">
                            <div>
                                <div class="text-sm text-gray-600">Total to pay</div>
                                <div class="font-display text-2xl font-extrabold text-gray-900 tabular-nums">₹{{ $money($cmp['payable']['total']) }}</div>
                            </div>
                            <a href="{{ \App\Support\GstPortal::RETURNS_DASHBOARD }}" target="_blank" rel="noopener" class="{{ $btnPrimary }}">File CMP-08 on the portal {!! $external !!}</a>
                        </div>
                        @include('finance.partials.mark-filed', ['type' => 'cmp08', 'month' => $cmp['period']->month(), 'frequency' => 'quarterly', 'filing' => $cmpFiling, 'minDate' => $cmp['period']->end->copy()->addDay()->toDateString()])
                    </div>
                </section>

                <section class="bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-5" aria-labelledby="cmp08-steps">
                    <h2 id="cmp08-steps" class="font-semibold text-gray-900">Filing CMP-08 on the portal</h2>
                    <ol class="mt-3 space-y-2 text-sm text-gray-700 list-decimal pl-5">
                        <li>Log in at <a href="{{ \App\Support\GstPortal::LOGIN }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">gst.gov.in</a> and open Services, Returns, Returns Dashboard.</li>
                        <li>Pick {{ $fyLabel }} and the quarter, then open CMP-08 and choose Prepare Online.</li>
                        <li>Enter rows 1 and 2 as above. The portal works out the tax payable.</li>
                        <li>Pay any shortfall in the cash ledger with a challan (Services, Payments, Create Challan), then file with DSC or EVC.</li>
                        <li>Note the ARN here with Mark as filed.</li>
                    </ol>
                </section>
            @else
                {{-- ═══ Regular taxpayer: GSTR-1, GSTR-2B, GSTR-3B ═══ --}}
                @if ($stops->isNotEmpty())
                    <div class="p-4 rounded-xl bg-danger-50 border border-danger-200 text-sm text-danger-800 space-y-1" role="alert">
                        @foreach ($stops as $s)
                            <div><strong>{{ $s['title'] }}.</strong> {{ $s['detail'] }}
                                @if ($s['link'])<a href="{{ $s['link'][1] }}" class="font-semibold underline underline-offset-2">{{ $s['link'][0] }}</a>@endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @php
                    $s1 = $g1['summary'];
                    $taxable1 = $s1['taxable'] + $s1['zero_taxable'] + $s1['nil'] + ($s1['non_gst'] ?? 0) + $s1['rcm_taxable'];
                    $tax1 = $s1['igst'] + $s1['cgst'] + $s1['sgst'] + $s1['zero_igst'];
                    $f1 = $filings['gstr1'] ?? null;
                    $f3 = $filings['gstr3b'] ?? null;
                    $b2b = $g3b['itc_2b'] ?? null;
                    $cash = (float) $g3b['netCash']['total'];
                    $fix1 = $toFix->where('return', 'gstr1')->count() + $toFix->where('return', 'all')->count();
                    $fix3 = $toFix->where('return', 'gstr3b')->count() + $toFix->where('return', 'all')->count();
                @endphp

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    {{-- Step 1: GSTR-1 --}}
                    @php [$pill, $pillClass] = $duePill($gstr1Due, $f1); @endphp
                    <section class="bg-white rounded-xl ring-1 {{ $f1 ? 'ring-money-200' : 'ring-gray-200' }} flex flex-col" aria-labelledby="step-gstr1">
                        <div class="p-4 sm:p-5 flex-1">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-full {{ $f1 ? 'bg-money-600 text-white' : 'bg-brand-50 text-brand-800' }} text-sm font-bold shrink-0" aria-hidden="true">1</span>
                                    <div>
                                        <h2 id="step-gstr1" class="font-display font-bold text-gray-900">GSTR-1</h2>
                                        <p class="text-xs text-gray-500">Sales, by {{ $gstr1Due->format('d M Y') }}</p>
                                    </div>
                                </div>
                                <span class="inline-flex items-center h-6 px-2 rounded-full text-xs font-semibold ring-1 whitespace-nowrap {{ $pillClass }}">{{ $pill }}</span>
                            </div>
                            <dl class="mt-4 space-y-1.5 text-sm">
                                <div class="flex justify-between gap-3"><dt class="text-gray-600">Value of supplies</dt><dd class="font-semibold text-gray-900 tabular-nums">₹{{ $money($taxable1) }}</dd></div>
                                <div class="flex justify-between gap-3"><dt class="text-gray-600">Tax</dt><dd class="font-semibold text-gray-900 tabular-nums">₹{{ $money($tax1) }}</dd></div>
                                <div class="flex justify-between gap-3"><dt class="text-gray-600">Documents</dt><dd class="text-gray-900 tabular-nums">{{ $s1['invoices'] }} {{ \Illuminate\Support\Str::plural('invoice', $s1['invoices']) }}, {{ $s1['credit_notes'] }} {{ \Illuminate\Support\Str::plural('credit note', $s1['credit_notes']) }}</dd></div>
                            </dl>
                            @if ($fix1 > 0 && ! $f1)
                                <a href="#before-you-file" class="mt-1 sm:mt-3 min-h-[40px] sm:min-h-0 inline-flex items-center gap-1 text-xs font-semibold text-accent-800 hover:underline">{{ $fix1 }} {{ \Illuminate\Support\Str::plural('point', $fix1) }} to check first</a>
                            @endif
                            @if (isset($changed['gstr1']))
                                <p class="mt-3 text-xs text-accent-900 bg-accent-50 ring-1 ring-accent-200 rounded-md px-2.5 py-2" role="alert">
                                    Changed after filing: tax was ₹{{ $money($changed['gstr1']['then']['tax']) }}, now ₹{{ $money($changed['gstr1']['now']['tax']) }}. Report the difference in GSTR-1A or the next GSTR-1.
                                </p>
                            @endif
                        </div>
                        <div class="px-4 sm:px-5 py-3 border-t border-gray-100 space-y-3">
                            <div class="flex flex-wrap gap-2">
                                @if ($company->gstin)
                                    <a href="{{ route('finance.gstr1.export.json', $period->query()) }}" class="{{ $btnPrimary }} h-9 px-3">Download JSON</a>
                                @endif
                                <a href="{{ route('finance.gstr1', $period->query()) }}" class="{{ $btnSecondary }} h-9 px-3">Review tables</a>
                            </div>
                            @include('finance.partials.mark-filed', ['type' => 'gstr1', 'month' => $period->month(), 'frequency' => $frequency, 'filing' => $f1, 'minDate' => $minFiled])
                        </div>
                    </section>

                    {{-- Step 2: GSTR-2B --}}
                    <section class="bg-white rounded-xl ring-1 ring-gray-200 flex flex-col" aria-labelledby="step-gstr2b">
                        <div class="p-4 sm:p-5 flex-1">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-full {{ $b2b && ! $b2b['not_uploaded'] ? 'bg-money-600 text-white' : 'bg-brand-50 text-brand-800' }} text-sm font-bold shrink-0" aria-hidden="true">2</span>
                                    <div>
                                        <h2 id="step-gstr2b" class="font-display font-bold text-gray-900">GSTR-2B check</h2>
                                        <p class="text-xs text-gray-500">Purchase credit, issued on the 14th</p>
                                    </div>
                                </div>
                                @if ($b2b && ! $b2b['not_uploaded'])
                                    <span class="inline-flex items-center h-6 px-2 rounded-full text-xs font-semibold ring-1 bg-money-50 text-money-800 ring-money-200">Checked</span>
                                @else
                                    <span class="inline-flex items-center h-6 px-2 rounded-full text-xs font-semibold ring-1 bg-gray-50 text-gray-700 ring-gray-200">Not uploaded</span>
                                @endif
                            </div>
                            <dl class="mt-4 space-y-1.5 text-sm">
                                <div class="flex justify-between gap-3"><dt class="text-gray-600">ITC in your books</dt><dd class="font-semibold text-gray-900 tabular-nums">₹{{ $money($g3b['itc_rcm']['igst'] + $g3b['itc_rcm']['cgst'] + $g3b['itc_rcm']['sgst'] + $g3b['itc_other']['igst'] + $g3b['itc_other']['cgst'] + $g3b['itc_other']['sgst'] + array_sum($g3b['itc_import_goods'] ?? []) + array_sum($g3b['itc_import_services'] ?? []) + array_sum($g3b['itc_isd'] ?? [])) }}</dd></div>
                                @if ($b2b)
                                    <div class="flex justify-between gap-3"><dt class="text-gray-600">Confirmed by 2B</dt><dd class="font-semibold text-money-800 tabular-nums">₹{{ $money($b2b['confirmed']['total']) }}</dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-gray-600">Hold, not in 2B yet</dt><dd class="tabular-nums {{ $b2b['not_in_2b']['total'] > 0 ? 'font-semibold text-accent-800' : 'text-gray-900' }}">₹{{ $money($b2b['not_in_2b']['total']) }}</dd></div>
                                    @if ((float) $b2b['unchecked']['total'] > 0)
                                        <div class="flex justify-between gap-3"><dt class="text-gray-600">Expenses and cash memos <span class="text-xs text-gray-500">(see 2B on the portal)</span></dt><dd class="text-gray-900 tabular-nums">₹{{ $money($b2b['unchecked']['total']) }}</dd></div>
                                    @endif
                                @else
                                    <div class="text-sm text-gray-600">Download GSTR-2B from the portal and upload it to see which credit you can claim.</div>
                                @endif
                            </dl>
                        </div>
                        <div class="px-4 sm:px-5 py-3 border-t border-gray-100 flex flex-wrap gap-2">
                            <a href="{{ route('finance.gstr2b', ['month' => $period->end->format('Y-m')]) }}" class="{{ $b2b ? $btnSecondary : $btnPrimary }} h-9 px-3">{{ $b2b ? 'Review match' : 'Upload GSTR-2B' }}</a>
                            <a href="{{ \App\Support\GstPortal::RETURNS_DASHBOARD }}" target="_blank" rel="noopener" class="{{ $btnSecondary }} h-9 px-3">Get it from the portal {!! $external !!}</a>
                        </div>
                    </section>

                    {{-- Step 3: GSTR-3B --}}
                    @php [$pill, $pillClass] = $duePill($gstr3bDue, $f3); @endphp
                    <section class="bg-white rounded-xl ring-1 {{ $f3 ? 'ring-money-200' : 'ring-gray-200' }} flex flex-col" aria-labelledby="step-gstr3b">
                        <div class="p-4 sm:p-5 flex-1">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-full {{ $f3 ? 'bg-money-600 text-white' : 'bg-brand-50 text-brand-800' }} text-sm font-bold shrink-0" aria-hidden="true">3</span>
                                    <div>
                                        <h2 id="step-gstr3b" class="font-display font-bold text-gray-900">GSTR-3B</h2>
                                        <p class="text-xs text-gray-500">Tax and payment, by {{ $gstr3bDue->format('d M Y') }}</p>
                                    </div>
                                </div>
                                <span class="inline-flex items-center h-6 px-2 rounded-full text-xs font-semibold ring-1 whitespace-nowrap {{ $pillClass }}">{{ $pill }}</span>
                            </div>
                            <div class="mt-4">
                                <div class="text-sm text-gray-600">{{ $cash > 0 ? 'Cash to pay' : 'Nothing to pay in cash' }}</div>
                                <div class="font-display text-2xl font-extrabold {{ $cash > 0 ? 'text-gray-900' : 'text-money-800' }} tabular-nums">₹{{ $money($cash) }}</div>
                                <div class="text-xs text-gray-500 tabular-nums">IGST {{ $money($g3b['netCash']['igst']) }} · CGST {{ $money($g3b['netCash']['cgst']) }} · SGST {{ $money($g3b['netCash']['sgst']) }}</div>
                                @if ((float) $g3b['itc_carried']['total'] > 0)
                                    <div class="mt-1 text-xs text-gray-600">ITC carried forward ₹{{ $money($g3b['itc_carried']['total']) }}</div>
                                @endif
                                @if ($period->quarterly && $months && collect($months)->sum('pmt06') > 0)
                                    <div class="mt-1 text-xs text-gray-600">Less what you paid by PMT-06 in the first two months; the portal shows it in your cash ledger.</div>
                                @endif
                            </div>
                            @if ($fix3 > 0 && ! $f3)
                                <a href="#before-you-file" class="mt-1 sm:mt-3 min-h-[40px] sm:min-h-0 inline-flex items-center gap-1 text-xs font-semibold text-accent-800 hover:underline">{{ $fix3 }} {{ \Illuminate\Support\Str::plural('point', $fix3) }} to check first</a>
                            @endif
                            @if (isset($changed['gstr3b']))
                                <p class="mt-3 text-xs text-accent-900 bg-accent-50 ring-1 ring-accent-200 rounded-md px-2.5 py-2" role="alert">
                                    Changed after filing: cash was ₹{{ $money($changed['gstr3b']['then']['cash']) }}, now ₹{{ $money($changed['gstr3b']['now']['cash']) }}. Adjust the difference in the next GSTR-3B, with interest on tax paid late (Section 50).
                                </p>
                            @endif
                        </div>
                        <div class="px-4 sm:px-5 py-3 border-t border-gray-100 space-y-3">
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('finance.gstr3b', $period->query()) }}" class="{{ $btnPrimary }} h-9 px-3">Figures to enter</a>
                                <a href="{{ route('finance.gstr3b.export.pdf', $period->query()) }}" class="{{ $btnSecondary }} h-9 px-3">PDF</a>
                            </div>
                            @include('finance.partials.mark-filed', ['type' => 'gstr3b', 'month' => $period->month(), 'frequency' => $frequency, 'filing' => $f3, 'minDate' => $minFiled])
                        </div>
                    </section>
                </div>

                {{-- QRMP: IFF and PMT-06 for the first two months --}}
                @if ($months)
                    <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden" aria-labelledby="qrmp-months">
                        <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                            <h2 id="qrmp-months" class="font-display text-base sm:text-lg font-bold text-gray-900">First two months of the quarter</h2>
                            <p class="text-sm text-gray-600 mt-0.5">IFF lets your business buyers see their credit before the quarter ends. It is optional. PMT-06 is the monthly tax deposit.</p>
                        </div>
                        <div class="divide-y divide-gray-100">
                            @foreach ($months as $m)
                                @php
                                    $fi = $m['filings']['iff'] ?? null;
                                    $fp = $m['filings']['pmt06'] ?? null;
                                    [$pillI, $pillIClass] = $duePill($m['iff_due'], $fi);
                                    [$pillP, $pillPClass] = $duePill($m['pmt06_due'], $fp);
                                    $overLimit = $m['iff_value'] > \App\Http\Controllers\GstReturnsController::IFF_LIMIT;
                                @endphp
                                <div class="p-4 sm:p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between gap-3">
                                            <h3 class="font-semibold text-gray-900">IFF for {{ $m['period']->start->format('F Y') }}</h3>
                                            <span class="inline-flex items-center h-6 px-2 rounded-full text-xs font-semibold ring-1 whitespace-nowrap {{ $pillIClass }}">{{ $pillI }}</span>
                                        </div>
                                        <p class="text-sm text-gray-600 tabular-nums">{{ $m['b2b'] }} B2B {{ \Illuminate\Support\Str::plural('invoice', $m['b2b']) }} worth ₹{{ $money($m['iff_value']) }}, {{ $m['cdnr'] }} {{ \Illuminate\Support\Str::plural('credit note', $m['cdnr']) }}@if (($m['dnr'] ?? 0) > 0), {{ $m['dnr'] }} {{ \Illuminate\Support\Str::plural('debit note', $m['dnr']) }}@endif. Due {{ $m['iff_due']->format('d M Y') }}.</p>
                                        @if ($overLimit)
                                            <p class="text-xs text-accent-900 bg-accent-50 ring-1 ring-accent-200 rounded-md px-2.5 py-2">IFF takes up to ₹50 lakh of invoices in a month. Report the rest in the quarterly GSTR-1.</p>
                                        @endif
                                        @if ($m['b2b'] + $m['cdnr'] + ($m['dnr'] ?? 0) > 0 && $company->gstin)
                                            <a href="{{ route('finance.gstr1.export.json', ['month' => $m['period']->month(), 'iff' => 1]) }}" class="{{ $btnSecondary }} h-9 px-3">Download IFF JSON</a>
                                        @endif
                                        @include('finance.partials.mark-filed', ['type' => 'iff', 'month' => $m['period']->month(), 'frequency' => 'monthly', 'filing' => $fi, 'minDate' => $m['period']->end->copy()->addDay()->toDateString()])
                                        @if ($fi)
                                            <p class="text-xs text-gray-500">These invoices are left out of the quarter's GSTR-1 file, as the portal already has them.</p>
                                        @endif
                                    </div>
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between gap-3">
                                            <h3 class="font-semibold text-gray-900">PMT-06 for {{ $m['period']->start->format('F Y') }}</h3>
                                            <span class="inline-flex items-center h-6 px-2 rounded-full text-xs font-semibold ring-1 whitespace-nowrap {{ $pillPClass }}">{{ $fp ? 'Paid' : $pillP }}</span>
                                        </div>
                                        <p class="text-sm text-gray-600">Tax worked out from your books for the month: <strong class="text-gray-900 tabular-nums">₹{{ $money($m['pmt06']) }}</strong>. Pay this (self-assessment), or 35% of the cash paid in last quarter's GSTR-3B (fixed sum). Due {{ $m['pmt06_due']->format('d M Y') }}.</p>
                                        @include('finance.partials.mark-filed', ['type' => 'pmt06', 'month' => $m['period']->month(), 'frequency' => 'monthly', 'filing' => $fp, 'minDate' => $m['period']->end->copy()->addDay()->toDateString()])
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Before you file --}}
                <section id="before-you-file" class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden scroll-mt-20" aria-labelledby="checks-title">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200 flex items-center justify-between gap-3">
                        <h2 id="checks-title" class="font-display text-base sm:text-lg font-bold text-gray-900">Before you file</h2>
                        @if ($toFix->isNotEmpty())
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-accent-50 text-accent-800 ring-1 ring-accent-200">{{ $toFix->count() }} to check</span>
                        @endif
                    </div>
                    @if ($toFix->isEmpty() && $notes->isEmpty())
                        <div class="px-4 sm:px-5 py-5 flex items-start gap-3 text-sm">
                            <svg class="w-5 h-5 text-money-600 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <div><strong class="text-gray-900">Nothing to fix.</strong> <span class="text-gray-600">Drafts, HSN codes, customer GSTINs and purchase credit all check out for {{ $period->label() }}.</span></div>
                        </div>
                    @else
                        <ul class="divide-y divide-gray-100">
                            @foreach ($toFix->concat($notes) as $c)
                                <li class="px-4 sm:px-5 py-3.5 flex flex-col sm:flex-row sm:items-start gap-2 sm:gap-4">
                                    <div class="flex items-start gap-3 flex-1 min-w-0">
                                        @if ($c['level'] === 'check')
                                            <svg class="w-5 h-5 mt-0.5 text-accent-600 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                                        @else
                                            <svg class="w-5 h-5 mt-0.5 text-gray-400 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        @endif
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-gray-900">{{ $c['title'] }}
                                                <span class="ml-1 text-xs font-medium text-gray-500">{{ ['gstr1' => 'GSTR-1', 'gstr3b' => 'GSTR-3B', 'all' => 'Both returns'][$c['return']] ?? '' }}</span>
                                            </div>
                                            <p class="text-sm text-gray-600 mt-0.5">{{ $c['detail'] }}</p>
                                        </div>
                                    </div>
                                    @if ($c['link'])
                                        <a href="{{ $c['link'][1] }}" class="{{ $btnSecondary }} h-9 px-3 shrink-0 self-start sm:ml-8">{{ $c['link'][0] }}</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                {{-- How to file --}}
                <section class="grid grid-cols-1 lg:grid-cols-2 gap-4" aria-label="Filing on the GST portal">
                    <div class="bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-5">
                        <h2 class="font-semibold text-gray-900">Filing GSTR-1 on the portal</h2>
                        <ol class="mt-3 space-y-2 text-sm text-gray-700 list-decimal pl-5 marker:text-gray-500">
                            <li>Download the JSON above.</li>
                            <li>Log in at <a href="{{ \App\Support\GstPortal::LOGIN }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">gst.gov.in</a>, open the <a href="{{ \App\Support\GstPortal::RETURNS_DASHBOARD }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">Returns Dashboard</a> and pick {{ $fyLabel }} and {{ $period->quarterly ? 'the quarter' : $period->start->format('F') }}.</li>
                            <li>On GSTR-1 choose Prepare Offline, then Upload, and select the file.</li>
                            <li>Wait until the status reads Processed. If it says Processed with Error, open the error report, correct the invoice here and upload again.</li>
                            <li>Choose Prepare Online, then Generate GSTR-1 Summary, and check the totals against Review tables.</li>
                            <li>File with DSC or EVC and note the ARN here.</li>
                        </ol>
                        @if ($company->einvoice_enabled)
                            <p class="mt-3 text-xs text-gray-500">Invoices with an IRN reach GSTR-1 on their own. If the upload reports them as already present, that is expected.</p>
                        @endif
                    </div>
                    <div class="bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-5">
                        <h2 class="font-semibold text-gray-900">Filing GSTR-3B on the portal</h2>
                        <ol class="mt-3 space-y-2 text-sm text-gray-700 list-decimal pl-5 marker:text-gray-500">
                            <li>File GSTR-1 first. Table 3 of GSTR-3B fills from it and cannot be edited there; a mistake is corrected through GSTR-1A before GSTR-3B is filed.</li>
                            <li>On the Returns Dashboard open GSTR-3B, choose Prepare Online and answer the questions.</li>
                            <li>Check each table against <a href="{{ route('finance.gstr3b', $period->query()) }}" class="font-semibold text-brand-700 hover:underline">Figures to enter</a>. Table 4 fills from GSTR-2B; claim only credit that 2B confirms.</li>
                            <li>Save, then Proceed to Payment. If the cash ledger is short, create a challan (Services, Payments, Create Challan) and pay ₹{{ $money($cash) }}.</li>
                            <li>Offset the liability, file with DSC or EVC and note the ARN here.</li>
                        </ol>
                        <p class="mt-3 text-xs text-gray-500">Late fee is ₹50 a day (₹20 for a nil return), within the caps of Notification 19/2021-CT, plus 18% interest a year on tax paid late (Section 50).</p>
                    </div>
                </section>
            @endisset

            {{-- Annual return --}}
            <a href="{{ route('finance.returns.annual', ['fy' => $fy]) }}" class="block bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-5 hover:ring-brand-300 transition group">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <div class="text-xs font-semibold text-brand-700">Annual return</div>
                        <div class="font-semibold text-gray-900">{{ $company->composition_dealer ? 'GSTR-4' : 'GSTR-9' }} for {{ $fyLabel }}</div>
                        <div class="text-sm text-gray-600">Year totals from the same figures as the returns above, table by table.</div>
                    </div>
                    <svg class="w-5 h-5 text-gray-400 group-hover:text-brand-700 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </div>
            </a>

            <p class="text-xs text-gray-500">
                Apna Invoice prepares the figures and the upload files. You file each return yourself on the government's GST portal with your own login; marking it filed here only keeps a record.
            </p>
        </div>
    </div>
</x-app-layout>
