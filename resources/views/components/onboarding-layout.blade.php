@props(['step'])
<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-seo title="Set up your account" :noindex="true" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @include('partials.google-analytics')
</head>
<body class="font-sans antialiased bg-gradient-to-br from-brand-50 via-white to-accent-50 min-h-screen">
<a href="#main-content" class="skip-link">Skip to main content</a>

<header class="bg-white border-b border-gray-100">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between py-3">
        <a href="{{ url('/') }}" class="inline-flex items-center bg-white rounded" aria-label="Apna Invoice home">
            <x-brand-logo class="h-11 w-auto block" />
        </a>
        <div class="flex items-center gap-4 text-sm">
            @if (\App\Support\Team::can('plan.index') && in_array(app(\App\Services\PlanService::class)->forPage(auth()->user())['state'], ['notice', 'included', 'needed'], true))
                <a href="{{ route('plan.index') }}" data-subscribe class="inline-flex min-h-[40px] items-center rounded-md bg-accent-400 px-3 font-bold text-accent-950 hover:bg-accent-300">Subscribe</a>
            @endif
            <span class="hidden md:inline text-gray-500">Signed in as {{ auth()->user()->name }}</span>
            <form method="POST" action="{{ route('logout') }}" class="inline">
                @csrf
                <button type="submit" class="text-gray-600 hover:text-gray-800 underline py-2">Log out</button>
            </form>
        </div>
    </div>
</header>

@php
    $steps = [
        ['key' => 'business', 'label' => 'Your business', 'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1'],
        ['key' => 'customer', 'label' => 'First customer', 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
        ['key' => 'done', 'label' => 'Ready to invoice', 'icon' => 'M5 13l4 4L19 7'],
    ];
    $currentIndex = collect($steps)->pluck('key')->search($step);
@endphp

<main id="main-content" tabindex="-1" class="focus:outline-none">
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 pt-8">
    <div class="flex items-center justify-between mb-2 text-sm text-gray-500">
        <div>Step <strong class="text-gray-900">{{ $currentIndex + 1 }}</strong> of {{ count($steps) }}</div>
        <div>{{ round((($currentIndex + 1) / count($steps)) * 100) }}% complete</div>
    </div>
    <div class="h-2 bg-gray-200 rounded-full overflow-hidden" role="progressbar" aria-label="Setup progress" aria-valuemin="0" aria-valuemax="{{ count($steps) }}" aria-valuenow="{{ $currentIndex + 1 }}" aria-valuetext="Step {{ $currentIndex + 1 }} of {{ count($steps) }}">
        <div class="h-full bg-brand-700 transition-all duration-500" style="width: {{ (($currentIndex + 1) / count($steps)) * 100 }}%"></div>
    </div>

    <div class="mt-6 hidden md:flex items-center justify-between">
        @foreach ($steps as $i => $s)
            @php
                $done = $i < $currentIndex;
                $active = $i === $currentIndex;
            @endphp
            <div class="flex items-center gap-3 flex-1 {{ $i < count($steps) - 1 ? '' : '' }}">
                <div @class([
                    'w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm shrink-0 ring-4',
                    'bg-money-700 text-white ring-money-100' => $done,
                    'bg-brand-700 text-white ring-brand-100' => $active,
                    'bg-gray-200 text-gray-500 ring-transparent' => ! $done && ! $active,
                ])>
                    @if ($done)
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    @else
                        {{ $i + 1 }}
                    @endif
                </div>
                <div class="flex-1">
                    <div @class([
                        'text-sm font-semibold',
                        'text-gray-900' => $active,
                        'text-gray-500' => ! $active,
                    ])>{{ $s['label'] }}</div>
                </div>
                @if ($i < count($steps) - 1)
                    <div class="h-px w-full bg-gray-200 hidden lg:block"></div>
                @endif
            </div>
        @endforeach
    </div>
</div>

<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    {{ $slot }}

    {{-- Universal skip-out: setup is optional. Users can always jump to the dashboard
         and fill missing details from there (or from inside the invoice form). --}}
    @if ($step === 'business')
        <div class="mt-6 text-center text-sm text-gray-500">
            <a href="{{ route('dashboard') }}" class="text-brand-700 hover:text-brand-800 hover:underline font-medium">
                Skip setup and go to the dashboard
            </a>
            <span class="block mt-0.5 text-xs">Missing details can be added later from the dashboard or the invoice form.</span>
        </div>
    @endif
</div>
</main>

<footer class="text-center py-6 text-xs text-gray-500">
    © {{ now()->year }} <a href="https://www.datasofttechnologies.com/" target="_blank" rel="noopener" class="hover:text-brand-700 font-medium transition">Datasoft Technologies</a>. All rights reserved.
</footer>

</body>
</html>
