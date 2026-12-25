# DOC-39, entrega 1 «Compatibilidad con los dos motores»: plan

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.12, entrega 1 **aprobada** (José, 2026-12-25, con la aprobación que le dio Edwar) |
| Tareas | [tasks-entrega-1.md](tasks-entrega-1.md) (prefijo `CMP-`) |
| Criterios | CA-32 a CA-40; CA-01 a 04, 07, 09 a 11, 22, 30, 31; CA-21 |
| Parte de | `origin/ensayo/postgresql` (arreglos A a J, sin F ni G). **No se fusiona: se rehace** |
| Motores | SQLite, **MariaDB 10.11** (producción) y PostgreSQL 18. En esta entrega, donde la spec dice «MySQL» en una verificación se lee MariaDB 10.11 (PA-22), también en CA-21 |
| Fecha | 2026-12-25 |

Sin cambios de permisos, de `config/repositorio.php` ni de `Componente::REGLAS`. Sin auditoría nueva
(la copia es la excepción de PA-23). Sin `CHANGELOG.md`. Sin vistas: solo cambia el orden de tres
columnas de tablas de Filament, dentro de la clase Livewire (tarea de backend).

## 1. Lo que avanzó desde el piloto

El piloto salió de `047f609`. A `develop` llegaron después CLI-05 y CLI-11 a CLI-14 (`273d71b`), sin
migraciones, y el piloto ya los probó con los arreglos (1480 de 1480 en PostgreSQL). Según las
referencias locales, **`develop` no ha avanzado desde entonces**: el esquema sigue en 67
migraciones y no hay columnas de texto ni «sin signo» nuevas.

Al leer el código de hoy contra los criterios, el piloto **no cubre** esto, y entra en la entrega:

| # | Qué falta | Criterio | Tarea |
|---|---|---|---|
| 1 | Dos guardados a la vez: solo las sedes dan el mensaje. Grupos de custodia, tipos de documento, puntos críticos, códigos de tipo de turno y cuentas dan hoy un error del servidor, también en MariaDB | CA-03 | CMP-07 |
| 2 | Tres columnas ordenables admiten vacío y PostgreSQL las pondría en el otro extremo: último acceso (Usuarios), comuna (casos de CCTV) y nodo (puntos críticos) | CA-04 | CMP-08 |
| 3 | Empates sin desempate: `Jornadas` (marcaciones y Excel de Nómina) y las tablas agrupadas de la analítica de supervisión y de derivaciones. Las tablas de Filament ya desempatan solas (`defaultKeySort`) | CA-37 | CMP-09 |
| 4 | **Fallo de la herramienta del piloto:** con MySQL o MariaDB, `getTables(null)` devuelve las tablas de **todas** las bases que el usuario ve. El MariaDB de producción lo comparten `farmacia` y `sispam2`: la copia se negaría o mezclaría columnas. Se lee solo la base de la conexión | CA-38, CA-39 | CMP-10 |

### Lo que llegue de DOC-37 (`feature/doc37-documentos` y `feature/doc37-obligatorio`)

Aún no está en `develop`. Leído sin tocar esa carpeta (parte está sin commit, puede cambiar):

- Dos migraciones: `2026_12_17_000001_componente_en_documentos` (columnas y llaves; el único de
  grupos de custodia suma el componente) y `2026_12_22_000001_componente_obligatorio_en_documentos`
  (`->change()` sobre columnas numéricas). No agregan texto ni números que necesiten `CHECK`.
- Consultas nuevas en `documentos:asignar-componente` (juntas, `whereColumn`, conteos): portables a
  la vista, **sin probar** en PostgreSQL.
- Archivos que tocan las dos ramas: `AuditoriaController`, `Carpeta`, `Dependencia`,
  `CargaMasivaCasosController`, `CasoDerivacionController`, `SeguridadCctv\CasoController`,
  `GrupoCustodiaController`, `UsuarioController`, `tests/TestCase.php`.
