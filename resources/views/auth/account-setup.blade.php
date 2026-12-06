<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set your password | CompliTrack</title>
    <script src="{{ asset('js/tab-session.js') }}"></script>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; font: 16px/1.5 system-ui, sans-serif; color: #172554; background: #e9eef6; }
        .dialog { width: min(100%, 470px); padding: 32px; background: white; border-radius: 18px; box-shadow: 0 18px 55px #12285826; }
        .brand { font-size: 13px; font-weight: 700; letter-spacing: .08em; color: #596b8b; }
        h1 { margin: 10px 0; font-size: 27px; } p { color: #52617a; }
        label { display: block; margin: 18px 0 6px; font-weight: 600; }
        input { width: 100%; padding: 12px; border: 1px solid #a7b4c8; border-radius: 8px; font: inherit; }
        button { width: 100%; margin-top: 24px; padding: 12px; border: 0; border-radius: 8px; background: #183c75; color: white; font: inherit; font-weight: 700; cursor: pointer; }
        .error { padding: 10px 12px; border-radius: 8px; color: #991b1b; background: #fef2f2; }
    </style>
</head>
<body>
    <main class="dialog" role="dialog" aria-modal="true" aria-labelledby="setup-title">
        <div class="brand">COMPLITRACK</div>
        <h1 id="setup-title">Welcome to CompliTrack</h1>
        <p>Your account is activated. Choose a password to continue to your dashboard.</p>
        @if ($errors->any()) <p class="error" role="alert">{{ $errors->first() }}</p> @endif
        <form method="POST" action="{{ route('account.setup.password') }}">
            @csrf
            <label for="password">New password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required autofocus aria-describedby="password-hint">
            <small id="password-hint">Use at least 12 characters.</small>
            <label for="password_confirmation">Confirm new password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required>
            <button type="submit">Set password and continue</button>
        </form>
    </main>
</body>
</html>
