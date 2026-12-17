#!/bin/sh
set -e

sh /var/www/html/docker/check-secrets.sh

# ── config/app_local.php ─────────────────────────────────────────────────────
#
# Generated here, at container start, and git-ignored — so no secret can be committed into it.
#
# The heredoc is **quoted** ('PHP'), which means the shell substitutes nothing: what lands on disk
# is the literal `env(...)` calls below, read by PHP at request time from the container's
# environment. It used to be an unquoted heredoc that interpolated the values themselves, and that
# is worse in two ways.
#
# It wrote the credentials into a file. The environment already holds them and cannot avoid it;
# a second copy on disk, inside the web root's parent, is a second place to leak from and a second
# thing to remember when rotating.
#
# And it made every value the shell's problem *and* PHP's. `'port' => ${SMTP_PORT:-587},` looks
# fine until SMTP_PORT is set-but-empty, at which point it emits `'port' => ,` and the whole site
# answers 500 with a parse error in a generated file nobody thinks to read — a long way from "you
# forgot an environment variable". Nothing below can produce invalid PHP, whatever the values are.
#
# Note `env('SMTP_PORT') ?: 587` rather than `env('SMTP_PORT', 587)`: the shell's `:-` treats an
# empty value as absent, and this keeps that behaviour rather than casting '' to port 0.
cat > /var/www/html/config/app_local.php <<'PHP'
<?php
/*
 * GENERATED at container start by docker/entrypoint.sh. Do not edit — the next restart overwrites
 * it, and it is git-ignored so an edit could not be shared anyway. To change what is in it, edit
 * the entrypoint; to change a *value*, set the environment variable and make sure the compose file
 * passes it through, because that is all `env()` can see.
 */

use function Cake\Core\env;

return [
    'debug' => filter_var(env('DEBUG', false), FILTER_VALIDATE_BOOLEAN),

    'Security' => [
        'salt' => env('SECURITY_SALT'),
    ],

    'Datasources' => [
        'default' => [
            'host' => env('DB_HOST', 'localhost'),
            'username' => env('DB_USER'),
            'password' => env('DB_PASS'),
            'database' => env('DB_NAME'),
        ],
        // The suite's connection. README and app_local.example.php describe it as living here,
        // and it did — until this script rewrote the file at the next container start and the
        // block vanished with it, taking bin/check down with "no database key defined". Same
        // server and credentials as the app by default; CI points it elsewhere through the
        // DB_TEST_* / DATABASE_TEST_URL variables, exactly as the example file allows.
        'test' => [
            'host' => env('DB_TEST_HOST', env('DB_HOST', 'localhost')),
            'username' => env('DB_TEST_USER', env('DB_USER')),
            'password' => env('DB_TEST_PASS', env('DB_PASS')),
            'database' => env('DB_TEST_NAME', 'cakephp_test'),
            'url' => env('DATABASE_TEST_URL', null),
        ],
    ],

    'EmailTransport' => [
        'default' => [
            'className' => \Cake\Mailer\Transport\SmtpTransport::class,
            'host' => env('SMTP_HOST'),
            'port' => (int)(env('SMTP_PORT') ?: 587),
            'username' => env('SMTP_USER'),
            'password' => env('SMTP_PASS'),
            'tls' => true,
        ],
    ],

    'Email' => [
        'default' => [
            'transport' => 'default',
            'from' => [env('SMTP_FROM') => env('SMTP_FROM')],
        ],
    ],
];
PHP

# Generate msmtp config from template
envsubst < /etc/msmtprc.template > /etc/msmtprc
chown root:www-data /etc/msmtprc
chmod 640 /etc/msmtprc

# Create msmtp log writable by www-data
touch /var/log/msmtp.log
chown www-data:www-data /var/log/msmtp.log

