{{-- E-invoice (IRN) and e-way bill status on an issued invoice, with the way
     to each. E-invoice shows only for a business that turned e-invoicing on
     and a B2B / SEZ / export invoice; e-way bill only when there are goods. --}}
@php
    $company = $invoice->company;
    $showEinvoice = $invoice->irn || ($company?->einvoice_enabled && \App\Services\EInvoiceJson::covers($invoice));
    $showEway = $invoice->eway_bill_number || ($company?->gstin && \App\Services\EwayBillJson::hasGoods($invoice));
    $link = 'inline-flex items-center justify-center h-9 px-3 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 transition shrink-0';
@endphp
@if ($showEinvoice || $showEway)
    <div class="bg-white rounded-xl ring-1 ring-gray-200 p-4 space-y-3">
        <h2 class="font-semibold text-gray-900">{{ $showEinvoice && $showEway ? 'E-invoice and e-way bill' : ($showEinvoice ? 'E-invoice' : 'E-way bill') }}</h2>
        @if ($showEinvoice)
            <div class="flex items-start justify-between gap-3 text-sm">
                <div class="min-w-0">
                    @if ($showEway)<div class="text-gray-500 text-xs">IRN</div>@endif
                    @if ($invoice->irn)
                        <div class="font-mono text-xs text-gray-900 truncate" title="{{ $invoice->irn }}">{{ $invoice->irn }}</div>
                        @if ($invoice->irn_ack_number)<div class="text-xs text-gray-600">Ack {{ $invoice->irn_ack_number }}</div>@endif
                    @else
                        <div class="text-gray-900">Not generated</div>
                    @endif
                </div>
                <a href="{{ route('invoices.einvoice', $invoice) }}" class="{{ $link }}">{{ $invoice->irn ? 'View' : 'Prepare' }}</a>
            </div>
        @endif
        @if ($showEway)
            <div class="flex items-start justify-between gap-3 text-sm {{ $showEinvoice ? 'pt-3 border-t border-gray-100' : '' }}">
                <div class="min-w-0">
                    @if ($showEinvoice)<div class="text-gray-500 text-xs">E-way bill</div>@endif
                    @if ($invoice->eway_bill_number)
                        <div class="font-mono text-gray-900">{{ $invoice->eway_bill_number }}</div>
                        @if ($invoice->eway_bill_valid_until)<div class="text-xs text-gray-600">Valid until {{ $invoice->eway_bill_valid_until->format('d M Y, h:i A') }}</div>@endif
                    @else
                        <div class="text-gray-900">Not generated</div>
                    @endif
                </div>
                <a href="{{ route('invoices.eway-bill', $invoice) }}" class="{{ $link }}">{{ $invoice->eway_bill_number ? 'View' : 'Prepare' }}</a>
            </div>
        @endif
    </div>
@endif