- Las fábricas cambian (una carpeta exige componente): `CopiarDatosTest` puede necesitar ajuste.

**Regla:** la que se fusione segunda a `develop` resuelve los conflictos, corre la suite en los tres
motores y comprueba que `test_ca36_…` sigue en verde. En los grupos de custodia, al unir CMP-07 se
conserva la regla por componente de DOC-37.

## 2. Cómo se construye

Paso y arreglo de la guía (`despliegue-paso-a-paso.md` §2.2), con el código del piloto como fuente
(`git show origin/ensayo/postgresql:<ruta>`). **Se copia lo necesario, no los comentarios que
nombran el ensayo.** Los archivos pueden haber cambiado: se aplica el cambio, no se sobrescribe el
archivo.

### Paso 0 · J3 y «Pruebas» (CMP-01)

- `tests/TestCase.php`: `set_time_limit(0)` al terminar cada prueba y `assertMismosDatos()`.
- Cuatro pruebas de Usuarios HC usan `assertMismosDatos`; `QaCie03Test` ordena los mensajes.
- `chore/ci-runner-propio` cambia esas mismas cinco pruebas (con `assertEquals`). Al juntarlas,
  quedan las de esta entrega, que comparan los tipos estrictos.

### Paso 1 · A y J1, juntas (CMP-02)

- `Dependencia::ultimoNumero(int $id, string $modelo)`: bloquea la fila de la dependencia y lee el
  número más alto **excluyendo los vacíos**, con bloqueo.
- Lo usan `CasoDerivacionController`, `SeguridadCctv\CasoController` y
  `CargaMasivaCasosController`. `SedesIngresos::cambiarActiva` cuenta las filas traídas.
- `SeguridadCctv\EnlaceTest`: la prueba del bloqueo solo se salta en SQLite (CA-22).

### Paso 2 · B y J2 (CMP-03 y CMP-04)

- CMP-03: `DerivacionPendiente::retirar` (con `like` sobre el texto), `SupervisionController`
  (`casos_escalados is true`) y `UsuarioHcController::repetido` (`23000` o `23505`).
- CMP-04: middleware `ValidarLlavesDeRuta` registrado en `bootstrap/app.php`, `Carpeta::conUuid`
  (usado en `CarpetaController`, `DocumentoController`, `EnlaceCargaController`) y el 404 de
  `DerivacionController::archivo`.
- Antes del middleware, anotar qué responde hoy MariaDB a un número seguido de letras (la spec pide
  comprobarlo).

### Paso 3 · C y D (CMP-05 a CMP-08)

- **Dos migraciones nuevas** (no se edita ninguna desplegada, PA-08), solo actúan en `pgsql`:
  `2026_12_26_000001_numeros_sin_signo_en_postgresql` y
  `2026_12_26_000002_pgsql_intercalacion_sin_mayusculas_ni_tildes`.
- **C:** la lista de columnas del piloto sigue valiendo. Se vuelve a sacar en MariaDB
  (`information_schema.columns` con `column_type like '%unsigned%'`, sin llaves primarias ni
  foráneas) y se anota la comparación.
- **D (PA-04):** la misma técnica del piloto, la intercalación ICU no determinista
  `documenta_ci_ai` (`und-u-ks-level1`); no hay razón para cambiarla. Cumple PA-05 y PA-06 sin tocar
  las búsquedas. Exige PostgreSQL 18 (antes no admite `LIKE` sobre ella), que es la versión de PA-03.
- **Diferencia con el piloto, por CA-36:** la lógica y las exclusiones van en
  `App\Support\IntercalacionPostgres` (`aplicar()`, `revertir()`, `columnasSinRegla()`), que usan la
  migración, la prueba y **toda migración futura con texto**, que solo llama a `aplicar()` (no hace
  nada fuera de PostgreSQL). No se usa `->collation('documenta_ci_ai')`: en MariaDB fallaría.
