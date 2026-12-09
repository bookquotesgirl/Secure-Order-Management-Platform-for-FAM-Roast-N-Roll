<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Two-factor authentication | FAM Roast N' Roll</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('css/mfa.css') }}">
</head>
<body>
<main class="mfa-card">
    <h1>Two-factor authentication</h1>

    @if (session('status'))
        <p class="mfa-notice" role="status">{{ session('status') }}</p>
    @endif

    @if ($enabled)
        <p><strong>On.</strong> Your account asks for a code from your authenticator app at every sign-in.</p>
        <p>Unused recovery codes left: {{ $remaining }}</p>

        @if ($canDisable)
            <h2>Turn off</h2>
            <form method="POST" action="{{ route('mfa.disable') }}" autocomplete="off">
                @csrf
                <label for="password">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">
                <label for="code">Authenticator or recovery code</label>
                <input id="code" name="code" type="text" required maxlength="32">
                @error('password')<p class="mfa-error" role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="mfa-button">Turn off two-factor</button>
            </form>
        @else
            <p>Staff accounts must keep two-factor authentication on.</p>
        @endif
    @else
        <ol>
            <li>Install an authenticator app (Google Authenticator, Microsoft Authenticator or Authy).</li>
            <li>
                @if ($qr)
                    Scan this QR code:
                    <div class="mfa-qr">{!! $qr !!}</div>
                    or enter the key by hand:
                @else
                    Add an account in the app and enter this key:
                @endif
                <p class="mfa-secret">{{ chunk_split($secret, 4, ' ') }}</p>
            </li>
            <li>Type the 6-digit code the app shows to confirm.</li>
        </ol>

        <form method="POST" action="{{ route('mfa.confirm') }}" autocomplete="off">
            @csrf
            <label for="code">6-digit code</label>
            <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*"
                   maxlength="7" required autofocus autocomplete="one-time-code">
            @error('code')<p class="mfa-error" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="mfa-button">Confirm and turn on</button>
        </form>
    @endif
</main>
</body>
</html>
