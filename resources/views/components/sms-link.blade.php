@props(['phone', 'text'])
{{-- "SMS" on the share panels, on phones: opens the phone's own Messages app
     with the number and the text filled in. Sent from the user's own SIM, so
     it needs no gateway. Hidden on computers, which cannot send one. --}}
@php $digits = \App\Models\Invoice::whatsAppNumber($phone); @endphp
@if ($digits)
    <a href="sms:+{{ $digits }}?&amp;body={{ rawurlencode($text) }}" {{ $attributes->merge(['class' => 'lg:hidden']) }}>
        <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h8M8 14h5m-9 6 3.5-3H19a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14z"/></svg>
        SMS
    </a>
@endif
