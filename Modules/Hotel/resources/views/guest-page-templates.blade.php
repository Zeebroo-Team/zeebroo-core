{{-- The look of guest-page.blade.php with a template: CSS only, inside its <style>. The templates are in GuestPageCatalog.
     The room card has the same shapes: CARD_CSS in electron_app/renderer/js/hotel-guest-page.js. --}}
:root{@foreach ($look['vars'] as $k => $val)--{{ $k }}:{{ $val }};@endforeach--rad:14px;--btn:12px;--cb:0 solid transparent;--cs:none;color-scheme:{{ $look['dark'] ? 'dark' : 'light' }}}
body{background:var(--card);font-family:"{{ $look['font']['body'] }}","Segoe UI",Roboto,"Noto Sans","Noto Sans Sinhala","Noto Sans Tamil",Arial,sans-serif}
h1,h2{font-family:"{{ $look['font']['head'] }}","Noto Sans Sinhala","Noto Sans Tamil",{{ $look['font']['kind'] }};letter-spacing:0;overflow-wrap:anywhere}
h1{font-size:calc(32px*var(--s))}h2{font-size:calc(20px*var(--s))}
.bg{position:fixed;inset:0;z-index:-1;overflow:hidden;background:{!! $look['bg'] !!}}
.bg img{display:block;width:100%;height:100%;object-fit:cover}.bg i{position:absolute;inset:0;background:{{ $look['shade']['color'] }};opacity:{{ $look['shade']['part'] }}}
/* The photo of the hotel. The desktop window changes these variables while somebody moves the photo */
.ph{object-position:var(--px) var(--py);transform:scale(var(--pz));transform-origin:var(--px) var(--py)}
@if ($look['behind']).bg .tint{background:{!! $look['tint'] !!};opacity:calc(var(--pd)*2)}.bg .dim{background:#000;opacity:calc((var(--pd) - .5)*1.4)}@endif

.card,.tile{border-radius:var(--rad);border:var(--cb);box-shadow:var(--cs)}
button,.btn{border-radius:var(--btn)}textarea,input,select{border-radius:var(--btn)}.msg{border-radius:var(--rad)}
.welcome{margin-top:6px;white-space:pre-line}
/* The cover photo. over: the title is on it, so it grows with a long welcome text */
.cover{position:relative;isolation:isolate;overflow:hidden;max-width:1100px;margin:0 auto}.cover>img{display:block;width:100%;height:calc(200px*var(--ph)*var(--short));object-fit:cover}
.cover::before{content:"";position:absolute;inset:0;z-index:1;background:#000;opacity:calc(var(--pd)*.8)}.cover.over::before{opacity:calc((var(--pd) - .5)*1.4)}
.cover.over{display:flex;flex-direction:column;justify-content:flex-end;min-height:calc(330px*var(--ph)*var(--short));padding:calc(120px*var(--ph)*var(--short)) 20px 26px}
.cover.over>img{position:absolute;inset:0;height:100%}.cover.over::after{content:"";position:absolute;inset:0;z-index:1;opacity:calc(var(--pd)*2);background:linear-gradient(180deg,rgba(0,0,0,.1),rgba(0,0,0,.25) 40%,rgba(0,0,0,.78))}
.cover.over header{position:relative;z-index:2;margin:0;color:#fff;text-shadow:0 1px 10px rgba(0,0,0,.55)}.cover.over header p{color:inherit}
/* Items as tiles */
.grid #items{display:grid;grid-template-columns:1fr 1fr;gap:10px;background:none;border:0;box-shadow:none;border-radius:0;overflow:visible}
.grid #items .row{flex-direction:column;align-items:stretch;gap:10px;padding:14px 8px 8px;background:var(--card);border-radius:var(--rad);border:var(--cb);box-shadow:var(--cs);text-align:center}
.grid #items .step{justify-content:space-between}
@if ($look['dark'] || $look['over'])header img{padding:10px;border-radius:14px;background:#fff}@endif{{-- most logos are made for white paper --}}

@if ($look['home'] === 'rows')
.tiles,.tiles[data-n="3"]{grid-template-columns:1fr}.tile,.tile:last-child:nth-child(odd){flex-direction:row;align-items:center;gap:14px;min-height:68px;padding:12px 16px}@media (max-width:699.98px){.tiles{gap:8px}.tile,.tile:last-child:nth-child(odd){min-height:56px;padding:8px 14px}}
.tile::after{content:"";flex:none;width:9px;height:9px;margin-left:auto;border:solid var(--muted);border-width:2px 2px 0 0;transform:rotate(45deg)}
@elseif ($look['home'] === 'icons')
.tiles{grid-template-columns:repeat(3,1fr);gap:18px 8px;margin-top:20px}.tile,.tile:last-child:nth-child(odd){grid-column:auto;flex-direction:column;align-items:center;gap:7px;padding:4px 2px;text-align:center;background:none;border:0;box-shadow:none}
.tile b{font-size:calc(13px*var(--s));font-weight:500}.tile small{display:none}.tile .ic{width:62px;height:62px;border-radius:16px;box-shadow:0 4px 12px rgba(0,0,0,.16)}.tile .ic svg{width:32px;height:32px}
@endif
@if (in_array($look['key'], ['mac', 'ios'], true))
/* Each service has its own colour */
.ic{background:var(--c,var(--accent));color:#fff}[data-tab=ask]{--c:linear-gradient(#ffb02e,#f08300)}[data-tab=food]{--c:linear-gradient(#ff6a5e,#e0302a)}[data-tab=tour]{--c:linear-gradient(#45cf68,#1f9d45)}[data-tab=bill]{--c:linear-gradient(#7d7aff,#4f4bd0)}[data-tab=problem]{--c:linear-gradient(#a0a0a8,#6b6b73)}[data-tab=info]{--c:linear-gradient(#41a5ff,#0067d6)}
main>.card,#open>.card,#mine .card,.call{background:color-mix(in srgb,var(--card) 74%,transparent);-webkit-backdrop-filter:blur(24px) saturate(1.6);backdrop-filter:blur(24px) saturate(1.6)}
@endif

@switch($look['key'])
@case('grand')
:root{--rad:3px;--btn:3px;--cb:1px solid color-mix(in srgb,var(--accent) 38%,transparent)}
.cover.over{min-height:calc(400px*var(--ph)*var(--short))}.cover.over::after{background:linear-gradient(180deg,rgba(13,16,23,.15),rgba(13,16,23,.3) 40%,#0f131b)}
.hotel{text-transform:uppercase;letter-spacing:.24em;font-size:calc(13px*var(--s))}.cover.over header .hotel{color:var(--accent)}
h1{font-size:calc(50px*var(--s));font-weight:500}h1::after{content:"";display:block;width:70px;height:1px;margin:12px auto;background:var(--accent)}
h2{color:var(--accent);font-weight:500;font-size:calc(25px*var(--s))}.ic{background:none;border:1px solid var(--accent);border-radius:50%}
.main,.call{text-transform:uppercase;letter-spacing:.08em;font-size:calc(14px*var(--s))}.call{border:var(--cb)}
@break
@case('villa')
:root{--rad:18px;--btn:14px;--cs:0 6px 24px rgba(90,65,35,.1)}
.cover>img{height:calc(300px*var(--ph)*var(--short))}.cover+main{padding-top:0}header{padding:24px 18px 20px;background:var(--card);border-radius:24px;box-shadow:0 10px 34px rgba(90,65,35,.16)}
.cover+main header{position:relative;margin-top:-84px}h1,h2{color:var(--accent)}.hotel{letter-spacing:.06em}
@break
@case('forest')
:root{--rad:20px;--btn:99px;--cb:1px solid rgba(255,255,255,.16)}
header{padding:70px 0 20px;text-shadow:0 1px 12px rgba(0,0,0,.6)}header p{color:inherit}h1{font-size:calc(44px*var(--s));font-weight:800}h2{text-shadow:0 1px 8px rgba(0,0,0,.5)}
main>.card,#open>.card,#mine .card,.tile,.call{background:color-mix(in srgb,var(--card) 62%,transparent);-webkit-backdrop-filter:blur(16px);backdrop-filter:blur(16px)}textarea{border-radius:var(--rad)}
.call{border:var(--cb)}.row .k,.tile small,.row small{color:color-mix(in srgb,var(--text) 85%,transparent)}
@break
@case('ocean')
:root{--rad:20px;--btn:99px;--cs:0 6px 20px rgba(13,59,79,.1)}
.cover.over{min-height:calc(360px*var(--ph)*var(--short));padding-bottom:58px}.cover.over::after{background:linear-gradient(180deg,rgba(4,42,64,.05),rgba(4,42,64,.15) 40%,rgba(4,42,64,.72))}
header{display:flex;flex-direction:column;align-items:flex-start;text-align:left}header img{margin:0 0 12px}h1{font-size:calc(38px*var(--s))}
.cover.over+main{position:relative;z-index:0;margin-top:-30px;padding-top:30px}.cover.over+main::before{content:"";position:absolute;z-index:-1;inset:0 calc(50% - 50vw) auto;height:120px;max-width:1100px;margin:0 auto;border-radius:30px 30px 0 0;background:#fff;-webkit-mask:linear-gradient(#000 40%,transparent);mask:linear-gradient(#000 40%,transparent)}
.ic{border-radius:50%}textarea{border-radius:var(--rad)}
@break
@case('hills')
:root{--rad:12px;--btn:10px;--cb:1px solid var(--line)}
.cover{width:calc(100% - 32px);max-width:588px;margin-top:16px;border-radius:20px}.cover>img{height:calc(230px*var(--ph)*var(--short))}header{padding-bottom:4px}h1,h2{color:var(--accent)}h1{font-size:calc(38px*var(--s))}
header div::after{content:"";display:block;width:56px;height:3px;margin:14px auto 0;border-radius:3px;background:var(--accent)}
@break
@case('safari')
:root{--rad:10px;--btn:8px;--cb:1px solid rgba(232,160,76,.22)}
.cover.over{min-height:calc(370px*var(--ph)*var(--short))}.cover.over::after{background:linear-gradient(180deg,rgba(42,29,19,.1),rgba(42,29,19,.3) 40%,#2b1e14)}header{text-align:left}header img{margin:0 0 12px}
h1{font-size:calc(46px*var(--s));text-transform:uppercase;line-height:1.05}.cover.over header .hotel{color:var(--accent);font-weight:600}h2{text-transform:uppercase;letter-spacing:.04em}
@break
@case('mac')
:root{--rad:14px;--btn:9px;--cb:1px solid rgba(255,255,255,.6);--cs:0 8px 30px rgba(60,40,110,.14)}
header{position:relative;padding:50px 18px 20px;border-radius:16px;border:var(--cb);box-shadow:0 14px 44px rgba(60,40,110,.22);background:linear-gradient(rgba(0,0,0,.05),rgba(0,0,0,.05)) 0 0/100% 34px no-repeat,color-mix(in srgb,var(--card) 76%,transparent);-webkit-backdrop-filter:blur(24px) saturate(1.6);backdrop-filter:blur(24px) saturate(1.6)}
header::before{content:"";position:absolute;left:14px;top:11px;width:52px;height:12px;background:radial-gradient(circle at 6px 6px,#ff5f57 5.5px,transparent 6px),radial-gradient(circle at 26px 6px,#febc2e 5.5px,transparent 6px),radial-gradient(circle at 46px 6px,#28c840 5.5px,transparent 6px)}
h1{font-size:calc(28px*var(--s));font-weight:700}h2{font-size:calc(15px*var(--s))}
.tiles{padding:16px 8px;border-radius:22px;border:var(--cb);box-shadow:var(--cs);background:color-mix(in srgb,var(--card) 48%,transparent);-webkit-backdrop-filter:blur(24px);backdrop-filter:blur(24px)}
@break
@case('ios')
:root{--rad:18px;--btn:14px}
header{text-align:left}header img{margin:0 0 12px}h1{font-size:calc(36px*var(--s));font-weight:800;letter-spacing:-.02em}h2{font-weight:700}
.main{min-height:52px}.win{border-radius:26px 26px 0 0}
@break
@case('zeebroo')
:root{--rad:14px;--btn:10px;--cb:1px solid rgba(37,99,235,.14);--cs:0 4px 14px rgba(15,40,100,.07)}
header{display:flex;align-items:center;gap:16px;padding:20px 18px;text-align:left;color:var(--on);border-radius:18px;background:repeating-linear-gradient(115deg,rgba(255,255,255,.09) 0 14px,transparent 14px 36px),var(--accent);box-shadow:0 10px 26px color-mix(in srgb,var(--accent) 32%,transparent)}
header p{color:inherit}header img{width:64px;height:64px;margin:0;padding:8px;flex-shrink:0;border-radius:14px;background:#fff}h1{font-size:calc(27px*var(--s));font-weight:800}
.tile{align-items:center;text-align:center}.tile .ic{background:var(--accent);color:var(--on)}
@break
@case('simple')
:root{--rad:16px;--btn:14px}
h1{font-size:calc(36px*var(--s));font-weight:800}.tile b{font-size:calc(17px*var(--s))}.tile .ic{background:var(--accent);color:var(--on);border-radius:50%}.main{min-height:56px}textarea,input,select{background:#fff}
@break
@case('decent')
:root{--rad:12px;--btn:10px;--cb:1px solid var(--line)}
header{padding:24px 18px;background:var(--card);border-radius:12px;border:var(--cb);border-top:4px solid var(--accent)}h1,h2{color:var(--accent)}
@break
@case('business')
:root{--rad:8px;--btn:8px;--cb:1px solid var(--line)}
header{display:flex;align-items:center;gap:16px;margin:calc(-1*var(--top)) calc(50% - 50vw) 22px;padding:22px max(16px,calc(50vw - 260px));text-align:left;background:var(--accent);color:var(--on)}
header p{color:inherit}header img{width:60px;height:60px;margin:0;padding:7px;flex-shrink:0;border-radius:8px;background:#fff}h1{font-size:calc(26px*var(--s));font-weight:700}h2{font-size:calc(16px*var(--s))}
.cover+main header{margin-top:calc(-1*var(--top))}.tiles{gap:0;border:var(--cb);border-radius:var(--rad);overflow:hidden;background:var(--card)}.tile{border:0;border-radius:0}.tile+.tile{border-top:1px solid var(--line)}
@break
@case('spa')
:root{--rad:28px;--btn:99px;--cs:0 8px 30px rgba(93,111,82,.1)}
header{padding:26px 0 10px}header .hotel{letter-spacing:.16em;text-transform:uppercase;font-size:calc(13px*var(--s))}h1{font-size:calc(48px*var(--s));font-weight:500}h2{font-weight:500;font-size:calc(26px*var(--s))}h1,h2{color:var(--accent)}
.tile{align-items:center;padding:22px 12px;text-align:center}.ic{border-radius:50%}textarea{border-radius:22px}
@break
@case('classic')
:root{--rad:8px;--btn:8px;--cb:1px solid var(--line)}
header{padding-bottom:18px;border-bottom:4px double var(--accent)}h1,h2{color:var(--accent)}#mine h2{text-align:center}
@break
@case('modern')
:root{--rad:18px;--btn:99px;--cs:0 6px 22px rgba(15,23,42,.08)}
header{display:flex;align-items:center;gap:16px;padding:18px;text-align:left;background:var(--card);border-radius:22px;box-shadow:var(--cs)}
header img{width:64px;height:64px;margin:0;flex-shrink:0}h1{font-size:calc(26px*var(--s))}textarea{border-radius:var(--rad)}
@break
@case('beach')
:root{--rad:22px;--btn:99px;--cs:0 4px 16px rgba(11,60,73,.1)}
header{margin:calc(-1*var(--top)) -16px 26px;padding:30px 20px 46px;background:var(--accent);color:var(--on);border-radius:0 0 50% 50%/0 0 44px 44px}
header p{color:inherit}header img{padding:8px;border-radius:18px;background:#fff}textarea{border-radius:var(--rad)}
@break
@case('luxury')
:root{--rad:2px;--btn:2px;--cb:1px solid color-mix(in srgb,var(--accent) 45%,transparent)}
header{padding:14px 0 22px}header .hotel{color:var(--accent);text-transform:uppercase;letter-spacing:.22em;font-size:calc(13px*var(--s))}
h1{font-size:calc(44px*var(--s));font-weight:500}h1::after{content:"";display:block;width:90px;height:1px;margin:14px auto;background:var(--accent)}
h2{color:var(--accent);font-weight:500;font-size:calc(25px*var(--s))}#mine h2{text-align:center}.ic{background:none;border:1px solid var(--accent);border-radius:50%}
.main,.call{text-transform:uppercase;letter-spacing:.08em;font-size:calc(14px*var(--s))}.call{border:var(--cb)}
@break
@case('nature')
:root{--rad:22px 6px;--btn:16px 4px;--cb:1px solid var(--line)}
header{display:flex;align-items:center;gap:16px;text-align:left}header img{width:76px;height:76px;margin:0;padding:8px;flex-shrink:0;border-radius:50%;background:#fff}
h1,h2{color:var(--accent)}#mine h2{padding-left:12px;border-left:4px solid var(--accent)}.ic{border-radius:14px 4px}
@break
@case('heritage')
:root{--rad:6px;--btn:6px;--cb:1px solid var(--line)}
header{padding:52px 34px 24px;background:var(--card);border:2px solid var(--accent);border-radius:190px 190px 8px 8px;outline:1px solid var(--accent);outline-offset:-9px}
.cover+main{padding-top:0}.cover+main header{position:relative;margin-top:-56px}
h1,h2{color:var(--accent)}#mine h2{display:flex;align-items:center;gap:12px}#mine h2::after{content:"";flex:1;height:1px;background:var(--accent)}.card,.tile{border-top:3px solid var(--accent)}
.grid #items .row{border-top:3px solid var(--accent)}
@break
@case('night')
:root{--rad:12px;--btn:10px}
header{text-align:left}header img{margin:0 0 14px}h1{font-size:calc(30px*var(--s))}
#mine h2{font-size:calc(13px*var(--s));text-transform:uppercase;letter-spacing:.08em;font-weight:600}
@break
@case('minimal')
:root{--rad:0;--btn:0}
header{text-align:left;margin-bottom:28px}header img{margin:0 0 18px}h1{font-size:calc(46px*var(--s));font-weight:800;letter-spacing:-.03em;line-height:1.05}
.card{border-top:2px solid var(--text)}main .row{padding-inline:4px}main .pad{padding-inline:0}.tiles{gap:0;border-top:2px solid var(--text)}.tile{padding-inline:4px;border-bottom:1px solid var(--line)}.ic{background:none}
.grid #items .row{border:1px solid var(--line);padding-inline:8px}.call{border:2px solid var(--accent)}.msg{border:1px solid var(--line)}
@break
@endswitch
/* On a phone the top is short, so the buttons are on the first screen */
@media (max-width:699.98px){
@if (in_array($look['key'], ['grand', 'luxury', 'spa', 'minimal', 'safari'], true))h1{font-size:calc(38px*var(--s))}h1::after{margin-block:8px}@endif

@if (in_array($look['key'], ['forest', 'hills', 'ocean', 'ios', 'simple'], true))h1{font-size:calc(32px*var(--s))}@endif

@if (in_array($look['key'], ['zeebroo', 'business', 'modern', 'nature'], true))header img{width:56px;height:56px}@endif

@switch($look['key'])
@case('forest')header{padding:20px 0 4px}@break
@case('hills'):root{--short:.42}@break
@case('villa')header{padding:16px 18px}@break
@case('heritage')header{padding:34px 34px 18px}@break
@case('mac')header{padding:44px 18px 14px}@break
@case('spa')header{padding:8px 0 2px}@break
@case('beach')header{padding:20px 20px 32px;margin-bottom:18px}@break
@case('decent')header{padding:16px 18px}@break
@case('luxury')header{padding:4px 0 8px}@break
@case('minimal')header{margin-bottom:18px}header img{margin-bottom:10px}@break
@endswitch
}
