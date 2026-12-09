<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\GstItcReversal;
use App\Models\GstReturnFiling;
use App\Services\Gstr1Builder;
use App\Services\Rule42Reversal;
use App\Support\ReturnPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Accept, or take back, the Rule 42 reversal of common credit worked out on
 * the GSTR-3B page (Table 4(B)(1)). The figures are stored as accepted, so
 * a later edit to the books does not quietly change them. A period whose
 * GSTR-3B is marked filed is left alone: a filed return cannot be revised,
 * and a missed reversal goes in a later return.
 */
class Rule42Controller extends Controller
{
    public function accept(Request $request, Rule42Reversal $rule42): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        $period = ReturnPeriod::fromRequest($request);
        if ($blocked = $this->filed($company, $period)) {
            return $blocked;
        }

        $summary = app(Gstr1Builder::class)->build($company, $period->start->copy(), $period->end->copy())['summary'];
        $w = $rule42->forPeriod($company, $period->start->copy(), $period->end->copy(), $summary);

        GstItcReversal::updateOrCreate(
            ['company_id' => $company->id, 'rule' => GstItcReversal::RULE_42,
                'period_start' => $period->start->toDateString(), 'period_end' => $period->end->toDateString()],
            [
                'user_id' => $request->user()->id,
                'igst' => $w['reversal']['igst'], 'cgst' => $w['reversal']['cgst'], 'sgst' => $w['reversal']['sgst'],
                'working' => ['turnover' => $w['turnover'], 'ratio' => $w['ratio'], 'credit' => $w['credit'], 'ratio_from' => $w['ratio_from']],
            ],
        );
        AuditLog::record('gst.rule42_accepted', 'Rule 42 reversal of ₹' . inr($w['reversal']['total']) . ' accepted for ' . $period->label(), $company,
            ['period_start' => $period->start->toDateString(), 'reversal' => $w['reversal']]);

        return redirect()->route('finance.gstr3b', $period->query())
            ->with('status', 'Rule 42 reversal of ₹' . inr($w['reversal']['total']) . ' added to 4(B)(1).');
    }

    public function withdraw(Request $request, Rule42Reversal $rule42): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        $period = ReturnPeriod::fromRequest($request);
        if ($blocked = $this->filed($company, $period)) {
            return $blocked;
        }
        $rule42->accepted($company, $period->start->copy(), $period->end->copy())?->delete();
        AuditLog::record('gst.rule42_removed', 'Rule 42 reversal removed for ' . $period->label(), $company,
            ['period_start' => $period->start->toDateString()]);

        return redirect()->route('finance.gstr3b', $period->query())
            ->with('status', 'Rule 42 reversal removed from 4(B)(1).');
    }

    /** Rule 43: accept the period's reversal on common capital goods. */
    public function acceptRule43(Request $request, Rule42Reversal $rule42, \App\Services\Rule43Reversal $rule43): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        $period = ReturnPeriod::fromRequest($request);
        if ($blocked = $this->filed($company, $period)) {
            return $blocked;
        }
        $summary = app(Gstr1Builder::class)->build($company, $period->start->copy(), $period->end->copy())['summary'];
        $r42 = $rule42->forPeriod($company, $period->start->copy(), $period->end->copy(), $summary);
        $w = $rule43->forPeriod($company, $period->start->copy(), $period->end->copy(), (float) $r42['ratio'], $r42['turnover']);

        GstItcReversal::updateOrCreate(
            ['company_id' => $company->id, 'rule' => GstItcReversal::RULE_43,
                'period_start' => $period->start->toDateString(), 'period_end' => $period->end->toDateString()],
            [
                'user_id' => $request->user()->id,
                'igst' => $w['reversal']['igst'], 'cgst' => $w['reversal']['cgst'], 'sgst' => $w['reversal']['sgst'],
                'working' => ['turnover' => $w['turnover'], 'ratio' => $w['ratio'], 'tr' => $w['tr'], 'goods' => $w['goods']],
            ],
        );
        AuditLog::record('gst.rule43_accepted', 'Rule 43 reversal of ₹' . inr($w['reversal']['total']) . ' accepted for ' . $period->label(), $company,
            ['period_start' => $period->start->toDateString(), 'reversal' => $w['reversal']]);

        return redirect()->route('finance.gstr3b', $period->query())
            ->with('status', 'Rule 43 reversal of ₹' . inr($w['reversal']['total']) . ' added to 4(B)(1).');
    }

    public function withdrawRule43(Request $request, \App\Services\Rule43Reversal $rule43): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        $period = ReturnPeriod::fromRequest($request);
        if ($blocked = $this->filed($company, $period)) {
            return $blocked;
        }
        $rule43->accepted($company, $period->start->copy(), $period->end->copy())?->delete();
        AuditLog::record('gst.rule43_removed', 'Rule 43 reversal removed for ' . $period->label(), $company,
            ['period_start' => $period->start->toDateString()]);

        return redirect()->route('finance.gstr3b', $period->query())->with('status', 'Rule 43 reversal removed from 4(B)(1).');
    }

    private function filed($company, ReturnPeriod $period): ?RedirectResponse
    {
        $filed = GstReturnFiling::where('company_id', $company->id)->where('return_type', 'gstr3b')
            ->whereDate('period_start', $period->start->toDateString())->exists();

        return $filed
            ? redirect()->route('finance.gstr3b', $period->query())
                ->with('error', 'GSTR-3B for ' . $period->label() . ' is marked filed. Put the reversal in the next return instead.')
            : null;
    }
}
