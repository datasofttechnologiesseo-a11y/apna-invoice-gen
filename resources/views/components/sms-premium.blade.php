{{-- "SMS" on the share panels. Sending SMS from software needs DLT
     registration and a paid gateway, so it is kept for the Premium plan:
     the button opens a pop-up saying so, with a way to ask about Premium
     on WhatsApp. No price is shown: none has been announced. --}}
@php
    $ask = 'https://wa.me/' . config('seo.contact.whatsapp_digits', '917428693901')
        . '?text=' . rawurlencode('Hi, I would like to send bills by SMS. Please tell me about the Apna Invoice Premium plan.');
@endphp
<button type="button" x-data @click="$dispatch('open-modal', 'sms-premium')" {{ $attributes }}>
    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h8M8 14h5m-9 6 3.5-3H19a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14z"/></svg>
    SMS
    <span class="ml-0.5 rounded px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide bg-accent-100 text-accent-900">Premium</span>
</button>

<x-modal name="sms-premium" maxWidth="md" focusable>
    <div class="p-6">
        <h2 class="text-lg font-semibold text-gray-900">SMS is part of the Premium plan</h2>
        <p class="mt-2 text-sm text-gray-600">With Premium you can send bills and payment reminders to your customers by SMS from Apna Invoice. Premium is coming soon.</p>
        <p class="mt-2 text-sm text-gray-600">Until then, share on WhatsApp or by email. Both are in your plan today.</p>
        <div class="mt-5 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <button type="button" x-on:click="$dispatch('close-modal', 'sms-premium')" class="inline-flex items-center justify-center h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50">Close</button>
            <a href="{{ $ask }}" target="_blank" rel="noopener" class="inline-flex items-center justify-center h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white">Ask about Premium</a>
        </div>
    </div>
</x-modal>
