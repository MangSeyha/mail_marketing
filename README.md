# teamitcambodia_Marketing

A self-hosted email marketing platform built with **Laravel 12 + MySQL**. It covers the core workflow of tools like Mailchimp, under its own name and design:

| Area | What you get |
|---|---|
| **Audiences & contacts** | Multiple audiences, contact profiles with activity timeline, custom fields, tags, rule-based **segments** (live count), CSV **import** with column mapping, CSV export, bulk actions, hosted + embeddable **signup forms**, optional **double opt-in** |
| **Campaigns & builder** | **Drag-and-drop email builder** (headings, text with formatting, images with upload, buttons, 2 columns, dividers, spacers, social links, custom HTML), global styles, desktop/mobile view, undo, autosave, preview, test sends, saved **templates** + starter layouts, merge tags (`{{first_name}}`, `{{field:company}}`…), target by audience / segment / tag, send now or **schedule** |
| **Automations** | Customer journeys triggered by *subscribe*, *tag added* or manual enrolment. Steps: send email, wait (minutes→weeks), add/remove tag, “continue only if” conditions (opened / clicked previous email, has tag). Recipes: welcome series, tag follow-up, re-engagement |
| **Reports** | Dashboard, per-campaign report (opens, clicks, CTOR, bounces, unsubscribes, spam complaints, opens/clicks over time, top links, inbox-provider breakdown, recipient activity with filters, CSV export), automation step performance |
| **Deliverability & compliance** | Open pixel + signed click tracking, RFC 8058 **one-click unsubscribe** headers (Gmail/Yahoo bulk-sender rules), unsubscribe page, “view in browser”, mandatory footer with address, bounce/complaint **webhooks** (SES, SendGrid, Mailgun, Postmark), global send-rate limiting, retry/backoff |
| **Team** | Login, first-user admin setup, add/remove team members, account & password settings |

---

## 1. Requirements

- PHP **8.2+** with extensions: `pdo_mysql`, `mbstring`, `openssl`, `dom`, `fileinfo`, `intl` (recommended)
- Composer 2
- MySQL **8.0+** (or MariaDB 10.6+)
- A transactional email provider for real sending: Amazon SES, SendGrid, Mailgun, Postmark or any SMTP server

No Node/npm build step is needed — CSS and JS are plain files in `public/`.

## 2. Install (local)

```bash
cd teamitcambodia_marketing
composer install
cp .env.example .env
php artisan key:generate

# create the database first, e.g.:
# mysql -u root -p -e "CREATE DATABASE teamitcambodia_marketing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
# then set DB_* values in .env

php artisan migrate --seed          # tables + starter email templates
php artisan storage:link            # needed for builder image uploads
php artisan serve                   # http://localhost:8000
```

In two more terminals, run the queue workers: one sends emails (its own `mail` connection, so a
dead send is retried after 2 minutes), the other imports CSVs and builds campaign recipient lists:

```bash
php artisan queue:work mail --queue=mail --timeout=90
php artisan queue:work database --queue=default
```

And the scheduler (scheduled campaigns + automation wait steps):

```bash
php artisan schedule:work
```

Open http://localhost:8000 — the first account you register becomes the **admin**. Registration then closes; add colleagues under **Team**.

**Want sample data?** `php artisan db:seed --class=DemoSeeder` creates a demo audience with 250 contacts, two sent campaigns with realistic stats, a segment and a welcome automation (no emails are sent).

By default `MAIL_MAILER=log`, so emails are written to `storage/logs/laravel.log` instead of being delivered — safe for testing.

## 3. Configure real sending

Edit `.env`:

**Amazon SES** (cheapest at volume)
```env
MAIL_MAILER=ses
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=ap-southeast-1
```
then `composer require aws/aws-sdk-php`.

**SendGrid / any SMTP**
```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.sendgrid.net
MAIL_PORT=587
MAIL_USERNAME=apikey
MAIL_PASSWORD=your-sendgrid-api-key
```

**Mailgun** — `MAIL_MAILER=mailgun`, `MAILGUN_DOMAIN`, `MAILGUN_SECRET`, then `composer require symfony/mailgun-mailer symfony/http-client`.
**Postmark** — `MAIL_MAILER=postmark`, `POSTMARK_TOKEN`, then `composer require symfony/postmark-mailer symfony/http-client`.

**cPanel mailbox (e.g. Namecheap shared hosting)**
```env
MAIL_MAILER=smtp
MAIL_SCHEME=smtps            # Laravel 11+/12 uses MAIL_SCHEME; MAIL_ENCRYPTION is ignored
MAIL_HOST=premium58.web-hosting.com   # your server name; mail.yourdomain fails the SSL check
MAIL_PORT=465
MAIL_USERNAME=info@yourdomain.com
MAIL_PASSWORD='your-mailbox-password' # single quotes if it contains $ or #
MAIL_FROM_ADDRESS="info@yourdomain.com"
```

