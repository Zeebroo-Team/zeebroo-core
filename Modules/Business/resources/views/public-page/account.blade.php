@php
    // Customer account window (#account): sign in / create account for visitors,
    // profile / password / complaints for a signed-in customer. Opened by the header
    // button; forms post to PublicCustomerController and come back here on the same tab.
    // Its look is the `account` part (BusinessPublicPage::PARTS): classic, minimal, soft,
    // material, split, fashion, glass, midnight or fullscreen.
    // $acctPreview: the editor's style preview - shown open, with no session (no old input or CSRF).
    $acctPreview = $acctPreview ?? false;
    $errs = ($acctPreview ? new \Illuminate\Support\ViewErrorBag : ($errors ?? new \Illuminate\Support\ViewErrorBag))->getBag('acct');
    $me   = $customer;
    $tabs = $me
        ? ['profile' => ['fa-user', 'Profile'], 'password' => ['fa-key', 'Password'], 'complaints' => ['fa-comment-dots', 'Complaints']]
        : ['login' => ['fa-right-to-bracket', 'Sign in'], 'register' => ['fa-user-plus', 'Create account']];
    $tab  = $account['tab'] ?? null;
    $tab  = isset($tabs[$tab]) ? $tab : array_key_first($tabs);
    $ok   = $account['ok'] ?? null;
    $complaints = $account['complaints'] ?? collect();
    $r    = fn (string $name) => route('business.public-page.account.' . $name, ['slug' => $page->slug]);
    $err  = fn (string $field) => $errs->first($field);
    $old  = fn (string $field) => $acctPreview ? '' : old($field);
    $csrf = $acctPreview ? '' : csrf_field();
    $statusCls = ['new' => 'st-new', 'in_progress' => 'st-prog', 'resolved' => 'st-done', 'closed' => 'st-closed'];
    $style = in_array($layout['account'] ?? 'classic', array_keys(\Modules\Business\Models\BusinessPublicPage::PARTS['account']['variants']), true) ? $layout['account'] : 'classic';
    $photo = $page->background_url ?: null;
    // Midnight glows in the main colour; a near-black one would vanish on the dark card,
    // so it glows in the highlight colour instead (or a lighter main colour).
    $acctVars = $photo ? "--acct-photo:url('" . str_replace(["'", '\\'], ['%27', '%5C'], $photo) . "');" : '';
    if ($style === 'midnight') {
        $lum = function (string $hex): ?float {
            $hex = ltrim($hex, '#');
            if (strlen($hex) !== 6) return null;
            [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [0, 2, 4]);
            return 0.299 * $r + 0.587 * $g + 0.114 * $b;
        };
        $glow = $primary;
        if (($lum($primary) ?? 255) < 90) {
            $glow = ($lum($accent) ?? 0) >= 90 ? $accent : '#e2e8f0';
        }
        $acctVars .= "--acct-glow:{$glow};--acct-on-glow:" . (($lum($glow) ?? 0) < 140 ? '#fff' : '#111') . ';';
    }
