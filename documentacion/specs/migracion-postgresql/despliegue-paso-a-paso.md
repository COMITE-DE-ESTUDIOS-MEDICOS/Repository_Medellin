# Despliegue de Documenta en PostgreSQL 18: paso a paso

| | |
|---|---|
| Para | Edwar (decide y tiene el acceso a los servidores) y Brandon (prepara y acompaña) |
| Spec | DOC-39, `documentacion/specs/migracion-postgresql/spec.md` (rama `brandondev`) |
| Cambios de código | `ensayo-cambios.md` (esta carpeta, rama `ensayo/postgresql`) |
| Fecha | 2026-12-17 |

«Desplegar» tiene aquí dos momentos que no se mezclan:

1. **El ensayo (hoy).** Publicar la rama `ensayo/postgresql` para que Edwar la vea funcionando:
   en GitHub Actions y en su propio equipo con Docker. **Probado.**
2. **La migración real (si Edwar la aprueba).** Llevar PostgreSQL al servidor de pruebas y
   después a producción. **Borrador: la migración y su fecha NO están aprobadas** (DOC-39 PA-01).
   Faltan piezas que se marcan como pendientes.

---

## Parte 1. El ensayo (probado)

### 1.1 Publicar la rama: hecho

Brandon subió la rama el 2026-12-17 (commit `739f7c0`). El push activó solo el flujo
«Ensayo PostgreSQL 18»; «Desplegar» no se activa con esta rama (solo con `main` y `develop`, y
además la rama trae un candado en `deploy.yml`).

Para subir cambios nuevos a la rama de ensayo, desde la carpeta de ensayo:

```powershell
cd C:\Users\User\Documents\Repository_Medellin-ensayo
git status                 # revisa que no aparezca ningún .env
git add -A
git commit -m "Ensayo PostgreSQL 18: <qué cambió>" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
git push
```

Cada push gasta minutos de GitHub Actions (unos 7 por corrida: la primera tardó 4 min 37 s en
las pruebas y 1 min 42 s en Docker), también si solo cambia la documentación.

### 1.2 Ver el resultado en GitHub

1. GitHub → repositorio → pestaña **Actions** → a la izquierda, **«Ensayo PostgreSQL 18»**.
2. Abre la corrida más reciente. Si los dos trabajos tienen ✓ verde, está bien.
3. En **Summary** hay dos tablas:
   - **«Pruebas de Documenta en PostgreSQL 18»**: cuántas pruebas pasaron, fallaron o se
     omitieron. Lo esperado: ninguna falla.
   - **«Documenta en Docker con PostgreSQL 18»**: 15 direcciones con su código. Lo esperado:
     `200` en 14, y `404` en `documentos/abc` (una dirección mal escrita debe dar «no
     encontrado», no un error).
4. Si algo sale en rojo: abre el trabajo, busca el paso con ✗ y copia las últimas líneas. Al final
   de la corrida queda un archivo `junit-postgresql` con el detalle de cada prueba.

**Primera corrida (2026-12-17, commit `739f7c0`): todo en verde.** 1447 pruebas, 0 fallas,
0 omitidas; las 15 direcciones del recorrido dieron lo esperado.

El flujo también se puede correr a mano desde Actions con **Run workflow**, eligiendo la rama
`ensayo/postgresql`. No usa secretos ni toca ningún servidor.

### 1.3 Abrirla en el equipo de Edwar (Docker)

Necesita Docker Desktop encendido. La guía completa está en `docker/ensayo/LEEME.md`.

```powershell
git fetch origin
git switch ensayo/postgresql
docker compose -f compose.ensayo.yaml up --build
```

- La primera vez tarda unos minutos: compila la imagen, crea la base y siembra datos de
  demostración. Cuando salga «Server running», abre **http://localhost:8080**.
- Entra con documento `1234567890` y contraseña `Cambiar2026` (datos inventados).
- Si el 8080 está ocupado: `$env:DOCUMENTA_PUERTO=8090; docker compose -f compose.ensayo.yaml up --build`
  y abre http://localhost:8090.
