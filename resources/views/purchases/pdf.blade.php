<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Purchase invoice {{ $bill->bill_number }}</title>
    @php
        $company = $bill->company;
        $vendor = $bill->vendor;
        $money = fn ($v) => inr($v);
        $paid = (float) $bill->paid_amount;
        $rows = $bill->items->sortBy('sort_order')->values();
    @endphp
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; margin: 0; }
        .doc-title { text-align: center; font-size: 18px; font-weight: bold; letter-spacing: 2px; padding-bottom: 5px; border-bottom: 2px solid #111; }
        .doc-sub { text-align: center; font-size: 9.5px; color: #555; margin: 4px 0 12px; }
        table { border-collapse: collapse; }
        .parties { width: 100%; margin-bottom: 12px; }
        .parties td { vertical-align: top; width: 50%; padding: 8px 10px; border: 1px solid #ccc; }
        .label { font-size: 8.5px; color: #777; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; margin-bottom: 2px; }
        .name { font-size: 12px; font-weight: bold; }
        .meta { width: 100%; margin-bottom: 12px; }
        .meta td { padding: 4px 8px; border: 1px solid #ddd; font-size: 10px; }
        .meta td.k { color: #666; background: #f7f7f7; width: 18%; }
        .items { width: 100%; margin-bottom: 10px; }
        .items th { background: #f0f0f0; padding: 5px; font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.4px; border-bottom: 1px solid #999; text-align: left; }
        .items th.r { text-align: right; }
        .items td { padding: 5px; border-bottom: 1px solid #e5e5e5; font-size: 9.5px; vertical-align: top; }
        .r { text-align: right; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .totals { width: 46%; margin-left: auto; }
        .totals td { padding: 4px 8px; font-size: 10px; }
        .totals tr.grand td { border-top: 2px solid #111; border-bottom: 2px solid #111; font-size: 12.5px; font-weight: bold; background: #f5f5f5; }
        .words { padding: 7px 10px; border: 1px solid #ddd; background: #fafafa; margin: 10px 0; }
        .note { margin-top: 8px; padding: 6px 8px; border-left: 3px solid #888; background: #f7f7f7; font-size: 9px; color: #444; }
        .footer { margin-top: 18px; padding-top: 5px; border-top: 1px solid #ddd; text-align: center; font-size: 8px; color: #888; }
    </style>
</head>
<body>
    <div class="doc-title">PURCHASE INVOICE</div>
    <div class="doc-sub">Supplier's invoice as recorded in the books of {{ $company->name }}</div>

    <table class="parties">
        <tr>
            <td>
                <div class="label">Supplier</div>
                <div class="name">{{ $vendor->name }}</div>
                @if ($vendor->address_line1)<div>{{ $vendor->address_line1 }}</div>@endif
                @if ($vendor->address_line2)<div>{{ $vendor->address_line2 }}</div>@endif
                <div>{{ collect([$vendor->city, $vendor->state?->name])->filter()->implode(', ') }}{{ $vendor->postal_code ? ' - ' . $vendor->postal_code : '' }}</div>
                @if ($vendor->gstin)<div style="margin-top: 3px;">GSTIN: <strong>{{ $vendor->gstin }}</strong></div>@else<div style="margin-top: 3px; color: #777;">Unregistered supplier</div>@endif
            </td>
            <td>
                <div class="label">Bought by</div>
                <div class="name">{{ $company->name }}</div>
                @if ($company->address_line1)<div>{{ $company->address_line1 }}</div>@endif
                <div>{{ collect([$company->city, $company->state?->name])->filter()->implode(', ') }}{{ $company->postal_code ? ' - ' . $company->postal_code : '' }}</div>
                @if ($company->gstin)<div style="margin-top: 3px;">GSTIN: <strong>{{ $company->gstin }}</strong></div>@endif
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td class="k">Invoice no.</td><td class="mono">{{ $bill->bill_number }}</td>
            <td class="k">Invoice date</td><td>{{ $bill->bill_date->format('d M Y') }}</td>
        </tr>
        <tr>
            <td class="k">Supply</td><td>{{ $bill->is_interstate ? 'Inter-state (IGST)' : 'Intra-state (CGST + SGST)' }}{{ $bill->reverse_charge ? ', reverse charge' : '' }}</td>
            <td class="k">Due date</td><td>{{ $bill->due_date?->format('d M Y') ?? '-' }}</td>
        </tr>
        <tr>
            <td class="k">Input tax credit</td><td>{{ $bill->itc_eligible ? 'Eligible' : 'Not eligible (Section 17(5) or not claimed)' }}</td>
            <td class="k">Booked on</td><td>{{ ($bill->booked_on ?? $bill->bill_date)->format('d M Y') }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th>Description</th>
                <th>HSN/SAC</th>
                <th class="r">Qty</th>
                <th class="r">Rate</th>
                <th class="r">Taxable</th>
                <th class="r">GST %</th>
                <th class="r">Tax</th>
                <th class="r">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="mono">{{ $item->hsn_sac ?: '-' }}</td>
                    <td class="r mono">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }} {{ $item->unit }}</td>
                    <td class="r mono">{{ $money($item->rate) }}</td>
                    <td class="r mono">{{ $money($item->amount) }}</td>
                    <td class="r">{{ rtrim(rtrim(number_format((float) $item->gst_rate, 2, '.', ''), '0'), '.') }}</td>
                    <td class="r mono">{{ $money((float) $item->cgst_amount + (float) $item->sgst_amount + (float) $item->igst_amount) }}</td>
                    <td class="r mono">{{ $money($item->total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Taxable value</td><td class="r mono">Rs. {{ $money($bill->subtotal) }}</td></tr>
        @if ($bill->is_interstate)
            <tr><td>IGST</td><td class="r mono">Rs. {{ $money($bill->total_igst) }}</td></tr>
        @else
            <tr><td>CGST</td><td class="r mono">Rs. {{ $money($bill->total_cgst) }}</td></tr>
            <tr><td>SGST / UTGST</td><td class="r mono">Rs. {{ $money($bill->total_sgst) }}</td></tr>
        @endif
        @if ((float) $bill->round_off != 0)
            <tr><td>Round off</td><td class="r mono">Rs. {{ $money($bill->round_off) }}</td></tr>
        @endif
        <tr class="grand"><td>Invoice total</td><td class="r mono">Rs. {{ $money($bill->grand_total) }}</td></tr>
        <tr><td>Paid</td><td class="r mono">Rs. {{ $money($paid) }}</td></tr>
        <tr><td><strong>Balance</strong></td><td class="r mono"><strong>Rs. {{ $money($bill->balance) }}</strong></td></tr>
    </table>

    <div class="words"><span class="label">Amount in words</span><br>{{ $amountInWords }}</div>

    @if ($bill->reverse_charge)
        <div class="note">Reverse charge: the tax is paid by {{ $company->name }} in cash in GSTR-3B Table 3.1(d), not to the supplier.</div>
    @endif

    @if ($bill->payments->isNotEmpty())
        <table class="items" style="margin-top: 12px;">
            <thead><tr><th>Payment</th><th>Date</th><th>Mode</th><th>Reference</th><th class="r">Amount</th></tr></thead>
            <tbody>
                @foreach ($bill->payments as $p)
                    <tr>
                        <td class="mono">PV-{{ str_pad((string) $p->id, 5, '0', STR_PAD_LEFT) }}</td>
                        <td>{{ $p->paid_on->format('d M Y') }}</td>
                        <td>{{ config('payment_methods.methods.' . $p->method . '.label', ucfirst((string) $p->method)) }}</td>
                        <td>{{ $p->reference_number ?: '-' }}</td>
                        <td class="r mono">Rs. {{ $money($p->amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($bill->notes)
        <div class="note"><strong>Notes:</strong> {{ $bill->notes }}</div>
    @endif

    <div class="footer">Recorded in Apna Invoice by {{ $company->name }} on {{ now()->format('d M Y') }}. The supplier's own invoice is the tax document for input tax credit (Rule 36).</div>
</body>
</html>
