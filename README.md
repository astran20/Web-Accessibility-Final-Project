# RETHREAD

A web app built in HTML, CSS, JS, and PHP for local secondhand clothing stores, allowing shoppers to browse clothes, save favorites, try items on virtually via emerging AI/AR technology, and book a time to try them on in the store.

Created for SCU CSEN 163.

## Credits
Jess (design), Boyang (HTML/CSS), Andrew (JavaScript), Ismael (AI/AR research) and Charlie (PHP API/README docs).

# Running the Application
View on GitHub Pages: https://astran20.github.io/Web-Accessibility-Final-Project/

## Requirements

This project requires PHP 8.0 or newer. 

You can check your PHP version by running `php -v`.

## Running the Web App

From the project folder run `php -S localhost:8000 router.php`.

You can view the site at <http://localhost:8000> and the demo console at <http://localhost:8000/demo/>. 

The database builds itself on the first request using the sample stores, pieces, and bookings in `data/`.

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
When a shopper books, `api/mailer.php` emails them the confirmation code over SMTP. The login is read from a `.env` file in the project root. To configure email, copy `.env.example` to `.env` and fill your variables in.

## Resetting the Database
Run `php server-reset.php` to reset the database. This deletes the database and any uploaded photos, then reloads the samples. 

## Development Tests
```bash
php tests/run-tests.php
```

Tests for development purposes. The tests start their own server on a copy of the database. 

# Docs

- [docs/api.md](docs/api.md): REST API documenteion
- [docs/ai-ar-research.md](docs/ai-ar-research.md): Research on the AI/AR technology
- [wireframes](wireframes): Wireframe prototypes
