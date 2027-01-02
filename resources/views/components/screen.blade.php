@props([
    'src',                // file name in public/brand/screens, e.g. 'dashboard.webp'
    'alt',
    'mobile' => false,    // phone frame instead of a browser window
    'frame' => null,      // 'browser' (default), 'laptop' or 'phone'; mobile=true means 'phone'
    'url' => null,        // address shown in the browser bar, e.g. 'apnainvoice.com/invoices'
    'caption' => null,
    'eager' => false,     // true only for the first image on a page
    'sizes' => null,      // how wide it is drawn, e.g. '(min-width: 1024px) 640px, 92vw'
])

{{--
    A real screen of the product, in a browser window, a laptop or a phone.
    Screens are taken from a sample business (Sharma Electricals, Pune), not
    a customer's books. Width and height are set so the page does not jump
    while the image loads.

    The HD copy (dashboard-2x.webp, 2560 pixels wide, phones 1170) is shown on
    computers and tablets. On a phone the browser may take the 1280 (600) copy,
    about half the download, and only where that still has a dot for every dot
    of the screen, so nothing is ever blurred. Screens below the first one load
    only when scrolled to.
--}}
@php
    $frame = $frame ?: ($mobile ? 'phone' : 'browser');
    $dir = 'brand/screens/';
    $path = public_path($dir . $src);
    // The HD copy is the one shown (owner's choice, Dec 2026).
    $light = null;
    $hd = preg_replace('/\.webp$/', '-2x.webp', $src);
    if ($hd !== $src && is_file(public_path($dir . $hd))) {
        $light = is_file($path) ? $src : null;
        $src = $hd;
        $path = public_path($dir . $hd);
    }
    [$w, $h] = is_file($path) ? (getimagesize($path) ?: [2560, 1600]) : [2560, 1600];
    $img = asset($dir . $src) . (is_file($path) ? '?v=' . filemtime($path) : '');
    // For phones only: both copies with their widths, and how wide it is drawn.
    $source = '';
    if ($light) {
        $lightFile = public_path($dir . $light);
        $source = '<source media="(max-width: 640px)" type="image/webp" srcset="'
            . e(asset($dir . $light) . '?v=' . filemtime($lightFile)) . ' ' . (getimagesize($lightFile)[0] ?? 1280) . 'w, ' . e($img) . ' ' . $w . 'w"'
            . ' sizes="' . e($sizes ?: ($frame === 'phone' ? '280px' : '94vw')) . '">';
    }
    $imgAttrs = 'src="' . e($img) . '"'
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
                <picture class="contents">{!! $source !!}<img {!! $imgAttrs !!} class="block h-auto w-full bg-gray-100"></picture>
            </div>
        </div>
    @elseif ($frame === 'laptop')
        <div class="px-[6%]">
            <div class="relative rounded-t-xl bg-gray-900 p-[2%] pb-[2.4%] shadow-2xl ring-1 ring-black/30 sm:rounded-t-2xl">
                <span class="absolute left-1/2 top-[1.1%] h-1 w-1 -translate-x-1/2 rounded-full bg-gray-600" aria-hidden="true"></span>
                <picture class="contents">{!! $source !!}<img {!! $imgAttrs !!} class="block aspect-[16/10] w-full rounded-[3px] bg-gray-100 object-cover object-top sm:rounded-md"></picture>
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
                    <span class="ml-2 truncate rounded-md bg-white px-2.5 py-0.5 text-xs text-gray-500 ring-1 ring-gray-200">{{ $url }}</span>
                @endif
            </div>
            <picture class="contents">{!! $source !!}<img {!! $imgAttrs !!} class="block h-auto w-full bg-gray-100"></picture>
        </div>
    @endif
    @if ($caption)
        <figcaption class="mt-2.5 text-center text-sm text-gray-500">{{ $caption }}</figcaption>
    @endif
</figure>
