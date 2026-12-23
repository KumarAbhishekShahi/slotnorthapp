# SlotNorth

Booking, waitlist and intake forms for small allied health clinics in Ontario. PHP 8.4 (8.3 at least), MariaDB and plain JavaScript.

| Folder | What it holds |
|---|---|
| `slotnorth/` | The private part of the app: code, templates, language files, database, tests. Never put it inside the web folder |
| `public_html/` | The public part: front controller, styles, scripts, pictures |
| `setup/setup.php` | One-time page that installs or updates a demo on cPanel without Terminal. It deletes itself |
| `releases/` | Ready-to-upload ZIP, with the PHP packages included |
| `marketing/brochure/` | Two-page brochure: PDF, pictures of both pages, and an editable HTML file |

## Install or update the demo on cPanel

1. Upload `releases/slotnorth-2.0.1.zip` to your home folder and extract it.
2. Put `setup/setup.php` in the folder that your web address opens.
3. Open `https://your-address/setup.php` and type your database details.

`slotnorth/RELEASE.md` has the full steps.

## Settings

`slotnorth/config/config.example.php` lists every setting. The real `config.php` holds passwords and encryption keys. It stays on the server and is ignored by Git. **Never commit it.**

## Work on the code

```
cd slotnorth
composer install
```

`slotnorth/README.md` explains the tests.

## Before real patients

The demo uses fictional people only. Do not enter real patient information until the legal, hosting and security checks for the pilot are done.
