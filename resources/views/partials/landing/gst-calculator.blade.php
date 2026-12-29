{{--
    The GST calculator, first thing on the home page. A tool with a name of
    its own (Free GST Calculator by Apna Invoice): search engines read it from
    BrandSchema::calculator(), the same node /gst-calculator carries. Works
    without an account.
--}}
<section id="gst-calculator-tool" aria-labelledby="gst-calculator" class="scroll-mt-20 bg-gradient-to-br from-brand-800 to-brand-950 text-white">
    <div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-x-6 gap-y-1">
            <div>
                <h2 id="gst-calculator" class="font-display text-2xl font-extrabold leading-tight sm:text-3xl">Free GST Calculator</h2>
                <p class="text-sm text-brand-50">by Apna Invoice. No login needed.</p>
            </div>
            <a href="{{ route('pages.gst-calculator') }}" class="hidden min-h-[44px] items-center text-sm font-semibold text-white underline sm:inline-flex decoration-white/50 underline-offset-4 hover:decoration-white">Full GST calculator, with rates and examples</a>
        </div>
        <x-gst-calculator :keypad="false" class="lg:grid-cols-[minmax(0,1fr)_340px] lg:gap-10" />
        <a href="{{ route('pages.gst-calculator') }}" class="mt-2 flex min-h-[44px] items-center justify-center text-sm font-semibold text-white underline decoration-white/50 underline-offset-4 sm:hidden">Full GST calculator, with rates and examples</a>
        <x-make-invoice-cta class="mt-3 sm:mt-7" />
    </div>
</section>
