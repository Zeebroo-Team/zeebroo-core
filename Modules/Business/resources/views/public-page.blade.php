@php
    /** @var \Modules\Business\Models\BusinessPublicPage $page */
    $primary = $page->primary_color ?: '#2563eb';
    $accent  = $page->accent_color ?: '#f59e0b';
    // Optional page background / text colours. Cards, muted text and lines are
    // derived from them so any pair stays readable on every template.
    $isDark = function (?string $hex): bool {
        $hex = ltrim((string) $hex, '#');
        if (strlen($hex) !== 6) return false;
        [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [0, 2, 4]);
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) < 140;
    };
    // Dark designs: a near-black main colour would vanish on the dark page, so lighten it
    $pageIsDark = $page->background_color ? $isDark($page->background_color) : in_array($template, ['tech', 'bold', 'luxe', 'auto'], true);
    if ($pageIsDark) {
        $hex = ltrim($primary, '#');
        if (strlen($hex) === 6) {
            [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [0, 2, 4]);
            if ((0.299 * $r + 0.587 * $g + 0.114 * $b) < 70) {
                $primary = sprintf('#%02x%02x%02x', ...array_map(fn ($c) => (int) round($c * .3 + 255 * .7), [$r, $g, $b]));
            }
        }
    }
    // Readable text on top of the main / highlight colour
    $onPrimary = $isDark($primary) ? '#ffffff' : '#111111';
    $onAccent  = $isDark($accent) ? '#ffffff' : '#111111';
    $customVars = '';
    if ($page->background_color) {
        $dark = $isDark($page->background_color);
        $text = $page->text_color ?: ($dark ? '#f4f4f5' : '#111827');
        $customVars = "--bg:{$page->background_color};--text:{$text};"
            . '--card:color-mix(in srgb,#fff ' . ($dark ? '7' : '70') . "%,{$page->background_color});"
            . '--muted:color-mix(in srgb,var(--text) 62%,var(--bg));--line:color-mix(in srgb,var(--text) 14%,var(--bg));'
            . ($dark ? '--shadow:0 0 0 1px var(--line);' : '');
    } elseif ($page->text_color) {
        $customVars = "--text:{$page->text_color};--muted:color-mix(in srgb,var(--text) 62%,var(--bg));";
    }
    // Web fonts per design (Google Fonts)
    $fonts = [
        'studio'  => 'family=Inter:wght@400;500;600;700',
        'minimal' => 'family=Inter:wght@400;500;600',
        'tech'    => 'family=Inter:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&family=JetBrains+Mono:wght@400;500;600',
        'modern'  => 'family=Plus+Jakarta+Sans:wght@400;500;600;700;800',
        'elegant' => 'family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500&family=Jost:wght@300;400;500',
        'bold'    => 'family=Archivo:wght@400;500;700;800;900',
        'fresh'   => 'family=Nunito:wght@400;600;700;800;900',
        'catalog' => 'family=Inter:wght@400;500;600;700',
        'luxe'      => 'family=Playfair+Display:ital,wght@0,400;0,500;1,400&family=Jost:wght@300;400;500',
        'organic'   => 'family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=DM+Sans:wght@400;500;700',
        'boutique'  => 'family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;700',
        'market'    => 'family=Poppins:wght@400;500;600;700;800',
        'editorial' => 'family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600',
        'pharmacy'  => 'family=Nunito+Sans:wght@400;600;700;800',
        'hardware'  => 'family=Barlow:wght@400;500;600&family=Barlow+Condensed:wght@600;700;800',
        'mobile'    => 'family=Manrope:wght@400;500;600;700;800',
        'electro'   => 'family=Inter:wght@400;500;600;700;800',
        'bistro'    => 'family=Lora:ital,wght@0,500;0,600;1,500;1,600&family=Work+Sans:wght@400;500;600',
        'auto'      => 'family=Rajdhani:wght@500;600;700&family=Inter:wght@400;500;600',
    ][$template] ?? null;
    // Thumbnail mode (template picker): no map, scripts or floating buttons
    $thumb = $thumb ?? false;
    $money = function ($v) use ($currency) {
        $n = number_format((float) $v, 2);
        if (! $currency['code']) return $n;
        return $currency['position'] === 'before' ? $currency['code'] . ' ' . $n : $n . ' ' . $currency['code'];
    };
    $fmtDate = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('j M Y') : null;
    $waDigits = $page->whatsapp ? preg_replace('/\D+/', '', $page->whatsapp) : null;
    $social = array_filter((array) ($page->social_links ?? []));
    $socialIcons = ['facebook' => 'fa-facebook-f', 'instagram' => 'fa-instagram', 'tiktok' => 'fa-tiktok', 'youtube' => 'fa-youtube', 'x' => 'fa-x-twitter', 'linkedin' => 'fa-linkedin-in'];
    $title = $page->seo_title ?: $page->title;
    $desc  = $page->seo_description ?: ($page->tagline ?: \Illuminate\Support\Str::limit($aboutText, 160));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
