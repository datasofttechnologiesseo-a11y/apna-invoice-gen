<?php

namespace Tests\Feature\Admin;

use App\Mail\BroadcastMail;
use App\Models\Broadcast;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use App\Models\UserConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Messages to all users or to chosen ones, by email or WhatsApp. */
class MessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->create(['is_super_admin' => true, 'name' => 'Owner']);
        $this->actingAs($this->admin);
    }

    private function user(string $name, bool $agreed = false, array $more = []): User
    {
        $u = User::factory()->create($more + ['name' => $name, 'phone' => '+919876543210']);
        Company::factory()->recycle($u)->create(['name' => "{$name} Traders"]);
        UserConsent::record($u->id, 'marketing', $agreed, 'signup');
        UserConsent::record($u->id, 'marketing_whatsapp', $agreed, 'signup');

        return $u;
    }

    private function draft(array $more = []): Broadcast
    {
        $this->post(route('admin.messages.store'), $more + ['channel' => 'email', 'kind' => 'account', 'who' => 'all', 'subject' => 'News for {business}', 'body' => "Hello {name},\n\nSecond <b>part</b>."])
            ->assertSessionHasNoErrors()->assertRedirect();

        return Broadcast::latest('id')->first();
    }

    public function test_an_offer_reaches_only_those_who_agreed_and_an_account_message_everyone(): void
    {
        $yes = $this->user('Asha', true);
        $this->user('Bala');
        $back = $this->user('Charu', true);
        UserConsent::record($back->id, 'marketing', false, 'privacy_center');
        $this->user('Dev', true, ['email_verified_at' => null]);

        $this->assertSame([$yes->id], $this->draft(['kind' => 'offer'])->recipients()->pluck('user_id')->all());
        // Asha, Bala, Charu and the admin.
        $this->assertSame(4, $this->draft()->recipients()->count());
        $this->postJson(route('admin.messages.count'), ['channel' => 'email', 'kind' => 'offer', 'who' => 'all'])
            ->assertExactJson(['chosen' => 5, 'reached' => 1, 'no_contact' => 1, 'not_agreed' => 3]);
    }

    public function test_chosen_users_and_groups(): void
    {
        $a = $this->user('Asha');
        $b = $this->user('Bala');
        $b->forceFill(['plan_ends_on' => now()->addDays(3)])->save();
        $staff = User::factory()->create(['name' => 'Staff']);
        CompanyMember::create(['company_id' => $a->companies->first()->id, 'user_id' => $staff->id, 'email' => $staff->email, 'role' => 'staff', 'token' => CompanyMember::newToken(), 'invited_by' => $a->id, 'accepted_at' => now()]);

        $this->assertSame([$a->id], $this->draft(['who' => 'users', 'users' => [$a->id, 99999]])->recipients()->pluck('user_id')->all());
        $this->assertSame([$b->id], $this->draft(['who' => 'group', 'group' => 'ending'])->recipients()->pluck('user_id')->all());
        $this->assertNotContains($staff->id, $this->draft()->recipients()->pluck('user_id')->all());
        foreach (array_keys(\App\Support\MessageAudience::GROUPS) as $group) {
            $this->draft(['who' => 'group', 'group' => $group]);
        }
        $this->post(route('admin.messages.store'), ['channel' => 'email', 'kind' => 'account', 'who' => 'users', 'subject' => 'x', 'body' => 'x'])->assertSessionHasErrors('users');
        // Saved empty: the page still gets text to count, not null.
        $this->from(route('admin.messages.create'))->followingRedirects()->post(route('admin.messages.store'), ['channel' => 'email', 'kind' => 'account', 'who' => 'all', 'subject' => 'x', 'body' => ''])->assertOk()->assertDontSee('\u0022body\u0022:null', false);
        $this->getJson(route('admin.messages.people', ['search' => 'Bala Traders']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $b->id);
        foreach (['index', 'create'] as $page) {
            $this->get(route("admin.messages.{$page}"))->assertOk();
        }
        $this->get(route('admin.messages.create', ['user' => $a->id]))->assertOk()->assertSee('Asha');
    }

    public function test_emails_go_out_once_each_in_small_lots_and_stay_under_the_daily_number(): void
    {
        config(['broadcasts.per_minute' => 2, 'broadcasts.per_day' => 3]);
        foreach (['Asha', 'Bala', 'Charu', 'Dev'] as $name) {
            $this->user($name);
        }
        $m = $this->draft(['button_label' => 'Open', 'button_url' => 'https://apnainvoice.com/pricing']);
        $this->artisan('messages:send');
        Mail::assertNothingSent();

        $this->get(route('admin.messages.show', $m))->assertOk()->assertSee('Send to 5 people');
        $this->post(route('admin.messages.test', $m))->assertSessionHas('status');
        Mail::assertSent(BroadcastMail::class, 1);
        $this->post(route('admin.messages.send', $m));
        $this->post(route('admin.messages.send', $m));

        $this->artisan('messages:send');
        Mail::assertSent(BroadcastMail::class, 3);
        $this->artisan('messages:send');
        $this->artisan('messages:send');
        Mail::assertSent(BroadcastMail::class, 4); // a test and three of the day
        $this->get(route('admin.messages.show', $m))->assertSee('The rest go out tomorrow');
        $this->travel(1)->days();
        $this->artisan('messages:send');
        $this->artisan('messages:send');
        Mail::assertSent(BroadcastMail::class, 6);
        $this->assertSame('done', $m->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.message.sent']);

        $mail = Mail::sent(BroadcastMail::class, fn ($x) => $x->user->name === 'Asha')->first();
        $mail->assertHasSubject('News for Asha Traders');
        $mail->assertSeeInHtml('Hello Asha,')->assertSeeInHtml('Second <b>part</b>.')->assertSeeInHtml('https://apnainvoice.com/pricing')->assertDontSeeInHtml('Unsubscribe');
        $this->put(route('admin.messages.update', $m), ['channel' => 'email'])->assertRedirect(route('admin.messages.show', $m));
        $this->delete(route('admin.messages.destroy', $m));
        $this->assertModelExists($m);
        $this->get(route('admin.messages.index'))->assertOk()->assertSee('5 of 5 sent');
    }

    public function test_a_mail_server_problem_pauses_and_the_failed_ones_can_be_tried_again(): void
    {
        foreach (range(1, 7) as $n) {
            $this->user("User{$n}");
        }
        $m = $this->draft();
        $this->post(route('admin.messages.send', $m));
        $fake = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        $this->artisan('messages:send');
        $this->assertSame('paused', $m->refresh()->status);
        $this->assertSame(5, $m->totals()['failed']);
        $this->assertSame(3, $m->totals()['waiting']);
        Mail::swap($fake);
        $this->get(route('admin.messages.show', $m))->assertOk()->assertSee('Go on sending');
        $this->post(route('admin.messages.resume', $m));
        $this->artisan('messages:send');
        $this->assertSame(8, $m->refresh()->totals()['sent']);
        $this->assertSame('done', $m->status);
    }

    public function test_unsubscribing_works_without_logging_in_and_counts_at_once(): void
    {
        $u = $this->user('Asha', true);
        $m = $this->draft(['kind' => 'offer', 'who' => 'users', 'users' => [$u->id]]);
        $mail = new BroadcastMail($m, $u);
        $mail->assertSeeInHtml('Unsubscribe');
        $url = BroadcastMail::unsubscribeUrl($u);
        $this->assertSame("<{$url}>", $mail->headers()->text['List-Unsubscribe']);
        $this->post(route('admin.messages.send', $m)); // started, then they unsubscribe
        auth()->logout();

        $this->get($url)->assertOk()->assertSee('Stop news and offers?')->assertDontSee($u->email);
        $this->assertTrue($u->agreedTo('email'));
        $this->get($url . 'x')->assertForbidden();
        $this->post($url)->assertOk()->assertSee('You are unsubscribed');
        $this->assertFalse($u->agreedTo('email'));

        $this->artisan('messages:send');
        Mail::assertNothingSent();
        $this->assertSame(1, $m->totals()['skipped']);
        $this->assertSame('done', $m->refresh()->status);
    }

    public function test_whatsapp_is_sent_by_hand_and_stop_is_kept(): void
    {
        $a = $this->user('Asha', true);
        $b = $this->user('Bala', true);
        $this->user('Charu');
        $this->user('Dev', true, ['phone' => null]);
        $m = $this->draft(['channel' => 'whatsapp', 'kind' => 'offer', 'subject' => null, 'body' => 'Hello {name}']);
        $this->assertSame([$a->id, $b->id], $m->recipients()->pluck('user_id')->all());
        $this->assertStringStartsWith('https://wa.me/919876543210?text=Hello%20Asha', $m->whatsAppLink($a));
        $this->get(route('admin.messages.show', $m))->assertOk()->assertDontSee('wa.me');

        $this->post(route('admin.messages.send', $m));
        $this->artisan('messages:send');
        Mail::assertNothingSent();
        $this->get(route('admin.messages.show', $m))->assertOk()->assertSee('wa.me/919876543210', false);
        [$first, $second] = $m->recipients()->orderBy('id')->get()->all();
        $this->postJson(route('admin.messages.mark', [$m, $first]), ['as' => 'sent'])->assertOk();
        $this->assertSame('sending', $m->refresh()->status);
        $this->postJson(route('admin.messages.mark', [$m, $second]), ['as' => 'stop'])->assertOk();
        $this->assertSame('done', $m->refresh()->status);
        $this->assertFalse($b->agreedTo('whatsapp'));
        $this->assertTrue($b->agreedTo('email'));
        $this->postJson(route('admin.messages.mark', [$m, $first]), ['as' => 'waiting'])->assertOk();
        $this->assertSame('sending', $m->refresh()->status);
    }

    public function test_an_old_draft_goes_to_the_list_of_today_and_never_starts_twice(): void
    {
        $a = $this->user('Asha', true);
        $m = $this->draft(['kind' => 'offer']);
        $b = $this->user('Bala', true);
        $this->post(route('admin.messages.send', $m), ['people' => 1])->assertSessionHas('error');
        $this->assertTrue($m->refresh()->isDraft());
        $this->post(route('admin.messages.send', $m), ['people' => 2])->assertSessionHas('status');
        $this->artisan('messages:send');
        // Sent again, or changed in another tab: the list and what was sent stay.
        $this->post(route('admin.messages.send', $m), ['people' => 2]);
        $this->put(route('admin.messages.update', $m), ['channel' => 'email', 'kind' => 'offer', 'who' => 'all', 'subject' => 'x', 'body' => 'x']);
        $this->assertSame(2, $m->refresh()->totals()['sent']);
        $this->assertNotSame('x', $m->subject);
        Mail::assertSent(BroadcastMail::class, 2);
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'admin.message.sent')->count());
    }

    public function test_whatsapp_leaves_out_unusable_numbers_and_those_who_take_their_yes_back(): void
    {
        $a = $this->user('Asha', true);
        $this->user('Bala', true, ['phone' => '12345']);
        $m = $this->draft(['channel' => 'whatsapp', 'kind' => 'offer', 'body' => "Hello\r\n{name}"]);
        $this->assertSame([$a->id], $m->recipients()->pluck('user_id')->all());
        $this->assertSame("Hello\n{name}", $m->body);
        $this->postJson(route('admin.messages.count'), ['channel' => 'whatsapp', 'kind' => 'offer', 'who' => 'all'])->assertJsonPath('reached', 1);
        $this->post(route('admin.messages.send', $m));
        UserConsent::record($a->id, 'marketing_whatsapp', false, 'privacy_center');
        $this->get(route('admin.messages.show', $m))->assertOk()->assertDontSee('wa.me')->assertSee('No longer agrees');
        $this->postJson(route('admin.messages.mark', [$m, $m->recipients()->first()]), ['as' => 'skipped'])->assertOk();
        $this->assertSame('done', $m->refresh()->status);
        // 1,000 letters with line breaks, as a browser sends them.
        $this->draft(['channel' => 'whatsapp', 'body' => str_repeat("123456789\r\n", 99) . 'end']);
    }

    public function test_a_second_message_waiting_its_turn_is_not_called_stuck(): void
    {
        config(['broadcasts.per_minute' => 1]);
        $this->user('Asha');
        $first = $this->draft();
        $second = $this->draft();
        $this->post(route('admin.messages.send', $first));
        $this->post(route('admin.messages.send', $second));
        $this->travel(6)->minutes();
        $this->get(route('admin.messages.show', $second))->assertSee('scheduler');
        $this->artisan('messages:send');
        $this->get(route('admin.messages.show', $second))->assertDontSee('scheduler');
    }

    public function test_only_an_admin_may_write_and_users_choose_whatsapp_themselves(): void
    {
        $u = $this->user('Asha');
        $this->actingAs($u)->get(route('admin.messages.index'))->assertForbidden();
        $this->post(route('admin.messages.store'), [])->assertForbidden();
        $this->get(route('profile.privacy'))->assertOk()->assertSee('News and offers on WhatsApp');
        $this->post(route('profile.privacy.marketing'), ['channel' => 'whatsapp', 'marketing_opt_in' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($u->agreedTo('whatsapp'));
        $this->assertFalse($u->agreedTo('email'));
        auth()->logout();
        $this->get(route('register'))->assertOk()->assertSee('name="whatsapp_opt_in"', false);
    }
}
