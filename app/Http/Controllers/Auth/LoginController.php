<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LoginCompleter;
use App\Services\TokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_MINUTES = 15;
    private const MFA_WINDOW_MINUTES = 5;

    public function store(Request $request, LoginCompleter $login, AuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $email = Str::lower($credentials['email']);
        $key = $email.'|'.$request->ip();

        // One message for every failure so responses never reveal which emails exist or are locked.
        $generic = 'The provided credentials are incorrect, or the account is temporarily locked.';

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $audit->record('auth.login.throttled', 'denied', null, null, null, ['email' => $email]);

            throw ValidationException::withMessages([
                'email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $user = User::where('email', $email)->first();

        // A lock that has run out is cleared so one fresh mistake does not re-lock the account.
        if ($user && $user->locked_until && $user->locked_until->isPast()) {
            $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
        }
        $locked = $user && $user->locked_until && $user->locked_until->isFuture();

        // Always run one password hash check, so timing does not reveal whether the account exists.
        $passwordOk = Hash::check($credentials['password'], $user?->password ?? self::dummyHash()) && $user !== null;

        if ($locked) {
            RateLimiter::hit($key, 900);
            $audit->record('auth.login.blocked_locked', 'denied', $user->id);

            throw ValidationException::withMessages(['email' => $generic]);
        }

        if (! $passwordOk) {
            RateLimiter::hit($key, 900);

            if ($user) {
                $attempts = $user->failed_login_attempts + 1;
                $changes = ['failed_login_attempts' => $attempts];

                if ($attempts >= self::MAX_ATTEMPTS) {
                    $changes['locked_until'] = now()->addMinutes(self::LOCK_MINUTES);
                }

                // forceFill: these columns are deliberately not mass-assignable.
                $user->forceFill($changes)->save();

                if ($attempts >= self::MAX_ATTEMPTS) {
                    $audit->record('auth.account.locked', 'denied', $user->id, 'user', $user->id, ['minutes' => self::LOCK_MINUTES]);
                }
            }

            $audit->record('auth.login.failed', 'failure', $user?->id, null, null, ['email' => $email]);

            throw ValidationException::withMessages(['email' => $generic]);
        }

        if (! $user->is_active) {
            $audit->record('auth.login.denied_inactive', 'denied', $user->id);

            throw ValidationException::withMessages(['email' => $generic]);
        }

        RateLimiter::clear($key);

        // Second factor: no tokens are issued until the code is verified.
        if ($user->hasMfa()) {
            $request->session()->regenerate();
            $request->session()->put('mfa_pending', [
                'user_id' => $user->id,
                'expires' => now()->addMinutes(self::MFA_WINDOW_MINUTES)->timestamp,
            ]);
            $audit->record('auth.login.mfa_required', 'success', $user->id);

            return redirect()->route('mfa.challenge');
        }

        $login->complete($user, $request, ['mfa' => 'none']);

        return redirect()->intended('/')->with('status', 'Welcome back!');
    }

    public function destroy(Request $request, TokenService $tokens, AuditLogger $audit): RedirectResponse
    {
        $userId = $request->user()?->id;

        $tokens->logout($request);
        $audit->record('auth.logout', 'success', $userId);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('status', 'You have been signed out.');
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(24));
    }
}
