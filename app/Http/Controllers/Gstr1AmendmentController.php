<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\Gstr1Amendment;
use App\Models\Invoice;
use App\Rules\ValidGstin;
use App\Services\Gstr1Amendments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Amendments to an invoice (or a credit note on it) already in a filed
 * GSTR-1, recorded from the invoice page. See Gstr1Amendments.
 */
class Gstr1AmendmentController extends Controller
{
    public function store(Request $request, Invoice $invoice, Gstr1Amendments $amendments): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
        $data = $request->validate([
            'document' => ['required', 'string', 'max:20'],
            'nil' => ['nullable', 'boolean'],
            // The form opens with the buyer's GSTIN as it is on the invoice. Left
            // unchanged (a place of supply correction), it is not checked again.
            'gstin' => ['nullable', 'string', 'max:15', new ValidGstin(null, $invoice->billedCustomer()?->gstin)],
            'pos_state_id' => ['nullable', 'integer', 'exists:states,id'],
            'reason' => ['required', 'string', 'min:5', 'max:200'],
        ], [
            'reason.required' => 'Say what was wrong, for your records.',
        ]);
        $doc = $invoice;
        if (preg_match('/^cn:(\d+)$/', $data['document'], $m)) {
            $doc = CreditNote::where('invoice_id', $invoice->id)->whereKey((int) $m[1])->firstOrFail();
        }

        $a = $amendments->record($doc, $data);
        AuditLog::record('gstr1.amended', "GSTR-1 amendment of {$a->documentNumber()} ({$a->tableLabel()}) recorded for " . $a->amended_on->format('F Y'), $invoice, $a->only(['kind', 'revised_gstin', 'revised_pos_state_id', 'reason']));

        return redirect()->route('invoices.show', $invoice)
            ->with('status', "Amendment of {$a->documentNumber()} recorded. It goes in {$a->tableLabel()} of the GSTR-1 for " . $a->amended_on->format('F Y') . '.');
    }

    public function destroy(Request $request, Invoice $invoice, Gstr1Amendment $amendment, Gstr1Amendments $amendments): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id && $amendment->invoice_id === $invoice->id, 403);
        if ($problem = $amendments->deleteProblem($amendment)) {
            return back()->with('error', $problem);
        }
        $number = $amendment->documentNumber();
        $amendment->delete();
        AuditLog::record('gstr1.amendment_removed', "GSTR-1 amendment of {$number} removed", $invoice);

        return redirect()->route('invoices.show', $invoice)->with('status', "Amendment of {$number} removed.");
    }
}
