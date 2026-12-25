<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Vendor ledger {{ $vendor->name }}</title>
    @php
        $crDr = fn ($v) => inr_col(abs($v)) . ($v > 0.004 ? ' Cr' : ($v < -0.004 ? ' Dr' : ''));
        $abroad = in_array((string) $vendor->state?->gst_code, ['96', '97'], true);
        $place = trim(collect([$vendor->city, $abroad ? ($vendor->country ?: null) : $vendor->state?->name])->filter()->implode(', ') . ($vendor->postal_code ? ' ' . $vendor->postal_code : ''));
    @endphp
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .co { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; }
        .co .name { font-size: 15px; font-weight: bold; }
        .title { text-align: center; font-size: 13px; font-weight: bold; letter-spacing: 2px; margin: 8px 0 2px; }
        .sub { text-align: center; font-size: 9.5px; color: #555; margin-bottom: 10px; }
        .parties td { vertical-align: top; width: 50%; padding: 7px 9px; border: 1px solid #ccc; }
        .label { font-size: 8px; color: #777; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; margin-bottom: 2px; }
        .entries { margin-top: 10px; }
        .entries th { background: #f0f0f0; padding: 5px; font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.4px; border-bottom: 1px solid #999; text-align: left; }
        .entries th.r { text-align: right; }
        .entries td { padding: 4px 5px; border-bottom: 1px solid #e5e5e5; font-size: 9.5px; }
        .r { text-align: right; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .entries tr.opening td { background: #fafafa; font-style: italic; }
        .entries tfoot td { border-top: 2px solid #111; border-bottom: 2px solid #111; font-weight: bold; background: #f5f5f5; }
        .summary { margin-top: 10px; width: 55%; margin-left: auto; }
        .summary td { padding: 3px 8px; font-size: 10px; }
        .summary tr.close td { border-top: 1px solid #111; font-weight: bold; font-size: 11px; }
        .foot { margin-top: 18px; font-size: 8.5px; color: #666; }
    </style>
</head>
<body>
    <div class="co">
        <div class="name">{{ $company->name }}</div>
        <div>{{ collect([$company->address_line1, $company->city, $company->state?->name])->filter()->implode(', ') }}</div>
        @if ($company->gstin)<div>GSTIN: {{ $company->gstin }}</div>@endif
    </div>
    <div class="title">VENDOR LEDGER</div>
    <div class="sub">
        @if ($from)
            {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}
        @else
            All transactions up to {{ now('Asia/Kolkata')->format('d M Y') }}
        @endif
    </div>

    <table class="parties">
        <tr>
            <td>
                <div class="label">Vendor</div>
                <div style="font-weight: bold; font-size: 11.5px;">{{ $vendor->name }}</div>
                @if ($vendor->address_line1)<div>{{ $vendor->address_line1 }}</div>@endif
                @if ($vendor->address_line2)<div>{{ $vendor->address_line2 }}</div>@endif
                @if ($place !== '')<div>{{ $place }}</div>@endif
                @if ($vendor->gstin)<div>GSTIN: {{ $vendor->gstin }}</div>@endif
            </td>
            <td>
                <div class="label">Balance</div>
                <div style="font-weight: bold; font-size: 14px;" class="mono">₹{{ $crDr($totals['closing']) }}</div>
                <div style="color: #555; margin-top: 2px;">
                    {{ $totals['closing'] > 0.004 ? 'Payable to the vendor' : ($totals['closing'] < -0.004 ? 'Due from the vendor (advance or refund)' : 'Nothing due') }}
                    as on {{ ($to ?? now('Asia/Kolkata'))->format('d M Y') }}
                </div>
            </td>
        </tr>
    </table>

    <table class="entries">
        <thead>
            <tr>
                <th style="width: 13%;">Date</th>
                <th style="width: 17%;">Reference</th>
                <th>Particulars</th>
                <th class="r">Debit</th>
                <th class="r">Credit</th>
                <th class="r">Balance</th>
            </tr>
        </thead>
        <tbody>
            @if ($from)
                <tr class="opening">
                    <td>{{ $from->format('d M Y') }}</td>
                    <td></td>
                    <td>Opening balance</td>
                    <td class="r mono"></td>
                    <td class="r mono"></td>
                    <td class="r mono">{{ $crDr($totals['opening']) }}</td>
                </tr>
            @endif
            @forelse ($entries as $e)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($e['date'])->format('d M Y') }}</td>
                    <td class="mono">{{ $e['ref'] }}</td>
                    <td>{{ $e['particulars'] }}</td>
                    <td class="r mono">{{ $e['debit'] > 0 ? inr_col($e['debit']) : '' }}</td>
                    <td class="r mono">{{ $e['credit'] > 0 ? inr_col($e['credit']) : '' }}</td>
                    <td class="r mono">{{ $crDr($e['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align: center; padding: 16px; color: #777;">No transactions in this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Closing balance</td>
                <td class="r mono">{{ inr_col($totals['debits']) }}</td>
                <td class="r mono">{{ inr_col($totals['credits']) }}</td>
                <td class="r mono">{{ $crDr($totals['closing']) }}</td>
            </tr>
        </tfoot>
    </table>

    <table class="summary">
        @if ($from)<tr><td>Opening balance</td><td class="r mono">{{ $crDr($totals['opening']) }}</td></tr>@endif
        <tr><td>Purchase invoices</td><td class="r mono">{{ inr_col($totals['billed']) }}</td></tr>
        @if ($totals['debit_notes'] > 0)<tr><td>Debit notes</td><td class="r mono">{{ inr_col($totals['debit_notes']) }}</td></tr>@endif
        <tr><td>Paid</td><td class="r mono">{{ inr_col($totals['paid']) }}</td></tr>
        <tr><td>Credit notes</td><td class="r mono">{{ inr_col($totals['credit_notes']) }}</td></tr>
        <tr class="close"><td>Closing balance</td><td class="r mono">{{ $crDr($totals['closing']) }}</td></tr>
    </table>

    <div class="foot">
        Cr: amount we owe the vendor. Dr: amount the vendor owes us. E&amp;OE.
        <br>Generated on {{ now('Asia/Kolkata')->format('d M Y, h:i A') }} by {{ $company->name }}.
    </div>
</body>
</html>
