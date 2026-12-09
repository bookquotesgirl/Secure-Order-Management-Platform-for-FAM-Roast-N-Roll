<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TokenServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): TokenService
    {
        return app(TokenService::class);
    }

    private function request(): Request
    {
        return Request::create('/', 'GET');
    }

    public function test_only_hashes_are_stored(): void
    {
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $stored = DB::table('auth_tokens')->pluck('token_hash')->all();

        $this->assertCount(2, $stored);
        $this->assertNotContains($pair['access'], $stored);
        $this->assertNotContains($pair['refresh'], $stored);
        $this->assertContains(TokenService::hash($pair['access']), $stored);
    }

    public function test_valid_access_token_authenticates(): void
    {
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $this->assertSame($user->id, $this->service()->userFromAccess($pair['access'])?->id);
        $this->assertNull($this->service()->userFromAccess('not-a-real-token'));
    }

    public function test_access_token_expires_but_refresh_still_works(): void
    {
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $this->travel(16)->minutes();

        $this->assertNull($this->service()->userFromAccess($pair['access']));
        $this->assertNotNull($this->service()->rotate($pair['refresh'], $this->request()));
    }

    public function test_refresh_rotation_replaces_both_tokens(): void
    {
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $new = $this->service()->rotate($pair['refresh'], $this->request());

        $this->assertNotNull($new);
        $this->assertNotSame($pair['refresh'], $new['refresh']);
        $this->assertNotSame($pair['access'], $new['access']);
        $this->assertNull($this->service()->userFromAccess($pair['access']), 'old access token must be revoked');
        $this->assertNotNull($this->service()->userFromAccess($new['access']));
    }

    public function test_rotation_does_not_extend_the_absolute_lifetime(): void
    {
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());
        $original = DB::table('auth_tokens')->where('type', 'refresh')->value('expires_at');

        $this->travel(10)->minutes();
        $this->service()->rotate($pair['refresh'], $this->request());

        $latest = DB::table('auth_tokens')->where('type', 'refresh')->whereNull('revoked_at')->value('expires_at');
        $this->assertSame($original, $latest);
    }

    public function test_replaying_a_rotated_refresh_token_revokes_the_whole_family(): void
    {
        config(['tokens.reuse_grace_seconds' => 0]);
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $new = $this->service()->rotate($pair['refresh'], $this->request());
        $this->travel(5)->seconds();

        // Attacker replays the stolen, already-used refresh token.
        $this->assertNull($this->service()->rotate($pair['refresh'], $this->request()));

        // The legitimate user's newest tokens die too.
        $this->assertNull($this->service()->userFromAccess($new['access']));
        $this->assertNull($this->service()->rotate($new['refresh'], $this->request()));
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.token.reuse_detected']);
    }

    public function test_parallel_request_inside_grace_window_does_not_kill_the_session(): void
    {
        config(['tokens.reuse_grace_seconds' => 10]);
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $new = $this->service()->rotate($pair['refresh'], $this->request());
        $this->assertNull($this->service()->rotate($pair['refresh'], $this->request()));

        $this->assertNotNull($this->service()->userFromAccess($new['access']));
    }

    public function test_idle_session_is_ended(): void
    {
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $this->travel(31)->minutes();

        $this->assertNull($this->service()->userFromAccess($pair['access']));
        $this->assertNull($this->service()->rotate($pair['refresh'], $this->request()));
    }

    public function test_absolute_lifetime_ends_the_session(): void
    {
        config(['tokens.idle_minutes' => 100000]);
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $this->travel(481)->minutes();

        $this->assertNull($this->service()->rotate($pair['refresh'], $this->request()));
    }

    public function test_deactivated_user_loses_access(): void
    {
        $user = User::factory()->create();
        $pair = $this->service()->issue($user, $this->request());

        $user->forceFill(['is_active' => false])->save();

        $this->assertNull($this->service()->userFromAccess($pair['access']));
    }

    public function test_revoke_all_for_user(): void
    {
        $user = User::factory()->create();
        $a = $this->service()->issue($user, $this->request());
        $b = $this->service()->issue($user, $this->request());

        $this->service()->revokeAllForUser($user->id, 'password_changed');

        $this->assertNull($this->service()->userFromAccess($a['access']));
        $this->assertNull($this->service()->userFromAccess($b['access']));
    }
}
