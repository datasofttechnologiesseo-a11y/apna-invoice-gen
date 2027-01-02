{{--
    The YouTube tutorial in a small screen. The page shows its own cover and
    loads nothing from YouTube until play is tapped, so it stays quick on a
    slow connection. While the video plays and the reader scrolls on to the
    steps, it moves to a mini screen in the corner. Without JavaScript the
    cover opens the video on YouTube.
--}}
@php
    ['id' => $id, 'title' => $title, 'length' => $length, 'minutes' => $minutes] = config('tutorial');
@endphp
<div id="video" {{ $attributes->merge(['class' => 'min-w-0 scroll-mt-6']) }}
     x-data="{ on: false, away: false, closed: false }"
     x-init="new IntersectionObserver(([e]) => { away = ! e.isIntersecting; if (! away) closed = false }, { threshold: 0.25 }).observe($refs.place)">
    <div class="rounded-2xl bg-white/10 p-1.5 shadow-2xl shadow-black/40 ring-1 ring-white/25 sm:p-2">
        <div x-ref="place" class="relative aspect-video w-full rounded-xl bg-black">
            <div class="overflow-hidden rounded-xl"
                 :class="on && away && ! closed ? 'fixed bottom-24 right-3 z-40 aspect-video w-60 shadow-2xl ring-2 ring-white sm:right-6 sm:w-80' : 'absolute inset-0'"
                 style="background:#000">
                <template x-if="on">
                    <iframe class="absolute inset-0 h-full w-full border-0" src="https://www.youtube-nocookie.com/embed/{{ $id }}?autoplay=1&amp;rel=0&amp;playsinline=1"
                            title="{{ $title }}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </template>
                <button type="button" x-show="on && away && ! closed" x-cloak @click="closed = true" aria-label="Close the mini screen"
                        class="absolute right-1 top-1 z-10 flex h-11 w-11 items-center justify-center rounded-full bg-black/75 text-white hover:bg-black focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
                <a href="https://www.youtube.com/watch?v={{ $id }}" target="_blank" rel="noopener" x-show="! on" @click.prevent="on = true"
                   aria-label="Play the video: {{ $title }}, {{ $length }}"
                   style="container-type:inline-size"
                   class="group absolute inset-0 block focus:outline-none focus-visible:ring-4 focus-visible:ring-inset focus-visible:ring-accent-400">
                    <picture class="contents"><source media="(max-width: 640px)" type="image/webp" srcset="{{ asset('brand/screens/dashboard.webp') . '?v=' . @filemtime(public_path('brand/screens/dashboard.webp')) }}"><img src="{{ asset('brand/screens/dashboard-2x.webp') . '?v=' . @filemtime(public_path('brand/screens/dashboard-2x.webp')) }}"
                         alt="" width="1280" height="800" fetchpriority="high" class="absolute inset-0 h-full w-full object-cover object-top"></picture>
                    <span class="absolute inset-0 bg-gradient-to-r from-brand-950 from-25% via-brand-950/80 via-60% to-transparent" aria-hidden="true"></span>
                    <span class="absolute inset-y-0 left-0 flex w-[62%] flex-col justify-center p-4" style="padding:clamp(1rem,4.5cqw,2rem)">{{-- Sized by the cover, which is narrower on Help than on "How to use". --}}
                        <img src="{{ asset('brand/apna-invoice-wordmark.webp') }}" alt="" width="576" height="167" class="h-7 w-auto self-start rounded-md bg-white p-1" style="height:clamp(1.75rem,6.6cqw,2.75rem)">
                        <span lang="hi" class="mt-2.5 font-display text-2xl font-extrabold leading-tight text-white" style="font-size:clamp(1.375rem,6.6cqw,2.75rem)">पूरा ट्यूटोरियल <span class="text-accent-300">हिंदी में</span></span>
                        <span lang="hi" class="mt-1.5 text-sm font-semibold text-brand-50" style="font-size:clamp(.75rem,2.75cqw,1.125rem)">GST बिलिंग सीखें, आसान तरीके से</span>
                    </span>
                    <span class="absolute right-[13%] top-1/2 flex h-16 w-16 -translate-y-1/2 items-center justify-center rounded-full bg-[#FF0000] text-white shadow-2xl ring-8 ring-white/25 transition group-hover:scale-110 group-hover:bg-[#E60000] motion-reduce:transform-none sm:h-20 sm:w-20" aria-hidden="true">
                        <svg class="ml-1 h-8 w-8 sm:h-10 sm:w-10" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.500v15a1 1 0 001.520.850l12-7.500a1 1 0 000-1.700l-12-7.500A1 1 0 007 4.500z"/></svg>
                    </span>
                    <span class="absolute bottom-2.5 right-2.5 rounded bg-black/80 px-2 py-0.5 text-sm font-semibold tabular-nums text-white">{{ $length }}</span>
                </a>
            </div>
        </div>
    </div>
    <p class="mt-3 flex flex-wrap items-center justify-between gap-x-4 text-sm text-brand-50">
        <span>Video tutorial in Hindi, {{ $minutes }} minutes</span>
        <a href="https://www.youtube.com/watch?v={{ $id }}" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center font-semibold text-white underline decoration-white/50 underline-offset-4 hover:decoration-white">Open on YouTube</a>
    </p>
</div>
