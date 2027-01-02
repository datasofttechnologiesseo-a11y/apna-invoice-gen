{{-- Cookie banner, shown on first visit across marketing, auth, and app layouts.
     Once a choice is made it stays hidden (stored in localStorage). The choice
     is also POSTed to /cookie-consent so it lands in the user_consents audit log.

     Plain script on purpose, not Alpine: the banner is there with the first
     paint and its buttons work at once, instead of appearing seconds later when
     app.js has arrived on a slow phone. --}}
<div id="cookie-banner" data-cookie-banner
    class="fixed inset-x-0 bottom-0 z-50 p-3 sm:p-4 pointer-events-none"
    {{-- Deliberately NOT role="dialog": this banner is pointer-events-none
         and never blocks the page, so announcing it as a modal dialog would
         tell a screen reader user they are trapped in something they are
         not. A labelled region is what it actually is. --}}
    role="region" aria-labelledby="cookie-banner-title" aria-describedby="cookie-banner-body">
    {{-- max-h + overflow so the banner can't cover form fields when the mobile keyboard pushes it up --}}
    <div class="pointer-events-auto mx-auto max-w-5xl bg-white rounded-xl shadow-2xl ring-1 ring-gray-200 p-3.5 sm:px-5 max-h-[50vh] overflow-y-auto">
        <div class="flex flex-col md:flex-row md:items-center gap-3 md:gap-6">
            <div class="flex-1 min-w-0 text-sm leading-snug">
                <p id="cookie-banner-title" class="font-display sr-only">Cookies</p>
                <p id="cookie-banner-body" class="text-gray-600">
                    We use cookies to keep you signed in. If you agree, we also use them for analytics and ads. Change this any time in
                    <a href="{{ route('pages.cookies') }}" class="underline hover:text-brand-700">cookie settings</a>.
                </p>
            </div>
            <div class="grid grid-cols-2 gap-2 md:shrink-0">
                <button type="button" data-cookies="all" class="min-h-[44px] px-4 rounded-lg bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold shadow-sm">Accept all</button>
                <button type="button" data-cookies="essential" class="min-h-[44px] px-4 rounded-lg ring-1 ring-gray-400 hover:bg-gray-50 text-gray-800 text-sm font-semibold">Only essential</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var bar = document.getElementById('cookie-banner');
    // From PolicyVersion: a new version asks everyone once more.
    var VERSION = @js(\App\Support\PolicyVersion::COOKIES);
    try {
        if (localStorage.getItem('cookiePrefs') && localStorage.getItem('cookiePrefsVersion') === VERSION) bar.hidden = true;
    } catch (e) { /* private mode: keep asking */ }

    window.saveCookieChoice = function (prefs) {
        try {
            localStorage.setItem('cookiePrefs', JSON.stringify(prefs));
            localStorage.setItem('cookiePrefsVersion', VERSION);
        } catch (e) { /* private mode */ }
        bar.hidden = true;
        // The install bar waits for this so the two never stack.
        window.dispatchEvent(new CustomEvent('cookie-choice-made'));
        fetch(@js(route('cookie-consent.store')), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
            body: JSON.stringify(prefs),
        }).catch(function () { /* best-effort; localStorage is source of truth */ });
    };
    bar.addEventListener('click', function (e) {
        var button = e.target.closest('[data-cookies]');
        if (button) window.saveCookieChoice({ analytics: button.dataset.cookies === 'all', marketing: button.dataset.cookies === 'all' });
    });
})();
</script>
