@php
    // Tiny inline alias so the templates below stay readable: $inr(1234567) → "12,34,567"
    // (whole amounts without ".00", real paise kept; see inr()).
    $inr = fn ($n, $d = 2) => inr($n, $d);

    $styles = config('invoice_styles');
    $styleKey = $style ?? ($invoice->style ?? 'classic');
    $t = $styles[$styleKey] ?? $styles['classic'];

    // "Print" / ink-saver mode: neutralise filled backgrounds and coloured rules
    // so users spend less toner / ink when printing the downloaded PDF. The
    // on-screen preview stays colourful; only the download view flips this on.
    $print = $print ?? false;
    // The largest type that does not cost a page (App\Support\PdfFit). $fs gives
    // the type size for a block, never below what is comfortable on paper; the
    // item table grows less than the rest, because its nine columns share the width.
    $size = $size ?? 'large';
    $tight = $size === 'tight';
    [$scale, $tableScale, $floor] = ['large' => [1.2, 1.1, 10.4], 'medium' => [1.1, 1.05, 9.8], 'normal' => [1.0, 1.0, 9.3], 'tight' => [0.95, 0.95, 9.4]][$size];
    $fs = fn (float $px) => round(max($px * $scale, $floor), 1) . 'px';
    $ts = fn (float $px) => round(max($px * $tableScale, min($floor, 9.8)), 1) . 'px';
    $tw = fn (float $px) => round($px * $tableScale) . 'px';
    if ($print) {
        $t = array_merge($t, [
            'accent' => '#111111',
            'accent_soft' => '#ffffff',
            'title_color' => '#111111',
            'title_size' => '19px',
            'top_rule' => '1px solid #111111',
            'header_rule' => '1px solid #111111',
            'table_head_bg' => '#ffffff',
            'table_head_color' => '#111111',
            'table_row_border' => '#bdbdbd',
            'divider' => '#a3a3a3',
            'totals_border' => '1px solid #111111',
            'total_rule' => '1px solid #111111',
            'total_color' => '#111111',
            'body_color' => '#111111',
            'muted' => '#333333',
        ]);
    } else {
        // Darker than on screen: small grey type fades on paper.
        $t['muted'] = '#4b5563';
        $t['divider'] = '#b6bcc6';
    }
    // Rules that carry the layout (under the header, around the item table).
    $strongRule = $print ? '1px solid #111111' : '1px solid ' . $t['table_head_color'];

    $c = $invoice->seller();
    // The recipient as issued (snapshot), or the live customer on a draft.
    $cust = $invoice->billedCustomer();
    $currencySymbol = '₹';
    $invoiceNumber = $invoice->isDraft()
        ? 'DRAFT · ' . ($invoice->nextNumberPreview() ?? 'preview')
        : $invoice->invoice_number;

    $hasTransporter = $invoice->transporter_name || $invoice->vehicle_number || $invoice->eway_bill_number || $invoice->transporter_id || $invoice->transport_mode;

    $payableAmount = (float) ($invoice->balance ?? $invoice->grand_total);
    // A cancelled invoice is not owed: no QR and no "pay" wording on it.
    $isCancelled = $invoice->isCancelled();
    // UPI is for payers in India: no pay QR on an export invoice.
    $showUpiQr = $c->upi_id && $payableAmount > 0 && ! $isCancelled && ! $invoice->isExport();
    $qrDataUri = $showUpiQr
        ? \App\Support\UpiQr::svgDataUri($c->upi_id, $c->name, $payableAmount, $invoice->invoice_number ?: 'Invoice', 140)
        : null;

    // Printed sizes that a phone camera reads easily: the UPI code about
    // 27 mm (24 mm on a long bill), and the much denser e-invoice code larger.
    $qrSize = $tight ? 92 : 104;
    $irnQr = $tight ? 132 : 150;

    // HSN-wise summary (Rule 46 best practice - required on GSTR-1 anyway)
    $hsnSummary = collect($invoice->items ?? [])
        ->groupBy(fn ($i) => $i->hsn_sac . '|' . (float) $i->gst_rate)
        ->map(function ($items) use ($invoice) {
            $items = collect($items);
            $taxable = $items->sum(fn ($i) => (float) $i->amount);
            $cgst = $items->sum(fn ($i) => (float) $i->cgst_amount);
            $sgst = $items->sum(fn ($i) => (float) $i->sgst_amount);
            $igst = $items->sum(fn ($i) => (float) $i->igst_amount);
            return [
                'hsn' => $items->first()->hsn_sac,
                'rate' => (float) $items->first()->gst_rate,
                'taxable' => $taxable,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'igst' => $igst,
                'cess' => $cess = $items->sum(fn ($i) => (float) ($i->cess_amount ?? 0)),
                'total_tax' => $cgst + $sgst + $igst + $cess,
            ];
        })
        ->values();
    // Only render HSN summary when invoice has enough complexity to benefit - 2-item invoices don't need it
    $showHsnSummary = $hsnSummary->count() > 1 && collect($invoice->items ?? [])->count() >= 4;

    $jurisdictionCity = $c->city ?: 'India';

    // Do the columns hold figures of a crore and more? They need smaller type.
    $wideFigures = collect($invoice->items ?? [])->sum(fn ($i) => (float) $i->total) >= 10000000;
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->documentTitle() }} {{ $invoice->invoice_number }}</title>
    <style>
        /* The margins belong to the sheet, not to the first page's box: a bill
           that runs onto a second sheet used to start it at the very top
           edge, where printers cannot print. */
        @page { size: A4; margin: 11mm 12mm 10mm; }
        * { box-sizing: border-box; }
        /* No margin rule on html: dompdf takes the sheet margins from it. */
        body { margin: 0; padding: 0; }
        /* The coloured band across the top of every sheet (left out of the
           ink-saving print version). */
        .top-band { position: fixed; top: -11mm; left: -12mm; right: -12mm; height: 0; border-top: {{ $t['top_rule'] }}; }
        body { font-family: DejaVu Sans, sans-serif; font-size: {{ $fs(11) }}; color: {{ $t['body_color'] }}; line-height: 1.2; }
        .page { padding: 0; }
        /* Text starts exactly on the margin, in line with the rules. */
        table { border-spacing: 0; }

        h1, h2, h3 { margin: 0; }
        .title { font-size: {{ $t['title_size'] }}; font-weight: 700; letter-spacing: {{ $t['title_letter_spacing'] }}; text-transform: uppercase; color: {{ $t['title_color'] }}; line-height: 1; }
        .co-name { font-weight: 700; font-size: 18px; line-height: 1.2; color: {{ $t['body_color'] }}; }
        .small { font-size: {{ $fs(10.5) }}; }
        .x-small { font-size: {{ $fs(9.5) }}; }
        .muted { color: {{ $t['muted'] }}; }
        /* Figures and codes in the document's own face. Its digits are all one
           width, so right-aligned columns still line up, and the page reads as
           one typeface instead of two. */
        .mono { font-family: DejaVu Sans, sans-serif; letter-spacing: 0.2px; }
        .num { white-space: nowrap; }
        .tr { text-align: right; }
        .tl { text-align: left; }
        .tc { text-align: center; }
        .bold { font-weight: bold; }
        .accent { color: {{ $t['accent'] }}; }
        .upper { text-transform: uppercase; letter-spacing: 0.8px; }
        .label {
            display: inline-block;
            font-size: {{ $fs(9) }};
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: {{ $t['muted'] }};
            margin-bottom: 3px;
        }
        .doc-no { font-size: {{ $fs(12.5) }}; font-weight: bold; color: {{ $t['body_color'] }}; }
        .copy-label {
            display: inline-block;
            padding: 2px 8px;
            border: 1px dashed {{ $t['accent'] }};
            color: {{ $t['accent'] }};
            font-size: {{ $fs(8) }};
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1.2px;
        }

        /* Header */
        .hero { padding-bottom: 10px; border-bottom: {{ $t['header_rule'] }}; }

        /* Key facts: the dates, place of supply and amount due in one band,
           so nobody has to hunt for them in small print. */
        table.facts { width: 100%; border-collapse: collapse; margin-top: 10px; background: {{ $t['accent_soft'] }}; border: 1px solid {{ $t['divider'] }}; }
        table.facts td { padding: 6px 10px 7px; vertical-align: top; border-left: 1px solid {{ $t['divider'] }}; }
        table.facts td.first { border-left: 0; }
        .fact-lbl { font-size: {{ $fs(8.5) }}; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; color: {{ $t['muted'] }}; }
        .fact-val { font-size: {{ $fs(11.5) }}; font-weight: bold; color: {{ $t['body_color'] }}; margin-top: 2px; white-space: nowrap; }
        td.fact-due { text-align: right; }
        td.fact-due .fact-val { font-size: {{ $fs(14) }}; color: {{ $t['total_color'] }}; }

        /* Parties */
        .parties { margin-top: 12px; }
        .party-name { font-weight: bold; font-size: {{ $fs(13) }}; line-height: 1.3; }
        .party-lines { font-size: {{ $fs(10.5) }}; line-height: 1.22; margin-top: 2px; }

        /* Items table */
        table.items { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.items th {
            background: {{ $t['table_head_bg'] }};
            color: {{ $t['table_head_color'] }};
            padding: 5px 5px 6px;
            text-align: left;
            font-size: {{ $ts(9) }};
            text-transform: uppercase;
            letter-spacing: 0.3px;
            font-weight: bold;
            white-space: nowrap;
            border-top: {{ $strongRule }};
            border-bottom: {{ $strongRule }};
        }
        table.items td {
            padding: 5px 5px 6px;
            border-bottom: 1px solid {{ $t['table_row_border'] }};
            vertical-align: top;
            font-size: {{ $ts(11) }};
            line-height: 1.12;
        }
        /* Thin rules between the columns, as on a printed bill book. */
        table.items th, table.items td { border-left: 1px solid {{ $t['divider'] }}; }
        table.items tr > *:first-child { border-left: 0; }
        table.items tr.sum td { font-weight: bold; border-top: {{ $strongRule }}; }
        table.items td.tr { white-space: nowrap; }
        table.items thead { display: table-header-group; }
        table.items tr { page-break-inside: avoid; }
        table.items tr:last-child td { border-bottom: {{ $strongRule }}; }
        .item-name { color: {{ $t['body_color'] }}; }
        .item-note { font-size: {{ $ts(9.5) }}; color: {{ $t['muted'] }}; margin-top: 2px; }

        /* Column HEADERS must adopt the same alignment as their cells. Without
           this, `table.items th { text-align: left }` out-specifies the .tr/.tc
           utility classes, so the numeric headers (Qty, Rate, GST%, Taxable) sat
           at the left of their columns while the numbers were right-aligned -
           making the data look like it was under the wrong heading. */
        table.items th.tr, table.hsn-summary th.tr { text-align: right; }
        table.items th.tc, table.hsn-summary th.tc { text-align: center; }

        /* HSN summary */
        table.hsn-summary { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.hsn-summary th {
            background: {{ $t['accent_soft'] }};
            color: {{ $t['accent'] }};
            padding: 5px 6px;
            text-align: left;
            font-size: {{ $ts(8.5) }};
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: bold;
            border-top: 1px solid {{ $t['divider'] }};
            border-bottom: 1px solid {{ $t['divider'] }};
        }
        table.hsn-summary td {
            padding: 4px 6px;
            border-bottom: 1px solid {{ $t['table_row_border'] }};
            font-size: {{ $ts(10) }};
        }
        table.hsn-summary tr.sum td { font-weight: bold; }

        /* Totals */
        .totals-box {
            padding: 6px 1px 1px;
            border: {{ $t['totals_border'] }};
            border-radius: 3px;
        }
        table.totals { width: 100%; border-collapse: collapse; }
        table.totals td { padding: 4px 12px; font-size: {{ $fs(11) }}; }
        table.totals td.tr { white-space: nowrap; }
        table.totals tr.total td {
            border-top: {{ $t['total_rule'] }};
            background: {{ $t['accent_soft'] }};
            font-weight: 700;
            font-size: {{ $fs(12) }};
            padding-top: 8px;
            padding-bottom: 8px;
            color: {{ $t['total_color'] }};
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }
        table.totals tr.total td:last-child { font-size: {{ $fs(16) }}; text-transform: none; letter-spacing: 0; }
        table.totals tr.after td { padding-top: 5px; }
        table.totals tr.last td { padding-bottom: 8px; }

        .aiw-text { font-weight: bold; font-size: {{ $fs(11) }}; color: {{ $t['body_color'] }}; margin-top: 2px; line-height: 1.2; }

        .pay-box {
            margin-top: 10px;
            padding: 8px 10px;
            border: 1px solid {{ $t['divider'] }};
            border-radius: 3px;
        }
        .qr-box { text-align: center; padding: 3px; background: #fff; border: 1px solid {{ $t['divider'] }}; border-radius: 3px; }

        .note-card {
            margin-top: 6px;
            padding: 6px 9px;
            border-left: 2px solid {{ $t['divider'] }};
            font-size: {{ $fs(10) }};
            line-height: 1.22;
        }
        .note-card .note-lbl { font-size: {{ $fs(8.5) }}; font-weight: bold; text-transform: uppercase; letter-spacing: 0.8px; color: {{ $t['muted'] }}; margin-bottom: 2px; }

        .sig-wrap { margin-top: 12px; }
        .sig-box {
            display: inline-block;
            min-width: 160px;
            padding-top: 4px;
            border-top: 1px solid {{ $t['divider'] }};
            text-align: center;
            font-weight: bold;
            font-size: {{ $fs(9) }};
        }

        .foot {
            margin-top: 6px;
            padding-top: 5px;
            border-top: 1px solid {{ $t['divider'] }};
            text-align: center;
            color: {{ $t['muted'] }};
            font-size: {{ $fs(8) }};
            letter-spacing: 0.3px;
        }

        .no-break { page-break-inside: avoid; }

        /* Cancelled: a stamp under the title and a faint mark across the page,
           so a printed copy can never pass for a live bill. */
        .cancel-stamp {
            display: inline-block;
            margin-top: 6px;
            padding: 4px 10px;
            border: 2px solid {{ $print ? '#111111' : '#b91c1c' }};
            color: {{ $print ? '#111111' : '#b91c1c' }};
            font-size: {{ $fs(14) }};
            font-weight: bold;
            letter-spacing: 2px;
            text-transform: uppercase;
            text-align: center;
        }
        .cancel-stamp .when { display: block; font-size: {{ $fs(8) }}; letter-spacing: 0.3px; text-transform: none; font-weight: normal; margin-top: 1px; }
        .cancel-mark {
            position: fixed;
            top: 40%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 96px;
            font-weight: bold;
            letter-spacing: 8px;
            color: {{ $print ? '#999999' : '#b91c1c' }};
            opacity: 0.13;
            transform: rotate(-28deg);
        }

        @if ($tight)
        /* Closer setting: less air between and inside the blocks, the same
           words and figures. */
        body { line-height: 1.12; }
        .label { margin-bottom: 1px; }
        .hero { padding-bottom: 6px; }
        table.facts { margin-top: 6px; }
        table.facts td { padding: 4px 8px; }
        .fact-val { margin-top: 1px; }
        .parties { margin-top: 7px; }
        .party-lines { line-height: 1.15; margin-top: 1px; }
        table.items { margin-top: 7px; }
        table.items th { padding: 4px 5px; }
        table.items td { padding: 3px 5px 3.5px; line-height: 1.08; }
        .item-note { margin-top: 1px; }
        table.hsn-summary { margin-top: 6px; }
        table.hsn-summary th { padding: 2.5px 6px; }
        table.hsn-summary td { padding: 2px 6px; line-height: 1.1; }
        table.totals td { padding: 2.5px 12px; }
        table.totals tr.total td { padding-top: 5px; padding-bottom: 5px; }
        .aiw-text { margin-top: 1px; line-height: 1.15; }
        .pay-box { margin-top: 6px; padding: 5px 8px; }
        .note-card { margin-top: 4px; padding: 3px 8px; line-height: 1.15; }
        .foot { margin-top: 6px; padding-top: 3px; }
        @endif

        @if ($print)
        /* Ink-saver: size and position carry the emphasis. Bold is kept for
           what people look for: names, numbers, column totals, the amount due. */
        .pay-box .bold, table.items td.line-amt, table.hsn-summary td.bold { font-weight: normal; }
        table.items tr.sum td, table.hsn-summary tr.sum td { font-weight: bold; }
        .aiw-text { font-weight: normal; }
        .totals-box { border: 1px solid {{ $t['divider'] }}; }
        @endif

        @if ($wideFigures)
        /* Amounts in crores: smaller figures, so the table stays inside the margins. */
        table.items th { font-size: 8.8px; padding-left: 3px; padding-right: 3px; letter-spacing: 0; }
        table.items td { font-size: 9.2px; padding-left: 3px; padding-right: 3px; }
        table.items .mono { letter-spacing: 0; }
        @endif
    </style>
</head>
<body>

@php
    // CGST Rule 48(1): goods supplies require 3 copies (Original/Recipient,
    // Duplicate/Transporter, Triplicate/Supplier); services need only 2.
    // The controller passes an explicit $copyLabels list (honouring a caller's
    // copy selection). Fall back to the count-based default for any legacy
    // caller that only passes $copies (or neither - e.g. the email attachment).
    $copyLabels = $copyLabels ?? $invoice->copyLabels($copies ?? 1);
@endphp

@unless ($print)
    <div class="top-band"></div>
@endunless
@if ($isCancelled)
    <div class="cancel-mark">CANCELLED</div>
@endif

@foreach ($copyLabels as $copyIndex => $copyLabel)
<div class="page"@if ($copyIndex > 0) style="page-break-before: always;"@endif>

    {{-- ========== HEADER ========== --}}
    <table class="hero" style="width:100%;">
        <tr>
            <td style="vertical-align: top; width: 58%;">
                @php
                    // A wide wordmark sits above the business name; a square or
                    // tall emblem sits beside it, as on a printed letterhead.
                    $logo = \App\Support\BrandImage::fit($c->logo_path, 200, 52);
                    $logoBeside = $logo && $logo['ratio'] < 2.2;
                    if ($logoBeside) {
                        $logo = \App\Support\BrandImage::fit($c->logo_path, 110, 64);
                    }
                @endphp
                @if ($logo && ! $logoBeside)
                    <img src="{{ $logo['file'] }}" alt="{{ $c->name }} logo" width="{{ $logo['w'] }}" height="{{ $logo['h'] }}" style="display: block; width: {{ $logo['w'] }}px; height: {{ $logo['h'] }}px; margin-bottom: 8px;">
                @endif
                <table style="width: 100%; border-collapse: collapse;"><tr>
                @if ($logoBeside)
                    <td style="vertical-align: top; width: {{ $logo['w'] }}px; padding: 0 12px 0 0;">
                        <img src="{{ $logo['file'] }}" alt="{{ $c->name }} logo" width="{{ $logo['w'] }}" height="{{ $logo['h'] }}" style="display: block; width: {{ $logo['w'] }}px; height: {{ $logo['h'] }}px;">
                    </td>
                @endif
                <td style="vertical-align: top; padding: 0;">
                <div class="co-name">{{ $c->name }}</div>
                <div class="small" style="margin-top: 4px; line-height: 1.25;">
                    {!! nl2br(e(trim($c->address_line1 . ($c->address_line2 ? ', ' . $c->address_line2 : '') . "\n" . place_line($c->city, $c->state?->name, $c->postal_code) . ', ' . $c->country))) !!}
                </div>
                <div class="x-small muted" style="margin-top: 3px;">
                    @if ($c->phone){{ $c->phone }}@endif
                    @if ($c->phone && $c->email) · @endif
                    @if ($c->email){{ $c->email }}@endif
                    @if ($c->website) · {{ $c->website }}@endif
                </div>
                <div class="x-small" style="margin-top: 3px;">
                    @if ($c->gstin)
                        <span class="muted upper">GSTIN</span> <span class="mono bold">{{ $c->gstin }}</span>
                    @endif
                    @if ($c->gstin && $c->pan)
                        <span class="muted"> · </span>
                    @endif
                    @if ($c->pan)
                        <span class="muted upper">PAN</span> <span class="mono bold">{{ $c->pan }}</span>
                    @endif
                    {{-- Rule 46 asks for the State and its code: a labelled figure, not part of the address. --}}
                    @if ($c->state?->gst_code)
                        {{-- Beside a square logo, or in large type, there is less room: the code
                             takes its own line instead of breaking mid-label. --}}
                        @if (($logoBeside || $scale > 1) && $c->gstin && $c->pan)<br>@elseif ($c->gstin || $c->pan)<span class="muted"> · </span>@endif
                        <span class="muted upper">State code</span> <span class="mono bold">{{ $c->state->gst_code }}</span>
                    @endif
                </div>
                </td>
                </tr></table>
            </td>
            @php
                // 3-way title resolved by the model - consistent across show
                // page, PDF, print view and email subject. Rules:
                //   • No GSTIN → "Invoice" (unregistered, no GST law applies)
                //   • Composition dealer → "Bill of Supply" (CGST Rule 49)
                //   • Otherwise → "Tax Invoice" (CGST Rule 46)
                $documentTitle = $invoice->documentTitle();
            @endphp
            <td style="vertical-align: top; text-align: right; width: 42%;">
                <div class="title">{{ $documentTitle }}</div>
                @if ($invoice->isCompositionBill())
                    {{-- Mandatory under Section 31(3)(c) + Rule 49 - must
                         appear on every Bill of Supply issued by a composition
                         dealer, alongside the title. --}}
                    <div style="margin-top: 4px; padding: 4px 6px; background: #fef3c7; border: 1px solid #fbbf24; border-radius: 3px; font-size: {{ $fs(8.5) }}; color: #78350f; line-height: 1.3;">
                        <strong>Composition taxable person, not eligible to collect tax on supplies.</strong>
                    </div>
                @endif
                @if ($isCancelled)
                    <div>
                        <span class="cancel-stamp">Cancelled<span class="when">on {{ $invoice->cancelled_at?->format('d M Y') }}{{ $invoice->cancellation_reason ? ' · ' . \Illuminate\Support\Str::limit($invoice->cancellation_reason, 60) : '' }}</span></span>
                    </div>
                @endif
                <div style="margin-top: 4px;">
                    <span class="copy-label">{{ $copyLabel }}</span>
                </div>
                <div style="margin-top: 7px;">
                    <span class="small muted">{{ $invoice->isDebitNote() ? 'Debit note no.' : ucfirst($invoice->docWord()) . ' no.' }}</span> <span class="doc-no">{{ $invoiceNumber }}</span>
                </div>
                @if (($invoice->isDebitNote() && $invoice->originalInvoice) || ($invoice->isExport() && ($invoice->export_port_code || $invoice->shipping_bill_number)))
                    <div class="x-small muted" style="margin-top: 6px; line-height: 1.6;">
                        @if ($invoice->isDebitNote() && $invoice->originalInvoice)
                            <strong>Against invoice:</strong> {{ $invoice->originalInvoice->invoice_number }} dated {{ $invoice->originalInvoice->invoice_date?->format('d M Y') }}
                        @endif
                        @if ($invoice->isExport() && ($invoice->export_port_code || $invoice->shipping_bill_number))
                            @if ($invoice->isDebitNote() && $invoice->originalInvoice)<br>@endif
                            <strong>Port:</strong> {{ $invoice->export_port_code ?: '-' }}
                            · <strong>Shipping bill:</strong> {{ $invoice->shipping_bill_number ?: '-' }}@if ($invoice->shipping_bill_date) dt. {{ $invoice->shipping_bill_date->format('d M Y') }}@endif
                        @endif
                    </div>
                @endif
            </td>
        </tr>
    </table>

    {{-- ========== KEY FACTS ==========
         Dates, place of supply, reverse charge and what is owed, each under
         its own label. They used to sit in one small grey paragraph. --}}
    @php
        // What is still owed, shown only while something is: not on a
        // cancelled bill, and not once it is settled.
        $showDue = ! $isCancelled && $payableAmount > 0;
        $dueLabel = $invoice->isDraft() ? 'Total' : ((float) $invoice->paid_amount > 0 || (float) $invoice->credited_amount > 0 ? 'Balance due' : 'Amount due');
    @endphp
    <table class="facts no-break">
        <tr>
            <td class="first">
                <div class="fact-lbl">{{ $invoice->isDebitNote() ? 'Date' : ucfirst($invoice->docWord()) . ' date' }}</div>
                <div class="fact-val">{{ $invoice->invoice_date?->format('d M Y') }}</div>
            </td>
            @if ($invoice->due_date)
                <td>
                    <div class="fact-lbl">Due date</div>
                    <div class="fact-val">{{ $invoice->due_date->format('d M Y') }}</div>
                </td>
            @endif
            @if ($invoice->placeOfSupply?->name)
                <td>
                    <div class="fact-lbl">Place of supply</div>
                    <div class="fact-val" style="white-space: normal;">{{ $invoice->placeOfSupply->name }}@if ($invoice->placeOfSupply->gst_code) ({{ $invoice->placeOfSupply->gst_code }})@endif</div>
                </td>
            @endif
            {{-- Rule 46(p): every tax invoice states whether tax is payable on
                 reverse charge - "No" is a required statement, not an omission. --}}
            <td>
                <div class="fact-lbl">Reverse charge</div>
                @if ($invoice->reverse_charge)
                    <div class="fact-val accent">Yes · Section 9(3)/9(4)</div>
                @else
                    <div class="fact-val">No</div>
                @endif
            </td>
            @if ($showDue)
                <td class="fact-due">
                    <div class="fact-lbl">{{ $dueLabel }}</div>
                    <div class="fact-val">{{ $currencySymbol }}{{ $inr($payableAmount) }}</div>
                </td>
            @endif
        </tr>
    </table>

    {{-- ========== E-INVOICE (Rule 48(4)) ========== --}}
    @if ($invoice->irn)
        <table class="no-break" style="width: 100%; margin-top: 8px; border-collapse: collapse; border: 1px solid {{ $t['divider'] ?? '#cccccc' }};">
            <tr>
                <td style="vertical-align: middle; padding: 6px 8px;">
                    <div class="x-small"><span class="muted upper">IRN</span> <span class="mono">{{ $invoice->irn }}</span></div>
                    <div class="x-small" style="margin-top: 3px;">
                        @if ($invoice->irn_ack_number)<span class="muted upper">Ack no.</span> <span class="mono">{{ $invoice->irn_ack_number }}</span>@endif
                        @if ($invoice->irn_ack_number && $invoice->irn_ack_date)<span class="muted"> · </span>@endif
                        @if ($invoice->irn_ack_date)<span class="muted upper">Ack date</span> {{ $invoice->irn_ack_date->format('d M Y, h:i A') }}@endif
                    </div>
                </td>
                @if ($invoice->irn_signed_qr)
                    <td style="width: {{ $irnQr + 12 }}px; padding: 5px; text-align: right; vertical-align: middle;">
                        <img src="{{ \App\Support\EInvoiceQr::svgDataUri($invoice->irn_signed_qr, $irnQr) }}" alt="E-invoice QR code" width="{{ $irnQr }}" height="{{ $irnQr }}" style="width: {{ $irnQr }}px; height: {{ $irnQr }}px;">
                    </td>
                @endif
            </tr>
        </table>
    @endif

    {{-- ========== BILL TO + TRANSPORTER ========== --}}
    @php
        $hasShipTo = $invoice->hasSeparateShipTo();
        $shipState = $invoice->shipToState ?? null;
        // Layout: one column when no transporter+no ship-to; two when exactly
        // one exists; three when both (bill / ship / transporter).
        $cols = 1 + ($hasShipTo ? 1 : 0) + ($hasTransporter ? 1 : 0);
        $colWidth = round(100 / $cols, 2) . '%';
    @endphp

    <table class="parties" style="width:100%;">
        <tr>
            <td style="vertical-align: top; width: {{ $colWidth }}; padding: 0 14px 0 0;">
                <div class="label">Billed to</div>
                <div class="party-name">{{ $cust->name }}</div>
                @php
                    // A buyer outside India has no Indian state: print city and
                    // country only, not "Foreign Country · State 96". Empty
                    // lines are skipped so they do not print as gaps.
                    $custForeign = in_array($cust->state?->gst_code, ['96', '97'], true)
                        || ($cust->country && strcasecmp(trim($cust->country), 'India') !== 0);
                    $custStreet = trim(($cust->address_line1 ?? '') . ($cust->address_line2 ? ', ' . $cust->address_line2 : ''), ' ,');
                    $custPlace = $custForeign
                        ? trim(($cust->city ?? '') . ' ' . ($cust->postal_code ?? ''))
                        : place_line($cust->city, $cust->state?->name, $cust->postal_code);
                    $custStateCode = $custForeign ? null : $cust->state?->gst_code;
                @endphp
                <div class="party-lines">
                    @if ($custStreet !== ''){{ $custStreet }}<br>@endif
                    @if ($custPlace !== ''){{ $custPlace }}@if ($cust->country), @endif @endif
                    {{ $cust->country }}
                </div>
                @if ($cust->gstin || $custStateCode)
                    <div class="x-small" style="margin-top: 3px;">
                        @if ($cust->gstin)<span class="muted upper">GSTIN</span> <span class="mono bold">{{ $cust->gstin }}</span>@endif
                        @if ($cust->gstin && $custStateCode)@if ($cols > 2)<br>@else<span class="muted"> · </span>@endif @endif
                        @if ($custStateCode)<span class="num"><span class="muted upper">State code</span> <span class="mono bold">{{ $custStateCode }}</span></span>@endif
                    </div>
                @endif
                @if ($cust->phone || $cust->email)
                    <div class="x-small muted" style="margin-top: 2px;">{{ $cust->phone }}{{ $cust->phone && $cust->email ? ' · ' : '' }}{{ $cust->email }}</div>
                @endif
            </td>
            @if ($hasShipTo)
                <td style="vertical-align: top; width: {{ $colWidth }}; padding: 0 14px; border-left: 1px solid {{ $t['divider'] }};">
                    <div class="label">Ship to</div>
                    @if ($invoice->ship_to_name)
                        <div class="party-name">{{ $invoice->ship_to_name }}</div>
                    @endif
                    <div class="party-lines">
                        @if ($invoice->ship_to_address_line1){{ $invoice->ship_to_address_line1 }}@endif
                        @if ($invoice->ship_to_address_line2), {{ $invoice->ship_to_address_line2 }}@endif
                        @if ($invoice->ship_to_address_line1)<br>@endif
                        {{ place_line($invoice->ship_to_city, $shipState?->name, $invoice->ship_to_postal_code) }}
                    </div>
                    @if ($invoice->ship_to_gstin || $shipState?->gst_code)
                        <div class="x-small" style="margin-top: 3px;">
                            @if ($invoice->ship_to_gstin)<span class="muted upper">GSTIN</span> <span class="mono bold">{{ $invoice->ship_to_gstin }}</span>@endif
                            @if ($invoice->ship_to_gstin && $shipState?->gst_code)@if ($cols > 2)<br>@else<span class="muted"> · </span>@endif @endif
                            @if ($shipState?->gst_code)<span class="muted upper">State code</span> <span class="mono bold">{{ $shipState->gst_code }}</span>@endif
                        </div>
                    @endif
                </td>
            @endif
            @if ($hasTransporter)
                <td style="vertical-align: top; width: {{ $colWidth }}; padding: 0 0 0 14px; border-left: 1px solid {{ $t['divider'] }};">
                    <div class="label">Transporter</div>
                    <table style="width: 100%; margin-top: 2px;">
                        @if ($invoice->transporter_name)
                            <tr><td class="x-small muted" style="padding: 1px 8px 1px 0; width: 85px;">Transporter</td><td class="small">{{ $invoice->transporter_name }}</td></tr>
                        @endif
                        @if ($invoice->transporter_id)
                            <tr><td class="x-small muted" style="padding: 1px 8px 1px 0;">Transporter ID</td><td class="small mono">{{ $invoice->transporter_id }}</td></tr>
                        @endif
                        @if ($invoice->vehicle_number)
                            <tr><td class="x-small muted" style="padding: 1px 8px 1px 0;">Vehicle no.</td><td class="small mono">{{ $invoice->vehicle_number }}</td></tr>
                        @endif
                        @if ($invoice->transport_mode)
                            <tr><td class="x-small muted" style="padding: 1px 8px 1px 0;">Mode</td><td class="small">{{ $invoice->transport_mode }}</td></tr>
                        @endif
                        @if ($invoice->eway_bill_number)
                            <tr><td class="x-small muted" style="padding: 1px 8px 1px 0;">E-way bill</td><td class="small mono">{{ $invoice->eway_bill_number }}@if ($invoice->eway_bill_date) <span class="muted">dt. {{ $invoice->eway_bill_date->format('d M Y') }}</span>@endif</td></tr>
                        @endif
                    </table>
                </td>
            @endif
        </tr>
    </table>

    {{-- ========== ITEMS ========== --}}
    @php
        // Only show the discount column if at least one line carries a discount -
        // keeps the invoice clean when not used.
        $hasDiscount = $invoice->items->sum(fn ($i) => (float) ($i->discount ?? 0)) > 0;
    @endphp
    <table class="items">
        <thead>
            <tr>
                <th style="width: {{ $tw(10) }};">#</th>
                {{-- The widths below are what the figures need (padding comes on
                     top); the description takes everything that is left. --}}
                <th>Description</th>
                <th style="width: {{ $tw(48) }};">HSN/SAC</th>
                <th class="tr" style="width: {{ $tw(46) }};">Qty</th>
                <th class="tr" style="width: {{ $tw(56) }};">Rate {{ $currencySymbol }}</th>
                @if ($hasDiscount)
                    <th class="tr" style="width: {{ $tw(46) }};">Discount</th>
                @endif
                <th class="tr" style="width: {{ $tw(62) }};">Taxable {{ $currencySymbol }}</th>
                {{-- Rate and tax side by side, so every line is one row: stacked
                     in one column they doubled each row's height and a long
                     invoice ran onto more pages. --}}
                <th class="tr" style="width: {{ $tw(30) }};">{{ $invoice->is_interstate ? 'IGST' : 'GST' }} %</th>
                <th class="tr" style="width: {{ $tw(50) }};">{{ $invoice->is_interstate ? 'IGST' : 'GST' }} {{ $currencySymbol }}</th>
                <th class="tr" style="width: {{ $tw(66) }};">Amount {{ $currencySymbol }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $idx => $item)
                @php
                    // Resolve what to show as the line identifier vs supplementary text.
                    //   • product linked + custom description differs → show both (product
                    //     name as bold heading, description as smaller gray subline)
                    //   • product linked + description matches product name (or is blank/junk)
                    //     → show product name only (avoid duplication)
                    //   • no product linked → show description as the identifier
                    $productName = $item->product?->name;
                    $descRaw = trim((string) $item->description);
                    $descIsJunk = $descRaw === '' || preg_match('/^0+(\.0+)?$/', $descRaw) === 1;
                    $primary = $productName ?: ($descIsJunk ? '' : $descRaw);
                    $secondary = ($productName && ! $descIsJunk && strcasecmp($descRaw, $productName) !== 0) ? $descRaw : null;
                @endphp
                <tr>
                    <td class="muted">{{ $idx + 1 }}</td>
                    <td>
                        <div class="item-name">{{ $primary }}</div>
                        @if ($secondary)
                            <div class="item-note">{{ $secondary }}</div>
                        @endif
                    </td>
                    <td class="mono">{{ $item->hsn_sac }}</td>
                    <td class="tr mono">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->unit }}</td>
                    <td class="tr mono">{{ $inr($item->rate) }}</td>
                    @if ($hasDiscount)
                        <td class="tr mono">{{ (float) ($item->discount ?? 0) > 0 ? '-' . $inr($item->discount) : '-' }}</td>
                    @endif
                    @php $lineTax = (float) $item->cgst_amount + (float) $item->sgst_amount + (float) $item->igst_amount; @endphp
                    <td class="tr mono">{{ $inr($item->amount) }}</td>
                    @php
                        // Exempt and non-GST lines say so instead of "0" (nil rated
                        // and every older 0% line print as before).
                        $lineCategory = in_array($item->tax_category ?? null, ['exempt', 'non_gst'], true) ? \App\Support\TaxCategory::label($item->tax_category) : null;
                        $lineCess = (float) ($item->cess_amount ?? 0);
                    @endphp
                    <td class="tr mono">@if ($lineCategory)<span class="x-small">{{ $lineCategory }}</span>@else{{ (0 + (float) $item->gst_rate) }}{{ $invoice->reverse_charge ? ' RCM' : '' }}@endif</td>
                    <td class="tr mono">{{ $invoice->reverse_charge ? '-' : $inr($lineTax) }}@if ($lineCess > 0)<div class="x-small muted">Cess {{ rtrim(rtrim(number_format((float) $item->cess_rate, 3), '0'), '.') }}%: {{ $inr($lineCess) }}</div>@endif</td>
                    <td class="tr mono bold line-amt">{{ $inr($item->total) }}</td>
                </tr>
            @endforeach
            {{-- The column totals, so the lines can be checked against the bill.
                 Quantities add up only when every line has the same unit. --}}
            @if ($invoice->items->count() > 1)
                @php
                    $units = $invoice->items->map(fn ($i) => strtoupper(trim((string) $i->unit)))->unique();
                    $sumTax = $invoice->items->sum(fn ($i) => (float) $i->cgst_amount + (float) $i->sgst_amount + (float) $i->igst_amount);
                    $sumCess = $invoice->items->sum(fn ($i) => (float) ($i->cess_amount ?? 0));
                @endphp
                <tr class="sum">
                    <td></td>
                    <td>Total</td>
                    <td></td>
                    <td class="tr mono">@if ($units->count() === 1){{ rtrim(rtrim(number_format((float) $invoice->items->sum(fn ($i) => (float) $i->quantity), 3), '0'), '.') }} {{ $invoice->items->first()->unit }}@endif</td>
                    <td></td>
                    @if ($hasDiscount)
                        <td class="tr mono">-{{ $inr($invoice->items->sum(fn ($i) => (float) ($i->discount ?? 0))) }}</td>
                    @endif
                    <td class="tr mono">{{ $inr($invoice->items->sum(fn ($i) => (float) $i->amount)) }}</td>
                    <td></td>
                    <td class="tr mono">{{ $invoice->reverse_charge ? '-' : $inr($sumTax) }}@if ($sumCess > 0)<div class="x-small muted">Cess {{ $inr($sumCess) }}</div>@endif</td>
                    <td class="tr mono">{{ $inr($invoice->items->sum(fn ($i) => (float) $i->total)) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    {{-- ========== HSN-wise summary (required for GSTR-1; only when multiple HSNs) ========== --}}
    @if ($showHsnSummary)
        <table class="hsn-summary no-break">
            <thead>
                <tr>
                    <th>HSN/SAC</th>
                    <th class="tr" style="width: {{ $tw(50) }};">GST %</th>
                    <th class="tr" style="width: {{ $tw(85) }};">Taxable {{ $currencySymbol }}</th>
                    @if ($invoice->is_interstate)
                        <th class="tr" style="width: {{ $tw(85) }};">IGST {{ $currencySymbol }}</th>
                    @else
                        <th class="tr" style="width: {{ $tw(85) }};">CGST {{ $currencySymbol }}</th>
                        <th class="tr" style="width: {{ $tw(85) }};">{{ $invoice->stateTaxLabel() }} {{ $currencySymbol }}</th>
                    @endif
                    @if ($hsnSummary->sum('cess') > 0)
                        <th class="tr" style="width: {{ $tw(75) }};">Cess {{ $currencySymbol }}</th>
                    @endif
                    <th class="tr" style="width: {{ $tw(85) }};">Total tax {{ $currencySymbol }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($hsnSummary as $row)
                    <tr>
                        <td class="mono">{{ $row['hsn'] }}</td>
                        <td class="tr mono">{{ (0 + (float) $row['rate']) }}</td>
                        <td class="tr mono">{{ $inr($row['taxable']) }}</td>
                        @if ($invoice->is_interstate)
                            <td class="tr mono">{{ $inr($row['igst']) }}</td>
                        @else
                            <td class="tr mono">{{ $inr($row['cgst']) }}</td>
                            <td class="tr mono">{{ $inr($row['sgst']) }}</td>
                        @endif
                        @if ($hsnSummary->sum('cess') > 0)
                            <td class="tr mono">{{ $inr($row['cess']) }}</td>
                        @endif
                        <td class="tr mono bold">{{ $inr($row['total_tax']) }}</td>
                    </tr>
                @endforeach
                <tr class="sum">
                    <td>Total</td>
                    <td></td>
                    <td class="tr mono">{{ $inr($hsnSummary->sum('taxable')) }}</td>
                    @if ($invoice->is_interstate)
                        <td class="tr mono">{{ $inr($hsnSummary->sum('igst')) }}</td>
                    @else
                        <td class="tr mono">{{ $inr($hsnSummary->sum('cgst')) }}</td>
                        <td class="tr mono">{{ $inr($hsnSummary->sum('sgst')) }}</td>
                    @endif
                    @if ($hsnSummary->sum('cess') > 0)
                        <td class="tr mono">{{ $inr($hsnSummary->sum('cess')) }}</td>
                    @endif
                    <td class="tr mono">{{ $inr($hsnSummary->sum('total_tax')) }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    {{-- ========== SUMMARY ==========
         Two columns, the way most Indian tax invoices are laid out: what the
         buyer needs in order to pay (amount in words, bank, UPI) beside the
         totals, and the terms beside the signature. Stacked one under the
         other they left the space beside the totals empty and pushed an
         ordinary one-copy invoice onto a second page. --}}
    {{-- One block to the end: totals, terms, signature and footer move to the
         next page together, so a signature never stands alone on a sheet. --}}
    <div class="no-break">
    <table style="width: 100%; margin-top: {{ $tight ? 6 : 8 }}px;" class="no-break">
        <tr>
            <td style="width: 57%; vertical-align: top; padding-right: 12px;">
                <div class="label">Amount in words (INR)</div>
                <div class="aiw-text">{{ $amountInWords }}</div>

                @if ($invoice->zeroRatedEndorsement())
                    {{-- Rule 46 proviso: an export / SEZ invoice carries this endorsement. --}}
                    <div style="margin-top: 6px; padding: 6px 9px; border: {{ $print ? '1px solid #111111' : '1.5px solid #167c88' }}; background: {{ $print ? '#ffffff' : '#ecfeff' }}; border-radius: 3px;">
                        <div style="font-size: {{ $fs(9.5) }}; font-weight: bold; color: {{ $print ? '#111111' : '#134e4a' }}; letter-spacing: 0.3px;">{{ $invoice->zeroRatedEndorsement() }}</div>
                        @if ($invoice->isUnderLut() && $invoice->company?->lut_number)
                            <div style="font-size: {{ $fs(9) }}; color: {{ $print ? '#111111' : '#134e4a' }}; margin-top: 2px;">LUT / Bond No.: {{ $invoice->company->lut_number }}</div>
                        @endif
                    </div>
                @endif

                @if ($invoice->reverse_charge)
                    {{-- Section 9(3)/9(4) CGST + Rule 46(p): mandatory declaration
                         that the recipient is liable for tax on RCM supply. --}}
                    <div style="margin-top: 6px; padding: 6px 9px; border: 1.5px solid {{ $print ? '#111111' : '#b45309' }}; background: {{ $print ? '#ffffff' : '#fef3c7' }}; border-radius: 3px;">
                        <div style="font-size: {{ $fs(9) }}; font-weight: bold; color: {{ $print ? '#111111' : '#78350f' }}; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px;">Tax payable on reverse charge basis</div>
                        <div style="font-size: {{ $fs(9) }}; color: {{ $print ? '#111111' : '#78350f' }};">
                            GST on this supply is to be paid by the recipient directly to the
                            government under <strong>Section 9(3)/9(4) of the CGST Act 2017</strong>.
                            The supplier is not collecting tax on this invoice; the rate is shown
                            on each line for reference.
                        </div>
                    </div>
                @endif

                @if ($c->declaration)
                    <div class="note-card" style="margin-top: 6px;">
                        <div class="note-lbl">Declaration</div>
                        <div style="font-style: italic;">{{ $c->declaration }}</div>
                    </div>
                @endif

                {{-- Payment details (and the UPI QR while something is owed) --}}
                @if ($c->bank_name || $c->bank_account_number || $c->upi_id)
                    <div class="pay-box">
                        <div class="label">{{ $isCancelled ? 'Bank details' : 'Payment details' }}</div>
                        <table style="width: 100%;">
                            <tr>
                                <td style="vertical-align: top;">
                                    <table style="width: 100%; font-size: {{ $fs(10) }}; line-height: 1.25;">
                                        @if ($c->bank_account_name)
                                            <tr>
                                                <td class="x-small muted upper" style="width: {{ $fs(52) }}; padding-right: 6px;">Payee</td>
                                                <td class="bold">{{ $c->bank_account_name }}</td>
                                            </tr>
                                        @endif
                                        @if ($c->bank_name)
                                            <tr>
                                                <td class="x-small muted upper" style="width: {{ $fs(52) }}; padding-right: 6px;">Bank</td>
                                                <td class="bold">{{ $c->bank_name }}@if ($c->bank_branch), {{ $c->bank_branch }}@endif</td>
                                            </tr>
                                        @endif
                                        @if ($c->bank_account_number)
                                            <tr>
                                                <td class="x-small muted upper" style="padding-right: 6px;">A/c no.</td>
                                                <td class="mono bold">{{ $c->bank_account_number }}@if ($c->bankAccountTypeLabel())<span class="x-small muted"> ({{ $c->bankAccountTypeLabel() }})</span>@endif</td>
                                            </tr>
                                        @endif
                                        @if ($c->bank_ifsc)
                                            <tr>
                                                <td class="x-small muted upper" style="padding-right: 6px;">IFSC</td>
                                                <td class="mono bold">{{ $c->bank_ifsc }}</td>
                                            </tr>
                                        @endif
                                        @if ($c->upi_id)
                                            <tr>
                                                <td class="x-small muted upper" style="padding-right: 6px;">UPI</td>
                                                <td class="mono bold accent">{{ $c->upi_id }}</td>
                                            </tr>
                                        @endif
                                    </table>
                                </td>
                                @if ($showUpiQr)
                                    <td style="vertical-align: top; width: {{ $qrSize + 12 }}px; text-align: center; padding-left: 8px;">
                                        <div class="qr-box">
                                            <img src="{{ $qrDataUri }}" alt="UPI payment QR" style="width: {{ $qrSize }}px; height: {{ $qrSize }}px; display: block; margin: 0 auto;">
                                        </div>
                                        <div class="x-small bold accent" style="margin-top: 2px;">Scan & pay</div>
                                        <div class="x-small muted">{{ $currencySymbol }}{{ $inr($payableAmount) }}</div>
                                    </td>
                                @endif
                            </tr>
                        </table>
                    </div>
                @endif
            </td>
            <td style="width: 43%; vertical-align: top;">
                <div class="totals-box">
                    <table class="totals">
                        <tr>
                            <td class="muted">Taxable value</td>
                            <td class="tr mono">{{ $currencySymbol }}{{ $inr($invoice->subtotal) }}</td>
                        </tr>
                        @if ($invoice->reverse_charge)
                            {{-- RCM: tax shown as "0 (payable by recipient)" so the recipient sees the line was
                                 considered but not collected. --}}
                            @if ($invoice->is_interstate)
                                <tr><td class="muted">IGST <span class="x-small">(payable by recipient)</span></td><td class="tr mono x-small">{{ $currencySymbol }}0</td></tr>
                            @else
                                <tr><td class="muted">CGST <span class="x-small">(payable by recipient)</span></td><td class="tr mono x-small">{{ $currencySymbol }}0</td></tr>
                                <tr><td class="muted">{{ $invoice->stateTaxLabel() }} <span class="x-small">(payable by recipient)</span></td><td class="tr mono x-small">{{ $currencySymbol }}0</td></tr>
                            @endif
                        @elseif ($invoice->is_interstate)
                            <tr><td class="muted">IGST</td><td class="tr mono">{{ $currencySymbol }}{{ $inr($invoice->total_igst) }}</td></tr>
                        @else
                            <tr><td class="muted">CGST</td><td class="tr mono">{{ $currencySymbol }}{{ $inr($invoice->total_cgst) }}</td></tr>
                            <tr><td class="muted">{{ $invoice->stateTaxLabel() }}</td><td class="tr mono">{{ $currencySymbol }}{{ $inr($invoice->total_sgst) }}</td></tr>
                        @endif
                        @if ((float) ($invoice->total_cess ?? 0) > 0)
                            <tr><td class="muted">Compensation cess</td><td class="tr mono">{{ $currencySymbol }}{{ $inr($invoice->total_cess) }}</td></tr>
                        @endif
                        @if ((float) $invoice->round_off != 0)
                            <tr><td class="muted x-small">Round off</td><td class="tr mono x-small">{{ $inr($invoice->round_off) }}</td></tr>
                        @endif
                        <tr class="total">
                            <td>Grand Total</td>
                            <td class="tr mono">{{ $currencySymbol }}{{ $inr($invoice->grand_total) }}</td>
                        </tr>
                        @if ((float) $invoice->paid_amount > 0 || (float) $invoice->credited_amount > 0)
                            @php
                                $balance = (float) $invoice->balance;
                                $balanceLabel = $balance < 0
                                    ? ((float) $invoice->credited_amount > 0 ? 'Refund due to customer' : 'Advance (overpaid)')
                                    : 'Balance due';
                                $balanceStr = ($balance < 0 ? '-' : '') . $currencySymbol . $inr(abs($balance));
                            @endphp
                            {{-- Every amount that moves the balance is listed, so the rows add up. --}}
                            @if ((float) $invoice->credited_amount > 0)
                                <tr>
                                    <td class="muted" style="padding-top: 7px;">Less credit notes</td>
                                    <td class="tr mono muted" style="padding-top: 7px;">{{ $currencySymbol }}{{ $inr($invoice->credited_amount) }}</td>
                                </tr>
                            @endif
                            @if ((float) $invoice->paid_amount > 0)
                                <tr>
                                    <td class="muted" style="padding-top: {{ (float) $invoice->credited_amount > 0 ? '3' : '7' }}px;">Paid</td>
                                    <td class="tr mono muted" style="padding-top: {{ (float) $invoice->credited_amount > 0 ? '3' : '7' }}px;">{{ $currencySymbol }}{{ $inr($invoice->paid_amount) }}</td>
                                </tr>
                            @endif
                            <tr class="last">
                                <td class="bold" style="padding-top: 5px; border-top: 1px solid {{ $t['divider'] }};">{{ $balanceLabel }}</td>
                                <td class="tr mono bold accent" style="padding-top: 5px; border-top: 1px solid {{ $t['divider'] }}; font-size: {{ $fs(11) }};">{{ $balanceStr }}</td>
                            </tr>
                        @endif
                    </table>
                </div>
            </td>
        </tr>
    </table>

    {{-- ========== TERMS + SIGNATURE ========== --}}
    <table style="width: 100%; margin-top: {{ $tight ? 5 : 8 }}px;" class="no-break">
        <tr>
            <td style="width: 57%; vertical-align: bottom; padding-right: 12px;">
                @if ($invoice->terms)
                    <div class="note-card" style="margin-top: 0;">
                        <div class="note-lbl">Terms &amp; conditions</div>
                        <div style="white-space: pre-line;">{{ $invoice->terms }}</div>
                    </div>
                @endif
                @if ($invoice->notes)
                    <div class="note-card">
                        <div class="note-lbl">Notes</div>
                        <div style="white-space: pre-line;">{{ $invoice->notes }}</div>
                    </div>
                @endif
            </td>
            <td style="width: 43%; vertical-align: bottom; text-align: right;">
                {{-- "For <business>", the signature (or room to sign), then the
                     signatory line: the usual order on an Indian tax invoice. --}}
                @include('partials.pdf-signatory', ['c' => $c, 'line' => $t['divider'], 'room' => $tight ? 40 : 52, 'nameSize' => $fs(9.5), 'lineSize' => $fs(8.5), 'lineColor' => $t['muted']])
            </td>
        </tr>
    </table>

    <div class="x-small muted" style="margin-top: {{ $tight ? 4 : 8 }}px;">
        <strong>E. &amp; O.E.</strong> (Errors &amp; Omissions Excepted) · Subject to <strong>{{ $jurisdictionCity }}</strong> jurisdiction
    </div>

    {{-- One footer line. The byline is the trade for the service (every invoice
         reaches another business owner); dompdf renders the link as a real
         clickable annotation, attributable via UTM. --}}
    <div class="foot">This is a computer-generated {{ $invoice->docWord() }}.@if (! $invoice->company->signature_path) It does not require a physical signature.@endif
        <a href="https://apnainvoice.com/?utm_source=invoice_pdf&utm_medium=pdf&utm_campaign=byline" style="color: #6b7280; text-decoration: none;">· Made with Apna Invoice · apnainvoice.com</a></div>
    </div>
</div>
@endforeach

</body>
</html>