Then set throughput to stay within your provider's limit. Either per hour (wins when set; emails are spaced evenly) or per minute:
```env
MARKETING_SEND_RATE_PER_HOUR=45      # Namecheap: Stellar 50/h, Stellar Plus 200/h (keep headroom for tests)
MARKETING_SEND_RATE_PER_MINUTE=600   # used when PER_HOUR is 0, e.g. SES / SendGrid
```
If the mail server still refuses ("exceeded the max emails per hour", a 4xx temporary error, connection or login failure), **all sending pauses** for `MARKETING_PROVIDER_PAUSE_MINUTES` (default 15) and then resumes. Those emails stay queued and are retried for up to 2 days; only real per-recipient errors count towards the 3 allowed failures. The pause shows on **Account & sending**. Test emails and double opt-in confirmations count towards the same mailbox limit.

### Images in emails
Recipients download images from the URL in the email, so it must be **public**. Images uploaded while the app runs on `localhost` get `http://localhost:8000/...` URLs that nobody else can open; the builder and the campaign review page warn about this.

- **App on a public domain:** `APP_URL=https://marketing.your-domain.com`, `php artisan storage:link`, `MARKETING_IMAGE_DISK=public`.
- **App on your PC, website on cPanel (e.g. Namecheap):** in cPanel → **FTP Accounts**, create an account whose directory is `public_html/email-images`, then:
  ```env
  MARKETING_IMAGE_DISK=email_ftp
  EMAIL_IMAGES_FTP_HOST=premium58.web-hosting.com
  EMAIL_IMAGES_FTP_USERNAME=images@your-domain.com
  EMAIL_IMAGES_FTP_PASSWORD='the-ftp-password'
  EMAIL_IMAGES_URL=https://your-domain.com/email-images
  ```
  Uploads go there over FTPS and get `https://your-domain.com/email-images/uploads/...` URLs.
- **Amazon S3:** `MARKETING_IMAGE_DISK=s3` with the `AWS_*` and `AWS_BUCKET` settings (`composer require league/flysystem-aws-s3-v3`).

Images uploaded before the change keep their old URL: re-upload them in the builder.

### DNS — do this before sending to real people
For the domain in your *from* address, add the records your provider gives you:
- **SPF** (TXT) authorising your provider
- **DKIM** (CNAME/TXT) for signing
- **DMARC** (TXT), e.g. `v=DMARC1; p=none; rua=mailto:dmarc@yourdomain.com`

Gmail and Yahoo require SPF + DKIM + DMARC and one-click unsubscribe for bulk senders. The app already sends the unsubscribe headers.

### Bounce & complaint webhooks
Set a long random secret in `.env`:
```env
MARKETING_WEBHOOK_SECRET=put-a-long-random-string-here
```
Then point your provider's event notifications at:

| Provider | URL |
|---|---|
| Amazon SES (via SNS topic, HTTPS subscription) | `https://your-domain/webhooks/ses/{SECRET}` |
| SendGrid Event Webhook (bounce, dropped, spamreport) | `https://your-domain/webhooks/sendgrid/{SECRET}` |
| Mailgun (failed-permanent, complained) | `https://your-domain/webhooks/mailgun/{SECRET}` |
| Postmark (Bounce, SpamComplaint) | `https://your-domain/webhooks/postmark/{SECRET}` |

Hard bounces mark contacts as **cleaned**, complaints **unsubscribe** them. Neither is emailed again.

## 4. Production deployment

> **Namecheap / cPanel:** follow the step-by-step guide in [DEPLOY-NAMECHEAP.md](DEPLOY-NAMECHEAP.md) and start from `.env.production.example`.
> On the server, `php artisan marketing:check-production` checks the settings without printing secrets, and
> `php artisan marketing:create-admin you@example.com` creates the first admin (web registration is closed in production).

