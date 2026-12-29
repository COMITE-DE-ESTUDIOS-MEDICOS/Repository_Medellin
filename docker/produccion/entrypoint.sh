#!/bin/sh
# Arranque de la imagen de producción: comprueba lo que tiene que llegar, traduce las variables de la
# tarea, genera las cachés y corre la orden recibida (sin orden, Apache). No migra ni siembra.
set -e

falta() {
  echo "ERROR: $1 Defínela en la tarea." >&2
  exit 1
}

# La tarea entrega DB_NAME, DB_USER, S3_BUCKET y AWS_REGION; Laravel espera otros nombres.
export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
export DB_DATABASE="${DB_DATABASE:-$DB_NAME}"
export DB_USERNAME="${DB_USERNAME:-$DB_USER}"
export AWS_BUCKET="${AWS_BUCKET:-$S3_BUCKET}"
export AWS_DEFAULT_REGION="${AWS_DEFAULT_REGION:-$AWS_REGION}"

export APP_ENV=production
export APP_DEBUG=false
export LOG_CHANNEL=stderr
export APP_TIMEZONE="${APP_TIMEZONE:-America/Bogota}"
export APP_LOCALE="${APP_LOCALE:-es}"

[ -n "$APP_KEY" ] || falta "falta la variable APP_KEY (la llave de la aplicación)."
[ -n "$APP_URL" ] || falta "falta la variable APP_URL (la dirección https del sitio)."
[ -n "$DB_HOST" ] || falta "falta la variable DB_HOST (la dirección de la base de datos)."
[ -n "$DB_DATABASE" ] || falta "falta la variable DB_NAME (o DB_DATABASE)."
[ -n "$DB_USERNAME" ] || falta "falta la variable DB_USER (o DB_USERNAME)."
[ -n "$DB_PASSWORD" ] || falta "falta la variable DB_PASSWORD."
# El disco del contenedor se pierde con él: los archivos solo pueden ir a S3.
[ "$REPOSITORIO_DISCO" = "s3" ] || falta "la variable REPOSITORIO_DISCO tiene que ser s3."
[ -n "$AWS_BUCKET" ] || falta "falta la variable S3_BUCKET (o AWS_BUCKET)."
[ -n "$AWS_DEFAULT_REGION" ] || falta "falta la variable AWS_REGION (o AWS_DEFAULT_REGION)."

# Docker no le entrega al proceso 1 una señal que no atrapa: desde aquí, una parada se anota y se
# atiende cuando termine lo que se esté preparando.
parada=
trap 'parada=si' WINCH TERM INT

# APP_RAIZ solo la cambian las pruebas.
cd "${APP_RAIZ:-/var/www/html}"

# Al arrancar y no al construir: así ningún valor queda dentro de la imagen.
php artisan config:cache >&2
php artisan route:cache >&2
php artisan view:cache >&2

# Lo anterior corre como root; Apache atiende como www-data.
chown -R www-data:www-data storage bootstrap/cache

[ "$#" -gt 0 ] || set -- apache2-foreground
# Si ya pidieron parar, la orden no arranca. Para el sitio y el programador es una salida normal; una
# tarea suelta que no corrió no puede pasar por buena.
if [ -n "$parada" ]; then
  case "$*" in
    apache2-foreground | "php artisan schedule:work") exit 0 ;;
  esac
  exit 143
fi
# Apache entiende la señal de parada de la imagen (SIGWINCH) y termina lo que atiende.
[ "$1 $2" = "php artisan" ] || exec "$@"

# Artisan no: SIGWINCH no le hace nada. Se queda de hijo y la parada le llega como SIGTERM.
senal=
parar() {
  parada=si
  senal=si
  kill -TERM "$hijo" 2>/dev/null || true
}
trap parar WINCH TERM INT
# Sin «<&3» el hijo en segundo plano se quedaría sin la entrada (tinker).
exec 3<&0
"$@" <&3 3<&- &
hijo=$!
# Una señal interrumpe la espera antes de que el hijo salga: se vuelve a esperar.
while :; do
  senal=
  wait "$hijo" && estado=0 || estado=$?
  [ -n "$senal" ] || break
done
# El programador no atrapa SIGTERM y sale con 143: si se pidió parar, es una salida normal. Las demás
# órdenes devuelven lo suyo: una migración cortada no puede pasar por buena.
if [ -n "$parada" ] && [ "$3" = "schedule:work" ] && [ "$estado" -eq 143 ]; then
  estado=0
fi
exit "$estado"
