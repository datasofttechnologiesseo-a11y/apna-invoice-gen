<x-guest-layout title="Open the admin panel" description="Enter the code sent to your email." :noindex="true">
    <div class="mb-7">
        <span class="mb-5 inline-flex h-12 w-12 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-brand-200">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
        </span>
        <h1 class="font-display text-2xl font-bold tracking-tight text-gray-900 sm:text-[1.75rem]">Open the admin panel</h1>
        @unless ($problem)
            <p class="mt-2 text-[15px] text-gray-600">Enter the 6-digit code we sent to <strong class="text-gray-700">{{ $sentTo }}</strong>. The panel shows customer details, so it needs more than a password.</p>
        @endunless
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-lg bg-money-50 px-4 py-3 text-sm text-money-900 ring-1 ring-money-200" role="status">{{ session('status') }}</div>
    @endif
    @if ($problem)
        <div class="mb-4 rounded-lg bg-danger-50 px-4 py-3 text-sm text-danger-800 ring-1 ring-danger-200" role="alert">{{ $problem }}</div>
    @endif
    @if ($devCode)
        <div class="mb-4 rounded-lg bg-accent-50 px-4 py-3 text-sm text-accent-900 ring-1 ring-accent-200"><strong>On this computer only:</strong> your code is <span class="font-mono text-base font-bold tracking-widest">{{ $devCode }}</span></div>
    @endif

    <form method="POST" action="{{ route('admin.confirm.store') }}" id="code-form">
        @csrf
        <x-input-label for="code" value="Admin code" class="sr-only" />
        <x-text-input id="code" name="code" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code" autofocus required
            class="block w-full text-center text-2xl tracking-[0.4em] font-bold py-3 min-h-[56px] rounded-lg tabular-nums" placeholder="••••••" />
        <x-input-error :messages="$errors->get('code')" for="code" class="mt-2" />
        <x-primary-button class="mt-5 w-full min-h-[48px] !rounded-lg !text-base">Open admin panel</x-primary-button>
    </form>

    <div class="mt-5 flex items-center justify-between text-sm">
        <form method="POST" action="{{ route('admin.confirm.resend') }}">
            @csrf
            <button type="submit" id="resend-btn" class="min-h-[44px] font-semibold tabular-nums text-brand-700 underline-offset-2 hover:underline disabled:cursor-not-allowed disabled:text-gray-500 disabled:no-underline">Send a new code</button>
        </form>
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-[44px] items-center font-medium text-gray-700 underline-offset-2 hover:text-gray-900 hover:underline">Back to app</a>
    </div>

    <script>
        (function () {
            var input = document.getElementById('code'), form = document.getElementById('code-form');
            input.addEventListener('input', function () {
                input.value = input.value.replace(/\D/g, '').slice(0, 6);
                if (input.value.length === 6 && ! form.hasAttribute('data-submitting')) form.requestSubmit();
            });
            var btn = document.getElementById('resend-btn'), readyAt = Date.now() + {{ (int) $wait }} * 1000;
            (function tick() {
                var left = Math.ceil((readyAt - Date.now()) / 1000);
                btn.disabled = left > 0;
                btn.textContent = left > 0 ? 'Send a new code in ' + left + 's' : 'Send a new code';
                if (left > 0) setTimeout(tick, 1000);
            })();
        })();
    </script>
</x-guest-layout>
