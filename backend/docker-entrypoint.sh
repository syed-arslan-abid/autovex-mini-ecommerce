#!/bin/sh
set -e

# Use Docker-specific env when running in a container (bind mount would otherwise
# bring in the host .env with DB_HOST=127.0.0.1).
if [ -f /.dockerenv ]; then
  cp .env.docker .env
fi

if [ -f bootstrap/cache/config.php ]; then
  php artisan config:clear --quiet
fi

composer install --no-interaction --prefer-dist --quiet

php artisan migrate --force --no-interaction
php artisan db:seed --force --no-interaction

exec php artisan serve --host=0.0.0.0 --port=8000
