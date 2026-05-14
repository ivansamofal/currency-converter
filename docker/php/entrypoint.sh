#!/bin/sh
set -e

# ── Helpers ───────────────────────────────────────────────────────────────────
log()  { printf '\033[0;32m[init]\033[0m %s\n' "$*"; }
warn() { printf '\033[0;33m[init]\033[0m %s\n' "$*"; }
err()  { printf '\033[0;31m[init]\033[0m %s\n' "$*" >&2; }

# ── 1. Composer install ───────────────────────────────────────────────────────
log "Running composer install..."

COMPOSER_FLAGS="--prefer-dist --no-progress --no-interaction"
if [ "${APP_ENV:-dev}" = "prod" ]; then
    COMPOSER_FLAGS="$COMPOSER_FLAGS --no-dev --optimize-autoloader"
fi

# shellcheck disable=SC2086
composer install $COMPOSER_FLAGS

# ── 2. Wait for MySQL server (no DB specified — works before DB is created) ───
log "Waiting for MySQL server..."
RETRIES=30
until php -r "
    \$url  = parse_url(getenv('DATABASE_URL') ?: '');
    \$host = \$url['host'] ?? 'db';
    \$port = \$url['port'] ?? 3306;
    \$user = urldecode(\$url['user'] ?? 'app');
    \$pass = urldecode(\$url['pass'] ?? '');
    try {
        new PDO(
            'mysql:host=' . \$host . ';port=' . \$port,
            \$user,
            \$pass,
            [PDO::ATTR_TIMEOUT => 3]
        );
        exit(0);
    } catch (PDOException \$e) { exit(1); }
" 2>/dev/null; do
    RETRIES=$((RETRIES - 1))
    if [ "$RETRIES" -le 0 ]; then
        err "MySQL server did not become reachable after 30 attempts. Aborting."
        exit 1
    fi
    warn "  Not ready — retrying in 2 s ($RETRIES attempts left)..."
    sleep 2
done
log "MySQL server is up."

# ── 3. Database setup + migrations ───────────────────────────────────────────
# Skipped in the messenger_worker container (SKIP_DB_INIT=1) because that
# container depends_on php:service_healthy, meaning migrations have already
# run by the time the worker starts.
if [ "${SKIP_DB_INIT:-0}" != "1" ]; then
    log "Ensuring database exists..."
    php bin/console doctrine:database:create --if-not-exists --no-interaction

    log "Running migrations..."
    php bin/console doctrine:migrations:migrate --no-interaction
else
    log "Skipping DB init (SKIP_DB_INIT=1)."
fi

# ── 4. Cache warmup ───────────────────────────────────────────────────────────
log "Warming up Symfony cache..."
php bin/console cache:warmup

# ── 5. Hand off to the container's CMD ───────────────────────────────────────
log "Init complete — starting: $*"
exec "$@"
