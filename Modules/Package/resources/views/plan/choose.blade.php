@extends('theme::layouts.app', [
    'title' => 'Choose your plan',
    'heading' => 'Choose your plan',
    'minimalAppShell' => true,
    'hideNavbar' => true,
])

@section('content')
@include('package::plan._styles')
@include('package::plan._appbar')

<div class="pl-wrap pl-wrap--choose">
    <section class="pl-header">
        <div class="pl-header-main">
            @if($noPackage)
                <span class="pl-status pl-status--bad"><span class="pl-status-dot"></span> No plan selected</span>
                <h1 class="pl-header-title">Choose a plan to continue</h1>
                <p class="pl-header-sub">{{ $business->name }} does not have a plan yet. Pick the plan that fits your business to unlock Zeebroo. You continue right where you left off.</p>
            @elseif($unpaid)
                <span class="pl-status pl-status--bad"><span class="pl-status-dot"></span> Payment not completed</span>
                <h1 class="pl-header-title">Choose how to continue</h1>
                <p class="pl-header-sub">The {{ $business->package?->name }} plan for {{ $business->name }} has not been paid yet. Pick any plan below{{ $trialOffer ? ', or try it free first' : '' }}.</p>
            @elseif($expired)
                <span class="pl-status pl-status--bad"><span class="pl-status-dot"></span> Free trial ended{{ $business->trial_ends_at ? ' on '.$business->trial_ends_at->format('d M Y') : '' }}</span>
                <h1 class="pl-header-title">Your free trial has ended</h1>
                <p class="pl-header-sub">Choose a plan to keep using {{ $business->name }}. Pick a plan and you'll continue right where you left off.</p>
            @else
                @php $daysLeft = $business->trialDaysLeft(); @endphp
                <span class="pl-status"><span class="pl-status-dot"></span> Free trial - {{ $daysLeft === 0 ? 'last day' : $daysLeft.' '.\Illuminate\Support\Str::plural('day', $daysLeft).' left' }}</span>
                <h1 class="pl-header-title">Choose your plan</h1>
                <p class="pl-header-sub">Your trial ends on {{ $business->trial_ends_at->format('d M Y, h:i A') }}. Upgrade any time - you keep everything included in the plan you choose.</p>
            @endif
            <ul class="pl-header-points">
                <li><i class="fa fa-shield-halved"></i> Your data is kept safe</li>
                <li><i class="fa fa-lock"></i> Secure payment</li>
                <li><i class="fa fa-arrows-rotate"></i> Change plan any time</li>
            </ul>
        </div>
    </section>

    @if($errors->any())
        <div class="pl-err"><i class="fa fa-triangle-exclamation"></i> {{ $errors->first() }}</div>
    @endif

    @if(! $isOwner)
        <div class="pl-box pl-warn pl-owner-only">
            <h3><i class="fa fa-user-lock"></i> Only the business owner can choose a plan</h3>
            <p>Ask the owner of {{ $business->name }} to sign in and pick a plan.</p>
        </div>
    @else
        @if($trialOffer)
            <div class="pl-box pl-trial-offer">
                <div>
                    <h3><i class="fa fa-gift"></i> Try {{ $business->package->name }} free for {{ $trialOffer->trialDays() }} days</h3>
                    <p>No card needed. Choose a plan before the trial ends to keep going.</p>
                </div>
                <form method="post" action="{{ route('plan.trial') }}">
                    @csrf
                    <button type="submit" class="pl-btn">Start free trial</button>
                </form>
            </div>
        @endif
        <div class="pl-pkg-grid">
            @forelse($packages as $pkg)
                @php
                    $labels = array_values($pkg->featureLabels());
                    $isFreePkg = $pkg->is_free || $pkg->effectivePrice() <= 0;
                    $hasDiscount = ! $isFreePkg && $pkg->discounted_price !== null && (float) $pkg->discounted_price < (float) $pkg->price && (float) $pkg->price > 0;
                    $savePct = $hasDiscount ? (int) round((1 - (float) $pkg->discounted_price / (float) $pkg->price) * 100) : 0;
                    $showMods = 6;
                @endphp
                <div class="pl-pkg-card"
                     data-pkg-name="{{ $pkg->name }}"
                     data-pkg-desc="{{ $pkg->description }}"
                     data-pkg-labels="{{ json_encode($labels) }}"
                     data-pkg-url="{{ route('plan.review', $pkg) }}">
                    <div class="pl-pkg-head">
                        <div class="pl-pkg-head-top">
                            <div class="pl-pkg-name">{{ $pkg->name }}</div>
                            @if($savePct > 0)<span class="pl-pkg-save">Save {{ $savePct }}%</span>@endif
                        </div>
                        <div class="pl-pkg-price-row">
                            @if($isFreePkg)
                                <span class="pl-pkg-price">Free</span>
                            @else
                                <span class="pl-pkg-price">{{ $pkg->currencySymbol() }}{{ number_format($pkg->effectivePrice(), 0) }}</span><span class="pl-pkg-price-suffix">/month</span>
                            @endif
                        </div>
                        @if($hasDiscount)
                            <span class="pl-pkg-price-strike">{{ $pkg->currencySymbol() }}{{ number_format((float) $pkg->price, 0) }}/month</span>
                        @endif
                        <span class="pl-pkg-users"><i class="fa fa-users" aria-hidden="true"></i> {{ $pkg->userLimitLabel() }}@if($pkg->extraUserPriceLabel())<span class="pl-pkg-users-extra">{{ $pkg->extraUserPriceLabel() }}</span>@endif</span>
                    </div>

                    <div class="pl-pkg-body">
                        @if($pkg->description)
                            <p class="pl-pkg-desc">{{ $pkg->description }}</p>
                        @endif
                        <div class="pl-pkg-mod-title">{{ count($labels) }} {{ count($labels) === 1 ? 'module' : 'modules' }} included</div>
                        <ul class="pl-pkg-mods">
                            @foreach(array_slice($labels, 0, $showMods) as $label)
                                <li>{{ $label }}</li>
                            @endforeach
                        </ul>
                        @if(count($labels) > $showMods)
                            <button type="button" class="pl-pkg-more" data-pkg-details>+{{ count($labels) - $showMods }} more modules</button>
                        @endif
                        <div class="pl-pkg-actions">
                            <a class="pl-pkg-select" href="{{ route('plan.review', $pkg) }}">Choose plan <i class="fa fa-arrow-right"></i></a>
                            <button type="button" class="pl-pkg-details-btn" data-pkg-details>Details</button>
                        </div>
                    </div>
                </div>
            @empty
                <p class="pl-sub">No plans are available right now - please contact support.</p>
            @endforelse
        </div>
        <p class="pl-pkg-foot-note">Prices are per business, billed monthly. Cancel or change package any time.</p>
    @endif
