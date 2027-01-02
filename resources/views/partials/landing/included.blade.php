{{--
    The price, once, in one band. id="pricing" keeps the old home page anchor working.
--}}
<section id="pricing" aria-labelledby="lp-price-title" class="scroll-mt-20 bg-white">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 md:py-14 lg:py-16 lg:px-8">
        <div class="relative overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-brand-800 to-brand-950 p-7 text-white shadow-xl shadow-brand-950/20 sm:p-10">
            <div class="relative flex flex-col gap-8 lg:flex-row lg:items-center lg:justify-between lg:gap-12">
                <div>
                    <h2 id="lp-price-title" class="text-base font-semibold text-brand-50">One plan, every feature</h2>
                    <p class="mt-2 flex flex-wrap items-baseline gap-x-3">
                        <span class="font-display text-5xl font-extrabold tracking-tight tabular-nums sm:text-6xl">₹{{ config('billing.price') }}</span>
                        <span class="text-lg text-brand-50">a month, GST included</span>
                    </p>
                    <p class="mt-3 text-base leading-relaxed text-brand-50">Your first {{ config('billing.included_invoices') }} invoices and {{ config('billing.included_quotations') }} quotations come with your account. {{ config('billing.yearly_text') }}</p>
                </div>
                <div class="flex flex-col gap-3 sm:flex-row lg:shrink-0">
                    @guest
                        <a href="#signup" data-lp-signup class="flex min-h-[50px] items-center justify-center rounded-lg bg-accent-400 px-7 font-bold text-accent-950 transition hover:bg-accent-300 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200">Create account</a>
                    @endguest
                    <x-subscribe-link class="flex min-h-[50px] items-center justify-center rounded-lg px-7 font-semibold text-white ring-1 ring-inset ring-white/50 transition hover:bg-white/10 focus:outline-none focus-visible:ring-4 focus-visible:ring-white/60">Subscribe</x-subscribe-link>
                </div>
            </div>
        </div>
    </div>
</section>
