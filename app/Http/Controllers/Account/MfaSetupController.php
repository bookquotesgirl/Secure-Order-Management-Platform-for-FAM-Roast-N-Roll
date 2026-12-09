<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\RecoveryCodeService;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MfaSetupController extends Controller
{
    public function show(Request $request, TotpService $totp, RecoveryCodeService $recovery): View
    {
        $user = $request->user();

        if ($user->hasMfa()) {
            return view('account.mfa-setup', [
                'enabled' => true,
                'remaining' => $recovery->remaining($user),
                'canDisable' => $user->role?->name === 'customer', // staff roles must keep MFA on
            ]);
        }

        // The secret is stored (encrypted) but inactive until the user proves their app works.
        if (! $user->mfa_secret) {
            $user->forceFill(['mfa_secret' => $totp->generateSecret()])->save();
        }

        $uri = $totp->otpauthUri($user->email, $user->mfa_secret, config('app.name', 'FAM Roast N Roll'));

        return view('account.mfa-setup', [
            'enabled' => false,
            'secret' => $user->mfa_secret,
            'uri' => $uri,
            'qr' => $this->qrSvg($uri),
        ]);
    }

    public function confirm(Request $request, TotpService $totp, RecoveryCodeService $recovery, AuditLogger $audit): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasMfa() || ! $user->mfa_secret) {
            return redirect()->route('mfa.setup');
        }

        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\s*\d{3}\s?\d{3}\s*$/']]);

        if (! $totp->verify($user->id, $user->mfa_secret, $data['code'])) {
            $audit->record('auth.mfa.enroll_failed', 'failure', $user->id);

            throw ValidationException::withMessages(['code' => 'That code is not valid. Check the time on your phone and try again.']);
        }

        $user->forceFill(['mfa_confirmed_at' => now()])->save();
        $codes = $recovery->generate($user);
        $audit->record('auth.mfa.enrolled', 'success', $user->id, 'user', $user->id);

        // Rendered directly (not redirected) so the plain codes are never stored in a session or log.
        return view('account.mfa-recovery-codes', ['codes' => $codes]);
    }

    /** Customers may turn MFA off, but only with their password AND a valid code. */
    public function disable(Request $request, TotpService $totp, RecoveryCodeService $recovery, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->hasMfa() && $user->role?->name === 'customer', 403);

        $data = $request->validate([
            'password' => ['required', 'string', 'max:1024'],
            'code' => ['required', 'string', 'max:32'],
        ]);

        $valid = Hash::check($data['password'], $user->password)
            && ($totp->verify($user->id, (string) $user->mfa_secret, $data['code']) || $recovery->consume($user, $data['code']));

        if (! $valid) {
            $audit->record('auth.mfa.disable_failed', 'failure', $user->id);

            throw ValidationException::withMessages(['password' => 'Password or code is not correct.']);
        }

        $user->forceFill(['mfa_secret' => null, 'mfa_confirmed_at' => null])->save();
        $recovery->deleteAll($user);
        $audit->record('auth.mfa.disabled', 'success', $user->id, 'user', $user->id);

        return redirect()->route('mfa.setup')->with('status', 'Two-factor authentication is now off.');
    }

    /** Optional QR code. Needs `composer require bacon/qr-code`; without it the page shows the key to type in. */
    private function qrSvg(string $uri): ?string
    {
        if (! class_exists(\BaconQrCode\Writer::class)) {
            return null;
        }

        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200, 1),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $svg = (new \BaconQrCode\Writer($renderer))->writeString($uri);

        return preg_replace('/^<\?xml.*?\?>\s*/', '', $svg);
    }
}
