<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sign-up and login never end on a dead "Session expired" page. */
class StaleFormTest extends TestCase
{
    use RefreshDatabase;

    private const DETAILS = ['name' => 'Asha Rao', 'phone' => '9876543210', 'email' => 'asha@example.com',
        'password' => 'green-kettle-monsoon', 'password_confirmation' => 'green-kettle-monsoon', 'terms_accepted' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        // Laravel skips this check in tests; here it is what is tested.
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_an_old_sign_up_page_comes_back_filled_in(): void
    {
        $this->from('/register')->post('/register', self::DETAILS + ['_token' => 'old'])
            ->assertRedirect('/register')->assertSessionHasErrors('email');
        $this->assertNull(session()->getOldInput('password'));
        $html = $this->get('/register')->assertSee('Asha Rao')->assertSee('press the button again')->getContent();

        // Sent again from that page, it works.
        preg_match('/name="_token" value="([^"]+)"/', $html, $m);
        $this->post('/register', self::DETAILS + ['_token' => $m[1]])->assertRedirect(route('register.verify'));
    }

    public function test_a_renewed_key_works(): void
    {
        $key = $this->get('/form-key')->assertOk()->json('key');
        $this->post('/register', self::DETAILS + ['_token' => $key])->assertRedirect(route('register.verify'));
    }

    public function test_old_login_and_code_pages_come_back_too(): void
    {
        $this->from('/login')->post('/login', ['email' => 'asha@example.com', 'password' => 'x', '_token' => 'old'])
            ->assertRedirect('/login')->assertSessionHasErrors('email')->assertSessionHasInput('email', 'asha@example.com');
        $this->post('/register/verify', ['code' => '123456', '_token' => 'old'])->assertRedirect(route('register.verify'))->assertSessionHasErrors('code');
        $this->post('/logout', ['_token' => 'old'])->assertRedirect(route('login'));
    }

    public function test_a_second_press_after_the_account_is_made_goes_on(): void
    {
        $this->actingAs(User::factory()->create())->post('/register/verify', ['code' => '123456', '_token' => 'old'])->assertRedirect(route('dashboard'));
    }

    public function test_other_forms_are_still_refused(): void
    {
        $this->actingAs(User::factory()->create())->post('/customers', ['name' => 'X', '_token' => 'old'])->assertStatus(419);
        $this->postJson('/login', ['email' => 'a@b.in', 'password' => 'x'])->assertStatus(419);
    }

    public function test_the_password_is_typed_twice_and_both_can_be_shown(): void
    {
        $html = $this->get('/register')->assertSee('Confirm password')->getContent();
        $this->assertSame(2, substr_count($html, 'Show password'));
        preg_match('/name="_token" value="([^"]+)"/', $html, $m);
        $this->post('/register', ['password_confirmation' => 'something-else-9', '_token' => $m[1]] + self::DETAILS)->assertSessionHasErrors('password');
    }
}
