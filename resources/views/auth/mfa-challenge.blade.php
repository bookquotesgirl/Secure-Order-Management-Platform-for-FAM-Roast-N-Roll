<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Two-factor sign-in | FAM Roast N' Roll</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('css/mfa.css') }}">
</head>
<body>
<main class="mfa-card">
    <h1>Two-factor sign-in</h1>
    <p>Enter the 6-digit code from your authenticator app. Lost your phone? Use one of your recovery codes instead.</p>

    <form method="POST" action="{{ route('mfa.verify') }}" autocomplete="off">
        @csrf
        <label for="code">Code</label>
        <input id="code" name="code" type="text" inputmode="text" autocomplete="one-time-code"
               maxlength="32" required autofocus>
        @error('code')<p class="mfa-error" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="mfa-button">Verify and sign in</button>
    </form>

    <p><a href="{{ route('login') }}">Back to sign in</a></p>
</main>
</body>
</html>
