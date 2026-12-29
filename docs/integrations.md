# Integrations

Checked against provider documentation in December 2026. "Tested locally" means against a stand-in server that copies the documented replies. **No real provider account has been used yet.** Everything except practice payments starts switched off.

| Service | In this version | State | What it needs from you |
|---|---|---|---|
| Practice payments | Pay, decline, late confirmation, refund | Tested | Nothing. Cannot run in live mode |
| Bank transfer | Order, instructions, mark as paid, refund record | Tested | Your bank details |
| Stripe | Hosted checkout, signed callbacks, refunds, session expiry | Tested locally | Approved account for your country; confirm AED, USD and GBP on it |
| PayPal | Hosted checkout, capture, verified callbacks, refunds | Tested locally | Business account. USD and GBP only: AED is not on PayPal's currency list |
| Telr | Hosted page, signed callbacks, refunds | Tested locally. **Pending merchant approval** | Store ID, hosted page key, webhook secret, and the separate Remote API key for refunds |
| PayTabs | Hosted page, signed callbacks, refunds | Tested locally. **Pending merchant approval** | Profile ID and server key, for test and live; your region |
| Checkout.com | Hosted page, signed callbacks, refunds | Tested locally. **Pending merchant approval** | API address prefix, secret key and webhook signature key, for sandbox and live |
| YouTube | Add by address, playlists, categories, click-to-play | Adding by address tested. Automatic sync tested locally | Channel ID and a Data API key for sync |
| Email | SMTP or hosting mail, templates, test sends, retry | SMTP tested with a local server | SMTP details; SPF and DKIM records on your domain |
| Google Analytics | Loads only after consent | Written, not run | Measurement ID |
| Mailchimp | Copies confirmed subscribers; leaving on either side is copied to the other; deletes erased people | Tested locally | API key and audience ID |
| Printful, Printify | Sends paid print orders once, follows delivery, shows failures | Tested locally | Store, access token, products made there with the same SKUs |
| Shopify, WooCommerce | Stock and optional prices out, sales and cancellations in | Tested locally | API details, matching SKUs |
| Etsy, Amazon | Stock out (prices too for Etsy), sales and cancellations in, links on product pages, product list to download | Tested locally. **Pending seller and app approval** | Approved seller account and API app for your region |

Please confirm fees, plan limits and regional rules with each provider. They were not checked.

## Payment gateways

- An order is marked as paid only after this site has asked the provider and the amount, currency and reference all match. A callback alone is never enough.
- **Telr's own guides disagree on the code that means "Paid" (3 or 4).** The site accepts either, but only when the wording also says Paid and the transaction is authorised. Check this first in a Telr test payment.
- Telr payments held for review stay unpaid here until Telr releases them.
- Telr and PayTabs have no way to recognise a repeated refund. If one does not answer, the site stops and asks you to look in its dashboard. It never sends the refund twice.
- Card details never touch this site.

## Stores and marketplaces: who owns what

| | This site | The other shop |
|---|---|---|
| Stock number | Owns it | Receives it |
| Price | Owns it if you turn on "Also send prices" | Otherwise keeps its own |
| Titles, pictures, listing details | Not sent | Owns them |
| Its own orders, payments, delivery, refunds | Sees the order number and items only | Owns them |

- Products are matched by SKU, or by an ID you type. New listings are not created for you.
- **The first time, a different stock number is never overwritten.** You choose which is right.
- A sale there lowers stock here once, and a cancellation puts it back once. A partial refund there does not change stock here.
- All shops' sales are counted before any stock number goes out. If a shop's orders cannot be read, it is sent nothing.
- Updates run every 15 minutes by default, so two shops can still sell the last item in between. "Keep back" holds some stock in reserve, one item by default.
- Only orders placed after the first run are counted. Shopify, WooCommerce and Amazon prices and currencies are never converted.
- Etsy: when nothing is left the listing is hidden, because Etsy does not accept a live listing with no stock. Turn it on again there after restocking.
- Amazon: only items you ship yourself. Prices stay in Seller Central. Amazon's older Orders API closes on 27 March 2027; this uses the new one.

## Print on demand

- An order is queued at the moment it is paid. Orders paid before you turn the service on are not sent; use **Send to print** on the order.
- By default the order is a draft that you approve in Printful or Printify, because they charge you. You can switch to automatic. Practice orders are only ever drafts.
- If Printful does not answer, the site looks for the order there before trying again. Printify has no such lookup, so an unclear answer waits for you.
- Delivery is the price you set on this site. Compare it with what the print service charges.

## Callback addresses

Settings, Payments shows the exact addresses and events. Etsy needs the callback address shown in Settings, Stores and marketplaces.

## Sources

- Stripe: https://docs.stripe.com/api/checkout/sessions/create and https://docs.stripe.com/webhooks
- PayPal: https://developer.paypal.com/api/rest/reference/currency-codes/ , https://developer.paypal.com/api/rest/integration/orders-api/api-use-cases/standard , https://developer.paypal.com/api/webhooks/v1/verify-webhook-signature-post
- Telr: https://telr-api.readme.io/reference/payment-page , https://telr-api.readme.io/reference/check-status-1 , https://telr-api.readme.io/reference/webhook , https://docs.telr.com/reference/request-methods
- PayTabs: https://docs.paytabs.com/manuals/PT-API-Endpoints/Integration-Types-Manuals/Hosted-Payment-Page/HPP-Step-7-Manage-Transactions/HPP-Step-7-Query-Transaction (refund page beside it), regions https://support.paytabs.com/en/support/solutions/articles/60000718070 . Callback signature from a third-party guide, so check it first in a test payment: https://hookdeck.com/webhooks/platforms/guide-to-paytabs-webhooks-features-and-best-practices
- Checkout.com: https://www.checkout.com/docs/payments/accept-payments/accept-a-payment-on-a-hosted-page/manage-your-hosted-payments-page , https://api-reference.checkout.com/ . Callback details partly from https://hookdeck.com/webhooks/platforms/guide-to-checkout-com-webhooks-features-and-best-practices
- Mailchimp: https://mailchimp.com/developer/marketing/api/lists/members/upsert-member
- Printful: https://developers.printful.com/docs/ . Printify: https://developers.printify.com/
- Shopify: https://shopify.dev/docs/api/admin-graphql/2026-10/mutations/inventorySetQuantities , https://shopify.dev/docs/apps/build/authentication-authorization/client-credentials-grant
- WooCommerce: https://developer.woocommerce.com/docs/apis/rest-api/v3/products/
- Etsy: https://developer.etsy.com/documentation/essentials/authentication , https://developer.etsy.com/documentation/tutorials/listings
- Amazon: https://github.com/amzn/selling-partner-api-models , https://developer-docs.amazon/sp-api/v2.0/changelog/new-introducing-the-orders-api-v2026-01-01
