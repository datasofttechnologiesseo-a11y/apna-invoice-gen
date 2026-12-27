<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    @php
        $money = fn ($v) => \App\Support\IndianNumber::format((float) $v, 2);
        $fyLabel = 'FY ' . $fy . '-' . substr((string) ($fy + 1), -2);
        $returnLabel = $type === 'gstr4' ? 'GSTR-4' : 'GSTR-9';
        $data = $gstr9 ?? $gstr4;
    @endphp
    <title>{{ $returnLabel }} {{ $fyLabel }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; margin: 0; }
        .doc-title { text-align: center; font-size: 17px; font-weight: bold; letter-spacing: 1.5px; padding-bottom: 4px; border-bottom: 2px solid #111; margin-bottom: 6px; }
        .doc-sub { text-align: center; font-size: 10px; color: #555; margin-bottom: 12px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta-table td { vertical-align: top; padding: 0; font-size: 10px; }
        .label { font-size: 8.5px; color: #777; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; }
        .value-strong { font-weight: bold; font-size: 12px; }
        .section { margin-bottom: 12px; page-break-inside: avoid; }
        .section-head { background: #f0f0f0; color: #111; border: 1px solid #555; padding: 5px 8px; }
        .section-head .num { font-size: 8px; color: #555; text-transform: uppercase; letter-spacing: 1px; }
        .section-head .title { font-size: 11px; font-weight: bold; }
        table.g { width: 100%; border-collapse: collapse; }
        table.g thead th { background: #f0f0f0; padding: 4px 5px; text-align: left; font-size: 8.5px; text-transform: uppercase; border-bottom: 1px solid #999; }
        table.g thead th.r { text-align: right; }
        table.g tbody td { padding: 4px 5px; border-bottom: 1px solid #e5e5e5; font-size: 9px; vertical-align: top; }
        table.g tbody td.r { text-align: right; font-family: DejaVu Sans Mono, monospace; white-space: nowrap; }
        table.g tbody tr.total td { background: #f0f0f0; font-weight: bold; }
        .note { margin-top: 4px; padding: 5px 7px; border-left: 3px solid #888; background: #f7f7f7; font-size: 8.5px; color: #555; }
        .footer { margin-top: 14px; padding-top: 4px; border-top: 1px solid #ddd; text-align: center; font-size: 8px; color: #888; }
    </style>
</head>
<body>
    <div class="doc-title">{{ $returnLabel }} ANNUAL RETURN</div>
    <div class="doc-sub">{{ $fyLabel }} · 01 Apr {{ $fy }} to 31 Mar {{ $fy + 1 }} · Worked out from your books</div>

    <table class="meta-table">
        <tr>
            <td style="width: 60%;">
                <div class="label">Taxpayer</div>
                <div class="value-strong">{{ $company->name }}</div>
                @if ($company->gstin)
                    <div style="margin-top: 2px;">GSTIN: <strong>{{ $company->gstin }}</strong></div>
                @endif
                @if ($company->state)
                    <div>State: {{ $company->state->name }} ({{ $company->state->gst_code }})</div>
                @endif
            </td>
            <td style="width: 40%; text-align: right;">
                <div class="label">Generated</div>
                <div style="margin-top: 2px;">{{ now()->format('d M Y, h:i A') }}</div>
                <div>Due by <strong>{{ $data['due']->format('d M Y') }}</strong></div>
                @if ($filing)
                    <div>Filed on {{ $filing->filed_on?->format('d M Y') }}@if ($filing->arn) · ARN {{ $filing->arn }}@endif</div>
                @endif
            </td>
        </tr>
    </table>

    @if ($type === 'gstr9')
        @php $t4 = $gstr9['t4']; $t5 = $gstr9['t5']; $itc = $gstr9['itc']; $t7 = $gstr9['t7']; $t9 = $gstr9['t9']; $hasCess = $t4['H']['cess'] + $t4['I']['cess'] + $t4['J']['cess'] > 0; $givenBack = array_sum($t9['given_back'] ?? []) > 0; @endphp
        <div class="section">
            <div class="section-head"><span class="num">Table 4</span><br><span class="title">Supplies on which tax is payable</span></div>
            <table class="g">
                <thead><tr><th>Nature of supplies</th><th class="r">Taxable value</th><th class="r">IGST</th><th class="r">CGST</th><th class="r">SGST</th>@if ($hasCess)<th class="r">Cess</th>@endif</tr></thead>
                <tbody>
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
                        <tr class="{{ in_array($k, ['H', 'N'], true) ? 'total' : '' }}">
                            <td><strong>{{ $k }}</strong> {{ $label }}</td>
                            @foreach (array_merge(['taxable', 'igst', 'cgst', 'sgst'], $hasCess ? ['cess'] : []) as $h)
                                <td class="r">{{ $money($t4[$k][$h]) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="section">
            <div class="section-head"><span class="num">Table 5</span><br><span class="title">Supplies on which tax is not payable</span></div>
            <table class="g">
                <thead><tr><th>Nature of supplies</th><th class="r">Taxable value</th></tr></thead>
                <tbody>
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
                        <tr class="{{ in_array($k, ['G', 'N', 'O'], true) ? 'total' : '' }}">
                            <td><strong>{{ $k }}</strong> {{ $label }}</td>
                            <td class="r">{{ $money($t5[$k]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="section">
            <div class="section-head"><span class="num">Tables 6 and 7</span><br><span class="title">Input tax credit availed and reversed</span></div>
            <table class="g">
                <thead><tr><th>Description</th><th class="r">IGST</th><th class="r">CGST</th><th class="r">SGST</th></tr></thead>
                <tbody>
                    @foreach ([
                        ['6A', 'Total ITC availed through GSTR-3B (Table 4A)', $itc['A'], true],
                        ['6B', 'Inward supplies other than imports and reverse charge', $itc['B'], false],
                        ['6C/6D', 'Inward supplies liable to reverse charge', $itc['CD'], false],
                        ...(array_sum($itc['E']) != 0 ? [['6E', 'Import of goods', $itc['E'], false]] : []),
                        ...(array_sum($itc['F']) != 0 ? [['6F', 'Import of services', $itc['F'], false]] : []),
                        ...(array_sum($itc['G']) != 0 ? [['6G', 'Credit received from ISD', $itc['G'], false]] : []),
                        ['7A', 'Reversed under Rule 37 (supplier not paid in 180 days)', $t7['A'], false],
                        ...(array_sum($t7['C'] ?? []) != 0 ? [['7C', 'Reversed under Rule 42 (common credit, exempt supplies)', $t7['C'], false]] : []),
                        ...(array_sum($t7['D'] ?? []) != 0 ? [['7D', 'Reversed under Rule 43 (capital goods, exempt supplies)', $t7['D'], false]] : []),
                        ...(array_sum($t7['H'] ?? []) != 0 ? [['7H', "Other reversals (suppliers' credit notes above the month's credit)", $t7['H'], false]] : []),
                        ['7J', 'Net ITC available (6A − 7A' . (array_sum($t7['C'] ?? []) != 0 ? ' − 7C' : '') . (array_sum($t7['D'] ?? []) != 0 ? ' − 7D' : '') . (array_sum($t7['H'] ?? []) != 0 ? ' − 7H' : '') . ')', $t7['net'], true],
                    ] as [$code, $label, $row, $bold])
                        <tr class="{{ $bold ? 'total' : '' }}">
                            <td><strong>{{ $code }}</strong> {{ $label }}</td>
                            @foreach (['igst', 'cgst', 'sgst'] as $h)
                                <td class="r">{{ $money($row[$h]) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="section">
            <div class="section-head"><span class="num">Table 9</span><br><span class="title">Tax paid during the year</span></div>
            <table class="g">
                <thead><tr><th>Tax</th><th class="r">Tax payable</th>@if ($givenBack)<th class="r">Credit given back</th>@endif<th class="r">Paid in cash</th><th class="r">Paid through ITC</th></tr></thead>
                <tbody>
                    @foreach (['igst' => 'Integrated tax', 'cgst' => 'Central tax', 'sgst' => 'State / UT tax'] as $h => $label)
                        <tr>
                            <td>{{ $label }}</td>
                            <td class="r">{{ $money($t9['payable'][$h]) }}</td>
                            @if ($givenBack)<td class="r">{{ $money($t9['given_back'][$h]) }}</td>@endif
                            <td class="r">{{ $money($t9['cash'][$h]) }}</td>
                            <td class="r">{{ $money($t9['itc'][$h]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="note">The sum of the year's {{ $quarterly ? 'quarterly' : 'monthly' }} GSTR-3B returns as worked out from the books.@if ($givenBack) Credit given back is input credit reversed because suppliers' credit notes were larger than that month's credit (7H). It was paid with the return.@endif @if ($hasCess) Cess is not in this table.@endif</div>
        </div>

        <div class="section">
            <div class="section-head"><span class="num">Table 17</span><br><span class="title">HSN summary of outward supplies</span></div>
            <table class="g">
                <thead><tr><th>HSN/SAC</th><th>Description</th><th>UQC</th><th class="r">Qty</th><th class="r">Rate %</th><th class="r">Taxable</th><th class="r">IGST</th><th class="r">CGST</th><th class="r">SGST</th></tr></thead>
                <tbody>
                    @forelse ($gstr9['hsn'] as $r)
                        <tr>
                            <td>{{ $r['hsn'] }}</td>
                            <td>{{ \Illuminate\Support\Str::limit((string) $r['description'], 40) }}</td>
                            <td>{{ $r['uqc'] }}</td>
                            <td class="r">{{ 0 + $r['qty'] }}</td>
                            <td class="r">{{ 0 + $r['rate'] }}</td>
                            <td class="r">{{ $money($r['taxable']) }}</td>
                            <td class="r">{{ $money($r['igst']) }}</td>
                            <td class="r">{{ $money($r['cgst']) }}</td>
                            <td class="r">{{ $money($r['sgst']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9">No outward supplies in the year.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="note">Left at nil here: deemed exports (4E), amendments (4K, 4L, 5J, 5K), Tables 10 to 14 and Tables 15, 16 and 18. Enter them on the portal if they apply to you.</div>
    @else
        @php $g4 = $gstr4; @endphp
        <div class="section">
            <div class="section-head"><span class="num">Table 4</span><br><span class="title">Inward supplies</span></div>
            <table class="g">
                <thead><tr><th>Supplier</th><th class="r">Bills</th><th class="r">Taxable value</th><th class="r">IGST</th><th class="r">CGST</th><th class="r">SGST</th></tr></thead>
                <tbody>
                    @foreach (['4A' => 'Registered suppliers, other than reverse charge', '4B' => 'Registered suppliers, reverse charge', '4C' => 'Unregistered suppliers', '4D' => 'Import of services'] as $k => $label)
                        <tr>
                            <td><strong>{{ $k }}</strong> {{ $label }}</td>
                            <td class="r">{{ $g4['inward'][$k]['count'] }}</td>
                            @foreach (['taxable', 'igst', 'cgst', 'sgst'] as $h)
                                <td class="r">{{ $money($g4['inward'][$k][$h]) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="section">
            <div class="section-head"><span class="num">Table 5</span><br><span class="title">Tax paid through CMP-08</span></div>
            <table class="g">
                <thead><tr><th>Quarter</th><th class="r">Turnover</th><th class="r">IGST</th><th class="r">CGST</th><th class="r">SGST</th><th class="r">Total</th></tr></thead>
                <tbody>
                    @foreach ($g4['quarters'] as $q)
                        <tr>
                            <td>{{ $q['period']->label() }}</td>
                            <td class="r">{{ $money($q['outward']['value']) }}</td>
                            <td class="r">{{ $money($q['payable']['igst']) }}</td>
                            <td class="r">{{ $money($q['payable']['cgst']) }}</td>
                            <td class="r">{{ $money($q['payable']['sgst']) }}</td>
                            <td class="r">{{ $money($q['payable']['total']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Year</td>
                        <td class="r">{{ $money($g4['total']['value']) }}</td>
                        <td class="r">{{ $money($g4['total']['igst']) }}</td>
                        <td class="r">{{ $money($g4['total']['cgst']) }}</td>
                        <td class="r">{{ $money($g4['total']['sgst']) }}</td>
                        <td class="r">{{ $money($g4['total']['total']) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    <div class="footer">Amounts in ₹. Check these figures against the system computed return on the GST portal before you file.</div>
</body>
</html>
