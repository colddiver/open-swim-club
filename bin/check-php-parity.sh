#!/usr/bin/env bash
#
# check-php-parity.sh — fail if the PHP version dev & prod run (the Dockerfile
# base image) drifts from the PHP version Composer resolves dependencies against
# (composer.json > config.platform.php).
#
# Why this matters: dev and prod build from the SAME Dockerfile, so they run the
# same PHP by construction. The real failure mode is composer.lock being resolved
# for a different PHP than the image runs — e.g. someone bumps `FROM php:8.6-fpm`
# but leaves the platform pin at 8.5, so `composer install` in the prod image
# build resolves/validates against the wrong version. This check keeps the two
# declarations locked together.
#
# Usage:  ./bin/check-php-parity.sh            (from repo root)
# Exit:   0 = match, 1 = mismatch, 2 = usage/parse error.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DOCKERFILE="$ROOT/Dockerfile"
COMPOSER_JSON="$ROOT/composer.json"

for f in "$DOCKERFILE" "$COMPOSER_JSON"; do
  [ -f "$f" ] || { echo "ERROR: not found: $f" >&2; exit 2; }
done

# --- 1) PHP major.minor from the Dockerfile base image (FROM php:X.Y-fpm) ------
dockerfile_php="$(grep -iE '^[[:space:]]*FROM[[:space:]]+php:' "$DOCKERFILE" \
  | head -1 | sed -E 's/.*php:([0-9]+\.[0-9]+).*/\1/')"

# --- 2) PHP version from composer.json config.platform.php --------------------
# Prefer a real JSON parser (jq, then python3); both are standard on CI runners.
if command -v jq >/dev/null 2>&1; then
  composer_php_full="$(jq -r '.config.platform.php // empty' "$COMPOSER_JSON")"
elif command -v python3 >/dev/null 2>&1; then
  composer_php_full="$(python3 -c 'import json,sys; d=json.load(open(sys.argv[1])); print(d.get("config",{}).get("platform",{}).get("php",""))' "$COMPOSER_JSON")"
else
  echo "ERROR: need jq or python3 to parse composer.json" >&2
  exit 2
fi
composer_php="$(printf '%s' "$composer_php_full" | sed -E 's/^([0-9]+\.[0-9]+).*/\1/')"

# --- 3) Validate + compare ----------------------------------------------------
fail=0
if [ -z "$dockerfile_php" ]; then
  echo "ERROR: could not read 'FROM php:X.Y-...' from Dockerfile" >&2; fail=1
fi
if [ -z "$composer_php_full" ]; then
  echo "ERROR: composer.json has no config.platform.php pin — add one (e.g. \"8.5.0\")." >&2
  echo "       Run: composer config platform.php 8.5.0 && composer update --lock" >&2
  fail=1
fi
[ "$fail" -eq 0 ] || exit 1

echo "Dockerfile base PHP : $dockerfile_php  (dev & prod runtime)"
echo "composer platform   : $composer_php_full  -> $composer_php  (dependency resolution)"

if [ "$dockerfile_php" != "$composer_php" ]; then
  cat >&2 <<EOF

✗ PHP version MISMATCH
    Dockerfile runs PHP $dockerfile_php but Composer resolves against $composer_php.
    dev/prod would run a different PHP than composer.lock was built for.

  To fix, move BOTH together (see the PHP upgrade steps in the docs/PR):
    1. Dockerfile:     FROM php:${composer_php}-fpm   ->   FROM php:<new>-fpm
    2. composer.json:  config.platform.php            ->   "<new>.0"
    3. composer update --lock   (or a full composer update to re-resolve)
EOF
  exit 1
fi

echo "✓ PHP version parity OK ($dockerfile_php)"
