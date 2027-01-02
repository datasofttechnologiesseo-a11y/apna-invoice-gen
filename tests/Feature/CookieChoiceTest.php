<?php

namespace Tests\Feature;

use App\Support\PolicyVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What the cookie message says is what the page does. */
class CookieChoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_message_names_analytics_and_ads_and_neither_is_on_before_a_yes(): void
    {
        config(['services.google_tags' => ['enabled' => true, 'ga4' => 'G-TEST', 'ads' => 'AW-TEST']]);

        $this->get('/')->assertOk()
            ->assertSee('If you agree, we also use them for analytics and ads.')
            ->assertSee("analytics_storage: p && p.analytics ? 'granted' : 'denied'", false)
            ->assertSee("var ads = p && p.marketing ? 'granted' : 'denied'", false)
            ->assertSee("localStorage.getItem('cookiePrefsVersion') === '" . PolicyVersion::COOKIES . "'", false)
            ->assertSee("var VERSION = '" . PolicyVersion::COOKIES . "'", false);
    }
}
