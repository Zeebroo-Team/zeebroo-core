{{-- My bill, a part of guest-page.blade.php. Only to look at. It comes from /bill when the guest opens the tab.
     $preview: the desktop window shows an example, never a real bill. $open: this tab is the one on screen. --}}
<style>
#bill .row>:last-child:not(:first-child){flex-shrink:0;text-align:right;max-width:50%;overflow-wrap:anywhere}#bill .row{align-items:flex-start}#sums .row{min-height:0;padding-block:9px}#sums .row+.row{border-top:0}
#sums .big{font-weight:600}#due{margin-top:10px;font-size:calc(19px*var(--s));font-weight:600}#due .row{align-items:center}#billrooms{margin:0 4px 10px}
</style>
<section class="panel" id="bill"@if (! $open) hidden @endif>
  <p class="hint" id="billrooms" hidden></p>
  <div class="card" id="billlines">
    @if ($preview) @foreach ([['Double, 2 nights', '1 room x 2 nights', 20000], ['Laundry', 'Example', 1500]] as [$name, $text, $amount])<div class="row"><div><b>{{ $name }}</b><small>{{ $text }}</small></div><span>{{ $sample['money']($amount) }}</span></div>@endforeach @endif
  </div>
  <div id="billend"@if (! $preview) hidden @endif>
    <div class="card" id="sums" style="margin-top:10px">
      @if ($preview)<div class="row big"><span>Total</span><span>{{ $sample['money'](21500) }}</span></div><div class="row"><span>Paid, Cash</span><span>- {{ $sample['money'](5000) }}</span></div>@endif
    </div>
    <div class="card" id="due">@if ($preview)<div class="row"><span>To pay</span><span>{{ $sample['money'](16500) }}</span></div>@endif</div>
    <p class="hint">This is your bill until now. What you ask for comes on it when it is done. You pay at reception.</p>
  </div>
</section>
