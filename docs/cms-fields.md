# Content fields

Generated from `app/document_kinds.php`, `app/blocks.php` and `app/settings_schema.php`. The same definitions draw the forms and check every save on the server.

## Documents

Each document has a private draft and a published revision.

### Page (`page`)

Holds sections, listed below.

| Field | Key | Type | Notes |
|---|---|---|---|
| Page title | `title` | text | Required. |
| Address | `slug` | slug | The last part of the web address. If you change it later, the old address redirects here. |
| Sits under | `parent` | ref | Adds a breadcrumb above the page. |
| Show the title at the top of the page | `show_title` | bool |  |
| Search title | `seo_title` | text | Shown in search results. Leave empty to use the title. |
| Search description | `seo_description` | textarea |  |
| Sharing image | `share_image` | media |  |
| Hide from search engines | `noindex` | bool |  |

### Article (`article`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Title | `title` | text | Required. |
| Address | `slug` | slug |  |
| Category | `category` | ref |  |
| Short summary | `excerpt` | textarea |  |
| Cover image | `cover` | media |  |
| Article | `body` | rich | Required. |
| Author | `author` | text |  |
| Publish date | `published_on` | datetime | A future date keeps the article hidden until then, once you publish it. |
| Feature this article | `featured` | bool |  |
| Related products | `products` | refs |  |
| Related videos | `videos` | refs |  |
| Search title | `seo_title` | text | Shown in search results. Leave empty to use the title. |
| Search description | `seo_description` | textarea |  |
| Sharing image | `share_image` | media |  |
| Hide from search engines | `noindex` | bool |  |

### Shared area (`region`)

Holds sections, listed below.


### Reusable block (`block`)

Holds sections, listed below.

| Field | Key | Type | Notes |
|---|---|---|---|
| Name (staff only) | `title` | text | Required. |

### Menu (`menu`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Links | `items` | rows |  |
| › Label | `label` | text | Required. |
| › Goes to | `link` | link |  |
| › Open in a new tab | `new_tab` | bool |  |
| › Links underneath | `items` | rows |  |
| › › Label | `label` | text | Required. |
| › › Goes to | `link` | link |  |
| › › Open in a new tab | `new_tab` | bool |  |

### Brand and appearance (`theme`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Site name | `site_name` | text | Required. |
| Tagline | `tagline` | text |  |
| Logo | `logo` | media | Leave empty to use the starter logo. |
| Logo for dark backgrounds | `logo_light` | media |  |
| Browser tab icon | `favicon` | media | A square image works best. |
| Default sharing image | `share_image` | media |  |
| Main colour | `c_primary` | color |  |
| Highlight colour | `c_accent` | color | Main buttons and the sun. Text on it is set to dark or light automatically. |
| Second highlight | `c_warm` | color |  |
| Soft background | `c_tint` | color |  |
| Text colour | `c_ink` | color |  |
| Heading font | `font_head` | choice | Options: Caprasimo (storybook), Young Serif (literary), Bricolage Grotesque (modern), Lora (classic), Figtree (clean). |
| Text font | `font_body` | choice | Options: Figtree, Nunito Sans, Atkinson Hyperlegible, Lora. |
| Space between sections | `space` | choice | Options: Snug, Normal, Roomy. |
| Corners | `corners` | choice | Options: Square, Soft, Round. |
| Page width | `width` | choice | Options: Narrow, Normal, Wide. |

## Sections

### Hero (`hero`)

Large opening section

| Field | Key | Type | Notes |
|---|---|---|---|
| Small line above | `eyebrow` | text |  |
| Heading | `heading` | text | Required. |
| Text | `text` | textarea |  |
| Main button text | `primary_label` | text |  |
| Main button goes to | `primary_link` | link |  |
| Second button text | `second_label` | text |  |
| Second button goes to | `second_link` | link |  |
| Layout | `layout` | choice | Options: Text beside picture, Centred, picture below, Text only. |
| Picture | `image` | media | Leave empty to use the starter illustration. |
| Background | `background` | choice | Options: Main colour, Soft, White. |

### Text (`rich_text`)

Headings, paragraphs, lists

| Field | Key | Type | Notes |
|---|---|---|---|
| Text | `body` | rich | Required. |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |
| Section name for links | `anchor` | text | Optional. Lets a button jump here with #name. |

