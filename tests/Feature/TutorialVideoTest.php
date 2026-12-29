<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The YouTube tutorial on "How to use", and the button under the calculator. */
class TutorialVideoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_guide_shows_the_video_and_describes_it_to_search_engines(): void
    {
        $page = $this->get('/how-to-use')->assertOk()
            ->assertSee('youtube-nocookie.com/embed/vrNHPVDc0B4', false)
            ->assertSee('Open on YouTube')
            ->assertSee('"@type":"VideoObject"', false)
            ->assertSee('PT10M54S', false)
            ->assertSee('Your first GST invoice in six steps');

        // The browser may load the player, and nothing else from YouTube.
        $csp = $page->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression('/frame-src [^;]*https:\/\/www\.youtube-nocookie\.com/', $csp);
        $this->assertStringNotContainsString('youtube.com', $csp);
        $this->assertSame(1, substr_count($page->getContent(), '<h1'));
        // Until play is tapped the frame sits in a template and loads nothing.
        $this->assertMatchesRegularExpression('/<template x-if="on">\s*<iframe/', $page->getContent());
    }

    public function test_the_calculator_leads_to_a_first_invoice(): void
    {
        foreach (['/', '/gst-calculator'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('Free GST Calculator')
                ->assertSee('Enter GST rate')->assertDontSee('Any other rate')
                ->assertSee('Make your first GST invoice free')
                ->assertSee('First 5 invoices and 5 quotations included')
                ->assertDontSee('Start now');
        }
        $user = User::factory()->create();
        $user->ensureCompany();
        $this->actingAs($user)->get('/gst-calculator')->assertSee('Make a new GST invoice')->assertSee(route('invoices.create'), false)
            ->assertDontSee('Make your first GST invoice free');
    }

    public function test_the_header_offers_sign_up_for_free(): void
    {
        $text = html_entity_decode(strip_tags($this->get('/pricing')->getContent()));
        $this->assertMatchesRegularExpression('/Sign up\x{00A0}for free/u', $text);
    }
}
