# Test results

## Version 1.1.1, 30 December 2026

Nginx 1.24 with PHP-FPM 8.3.6, and Apache 2.4.58, both with MariaDB 10.11.14, in Chromium, on a local machine. **Not run on the live test site.**

| What was run | Result |
|---|---|
| Fresh install on Nginx in the main folder and in a subfolder, with the rules, and on Apache | Pass |
| 26 private, disguised or script addresses closed; real pictures, certificate renewal files, robots and sitemap open | Pass on all three |
| Friendly addresses, unknown addresses (404) and saved redirects | Pass on all three |
| Nginx without the rules: setup refuses an open private folder; Server check reports each open item and the dashboard warns | Pass |
| A 1.1.0 site updated to 1.1.1 with its content kept | Pass |
| Page editing, shop and checkout with practice payments, accounts, and security scripts, on Nginx with the rules | Pass. One script checks a redirect before publishing has finished and sometimes fails; the redirect itself was confirmed by hand |

Provider connections were not run again, because their code did not change.

## Version 1.1.0

Run on 29 December 2026 against fresh installs of version 1.1.0, on PHP 8.3.6, MariaDB 10.11.14 and Apache 2.4.58, in a Chromium browser. Only guides were edited after this run. The scripts are in the source copy, in `tests/`.

One payment gateway run stopped part way because the test server still held an old settings file. It was run again after a short wait and passed. The website itself was not changed.

| Acceptance area | What was run | Result |
|---|---|---|
| 1. Install and restore | Main folder and subfolder; wrong setup code; wrong database password; setup cut off half way and resumed; installer locked afterwards; upgrade with a failing step; a version 1.0.0 site with orders updated to 1.1.0 with nothing lost; friendly addresses off and `.htaccess` missing; backup restored to a separate empty site with matching rows, money, pictures and downloads | Pass |
| 2. Owner edits | Move, hide and edit homepage sections; preview stays private; publish; restore an old version; two editors at once; theme colour; menu; picture upload; roles | Pass |
| 3. Publishing and discovery | New page, changed address redirects, article, video by address, search, sitemap, canonical link, structured data, 404 | Pass |
| 4. Catalogue and cart | Formats, size and colour, coupon, mixed basket, currencies, CSV check and import, 8 buyers racing for the last unit (one wins) | Pass |
| 5. Checkout and payment | Guest and signed-in checkout: paid, declined then retried, abandoned, late, late after expiry, duplicate, forged, wrong amount, bank transfer, digital only, no JavaScript; part, repeated, excessive and full refunds; stock and emails checked each time | Pass with practice payments |
| 6. Integrations | Stripe, PayPal, YouTube, Telr, PayTabs, Checkout.com, Mailchimp, Printful, Printify, Shopify, WooCommerce, Etsy and Amazon against local stand-ins, including forged callbacks, wrong amounts, lost answers, repeats and failures; email over a local SMTP server | Pass locally. **Not run against real accounts** |
| 7. Accessibility, security, speed | axe WCAG 2.2 A and AA rules on 30 templates, on both test sites; no sideways scrolling at 320 and 390 px; private files closed; sign-in limits; forged forms; hostile uploads and text; home page 113 KB on a phone with no outside requests | Pass |
| Loyalty and reminders | Earning, waiting time, spending, limits, refunds; reminders only with consent, stop links, no reminder after buying | Pass |
| 8. Handover | Guides in this folder | Written. Not yet tried by the owner |

## Not tested

- A real cPanel account, LiteSpeed, or MySQL 8. MariaDB was used throughout
- Any real account with any payment, email, print, shop, marketplace or marketing service, and any real money. The stand-ins copy the published documentation, so a real service may still answer differently
- Safari, Firefox and real phones
- Screen readers. Automated checks find only some accessibility problems
- Heavy traffic or a very large catalogue
- Google Analytics after consent
