<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Apna Invoice can be installed from the browser, and every page says so. */
class InstallAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_app_is_on_public_pages_and_in_the_signed_in_menu(): void
    {
        foreach (['/', '/pricing', '/blog', '/install'] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('Install app')->content();
            $this->assertSame(1, substr_count($html, "addEventListener('beforeinstallprompt'"), $url);
        }
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();
        $html = $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->assertSee('data-install', false)->content();
        $this->assertSame(1, substr_count($html, "addEventListener('beforeinstallprompt'"));
    }

    public function test_the_install_page_has_steps_for_each_device_and_is_listed(): void
    {
        $this->get('/install')->assertOk()->assertSee('Android phone or tablet')->assertSee('iPhone or iPad')->assertSee('Add to Dock')
            ->assertSee('brand/og/install.png', false)->assertSee('FAQPage', false);
        $this->get('/sitemap.xml')->assertSee('/install</loc>', false);
    }

    public function test_the_pictures_shown_while_installing_exist_in_the_size_given(): void
    {
        $shots = json_decode(file_get_contents(public_path('manifest.json')), true)['screenshots'];
        $this->assertEqualsCanonicalizing(['wide', 'narrow'], array_values(array_unique(array_column($shots, 'form_factor'))));
        foreach ($shots as $shot) {
            [$w, $h] = getimagesize(public_path(ltrim($shot['src'], '/')));
            $this->assertSame($shot['sizes'], "{$w}x{$h}", $shot['src']);
        }
    }
}
