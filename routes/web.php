<?php

use App\Http\Controllers\BackupController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CashMemoController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CookieConsentController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceShareController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\QuotationShareController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\SearchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/sitemap.xml', function () {
    $today = now()->toDateString();
    $base = rtrim(config('app.url'), '/');

    $urls = [
        // No /login or /register: a sitemap lists pages meant to rank, and
        // auth forms are not. They stay crawlable through the site's links.
        ['loc' => $base . '/',                   'priority' => '1.0', 'changefreq' => 'weekly'],
        ['loc' => $base . '/features',           'priority' => '0.8', 'changefreq' => 'monthly'],
        // One page per feature, from config/feature_pages.php.
        ...array_map(fn ($slug) => ['loc' => $base . '/features/' . $slug, 'priority' => '0.8', 'changefreq' => 'monthly'],
            array_keys(config('feature_pages.pages'))),
        ['loc' => $base . '/how-to-use',         'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $base . '/install',            'priority' => '0.6', 'changefreq' => 'monthly'],
        ['loc' => $base . '/pricing',            'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $base . '/faq',                'priority' => '0.7', 'changefreq' => 'monthly'],
        ['loc' => $base . '/gst-calculator',     'priority' => '0.9', 'changefreq' => 'monthly'],
        ['loc' => $base . '/gst-invoice-format', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $base . '/billing-software', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['loc' => $base . '/cash-memo-format',   'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $base . '/gst-credit-note-format', 'priority' => '0.8', 'changefreq' => 'monthly'],
        // Guides from config/guide_pages.php.
        ...array_map(fn ($slug) => ['loc' => $base . '/' . $slug, 'priority' => '0.8', 'changefreq' => 'monthly'],
            array_keys(config('guide_pages.pages'))),
        ['loc' => $base . '/about',              'priority' => '0.7', 'changefreq' => 'monthly'],
        ['loc' => $base . '/press',              'priority' => '0.5', 'changefreq' => 'monthly'],
        ['loc' => $base . '/contact',            'priority' => '0.6', 'changefreq' => 'monthly'],
        ['loc' => $base . '/terms',              'priority' => '0.4', 'changefreq' => 'yearly'],
        ['loc' => $base . '/privacy',            'priority' => '0.4', 'changefreq' => 'yearly'],
        ['loc' => $base . '/refund',             'priority' => '0.4', 'changefreq' => 'yearly'],
        ['loc' => $base . '/cookies',            'priority' => '0.3', 'changefreq' => 'yearly'],
        ['loc' => $base . '/security',           'priority' => '0.5', 'changefreq' => 'monthly'],
        ['loc' => $base . '/blog',               'priority' => '0.8', 'changefreq' => 'weekly'],
        // Downloadable manuals. Public, and the kind of reference asset
        // other sites link to, so they belong in the index like any other page.
        ['loc' => $base . '/manuals/apna-invoice-handbook.pdf',    'priority' => '0.6', 'changefreq' => 'monthly'],
        ['loc' => $base . '/manuals/apna-invoice-quick-start.pdf', 'priority' => '0.5', 'changefreq' => 'monthly'],
    ];

    // Static marketing/legal pages change rarely. Stamp a stable content date
    // so the sitemap doesn't claim the whole site was "modified today" on every
    // crawl — Google distrusts and ignores an always-fresh lastmod. Bump this
    // when the landing-page copy is meaningfully revised.
    // Last bumped for the features, help and policy updates of December 2026
    // (advances, supplier notes, tax categories, signup consent).
    $siteLastmod = '2026-12-25';
    // The three format guides carry their own "last updated" date on the page
    // (Article dateModified). The sitemap says the same date, not the site's.
    $ownDates = [
        '/gst-invoice-format' => '2026-12-25',
        '/gst-credit-note-format' => '2026-12-25',
        '/cash-memo-format' => '2026-12-25',
    ];
    foreach (config('guide_pages.pages') as $slug => $guide) {
        $ownDates['/' . $slug] = $guide['updated'];
    }
    // The blog list changes when a post does.
    $newestPost = \App\Models\Post::published()->max('updated_at');
    foreach ($urls as &$u) {
        $path = substr($u['loc'], strlen($base));
        $u['lastmod'] = $ownDates[$path] ?? $siteLastmod;
        if ($path === '/' || str_starts_with($path, '/features')) {
            $u['lastmod'] = max($siteLastmod, config('feature_pages.updated'));
        }
        if ($path === '/blog' && $newestPost) {
            $u['lastmod'] = \Illuminate\Support\Carbon::parse($newestPost)->toDateString();
        }
    }
    unset($u);

    // Append every published blog post to the sitemap so search engines can
    // discover and index them as soon as they're live.
    foreach (\App\Models\Post::published()->orderByDesc('published_at')->get() as $post) {
        $urls[] = [
            'loc' => $base . '/blog/' . $post->slug,
            'priority' => '0.7',
            'changefreq' => 'monthly',
            'lastmod' => $post->updated_at?->toDateString() ?: $today,
        ];
    }

    return response()->view('sitemap', compact('urls', 'today'))
        ->header('Content-Type', 'application/xml; charset=utf-8');
})->name('sitemap');

Route::get('/robots.txt', function () {
    $base = rtrim(config('app.url'), '/');
    $lines = [
        'User-agent: *',
        'Allow: /',
        '',
        // Blog cover + inline images live under /storage/posts — they must stay
        // crawlable (Google Images, Discover, Article rich results need the
        // image URL fetchable). Allow them BEFORE the blanket /storage/ block;
        // Google's parser applies the most-specific matching rule.
        'Allow: /storage/posts/',
        '',
        // Private, auth-gated app areas — no indexing value, and crawling them
        // just burns crawl budget that should go to blog posts + landing pages.
        'Disallow: /dashboard',
        'Disallow: /invoices',
        'Disallow: /recurring-invoices',
        'Disallow: /quotations',
        'Disallow: /customers',
        'Disallow: /company',
        'Disallow: /companies',
        'Disallow: /products',
        'Disallow: /profile',
        'Disallow: /settings',
        'Disallow: /setup',
        'Disallow: /finance',
        'Disallow: /payments',
        'Disallow: /plan',
        'Disallow: /subscribe',
        'Disallow: /email/',
        'Disallow: /credit-notes',
        'Disallow: /refer',
        'Disallow: /backup',
        'Disallow: /admin',
        'Disallow: /auth/',
        'Disallow: /bank',
        'Disallow: /advances',
        'Disallow: /purchases',
        'Disallow: /vendors',
        'Disallow: /reports',
        'Disallow: /import',
        'Disallow: /team',
        'Disallow: /help',
        // /search itself is a public page (noindex); only what is under it is private.
        'Disallow: /search/',
        'Disallow: /api/',
        'Disallow: /storage/',
        // /build/ (the Vite CSS and JS) is deliberately NOT disallowed. Google
        // renders pages with their CSS and JS; blocking them makes every page
        // render unstyled to Googlebot and can fail the mobile-friendly check.
        // Note: /forgot-password, /reset-password etc. are intentionally NOT
        // disallowed — their views carry <meta robots noindex>, and blocking
        // crawl would stop Google ever reading that tag (letting the URL surface
        // as a bare, description-less result linked from /login).
        '',
        'Sitemap: ' . $base . '/sitemap.xml',
    ];
    return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain']);
});

// Cookie banner sync — open to guests and users; rate-limited so it can't be
// used to fill the consent log. Anonymous choices stay in localStorage; this
// endpoint is only useful once a user has an ID to attach the record to.
Route::post('/cookie-consent', [CookieConsentController::class, 'store'])
    ->middleware('throttle:10,1,web-cookie-consent')
    ->name('cookie-consent.store');

// Public signed invoice link — recipient opens an HTML landing page (with a
// Download-PDF button + product CTA) without logging in. The `signed`
// middleware verifies the URL signature and expiry; `throttle` limits abuse if
// a link gets shared in the wild. The PDF itself streams from the /pdf child.
Route::get('i/{invoice}', [InvoiceShareController::class, 'publicView'])
    ->middleware(['signed', 'throttle:30,1,web-i-invoice'])
    ->name('invoices.public');
Route::get('i/{invoice}/pdf', [InvoiceShareController::class, 'publicPdf'])
    ->middleware(['signed', 'throttle:30,1,web-i-invoice-pdf'])
    ->name('invoices.public.pdf');

// The QR code on the review invite. It is scanned on a phone that is not
// signed in, so the signature (not a login) says whose invite it is: the
// review is recorded for that account and the phone goes on to Google.
Route::get('review/scan/{user}', [\App\Http\Controllers\ReviewInviteController::class, 'scanned'])
    ->middleware(['signed', 'throttle:30,1,web-review-scan'])
    ->whereNumber('user')
    ->name('review-invite.scan');

// Public signed quotation link — same threat model as the invoice version.
Route::get('q/{quotation}', [QuotationShareController::class, 'publicView'])
    ->middleware(['signed', 'throttle:30,1,web-q-quotation'])
    ->name('quotations.public');
Route::get('q/{quotation}/pdf', [QuotationShareController::class, 'publicPdf'])
    ->middleware(['signed', 'throttle:30,1,web-q-quotation-pdf'])
    ->name('quotations.public.pdf');

// Public blog — drives SEO traffic. Open to everyone, no auth.
// Throttle each show route to 60/min so a scraper or bot can't hammer the
// per-post view counter.
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
// Declared before /blog/{slug} so the feed is not captured as a post slug.
Route::get('/blog/feed.xml', [BlogController::class, 'feed'])->name('blog.feed');

Route::get('/blog/{slug}', [BlogController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:60,1,web-blog-slug')
    ->name('blog.show');

// Subscribe on any public page: an account first, then the payment page.
Route::get('/subscribe', [\App\Http\Controllers\PlanController::class, 'subscribe'])->name('subscribe');

// The link in an offer email. Mail apps press it themselves (one-click), so there is no form key.
Route::middleware(['signed:relative', 'throttle:30,1,unsubscribe'])->group(function () {
    Route::get('/email/unsubscribe/{user}', [\App\Http\Controllers\UnsubscribeController::class, 'show'])->name('email.unsubscribe');
    Route::post('/email/unsubscribe/{user}', [\App\Http\Controllers\UnsubscribeController::class, 'store'])
        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
});

Route::prefix('/')->name('pages.')->group(function () {
    // Indexable tools / guides — high-intent organic landing pages.
    Route::view('/gst-calculator', 'pages.gst-calculator')->name('gst-calculator');
    // Chromeless, iframe-embeddable calculator for third-party sites — a
    // backlink/referral surface. noindex (set in the view) keeps it out of the
    // index so it never competes with the full page above.
    Route::view('/gst-calculator/embed', 'pages.gst-calculator-embed')->name('gst-calculator.embed');
    Route::view('/gst-invoice-format', 'pages.gst-invoice-format')->name('gst-invoice-format');
    Route::view('/billing-software', 'pages.billing-software')->name('billing-software');
    // The two pages used to live at addresses with "free" in them. Old
    // links and search results keep working.
    Route::permanentRedirect('/free-gst-invoice-format', '/gst-invoice-format');
    Route::permanentRedirect('/free-billing-software', '/billing-software');
    Route::permanentRedirect('/features/tally-export', '/features/accounting-export');
    Route::view('/cash-memo-format', 'pages.cash-memo-format')->name('cash-memo-format');
    Route::view('/gst-credit-note-format', 'pages.credit-note-format')->name('credit-note-format');
    // More guides, one address each. The words are in config/guide_pages.php.
    Route::get('/{guide}', fn (string $guide) => view('pages.guide', ['slug' => $guide, 'page' => config('guide_pages.pages')[$guide]]))
        ->whereIn('guide', array_keys(config('guide_pages.pages')))->name('guide');
    // Standalone pages for the main home-page sections (previously #anchors) —
    // each an indexable, separately-rankable page in its own right.
    Route::view('/features', 'pages.features')->name('features');
    // One page per feature. The words are in config/feature_pages.php.
    Route::get('/features/{slug}', function (string $slug) {
        $page = config('feature_pages.pages')[$slug] ?? abort(404);

        return view('pages.feature', compact('slug', 'page'));
    })->name('feature');
    Route::view('/how-to-use', 'pages.how-to-use')->name('how-to-use');
    // The phone app opens this, so a new video needs no app release.
    Route::get('/tutorial', fn () => redirect()->away('https://www.youtube.com/watch?v=' . config('tutorial.id')))->name('tutorial');
    // Downloadable manuals. Public and unauthenticated so a prospect can read
    // the whole thing before signing up, and so crawlers can reach them.
    Route::get('/manuals/apna-invoice-handbook.pdf', [ManualController::class, 'handbook'])
        ->name('manuals.handbook');
    Route::get('/manuals/apna-invoice-quick-start.pdf', [ManualController::class, 'quickStart'])
        ->name('manuals.quick-start');
    // Where "Install app" leads when the browser has no install window of its own.
    Route::view('/install', 'pages.install')->name('install');
    Route::view('/pricing', 'pages.pricing')->name('pricing');
    // Landing page for paid ads: one goal (sign up), headline matched to the
    // ad group with ?for=. Not in the sitemap and noindex (it repeats the home page).
    Route::view('/start', 'pages.start')->name('start');
    Route::view('/faq', 'pages.faq')->name('faq');
    // Search over every public page, guide and question. The list is fetched
    // once and matched in the browser, so it answers while you type.
    Route::view('/search', 'pages.search')->name('search');
    Route::get('/search/site.json', fn () => response()->json(\App\Support\SiteSearch::entries())
        ->header('Cache-Control', 'public, max-age=3600'))->name('search.index');
    Route::view('/about', 'pages.about')->name('about');
    Route::view('/press', 'pages.press')->name('press');
    // Partner programme page taken down for now (view kept in
    // pages/partners.blade.php). Old links land on Contact.
    Route::redirect('/partners', '/contact', 302);
    Route::view('/contact', 'pages.contact')->name('contact');
    Route::post('/contact', [ContactController::class, 'send'])
        ->middleware('throttle:5,10,web-contact')
        ->name('contact.send');
    Route::view('/terms', 'pages.terms')->name('terms');
    Route::view('/privacy', 'pages.privacy')->name('privacy');
    Route::view('/refund', 'pages.refund')->name('refund');
    Route::view('/cookies', 'pages.cookies')->name('cookies');
    Route::view('/security', 'pages.security')->name('security');
});

// Team invite link: open to anyone with the link; accepting needs sign-in.
Route::get('/team/join/{token}', [\App\Http\Controllers\TeamController::class, 'join'])->name('team.join');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/team', [\App\Http\Controllers\TeamController::class, 'index'])->name('team.index');
    // The guided tour: remembered per person (a team member, not the owner they act as).
    Route::post('/guide/complete', function (\Illuminate\Http\Request $request) {
        (\App\Support\Team::realUser() ?? $request->user())->forceFill(['guide_completed_at' => now()])->save();

        return response()->noContent();
    })->name('guide.complete');
    Route::post('/team', [\App\Http\Controllers\TeamController::class, 'invite'])->middleware('throttle:20,1,web-team')->name('team.invite');
    Route::patch('/team/{member}', [\App\Http\Controllers\TeamController::class, 'update'])->name('team.update');
    Route::delete('/team/{member}', [\App\Http\Controllers\TeamController::class, 'destroy'])->name('team.destroy');
    Route::post('/team/join/{token}', [\App\Http\Controllers\TeamController::class, 'accept'])->name('team.accept');
    Route::post('/team/leave/{member}', [\App\Http\Controllers\TeamController::class, 'leave'])->name('team.leave');

    Route::prefix('setup')->name('onboarding.')->group(function () {
        Route::get('/', [OnboardingController::class, 'index'])->name('index');
        Route::get('/business', [OnboardingController::class, 'business'])->name('business');
        Route::post('/business', [OnboardingController::class, 'saveBusiness'])->name('business.save');
        Route::get('/customer', [OnboardingController::class, 'customer'])->name('customer');
        Route::post('/customer', [OnboardingController::class, 'saveCustomer'])->name('customer.save');
        Route::get('/customer/skip', [OnboardingController::class, 'skipCustomer'])->name('customer.skip');
        Route::get('/done', [OnboardingController::class, 'done'])->name('done');
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::view('/help', 'help.index')->name('help');

    // The monthly plan: how the account stands, paying, past payments.
    Route::get('/plan', [\App\Http\Controllers\PlanController::class, 'index'])->name('plan.index');
    Route::post('/plan', [\App\Http\Controllers\PlanController::class, 'store'])->middleware('throttle:10,10,web-plan')->name('plan.store');
    Route::post('/plan/checkout', [\App\Http\Controllers\PlanCheckoutController::class, 'start'])->middleware('throttle:20,10,web-plan-checkout')->name('plan.checkout');
    Route::post('/plan/checkout/confirm', [\App\Http\Controllers\PlanCheckoutController::class, 'confirm'])->middleware('throttle:60,10,web-plan-confirm')->name('plan.checkout.confirm');
    Route::get('/plan/payments/{planPayment}/receipt', [\App\Http\Controllers\PlanController::class, 'receipt'])->name('plan.receipt');
    Route::post('/plan/referral-month', [\App\Http\Controllers\PlanController::class, 'useReferralMonth'])->middleware('throttle:10,10,web-plan-referral')->name('plan.referral-month');

    Route::get('/refer', [ReferralController::class, 'index'])->name('referrals.index');

    // Clears the bell's "new activity" dot. Fired by the dropdown itself,
    // so it is throttled - tapping the bell repeatedly should not write a
    // row per tap.
    // Review invite: the user says they have left (or gone to leave) the
    // Google review, which retires the pop-up for good.
    Route::post('/review-invite/given', [\App\Http\Controllers\ReviewInviteController::class, 'given'])
        ->name('review-invite.given');
    Route::post('/notifications/seen', [NotificationController::class, 'seen'])
        ->middleware('throttle:30,1,web-notifications-seen')
        ->name('notifications.seen');

    // Backups (download + email + toggle). Building a backup ZIP is expensive
    // and sending email is rate-limited by every provider, so we cap both.
    Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
    Route::get('/backup/download', [BackupController::class, 'download'])
        ->middleware('throttle:6,1,web-backup-download')
        ->name('backup.download');
    Route::post('/backup/email', [BackupController::class, 'emailNow'])
        ->middleware('throttle:3,1,web-backup-email')
        ->name('backup.email');
    Route::post('/backup/toggle', [BackupController::class, 'toggle'])->name('backup.toggle');

    // Multi-company routes. /company (singular) keeps the "active company edit"
    // shortcut used by the dashboard and other inbound links. We forward any
    // query string (e.g. ?from=settings) so the destination form can return
    // the user to where they came from after save.
    Route::get('/company', function (Request $request) {
        $company = $request->user()->ensureCompany();
        $query = $request->query();
        return redirect()->route('companies.edit', array_merge(['company' => $company->id], $query));
    })->name('company.edit');

    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
    Route::patch('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
    Route::post('/company/ask-payment-off', [CompanyController::class, 'askPaymentOff'])->name('companies.ask-payment-off');
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
    Route::post('/companies/{company}/switch', [CompanyController::class, 'switch'])->name('companies.switch');

    // Legacy alias: code that still posts to /company updates the active company
    Route::patch('/company', function (Request $request) {
        $company = $request->user()->ensureCompany();
        return app(CompanyController::class)->update($request, $company);
    })->name('company.update');

    Route::resource('customers', CustomerController::class)->except(['show']);
    Route::get('customers/{customer}/ledger', [CustomerController::class, 'ledger'])->name('customers.ledger');
    Route::get('customers/{customer}/ledger/pdf', [CustomerController::class, 'ledgerPdf'])->name('customers.ledger.pdf');
    Route::post('customers/{customer}/opening-payments', [\App\Http\Controllers\OpeningBalancePaymentController::class, 'storeCustomer'])->name('customers.opening-payments.store');
    Route::delete('customers/{customer}/opening-payments/{payment}', [\App\Http\Controllers\OpeningBalancePaymentController::class, 'destroyCustomer'])->name('customers.opening-payments.destroy');
    // JSON endpoint for the inline "+ New customer" modal on invoice/quotation
    // forms — keeps the user from losing their typed work to a page navigation.
    Route::post('customers/quick-create', [CustomerController::class, 'quickStore'])->name('customers.quick-create');

    // Typeahead behind the search boxes on the invoice and customer lists.
    // Read-only, scoped to the signed-in user's active company.
    Route::get('search/suggest', [SearchController::class, 'suggest'])->name('search.suggest');

    // A fresh form token for entries made without internet, and which of them
    // (?ids=a,b) have been saved already.
    Route::get('offline/session', [\App\Http\Controllers\OfflineController::class, 'session'])->name('offline.session');

    Route::get('products/search', [ProductController::class, 'search'])->name('products.search');
    // Lightweight inline create from the invoice form — same pattern as customers.quick-create.
    Route::post('products/quick-create', [ProductController::class, 'quickStore'])->name('products.quick-create');
    // Un-archive. Archiving happens through destroy() when a product has
    // invoice history; without this there is no way back from the list.
    Route::post('products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');
    Route::get('products/{product}/stock', [ProductController::class, 'stock'])->name('products.stock');
    Route::post('products/{product}/stock', [ProductController::class, 'adjustStock'])->name('products.stock.adjust');
    Route::resource('products', ProductController::class)->except(['show']);

    Route::get('invoices/export/gstr1', [InvoiceController::class, 'gstr1Csv'])->name('invoices.gstr1');
    Route::get('invoices/templates', [InvoiceController::class, 'templates'])->name('invoices.templates');
    Route::get('invoices/templates/{template}/preview', [InvoiceController::class, 'templatePreview'])->name('invoices.templates.preview');
    // Invoices list, ticked rows: a ZIP of their PDFs, or email reminders.
    Route::post('invoices/bulk/pdf', [InvoiceController::class, 'bulkPdf'])
        ->middleware('throttle:10,1,web-invoices-bulk-pdf')->name('invoices.bulk-pdf');
    Route::post('invoices/bulk/remind', [InvoiceController::class, 'bulkRemind'])
        ->middleware('throttle:5,1,web-invoices-bulk-remind')->name('invoices.bulk-remind');
    // "Speak the bill": a sentence becomes a filled-in new invoice form.
    Route::post('invoices/spoken', [\App\Http\Controllers\SpokenBillController::class, 'store'])
        ->middleware('throttle:30,1,web-invoices-spoken')->name('invoices.spoken');
    Route::resource('invoices', InvoiceController::class);
    Route::post('invoices/{invoice}/finalize', [InvoiceController::class, 'finalize'])->name('invoices.finalize');
    Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment'])->name('invoices.payments');
    Route::post('invoices/{invoice}/refunds', [InvoiceController::class, 'recordRefund'])->name('invoices.refunds');
    // Advances received before the invoice: receipt voucher (Rule 50), later
    // set against an invoice of the same customer.
    Route::post('invoices/{invoice}/adjust-advance', [\App\Http\Controllers\CustomerAdvanceController::class, 'adjust'])->name('invoices.advances.adjust');
    Route::get('advances', [\App\Http\Controllers\CustomerAdvanceController::class, 'index'])->name('advances.index');
    Route::get('advances/create', [\App\Http\Controllers\CustomerAdvanceController::class, 'create'])->name('advances.create');
    Route::post('advances', [\App\Http\Controllers\CustomerAdvanceController::class, 'store'])->name('advances.store');
    Route::get('advances/{advance}', [\App\Http\Controllers\CustomerAdvanceController::class, 'show'])->name('advances.show');
    Route::get('advances/{advance}/pdf', [\App\Http\Controllers\CustomerAdvanceController::class, 'pdf'])->name('advances.pdf');
    Route::delete('advances/{advance}', [\App\Http\Controllers\CustomerAdvanceController::class, 'destroy'])->name('advances.destroy');
    Route::post('advances/{advance}/refunds', [\App\Http\Controllers\CustomerAdvanceController::class, 'refund'])->name('advances.refunds.store');
    Route::get('advances/{advance}/refunds/{refund}/pdf', [\App\Http\Controllers\CustomerAdvanceController::class, 'refundPdf'])->name('advances.refunds.pdf');
    Route::delete('advances/{advance}/refunds/{refund}', [\App\Http\Controllers\CustomerAdvanceController::class, 'destroyRefund'])->name('advances.refunds.destroy');
    Route::get('payments/{payment}/receipt', [InvoiceController::class, 'receipt'])->name('payments.receipt');
    Route::delete('payments/{payment}', [InvoiceController::class, 'deletePayment'])->name('payments.destroy');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::get('invoices/{invoice}/print', [InvoiceController::class, 'printView'])->name('invoices.print');
    // Duplicate any invoice into a fresh editable draft (repeat-billing convenience).
    Route::post('invoices/{invoice}/duplicate', [InvoiceController::class, 'duplicate'])->name('invoices.duplicate');

    // E-way bill and e-invoice through the free government portals: the JSON
    // for their bulk upload, and the numbers they return recorded back.
    Route::get('invoices/{invoice}/eway-bill', [\App\Http\Controllers\EwayBillController::class, 'show'])->name('invoices.eway-bill');
    Route::post('invoices/{invoice}/eway-bill/json', [\App\Http\Controllers\EwayBillController::class, 'json'])->name('invoices.eway-bill.json');
    Route::post('invoices/{invoice}/eway-bill', [\App\Http\Controllers\EwayBillController::class, 'store'])->name('invoices.eway-bill.store');
    Route::get('invoices/{invoice}/e-invoice', [\App\Http\Controllers\EInvoiceController::class, 'show'])->name('invoices.einvoice');
    Route::post('invoices/{invoice}/e-invoice/json', [\App\Http\Controllers\EInvoiceController::class, 'json'])->name('invoices.einvoice.json');
    Route::post('invoices/{invoice}/e-invoice', [\App\Http\Controllers\EInvoiceController::class, 'store'])->middleware('throttle:30,1,web-irn')->name('invoices.einvoice.store');
    Route::post('invoices/{invoice}/e-invoice/remove', [\App\Http\Controllers\EInvoiceController::class, 'destroy'])->name('invoices.einvoice.destroy');

    // Share + cancel. Outbound email endpoints are rate-limited to stop a
    // compromised account from blasting customers / burning SES quota.
    Route::post('invoices/{invoice}/share/email', [InvoiceShareController::class, 'email'])
        ->middleware('throttle:10,1,web-invoices-invoice-share-email')
        ->name('invoices.share.email');
    Route::get('invoices/{invoice}/share/link', [InvoiceShareController::class, 'publicLink'])->name('invoices.share.link');
    // Share panel: save the customer's mobile in place so WhatsApp can be used.
    Route::post('invoices/{invoice}/customer-phone', [InvoiceShareController::class, 'saveCustomerPhone'])
        ->middleware('throttle:20,1')
        ->name('invoices.customer-phone');
    Route::post('invoices/{invoice}/cancel', [InvoiceShareController::class, 'cancel'])->name('invoices.cancel');
    Route::post('invoices/{invoice}/gstr1-amendments', [\App\Http\Controllers\Gstr1AmendmentController::class, 'store'])->name('invoices.amendments.store');
    Route::delete('invoices/{invoice}/gstr1-amendments/{amendment}', [\App\Http\Controllers\Gstr1AmendmentController::class, 'destroy'])->name('invoices.amendments.destroy');

    // Payment reminders — hard cap to prevent spam against a single customer.
    Route::post('invoices/{invoice}/remind', [InvoiceController::class, 'sendReminder'])
        ->middleware('throttle:5,1,web-invoices-invoice-remind')
        ->name('invoices.remind');

    // Quotations (Proforma) — pre-sale price proposals. Entirely separate from
    // invoices and excluded from GST returns / books-locked enforcement. Once
    // accepted, a quote can be converted ONCE to a draft tax invoice.
    Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
    Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->name('quotations.send');
    Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->name('quotations.accept');
    Route::post('quotations/{quotation}/decline', [QuotationController::class, 'decline'])->name('quotations.decline');
    Route::post('quotations/{quotation}/convert', [QuotationController::class, 'convertToInvoice'])->name('quotations.convert');
    Route::post('quotations/{quotation}/duplicate', [QuotationController::class, 'duplicate'])->name('quotations.duplicate');
    Route::post('quotations/{quotation}/share/email', [QuotationShareController::class, 'email'])
        ->middleware('throttle:10,1,web-quotations-quotation-share-email')
        ->name('quotations.share.email');
    Route::get('quotations/{quotation}/share/link', [QuotationShareController::class, 'publicLink'])->name('quotations.share.link');
    Route::resource('quotations', QuotationController::class);

    // Credit notes (Section 34 CGST). Always linked to a parent invoice.
    Route::get('invoices/{invoice}/credit-notes/create', [CreditNoteController::class, 'create'])->name('credit-notes.create');
    Route::get('invoices/{invoice}/debit-note', [InvoiceController::class, 'createDebitNote'])->name('invoices.debit-note');
    Route::get('recurring-invoices', [\App\Http\Controllers\RecurringInvoiceController::class, 'index'])->name('recurring-invoices.index');
    Route::post('invoices/{invoice}/recurring', [\App\Http\Controllers\RecurringInvoiceController::class, 'store'])->name('invoices.recurring.store');
    Route::post('recurring-invoices/{recurring}/toggle', [\App\Http\Controllers\RecurringInvoiceController::class, 'toggle'])->name('recurring-invoices.toggle');
    Route::delete('recurring-invoices/{recurring}', [\App\Http\Controllers\RecurringInvoiceController::class, 'destroy'])->name('recurring-invoices.destroy');
    Route::post('invoices/{invoice}/credit-notes', [CreditNoteController::class, 'store'])->name('credit-notes.store');
    Route::delete('credit-notes/{creditNote}', [CreditNoteController::class, 'destroy'])->name('credit-notes.destroy');
    Route::get('credit-notes/{creditNote}/pdf', [CreditNoteController::class, 'pdf'])->name('credit-notes.pdf');

    // Finance — P&L analytics + expense tracking
    Route::get('/finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('/finance/pnl/export/pdf', [FinanceController::class, 'pnlPdf'])->name('finance.pnl.export.pdf');
    Route::get('/finance/pnl/export/csv', [FinanceController::class, 'pnlCsv'])->name('finance.pnl.export.csv');
    Route::get('/finance/export/accounting', \App\Http\Controllers\TallyExportController::class)->middleware('throttle:20,1,web-tally')->name('finance.export.tally');
    Route::get('/finance/aging', [FinanceController::class, 'aging'])->name('finance.aging');
    Route::get('/finance/aging/export/pdf', [FinanceController::class, 'agingPdf'])->name('finance.aging.export.pdf');
    Route::get('/finance/aging/export/csv', [FinanceController::class, 'agingCsv'])->name('finance.aging.export.csv');
    Route::get('/finance/gst-returns', [\App\Http\Controllers\GstReturnsController::class, 'index'])->name('finance.returns');
    Route::get('/finance/gst-returns/annual', [\App\Http\Controllers\GstReturnsController::class, 'annual'])->name('finance.returns.annual');
    Route::get('/finance/gst-returns/annual/pdf', [\App\Http\Controllers\GstReturnsController::class, 'annualPdf'])->name('finance.returns.annual.pdf');
    Route::post('/finance/gst-returns/filed', [\App\Http\Controllers\GstReturnsController::class, 'markFiled'])->middleware('throttle:30,1,web-gst-filed')->name('finance.returns.filed');
    Route::post('/finance/gst-returns/filed/{filing}/remove', [\App\Http\Controllers\GstReturnsController::class, 'unmarkFiled'])->name('finance.returns.unfiled');
    Route::get('/finance/gstr1', [FinanceController::class, 'gstr1'])->name('finance.gstr1');
    Route::get('/finance/gstr1/export/xlsx', [FinanceController::class, 'gstr1Xlsx'])->name('finance.gstr1.export.xlsx');
    Route::get('/finance/gstr1/export/json', [FinanceController::class, 'gstr1Json'])->name('finance.gstr1.export.json');
    Route::get('/finance/e-invoices', [\App\Http\Controllers\EInvoiceController::class, 'index'])->name('finance.einvoices');
    Route::get('/finance/e-invoices/json', [\App\Http\Controllers\EInvoiceController::class, 'bulkJson'])->name('finance.einvoices.json');
    Route::post('/finance/e-invoices/import', [\App\Http\Controllers\EInvoiceController::class, 'bulkImport'])->middleware('throttle:20,1,web-irn-bulk')->name('finance.einvoices.import');
    Route::get('/bank', [\App\Http\Controllers\BankReconciliationController::class, 'index'])->name('bank.index');
    Route::post('/bank', [\App\Http\Controllers\BankReconciliationController::class, 'upload'])->middleware('throttle:20,1,web-bank')->name('bank.upload');
    Route::post('/bank/auto-match', [\App\Http\Controllers\BankReconciliationController::class, 'autoMatch'])->name('bank.auto-match');
    Route::get('/bank/sort', [\App\Http\Controllers\BankSortController::class, 'index'])->name('bank.sort');
    Route::post('/bank/sort', [\App\Http\Controllers\BankSortController::class, 'store'])->name('bank.sort.store');
    Route::post('/bank/settle', [\App\Http\Controllers\BankReconciliationController::class, 'settleSure'])->name('bank.settle-sure');
    Route::post('/bank/lines/{line}/match', [\App\Http\Controllers\BankReconciliationController::class, 'match'])->name('bank.lines.match');
    Route::post('/bank/lines/{line}/unmatch', [\App\Http\Controllers\BankReconciliationController::class, 'unmatch'])->name('bank.lines.unmatch');
    Route::post('/bank/lines/{line}/ignore', [\App\Http\Controllers\BankReconciliationController::class, 'ignore'])->name('bank.lines.ignore');
    Route::delete('/bank/statements/{statement}', [\App\Http\Controllers\BankReconciliationController::class, 'destroy'])->name('bank.statements.destroy');
    Route::get('/finance/gstr2b', [\App\Http\Controllers\Gstr2bController::class, 'show'])->name('finance.gstr2b');
    Route::post('/finance/gstr2b', [\App\Http\Controllers\Gstr2bController::class, 'upload'])->middleware('throttle:20,1,web-finance-gstr2b')->name('finance.gstr2b.upload');
    Route::get('/finance/gstr2b/export', [\App\Http\Controllers\Gstr2bController::class, 'export'])->name('finance.gstr2b.export');
    Route::get('/finance/gstr3b', [FinanceController::class, 'gstr3b'])->name('finance.gstr3b');
    Route::get('/finance/gstr3b/export/pdf', [FinanceController::class, 'gstr3bPdf'])->name('finance.gstr3b.export.pdf');
    Route::get('/finance/gstr3b/export/csv', [FinanceController::class, 'gstr3bCsv'])->name('finance.gstr3b.export.csv');
    // Rule 42 common credit reversal, accepted into GSTR-3B 4(B)(1).
    Route::post('/finance/gstr3b/rule42', [\App\Http\Controllers\Rule42Controller::class, 'accept'])->middleware('throttle:30,1,web-rule42')->name('finance.gstr3b.rule42.accept');
    Route::post('/finance/gstr3b/rule42/remove', [\App\Http\Controllers\Rule42Controller::class, 'withdraw'])->middleware('throttle:30,1,web-rule42')->name('finance.gstr3b.rule42.remove');
    Route::post('/finance/gstr3b/rule43', [\App\Http\Controllers\Rule42Controller::class, 'acceptRule43'])->middleware('throttle:30,1,web-rule42')->name('finance.gstr3b.rule43.accept');
    Route::post('/finance/gstr3b/rule43/remove', [\App\Http\Controllers\Rule42Controller::class, 'withdrawRule43'])->middleware('throttle:30,1,web-rule42')->name('finance.gstr3b.rule43.remove');
    Route::get('/finance/other-income', [\App\Http\Controllers\OtherReceiptController::class, 'index'])->name('finance.other-income.index');
    Route::post('/finance/other-income', [\App\Http\Controllers\OtherReceiptController::class, 'store'])->name('finance.other-income.store');
    Route::patch('/finance/other-income/{otherReceipt}', [\App\Http\Controllers\OtherReceiptController::class, 'update'])->name('finance.other-income.update');
    Route::delete('/finance/other-income/{otherReceipt}', [\App\Http\Controllers\OtherReceiptController::class, 'destroy'])->name('finance.other-income.destroy');
    Route::get('/finance/expenses', [FinanceController::class, 'expenses'])->name('finance.expenses');
    Route::get('/finance/expenses/export/pdf', [FinanceController::class, 'expensesPdf'])->name('finance.expenses.export.pdf');
    Route::get('/finance/expenses/export/csv', [FinanceController::class, 'expensesCsv'])->name('finance.expenses.export.csv');
    Route::get('/finance/expenses/create', [FinanceController::class, 'createExpense'])->name('finance.expenses.create');
    Route::post('/finance/expenses', [FinanceController::class, 'storeExpense'])->name('finance.expenses.store');
    Route::get('/finance/expenses/{expense}/pdf', [FinanceController::class, 'expensePdf'])->name('finance.expenses.pdf');
    Route::get('/finance/expenses/{expense}/edit', [FinanceController::class, 'editExpense'])->name('finance.expenses.edit');
    Route::get('/finance/expenses/{expense}/duplicate', [FinanceController::class, 'duplicateExpense'])->name('finance.expenses.duplicate');
    Route::patch('/finance/expenses/{expense}', [FinanceController::class, 'updateExpense'])->name('finance.expenses.update');
    Route::delete('/finance/expenses/{expense}', [FinanceController::class, 'destroyExpense'])->name('finance.expenses.destroy');

    // Excel / CSV import: template → upload → preview → confirm.
    Route::get('/import/{type}', [\App\Http\Controllers\ImportController::class, 'show'])->name('imports.show');
    Route::get('/import/{type}/template', [\App\Http\Controllers\ImportController::class, 'template'])->name('imports.template');
    Route::post('/import/{type}/preview', [\App\Http\Controllers\ImportController::class, 'preview'])
        ->middleware('throttle:20,1,web-import-type-preview')->name('imports.preview');
    Route::post('/import/{type}/confirm', [\App\Http\Controllers\ImportController::class, 'confirm'])->name('imports.confirm');

    // Reports hub, the on-screen viewer, and every list's Excel / CSV / PDF /
    // Print export (see config/reports.php).
    Route::get('/reports', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [\App\Http\Controllers\ReportController::class, 'show'])->name('reports.show');
    Route::get('/reports/{report}/{format}', [\App\Http\Controllers\ReportController::class, 'export'])
        ->where('format', 'xlsx|csv|pdf|print')
        ->name('reports.export');

    // Purchase bills — supplier invoices you received: payables + input credit.
    Route::get('/purchases', [\App\Http\Controllers\PurchaseBillController::class, 'index'])->name('purchases.index');
    Route::get('/purchases/create', [\App\Http\Controllers\PurchaseBillController::class, 'create'])->name('purchases.create');
    Route::post('/purchases', [\App\Http\Controllers\PurchaseBillController::class, 'store'])->name('purchases.store');
    Route::get('/purchases/{purchaseBill}', [\App\Http\Controllers\PurchaseBillController::class, 'show'])->name('purchases.show');
    Route::get('/purchases/{purchaseBill}/pdf', [\App\Http\Controllers\PurchaseBillController::class, 'pdf'])->name('purchases.pdf');
    Route::get('/purchases/{purchaseBill}/payments/{purchasePayment}/voucher', [\App\Http\Controllers\PurchaseBillController::class, 'paymentVoucher'])->name('purchases.payments.voucher');
    Route::get('/purchases/{purchaseBill}/edit', [\App\Http\Controllers\PurchaseBillController::class, 'edit'])->name('purchases.edit');
    Route::put('/purchases/{purchaseBill}', [\App\Http\Controllers\PurchaseBillController::class, 'update'])->name('purchases.update');
    Route::delete('/purchases/{purchaseBill}', [\App\Http\Controllers\PurchaseBillController::class, 'destroy'])->name('purchases.destroy');
    Route::post('/purchases/{purchaseBill}/payments', [\App\Http\Controllers\PurchaseBillController::class, 'storePayment'])->name('purchases.payments.store');
    Route::delete('/purchases/{purchaseBill}/payments/{purchasePayment}', [\App\Http\Controllers\PurchaseBillController::class, 'destroyPayment'])->name('purchases.payments.destroy');
    // A new purchase invoice filled in from this one, and the supplier's
    // credit / debit notes against it (s.34).
    Route::get('/purchases/{purchaseBill}/duplicate', [\App\Http\Controllers\PurchaseBillController::class, 'duplicate'])->name('purchases.duplicate');
    Route::get('/purchases/{purchaseBill}/notes/create', [\App\Http\Controllers\SupplierNoteController::class, 'create'])->name('purchases.notes.create');
    Route::post('/purchases/{purchaseBill}/notes', [\App\Http\Controllers\SupplierNoteController::class, 'store'])->name('purchases.notes.store');
    Route::delete('/purchases/{purchaseBill}/notes/{supplierNote}', [\App\Http\Controllers\SupplierNoteController::class, 'destroy'])->name('purchases.notes.destroy');

    // Vendors — the suppliers behind purchase bills.
    Route::get('/vendors', [\App\Http\Controllers\VendorController::class, 'index'])->name('vendors.index');
    Route::get('/vendors/create', [\App\Http\Controllers\VendorController::class, 'create'])->name('vendors.create');
    Route::post('/vendors', [\App\Http\Controllers\VendorController::class, 'store'])->name('vendors.store');
    Route::get('/vendors/{vendor}/edit', [\App\Http\Controllers\VendorController::class, 'edit'])->name('vendors.edit');
    Route::put('/vendors/{vendor}', [\App\Http\Controllers\VendorController::class, 'update'])->name('vendors.update');
    Route::delete('/vendors/{vendor}', [\App\Http\Controllers\VendorController::class, 'destroy'])->name('vendors.destroy');
    Route::get('/vendors/{vendor}/ledger', [\App\Http\Controllers\VendorController::class, 'ledger'])->name('vendors.ledger');
    Route::get('/vendors/{vendor}/ledger/pdf', [\App\Http\Controllers\VendorController::class, 'ledgerPdf'])->name('vendors.ledger.pdf');
    Route::post('/vendors/{vendor}/opening-payments', [\App\Http\Controllers\OpeningBalancePaymentController::class, 'storeVendor'])->name('vendors.opening-payments.store');
    Route::delete('/vendors/{vendor}/opening-payments/{payment}', [\App\Http\Controllers\OpeningBalancePaymentController::class, 'destroyVendor'])->name('vendors.opening-payments.destroy');

    // Cash Memos — self-prepared purchase vouchers for cash purchases
    Route::get('/finance/cash-memos', [CashMemoController::class, 'index'])->name('finance.cash-memos.index');
    // Bulk export routes — placed BEFORE the {cashMemo} routes so "export"
    // isn't captured as a memo id by Laravel's route binding.
    Route::get('/finance/cash-memos/export/pdf', [CashMemoController::class, 'exportPdf'])->name('finance.cash-memos.export.pdf');
    Route::get('/finance/cash-memos/export/csv', [CashMemoController::class, 'exportCsv'])->name('finance.cash-memos.export.csv');
    Route::get('/finance/cash-memos/create', [CashMemoController::class, 'create'])->name('finance.cash-memos.create');
    Route::post('/finance/cash-memos', [CashMemoController::class, 'store'])->name('finance.cash-memos.store');
    Route::get('/finance/cash-memos/{cashMemo}', [CashMemoController::class, 'show'])->name('finance.cash-memos.show');
    Route::get('/finance/cash-memos/{cashMemo}/edit', [CashMemoController::class, 'edit'])->name('finance.cash-memos.edit');
    Route::put('/finance/cash-memos/{cashMemo}', [CashMemoController::class, 'update'])->name('finance.cash-memos.update');
    Route::get('/finance/cash-memos/{cashMemo}/pdf', [CashMemoController::class, 'pdf'])->name('finance.cash-memos.pdf');
    Route::delete('/finance/cash-memos/{cashMemo}', [CashMemoController::class, 'destroy'])->name('finance.cash-memos.destroy');

    // Stop impersonation — must be reachable by the CURRENTLY logged-in user
    // (who isn't a super admin during impersonation), so it sits outside the
    // super-admin middleware.
    Route::post('/admin/impersonation/stop', [\App\Http\Controllers\Admin\DashboardController::class, 'stopImpersonate'])
        ->name('admin.impersonation.stop');

    // The emailed code in front of the panel (App\Support\AdminAccess).
    Route::middleware('super-admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/confirm', [\App\Http\Controllers\Admin\ConfirmController::class, 'show'])->name('confirm');
        Route::post('/confirm', [\App\Http\Controllers\Admin\ConfirmController::class, 'store'])->middleware('throttle:20,1,admin-confirm')->name('confirm.store');
        Route::post('/confirm/resend', [\App\Http\Controllers\Admin\ConfirmController::class, 'resend'])->middleware('throttle:10,1,admin-resend')->name('confirm.resend');
        Route::post('/lock', [\App\Http\Controllers\Admin\ConfirmController::class, 'lock'])->name('lock');
    });

    // Super-admin analytics panel
    Route::middleware(['super-admin', 'admin-code'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/users', [\App\Http\Controllers\Admin\DashboardController::class, 'users'])->name('users');
        // Before /users/{user}, or "export" would be read as a user id.
        Route::get('/users/export', [\App\Http\Controllers\Admin\DashboardController::class, 'exportUsers'])->name('users.export');
        Route::get('/users/{user}', [\App\Http\Controllers\Admin\DashboardController::class, 'userDetail'])->name('users.show');
        Route::post('/users/{user}/impersonate', [\App\Http\Controllers\Admin\DashboardController::class, 'impersonate'])->middleware('throttle:30,1,admin-impersonate')->name('users.impersonate');
        Route::post('/users/{user}/reset-password', [\App\Http\Controllers\Admin\DashboardController::class, 'resetPassword'])->middleware('throttle:10,1,admin-password')->name('users.reset-password');
        Route::get('/activity', [\App\Http\Controllers\Admin\DashboardController::class, 'activity'])->name('activity');
        Route::get('/invoices', [\App\Http\Controllers\Admin\DashboardController::class, 'invoices'])->name('invoices');
        Route::get('/companies', [\App\Http\Controllers\Admin\DashboardController::class, 'companies'])->name('companies');
        Route::get('/customers', [\App\Http\Controllers\Admin\DashboardController::class, 'customers'])->name('customers');

        // Every account's subscription: dates, status, reminders.
        Route::get('/subscriptions', [\App\Http\Controllers\Admin\SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::get('/subscriptions/export', [\App\Http\Controllers\Admin\SubscriptionController::class, 'export'])->name('subscriptions.export');
        Route::post('/subscriptions/{user}/remind', [\App\Http\Controllers\Admin\SubscriptionController::class, 'remind'])->middleware('throttle:60,1,admin-remind')->name('subscriptions.remind');
        Route::post('/subscriptions/{user}/months', [\App\Http\Controllers\Admin\SubscriptionController::class, 'addMonths'])->middleware('throttle:60,1,admin-add-months')->name('subscriptions.months');

        // Plan payments reported by customers, to confirm against the bank.
        Route::get('/plan-payments', [\App\Http\Controllers\Admin\PlanPaymentController::class, 'index'])->name('plan-payments.index');
        Route::get('/plan-payments/export', [\App\Http\Controllers\Admin\PlanPaymentController::class, 'export'])->name('plan-payments.export');
        Route::post('/plan-orders/{order}', [\App\Http\Controllers\Admin\PlanPaymentController::class, 'order'])->name('plan-orders.update');
        Route::post('/plan-payments/{payment}/approve', [\App\Http\Controllers\Admin\PlanPaymentController::class, 'approve'])->name('plan-payments.approve');
        Route::post('/plan-payments/{payment}/reject', [\App\Http\Controllers\Admin\PlanPaymentController::class, 'reject'])->name('plan-payments.reject');
        Route::post('/plan-payments/{payment}/refund', [\App\Http\Controllers\Admin\PlanPaymentController::class, 'refund'])->name('plan-payments.refund');
        Route::get('/plan-payments/{payment}/document', [\App\Http\Controllers\Admin\PlanPaymentController::class, 'document'])->name('plan-payments.document');

        // Messages to users, by email or WhatsApp.
        Route::controller(\App\Http\Controllers\Admin\MessageController::class)->prefix('messages')->name('messages.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/new', 'create')->name('create');
            Route::get('/people', 'people')->middleware('throttle:120,1,admin-people')->name('people');
            Route::post('/count', 'count')->middleware('throttle:120,1,admin-count')->name('count');
            Route::post('/', 'store')->name('store');
            Route::get('/{message}', 'show')->whereNumber('message')->name('show');
            Route::get('/{message}/edit', 'edit')->name('edit');
            Route::put('/{message}', 'update')->name('update');
            Route::delete('/{message}', 'destroy')->name('destroy');
            Route::post('/{message}/test', 'test')->middleware('throttle:10,1,admin-test')->name('test');
            Route::post('/{message}/send', 'send')->middleware('throttle:10,1,admin-send')->name('send');
            Route::post('/{message}/stop', 'stop')->name('stop');
            Route::post('/{message}/resume', 'resume')->name('resume');
            Route::post('/{message}/people/{recipient}', 'mark')->name('mark');
        });

        // Every email the site sent.
        Route::get('/emails', [\App\Http\Controllers\Admin\EmailController::class, 'index'])->name('emails.index');
        Route::get('/emails/{email}', [\App\Http\Controllers\Admin\EmailController::class, 'show'])->whereNumber('email')->name('emails.show');

        // Personal-data breach register (DPDP §8(6)).
        Route::get('/breaches', [\App\Http\Controllers\Admin\BreachController::class, 'index'])->name('breaches.index');
        Route::get('/breaches/create', [\App\Http\Controllers\Admin\BreachController::class, 'create'])->name('breaches.create');
        Route::post('/breaches', [\App\Http\Controllers\Admin\BreachController::class, 'store'])->name('breaches.store');
        Route::get('/breaches/{breach}', [\App\Http\Controllers\Admin\BreachController::class, 'show'])->name('breaches.show');
        Route::patch('/breaches/{breach}', [\App\Http\Controllers\Admin\BreachController::class, 'update'])->name('breaches.update');
        Route::post('/breaches/{breach}/notify', [\App\Http\Controllers\Admin\BreachController::class, 'notify'])->name('breaches.notify');

        // Blog authoring — full CRUD + quick publish toggle.
        Route::post('/blog/{post}/toggle', [\App\Http\Controllers\Admin\BlogAdminController::class, 'togglePublish'])->name('blog.toggle');
        // AJAX preview — renders raw markdown to safe HTML using the same
        // renderer the public blog uses, so the editor sees prod-true output.
        Route::post('/blog/preview', [\App\Http\Controllers\Admin\BlogAdminController::class, 'preview'])->name('blog.preview');
        // AJAX image upload — used by the toolbar Image button and the paste-from-
        // clipboard handler. Returns JSON { url } that the editor inserts as markdown.
        Route::post('/blog/upload-image', [\App\Http\Controllers\Admin\BlogAdminController::class, 'uploadImage'])->name('blog.upload-image');
        Route::resource('/blog', \App\Http\Controllers\Admin\BlogAdminController::class)->parameters(['blog' => 'post'])->except(['show']);
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/profile/activity', [ProfileController::class, 'activity'])->name('profile.activity');

    // Data & Privacy Center — DPDP data principal rights (consent, access, erasure).
    Route::get('/profile/privacy', [ProfileController::class, 'privacy'])->name('profile.privacy');
    Route::post('/profile/privacy/marketing', [ProfileController::class, 'updateMarketingConsent'])
        ->name('profile.privacy.marketing');

    // Settings hub — single landing page that organises every existing
    // settings route (company, profile, activity, etc.) under one roof.
    // It does NOT replace those routes, only links to them, so existing
    // bookmarks, forms and tests keep working.
    Route::view('/settings', 'settings.index')->name('settings.index');
});

require __DIR__.'/auth.php';