@endphp
<div class="acct acct-v-{{ $style }} {{ $me ? 'is-member' : 'is-guest' }}{{ ($acctOpen ?? $acctPreview) ? ' open' : '' }}" id="account" role="dialog" aria-modal="true" aria-labelledby="acct-title"@if ($acctVars) style="{{ $acctVars }}"@endif>
  <a class="acct-scrim" href="#" data-acct-close aria-label="Close"></a>
  <div class="acct-box">
    @unless ($me)
      {{-- Brand / photo panel: shown by the Brand panel and Fashion styles --}}
      <aside class="acct-side" aria-hidden="true">
        @if ($photo)<img class="acct-side-photo" src="{{ $photo }}" alt="">@endif
        <div class="acct-side-in">
          <span class="acct-side-logo">@if ($page->logo_url)<img src="{{ $page->logo_url }}" alt="">@else{{ mb_strtoupper(mb_substr((string) $page->title, 0, 1)) }}@endif</span>
          <b class="acct-side-title">Welcome to {{ $page->title }}</b>
          @if ($page->tagline)<p class="acct-side-tag">{{ $page->tagline }}</p>@endif
          <ul class="acct-perks">
            <li><i class="fa fa-crown"></i> Member prices just for you</li>
            <li><i class="fa fa-comment-dots"></i> Send feedback and see our replies</li>
            <li><i class="fa fa-mobile-screen"></i> Sign in with your phone number</li>
          </ul>
        </div>
      </aside>
    @endunless

    <div class="acct-main">
      <div class="acct-head">
        @if ($me)
          <span class="acct-av lg">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</span>
          <div class="acct-who">
            <h2 id="acct-title">{{ $me->name }}</h2>
            <small><i class="fa fa-phone"></i> {{ $me->phone }} <span class="acct-badge"><i class="fa fa-crown"></i> Member</span></small>
          </div>
        @else
          <span class="acct-av lg">@if ($page->logo_url)<img src="{{ $page->logo_url }}" alt="">@else<i class="fa fa-user"></i>@endif</span>
          <div class="acct-who">
            <h2 id="acct-title"><span class="acct-t-login">Sign in to {{ $page->title }}</span><span class="acct-t-register">Create your {{ $page->title }} account</span></h2>
            <small>Sign in to see member prices and send us feedback.</small>
          </div>
        @endif
        <a class="acct-x" href="#" data-acct-close aria-label="Close"><i class="fa fa-xmark"></i></a>
      </div>

      @if ($ok)<div class="acct-ok" role="status"><i class="fa fa-circle-check"></i> {{ $ok }}</div>@endif

      @foreach ($tabs as $key => $t)
        <input type="radio" class="acct-r" name="acct-tab" id="acct-t-{{ $key }}" value="{{ $key }}"{{ $tab === $key ? ' checked' : '' }}>
      @endforeach
      <div class="acct-tabs" role="tablist">
        @foreach ($tabs as $key => [$icon, $label])
          <label for="acct-t-{{ $key }}" class="acct-tab tab-{{ $key }}" role="tab"><i class="fa {{ $icon }}"></i> {{ $label }}</label>
        @endforeach
      </div>

      <div class="acct-panes">
        @unless ($me)
          <form class="acct-pane pane-login" method="POST" action="{{ $r('login') }}" novalidate>
            {!! $csrf !!}
            <label class="acct-f"><span>Phone number</span>
              <input type="tel" name="phone" value="{{ $tab === 'login' ? $old('phone') : '' }}" autocomplete="tel" inputmode="tel" placeholder="e.g. 077 123 4567" maxlength="40" required>
              @if ($tab === 'login' && $err('phone'))<em>{{ $err('phone') }}</em>@endif
            </label>
            <label class="acct-f"><span>Password</span>
              <span class="acct-pw"><input type="password" name="password" autocomplete="current-password" placeholder="Your password" maxlength="255" required><button type="button" data-acct-pw aria-label="Show password"><i class="fa fa-eye"></i></button></span>
              @if ($tab === 'login' && $err('password'))<em>{{ $err('password') }}</em>@endif
            </label>
            <div class="acct-actions">
              <button type="submit" class="btn btn-p acct-go"><i class="fa fa-right-to-bracket"></i> <span>Sign in</span></button>
              <p class="acct-alt">New here? <label for="acct-t-register">Create an account</label></p>
            </div>
          </form>

          <form class="acct-pane pane-register" method="POST" action="{{ $r('register') }}" novalidate>
            {!! $csrf !!}
            <label class="acct-f"><span>Your name</span>
              <input type="text" name="name" value="{{ $tab === 'register' ? $old('name') : '' }}" autocomplete="name" placeholder="Your name" maxlength="120" required>
              @if ($tab === 'register' && $err('name'))<em>{{ $err('name') }}</em>@endif
            </label>
            <label class="acct-f"><span>Phone number</span>
              <input type="tel" name="phone" value="{{ $tab === 'register' ? $old('phone') : '' }}" autocomplete="tel" inputmode="tel" placeholder="e.g. 077 123 4567" maxlength="40" required>
              @if ($tab === 'register' && $err('phone'))<em>{{ $err('phone') }}</em>@endif
            </label>
            <label class="acct-f"><span>Password</span>
              <span class="acct-pw"><input type="password" name="password" autocomplete="new-password" placeholder="At least 6 characters" minlength="6" maxlength="255" required><button type="button" data-acct-pw aria-label="Show password"><i class="fa fa-eye"></i></button></span>
              @if ($tab === 'register' && $err('password'))<em>{{ $err('password') }}</em>@else<small>At least 6 characters.</small>@endif
            </label>
            <div class="acct-actions">
              <button type="submit" class="btn btn-p acct-go"><i class="fa fa-user-plus"></i> <span>Create account</span></button>
              <p class="acct-alt">Already have an account? <label for="acct-t-login">Sign in</label></p>
            </div>
          </form>
        @else
          <form class="acct-pane pane-profile" method="POST" action="{{ $r('profile') }}" novalidate>
            {!! $csrf !!}
            @if (count($loyalty))
              <a class="acct-perk" href="#loyalty"><i class="fa fa-crown"></i><span><b>{{ count($loyalty) }} special {{ count($loyalty) === 1 ? 'offer' : 'offers' }} for you</b><small>See them on the page</small></span><i class="fa fa-arrow-right"></i></a>
            @endif
            <label class="acct-f"><span>Your name</span>
              <input type="text" name="name" value="{{ $tab === 'profile' && $errs->any() ? $old('name') : $me->name }}" autocomplete="name" maxlength="120" required>
              @if ($tab === 'profile' && $err('name'))<em>{{ $err('name') }}</em>@endif
            </label>
            <label class="acct-f"><span>Phone number</span>
              <input type="tel" name="phone" value="{{ $tab === 'profile' && $errs->any() ? $old('phone') : $me->phone }}" autocomplete="tel" inputmode="tel" maxlength="40" required>
              @if ($tab === 'profile' && $err('phone'))<em>{{ $err('phone') }}</em>@else<small>You sign in with this number.</small>@endif
            </label>
            <button type="submit" class="btn btn-p acct-go"><i class="fa fa-check"></i> Save details</button>
          </form>

          <form class="acct-pane pane-password" method="POST" action="{{ $r('password') }}" novalidate>
            {!! $csrf !!}
            <label class="acct-f"><span>Current password</span>
              <span class="acct-pw"><input type="password" name="current_password" autocomplete="current-password" maxlength="255" required><button type="button" data-acct-pw aria-label="Show password"><i class="fa fa-eye"></i></button></span>
              @if ($err('current_password'))<em>{{ $err('current_password') }}</em>@endif
            </label>
            <label class="acct-f"><span>New password</span>
              <span class="acct-pw"><input type="password" name="password" autocomplete="new-password" minlength="6" maxlength="255" required><button type="button" data-acct-pw aria-label="Show password"><i class="fa fa-eye"></i></button></span>
              @if ($tab === 'password' && $err('password'))<em>{{ $err('password') }}</em>@else<small>At least 6 characters.</small>@endif
            </label>
            <label class="acct-f"><span>New password again</span>
              <span class="acct-pw"><input type="password" name="password_confirmation" autocomplete="new-password" maxlength="255" required><button type="button" data-acct-pw aria-label="Show password"><i class="fa fa-eye"></i></button></span>
            </label>
            <button type="submit" class="btn btn-p acct-go"><i class="fa fa-key"></i> Change password</button>
          </form>

          <div class="acct-pane pane-complaints">
            <form method="POST" action="{{ $r('complaint') }}" class="acct-cform" novalidate>
              {!! $csrf !!}
              <p class="acct-note">Something not right? Tell us and we will get back to you. You can follow the progress here.</p>
              <label class="acct-f"><span>Subject</span>
                <input type="text" name="subject" value="{{ $tab === 'complaints' ? $old('subject') : '' }}" maxlength="150" placeholder="e.g. Wrong item in my order" required>
                @if ($err('subject'))<em>{{ $err('subject') }}</em>@endif
              </label>
              <label class="acct-f"><span>What happened?</span>
                <textarea name="message" rows="4" maxlength="2000" required>{{ $tab === 'complaints' ? $old('message') : '' }}</textarea>
                @if ($err('message'))<em>{{ $err('message') }}</em>@endif
              </label>
              <button type="submit" class="btn btn-p acct-go"><i class="fa fa-paper-plane"></i> Send complaint</button>
            </form>
            @if ($complaints->isNotEmpty())
              <div class="acct-clist">
                <b class="acct-clist-h">Your complaints</b>
                @foreach ($complaints as $c)
                  <article class="acct-c">
                    <div class="acct-c-top"><b>{{ $c->subject }}</b><span class="acct-st {{ $statusCls[$c->status] ?? '' }}">{{ $c->statusLabel() }}</span></div>
                    <p>{{ $c->message }}</p>
                    <small>Sent {{ $c->created_at?->format('j M Y, g:i a') }}</small>
                    @if ($c->reply)
                      <div class="acct-reply"><b><i class="fa fa-reply"></i> {{ $page->title }} replied</b><p>{{ $c->reply }}</p></div>
                    @endif
                  </article>
                @endforeach
              </div>
            @endif
          </div>
        @endunless
      </div>

      @if ($me)
        <form method="POST" action="{{ $r('logout') }}" class="acct-out">
          {!! $csrf !!}
          <button type="submit"><i class="fa fa-right-from-bracket"></i> Sign out</button>
        </form>
      @endif
    </div>
  </div>
</div>
