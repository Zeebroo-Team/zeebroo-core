{{--
  Shared storefront styles.
  Look (template)  = .tpl-*  on <body>: background, corners, fonts.
  Website builder  = one class per part on <body>: .hd-* navbar, .hero-* hero, .card-* product card,
                     .pd-* product page, .co-* checkout, .ft-* footer. Base rules = classic of each part.
--}}
@php
    // Text colour that reads on the brand colour: white, unless the colour is light (lime, amber, yellow).
    $hex = ltrim((string) ($store->theme_color ?: '#7c3aed'), '#');
    $hex = strlen($hex) === 3 ? preg_replace('/(.)/', '$1$1', $hex) : str_pad(substr($hex, 0, 6), 6, '0');
    $lin = fn ($c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    [$r, $g, $b] = array_map(fn ($h) => $lin(ctype_xdigit($h) ? hexdec($h) : 0), str_split($hex, 2));
    $onAccent = 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05) >= 2.3 ? '#fff' : '#111827';
@endphp
<style>
:root{--accent:{{ $store->theme_color ?: '#7c3aed' }};--on-accent:{{ $onAccent }};--brand:{{ $store->theme_color ?: '#7c3aed' }};--on-brand:{{ $onAccent }};--bg:#f7f7fb;--card:#fff;--text:#1f2937;--muted:#6b7280;--border:#e5e7eb;--danger:#dc2626;--ok:#059669;--radius:14px;--btn-radius:10px;--head-bg:var(--card);--head-text:var(--text);--font:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--font-head:var(--font);--hero-grad:linear-gradient(135deg,var(--accent),#111827);--head-weight:800}
@media (prefers-color-scheme:dark){:root{--bg:#111220;--card:#1b1c2e;--text:#e5e7f0;--muted:#9ca3c0;--border:#2d2f48}}
*{box-sizing:border-box}
body{margin:0;font-family:var(--font);background:var(--bg);color:var(--text);line-height:1.5}
h1,h2,h3,h4{font-family:var(--font-head)}
a{color:var(--accent)}
.sf-announce{background:var(--accent);color:var(--on-accent);text-align:center;font-size:13px;padding:7px 16px}

/* ═══ Navbar ═══ */
.sf-head{position:sticky;top:0;z-index:20;background:var(--head-bg);color:var(--head-text);border-bottom:1px solid var(--border)}
.sf-head-in{max-width:1180px;margin:0 auto;padding:12px 16px;display:flex;align-items:center;gap:14px}
.sf-brand{display:flex;align-items:center;gap:10px;font-weight:var(--head-weight);font-size:18px;text-decoration:none;color:inherit;min-width:0;font-family:var(--font-head)}
.sf-brand img{width:38px;height:38px;border-radius:9px;object-fit:cover}
.sf-brand span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sf-search{flex:1;max-width:420px;margin-left:auto;position:relative}
.sf-search input{width:100%;padding:9px 12px 9px 34px;border:1px solid var(--border);border-radius:var(--btn-radius);background:var(--bg);color:var(--text);font-size:14px}
.sf-search>i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--muted);font-size:13px}
.sf-cart-btn{position:relative;border:0;background:var(--accent);color:var(--on-accent);border-radius:var(--btn-radius);padding:9px 14px;font-size:14px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:8px;flex-shrink:0}
.sf-cart-count{background:#fff;color:var(--accent);border-radius:999px;font-size:11px;font-weight:800;min-width:20px;height:20px;display:grid;place-items:center;padding:0 5px}
.sf-head-icons{display:flex;align-items:center;gap:6px;flex-shrink:0}
.sf-icon-btn{position:relative;border:0;background:transparent;color:inherit;width:38px;height:38px;border-radius:var(--btn-radius);display:grid;place-items:center;font-size:18px;cursor:pointer;text-decoration:none;flex-shrink:0}
.sf-icon-btn:hover{background:color-mix(in srgb,var(--accent) 12%,transparent)}
.sf-dot-n{position:absolute;top:1px;right:0;background:var(--accent);color:var(--on-accent);border-radius:999px;font-size:10px;font-weight:800;min-width:17px;height:17px;display:grid;place-items:center;padding:0 4px}
.sf-dot-n[hidden]{display:none}
.sf-menu-btn{margin-left:-6px}
.sf-nav{display:none;gap:4px;align-items:center}
.sf-nav a{color:inherit;text-decoration:none;font-size:14px;font-weight:600;padding:8px 10px;border-radius:var(--btn-radius);opacity:.85;white-space:nowrap}
.sf-nav a:hover{opacity:1;color:var(--accent)}
/* Menu links: page links inline */
.hd-links .sf-nav{display:flex;margin-left:10px}
.hd-links .sf-search{max-width:240px}
.hd-links .sf-menu-btn,.hd-centered .sf-menu-btn{display:none}
/* Centered: logo in the middle, menu links and search on their own rows */
.hd-centered .sf-head-in{display:grid;grid-template-columns:1fr auto 1fr;grid-template-areas:"menu brand icons" "nav nav nav" "search search search";row-gap:8px}
.hd-centered .sf-menu-btn{grid-area:menu;justify-self:start}
.hd-centered .sf-brand{grid-area:brand;font-size:22px}
.hd-centered .sf-head-icons{grid-area:icons;justify-self:end}
.hd-centered .sf-nav{display:flex;grid-area:nav;justify-content:center}
.hd-centered .sf-search{grid-area:search;max-width:620px;width:100%;margin:0 auto}
/* Dark */
.hd-dark{--head-bg:#0b0b12;--head-text:#fff}
.hd-dark .sf-head{border-bottom:3px solid var(--accent)}
.hd-dark .sf-search input{background:#1c1c28;border-color:#2c2c3c;color:#fff}
/* Minimal: see-through bar, icon cart */
.hd-minimal .sf-head{background:color-mix(in srgb,var(--bg) 82%,transparent);backdrop-filter:saturate(1.4) blur(10px);border-bottom:0}
.hd-minimal .sf-head-in{padding:16px}
.hd-minimal .sf-search{max-width:260px}
.hd-minimal .sf-search input{background:transparent;border-width:0 0 1px;border-radius:0}
.hd-minimal .sf-cart-btn{background:transparent;color:var(--text);padding:8px}
.hd-minimal .sf-cart-btn .lbl{display:none}
.hd-minimal .sf-cart-btn i{font-size:19px}
.hd-minimal .sf-cart-count{position:absolute;top:-2px;right:-6px;background:var(--accent);color:var(--on-accent);min-width:18px;height:18px;font-size:10px}
/* Search: submit button, suggestions; icon labels (shown by the Marketplace / Store navbars) */
.sf-search-go{display:none}
.sf-icon-btn small{display:none}
.sf-head-track{display:none}
.sf-suggest{position:absolute;left:0;right:0;top:calc(100% + 6px);background:var(--card);color:var(--text);border:1px solid var(--border);border-radius:var(--radius);box-shadow:0 16px 40px rgba(0,0,0,.18);z-index:30;overflow:hidden;max-height:70vh;overflow-y:auto}
.sf-suggest[hidden]{display:none}
.sf-suggest a,.sf-suggest button{display:flex;align-items:center;gap:10px;width:100%;padding:9px 12px;border:0;background:transparent;color:inherit;font:inherit;font-size:14px;text-align:left;text-decoration:none;cursor:pointer}
.sf-suggest a:hover,.sf-suggest button:hover{background:var(--bg)}
.sf-sg-item img,.sf-sg-item>i{width:38px;height:38px;border-radius:6px;object-fit:cover;flex-shrink:0;display:grid;place-items:center;background:var(--bg);color:var(--muted)}
.sf-sg-item span{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sf-sg-item b{font-size:13px;color:var(--accent)}
.sf-sg-cat i{color:var(--accent)}
.sf-sg-cat small{margin-left:auto;color:var(--muted);font-size:11px}
.sf-sg-none{padding:12px;color:var(--muted);font-size:14px}
.sf-suggest .sf-sg-all{border-top:1px solid var(--border);color:var(--accent);font-weight:650;justify-content:space-between}
/* Contact strip */
.sf-topbar{background:var(--bg);color:var(--muted);font-size:12px;border-bottom:1px solid var(--border)}
.sf-topbar-in{max-width:1180px;margin:0 auto;padding:6px 16px;display:flex;justify-content:space-between;gap:16px}
.sf-topbar a{color:inherit;text-decoration:none}
.sf-topbar a:hover{color:var(--accent)}
.sf-topbar-info,.sf-topbar-links{display:flex;gap:16px;align-items:center;white-space:nowrap;overflow:hidden}
.sf-topbar i{margin-right:4px}
/* Category bar + "All categories" menu */
.sf-catbar{border-top:1px solid var(--border);background:var(--card);color:var(--text)}
.sf-catbar-in{max-width:1180px;margin:0 auto;padding:0 16px;display:flex;align-items:center;gap:6px;min-height:44px}
.sf-allcats{position:relative;flex-shrink:0}
.sf-allcats-btn{display:flex;align-items:center;gap:8px;border:0;background:var(--accent);color:var(--on-accent);font:inherit;font-weight:700;font-size:14px;padding:0 16px;height:44px;cursor:pointer}
.sf-allcats-btn .fa-chevron-down{font-size:10px}
.sf-mega{display:none;position:absolute;left:0;top:100%;width:260px;background:var(--card);border:1px solid var(--border);box-shadow:0 18px 40px rgba(0,0,0,.18);z-index:25;padding:6px 0;border-radius:0 0 var(--radius) var(--radius)}
.sf-allcats:hover .sf-mega,.sf-allcats:focus-within .sf-mega{display:block}
.sf-allcats.closed .sf-mega{display:none}
.sf-mega-item>a{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px 16px;color:var(--text);text-decoration:none;font-size:14px}
.sf-mega-item>a i{font-size:10px;color:var(--muted)}
.sf-mega-item:hover>a{background:var(--bg);color:var(--accent)}
.sf-mega-sub{display:none;position:absolute;left:100%;top:-1px;min-height:calc(100% + 2px);width:260px;background:var(--card);border:1px solid var(--border);box-shadow:12px 18px 40px rgba(0,0,0,.14);padding:10px 0}
.sf-mega-item:hover .sf-mega-sub{display:block}
.sf-mega-sub a{display:block;padding:7px 18px;color:var(--text);text-decoration:none;font-size:14px}
.sf-mega-sub a:hover{color:var(--accent)}
.sf-mega-sub .sf-mega-sub-head{font-weight:700;border-bottom:1px solid var(--border);margin-bottom:4px;padding-bottom:9px}
.sf-mega-all{display:block;border-top:1px solid var(--border);margin-top:4px;padding:9px 16px;font-weight:650;font-size:13px;text-decoration:none}
.sf-catbar-links{display:flex;gap:2px;overflow:hidden;flex:1;min-width:0}
.sf-catbar-links a{color:inherit;text-decoration:none;font-size:14px;font-weight:550;padding:12px 12px;white-space:nowrap}
.sf-catbar-links a:hover{color:var(--accent)}
.sf-catbar-deal{color:var(--danger);font-weight:700;font-size:14px;text-decoration:none;padding:12px;white-space:nowrap}
/* Marketplace: brand-colour bar, big search with a button, labelled icons */
.hd-market{--head-bg:var(--accent);--head-text:var(--on-accent)}
.hd-market .sf-head{border-bottom:0;box-shadow:0 2px 8px rgba(0,0,0,.08)}
.hd-market .sf-head-in{padding:14px 16px;gap:20px}
.hd-market .sf-brand{font-size:22px}
.hd-market .sf-search,.hd-store .sf-search{max-width:640px;margin:0 auto;display:flex}
.hd-market .sf-search>i,.hd-store .sf-search>i{display:none}
.hd-market .sf-search input,.hd-store .sf-search input{padding:11px 14px;border-radius:var(--btn-radius) 0 0 var(--btn-radius);background:#fff;color:#111;border-color:transparent;font-size:15px}
.hd-market .sf-search-go,.hd-store .sf-search-go{display:flex;align-items:center;gap:6px;border:0;padding:0 18px;border-radius:0 var(--btn-radius) var(--btn-radius) 0;background:#111827;color:#fff;font:inherit;font-weight:700;cursor:pointer;flex-shrink:0}
.hd-market .sf-icon-btn,.hd-store .sf-icon-btn{width:auto;height:auto;padding:4px 8px;display:flex;flex-direction:column;align-items:center;gap:2px;font-size:19px}
.hd-market .sf-icon-btn small,.hd-store .sf-icon-btn small{display:block;font-size:11px;font-weight:600}
.hd-market .sf-head-track,.hd-store .sf-head-track{display:flex}
.hd-market .sf-icon-btn:hover{background:rgba(255,255,255,.15)}
.hd-market .sf-dot-n{background:#fff;color:var(--accent);right:2px}
.hd-market .sf-cart-btn{background:#fff;color:var(--accent)}
.hd-market .sf-cart-count{background:var(--accent);color:var(--on-accent)}
.hd-market .sf-allcats-btn{background:transparent;color:var(--text);padding-left:0}
.hd-market .sf-allcats-btn .fa-bars{color:var(--accent)}
/* Store: white bar, big search, dark category bar */
.hd-store .sf-head-in{padding:16px;gap:22px}
.hd-store .sf-brand{font-size:22px}
.hd-store .sf-search input{border:2px solid var(--accent);border-right:0;background:var(--card);color:var(--text)}
.hd-store .sf-search-go{background:var(--accent)}
.hd-store .sf-icon-btn:hover{color:var(--accent);background:transparent}
.hd-store .sf-catbar{background:#111827;color:#e5e7eb;border-top:0}
.hd-store .sf-catbar-links a:hover{color:#fff;background:rgba(255,255,255,.08)}
.hd-store .sf-catbar-deal{color:#fca5a5}
.hd-market .sf-menu-btn,.hd-store .sf-menu-btn{display:none}

/* ═══ Hero ═══ */
.sf-hero{max-width:1180px;margin:18px auto 0;padding:0 16px}
.sf-hero-in{border-radius:var(--radius);overflow:hidden;position:relative;min-height:200px;background:var(--hero-grad);color:#fff;display:flex;align-items:flex-end}
.sf-hero-in img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.55}
.sf-hero-txt{position:relative;padding:28px}
.sf-hero-txt h1{margin:0 0 4px;font-size:clamp(24px,4vw,38px);letter-spacing:-.02em}
.sf-hero-txt p{margin:0;opacity:.9;max-width:640px}
.sf-slider{position:relative;border-radius:var(--radius);overflow:hidden;aspect-ratio:16/6;min-height:220px;background:#111827}
.sf-slide{position:absolute;inset:0;opacity:0;transition:opacity .6s;display:flex;align-items:flex-end;color:#fff}
.sf-slide.on{opacity:1;z-index:1}
.sf-slide img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.sf-slide::after{content:'';position:absolute;inset:0;background:linear-gradient(transparent 35%,rgba(0,0,0,.6))}
.sf-slide-txt{position:relative;z-index:1;padding:30px;max-width:680px}
.sf-slide-txt h2{margin:0 0 4px;font-size:clamp(22px,3.6vw,36px);letter-spacing:-.02em}
.sf-slide-txt p{margin:0 0 12px;opacity:.92}
.sf-slide-btn{display:inline-flex;align-items:center;gap:8px;background:var(--accent);color:var(--on-accent);text-decoration:none;font-weight:700;padding:10px 18px;border-radius:var(--btn-radius)}
.sf-arrow{position:absolute;top:50%;transform:translateY(-50%);z-index:2;width:38px;height:38px;border-radius:50%;border:0;background:rgba(255,255,255,.85);color:#111;cursor:pointer}
.sf-arrow.prev{left:12px}.sf-arrow.next{right:12px}
.sf-dots{position:absolute;bottom:12px;right:16px;z-index:2;display:flex;gap:6px}
.sf-dots button{width:9px;height:9px;border-radius:50%;border:0;background:rgba(255,255,255,.5);cursor:pointer;padding:0}
.sf-dots button.on{background:#fff;width:22px;border-radius:999px}
/* Full width */
.hero-full .sf-hero{max-width:none;margin:0;padding:0}
.hero-full .sf-slider,.hero-full .sf-hero-in{border-radius:0;aspect-ratio:16/6.5;min-height:340px}
.hero-full .sf-hero-txt,.hero-full .sf-slide-txt{padding:40px max(24px,calc((100vw - 1180px)/2 + 16px))}
.hero-full .sf-hero-txt h1{font-size:clamp(30px,5vw,56px)}
/* Split: copy beside the image */
.sf-hero-split{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.35fr);gap:28px;align-items:center;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:24px}
.sf-hero-copy h1{margin:0 0 8px;font-size:clamp(28px,4.2vw,46px);line-height:1.1;letter-spacing:-.02em}
.sf-hero-copy p{margin:0 0 18px;color:var(--muted);font-size:16px}
.sf-hero-media .sf-slider,.sf-hero-media .sf-hero-in{aspect-ratio:4/3;min-height:0}
/* Text only */
.sf-hero-compact{text-align:center;padding:44px 16px 10px}
.sf-hero-compact h1{margin:0 0 6px;font-size:clamp(30px,5vw,52px);letter-spacing:-.02em;line-height:1.1}
.sf-hero-compact p{margin:0 auto;max-width:620px;color:var(--muted);font-size:16px}
/* With categories: category list beside the slider */
.sf-hero-side{display:grid;grid-template-columns:250px minmax(0,1fr);gap:16px;align-items:stretch}
.sf-hero-side.no-cats{grid-template-columns:1fr}
.sf-hero-cats{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:6px 0;display:flex;flex-direction:column;overflow:hidden}
.sf-hero-cats-title{font-weight:800;font-size:14px;padding:8px 16px 10px;border-bottom:1px solid var(--border);margin-bottom:4px}
.sf-hero-cats-title i{color:var(--accent);margin-right:6px}
.sf-hero-cats a{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 16px;color:var(--text);text-decoration:none;font-size:14px}
.sf-hero-cats a span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sf-hero-cats a i{font-size:10px;color:var(--muted)}
.sf-hero-cats a:hover{background:var(--bg);color:var(--accent)}
.sf-hero-cats a.more{margin-top:auto;border-top:1px solid var(--border);color:var(--accent);font-weight:650;font-size:13px}
.sf-hero-side .sf-hero-media .sf-slider,.sf-hero-side .sf-hero-media .sf-hero-in{height:100%;min-height:300px;aspect-ratio:auto}

/* ═══ Product grid + cards ═══ */
.sf-main{max-width:1180px;margin:0 auto;padding:22px 16px 60px}
.sf-cats{display:flex;gap:8px;overflow-x:auto;padding:2px 0 14px;margin-bottom:4px;scrollbar-width:thin}
.sf-cat{flex-shrink:0;padding:7px 14px;border:1px solid var(--border);border-radius:999px;background:var(--card);color:var(--text);font-size:13px;font-weight:500;cursor:pointer;white-space:nowrap}
.sf-cat.sub{font-size:12px;color:var(--muted)}
.sf-cat:hover{border-color:var(--accent)}
.sf-cat.active{background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
.sf-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:16px}
.sf-card{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;display:flex;flex-direction:column;position:relative}
.sf-card-img{aspect-ratio:1/1;background:var(--bg);display:grid;place-items:center;color:var(--muted);font-size:34px;position:relative;overflow:hidden}
.sf-card-img img{width:100%;height:100%;object-fit:cover;transition:transform .3s}
.sf-card.clickable [data-open]{cursor:pointer}
.sf-card.clickable:hover .sf-card-img img{transform:scale(1.04)}
.sf-card.clickable .sf-card-title:hover{color:var(--accent)}
.sf-badges{position:absolute;top:10px;left:10px;display:flex;flex-direction:column;align-items:flex-start;gap:4px;z-index:1}
.sf-badge{background:var(--accent);color:var(--on-accent);font-size:11px;font-weight:700;padding:3px 8px;border-radius:999px}
.sf-badge.sale{background:var(--danger)}
.sf-badge.out{background:#374151}
.sf-wish{position:absolute;top:8px;right:8px;z-index:2;width:34px;height:34px;border-radius:50%;border:0;background:color-mix(in srgb,var(--card) 88%,transparent);color:var(--text);cursor:pointer;display:grid;place-items:center;font-size:15px;box-shadow:0 2px 8px rgba(0,0,0,.12)}
.sf-wish.on,.sf-wish:hover{color:#e11d48}
.sf-card-body{padding:12px 14px 14px;display:flex;flex-direction:column;gap:6px;flex:1}
.sf-card-title{font-weight:650;font-size:14px}
.sf-price{font-weight:800;font-size:16px}
.sf-price s{color:var(--muted);font-weight:500;font-size:13px;margin-left:6px;white-space:nowrap}
.sf-add{margin-top:auto;border:1px solid var(--accent);background:transparent;color:var(--accent);border-radius:calc(var(--btn-radius) - 1px);padding:8px;font-weight:650;cursor:pointer;font-size:13px}
.sf-add:hover{background:var(--accent);color:var(--on-accent)}
.sf-add:disabled{opacity:.45;cursor:not-allowed;background:transparent;color:var(--muted);border-color:var(--border)}
/* Modern */
.card-modern .sf-grid{grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:22px}
.card-modern .sf-card{border:0;border-radius:calc(var(--radius) + 6px);box-shadow:0 8px 28px rgba(17,24,39,.08);transition:transform .15s}
.card-modern .sf-card:hover{transform:translateY(-3px)}
.card-modern .sf-add{background:var(--accent);color:var(--on-accent);border-radius:999px}
/* Minimal */
.card-minimal .sf-card{border:0;background:transparent}
.card-minimal .sf-card-img{border-radius:var(--radius)}
.card-minimal .sf-card-body{padding:10px 2px}
.card-minimal .sf-card-title{font-weight:500}
.card-minimal .sf-price{font-weight:500}
.card-minimal .sf-add{border-color:var(--text);color:var(--text);border-radius:0;text-transform:uppercase;letter-spacing:.08em;font-size:11px}
.card-minimal .sf-add:hover{background:var(--text);color:var(--bg)}
.card-minimal .sf-badge{background:var(--text);color:var(--bg);border-radius:0}
/* Bold */
.card-bold .sf-card{border:2px solid var(--text)}
.card-bold .sf-card-title{text-transform:uppercase;font-weight:800;letter-spacing:.02em}
.card-bold .sf-price{font-size:19px;color:var(--accent)}
.card-bold .sf-add{background:var(--text);color:var(--bg);border-color:var(--text);text-transform:uppercase;font-weight:800}
.card-bold .sf-add:hover{background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
/* Overlay: text on the photo, round add button */
.card-overlay .sf-card{border:0;aspect-ratio:3/4;background:#111827}
.card-overlay .sf-card-img{position:absolute;inset:0;aspect-ratio:auto}
.card-overlay .sf-card-body{position:absolute;left:0;right:0;bottom:0;padding:40px 14px 14px;background:linear-gradient(transparent,rgba(0,0,0,.78));color:#fff;flex:none;pointer-events:none}
.card-overlay .sf-card-body>*{pointer-events:auto}
.card-overlay .sf-card-title{padding-right:44px}
.card-overlay .sf-price s{color:rgba(255,255,255,.7)}
.card-overlay .sf-add{position:absolute;right:12px;bottom:14px;width:38px;height:38px;border-radius:50%;padding:0;background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
.card-overlay .sf-add span{display:none}
.card-overlay .sf-add:disabled{background:rgba(0,0,0,.5);border-color:transparent;color:#fff;width:auto;padding:0 12px;border-radius:999px}
.card-overlay .sf-add:disabled span{display:inline;font-size:11px}

/* List: one product per row */
/* List: one product per row (also the shop page's list view: .as-list) */
.card-list .sf-grid,.sf-grid.as-list{grid-template-columns:repeat(auto-fill,minmax(420px,1fr));gap:12px}
.card-list .sf-card,.as-list .sf-card{flex-direction:row;align-items:stretch;aspect-ratio:auto;background:var(--card)}
.card-list .sf-card-img,.as-list .sf-card-img{position:relative;inset:auto;width:130px;flex-shrink:0;aspect-ratio:auto;min-height:130px}
.card-list .sf-card-body,.as-list .sf-card-body{position:static;padding:12px 14px;justify-content:center;background:none;color:inherit;flex:1;pointer-events:auto}
.card-list .sf-card-title,.as-list .sf-card-title{font-size:15px;padding-right:34px}
.card-list .sf-add,.as-list .sf-add{position:static;margin-top:6px;align-self:flex-start;padding:7px 16px;width:auto;height:auto;border-radius:calc(var(--btn-radius) - 1px)}
.card-list .sf-add span,.as-list .sf-add span{display:inline}
.card-list .sf-badges,.as-list .sf-badges{top:6px;left:6px}
/* Compact (marketplace): tight cards, price in brand colour, round add button */
.card-market .sf-grid{grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px}
.card-market .sf-card{border:0;border-radius:calc(var(--radius) * .6);box-shadow:0 1px 3px rgba(0,0,0,.08);transition:box-shadow .15s}
.card-market .sf-card:hover{box-shadow:0 6px 20px rgba(0,0,0,.14)}
.card-market .sf-card-body{padding:8px 10px 10px;gap:3px}
.card-market .sf-card-title{font-weight:500;font-size:13px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:2.9em;padding-right:0}
.card-market .sf-price{color:var(--accent);font-size:17px;padding-right:38px}
.card-market .sf-price s{display:block;margin:0;font-size:12px}
.card-market .sf-price .sf-off{margin-left:0}
.card-market .sf-badge.sale{display:none}
.card-market .sf-add:not(:disabled){position:absolute;right:10px;bottom:10px;width:34px;height:34px;padding:0;border-radius:50%;background:var(--accent);color:var(--on-accent);margin:0}
.card-market .sf-add:not(:disabled) span{display:none}
.card-market .sf-add:disabled{margin-top:6px;font-size:12px;padding:5px}
.as-list .sf-card .sf-add:not(:disabled){position:static;width:auto;height:auto;padding:7px 16px;border-radius:calc(var(--btn-radius) - 1px)}
.as-list .sf-card .sf-add:not(:disabled) span{display:inline}
.as-list .sf-price{padding-right:0}
.sf-card-brand{font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted)}
.card-overlay .sf-card-brand{color:rgba(255,255,255,.75)}
.card-overlay .sf-off{color:#fecaca}

.sf-empty{text-align:center;color:var(--muted);padding:60px 16px}
.sf-muted{color:var(--muted)}
.sf-pre{white-space:pre-line}

/* ═══ Homepage sections ═══ */
.sf-main>.sf-block{margin-bottom:44px}
.sf-main>.sf-block:last-child{margin-bottom:0}
.sf-block-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:14px}
.sf-block-head h2{margin:0;font-size:clamp(20px,2.6vw,26px);letter-spacing:-.01em}
.sf-block-more{font-size:14px;font-weight:600;text-decoration:none;white-space:nowrap}
.sf-row{grid-template-columns:repeat(auto-fill,minmax(200px,1fr))}
.sf-deal-ic{color:var(--danger)}
.sf-home-shop{text-align:center;margin-top:8px}
/* Shop by brand */
.sf-brand-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px}
.sf-brand-tile{display:grid;place-items:center;min-height:74px;padding:12px;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);color:var(--text);text-decoration:none;font-weight:800;font-size:15px;text-align:center;letter-spacing:.02em;transition:border-color .15s,transform .15s}
.sf-brand-tile:hover{border-color:var(--accent);color:var(--accent);transform:translateY(-2px)}
/* Shop by category */
.sf-cat-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:14px}
.sf-cat-tile{border:1px solid var(--border);background:var(--card);color:var(--text);border-radius:var(--radius);padding:0;cursor:pointer;overflow:hidden;display:flex;flex-direction:column;font:inherit;text-align:center;text-decoration:none;transition:transform .15s,border-color .15s}
.sf-cat-tile:hover{transform:translateY(-2px);border-color:var(--accent)}
.sf-cat-tile-img{aspect-ratio:4/3;background:color-mix(in srgb,var(--accent) 10%,var(--bg));display:grid;place-items:center;color:var(--accent);font-size:26px;overflow:hidden}
.sf-cat-tile-img img{width:100%;height:100%;object-fit:cover}
.sf-cat-tile-name{padding:10px;font-weight:650;font-size:14px}
/* Shop toolbar */
.sf-toolbar{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:0 0 14px;font-size:13px}
.sf-count-lbl{color:var(--muted);margin-right:auto}
.sf-chk{display:flex;align-items:center;gap:6px;cursor:pointer}
.sf-toolbar select{padding:7px 10px;border:1px solid var(--border);border-radius:var(--btn-radius);background:var(--card);color:var(--text);font:inherit;font-size:13px}
/* Promo banner */
.sf-banner{position:relative;border-radius:var(--radius);overflow:hidden;background:var(--hero-grad);color:#fff;min-height:200px;display:flex;align-items:center}
.sf-banner img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.sf-banner.has-img::after{content:'';position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.65),rgba(0,0,0,.1))}
.sf-banner-txt{position:relative;z-index:1;padding:34px;max-width:620px}
.sf-banner-txt h2{margin:0 0 6px;font-size:clamp(24px,3.6vw,38px);letter-spacing:-.02em}
.sf-banner-txt p{margin:0 0 16px;opacity:.92;font-size:16px}
.sf-banner .sf-slide-btn{background:#fff;color:#111}
/* Why shop with us */
.sf-features{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px}
.sf-feature{display:flex;gap:12px;align-items:flex-start;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:16px}
.sf-feature-ic{width:42px;height:42px;border-radius:12px;flex-shrink:0;display:grid;place-items:center;background:color-mix(in srgb,var(--accent) 14%,transparent);color:var(--accent);font-size:18px}
.sf-feature b{display:block;font-size:15px}
.sf-feature p{margin:2px 0 0;color:var(--muted);font-size:13px}
/* About */
.sf-about-block{display:grid;grid-template-columns:1fr;gap:28px;align-items:center;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:28px}
.sf-about-block.has-img{grid-template-columns:minmax(0,1fr) minmax(0,1.2fr)}
.sf-about-img{border-radius:var(--radius);overflow:hidden;aspect-ratio:4/3}
.sf-about-img img{width:100%;height:100%;object-fit:cover}
.sf-about-txt>h1,.sf-about-txt>h2{margin:0 0 8px}
.sf-about-tag{color:var(--accent);font-weight:650;margin:0 0 10px}
.sf-about-txt .sf-about-body{margin:0 0 12px;line-height:1.7}
/* Reviews */
.sf-reviews{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px}
.sf-review{margin:0;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:18px;display:flex;flex-direction:column;gap:10px}
.sf-stars{color:#f59e0b;font-size:13px;display:flex;gap:2px}
.sf-review blockquote{margin:0;font-size:15px;line-height:1.6;flex:1}
.sf-review figcaption{font-weight:700;font-size:14px}
.sf-review figcaption::before{content:'- '}
/* FAQ */
.sf-faq{max-width:820px}
.sf-faq-more{display:inline-flex;margin-top:12px}
.sf-qa{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);margin-bottom:8px}
.sf-qa summary{cursor:pointer;list-style:none;padding:14px 16px;font-weight:650;display:flex;justify-content:space-between;gap:12px;align-items:center}
.sf-qa summary::-webkit-details-marker{display:none}
.sf-qa summary i{color:var(--muted);transition:transform .15s;font-size:12px}
.sf-qa[open] summary i{transform:rotate(180deg)}
.sf-qa p{margin:0;padding:0 16px 14px;color:var(--muted);line-height:1.6}
/* WhatsApp call to action */
.sf-wa-cta{display:flex;align-items:center;gap:18px;flex-wrap:wrap;background:linear-gradient(120deg,#25d366,#128c7e);color:#fff;border-radius:var(--radius);padding:24px 28px}
.sf-wa-cta-ic{font-size:44px}
.sf-wa-cta-txt{flex:1;min-width:220px}
.sf-wa-cta-txt h2{margin:0 0 4px;font-size:22px}
.sf-wa-cta-txt p{margin:0;opacity:.92}
.sf-wa-cta .sf-wa-btn{background:#fff;color:#128c7e}
.sf-wa-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:#25d366;color:#fff;border:0;border-radius:var(--btn-radius);padding:11px 18px;font-weight:700;font-size:15px;text-decoration:none;cursor:pointer;font-family:inherit}
.sf-wa-btn:hover{filter:brightness(.95)}
.sf-wa-float{position:fixed;right:18px;bottom:18px;z-index:30;width:56px;height:56px;border-radius:50%;background:#25d366;color:#fff;display:grid;place-items:center;font-size:30px;text-decoration:none;box-shadow:0 8px 24px rgba(0,0,0,.25);transition:transform .15s}
.sf-wa-float:hover{transform:scale(1.07)}
/* Contact */
.sf-contact h1{margin:0 0 16px}
.sf-contact-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px}
.sf-contact-card{display:flex;gap:12px;align-items:flex-start;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:16px;color:var(--text);text-decoration:none;font-size:14px;word-break:break-word}
a.sf-contact-card:hover{border-color:var(--accent)}
.sf-contact-card>i{width:40px;height:40px;border-radius:50%;display:grid;place-items:center;flex-shrink:0;background:color-mix(in srgb,var(--accent) 14%,transparent);color:var(--accent);font-size:17px}
.sf-contact-card.wa>i{background:#dcfce7;color:#16a34a}
.sf-contact-card b{display:block;margin-bottom:2px}
.sf-contact-card em{display:block;font-style:normal;color:var(--accent);font-size:12px;font-weight:600;margin-top:4px}
/* Policy pages */
.sf-doc{max-width:820px;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:28px}
.sf-doc h1{margin:0 0 14px}
.sf-doc .sf-pre{line-height:1.75}
.sf-rich{line-height:1.75;word-wrap:break-word}
.sf-rich>:first-child{margin-top:0}.sf-rich>:last-child{margin-bottom:0}
.sf-rich p,.sf-rich ul,.sf-rich ol,.sf-rich blockquote{margin:0 0 .9em}
.sf-rich h2,.sf-rich h3,.sf-rich h4{margin:1.3em 0 .45em;line-height:1.3}
.sf-rich h2{font-size:1.35em}.sf-rich h3{font-size:1.15em}.sf-rich h4{font-size:1em}
.sf-rich ul,.sf-rich ol{padding-left:1.4em}.sf-rich li{margin:.2em 0}
.sf-rich a{color:var(--accent);text-decoration:underline}
.sf-rich blockquote{padding:4px 0 4px 14px;border-left:3px solid var(--accent);color:var(--muted)}
.sf-rich hr{border:0;border-top:1px solid var(--border);margin:1.4em 0}

/* ═══ Side menu ═══ */
.sf-menu-bg{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;z-index:42}
.sf-menu{position:fixed;top:0;left:0;height:100%;width:min(320px,86%);background:var(--card);z-index:43;transform:translateX(-100%);transition:transform .2s;display:flex;flex-direction:column}
.sf-menu-on .sf-menu-bg{display:block}.sf-menu-on .sf-menu{transform:none}
.sf-menu-body{overflow-y:auto;padding:8px}
.sf-menu-body a,.sf-menu-body button{display:flex;align-items:center;gap:12px;width:100%;padding:11px 12px;border:0;background:transparent;color:var(--text);text-decoration:none;font:inherit;font-size:15px;border-radius:10px;cursor:pointer;text-align:left}
.sf-menu-body a:hover,.sf-menu-body button:hover{background:var(--bg)}
.sf-menu-body i{width:18px;text-align:center;color:var(--muted)}
.sf-menu-title{font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);padding:14px 12px 4px}
.sf-menu-body .sf-menu-wa{margin-top:10px;background:#25d366;color:#fff;justify-content:center;font-weight:700}
.sf-menu-body .sf-menu-wa i{color:#fff}

/* ═══ Toast ═══ */
.sf-toast{position:fixed;left:50%;bottom:24px;transform:translate(-50%,20px);background:#111827;color:#fff;padding:10px 18px;border-radius:999px;font-size:14px;z-index:60;opacity:0;pointer-events:none;transition:opacity .2s,transform .2s}
.sf-toast.on{opacity:1;transform:translate(-50%,0)}

/* ═══ Full-page views (product page / checkout page / wishlist / tracking / info pages) ═══ */
.sf-paged .sf-hero,.sf-paged .sf-main{display:none}
.sf-view-title{margin:0 0 6px;font-size:clamp(24px,3vw,32px)}
.sf-view.kind-page .sf-block{margin:0 auto}
.sf-view.kind-page .sf-about-block,.sf-view.kind-page .sf-faq,.sf-view.kind-page .sf-contact{max-width:960px}
/* Help centre: info pages with a side menu */
.sf-info{display:grid;grid-template-columns:250px minmax(0,1fr);gap:24px;align-items:start}
.sf-info-nav{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:8px;position:sticky;top:96px;display:flex;flex-direction:column}
.sf-info-nav-title{font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);padding:8px 10px 6px}
.sf-info-nav a{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:calc(var(--radius) * .6);color:var(--text);text-decoration:none;font-size:14px}
.sf-info-nav a i{width:18px;text-align:center;color:var(--muted)}
.sf-info-nav a:hover{background:var(--bg)}
.sf-info-nav a.on{background:color-mix(in srgb,var(--accent) 10%,transparent);color:var(--accent);font-weight:650}
.sf-info-nav a.on i{color:var(--accent)}
.sf-info-nav .sf-info-wa{margin-top:6px;background:#25d366;color:#fff;justify-content:center;font-weight:700}
.sf-info-nav .sf-info-wa i{color:#fff}
.sf-view.kind-page .sf-info-body>.sf-block{margin:0;max-width:none}
.sf-info-body .sf-doc{padding:28px 32px}
/* Help pages layout: Top tabs (ip-tabs) and Page only (ip-plain) */
.sf-info.ip-tabs,.sf-info.ip-plain{grid-template-columns:minmax(0,1fr)}
.sf-info.ip-tabs .sf-info-nav{position:static;flex-direction:row;align-items:center;gap:4px;overflow-x:auto;scrollbar-width:none;padding:6px}
.sf-info.ip-tabs .sf-info-nav::-webkit-scrollbar{display:none}
.sf-info.ip-tabs .sf-info-nav-title{display:none}
.sf-info.ip-tabs .sf-info-nav a{white-space:nowrap;flex-shrink:0;padding:8px 12px}
.sf-info.ip-tabs .sf-info-nav .sf-info-wa{margin:0 0 0 auto}
.sf-info.ip-plain{max-width:980px;margin:0 auto}

/* ═══ Contact us page (Website Design → Contact page, ct-*) ═══ */
.sf-cpage{display:flex;flex-direction:column;gap:20px}
.sf-cpage-head h1{margin:0 0 6px}
.sf-cpage-intro{margin:0;color:var(--muted);max-width:680px;line-height:1.6}
.sf-csub{margin:0 0 6px;font-size:20px}
.sf-cpage-cols{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px;align-items:start}
.sf-cpage-cols.one{grid-template-columns:minmax(0,1fr)}
.sf-cpage-side{display:flex;flex-direction:column;gap:16px;min-width:0}
.sf-cmap{border-radius:var(--radius);overflow:hidden;border:1px solid var(--border);background:var(--card);min-height:320px;height:100%}
.sf-cmap iframe{display:block;width:100%;height:100%;min-height:320px;border:0}
.sf-cmap.sm,.sf-cmap.sm iframe{min-height:190px;height:190px;border-radius:0;border:0}
.sf-cform-wrap{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:22px;min-width:0}
.sf-cform{margin:0}
.sf-cform-intro{margin:-2px 0 4px;font-size:14px}
.sf-cform-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.sf-cf{min-width:0}
.sf-cf.full{grid-column:1/-1}
.sf-cf-err{display:block;color:var(--danger);font-size:12px;min-height:0}
.sf-cf-err:empty{display:none}
.sf-cf.bad input,.sf-cf.bad textarea,.sf-cf.bad select{border-color:var(--danger)}
.sf-cform textarea{resize:vertical;min-height:110px}
.sf-hp{position:absolute!important;left:-9999px!important;width:1px;height:1px;overflow:hidden}
.sf-cform-msg{margin-top:2px}
.sf-cform-done{text-align:center;padding:26px 10px}
.sf-cform-done>i{font-size:46px;color:var(--ok)}
.sf-cform-done p{font-size:15px;margin:12px auto 10px;max-width:420px}
.sf-link-btn{border:0;background:none;color:var(--accent);font:inherit;font-weight:650;cursor:pointer;padding:4px}
.sf-cbranch-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:14px;margin-top:10px}
.sf-cbranches.with-maps .sf-cbranch-grid{margin-top:0}
.sf-cbranch{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;display:flex;flex-direction:column}
.sf-cbranch-in{padding:16px;display:flex;flex-direction:column;gap:6px;font-size:14px}
.sf-cbranch h3{margin:0 0 2px;font-size:16px;display:flex;gap:8px;align-items:center}
.sf-cbranch h3 i{color:var(--accent);font-size:14px}
.sf-cbranch p{margin:0;display:flex;gap:8px;color:var(--muted);word-break:break-word}
.sf-cbranch p i{width:16px;text-align:center;margin-top:4px;font-size:12px;color:var(--accent)}
.sf-cbranch p a{color:var(--text);text-decoration:none}
.sf-cbranch-go{margin-top:4px;font-size:13px;font-weight:650;text-decoration:none}
.sf-cline{display:flex;flex-wrap:wrap;justify-content:center;gap:8px 20px;font-size:14px;color:var(--muted)}
.sf-cline a,.sf-cline span{color:inherit;text-decoration:none;display:inline-flex;gap:7px;align-items:baseline}
.sf-cline i{color:var(--accent)}
/* Side by side: details stack beside the form */
.sf-cpage.v-split .sf-contact-grid{grid-template-columns:minmax(0,1fr)}
.sf-cpage.v-split .sf-cmap,.sf-cpage.v-split .sf-cmap iframe{min-height:240px;height:240px}
.sf-cpage.v-split .sf-cbranch-grid{grid-template-columns:minmax(0,1fr)}
/* Big map: map band across the top, the form card overlapping it */
.sf-cpage.v-map .sf-cpage-hero .sf-cmap,.sf-cpage.v-map .sf-cpage-hero .sf-cmap iframe{min-height:380px;height:380px}
.sf-cpage.v-map .sf-cpage-hero+.sf-cpage-head{margin-top:-120px;position:relative;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:22px 24px;max-width:620px;margin-left:24px;box-shadow:0 18px 40px rgba(15,23,42,.14)}
.sf-cpage.v-map .sf-cpage-cols{grid-template-columns:minmax(0,1.3fr) minmax(0,1fr)}
.sf-cpage.v-map .sf-cpage-side .sf-contact-grid{grid-template-columns:minmax(0,1fr)}
/* Simple form: narrow and centred */
.sf-cpage.v-minimal{max-width:680px;margin:0 auto;text-align:center}
.sf-cpage.v-minimal .sf-cpage-intro{margin:0 auto}
.sf-cpage.v-minimal .sf-cform-wrap{text-align:left}
.sf-cpage.v-minimal .sf-cbranches{text-align:left}
.sf-cpage.v-minimal .sf-cmap,.sf-cpage.v-minimal .sf-cmap iframe{min-height:240px;height:240px}
/* Branches: branch cards with a map each */
.sf-cpage.v-branches .sf-cbranch-grid{grid-template-columns:repeat(auto-fill,minmax(280px,1fr))}
.sf-cpage.v-branches>.sf-cmap,.sf-cpage.v-branches>.sf-cmap iframe{min-height:300px;height:300px}
.sf-cpage.v-branches .sf-cpage-side .sf-contact-grid{grid-template-columns:minmax(0,1fr)}

/* ═══ About us page (ab-*) ═══ */
.sf-about-logo{display:none}
.ab-banner .sf-view .sf-about-block.has-img{grid-template-columns:minmax(0,1fr);padding:0;overflow:hidden;gap:0}
.ab-banner .sf-view .sf-about-block .sf-about-img{aspect-ratio:21/8;border-radius:0}
.ab-banner .sf-view .sf-about-block .sf-about-txt{padding:26px 30px 30px}
.ab-centered .sf-view .sf-about-block{grid-template-columns:minmax(0,1fr);text-align:center;padding:40px 28px}
.ab-centered .sf-view .sf-about-img{display:none}
.ab-centered .sf-view .sf-about-txt{max-width:680px;margin:0 auto}
.ab-centered .sf-view .sf-about-logo{display:block;width:76px;height:76px;border-radius:18px;object-fit:cover;margin:0 auto 14px}
.ab-centered .sf-view .sf-about-txt .sf-about-body{font-size:16px;line-height:1.85}
.ab-centered .sf-view .sf-about-body ul,.ab-centered .sf-view .sf-about-body ol{display:inline-block;text-align:left}

/* ═══ FAQ page (fq-*) ═══ */
.fq-columns .sf-view .sf-faq{max-width:none;column-count:2;column-gap:14px}
.fq-columns .sf-view .sf-faq>h1{column-span:all;margin-bottom:14px}
.fq-columns .sf-view .sf-faq .sf-qa{break-inside:avoid;display:inline-block;width:100%}
.fq-cards .sf-view .sf-faq{max-width:none;display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px;align-items:start}
.fq-cards .sf-view .sf-faq>h1{grid-column:1/-1;margin-bottom:4px}
.fq-cards .sf-view .sf-faq .sf-qa{margin:0;height:100%}
.fq-cards .sf-view .sf-faq .sf-qa summary{cursor:default;pointer-events:none}
.fq-cards .sf-view .sf-faq .sf-qa summary i{display:none}
/* Product page: shipping / returns text, checkout agreement */
.sf-pd-policy{margin:0 0 8px}
.sf-pd-policy .sf-rich{padding:0 16px 14px;font-size:14px}
.sf-pd-policy-links{margin:12px 0 0;font-size:13px}
.sf-agree{margin:2px 0 0;font-size:12px;color:var(--muted);text-align:center}
/* Order tracking */
.sf-track{max-width:720px;margin:0 auto}
.sf-track-form{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:20px}
.sf-track-card{margin-top:18px;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:20px}
.sf-track-head{display:flex;justify-content:space-between;gap:10px;margin-bottom:14px;color:var(--muted);font-size:14px}
.sf-track-head b{color:var(--text);font-size:16px}
.sf-steps{list-style:none;margin:0 0 16px;padding:0;display:grid;grid-template-columns:repeat(5,1fr);gap:6px;text-align:center;font-size:12px;color:var(--muted)}
.sf-steps li{display:flex;flex-direction:column;align-items:center;gap:6px;position:relative}
.sf-steps li i{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;background:var(--bg);border:2px solid var(--border);font-size:14px;position:relative;z-index:1}
.sf-steps li::before{content:'';position:absolute;top:19px;right:50%;width:100%;height:2px;background:var(--border)}
.sf-steps li:first-child::before{display:none}
.sf-steps li.done{color:var(--text);font-weight:600}
.sf-steps li.done i{background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
.sf-steps li.done::before{background:var(--accent)}
.sf-steps li.now i{box-shadow:0 0 0 4px color-mix(in srgb,var(--accent) 25%,transparent)}
.sf-track-items{border-top:1px solid var(--border);padding-top:10px}
.sf-view{max-width:1180px;margin:0 auto;padding:22px 16px 60px;min-height:60vh}
.sf-back{display:inline-flex;align-items:center;gap:8px;color:var(--muted);text-decoration:none;font-size:14px;margin-bottom:18px}
.sf-back:hover{color:var(--accent)}

/* Breadcrumb */
.sf-crumbs{display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:13px;color:var(--muted);margin-bottom:16px}
.sf-crumbs a{color:var(--muted);text-decoration:none}
.sf-crumbs a:hover{color:var(--accent)}
.sf-crumbs>i{font-size:9px;opacity:.7}
.sf-crumbs span{color:var(--text);font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:60vw}

/* ═══ Shop page ═══ */
.sf-shop-page{display:grid;grid-template-columns:250px minmax(0,1fr);gap:24px;align-items:start}
.sf-filters{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:6px 16px 16px;position:sticky;top:96px;max-height:calc(100vh - 110px);overflow-y:auto}
.sf-filters-head{display:none;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)}
.sf-fgroup{padding:12px 0;border-bottom:1px solid var(--border)}
.sf-fgroup:last-of-type{border-bottom:0}
.sf-fgroup h4{margin:0 0 8px;font-size:13px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted)}
.sf-fcat{display:flex;justify-content:space-between;gap:8px;padding:6px 8px;margin:0 -8px;border-radius:8px;color:var(--text);text-decoration:none;font-size:14px}
.sf-fcat em{font-style:normal;color:var(--muted);font-size:12px}
.sf-fcat.sub{padding-left:22px;font-size:13px}
.sf-fcat:hover{background:var(--bg)}
.sf-fcat.on{color:var(--accent);font-weight:700;background:color-mix(in srgb,var(--accent) 9%,transparent)}
.sf-fgroup .sf-chk{padding:4px 0;font-size:14px}
.sf-fscroll{max-height:220px;overflow-y:auto}
.sf-price-f{display:flex;align-items:center;gap:6px}
.sf-price-f input{width:100%;min-width:0;padding:7px 8px;border:1px solid var(--border);border-radius:calc(var(--btn-radius) - 2px);background:var(--bg);color:var(--text);font:inherit;font-size:13px}
.sf-price-f button{flex-shrink:0;width:34px;height:34px;border:0;border-radius:calc(var(--btn-radius) - 2px);background:var(--accent);color:var(--on-accent);cursor:pointer}
.sf-fclear{width:100%;justify-content:center;margin-top:12px}
.sf-shop-head{display:flex;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:10px}
.sf-shop-head h1{margin:0;font-size:clamp(20px,2.6vw,26px)}
.sf-shop-page .sf-toolbar{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:8px 10px;gap:10px}
.sf-toolbar .sf-filters-btn{display:none}
.sf-chips{display:flex;gap:6px;flex-wrap:wrap;margin-right:auto;min-width:0}
.sf-chip{border:1px solid color-mix(in srgb,var(--accent) 40%,var(--border));background:color-mix(in srgb,var(--accent) 8%,transparent);color:var(--text);border-radius:999px;padding:4px 10px;font:inherit;font-size:12px;cursor:pointer}
.sf-chip i{font-size:10px;margin-left:4px;color:var(--muted)}
.sf-sort-l{display:flex;align-items:center;gap:6px;color:var(--muted);white-space:nowrap}
.sf-viewtog{display:flex;border:1px solid var(--border);border-radius:var(--btn-radius);overflow:hidden}
.sf-viewtog button{border:0;background:transparent;color:var(--muted);width:34px;height:32px;cursor:pointer}
.sf-viewtog button.on{background:var(--accent);color:var(--on-accent)}
.sf-shop-grid{grid-template-columns:repeat(auto-fill,minmax(190px,1fr))}
.sf-empty-ic{font-size:34px;opacity:.4;margin-bottom:8px}
.sf-pager{display:flex;justify-content:center;align-items:center;gap:6px;margin-top:26px;flex-wrap:wrap}
.sf-pager button{min-width:38px;height:38px;padding:0 10px;border:1px solid var(--border);background:var(--card);color:var(--text);border-radius:var(--btn-radius);font:inherit;font-weight:600;cursor:pointer}
.sf-pager button.on{background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
.sf-pager button:disabled{opacity:.4;cursor:default}
.sf-pager span{color:var(--muted)}
.sf-view.kind-shop .sf-cats{margin-bottom:10px}
.sf-view.kind-shop .sf-cats a{text-decoration:none}
/* Filters on top: no side column, filters open in a panel */
.sp-top .sf-shop-page{grid-template-columns:1fr}
.sp-top .sf-toolbar .sf-filters-btn{display:inline-flex}
/* Filters panel (filters-on-top, and every phone) */
.sf-filters-on .sf-menu-bg{display:block}
@media (min-width:901px){
  .sp-top .sf-filters{position:fixed;top:0;left:0;bottom:0;max-height:none;width:min(320px,88%);z-index:43;border-radius:0;transform:translateX(-100%);transition:transform .2s}
  .sp-top.sf-filters-on .sf-filters{transform:none}
  .sp-top .sf-filters-head{display:flex}
}

/* ═══ Product page ═══ */
/* Side by side (base): photos left, details right, delivery box under the details */
.sf-pd{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);grid-template-areas:"g i" "g s";gap:18px 40px;align-items:start}
.sf-pd-gallery{grid-area:g;position:sticky;top:96px}
.sf-pd-info{grid-area:i;min-width:0}
.sf-pd-side{grid-area:s;display:grid;gap:12px}
.sf-pd-img{aspect-ratio:1/1;border-radius:var(--radius);overflow:hidden;background:var(--card);border:1px solid var(--border);display:grid;place-items:center;color:var(--muted);font-size:54px;position:relative}
.sf-pd-img img{width:100%;height:100%;object-fit:contain;background:#fff}
.sf-pd-off{position:absolute;top:12px;left:12px;font-size:13px;padding:4px 10px}
.sf-pd-thumbs{display:flex;gap:8px;margin-top:10px;overflow-x:auto;padding-bottom:2px}
.sf-pd-thumbs button{flex:0 0 64px;height:64px;border:2px solid var(--border);border-radius:calc(var(--radius) * .6);padding:0;background:#fff;cursor:pointer;overflow:hidden}
.sf-pd-thumbs button.on,.sf-pd-thumbs button:hover{border-color:var(--accent)}
.sf-pd-thumbs img{width:100%;height:100%;object-fit:cover}
.sf-pd-info h1{margin:4px 0 8px;font-size:clamp(22px,3vw,32px);line-height:1.2;letter-spacing:-.01em}
.sf-pd-meta{display:flex;flex-wrap:wrap;gap:8px;font-size:13px;color:var(--muted);margin-bottom:12px}
.sf-pd-meta a{font-weight:600;text-decoration:none}
.sf-pd-tag{display:inline-block;background:var(--accent);color:var(--on-accent);font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px}
.sf-pd-pricebox{background:color-mix(in srgb,var(--accent) 6%,var(--card));border:1px solid color-mix(in srgb,var(--accent) 18%,var(--border));border-radius:var(--radius);padding:14px 16px}
.sf-pd-price{font-size:28px;color:var(--accent)}
.sf-pd-was{font-size:14px;color:var(--muted);margin-top:2px}
.sf-off{font-style:normal;color:var(--danger);font-weight:700;font-size:12px;margin-left:6px}
.sf-pd-stock{font-size:13px;font-weight:600;margin:12px 0}
.sf-pd-stock.ok{color:var(--ok)}.sf-pd-stock.no{color:var(--danger)}
/* Product options (Size, Color...) of a product with variants */
.sf-opts{display:flex;flex-direction:column;gap:16px;margin:16px 0 4px;padding-top:14px;border-top:1px solid var(--border)}
.sf-opt-h{font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);margin-bottom:8px}
.sf-opt-h b{color:var(--text);font-weight:600;margin-left:6px}
.sf-opt-vals{display:flex;flex-wrap:wrap;gap:8px}
.sf-opt-v{min-width:46px;height:40px;padding:0 14px;border:1px solid var(--border);background:var(--card);color:var(--text);border-radius:var(--btn-radius);font:inherit;font-size:14px;font-weight:600;cursor:pointer;position:relative;overflow:hidden;transition:border-color .15s,background .15s}
.sf-opt-v:hover{border-color:var(--text)}
.sf-opt-v.on{border-color:var(--accent);background:var(--accent);color:var(--on-accent)}
.sf-opt-v.img{width:56px;height:56px;min-width:0;padding:2px;background:var(--card)}
.sf-opt-v.img img{width:100%;height:100%;object-fit:cover;border-radius:calc(var(--btn-radius) - 3px);display:block}
.sf-opt-v.img.on{background:var(--card);box-shadow:0 0 0 2px var(--accent)}
.sf-opt-v.out{color:var(--muted);text-decoration:line-through}
.sf-opt-v.out.img img{opacity:.4}
.sf-opt-v.na{opacity:.45}
.sf-opt-v.on.out{color:var(--on-accent)}
.sf-pd-short{white-space:pre-line;color:var(--muted);margin:0 0 16px;font-size:14px;line-height:1.6}
.sf-pd-buy{display:flex;gap:10px;align-items:stretch;flex-wrap:wrap;padding-top:16px;border-top:1px solid var(--border)}
.sf-pd-buy .sf-primary{margin:0;flex:1;min-width:140px}
.sf-pd-buy .sf-buy-now{background:color-mix(in srgb,var(--accent) 14%,var(--card));color:var(--accent);border:1px solid var(--accent)}
.sf-pd-box{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:14px 16px;display:grid;gap:12px;font-size:13px}
.sf-pd-perk{display:flex;gap:12px;align-items:flex-start}
.sf-pd-perk>i{width:20px;text-align:center;color:var(--accent);font-size:16px;margin-top:2px}
.sf-pd-perk b{display:block;font-size:13px}
.sf-pd-perk small{display:block;color:var(--muted)}
.sf-pd-seller small{color:var(--muted);text-transform:uppercase;letter-spacing:.06em;font-size:11px}
.sf-pd-seller b{font-size:15px;margin-top:-8px}
.sf-pd-seller-links{display:flex;gap:6px;flex-wrap:wrap}
.sf-pd-seller-links a{flex:1;text-align:center;border:1px solid var(--border);border-radius:var(--btn-radius);padding:7px 8px;text-decoration:none;font-weight:600;white-space:nowrap}
.sf-pd-seller-links a:hover{border-color:var(--accent)}
.sf-pd-tabs{margin-top:36px;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden}
.sf-tabs{display:flex;border-bottom:1px solid var(--border);overflow-x:auto}
.sf-tabs button{border:0;background:transparent;color:var(--muted);font:inherit;font-weight:650;font-size:14px;padding:14px 20px;cursor:pointer;border-bottom:3px solid transparent;white-space:nowrap}
.sf-tabs button.on{color:var(--text);border-bottom-color:var(--accent)}
.sf-tab-panel{display:none;padding:20px;line-height:1.7;font-size:15px}
.sf-tab-panel.on{display:block}
.sf-tab-panel>p{margin:0 0 10px}
.sf-specs{border-collapse:collapse;width:100%;max-width:720px;font-size:14px}
.sf-specs th,.sf-specs td{text-align:left;padding:10px 12px;border-bottom:1px solid var(--border)}
.sf-specs th{width:180px;color:var(--muted);font-weight:600;background:var(--bg)}
.sf-pd-perks-wide{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px;margin-bottom:12px;font-size:14px}
/* Full details: photos | details | delivery box */
.pd-full .sf-pd{grid-template-columns:minmax(0,1fr) minmax(0,1.1fr) minmax(220px,.62fr);grid-template-areas:"g i s";gap:28px}
.pd-full .sf-pd-side{position:sticky;top:96px}
.sf-pd-tags{display:flex;gap:6px;flex-wrap:wrap}
.sf-pd-tag.sale{background:var(--danger)}
.sf-pd-wa{width:100%;margin-top:10px}
.sf-pd-actions{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:14px;font-size:13px;color:var(--muted)}
.sf-ghost{border:1px solid var(--border);background:transparent;color:var(--text);border-radius:var(--btn-radius);padding:7px 12px;font:inherit;font-size:13px;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
.sf-ghost.on i{color:#e11d48}
.sf-share{display:flex;align-items:center;gap:4px}
.sf-share a,.sf-share button{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;border:1px solid var(--border);background:transparent;color:var(--text);text-decoration:none;cursor:pointer;font-size:14px}
.sf-share a:hover,.sf-share button:hover{border-color:var(--accent);color:var(--accent)}
.sf-related{margin-top:48px}
.sf-related h3{margin:0 0 14px;font-size:20px}
.sf-modal .sf-related{margin-top:28px}
.sf-free-bar{height:6px;border-radius:99px;background:var(--border);overflow:hidden;margin:8px 0 4px}
.sf-free-bar span{display:block;height:100%;background:var(--accent)}
/* Stacked */
.pd-stacked .sf-view.kind-product{max-width:860px}
.pd-stacked .sf-pd{grid-template-columns:1fr;grid-template-areas:"g" "i" "s";gap:22px}
.pd-stacked .sf-pd-gallery{position:static}
.pd-stacked .sf-pd-info{text-align:center}
.pd-stacked .sf-pd-meta,.pd-stacked .sf-pd-tags,.pd-stacked .sf-pd-thumbs{justify-content:center}
.pd-stacked .sf-pd-img{aspect-ratio:4/3}
.pd-stacked .sf-pd-buy{justify-content:center}
.pd-stacked .sf-pd-buy .sf-primary{flex:0 1 220px}
.pd-stacked .sf-pd-side{grid-template-columns:1fr 1fr}
/* Popup (quick view) */
.sf-modal .sf-pd{gap:18px 26px;grid-template-columns:minmax(0,1fr) minmax(0,1fr);grid-template-areas:"g i" "g s"}
.sf-modal .sf-pd-gallery{position:static}
.sf-modal .sf-pd-info{text-align:left}
.sf-modal .sf-pd-info h1{font-size:24px}
.sf-modal .sf-pd-seller{display:none}
.sf-modal .sf-pd-tabs{margin-top:22px}

/* ═══ Checkout ═══ */
.sf-co{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:28px;align-items:start}
.sf-co-main h2{margin:0 0 2px;font-size:26px}
.sf-co-sub{margin:0 0 6px;color:var(--muted);font-size:14px}
.sf-co-main .sf-form{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:20px}
.sf-co-sum{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:18px;position:sticky;top:90px}
.sf-co-sum h3{margin:0 0 6px;font-size:16px}
.sf-co .sf-done{grid-column:1/-1}
.sf-modal .sf-co-sum{position:static}
.sf-modal .sf-co-main .sf-form{border:0;padding:0;background:transparent}
.sf-form-2{display:grid;grid-template-columns:1fr 1fr;gap:10px}

/* ═══ Popup (quick view + popup checkout) ═══ */
.sf-modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.5);display:none;z-index:50}
.sf-modal{position:fixed;left:50%;top:50%;transform:translate(-50%,-48%) scale(.98);width:min(920px,calc(100% - 24px));max-height:calc(100vh - 40px);overflow-y:auto;background:var(--card);border-radius:var(--radius);z-index:51;padding:26px;opacity:0;pointer-events:none;transition:opacity .15s,transform .15s;box-shadow:0 24px 70px rgba(0,0,0,.35)}
.sf-modal.kind-checkout{width:min(1020px,calc(100% - 24px))}
.sf-modal-on .sf-modal-bg{display:block}
.sf-modal-on .sf-modal{opacity:1;pointer-events:auto;transform:translate(-50%,-50%)}
.sf-modal-x{position:absolute;top:10px;right:12px;z-index:1}

/* ═══ Footer ═══ */
.sf-foot{border-top:1px solid var(--border);color:var(--muted);font-size:13px;text-align:center;padding:22px 16px}
.sf-foot a{color:var(--muted)}
.sf-foot-social{display:flex;gap:12px;justify-content:center;font-size:16px;margin-bottom:6px}
.sf-foot-social:empty{display:none}
.sf-foot-links{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 18px;margin-bottom:10px}
.sf-foot-links a{text-decoration:none}
.sf-foot-links a:hover{color:var(--accent)}
.ft-minimal .sf-foot-links{display:none}
.sf-paged~.sf-foot,.sf-view:not([hidden])~.sf-foot{margin-top:0}
/* Minimal: one thin line */
.ft-minimal .sf-foot{display:flex;flex-direction:row-reverse;justify-content:space-between;align-items:center;max-width:1180px;margin:0 auto;padding:16px;font-size:12px}
.ft-minimal .sf-foot-social{margin:0;font-size:14px}
/* Columns / dark */
.sf-foot-cols{text-align:left;padding:0;background:var(--card)}
.sf-foot-in{max-width:1180px;margin:0 auto;padding:40px 16px 28px;display:grid;grid-template-columns:1.6fr 1fr 1fr 1.3fr;gap:30px}
.sf-foot-in h4{margin:0 0 12px;color:var(--text);font-size:14px}
.sf-foot-in p{margin:10px 0 14px;line-height:1.6}
.sf-foot-in>div>div{margin-bottom:8px}
.sf-foot-in>div>a{display:block;margin-bottom:8px;text-decoration:none}
.sf-foot-in a{text-decoration:none}
.sf-foot-in a:hover{color:var(--accent)}
.sf-foot-cols .sf-brand{color:var(--text);font-size:16px}
.sf-foot-cols .sf-foot-social{justify-content:flex-start;margin-top:12px}
.sf-foot-cols .sf-foot-social a{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;border:1px solid var(--border)}
.sf-foot-copy{border-top:1px solid var(--border);padding:14px 16px;text-align:center;font-size:12px}
.ft-dark .sf-foot{background:#0b0b12;color:#a1a1b5;border-top:3px solid var(--accent)}
.ft-dark .sf-foot a,.ft-dark .sf-foot-in h4,.ft-dark .sf-foot-cols .sf-brand{color:#fff}
.ft-dark .sf-foot-copy,.ft-dark .sf-foot-cols .sf-foot-social a{border-color:#2a2a38}
/* Brand: columns on the brand colour */
.ft-brand .sf-foot{background:var(--accent);color:var(--on-accent);border-top:0}
.ft-brand .sf-foot a,.ft-brand .sf-foot-in h4,.ft-brand .sf-foot-cols .sf-brand{color:var(--on-accent)}
.ft-brand .sf-foot-in a:hover{color:var(--on-accent);text-decoration:underline}
.ft-brand .sf-foot-copy,.ft-brand .sf-foot-cols .sf-foot-social a{border-color:rgba(255,255,255,.25)}

/* ═══ Cart drawer + shared checkout bits ═══ */
.sf-drawer-bg{position:fixed;inset:0;background:rgba(15,15,20,.5);display:none;z-index:40;backdrop-filter:blur(2px)}
.sf-drawer{position:fixed;top:0;right:0;height:100%;width:min(430px,100%);background:var(--card);color:var(--text);z-index:41;transform:translateX(100%);transition:transform .25s cubic-bezier(.2,.8,.2,1);display:flex;flex-direction:column;box-shadow:-18px 0 50px rgba(0,0,0,.18)}
.sf-open .sf-drawer-bg{display:block}.sf-open .sf-drawer{transform:none}
.sf-drawer-head{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:16px 18px;border-bottom:1px solid var(--border);font-weight:750;font-size:17px}
.sf-drawer-ttl{display:flex;align-items:center;gap:8px;min-width:0}
.sf-drawer-ttl>i{color:var(--accent);font-size:16px}
.sf-drawer-ttl small{color:var(--muted);font-weight:500;font-size:13px}
.sf-x{border:0;background:transparent;color:var(--muted);font-size:22px;cursor:pointer;line-height:1}
.sf-drawer-head .sf-x{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;flex-shrink:0}
.sf-drawer-head .sf-x:hover{background:color-mix(in srgb,var(--text) 8%,transparent);color:var(--text)}
.sf-drawer-body{flex:1;overflow-y:auto;padding:4px 18px 18px}
.sf-drawer-foot{border-top:1px solid var(--border);padding:14px 18px 16px;display:grid;gap:6px;background:var(--card);box-shadow:0 -8px 20px rgba(0,0,0,.04)}
.sf-drawer-foot[hidden]{display:none}
.sf-drawer-foot .sf-foot-sub{font-size:16px;padding:0}
.sf-foot-note{margin:0 0 4px;font-size:12.5px;color:var(--muted)}
.sf-drawer-foot .sf-primary{width:100%;justify-content:center;padding:14px;font-size:15px}
.sf-drawer-links{display:flex;justify-content:space-between;align-items:center;font-size:13px;margin-top:2px}
.sf-drawer-links a,.sf-drawer-links button{color:var(--text);font:inherit;font-size:13px;font-weight:600;text-decoration:underline;text-underline-offset:3px;background:none;border:0;cursor:pointer;padding:4px 0}
.sf-drawer-links button{color:var(--muted);font-weight:500}
/* Cart lines */
.sf-lines{display:grid}
.sf-line{display:grid;grid-template-columns:72px minmax(0,1fr) auto;gap:12px;align-items:start;padding:14px 0;border-bottom:1px solid var(--border)}
.sf-line:last-child{border-bottom:0}
.sf-line-img{width:72px;height:72px;border-radius:calc(var(--radius) * .6);background:color-mix(in srgb,var(--text) 5%,var(--card));border:1px solid var(--border);overflow:hidden;display:grid;place-items:center;color:var(--muted);flex-shrink:0}
.sf-line-img img{width:100%;height:100%;object-fit:cover}
.sf-line-info{min-width:0;display:grid;gap:3px}
.sf-line-name{font-size:14px;font-weight:600;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.sf-line-name a{color:inherit;text-decoration:none}
.sf-line-name a:hover{color:var(--accent)}
.sf-line-unit{font-size:12.5px;color:var(--muted)}
.sf-line-unit s{margin-left:2px}
.sf-line-ctl{display:flex;align-items:center;gap:12px;margin-top:6px}
.sf-line-rm{border:0;background:none;color:var(--muted);font:inherit;font-size:12px;cursor:pointer;padding:4px 0;display:inline-flex;align-items:center;gap:5px}
.sf-line-rm:hover{color:var(--danger)}
.sf-line-total{font-size:14px;font-weight:750;white-space:nowrap;padding-top:1px}
.sf-qty{display:inline-flex;align-items:center;border:1px solid var(--border);border-radius:999px;background:var(--card)}
.sf-qty button{border:0;background:transparent;color:var(--text);width:30px;height:30px;cursor:pointer;border-radius:50%;font-size:11px;display:grid;place-items:center}
.sf-qty button:hover:not(:disabled){background:color-mix(in srgb,var(--accent) 12%,transparent);color:var(--accent)}
.sf-qty button:disabled{opacity:.35;cursor:default}
.sf-qty span{min-width:24px;text-align:center;font-size:13px;font-weight:700}
.sf-qty-lg{border-radius:var(--btn-radius)}
.sf-qty-lg button{width:40px;height:100%;min-height:44px;font-size:14px;border-radius:var(--btn-radius)}
.sf-qty-lg span{min-width:30px;font-size:15px;font-weight:700}
/* Free delivery progress */
.sf-free{margin:14px 0 4px;padding:11px 13px;border-radius:calc(var(--radius) * .6);background:color-mix(in srgb,var(--accent) 8%,var(--card));font-size:13px}
.sf-free-txt i{color:var(--accent);margin-right:4px}
.sf-free.done{background:color-mix(in srgb,#16a34a 10%,var(--card))}
.sf-free.done i{color:#16a34a}
.sf-free.done .sf-free-bar span{background:#16a34a}
.sf-free .sf-free-bar{margin:8px 0 0;background:color-mix(in srgb,var(--text) 10%,transparent)}
.sf-totals{margin-top:12px;display:grid}
.sf-sum{display:flex;justify-content:space-between;gap:10px;font-size:14px;padding:4px 0}
.sf-sum.total{font-weight:800;font-size:17px;border-top:1px solid var(--border);margin-top:6px;padding-top:12px}
.sf-saved{color:#16a34a;font-weight:600}
/* Empty cart */
.sf-cart-empty{text-align:center;padding:56px 16px;display:grid;justify-items:center;gap:4px}
.sf-cart-empty-ic{width:84px;height:84px;border-radius:50%;display:grid;place-items:center;font-size:32px;color:var(--accent);background:color-mix(in srgb,var(--accent) 10%,var(--card));margin-bottom:10px}
.sf-cart-empty h3{margin:0;font-size:19px}
.sf-cart-empty p{margin:0 0 14px;color:var(--muted);font-size:14px}
.sf-cart-empty .sf-primary{width:auto;padding:12px 26px;text-decoration:none}
/* Mini cart: a dropdown under the cart button */
.cart-mini .sf-drawer-bg{background:transparent;backdrop-filter:none}
.cart-mini .sf-drawer{top:76px;right:max(12px,calc((100vw - 1180px)/2 + 8px));height:auto;max-height:min(620px,calc(100vh - 96px));width:min(380px,calc(100% - 24px));border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 22px 60px rgba(0,0,0,.22);transform:translateY(-8px);opacity:0;pointer-events:none;transition:opacity .16s,transform .16s}
.cart-mini.sf-open .sf-drawer{transform:none;opacity:1;pointer-events:auto}
.cart-mini .sf-drawer::before{content:'';position:absolute;top:-7px;right:34px;width:12px;height:12px;background:var(--card);border-left:1px solid var(--border);border-top:1px solid var(--border);transform:rotate(45deg)}
.cart-mini .sf-drawer-head{padding:12px 16px;font-size:15px}
.cart-mini .sf-drawer-body{padding:0 16px 12px}
.cart-mini .sf-line{grid-template-columns:52px minmax(0,1fr) auto;padding:10px 0}
.cart-mini .sf-line-img{width:52px;height:52px}
.cart-mini .sf-line-rm span{display:none}
.cart-mini .sf-line-info{grid-column:2/4;grid-row:1}
.cart-mini .sf-line-total{grid-column:3;grid-row:1;align-self:end;padding-bottom:7px}
.cart-mini .sf-cart-empty{padding:30px 12px}
.cart-mini .sf-drawer-foot{padding:12px 16px 14px;border-radius:0 0 var(--radius) var(--radius)}
/* Popup cart: a centred window */
.cart-popup .sf-drawer{top:50%;left:50%;right:auto;height:auto;max-height:min(720px,calc(100vh - 40px));width:min(560px,calc(100% - 24px));border-radius:var(--radius);transform:translate(-50%,-46%) scale(.97);opacity:0;pointer-events:none;transition:opacity .18s,transform .18s;box-shadow:0 30px 80px rgba(0,0,0,.35)}
.cart-popup.sf-open .sf-drawer{transform:translate(-50%,-50%);opacity:1;pointer-events:auto}
.cart-popup .sf-drawer-head{justify-content:center;position:relative;font-size:18px}
.cart-popup .sf-drawer-head .sf-x{position:absolute;right:12px}
.cart-popup .sf-drawer-foot{border-radius:0 0 var(--radius) var(--radius);grid-template-columns:1fr 1fr;align-items:center}
.cart-popup .sf-drawer-foot>*{grid-column:1/-1}
/* Cart page (#cart) */
.sf-view.kind-cart{max-width:1180px}
.sf-cartpg-head{display:flex;align-items:baseline;gap:12px;margin-bottom:16px}
.sf-cartpg-head .sf-view-title{margin:0}
.sf-cartpg{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:26px;align-items:start}
.sf-cartpg-main{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:6px 22px 18px}
.sf-cartpg-main .sf-free{margin-top:16px}
.sf-cartpg-cols{display:flex;justify-content:space-between;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);padding:16px 0 10px;border-bottom:1px solid var(--border)}
.sf-cartpg .sf-line{grid-template-columns:96px minmax(0,1fr) auto;gap:16px;padding:18px 0}
.sf-cartpg .sf-line:last-child{border-bottom:1px solid var(--border)}
.sf-cartpg .sf-line-img{width:96px;height:96px}
.sf-cartpg .sf-line-name{font-size:15.5px}
.sf-cartpg .sf-line-total{font-size:16px}
.sf-cartpg-actions{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:16px}
.sf-cartpg-actions .sf-ghost{text-decoration:none;padding:9px 14px}
.sf-ghost-danger:hover{color:var(--danger);border-color:var(--danger)}
.sf-cartpg-sum{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:20px;position:sticky;top:90px;display:grid;gap:10px}
.sf-cartpg-sum h3{margin:0;font-size:18px}
.sf-cartpg-sum .sf-totals{margin:0}
.sf-cartpg-sum .sf-primary{width:100%;justify-content:center;padding:14px;font-size:15px}
.sf-cartpg-sum .sf-wa-btn{width:100%;justify-content:center}
.sf-cartpg-trust{list-style:none;margin:6px 0 0;padding:12px 0 0;border-top:1px dashed var(--border);display:grid;gap:8px;font-size:13px;color:var(--muted)}
.sf-cartpg-trust i{width:18px;color:var(--accent)}
.sf-cartpg-trust a{color:inherit}
.sf-cartpg-empty{background:var(--card);border:1px solid var(--border);border-radius:var(--radius)}
/* Checkout summary: compact lines */
.sf-co-sum .sf-line{grid-template-columns:56px minmax(0,1fr) auto;gap:10px;padding:10px 0}
.sf-co-sum .sf-line-img{width:56px;height:56px}
.sf-co-sum .sf-line-rm span{display:none}
.sf-form{display:grid;gap:10px;margin-top:16px}
.sf-form label{font-size:12px;font-weight:600;color:var(--muted);display:block;margin-bottom:3px}
.sf-form input,.sf-form textarea,.sf-form select{width:100%;padding:9px 11px;border:1px solid var(--border);border-radius:calc(var(--btn-radius) - 1px);background:var(--bg);color:var(--text);font:inherit;font-size:14px}
.sf-form label.sf-xcheck{display:flex;align-items:flex-start;gap:8px;font-size:14px;font-weight:500;color:var(--text);cursor:pointer;margin:0}
.sf-form label.sf-xcheck input{width:auto;margin-top:3px;padding:0;flex-shrink:0}
.sf-pay{display:grid;gap:6px}
.sf-pay label{display:flex;align-items:center;gap:8px;border:1px solid var(--border);border-radius:calc(var(--btn-radius) - 1px);padding:9px 11px;margin:0;color:var(--text);font-size:14px;font-weight:500;cursor:pointer}
.sf-pay input{width:auto}
.sf-primary{width:100%;border:0;background:var(--accent);color:var(--on-accent);border-radius:var(--btn-radius);padding:12px;font-weight:700;font-size:15px;cursor:pointer;margin-top:6px;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;text-align:center}
.sf-primary:disabled{opacity:.6;cursor:wait}
.sf-msg{font-size:13px;color:var(--danger);display:none}
.sf-done{text-align:center;padding:30px 10px}
.sf-done i{font-size:46px;color:var(--ok)}
.sf-bank{background:var(--bg);border:1px solid var(--border);border-radius:9px;padding:10px 12px;font-size:13px;line-height:1.6;text-align:left}
.sf-bank-pick{margin-top:8px;padding:12px 14px;border-radius:calc(var(--btn-radius) - 1px);background:color-mix(in srgb,var(--accent) 6%,var(--card));border:1px dashed color-mix(in srgb,var(--accent) 45%,var(--border));font-size:13.5px;text-align:left}
.sf-bank-pick[hidden]{display:none}
.sf-bank-pick>p{margin:0 0 6px;color:var(--muted);font-size:12.5px}
.sf-bank-pick>p:last-child{margin:6px 0 0}
.sf-bank-pick .sf-rich{color:var(--text);line-height:1.6}
.sf-bank.sf-rich p,.sf-bank.sf-rich ul,.sf-bank.sf-rich ol,.sf-bank-pick .sf-rich p,.sf-bank-pick .sf-rich ul,.sf-bank-pick .sf-rich ol{margin:0 0 .4em}

/* ═══ Navbar: Offer strip (announcement in a dark strip, Categories menu in the bar) ═══ */
.sf-topbar-offer{flex:1;min-width:0;text-align:center;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sf-topbar .sf-topbar-offer a{margin-left:12px;padding-left:12px;border-left:1px solid currentColor;font-weight:700}
.hd-promo .sf-topbar{background:color-mix(in srgb,var(--accent) 82%,#000);color:#fff;border:0}
.hd-promo .sf-topbar-in{padding:9px 16px;align-items:center;font-size:13px}
.hd-promo .sf-topbar-info,.hd-promo .sf-topbar-links{flex:0 0 auto;opacity:.9}
.hd-promo .sf-head-in{padding:16px;gap:22px}
.hd-promo .sf-brand{font-size:24px;color:var(--accent)}
.hd-promo .sf-allcats-btn{background:transparent;color:var(--text);font-weight:500;font-size:15px;padding:0 4px;height:40px}
.hd-promo .sf-allcats-btn .fa-bars{display:none}
.hd-promo .sf-mega{border-radius:var(--radius);top:calc(100% + 6px)}
.hd-promo .sf-nav{display:flex}
.hd-promo .sf-nav a{font-weight:500;font-size:15px}
.hd-promo .sf-nav a[href="#track"]{display:none}
.hd-promo .sf-search{max-width:340px}
.hd-promo .sf-search input{border-radius:999px;background:var(--bg);border-color:transparent;padding:11px 42px 11px 18px}
.hd-promo .sf-search>i{left:auto;right:16px}
.hd-promo .sf-head-icons{gap:14px}
.hd-promo .sf-icon-btn,.hd-pills .sf-icon-btn{width:auto;padding:0 6px;gap:7px;display:flex;align-items:center;font-size:18px}
.hd-promo .sf-icon-btn small,.hd-pills .sf-icon-btn small{display:inline;font-size:14px;font-weight:500}
.hd-promo .sf-cart-btn{background:transparent;color:var(--text);padding:8px 6px;font-weight:500;font-size:14px}
.hd-promo .sf-cart-btn i{font-size:18px}
.hd-promo .sf-cart-count,.hd-pills .sf-cart-count,.hd-inline .sf-cart-count,.hd-overlay .sf-cart-count{background:var(--accent);color:var(--on-accent);min-width:18px;height:18px;font-size:10px}
.hd-inline .sf-cart-count,.hd-overlay .sf-cart-count{position:absolute;top:0}
.hd-promo .sf-head-track,.hd-pills .sf-head-track{display:none}
.hd-promo .sf-menu-btn,.hd-pills .sf-menu-btn,.hd-inline .sf-menu-btn,.hd-overlay .sf-menu-btn{display:none}
/* ═══ Navbar: Category pills (welcome strip, wide search, pills row) ═══ */
.hd-pills .sf-topbar{background:var(--bg)}
.hd-pills .sf-head{border-bottom:0}
.hd-pills .sf-head-in{padding:16px;gap:24px}
.hd-pills .sf-brand{font-size:26px;color:var(--accent)}
.hd-pills .sf-search{max-width:560px;margin:0 auto}
.hd-pills .sf-search input{padding:12px 14px 12px 42px;background:var(--bg);border-color:transparent}
.hd-pills .sf-search>i{left:16px;color:var(--accent)}
.hd-pills .sf-cart-btn{background:transparent;color:var(--text);border-left:1px solid var(--border);border-radius:0;padding:4px 0 4px 18px;font-weight:600}
.hd-pills .sf-cart-btn i{color:var(--accent);font-size:18px}
.hd-pills .sf-icon-btn i{color:var(--accent)}
.hd-pills .sf-catbar{background:var(--card);border-top:1px solid var(--border);border-bottom:1px solid var(--border)}
.hd-pills .sf-catbar-in{gap:10px;min-height:60px}
.hd-pills .sf-allcats-btn{height:38px;border-radius:999px;padding:0 18px;font-size:13px;font-weight:600}
.hd-pills .sf-mega{border-radius:var(--radius);top:calc(100% + 11px)}
.hd-pills .sf-catbar-links{gap:10px}
.hd-pills .sf-catbar-links a{padding:9px 16px;border-radius:999px;background:var(--bg);font-size:13px;font-weight:500}
.hd-pills .sf-catbar-links a i{font-size:9px;color:var(--accent);margin-left:4px}
.hd-pills .sf-catbar-links a:hover{background:color-mix(in srgb,var(--accent) 12%,var(--card));color:var(--accent)}
.hd-pills .sf-catbar-deal{border-radius:999px;padding:9px 16px;background:color-mix(in srgb,var(--danger) 10%,var(--card));font-size:13px}
/* ═══ Navbar: Category menu (dark bar with the categories in it) ═══ */
.sf-nav-cats{display:none}
.hd-inline{--head-bg:#050505;--head-text:#fff}
.hd-inline .sf-head{border-bottom:0}
.hd-inline .sf-head-in{padding:0 16px;min-height:70px;gap:16px;align-items:stretch}
.hd-inline .sf-head-in>*{align-self:center}
.hd-inline .sf-brand{font-size:22px;font-weight:900;letter-spacing:.02em;text-transform:uppercase}
.hd-inline .sf-nav{display:none}
.hd-inline .sf-nav-cats{display:flex;align-self:stretch;flex:1;min-width:0;justify-content:center}
.sf-nc{position:relative;display:flex}
.sf-nc>a{color:inherit;text-decoration:none;font-weight:600;font-size:15px;padding:0 10px;display:flex;align-items:center;gap:6px;white-space:nowrap}
.sf-nc>a i{font-size:9px;opacity:.7}
.sf-nc>a:hover,.sf-nc:focus-within>a{color:var(--accent)}
.sf-nc-sub{display:none;position:absolute;top:100%;left:0;min-width:230px;background:var(--card);color:var(--text);border-radius:0 0 var(--radius) var(--radius);box-shadow:0 18px 40px rgba(0,0,0,.2);padding:8px 0;z-index:25}
.sf-nc:hover .sf-nc-sub,.sf-nc:focus-within .sf-nc-sub{display:block}
.sf-nc-sub a{display:block;padding:9px 18px;color:var(--text);text-decoration:none;font-size:14px}
.sf-nc-sub a:hover{background:var(--bg);color:var(--accent)}
.hd-inline .sf-search{max-width:290px;flex:0 1 290px;margin-left:0}
.hd-inline .sf-search input{background:#161616;border-color:#2e2e2e;color:#fff;border-radius:999px;padding-left:36px}
.hd-inline .sf-cart-btn,.hd-overlay .sf-cart-btn{background:transparent;color:inherit;padding:8px}
.hd-inline .sf-cart-btn .lbl,.hd-overlay .sf-cart-btn .lbl{display:none}
.hd-inline .sf-cart-btn i,.hd-overlay .sf-cart-btn i{font-size:20px}
.hd-inline .sf-cart-count,.hd-overlay .sf-cart-count{left:auto;right:-4px}
.hd-inline .sf-icon-btn:hover{background:rgba(255,255,255,.1)}
.sf-announce-below{font-weight:700;letter-spacing:.06em;text-transform:uppercase;font-size:14px;padding:12px 16px}
.sf-announce-below i{margin-right:6px}
/* ═══ Navbar: Over the photo (links left, logo centred, icons right) ═══ */
.hd-overlay .sf-head{border-bottom:1px solid var(--border)}
.hd-overlay .sf-head-in{position:relative;padding:18px 24px;max-width:1320px}
.hd-overlay .sf-nav{display:flex;margin:0}
.hd-overlay .sf-nav a{font-size:12px;text-transform:uppercase;letter-spacing:.1em;font-weight:500;padding:8px}
.hd-overlay .sf-brand{position:absolute;left:50%;transform:translateX(-50%);font-size:24px;letter-spacing:.14em;text-transform:uppercase;font-weight:600}
.hd-overlay .sf-search{max-width:190px}
.hd-overlay .sf-search input{background:transparent;border-width:0 0 1px;border-radius:0;color:inherit}
.hd-over:not(.sf-paged) .sf-head{position:absolute;top:auto;left:0;right:0;background:linear-gradient(rgba(0,0,0,.45),transparent);color:#fff;border-bottom:0}
.hd-over:not(.sf-paged) .sf-search input{border-color:rgba(255,255,255,.6)}
.hd-over:not(.sf-paged) .sf-search input::placeholder,.hd-over:not(.sf-paged) .sf-search>i{color:rgba(255,255,255,.75)}
.hd-over:not(.sf-paged) .sf-cart-count{background:#fff;color:#111}
.hd-over .sf-slider,.hd-over .sf-hero-in{min-height:min(620px,90vh)}

/* ═══ Hero: Offer banner (soft colour, headline left, photo right) ═══ */
.hero-promo .sf-hero-in,.hero-promo .sf-slider{background:color-mix(in srgb,var(--accent) 10%,#fff);color:var(--text);min-height:380px;align-items:center}
.hero-promo .sf-slider{aspect-ratio:auto;height:400px}
.hero-promo .sf-hero-in img,.hero-promo .sf-slide.has-txt img{left:auto;right:0;width:58%;opacity:1;-webkit-mask-image:linear-gradient(90deg,transparent,#000 24%);mask-image:linear-gradient(90deg,transparent,#000 24%)}
.hero-promo .sf-slide.has-txt{color:var(--text);align-items:center;background:color-mix(in srgb,var(--accent) 10%,#fff)}
.hero-promo .sf-slide.has-txt::after{display:none}
.hero-promo .sf-hero-txt,.hero-promo .sf-slide.has-txt .sf-slide-txt{padding:40px 56px;max-width:54%}
.hero-promo .sf-hero-txt h1,.hero-promo .sf-slide.has-txt h2{font-size:clamp(28px,4.2vw,52px);line-height:1.08;color:color-mix(in srgb,var(--accent) 62%,#000);margin-bottom:12px}
.hero-promo .sf-hero-txt p,.hero-promo .sf-slide.has-txt p{color:var(--muted);font-size:17px;opacity:1;margin-bottom:22px}
.hero-promo .sf-slide-btn{border-radius:999px;padding:14px 30px;font-size:16px}
.hero-promo .sf-dots button{background:color-mix(in srgb,var(--accent) 30%,#fff)}
.hero-promo .sf-dots button.on{background:var(--accent)}
.sf-hero-cta{margin-top:14px}

/* ═══ Product card extras (shown by some cards only) ═══ */
.sf-ribbon,.sf-stock-pill,.sf-card-desc,.sf-save{display:none}
/* Deal: "% OFF" corner tag, savings line */
.card-deal .sf-card{transition:border-color .15s,box-shadow .15s}
.card-deal .sf-card:hover{border-color:var(--accent);box-shadow:0 10px 26px color-mix(in srgb,var(--accent) 16%,transparent)}
.card-deal .sf-card-img{background:color-mix(in srgb,var(--text) 4%,var(--card))}
.card-deal .sf-card-img img{object-fit:contain;padding:14px}
.card-deal .sf-ribbon{display:flex;flex-direction:column;align-items:center;position:absolute;top:0;right:0;z-index:1;background:var(--accent);color:var(--on-accent);font-weight:800;font-size:13px;line-height:1.1;padding:7px 9px 8px;border-radius:0 0 0 12px}
.card-deal .sf-ribbon small{font-size:10px;font-weight:700}
.card-deal .sf-badge.sale,.card-deal .sf-off{display:none}
.card-deal .sf-badges{top:auto;bottom:8px}
.card-deal .sf-wish{right:auto;left:8px}
.card-deal .sf-card-title{font-weight:600;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.card-deal .sf-save{display:block;border-top:1px solid var(--border);padding-top:8px;margin-top:2px;color:var(--ok);font-weight:700;font-size:13px}
.card-deal .sf-add{border-color:var(--border);color:var(--text)}
.card-deal .sf-add:hover{border-color:var(--accent)}
/* Name & price: title and price side by side, short description, pill button */
.card-shelf .sf-grid{grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:28px 22px}
.card-shelf .sf-card{border:0;background:transparent;overflow:visible}
.card-shelf .sf-card-img{border-radius:var(--radius);background:color-mix(in srgb,var(--text) 5%,var(--card))}
.card-shelf .sf-card-img img{object-fit:contain;padding:18px}
.card-shelf .sf-wish{top:12px;right:12px;background:var(--card)}
.card-shelf .sf-card-body{display:grid;grid-template-columns:minmax(0,1fr) auto;grid-auto-flow:dense;column-gap:12px;row-gap:3px;padding:14px 2px 0;align-content:start}
.card-shelf .sf-card-brand,.card-shelf .sf-card-desc,.card-shelf .sf-add,.card-shelf .sf-save{grid-column:1/-1}
.card-shelf .sf-card-title{grid-column:1;font-size:16px;font-weight:600;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.card-shelf .sf-price{grid-column:2;text-align:right;font-size:17px;font-weight:700}
.card-shelf .sf-price s{display:none}
.card-shelf .sf-off{display:none}
.card-shelf .sf-card-desc{display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden;margin:0;color:var(--muted);font-size:13px}
.card-shelf .sf-add{justify-self:start;border-radius:999px;padding:9px 22px;border-color:var(--text);color:var(--text);margin-top:12px;font-weight:600}
.card-shelf .sf-add i{display:none}
.card-shelf .sf-add:not(:disabled):hover{background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
.card-shelf .sf-card:nth-child(2n) .sf-add:not(:disabled){background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
/* Spec card: photo on white, "In stock" label */
.card-tech .sf-card{transition:box-shadow .15s,border-color .15s}
.card-tech .sf-card:hover{box-shadow:0 14px 32px rgba(15,23,42,.1);border-color:color-mix(in srgb,var(--accent) 40%,var(--border))}
.card-tech .sf-card-img{background:#fff}
.card-tech .sf-card-img img{object-fit:contain;padding:22px}
.card-tech .sf-stock-pill{display:block;position:absolute;right:10px;bottom:10px;font-size:12px;font-weight:600;padding:2px 10px;border-radius:999px;border:1px solid color-mix(in srgb,var(--ok) 45%,transparent);background:color-mix(in srgb,var(--ok) 7%,#fff);color:var(--ok)}
.card-tech .sf-stock-pill.no{color:var(--danger);border-color:color-mix(in srgb,var(--danger) 45%,transparent);background:color-mix(in srgb,var(--danger) 6%,#fff)}
.card-tech .sf-badge.out{display:none}
.card-tech .sf-wish{box-shadow:none;border:1px solid var(--border);background:#fff}
.card-tech .sf-card-body{padding:14px 16px 16px;border-top:1px solid var(--border)}
.card-tech .sf-card-title{font-weight:600;font-size:15px;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:2.7em}
.card-tech .sf-price{font-size:18px}
/* Lookbook: tall photo, capital name, black pill button */
.card-fashion .sf-grid{grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:30px 20px}
.card-fashion .sf-card{border:0;background:transparent;overflow:visible}
.card-fashion .sf-card-img{aspect-ratio:4/5;border-radius:var(--radius);background:color-mix(in srgb,var(--text) 5%,var(--card))}
.card-fashion .sf-badge,.card-fashion .sf-badge.sale{background:#fff;color:#111;border-radius:2px;font-size:10px;letter-spacing:.06em;text-transform:uppercase;padding:3px 7px}
.card-fashion .sf-wish{box-shadow:none}
.card-fashion .sf-card-body{padding:12px 0 0;gap:5px}
.card-fashion .sf-card-brand{font-size:11px;letter-spacing:.02em;text-transform:none;font-weight:400}
.card-fashion .sf-card-title{text-transform:uppercase;font-size:13px;font-weight:600;letter-spacing:.04em}
.card-fashion .sf-price{font-weight:400;font-size:13px}
.card-fashion .sf-off{display:none}
.card-fashion .sf-add{background:#111;color:#fff;border-color:#111;border-radius:999px;text-transform:uppercase;letter-spacing:.1em;font-size:11px;padding:10px;margin-top:8px}
.card-fashion .sf-add i{display:none}
.card-fashion .sf-add:hover{background:#333;border-color:#333;color:#fff}
.card-fashion .sf-add:disabled{background:transparent;color:var(--muted);border-color:var(--border)}

/* ═══ Looks (template): one per kind of shop. Each sets every colour so the site looks the same in dark mode. ═══ */
/* Shared: round category photos */
.tpl-fresh .sf-cat-tiles,.tpl-pharmacy .sf-cat-tiles,.tpl-modern .sf-cat-tiles,.tpl-home .sf-cat-tiles,.tpl-food .sf-cat-tiles,.tpl-playful .sf-cat-tiles,.tpl-market .sf-cat-tiles{grid-template-columns:repeat(auto-fill,minmax(118px,1fr));gap:14px}
.tpl-fresh .sf-cat-tile,.tpl-pharmacy .sf-cat-tile,.tpl-modern .sf-cat-tile,.tpl-home .sf-cat-tile,.tpl-food .sf-cat-tile,.tpl-playful .sf-cat-tile,.tpl-market .sf-cat-tile{border:0;background:transparent}
.tpl-fresh .sf-cat-tile:hover,.tpl-pharmacy .sf-cat-tile:hover,.tpl-modern .sf-cat-tile:hover,.tpl-home .sf-cat-tile:hover,.tpl-food .sf-cat-tile:hover,.tpl-playful .sf-cat-tile:hover,.tpl-market .sf-cat-tile:hover{transform:none}
.tpl-fresh .sf-cat-tile-img,.tpl-pharmacy .sf-cat-tile-img,.tpl-modern .sf-cat-tile-img,.tpl-home .sf-cat-tile-img,.tpl-food .sf-cat-tile-img,.tpl-playful .sf-cat-tile-img,.tpl-market .sf-cat-tile-img{aspect-ratio:1/1;border-radius:50%;margin:0 8px;background:color-mix(in srgb,var(--accent) 7%,var(--card));border:2px solid transparent;transition:border-color .15s,box-shadow .15s}
.tpl-fresh .sf-cat-tile:hover .sf-cat-tile-img,.tpl-pharmacy .sf-cat-tile:hover .sf-cat-tile-img,.tpl-modern .sf-cat-tile:hover .sf-cat-tile-img,.tpl-home .sf-cat-tile:hover .sf-cat-tile-img,.tpl-food .sf-cat-tile:hover .sf-cat-tile-img,.tpl-playful .sf-cat-tile:hover .sf-cat-tile-img,.tpl-market .sf-cat-tile:hover .sf-cat-tile-img{border-color:var(--accent);box-shadow:0 8px 20px color-mix(in srgb,var(--accent) 20%,transparent)}
.tpl-fresh .sf-cat-tile-name,.tpl-pharmacy .sf-cat-tile-name,.tpl-modern .sf-cat-tile-name,.tpl-home .sf-cat-tile-name,.tpl-food .sf-cat-tile-name,.tpl-playful .sf-cat-tile-name,.tpl-market .sf-cat-tile-name{font-weight:500;font-size:13px}
/* Shared: heading with a brand-colour underline ("Grab the best deal on ...") */
.tpl-fresh .sf-block-head,.tpl-pharmacy .sf-block-head,.tpl-tech .sf-block-head,.tpl-bold .sf-block-head{border-bottom:1px solid var(--border);padding-bottom:10px;margin-bottom:18px}
.tpl-fresh .sf-block-head h2,.tpl-pharmacy .sf-block-head h2,.tpl-tech .sf-block-head h2,.tpl-bold .sf-block-head h2{position:relative;font-size:21px}
.tpl-fresh .sf-block-head h2::after,.tpl-pharmacy .sf-block-head h2::after,.tpl-tech .sf-block-head h2::after,.tpl-bold .sf-block-head h2::after{content:'';position:absolute;left:0;right:0;bottom:-12px;height:3px;border-radius:3px;background:var(--accent)}
.tpl-fresh .sf-block-more,.tpl-pharmacy .sf-block-more,.tpl-tech .sf-block-more{color:var(--text);font-weight:500;font-size:13px}

/* Electronics & computers */
.tpl-tech{--radius:10px;--btn-radius:8px;--bg:#f5f6f8;--card:#fff;--border:#e4e7ec;--text:#0b0f19;--muted:#667085;--font:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;--hero-grad:linear-gradient(115deg,#000 30%,color-mix(in srgb,var(--accent) 70%,#000));--head-weight:800}
.tpl-tech .sf-block-head h2{font-weight:700}
.tpl-tech .sf-cat,.tpl-tech .sf-cat.active{border-radius:999px;padding:9px 18px;font-size:14px}
.tpl-tech .sf-hero-txt h1,.tpl-tech .sf-slide-txt h2{font-weight:800;letter-spacing:-.03em}
/* Phones & gadgets */
.tpl-modern{--radius:18px;--btn-radius:12px;--bg:#f5f5fb;--card:#fff;--border:#e6e6f2;--text:#14142b;--muted:#6e6e8a;--font:Outfit,system-ui,sans-serif;--hero-grad:linear-gradient(120deg,var(--accent),#ec4899);--head-weight:700}
.tpl-modern .sf-head{box-shadow:0 6px 24px rgba(20,20,43,.05)}
.tpl-modern .sf-block-head h2{font-weight:600}
/* Supermarket & grocery */
.tpl-fresh{--radius:14px;--btn-radius:10px;--bg:#fff;--card:#fff;--border:#ececec;--text:#222;--muted:#666;--font:"Plus Jakarta Sans",system-ui,sans-serif;--hero-grad:linear-gradient(120deg,#212844,#323b66);--head-weight:800}
.tpl-fresh .sf-hero{margin-top:22px}
.tpl-fresh .sf-slider,.tpl-fresh .sf-hero-in{background:#212844}
.tpl-fresh .sf-arrow{width:50px;height:50px;background:#fff;color:var(--accent);box-shadow:0 6px 18px rgba(0,0,0,.15)}
.tpl-fresh .sf-block-head h2{font-weight:600}
.tpl-fresh .sf-feature{border:0;background:#f6f7f9}
/* Pharmacy & health */
.tpl-pharmacy{--radius:12px;--btn-radius:10px;--bg:#f3f8f7;--card:#fff;--border:#dcebe8;--text:#0f2a2a;--muted:#587170;--ok:#0f9d58;--font:"Nunito Sans",system-ui,sans-serif;--hero-grad:linear-gradient(120deg,var(--accent),#0f766e);--head-weight:800}
.tpl-pharmacy.hd-store .sf-catbar{background:var(--accent);color:var(--on-accent)}
.tpl-pharmacy.hd-store .sf-allcats-btn{background:color-mix(in srgb,var(--accent) 75%,#000)}
.tpl-pharmacy.hd-store .sf-catbar-deal{color:var(--on-accent)}
.tpl-pharmacy .sf-feature{border-color:transparent;box-shadow:0 2px 10px rgba(15,42,42,.05)}
.tpl-pharmacy .sf-feature-ic{border-radius:50%}
/* Fashion & clothing: monochrome, the brand colour is the highlight (trust strip, tags) */
.tpl-fashion{--accent:#111;--on-accent:#fff;--radius:4px;--btn-radius:999px;--bg:#fff;--card:#fff;--border:#ececec;--text:#111;--muted:#6b6b6b;--font:Jost,"Helvetica Neue",system-ui,sans-serif;--hero-grad:linear-gradient(135deg,#3a3a3a,#111);--head-weight:500}
body.tpl-fashion{overflow-x:clip}
.tpl-fashion .sf-block-head h2,.tpl-fashion .sf-hero-txt h1,.tpl-fashion .sf-slide-txt h2{text-transform:uppercase;font-weight:500;letter-spacing:.02em}
.tpl-fashion .sf-block-head h2{font-size:clamp(22px,3vw,30px)}
.tpl-fashion .sf-hero-in,.tpl-fashion .sf-slide{justify-content:center;align-items:center;text-align:center}
.tpl-fashion .sf-hero-txt,.tpl-fashion .sf-slide-txt{margin:0 auto}
.tpl-fashion .sf-hero-txt h1{font-size:clamp(34px,5.4vw,64px)}
.tpl-fashion .sf-slide-btn{background:#fff;color:#111;border-radius:2px;text-transform:uppercase;font-size:12px;letter-spacing:.12em;padding:12px 22px}
.tpl-fashion .sf-features{display:flex;flex-wrap:wrap;justify-content:center;gap:10px 44px;margin:0 calc(50% - 50vw);padding:11px 24px;background:var(--brand);color:var(--on-brand)}
.tpl-fashion .sf-feature{background:transparent;border:0;padding:0;align-items:center;gap:8px}
.tpl-fashion .sf-feature-ic{width:auto;height:auto;background:none;color:inherit;font-size:13px}
.tpl-fashion .sf-feature b{font-size:12px;text-transform:uppercase;letter-spacing:.08em;font-weight:600}
.tpl-fashion .sf-feature p{display:none}
.tpl-fashion .sf-main>.sf-block:first-child.sf-block:has(.sf-features){margin-top:-22px}
/* Boutique: "simple is more" */
.tpl-minimal{--radius:8px;--btn-radius:6px;--bg:#fff;--card:#fff;--border:#eee;--text:#1a1a1a;--muted:#7a7a7a;--font:Jost,"Helvetica Neue",system-ui,sans-serif;--hero-grad:linear-gradient(135deg,#a8adb4,#6b7078);--head-weight:500}
.tpl-minimal .sf-hero-txt h1,.tpl-minimal .sf-slide-txt h2{font-weight:300;font-size:clamp(40px,7vw,86px);line-height:1;letter-spacing:-.02em}
.tpl-minimal .sf-block-head h2{font-weight:500}
.tpl-minimal .sf-cart-btn{background:var(--text);color:var(--bg)}
.tpl-minimal .sf-cart-count{color:var(--text)}
.tpl-minimal.hd-minimal .sf-cart-btn{background:transparent;color:var(--text)}
.tpl-minimal.hd-minimal .sf-cart-count{color:var(--on-accent)}
.tpl-minimal .sf-feature{border:0;background:#f7f7f7}
/* Beauty & cosmetics */
.tpl-elegant{--radius:14px;--btn-radius:999px;--bg:#fdf6f4;--card:#fff;--border:#f2e1dc;--text:#2d2326;--muted:#8a7a7d;--font:Lato,system-ui,sans-serif;--font-head:"Playfair Display",Georgia,serif;--hero-grad:linear-gradient(135deg,#f3d1d6,#c98b97);--head-weight:700}
.tpl-elegant .sf-block-head{flex-direction:column;align-items:center;text-align:center;gap:4px}
.tpl-elegant .sf-block-head h2,.tpl-elegant .sf-hero-copy h1{font-weight:500}
.tpl-elegant .sf-hero-split{background:linear-gradient(120deg,#fff,#fbe9ea);border:0}
.tpl-elegant .sf-card-title{font-weight:500}
/* Jewellery & watches */
.tpl-luxury{--radius:0;--btn-radius:0;--bg:#fbfaf7;--card:#fff;--border:#e8e3da;--text:#141414;--muted:#77726b;--font:Jost,system-ui,sans-serif;--font-head:"Cormorant Garamond",Georgia,serif;--hero-grad:linear-gradient(135deg,#1c1c1c,#000);--head-weight:600}
.tpl-luxury .sf-brand,.tpl-luxury .sf-block-head h2,.tpl-luxury .sf-hero-txt h1,.tpl-luxury .sf-slide-txt h2,.tpl-luxury .sf-hero-copy h1,.tpl-luxury .sf-hero-compact h1{text-transform:uppercase;letter-spacing:.14em;font-weight:500}
.tpl-luxury .sf-block-head{justify-content:center;flex-direction:column;align-items:center;gap:6px}
.tpl-luxury .sf-cart-btn,.tpl-luxury .sf-primary,.tpl-luxury .sf-slide-btn{background:var(--text);color:var(--bg);text-transform:uppercase;letter-spacing:.12em;font-size:12px}
.tpl-luxury .sf-cart-count{color:var(--text)}
.tpl-luxury .sf-nav a{text-transform:uppercase;letter-spacing:.12em;font-size:12px}
.tpl-luxury .sf-price,.tpl-luxury .sf-pd-price{color:var(--accent)}
.tpl-luxury .sf-feature{background:transparent;border-color:var(--border)}
.tpl-luxury .sf-feature-ic{background:transparent;border:1px solid var(--accent);border-radius:50%}
/* Furniture & home */
.tpl-home{--radius:22px;--btn-radius:999px;--bg:#fdf1ea;--card:#fff;--border:#f0dccf;--text:#3b2a22;--muted:#8c7364;--font:"DM Sans",system-ui,sans-serif;--font-head:Fraunces,Georgia,serif;--hero-grad:linear-gradient(135deg,#f6c7ad,#e59a78);--head-weight:600}
.tpl-home .sf-hero-in,.tpl-home .sf-slider,.tpl-home .sf-slide.has-txt{background:#fff}
.tpl-home.hero-promo .sf-hero-in img,.tpl-home.hero-promo .sf-slide.has-txt img{width:auto;height:84%;aspect-ratio:1/1;top:8%;right:6%;border-radius:50%;-webkit-mask-image:none;mask-image:none;box-shadow:0 0 0 18px color-mix(in srgb,var(--accent) 14%,transparent)}
.tpl-home .sf-hero-txt h1,.tpl-home .sf-slide.has-txt h2{color:var(--accent)}
.tpl-home .sf-card-img,.tpl-home.card-shelf .sf-card-img{background:#fff}
.tpl-home .sf-feature{border:0}
/* Bakery, food & cafe */
.tpl-food{--radius:18px;--btn-radius:999px;--bg:#fff8f1;--card:#fff;--border:#f3e3d3;--text:#2b1d12;--muted:#85705d;--font:Poppins,system-ui,sans-serif;--hero-grad:linear-gradient(120deg,var(--accent),#f59e0b);--head-weight:700}
.tpl-food .sf-card-img,.tpl-food.card-shelf .sf-card-img{background:#fff}
.tpl-food .sf-feature{border:0}
.tpl-food .sf-feature-ic{border-radius:50%}
/* Books & stationery */
.tpl-books{--radius:6px;--btn-radius:6px;--bg:#f8f5ee;--card:#fffdf8;--border:#e6dfd0;--text:#1f1b16;--muted:#6f665a;--font:"Source Sans 3",system-ui,sans-serif;--font-head:Lora,Georgia,serif;--hero-grad:linear-gradient(135deg,var(--accent),#1f1b16);--head-weight:700}
.tpl-books .sf-block-head h2{font-weight:600}
.tpl-books .sf-card-img{aspect-ratio:3/4;box-shadow:0 6px 16px rgba(31,27,22,.12)}
.tpl-books .sf-card-img img{object-fit:cover}
.tpl-books .sf-hero-split{background:var(--card)}
/* Kids, toys & pets */
.tpl-playful{--radius:26px;--btn-radius:999px;--bg:#fff8ef;--card:#fff;--border:#f3e2cc;--text:#2a1f14;--muted:#86725e;--font:Fredoka,"Trebuchet MS",system-ui,sans-serif;--hero-grad:linear-gradient(120deg,var(--accent),#f59e0b);--head-weight:700}
.tpl-playful .sf-card{border-width:2px}
.tpl-playful .sf-block-head h2{font-size:clamp(22px,3vw,30px)}
/* Hardware & tools */
.tpl-bold{--radius:6px;--btn-radius:4px;--bg:#eef0f3;--card:#fff;--border:#d9dde3;--text:#111827;--muted:#5b6472;--font:Roboto,system-ui,sans-serif;--font-head:Oswald,Impact,sans-serif;--hero-grad:linear-gradient(120deg,#111827,#374151);--head-weight:600}
.tpl-bold .sf-block-head h2,.tpl-bold .sf-hero-txt h1,.tpl-bold .sf-slide-txt h2,.tpl-bold .sf-pd-info h1,.tpl-bold .sf-brand{text-transform:uppercase;letter-spacing:.02em}
.tpl-bold .sf-hero-txt h1{font-size:clamp(30px,5vw,56px)}
.tpl-bold .sf-price{font-weight:800}
.tpl-bold .sf-feature{border-left:4px solid var(--accent)}
/* Gaming: always dark */
.tpl-midnight{--radius:8px;--btn-radius:6px;--bg:#090b14;--card:#11152a;--text:#e8eaf6;--muted:#9097b8;--border:#232845;--font-head:"Space Grotesk",system-ui,sans-serif;--hero-grad:radial-gradient(circle at 20% 20%,var(--accent),#090b14 70%);--head-bg:#0c0f1e;--head-text:#fff}
.tpl-midnight .sf-card,.tpl-midnight .sf-feature,.tpl-midnight .sf-cat-tile{box-shadow:0 0 0 1px var(--border),0 10px 30px rgba(0,0,0,.35)}
.tpl-midnight .sf-card:hover{box-shadow:0 0 0 1px var(--accent),0 10px 34px color-mix(in srgb,var(--accent) 30%,transparent)}
.tpl-midnight .sf-search input,.tpl-midnight .sf-form input,.tpl-midnight .sf-form textarea{background:#0c0f1e}
.tpl-midnight .sf-block-head h2{text-transform:uppercase;letter-spacing:.04em}
/* Marketplace: light grey, small corners, busy-shop density */
.tpl-market{--radius:6px;--btn-radius:4px;--bg:#f2f3f5;--card:#fff;--border:#e4e6ea;--text:#1f2937;--muted:#6b7280;--font:Roboto,system-ui,-apple-system,"Segoe UI",sans-serif;--hero-grad:linear-gradient(120deg,var(--accent),#ff8a3d);--head-weight:800}
.tpl-market .sf-main>.sf-block{margin-bottom:22px}
.tpl-market .sf-row-block,.tpl-market .sf-block-cats,.tpl-market .sf-block-brands{background:var(--card);border-radius:var(--radius);padding:16px}
.tpl-market .sf-row-block .sf-card{box-shadow:none;border:1px solid transparent}
.tpl-market .sf-row-block .sf-card:hover{border-color:var(--border);box-shadow:0 6px 20px rgba(0,0,0,.1)}
.tpl-market .sf-block-head h2{font-size:20px}
.tpl-market .sf-row-sale{border-top:3px solid var(--danger)}
/* General store */
.tpl-classic{--radius:14px;--btn-radius:999px;--bg:#fff;--card:#fff;--border:#eceef0;--text:#1a1d1f;--muted:#6f767e;--font:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;--hero-grad:linear-gradient(120deg,var(--accent),#111827);--head-weight:800}
.tpl-classic .sf-block-head h2{font-size:clamp(22px,2.8vw,30px);font-weight:700}
.tpl-classic .sf-cat{padding:9px 18px;font-size:14px;background:#f3f4f6;border-color:transparent}
.tpl-classic .sf-cat.active{background:var(--accent);color:var(--on-accent)}
.tpl-classic .sf-feature{border:0;background:#f6f7f8}

/* ═══ Style templates ═══ */
/* Modern: see-through navbar, gradient banner and headline, floating cards */
.tpl-sleek{--radius:20px;--btn-radius:999px;--bg:#f6f7fb;--card:#fff;--border:#e8eaf2;--text:#111827;--muted:#6b7280;--font:Manrope,system-ui,sans-serif;--hero-grad:linear-gradient(120deg,var(--accent),#ec4899);--head-weight:800}
.tpl-sleek .sf-head{background:color-mix(in srgb,#fff 72%,transparent);backdrop-filter:saturate(1.6) blur(14px);border-bottom-color:rgba(17,24,39,.06)}
.tpl-sleek.hero-promo .sf-hero-in,.tpl-sleek.hero-promo .sf-slider,.tpl-sleek.hero-promo .sf-slide.has-txt{background:radial-gradient(circle at 12% 18%,color-mix(in srgb,var(--accent) 22%,#fff),transparent 55%),radial-gradient(circle at 80% 90%,#fce7f3,transparent 50%),#fff}
.tpl-sleek .sf-hero-txt h1,.tpl-sleek .sf-slide.has-txt h2{background:linear-gradient(90deg,var(--accent),#ec4899);-webkit-background-clip:text;background-clip:text;color:transparent}
.tpl-sleek .sf-slide-btn,.tpl-sleek .sf-primary{background:linear-gradient(90deg,var(--accent),color-mix(in srgb,var(--accent) 55%,#ec4899));box-shadow:0 8px 20px color-mix(in srgb,var(--accent) 30%,transparent)}
.tpl-sleek .sf-block-head h2{font-weight:800;letter-spacing:-.02em}
.tpl-sleek .sf-feature,.tpl-sleek .sf-cat-tile{border:0;box-shadow:0 6px 24px rgba(17,24,39,.06)}
/* Minimal: black and white, thin lines, lots of space */
.tpl-clean{--radius:2px;--btn-radius:0;--bg:#fff;--card:#fff;--border:#ececec;--text:#111;--muted:#777;--font:Inter,"Helvetica Neue",system-ui,sans-serif;--hero-grad:linear-gradient(135deg,#f4f4f4,#e7e7e7);--head-weight:400}
.tpl-clean h1,.tpl-clean h2{font-weight:300;letter-spacing:-.02em}
.tpl-clean .sf-hero-compact{padding:80px 16px 30px}
.tpl-clean .sf-hero-compact h1{font-size:clamp(38px,6vw,76px)}
.tpl-clean .sf-hero-compact p{margin-bottom:26px}
.tpl-clean .sf-block-head{border-top:1px solid var(--text);padding-top:14px}
.tpl-clean .sf-block-head h2{font-size:clamp(20px,2.4vw,26px)}
.tpl-clean .sf-main>.sf-block{margin-bottom:72px}
.tpl-clean .sf-card-img{background:#f6f6f6}
.tpl-clean .sf-feature{border:0;background:transparent;padding:0}
.tpl-clean .sf-feature-ic{background:transparent;border:1px solid var(--border);border-radius:0;color:var(--text)}
.tpl-clean .sf-badge{border-radius:0;background:#111}
.tpl-clean .sf-badge.sale{background:#fff;color:#111;border:1px solid #111}
.tpl-clean .sf-cat-tile{border:0}
/* Professional: navy and white, tidy columns */
.tpl-pro{--radius:6px;--btn-radius:6px;--bg:#f8fafc;--card:#fff;--border:#e2e8f0;--text:#0f172a;--muted:#64748b;--font:"IBM Plex Sans",system-ui,sans-serif;--hero-grad:linear-gradient(120deg,#0f172a,var(--accent));--head-weight:700}
.tpl-pro.hd-store .sf-catbar{background:#0f172a}
.tpl-pro .sf-block-head h2{font-size:20px;border-left:4px solid var(--accent);padding-left:12px;line-height:1.2}
.tpl-pro .sf-hero-split{background:linear-gradient(120deg,#fff,color-mix(in srgb,var(--accent) 6%,#fff))}
.tpl-pro .sf-features{gap:0;background:var(--card);border:1px solid var(--border);border-radius:var(--radius)}
.tpl-pro .sf-feature{border:0;border-radius:0;border-right:1px solid var(--border)}
.tpl-pro .sf-feature:last-child{border-right:0}
.tpl-pro .sf-card:hover{box-shadow:0 10px 26px rgba(15,23,42,.08)}
/* Editorial: magazine style */
.tpl-editorial{--radius:0;--btn-radius:0;--bg:#fbf9f6;--card:#fff;--border:#e7e2da;--text:#161412;--muted:#6f6a63;--font:Inter,system-ui,sans-serif;--font-head:"DM Serif Display",Georgia,serif;--hero-grad:linear-gradient(135deg,#2a2622,#161412);--head-weight:400}
.tpl-editorial h1,.tpl-editorial h2,.tpl-editorial .sf-brand{font-weight:400}
.tpl-editorial .sf-block-head{border-top:3px solid var(--text);padding-top:12px}
.tpl-editorial .sf-block-head h2{font-size:clamp(26px,3.4vw,38px)}
.tpl-editorial .sf-hero-copy h1{font-size:clamp(36px,5.4vw,64px)}
.tpl-editorial .sf-hero-split{border:0;border-top:1px solid var(--border);border-bottom:1px solid var(--border);background:transparent}
.tpl-editorial .sf-card-title{font-family:var(--font-head);font-size:17px;font-weight:400}
.tpl-editorial .sf-nav a{text-transform:uppercase;letter-spacing:.1em;font-size:12px}
.tpl-editorial .sf-feature{border:0;border-top:1px solid var(--border);border-radius:0;background:transparent}
/* Nordic: beige and sage */
.tpl-nordic{--radius:16px;--btn-radius:999px;--bg:#f5f1ea;--card:#fbf8f3;--border:#e6ded2;--text:#2f2a24;--muted:#857b6e;--font:Karla,system-ui,sans-serif;--hero-grad:linear-gradient(135deg,#c9bfae,#8f8676);--head-weight:700}
.tpl-nordic .sf-hero-in,.tpl-nordic .sf-slider,.tpl-nordic .sf-slide.has-txt{background:#ebe4d8}
.tpl-nordic .sf-hero-txt h1,.tpl-nordic .sf-slide.has-txt h2{color:var(--text);font-weight:500}
.tpl-nordic .sf-block-head h2{font-weight:500}
.tpl-nordic .sf-card-img,.tpl-nordic.card-shelf .sf-card-img{background:#ece6dc}
.tpl-nordic .sf-feature{border:0;background:#efe9df}
/* Dark premium: black and gold */
.tpl-noir{--radius:0;--btn-radius:0;--bg:#0d0d0d;--card:#151515;--border:#2a2a2a;--text:#f2efe9;--muted:#9a958c;--font:Jost,system-ui,sans-serif;--font-head:"Bodoni Moda",Georgia,serif;--hero-grad:linear-gradient(135deg,#1c1c1c,#000);--head-bg:#0d0d0d;--head-text:#f2efe9;--head-weight:600}
.tpl-noir .sf-brand,.tpl-noir .sf-block-head h2,.tpl-noir .sf-hero-txt h1,.tpl-noir .sf-slide-txt h2{letter-spacing:.08em;text-transform:uppercase;font-weight:500}
.tpl-noir .sf-block-head{flex-direction:column;align-items:center;gap:6px}
.tpl-noir .sf-block-head h2::after{content:'';display:block;width:40px;height:1px;background:var(--accent);margin:10px auto 0}
.tpl-noir .sf-price,.tpl-noir .sf-pd-price{color:var(--accent)}
.tpl-noir .sf-nav a{text-transform:uppercase;letter-spacing:.12em;font-size:12px}
.tpl-noir .sf-search input,.tpl-noir .sf-form input,.tpl-noir .sf-form textarea,.tpl-noir .sf-form select{background:#1a1a1a}
.tpl-noir .sf-card-img{background:#1d1d1d}
.tpl-noir .sf-feature{background:transparent}
.tpl-noir .sf-feature-ic{background:transparent;border:1px solid var(--accent);border-radius:50%}
/* Vibrant: thick outlines, hard shadows */
.tpl-vibrant{--radius:14px;--btn-radius:12px;--bg:#fff8ec;--card:#fff;--border:#111;--text:#111;--muted:#4b4b4b;--font:Sora,system-ui,sans-serif;--hero-grad:var(--accent);--head-weight:800}
.tpl-vibrant .sf-head{border-bottom:2px solid #111}
.tpl-vibrant .sf-hero-in,.tpl-vibrant .sf-slider,.tpl-vibrant .sf-banner,.tpl-vibrant .sf-feature,.tpl-vibrant .sf-cat-tile,.tpl-vibrant .sf-card,.tpl-vibrant .sf-review,.tpl-vibrant .sf-qa{border:2px solid #111;box-shadow:5px 5px 0 #111}
.tpl-vibrant .sf-card:hover,.tpl-vibrant .sf-cat-tile:hover{transform:translate(-2px,-2px);box-shadow:7px 7px 0 #111}
.tpl-vibrant .sf-cart-btn,.tpl-vibrant .sf-primary,.tpl-vibrant .sf-slide-btn,.tpl-vibrant .sf-add{border:2px solid #111;box-shadow:3px 3px 0 #111}
.tpl-vibrant .sf-hero-txt h1{font-size:clamp(32px,5vw,60px);letter-spacing:-.03em}
.tpl-vibrant .sf-slide-btn{background:#fff;color:#111}
.tpl-vibrant .sf-block-head h2{font-size:clamp(24px,3vw,34px);letter-spacing:-.02em}
.tpl-vibrant .sf-feature:nth-child(4n+1) .sf-feature-ic{background:#ffd23f;color:#111}
.tpl-vibrant .sf-feature:nth-child(4n+2) .sf-feature-ic{background:#7ce0c3;color:#111}
.tpl-vibrant .sf-feature:nth-child(4n+3) .sf-feature-ic{background:#a5b4fc;color:#111}
.tpl-vibrant .sf-feature:nth-child(4n) .sf-feature-ic{background:#ffa3c4;color:#111}
.tpl-vibrant .sf-cat-tile-img{background:#ffd23f}
/* Organic & natural */
.tpl-organic{--radius:16px;--btn-radius:999px;--bg:#f7f5ee;--card:#fff;--border:#e4e0d2;--text:#1f2a17;--muted:#6b705f;--font:Lexend,system-ui,sans-serif;--hero-grad:linear-gradient(120deg,var(--accent),#65a30d);--head-weight:600}
.tpl-organic .sf-hero-in,.tpl-organic .sf-slider,.tpl-organic .sf-slide.has-txt{background:#eef2e2}
.tpl-organic .sf-card-img,.tpl-organic.card-shelf .sf-card-img{background:#f0eee5}
.tpl-organic .sf-feature{border:0;background:#eef2e2}
.tpl-organic .sf-feature-ic{border-radius:50%}
/* Sports & fitness */
.tpl-sport{--radius:6px;--btn-radius:4px;--bg:#f4f4f5;--card:#fff;--border:#e4e4e7;--text:#09090b;--muted:#52525b;--font:Barlow,system-ui,sans-serif;--font-head:"Barlow Condensed",Impact,sans-serif;--hero-grad:linear-gradient(120deg,#09090b 40%,var(--accent));--head-weight:800}
.tpl-sport .sf-block-head h2,.tpl-sport .sf-hero-txt h1,.tpl-sport .sf-slide-txt h2,.tpl-sport .sf-pd-info h1,.tpl-sport .sf-brand{text-transform:uppercase;font-style:italic;letter-spacing:.01em}
.tpl-sport .sf-hero-txt h1{font-size:clamp(40px,7vw,84px);line-height:.95}
.tpl-sport .sf-block-head h2{font-size:clamp(26px,3.4vw,36px)}
.tpl-sport .sf-slide-btn,.tpl-sport .sf-primary,.tpl-sport .sf-cart-btn{text-transform:uppercase;font-weight:700;letter-spacing:.04em;transform:skewX(-8deg)}
.tpl-sport .sf-feature{border:0;border-bottom:3px solid var(--accent)}
/* Flowers & gifts */
.tpl-gifts{--radius:20px;--btn-radius:999px;--bg:#fbf7ff;--card:#fff;--border:#ede4f7;--text:#2e1f3d;--muted:#7f6f90;--font:Quicksand,system-ui,sans-serif;--hero-grad:linear-gradient(135deg,var(--accent),#f472b6);--head-weight:700}
.tpl-gifts .sf-hero-in,.tpl-gifts .sf-slider,.tpl-gifts .sf-slide.has-txt{background:linear-gradient(120deg,#fff,#f5ecff)}
.tpl-gifts .sf-block-head{flex-direction:column;align-items:center;gap:4px}
.tpl-gifts .sf-feature{border:0}
.tpl-gifts .sf-feature-ic{border-radius:50%}
.tpl-organic .sf-cat-tiles,.tpl-gifts .sf-cat-tiles{grid-template-columns:repeat(auto-fill,minmax(118px,1fr));gap:14px}
.tpl-organic .sf-cat-tile,.tpl-gifts .sf-cat-tile{border:0;background:transparent}
.tpl-organic .sf-cat-tile-img,.tpl-gifts .sf-cat-tile-img{aspect-ratio:1/1;border-radius:50%;margin:0 8px}
.tpl-organic .sf-cat-tile-name,.tpl-gifts .sf-cat-tile-name{font-weight:500;font-size:13px}

/* ═══ Slide design (Website Design → Slide design, body class sl-*). The "Offer banner" hero keeps its own slide look. ═══ */
.sf-slide-link{display:none;position:absolute;inset:0;z-index:1}
.sf-arrow{transition:background .15s,transform .15s;box-shadow:0 4px 14px rgba(0,0,0,.18)}
.sf-arrow:hover{background:#fff;transform:translateY(-50%) scale(1.06)}
/* Centred */
.sl-center:not(.hero-promo) .sf-slide{align-items:center;justify-content:center;text-align:center}
.sl-center:not(.hero-promo) .sf-slide::after{background:radial-gradient(ellipse at center,rgba(0,0,0,.5),rgba(0,0,0,.28))}
.sl-center:not(.hero-promo) .sf-slide-txt{margin:0 auto;max-width:780px;padding:30px 64px}
.sl-center:not(.hero-promo) .sf-slide-txt h2{font-size:clamp(28px,5vw,60px);line-height:1.05;margin-bottom:12px}
.sl-center:not(.hero-promo) .sf-slide-txt p{font-size:clamp(14px,1.6vw,18px);margin-bottom:22px}
.sl-center:not(.hero-promo) .sf-slide-btn{background:#fff;color:#111;padding:13px 30px;text-transform:uppercase;letter-spacing:.08em;font-size:13px}
.sl-center:not(.hero-promo) .sf-dots{left:50%;right:auto;transform:translateX(-50%);bottom:18px}
.sl-center:not(.hero-promo) .sf-dots button{width:28px;height:3px;border-radius:2px}
.sl-center:not(.hero-promo) .sf-dots button.on{width:44px}
.sl-center:not(.hero-promo) .sf-arrow{background:transparent;color:#fff;border:1.5px solid rgba(255,255,255,.7);box-shadow:none}
.sl-center:not(.hero-promo) .sf-arrow:hover{background:rgba(255,255,255,.18)}
/* Text card */
.sl-card:not(.hero-promo) .sf-slide{align-items:center;justify-content:flex-start;text-align:left}
.sl-card:not(.hero-promo) .sf-slide::after{background:linear-gradient(90deg,rgba(0,0,0,.22),transparent 65%)}
.sl-card:not(.hero-promo) .sf-slide-txt{margin:0 0 0 clamp(16px,6%,72px);max-width:430px;background:var(--card);color:var(--text);border-radius:var(--radius);padding:28px 30px;box-shadow:0 20px 50px rgba(0,0,0,.2)}
.sl-card:not(.hero-promo) .sf-slide-txt h2{color:var(--text);font-size:clamp(22px,3.2vw,36px);line-height:1.1;margin-bottom:8px}
.sl-card:not(.hero-promo) .sf-slide-txt p{color:var(--muted);opacity:1;margin-bottom:18px}
.sl-card:not(.hero-promo) .sf-dots{left:50%;right:auto;transform:translateX(-50%)}
.hero-full.sl-card .sf-slide-txt{margin-left:max(16px,calc((100vw - 1180px)/2 + 16px))}
/* Side panel */
.sl-split:not(.hero-promo) .sf-slide.has-txt{background:var(--accent);color:var(--on-accent);align-items:center;justify-content:flex-start;text-align:left}
.sl-split:not(.hero-promo) .sf-slide.has-txt::after{display:none}
.sl-split:not(.hero-promo) .sf-slide.has-txt img{left:auto;right:0;width:60%;clip-path:polygon(9% 0,100% 0,100% 100%,0 100%)}
.sl-split:not(.hero-promo) .sf-slide.has-txt .sf-slide-txt{width:44%;max-width:none;margin:0;padding:30px clamp(20px,4vw,52px)}
.sl-split:not(.hero-promo) .sf-slide.has-txt h2{font-size:clamp(22px,3.4vw,42px);line-height:1.08;margin-bottom:10px;color:var(--on-accent)}
.sl-split:not(.hero-promo) .sf-slide.has-txt .sf-slide-btn{background:var(--on-accent);color:var(--accent)}
.sl-split:not(.hero-promo) .sf-dots{left:clamp(20px,4vw,52px);right:auto}
.sl-split:not(.hero-promo) .sf-arrow.prev{left:auto;right:58px}
.sl-split:not(.hero-promo) .sf-arrow{top:auto;bottom:14px;transform:none;width:36px;height:36px}
.sl-split:not(.hero-promo) .sf-arrow:hover{transform:scale(1.06)}
.hero-full.sl-split .sf-slide.has-txt .sf-slide-txt{padding-left:max(20px,calc((100vw - 1180px)/2 + 16px))}
/* Colour fade */
.sl-gradient:not(.hero-promo) .sf-slide{align-items:center;justify-content:flex-start;text-align:left}
.sl-gradient:not(.hero-promo) .sf-slide::after{background:linear-gradient(90deg,color-mix(in srgb,var(--accent) 94%,#000) 0%,color-mix(in srgb,var(--accent) 72%,transparent) 36%,transparent 72%)}
.sl-gradient:not(.hero-promo) .sf-slide-txt{color:var(--on-accent);margin:0;max-width:560px;padding:30px clamp(24px,5vw,64px)}
.sl-gradient:not(.hero-promo) .sf-slide-txt h2{font-size:clamp(26px,4.6vw,56px);font-weight:800;line-height:1.04;margin-bottom:12px}
.sl-gradient:not(.hero-promo) .sf-slide-txt p{font-size:clamp(14px,1.5vw,17px);margin-bottom:22px}
.sl-gradient:not(.hero-promo) .sf-slide-btn{background:var(--on-accent);color:var(--accent);border-radius:999px;padding:13px 28px}
.sl-gradient:not(.hero-promo) .sf-dots{left:clamp(24px,5vw,64px);right:auto}
.hero-full.sl-gradient .sf-slide-txt{padding-left:max(24px,calc((100vw - 1180px)/2 + 16px))}
/* Image only: no text over the picture, the whole slide is a link */
.sl-photo:not(.hero-promo) .sf-slide-txt,.sl-photo:not(.hero-promo) .sf-slide::after{display:none}
.sl-photo:not(.hero-promo) .sf-slide-link{display:block}
.sl-photo:not(.hero-promo) .sf-slider{background:var(--card)}
.sl-photo:not(.hero-promo) .sf-dots{left:50%;right:auto;transform:translateX(-50%)}
.sl-photo:not(.hero-promo) .sf-dots button{background:rgba(0,0,0,.25);box-shadow:0 0 0 2px rgba(255,255,255,.6)}
.sl-photo:not(.hero-promo) .sf-dots button.on{background:var(--accent)}

@media (max-width:900px){
  .sf-cartpg{grid-template-columns:1fr}
  .sf-cartpg-sum{position:static}
}
@media (max-width:640px){
  .sl-split:not(.hero-promo) .sf-slide.has-txt{align-items:flex-end}
  .sl-split:not(.hero-promo) .sf-slide.has-txt img{width:100%;height:52%;clip-path:none}
  .sl-split:not(.hero-promo) .sf-slide.has-txt .sf-slide-txt{width:100%;padding:16px 18px 40px}
  .sl-split:not(.hero-promo) .sf-arrow{display:none}
  .sl-card:not(.hero-promo) .sf-slide{align-items:flex-end}
  .sl-card:not(.hero-promo) .sf-slide-txt,.hero-full.sl-card .sf-slide-txt{margin:0 12px 34px;padding:16px 18px;max-width:none}
  .sl-card:not(.hero-promo) .sf-slide-txt p,.sl-card:not(.hero-promo) .sf-arrow{display:none}
  .sl-center:not(.hero-promo) .sf-slide-txt{padding:20px 44px}
  .sl-gradient:not(.hero-promo) .sf-slide::after{background:linear-gradient(0deg,color-mix(in srgb,var(--accent) 92%,#000),color-mix(in srgb,var(--accent) 40%,transparent) 60%,transparent)}
  .sl-gradient:not(.hero-promo) .sf-slide{align-items:flex-end}
  .sl-gradient:not(.hero-promo) .sf-slide-txt,.hero-full.sl-gradient .sf-slide-txt{padding:20px 20px 40px}
  .sf-drawer{width:100%}
  .cart-mini .sf-drawer{top:64px;right:8px;width:calc(100% - 16px)}
  .sf-cartpg-main{padding:4px 14px 14px}
  .sf-cartpg .sf-line{grid-template-columns:72px minmax(0,1fr) auto;gap:12px}
  .sf-cartpg .sf-line-img{width:72px;height:72px}
  .sf-cartpg-cols{display:none}
  /* Line total moves to the bottom right, beside the quantity buttons */
  .sf-line-info{grid-column:2/4;grid-row:1}
  .sf-line-total{grid-column:3;grid-row:1;align-self:end;padding-bottom:7px}
  .sf-line-rm span{display:none}
}

@media (max-width:1240px){
  .hd-inline .sf-nc:nth-child(n+6){display:none}
  .hd-promo .sf-nav{display:none}
}
@media (max-width:1020px){
  .hd-inline .sf-nc:nth-child(n+4){display:none}
  .pd-full .sf-pd{grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);grid-template-areas:"g i" "g s"}
  .pd-full .sf-pd-side{position:static}
}
@media (max-width:900px){
  .sf-nav{display:none !important}
  .hd-links .sf-menu-btn,.hd-centered .sf-menu-btn,.hd-market .sf-menu-btn,.hd-store .sf-menu-btn,.hd-promo .sf-menu-btn,.hd-pills .sf-menu-btn,.hd-inline .sf-menu-btn,.hd-overlay .sf-menu-btn{display:grid}
  .hd-inline .sf-nav-cats,.hd-promo .sf-allcats,.hd-promo .sf-topbar-links,.hd-pills .sf-allcats{display:none}
  .hd-inline .sf-search{flex:1;max-width:none}
  .hd-pills .sf-catbar{display:block !important}
  .hd-pills .sf-catbar-in{min-height:52px}
  .hd-pills .sf-catbar-links{overflow-x:auto;scrollbar-width:none}
  .hd-links .sf-search{max-width:none}
  .sf-foot-in{grid-template-columns:1fr 1fr}
  .sf-catbar,.sf-topbar-info,.sf-head-track{display:none !important}
  .sf-topbar-in{justify-content:center}
  .sf-hero-side{grid-template-columns:1fr}
  .sf-hero-cats{display:none}
  .sf-shop-page{grid-template-columns:1fr}
  .sf-toolbar .sf-filters-btn{display:inline-flex}
  .sf-filters{position:fixed;top:0;left:0;bottom:0;max-height:none;width:min(320px,88%);z-index:43;border-radius:0;transform:translateX(-100%);transition:transform .2s}
  .sf-filters-on .sf-filters{transform:none}
  .sf-filters-head{display:flex}
}
@media (max-width:760px){
  .sf-hero-split,.sf-co,.sf-foot-in,.sf-about-block.has-img,.sf-info{grid-template-columns:1fr}
  .sf-info-nav{position:static;order:2}
  .sf-info.ip-tabs .sf-info-nav{order:0}
  .sf-cpage-cols,.sf-cpage.v-map .sf-cpage-cols,.sf-cform-grid{grid-template-columns:minmax(0,1fr)}
  .sf-cmap,.sf-cmap iframe{min-height:240px}
  .sf-cpage.v-map .sf-cpage-hero .sf-cmap,.sf-cpage.v-map .sf-cpage-hero .sf-cmap iframe{min-height:260px;height:260px}
  .sf-cpage.v-map .sf-cpage-hero+.sf-cpage-head{margin:-60px 12px 0;padding:18px}
  .fq-columns .sf-view .sf-faq{column-count:1}
  .ab-banner .sf-view .sf-about-block .sf-about-img{aspect-ratio:16/9}
  .sf-info-body .sf-doc{padding:20px}
  .sf-pd,.pd-full .sf-pd,.sf-modal .sf-pd{grid-template-columns:1fr;grid-template-areas:"g" "i" "s"}
  .sf-pd-gallery{position:static}
  .pd-stacked .sf-pd-side{grid-template-columns:1fr}
  .sf-grid.as-list{grid-template-columns:1fr}
  .sf-sort-l{font-size:0;gap:0}
  .sf-sort-l select{font-size:13px}
  .card-list .sf-grid{grid-template-columns:1fr}
  .sf-steps span{font-size:10px}
  .sf-hero-split{padding:16px;gap:16px}
  .sf-co-sum{position:static;order:-1}
  .sf-modal{padding:20px 16px}
  .hero-promo .sf-hero-in img,.hero-promo .sf-slide.has-txt img,.tpl-home.hero-promo .sf-hero-in img,.tpl-home.hero-promo .sf-slide.has-txt img{inset:0;width:100%;height:100%;aspect-ratio:auto;border-radius:0;box-shadow:none;opacity:.16;-webkit-mask-image:none;mask-image:none}
  .hero-promo .sf-hero-txt,.hero-promo .sf-slide.has-txt .sf-slide-txt{max-width:none;padding:28px 22px}
  .hero-promo .sf-hero-in,.hero-promo .sf-slider{min-height:300px}
  .hero-promo .sf-slider{height:320px}
}
@media (max-width:640px){
  .sf-cart-btn .lbl{display:none}
  .sf-grid,.card-modern .sf-grid,.card-market .sf-grid,.card-shelf .sf-grid,.card-fashion .sf-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
  .hd-market .sf-head-in,.hd-store .sf-head-in{padding:10px 12px;gap:8px}
  .hd-market .sf-icon-btn small,.hd-store .sf-icon-btn small{display:none}
  .hd-market .sf-search-go span,.hd-store .sf-search-go span{display:none}
  .hd-market .sf-search-go,.hd-store .sf-search-go{padding:0 14px}
  .sf-specs th{width:110px}
  .sf-tab-panel{padding:16px}
  .sf-hero-txt,.sf-slide-txt{padding:20px}
  .sf-slider{aspect-ratio:4/3}
  .hero-full .sf-slider,.hero-full .sf-hero-in{min-height:260px}
  .hd-centered .sf-head-in{grid-template-columns:auto 1fr auto;grid-template-areas:"menu brand icons" "search search search"}
  .hd-centered .sf-brand{font-size:18px}
  .sf-head-in{flex-wrap:wrap;gap:8px}
  .sf-search{order:5;flex-basis:100%;max-width:none;margin:0}
  .sf-head-icons{margin-left:auto}
  .card-list .sf-card-img{width:100px;min-height:100px}
  .sf-banner-txt{padding:22px}
  .sf-wa-float{width:50px;height:50px;font-size:26px;right:14px;bottom:14px}
  .sf-row{grid-template-columns:repeat(2,minmax(0,1fr))}
  .hd-minimal .sf-search{max-width:none}
  .sf-form-2{grid-template-columns:1fr}
  .ft-minimal .sf-foot{flex-direction:column;gap:6px}
  .hd-promo .sf-icon-btn small,.hd-pills .sf-icon-btn small{display:none}
  .hd-promo .sf-head-in,.hd-pills .sf-head-in{padding:10px 12px}
  .hd-pills .sf-cart-btn{border:0;padding-left:6px}
  .hd-overlay .sf-brand{position:static;transform:none;font-size:18px}
  .hd-overlay .sf-head-in{padding:12px}
  .hd-inline .sf-head-in{min-height:0;padding:10px 12px}
  .card-shelf .sf-card-title{font-size:14px}
  .card-shelf .sf-price{font-size:15px}
}

/* ── Loading screen (ld-*): hidden when the page has loaded (sf-loaded on <html>). No CSS timeout animation here:
   Firefox skips the fade-out transition while one is pending, so the screen stayed up until it ran. ── */
.sf-loader{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:var(--bg);transition:opacity .45s ease,visibility .45s}
.sf-loaded .sf-loader{opacity:0;visibility:hidden;pointer-events:none}
.sf-loader-spin{width:42px;height:42px;border-radius:50%;border:3px solid color-mix(in srgb,var(--accent) 18%,transparent);border-top-color:var(--accent);animation:sfSpin .8s linear infinite}
.sf-loader-logo{width:84px;height:84px;object-fit:contain;border-radius:18px;animation:sfPulse 1.4s ease-in-out infinite}
.sf-loader-name{font-family:var(--font-head);font-weight:var(--head-weight);font-size:26px;color:var(--text);letter-spacing:.02em;animation:sfPulse 1.4s ease-in-out infinite}
.sf-loader-dots{display:flex;gap:8px}
.sf-loader-dots i{width:12px;height:12px;border-radius:50%;background:var(--accent);animation:sfBounce .9s ease-in-out infinite}
.sf-loader-dots i:nth-child(2){animation-delay:.15s}
.sf-loader-dots i:nth-child(3){animation-delay:.3s}
.ld-bar .sf-loader{background:transparent;pointer-events:none;align-items:flex-start;justify-content:flex-start}
.sf-loader-bar{display:block;height:3px;width:0;background:var(--accent);box-shadow:0 0 8px var(--accent);animation:sfBar 2.2s cubic-bezier(.1,.7,.2,1) forwards}
.sf-loaded .sf-loader-bar{width:100%;animation:none;transition:width .3s ease}
.ld-fade{animation:sfPageIn .7s ease both}
@keyframes sfSpin{to{transform:rotate(360deg)}}
@keyframes sfPulse{0%,100%{opacity:.55;transform:scale(.94)}50%{opacity:1;transform:scale(1)}}
@keyframes sfBounce{0%,80%,100%{transform:translateY(0);opacity:.5}40%{transform:translateY(-10px);opacity:1}}
@keyframes sfBar{0%{width:0}100%{width:85%}}
@keyframes sfPageIn{from{opacity:0}to{opacity:1}}

/* ── Animations (mo-*): the script marks sections and cards with data-rv and adds rv-in as they scroll into view ── */
:is(.mo-fade,.mo-rise,.mo-zoom,.mo-slide) [data-rv]{opacity:0;transition:opacity .65s ease,transform .65s cubic-bezier(.2,.7,.2,1);will-change:opacity,transform}
.mo-rise [data-rv]{transform:translateY(28px)}
.mo-zoom [data-rv]{transform:scale(.94)}
.mo-slide [data-rv]{transform:translateX(-36px)}
:is(.mo-fade,.mo-rise,.mo-zoom,.mo-slide) [data-rv].rv-in{opacity:1;transform:none}
.rv-reset [data-rv]{transition:none!important}
@media (prefers-reduced-motion:reduce){
  .sf-loader *,.ld-fade{animation:none!important}
  [data-rv]{opacity:1!important;transform:none!important;transition:none!important}
}

/* ── Chat box (chat-*): floating helper. Fonts and corners come from the look (tpl-*); the colour is the
   chat colour (--cc, brand colour unless the owner picks one), with readable text on it (--cc-on) and the
   icon colour (--cc-ic). Sizes: btn-* button, win-* window; shapes: shape-*. ── */
.sf-chat{--chat-r:max(10px,var(--radius));--btn:58px;--win-w:370px;--win-h:580px;--cc-ic:var(--cc-icx,var(--cc-on));--cc-ink:color-mix(in srgb,var(--cc) 72%,var(--text));position:fixed;right:18px;bottom:calc(18px + env(safe-area-inset-bottom));z-index:46;font-family:var(--font);display:flex;flex-direction:column;align-items:flex-end}
.sf-chat.pos-left{right:auto;left:18px;align-items:flex-start}
.sf-chat.btn-sm{--btn:48px}
.sf-chat.btn-lg{--btn:68px}
.sf-chat.win-sm{--win-w:330px;--win-h:480px}
.sf-chat.win-lg{--win-w:430px;--win-h:680px}
.sf-chat.box-circle{--chat-r:22px}
.sf-chat.box-square{--chat-r:4px}
.sf-chat-btn{position:relative;display:flex;align-items:center;justify-content:center;gap:9px;height:var(--btn);min-width:var(--btn);padding:0 calc(var(--btn) * .3);border:0;border-radius:999px;background:var(--cc);color:var(--cc-ic);font:inherit;font-weight:700;font-size:calc(var(--btn) * .26);cursor:pointer;box-shadow:0 10px 28px color-mix(in srgb,var(--cc) 38%,rgba(0,0,0,.22));transition:transform .15s,box-shadow .15s}
.shape-rounded .sf-chat-btn{border-radius:calc(var(--btn) * .3)}
.shape-square .sf-chat-btn{border-radius:6px}
.sf-chat-btn:hover{transform:translateY(-2px)}
.sf-chat-btn .fa{font-size:calc(var(--btn) * .38)}
.sf-chat-btn .ic-x,.sf-chat.open .sf-chat-btn .ic-open,.sf-chat.open .sf-chat-btn .sf-chat-lbl,.sf-chat-lbl:empty{display:none}
.sf-chat.open .sf-chat-btn .ic-x{display:inline-block}
.sf-chat.open .sf-chat-btn{padding:0;width:var(--btn)}
.sf-chat-ping{position:absolute;top:1px;right:1px;width:14px;height:14px;border-radius:50%;background:#ef4444;border:2px solid #fff;display:none}
.sf-chat.ping:not(.open) .sf-chat-ping{display:block}
.sf-chat-teaser{position:relative;margin-bottom:12px;max-width:min(270px,calc(100vw - 36px));background:var(--card);color:var(--text);border:1px solid var(--border);border-radius:var(--chat-r);border-bottom-right-radius:4px;padding:12px 32px 12px 14px;font-size:14px;line-height:1.45;box-shadow:0 14px 36px rgba(0,0,0,.18);cursor:pointer;animation:sfChatIn .3s ease both}
.pos-left .sf-chat-teaser{border-bottom-right-radius:var(--chat-r);border-bottom-left-radius:4px}
.sf-chat-teaser b{display:block;font-family:var(--font-head);font-weight:var(--head-weight);margin-bottom:2px}
.sf-chat-teaser .sf-chat-tx{position:absolute;top:4px;right:6px;border:0;background:none;color:var(--muted);font-size:18px;line-height:1;cursor:pointer;padding:4px}
.sf-chat.open .sf-chat-teaser{display:none}
/* Window */
.sf-chat-win{position:absolute;bottom:calc(var(--btn) + 16px);right:0;width:min(var(--win-w),calc(100vw - 36px));height:min(var(--win-h),calc(100vh - var(--btn) - 60px));height:min(var(--win-h),calc(100dvh - var(--btn) - 60px));display:flex;flex-direction:column;background:var(--card);color:var(--text);border:1px solid var(--border);border-radius:var(--chat-r);box-shadow:0 24px 64px rgba(0,0,0,.24);overflow:hidden;opacity:0;visibility:hidden;pointer-events:none;transform:translateY(14px) scale(.98);transform-origin:bottom right;transition:opacity .18s,transform .18s,visibility 0s .18s}
.pos-left .sf-chat-win{right:auto;left:0;transform-origin:bottom left}
.sf-chat.open .sf-chat-win{opacity:1;visibility:visible;pointer-events:auto;transform:none;transition:opacity .18s,transform .18s}
.sf-chat-head{display:flex;align-items:center;flex-wrap:wrap;gap:11px;padding:13px 12px 13px 16px;background:var(--cc);color:var(--cc-on);flex-shrink:0}
.sf-chat-av{width:40px;height:40px;border-radius:50%;background:color-mix(in srgb,var(--cc-on) 18%,transparent);color:var(--cc-ic);display:grid;place-items:center;font-size:18px;flex-shrink:0;overflow:hidden}
.sf-chat-av img,.sf-chat-mav img{width:100%;height:100%;object-fit:contain;background:#fff;padding:3px}
.sf-chat-who{flex:1;min-width:0;line-height:1.3}
.sf-chat-who b{display:block;font-family:var(--font-head);font-weight:var(--head-weight);font-size:15.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sf-chat-who small{display:flex;align-items:center;gap:6px;font-size:12px;opacity:.85}
.sf-chat-who small i{width:7px;height:7px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 2px rgba(34,197,94,.3)}
.sf-chat-x{width:34px;height:34px;border:0;border-radius:50%;background:none;color:inherit;font-size:24px;line-height:1;cursor:pointer;opacity:.85;flex-shrink:0}
.sf-chat-x:hover{background:color-mix(in srgb,currentColor 14%,transparent);opacity:1}
.sf-chat-hello{display:none}
.sf-chat-body{flex:1;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:16px 14px 10px;display:flex;flex-direction:column;gap:10px;background:color-mix(in srgb,var(--text) 3%,var(--card))}
.sf-chat-msg{position:relative;max-width:86%;padding:10px 13px;border-radius:calc(var(--chat-r) * .9);font-size:14px;line-height:1.5;overflow-wrap:anywhere;animation:sfChatIn .22s ease both}
.sf-chat-msg.bot{align-self:flex-start;background:var(--card);color:var(--text);border:1px solid var(--border);border-bottom-left-radius:4px}
.sf-chat-msg.me{align-self:flex-end;background:var(--cc);color:var(--cc-on);border-bottom-right-radius:4px}
.sf-chat-msg p{margin:0}
.sf-chat-msg p+p{margin-top:6px}
.sf-chat-msg a{color:var(--cc-ink);font-weight:600}
.sf-chat-msg.me a{color:inherit}
.sf-chat-msg ul{margin:4px 0 0;padding-left:18px}
.sf-chat-mav{display:none}
.sf-chat-acts{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
.sf-chat .sf-chat-act{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border:0;border-radius:var(--btn-radius);background:var(--cc);color:var(--cc-on);font:inherit;font-size:12.5px;font-weight:600;text-decoration:none;cursor:pointer}
.sf-chat .sf-chat-act.alt{background:transparent;color:var(--cc-ink);border:1px solid color-mix(in srgb,var(--cc) 45%,var(--border))}
.sf-chat .sf-chat-act.wa{background:#25d366;color:#fff}
.sf-chat-typing{display:flex;gap:4px;padding:14px}
.sf-chat-typing i{width:7px;height:7px;border-radius:50%;background:var(--muted);animation:sfChatDot 1s ease-in-out infinite}
.sf-chat-typing i:nth-child(2){animation-delay:.15s}
.sf-chat-typing i:nth-child(3){animation-delay:.3s}
.sf-chat-contact{display:grid;gap:6px;margin-top:10px}
.sf-chat .sf-chat-contact>*{display:flex;gap:10px;align-items:flex-start;padding:8px 10px;border:1px solid var(--border);border-radius:calc(var(--chat-r) * .7);background:color-mix(in srgb,var(--text) 2%,var(--card));color:var(--text);font-size:13px;font-weight:400;text-decoration:none;line-height:1.4}
.sf-chat .sf-chat-contact a:hover{border-color:color-mix(in srgb,var(--cc) 55%,var(--border))}
.sf-chat-contact i{width:16px;flex-shrink:0;text-align:center;color:var(--cc-ink);margin-top:2px}
.sf-chat-contact .fa-whatsapp{color:#25d366}
.sf-chat-contact b{display:block;font-size:11.5px;color:var(--muted);font-weight:600}
.sf-chat-prods{display:grid;gap:6px;margin-top:10px}
.sf-chat .sf-chat-prod{display:flex;gap:10px;align-items:center;padding:6px;border:1px solid var(--border);border-radius:calc(var(--chat-r) * .7);background:var(--card);color:var(--text);font-weight:400;text-decoration:none}
.sf-chat .sf-chat-prod:hover{border-color:color-mix(in srgb,var(--cc) 55%,var(--border))}
.sf-chat-prod-img{width:46px;height:46px;flex-shrink:0;border-radius:calc(var(--chat-r) * .5);background:color-mix(in srgb,var(--text) 6%,var(--card)) center/cover no-repeat;display:grid;place-items:center;color:var(--muted)}
.sf-chat-prod span{min-width:0}
.sf-chat-prod b{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-size:13px;line-height:1.3}
.sf-chat-prod small{font-size:12.5px;color:var(--cc-ink);font-weight:700}
.sf-chat-prod small em{font-style:normal;font-weight:500;color:var(--muted)}
/* Suggested questions: wrap onto two rows (scroll if there are more), never cut off */
.sf-chat-sugg{display:flex;flex-wrap:wrap;gap:6px;padding:8px 12px 6px;max-height:84px;overflow-y:auto;flex-shrink:0;background:color-mix(in srgb,var(--text) 3%,var(--card));border-top:1px solid color-mix(in srgb,var(--border) 60%,transparent)}
.sf-chat-sugg:empty{display:none}
.sf-chat-chip{max-width:100%;padding:6px 12px;border-radius:999px;border:1px solid color-mix(in srgb,var(--cc) 35%,var(--border));background:color-mix(in srgb,var(--cc) 7%,var(--card));color:var(--text);font:inherit;font-size:12.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;cursor:pointer;transition:background .12s,color .12s,border-color .12s}
.sf-chat .sf-chat-chip:hover,.sf-chat .sf-chat-chip:focus-visible{background:var(--cc);border-color:var(--cc);color:var(--cc-on)}
.sf-chat-qcards{display:grid;gap:7px;animation:sfChatIn .22s ease both}
.sf-chat-qcards>b{font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin:4px 2px 0}
.sf-chat-qcard{display:flex;align-items:center;gap:10px;width:100%;padding:11px 13px;border:1px solid var(--border);border-radius:calc(var(--chat-r) * .8);background:var(--card);color:var(--text);font:inherit;font-size:13.5px;font-weight:600;text-align:left;cursor:pointer;transition:border-color .12s,transform .12s}
.sf-chat-qcard:hover{border-color:var(--cc);transform:translateX(2px)}
.sf-chat-qcard i{color:var(--cc-ink);margin-left:auto;font-size:12px}
.sf-chat-form{display:flex;gap:8px;padding:10px 12px 12px;border-top:1px solid var(--border);background:var(--card);flex-shrink:0}
.sf-chat-form input{flex:1;min-width:0;padding:10px 15px;border:1px solid var(--border);border-radius:999px;background:color-mix(in srgb,var(--text) 3%,var(--card));color:var(--text);font:inherit;font-size:16px;outline:none}
@media (min-width:561px){.sf-chat-form input{font-size:14px}}
.sf-chat-form input::placeholder{color:var(--muted)}
.sf-chat-form input:focus{border-color:var(--cc)}
.sf-chat-form button{width:42px;height:42px;flex-shrink:0;border:0;border-radius:50%;background:var(--cc);color:var(--cc-ic);font-size:15px;cursor:pointer}

/* Welcome card: a big greeting header with the contact buttons, question cards in the chat */
.chat-card .sf-chat{--win-w:380px}
.chat-card .sf-chat.win-sm{--win-w:340px}
.chat-card .sf-chat.win-lg{--win-w:440px}
.chat-card .sf-chat-head{padding:16px 14px 18px 18px;background:linear-gradient(145deg,var(--cc),color-mix(in srgb,var(--cc) 55%,#000))}
.chat-card .sf-chat-hello{display:block;flex-basis:100%;padding-top:4px}
.chat-card .sf-chat-hello b{display:block;font-family:var(--font-head);font-weight:var(--head-weight);font-size:24px;line-height:1.2}
.chat-card .sf-chat-hello p{margin:5px 0 0;font-size:13.5px;opacity:.9;line-height:1.45}
.chat-card .sf-chat-hello .sf-chat-acts{margin-top:12px}
.chat-card .sf-chat .sf-chat-hello .sf-chat-act{background:color-mix(in srgb,var(--cc-on) 16%,transparent);color:var(--cc-on)}

/* Minimal: light header and button, thin lines */
.chat-minimal .sf-chat-btn{background:var(--card);color:var(--cc-icx,var(--cc-ink));border:1px solid var(--border);box-shadow:0 8px 24px rgba(0,0,0,.12)}
.chat-minimal .sf-chat-win{box-shadow:0 16px 44px rgba(0,0,0,.14)}
.chat-minimal .sf-chat-head{background:var(--card);color:var(--text);border-bottom:1px solid var(--border)}
.chat-minimal .sf-chat-av{background:color-mix(in srgb,var(--cc) 12%,var(--card));color:var(--cc-icx,var(--cc-ink))}
.chat-minimal .sf-chat-body,.chat-minimal .sf-chat-sugg{background:var(--card)}
.chat-minimal .sf-chat-msg.bot{background:color-mix(in srgb,var(--text) 5%,var(--card));border-color:transparent}

/* Side panel: full height from the side of the screen */
.chat-side .sf-chat-win{position:fixed;top:0;bottom:0;right:0;width:min(calc(var(--win-w) + 40px),100vw);height:auto;border-radius:0;border-width:0 0 0 1px;transform:translateX(100%);box-shadow:-20px 0 60px rgba(0,0,0,.2)}
.chat-side .sf-chat.pos-left .sf-chat-win{right:auto;left:0;border-width:0 1px 0 0;transform:translateX(-100%)}
.chat-side .sf-chat.open .sf-chat-win{transform:none}
.chat-side .sf-chat.open .sf-chat-btn{display:none}

/* Messenger: pill bubbles and the helper's picture beside each answer */
.chat-messenger .sf-chat-win{border-radius:max(18px,var(--chat-r))}
.chat-messenger .sf-chat-head{background:var(--card);color:var(--text);border-bottom:1px solid var(--border)}
.chat-messenger .sf-chat-av{background:var(--cc);color:var(--cc-ic)}
.chat-messenger .sf-chat-body,.chat-messenger .sf-chat-sugg{background:var(--card)}
.chat-messenger .sf-chat-msg{border-radius:20px;padding:9px 14px}
.chat-messenger .sf-chat-msg.bot{margin-left:34px;max-width:calc(86% - 34px);background:color-mix(in srgb,var(--text) 6%,var(--card));border:0;border-bottom-left-radius:6px}
.chat-messenger .sf-chat-msg.me{border-bottom-right-radius:6px}
.chat-messenger .sf-chat-mav{display:grid;place-items:center;position:absolute;left:-34px;bottom:0;width:26px;height:26px;border-radius:50%;overflow:hidden;background:var(--cc);color:var(--cc-ic);font-size:12px}
.chat-messenger .sf-chat-sugg{justify-content:center}

/* Gradient: colour-fade header with a soft curve, glowing button, colourful replies */
.chat-gradient .sf-chat{--cc-grad:linear-gradient(135deg,var(--cc),color-mix(in srgb,var(--cc) 50%,#ec4899))}
.chat-gradient .sf-chat-btn,.chat-gradient .sf-chat-form button,.chat-gradient .sf-chat-msg.me{background:var(--cc-grad)}
.chat-gradient .sf-chat-btn{animation:sfChatGlow 2.6s ease-in-out infinite}
.chat-gradient .sf-chat-head{background:var(--cc-grad);padding-bottom:24px;border-radius:0 0 50% 50% / 0 0 22px 22px;position:relative;z-index:1}
.chat-gradient .sf-chat-body{margin-top:-14px;padding-top:26px}
.chat-gradient .sf-chat-msg.bot{border:0;box-shadow:0 2px 10px rgba(0,0,0,.06)}

/* Dark: a dark window with the chat colour as the highlight */
.chat-dark .sf-chat-win,.chat-dark .sf-chat-teaser{--card:#161823;--text:#e8e9f3;--muted:#9aa0bd;--border:#2a2d40;--cc-ink:color-mix(in srgb,var(--cc) 65%,#fff);color-scheme:dark}
.chat-dark .sf-chat-head{background:#1d2030;color:#e8e9f3;border-bottom:3px solid var(--cc)}
.chat-dark .sf-chat-av{background:var(--cc);color:var(--cc-ic)}
.chat-dark .sf-chat-body,.chat-dark .sf-chat-sugg{background:#11131c}
.chat-dark .sf-chat-msg.bot{background:#1f2231}
.chat-dark .sf-chat-btn{box-shadow:0 10px 28px rgba(0,0,0,.4)}

/* Bold outline: thick lines and hard shadows */
.chat-outline .sf-chat-win{border:2px solid var(--text);box-shadow:6px 6px 0 var(--text)}
.chat-outline .sf-chat-btn{border:2px solid var(--text);box-shadow:4px 4px 0 var(--text)}
.chat-outline .sf-chat-btn:hover{transform:translate(-1px,-1px);box-shadow:5px 5px 0 var(--text)}
.chat-outline .sf-chat-head{border-bottom:2px solid var(--text)}
.chat-outline .sf-chat-msg{border:2px solid var(--text)}
.chat-outline .sf-chat-msg.me{box-shadow:3px 3px 0 var(--text)}
.chat-outline .sf-chat-chip,.chat-outline .sf-chat-form input,.chat-outline .sf-chat-qcard{border:2px solid var(--text)}
.chat-outline .sf-chat-form{border-top:2px solid var(--text)}
/* Message box shape set by the store owner wins over the design's own corners */
.chat-messenger .sf-chat.box-circle .sf-chat-win,.chat-messenger .sf-chat.box-square .sf-chat-win{border-radius:var(--chat-r)}
.chat-messenger .sf-chat.box-square .sf-chat-msg{border-radius:var(--chat-r)}

/* Tablets and small laptops: keep the window clear of the screen edges */
@media (max-width:900px){.sf-chat.win-lg{--win-w:400px;--win-h:620px}}
/* Phones: the chat opens as a full-width sheet; the button hides while it is open */
@media (max-width:560px){
  .sf-chat{right:14px;bottom:calc(14px + env(safe-area-inset-bottom))}
  .sf-chat.pos-left{left:14px}
  .sf-chat.btn-lg{--btn:60px}
  .sf-chat-win,.chat-side .sf-chat-win{position:fixed;left:8px;right:8px;top:auto;bottom:calc(8px + env(safe-area-inset-bottom));width:auto;height:calc(100vh - 16px);height:calc(100dvh - 16px - env(safe-area-inset-bottom));border-width:1px;border-radius:var(--chat-r)}
  .sf-chat.win-sm .sf-chat-win{height:min(520px,calc(100dvh - 16px))}
  .chat-side .sf-chat-win{inset:0;height:auto;border:0;border-radius:0;transform:translateY(100%)}
  .pos-left .sf-chat-win{left:8px}
  .sf-chat.open .sf-chat-btn{display:none}
  .sf-chat-msg{max-width:90%}
  .chat-card .sf-chat-hello b{font-size:21px}
}
/* Short screens (landscape phones): smaller header, more room for messages */
@media (max-height:520px){
  .sf-chat-head{padding-top:8px;padding-bottom:8px}
  .chat-card .sf-chat-hello p,.chat-card .sf-chat-hello .sf-chat-acts{display:none}
  .sf-chat-sugg{max-height:44px}
}
@keyframes sfChatIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
@keyframes sfChatDot{0%,80%,100%{transform:translateY(0);opacity:.45}40%{transform:translateY(-4px);opacity:1}}
@keyframes sfChatGlow{0%,100%{box-shadow:0 8px 24px color-mix(in srgb,var(--cc) 40%,transparent)}50%{box-shadow:0 8px 34px color-mix(in srgb,var(--cc) 75%,transparent),0 0 0 6px color-mix(in srgb,var(--cc) 14%,transparent)}}
@media (prefers-reduced-motion:reduce){.sf-chat *{animation:none!important;transition:none!important}}
</style>
