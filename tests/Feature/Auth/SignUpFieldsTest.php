<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Every field of the sign-up form is compulsory and is marked so. */
class SignUpFieldsTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = ['name' => 'Asha Rao', 'email' => 'asha@example.test', 'phone' => '9876500123',
        'password' => 'Strong#2027pass', 'password_confirmation' => 'Strong#2027pass', 'terms_accepted' => '1'];

    public function test_each_field_carries_a_star_and_is_required(): void
    {
        foreach (['/register', '/', '/start'] as $page) {
            $html = $this->get($page)->assertOk()->content();
            foreach (array_keys(self::FORM) as $name) {
                $this->assertMatchesRegularExpression('/<input[^>]*name="' . $name . '"[^>]*\srequired\b/s', $html, "{$name} on {$page}");
            }
            $this->assertSame(6, substr_count($html, 'text-danger-600" aria-hidden="true">*</span>'), $page);
        }
    }

    public function test_leaving_any_one_field_empty_stops_the_sign_up(): void
    {
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach (array_keys(self::FORM) as $name) {
            $wrong = $name === 'password_confirmation' ? 'password' : $name;
            $this->post('/register', array_merge(self::FORM, [$name => '']))->assertSessionHasErrors($wrong);
            if ($name !== 'terms_accepted') { // app versions already in use may leave it out
                $this->postJson('/api/auth/register', array_merge(self::FORM, [$name => '']))->assertUnprocessable()->assertJsonValidationErrors($wrong);
            }
        }
        $this->assertSame(0, User::count());
        $this->post('/register', self::FORM)->assertSessionHasNoErrors()->assertRedirect();
    }
}
