@props([
    'src',                // file name in public/brand/screens, e.g. 'dashboard.webp'
    'alt',
    'mobile' => false,    // phone frame instead of a browser window
    'frame' => null,      // 'browser' (default), 'laptop' or 'phone'; mobile=true means 'phone'
    'url' => null,        // address shown in the browser bar, e.g. 'apnainvoice.com/invoices'
    'caption' => null,
    'eager' => false,     // true only for the first image on a page
    'sizes' => null,      // CSS width of the image, when it is not the usual column
])

{{--
    A real screen of the product, in a browser window, a laptop or a phone.
    Screens are taken from a sample business (Sharma Electricals, Pune), not
    a customer's books. Width and height are set so the page does not jump
    while the image loads.

    Each screen has an HD copy beside it (dashboard-2x.webp, twice the
    pixels). The browser picks it on sharp displays and on wide columns and
    keeps the lighter file everywhere else.
--}}
@php
    $frame = $frame ?: ($mobile ? 'phone' : 'browser');
    $dir = 'brand/screens/';
    $path = public_path($dir . $src);
    [$w, $h] = is_file($path) ? (getimagesize($path) ?: [1280, 800]) : [1280, 800];
    $versioned = fn (string $name) => asset($dir . $name) . (is_file(public_path($dir . $name)) ? '?v=' . filemtime(public_path($dir . $name)) : '');
    $img = $versioned($src);

    $hd = preg_replace('/\.webp$/', '-2x.webp', $src);
    $srcset = null;
    if ($hd !== $src && is_file(public_path($dir . $hd))) {
        [$hdW] = getimagesize(public_path($dir . $hd)) ?: [$w * 2];
        $srcset = $img . ' ' . $w . 'w, ' . $versioned($hd) . ' ' . $hdW . 'w';
        $sizes = $sizes ?: ($frame === 'phone' ? '(min-width: 640px) 280px, 60vw' : '(min-width: 1024px) 680px, 100vw');
    }
    $imgAttrs = 'src="' . e($img) . '"'
        . ($srcset ? ' srcset="' . e($srcset) . '" sizes="' . e($sizes) . '"' : '')
        . ' alt="' . e($alt) . '" width="' . $w . '" height="' . $h . '"'
        . ' loading="' . ($eager ? 'eager' : 'lazy') . '" decoding="async"'
        . ($eager && $frame !== 'phone' ? ' fetchpriority="high"' : '');
@endphp

<figure {{ $attributes->merge(['class' => $frame === 'phone' ? 'mx-auto w-full max-w-[280px]' : 'w-full']) }}>
    @if ($frame === 'phone')
        {{-- Corner radii are percentages so the frame keeps its shape at any width. --}}
        <div class="relative rounded-[13%/6%] bg-gray-900 p-[3.4%] shadow-2xl ring-1 ring-black/20">
            <span class="absolute -right-[1.2%] top-[21%] h-[9%] w-[1.2%] rounded-r-sm bg-gray-700" aria-hidden="true"></span>
            <span class="absolute -left-[1.2%] top-[17%] h-[5%] w-[1.2%] rounded-l-sm bg-gray-700" aria-hidden="true"></span>
            <span class="absolute -left-[1.2%] top-[24%] h-[5%] w-[1.2%] rounded-l-sm bg-gray-700" aria-hidden="true"></span>
            <div class="overflow-hidden rounded-[10.5%/5%] bg-white">
                {{-- Status bar with the camera. --}}
                <div class="flex aspect-[390/24] w-full items-center justify-center bg-white" aria-hidden="true">
                    <span class="aspect-square h-[46%] rounded-full bg-gray-900"></span>
                </div>
                <img {!! $imgAttrs !!} class="block h-auto w-full bg-gray-100">
            </div>
        </div>
    @elseif ($frame === 'laptop')
        <div class="px-[6%]">
            <div class="relative rounded-t-xl bg-gray-900 p-[2%] pb-[2.4%] shadow-2xl ring-1 ring-black/30 sm:rounded-t-2xl">
                <span class="absolute left-1/2 top-[1.1%] h-1 w-1 -translate-x-1/2 rounded-full bg-gray-600" aria-hidden="true"></span>
                <img {!! $imgAttrs !!} class="block aspect-[16/10] w-full rounded-[3px] bg-gray-100 object-cover object-top sm:rounded-md">
            </div>
            <div class="relative -mx-[6.5%] h-2.5 rounded-b-xl bg-gradient-to-b from-gray-200 to-gray-400 shadow-[0_18px_28px_-14px_rgba(15,23,42,0.5)] sm:h-4 sm:rounded-b-2xl" aria-hidden="true">
                <span class="absolute left-1/2 top-0 h-1 w-[13%] -translate-x-1/2 rounded-b-md bg-gray-400/90 sm:h-1.5"></span>
            </div>
        </div>
    @else
        <div class="overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-gray-900/10">
            <div class="flex items-center gap-2 border-b border-gray-200 bg-gray-50 px-3 py-2" aria-hidden="true">
                <span class="flex gap-1.5">
                    <span class="h-2.5 w-2.5 rounded-full bg-gray-300"></span>
                    <span class="h-2.5 w-2.5 rounded-full bg-gray-300"></span>
                    <span class="h-2.5 w-2.5 rounded-full bg-gray-300"></span>
                </span>
                @if ($url)
                    <span class="ml-2 truncate rounded-md bg-white px-2.5 py-0.5 text-[11px] text-gray-500 ring-1 ring-gray-200">{{ $url }}</span>
                @endif
            </div>
            <img {!! $imgAttrs !!} class="block h-auto w-full bg-gray-100">
        </div>
    @endif
    @if ($caption)
        <figcaption class="mt-2.5 text-center text-sm text-gray-500">{{ $caption }}</figcaption>
    @endif
</figure>
