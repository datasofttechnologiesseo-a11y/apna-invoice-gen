<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\StateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Faults found while using the site as a new customer, December 2026. */
class CrosscheckDec2026Test extends TestCase
{
    use RefreshDatabase;

    public function test_the_stand_in_business_name_is_not_offered_as_the_letterhead(): void
    {
        $this->seed(StateSeeder::class);
        $user = User::factory()->create(['name' => 'Meena Test']);
        $company = $user->ensureCompany();
        $this->assertSame("Meena Test's Company", $company->name);

        $this->actingAs($user)->get(route('onboarding.business'))->assertOk()
            ->assertDontSee("Meena Test's Company")->assertDontSee('Meena Test&#039;s Company', false);

        // A name the person typed is kept.
        Company::whereKey($company->id)->update(['name' => 'Meena Traders']);
        $this->actingAs($user->fresh())->get(route('onboarding.business'))->assertSee('value="Meena Traders"', false);
    }

    public function test_the_review_invite_waits_for_the_welcome_tour(): void
    {
        $user = User::factory()->create(['guide_completed_at' => null]);
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('x-on:tour-done.window', false);

        $seen = User::factory()->create(['guide_completed_at' => now()]);
        $this->actingAs($seen)->get(route('dashboard'))->assertSee('review-invite-title', false)->assertDontSee('x-on:tour-done.window', false);
    }

    /** The unsaved-invoice notice is hidden with the attribute; a layout class once overrode it. */
    public function test_the_hidden_attribute_wins_over_layout_classes(): void
    {
        $this->assertMatchesRegularExpression('/\[hidden\]\s*\{\s*display:\s*none\s*!important/', file_get_contents(resource_path('css/app.css')));
    }

    public function test_the_price_is_shown_with_gst_included(): void
    {
        foreach (['/', '/pricing', '/faq', '/terms', '/refund', '/press', '/billing-software'] as $url) {
            $this->assertMatchesRegularExpression('/GST included|including GST|includes GST/', $this->get($url)->assertOk()->getContent(), $url);
        }
        $this->get('/how-to-use')->assertDontSee('no limit on invoices')->assertDontSee("no\n        limit on invoices", false);
    }

    public function test_public_pages_have_one_main_area_that_holds_the_title(): void
    {
        foreach (['/pricing', '/about', '/features/gstr-1', '/gst-calculator', '/privacy'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, '<main'), $url);
            $this->assertGreaterThan(strpos($html, '<main'), strpos($html, '<h1'), $url);
        }
    }
}
