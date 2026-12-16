# Deploying to Namecheap shared hosting (cPanel)

This guide is for Stellar, Stellar Plus or Stellar Business hosting. The example address is
`https://marketing.teamitcambodia.com`, and `cpuser` stands for your cPanel username.

> **Golden rules**
> - The app folder must be **outside** `public_html`. Only its `public/` folder is served.
> - `.env` lives **only on the server**. Never commit it, email it or paste it into chat.
> - Keep the GitHub repository **private**.

---

## 1. Prepare on your PC

1. Run the tests: `php artisan test`. Every test must pass.
2. Build the production dependencies in a copy of the project, so that dev tools are not uploaded:
   ```
   composer install --no-dev --optimize-autoloader
   ```
   You can skip this if you run Composer on the server (step 3).
3. Export the database: phpMyAdmin → `teamitcambodia_marketing` → **Export** → Quick → SQL.
   This file contains your contacts. Keep it private and delete it after you import it.
4. Zip the project **without** these items:
   - `.env`
   - `.git`
   - `.vscode`
   - `node_modules`
   - `tests`
   - `start.bat`
   - `public/storage` (a Windows link: it breaks on Linux. Recreate it on the server with `storage:link`)
   - `public/uploads` (your uploaded images live there on the server; never overwrite or delete it)
   - `storage/logs/*`
   - `storage/framework/sessions/*`

## 2. cPanel setup

| Where in cPanel | What to do |
|---|---|
| **Select PHP Version** | Choose **PHP 8.2 or 8.3**. Turn on these extensions: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `dom`, `xml`, `tokenizer`, `ctype`, `zip`, `intl`, `bcmath` (and `ftp` if you use `email_ftp`). |
| **MySQL Databases** | Create a database (for example `cpuser_marketing`) and a user with a strong password. Add the user to the database with **ALL PRIVILEGES**. |
| **Domains / Subdomains** | Create `marketing.teamitcambodia.com` with document root **`/home/cpuser/teamitcambodia_marketing/public`**. |
| **SSL/TLS Status** | Run **AutoSSL** for the subdomain and wait until it shows a valid certificate. |
| **Email Deliverability** | For `teamitcambodia.com`, check that SPF and DKIM are **Valid**. Click "Repair" if they are not. |

## 3. Upload and configure

1. **File Manager:** upload the zip to `/home/cpuser/` and extract it, so you get
   `/home/cpuser/teamitcambodia_marketing/`.
2. **phpMyAdmin:** select the new database → **Import** → your SQL file.
3. **File Manager:** copy `.env.production.example` to `.env`, edit it and fill the blanks:
   - `APP_URL`
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - `MAIL_PASSWORD` in **single quotes**, because it contains `$` and `#`
   - `MARKETING_WEBHOOK_SECRET` (a long random value; leave it empty if you don't use webhooks)

   Then set the permissions of `.env` to **600**.
4. **Terminal** (cPanel → Terminal, or SSH on port 21098):
   ```bash
   cd ~/teamitcambodia_marketing
   php -v                              # must say 8.2 or 8.3
   # Only if you did not upload vendor/:
   # composer install --no-dev --optimize-autoloader
   php artisan key:generate --force
   php artisan migrate --force         # adds any tables missing from the import
   php artisan storage:link
   chmod -R 775 storage bootstrap/cache
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   php artisan marketing:check-production
   ```
   - If `storage:link` fails ("symlink() has been disabled"), run
     `ln -s ~/teamitcambodia_marketing/storage/app/public ~/teamitcambodia_marketing/public/storage`.
   - If you did **not** import a database, create the first admin. The password prompt is hidden:
     `php artisan marketing:create-admin you@teamitcambodia.com`
   - `marketing:check-production` must end with **"All required checks passed."** It never prints
     passwords.

## 4. Cron job (sending, scheduled campaigns, automations)

Go to cPanel → **Cron Jobs** and add one job that runs **Once Per Minute** (`* * * * *`):

```
cd /home/cpuser/teamitcambodia_marketing && php artisan schedule:run >> /dev/null 2>&1
```

With `MARKETING_QUEUE_VIA_SCHEDULER=true`, this one cron job also processes the email queue,
for up to 50 seconds each minute.

- If Terminal said `php -v` was not 8.2+, use the full path instead. It is usually
  `/usr/local/bin/php` or `/opt/alt/php82/usr/bin/php`.

## 5. After every change to `.env` or the code

```bash
php artisan down
# upload the changed files
php artisan migrate --force
php artisan optimize          # re-caches config, routes and views
php artisan up
```

If the site still uses old settings, run `php artisan optimize:clear` and then `php artisan optimize`.

## 6. Test the live site

1. Open `https://marketing.teamitcambodia.com`. Logging in must work, and `http://` must redirect to `https://`.
2. These URLs must **not** show a file (403 or 404 is correct):
   - `/.env`
   - `/storage/logs/laravel.log`
   - `/composer.json`
3. In the builder, **upload an image again**. Do this in every draft that still uses an image from
   `localhost`. The image URL must start with `https://<your-domain>/uploads/`.
4. Campaign → **Send a test** to your own Gmail and Outlook. Check the images, fonts and buttons.
   Then click **Unsubscribe** in the test email (it unsubscribes only you).
5. Open a signup form, subscribe a test address and confirm it. With double opt-in, the email
   link opens a page with a **"Yes, subscribe me"** button.
6. Only after all of this, **Send now** to your list.

## 7. Images (stored on this server in public/uploads)

Builder images are saved to `public/uploads/YYYY/MM/<random>.<ext>` and served as
`https://<your-domain>/uploads/...`, with no symlink needed. `public/uploads/.htaccess` blocks scripts there.
The server `.env` needs `MARKETING_IMAGE_DISK=uploads`.

Images uploaded before this change (in `storage/app/public/uploads`) are moved once with:
```bash
php artisan marketing:move-uploads --dry-run   # shows what would change, changes nothing
php artisan marketing:move-uploads             # moves files + updates saved emails
```
Old `/storage/uploads/...` links in emails already sent redirect to `/uploads/...`.

Permissions: `find public/uploads -type d -exec chmod 755 {} \;` and `find public/uploads -type f -exec chmod 644 {} \;`

## 8. Good to know

- **Bounces:** Namecheap has no bounce webhooks. Undeliverable emails come back to the
  `info@` inbox. Unsubscribe those contacts by hand, or move to Amazon SES or Brevo when the list grows.
- **Sending limit:** Stellar allows 50 emails/hour and Stellar Plus 200/hour. Set
  `MARKETING_SEND_RATE_PER_HOUR` a little below your plan's limit.
- **Double opt-in:** turn it on for public signup forms (Audience → settings). This keeps fake and
  mistyped addresses off your list and protects your sending reputation.
- **DMARC:** once SPF and DKIM pass for a few weeks, change the DMARC record from `p=none`
  to `p=quarantine`.
- **Backups:** cPanel → **Backup** → download a database backup every week.
- **Logs:** `storage/logs/laravel-YYYY-MM-DD.log` (kept for 14 days).
