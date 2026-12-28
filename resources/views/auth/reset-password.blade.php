<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset Password · TPMS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Public Sans', system-ui, sans-serif; }
        .in{width:100%;box-sizing:border-box;height:44px;border:1px solid #c9ced8;border-radius:4px;padding:0 12px;font:inherit;background:#eef3fb}
        .lb{display:block;font-size:14px;font-weight:600;margin:20px 0 6px}
        .bt{height:44px;border:0;border-radius:4px;padding:0 24px;font:inherit;font-weight:600;color:#fff;cursor:pointer;background:#0f7a6b}
        .rd{display:flex;align-items:center;gap:6px;font-size:14px}
        a{color:#0f6f61}a:hover{color:#0a4d43}
    </style>
</head>
<body>
<div style="display:flex;min-height:100vh;background:#fff">
    <div style="flex:1;background:#3f4550;color:#fff;display:flex;flex-direction:column;justify-content:space-between;padding:64px">
        <div style="display:flex;align-items:center;gap:16px">
            <div style="font-weight:700;font-size:20px;letter-spacing:.04em">UNIVERSITY TPMS</div>
        </div>
        <div>
            <h1 style="margin:0 0 16px;font-size:44px;line-height:1.15">Training &amp; Placement<br>Management System</h1>
            <p style="margin:0;max-width:480px;font-size:18px;line-height:1.5;color:#d5d9e0">Choose a strong new password. All existing sessions and API tokens will be signed out after the change.</p>
        </div>
        <div style="font-size:14px;color:#d5d9e0">&copy; 2026 University TPMS</div>
    </div>
    <div style="width:520px;box-sizing:border-box;padding:96px 64px;max-width:100%;overflow-y:auto">
        <h2 style="margin:0 0 8px;font-size:28px">Reset password</h2>
        <p style="margin:0 0 20px;color:#4b5563;font-size:15px;line-height:1.5">Use at least 10 characters with uppercase, lowercase, and a number.</p>

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <label class="lb" for="email">Institutional email</label>
            <input class="in" id="email" type="email" name="email" required autocomplete="email" value="{{ old('email', $email) }}">

            <label class="lb" for="password">New password</label>
            <input class="in" id="password" type="password" name="password" required autocomplete="new-password" minlength="10">

            <label class="lb" for="password_confirmation">Confirm new password</label>
            <input class="in" id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" minlength="10">

            <label class="rd" style="margin-top:12px;cursor:pointer">
                <input type="checkbox" id="showResetPassword"> Show passwords
            </label>

            @if ($errors->any())
                <div style="margin-top:16px;background:#fee2e2;color:#991b1b;border-radius:4px;padding:12px;font-size:14px">
                    <ul style="margin:0;padding-left:20px">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div style="margin-top:24px">
                <button type="submit" class="bt">Reset password</button>
            </div>
        </form>

        <p style="margin:28px 0 0;font-size:15px"><a href="{{ route('login') }}">&larr; Back to sign in</a></p>
    </div>
</div>
<script nonce="{{ Vite::cspNonce() }}">
    function toggleResetPassword() {
        const show = document.getElementById('showResetPassword').checked;
        document.getElementById('password').type = show ? 'text' : 'password';
        document.getElementById('password_confirmation').type = show ? 'text' : 'password';
    }
    document.getElementById('showResetPassword').addEventListener('click', toggleResetPassword);
</script>
</body>
</html>
