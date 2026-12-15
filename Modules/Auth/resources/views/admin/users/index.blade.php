@extends('theme::layouts.app', ['title' => 'User Accounts', 'heading' => 'User Accounts'])

@section('content')
<style>
.adu-wrap{max-width:1280px;margin:0 auto;}
.adu-header{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:24px;flex-wrap:wrap;}
.adu-title{margin:0;font-size:22px;font-weight:800;letter-spacing:-.025em;}
.adu-sub{margin:4px 0 0;font-size:13px;color:var(--muted);}
.adu-add-btn{display:inline-flex;align-items:center;gap:7px;padding:10px 18px;border-radius:11px;
    border:1px solid color-mix(in srgb,var(--btn-bg) 55%,var(--border));background:var(--btn-bg);
    color:#fff;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;transition:.15s ease;}
.adu-add-btn:hover{background:var(--btn-hover);color:#111827;}
.adu-filters{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:16px;}
.adu-filter-date{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--muted);}
.adu-filters select,.adu-filters input[type=date],.adu-filter-search input{padding:9px 13px;border-radius:11px;border:1px solid var(--border);background:color-mix(in srgb,var(--card) 94%,transparent);color:var(--text);font-size:13px;font-family:inherit;}
.adu-filters .adu-act-btn{padding:9px 14px;font-size:13px;}
.adu-filter-search{position:relative;flex:1;min-width:220px;max-width:360px;}
.adu-filter-search i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--muted);font-size:12px;}
.adu-filter-search input{width:100%;box-sizing:border-box;padding-left:34px;}
.adu-card{border:1px solid var(--border);border-radius:16px;overflow:hidden;background:var(--card);}
.adu-table{width:100%;border-collapse:collapse;}
.adu-table th{padding:11px 16px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);background:color-mix(in srgb,var(--card) 88%,var(--border));text-align:left;border-bottom:1px solid var(--border);}
.adu-table td{padding:13px 16px;font-size:13.5px;border-bottom:1px solid color-mix(in srgb,var(--border) 60%,transparent);vertical-align:middle;}
.adu-table tr:last-child td{border-bottom:none;}
.adu-table tr:hover td{background:color-mix(in srgb,var(--primary) 3%,transparent);}
.adu-avatar{width:36px;height:36px;border-radius:50%;background:color-mix(in srgb,var(--primary) 14%,transparent);
    display:grid;place-items:center;font-size:14px;font-weight:700;color:var(--primary);flex-shrink:0;}
