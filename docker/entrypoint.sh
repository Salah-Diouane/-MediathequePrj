#!/bin/sh
set -e
cd /var/www/html

if [ ! -f vendor/autoload_runtime.php ]; then
    echo "[entrypoint] composer install..."
    composer install --no-interaction --prefer-dist --no-progress
fi

echo "[entrypoint] attente de MySQL..."
until php -r 'try { new PDO("mysql:host=" . getenv("DB_HOST") . ";port=3306", getenv("DB_USER"), getenv("DB_PASSWORD")); } catch (Exception $e) { exit(1); }' 2>/dev/null; do
    sleep 2
done

if [ -f bin/console ] && php bin/console list doctrine >/dev/null 2>&1; then
    php bin/console doctrine:database:create --if-not-exists --no-interaction
    if [ -d migrations ] && ls migrations/*.php >/dev/null 2>&1; then
        php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    fi
    if [ "${LOAD_DEMO_DATA:-1}" = "1" ] && php bin/console list app 2>/dev/null | grep -q "app:demo:load"; then
        php bin/console app:demo:load --if-empty
    fi
fi

# Cache reconstruit à chaque démarrage (routes EasyAdmin, code monté en volume)
rm -rf var/cache/${APP_ENV:-dev}
php bin/console cache:warmup -q || true

mkdir -p var && chown -R www-data:www-data var || true
exec "$@"
