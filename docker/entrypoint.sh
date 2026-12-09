#!/bin/sh
# Prépare le projet au premier démarrage, puis lance la commande demandée.
set -e

# Le service vite attend que le service app ait installé les dépendances.
if [ -n "$ATTENDRE_INSTALLATION" ]; then
    until [ -f vendor/autoload.php ] && [ -f node_modules/.package-lock.json ] && grep -q '^APP_KEY=base64:' .env 2>/dev/null; do
        sleep 2
    done
    exec "$@"
fi

if [ ! -f .env ]; then
    cp .env.example .env
fi

if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --no-interaction
fi

if [ ! -d node_modules ]; then
    npm install
fi

exec "$@"
