<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    @php
        $company = $bill->company;
        $vendor = $bill->vendor;
        $number = 'PV-' . str_pad((string) $payment->id, 5, '0', STR_PAD_LEFT);
    @endphp
    <title>Payment voucher {{ $number }}</title>
    <style>
        @page { size: A5 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .head td { vertical-align: top; }
        .co { font-size: 13px; font-weight: bold; }
        .title { font-size: 15px; font-weight: bold; letter-spacing: 2px; text-align: right; }
        .label { font-size: 8.5px; color: #777; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; }
        .box { border: 1px solid #ccc; margin-top: 10px; }
        .box td { padding: 6px 9px; border-bottom: 1px solid #e5e5e5; }
        .box td.k { width: 30%; color: #666; background: #f7f7f7; }
        .amount { font-size: 15px; font-weight: bold; font-family: DejaVu Sans Mono, monospace; }
        .sign td { padding-top: 34px; font-size: 9.5px; color: #555; }
        .sign span { display: inline-block; border-top: 1px solid #777; padding-top: 3px; min-width: 150px; text-align: center; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <div class="co">{{ $company->name }}</div>
                <div>{{ collect([$company->address_line1, $company->city, $company->state?->name])->filter()->implode(', ') }}</div>
                @if ($company->gstin)<div>GSTIN: {{ $company->gstin }}</div>@endif
            </td>
            <td>
                <div class="title">PAYMENT VOUCHER</div>
                <div style="text-align: right; margin-top: 3px;">No. <strong>{{ $number }}</strong> · {{ $payment->paid_on->format('d M Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="box">
        <tr><td class="k">Paid to</td><td><strong>{{ $vendor->name }}</strong>@if ($vendor->gstin) · GSTIN {{ $vendor->gstin }}@endif</td></tr>
        <tr><td class="k">Amount</td><td class="amount">Rs. {{ inr($payment->amount) }}</td></tr>
        <tr><td class="k">In words</td><td>{{ $amountInWords }}</td></tr>
        <tr><td class="k">Against</td><td>Purchase invoice {{ $bill->bill_number }} dated {{ $bill->bill_date->format('d M Y') }} for Rs. {{ inr($bill->grand_total) }}</td></tr>
        <tr><td class="k">Mode</td><td>{{ config('payment_methods.methods.' . $payment->method . '.label', ucfirst((string) $payment->method)) }}@if ($payment->reference_number) · Ref. {{ $payment->reference_number }}@endif</td></tr>
        @if ($payment->notes)<tr><td class="k">Notes</td><td>{{ $payment->notes }}</td></tr>@endif
    </table>

    <table class="sign">
        <tr>
            <td><span>Received by</span></td>
            <td style="text-align: right;"><span>For {{ $company->name }}</span></td>
        </tr>
    </table>
</body>
</html>
