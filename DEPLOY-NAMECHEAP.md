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

Go to cPanel → **Cron Jobs** and add **one** job. Namecheap shared hosting says "not more often
than every 5 minutes", so pick **Once Per Five Minutes** (`*/5 * * * *`). If your plan allows
**Once Per Minute** (`* * * * *`), use that instead.

```
cd /home/cpuser/teamitcambodia_marketing && php artisan schedule:run >> /dev/null 2>&1
```

With `MARKETING_QUEUE_VIA_SCHEDULER=true`, each run also starts two workers:
- one for **emails**, on the `mail` queue connection;
- one for **imports** and for building campaign recipient lists.

`MARKETING_SCHEDULER_WORKER_SECONDS` in `.env` sets how long each worker keeps running. Match it
to the cron:

| Cron runs | Set in `.env` | Result |
|---|---|---|
| every 5 minutes | `MARKETING_SCHEDULER_WORKER_SECONDS=270` | the email worker runs 270 s of every 300 s, so sending is almost non-stop |
| every minute | `MARKETING_SCHEDULER_WORKER_SECONDS=50` (the default) | sending is non-stop |

A cron every 5 minutes with the default 50 s is the trap: the worker runs only 50 s of every 300 s
and only about 12 emails/hour go out. Run `php artisan optimize` after changing `.env`.

With a 5-minute cron, scheduled campaigns and automations can start up to 5 minutes late.

`php artisan marketing:check-production` checks this. Wait about 15 minutes after setting up
the cron (it needs 3 runs). It shows:
- **PASS** when the cron runs every minute, or every 5 minutes with the worker set to 270;
- **FAIL** with the value to set when the worker is too short for the cron;
- **FAIL** when the cron has stopped running.

The scheduler also runs `messages:recover-stuck` every 5 minutes. It catches three cases:
- **Stuck in "sending":** an email left in "sending" by a worker that was stopped mid-send is put back in the queue.
- **Queued but no job:** a queued email whose queue job disappeared is queued again.
- **Finished but still "sending":** a campaign with every email done is marked "sent".

Run it by hand with `--dry-run` to see what it would do.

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
  `info@` inbox. Unsubscribe those contacts by hand, or use an email provider (section 9).
- **Sending limit:** Namecheap caps the **whole domain** at 50 emails/hour. That includes mail you send
  from Outlook or webmail. Over the limit, the log shows
  `550 Domain ... has exceeded the max emails per hour (50/50)`.
  - The app then pauses and retries later, so nothing is lost. Keep `MARKETING_SEND_RATE_PER_HOUR` at 40–45.
  - For campaigns, use an email provider (section 9).
- **Failed / unsent emails:** on the campaign's report page, the **Delivery** panel shows queued,
  sending, sent and failed counts, plus the speed limit and any pause. **Retry failed / unsent**
  queues those emails again; unsubscribed contacts are never retried. The same from Terminal:
  `php artisan campaigns:retry <campaign id> --dry-run`.
- **Double opt-in:** turn it on for public signup forms (Audience → settings). This keeps fake and
  mistyped addresses off your list and protects your sending reputation.
- **DMARC:** once SPF and DKIM pass for a few weeks, change the DMARC record from `p=none`
  to `p=quarantine`.
- **Backups:** cPanel → **Backup** → download a database backup every week.
- **Logs:** `storage/logs/laravel-YYYY-MM-DD.log` (kept for 14 days).

## 9. Sending campaigns through an email provider (recommended)

Namecheap shared hosting is fine for a few test emails. For campaigns it has three problems:
- a domain-wide 50/hour cap;
- no bounce reports;
- a shared server reputation.

A dedicated email provider sends much faster and tells the app about bounces and spam
complaints. The app talks to all of these over SMTP, so no code change is needed. Check each
provider's current prices and free-plan limits on its website before you choose.

