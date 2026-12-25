@props(['id' => 'referral_code'])
{{-- Optional, for a friend who was given the code and not the link. --}}
<details {{ $attributes }} @if ($errors->has('referral_code') || old('referral_code')) open @endif>
    <summary class="cursor-pointer text-sm font-semibold text-brand-700 hover:text-brand-800 py-1">Have a referral code?</summary>
    <x-input-label :for="$id" value="Referral code (optional)" class="mt-2 font-semibold text-gray-800" />
    <x-text-input :id="$id" class="block mt-1.5 w-full min-h-[44px] rounded-lg uppercase" type="text" name="referral_code" :value="old('referral_code')" maxlength="32" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. AI-K4X9" />
    <x-input-error :messages="$errors->get('referral_code')" :for="$id" class="mt-2" />
</details>