@if ($desc)<meta name="description" content="{{ $desc }}">@endif
@if ($isPreview)<meta name="robots" content="noindex">@endif
<meta property="og:title" content="{{ $title }}">
@if ($desc)<meta property="og:description" content="{{ $desc }}">@endif
@if ($page->background_url ?: $page->logo_url)<meta property="og:image" content="{{ $page->background_url ?: $page->logo_url }}">@endif
@if ($page->logo_url)<link rel="icon" href="{{ $page->logo_url }}">@endif
@if ($fonts)
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?{{ $fonts }}&display=swap">
@endif
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ── Base (also the Modern design) ───────────────────── */
body{--p:{{ $primary }};--a:{{ $accent }};--on-p:{{ $onPrimary }};--on-a:{{ $onAccent }};--bg:#f6f7fb;--card:#fff;--text:#0f172a;--muted:#64748b;--line:#e5e7eb;--radius:20px;--shadow:0 1px 2px rgba(15,23,42,.04),0 12px 32px -14px rgba(15,23,42,.16);--body:"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--head:var(--body);--mono:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;--btn-r:999px}
*{box-sizing:border-box}html{scroll-behavior:smooth}
body{margin:0;font:400 15.5px/1.6 var(--body);background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;text-rendering:optimizeLegibility;counter-reset:sec}
a{color:inherit}img{max-width:100%;display:block}
.wrap{max-width:1160px;margin:0 auto;padding:0 24px}
h1,h2,h3{font-family:var(--head);margin:0;letter-spacing:-.02em;font-weight:700;line-height:1.1}
.preview-bar{position:sticky;top:0;z-index:50;background:#111827;color:#fff;text-align:center;font:13px/1.4 system-ui,sans-serif;padding:7px 12px}
.preview-bar b{color:#fbbf24}

/* Header */
.hero{position:relative;overflow:hidden;color:#fff;background:linear-gradient(135deg,var(--p),color-mix(in srgb,var(--p) 50%,#000))}
.hero-bg{position:absolute;inset:0;background-size:cover;background-position:center}
.hero-bg::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.62),rgba(0,0,0,.15) 75%),linear-gradient(0deg,rgba(0,0,0,.35),transparent 55%)}
.hero-in{position:relative;z-index:1;padding:112px 24px 96px}
.hero-copy{display:flex;align-items:center;gap:28px}
.hero-text{min-width:0}
.hero-media{display:none}
.logo{width:112px;height:112px;border-radius:28px;background:#fff;object-fit:contain;padding:12px;box-shadow:0 18px 40px -12px rgba(0,0,0,.45);flex-shrink:0}
.hero h1{font-size:clamp(34px,5.4vw,60px);font-weight:800;letter-spacing:-.035em}
.hero .tag{margin:14px 0 0;font-size:clamp(16px,1.7vw,19px);opacity:.9;max-width:620px}
.actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:28px}
.btn{display:inline-flex;align-items:center;gap:8px;padding:12px 20px;border-radius:var(--btn-r);font-weight:600;font-size:14.5px;text-decoration:none;border:0;cursor:pointer;white-space:nowrap;transition:transform .15s,box-shadow .15s,background .15s,color .15s}
.btn:hover{transform:translateY(-1px)}
.btn-p{background:var(--a);color:var(--on-a)}
.btn-g{background:rgba(255,255,255,.14);color:#fff;backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);box-shadow:inset 0 0 0 1px rgba(255,255,255,.3)}
.btn-g:hover{background:rgba(255,255,255,.22)}
.btn-wa{background:#25d366;color:#fff}
nav.quick{position:sticky;top:0;z-index:40;background:color-mix(in srgb,var(--bg) 82%,transparent);backdrop-filter:saturate(180%) blur(18px);-webkit-backdrop-filter:saturate(180%) blur(18px);border-bottom:1px solid var(--line)}
nav.quick .wrap{display:flex;gap:2px;overflow-x:auto;scrollbar-width:none}
nav.quick .wrap::-webkit-scrollbar{display:none}
nav.quick a{padding:14px;font-size:13.5px;font-weight:500;color:var(--muted);text-decoration:none;white-space:nowrap;border-bottom:2px solid transparent;transition:color .15s,border-color .15s,background .15s}
nav.quick a:hover{color:var(--text);border-color:var(--p)}

/* Sections */
section.blk{padding:64px 0 8px;scroll-margin-top:56px}
.sec-head{counter-increment:sec;display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:24px}
.eyebrow{display:block;font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--p);margin-bottom:8px}
.sec-head h2{font-size:clamp(24px,3vw,32px);font-weight:800;letter-spacing:-.03em}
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

/* Product grid */
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:20px}
.prod{overflow:hidden;display:flex;flex-direction:column;transition:transform .25s,box-shadow .25s,border-color .25s}
.prod:hover{transform:translateY(-4px);box-shadow:0 2px 4px rgba(15,23,42,.04),0 24px 48px -18px rgba(15,23,42,.28)}
.prod .ph{position:relative;aspect-ratio:1;overflow:hidden;background:color-mix(in srgb,var(--p) 5%,#f1f3f7);display:flex;align-items:center;justify-content:center;color:color-mix(in srgb,var(--p) 40%,#a3aab8);font-size:40px}
.prod .ph img{width:100%;height:100%;object-fit:cover;transition:transform .6s cubic-bezier(.2,.7,.2,1)}
.prod:hover .ph img{transform:scale(1.05)}
.prod .off{position:absolute;top:12px;left:12px;background:#ef4444;color:#fff;font-size:11.5px;font-weight:700;letter-spacing:.02em;padding:5px 10px;border-radius:999px}
.prod .oos{position:absolute;top:12px;right:12px;background:rgba(15,23,42,.78);color:#fff;font-size:11px;font-weight:600;padding:4px 9px;border-radius:999px}
.prod .bd{padding:16px 18px 18px;display:flex;flex-direction:column;gap:4px;flex:1}
.prod .nm{font-weight:600;font-size:15.5px;line-height:1.35}
.prod .ds{color:var(--muted);font-size:13px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.price{margin-top:auto;padding-top:10px;display:flex;align-items:baseline;gap:8px;flex-wrap:wrap}
.price b{font-size:17px;font-weight:700;color:var(--p)}
.price s{color:var(--muted);font-size:13px}

/* Campaigns */
.camps{display:grid;gap:20px}
.camp{overflow:hidden;display:grid;grid-template-columns:minmax(0,300px) 1fr}
.camp .cimg{background:linear-gradient(135deg,var(--p),var(--a));min-height:220px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:54px}
.camp .cimg img{width:100%;height:100%;object-fit:cover}
.camp .cbd{padding:26px 28px;display:flex;flex-direction:column;gap:8px}
.camp .pill{align-self:flex-start;background:color-mix(in srgb,var(--a) 18%,transparent);color:color-mix(in srgb,var(--a) 55%,var(--text));font-weight:700;font-size:12.5px;padding:5px 12px;border-radius:999px}
.camp h3{font-size:24px;letter-spacing:-.025em}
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
.info h3 i{width:38px;height:38px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;background:color-mix(in srgb,var(--p) 12%,transparent);color:var(--p);font-size:15px}
.clist{list-style:none;margin:0;padding:0;display:grid;gap:14px}
.clist li{display:flex;gap:12px;align-items:flex-start}
.clist i{color:var(--p);width:18px;margin-top:5px;text-align:center}
.clist a{text-decoration:none;word-break:break-word}.clist a:hover{color:var(--p)}
.social{display:flex;flex-wrap:wrap;gap:8px;margin-top:20px}
.social a{width:40px;height:40px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:color-mix(in srgb,var(--p) 10%,transparent);color:var(--p);text-decoration:none;transition:background .15s,color .15s}
.social a:hover{background:var(--p);color:var(--on-p)}
.map{overflow:hidden}
.map iframe{display:block;width:100%;height:400px;border:0}
.map-ph{height:400px;display:flex;align-items:center;justify-content:center;font-size:56px;color:var(--muted);background:repeating-linear-gradient(45deg,color-mix(in srgb,var(--text) 4%,var(--bg)) 0 18px,color-mix(in srgb,var(--text) 7%,var(--bg)) 18px 36px)}
.map .mbar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;flex-wrap:wrap}
.map .mbar .btn{background:var(--p);color:var(--on-p)}
footer{margin-top:80px;padding:32px 0 96px;border-top:1px solid var(--line);color:var(--muted);font-size:13px}
footer .wrap{display:flex;justify-content:space-between;align-items:center;gap:8px 20px;flex-wrap:wrap}
footer .pw{opacity:.8}
.fab{position:fixed;right:20px;bottom:20px;z-index:60;width:56px;height:56px;border-radius:50%;background:#25d366;color:#fff;display:flex;align-items:center;justify-content:center;font-size:28px;box-shadow:0 10px 26px rgba(0,0,0,.25);text-decoration:none;transition:transform .15s}
.fab:hover{transform:scale(1.06)}

/* ── Studio: showroom look, big centred type, airy grey bands ── */
body.tpl-studio{--bg:#fff;--card:#f5f5f7;--text:#1d1d1f;--muted:#6e6e73;--line:#d2d2d7;--radius:28px;--shadow:none;--body:-apple-system,BlinkMacSystemFont,"Inter","Segoe UI",Roboto,sans-serif;--alt:color-mix(in srgb,var(--text) 4%,var(--bg))}
body.tpl-studio{font-size:16px;letter-spacing:-.01em}
body.tpl-studio .hero{background:var(--bg);color:var(--text);text-align:center}
body.tpl-studio .hero-bg{display:none}
body.tpl-studio .hero-in{padding:96px 24px 72px;display:flex;flex-direction:column;align-items:center}
body.tpl-studio .hero-copy{flex-direction:column;gap:24px}
body.tpl-studio .logo{width:84px;height:84px;border-radius:22px;padding:10px;box-shadow:0 0 0 1px var(--line),0 14px 32px -14px rgba(0,0,0,.22)}
body.tpl-studio .hero h1{font-size:clamp(42px,7.2vw,84px);font-weight:700;letter-spacing:-.045em;line-height:1.03}
body.tpl-studio .hero .tag{font-size:clamp(19px,2.3vw,26px);color:var(--muted);opacity:1;margin:16px auto 0;max-width:720px;letter-spacing:-.015em;line-height:1.35}
body.tpl-studio .actions{justify-content:center;gap:14px;margin-top:34px}
body.tpl-studio .btn{font-size:16px;font-weight:500;padding:12px 24px}
body.tpl-studio .btn:hover{transform:none}
body.tpl-studio .btn-p{background:var(--p);color:var(--on-p)}
body.tpl-studio .btn-p:hover{background:color-mix(in srgb,var(--p) 88%,#000)}
body.tpl-studio .btn-g{background:transparent;color:var(--p);box-shadow:inset 0 0 0 1px var(--p);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-studio .btn-g:hover{background:var(--p);color:var(--on-p)}
body.tpl-studio .hero-media{display:block;width:100%;margin-top:64px;border-radius:32px;overflow:hidden;aspect-ratio:21/9;background:var(--alt)}
body.tpl-studio .hero-media img{width:100%;height:100%;object-fit:cover}
body.tpl-studio nav.quick{background:color-mix(in srgb,var(--bg) 72%,transparent);border-color:color-mix(in srgb,var(--text) 8%,transparent)}
body.tpl-studio nav.quick a{font-size:12.5px;font-weight:400;color:var(--text);opacity:.8;border:0;padding:13px 16px}
body.tpl-studio nav.quick a:first-child{margin-left:auto}body.tpl-studio nav.quick a:last-child{margin-right:auto}
body.tpl-studio nav.quick a:hover{opacity:1;color:var(--p)}
body.tpl-studio section.blk{padding:104px 0;text-align:center}
body.tpl-studio main section.blk:nth-child(even){background:var(--alt);box-shadow:0 0 0 100vmax var(--alt);clip-path:inset(0 -100vmax)}
body.tpl-studio .card{background:var(--alt)}
body.tpl-studio main section.blk:nth-child(even) .card{background:var(--bg)}
body.tpl-studio .sec-head{justify-content:center;margin-bottom:52px}
body.tpl-studio .eyebrow{text-transform:none;letter-spacing:-.01em;font-size:19px;font-weight:600;margin-bottom:10px}
body.tpl-studio .sec-head h2{font-size:clamp(34px,4.8vw,56px);font-weight:700;letter-spacing:-.04em;line-height:1.06}
body.tpl-studio .sec-head .sub{font-size:clamp(17px,1.8vw,21px);margin-top:12px}
body.tpl-studio .grid{grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:22px}
body.tpl-studio .prod:hover{transform:scale(1.015);box-shadow:0 24px 50px -24px rgba(0,0,0,.28)}
body.tpl-studio .prod .ph{background:transparent;margin:24px 24px 0;border-radius:18px;aspect-ratio:1}
body.tpl-studio .prod .ph img{border-radius:18px}
body.tpl-studio .prod .bd{padding:22px 24px 30px;align-items:center}
body.tpl-studio .prod .nm{font-size:19px;font-weight:600;letter-spacing:-.02em}
body.tpl-studio .prod .ds{font-size:14px}
body.tpl-studio .price{justify-content:center}
body.tpl-studio .price b{color:var(--text);font-weight:500;font-size:16px}
body.tpl-studio .prod .off{background:var(--a);color:var(--on-a)}
body.tpl-studio .camp,body.tpl-studio .info,body.tpl-studio .map .mbar{text-align:left}
body.tpl-studio .camp .cbd{padding:34px 36px}
body.tpl-studio .camp h3{font-size:30px;letter-spacing:-.035em}
body.tpl-studio .citem{background:var(--bg)}
body.tpl-studio main section.blk:nth-child(even) .citem{background:var(--alt)}
body.tpl-studio .about{background:transparent!important;max-width:860px;margin:0 auto;padding:0;font-size:clamp(19px,2.1vw,24px);line-height:1.5;letter-spacing:-.02em;font-weight:500}
body.tpl-studio .info{padding:36px 38px}
body.tpl-studio .info h3{font-size:22px}
body.tpl-studio .info h3 i{border-radius:50%}
body.tpl-studio footer{margin-top:0;font-size:12px}

/* ── Minimal: pure white, hairlines, quiet type ── */
body.tpl-minimal{--bg:#fff;--card:#fff;--text:#111;--muted:#737373;--line:#e9e9e9;--radius:0px;--shadow:none;--body:"Inter",system-ui,-apple-system,"Segoe UI",sans-serif;--btn-r:999px}
body.tpl-minimal{font-size:15px;letter-spacing:-.005em}
body.tpl-minimal .hero{background:var(--bg);color:var(--text)}
body.tpl-minimal .hero-bg{display:none}
body.tpl-minimal .hero-in{padding:80px 24px 72px}
body.tpl-minimal .hero-copy{flex-direction:column;align-items:flex-start;gap:40px}
body.tpl-minimal .logo{width:56px;height:56px;border-radius:50%;padding:6px;box-shadow:0 0 0 1px var(--line)}
body.tpl-minimal .hero h1{font-size:clamp(38px,6.2vw,72px);font-weight:500;letter-spacing:-.05em;line-height:1.02;max-width:920px}
body.tpl-minimal .hero .tag{color:var(--muted);opacity:1;font-size:clamp(16px,1.6vw,19px);max-width:560px;margin-top:20px}
body.tpl-minimal .actions{margin-top:36px;gap:8px}
body.tpl-minimal .btn{font-weight:500;font-size:14px;padding:11px 20px}
body.tpl-minimal .btn:hover{transform:none}
body.tpl-minimal .btn-p{background:var(--text);color:var(--bg)}
body.tpl-minimal .btn-p:hover{opacity:.85}
body.tpl-minimal .btn-g,body.tpl-minimal .btn-wa{background:transparent;color:var(--text);box-shadow:inset 0 0 0 1px var(--line);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-minimal .btn-g:hover,body.tpl-minimal .btn-wa:hover{box-shadow:inset 0 0 0 1px var(--text)}
body.tpl-minimal .hero-media{display:block;margin-top:72px;aspect-ratio:16/7;overflow:hidden;background:color-mix(in srgb,var(--text) 4%,var(--bg))}
body.tpl-minimal .hero-media img{width:100%;height:100%;object-fit:cover}
body.tpl-minimal nav.quick{border-top:1px solid var(--line)}
body.tpl-minimal nav.quick a{font-size:13px}
body.tpl-minimal nav.quick a:hover{border-color:var(--text)}
body.tpl-minimal section.blk{padding:88px 0 0}
body.tpl-minimal .sec-head{border-top:1px solid var(--line);padding-top:20px;margin-bottom:40px;display:grid;grid-template-columns:minmax(0,200px) 1fr;gap:12px 24px;align-items:start}
body.tpl-minimal .sec-head>div{display:contents}
body.tpl-minimal .eyebrow{color:var(--muted);font-weight:500;letter-spacing:.02em;text-transform:none;font-size:13px;margin:6px 0 0;grid-row:1/3}
body.tpl-minimal .eyebrow::before{content:counter(sec,decimal-leading-zero) "  ";white-space:pre}
body.tpl-minimal .sec-head h2{font-size:clamp(24px,3vw,32px);font-weight:500;letter-spacing:-.035em}
body.tpl-minimal .sec-head .sub{margin-top:0;font-size:14.5px}
body.tpl-minimal .grid{gap:40px 20px}
body.tpl-minimal .prod{background:transparent}
body.tpl-minimal .prod:hover{transform:none;box-shadow:none}
body.tpl-minimal .prod .ph{background:color-mix(in srgb,var(--text) 4%,var(--bg));aspect-ratio:4/5;color:color-mix(in srgb,var(--text) 22%,var(--bg))}
body.tpl-minimal .prod .bd{padding:14px 0 0;gap:2px}
body.tpl-minimal .prod .nm{font-weight:500;font-size:14.5px}
body.tpl-minimal .price{padding-top:4px}
body.tpl-minimal .price b{color:var(--text);font-weight:500;font-size:14.5px}
body.tpl-minimal .prod .off,body.tpl-minimal .prod .oos{background:var(--bg);color:var(--text);border-radius:0;font-weight:500;font-size:11.5px}
body.tpl-minimal .camp,body.tpl-minimal .info,body.tpl-minimal .map{box-shadow:0 0 0 1px var(--line)}
body.tpl-minimal .camp .cimg{background:color-mix(in srgb,var(--text) 4%,var(--bg));color:color-mix(in srgb,var(--text) 22%,var(--bg))}
body.tpl-minimal .camp .pill{background:transparent;box-shadow:inset 0 0 0 1px var(--line);color:var(--text);font-weight:500}
body.tpl-minimal .camp h3{font-weight:500}
body.tpl-minimal .citem{border-radius:0}
body.tpl-minimal .citem .pr b{color:var(--text)}
body.tpl-minimal .about{padding:0 0 0 224px;font-size:clamp(18px,2vw,22px);line-height:1.6;letter-spacing:-.015em;max-width:1060px}
body.tpl-minimal .info h3{font-weight:500}
body.tpl-minimal .info h3 i{background:transparent;color:var(--text);width:auto}
body.tpl-minimal .clist i{color:var(--muted)}
body.tpl-minimal .social a{background:transparent;box-shadow:inset 0 0 0 1px var(--line);color:var(--text)}
body.tpl-minimal .social a:hover{background:var(--text);color:var(--bg)}
body.tpl-minimal .map .mbar .btn{background:var(--text);color:var(--bg)}
body.tpl-minimal .b-dots button.on{background:var(--text)}
body.tpl-minimal .rich a{color:var(--text)}

/* ── Tech: dark, glowing grid, mono details ── */
body.tpl-tech{--bg:#07090e;--card:#0c1017;--text:#e6ebf2;--muted:#8a94a6;--line:#1b2230;--radius:16px;--shadow:none;--body:"Inter",system-ui,sans-serif;--head:"Space Grotesk","Inter",sans-serif;--mono:"JetBrains Mono",ui-monospace,Menlo,monospace;--btn-r:10px;--grid:color-mix(in srgb,var(--text) 6%,transparent)}
body.tpl-tech .hero{background:var(--bg);color:var(--text);border-bottom:1px solid var(--line)}
body.tpl-tech .hero::before{content:"";position:absolute;inset:0;background-image:linear-gradient(var(--grid) 1px,transparent 1px),linear-gradient(90deg,var(--grid) 1px,transparent 1px);background-size:48px 48px;background-position:center top;-webkit-mask-image:radial-gradient(ellipse 75% 80% at 50% 0%,#000 25%,transparent 75%);mask-image:radial-gradient(ellipse 75% 80% at 50% 0%,#000 25%,transparent 75%)}
body.tpl-tech .hero::after{content:"";position:absolute;top:-260px;left:50%;width:min(1000px,120vw);height:560px;transform:translateX(-50%);background:radial-gradient(closest-side,color-mix(in srgb,var(--p) 42%,transparent),transparent);pointer-events:none}
body.tpl-tech .hero-bg{display:none}
body.tpl-tech .hero-in{padding:112px 24px 96px;display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);gap:56px;align-items:center}
body.tpl-tech .hero-in:not(:has(.hero-media)){grid-template-columns:1fr}
body.tpl-tech .hero-copy{flex-direction:column;align-items:flex-start;gap:28px}
body.tpl-tech .logo{width:64px;height:64px;border-radius:16px;padding:8px;box-shadow:0 0 0 1px var(--line),0 0 44px -6px color-mix(in srgb,var(--p) 70%,transparent)}
body.tpl-tech .hero h1{font-size:clamp(40px,6vw,72px);font-weight:700;letter-spacing:-.045em;line-height:1.02;background:linear-gradient(180deg,var(--text) 35%,color-mix(in srgb,var(--text) 50%,var(--p)));-webkit-background-clip:text;background-clip:text;color:transparent}
body.tpl-tech .hero .tag{color:var(--muted);opacity:1;font-size:clamp(16px,1.7vw,19px);margin-top:18px}
body.tpl-tech .actions{margin-top:32px}
body.tpl-tech .btn{font-size:14px;font-weight:600;padding:12px 18px}
body.tpl-tech .btn-p{background:var(--p);color:var(--on-p);box-shadow:inset 0 1px 0 rgba(255,255,255,.25),0 10px 32px -8px color-mix(in srgb,var(--p) 75%,transparent)}
body.tpl-tech .btn-g{background:color-mix(in srgb,var(--text) 4%,transparent);color:var(--text);box-shadow:inset 0 0 0 1px var(--line);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-tech .btn-g:hover{box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--p) 65%,var(--line))}
body.tpl-tech .hero-media{display:block;position:relative;border-radius:20px;padding:1px;background:linear-gradient(140deg,color-mix(in srgb,var(--p) 80%,transparent),var(--line) 45%,color-mix(in srgb,var(--a) 50%,transparent));box-shadow:0 40px 90px -40px color-mix(in srgb,var(--p) 70%,transparent)}
body.tpl-tech .hero-media img{width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:19px}
body.tpl-tech nav.quick{background:color-mix(in srgb,var(--bg) 78%,transparent)}
body.tpl-tech nav.quick a{font:500 12px/1 var(--mono);letter-spacing:.06em;text-transform:uppercase;padding:17px 14px}
body.tpl-tech nav.quick a:hover{color:var(--text);border-color:var(--p)}
body.tpl-tech section.blk{padding:80px 0 8px}
body.tpl-tech .eyebrow{font:500 12px/1 var(--mono);letter-spacing:.06em;color:var(--p);margin-bottom:14px}
body.tpl-tech .eyebrow::before{content:counter(sec,decimal-leading-zero) " / ";color:var(--muted)}
body.tpl-tech .sec-head h2{font-size:clamp(28px,3.6vw,40px);font-weight:600;letter-spacing:-.035em}
body.tpl-tech .card{background:linear-gradient(180deg,color-mix(in srgb,var(--text) 3%,var(--card)),var(--card));box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-tech .prod:hover{transform:translateY(-3px);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--p) 60%,var(--line)),0 24px 60px -24px color-mix(in srgb,var(--p) 55%,transparent)}
body.tpl-tech .prod .ph{margin:1px 1px 0;border-radius:15px 15px 0 0;background:radial-gradient(circle at 50% 35%,color-mix(in srgb,var(--p) 16%,transparent),transparent 70%),color-mix(in srgb,var(--text) 2%,var(--bg));color:color-mix(in srgb,var(--p) 50%,var(--muted))}
body.tpl-tech .prod .nm{font-weight:500}
body.tpl-tech .price b{font-family:var(--mono);color:var(--text);font-weight:600;font-size:15px}
body.tpl-tech .price s{font-family:var(--mono);font-size:12px}
body.tpl-tech .prod .off,body.tpl-tech .camp .pill{font:600 11px/1.3 var(--mono);letter-spacing:.03em;background:color-mix(in srgb,var(--a) 16%,var(--bg));color:var(--a);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--a) 40%,transparent);border-radius:6px}
body.tpl-tech .prod .oos{font:500 11px/1.3 var(--mono);border-radius:6px;background:rgba(0,0,0,.7);box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-tech .camp .cimg{background:radial-gradient(circle at 30% 20%,color-mix(in srgb,var(--p) 55%,transparent),transparent 60%),radial-gradient(circle at 80% 90%,color-mix(in srgb,var(--a) 35%,transparent),transparent 55%),var(--bg)}
body.tpl-tech .citem{background:color-mix(in srgb,var(--text) 3%,var(--bg));box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-tech .citem .pr{font-family:var(--mono)}
body.tpl-tech .citem .pr b{color:var(--text)}
body.tpl-tech .info h3 i,body.tpl-tech .social a{background:color-mix(in srgb,var(--p) 12%,transparent);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--p) 35%,transparent);border-radius:10px}
body.tpl-tech .social a:hover{background:var(--p);color:var(--on-p)}
body.tpl-tech .map iframe{filter:invert(.92) hue-rotate(180deg) saturate(.55) brightness(.95)}
body.tpl-tech .b-dots button.on{background:var(--p);box-shadow:0 0 12px var(--p)}
body.tpl-tech footer{font:12px/1.5 var(--mono)}

/* ── Elegant: ivory, refined serif, fine lines ── */
body.tpl-elegant{--bg:#f8f4ee;--card:#fffdf9;--text:#2a2420;--muted:#857a6f;--line:#e5dacb;--radius:2px;--shadow:0 0 0 1px var(--line);--body:"Jost",system-ui,sans-serif;--head:"Cormorant Garamond",Georgia,serif;--btn-r:0}
body.tpl-elegant{font-weight:300;font-size:16px}
body.tpl-elegant .hero{text-align:center;background:linear-gradient(180deg,color-mix(in srgb,var(--p) 80%,#000),color-mix(in srgb,var(--p) 45%,#000))}
body.tpl-elegant .hero-bg::after{background:linear-gradient(180deg,rgba(25,18,12,.35),rgba(25,18,12,.62))}
body.tpl-elegant .hero-in{padding:136px 24px 120px}
body.tpl-elegant .hero-copy{flex-direction:column;gap:30px}
body.tpl-elegant .logo{border-radius:50%;width:100px;height:100px;box-shadow:0 0 0 1px rgba(255,255,255,.5),0 0 0 9px rgba(255,255,255,.08)}
body.tpl-elegant .hero h1{font-weight:500;font-size:clamp(46px,7.4vw,92px);letter-spacing:-.01em;line-height:.98}
body.tpl-elegant .hero .tag{font-family:var(--head);font-style:italic;font-size:clamp(20px,2.4vw,26px);margin:18px auto 0;opacity:.92}
body.tpl-elegant .actions{justify-content:center;margin-top:40px;gap:12px}
body.tpl-elegant .btn{font-size:11.5px;letter-spacing:.2em;text-transform:uppercase;font-weight:500;padding:15px 28px}
body.tpl-elegant .btn-g{background:transparent;box-shadow:inset 0 0 0 1px rgba(255,255,255,.6);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-elegant .btn-g:hover{background:#fff;color:#2a2420}
body.tpl-elegant nav.quick a{font-size:11px;letter-spacing:.2em;text-transform:uppercase;font-weight:400;padding:17px 16px}
body.tpl-elegant nav.quick a:first-child{margin-left:auto}body.tpl-elegant nav.quick a:last-child{margin-right:auto}
body.tpl-elegant nav.quick a:hover{border-color:var(--a)}
body.tpl-elegant section.blk{padding:96px 0 0}
body.tpl-elegant .sec-head{justify-content:center;text-align:center;margin-bottom:48px}
body.tpl-elegant .eyebrow{font-weight:400;letter-spacing:.32em;font-size:11px;color:var(--muted);margin-bottom:14px}
body.tpl-elegant .sec-head h2{font-weight:500;font-size:clamp(34px,4.6vw,52px);letter-spacing:0;line-height:1.05}
body.tpl-elegant .sec-head h2::after{content:"";display:block;width:56px;height:1px;background:var(--a);margin:20px auto 0}
body.tpl-elegant .sec-head .sub{font-family:var(--head);font-style:italic;font-size:20px;margin-top:14px}
body.tpl-elegant .grid{gap:48px 28px;grid-template-columns:repeat(auto-fill,minmax(230px,1fr))}
body.tpl-elegant .prod{background:transparent;box-shadow:none}
body.tpl-elegant .prod:hover{transform:none;box-shadow:none}
body.tpl-elegant .prod .ph{aspect-ratio:3/4;background:color-mix(in srgb,var(--a) 8%,#efe7dc);color:color-mix(in srgb,var(--text) 25%,#efe7dc)}
body.tpl-elegant .prod .bd{padding:20px 8px 0;align-items:center;text-align:center}
body.tpl-elegant .prod .nm{font-family:var(--head);font-size:22px;font-weight:500;line-height:1.2}
body.tpl-elegant .price{justify-content:center}
body.tpl-elegant .price b{color:var(--text);font-weight:400;font-size:15px;letter-spacing:.06em}
body.tpl-elegant .prod .off,body.tpl-elegant .prod .oos{background:var(--bg);color:var(--text);border-radius:0;font-weight:500;font-size:10px;letter-spacing:.18em;text-transform:uppercase}
body.tpl-elegant .camp h3{font-weight:500;font-size:30px}
body.tpl-elegant .camp .pill{border-radius:0;font-weight:500;letter-spacing:.14em;text-transform:uppercase;font-size:10.5px}
body.tpl-elegant .citem{border-radius:0}
body.tpl-elegant .about{text-align:center;font-size:clamp(17px,1.8vw,19px);line-height:1.8;padding:56px 64px;max-width:880px;margin:0 auto}
body.tpl-elegant .info h3{font-size:26px;font-weight:500}
body.tpl-elegant .info h3 i{border-radius:50%;background:transparent;box-shadow:0 0 0 1px var(--line)}
body.tpl-elegant .social a{background:transparent;box-shadow:0 0 0 1px var(--line);color:var(--text)}
body.tpl-elegant .map .mbar .btn{border-radius:0;font-size:11.5px;letter-spacing:.16em;text-transform:uppercase}
body.tpl-elegant .map iframe{filter:sepia(.25) saturate(.8)}
body.tpl-elegant footer .wrap{justify-content:center;flex-direction:column;letter-spacing:.06em}

/* ── Bold: black, huge uppercase, hard edges ── */
body.tpl-bold{--bg:#0a0a0a;--card:#141414;--text:#fafafa;--muted:#a3a3a3;--line:#262626;--radius:0px;--shadow:0 0 0 1px var(--line);--body:"Archivo",system-ui,sans-serif;--btn-r:0}
body.tpl-bold .hero{background:#000}
body.tpl-bold .hero-bg::after{background:linear-gradient(0deg,rgba(0,0,0,.9),rgba(0,0,0,.25) 65%)}
body.tpl-bold .hero-in{padding:176px 24px 72px}
body.tpl-bold .hero-copy{flex-direction:column;align-items:flex-start;gap:32px}
body.tpl-bold .logo{border-radius:0;width:80px;height:80px;box-shadow:none}
body.tpl-bold .hero h1{font-size:clamp(52px,11vw,140px);font-weight:900;text-transform:uppercase;letter-spacing:-.055em;line-height:.86}
body.tpl-bold .hero .tag{font-size:clamp(16px,1.8vw,20px);max-width:560px;margin-top:24px;opacity:.75}
body.tpl-bold .btn{text-transform:uppercase;font-weight:800;letter-spacing:.06em;font-size:13px;padding:16px 26px}
body.tpl-bold .btn-g{background:transparent;box-shadow:inset 0 0 0 2px #fff;backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-bold .btn-g:hover{background:#fff;color:#000}
body.tpl-bold nav.quick a{text-transform:uppercase;font-weight:800;font-size:12.5px;letter-spacing:.06em}
body.tpl-bold nav.quick a:hover{border-color:var(--a)}
body.tpl-bold section.blk{padding:88px 0 0}
body.tpl-bold .sec-head{border-bottom:3px solid var(--text);padding-bottom:18px;margin-bottom:32px}
body.tpl-bold .eyebrow{color:var(--a);letter-spacing:.14em;font-weight:800}
body.tpl-bold .sec-head h2{font-size:clamp(38px,6vw,72px);font-weight:900;text-transform:uppercase;letter-spacing:-.045em;line-height:.92}
body.tpl-bold .sec-head .sub{text-transform:uppercase;letter-spacing:.06em;font-size:12.5px;font-weight:600}
body.tpl-bold .grid{gap:32px 16px}
body.tpl-bold .prod{background:transparent;box-shadow:none}
body.tpl-bold .prod:hover{transform:none;box-shadow:none}
body.tpl-bold .prod .ph{background:#161616;aspect-ratio:4/5;color:#3a3a3a}
body.tpl-bold .prod .bd{padding:14px 0 0}
body.tpl-bold .prod .nm{text-transform:uppercase;font-weight:800;letter-spacing:.01em;font-size:14.5px}
body.tpl-bold .price b{color:var(--a);font-weight:800;font-size:18px}
body.tpl-bold .prod .off{border-radius:0;background:var(--a);color:var(--on-a);font-weight:900;text-transform:uppercase;font-size:12px}
body.tpl-bold .prod .oos{border-radius:0;text-transform:uppercase;font-weight:700}
body.tpl-bold .camp h3{font-size:32px;font-weight:900;text-transform:uppercase;letter-spacing:-.03em}
body.tpl-bold .camp .pill{border-radius:0;background:var(--a);color:var(--on-a);text-transform:uppercase;font-weight:900}
body.tpl-bold .citem{border-radius:0;background:var(--bg)}
body.tpl-bold .citem .pr b{color:var(--a)}
body.tpl-bold .about{font-size:clamp(18px,2vw,22px);line-height:1.55}
body.tpl-bold .info h3{text-transform:uppercase;font-weight:900}
body.tpl-bold .info h3 i,body.tpl-bold .social a{border-radius:0;background:var(--a);color:var(--on-a)}
body.tpl-bold .clist i{color:var(--a)}
body.tpl-bold .map .mbar .btn{background:var(--a);color:var(--on-a);text-transform:uppercase;font-weight:800}
body.tpl-bold .map iframe{filter:grayscale(1) invert(.9) contrast(1.1)}
body.tpl-bold .b-dots button{border-radius:0}
body.tpl-bold .b-dots button.on{background:var(--a)}
body.tpl-bold footer{text-transform:uppercase;letter-spacing:.08em;font-weight:700;font-size:11.5px}

/* ── Fresh: soft, rounded, colourful ── */
body.tpl-fresh{--bg:color-mix(in srgb,var(--a) 7%,#fffaf3);--card:#fff;--text:#1f2937;--muted:#6b7280;--line:color-mix(in srgb,var(--p) 12%,#efe7dc);--radius:26px;--shadow:0 2px 0 color-mix(in srgb,var(--p) 8%,transparent),0 16px 36px -20px color-mix(in srgb,var(--p) 45%,transparent);--body:"Nunito",system-ui,sans-serif}
body.tpl-fresh{font-size:16px}
body.tpl-fresh .hero{margin:16px;border-radius:40px;background:linear-gradient(135deg,var(--p),color-mix(in srgb,var(--p) 55%,var(--a)))}
body.tpl-fresh .hero::before{content:"";position:absolute;width:460px;height:460px;right:-120px;top:-200px;border-radius:50%;background:color-mix(in srgb,var(--a) 70%,transparent);opacity:.5}
body.tpl-fresh .hero::after{content:"";position:absolute;width:280px;height:280px;left:-90px;bottom:-150px;border-radius:50%;background:rgba(255,255,255,.12)}
body.tpl-fresh .hero-in{padding:96px 40px 88px}
body.tpl-fresh .logo{border-radius:50%;padding:12px;box-shadow:0 0 0 6px rgba(255,255,255,.22),0 18px 40px -14px rgba(0,0,0,.4)}
body.tpl-fresh .hero h1{font-weight:900;letter-spacing:-.025em}
body.tpl-fresh .hero .tag{font-weight:600}
body.tpl-fresh .btn{font-weight:800;padding:13px 22px}
body.tpl-fresh .btn-p{background:#fff;color:#1f2937;box-shadow:0 8px 20px -8px rgba(0,0,0,.35)}
body.tpl-fresh nav.quick{border:0}
body.tpl-fresh nav.quick .wrap{padding-top:8px;padding-bottom:8px;gap:6px}
body.tpl-fresh nav.quick a{border:0;border-radius:999px;padding:9px 16px;font-weight:700;font-size:14px}
body.tpl-fresh nav.quick a:hover{background:color-mix(in srgb,var(--p) 12%,transparent);color:var(--p)}
body.tpl-fresh section.blk{padding:56px 0 8px}
body.tpl-fresh .eyebrow{display:inline-block;background:color-mix(in srgb,var(--a) 22%,transparent);color:color-mix(in srgb,var(--a) 40%,#000);padding:5px 13px;border-radius:999px;letter-spacing:.02em;font-weight:800;font-size:12.5px;text-transform:none;margin-bottom:12px}
body.tpl-fresh .sec-head h2{font-weight:900;letter-spacing:-.025em}
body.tpl-fresh .prod .ph{margin:10px 10px 0;border-radius:18px;background:color-mix(in srgb,var(--a) 10%,#fff6ea);color:color-mix(in srgb,var(--a) 55%,#d6c6b0)}
body.tpl-fresh .prod:hover{transform:translateY(-5px) rotate(-.6deg)}
body.tpl-fresh .prod .nm{font-weight:800}
body.tpl-fresh .prod .off{background:var(--a);color:var(--on-a);transform:rotate(-6deg);font-weight:900}
body.tpl-fresh .price b{font-weight:900;font-size:18px}
body.tpl-fresh .camp .cimg{border-radius:20px;margin:10px}
body.tpl-fresh .citem{border-radius:16px}
body.tpl-fresh .info h3{font-weight:900}
body.tpl-fresh .info h3 i{border-radius:50%}
body.tpl-fresh .map{padding:10px}
body.tpl-fresh .map iframe{border-radius:18px}
body.tpl-fresh .map .mbar{padding:14px 10px 4px}

/* ── Catalogue: compact header, dense grid ── */
body.tpl-catalog{--bg:#f4f5f7;--card:#fff;--text:#111827;--muted:#6b7280;--line:#e5e7eb;--radius:12px;--shadow:0 0 0 1px var(--line);--body:"Inter",system-ui,sans-serif;--btn-r:8px}
body.tpl-catalog{font-size:14.5px}
body.tpl-catalog .hero{background:var(--card);color:var(--text);border-bottom:1px solid var(--line)}
body.tpl-catalog .hero-bg{display:none}
body.tpl-catalog .hero-in{padding:22px 24px}
body.tpl-catalog .hero-copy{gap:16px}
body.tpl-catalog .hero-text{flex:1;display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;column-gap:20px}
body.tpl-catalog .logo{width:56px;height:56px;border-radius:14px;padding:6px;box-shadow:0 0 0 1px var(--line)}
body.tpl-catalog .hero h1{font-size:clamp(20px,2.6vw,26px);font-weight:700;letter-spacing:-.025em}
body.tpl-catalog .hero .tag{font-size:14px;margin-top:2px;color:var(--muted);opacity:1;grid-column:1}
body.tpl-catalog .actions{margin:0;grid-column:2;grid-row:1/3;gap:8px}
body.tpl-catalog .btn{font-size:13px;padding:9px 14px}
body.tpl-catalog .btn:hover{transform:none}
body.tpl-catalog .btn-p{background:var(--p);color:var(--on-p)}
body.tpl-catalog .btn-g{background:var(--card);color:var(--text);box-shadow:inset 0 0 0 1px var(--line);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-catalog .btn-g:hover{background:var(--bg)}
body.tpl-catalog nav.quick{background:var(--p);border:0}
body.tpl-catalog nav.quick a{color:color-mix(in srgb,var(--on-p) 80%,transparent);font-weight:600}
body.tpl-catalog nav.quick a:hover{color:var(--on-p);border-color:var(--a)}
body.tpl-catalog section.blk{padding:32px 0 0}
body.tpl-catalog .eyebrow{display:none}
body.tpl-catalog .sec-head{margin-bottom:16px}
body.tpl-catalog .sec-head h2{font-size:20px;font-weight:700;letter-spacing:-.02em}
body.tpl-catalog .sec-head .sub{font-size:13.5px;margin-top:2px}
body.tpl-catalog .grid{grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:14px}
body.tpl-catalog .prod:hover{transform:none;box-shadow:0 0 0 1px color-mix(in srgb,var(--p) 45%,var(--line)),0 10px 24px -14px rgba(15,23,42,.25)}
body.tpl-catalog .prod .bd{padding:11px 12px 13px}
body.tpl-catalog .prod .nm{font-size:13.5px}
body.tpl-catalog .price b{font-size:15.5px}
body.tpl-catalog .prod .off{border-radius:6px;font-size:11px;top:8px;left:8px}
body.tpl-catalog .camp .cbd{padding:20px 22px}
body.tpl-catalog .camp h3{font-size:20px}
body.tpl-catalog .about{padding:24px 26px;font-size:15px}
body.tpl-catalog .info{padding:22px 24px}
body.tpl-catalog footer{margin-top:48px}

/* ── Luxe: dark luxury, thin highlight-colour frame, refined serif ── */
body.tpl-luxe{--bg:#0c0b0a;--card:#151311;--text:#f3ede2;--muted:#a39a8c;--line:#2b2722;--radius:0px;--shadow:0 0 0 1px var(--line);--body:"Jost",system-ui,sans-serif;--head:"Playfair Display",Georgia,serif;--btn-r:0}
body.tpl-luxe{font-weight:300;font-size:16px}
body.tpl-luxe .hero{text-align:center;background:radial-gradient(ellipse at 50% 0%,color-mix(in srgb,var(--a) 16%,#0c0b0a),#0c0b0a 70%)}
body.tpl-luxe .hero::before{content:"";position:absolute;inset:22px;border:1px solid color-mix(in srgb,var(--a) 55%,transparent);z-index:1;pointer-events:none}
body.tpl-luxe .hero-bg::after{background:linear-gradient(180deg,rgba(8,7,6,.55),rgba(8,7,6,.82))}
body.tpl-luxe .hero-in{padding:150px 24px 136px}
body.tpl-luxe .hero-copy{flex-direction:column;gap:30px}
body.tpl-luxe .logo{width:88px;height:88px;border-radius:50%;padding:10px;box-shadow:0 0 0 1px var(--a),0 0 0 7px rgba(0,0,0,.4)}
body.tpl-luxe .hero h1{font-weight:400;font-size:clamp(40px,6.4vw,84px);letter-spacing:.06em;text-transform:uppercase;line-height:1.02}
body.tpl-luxe .hero .tag{font-size:12px;letter-spacing:.38em;text-transform:uppercase;margin:22px auto 0;opacity:.75}
body.tpl-luxe .actions{justify-content:center;margin-top:44px;gap:14px}
body.tpl-luxe .btn{font-size:11.5px;letter-spacing:.24em;text-transform:uppercase;font-weight:400;padding:15px 30px}
body.tpl-luxe .btn:hover{transform:none}
body.tpl-luxe .btn-p{background:transparent;color:var(--a);box-shadow:inset 0 0 0 1px var(--a)}
body.tpl-luxe .btn-p:hover{background:var(--a);color:var(--on-a)}
body.tpl-luxe .btn-g{background:transparent;box-shadow:inset 0 0 0 1px rgba(255,255,255,.3);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-luxe .btn-wa{background:transparent;color:#25d366;box-shadow:inset 0 0 0 1px #25d366}
body.tpl-luxe nav.quick a{font-size:11px;letter-spacing:.24em;text-transform:uppercase;font-weight:400;padding:18px 16px}
body.tpl-luxe nav.quick a:first-child{margin-left:auto}body.tpl-luxe nav.quick a:last-child{margin-right:auto}
body.tpl-luxe nav.quick a:hover{color:var(--a);border-color:var(--a)}
body.tpl-luxe section.blk{padding:104px 0 0}
body.tpl-luxe .sec-head{justify-content:center;text-align:center;margin-bottom:56px}
body.tpl-luxe .eyebrow{color:var(--a);font-weight:400;letter-spacing:.4em;font-size:11px;margin-bottom:16px}
body.tpl-luxe .sec-head h2{font-weight:400;font-style:italic;font-size:clamp(34px,4.6vw,54px);letter-spacing:0}
body.tpl-luxe .sec-head .sub{font-size:14px;letter-spacing:.06em;margin-top:14px}
body.tpl-luxe .grid{gap:48px 28px;grid-template-columns:repeat(auto-fill,minmax(230px,1fr))}
body.tpl-luxe .prod{background:transparent;box-shadow:none}
body.tpl-luxe .prod:hover{transform:none;box-shadow:none}
body.tpl-luxe .prod .ph{aspect-ratio:3/4;background:#161412;color:#3a342d;box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-luxe .prod .bd{padding:22px 6px 0;align-items:center;text-align:center}
body.tpl-luxe .prod .nm{font-family:var(--head);font-size:20px;font-weight:400}
body.tpl-luxe .price{justify-content:center}
body.tpl-luxe .price b{color:var(--a);font-weight:400;font-size:14px;letter-spacing:.14em}
body.tpl-luxe .prod .off,body.tpl-luxe .prod .oos,body.tpl-luxe .camp .pill{background:var(--bg);color:var(--a);border-radius:0;font-weight:400;font-size:10px;letter-spacing:.2em;text-transform:uppercase;box-shadow:inset 0 0 0 1px var(--a)}
body.tpl-luxe .camp h3{font-weight:400;font-style:italic;font-size:30px}
body.tpl-luxe .camp .cimg{background:radial-gradient(circle at 50% 40%,color-mix(in srgb,var(--a) 30%,transparent),transparent 70%),#100e0c;color:var(--a)}
body.tpl-luxe .citem{border-radius:0;background:var(--bg);box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-luxe .citem .pr b{color:var(--a)}
body.tpl-luxe .about{text-align:center;font-family:var(--head);font-style:italic;font-size:clamp(19px,2.2vw,24px);line-height:1.7;padding:56px 64px;max-width:900px;margin:0 auto}
body.tpl-luxe .info h3{font-weight:400;font-size:24px}
body.tpl-luxe .info h3 i,body.tpl-luxe .social a{border-radius:50%;background:transparent;color:var(--a);box-shadow:inset 0 0 0 1px var(--a)}
body.tpl-luxe .social a:hover{background:var(--a);color:var(--on-a)}
body.tpl-luxe .clist i,body.tpl-luxe .rich a{color:var(--a)}
body.tpl-luxe .map .mbar .btn{border-radius:0;background:transparent;color:var(--a);box-shadow:inset 0 0 0 1px var(--a);font-size:11px;letter-spacing:.2em;text-transform:uppercase}
body.tpl-luxe .map iframe{filter:grayscale(1) invert(.9) sepia(.3)}
body.tpl-luxe .b-dots button.on{background:var(--a)}
body.tpl-luxe footer .wrap{justify-content:center;flex-direction:column;letter-spacing:.2em;text-transform:uppercase;font-size:11px}

/* ── Organic: earthy, soft serif, arch photo ── */
body.tpl-organic{--bg:#f3efe6;--card:#fbf9f4;--text:#2f3a2f;--muted:#6f7a68;--line:#e1dacb;--radius:28px;--shadow:none;--body:"DM Sans",system-ui,sans-serif;--head:"Fraunces",Georgia,serif;--btn-r:999px}
body.tpl-organic{font-size:16px}
body.tpl-organic .hero{background:var(--bg);color:var(--text)}
body.tpl-organic .hero-bg{display:none}
body.tpl-organic .hero-in{padding:88px 24px 80px;display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);gap:64px;align-items:center}
body.tpl-organic .hero-in:not(:has(.hero-media)){grid-template-columns:1fr}
body.tpl-organic .hero-copy{flex-direction:column;align-items:flex-start;gap:28px}
body.tpl-organic .logo{width:72px;height:72px;border-radius:50%;padding:8px;box-shadow:0 0 0 1px var(--line)}
body.tpl-organic .hero h1{font-weight:500;font-size:clamp(42px,6.2vw,78px);letter-spacing:-.03em;line-height:1}
body.tpl-organic .hero .tag{color:var(--muted);opacity:1;font-size:clamp(17px,1.8vw,20px);margin-top:20px}
body.tpl-organic .actions{margin-top:34px}
body.tpl-organic .btn{font-weight:500;padding:13px 24px}
body.tpl-organic .btn-p{background:var(--p);color:var(--on-p)}
body.tpl-organic .btn-g{background:transparent;color:var(--text);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--text) 25%,transparent);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-organic .btn-g:hover{background:var(--card)}
body.tpl-organic .hero-media{display:block;border-radius:999px 999px 28px 28px;overflow:hidden;aspect-ratio:4/5;box-shadow:0 30px 60px -30px rgba(47,58,47,.45)}
body.tpl-organic .hero-media img{width:100%;height:100%;object-fit:cover}
body.tpl-organic nav.quick{border-color:var(--line)}
body.tpl-organic nav.quick a:hover{color:var(--p);border-color:var(--p)}
body.tpl-organic .eyebrow{text-transform:none;letter-spacing:0;font-family:var(--head);font-style:italic;font-weight:400;font-size:18px;margin-bottom:6px}
body.tpl-organic .sec-head h2{font-weight:500;font-size:clamp(30px,4vw,44px);letter-spacing:-.025em}
body.tpl-organic .card{background:var(--card);box-shadow:0 0 0 1px var(--line)}
body.tpl-organic .prod:hover{transform:translateY(-4px);box-shadow:0 0 0 1px var(--line),0 22px 44px -24px rgba(47,58,47,.4)}
body.tpl-organic .prod .ph{margin:10px 10px 0;border-radius:20px;background:color-mix(in srgb,var(--p) 8%,#ebe5d7);color:color-mix(in srgb,var(--p) 35%,#c9bfaa)}
body.tpl-organic .prod .nm{font-family:var(--head);font-weight:500;font-size:18px}
body.tpl-organic .prod .off{background:var(--p);color:var(--on-p)}
body.tpl-organic .camp .cimg{border-radius:22px;margin:10px}
body.tpl-organic .camp h3{font-weight:500}
body.tpl-organic .citem{background:var(--bg);border-radius:16px}
body.tpl-organic .about{font-family:var(--head);font-size:clamp(18px,2vw,22px);line-height:1.6;padding:44px 48px}
body.tpl-organic .info h3{font-weight:500}
body.tpl-organic .info h3 i{border-radius:50%}
body.tpl-organic .map{padding:10px}
body.tpl-organic .map iframe{border-radius:20px}
body.tpl-organic .map .mbar{padding:14px 10px 4px}

/* ── Boutique: blush, split photo header, editorial serif ── */
body.tpl-boutique{--bg:#fbf6f3;--card:#fff;--text:#1c1917;--muted:#78716c;--line:#ece1d9;--radius:0px;--shadow:none;--body:"DM Sans",system-ui,sans-serif;--head:"DM Serif Display",Georgia,serif;--btn-r:0}
body.tpl-boutique .hero{background:color-mix(in srgb,var(--p) 7%,var(--bg));color:var(--text)}
body.tpl-boutique .hero-bg{display:none}
body.tpl-boutique .hero-in{max-width:none;padding:0;display:grid;grid-template-columns:1fr 1fr;align-items:stretch;min-height:560px}
body.tpl-boutique .hero-in:not(:has(.hero-media)){grid-template-columns:1fr}
body.tpl-boutique .hero-copy{flex-direction:column;align-items:flex-start;justify-content:center;gap:32px;padding:72px max(24px,calc((100vw - 1160px) / 2 + 24px));padding-right:56px}
body.tpl-boutique .logo{width:64px;height:64px;border-radius:0;padding:8px;box-shadow:none}
body.tpl-boutique .hero h1{font-weight:400;font-size:clamp(46px,6.6vw,92px);letter-spacing:-.02em;line-height:.95}
body.tpl-boutique .hero .tag{color:var(--muted);opacity:1;font-size:17px;margin-top:22px;max-width:440px}
body.tpl-boutique .actions{margin-top:36px}
body.tpl-boutique .btn{text-transform:uppercase;letter-spacing:.12em;font-size:11px;font-weight:700;padding:14px 18px}
body.tpl-boutique .btn:hover{transform:none}
body.tpl-boutique .btn-p{background:var(--text);color:var(--bg)}
body.tpl-boutique .btn-g{background:transparent;color:var(--text);box-shadow:inset 0 0 0 1px var(--text);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-boutique .btn-g:hover{background:var(--text);color:var(--bg)}
body.tpl-boutique .hero-media{display:block;position:relative;min-height:420px}
body.tpl-boutique .hero-media img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
body.tpl-boutique nav.quick a{text-transform:uppercase;letter-spacing:.14em;font-size:11px;font-weight:700}
body.tpl-boutique nav.quick a:hover{border-color:var(--text)}
body.tpl-boutique section.blk{padding:88px 0 0}
body.tpl-boutique .sec-head{margin-bottom:36px}
body.tpl-boutique .eyebrow{color:var(--muted);letter-spacing:.2em;font-size:11px}
body.tpl-boutique .sec-head h2{font-weight:400;font-size:clamp(34px,4.6vw,52px);letter-spacing:-.015em}
body.tpl-boutique .grid{gap:44px 20px;grid-template-columns:repeat(auto-fill,minmax(230px,1fr))}
body.tpl-boutique .prod{background:transparent}
body.tpl-boutique .prod:hover{transform:none;box-shadow:none}
body.tpl-boutique .prod .ph{aspect-ratio:3/4;background:color-mix(in srgb,var(--p) 8%,#f1e7e0);color:color-mix(in srgb,var(--p) 30%,#d8c8bc)}
body.tpl-boutique .prod .bd{padding:16px 0 0;gap:3px}
body.tpl-boutique .prod .nm{text-transform:uppercase;letter-spacing:.08em;font-size:12.5px;font-weight:700}
body.tpl-boutique .price b{color:var(--text);font-weight:400;font-size:15px}
body.tpl-boutique .prod .off,body.tpl-boutique .prod .oos{border-radius:0;background:var(--bg);color:var(--text);text-transform:uppercase;letter-spacing:.12em;font-size:10px}
body.tpl-boutique .camp,body.tpl-boutique .info,body.tpl-boutique .map{box-shadow:0 0 0 1px var(--line)}
body.tpl-boutique .camp h3{font-weight:400;font-size:32px}
body.tpl-boutique .camp .pill{border-radius:0;background:var(--text);color:var(--bg);text-transform:uppercase;letter-spacing:.12em;font-size:10.5px}
body.tpl-boutique .citem{border-radius:0}
body.tpl-boutique .citem .pr b{color:var(--text)}
body.tpl-boutique .about{font-family:var(--head);font-size:clamp(20px,2.3vw,26px);line-height:1.5;padding:48px 52px}
body.tpl-boutique .info h3{font-weight:400;font-size:24px}
body.tpl-boutique .info h3 i,body.tpl-boutique .social a{border-radius:0;background:transparent;color:var(--text);box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-boutique .clist i{color:var(--muted)}
body.tpl-boutique .map .mbar .btn{background:var(--text);color:var(--bg);border-radius:0;text-transform:uppercase;letter-spacing:.12em;font-size:11.5px}

/* ── Market: bright shop front, colour header, big prices ── */
body.tpl-market{--bg:#f3f4f6;--card:#fff;--text:#111827;--muted:#6b7280;--line:#e5e7eb;--radius:16px;--shadow:0 1px 2px rgba(17,24,39,.05),0 0 0 1px rgba(17,24,39,.04);--body:"Poppins",system-ui,sans-serif;--btn-r:12px}
body.tpl-market .hero{background:var(--p);color:var(--on-p)}
body.tpl-market .hero::before{content:"";position:absolute;inset:0;background:repeating-linear-gradient(-45deg,color-mix(in srgb,var(--on-p) 5%,transparent) 0 14px,transparent 14px 28px)}
body.tpl-market .hero-bg{display:none}
body.tpl-market .hero-in{padding:56px 24px;display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,.8fr);gap:40px;align-items:center}
body.tpl-market .hero-in:not(:has(.hero-media)){grid-template-columns:1fr}
body.tpl-market .hero-copy{gap:22px}
body.tpl-market .logo{width:92px;height:92px;border-radius:22px;padding:10px;box-shadow:0 10px 30px -10px rgba(0,0,0,.4)}
body.tpl-market .hero h1{font-weight:800;font-size:clamp(32px,4.6vw,54px);letter-spacing:-.03em}
body.tpl-market .hero .tag{font-size:16px;opacity:.85;margin-top:8px}
body.tpl-market .actions{margin-top:22px}
body.tpl-market .btn{font-weight:600;font-size:14px}
body.tpl-market .btn-p{background:var(--a);color:var(--on-a);box-shadow:0 6px 16px -6px rgba(0,0,0,.4)}
body.tpl-market .btn-g{background:color-mix(in srgb,var(--on-p) 12%,transparent);color:var(--on-p);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--on-p) 25%,transparent)}
body.tpl-market .hero-media{display:block;border-radius:22px;overflow:hidden;aspect-ratio:16/11;box-shadow:0 0 0 6px color-mix(in srgb,var(--on-p) 15%,transparent),0 24px 50px -20px rgba(0,0,0,.5);transform:rotate(1.5deg)}
body.tpl-market .hero-media img{width:100%;height:100%;object-fit:cover}
body.tpl-market nav.quick{background:var(--card)}
body.tpl-market nav.quick a{font-weight:600;color:var(--text)}
body.tpl-market nav.quick a:hover{color:var(--p);border-color:var(--a);border-bottom-width:3px}
body.tpl-market section.blk{padding:44px 0 4px}
body.tpl-market .sec-head{margin-bottom:18px;align-items:center}
body.tpl-market .eyebrow{display:inline-block;background:var(--a);color:var(--on-a);padding:4px 10px;border-radius:8px;letter-spacing:.04em;font-size:11px;font-weight:700}
body.tpl-market .sec-head h2{font-weight:800;font-size:clamp(22px,2.6vw,28px);letter-spacing:-.02em}
body.tpl-market .grid{grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:16px}
body.tpl-market .prod:hover{transform:translateY(-3px);box-shadow:0 0 0 2px var(--p),0 14px 30px -16px rgba(17,24,39,.35)}
body.tpl-market .prod .ph{background:#fff;padding:14px}
body.tpl-market .prod .ph img{object-fit:contain;border-radius:8px}
body.tpl-market .prod .bd{padding:4px 16px 16px;border-top:1px solid var(--line);padding-top:12px}
body.tpl-market .prod .nm{font-weight:500;font-size:14.5px}
body.tpl-market .price b{color:var(--text);font-weight:800;font-size:20px;letter-spacing:-.02em}
body.tpl-market .prod .off{background:var(--a);color:var(--on-a);border-radius:8px;font-weight:800;font-size:12px;padding:5px 9px}
body.tpl-market .prod .oos{border-radius:8px}
body.tpl-market .camp .pill{background:var(--a);color:var(--on-a);border-radius:8px}
body.tpl-market .camp h3{font-weight:800}
body.tpl-market .citem .pr b{color:var(--text);font-weight:800}
body.tpl-market .info h3{font-weight:700}

/* ── Editorial: magazine masthead, big serif, black rules ── */
body.tpl-editorial{--bg:#f7f5f0;--card:transparent;--text:#141414;--muted:#5f5b55;--line:#d8d3c8;--radius:0px;--shadow:none;--body:"Inter",system-ui,sans-serif;--head:"Instrument Serif",Georgia,serif;--btn-r:0}
body.tpl-editorial .hero{background:var(--bg);color:var(--text);text-align:center}
body.tpl-editorial .hero-bg{display:none}
body.tpl-editorial .hero-in{padding:40px 24px 36px;display:flex;flex-direction:column}
body.tpl-editorial .hero-in::before{content:"";display:block;border-top:1px solid var(--text);border-bottom:3px double var(--text);height:5px;margin-bottom:36px}
body.tpl-editorial .hero-copy{flex-direction:column;gap:22px;padding-bottom:40px;border-bottom:1px solid var(--text)}
body.tpl-editorial .logo{width:60px;height:60px;border-radius:50%;padding:6px;box-shadow:0 0 0 1px var(--text)}
body.tpl-editorial .hero h1{font-weight:400;font-size:clamp(56px,11vw,156px);letter-spacing:-.035em;line-height:.88}
body.tpl-editorial .hero .tag{font-family:var(--head);font-style:italic;font-size:clamp(20px,2.4vw,28px);opacity:1;color:var(--muted);margin:18px auto 0}
body.tpl-editorial .actions{justify-content:center;gap:4px 26px;margin-top:26px}
body.tpl-editorial .btn,body.tpl-editorial .btn-p,body.tpl-editorial .btn-g,body.tpl-editorial .btn-wa{background:transparent;color:var(--text);box-shadow:none;backdrop-filter:none;-webkit-backdrop-filter:none;padding:6px 0;border-bottom:1px solid var(--text);text-transform:uppercase;letter-spacing:.14em;font-size:11.5px;font-weight:600}
body.tpl-editorial .btn:hover{transform:none;color:var(--p);border-color:var(--p)}
body.tpl-editorial .hero-media{display:block;margin-top:36px;aspect-ratio:21/9;overflow:hidden}
body.tpl-editorial .hero-media img{width:100%;height:100%;object-fit:cover}
body.tpl-editorial nav.quick{border-bottom:1px solid var(--text)}
body.tpl-editorial nav.quick a{text-transform:uppercase;letter-spacing:.14em;font-size:11px;font-weight:600;color:var(--text)}
body.tpl-editorial nav.quick a:first-child{margin-left:auto}body.tpl-editorial nav.quick a:last-child{margin-right:auto}
body.tpl-editorial nav.quick a:hover{border-color:var(--text)}
body.tpl-editorial section.blk{padding:72px 0 0}
body.tpl-editorial .sec-head{border-top:3px solid var(--text);padding-top:14px;margin-bottom:32px}
body.tpl-editorial .eyebrow{color:var(--text);letter-spacing:.2em;font-size:11px;font-weight:600}
body.tpl-editorial .eyebrow::after{content:" \2116 " counter(sec,decimal-leading-zero);color:var(--muted)}
body.tpl-editorial .sec-head h2{font-weight:400;font-size:clamp(38px,5.4vw,64px);letter-spacing:-.025em;line-height:1}
body.tpl-editorial .sec-head .sub{font-family:var(--head);font-style:italic;font-size:20px}
body.tpl-editorial .grid{gap:44px 24px;grid-template-columns:repeat(auto-fill,minmax(230px,1fr))}
body.tpl-editorial .prod:hover{transform:none;box-shadow:none}
body.tpl-editorial .prod .ph{aspect-ratio:4/5;background:#ebe7de;color:#c8c1b3}
body.tpl-editorial .prod .bd{padding:14px 0 0;gap:3px;border-top:1px solid var(--text);margin-top:12px}
body.tpl-editorial .prod .nm{font-family:var(--head);font-size:23px;font-weight:400;line-height:1.1}
body.tpl-editorial .price b{color:var(--text);font-weight:600;font-size:13px;letter-spacing:.08em}
body.tpl-editorial .prod .off,body.tpl-editorial .prod .oos,body.tpl-editorial .camp .pill{border-radius:0;background:var(--text);color:var(--bg);text-transform:uppercase;letter-spacing:.12em;font-size:10px;font-weight:600}
body.tpl-editorial .camp,body.tpl-editorial .info,body.tpl-editorial .map{border-top:1px solid var(--text)}
body.tpl-editorial .camp .cbd{padding:24px 0 24px 28px}
body.tpl-editorial .camp h3{font-weight:400;font-size:34px}
body.tpl-editorial .citem{border-radius:0;background:transparent;box-shadow:inset 0 0 0 1px var(--line)}
body.tpl-editorial .citem .pr b{color:var(--text)}
body.tpl-editorial .about{padding:0;font-family:var(--head);font-size:clamp(22px,2.6vw,30px);line-height:1.4;max-width:900px}
body.tpl-editorial .about.rich>p:first-child::first-letter{float:left;font-size:3.2em;line-height:.8;padding:6px 10px 0 0}
body.tpl-editorial .info{padding:24px 0}
body.tpl-editorial .info h3{font-weight:400;font-size:28px}
body.tpl-editorial .info h3 i,body.tpl-editorial .social a{border-radius:0;background:transparent;color:var(--text);box-shadow:inset 0 0 0 1px var(--text)}
body.tpl-editorial .clist i,body.tpl-editorial .rich a{color:var(--text)}
body.tpl-editorial .map .mbar{padding:16px 0}
body.tpl-editorial .map .mbar .btn{color:var(--text)}
body.tpl-editorial .map iframe{filter:grayscale(1)}
body.tpl-editorial footer{border-top:3px double var(--text)}

/* ── Pharmacy: clean, calm, trustworthy ── */
body.tpl-pharmacy{--bg:#f3f8fb;--card:#fff;--text:#0f2a3d;--muted:#5b7083;--line:#dbe6ee;--radius:18px;--shadow:0 1px 2px rgba(15,42,61,.05),0 10px 28px -16px rgba(15,42,61,.18);--body:"Nunito Sans",system-ui,sans-serif;--btn-r:12px}
body.tpl-pharmacy .hero{background:linear-gradient(120deg,#fff 45%,color-mix(in srgb,var(--p) 12%,#fff));color:var(--text);border-bottom:1px solid var(--line)}
body.tpl-pharmacy .hero::after{content:"";position:absolute;right:-60px;top:-60px;width:320px;height:320px;opacity:.09;background:linear-gradient(var(--p),var(--p)) center/32% 100% no-repeat,linear-gradient(var(--p),var(--p)) center/100% 32% no-repeat;border-radius:30px;pointer-events:none}
body.tpl-pharmacy .hero-bg{display:none}
body.tpl-pharmacy .hero-in{padding:72px 24px;display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,.9fr);gap:56px;align-items:center}
body.tpl-pharmacy .hero-in:not(:has(.hero-media)){grid-template-columns:1fr}
body.tpl-pharmacy .hero-copy{flex-direction:column;align-items:flex-start;gap:24px}
body.tpl-pharmacy .logo{width:76px;height:76px;border-radius:20px;padding:8px;box-shadow:0 0 0 1px var(--line),0 10px 24px -14px rgba(15,42,61,.3)}
body.tpl-pharmacy .hero h1{font-weight:800;font-size:clamp(36px,5vw,58px);letter-spacing:-.03em}
body.tpl-pharmacy .hero .tag{color:var(--muted);opacity:1;font-size:18px}
body.tpl-pharmacy .btn{font-weight:700}
body.tpl-pharmacy .btn-p{background:var(--p);color:var(--on-p);box-shadow:0 8px 20px -10px var(--p)}
body.tpl-pharmacy .btn-g{background:#fff;color:var(--text);box-shadow:inset 0 0 0 1px var(--line);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-pharmacy .btn-g:hover{box-shadow:inset 0 0 0 1px var(--p);color:var(--p)}
body.tpl-pharmacy .hero-media{display:block;border-radius:24px;overflow:hidden;aspect-ratio:4/3;box-shadow:0 0 0 8px #fff,0 24px 50px -24px rgba(15,42,61,.4)}
body.tpl-pharmacy .hero-media img{width:100%;height:100%;object-fit:cover}
body.tpl-pharmacy nav.quick{background:color-mix(in srgb,#fff 88%,transparent)}
body.tpl-pharmacy nav.quick .wrap{padding-top:8px;padding-bottom:8px;gap:4px}
body.tpl-pharmacy nav.quick a{border:0;border-radius:10px;padding:9px 14px;font-weight:600}
body.tpl-pharmacy nav.quick a:hover{background:color-mix(in srgb,var(--p) 10%,transparent);color:var(--p)}
body.tpl-pharmacy .eyebrow{display:inline-flex;align-items:center;gap:6px;text-transform:none;letter-spacing:0;font-size:13px}
body.tpl-pharmacy .eyebrow::before{content:"+";display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:6px;background:var(--p);color:var(--on-p);font-weight:800;font-size:14px;line-height:1}
body.tpl-pharmacy .sec-head h2{font-weight:800}
body.tpl-pharmacy .prod .ph{background:color-mix(in srgb,var(--p) 5%,#fff);padding:14px;border-bottom:1px solid var(--line)}
body.tpl-pharmacy .prod .ph img{object-fit:contain}
body.tpl-pharmacy .prod .nm{font-weight:700}
body.tpl-pharmacy .price b{font-weight:800}
body.tpl-pharmacy .prod .off{border-radius:8px;background:var(--a);color:var(--on-a)}
body.tpl-pharmacy .prod .oos{border-radius:8px}
body.tpl-pharmacy .info h3 i,body.tpl-pharmacy .social a{border-radius:12px}

/* ── Hardware: industrial, hazard stripe, condensed type ── */
body.tpl-hardware{--bg:#f1f0ed;--card:#fff;--text:#1a1a1a;--muted:#62605b;--line:#dcd9d2;--radius:4px;--shadow:0 0 0 1px var(--line);--body:"Barlow",system-ui,sans-serif;--head:"Barlow Condensed","Barlow",sans-serif;--btn-r:4px}
body.tpl-hardware .hero{background:#1c1c1c;border-bottom:12px solid transparent;border-image:repeating-linear-gradient(-45deg,var(--a) 0 18px,#1c1c1c 18px 36px) 12}
body.tpl-hardware .hero-bg::after{background:linear-gradient(90deg,rgba(20,20,20,.92) 35%,rgba(20,20,20,.35))}
body.tpl-hardware .hero-in{padding:96px 24px 84px}
body.tpl-hardware .hero-copy{flex-direction:column;align-items:flex-start;gap:24px}
body.tpl-hardware .logo{border-radius:6px;width:84px;height:84px;padding:8px;box-shadow:0 0 0 4px var(--a)}
body.tpl-hardware .hero h1{font-weight:800;text-transform:uppercase;font-size:clamp(44px,7.4vw,96px);letter-spacing:-.01em;line-height:.9}
body.tpl-hardware .hero .tag{font-size:19px;opacity:.8}
body.tpl-hardware .btn{text-transform:uppercase;font-weight:600;letter-spacing:.04em;font-size:14px;padding:14px 22px}
body.tpl-hardware .btn-p{background:var(--a);color:var(--on-a)}
body.tpl-hardware .btn-g{background:transparent;box-shadow:inset 0 0 0 2px rgba(255,255,255,.55);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-hardware nav.quick{background:#1c1c1c;border:0}
body.tpl-hardware nav.quick a{color:rgba(255,255,255,.72);text-transform:uppercase;font-family:var(--head);font-weight:700;font-size:15px;letter-spacing:.04em}
body.tpl-hardware nav.quick a:hover{color:#fff;border-color:var(--a)}
body.tpl-hardware section.blk{padding-top:56px}
body.tpl-hardware .sec-head{border-left:8px solid var(--a);padding-left:16px}
body.tpl-hardware .eyebrow{color:var(--muted);font-family:var(--head);font-size:13px;letter-spacing:.1em}
body.tpl-hardware .sec-head h2{font-weight:800;text-transform:uppercase;font-size:clamp(30px,4vw,44px);letter-spacing:0;line-height:.95}
body.tpl-hardware .prod:hover{transform:none;box-shadow:0 0 0 2px var(--text)}
body.tpl-hardware .prod .ph{background:#fff;padding:12px;border-bottom:1px solid var(--line)}
body.tpl-hardware .prod .ph img{object-fit:contain}
body.tpl-hardware .prod .nm{font-weight:600}
body.tpl-hardware .price b{font-family:var(--head);color:var(--text);font-weight:800;font-size:24px}
body.tpl-hardware .prod .off,body.tpl-hardware .camp .pill{border-radius:2px;background:var(--a);color:var(--on-a);font-family:var(--head);font-weight:800;font-size:14px;text-transform:uppercase}
body.tpl-hardware .prod .oos{border-radius:2px;text-transform:uppercase}
body.tpl-hardware .camp h3,body.tpl-hardware .info h3{font-weight:800;text-transform:uppercase;letter-spacing:0}
body.tpl-hardware .info h3 i,body.tpl-hardware .social a{border-radius:4px;background:var(--a);color:var(--on-a)}
body.tpl-hardware .clist i{color:var(--text)}
body.tpl-hardware .map .mbar .btn{background:var(--a);color:var(--on-a)}

/* ── Mobile: phone shop, glowing gradient, phone-shaped photo ── */
body.tpl-mobile{--bg:#f4f5fb;--card:#fff;--text:#0b1020;--muted:#5e6577;--line:#e3e5ee;--radius:24px;--shadow:0 1px 2px rgba(11,16,32,.04),0 16px 36px -22px rgba(11,16,32,.3);--body:"Manrope",system-ui,sans-serif;--btn-r:999px}
body.tpl-mobile .hero{background:radial-gradient(ellipse at 80% 20%,color-mix(in srgb,var(--a) 55%,transparent),transparent 55%),radial-gradient(ellipse at 10% 90%,color-mix(in srgb,var(--p) 70%,transparent),transparent 60%),#0b0d17}
body.tpl-mobile .hero-bg{display:none}
body.tpl-mobile .hero-in{padding:80px 24px;display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.6fr);gap:48px;align-items:center}
body.tpl-mobile .hero-in:not(:has(.hero-media)){grid-template-columns:1fr}
body.tpl-mobile .hero-copy{flex-direction:column;align-items:flex-start;gap:26px}
body.tpl-mobile .logo{width:72px;height:72px;border-radius:20px;padding:8px;box-shadow:0 0 0 1px rgba(255,255,255,.2),0 0 40px -8px var(--a)}
body.tpl-mobile .hero h1{font-weight:800;font-size:clamp(40px,6vw,74px);letter-spacing:-.045em}
body.tpl-mobile .hero .tag{opacity:.75;font-size:18px}
body.tpl-mobile .btn{font-weight:700}
body.tpl-mobile .btn-p{background:#fff;color:#0b1020}
body.tpl-mobile .hero-media{display:block;justify-self:center;width:min(250px,100%);aspect-ratio:9/18;border-radius:38px;overflow:hidden;border:9px solid #05060b;box-shadow:0 0 0 1px rgba(255,255,255,.18),0 40px 80px -30px rgba(0,0,0,.8),0 0 70px -20px var(--a);position:relative}
body.tpl-mobile .hero-media::before{content:"";position:absolute;top:8px;left:50%;width:34%;height:16px;transform:translateX(-50%);border-radius:10px;background:#05060b;z-index:1}
body.tpl-mobile .hero-media img{width:100%;height:100%;object-fit:cover}
body.tpl-mobile nav.quick a{font-weight:600}
body.tpl-mobile nav.quick a:hover{color:var(--p);border-color:var(--p)}
body.tpl-mobile .eyebrow{background:linear-gradient(90deg,var(--p),var(--a));-webkit-background-clip:text;background-clip:text;color:transparent;letter-spacing:.1em}
body.tpl-mobile .sec-head h2{font-weight:800;letter-spacing:-.035em}
body.tpl-mobile .prod:hover{transform:translateY(-6px)}
body.tpl-mobile .prod .ph{margin:10px 10px 0;border-radius:18px;padding:16px;background:linear-gradient(160deg,color-mix(in srgb,var(--p) 8%,#fff),color-mix(in srgb,var(--a) 10%,#f1f2f8))}
body.tpl-mobile .prod .ph img{object-fit:contain}
body.tpl-mobile .prod .nm{font-weight:700}
body.tpl-mobile .price b{font-weight:800;color:var(--text);font-size:18px}
body.tpl-mobile .prod .off{background:linear-gradient(90deg,var(--p),var(--a));color:#fff}
body.tpl-mobile .info h3 i,body.tpl-mobile .social a{border-radius:14px}

/* ── Electronics: retail store, compact top bar, big banner photo ── */
body.tpl-electro{--bg:#eef2f7;--card:#fff;--text:#0f172a;--muted:#64748b;--line:#e2e8f0;--radius:14px;--shadow:0 0 0 1px var(--line);--body:"Inter",system-ui,sans-serif;--btn-r:10px}
body.tpl-electro .hero{background:var(--card);color:var(--text)}
body.tpl-electro .hero-bg{display:none}
body.tpl-electro .hero-in{padding:20px 24px 24px}
body.tpl-electro .hero-copy{gap:16px}
body.tpl-electro .hero-text{flex:1;display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;column-gap:20px}
body.tpl-electro .logo{width:58px;height:58px;border-radius:14px;padding:6px;box-shadow:0 0 0 1px var(--line)}
body.tpl-electro .hero h1{font-size:clamp(22px,2.8vw,30px);font-weight:800;letter-spacing:-.03em}
body.tpl-electro .hero .tag{font-size:14px;margin-top:2px;color:var(--muted);opacity:1;grid-column:1}
body.tpl-electro .actions{margin:0;grid-column:2;grid-row:1/3;gap:8px}
body.tpl-electro .btn{font-size:13.5px;padding:10px 16px}
body.tpl-electro .btn:hover{transform:none}
body.tpl-electro .btn-p{background:var(--p);color:var(--on-p)}
body.tpl-electro .btn-g{background:var(--bg);color:var(--text);box-shadow:none;backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-electro .hero-media{display:block;margin-top:20px;border-radius:18px;overflow:hidden;aspect-ratio:16/5;position:relative}
body.tpl-electro .hero-media::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,color-mix(in srgb,var(--p) 55%,transparent),transparent 60%)}
body.tpl-electro .hero-media img{width:100%;height:100%;object-fit:cover}
body.tpl-electro nav.quick{background:var(--p);border:0}
body.tpl-electro nav.quick a{color:color-mix(in srgb,var(--on-p) 82%,transparent);font-weight:600}
body.tpl-electro nav.quick a:hover{color:var(--on-p);border-color:var(--a)}
body.tpl-electro section.blk{padding-top:40px}
body.tpl-electro .eyebrow{display:none}
body.tpl-electro .sec-head{background:var(--card);border-radius:14px;padding:14px 18px;box-shadow:0 0 0 1px var(--line);margin-bottom:14px}
body.tpl-electro .sec-head h2{font-size:20px;font-weight:800;letter-spacing:-.02em}
body.tpl-electro .sec-head .sub{font-size:13.5px;margin-top:2px}
body.tpl-electro .grid{grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
body.tpl-electro .prod:hover{transform:none;box-shadow:0 0 0 2px var(--p),0 14px 30px -18px rgba(15,23,42,.4)}
body.tpl-electro .prod .ph{background:#fff;padding:18px}
body.tpl-electro .prod .ph img{object-fit:contain}
body.tpl-electro .prod .bd{border-top:1px solid var(--line)}
body.tpl-electro .prod .nm{font-size:14px;font-weight:600}
body.tpl-electro .price b{font-size:19px;font-weight:800;color:var(--text)}
body.tpl-electro .prod .off{border-radius:6px;background:var(--a);color:var(--on-a)}
body.tpl-electro .prod .oos{border-radius:6px}

/* ── Restaurant: warm paper, italic serif, menu-style list ── */
body.tpl-bistro{--bg:#f6efe3;--card:#fffaf1;--text:#2b1d14;--muted:#7a6656;--line:#e3d5c1;--radius:14px;--shadow:none;--body:"Work Sans",system-ui,sans-serif;--head:"Lora",Georgia,serif;--btn-r:999px}
body.tpl-bistro .hero{text-align:center;background:linear-gradient(180deg,color-mix(in srgb,var(--p) 75%,#1a120c),#1a120c)}
body.tpl-bistro .hero-bg::after{background:radial-gradient(ellipse at center,rgba(26,18,12,.45),rgba(26,18,12,.85))}
body.tpl-bistro .hero-in{padding:128px 24px 112px}
body.tpl-bistro .hero-copy{flex-direction:column;gap:26px}
body.tpl-bistro .logo{border-radius:50%;width:104px;height:104px;box-shadow:0 0 0 3px var(--a),0 0 0 10px rgba(255,255,255,.08)}
body.tpl-bistro .hero h1{font-style:italic;font-weight:600;font-size:clamp(46px,7.4vw,96px);letter-spacing:-.02em;line-height:1}
body.tpl-bistro .hero .tag{font-family:var(--head);font-style:italic;font-size:clamp(19px,2.2vw,24px);margin:16px auto 0}
body.tpl-bistro .actions{justify-content:center;margin-top:36px}
body.tpl-bistro .btn{font-weight:600}
body.tpl-bistro nav.quick{background:var(--bg)}
body.tpl-bistro nav.quick a:first-child{margin-left:auto}body.tpl-bistro nav.quick a:last-child{margin-right:auto}
body.tpl-bistro nav.quick a{font-family:var(--head);font-style:italic;font-size:16px;color:var(--text)}
body.tpl-bistro nav.quick a:hover{border-color:var(--a)}
body.tpl-bistro section.blk{padding-top:80px}
body.tpl-bistro .sec-head{justify-content:center;text-align:center;margin-bottom:40px}
body.tpl-bistro .eyebrow{color:var(--a);letter-spacing:.24em;font-size:11.5px}
body.tpl-bistro .sec-head h2{font-style:italic;font-weight:600;font-size:clamp(34px,4.6vw,52px)}
body.tpl-bistro .sec-head h2::after{content:"";display:block;width:64px;height:8px;margin:14px auto 0;background:radial-gradient(circle,var(--a) 2px,transparent 2.5px) center/12px 8px repeat-x}
body.tpl-bistro .grid{grid-template-columns:repeat(auto-fill,minmax(380px,1fr));gap:6px 48px}
body.tpl-bistro .prod{flex-direction:row;align-items:center;gap:18px;background:transparent;border-radius:0;padding:16px 0;border-bottom:1px dashed var(--line);overflow:visible}
body.tpl-bistro .prod:hover{transform:none;box-shadow:none}
body.tpl-bistro .prod .ph{width:84px;height:84px;flex-shrink:0;aspect-ratio:auto;border-radius:50%;font-size:26px;background:color-mix(in srgb,var(--a) 15%,var(--card))}
body.tpl-bistro .prod .off{top:-4px;left:-6px;font-size:10px;padding:3px 7px;background:var(--a);color:var(--on-a)}
body.tpl-bistro .prod .oos{display:none}
body.tpl-bistro .prod .bd{padding:0;display:grid;grid-template-columns:minmax(0,1fr) auto;column-gap:14px;row-gap:2px}
body.tpl-bistro .prod .nm{font-family:var(--head);font-size:20px;font-weight:600;grid-column:1}
body.tpl-bistro .prod .ds{grid-column:1/-1;grid-row:2}
body.tpl-bistro .price{grid-column:2;grid-row:1;margin:0;padding:0;flex-direction:column;align-items:flex-end;gap:0}
body.tpl-bistro .price b{font-family:var(--head);color:var(--text);font-size:18px;font-weight:600}
body.tpl-bistro .camp h3,body.tpl-bistro .info h3{font-style:italic;font-weight:600}
body.tpl-bistro .card{background:var(--card);box-shadow:0 0 0 1px var(--line)}
body.tpl-bistro .info h3 i{border-radius:50%}
body.tpl-bistro .about{text-align:center;font-family:var(--head);font-size:clamp(18px,2vw,22px);line-height:1.7;padding:48px 56px}

/* ── Auto parts: dark steel, slanted panels, technical type ── */
body.tpl-auto{--bg:#0f1115;--card:#171a21;--text:#e8eaee;--muted:#9097a3;--line:#262a33;--radius:6px;--shadow:0 0 0 1px var(--line);--body:"Inter",system-ui,sans-serif;--head:"Rajdhani","Inter",sans-serif;--btn-r:4px}
body.tpl-auto .hero{background:#0a0b0e}
body.tpl-auto .hero::before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(100deg,rgba(10,11,14,.96) 48%,transparent 48.2%);pointer-events:none}
body.tpl-auto .hero::after{content:"";position:absolute;top:0;bottom:0;left:48%;width:6px;z-index:1;background:var(--a);transform:skewX(-10deg)}
body.tpl-auto .hero-bg::after{display:none}
body.tpl-auto .hero-in{z-index:2;padding:104px 24px 96px}
body.tpl-auto .hero-copy{flex-direction:column;align-items:flex-start;gap:24px;max-width:540px}
body.tpl-auto .logo{border-radius:6px;width:76px;height:76px;padding:8px;box-shadow:none}
body.tpl-auto .hero h1{font-weight:700;text-transform:uppercase;font-style:italic;font-size:clamp(44px,6.6vw,84px);letter-spacing:-.01em;line-height:.92}
body.tpl-auto .hero .tag{opacity:.7;font-size:18px}
body.tpl-auto .btn{text-transform:uppercase;font-weight:600;letter-spacing:.06em;font-size:13px;padding:14px 22px;transform:skewX(-10deg)}
body.tpl-auto .btn:hover{transform:skewX(-10deg) translateY(-1px)}
body.tpl-auto .btn-p{background:var(--a);color:var(--on-a)}
body.tpl-auto .btn-g{background:rgba(255,255,255,.06);box-shadow:inset 0 0 0 1px rgba(255,255,255,.25);backdrop-filter:none;-webkit-backdrop-filter:none}
body.tpl-auto nav.quick{background:color-mix(in srgb,var(--bg) 85%,transparent)}
body.tpl-auto nav.quick a{font-family:var(--head);font-weight:700;text-transform:uppercase;letter-spacing:.06em;font-size:15px}
body.tpl-auto nav.quick a:hover{color:var(--text);border-color:var(--a)}
body.tpl-auto .eyebrow{color:var(--a);font-family:var(--head);font-size:14px;letter-spacing:.12em}
body.tpl-auto .eyebrow::before{content:"// "}
body.tpl-auto .sec-head h2{font-weight:700;text-transform:uppercase;font-style:italic;font-size:clamp(30px,4vw,46px);letter-spacing:0}
body.tpl-auto .prod{border-top:3px solid transparent}
body.tpl-auto .prod:hover{transform:translateY(-3px);border-top-color:var(--a);box-shadow:0 0 0 1px var(--line),0 20px 40px -20px rgba(0,0,0,.8)}
body.tpl-auto .prod .ph{background:radial-gradient(circle at 50% 40%,#232731,#13151a);color:#3a3f4a}
body.tpl-auto .prod .nm{font-weight:600}
body.tpl-auto .price b{font-family:var(--head);color:var(--a);font-weight:700;font-size:22px}
body.tpl-auto .prod .off,body.tpl-auto .camp .pill{border-radius:3px;background:var(--a);color:var(--on-a);font-family:var(--head);font-weight:700;font-size:13px;text-transform:uppercase}
body.tpl-auto .citem{background:var(--bg)}
body.tpl-auto .camp h3,body.tpl-auto .info h3{font-family:var(--head);text-transform:uppercase;font-weight:700;letter-spacing:0}
body.tpl-auto .info h3 i,body.tpl-auto .social a{border-radius:4px;background:color-mix(in srgb,var(--a) 15%,transparent);color:var(--a)}
body.tpl-auto .clist i,body.tpl-auto .citem .pr b{color:var(--a)}
body.tpl-auto .map .mbar .btn{background:var(--a);color:var(--on-a)}
body.tpl-auto .map iframe{filter:invert(.9) hue-rotate(180deg) saturate(.4)}
body.tpl-auto .b-dots button.on{background:var(--a)}

@media (max-width:820px){
  body.tpl-pharmacy .hero-in,body.tpl-mobile .hero-in{grid-template-columns:1fr;gap:36px;padding:56px 18px}
  body.tpl-hardware .hero-in,body.tpl-auto .hero-in{padding:72px 18px 60px}
  body.tpl-auto .hero::before{background:rgba(10,11,14,.82)}
  body.tpl-auto .hero::after{display:none}
  body.tpl-electro .hero-copy{flex-direction:row;align-items:center;gap:12px}
  body.tpl-electro .logo{width:48px;height:48px}
  body.tpl-electro .hero-text{grid-template-columns:1fr}
  body.tpl-electro .actions{grid-column:1;grid-row:auto;margin-top:10px}
  body.tpl-electro .hero-media{aspect-ratio:16/8}
  body.tpl-bistro .hero-in{padding:96px 18px 80px}
  body.tpl-bistro .hero-copy{align-items:center}
  body.tpl-bistro .grid{grid-template-columns:1fr}
  body.tpl-bistro .about{padding:28px 22px}
}


@media (max-width:820px){
  body.tpl-luxe .hero::before{inset:12px}
  body.tpl-luxe .hero-in{padding:100px 22px 90px}
  body.tpl-luxe .hero-copy,body.tpl-editorial .hero-copy{align-items:center}
  body.tpl-luxe section.blk,body.tpl-boutique section.blk,body.tpl-editorial section.blk{padding-top:64px}
  body.tpl-luxe .about,body.tpl-organic .about,body.tpl-boutique .about{padding:28px 22px}
  body.tpl-luxe .grid,body.tpl-boutique .grid,body.tpl-editorial .grid{gap:28px 12px}
  body.tpl-organic .hero-in,body.tpl-market .hero-in{grid-template-columns:1fr;gap:36px;padding:56px 18px}
  body.tpl-organic .hero-media{max-width:340px;width:100%;justify-self:center}
  body.tpl-boutique .hero-in{grid-template-columns:1fr;min-height:0}
  body.tpl-boutique .hero-copy{padding:56px 20px}
  body.tpl-boutique .hero-media{min-height:340px}
  body.tpl-market .hero-copy{flex-direction:row;align-items:center}
  body.tpl-market .logo{width:64px;height:64px;border-radius:16px}
  body.tpl-market .hero-media{transform:none}
  body.tpl-editorial .hero-in{padding:28px 18px 0}
  body.tpl-editorial .camp .cbd{padding:20px 0}
}

@media (max-width:820px){
  .wrap{padding:0 18px}
  .hero-in{padding:72px 18px 56px}
  .hero-copy{flex-direction:column;align-items:flex-start;gap:20px}
  .logo{width:84px;height:84px;border-radius:22px}
  section.blk{padding-top:48px}
  .grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
  .prod .bd{padding:12px 13px 14px}
  .prod .nm{font-size:14px}
  .camp{grid-template-columns:1fr}
  .camp .cimg{min-height:170px}
  .camp .cbd{padding:20px}
  .two{grid-template-columns:1fr}
  .about{padding:24px 22px}
  .info{padding:22px}
  .map iframe{height:300px}
  footer .wrap{flex-direction:column;text-align:center}
  body.tpl-studio .hero-in{padding:64px 18px 48px}
  body.tpl-studio .hero-copy,body.tpl-elegant .hero-copy{align-items:center}
  body.tpl-studio .hero-media{margin-top:40px;border-radius:22px;aspect-ratio:4/3}
  body.tpl-studio section.blk{padding:64px 0}
  body.tpl-studio .sec-head{margin-bottom:32px}
  body.tpl-studio .prod .ph{margin:12px 12px 0}
  body.tpl-studio .prod .bd{padding:14px 12px 18px}
  body.tpl-studio .prod .nm{font-size:15px}
  body.tpl-studio .info{padding:24px}
  body.tpl-minimal .hero-in{padding:56px 18px 48px}
  body.tpl-minimal .hero-media{margin-top:40px;aspect-ratio:4/3}
  body.tpl-minimal section.blk{padding-top:56px}
  body.tpl-minimal .sec-head{grid-template-columns:1fr;gap:6px}
  body.tpl-minimal .eyebrow{grid-row:auto;margin:0}
  body.tpl-minimal .about{padding:0}
  body.tpl-minimal .grid,body.tpl-elegant .grid,body.tpl-bold .grid{gap:28px 12px}
  body.tpl-tech .hero-in{grid-template-columns:1fr;gap:40px;padding:72px 18px 64px}
  body.tpl-tech section.blk{padding-top:56px}
  body.tpl-elegant .hero-in{padding:96px 18px 80px}
  body.tpl-elegant section.blk{padding-top:64px}
  body.tpl-elegant .about{padding:32px 22px}
  body.tpl-bold .hero-in{padding:128px 18px 56px}
  body.tpl-bold section.blk{padding-top:64px}
  body.tpl-fresh .hero{margin:10px;border-radius:28px}
  body.tpl-fresh .hero-in{padding:56px 22px 52px}
  body.tpl-catalog .hero-in{padding:16px 18px}
  body.tpl-catalog .hero-copy{flex-direction:row;align-items:center;gap:12px}
  body.tpl-catalog .logo{width:48px;height:48px;border-radius:12px}
  body.tpl-catalog .hero-text{grid-template-columns:1fr}
  body.tpl-catalog .actions{grid-column:1;grid-row:auto;margin-top:10px}
}
</style>
</head>
<body class="tpl-{{ $template }}"@if ($customVars) style="{{ $customVars }}"@endif>

@if ($isPreview)
  <div class="preview-bar"><b>Preview</b> - {{ $page->is_published ? 'this is how your live page looks.' : 'your page is not published yet, so only you can see this.' }}</div>
@endif

{{-- Header --}}
<header class="hero">
  @if ($page->background_url)<div class="hero-bg" style="background-image:url('{{ $page->background_url }}')"></div>@endif
  <div class="wrap hero-in">
    <div class="hero-copy">
      @if ($page->logo_url)<img class="logo" src="{{ $page->logo_url }}" alt="{{ $page->title }} logo">@endif
      <div class="hero-text">
        <h1>{{ $page->title }}</h1>
        @if ($page->tagline)<p class="tag">{{ $page->tagline }}</p>@endif
        <div class="actions">
          @if ($page->phone)<a class="btn btn-p" href="tel:{{ preg_replace('/[^\d+]/', '', $page->phone) }}"><i class="fa fa-phone"></i> Call us</a>@endif
          @if ($waDigits)<a class="btn btn-wa" href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>@endif
          @if ($mapOpen)<a class="btn btn-g" href="{{ $mapOpen }}" target="_blank" rel="noopener"><i class="fa fa-location-dot"></i> Directions</a>@endif
          @if ($page->website)<a class="btn btn-g" href="{{ $page->website }}" target="_blank" rel="noopener"><i class="fa fa-globe"></i> Website</a>@endif
        </div>
      </div>
    </div>
    @if ($page->background_url)<div class="hero-media"><img src="{{ $page->background_url }}" alt="{{ $page->title }}" loading="eager"></div>@endif
  </div>
</header>

@php
    $navLabels = ['banners' => 'Offers', 'campaigns' => 'Campaigns', 'discounts' => 'Deals', 'products' => 'Products', 'about' => 'About', 'hours' => 'Hours', 'contact' => 'Contact', 'map' => 'Location'];
    $filled = [
        'banners'   => count($banners) > 0,
        'campaigns' => count($campaigns) > 0,
        'discounts' => count($discounts) > 0,
        'products'  => count($products) > 0,
        'about'     => filled($aboutHtml),
        'hours'     => filled($hoursHtml),
        'contact'   => $page->phone || $page->email || $page->whatsapp || $page->address || $social,
        'map'       => (bool) $mapEmbed,
    ];
    $shown = array_values(array_filter($sections, fn ($k) => $filled[$k] ?? false));
    // Thumbnails render only the first blocks but keep the full menu, like the real page
    $navShown = isset($navSections) ? array_values(array_filter($navSections, fn ($k) => $filled[$k] ?? false)) : $shown;
    // Hours and contact sit side by side when both show one after the other.
    $paired = false;
@endphp

@if (count($navShown) > 2)
<nav class="quick"><div class="wrap">
  @foreach ($navShown as $k)<a href="#{{ $k }}">{{ $navLabels[$k] }}</a>@endforeach
</div></nav>
@endif

<main class="wrap">
@foreach ($shown as $i => $key)
  @if ($key === 'banners')
    <section class="blk banners" id="banners">
      <div class="b-track" id="b-track">
        @foreach ($banners as $bi => $b)
          @if (! empty($b['button_link']))
            <a class="banner" href="{{ $b['button_link'] }}" target="_blank" rel="noopener"><img src="{{ $b['image_url'] }}" alt="{{ $page->title }} offer {{ $bi + 1 }}" loading="{{ $bi === 0 ? 'eager' : 'lazy' }}"></a>
          @else
            <div class="banner"><img src="{{ $b['image_url'] }}" alt="{{ $page->title }} offer {{ $bi + 1 }}" loading="{{ $bi === 0 ? 'eager' : 'lazy' }}"></div>
          @endif
        @endforeach
      </div>
      @if (count($banners) > 1)
        <div class="b-dots" id="b-dots">@foreach ($banners as $bi => $b)<button type="button" aria-label="Banner {{ $bi + 1 }}" class="{{ $bi === 0 ? 'on' : '' }}"></button>@endforeach</div>
      @endif
    </section>

  @elseif ($key === 'campaigns')
    <section class="blk" id="campaigns">
      <div class="sec-head"><div><span class="eyebrow">Limited time</span><h2>Sale campaigns</h2><div class="sub">Offers running right now</div></div></div>
      <div class="camps">
        @foreach ($campaigns as $c)
          <article class="card camp">
            <div class="cimg">@if ($c['image_url'])<img src="{{ $c['image_url'] }}" alt="{{ $c['name'] }}">@else<i class="fa fa-bullhorn"></i>@endif</div>
            <div class="cbd">
              @if ($c['label'])<span class="pill">{{ $c['label'] }} on everything</span>@elseif ($c['item_count'])<span class="pill">{{ $c['item_count'] }} products on offer</span>@endif
              <h3>{{ $c['name'] }}</h3>
              @if ($c['description'])<div class="muted">{{ $c['description'] }}</div>@endif
              @if ($c['ends_at'])<div class="muted"><i class="fa fa-clock"></i> Ends {{ $fmtDate($c['ends_at']) }}</div>@endif
              @if ($c['items'])
                <div class="items">
                  @foreach ($c['items'] as $it)
                    <div class="citem">
                      @if ($it['image_url'])<img src="{{ $it['image_url'] }}" alt="">@else<span class="ci"><i class="fa fa-box"></i></span>@endif
                      <div style="min-width:0"><div class="n">{{ $it['name'] }}</div>
                        <div class="pr"><b>{{ $money($it['sale_price']) }}</b>@if ($it['sale_price'] < $it['price'])<s>{{ $money($it['price']) }}</s>@endif</div></div>
                    </div>
                  @endforeach
                </div>
              @endif
            </div>
          </article>
        @endforeach
      </div>
    </section>

  @elseif ($key === 'discounts')
    <section class="blk" id="discounts">
      <div class="sec-head"><div><span class="eyebrow">Deals</span><h2>Hot deals</h2><div class="sub">Products on discount right now</div></div></div>
      <div class="grid">
        @foreach ($discounts as $d)
          <article class="card prod">
            <div class="ph">@if ($d['image_url'])<img src="{{ $d['image_url'] }}" alt="{{ $d['product'] }}" loading="lazy">@else<i class="fa fa-tag"></i>@endif
              @if ($d['label'])<span class="off">{{ $d['label'] }}</span>@endif</div>
            <div class="bd">
              <div class="nm">{{ $d['product'] }}</div>
              @if ($d['ends_at'])<div class="ds">Until {{ $fmtDate($d['ends_at']) }}</div>@endif
              <div class="price"><b>{{ $money($d['sale_price']) }}</b>@if ($d['sale_price'] < $d['price'])<s>{{ $money($d['price']) }}</s>@endif</div>
            </div>
          </article>
        @endforeach
      </div>
    </section>

  @elseif ($key === 'products')
    <section class="blk" id="products">
      <div class="sec-head"><div><span class="eyebrow">Shop</span><h2>Our products</h2><div class="sub">A few things we think you will love</div></div></div>
      <div class="grid">
        @foreach ($products as $p)
          <article class="card prod">
            <div class="ph">@if ($p['image_url'])<img src="{{ $p['image_url'] }}" alt="{{ $p['name'] }}" loading="lazy">@else<i class="fa fa-box-open"></i>@endif
              @if ($p['discount_label'])<span class="off">{{ $p['discount_label'] }}</span>@endif
              @if (! $p['in_stock'] && ! $p['has_variants'])<span class="oos">Out of stock</span>@endif</div>
            <div class="bd">
              <div class="nm">{{ $p['name'] }}</div>
              @if ($p['description'])<div class="ds">{{ $p['description'] }}</div>@endif
              <div class="price">
                @if ($p['sale_price'] !== null)<b>{{ $money($p['sale_price']) }}</b><s>{{ $money($p['price']) }}</s>
                @else<b>{{ $p['has_variants'] ? 'From ' : '' }}{{ $money($p['price']) }}</b>@endif
              </div>
            </div>
          </article>
        @endforeach
      </div>
    </section>

  @elseif ($key === 'about')
    <section class="blk" id="about">
      <div class="sec-head"><div><span class="eyebrow">Our story</span><h2>About us</h2></div></div>
      <div class="card about rich">{!! $aboutHtml !!}</div>
    </section>

  @elseif (($key === 'hours' || $key === 'contact') && ! $paired)
    @php
        $next = $shown[$i + 1] ?? null;
        $pair = ($key === 'hours' && $next === 'contact') || ($key === 'contact' && $next === 'hours');
        $paired = $pair;
        $blocks = $pair ? [$key, $next] : [$key];
    @endphp
    <section class="blk" id="{{ $key }}">
      @if ($pair)<span id="{{ $next }}"></span>@endif
      <div class="sec-head"><div><span class="eyebrow">{{ $pair ? 'Visit' : ($key === 'hours' ? 'Hours' : 'Get in touch') }}</span><h2>{{ $pair ? 'Visit us' : ($key === 'hours' ? 'Opening hours' : 'Contact us') }}</h2></div></div>
      <div class="{{ $pair ? 'two' : '' }}">
        @foreach ($blocks as $blk)
          @if ($blk === 'hours')
            <div class="card info"><h3><i class="fa fa-clock"></i> Opening hours</h3><div class="hours rich">{!! $hoursHtml !!}</div></div>
          @else
            <div class="card info"><h3><i class="fa fa-address-card"></i> Contact us</h3>
              <ul class="clist">
                @if ($page->phone)<li><i class="fa fa-phone"></i><a href="tel:{{ preg_replace('/[^\d+]/', '', $page->phone) }}">{{ $page->phone }}</a></li>@endif
                @if ($page->whatsapp)<li><i class="fa-brands fa-whatsapp"></i><a href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener">{{ $page->whatsapp }}</a></li>@endif
                @if ($page->email)<li><i class="fa fa-envelope"></i><a href="mailto:{{ $page->email }}">{{ $page->email }}</a></li>@endif
                @if ($page->address)<li><i class="fa fa-location-dot"></i>@if ($mapOpen)<a href="{{ $mapOpen }}" target="_blank" rel="noopener">{{ $page->address }}</a>@else<span>{{ $page->address }}</span>@endif</li>@endif
                @if ($page->website)<li><i class="fa fa-globe"></i><a href="{{ $page->website }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $page->website) }}</a></li>@endif
              </ul>
              @if ($social)
                <div class="social">@foreach ($social as $net => $url)<a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($net) }}"><i class="fa-brands {{ $socialIcons[$net] ?? 'fa-link' }}"></i></a>@endforeach</div>
              @endif
            </div>
          @endif
        @endforeach
      </div>
    </section>

  @elseif ($key === 'map')
    <section class="blk" id="map">
      <div class="sec-head"><div><span class="eyebrow">Location</span><h2>Find us</h2>@if ($page->address)<div class="sub">{{ $page->address }}</div>@endif</div></div>
      <div class="card map">
        @if ($thumb)<div class="map-ph"><i class="fa fa-map-location-dot"></i></div>@else<iframe src="{{ $mapEmbed }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Map"></iframe>@endif
        @if ($mapOpen)
          <div class="mbar"><span><i class="fa fa-location-dot" style="color:var(--p)"></i> {{ $page->title }}</span>
            <a class="btn" href="{{ $mapOpen }}" target="_blank" rel="noopener"><i class="fa fa-diamond-turn-right"></i> Open in Google Maps</a></div>
        @endif
      </div>
    </section>
  @endif
@endforeach

@if (! $shown)
  <section class="blk"><div class="card about" style="text-align:center;color:var(--muted)">More details coming soon.</div></section>
@endif
</main>

<footer>
  <div class="wrap">
    <span>&copy; {{ now()->year }} {{ $page->title }}</span>
    <span class="pw">Powered by Zeebroo</span>
  </div>
</footer>

@if ($waDigits && ! $thumb)
  <a class="fab" href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
@endif

@unless ($thumb)
<script>
(function () {
  var track = document.getElementById('b-track'), dots = document.getElementById('b-dots');
  if (!track || !dots) return;
  var btns = dots.querySelectorAll('button'), n = btns.length, cur = 0, timer;
  function go(i) { cur = (i + n) % n; track.scrollTo({ left: track.clientWidth * cur + 16 * cur, behavior: 'smooth' }); }
  function mark() { cur = Math.round(track.scrollLeft / (track.clientWidth + 16)); btns.forEach(function (b, i) { b.classList.toggle('on', i === cur); }); }
  function auto() { clearInterval(timer); timer = setInterval(function () { go(cur + 1); }, 5000); }
  btns.forEach(function (b, i) { b.addEventListener('click', function () { go(i); auto(); }); });
  track.addEventListener('scroll', function () { window.requestAnimationFrame(mark); });
  auto();
})();
</script>
@endunless
</body>
</html>
