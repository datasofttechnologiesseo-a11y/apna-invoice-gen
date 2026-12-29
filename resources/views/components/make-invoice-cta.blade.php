{{--
    The button under the GST calculator, on a dark teal background. A signed-in
    user goes straight to a new invoice.
--}}
<div {{ $attributes->merge(['class' => 'text-center']) }}>
    @guest
        <p lang="hi" class="mb-2.5 text-xl font-bold text-accent-200">अपना पहला GST बिल अभी बनाएं</p>
    @endguest
    <a href="{{ auth()->check() ? route('invoices.create') : route('register') }}"
       class="group inline-flex min-h-[60px] w-full max-w-lg items-center justify-center gap-2.5 rounded-xl bg-gradient-to-b from-accent-300 to-accent-500 px-4 py-3 font-display text-[1.0625rem] font-extrabold leading-tight min-[430px]:text-xl text-accent-950 shadow-xl shadow-black/30 ring-1 ring-inset ring-white/50 transition hover:-translate-y-0.5 hover:from-accent-200 hover:to-accent-400 focus:outline-none focus-visible:ring-4 focus-visible:ring-white motion-reduce:transform-none sm:min-h-[68px] sm:px-6 sm:text-2xl">
        <svg class="h-7 w-7 shrink-0 max-[339px]:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 7.5h6M9 10.5h6M9 7.5h2a2.5 2.5 0 010 5H9l4 4M7.4 2.5h9.2A2.4 2.4 0 0119 4.9v16.6l-2.3-1.5-2.4 1.5-2.3-1.5-2.3 1.5L7.3 20 5 21.5V4.9a2.4 2.4 0 012.4-2.4z"/></svg>
        <span class="text-balance">{{ auth()->check() ? 'Make a new GST invoice' : 'Make your first GST invoice free' }}</span>
        <svg class="h-6 w-6 shrink-0 transition group-hover:translate-x-1 motion-reduce:transform-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6l6 6-6 6"/></svg>
    </a>
    @guest
        <p class="mt-3 text-sm text-brand-50">No card required. First {{ config('billing.included_invoices') }} invoices and {{ config('billing.included_quotations') }} quotations included.</p>
    @endguest
</div>
