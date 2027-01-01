{{-- Order food, a part of guest-page.blade.php. The dishes come from /menu when the guest opens the tab.
     $preview: the desktop window shows an example, without scripts. $open: this tab is the one on screen. --}}
<style>
#food details{margin-bottom:10px}#food summary{display:flex;justify-content:space-between;gap:12px;padding:14px 16px;min-height:52px;font-weight:600;cursor:pointer;list-style:none}
#food summary::-webkit-details-marker{display:none}#food summary::after{content:"+";color:var(--accent);font-size:calc(20px*var(--s));line-height:1}#food details[open] summary::after{content:"-"}
#food details>.row{border-top:1px solid var(--line)}
.dish{align-items:flex-start;flex-wrap:wrap}.dish>.pic{width:64px;height:64px;border-radius:10px;object-fit:cover;flex-shrink:0}.dish>.what{flex:1 1 130px;min-width:0}
.dish .buy{min-height:44px;padding:8px 14px;background:var(--soft);color:var(--accent)}
.pick{flex:1 0 100%}.pick fieldset{border:0;padding:0;margin:0 0 14px;min-width:0}.pick legend{font-weight:600;padding:0;margin-bottom:4px}.pick legend span{color:var(--muted);font-weight:400;font-size:calc(14px*var(--s))}
.pick label{display:flex;align-items:center;gap:12px;min-height:44px}.pick label span{flex:1;overflow-wrap:anywhere}.pick input{width:22px;height:22px;flex-shrink:0;accent-color:var(--accent)}
#sum{font-weight:600}
.msg.float{position:fixed;left:16px;right:16px;bottom:calc(16px + env(safe-area-inset-bottom));z-index:5;max-width:488px;margin:0 auto;border:1px solid var(--line);box-shadow:0 6px 24px rgba(0,0,0,.25)}
</style>
<form class="panel" id="food"@if (! $open) hidden @endif>
  <div id="dishes">
    @if ($preview)<details class="card" open><summary>Main dishes</summary>
      @foreach (['Chicken Kottu', 'Vegetable Fried Rice'] as $name)<div class="row dish"><div class="what"><b>{{ $name }}</b><small>Example</small></div><button type="button" class="buy">Add</button></div>@endforeach
    </details>@endif
  </div>
  <section id="basket" hidden>
    <h2>Your order</h2>
    <div class="card" id="lines"></div>
    <textarea id="wish" maxlength="300" aria-label="Note for the kitchen" placeholder="Note for the kitchen. For example: not spicy, no nuts"></textarea>
    <button class="main">Send order</button>
    <p class="hint" id="foodcost"></p>
  </section>
</form>
