# Install and upgrade on cPanel

## What the hosting needs

- PHP 8.3 or newer with pdo_mysql, mbstring, fileinfo, curl, gd (with WebP), dom, sodium, openssl and zip
- MySQL 8.0 or newer, or MariaDB 10.11 or newer
- Apache or LiteSpeed with `.htaccess` allowed
- HTTPS (the free cPanel certificate is fine)
- Upload limit of 32 MB or more if you sell large files

No command line, Composer or Node is needed. Friendly addresses are used when the host allows them; otherwise the site uses plain ones such as `page.php?slug=about`.

## Install

1. In **MySQL Databases**, create a database and a user. Add the user to the database with All Privileges. Do not reuse a database that holds anything else.
2. In **File Manager**, open `public_html` (or a subfolder) and upload the ZIP. Extract it. Turn on **Show Hidden Files** and check that `.htaccess` is there.
3. Visit your address. Setup opens.
4. Setup asks for a code. Open `storage/setup-code.php` in File Manager with **View** and copy it. This proves you own the account.
5. Check the list. It must say **Private folders: blocked from the web**. If not, stop and ask your host to allow `.htaccess`.
6. Fill in the database, address and owner details. Keep the suggested private folder: it sits outside `public_html` when the site is in the main folder.
7. Press **Install**. Setup locks itself for good and the sign-in page opens.
8. In **Integrations**, copy the scheduled task into cPanel **Cron Jobs**, every five minutes.

The site starts in Coming soon mode, hidden from search engines, with practice payments only. The dashboard lists what is left to do.

**If setup stops half way,** open the same address again and fill in the form. It carries on from the step that failed.

**What needs the scheduled task:** sending queued email, freeing stock from unpaid orders, confirming payments whose callback was lost, YouTube updates, cart reminders, Mailchimp, print orders, and stock in other shops. Without it, run these from the dashboard.

## Upgrade

1. Make a backup in the admin and download it.
2. Turn on Coming soon mode. This matters: checkout does not work between steps 3 and 4.
3. Upload the new ZIP and extract it over the old files. Your settings, uploads, private folder and `app/local.php` are not in the ZIP and are not replaced.
4. Open `your-address/admin/update.php` and run the update. If a step fails, fix the cause and run it again; finished steps are not repeated.
5. Check the site and turn Coming soon off.

To go back, restore the backup into a new database with the old files.

## Restore a backup

1. Create a **new, empty** database.
2. Extract the website ZIP into an empty folder.
3. Upload the `backup-….zip` file to its `storage` folder.
4. Open the address, enter the setup code, choose **A backup**, and paste `app_key` from your saved copy of the old `config.php`.
5. Press Install, then sign in with your old details.

Without the old key everything returns except saved payment, email and YouTube keys, which you type in again. Links already emailed to customers will also stop working; they can ask for a new one on Track an order.

## Move to another address

Change `base_url` in `config.php` in the private folder. If you turn on HTTPS after installing, change `http` to `https` there.

## Locked out

Use **Forgot password** if a second owner cannot help you. If email is not working, open phpMyAdmin, table `admins`, and set `password_hash` to a hash made with PHP's `password_hash()`. The installer cannot be reopened while the site is installed.
