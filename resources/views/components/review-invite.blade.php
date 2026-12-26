@props(['show' => false, 'delay' => 0, 'waitFor' => null])

{{--
    Google review invite.

    Shown to new and existing users alike - on the first dashboard of each
    day, and right after every second invoice they issue - until they click
    the poster, "Write a review" or "I've already reviewed", after which it
    never returns (App\Services\ReviewPrompt). On the invoice page it opens
    after a short delay so the issued bill is seen first, and closes with
    one click.

    The whole poster is a link to the Google review page, so a click
    anywhere on it opens the review form.

    The poster's printed QR code is covered by one made for this account: a
    signed link that records the review the moment it is scanned, then goes
    on to Google. A review left by scanning therefore retires the invite as
    well; the printed code could not tell anyone it had been used.
    A clickable button is added for the desktop user, who cannot scan their
    own screen.
--}}
@if ($show ?? false)
    @php
        $reviewUrl = config('seo.contact.google_review_url');
        $scanQr = null;
        if (auth()->check()) {
            $scanQr = \SimpleSoftwareIO\QrCode\Facades\QrCode::size(240)->margin(0)->format('svg')
                ->generate(\Illuminate\Support\Facades\URL::signedRoute('review-invite.scan', ['user' => auth()->id()]));
        }
    @endphp

    {{-- given(): tell the server the review is done so the invite retires.
         Fire-and-forget; the modal closes either way. --}}
    <div x-data="{
            open: {{ $delay || $waitFor ? 'false' : 'true' }},
            given() {
                fetch('{{ route('review-invite.given') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                }).catch(() => {});
                this.open = false;
            },
         }"
         x-init="{{ $waitFor ? '' : ($delay ? 'setTimeout(() => open = true, ' . (int) $delay . ')' : '') }}"
         @if ($waitFor) x-on:{{ $waitFor }}.window="setTimeout(() => open = true, 600)" @endif
         x-show="open"
         x-cloak
         @keydown.escape.window="open = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         role="dialog"
         aria-modal="true"
         aria-labelledby="review-invite-title">

        {{-- Backdrop. Clicking it dismisses, which is the least annoying way
             out of a prompt nobody asked for. --}}
        <div x-show="open"
             x-transition.opacity
             @click="open = false"
             class="absolute inset-0 bg-brand-950/70 backdrop-blur-sm"></div>

        <div x-show="open"
             x-transition
             class="relative w-full max-w-md max-h-[90vh] overflow-y-auto rounded-2xl bg-white shadow-2xl ring-1 ring-black/10">

            <button type="button"
                    @click="open = false"
                    aria-label="Close"
                    class="absolute top-3 right-3 z-10 w-9 h-9 rounded-full bg-white/90 text-gray-500 hover:text-gray-900 hover:bg-white ring-1 ring-gray-200 flex items-center justify-center transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>

            <h2 id="review-invite-title" class="sr-only">Leave us a Google review</h2>

            {{-- 800px wide covers 2x retina in a modal this size. WebP only
                 (93 KB): the PNG was 1 MB, several seconds on the mobile data
                 this audience actually uses, and every current browser shows WebP. --}}
            @if ($reviewUrl)
                <a href="{{ $reviewUrl }}" target="_blank" rel="noopener"
                   @click="given()"
                   aria-label="Write a Google review for Apna Invoice"
                   class="block relative cursor-pointer">
            @else
                <div class="relative">
            @endif
                <img src="{{ asset('brand/review-invite.webp') }}?v=4"
                     alt="Love our service? Leave us a review. Scan the QR code to share your experience on Google."
                     class="w-full h-auto rounded-t-2xl"
                     loading="lazy" decoding="async"
                     width="800" height="1200">
                @if ($scanQr)
                    {{-- Laid exactly over the printed code (x 100-368, y 498-766
                         of the 800 x 1200 poster), so it scales with the image. --}}
                    <div class="absolute bg-white flex items-center justify-center [&>svg]:w-full [&>svg]:h-full p-[1.5%]"
                         style="left: 12.5%; top: 41.5%; width: 33.5%; height: 22.33%;"
                         aria-hidden="true">
                        {!! $scanQr !!}
                    </div>
                @endif
            @if ($reviewUrl)
                </a>
            @else
                </div>
            @endif

            <div class="p-5 flex flex-col sm:flex-row items-center gap-3">
                @if ($reviewUrl)
                    <a href="{{ $reviewUrl }}" target="_blank" rel="noopener"
                       @click="given()"
                       class="w-full sm:flex-1 inline-flex items-center justify-center gap-2 px-5 py-3 bg-brand-700 hover:bg-brand-800 text-white font-semibold rounded-lg shadow-brand transition">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                            <path d="M9.05 2.93c.3-.92 1.6-.92 1.9 0l1.36 4.18a1 1 0 00.95.69h4.4c.97 0 1.37 1.24.59 1.81l-3.56 2.59a1 1 0 00-.36 1.12l1.36 4.18c.3.92-.75 1.69-1.54 1.12l-3.55-2.59a1 1 0 00-1.18 0l-3.55 2.59c-.79.57-1.84-.2-1.54-1.12l1.36-4.18a1 1 0 00-.36-1.12L1.76 9.61c-.79-.57-.38-1.81.58-1.81h4.4a1 1 0 00.95-.69z"/>
                        </svg>
                        Write a review
                    </a>
                @endif
                <button type="button" @click="open = false"
                        class="w-full sm:w-auto px-5 py-3 text-sm font-semibold text-gray-600 hover:text-gray-900 transition">
                    Not now
                </button>
            </div>

            {{-- For the phone user who scanned the QR, and the case where no
                 button URL is configured: the only other way to retire it. --}}
            <div class="px-5 pb-4 -mt-2 text-center">
                <button type="button" @click="given()"
                        class="text-xs text-gray-500 hover:text-gray-800 underline underline-offset-2 transition">
                    I've already reviewed. Don't ask again.
                </button>
            </div>
        </div>
    </div>
@endif
