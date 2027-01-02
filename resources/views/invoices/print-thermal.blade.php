{{--
    Thermal 80mm receipt layout.

    Designed for 80mm thermal printers (also works on 58mm - most browsers
    scale down). Used at retail counters (kirana, restaurants, salons) where
    A4 is overkill and the customer just needs a slip.

    Layout choices:
      - @page size: 80mm auto    → tells the printer driver the paper size
      - 76mm content width        → 2mm margin each side (most thermal heads bleed)
      - Mono font                 → aligned columns without a table engine
      - Dashed dividers           → universal "receipt" cue, parses on any printer
      - Auto-print on load        → kirana workflow: button → printer → done
      - No coloured fills         → thermal printers are monochrome anyway

    GST detail is COMPACT: each line carries its HSN/SAC (Rule 46 asks for it
    on a tax invoice) and rate; totals show subtotal + CGST+SGST (or IGST) +
    grand total. The full breakdown stays on the A4 PDF.
--}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->documentTitle() }} {{ $invoice->invoice_number ?: '#' . $invoice->id }}</title>
    <style>
        /* Tell the printer this is 80mm paper. `auto` height lets the printer
           tear off at the actual content end (variable receipt length). */
        @page {
            size: 80mm auto;
            margin: 0;
        }

        html, body {
            margin: 0;
            padding: 0;
            background: #fff;
            color: #000;
            /* Without this the browser strips the dashed dividers and the
               DRAFT box when printing. */
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* 80mm paper, but the print head only reaches ~72mm. border-box makes
           the declared width the real outer width: 76mm outer - 2mm padding
           each side = 72mm of content, sitting inside a 2mm safe margin. */
        .receipt {
            box-sizing: border-box;
            width: 76mm;
            padding: 2mm 2mm 6mm 2mm;
            margin: 0 auto;
            font-family: 'Courier New', 'Liberation Mono', monospace;
            font-size: 12px;
            line-height: 1.4;
            color: #000;
        }
        .receipt * { box-sizing: border-box; }

        .center { text-align: center; }
        .right  { text-align: right; }
        .bold   { font-weight: 700; }
        /* Thermal heads print one bit per dot: any grey is dithered and comes
           out faint. Every class here is pure black, and nothing is smaller
           than 10px (~1.25mm at 203dpi), which is the floor for reliable
           reading on receipt paper. */
        .small  { font-size: 11px; color: #000; }
        .xs     { font-size: 10px; color: #000; }
        .biz    { font-size: 15px; font-weight: 700; letter-spacing: 0.3px; }
        .docnum { font-size: 13px; font-weight: 700; }
        .total  { font-size: 15px; font-weight: 700; }

        hr.dash {
            border: 0;
            border-top: 1px dashed #000;
            margin: 4px 0;
        }

        .row {
            display: flex;
            justify-content: space-between;
            gap: 4px;
        }

        .row > :last-child { white-space: nowrap; }

        /* Item rows: name top line, qty×rate + amount bottom line.
           Two-line layout avoids ugly mid-word wraps on a narrow paper. */
        .item-name {
            word-break: break-word;
        }

        /* Print preview chrome - hidden when actually printing. */
        .no-print { display: none; }
        @media screen {
            body { background: #f3f4f6; padding: 16px; }
            /* Zoom the on-screen proof only. The printed output is unchanged:
               this rule never applies inside @media print. */
            .receipt {
                background: #fff;
                box-shadow: 0 1px 6px rgba(0,0,0,0.14);
                transform: scale(1.5);
                transform-origin: top center;
                border-radius: 2px;
            }
            .no-print {
                display: block;
                max-width: 80mm;
                margin: 0 auto 12px;
                text-align: center;
                font-family: system-ui, sans-serif;
            }
            .no-print button, .no-print a {
                display: inline-block;
                padding: 6px 12px;
                font-size: 12px;
                border-radius: 4px;
                text-decoration: none;
                cursor: pointer;
            }
            .no-print button {
                background: #167c88;
                color: #fff;
                border: 0;
            }
            .no-print a {
                background: #e5e7eb;
                color: #111;
                margin-left: 6px;
            }
        }

        @media print {
            /* Belt and braces: no zoom, no shadow, no stray page margin. */
            body { background: #fff; padding: 0; }
            .receipt {
                transform: none;
                box-shadow: none;
                margin: 0;
                width: 76mm;
            }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

{{-- $embedded: the mobile app prints this HTML itself (GET /api/invoices/{id}/print),
     so it gets neither the browser toolbar nor the auto-print. --}}
@unless ($embedded ?? false)
<div class="no-print">
    <div style="font-size:11px; color:#4b5563; margin-bottom:6px;">
        Preview is enlarged. It prints at 80&nbsp;mm width.
    </div>
    <button onclick="window.print()">Print receipt</button>
    <a href="{{ route('invoices.show', $invoice) }}">Back</a>
    <a href="{{ route('invoices.print', $invoice) }}">A4 view</a>
</div>
@endunless

@php
    $c = $invoice->seller();
    $cust = $invoice->billedCustomer(); // as issued (snapshot), or live on a draft
    $reverseCharge = (bool) $invoice->reverse_charge;
    // Signed money as people write it: -₹0.14, not ₹-0.14.
    $signedInr = fn (float $v) => ($v < 0 ? '-' : '') . '₹' . inr(abs($v));
@endphp

<div class="receipt">
    {{-- HEADER: business name + minimal address. Thermal users don't want a logo
         block (slow to print, wastes paper) - text-only is intentional. --}}
    <div class="center biz">{{ $c->name }}</div>
    @if ($c->address_line1 || $c->city)
        <div class="center small">
            {{ trim(($c->address_line1 ?? '') . ($c->city ? ', ' . $c->city : '')) }}
            @if ($c->state?->name) ({{ $c->state->name }}) @endif
        </div>
    @endif
    @if ($c->gstin)
        <div class="center small">GSTIN: {{ $c->gstin }}</div>
    @endif
    @if ($c->phone)
        <div class="center small">Ph: {{ $c->phone }}</div>
    @endif

    <hr class="dash">

    <div class="center docnum">{{ strtoupper($invoice->documentTitle()) }}</div>
    @if ($invoice->isCancelled())
        {{-- A cancelled bill must never pass for a live one at the counter. --}}
        <div class="center bold" style="margin:3px 0; border:2px solid #000; padding:2px; font-size:14px; letter-spacing:2px;">CANCELLED</div>
        <div class="center xs">on {{ $invoice->cancelled_at?->format('d/m/Y') }}</div>
    @endif
    {{-- The number on its own line (a long series no longer pushes the date
         off the edge), then the dates, each with its label. --}}
    <div class="small">No: <span class="bold">{{ $invoice->invoice_number ?: 'DRAFT #' . $invoice->id }}</span></div>
    <div class="row small">
        <span>Date: {{ $invoice->invoice_date?->format('d/m/Y') }}</span>
        @if ($invoice->due_date && (float) $invoice->balance > 0)
            <span>Due: {{ $invoice->due_date->format('d/m/Y') }}</span>
        @endif
    </div>

    <hr class="dash">

    {{-- CUSTOMER (only if useful) --}}
    @if ($cust)
        <div class="bold">{{ $cust->name }}</div>
        @if ($cust->phone)
            <div class="small">{{ $cust->phone }}</div>
        @endif
        @if ($cust->gstin)
            <div class="small">GSTIN: {{ $cust->gstin }}</div>
        @endif
        @if ($cust->state?->name)
            <div class="xs">State: {{ $cust->state->name }}
                @if ($cust->state?->gst_code) ({{ $cust->state->gst_code }}) @endif
            </div>
        @endif
        <hr class="dash">
    @endif

    {{-- ITEMS --}}
    @foreach ($invoice->items as $item)
        @php
            $qty = (float) $item->quantity;
            $rate = (float) $item->rate;
            $disc = (float) ($item->discount ?? 0);
            $gst = (float) ($item->gst_rate ?? 0);
            $amt = (float) $item->total; // what the line costs, GST included (equals taxable under RCM)
            $qtyStr = rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');
        @endphp
        @php
            // Same display fallback as the A4 PDF - render product name if the
            // saved description is blank or just "0" from a legacy save.
            $desc = trim((string) $item->description);
            $looksLikeJunk = $desc === '' || preg_match('/^0+(\.0+)?$/', $desc) === 1;
            $shown = $looksLikeJunk && $item->product?->name ? $item->product->name : $item->description;
        @endphp
        <div class="item-name">{{ $shown }}</div>
        @if (filled($item->hsn_sac))
            <div class="xs">{{ str_starts_with(trim((string) $item->hsn_sac), '99') ? 'SAC' : 'HSN' }} {{ $item->hsn_sac }}</div>
        @endif
        <div class="row xs">
            <span>
                {{ $qtyStr }}{{ $item->unit ? ' ' . $item->unit : '' }}
                &times; ₹{{ inr($rate) }}
                @if ($disc > 0) − ₹{{ inr($disc) }} @endif
                @if (! $reverseCharge && $gst > 0) @ {{ (float) $gst }}% GST @endif
            </span>
            <span class="bold" style="color:#000; font-size:12px;">₹{{ inr($amt) }}</span>
        </div>
    @endforeach

    <hr class="dash">

    {{-- TOTALS - order matters: subtotal → tax breakdown → grand total --}}
    <div class="row">
        <span>Subtotal</span>
        <span>₹{{ inr((float) $invoice->subtotal) }}</span>
    </div>

    @if ($reverseCharge)
        <div class="xs" style="margin-top:2px;">Reverse charge: GST payable by recipient (Sec 9(3)/9(4))</div>
    @else
        @if ($invoice->is_interstate)
            <div class="row small">
                <span>IGST</span>
                <span>₹{{ inr((float) $invoice->total_igst) }}</span>
            </div>
        @else
            <div class="row small">
                <span>CGST</span>
                <span>₹{{ inr((float) $invoice->total_cgst) }}</span>
            </div>
            <div class="row small">
                <span>{{ $invoice->stateTaxLabel() }}</span>
                <span>₹{{ inr((float) $invoice->total_sgst) }}</span>
            </div>
        @endif
        @if ((float) ($invoice->total_cess ?? 0) > 0)
            <div class="row small">
                <span>Cess</span>
                <span>₹{{ inr((float) $invoice->total_cess) }}</span>
            </div>
        @endif
    @endif

    @if ((float) ($invoice->round_off ?? 0) !== 0.0)
        <div class="row small">
            <span>Round-off</span>
            <span>{{ $signedInr((float) $invoice->round_off) }}</span>
        </div>
    @endif

    <hr class="dash">

    <div class="row total">
        <span>TOTAL</span>
        <span>₹{{ inr((float) $invoice->grand_total) }}</span>
    </div>

    @if ((float) $invoice->paid_amount > 0 || (float) $invoice->credited_amount > 0)
        @if ((float) $invoice->credited_amount > 0)
            <div class="row small">
                <span>Less credit notes</span>
                <span>₹{{ inr((float) $invoice->credited_amount) }}</span>
            </div>
        @endif
        @if ((float) $invoice->paid_amount > 0)
            <div class="row small">
                <span>Paid</span>
                <span>₹{{ inr((float) $invoice->paid_amount) }}</span>
            </div>
        @endif
        @if ((float) $invoice->balance > 0)
            <div class="row bold">
                <span>Balance</span>
                <span>₹{{ inr((float) $invoice->balance) }}</span>
            </div>
        @endif
    @endif

    <hr class="dash">

    <div class="xs center">{{ $amountInWords }}</div>

    {{-- UPI quick-pay hint - kirana receipts often show this. Only while
         something is owed: not on a paid or cancelled bill. --}}
    @if ($c->upi_id && $invoice->isPayable())
        <hr class="dash">
        <div class="center small">Pay via UPI: <span class="bold">{{ $c->upi_id }}</span></div>
    @endif

    <hr class="dash">

    <div class="center xs">Thank you for your business.</div>
    @if ($c->website)
        <div class="center xs">{{ $c->website }}</div>
    @endif

    @if ($invoice->isDraft())
        <div class="center xs" style="margin-top:4px; border:1px dashed #000; padding:2px;">
            *** DRAFT, not a tax invoice ***
        </div>
    @endif
</div>

{{-- Auto-print on load - kirana counter workflow: click "Thermal print" →
     receipt prints → done. Short delay so the user can see the preview if
     they want to cancel. --}}
@unless ($embedded ?? false)
<script>
    // The slip is as long as its contents. "80mm auto" above is not a size a
    // browser accepts, so on its own the slip printed on whatever sheet the
    // printer defaulted to. Measure the slip and name the exact paper size,
    // then print: a receipt printer cuts where the slip ends, and "Save as
    // PDF" gives an 80 mm page instead of a full sheet.
    function fitPaper() {
        var slip = document.querySelector('.receipt');
        if (! slip) return;
        var mm = Math.ceil(slip.offsetHeight * 25.4 / 96) + 4;
        var rule = document.getElementById('paper-size') || document.head.appendChild(Object.assign(document.createElement('style'), { id: 'paper-size' }));
        rule.textContent = '@page { size: 80mm ' + Math.max(mm, 40) + 'mm; margin: 0; }';
    }
    window.addEventListener('beforeprint', fitPaper);
    window.addEventListener('load', () => { fitPaper(); setTimeout(() => window.print(), 350); });
</script>
@endunless

</body>
</html>
