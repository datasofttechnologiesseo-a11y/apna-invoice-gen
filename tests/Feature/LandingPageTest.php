<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The home page and the ads landing page (/start) sign visitors up on the
 * page itself, with the same form as /register.
 */
class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_can_sign_up_on_the_home_page(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('action="' . route('register') . '"', $html);
        foreach (['name', 'email', 'phone', 'password', 'terms_accepted'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html, "home sign-up form has no {$field}");
        }
        $this->assertStringContainsString('Create account', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_the_home_page_keeps_its_faq_and_calculator(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="faq"', false)->assertSee('"FAQPage"', false)->assertDontSee('/faq"', false)
            ->assertSee('gst-calculator', false);
    }

    public function test_the_ads_page_signs_up_on_the_page_and_stays_focused(): void
    {
        $html = $this->get('/start')->assertOk()->getContent();

        $this->assertStringContainsString('action="' . route('register') . '"', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex', $html);
        // Kept out of the index, and canonical to itself: noindex with a
        // canonical to another page is a mixed signal to Google.
        $this->assertStringContainsString('<link rel="canonical" href="' . rtrim(config('app.url'), '/') . '/start">', $html);
        // No site navigation leading away from sign-up.
        $this->assertStringNotContainsString(route('pages.features'), $html);
        $this->assertStringNotContainsString(route('blog.index'), $html);
        $this->assertStringContainsString(route('login'), $html);
    }

    public function test_the_headline_matches_the_ad_group(): void
    {
        $this->get('/start?for=wholesale')->assertOk()->assertSee('GST billing software for wholesalers and distributors');
        $this->get('/start?for=ca')->assertOk()->assertSee('with GSTR-1 ready for you');
        $this->get('/start?for=shop')->assertOk()->assertSee('GST billing software for shops');
        // Anything else falls back to the default, never echoes the input.
        $this->get('/start?for=%3Cscript%3E')->assertOk()
            ->assertSee('GST billing software for Indian businesses')
            ->assertDontSee('<script>alert', false);
    }

    public function test_a_failed_sign_up_on_the_ads_page_comes_back_to_it(): void
    {
        $this->get('/start?for=shop');
        $this->from('/start?for=shop')->post(route('register'), ['name' => 'Ravi'])
            ->assertRedirect('/start?for=shop')
            ->assertSessionHasErrors(['email', 'phone', 'password', 'terms_accepted']);

        $this->get('/start?for=shop')->assertOk()->assertSee('data-has-errors="1"', false);
    }

    public function test_a_sign_up_from_the_ads_page_goes_on_to_the_email_code(): void
    {
        $this->get('/start?gclid=Cj0abc&utm_campaign=gst-pune');
        $this->from('/start')->post(route('register'), [
            'name' => 'Ravi Kumar', 'phone' => '9876543210', 'email' => 'ravi@example.in',
            'password' => 'Str0ng-pass-123', 'password_confirmation' => 'Str0ng-pass-123', 'terms_accepted' => true,
        ])->assertSessionHasNoErrors()->assertRedirect(route('register.verify'));
    }

    public function test_a_sign_up_that_leaves_out_the_captcha_is_refused(): void
    {
        config(['captcha.secret_key' => 'test-secret', 'captcha.site_key' => 'test-site-key']);
        $this->from('/start')->post(route('register'), [
            'name' => 'Bot', 'phone' => '9876543210', 'email' => 'bot@example.in',
            'password' => 'Str0ng-pass-123', 'password_confirmation' => 'Str0ng-pass-123', 'terms_accepted' => true,
        ])->assertRedirect('/start')->assertSessionHasErrors('cf-turnstile-response');
        $this->assertDatabaseMissing('users', ['email' => 'bot@example.in']);
    }

    public function test_without_turnstile_keys_on_the_server_people_can_still_log_in_and_sign_up(): void
    {
        // A live server with no captcha keys shows no captcha widget, so no
        // answer is ever sent. That must never lock people out. (November
        // 2026: login refused every user, with the message hidden because
        // it belongs to the widget that was not on the page.)
        $missing = [[null, null], ['only-secret', null], [null, 'only-site-key']];

        // The rule as production runs it: it passes, and logs the gap.
        \Illuminate\Support\Facades\Log::spy();
        $this->app->detectEnvironment(fn () => 'production');
        foreach ($missing as [$secret, $site]) {
            config(['captcha.secret_key' => $secret, 'captcha.site_key' => $site]);
            $failed = false;
            (new \App\Rules\TurnstileValid('1.2.3.4'))->validate('cf-turnstile-response', null, function () use (&$failed) { $failed = true; });
            $this->assertFalse($failed, 'missing captcha keys must not block the form');
        }
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->times(3);
        $this->app->detectEnvironment(fn () => 'testing');

        // And a real login goes through each time.
        foreach ($missing as [$secret, $site]) {
            config(['captcha.secret_key' => $secret, 'captcha.site_key' => $site]);
            $user = User::factory()->create(['password' => bcrypt('Str0ng-pass-123')]);
            $this->post(route('login'), ['email' => $user->email, 'password' => 'Str0ng-pass-123'])
                ->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($user);
            auth()->logout();
        }

        $this->from('/start')->post(route('register'), [
            'name' => 'Ravi Kumar', 'phone' => '9876543210', 'email' => 'ravi.nokeys@example.in',
            'password' => 'Str0ng-pass-123', 'password_confirmation' => 'Str0ng-pass-123', 'terms_accepted' => true,
        ])->assertSessionHasNoErrors()->assertRedirect(route('register.verify'));
    }

    public function test_with_turnstile_keys_set_login_needs_the_captcha(): void
    {
        config(['captcha.secret_key' => 'test-secret', 'captcha.site_key' => 'test-site-key']);
        $user = User::factory()->create(['password' => bcrypt('Str0ng-pass-123')]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'Str0ng-pass-123'])
            ->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
    }

    public function test_signed_in_visitors_see_the_dashboard_link_instead_of_the_form(): void
    {
        $user = User::factory()->create();
        $user->ensureCompany();

        foreach (['/', '/start'] as $url) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString(route('dashboard'), $html);
            $this->assertStringNotContainsString('action="' . route('register') . '"', $html);
        }
    }

    public function test_the_ads_page_answers_questions(): void
    {
        $this->get('/start')->assertOk()
            ->assertSee('Before you sign up')
            ->assertSee('Does it file my GST return?')
            ->assertSee('Billing, GST, stock and money, in one app');
        // The home page keeps its own FAQ and does not repeat the short one.
        $this->get('/')->assertOk()->assertDontSee('Before you sign up');
    }

    public function test_the_ad_group_opens_its_own_business_tab(): void
    {
        $this->get('/start?for=wholesale')->assertOk()->assertSee("x-data=\"{ tab: 'wholesale' }\"", false);
        $this->get('/start')->assertOk()->assertSee("x-data=\"{ tab: 'traders' }\"", false);
    }

    public function test_the_ads_page_is_not_in_the_sitemap(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/start<', false);
    }

    public function test_the_home_page_shows_the_product_on_a_computer_and_a_phone(): void
    {
        $html = $this->get('/')->assertOk()
            ->assertSee('One account, on your computer and your phone')
            ->assertSee('On your computer')
            ->assertSee('On your phone')
            // No store listing exists, so the page must not promise one.
            ->assertDontSee('Download on the')
            ->assertDontSee('Get it on Google Play')
            ->getContent();

        // Every screen used on the page exists. The HD copy is the one shown;
        // phones are offered the light copy too, always beside the HD one.
        preg_match_all('~<source media="\(max-width: 640px\)"[^>]*brand/screens/([a-z0-9-]+)\.webp~', $html, $light);
        $this->assertNotEmpty($light[1]);
        foreach (array_unique($light[1]) as $name) {
            $this->assertFileExists(public_path("brand/screens/{$name}.webp"));
        }
        preg_match_all('~<img src="[^"]*brand/screens/([a-z0-9-]+\.webp)~', $html, $m);
        $files = array_unique($m[1]);
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $this->assertFileExists(public_path('brand/screens/' . $file));
            $this->assertStringEndsWith('-2x.webp', $file);
        }
        foreach (['invoices', 'dashboard', 'm-dashboard', 'm-invoice-form', 'gstr1', 'bank', 'stock'] as $name) {
            $this->assertContains($name . '-2x.webp', $files, "No HD copy of {$name} on the home page.");
        }
        $this->assertStringContainsString('width="2560"', $html);
        $this->assertStringContainsString('width="1170"', $html);
    }

    public function test_each_kind_of_business_has_its_photograph(): void
    {
        $response = $this->get('/')->assertOk()
            // Removed at the owner's request on 29 December 2026.
            ->assertDontSee('Photographs are illustrations');

        foreach (['shop', 'wholesale', 'services', 'traders', 'ca'] as $key) {
            $this->assertFileExists(public_path("brand/photos/{$key}-2x.webp"));
            $response->assertSee("brand/photos/{$key}-2x.webp", false)
                ->assertDontSee("brand/photos/{$key}.webp", false);
        }

        // The ads page uses the same panels.
        $this->get('/start?for=ca')->assertOk()->assertSee('brand/photos/ca-2x.webp', false);
    }

    public function test_the_gst_calculator_and_its_slip_read_properly_before_any_script_runs(): void
    {
        foreach (['/', '/gst-calculator'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('x-data="gstCalculator(', false)
                ->assertSee('Rupees Eleven Thousand Eight Hundred Only')
                ->assertDontSee('For working only');
        }
    }
}
