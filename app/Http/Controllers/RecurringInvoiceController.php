<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\RecurringInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RecurringInvoiceController extends Controller
{
    public function index(Request $request): View
    {
        return view('invoices.recurring', ['schedules' => $this->schedules($request)]);
    }

    protected function schedules(Request $request): \Illuminate\Support\Collection
    {
        $company = $request->user()->ensureCompany();

        return RecurringInvoice::available()
            ? RecurringInvoice::where('company_id', $company->id)->with('source.customer')->orderByDesc('active')->orderBy('next_on')->get()
            : collect();
    }

    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        abort_unless($invoice->company_id === $company->id && RecurringInvoice::available(), 404);
        if ($invoice->isDraft() || $invoice->isCancelled() || $invoice->isDebitNote()) {
            return back()->with('error', self::NOT_ISSUED);
        }
        $r = $this->schedule($request, $invoice);

        return back()->with('status', self::saidOf($r));
    }

    protected const NOT_ISSUED = 'Repeat an invoice that is issued and not cancelled.';

    protected static function saidOf(RecurringInvoice $r): string
    {
        return 'A draft copy will be made ' . strtolower($r->frequencyLabel()) . ', first on ' . $r->next_on->format('d M Y') . '.';
    }

    protected function schedule(Request $request, Invoice $invoice): RecurringInvoice
    {
        $company = $request->user()->ensureCompany();
        $data = $request->validate([
            'frequency' => ['required', Rule::in(array_keys(RecurringInvoice::FREQUENCIES))],
            'next_on' => ['required', 'date', 'after_or_equal:today'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:next_on'],
        ]);
        $r = RecurringInvoice::updateOrCreate(
            ['company_id' => $company->id, 'source_invoice_id' => $invoice->id],
            $data + ['user_id' => $request->user()->id, 'active' => true, 'anchor_day' => \Illuminate\Support\Carbon::parse($data['next_on'])->day],
        );
        AuditLog::record('invoice.recurring_set', 'Recurring ' . strtolower($r->frequencyLabel()) . ' from ' . $r->next_on->format('d M Y') . ' for ' . $invoice->invoice_number, $invoice);

        return $r;
    }

    public function toggle(Request $request, RecurringInvoice $recurring): RedirectResponse
    {
        return back()->with('status', $this->flip($request, $recurring));
    }

    /** Pause or resume. Returns what to say. */
    protected function flip(Request $request, RecurringInvoice $recurring): string
    {
        abort_unless($recurring->company_id === $request->user()->ensureCompany()->id, 404);
        if (! $recurring->active && $recurring->next_on->lt(today())) {
            // Resuming does not back-fill the paused weeks.
            $next = $recurring->next_on->copy();
            while ($next->lt(today())) {
                $next = $recurring->after($next);
            }
            $recurring->next_on = $next;
        }
        $recurring->active = ! $recurring->active;
        $recurring->save();

        return $recurring->active ? 'Recurring invoice resumed.' : 'Recurring invoice paused.';
    }

    public function destroy(Request $request, RecurringInvoice $recurring): RedirectResponse
    {
        abort_unless($recurring->company_id === $request->user()->ensureCompany()->id, 404);
        $recurring->delete();

        return back()->with('status', 'Recurring invoice stopped. Drafts already made are kept.');
    }
}