### Picture and text (`image_text`)

A picture beside words

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Text | `body` | rich |  |
| Picture | `image` | media |  |
| Picture side | `side` | choice | Options: Right, Left. |
| Button text | `button_label` | text |  |
| Button goes to | `button_link` | link |  |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |
| Section name for links | `anchor` | text | Optional. Lets a button jump here with #name. |

### Picture (`image`)

One picture with a caption

| Field | Key | Type | Notes |
|---|---|---|---|
| Picture | `image` | media | Required. |
| Caption | `caption` | text |  |
| Size | `size` | choice | Options: Page width, Full width, Small. |
| Goes to | `link` | link |  |

### Link cards (`link_cards`)

Cards for topics, values or shop areas

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Introduction | `intro` | textarea |  |
| Cards per row | `columns` | choice | Options: Two, Three, Four. |
| Style | `style` | choice | Options: Colour blocks, Plain with icons. |
| Cards | `cards` | rows |  |
| › Title | `title` | text | Required. |
| › Text | `text` | textarea |  |
| › Icon | `icon` | icon |  |
| › Picture | `image` | media |  |
| › Goes to | `link` | link |  |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |
| Section name for links | `anchor` | text | Optional. Lets a button jump here with #name. |

### Products (`catalog_grid`)

Books, merchandise or downloads

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Introduction | `intro` | textarea |  |
| Show | `source` | choice | Options: Featured products, New releases, Bestsellers, A collection, Products I choose. |
| Collection | `collection` | ref |  |
| Products | `products` | refs |  |
| Limit to | `type` | choice | Options: Everything, Books, Merchandise, Digital products. |
| How many | `limit` | int |  |
| Order | `sort` | choice | Options: As chosen above, Title A to Z, Lowest price first, Newest first. |
| Leave out sold-out products | `hide_sold_out` | bool |  |
| Button text | `button_label` | text |  |
| Button goes to | `button_link` | link |  |
| Message when there is nothing to show | `empty_text` | text | Leave empty to hide the whole section instead. |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |
| Section name for links | `anchor` | text | Optional. Lets a button jump here with #name. |

### Collections (`collection_grid`)

Tiles for chosen collections

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Introduction | `intro` | textarea |  |
| Collections | `collections` | refs | Leave empty to show every published collection. |
| How many | `limit` | int |  |
| Message when there is nothing to show | `empty_text` | text | Leave empty to hide the whole section instead. |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |

### Videos (`video_grid`)

Videos from your library

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Introduction | `intro` | textarea |  |
| Show | `source` | choice | Options: Newest, Featured, A playlist, Videos I choose. |
| Playlist | `playlist` | ref |  |
| Videos | `videos` | refs |  |
| How many | `limit` | int |  |
| Show the subscribe link | `subscribe` | bool |  |
| Message when there is nothing to show | `empty_text` | text | Leave empty to hide the whole section instead. |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |

### Articles (`article_list`)

Latest or chosen articles

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Introduction | `intro` | textarea |  |
| Show | `source` | choice | Options: Newest, Featured, A category, Articles I choose. |
| Category | `category` | ref |  |
| Articles | `articles` | refs |  |
| How many | `limit` | int |  |
| Button text | `button_label` | text |  |
| Button goes to | `button_link` | link |  |
| Message when there is nothing to show | `empty_text` | text | Leave empty to hide the whole section instead. |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |

### Testimonials (`testimonials`)

Approved quotes from readers

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Introduction | `intro` | textarea |  |
| How many | `limit` | int |  |
| Message when there is nothing to show | `empty_text` | text | Leave empty to hide the whole section instead. |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |

### Newsletter signup (`newsletter`)

Email form with consent

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text | Required. |
| Text | `text` | textarea |  |
| Button text | `button` | text |  |
| Background | `background` | choice | Options: Highlight, Soft, Main colour, White. |

### Call to action (`cta`)

One message and a button

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text | Required. |
| Text | `text` | textarea |  |
| Button text | `button_label` | text |  |
| Button goes to | `button_link` | link |  |
| Second button text | `second_label` | text |  |
| Second button goes to | `second_link` | link |  |
| Background | `background` | choice | Options: Main colour, Highlight, Soft, White. |

### Questions (`faq`)

