<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\TallyExport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Download the period's sales books as a Tally XML import file. */
class TallyExportController extends Controller
{
    public function __invoke(Request $request, TallyExport $tally): Response
    {
        $company = $request->user()->ensureCompany();
        [$from, $to, $label] = app(FinanceController::class)->resolvePeriod($request);
        $xml = $tally->build($company, $from, $to);
        AuditLog::record('export.tally', 'Accounting XML downloaded for ' . $label, $company);
        $name = 'accounting-' . Str::slug($company->name ?: 'books') . '-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.xml';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }
}
