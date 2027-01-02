<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Install Apna Invoice" on phones: the bar is on the home page only, and
 * nowhere on other pages or inside the app. The site must stay
 * installable: a manifest that names the app and its icons.
 */
class InstallAppPromptTest extends TestCase
{
    use RefreshDatabase;

    private const BAR = 'aria-label="Install Apna Invoice"';

    public function test_the_home_page_offers_install_and_the_sign_in_forms_stay_clear(): void
    {
        $this->get('/')->assertOk()->assertSee(self::BAR, false)->assertSee('beforeinstallprompt', false);
        $this->get(route('login'))->assertOk()->assertDontSee(self::BAR, false);
        $this->get(route('register'))->assertOk()->assertDontSee(self::BAR, false);
    }

    public function test_other_public_pages_have_no_bar(): void
    {
        $this->get(route('pages.contact'))->assertOk()->assertDontSee(self::BAR, false);
    }

    public function test_inside_the_app_there_is_no_bar(): void
    {
        $user = User::factory()->create();
        $user->ensureCompany();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(self::BAR, false);
        $this->actingAs($user)->get(route('invoices.create'))->assertOk()->assertDontSee(self::BAR, false);
    }

    public function test_the_site_stays_installable(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('standalone', $manifest['display']);
        $this->assertNotEmpty($manifest['short_name']);
        $sizes = array_column($manifest['icons'], 'sizes');
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertFileExists(public_path('service-worker.js'));
        $this->get('/')->assertSee('<link rel="manifest" href="/manifest.json">', false);
    }
}
