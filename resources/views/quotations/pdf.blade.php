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
    $tight = $tight ?? false;
    $copyLabels = $copyLabels ?? [null];
    $isChallan = $quotation->docType() === 'challan';
    $palette = $print ? [
        'accent'        => '#111111',
        'accent_soft'   => '#f5f5f5',  // very light grey for header bands (low ink)
        'title'         => '#111111',
        'rule'          => '#cccccc',
        'rule_strong'   => '#888888',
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
        'disc_color'    => '#444444',
        'sig_line'      => '#999999',
    ] : [
        'accent'        => '#167c88',
        'accent_soft'   => '#eefbfc',
        'title'         => '#167c88',
        'rule'          => '#d4d4d4',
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
        body { margin: 0; padding: 0; font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; line-height: 1.45; }
        .page { padding: 3mm 0 0; border-top: 2px solid {{ $palette['accent'] }}; }
        h1, h2, h3 { margin: 0; }
        .title { font-size: {{ $quotation->isQuote() ? 24 : 18 }}px; font-weight: 700; letter-spacing: {{ $quotation->isQuote() ? 2 : 1 }}px; text-transform: uppercase; color: {{ $palette['title'] }}; line-height: 1; }
        .co-name { font-weight: 700; font-size: 14px; }
        .small { font-size: 9px; }
        .x-small { font-size: 8.5px; }
        .muted { color: #666; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .tr { text-align: right; }
        .tl { text-align: left; }
        .tc { text-align: center; }
        .bold { font-weight: bold; }
        .upper { text-transform: uppercase; letter-spacing: 0.8px; }

        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 4mm; padding-top: 2mm; }
        .header-table td { vertical-align: top; padding: 0; }
        .label { display: inline-block; font-size: 8px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; color: #888; margin-bottom: 2px; }

        .meta { width: 100%; border-collapse: collapse; margin-top: 4mm; }
        .meta td { padding: 4px 6px; border: 1px solid {{ $palette['rule'] }}; vertical-align: top; }
        .meta .lbl { background: {{ $palette['accent_soft'] }}; font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.6px; color: #555; width: 22%; }

        .parties { width: 100%; border-collapse: collapse; margin-top: 4mm; }
        .parties td { vertical-align: top; padding: 6px 8px; border: 1px solid {{ $palette['rule'] }}; width: 50%; }

        .subject-row { margin-top: 4mm; padding: 5px 8px; border-left: 3px solid {{ $palette['subject_bar'] }}; background: {{ $palette['subject_bg'] }}; font-size: 11px; }
        .subject-row .lbl { color: #555; font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.8px; font-weight: bold; margin-right: 4px; }

        .intro { margin-top: 3mm; font-size: 10px; line-height: 1.5; }

        table.items { width: 100%; border-collapse: collapse; margin-top: 4mm; }
        table.items th { background: {{ $palette['tbl_head_bg'] }}; color: {{ $palette['tbl_head_color'] }}; padding: 6px; font-size: 9px; text-transform: uppercase; letter-spacing: 0.5px; border: 1px solid {{ $palette['rule_strong'] }}; }
        table.items td { border: 1px solid {{ $palette['rule'] }}; padding: 6px; vertical-align: top; }

        .totals { width: 55%; border-collapse: collapse; margin-left: auto; margin-top: 3mm; }
        .totals td { padding: 4px 8px; border: 1px solid {{ $palette['rule'] }}; }
        .totals tr.grand td { background: {{ $palette['grand_bg'] }}; color: {{ $palette['grand_color'] }}; font-weight: bold; font-size: 12px; }

        .terms-block { margin-top: 5mm; padding: 5mm 6mm; border: 1px solid {{ $palette['rule'] }}; background: {{ $palette['accent_soft'] }}; }
        .terms-block ol { margin: 4px 0 0; padding-left: 18px; }
        .terms-block ol li { margin-bottom: 2px; font-size: 9px; line-height: 1.5; }

        .bank-block { margin-top: 3mm; padding: 4mm 6mm; border: 1px dashed {{ $palette['bank_border'] }}; background: {{ $palette['bank_bg'] }}; }
        .bank-grid { width: 100%; border-collapse: collapse; margin-top: 3px; font-size: 9px; }
        .bank-grid td { padding: 2px 6px; vertical-align: top; }
        .bank-grid td.lbl { color: #555; font-weight: bold; width: 25%; }

        .disclaimer { margin-top: 4mm; padding: 4mm 6mm; border: 1px dashed {{ $palette['disc_border'] }}; background: {{ $palette['disc_bg'] }}; color: {{ $palette['disc_color'] }}; font-size: 9px; }

        .acceptance { margin-top: 5mm; border: 1px solid {{ $palette['rule_strong'] }}; padding: 0; }
        .acceptance .head { background: {{ $palette['accent_soft'] }}; padding: 4px 8px; font-size: 9px; text-transform: uppercase; letter-spacing: 0.6px; color: #555; font-weight: bold; }
        .acceptance .body { padding: 6mm 6mm 4mm; font-size: 9px; }
        .acceptance .signrow { width: 100%; margin-top: 8mm; border-collapse: collapse; }
        .acceptance .signrow td { width: 50%; vertical-align: bottom; padding-top: 14mm; }
        .acceptance .signrow .line { border-top: 1px solid {{ $palette['sig_line'] }}; padding-top: 3px; font-size: 8.5px; color: #444; }

        .closing { margin-top: 8mm; }
        .closing-line { font-style: italic; font-size: 10px; color: #444; }
        .sig { margin-top: 14mm; width: 100%; border-collapse: collapse; }
        .sig td { vertical-align: bottom; }
        .acceptance, .closing, .bank-block, .totals, .disclaimer { page-break-inside: avoid; }
        table.items tr { page-break-inside: avoid; }
        table.items thead { display: table-header-group; }
        .copy { font-size: 8.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; margin-top: 5px; }
        .sig .line { border-top: 1px solid {{ $palette['sig_line'] }}; padding-top: 3px; font-size: 9px; color: #444; }
        @if ($tight)
        body { font-size: 9px; line-height: 1.35; }
        .header-table { margin-bottom: 2mm; padding-top: 0; }
        .meta, .parties, .subject-row, table.items { margin-top: 2.5mm; }
        .meta td { padding: 3px 6px; }
        .parties td { padding: 4px 7px; }
        .intro { margin-top: 2mm; font-size: 9px; }
        table.items th, table.items td { padding: 4px 6px; }
        .totals { margin-top: 2mm; }
        .totals td { padding: 3px 8px; }
        .totals tr.grand td { font-size: 11px; }
        .terms-block { margin-top: 2.5mm; padding: 2.5mm 4mm; }
        .terms-block ol li { margin-bottom: 0; font-size: 8.5px; line-height: 1.35; }
        .bank-block { margin-top: 2mm; padding: 2mm 4mm; }
        .bank-grid td { padding: 1px 6px; }
        .disclaimer { margin-top: 2mm; padding: 2mm 4mm; font-size: 8.5px; }
        .closing { margin-top: 3mm; }
        .sig { margin-top: 2mm; }
        .acceptance { margin-top: 3mm; }
        .acceptance .body { padding: 2.5mm 4mm 2mm; }
        .acceptance .signrow { margin-top: 0; }
        .acceptance .signrow td { padding-top: 9mm; }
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
                <div class="small muted">
                    @if ($c->address_line1){{ $c->address_line1 }}@endif
                    @if ($c->address_line2), {{ $c->address_line2 }}@endif
                    @if ($c->city)<br>{{ $c->city }}@if ($c->state), {{ $c->state->name }}@endif @if ($c->postal_code) - {{ $c->postal_code }}@endif @endif
                    @if ($c->phone)<br>Phone: {{ $c->phone }}@endif
                    @if ($c->email) · {{ $c->email }}@endif
                    @if ($c->gstin)<br>GSTIN: <span class="mono">{{ $c->gstin }}</span>@endif
                    @if ($c->pan) · PAN: <span class="mono">{{ $c->pan }}</span>@endif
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

    {{-- ─── Quote meta ─────────────────────────────────────────────────── --}}
    <table class="meta">
        <tr>
            <td class="lbl">{{ $quotation->isQuote() ? 'Quote no.' : ($quotation->docType() === 'challan' ? 'Challan no.' : 'Proforma no.') }}</td>
            <td class="mono bold">{{ $number }}</td>
            <td class="lbl">Date</td>
            <td>{{ $quotation->quote_date?->format('d M Y') }}</td>
        </tr>
        <tr>
            @if ($quotation->docType() === 'challan')
                <td class="lbl">Purpose</td>
                <td>{{ $quotation->challanPurposeLabel() ?? '-' }}</td>
            @else
                <td class="lbl">Valid until</td>
                <td>{{ $quotation->valid_until?->format('d M Y') ?? '-' }}</td>
            @endif
            <td class="lbl">Tax mode</td>
            <td>{{ $quotation->is_interstate ? 'Inter-state (IGST)' : 'Intra-state (CGST + ' . $quotation->stateTaxLabel() . ')' }}</td>
        </tr>
        @if ($quotation->reference)
            <tr>
                <td class="lbl">Customer ref.</td>
                <td colspan="3">{{ $quotation->reference }}</td>
            </tr>
        @endif
        @if ($quotation->delivery_period)
            <tr>
                <td class="lbl">Delivery</td>
                <td colspan="3">{{ $quotation->delivery_period }}</td>
            </tr>
        @endif
    </table>

    {{-- ─── Bill-to / Place of supply ──────────────────────────────────── --}}
    <table class="parties">
        <tr>
            <td>
                <div class="label">{{ $quotation->isQuote() ? 'Quoted to' : ($quotation->docType() === 'challan' ? 'Consignee' : 'Bill to') }}</div>
                <div class="bold">{{ $custNameDisplay }}</div>
                <div class="small muted">
                    @php $custAddress = array_filter([implode(', ', array_filter([$cust?->address_line1, $cust?->address_line2])), place_line($cust?->city, $cust?->state?->name, $cust?->postal_code)]); @endphp
                    {!! implode('<br>', array_map('e', $custAddress)) !!}
                    @if ($cust?->phone)<br>Phone: {{ $cust->phone }}@endif
                    @if ($cust?->email) · {{ $cust->email }}@endif
                    @if ($cust?->gstin)<br>GSTIN: <span class="mono">{{ $cust->gstin }}</span>@endif
                </div>
            </td>
            <td>
                <div class="label">Place of supply</div>
                <div class="bold">{{ $cust?->state?->name ?? '-' }}</div>
                @if ($cust?->state?->gst_code)
                    <div class="small muted" style="margin-top: 4px;">State code: {{ $cust->state->gst_code }}</div>
                @endif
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
                <th class="tl" style="width: 5%;">S.No</th>
                <th class="tl">Description</th>
                <th class="tl" style="width: 11%;">HSN/SAC</th>
                <th class="tr" style="width: 9%;">Qty</th>
                <th class="tr" style="width: 11%;">Rate (₹)</th>
                <th class="tr" style="width: 9%;">Disc</th>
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
                            <div style="font-size: 9px; color: #555; margin-top: 2px;">{{ $secondary }}</div>
                        @endif
                    </td>
                    <td class="mono">{{ $item->hsn_sac }}</td>
                    <td class="tr">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->unit }}</td>
                    <td class="tr mono">{{ $inr($item->rate) }}</td>
                    <td class="tr mono">{{ $inr($item->discount) }}</td>
                    <td class="tr">{{ rtrim(rtrim(inr($item->gst_rate), '0'), '.') }}%</td>
                    <td class="tr mono">{{ $inr($item->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- ─── Totals ─────────────────────────────────────────────────────── --}}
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

    <div class="small muted" style="margin-top: 3mm;"><strong>In words:</strong> {{ $amountInWords }}</div>

    {{-- ─── Terms & Conditions ─────────────────────────────────────────── --}}
    @if (! empty($termLines) || $quotation->notes)
        <div class="terms-block">
            @if (! empty($termLines))
                <div class="label">Terms &amp; conditions</div>
                <ol>
                    @foreach ($termLines as $t)
                        <li>{{ $t }}</li>
                    @endforeach
                </ol>
            @endif
            @if ($quotation->notes)
                <div class="label" style="margin-top: 4mm;">Notes</div>
                <div class="small" style="white-space: pre-line;">{{ $quotation->notes }}</div>
            @endif
        </div>
    @endif

    {{-- ─── Bank details (only if company has them - for advance payment) ──── --}}
    @if ($hasBankDetails && ! $isChallan)
        <div class="bank-block">
            <div class="label">Bank details for advance payment</div>
            <table class="bank-grid">
                <tr>
                    <td class="lbl">Beneficiary</td>
                    <td>{{ $c->bank_account_name ?: $c->name }}</td>
                    <td class="lbl">A/c no.</td>
                    <td class="mono">{{ $c->bank_account_number }}@if ($c->bankAccountTypeLabel()) ({{ $c->bankAccountTypeLabel() }})@endif</td>
                </tr>
                <tr>
                    <td class="lbl">Bank</td>
                    <td>{{ $c->bank_name }}@if ($c->bank_branch), {{ $c->bank_branch }}@endif</td>
                    <td class="lbl">IFSC</td>
                    <td class="mono">{{ $c->bank_ifsc }}</td>
                </tr>
                @if ($c->upi_id)
                    <tr>
                        <td class="lbl">UPI</td>
                        <td colspan="3" class="mono">{{ $c->upi_id }}</td>
                    </tr>
                @endif
            </table>
        </div>
    @endif

    {{-- ─── Disclaimer ─────────────────────────────────────────────────── --}}
    <div class="disclaimer">
        <strong>This is a {{ $quotation->docWord() }}, not a tax invoice.</strong>
        @if ($quotation->docType() === 'challan')
            GST is shown for the value of the goods. If they are sold, it is charged on the tax invoice.
        @else
            GST is shown at the rates that will apply. It is charged on the tax invoice issued {{ $quotation->isQuote() ? 'when the order is confirmed' : 'at the time of supply' }}.
        @endif
    </div>

    {{-- ─── Closing & signatory ────────────────────────────────────────── --}}
    <div class="closing">
        @unless ($isChallan)
            <div class="closing-line">Yours faithfully,</div>
        @endunless
        <table class="sig">
            <tr>
                <td style="width: 50%;"></td>
                <td style="width: 50%;" class="tr">
                    @include('partials.pdf-signatory', ['c' => $c])
                </td>
            </tr>
        </table>
    </div>

    {{-- ─── Acceptance block (sign-back) ───────────────────────────────── --}}
    @if ($quotation->isQuote() || $quotation->docType() === 'challan')
    <div class="acceptance">
        <div class="head">{{ $quotation->isQuote() ? 'Acceptance: to confirm this order, please sign & return' : 'Received by' }}</div>
        <div class="body">
            <div>{{ $quotation->isQuote() ? 'I/We accept this quotation and request you to proceed with the order on the terms set out above.' : 'Received the goods listed above in good condition.' }}</div>
            <table class="signrow">
                <tr>
                    <td>
                        <div class="line">Signature &amp; seal</div>
                    </td>
                    <td class="tr">
                        <div class="line">Date</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
    @endif

    {{-- Viral loop: quotations reach prospects while they're comparing vendors -
         a high-attention reader. One tasteful, clickable byline (DomPDF renders
         <a href> as a real PDF link annotation). --}}
    <div style="margin-top: 6mm; text-align: center; font-size: 8px; color: #9ca3af;"><a href="https://apnainvoice.com/?utm_source=quotation_pdf&utm_medium=pdf&utm_campaign=byline" style="color: #9ca3af; text-decoration: none;">Made with Apna Invoice · apnainvoice.com · GST billing software for Indian businesses</a></div>
</div>
@endforeach
</body>
</html>