Questions that open to show answers

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Introduction | `intro` | textarea |  |
| Questions | `items` | rows |  |
| › Question | `q` | text | Required. |
| › Answer | `a` | rich | Required. |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |

### Contact form (`contact_form`)

Sends to Messages

| Field | Key | Type | Notes |
|---|---|---|---|
| Heading | `heading` | text |  |
| Introduction | `intro` | textarea |  |
| Background | `background` | choice | Options: White, Soft, Main colour, Highlight. |

### Reusable block (`reusable`)

Edit once, shows everywhere

| Field | Key | Type | Notes |
|---|---|---|---|
| Block | `block` | ref | Required. |

### Notice bar (`notice`)

A short line above the header

| Field | Key | Type | Notes |
|---|---|---|---|
| Text | `text` | text | Required. |
| Goes to | `link` | link |  |

## Settings

### Site (`site`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Email address for enquiries and order alerts | `contact_email` | email |  |
| Time zone | `timezone` | choice |  |
| Friendly addresses | `pretty_urls` | bool | Uses /books instead of shop.php?type=book. Turn this off if pages other than the homepage show "not found". |
| Coming soon mode | `coming_soon` | bool | Visitors see a holding page. Signed-in staff see the real site. |
| Social links | `social` | rows |  |
| › Network | `name` | choice | Options: YouTube, Instagram, Facebook, TikTok, Pinterest, X, LinkedIn, WhatsApp. |
| › Address | `url` | url | Required. |

### Store (`store`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Sell in AED | `cur_aed` | bool |  |
| Sell in USD | `cur_usd` | bool |  |
| Sell in GBP | `cur_gbp` | bool |  |
| Currency shown first | `default_currency` | choice | Options: AED, UAE dirham, USD, US dollar, GBP, British pound. Products need their own price in each currency. A product without one cannot be bought in that currency. |
| Product prices | `tax_mode` | choice | Options: Already include tax, Have tax added at checkout. |
| Tax registration number | `tax_number` | text | Printed on order confirmations. |
| Hold stock during payment (minutes) | `reserve_minutes` | int |  |
| Show sold-out products in the shop | `show_sold_out` | bool |  |
| Let people buy without an account | `guest_checkout` | bool |  |
| Days a guest order link works | `guest_link_days` | int |  |
| Downloads allowed per purchase | `max_downloads` | int |  |
| Refunding a download removes access to it | `refund_revokes` | bool |  |
| Bestsellers count sales from the last (days) | `bestseller_days` | int |  |
| Accept reviews | `reviews` | bool |  |
| Countries you do not deliver to | `blocked_countries` | tags | Two-letter codes separated by commas, such as US, GB. |

### Payments (`payments`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Payment mode | `mode` | choice | Options: Test: no real money, Live: real payments. |
| Practice checkout | `test_enabled` | bool | A pretend payment page. It only ever appears in Test mode. |
| Offer Stripe | `stripe_enabled` | bool | Needs an approved Stripe account. Confirm your country and settlement currencies in the Stripe dashboard. |
| Test secret key | `stripe_test_key` | secret |  |
| Test webhook signing secret | `stripe_test_hook` | secret |  |
| Live secret key | `stripe_live_key` | secret |  |
| Live webhook signing secret | `stripe_live_hook` | secret |  |
| Offer PayPal | `paypal_enabled` | bool | PayPal does not accept AED, so it is only offered for USD and GBP orders. |
| Sandbox client ID | `paypal_test_id` | text |  |
| Sandbox secret | `paypal_test_secret` | secret |  |
| Sandbox webhook ID | `paypal_test_hook` | text |  |
| Live client ID | `paypal_live_id` | text |  |
| Live secret | `paypal_live_secret` | secret |  |
| Live webhook ID | `paypal_live_hook` | text |  |
| Offer Telr | `telr_enabled` | bool | Needs an approved Telr merchant account. Test mode uses the same store with Telr's test flag. |
| Currencies Telr has approved for you | `telr_currencies` | tags |  |
| Store ID | `telr_store` | text |  |
| Hosted page authentication key | `telr_key` | secret |  |
| Remote API key | `telr_remote_key` | secret | A separate key that Telr issues on request. Only refunds need it. |
| Webhook secret key | `telr_hook` | secret |  |
| Offer PayTabs | `paytabs_enabled` | bool | Needs an approved PayTabs account. Use a separate test profile for Test mode. |
| Account region | `paytabs_region` | choice | Options: UAE, Saudi Arabia, Egypt, Oman, Jordan, Kuwait, Global. |
| Currencies PayTabs has approved for you | `paytabs_currencies` | tags |  |
| Test profile ID | `paytabs_test_profile` | text |  |
| Test server key | `paytabs_test_key` | secret |  |
| Live profile ID | `paytabs_live_profile` | text |  |
| Live server key | `paytabs_live_key` | secret |  |
| Offer Checkout.com | `checkout_enabled` | bool | Needs an approved Checkout.com account. |
| Currencies Checkout.com has approved for you | `checkout_currencies` | tags |  |
| Sandbox address prefix | `checkout_test_prefix` | text | The first part of the API address shown in your dashboard, before .api. |
| Sandbox secret key | `checkout_test_key` | secret |  |
| Sandbox processing channel ID | `checkout_test_channel` | text |  |
| Sandbox webhook signature key | `checkout_test_hook` | secret |  |
| Live address prefix | `checkout_live_prefix` | text | The first part of the API address shown in your dashboard, before .api. |
| Live secret key | `checkout_live_key` | secret |  |
| Live processing channel ID | `checkout_live_channel` | text |  |
| Live webhook signature key | `checkout_live_hook` | secret |  |
| Offer bank transfer | `manual_enabled` | bool | You mark the order as paid when the money arrives. |
| Payment instructions for the buyer | `manual_text` | textarea |  |
| Hold stock for (days) | `manual_days` | int |  |

