@php
    $rows = array_filter([
        'Plan' => 'Apna Invoice monthly subscription, ' . $payment->periodLabel(),
        'Period' => $payment->starts_on->format('d M Y') . ' to ' . $payment->ends_on->format('d M Y'),
        'Paid by' => match (true) { (bool) $payment->gateway_payment_id => $payment->methodLabel(), (bool) $payment->upi_reference => 'UPI', default => $payment->paidWith() },
        'Payment ID' => $payment->gateway_payment_id,
        'UPI reference number' => $payment->upi_reference,
        'Reported on' => $payment->upi_reference ? $payment->created_at->format('d M Y') : null,
        'Confirmed on' => $payment->reviewed_at?->format('d M Y'),
    ]);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Receipt {{ $payment->receiptNumber() }}</title>
<style>
    @page { size: A4; margin: 16mm 15mm; }
    body { font-family: DejaVu Sans, sans-serif; color: #111; font-size: 12px; line-height: 1.5; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; text-align: left; }
    .muted { color: #555; }
    .right { text-align: right; }
    .kv th, .kv td { padding: 8px 0; border-bottom: 1px solid #ddd; }
    .kv th { width: 38%; font-weight: normal; color: #555; }
    .amount { margin: 22px 0; padding: 14px 0; border-top: 2px solid #167c88; border-bottom: 2px solid #167c88; }
</style>
</head>
<body>
<table>
    <tr>
        <td style="width: 60%;">
            <div style="font-size: 18px; font-weight: bold;">{{ config('billing.payee') }}</div>
            <div class="muted">Apna Invoice, {{ config('billing.email') }}</div>
        </td>
        <td class="right">
            <div style="font-size: 18px; font-weight: bold; color: #167c88;">Payment receipt</div>
            <div>No. <strong>{{ $payment->receiptNumber() }}</strong></div>
            <div class="muted">{{ $payment->reviewed_at?->format('d M Y') }}</div>
        </td>
    </tr>
</table>

<div style="margin-top: 26px;">
    <div class="muted">Received from</div>
    <div style="font-size: 14px; font-weight: bold;">{{ $company?->name ?: $user?->name }}</div>
    @if ($company?->name && $user && $company->name !== $user->name)<div>{{ $user->name }}</div>@endif
    <div>{{ $user?->email }}</div>
    @if ($company?->gstin)<div>GSTIN {{ $company->gstin }}</div>@endif
</div>

<div class="amount">
    <table><tr>
        <td class="muted" style="padding-top: 7px;">Amount received<br>{{ \App\Support\NumberToWords::indianRupees((float) $payment->amount, 'INR') }}</td>
        <td class="right" style="font-size: 26px; font-weight: bold; white-space: nowrap;">&#8377; {{ inr($payment->amount) }}</td>
    </tr></table>
</div>

<table class="kv">
    @foreach ($rows as $k => $v)
        <tr><th>{{ $k }}</th><td>{{ $v }}</td></tr>
    @endforeach
</table>

<p class="muted" style="margin-top: 22px;">This receipt is made by computer and needs no signature. It confirms the payment and is not a tax invoice.</p>
</body>
</html>
