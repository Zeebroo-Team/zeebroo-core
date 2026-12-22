# Project Rules

## Web platform is paused (for now)

We have stopped building the separate web platform for the time being. The web version is the main Electron app (`electron_app/`) loaded in a browser.

- Build new features in `electron_app/` (and the Laravel API it calls), not in separate web platform pages.
- Before doing any work on the web platform, ask the user first and wait for their OK. This includes web-only features, pages and fixes.
- Code in `electron_app/` must also work when it runs in a normal browser, not only inside Electron.

## pos-desktop ↔ Laravel API parity

When implementing any feature in `pos-desktop/` that needs data from the server (products, sales, customers, reports, settings, etc.) **always create the corresponding Laravel API endpoint at the same time**.

- Add the route in `Modules/Pos/routes/api.php` (or the relevant module's `api.php`)
- Add the controller method (thin — logic in a service)
- Return JSON via a consistent response shape the desktop client expects
- Do not leave the desktop side calling a URL that does not yet exist on the Laravel side

Both sides ship together in the same task.

## No native alert / confirm / prompt boxes

In the desktop app (`electron_app/`), never use the browser's native `alert()`, `confirm()` or `prompt()`. They show an unstyled OS box titled with the app name. Use the in-app dialogs from `electron_app/renderer/js/app.js` instead:

- Confirm: `await appConfirm({ minimal: true, danger, title, message, confirmText, cancelText: 'Cancel' })` - resolves `true`/`false`. Prefer the `minimal` variant.
- Message with one OK button: `await appAlert({ title, message })`.
- Short, non-blocking feedback (saved, failed): use `toast(msg, type)` or the window's inline alert, not a dialog.

Both helpers return a Promise, so the calling function must be `async`. If the caller can fire again while the dialog is open (Esc, backdrop click), add a guard so a second dialog is not stacked.

## macOS-style windows in the desktop app

Popups and multi-step flows in `electron_app/` use the macOS window shell (`.mac-overlay > .mac-window` with `.mac-titlebar`, `.mac-scroll`, `.mac-footer`). Reference: the plan picker in `electron_app/renderer/js/trial-plan.js`.

- Set the window size with a class in CSS (e.g. `.x-window { width: 1000px }`, `.x-window.is-narrow { width: 520px }`), not an inline `style="width:..."`.
- Steps of one flow stay in the same window. Do not swap to a different-looking box. The window glides to the new size and the content slides in (forward from the right, Back from the left). Respect `prefers-reduced-motion`.
- `.mac-window` already has a CSS `transition` on `width`/`height`. Before measuring the new size for a JS animation, set `style.transition = 'none'`, measure, then clear it, or the two animations fight and the window gets stuck at the old size.
- Buttons go in the footer, on the right, primary last (`Back` / `Cancel` / `Sign out`, then the blue action). Not inside the scrolling body.
- To pick one of several options (plans, templates), make the cards selectable (accent ring + check circle) with one `Continue` button in the footer, not a big button on every card. Double-click a card to continue.
- Narrow confirm sheets: a centred summary (small tinted icon, name, price), then a grouped list of label/value rows like macOS Settings. Hide long subtitles and footer notes that would wrap.
- While the next step loads, put a spinner in the button that was clicked. Do not blank the window.

## No em dashes in user-facing text

Never use the em dash `—` in any text a user can see (Blade views, JS strings, flash/validation messages, emails, placeholders, desktop UI). Use a plain hyphen with spaces ` - ` instead.

- Bad: `Use your public brand name — you can update it any time.`
- Good: `Use your public brand name - you can update it any time.`
- For empty-value placeholders, use `-`, not `—`.
- Code comments are exempt.
