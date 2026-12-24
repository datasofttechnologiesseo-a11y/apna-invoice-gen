@props(['class' => 'h-10 w-auto', 'variant' => 'light'])

{{-- WebP logo, 576×167 (12 KB). Renders 40 to 56px tall, so it stays sharp on
     high-density screens. The ?v= mark changes with the artwork so
     browsers and the installed app drop the copy they kept. --}}
<img src="{{ asset('brand/apna-invoice-logo-xs.webp') }}?v=4"
     alt="Apna Invoice"
     width="576" height="167"
     decoding="async"
     {{ $attributes->merge(['class' => $class]) }}>
