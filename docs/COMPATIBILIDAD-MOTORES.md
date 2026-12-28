# Compatibilidad de motores: MariaDB, PostgreSQL y SQLite

Documenta corre en **MariaDB 10.11** (producción), en **PostgreSQL 18** y en **SQLite** (las
pruebas). Lo que pasa en uno puede fallar en otro, así que al escribir código se cumplen estas
reglas. El porqué y las mediciones están en
[`plan-entrega-1.md`](../documentacion/specs/migracion-postgresql/plan-entrega-1.md) (DOC-39).

## Migraciones

No se edita una migración ya desplegada: se crea otra. Lo que es propio de PostgreSQL no hace
nada en los demás motores.

### Columnas de texto

Toda migración que cree una columna de texto, o le haga `->change()` (le quita la regla), llama
después a:

```php
\App\Support\IntercalacionPostgres::aplicar();
```

Con eso, en PostgreSQL comparar, ordenar y detectar repetidos ignora mayúsculas, tildes y «ñ»,
como en MariaDB. **No se usa `->collation(...)`**: en MariaDB fallaría.

Las tablas del framework y las columnas que se comparan exactas (contraseñas, tokens, huellas,
rutas) están excluidas en `app/Support/IntercalacionPostgres.php`. Una columna nueva de ese tipo,
con otro nombre, se suma a esa lista. Ejemplo:
`database/migrations/2026_12_26_000002_pgsql_intercalacion_sin_mayusculas_ni_tildes.php`.

### Columnas «sin signo»

PostgreSQL no las tiene: `unsigned...()` allí acepta negativos. Cada columna nueva de este tipo
(sin contar llaves primarias ni foráneas) necesita su `CHECK`, solo en `pgsql`, con el nombre
`ck_{tabla}_{columna}_sin_signo`:

| En la migración | En PostgreSQL |
|---|---|
| `unsignedTinyInteger` | de 0 a 255 |
| `unsignedSmallInteger` | la columna pasa a `integer`, de 0 a 65535 |
| `unsignedInteger`, `unsignedBigInteger` | mayor o igual que 0 |

Ejemplo: `database/migrations/2026_12_26_000001_numeros_sin_signo_en_postgresql.php`. La columna
nueva se suma también a la lista `COLUMNAS` de
`tests/Feature/Compatibilidad/NumerosSinSignoTest.php`.

### La extensión `unaccent`

PostgreSQL la necesita en la base para buscar. La crea la migración de la intercalación si la
cuenta de Documenta tiene `CREATE` sobre la base. Si no, un administrador corre antes, en esa
base, `CREATE EXTENSION unaccent;`. Sin una cosa ni la otra, la migración se detiene con un
mensaje que dice qué falta.

### El JIT

La misma migración apaga el JIT (PostgreSQL compila cada consulta antes de correrla, y en las
búsquedas cuesta más de lo que ahorra) **solo para la cuenta de Documenta en su base**: no toca
otras bases ni a PQRSD.

Después de migrar se comprueba siempre, desde una conexión nueva con esa cuenta: `show jit;`
responde `off`. Si responde `on` (la migración avisó que no pudo, cambió la cuenta, la base se
restauró en otro servidor o `migrate` corrió con otra cuenta), la cuenta de Documenta o un
administrador corre:

```sql
ALTER ROLE "<cuenta>" IN DATABASE "<base>" SET jit = off;
```

## Consultas

### Búsquedas de texto

**Toda búsqueda usa la macro `whereTexto` / `orWhereTexto`, nunca un `like` directo.** Un `like`
sobre una columna con la regla de arriba funciona, pero en PostgreSQL es muy lento, y ni SQLite
ni los datos de demostración lo muestran.

```php
$consulta->whereTexto('nombre', "%{$texto}%")->orWhereTexto('documento', "%{$texto}%");
```

El patrón lo arma quien llama. Si `%` y `_` deben buscarse como texto:

```php
$consulta->whereTexto('nombre', Documento::patronLike($texto), Documento::ESCAPE_LIKE);
```

La macro está en `app/Providers/AppServiceProvider.php`.

En Filament:

- Una columna con `->searchable()` lleva su `query:`. Los parámetros se llaman `$query` y
  `$search` (Filament los inyecta por nombre).

  ```php
  ->searchable(query: fn ($query, $search) => $query->whereTexto('nombre', Documento::patronLike($search), Documento::ESCAPE_LIKE))
  ```

- Un `Select` o `SelectFilter` con `->relationship()` y `->searchable()` lleva
  `getSearchResultsUsing`.

`tests/Feature/Compatibilidad/BusquedaPorLaMacroTest.php` lo vigila en `app/` y `routes/`. Lo
que no busca algo tecleado por una persona (patrones fijos) va anotado allí, en `EXCEPCIONES`,
con el número de veces que aparece en cada archivo.

### Prohibido

`ILIKE` y las expresiones regulares (`REGEXP`, `~`). Las columnas con la regla no las admiten en
PostgreSQL.

### Ordenar

- **Vacíos:** van primero al subir y al final al bajar, como en MariaDB. PostgreSQL hace lo
  contrario. Si la columna admite vacío, se ordena primero por «está vacío»:

  ```php
  ->sortable(query: fn ($query, $direction) => $query
      ->orderByRaw("comuna is not null {$direction}")
      ->orderBy('comuna', $direction))
  ```

  Ejemplos: `app/Livewire/Usuarios.php` (último acceso), `app/Livewire/SeguridadCctv/Casos.php`
  (comuna) y `app/Livewire/Turnos/PuntosCriticos.php` (nodo).

