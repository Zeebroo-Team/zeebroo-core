{{-- Book a tour or taxi, a part of guest-page.blade.php. The services and days come from /tours when the guest opens the tab.
     $preview: the desktop window shows the real services of the hotel, without scripts. $open: this tab is the one on screen. --}}
<style>
#trips label{cursor:pointer}#trips input{width:22px;height:22px;flex-shrink:0;padding:0;accent-color:var(--accent)}#trips label>div{flex:1;min-width:0}#trips label>span{flex-shrink:0;text-align:right;max-width:50%}
.two{display:grid;grid-template-columns:6fr 5fr;gap:10px}.two>*,.fld{min-width:0}.fld{display:block;margin-top:12px;font-weight:600}.fld input,.fld select{display:block;width:100%;min-height:48px;margin-top:6px;font-weight:400}
select{font:inherit;color:inherit;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:12px 14px}.fld input[type=time]{-webkit-appearance:none;appearance:none}
@if ($info['look'])select{border-radius:var(--btn)}@endif
</style>
<form class="panel" id="tour"@if (! $open) hidden @endif>
  <div class="card" id="trips" role="radiogroup" aria-label="Tours and taxis">
    @if ($preview) @foreach ($sample['services'] as $s)<label class="row"><input type="radio" name="trip"@if ($loop->first) checked @endif><div><b>{{ $s['name'] }}</b></div><span>{{ $s['price'] }}</span></label>@endforeach @endif
  </div>
  <div id="tripform"@if (! $preview) hidden @endif>
    <div class="two">
      <label class="fld">Day<select id="tripday">@if ($preview)<option>Tomorrow</option>@endif</select></label>
      <label class="fld">Time<input type="time" id="triptime"@if ($preview) value="09:00" @endif></label>
    </div>
    <label class="fld">Where should it pick you up?<input id="trippick" maxlength="150" placeholder="Hotel lobby" autocomplete="off"></label>
    <div class="card" style="margin-top:12px">
      <div class="row"><b>How many people?</b><div class="step"><button type="button" id="tripless" aria-label="Fewer people">-</button><output id="trippeople" aria-label="People">2</output><button type="button" id="tripmore" aria-label="More people">+</button></div></div>
      <div class="row" id="triptotal" @if ($preview) hidden @endif><b>Price</b><b></b></div>
    </div>
    <textarea id="tripnote" maxlength="300" aria-label="Note" placeholder="Note. For example: 3 large bags, a child seat"></textarea>
    <button class="main">Ask reception to book it</button>
    <p class="hint">It is booked when reception accepts it. You see the answer here.</p>
  </div>
</form>
