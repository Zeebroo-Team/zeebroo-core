# Google Play listing - Zeebroo (com.zeebroo.zeebroo_mobile)

Copy-paste text and form answers for Play Console. Check the Data safety answers against
how you actually run the service before submitting - you are the one attesting to them.

## Status in Play Console (29 Nov 2026, developer account "Xelenic")

Done (saved, not yet sent for review):
- Main store listing: name, short and full description, app icon, feature graphic (saved as draft)
- Store settings: category Business, email support@zeebroo.com, website platform.zeebroo.com
- App content: Privacy policy, Ads (No), Advertising ID (No), Government apps (No),
  Financial features (none), Health (none)

Still to do (needs you):
- Phone screenshots (2-8) on the store listing
- Sign in details: demo login for reviewers (not a free trial - they can't use trials)
- Content rating questionnaire (starting it accepts IARC's terms)
- Target audience (unlocks after Sign in details) - 18 and over
- Data safety (answers below)
- Trader status (EU): whether you act as a trader; a trader's address and phone are shown publicly
- Internal testing release: upload `build/app/outputs/bundle/release/app-release.aab`

## Store listing (Grow > Store presence > Main store listing)

**App name** (max 30): `Zeebroo: POS & Business`

**Short description** (max 80):
`Sell, track stock and manage your shop's money from your phone, even offline.`

**Full description** (max 4000):

```
Zeebroo is the point of sale and business manager for shops, cafes and small businesses. It works with the same Zeebroo account you use on the web and on the Zeebroo POS desktop app, so your products, sales and reports stay in sync everywhere.

SELL FASTER
- Quick checkout with product search, categories and barcode scanning with your camera
- Cash and card payments, discounts and customer details on each sale
- Share or print receipts as PDF
- Offline mode: keep selling without internet, sales upload when you are back online

STOCK AND PRODUCTS
- Add products with photos, prices and barcodes
- Track stock levels and see what is running low
- Manage customers, and fill in their details straight from your phone contacts

MONEY AND REPORTS
- Today's sales, profit and payment summaries on the dashboard
- Record expenses, loans and rentals in one place
- See how your business is doing at a glance, wherever you are

MORE THAN ONE SHOP?
- Switch between your businesses and branches in one account

Zeebroo is made for business owners and their staff. Sign in with your Zeebroo account, or create a new one in the app.
```

**App icon**: `play_store_icon_512.png` (this folder)
**Feature graphic**: `play_feature_graphic_1024x500.png` (this folder)
**Phone screenshots**: at least 2 (16:9 or 9:16, 320-3840 px). Take them on a phone from the
internal-testing install: POS checkout, dashboard, products, expenses.

**Category**: Business  **Tags**: Point of sale, Inventory, Business management
**Contact email**: support@zeebroo.com  **Website**: https://platform.zeebroo.com

## App content (Policy > App content)

| Section | Answer |
|---|---|
| Privacy policy | https://platform.zeebroo.com/privacy-policy |
| Ads | No, the app does not contain ads |
| App access | All or some functionality is restricted - add a demo login (see below) |
| Content rating | Questionnaire category "Utility, Productivity, Communication or Other"; answer No to violence, sexual content, language, controlled substances, gambling; users do not interact or share content publicly. Expected rating: Everyone / PEGI 3 |
| Target audience | 18 and over |
| News app | No |
| Government app | No |
| Financial features | None of the listed (it is a POS/bookkeeping tool, not a loan, banking or crypto app) |
| Health | No |
| Data safety - deletion link | https://platform.zeebroo.com/account-deletion |

**App access - demo account.** Create a dedicated reviewer login on the live site with a
sample business, a few products and sales, then enter in Play Console:
"Sign in with the email and password below. The account has a sample shop with products and
sales so every screen can be reviewed."

## Data safety (draft - verify)

Encrypted in transit: **Yes** (HTTPS only). Users can request deletion: **Yes** (in app:
My Profile > Delete my account, and the web link above). No data is shared with third parties
for advertising; no data is sold.

| Data type | Collected | Shared | Purpose | Optional |
|---|---|---|---|---|
| Name | Yes | No | Account management, App functionality | No |
| Email address | Yes | No | Account management, App functionality | No |
| Phone number | Yes (business and customer phone numbers) | No | App functionality | Yes |
| Address | Yes (business address) | No | App functionality | Yes |
| Purchase history | Yes (sales recorded in the POS) | No | App functionality | No |
| Other financial info | Yes (expenses, loans, payment records) | No | App functionality | No |
| Photos | Yes (product images) | No | App functionality | Yes |
| Contacts | Yes (only the contact picked to fill a customer) | No | App functionality | Yes |

Not collected: location, web browsing, messages, audio, health, device IDs for ads.
Payment cards are not entered in the app (subscriptions are paid on the website through Stripe).

## Releases

1. Testing > Internal testing: upload `build/app/outputs/bundle/release/app-release.aab`,
   add yourself as a tester, install from the opt-in link, take the screenshots.
2. Testing > Closed testing: same bundle, add **12+ testers** (Google accounts or a Google
   Group). They must stay opted in for **14 days in a row** (personal account rule).
3. Dashboard > Apply for production access, then Production > Create release.

Every new upload needs a higher build number: bump `version:` in `pubspec.yaml`
(1.0.0+1 -> 1.0.1+2) and run `flutter build appbundle --release`.
