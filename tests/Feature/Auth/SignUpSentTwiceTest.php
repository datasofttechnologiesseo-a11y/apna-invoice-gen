<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** On a slow connection the sign-up code reaches us twice. The customer ends up signed in, never at "Start again". */
class SignUpSentTwiceTest extends TestCase
{
    use RefreshDatabase;

    private string $code = '';

    private string $oldSession = '';

    private string $oldKey = '';

    /** Signs up as far as the account, and remembers the browser as it was before. */
    private function signUp(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->get('/register')->assertOk();
        $this->post('/register', ['name' => 'Asha Rao', 'phone' => '9876543210', 'email' => 'asha@example.com', 'password' => 'green-kettle-monsoon',
            'password_confirmation' => 'green-kettle-monsoon', 'terms_accepted' => '1', '_token' => session()->token()])->assertRedirect(route('register.verify'));
        $this->code = (string) session('otp_dev_code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->code);
        $this->oldSession = session()->getId();
        $this->oldKey = session()->token();
        // A real browser sends its session cookie; the test client has to be told.
        $this->withCookie(config('session.cookie'), $this->oldSession)
            ->post('/register/verify', ['code' => $this->code, '_token' => $this->oldKey])->assertRedirect(route('onboarding.index'));
        $this->assertAuthenticated();
        $this->assertNotSame($this->oldSession, session()->getId());
    }

    /** The browser never got the answer: it still has its old session. */
    private function asBefore(): static
    {
        $this->app['auth']->forgetGuards();
        session()->flush();
        session()->setId($this->oldSession);

        return $this->withCookie(config('session.cookie'), $this->oldSession);
    }

    public function test_the_same_code_again_goes_on_to_the_account(): void
    {
        $this->signUp();
        $this->asBefore()->post('/register/verify', ['code' => $this->code, '_token' => $this->oldKey])->assertRedirect(route('onboarding.index'));
        $this->assertAuthenticatedAs(User::sole());
        $this->get(route('onboarding.index'))->assertRedirectContains('/setup');
    }

    public function test_another_code_does_not_open_the_account_and_ends_the_second_chance(): void
    {
        $this->signUp();
        $wrong = $this->code === '111111' ? '222222' : '111111';
        $this->asBefore()->post('/register/verify', ['code' => $wrong, '_token' => $this->oldKey]);
        $this->assertGuest();
        $this->asBefore()->post('/register/verify', ['code' => $this->code, '_token' => $this->oldKey]);
        $this->assertGuest();
    }

    public function test_another_browser_with_the_right_code_gets_nothing(): void
    {
        $this->signUp();
        $this->oldSession = str_repeat('a', 40);
        $this->asBefore()->post('/register/verify', ['code' => $this->code, '_token' => $this->oldKey]);
        $this->assertGuest();
    }

    public function test_a_lost_answer_says_the_account_is_ready(): void
    {
        $this->signUp();
        $this->asBefore()->get('/register/verify')->assertRedirect(route('login'));
        $this->get('/login')->assertSee('Your account is ready. Log in to continue.');
        $this->assertGuest();
    }

    public function test_an_email_taken_meanwhile_is_sent_to_log_in(): void
    {
        $this->post('/register', ['name' => 'Asha Rao', 'phone' => '9876543210', 'email' => 'asha@example.com', 'password' => 'green-kettle-monsoon',
            'password_confirmation' => 'green-kettle-monsoon', 'terms_accepted' => '1']);
        $code = session('otp_dev_code');
        User::factory()->create(['email' => 'asha@example.com']);
        $this->post('/register/verify', ['code' => $code])->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertSame(1, User::count());
    }
}
