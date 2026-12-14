<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\User;

/**
 * "Duplicate" on an invoice, for the web (InvoiceController::duplicate) and
 * the mobile app (Api\DocumentController::duplicateInvoice).
 *
 * The copy itself is made by InvoiceCopier (shared with recurring invoices):
 * a clean new draft dated today, taxed as a new invoice would be. This adds
 * the audit-log line both callers need.
 */
class InvoiceDuplicator
{
    public function __construct(private readonly InvoiceCopier $copier) {}

    public function duplicate(Invoice $invoice, User $owner): Invoice
    {
        $copy = $this->copier->draftFrom($invoice, $owner->id, now());

        AuditLog::record('invoice.duplicated',
            "Draft #{$copy->id} created by duplicating ".$invoice->displayNumber(),
            $copy
        );

        return $copy;
    }
}
