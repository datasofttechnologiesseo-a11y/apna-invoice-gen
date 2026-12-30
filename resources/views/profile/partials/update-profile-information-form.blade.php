<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Profile information') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __('Your name, email address and mobile number.') }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    @php $asksPassword = $user->password !== null && blank($user->google_id); @endphp
    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6"
          x-data="{ email: @js((string) old('email', $user->email)), now: @js((string) $user->email) }">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('Name *')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" for="name" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email *')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" x-model="email" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" for="email" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-gray-800">
                        {{ __('Your email address is not verified.') }}

                        <button form="send-verification" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-600">
                            {{ __('Resend verification email') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-money-600">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        @if ($asksPassword)
            <div x-show="email.trim().toLowerCase() !== now.toLowerCase()" x-cloak>
                <x-input-label for="email_password" :value="__('Current password *')" />
                <x-password-input id="email_password" name="email_password" autocomplete="current-password" :required="false" />
                <p class="mt-1 text-xs text-gray-500">{{ __('Needed to change the email you sign in with.') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('email_password')" for="email_password" />
            </div>
        @endif

        <div>
            <x-input-label for="phone">{{ __('Mobile number') }} <span class="font-normal text-gray-500">({{ __('optional') }})</span></x-input-label>
            <div class="mt-1 relative">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-gray-500 text-sm font-semibold">+91</span>
                <x-text-input id="phone" name="phone" type="tel" inputmode="numeric" maxlength="10" class="block w-full pl-10"
                    :value="old('phone', preg_replace('/^\+?91/', '', (string) $user->phone))" autocomplete="tel-national" placeholder="98765 43210" />
            </div>
            <p class="mt-1 text-xs text-gray-500">{{ __('Used for support and WhatsApp features.') }}</p>
            <x-input-error class="mt-2" :messages="$errors->get('phone')" for="phone" />
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-gray-600"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
