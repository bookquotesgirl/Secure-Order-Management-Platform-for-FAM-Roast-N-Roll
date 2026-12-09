<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recovery codes | FAM Roast N' Roll</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('css/mfa.css') }}">
</head>
<body>
<main class="mfa-card">
    <h1>Two-factor is on</h1>
    <p><strong>Save these recovery codes now.</strong> Each works once if you lose your phone.
       They are shown only this one time and cannot be shown again.</p>

    <ul class="mfa-codes">
        @foreach ($codes as $code)
            <li>{{ $code }}</li>
        @endforeach
    </ul>

    <p><a href="{{ url('/') }}">I have saved them. Continue</a></p>
</main>
</body>
</html>
