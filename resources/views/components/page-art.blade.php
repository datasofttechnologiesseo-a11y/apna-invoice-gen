@props(['screen', 'phone' => null])
{{--
    The picture beside a page title: a real screen on a computer with a phone
    over its corner. Alt texts are here so every page describes a screen the
    same way.
--}}
@php
    $alts = [
        'dashboard' => 'The dashboard with the money to collect, sales this month and what needs attention',
        'invoices' => 'The list of invoices with what is paid, not yet due and overdue',
        'invoice-view' => 'An issued GST tax invoice with its progress from made to paid',
        'quotation' => 'A quotation with the customer, validity and total',
        'purchases' => 'The list of purchase invoices with GST and what is still to pay',
        'gstr1' => 'GSTR-1 summary for November with B2B, B2C and HSN tables',
        'm-dashboard' => 'The dashboard on a phone',
        'm-invoice-form' => 'New invoice on a phone with three items and the total',
        'm-invoice-view' => 'An issued invoice on a phone with WhatsApp and PDF buttons',
        'm-gst' => 'GST filing centre on a phone with the GSTR-1 due date',
    ];
@endphp
<div {{ $attributes->merge(['class' => 'relative pb-6 text-gray-900 ' . ($phone ? 'pr-[9%]' : '')]) }}>
    <div class="absolute inset-x-[8%] inset-y-[10%] rounded-full bg-accent-400/25 blur-3xl" aria-hidden="true"></div>
    <x-screen :src="$screen . '.webp'" :alt="$alts[$screen]" :eager="true" class="relative" />
    @if ($phone)
        <x-screen :src="$phone . '.webp'" :mobile="true" :alt="$alts[$phone]" :eager="true" sizes="25vw" class="absolute bottom-0 right-0 !w-[25%] !max-w-[150px]" />
    @endif
</div>
