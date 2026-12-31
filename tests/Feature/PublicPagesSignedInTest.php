<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The public pages change for someone who is signed in. They must open for them too. */
class PublicPagesSignedInTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_public_page_opens_signed_in_and_signed_out(): void
    {
        $pages = ['/', '/start', '/pricing', '/features', '/faq', '/how-to-use', '/about', '/contact', '/blog', '/security', '/gst-calculator'];
        foreach (array_keys(config('feature_pages.pages')) as $slug) {
            $pages[] = "/features/{$slug}";
        }

        foreach ($pages as $page) {
            $this->get($page)->assertOk();
        }

        $user = User::factory()->create();
        $user->ensureCompany();
        foreach ($pages as $page) {
            $this->actingAs($user)->get($page)->assertOk();
        }
    }

    public function test_the_home_page_offers_shortcuts_beside_the_points_when_signed_in(): void
    {
        $user = User::factory()->create();
        $user->ensureCompany();

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('You are signed in')
            ->assertSee(route('invoices.create'), false)
            ->assertSee(route('quotations.create'), false)
            ->assertSee(route('customers.index'), false)
            ->assertSee(route('finance.returns'), false)
            ->assertSee(route('reports.index'), false)
            ->assertDontSee('Create your account');
    }

    public function test_questions_are_split_in_two_even_columns_with_none_lost(): void
    {
        $items = array_map(fn ($i) => ["Question {$i}?", "Answer {$i}."], range(1, 7));
        $html = (string) $this->blade('<x-faq-columns :items="$items" />', ['items' => $items]);

        $this->assertSame(7, substr_count($html, '<details'));
        $this->assertSame(1, preg_match_all('/<details[^>]*\sopen\s*>/', $html));
        foreach (range(1, 7) as $i) {
            $this->assertStringContainsString("Question {$i}?", $html);
        }
    }

    /** form.submit() skips the double-press guard: the second press answered "Session expired" right after registering. */
    public function test_the_code_screen_sends_itself_through_the_double_press_guard(): void
    {
        $js = file_get_contents(resource_path('views/auth/verify-otp.blade.php'));
        $this->assertStringContainsString('form.requestSubmit()', $js);
        $this->assertStringNotContainsString('form.submit()', $js);
    }
}
