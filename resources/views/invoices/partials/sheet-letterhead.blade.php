{{-- Top of the invoice sheet on the form: the business as it prints, and the
     document's title. Filled from the business record, so nothing here is typed.
     Mirrors partials/document.blade.php. Needs $invoice, $company, $restricted. --}}
@php
    // A new invoice has no business loaded yet, and its title depends on it.
    if (! $invoice->company) {
        $invoice->setRelation('company', $company);
    }
    $logo = \App\Support\BrandImage::fit($company->logo_path, 200, 56);
    $logoBeside = $logo && $logo['ratio'] < 2.2;
    if ($logoBeside) {
        $logo = \App\Support\BrandImage::fit($company->logo_path, 110, 64);
    }
    $hasAddress = $company->address_line1 || $company->address_line2 || $company->city;
@endphp
<div class="flex flex-col-reverse sm:flex-row sm:justify-between sm:items-start gap-3 sm:gap-6 px-4 sm:px-8 pt-5 sm:pt-7 pb-4 sm:pb-5 border-b-2 border-gray-800">
    <div class="min-w-0 {{ $logoBeside ? 'flex items-start gap-3 sm:gap-4' : '' }}">
        @if ($logo)
            <img src="{{ $logo['url'] }}" alt="{{ $company->name }} logo" width="{{ $logo['w'] }}" height="{{ $logo['h'] }}"
                 class="block shrink-0 {{ $logoBeside ? '' : 'mb-2.5' }}" style="width: {{ $logo['w'] }}px; height: {{ $logo['h'] }}px;">
        @endif
        <div class="min-w-0">
            <div class="font-display text-lg sm:text-xl font-bold text-gray-900 leading-tight break-words" data-business-name>{{ $company->name }}</div>
            <div class="mt-1 text-xs sm:text-sm text-gray-600">
                @if ($hasAddress)
                    <div>{{ collect([$company->address_line1, $company->address_line2])->filter()->implode(', ') }}</div>
                    <div>{{ place_line($company->city, $company->state?->name, $company->postal_code) }}</div>
                @elseif (! $restricted && \App\Support\Team::can('company.edit'))
                    <a href="{{ route('company.edit') }}" target="_blank" class="inline-block py-1 font-semibold text-brand-700 hover:underline">Add your business address</a>
                @endif
                @if ($company->phone || $company->email)
                    <div class="break-words">{{ collect([$company->phone, $company->email])->filter()->implode(' · ') }}</div>
                @endif
            </div>
            @if ($company->gstin)
                <div class="mt-1 text-xs sm:text-sm text-gray-900"><strong>GSTIN:</strong> <span class="font-mono">{{ $company->gstin }}</span></div>
            @endif
        </div>
    </div>
    <div class="shrink-0 sm:text-right">
        {{-- An issued invoice keeps its own title; a draft's follows what is on it. --}}
        <div class="font-display text-xl sm:text-2xl font-extrabold tracking-wide uppercase leading-none text-brand-800"
             @unless ($restricted) x-text="docTitle" @endunless>{{ $invoice->documentTitle() }}</div>
        @if ($company->composition_dealer)
            <div class="mt-2 text-xs text-accent-900 sm:max-w-[16rem]">Composition taxable person, not eligible to collect tax on supplies.</div>
        @endif
        <div x-show="isZeroRated" x-cloak class="mt-2 text-xs font-semibold text-brand-800" x-text="taxModeLabel"></div>
    </div>
</div>
