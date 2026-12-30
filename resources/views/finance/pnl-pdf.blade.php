<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Profit and loss {{ $periodStart->format('d M Y') }} to {{ $periodEnd->format('d M Y') }}</title>
    @php
        $m = fn ($v) => ((float) $v < 0 ? '-' : '') . inr_col(abs((float) $v));
        $hasStock = (float) $stock['opening'] > 0 || (float) $stock['closing'] > 0;
        $debitTotal = (float) $stock['opening'] + (float) $expense['taxable'] + max(0, (float) $netProfit);
        $creditTotal = (float) $revenue['taxable'] + (float) $revenue['other_income'] + (float) $stock['closing'] + max(0, -(float) $netProfit);
    @endphp
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .co { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; }
        .co .name { font-size: 15px; font-weight: bold; }
        .title { text-align: center; font-size: 13px; font-weight: bold; letter-spacing: 2px; margin: 8px 0 2px; }
        .sub { text-align: center; font-size: 9.5px; color: #555; margin-bottom: 12px; }
        .ac td { padding: 5px 8px; border-bottom: 1px solid #e5e5e5; }
        .ac th { padding: 6px 8px; background: #f0f0f0; text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #999; }
        .ac th.r { text-align: right; }
        .r { text-align: right; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .indent td:first-child { padding-left: 22px; color: #444; }
        .sum td { font-weight: bold; border-top: 1px solid #111; }
        .result td { font-weight: bold; font-size: 12px; border-top: 2px solid #111; border-bottom: 2px solid #111; background: #f5f5f5; }
        .box { margin-top: 14px; }
        .box h3 { font-size: 10px; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 4px; color: #555; }
        .note { margin-top: 14px; font-size: 8.5px; color: #666; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="co">
        <div class="name">{{ $company->name }}</div>
        <div>{{ collect([$company->address_line1, $company->city, $company->state?->name])->filter()->implode(', ') }}</div>
        @if ($company->gstin)<div>GSTIN: {{ $company->gstin }}</div>@endif
    </div>
    <div class="title">PROFIT AND LOSS STATEMENT</div>
    <div class="sub">{{ $periodStart->format('d M Y') }} to {{ $periodEnd->format('d M Y') }} · Amounts in Rs., before GST</div>

    <table class="ac">
        <thead><tr><th>Particulars</th><th class="r" style="width: 28%;">Amount</th></tr></thead>
        <tbody>
            <tr><td><strong>Sales</strong> (taxable value, net of credit notes)</td><td class="r mono">{{ $m($revenue['taxable']) }}</td></tr>
            @if ((float) $revenue['other_income'] > 0)<tr><td>Add: other income (interest, incentives and similar)</td><td class="r mono">{{ $m($revenue['other_income']) }}</td></tr>@endif
            @if ($hasStock)
                <tr><td>Add: closing stock</td><td class="r mono">{{ $m($stock['closing']) }}</td></tr>
                <tr><td>Less: opening stock</td><td class="r mono">{{ $m($stock['opening']) }}</td></tr>
                @if ((float) $stock['added'] > 0)
                    <tr><td>Less: stock added by a count (already on hand, not bought in the period)</td><td class="r mono">{{ $m($stock['added']) }}</td></tr>
                @endif
            @endif
            <tr><td><strong>Expenses</strong> (purchases and other costs; GST that cannot be claimed included)</td><td class="r mono"></td></tr>
            @forelse ($byCategory as $c)
                <tr class="indent"><td>{{ $c['label'] }}</td><td class="r mono">{{ $m($c['total']) }}</td></tr>
            @empty
                <tr class="indent"><td>No expenses in this period</td><td class="r mono">0.00</td></tr>
            @endforelse
            <tr class="sum"><td>Total expenses</td><td class="r mono">{{ $m($expense['taxable']) }}</td></tr>
            <tr class="result"><td>{{ $netProfit >= 0 ? 'Net profit' : 'Net loss' }}</td><td class="r mono">{{ $m($netProfit) }}</td></tr>
            <tr><td>Margin on sales</td><td class="r mono">{{ number_format((float) $margin, 2) }}%</td></tr>
        </tbody>
    </table>

    <div class="box">
        <h3>GST for the period</h3>
        <table class="ac">
            <tr><td>GST collected on sales (net of credit notes)</td><td class="r mono" style="width: 28%;">{{ $m($revenue['gst_collected']) }}</td></tr>
            @if (abs((float) $revenue['gst_on_advances']) >= 0.01)<tr><td>GST on advances received (less adjusted and refunded)</td><td class="r mono">{{ $m($revenue['gst_on_advances']) }}</td></tr>@endif
            @if ((float) $rcmTax > 0)<tr><td>Reverse charge tax on purchases</td><td class="r mono">{{ $m($rcmTax) }}</td></tr>@endif
            <tr><td>Input tax credit on purchases and expenses</td><td class="r mono">{{ $m($expense['gst_itc']) }}</td></tr>
            @if (abs((float) $itcReversedRule37) >= 0.01)<tr><td>Credit reversed under Rule 37 (suppliers unpaid after 180 days)</td><td class="r mono">{{ $m($itcReversedRule37) }}</td></tr>@endif
            @if ($expense['itc_reversed'] > 0)<tr><td>Credit reversed under Rules 42 and 43 (exempt supplies)</td><td class="r mono">{{ $m($expense['itc_reversed']) }}</td></tr>@endif
            @if ($expense['composition_tax'] > 0)<tr><td>Composition tax on turnover</td><td class="r mono">{{ $m($expense['composition_tax']) }}</td></tr>@endif
            <tr class="sum"><td>Net GST ({{ $company->composition_dealer ? 'paid with CMP-08' : 'before set-off in GSTR-3B' }})</td><td class="r mono">{{ $m($gstPayable) }}</td></tr>
        </table>
    </div>

    <div class="box">
        <h3>Cash in the period</h3>
        <table class="ac">
            <tr><td>Money received from customers (receipts, advances and old dues, after TDS)</td><td class="r mono" style="width: 28%;">{{ $m($revenue['cash_in']) }}</td></tr>
            @if ((float) $revenue['other_cash_in'] > 0)<tr><td>Other money received (income, capital, loans, refunds)</td><td class="r mono">{{ $m($revenue['other_cash_in']) }}</td></tr>@endif
            <tr><td>Money paid for purchases and expenses</td><td class="r mono">{{ $m($expense['cash_out']) }}</td></tr>
            <tr class="sum"><td>Net cash</td><td class="r mono">{{ $m($cashInHand) }}</td></tr>
        </table>
    </div>

    <div class="note">
        Sales are issued invoices dated in the period, less credit notes dated in it. Purchases count when booked;
        stock still on hand is valued at weighted average purchase cost, and items with no known cost are left out.
        Depreciation, owner's drawings and income tax are not part of this statement.
        Generated on {{ now('Asia/Kolkata')->format('d M Y, h:i A') }} from Apna Invoice.
    </div>
</body>
</html>
