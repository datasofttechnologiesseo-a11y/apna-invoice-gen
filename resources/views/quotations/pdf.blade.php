@php
    // Indian (lakh/crore) money formatter - $inr(1234567) → "12,34,567"
    // (whole amounts without ".00", real paise kept; see inr()).
    $inr = fn ($n, $d = 2) => inr($n, $d);

    $c = $quotation->company;
    $cust = $quotation->customer;
    $number = $quotation->quote_number ?: 'DRAFT · ' . ($c->nextQuoteNumber() ?? 'preview');

    // Ink-saver mode is the DEFAULT. The PDF is mostly downloaded to print and
    // sign, so we should not burn toner on a teal/amber design unless the
    // operator explicitly asked for color (?color=1).
    //
    // Palette: in print mode everything resolves to greys + a single dark
    // accent. In color mode we use the brand teal + amber stripe.
    $print = $print ?? true;
    // The largest type that does not cost a page (App\Support\PdfFit); $fs never
    // goes below what is comfortable on paper.
    $size = $size ?? 'large';
    $tight = $size === 'tight';
    [$scale, $floor] = ['large' => [1.3, 10.4], 'medium' => [1.2, 9.8], 'normal' => [1.08, 9.3], 'tight' => [1.02, 9.4]][$size];
    $fs = fn (float $px) => round(max($px * $scale, $floor), 1) . 'px';
    $tableScale = min($scale, 1.18);
    $ts = fn (float $px) => round(max($px * $tableScale, min($floor, 9.8)), 1) . 'px';
    $hasDiscount = $quotation->items->sum(fn ($i) => (float) $i->discount) > 0;
    $copyLabels = $copyLabels ?? [null];
    $isChallan = $quotation->docType() === 'challan';
    $palette = $print ? [
        'accent'        => '#111111',
        'accent_soft'   => '#f5f5f5',  // very light grey for header bands (low ink)
        'title'         => '#111111',
        'rule'          => '#a3a3a3',
        'rule_strong'   => '#444444',
        'tbl_head_bg'   => '#f0f0f0',
        'tbl_head_color'=> '#111111',
        'grand_bg'      => '#f0f0f0',
        'grand_color'   => '#111111',
        'subject_bar'   => '#666666',
        'subject_bg'    => '#fafafa',
        'bank_border'   => '#888888',
        'bank_bg'       => '#fafafa',
        'disc_border'   => '#888888',
        'disc_bg'       => '#fafafa',
        'disc_color'    => '#222222',
        'sig_line'      => '#999999',
    ] : [
        'accent'        => '#167c88',
        'accent_soft'   => '#eefbfc',
        'title'         => '#167c88',
        'rule'          => '#b6bcc6',
        'rule_strong'   => '#167c88',
        'tbl_head_bg'   => '#167c88',
        'tbl_head_color'=> '#ffffff',
        'grand_bg'      => '#167c88',
        'grand_color'   => '#ffffff',
        'subject_bar'   => '#167c88',
        'subject_bg'    => '#eefbfc',
        'bank_border'   => '#167c88',
        'bank_bg'       => '#eefbfc',
        'disc_border'   => '#b45309',
        'disc_bg'       => '#fffbeb',
        'disc_color'    => '#78350f',
        'sig_line'      => '#999999',
    ];

    // Indian convention: prefix B2B (registered) customer names with "M/s".
    // Skip for B2C (no GSTIN) - looks odd on individual buyers.
    $custNameDisplay = ($cust?->gstin ? 'M/s ' : '') . ($cust?->name ?? '-');

    // Parse Terms into a numbered list when the user has typed lines that
    // already start with "1." / "1)" - we render them as a clean ordered list.
    // Otherwise we fall back to whitespace-preserved free text.
    $termLines = [];
    if ($quotation->terms) {
        foreach (preg_split('/\r?\n/', $quotation->terms) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            // Strip "1." / "1)" / "(1)" prefix so we re-number consistently.
            $line = preg_replace('/^\(?\d+\)?[\.\)]\s*/', '', $line);
            $termLines[] = $line;
        }
    }

    $hasBankDetails = $c->bank_name && $c->bank_account_number && $c->bank_ifsc;
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $quotation->docTitle() }} {{ $number }}</title>
    <style>
        @page { size: A4; margin: 10mm 12mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 0; font-family: DejaVu Sans, sans-serif; font-size: {{ $fs(10) }}; color: #111; line-height: 1.2; }
        .page { padding: 3mm 0 0; border-top: 2px solid {{ $palette['accent'] }}; }
        h1, h2, h3 { margin: 0; }
        .title { font-size: {{ $quotation->isQuote() ? 24 : 18 }}px; font-weight: 700; letter-spacing: {{ $quotation->isQuote() ? 2 : 1 }}px; text-transform: uppercase; color: {{ $palette['title'] }}; line-height: 1; }
        .co-name { font-weight: 700; font-size: {{ $tight ? 16 : 18 }}px; line-height: 1.2; margin-bottom: 3px; }
        .small { font-size: {{ $fs(9) }}; }
        .x-small { font-size: {{ $fs(8.5) }}; }
        .muted { color: #3f3f46; }
        /* Figures in the page's own face, as on the invoice: the thin typewriter
           face was the hardest thing on the page to read. */
        .mono { font-family: DejaVu Sans, sans-serif; letter-spacing: 0.2px; }
        table.items td.tr { white-space: nowrap; }
        .tr { text-align: right; }
        .tl { text-align: left; }
        .tc { text-align: center; }
        .bold { font-weight: bold; }
        .upper { text-transform: uppercase; letter-spacing: 0.8px; }

        table { border-spacing: 0; }
        .header-table { width: 100%; border-collapse: collapse; padding-top: 2mm; }
        .header-table td { vertical-align: top; padding: 0; }
        .label { font-size: {{ $fs(8.2) }}; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; color: #3f3f46; margin-bottom: 2px; }

        /* Number, dates and place of supply in one band, as on the invoice. */
        .facts { width: 100%; border-collapse: collapse; margin-top: 3mm; }
        .facts td { padding: 5px 9px 7px; border: 1px solid {{ $palette['rule'] }}; vertical-align: top; }
        .facts .val { font-size: {{ $fs(9.8) }}; font-weight: bold; }

        .parties { width: 100%; border-collapse: collapse; margin-top: 3mm; }
        .parties td { vertical-align: top; }
        .party-name { font-size: {{ $fs(10.5) }}; font-weight: bold; }
        .details td { padding: 0 10px 2px 0; font-size: {{ $fs(8.6) }}; }
        .details td.lbl { color: #3f3f46; white-space: nowrap; }

        .subject-row { margin-top: 3mm; padding: 4px 8px 6px; border-left: 3px solid {{ $palette['subject_bar'] }}; background: {{ $palette['subject_bg'] }}; font-size: {{ $fs(10) }}; font-weight: bold; }
        .subject-row .lbl { color: #3f3f46; font-weight: normal; margin-right: 4px; }

        .intro { margin-top: 2.5mm; font-size: {{ $fs(9) }}; }

        table.items { width: 100%; border-collapse: collapse; margin-top: 3mm; }
        table.items th { white-space: nowrap; background: {{ $palette['tbl_head_bg'] }}; color: {{ $palette['tbl_head_color'] }}; padding: 4px 6px 6px; font-size: {{ $ts(9) }}; text-transform: uppercase; letter-spacing: 0.5px; border: 1px solid {{ $palette['rule_strong'] }}; }
        table.items td { border: 1px solid {{ $palette['rule'] }}; padding: 4px 6px 6px; vertical-align: top; font-size: {{ $ts(10) }}; line-height: 1.12; }

        .totals { width: 100%; border-collapse: collapse; }
        .totals td { padding: 4px 9px 5px; border: 1px solid {{ $palette['rule'] }}; font-size: {{ $fs(9.2) }}; }
        .totals td.tr { white-space: nowrap; }
        .totals tr.grand td { background: {{ $palette['grand_bg'] }}; color: {{ $palette['grand_color'] }}; font-weight: bold; font-size: {{ $fs(11) }}; }

        /* What the buyer needs beside the totals, the terms beside the signature. */
        .summary { width: 100%; border-collapse: collapse; margin-top: 3mm; }
        .summary > tbody > tr > td, .summary > tr > td { vertical-align: top; }
        .bank-block { margin-top: 2.5mm; padding: 5px 9px 7px; border: 1px solid {{ $palette['rule'] }}; }
        .bank-grid { width: 100%; border-collapse: collapse; }
        .bank-grid td { padding: 0 0 2px; vertical-align: top; font-size: {{ $fs(8.8) }}; }
        .bank-grid td.lbl { color: #3f3f46; width: {{ $fs(56) }}; }

        .terms ol { margin: 0; padding-left: 18px; }
        .terms ol li { font-size: {{ $fs(8.6) }}; }

        .disclaimer { margin-top: 3mm; padding: 4px 9px 6px; border: 1px solid {{ $palette['disc_border'] }}; color: {{ $palette['disc_color'] }}; font-size: {{ $fs(8.4) }}; }

        .acceptance { margin-top: 3mm; border: 1px solid {{ $palette['rule_strong'] }}; padding: 5px 9px 7px; font-size: {{ $fs(8.8) }}; }
        .acceptance .signrow { width: 100%; margin-top: {{ $tight ? 7 : 10 }}mm; border-collapse: collapse; }
        .acceptance .signrow td { padding: 0; }
        .acceptance .signrow .line { border-top: 1px solid {{ $palette['sig_line'] }}; padding-top: 2px; font-size: {{ $fs(8.4) }}; color: #333; }

        .disclaimer, .acceptance, .bank-block, .totals, .summary { page-break-inside: avoid; }
        table.items tr { page-break-inside: avoid; }
        table.items thead { display: table-header-group; }
        .copy { font-size: {{ $fs(8.5) }}; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; margin-top: 5px; }
        @if ($tight)
        body { line-height: 1.12; }
        .header-table { padding-top: 0; }
        .facts, .parties, .subject-row, .summary, .disclaimer, .acceptance, table.items { margin-top: 2mm; }
        .facts td { padding: 3px 8px 5px; }
        .intro { margin-top: 1.5mm; }
        table.items th, table.items td { padding: 3px 6px 4px; line-height: 1.08; }
        .totals td { padding: 2.5px 8px 3.5px; }
        .bank-block { margin-top: 1.5mm; padding: 3px 8px 5px; }
        .bank-grid td { padding-bottom: 1px; }
        @endif
    </style>
</head>
<body>
@foreach ($copyLabels as $copyIndex => $copyLabel)
<div class="page"@if ($copyIndex > 0) style="page-break-before: always;"@endif>
    {{-- ─── Letterhead ─────────────────────────────────────────────────── --}}
    <table class="header-table">
        <tr>
            <td style="width: 60%;">
                @include('partials.pdf-logo', ['c' => $c])
                <div class="co-name">{{ $c->name }}</div>
                <div class="small">
                    {{ implode(', ', array_filter([$c->address_line1, $c->address_line2])) }}
                    @if ($c->city)<br>{{ $c->city }}@if ($c->state), {{ $c->state->name }}@endif @if ($c->postal_code) - {{ $c->postal_code }}@endif @endif
                    @if ($c->phone || $c->email)<br>{{ implode(' · ', array_filter([$c->phone, $c->email])) }}@endif
                    @if ($c->gstin)<br>GSTIN: <span class="mono bold">{{ $c->gstin }}</span>@endif
                    @if ($c->pan) · PAN: <span class="mono bold">{{ $c->pan }}</span>@endif
                </div>
            </td>
            <td style="width: 40%; text-align: right;">
                <div class="title">{{ $quotation->docTitle() }}</div>
                <div class="small muted" style="margin-top: 4px;">
                    @if ($quotation->docType() === 'proforma') Payment requested before supply · Not a tax invoice
                    @elseif ($quotation->docType() === 'challan') Goods sent without sale (Rule 55) · Not a tax invoice
                    @else Price proposal · Not a tax invoice
                    @endif
                </div>
                @if ($copyLabel)
                    <div class="copy">{{ $copyLabel }}</div>
                @endif
            </td>
        </tr>
    </table>

    {{-- ─── Key facts ──────────────────────────────────────────────────── --}}
    <table class="facts">
        <tr>
            <td>
                <div class="label">{{ $quotation->isQuote() ? 'Quote no.' : ($isChallan ? 'Challan no.' : 'Proforma no.') }}</div>
                <div class="val">{{ $number }}</div>
            </td>
            <td>
                <div class="label">Date</div>
                <div class="val">{{ $quotation->quote_date?->format('d M Y') }}</div>
            </td>
            <td>
                @if ($isChallan)
                    <div class="label">Purpose</div>
                    <div class="val">{{ $quotation->challanPurposeLabel() ?? '-' }}</div>
                @else
                    <div class="label">Valid until</div>
                    <div class="val">{{ $quotation->valid_until?->format('d M Y') ?? '-' }}</div>
                @endif
            </td>
            <td>
                <div class="label">Place of supply</div>
                <div class="val">{{ $cust?->state?->name ?? '-' }}@if ($cust?->state?->gst_code) ({{ $cust->state->gst_code }})@endif</div>
            </td>
        </tr>
    </table>

    {{-- ─── Customer, and what else the document says ──────────────────── --}}
    <table class="parties">
        <tr>
            <td style="width: 56%; padding: 0 14px 0 0;">
                <div class="label">{{ $quotation->isQuote() ? 'Quoted to' : ($isChallan ? 'Consignee' : 'Bill to') }}</div>
                <div class="party-name">{{ $custNameDisplay }}</div>
                <div class="small">
                    @php $custAddress = array_filter([implode(', ', array_filter([$cust?->address_line1, $cust?->address_line2])), place_line($cust?->city, $cust?->state?->name, $cust?->postal_code)]); @endphp
                    {!! implode('<br>', array_map('e', $custAddress)) !!}
                    @if ($cust?->phone || $cust?->email)<br>{{ implode(' · ', array_filter([$cust?->phone, $cust?->email])) }}@endif
                    @if ($cust?->gstin)<br>GSTIN: <span class="mono bold">{{ $cust->gstin }}</span>@endif
                </div>
            </td>
            <td style="width: 44%; padding: 0 0 0 14px; border-left: 1px solid {{ $palette['rule'] }};">
                <div class="label">Details</div>
                <table class="details">
                    <tr><td class="lbl">Tax</td><td>{{ $quotation->is_interstate ? 'Inter-state (IGST)' : 'Intra-state (CGST + ' . $quotation->stateTaxLabel() . ')' }}</td></tr>
                    @if ($quotation->reference)
                        <tr><td class="lbl">Customer ref.</td><td>{{ $quotation->reference }}</td></tr>
                    @endif
                    @if ($quotation->delivery_period)
                        <tr><td class="lbl">Delivery</td><td>{{ $quotation->delivery_period }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    {{-- ─── Subject + intro ───────────────────────────────────────────── --}}
    @if ($quotation->subject)
        <div class="subject-row">
            <span class="lbl">Sub:</span>{{ $quotation->subject }}
        </div>
    @endif

    @if ($quotation->isQuote())
        <div class="intro">
            Dear Sir / Madam,<br>
            @if ($quotation->reference)
                With reference to your enquiry ({{ $quotation->reference }}), we are pleased to submit our best quotation as below:
            @else
                We are pleased to submit our best quotation for the items / services listed below:
            @endif
        </div>
    @elseif ($quotation->docType() === 'proforma')
        <div class="intro">
            Dear Sir / Madam,<br>
            Please find our proforma invoice for the items / services listed below{{ $quotation->reference ? ', against your reference ' . $quotation->reference : '' }}.
        </div>
    @endif

    {{-- ─── Line items ─────────────────────────────────────────────────── --}}
    <table class="items">
        <thead>
            <tr>
                <th class="tl" style="width: 5%;">#</th>
                <th class="tl">Description</th>
                <th class="tl" style="width: 11%;">HSN/SAC</th>
                <th class="tr" style="width: 9%;">Qty</th>
                <th class="tr" style="width: 11%;">Rate (₹)</th>
                @if ($hasDiscount)<th class="tr" style="width: 9%;">Disc (₹)</th>@endif
                <th class="tr" style="width: 8%;">GST%</th>
                <th class="tr" style="width: 12%;">Amount (₹)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($quotation->items as $i => $item)
                @php
                    // Same product-name / description merge logic as the invoice PDF.
                    $productName = $item->product?->name ?? null;
                    $descRaw = trim((string) $item->description);
                    $descIsJunk = $descRaw === '' || preg_match('/^0+(\.0+)?$/', $descRaw) === 1;
                    $primary = $productName ?: ($descIsJunk ? '' : $descRaw);
                    $secondary = ($productName && ! $descIsJunk && strcasecmp($descRaw, $productName) !== 0) ? $descRaw : null;
                @endphp
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>
                        <div style="font-weight: bold;">{{ $primary }}</div>
                        @if ($secondary)
                            <div style="font-size: {{ $fs(9) }}; color: #3f3f46; margin-top: 2px;">{{ $secondary }}</div>
                        @endif
                    </td>
                    <td class="mono">{{ $item->hsn_sac }}</td>
                    <td class="tr">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->unit }}</td>
                    <td class="tr mono">{{ $inr($item->rate) }}</td>
                    @if ($hasDiscount)<td class="tr mono">{{ (float) $item->discount > 0 ? '-' . $inr($item->discount) : '-' }}</td>@endif
                    <td class="tr mono">{{ (0 + (float) $item->gst_rate) }}%</td>
                    <td class="tr mono">{{ $inr($item->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- ─── Amount in words and bank details, beside the totals ─────────── --}}
    <table class="summary">
        <tr>
            <td style="width: 54%; padding: 0 14px 0 0;">
                <div class="label">Amount in words</div>
                <div class="bold" style="font-size: {{ $fs(9) }};">{{ $amountInWords }}</div>
                @if ($hasBankDetails && ! $isChallan)
                    <div class="bank-block">
                        <div class="label">Bank details for advance payment</div>
                        <table class="bank-grid">
                            <tr><td class="lbl">Beneficiary</td><td>{{ $c->bank_account_name ?: $c->name }}</td></tr>
                            <tr><td class="lbl">Bank</td><td>{{ $c->bank_name }}@if ($c->bank_branch), {{ $c->bank_branch }}@endif</td></tr>
                            <tr><td class="lbl">A/c no.</td><td class="mono bold">{{ $c->bank_account_number }}@if ($c->bankAccountTypeLabel()) ({{ $c->bankAccountTypeLabel() }})@endif</td></tr>
                            <tr><td class="lbl">IFSC</td><td class="mono bold">{{ $c->bank_ifsc }}</td></tr>
                            @if ($c->upi_id)
                                <tr><td class="lbl">UPI</td><td class="mono bold">{{ $c->upi_id }}</td></tr>
                            @endif
                        </table>
                    </div>
                @endif
            </td>
            <td style="width: 46%; padding: 0;">
                <table class="totals">
                    <tr>
                        <td>Subtotal</td>
                        <td class="tr mono">₹ {{ $inr($quotation->subtotal) }}</td>
                    </tr>
                    @if (! $quotation->is_interstate)
                        <tr>
                            <td>CGST</td>
                            <td class="tr mono">₹ {{ $inr($quotation->total_cgst) }}</td>
                        </tr>
                        <tr>
                            <td>{{ $quotation->stateTaxLabel() }}</td>
                            <td class="tr mono">₹ {{ $inr($quotation->total_sgst) }}</td>
                        </tr>
                    @else
                        <tr>
                            <td>IGST</td>
                            <td class="tr mono">₹ {{ $inr($quotation->total_igst) }}</td>
                        </tr>
                    @endif
                    @if ((float) $quotation->round_off !== 0.0)
                        <tr>
                            <td class="muted">Round-off</td>
                            <td class="tr mono muted">₹ {{ $inr($quotation->round_off) }}</td>
                        </tr>
                    @endif
                    <tr class="grand">
                        <td>Grand total</td>
                        <td class="tr mono">₹ {{ $inr($quotation->grand_total) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ─── Terms beside the signature ─────────────────────────────────── --}}
    <table class="summary">
        <tr>
            <td class="terms" style="width: 62%; padding: 0 14px 0 0;">
                @if (! empty($termLines))
                    <div class="label">Terms &amp; conditions</div>
                    <ol>
                        @foreach ($termLines as $t)
                            <li>{{ $t }}</li>
                        @endforeach
                    </ol>
                @endif
                @if ($quotation->notes)
                    <div class="label"@if (! empty($termLines)) style="margin-top: 2mm;"@endif>Notes</div>
                    <div class="small" style="white-space: pre-line;">{{ $quotation->notes }}</div>
                @endif
            </td>
            <td style="width: 38%; padding: 0; vertical-align: bottom;">
                @include('partials.pdf-signatory', ['c' => $c, 'room' => $tight ? 38 : 50, 'line' => $palette['sig_line'], 'nameSize' => $fs(8.5), 'lineSize' => $fs(8), 'lineColor' => '#333'])
            </td>
        </tr>
    </table>

    {{-- ─── Disclaimer ─────────────────────────────────────────────────── --}}
    <div class="disclaimer">
        <strong>This is a {{ $quotation->docWord() }}, not a tax invoice.</strong>
        @if ($isChallan)
            GST is shown for the value of the goods. If they are sold, it is charged on the tax invoice.
        @else
            GST is shown at the rates that will apply. It is charged on the tax invoice issued {{ $quotation->isQuote() ? 'when the order is confirmed' : 'at the time of supply' }}.
        @endif
    </div>

    {{-- ─── Acceptance block (sign-back) ───────────────────────────────── --}}
    @if ($quotation->isQuote() || $isChallan)
    <div class="acceptance">
        <div class="label">{{ $quotation->isQuote() ? 'Acceptance: to confirm this order, please sign & return' : 'Received by' }}</div>
        <div>{{ $quotation->isQuote() ? 'I/We accept this quotation and request you to proceed with the order on the terms set out above.' : 'Received the goods listed above in good condition.' }}</div>
        <table class="signrow">
            <tr>
                <td style="width: 48%;"><div class="line">Signature &amp; seal</div></td>
                <td style="width: 14%;"></td>
                <td style="width: 38%;"><div class="line">Date</div></td>
            </tr>
        </table>
    </div>
    @endif

    {{-- Viral loop: quotations reach prospects while they're comparing vendors -
         a high-attention reader. One tasteful, clickable byline (DomPDF renders
         <a href> as a real PDF link annotation). --}}
    <div style="margin-top: 3mm; text-align: center; font-size: {{ $fs(8) }}; color: #6b7280;"><a href="https://apnainvoice.com/?utm_source=quotation_pdf&utm_medium=pdf&utm_campaign=byline" style="color: #6b7280; text-decoration: none;">Made with Apna Invoice · apnainvoice.com · GST billing software for Indian businesses</a></div>
</div>
@endforeach
</body>
</html>
