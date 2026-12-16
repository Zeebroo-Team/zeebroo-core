{{--
  Website extras for a custom template (/shop/{slug}/extras.js): the chat box and the WhatsApp button
  of the built-in design, added to every page of an uploaded template that the owner switched them on
  for (Website Design > Custom template > Website extras). Rendered as JavaScript, not HTML.

  The template's page is sandboxed, so this script only adds its own elements under #zb-extras and
  reads the Shop API like the template does. Colours and corners come from the store; fonts follow
  the template. Chat links go to the template's pages (manifest.json "links", else the starter's routes).
--}}
@php
    use Modules\Ecommerce\Models\Store;

    $flags  = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;
    $accent = $store->theme_color ?: '#7c3aed';
    // Stack the WhatsApp button above the chat button when both sit in the same corner.
    $btn     = ['sm' => 48, 'md' => 58, 'lg' => 68][$chat['button_size']] ?? 58;
    $waLeft  = $chatOn && $chat['position'] === 'left';
    $waAbove = $chatOn ? $btn + 14 : 0;
    $css = '#zb-extras{--accent:' . $accent . ';--on-accent:' . Store::readableOn($accent) . ';--card:#fff;--text:#1f2937;--muted:#6b7280;--border:#e5e7eb;'
        . '--radius:14px;--btn-radius:10px;--font:inherit;--font-head:inherit;--head-weight:700;font-size:16px;line-height:1.5;text-align:left;letter-spacing:normal}'
        . '#zb-extras *,#zb-extras *::before,#zb-extras *::after{box-sizing:border-box}'
        . '#zb-extras button,#zb-extras input{margin:0;text-transform:none;letter-spacing:normal}'
        . '#zb-extras .zb-wa{position:fixed;' . ($waLeft ? 'left' : 'right') . ':18px;bottom:calc(' . (18 + $waAbove) . 'px + env(safe-area-inset-bottom));z-index:45;width:56px;height:56px;border-radius:50%;background:#25d366;color:#fff;display:grid;place-items:center;font-size:30px;text-decoration:none;box-shadow:0 8px 24px rgba(0,0,0,.25);transition:transform .15s}'
        . '#zb-extras .zb-wa:hover{transform:scale(1.07)}'
        . '@media (max-width:560px){#zb-extras .zb-wa{width:50px;height:50px;font-size:26px;' . ($waLeft ? 'left' : 'right') . ':14px;bottom:calc(' . (14 + $waAbove) . 'px + env(safe-area-inset-bottom))}}'
        . '@media (prefers-reduced-motion:reduce){#zb-extras .zb-wa{transition:none}}'
        . ($chatOn ? view('ecommerce::partials.chat-styles')->render() : '');
    $html = ($wa ? '<a class="zb-wa" href="' . e($wa) . '" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>' : '')
        . ($chatOn ? view('ecommerce::partials.chat-box', ['store' => $store, 'chat' => $chat])->render() : '');
@endphp
(function () {
  'use strict';
  if (window.__zbExtras) return;
  window.__zbExtras = true;

  function start() {
    // Icons: Font Awesome, unless the template already loads it.
    if (!document.querySelector('link[href*="font-awesome"],link[href*="fontawesome"]')) {
      const fa = document.createElement('link');
      fa.rel = 'stylesheet';
      fa.href = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css';
      document.head.appendChild(fa);
    }
    const style = document.createElement('style');
    style.textContent = {!! json_encode($css, $flags) !!};
    document.head.appendChild(style);
    const root = document.createElement('div');
    root.id = 'zb-extras';
    root.className = {!! json_encode($chatOn ? 'chat-' . $chatLook : '', $flags) !!};
    root.innerHTML = {!! json_encode($html, $flags) !!};
    document.body.appendChild(root);
@if($chatOn)

    // The chat box answers from the store's details; product answers need the catalog (Shop API).
    const C = {!! json_encode($chatCfg, $flags) !!};
    if (!C.products) { chatBox(C, [], []); return; }
    fetch({!! json_encode($catalogUrl, $flags) !!}, { headers: { Accept: 'application/json' } })
      .then(r => r.ok ? r.json() : null)
      .then(j => chatBox(C, (j && j.data && j.data.products) || [], (j && j.data && j.data.categories) || []))
      .catch(() => chatBox(C, [], []));
@endif
  }

@if($chatOn)
  function chatBox(CHAT, PRODUCTS, CATS) {
    const cfg      = window.ZEEBROO_CONFIG || {};
    const PREVIEW  = !!cfg.preview;
    const STORE    = {!! json_encode($store->name, $flags) !!};
    const CUR      = {!! json_encode($store->currency ?: '', $flags) !!};
    const KEY      = 'sf-cart-' + {!! json_encode($store->slug, $flags) !!};
    const SHIP     = {!! json_encode(['flat' => (float) $store->shipping_flat_rate, 'local' => (float) $store->local_shipping_rate, 'towns' => $store->shopTowns(), 'freeOver' => $store->free_shipping_over !== null ? (float) $store->free_shipping_over : null], $flags) !!};
    const MIN      = {!! json_encode($store->min_order_amount !== null ? (float) $store->min_order_amount : null, $flags) !!};
    const PAY      = {!! json_encode(array_values($pay), $flags) !!};
    const POLICY   = {!! json_encode((object) $pages->all(), $flags) !!};
    const LINKS    = {!! json_encode($links, $flags) !!};
    const $   = s => document.querySelector(s);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const money = n => (CUR ? CUR + ' ' : '') + (Number(n) || 0).toFixed(2);
    // Pages of the template: hash routes and full addresses as they are, other paths from the template's folder.
    const CHAT_LINK = (what, id) => {
      const u = String(LINKS[what] || LINKS.shop || '#').replace('{id}', encodeURIComponent(id ?? ''));
      return /^(#|https?:)/i.test(u) ? u : (cfg.assets || '') + u;
    };

    @include('ecommerce::partials.chat-script')
  }
@endif

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
