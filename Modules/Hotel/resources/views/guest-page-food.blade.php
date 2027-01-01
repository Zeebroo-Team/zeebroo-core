{{-- Order food, a part of guest-page.blade.php. The dishes come from /menu when the guest opens the tab.
     $preview: the desktop window shows an example, without scripts. $open: this tab is the one on screen. --}}
<style>
#food .grp>h2{margin-top:18px}#food .grp:first-child>h2{margin-top:10px}
/* Search and the groups stay on top while the dishes scroll */
#find{position:sticky;top:0;z-index:2;margin:-14px -16px 0;padding:12px 16px 10px;background:var(--soft)}
.cats{display:flex;gap:8px;margin:0 -16px;padding:0 16px;overflow-x:auto;scrollbar-width:none}.cats::-webkit-scrollbar{display:none}#search+.cats{margin-top:10px}#search{display:block;min-height:46px;-webkit-appearance:none;appearance:none}
.dish{align-items:flex-start;flex-wrap:wrap}.dish>.pic{width:96px;height:96px;border-radius:12px;object-fit:cover;flex-shrink:0}.dish>.what{flex:1 1 120px;min-width:0}
.foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-top:6px}.foot>span{font-weight:600;white-space:nowrap}.dish .buy{flex:none;min-width:84px;min-height:44px;padding:8px 14px;background:var(--soft);color:var(--accent)}
@media (max-width:359.98px){.dish>.pic{width:72px;height:72px}.dish .buy{min-width:70px;padding-inline:10px}}
#gobasket{display:flex;align-items:center;justify-content:space-between;gap:12px;text-align:left}#gobasket b{flex:none}
.pick{flex:1 0 100%}.pick fieldset{border:0;padding:0;margin:0 0 14px;min-width:0}.pick legend{font-weight:600;padding:0;margin-bottom:4px}.pick legend span{color:var(--muted);font-weight:400;font-size:calc(14px*var(--s))}
.pick label{display:flex;align-items:center;gap:12px;min-height:44px}.pick label span{flex:1;overflow-wrap:anywhere}.pick input{width:22px;height:22px;flex-shrink:0;accent-color:var(--accent)}
#sum{font-weight:600}
</style>
<form class="panel" id="food"@if (! $open) hidden @endif>
  <div id="find"@if (! $preview) hidden @endif>
    <input type="search" id="search" aria-label="Search the menu" placeholder="Search the menu" autocomplete="off" enterkeyhint="search">
    <div class="cats" id="cats" role="group" aria-label="Groups of the menu">@if ($preview)@foreach (['Main dishes', 'Desserts', 'Drinks'] as $name)<button type="button" class="chip{{ $loop->first ? ' on' : '' }}">{{ $name }}</button>@endforeach @endif</div>
  </div>
  <div id="dishes">
    @if ($preview)<section class="grp"><h2>Main dishes</h2><div class="card">
      @foreach (['Chicken Kottu', 'Vegetable Fried Rice'] as $name)<div class="row dish"><div class="what"><b>{{ $name }}</b><div class="foot"><span>Example</span><button type="button" class="buy">Add</button></div></div></div>@endforeach
    </div></section>@endif
  </div>
  <button type="button" class="main" id="gobasket" hidden></button>
  <section id="basket" hidden>
    <h2>Your order</h2>
    <div class="card" id="lines"></div>
    <textarea id="wish" maxlength="300" aria-label="Note for the kitchen" placeholder="Note for the kitchen. For example: not spicy, no nuts"></textarea>
    <button class="main">Send order</button>
    <p class="hint" id="foodcost"></p>
  </section>
</form>
