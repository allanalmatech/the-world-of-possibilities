# Architecture

Core PHP 8.3 with PDO. There is no framework, router, controller layer or ORM. Every address is a PHP file you can open and read from top to bottom.

## Where things are

| Path | Holds |
|---|---|
| `*.php`, `account/`, `admin/` | One script per page or action |
| `app/lib/` | Plain functions by subject: `orders.php`, `payments.php`, `documents.php` and so on |
| `app/views/`, `app/blocks/` | Templates. They only print |
| `app/blocks.php`, `app/document_kinds.php`, `app/resources.php`, `app/settings_schema.php` | Field definitions. They draw the admin forms and validate each save |
| `app/migrations/` | Database changes, run once each in name order |
| `app/seeds/` | First content, example products and default wording |
| `install/` | Browser setup. Answers 404 once installed |
| Private folder | `config.php`, download files, backups, logs, sessions |
| `uploads/` | Re-encoded pictures only. Scripts cannot run here |

A request loads `app/bootstrap.php`, which loads the functions and sends the security headers. The script checks input, does its work, then calls a template.

## Content

Pages, articles, menus, shared areas, reusable blocks and the theme are all rows in `documents`. Each has a private `draft` and a pointer to a row in `revisions`. Publishing writes a new revision and moves the pointer in one transaction, so visitors never see half a change. `draft_version` goes up on each save. A save with an old version is refused, so two editors cannot overwrite each other.

**To add a section type,** add an entry in `app/blocks.php` and a template in `app/blocks/`. It then appears in the editor with a working form.

## Money and orders

- Amounts are whole minor units with a currency code. A price is typed for each currency; nothing is converted.
- `price_order()` is the only place totals are worked out. The cart, checkout and order use it.
- `place_order()` locks the versions being bought, checks stock, holds it, and copies titles, options and prices onto the order.
- `start_payment()` gives an order one open payment page at a time.
- `confirm_payment()` is the only way an order becomes paid. It asks the provider, compares amount and currency, and can be called any number of times.
- Money that arrives after an order expired is honoured if stock allows; otherwise staff are alerted.
- Refunds carry a unique key, so pressing twice refunds once.

**To add a payment provider,** write a class with the methods of `Gateway` in `app/lib/payments.php`, then add it to `gateway()`, `CARD_GATEWAYS`, the settings file and the `form-action` list in `app/lib/security.php`. If the provider has no idempotency key, add it to `gateway_repeats_safely()`.

## Loyalty, reminders and connections

- `loyalty_ledger` is only added to. A balance is the sum of its rows, with practice orders kept apart. Points are priced inside `price_order()` and locked per customer in `place_order()`.
- `cart_reminders` holds the consent wording and time. `reminder_optouts` wins over any later guest tick.
- `app/lib/connect.php` has the shared parts; `pod.php` the print services; `channels.php` the shops and marketplaces. Each provider is one class.
- `provider_links` joins one version to one remote item and remembers the last number sent, which is how outside edits are noticed and loops avoided.
- `provider_orders` has one row per provider and order, claimed before sending. `channel_orders` has one row per remote order, so a sale counts once.
- Work runs in small batches with a lock, a time limit and growing waits between retries. Messages lose keys and email addresses before they are stored.
- `MOCK_API` in `app/local.php` sends every call to the stand-ins in `tests/`. Never set it on a real site.

## Security

- Values are always bound. Sort keys and table names come from code.
- Forms carry a token. Sessions are separate for shoppers and staff, and change at sign-in.
- Permissions are checked in every admin script, not only in the menu.
- Rich text is rebuilt from an allowed list of tags.
- Pictures are decoded and saved again. SVG and scripts are refused.
- Payment, email and YouTube keys are encrypted in the database with a key kept in `config.php`.
- Download and order links are signed and expire.

## Web server rules

