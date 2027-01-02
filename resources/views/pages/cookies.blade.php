<x-layouts.marketing
    title="Cookie settings"
    eyebrow="Preferences"
    lead="Control which cookies Apna Invoice uses. Essential cookies are always on because the product can't function without them."
    description="Manage your Apna Invoice cookie preferences: essential, analytics and marketing. Your choice is stored in your browser and applied across the site."
    keywords="Apna Invoice cookie policy, cookie settings"
    type="article"
    :legal="true">

    {{-- The three category cards below are h3s. Without a section heading the
         document jumped h1 -> h3, which breaks the outline for screen readers
         and for search engines reading page structure. --}}
    <h2>Your cookie preferences</h2>

    <div class="mt-5 space-y-3" x-data="cookiePrefs()" x-init="load()">

        <div class="p-5 rounded-xl ring-1 ring-gray-200 bg-gray-50">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="font-display font-bold text-gray-900">Essential</h3>
                        <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-gray-200 text-gray-700">Always on</span>
                    </div>
                    <p class="mt-1 text-[15px] text-gray-600 leading-relaxed">Authentication, CSRF protection, and security. The product cannot function without these.</p>
                </div>
                <span class="inline-flex items-center h-6 w-11 rounded-full bg-brand-600 flex-shrink-0">
                    <span class="ml-5 h-5 w-5 rounded-full bg-white shadow"></span>
                </span>
            </div>
        </div>

        <div class="p-5 rounded-xl ring-1 ring-gray-200 bg-white shadow-sm">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h3 class="font-display font-bold text-gray-900">Analytics</h3>
                    <p class="mt-1 text-[15px] text-gray-600 leading-relaxed">Helps us understand which features are used so we can improve the product. Aggregated, never sold.</p>
                </div>
                <button type="button" @click="prefs.analytics = !prefs.analytics"
                    role="switch" aria-checked="false" :aria-checked="prefs.analytics ? 'true' : 'false'"
                    aria-label="Analytics cookies"
                    class="group bg-gray-300 aria-checked:bg-brand-600 inline-flex items-center h-6 w-11 rounded-full transition flex-shrink-0">
                    <span class="ml-0.5 group-aria-checked:ml-[22px] h-5 w-5 rounded-full bg-white shadow transition-all"></span>
                </button>
            </div>
        </div>

        <div class="p-5 rounded-xl ring-1 ring-gray-200 bg-white shadow-sm">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h3 class="font-display font-bold text-gray-900">Marketing</h3>
                    <p class="mt-1 text-[15px] text-gray-600 leading-relaxed">Measure the effectiveness of campaigns and show relevant content on other sites.</p>
                </div>
                <button type="button" @click="prefs.marketing = !prefs.marketing"
                    role="switch" aria-checked="false" :aria-checked="prefs.marketing ? 'true' : 'false'"
                    aria-label="Marketing cookies"
                    class="group bg-gray-300 aria-checked:bg-brand-600 inline-flex items-center h-6 w-11 rounded-full transition flex-shrink-0">
                    <span class="ml-0.5 group-aria-checked:ml-[22px] h-5 w-5 rounded-full bg-white shadow transition-all"></span>
                </button>
            </div>
        </div>

        <div class="flex flex-wrap gap-3 pt-3">
            <button type="button" @click="save()" class="inline-flex items-center min-h-[44px] px-5 rounded-lg bg-brand-700 hover:bg-brand-800 text-white font-semibold shadow-sm transition-colors">Save preferences</button>
            <button type="button" @click="acceptAll()" class="inline-flex items-center min-h-[44px] px-5 rounded-lg bg-white ring-1 ring-gray-300 hover:ring-gray-400 text-gray-800 font-semibold transition">Accept all</button>
            <button type="button" @click="rejectAll()" class="inline-flex items-center min-h-[44px] px-5 rounded-lg bg-white ring-1 ring-gray-300 hover:ring-gray-400 text-gray-800 font-semibold transition">Only essential</button>
            <span x-show="saved" x-transition class="self-center text-sm text-money-700 font-medium">✓ Saved</span>
        </div>
    </div>

    <h2>What we use</h2>
    <ul>
        <li><strong>Session cookies</strong> (essential): keep you logged in.</li>
        <li><strong>XSRF-TOKEN</strong> (essential): protects against cross-site request forgery.</li>
        <li><strong>Pages and entries kept on your device</strong> (essential): so you can bill without internet. The pages are removed when you log out. Entries not sent yet stay until they are sent or you delete them.</li>
        <li><strong>Google Analytics</strong> (optional): which pages and features are used.</li>
        <li><strong>Google Ads</strong> (optional): which of our ads brought people here.</li>
        <li><strong>YouTube</strong> (only if you play it): the video tutorial loads from YouTube when you tap play, and YouTube may then store its own data in your browser.</li>
    </ul>

    <p>
        You can also manage cookies directly in your browser. For details on the data we process, see our
        <a href="{{ route('pages.privacy') }}">Privacy Policy</a>.
    </p>

    <script>
        function cookiePrefs() {
            return {
                prefs: { analytics: false, marketing: false },
                saved: false,
                load() {
                    try {
                        // A choice made under an older policy is asked again, so it is not shown as chosen.
                        const raw = localStorage.getItem('cookiePrefsVersion') === @js(\App\Support\PolicyVersion::COOKIES) && localStorage.getItem('cookiePrefs');
                        if (raw) this.prefs = { ...this.prefs, ...JSON.parse(raw) };
                    } catch (e) { /* ignore */ }
                },
                persist() {
                    // The same save as the cookie banner, so the banner goes and the choice applies at once.
                    window.saveCookieChoice({ analytics: !!this.prefs.analytics, marketing: !!this.prefs.marketing });
                    this.saved = true;
                    setTimeout(() => this.saved = false, 2500);
                },
                save() { this.persist(); },
                acceptAll() { this.prefs = { analytics: true, marketing: true }; this.persist(); },
                rejectAll() { this.prefs = { analytics: false, marketing: false }; this.persist(); },
            };
        }
    </script>
</x-layouts.marketing>
