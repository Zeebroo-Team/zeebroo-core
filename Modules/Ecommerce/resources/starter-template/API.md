# Shop API reference (version 1)

Base address: `{api}/{shop}`, for example `https://example.com/api/v1/shop/abc-solution`
(`api` and `shop` come from `zeebroo.config.js` / `window.ZEEBROO_CONFIG`).

- Public: no login or key. Open to any website (CORS `*`), so it works from another server too.
- JSON in, JSON out. Send `Accept: application/json`.
- Answers are wrapped in `{"data": ...}`.
- Errors: `{"message": "...", "errors": {"field": ["..."]}}` with status `422` (check your input),
  `404` (no such shop / order) or `429` (too many tries, wait a minute).

The easiest way to use it is `zeebroo.js` (second half of this page). It wraps every endpoint.

---

## GET `/` - store details

```json
{
  "data": {
    "api_version": 1,
    "name": "ABC Solution",
    "slug": "abc-solution",
    "url": "https://example.com/shop/abc-solution",
    "is_published": true,
    "tagline": "Everything for your office",
    "about": "Plain text from Store Setup",
    "logo_url": "https://...", "banner_url": "https://...",
    "theme_color": "#2563eb",
    "currency": "LKR",
    "announcement": "Free delivery this weekend!",
    "seo": { "title": "ABC Solution", "description": "..." },
    "contact": {
      "email": "...", "phone": "...", "whatsapp": "+94 77 123 4567",
      "whatsapp_link": "https://wa.me/94771234567",
      "address": "...", "business_hours": "...", "map_link": "https://maps.google.com/..."
    },
    "socials": { "facebook": "https://...", "instagram": "https://..." },
    "shipping": { "flat_rate": 450, "local_rate": 250, "towns": ["Colombo", "Dehiwala"], "free_over": 10000 },
    "min_order_amount": null,
    "payment_methods": [
      { "key": "cod", "label": "Cash on delivery", "online": false },
      { "key": "payhere", "label": "Pay online - PayHere", "online": true }
    ],
    "bank_transfer_details": "<p>Cleaned HTML, safe to insert</p>",
    "checkout_fields": [
      { "key": "gift_note", "label": "Gift note", "type": "textarea", "required": false, "options": [], "placeholder": null }
    ],
    "pages": [ { "key": "shipping", "title": "Shipping policy", "body_html": "<p>Cleaned HTML</p>" } ],
    "sections": [ { "type": "features", "on": true, "title": null, "items": [ { "icon": "fa-truck-fast", "title": "Fast delivery", "text": "..." } ] } ],
    "contact_page": {
      "heading": null, "intro": "...", "show_details": true, "show_map": true, "map": "...",
      "branches": [ { "name": "Kandy", "address": "...", "phone": "...", "email": null, "hours": null, "map": null } ],
      "form_on": true, "form_title": "Send us a message", "form_intro": null, "branch_field": true,
      "submit_text": "Send message", "success": "Thank you! ...",
      "fields": [ { "key": "name", "label": "Your name", "type": "text", "required": true, "options": [], "placeholder": null, "width": "half" } ]
    },
    "slides": [ { "id": 1, "image_url": "https://...", "title": "Summer sale", "subtitle": "...", "button_text": "Shop now", "button_link": "#shop" } ]
  }
}
```

- `is_published: false` means the shop is closed: show a "coming soon" page. The catalog is empty and orders are refused.
- `checkout_fields[].type`: `text`, `textarea`, `number`, `date`, `select` (choose from `options`), `checkbox`.
- `contact_page.fields[].type`: the same plus `email` and `phone`.
- `sections` are the homepage sections the owner set up in the built-in builder (use them or ignore them).

## GET `/catalog` - products, categories, brands

```json
{
  "data": {
    "products": [
      {
        "id": 12,
        "title": "Packing tape 48mm",
        "description": "Plain text",
        "image_url": "https://...", "images": ["https://...", "https://..."],
        "category_ids": [3, 1],
        "brand": { "id": 2, "name": "3M" },
        "sku": "TAPE-48", "warranty": null, "is_featured": true,
        "price": 450, "compare_at_price": 500, "in_stock": true
      },
      {
        "id": 15,
        "title": "T-shirt",
        "price": 1500, "price_max": 1800, "compare_at_price": null, "in_stock": true,
        "options": [
          { "id": 4, "name": "Colour", "values": [ { "id": 10, "name": "Blue", "image": "https://..." } ] },
          { "id": 5, "name": "Size",   "values": [ { "id": 20, "name": "M", "image": null } ] }
        ],
        "variants": [
          { "id": 101, "label": "Blue / M", "values": { "4": 10, "5": 20 }, "price": 1500,
            "compare_at_price": null, "in_stock": true, "sku": "TS-B-M", "image_url": "https://..." }
        ]
      }
    ],
    "categories": [ { "id": 1, "name": "Office", "parent_id": null }, { "id": 3, "name": "Tape", "parent_id": 1 } ],
    "brands": [ { "id": 2, "name": "3M" } ]
  }
}
```

