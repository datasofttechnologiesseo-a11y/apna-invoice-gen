<?php

namespace Tests\Feature\Admin;

use App\Mail\AccountSafetyMail;
use App\Mail\AdminCodeMail;
use App\Models\AuditLog;
use App\Models\Post;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The emailed code in front of /admin, and what else guards the panel. */
class AdminCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.email_code' => true]);
        Mail::fake();
        $this->admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($this->admin);
    }

    private function code(): string
    {
        return Mail::sent(AdminCodeMail::class)->last()->code;
    }

    private function open(): void
    {
        $this->get(route('admin.confirm'))->assertOk();
        $this->post(route('admin.confirm.store'), ['code' => $this->code()]);
    }

    private function wrongCode(): string
    {
        return $this->code() === '000000' ? '111111' : '000000';
    }

    public function test_no_admin_page_opens_before_the_code(): void
    {
        foreach (['dashboard', 'users', 'invoices', 'companies', 'customers', 'activity', 'messages.index', 'messages.create', 'messages.people', 'subscriptions.index', 'plan-payments.index', 'breaches.index', 'blog.index', 'users.export', 'subscriptions.export', 'plan-payments.export'] as $name) {
            $this->get(route("admin.{$name}"))->assertRedirect(route('admin.confirm'));
        }
        $someone = User::factory()->create();
        $this->post(route('admin.users.impersonate', $someone))->assertRedirect(route('admin.confirm'));
        $this->assertAuthenticatedAs($this->admin);
        $this->postJson(route('admin.blog.preview'), ['body' => 'x'])->assertStatus(423);
        $this->post(route('admin.blog.preview'), ['body' => 'x'], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'])->assertStatus(423);
    }

    public function test_the_code_goes_to_the_admin_and_opens_the_page_they_wanted(): void
    {
        $this->get(route('admin.users', ['search' => 'asha']));
        config(['otp.expose_in_dev' => false]);
        $this->get(route('admin.confirm'))->assertOk()->assertDontSee('your code is');
        Mail::assertSent(AdminCodeMail::class, fn ($m) => $m->hasTo($this->admin->email));
        // Opening the screen again does not send a second email.
        $this->get(route('admin.confirm'));
        Mail::assertSentCount(1);

        $this->post(route('admin.confirm.store'), ['code' => $this->code()])->assertRedirect(route('admin.users', ['search' => 'asha']));
        $this->get(route('admin.users'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.opened', 'user_id' => $this->admin->id]);
    }

    public function test_a_code_works_once(): void
    {
        $this->open();
        $code = $this->code();
        $this->post(route('admin.lock'))->assertRedirect(route('dashboard'));
        $this->get('/admin')->assertRedirect(route('admin.confirm'));
        $this->post(route('admin.confirm.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->get('/admin')->assertRedirect(route('admin.confirm'));
    }

    public function test_an_old_code_is_refused(): void
    {
        $this->get(route('admin.confirm'));
        $this->travel(11)->minutes();
        $this->post(route('admin.confirm.store'), ['code' => $this->code()])->assertSessionHasErrors('code');
    }

    public function test_five_wrong_codes_stop_even_a_new_session(): void
    {
        $this->get(route('admin.confirm'));
        $right = $this->code();
        for ($i = 0; $i < AdminAccess::TRIES; $i++) {
            $this->post(route('admin.confirm.store'), ['code' => $this->wrongCode()])->assertSessionHasErrors('code');
        }
        $this->post(route('admin.confirm.store'), ['code' => $right])->assertSessionHasErrors('code');
        $this->flushSession();
        $this->actingAs($this->admin)->get(route('admin.confirm'))->assertSee('Too many wrong codes');
        Mail::assertSentCount(1);
        $this->assertSame(6, AuditLog::where('action', 'admin.code_wrong')->count());

        $this->travel(16)->minutes();
        $this->open();
        $this->get('/admin')->assertOk();
    }

    public function test_the_panel_locks_after_a_break_and_after_twelve_hours(): void
    {
        $this->open();
        for ($i = 0; $i < 13; $i++) {
            $this->travel(50)->minutes();
            $this->get('/admin')->assertOk();
        }
        $this->travel(61)->minutes();
        $this->get('/admin')->assertRedirect(route('admin.confirm'));

        $this->open();
        for ($i = 0; $i < 14; $i++) {
            $this->travel(50)->minutes();
            $this->get('/admin')->assertOk();
        }
        $this->travel(50)->minutes(); // 12 hours 30 minutes, never idle for an hour
        $this->get('/admin')->assertRedirect(route('admin.confirm'));
    }

    public function test_an_article_being_saved_is_not_lost_when_the_panel_locked(): void
    {
        $this->open();
        $this->travel(61)->minutes();
        $this->from(route('admin.blog.create'))->post(route('admin.blog.store'), ['title' => 'My long article', 'body' => 'Many words', 'status' => 'draft'])
            ->assertRedirect(route('admin.confirm'));
        $this->assertSame(0, Post::count());
        $this->get(route('admin.confirm'));
        $this->post(route('admin.confirm.store'), ['code' => $this->code()])->assertRedirect(route('admin.blog.create'));
        $this->get(route('admin.blog.create'))->assertSee('My long article')->assertSee('Many words')->assertSee('Save it again');
    }

    public function test_a_failed_email_is_said_and_nobody_gets_in(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('no mail server'));
        $this->get(route('admin.confirm'))->assertOk()->assertSee('could not be emailed');
        $this->get('/admin')->assertRedirect(route('admin.confirm'));
    }

    /** How it is set up: no code, but still only for a signed-in admin. */
    public function test_without_the_code_a_signed_in_admin_goes_straight_in_and_nobody_else(): void
    {
        $this->assertStringContainsString("env('ADMIN_EMAIL_CODE', false)", file_get_contents(config_path('admin.php')));
        config(['admin.email_code' => false]);
        foreach (['dashboard', 'users', 'subscriptions.index', 'plan-payments.index'] as $name) {
            $this->get(route("admin.{$name}"))->assertOk();
        }
        $this->get(route('admin.confirm'))->assertRedirect(route('admin.dashboard'));
        Mail::assertNothingSent();

        // Marked as an admin, but not on the list of admin emails.
        config(['admin.super_admin_emails' => ['owner@example.test']]);
        $this->get('/admin')->assertForbidden();
        config(['admin.super_admin_emails' => []]);
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        auth()->logout();
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_the_admins_can_be_listed(): void
    {
        config(['admin.super_admin_emails' => ['owner@example.test']]);
        User::factory()->create(['email' => 'owner@example.test', 'is_super_admin' => true]);
        $this->artisan('app:make-super-admin')->assertSuccessful()
            ->expectsTable(['Email', 'Can open the admin'], [[$this->admin->email, 'No, not in SUPER_ADMIN_EMAILS'], ['owner@example.test', 'Yes']]);
    }

    public function test_the_code_screen_is_for_admins_only(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.confirm'))->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_admin_pages_are_not_kept_or_measured(): void
    {
        $this->open();
        config(['services.google.analytics_id' => 'G-TEST', 'analytics.id' => 'G-TEST']);
        $r = $this->get('/admin')->assertOk()->assertDontSee('googletagmanager.com/gtag', false);
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', $r->headers->get('X-Robots-Tag'));
    }

    public function test_a_password_reset_signs_the_customer_out_and_tells_them(): void
    {
        $this->open();
        $user = User::factory()->create();
        $user->createToken('phone');
        $this->post(route('admin.users.reset-password', $user), ['password' => 'N3w-Passw0rd!x', 'password_confirmation' => 'N3w-Passw0rd!x'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('N3w-Passw0rd!x', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        Mail::assertSent(AccountSafetyMail::class, fn ($m) => $m->hasTo($user->email));
        $this->get(route('admin.activity', ['kind' => 'accounts']))->assertOk()->assertSee('Password reset');
        $this->get(route('admin.activity', ['kind' => 'money']))->assertOk()->assertSee('Nothing here yet');
    }
}
