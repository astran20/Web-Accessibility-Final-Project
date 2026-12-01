# RETHREAD

A web app for local secondhand clothing stores. Users browse clothes, save favorites, try items on virtually (simulated demo), and book a time to try them on in the store.

- **Emerging tech:** AI/AR virtual try-on. It does not have to be implemented, but it has to be researched, documented, and shown on the site.
- **Sustainability:** buying secondhand keeps clothes in use and out of landfill. This needs to be visible on the site, not just in the report.

The pages are plain HTML, CSS and JavaScript, backed by a small PHP API that keeps its data in SQLite.

Created for SCU CSEN 163.

## Credits
Jess (design), Boyang (HTML/CSS), Andrew (JavaScript), Ismael (AI/AR research) and Charlie (PHP API).

# Running the Application

## Requirements

This project requires PHP 8.0 or newer. 

You can check your PHP version by running `php -v`.

## Running the Web App

From the project folder run `php -S localhost:8000 router.php`.

You can view the site at <http://localhost:8000> and the demo console at <http://localhost:8000/demo/>. 

The database builds itself on the first request, using the sample stores, pieces, and bookings in `data/`.

## Server Configuration
Configuration for the backend is in `config.php`.

| Setting                                            | What it does                                                        |
|----------------------------------------------------|---------------------------------------------------------------------|
| DATABASE_FILE_PATH                                 | Where the SQLite file lives. Defaults to `data/rethread.db`.        |
| RESET_DATABASE                                     | Lets `php server-reset.php` wipe the data. |
| LOAD_SAMPLE_DATA                                   | Loads the sample pieces, favorites and bookings on first run. |
| APP_TIMEZONE                                       | Timezone for every date and time slot. Set to America/Los_Angeles.  |
| ALLOWED_ORIGINS                                    | Other sites allowed to call the API. Pages on the same server don't need to be listed. |
| ITEM_CATEGORIES, ITEM_SIZES, ITEM_CONDITIONS       | The allowed values for listings.                                    |
| MAX_IMAGE_BYTES                                    | Largest photo a store can upload (Default is 5 MB).|
| MAX_PINNED_PER_STORE                               | How many pieces each store can pin to Featured (Default is 2).                 |
| FEATURED_WEIGHTS                                   | How the Featured sort scores pieces.|
| BOOKING_WINDOW_DAYS                                | How far ahead shoppers can book (Default is 30 days).                          |
| IMPACT_ESTIMATES                                   | CO2 and water saved per sold piece, by category.                    |

## Confirmation Emails
When a shopper books, `api/mailer.php` emails them the confirmation code over SMTP. The login is read from a `.env` file in the project root, which is in `.gitignore` so it never gets pushed. Copy `.env.example` to `.env` and fill it in.

For Gmail, set SMTP_AUTH=xoauth2 and give a Google OAuth client ID, client secret and refresh token. The token's grant must include the `https://mail.google.com/` scope, because Gmail's SMTP server accepts nothing narrower. Other SMTP servers can use SMTP_PASS instead. MAIL_CC, if set, gets a copy of every confirmation.

Without a `.env`, nothing is sent and booking works as before. MAIL_DAILY_LIMIT (25 by default) caps sends per day, counted in `data/mail-count.json`. The tests set RETHREAD_MAIL=off so they never send. Failed sends are written to the PHP error log.

## Resetting the Database
```bash
php server-reset.php
```

This deletes the database and any uploaded photos, then reloads the samples. It only runs from the command line.

## Development Tests
```bash
php tests/run-tests.php
```

Tests for development purposes. The tests start their own server on a copy of the database, so live data is not impacted.

# Docs

- [docs/api.md](docs/api.md): REST API documenteion
- [docs/ai-ar-research.md](docs/ai-ar-research.md): Research on the AI/AR technology
- [wireframes](wireframes): Wireframe prototypes

