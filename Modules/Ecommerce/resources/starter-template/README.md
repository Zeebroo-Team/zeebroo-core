# Starter shop template

This folder is a complete, working online shop built with plain HTML, CSS and JavaScript.
It reads the shop's products and settings from the **Shop API** and sends orders back to it,
so every order arrives in the shop owner's app like any other web order.

Change the design as much as you like, then the shop owner uploads it in
**Website Design > Style & colour > Custom template > Upload template**.

## Files

| File | What it is |
| --- | --- |
| `manifest.json` | Name and version of your template. **Required.** |
| `index.html` | Start page. **Required** (or set `"entry"` in the manifest). |
| `zeebroo.js` | Shop API helper (`window.Zeebroo`). **Keep it and load it on every page.** |
| `zeebroo.config.js` | Which shop to load while you work on the template. Filled in on the live website. |
| `assets/app.js` | All pages of the starter shop. Rewrite freely. |
| `assets/style.css` | Styles. Rewrite freely. |
| `API.md` | Shop API and `zeebroo.js` reference. |

## Working on it

1. Unzip, then serve the folder with any local web server, for example:
   - `npx serve .`
   - `python -m http.server 5500`
   - VS Code "Live Server"
2. Open the address it prints. The page loads the real products of the shop named in
   `zeebroo.config.js` (the download from Website Design is already set up for that shop).
3. Edit `assets/app.js`, `assets/style.css` and `index.html`. Add pages, images and fonts as you need.

Opening `index.html` straight from disk (`file://`) also works in most browsers, but a local server is closer to the live website.

> Test orders you place while developing are real orders in the shop. Ask the owner to cancel them, or use a test shop.

## Rules the upload checks

The upload is checked before anything changes on the live website. It must pass all of these:

- A `.zip` up to **20 MB** (60 MB unpacked, 800 files, 15 MB per file). Zipping the folder itself is fine.
- `manifest.json` with a `name` and a `version`.
- The start page (`index.html`) in the top folder.
- **Only website files**: `html css js mjs json map txt md xml webmanifest png jpg jpeg gif webp avif svg ico woff woff2 ttf otf eot mp4 webm mp3`.
  No PHP or other server code: the website runs only in the browser. Hidden files (`.git`, `.env`, `.DS_Store`) are left out.
- **Every HTML page loads `zeebroo.js`**.
- **Relative links** for your own files: `assets/style.css`, not `/assets/style.css`.
  Every file a page or style sheet links to must be in the `.zip`.
- A warning (not an error) if the template never calls `Zeebroo.catalog()` or `Zeebroo.checkout()`.

## How the live website runs your template

- The start page is served at `https://<server>/shop/<shop>`, other files at `https://<server>/shop/<shop>/site/<path>`.
  Relative links in the start page are rewritten to point there, so keep them relative.
- `window.ZEEBROO_CONFIG` is set for you before your scripts run.
- **The page runs sandboxed**: it has no cookies, `localStorage` or `sessionStorage` (they throw errors).
  Use `Zeebroo.storage.get/set` instead. `zeebroo.js` keeps the cart there for you, and the
  server keeps it for the visitor across pages and visits. Do not write to `window.name` yourself.
- Use hash addresses (`#/shop`, `#/p/12`) for pages drawn by JavaScript. Extra `.html` pages are fine too.
- To build a URL for one of your files from JavaScript, use `Zeebroo.asset('img/hero.jpg')`.
- External libraries and fonts from a CDN are allowed (`https://...`).

## Preview

The owner sees your template in the live preview of Website Design (phone and laptop), also before
switching it on. The preview runs at `https://<server>/shop/<shop>/preview/...` with
`ZEEBROO_CONFIG.preview` set to `true`. Orders and contact messages are **not sent** from it:
`Zeebroo.checkout()` and `Zeebroo.contact()` fail with the message "This is a preview - orders and
messages are not sent.", so show errors from them as usual.

## Website extras (chat box, WhatsApp button)

The owner can add parts of the built-in design to your template: the **chat box** (with the answers,
look and colour set up in Website Design) and a round **WhatsApp button**. When one is switched on, the
server adds a `<script>` at the end of every page that draws it in the bottom corner, inside
`<div id="zb-extras">`. You do not need to do anything, but:

- Keep the bottom corners free of your own floating buttons, or leave these extras off.
- Do not use the ids `zb-extras` or `sf-chat*` yourself.
- The chat box links to your pages: the shop, a product, order tracking and policy pages. If your
  addresses differ from this starter's, say where they are in `manifest.json` (`{id}` = product id
  or page key such as `shipping`). Hash addresses, relative pages and `https://` addresses are allowed:

```json
"links": {
  "shop": "#/shop",
  "product": "#/p/{id}",
  "track": "#/track",
  "page": "#/page/{id}",
  "contact": "#/contact"
}
```

## Hosting it somewhere else

The shop owner can also **Export** the website from Website Design and put the files on any web server
or static host. The export sets `zeebroo.config.js` to the right shop, and orders still go to the same shop.

## Updating

Change `version` in `manifest.json` each time you send a new copy, so the owner can see which one is live.
Uploading a new version replaces the old one straight away when the custom template is switched on.
The owner's website extras stay as they were, and the upload report shows which version it replaced.