1. Point the web server's document root at `public/` (Nginx or Apache; `.htaccess` included). Use **HTTPS**.
2. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, correct `APP_URL` (it's used in every tracking and unsubscribe link).
3. Deploy:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   php artisan storage:link
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
4. **Cron** (one line, runs the scheduler every minute):
   ```
   * * * * * cd /var/www/teamitcambodia_marketing && php artisan schedule:run >> /dev/null 2>&1
   ```
5. **Queue workers** via Supervisor, e.g. `/etc/supervisor/conf.d/tic-marketing.conf`:
   ```ini
   [program:tic-marketing-mail]
   command=php /var/www/teamitcambodia_marketing/artisan queue:work mail --queue=mail --sleep=1 --timeout=90 --tries=3 --max-time=3600
   numprocs=2
   autostart=true
   autorestart=true
   user=www-data
   redirect_stderr=true
   stdout_logfile=/var/www/teamitcambodia_marketing/storage/logs/worker.log
   stopwaitsecs=120

   [program:tic-marketing-default]
   command=php /var/www/teamitcambodia_marketing/artisan queue:work database --queue=default --sleep=3 --tries=3 --max-time=3600
   numprocs=1
   autostart=true
   autorestart=true
   user=www-data
   redirect_stderr=true
   stdout_logfile=/var/www/teamitcambodia_marketing/storage/logs/worker.log
   stopwaitsecs=3600
   ```
   More workers = faster sends; the global rate limit (`MARKETING_SEND_RATE_PER_HOUR` / `_PER_MINUTE`) still applies. Run `php artisan queue:restart` after each deploy.

   **Shared hosting without Supervisor (cPanel):** set `MARKETING_QUEUE_VIA_SCHEDULER=true` in `.env`. The single cron line from step 4 then also starts two queue workers each time it runs (mail and default; overlapping runs are prevented). Each keeps running for `MARKETING_SCHEDULER_WORKER_SECONDS`: **50** (default) for a cron every minute, **270** if your host allows every 5 minutes at most (Namecheap shared). A 5-minute cron with 50 s cuts sending to a fraction; `php artisan marketing:check-production` fails on that and shows the value to set. In cPanel → **Cron Jobs** ("Once Per Minute", or "Once Per Five Minutes" if that is the minimum), use the full PHP path, e.g.:
   ```
   /usr/local/bin/php /home/USER/teamitcambodia_marketing/artisan schedule:run >> /dev/null 2>&1
   ```
6. For large lists, switch `QUEUE_CONNECTION` and `CACHE_STORE` to **redis** for better throughput.

## 5. How it works

```
Campaign "Send now" / scheduler
   └─ SendCampaign job ── snapshots recipients into `messages` (1 row per contact, idempotent)
         └─ SendMessage job × N  (rate-limited, retried, claimed atomically so nobody gets a duplicate)
               └─ MessageComposer: merge tags → tracked links → open pixel → plain-text part
               └─ EmailSender: List-Unsubscribe + One-Click headers → your ESP

Contact subscribes / tag added
   └─ AutomationEngine::trigger → AutomationRun (per contact)
         └─ steps run in order; "wait" parks the run until next_run_at
         └─ `automations:run` (every minute) resumes due runs
```

Key folders:

| Path | Contents |
|---|---|
| `app/Services/EmailRenderer.php` | Builder JSON → table-based, inline-styled email HTML |
| `app/Services/MessageComposer.php` | Per-recipient personalisation and tracking |
| `app/Services/SegmentQuery.php` | Segment rules → SQL |
| `app/Services/AutomationEngine.php` | Journey engine |
| `app/Jobs/` | `SendCampaign`, `SendMessage`, `ImportContacts`, `ProcessAutomationRun`, `SendConfirmationEmail` |
| `app/Http/Controllers/WebhookController.php` | ESP bounce/complaint parsing |
| `public/js/builder.js` | Drag-and-drop editor (SortableJS) |
| `public/css/app.css` | UI styles |

### Merge tags
`{{first_name}}` (falls back to “there”), `{{last_name}}`, `{{full_name}}`, `{{email}}`, `{{audience_name}}`, `{{field:your_key}}` for custom fields, `{{unsubscribe_url}}`, `{{webview_url}}`.

### Embedding the signup form
Audience → **Signup form** gives you a hosted link and copy-paste HTML. Embedded forms post directly to `/subscribe/{audience-uuid}` (CSRF-exempt, rate-limited to 20/min per IP, with a hidden honeypot field against bots). Send `Accept: application/json` to get a JSON response for AJAX forms.

## 6. Tests

```bash
php artisan test
```
Uses an in-memory SQLite database and the `array` mailer. Covers signup → welcome automation → wait step, campaign sending to subscribed contacts only, open/click tracking and signed links, one-click unsubscribe, bounce webhooks, segments, double opt-in, and that every main page renders.

## 7. Good-practice reminders

- Only email people who opted in. Don't import bought or scraped lists.
- Keep the footer address accurate (Audience → Settings).
- Warm up a new sending domain/IP gradually (start with your most engaged contacts).
- Watch bounce (< 2%) and complaint (< 0.1%) rates in Reports.
