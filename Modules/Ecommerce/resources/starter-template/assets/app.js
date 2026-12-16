/*
 * Starter shop - every page of the website, drawn with the Shop API (zeebroo.js).
 *
 * Pages switch with the address after "#":
 *   #/            home            #/shop?c=ID&q=text   shop (category, search)
 *   #/p/ID        product page    #/cart               cart
 *   #/checkout    checkout        #/done               order placed
 *   #/track       track an order  #/contact            contact form
 *   #/page/KEY    policy and custom pages (shipping, returns, privacy, terms ...)
 *
 * Change anything you like. Keep using Zeebroo.* for data, cart and orders. See API.md.
 */
(function () {
  'use strict';

  var Z = Zeebroo, esc = Z.esc, money = Z.money;
  var $ = function (s) { return document.querySelector(s); };
  var view = $('#view');
  var S = null;       // store details (Z.store())
  var CAT = null;     // catalog: {products, categories, brands}
  var lastOrder = null;

  // ── Start ────────────────────────────────────────────────────────────────
  Z.load().then(function (r) {
    S = r.store; CAT = r.catalog;
    applyStore();
    Z.cart.onChange(updateCount);
    updateCount();
    window.addEventListener('hashchange', route);
    route();
  }).catch(function (e) {
    view.innerHTML = '<div class="empty"><h2>The shop could not be loaded</h2><p>' + esc(e.message) + '</p></div>';
  });

  function applyStore() {
    document.title = S.seo.title || S.name;
    document.documentElement.style.setProperty('--brand', S.theme_color || '#7c3aed');
    $('#shop-name').textContent = S.name;
    if (S.logo_url) { var l = $('#logo'); l.src = S.logo_url; l.hidden = false; }
    if (S.announcement) { var a = $('#announce'); a.textContent = S.announcement; a.hidden = false; }
    renderFooter();
  }

  function updateCount() { $('#cart-count').textContent = Z.cart.count(); }

  function toast(msg) {
    var t = $('#toast');
    t.textContent = msg; t.classList.add('on');
    clearTimeout(toast.timer);
    toast.timer = setTimeout(function () { t.classList.remove('on'); }, 2200);
  }

  // ── Router ───────────────────────────────────────────────────────────────
  function route() {
    var hash = location.hash.replace(/^#\/?/, '');
    var path = hash.split('?')[0], query = new URLSearchParams(hash.split('?')[1] || '');
    var parts = path.split('/');
    window.scrollTo(0, 0);

    if (!S.is_published) return offline();
    switch (parts[0]) {
      case '':         return home();
      case 'shop':     return shop(query);
      case 'p':        return productPage(parts[1]);
      case 'cart':     return cartPage();
      case 'checkout': return checkoutPage();
      case 'done':     return donePage();
      case 'track':    return trackPage();
      case 'contact':  return contactPage();
      case 'page':     return infoPage(parts[1]);
      default:         return notFound();
    }
  }

  // ── Pieces ───────────────────────────────────────────────────────────────
  function priceHtml(p) {
    var from = Z.hasVariants(p) && p.price_max > p.price ? 'From ' : '';
    return '<span class="price">' + from + money(p.price) + '</span>'
      + (p.compare_at_price ? ' <s class="was">' + money(p.compare_at_price) + '</s>' : '');
  }

  function card(p) {
    var off = Z.discount(p);
    return '<a class="card" href="#/p/' + p.id + '">'
      + '<span class="card-img">' + (p.image_url ? '<img src="' + esc(p.image_url) + '" alt="" loading="lazy">' : '') + (off ? '<em class="badge">-' + off + '%</em>' : '') + '</span>'
      + '<span class="card-body"><b>' + esc(p.title) + '</b>' + priceHtml(p)
      + (p.in_stock ? '' : '<small class="muted">Out of stock</small>') + '</span></a>';
  }

  function grid(list) {
    return list.length ? '<div class="grid">' + list.map(card).join('') + '</div>' : '<p class="muted">No products here yet.</p>';
  }

  function topCategories() { return CAT.categories.filter(function (c) { return !c.parent_id; }); }

  // ── Pages ────────────────────────────────────────────────────────────────
  function home() {
    var slide = (S.slides || [])[0];
    var heroImg = (slide && slide.image_url) || S.banner_url;
    var featured = CAT.products.filter(function (p) { return p.is_featured; }).slice(0, 8);
    var sale = CAT.products.filter(function (p) { return Z.discount(p) > 0; }).slice(0, 8);

    view.innerHTML =
      '<section class="hero"' + (heroImg ? ' style="background-image:url(\'' + esc(heroImg) + '\')"' : '') + '>'
      + '<div class="hero-text"><h1>' + esc((slide && slide.title) || S.name) + '</h1>'
      + '<p>' + esc((slide && slide.subtitle) || S.tagline || '') + '</p>'
      + '<a class="btn" href="#/shop">' + esc((slide && slide.button_text) || 'Shop now') + '</a></div></section>'
      + (topCategories().length ? '<h2>Shop by category</h2><div class="chips">' + topCategories().map(function (c) {
          return '<a class="chip" href="#/shop?c=' + c.id + '">' + esc(c.name) + '</a>';
        }).join('') + '</div>' : '')
      + (featured.length ? '<h2>Featured</h2>' + grid(featured) : '')
      + (sale.length ? '<h2>On sale</h2>' + grid(sale) : '')
      + '<h2>All products</h2>' + grid(CAT.products.slice(0, 12))
      + (CAT.products.length > 12 ? '<p class="center"><a class="btn btn-line" href="#/shop">See all products</a></p>' : '');
  }

  function shop(query) {
    var c = query.get('c'), q = (query.get('q') || '').trim().toLowerCase(), sort = query.get('sort') || '';
    var list = c ? Z.productsIn(c) : CAT.products.slice();
    if (q) list = list.filter(function (p) { return (p.title + ' ' + (p.description || '') + ' ' + (p.sku || '')).toLowerCase().indexOf(q) !== -1; });
    if (sort === 'price-asc') list.sort(function (a, b) { return a.price - b.price; });
    if (sort === 'price-desc') list.sort(function (a, b) { return b.price - a.price; });
    var cat = c ? Z.category(c) : null;

    view.innerHTML = '<h1>' + esc(cat ? cat.name : 'Shop') + '</h1>'
      + '<form class="filters" id="filters">'
      + '<input name="q" type="search" placeholder="Search products" value="' + esc(query.get('q') || '') + '">'
      + '<select name="c"><option value="">All categories</option>' + CAT.categories.map(function (x) {
          return '<option value="' + x.id + '"' + (String(x.id) === c ? ' selected' : '') + '>' + (x.parent_id ? '- ' : '') + esc(x.name) + '</option>';
        }).join('') + '</select>'
      + '<select name="sort"><option value="">Best match</option><option value="price-asc"' + (sort === 'price-asc' ? ' selected' : '') + '>Price: low to high</option><option value="price-desc"' + (sort === 'price-desc' ? ' selected' : '') + '>Price: high to low</option></select>'
      + '<button class="btn" type="submit">Go</button></form>'
      + '<p class="muted">' + list.length + ' product' + (list.length === 1 ? '' : 's') + '</p>' + grid(list);

    $('#filters').addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(e.target), qs = new URLSearchParams();
      fd.forEach(function (v, k) { if (v) qs.set(k, v); });
      location.hash = '#/shop' + (qs.toString() ? '?' + qs : '');
    });
  }

  function productPage(id) {
    var p = Z.product(id);
    if (!p) return notFound();
    var chosen = {};
    // Start on the first variant that is in stock.
    if (Z.hasVariants(p)) {
      var first = p.variants.filter(function (v) { return v.in_stock; })[0] || p.variants[0];
      Object.keys(first.values).forEach(function (k) { chosen[k] = first.values[k]; });
    }

    function draw() {
      var v = Z.variantFor(p, chosen);
      var price = v ? v.price : p.price, was = v ? v.compare_at_price : p.compare_at_price;
      var stock = v ? v.in_stock : p.in_stock;
      var img = (v && v.image_url) || p.image_url;
      view.innerHTML = '<div class="pd">'
        + '<div class="pd-img">' + (img ? '<img src="' + esc(img) + '" alt="">' : '') + '</div>'
        + '<div class="pd-info"><h1>' + esc(p.title) + '</h1>'
        + (p.brand ? '<p class="muted">' + esc(p.brand.name) + '</p>' : '')
        + '<p class="pd-price"><span class="price">' + money(price) + '</span>' + (was ? ' <s class="was">' + money(was) + '</s>' : '') + '</p>'
        + (p.options || []).map(function (o) {
            return '<div class="opt"><b>' + esc(o.name) + '</b><div>' + o.values.map(function (val) {
              return '<button type="button" class="opt-btn' + (String(chosen[o.id]) === String(val.id) ? ' on' : '') + '" data-opt="' + o.id + '" data-val="' + val.id + '">' + esc(val.name) + '</button>';
            }).join('') + '</div></div>';
          }).join('')
        + '<div class="buy"><input id="qty" type="number" min="1" max="999" value="1">'
        + '<button class="btn" id="add" type="button"' + (stock && (!Z.hasVariants(p) || v) ? '' : ' disabled') + '>'
        + (Z.hasVariants(p) && !v ? 'Not available' : stock ? 'Add to cart' : 'Out of stock') + '</button></div>'
        + (p.warranty ? '<p class="muted">Warranty: ' + esc(p.warranty) + '</p>' : '')
        + (p.description ? '<div class="pd-desc">' + esc(p.description).replace(/\n/g, '<br>') + '</div>' : '')
        + '</div></div>';

      view.querySelectorAll('[data-opt]').forEach(function (b) {
        b.addEventListener('click', function () { chosen[b.dataset.opt] = Number(b.dataset.val); draw(); });
      });
      $('#add').addEventListener('click', function () {
        Z.cart.add(p.id, Math.max(1, Number($('#qty').value) || 1), v ? v.id : null);
        toast('Added to cart');
      });
    }
    draw();
  }

  function cartPage() {
    var lines = Z.cart.lines();
    if (!lines.length) {
      view.innerHTML = '<div class="empty"><h1>Your cart is empty</h1><a class="btn" href="#/shop">Start shopping</a></div>';
      return;
    }
    var t = Z.totals();
    view.innerHTML = '<h1>Your cart</h1><div class="lines">' + lines.map(function (l) {
        return '<div class="line"><span class="line-img">' + (l.image_url ? '<img src="' + esc(l.image_url) + '" alt="">' : '') + '</span>'
          + '<span class="line-name"><b>' + esc(l.title) + '</b><small>' + money(l.price) + (l.in_stock ? '' : ' - out of stock') + '</small></span>'
          + '<input type="number" min="0" max="999" value="' + l.quantity + '" data-qty="' + esc(l.key) + '">'
          + '<b class="line-total">' + money(l.total) + '</b>'
          + '<button class="link" type="button" data-rm="' + esc(l.key) + '">Remove</button></div>';
      }).join('') + '</div>'
      + '<div class="sum"><p><span>Subtotal</span><b>' + money(t.subtotal) + '</b></p>'
      + '<p class="muted">Delivery is worked out at checkout.</p>'
      + (t.below_min ? '<p class="warn">The smallest order is ' + money(t.min_order) + '.</p>' : '')
      + '<a class="btn' + (t.below_min ? ' disabled' : '') + '" href="' + (t.below_min ? '#/cart' : '#/checkout') + '">Checkout</a></div>';

    view.querySelectorAll('[data-qty]').forEach(function (i) {
      i.addEventListener('change', function () { Z.cart.set(i.dataset.qty, Number(i.value) || 0); cartPage(); });
    });
    view.querySelectorAll('[data-rm]').forEach(function (b) {
      b.addEventListener('click', function () { Z.cart.remove(b.dataset.rm); cartPage(); });
    });
  }

  // One input for an extra checkout field or contact form field.
  function fieldHtml(f, name) {
    var req = f.required ? ' required' : '', ph = f.placeholder ? ' placeholder="' + esc(f.placeholder) + '"' : '';
    var label = '<span>' + esc(f.label) + (f.required ? ' *' : '') + '</span>';
    if (f.type === 'checkbox') return '<label class="check"><input type="checkbox" name="' + name + '" value="1"' + req + '> ' + esc(f.label) + '</label>';
    if (f.type === 'textarea') return '<label>' + label + '<textarea name="' + name + '" rows="3"' + req + ph + '></textarea></label>';
    if (f.type === 'select') return '<label>' + label + '<select name="' + name + '"' + req + '><option value="">Choose...</option>'
      + f.options.map(function (o) { return '<option>' + esc(o) + '</option>'; }).join('') + '</select></label>';
    var type = { number: 'number', date: 'date', email: 'email', phone: 'tel' }[f.type] || 'text';
    return '<label>' + label + '<input type="' + type + '" name="' + name + '"' + req + ph + '></label>';
  }

  function checkoutPage() {
    if (!Z.cart.lines().length) { location.hash = '#/cart'; return; }
    var pays = S.payment_methods || [];
    view.innerHTML = '<h1>Checkout</h1><form class="co" id="co">'
      + '<div class="co-main">'
      + '<label><span>Full name *</span><input name="name" required maxlength="150"></label>'
      + '<label><span>Phone *</span><input name="phone" type="tel" required maxlength="40"></label>'
      + '<label><span>Email</span><input name="email" type="email" maxlength="150"></label>'
      + '<label><span>Address *</span><textarea name="address" rows="2" required maxlength="500"></textarea></label>'
      + '<label><span>Town *</span><input name="city" id="city" required maxlength="120"></label>'
      + (S.checkout_fields || []).map(function (f) { return fieldHtml(f, 'cf_' + f.key); }).join('')
      + '<label><span>Notes</span><textarea name="notes" rows="2" maxlength="1000"></textarea></label>'
      + '<h3>Payment</h3>' + (pays.length ? pays.map(function (m, i) {
          return '<label class="check"><input type="radio" name="payment_method" value="' + esc(m.key) + '"' + (i === 0 ? ' checked' : '') + '> ' + esc(m.label) + '</label>';
        }).join('') : '<p class="warn">This shop is not taking orders right now.</p>')
      + (S.bank_transfer_details ? '<div class="bank" id="bank" hidden>' + S.bank_transfer_details + '</div>' : '')
      + '</div><aside class="sum" id="co-sum"></aside></form>';

    var form = $('#co');
    function sum() {
      var t = Z.totals($('#city').value);
      $('#co-sum').innerHTML = Z.cart.lines().map(function (l) {
          return '<p><span>' + l.quantity + ' x ' + esc(l.title) + '</span><b>' + money(l.total) + '</b></p>';
        }).join('')
        + '<hr><p><span>Subtotal</span><b>' + money(t.subtotal) + '</b></p>'
        + '<p><span>Delivery</span><b>' + (t.shipping ? money(t.shipping) : 'Free') + '</b></p>'
        + '<p class="grand"><span>Total</span><b>' + money(t.total) + '</b></p>'
        + '<div class="err" id="co-err" hidden></div>'
        + '<button class="btn" type="submit"' + (pays.length ? '' : ' disabled') + '>Place order</button>';
      var bank = $('#bank'), picked = form.querySelector('[name=payment_method]:checked');
      if (bank) bank.hidden = !(picked && picked.value === 'bank_transfer');
    }
    sum();
    $('#city').addEventListener('input', sum);
    form.addEventListener('change', function (e) { if (e.target.name === 'payment_method') sum(); });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(form), details = { custom: {} };
      fd.forEach(function (v, k) {
        if (k.indexOf('cf_') === 0) details.custom[k.slice(3)] = v; else details[k] = v;
      });
      var btn = form.querySelector('button[type=submit]'), err = $('#co-err');
      btn.disabled = true; btn.textContent = 'Placing order...'; err.hidden = true;
      Z.checkout(details).then(function (order) {
        lastOrder = order;
        // Online payment: Zeebroo.checkout has already sent the customer to the payment page.
        if (!(order.payment && (order.payment.redirect_url || order.payment.form))) location.hash = '#/done';
      }).catch(function (ex) {
        err.textContent = ex.message; err.hidden = false;
        btn.disabled = false; btn.textContent = 'Place order';
      });
    });
  }

  function donePage() {
    if (!lastOrder) { location.hash = '#/'; return; }
    var o = lastOrder;
    view.innerHTML = '<div class="empty"><h1>Thank you!</h1>'
      + '<p>Your order <b>' + esc(o.order_no) + '</b> has been received. Total: <b>' + money(o.total) + '</b></p>'
      + (o.payment_method === 'bank_transfer' && S.bank_transfer_details ? '<p>Please transfer the total to:</p><div class="bank">' + S.bank_transfer_details + '</div><p class="muted">Use your order number as the payment reference.</p>' : '<p class="muted">We will contact you to confirm delivery.</p>')
      + '<p><a class="btn" href="' + esc(o.order_url) + '" target="_blank" rel="noopener">View your order</a> <a class="btn btn-line" href="#/track">Track order</a></p></div>';
  }

  function trackPage() {
    view.innerHTML = '<div class="narrow"><h1>Track your order</h1>'
      + '<form id="tr"><label><span>Order number</span><input name="order_no" required placeholder="WEB-0001"></label>'
      + '<label><span>Phone used at checkout</span><input name="phone" type="tel" required></label>'
      + '<button class="btn" type="submit">Track</button></form><div id="tr-out"></div></div>';
    $('#tr').addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(e.target), out = $('#tr-out');
      out.innerHTML = '<p class="muted">Looking for your order...</p>';
      Z.track(fd.get('order_no'), fd.get('phone')).then(function (o) {
        out.innerHTML = '<div class="sum"><p><span>Order</span><b>' + esc(o.order_no) + '</b></p>'
          + '<p><span>Status</span><b class="status">' + esc(o.status) + '</b></p>'
          + '<p><span>Payment</span><b>' + esc(o.payment_method) + ' (' + esc(o.payment_status) + ')</b></p>'
          + (o.tracking_no ? '<p><span>Tracking number</span><b>' + esc(o.tracking_no) + '</b></p>' : '')
          + o.items.map(function (i) { return '<p><span>' + i.quantity + ' x ' + esc(i.name) + '</span><b>' + money(i.line_total) + '</b></p>'; }).join('')
          + '<p class="grand"><span>Total</span><b>' + money(o.total) + '</b></p></div>';
      }).catch(function (ex) { out.innerHTML = '<p class="err">' + esc(ex.message) + '</p>'; });
    });
  }

  function contactPage() {
    var cp = S.contact_page, c = S.contact;
    var details = [
      c.phone ? '<p><b>Phone</b><br><a href="tel:' + esc(c.phone) + '">' + esc(c.phone) + '</a></p>' : '',
      c.whatsapp_link ? '<p><b>WhatsApp</b><br><a href="' + esc(c.whatsapp_link) + '" target="_blank" rel="noopener">' + esc(c.whatsapp) + '</a></p>' : '',
      c.email ? '<p><b>Email</b><br><a href="mailto:' + esc(c.email) + '">' + esc(c.email) + '</a></p>' : '',
      c.address ? '<p><b>Address</b><br>' + esc(c.address) + (c.map_link ? '<br><a href="' + esc(c.map_link) + '" target="_blank" rel="noopener">Open in Maps</a>' : '') + '</p>' : '',
      c.business_hours ? '<p><b>Hours</b><br>' + esc(c.business_hours) + '</p>' : '',
    ].join('');
    var branches = cp.branches || [];
    view.innerHTML = '<h1>' + esc(cp.heading || 'Contact us') + '</h1>' + (cp.intro ? '<p>' + esc(cp.intro) + '</p>' : '')
      + '<div class="contact">' + (cp.show_details ? '<div>' + details + '</div>' : '')
      + (cp.form_on ? '<form id="ct"><h3>' + esc(cp.form_title || 'Send us a message') + '</h3>'
        + (cp.branch_field && branches.length ? '<label><span>Branch</span><select name="__branch"><option value="">Any branch</option>' + branches.map(function (b) { return '<option>' + esc(b.name || b.address) + '</option>'; }).join('') + '</select></label>' : '')
        + cp.fields.map(function (f) { return fieldHtml(f, f.key); }).join('')
        + '<div class="err" id="ct-err" hidden></div><button class="btn" type="submit">' + esc(cp.submit_text) + '</button></form>' : '')
      + '</div>';

    var form = $('#ct');
    if (!form) return;
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(form), fields = {}, branch = null;
      fd.forEach(function (v, k) { if (k === '__branch') branch = v; else fields[k] = v; });
      var btn = form.querySelector('button[type=submit]'), err = $('#ct-err');
      btn.disabled = true; err.hidden = true;
      Z.contact(fields, branch).then(function (r) {
        form.innerHTML = '<p class="ok">' + esc(r.message) + '</p>';
      }).catch(function (ex) { err.textContent = ex.message; err.hidden = false; btn.disabled = false; });
    });
  }

  function infoPage(key) {
    var pg = (S.pages || []).filter(function (p) { return p.key === key; })[0];
    if (!pg) return notFound();
    // body_html is cleaned by the shop, safe to insert.
    view.innerHTML = '<div class="narrow"><h1>' + esc(pg.title) + '</h1><div class="rich">' + pg.body_html + '</div></div>';
  }

  function offline() {
    view.innerHTML = '<div class="empty"><h1>' + esc(S.name) + '</h1><p>We are getting our shop ready. Please check back soon.</p></div>';
  }

  function notFound() {
    view.innerHTML = '<div class="empty"><h1>Page not found</h1><a class="btn" href="#/">Go to the home page</a></div>';
  }

  function renderFooter() {
    var c = S.contact;
    var socials = Object.keys(S.socials || {}).map(function (k) {
      return '<a href="' + esc(S.socials[k]) + '" target="_blank" rel="noopener">' + esc(k === 'x-twitter' ? 'X' : k.charAt(0).toUpperCase() + k.slice(1)) + '</a>';
    }).join(' ');
    $('#foot').innerHTML = '<div><b>' + esc(S.name) + '</b><p class="muted">' + esc(S.tagline || '') + '</p>' + (socials ? '<p class="socials">' + socials + '</p>' : '') + '</div>'
      + '<div><b>Help</b><a href="#/contact">Contact us</a><a href="#/track">Track your order</a>'
      + (S.pages || []).map(function (p) { return '<a href="#/page/' + esc(p.key) + '">' + esc(p.title) + '</a>'; }).join('') + '</div>'
      + '<div><b>Contact</b>' + (c.phone ? '<span>' + esc(c.phone) + '</span>' : '') + (c.email ? '<span>' + esc(c.email) + '</span>' : '') + (c.address ? '<span>' + esc(c.address) + '</span>' : '') + '</div>';
  }
})();