- La lista de columnas no está escrita a mano: sale del esquema al correr la migración.
- Quedan fuera las tablas del framework y `password`, `remember_token`, `authentik_id`,
  `authentik_sub`, `hash`, `ruta`, `token_cifrado`: se comparan tal cual, como en el piloto.
- CMP-06 trae también las pruebas de buscar, repetir, ordenar e ingreso (CA-01 a 04, 11, 36).
- CMP-07 (nuevo): cada guardado de la fila 1 de la sección 1 atrapa
  `UniqueConstraintViolationException` y muestra el mensaje que ya da su regla de validación. La
  escritura va en `DB::transaction` y el error se atrapa **fuera** (en PostgreSQL, si no, todo lo que
  sigue falla). La prueba provoca la carrera metiendo la fila repetida entre la validación y el
  guardado.
- CMP-08 (nuevo): en las tres columnas, `->sortable(query: …)` que ordena primero por «está vacío»
  para dejar el vacío donde lo deja MariaDB (primero al subir, último al bajar).

### Paso 4 · I (CMP-09)

- El `id` como último criterio, en el mismo sentido, en los 11 controladores del piloto.
- Además: `orderBy('id')` en `Jornadas`; `orderBy` por las columnas agrupadas (nombre e
  identificador) en las consultas de `SupervisionController::analitica` y en la de personas de
  `DerivacionController::trazabilidad`. El criterio principal no cambia.

### Paso 5 · H (CMP-10)

- `app/Console/Commands/CopiarDatos.php`, conexión `copia` en `config/database.php` y
  `CopiarDatosTest` renombrada a `test_ca38_…` y `test_ca39_…`.
- Corrección de la fila 4 de la sección 1: el esquema se lee con `public` en PostgreSQL, con el
  nombre de la base en MySQL y MariaDB, y sin esquema en SQLite. La prueba a mano crea una segunda
  base en el mismo servidor.
- Se suma la ida y vuelta (SQLite a la base de pruebas y de vuelta a un SQLite vacío) y que ninguna
  salida traiga la contraseña.

### Documentación (CMP-11)

- `CLAUDE.md`, lista de producción: `pdo_pgsql` (lo pide la spec; **José autoriza el cambio**).
- `docs/COMPATIBILIDAD-MOTORES.md`, corto: las reglas de la guía §2.7 (texto nuevo llama a
  `IntercalacionPostgres::aplicar()`, también tras un `->change()`; sin `ILIKE` ni expresiones
  regulares; vacíos al ordenar; desempate por `id`; esquema siempre con el nombre de la base) y cómo
  correr las pruebas en los tres motores.

### Constancia de cada copia (PA-23)

La copia no audita. **Cada vez** que se corra `datos:copiar` con bases reales o de demostración
fuera de las pruebas automáticas, quien la corre anota fecha, quién y filas por tabla (las imprime
la herramienta) **apenas termina y antes de seguir**, y la sesión principal pide al `especificador`
que lo pase al historial de `spec.md`. En esta entrega son las copias de CMP-12; en el ensayo y en
el corte las corre Edwar (PA-10) y las anota antes de abrir. Sin datos personales.

## 3. Cómo se prueba en local

**Preparar la carpeta de la mudanza** (no tiene `vendor`, `node_modules`, compilación ni `.env`, y
no se le crea `.env`): `composer install`, `npm ci`, `npm run build`.

**Contenedores propios** (puertos libres al 2026-12-25; contraseñas locales de usar y tirar):

```bash
docker run -d --name doc39-pg -p 127.0.0.1:5446:5432 \
  -e POSTGRES_PASSWORD=doc39 -e POSTGRES_DB=documenta_pruebas postgres:18
docker run -d --name doc39-mariadb -p 127.0.0.1:3316:3306 \
  -e MARIADB_ROOT_PASSWORD=doc39 -e MARIADB_DATABASE=documenta_pruebas mariadb:10.11 \
  --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
```

