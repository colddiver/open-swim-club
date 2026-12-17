#!/bin/sh
# Refuses the example values of .env.example and the README on a live site: they are published, and long
# enough to be accepted as real ones, so anybody could sign a session with them.
[ "${APP_ENV}" = "prod" ] || exit 0

for name in SECURITY_SALT APP_ENCRYPTION_KEY; do
    eval "value=\${$name:-}"
    case "$value" in
        generate_a_*|change_me*|changeme*|'<'*'>')
            echo "[entrypoint] $name still has the example's value. Put one of your own in its place:" >&2
            echo "[entrypoint]   php -r \"echo bin2hex(random_bytes(32)), PHP_EOL;\"" >&2
            echo "[entrypoint] On a site that already holds secrets, read README, \"Rotating the secrets key\", first." >&2
            exit 1
            ;;
    esac
done
