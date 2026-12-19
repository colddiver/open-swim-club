# Three stages, one list of extensions.
#
#   base  the OS packages, the PHP extensions and Composer
#   ci    base, plus what a CI runner needs to drive it -- no application
#   app   base, plus the application; this is what ships, and it stays last so a plain
#         `docker build .` still produces it
#
# The split exists because the test job used to build its own PHP from third-party packages on
# every run, and that PHP was not this one. The lists drifted, and closing the gap by hand cost
# two releases: 1.6.9 tested without gd or zip, and 1.6.10 deadlocked for an hour on an apt
# prompt. Now CI runs on `--target ci` and there is nothing left to keep in step.
FROM php:8.5.14-fpm-trixie AS base

# Install system dependencies for PHP extensions + NGINX + Supervisor + msmtp
#
# `gettext`, not `gettext-base`. The base package is `envsubst` alone, which the entrypoint uses
# for /etc/msmtprc -- but not `msgfmt`, and this application's French catalogue is a compiled .mo
# that CakePHP reads in preference to the .po beside it. So the one command CONTRIBUTING.md gives for
# changing a translation, `msgfmt --no-hash`, was not in the image the instruction is carried out
# in. `gettext` depends on `gettext-base`, so envsubst is still here.
#
# `poppler-utils` gives `pdftotext`, `pdfinfo` and `pdftoppm`, with which the meet wizard reads a
# meet document's text, or renders a scanned one's pages for a model to transcribe
# (MeetDocumentText). Without it the wizard says the document cannot be read on this server.
RUN apt-get update && apt-get install -y \
    nginx \
    supervisor \
    unzip \
    git \
    libicu-dev \
    libxml2-dev \
    libonig-dev \
    libzip-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libwebp-dev \
    msmtp \
    msmtp-mta \
    gettext \
    poppler-utils \
    nano \
    && rm -rf /var/lib/apt/lists/* \
    && rm -rf /etc/msmtprc

# Install required PHP extensions for CakePHP
# Note: opcache is statically compiled into PHP 8.5 — configured via php-prod.ini
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install \
        gd \
        intl \
        mbstring \
        pdo \
        pdo_mysql \
        simplexml \
        zip

# Install Composer (from official image)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Composer's own settings. The cache lives at a fixed path so the mount below can
# claim it, and parallelism is cut from the default 12: GitHub builds its zipballs
# on demand and answers a dozen at once with 504s, which is what a failed build
# here looks like. Superuser is the norm inside an image.
ENV COMPOSER_CACHE_DIR=/tmp/composer-cache \
    COMPOSER_MAX_PARALLEL_HTTP=6 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_ALLOW_SUPERUSER=1

# ── The image CI tests in ────────────────────────────────────────────────────────
#
# Everything above this line and nothing below it: the same PHP, built the same way, with the
# same extensions the application runs on, and no application in it.
#
# Deliberately NOT carrying docker/php-prod.ini. That file sets error_reporting to
# `E_ALL & ~E_DEPRECATED` and display_errors to Off, which would silently blind the deprecation
# gate the suite leans on -- the gate would still run, still pass, and still see nothing.
#
# Deliberately NOT setting APP_ENV either. config/users.php reads it, and the value 'prod' turns
# on secure cookies, which integration tests cannot satisfy over plain http.
#
# The consequence of carrying no ini at all is that PHP's compiled defaults apply, and
# memory_limit is 128M. setup-php used to set it to -1, so anything that quietly depended on a
# generous limit inherited one without asking: PHPStan crashed on the first release built this
# way. phpunit.xml.dist sets its own limit, and `composer stan` now passes --memory-limit. A
# command that needs more than 128M has to say so, which is the honest arrangement.
FROM base AS ci

# For the runner, not for the suite: actions/checkout and the other JavaScript actions need a
# node binary inside the job container, and the official PHP images carry none.
RUN apt-get update && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
CMD ["php", "-v"]

# ── The image that ships ─────────────────────────────────────────────────────────
FROM base AS app

# Accept APP_ENV at build time (default prod)
ARG APP_ENV=prod
ENV APP_ENV=${APP_ENV}

# The release this image is. Pass the same string the image is tagged with:
#   docker build --build-arg APP_VERSION=1.4.9 -t you/open-swim-club:1.4.9 -t you/open-swim-club:latest .
# Crash reports record it, so a report names the build it came from instead of nothing. The
# repository itself is not in the image, so there is nothing else here to read a version from.
ARG APP_VERSION=
ENV APP_VERSION=${APP_VERSION}

# Bake in production PHP settings (dev overrides via volume mount in docker-compose.yml)
COPY docker/php-prod.ini /usr/local/etc/php/conf.d/zz-custom.ini

# How many requests are answered at once
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-osc.conf

# Dependencies before the application code, so this layer is keyed on the lock file
# alone. Copying the code first — as this did — meant every edit to a template
# invalidated the install and re-downloaded all 42 packages from GitHub, so each
# build re-entered the same lottery. Now a code change reuses the vendor layer and
# fetches nothing.
COPY composer.json composer.lock /var/www/html/

# The download cache is a mount rather than a layer, so the retries below resume from
# whatever earlier attempts fetched — a run that dies on package 30 of 42 does not
# start over — and it carries into later builds, while ~100MB of zips stay out of the
# image. Note that `docker build --no-cache` empties it, which turns any build after a
# lock change back into a full download. Scripts are skipped deliberately: post-install-cmd is
# Installer::postInstall, which writes config/app_local.php and fixes permissions —
# the entrypoint generates that file from the environment at every start, and the
# permissions are set explicitly further down. The autoloader waits for the code.
RUN --mount=type=cache,id=osc-composer,target=/tmp/composer-cache \
    if [ "$APP_ENV" = "prod" ]; then \
      installed=0; \
      for attempt in 1 2 3; do \
        if composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
             --working-dir=/var/www/html; then \
          installed=1; break; \
        fi; \
        echo "composer install failed (attempt ${attempt}/3), retrying in 15s"; \
        sleep 15; \
      done; \
      [ "$installed" = 1 ] || { echo "composer install failed after 3 attempts"; exit 1; }; \
    fi

# Copy application code
COPY . /var/www/html

# Autoloader last: an optimized classmap has to see src/ and plugins/, which only
# exist as of the copy above.
RUN if [ "$APP_ENV" = "prod" ]; then \
      composer dump-autoload --no-dev --optimize --working-dir=/var/www/html; \
    fi

# Copy entrypoint AFTER code so it cannot be overwritten
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Writable CakePHP directories.
#
# Created here rather than copied, because they are not in the build context to copy. Git tracks
# nothing under tmp/ or logs/, and .dockerignore drops the contents of both -- so a clean checkout
# has neither directory and the chown below had nothing to act on. It worked on a developer's
# machine only by accident: the directories exist there, so COPY made the (empty) entries even
# though everything inside them was correctly ignored. The first build from a clean checkout was
# the Gitea runner's, and it failed on the first try.
#
# The same set the entrypoint makes at startup, for the same reasons; making them here means the
# image is correct before it ever runs.
RUN mkdir -p \
        /var/www/html/tmp/cache/models \
        /var/www/html/tmp/cache/persistent \
        /var/www/html/tmp/cache/views \
        /var/www/html/tmp/sessions \
        /var/www/html/tmp/backups \
        /var/www/html/logs \
    && chown -R www-data:www-data \
        /var/www/html/tmp \
        /var/www/html/logs \
        /var/www/html/webroot/media \
        /var/www/html/webroot/css \
    && chmod -R 775 \
        /var/www/html/tmp \
        /var/www/html/logs \
        /var/www/html/webroot/media \
        /var/www/html/webroot/css

# Copy NGINX config
COPY docker/nginx.conf /etc/nginx/nginx.conf

# Copy Supervisor config
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# Copy msmtp template
COPY docker/msmtprc.template /etc/msmtprc.template

EXPOSE 80

# Whether nginx, PHP and the database answer together. The first start migrates before it serves.
HEALTHCHECK --interval=60s --timeout=10s --start-period=10m --retries=3 \
    CMD curl -fsS -o /dev/null http://127.0.0.1/ || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-n"]