- Apagar y conservar los datos: `docker compose -f compose.ensayo.yaml down`.
- Borrar todo: `docker compose -f compose.ensayo.yaml down -v`.
- Para volver a tu rama: `git switch eduDev`.

### 1.4 En el equipo de Brandon

`C:\Users\User\Documents\ensayo-postgresql\levantar.ps1` enciende Docker Desktop, los
contenedores `documenta-pg` y `documenta-mysql`, aplica las migraciones y deja Documenta en
**http://127.0.0.1:8001**. Qué probar y cómo devolverse: `COMO-PROBAR.md`, en la misma carpeta.

### 1.5 Lo que no se hace en el ensayo

- **No se abre PR** de `ensayo/postgresql` ni se fusiona con nada.
- **No se usa «Desplegar»** con esta rama: reemplazaría el sitio de pruebas.
- **No se conecta nada al RDS de AWS.**
- **No se usa una copia de producción.** Solo datos de demostración.

---

## Parte 2. La migración real (borrador, NO aprobado)

> Esta parte solo sirve **después** de que Edwar decida migrar (DOC-39 PA-01). Es la guía para
> ese día, no una autorización. Lo que dice «pendiente» todavía no existe o no se ha probado.

### 2.1 Antes de empezar: decisiones de Edwar

| Qué | Dónde | Por qué importa aquí |
|---|---|---|
| Si se migra, cuándo y en qué orden (motor primero en los servidores actuales, o junto con la mudanza a AWS) | DOC-39 PA-01 | Decide en qué servidor se hacen 2.4 y 2.5 |
| EC2 con Docker y RDS, o Fargate | DOC-39 PA-02 | Cambia cómo se instala PostgreSQL y el cron |
| Versión y uso del RDS PostgreSQL que ya existe | DOC-39 PA-03 | Debe ser PostgreSQL 18, o al menos una versión que se haya ensayado |
| Otras aplicaciones que lean la base (¿SISPAM?) | DOC-39 PA-09 | Si las hay, también se mudan o se rompen |
| Quién y dónde hace los ensayos con copia de producción | DOC-39 PA-10 | Ley 1581: nunca en un equipo personal |
| Duración del periodo de vuelta atrás y cómo volver después de abrir | DOC-39 PA-11 | Hay que escribirlo y ensayarlo antes del corte |
| Zona horaria, intercalación de cada tabla, versión y tamaño de la MySQL de producción | DOC-39 PA-12 | Sin eso no se estima el corte ni se elige cómo copiar |
| Concepto legal de la mudanza a AWS | DOC-32 PA-16 | Solo si PostgreSQL va en AWS |

### 2.2 Llevar los arreglos al código de siempre

Los arreglos de la rama de ensayo (A a D en `ensayo-cambios.md`) **no se fusionan desde allí**.
Se rehacen por el flujo normal: spec aprobada, plan, tareas, `backend`, `qa`, PR a `develop`, y
después PR a `main`. Las pruebas del ensayo pasan en MySQL, así que **pueden llegar a producción
antes del cambio de motor**, sin cambiar nada para los usuarios.

Con ellos van:

- Las dos migraciones que solo actúan en PostgreSQL: números sin signo y la intercalación
  `documenta_ci_ai`, que hace que las búsquedas no distingan mayúsculas ni tildes, como en MySQL.
- Las pruebas en PostgreSQL en GitHub Actions para los PR a `main` (DOC-39 CA-21). Para los PR a
  `develop` decide PA-15.
- En `CLAUDE.md`, la lista de producción: agregar la extensión `pdo_pgsql`.

> **Trampa 1: las migraciones que solo actúan en PostgreSQL.** En un servidor con MySQL esas dos
> migraciones «corren» sin hacer nada, pero quedan anotadas como hechas en la tabla `migrations`.
> Si después se copiara esa tabla a PostgreSQL, Laravel creería que ya se aplicaron, y la base
> nueva quedaría **sin la intercalación**: «pena» ya no encontraría «Peña».
> Por eso, en 2.4 y 2.5, **la base de PostgreSQL se crea siempre desde cero con
> `php artisan migrate`, y la tabla `migrations` no se copia**.