# Ensure the log directory and everything in it is writable by the web user.
#
# This named two files and left the rest, which was not enough: `debug.log` is created on first
# use, so whichever process got there first owned it, and a root-owned log file silently stops
# the web app logging at all -- no error, no warning, just nothing written from that moment on.
# The whole directory is claimed now, and FileLog carries a 0666 mask (see config/app.php) so a
# file a root-run command creates later stays writable anyway.
mkdir -p /var/www/html/logs
touch /var/www/html/logs/error.log /var/www/html/logs/cli-error.log \
      /var/www/html/logs/debug.log /var/www/html/logs/cli-debug.log
chown -R www-data:www-data /var/www/html/logs
chmod 775 /var/www/html/logs
find /var/www/html/logs -type f -name '*.log*' -exec chmod 664 {} +

# Owner and mode of an upload tree, changing only what is wrong. A blanket `chown -R`/`chmod` gives
# every file a new inode change time at each start, even when nothing differs, and the server's
# daily integrity check (a ZFS diff of the data volumes) then sees every upload as changed: a
# restart looked like hundreds of files rewritten, which hides a real change on the same day.
# Usage: fix_tree <dir> <dir mode> [<file mode>]  (no file mode: files keep theirs)
fix_tree() {
    find "$1" \( ! -user www-data -o ! -group www-data \) -exec chown -h www-data:www-data {} +
    find "$1" -type d ! -perm "$2" -exec chmod "$2" {} +
    if [ -n "${3:-}" ]; then
        find "$1" -type f ! -perm "$3" -exec chmod "$3" {} +
    fi
}

# Ensure upload directories exist and are writable (matters when named volumes are mounted)
mkdir -p /var/www/html/webroot/media/img /var/www/html/webroot/media/files /var/www/html/webroot/files
# Dirs: 775 (nginx needs execute to traverse), files: 664 (nginx needs read to serve)
fix_tree /var/www/html/webroot/media 775 664
fix_tree /var/www/html/webroot/files 775 664

# The Feedback plugin's screenshot store, deliberately outside webroot: a screenshot is a picture
# of whatever the reporter had on screen, and a file under webroot is served without the
# application ever being asked. Reports/screenshot serves these instead, applying the same access
# rule as the report they belong to.
#
# Created here rather than shipped in the image, because it has to be owned by the web user and a
# directory in the image would not be. Missing it is not fatal -- ScreenshotStore::healthy() fails
# closed and the form simply stops offering to attach a picture -- which is exactly the kind of
# silent absence nobody reports, so it is worth two lines here.
mkdir -p /var/www/html/feedback_uploads
find /var/www/html/feedback_uploads \( ! -user www-data -o ! -group www-data \) -exec chown -h www-data:www-data {} +
[ "$(stat -c %a /var/www/html/feedback_uploads)" = 750 ] || chmod 750 /var/www/html/feedback_uploads

# tmp/ is not carried in the image any more -- it held 150 MB of development leavings, so
# .dockerignore drops all of it -- and in production it is a mounted volume that may arrive empty.
# This has to happen before the first bin/cake below, which caches as it goes. CakePHP's file cache
# creates its own subdirectories on demand; these are the ones written by code that does not.
mkdir -p /var/www/html/tmp/cache/models /var/www/html/tmp/cache/persistent \
         /var/www/html/tmp/cache/views /var/www/html/tmp/sessions /var/www/html/tmp/backups
chown -R www-data:www-data /var/www/html/tmp
chmod -R 775 /var/www/html/tmp

# ── Running bin/cake without leaving root-owned files behind ─────────────────
#
# php-fpm serves as www-data. Anything this script runs as root that writes into tmp/cache leaves
# files www-data cannot then rewrite, and the failure is nasty out of all proportion to its cause:
# PHP prints a warning ahead of the response, so a JSON endpoint returns HTML with a warning glued
# to the front, and what a user sees is a red "Search failed" on the attendance panel hours later.
#
# The chown at the foot of this file has always been the backstop. `cake` is the fix: every command
# below runs *as www-data in the first place*, so there is nothing to clean up. Ad-hoc runs after
# startup -- `docker compose exec app bin/cake ...`, which is how migrations usually get run for a
# hotfix -- do not pass through this script at all, which is why config/app.php also sets a 0666
# mask on every file cache. Three layers, because this one has bitten twice.
cake() {
    runuser -u www-data -- bin/cake "$@"
}

