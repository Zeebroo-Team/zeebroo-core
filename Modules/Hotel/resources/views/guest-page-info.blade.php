{{-- Hotel info, a part of guest-page.blade.php. Before the code it is on the page, after it in a window. --}}
<section id="info"@if ($after && $open !== 'info') hidden @endif>
<h2>Hotel information</h2>
<div class="card">
  @foreach (['Breakfast' => $info['breakfast'], 'Check-in from' => $info['check_in'], 'Check-out until' => $info['check_out']] as $label => $value)
    @if ($value)<div class="row"><span class="k">{{ $label }}</span><span class="v">{{ $value }}</span></div>@endif
  @endforeach
  @foreach (['Good to know' => $info['about'], 'Hotel rules' => $info['rules']] as $label => $value)
    @if ($value)<div class="row"><div><b>{{ $label }}</b><div class="text">{{ $value }}</div></div></div>@endif
  @endforeach
</div>
</section>