### 2.3 Preparar los servidores

**Servidor de base de datos** (PostgreSQL propio o RDS, según PA-02 y PA-03):

1. PostgreSQL 18 con ICU, que es lo normal en los paquetes oficiales y en RDS. Se comprueba al
   crear la intercalación: si falla, no hay ICU.
2. Una base y un usuario solo para Documenta. **El usuario debe ser dueño de la base**: desde
   PostgreSQL 15, el esquema `public` ya no deja crear objetos a cualquier usuario, y la
   migración necesita crear la intercalación y las tablas.

   ```sql
   -- Como administrador de PostgreSQL. La contraseña no se escribe en ningún documento.
   CREATE ROLE documenta LOGIN PASSWORD '<la contraseña, solo en el gestor de Edwar>';
   CREATE DATABASE documenta OWNER documenta ENCODING 'UTF8' TEMPLATE template0;
   ```
   En RDS, si la segunda orden responde «must be able to SET ROLE "documenta"», primero
   `GRANT documenta TO <usuario maestro del RDS>;` y se repite.
3. En RDS: sin acceso desde internet, solo desde el servidor de la aplicación, y con conexión
   cifrada (`DB_SSLMODE=require`, DOC-32 §3).
4. Copias de seguridad de la base nueva: las automáticas de RDS, o `pg_dump` si es un
   PostgreSQL propio. Si hoy hay una tarea que respalda la MySQL, se cambia a la nueva.

**Servidor de la aplicación** (el de pruebas usa nginx y php-fpm; el de producción, Apache):

```bash
sudo apt install php8.3-pgsql postgresql-client-18   # el cliente: pg_dump y psql de la versión 18
php -m | grep -i pgsql                               # debe mostrar pdo_pgsql y pgsql
sudo systemctl reload php8.3-fpm    # pruebas
sudo systemctl reload apache2       # producción
```

`postgresql-client-18` viene del repositorio oficial de PostgreSQL (apt.postgresql.org); el de
Ubuntu trae una versión más vieja.

### 2.4 Ensayo con copia de producción (pendiente)

Antes de tocar ningún servidor de verdad se ensaya la copia completa con datos reales, donde diga
PA-10 (en AWS o en el servidor actual, **nunca en un equipo personal**), y se mide cuánto dura.

Pendiente, del piloto local (§4 y §5 de `piloto-local.md`):

- **La herramienta que copia los datos** de MySQL a PostgreSQL. Debe copiar solo datos, sobre las
  tablas que ya creó `migrate`; no copiar `migrations`, `sessions`, `cache` ni `cache_locks`;
  convertir los 0/1 de MySQL en falso o verdadero; y contar las filas de cada tabla en las dos
  bases.
- La comparación de cifras de los reportes y los Excel en MySQL y en PostgreSQL (§3 del piloto).
- Los diez peores casos (§5 del piloto).

Si en ese ensayo la copia se detiene por un valor «repetido» (dos textos que solo se diferencian
en mayúsculas o tildes, en una columna que no admite repetidos), se corrige el dato en MySQL antes
del corte. Con la intercalación de hoy de MySQL no debería pasar, pero PA-12 lo confirma tabla por
tabla.

### 2.5 Servidor de pruebas (primero, unas dos semanas)

Servidor de pruebas: carpeta `/var/www/documenta`, sitio https://documenta.botenterprise.com.co.

1. Avisa a quien use el sitio de pruebas. Pon la aplicación en mantenimiento y apaga el cron:
   ```bash
   cd /var/www/documenta
   php artisan down --retry=60 --secret=<una palabra que solo sepas tú>
   crontab -e        # pon # delante de la línea de "schedule:run" (en el usuario donde esté)
   ```
   Con `--secret`, quien abre `https://<el sitio>/<la palabra>` puede entrar y revisar mientras
   los demás ven el aviso de mantenimiento.
