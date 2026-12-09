<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\RecoveryCodeService;
use App\Services\TotpService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MfaFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-Battery-9!';

    private TotpService $totp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->totp = new TotpService();
    }

    /** @return array{0: User, 1: string} */
    private function userWithMfa(string $role = 'customer'): array
    {
        $secret = $this->totp->generateSecret();
        $user = User::factory()->create([
            'email' => 'mfa@demo.test',
            'password' => self::PASSWORD,
            'role_id' => Role::where('name', $role)->value('id'),
            'branch_id' => $role === 'customer' ? null : Branch::where('slug', 'yerer')->value('id'),
        ]);
        $user->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => now()])->save();

        return [$user, $secret];
    }

    private function pending(User $user): array
    {
        return ['mfa_pending' => ['user_id' => $user->id, 'expires' => now()->addMinutes(5)->timestamp]];
    }

    public function test_password_step_does_not_issue_tokens_when_mfa_is_on(): void
    {
        $this->userWithMfa();

        $this->post('/login', ['email' => 'mfa@demo.test', 'password' => self::PASSWORD])
            ->assertRedirect(route('mfa.challenge'))
            ->assertCookieMissing('fam_at')
            ->assertCookieMissing('fam_rt');

        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login.mfa_required']);
        $this->assertSame(0, DB::table('auth_tokens')->count());
    }

    public function test_challenge_page_needs_a_pending_login(): void
    {
        $this->get('/mfa/challenge')->assertRedirect(route('login'));
    }

    public function test_valid_totp_code_completes_sign_in(): void
    {
        [$user, $secret] = $this->userWithMfa();

        $this->withSession($this->pending($user))
            ->post('/mfa/challenge', ['code' => $this->totp->code($secret)])
            ->assertRedirect()
            ->assertCookie('fam_at')
            ->assertCookie('fam_rt');

        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login.success']);
    }

    public function test_wrong_code_is_rejected_and_logged(): void
    {
        [$user] = $this->userWithMfa();

        $this->withSession($this->pending($user))
            ->post('/mfa/challenge', ['code' => '000000'])
            ->assertSessionHasErrors('code')
            ->assertCookieMissing('fam_at');

        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.mfa.failed']);
    }

    public function test_the_same_code_cannot_be_used_twice(): void
    {
        [$user, $secret] = $this->userWithMfa();
        $code = $this->totp->code($secret);

        $this->withSession($this->pending($user))->post('/mfa/challenge', ['code' => $code])->assertCookie('fam_at');

        $this->withSession($this->pending($user))->post('/mfa/challenge', ['code' => $code])
            ->assertSessionHasErrors('code');
    }

    public function test_expired_pending_login_is_refused(): void
    {
        [$user, $secret] = $this->userWithMfa();

        $this->withSession(['mfa_pending' => ['user_id' => $user->id, 'expires' => now()->subMinute()->timestamp]])
            ->post('/mfa/challenge', ['code' => $this->totp->code($secret)])
            ->assertRedirect(route('login'))
            ->assertCookieMissing('fam_at');
    }

    public function test_recovery_code_works_exactly_once(): void
    {
        [$user] = $this->userWithMfa();
        $codes = app(RecoveryCodeService::class)->generate($user);

        $this->withSession($this->pending($user))->post('/mfa/challenge', ['code' => $codes[0]])
            ->assertCookie('fam_at');
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.mfa.recovery_used']);

        $this->withSession($this->pending($user))->post('/mfa/challenge', ['code' => $codes[0]])
            ->assertSessionHasErrors('code');

        $this->withSession($this->pending($user))->post('/mfa/challenge', ['code' => $codes[1]])
            ->assertCookie('fam_at');
    }

    public function test_five_wrong_codes_lock_the_account(): void
    {
        [$user] = $this->userWithMfa();

        for ($i = 0; $i < 5; $i++) {
            $this->withSession($this->pending($user))->post('/mfa/challenge', ['code' => '111111']);
        }

        $this->assertTrue($user->fresh()->locked_until->isFuture());
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.account.locked']);
    }

    public function test_recovery_codes_are_stored_hashed_not_in_plain_text(): void
    {
        [$user] = $this->userWithMfa();
        $codes = app(RecoveryCodeService::class)->generate($user);

        $this->assertCount(10, $codes);
        $stored = DB::table('mfa_recovery_codes')->where('user_id', $user->id)->pluck('code_hash')->all();
        $this->assertCount(10, $stored);
        foreach ($codes as $code) {
            $this->assertNotContains($code, $stored);
            $this->assertNotContains(str_replace('-', '', $code), $stored);
        }
    }

    public function test_mfa_secret_is_encrypted_in_the_database(): void
    {
        [$user, $secret] = $this->userWithMfa();

        $raw = DB::table('users')->where('id', $user->id)->value('mfa_secret');

        $this->assertNotSame($secret, $raw);
        $this->assertSame($secret, $user->fresh()->mfa_secret);
    }

    public function test_staff_without_mfa_are_sent_to_enrol_first(): void
    {
        $staff = User::factory()->create([
            'role_id' => Role::where('name', 'order_staff')->value('id'),
            'branch_id' => Branch::where('slug', 'yerer')->value('id'),
        ]);

        $this->actingAs($staff)->get('/orders')->assertRedirect(route('mfa.setup'));
    }

    public function test_customers_are_not_forced_to_use_mfa(): void
    {
$customer = User::factory()->create([
    'role_id' => Role::where('name', 'customer')->value('id'),
    'is_active' => true,
]);
        $this->actingAs($customer)->get('/orders')->assertOk();
    }

    public function test_enrolment_confirms_with_a_valid_code_and_shows_ten_recovery_codes(): void
    {
        $staff = User::factory()->create([
            'role_id' => Role::where('name', 'order_staff')->value('id'),
            'branch_id' => Branch::where('slug', 'yerer')->value('id'),
        ]);

        $this->actingAs($staff)->get('/account/security/mfa')->assertOk()->assertSee('6-digit code');
        $secret = $staff->fresh()->mfa_secret;
        $this->assertNotNull($secret);
        $this->assertNull($staff->fresh()->mfa_confirmed_at);

        $this->actingAs($staff)->post('/account/security/mfa', ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertNull($staff->fresh()->mfa_confirmed_at);

        $response = $this->actingAs($staff)->post('/account/security/mfa', ['code' => $this->totp->code($secret)]);
        $response->assertOk()->assertSee('Save these recovery codes');

        $this->assertNotNull($staff->fresh()->mfa_confirmed_at);
        $this->assertSame(10, DB::table('mfa_recovery_codes')->where('user_id', $staff->id)->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.mfa.enrolled']);
    }

    public function test_staff_cannot_turn_mfa_off(): void
    {
        [$user] = $this->userWithMfa('order_staff');

        $this->actingAs($user)->post('/account/security/mfa/disable', ['password' => self::PASSWORD, 'code' => '123456'])
            ->assertForbidden();
    }

    public function test_customer_needs_password_and_code_to_turn_mfa_off(): void
    {
        [$user, $secret] = $this->userWithMfa();

        $this->actingAs($user)->post('/account/security/mfa/disable', ['password' => 'wrong', 'code' => $this->totp->code($secret)])
            ->assertSessionHasErrors('password');
        $this->assertNotNull($user->fresh()->mfa_confirmed_at);

        $this->actingAs($user)->post('/account/security/mfa/disable', ['password' => self::PASSWORD, 'code' => $this->totp->code($secret)])
            ->assertRedirect(route('mfa.setup'));
        $this->assertNull($user->fresh()->mfa_confirmed_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.mfa.disabled']);
    }
}
