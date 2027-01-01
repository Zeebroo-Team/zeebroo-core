{{-- The requests of the guest, a part of guest-page.blade.php. On a phone they open in a window. --}}
<section id="mine"@if (! $mine && $open !== 'mine') hidden @endif><h2>My requests</h2><div class="card" id="list">
  @foreach ($mine as $m)<div class="row"><div><b>{{ $m['name'] }}</b><small>Example</small></div><span class="st {{ $m['tone'] }}">{{ $m['status'] }}</span></div>@endforeach
</div></section>
