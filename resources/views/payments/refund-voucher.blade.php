@php
    // Money paid back to a customer against an invoice: what a credit note
    // (or an overpayment) left owing to them. Stored as a negative payment.
    $c = $payment->invoice->company;
    $cust = $payment->invoice->billedCustomer() ?? $payment->invoice->customer;
    $inv = $payment->invoice;
    $amount = abs((float) $payment->amount);
    $methodLabel = config('payment_methods.methods.' . $payment->method . '.label', ucfirst((string) $payment->method));
    $amountInWords = \App\Support\NumberToWords::indianRupees($amount, 'INR');
    $notes = $inv->creditNotes()->orderBy('credit_note_date')->get();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Refund voucher {{ $payment->receipt_number }}</title>
<style>
    @page { size: A4; margin: 16mm 14mm; }
    * { box-sizing: border-box; }
    body { font-family: DejaVu Sans, Helvetica, sans-serif; color: #111; font-size: 12px; line-height: 1.5; margin: 0; }
    .muted { color: #666; }
    .small { font-size: 10px; }
    .xs { font-size: 9px; }
    h1.title { font-size: 20px; font-weight: 700; letter-spacing: 2px; margin: 0; }
    h2.company { font-size: 18px; font-weight: 700; margin: 0 0 4px; }
    .hr { border: 0; border-top: 2px solid #111; margin: 10px 0; }
    .row { display: table; width: 100%; table-layout: fixed; }
    .col { display: table-cell; vertical-align: top; }
    .right { text-align: right; }
    table.meta td { padding: 3px 0; }
    .amount-box { margin: 18px 0; padding: 14px 18px; border: 2px solid #111; border-radius: 4px; }
    .amount-big { font-size: 26px; font-weight: 700; }
    table.kv { width: 100%; border-collapse: collapse; }
    table.kv th, table.kv td { padding: 6px 8px; text-align: left; font-size: 12px; }
    table.kv tr { border-bottom: 1px solid #e5e5e5; }
    table.kv th { background: #f7f7f7; width: 32%; font-weight: bold; color: #333; }
    .footer { margin-top: 28px; display: table; width: 100%; }
    .footer .col { padding-top: 50px; }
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
        </div>
        @if ($c->gstin)<div class="small" style="margin-top: 2px;"><strong>GSTIN:</strong> {{ $c->gstin }}</div>@endif
    </div>
    <div class="col right" style="width: 38%;">
        <h1 class="title">REFUND VOUCHER</h1>
        <table class="meta right" style="width: 100%; margin-top: 6px;">
            <tr><td class="muted small">Voucher no.</td><td><strong>{{ $payment->receipt_number }}</strong></td></tr>
            <tr><td class="muted small">Date</td><td>{{ $payment->received_at?->format('d M Y') }}</td></tr>
            <tr><td class="muted small">Against invoice</td><td>{{ $inv->invoice_number }}</td></tr>
        </table>
    </div>
</div>

<hr class="hr">

<div class="xs muted" style="text-transform: uppercase; letter-spacing: 1px;">Paid to</div>
<div style="font-size: 14px; font-weight: 700; margin-top: 4px;">{{ $cust?->name }}</div>
<div class="small muted">
    @if ($cust?->address_line1){{ $cust->address_line1 }}<br>@endif
    {{ $cust?->city }}{{ $cust?->city && $cust?->state?->name ? ', ' : '' }}{{ $cust?->state?->name }}
</div>
@if ($cust?->gstin)<div class="small"><strong>GSTIN:</strong> {{ $cust->gstin }}</div>@endif

<div class="amount-box">
    <div class="xs muted" style="text-transform: uppercase; letter-spacing: 1px;">Amount refunded</div>
    <div class="amount-big">&#8377; {{ inr($amount) }}</div>
    <div class="small muted">{{ $amountInWords }}</div>
</div>

<table class="kv">
    <tr><th>Invoice</th><td>{{ $inv->invoice_number }} dated {{ $inv->invoice_date?->format('d M Y') }} for &#8377; {{ inr($inv->grand_total) }}</td></tr>
    @foreach ($notes as $cn)
        <tr><th>Credit note</th><td>{{ $cn->credit_note_number }} dated {{ $cn->credit_note_date?->format('d M Y') }} for &#8377; {{ inr($cn->amount) }}</td></tr>
    @endforeach
    <tr><th>Paid by</th><td>{{ $methodLabel }}</td></tr>
    @if ($payment->reference_number)
        <tr><th>Reference</th><td style="font-family: DejaVu Sans Mono, monospace;">{{ $payment->reference_number }}</td></tr>
    @endif
    @if ($payment->notes)
        <tr><th>Notes</th><td>{{ $payment->notes }}</td></tr>
    @endif
</table>

<div class="footer">
    <div class="col" style="width: 50%;">
        <div class="sign" style="border-top: 1px solid #111; padding-top: 4px; font-size: 10px; width: 80%;">Received by (customer)</div>
    </div>
    <div class="col right" style="width: 50%;">
        @include('partials.pdf-signatory', ['c' => $c])
    </div>
</div>
<div class="xs muted" style="margin-top: 14px;">Issued via {{ config('app.name', 'Apna Invoice') }} &middot; This is a computer-generated voucher.</div>

</body>
</html>
