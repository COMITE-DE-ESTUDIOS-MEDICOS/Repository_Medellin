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
0 omitidas; las 15 direcciones del recorrido dieron lo esperado. Con los arreglos H, I y J, la suite
local tiene 1459 pruebas y pasa sin fallas en PostgreSQL, MySQL y SQLite. Al subirlos, la corrida
debe dar 1461 (1459 más las 2 de la cola), en verde.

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

**Conexiones.** PostgreSQL admite 100 conexiones por defecto (MySQL, 151; en RDS depende del
tamaño). Cada proceso de PHP abierto usa una, más el cron y la cola. Si se agotan, cualquier
pantalla, también la de entrar, muestra «500 Server Error» hasta que se liberen; se probó en el
piloto, y la aplicación vuelve sola. Por eso `pm.max_children` de php-fpm (o los procesos de
Apache) más el cron y la cola debe quedar por debajo de `max_connections`, con margen. Si no
alcanza, se sube `max_connections` o se pone un agrupador de conexiones (PgBouncer o RDS Proxy).

### 2.4 La herramienta de copia y el ensayo con copia de producción

La copia la hace `php artisan datos:copiar` (rama de ensayo, fila H de `ensayo-cambios.md`):

- Copia **solo datos** desde la conexión `copia` (la MySQL de origen, en las variables
  `COPIA_DB_*`) hacia la base de la aplicación, que debe estar **recién creada con `migrate` y
  vacía**; si no, no empieza. Tampoco empieza si las dos bases no tienen las mismas migraciones y
  las mismas columnas.
- No copia `migrations` (ver la trampa 1), `sessions`, `cache` ni `cache_locks`, ni la cola de
  trabajos (`jobs`, `job_batches`, `failed_jobs`), como dice DOC-39 §3. Hoy la aplicación no pone
  nada en la cola. Si el origen tuviera trabajos pendientes, no copia nada y pide dejarlos terminar;
  los trabajos fallidos solo se avisan y quedan en la base de origen.
- Todo va en **una sola transacción**: si algo falla, el destino queda vacío, se dice qué tabla y
  qué fila falló, y se repite desde cero.
- Ajusta los contadores de los id y después **verifica**: filas y contenido de cada tabla,
  contadores, fechas en el futuro (horas corridas) y tildes dañadas. Termina con código 0 solo si
  todo coincide; si no, dice «NO abra el sitio».
- `--solo-verificar` repite la verificación sin copiar.
- Sirve también **al revés** (de PostgreSQL a una MySQL nueva): así se vuelve después de abrir
  (2.6).

> No pongas `COPIA_DB_CHARSET` ni `COPIA_DB_URL`. La conexión ya lee en `utf8mb4` y con la misma
> zona horaria que la aplicación; cambiarlas es justo lo que daña tildes y horas.

Antes de tocar ningún servidor de verdad se ensaya la copia completa con datos reales, donde diga
PA-10 (en AWS o en el servidor actual, **nunca en un equipo personal**), y se mide cuánto dura. En
el piloto, con los datos de demostración (unas 1 000 filas), tardó 8 s.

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
5. Copia y verifica con la herramienta de 2.4. Agrega al `.env`, solo mientras dure la copia, los
   datos de la MySQL de origen (los mismos que estaban en `DB_*` antes del paso 3):
   ```
   COPIA_DB_CONNECTION=mysql
   COPIA_DB_HOST=<servidor de MySQL>
   COPIA_DB_PORT=3306
   COPIA_DB_DATABASE=<base de MySQL>
   COPIA_DB_USERNAME=<usuario>
   COPIA_DB_PASSWORD=<la contraseña>
   ```
   ```bash
   php artisan config:clear
   php artisan datos:copiar copia --force
   ```
   Debe terminar con «Todo coincide». Si dice «NO abra el sitio», no se sigue: se lee qué tabla
   falló. Si la copia se detuvo, el destino quedó vacío y basta corregir la causa y repetir. Si la
   copia terminó pero la verificación encontró diferencias, se borra lo copiado con
   `php artisan migrate:fresh --force` (**solo con `DB_CONNECTION=pgsql`**: con MySQL borraría
   la base de origen) y se repite desde el paso 4.
   La MySQL de origen debe estar quieta (sitio en mantenimiento): un inicio de sesión durante la
   copia agrega una fila de auditoría y la verificación la marca como diferencia.
   Al terminar, **borra las líneas `COPIA_DB_*` del `.env`**.
