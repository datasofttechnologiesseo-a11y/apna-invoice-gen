@php
    // [name, browser, steps]
    $devices = [
        'android' => ['Android phone or tablet', 'Chrome, Edge or Samsung Internet', [
            'Open <strong>apnainvoice.com</strong> in Chrome.',
            'Press <strong>Install app</strong> on this page, then <strong>Install</strong>.',
            'If nothing opens, open the browser menu (three dots) and tap <strong>Add to Home screen</strong> or <strong>Install app</strong>.',
        ]],
        'iphone' => ['iPhone or iPad', 'Safari', [
            'Open <strong>apnainvoice.com</strong> in Safari.',
            'Tap the <strong>Share</strong> button in the toolbar.',
            'Choose <strong>Add to Home Screen</strong>, then <strong>Add</strong>.',
        ]],
        'computer' => ['Windows or Linux computer', 'Chrome or Edge', [
            'Open <strong>apnainvoice.com</strong> in Chrome or Edge.',
            'Press <strong>Install app</strong> on this page, then <strong>Install</strong>.',
            'If nothing opens, click the install icon at the right end of the address bar.',
        ]],
        'mac' => ['Mac', 'Chrome, Edge or Safari', [
            'In Chrome or Edge, press <strong>Install app</strong> on this page, then <strong>Install</strong>.',
            'In Safari, open the <strong>File</strong> menu and choose <strong>Add to Dock</strong>.',
            'Open it from the Dock or Launchpad.',
        ]],
    ];
    $faqs = [
        ['Is it the same account as the website?', 'Yes. Log in with the same email. Your invoices, customers and reports are the same on every device.'],
        ['Does it work without internet?', 'Yes, after you have signed in once on that device. You can make invoices, quotations, expenses and payments. They are sent when the internet is back.'],
        ['How much space does it take?', 'Very little. It is a few MB, much less than most apps, because your books stay on our server.'],
        ['Do I have to update it?', 'No. You always get the latest version when you open it.'],
        ['How do I remove it?', 'Like any other app. On a phone, hold the icon and choose Uninstall or Remove. On a computer, open the app, click the three dots and choose Uninstall. Your account and data stay.'],
    ];
    $faqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn ($f) => [
            '@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
        ], $faqs),
    ];
    $h2 = 'text-balance font-display text-[1.7rem] md:text-[2.2rem] font-extrabold leading-tight tracking-tight text-gray-900';
@endphp

<x-layouts.marketing
    title="Install the Apna Invoice app"
    crumb="Install the app"
    eyebrow="Android, iPhone, Windows and Mac"
    lead="Open your billing from the home screen or desktop, in its own window. It takes a few seconds."
    description="Install the Apna Invoice GST billing app on Android, iPhone, Windows or Mac. Steps for each device. The same account everywhere, and it works without internet."
    keywords="Apna Invoice app, GST billing app, install billing app, invoice app for Android, billing app for iPhone, GST invoice app for PC"
    type="website"
    :wide="true"
    :json-ld="[$faqSchema]">

    <div class="space-y-11 md:space-y-14">
        <section aria-labelledby="install-now" class="flex flex-col items-start gap-5 rounded-3xl bg-gradient-to-br from-brand-800 to-brand-950 p-7 text-white sm:p-10 md:flex-row md:items-center md:justify-between">
            <div>
                <h2 id="install-now" class="font-display text-2xl font-extrabold leading-tight">Install on this device</h2>
                <p class="mt-2 max-w-xl leading-relaxed text-brand-50" data-install-note>Press the button. If your browser cannot install it that way, follow the steps for your device below.</p>
            </div>
            <x-install-link href="#steps" class="inline-flex min-h-[52px] shrink-0 items-center justify-center gap-2 rounded-lg bg-accent-400 px-7 text-lg font-bold text-accent-950 transition hover:bg-accent-300 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200" />
        </section>

        <section id="steps" aria-labelledby="steps-title" class="scroll-mt-20">
            <h2 id="steps-title" class="{{ $h2 }}">Steps for each device</h2>
            <div class="mt-7 grid gap-5 sm:grid-cols-2">
                @foreach ($devices as $key => [$name, $browser, $steps])
                    <article data-device="{{ $key }}" class="rounded-2xl bg-white p-6 shadow-card ring-1 ring-gray-200 sm:p-7">
                        <h3 class="font-display text-lg font-bold text-gray-900">{{ $name }}</h3>
                        <p class="mt-0.5 text-sm text-gray-600">{{ $browser }}</p>
                        <ol class="mt-4 space-y-3">
                            @foreach ($steps as $i => $step)
                                <li class="flex gap-3 text-[15px] leading-relaxed text-gray-800">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-bold text-brand-900" aria-hidden="true">{{ $i + 1 }}</span>
                                    <span>{!! $step !!}</span>
                                </li>
                            @endforeach
                        </ol>
                    </article>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="install-faq">
            <h2 id="install-faq" class="{{ $h2 }}">Questions about the app</h2>
            <x-faq-columns :items="$faqs" class="mt-7" />
        </section>

        <x-signup-band />
    </div>

    <script>
        // The card for the device in hand comes first, with an outline.
        (() => {
            const ua = navigator.userAgent, touchMac = /Macintosh/.test(ua) && navigator.maxTouchPoints > 1;
            const here = /Android/.test(ua) ? 'android' : (/iPhone|iPad|iPod/.test(ua) || touchMac ? 'iphone' : (/Macintosh/.test(ua) ? 'mac' : 'computer'));
            const card = document.querySelector(`[data-device="${here}"]`);
            card.parentNode.prepend(card);
            card.classList.replace('ring-1', 'ring-2');
            card.classList.replace('ring-gray-200', 'ring-brand-600');
            if (matchMedia('(display-mode: standalone)').matches) {
                document.getElementById('install-now').textContent = 'Already installed';
                document.querySelector('[data-install-note]').textContent = 'You are using the installed app now.';
            }
        })();
    </script>
</x-layouts.marketing>
