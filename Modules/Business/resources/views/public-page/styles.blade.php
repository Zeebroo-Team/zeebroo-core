/* ── Design tokens ───────────────────────────────────────
   Templates (body.tpl-*) only change tokens and add small signature touches;
   the parts below (header, hero, product cards, footer) read the tokens, so any
   part works with any template. Every template rule sits on one line that starts
   with "body.tpl-" - the editor thumbnails drop the other templates' lines. */
body{--p:{{ $primary }};--a:{{ $accent }};--on-p:{{ $onPrimary }};--on-a:{{ $onAccent }};--bg:#f6f7fb;--card:#fff;--text:#0f172a;--muted:#64748b;--line:#e5e7eb;--radius:18px;--btn-r:999px;--shadow:0 1px 2px rgba(15,23,42,.04),0 12px 32px -14px rgba(15,23,42,.16);--body:"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--head:var(--body);--mono:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
body{--h-w:800;--h-ls:-.03em;--h-tt:none;--h-st:normal;--btn-w:600;--btn-tt:none;--btn-ls:0;--nav-f:var(--body);--nav-w:500;--nav-tt:none;--nav-ls:0;--nav-fs:14.5px}
body{--hdr-bg:color-mix(in srgb,var(--bg) 86%,transparent);--hdr-text:var(--text);--hdr-line:var(--line);--hero-soft:color-mix(in srgb,var(--p) 7%,var(--bg));--hero-ink:var(--text);--hero-bg:linear-gradient(135deg,var(--p),color-mix(in srgb,var(--p) 55%,#000));--hero-on:#fff}
body{--img-bg:color-mix(in srgb,var(--p) 5%,#f1f3f7);--img-ink:color-mix(in srgb,var(--p) 40%,#a3aab8);--img-fit:cover;--img-pad:0px;--price:var(--p);--badge:#ef4444;--on-badge:#fff;--badge-r:999px;--pc-bg:var(--card);--pc-shadow:var(--shadow);--pc-r:var(--radius);--name-f:var(--body);--name-w:600;--name-tt:none;--name-ls:normal;--name-fs:15px}
body{--ftr-bg:color-mix(in srgb,var(--p) 14%,#0b1020);--ftr-text:#e5e7eb;--ftr-muted:#9ca3af;--ftr-line:rgba(255,255,255,.1)}

/* ── Base ───────────────────────────────────────────── */
*{box-sizing:border-box}html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
body{margin:0;font:400 15.5px/1.6 var(--body);background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;text-rendering:optimizeLegibility;counter-reset:sec;overflow-x:clip}
a{color:inherit}img{max-width:100%;display:block}
.wrap{max-width:1200px;margin:0 auto;padding:0 24px}
h1,h2,h3,h4{font-family:var(--head);margin:0;letter-spacing:var(--h-ls);font-weight:var(--h-w);text-transform:var(--h-tt);font-style:var(--h-st);line-height:1.1}
.preview-bar{position:sticky;top:0;z-index:80;background:#111827;color:#fff;text-align:center;font:13px/1.4 system-ui,sans-serif;padding:7px 12px}
.preview-bar b{color:#fbbf24}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:0 22px;border-radius:var(--btn-r);font-family:var(--body);font-weight:var(--btn-w);text-transform:var(--btn-tt);letter-spacing:var(--btn-ls);font-size:14.5px;line-height:1.2;text-decoration:none;border:0;cursor:pointer;white-space:nowrap;transition:transform .15s,filter .15s,background .15s,color .15s,box-shadow .15s}
.btn:hover{transform:translateY(-1px);filter:brightness(1.06)}
.btn-sm{min-height:40px;padding:0 16px;font-size:13.5px}
.btn-p{background:var(--p);color:var(--on-p)}
.btn-a{background:var(--a);color:var(--on-a)}
.btn-o{background:transparent;color:inherit;box-shadow:inset 0 0 0 1.5px color-mix(in srgb,currentColor 45%,transparent)}
.btn-o:hover{box-shadow:inset 0 0 0 1.5px currentColor}
.btn-wa{background:#25d366;color:#fff}

/* ── Header part ────────────────────────────────────── */
.site-hdr{position:relative;z-index:50;background:var(--hdr-bg);color:var(--hdr-text);border-bottom:1px solid var(--hdr-line);backdrop-filter:saturate(180%) blur(16px);-webkit-backdrop-filter:saturate(180%) blur(16px)}
.site-hdr.is-sticky{position:sticky;top:0}
.hdr-in{position:relative;display:flex;align-items:center;gap:20px;min-height:70px}
.brand{display:flex;align-items:center;gap:11px;min-width:0;text-decoration:none;color:inherit}
.brand-logo{width:42px;height:42px;border-radius:11px;object-fit:contain;background:#fff;flex-shrink:0;box-shadow:0 0 0 1px color-mix(in srgb,var(--hdr-text) 10%,transparent)}
.brand-mark{width:42px;height:42px;border-radius:11px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;background:var(--p);color:var(--on-p);font:800 19px/1 var(--head)}
.brand-name{font-family:var(--head);font-weight:var(--h-w);font-style:var(--h-st);text-transform:var(--h-tt);letter-spacing:var(--h-ls);font-size:19px;line-height:1.15;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hdr-nav{display:flex;align-items:center;gap:2px;margin-left:auto}
/* Menu links - the Call / WhatsApp buttons inside the menu (.btn) keep their own button colours */
.hdr-nav a:not(.btn){padding:9px 13px;border-radius:9px;font-family:var(--nav-f);font-size:var(--nav-fs);font-weight:var(--nav-w);text-transform:var(--nav-tt);letter-spacing:var(--nav-ls);text-decoration:none;color:color-mix(in srgb,var(--hdr-text) 76%,transparent);transition:color .15s,background .15s}
.hdr-nav a:not(.btn):hover{color:var(--hdr-text);background:color-mix(in srgb,var(--hdr-text) 7%,transparent)}
.hdr-nav .nav-cta{display:none}
.hdr-act{display:flex;align-items:center;gap:8px;flex-shrink:0}
.nav-t{position:absolute;opacity:0;pointer-events:none;width:1px;height:1px}
.nav-btn{display:none;width:44px;height:44px;border-radius:12px;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0;color:var(--hdr-text);background:color-mix(in srgb,var(--hdr-text) 7%,transparent)}
.nav-btn span,.nav-btn span::before,.nav-btn span::after{display:block;width:18px;height:2px;border-radius:2px;background:currentColor;position:relative;transition:transform .2s,background .2s}
.nav-btn span::before,.nav-btn span::after{content:"";position:absolute;left:0}
.nav-btn span::before{top:-6px}.nav-btn span::after{top:6px}
.nav-t:checked~.nav-btn span{background:transparent}
.nav-t:checked~.nav-btn span::before{transform:translateY(6px) rotate(45deg)}
.nav-t:checked~.nav-btn span::after{transform:translateY(-6px) rotate(-45deg)}
.hdr-top{background:var(--p);color:var(--on-p);font-size:13px}
.hdr-top .wrap{display:flex;align-items:center;gap:6px 22px;min-height:38px;white-space:nowrap;overflow:hidden}
.hdr-top a,.hdr-top span{text-decoration:none;display:inline-flex;align-items:center;gap:7px;opacity:.92}
.hdr-top i{opacity:.8}
.hdr-top-social{margin-left:auto;gap:4px!important}
.hdr-top-social a{width:28px;height:28px;justify-content:center;border-radius:50%}
.hdr-top-social a:hover{background:color-mix(in srgb,var(--on-p) 15%,transparent)}
.hdr-side{display:none}
/* The menu as a drop-down panel: always on the Minimal header, on phones for all headers */
.hdr-minimal .hdr-nav{position:absolute;top:calc(100% + 8px);right:24px;left:auto;width:290px;display:none;flex-direction:column;align-items:stretch;gap:2px;margin:0;padding:10px;background:var(--bg);color:var(--text);border:1px solid var(--line);border-radius:16px;box-shadow:0 24px 50px -20px rgba(0,0,0,.35)}
.hdr-minimal .hdr-nav a:not(.btn){padding:12px 14px;font-size:15.5px;color:var(--text)}
.hdr-minimal .nav-cta{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}
.hdr-minimal .nav-cta .btn{padding:0 10px}
.hdr-minimal .nav-btn{display:inline-flex}
.hdr-minimal .hdr-act{margin-left:auto}
.hdr-minimal .nav-t:checked~.hdr-nav{display:flex}
/* Classic: logo left, menu and button right (the defaults above) */
/* Centred */
.hdr-centered .hdr-in{display:grid;grid-template-columns:1fr auto 1fr;grid-template-areas:"side brand act" "nav nav nav";column-gap:16px;padding-top:14px}
.hdr-centered .brand{grid-area:brand;justify-self:center}
.hdr-centered .brand-name{font-size:23px}
.hdr-centered .hdr-side{grid-area:side;display:flex;align-items:center;font-size:13.5px;color:color-mix(in srgb,var(--hdr-text) 70%,transparent)}
.hdr-centered .hdr-side a{text-decoration:none;display:inline-flex;align-items:center;gap:7px}
.hdr-centered .hdr-act{grid-area:act;justify-self:end}
.hdr-centered .hdr-nav{grid-area:nav;justify-content:center;margin:12px 0 0;padding:5px 0;border-top:1px solid var(--hdr-line)}
/* Store */
.hdr-store .hdr-in{min-height:76px}
.hdr-store .hdr-nav{margin:0 auto}
.hdr-store .hdr-nav a:not(.btn){font-weight:600}
/* Floating */
.hdr-floating{background:transparent;border:0;backdrop-filter:none;-webkit-backdrop-filter:none;padding:14px 16px 0}
.hdr-floating .hdr-in{max-width:1168px;min-height:64px;padding:0 10px 0 18px;border-radius:20px;background:color-mix(in srgb,var(--card) 90%,transparent);border:1px solid var(--hdr-line);box-shadow:0 14px 36px -18px rgba(15,23,42,.3);backdrop-filter:saturate(180%) blur(16px);-webkit-backdrop-filter:saturate(180%) blur(16px)}
/* Colour bar: the bar in the main colour; buttons on it flip to light */
.site-hdr.hdr-colour{--hdr-bg:var(--p);--hdr-text:var(--on-p);--hdr-line:transparent;background:var(--p);box-shadow:0 10px 30px -18px color-mix(in srgb,var(--p) 80%,#000)}
.hdr-colour .brand-mark,.hdr-colour .hdr-act .btn-p,.hdr-colour .hdr-act .btn-o{background:var(--on-p);color:var(--p);box-shadow:none}
.hdr-colour .brand-logo{box-shadow:none}
/* Pill menu: logo left, menu in a rounded pill in the middle, button right */
.hdr-pill .hdr-nav{margin:0 auto;padding:5px;border-radius:999px;background:color-mix(in srgb,var(--hdr-text) 5%,transparent);box-shadow:inset 0 0 0 1px var(--hdr-line)}
.hdr-pill .hdr-nav a:not(.btn){border-radius:999px;padding:8px 16px}
.hdr-pill .hdr-nav a:not(.btn):hover{background:var(--card);box-shadow:0 2px 8px -3px rgba(15,23,42,.25)}
/* Menu tabs: the menu sits on its own row under the logo and stays visible (swipe on phones) */
.hdr-tabs .hdr-in{flex-wrap:wrap;row-gap:0}
.hdr-tabs .hdr-act{margin-left:auto}
.hdr-tabs .hdr-nav{order:5;flex:0 0 100%;margin:0;gap:4px;padding:4px 0 6px;border-top:1px solid var(--hdr-line);overflow-x:auto;scrollbar-width:none}
.hdr-tabs .hdr-nav::-webkit-scrollbar{display:none}
.hdr-tabs .hdr-nav a:not(.btn){white-space:nowrap;flex-shrink:0;position:relative}
.hdr-tabs .hdr-nav a:not(.btn)::after{content:"";position:absolute;left:13px;right:13px;bottom:2px;height:2px;border-radius:2px;background:var(--p);transform:scaleX(0);transition:transform .2s}
.hdr-tabs .hdr-nav a:not(.btn):hover::after{transform:scaleX(1)}
.hdr-tabs .hdr-nav .nav-cta,.hdr-tabs .nav-btn{display:none!important}
/* Over photo: a see-through bar laid over the hero (pulled up under it); its text follows
   the hero - light on dark heroes. Once the page scrolls (script) it turns solid. */
.site-hdr.hdr-overlay{--hdr-h:80px;--hdr-text:var(--hero-ink);--hdr-line:color-mix(in srgb,var(--hdr-text) 16%,transparent);background:transparent;border-bottom-color:transparent;backdrop-filter:none;-webkit-backdrop-filter:none;margin-bottom:calc(-1 * var(--hdr-h));transition:background .25s,box-shadow .25s}
.site-hdr.hdr-overlay.on-dark{--hdr-text:#fff}
.site-hdr.hdr-overlay.on-page{--hdr-text:var(--text)}
.site-hdr.hdr-overlay+.hero{padding-top:var(--hdr-h)}
.hdr-overlay .hdr-in{min-height:var(--hdr-h)}
.hdr-overlay .brand{flex-shrink:0;max-width:34%}
.hdr-overlay .brand-name{font-size:21px;font-weight:600;letter-spacing:.06em;text-transform:uppercase}
.hdr-overlay .hdr-nav{gap:4px}
.hdr-overlay .hdr-nav a:not(.btn){font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:color-mix(in srgb,var(--hdr-text) 90%,transparent)}
.hdr-overlay .hdr-nav a:not(.btn):hover{color:var(--a);background:transparent}
.site-hdr.hdr-overlay.is-scrolled{--hdr-text:var(--text);background:color-mix(in srgb,var(--bg) 94%,transparent);border-bottom-color:var(--line);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);box-shadow:0 10px 30px -22px rgba(0,0,0,.45)}
/* Dark capsule: a dark rounded bar floating at the top, accent call button */
.site-hdr.hdr-capsule{--hdr-text:#fff;--hdr-line:rgba(255,255,255,.12);background:transparent;border:0;backdrop-filter:none;-webkit-backdrop-filter:none;padding:14px 16px 0}
.hdr-capsule .hdr-in{max-width:1120px;min-height:60px;padding:0 8px 0 10px;border-radius:999px;background:#15171d;box-shadow:0 18px 40px -22px rgba(0,0,0,.6),0 0 0 1px rgba(255,255,255,.06)}
.hdr-capsule .brand-name{font-size:17px}
.hdr-capsule .brand-logo,.hdr-capsule .brand-mark{border-radius:50%;width:40px;height:40px}
.hdr-capsule .hdr-nav{margin:0 auto}
.hdr-capsule .hdr-nav a:not(.btn){border-radius:999px;color:rgba(255,255,255,.8)}
.hdr-capsule .hdr-nav a:not(.btn):hover{color:#fff;background:rgba(255,255,255,.1)}
.hdr-capsule .hdr-act .btn-p{background:var(--a);color:var(--on-a)}
/* Block menu: tall capital menu blocks, the first filled with a tint of the main colour */
.hdr-blocks .hdr-in{min-height:84px;align-items:stretch;gap:0}
.hdr-blocks .hdr-act,.hdr-blocks .nav-btn{align-self:center}
.hdr-blocks .brand{padding-right:26px;margin-right:8px;border-right:1px solid var(--hdr-line)}
.hdr-blocks .brand-logo,.hdr-blocks .brand-mark{border-radius:0}
.hdr-blocks .brand-mark{background:transparent;color:var(--p);box-shadow:inset 0 0 0 2px var(--p)}
.hdr-blocks .hdr-nav{align-self:stretch;align-items:stretch;gap:0}
.hdr-blocks .hdr-nav a:not(.btn){display:flex;align-items:center;padding:0 22px;border-radius:0;font-size:12.5px;font-weight:700;letter-spacing:.12em;text-transform:uppercase}
.hdr-blocks .hdr-nav a:not(.btn):first-child,.hdr-blocks .hdr-nav a:not(.btn):hover{background:color-mix(in srgb,var(--p) 20%,var(--bg));color:var(--hdr-text)}
.hdr-blocks .hdr-act{margin-left:18px}
.hdr-blocks .hdr-act .btn{border-radius:0}
/* Leaf buttons: menu in the middle with an underline on hover, leaf shaped buttons */
.hdr-leaf .hdr-in{min-height:78px}
.hdr-leaf .brand-name{font-size:24px;font-weight:600}
.hdr-leaf .hdr-nav{margin:0 auto;gap:8px}
.hdr-leaf .hdr-nav a:not(.btn){position:relative}
.hdr-leaf .hdr-nav a:not(.btn):hover{background:transparent}
.hdr-leaf .hdr-nav a:not(.btn)::after{content:"";position:absolute;left:13px;right:13px;bottom:3px;height:2px;border-radius:2px;background:var(--p);transform:scaleX(0);transform-origin:left;transition:transform .2s}
.hdr-leaf .hdr-nav a:not(.btn):hover::after{transform:scaleX(1)}
.hdr-leaf .hdr-act .btn{border-radius:18px 0 18px 0}
.hdr-leaf .hdr-act .acct-btn{color:var(--p);box-shadow:inset 0 0 0 1.5px var(--p)}
/* Name and tagline: name in the main colour with the tagline under it, small capital menu */
.brand-txt{display:flex;flex-direction:column;min-width:0;line-height:1.1}
.brand-sub{margin-top:4px;font-size:11px;letter-spacing:.16em;text-transform:lowercase;color:color-mix(in srgb,var(--hdr-text) 58%,transparent);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hdr-brand .hdr-in{min-height:82px}
.hdr-brand .brand-name{color:var(--p);font-size:21px;letter-spacing:.08em;text-transform:uppercase}
.hdr-brand .hdr-nav a:not(.btn){color:var(--p);font-size:12px;font-weight:600;letter-spacing:.14em;text-transform:uppercase}
.hdr-brand .hdr-nav a:not(.btn):hover{color:var(--p);background:color-mix(in srgb,var(--p) 8%,transparent)}
/* Customer sign in / account button (every header style) */
.acct-btn{gap:8px}
.acct-btn[aria-disabled]{pointer-events:none}
.acct-btn.is-in{padding-left:6px}
.acct-av{width:28px;height:28px;border-radius:50%;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;background:var(--p);color:var(--on-p);font:700 13px/1 var(--body);overflow:hidden}
.acct-av.lg{width:50px;height:50px;font-size:20px;border-radius:16px}
.acct-av.lg img{width:100%;height:100%;object-fit:contain;background:#fff}
.hdr-colour .acct-av{background:var(--p);color:var(--on-p)}

/* ── Customer account window (#account) ─────────────── */
.acct{position:fixed;inset:0;z-index:100;display:none;align-items:center;justify-content:center;padding:16px;font-family:var(--body)}
html:not(.js) .acct:target,.acct.open{display:flex}
body.acct-lock{overflow:hidden}
.acct-scrim{position:absolute;inset:0;background:rgba(15,23,42,.55);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px)}
.acct-box{position:relative;width:min(460px,100%);max-height:calc(100dvh - 32px);overflow:auto;overscroll-behavior:contain;background:var(--card);color:var(--text);border-radius:22px;padding:22px;box-shadow:0 40px 80px -30px rgba(0,0,0,.55),0 0 0 1px var(--line);animation:acct-in .18s ease-out}
@keyframes acct-in{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:none}}
.acct h2{font:700 19px/1.2 var(--body);letter-spacing:-.01em;text-transform:none}
.acct-head{display:flex;align-items:center;gap:12px;margin-bottom:16px}
.acct-who{min-width:0;flex:1}
.acct-who h2{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.acct-who small{display:flex;flex-wrap:wrap;align-items:center;gap:6px 8px;margin-top:4px;font-size:13px;color:var(--muted)}
.acct-badge{display:inline-flex;align-items:center;gap:5px;padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:700;background:color-mix(in srgb,var(--a) 20%,transparent);color:var(--text)}
.acct-badge i{color:var(--a)}
.acct-x{width:38px;height:38px;flex-shrink:0;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;text-decoration:none;color:var(--muted);background:color-mix(in srgb,var(--text) 6%,transparent)}
.acct-x:hover{color:var(--text)}
.acct-ok{display:flex;align-items:center;gap:8px;margin-bottom:14px;padding:11px 14px;border-radius:12px;font-size:14px;font-weight:600;background:#dcfce7;color:#166534}
.acct-r{position:absolute;opacity:0;pointer-events:none;width:1px;height:1px}
.acct-tabs{display:flex;gap:4px;padding:4px;margin-bottom:18px;border-radius:13px;background:color-mix(in srgb,var(--text) 6%,transparent)}
.acct-tab{flex:1;display:flex;align-items:center;justify-content:center;gap:7px;padding:9px 6px;border-radius:10px;font-size:13.5px;font-weight:600;color:var(--muted);cursor:pointer;white-space:nowrap;transition:background .15s,color .15s}
.acct-tab i{font-size:12.5px}
.acct-pane{display:none}
#acct-t-login:checked~.acct-tabs .tab-login,#acct-t-register:checked~.acct-tabs .tab-register,#acct-t-profile:checked~.acct-tabs .tab-profile,#acct-t-password:checked~.acct-tabs .tab-password,#acct-t-complaints:checked~.acct-tabs .tab-complaints{background:var(--acct-tab-bg,var(--card));color:var(--acct-tab-ink,var(--text));box-shadow:var(--acct-tab-sh,0 1px 3px rgba(15,23,42,.14))}
#acct-t-login:checked~.acct-panes .pane-login,#acct-t-register:checked~.acct-panes .pane-register,#acct-t-profile:checked~.acct-panes .pane-profile,#acct-t-password:checked~.acct-panes .pane-password,#acct-t-complaints:checked~.acct-panes .pane-complaints{display:block}
.acct-f{display:block;margin-bottom:14px}
.acct-f>span:first-child{display:block;margin-bottom:6px;font-size:13px;font-weight:600}
.acct-f input,.acct-f textarea{width:100%;min-height:48px;padding:0 14px;border-radius:12px;border:1px solid var(--line);background:var(--bg);color:var(--text);font:400 16px/1.4 var(--body);outline:0;transition:border-color .15s,box-shadow .15s}
.acct-f textarea{padding:12px 14px;resize:vertical;min-height:110px}
.acct-f input:focus,.acct-f textarea:focus{border-color:var(--p);box-shadow:0 0 0 3px color-mix(in srgb,var(--p) 20%,transparent)}
.acct-f em{display:block;margin-top:6px;font-style:normal;font-size:13px;font-weight:600;color:#dc2626}
.acct-f small{display:block;margin-top:6px;font-size:12.5px;color:var(--muted)}
.acct-pw{position:relative;display:block}
.acct-pw input{padding-right:48px}
.acct-pw button{position:absolute;top:4px;right:4px;width:40px;height:40px;border:0;border-radius:9px;background:transparent;color:var(--muted);cursor:pointer}
.acct-pw button:hover{color:var(--text)}
.acct-go{width:100%;margin-top:4px}
.acct-alt{margin:14px 0 0;text-align:center;font-size:13.5px;color:var(--muted)}
.acct-alt label{color:var(--p);font-weight:700;cursor:pointer}
.acct-note{margin:0 0 14px;font-size:14px;color:var(--muted)}
.acct-perk{display:flex;align-items:center;gap:12px;margin-bottom:16px;padding:12px 14px;border-radius:14px;text-decoration:none;color:var(--text);background:color-mix(in srgb,var(--a) 14%,var(--card));box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--a) 35%,transparent)}
.acct-perk>i:first-child{width:36px;height:36px;border-radius:11px;display:inline-flex;align-items:center;justify-content:center;background:var(--a);color:var(--on-a)}
.acct-perk span{flex:1;min-width:0}.acct-perk b{display:block;font-size:14px}.acct-perk small{color:var(--muted);font-size:12.5px}
.acct-clist{margin-top:22px;padding-top:18px;border-top:1px solid var(--line);display:grid;gap:10px}
.acct-clist-h{font-size:14px}
.acct-c{padding:13px 14px;border-radius:14px;background:var(--bg);box-shadow:inset 0 0 0 1px var(--line)}
.acct-c-top{display:flex;align-items:flex-start;justify-content:space-between;gap:10px}
.acct-c-top b{font-size:14.5px;min-width:0;overflow-wrap:anywhere}
.acct-c p{margin:6px 0;font-size:14px;white-space:pre-line;overflow-wrap:anywhere}
.acct-c small{font-size:12px;color:var(--muted)}
.acct-st{flex-shrink:0;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:700;background:#e5e7eb;color:#374151}
.acct-st.st-new{background:#dbeafe;color:#1d4ed8}.acct-st.st-prog{background:#fef3c7;color:#92400e}.acct-st.st-done{background:#dcfce7;color:#166534}.acct-st.st-closed{background:#e5e7eb;color:#4b5563}
.acct-reply{margin-top:10px;padding:10px 12px;border-radius:11px;background:color-mix(in srgb,var(--p) 9%,var(--card));border-left:3px solid var(--p)}
.acct-reply b{font-size:12.5px;color:var(--p)}
.acct-reply p{margin:4px 0 0}
.acct-out{margin-top:18px;padding-top:14px;border-top:1px solid var(--line);text-align:center}
.acct-out button{border:0;background:transparent;font:600 14px/1 var(--body);color:var(--muted);cursor:pointer;padding:8px 12px;border-radius:9px}
.acct-out button:hover{color:#dc2626;background:color-mix(in srgb,#dc2626 8%,transparent)}
.acct-main{min-width:0}
.acct-side{display:none}
.acct-t-register{display:none}
.acct-main:has(#acct-t-register:checked) .acct-t-login{display:none}
.acct-main:has(#acct-t-register:checked) .acct-t-register{display:inline}
.acct-go span{display:inline}
/* Editor preview of the sign in window: the top of the page behind it */
body.only-account{min-height:100vh;overflow:hidden}

/* ── Sign in window styles (the `account` part) ─────────
   Each style sets its own tokens on .acct, so it looks the same on light and dark templates. */
/* Centred heading: Soft, Material, Glass, Midnight, Full screen */
:is(.acct-v-soft,.acct-v-material,.acct-v-glass,.acct-v-midnight,.acct-v-fullscreen).is-guest .acct-head{flex-direction:column;text-align:center;gap:12px;margin-bottom:22px}
:is(.acct-v-soft,.acct-v-material,.acct-v-glass,.acct-v-midnight,.acct-v-fullscreen).is-guest .acct-who{width:100%}
:is(.acct-v-soft,.acct-v-material,.acct-v-glass,.acct-v-midnight,.acct-v-fullscreen).is-guest .acct-who h2{white-space:normal}
:is(.acct-v-soft,.acct-v-material,.acct-v-glass,.acct-v-midnight,.acct-v-fullscreen).is-guest .acct-who small{justify-content:center}
:is(.acct-v-soft,.acct-v-material,.acct-v-glass,.acct-v-midnight,.acct-v-fullscreen,.acct-v-fashion,.acct-v-split).is-guest .acct-x{position:absolute;top:14px;right:14px;z-index:2}

/* Minimal: pure white, hairlines, underlined fields */
.acct.acct-v-minimal{--card:#fff;--bg:#fff;--text:#111;--muted:#8a8a8a;--line:#e6e6e6;--acct-tab-bg:transparent;--acct-tab-ink:#111;--acct-tab-sh:inset 0 -2px 0 #111}
.acct.acct-v-minimal .acct-scrim{background:rgba(255,255,255,.72);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px)}
.acct.acct-v-minimal .acct-box{border-radius:6px;padding:34px 32px 30px;box-shadow:0 0 0 1px #ececec,0 30px 70px -30px rgba(0,0,0,.22)}
.acct.acct-v-minimal .acct-av.lg{display:none}
.acct.acct-v-minimal h2{font-weight:500;font-size:23px;letter-spacing:-.025em}
.acct.acct-v-minimal .acct-x{background:transparent}
.acct.acct-v-minimal .acct-tabs{background:none;padding:0;gap:24px;border-radius:0;border-bottom:1px solid var(--line);margin-bottom:24px}
.acct.acct-v-minimal .acct-tab{flex:0 0 auto;padding:10px 0;border-radius:0;font-weight:500}
.acct.acct-v-minimal .acct-tab i,.acct.acct-v-minimal .acct-go i{display:none}
.acct.acct-v-minimal .acct-f>span:first-child{font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.12em;color:var(--muted);margin-bottom:2px}
.acct.acct-v-minimal .acct-f input{border:0;border-bottom:1px solid #d4d4d4;border-radius:0;background:transparent;padding-left:0;min-height:44px}
.acct.acct-v-minimal .acct-f input:focus{border-color:#111;box-shadow:none}
.acct.acct-v-minimal .acct-go{border-radius:3px;background:#111;color:#fff;min-height:50px;font-weight:500;margin-top:14px}
.acct.acct-v-minimal .acct-alt label{color:#111;text-decoration:underline;text-underline-offset:3px}

/* Soft: centred app icon, soft grey fields with the label inside, big rounded button */
.acct.acct-v-soft{--card:#fff;--bg:#f5f5f7;--text:#1d1d1f;--muted:#6e6e73;--line:#d2d2d7;--body:-apple-system,BlinkMacSystemFont,"SF Pro Text","Inter","Segoe UI",system-ui,sans-serif;--acct-tab-sh:0 3px 8px rgba(0,0,0,.12),0 3px 1px rgba(0,0,0,.04)}
.acct.acct-v-soft .acct-scrim{background:rgba(0,0,0,.32);backdrop-filter:blur(22px) saturate(180%);-webkit-backdrop-filter:blur(22px) saturate(180%)}
.acct.acct-v-soft .acct-box{width:min(420px,100%);border-radius:30px;padding:40px 34px 30px;box-shadow:0 50px 100px -30px rgba(0,0,0,.45)}
.acct.acct-v-soft .acct-av.lg{width:76px;height:76px;border-radius:20px;font-size:30px;box-shadow:0 12px 26px -10px rgba(0,0,0,.35)}
.acct.acct-v-soft h2{font-size:27px;font-weight:600;letter-spacing:-.022em}
.acct.acct-v-soft .acct-who small{font-size:15px}
.acct.acct-v-soft .acct-x{width:30px;height:30px;font-size:14px;background:#ececf0}
.acct.acct-v-soft .acct-tabs{background:#ececf0;border-radius:10px;padding:2px;gap:0}
.acct.acct-v-soft .acct-tab{border-radius:8px;padding:7px 6px;font-weight:500;font-size:13px}
.acct.acct-v-soft .acct-tab i,.acct.acct-v-soft .acct-go i{display:none}
.acct.acct-v-soft .acct-f{background:var(--bg);border:1px solid transparent;border-radius:14px;padding:9px 16px 5px;margin-bottom:10px;transition:background .15s,border-color .15s,box-shadow .15s}
.acct.acct-v-soft .acct-f:focus-within{background:#fff;border-color:var(--p);box-shadow:0 0 0 4px color-mix(in srgb,var(--p) 16%,transparent)}
.acct.acct-v-soft .acct-f>span:first-child{font-size:12px;font-weight:500;color:var(--muted);margin-bottom:0}
.acct.acct-v-soft .acct-f input,.acct.acct-v-soft .acct-f textarea{border:0;background:transparent;min-height:32px;padding-left:0;padding-right:0;font-size:17px;box-shadow:none}
.acct.acct-v-soft .acct-pw input{padding-right:44px}
.acct.acct-v-soft .acct-pw button{top:50%;right:-10px;transform:translateY(-50%)}
.acct.acct-v-soft .acct-f em,.acct.acct-v-soft .acct-f small{margin:2px 0 4px}
.acct.acct-v-soft .acct-go{min-height:52px;border-radius:14px;font-size:17px;font-weight:600;margin-top:12px}

/* Material: centred logo, outlined fields with the label on the line, button on the right */
.acct.acct-v-material{--card:#fff;--bg:#fff;--text:#1f1f1f;--muted:#444746;--line:#747775;--body:"Roboto","Inter","Segoe UI",system-ui,sans-serif}
.acct.acct-v-material .acct-scrim{background:rgba(32,33,36,.62);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px)}
.acct.acct-v-material .acct-box{width:min(450px,100%);border-radius:28px;padding:40px 40px 32px;box-shadow:0 4px 8px 3px rgba(0,0,0,.15),0 1px 3px rgba(0,0,0,.3)}
.acct.acct-v-material .acct-av.lg{width:48px;height:48px;border-radius:50%;font-size:18px}
.acct.acct-v-material h2{font-size:24px;font-weight:400;letter-spacing:0}
.acct.acct-v-material .acct-who small{font-size:15px;color:var(--text)}
.acct.acct-v-material .acct-x{background:transparent}
.acct.acct-v-material.is-guest .acct-tabs{display:none}
.acct.acct-v-material .acct-f{position:relative;margin-bottom:24px}
.acct.acct-v-material .acct-f>span:first-child{position:absolute;top:-8px;left:10px;z-index:1;margin:0;padding:0 5px;background:var(--card);font-size:12px;font-weight:400;line-height:16px;color:var(--muted)}
.acct.acct-v-material .acct-f:focus-within>span:first-child{color:var(--p)}
.acct.acct-v-material .acct-f input,.acct.acct-v-material .acct-f textarea{min-height:56px;border-radius:4px;border:1px solid var(--line);background:transparent;padding-left:16px}
.acct.acct-v-material .acct-f textarea{padding-top:16px}
.acct.acct-v-material .acct-f input:focus,.acct.acct-v-material .acct-f textarea:focus{border-color:var(--p);box-shadow:inset 0 0 0 1px var(--p)}
.acct.acct-v-material .acct-pw button{top:8px}
.acct.acct-v-material .acct-actions{display:flex;flex-direction:row-reverse;align-items:center;justify-content:space-between;gap:12px;margin-top:30px}
.acct.acct-v-material .acct-go{width:auto;min-height:40px;margin:0;padding:0 24px;border-radius:999px;font-size:14px;font-weight:500;letter-spacing:.01em}
.acct.acct-v-material .acct-go i{display:none}
.acct.acct-v-material .acct-alt{margin:0;font-size:0;text-align:left}
.acct.acct-v-material .acct-alt label{display:inline-block;padding:10px 12px;margin-left:-12px;border-radius:999px;font-size:14px;font-weight:500}
.acct.acct-v-material .acct-alt label:hover{background:color-mix(in srgb,var(--p) 8%,transparent)}

/* Brand panel: your colour, logo and perks beside the form */
.acct.acct-v-split.is-guest .acct-box{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.1fr);width:min(860px,100%);padding:0;overflow:hidden;border-radius:26px}
.acct.acct-v-split .acct-side{display:flex;position:relative;overflow:hidden;align-items:flex-end;padding:36px 34px;background:linear-gradient(150deg,var(--p),color-mix(in srgb,var(--p) 55%,#000));color:var(--on-p)}
.acct.acct-v-split .acct-side::after{content:"";position:absolute;width:300px;height:300px;right:-110px;top:-110px;border-radius:50%;background:color-mix(in srgb,var(--a) 50%,transparent);filter:blur(20px);opacity:.7}
.acct.acct-v-split .acct-side-photo{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.16;filter:grayscale(1)}
.acct.acct-v-split .acct-side-in{position:relative;z-index:1}
.acct-side-logo{width:58px;height:58px;border-radius:16px;display:inline-flex;align-items:center;justify-content:center;overflow:hidden;background:#fff;color:#111;font:800 24px/1 var(--body);margin-bottom:22px}
.acct-side-logo img{width:100%;height:100%;object-fit:contain}
.acct-side-title{display:block;font:800 28px/1.15 var(--head);letter-spacing:-.02em}
.acct-side-tag{margin:10px 0 0;font-size:15px;opacity:.85}
.acct-perks{list-style:none;margin:26px 0 0;padding:0;display:grid;gap:12px;font-size:14.5px;font-weight:500}
.acct-perks li{display:flex;align-items:center;gap:12px}
.acct-perks i{width:34px;height:34px;flex-shrink:0;border-radius:11px;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.16)}
.acct.acct-v-split.is-guest .acct-main{padding:38px 34px 30px}
.acct.acct-v-split.is-guest .acct-av.lg{display:none}
.acct.acct-v-split.is-guest h2{font-size:24px}

/* Fashion: your photo beside a sharp black and white form with serif type */
.acct.acct-v-fashion{--card:#fff;--bg:#fff;--text:#0a0a0a;--muted:#6b6b6b;--line:#e5e5e5;--acct-serif:"Didot","Bodoni MT","Playfair Display","Cormorant Garamond",Georgia,serif;--acct-tab-bg:transparent;--acct-tab-ink:#0a0a0a;--acct-tab-sh:inset 0 -1px 0 #0a0a0a}
.acct.acct-v-fashion .acct-scrim{background:rgba(10,10,10,.55);backdrop-filter:grayscale(.6) blur(6px);-webkit-backdrop-filter:grayscale(.6) blur(6px)}
.acct.acct-v-fashion .acct-box{border-radius:0;box-shadow:0 40px 90px -30px rgba(0,0,0,.6)}
.acct.acct-v-fashion.is-guest .acct-box{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);width:min(900px,100%);min-height:min(580px,calc(100dvh - 32px));padding:0;overflow:hidden}
.acct.acct-v-fashion .acct-side{display:flex;position:relative;overflow:hidden;align-items:flex-end;padding:34px;background:#0a0a0a;color:#fff}
.acct.acct-v-fashion .acct-side-photo{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:grayscale(.25) contrast(1.05)}
.acct.acct-v-fashion .acct-side::after{content:"";position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.7),transparent 55%)}
.acct.acct-v-fashion .acct-side-in{position:relative;z-index:1}
.acct.acct-v-fashion .acct-side-logo,.acct.acct-v-fashion .acct-perks{display:none}
.acct.acct-v-fashion .acct-side-title{font:italic 400 36px/1.05 var(--acct-serif);letter-spacing:0}
.acct.acct-v-fashion .acct-side-tag{font-size:11px;letter-spacing:.24em;text-transform:uppercase;opacity:.85}
.acct.acct-v-fashion.is-guest .acct-main{display:flex;flex-direction:column;justify-content:center;padding:52px 46px 40px}
.acct.acct-v-fashion .acct-av.lg{display:none}
.acct.acct-v-fashion h2{font:400 31px/1.1 var(--acct-serif);letter-spacing:0}
.acct.acct-v-fashion .acct-who small{font-size:11px;letter-spacing:.16em;text-transform:uppercase;margin-top:10px}
.acct.acct-v-fashion .acct-x{background:transparent;border-radius:0}
.acct.acct-v-fashion .acct-tabs{background:none;padding:0;gap:26px;border-radius:0;border-bottom:1px solid var(--line);margin-bottom:26px}
.acct.acct-v-fashion .acct-tab{flex:0 0 auto;padding:12px 0;border-radius:0;font-size:11px;font-weight:600;letter-spacing:.2em;text-transform:uppercase}
.acct.acct-v-fashion .acct-tab i,.acct.acct-v-fashion .acct-go i{display:none}
.acct.acct-v-fashion .acct-f>span:first-child{font-size:10.5px;font-weight:600;letter-spacing:.2em;text-transform:uppercase;margin-bottom:0}
.acct.acct-v-fashion .acct-f input,.acct.acct-v-fashion .acct-f textarea{border:0;border-bottom:1px solid #0a0a0a;border-radius:0;background:transparent;padding-left:0;min-height:44px}
.acct.acct-v-fashion .acct-f input:focus,.acct.acct-v-fashion .acct-f textarea:focus{box-shadow:inset 0 -1px 0 #0a0a0a}
.acct.acct-v-fashion .acct-go{min-height:56px;margin-top:16px;border-radius:0;background:#0a0a0a;color:#fff;font-size:12px;font-weight:600;letter-spacing:.24em;text-transform:uppercase}
.acct.acct-v-fashion .acct-go:hover{background:#262626}
.acct.acct-v-fashion .acct-alt{font-size:12.5px;letter-spacing:.04em}
.acct.acct-v-fashion .acct-alt label{color:#0a0a0a;text-decoration:underline;text-underline-offset:4px;font-weight:600}

/* Glass: frosted card over your blurred background photo */
.acct.acct-v-glass{overflow:hidden;--card:rgba(255,255,255,.14);--bg:rgba(255,255,255,.12);--text:#fff;--muted:rgba(255,255,255,.78);--line:rgba(255,255,255,.32);--acct-tab-bg:rgba(255,255,255,.92);--acct-tab-ink:#111;--acct-tab-sh:none}
.acct.acct-v-glass .acct-scrim{inset:-40px;background:var(--acct-photo,linear-gradient(135deg,var(--p),var(--a))) center/cover no-repeat;filter:blur(16px) saturate(1.25) brightness(.8);backdrop-filter:none;-webkit-backdrop-filter:none}
.acct.acct-v-glass .acct-box{width:min(430px,100%);border-radius:28px;padding:38px 32px 30px;background:rgba(255,255,255,.14);backdrop-filter:blur(26px) saturate(170%);-webkit-backdrop-filter:blur(26px) saturate(170%);box-shadow:inset 0 0 0 1px rgba(255,255,255,.35),0 40px 80px -30px rgba(0,0,0,.55);text-shadow:0 1px 2px rgba(0,0,0,.18)}
.acct.acct-v-glass .acct-av.lg{width:64px;height:64px;border-radius:50%;box-shadow:0 0 0 4px rgba(255,255,255,.3)}
.acct.acct-v-glass h2{font-size:25px;font-weight:700}
.acct.acct-v-glass .acct-x{background:rgba(255,255,255,.18);color:#fff}
.acct.acct-v-glass .acct-tabs{background:rgba(255,255,255,.14)}
.acct.acct-v-glass .acct-tab{text-shadow:none}
.acct.acct-v-glass .acct-f input,.acct.acct-v-glass .acct-f textarea{background:rgba(255,255,255,.14);border-color:rgba(255,255,255,.3);color:#fff;border-radius:14px}
.acct.acct-v-glass .acct-f input::placeholder,.acct.acct-v-glass .acct-f textarea::placeholder{color:rgba(255,255,255,.6)}
.acct.acct-v-glass .acct-f input:focus,.acct.acct-v-glass .acct-f textarea:focus{border-color:#fff;box-shadow:0 0 0 3px rgba(255,255,255,.25)}
.acct.acct-v-glass .acct-pw button{color:rgba(255,255,255,.8)}
.acct.acct-v-glass .acct-go{background:#fff;color:#111;text-shadow:none;min-height:50px}
.acct.acct-v-glass .acct-alt label{color:#fff;text-decoration:underline;text-underline-offset:3px}

/* Midnight: dark card with a glow in your main colour */
.acct.acct-v-midnight{--card:#0b0d14;--bg:#131623;--text:#f1f5f9;--muted:#94a3b8;--line:rgba(255,255,255,.1);--acct-tab-bg:rgba(255,255,255,.1);--acct-tab-ink:#fff;--acct-tab-sh:inset 0 0 0 1px rgba(255,255,255,.08)}
.acct.acct-v-midnight .acct-scrim{background:rgba(2,6,23,.78);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px)}
.acct.acct-v-midnight .acct-box{width:min(440px,100%);border-radius:24px;padding:40px 32px 30px;background:radial-gradient(120% 55% at 50% 0%,color-mix(in srgb,var(--acct-glow,var(--p)) 34%,transparent),transparent 62%),#0b0d14;box-shadow:inset 0 0 0 1px rgba(255,255,255,.08),0 30px 120px -30px color-mix(in srgb,var(--acct-glow,var(--p)) 60%,transparent)}
.acct.acct-v-midnight .acct-av.lg{width:62px;height:62px;border-radius:18px;box-shadow:0 0 0 6px color-mix(in srgb,var(--acct-glow,var(--p)) 18%,transparent),0 12px 40px color-mix(in srgb,var(--acct-glow,var(--p)) 55%,transparent)}
.acct.acct-v-midnight h2{font-size:25px;font-weight:700;letter-spacing:-.02em}
.acct.acct-v-midnight .acct-x{background:rgba(255,255,255,.06)}
.acct.acct-v-midnight .acct-tabs{background:rgba(255,255,255,.04);box-shadow:inset 0 0 0 1px rgba(255,255,255,.06)}
.acct.acct-v-midnight .acct-f input,.acct.acct-v-midnight .acct-f textarea{border-color:rgba(255,255,255,.08);border-radius:12px}
.acct.acct-v-midnight .acct-f input:focus,.acct.acct-v-midnight .acct-f textarea:focus{border-color:var(--acct-glow,var(--p));box-shadow:0 0 0 3px color-mix(in srgb,var(--acct-glow,var(--p)) 30%,transparent),0 0 24px color-mix(in srgb,var(--acct-glow,var(--p)) 30%,transparent)}
.acct.acct-v-midnight .acct-go{min-height:50px;border-radius:12px;background:linear-gradient(135deg,var(--acct-glow,var(--p)),color-mix(in srgb,var(--acct-glow,var(--p)) 65%,var(--a)));color:var(--acct-on-glow,var(--on-p));box-shadow:0 12px 30px -10px color-mix(in srgb,var(--acct-glow,var(--p)) 70%,transparent)}
.acct.acct-v-midnight .acct-ok{background:rgba(34,197,94,.14);color:#86efac}
.acct.acct-v-midnight .acct-c{box-shadow:inset 0 0 0 1px var(--line)}
.acct.acct-v-midnight .acct-alt label,.acct.acct-v-midnight .acct-reply b{color:var(--acct-glow,var(--p))}

/* Full screen: covers the whole screen like an app */
.acct.acct-v-fullscreen{padding:0}
.acct.acct-v-fullscreen .acct-scrim{display:none}
.acct.acct-v-fullscreen .acct-box{width:100%;height:100%;max-height:none;border-radius:0;padding:56px 22px 32px;display:flex;justify-content:center;align-items:flex-start;background:radial-gradient(90% 45% at 50% 0%,color-mix(in srgb,var(--p) 14%,transparent),transparent 70%),var(--bg);box-shadow:none;animation:acct-fade .2s ease-out}
@keyframes acct-fade{from{opacity:0}to{opacity:1}}
.acct.acct-v-fullscreen .acct-main{width:min(400px,100%);margin:auto 0}
.acct.acct-v-fullscreen .acct-av.lg{width:72px;height:72px;border-radius:22px;font-size:28px;box-shadow:0 14px 30px -12px color-mix(in srgb,var(--p) 60%,transparent)}
.acct.acct-v-fullscreen h2{font-size:28px;font-weight:800;letter-spacing:-.025em}
.acct.acct-v-fullscreen .acct-x{position:fixed;top:16px;right:16px;width:44px;height:44px;background:var(--card);box-shadow:0 0 0 1px var(--line)}
.acct.acct-v-fullscreen .acct-f input,.acct.acct-v-fullscreen .acct-f textarea{background:var(--card);min-height:54px;border-radius:14px}
.acct.acct-v-fullscreen .acct-go{min-height:54px;font-size:16px}
.acct.acct-v-fullscreen .acct-tabs{background:color-mix(in srgb,var(--text) 7%,transparent)}
/* Sign in window styles on phones: a sheet from the bottom, panels stacked on top */
@media (max-width:860px){
  :is(.acct-v-minimal,.acct-v-soft,.acct-v-material,.acct-v-glass,.acct-v-midnight).acct .acct-box{width:100%;max-height:92dvh;border-radius:26px 26px 0 0;padding:30px 20px calc(24px + env(safe-area-inset-bottom))}
  .acct.acct-v-split.is-guest .acct-box,.acct.acct-v-fashion.is-guest .acct-box{grid-template-columns:minmax(0,1fr);width:100%;min-height:0;max-height:94dvh;overflow:auto;border-radius:24px 24px 0 0}
  .acct.acct-v-fashion.is-guest .acct-box{border-radius:0;grid-template-rows:170px auto}
  .acct.acct-v-split .acct-side{padding:24px 20px}
  .acct.acct-v-split .acct-perks,.acct.acct-v-split .acct-side-tag{display:none}
  .acct.acct-v-split .acct-side-logo{width:44px;height:44px;border-radius:13px;font-size:18px;margin-bottom:12px}
  .acct.acct-v-split .acct-side-title{font-size:21px}
  .acct.acct-v-fashion .acct-side{padding:20px 22px}
  .acct.acct-v-fashion .acct-side-title{font-size:26px}
  .acct.acct-v-split.is-guest .acct-main,.acct.acct-v-fashion.is-guest .acct-main{padding:24px 20px calc(24px + env(safe-area-inset-bottom))}
  .acct.acct-v-fashion h2{font-size:26px}
  .acct.acct-v-split.is-guest .acct-x,.acct.acct-v-fashion.is-guest .acct-x{background:rgba(255,255,255,.9);color:#111}
  .acct.acct-v-fullscreen .acct-box{max-height:none;padding:68px 20px calc(28px + env(safe-area-inset-bottom))}
}
/* Member prices block */
.loyalty-blk .eyebrow{display:inline-flex;align-items:center;gap:6px}
.loyalty-blk .eyebrow i{color:var(--a)}

/* ── Hero part ──────────────────────────────────────── */
.hero{position:relative;overflow:hidden;background:var(--hero-soft);color:var(--hero-ink);--hb:var(--p);--hb-on:var(--on-p)}
.hero-h-small{--hp:56px;--hmin:400px}.hero-h-medium{--hp:92px;--hmin:540px}.hero-h-large{--hp:132px;--hmin:700px}
.hero-in{position:relative;z-index:1}
.hero-copy{min-width:0;position:relative;z-index:1}
.hero-kicker{display:inline-flex;align-items:center;gap:8px;padding:7px 14px;margin-bottom:20px;border-radius:999px;font-size:13px;font-weight:700;text-decoration:none;background:color-mix(in srgb,var(--a) 20%,transparent);color:inherit}
.hero-kicker i{color:var(--a)}
.hero h1{font-size:clamp(36px,5.6vw,66px);line-height:1.03}
.hero-tag{margin:18px 0 0;max-width:600px;font-size:clamp(16px,1.6vw,19.5px);line-height:1.5;color:color-mix(in srgb,currentColor 74%,transparent)}
.hero-btns{display:flex;flex-wrap:wrap;gap:10px;margin-top:30px}
.btn-hero{background:var(--hb);color:var(--hb-on)}
.hero-facts{list-style:none;margin:28px 0 0;padding:0;display:flex;flex-wrap:wrap;gap:8px 24px;font-size:14px;color:color-mix(in srgb,currentColor 72%,transparent)}
.hero-facts li{display:flex;align-items:center;gap:8px;min-width:0}
.hero-facts i{color:var(--p)}
.hero-media{position:relative;overflow:hidden;border-radius:calc(var(--radius) + 6px);background:var(--img-bg)}
.hero-media img{width:100%;height:100%;object-fit:cover}
.hero-media.is-collage{display:grid;grid-template-columns:1fr 1fr;gap:10px;padding:10px;background:color-mix(in srgb,var(--p) 9%,var(--card))}
.hero-media.is-collage span{overflow:hidden;border-radius:calc(var(--radius) - 2px);background:#fff;min-height:0}
.hero-media.is-collage span:first-child:nth-last-child(3){grid-row:span 2}
.hero-media.is-brand{display:flex;align-items:center;justify-content:center;background:radial-gradient(circle at 30% 25%,color-mix(in srgb,var(--a) 55%,transparent),transparent 55%),var(--hero-bg)}
.hero-brand{width:42%;aspect-ratio:1;border-radius:28%;background:#fff;display:flex;align-items:center;justify-content:center;font:800 clamp(48px,7vw,96px)/1 var(--head);color:var(--p);box-shadow:0 30px 60px -24px rgba(0,0,0,.5)}
.hero-brand img{width:78%;height:78%;object-fit:contain}
.hero-bg{position:absolute;inset:0;background-size:cover;background-position:center}
.hero-bg::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.66),rgba(0,0,0,.22) 78%),linear-gradient(0deg,rgba(0,0,0,.38),transparent 55%)}
/* Split */
.hero-split .hero-in{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr);gap:56px;align-items:center;padding-top:var(--hp);padding-bottom:var(--hp)}
.hero-split .hero-media{aspect-ratio:5/4}
/* Centred */
.hero-centered{text-align:center}
.hero-centered .hero-in{padding-top:var(--hp);padding-bottom:calc(var(--hp) * .7)}
.hero-centered .hero-copy{display:flex;flex-direction:column;align-items:center}
.hero-centered .hero-tag{margin-inline:auto}
.hero-centered .hero-btns,.hero-centered .hero-facts{justify-content:center}
.hero-centered .hero-media{margin-top:52px;aspect-ratio:21/9}
.hero-centered .hero-media.is-collage{grid-template-columns:repeat(4,1fr)}
.hero-centered .hero-media.is-collage span:first-child:nth-last-child(3){grid-row:auto}
/* Cover */
.hero-cover{display:flex;align-items:center;min-height:var(--hmin);background:var(--hero-bg);color:var(--hero-on);--hb:var(--a);--hb-on:var(--on-a)}
.hero-cover .hero-in{width:100%;padding-top:var(--hp);padding-bottom:var(--hp)}
.hero-cover .hero-copy{max-width:700px}
.hero-cover .hero-facts i,.hero-boxed .hero-facts i,.hero-banner .hero-facts i{color:inherit}
.hero-cover .hero-kicker,.hero-boxed .hero-kicker,.hero-banner .hero-kicker{background:rgba(255,255,255,.16);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px)}
.hero-cover .hero-kicker i,.hero-boxed .hero-kicker i,.hero-banner .hero-kicker i{color:inherit}
.hero-cover h1{font-size:clamp(40px,6.4vw,78px)}
/* Boxed */
.hero-boxed{background:transparent;--hb:var(--a);--hb-on:var(--on-a)}
.hero-boxed .hero-in{padding-top:22px}
.hero-box{position:relative;display:flex;align-items:flex-end;min-height:calc(var(--hmin) - 80px);border-radius:calc(var(--radius) + 10px);overflow:hidden;background:var(--hero-bg);color:var(--hero-on);box-shadow:0 30px 60px -36px rgba(15,23,42,.55)}
.hero-box .hero-bg::after{background:linear-gradient(0deg,rgba(0,0,0,.74),rgba(0,0,0,.15) 72%)}
.hero-box .hero-copy{padding:clamp(28px,5vw,60px);max-width:760px}
/* Banner */
.hero-banner{background:var(--hero-bg);color:var(--hero-on);--hb:var(--a);--hb-on:var(--on-a)}
.hero-banner .hero-in{display:flex;align-items:center;justify-content:space-between;gap:20px 40px;flex-wrap:wrap;padding-top:calc(var(--hp) * .45);padding-bottom:calc(var(--hp) * .45)}
.hero-banner .hero-copy{flex:1 1 420px}
.hero-banner .hero-kicker{margin-bottom:12px}
.hero-banner h1{font-size:clamp(28px,3.6vw,44px)}
.hero-banner .hero-tag{margin-top:8px;font-size:16px}
.hero-banner .hero-btns{margin-top:18px}
/* Shared by the shape heroes: the picture sits on a decorative shape in .hero-art */
.hero-art{position:relative;min-width:0}
.hero-art .hero-media{position:relative;z-index:1}
.hero-poster .hero-kicker,.hero-fullscreen .hero-kicker{background:rgba(255,255,255,.16);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px)}
.hero-poster .hero-kicker i,.hero-fullscreen .hero-kicker i{color:inherit}
@keyframes hero-bob{50%{translate:0 -10px}}
/* Circle: photo over a big soft circle, headline on the right */
.hero-circle{background:var(--bg);--hb:var(--text);--hb-on:var(--bg)}
.hero-circle .hero-in{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:56px;align-items:center;padding-top:calc(var(--hp) * .6);padding-bottom:calc(var(--hp) * .6)}
.hero-circle .hero-art{order:-1}
.art-disc{position:absolute;left:20%;top:50%;width:80%;aspect-ratio:1;transform:translateY(-50%);border-radius:50%;background:color-mix(in srgb,var(--p) 8%,color-mix(in srgb,var(--text) 7%,var(--bg)))}
.hero-circle .hero-media{width:70%;aspect-ratio:4/5;border-radius:4px;box-shadow:0 30px 60px -30px rgba(0,0,0,.45)}
.hero-circle h1{font-size:clamp(38px,5.2vw,66px)}
.hero-circle .btn-hero{border-radius:3px;min-width:180px}
/* Curve: photo in a big curved shape in the main colour, soft rings behind */
.hero-curve{background:var(--bg)}
.hero-curve .hero-in{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:40px;align-items:center;padding-top:calc(var(--hp) * .55);padding-bottom:calc(var(--hp) * .55)}
.hero-curve h1{font-size:clamp(34px,4.8vw,60px)}
.hero-curve .h1-lead{display:block;font-weight:400}
.hero-curve .h1-hl{display:block;font-weight:800;text-transform:uppercase}
.hero-curve .hero-btns .btn{border-radius:20px 0 20px 0}
.hero-curve .hero-art{aspect-ratio:1}
.art-ring{position:absolute;border-radius:50%;border:clamp(18px,3vw,38px) solid color-mix(in srgb,var(--text) 6%,transparent)}
.art-ring.r1{inset:-4% -16% 14% 8%}
.art-ring.r2{inset:30% 30% -26% -20%;border-width:clamp(10px,1.6vw,22px)}
.hero-art .hero-media{position:relative}
.hero-curve .hero-media{position:absolute;left:10%;right:6%;top:12%;bottom:0;border-radius:50% 50% 28px 28px / 40% 40% 28px 28px;background:var(--p);box-shadow:0 30px 60px -30px color-mix(in srgb,var(--p) 70%,#000)}
.hero-curve .hero-media.is-brand{background:var(--hero-bg)}
.hero-social{display:flex;gap:8px;margin-top:28px}
.hero-social a{width:36px;height:36px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;text-decoration:none;font-size:14px;color:var(--p);box-shadow:inset 0 0 0 1.5px var(--p);transition:background .15s,color .15s}
.hero-social a:hover{background:var(--p);color:var(--on-p)}
/* Playful: centred, the last word highlighted with a squiggle, round photo collage, floating icons */
.hero-playful{text-align:center;background:var(--bg);background-image:repeating-linear-gradient(90deg,transparent 0 calc(12.5% - 1px),color-mix(in srgb,var(--text) 6%,transparent) calc(12.5% - 1px) 12.5%)}
.hero-playful .hero-in{padding-top:calc(var(--hp) * .6);padding-bottom:calc(var(--hp) * .5)}
.hero-playful .hero-copy{display:flex;flex-direction:column;align-items:center;max-width:820px;margin:0 auto}
.hero-playful h1{font-size:clamp(36px,5.4vw,66px)}
.hero-playful .h1-hl{position:relative;color:var(--a);white-space:nowrap}
.hero-playful .h1-hl::after{content:"";position:absolute;left:0;right:0;bottom:-.16em;height:.24em;background:currentColor;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 6'%3E%3Cpath d='M0 3 Q5 0 10 3 T20 3' fill='none' stroke='black' stroke-width='2'/%3E%3C/svg%3E") repeat-x 0 50%/.8em 100%;mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 6'%3E%3Cpath d='M0 3 Q5 0 10 3 T20 3' fill='none' stroke='black' stroke-width='2'/%3E%3C/svg%3E") repeat-x 0 50%/.8em 100%}
.hero-playful .hero-tag{margin-inline:auto}
.hero-chips{list-style:none;margin:22px 0 0;padding:0;display:flex;flex-wrap:wrap;justify-content:center;gap:8px}
.hero-chips li{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;border-radius:999px;font-size:13.5px;font-weight:600;background:var(--card);box-shadow:0 0 0 1px var(--line)}
.hero-chips i{color:var(--p)}
.hero-playful .hero-btns{justify-content:center}
.hero-playful .hero-art{width:min(440px,90%);aspect-ratio:1;margin:46px auto 0}
.art-arc{position:absolute;inset:-5%;border-radius:50%;border:14px solid transparent;border-top-color:var(--a);border-right-color:var(--p);transform:rotate(-24deg)}
.hero-playful .hero-media{position:absolute;inset:0;border-radius:50%;box-shadow:0 30px 60px -30px rgba(0,0,0,.4)}
.hero-playful .hero-media.is-collage{gap:6px;padding:0;background:var(--card)}
.hero-playful .hero-media.is-collage span{border-radius:0}
.hero-deco i{position:absolute;z-index:0;width:54px;height:54px;border-radius:16px;display:flex;align-items:center;justify-content:center;font-size:22px;background:var(--card);box-shadow:0 14px 28px -14px rgba(0,0,0,.35);animation:hero-bob 6s ease-in-out infinite}
.hero-deco .d1{left:7%;top:18%;color:var(--a);rotate:-12deg}
.hero-deco .d2{right:8%;top:24%;color:var(--p);rotate:10deg;animation-delay:-2s}
.hero-deco .d3{left:12%;bottom:16%;color:var(--p);rotate:8deg;animation-delay:-4s}
.hero-deco .d4{right:11%;bottom:22%;color:var(--a);rotate:-8deg;animation-delay:-1s}
/* Showroom: soft grey, tall capital headline, large clean photo, outlined square button */
.hero-showroom{background:linear-gradient(90deg,color-mix(in srgb,var(--text) 5%,var(--bg)),var(--bg) 75%);--hb:transparent;--hb-on:var(--text)}
.hero-showroom .hero-in{display:grid;grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:40px;align-items:center;min-height:var(--hmin);padding-top:calc(var(--hp) * .5);padding-bottom:calc(var(--hp) * .5)}
.hero-showroom h1{font-size:clamp(40px,5.8vw,78px);text-transform:uppercase;letter-spacing:.01em;line-height:1.02}
.hero-showroom .btn-hero{border-radius:0;box-shadow:inset 0 0 0 2px currentColor;text-transform:uppercase;letter-spacing:.1em;font-size:13px}
.hero-showroom .hero-media{aspect-ratio:4/3;border-radius:0;background:transparent}
/* Offset frame: two colour headline, photo on an offset block in the highlight colour */
.hero-frame{background:var(--bg);--hb:transparent;--hb-on:var(--p)}
.hero-frame .hero-in{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:56px;align-items:center;padding-top:calc(var(--hp) * .6);padding-bottom:calc(var(--hp) * .6)}
.hero-frame h1{font-size:clamp(36px,5vw,64px);text-transform:uppercase;letter-spacing:.04em;line-height:1.05}
.hero-frame .h1-lead{display:block;color:var(--a)}
.hero-frame .h1-hl{display:block;color:var(--p)}
.hero-frame .btn-hero{border-radius:0;min-width:180px;box-shadow:inset 0 0 0 1.5px var(--p);text-transform:uppercase;letter-spacing:.14em;font-size:12.5px}
.hero-dots{display:block;width:4px;height:110px;margin-top:40px;background:radial-gradient(circle,var(--p) 1.6px,transparent 2px) 0 0/4px 10px repeat-y}
.hero-frame .hero-art{width:min(440px,100%);justify-self:center;padding:28px 28px 0 0}
.art-block{position:absolute;top:0;right:0;width:82%;height:86%;background:var(--a)}
.hero-frame .hero-media{aspect-ratio:4/5;border-radius:0}
/* Big letters: dark poster, the name in giant outline letters behind one tall picture */
.hero-poster{background:radial-gradient(ellipse 60% 70% at 55% 45%,color-mix(in srgb,var(--p) 22%,#1a1a1f),#0b0b0d 72%);color:#f4f1ec;--hb:var(--a);--hb-on:var(--on-a)}
.hero-big{position:absolute;left:0;right:0;top:50%;transform:translateY(-50%);padding:0 2vw;text-align:center;font:200 var(--big-fs)/1 var(--head);letter-spacing:.08em;text-transform:uppercase;color:transparent;-webkit-text-stroke:1px rgba(255,255,255,.26);overflow-wrap:anywhere;pointer-events:none}
.hero-poster .hero-in{display:grid;grid-template-columns:minmax(0,1fr) minmax(220px,340px) minmax(0,1fr);gap:44px;align-items:center;min-height:var(--hmin);padding-top:calc(var(--hp) * .5);padding-bottom:calc(var(--hp) * .5)}
.hero-poster-title{font-size:clamp(24px,2.6vw,36px);font-style:italic;font-weight:400;letter-spacing:0;text-transform:none;line-height:1.2;color:rgba(255,255,255,.82)}
.hero-poster .hero-tag{font-size:15px}
.hero-poster .hero-btns .btn{border-radius:0;text-transform:uppercase;letter-spacing:.12em;font-size:12.5px}
.hero-poster .hero-media{aspect-ratio:3/4;border-radius:6px;box-shadow:0 40px 80px -30px rgba(0,0,0,.85)}
.art-note{position:absolute;left:calc(100% + 44px);bottom:12%;list-style:none;margin:0;padding:0;width:max-content;max-width:min(260px,26vw);font:italic 400 clamp(16px,1.6vw,22px)/1.4 var(--head);color:rgba(255,255,255,.7)}
/* Full screen: photo fills the screen, wide spaced capitals in the middle */
.hero-fullscreen{display:flex;align-items:center;text-align:center;min-height:88vh;min-height:88svh;background:var(--hero-bg);color:#fff;--hb:var(--a);--hb-on:var(--on-a)}
.hero-fullscreen.hero-h-small{min-height:70vh;min-height:70svh}
.hero-fullscreen.hero-h-large{min-height:100vh;min-height:100svh}
.hero-fullscreen .hero-bg{filter:grayscale(.35)}
.hero-fullscreen .hero-bg::after{background:rgba(0,0,0,.52)}
.hero-fullscreen .hero-in{width:100%;padding-top:var(--hp);padding-bottom:var(--hp)}
.hero-fullscreen .hero-copy{display:flex;flex-direction:column;align-items:center;max-width:1000px;margin:0 auto}
.hero-pre{margin:0 0 22px;font:italic 400 clamp(14px,1.5vw,19px)/1.5 Georgia,"Times New Roman",serif;letter-spacing:.3em}
.hero-fullscreen h1{font-size:clamp(34px,5.2vw,70px);font-weight:700;letter-spacing:.14em;text-transform:uppercase;line-height:1.15}
.hero-fullscreen .hero-btns{justify-content:center;margin-top:40px}
.hero-fullscreen .hero-btns .btn{border-radius:0;min-height:52px;padding:0 32px;text-transform:uppercase;letter-spacing:.16em;font-size:12.5px}
.hero-down{position:absolute;left:calc(50% - 20px);bottom:18px;z-index:2;width:40px;height:40px;display:flex;align-items:center;justify-content:center;color:#fff;opacity:.75;font-size:18px;animation:hero-bob 2.4s ease-in-out infinite}
@media (prefers-reduced-motion:reduce){.hero-deco i,.hero-down{animation:none}}

/* ── Sections ───────────────────────────────────────── */
section.blk{padding:72px 0 8px;scroll-margin-top:96px}
.sec-head{counter-increment:sec;display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:26px}
.eyebrow{display:block;font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--p);margin-bottom:8px;font-style:normal}
.sec-head h2{font-size:clamp(26px,3.2vw,36px)}
.sec-head .sub{color:var(--muted);font-size:15px;margin-top:6px}
.card{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow)}

/* Banners */
.b-track{display:flex;gap:16px;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;border-radius:var(--radius)}
.b-track::-webkit-scrollbar{display:none}
.banner{display:block;flex:0 0 100%;scroll-snap-align:start;border-radius:var(--radius);overflow:hidden;background:var(--card);box-shadow:var(--shadow)}
.banner img{display:block;width:100%;height:auto;max-height:540px;object-fit:cover}
.b-dots{display:flex;justify-content:center;gap:7px;margin-top:14px}
.b-dots button{width:8px;height:8px;border-radius:99px;border:0;background:var(--line);padding:0;cursor:pointer;transition:width .2s,background .2s}
.b-dots button.on{width:24px;background:var(--p)}

/* ── Product card part ──────────────────────────────── */
.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:22px}
.shape-square{--ar:1/1}.shape-portrait{--ar:4/5}.shape-landscape{--ar:4/3}
.pcard{position:relative;display:flex;flex-direction:column;min-width:0;overflow:hidden;background:var(--pc-bg);border-radius:var(--pc-r);box-shadow:var(--pc-shadow);transition:transform .25s,box-shadow .25s}
.pc-img{position:relative;aspect-ratio:var(--ar);overflow:hidden;display:flex;align-items:center;justify-content:center;background:var(--img-bg);color:var(--img-ink);font-size:38px}
.pc-img img{width:100%;height:100%;object-fit:var(--img-fit);padding:var(--img-pad);transition:transform .6s cubic-bezier(.2,.7,.2,1)}
.pcard:hover .pc-img img{transform:scale(1.045)}
.pc-badge{position:absolute;top:10px;left:10px;z-index:2;background:var(--badge);color:var(--on-badge);font-size:11.5px;font-weight:700;letter-spacing:.02em;padding:5px 10px;border-radius:var(--badge-r);line-height:1.2}
.pc-oos{position:absolute;top:10px;right:10px;z-index:2;background:rgba(15,23,42,.8);color:#fff;font-size:11px;font-weight:600;padding:4px 9px;border-radius:var(--badge-r)}
.pc-body{display:flex;flex-direction:column;gap:4px;flex:1;min-width:0;padding:15px 16px 16px}
.pc-name{font-family:var(--name-f);font-weight:var(--name-w);text-transform:var(--name-tt);letter-spacing:var(--name-ls);font-size:var(--name-fs);font-style:normal;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.pc-desc{margin:0;color:var(--muted);font-size:13px;line-height:1.45;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.pc-foot{margin-top:auto;padding-top:10px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.price{display:flex;align-items:baseline;gap:4px 8px;flex-wrap:wrap;min-width:0}
.price b{font-size:17px;font-weight:800;color:var(--price);white-space:nowrap}
.price s{color:var(--muted);font-size:13px;white-space:nowrap}
.pc-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:0 14px;border-radius:var(--btn-r);background:var(--p);color:var(--on-p);font-size:13.5px;font-weight:var(--btn-w);text-transform:var(--btn-tt);letter-spacing:var(--btn-ls);text-decoration:none;white-space:nowrap;transition:filter .15s,transform .15s}
.pc-btn:hover{filter:brightness(1.08)}
.pc-btn.off{opacity:.45;cursor:not-allowed;filter:none}
/* Products with variants: a short summary on the card ("2 colors · 5 sizes") and a
   "Choose options" button that opens a panel over the card, so every card in the grid
   keeps the same height. */
.pc-vsum{display:flex;align-items:center;gap:6px}
.pc-vsum i{font-size:11px;opacity:.8}
.pc-panel{position:absolute;left:0;right:0;bottom:0;z-index:5;max-height:100%;overflow-y:auto;overscroll-behavior:contain;display:flex;flex-direction:column;gap:10px;padding:12px 14px 14px;background:var(--card);color:var(--text);border-radius:var(--pc-r);box-shadow:0 -10px 30px -12px rgba(15,23,42,.35),0 0 0 1px var(--line);transform:translateY(16px);opacity:0;transition:transform .22s cubic-bezier(.2,.8,.2,1),opacity .2s}
.pc-panel.open{transform:none;opacity:1}
.pc-panel[hidden]{display:none}
.pc-panel-head{display:flex;align-items:center;gap:10px}
.pc-panel-head b{flex:1;min-width:0;font-size:13.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pc-panel-x{appearance:none;flex-shrink:0;width:28px;height:28px;border-radius:50%;border:0;background:color-mix(in srgb,var(--text) 8%,transparent);color:var(--text);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:12px}
.pc-panel-x:hover{background:color-mix(in srgb,var(--text) 14%,transparent)}
.pc-opts{display:flex;flex-direction:column;gap:9px;min-width:0}
.pc-og{display:flex;flex-direction:column;gap:5px;min-width:0}
.pc-og-l{font-size:10.5px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.pc-og-v{display:flex;flex-wrap:wrap;gap:5px}
.pc-var{appearance:none;font:inherit;font-size:12px;font-weight:600;line-height:1;min-width:34px;height:30px;padding:0 11px;border-radius:999px;border:1px solid var(--line);background:transparent;color:var(--text);cursor:pointer;white-space:nowrap;transition:border-color .15s,background .15s,color .15s}
.pc-var:hover{border-color:var(--p)}
.pc-var[aria-pressed="true"]{background:var(--p);border-color:var(--p);color:var(--on-p)}
.pc-var.oos{color:var(--muted);text-decoration:line-through;opacity:.6}
.pc-var:focus-visible{outline:2px solid var(--p);outline-offset:1px}
.pc-panel-foot{display:flex;flex-direction:column;align-items:stretch;gap:8px;padding-top:10px;margin-top:auto;border-top:1px solid var(--line)}
.pc-panel-foot .price b{font-size:15.5px}
.pc-panel .pc-btn.pc-order{width:100%;height:40px;min-height:40px;padding:0 14px;border-radius:var(--btn-r);background:var(--p);color:var(--on-p);box-shadow:none;font-size:13.5px}
.pc-panel .pc-btn.pc-order span{display:inline}
.pc-btn .pc-s{display:none}
.cards-list .pc-panel{top:0;bottom:auto;min-height:100%;max-height:none}
/* Phones: the options open as a sheet from the bottom of the screen (moved to <body> by the script) */
.pc-scrim{position:fixed;inset:0;z-index:1990;background:rgba(15,23,42,.45);opacity:0;transition:opacity .2s}
.pc-scrim.open{opacity:1}
.pc-panel.sheet{position:fixed;left:0;right:0;bottom:0;top:auto;z-index:2000;max-height:82vh;min-height:0;gap:14px;padding:10px 18px calc(18px + env(safe-area-inset-bottom));border-radius:20px 20px 0 0;box-shadow:0 -12px 40px rgba(15,23,42,.25);transform:translateY(100%);opacity:1}
.pc-panel.sheet.open{transform:none}
.pc-panel.sheet::before{content:"";align-self:center;width:38px;height:4px;border-radius:4px;background:var(--line);margin-bottom:2px}
.pc-panel.sheet .pc-panel-head b{font-size:16px}
.pc-panel.sheet .pc-var{height:36px;min-width:44px;font-size:13.5px;padding:0 14px}
.pc-panel.sheet .pc-og-v{gap:8px}
/* Price keeps its natural width (never shrinks under its text); the button takes the rest,
   and drops to its own full-width row when the two cannot share one line */
.pc-panel.sheet .pc-panel-foot{flex-direction:row;flex-wrap:wrap;align-items:center;gap:10px 14px}
.pc-panel.sheet .pc-panel-foot .price{flex:0 1 auto;min-width:auto}
.pc-panel.sheet .pc-panel-foot .price b{font-size:18px}
.pc-panel.sheet .pc-btn.pc-order{width:auto;flex:1 1 150px;min-width:150px;height:46px}
.pc-panel.sheet .pc-btn.pc-order span{overflow:hidden;text-overflow:ellipsis}
body.pc-lock{overflow:hidden}
/* Shop: soft tinted tile, photo on top, name and options in small type, price with a round order button */
.cards-shop{gap:18px}
.cards-shop .pcard{background:color-mix(in srgb,var(--p) 5%,var(--card));box-shadow:none;border:1px solid color-mix(in srgb,var(--p) 10%,var(--line))}
.cards-shop .pcard:hover{border-color:color-mix(in srgb,var(--p) 35%,var(--line));transform:translateY(-3px)}
.cards-shop .pc-img{margin:8px 8px 0;border-radius:calc(var(--pc-r) - 6px);background:var(--card)}
.cards-shop .pc-body{padding:10px 12px 12px;gap:3px}
.cards-shop .pc-name{font-size:14px;-webkit-line-clamp:1}
.cards-shop .pc-desc{font-size:12px;-webkit-line-clamp:1}
.cards-shop .pc-foot{flex-wrap:nowrap;padding-top:8px}
.cards-shop .price b{font-size:16px}
.cards-shop .pc-foot .pc-btn{width:40px;height:40px;min-height:40px;padding:0;flex-shrink:0;border-radius:50%}
.cards-shop .pc-foot .pc-btn > span{display:none}
/* Classic */
.cards-classic .pcard:hover{transform:translateY(-4px);box-shadow:0 2px 4px rgba(15,23,42,.05),0 24px 48px -20px rgba(15,23,42,.3)}
.cards-classic .pc-foot{flex-direction:column;align-items:stretch}
.cards-classic .pc-btn{width:100%}
/* Minimal */
.cards-minimal{gap:36px 22px}
.cards-minimal .pcard{background:transparent;box-shadow:none;border-radius:0;overflow:visible}
.cards-minimal .pc-img{border-radius:var(--pc-r)}
.cards-minimal .pc-body{padding:13px 2px 0}
.cards-minimal .pc-btn{min-height:30px;padding:0 0 2px;border-radius:0;background:transparent;color:var(--text);box-shadow:inset 0 -1.5px 0 currentColor}
/* Overlay */
.cards-overlay .pcard{background:var(--img-bg)}
.cards-overlay .pc-img{aspect-ratio:var(--ar)}
.cards-overlay .pc-body{position:absolute;inset:auto 0 0 0;z-index:1;padding:56px 16px 16px;color:#fff;background:linear-gradient(0deg,rgba(0,0,0,.84),rgba(0,0,0,.4) 58%,transparent)}
.cards-overlay .pc-desc{display:none}
.cards-overlay .pc-foot{flex-wrap:nowrap}
.cards-overlay .price b{color:#fff}
.cards-overlay .price s{color:rgba(255,255,255,.72)}
.cards-overlay .pc-btn{width:42px;padding:0;flex-shrink:0;border-radius:50%;background:#fff;color:#111}
.cards-overlay .pc-btn span{display:none}
.cards-overlay .pcard:hover{transform:translateY(-3px)}
/* Compact */
.cards-compact{grid-template-columns:repeat(auto-fill,minmax(172px,1fr));gap:14px}
.cards-compact .pc-body{padding:11px 12px 12px;gap:2px}
.cards-compact .pc-name{font-size:13.5px}
.cards-compact .pc-desc{display:none}
.cards-compact .pc-foot{flex-wrap:nowrap;padding-top:8px}
.cards-compact .price b{font-size:16px}
.cards-compact .price s{font-size:12px}
.cards-compact .pc-btn{width:36px;min-height:36px;padding:0;flex-shrink:0;border-radius:10px}
.cards-compact .pc-btn span{display:none}
.cards-compact .pcard:hover{box-shadow:0 0 0 2px var(--p),0 14px 28px -16px rgba(15,23,42,.35)}
/* List */
.cards-list{grid-template-columns:repeat(auto-fill,minmax(380px,1fr));gap:14px 28px}
.cards-list .pcard{flex-direction:row;align-items:center;gap:16px;padding:12px;overflow:visible}
.cards-list .pc-img{width:96px;flex-shrink:0;aspect-ratio:1;border-radius:calc(var(--pc-r) - 4px);font-size:26px}
.cards-list .pc-badge{top:5px;left:5px;font-size:10px;padding:3px 7px}
.cards-list .pc-oos{display:none}
.cards-list .pc-body{padding:0}
.cards-list .pc-foot{padding-top:6px;flex-wrap:nowrap}
.cards-list .pc-btn{min-height:36px;font-size:13px}
/* Flat: minimal with sharp square corners everywhere - photo, badges and options panel */
.cards-flat{--pc-r:0px;--badge-r:0px;gap:34px 20px}
.cards-flat .pcard{background:transparent;box-shadow:none;overflow:visible}
.cards-flat .pc-body{padding:12px 0 0;gap:3px}
.cards-flat .pc-foot{flex-wrap:nowrap;padding-top:6px}
.cards-flat .pc-foot .pc-btn{min-height:30px;padding:0;border-radius:0;background:transparent;color:var(--text);font-size:13px;box-shadow:none}
.cards-flat .pc-foot .pc-btn:hover{color:var(--p);filter:none}
/* Outline: hairline border, sharp corners, outlined button that fills on hover */
.cards-outline{--pc-r:0px;--badge-r:0px;gap:18px}
.cards-outline .pcard{background:var(--card);box-shadow:none;border:1px solid var(--line);transition:border-color .2s}
.cards-outline .pcard:hover{border-color:var(--text)}
.cards-outline .pc-img{border-bottom:1px solid var(--line)}
.cards-outline .pc-foot{flex-direction:column;align-items:stretch}
.cards-outline .pc-foot .pc-btn{width:100%;border-radius:0;background:transparent;color:var(--text);box-shadow:inset 0 0 0 1.5px currentColor;transition:background .15s,color .15s}
.cards-outline .pc-foot .pc-btn:hover{background:var(--text);color:var(--bg);filter:none}
/* Centered: inset photo, everything centred, pill button */
.cards-centered .pcard{text-align:center}
.cards-centered .pcard:hover{transform:translateY(-3px)}
.cards-centered .pc-img{margin:10px 10px 0;border-radius:calc(var(--pc-r) - 4px)}
.cards-centered .pc-body{align-items:center;padding:14px 14px 16px}
.cards-centered .pc-vsum{justify-content:center}
.cards-centered .pc-foot{flex-direction:column;align-items:center;gap:10px;width:100%}
.cards-centered .price{justify-content:center}
.cards-centered .pc-foot .pc-btn{border-radius:999px;padding:0 22px;min-height:38px}
.cards-centered .pc-panel{text-align:left}
/* Corner button: round order button sits on the top right of the photo */
.cards-corner .pcard:hover{transform:translateY(-3px)}
.cards-corner .pc-body{padding:12px 14px 14px;gap:2px}
.cards-corner .pc-foot{padding-top:6px}
.cards-corner .pc-foot .pc-btn{position:absolute;top:10px;right:10px;z-index:3;width:40px;height:40px;min-height:40px;padding:0;border-radius:50%;box-shadow:0 6px 16px -6px rgba(15,23,42,.45)}
.cards-corner .pc-foot .pc-btn > span{display:none}
.cards-corner .pcard:hover .pc-foot .pc-btn{transform:scale(1.08)}

/* Campaigns */
.camps{display:grid;gap:20px}
.camp{overflow:hidden;display:grid;grid-template-columns:minmax(0,300px) 1fr}
.camp .cimg{background:linear-gradient(135deg,var(--p),var(--a));min-height:220px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:54px}
.camp .cimg img{width:100%;height:100%;object-fit:cover}
.camp .cbd{padding:26px 28px;display:flex;flex-direction:column;gap:8px}
.camp .pill{align-self:flex-start;background:color-mix(in srgb,var(--a) 18%,transparent);color:color-mix(in srgb,var(--a) 55%,var(--text));font-weight:700;font-size:12.5px;padding:5px 12px;border-radius:999px}
.camp h3{font-size:24px}
.camp .muted{color:var(--muted);font-size:14px}
.camp .items{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;margin-top:10px}
.citem{display:flex;gap:10px;align-items:center;padding:8px;border-radius:12px;background:var(--bg)}
.citem img,.citem .ci{width:44px;height:44px;border-radius:9px;object-fit:cover;background:var(--line);flex-shrink:0;display:flex;align-items:center;justify-content:center;color:var(--muted)}
.citem .n{font-size:13px;font-weight:600;line-height:1.25}
.citem .pr{font-size:12px}.citem .pr b{color:var(--p);white-space:nowrap}.citem .pr s{display:block;color:var(--muted);white-space:nowrap}

/* About / hours / contact / map */
.about{padding:32px 36px;font-size:16.5px}
.rich>:first-child{margin-top:0}.rich>:last-child{margin-bottom:0}
.rich p,.rich ul,.rich ol,.rich blockquote{margin:0 0 .8em}
.rich h3,.rich h4{margin:1.1em 0 .45em;line-height:1.3}.rich h3{font-size:1.25em}.rich h4{font-size:1.08em}
.rich ul,.rich ol{padding-left:1.4em}.rich li{margin:.2em 0}
.rich a{color:var(--p);text-decoration:underline}
.rich blockquote{padding:.2em 0 .2em 1em;border-left:3px solid var(--p);color:var(--muted)}
.two{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.info{padding:28px 30px}
.info h3{font-size:18px;margin-bottom:16px;display:flex;align-items:center;gap:12px}
.info h3 i{width:38px;height:38px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;background:color-mix(in srgb,var(--p) 12%,transparent);color:var(--p);font-size:15px;font-style:normal}
.clist{list-style:none;margin:0;padding:0;display:grid;gap:14px}
.clist li{display:flex;gap:12px;align-items:flex-start}
.clist i{color:var(--p);width:18px;margin-top:5px;text-align:center}
.clist a{text-decoration:none;word-break:break-word}.clist a:hover{color:var(--p)}
.social{display:flex;flex-wrap:wrap;gap:8px;margin-top:20px}
.social a{width:42px;height:42px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:color-mix(in srgb,var(--p) 10%,transparent);color:var(--p);text-decoration:none;transition:background .15s,color .15s}
.social a:hover{background:var(--p);color:var(--on-p)}
.map{overflow:hidden}
.map iframe{display:block;width:100%;height:400px;border:0}
.map-ph{height:400px;display:flex;align-items:center;justify-content:center;font-size:56px;color:var(--muted);background:repeating-linear-gradient(45deg,color-mix(in srgb,var(--text) 4%,var(--bg)) 0 18px,color-mix(in srgb,var(--text) 7%,var(--bg)) 18px 36px)}
.map .mbar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;flex-wrap:wrap}

/* ── Footer part ────────────────────────────────────── */
.site-ftr{margin-top:96px;background:var(--ftr-bg);color:var(--ftr-text);font-size:14.5px}
.site-ftr a{text-decoration:none;color:inherit;transition:color .15s,opacity .15s,background .15s}
.ftr-bottom{display:flex;justify-content:space-between;align-items:center;gap:10px 20px;flex-wrap:wrap;padding-top:22px;padding-bottom:26px;border-top:1px solid var(--ftr-line);color:var(--ftr-muted);font-size:13px}
.ftr-bottom .pw{opacity:.85}
.ftr-social{display:flex;flex-wrap:wrap;gap:8px}
.ftr-social a{width:40px;height:40px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:color-mix(in srgb,var(--ftr-text) 10%,transparent)}
.ftr-social a:hover{background:var(--a);color:var(--on-a)}
.site-ftr .brand-logo{box-shadow:none}
/* Columns */
.ftr-grid{display:grid;grid-template-columns:1.5fr 1fr 1.3fr 1.2fr;gap:40px;padding-top:64px;padding-bottom:48px}
.ftr-brand p{margin:14px 0 18px;color:var(--ftr-muted);max-width:320px;line-height:1.55}
.ftr-col h4{font:700 12.5px/1.3 var(--body);letter-spacing:.1em;text-transform:uppercase;margin-bottom:16px;color:var(--ftr-text)}
.ftr-links{list-style:none;margin:0;padding:0;display:grid;gap:11px;color:var(--ftr-muted)}
.ftr-links a:hover{color:var(--ftr-text)}
.ftr-contact li{display:flex;gap:10px;align-items:flex-start;word-break:break-word}
.ftr-contact i{width:16px;margin-top:4px;text-align:center;color:var(--a)}
.ftr-hours{color:var(--ftr-muted);line-height:1.6}
.ftr-hours a{color:var(--ftr-text)}
/* Call to action */
.ftr-band{display:flex;align-items:center;justify-content:space-between;gap:24px 40px;flex-wrap:wrap;padding-top:56px;padding-bottom:52px}
.ftr-band h3{font-size:clamp(28px,3.4vw,40px);color:var(--ftr-text)}
.ftr-band p{margin:10px 0 0;color:var(--ftr-muted);font-size:16px;max-width:520px}
.ftr-band-btns{display:flex;flex-wrap:wrap;gap:10px}
/* Centred */
.ftr-centered{background:color-mix(in srgb,var(--text) 4%,var(--bg));color:var(--text);--ftr-text:var(--text);--ftr-muted:var(--muted);--ftr-line:var(--line);border-top:1px solid var(--line)}
.ftr-center{display:flex;flex-direction:column;align-items:center;text-align:center;gap:20px;padding-top:56px;padding-bottom:40px}
.ftr-center .brand-name{font-size:22px}
.ftr-nav{display:flex;flex-wrap:wrap;justify-content:center;gap:4px 22px;color:var(--ftr-muted)}
.ftr-nav a:hover{color:var(--ftr-text)}
.ftr-line{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 22px;color:var(--ftr-muted)}
.ftr-line a{display:inline-flex;align-items:center;gap:7px}
.ftr-centered .ftr-bottom{justify-content:center;flex-direction:column;gap:4px}
/* Simple */
.ftr-simple{background:transparent;color:var(--text);--ftr-text:var(--text);--ftr-muted:var(--muted);--ftr-line:var(--line)}
/* Brand card: a rounded panel in the main colour on the page background */
.ftr-card{background:transparent;color:var(--text);--ftr-text:var(--text);--ftr-muted:var(--muted);--ftr-line:var(--line)}
.ftr-panel{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:28px 48px;padding:44px 48px;border-radius:calc(var(--radius) + 10px);background:radial-gradient(circle at 92% 8%,color-mix(in srgb,var(--a) 45%,transparent),transparent 45%),linear-gradient(135deg,var(--p),color-mix(in srgb,var(--p) 62%,#000));color:var(--on-p);--ftr-text:var(--on-p);--ftr-muted:color-mix(in srgb,var(--on-p) 75%,transparent)}
.ftr-panel .brand-name{font-size:24px}
.ftr-panel .brand-mark{background:var(--on-p);color:var(--p)}
.ftr-panel-main p{margin:14px 0 0;color:var(--ftr-muted);max-width:420px;line-height:1.55}
.ftr-panel-main .ftr-band-btns{margin-top:22px}
.btn-light{background:var(--on-p);color:var(--p)}
.ftr-panel-side{display:flex;flex-direction:column;gap:20px}
.ftr-panel-nav{display:grid;grid-template-columns:1fr 1fr;gap:8px 20px;font-weight:600}
.ftr-panel-nav a:hover{opacity:.75}
.ftr-panel .ftr-contact i{color:inherit;opacity:.8}
.ftr-panel .ftr-social a{background:color-mix(in srgb,var(--on-p) 16%,transparent)}
.ftr-card .ftr-bottom{border-top:0}
/* Contact tiles */
.ftr-tiles-wrap{padding-top:52px;padding-bottom:40px}
.ftr-tiles-head{display:flex;align-items:center;justify-content:space-between;gap:16px 30px;flex-wrap:wrap;margin-bottom:28px}
.ftr-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.ftr-tile{display:flex;align-items:center;gap:14px;padding:18px 20px;border-radius:var(--radius);background:color-mix(in srgb,var(--ftr-text) 7%,transparent);box-shadow:inset 0 0 0 1px var(--ftr-line);min-width:0}
.ftr-tile:hover{background:color-mix(in srgb,var(--ftr-text) 12%,transparent)}
.ftr-tile>i{width:46px;height:46px;border-radius:50%;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;background:var(--a);color:var(--on-a);font-size:18px}
.ftr-tile>i.fa-whatsapp{background:#25d366;color:#fff}
.ftr-tile span{display:flex;flex-direction:column;min-width:0}
.ftr-tile b{font-size:15px;color:var(--ftr-text)}
.ftr-tile small{color:var(--ftr-muted);font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
/* Big name */
.ftr-stmt-top{display:flex;align-items:center;justify-content:space-between;gap:14px 30px;flex-wrap:wrap;padding-top:52px}
.ftr-stmt-top .ftr-nav{justify-content:flex-start}
.ftr-stmt-name{font-family:var(--head);font-weight:var(--h-w);font-style:var(--h-st);text-transform:var(--h-tt);letter-spacing:-.05em;line-height:.95;padding:34px 0 26px;white-space:nowrap;overflow:hidden;color:color-mix(in srgb,var(--ftr-text) 92%,transparent)}
/* Footer previews: a hint of page content fills the space above the footer */
body.only-footer{min-height:100vh;display:flex;flex-direction:column}
.only-ph{flex:1;padding:36px 0 56px}
.only-ph .wrap{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
.only-ph i{display:block;height:150px;border-radius:var(--radius);background:color-mix(in srgb,var(--text) 6%,var(--bg))}

/* ── Block parts: banners, campaigns, deals, about, contact, map ─ */
/* Banners: carousel (one banner at a time with side arrows) and grid */
.bn-peek .b-stage{position:relative}
.bn-peek .b-arrow{position:absolute;top:50%;transform:translateY(-50%);z-index:2;width:42px;height:42px;border-radius:50%;border:0;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.92);color:#111;font-size:15px;cursor:pointer;box-shadow:0 6px 18px -6px rgba(0,0,0,.45);transition:transform .2s,background .2s}
.bn-peek .b-arrow:hover{background:#fff;transform:translateY(-50%) scale(1.06)}
.bn-peek .b-prev{left:14px}.bn-peek .b-next{right:14px}
.bn-grid .b-track{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));overflow:visible}
.bn-grid .banner:first-child:nth-last-child(odd){grid-column:1/-1}
/* Campaigns: cards and poster */
.cp-cards{grid-template-columns:repeat(auto-fit,minmax(320px,1fr))}
.cp-cards .camp{grid-template-columns:1fr;grid-template-rows:auto 1fr;align-content:start}
.cp-cards .camp .cimg{min-height:0;aspect-ratio:16/9;position:relative;overflow:hidden}
.cp-cards .camp .cimg img{position:absolute;inset:0;display:block}
.cp-cards .camp .cbd{padding:22px 22px 24px}
.cp-cards .camp .items{grid-template-columns:1fr}
.cp-poster{grid-template-columns:repeat(auto-fit,minmax(min(420px,100%),1fr))}
.cp-poster .camp{position:relative;display:flex;align-items:flex-end;min-height:360px;color:#fff}
.cp-poster .camp .cimg{position:absolute;inset:0;min-height:0;font-size:120px;color:rgba(255,255,255,.18)}
.cp-poster .camp .cimg::after{content:"";position:absolute;inset:0;background:linear-gradient(0deg,rgba(0,0,0,.78),rgba(0,0,0,.1) 70%)}
.cp-poster .camp:not(.has-img) .cimg i{position:absolute;top:28px;right:32px}
.cp-poster .camp .cbd{position:relative;z-index:1;padding:28px}
.cp-poster .camp h3{font-size:32px}
.cp-poster .camp .muted{color:rgba(255,255,255,.82)}
.cp-poster .camp .pill{background:var(--a);color:var(--on-a)}
.cp-poster .camp .items{display:none}
/* Deals: swipe row and spotlight */
.cards.deals-row{display:grid;grid-template-columns:none;grid-auto-flow:column;grid-auto-columns:minmax(230px,260px);overflow-x:auto;scroll-snap-type:x mandatory;padding:4px 4px 14px;margin:-4px;scrollbar-width:thin}
.deals-row .pcard{scroll-snap-align:start}
.cards.deals-spot{grid-template-columns:repeat(4,minmax(0,1fr))}
.deals-spot .pcard:first-child{grid-column:span 2;grid-row:span 2}
.deals-spot .pcard:first-child .pc-name{font-size:calc(var(--name-fs) + 6px)}
.deals-spot .pcard:first-child .price b{font-size:24px}
/* About: with photo, and quote */
.about-split{display:grid;grid-template-columns:minmax(0,.85fr) minmax(0,1.15fr);gap:28px;align-items:stretch}
.about-side{position:relative;overflow:hidden;min-height:300px;border-radius:var(--radius);display:flex;align-items:center;justify-content:center;background:radial-gradient(circle at 30% 25%,color-mix(in srgb,var(--a) 55%,transparent),transparent 55%),var(--hero-bg)}
.about-side>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.about-side .hero-brand{width:46%}
.about-split .about{display:flex;flex-direction:column;justify-content:center}
.about-quote{position:relative;max-width:860px;margin:0 auto;padding:10px 0 0;text-align:center}
.about-quote>i{font-size:42px;color:var(--p);opacity:.35;margin-bottom:16px}
.about-quote .rich{font-family:var(--head);font-size:clamp(20px,2.4vw,28px);line-height:1.45;letter-spacing:-.015em}
.about-quote figcaption{margin-top:20px;color:var(--muted);font-weight:600;font-size:15px}
.ab-quote .sec-head{justify-content:center;text-align:center}
/* About: colour band, over photo, magazine, side title, plain */
.about-badge{flex:none;width:72px;height:72px;border-radius:22px;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;font:800 30px/1 var(--head);color:var(--p);box-shadow:0 14px 30px -14px rgba(0,0,0,.45)}
.about-badge img{width:100%;height:100%;object-fit:contain;padding:8px}
.about-band{display:flex;align-items:flex-start;gap:28px;padding:40px 44px;border-radius:var(--radius);background:radial-gradient(circle at 90% 10%,color-mix(in srgb,var(--a) 45%,transparent),transparent 50%),var(--hero-bg);color:var(--hero-on,#fff);font-size:16.5px}
.about-band .rich a{color:inherit}
.about-band .rich blockquote{border-color:currentColor;color:inherit;opacity:.85}
.about-backdrop{position:relative;overflow:hidden;border-radius:var(--radius);padding:70px 24px;background:var(--hero-bg);display:flex;justify-content:center}
.about-backdrop>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.about-backdrop::before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(180deg,rgba(0,0,0,.15),rgba(0,0,0,.5))}
.about-backdrop .about{position:relative;z-index:2;max-width:720px;width:100%;box-shadow:0 30px 60px -24px rgba(0,0,0,.55)}
.about-mag-pic{position:relative;overflow:hidden;height:280px;border-radius:var(--radius);margin-bottom:30px;display:flex;align-items:center;justify-content:center;background:radial-gradient(circle at 30% 25%,color-mix(in srgb,var(--a) 55%,transparent),transparent 55%),var(--hero-bg)}
.about-mag-pic>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.about-mag-pic .hero-brand{width:auto;height:62%}
.about-mag>.rich{columns:2 320px;column-gap:44px;column-rule:1px solid var(--line);font-size:16.5px}
.about-mag>.rich>p:first-child::first-letter{float:left;font:800 3.6em/.82 var(--head);color:var(--p);margin:.06em .12em 0 0}
.about-mag>.rich h3,.about-mag>.rich h4{break-after:avoid}
.about-ed{display:grid;grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr);gap:44px;align-items:start}
.about-ed-title{position:sticky;top:96px;display:flex;flex-direction:column;gap:18px;padding-top:6px;border-top:3px solid var(--p)}
.about-ed-title .about-badge{margin-top:18px}
.about-ed-title h3{font-family:var(--head);font-size:clamp(30px,4vw,50px);line-height:1.05;letter-spacing:-.03em;margin:0;word-break:break-word}
.about-ed>.rich{font-size:17px;line-height:1.7}
.about-plain{max-width:760px;padding:4px 0 4px 26px;border-left:3px solid var(--p);font-size:17px;line-height:1.75}
/* Contact: action tiles and colour panel */
.ct-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.ct-tile{display:flex;align-items:center;gap:14px;padding:20px;border-radius:var(--radius);background:var(--card);box-shadow:var(--shadow);text-decoration:none;min-width:0;transition:transform .15s,box-shadow .15s}
a.ct-tile[href]:hover{transform:translateY(-2px);box-shadow:0 0 0 2px var(--p),var(--shadow)}
.ct-tile>i{width:50px;height:50px;border-radius:16px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;background:var(--p);color:var(--on-p);font-size:20px}
.ct-tile.is-wa>i{background:#25d366;color:#fff}
.ct-tile span{display:flex;flex-direction:column;min-width:0}
.ct-tile b{font-size:16px}
.ct-tile small{color:var(--muted);font-size:13.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ct-under{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px;margin-top:14px}
.ct-under .social{margin-top:0}
.ct-panel{display:grid;grid-template-columns:1fr 1fr;gap:28px 48px;padding:40px 44px;border-radius:calc(var(--radius) + 6px);background:radial-gradient(circle at 100% 0%,color-mix(in srgb,var(--a) 40%,transparent),transparent 50%),linear-gradient(135deg,var(--p),color-mix(in srgb,var(--p) 65%,#000));color:var(--on-p)}
.ct-panel.one{grid-template-columns:1fr}
.ct-panel h3{font-size:19px;margin-bottom:18px;display:flex;align-items:center;gap:10px}
.ct-panel .clist i{color:inherit;opacity:.8}
.ct-panel .clist a:hover{color:inherit;text-decoration:underline}
.ct-panel .rich a{color:inherit}
.ct-panel .social a{background:color-mix(in srgb,var(--on-p) 16%,transparent);color:inherit}
.ct-panel .social a:hover{background:var(--on-p);color:var(--p)}
/* Map: with details, and full width */
.map-split{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:20px;align-items:stretch}
.map-split .map iframe,.map-split .map .map-ph{height:100%;min-height:380px}
.map-info{display:flex;flex-direction:column;gap:16px}
.map-info h3{margin-bottom:0}
.map-hours{padding-top:14px;border-top:1px solid var(--line);font-size:14.5px}
.map-hours b{display:flex;align-items:center;gap:8px;margin-bottom:6px}
.map-hours b i{color:var(--p)}
.map-info .btn{margin-top:auto;align-self:stretch}
.mp-wide .card.map{margin-inline:calc(50% - 50vw);border-radius:0;box-shadow:none}
.mp-wide .map iframe,.mp-wide .map-ph{height:460px}
.mp-wide .map .mbar{max-width:1200px;margin:0 auto;padding-inline:24px}

/* Phone action bar and WhatsApp button */
.abar{display:none}
.fab{position:fixed;right:20px;bottom:20px;z-index:60;width:56px;height:56px;border-radius:50%;background:#25d366;color:#fff;display:flex;align-items:center;justify-content:center;font-size:28px;box-shadow:0 10px 26px rgba(0,0,0,.25);text-decoration:none;transition:transform .15s}
.fab:hover{transform:scale(1.06)}
body.only-products main section.blk{padding-top:40px}
/* Block previews: short blocks sit in the middle of the card instead of leaving a gap below */
body.only-products{min-height:100vh;display:flex;flex-direction:column;justify-content:center}
body.only-products main{width:100%;padding-bottom:40px}
body.only-footer .site-ftr{margin-top:0}

/* ── Templates ──────────────────────────────────────── */
/* Studio: showroom look, big centred type, airy grey bands */
body.tpl-studio{--bg:#fff;--card:#f5f5f7;--text:#1d1d1f;--muted:#6e6e73;--line:#d2d2d7;--radius:24px;--shadow:none;--body:-apple-system,BlinkMacSystemFont,"Inter","Segoe UI",Roboto,sans-serif;--h-w:700;--h-ls:-.04em;--btn-w:500;--hero-soft:var(--bg);--img-bg:transparent;--price:var(--text);--badge:var(--a);--on-badge:var(--on-a);--hdr-bg:color-mix(in srgb,var(--bg) 72%,transparent);--alt:color-mix(in srgb,var(--text) 4%,var(--bg))}
body.tpl-studio{font-size:16px;letter-spacing:-.01em;--ftr-bg:var(--alt);--ftr-text:var(--text);--ftr-muted:var(--muted);--ftr-line:var(--line)}
body.tpl-studio .hero h1{font-size:clamp(42px,7.2vw,86px);letter-spacing:-.045em}
body.tpl-studio .hero-tag{font-size:clamp(19px,2.2vw,25px);letter-spacing:-.015em}
body.tpl-studio .hero-centered .hero-media{border-radius:32px}
body.tpl-studio section.blk{padding:100px 0;text-align:center}
body.tpl-studio main section.blk:nth-child(even){background:var(--alt);box-shadow:0 0 0 100vmax var(--alt);clip-path:inset(0 -100vmax)}
body.tpl-studio .card,body.tpl-studio .pcard{background:var(--alt)}
body.tpl-studio main section.blk:nth-child(even) .card,body.tpl-studio main section.blk:nth-child(even) .pcard{background:var(--bg)}
body.tpl-studio .cards-minimal .pcard,body.tpl-studio main section.blk:nth-child(even) .cards-minimal .pcard{background:transparent}
body.tpl-studio .sec-head{justify-content:center;margin-bottom:48px}
body.tpl-studio .eyebrow{text-transform:none;letter-spacing:-.01em;font-size:19px;font-weight:600;margin-bottom:10px}
body.tpl-studio .sec-head h2{font-size:clamp(34px,4.8vw,56px);letter-spacing:-.04em;line-height:1.06}
body.tpl-studio .sec-head .sub{font-size:clamp(17px,1.8vw,21px);margin-top:12px}
body.tpl-studio .cards-classic .pc-img{margin:18px 18px 0;border-radius:16px;background:var(--bg)}
body.tpl-studio .cards-classic .pc-body,body.tpl-studio .cards-minimal .pc-body{align-items:center;text-align:center}
body.tpl-studio .cards-classic .pc-name{font-size:18px;letter-spacing:-.02em}
body.tpl-studio .price b{font-weight:500}
body.tpl-studio .camp,body.tpl-studio .info,body.tpl-studio .map .mbar,body.tpl-studio .cards-list .pcard{text-align:left}
body.tpl-studio .camp h3{font-size:30px;letter-spacing:-.035em}
body.tpl-studio .citem{background:var(--bg)}
body.tpl-studio main section.blk:nth-child(even) .citem{background:var(--alt)}
body.tpl-studio .about{background:transparent!important;max-width:860px;margin:0 auto;padding:0;font-size:clamp(19px,2.1vw,24px);line-height:1.5;letter-spacing:-.02em;font-weight:500}
body.tpl-studio .info h3 i{border-radius:50%}
body.tpl-studio .site-ftr{margin-top:0}

/* Minimal: pure white, hairlines, quiet type */
body.tpl-minimal{--bg:#fff;--card:#fff;--text:#111;--muted:#737373;--line:#e9e9e9;--radius:0px;--shadow:none;--body:"Inter",system-ui,-apple-system,"Segoe UI",sans-serif;--h-w:500;--h-ls:-.045em;--btn-w:500;--hero-soft:var(--bg);--img-bg:color-mix(in srgb,var(--text) 4%,var(--bg));--img-ink:color-mix(in srgb,var(--text) 22%,var(--bg));--price:var(--text);--badge:var(--bg);--on-badge:var(--text);--badge-r:0;--name-w:500;--pc-shadow:0 0 0 1px var(--line)}
body.tpl-minimal{font-size:15px;--ftr-bg:var(--bg);--ftr-text:var(--text);--ftr-muted:var(--muted);--ftr-line:var(--line)}
body.tpl-minimal .btn-p,body.tpl-minimal .btn-hero,body.tpl-minimal .pc-btn,body.tpl-minimal .brand-mark{background:var(--text);color:var(--bg)}
body.tpl-minimal .hero-cover .btn-hero,body.tpl-minimal .hero-boxed .btn-hero,body.tpl-minimal .hero-banner .btn-hero{background:#fff;color:#111}
body.tpl-minimal .cards-minimal .pc-btn,body.tpl-minimal .cards-overlay .pc-btn{background:transparent;color:var(--text)}
body.tpl-minimal .cards-overlay .pc-btn{background:#fff;color:#111}
body.tpl-minimal .hero h1{font-size:clamp(40px,6.2vw,74px);letter-spacing:-.05em}
body.tpl-minimal .hero-kicker{background:transparent;box-shadow:inset 0 0 0 1px var(--line);font-weight:500}
body.tpl-minimal .hero-facts i{color:var(--muted)}
body.tpl-minimal section.blk{padding:88px 0 0}
body.tpl-minimal .sec-head{border-top:1px solid var(--line);padding-top:20px;margin-bottom:40px;display:grid;grid-template-columns:minmax(0,200px) 1fr;gap:12px 24px;align-items:start}
body.tpl-minimal .sec-head>div{display:contents}
body.tpl-minimal .eyebrow{color:var(--muted);font-weight:500;letter-spacing:.02em;text-transform:none;font-size:13px;margin:6px 0 0;grid-row:1/3}
body.tpl-minimal .eyebrow::before{content:counter(sec,decimal-leading-zero) "  ";white-space:pre}
body.tpl-minimal .sec-head h2{font-size:clamp(24px,3vw,32px)}
body.tpl-minimal .sec-head .sub{margin-top:0;font-size:14.5px}
body.tpl-minimal .camp,body.tpl-minimal .info,body.tpl-minimal .map{box-shadow:0 0 0 1px var(--line)}
body.tpl-minimal .camp .cimg{background:color-mix(in srgb,var(--text) 4%,var(--bg));color:color-mix(in srgb,var(--text) 22%,var(--bg))}
body.tpl-minimal .camp .pill{background:transparent;box-shadow:inset 0 0 0 1px var(--line);color:var(--text);font-weight:500}
body.tpl-minimal .citem{border-radius:0}
body.tpl-minimal .citem .pr b{color:var(--text)}
body.tpl-minimal .about{padding:0 0 0 224px;font-size:clamp(18px,2vw,22px);line-height:1.6;letter-spacing:-.015em;max-width:1060px}
body.tpl-minimal .info h3 i{background:transparent;color:var(--text);width:auto}
body.tpl-minimal .clist i{color:var(--muted)}
body.tpl-minimal .social a{background:transparent;box-shadow:inset 0 0 0 1px var(--line);color:var(--text)}
body.tpl-minimal .social a:hover{background:var(--text);color:var(--bg)}
body.tpl-minimal .b-dots button.on{background:var(--text)}
body.tpl-minimal .rich a{color:var(--text)}

/* Modern: the base tokens - photo cover, rounded cards, soft shadows */
body.tpl-modern .cards-classic .pc-img{margin:8px 8px 0;border-radius:calc(var(--radius) - 6px)}

/* Tech: dark, glowing grid, mono details */
body.tpl-tech{--bg:#07090e;--card:#0c1017;--text:#e6ebf2;--muted:#8a94a6;--line:#1b2230;--radius:16px;--shadow:none;--body:"Inter",system-ui,sans-serif;--head:"Space Grotesk","Inter",sans-serif;--mono:"JetBrains Mono",ui-monospace,Menlo,monospace;--btn-r:10px;--grid:color-mix(in srgb,var(--text) 6%,transparent)}
body.tpl-tech{--h-w:600;--h-ls:-.04em;--nav-f:var(--mono);--nav-tt:uppercase;--nav-fs:12px;--nav-ls:.06em;--hero-soft:var(--bg);--hdr-bg:color-mix(in srgb,var(--bg) 78%,transparent);--price:var(--text);--badge:color-mix(in srgb,var(--a) 18%,var(--bg));--on-badge:var(--a);--badge-r:6px;--name-w:500;--img-bg:radial-gradient(circle at 50% 35%,color-mix(in srgb,var(--p) 16%,transparent),transparent 70%),color-mix(in srgb,var(--text) 2%,var(--bg));--img-ink:color-mix(in srgb,var(--p) 50%,var(--muted))}
body.tpl-tech{--pc-bg:linear-gradient(180deg,color-mix(in srgb,var(--text) 3%,var(--card)),var(--card));--pc-shadow:inset 0 0 0 1px var(--line);--ftr-bg:#05070b;--ftr-line:var(--line)}
body.tpl-tech .hero:not(.has-photo)::before{content:"";position:absolute;inset:0;background-image:linear-gradient(var(--grid) 1px,transparent 1px),linear-gradient(90deg,var(--grid) 1px,transparent 1px);background-size:48px 48px;-webkit-mask-image:radial-gradient(ellipse 75% 80% at 50% 0%,#000 25%,transparent 75%);mask-image:radial-gradient(ellipse 75% 80% at 50% 0%,#000 25%,transparent 75%)}
body.tpl-tech .hero:not(.has-photo)::after{content:"";position:absolute;top:-260px;left:50%;width:min(1000px,120vw);height:560px;transform:translateX(-50%);background:radial-gradient(closest-side,color-mix(in srgb,var(--p) 42%,transparent),transparent);pointer-events:none}
body.tpl-tech .hero-split h1,body.tpl-tech .hero-centered h1{background:linear-gradient(180deg,var(--text) 35%,color-mix(in srgb,var(--text) 50%,var(--p)));-webkit-background-clip:text;background-clip:text;color:transparent}
body.tpl-tech .hero-media:not(.is-collage){box-shadow:0 0 0 1px color-mix(in srgb,var(--p) 50%,var(--line)),0 40px 90px -40px color-mix(in srgb,var(--p) 70%,transparent)}
body.tpl-tech .hero-media.is-collage{background:var(--card);box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-tech .btn-p,body.tpl-tech .btn-hero{box-shadow:inset 0 1px 0 rgba(255,255,255,.25),0 10px 32px -8px color-mix(in srgb,var(--p) 75%,transparent)}
body.tpl-tech .brand-logo{box-shadow:0 0 0 1px var(--line),0 0 24px -6px color-mix(in srgb,var(--p) 70%,transparent)}
body.tpl-tech .eyebrow{font:500 12px/1 var(--mono);letter-spacing:.06em;color:var(--p);margin-bottom:14px}
body.tpl-tech .eyebrow::before{content:counter(sec,decimal-leading-zero) " / ";color:var(--muted)}
body.tpl-tech .card{background:linear-gradient(180deg,color-mix(in srgb,var(--text) 3%,var(--card)),var(--card));box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-tech .pcard:hover{box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--p) 60%,var(--line)),0 24px 60px -24px color-mix(in srgb,var(--p) 55%,transparent)}
body.tpl-tech .price b,body.tpl-tech .price s,body.tpl-tech .citem .pr{font-family:var(--mono)}
body.tpl-tech .pc-badge,body.tpl-tech .camp .pill{font:600 11px/1.3 var(--mono);letter-spacing:.03em;box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--a) 40%,transparent)}
body.tpl-tech .camp .pill{background:color-mix(in srgb,var(--a) 16%,var(--bg));color:var(--a);border-radius:6px}
body.tpl-tech .camp .cimg{background:radial-gradient(circle at 30% 20%,color-mix(in srgb,var(--p) 55%,transparent),transparent 60%),radial-gradient(circle at 80% 90%,color-mix(in srgb,var(--a) 35%,transparent),transparent 55%),var(--bg)}
body.tpl-tech .citem{background:color-mix(in srgb,var(--text) 3%,var(--bg));box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-tech .citem .pr b{color:var(--text)}
body.tpl-tech .info h3 i,body.tpl-tech .social a{background:color-mix(in srgb,var(--p) 12%,transparent);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--p) 35%,transparent);border-radius:10px}
body.tpl-tech .social a:hover{background:var(--p);color:var(--on-p)}
body.tpl-tech .map iframe{filter:invert(.92) hue-rotate(180deg) saturate(.55) brightness(.95)}
body.tpl-tech .b-dots button.on{background:var(--p);box-shadow:0 0 12px var(--p)}
body.tpl-tech .ftr-bottom{font:12px/1.5 var(--mono)}

/* Electronics: retail store, white bars, clear spec cards */
body.tpl-electro{--bg:#eef2f7;--card:#fff;--text:#0f172a;--muted:#64748b;--line:#e2e8f0;--radius:14px;--shadow:0 0 0 1px var(--line);--body:"Inter",system-ui,sans-serif;--btn-r:10px;--hdr-bg:#fff;--hero-soft:var(--card);--img-bg:#fff;--img-fit:contain;--img-pad:14px;--price:var(--text);--badge:var(--a);--on-badge:var(--on-a);--badge-r:6px;--nav-w:600}
body.tpl-electro .hero-boxed .hero-in{padding-top:18px}
body.tpl-electro .hero-box{box-shadow:none}
body.tpl-electro .hero-box .hero-bg::after{background:linear-gradient(90deg,color-mix(in srgb,var(--p) 80%,#000),color-mix(in srgb,var(--p) 25%,transparent) 70%)}
body.tpl-electro section.blk{padding-top:40px}
body.tpl-electro .eyebrow{display:none}
body.tpl-electro .sec-head{background:var(--card);border-radius:14px;padding:14px 18px;box-shadow:0 0 0 1px var(--line);margin-bottom:14px}
body.tpl-electro .sec-head h2{font-size:20px;letter-spacing:-.02em}
body.tpl-electro .sec-head .sub{font-size:13.5px;margin-top:2px}
body.tpl-electro .pc-img{border-bottom:1px solid var(--line)}
body.tpl-electro .price b{font-size:19px}

/* Mobile shop: dark glowing hero, phone-framed photo */
body.tpl-mobile{--bg:#f4f5fb;--card:#fff;--text:#0b1020;--muted:#5e6577;--line:#e3e5ee;--radius:24px;--shadow:0 1px 2px rgba(11,16,32,.04),0 16px 36px -22px rgba(11,16,32,.3);--body:"Manrope",system-ui,sans-serif;--nav-w:600;--price:var(--text);--img-fit:contain;--img-pad:16px;--img-bg:linear-gradient(160deg,color-mix(in srgb,var(--p) 8%,#fff),color-mix(in srgb,var(--a) 10%,#f1f2f8));--badge:linear-gradient(90deg,var(--p),var(--a))}
body.tpl-mobile{--hero-soft:radial-gradient(ellipse at 80% 20%,color-mix(in srgb,var(--a) 55%,transparent),transparent 55%),radial-gradient(ellipse at 10% 90%,color-mix(in srgb,var(--p) 70%,transparent),transparent 60%),#0b0d17;--hero-ink:#fff;--hero-bg:var(--hero-soft);--ftr-bg:#0b0d17}
body.tpl-mobile .hero{--hb:#fff;--hb-on:#0b1020}
body.tpl-mobile .hero h1{letter-spacing:-.045em}
body.tpl-mobile .hero-facts i{color:var(--a)}
body.tpl-mobile .hero-split .hero-media.is-photo{justify-self:center;width:min(260px,100%);aspect-ratio:9/18;border-radius:40px;border:9px solid #05060b;box-shadow:0 0 0 1px rgba(255,255,255,.18),0 40px 80px -30px rgba(0,0,0,.8),0 0 70px -20px var(--a)}
body.tpl-mobile .hero-split .hero-media.is-photo::before{content:"";position:absolute;top:8px;left:50%;width:34%;height:16px;transform:translateX(-50%);border-radius:10px;background:#05060b;z-index:1}
body.tpl-mobile .hero-media.is-collage{background:rgba(255,255,255,.08)}
body.tpl-mobile .eyebrow{background:linear-gradient(90deg,var(--p),var(--a));-webkit-background-clip:text;background-clip:text;color:transparent;letter-spacing:.1em}
body.tpl-mobile .cards-classic .pc-img,body.tpl-mobile .cards-compact .pc-img{margin:8px 8px 0;border-radius:18px}
body.tpl-mobile .pc-badge{color:#fff}
body.tpl-mobile .info h3 i,body.tpl-mobile .social a{border-radius:14px}

/* Pharmacy: clean, calm, trustworthy */
body.tpl-pharmacy{--bg:#f3f8fb;--card:#fff;--text:#0f2a3d;--muted:#5b7083;--line:#dbe6ee;--radius:18px;--shadow:0 1px 2px rgba(15,42,61,.05),0 10px 28px -16px rgba(15,42,61,.18);--body:"Nunito Sans",system-ui,sans-serif;--btn-r:12px;--hdr-bg:#fff;--nav-w:700;--hero-soft:linear-gradient(120deg,#fff 45%,color-mix(in srgb,var(--p) 12%,#fff));--img-bg:color-mix(in srgb,var(--p) 5%,#fff);--img-fit:contain;--img-pad:14px;--badge:var(--a);--on-badge:var(--on-a);--badge-r:8px;--name-w:700;--btn-w:700}
body.tpl-pharmacy .hero::after{content:"";position:absolute;right:-60px;top:-60px;width:320px;height:320px;opacity:.09;background:linear-gradient(var(--p),var(--p)) center/32% 100% no-repeat,linear-gradient(var(--p),var(--p)) center/100% 32% no-repeat;border-radius:30px;pointer-events:none}
body.tpl-pharmacy .hero-split .hero-media{box-shadow:0 0 0 8px #fff,0 24px 50px -24px rgba(15,42,61,.4)}
body.tpl-pharmacy .eyebrow{display:inline-flex;align-items:center;gap:6px;text-transform:none;letter-spacing:0;font-size:13px}
body.tpl-pharmacy .eyebrow::before{content:"+";display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:6px;background:var(--p);color:var(--on-p);font-weight:800;font-size:14px;line-height:1}
body.tpl-pharmacy .pc-img{border-bottom:1px solid var(--line)}
body.tpl-pharmacy .info h3 i,body.tpl-pharmacy .social a{border-radius:12px}

/* Hardware: industrial, hazard stripe, condensed type */
body.tpl-hardware{--bg:#f1f0ed;--card:#fff;--text:#1a1a1a;--muted:#62605b;--line:#dcd9d2;--radius:4px;--shadow:0 0 0 1px var(--line);--body:"Barlow",system-ui,sans-serif;--head:"Barlow Condensed","Barlow",sans-serif;--btn-r:4px;--h-tt:uppercase;--h-ls:0;--btn-tt:uppercase;--btn-ls:.04em;--nav-f:var(--head);--nav-tt:uppercase;--nav-w:700;--nav-fs:16px;--nav-ls:.03em}
body.tpl-hardware{--hdr-bg:#1c1c1c;--hdr-text:#fff;--hdr-line:#000;--hero-soft:#1c1c1c;--hero-ink:#fff;--hero-bg:#1c1c1c;--img-bg:#fff;--img-fit:contain;--img-pad:12px;--price:var(--text);--badge:var(--a);--on-badge:var(--on-a);--badge-r:2px;--ftr-bg:#141414}
body.tpl-hardware .hero{border-bottom:12px solid transparent;border-image:repeating-linear-gradient(-45deg,var(--a) 0 18px,#1c1c1c 18px 36px) 12;--hb:var(--a);--hb-on:var(--on-a)}
body.tpl-hardware .hero-box{border-radius:6px}
body.tpl-hardware .hero h1{font-size:clamp(46px,7.4vw,98px);line-height:.92}
body.tpl-hardware .hero-facts i,body.tpl-hardware .hero-kicker i{color:var(--a)}
body.tpl-hardware .hdr-top{background:var(--a);color:var(--on-a)}
body.tpl-hardware .brand-mark{background:var(--a);color:var(--on-a)}
body.tpl-hardware .brand-logo{box-shadow:0 0 0 3px var(--a)}
body.tpl-hardware .sec-head{border-left:8px solid var(--a);padding-left:16px}
body.tpl-hardware .eyebrow{color:var(--muted);font-family:var(--head);font-size:13px;letter-spacing:.1em}
body.tpl-hardware .sec-head h2{font-size:clamp(30px,4vw,46px);line-height:.95}
body.tpl-hardware .pcard:hover{transform:none;box-shadow:0 0 0 2px var(--text)}
body.tpl-hardware .pc-img{border-bottom:1px solid var(--line)}
body.tpl-hardware .price b{font-family:var(--head);font-size:24px}
body.tpl-hardware .pc-badge,body.tpl-hardware .camp .pill{font-family:var(--head);font-weight:800;font-size:14px;text-transform:uppercase}
body.tpl-hardware .camp .pill{border-radius:2px;background:var(--a);color:var(--on-a)}
body.tpl-hardware .info h3 i,body.tpl-hardware .social a{border-radius:4px;background:var(--a);color:var(--on-a)}
body.tpl-hardware .clist i{color:var(--text)}

/* Auto parts: dark steel, slanted panels, technical type */
body.tpl-auto{--bg:#0f1115;--card:#171a21;--text:#e8eaee;--muted:#9097a3;--line:#262a33;--radius:6px;--shadow:0 0 0 1px var(--line);--body:"Inter",system-ui,sans-serif;--head:"Rajdhani","Inter",sans-serif;--btn-r:4px;--h-w:700;--h-tt:uppercase;--h-st:italic;--h-ls:0;--btn-tt:uppercase;--btn-ls:.06em;--nav-f:var(--head);--nav-tt:uppercase;--nav-w:700;--nav-fs:16px;--nav-ls:.05em}
body.tpl-auto{--hdr-bg:color-mix(in srgb,var(--bg) 88%,transparent);--hero-soft:#0a0b0e;--hero-bg:#0a0b0e;--img-bg:radial-gradient(circle at 50% 40%,#232731,#13151a);--img-ink:#3a3f4a;--price:var(--a);--badge:var(--a);--on-badge:var(--on-a);--badge-r:3px;--ftr-bg:#08090c;--ftr-line:var(--line)}
body.tpl-auto .hero{--hb:var(--a);--hb-on:var(--on-a)}
body.tpl-auto .hero-cover::before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(100deg,rgba(10,11,14,.94) 46%,transparent 46.2%);pointer-events:none}
body.tpl-auto .hero-cover::after{content:"";position:absolute;top:0;bottom:0;left:46%;width:6px;z-index:1;background:var(--a);transform:skewX(-10deg)}
body.tpl-auto .hero-cover .hero-bg::after{display:none}
body.tpl-auto .hero-cover .hero-in{z-index:2}
body.tpl-auto .hero-cover .hero-copy{max-width:520px}
body.tpl-auto .hero h1{font-size:clamp(44px,6.6vw,86px);line-height:.92}
body.tpl-auto .btn{transform:skewX(-10deg)}
body.tpl-auto .btn:hover{transform:skewX(-10deg) translateY(-1px)}
body.tpl-auto .hero-facts i,body.tpl-auto .hero-kicker i{color:var(--a)}
body.tpl-auto .brand-mark{background:var(--a);color:var(--on-a)}
body.tpl-auto .eyebrow{color:var(--a);font-family:var(--head);font-size:14px;letter-spacing:.12em}
body.tpl-auto .eyebrow::before{content:"// "}
body.tpl-auto .pcard{border-top:3px solid transparent}
body.tpl-auto .pcard:hover{border-top-color:var(--a);box-shadow:0 0 0 1px var(--line),0 20px 40px -20px rgba(0,0,0,.8)}
body.tpl-auto .price b{font-family:var(--head);font-size:22px}
body.tpl-auto .cards-overlay .price b{color:var(--a)}
body.tpl-auto .pc-badge,body.tpl-auto .camp .pill{font-family:var(--head);font-weight:700;font-size:13px;text-transform:uppercase}
body.tpl-auto .camp .pill{border-radius:3px;background:var(--a);color:var(--on-a)}
body.tpl-auto .citem{background:var(--bg)}
body.tpl-auto .info h3 i,body.tpl-auto .social a{border-radius:4px;background:color-mix(in srgb,var(--a) 15%,transparent);color:var(--a)}
body.tpl-auto .clist i,body.tpl-auto .citem .pr b,body.tpl-auto .ftr-contact i{color:var(--a)}
body.tpl-auto .map iframe{filter:invert(.9) hue-rotate(180deg) saturate(.4)}
body.tpl-auto .b-dots button.on{background:var(--a)}

/* Market: bright shop front, colour header, big prices */
body.tpl-market{--bg:#f3f4f6;--card:#fff;--text:#111827;--muted:#6b7280;--line:#e5e7eb;--radius:16px;--shadow:0 1px 2px rgba(17,24,39,.05),0 0 0 1px rgba(17,24,39,.04);--body:"Poppins",system-ui,sans-serif;--btn-r:12px;--hdr-bg:#fff;--nav-w:600;--hero-soft:var(--p);--hero-ink:var(--on-p);--hero-bg:var(--p);--hero-on:var(--on-p);--img-bg:#fff;--img-fit:contain;--img-pad:14px;--price:var(--text);--badge:var(--a);--on-badge:var(--on-a);--badge-r:8px;--name-w:500}
body.tpl-market .hero{--hb:var(--a);--hb-on:var(--on-a)}
body.tpl-market .hero:not(.has-photo)::before{content:"";position:absolute;inset:0;background:repeating-linear-gradient(-45deg,color-mix(in srgb,var(--on-p) 6%,transparent) 0 14px,transparent 14px 28px)}
body.tpl-market .hero-facts i{color:inherit}
body.tpl-market .hero-kicker{background:var(--a);color:var(--on-a)}
body.tpl-market .hero-kicker i{color:inherit}
body.tpl-market .hero-split .hero-media{transform:rotate(1.5deg);box-shadow:0 0 0 6px color-mix(in srgb,var(--on-p) 15%,transparent),0 24px 50px -20px rgba(0,0,0,.5)}
body.tpl-market section.blk{padding:44px 0 4px}
body.tpl-market .sec-head{margin-bottom:18px;align-items:center}
body.tpl-market .eyebrow{display:inline-block;background:var(--a);color:var(--on-a);padding:4px 10px;border-radius:8px;letter-spacing:.04em;font-size:11px}
body.tpl-market .sec-head h2{font-size:clamp(22px,2.6vw,30px);letter-spacing:-.02em}
body.tpl-market .pc-img{border-bottom:1px solid var(--line)}
body.tpl-market .price b{font-size:20px;letter-spacing:-.02em}
body.tpl-market .pcard:hover{box-shadow:0 0 0 2px var(--p),0 14px 30px -16px rgba(17,24,39,.35)}
body.tpl-market .camp .pill{background:var(--a);color:var(--on-a);border-radius:8px}
body.tpl-market .citem .pr b{color:var(--text);font-weight:800}

/* Fresh: soft, rounded, colourful */
body.tpl-fresh{--bg:color-mix(in srgb,var(--a) 7%,#fffaf3);--card:#fff;--text:#1f2937;--muted:#6b7280;--line:color-mix(in srgb,var(--p) 12%,#efe7dc);--radius:26px;--shadow:0 2px 0 color-mix(in srgb,var(--p) 8%,transparent),0 16px 36px -20px color-mix(in srgb,var(--p) 45%,transparent);--body:"Nunito",system-ui,sans-serif;--h-w:900;--h-ls:-.025em;--btn-w:800;--nav-w:700}
body.tpl-fresh{--hero-soft:linear-gradient(135deg,var(--p),color-mix(in srgb,var(--p) 55%,var(--a)));--hero-ink:#fff;--hero-bg:var(--hero-soft);--img-bg:color-mix(in srgb,var(--a) 10%,#fff6ea);--img-ink:color-mix(in srgb,var(--a) 55%,#d6c6b0);--badge:var(--a);--on-badge:var(--on-a);--name-w:800;--ftr-bg:color-mix(in srgb,var(--p) 30%,#1b1410)}
body.tpl-fresh .hero{--hb:#fff;--hb-on:#1f2937}
body.tpl-fresh .hero-split,body.tpl-fresh .hero-centered,body.tpl-fresh .hero-cover,body.tpl-fresh .hero-banner{margin:12px;border-radius:36px}
body.tpl-fresh .hero:not(.hero-boxed)::before{content:"";position:absolute;width:460px;height:460px;right:-120px;top:-200px;border-radius:50%;background:color-mix(in srgb,var(--a) 70%,transparent);opacity:.45}
body.tpl-fresh .hero-facts i{color:inherit}
body.tpl-fresh .hero-kicker{background:rgba(255,255,255,.2)}
body.tpl-fresh .hero-kicker i{color:inherit}
body.tpl-fresh .hero-media.is-collage{background:rgba(255,255,255,.18)}
body.tpl-fresh .hdr-nav a:not(.btn):hover{background:color-mix(in srgb,var(--p) 12%,transparent);color:var(--p)}
body.tpl-fresh section.blk{padding:60px 0 8px}
body.tpl-fresh .eyebrow{display:inline-block;background:color-mix(in srgb,var(--a) 22%,transparent);color:color-mix(in srgb,var(--a) 40%,#000);padding:5px 13px;border-radius:999px;letter-spacing:.02em;font-weight:800;font-size:12.5px;text-transform:none;margin-bottom:12px}
body.tpl-fresh .cards-classic .pc-img,body.tpl-fresh .cards-compact .pc-img{margin:10px 10px 0;border-radius:18px}
body.tpl-fresh .cards-classic .pcard:hover{transform:translateY(-5px) rotate(-.6deg)}
body.tpl-fresh .pc-badge{transform:rotate(-6deg);font-weight:900}
body.tpl-fresh .price b{font-weight:900;font-size:18px}
body.tpl-fresh .camp .cimg{border-radius:20px;margin:10px}
body.tpl-fresh .citem{border-radius:16px}
body.tpl-fresh .info h3 i{border-radius:50%}
body.tpl-fresh .map{padding:10px}
body.tpl-fresh .map iframe{border-radius:18px}

/* Restaurant: warm paper, italic serif, menu-style list */
body.tpl-bistro{--bg:#f6efe3;--card:#fffaf1;--text:#2b1d14;--muted:#7a6656;--line:#e3d5c1;--radius:14px;--shadow:0 0 0 1px var(--line);--body:"Work Sans",system-ui,sans-serif;--head:"Lora",Georgia,serif;--h-w:600;--h-st:italic;--h-ls:-.01em;--nav-f:var(--head);--nav-fs:17px;--hdr-bg:color-mix(in srgb,var(--bg) 92%,transparent)}
body.tpl-bistro{--hero-soft:color-mix(in srgb,var(--a) 10%,var(--bg));--hero-bg:linear-gradient(180deg,color-mix(in srgb,var(--p) 75%,#1a120c),#1a120c);--img-bg:color-mix(in srgb,var(--a) 15%,var(--card));--price:var(--text);--badge:var(--a);--on-badge:var(--on-a);--name-f:var(--head);--name-fs:19px;--ftr-bg:#1f150e}
body.tpl-bistro .hero-cover{text-align:center}
body.tpl-bistro .hero-cover .hero-copy{margin:0 auto;display:flex;flex-direction:column;align-items:center}
body.tpl-bistro .hero-cover .hero-btns,body.tpl-bistro .hero-cover .hero-facts{justify-content:center}
body.tpl-bistro .hero-cover .hero-bg::after{background:radial-gradient(ellipse at center,rgba(26,18,12,.45),rgba(26,18,12,.85))}
body.tpl-bistro .hero h1{font-size:clamp(46px,7.4vw,96px);line-height:1}
body.tpl-bistro .hero-tag{font-family:var(--head);font-style:italic}
body.tpl-bistro section.blk{padding-top:80px}
body.tpl-bistro .sec-head{justify-content:center;text-align:center;margin-bottom:40px}
body.tpl-bistro .eyebrow{color:var(--a);letter-spacing:.24em;font-size:11.5px}
body.tpl-bistro .sec-head h2{font-size:clamp(34px,4.6vw,52px)}
body.tpl-bistro .sec-head h2::after{content:"";display:block;width:64px;height:8px;margin:14px auto 0;background:radial-gradient(circle,var(--a) 2px,transparent 2.5px) center/12px 8px repeat-x}
body.tpl-bistro .cards-list .pcard{background:transparent;box-shadow:none;border-radius:0;padding:14px 0;border-bottom:1px dashed var(--line)}
body.tpl-bistro .cards-list .pc-img{border-radius:50%;width:84px}
body.tpl-bistro .pc-name{font-style:italic}
body.tpl-bistro .price b{font-family:var(--head);font-size:18px}
body.tpl-bistro .info h3 i{border-radius:50%}
body.tpl-bistro .about{text-align:center;font-family:var(--head);font-size:clamp(18px,2vw,22px);line-height:1.7;padding:48px 56px}

/* Organic: earthy, soft serif, arched photo */
body.tpl-organic{--bg:#f3efe6;--card:#fbf9f4;--text:#2f3a2f;--muted:#6f7a68;--line:#e1dacb;--radius:28px;--shadow:0 0 0 1px var(--line);--body:"DM Sans",system-ui,sans-serif;--head:"Fraunces",Georgia,serif;--h-w:500;--h-ls:-.025em;--btn-w:500;--hero-soft:var(--bg);--img-bg:color-mix(in srgb,var(--p) 8%,#ebe5d7);--img-ink:color-mix(in srgb,var(--p) 35%,#c9bfaa);--badge:var(--p);--on-badge:var(--on-p);--name-f:var(--head);--name-w:500;--name-fs:18px;--ftr-bg:#26302a}
body.tpl-organic .hero h1{font-size:clamp(42px,6.2vw,78px);line-height:1}
body.tpl-organic .hero-split .hero-media{border-radius:999px 999px 28px 28px;aspect-ratio:4/5;box-shadow:0 30px 60px -30px rgba(47,58,47,.45)}
body.tpl-organic .eyebrow{text-transform:none;letter-spacing:0;font-family:var(--head);font-style:italic;font-weight:400;font-size:18px;margin-bottom:6px}
body.tpl-organic .cards-classic .pc-img{margin:10px 10px 0;border-radius:20px}
body.tpl-organic .camp .cimg{border-radius:22px;margin:10px}
body.tpl-organic .citem{background:var(--bg);border-radius:16px}
body.tpl-organic .about{font-family:var(--head);font-size:clamp(18px,2vw,22px);line-height:1.6;padding:44px 48px}
body.tpl-organic .info h3 i{border-radius:50%}
body.tpl-organic .map{padding:10px}
body.tpl-organic .map iframe{border-radius:20px}

/* Luxe: dark luxury, thin highlight-colour frame, refined serif */
body.tpl-luxe{--bg:#0c0b0a;--card:#151311;--text:#f3ede2;--muted:#a39a8c;--line:#2b2722;--radius:0px;--shadow:0 0 0 1px var(--line);--body:"Jost",system-ui,sans-serif;--head:"Playfair Display",Georgia,serif;--btn-r:0;--h-w:400;--h-ls:0;--btn-w:400;--btn-tt:uppercase;--btn-ls:.22em;--nav-tt:uppercase;--nav-ls:.22em;--nav-fs:11.5px;--nav-w:400}
body.tpl-luxe{font-weight:300;--hdr-bg:color-mix(in srgb,var(--bg) 88%,transparent);--hero-soft:radial-gradient(ellipse at 50% 0%,color-mix(in srgb,var(--a) 16%,#0c0b0a),#0c0b0a 70%);--hero-bg:var(--hero-soft);--img-bg:#161412;--img-ink:#3a342d;--price:var(--a);--badge:var(--bg);--on-badge:var(--a);--badge-r:0;--name-f:var(--head);--name-w:400;--name-fs:19px;--ftr-bg:#080706;--ftr-line:var(--line)}
body.tpl-luxe .hero{text-align:center;--hb:transparent;--hb-on:var(--a)}
body.tpl-luxe .hero::before{content:"";position:absolute;inset:20px;border:1px solid color-mix(in srgb,var(--a) 55%,transparent);z-index:2;pointer-events:none}
body.tpl-luxe .hero-copy{display:flex;flex-direction:column;align-items:center;margin-inline:auto}
body.tpl-luxe .hero-split .hero-copy{align-items:flex-start;text-align:left;margin:0}
body.tpl-luxe .hero-btns,body.tpl-luxe .hero-facts{justify-content:center}
body.tpl-luxe .hero-split .hero-btns,body.tpl-luxe .hero-split .hero-facts{justify-content:flex-start}
body.tpl-luxe .hero h1{font-size:clamp(40px,6.4vw,84px);letter-spacing:.06em;text-transform:uppercase;line-height:1.04}
body.tpl-luxe .hero-tag{font-size:12px;letter-spacing:.36em;text-transform:uppercase;margin-inline:auto}
body.tpl-luxe .btn-hero,body.tpl-luxe .btn-p,body.tpl-luxe .pc-btn{background:transparent;color:var(--a);box-shadow:inset 0 0 0 1px var(--a)}
body.tpl-luxe .btn-hero:hover,body.tpl-luxe .btn-p:hover{background:var(--a);color:var(--on-a)}
body.tpl-luxe .btn-wa{background:transparent;color:#25d366;box-shadow:inset 0 0 0 1px #25d366}
body.tpl-luxe .hero-facts i,body.tpl-luxe .hero-kicker i{color:var(--a)}
body.tpl-luxe .brand-mark{background:transparent;color:var(--a);box-shadow:inset 0 0 0 1px var(--a);border-radius:50%}
body.tpl-luxe section.blk{padding:104px 0 0}
body.tpl-luxe .sec-head{justify-content:center;text-align:center;margin-bottom:56px}
body.tpl-luxe .eyebrow{color:var(--a);font-weight:400;letter-spacing:.4em;font-size:11px;margin-bottom:16px}
body.tpl-luxe .sec-head h2{font-style:italic;font-size:clamp(34px,4.6vw,54px)}
body.tpl-luxe .cards-minimal .pc-body,body.tpl-luxe .cards-classic .pc-body{align-items:center;text-align:center}
body.tpl-luxe .price b{font-weight:400;font-size:14px;letter-spacing:.14em}
body.tpl-luxe .pc-badge,body.tpl-luxe .pc-oos,body.tpl-luxe .camp .pill{font-weight:400;font-size:10px;letter-spacing:.2em;text-transform:uppercase;box-shadow:inset 0 0 0 1px var(--a)}
body.tpl-luxe .camp .pill{background:var(--bg);color:var(--a);border-radius:0}
body.tpl-luxe .camp h3{font-style:italic;font-size:30px}
body.tpl-luxe .camp .cimg{background:radial-gradient(circle at 50% 40%,color-mix(in srgb,var(--a) 30%,transparent),transparent 70%),#100e0c;color:var(--a)}
body.tpl-luxe .citem{border-radius:0;background:var(--bg);box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-luxe .citem .pr b,body.tpl-luxe .clist i,body.tpl-luxe .rich a,body.tpl-luxe .ftr-contact i{color:var(--a)}
body.tpl-luxe .about{text-align:center;font-family:var(--head);font-style:italic;font-size:clamp(19px,2.2vw,24px);line-height:1.7;padding:56px 64px;max-width:900px;margin:0 auto}
body.tpl-luxe .info h3 i,body.tpl-luxe .social a{border-radius:50%;background:transparent;color:var(--a);box-shadow:inset 0 0 0 1px var(--a)}
body.tpl-luxe .social a:hover{background:var(--a);color:var(--on-a)}
body.tpl-luxe .map iframe{filter:grayscale(1) invert(.9) sepia(.3)}
body.tpl-luxe .b-dots button.on{background:var(--a)}
body.tpl-luxe .ftr-bottom{letter-spacing:.2em;text-transform:uppercase;font-size:11px}

/* Elegant: ivory, refined serif, fine lines */
body.tpl-elegant{--bg:#f8f4ee;--card:#fffdf9;--text:#2a2420;--muted:#857a6f;--line:#e5dacb;--radius:2px;--shadow:0 0 0 1px var(--line);--body:"Jost",system-ui,sans-serif;--head:"Cormorant Garamond",Georgia,serif;--btn-r:0;--h-w:500;--h-ls:0;--btn-w:500;--btn-tt:uppercase;--btn-ls:.2em;--nav-tt:uppercase;--nav-ls:.2em;--nav-fs:11.5px;--nav-w:400}
body.tpl-elegant{font-weight:300;font-size:16px;--hero-soft:color-mix(in srgb,var(--a) 8%,var(--bg));--hero-bg:linear-gradient(180deg,color-mix(in srgb,var(--p) 80%,#000),color-mix(in srgb,var(--p) 45%,#000));--img-bg:color-mix(in srgb,var(--a) 8%,#efe7dc);--img-ink:color-mix(in srgb,var(--text) 25%,#efe7dc);--price:var(--text);--badge:var(--bg);--on-badge:var(--text);--badge-r:0;--name-f:var(--head);--name-w:500;--name-fs:22px;--ftr-bg:#2a2420}
body.tpl-elegant .hero h1{font-size:clamp(46px,7.4vw,92px);line-height:.98}
body.tpl-elegant .hero-tag{font-family:var(--head);font-style:italic;font-size:clamp(20px,2.4vw,26px)}
body.tpl-elegant .btn{font-size:11.5px}
body.tpl-elegant .brand-name{font-size:24px}
body.tpl-elegant section.blk{padding:96px 0 0}
body.tpl-elegant .sec-head{justify-content:center;text-align:center;margin-bottom:48px}
body.tpl-elegant .eyebrow{font-weight:400;letter-spacing:.32em;font-size:11px;color:var(--muted);margin-bottom:14px}
body.tpl-elegant .sec-head h2{font-size:clamp(34px,4.6vw,52px);line-height:1.05}
body.tpl-elegant .sec-head h2::after{content:"";display:block;width:56px;height:1px;background:var(--a);margin:20px auto 0}
body.tpl-elegant .sec-head .sub{font-family:var(--head);font-style:italic;font-size:20px;margin-top:14px}
body.tpl-elegant .cards-minimal .pc-body,body.tpl-elegant .cards-classic .pc-body{align-items:center;text-align:center}
body.tpl-elegant .price b{font-weight:400;font-size:15px;letter-spacing:.06em}
body.tpl-elegant .pc-badge,body.tpl-elegant .pc-oos{font-weight:500;font-size:10px;letter-spacing:.18em;text-transform:uppercase}
body.tpl-elegant .camp h3{font-size:30px}
body.tpl-elegant .camp .pill{border-radius:0;letter-spacing:.14em;text-transform:uppercase;font-size:10.5px}
body.tpl-elegant .citem{border-radius:0}
body.tpl-elegant .about{text-align:center;font-size:clamp(17px,1.8vw,19px);line-height:1.8;padding:56px 64px;max-width:880px;margin:0 auto}
body.tpl-elegant .info h3{font-size:26px}
body.tpl-elegant .info h3 i{border-radius:50%;background:transparent;box-shadow:0 0 0 1px var(--line)}
body.tpl-elegant .social a{background:transparent;box-shadow:0 0 0 1px var(--line);color:var(--text)}
body.tpl-elegant .map iframe{filter:sepia(.25) saturate(.8)}

/* Boutique: blush, half photo header, editorial serif */
body.tpl-boutique{--bg:#fbf6f3;--card:#fff;--text:#1c1917;--muted:#78716c;--line:#ece1d9;--radius:0px;--shadow:0 0 0 1px var(--line);--body:"DM Sans",system-ui,sans-serif;--head:"DM Serif Display",Georgia,serif;--btn-r:0;--h-w:400;--h-ls:-.015em;--btn-w:700;--btn-tt:uppercase;--btn-ls:.12em;--nav-tt:uppercase;--nav-ls:.14em;--nav-fs:11.5px;--nav-w:700}
body.tpl-boutique{--hero-soft:color-mix(in srgb,var(--p) 7%,var(--bg));--img-bg:color-mix(in srgb,var(--p) 8%,#f1e7e0);--img-ink:color-mix(in srgb,var(--p) 30%,#d8c8bc);--price:var(--text);--badge:var(--bg);--on-badge:var(--text);--badge-r:0;--name-w:700;--name-tt:uppercase;--name-ls:.08em;--name-fs:12.5px;--ftr-bg:#1c1917}
body.tpl-boutique .btn{font-size:11.5px}
body.tpl-boutique .btn-p,body.tpl-boutique .btn-hero,body.tpl-boutique .pc-btn,body.tpl-boutique .brand-mark{background:var(--text);color:var(--bg)}
body.tpl-boutique .hero-cover .btn-hero,body.tpl-boutique .hero-boxed .btn-hero,body.tpl-boutique .hero-banner .btn-hero{background:#fff;color:#1c1917}
body.tpl-boutique .cards-minimal .pc-btn{background:transparent;color:var(--text)}
body.tpl-boutique .cards-overlay .pc-btn{background:#fff;color:#1c1917}
body.tpl-boutique .hero h1{font-size:clamp(46px,6.6vw,92px);line-height:.95}
body.tpl-boutique .hero-split .hero-in{max-width:none;padding:0;grid-template-columns:1fr 1fr;gap:0;align-items:stretch;min-height:var(--hmin)}
body.tpl-boutique .hero-split .hero-copy{display:flex;flex-direction:column;justify-content:center;padding:var(--hp) 56px var(--hp) max(24px,calc((100vw - 1200px) / 2 + 24px))}
body.tpl-boutique .hero-split .hero-media{border-radius:0;aspect-ratio:auto;min-height:420px}
body.tpl-boutique .hero-split .hero-media.is-photo img{position:absolute;inset:0}
body.tpl-boutique section.blk{padding:88px 0 0}
body.tpl-boutique .eyebrow{color:var(--muted);letter-spacing:.2em;font-size:11px}
body.tpl-boutique .sec-head h2{font-size:clamp(34px,4.6vw,52px)}
body.tpl-boutique .price b{font-weight:400;font-size:15px}
body.tpl-boutique .pc-badge,body.tpl-boutique .pc-oos{text-transform:uppercase;letter-spacing:.12em;font-size:10px}
body.tpl-boutique .camp h3{font-size:32px}
body.tpl-boutique .camp .pill{border-radius:0;background:var(--text);color:var(--bg);text-transform:uppercase;letter-spacing:.12em;font-size:10.5px}
body.tpl-boutique .citem{border-radius:0}
body.tpl-boutique .citem .pr b{color:var(--text)}
body.tpl-boutique .about{font-family:var(--head);font-size:clamp(20px,2.3vw,26px);line-height:1.5;padding:48px 52px}
body.tpl-boutique .info h3 i,body.tpl-boutique .social a{border-radius:0;background:transparent;color:var(--text);box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-boutique .clist i{color:var(--muted)}

/* Bold: black, huge uppercase, hard edges */
body.tpl-bold{--bg:#0a0a0a;--card:#141414;--text:#fafafa;--muted:#a3a3a3;--line:#262626;--radius:0px;--shadow:0 0 0 1px var(--line);--body:"Archivo",system-ui,sans-serif;--btn-r:0;--h-w:900;--h-tt:uppercase;--h-ls:-.045em;--btn-w:800;--btn-tt:uppercase;--btn-ls:.06em;--nav-tt:uppercase;--nav-w:800;--nav-ls:.06em;--nav-fs:13px}
body.tpl-bold{--hdr-bg:color-mix(in srgb,var(--bg) 88%,transparent);--hero-soft:#000;--hero-bg:#000;--img-bg:#161616;--img-ink:#3a3a3a;--price:var(--a);--badge:var(--a);--on-badge:var(--on-a);--badge-r:0;--name-w:800;--name-tt:uppercase;--name-ls:.01em;--name-fs:14.5px;--ftr-bg:#000;--ftr-line:var(--line)}
body.tpl-bold .hero{--hb:var(--a);--hb-on:var(--on-a)}
body.tpl-bold .hero-cover .hero-bg::after{background:linear-gradient(0deg,rgba(0,0,0,.9),rgba(0,0,0,.25) 65%)}
body.tpl-bold .hero-cover{align-items:flex-end}
body.tpl-bold .hero h1{font-size:clamp(52px,11vw,144px);line-height:.86;letter-spacing:-.055em}
body.tpl-bold .hero-facts i,body.tpl-bold .hero-kicker i{color:var(--a)}
body.tpl-bold .btn-o{box-shadow:inset 0 0 0 2px currentColor}
body.tpl-bold .brand-mark{background:var(--a);color:var(--on-a);border-radius:0}
body.tpl-bold section.blk{padding:88px 0 0}
body.tpl-bold .sec-head{border-bottom:3px solid var(--text);padding-bottom:18px;margin-bottom:32px}
body.tpl-bold .eyebrow{color:var(--a);letter-spacing:.14em;font-weight:800}
body.tpl-bold .sec-head h2{font-size:clamp(38px,6vw,74px);line-height:.92}
body.tpl-bold .sec-head .sub{text-transform:uppercase;letter-spacing:.06em;font-size:12.5px;font-weight:600}
body.tpl-bold .price b{font-size:18px}
body.tpl-bold .cards-overlay .price b{color:var(--a)}
body.tpl-bold .pc-badge{font-weight:900;text-transform:uppercase;font-size:12px}
body.tpl-bold .pc-oos{border-radius:0;text-transform:uppercase;font-weight:700}
body.tpl-bold .camp h3{font-size:32px}
body.tpl-bold .camp .pill{border-radius:0;background:var(--a);color:var(--on-a);text-transform:uppercase;font-weight:900}
body.tpl-bold .citem{border-radius:0;background:var(--bg)}
body.tpl-bold .citem .pr b,body.tpl-bold .clist i,body.tpl-bold .ftr-contact i{color:var(--a)}
body.tpl-bold .about{font-size:clamp(18px,2vw,22px);line-height:1.55}
body.tpl-bold .info h3 i,body.tpl-bold .social a{border-radius:0;background:var(--a);color:var(--on-a)}
body.tpl-bold .map iframe{filter:grayscale(1) invert(.9) contrast(1.1)}
body.tpl-bold .b-dots button{border-radius:0}
body.tpl-bold .b-dots button.on{background:var(--a)}
body.tpl-bold .ftr-bottom{text-transform:uppercase;letter-spacing:.08em;font-weight:700;font-size:11.5px}

/* Editorial: magazine masthead, big serif, black rules */
body.tpl-editorial{--bg:#f7f5f0;--card:transparent;--text:#141414;--muted:#5f5b55;--line:#d8d3c8;--radius:0px;--shadow:none;--body:"Inter",system-ui,sans-serif;--head:"Instrument Serif",Georgia,serif;--btn-r:0;--h-w:400;--h-ls:-.025em;--btn-tt:uppercase;--btn-ls:.14em;--nav-tt:uppercase;--nav-ls:.14em;--nav-fs:11.5px;--nav-w:600}
body.tpl-editorial{--hdr-bg:var(--bg);--hdr-line:var(--text);--hero-soft:var(--bg);--img-bg:#ebe7de;--img-ink:#c8c1b3;--price:var(--text);--badge:var(--text);--on-badge:var(--bg);--badge-r:0;--name-f:var(--head);--name-w:400;--name-fs:23px;--ftr-bg:var(--bg);--ftr-text:var(--text);--ftr-muted:var(--muted);--ftr-line:var(--text)}
body.tpl-editorial .btn{font-size:11.5px}
body.tpl-editorial .btn-p,body.tpl-editorial .btn-hero,body.tpl-editorial .pc-btn,body.tpl-editorial .brand-mark{background:var(--text);color:var(--bg)}
body.tpl-editorial .hero-cover .btn-hero,body.tpl-editorial .hero-boxed .btn-hero,body.tpl-editorial .hero-banner .btn-hero{background:#fff;color:#141414}
body.tpl-editorial .cards-minimal .pc-btn{background:transparent;color:var(--text)}
body.tpl-editorial .cards-overlay .pc-btn{background:#fff;color:#141414}
body.tpl-editorial .hero-centered .hero-in::before{content:"";display:block;border-top:1px solid var(--text);border-bottom:3px double var(--text);height:5px;margin:-40px 0 44px}
body.tpl-editorial .hero h1{font-size:clamp(56px,10.5vw,150px);line-height:.88}
body.tpl-editorial .hero-tag{font-family:var(--head);font-style:italic;font-size:clamp(20px,2.4vw,28px)}
body.tpl-editorial .hero-kicker{background:transparent;box-shadow:inset 0 0 0 1px currentColor;border-radius:0;text-transform:uppercase;letter-spacing:.12em;font-size:11px}
body.tpl-editorial .hero-facts i{color:inherit}
body.tpl-editorial .brand-name{font-size:24px}
body.tpl-editorial section.blk{padding:72px 0 0}
body.tpl-editorial .sec-head{border-top:3px solid var(--text);padding-top:14px;margin-bottom:32px}
body.tpl-editorial .eyebrow{color:var(--text);letter-spacing:.2em;font-size:11px;font-weight:600}
body.tpl-editorial .eyebrow::after{content:" \2116 " counter(sec,decimal-leading-zero);color:var(--muted)}
body.tpl-editorial .sec-head h2{font-size:clamp(38px,5.4vw,64px);line-height:1}
body.tpl-editorial .sec-head .sub{font-family:var(--head);font-style:italic;font-size:20px}
body.tpl-editorial .cards-minimal .pc-body{border-top:1px solid var(--text);margin-top:12px;padding-top:12px}
body.tpl-editorial .price b{font-weight:600;font-size:13px;letter-spacing:.08em}
body.tpl-editorial .pc-badge,body.tpl-editorial .pc-oos,body.tpl-editorial .camp .pill{text-transform:uppercase;letter-spacing:.12em;font-size:10px;font-weight:600}
body.tpl-editorial .camp .pill{border-radius:0;background:var(--text);color:var(--bg)}
body.tpl-editorial .camp,body.tpl-editorial .info,body.tpl-editorial .map{border-top:1px solid var(--text)}
body.tpl-editorial .camp .cbd{padding:24px 0 24px 28px}
body.tpl-editorial .camp h3{font-size:34px}
body.tpl-editorial .citem{border-radius:0;background:transparent;box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-editorial .citem .pr b{color:var(--text)}
body.tpl-editorial .about{padding:0;font-family:var(--head);font-size:clamp(22px,2.6vw,30px);line-height:1.4;max-width:900px}
body.tpl-editorial .about.rich>p:first-child::first-letter{float:left;font-size:3.2em;line-height:.8;padding:6px 10px 0 0}
body.tpl-editorial .info{padding:24px 0}
body.tpl-editorial .info h3{font-size:28px}
body.tpl-editorial .info h3 i,body.tpl-editorial .social a{border-radius:0;background:transparent;color:var(--text);box-shadow:inset 0 0 0 1px var(--text)}
body.tpl-editorial .clist i,body.tpl-editorial .rich a{color:var(--text)}
body.tpl-editorial .map .mbar{padding:16px 0}
body.tpl-editorial .map iframe{filter:grayscale(1)}
body.tpl-editorial .site-ftr{border-top:3px double var(--text)}

/* Catalogue: compact header, dense grid */
body.tpl-catalog{--bg:#f4f5f7;--card:#fff;--text:#111827;--muted:#6b7280;--line:#e5e7eb;--radius:12px;--shadow:0 0 0 1px var(--line);--body:"Inter",system-ui,sans-serif;--btn-r:8px;--hdr-bg:#fff;--nav-w:600;--img-bg:#fff;--img-fit:contain;--img-pad:10px;--badge-r:6px;--h-w:700;--h-ls:-.025em}
body.tpl-catalog section.blk{padding:36px 0 0}
body.tpl-catalog .eyebrow{display:none}
body.tpl-catalog .sec-head{margin-bottom:16px}
body.tpl-catalog .sec-head h2{font-size:21px;letter-spacing:-.02em}
body.tpl-catalog .sec-head .sub{font-size:13.5px;margin-top:2px}
body.tpl-catalog .pc-img{border-bottom:1px solid var(--line)}
body.tpl-catalog .camp .cbd{padding:20px 22px}
body.tpl-catalog .camp h3{font-size:20px}
body.tpl-catalog .about{padding:24px 26px;font-size:15px}
body.tpl-catalog .info{padding:22px 24px}
body.tpl-catalog .site-ftr{margin-top:56px}

/* Chic: white page, bold serif, italic logo name, sharp dark buttons */
body.tpl-chic{--bg:#ffffff;--card:#fff;--text:#111111;--muted:#6b6b6b;--line:#ececec;--radius:2px;--btn-r:2px;--shadow:0 0 0 1px var(--line);--body:"Mulish",system-ui,sans-serif;--head:"Old Standard TT",Georgia,serif;--h-w:700;--h-ls:0;--btn-w:600;--nav-fs:13.5px;--nav-w:500}
body.tpl-chic{--hdr-bg:#fff;--hdr-line:transparent;--hero-soft:#fff;--img-bg:#f4f4f4;--img-ink:#cfcfcf;--price:var(--text);--badge:var(--text);--on-badge:#fff;--badge-r:0;--name-w:600;--ftr-bg:#111}
body.tpl-chic .brand-name{font-style:italic;font-size:24px}
body.tpl-chic .hero{--hb:#111;--hb-on:#fff}
body.tpl-chic .eyebrow{color:var(--muted);letter-spacing:.2em}
body.tpl-chic .sec-head h2{font-size:clamp(30px,4vw,44px)}
/* Agency: clean white, friendly sans, leaf shaped buttons */
body.tpl-agency{--bg:#ffffff;--card:#fff;--text:#1f1f2e;--muted:#6b6b7b;--line:#ececf2;--radius:16px;--body:"Rubik",system-ui,sans-serif;--h-w:500;--h-ls:-.01em;--btn-w:500;--nav-w:400;--nav-fs:15px}
body.tpl-agency{--hdr-bg:#fff;--hdr-line:transparent;--hero-soft:#fff;--img-bg:#f4f3f8;--ftr-bg:color-mix(in srgb,var(--p) 30%,#14121c)}
body.tpl-agency .btn-p,body.tpl-agency .pc-btn{border-radius:16px 0 16px 0}
body.tpl-agency .eyebrow{letter-spacing:.08em}
/* Kids: warm cream page, rounded friendly type, colourful highlights */
body.tpl-kids{--bg:#fffdf8;--card:#fff;--text:#1d1b33;--muted:#6b6a80;--line:#efeadf;--radius:22px;--body:"Lexend",system-ui,sans-serif;--h-w:700;--h-ls:-.03em;--btn-w:600;--nav-w:500}
body.tpl-kids{--hero-soft:var(--bg);--img-bg:color-mix(in srgb,var(--a) 10%,#fff7ea);--badge:var(--a);--on-badge:var(--on-a);--ftr-bg:#1d1b33}
body.tpl-kids .hero{--hb:var(--p);--hb-on:var(--on-p)}
body.tpl-kids .btn-hero{border-radius:12px}
body.tpl-kids .eyebrow{color:var(--a)}
/* Interior: white and soft grey, tall condensed capitals, square edges */
body.tpl-interior{--bg:#ffffff;--card:#fff;--text:#1b1b1b;--muted:#6f6f6f;--line:#ebebeb;--radius:0px;--btn-r:0;--shadow:0 0 0 1px var(--line);--body:"Poppins",system-ui,sans-serif;--head:"Saira Condensed","Arial Narrow",sans-serif;--h-w:600;--h-ls:.01em;--h-tt:uppercase;--btn-w:600;--btn-tt:uppercase;--btn-ls:.1em;--nav-f:var(--head);--nav-fs:15px;--nav-w:600;--nav-tt:uppercase;--nav-ls:.08em}
body.tpl-interior{--hdr-bg:#fff;--hero-soft:#f3f3f3;--img-bg:#f4f4f4;--price:var(--text);--badge:var(--text);--on-badge:#fff;--badge-r:0;--name-tt:uppercase;--name-ls:.06em;--name-fs:13px;--ftr-bg:#1b1b1b}
body.tpl-interior .btn{font-size:12.5px}
body.tpl-interior .sec-head h2{font-size:clamp(32px,4.4vw,50px)}
/* Handmade: white page, bold spaced capitals in the two brand colours */
body.tpl-handmade{--bg:#ffffff;--card:#fff;--text:#1f2340;--muted:#6a6d85;--line:#ececf3;--radius:0px;--btn-r:0;--shadow:0 0 0 1px var(--line);--body:"Poppins",system-ui,sans-serif;--h-w:800;--h-ls:.02em;--btn-w:600;--btn-tt:uppercase;--btn-ls:.12em}
body.tpl-handmade{--hdr-bg:#fff;--hdr-line:transparent;--hero-soft:#fff;--img-bg:#f6f5f2;--price:var(--p);--badge:var(--a);--on-badge:var(--on-a);--badge-r:0;--ftr-bg:color-mix(in srgb,var(--p) 40%,#0d0f22)}
body.tpl-handmade .btn{font-size:12.5px}
body.tpl-handmade .eyebrow{color:var(--a)}
body.tpl-handmade .sec-head h2{text-transform:uppercase;letter-spacing:.04em;color:var(--p)}
/* Cellar: near-black page, thin spaced capitals and italic serif, highlight colour accents */
body.tpl-cellar{--bg:#0e0e10;--card:#17171a;--text:#efe9e1;--muted:#a19a91;--line:#26262a;--radius:4px;--btn-r:0;--shadow:0 0 0 1px var(--line);--body:"Josefin Sans",system-ui,sans-serif;--head:"Cormorant Garamond",Georgia,serif;--h-w:500;--h-ls:.01em;--btn-w:600;--btn-tt:uppercase;--btn-ls:.14em;--nav-tt:uppercase;--nav-ls:.16em;--nav-fs:12px;--nav-w:600}
body.tpl-cellar{--hdr-bg:color-mix(in srgb,var(--bg) 88%,transparent);--hero-soft:#0e0e10;--hero-ink:var(--text);--hero-bg:#0e0e10;--img-bg:#1b1b1f;--img-ink:#3a3a40;--price:var(--a);--badge:var(--a);--on-badge:var(--on-a);--badge-r:0;--name-f:var(--head);--name-w:500;--name-fs:19px;--ftr-bg:#08080a;--ftr-line:var(--line)}
body.tpl-cellar .hero{--hb:var(--a);--hb-on:var(--on-a)}
body.tpl-cellar .hero-big{font-family:"Josefin Sans",sans-serif;font-weight:100}
body.tpl-cellar .eyebrow{color:var(--a);letter-spacing:.22em}
body.tpl-cellar .sec-head h2{font-size:clamp(32px,4.4vw,52px);font-style:italic}
body.tpl-cellar .map iframe{filter:grayscale(1) invert(.9) contrast(1.1)}
/* Gallery: white page, wide spaced capitals, square highlight buttons */
body.tpl-gallery{--bg:#ffffff;--card:#fff;--text:#161616;--muted:#6e6e6e;--line:#e9e9e9;--radius:0px;--btn-r:0;--shadow:0 0 0 1px var(--line);--body:"Montserrat",system-ui,sans-serif;--h-w:700;--h-ls:.08em;--h-tt:uppercase;--btn-w:700;--btn-tt:uppercase;--btn-ls:.16em;--nav-tt:uppercase;--nav-ls:.16em;--nav-fs:12px;--nav-w:700}
body.tpl-gallery{--hero-bg:linear-gradient(160deg,#2a2a2a,#0d0d0d);--img-bg:#f1f1f1;--price:var(--text);--badge:var(--a);--on-badge:var(--on-a);--badge-r:0;--name-tt:uppercase;--name-ls:.1em;--name-fs:12.5px;--ftr-bg:#111}
body.tpl-gallery .hero{--hb:var(--a);--hb-on:var(--on-a)}
body.tpl-gallery .hero-pre{font-family:"Lora",Georgia,serif}
body.tpl-gallery .btn{font-size:12px}
body.tpl-gallery .eyebrow{color:var(--a);letter-spacing:.24em}
body.tpl-gallery .sec-head h2{font-size:clamp(26px,3.4vw,40px);letter-spacing:.12em}

/* ── Phones and small tablets ───────────────────────── */
@media (max-width:860px){
  body{font-size:15px}
  .wrap{padding:0 16px}
  /* Header: logo + menu button, the menu opens as a panel */
  .hdr-in,.hdr-store .hdr-in{min-height:62px;gap:10px}
  .brand-logo,.brand-mark{width:38px;height:38px;border-radius:10px}
  .brand-name{font-size:17px}
  .hdr-nav{position:absolute;top:100%;left:0;right:0;width:auto;display:none;flex-direction:column;align-items:stretch;gap:2px;margin:0;padding:10px 12px 14px;background:var(--bg);color:var(--text);border:0;border-bottom:1px solid var(--line);border-radius:0;box-shadow:0 24px 40px -24px rgba(0,0,0,.35)}
  .hdr-nav a:not(.btn),.hdr-minimal .hdr-nav a:not(.btn){padding:13px 12px;font-size:16px;color:var(--text);border-radius:10px}
  .hdr-nav .nav-cta{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}
  .hdr-nav .nav-cta .btn{padding:0 10px}
  /* Pill menu opens as the normal phone panel */
  .hdr-pill .hdr-nav{margin:0;padding:10px 12px 14px;border-radius:0;background:var(--bg);box-shadow:0 24px 40px -24px rgba(0,0,0,.35)}
  .hdr-pill .hdr-nav a:not(.btn){border-radius:10px;padding:13px 12px}
  .hdr-pill .hdr-nav a:not(.btn):hover{box-shadow:none}
  /* Menu tabs stay on screen as a swipeable row */
  .hdr-tabs .hdr-nav{position:static;display:flex;flex-direction:row;align-items:center;gap:2px;padding:2px 0 4px;margin:0 -16px;padding-inline:8px;width:calc(100% + 32px);flex-basis:calc(100% + 32px);background:transparent;color:inherit;border-bottom:0;box-shadow:none}
  .hdr-tabs .hdr-nav a:not(.btn){padding:10px 12px;font-size:14px;color:color-mix(in srgb,var(--hdr-text) 80%,transparent)}
  .hdr-colour .hdr-act .btn-p,.hdr-colour .hdr-act .btn-o{background:var(--on-p);color:var(--p)}
  .nav-t:checked~.hdr-nav{display:flex}
  .nav-btn{display:inline-flex}
  .hdr-act{margin-left:auto}
  .hdr-act .btn{width:44px;height:44px;min-height:44px;padding:0;border-radius:12px}
  .hdr-act .btn span,.hide-m{display:none!important}
  .hdr-top .wrap{min-height:34px;font-size:12.5px}
  .hdr-centered .hdr-in{grid-template-columns:44px 1fr auto;grid-template-areas:"side brand act";padding-top:0}
  .hdr-centered .brand-name{font-size:19px}
  .hdr-centered .hdr-side{display:none}
  /* Centred header on phones: only the account button stays, on the left of the logo */
  .hdr-centered .hdr-act{grid-area:side;justify-self:start}
  .hdr-centered .hdr-act .btn:not(.acct-btn){display:none}
  .acct{align-items:flex-end;padding:0}
  .acct-box{width:100%;max-height:92dvh;border-radius:22px 22px 0 0;padding:20px 16px calc(20px + env(safe-area-inset-bottom))}
  .hdr-centered .hdr-nav,.hdr-store .hdr-nav{grid-area:auto;justify-content:flex-start;margin:0;padding:10px 12px 14px;border-top:0}
  .hdr-centered .nav-btn{grid-area:act;justify-self:end}
  .hdr-floating{padding:10px 10px 0}
  .hdr-floating .hdr-in{padding:0 8px 0 12px;border-radius:16px}
  .hdr-floating .hdr-nav{top:calc(100% + 8px);border:1px solid var(--line);border-radius:16px}
  /* Hero: one column, big tappable buttons */
  .hero-h-small{--hp:34px;--hmin:320px}.hero-h-medium{--hp:52px;--hmin:440px}.hero-h-large{--hp:76px;--hmin:560px}
  .hero h1,.hero-cover h1{font-size:clamp(32px,9vw,46px)}
  .hero-tag{font-size:16px;margin-top:12px}
  .hero-kicker{margin-bottom:14px;font-size:12.5px}
  .hero-btns{margin-top:22px}
  .hero-btns .btn{flex:1 1 150px}
  .hero-facts{margin-top:20px;font-size:13.5px;flex-direction:column;gap:6px}
  .hero-centered .hero-facts{align-items:center}
  .hero-split .hero-in{grid-template-columns:1fr;gap:28px}
  .hero-split .hero-media{aspect-ratio:4/3}
  .hero-centered .hero-media{margin-top:30px;aspect-ratio:4/3;border-radius:var(--radius)}
  .hero-centered .hero-media.is-collage{grid-template-columns:1fr 1fr}
  .hero-boxed .hero-in{padding-top:12px}
  .hero-box{border-radius:calc(var(--radius) + 4px)}
  .hero-box .hero-copy{padding:26px 20px}
  .hero-banner .hero-in{flex-direction:column;align-items:stretch}
  .hero-banner .hero-copy{flex:none}
  .hero-brand{width:36%}
  /* New headers on phones: the menu panel is light, so its links use the page text */
  .site-hdr.hdr-overlay{--hdr-h:62px}
  .hdr-overlay .brand{flex-shrink:1;max-width:none}
  .hdr-overlay .brand-name{font-size:17px}
  .hdr-blocks .hdr-nav{align-items:stretch}
  .hdr-overlay .hdr-nav a:not(.btn),.hdr-capsule .hdr-nav a:not(.btn){color:var(--text);font-size:15px;letter-spacing:.04em}
  .hdr-overlay .hdr-nav a:not(.btn):hover,.hdr-capsule .hdr-nav a:not(.btn):hover{color:var(--text);background:color-mix(in srgb,var(--text) 6%,transparent)}
  .site-hdr.hdr-capsule{padding:10px 10px 0}
  .hdr-capsule .hdr-in{min-height:58px;padding:0 6px 0 8px;border-radius:18px}
  .hdr-capsule .hdr-nav{top:calc(100% + 8px);border:1px solid var(--line);border-radius:16px}
  .hdr-blocks .hdr-in{min-height:62px;align-items:center}
  .hdr-blocks .brand{padding-right:0;margin-right:0;border-right:0}
  .hdr-blocks .hdr-nav{align-self:auto}
  .hdr-blocks .hdr-nav a:not(.btn){padding:13px 12px;border-radius:10px;font-size:14px}
  .hdr-blocks .hdr-act{margin-left:auto}
  .hdr-leaf .hdr-in,.hdr-brand .hdr-in{min-height:62px}
  .hdr-leaf .brand-name{font-size:19px}
  .hdr-brand .brand-name{font-size:16px}
  .hdr-brand .hdr-nav a:not(.btn){font-size:14px}
  .brand-sub{font-size:10px;letter-spacing:.1em}
  /* New heroes on phones: one column, the picture under the text */
  .hero-circle .hero-in,.hero-curve .hero-in,.hero-showroom .hero-in,.hero-frame .hero-in{grid-template-columns:1fr;gap:30px}
  .hero-circle .hero-art{order:0}
  .hero-circle .hero-media{width:72%;margin-left:4%}
  .hero-curve .hero-art{width:min(360px,100%);justify-self:center}
  .hero-showroom .hero-in{min-height:0}
  .hero-frame .hero-art{width:min(320px,88%);padding:18px 18px 0 0}
  .hero-dots{display:none}
  .hero-playful .hero-art{width:min(300px,78%);margin-top:34px}
  .hero-deco i{width:40px;height:40px;font-size:16px;border-radius:12px}
  .hero-deco .d1,.hero-deco .d2{display:none}
  .hero-chips{flex-direction:column;align-items:center}
  .hero-poster .hero-in{grid-template-columns:1fr;gap:26px;text-align:center;min-height:0}
  .hero-big{position:relative;top:auto;transform:none;padding:calc(var(--hp) * .6) 12px 0;font-size:calc(var(--big-fs) * 1.7)}
  .hero-poster .hero-art{order:-1;width:min(240px,68%);justify-self:center}
  .hero-poster .hero-btns{justify-content:center}
  .art-note{position:static;width:auto;max-width:none;margin:18px 0 0;text-align:center;font-size:17px}
  .hero-fullscreen h1{font-size:clamp(26px,8vw,40px);letter-spacing:.08em}
  .hero-pre{letter-spacing:.18em;margin-bottom:16px}
  /* Sections */
  section.blk{padding-top:48px;scroll-margin-top:76px}
  .sec-head{margin-bottom:18px}
  .sec-head h2{font-size:clamp(24px,7vw,30px)}
  /* Product cards: two per row (or one), roomy order buttons */
  .cards,.cards-compact{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
  .mcols-1,.mcols-1.cards-compact{grid-template-columns:1fr;gap:16px}
  .cards-minimal{gap:26px 12px}
  .mcols-2 .pc-body{padding:11px 11px 12px}
  .mcols-2 .pc-name{font-size:14px}
  .mcols-2 .pc-desc{display:none}
  .mcols-2 .pc-desc.pc-vsum{display:flex;font-size:12px}
  .pc-btn .pc-l{display:none}
  .pc-btn .pc-s{display:inline}
  .mcols-2.cards-shop .pc-img{margin:6px 6px 0}
  .mcols-2.cards-shop .pc-body{padding:9px 10px 10px}
  .mcols-2.cards-shop .pc-foot .pc-btn{width:36px;height:36px;min-height:36px}
  .mcols-2 .price b{font-size:15.5px}
  .mcols-2 .price s{font-size:12px}
  .mcols-2.cards-classic .pc-btn{min-height:38px;font-size:13px;padding:0 8px}
  .mcols-2.cards-minimal .pc-body{padding:10px 0 0}
  .mcols-2.cards-overlay .pc-body{padding:44px 11px 11px}
  .mcols-2.cards-overlay .pc-btn{width:36px;min-height:36px}
  .cards-flat{gap:24px 12px}
  .mcols-2.cards-flat .pc-body{padding:10px 0 0}
  .mcols-2.cards-outline .pc-foot .pc-btn{min-height:36px;font-size:13px;padding:0 8px}
  .mcols-2.cards-centered .pc-img{margin:6px 6px 0}
  .mcols-2.cards-centered .pc-foot .pc-btn{min-height:34px;font-size:13px;padding:0 14px}
  .mcols-2.cards-corner .pc-foot .pc-btn{top:8px;right:8px;width:34px;height:34px;min-height:34px}
  .cards-list,.cards-list.mcols-2{grid-template-columns:1fr;gap:10px}
  .cards-list .pcard{padding:10px;gap:12px}
  .cards-list .pc-img{width:84px}
  .cards-list .pc-desc{display:-webkit-box}
  .pc-badge{top:8px;left:8px;font-size:10.5px;padding:4px 8px}
  /* Other blocks */
  .camp{grid-template-columns:1fr}
  .camp .cimg{min-height:170px}
  .camp .cbd{padding:20px}
  .camp .items{grid-template-columns:1fr 1fr}
  .two{grid-template-columns:1fr}
  .about{padding:24px 20px;font-size:15.5px}
  .info{padding:22px 20px}
  .map iframe,.map-ph{height:300px}
  .map .mbar .btn{width:100%}
  /* Block parts on phones */
  .bn-peek .b-arrow{width:34px;height:34px;font-size:13px}
  .bn-peek .b-prev{left:8px}.bn-peek .b-next{right:8px}
  .bn-grid .b-track{grid-template-columns:1fr;gap:12px}
  .cp-cards,.cp-poster{grid-template-columns:1fr}
  .cp-poster .camp{min-height:280px}
  .cp-poster .camp .cbd{padding:22px 20px}
  .cp-poster .camp h3{font-size:26px}
  .cards.deals-row,.cards.deals-row.mcols-1{grid-template-columns:none;grid-auto-columns:46%;gap:12px}
  .cards.deals-row.mcols-1{grid-auto-columns:78%}
  .cards.deals-spot{grid-template-columns:repeat(2,minmax(0,1fr))}
  .cards.deals-spot.mcols-1{grid-template-columns:1fr}
  .deals-spot .pcard:first-child{grid-row:auto}
  .deals-spot.mcols-1 .pcard:first-child{grid-column:auto}
  .about-split{grid-template-columns:1fr;gap:14px}
  .about-side{min-height:200px}
  .about-quote .rich{font-size:19px}
  .about-band{flex-direction:column;gap:18px;padding:26px 22px}
  .about-badge{width:58px;height:58px;border-radius:18px;font-size:24px}
  .about-backdrop{padding:40px 14px}
  .about-mag-pic{height:190px;margin-bottom:20px}
  .about-mag>.rich{columns:auto}
  .about-ed{grid-template-columns:1fr;gap:20px}
  .about-ed-title{position:static;flex-direction:row;align-items:center;gap:14px;padding-top:16px}
  .about-ed-title .about-badge{margin-top:0}
  .about-ed-title h3{font-size:28px}
  .about-plain{padding-left:18px;font-size:16px}
  .ct-tiles{grid-template-columns:1fr 1fr;gap:10px}
  .ct-tile{flex-direction:column;align-items:flex-start;gap:10px;padding:16px}
  .ct-tile>i{width:44px;height:44px;border-radius:14px;font-size:18px}
  .ct-tile small{white-space:normal;word-break:break-word}
  .ct-under{grid-template-columns:1fr}
  .ct-panel{grid-template-columns:1fr;padding:26px 22px;gap:24px}
  .map-split{grid-template-columns:1fr;gap:12px}
  .map-split .map iframe,.map-split .map .map-ph{min-height:260px}
  .mp-wide .map iframe,.mp-wide .map-ph{height:320px}
  .mp-wide .map .mbar{padding-inline:16px}
  /* Footer */
  .site-ftr{margin-top:64px}
  .ftr-grid{grid-template-columns:1fr 1fr;gap:30px 20px;padding-top:44px;padding-bottom:32px}
  .ftr-brand{grid-column:1/-1}
  .ftr-col:last-child:nth-child(even){grid-column:1/-1}
  .ftr-band{padding-top:40px;padding-bottom:36px;flex-direction:column;align-items:stretch}
  .ftr-band-btns .btn{flex:1 1 140px}
  .ftr-bottom{flex-direction:column;text-align:center;gap:10px}
  .ftr-panel{grid-template-columns:1fr;padding:28px 22px;gap:24px}
  .ftr-panel-main .ftr-band-btns .btn{flex:1 1 130px}
  .ftr-tiles-wrap{padding-top:40px;padding-bottom:28px}
  .ftr-tiles-head{flex-direction:column;align-items:flex-start}
  .ftr-tiles-head .ftr-nav{justify-content:flex-start}
  .ftr-tiles{grid-template-columns:1fr;gap:10px}
  .ftr-stmt-top{flex-direction:column;align-items:flex-start;padding-top:40px}
  .ftr-stmt-top .ftr-line{justify-content:flex-start}
  .ftr-stmt-name{padding:24px 0 18px}
  .only-ph .wrap{grid-template-columns:1fr 1fr}
  .only-ph i:last-child{display:none}
  /* Bottom action bar */
  body.has-abar{padding-bottom:calc(70px + env(safe-area-inset-bottom))}
  .abar{position:fixed;left:0;right:0;bottom:0;z-index:70;display:grid;grid-auto-flow:column;grid-auto-columns:1fr;gap:8px;padding:9px 10px calc(9px + env(safe-area-inset-bottom));background:color-mix(in srgb,var(--bg) 92%,transparent);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);border-top:1px solid var(--line)}
  .abar a{display:flex;align-items:center;justify-content:center;gap:7px;min-height:48px;border-radius:14px;font-weight:700;font-size:14px;text-decoration:none;background:color-mix(in srgb,var(--text) 8%,transparent);color:var(--text)}
  .abar a.call{background:var(--p);color:var(--on-p)}
  .abar a.wa{background:#25d366;color:#fff}
  body.has-abar .fab{display:none}
  .fab{right:14px;bottom:14px}
  /* Templates on phones */
  body.tpl-studio section.blk{padding:60px 0}
  body.tpl-studio .sec-head{margin-bottom:28px}
  body.tpl-studio .cards-classic .pc-img{margin:10px 10px 0;border-radius:14px}
  body.tpl-studio .cards-classic .pc-name{font-size:15px}
  body.tpl-minimal section.blk{padding-top:56px}
  body.tpl-minimal .sec-head{grid-template-columns:1fr;gap:6px}
  body.tpl-minimal .eyebrow{grid-row:auto;margin:0}
  body.tpl-minimal .about{padding:0}
  body.tpl-tech section.blk{padding-top:56px}
  body.tpl-hardware .hero h1,body.tpl-auto .hero h1{font-size:clamp(38px,11vw,56px)}
  body.tpl-auto .hero-cover::before{background:rgba(10,11,14,.8)}
  body.tpl-auto .hero-cover::after{display:none}
  body.tpl-mobile .hero-split .hero-media.is-photo{width:min(220px,70%)}
  body.tpl-fresh .hero-split,body.tpl-fresh .hero-centered,body.tpl-fresh .hero-cover,body.tpl-fresh .hero-banner{margin:8px;border-radius:26px}
  body.tpl-bistro .hero h1{font-size:clamp(38px,11vw,56px)}
  body.tpl-bistro .about{padding:28px 20px}
  body.tpl-organic .hero-split .hero-media{max-width:320px;width:100%;justify-self:center}
  body.tpl-organic .about{padding:28px 20px}
  body.tpl-luxe .hero::before{inset:10px}
  body.tpl-luxe .hero-split .hero-copy{align-items:center;text-align:center;margin-inline:auto}
  body.tpl-luxe .hero-split .hero-btns,body.tpl-luxe .hero-split .hero-facts{justify-content:center}
  body.tpl-luxe .hero h1{font-size:clamp(32px,9vw,44px)}
  body.tpl-luxe section.blk,body.tpl-elegant section.blk,body.tpl-boutique section.blk,body.tpl-editorial section.blk{padding-top:60px}
  body.tpl-luxe .about,body.tpl-elegant .about,body.tpl-boutique .about{padding:28px 20px}
  body.tpl-elegant .hero h1{font-size:clamp(40px,11vw,58px)}
  body.tpl-boutique .hero-split .hero-in{grid-template-columns:1fr;min-height:0}
  body.tpl-boutique .hero-split .hero-copy{padding:44px 16px 36px}
  body.tpl-boutique .hero-split .hero-media{min-height:320px}
  body.tpl-boutique .hero h1{font-size:clamp(40px,11vw,58px)}
  body.tpl-bold .hero h1{font-size:clamp(44px,14vw,72px)}
  body.tpl-bold section.blk{padding-top:60px}
  body.tpl-editorial .hero h1{font-size:clamp(48px,14vw,80px)}
  body.tpl-editorial .hero-centered .hero-in::before{margin:-20px 0 28px}
  body.tpl-editorial .camp .cbd{padding:20px 0}
  body.tpl-market .hero-split .hero-media{transform:none}
}
@media (max-width:380px){
  .brand-name{font-size:15.5px}
  .mcols-2 .pc-btn span{display:none}
}
