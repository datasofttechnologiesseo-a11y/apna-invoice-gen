{{-- Closing call to action for the inner public pages: brand teal, one button. --}}
<section {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-2xl bg-brand-900 text-white']) }} aria-labelledby="signup-band-title">
    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(at_90%_0%,rgba(30,169,184,0.5)_0,transparent_55%),radial-gradient(at_0%_100%,rgba(30,169,184,0.16)_0,transparent_45%)]" aria-hidden="true"></div><div class="stage-lines pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="relative p-7 sm:p-10 md:flex md:items-center md:justify-between md:gap-10">
        <div class="max-w-xl">
            <p lang="hi" class="text-sm font-semibold text-accent-300">आज ही शुरू करें</p>
            <h2 id="signup-band-title" class="mt-1.5 font-display text-2xl font-extrabold leading-tight tracking-tight text-white md:text-3xl">Make your first GST invoice today</h2>
            <p class="mt-2 leading-relaxed text-brand-50">Your business name and state are enough to start. Your first {{ config('billing.included_invoices') }} invoices and {{ config('billing.included_quotations') }} quotations are included, and no card is required.</p>
        </div>
        <div class="mt-6 flex flex-wrap gap-3 md:mt-0 md:shrink-0">
            @auth
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-[50px] items-center rounded-lg bg-accent-500 px-6 font-semibold text-accent-950 transition hover:bg-accent-400 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200">Go to dashboard</a>
            @else
                <a href="{{ route('register') }}" class="inline-flex min-h-[50px] items-center rounded-lg bg-accent-500 px-6 font-semibold text-accent-950 transition hover:bg-accent-400 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200">Create account</a>
                <a href="{{ route('login') }}" class="inline-flex min-h-[50px] items-center rounded-lg px-5 font-semibold text-white ring-1 ring-white/30 transition hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">Log in</a>
            @endauth
        </div>
    </div>
</section>
