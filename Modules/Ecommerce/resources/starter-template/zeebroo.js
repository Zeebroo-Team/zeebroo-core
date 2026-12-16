/*!
 * zeebroo.js - Shop API helper for Zeebroo website templates (Shop API version 1).
 *
 * Keep this file in the top folder of your template and load it on every page:
 *   <script src="zeebroo.config.js"></script>
 *   <script src="zeebroo.js"></script>
 *
 * Everything lives on window.Zeebroo. Full reference: API.md.
 */
(function (global) {
  'use strict';

  var VERSION = 1;

  // ── Config ───────────────────────────────────────────────────────────────
  // When the website runs on the shop's own address the server fills in
  // window.ZEEBROO_CONFIG. Locally (and on another server) zeebroo.config.js does.
  function config() {
    return global.ZEEBROO_CONFIG || {};
  }

  function apiUrl(path) {
    var c = config();
    if (!c.api || !c.shop) {
      throw new ZeebrooError('Zeebroo is not set up: put "api" and "shop" in zeebroo.config.js.', 0);
    }
    return String(c.api).replace(/\/+$/, '') + '/' + encodeURIComponent(c.shop) + (path ? '/' + path : '');
  }

  // ── Errors ───────────────────────────────────────────────────────────────
  // status: HTTP status (0 = network problem). errors: {field: [messages]} on 422.
  function ZeebrooError(message, status, errors) {
    this.name = 'ZeebrooError';
    this.message = message;
    this.status = status || 0;
    this.errors = errors || null;
  }
  ZeebrooError.prototype = Object.create(Error.prototype);
  ZeebrooError.prototype.constructor = ZeebrooError;

  function request(method, path, body) {
    var opts = { method: method, headers: { Accept: 'application/json' } };
    if (body !== undefined) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    return fetch(apiUrl(path), opts).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (json) {
        if (res.ok) return json.data;
        var first = json.errors ? Object.keys(json.errors).map(function (k) { return json.errors[k][0]; })[0] : null;
        var msg = first || json.message || (res.status === 429
          ? 'Too many tries - please wait a minute and try again.'
          : 'Something went wrong (' + res.status + '). Please try again.');
        throw new ZeebrooError(msg, res.status, json.errors);
      });
    }, function () {
      throw new ZeebrooError('Could not reach the shop. Check your internet connection and try again.', 0);
    });
  }

  // ── Storage ──────────────────────────────────────────────────────────────
  // localStorage when the page may use it. On the shop's own address the page runs
  // sandboxed (no localStorage), so the cart is kept in window.name instead. There the
  // server saves window.name for each visitor and gives it back on every page, so it
  // lasts across pages, reloads and new tabs.
  var storage = (function () {
    try {
      var t = '__zb_t';
      global.localStorage.setItem(t, '1');
      global.localStorage.removeItem(t);
      return {
        get: function (k) { try { return JSON.parse(global.localStorage.getItem(k)); } catch (_) { return null; } },
        set: function (k, v) { try { global.localStorage.setItem(k, JSON.stringify(v)); } catch (_) {} },
      };
    } catch (_) {
      var mem = {};
      try { var saved = JSON.parse(global.name || '{}'); if (saved && saved.__zb) mem = saved.__zb; } catch (_) {}
      return {
        get: function (k) { return k in mem ? mem[k] : null; },
        set: function (k, v) { mem[k] = v; try { global.name = JSON.stringify({ __zb: mem }); } catch (_) {} },
      };
    }
  })();

  // ── Store and catalog (loaded once, then cached) ─────────────────────────
  var cache = { store: null, catalog: null, storeP: null, catalogP: null };

  function store() {
    if (!cache.storeP) {
      cache.storeP = request('GET', '').then(function (d) { cache.store = d; return d; }, function (e) { cache.storeP = null; throw e; });
    }
    return cache.storeP;
  }

  function catalog() {
    if (!cache.catalogP) {
      cache.catalogP = request('GET', 'catalog').then(function (d) { cache.catalog = d; return d; }, function (e) { cache.catalogP = null; throw e; });
    }
    return cache.catalogP;
  }

  // Both at once - most pages need them together.
  function load() {
    return Promise.all([store(), catalog()]).then(function (r) { return { store: r[0], catalog: r[1] }; });
  }

  function product(id) {
    var list = cache.catalog ? cache.catalog.products : [];
    for (var i = 0; i < list.length; i++) if (String(list[i].id) === String(id)) return list[i];
    return null;
  }

  function category(id) {
    var list = cache.catalog ? cache.catalog.categories : [];
    for (var i = 0; i < list.length; i++) if (String(list[i].id) === String(id)) return list[i];
    return null;
  }

  // Products of a category (a parent category also has its subcategories' products).
  function productsIn(categoryId) {
    var list = cache.catalog ? cache.catalog.products : [];
    return list.filter(function (p) { return (p.category_ids || []).map(String).indexOf(String(categoryId)) !== -1; });
  }

  // ── Products ─────────────────────────────────────────────────────────────
  function hasVariants(p) { return !!(p && p.variants && p.variants.length); }

  // The variant matching the chosen option values ({optionId: valueId}), or null.
  function variantFor(p, chosen) {
    if (!hasVariants(p)) return null;
    var ids = (p.options || []).map(function (o) { return String(o.id); });
    for (var i = 0; i < p.variants.length; i++) {
      var v = p.variants[i], ok = true;
      for (var j = 0; j < ids.length; j++) {
        if (String(v.values[ids[j]]) !== String(chosen[ids[j]])) { ok = false; break; }
      }
      if (ok) return v;
    }
    return null;
  }

  function discount(p) {
    return p && p.compare_at_price && p.compare_at_price > p.price ? Math.round((1 - p.price / p.compare_at_price) * 100) : 0;
  }

  // "LKR 1,250.00" using the store's currency.
  function money(n) {
    var cur = cache.store && cache.store.currency ? cache.store.currency + ' ' : '';
    var num = Number(n) || 0;
    return cur + num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // ── Cart ─────────────────────────────────────────────────────────────────
  // Saved per shop. Each line key is "productId:variantId" (variantId 0 when the product has none).
  var listeners = [];
  function cartKey() { return 'zb-cart-' + (config().shop || ''); }
  function readCart() { var c = storage.get(cartKey()); return c && typeof c === 'object' ? c : {}; }
  function writeCart(c) {
    storage.set(cartKey(), c);
    listeners.forEach(function (fn) { try { fn(cart); } catch (e) { console.error(e); } });
  }
  function keyOf(productId, variantId) { return productId + ':' + (variantId || 0); }

  var cart = {
    // Raw lines: [{key, product_id, variant_id, quantity}]
    items: function () {
      var c = readCart();
      return Object.keys(c).map(function (k) {
        var parts = k.split(':');
        return { key: k, product_id: Number(parts[0]), variant_id: Number(parts[1]) || null, quantity: c[k] };
      });
    },
    // Lines with product details and prices (needs catalog() loaded). Lines whose product
    // is no longer on sale are left out.
    lines: function () {
      return cart.items().map(function (it) {
        var p = product(it.product_id);
        if (!p) return null;
        var v = null;
        if (it.variant_id) {
          for (var i = 0; i < (p.variants || []).length; i++) if (p.variants[i].id === it.variant_id) v = p.variants[i];
          if (!v) return null;
        } else if (hasVariants(p)) {
          return null;
        }
        var price = v ? v.price : p.price;
        return {
          key: it.key, product: p, variant: v,
          title: p.title + (v ? ' - ' + v.label : ''),
          image_url: (v && v.image_url) || p.image_url,
          price: price, quantity: it.quantity, total: price * it.quantity,
          in_stock: v ? v.in_stock : p.in_stock,
        };
      }).filter(Boolean);
    },
    add: function (productId, quantity, variantId) {
      var c = readCart(), k = keyOf(productId, variantId);
      c[k] = Math.min(999, (c[k] || 0) + (quantity || 1));
      writeCart(c);
    },
    set: function (key, quantity) {
      var c = readCart();
      if (quantity > 0) c[key] = Math.min(999, Math.floor(quantity)); else delete c[key];
      writeCart(c);
    },
    remove: function (key) { cart.set(key, 0); },
    clear: function () { writeCart({}); },
    count: function () { return cart.items().reduce(function (n, it) { return n + it.quantity; }, 0); },
    subtotal: function () { return cart.lines().reduce(function (n, l) { return n + l.total; }, 0); },
    // Called with the cart after every change (add, set, remove, clear).
    onChange: function (fn) { listeners.push(fn); },
  };

  // ── Shipping and totals (the server works out the final amounts) ─────────
  function townKey(t) { return String(t || '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ''); }

  function shipping(subtotal, town) {
    var s = cache.store && cache.store.shipping;
    if (!s) return 0;
    if (s.free_over && subtotal >= s.free_over) return 0;
    var key = townKey(town);
    var local = key && (s.towns || []).some(function (t) { return townKey(t) === key; });
    return local ? s.local_rate : s.flat_rate;
  }

  function totals(town) {
    var sub = cart.subtotal(), ship = cart.count() ? shipping(sub, town) : 0;
    var min = cache.store ? cache.store.min_order_amount : null;
    return { subtotal: sub, shipping: ship, total: sub + ship, min_order: min, below_min: !!(min && sub < min) };
  }

  // ── Orders, tracking, contact ────────────────────────────────────────────
  // details: {name, phone, address, city, email?, notes?, payment_method, custom?: {fieldKey: answer}}
  // Sends the cart as the order. On success the cart is emptied and, for online payment, the
  // customer is sent to the payment page (pass {redirect: false} to handle that yourself).
  function checkout(details, opts) {
    opts = opts || {};
    var items = cart.items().map(function (it) {
      return { listing_id: it.product_id, variant_id: it.variant_id, quantity: it.quantity };
    });
    if (!items.length) return Promise.reject(new ZeebrooError('Your cart is empty.', 422));
    var body = {};
    Object.keys(details || {}).forEach(function (k) { body[k] = details[k]; });
    body.items = items;
    return request('POST', 'checkout', body).then(function (order) {
      cart.clear();
      if (opts.redirect !== false) pay(order);
      return order;
    });
  }

  // Sends the customer on to pay online, when the order needs it. Returns true if it did.
  function pay(order) {
    var p = order && order.payment;
    if (p && p.redirect_url) { global.location.href = p.redirect_url; return true; }
    if (p && p.form) {
      var f = document.createElement('form');
      f.method = 'POST'; f.action = p.form.action; f.style.display = 'none';
      Object.keys(p.form.fields || {}).forEach(function (k) {
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = k; i.value = p.form.fields[k] == null ? '' : p.form.fields[k];
        f.appendChild(i);
      });
      document.body.appendChild(f); f.submit();
      return true;
    }
    return false;
  }

  function track(orderNo, phone) {
    return request('POST', 'track', { order_no: orderNo, phone: phone });
  }

  // fields: {fieldKey: answer} for the store's contact form (store().contact_page.fields).
  function contact(fields, branch) {
    return request('POST', 'contact', { fields: fields, branch: branch || null });
  }

  // ── Helpers ──────────────────────────────────────────────────────────────
  // URL of a file in your template (images you reference from JavaScript).
  function asset(path) { return (config().assets || '') + String(path).replace(/^\/+/, ''); }

  // Escape text before putting it into HTML.
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  global.Zeebroo = {
    version: VERSION,
    config: config,
    store: store,
    catalog: catalog,
    load: load,
    product: product,
    category: category,
    productsIn: productsIn,
    hasVariants: hasVariants,
    variantFor: variantFor,
    discount: discount,
    money: money,
    cart: cart,
    shipping: shipping,
    totals: totals,
    checkout: checkout,
    pay: pay,
    track: track,
    contact: contact,
    asset: asset,
    esc: esc,
    storage: storage,
    Error: ZeebrooError,
  };
})(window);
