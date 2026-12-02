#!/bin/sh
set -e
cd /var/www/html

# Dépendances : no-op si à jour ; quelques tentatives si le réseau est capricieux.
if ! composer install --no-interaction --prefer-dist --no-progress --no-scripts -q; then
    for i in 1 2 3; do
        echo "[entrypoint] composer install a échoué, nouvel essai ($i/3)..."
        sleep 5
        composer install --no-interaction --prefer-dist --no-progress --no-scripts -q && break
    done
fi

echo "[entrypoint] attente de MySQL..."
until php -r 'try { new PDO("mysql:host=" . getenv("DB_HOST") . ";port=3306", getenv("DB_USER"), getenv("DB_PASSWORD")); } catch (Exception $e) { exit(1); }' 2>/dev/null; do
    sleep 2
done

# Cache reconstruit à chaque démarrage (routes EasyAdmin, code monté en volume)
rm -rf "var/cache/${APP_ENV:-dev}"
php bin/console cache:warmup -q
# Assets des bundles (EasyAdmin) : public/bundles n'est pas versionné
php bin/console assets:install public -q

echo "[entrypoint] base de données et migrations..."
php bin/console doctrine:database:create --if-not-exists --no-interaction -q
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

if [ "${LOAD_DEMO_DATA:-1}" = "1" ]; then
    php bin/console app:demo:load --if-empty
fi

mkdir -p var && chown -R www-data:www-data var
echo "[entrypoint] prêt : http://localhost:${APP_PORT:-8080}"
exec "$@"