6. La herramienta ya deja los contadores de los id en «máximo + 1», y la verificación lo revisa.
   Si alguna vez `datos:copiar copia --solo-verificar` dijera que un contador quedó atrás (en el
   piloto se provocó: la persona ve «500 Server Error» al guardar y no se guarda nada), este SQL
   los ajusta todos:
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

**Volver a MySQL en pruebas:** igual que en producción (2.6, «Si algo sale mal antes de abrir» o
«después de abrir»).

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
2. La cola de trabajos no se copia. Si la tabla `jobs` tuviera filas, `datos:copiar` no empieza:
   se dejan terminar con `php artisan queue:work --stop-when-empty`.
3. `cp .env .env.backup` y el respaldo con `mysqldump` (como en 2.5, paso 2).
4. Cambiar la conexión en el `.env` (2.5, paso 3).
5. `php artisan config:clear`, `php artisan migrate --force` y comprobar la intercalación (2.5,
   paso 4).
6. Copiar y verificar con `php artisan datos:copiar copia --force` (2.5, paso 5). Si no termina
   en «Todo coincide», **no se sigue**: se vuelve a MySQL (abajo).
7. Borrar las líneas `COPIA_DB_*` del `.env` y `php artisan config:clear`.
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

**Si algo sale mal después de abrir:** lo creado en PostgreSQL ya no está en la MySQL original.
Se vuelve con la misma herramienta, al revés, copiando **todo** PostgreSQL a una MySQL **nueva**
(la original no se toca: sigue siendo el respaldo de antes del corte). Probado en el piloto: con
una derivación y tres sedes creadas en PostgreSQL después de copiar, todas las tablas llegaron
iguales a la MySQL nueva en 7 s y la siguiente derivación quedó en el número que seguía. Con la
versión final de la herramienta (46 tablas, sin la cola), la ida tardó 7 s y la vuelta 5 s.

1. `php artisan down --retry=60 --secret=<palabra>` y apagar el cron.
2. Crear una base MySQL vacía, por ejemplo `documenta_vuelta`, con `utf8mb4` y
   `utf8mb4_unicode_ci`, para el mismo usuario de la aplicación.
3. En el `.env`: `DB_*` apuntando a esa MySQL nueva (`DB_CONNECTION=mysql`), y `COPIA_DB_*`
   apuntando al PostgreSQL (`COPIA_DB_CONNECTION=pgsql`, `COPIA_DB_PORT=5432` y, con RDS,
   `COPIA_DB_SSLMODE=require`).
4. `php artisan config:clear`, `php artisan migrate --force` (crea las tablas en la MySQL nueva)
   y `php artisan datos:copiar copia --force`. Debe terminar con «Todo coincide».
5. Borrar las líneas `COPIA_DB_*`, regenerar las cachés, revisar con la palabra secreta,
   `php artisan up` y encender el cron.

Tarda lo mismo que la copia de ida (lo medido en 2.4). Antes del corte se ensaya una vez con la
copia de producción (PA-11).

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
- **Ordenar por una columna que admite vacíos (NULL):** PostgreSQL pone los vacíos primero al
  ordenar de mayor a menor y MySQL los pone al final. Hay que dejarlos donde la regla los
  espera: `whereNotNull(...)` o `orderByRaw('col is null')` antes del orden. Así se encontró
  el error de la numeración DC/CCTV (arreglo J).
- **Desempatar siempre con el `id`:** si se ordena por una fecha o un nombre que se puede
  repetir, se agrega el `id` como último criterio. Si no, cada motor desempata a su manera y
  una fila puede salir dos veces, o ninguna, al cambiar de página (arreglo I).

---

## Pendientes para que la parte 2 sirva

| Qué falta | Dónde |
|---|---|
| Ensayar la copia (ida y vuelta) con una copia de producción, donde diga PA-10, y medir el tiempo | DOC-39 PA-10, PA-11 |
| Recorrido a mano de Brandon (crear casos, carga masiva, atender, desactivar sede) | Piloto §3 |
| Llevar los arreglos de la rama de ensayo al flujo normal (spec, plan, tareas, QA) | 2.2 |
| Decisiones de Edwar de 2.1 | DOC-39 |
| Que Edwar deje por escrito la autorización de cambiar código en la rama de ensayo | `ensayo-cambios.md` |

Ya resuelto en el piloto local (2026-12-17): la herramienta de copia (§4), las mismas cifras en
reportes y Excel (§3), los diez peores casos (§5) y el procedimiento para volver a MySQL después
de abrir. El detalle está en la tabla «Resultado del piloto local» de `spec.md`.
