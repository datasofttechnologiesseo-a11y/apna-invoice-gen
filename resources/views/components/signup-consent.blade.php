@props(['prefix' => ''])

{{-- DPDP Act 2023 s.6: free, specific, informed and unambiguous consent by a
     clear affirmative action. Unbundled: the required box covers the terms
     the service runs on; marketing is a separate, optional box. Neither is
     pre-ticked. Each is recorded with the policy version (UserConsent). --}}
<div {{ $attributes->merge(['class' => 'mt-5 space-y-3']) }}>
    <label class="flex items-start gap-2.5 text-sm text-gray-700 leading-snug">
        <input id="{{ $prefix }}terms_accepted" name="terms_accepted" type="checkbox" value="1"
            @checked(old('terms_accepted'))
            required
            class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
        <span>
            I have read and agree to the
            <a href="{{ route('pages.terms') }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">Terms of Service</a>,
            <a href="{{ route('pages.privacy') }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">Privacy Policy</a>
            and
            <a href="{{ route('pages.refund') }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">Refund Policy</a>,
            and I am at least 18 years old.
        </span>
    </label>
    <x-input-error :messages="$errors->get('terms_accepted')" :for="$prefix . 'terms_accepted'" class="!mt-1" />

    <label class="flex items-start gap-2.5 text-sm text-gray-600 leading-snug">
        <input id="{{ $prefix }}marketing_opt_in" name="marketing_opt_in" type="checkbox" value="1"
            @checked(old('marketing_opt_in'))
            class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
        <span>Email me product updates and GST compliance news (optional). You can unsubscribe at any time.</span>
    </label>

    <label class="flex items-start gap-2.5 text-sm text-gray-600 leading-snug">
        <input id="{{ $prefix }}whatsapp_opt_in" name="whatsapp_opt_in" type="checkbox" value="1"
            @checked(old('whatsapp_opt_in'))
            class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
        <span>Send them on WhatsApp too (optional). Reply STOP to end them.</span>
    </label>

    <p class="text-xs text-gray-500 leading-relaxed">
        We use your details to run your account and never sell them. You can see, correct or delete your data, or withdraw consent, from your profile, and reach our grievance officer as set out in the Privacy Policy. Cookies are explained in the
        <a href="{{ route('pages.cookies') }}" target="_blank" rel="noopener" class="text-brand-700 underline underline-offset-2 hover:no-underline">Cookie Policy</a>.
    </p>
</div>
