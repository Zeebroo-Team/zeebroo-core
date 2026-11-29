<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
@include('partials.tag-manager-head')
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Delete your account - {{ config('app.name') }}</title>
<meta name="description" content="How to delete your {{ config('app.name') }} account and data, including from the {{ config('app.name') }} mobile app.">
<style>
:root {
  --bg: #F6F6F7; --card: #FFFFFF; --text: #111111; --muted: #555555; --faint: #8A8A8A;
  --border: #E6E6E6; --accent: #B47121; --danger: #DC2626; --danger-bg: #FEF2F2;
  --ok: #15803D; --ok-bg: #F0FDF4;
}
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #0E0E0F; --card: #18181A; --text: #F0F0F0; --muted: #B0B0B0; --faint: #7A7A7A;
    --border: #2A2A2D; --accent: #D08A35; --danger: #F87171; --danger-bg: #2A1414;
    --ok: #4ADE80; --ok-bg: #0F2417;
  }
}
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.6 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
.wrap { max-width: 720px; margin: 0 auto; padding: 40px 16px 64px; }
.brand { display: flex; align-items: center; gap: 10px; color: var(--text); text-decoration: none; font-weight: 700; margin-bottom: 28px; }
.brand img { width: 36px; height: 36px; border-radius: 9px; }
h1 { font-size: 28px; line-height: 1.25; margin: 0 0 10px; }
h2 { font-size: 17px; margin: 0 0 12px; }
p { margin: 0 0 12px; color: var(--muted); }
.card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 22px; margin-top: 18px; }
ol, ul { margin: 0; padding-left: 20px; color: var(--muted); }
li { margin: 6px 0; }
li strong { color: var(--text); }
table { width: 100%; border-collapse: collapse; font-size: 14px; }
th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--border); vertical-align: top; }
th { color: var(--faint); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
td:last-child { white-space: nowrap; color: var(--text); font-weight: 600; }
label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 6px; }
input[type=email] { width: 100%; padding: 12px 14px; font-size: 15px; border: 1px solid var(--border); border-radius: 10px; background: var(--bg); color: var(--text); }
input[type=email]:focus { outline: 2px solid var(--accent); outline-offset: 1px; }
.btn { display: inline-flex; align-items: center; justify-content: center; min-height: 46px; padding: 0 20px; border-radius: 10px; font-size: 15px; font-weight: 700; text-decoration: none; border: 0; cursor: pointer; }
.btn-danger { background: var(--danger); color: #fff; margin-top: 14px; }
.btn-primary { background: var(--accent); color: #fff; }
.alert { border-radius: 10px; padding: 12px 14px; font-size: 14px; margin-bottom: 14px; }
.alert-error { background: var(--danger-bg); color: var(--danger); }
.alert-ok { background: var(--ok-bg); color: var(--ok); }
.signed-in { font-size: 14px; color: var(--muted); margin-bottom: 14px; }
.foot { margin-top: 28px; font-size: 13px; color: var(--faint); }
.foot a { color: var(--accent); }
</style>
</head>
<body>
@include('partials.tag-manager-body')
<div class="wrap">
  <a class="brand" href="{{ url('/') }}">
    <img src="{{ asset('favicons/android-chrome-192x192.png') }}" alt="">
    <span>{{ config('app.name') }}</span>
  </a>

  <h1>Delete your {{ config('app.name') }} account</h1>
  <p>One {{ config('app.name') }} account is used for the website, the desktop POS and the {{ config('app.name') }} mobile app. Deleting it removes your access everywhere and deletes your data as described below.</p>

  @if (session('account_deleted'))
    <div class="card">
      <div class="alert alert-ok">Your account has been closed. You have been signed out on every device, and your data will be permanently deleted within 30 days (business records within 90 days).</div>
      <p>Changed your mind? Email <a href="mailto:support@zeebroo.com">support@zeebroo.com</a> from the account's email address before then.</p>
    </div>
  @endif

  <div class="card">
    <h2>How to delete your account</h2>
    <ol>
      <li><strong>In the mobile app:</strong> open the menu, tap your name to open My Profile, then tap <strong>Delete my account</strong> and enter your password.</li>
      <li><strong>On this page:</strong> sign in, then confirm below with your email address.</li>
      <li><strong>By email:</strong> write to <a href="mailto:support@zeebroo.com">support@zeebroo.com</a> from the account's email address.</li>
    </ol>
  </div>

  <div class="card">
    <h2>What happens</h2>
    <p>Straight away you are signed out on every device, the account can no longer be used, and any subscription stops renewing. Then:</p>
    <table>
      <thead><tr><th>Data</th><th>Deleted</th></tr></thead>
      <tbody>
        <tr><td>Profile and sign-in details (name, email, password, photo)</td><td>Within 30 days</td></tr>
        <tr><td>Business data (products, sales, customers, expenses, staff, files)</td><td>Within 90 days</td></tr>
        <tr><td>Activity logs</td><td>Within 12 months</td></tr>
        <tr><td>Payment and invoice records</td><td>Kept only where tax or accounting law requires</td></tr>
      </tbody>
    </table>
    <p style="margin-top:12px;">Staff you invited to your business lose access when the business is deleted. See our <a href="{{ route('privacy-policy') }}" style="color:var(--accent);">Privacy Policy</a> for details.</p>
  </div>

  @unless (session('account_deleted'))
    <div class="card" id="confirm">
      <h2>Delete my account</h2>
      @if (! $user)
        <p>Sign in to the account you want to delete, and you will come back to this page to confirm.</p>
        <a class="btn btn-primary" href="{{ route('login') }}">Sign in to continue</a>
      @elseif ($blockedReason)
        <div class="alert alert-error">{{ $blockedReason }}</div>
      @else
        <div class="signed-in">Signed in as <strong>{{ $user->email }}</strong></div>
        @if ($errors->any())
          <div class="alert alert-error">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('account-deletion.request') }}">
          @csrf
          <label for="confirm_email">Type your email address to confirm</label>
          <input type="email" id="confirm_email" name="confirm_email" autocomplete="off" required placeholder="{{ $user->email }}">
          <button type="submit" class="btn btn-danger">Permanently delete my account</button>
        </form>
      @endif
    </div>
  @endunless

  <div class="foot">Questions? <a href="mailto:support@zeebroo.com">support@zeebroo.com</a></div>
</div>
</body>
</html>