### Email (`email`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Send email with | `transport` | choice | Options: Do not send; write to a private log, This hosting account (PHP mail), An SMTP service. |
| From name | `from_name` | text |  |
| From address | `from_email` | email |  |
| SMTP server | `smtp_host` | text |  |
| Port | `smtp_port` | int |  |
| Security | `smtp_security` | choice | Options: STARTTLS (587), SSL (465). |
| User name | `smtp_user` | text |  |
| Password | `smtp_pass` | secret |  |
| Ask newsletter subscribers to confirm by email | `double_optin` | bool |  |

### Cart reminders (`reminders`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Send cart reminders | `enabled` | bool | Adds a box at checkout that shoppers can tick. Only people who tick it are emailed, and every email has a stop link. Check the rules on marketing email where you sell first. |
| Send the first reminder after (hours) | `first_hours` | int |  |
| Send a second one after (hours) | `second_hours` | int | Use 0 to send only one. |

### Loyalty points (`loyalty`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Give points to signed-in customers | `enabled` | bool | Agree the rates with your accountant before you turn this on. Points already given are money you may owe. |
| Points for each AED 1 spent | `earn_aed` | int |  |
| Points for each $1 spent | `earn_usd` | int |  |
| Points for each £1 spent | `earn_gbp` | int |  |
| Days before new points can be spent | `wait_days` | int | Match this to your returns period. |
| What 100 points are worth in AED | `worth_aed` | money |  |
| What 100 points are worth in USD | `worth_usd` | money |  |
| What 100 points are worth in GBP | `worth_gbp` | money |  |
| Fewest points that can be spent | `min_points` | int |  |
| Most of an order that points can pay for (%) | `max_percent` | int | Delivery is never paid with points. |
| Points lapse after this many months without an order | `expire_months` | int | Use 0 so they never lapse. |

### Email marketing (`marketing`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Connect Mailchimp | `enabled` | bool | People agree on this site. Confirmed subscribers are copied to Mailchimp, and leaving on either side is copied to the other. |
| Mailchimp API key | `key` | secret |  |
| Audience ID | `list` | text |  |
| Tag for new people | `tag` | text |  |

### Print on demand (`pod`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Send orders to Printful | `printful_enabled` | bool | Test the connection and match your products first. |
| Printful access token | `printful_token` | secret |  |
| Store ID | `printful_store` | text | Only needed when your token covers more than one store. |
| When an order is paid | `printful_confirm` | choice | Options: Create a draft. I approve each one in Printful, Send it to be made straight away. Printful charges me. Practice orders are only ever drafts. |
| Send orders to Printify | `printify_enabled` | bool | Test the connection and match your products first. |
| Printify access token | `printify_token` | secret |  |
| Shop ID | `printify_shop` | text |  |
| When an order is paid | `printify_confirm` | choice | Options: Create a draft. I approve each one in Printify, Send it to be made straight away. Printify charges me. Practice orders are only ever drafts. |