`mariadb:10.11` no está descargada. **No se toca** ningún contenedor `documenta-ensayo-*`,
`conta_cem-*` ni `cai-*`, ni los puertos 8080, 5433 y 5440.

**Correr** (Git Bash). `php -d extension=pdo_pgsql` basta: no hay que cambiar el `php.ini`
(comprobado que carga). Se usa `vendor/bin/phpunit`, porque `artisan test` no pasa el `-d`.

```bash
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" APP_TIMEZONE=America/Bogota
php vendor/bin/phpunit                      # SQLite
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5446 DB_DATABASE=documenta_pruebas \
  DB_USERNAME=postgres DB_PASSWORD=doc39 DB_URL= php -d extension=pdo_pgsql vendor/bin/phpunit
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3316 DB_DATABASE=documenta_pruebas \
  DB_USERNAME=root DB_PASSWORD=doc39 DB_URL= php vendor/bin/phpunit
```

- **Las suites completas, una tras otra, nunca dos a la vez** (tampoco con otra carpeta de trabajo).
- Dos agentes en paralelo corren solo sus pruebas (`--filter`) y **cada uno con su propia base**
  (`CREATE DATABASE`), o `RefreshDatabase` las pisa.
- Las pruebas que dependen de la intercalación se saltan en SQLite. Cada omitida se lista con su
  razón (CA-33).

## 4. Verificación de PA-22 y de CA-33 (CMP-12)

1. Suite completa en SQLite, PostgreSQL 18 y MariaDB 10.11, con la tabla de resultados en
   `tasks-entrega-1.md`.
2. **CA-32:** en MariaDB, migrar con `develop`, sembrar, guardar `mysqldump --no-data` y
   `CHECKSUM TABLE`; migrar con la rama y comparar (solo cambian dos filas de `migrations`).
3. **`datos:copiar` de ida y de vuelta:** MariaDB con datos de demostración (los cuatro sembradores)
   a PostgreSQL recién migrado, y de ahí a una **segunda** base MariaDB vacía, con otra base ajena en
   el mismo servidor. Con un registro creado en PostgreSQL antes de volver, y la hora de unas
   marcaciones comparada a mano. Los dos contenedores en UTC, como producción.
4. **Simultaneidad** (CA-09, CA-03, CA-10): dos procesos a la vez en los dos motores; el guion es
   temporal y no se versiona. En casos y en sedes, sin repetidos ni sede inactiva con gente.
5. Tiempo de una búsqueda con tildes en PostgreSQL con los datos de demostración (PA-04: no
   notablemente más lenta).
6. Constancia de las dos copias (sección 2).

## 5. CA-21: la suite en GitHub (CMP-13, depende de `chore/ci-runner-propio`)

La rama no está fusionada y corre la suite en **MySQL 8.4**, no en SQLite como dice la spec. Cuando
esté en `develop`:

- `.github/ci/compose.yml`: cambiar `mysql:8.4` por `mariadb:10.11` y sumar `postgres:18`, sin
  puertos, en memoria.
- `.github/ci/Dockerfile`: `libpq-dev` y `pdo_pgsql`.
- `.github/workflows/ci.yml`: las dos suites una tras otra, cada una con su base;
  `timeout-minutes` de 30 a 60.
- Comprobación: un PR de ensayo a `main` con una prueba rota queda bloqueado. **Bloquear la fusión
  es un ajuste de GitHub** (protección de `main`) que hace quien administra el repositorio.
- El runner está en el VPS de producción: dos motores y unos 30 minutos por PR le pesan. Se mira la
  primera corrida.

Si no está lista, la entrega no se detiene: CA-33 se cumple a mano.

## 6. Orden, paralelismo y QA

