@php
    $invoice = $creditNote->invoice;
    $c = $invoice->company;
    // The recipient as printed on the invoice (snapshot), not as edited since.
    $cust = $invoice->billedCustomer() ?? $invoice->customer;
    $print = $print ?? true;
    $lines = $creditNote->lines();
    // Rule 53(1A): the rate of tax on what is credited. A note without lines
    // is spread over the invoice pro rata (as GSTR-1 reports it), so its
    // rates are the invoice's own, in proportion.
    // After a sales return the spread is over what each line still had
    // left when this note was issued (CreditNoteSplit::leftByLine), the
    // basis the note was split and reported on: a price cut after the 18%
    // goods came back is all 5%.
    $leftByLine = $lines->isEmpty() ? app(\App\Services\CreditNoteSplit::class)->leftByLine($invoice, $creditNote->id) : null;
    $baseByItem = collect($invoice->items ?? [])->mapWithKeys(fn ($i) => [$i->id => $leftByLine !== null ? max(0.0, (float) ($leftByLine[$i->id]['taxable_value'] ?? 0)) : (float) $i->amount]);
    $baseTotal = (float) $baseByItem->sum();
    $fraction = $baseTotal > 0 ? min(1.0, (float) $creditNote->taxable_value / $baseTotal) : 0.0;
    $rateRows = $lines->isNotEmpty()
        ? $lines->groupBy(fn ($l) => (string) (0 + (float) $l->gst_rate))->map(fn ($g) => round($g->sum(fn ($l) => (float) $l->taxable_value), 2))
        : collect($invoice->items ?? [])->filter(fn ($i) => $baseByItem[$i->id] > 0)->groupBy(fn ($i) => (string) (0 + (float) $i->gst_rate))->map(fn ($g) => round($g->sum(fn ($i) => $baseByItem[$i->id]) * $fraction, 2));
    // Palette - black/white for print-friendly PDF.
    $accent = $print ? '#111111' : '#78350f';
    $divider = $print ? '#cccccc' : '#e5e7eb';
    $muted = '#555555';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Credit Note {{ $creditNote->credit_note_number }}</title>
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; line-height: 1.45; }
        .page { padding: 10mm 11mm 8mm; border-top: 1px solid {{ $accent }}; }
        h1, h2, h3 { margin: 0; }
        .title { font-size: 22px; font-weight: 700; letter-spacing: 3px; text-transform: uppercase; color: {{ $accent }}; line-height: 1; }
        .co-name { font-weight: 700; font-size: 15px; }
        .small { font-size: 9px; }
        .x-small { font-size: 8.5px; }
        .muted { color: {{ $muted }}; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .bold { font-weight: bold; }
        .tr { text-align: right; }
        .tc { text-align: center; }
        .upper { text-transform: uppercase; letter-spacing: 0.8px; }
        .label {
            display: inline-block;
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: {{ $muted }};
            margin-bottom: 3px;
        }
        .pill {
            display: inline-block;
            padding: 3px 8px;
            border: 1px solid {{ $accent }};
            color: {{ $accent }};
            border-radius: 3px;
            font-weight: bold;
            font-size: 10px;
            letter-spacing: 0.4px;
        }
        .hero { padding-bottom: 8px; border-bottom: 1px solid {{ $accent }}; }
        .section { margin-top: 12px; padding-top: 8px; border-top: 1px solid {{ $divider }}; }
        table.kv { width: 100%; border-collapse: collapse; }
        table.kv td { padding: 3px 6px; font-size: 10px; vertical-align: top; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 2px; }
        table.lines th { padding: 5px; font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.5px; text-align: left; border-top: 1px solid {{ $divider }}; border-bottom: 1px solid {{ $divider }}; }
        table.lines th.tr { text-align: right; }
        table.lines td { padding: 5px; font-size: 9.5px; border-bottom: 1px solid {{ $divider }}; vertical-align: top; }
        .totals-box { padding: 10px 12px; border: 1px solid {{ $accent }}; border-radius: 3px; margin-top: 10px; }
        table.totals { width: 100%; border-collapse: collapse; }
        table.totals td { padding: 3px 0; font-size: 10px; }
        table.totals tr.total td {
            border-top: 1px solid {{ $accent }};
            font-weight: 700;
            font-size: 13px;
            padding-top: 7px;
            color: {{ $accent }};
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }
        table.totals tr.total td:last-child { font-size: 14px; text-transform: none; letter-spacing: 0; }
        .aiw-text { font-style: italic; font-size: 10px; margin-top: 2px; line-height: 1.4; }
        .note-card {
            margin-top: 8px;
            padding: 8px 10px;
            border-left: 2px solid {{ $divider }};
            font-size: 9.5px;
        }
        .sig-box {
            display: inline-block;
            min-width: 160px;
            padding-top: 4px;
            border-top: 1px solid {{ $divider }};
            text-align: center;
            font-weight: bold;
            font-size: 9px;
        }
        .foot {
            margin-top: 10px;
            padding-top: 4px;
            border-top: 1px solid {{ $divider }};
            text-align: center;
            color: {{ $muted }};
            font-size: 8px;
            letter-spacing: 0.3px;
        }
    </style>
</head>
<body>
<div class="page">

    {{-- HEADER --}}
    <table class="hero" style="width:100%;">
        <tr>
            <td style="vertical-align: top; width: 58%;">
                @include('partials.pdf-logo', ['c' => $c])
                <div class="co-name">{{ $c->name }}</div>
                <div class="small muted" style="margin-top: 3px; line-height: 1.45;">
                    {!! nl2br(e(trim($c->address_line1 . ($c->address_line2 ? ', ' . $c->address_line2 : '') . "\n" . place_line($c->city, $c->state?->name, $c->postal_code) . "\n" . $c->country))) !!}
                </div>
                <div class="x-small" style="margin-top: 3px;">
                    @if ($c->gstin)<span class="muted upper">GSTIN</span> <span class="mono bold">{{ $c->gstin }}</span>@endif
                    @if ($c->gstin && $c->pan)<span class="muted"> · </span>@endif
                    @if ($c->pan)<span class="muted upper">PAN</span> <span class="mono bold">{{ $c->pan }}</span>@endif
                    @if ($c->state?->gst_code)
                        @if ($c->gstin || $c->pan)<span class="muted"> · </span>@endif
                        <span class="muted upper">State code</span> <span class="mono bold">{{ $c->state->gst_code }}</span>
                    @endif
                </div>
            </td>
            <td style="vertical-align: top; text-align: right; width: 42%;">
                <div class="title">Credit Note</div>
                <div style="margin-top: 6px;">
                    <span class="pill">#{{ $creditNote->credit_note_number }}</span>
                </div>
                <div class="x-small muted" style="margin-top: 6px; line-height: 1.6;">
                    <strong>Date:</strong> {{ $creditNote->credit_note_date?->format('d M Y') }}<br>
                    <strong>Against invoice:</strong> {{ $invoice->invoice_number }}<br>
                    <strong>Invoice date:</strong> {{ $invoice->invoice_date?->format('d M Y') }}
                </div>
            </td>
        </tr>
    </table>

    {{-- RECIPIENT --}}
    <div class="section">
        <div class="label">Credit to</div>
        <div class="bold" style="font-size: 11px;">{{ $cust->name }}</div>
        <div class="small muted" style="margin-top: 2px; line-height: 1.45;">
            {{ $cust->address_line1 }}{{ $cust->address_line2 ? ', ' . $cust->address_line2 : '' }}<br>
            {{ place_line($cust->city, $cust->state?->name, $cust->postal_code) }}<br>
            {{ $cust->country }}
        </div>
        @php $custStateCode = in_array((string) $cust->state?->gst_code, ['96', '97'], true) ? null : $cust->state?->gst_code; @endphp
        @if ($cust->gstin || $custStateCode)
            <div class="x-small" style="margin-top: 3px;">
                @if ($cust->gstin)<span class="muted upper">GSTIN</span> <span class="mono bold">{{ $cust->gstin }}</span>@endif
                @if ($cust->gstin && $custStateCode)<span class="muted"> · </span>@endif
                @if ($custStateCode)<span class="muted upper">State code</span> <span class="mono bold">{{ $custStateCode }}</span>@endif
            </div>
        @endif
    </div>

    @if ($lines->isNotEmpty())
        {{-- GOODS / SERVICES CREDITED (Rule 53(1A): description, HSN, taxable value, rate and tax) --}}
        <div class="section">
            <div class="label">Goods or services credited</div>
            <table class="lines">
                <thead>
                    <tr>
                        <th style="width: 18px;">#</th>
                        <th>Description</th>
                        <th style="width: 56px;">HSN/SAC</th>
                        <th class="tr" style="width: 52px;">Qty</th>
                        <th class="tr" style="width: 70px;">Taxable ₹</th>
                        <th class="tr" style="width: 40px;">GST %</th>
                        <th class="tr" style="width: 62px;">Tax ₹</th>
                        <th class="tr" style="width: 70px;">Amount ₹</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $n => $line)
                        <tr>
                            <td class="muted">{{ $n + 1 }}</td>
                            <td>{{ $line->description }}</td>
                            <td class="mono">{{ $line->hsn_sac }}</td>
                            <td class="tr mono">{{ rtrim(rtrim(number_format((float) $line->quantity, 3), '0'), '.') }} {{ $line->unit }}</td>
                            <td class="tr mono">{{ inr($line->taxable_value) }}</td>
                            <td class="tr">{{ 0 + (float) $line->gst_rate }}%</td>
                            <td class="tr mono">{{ inr($line->tax()) }}</td>
                            <td class="tr mono bold">{{ inr($line->total()) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- BREAKDOWN --}}
    <div class="section">
        <div class="label">Credit details</div>
        <table class="kv" style="border: 1px solid {{ $divider }}; border-radius: 3px;">
            <tr>
                <td class="x-small muted" style="width: 40%;">Reason</td>
                <td class="bold">{{ $creditNote->reasonLabel() }}</td>
            </tr>
            <tr>
                <td class="x-small muted">{{ $lines->isNotEmpty() ? 'Taxable value' : 'Taxable value (pro-rated)' }}</td>
                <td class="mono">₹ {{ inr($creditNote->taxable_value) }}</td>
            </tr>
            <tr>
                <td class="x-small muted">Rate of tax</td>
                <td>
                    @if ($rateRows->count() <= 1)
                        {{ $rateRows->keys()->first() ?? '0' }}%
                    @else
                        @foreach ($rateRows as $rate => $taxable)
                            {{ $rate }}% on ₹ {{ inr($taxable) }}@if (! $loop->last)<br>@endif
                        @endforeach
                    @endif
                </td>
            </tr>
            @if ($invoice->is_interstate)
                <tr>
                    <td class="x-small muted">IGST reduced</td>
                    <td class="mono">₹ {{ inr($creditNote->total_igst) }}</td>
                </tr>
            @else
                <tr>
                    <td class="x-small muted">CGST reduced</td>
                    <td class="mono">₹ {{ inr($creditNote->total_cgst) }}</td>
                </tr>
                <tr>
                    <td class="x-small muted">{{ $invoice->stateTaxLabel() }} reduced</td>
                    <td class="mono">₹ {{ inr($creditNote->total_sgst) }}</td>
                </tr>
            @endif
        </table>
    </div>

    {{-- TOTAL --}}
    <div class="totals-box">
        <table class="totals">
            <tr class="total">
                <td>Total credit</td>
                <td class="tr mono">₹ {{ inr($creditNote->amount) }}</td>
            </tr>
        </table>
        <div class="aiw-text muted"><strong>In words:</strong> {{ $amountInWords }}</div>
    </div>

    @if ($creditNote->notes)
        <div class="note-card">
            <div class="label" style="margin-bottom: 2px;">Notes</div>
            {{ $creditNote->notes }}
        </div>
    @endif

    {{-- SIGNATORY --}}
    <div class="section">
        @include('partials.pdf-signatory', ['c' => $c])
    </div>

    <div class="foot">
        <strong>E. &amp; O.E.</strong> · Subject to {{ $c->city ?: 'India' }} jurisdiction · Made with {{ config('app.name') }}
    </div>

</div>
</body>
</html>
