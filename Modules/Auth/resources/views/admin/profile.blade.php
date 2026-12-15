@extends('theme::layouts.app', ['title' => 'My profile', 'heading' => 'My profile'])

@section('content')
<style>
.ap-wrap{max-width:640px;margin:0 auto;}
.ap-header{display:flex;align-items:center;gap:16px;margin-bottom:20px;}
.ap-avatar{width:56px;height:56px;border-radius:50%;background:color-mix(in srgb,var(--primary) 14%,transparent);
    display:grid;place-items:center;font-size:22px;font-weight:700;color:var(--primary);flex-shrink:0;}
.ap-name{margin:0;font-size:21px;font-weight:800;letter-spacing:-.02em;}
.ap-email{margin:3px 0 0;font-size:13px;color:var(--muted);}
.ap-msg{display:flex;align-items:center;gap:8px;margin:0 0 16px;padding:10px 14px;border-radius:10px;font-size:13px;
    background:color-mix(in srgb,#22c55e 8%,var(--card));border:1px solid color-mix(in srgb,#22c55e 30%,var(--border));}
.ap-card{border:1px solid var(--border);border-radius:14px;background:var(--card);padding:20px 22px;margin-bottom:16px;}
.ap-card-title{margin:0 0 4px;font-size:14px;font-weight:800;display:flex;align-items:center;gap:8px;}
.ap-card-sub{margin:0 0 16px;font-size:12px;color:var(--muted);}
.ap-grid{display:grid;gap:12px;}
.ap-field{display:grid;gap:5px;}
.ap-field label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);}
.ap-field input{width:100%;padding:9px 12px;border:1px solid var(--border);border-radius:9px;background:var(--card);color:var(--text);font-size:13px;font-family:inherit;box-sizing:border-box;}
.ap-field input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--primary) 15%,transparent);}
.ap-field input.is-invalid{border-color:#ef4444;}
.ap-hint{margin:0;font-size:11.5px;color:var(--muted);}
.ap-err{margin:0;font-size:11.5px;color:#dc2626;}
.ap-pw{position:relative;}
.ap-pw input{padding-right:40px;}
.ap-pw-toggle{position:absolute;top:50%;right:6px;transform:translateY(-50%);width:28px;height:28px;border:none;background:transparent;color:var(--muted);cursor:pointer;border-radius:6px;}
.ap-pw-toggle:hover{color:var(--text);}
.ap-current[hidden]{display:none !important;}
.ap-footer{display:flex;justify-content:flex-end;}
.ap-save{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border-radius:10px;border:1px solid var(--primary);
    background:var(--primary);color:#fff;font-size:13px;font-weight:700;font-family:inherit;cursor:pointer;}
.ap-save:hover{filter:brightness(.95);}
.ap-save:disabled{opacity:.6;cursor:wait;}
</style>

<div class="ap-wrap">
    <div class="ap-header">
        <div class="ap-avatar">{{ strtoupper(substr($user->name ?: '?', 0, 1)) }}</div>
        <div>
            <h1 class="ap-name">{{ $user->name }}</h1>
            <p class="ap-email">{{ $user->email }}</p>
        </div>
    </div>

    @if(session('status'))
        <div class="ap-msg"><i class="fa fa-circle-check" style="color:#22c55e;"></i> {{ session('status') }}</div>
    @endif

    @php
        // Ask for the current password up front when the last attempt needed it.
        $needCurrent = $errors->has('current_password')
            || ($errors->any() && (filled(old('password')) || strcasecmp((string) old('email', $user->email), (string) $user->email) !== 0));
    @endphp

    <form method="POST" action="{{ route('admin.profile.update') }}" id="ap-form" autocomplete="off">
        @csrf
        @method('PUT')

        <div class="ap-card">
            <h2 class="ap-card-title"><i class="fa fa-user" style="color:var(--primary);"></i> Account details</h2>
            <p class="ap-card-sub">Your name and the email you sign in with.</p>
            <div class="ap-grid">
                <div class="ap-field">
                    <label for="ap-name">Name</label>
                    <input type="text" id="ap-name" name="name" required maxlength="255"
                           value="{{ old('name', $user->name) }}" @class(['is-invalid' => $errors->has('name')])>
                    @error('name')<p class="ap-err">{{ $message }}</p>@enderror
                </div>
                <div class="ap-field">
                    <label for="ap-email">Email (used to sign in)</label>
                    <input type="email" id="ap-email" name="email" required maxlength="255"
                           value="{{ old('email', $user->email) }}" data-original="{{ $user->email }}" @class(['is-invalid' => $errors->has('email')])>
                    @error('email')<p class="ap-err">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="ap-card">
            <h2 class="ap-card-title"><i class="fa fa-lock" style="color:var(--primary);"></i> Change password</h2>
            <p class="ap-card-sub">Leave blank to keep your current password.</p>
            <div class="ap-grid">
                <div class="ap-field">
                    <label for="ap-password">New password</label>
                    <div class="ap-pw">
                        <input type="password" id="ap-password" name="password" minlength="8" autocomplete="new-password" @class(['is-invalid' => $errors->has('password')])>
                        <button type="button" class="ap-pw-toggle" data-pw-toggle="ap-password" aria-label="Show password"><i class="fa fa-eye"></i></button>
                    </div>
                    @error('password')<p class="ap-err">{{ $message }}</p>@else<p class="ap-hint">At least 8 characters.</p>@enderror
                </div>
                <div class="ap-field">
                    <label for="ap-password-confirm">Confirm new password</label>
                    <div class="ap-pw">
                        <input type="password" id="ap-password-confirm" name="password_confirmation" minlength="8" autocomplete="new-password">
                        <button type="button" class="ap-pw-toggle" data-pw-toggle="ap-password-confirm" aria-label="Show password"><i class="fa fa-eye"></i></button>
                    </div>
                </div>
            </div>
        </div>

        <div class="ap-card ap-current" id="ap-current-card" @if(! $needCurrent) hidden @endif>
            <h2 class="ap-card-title"><i class="fa fa-shield-halved" style="color:var(--primary);"></i> Confirm it's you</h2>
            <p class="ap-card-sub">Enter your current password to change your email or password.</p>
            <div class="ap-field">
                <label for="ap-current">Current password</label>
                <div class="ap-pw">
                    <input type="password" id="ap-current" name="current_password" autocomplete="current-password" @class(['is-invalid' => $errors->has('current_password')])>
                    <button type="button" class="ap-pw-toggle" data-pw-toggle="ap-current" aria-label="Show password"><i class="fa fa-eye"></i></button>
                </div>
                @error('current_password')<p class="ap-err">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="ap-footer">
            <button type="submit" class="ap-save" id="ap-save"><i class="fa fa-floppy-disk"></i> Save changes</button>
        </div>
    </form>
</div>

<script>
(function () {
    var form = document.getElementById('ap-form');
    var email = document.getElementById('ap-email');
    var pw = document.getElementById('ap-password');
    var pw2 = document.getElementById('ap-password-confirm');
    var currentCard = document.getElementById('ap-current-card');
    var current = document.getElementById('ap-current');
    var saveBtn = document.getElementById('ap-save');

    // Show the current-password box only when the email or password is being changed.
    function syncCurrent() {
        var emailChanged = email.value.trim().toLowerCase() !== (email.getAttribute('data-original') || '').toLowerCase();
        var need = emailChanged || pw.value.length > 0;
        if (need) currentCard.hidden = false;
        current.required = need;
    }

    function checkMatch() {
        pw2.setCustomValidity(pw.value && pw.value !== pw2.value ? 'Passwords do not match.' : '');
    }

    email.addEventListener('input', syncCurrent);
    pw.addEventListener('input', function () { syncCurrent(); checkMatch(); });
    pw2.addEventListener('input', checkMatch);
    syncCurrent();

    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-pw-toggle'));
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '<i class="fa fa-eye-slash"></i>' : '<i class="fa fa-eye"></i>';
        });
    });

    form.addEventListener('submit', function () {
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving...';
    });
})();
</script>
@endsection
