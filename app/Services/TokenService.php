<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Opaque access + refresh tokens (requirement 1.4).
 *
 * - Raw tokens are 256-bit random values that exist only in the user's HttpOnly cookie.
 *   The database stores SHA-256 hashes, so a database leak does not yield usable tokens.
 * - Every login starts a "family". Using a refresh token revokes it and issues a new pair in
 *   the same family (rotation). Replaying an already-rotated refresh token revokes the whole
 *   family (theft detection) and writes an audit event.
 * - Absolute lifetime: a rotated refresh token keeps the original expiry.
 * - Idle timeout: a family with no activity for idle_minutes is revoked.
 */
class TokenService
{
    private ?string $failure = null;

    public function __construct(private AuditLogger $audit)
    {
    }

    public static function hash(string $raw): string
    {
        return hash('sha256', $raw);
    }

    /** @return array{access: string, refresh: string, family: string} */
    public function issue(User $user, Request $request, ?string $family = null, ?Carbon $refreshExpiresAt = null): array
    {
        $family ??= (string) Str::uuid();
        $access = bin2hex(random_bytes(32));
        $refresh = bin2hex(random_bytes(32));
        $now = now();

        $meta = [
            'user_id' => $user->id,
            'family_id' => $family,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ];

        DB::table('auth_tokens')->insert([
            $meta + [
                'type' => 'access',
                'token_hash' => self::hash($access),
                'expires_at' => $now->copy()->addMinutes((int) config('tokens.access_ttl_minutes'))->toDateTimeString(),
            ],
            $meta + [
                'type' => 'refresh',
                'token_hash' => self::hash($refresh),
                'expires_at' => ($refreshExpiresAt ?? $now->copy()->addMinutes((int) config('tokens.refresh_ttl_minutes')))->toDateTimeString(),
            ],
        ]);

        return ['access' => $access, 'refresh' => $refresh, 'family' => $family];
    }

    /** Called by the cookie guard on every request. Memoised per request. */
    public function userFromRequest(Request $request): ?User
    {
        if ($request->attributes->has('fam.user')) {
            return $request->attributes->get('fam.user');
        }

        $user = $this->resolve($request);
        $request->attributes->set('fam.user', $user);

        return $user;
    }

    private function resolve(Request $request): ?User
    {
        $access = $request->cookie(config('tokens.cookie_access'));
        if (is_string($access) && $access !== '') {
            $user = $this->userFromAccess($access);
            if ($user) {
                return $user;
            }
        }

        $refresh = $request->cookie(config('tokens.cookie_refresh'));
        if (is_string($refresh) && $refresh !== '') {
            $this->failure = null;
            $result = $this->rotate($refresh, $request);

            if ($result) {
                $this->queueCookies($result['access'], $result['refresh']);

                return $result['user'];
            }

            // Drop stale cookies, except when a parallel request just rotated them: forgetting
            // here could delete the fresh cookies that the winning response is setting.
            if ($this->failure !== 'grace') {
                $this->forgetCookies();
            }
        }

        return null;
    }

    public function userFromAccess(string $raw): ?User
    {
        $row = DB::table('auth_tokens')->where('token_hash', self::hash($raw))->where('type', 'access')->first();

        if (! $row || $row->revoked_at !== null || Carbon::parse($row->expires_at)->isPast()) {
            return null;
        }

        $user = User::find($row->user_id);
        if (! $user || ! $user->is_active) {
            $this->revokeFamily($row->family_id, 'inactive');

            return null;
        }

        $lastActive = Carbon::parse($row->last_used_at ?? $row->created_at);
        if ($lastActive->lt(now()->subMinutes((int) config('tokens.idle_minutes')))) {
            $this->revokeFamily($row->family_id, 'idle_timeout');
            $this->audit->record('auth.session.idle_timeout', 'denied', $user->id);

            return null;
        }

        if ($lastActive->lt(now()->subMinute())) {
            DB::table('auth_tokens')->where('id', $row->id)->update(['last_used_at' => now()->toDateTimeString()]);
        }

        return $user;
    }

