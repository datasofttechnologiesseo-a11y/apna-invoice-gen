<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>GSTR-3B Summary - {{ $periodLabel }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; margin: 0; }

        .doc-title { text-align: center; font-size: 18px; font-weight: bold; letter-spacing: 2px; padding-bottom: 4px; border-bottom: 2px solid #111; margin-bottom: 8px; }
        .doc-sub { text-align: center; font-size: 10px; color: #555; margin-bottom: 12px; }

        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta-table td { vertical-align: top; padding: 0; font-size: 10px; }
        .label { font-size: 8.5px; color: #777; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; }
        .value-strong { font-weight: bold; font-size: 12px; color: #111; }

        .section { margin-bottom: 12px; }
        .section-head { background: #f0f0f0; color: #111; border: 1px solid #555; padding: 6px 10px; font-size: 10px; font-weight: bold; }
        .section-head .num { font-size: 8px; color: #555; text-transform: uppercase; letter-spacing: 1px; }
        .section-head .title { font-size: 11px; }

        table.gstr { width: 100%; border-collapse: collapse; }
        table.gstr thead th { background: #f0f0f0; padding: 5px 6px; text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: 0.4px; border-bottom: 1px solid #999; }
        table.gstr thead th.r { text-align: right; }
        table.gstr tbody td { padding: 5px 6px; border-bottom: 1px solid #e5e5e5; font-size: 9.5px; vertical-align: top; }
        table.gstr tbody td.r { text-align: right; font-family: DejaVu Sans Mono, monospace; }
        table.gstr tbody tr.highlight td { background: #fafafa; }
        table.gstr tbody tr.total td { background: #f0f0f0; font-weight: bold; border-top: 2px solid #111; }
        table.gstr tbody td .label-sub { font-size: 8px; color: #777; }
        table.gstr tbody td.muted { color: #aaa; }

        .total-banner { padding: 12px 14px; background: #f5f5f5; color: #111; border: 1.5px solid #111; margin-top: 8px; }
        .total-banner table { width: 100%; }
        .total-banner td { color: #111; padding: 0; vertical-align: middle; }
        .total-banner .lbl { font-size: 9px; text-transform: uppercase; letter-spacing: 1.5px; color: #444; }
        .total-banner .lbl-sub { font-size: 8px; color: #555; margin-top: 2px; }
        .total-banner .amt { font-size: 18px; font-weight: bold; text-align: right; font-family: DejaVu Sans Mono, monospace; }

        .note { margin-top: 10px; padding: 6px 8px; border-left: 3px solid #888; background: #f7f7f7; font-size: 8.5px; font-style: italic; color: #555; }

        .footer { margin-top: 14px; padding-top: 4px; border-top: 1px solid #ddd; text-align: center; font-size: 8px; color: #888; }
    </style>
</head>
<body>

    <div class="doc-title">GSTR-3B SUMMARY</div>
    <div class="doc-sub">Filing month: <strong>{{ $periodLabel }}</strong> · {{ $periodStart->format('d M Y') }} to {{ $periodEnd->format('d M Y') }} · Computed from books</div>

    <table class="meta-table">
        <tr>
            <td style="width: 60%;">
                <div class="label">Taxpayer</div>
                <div class="value-strong">{{ $company->name }}</div>
                @if ($company->gstin)
                    <div style="font-size: 9.5px; margin-top: 2px;">GSTIN: <strong>{{ $company->gstin }}</strong></div>
                @endif
                @if ($company->state)
                    <div style="font-size: 9.5px;">State: {{ $company->state->name }} ({{ $company->state->gst_code }})</div>
                @endif
            </td>
            <td style="width: 40%; text-align: right;">
                <div class="label">Generated</div>
                <div style="font-size: 9.5px; margin-top: 2px;">{{ now()->format('d M Y · H:i') }}</div>
                <div style="font-size: 9.5px;">From {{ $invoiceCount }} {{ \Illuminate\Support\Str::plural('invoice', $invoiceCount) }} · {{ $expenseCount }} {{ \Illuminate\Support\Str::plural('expense', $expenseCount) }} · {{ $cashMemoCount }} cash {{ \Illuminate\Support\Str::plural('memo', $cashMemoCount) }}</div>
                <div style="font-size: 9px; margin-top: 4px; color: #555;">Filing due: <strong>{{ $dueDate->format('d M Y') }}</strong></div>
            </td>
        </tr>
    </table>

    {{-- Section 3.1 --}}
    <div class="section">
        <div class="section-head">
            <span class="num">Table 3.1</span><br>
            <span class="title">Details of Outward Supplies and Inward Supplies Liable to Reverse Charge</span>
        </div>
        <table class="gstr">
            <thead>
                <tr>
                    <th>Nature of supplies</th>
                    <th class="r">Taxable value (₹)</th>
                    <th class="r">IGST (₹)</th>
                    <th class="r">CGST (₹)</th>
                    <th class="r">SGST (₹)</th>
                    <th class="r">Cess (₹)</th>
                </tr>
            </thead>
            <tbody>
                <tr class="highlight">
                    <td><strong>(a)</strong> Outward taxable supplies <span class="label-sub">(other than zero rated, nil rated and exempted)</span></td>
                    <td class="r">{{ inr_col($outward['taxable']) }}</td>
                    <td class="r">{{ inr_col($outward['igst']) }}</td>
                    <td class="r">{{ inr_col($outward['cgst']) }}</td>
                    <td class="r">{{ inr_col($outward['sgst']) }}</td>
                    <td class="r {{ (float) ($outward_cess ?? 0) ? '' : 'muted' }}">{{ inr_col($outward_cess ?? 0) }}</td>
                </tr>
                <tr>
                    <td><strong>(b)</strong> Outward taxable supplies <span class="label-sub">(zero rated: exports, SEZ)</span></td>
                    <td class="r {{ $outward_zero['taxable'] ? '' : 'muted' }}">{{ inr_col($outward_zero['taxable']) }}</td>
                    <td class="r {{ $outward_zero['igst'] ? '' : 'muted' }}">{{ inr_col($outward_zero['igst']) }}</td>
                    <td class="r muted">0</td>
                    <td class="r muted">0</td>
                    <td class="r {{ (float) ($outward_zero_cess ?? 0) ? '' : 'muted' }}">{{ inr_col($outward_zero_cess ?? 0) }}</td>
                </tr>
                <tr>
                    <td><strong>(c)</strong> Other outward supplies <span class="label-sub">(Nil rated, exempted)</span></td>
                    <td class="r {{ $outward_nil ? '' : 'muted' }}">{{ inr_col($outward_nil) }}</td>
                    <td class="r muted">-</td>
                    <td class="r muted">-</td>
                    <td class="r muted">-</td>
                    <td class="r muted">-</td>
                </tr>
                <tr class="highlight">
                    <td><strong>(d)</strong> Inward supplies <span class="label-sub">(liable to reverse charge)</span></td>
                    <td class="r">{{ inr_col($rcm_inward['taxable']) }}</td>
                    <td class="r">{{ inr_col($rcm_inward['igst']) }}</td>
                    <td class="r">{{ inr_col($rcm_inward['cgst']) }}</td>
                    <td class="r">{{ inr_col($rcm_inward['sgst']) }}</td>
                    <td class="r muted">0</td>
                </tr>
                <tr>
                    <td><strong>(e)</strong> Non-GST outward supplies</td>
                    <td class="r {{ (float) ($outward_non_gst ?? 0) ? '' : 'muted' }}">{{ inr_col($outward_non_gst ?? 0) }}</td>
                    <td class="r muted">-</td>
                    <td class="r muted">-</td>
                    <td class="r muted">-</td>
                    <td class="r muted">-</td>
                </tr>
            </tbody>
        </table>
        <div class="note">
            Same figures as GSTR-1 for the month: issued invoices less credit notes dated in the month; 0% lines shown in (c) as nil rated or exempt, or in (e) when marked non-GST. Sales where the customer pays tax under reverse charge are not part of 3.1 (GSTR-1 only). Exports and SEZ supplies are in (b).
        </div>
    </div>

    {{-- Section 4 --}}
    <div class="section">
        <div class="section-head">
            <span class="num">Table 4</span><br>
            <span class="title">Eligible ITC</span>
        </div>
        <table class="gstr">
            <thead>
                <tr>
                    <th>Details</th>
                    <th class="r">IGST (₹)</th>
                    <th class="r">CGST (₹)</th>
                    <th class="r">SGST (₹)</th>
                    <th class="r">Cess (₹)</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $impGoods = $itc_import_goods ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0];
                    $impServices = $itc_import_services ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0];
                    $isdCredit = $itc_isd ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0];
                    $notesReversed = $itc_reversed_notes ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0, 'total' => 0];
                @endphp
                @if ((float) ($impGoods['igst'] ?? 0) + (float) ($impGoods['cgst'] ?? 0) + (float) ($impGoods['sgst'] ?? 0) != 0)
                    <tr>
                        <td><strong>(A)(1)</strong> Import of goods</td>
                        <td class="r">{{ inr_col($impGoods['igst']) }}</td>
                        <td class="r">{{ inr_col($impGoods['cgst']) }}</td>
                        <td class="r">{{ inr_col($impGoods['sgst']) }}</td>
                        <td class="r muted">0</td>
                    </tr>
                @endif
                @if ((float) ($impServices['igst'] ?? 0) + (float) ($impServices['cgst'] ?? 0) + (float) ($impServices['sgst'] ?? 0) != 0)
                    <tr>
                        <td><strong>(A)(2)</strong> Import of services</td>
                        <td class="r">{{ inr_col($impServices['igst']) }}</td>
                        <td class="r">{{ inr_col($impServices['cgst']) }}</td>
                        <td class="r">{{ inr_col($impServices['sgst']) }}</td>
                        <td class="r muted">0</td>
                    </tr>
                @endif
                <tr>
                    <td><strong>(A)(3)</strong> Inward supplies liable to reverse charge</td>
                    <td class="r">{{ inr_col($itc_rcm['igst']) }}</td>
                    <td class="r">{{ inr_col($itc_rcm['cgst']) }}</td>
                    <td class="r">{{ inr_col($itc_rcm['sgst']) }}</td>
                    <td class="r muted">0</td>
                </tr>
                @if ((float) ($isdCredit['igst'] ?? 0) + (float) ($isdCredit['cgst'] ?? 0) + (float) ($isdCredit['sgst'] ?? 0) != 0)
                    <tr>
                        <td><strong>(A)(4)</strong> Inward supplies from ISD</td>
                        <td class="r">{{ inr_col($isdCredit['igst']) }}</td>
                        <td class="r">{{ inr_col($isdCredit['cgst']) }}</td>
                        <td class="r">{{ inr_col($isdCredit['sgst']) }}</td>
                        <td class="r muted">0</td>
                    </tr>
                @endif
                @php
                    $reversed = $itc_reversed ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0, 'total' => 0];
                    $barred = $itc_time_barred ?? ['total' => 0, 'count' => 0];
                    $signed = fn ($v) => (float) $v < 0 ? '−' . inr_col(-(float) $v) : inr_col($v);
                @endphp
                <tr class="highlight">
                    <td><strong>(A)(5)</strong> All other ITC <span class="label-sub">(purchase invoices, expenses + cash memos{{ ($itc_reclaimed['total'] ?? 0) > 0 ? '; includes ' . inr_col($itc_reclaimed['total']) . ' re-claimed under Rule 37' : '' }})</span></td>
                    <td class="r">{{ inr_col($itc_other['igst']) }}</td>
                    <td class="r">{{ inr_col($itc_other['cgst']) }}</td>
                    <td class="r">{{ inr_col($itc_other['sgst']) }}</td>
                    <td class="r muted">0</td>
                </tr>
                @if ((float) ($itc_reversed_rule42['total'] ?? 0) > 0)
                    <tr>
                        <td><strong>(B)(1)</strong> ITC reversed <span class="label-sub">(Rule 42: common credit for exempt sales)</span></td>
                        @foreach (['igst', 'cgst', 'sgst'] as $head)
                            <td class="r">{{ inr_col($itc_reversed_rule42[$head]) }}</td>
                        @endforeach
                        <td class="r muted">-</td>
                    </tr>
                @endif
                <tr>
                    <td><strong>(B)(2)</strong> ITC reversed <span class="label-sub">(Rule 37: supplier not paid within 180 days)</span></td>
                    @foreach (['igst', 'cgst', 'sgst'] as $head)
                        <td class="r {{ (float) $reversed[$head] > 0 ? '' : 'muted' }}">{{ inr_col($reversed[$head]) }}</td>
                    @endforeach
                    <td class="r muted">-</td>
                </tr>
                @if ((float) $notesReversed['total'] > 0)
                    <tr>
                        <td><strong>(B)(2)</strong> ITC reversed <span class="label-sub">(suppliers' credit notes larger than the month's other credit)</span></td>
                        @foreach (['igst', 'cgst', 'sgst'] as $head)
                            <td class="r">{{ inr_col($notesReversed[$head]) }}</td>
                        @endforeach
                        <td class="r muted">-</td>
                    </tr>
                @endif
                <tr class="total">
                    <td>(C) Net ITC available <span class="label-sub">(A − B)</span></td>
                    <td class="r">{{ $signed($itc['igst']) }}</td>
                    <td class="r">{{ $signed($itc['cgst']) }}</td>
                    <td class="r">{{ $signed($itc['sgst']) }}</td>
                    <td class="r muted">0</td>
                </tr>
                @if ((float) $barred['total'] > 0)
                    <tr>
                        <td>Time-barred, not claimed <span class="label-sub">(Section 16(4): {{ $barred['count'] }} purchase {{ \Illuminate\Support\Str::plural('invoice', $barred['count']) }} booked after the time limit)</span></td>
                        <td class="r muted">{{ inr_col($barred['igst']) }}</td>
                        <td class="r muted">{{ inr_col($barred['cgst']) }}</td>
                        <td class="r muted">{{ inr_col($barred['sgst']) }}</td>
                        <td class="r muted">-</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>

    {{-- Section 6.1 --}}
    <div class="section">
        <div class="section-head">
            <span class="num">Table 6.1</span><br>
            <span class="title">Payment of Tax</span>
        </div>
        <table class="gstr">
            <thead>
                <tr>
                    <th>Description</th>
                    <th class="r">IGST (₹)</th>
                    <th class="r">CGST (₹)</th>
                    <th class="r">SGST (₹)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Tax on outward supplies <span class="label-sub">(3.1(a) + (b))</span></td>
                    <td class="r">{{ inr_col($liability['igst']) }}</td>
                    <td class="r">{{ inr_col($liability['cgst']) }}</td>
                    <td class="r">{{ inr_col($liability['sgst']) }}</td>
                </tr>
                @if (array_sum($negative_carry_in ?? []) < 0)
                    <tr>
                        <td>Less: negative liability from earlier periods</td>
                        @foreach (['igst', 'cgst', 'sgst'] as $head)
                            <td class="r">{{ $negative_carry_in[$head] < 0 ? '−' . inr_col(-$negative_carry_in[$head]) : inr_col(0) }}</td>
                        @endforeach
                    </tr>
                @endif
                @if ($itc['igst'] < 0 || $itc['cgst'] < 0 || $itc['sgst'] < 0)
                    <tr>
                        <td>Add: net ITC below nil <span class="label-sub">(4(C), credit reversed beyond this month's credit)</span></td>
                        @foreach (['igst', 'cgst', 'sgst'] as $head)
                            <td class="r">+{{ inr_col(max(0, -(float) $itc[$head])) }}</td>
                        @endforeach
                    </tr>
                @endif
                @if (($itc_carry_in['total'] ?? 0) > 0)
                    <tr>
                        <td>ITC brought forward <span class="label-sub">(unused credit from earlier periods)</span></td>
                        <td class="r">{{ inr_col($itc_carry_in['igst']) }}</td>
                        <td class="r">{{ inr_col($itc_carry_in['cgst']) }}</td>
                        <td class="r">{{ inr_col($itc_carry_in['sgst']) }}</td>
                    </tr>
                @endif
                <tr>
                    <td>Less: paid through ITC <span class="label-sub">(s.49(5) order)</span></td>
                    <td class="r">−{{ inr_col($itc_used['igst']) }}</td>
                    <td class="r">−{{ inr_col($itc_used['cgst']) }}</td>
                    <td class="r">−{{ inr_col($itc_used['sgst']) }}</td>
                </tr>
                <tr>
                    <td>Add: reverse charge on inward supplies <span class="label-sub">(3.1(d), cash only)</span></td>
                    <td class="r">+{{ inr_col($rcm_inward['igst']) }}</td>
                    <td class="r">+{{ inr_col($rcm_inward['cgst']) }}</td>
                    <td class="r">+{{ inr_col($rcm_inward['sgst']) }}</td>
                </tr>
                <tr class="total">
                    <td>Net cash payable</td>
                    <td class="r">{{ inr_col($netCash['igst']) }}</td>
                    <td class="r">{{ inr_col($netCash['cgst']) }}</td>
                    <td class="r">{{ inr_col($netCash['sgst']) }}</td>
                </tr>
                @if ($itc_carried['total'] > 0)
                    <tr>
                        <td>ITC carried forward <span class="label-sub">(available next month)</span></td>
                        <td class="r">{{ inr_col($itc_carried['igst']) }}</td>
                        <td class="r">{{ inr_col($itc_carried['cgst']) }}</td>
                        <td class="r">{{ inr_col($itc_carried['sgst']) }}</td>
                    </tr>
                @endif
                @if (array_sum($negative_carry_out ?? []) < 0)
                    <tr>
                        <td>Negative liability carried forward <span class="label-sub">(comes off next period's tax)</span></td>
                        @foreach (['igst', 'cgst', 'sgst'] as $head)
                            <td class="r">{{ inr_col(-$negative_carry_out[$head]) }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>

        <div class="total-banner">
            <table>
                <tr>
                    <td>
                        <div class="lbl">Total cash to deposit (PMT-06)</div>
                        <div class="lbl-sub">IGST + CGST + SGST · pay on the GST portal</div>
                    </td>
                    <td class="amt">₹{{ inr_col($netCash['total']) }}</td>
                </tr>
            </table>
        </div>
    </div>

    @php $g2b = $itc_2b ?? null; @endphp
    @if ($g2b && ! $g2b['not_uploaded'])
        <div class="note" style="font-style: normal; border-left-color: #b45309;">
            <strong>GSTR-2B check.</strong> GSTR-2B confirms ₹{{ inr_col($g2b['confirmed']['total']) }} of the credit in Table 4(A).
            @if ((float) $g2b['not_in_2b']['total'] > 0)
                ₹{{ inr_col($g2b['not_in_2b']['total']) }} is in your books but not in GSTR-2B yet: hold it until the supplier files (Section 16(2)(aa)). Claiming only the confirmed credit, cash to deposit is ₹{{ inr_col($g2b['cash_if_2b_only']['total']) }}.
            @endif
            @if ((float) $g2b['unchecked']['total'] > 0)
                ₹{{ inr_col($g2b['unchecked']['total']) }} from expenses and cash memos could not be matched to GSTR-2B.
            @endif
        </div>
    @elseif ((float) $itc_other['igst'] + (float) $itc_other['cgst'] + (float) $itc_other['sgst'] > 0)
        <div class="note" style="font-style: normal; border-left-color: #b45309;">
            <strong>GSTR-2B not checked.</strong> Credit is allowed only on supplier invoices that appear in GSTR-2B (Section 16(2)(aa)). Match Table 4 with GSTR-2B before you file.
        </div>
    @endif
    @if ((float) ($itc_no_gstin ?? 0) > 0)
        <div class="note" style="font-style: normal; border-left-color: #b91c1c;">
            <strong>₹{{ inr_col($itc_no_gstin) }} of ITC is on bills without a supplier GSTIN.</strong> Credit needs a tax invoice from a registered supplier (imports aside). Add the GSTIN or mark those entries not eligible.
        </div>
    @endif

    <div class="note">
        Computed from your books. Check it against your GSTR-1 and GSTR-2B before you file GSTR-3B on the GST portal. Apna Invoice does not file returns; you file with your own login.
    </div>

    <div class="footer">
        Generated by <strong>Apna Invoice</strong> for {{ $company->name }}. Filing due: {{ $dueDate->format('d M Y') }}. <strong>E. &amp; O.E.</strong>
    </div>

</body>
</html>