</div>

{{-- Package details popup (filled from the clicked card) --}}
<div id="plPkgModal" class="pl-modal" hidden role="dialog" aria-modal="true" aria-labelledby="plPkgModalTitle">
    <div class="pl-modal__backdrop" data-pkg-close></div>
    <div class="pl-modal__box" tabindex="-1">
        <button type="button" class="pl-modal__close" data-pkg-close aria-label="Close"><i class="fa fa-xmark"></i></button>
        <div class="pl-pkg-head" id="plPkgModalHead"></div>
        <div class="pl-modal__body">
            <p class="pl-pkg-desc" id="plPkgModalDesc"></p>
            <div class="pl-pkg-mod-title" id="plPkgModalModTitle"></div>
            <ul class="pl-pkg-mods" id="plPkgModalMods"></ul>
        </div>
        <div class="pl-modal__footer">
            <button type="button" class="pl-pkg-details-btn" data-pkg-close>Back</button>
            <a class="pl-modal__primary" id="plPkgModalChoose" href="#"><i class="fa fa-check"></i> Choose this plan</a>
        </div>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('plPkgModal');
    if (!modal) return;
    var lastCard = null;

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function open(card) {
        lastCard = card;
        var head = document.getElementById('plPkgModalHead');
        head.innerHTML = card.querySelector('.pl-pkg-head').innerHTML;
        var title = head.querySelector('.pl-pkg-name');
        if (title) title.id = 'plPkgModalTitle';

        var desc = card.getAttribute('data-pkg-desc') || '';
        var descEl = document.getElementById('plPkgModalDesc');
        descEl.textContent = desc;
        descEl.style.display = desc ? '' : 'none';

        var labels = [];
        try { labels = JSON.parse(card.getAttribute('data-pkg-labels') || '[]'); } catch (e) {}
        document.getElementById('plPkgModalModTitle').textContent = labels.length + (labels.length === 1 ? ' module' : ' modules') + ' included';
        document.getElementById('plPkgModalMods').innerHTML = labels.map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
        document.getElementById('plPkgModalChoose').href = card.getAttribute('data-pkg-url');

        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey);
        modal.querySelector('.pl-modal__box').focus({ preventScroll: true });
    }

    function close() {
        if (modal.hidden) return;
        modal.hidden = true;
        document.body.style.overflow = '';
        document.removeEventListener('keydown', onKey);
        if (lastCard) { var btn = lastCard.querySelector('.pl-pkg-details-btn'); if (btn) btn.focus(); }
    }

    function onKey(e) { if (e.key === 'Escape') close(); }

    document.querySelectorAll('.pl-pkg-card [data-pkg-details]').forEach(function (btn) {
        btn.addEventListener('click', function () { open(btn.closest('.pl-pkg-card')); });
    });
    modal.querySelectorAll('[data-pkg-close]').forEach(function (el) { el.addEventListener('click', close); });
})();
</script>
@endsection
