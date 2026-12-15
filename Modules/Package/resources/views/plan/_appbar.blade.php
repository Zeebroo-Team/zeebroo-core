@php
    $appbarUser = auth()->user();
    $appbarUserLabel = $appbarUser?->name ?: $appbarUser?->email;
@endphp
<header class="pl-appbar">
    <div class="pl-appbar-inner">
        <div class="pl-top-biz">
            <span class="pl-top-avatar">{{ mb_strtoupper(mb_substr($business->name ?? 'Z', 0, 1)) }}</span>
            <span class="pl-top-text">
                <strong>{{ $business->name }}</strong>
                @if($appbarUserLabel)<small>{{ $appbarUserLabel }}</small>@endif
            </span>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="pl-signout" type="submit"><i class="fa fa-right-from-bracket"></i> Sign out</button>
        </form>
    </div>
</header>
