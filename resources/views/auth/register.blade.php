<x-guest-layout
    :title="'Create your GST billing account'"
    :description="'Create your Apna Invoice account: GST invoices with HSN/SAC, Indian number format and payment reminders, for SMEs, freelancers and CAs.'"
    :keywords="'GST billing software signup, invoice generator signup India, create GST invoice online, Apna Invoice register'">
    <div class="mb-6">
        <h1 class="font-display text-2xl sm:text-[1.75rem] font-bold text-gray-900 tracking-tight">Create your account</h1>
        <p class="mt-1.5 text-[15px] text-gray-600">Already have an account? <a href="{{ route('login') }}" class="font-semibold text-brand-700 hover:text-brand-800 hover:underline underline-offset-2">Log in</a></p>
        @if (session('wants_plan'))
            <p role="status" class="mt-4 rounded-lg bg-brand-50 px-3.5 py-2.5 text-sm leading-relaxed text-gray-800 ring-1 ring-brand-200">To subscribe for ₹{{ config('billing.price') }} a month, create your account first. Payment comes next.</p>
        @endif
    </div>

    {{-- The same form the landing pages use (components/signup-form). --}}
    <x-signup-form :referral-code="$referralCode ?? null" :autofocus="true" :log-in="false" />

    <x-signup-help :short="true" />
</x-guest-layout>