`.htaccess` (Apache, LiteSpeed) and `docs/nginx-rules.conf` (Nginx) hold the same list. Change both together. `app/lib/server.php` checks the result from the web side, daily and on demand, by asking the site for its own private files. It judges by what comes back, not by the status code. Where Nginx sends unknown addresses to `index.php`, that file hands them to `404.php`.

## Extension points

Audiobooks and teaching packs are digital products today. Series, characters and creators can use collections. Courses, workshops and memberships are not built; they would add their own tables and link to `products`, `customers` and `entitlements`.

## Database

63 tables, all InnoDB with utf8mb4 and UTC dates. Tables without foreign keys: `admins`, `audit_log`, `auth_tokens`, `contact_messages`, `emails`, `email_templates`, `jobs`, `channel_orders`, `marketing_removals`, `provider_events`, `rate_limits`, `redirects`, `schema_migrations`, `secrets`, `settings`, `subscribers`, `tax_rates`, `testimonials`, `ui_strings`.

```mermaid
erDiagram
    customers ||--o{ addresses : "customer_id"
    categories ||--o{ articles : "category_id"
    media ||--o{ articles : "cover_id"
    documents ||--o{ articles : "document_id"
    products ||--o{ book_details : "product_id"
    customers ||--o{ carts : "customer_id"
    carts ||--o{ cart_items : "cart_id"
    variants ||--o{ cart_items : "variant_id"
    media ||--o{ collections : "media_id"
    collections ||--o{ coupons : "collection_id"
    variants ||--o{ digital_files : "variant_id"
    documents ||--o{ documents : "parent_id"
    revisions ||--o{ documents : "published_revision_id"
    customers ||--o{ entitlements : "customer_id"
    orders ||--o{ entitlements : "order_id"
    order_lines ||--o{ entitlements : "order_line_id"
    variants ||--o{ entitlements : "variant_id"
    orders ||--o{ fulfilments : "order_id"
    media ||--o{ media_usage : "media_id"
    coupons ||--o{ orders : "coupon_id"
    customers ||--o{ orders : "customer_id"
    orders ||--o{ order_lines : "order_id"
    products ||--o{ order_lines : "product_id"
    variants ||--o{ order_lines : "variant_id"
    orders ||--o{ payments : "order_id"
    playlists ||--o{ playlist_videos : "playlist_id"
    videos ||--o{ playlist_videos : "video_id"
    categories ||--o{ product_categories : "category_id"
    products ||--o{ product_categories : "product_id"
    collections ||--o{ product_collections : "collection_id"
    products ||--o{ product_collections : "product_id"
    products ||--o{ product_links : "product_id"
    media ||--o{ product_media : "media_id"
    products ||--o{ product_media : "product_id"
    orders ||--o{ refunds : "order_id"
    payments ||--o{ refunds : "payment_id"
    orders ||--o{ reservations : "order_id"
    variants ||--o{ reservations : "variant_id"
    orders ||--o{ returns : "order_id"
    customers ||--o{ reviews : "customer_id"
    products ||--o{ reviews : "product_id"
    documents ||--o{ revisions : "document_id"
    shipping_zones ||--o{ shipping_rates : "zone_id"
    variants ||--o{ stock_moves : "variant_id"
    media ||--o{ variants : "media_id"
    products ||--o{ variants : "product_id"
    variants ||--o{ variant_prices : "variant_id"
    categories ||--o{ videos : "category_id"
    media ||--o{ videos : "cover_id"
    carts ||--o{ cart_reminders : "cart_id"
    channel_orders ||--o{ channel_order_lines : "channel_order_id"
    variants ||--o{ channel_order_lines : "variant_id"
    customers ||--o{ loyalty_ledger : "customer_id"
    orders ||--o{ loyalty_ledger : "order_id"
    variants ||--o{ provider_links : "variant_id"
    orders ||--o{ provider_orders : "order_id"
    customers ||--o{ wishlist : "customer_id"
    products ||--o{ wishlist : "product_id"
```
