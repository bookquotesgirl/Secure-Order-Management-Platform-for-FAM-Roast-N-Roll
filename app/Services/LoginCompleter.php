<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The single place where a sign-in becomes a signed-in session: used after the password step
 * (users without MFA) and after the MFA step (users with MFA).
 */
class LoginCompleter
{
    public function __construct(private TokenService $tokens, private AuditLogger $audit)
    {
    }

    public function complete(User $user, Request $request, array $context = []): void
    {
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        // New session id and a brand-new token family: no fixation, no reuse of earlier tokens.
        $request->session()->regenerate();
        $pair = $this->tokens->issue($user, $request);
        $this->tokens->queueCookies($pair['access'], $pair['refresh']);

        $this->audit->record('auth.login.success', 'success', $user->id, null, null, $context);
    }
}