```
CMP-01 -> CMP-02 -> [qa 1] -> CMP-03 | CMP-04 -> [qa 2] -> CMP-05 | CMP-06 -> CMP-07 -> CMP-08
-> [qa 3] -> CMP-09 -> [qa 4, junto con CMP-10 y CMP-11] -> CMP-12 -> [qa 5, antes del PR]
CMP-10 puede ir en paralelo desde que termina CMP-01. CMP-13, cuando exista el flujo.
```

- En paralelo solo lo marcado con `|`: no comparten archivos. CMP-07 y CMP-08 comparten
  `Livewire\Turnos\PuntosCriticos`; CMP-09 toca controladores de CMP-03, 04 y 07.
- `qa` va antes de cada commit, con la spec y la lista de archivos, y corre SQLite y las pruebas de
  lo tocado en los dos motores. Suite completa en los tres: tras qa 1, tras qa 3 y en CMP-12.

## 7. Rama y git (lo corre José)

**Propuesta: construir en esta misma rama, `feature/doc39-mudanza-aws`.** Ya sale de `develop`,
tiene la spec aprobada y su merge de `brandondev` solo trae documentos de esta spec. Las entregas
siguientes, cada una en su rama.

```bash
cd /c/laragon/www/Repository_Medellin_mudanza
# 1. Antes de construir: los documentos (el PDF de fuentes, si José quiere versionarlo)
git status
git add documentacion
git commit -m "DOC-39 v0.12: entrega 1 aprobada, plan y tareas" -m "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
git fetch origin && git log --oneline HEAD..origin/develop     # si sale algo: git merge origin/develop
# 2. Después de cada pasada de qa: git add <archivos de esa pasada> y git commit
# 3. Al cerrar CMP-12: git push -u origin feature/doc39-mudanza-aws  y  PR a develop
```

Después de `develop`, **ver el sitio de pruebas funcionando** (constitución VIII) y recién ahí el PR
a `main`. Ojo: ese PR lleva todo lo que `develop` tenga y `main` no (hoy, parte de DOC-37).

## 8. Riesgos y vuelta atrás

| Riesgo | Qué se hace |
|---|---|
| **Trampa de `migrations`:** en MariaDB las dos migraciones quedan anotadas sin haber hecho nada. Si esa tabla se copiara, PostgreSQL quedaría sin la intercalación | La herramienta no la copia; la base destino se crea con `migrate`; `test_ca36_…` y la consulta de la guía §2.5 lo comprueban |
| Una columna de texto nueva, o un `->change()`, pierde la regla y SQLite y MariaDB no lo ven | `test_ca36_…` en PostgreSQL. Sin CI, solo se nota al correr a mano: por eso CMP-13 |
| `ultimoNumero` bloquea la fila de la dependencia mientras se crea el caso (con su soporte): lo que se inserte con esa llave foránea espera | Aceptado, como en el piloto: son instantes. Se mira en la simultaneidad. **Volver a revisar con S3** (entrega 3) |
| El middleware de direcciones corre en todas las rutas web: un identificador válido podría dar 404 | `test_ca35_…` recorre las direcciones reales, también QR y vía pública |
| Buscar el aviso con `like` depende de cómo se escribe el JSON | `test_ca30_…`, con casos cuyos números sean prefijo uno de otro (5 y 51) |
| Un error de la copia en MariaDB puede imprimir el valor repetido (un correo) | La salida de la copia no se pega en documentos ni en IA externas |
| La intercalación no determinista no usa índices en `LIKE` | Las búsquedas ya son `%texto%`; se mide en CMP-12 |

**Vuelta atrás.** Nada cambia datos ni esquema en MariaDB: se revierte el PR (`git revert`) y se
despliega. Las dos filas que quedan en `migrations` no estorban. En PostgreSQL las dos migraciones
se revierten con `migrate:rollback` (si algún número pasa de 32 767, volver a `smallint` falla a
propósito). `datos:copiar` no corre solo.