    /** @return array{user: User, access: string, refresh: string}|null */
    public function rotate(string $rawRefresh, Request $request): ?array
    {
        return DB::transaction(function () use ($rawRefresh, $request) {
            $row = DB::table('auth_tokens')
                ->where('token_hash', self::hash($rawRefresh))
                ->where('type', 'refresh')
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return null;
            }

            if ($row->revoked_at !== null) {
                $recent = Carbon::parse($row->revoked_at)->gt(now()->subSeconds((int) config('tokens.reuse_grace_seconds')));

                if ($row->revoked_reason === 'rotated' && $recent) {
                    $this->failure = 'grace';          // parallel request, not theft
                } elseif ($row->revoked_reason === 'rotated') {
                    $this->revokeFamily($row->family_id, 'reuse_detected');
                    $this->audit->record('auth.token.reuse_detected', 'denied', $row->user_id, 'auth_token_family', null, [
                        'family' => $row->family_id,
                    ]);
                }

                return null;
            }

            if (Carbon::parse($row->expires_at)->isPast()) {
                $this->revokeFamily($row->family_id, 'expired');

                return null;
            }

            $user = User::find($row->user_id);
            if (! $user || ! $user->is_active) {
                $this->revokeFamily($row->family_id, 'inactive');

                return null;
            }

            $lastActivity = DB::table('auth_tokens')
                ->where('family_id', $row->family_id)
                ->selectRaw('MAX(COALESCE(last_used_at, created_at)) as t')
                ->value('t');

            if (Carbon::parse($lastActivity)->lt(now()->subMinutes((int) config('tokens.idle_minutes')))) {
                $this->revokeFamily($row->family_id, 'idle_timeout');
                $this->audit->record('auth.session.idle_timeout', 'denied', $user->id);

                return null;
            }

            DB::table('auth_tokens')->where('family_id', $row->family_id)->whereNull('revoked_at')->update([
                'revoked_at' => now()->toDateTimeString(),
                'revoked_reason' => 'rotated',
            ]);

            $pair = $this->issue($user, $request, $row->family_id, Carbon::parse($row->expires_at));
            $this->audit->record('auth.token.rotated', 'success', $user->id);

            return ['user' => $user, 'access' => $pair['access'], 'refresh' => $pair['refresh']];
        });
    }

    public function revokeFamily(string $family, string $reason): void
    {
        DB::table('auth_tokens')->where('family_id', $family)->whereNull('revoked_at')->update([
            'revoked_at' => now()->toDateTimeString(),
            'revoked_reason' => $reason,
        ]);
    }

    /** Use after a password change, MFA reset, deactivation or role change. */
    public function revokeAllForUser(int $userId, string $reason): void
    {
        DB::table('auth_tokens')->where('user_id', $userId)->whereNull('revoked_at')->update([
            'revoked_at' => now()->toDateTimeString(),
            'revoked_reason' => $reason,
        ]);
    }

    public function logout(Request $request): void
    {
        foreach (['cookie_access', 'cookie_refresh'] as $name) {
            $raw = $request->cookie(config("tokens.$name"));
            if (is_string($raw) && $raw !== '') {
                $family = DB::table('auth_tokens')->where('token_hash', self::hash($raw))->value('family_id');
                if ($family) {
                    $this->revokeFamily($family, 'logout');
                }
            }
        }

        $this->forgetCookies();
    }

    public function queueCookies(string $access, string $refresh): void
    {
        // Secure follows SESSION_SECURE_COOKIE (set true once HTTPS is on); otherwise the request scheme.
        $secure = config('session.secure') ?? request()->isSecure();

        Cookie::queue(Cookie::make(
            config('tokens.cookie_access'), $access, (int) config('tokens.access_ttl_minutes'),
            '/', null, (bool) $secure, true, false, 'lax'
        ));
        Cookie::queue(Cookie::make(
            config('tokens.cookie_refresh'), $refresh, (int) config('tokens.refresh_ttl_minutes'),
            '/', null, (bool) $secure, true, false, 'lax'
        ));
    }

    public function forgetCookies(): void
    {
        Cookie::queue(Cookie::forget(config('tokens.cookie_access')));
        Cookie::queue(Cookie::forget(config('tokens.cookie_refresh')));
    }
}
