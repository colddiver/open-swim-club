# Open Swim Club — Swim Club Management

A CakePHP 5 application for managing swim club operations (meets, registrations,
seasons, members, news, and more). Runs on PHP 8-FPM, Nginx, and MariaDB inside
Docker. Uses **CakeDC/Users** for authentication.

Project page: [www.colddiver.com/projects/open-swim-club](https://www.colddiver.com/projects/open-swim-club/)

---

## Table of Contents

1. [Stack Overview](#stack-overview)
2. [Requirements](#requirements)
3. [Quick Start](#quick-start)
4. [Environment Variables](#environment-variables)
5. [Docker Architecture](#docker-architecture)
6. [First-Time Database Setup](#first-time-database-setup)
7. [Reference Data (a club to look at)](#reference-data-a-club-to-look-at)
8. [Creating the First Admin User](#creating-the-first-admin-user)
9. [Day-to-Day Development](#day-to-day-development)
10. [Testing and Code Quality](#testing-and-code-quality)
11. [Code Generation with Bake](#code-generation-with-bake)
12. [Internationalization (TranslateBehavior)](#internationalization-translatebehavior)
13. [Database Migrations](#database-migrations)
14. [CakeDC/Users Authentication](#cakedc-users-authentication)
15. [Email (msmtp)](#email-msmtp)
16. [AI assistance (optional)](#ai-assistance-optional)
17. [CSS Overrides](#css-overrides)
18. [Production Deployment](#production-deployment)
    - [Published images](#published-images)
    - [Deploying on TrueNAS Scale](#deploying-on-truenas-scale)
19. [Upgrading Runtime Components](#upgrading-runtime-components)
    - [Upgrading PHP](#upgrading-php)
    - [Upgrading CakePHP & Composer dependencies](#upgrading-cakephp--composer-dependencies)
    - [Upgrading MariaDB](#upgrading-mariadb)
    - [Upgrading the container image](#upgrading-the-container-image)
20. [Troubleshooting](#troubleshooting)
21. [Contributing](#contributing)
22. [License](#license)

---

## Stack Overview

| Component        | Technology                              |
|------------------|-----------------------------------------|
| Framework        | CakePHP 5.3                             |
| PHP              | 8.5-FPM                                 |
| Web server       | Nginx                                   |
| Database         | MariaDB 11.4                            |
| Process manager  | Supervisor                              |
| Email relay      | msmtp (TLS SMTP)                        |
| Authentication   | CakeDC/Users 16                         |
| Admin UI         | AdminLTE 4 + Bootstrap 5                |
| Public UI        | Bootstrap 5 (custom theme)             |
| Icons            | Bootstrap Icons                         |
| Rich text editor | Quill.js v2                             |
| i18n             | CakePHP TranslateBehavior (EAV, `content_translations` table) |
| Code generation  | CakePHP Bake with custom house templates |

The app container runs both Nginx and PHP-FPM under Supervisor. MariaDB runs in its
own container. Both containers share a Docker bridge network (`oscnet`).

---

## Requirements

- Docker Desktop (or Docker Engine + Compose plugin) — any recent version
- Git

No local PHP, Composer, or database installation is required. Everything runs inside
the containers.

---

## Quick Start

```bash
# 1. Clone the repository
git clone <repo-url> open-swim-club
cd open-swim-club

# 2. Create your environment file
cp .env.example .env          # then edit .env — see Environment Variables below

# 3. Build and start the stack
docker compose up --build -d

# 4. Run database migrations (first time only)
docker exec open-swim-club bin/cake migrations migrate
docker exec open-swim-club bin/cake migrations migrate --plugin CakeDC/Users

# 5. Open the app
open http://localhost:8080
```

> **Note:** Composer dependencies are installed automatically by the container
> entrypoint on first start when `APP_ENV=dev`.

---

## Environment Variables

Copy `.env.example` to `.env` and fill in every value before starting the stack.
The `.env` file is intentionally excluded from version control (see `.gitignore`).

```bash
# ── Application ────────────────────────────────────────────────────────────────
APP_ENV=dev                          # dev | prod

# Unique random string — change this for every deployment.
# Generate one with: php -r "echo bin2hex(random_bytes(32));"
SECURITY_SALT=

# Encrypts the secrets stored in site_settings (Stripe, SMTP, geocoding), separately from the
# cookie salt above. Optional — unset falls back to SECURITY_SALT. Generate it the same way.
# See "Rotating the secrets key" below to switch it on live without an outage.
APP_ENCRYPTION_KEY=

# ── Database ───────────────────────────────────────────────────────────────────
DB_NAME=cakephp
DB_USER=cakephp
DB_PASS=change_me                    # password for the app user
DB_ROOT_PASS=change_me               # MariaDB root password

# ── SMTP (outbound email via msmtp) ────────────────────────────────────────────
SMTP_HOST=smtp.example.com
SMTP_PORT=587
SMTP_USER=you@example.com
SMTP_PASS=your_smtp_password
SMTP_FROM=you@example.com
```

### Variable reference

| Variable        | Used by                          | Notes                                      |
|-----------------|----------------------------------|--------------------------------------------|
| `APP_ENV`       | Docker build arg + entrypoint    | `dev` installs dev Composer deps; `prod` skips them |
| `TWO_FACTOR_AUTH` | `config/users.php`             | Force two-factor on/off. Unset = on in `prod`, off elsewhere (see below) |
| `SECURITY_SALT` | CakePHP `Security.salt`          | Must be unique per environment             |
| `APP_ENCRYPTION_KEY` | `App\Lib\EncryptedSetting`  | Encrypts `site_settings` secrets. Optional; unset falls back to `SECURITY_SALT`. ≥ 32 chars. See "Rotating the secrets key" |
| `DB_NAME`       | MariaDB + CakePHP datasource     | Database name                              |
| `DB_USER`       | MariaDB + CakePHP datasource     | Application DB user                        |
| `DB_PASS`       | MariaDB + CakePHP datasource     | Application DB password                    |
| `DB_ROOT_PASS`  | MariaDB only                     | Root password (not used by the app)        |
| `TRUSTED_PROXIES` | `App\Service\RequestThrottle`   | The reverse proxy's address or network, whose `X-Forwarded-For` is believed. Empty = any private address |
| `HTTP_BIND`     | `docker-compose.prod.yml`        | The host address the port is published on. `127.0.0.1` when the proxy runs on the same host |
| `SMTP_HOST`     | msmtp + CakePHP email            | SMTP server hostname                       |
| `SMTP_PORT`     | msmtp                            | Usually 587 (STARTTLS) or 465 (SSL)        |
| `SMTP_USER`     | msmtp                            | SMTP authentication username               |
| `SMTP_PASS`     | msmtp                            | SMTP authentication password               |
| `SMTP_FROM`     | msmtp + CakePHP `Email.from`     | Sender address on outgoing mail            |

> **Security:** Never commit `.env` to version control. Rotate `SECURITY_SALT`
> if it is ever exposed — existing encrypted values (cookies, tokens) will be
> invalidated.

### Rotating the secrets key

The Stripe, SMTP and geocoding secrets in `site_settings` are stored encrypted. Historically they
were encrypted with `SECURITY_SALT` — the same value that signs cookies — so a database backup plus
the `.env` file decrypted everything. `APP_ENCRYPTION_KEY` gives those secrets a key of their own.

**The switch is designed to cause no outage.** Decryption tries `APP_ENCRYPTION_KEY` first and falls
back to `SECURITY_SALT`, so values written under the old salt keep working until you re-encrypt them.
Do it in this order:

```bash
# 1. Deploy the current code. With no APP_ENCRYPTION_KEY set, nothing changes:
#    the salt is still used, exactly as before. (Safe to sit here indefinitely.)

# 2. Generate a key, separate from SECURITY_SALT, which does not change:
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"

# 3. Give it to the container, and mind *where*: the compose files list every
#    variable they pass through by name, so a value set only in .env beside them
#    never arrives. Add it to the app service's `environment:` block —
#      APP_ENCRYPTION_KEY: <the value from step 2>
#    — and on the TrueNAS custom app, that means editing the app's own compose
#    YAML. A key that does not reach the container is ignored in silence: the
#    salt is used and nothing says so. Then redeploy or restart.
#    New writes now use the new key; existing secrets still decrypt via the salt
#    fallback, so the site keeps working the whole time.

# 4. Check the key actually arrived, BEFORE touching any data. A key the CLI can
#    see and php-fpm cannot is the one way this goes wrong: the re-encrypt below
#    would report success and the web tier would lose every secret.
docker exec open-swim-club php -r 'echo strlen((string)getenv("APP_ENCRYPTION_KEY")), PHP_EOL;'
docker exec open-swim-club grep -r clear_env /usr/local/etc/php-fpm.d/   # expect: clear_env = no
#    Then load an admin page: no decryption warning should appear.

# 5. Back up the seven encrypted rows. This is the rollback, and it stops being
#    obtainable the moment step 6 runs.
docker exec open-swim-club-db mysqldump -u<DB_USER> -p<DB_PASS> <DB_NAME> site_settings \
  --where="setting_key IN ('stripe_secret_key','stripe_webhook_secret','stripe_test_secret_key',
                           'stripe_test_webhook_secret','smtp_username','smtp_password','here_api_key')" \
  > site_settings_secrets_pre_rekey.sql

# 6. Re-encrypt the stored secrets under the new key (one time). Dry-run first.
#    As www-data, not root: a root run leaves root-owned cache files php-fpm
#    cannot refresh, which surfaces hours later as a warning glued to a response.
docker exec -u www-data open-swim-club bin/cake reencrypt_secrets --dry-run
docker exec -u www-data open-swim-club bin/cake reencrypt_secrets

# 7. Verify end to end: Site Settings loads with no decryption warning, the
#    Stripe health card reports connected, and a test email sends.

# 8. (Optional, later.) Once every environment has been re-encrypted, the salt
#    fallback in App\Lib\EncryptedSetting can be removed.
```

**Until step 6, the switch is reversible by removing the variable and restarting** — everything is
still encrypted under the salt. Afterwards it is not: removing the key alone leaves ciphertext that
reads under neither candidate. Going back then means restoring the dump from step 5, or re-entering
the six secrets through **Admin → Site → Settings** with the key gone. Keep the dump until a
payment and an email have both been seen to work.

Losing the key is not a 500: Stripe reports itself undecryptable and online payments switch off,
SMTP falls back to the `.env` transport, and the geocoding key reads empty. Visible, and repairable
by re-entering the secrets.

If step 6 reports a secret as *unreadable*, it was encrypted under a salt this environment does not
have (for example a production database copied into development, which carries production's salt) —
harmless there, but in production it means `SECURITY_SALT` has changed and the affected secret must
be re-entered through **Admin → Site → Settings**. The command leaves it untouched either way.

---

## Docker Architecture

```
┌──────────────────────────────────────────────────────┐
│  Host                                                │
│                                                      │
│  http://localhost:8080  ──►  app:80                  │
│  mysql://localhost:3306 ──►  db:3306                 │
│                                                      │
│  ┌─────────────────────────────────────────────┐    │
│  │  open-swim-club  (app container)            │    │
│  │                                             │    │
│  │  Supervisor                                 │    │
│  │  ├── Nginx  :80  (serves webroot/)          │    │
│  │  │    └── proxy PHP to 127.0.0.1:9000       │    │
│  │  └── PHP 8-FPM  :9000                       │    │
│  │                                             │    │
│  │  msmtp  (sendmail replacement)              │    │
│  └─────────────────────────────────────────────┘    │
│                                                      │
│  ┌─────────────────────────────────────────────┐    │
│  │  open-swim-club-db  (db container)          │    │
│  │  MariaDB :3306                              │    │
│  │  Volume: db_data (persistent)              │    │
│  └─────────────────────────────────────────────┘    │
└──────────────────────────────────────────────────────┘
```

### Key files

| Path                          | Purpose                                           |
|-------------------------------|---------------------------------------------------|
| `Dockerfile`                  | Builds the app image (PHP-FPM + Nginx + msmtp)    |
| `docker-compose.yml`          | Defines both services, network, and volume        |
| `docker/entrypoint.sh`        | Runs at container start: renders msmtp config, runs `composer install` in dev |
| `docker/nginx.conf`           | Nginx server block (document root = `webroot/`)   |
| `docker/supervisord.conf`     | Manages Nginx and PHP-FPM processes               |
| `docker/msmtprc.template`     | msmtp config template (populated from env vars)   |
| `docker/php-fpm.conf`         | How many requests are answered at once (20)       |
| `docker/php-dev.ini`          | PHP settings for development (errors on, opcache off) |
| `docker/php-prod.ini`         | PHP settings for production (errors off, opcache on)  |

### Volume mounts (dev)

The entire project directory is mounted into the container at `/var/www/html`, so
any file saved on the host is immediately reflected inside the container — no rebuild
required during development.

---

## First-Time Database Setup

Run migrations once after the containers are up. The first command runs the
application's own migrations; the second runs migrations shipped with CakeDC/Users
(creates the `users`, `social_accounts`, and related tables).

```bash
# Application migrations
docker exec open-swim-club bin/cake migrations migrate

# CakeDC/Users plugin migrations
docker exec open-swim-club bin/cake migrations migrate --plugin CakeDC/Users
```

To check migration status:

```bash
docker exec open-swim-club bin/cake migrations status
docker exec open-swim-club bin/cake migrations status --plugin CakeDC/Users
```

A migration that adds a unique key (one account per email address, say) does not stop where a value is
already there twice: it leaves the key off and says so in the log. This lists those values, and adds the
key once there are none; it changes no row:

```bash
docker exec open-swim-club bin/cake unique_keys
```

---

## Reference Data (a club to look at)

A blank database is a poor place to develop against: nothing renders, nothing can
be clicked, and half the screens are indistinguishable from broken. So the
repository ships a complete fictional club.

```bash
# 1. Migrate (the file carries data only, no schema)
docker compose exec -T app php bin/cake.php migrations migrate

# 2. Import
docker compose exec -T db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
    < resources/reference-data/riverbend-reference-data.sql

# 3. The stylesheet built from the theme
docker compose exec -u www-data app bin/cake deploy_styles

# 4. Clear the caches
docker compose exec -u www-data app bin/cake cache clear_all
```

Step 3 is what setup does on a real install. Skip it and every page asks for a
`custom.css` that was never written, a 404 logged to `error.log`. The logo and
favicon need no step: the dataset carries them as media items pointing at the
shipped defaults in `webroot/img/`, as `install_branding_defaults` would create
them.

It takes about two seconds. The import is destructive and repeatable: it clears
the tables it owns and refills them, so running it twice leaves one club rather
than two. It does **not** touch migration bookkeeping, audit or email logs,
feedback reports or staged imports.

There is no need to run `seeds run` first — the dataset already contains
everything the seeds produce.

### Signing in

Every account shares the password **`ReferenceDev2026!`**:

| Email | Who they are |
|---|---|
| `dana.whitfield@example.invalid` | Superuser — sees everything |
| `priya.raman@example.invalid` | Registrar (executive) |
| `marc.doucet@example.invalid` | Club president (executive) |
| `isabelle.roy@example.invalid` | Head coach |
| `lea.thibodeau@example.invalid` | A registered swimmer |
| `pierre.savoie@example.invalid` | A masters swimmer |
| `nadia.leblanc@example.invalid` | An executive with two-factor enabled |

### What is in it

Riverbend Aquatic Club: 35 people, three seasons, 56 registrations, a fortnight
of practices either side of today with attendance, two meets (one finished with
results feeding the records board, one open for entries), payments, expenses and
grants, a store with orders, a public site with pages and news, and both
bilingual catalogues populated.

It is deliberately not uniform, because the screens worth developing against are
the ones that handle exceptions. So it also contains a member awaiting an
e-transfer, one with a sibling rebate, a registration an administrator created, a
cancelled registration, a cancelled practice, a drop-in guest, store orders in
several states, and two unfinished sign-ups — one who never confirmed their
address and one who confirmed it and then abandoned the profile form. Those last
two are what the registration-funnel cards on the users list and the season
overview exist to surface.

### It is always "today"

Every date is stored as an offset from `@base`, set to `CURDATE()` at import.
A season is therefore always in progress, practices always straddle today, and
one meet is always behind you while another is ahead — so the registration wizard
can be walked end to end on a dataset imported at any point in the future. Dates
of birth are relative too, so ages stay put instead of drifting out of their age
groups a year at a time.

### Everything in it is invented

No part of the file comes from a real club. Every address is `@example.invalid`
— a top-level domain RFC 2606 reserves so it can never resolve — and every phone
number is in the 555-01xx range reserved for fiction. This matters, because the
file is imported onto machines that have real SMTP credentials in them: nothing
in it may be capable of reaching a person. For the same reason the email triggers
it contains ship **switched off**. Turn them on deliberately if you are working
on mail:

```bash
docker compose exec -u www-data app bin/cake install_email_trigger_defaults --activate
```

The file contains no API keys or secrets, and never should.

### Keeping it in step

It is data only, so it depends on the schema the migrations produce. A migration
that renames or drops a column will break the import, and a new seed will leave
it missing rows. See `CONTRIBUTING.md` § *Reference data* for when to revisit it.

---

## Creating the First Admin User

CakeDC/Users does not seed an admin account. Create one via the CakePHP shell:

```bash
docker exec -it open-swim-club bin/cake users addUser \
  --username admin \
  --password secret \
  --email admin@example.com \
  --role superuser \
  --active 1
```

Or register through the UI at `http://localhost:8080/users/register`, then promote
the account to superuser directly in the database:

```bash
docker exec -it open-swim-club-db mariadb -u cakephp -p cakephp \
  -e "UPDATE users SET role='superuser', active=1 WHERE username='admin';"
```

---

## Day-to-Day Development

### Start / stop

```bash
docker compose up -d        # start in background
docker compose down         # stop and remove containers (data volume preserved)
docker compose down -v      # stop and DELETE the database volume
```

### Rebuild after Dockerfile changes

```bash
docker compose up --build -d
```

### Run CakePHP CLI commands

All `bin/cake` commands must run inside the app container:

```bash
docker exec open-swim-club bin/cake <command>

# Examples:
docker exec open-swim-club bin/cake cache clear_all
docker exec open-swim-club bin/cake routes
docker exec open-swim-club bin/cake i18n extract
```

### Interactive shell

```bash
docker exec -it open-swim-club bash
```

### View logs

```bash
# Application logs (CakePHP)
tail -f logs/error.log
tail -f logs/debug.log

# Nginx logs
docker exec open-swim-club tail -f /var/log/nginx/error.log
docker exec open-swim-club tail -f /var/log/nginx/access.log

# Email logs (msmtp)
docker exec open-swim-club tail -f /var/log/msmtp.log
```

### Clear caches

```bash
docker exec open-swim-club bin/cake cache clear_all
# Or simply delete the cache directories:
rm -rf tmp/cache/models/* tmp/cache/persistent/* tmp/cache/views/*
```

---

## Testing and Code Quality

Everything below runs against the code as it is. There is no aspirational config here: if a check
is listed, it passes today, and the gate refuses a push that would change that.

```bash
# The whole gate, from the host (not from inside the container)
./bin/check
```

That is also what the pre-push hook runs, and what CI runs as separate jobs. Install the hook once
per clone:

```bash
bin/git-hooks/install     # sets core.hooksPath to bin/git-hooks
git push --no-verify      # skip it deliberately, when you mean to
```

`bin/check` runs in the app container when it is up, and otherwise on this machine if it has PHP
8.5 and a reachable test database (the development machines do). With neither it fails, and so
does the push: a push is not let through unchecked. Run it from the **host** rather than from
inside the container: the coding-standard check needs `git`, which the app image does not carry,
so the script works out the file list here and runs the other checks in the container.

### What the gate runs

| Step | Command | What it catches |
|---|---|---|
| PHP parity | `bin/check-php-parity.sh` | The Dockerfile's PHP and Composer's platform PHP disagreeing |
| Secrets | `bin/check-secrets` | Anything shaped like a key, a token or a password in the last commit (gitleaks, fetched on first use) |
| Coding standard | `composer cs-changed` | Style problems **on the lines you changed** |
| Static analysis | `composer stan` | Undefined methods, impossible types, dead branches |
| Tests | `composer test` | Regressions in the behaviour under test |
| Audits | `composer audit:all` | Broken associations, missing translations, incomplete help |
| Smoke test | `composer smoke` | Any controller action that 5xxs on a GET, and any deprecation |

`composer run-script --list` describes each one.

### PHPUnit

Tests live in `tests/TestCase/` and run against a **MariaDB** database named `cakephp_test`, which
the migrations build on the first run and rebuild whenever they change.

MariaDB rather than SQLite on purpose: the finance services lean on MariaDB's `DATE_FORMAT`,
`TIMEDIFF` and `TIME_TO_SEC`, so a SQLite test database cannot run the code most worth testing.

```bash
# Create it once (the app user needs rights on it)
docker compose exec db mariadb -uroot -p"$DB_ROOT_PASS" \
  -e "CREATE DATABASE IF NOT EXISTS cakephp_test
      CHARACTER SET utf8mb4 COLLATE utf8mb4_uca1400_ai_ci;
      GRANT ALL ON cakephp_test.* TO '$DB_USER'@'%'; FLUSH PRIVILEGES;"

docker compose exec -u www-data app php vendor/bin/phpunit
docker compose exec -u www-data app php vendor/bin/phpunit --filter SeasonFinance
```

Run it as **`www-data`**, as above. `bin/cake` runs as root in this container and php-fpm as
`www-data`; PHPUnit's result cache in `tmp/.phpunit.cache` belongs to whichever user created it, and
a root-owned one leaves every later run warning about `Permission denied`. `bin/check` always uses
`-u www-data`. If you have already tripped over it, `rm -rf tmp/.phpunit.cache` and run it again.

The connection is defined under `Datasources.test` in `config/app_local.php`; every value falls back
to an environment variable (`DB_TEST_NAME`, `DATABASE_TEST_URL`, …) so CI can point it elsewhere.
`config/app_local.example.php` carries the same block for a fresh clone.

The suite is configured strictly in `phpunit.xml.dist`: warnings, notices, risky tests and stray
output all **fail** the run. A suite that tolerates them grows a backlog nobody reads.

**Writing a test.** There are no fixture classes. Insert what the test needs through
`ConnectionManager::get('test')` and clean up in `tearDown()` — see
`tests/TestCase/Service/SeasonFinanceServiceTest.php`. Note PHPUnit 13 wants the
`#[DataProvider('…')]` attribute; the old `@dataProvider` annotation is silently ignored and the
test fails with "too few arguments".

**A test that cannot fail is worth nothing.** Each test here was checked by reintroducing the bug it
was written for and confirming it goes red. Do the same for new ones.

### PHPStan

Level 5, configured in `phpstan.neon`.

```bash
docker compose exec -u www-data app php vendor/bin/phpstan analyse --memory-limit=2G
```

Two things about the config are worth knowing. CakePHP declares its global helpers — `__()`, `h()`,
`__d()` — in `*_global.php` files that the autoloader pulls in at runtime; without naming them under
`scanFiles` PHPStan reports 1,456 "function not found" errors that are nothing of the kind. And the
cache is kept in `tmp/phpstan` rather than `/tmp`, because `bin/cake` runs as root in this container
while php-fpm runs as `www-data`, and whichever creates `/tmp/phpstan` first locks the other out.

Everything that existed on 2026-09-12 is frozen in `phpstan-baseline.neon`. The baseline is a
**ratchet that only turns one way**: new and edited code is checked at level 5, and the ~1,470
findings left in the older code block nothing. Never add to it; when a fix removes entries,
regenerate it and commit the smaller file:

```bash
composer stan-baseline
```

Level 6 would add another ~1,700 findings about missing array type hints — a separate and much
larger job. 21 of the remaining exceptions are deprecated `Cake\I18n\FrozenDate` and `FrozenTime`
aliases, which need sweeping before CakePHP 6.

### PHP CodeSniffer

The ruleset is `phpcs.xml`, which documents its own scope and its two deliberate exclusions. Scope
is `src`, `config` (minus `Migrations`), `tests` and the two first-party plugins — **not**
`templates/`, because a PHP standard reads a view as PHP-that-contains-HTML and produces ~4,000
findings that say nothing about the templates.

```bash
composer cs-changed     # the lines this branch changed — what the gate uses
composer cs-check       # the whole project — informational
```

A full run reports roughly **5,500 findings across 364 files**, nearly all pre-existing house-style
drift. Gating on that would mean fixing 5,500 things or turning the check off, and per-file is
barely better — editing one line of a 3,000-line controller that was never clean hands back 400
findings unrelated to the change. So `bin/cs-changed` filters to the lines in your diff. The backlog
blocks nothing; a line you wrote has to be clean.

**Do not run `phpcbf` across the codebase.** It is a ~640-file diff that buries real work in review.
Run it on a file you are already changing, if at all.

### The audits and the smoke test

Five project-specific audits, each with its own command:

```bash
composer audit:associations   # every association resolves against the schema
composer audit:fields         # every entity field name a template or entity uses is real
composer audit:translations   # strings reachable by __() exist in every locale catalogue
composer audit:help           # every help topic exists in every configured language
composer audit:i18n           # no missing, empty or half-translated catalogue entries
composer smoke                # GET every reachable action as a superuser, report 5xx
                              # and any read of an entity field that does not exist
```

The smoke test is the widest net here — it currently exercises just over 500 actions — but it only
issues **GETs**. Anything reachable only by POST is invisible to it: a fatal in the season wizard's
finalisation step survived it for three days and was found by PHPStan instead. Bear that in mind
when deciding what a new test should cover.

It also **fails on deprecations**, which is why it runs with `--debug`: `deprecationWarning()`
returns early when debug is off, so without that flag a page can render a framework warning into
every response and the run still reports success. That is exactly how a `toList()` on a paginated
set reached production and was found by somebody reading their own screen; turning the flag on found
seven more the same afternoon.

One trap worth repeating, because the audit cannot see it: editing a `.po` file is not enough. The
compiled `.mo` is what the app reads, and `msgfmt` fails hard on a duplicate `msgid` while
`audit:translations` still reports "consistent" — leaving the catalogue silently stale. Always read
the compiler's output:

```bash
docker compose exec app msgfmt --no-hash \
  -o resources/locales/fr/default.mo resources/locales/fr/default.po
docker compose exec -u www-data app bin/cake cache clear_all
```

### Continuous integration

`.github/workflows/ci.yml` runs on pushes and pull requests against `master`, in two jobs: coding
standard plus static analysis, and PHPUnit against a MariaDB service container. The checkout uses
`fetch-depth: 0` because `bin/cs-changed` needs history to diff against. A push is compared with what
was there before it, which on the public copy is the previous release; `bin/check` makes the same
comparison (`bin/cs-changed --since-release`) before anything is pushed.

The previous version of this workflow triggered on branches `4.x`, `4.next` and `5.x`, pinned
`ubuntu-18.04`, and tested PHP 7.4–8.1 against an application requiring 8.5. It had never run once.

---

## Code Generation with Bake

The project uses **custom house bake templates** that generate AdminLTE 4 / Bootstrap 5
admin views, controllers with the `adminUrl()` / `isAdmin` pattern, and models with
WhoDidIt pre-wired. Translated fields (those stored in `content_translations` via
TranslateBehavior) are handled by the `osc_bake` command rather than standard bake,
because they don't exist as columns in the source table.

Custom template files live at `templates/plugin/Bake/` and override the defaults
from the `cakephp/bake` vendor package.

### The `osc_bake` command — recommended entry point

```bash
docker exec open-swim-club bin/cake osc_bake ModelName [--translated-fields=field1,field2:rich,...]
```

**What it does:**

1. Runs `bin/cake bake model ModelName` → `src/Model/Table/` + `src/Model/Entity/`
2. Runs `bin/cake bake controller ModelName` → `src/Controller/`
3. Runs `bin/cake bake template ModelName` → `templates/ModelName/`
4. Moves generated templates to `templates/Admin/ModelName/`
5. Injects `$this->element('translation-row', […])` cards into `add.php`, `edit.php`
   and `<dt>`/`<dd>` rows into `view.php` for each translated field
6. Adds `TranslateBehavior` (with the listed fields) and `WhoDidIt` to the Table class

**Example — a new module with translated name and description:**

```bash
docker exec open-swim-club bin/cake osc_bake CoachRole \
  --translated-fields=name,description:rich
```

After running, clear the ORM metadata cache:

```bash
docker exec open-swim-club bin/cake cache clear_all
```

#### Translated field types

| Type       | Rendered as                        |
|------------|------------------------------------|
| `text`     | Single-line `<input>` (default)    |
| `textarea` | Plain `<textarea>`                 |
| `rich`     | Quill.js rich-text editor          |
| `url`      | `<input type="url">`               |

#### `--no-bake` flag

If you have already baked and only want to re-inject translated fields into
existing templates:

```bash
docker exec open-swim-club bin/cake osc_bake CoachRole \
  --translated-fields=name,description:rich \
  --no-bake
```

### What the custom templates generate

**Controller** (`src/Controller/CoachRolesController.php`):

```php
class CoachRolesController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        if ($this->isAdmin) {
            $this->viewBuilder()->setTemplatePath('Admin/CoachRoles');
        }
    }

    private function adminUrl(string $action, ...$params): string
    {
        $base = $this->isAdmin ? '/admin/coach-roles' : '/coach-roles';
        // …
    }

    public function edit($id = null)
    {
        $coachRole = $this->CoachRoles->find('translations')
            ->where(['CoachRoles.id' => $id])
            ->firstOrFail();
        // …
    }
}
```

Key patterns:
- `initialize()` sets the admin template path based on `$this->isAdmin`
- `adminUrl()` builds absolute paths for redirects that work for both admin and public
- `edit()` and `view()` use `find('translations')` so TranslateBehavior populates `_translations` on the entity
- `add()` and `edit()` capture `created_by` / `modified_by` from the request identity

**Admin index template** (`templates/Admin/CoachRoles/index.php`):
- Bootstrap 5 card wrapping a `table-sm table-hover` table
- First column links to `view`, icon action buttons (`bi-eye`, `bi-pencil`, `bi-trash`)
- `hd()` used on displayed values (handles HTML entities from translated content)
- `<?= $this->element('paging') ?>` for pagination

**Admin add/edit templates**:
- Back button → form → card-per-field layout (one card per translated field group)
- Each translated field rendered by `$this->element('translation-row', […])` — one
  input column per configured locale (e.g. EN / FR)
- Schema fields (dates, booleans, FK selects) go in a Details card, auto-detected
  from the table schema
- `<?= $this->element('rich-text-editor') ?>` included at the bottom

**Admin view template**:
- Action buttons (Edit, Back, Delete) at top-right
- Bootstrap 5 card with `<dl class="row">` for translated fields and schema fields
- Related HasMany / BelongsToMany records rendered as nested Bootstrap 5 tables
- `content_translations` pivot table and system audit fields (created/modified) are
  automatically filtered out

**Table class** (`src/Model/Table/CoachRolesTable.php`):
- `WhoDidIt` behavior added automatically
- `TranslateBehavior` added with the fields you specified

**Entity class** (`src/Model/Entity/CoachRole.php`):
- `'_translations' => true` added to `$_accessible` so `patchEntity()` accepts
  TranslateBehavior data from the form

### Baking individual layers

You can still run standard bake commands — the custom templates apply automatically:

```bash
docker exec open-swim-club bin/cake bake model      CoachRoles
docker exec open-swim-club bin/cake bake controller CoachRoles
docker exec open-swim-club bin/cake bake template   CoachRoles
```

> **Note:** Pass the **plural** model name to `bake controller` and `bake template`
> (e.g. `CoachRoles`, not `CoachRole`) so that `currentModelName` in the template
> resolves to the correct plural form for URL slugs and template paths.

After running standard bake, move the templates manually and run `osc_bake --no-bake`
to inject the translated fields.

### Creating a migration for a new module

Tables for translatable modules should **not** include the translated columns — those
live in `content_translations`. Only include non-translated columns plus system fields:

```php
public function up(): void
{
    $this->table('coach_roles')
        ->addColumn('sort_order',   'integer',  ['default' => 0,    'null' => false])
        ->addColumn('is_active',    'boolean',  ['default' => true, 'null' => false])
        ->addColumn('created_by',   'integer',  ['null' => true])
        ->addColumn('modified_by',  'integer',  ['null' => true])
        ->addColumn('created',      'datetime', ['null' => true])
        ->addColumn('modified',     'datetime', ['null' => true])
        ->create();
}
```

After the migration, run `osc_bake` and it will wire everything up.

### ListHelper

`src/View/Helper/ListHelper.php` renders Bootstrap 5 tables for index and view pages.
It is a drop-in replacement for the WetKit list helper that was removed.

```php
// index.php
$fields = [
    'name'       => ['label' => __('Name'),   'hd' => true],   // hd() for translated fields
    'is_active'  => ['label' => __('Active'), 'bool' => true],
    'season.name'=> ['label' => __('Season'), 'hd' => true],   // dot-notation for associations
];
echo $this->List->index('coach_roles', $fields, $coachRoles, [
    'paginator'   => true,
    'adminPrefix' => true,      // builds /admin/coach-roles/view/… URLs
    'linkField'   => 'name',    // make the name column a link to view
]);

// view.php — related records panel
echo $this->List->relatedPanel('Swimmers', $swimmerFields, $coach->swimmers, [
    'adminPrefix' => true,
]);
```

Field definition options:

| Key    | Type   | Effect                                              |
|--------|--------|-----------------------------------------------------|
| `label`| string | Column header text                                  |
| `hd`   | bool   | Use `hd()` instead of `h()` (for translated fields)|
| `bool` | bool   | Render as Yes / No                                  |

---

## Internationalization (TranslateBehavior)

Translated content is stored in the `content_translations` table (EAV format:
`locale` / `model` / `foreign_key` / `field` / `content`). All 28+ Table classes
have TranslateBehavior wired with `translationTable => 'content_translations'`.

### How it works in practice

**Reading (public templates):** Just use `$entity->name` — TranslateBehavior serves
the value for the current locale automatically based on `I18n::getLocale()`.

**Forms (admin add/edit templates):** Use the `translation-row` element:

```php
<?= $this->element('translation-row', [
    'entity'   => $coachRole,
    'field'    => 'name',
    'label'    => __('Name'),
    'type'     => 'text',       // text | textarea | rich | url
    'required' => true,
    'maxlength' => 150,
]) ?>
```

This renders one input per configured locale (e.g. EN / FR), named
`_translations[en][name]` / `_translations[fr][name]`.

**Reading in forms:** `$entity->translation('en')->name ?? ''`

**Controller — loading for edit:** Always use `find('translations')`:

```php
$coachRole = $this->CoachRoles->find('translations')
    ->where(['CoachRoles.id' => $id])
    ->firstOrFail();
```

**Find lists:** Use `valueField: 'name'` (not `name_en`):

```php
$this->CoachRoles->find('list', valueField: 'name')->all();
```

### Configuring active locales

Locales are stored as JSON in `site_settings.locales` (e.g. `["en","fr"]`).
`AppController` reads this and passes `$configuredLocales` to all views, which
the `translation-row` element uses to render one column per locale.

---

## Database Migrations

Migrations live in `config/Migrations/` and are managed with
[CakePHP Migrations](https://book.cakephp.org/migrations/3/en/index.html)
(a Phinx wrapper).

### Create a migration

```bash
docker exec open-swim-club bin/cake bake migration <MigrationName>
# Example:
docker exec open-swim-club bin/cake bake migration AddStatusToCoachRoles
```

### Run / rollback

```bash
docker exec open-swim-club bin/cake migrations migrate          # run all pending
docker exec open-swim-club bin/cake migrations rollback         # roll back last batch
docker exec open-swim-club bin/cake migrations status           # show status
```

### Important: no `hasColumn()` in BaseMigration

`BaseMigration` does not have a `hasColumn()` method. To check whether a column
exists before adding or dropping it:

```php
$exists = $this->fetchRow("
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'my_table'
      AND COLUMN_NAME  = 'my_column'
    LIMIT 1
");
if (!$exists) {
    $this->table('my_table')->addColumn(…)->update();
}
```

---

## CakeDC/Users Authentication

Authentication and user management are provided by
[CakeDC/Users](https://github.com/CakeDC/users).

### Plugin loading

In `src/Application.php`:

```php
$this->addPlugin(\CakeDC\Users\Plugin::class);
Configure::write('Users.config', ['users']);   // loads config/users.php
```

### Configuration files

| File                    | Purpose                                               |
|-------------------------|-------------------------------------------------------|
| `config/users.php`      | Plugin-level settings (social login, redirects)       |
| `config/permissions.php`| RBAC rules — what roles/actions are publicly accessible |

### Permissions

`config/permissions.php` defines which actions bypass authentication. By default:

- All CakeDC/Users auth actions (login, register, password reset, etc.) are public.
- The home page (`Pages::display`) is public.
- All other actions require a logged-in user of any role.

The identity object (available in controllers as `$this->request->getAttribute('identity')`)
is set by AppController. In views it is available as `$identity` (object — use
`$identity->get('field')`). `$isSuperuser` (bool) is also set by AppController.

### User routes

| URL                              | Action                        |
|----------------------------------|-------------------------------|
| `/users/login`                   | Login form                    |
| `/users/logout`                  | Logout                        |
| `/users/register`                | Self-registration             |
| `/users/profile`                 | Edit own profile              |
| `/users/change-password`         | Change password               |
| `/users/request-reset-password`  | Request a password-reset link |

### WhoDidIt behavior

`src/Model/Behavior/WhoDidItBehavior.php` stamps `created_by` and `modified_by` on
every save using `Configure::read('GlobalAuth.id')`, which AppController sets on
each request. Add it to any Table class:

```php
$this->addBehavior('WhoDidIt');   // NOT 'WetKit.WhoDidIt' — that plugin was removed
```

> **Note:** `created_by` and `modified_by` columns are integer FKs to `users.id`
> (not UUID) — the app uses integer PKs.

---

## Two-factor authentication (TOTP)

TOTP (an authenticator app — Google Authenticator, 1Password, and the like) is **mandatory for
everyone who can reach the admin area** — superusers and the club's current executives
(`App\Auth\Staff`) — and **opt-in for members**. `App\Auth\TwoFactorRequirement` decides who
is challenged; the CakeDC/Users plugin provides the QR-code enrolment and the code-entry screen.

**Environment switch.** It is **on in production and off everywhere else**, because development
regularly loads a dump of the production database — which carries the real admins' verified
secrets, so with 2FA on, dev would demand a code from an app the developer does not have.

```php
// config/users.php
'OneTimePasswordAuthenticator.login' => filter_var(
    env('TWO_FACTOR_AUTH', env('APP_ENV') === 'prod'),  // prod: on; dev/test: off
    FILTER_VALIDATE_BOOLEAN,
),
```

- The **test suite forces it on** (`tests/bootstrap.php` sets `TWO_FACTOR_AUTH=1`) so the flow is
  covered regardless of `APP_ENV`.
- To try it in **development**, set `TWO_FACTOR_AUTH=1` in your environment.

**What deploying it does.** On their next sign-in, every superuser and executive who has not yet
enrolled is walked through scanning a QR code and entering one code — they cannot reach admin
functions until they have. Members are unaffected unless they turn it on from their profile.
A one-time sign-in link asks for the code as well: it stands in for the password only.
Have an authenticator app ready before you deploy.

**Recovery.** If someone loses their authenticator device:

- A **superuser** can reset any account's 2FA from *Admin → Users* (or the reset control on a
  profile). A member can turn their own off the same way. Either asks for the password, and the code
  if there is one, first.
- A **locked-out sole superuser** — no one above them to reset it — uses the command line, which
  already has full access to the server:

  ```bash
  docker exec open-swim-club bin/cake reset_two_factor <username-or-email>
  ```

  This clears the secret so the account enrols again at the next sign-in. It never reveals a code
  and grants nothing that shell access did not already carry.

The dependencies (`robthree/twofactorauth`, `endroid/qr-code`) are in `composer.json`, so a
production image build installs them automatically.

---

## Email (msmtp)

The container uses **msmtp** as a `sendmail`-compatible relay. PHP's `mail()`
function (and CakePHP's `MailTransport`) hand off to msmtp, which forwards the
message to your configured SMTP server over TLS.

### How it works

1. `docker/msmtprc.template` is a template with `${VARIABLE}` placeholders.
2. `docker/entrypoint.sh` runs `envsubst` at container startup to produce
   `/etc/msmtprc` with real credentials.
3. PHP's `sendmail_path` points to `/usr/bin/msmtp`, so `mail()` uses msmtp
   transparently.

### CakePHP email config

`config/app_local.php` configures CakePHP to use PHP's native `mail()` (which goes
through msmtp):

```php
'EmailTransport' => [
    'default' => ['className' => \Cake\Mailer\Transport\MailTransport::class],
],
'Email' => [
    'default' => [
        'transport' => 'default',
        'from'      => [env('SMTP_FROM') => env('SMTP_FROM')],
    ],
],
```

### Choosing an SMTP provider

For a production club application, use a transactional email service rather than
routing through a personal inbox (Gmail, iCloud, etc. rewrite the `From` header or
enforce SPF/DKIM anti-spoofing).

| Service | Free tier | Notes |
|---|---|---|
| **SendGrid** | 100 emails/day | Most widely used |
| **Mailgun** | 1,000 emails/month | Developer-friendly API |
| **Brevo** (formerly Sendinblue) | 300 emails/day | No credit card required |
| **Postmark** | Paid only | Best deliverability |

All expose a standard SMTP relay endpoint — just update the `SMTP_*` env vars:

```env
SMTP_HOST=smtp.sendgrid.net
SMTP_PORT=587
SMTP_USER=apikey
SMTP_PASS=your-api-key-here
SMTP_FROM=noreply@yourclub.com
```

### Testing email in development

```bash
docker exec open-swim-club tail -f /var/log/msmtp.log
```

To use a local mail catcher (e.g. [Mailpit](https://github.com/axllent/mailpit)):

```env
SMTP_HOST=mailpit
SMTP_PORT=1025
SMTP_USER=
SMTP_PASS=
```

and disable TLS auth in `docker/msmtprc.template`:

```
auth    off
tls     off
```

---

## AI assistance (optional)

Open Swim Club works without AI, and a new installation calls nothing. A superuser can connect a
model under *Admin → Site → AI assistance*; from then on, the screens that offer help **propose**
text and a person reviews and saves it. Nothing a model writes is saved, sent or published on its
own. The design, and what each phase adds, is in [`Docs/ai-assistance.md`](Docs/ai-assistance.md).

- **Providers.** Anthropic (Claude), or any OpenAI-compatible endpoint: OpenAI, OpenRouter, or a
  model the club runs itself (Ollama, vLLM). Up to three connections, and each kind of task
  (translation, reading documents, writing aids, the assistant) picks one or stays off.
- **Keys** are entered on that screen and stored encrypted in `site_settings`, like the Stripe and
  SMTP credentials. There is no environment variable for them, so deployment files do not change.
- **Costs.** Providers charge per token. Open Swim Club keeps no budget of its own: **set a
  spending limit on the API key in the provider's console**. Every call, failures included, is in
  the run log beside the settings.
- **What is sent** is fixed by each task, never by what is on the screen. Translation sends the
  fields being translated and the glossary terms they contain; no task sends member data unless
  the assistant is explicitly allowed to.
- **Translation** (available now): every form with translation rows gains *Translate empty fields*,
  a per-field *Translate*, and *Update French to match this change* after an edit. The club's own
  terms live in *Admin → Site → Translation glossary*, and the reference data ships a starter set.
- **Meet documents** (with *Reading documents* connected): the meet wizard reads the meet's PDF or
  Word document and fills step 1 from it, each value shown with the words it came from, then offers
  sessions, events, entry limits and fees on their steps. The host's events file wins where both
  say something. Scanned PDFs need a model that reads images; `poppler-utils` is in the image.
- **Group emails** (with *Reading documents* connected): when Send is pressed, the model lists what
  the email announces, code matches each activity to the calendar, and an event that is missing
  needs one decision (create it from the email, or dismiss it) before the email goes. Without AI,
  the same screen still checks the dates the email spells out. Emails already sent are read too,
  by *Read sent emails*, or by `bin/cake campaign_event_scan` from a scheduled task of your own
  (the image runs no scheduler), and what they announced
  that the calendar lacks waits under *Email → Announced but not in the calendar*.
- **New seasons** (with *Reading documents* connected): starting from an earlier season, describe
  how the new one differs and a model changes the copy, with each change listed before the wizard
  opens. It is sent the season's set-up and the names of the club's groups, pools and fee types,
  never the executives, coaches or members. Step 3 reads a pool's lane-rental schedule into
  practices, and the season manager's practices tab reads a closure notice into proposed
  cancellations.
- **Holidays** (no AI needed): the practices tab proposes cancelling the practices on each statutory
  holiday of the club's province, taken from the *Base Location* site setting.
- **For developers**, two commands draft French from a machine whose database has translation
  connected. `bin/cake ai_translate_catalogue fr` drafts the interface strings `i18n_gaps` reports
  missing into the catalogue, marked `#, fuzzy`; `bin/cake ai_translate_help <topic>` drafts a help
  topic's `fr.md`. A fuzzy entry fails `i18n_gaps` until someone reviews it, so no draft ships unread.

The in-app help explains it for the people using it: `ai-assistance` (always shown) and
`translating-with-ai` (shown once translation is connected). The test suite never reaches a
provider: `App\Service\Ai\Provider\FixtureProvider` replays recorded answers.

---

## CSS Overrides

The public layout (`templates/layout/default.php`) uses Bootstrap 5. The admin
layout (`templates/layout/settings.php`) uses AdminLTE 4.

CSS custom properties for the public theme are in `webroot/css/site.css`. Club-specific
overrides are deployed to `webroot/css/custom.css` from the database via
**Admin › Theme › Styles**.

> **Rule:** Never edit `webroot/css/site.css` directly for per-club overrides.
> Use the Admin › Theme › Styles interface, which stores CSS in the `site_styles`
> table and writes it to `custom.css`.

---

## Production Deployment

### What lives inside vs. outside the container

**Inside the container image** — rebuilt and replaced every time you push a new image:
- All application code: `src/`, `templates/`, `config/`, `vendor/`, `bin/`
- Static web assets: `webroot/` (except uploaded files)
- Server config: Nginx, PHP-FPM, Supervisor, msmtp template

**Outside the container on TrueNAS datasets** — persistent, never affected by a redeploy:

| Dataset                      | Contains                          |
|------------------------------|-----------------------------------|
| `<pool>/apps/open-swim-club/db`        | MariaDB data files                |
| `<pool>/apps/open-swim-club/logs`      | CakePHP log files                 |
| `<pool>/apps/open-swim-club/tmp`       | CakePHP cache, backups saved before a restore or reset |
| `<pool>/apps/open-swim-club/files`     | User-uploaded files (`webroot/files`) |
| `<pool>/apps/open-swim-club/media`     | Logo, favicon and CMS media (`webroot/media`) |
| `<pool>/apps/open-swim-club/feedback_uploads` | Feedback screenshots (`feedback_uploads/`) |

When you deploy a new image, the database, uploads, media, screenshots, logs, and cache are completely
untouched — the new container picks them up automatically via volume mounts.

> **Note:** If a code update includes new database migrations, run them after the
> container restarts:
> ```bash
> docker exec open-swim-club bin/cake migrations migrate
> ```

---

In `prod` mode the image is fully self-contained:
- `composer install --no-dev --optimize-autoloader` runs at **build time**.
- OPcache is enabled via `docker/php-prod.ini`.
- PHP errors are logged to `logs/error.log`, not displayed to users.

### Releasing an image

**Tagging is the release.** Pushing a tag to the Gitea server that hosts the repository runs
`.gitea/workflows/release.yaml`, which builds the production image and pushes it to a container
registry. There is nothing to build by hand and nothing to push.

Where it pushes is set on the repository, not in the workflow: under **Settings → Actions**, the
variables `REGISTRY` (the registry host), `REGISTRY_USER`, `IMAGE` (the full image name without a
tag, e.g. `<registry>/<owner>/open-swim-club`) and `CI_IMAGE` (the test image's, e.g.
`<registry>/<owner>/open-swim-club-ci`), and the secret `REGISTRY_TOKEN` (a token that may write
packages). A workflow missing any of them stops at its first step and names it.

```bash
bin/check                 # the pre-push hook runs it anyway; better to hear about it first
git push origin master
git tag -a 1.6.5 -m "..."
git push origin 1.6.5     # this is the release
```

The workflow accepts `1.6.5` or `v1.6.5`, strips a leading `v`, and produces:

```
<registry>/<owner>/open-swim-club:1.6.5
```

It passes the same string to the build as `APP_VERSION`, which is why the version a crash report
names and the tag you can roll back to cannot drift apart. That is worth automating: the repository
is not inside the image, so `APP_VERSION` is the only thing in there that knows which build it is,
and a release that forgets it turns every later crash report into archaeology through the exception
text.

There is no moving `latest` tag, deliberately. Production pins a version, so what is running is
named rather than implied, and a rollback is a one-word edit to the Compose file.

**Watch it** under Actions on the repository in Gitea. A failed build pushes nothing, so a tag whose
workflow went red has produced no image and the previous version is still the newest one there.

**The test job does not build a PHP.** It runs inside the CI image (`CI_IMAGE`), which is `--target ci` from this
repository's own `Dockerfile`: the same base image, the same `docker-php-ext-install` line, and so
the same extensions as the image that ships. `.gitea/workflows/ci-image.yaml` builds and publishes
it as:

```
<registry>/<owner>/open-swim-club-ci:latest
```

It rebuilds whenever the `Dockerfile` changes, and can be run on demand from Actions in Gitea.
**Run it once before the next release.** The test job pulls that image, and until the workflow has
run at least once there is nothing to pull.

That arrangement replaced installing a PHP inside every test run, which cost two releases. 1.6.9
tested against an extension list that had drifted from the Dockerfile's. 1.6.10 then hung for an
hour when the drift was closed by hand: the package it pulled could not satisfy its own
dependencies, the package database was left broken, and the repair step stopped to ask a
confirmation question that no CI job can answer.

**Building one by hand** should not be necessary, but it is the thing to reach for when the workflow
itself is what is broken:

```bash
VERSION=$(git describe --tags --exact-match)   # refuses when HEAD is not on a tag
docker build --build-arg APP_VERSION="$VERSION" -t <registry>/<owner>/open-swim-club:"$VERSION" .
docker push <registry>/<owner>/open-swim-club:"$VERSION"
```

Images are **not** published to Docker Hub. They were until September 2026; anything still pointing
at a `docker.io` repository for this application is out of date.

### Published images

Every release is published as a public image on the GitHub Container Registry:

```
ghcr.io/colddiver/open-swim-club:<version>
```

It is built on GitHub from the files of that release (`.github/workflows/image.yml`), started once
to prove it runs, then pushed. Use it unless you build your own; TrueNAS needs no registry
credentials for it. Versions are listed on the repository's *Packages* page.

### Pointing the deployment at a release

Point the deployment at the version just released: the `image:` line of the TrueNAS app
(`deploy/truenas-custom-app.yaml`), or `IMAGE` in `.env` for `docker-compose.prod.yml`:

```yaml
image: ghcr.io/colddiver/open-swim-club:1.6.5
```

Pin the version rather than a moving tag. What is running should be named, not implied, and the
previous release stays in the registry under its own tag for exactly as long as you might want it
back.

### The test payment at every start

Each container start makes one Stripe payment in **test mode**, exactly as a member's payment is
made, then refunds it (`bin/cake stripe_probe`, started by supervisord). It is what notices that
Stripe has stopped accepting what the site sends, after a stripe-php or API-version change, which
the read-only connection check cannot see. A failure files a *Payment* report in Feedback and
shows on **Site Settings → Payments → Test payment**, where it can also be run by hand.

- **Turn it on** by saving a test-mode secret key (`sk_test_…`, or a restricted `rk_test_…` with
  PaymentIntents and Refunds write) from the same Stripe account in the *Test-payment key* field.
  Without one it does nothing. The field refuses anything but a test key, and the live fields warn
  when a test key is saved on a production site (`APP_ENV=prod`).
- **It waits for the site.** The probe polls `http://127.0.0.1/` through nginx and starts only when
  it answers without a server error, after the entrypoint's migrations; up to three minutes.
- **It leaves nothing behind.** The result is kept in the cache (`tmp/cache/stripe/`), not the
  database. Its intent and refund carry `metadata.osc_probe`, and the webhook acknowledges and
  ignores events about them, as it does any event from the other mode. Do not register a test-mode
  webhook endpoint at the production URL `/payments/webhook`: it would be signed with a secret the
  site does not hold. Test mode has an address of its own, below.
- The same run checks whether Stripe payments have been recorded over the last day with no webhook
  event verified since, the signature of a signing secret that no longer matches, and reports it.

### Test meets, and a site on test keys

A **test meet** rehearses a meet's whole entry workflow on a site taking real payments: its card
payments go to Stripe's test mode and are kept out of every money figure, and when the rehearsal is
done *Make this the real meet* keeps its setup and drops what the rehearsal made. Its payments use
the test-payment key above with a **test-payment publishable key** (`pk_test_…`), and Stripe tells
the site about them at a second address, **`/payments/webhook/sandbox`**, signed with a secret of
its own (`stripe_test_webhook_secret`). *Site Settings → Payments → Sandbox webhook* registers that
endpoint in test mode and stores its secret. The address acts only on test meets' checkouts and
payments: Stripe sends every test-mode event of the account to every test-mode endpoint, so it also
hears the probe and any copy of the site on the same account, and acknowledges those without
acting.

A site whose own keys are test keys is a sandbox altogether: every payment on it is make-believe
and shows in the finances as a real one would, and the admin header says so. Test meets there use
those keys and the ordinary webhook, and the sandbox address is not needed.

---

### Deploying on TrueNAS Scale

TrueNAS Scale 25.10 supports Docker Compose via the **Custom App** option
(Apps → Discover Apps → Custom App). It accepts a Compose YAML directly in the UI.

#### Step 1 — Create TrueNAS datasets

In TrueNAS, create datasets for all persistent data before deploying.
Replace `<pool>` with your actual pool name (e.g. `data`):

| Dataset path                      | Mounted at in container         |
|-----------------------------------|---------------------------------|
| `<pool>/apps/open-swim-club/db`             | `/var/lib/mysql` (MariaDB data) |
| `<pool>/apps/open-swim-club/logs`           | `/var/www/html/logs`            |
| `<pool>/apps/open-swim-club/tmp`            | `/var/www/html/tmp`             |
| `<pool>/apps/open-swim-club/files`          | `/var/www/html/webroot/files` (member, product, meet and practice uploads) |
| `<pool>/apps/open-swim-club/media`          | `/var/www/html/webroot/media` (logo, favicon, CMS media) |
| `<pool>/apps/open-swim-club/feedback_uploads` | `/var/www/html/feedback_uploads` (feedback screenshots; outside webroot on purpose) |

#### Step 2 — Add registry credentials to TrueNAS

If the images live in a private registry (a Gitea server's own container registry, for
instance), TrueNAS needs credentials to pull.

In TrueNAS: Apps → Configuration → Image Registries → Add Registry:

| Field    | Value                                          |
|----------|------------------------------------------------|
| Registry | `https://<registry>`                           |
| Username | your Gitea username                            |
| Password | a Gitea access token with `read:package` scope |

Generate the token under your Gitea profile → Settings → Applications. A token rather than the
account password: it can be scoped to reading packages and revoked on its own.

#### Step 3 — Prepare the Compose file

> **TrueNAS note:** TrueNAS does not support custom network definitions in its
> Compose implementation. Do not include a `networks:` section — TrueNAS places
> all containers in the same app on a shared default network automatically, so
> containers can still reach each other by container name.

Generate a security salt before filling in the YAML:
```bash
openssl rand -hex 32
```

Use [`deploy/truenas-custom-app.yaml`](deploy/truenas-custom-app.yaml), replacing every
`<PLACEHOLDER>` value. It is kept in step with the application, so take it from the release you
deploy rather than from an older copy. `<HOST_PORT>` is the port your reverse proxy forwards to
(the examples below use `9999`).

> **Note:** `DB_PASS` and `MARIADB_PASSWORD` must be identical.

Any other Docker host uses [`docker-compose.prod.yml`](docker-compose.prod.yml) instead, with its
values in a `.env` file beside it (`.env.example` lists them, including `IMAGE`, `HTTP_PORT` and
`DATA_DIR` for production).

#### Step 4 — Deploy in TrueNAS

1. Go to **Apps → Discover Apps**
2. Click **Custom App** → select **Install via YAML**
3. Give the app a name: `open-swim-club`
4. Paste the completed YAML and click **Save** — TrueNAS pulls both images and starts the containers

#### Step 5 — Run migrations (first deploy only)

Once the containers are running, open the TrueNAS app shell or SSH into TrueNAS and run:

```bash
docker exec open-swim-club bin/cake migrations migrate
docker exec open-swim-club bin/cake migrations migrate --plugin CakeDC/Users
```

The setup wizard at `http://<truenas-ip>/setup` will then guide you through
creating the first admin user and configuring site settings. It asks for the site's public address,
which the links in emails are built on. The wizard opens only while the site has no account. After a
*Reset Site* it also asks for a code: the superuser who reset the site goes straight on, and anybody
else reads it from `tmp/setup-code` on the server.

The image checks itself once a minute (`HEALTHCHECK` in the `Dockerfile`): Docker and TrueNAS show the
container as unhealthy when nginx, PHP and the database do not answer together. The first start is given
ten minutes, for the migrations.

#### Putting it behind Nginx Proxy Manager

The container speaks plain HTTP on port 80 and expects a reverse proxy in front of it to
terminate TLS. The reference deployment uses [Nginx Proxy Manager](https://nginxproxymanager.com/)
(NPM) on the same TrueNAS host; any proxy will do, but the settings below are what the
application assumes.

**Proxy host settings** (NPM › Hosts › Proxy Hosts › your host):

| Tab       | Setting                 | Value                                              |
|-----------|-------------------------|----------------------------------------------------|
| Details   | Scheme / Forward Host   | `http` / the TrueNAS IP, port `9999` (the `ports:` mapping above) |
| Details   | Block Common Exploits   | on                                                 |
| Details   | Websockets Support      | off (not used)                                     |
| SSL       | SSL Certificate         | a Let's Encrypt certificate for your domain        |
| SSL       | Force SSL               | **on** — every `http://` request is redirected to `https://` |
| SSL       | HTTP/2 Support          | on                                                 |
| SSL       | HSTS Enabled            | **on** — browsers remember to use HTTPS only        |

Force SSL and HSTS matter because the application sets its cookies with the `Secure`
flag when `APP_ENV` is `prod`: a browser will not send them over plain HTTP, so a site
reachable on `http://` without the redirect would appear to forget everyone's sign-in.
HSTS is deliberately *not* set by the container — the proxy is the only thing that knows
whether TLS is really in front of it, so the header lives there. The other security
headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
`Permissions-Policy`) are set by the container's own nginx and need nothing at the proxy.

**What the application relies on from the proxy:**

- `X-Forwarded-For` must carry the visitor's address. NPM does this by default; the
  contact-form and sign-in rate limits key on it, and read it from the *end* of the header
  so a visitor cannot forge their way out of a bucket. If you ever put a second proxy or
  a CDN in front of NPM, raise `PROXY_HOPS` in `src/Service/RequestThrottle.php`.
- Nobody should reach the container's port except the proxy: whoever does writes that header
  themselves. From the internet it is not believed, and `TRUSTED_PROXIES` names the proxy so that it
  is not believed from your own network either. Do not forward the port on the router.
- `X-Forwarded-Proto: https`, also sent by default, so the HTTPS check passes. Absolute
  URLs in emails (password resets, sign-in links, order confirmations) are built from the
  **Full base URL** site setting (Admin › Site settings), which must hold the public address,
  e.g. `https://www.club.example.org` — behind a proxy the container cannot work it out by itself.
- `APP_ENV` must be exactly `prod` (not `production`) for the `Secure` cookie flags,
  OPcache and the production error handling to switch on.

**Content-Security-Policy** is sent as *report only*: browsers refuse nothing, and say what they would
have refused, which the site logs as `[CSP]` in `logs/error.log`, once a day each. When the log has been
quiet for a few weeks, rename the header in `docker/nginx.conf` to enforce it.

**Optional, at the proxy:** NPM's *Advanced* tab accepts raw nginx directives per host,
which is the cheapest place for a request-rate limit on `/login`, `/users/`,
`/contact/submit` and `/feedback` — the flood never reaches PHP. The application has
its own throttles on those paths, so this is defence in depth rather than a requirement.

#### Updating to a new version

```bash
# On your dev machine — tag it. The image builds itself; see "Releasing an image".
git tag -a 1.6.6 -m "..." && git push origin 1.6.6

# On TrueNAS — point the Custom App at the new version tag and redeploy, or from a shell:
docker pull <registry>/<owner>/open-swim-club:1.6.6
docker compose -f /path/to/docker-compose.prod.yml up -d
```

Migrations run themselves: the entrypoint applies them on every start in `prod`. Run
`docker exec open-swim-club bin/cake migrations migrate` by hand only to re-check, or after a start that
reported one failing.

To roll back, point the Compose file at the previous version tag and redeploy. Every release stays
in the registry under its own tag, which is the reason there is no moving `latest`.

#### Pre-go-live checklist

- [ ] Generated a new random `SECURITY_SALT` (never reuse the dev salt)
- [ ] Set strong unique passwords for `DB_PASS` and `DB_ROOT_PASS`
- [ ] Confirmed SMTP credentials deliver mail
- [ ] Created all four TrueNAS datasets before deploying
- [ ] Ran all migrations after first deploy
- [ ] Completed the setup wizard at `/setup`

---

## Upgrading Runtime Components

The runtime is pinned to explicit versions on purpose — nothing floats to `latest` in
production. Each component is pinned in a specific place:

| Component | Pinned in | Current |
|-----------|-----------|---------|
| PHP       | `Dockerfile` (`FROM php:X.Y-fpm`) **and** `composer.json` (`config.platform.php`) | 8.5 |
| CakePHP   | `composer.json` (`cakephp/cakephp`) + `composer.lock`                            | 5.3 |
| MariaDB   | `docker-compose.yml`, `docker-compose.prod.yml` and `deploy/truenas-custom-app.yaml` (`image: mariadb:X.Y`) | 11.4 |
| App image | `IMAGE` in `.env` (`docker-compose.prod.yml`), or the `image:` line of the TrueNAS app | —    |

Dev and prod build from the **same `Dockerfile`**, so they always run the same PHP and
the same baked-in dependencies. That means an upgrade is a deliberate edit to the pins
below, followed by a rebuild — not something that happens on its own.

### Upgrading PHP

PHP is declared in **two** places that must always agree: the `Dockerfile` base image
(what dev and prod actually run) and `composer.json` → `config.platform.php` (the PHP
version Composer resolves `composer.lock` against). If they drift, the prod image build
would `composer install` a lockfile resolved for the wrong PHP. `bin/check-php-parity.sh`
enforces this: it is the first step of `bin/check`, so the pre-push hook refuses a push on
any mismatch. You can run it on its own too.

To upgrade (example: 8.5 → 8.6):

```bash
# 1. Bump the base image in the Dockerfile
#      FROM php:8.5-fpm   ->   FROM php:8.6-fpm

# 2. Bump the Composer platform pin (updates composer.json + composer.lock hash)
docker compose exec app composer config platform.php 8.6.0
docker compose exec app composer update --lock

# 3. Rebuild the dev container so dev actually runs the new PHP
docker compose up -d --build app

# 4. Re-resolve dependencies against the new PHP and run the test suite
docker compose exec app composer update
docker compose exec app vendor/bin/phpunit

# 5. Confirm dev/prod PHP parity
./bin/check-php-parity.sh          # -> "PHP version parity OK (8.6)"
```

Commit `Dockerfile`, `composer.json`, and `composer.lock` **together**, then build,
push, and deploy a new image (see [Upgrading the container image](#upgrading-the-container-image)).
If a dependency doesn't support the new PHP yet, `composer update` (step 4) surfaces it
before anything reaches production.

### Upgrading CakePHP & Composer dependencies

CakePHP and every backend library are Composer dependencies pinned in `composer.json`
and locked in `composer.lock`. You can see the currently installed versions any time at
**Admin → System Info** (`/admin/system`). Because `vendor/` bakes into the image at
build time, a dependency bump only reaches production once you build and deploy a new
image (see [Upgrading the container image](#upgrading-the-container-image)).

`cakephp/cakephp` is pinned to a minor line (`5.3.*`), so how you upgrade depends on how
far you're moving.

**Patch update within the pinned line** (e.g. 5.3.6 → 5.3.7 — no `composer.json` change):

```bash
docker compose exec app composer update cakephp/cakephp --with-all-dependencies
docker compose exec app composer test
```

**Moving to a new minor** (e.g. 5.3 → 5.4):

1. Widen the constraint in `composer.json`: `"cakephp/cakephp": "5.3.*"` → `"5.4.*"`.
2. Update CakePHP together with its sibling packages:
   ```bash
   docker compose exec app composer update "cakephp/*" --with-all-dependencies
   ```
3. Skim the [CakePHP release notes](https://github.com/cakephp/cakephp/releases) for
   that version, then verify:
   ```bash
   docker compose exec app composer test          # PHPUnit
   docker compose exec app composer cs-check       # coding standard
   docker compose exec app bin/cake migrations migrate   # if the update ships migrations
   docker compose exec app bin/cake cache clear_all
   ```

**Major upgrade** (e.g. 5.x → 6.0) — plan for code changes, do it on a branch:

1. **Check the ecosystem first.** Every plugin this app relies on must have a release
   compatible with the target major: `cakedc/users`, `cakedc/auth`,
   `cakephp/migrations`, `cakephp/bake`, `cakephp/debug_kit`, `friendsofcake/cakepdf`.
   If any lags, wait.
2. Bump the constraints in `composer.json` (`"^6.0"` for CakePHP, and the matching new
   majors for the plugins above), then `composer update` and resolve conflicts.
3. Apply the automated migration fixes with the official upgrade tool
   (`composer require --dev cakephp/upgrade`), which runs Rector-based rules — see the
   **CakePHP X.0 Migration Guide** for the exact invocation and the manual steps it
   can't automate.
4. Fix remaining deprecations by hand, then run `composer test` and `composer cs-check`
   until green.
5. Pay special attention to the **custom Bake templates** (`templates/plugin/Bake/`) and
   any framework-internal overrides — those are the most likely to break across a major.

After any dependency change, commit `composer.json` and `composer.lock` **together**,
build/push/deploy a new image, then confirm the new versions at **Admin → System Info**.

### Upgrading MariaDB

> ⚠️ The database **data directory** lives in a volume (`db_data` in dev,
> `/mnt/<pool>/apps/open-swim-club/db` on TrueNAS) and is **not** recreated when you change the
> image tag. A version change is an in-place upgrade of the data files — **back up
> first, move one minor/major version at a time, and never downgrade in place.**

**1. Back up before touching anything.** Use Admin → Database → Backup in the app, or dump directly:

```bash
# Dev — dump all databases from the running db container
docker compose exec db sh -c 'mariadb-dump -u root -p"$MARIADB_ROOT_PASSWORD" --all-databases' > backup-before-upgrade.sql
# Confirm it is non-empty before proceeding
```

**2. Bump the image pin in BOTH compose files** (`docker-compose.yml` for dev,
`docker-compose.prod.yml` for prod), e.g. `image: mariadb:11.4` → `image: mariadb:11.8`.

**3. Recreate the DB container on the existing data volume:**

```bash
docker compose up -d db          # dev
```

**4. Run the data-dictionary/system-table upgrade** (idempotent — safe to run every time):

```bash
docker compose exec db sh -c 'mariadb-upgrade -u root -p"$MARIADB_ROOT_PASSWORD"'
```

**5. Verify and smoke-test:**

```bash
docker compose exec db sh -c 'mariadb -u root -p"$MARIADB_ROOT_PASSWORD" -e "SELECT VERSION();"'
```

**6. Repeat on prod:** bump the pin in `docker-compose.prod.yml`, redeploy, then run
`mariadb-upgrade` inside the `open-swim-club-db` container.

Notes:
- **Never downgrade** in place — MariaDB data files are not backward-compatible. To roll
  back, restore the pre-upgrade dump into the older image.
- Don't skip major versions; upgrade sequentially (e.g. 11.4 → 11.8 → 12.x).
- The db healthcheck (`healthcheck.sh --connect --innodb_initialized`) holds the app
  container's `depends_on` until the database is ready again after the restart.

### Upgrading the container image

The app image bakes in `vendor/` at **build time** — the `Dockerfile` runs
`composer install --no-dev --optimize-autoloader`. So PHP and dependency changes only
reach production when you **build → push → pull → switch tag**; a plain container
restart changes nothing.

Use an **immutable version tag** per release (not just `:latest`) so the target host
pulls the exact image you built and rollbacks are trivial:

```bash
# On dev — after committing composer.lock / Dockerfile changes
docker build -t <user>/open-swim-club:0.0.64 .
docker push <user>/open-swim-club:0.0.64

# On TrueNAS — pull it, then point the Custom App at tag 0.0.64 and redeploy
docker pull <user>/open-swim-club:0.0.64
```

Database migrations run **automatically on container start in prod** (the entrypoint
runs `bin/cake migrations migrate`), so a redeploy applies any new migrations. To roll
back the app, switch the Custom App back to the previous image tag; if a migration must
also be reversed, do it manually (see [Database Migrations](#database-migrations)).

---

## Troubleshooting

### Containers fail to start

```bash
docker compose logs app    # app container logs
docker compose logs db     # MariaDB logs
```

### White page / 500 error

1. Check CakePHP logs: `tail -f logs/error.log`
2. Check Nginx error log: `docker exec open-swim-club tail -f /var/log/nginx/error.log`
3. Verify `tmp/` and `logs/` are writable:
   ```bash
   docker exec open-swim-club chmod -R 777 /var/www/html/tmp /var/www/html/logs
   ```

### Database connection refused

- Ensure the `db` container is healthy before the app starts (`depends_on` handles
  ordering but not readiness). Wait a few seconds and retry, or use a healthcheck.
- Verify `DB_HOST=open-swim-club-db` (the container name, not `localhost`).

### Composer install fails

```bash
docker exec open-swim-club composer install --working-dir=/var/www/html
```

### Migrations fail with "Table already exists"

Check the migration status and mark already-applied migrations as done:

```bash
docker exec open-swim-club bin/cake migrations status
docker exec open-swim-club bin/cake migrations markMigrated <version>
```

### "Unknown column" error after a migration

Bake caches ORM metadata. Clear it after any schema change:

```bash
docker exec open-swim-club bin/cake cache clear_all
```

### msmtp not sending email

1. Check the log: `docker exec open-swim-club cat /var/log/msmtp.log`
2. Verify `/etc/msmtprc` was generated correctly:
   ```bash
   docker exec open-swim-club cat /etc/msmtprc
   ```
3. Confirm `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, and `SMTP_PASS` in `.env` are
   correct.

### Translated fields missing after bake

1. Ensure you ran `osc_bake --translated-fields=…` (not plain `bake all`)
2. Check that the Table class has `addBehavior('Translate', …)` with the correct fields
3. Clear the ORM cache: `docker exec open-swim-club bin/cake cache clear_all`
4. Verify the entity has `'_translations' => true` in `$_accessible`

---

## Contributing

Contributions are welcome. [`CONTRIBUTING.md`](CONTRIBUTING.md) has the project's layout,
commands, the checks a change must pass and the conventions that are easy to get wrong.

## License

Copyright © Étienne Beaulé.

Open Swim Club is free software: you can redistribute it and/or modify it under the terms of the
GNU General Public License as published by the Free Software Foundation, either version 2 of the
License, or (at your option) any later version. It is distributed in the hope that it will be
useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
FOR A PARTICULAR PURPOSE. See [`LICENSE`](LICENSE) for the full text.

Third-party code keeps its own license: the Composer dependencies, and the vendored copies of
the Monaco editor in `webroot/`, the libraries in `webroot/lib/` (AdminLTE among them), and Proffer in
`plugins/Proffer/`.
