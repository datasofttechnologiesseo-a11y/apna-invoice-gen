<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The /features/{slug} pages, and the www address going to the main one. */
class FeaturePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_feature_page_is_complete_and_unique(): void
    {
        $titles = $descriptions = [];
        $pages = config('feature_pages.pages');
        foreach ($pages as $slug => $page) {
            $html = $this->get('/features/' . $slug)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, '<h1'), $slug);
            $this->assertStringContainsString(e($page['title']), $html, $slug);
            $this->assertStringContainsString('<link rel="canonical" href="' . rtrim(config('app.url'), '/') . '/features/' . $slug . '">', $html);
            $this->assertStringContainsString('"FAQPage"', $html, $slug);
            $this->assertStringContainsString('"BreadcrumbList"', $html, $slug);
            $this->assertStringContainsString(route('register'), $html, $slug);

            // Fits a search result: the brand is on the end of every title.
            $this->assertLessThanOrEqual(60, mb_strlen($page['title'] . ' · Apna Invoice'), $slug);
            $this->assertLessThanOrEqual(155, mb_strlen($page['description']), $slug);
            $titles[] = $page['title'];
            $descriptions[] = $page['description'];

            foreach (array_filter([$page['screen'], $page['phone'] ?? null]) as [$file, $alt]) {
                $this->assertFileExists(public_path('brand/screens/' . $file));
                $this->assertFileExists(public_path('brand/screens/' . str_replace('.webp', '-2x.webp', $file)));
                $this->assertNotSame('', $alt);
            }
            $this->assertStringContainsString("/brand/og/feature-{$slug}.png", $html);
            $this->assertSame([1200, 630], array_slice(getimagesize(public_path("brand/og/feature-{$slug}.png")), 0, 2));

            foreach ($page['related'] as $other) {
                $this->assertArrayHasKey($other, $pages);
                $this->assertNotSame($slug, $other);
            }
        }
        $this->assertSame($titles, array_unique($titles));
        $this->assertSame($descriptions, array_unique($descriptions));

        // House rule: the word "free" is not used, and no long dashes.
        $words = json_encode($pages, JSON_UNESCAPED_UNICODE);
        $this->assertDoesNotMatchRegularExpression('/\bfree\b|—|–/iu', $words);
    }

    public function test_an_unknown_feature_is_not_found(): void
    {
        $this->get('/features/nothing-here')->assertNotFound();
        $this->get('/features/gstr.1')->assertNotFound();
    }

    public function test_the_pages_are_in_the_sitemap_and_linked_from_the_home_and_features_pages(): void
    {
        $sitemap = $this->get('/sitemap.xml')->getContent();
        $home = $this->get('/')->getContent();
        $features = $this->get('/features')->getContent();
        $ads = $this->get('/start')->getContent();
        foreach (array_keys(config('feature_pages.pages')) as $slug) {
            $this->assertStringContainsString('/features/' . $slug . '<', $sitemap);
            $this->assertStringContainsString(route('pages.feature', $slug), $home);
            $this->assertStringContainsString(route('pages.feature', $slug), $features);
            $this->assertStringNotContainsString('/features/' . $slug, $ads);
        }
    }

    public function test_the_brand_is_not_doubled_in_a_title(): void
    {
        foreach (['GST for shops | Apna Invoice' => 'GST for shops | Apna Invoice', 'GST for shops' => 'GST for shops · Apna Invoice'] as $meta => $shown) {
            $post = Post::create(['title' => 'GST for shops', 'slug' => 'p' . crc32($meta), 'meta_title' => $meta, 'excerpt' => 'x',
                'body' => '<p>Text</p>', 'status' => 'published', 'published_at' => now()->subDay(), 'user_id' => User::factory()->create()->id]);
            $this->get('/blog/' . $post->slug)->assertOk()
                ->assertSee('<title>' . $shown . '</title>', false)
                ->assertSee('Do this in Apna Invoice');
        }
    }

    public function test_www_goes_to_the_main_address_for_visitors_only(): void
    {
        config(['app.url' => 'https://apnainvoice.com']);

        $this->get('https://www.apnainvoice.com/features/gstr-1?gclid=abc')
            ->assertStatus(301)->assertHeader('Location', 'https://apnainvoice.com/features/gstr-1?gclid=abc');
        $this->get('https://www.apnainvoice.com/')->assertStatus(301);

        // Every form is sent to the main address, so a form opened on www was
        // always refused with "Session expired".
        foreach (['register', 'login', 'forgot-password', 'register?ref=AI-ABCD'] as $page) {
            $this->get('https://www.apnainvoice.com/' . $page)->assertStatus(301)->assertHeader('Location', 'https://apnainvoice.com/' . $page);
        }

        // The main address and signed links stay put.
        $this->get('https://apnainvoice.com/features')->assertOk();
        $this->get('https://apnainvoice.com/register')->assertOk();
        $this->get('https://www.apnainvoice.com/pricing?signature=abc')->assertOk();

        // Someone signed in on www keeps their session.
        $user = User::factory()->create();
        $user->ensureCompany();
        $this->actingAs($user)->get('https://www.apnainvoice.com/pricing')->assertOk();
    }
}
