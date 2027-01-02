{{-- Public site header: marketing pages, guides and the blog.
     One copy so the three templates that used to carry their own header
     cannot drift apart. Not sticky: /features pins its own category bar to
     the top of the viewport. Below lg the links fold into a menu, which the
     old header never had (phones saw only "Log in" and the sign-up button). --}}
@php
    $links = [
        ['route' => 'pages.how-to-use', 'label' => 'How to use', 'match' => 'pages.how-to-use'],
        ['route' => 'pages.pricing', 'label' => 'Pricing', 'match' => 'pages.pricing'],
        ['route' => 'blog.index', 'label' => 'Blog', 'match' => 'blog.*'],
        ['route' => 'pages.faq', 'label' => 'FAQ', 'match' => 'pages.faq'],
    ];
    $featureGroups = collect(config('feature_pages.pages'))->groupBy('group', true);
    $onFeatures = request()->routeIs('pages.features', 'pages.feature');
@endphp
<header class="relative z-30 bg-white border-b border-gray-200" x-data="{ open: false, features: false, find: false,
            search() { this.open = this.features = false; this.find = true; this.$dispatch('site-search-open'); } }"
        @keydown.escape.window="open = false; features = false; find = false">
    <div class="max-w-6xl mx-auto px-4 max-[319px]:px-3 sm:px-6 lg:px-8 h-16 md:h-[4.5rem] flex items-center justify-between gap-2 sm:gap-4">
        <a href="{{ url('/') }}" class="shrink-0 flex items-center" aria-label="Apna Invoice home">
            <x-brand-logo class="h-[30px] max-[319px]:h-6 min-[360px]:h-9 sm:h-11 md:h-12 w-auto block" />
        </a>

        <nav aria-label="Main" class="hidden lg:flex items-center gap-1 xl:gap-0.5">
            {{-- Features: one panel with every feature page. --}}
            <div @click.outside="features = false">
                <button type="button" @click="features = !features" :aria-expanded="features ? 'true' : 'false'" aria-controls="features-menu"
                        class="inline-flex items-center gap-1 px-3 xl:px-2 py-2 rounded-md text-[15px] font-medium transition-colors {{ $onFeatures ? 'text-brand-800 bg-brand-50' : 'text-gray-700 hover:text-gray-900 hover:bg-gray-50' }}">
                    Features
                    <svg class="h-4 w-4 transition-transform" :class="features && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="features-menu" x-show="features" x-cloak x-transition.opacity.duration.150ms
                     class="absolute inset-x-0 top-full border-b border-gray-200 bg-white shadow-xl">
                    <div class="mx-auto grid max-w-6xl grid-cols-3 gap-x-8 px-8 pb-4 pt-6">
                        @foreach (config('feature_pages.groups') as $group => $groupTitle)
                            <div>
                                <p class="px-3 text-sm font-semibold text-gray-500">{{ $groupTitle }}</p>
                                <ul class="mt-2">
                                    @foreach ($featureGroups[$group] as $slug => $f)
                                        <li>
                                            <a href="{{ route('pages.feature', $slug) }}" @if (request()->is('features/' . $slug)) aria-current="page" @endif
                                               class="flex items-start gap-3 rounded-lg px-3 py-2.5 transition-colors hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                                                <x-feature-icon :name="$f['icon']" class="mt-0.5 h-5 w-5 shrink-0 text-brand-700" />
                                                <span>
                                                    <span class="block text-[15px] font-semibold leading-snug text-gray-900">{{ $f['nav'] }}</span>
                                                    <span class="block text-sm leading-snug text-gray-600">{{ $f['hint'] }}</span>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                    <div class="border-t border-gray-100 bg-gray-50">
                        <div class="mx-auto max-w-6xl px-11 py-3">
                            <a href="{{ route('pages.features') }}" class="text-[15px] font-semibold text-brand-700 hover:text-brand-800 hover:underline underline-offset-4">See all features</a>
                        </div>
                    </div>
                </div>
            </div>
            @foreach ($links as $link)
                @php $active = request()->routeIs($link['match']); @endphp
                <a href="{{ route($link['route']) }}"
                   @if ($active) aria-current="page" @endif
                   class="whitespace-nowrap px-3 xl:px-2 py-2 rounded-md text-[15px] font-medium transition-colors {{ $active ? 'text-brand-800 bg-brand-50' : 'text-gray-700 hover:text-gray-900 hover:bg-gray-50' }}">{{ $link['label'] }}</a>
            @endforeach
        </nav>

        <div class="flex items-center gap-0.5 sm:gap-2 xl:gap-1.5">
            {{-- Search over the whole site. A link, so it also works without JavaScript. --}}
            <a href="{{ route('pages.search') }}" @click.prevent="search()" aria-haspopup="dialog" :aria-expanded="find.toString()"
               class="inline-flex h-[44px] min-w-[44px] items-center justify-center gap-2 rounded-lg text-[15px] text-gray-700 transition-colors hover:bg-gray-100">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
                <span class="sr-only">Search</span>
            </a>
            <x-install-link class="hidden xl:inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap rounded-lg px-2 text-[15px] font-semibold text-brand-800 transition-colors hover:bg-brand-50" />
            {{-- On a phone there is room for one button: on the pricing page it is Subscribe. --}}
            @php $payHere = request()->routeIs('pages.pricing') && ! auth()->check(); @endphp
            <x-subscribe-link class="{{ $payHere ? 'inline-flex' : 'hidden md:inline-flex' }} min-h-[44px] items-center whitespace-nowrap rounded-lg bg-accent-400 px-3 text-sm max-[359px]:px-2 sm:px-4 lg:px-3.5 sm:text-[15px] font-bold text-accent-950 transition-colors hover:bg-accent-300" />
            @auth
                <a href="{{ route('dashboard') }}" class="inline-flex items-center min-h-[44px] px-3 max-[359px]:px-2.5 max-[319px]:px-1.5 sm:px-4 lg:px-3.5 rounded-lg bg-brand-700 hover:bg-brand-800 text-white text-sm sm:text-[15px] font-semibold shadow-sm transition-colors whitespace-nowrap">
                    <span class="sm:hidden">Dashboard</span><span class="hidden sm:inline">Go to dashboard</span>
                </a>
            @else
                <a href="{{ route('login') }}" class="hidden sm:inline-flex items-center whitespace-nowrap min-h-[44px] px-3 xl:px-2 text-[15px] font-semibold text-gray-800 hover:text-brand-700 transition-colors">Log in</a>
                <a href="{{ route('register') }}" class="{{ $payHere ? 'hidden md:inline-flex' : 'inline-flex' }} whitespace-nowrap items-center min-h-[44px] px-3 max-[359px]:px-2.5 max-[319px]:px-1.5 sm:px-4 lg:px-3.5 rounded-lg bg-brand-700 hover:bg-brand-800 text-white text-sm sm:text-[15px] font-semibold shadow-sm transition-colors whitespace-nowrap">Sign up<span class="max-[374px]:sr-only">&nbsp;for free</span></a>
            @endauth
            <button type="button"
                    class="lg:hidden inline-flex items-center justify-center w-[44px] h-[44px] -mr-2 rounded-lg text-gray-700 hover:bg-gray-100"
                    @click="open = !open"
                    :aria-expanded="open ? 'true' : 'false'"
                    aria-controls="site-menu">
                <span class="sr-only">Menu</span>
                <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
                <svg x-show="open" x-cloak class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
    </div>

    <div id="site-menu" x-show="open" x-cloak @click.outside="open = false"
         class="lg:hidden absolute inset-x-0 top-full bg-white border-b border-gray-200 shadow-lg">
        <nav aria-label="Main" class="max-w-6xl mx-auto px-4 sm:px-6 py-2">
            <ul class="divide-y divide-gray-100">
                <li x-data="{ more: false }">
                    <button type="button" @click="more = !more" :aria-expanded="more ? 'true' : 'false'" aria-controls="site-menu-features"
                            class="flex min-h-[48px] w-full items-center justify-between text-base font-medium {{ $onFeatures ? 'text-brand-800' : 'text-gray-800' }}">
                        Features
                        <svg class="h-5 w-5 text-gray-500 transition-transform" :class="more && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <ul id="site-menu-features" x-show="more" x-cloak class="max-h-[50vh] overflow-y-auto pb-3 pl-3">
                        <li><a href="{{ route('pages.features') }}" class="flex min-h-[44px] items-center text-[15px] font-semibold text-brand-700">All features</a></li>
                        @foreach (config('feature_pages.pages') as $slug => $f)
                            <li><a href="{{ route('pages.feature', $slug) }}" class="flex min-h-[44px] items-center gap-3 text-[15px] text-gray-700 hover:text-brand-700"><x-feature-icon :name="$f['icon']" class="h-5 w-5 shrink-0 text-brand-700" />{{ $f['nav'] }}</a></li>
                        @endforeach
                    </ul>
                </li>
                @foreach ($links as $link)
                    @php $active = request()->routeIs($link['match']); @endphp
                    <li>
                        <a href="{{ route($link['route']) }}" @if ($active) aria-current="page" @endif
                           class="flex items-center min-h-[48px] text-base font-medium {{ $active ? 'text-brand-800' : 'text-gray-800 hover:text-brand-700' }}">{{ $link['label'] }}</a>
                    </li>
                @endforeach
                <li data-install>
                    <x-install-link class="flex min-h-[48px] items-center gap-2 text-base font-medium text-brand-800 hover:text-brand-700">Install app on this device</x-install-link>
                </li>
                <li class="py-3 md:hidden">
                    <x-subscribe-link class="flex min-h-[48px] items-center justify-center rounded-lg bg-accent-400 text-base font-bold text-accent-950 hover:bg-accent-300">Subscribe for ₹{{ config('billing.price') }} a month</x-subscribe-link>
                </li>
                @guest
                    <li class="sm:hidden">
                        <a href="{{ route('login') }}" class="flex items-center min-h-[48px] text-base font-medium text-gray-800 hover:text-brand-700">Log in</a>
                    </li>
                @endguest
            </ul>
        </nav>
    </div>

    {{-- The search panel, over whatever page is open. --}}
    <template x-teleport="body">
        <div x-show="find" x-cloak class="fixed inset-0 z-[70] overflow-y-auto bg-gray-900/50 p-3 sm:p-6 sm:pt-20" @click.self="find = false">
            <div role="dialog" aria-modal="true" aria-label="Search Apna Invoice" class="mx-auto max-w-2xl rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
                <div class="mb-3 flex items-center justify-between">
                    <p class="font-display text-lg font-bold text-gray-900">What are you looking for?</p>
                    <button type="button" @click="find = false" class="-mr-2 inline-flex h-11 w-11 items-center justify-center rounded-lg text-gray-600 hover:bg-gray-100">
                        <span class="sr-only">Close search</span>
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
                {{-- Following a result to a place on this same page closes the panel. --}}
                <div @click="$event.target.closest('a') && (find = false)"><x-site-search /></div>
            </div>
        </div>
    </template>
</header>
