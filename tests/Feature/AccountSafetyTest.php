<?php

namespace Tests\Feature;

use App\Mail\AccountSafetyMail;
use App\Models\User;
use App\Rules\HardToGuess;
use App\Support\OnePlace;
use App\Support\ThisComputer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class AccountSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::factory()->create(['email' => 'asha@traders.test', 'password' => Hash::make('three-odd-words')]);
    }

    private function app(string $password, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/login', ['email' => 'asha@traders.test', 'password' => $password]);
    }

    /** Error details, sign-in without a password and codes on screen are for a developer's computer only. */
    public function test_only_a_local_address_counts_as_this_computer(): void
    {
        foreach (['http://localhost:8000', 'http://127.0.0.1:8123', 'http://[::1]:80', 'http://192.168.1.7:8000', 'http://apna.test'] as $url) {
            $this->assertTrue(ThisComputer::serves($url), $url);
        }
        foreach (['https://apnainvoice.com', 'http://www.apnainvoice.com', 'http://65.1.2.3', 'https://localhost.apnainvoice.com', 'https://10.0.0.1.example.com', '', null] as $url) {
            $this->assertFalse(ThisComputer::serves($url), (string) $url);
        }
    }

    public function test_error_details_stay_off_on_a_real_address_whatever_the_setting(): void
    {
        $debug = function (string $url) {
            $old = [$_ENV['APP_DEBUG'] ?? null, $_ENV['APP_URL'] ?? null, $_SERVER['APP_DEBUG'] ?? null, $_SERVER['APP_URL'] ?? null];
            $_ENV['APP_DEBUG'] = $_SERVER['APP_DEBUG'] = 'true';
            $_ENV['APP_URL'] = $_SERVER['APP_URL'] = $url;
            try {
                return [(require base_path('config/app.php'))['debug'], (require base_path('config/session.php'))['secure']];
            } finally {
                [$_ENV['APP_DEBUG'], $_ENV['APP_URL'], $_SERVER['APP_DEBUG'], $_SERVER['APP_URL']] = $old;
            }
        };
        $this->assertSame([false, true], $debug('https://apnainvoice.com'));
        $this->assertSame([true, null], $debug('http://localhost:8000'));
    }

    public function test_the_test_user_is_never_signed_in_on_a_real_address(): void
    {
        $this->app['env'] = 'local';
        config(['app.local_auto_login' => true, 'app.url' => 'https://apnainvoice.com']);
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_app_stops_after_five_wrong_passwords_and_goes_on_after_a_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->app("wrong-{$i}")->assertStatus(422)->assertJsonFragment(['email' => [__('auth.failed')]]);
        }
        $this->assertStringContainsString('Too many', $this->app('three-odd-words')->assertStatus(422)->json('errors.email.0'));
        $this->travel(61)->seconds();
        $this->app('three-odd-words')->assertOk()->assertJsonStructure(['token']);
    }

    public function test_guessing_from_many_addresses_is_stopped_but_the_owner_still_gets_in(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->app("wrong-{$i}", "10.0.1.{$i}")->assertStatus(422);
        }
        $this->assertStringContainsString('Too many', $this->app('three-odd-words', '10.0.2.1')->json('errors.email.0'));
        // Another account from the same address is not affected.
        User::factory()->create(['email' => 'ravi@traders.test']);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.1'])->postJson('/api/auth/login', ['email' => 'ravi@traders.test', 'password' => 'password'])->assertOk();

        // The browser that holds the account's place signs in.
        $this->user->forceFill(['computer_key' => 'abc'])->save();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.3.1'])->withCookie(OnePlace::COOKIE, $this->user->id . '|computer|not-it')
            ->post('/login', ['email' => 'asha@traders.test', 'password' => 'three-odd-words'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.3.1'])->withCookie(OnePlace::COOKIE, $this->user->id . '|computer|abc')
            ->post('/login', ['email' => 'asha@traders.test', 'password' => 'three-odd-words'])->assertRedirect(route('dashboard'));
    }

    public function test_a_reset_password_opens_a_stopped_account_and_the_owner_is_told(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->app("wrong-{$i}", "10.0.1.{$i}");
        }
        $this->post('/reset-password', ['token' => Password::createToken($this->user), 'email' => 'asha@traders.test',
            'password' => 'green-kettle-monsoon', 'password_confirmation' => 'green-kettle-monsoon'])->assertSessionHasNoErrors();
        $this->app('green-kettle-monsoon', '10.0.2.1')->assertOk();
        Mail::assertSent(AccountSafetyMail::class, fn ($m) => $m->hasTo('asha@traders.test') && str_contains($m->heading, 'password was changed'));
    }

    public function test_a_closed_account_answers_like_one_that_does_not_exist(): void
    {
        $this->user->forceFill(['erased_at' => now()])->save();
        $this->app('three-odd-words')->assertStatus(422)->assertJsonFragment(['email' => [__('auth.failed')]]);
    }

    public function test_easy_passwords_are_refused_and_ordinary_ones_are_not(): void
    {
        $fails = fn (string $p) => Validator::make(['email' => 'asha.traders@shop.test', 'phone' => '9876543210', 'password' => $p], ['password' => [new HardToGuess()]])->fails();
        foreach (['password', 'Password@123', 'Welcome1', 'India@2026', '12345678', '87654321', '11111111', 'abcabcabc', '1q2w3e4r', 'qwertyuiop',
            'asha.traders', 'asha.traders@shop.test', '9876543210', 'a9876543210'] as $easy) {
            $this->assertTrue($fails($easy), $easy);
        }
        foreach (['Asha#Traders26', 'green-kettle-monsoon', 'mumbai-local-1985', 'Kx7!pq2v', 'passport-blue-cup', 'नमस्ते-दुकान-७'] as $fine) {
            $this->assertFalse($fails($fine), $fine);
        }
    }

    public function test_every_way_of_setting_a_password_refuses_an_easy_one(): void
    {
        $two = ['password' => 'Password@123', 'password_confirmation' => 'Password@123'];
        $this->post('/register', ['name' => 'Ravi', 'email' => 'ravi@shop.test', 'phone' => '9876543210', 'terms_accepted' => '1'] + $two)->assertSessionHasErrors('password');
        $this->postJson('/api/auth/register', ['name' => 'Ravi', 'email' => 'ravi@shop.test', 'phone' => '9876543210'] + $two)->assertJsonValidationErrors('password');
        $this->actingAs($this->user)->put('/password', ['current_password' => 'three-odd-words'] + $two)->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->actingAs($this->user, 'sanctum')->putJson('/api/profile/password', ['current_password' => 'three-odd-words'] + $two)->assertJsonValidationErrors('password');
        $this->assertTrue(Hash::check('three-odd-words', $this->user->fresh()->password));
    }

    public function test_changing_the_email_needs_the_password_and_the_old_address_is_told(): void
    {
        $this->actingAs($this->user)->get('/profile')->assertOk()->assertSee('name="email_password"', false);
        $save = fn (array $more) => $this->actingAs($this->user->fresh())->patch('/profile', $more + ['name' => 'Asha', 'email' => 'new@traders.test']);

        $save([])->assertSessionHasErrors(['email_password' => 'Enter your current password to change the email.']);
        $save(['email_password' => 'wrong'])->assertSessionHasErrors('email_password');
        $this->assertSame('asha@traders.test', $this->user->fresh()->email);
        Mail::assertNothingSent();

        $save(['email_password' => 'three-odd-words'])->assertSessionHasNoErrors();
        $this->assertSame('new@traders.test', $this->user->fresh()->email);
        Mail::assertSent(AccountSafetyMail::class, fn ($m) => $m->hasTo('asha@traders.test') && str_contains(implode(' ', $m->lines), 'ne***@traders.test'));

        // The name alone never asks for it.
        $save(['name' => 'Asha Rao'])->assertSessionHasNoErrors();
        $this->assertSame('Asha Rao', $this->user->fresh()->name);
    }

    public function test_an_account_opened_with_google_is_not_asked_for_a_password_it_may_not_have(): void
    {
        $this->user->forceFill(['google_id' => 'g-1'])->save();
        $this->actingAs($this->user)->get('/profile')->assertOk()->assertDontSee('name="email_password"', false);
        $this->actingAs($this->user)->patch('/profile', ['name' => 'Asha', 'email' => 'new@traders.test'])->assertSessionHasNoErrors();
        $this->assertSame('new@traders.test', $this->user->fresh()->email);
    }

    public function test_the_app_tells_the_old_address_too(): void
    {
        $this->actingAs($this->user, 'sanctum')->putJson('/api/profile', ['name' => 'Asha', 'email' => 'new@traders.test'])->assertOk();
        Mail::assertSent(AccountSafetyMail::class, fn ($m) => $m->hasTo('asha@traders.test'));
    }

    public function test_a_signed_in_browser_cannot_be_used_to_try_passwords(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($this->user)->put('/password', ['current_password' => "wrong-{$i}", 'password' => 'green-kettle', 'password_confirmation' => 'green-kettle'])->assertRedirect();
            $this->actingAs($this->user)->delete('/profile', ['password' => "wrong-{$i}"])->assertRedirect();
        }
        $this->actingAs($this->user)->put('/password', [])->assertStatus(429);
        $this->actingAs($this->user)->delete('/profile', ['password' => 'three-odd-words'])->assertStatus(429);
        $this->assertNotNull($this->user->fresh());
    }

    public function test_headers_on_downloads_and_pages(): void
    {
        $this->get('/robots.txt')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        $this->get('/gst-calculator/embed')->assertHeaderMissing('Cross-Origin-Opener-Policy');
    }
}
