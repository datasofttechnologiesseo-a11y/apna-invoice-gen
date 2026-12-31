{!! implode("\n\n", $paragraphs) !!}
@if ($broadcast->button_label && $broadcast->button_url)

{!! $broadcast->button_label !!}: {!! $broadcast->button_url !!}
@endif

Questions? Reply to this email.
Apna Invoice, by {{ config('legal.operator', 'Datasoft Technologies') }}.
@if ($unsubscribe)
You agreed to news and offers by email. Unsubscribe: {!! $unsubscribe !!}
@else
You get this because you have an Apna Invoice account.
@endif
