{{-- Foot of the invoice sheet on the form: where to pay and the signature, as
     they print. Read only; both come from the business record. --}}
@php
    $hasBank = $company->bank_name || $company->bank_account_number || $company->upi_id;
    $sig = \App\Support\BrandImage::fit($company->signature_path, 180, 56);
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-6 px-4 sm:px-8 py-5 sm:py-6 border-t border-gray-200">
    <div class="text-xs text-gray-700">
        @if ($hasBank)
            <div class="font-semibold uppercase tracking-wide text-gray-500">Bank details for payment</div>
            <div class="mt-2 flex items-start gap-4">
                <dl class="min-w-0 flex-1 space-y-1 break-words">
                    @if ($company->bank_account_name)<div><dt class="inline font-semibold">Payee:</dt> <dd class="inline">{{ $company->bank_account_name }}</dd></div>@endif
                    @if ($company->bank_name)<div><dt class="inline font-semibold">Bank:</dt> <dd class="inline">{{ collect([$company->bank_name, $company->bank_branch])->filter()->implode(', ') }}</dd></div>@endif
                    @if ($company->bank_account_number)<div><dt class="inline font-semibold">A/c:</dt> <dd class="inline font-mono">{{ $company->bank_account_number }}</dd></div>@endif
                    @if ($company->bank_ifsc)<div><dt class="inline font-semibold">IFSC:</dt> <dd class="inline font-mono">{{ $company->bank_ifsc }}</dd></div>@endif
                    @if ($company->upi_id)<div><dt class="inline font-semibold">UPI:</dt> <dd class="inline font-mono">{{ $company->upi_id }}</dd></div>@endif
                </dl>
                @if ($company->upi_id)
                    <div class="shrink-0 w-24 h-24 rounded border border-dashed border-gray-300 bg-gray-50 flex items-center justify-center p-2 text-center text-[11px] leading-snug text-gray-600">UPI QR for the amount due prints here</div>
                @endif
            </div>
        @elseif (! $restricted && \App\Support\Team::can('company.edit'))
            <div class="font-semibold uppercase tracking-wide text-gray-500">Bank details for payment</div>
            <a href="{{ route('company.edit') }}" target="_blank" class="mt-1 inline-block py-1 font-semibold text-brand-700 hover:underline">Add bank or UPI details</a>
        @endif
    </div>
    <div class="w-56 max-w-full ml-auto text-center text-sm self-end">
        <div class="font-semibold text-gray-900 leading-snug">For {{ $company->name }}</div>
        <div class="h-14 flex items-end justify-center">
            @if ($sig)
                <img src="{{ $sig['url'] }}" alt="Authorised signature" width="{{ $sig['w'] }}" height="{{ $sig['h'] }}" class="block" style="width: {{ $sig['w'] }}px; height: {{ $sig['h'] }}px; margin-bottom: 2px;">
            @endif
        </div>
        <div class="border-t border-gray-500 pt-1 text-xs text-gray-600">Authorised signatory</div>
    </div>
</div>
