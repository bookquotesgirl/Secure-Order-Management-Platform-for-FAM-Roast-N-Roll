<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LoginCompleter;
use App\Services\RecoveryCodeService;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Step two of sign-in: authenticator code or one-time recovery code. */
class MfaChallengeController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function show(Request $request): View|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login')->withErrors(['email' => 'Please sign in first.']);
        }

        return view('auth.mfa-challenge');
    }

    public function verify(
        Request $request,
        TotpService $totp,
        RecoveryCodeService $recovery,
        LoginCompleter $login,
        AuditLogger $audit
    ): RedirectResponse {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in expired. Please sign in again.']);
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $key = 'mfa|'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $request->session()->forget('mfa_pending');
            $audit->record('auth.mfa.throttled', 'denied', $user->id);

            return redirect()->route('login')->withErrors(['email' => 'Too many attempts. Please try again later.']);
        }

        $ok = $totp->verify($user->id, (string) $user->mfa_secret, $data['code']);
        $usedRecovery = false;

        if (! $ok) {
            $ok = $usedRecovery = $recovery->consume($user, $data['code']);
        }

        if (! $ok) {
            RateLimiter::hit($key, 900);
            $audit->record('auth.mfa.failed', 'failure', $user->id);

            // Too many wrong codes: lock the account, same policy as wrong passwords.
            if (RateLimiter::attempts($key) >= self::MAX_ATTEMPTS) {
                $user->forceFill(['locked_until' => now()->addMinutes(15)])->save();
                $request->session()->forget('mfa_pending');
                $audit->record('auth.account.locked', 'denied', $user->id, 'user', $user->id, ['reason' => 'mfa_failures']);

                return redirect()->route('login')->withErrors(['email' => 'Too many attempts. Please try again later.']);
            }

            throw ValidationException::withMessages(['code' => 'That code is not valid.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget('mfa_pending');

        $login->complete($user, $request, ['mfa' => $usedRecovery ? 'recovery_code' : 'totp']);

        if ($usedRecovery) {
            $audit->record('auth.mfa.recovery_used', 'success', $user->id, null, null, [
                'remaining' => $recovery->remaining($user),
            ]);
        }

        return redirect()->intended('/')->with('status', 'Welcome back!');
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('mfa_pending');

        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget('mfa_pending');

            return null;
        }

        $user = User::find($pending['user_id'] ?? 0);

        return $user && $user->is_active && $user->hasMfa() ? $user : null;
    }
}