- `id` is what you send as `listing_id` when ordering.
- A product **with** `variants` must be ordered with a `variant_id` (the variant whose `values` match the customer's picks).
  `price` is then the lowest variant price and `price_max` the highest.
- `category_ids` includes parent categories, so filtering by a parent shows its subcategories' products.

## POST `/checkout` - place an order

```json
{
  "name": "Nimal Perera",
  "phone": "0771234567",
  "email": "nimal@example.com",
  "address": "12 Temple Road",
  "city": "Colombo",
  "notes": "Call before delivery",
  "payment_method": "cod",
  "custom": { "gift_note": "Happy birthday!" },
  "items": [
    { "listing_id": 12, "variant_id": null, "quantity": 2 },
    { "listing_id": 15, "variant_id": 101, "quantity": 1 }
  ]
}
```

Required: `name`, `phone`, `address`, `city`, `payment_method` (a `key` from `payment_methods`), `items` (1 to 100).
`custom` holds answers to `checkout_fields`, by `key`. Prices, stock, delivery and totals are worked out by the server.

Answer (`201`):

```json
{
  "data": {
    "order_no": "WEB-0042",
    "total": 1350,
    "payment_method": "cod",
    "order_url": "https://example.com/shop/abc-solution/order/<private token>",
    "payment": null
  }
}
```

For online payment `payment` is one of:
- `{ "redirect_url": "https://..." }`: send the customer there.
- `{ "form": { "action": "https://...", "fields": { ... } } }`: POST these fields to `action` as a normal form.

After paying, the gateway brings the customer back to `order_url` (the order page on the shop's server).
`order_url` is private to the customer: show it to them, do not share it.

## POST `/track` - order status

```json
{ "order_no": "WEB-0042", "phone": "077 123 4567" }
```

Answer: `{ "data": { "order_no", "status", "payment_status", "payment_method", "tracking_no", "placed_at", "total", "items": [ { "name", "quantity", "line_total" } ] } }`

`status`: `pending`, `confirmed`, `processing`, `shipped`, `delivered`, `cancelled`. `404` when the number and phone do not match.

## POST `/contact` - contact form

```json
{ "fields": { "name": "Nimal", "email": "nimal@example.com", "message": "Do you deliver to Kandy?" }, "branch": "Kandy" }
```

`fields` has an answer for each of `contact_page.fields`, by `key`. Answer: `{ "data": { "message": "Thank you! ..." } }`.
Messages appear in the owner's Messages inbox.

## Limits

Per visitor: 120 reads, 10 orders, 10 tracking and 5 contact messages a minute.

---

# zeebroo.js

Load `zeebroo.config.js` then `zeebroo.js`. Everything is on `window.Zeebroo`.
Functions that talk to the server return Promises. Failures reject with a `Zeebroo.Error`
that has `message` (ready to show), `status` and `errors`.

### Data

| Call | Returns |
| --- | --- |
| `Zeebroo.store()` | Store details (`GET /`). Loaded once, then cached. |
| `Zeebroo.catalog()` | `{products, categories, brands}` (`GET /catalog`). Cached. |
| `Zeebroo.load()` | Both: `{store, catalog}`. |
| `Zeebroo.product(id)` | A product from the loaded catalog, or `null`. |
| `Zeebroo.category(id)` | A category, or `null`. |
| `Zeebroo.productsIn(categoryId)` | Products of a category (and its subcategories). |
| `Zeebroo.hasVariants(product)` | `true` when the customer has to pick options. |
| `Zeebroo.variantFor(product, {optionId: valueId})` | The matching variant, or `null`. |
| `Zeebroo.discount(product)` | Percent off (`10` for 10%), or `0`. |
| `Zeebroo.money(n)` | `"LKR 1,250.00"` in the store's currency. |

### Cart (saved per shop)

| Call | What it does |
| --- | --- |
| `Zeebroo.cart.add(productId, qty, variantId)` | Add to the cart. |
| `Zeebroo.cart.set(key, qty)` / `.remove(key)` / `.clear()` | Change a line (`qty` 0 removes it). |
| `Zeebroo.cart.items()` | `[{key, product_id, variant_id, quantity}]` |
| `Zeebroo.cart.lines()` | `[{key, product, variant, title, image_url, price, quantity, total, in_stock}]` (needs the catalog loaded). |
| `Zeebroo.cart.count()` / `.subtotal()` | Number of items / their total. |
| `Zeebroo.cart.onChange(fn)` | Run `fn` after every change (for a cart badge). |
| `Zeebroo.totals(town)` | `{subtotal, shipping, total, min_order, below_min}` (an estimate: the server has the final say). |
| `Zeebroo.shipping(subtotal, town)` | Delivery charge for a town. |

### Orders and forms

| Call | What it does |
| --- | --- |
| `Zeebroo.checkout(details, {redirect})` | Orders the cart (`details` as in POST `/checkout`, without `items`). Empties the cart and sends the customer to online payment when needed (`redirect: false` to do that yourself with `Zeebroo.pay(order)`). |
| `Zeebroo.track(orderNo, phone)` | Order status. |
| `Zeebroo.contact(fields, branch)` | Sends the contact form. |

### Helpers

| Call | What it does |
| --- | --- |
| `Zeebroo.esc(text)` | Escape text before putting it into HTML. **Always escape shop data you insert as HTML.** |
| `Zeebroo.asset(path)` | Address of one of your template files (for images set from JavaScript). |
| `Zeebroo.storage.get(key)` / `.set(key, value)` | Small saved values (works on the live website, where `localStorage` is blocked). |
| `Zeebroo.config()` | `{api, shop, hosted, assets}` |

### Example

```html
<div id="products"></div>
<script src="zeebroo.config.js"></script>
<script src="zeebroo.js"></script>
<script>
  Zeebroo.load().then(function (r) {
    document.getElementById('products').innerHTML = r.catalog.products.map(function (p) {
      return '<div><b>' + Zeebroo.esc(p.title) + '</b> ' + Zeebroo.money(p.price)
        + ' <button onclick="Zeebroo.cart.add(' + p.id + ', 1)">Add</button></div>';
    }).join('');
  });
</script>
```
