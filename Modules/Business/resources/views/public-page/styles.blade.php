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
.hdr-nav a{padding:9px 13px;border-radius:9px;font-family:var(--nav-f);font-size:var(--nav-fs);font-weight:var(--nav-w);text-transform:var(--nav-tt);letter-spacing:var(--nav-ls);text-decoration:none;color:color-mix(in srgb,var(--hdr-text) 76%,transparent);transition:color .15s,background .15s}
.hdr-nav a:hover{color:var(--hdr-text);background:color-mix(in srgb,var(--hdr-text) 7%,transparent)}
.hdr-nav .nav-cta{display:none}
.hdr-nav .nav-cta a{color:inherit}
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
.hdr-minimal .hdr-nav a{padding:12px 14px;font-size:15.5px;color:var(--text)}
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
.hdr-store .hdr-nav a{font-weight:600}
/* Floating */
.hdr-floating{background:transparent;border:0;backdrop-filter:none;-webkit-backdrop-filter:none;padding:14px 16px 0}
.hdr-floating .hdr-in{max-width:1168px;min-height:64px;padding:0 10px 0 18px;border-radius:20px;background:color-mix(in srgb,var(--card) 90%,transparent);border:1px solid var(--hdr-line);box-shadow:0 14px 36px -18px rgba(15,23,42,.3);backdrop-filter:saturate(180%) blur(16px);-webkit-backdrop-filter:saturate(180%) blur(16px)}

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

/* Phone action bar and WhatsApp button */
.abar{display:none}
.fab{position:fixed;right:20px;bottom:20px;z-index:60;width:56px;height:56px;border-radius:50%;background:#25d366;color:#fff;display:flex;align-items:center;justify-content:center;font-size:28px;box-shadow:0 10px 26px rgba(0,0,0,.25);text-decoration:none;transition:transform .15s}
.fab:hover{transform:scale(1.06)}
body.only-products main section.blk{padding-top:40px}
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
body.tpl-fresh .hdr-nav a:hover{background:color-mix(in srgb,var(--p) 12%,transparent);color:var(--p)}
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

/* ── Phones and small tablets ───────────────────────── */
@media (max-width:860px){
  body{font-size:15px}
  .wrap{padding:0 16px}
  /* Header: logo + menu button, the menu opens as a panel */
  .hdr-in,.hdr-store .hdr-in{min-height:62px;gap:10px}
  .brand-logo,.brand-mark{width:38px;height:38px;border-radius:10px}
  .brand-name{font-size:17px}
  .hdr-nav{position:absolute;top:100%;left:0;right:0;width:auto;display:none;flex-direction:column;align-items:stretch;gap:2px;margin:0;padding:10px 12px 14px;background:var(--bg);color:var(--text);border:0;border-bottom:1px solid var(--line);border-radius:0;box-shadow:0 24px 40px -24px rgba(0,0,0,.35)}
  .hdr-nav a,.hdr-minimal .hdr-nav a{padding:13px 12px;font-size:16px;color:var(--text);border-radius:10px}
  .hdr-nav .nav-cta{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}
  .hdr-nav .nav-cta .btn{padding:0 10px}
  .nav-t:checked~.hdr-nav{display:flex}
  .nav-btn{display:inline-flex}
  .hdr-act{margin-left:auto}
  .hdr-act .btn{width:44px;height:44px;min-height:44px;padding:0;border-radius:12px}
  .hdr-act .btn span,.hide-m{display:none!important}
  .hdr-top .wrap{min-height:34px;font-size:12.5px}
  .hdr-centered .hdr-in{grid-template-columns:44px 1fr auto;grid-template-areas:"side brand act";padding-top:0}
  .hdr-centered .brand-name{font-size:19px}
  .hdr-centered .hdr-side{display:none}
  .hdr-centered .hdr-act{display:none}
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
  .mcols-2 .price b{font-size:15.5px}
  .mcols-2 .price s{font-size:12px}
  .mcols-2.cards-classic .pc-btn{min-height:38px;font-size:13px;padding:0 8px}
  .mcols-2.cards-minimal .pc-body{padding:10px 0 0}
  .mcols-2.cards-overlay .pc-body{padding:44px 11px 11px}
  .mcols-2.cards-overlay .pc-btn{width:36px;min-height:36px}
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
  /* Footer */
  .site-ftr{margin-top:64px}
  .ftr-grid{grid-template-columns:1fr 1fr;gap:30px 20px;padding-top:44px;padding-bottom:32px}
  .ftr-brand{grid-column:1/-1}
  .ftr-col:last-child:nth-child(even){grid-column:1/-1}
  .ftr-band{padding-top:40px;padding-bottom:36px;flex-direction:column;align-items:stretch}
  .ftr-band-btns .btn{flex:1 1 140px}
  .ftr-bottom{flex-direction:column;text-align:center;gap:10px}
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
