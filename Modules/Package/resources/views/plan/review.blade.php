@extends('theme::layouts.app', [
    'title' => 'Confirm your plan',
    'heading' => 'Confirm your plan',
    'minimalAppShell' => true,
    'hideNavbar' => true,
])

@section('content')
@include('package::plan._styles')
@php
    $pkg = $preview['package'];
    $lost = $preview['lost_features'];
    $seats = $preview['seats'];
    $isFree = $pkg->is_free || $pkg->effectivePrice() <= 0;
    $labels = array_values($pkg->featureLabels());
    $hasDiscount = ! $isFree && $pkg->discounted_price !== null && (float) $pkg->discounted_price < (float) $pkg->price && (float) $pkg->price > 0;
    $savePct = $hasDiscount ? (int) round((1 - (float) $pkg->discounted_price / (float) $pkg->price) * 100) : 0;
    $money = fn ($v) => $pkg->currencySymbol().number_format((float) $v, 2);
@endphp

@include('package::plan._appbar')

<div class="pl-wrap pl-wrap--review">
    <a href="{{ route('plan.choose') }}" class="pl-back"><i class="fa fa-arrow-left"></i> All plans</a>

    <div class="pl-header pl-header--review">
        <h1 class="pl-header-title">Confirm your plan</h1>
        <p class="pl-header-sub">
            @if($isFree)
                This plan is free - you'll switch right away.
            @else
                Review the details below. Your plan changes as soon as the payment goes through.
            @endif
        </p>
    </div>

    @if($errors->any())
        <div class="pl-err"><i class="fa fa-triangle-exclamation"></i> {{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('plan.change', $pkg) }}" id="plForm" class="pl-checkout">
        @csrf

        {{-- Plan summary --}}
        <div class="pl-pkg-head pl-checkout-head">
            <div class="pl-pkg-head-top">
                <div class="pl-pkg-name">{{ $pkg->name }}</div>
                @if($savePct > 0)<span class="pl-pkg-save">Save {{ $savePct }}%</span>@endif
            </div>
            <div class="pl-pkg-price-row">
                @if($isFree)
                    <span class="pl-pkg-price">Free</span>
                @else
                    <span class="pl-pkg-price">{{ $pkg->currencySymbol() }}{{ number_format($pkg->effectivePrice(), 0) }}</span><span class="pl-pkg-price-suffix">/month</span>
                @endif
            </div>
            @if($hasDiscount)
                <span class="pl-pkg-price-strike">{{ $pkg->currencySymbol() }}{{ number_format((float) $pkg->price, 0) }}/month</span>
            @endif
        </div>

        <div class="pl-checkout-body">
            <div class="pl-rows">
                <div class="pl-row"><span>Plan</span><strong>{{ $pkg->name }}</strong></div>
                <div class="pl-row"><span>Billing</span><strong>{{ $isFree ? 'Free' : 'Monthly' }}</strong></div>
                <div class="pl-row"><span>Users</span><strong>{{ $pkg->userLimitLabel() }}</strong></div>
                @if($pkg->extraUserPriceLabel())
                    <div class="pl-row"><span>Extra users</span><strong>{{ ltrim($pkg->extraUserPriceLabel(), '+') }}</strong></div>
                @endif
                <div class="pl-row"><span>Modules</span><strong>{{ count($labels) }} included</strong></div>
                @unless($isFree)
                    @if($hasDiscount)
                        <div class="pl-row"><span>Regular price</span><strong class="pl-row-strike">{{ $money($pkg->price) }}</strong></div>
                    @endif
                    <div class="pl-row pl-row--total"><span>Total per month</span><strong>{{ $money($pkg->effectivePrice()) }}</strong></div>
                @endunless
            </div>

            @if($labels !== [])
                <details class="pl-modlist">
                    <summary>See what's included <i class="fa fa-chevron-down"></i></summary>
                    <ul class="pl-pkg-mods">
                        @foreach($labels as $label)<li>{{ $label }}</li>@endforeach
                    </ul>
                </details>
            @endif

            @if($lost !== [])
                <div class="pl-note pl-note--warn">
                    <div class="pl-note-title"><i class="fa fa-triangle-exclamation"></i> {{ $pkg->name }} doesn't include some features you used</div>
                    <p>This data will be <strong>hidden</strong> on the {{ $pkg->name }} plan. It isn't deleted - move to a plan that includes these features and it comes back.</p>
                    @foreach($lost as $f)
                        <div class="pl-loss">
                            <i class="fa fa-lock"></i>
                            <div>
                                <strong>{{ $f['label'] }}</strong><br>
                                <span>{{ collect($f['items'])->map(fn ($i) => number_format($i['count']).' '.$i['label'])->implode(' · ') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if($preview['recommended']->isNotEmpty())
                    <div class="pl-note">
                        <div class="pl-note-title"><i class="fa fa-thumbs-up" style="color:#16a34a"></i> Plans that keep everything you use</div>
                        <div class="pl-recs">
                            @foreach($preview['recommended'] as $rec)
                                @php $diff = $rec->effectivePrice() - $pkg->effectivePrice(); @endphp
                                <a class="pl-rec" href="{{ route('plan.review', $rec) }}">
                                    <span class="pl-rec-main">
                                        <strong>{{ $rec->name }}</strong>
                                        @if($loop->first)<span class="pl-rec-tag">Best value</span>@endif
                                        <small>
                                            @if($diff > 0) {{ $rec->currencySymbol() }}{{ number_format($diff, 2) }}/mo more
                                            @elseif($diff < 0) {{ $rec->currencySymbol() }}{{ number_format(abs($diff), 2) }}/mo less
                                            @else Same price
                                            @endif
                                            · {{ $rec->userLimitLabel() }}
                                        </small>
                                    </span>
                                    <span class="pl-rec-price">
                                        @if($rec->is_free || $rec->effectivePrice() <= 0) Free
                                        @else {{ $rec->currencySymbol() }}{{ number_format($rec->effectivePrice(), 0) }}<small>/mo</small>
                                        @endif
                                        <i class="fa fa-chevron-right"></i>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endif

            @if($seats['needs_selection'])
                <div class="pl-note pl-note--warn">
                    <div class="pl-note-title"><i class="fa fa-users"></i> {{ $pkg->name }} allows {{ $seats['limit'] }} {{ \Illuminate\Support\Str::plural('user', $seats['limit']) }} - you have {{ $seats['used'] }}</div>
                    <p>You keep your own account. Choose up to <strong>{{ $seats['must_keep'] }}</strong> team {{ \Illuminate\Support\Str::plural('member', $seats['must_keep']) }} to keep.
                       The others will be deactivated (not deleted) and pending invitations will be cancelled.</p>
                    @foreach($seats['members'] as $m)
                        <label class="pl-member">
                            <input type="checkbox" name="keep_members[]" value="{{ $m['id'] }}" class="pl-keep"
                                   {{ in_array($m['id'], old('keep_members', []), false) ? 'checked' : '' }}>
                            <span><strong>{{ $m['name'] }}</strong> <small>{{ $m['email'] }} · {{ $m['role'] }}</small></span>
                        </label>
                    @endforeach
                    <p id="plKeepHint" class="pl-keep-hint"></p>
                </div>
            @endif

            @if($lost !== [])
                <div class="pl-note">
                    <div class="pl-note-title">Confirm the change</div>
                    <p>My {{ collect($lost)->pluck('label')->implode(', ') }} data will be hidden on the {{ $pkg->name }} plan. Type <strong>CONFIRM</strong> to continue.</p>
                    <input class="pl-input" type="text" name="confirm_text" id="plConfirm" autocomplete="off" placeholder="CONFIRM" value="{{ old('confirm_text') }}">
                </div>
            @endif
        </div>

        <div class="pl-checkout-foot">
            <span class="pl-secure">
                @if($isFree)
                    <i class="fa fa-circle-check"></i> No payment needed
                @else
                    <i class="fa fa-lock"></i> Secure payment with Stripe
                @endif
            </span>
            <a href="{{ route('plan.choose') }}" class="pl-pkg-details-btn">Cancel</a>
            <button type="submit" class="pl-modal__primary {{ $lost !== [] ? 'pl-primary--danger' : '' }}" id="plSubmit">
                <span class="pl-spin" aria-hidden="true"></span>
                @if($isFree) <i class="fa fa-check"></i> Switch to {{ $pkg->name }}
                @else <i class="fa fa-lock"></i> Continue to payment
                @endif
            </button>
        </div>
    </form>
</div>

<script>
(function () {
    var form = document.getElementById('plForm');
    var submit = document.getElementById('plSubmit');
    var confirmEl = document.getElementById('plConfirm');
    var keeps = document.querySelectorAll('.pl-keep');
    var hint = document.getElementById('plKeepHint');
    var maxKeep = {{ (int) ($seats['must_keep'] ?? 0) }};
    var needsSeats = {{ $seats['needs_selection'] ? 'true' : 'false' }};

    function refresh() {
        var ok = true;
        if (confirmEl) ok = ok && confirmEl.value.trim().toUpperCase() === 'CONFIRM';
        if (needsSeats) {
            var picked = Array.prototype.filter.call(keeps, function (k) { return k.checked; }).length;
            Array.prototype.forEach.call(keeps, function (k) { k.disabled = !k.checked && picked >= maxKeep; });
            if (hint) hint.textContent = picked + ' of ' + maxKeep + ' selected';
            ok = ok && picked <= maxKeep;
        }
        submit.disabled = !ok;
    }

    if (confirmEl) confirmEl.addEventListener('input', refresh);
    Array.prototype.forEach.call(keeps, function (k) { k.addEventListener('change', refresh); });
    refresh();

    // Spinner in the clicked button while the next step loads; also stops a double submit.
    form.addEventListener('submit', function (e) {
        if (submit.classList.contains('is-busy')) { e.preventDefault(); return; }
        submit.classList.add('is-busy');
        setTimeout(function () { submit.disabled = true; }, 0);
    });
})();
</script>
@endsection
