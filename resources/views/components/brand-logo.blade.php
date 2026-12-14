@props(['class' => 'h-10 w-auto', 'variant' => 'light'])

{{-- WebP logo, 960×278 (26 KB). Renders about 40px tall, so 960 wide still
     covers high-density screens. The ?v= mark changes with the artwork so
     browsers and the installed app drop the copy they kept. --}}
<img src="{{ asset('brand/apna-invoice-logo-sm.webp') }}?v=4"
     alt="Apna Invoice"
     width="960" height="278"
     decoding="async"
     {{ $attributes->merge(['class' => $class]) }}>