2. Guarda la configuración actual y respalda la MySQL de pruebas:
   ```bash
   cp .env .env.backup     # .env.backup ya está en .gitignore; queda solo en el servidor
   mysqldump --single-transaction --default-character-set=utf8mb4 -u <usuario> -p <base> \
     | gzip > ~/respaldos/documenta-pruebas-$(date +%Y%m%d-%H%M).sql.gz
   ```
   (`-p` pide la contraseña en pantalla; no se escribe en el comando.)
3. Cambia la conexión en el `.env` del servidor, a mano y sin compartirlo con nadie:
   ```
   DB_CONNECTION=pgsql
   DB_HOST=<servidor de PostgreSQL>
   DB_PORT=5432
   DB_DATABASE=documenta
   DB_USERNAME=documenta
   DB_PASSWORD=<la contraseña>
   DB_SSLMODE=require        # solo con RDS
   ```
4. Crea las tablas en la base vacía y comprueba la intercalación:
   ```bash
   php artisan config:clear
   php artisan migrate --force
   php artisan migrate:status      # todas en "Ran"
   ```
   ```sql
   -- En psql, conectado a la base nueva:
   SELECT collname, colllocale, collisdeterministic FROM pg_collation WHERE collname = 'documenta_ci_ai';
   -- Debe salir: documenta_ci_ai | und-u-ks-level1 | f
   SELECT count(*) FROM information_schema.columns WHERE table_schema = 'public' AND collation_name = 'documenta_ci_ai';
   -- En el ensayo local fueron 181 columnas; con migraciones nuevas pueden ser más.
   ```
5. Copia los datos con la herramienta de 2.4 (**pendiente**) y compara el conteo de filas.
6. Ajusta los contadores de los id. Sin esto, el siguiente registro chocaría con un id que ya
   existe. Probado en la base local de ensayo, donde ajustó 46 contadores:
   ```sql
   DO $$
   DECLARE r record;
   BEGIN
     FOR r IN
       SELECT c.table_name, c.column_name,
              pg_get_serial_sequence(format('%I.%I', c.table_schema, c.table_name), c.column_name) AS seq
       FROM information_schema.columns c
       WHERE c.table_schema = 'public'
         AND pg_get_serial_sequence(format('%I.%I', c.table_schema, c.table_name), c.column_name) IS NOT NULL
     LOOP
       EXECUTE format('SELECT setval(%L, COALESCE((SELECT MAX(%I) FROM %I), 0) + 1, false)',
                      r.seq, r.column_name, r.table_name);
     END LOOP;
   END $$;
   ```
7. Regenera las cachés, revisa con la palabra secreta y después abre:
   ```bash
   php artisan optimize:clear
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
   Entra por `https://<el sitio>/<la palabra>` y recorre al menos: entrar, Documentos y
   Carpetas, buscar «pena» y «peña» en Usuarios HC, crear una derivación y un caso de CCTV (el
   código debe seguir la numeración de antes), Turnos y Marcaciones, Supervisión y su Excel,
   Auditoría. Si todo está bien:
   ```bash
   php artisan up
   crontab -e        # quita el # de la línea de "schedule:run"
   ```
8. Desde aquí, «Desplegar» a `develop` funciona igual que antes: `bin/deploy.sh` corre
   `migrate --force` contra PostgreSQL porque lee el `.env` del servidor.

**Volver a MySQL en pruebas:** `cp .env.backup .env`, `php artisan config:cache`. La MySQL quedó
intacta desde el paso 1, pero lo creado en PostgreSQL después se pierde, salvo que se copie de
vuelta (PA-11, pendiente).

### 2.6 Producción (el corte)

Producción: carpeta `/var/www/html/Repository_Medellin`, sitio
https://documenta.comitedeestudiosmedicos.com.co.

**El día anterior, o antes:**

- Aviso por la campana: hora del mantenimiento, cuánto dura (lo medido en 2.4) y que todos
  deberán volver a iniciar sesión (DOC-39 CA-17). La franja la fija DOC-32 PA-08.
