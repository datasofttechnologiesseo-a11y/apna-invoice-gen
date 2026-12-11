@php
    // Refund voucher, Rule 51 CGST Rules: supplier and recipient, a serial
    // number unique in the year (up to 16 characters), date, the number and
    // date of the receipt voucher, description, amount refunded, rate and tax
    // by head, reverse charge, and the supplier's signature.
    $c = $advance->company;
    $cust = $advance->customer;
    $pos = $advance->placeOfSupply;
    $amountInWords = \App\Support\NumberToWords::indianRupees((float) $refund->amount, 'INR');
    $rate = 0 + (float) $advance->gst_rate;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Refund voucher {{ $refund->voucher_number }}</title>
<style>
    @page { size: A4; margin: 16mm 14mm; }
    * { box-sizing: border-box; }
    body { font-family: DejaVu Sans, Helvetica, sans-serif; color: #111; font-size: 12px; line-height: 1.5; margin: 0; }
    .muted { color: #666; }
    .small { font-size: 10px; }
    .xs { font-size: 9px; }
    h1.title { font-size: 20px; font-weight: 700; letter-spacing: 1px; margin: 0; }
    h2.company { font-size: 18px; font-weight: 700; margin: 0 0 4px; }
    .hr { border: 0; border-top: 2px solid #111; margin: 10px 0; }
    .row { display: table; width: 100%; table-layout: fixed; }
    .col { display: table-cell; vertical-align: top; }
    .right { text-align: right; }
    table.meta td { padding: 3px 0; }
    .amount-box { margin: 18px 0; padding: 14px 18px; border: 2px solid #111; border-radius: 4px; }
    .amount-big { font-size: 24px; font-weight: 700; }
    table.kv { width: 100%; border-collapse: collapse; }
    table.kv th, table.kv td { padding: 6px 8px; text-align: left; font-size: 12px; }
    table.kv tr { border-bottom: 1px solid #e5e5e5; }
    table.kv th { background: #f7f7f7; width: 36%; font-weight: bold; color: #333; }
    table.tax { width: 100%; border-collapse: collapse; margin-top: 12px; }
    table.tax th, table.tax td { border: 1px solid #ccc; padding: 6px 8px; font-size: 11px; }
    table.tax th { background: #f7f7f7; }
    .num { text-align: right; font-family: DejaVu Sans Mono, monospace; }
    .footer { margin-top: 28px; display: table; width: 100%; }
</style>
</head>
<body>

<div class="row">
    <div class="col" style="width: 62%;">
        @include('partials.pdf-logo', ['c' => $c])
        <h2 class="company">{{ $c->name }}</h2>
        <div class="small muted">
            {{ $c->address_line1 }}@if ($c->address_line2), {{ $c->address_line2 }}@endif<br>
            {{ $c->city }}{{ $c->city && $c->state?->name ? ', ' : '' }}{{ $c->state?->name }} {{ $c->postal_code }}
            @if ($c->phone) &middot; {{ $c->phone }} @endif
            @if ($c->email) &middot; {{ $c->email }} @endif
        </div>
        <div class="small" style="margin-top: 2px;">
            @if ($c->gstin)<strong>GSTIN:</strong> {{ $c->gstin }}@endif
            @if ($c->state) &middot; <strong>State:</strong> {{ $c->state->name }} ({{ $c->state->gst_code }})@endif
        </div>
    </div>
    <div class="col right" style="width: 38%;">
        <h1 class="title">REFUND VOUCHER</h1>
        <div class="xs muted">Advance refunded, Rule 51 CGST Rules</div>
        <table class="meta right" style="width: 100%; margin-top: 6px;">
            <tr><td class="muted small">Voucher no.</td><td><strong>{{ $refund->voucher_number }}</strong></td></tr>
            <tr><td class="muted small">Date</td><td>{{ $refund->refunded_on->format('d M Y') }}</td></tr>
            <tr><td class="muted small">Receipt voucher</td><td>{{ $advance->voucher_number }}, {{ $advance->received_on->format('d M Y') }}</td></tr>
        </table>
    </div>
</div>

<hr class="hr">

<div class="xs muted" style="text-transform: uppercase; letter-spacing: 1px;">Refunded to</div>
<div style="font-size: 14px; font-weight: 700; margin-top: 4px;">{{ $cust->name }}</div>
<div class="small muted">
    @if ($cust->address_line1){{ $cust->address_line1 }}<br>@endif
    @if ($cust->address_line2){{ $cust->address_line2 }}<br>@endif
    {{ $cust->city }}{{ $cust->city && $cust->state?->name ? ', ' : '' }}{{ $cust->state?->name }} {{ $cust->postal_code }}
</div>
<div class="small" style="margin-top: 2px;">
    @if ($cust->gstin)<strong>GSTIN:</strong> {{ $cust->gstin }}@else Unregistered @endif
</div>

<div class="amount-box">
    <div class="xs muted" style="text-transform: uppercase; letter-spacing: 1px;">Amount refunded</div>
    <div class="amount-big">&#8377; {{ inr($refund->amount) }}</div>
    <div class="small muted" style="margin-top: 4px;">{{ $amountInWords }}</div>
</div>

<table class="kv">
    <tr><th>Description</th><td>{{ $advance->description ?: ($advance->isServices() ? 'Advance for services' : 'Advance for goods') }}</td></tr>
    <tr><th>Place of supply</th><td>{{ $pos ? $pos->name . ' (' . $pos->gst_code . ')' : 'Not known' }}</td></tr>
    <tr><th>Tax payable on reverse charge</th><td>No</td></tr>
    <tr><th>Paid by</th><td>{{ $refund->methodLabel() }}@if ($refund->reference_number) &middot; {{ $refund->reference_number }}@endif</td></tr>
    @if ($refund->reason)<tr><th>Reason</th><td>{{ $refund->reason }}</td></tr>@endif
</table>

@if ($advance->isServices() && $refund->totalTax() > 0)
    <table class="tax">
        <thead>
            <tr>
                <th style="text-align: left;">Value refunded</th>
                <th>Rate</th>
                @if ($advance->is_interstate)
                    <th class="num">IGST</th>
                @else
                    <th class="num">CGST</th>
                    <th class="num">{{ $advance->stateTaxLabel() }}</th>
                @endif
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="num" style="text-align: left;">&#8377; {{ inr($refund->taxable_value) }}</td>
                <td style="text-align: center;">{{ $rate }}%</td>
                @if ($advance->is_interstate)
                    <td class="num">&#8377; {{ inr($refund->igst) }}</td>
                @else
                    <td class="num">&#8377; {{ inr($refund->cgst) }} ({{ $rate / 2 }}%)</td>
                    <td class="num">&#8377; {{ inr($refund->sgst) }} ({{ $rate / 2 }}%)</td>
                @endif
                <td class="num">&#8377; {{ inr($refund->amount) }}</td>
            </tr>
        </tbody>
    </table>
    <div class="xs muted" style="margin-top: 4px;">The GST paid on this part of the advance is taken back in GSTR-1 (Table 11).</div>
@elseif ($advance->isServices())
    <div class="small muted" style="margin-top: 12px;">No GST was charged on this advance.</div>
@else
    <div class="small muted" style="margin-top: 12px;">Advance for goods: no GST was payable on it (Notification 66/2017-Central Tax).</div>
@endif


<div class="footer">
    <div class="col" style="width: 60%;">
        <div class="xs muted">Issued via {{ config('app.name', 'Apna Invoice') }} &middot; This is a computer-generated voucher.</div>
    </div>
    <div class="col right" style="width: 40%;">
        @include('partials.pdf-signatory', ['c' => $c])
    </div>
</div>

</body>
</html>
