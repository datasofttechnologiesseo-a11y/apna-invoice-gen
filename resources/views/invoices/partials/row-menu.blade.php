{{--
    The "more" menu of one invoice in the list: open, PDF, then the one
    correcting action that fits its state (delete a draft, cancel an unpaid
    invoice, or raise a credit note once it is paid or credited).
    Required: $inv.
--}}
@php $what = $inv->isDraft() ? 'draft ' . $inv->id : 'invoice ' . $inv->invoice_number; @endphp
<x-row-menu label="More actions for {{ $what }}">
    <a href="{{ route('invoices.show', $inv) }}" role="menuitem" class="row-menu-item">Open</a>
    @if ($inv->isEditable())
        <a href="{{ route('invoices.edit', $inv) }}" role="menuitem" class="row-menu-item">Edit draft</a>
    @endif
    <a href="{{ route('invoices.pdf', $inv) }}" role="menuitem" class="row-menu-item">Download PDF</a>
    @if ($inv->isEditable())
        <div class="my-1 border-t border-gray-100"></div>
        <x-confirm-form
            :action="route('invoices.destroy', $inv)"
            method="DELETE"
            title="Delete draft #{{ $inv->id }}?"
            message="The draft and its line items will be deleted. This cannot be undone."
            confirm-label="Delete draft"
            confirm-class="bg-danger-600 hover:bg-danger-700"
            tone="danger">
            <button type="button" role="menuitem" @click="more = false" class="row-menu-item row-menu-item-danger">Delete draft</button>
        </x-confirm-form>
    @elseif ($inv->canBeCancelled() && \App\Support\Team::can('invoices.cancel'))
        <div class="my-1 border-t border-gray-100"></div>
        <button type="button" role="menuitem" onclick="openCancelDialog(this)" @click="more = false" data-cancel-trigger
                data-id="{{ $inv->id }}" data-number="{{ $inv->invoice_number }}"
                data-action="{{ route('invoices.cancel', $inv) }}" data-warning="{{ $inv->gstr1CancelWarning() }}"
                class="row-menu-item row-menu-item-danger">Cancel invoice</button>
    @elseif ($inv->canIssueCreditNote() && ! $inv->isCreditNoteWindowClosed() && \App\Support\Team::can('credit-notes.create'))
        <a href="{{ route('credit-notes.create', $inv) }}" role="menuitem" class="row-menu-item"
           title="Paid or credited invoices are corrected with a credit note (Section 34)">Issue credit note</a>
    @endif
</x-row-menu>
