#!/usr/bin/env bash
# bin/deploy.sh — corre EN EL SERVIDOR, lo invoca GitHub Actions.
# Sirve igual en pruebas (Nginx + php-fpm) y en produccion (Apache + mod_php).

set -euo pipefail
export COMPOSER_ALLOW_SUPERUSER=1

cd "$(dirname "$0")/.."
echo "==> Desplegando en $(pwd) — $(date '+%Y-%m-%d %H:%M:%S')"

# El deploy corre como root: sin esto www-data no puede escribir y el sitio
# revienta con 500 en la siguiente subida de documento. Se corre una sola vez,
# al final normal o, si un comando falla (set -e), desde el trap de salida.
PERMISOS=0
devolver_permisos() {
  [ "$PERMISOS" = 1 ] && return 0
  PERMISOS=1
  echo "==> Devolviendo la propiedad a www-data"
  chown -R www-data:www-data .
  # ug+rwX: la X mayuscula da permiso de ejecucion SOLO a las carpetas.
  chmod -R ug+rwX storage bootstrap/cache
}
trap 'devolver_permisos || true; php artisan up >/dev/null 2>&1 || true' EXIT

echo "==> Modo mantenimiento"
php artisan down --retry=15 || true

echo "==> Dependencias PHP"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

echo "==> Migraciones"
php artisan migrate --force

# El número sale del CHANGELOG.md (php artisan version:calcular):
#   main    -> la primera sección «## vN.N»
#   develop -> la próxima, con -beta.K (K = pasos directos de develop que main no tiene)
# Un fallo de versión o de aviso no corta el script: se anota en ERROR, se termina
# todo el trabajo y solo al final sale en rojo. Va antes de config:cache, que lee VERSION.
ERROR=""
OPCIONES=()
echo "==> Versión"
if [ "$(git branch --show-current)" != "main" ]; then
  MAIN=storage/app/changelog-main.md   # ignorado por git; se reescribe en cada despliegue
  git show origin/main:CHANGELOG.md > "$MAIN" || true
  OPCIONES=(--produccion="$MAIN" --k="$(git rev-list --count --first-parent origin/main..HEAD || echo 0)")
fi
if NUEVA=$(php artisan version:calcular "${OPCIONES[@]}") && [[ "$NUEVA" =~ ^v[0-9]+\.[0-9]+(-beta\.[0-9]+)?$ ]]; then
  echo "$NUEVA" > VERSION
  echo "   $NUEVA"
else
  ERROR="${NUEVA:-No se pudo calcular la versión.} Se conserva $(cat VERSION 2>/dev/null || echo 'la anterior') y no se anunció nada."
  echo "   $ERROR"
fi

echo "==> Enlace de storage"
php artisan storage:link 2>/dev/null || true

echo "==> Regenerando caches"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Si CHANGELOG.md trae la sección de esta versión, se anuncia una sola vez por la campana.
echo "==> Aviso de versión"
if [ -z "$ERROR" ]; then
  php artisan avisos:version || ERROR="El aviso de $NUEVA no salió. La causa está arriba, en este registro."
fi

echo "==> Reiniciando trabajadores de cola"
php artisan queue:restart || true

devolver_permisos

# Recarga solo lo que este corriendo en este servidor.
echo "==> Recargando servicios web"
systemctl is-active --quiet php8.3-fpm && systemctl reload php8.3-fpm && echo "   php-fpm" || true
systemctl is-active --quiet apache2    && systemctl reload apache2    && echo "   apache2" || true
systemctl is-active --quiet nginx      && systemctl reload nginx      && echo "   nginx"   || true

echo "==> Despliegue completado"
if [ -n "$ERROR" ]; then
  echo "::error::El sitio quedó actualizado y funcionando. $ERROR"
  exit 1
fi
