<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Product;
use App\Models\State;
use App\Models\User;
use App\Models\Vendor;
use App\Support\AppDestinations;
use App\Support\SiteSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The search over the website, and the wider one inside the software. */
class SearchEverythingTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): array
    {
        $state = State::firstOrCreate(['gst_code' => '27'], State::factory()->raw(['gst_code' => '27']));
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create(['state_id' => $state->id, 'onboarded_at' => now()]);
        $user->switchCompany($company);
        Product::create(['user_id' => $user->id, 'company_id' => $company->id, 'name' => 'Copper wire 2.5 mm', 'hsn_sac' => '8544', 'kind' => 'goods', 'unit' => 'MTR', 'rate' => 40, 'gst_rate' => 18, 'is_active' => true]);
        Vendor::create(['user_id' => $user->id, 'company_id' => $company->id, 'name' => 'Copper House', 'state_id' => $state->id]);

        \App\Models\Customer::factory()->recycle($user)->recycle($company)->create(['name' => 'Mehta Stores', 'email' => null, 'state_id' => $state->id]);

        return [$user, $company];
    }

    public function test_the_software_search_also_finds_items_and_vendors(): void
    {
        [$user] = $this->owner();

        $groups = collect($this->actingAs($user)->getJson(route('search.suggest', ['q' => 'copper', 'scope' => 'all']))->assertOk()->json('groups'))->keyBy('label');
        $this->assertSame('Copper wire 2.5 mm', $groups['Items']['items'][0]['title']);
        $this->assertSame('Copper House', $groups['Vendors']['items'][0]['title']);
        foreach ($groups->flatMap(fn ($g) => $g['items']) as $item) {
            $this->actingAs($user)->get($item['url'])->assertOk();
        }
    }

    public function test_an_installed_phone_app_still_gets_only_invoices_and_customers(): void
    {
        [$user] = $this->owner();
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $this->assertSame([], $this->getJson('/api/search/suggest?q=copper&scope=invoices')->assertOk()->json('groups'));
        $this->assertSame(['item', 'vendor'], collect($this->getJson('/api/search/suggest?q=copper&scope=all')->assertOk()->json('groups'))->flatMap(fn ($g) => array_column($g['items'], 'type'))->all());
    }

    public function test_billing_staff_do_not_find_vendors_or_purchases(): void
    {
        [$owner, $company] = $this->owner();
        $staff = User::factory()->create();
        CompanyMember::create(['company_id' => $company->id, 'user_id' => $staff->id, 'email' => $staff->email, 'role' => 'staff', 'invited_by' => $owner->id, 'accepted_at' => now(), 'token' => 'x']);
        $staff->forceFill(['active_company_id' => $company->id])->save();

        $labels = collect($this->actingAs($staff)->getJson(route('search.suggest', ['q' => 'copper', 'scope' => 'all']))->assertOk()->json('groups'))->pluck('label')->all();
        $this->assertSame(['Items'], $labels);
    }

    public function test_every_place_the_software_search_offers_opens(): void
    {
        [$user] = $this->owner();
        $this->actingAs($user);

        foreach (AppDestinations::forCurrentUser() as $place) {
            [$url, $part] = array_pad(explode('#', $place['url'], 2), 2, null);
            $page = $this->followingRedirects()->get($url);
            $this->assertSame(200, $page->status(), $place['label'] . ' ' . $page->headers->get('Location'));
            if ($part) {
                $this->assertMatchesRegularExpression('/id="' . preg_quote($part, '/') . '"/', $page->getContent(), $place['label']);
            }
        }
    }

    public function test_every_website_search_result_opens(): void
    {
        $entries = $this->getJson('/search/site.json')->assertOk()->json();
        $this->assertGreaterThan(60, count($entries));

        $faq = $this->get('/faq')->getContent();
        foreach (collect($entries)->pluck('url')->unique() as $url) {
            if (str_starts_with($url, '/faq#')) {
                $this->assertStringContainsString('id="' . substr($url, 5) . '"', $faq);
            } else {
                $this->get($url)->assertOk();
            }
        }
        $ids = collect($entries)->where('group', 'Questions')->map(fn ($e) => SiteSearch::faqId($e['label']));
        $this->assertSame($ids->count(), $ids->unique()->count());
    }

    public function test_the_website_search_is_on_every_page_and_kept_out_of_google(): void
    {
        foreach (['/', '/pricing', '/blog', '/faq'] as $url) {
            $this->get($url)->assertOk()->assertSee('aria-label="Search Apna Invoice"', false);
        }
        $this->get('/search?q=eway')->assertOk()->assertSee('noindex', false)->assertSee('value="eway"', false);
        $this->get('/search?q=' . urlencode('"><script>alert(1)</script>'))->assertOk()->assertDontSee('<script>alert(1)', false);
        $this->get('/search?q[]=x')->assertOk();
    }

    public function test_the_gst_calculator_is_first_on_the_home_page_and_one_entity_everywhere(): void
    {
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertLessThan(strpos($home, '<h1'), strpos($home, 'id="gst-calculator-tool"'));
        $this->assertSame(1, substr_count($home, 'id="gst-calculator-tool"'));

        $node = function (string $html): array {
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
            $found = collect($m[1])->map(fn ($j) => json_decode($j, true, 512, JSON_THROW_ON_ERROR))->where('@type', 'WebApplication');
            $this->assertCount(1, $found);

            return $found->first();
        };
        $here = $node($home);
        $this->assertSame('Free GST Calculator by Apna Invoice', $here['name']);
        $this->assertStringEndsWith('/gst-calculator#app', $here['@id']);
        $this->assertSame($here, $node($this->get('/gst-calculator')->getContent()));
        foreach (['"WebPage"', '"ItemList"', '"SearchAction"', '"SoftwareApplication"', '"Organization"'] as $type) {
            $this->assertStringContainsString($type, $home);
        }
    }
}
