<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TokenService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LoginFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-Battery-9!';

    private function customer(): User
    {
        return User::factory()->create(['email' => 'amha@demo.test', 'password' => self::PASSWORD]);
    }

    public function test_login_sets_httponly_token_cookies_and_writes_audit_event(): void
    {
        $this->customer();

        $response = $this->post('/login', ['email' => 'amha@demo.test', 'password' => self::PASSWORD]);

        $response->assertRedirect();
        $response->assertCookie('fam_at');
        $response->assertCookie('fam_rt');
        $this->assertTrue($response->getCookie('fam_at', false)->isHttpOnly());
        $this->assertTrue($response->getCookie('fam_rt', false)->isHttpOnly());
        $this->assertSame('lax', $response->getCookie('fam_at', false)->getSameSite());
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login.success']);
        $this->assertNotNull(User::first()->last_login_at);
    }

    public function test_wrong_password_gives_generic_error_and_counts_failures(): void
    {
        $this->customer();

        $this->post('/login', ['email' => 'amha@demo.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');

        $this->assertSame(1, User::first()->failed_login_attempts);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login.failed']);
    }

    public function test_unknown_email_gets_the_same_error(): void
    {
        $this->customer();

        $this->post('/login', ['email' => 'amha@demo.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $messageForKnown = session('errors')->first('email');

        $this->post('/login', ['email' => 'nobody@demo.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $messageForUnknown = session('errors')->first('email');

        $this->assertSame($messageForKnown, $messageForUnknown);
    }

    public function test_account_locks_after_five_failures_even_for_the_correct_password(): void
    {
        $this->customer();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'amha@demo.test', 'password' => 'wrong']);
        }

        $locked = User::first();
        $this->assertNotNull($locked->locked_until);
        $this->assertTrue($locked->locked_until->isFuture());
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.account.locked']);

        $this->post('/login', ['email' => 'amha@demo.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email')
            ->assertCookieMissing('fam_at');
    }

    public function test_lock_expires_and_user_can_sign_in_again(): void
    {
        $this->customer();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'amha@demo.test', 'password' => 'wrong']);
        }

        $this->travel(16)->minutes();
        \Illuminate\Support\Facades\RateLimiter::clear('amha@demo.test|127.0.0.1');

        $this->post('/login', ['email' => 'amha@demo.test', 'password' => self::PASSWORD])
            ->assertCookie('fam_at');
        $this->assertSame(0, User::first()->failed_login_attempts);
    }

    public function test_inactive_account_cannot_sign_in(): void
    {
        $user = $this->customer();
        $user->forceFill(['is_active' => false])->save();

        $this->post('/login', ['email' => 'amha@demo.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email')
            ->assertCookieMissing('fam_at');
    }

    public function test_valid_token_cookies_make_the_request_authenticated(): void
    {
        $user = $this->customer();
        $pair = app(TokenService::class)->issue($user, request());

        // /login is guest-only, so an authenticated visitor is redirected away from it.
        $this->get('/login')->assertOk();
        $this->withCookie('fam_at', $pair['access'])->get('/login')->assertRedirect();
    }

    public function test_expired_access_cookie_is_silently_rotated_via_refresh_cookie(): void
    {
        $user = $this->customer();
        $pair = app(TokenService::class)->issue($user, request());

        $this->travel(16)->minutes();

        $response = $this->withCookie('fam_at', $pair['access'])
            ->withCookie('fam_rt', $pair['refresh'])
            ->get('/login');

        $response->assertRedirect();            // still authenticated
        $response->assertCookie('fam_at');      // and handed fresh cookies
        $response->assertCookie('fam_rt');
    }

    public function test_logout_revokes_the_tokens(): void
    {
        $user = $this->customer();
        $pair = app(TokenService::class)->issue($user, request());

        $this->withCookie('fam_at', $pair['access'])->withCookie('fam_rt', $pair['refresh'])
            ->post('/logout')->assertRedirect('/');

        $this->assertNull(app(TokenService::class)->userFromAccess($pair['access']));
        $this->assertSame(0, DB::table('auth_tokens')->whereNull('revoked_at')->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.logout']);
    }

    public function test_registration_always_creates_a_customer_and_ignores_role_fields(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->post('/register', [
            'name' => 'Mallory',
            'email' => 'Mallory@Demo.Test',
            'password' => 'Str0ng-Passphrase-77!',
            'password_confirmation' => 'Str0ng-Passphrase-77!',
            'role_id' => 4,
            'role' => 'admin',
            'is_active' => 1,
        ])->assertRedirect('/');

        $user = User::where('email', 'mallory@demo.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('customer', $user->role->name);
    }

    public function test_weak_passwords_are_rejected(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->post('/register', [
            'name' => 'Weak', 'email' => 'weak@demo.test',
            'password' => 'short1A!', 'password_confirmation' => 'short1A!',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'weak@demo.test']);
    }
}