- **Empates:** todo orden que se pagina o se exporta termina en `id`. Sin eso, los empates salen
  en cualquier orden y entre dos páginas pueden repetirse o faltar filas. En consultas agrupadas,
  se desempata por las columnas del grupo. Las tablas de Filament ya desempatan por la llave.
  También lleva `id` la consulta que elige «la última» fila.

### Numerar o contar bloqueando filas

PostgreSQL no admite `FOR UPDATE` con `max()` ni `count()`, y bloquear una fila a la que otras
apuntan con llave foránea puede dar bloqueo mutuo. SQLite no muestra ninguna de las dos cosas.
Para un consecutivo, mira `Dependencia::ultimoNumero()` en `app/Models/Dependencia.php`.

### Leer el esquema

Siempre diciendo de qué esquema: en MariaDB y MySQL, **el nombre de la base** (sin él,
`getTables()` lista las tablas de todas las bases que el usuario ve, y el servidor de producción
es compartido); en PostgreSQL, el esquema (`public`), no el nombre de la base. Ejemplo:
`leerEsquema()` en `app/Console/Commands/CopiarDatos.php`.

## Copiar los datos entre motores: `datos:copiar`

```bash
php artisan datos:copiar {origen} [--hacia=conexión] [--solo-verificar] [--force]
```

Copia solo datos: el destino se crea antes con `php artisan migrate` y debe estar vacío.
`{origen}` y `--hacia` son nombres de conexión de `config/database.php`; sin `--hacia`, el
destino es la base de la aplicación. La otra base es la conexión `copia`, que se configura con:

| Variable | Para qué |
|---|---|
| `COPIA_DB_CONNECTION` | Motor de la otra base: `mysql` (por defecto), `mariadb` o `pgsql`. Con PostgreSQL se pone siempre, **también si se usa la URL** |
| `COPIA_DB_URL` | Dirección con los datos de la conexión; lo que traiga manda sobre las variables sueltas, y lo que no, sale de ellas |
| `COPIA_DB_HOST` | Servidor |
| `COPIA_DB_PORT` | Puerto |
| `COPIA_DB_DATABASE` | Nombre de la base |
| `COPIA_DB_USERNAME` | Usuario |
| `COPIA_DB_PASSWORD` | Contraseña |
| `COPIA_DB_CHARSET` | Juego de caracteres. Normalmente no se pone: el valor por defecto depende de `COPIA_DB_CONNECTION` |
| `COPIA_DB_SSLMODE` | Cifrado de la conexión (solo PostgreSQL) |

- Sin `COPIA_DB_CONNECTION=pgsql`, una URL `pgsql://` falla con `invalid value for parameter
  "client_encoding": "utf8mb4"`: el juego de caracteres y las demás opciones de la conexión salen
  de esa variable, no de la URL.
- Lo que no se indique toma un valor por defecto: servidor `127.0.0.1`, puerto 3306 (5432 con
  `pgsql`), base `laravel`, usuario `root` (también con PostgreSQL) y contraseña vacía.
- La conexión va directa a la base, sin un proxy que reparta sesiones (RDS Proxy, PgBouncer en
  modo transacción): la comprobación de que origen y destino no son la misma base depende de eso.
- En producción pide confirmación, salvo con `--force`.
- No deja auditoría. Cada copia con bases reales o de demostración se anota (fecha, quién y filas
  por tabla) en el historial de la spec de DOC-39.

## Correr las pruebas en los tres motores, sin `.env`

Antes, en una carpeta recién clonada: `composer install`, `npm ci` y `npm run build`.

Contenedores locales, con contraseñas de usar y tirar:

```bash
docker run -d --name doc39-pg -p 127.0.0.1:5446:5432 \
  -e POSTGRES_PASSWORD=doc39 -e POSTGRES_DB=documenta_pruebas postgres:18
docker run -d --name doc39-mariadb -p 127.0.0.1:3316:3306 \
  -e MARIADB_ROOT_PASSWORD=doc39 -e MARIADB_DATABASE=documenta_pruebas mariadb:10.11 \
  --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
```

Las pruebas (Git Bash). Se usa `vendor/bin/phpunit` porque `artisan test` no pasa el `-d`:

```bash
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" APP_TIMEZONE=America/Bogota APP_LOCALE=es
export TEST_TOKEN=cmp05                     # uno por agente: el de su tarea
php vendor/bin/phpunit                      # SQLite
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5446 DB_DATABASE=documenta_pruebas \
  DB_USERNAME=postgres DB_PASSWORD=doc39 DB_URL= php -d extension=pdo_pgsql vendor/bin/phpunit
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3316 DB_DATABASE=documenta_pruebas \
  DB_USERNAME=root DB_PASSWORD=doc39 DB_URL= php vendor/bin/phpunit
```

- **Las pruebas borran la base a la que apuntan.** Usa solo una base de pruebas.
- Sin `APP_LOCALE=es` salen fallas falsas por el idioma.
- Las suites completas van una tras otra, nunca dos a la vez.
- Si dos personas o agentes corren pruebas a la vez, cada uno con su propia base y su propio
  `TEST_TOKEN`.
- En SQLite se omiten las pruebas que dependen de PostgreSQL o de dos procesos: un cambio en
  consultas, texto o migraciones se corre también en PostgreSQL y en MariaDB.
