#!/bin/sh
# Arranque de la aplicación de ENSAYO (PostgreSQL 18).
set -e
cd /app

echo "Esperando a la base de datos..."
until PGPASSWORD="$DB_PASSWORD" pg_isready -h "$DB_HOST" -p "${DB_PORT:-5432}" -U "$DB_USERNAME" >/dev/null 2>&1; do
  sleep 1
done

# Carpetas de storage (el volumen llega vacío la primera vez).
mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
  storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Llave de la aplicación: se genera una vez y queda en un volumen.
LLAVE=/var/lib/documenta/app.key
mkdir -p /var/lib/documenta
if [ -z "$APP_KEY" ]; then
  if [ ! -s "$LLAVE" ]; then
    php artisan key:generate --show > "$LLAVE"
  fi
  APP_KEY="$(cat "$LLAVE")"
  export APP_KEY
fi

php artisan storage:link >/dev/null 2>&1 || true
php artisan migrate --force

# Datos de demostración: solo la primera vez (si no hay usuarios).
USUARIOS="$(php artisan tinker --execute='echo App\Models\User::count();' | tail -n 1 | tr -d '[:space:]')"
if [ "$USUARIOS" = "0" ]; then
  echo "Primera vez: sembrando datos de demostración..."
  php artisan db:seed --force
  php artisan db:seed --class=DemoTurnosSeeder --force
  php artisan db:seed --class=DemoUsuariosHcSeeder --force
  php artisan db:seed --class=DemoIngresosEgresosSeeder --force
  php artisan tinker --execute='$c = App\Models\Componente::where("nombre", "DEMO · Calle")->first(); if ($c) { $c->modulos = array_values(array_unique(array_merge($c->modulos ?? [], ["seguridad_cctv"]))); $c->save(); }'
fi

echo "Documenta (ensayo) lista (puerto 8000 del contenedor; en tu equipo, el que indique el compose)"
exec php artisan serve --host=0.0.0.0 --port=8000
