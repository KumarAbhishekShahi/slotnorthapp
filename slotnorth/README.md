# SlotNorth

Private application folder. It sits beside `public_html/`, never inside it.
To put it on a server, read **RELEASE.md**.

## Run it on your own computer

1. Create an empty MariaDB database and a user limited to it.
2. Copy `config/config.example.php` to `config/config.php`. Fill in `db.*` and `mail.*` (any values will do for mail in demo mode), and set `app.url` to `http://localhost:8080`.
3. Run `php cron/cli.php key:make` three times and paste the results into the three key settings.
4. `php cron/cli.php migrate`
5. `php cron/cli.php demo:seed`
6. From the folder that holds `slotnorth/` and `public_html/`: `php -S localhost:8080 -t public_html`
7. Open `http://localhost:8080/demo` in Chrome, Edge or Firefox.

Messages appear in the demo outbox after `php cron/cli.php messages:send`; waitlist offers need `waitlist:tick` first.
Safari refuses secure cookies on plain `http://localhost`, so forms do not work there.
`php cron/cli.php` lists every command.

## Test

Use a separate database whose name ends in `_test`. **It is wiped on every run.**

    TEST_DB_HOST=localhost TEST_DB_NAME=slotnorth_test TEST_DB_USER=... TEST_DB_PASSWORD=... php tests/run.php

On Windows PowerShell, set each one first: `$env:TEST_DB_NAME = "slotnorth_test"`.

To also check a real web server (SEC-04, headers, HTTPS), add `TEST_BASE_URL=https://your-address`.
Add `TEST_INSECURE=1` if its certificate is self-signed. Run some tests only: `php tests/run.php T-17`.
Tests that lack a setting are listed as "not run". Never upload `tests/` to a public server.
