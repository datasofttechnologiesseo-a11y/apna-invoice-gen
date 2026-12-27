<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** One login works on one computer and one phone at a time. */
class OnePlaceTest extends TestCase
{
    use RefreshDatabase;

    private const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140.0 Safari/537.36';
    private const PHONE = 'Mozilla/5.0 (Linux; Android 15; Pixel 9) Chrome/140.0 Mobile Safari/537.36';

    private User $user;

    /** @var array<string, array<string, string>> cookies of each browser */
    private array $jar = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['email' => 'shop@example.com']);
        $this->user->ensureCompany();
        // Separate browsers need sessions kept apart, as on the server.
        config(['session.driver' => 'database']);
    }

    /** One request from one browser, with its own cookies and session. */
    private function browse(string $browser, string $method, string $uri, array $data = [])
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app['cookie']->flushQueuedCookies();
        $this->defaultCookies = $this->jar[$browser] ?? [];
        $res = $this->withHeader('User-Agent', str_starts_with($browser, 'phone') ? self::PHONE : self::PC);
        $res = $method === 'GET' ? $res->get($uri) : $res->post($uri, $data);
        foreach ($res->headers->getCookies() as $c) {
            if ($c->getExpiresTime() !== 0 && $c->getExpiresTime() < time()) {
                unset($this->jar[$browser][$c->getName()]);
            } elseif ($c->getName() !== 'XSRF-TOKEN') {
                $this->jar[$browser][$c->getName()] = $res->getCookie($c->getName())->getValue();
            }
        }

        return $res;
    }

    private function signIn(string $browser, bool $remember = false): void
    {
        $this->browse($browser, 'POST', '/login', ['email' => 'shop@example.com', 'password' => 'password'] + ($remember ? ['remember' => 'on'] : []))
            ->assertRedirect(route('dashboard'));
    }

    private function appSignIn(): string
    {
        Auth::forgetGuards();

        return $this->postJson('/api/auth/login', ['email' => 'shop@example.com', 'password' => 'password'])->assertOk()->json('token');
    }

    private function appWorks(string $token, bool $works): void
    {
        Auth::forgetGuards();
        // The app has no browser session to fall back on.
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/me')->assertStatus($works ? 200 : 401);
        $this->flushHeaders();
    }

    public function test_a_second_computer_signs_the_first_one_out(): void
    {
        $this->signIn('pc1');
        $this->browse('pc1', 'GET', '/customers')->assertOk();
        $this->signIn('pc2');
        $this->browse('pc2', 'GET', '/customers')->assertOk();

        $this->browse('pc1', 'GET', '/customers')->assertRedirect(route('login'));
        $this->browse('pc1', 'GET', '/login')->assertOk()->assertSee('opened on another computer');
        $this->browse('pc2', 'GET', '/customers')->assertOk();
        // Signing in again on the first one brings it back, without the message.
        $this->browse('pc1', 'POST', '/login', ['email' => 'shop@example.com', 'password' => 'password'])->assertRedirect(url('/customers'));
        $this->browse('pc2', 'GET', '/customers')->assertRedirect(route('login'));
    }

    public function test_a_computer_and_a_phone_work_together_but_not_two_phones(): void
    {
        $this->signIn('pc1');
        $this->signIn('phone1');
        $this->browse('pc1', 'GET', '/customers')->assertOk();
        $this->browse('phone1', 'GET', '/customers')->assertOk();

        $this->signIn('phone2');
        $this->browse('phone1', 'GET', '/customers')->assertRedirect(route('login'));
        $this->browse('pc1', 'GET', '/customers')->assertOk();
    }

    public function test_remember_me_does_not_take_the_place_back(): void
    {
        $this->signIn('pc1', remember: true);
        $this->signIn('pc2', remember: true);
        // The first browser is opened days later: its session is over, its cookies are not.
        unset($this->jar['pc1'][config('session.cookie')], $this->jar['pc2'][config('session.cookie')]);
        $this->browse('pc1', 'GET', '/customers')->assertRedirect(route('login'));
        $this->browse('pc2', 'GET', '/customers')->assertOk();
    }

    public function test_the_app_works_on_one_phone(): void
    {
        $this->signIn('pc1');
        $first = $this->appSignIn();
        $this->appWorks($first, true);
        $second = $this->appSignIn();
        $this->appWorks($first, false);
        $this->appWorks($second, true);
        $this->browse('pc1', 'GET', '/customers')->assertOk();

        // The website on a phone is a phone too.
        $this->signIn('phone1');
        $this->appWorks($second, false);
        $this->appSignIn();
        $this->browse('phone1', 'GET', '/customers')->assertRedirect(route('login'));
    }

    public function test_someone_signed_in_from_before_stays_in_and_team_members_have_their_own_place(): void
    {
        $this->signIn('pc1');
        $this->user->forceFill(['computer_key' => null])->save();
        $this->browse('pc1', 'GET', '/customers')->assertOk();
        $this->assertNotNull($this->user->fresh()->computer_key);

        User::factory()->create(['email' => 'staff@example.com'])->ensureCompany();
        $this->browse('pc2', 'POST', '/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertRedirect();
        $this->browse('pc1', 'GET', '/customers')->assertOk();
    }

    public function test_support_opening_an_account_does_not_sign_its_owner_out(): void
    {
        $this->signIn('pc1');
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->browse('pc2', 'POST', '/login', ['email' => 'admin@example.com', 'password' => 'password'])->assertRedirect();
        $this->browse('pc2', 'POST', route('admin.users.impersonate', $this->user))->assertRedirect(route('dashboard'));
        $this->browse('pc2', 'GET', '/customers')->assertOk();
        $this->browse('pc1', 'GET', '/customers')->assertOk();
    }

    public function test_a_waiting_entry_is_told_to_sign_in_again(): void
    {
        $this->signIn('pc1');
        $this->signIn('pc2');
        Auth::forgetGuards();
        $this->withHeader('Accept', 'application/json');
        $this->browse('pc1', 'GET', '/customers')->assertStatus(401);
    }
}