| Provider | `MAIL_HOST` | Port | `MAIL_USERNAME` / `MAIL_PASSWORD` | Bounce webhook in this app |
|---|---|---|---|---|
| Amazon SES | `email-smtp.ap-southeast-1.amazonaws.com` (your region) | 587 | SES **SMTP credentials** (not your AWS access keys) | `ses` (via an SNS topic) |
| Brevo | `smtp-relay.brevo.com` | 587 | SMTP login and SMTP key (Brevo → SMTP & API) | none: bounces go to the From inbox |
| SendGrid | `smtp.sendgrid.net` | 587 | `apikey` and your API key | `sendgrid` |
| Mailgun | `smtp.mailgun.org` (EU: `smtp.eu.mailgun.org`) | 587 | the domain's SMTP credentials | `mailgun` |
| Postmark | `smtp.postmarkapp.com` | 587 | Server API token (both fields) | `postmark` |

Provider notes:
- **Amazon SES:** new accounts start in a "sandbox" that only sends to verified addresses.
  Request production access first.
- **Postmark:** only send campaigns through its **Broadcast** stream. Its default stream is for
  transactional mail only.

### .env on the server
Keep the password in single quotes if it contains `$` or `#`.

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=your-login
MAIL_PASSWORD='your-smtp-key'
MAIL_FROM_ADDRESS="info@teamitcambodia.com"
MAIL_FROM_NAME="teamitcambodia"
MAIL_TIMEOUT=30

# Providers limit per second/minute rather than per hour:
MARKETING_SEND_RATE_PER_HOUR=0
MARKETING_SEND_RATE_PER_MINUTE=60
```

- `MAIL_SCHEME=smtp` with port 587 upgrades the connection with STARTTLS.
- If your plan has a **daily** cap (for example 300/day), spread it over the day with
  `MARKETING_SEND_RATE_PER_HOUR` = daily cap ÷ 24, rounded down (12 for 300/day).
- Then run `php artisan optimize`, send yourself a test from a campaign, and run `php artisan marketing:check-production`.

### Bounce and complaint webhooks
In the provider's dashboard, add this webhook URL:

```
https://mailmk.teamitcambodia.com/webhooks/<provider>/<MARKETING_WEBHOOK_SECRET>
```

- **`<provider>`** is `ses`, `sendgrid`, `mailgun` or `postmark`.
- **The secret** is the long random value from `.env`. Webhooks are refused while it is empty
  or still the default value.
- **Amazon SES:** create an SNS topic for bounces and complaints and add an HTTPS
  subscription with this URL. The app confirms the subscription by itself.

### DNS records (SPF, DKIM, DMARC)
Add these where the DNS for `teamitcambodia.com` is managed: cPanel → **Zone Editor**, or
Namecheap → Domain List → **Advanced DNS**. Leave the **MX** records alone, so replies keep
arriving in the `info@` mailbox.

1. **Verify the domain at the provider.** It shows you the exact records to add:
   - Amazon SES: 3 CNAMEs `xxxx._domainkey`
   - SendGrid: CNAMEs
   - Mailgun and Brevo: TXT and/or CNAME records

   Add them exactly as shown, then click "Verify" at the provider. DNS can take up to a few hours.
2. **SPF:** keep **only one** TXT record that starts with `v=spf1`. Edit the existing one and add
   the provider's `include:` before `~all`. Keep what is already there, because Namecheap still sends
   your normal mailbox mail. For example:
   ```
   v=spf1 +a +mx include:spf.web-hosting.com include:sendgrid.net ~all
   ```
   The includes are `include:amazonses.com` (SES), `include:sendgrid.net`, `include:mailgun.org`,
   and the value Brevo shows in its dashboard. Postmark needs no SPF include.
3. **DMARC:** a TXT record named `_dmarc`:
   ```
   v=DMARC1; p=none; rua=mailto:info@teamitcambodia.com
   ```
   After 2–4 weeks with SPF/DKIM passing, change `p=none` to `p=quarantine`.
4. **Check:** send a test campaign email to Gmail and open the message → ⋮ → **Show original**.
   SPF, DKIM and DMARC must all say **PASS**.
