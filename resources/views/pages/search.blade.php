{{-- /search?q=: the website search as a page, for links and for browsers
     without JavaScript, which get the full list below. --}}
@php
    $q = is_string(request('q')) ? mb_substr(trim(request('q')), 0, 80) : '';
    $groups = collect(\App\Support\SiteSearch::entries())->groupBy('group')->except('Questions');
@endphp
<x-layouts.marketing
    title="Search Apna Invoice"
    crumb="Search"
    lead="Features, guides, tools and answers. Type a word or a whole question."
    description="Search the features, GST guides, tools and answers on Apna Invoice."
    :noindex="true">
    <x-site-search id="page-search" :q="$q" />

    @foreach ($groups as $name => $entries)
        <h2>{{ $name }}</h2>
        <ul>
            @foreach ($entries as $e)
                <li><a href="{{ $e['url'] }}">{{ $e['label'] }}</a></li>
            @endforeach
        </ul>
    @endforeach
</x-layouts.marketing>
