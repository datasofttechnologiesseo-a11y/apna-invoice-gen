@props(['class' => 'h-10 w-auto', 'variant' => 'light'])

{{-- The mark and the name, without the tagline: at 40px a tagline is a grey
     smudge. WebP, 576×167. Renders 40 to 56px tall, so it stays sharp on
     high-density screens. The ?v= mark changes with the artwork so
     browsers and the installed app drop the copy they kept. --}}
<img src="{{ asset('brand/apna-invoice-wordmark.webp') }}?v=5"
     alt="Apna Invoice"
     width="576" height="167"
     decoding="async"
     {{ $attributes->merge(['class' => $class]) }}>
