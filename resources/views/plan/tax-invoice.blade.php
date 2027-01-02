@php
    $credit ??= false;
    $b = $payment->billing;
    [$seller, $buyer, $tax] = [$b['seller'], $b['buyer'], $b['tax']];
    $money = fn ($n) => number_format((float) $n, 2);
    $half = rtrim(rtrim(number_format($tax['rate'] / 2, 2), '0'), '.');
    // The discount of the yearly plan, already taken off the taxable value.
    $off = $credit ? 0 : round(($b['discount'] ?? 0) * 100 / (100 + $tax['rate']), 2);
    $lines = array_filter([
        'Price before discount' => $off > 0 ? $tax['taxable'] + $off : 0,
        "Less discount for {$payment->periodLabel()}" => $off,
        'Taxable value' => $tax['taxable'],
        "CGST {$half}%" => $tax['cgst'], "SGST {$half}%" => $tax['sgst'],
        'IGST ' . (0 + $tax['rate']) . '%' => $tax['igst'],
    ], fn ($n) => (float) $n > 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{{ $credit ? 'Credit note ' . $payment->credit_note_number : 'Tax invoice ' . $payment->invoice_number }}</title>
<style>
    @page { size: A4; margin: 15mm; }
    body { font-family: DejaVu Sans, sans-serif; color: #111; font-size: 11px; line-height: 1.5; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; text-align: left; }
    .muted { color: #444; }
    .right { text-align: right; }
    .box td { border: 1px solid #999; padding: 9px 10px; }
    .items th, .items td { border: 1px solid #999; padding: 8px 10px; }
    .items th { font-size: 10px; border-bottom: 2px solid #167c88; }
    .sum td { padding: 5px 10px; }
</style>
</head>
<body>
<table style="margin-bottom: 14px;">
    <tr>
        <td style="width: 62%;">
            <div style="font-size: 17px; font-weight: bold;">{{ $seller['name'] }}</div>
            <div class="muted">{{ $seller['address'] }}</div>
            <div>GSTIN <strong>{{ $seller['gstin'] }}</strong></div>
            <div class="muted">State: {{ $seller['state'] }} ({{ $seller['state_code'] }})</div>
            <div class="muted">{{ config('billing.email') }}</div>
        </td>
        <td class="right">
            <div style="font-size: 17px; font-weight: bold; color: #167c88;">{{ $credit ? 'Credit note' : 'Tax invoice' }}</div>
            <div class="muted">Original for recipient</div>
            <div>No. <strong>{{ $credit ? $payment->credit_note_number : $payment->invoice_number }}</strong></div>
            <div>Date <strong>{{ ($credit ? $payment->refunded_on : $payment->invoice_date)->format('d M Y') }}</strong></div>
            @if ($credit)<div class="muted">Against tax invoice {{ $payment->invoice_number }}<br>dated {{ $payment->invoice_date->format('d M Y') }}</div>@endif
        </td>
    </tr>
</table>

<table class="box">
    <tr>
        <td style="width: 58%;">
            <div class="muted">Bill to</div>
            <div style="font-size: 13px; font-weight: bold;">{{ $buyer['name'] }}</div>
            @if ($buyer['address'])<div>{{ $buyer['address'] }}</div>@endif
            <div>{{ $buyer['gstin'] ? 'GSTIN ' . $buyer['gstin'] : 'GSTIN not provided' }}</div>
        </td>
        <td>
            <div class="muted">Place of supply</div>
            <div><strong>{{ $buyer['state'] }} ({{ $buyer['state_code'] }})</strong></div>
            <div class="muted" style="margin-top: 5px;">Tax payable on reverse charge: No</div>
        </td>
    </tr>
</table>

<table class="items" style="margin-top: 14px;">
    <tr><th style="width: 6%;">No.</th><th>Description</th><th style="width: 13%;">SAC</th><th style="width: 10%;" class="right">Months</th><th class="right" style="width: 20%;">Taxable value (&#8377;)</th></tr>
    <tr>
        <td>1</td>
        <td><strong>Apna Invoice subscription, {{ $payment->periodLabel() }}</strong><br><span class="muted">{{ $payment->starts_on->format('d M Y') }} to {{ $payment->ends_on->format('d M Y') }}</span></td>
        <td>{{ $b['sac'] }}</td>
        <td class="right">{{ $payment->months }}</td>
        <td class="right">{{ $money($tax['taxable']) }}</td>
    </tr>
</table>

<table style="margin-top: 12px;">
    <tr>
        <td style="width: 54%; padding-right: 20px;">
            <div class="muted">Amount in words</div>
            <div>{{ \App\Support\NumberToWords::indianRupees((float) $payment->amount, 'INR') }}</div>
            <div class="muted" style="margin-top: 10px;">{{ match (true) { (bool) $payment->gateway_payment_id => 'Paid online. ' . $payment->paidWith(), (bool) $payment->upi_reference => 'Paid by UPI, reference ' . $payment->upi_reference, default => 'Paid by ' . strtolower($payment->paidWith()) } }}</div>
            @if ($credit)<div style="margin-top: 10px;">Reason: {{ $payment->refund_reason }}</div>@if ($payment->refund_reference)<div class="muted">Refund reference {{ $payment->refund_reference }}</div>@endif @endif
        </td>
        <td>
            <table class="sum">
                @foreach ($lines as $k => $v)
                    <tr><td class="muted">{{ $k }}</td><td class="right">{{ str_starts_with($k, 'Less') ? '- ' : '' }}{{ $money($v) }}</td></tr>
                @endforeach
                <tr>
                    <td style="border-top: 2px solid #167c88; font-size: 14px; font-weight: bold;">{{ $credit ? 'Total refunded' : 'Total paid' }}</td>
                    <td class="right" style="border-top: 2px solid #167c88; font-size: 14px; font-weight: bold; white-space: nowrap;">&#8377; {{ $money($payment->amount) }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<p class="muted" style="margin-top: 26px; border-top: 1px solid #ccc; padding-top: 10px;">This {{ $credit ? 'credit note' : 'invoice' }} is made by computer and needs no signature.</p>
</body>
</html>