.adu-user-cell{display:flex;align-items:center;gap:10px;}
.adu-user-link{text-decoration:none;color:inherit;}
.adu-user-link:hover .adu-user-name{color:var(--primary);text-decoration:underline;}
.adu-user-name{font-weight:650;color:var(--text);}
.adu-user-email{font-size:12px;color:var(--muted);margin-top:1px;}
.adu-role{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;}
.adu-role--admin{background:color-mix(in srgb,#6366f1 13%,transparent);color:#6366f1;}
.adu-role--user{background:color-mix(in srgb,#64748b 13%,transparent);color:#64748b;}
.adu-role--affiliate{background:color-mix(in srgb,#d97706 14%,transparent);color:#b45309;}
.adu-owns{font-size:12px;color:var(--muted);}
.adu-pkg{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:4px;}
.adu-pkg:last-child{margin-bottom:0;}
.adu-pkg-name{font-size:13px;font-weight:650;color:var(--text);}
.adu-pkg-biz{flex-basis:100%;font-size:11px;color:var(--muted);}
.adu-sub-badge{display:inline-flex;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap;}
.adu-sub-badge--ok{background:color-mix(in srgb,#16a34a 13%,transparent);color:#16a34a;}
.adu-sub-badge--warn{background:color-mix(in srgb,#d97706 13%,transparent);color:#d97706;}
.adu-sub-badge--bad{background:color-mix(in srgb,#ef4444 13%,transparent);color:#ef4444;}
.adu-sub-badge--muted{background:color-mix(in srgb,#64748b 13%,transparent);color:#64748b;}
.adu-act-btn{padding:5px 10px;border-radius:8px;border:1px solid var(--border);background:transparent;color:var(--text);font-size:12px;font-weight:600;cursor:pointer;font-family:inherit;}
.adu-act-btn:hover{border-color:color-mix(in srgb,var(--primary) 45%,var(--border));background:color-mix(in srgb,var(--primary) 7%,transparent);}
.adu-act-btn--danger:hover{border-color:color-mix(in srgb,#ef4444 45%,var(--border));background:color-mix(in srgb,#ef4444 7%,transparent);color:#b91c1c;}
.adu-protected{font-size:11px;color:var(--muted);font-style:italic;}
.adu-status-cell{display:flex;align-items:center;gap:8px;margin:0;}
.adu-toggle{position:relative;display:inline-block;width:36px;height:20px;flex-shrink:0;}
.adu-toggle input{position:absolute;opacity:0;width:100%;height:100%;margin:0;cursor:pointer;}
.adu-toggle-track{position:absolute;inset:0;background:color-mix(in srgb,var(--muted) 40%,transparent);border-radius:999px;transition:.15s ease;pointer-events:none;}
.adu-toggle-track::before{content:"";position:absolute;width:14px;height:14px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.15s ease;box-shadow:0 1px 2px rgba(0,0,0,.3);}
.adu-toggle input:checked ~ .adu-toggle-track{background:#16a34a;}
.adu-toggle input:checked ~ .adu-toggle-track::before{transform:translateX(16px);}
.adu-toggle input:focus-visible ~ .adu-toggle-track{outline:2px solid var(--primary);outline-offset:2px;}
.adu-status-text{font-size:12px;font-weight:700;white-space:nowrap;}
.adu-status-text.is-active{color:#16a34a;}
.adu-status-text.is-inactive{color:#ef4444;}
.adu-deletion-flag{margin-top:4px;font-size:11px;font-weight:700;color:#b91c1c;background:#fee2e2;border-radius:6px;padding:2px 6px;display:inline-block;white-space:nowrap;}
.adu-empty{padding:48px 24px;text-align:center;}
.adu-empty-icon{width:52px;height:52px;border-radius:14px;margin:0 auto 14px;display:grid;place-items:center;font-size:22px;background:color-mix(in srgb,var(--primary) 10%,transparent);color:var(--primary);}
.adu-empty-title{margin:0 0 6px;font-size:16px;font-weight:700;}
.adu-empty-sub{margin:0;font-size:13px;color:var(--muted);}
.adu-msg{display:flex;align-items:center;gap:10px;padding:13px 16px;border-radius:12px;margin-bottom:20px;font-size:13px;font-weight:600;
    border:1px solid color-mix(in srgb,#16a34a 38%,var(--border));background:color-mix(in srgb,#16a34a 9%,var(--card));}
.adu-msg-err{border-color:color-mix(in srgb,#ef4444 38%,var(--border));background:color-mix(in srgb,#ef4444 9%,var(--card));color:#b91c1c;}
.adu-modal-overlay{position:fixed;inset:0;z-index:340;display:none;align-items:center;justify-content:center;padding:20px;box-sizing:border-box;}
.adu-modal-overlay.is-open{display:flex;}
.adu-modal-backdrop{position:absolute;inset:0;background:rgba(2,6,23,.55);backdrop-filter:blur(4px);cursor:pointer;}
:is(html[data-theme="light"],html[data-theme="light_blue"]) .adu-modal-backdrop{background:rgba(17,24,39,.42);}
.adu-modal-shell{position:relative;z-index:1;width:100%;max-width:460px;border-radius:18px;border:1px solid var(--border);background:var(--card);box-shadow:0 24px 56px rgba(0,0,0,.28);display:flex;flex-direction:column;max-height:calc(100vh - 40px);}
.adu-modal-shell>form{display:flex;flex-direction:column;flex:1;min-height:0;}
.adu-modal-head{padding:20px 22px 16px;border-bottom:1px solid var(--border);display:flex;align-items:flex-start;justify-content:space-between;gap:12px;}
.adu-modal-title{margin:0 0 3px;font-size:18px;font-weight:800;letter-spacing:-.02em;}
.adu-modal-sub{margin:0;font-size:13px;color:var(--muted);}
.adu-modal-close{width:34px;height:34px;border-radius:10px;border:1px solid var(--border);background:transparent;color:var(--text);cursor:pointer;display:grid;place-items:center;font-size:18px;line-height:1;padding:0;font-family:inherit;flex-shrink:0;}
.adu-modal-close:hover{background:color-mix(in srgb,#ef4444 8%,transparent);border-color:color-mix(in srgb,#ef4444 35%,var(--border));}
.adu-modal-body{padding:20px 22px;overflow-y:auto;flex:1;min-height:0;}
.adu-modal-foot{padding:14px 22px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:10px;flex-shrink:0;}
.adu-field{margin-bottom:16px;}
.adu-field:last-child{margin-bottom:0;}
.adu-field label{display:block;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin-bottom:6px;}
.adu-field input,.adu-field select{width:100%;box-sizing:border-box;padding:10px 13px;border-radius:11px;border:1px solid var(--border);background:color-mix(in srgb,var(--card) 94%,transparent);color:var(--text);font-size:14px;font-family:inherit;}
.adu-field input:focus,.adu-field select:focus{outline:none;border-color:color-mix(in srgb,var(--primary) 55%,var(--border));box-shadow:0 0 0 3px color-mix(in srgb,var(--primary) 14%,transparent);}
.adu-field-hint{margin:5px 0 0;font-size:11.5px;color:var(--muted);}
.adu-field-err{margin:5px 0 0;font-size:12px;font-weight:600;color:#ef4444;}
.adu-cancel-btn{padding:9px 18px;border-radius:10px;border:1px solid var(--border);background:transparent;color:var(--text);font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;}
.adu-cancel-btn:hover{border-color:var(--primary);}
.adp-modal-shell{max-width:720px;}
.adc-modal-shell{max-width:420px;}
.adc-modal-message{margin:0;font-size:13.5px;line-height:1.5;color:var(--text);}
.adc-confirm-btn{padding:9px 18px;border-radius:10px;font-size:13px;color:#fff;background:#ef4444;border-color:#ef4444;}
.adc-confirm-btn:hover{background:#dc2626;border-color:#dc2626;color:#fff;}
.adp-check-row{display:flex;align-items:center;gap:9px;padding:10px 13px;border-radius:11px;border:1px solid var(--border);background:color-mix(in srgb,var(--card) 94%,transparent);cursor:pointer;}
.adp-check-row input[type=checkbox]{width:15px;height:15px;accent-color:var(--primary);cursor:pointer;flex-shrink:0;}
.adp-check-row span{font-size:13.5px;color:var(--text);}
.adp-feat-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;}
.adp-feat-check{display:flex;align-items:center;gap:8px;padding:8px 11px;border-radius:10px;border:1px solid var(--border);background:color-mix(in srgb,var(--card) 94%,transparent);cursor:pointer;}
.adp-feat-check.is-disabled{opacity:.5;cursor:not-allowed;pointer-events:none;}
.adp-feat-check input[type=checkbox]{width:14px;height:14px;accent-color:var(--primary);cursor:pointer;flex-shrink:0;}
.adp-feat-check span{font-size:12.5px;color:var(--text);}
@media(max-width:640px){ .adp-feat-grid{grid-template-columns:1fr;} }
@media(max-width:640px){
    .adu-wrap{overflow-x:hidden;}
    .adu-header{margin-bottom:18px;}
    .adu-add-btn{width:100%;justify-content:center;}
    .adu-table thead{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;}
    .adu-table, .adu-table tbody, .adu-table tr, .adu-table td{display:block;width:100%;box-sizing:border-box;}
    .adu-table{border-collapse:separate;}
    .adu-table tr{padding:14px 16px;border-bottom:1px solid color-mix(in srgb,var(--border) 60%,transparent);}
    .adu-table tr:last-child{border-bottom:none;}
    .adu-table td{padding:6px 0;border-bottom:none;min-width:0;}
    .adu-table td:first-child{padding-top:0;}
    .adu-table td .adu-user-cell{min-width:0;}
    .adu-table td .adu-user-email{overflow-wrap:anywhere;}
    .adu-table td[data-label]{display:flex;flex-direction:column;align-items:flex-start;gap:3px;text-align:left;}
    .adu-table td[data-label]::before{content:attr(data-label);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);}
    .adu-table td[data-label] > *{overflow-wrap:anywhere;}
    .adu-table td:last-child{padding-top:10px;}
    .adu-table td:last-child > div{justify-content:flex-start;flex-wrap:wrap;}
    .adu-table td[style*="white-space:nowrap"]{white-space:normal !important;}
}
</style>

<div class="adu-wrap">
    @if(session('status'))
        <div class="adu-msg"><i class="fa fa-circle-check" style="color:#22c55e;font-size:15px;"></i> {{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="adu-msg adu-msg-err"><i class="fa fa-circle-exclamation" style="font-size:15px;"></i> {{ $errors->first() }}</div>
    @endif

    <div class="adu-header">
        <div>
            <h1 class="adu-title"><i class="fa fa-users-gear" style="color:var(--primary);margin-right:8px;"></i>User Accounts</h1>
            <p class="adu-sub">Every login on the platform — create accounts, change roles, or remove access.</p>
        </div>
        <button type="button" class="adu-add-btn" id="aduOpenCreate"><i class="fa fa-user-plus"></i> Add User</button>
    </div>

    @php $hasFilters = collect(['search','role','status','package','owns','from','to'])->contains(fn ($k) => request()->filled($k)) || in_array(request('sort'), ['oldest','name'], true); @endphp
    <form method="GET" action="{{ route('admin.users.index') }}" class="adu-filters">
        <div class="adu-filter-search">
            <i class="fa fa-magnifying-glass"></i>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search name or email…">
        </div>
        <select name="role" onchange="this.form.submit()">
            <option value="">All roles</option>
            @foreach($roles as $r)
                <option value="{{ $r }}" @selected(request('role') === $r)>{{ ucfirst($r) }}</option>
            @endforeach
        </select>
        <select name="status" onchange="this.form.submit()">
            <option value="">All statuses</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
            <option value="deletion_requested" @selected(request('status') === 'deletion_requested')>Deletion requested</option>
        </select>
        <select name="package" onchange="this.form.submit()">
            <option value="">All packages</option>
            <option value="none" @selected(request('package') === 'none')>No package</option>
            @foreach($packages as $p)
                <option value="{{ $p->id }}" @selected((string) request('package') === (string) $p->id)>{{ $p->name }}</option>
            @endforeach
        </select>
        <select name="owns" onchange="this.form.submit()">
            <option value="">Any ownership</option>
            <option value="business" @selected(request('owns') === 'business')>Has business</option>
            <option value="no_business" @selected(request('owns') === 'no_business')>No business</option>
            <option value="accounts" @selected(request('owns') === 'accounts')>Has accounts</option>
        </select>
        <label class="adu-filter-date">From <input type="date" name="from" value="{{ request('from') }}" onchange="this.form.submit()"></label>
        <label class="adu-filter-date">To <input type="date" name="to" value="{{ request('to') }}" onchange="this.form.submit()"></label>
        <select name="sort" onchange="this.form.submit()">
            <option value="newest" @selected(request('sort', 'newest') === 'newest')>Newest first</option>
            <option value="oldest" @selected(request('sort') === 'oldest')>Oldest first</option>
            <option value="name" @selected(request('sort') === 'name')>Name A–Z</option>
        </select>
        <button type="submit" class="adu-act-btn"><i class="fa fa-magnifying-glass"></i> Search</button>
        @if($hasFilters)
            <a href="{{ route('admin.users.index') }}" class="adu-act-btn" style="text-decoration:none;"><i class="fa fa-xmark"></i> Clear</a>
        @endif
    </form>

    <div class="adu-card">
        <table class="adu-table">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Owns</th>
                    <th>Package &amp; Subscription</th>
                    <th>Joined</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $u)
                    @php
                        $roleName = $u->roles->first()->name ?? 'user';
                        $isSelf = (int) $u->id === (int) auth()->id();
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('admin.users.show', $u) }}" class="adu-user-cell adu-user-link">
                                <div class="adu-avatar">{{ strtoupper(substr($u->name ?: '?', 0, 1)) }}</div>
                                <div>
                                    <div class="adu-user-name">{{ $u->name }} @if($isSelf)<span class="adu-protected">(you)</span>@endif</div>
                                    <div class="adu-user-email">{{ $u->email }}</div>
                                </div>
                            </a>
                        </td>
                        <td data-label="Role"><span class="adu-role adu-role--{{ $roleName }}">{{ ucfirst($roleName) }}</span></td>
                        <td data-label="Owns">
                            @if($u->businesses_count || $u->accounts_count)
                                <span class="adu-owns">{{ $u->businesses_count }} business{{ $u->businesses_count === 1 ? '' : 'es' }}, {{ $u->accounts_count }} account{{ $u->accounts_count === 1 ? '' : 's' }}</span>
                            @else
                                <span class="adu-owns">—</span>
                            @endif
                        </td>
                        <td data-label="Package &amp; Subscription">
                            @forelse($u->businesses as $b)
                                @php
                                    $pay = $b->payments->first();
                                    if ($b->has_unlimited_access) {
                                        $pkgLabel = 'Unlimited access';
                                    } elseif ($b->has_manual_features) {
                                        $pkgLabel = 'Manual features';
                                    } else {
                                        $pkgLabel = $b->package?->name ?? 'No package';
                                    }
                                    if (! $pay) {
                                        [$subLabel, $subTone] = ['No payment', 'muted'];
                                    } elseif ($pay->payment_type === \Modules\Payment\Models\Payment::TYPE_FREE) {
                                        [$subLabel, $subTone] = ['Free', 'muted'];
                                    } elseif ($b->trial_ends_at) {
                                        [$subLabel, $subTone] = $b->trial_ends_at->isPast()
                                            ? ['Trial expired', 'bad']
                                            : ['Trial · ends '.$b->trial_ends_at->format('d M'), 'warn'];
                                    } else {
                                        $raw = $pay->stripe_subscription_status ?: $pay->payment_status;
                                        $subLabel = ucfirst(str_replace('_', ' ', $raw));
                                        $subTone = match ($raw) {
                                            'active', 'trialing', 'succeeded' => 'ok',
                                            'pending', 'processing', 'past_due', 'incomplete' => 'warn',
                                            default => 'bad',
                                        };
                                    }
                                @endphp
                                <div class="adu-pkg">
                                    <span class="adu-pkg-name">{{ $pkgLabel }}</span>
                                    <span class="adu-sub-badge adu-sub-badge--{{ $subTone }}">{{ $subLabel }}</span>
                                    @if($u->businesses->count() > 1)
                                        <div class="adu-pkg-biz">{{ $b->name }}</div>
                                    @endif
                                </div>
                            @empty
                                <span class="adu-owns">—</span>
                            @endforelse
                        </td>
                        <td data-label="Joined" style="font-size:12px;color:var(--muted);white-space:nowrap;"
                            title="{{ $u->created_at?->format('d M Y, H:i:s') }}">
                            {{ $u->created_at?->diffForHumans() }}
                            <div style="font-size:11px;color:var(--muted);margin-top:2px;">{{ $u->created_at?->format('d M Y · H:i') }}</div>
                        </td>
                        <td data-label="Status">
                            @if($isSelf)
                                <span class="adu-status-text is-active">Active</span>
                            @else
                                <form method="POST" action="{{ route('admin.users.toggle-status', $u) }}" class="adu-status-cell adu-toggle-form" data-user-name="{{ $u->name }}">
                                    @csrf
                                    @method('PATCH')
                                    <label class="adu-toggle">
                                        <input type="checkbox" class="adu-toggle-input" {{ $u->is_active ? 'checked' : '' }}
                                            aria-label="{{ $u->is_active ? 'Disable' : 'Enable' }} {{ $u->name }}">
                                        <span class="adu-toggle-track"></span>
                                    </label>
                                    <span class="adu-status-text {{ $u->is_active ? 'is-active' : 'is-inactive' }}">{{ $u->is_active ? 'Active' : 'Inactive' }}</span>
                                </form>
                            @endif
                            @if($u->deletion_requested_at)
                                {{-- Self-service "Delete account" (mobile app or /account-deletion). Finish it with Delete. --}}
                                <div class="adu-deletion-flag" title="Requested {{ $u->deletion_requested_at->format('d M Y, H:i') }}. Privacy policy: profile deleted within 30 days.">
                                    Deletion requested {{ $u->deletion_requested_at->diffForHumans() }}
                                </div>
                            @endif
                        </td>
                        <td>
                            <div style="display:flex;gap:6px;justify-content:flex-end;">
                                @if($u->businesses->isNotEmpty())
                                    @php
                                        $seatService ??= app(\Modules\Business\Services\UserSeatService::class);
                                        $businessOptions = $u->businesses->map(fn ($b) => [
                                            'id' => $b->id,
                                            'name' => $b->name,
                                            'package_id' => $b->package_id,
                                            'unlimited' => (bool) $b->has_unlimited_access,
                                            'manual' => (bool) $b->has_manual_features,
                                            'features' => $b->effectiveFeatureKeys(),
                                            'grace_days' => $b->payment_grace_days,
                                            'max_users_override' => $b->max_users_override,
                                            'users_used' => $seatService->used($b),
                                            'extra_users' => $seatService->extraSeats($b),
                                        ])->values();
                                    @endphp
                                    <button type="button" class="adu-act-btn adu-package-btn"
                                        data-businesses="{{ $businessOptions->toJson() }}">
                                        <i class="fa fa-box-open"></i> Package
                                    </button>
                                @endif
                                <button type="button" class="adu-act-btn adu-edit-btn"
                                    data-user-id="{{ $u->id }}"
                                    data-user-name="{{ $u->name }}"
                                    data-user-email="{{ $u->email }}"
                                    data-user-role="{{ $roleName }}"
                                    data-is-self="{{ $isSelf ? '1' : '0' }}">
                                    <i class="fa fa-pen"></i> Edit
                                </button>
                                <a href="{{ route('admin.users.show', $u) }}" class="adu-act-btn" style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;">
                                    <i class="fa fa-eye"></i> View
                                </a>
                                @unless($isSelf)
                                    <button type="button" class="adu-act-btn adu-act-btn--danger adu-delete-btn"
                                        data-action="{{ route('admin.users.destroy', $u) }}"
                                        data-user-name="{{ $u->name }}"
                                        data-user-email="{{ $u->email }}"
                                        data-owns="{{ ($u->businesses_count || $u->accounts_count) ? '1' : '0' }}"
                                        data-owns-label="{{ $u->businesses_count }} business{{ $u->businesses_count === 1 ? '' : 'es' }} and {{ $u->accounts_count }} account{{ $u->accounts_count === 1 ? '' : 's' }}">
                                        <i class="fa fa-trash"></i> Delete
                                    </button>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="adu-empty">
                                <div class="adu-empty-icon"><i class="fa fa-users"></i></div>
                                <p class="adu-empty-title">No users yet</p>
                                <p class="adu-empty-sub">Add the first account to get started.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($users->hasPages())
        <div style="margin-top:16px;">{{ $users->links() }}</div>
    @endif
</div>

<div id="aduModal" class="adu-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="aduModalTitle">
    <div class="adu-modal-backdrop" id="aduModalBackdrop"></div>
    <div class="adu-modal-shell">
        <div class="adu-modal-head">
            <div>
                <h2 class="adu-modal-title" id="aduModalTitle">Add User</h2>
                <p class="adu-modal-sub" id="aduModalSub">Create a new login for the platform</p>
            </div>
            <button type="button" class="adu-modal-close" id="aduModalClose" aria-label="Close">&times;</button>
        </div>
        <form id="aduForm" method="POST" action="{{ route('admin.users.store') }}">
            @csrf
            <input type="hidden" name="_method" id="aduFormMethod" value="POST">
            <div class="adu-modal-body">
                <div class="adu-field">
                    <label for="aduName">Full name</label>
                    <input type="text" id="aduName" name="name" required maxlength="255" value="{{ old('name') }}">
                    @error('name')<p class="adu-field-err">{{ $message }}</p>@enderror
                </div>
                <div class="adu-field">
                    <label for="aduEmail">Email</label>
                    <input type="email" id="aduEmail" name="email" required maxlength="255" value="{{ old('email') }}">
                    @error('email')<p class="adu-field-err">{{ $message }}</p>@enderror
                </div>
                <div class="adu-field">
                    <label for="aduPassword" id="aduPasswordLabel">Password</label>
                    <input type="password" id="aduPassword" name="password" autocomplete="new-password">
                    <p class="adu-field-hint" id="aduPasswordHint">At least 8 characters.</p>
                    @error('password')<p class="adu-field-err">{{ $message }}</p>@enderror
                </div>
                <div class="adu-field">
                    <label for="aduPasswordConfirm">Confirm password</label>
                    <input type="password" id="aduPasswordConfirm" name="password_confirmation" autocomplete="new-password">
                </div>
                <div class="adu-field">
                    <label for="aduRole">Role</label>
                    <select id="aduRole" name="role">
                        @foreach($roles as $roleOption)
                            <option value="{{ $roleOption }}" {{ $roleOption === 'user' ? 'selected' : '' }}>{{ ucfirst($roleOption) }}</option>
                        @endforeach
                    </select>
                    <p class="adu-field-hint" id="aduSelfRoleHint" style="display:none;">You cannot remove your own admin role.</p>
                    @error('role')<p class="adu-field-err">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="adu-modal-foot">
                <button type="button" class="adu-cancel-btn" id="aduModalCancel">Cancel</button>
                <button type="submit" class="adu-add-btn" id="aduSubmitBtn"><i class="fa fa-user-plus"></i> <span id="aduSubmitLabel">Add User</span></button>
            </div>
        </form>
    </div>
</div>

<div id="adpModal" class="adu-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="adpModalTitle">
    <div class="adu-modal-backdrop" id="adpModalBackdrop"></div>
    <div class="adu-modal-shell adp-modal-shell">
        <div class="adu-modal-head">
            <div>
                <h2 class="adu-modal-title" id="adpModalTitle">Assign Package</h2>
                <p class="adu-modal-sub" id="adpModalSub">Choose a package and fine-tune its features for this business.</p>
            </div>
            <button type="button" class="adu-modal-close" id="adpModalClose" aria-label="Close">&times;</button>
        </div>
        <form id="adpForm" method="POST" action="">
            @csrf
            <input type="hidden" name="_method" value="PUT">
            <div class="adu-modal-body">
                <div class="adu-field">
                    <label for="adpBusinessSelect">Business</label>
                    <select id="adpBusinessSelect"></select>
                    <p class="adu-field-hint" id="adpBusinessHint" style="display:none;">This user owns multiple businesses — pick which one to manage.</p>
                </div>
                <div class="adu-field">
                    <label for="adpPackage">Package</label>
                    <select id="adpPackage" name="package_id">
                        <option value="">No package (user must choose a plan on sign-in)</option>
                        <option value="manual">Manual — choose features individually</option>
                        @foreach($packages as $package)
                            <option value="{{ $package->id }}" data-features="{{ json_encode($package->features ?? []) }}" data-max-users="{{ $package->max_users }}">{{ $package->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="adu-field">
                    <label class="adp-check-row" style="text-transform:none;letter-spacing:0;font-weight:normal;">
                        <input type="checkbox" name="has_unlimited_access" id="adpUnlimited" value="1">
                        <span><strong>Unlimited access</strong> — grants every feature, ignoring the package below</span>
                    </label>
                </div>
                <div class="adu-field">
                    <label for="adpGraceDays">Payment grace period (days)</label>
                    <input type="number" id="adpGraceDays" name="payment_grace_days" min="0" max="{{ (int) config('subscription.max_grace_period_days', 365) }}" step="1"
                        placeholder="Default ({{ $defaultGraceDays }} {{ $defaultGraceDays === 1 ? 'day' : 'days' }})">
                    <p class="adu-field-hint">How long this business can use the app with an unpaid subscription before access is locked. Leave blank for the default of {{ $defaultGraceDays }} {{ $defaultGraceDays === 1 ? 'day' : 'days' }}. Changing it also moves the deadline of a bill that's already pending.</p>
                    @error('payment_grace_days')<p class="adu-field-err">{{ $message }}</p>@enderror
                </div>
                <div class="adu-field">
                    <label for="adpMaxUsers">User limit (max users)</label>
                    <input type="number" id="adpMaxUsers" name="max_users_override" min="1" max="100000" step="1" placeholder="Package default">
                    <p class="adu-field-hint">How many users this business can have (owner, members and open invitations). Leave blank to use the package's Max Users. Extra users the business bought are added on top. Lowering it removes nobody — it only blocks new invitations.</p>
                    <p class="adu-field-hint" id="adpMaxUsersUsage" style="font-weight:600;"></p>
                    @error('max_users_override')<p class="adu-field-err">{{ $message }}</p>@enderror
                </div>
                <div class="adu-field">
                    <label>Features</label>
                    <p class="adu-field-hint" style="margin:0 0 8px;">Checked features are available to this business. Untick to disable a feature the package includes; tick an extra one to grant it beyond the package.</p>
                    <div class="adp-feat-grid" id="adpFeatureGrid">
                        @foreach($featureCatalog as $key => $label)
                            <label class="adp-feat-check" data-feature-key="{{ $key }}">
                                <input type="checkbox" name="features[]" value="{{ $key }}" class="adp-f-feature">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="adu-modal-foot">
                <button type="button" class="adu-cancel-btn" id="adpModalCancel">Cancel</button>
                <button type="submit" class="adu-add-btn"><i class="fa fa-box-open"></i> Save Assignment</button>
            </div>
        </form>
    </div>
</div>

<div id="adcModal" class="adu-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="adcModalTitle">
    <div class="adu-modal-backdrop" id="adcModalBackdrop"></div>
    <div class="adu-modal-shell adc-modal-shell">
        <div class="adu-modal-head">
            <div>
                <h2 class="adu-modal-title" id="adcModalTitle">Disable account?</h2>
                <p class="adu-modal-sub">This takes effect immediately.</p>
            </div>
            <button type="button" class="adu-modal-close" id="adcModalClose" aria-label="Close">&times;</button>
        </div>
        <div class="adu-modal-body">
            <p id="adcModalMessage" class="adc-modal-message"></p>
        </div>
        <div class="adu-modal-foot">
            <button type="button" class="adu-cancel-btn" id="adcModalCancel">Cancel</button>
            <button type="button" class="adu-act-btn adu-act-btn--danger adc-confirm-btn" id="adcModalConfirm"><i class="fa fa-ban"></i> Disable account</button>
        </div>
    </div>
</div>

<div id="addModal" class="adu-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="addModalTitle">
    <div class="adu-modal-backdrop" id="addModalBackdrop"></div>
    <div class="adu-modal-shell adc-modal-shell">
        <form id="addForm" method="POST" action="">
            @csrf
            @method('DELETE')
            <input type="hidden" name="with_owned_data" id="addWithData" value="0">
            <div class="adu-modal-head">
                <div>
                    <h2 class="adu-modal-title" id="addModalTitle">Delete user?</h2>
                    <p class="adu-modal-sub">This cannot be undone.</p>
                </div>
                <button type="button" class="adu-modal-close" id="addModalClose" aria-label="Close">&times;</button>
            </div>
            <div class="adu-modal-body">
                <p id="addModalMessage" class="adc-modal-message"></p>
                <div class="adu-field" id="addConfirmField" style="display:none;margin-top:16px;">
                    <label for="addConfirmEmail">Type the user's email to confirm</label>
                    <input type="text" id="addConfirmEmail" name="confirm_email" autocomplete="off">
                </div>
            </div>
            <div class="adu-modal-foot">
                <button type="button" class="adu-cancel-btn" id="addModalCancel">Cancel</button>
                <button type="submit" class="adu-act-btn adu-act-btn--danger adc-confirm-btn" id="addModalConfirm"><i class="fa fa-trash"></i> Delete user</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal    = document.getElementById('aduModal');
    var backdrop = document.getElementById('aduModalBackdrop');
    var closeBtn = document.getElementById('aduModalClose');
    var cancelBtn= document.getElementById('aduModalCancel');
    var openBtn  = document.getElementById('aduOpenCreate');
    var form     = document.getElementById('aduForm');
    var methodEl = document.getElementById('aduFormMethod');
    var title    = document.getElementById('aduModalTitle');
    var sub      = document.getElementById('aduModalSub');
    var submitLabel = document.getElementById('aduSubmitLabel');
    var submitIcon  = document.getElementById('aduSubmitBtn').querySelector('i');
    var nameEl   = document.getElementById('aduName');
    var emailEl  = document.getElementById('aduEmail');
    var roleEl   = document.getElementById('aduRole');
    var passwordEl = document.getElementById('aduPassword');
    var passwordLabel = document.getElementById('aduPasswordLabel');
    var passwordHint = document.getElementById('aduPasswordHint');
    var selfRoleHint = document.getElementById('aduSelfRoleHint');
    var editingSelf = false;

    roleEl.addEventListener('change', function () {
        if (editingSelf && roleEl.value !== 'admin') {
            roleEl.value = 'admin';
        }
    });

    function openModal() { modal.classList.add('is-open'); document.body.style.overflow = 'hidden'; }
    function closeModal() { modal.classList.remove('is-open'); document.body.style.overflow = ''; }

    function setCreateMode() {
        methodEl.value = 'POST';
        form.action = '{{ route('admin.users.store') }}';
        title.textContent = 'Add User';
        sub.textContent   = 'Create a new login for the platform';
        submitLabel.textContent = 'Add User';
        submitIcon.className = 'fa fa-user-plus';
        passwordEl.required = true;
        passwordLabel.textContent = 'Password';
        passwordHint.textContent = 'At least 8 characters.';
        selfRoleHint.style.display = 'none';
        editingSelf = false;
        nameEl.value = '';
        emailEl.value = '';
        passwordEl.value = '';
        document.getElementById('aduPasswordConfirm').value = '';
        roleEl.value = 'user';    }

    openBtn.addEventListener('click', function () { setCreateMode(); openModal(); });
    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', closeModal);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });

    document.querySelectorAll('.adu-edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var userId = btn.getAttribute('data-user-id');
            var isSelf = btn.getAttribute('data-is-self') === '1';

            methodEl.value = 'PUT';
            form.action = '/admin/users/' + userId;
            title.textContent = 'Edit User';
            sub.textContent   = 'Update ' + btn.getAttribute('data-user-name');
            submitLabel.textContent = 'Save Changes';
            submitIcon.className = 'fa fa-floppy-disk';
            passwordEl.required = false;
            passwordLabel.textContent = 'New password';
            passwordHint.textContent = 'Leave blank to keep the current password.';

            nameEl.value = btn.getAttribute('data-user-name');
            emailEl.value = btn.getAttribute('data-user-email');
            passwordEl.value = '';
            document.getElementById('aduPasswordConfirm').value = '';
            roleEl.value = btn.getAttribute('data-user-role');
            editingSelf = isSelf;
            selfRoleHint.style.display = isSelf ? 'block' : 'none';
            openModal();
        });
    });
})();

(function () {
    var modal      = document.getElementById('adpModal');
    var backdrop   = document.getElementById('adpModalBackdrop');
    var closeBtn   = document.getElementById('adpModalClose');
    var cancelBtn  = document.getElementById('adpModalCancel');
    var form       = document.getElementById('adpForm');
    var sub        = document.getElementById('adpModalSub');
    var businessSelectEl = document.getElementById('adpBusinessSelect');
    var businessHintEl   = document.getElementById('adpBusinessHint');
    var packageEl  = document.getElementById('adpPackage');
    var unlimitedEl= document.getElementById('adpUnlimited');
    var graceEl    = document.getElementById('adpGraceDays');
    var maxUsersEl = document.getElementById('adpMaxUsers');
    var maxUsageEl = document.getElementById('adpMaxUsersUsage');
    var activeBusiness = null;
    var grid       = document.getElementById('adpFeatureGrid');
    var featureBoxes = document.querySelectorAll('.adp-f-feature');
    var currentBusinesses = [];

    function openModal() { modal.classList.add('is-open'); document.body.style.overflow = 'hidden'; }
    function closeModal() { modal.classList.remove('is-open'); document.body.style.overflow = ''; }

    function applyUnlimitedState() {
        // Unlimited access grants every feature, so reflect that in the grid immediately
        // instead of waiting for a save+reload. The pre-unlimited selections are stashed
        // on each checkbox so they come back if unlimited access is turned off again.
        var on = unlimitedEl.checked;
        grid.querySelectorAll('.adp-feat-check').forEach(function (row) {
            row.classList.toggle('is-disabled', on);
            var cb = row.querySelector('.adp-f-feature');
            if (on) {
                cb.dataset.prevChecked = cb.checked ? '1' : '0';
                cb.checked = true;
            } else if (cb.dataset.prevChecked !== undefined) {
                cb.checked = cb.dataset.prevChecked === '1';
            }
        });
    }

    // Populate the Package / Unlimited / Features fields for one business, and point
    // the form at that specific business's assignment endpoint.
    function applyBusiness(business) {
        form.action = '/admin/businesses/' + business.id + '/package';
        packageEl.value = business.manual ? 'manual' : (business.package_id ? String(business.package_id) : '');
        unlimitedEl.checked = !!business.unlimited;
        graceEl.value = business.grace_days === null || business.grace_days === undefined ? '' : business.grace_days;
        maxUsersEl.value = business.max_users_override === null || business.max_users_override === undefined ? '' : business.max_users_override;
        activeBusiness = business;
        updateMaxUsersHint();
        featureBoxes.forEach(function (cb) { cb.checked = business.features.indexOf(cb.value) !== -1; });
        applyUnlimitedState();
    }

    unlimitedEl.addEventListener('change', applyUnlimitedState);

    // Placeholder shows the selected package's own limit; the usage line shows
    // what the limit would be with the typed value + extra users already bought.
    function packageMaxUsers() {
        var opt = packageEl.options[packageEl.selectedIndex];
        var v = opt ? opt.getAttribute('data-max-users') : '';
        return v ? parseInt(v, 10) : null;
    }
    function updateMaxUsersHint() {
        var pkgMax = packageMaxUsers();
        maxUsersEl.placeholder = pkgMax ? 'Package default (' + pkgMax + ' users)' : 'Package default (unlimited)';
        if (!activeBusiness) { maxUsageEl.textContent = ''; return; }
        var typed = parseInt(maxUsersEl.value, 10);
        var included = typed > 0 ? typed : pkgMax;
        var extra = activeBusiness.extra_users || 0;
        var used = activeBusiness.users_used || 0;
        if (!included) {
            maxUsageEl.textContent = 'Currently ' + used + ' users · no limit';
            maxUsageEl.style.color = '';
            return;
        }
        var limit = included + extra;
        maxUsageEl.textContent = 'Currently ' + used + ' of ' + limit + ' users'
            + (extra ? ' (' + included + ' + ' + extra + ' bought extra)' : '')
            + (used > limit ? ' — over the limit, no new users can be invited' : used === limit ? ' — full' : '');
        maxUsageEl.style.color = used >= limit ? '#d97706' : '';
    }
    maxUsersEl.addEventListener('input', updateMaxUsersHint);
    packageEl.addEventListener('change', updateMaxUsersHint);

    packageEl.addEventListener('change', function () {
        // Manual keeps the current ticks so the admin can adjust them freely.
        if (packageEl.value === 'manual') return;
        var opt = packageEl.options[packageEl.selectedIndex];
        var features = [];
        try { features = JSON.parse(opt.getAttribute('data-features') || '[]'); } catch (e) {}
        featureBoxes.forEach(function (cb) { cb.checked = features.indexOf(cb.value) !== -1; });
    });

    businessSelectEl.addEventListener('change', function () {
        var business = currentBusinesses.filter(function (b) { return String(b.id) === businessSelectEl.value; })[0];
        if (business) applyBusiness(business);
    });

    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', closeModal);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });

    document.querySelectorAll('.adu-package-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var businesses = [];
            try { businesses = JSON.parse(btn.getAttribute('data-businesses') || '[]'); } catch (e) {}
            if (!businesses.length) return;

            currentBusinesses = businesses;
            sub.textContent = 'Choose a package and fine-tune its features for this business.';
            businessHintEl.style.display = businesses.length > 1 ? 'block' : 'none';

            businessSelectEl.innerHTML = '';
            businesses.forEach(function (b) {
                var opt = document.createElement('option');
                opt.value = b.id;
                opt.textContent = b.name;
                businessSelectEl.appendChild(opt);
            });
            businessSelectEl.value = businesses[0].id;
            applyBusiness(businesses[0]);

            openModal();
        });
    });
})();

(function () {
    var modal      = document.getElementById('adcModal');
    var backdrop   = document.getElementById('adcModalBackdrop');
    var closeBtn   = document.getElementById('adcModalClose');
    var cancelBtn  = document.getElementById('adcModalCancel');
    var confirmBtn = document.getElementById('adcModalConfirm');
    var messageEl  = document.getElementById('adcModalMessage');
    var pendingCheckbox = null;
    var pendingForm     = null;

    function openModal() { modal.classList.add('is-open'); document.body.style.overflow = 'hidden'; }
    function closeModal() { modal.classList.remove('is-open'); document.body.style.overflow = ''; }

    function cancel() {
        if (pendingCheckbox) pendingCheckbox.checked = true;
        pendingCheckbox = null;
        pendingForm = null;
        closeModal();
    }

    closeBtn.addEventListener('click', cancel);
    cancelBtn.addEventListener('click', cancel);
    backdrop.addEventListener('click', cancel);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('is-open')) cancel();
    });

    confirmBtn.addEventListener('click', function () {
        var form = pendingForm;
        pendingCheckbox = null;
        pendingForm = null;
        closeModal();
        if (form) form.submit();
    });

    document.querySelectorAll('.adu-toggle-form').forEach(function (form) {
        var checkbox = form.querySelector('.adu-toggle-input');
        checkbox.addEventListener('change', function () {
            if (!checkbox.checked) {
                pendingCheckbox = checkbox;
                pendingForm = form;
                messageEl.textContent = 'Disable ' + form.getAttribute('data-user-name') + '? They will be signed out immediately and won\'t be able to log in on the web or the desktop app.';
                openModal();
                return;
            }
            form.submit();
        });
    });
})();

(function () {
    var modal      = document.getElementById('addModal');
    var form       = document.getElementById('addForm');
    var messageEl  = document.getElementById('addModalMessage');
    var withDataEl = document.getElementById('addWithData');
    var fieldEl    = document.getElementById('addConfirmField');
    var emailEl    = document.getElementById('addConfirmEmail');
    var confirmBtn = document.getElementById('addModalConfirm');
    var expectedEmail = '';

    function openModal() { modal.classList.add('is-open'); document.body.style.overflow = 'hidden'; }
    function closeModal() { modal.classList.remove('is-open'); document.body.style.overflow = ''; }

    function syncConfirm() {
        if (fieldEl.style.display === 'none') { confirmBtn.disabled = false; return; }
        confirmBtn.disabled = emailEl.value.trim().toLowerCase() !== expectedEmail.toLowerCase();
    }

    ['addModalClose', 'addModalCancel', 'addModalBackdrop'].forEach(function (id) {
        document.getElementById(id).addEventListener('click', closeModal);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });
    emailEl.addEventListener('input', syncConfirm);

    document.querySelectorAll('.adu-delete-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var name = btn.getAttribute('data-user-name');
            var owns = btn.getAttribute('data-owns') === '1';
            expectedEmail = btn.getAttribute('data-user-email');

            form.action = btn.getAttribute('data-action');
            withDataEl.value = owns ? '1' : '0';
            emailEl.value = '';
            fieldEl.style.display = owns ? 'block' : 'none';
            messageEl.textContent = owns
                ? 'Delete ' + name + '? They own ' + btn.getAttribute('data-owns-label') + '. Everything in them (sales, products, customers, payments, files and more) will be permanently deleted along with the login.'
                : 'Delete ' + name + ' (' + expectedEmail + ')? Their login is removed and they are signed out of the web and desktop app immediately.';
            syncConfirm();
            openModal();
            if (owns) emailEl.focus();
        });
    });
})();
</script>
@endsection