### Stores and marketplaces (`channels`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Check every (minutes) | `every` | int |  |
| Keep stock in step with Shopify | `shopify_enabled` | bool | Needs an app from the Shopify Dev Dashboard, installed on your store, with access to products, inventory, locations and orders. |
| Store name | `shopify_shop` | text | The part before .myshopify.com. |
| Client ID | `shopify_client_id` | text |  |
| Client secret | `shopify_secret` | secret |  |
| Location ID | `shopify_location` | text | Only needed when the store has more than one location. |
| Keep back from Shopify (items) | `shopify_buffer` | int | Holding one or two back makes it less likely that you sell the same item twice. |
| Also send prices to Shopify | `shopify_push_prices` | bool | Replaces the prices in Shopify with the ones here. |
| Currency of that shop | `shopify_currency` | choice | Options: AED, UAE dirham, USD, US dollar, GBP, British pound. |
| Keep stock in step with WooCommerce | `woo_enabled` | bool | Needs a REST API key with read and write access. |
| Shop address | `woo_url` | url | It must start with https://. |
| Consumer key | `woo_key` | secret |  |
| Consumer secret | `woo_secret` | secret |  |
| Keep back from WooCommerce (items) | `woo_buffer` | int | Holding one or two back makes it less likely that you sell the same item twice. |
| Also send prices to WooCommerce | `woo_push_prices` | bool | Replaces the prices in WooCommerce with the ones here. |
| Currency of that shop | `woo_currency` | choice | Options: AED, UAE dirham, USD, US dollar, GBP, British pound. |
| Keep stock in step with Etsy | `etsy_enabled` | bool | Needs an app that Etsy has approved. Save the key and secret, then sign in from the Etsy screen. Add this as the callback address in your Etsy app: |
| App key (keystring) | `etsy_key` | text |  |
| Shared secret | `etsy_secret` | secret |  |
| Show an "Also sold on Etsy" link on linked products | `etsy_show_links` | bool |  |
| Keep back from Etsy (items) | `etsy_buffer` | int | Holding one or two back makes it less likely that you sell the same item twice. |
| Also send prices to Etsy | `etsy_push_prices` | bool | Replaces the prices in Etsy with the ones here. |
| Currency of that shop | `etsy_currency` | choice | Options: AED, UAE dirham, USD, US dollar, GBP, British pound. |
| Keep stock in step with Amazon | `amazon_enabled` | bool | Needs a professional selling account and an approved Selling Partner API app. Prices stay in Seller Central. |
| Marketplace | `amazon_place` | choice | Options: United Arab Emirates, Saudi Arabia, Egypt, United Kingdom, United States. |
| Seller ID (merchant token) | `amazon_seller` | text |  |
| App client ID | `amazon_client_id` | text |  |
| App client secret | `amazon_secret` | secret |  |
| Refresh token | `amazon_refresh` | secret |  |
| Show an "Also sold on Amazon" link on linked products | `amazon_show_links` | bool |  |
| Keep back from Amazon (items) | `amazon_buffer` | int | Holding one or two back makes it less likely that you sell the same item twice. |
| Currency of that shop | `amazon_currency` | choice | Options: AED, UAE dirham, USD, US dollar, GBP, British pound. |

### YouTube (`youtube`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Channel address | `channel_url` | url | Used for the subscribe link. |
| Channel ID | `channel_id` | text |  |
| YouTube Data API key | `api_key` | secret | Without a key you can still add videos one at a time by address. |
| Playlist IDs to bring in | `playlists` | tags |  |
| Publish new videos straight away | `auto_publish` | bool | Otherwise they arrive as drafts. |
| Category for new videos | `default_category` | ref |  |
| Check for new videos every (hours) | `sync_hours` | int |  |

### Search and tracking (`discovery`)

| Field | Key | Type | Notes |
|---|---|---|---|
| Added to every page title | `title_suffix` | text |  |
| Default search description | `description` | textarea |  |
| Hide the whole site from search engines | `noindex_all` | bool | On by default. Turn it off when you launch. |
| Google Analytics ID | `ga_id` | text | Loads only after a visitor agrees. |
| Search Console code | `google_verify` | text |  |

