<x-guest-layout
    :title="'Create your GST billing account'"
    :description="'Create your Apna Invoice account: GST invoices with HSN/SAC, Indian number format and payment reminders, for SMEs, freelancers and CAs.'"
    :keywords="'GST billing software signup, invoice generator signup India, create GST invoice online, Apna Invoice register'">
    <div class="mb-7">
        <h1 class="font-display text-2xl sm:text-[1.75rem] font-bold text-gray-900 tracking-tight">Create your account</h1>
        <p class="mt-2 text-[15px] text-gray-600">Your first {{ config('billing.included_invoices') }} invoices and {{ config('billing.included_quotations') }} quotations are included. Registration costs nothing and no card is required.</p>
        <x-early-offer class="mt-3" />
    </div>

    {{-- The same form the landing pages use (components/signup-form). --}}
    <x-signup-form :referral-code="$referralCode ?? null" :autofocus="true" />

    <x-signup-help note="New to GST billing? Message us for help with your first invoice." />
</x-guest-layout>
