<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Cash Memo {{ $memo->memo_number }}</title>
    <style>
        @page { margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; margin: 0; }
        .seller-header { text-align: center; padding-bottom: 10px; border-bottom: 2px solid #111; margin-bottom: 8px; }
        .seller-header .name { font-size: 20px; font-weight: bold; letter-spacing: 1px; color: #111; margin-bottom: 3px; }
        .seller-header .addr { font-size: 10.5px; color: #444; line-height: 1.4; white-space: pre-line; }
        .seller-header .contact { font-size: 10px; color: #555; margin-top: 3px; }
        .seller-header .contact span { margin: 0 6px; }
        .doc-title { text-align: center; font-size: 16px; font-weight: bold; letter-spacing: 4px; padding-bottom: 8px; border-bottom: 1px solid #bbb; margin-bottom: 14px; color: #111; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta-table td { vertical-align: top; padding: 0; }
        .label { font-size: 9px; color: #777; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; margin-bottom: 3px; }
        .value-strong { font-weight: bold; font-size: 13px; color: #111; }
        .meta-grid { width: 100%; }
        .meta-grid td { padding: 1px 0; font-size: 10.5px; }
        .meta-grid td.k { color: #777; text-align: right; padding-right: 8px; text-transform: uppercase; font-size: 9px; letter-spacing: 0.5px; }
        .meta-grid td.v { font-weight: bold; }
        .items { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        /* Ink-saver header band: 5% gray fill + thin borders use ~95% less
           toner than a full-bleed black fill, while still giving the table
           a clear thead boundary on a printed page. */
        .items thead th { background: #f0f0f0; color: #111; padding: 6px 6px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; border-top: 1px solid #555; border-bottom: 1px solid #555; font-weight: bold; }
        .items thead th.r { text-align: right; }
        .items tbody td { padding: 6px 6px; border-bottom: 1px solid #e0e0e0; font-size: 10.5px; vertical-align: top; }
        .items tbody td.r { text-align: right; font-family: DejaVu Sans Mono, monospace; }
        .items tbody td.mono { font-family: DejaVu Sans Mono, monospace; }
        .totals-table { width: 100%; border-collapse: collapse; }
        .totals-table td { padding: 3px 6px; font-size: 11px; }
        .totals-table td.k { color: #555; }
        .totals-table td.v { text-align: right; font-family: DejaVu Sans Mono, monospace; }
        .totals-table tr.sub { border-top: 1px solid #ccc; }
        .totals-table tr.grand td { border-top: 2px solid #111; font-size: 14px; font-weight: bold; padding: 6px; }
        .totals-table tr.grand td.k { color: #111; }
        .words-box .lbl { font-size: 9px; color: #777; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; margin-bottom: 4px; }
        .words-box .words { font-style: italic; color: #111; font-size: 11px; }
        .notes-box .lbl { font-size: 9px; color: #777; text-transform: uppercase; letter-spacing: 1px; font-weight: bold; margin-top: 8px; margin-bottom: 4px; }
        .notes-box .notes { color: #444; font-size: 10.5px; }
        .footer-table { width: 100%; border-collapse: collapse; margin-top: 30px; }
        .footer-table td { vertical-align: top; padding: 0; font-size: 10px; }
        .signature-block { float: right; padding-top: 4px; border-top: 1px solid #777; min-width: 180px; text-align: center; }
        .signature-block .for-line { font-size: 10px; color: #444; }
        .signature-block .auth-line { font-size: 9px; color: #888; padding-top: 28px; }
        .footer-disclaim { text-align: center; font-size: 8.5px; color: #999; margin-top: 18px; padding-top: 6px; border-top: 1px solid #eee; }
    </style>
</head>
<body>

    @php $co = $memo->company; @endphp
    {{-- The business's own record of a cash purchase: its letterhead, with
         the seller named inside. It never looks like the seller's bill. --}}
    <div class="seller-header">
        <div class="name">{{ $co->name }}</div>
        <div class="addr">{{ implode(', ', array_filter([$co->address_line1, $co->address_line2, place_line($co->city, $co->state?->name, $co->postal_code)])) }}</div>
        <div class="contact">
            @if ($co->gstin)<span><strong>GSTIN:</strong> {{ $co->gstin }}</span>@endif
            @if ($co->phone)<span><strong>Phone:</strong> {{ $co->phone }}</span>@endif
            @if ($co->email)<span>{{ $co->email }}</span>@endif
        </div>
    </div>

    <div class="doc-title">CASH MEMO<div style="font-size: 9px; font-weight: normal; letter-spacing: 0.3px; color: #555; margin-top: 3px;">Record of a cash purchase</div></div>

    {{-- Seller on the left, memo details on the right --}}
    <table class="meta-table">
        <tr>
            <td style="width: 60%;">
                <div class="label">Purchased from</div>
                <div class="value-strong">{{ $memo->seller_name }}</div>
                @if ($memo->seller_address)<div style="white-space: pre-line;">{{ $memo->seller_address }}</div>@endif
                @if ($memo->seller_state)<div>{{ $memo->seller_state }}</div>@endif
                @if ($memo->seller_phone)<div style="font-size: 10px; color: #555;">Phone: {{ $memo->seller_phone }}</div>@endif
                @if ($memo->seller_gstin)<div style="font-size: 10px; margin-top: 3px;">GSTIN: <strong>{{ $memo->seller_gstin }}</strong></div>@endif
            </td>
            <td style="width: 40%; text-align: right;">
                <table class="meta-grid" style="width: auto; margin-left: auto;">
                    <tr><td class="k">Memo No.</td><td class="v">{{ $memo->memo_number }}</td></tr>
                    <tr><td class="k">Date</td><td class="v">{{ $memo->memo_date->format('d M Y') }}</td></tr>
                    <tr><td class="k">Payment</td><td class="v" style="text-transform: uppercase;">{{ $memo->payment_mode }}</td></tr>
                    @if ($memo->reference_number)
                        <tr><td class="k">Reference</td><td class="v">{{ $memo->reference_number }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    {{-- Line items --}}
    <table class="items">
        <thead>
            <tr>
                <th style="width: 24px;">#</th>
                <th>Particulars</th>
                <th style="width: 70px;">HSN/SAC</th>
                <th style="width: 60px;" class="r">Qty</th>
                <th style="width: 70px;" class="r">Rate (₹)</th>
                <th style="width: 90px;" class="r">Amount (₹)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($memo->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="mono">{{ $item->hsn_sac ?: '-' }}</td>
                    <td class="r">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }}@if ($item->unit) <span style="color:#888;">{{ $item->unit }}</span>@endif</td>
                    <td class="r">{{ inr($item->rate) }}</td>
                    <td class="r" style="font-weight: bold;">{{ inr($item->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Words + Totals --}}
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="width: 55%; vertical-align: top; padding-right: 16px;">
                <div class="words-box">
                    <div class="lbl">Amount in words</div>
                    <div class="words">{{ $memo->amount_in_words }}</div>
                </div>
                @if ($memo->notes)
                    <div class="notes-box">
                        <div class="lbl">Notes</div>
                        <div class="notes">{{ $memo->notes }}</div>
                    </div>
                @endif
            </td>
            <td style="width: 45%; vertical-align: top;">
                <table class="totals-table">
                    <tr><td class="k">Subtotal</td><td class="v">₹{{ inr($memo->subtotal) }}</td></tr>
                    @if ((float) $memo->discount > 0)
                        <tr><td class="k">Discount</td><td class="v" style="color:#a00;">-₹{{ inr($memo->discount) }}</td></tr>
                    @endif
                    <tr class="sub"><td class="k" style="color:#111; font-weight: bold;">Taxable value</td><td class="v" style="font-weight: bold;">₹{{ inr($memo->taxable_value) }}</td></tr>
                    @if ((float) $memo->total_cgst > 0)
                        <tr><td class="k">CGST</td><td class="v">₹{{ inr($memo->total_cgst) }}</td></tr>
                        <tr><td class="k">SGST</td><td class="v">₹{{ inr($memo->total_sgst) }}</td></tr>
                    @endif
                    @if ((float) $memo->total_igst > 0)
                        <tr><td class="k">IGST</td><td class="v">₹{{ inr($memo->total_igst) }}</td></tr>
                    @endif
                    @if ((float) $memo->round_off != 0)
                        <tr><td class="k" style="font-size: 9px; color: #888;">Round off</td><td class="v" style="font-size: 9px; color: #888;">{{ ((float) $memo->round_off >= 0 ? '+' : '-') }}₹{{ inr(abs((float) $memo->round_off)) }}</td></tr>
                    @endif
                    <tr class="grand"><td class="k">Grand total</td><td class="v">₹{{ inr($memo->grand_total) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Who took the money, and who passed the entry --}}
    <table class="footer-table">
        <tr>
            <td style="width: 50%; vertical-align: bottom;">
                <div style="height: 52px;"></div>
                <div style="width: 200px; border-top: 1px solid #9ca3af; padding-top: 3px; font-size: 8px; color: #4b5563; text-align: center;">Received by (seller's signature)</div>
            </td>
            <td style="width: 50%;">
                @include('partials.pdf-signatory', ['c' => $co])
            </td>
        </tr>
    </table>

    <div class="footer-disclaim">Internal record of a cash purchase. Not a tax invoice. E&amp;OE.</div>

</body>
</html>
