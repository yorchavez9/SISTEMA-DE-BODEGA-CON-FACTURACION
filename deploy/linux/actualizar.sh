#!/usr/bin/env bash
# Instala una versión nueva. Ejecútalo desde la carpeta del sistema con el usuario del servidor web.
set -euo pipefail

php artisan down --retry=60
trap 'php artisan up' EXIT

git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build
php artisan migrate --force
php artisan seguridad:sincronizar
php artisan optimize
# Los procesos de la cola terminan su envío actual y supervisor los vuelve a iniciar con el código nuevo.
php artisan queue:restart
php artisan sistema:revisar || true