# Run database migrations automatically on startup (prod only)
if [ "${APP_ENV}" = "prod" ]; then
    echo "[entrypoint] Running database migrations..."

    cake migrations migrate --no-lock

    # Plugin migrations are a separate scope: `migrations migrate` covers config/Migrations and
    # nothing else, so without these lines a deploy ships the Feedback code and none of its tables.
    # They share the app's migration log, so each is a no-op once applied.
    #
    # HereGeocoding's `locations` came in with the app's schema baseline, so its migrations find
    # their work done and only record themselves as applied; they create the table only on a
    # database that lacks it.
    #
    # Non-fatal: the Feedback plugin degrades to a log file when its tables are absent, which is a
    # far better outcome than a container that will not start; and `locations` is already there.
    echo "[entrypoint] Running Feedback plugin migrations..."
    cake migrations migrate -p Feedback --no-lock \
        || echo "[entrypoint] Feedback migrations failed — run manually: bin/cake migrations migrate -p Feedback"
    echo "[entrypoint] Running HereGeocoding plugin migrations..."
    cake migrations migrate -p HereGeocoding --no-lock \
        || echo "[entrypoint] HereGeocoding migrations failed — run manually: bin/cake migrations migrate -p HereGeocoding"

    echo "[entrypoint] Migrations complete."

    # Install email-trigger defaults (no seeder exists for email_triggers). Creates missing
    # templates and triggers, each switched to the state the command defaults it to.
    #
    # It does NOT touch a trigger that already exists, and that is load-bearing: this runs on every
    # container start, so while --activate also reconciled installed rows, every deploy overwrote
    # what an administrator had chosen in the admin screen. One trigger defaults to off, so that one
    # came back off after every release and looked like somebody else keeping switching it off.
    # `--reset-activation` is the flag that reconciles, and it is deliberately not used here.
    echo "[entrypoint] Installing email-trigger defaults..."
    cake install_email_trigger_defaults --activate \
        || echo "[entrypoint] Could not install email-trigger defaults — run manually: bin/cake install_email_trigger_defaults --activate"

    # Give /about and /contact a CMS page to be edited through, if they have none yet. Creates
    # only what is missing and never touches a page that exists -- the club's own writing is not
    # something a deploy may reconcile.
    echo "[entrypoint] Installing fixed public pages..."
    cake install_fixed_pages \
        || echo "[entrypoint] Could not install fixed pages — run manually: bin/cake install_fixed_pages"

    # Install default branding (logo + favicon) media items (idempotent; no-ops
    # once present or before reference data is seeded).
    echo "[entrypoint] Installing branding defaults..."
    cake install_branding_defaults \
        || echo "[entrypoint] Could not install branding defaults — run manually: bin/cake install_branding_defaults"

    cake cache clear_all
    echo "[entrypoint] Caches cleared."
else
    echo "[entrypoint] Skipping migrations in ${APP_ENV} environment — run manually with: bin/cake migrations migrate"
    cake cache clear_all
    echo "[entrypoint] Caches cleared."
fi

# Deploy custom CSS from database into webroot/css/custom.css
echo "[entrypoint] Deploying custom CSS..."
cake deploy_styles \
    || echo "[entrypoint] Could not deploy custom CSS — deploy manually via Admin › Theme › Styles."
# Ensure www-data can overwrite custom.css when re-deploying via the web UI
chown www-data:www-data /var/www/html/webroot/css/custom.css 2>/dev/null || true

# Backstop. The commands above now run as www-data, so this should find nothing to do -- but a
# named volume mounted over tmp/ arrives owned by root, and so does anything a previous image left
# behind, and the cost of being wrong here is a site that half-works in a way nobody can diagnose.
chown -R www-data:www-data /var/www/html/tmp
chmod 775 /var/www/html/tmp

exec "$@"
