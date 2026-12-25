<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What the site and the app may say about price. The first invoices come with
 * the account, then there is a monthly plan. Nothing calls the product free or
 * beta, promises unlimited invoices or states a price of zero, and no other
 * billing product is named.
 */
class NoFreeWordingTest extends TestCase
{
    use RefreshDatabase;

    /** The word on its own, not inside "freelancers" or an address. */
    private const WORD = '/(?<![A-Za-z\/_.#-])free(?![A-Za-z_-])/i';

    private const PROMISES = '/\bbeta\b|\bunlimited\b|no limit on (?:invoices|bills)|\bpaid plans?\b|premium plan/i';

    private const OTHERS = '/\b(?:vyapar|zoho|tally(?:prime)?|mybillbook|khatabook|quickbooks|refrens|cleartax|gimbooks|okcredit|busy (?:win|software|accounting)|marg erp)\b/i';

    private const FILES = ['resources/views', 'config', 'lang', 'app/Mail', 'app/Support', 'public/manifest.json', 'public/offline.html'];

    public static function publicPages(): array
    {
        return array_map(fn ($p) => [$p], [
            '/', '/pricing', '/features', '/how-to-use', '/faq', '/about', '/contact', '/press',
            '/start', '/start?for=shop', '/start?for=ca', '/gst-calculator', '/gst-calculator/embed',
            '/gst-invoice-format', '/billing-software', '/cash-memo-format', '/gst-credit-note-format',
            '/gst-changes', '/delivery-challan-format', '/proforma-invoice-format', '/bill-of-supply-format', '/quotation-format',
            '/blog', '/login', '/register', '/terms', '/privacy', '/refund', '/cookies', '/security', '/features/accounting-export',
        ]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('publicPages')]
    public function test_a_public_page_does_not_call_the_product_free(string $path): void
    {
        $html = $this->get($path)->assertOk()->getContent();
        $html = preg_replace('/<!--.*?-->/s', ' ', $html);

        preg_match_all(self::WORD, $html, $m, PREG_OFFSET_CAPTURE);
        $found = array_map(fn ($hit) => trim(preg_replace('/\s+/', ' ', substr($html, max(0, $hit[1] - 50), 110))), $m[0]);

        $this->assertSame([], $found, "{$path} still says free");
        $this->assertDoesNotMatchRegularExpression(self::PROMISES, strip_tags($html), $path);
        $this->assertDoesNotMatchRegularExpression(self::OTHERS, $html, $path);
        $this->assertStringNotContainsString('"price":"0"', str_replace(' ', '', $html), "{$path} states a price of zero");
        $this->assertStringNotContainsString('isAccessibleForFree', $html);
        $this->assertDoesNotMatchRegularExpression('/₹\s?0(?![\d.,])/u', strip_tags(preg_replace('/<script\b.*?<\/script>/s', ' ', $html)), "{$path} shows a price of zero");
    }

    public function test_the_home_page_leads_with_gst_billing_software_and_no_card(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('GST billing software for Indian businesses')
            ->assertSee('No card required', false);

        $this->get('/pricing')->assertOk()
            ->assertSee('No card required')
            ->assertSee('First 5 invoices and 5 quotations included')
            ->assertSee('₹199')
            ->assertSee('"price":"199.00"', false)
            ->assertDontSee('₹0');
    }

    /** Pages only some visitors reach are covered by reading the files themselves. */
    public function test_no_view_or_setting_says_beta_unlimited_or_names_another_product(): void
    {
        foreach (self::FILES as $path) {
            $files = is_dir(base_path($path)) ? \Illuminate\Support\Facades\File::allFiles(base_path($path)) : [new \SplFileInfo(base_path($path))];
            foreach ($files as $file) {
                $text = file_get_contents($file->getPathname());
                $this->assertDoesNotMatchRegularExpression(self::PROMISES, $text, $file->getPathname());
                $this->assertDoesNotMatchRegularExpression(self::OTHERS, str_replace('finance.export.tally', '', $text), $file->getPathname());
            }
        }
    }

    public function test_the_signed_in_app_does_not_say_free(): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();

        foreach (['dashboard', 'referrals.index', 'settings.index', 'help', 'finance.returns', 'finance.index', 'plan.index'] as $route) {
            $html = $this->actingAs($user)->get(route($route))->assertOk()->getContent();
            $html = preg_replace('/<!--.*?-->/s', ' ', $html);
            $this->assertSame(0, preg_match(self::WORD, $html), "{$route} still says free");
        }
    }

    public function test_the_old_page_addresses_still_work(): void
    {
        $this->get('/free-billing-software')->assertRedirect('/billing-software')->assertStatus(301);
        $this->get('/features/tally-export')->assertRedirect('/features/accounting-export')->assertStatus(301);
        $this->get('/free-gst-invoice-format')->assertRedirect('/gst-invoice-format')->assertStatus(301);

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/billing-software', $sitemap);
        $this->assertStringNotContainsString('/free-', $sitemap);
    }

    public function test_search_and_app_listing_text_do_not_say_free(): void
    {
        foreach ([config('seo.title_suffix'), config('seo.description'), config('seo.keywords'), file_get_contents(public_path('manifest.json'))] as $text) {
            $this->assertSame(0, preg_match(self::WORD, (string) $text), $text);
        }
        foreach (config('faqs.groups', config('faqs')) as $group) {
            $this->assertSame(0, preg_match(self::WORD, json_encode($group)), 'FAQ');
        }
    }
}
