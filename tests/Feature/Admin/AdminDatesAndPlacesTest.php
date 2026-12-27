<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\State;
use App\Models\User;
use App\Models\UserConsent;
use App\Support\AdminList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDatesAndPlacesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27 18:00:00');
        $state = State::factory()->create(['name' => 'Maharashtra', 'gst_code' => '27']);
        $this->user = User::factory()->create(['name' => 'Ravi Kumar', 'email' => 'ravi@example.in']);
        $this->user->forceFill(['created_at' => '2026-12-20 09:05:00'])->save();
        $company = Company::factory()->recycle($this->user)->create(['name' => 'Ravi Traders', 'city' => 'Pune', 'state_id' => $state->id, 'postal_code' => '411001']);
        $customer = Customer::factory()->recycle($this->user)->recycle($company)->create();
        foreach ([['2026-12-20 11:15:00', '2026-12-20 11:20:00'], ['2026-12-26 16:45:00', null]] as [$made, $issued]) {
            Invoice::factory()->recycle($this->user)->recycle($company)->recycle($customer)->create()
                ->forceFill(['created_at' => $made, 'finalized_at' => $issued])->saveQuietly();
        }
        UserConsent::create(['user_id' => $this->user->id, 'consent_type' => 'terms', 'policy_version' => '1', 'given' => true, 'context' => 'signup',
            'ip_address' => '203.0.113.9', 'user_agent' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/130 Mobile Safari/537.36']);

        User::factory()->create(['name' => 'Asha New', 'email' => 'asha@example.in']);
        $this->actingAs(User::factory()->create(['name' => 'Boss', 'is_super_admin' => true])->forceFill(['created_at' => '2026-01-01']));
    }

    public function test_lists_show_when_and_where(): void
    {
        $this->get(route('admin.users'))->assertOk()
            ->assertSeeInOrder(['20 Dec 2026', '09:05 AM'])->assertSee('Pune, Maharashtra')
            ->assertSee('11:15 AM')->assertSee('04:45 PM')->assertSee('Not filled yet');
        $this->get(route('admin.invoices'))->assertOk()->assertSee('11:15 AM')->assertSee('11:20 AM')->assertSee('Pune, Maharashtra');
        $this->get(route('admin.companies'))->assertOk()->assertSee('04:45 PM');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('09:05 AM')->assertSee('04:45 PM')->assertSee('Pune, Maharashtra');
    }

    public function test_a_users_page_tells_the_whole_story(): void
    {
        $this->get(route('admin.users.show', $this->user))->assertOk()
            ->assertSee('20 Dec 2026, 09:05 AM')->assertSee('20 Dec 2026, 11:15 AM')->assertSee('20 Dec 2026, 11:20 AM')->assertSee('26 Dec 2026, 04:45 PM')
            ->assertSee('2 hours 10 minutes after registering')->assertSee('PIN 411001')
            ->assertSee('Website, Chrome on Android')->assertSee('203.0.113.9');
        $this->get(route('admin.users.show', User::firstWhere('email', 'asha@example.in')))->assertOk()->assertSee('Not yet');
    }

    public function test_filters_narrow_the_list_and_the_download_alike(): void
    {
        $state = State::firstWhere('name', 'Maharashtra')->id;
        foreach ([['state' => $state], ['activity' => 'billed'], ['search' => 'pune']] as $filter) {
            $this->get(route('admin.users', $filter))->assertSee('ravi@example.in')->assertDontSee('asha@example.in');
            $csv = $this->get(route('admin.users.export', ['format' => 'csv', 'scope' => 'all'] + $filter))->streamedContent();
            $this->assertStringContainsString('20-12-2026 09:05 AM', $csv);
            $this->assertStringContainsString('26-12-2026 04:45 PM', $csv);
            $this->assertStringNotContainsString('asha@example.in', $csv);
        }
        foreach ([['activity' => 'none'], ['period' => 'today']] as $filter) {
            $this->get(route('admin.users', $filter))->assertSee('asha@example.in')->assertDontSee('ravi@example.in');
        }
        $this->get(route('admin.users', ['sort' => 'recent-invoice']))->assertOk()->assertSeeInOrder(['ravi@example.in', 'asha@example.in']);
        $this->get(route('admin.users', ['sort' => 'most-invoices']))->assertOk();
        $this->get(route('admin.invoices', ['search' => 'ravi@example.in', 'period' => '7d', 'state' => $state]))->assertSee('04:45 PM')->assertDontSee('11:15 AM');
        $this->get(route('admin.companies', ['state' => $state, 'period' => 'last-month']))->assertOk();
        $this->get(route('admin.users.export', ['scope' => 'all']))->assertOk()->streamedContent();
    }

    public function test_devices_are_named_plainly(): void
    {
        $this->assertSame('Phone app', AdminList::device('signup_app', 'okhttp/4'));
        $this->assertSame('Website, Edge on Windows', AdminList::device('signup', 'Mozilla/5.0 (Windows NT 10.0) Chrome/130 Safari/537.36 Edg/130'));
        $this->assertSame('Website, Safari on iPhone', AdminList::device('signup', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18) Version/18 Safari/604'));
        $this->assertSame('Website', AdminList::device('signup', null));
    }
}
