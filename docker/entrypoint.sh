#!/bin/sh
# Entrypoint pentru containerele app / queue / scheduler.
# - generează (o singură dată) APP_KEY dacă lipsește și îl păstrează în volumul storage
# - așteaptă baza de date
# - rulează migrările doar unde RUN_MIGRATIONS=true (serviciul app)
set -e

cd /var/www/html
rm -f /tmp/app-ready

KEY_FILE=storage/app/.app_key
if [ -z "$APP_KEY" ]; then
    if [ ! -s "$KEY_FILE" ]; then
        if [ "${GENERATE_APP_KEY:-false}" = "true" ]; then
            echo "[entrypoint] APP_KEY lipsește: generez o cheie nouă în $KEY_FILE"
            php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE"
            chmod 600 "$KEY_FILE"
        else
            echo "[entrypoint] aștept APP_KEY generat de serviciul app..."
            i=0
            while [ ! -s "$KEY_FILE" ] && [ $i -lt 120 ]; do sleep 1; i=$((i + 1)); done
        fi
    fi
    if [ -s "$KEY_FILE" ]; then
        APP_KEY="$(cat "$KEY_FILE")"
        export APP_KEY
    fi
fi

if [ -z "$APP_KEY" ]; then
    echo "[entrypoint] EROARE: APP_KEY nu este setat." >&2
    exit 1
fi

if [ "${DB_CONNECTION:-sqlite}" != "sqlite" ]; then
    echo "[entrypoint] aștept baza de date ${DB_HOST}:${DB_PORT}..."
    i=0
    until php -r '$p = (int) getenv("DB_PORT") ?: (getenv("DB_CONNECTION") === "pgsql" ? 5432 : 3306); exit(@fsockopen(getenv("DB_HOST"), $p) ? 0 : 1);'; do
        i=$((i + 1))
        if [ $i -ge 60 ]; then
            echo "[entrypoint] EROARE: baza de date nu răspunde." >&2
            exit 1
        fi
        sleep 2
    done
elif [ -n "$DB_DATABASE" ] && [ ! -f "$DB_DATABASE" ]; then
    touch "$DB_DATABASE"
fi

if [ "${APP_ENV:-production}" = "production" ]; then
    php artisan optimize --no-interaction >/dev/null
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
    php artisan app:ensure-admin --no-interaction
fi

touch /tmp/app-ready
exec "$@"
