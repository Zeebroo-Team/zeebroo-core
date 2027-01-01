{{-- The top of guest-page.blade.php: on the cover photo or below it, as the template wants. --}}
<header>
  @if ($info['logo'])<img src="{{ $info['logo'] }}" alt="">@endif
  <div>
    @if ($info['show_name'])<p class="hotel">{{ $info['hotel'] }}</p>@endif
    <h1>Room {{ $info['room'] }}</h1>
    @if ($info['welcome'])<p class="welcome">{{ $info['welcome'] }}</p>@endif
    <p id="leaves"@if (! $after) hidden @endif>@if ($after)Your stay is until {{ $sample['leaves'] }}@endif</p>
  </div>
</header>
