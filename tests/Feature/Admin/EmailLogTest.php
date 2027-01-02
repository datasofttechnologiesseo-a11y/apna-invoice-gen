<?php

namespace Tests\Feature\Admin;

use App\Mail\AdminCodeMail;
use App\Mail\BroadcastMail;
use App\Mail\OtpEmail;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\AccountErasureService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['email' => 'boss@example.in', 'is_super_admin' => true]);
        
    }

    public function test_each_email_is_recorded_and_the_code_is_never_kept(): void
    {
        Mail::to('new@example.in')->send(new OtpEmail('482913'));
        Mail::to('boss@example.in')->send(new AdminCodeMail('135790', '10.0.0.1'));

        [$code, $admin] = EmailLog::orderBy('id')->get()->all();
        $this->assertSame(['code', 'new@example.in', 'sent', null], [$code->kind, $code->to_email, $code->status, $code->user_id]);
        $this->assertSame(['admin_code', $this->admin->id], [$admin->kind, $admin->user_id]);
        foreach ([$code, $admin] as $log) {
            $this->assertStringContainsString('••••••', $log->subject);
            $this->assertStringNotContainsString($log->is($code) ? '482913' : '135790', json_encode($log->getAttributes()));
        }
        // The person still gets the real code.
        $this->assertStringContainsString('482913', Mail::mailer()->getSymfonyTransport()->messages()->first()->getOriginalMessage()->getSubject());
    }

    public function test_links_that_open_an_account_are_never_kept(): void
    {
        $u = User::factory()->unverified()->create();
        $u->notify(new ResetPassword('tok-abcdefghijklmnopqrstuvwxyz0123456789'));
        $u->sendEmailVerificationNotification();

        $this->assertSame(['reset', 'confirm'], EmailLog::orderBy('id')->pluck('kind')->all());
        foreach (EmailLog::pluck('body') as $body) {
            $this->assertStringNotContainsString('tok-abc', $body);
            $this->assertStringNotContainsString('signature=', $body);
            $this->assertDoesNotMatchRegularExpression('/href\s*=\s*["\'](?!#)/i', $body);
        }
    }

    public function test_an_email_that_fails_is_recorded_with_the_reason_and_the_fault_still_reaches_the_caller(): void
    {
        config(['mail.mailers.bad' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1], 'mail.default' => 'bad']);
        try {
            Mail::to('new@example.in')->send(new OtpEmail('482913'));
            $this->fail('The caller must hear of it.');
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface) {
        }
        $log = EmailLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('127.0.0.1', $log->error);

        $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertOk()->assertSee('new@example.in')->assertSee('Not sent')->assertSee('No account yet');
        $this->get(route('admin.emails.show', $log))->assertOk()->assertSee('Why it was not sent')->assertSee('sign-up was not finished');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('1 email not sent in the last day');
    }

    public function test_an_email_written_only_to_the_log_file_is_not_called_sent(): void
    {
        config(['mail.default' => 'log']);
        Mail::to('new@example.in')->send(new OtpEmail('482913'));

        $this->assertSame('local', EmailLog::sole()->status);
        $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertSee('Emails are not going out.');
    }

    public function test_mail_still_goes_out_when_it_cannot_be_recorded(): void
    {
        // Dropping the table would end MySQL's test transaction, so the write itself is made to fail.
        EmailLog::creating(fn () => throw new \RuntimeException('no table'));
        Mail::to('new@example.in')->send(new OtpEmail('482913'));

        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
        $this->assertSame(0, EmailLog::count());
    }

    public function test_the_filters_and_the_people_who_did_not_finish_signing_up(): void
    {
        $asha = User::factory()->create(['name' => 'Asha Rao', 'email' => 'asha@example.in']);
        Mail::to('asha@example.in')->send(new OtpEmail('111111'));
        Mail::to('gone@example.in')->send(new OtpEmail('222222'));
        $asha->notify(new ResetPassword('token'));
        $this->actingAs($this->admin);

        $this->get(route('admin.emails.index', ['account' => 'none']))->assertSee('gone@example.in')->assertDontSee('asha@example.in');
        $this->get(route('admin.emails.index', ['kind' => 'reset']))->assertSee('asha@example.in')->assertDontSee('gone@example.in');
        $this->get(route('admin.emails.index', ['search' => 'Asha Rao', 'period' => 'today', 'status' => 'sent']))->assertSee('asha@example.in')->assertDontSee('gone@example.in');
        $this->get(route('admin.emails.index', ['kind' => 'nonsense', 'search' => ['x']]))->assertOk();
        $this->get(route('admin.users.show', $asha))->assertOk()->assertSee('Emails to this user')->assertSee('Password reset');
    }

    public function test_bills_to_customers_keep_no_text_and_belong_to_the_business(): void
    {
        foreach (EmailLog::TO_CUSTOMERS as $kind) {
            $log = EmailLog::create(['kind' => $kind, 'user_id' => $this->admin->id, 'to_email' => 'buyer@example.in', 'subject' => 'Bill']);
            $this->assertNotNull($log->bodyNote());
            $this->actingAs($this->admin)->get(route('admin.emails.show', $log))->assertOk()->assertSee('Sent by')->assertSee('the text is not kept');
        }
        $this->assertSame('message', EmailLog::kindOf(BroadcastMail::class));
        // Every email class has a kind of its own, so a new one is not forgotten.
        foreach (glob(app_path('Mail/*.php')) as $file) {
            $this->assertNotSame('other', EmailLog::kindOf('App\\Mail\\' . basename($file, '.php')), basename($file) . ' needs a kind in EmailLog::KINDS');
        }
    }

    public function test_only_an_admin_sees_them_and_they_go_with_the_account_or_after_90_days(): void
    {
        $u = User::factory()->create(['email' => 'asha@example.in']);
        Mail::to('asha@example.in')->send(new OtpEmail('111111'));
        $log = EmailLog::sole();
        $this->actingAs($u)->get(route('admin.emails.index'))->assertForbidden();
        $this->get(route('admin.emails.show', $log))->assertForbidden();

        app(AccountErasureService::class)->erase($u);
        $this->assertSame(0, EmailLog::count());

        EmailLog::create(['kind' => 'code', 'to_email' => 'old@example.in', 'subject' => 'x', 'created_at' => now()->subDays(91)]);
        EmailLog::create(['kind' => 'code', 'to_email' => 'new@example.in', 'subject' => 'x', 'created_at' => now()->subDays(89)]);
        collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => $e->description === 'emails:prune')->run($this->app);
        $this->assertSame(['new@example.in'], EmailLog::pluck('to_email')->all());
    }
}