- PostgreSQL de producción listo y vacío (2.3); `php8.3-pgsql` instalado en el servidor.
- Los arreglos de 2.2 ya están en `main` y desplegados.
- El procedimiento para volver después de abrir, escrito y ensayado una vez (PA-11).

> **Trampa 2: `bin/deploy.sh` reabre el sitio.** El script tiene una instrucción que ejecuta
> `php artisan up` al terminar. **Durante el corte no se fusiona nada a `main` ni se corre
> «Desplegar»**: abriría el sitio a mitad de la copia.

**La noche del corte**, en el mismo orden de 2.5:

1. `php artisan down --retry=60 --secret=<palabra>` y apagar el cron (como en 2.5, paso 1).
2. Si la cola usa la base de datos, esperar a que quede vacía (la tabla `jobs` sin filas).
3. `cp .env .env.backup` y el respaldo con `mysqldump` (como en 2.5, paso 2).
4. Cambiar la conexión en el `.env` (2.5, paso 3).
5. `php artisan config:clear`, `php artisan migrate --force` y comprobar la intercalación (2.5,
   paso 4).
6. Copiar los datos y comparar el conteo de filas (**pendiente**, 2.4). Si alguna tabla no
   coincide, **no se sigue**: se vuelve a MySQL (abajo).
7. Ajustar los contadores de los id (2.5, paso 6).
8. Regenerar las cachés y recorrer las pantallas de la lista de 2.5, paso 7, con la aplicación
   aún en mantenimiento, entrando por `https://<el sitio>/<palabra>`. Hay que iniciar sesión de
   nuevo: las sesiones no se copian.
9. `php artisan up` y encender el cron.
10. Anotar en el histórico de DOC-39 la hora de inicio y de fin, el conteo de filas y quién lo
    hizo.

**Si algo sale mal antes de abrir (pasos 1 a 8):**

```bash
cp .env.backup .env
php artisan config:cache
php artisan up
crontab -e    # volver a encender el cron
```

La MySQL de producción no recibió ninguna escritura desde el paso 1, así que no se pierde nada.

**Si algo sale mal después de abrir:** lo creado en PostgreSQL ya no está en MySQL. Se vuelve con
el procedimiento de PA-11 (copiar de vuelta los datos nuevos), que debe estar escrito y ensayado
antes del corte. **Pendiente.**

### 2.7 Después del corte

- **Periodo de vuelta atrás** (DOC-32 PA-09: dos semanas sin incidentes): la MySQL de producción
  queda intacta y nadie escribe en ella.
- Al cerrarlo: una copia final de la MySQL guardada como respaldo (DOC-39 PA-11), la baja del
  servidor viejo sin tocar otras bases que compartan servidor (PA-09), y la limpieza de lo que
  solo servía para MySQL, según la spec.
- **Columnas de texto nuevas:** toda migración nueva con una columna de texto que se busque o
  deba ser única debe llevar la intercalación `documenta_ci_ai` (lo detalla el plan).
- **No usar `ILIKE` ni expresiones regulares** sobre las columnas con esa intercalación:
  PostgreSQL no lo admite. Un `LIKE` normal ya ignora mayúsculas y tildes.

---

## Pendientes para que la parte 2 sirva

| Qué falta | Dónde |
|---|---|
| Herramienta de copia de datos de MySQL a PostgreSQL, probada con los datos de demostración | Piloto §4 (Brandon, 2026-12-18) |
| Mismas cifras en reportes y Excel en MySQL y en PostgreSQL | Piloto §3 |
| Los diez peores casos | Piloto §5 |
| Revisión de `qa` de los cambios de la rama de ensayo | `ensayo-cambios.md` |
| Procedimiento para volver a MySQL después de abrir, escrito y ensayado | DOC-39 PA-11 |
| Decisiones de Edwar de 2.1 | DOC-39 |
| Que Edwar deje por escrito la autorización de cambiar código en la rama de ensayo | `ensayo-cambios.md` |
