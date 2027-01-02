<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $appName }} Handbook</title>
    <style>
        @page { margin: 16mm 16mm 20mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12.5px; line-height: 1.5; color: #23262f; margin: 0; }

        .pageno { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 10px; color: #6b7280; }
        .pageno .n { float: right; }
        .pageno .n:after { content: counter(page); }

        /* ---- cover ---- */
        .cover { text-align: center; padding-top: 48mm; page-break-after: always; }
        .cover .kicker { font-size: 11px; letter-spacing: 3px; text-transform: uppercase; color: #b45309; font-weight: bold; }
        .cover h1 { font-size: 38px; color: #114e55; margin: 10px 0 0; letter-spacing: -0.5px; }
        .cover .sub { font-size: 15px; color: #4b5563; margin-top: 10px; }
        .cover .rule { width: 60px; height: 3px; background: #167c88; margin: 22px auto; }
        .cover .foot { font-size: 11px; color: #6b7280; margin-top: 40mm; line-height: 1.9; }

        /* ---- contents ---- */
        .toc-h { font-size: 20px; font-weight: bold; color: #114e55; margin: 0 0 12px; }
        table.toc { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        table.toc td { padding: 8px 0; border-bottom: 1px solid #e5e7eb; font-size: 13px; vertical-align: top; }
        table.toc td.n { width: 26px; color: #b45309; font-weight: bold; }

        /* ---- chapters ---- */
        h2 {
            font-size: 19px; color: #114e55; margin: 0 0 10px; page-break-after: avoid;
            padding-bottom: 5px; border-bottom: 2px solid #167c88;
        }
        h2 .cn { color: #b45309; font-size: 14px; }
        .chapter { margin-top: 26px; }
        .chapter.first { page-break-before: always; margin-top: 0; }
        p { margin: 0 0 9px; }
        ul { margin: 0 0 8px; padding-left: 14px; }
        li { margin-bottom: 4px; }

        table.steps { width: 100%; border-collapse: collapse; margin: 2px 0 9px; }
        table.steps td { padding: 4px 0; vertical-align: top; }
        table.steps td.step-n {
            width: 22px; color: #167c88; font-weight: bold; font-size: 12.5px;
        }
        table.steps td.step-t { padding-left: 4px; }

        table.note { width: 100%; border-collapse: collapse; margin: 9px 0; }
        table.note td {
            background: #eef8f9;
            padding: 10px 12px; font-size: 12px;
        }
        .note-label {
            font-size: 12px;
            font-weight: bold; color: #167c88; margin-bottom: 3px;
        }

        table.data { width: 100%; border-collapse: collapse; margin: 9px 0; }
        table.data thead th {
            background: #114e55; color: #fff; text-align: left;
            padding: 6px 9px; font-size: 11.5px;
        }
        table.data tbody td {
            padding: 5px 9px; border-bottom: 1px solid #e5e7eb;
            font-size: 12px; vertical-align: top;
        }
        table.data, table.data tr, table.steps tr, table.note { page-break-inside: avoid; }
        table.data tbody tr:nth-child(even) td { background: #f9fafb; }

        .end { margin-top: 14px; padding-top: 8px; border-top: 1px solid #e5e7eb; font-size: 11px; color: #6b7280; }
    </style>
</head>
<body>

    <div class="pageno"><span class="n"></span>{{ $appName }} handbook</div>

    <div class="cover">
        <div class="kicker">User Handbook</div>
        <h1>{{ $appName }}</h1>
        <div class="rule"></div>
        <div class="sub">GST billing software for Indian businesses</div>
        <div class="sub" style="font-size:13px; margin-top:4px;">
            Every feature, from your first bill to your GST returns.
        </div>
        <div class="foot">
            Version {{ $version }} &nbsp;&middot;&nbsp; Updated {{ $updated }}<br>
            For Indian businesses of every kind, and their CAs<br>
            {{ $siteUrl }}
        </div>
    </div>

    <div class="toc-h">Contents</div>
    <table class="toc">
        @foreach ($chapters as $i => $chapter)
            <tr>
                <td class="n">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</td>
                <td>{{ $chapter['title'] }}</td>
            </tr>
        @endforeach
    </table>

    @foreach ($chapters as $i => $chapter)
        <div @class(['chapter', 'first' => $i === 0])>
            <h2><span class="cn">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span> &nbsp; {{ $chapter['title'] }}</h2>
            @include('manuals._blocks', ['blocks' => $chapter['blocks']])
        </div>
    @endforeach

    <div class="end">
        Need help? Message us on WhatsApp or email {{ $supportEmail }}. We can set up your first
        invoice with you over the phone. &nbsp;&middot;&nbsp; {{ $siteUrl }}
    </div>

</body>
</html>
