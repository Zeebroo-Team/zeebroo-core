# Project Rules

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

## No em dashes in user-facing text

Never use the em dash `—` in any text a user can see (Blade views, JS strings, flash/validation messages, emails, placeholders, desktop UI). Use a plain hyphen with spaces ` - ` instead.

- Bad: `Use your public brand name — you can update it any time.`
- Good: `Use your public brand name - you can update it any time.`
- For empty-value placeholders, use `-`, not `—`.
- Code comments are exempt.
