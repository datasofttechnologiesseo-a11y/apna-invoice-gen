{{-- One guide. All words come from config/guide_pages.php. --}}
@php
    $url = \App\Support\BrandSchema::origin() . '/' . $slug;
    $schemas = [
        [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $page['title'],
            'description' => $page['description'],
            'inLanguage' => 'en-IN',
            'mainEntityOfPage' => $url,
            'image' => \App\Support\BrandSchema::origin() . "/brand/og/{$slug}.png",
            'datePublished' => $page['published'],
            'dateModified' => $page['updated'],
            'author' => \App\Support\BrandSchema::ref('organization') + ['@type' => 'Organization', 'name' => config('seo.organization.name')],
            'publisher' => \App\Support\BrandSchema::ref('organization') + ['@type' => 'Organization', 'name' => config('seo.organization.name')],
        ],
        [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($f) => [
                '@type' => 'Question', 'name' => $f[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
            ], $page['faqs']),
        ],
    ];
    $related = collect($page['related'])->map(fn ($label, $to) => [$label, match (true) {
        str_starts_with($to, 'feature:') => route('pages.feature', substr($to, 8)),
        str_starts_with($to, 'guide:') => route('pages.guide', substr($to, 6)),
        default => route($to),
    }]);
@endphp
<x-layouts.marketing
    :title="$page['title']"
    eyebrow="Guide"
    :crumb="$page['nav']"
    :lead="$page['lead']"
    :description="$page['description']"
    :keywords="$page['keywords']"
    type="article"
    :json-ld="$schemas">

    <p class="text-sm text-gray-500">Last checked on <time datetime="{{ $page['updated'] }}">{{ \Illuminate\Support\Carbon::parse($page['updated'])->format('j F Y') }}</time></p>
    <p>{{ $page['intro'] }}</p>

    @if (! empty($page['sample']))
        @php [$doc, $no, $facts, $head, $lines, $foot] = $page['sample']; @endphp
        <h2>Sample {{ lcfirst(strtolower($doc)) }}</h2>
        <figure class="mt-5 overflow-hidden rounded-xl bg-white ring-1 ring-gray-300">
            <div class="flex items-baseline justify-between gap-4 border-b border-gray-300 px-4 py-3 sm:px-6">
                <span class="font-display text-lg font-bold text-gray-900">{{ $doc }}</span>
                <span class="text-sm font-semibold text-gray-700">{{ $no }}</span>
            </div>
            <dl class="grid gap-x-6 gap-y-2 px-4 py-4 text-[15px] sm:grid-cols-2 sm:px-6">
                @foreach ($facts as [$name, $value])
                    <div><dt class="text-sm text-gray-600">{{ $name }}</dt><dd class="font-medium text-gray-900">{{ $value }}</dd></div>
                @endforeach
            </dl>
            <div class="overflow-x-auto" tabindex="0" role="group" aria-label="Items on the sample">
                <table class="w-full border-y border-gray-300 text-left text-[15px]">
                    <thead class="bg-gray-50 text-sm text-gray-700">
                        <tr>@foreach ($head as $th)<th scope="col" @class(['px-2 py-2 font-semibold first:pl-4 last:pr-4 sm:px-6 sm:first:pl-6 sm:last:pr-6', 'text-right' => $loop->index > 1])>{{ $th }}</th>@endforeach</tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($lines as $line)
                            <tr>@foreach ($line as $cell)<td @class(['px-2 py-2 text-gray-800 first:pl-4 last:pr-4 sm:px-6 sm:first:pl-6 sm:last:pr-6', 'text-right tabular-nums' => $loop->index > 1])>{{ $cell }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <figcaption class="px-4 py-3 text-[15px] text-gray-800 sm:px-6">{{ $foot }}</figcaption>
        </figure>
        <p class="text-sm text-gray-500">The names and figures are made up.</p>
    @endif

    @foreach ($page['tables'] as $table)
        <h2 id="table-{{ $loop->iteration }}">{{ $table['title'] }}</h2>
        <div class="mt-5 overflow-x-auto rounded-xl ring-1 ring-gray-200" tabindex="0" role="group" aria-labelledby="table-{{ $loop->iteration }}">
            <table @class(['w-full text-left text-[15px]', 'min-w-[36rem]' => count($table['head']) > 2])>
                <thead class="bg-gray-50 text-sm text-gray-700">
                    <tr>@foreach ($table['head'] as $th)<th scope="col" class="px-4 py-3 font-semibold">{{ $th }}</th>@endforeach</tr>
                </thead>
                <tbody class="divide-y divide-gray-200 align-top">
                    @foreach ($table['rows'] as $row)
                        <tr>
                            @foreach ($row as $cell)
                                @if ($loop->first)<th scope="row" class="w-1/3 px-4 py-3 font-semibold text-gray-900">{{ $cell }}</th>
                                @else<td class="px-4 py-3 text-gray-700">{{ $cell }}</td>@endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    <h2>What to do in practice</h2>
    @foreach ($page['sections'] as [$name, $text])
        <h3>{{ $name }}</h3>
        <p>{{ $text }}</p>
    @endforeach

    <h2>{{ $page['app'][0] }}</h2>
    <p>{{ $page['app'][1] }} <a href="{{ route('register') }}">Create an account</a>. No card is required.</p>

    <h2>Common questions</h2>
    @foreach ($page['faqs'] as [$q, $a])
        <h3>{{ $q }}</h3>
        <p>{{ $a }}</p>
    @endforeach

    <h2>Read next</h2>
    <ul>
        @foreach ($related as [$label, $href])
            <li><a href="{{ $href }}">{{ $label }}</a></li>
        @endforeach
        @if ($slug !== 'gst-changes')<li><a href="{{ route('pages.guide', 'gst-changes') }}">Latest GST changes</a></li>@endif
    </ul>

    @if (! empty($page['sources']))
        <h2>Official sources</h2>
        <ul>
            @foreach ($page['sources'] as [$label, $href])
                <li><a href="{{ $href }}" target="_blank" rel="noopener">{{ $label }}</a></li>
            @endforeach
        </ul>
    @endif
    <p class="text-sm text-gray-500">This page is general information. Rules change, so confirm with your CA or on the GST portal before you act.</p>
</x-layouts.marketing>
