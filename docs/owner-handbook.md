# Owner handbook

Sign in at `your-address/admin/`. The menu on the left has four parts: Content, Shop, Site and Setup.

**Draft and publish.** Save draft keeps a change private. Publish shows it to visitors. History, at the top of every page, brings back any earlier version as a new draft.

## Publish a page

1. Open **Pages**, type a title and create the page.
2. Press **Add section** and choose one, such as Picture and text.
3. Fill in the fields. Press **Save draft** to refresh the preview beside the form. Try the Phone and Tablet buttons.
4. Press **Publish**.
5. To put it in the menu, open **Menus and shared areas**, then **Main menu**. Press **Add link**, choose the page, and publish the menu.

If you change a page's address later, the old address sends visitors to the new one.

## Change the homepage

1. Open **Pages**, then **Home**.
2. Drag a section by its dots, or use the arrows, to move it. **Hide** keeps a section but takes it off the page. **Copy** duplicates it.
3. Open a section to change its words, picture, colours or buttons.
4. Save, check the preview, and publish.

A products section can show the newest, best-selling, featured or hand-picked items. Sections with nothing to show stay off the page.

## Change the logo and colours

Open **Brand and appearance**. Everything here has a preview and a history too. Small labels such as "Add to cart" are under **Wording**.

## Add a book in several formats

1. Open **Products**, then **Add product**. Choose Book.
2. In **Options shoppers choose**, type `Format`.
3. Add a version for each format, for example `Paperback`, `Hardcover` and `E-book`. Give each its own SKU, prices and stock.
4. For the e-book, set **Delivered as** to **Download**.
5. Save as a draft. **Download files** appears at the bottom of the page. Upload the PDF or EPUB.
6. Change Status to **On sale** and save.

A price must be typed for each currency you sell in. Leave one empty and the item is not sold in that currency.

## Add merchandise with sizes and colours

As above, but choose Merchandise and type `Size, Colour` as the options. Add one version per combination, with values in the same order, such as `M, Blue`. A version can have its own picture. Many products at once are quicker through **Import CSV**; use **Check the file** first.

## Change an email

Open **Email wording** and edit the message. Keep the words in {braces}. Then open **Integrations**, choose the message beside **Send me a test of**, and press **Send test**.

## Look after orders

Open **Orders**. The dashboard shows how many need action.

- **Send a parcel:** open the order, choose Shipped, add the carrier and tracking number, and save. The customer gets one email.
- **Bank transfer:** press **Mark as paid** only when the money is in your account.
- **A message in red** means something needs a person, such as a payment for the wrong amount. Press **Dealt with** when it is solved.

## Give a refund

1. Open the order, then **Refund**. Only an owner can do this.
2. Choose how many of each item to refund. The amount fills in; you can change it.
3. Tick **restock** only if the item is back and can be sold.
4. Add a reason, press the refund button and confirm.

Card and PayPal refunds go back through the provider. For a bank transfer, send the money yourself. A full refund also ends access to downloads, unless you change that in Settings.

## Feature a video

1. Open **Videos**, then **Add video**. Paste the YouTube address, add a title, set Status to Published and save.
2. To show it on the homepage, tick **Feature this video**. Then edit the homepage, open its Videos section, set **Show** to Featured, and publish. By default that section shows the newest videos.
3. You can link a video to products, and it then appears on those product pages.

With a YouTube key in Settings, new uploads arrive by themselves. Your own titles are kept.

## Sell in other shops too

1. Open **Integrations** and choose the shop, such as Shopify. Press **Settings**, add your details, turn it on and save.
2. Go back and press **Test connection**, then **Match products by SKU**. Products need the same SKU in both places.
3. If the stock numbers differ, choose which is right for each item. Nothing changes until you do.

After that, change stock only on this site. Sales in the other shop lower it by themselves. You still pack those orders from the other shop.

## Print on demand

Set a version's **Delivered as** to print on demand and give it the same SKU as in Printful or Printify. Then connect the service as above. Paid orders appear there as drafts for you to approve. When they ship, the customer is emailed the tracking number. If something needs you, the order shows a red message.

## Loyalty points and cart reminders

Both are in **Settings** and start off. Signed-in customers earn points when they pay and can spend them at checkout. A refund takes the points back. To add or remove points by hand, open the customer.

Cart reminders go only to people who tick the box at checkout, and every one has a stop link. Change the words in **Email wording**.

## Email campaigns

Connect Mailchimp in **Settings, Email marketing**. Confirmed subscribers are copied there. Write and send campaigns in Mailchimp. Never add people there who did not agree.

## Back up

1. Open **Backups**, then **Make a backup now**.
2. **Download** it and keep it somewhere other than your hosting account.
3. Once, copy `config.php` from the private folder named on that page. Keep it apart from the backups. It unlocks saved payment keys.

Back up before every update, and at least once a week when you are selling. Restoring is in the install guide.

## Your team

Open **Team** to add people.

| Role | Can do |
|---|---|
| Owner | Everything, including refunds, settings, team and backups |
| Content Editor | Pages, articles, videos, pictures, wording, messages |
| Store Manager | Products, stock, orders, discount codes, reviews, reports, messages |

Never share a sign-in. **Activity** shows who changed what.

## Reports

**Sales report** covers a date range, one currency at a time. Gross sales is the price of items before discounts. Net sales is what customers paid, less tax and refunds, and it includes delivery. The page explains each figure. Export gives a spreadsheet file.

## If something goes wrong

If the dashboard says your web server needs a change, open **Server check** and send the rules shown there to whoever runs your hosting.

- **A connection shows "to look at":** open it from Integrations. The reason is beside each item, with a button to try again.
- **A refund says to check with the provider:** look for it in their dashboard, then press **It went through** or **It did not**.
- **Emails do not arrive:** open Integrations and look at Recent email. Failed ones can be sent again.
- **An order says unpaid but the customer paid:** open it and press **Check with provider**.
- **Someone else changed the page first:** copy your text, reload, and make your change again. Nothing is overwritten.
