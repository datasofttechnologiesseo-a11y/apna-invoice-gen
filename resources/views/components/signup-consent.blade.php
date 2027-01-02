@props(['prefix' => ''])

{{-- DPDP Act 2023 s.6: consent by a clear affirmative action, never pre-ticked.
     One box, for the four policies the service runs on. News and offers are not
     asked here (they may not be bundled with it): both stay off until the person
     turns them on under Profile, Privacy. --}}
@php $link = 'font-medium text-brand-700 hover:underline underline-offset-2'; @endphp
<div {{ $attributes->merge(['class' => 'mt-5 text-sm leading-relaxed text-gray-700']) }}>
    <label class="flex items-start gap-3">
        <input id="{{ $prefix }}terms_accepted" name="terms_accepted" type="checkbox" value="1" @checked(old('terms_accepted')) required
            class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
        <span>
            I am 18 or older and agree to the
            <a href="{{ route('pages.terms') }}" target="_blank" rel="noopener" class="{{ $link }}">Terms</a>,
            <a href="{{ route('pages.privacy') }}" target="_blank" rel="noopener" class="{{ $link }}">Privacy Policy</a>,
            <a href="{{ route('pages.cookies') }}" target="_blank" rel="noopener" class="{{ $link }}">Cookie Policy</a> and
            <a href="{{ route('pages.refund') }}" target="_blank" rel="noopener" class="{{ $link }}">Refund Policy</a>.<span class="ml-0.5 text-danger-600" aria-hidden="true">*</span>
        </span>
    </label>
    <x-input-error :messages="$errors->get('terms_accepted')" :for="$prefix . 'terms_accepted'" class="mt-1" />
</div>
