<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $report->title() }} · {{ $company->name }}</title>
    <style>
        @page { size: A4 {{ $report->landscape() ? 'landscape' : 'portrait' }}; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; font-size: 11px; color: #111; margin: 0; padding: 16px; background: #fff; }
        .bar { display: flex; gap: 8px; justify-content: flex-end; margin-bottom: 12px; }
        .bar button { font: inherit; font-weight: 600; padding: 6px 14px; border-radius: 6px; border: 1px solid #ccc; background: #fff; cursor: pointer; }
        .bar button.primary { background: #167C88; color: #fff; border-color: #167C88; }
        .head { margin-bottom: 10px; border-bottom: 2px solid #167C88; padding-bottom: 8px; }
        .company { font-size: 15px; font-weight: 700; }
        h1 { font-size: 16px; margin: 6px 0 2px; color: #0E2843; }
        .muted { color: #555; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th { background: #167C88; color: #fff; text-align: left; padding: 6px; font-size: 10px; text-transform: uppercase; letter-spacing: .03em; }
        table.grid td { padding: 5px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        table.grid tbody tr:nth-child(even) td { background: #f8fafb; }
        table.grid tfoot td { font-weight: 700; border-top: 2px solid #333; background: #eef4f5; }
        table.grid th.r { text-align: right; }
        table.grid td.num, table.grid td.nw { white-space: nowrap; }
        thead { display: table-header-group; }
        /* The grand total comes once, at the end, not at the foot of every sheet. */
        tfoot { display: table-row-group; }
        tr { page-break-inside: avoid; }
        .r { text-align: right; }
        .num { font-variant-numeric: tabular-nums; }
        .empty { text-align: center; color: #595959; padding: 20px; }
        @if (count($columns) > 14)
        @media print { body { font-size: 8.5px; } table.grid th { font-size: 7.5px; padding: 4px 3px; } table.grid td { padding: 3px; } }
        @endif
        .foot { margin-top: 10px; font-size: 9px; color: #595959; text-align: center; }
        /* A wide register scrolls inside the page on a phone; on paper it is laid out whole. */
        @media screen { .sheet { overflow-x: auto; } .bar button { min-height: 40px; } }
        @media print { .bar { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" onclick="window.close()">Close</button>
        <button type="button" class="primary" onclick="window.print()">Print</button>
    </div>
    <main class="sheet" tabindex="0">
        @include('reports.partials.table')
    </main>
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
