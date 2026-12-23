# SlotNorth 2.0.1: release notes and server guide

This follows section 14 of the build guide. Where a step here differs, use this file.

## Status

The code covers Phases 0 to 10 and the demo features of release 2. It is ready for the **demo**. It is **not** cleared for real patients:
the pilot gate in section 9 of the guide needs people (lawyer, health professional, native French
reviewer, security tester, insurer), and those checks have not been done.

## New in 2.0.1

- In demo mode the app updates its own database. After new files are uploaded, the first page view adds missing tables and makes the sample clinic again.
- Without a cron job, the sample clinic also starts again by itself after 8:00 UTC each day.
- A staff page opened from a link or bookmark enters the demo as the fictional owner. It no longer shows a sign-in form that has no password.
- Simulate buttons (F32): `POST /app/simulate` makes a call, a message or a busy day with fictional people. Locations show made-up hourly figures.
- Pilot and live are unchanged: run `php cron/cli.php migrate` there.

## New in 2.0.0

New colours, pictures and sidebar on every page. The app can be added to a phone's home screen.

These work **only while `app.env` is `demo`**, with fictional data. In pilot and live their addresses answer 404,
because each one needs a law, contract or licence question answered first (guide, section 15).

| Address | What it shows |
|---|---|
| `/call`, `/chat` | Automated phone and chat assistant: books, moves, cancels, answers, takes messages. English and French. Fixed rules on this server, no outside AI, no real telephone line |
| `/my` | Patient page: visits, check-in, video visit, exercises, progress, invoices, messages, rating |
| `/clinics` | Directory of invented clinics |
| `/app/care/{id}` | Visit notes, scores, home exercises |
| `/app/billing` | Invoices, test cards, sample insurance claims, refunds. No card number can be typed |
| `/app/inbox`, `/app/calls` | Patient messages, and what the assistant said |
| `/app/insights` | Charts of visits, busy hours, services and ratings |
| `/app/connections`, `/app/locations`, `/app/phrases` | Sample connections and calendar feed, three locations, phrases in six languages |

In the shared demo, team, settings, setup, profile and account closing cannot be saved, so no visitor can lock out or offend another.
Migration 0003 adds 11 tables (45 in total). They stay empty outside the demo.

## Demo on cPanel without Terminal

New or update, the steps are the same:

1. Upload the ZIP to your home folder and extract it there. `slotnorth/config/config.php` and the stored files are not in the ZIP, so they stay.
2. Put `setup.php` in the folder that the web address opens (beside `index.php` when updating).
3. Open `https://your-address/setup.php` and type the database details. It copies the public files, adds the tables, makes the sample clinic again and deletes itself.

## Make a release (your own computer)

1. `composer install --no-dev --optimize-autoloader` in `slotnorth/` (the ZIP you received already has `vendor/`).
2. `composer audit`
3. Run the tests (see README.md).
4. `php build/release.php` writes `slotnorth-2.0.1.zip` beside `slotnorth/`.

## Install

1. PHP 8.4 (8.3 at least) with pdo_mysql, sodium, mbstring, intl, openssl, curl, gd, zip and fileinfo.
2. Create an empty MariaDB database and a user limited to it.
3. Extract the ZIP in your home folder. Move everything in `slotnorth-public/`, `.htaccess` included, into `public_html/`.
4. Copy `slotnorth/config/config.example.php` to `config.php` and fill it in. Run `php ~/slotnorth/cron/cli.php key:make` three times for the keys. Keep copies away from the server.
5. **Always run `php ~/slotnorth/cron/cli.php migrate`.** On an empty database it creates all tables. If you imported `schema.sql` in phpMyAdmin, it adds the columns of migration 0002, which the app needs.
6. Folders 755, files 644, `config.php` 600, `storage/` and its folders 700.
7. Turn on SSL, then the cron jobs below.
8. Demo: `demo:seed`, then open `/demo`. Pilot or live: `admin:create you@yourdomain`.

## Cron jobs

Times are UTC. Convert them if the server uses another zone. Replace ACCOUNT.
Command: `/usr/local/bin/php /home/ACCOUNT/slotnorth/cron/cli.php JOB >/dev/null 2>&1`

| Schedule | JOB |
|---|---|
| `* * * * *` (or `*/5`) | `messages:send` |
| `*/5 * * * *` | `waitlist:tick` |
| `*/5 * * * *` | `exports:build` |
| `*/15 * * * *` | `reminders:queue` |
| `0 6 * * *` | `backup:run` |
| `0 7 * * *` | `cleanup` |
| `30 7 * * *` | `audit:verify` |
| `0 8 * * *` | `demo:reset` (demo only) |
| `0 9 * * *` | `billing:check` |
| `0 8 1 * *` | `retention:list` |

Check with `php ~/slotnorth/cron/cli.php jobs:status`. In the demo this replaces `/ops/system`, because admin sign-in is off there.

## Pilot and live only

**Platform admin.** `admin:create` puts a link in the message queue. It arrives by email and works for 60 minutes. Add your address to `ops.allowed_ips` first: from any other address the admin pages answer 404.

**Stripe**
1. Create two monthly CAD prices, $29 and $39, with tax behaviour *exclusive*. Put their IDs in `config/plans.php` under `stripe_price_id`. Until then the plan buttons say "not on sale yet".
2. Webhook address: `https://YOUR-DOMAIN/hooks/stripe`. Events: `checkout.session.completed`, `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.paid`, `invoice.payment_failed`.
3. Customer portal: allow card changes and cancelling at the end of the period. Leave **switching plans off**; the app's own page does that, and it blocks Solo while more than one practitioner is active.
4. In test mode, pay with Stripe's test cards for success, decline and renewal failure before going live.

**Twilio.** Incoming messages: `/hooks/twilio/inbound`. The app sends its own status address with each text.

**Monitoring.** Ask an outside service to open `/health` every 5 minutes. It answers `ok`, or 503 when the database is down or messages have not been sent for 15 minutes.

## Backups

`backup:run` writes one encrypted file a day to `storage/backups/` and keeps 35 days. It holds every table and logo. Exports waiting for download are not included.
Copy the files to a second Canadian location; the app does not do that. A backup opens only with the `app.key` that made it.

Restore, tested each month:

1. Install the same release on a clean server with an **empty** database and the same keys.
2. `php ~/slotnorth/cron/cli.php backup:restore FILE`
3. `php ~/slotnorth/cron/cli.php audit:verify`, then open the site and check a few bookings.

## Change the encryption key

Move the present `app.key` to the end of `app.old_keys`, then set a new `app.key`. Old values stay readable and new ones use the new key. Keep every old key for as long as its backups exist.

## Update

1. `backup:run`, and download the file.
2. Rename `slotnorth` to `slotnorth_old`; copy `public_html` to `public_html_old`.
3. Extract the new release. Copy `config/config.php` and `storage/` from the old folder. Copy your price IDs into the new `config/plans.php`.
4. `migrate`, then `jobs:status`.
5. Open a page that does not exist, book a test visit, and keep the old folders for 7 days.

To go back: pause cron, restore the old folder names, and restore the database only if `migrate` changed it.

## Other people's work in this release

- Pictures in `assets/img/3d`: Fluent Emoji by Microsoft, MIT. Text in `assets/img/LICENSE.txt`.
- Heading font Bricolage Grotesque: SIL Open Font License. Text in `assets/fonts/OFL.txt`.
- PHP packages: licence files are in `vendor/`.
