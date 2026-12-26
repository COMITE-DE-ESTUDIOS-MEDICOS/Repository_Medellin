# DOC-39, entrega 1 «Compatibilidad con los dos motores»: plan

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.16, entrega 1 **aprobada** (José, 2026-12-25, con la aprobación que le dio Edwar) |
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
| 4 | **Debilidad de la herramienta del piloto:** con MySQL o MariaDB, `getTables(null)` devuelve las tablas de **todas** las bases que el usuario ve, y el MariaDB de producción lo comparten `farmacia` y `sispam2`. En el Laravel de esta rama no llega a fallar (lo comprobó CMP-10): `getColumns()` sin esquema lee solo la base de la conexión, así que una tabla de otra base queda sin columnas y se descarta sin avisar. Se corrige igual, para no depender de ese descarte: se lee solo la base de la conexión | CA-38, CA-39 | CMP-10 |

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

PostgreSQL no admite `FOR UPDATE` con `max()` ni `count()`. **Revisado tras qa 1:** bloquear la fila
de `dependencias` antes de numerar daba bloqueo mutuo con quien atendía el último caso (la atención
bloquea el caso y después inserta filas con llave foránea a la dependencia), en los dos motores.
**La fila de `dependencias` no se bloquea.**

**Numeración** (`Dependencia::ultimoNumero(int $id, string $modelo)`, siempre dentro de una
transacción):

```php
$casos = $modelo::withoutGlobalScopes()->where('dependencia_id', $id);

if (DB::getDriverName() === 'pgsql') {
    // Cola solo para quien numera esa tabla en esa dependencia; se suelta al terminar la transacción.
    DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', [(new $modelo)->getTable(), $id]);
} else {
    $casos->lockForUpdate(); // MariaDB: la misma sentencia de producción. SQLite no bloquea.
}

return (int) $casos->max('numero');
```

- **PostgreSQL:** el bloqueo consultivo no toca ninguna fila, así que no choca con la atención ni con
  las llaves foráneas. En READ COMMITTED, la consulta que sigue ya ve lo que confirmó quien tenía el
  turno. Registrar no espera a quien atiende.
- **MariaDB:** `max()->lockForUpdate()`, como hoy. Sin cambio de comportamiento.
- **CA-34:** `max()` no cuenta los vacíos en ningún motor; sobran `whereNotNull` y el orden.
- **Reintento ante bloqueo mutuo:** en los tres controladores que numeran, `DB::transaction(…, 3)`
  (`self::INTENTOS` donde existe). En MariaDB, hoy en producción, dos registros que se crucen entre
  leer el número e insertarlo dan `1213` y uno ve error 500 (reproducido). El bucle que atrapa el
  número repetido se queda, y los dos índices únicos `(dependencia_id, numero)` **ya existen**.
- **Hasta dónde llega el reintento** (qa, MariaDB, rutas reales, con pausa antes de insertar):

  | A la vez | Casos previos | Pausa | Con error 500 (`1213`) |
  |---|---|---|---|
  | 2 | 0 o 1 | 0 a 1 s | 0 de 60 |
  | 3 | 1 | 0,05 s | 0 de 18 |
  | 3 | 0 (primer caso) | 0,05 y 1 s | 2 de 3, en derivación y en CCTV |
  | 5 | 1 | 0,05 s | 8 de 30 |
  | 5 | 1 | 0 s | 2 de 30 |

  Con error no quedó ningún caso a medias ni archivo suelto. En PostgreSQL pasaron todos, con 2 y
  con 3 a la vez. CA-09 pide dos registros y se cumple. No es una regresión: producción usa la misma
  sentencia con un solo intento. **Decisión de la sesión principal en ausencia de José, para que él
  la confirme o la revierta (2026-12-25):** se acepta así, sin más intentos ni esperas en esta
  entrega (sección 8).

**Sedes** (`SedesIngresos::cambiarActiva`): tenía el mismo patrón, con el egreso, la anulación y las
correcciones (escriben la estadía y **después** bloquean la sede). En PostgreSQL, bloquear las
estadías daba bloqueo mutuo y **el egreso se perdía** (reproducido). No hace falta: con la sede ya
bloqueada nadie puede ingresar ni reabrir en ella, y la consulta que sigue ve lo confirmado.

```php
$dentro = Estadia::where('sede_id', $sede->id)->where('estado', Estadia::ACTIVA)
    ->when(DB::getDriverName() !== 'pgsql', fn ($q) => $q->lockForUpdate())->count();
```

En MariaDB queda la sentencia de producción. Un egreso aún sin confirmar cuenta como persona dentro:
se rechaza la desactivación, que es el lado seguro.

**Descartado:**

| Alternativa | Por qué no |
|---|---|
| Bloquear la fila de la dependencia (`FOR UPDATE`) | El bloqueo mutuo de qa 1; además frena las 23 tablas con llave foránea a ella |
| `FOR NO KEY UPDATE` en PostgreSQL y nada en MariaDB | Funciona, pero pone en la misma cola derivaciones, CCTV y la edición de la dependencia |
| Bloquear solo la última fila, igual en los dos | PostgreSQL, al despertar, no ve las filas insertadas mientras esperaba: número repetido. Además espera a quien atiende |
| Bloqueo consultivo también en MariaDB (`GET_LOCK`) o `Cache::lock` | `GET_LOCK` es de la sesión: hay que tomarlo y soltarlo fuera de la transacción en tres controladores. `Cache::lock` depende de `CACHE_STORE` y de una caducidad. Los dos cambian lo que MariaDB hace hoy |
| Sin bloqueo, solo índice único y reintento | Con varios a la vez se agotan los tres intentos |
| Secuencias o tabla de contadores | Cambio de esquema, que la entrega 1 no permite en MariaDB |

**Carga masiva.** Numera igual y su turno dura todo el lote (hasta 50 filas, con imágenes). En
PostgreSQL solo esperan los registros de derivación de esa dependencia. En MariaDB, como hoy, el
registro y la atención del último caso esperan y pueden pasar los 50 s. Su plazo
(`casos_carga_masiva.abierta_hasta`) cerró el 2026-11-30: no se rediseña.

- `SeguridadCctv\EnlaceTest`: la prueba del bloqueo solo se salta en SQLite (CA-22).

**Pruebas de la corrección** (las de dos procesos se omiten en SQLite, usan filas confirmadas y
`migrate:fresh`: copiar la forma de `QaConsecutivoBloqueoTest` y correrlas en base propia):

- `QaConsecutivoBloqueoTest` queda como está y pasa en los dos motores.
- `test_ca09_atender_el_ultimo_caso_cctv_mientras_se_registra_otro_no_da_bloqueo_mutuo`.
- `test_ca09_dos_registros_a_la_vez_dan_dos_codigos_distintos` (derivación y CCTV): el padre abre la
  transacción, pide el número, lanza al hijo, espera 2 s, **inserta después** y confirma; el hijo
  numera e inserta en `DB::transaction(…, 3)` y debe obtener el siguiente. Sin el bloqueo debe fallar
  en PostgreSQL (se comprueba quitándolo una vez).
- En `ConsecutivoDeCasosTest`, una **segunda dependencia** con números más altos (40) en las dos
  tablas, que no cambia los códigos de la primera.
- `test_ca09_no_se_desactiva_una_sede_si_alguien_ingresa_a_la_vez` (los dos motores) y
  `test_ca09_desactivar_una_sede_durante_un_egreso_no_da_bloqueo_mutuo` (solo PostgreSQL; en MariaDB
  se omite por el riesgo ya existente de la sección 8). En las dos, la desactivación se rechaza y lo
  del otro se guarda.

### Paso 2 · B y J2 (CMP-03 y CMP-04)

- CMP-03: `DerivacionPendiente::retirar` (con `like` sobre el texto), `SupervisionController`
  (`casos_escalados is true`) y `UsuarioHcController::repetido` (`23000` o `23505`).
- CMP-04: middleware `ValidarLlavesDeRuta` registrado en `bootstrap/app.php`, `Carpeta::conUuid`
  (usado en `CarpetaController`, `DocumentoController`, `EnlaceCargaController`) y el 404 de
  `DerivacionController::archivo`.
- Antes del middleware, anotar qué responde hoy MariaDB a un número seguido de letras (la spec pide
  comprobarlo).
- Construido además en CMP-04:
  - El middleware también da 404 a un número fuera del rango de `bigint` (`22003` en PostgreSQL); el
    `bigint` más grande sigue siendo válido.
  - Fuera del plan, aceptado por qa: en `routes/web.php`, el parámetro `componente` (un `int` sin
    modelo, que el middleware no mira) pasó de `whereNumber` a `[0-9]{1,18}`, porque un número enorme
    daba 500 en los tres motores.
  - `?carpeta[]=x` daba 500 («Array to string conversion»); se corrige en la misma tarea.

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

#### Decisión pendiente de José: PA-04 (técnica de la intercalación)

**Estado (2026-12-26):** CMP-06 está construida con la técnica D y **detenida**. La técnica elegida
arriba no cambia hasta que José decida.

**El problema.** PA-04 pide que buscar no sea notablemente más lento. Con D, un `like` cuesta más o
menos con el cuadrado del largo del texto, en cada fila que no coincide, y se suma por columna.
Medido en `doc39-pg` (PostgreSQL 18.7, `count(*)`, sin coincidencias, un solo proceso, texto
ficticio); MariaDB 10.11 en el mismo equipo:

| Tabla simulada | Sin la regla | **Con D** | `translate(lower())` | `unaccent(lower())` | MariaDB |
|---|---|---|---|---|---|
| 52 000 textos de 50 (documentos) | 7 ms | **990 ms** | 260 ms | 58 ms | 22 ms |
| 200 000 de 100 (auditoría) | 33 ms | **13,7 s** | 1,9 s | 400 ms | 150 ms |
| 12 500 de 70 (catálogo CIE-10) | 2 ms | **470 ms** | 84 ms | 16 ms | |
| 2000 de 400 (descripciones) | 1 ms | **2,2 s** | 80 ms | 15 ms | |
| 100 de 1000 | | **700 ms** | | 2 ms | |
| 4 de 5000 (máximo de la descripción de un caso) | | **650 ms** | | 0,4 ms | |
| 600 de 30 (personas de campo) | | 4 ms | | | |

**Volúmenes.** Contados el 24-dic (spec, «Medido en producción»): 52 189 archivos y unos mil más por
día, así que documentos y versiones son del orden de 50 000 hoy y varios cientos de miles en un año.
**Estimado, sin contar:** auditoría, al menos una fila por archivo; personas de campo, unas 430;
supervisiones, cientos o pocos miles (~565 entre octubre y el inicio de su spec); casos de derivación
y de CCTV, decenas o cientos; `usuarios_hc`, 0 filas. No hay datos del largo real de los textos.

**Lugares de búsqueda** (contados en `app/`, sin comandos de consola, el filtro de periodo de Cierres
ni el retiro de avisos): **35 comparaciones `like` en 13 archivos** (Documento 4, con un solo método
de apoyo; `ReporteController` de CCTV 6; `DerivacionController` 4; `ColaboradorController` 3;
`UsuarioHcController` 3; `UsuarioHc` 3; `Usuarios` 3; `MarcacionController` 2; `EnTurno` 2;
`FichasUsuariosHc` 2; `DocumentoController`, `SupervisionController` y `AuditoriaController` 1). Más
**4 columnas con `->searchable()` de Filament sin consulta propia** (Componentes, Puntos críticos, y
dos en Tipos de turno), en tablas de decenas o cientos de filas. Los filtros comparan por igualdad.

**Opciones.** En todas, MariaDB y SQLite reciben la misma consulta de hoy.

| Opción | CA-01 y 02 (buscar) | CA-03 y PA-06 (repetidos) | CA-04 (orden) y PA-05 | CA-11 (ingreso) | CA-36 | Sin tocar búsquedas | PA-04 (rapidez) |
|---|---|---|---|---|---|---|---|
| **a.** D tal como está | Sí | Sí | Sí | Sí | Sí | Sí | **No** |
| **b.** D solo en columnas cortas | **No** en las largas, salvo tocar su búsqueda | Sí | Sí en las cortas | Sí | **No**: pide cambiar la spec | No | **No**: un nombre de documento ya tarda 1 s |
| **c.** Intercalación determinista y expresiones | Sí, tocando todas | Índices de expresión y reglas de validación nuevas | El orden pasa a la intercalación de la base: **sin verificar** | Hay que cambiar la comparación del correo | **No** como está escrito | No | Sí |
| **d.** D para igualdad, únicos y orden; todo `like` con expresión | Sí | Sí, sin cambios | Sí, sin cambios | Sí, sin cambios | Sí, sin cambios | **No**: 35 comparaciones | Sí (unas 3 veces MariaDB) |

**Cómo sería cada una y cuánto trabajo es:**

| Opción | CMP-06 | CMP-07 (`test_ca03_…`) | CMP-11 | CMP-12 | Trabajo |
|---|---|---|---|---|---|
| a | Se cierra como está | Sin cambio | Sin cambio | Anotar la lentitud | Nada |
| b | Excluir columnas y cambiar `test_ca36_…` | Sin cambio | Regla por tipo de columna | Medir por pantalla | Medio, y no resuelve |
| c | Se rehace: migración de índices de expresión, búsquedas, unas 7 reglas `unique`, ingreso por correo y toda igualdad por texto (p. ej. `firstOrCreate` de carpetas) | Se reescribe: los mensajes salen de los índices y reglas nuevos | Reglas nuevas | Verificar además orden e igualdades | El mayor: varias tareas |
| d | Queda; se suma la extensión `unaccent`, una macro y las 35 comparaciones; amplía `test_ca01_…` y `test_ca02_…` | Sin cambio | «Toda búsqueda de texto usa la macro, nunca `like` directo» | Medir con volumen | Una tarea de backend y su qa |

**La forma de d.** Un solo punto: una macro del constructor de consultas (`whereTexto` y
`orWhereTexto`). En PostgreSQL arma
`unaccent(lower(columna collate "default")) like unaccent(lower(?))`; en los otros motores, el
`where(columna, 'like', patrón)` de hoy. `Documento::comparacionLike` usa la misma expresión, con su
escape. Se aplica a **todas** las comparaciones, no solo a las columnas largas: los nombres cortos de
tablas grandes (documentos) también son lentos. Las 4 columnas de Filament se quedan con D. Una
prueba que falle si aparece un `like` nuevo en `app/` fuera de la macro cubre lo que SQLite y MariaDB
no ven.

**Otras vistas y descartadas:**
- **`translate` en vez de `unaccent`** (sin extensión): 4 a 6 veces más lento, y la lista de letras
  se mantiene a mano.
- **Cambiar la gramática de PostgreSQL** para que todo `like` salga con la expresión: casi no toca las
  búsquedas, pero depende del interior de Laravel y afecta consultas que no son búsquedas. No.
- **Columnas de búsqueda normalizadas** (como Usuarios HC): cambia el esquema también en MariaDB,
  que la entrega 1 no permite.
- **`strpos` en vez de `like`** sobre D: medido, igual de lento.
- **Índice `pg_trgm`:** no se puede sobre D. Sobre la expresión bajó la auditoría a 0,1 ms; con
  `unaccent` pide además una función propia marcada como inmutable. Para después, si hace falta.
- **Cuándo, no cómo:** la lentitud solo existe en PostgreSQL, que producción aún no usa. José puede
  cerrar CMP-06 como está y hacer d antes de la mudanza (entrega 5). Riesgo: que se olvide.

**Recomendación: d** (decide José). Cumple todos los CA sin cambiar la spec, conserva lo construido y
es la única que baja el tiempo sin rehacer los únicos. Su costo es dejar el «sin tocar las búsquedas»
y una regla más para quien programe. PA-04 dejó al arquitecto partir de D salvo que hubiera una razón
para cambiarla: esta lo es, y d la mantiene donde no estorba.

**Preguntas para José:**
1. ¿Acepta tocar las 35 comparaciones (d)? ¿Ahora, en la entrega 1, o antes de la mudanza?
2. ¿Qué es «notablemente más lenta»? Propuesta: ninguna búsqueda pasa de 1 s con el volumen de
   producción. La auditoría con d rondaría 0,4 s con 200 000 filas.
3. ¿Se puede crear la extensión `unaccent` en la base de Documenta del RDS compartido con PQRSD?
4. ¿Se pueden sacar de producción solo conteos y largos máximos (sin datos) de auditoría, documentos,
   casos y supervisiones? (PA-12)
5. ¿CMP-12 mide con volumen? Con los datos de demostración, como dice hoy la sección 4, **este
   problema no se habría visto**.

**No se midió:** el volumen y los largos reales; el RDS (procesadores, ni si permite `unaccent`); las
pantallas completas (con juntas, permisos y varias columnas); el orden y los únicos de la opción c; los
signos `%`, `_` y `!` a través de `unaccent` (los cubre `test_ca02_…`). Los tiempos son de un equipo
local y sirven para comparar, no como tiempos de producción.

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
- **Para la entrega 2: la copia se conecta directo a la base.** `esLaMismaBase()` usa candados de
  sesión; con un proxy que reparta sesiones (RDS Proxy, o PgBouncer en modo transacción) podría
  fallar.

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
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" APP_TIMEZONE=America/Bogota APP_LOCALE=es
export TEST_TOKEN=cmp05                     # uno por agente: el de su tarea
php vendor/bin/phpunit                      # SQLite
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5446 DB_DATABASE=documenta_pruebas \
  DB_USERNAME=postgres DB_PASSWORD=doc39 DB_URL= php -d extension=pdo_pgsql vendor/bin/phpunit
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3316 DB_DATABASE=documenta_pruebas \
  DB_USERNAME=root DB_PASSWORD=doc39 DB_URL= php vendor/bin/phpunit
```

- Sin `APP_LOCALE=es`, SQLite da 1 error y 3 fallas falsas por el idioma (no hay `.env`).
- **Las suites completas, una tras otra, nunca dos a la vez** (tampoco con otra carpeta de trabajo).
- Dos agentes en paralelo corren solo sus pruebas (`--filter`) y **cada uno con su propia base**
  (`CREATE DATABASE`), o `RefreshDatabase` las pisa, **y con su propio `TEST_TOKEN`**. En la misma
  carpeta comparten `storage/framework/testing` (el disco de `Storage::fake`) y salen fallas falsas
  porque desaparecen archivos (les pasó a CMP-03 y CMP-04); el `TEST_TOKEN` separa ese disco.
- Las pruebas que dependen de la intercalación se saltan en SQLite. Cada omitida se lista con su
  razón (CA-33).

## 4. Verificación de PA-22 y de CA-33 (CMP-12)

Sin `.env` el entorno es `production` y `datos:copiar` se queda esperando la confirmación: se corre
con `APP_ENV=local` o con `--force`.

1. Suite completa en SQLite, PostgreSQL 18 y MariaDB 10.11, con la tabla de resultados en
   `tasks-entrega-1.md`.
2. **CA-32:** en MariaDB, migrar con `develop`, sembrar, guardar `mysqldump --no-data` y
   `CHECKSUM TABLE`; migrar con la rama y comparar (solo cambian dos filas de `migrations`).
3. **`datos:copiar` de ida y de vuelta:** MariaDB con datos de demostración (los cuatro sembradores)
   a PostgreSQL recién migrado, y de ahí a una **segunda** base MariaDB vacía, con otra base ajena en
   el mismo servidor. Con un registro creado en PostgreSQL antes de volver, y la hora de unas
   marcaciones comparada a mano. Los dos contenedores en UTC, como producción.
4. **Simultaneidad** (CA-09, CA-03, CA-10): procesos a la vez en los dos motores; el guion es
   temporal y no se versiona. En casos, **por las rutas reales** y con una pausa antes de insertar
   (`Derivacion::creating`, `CasoCctv::creating`), para ejercer el reintento de los controladores.
   **Dos registros a la vez, y registro mientras se atiende el último: sin error en los dos
   motores. Tres o más: se miden y se anotan, sin exigir cero errores en MariaDB** (sección 2,
   paso 1). Siempre sin repetidos, sin casos a medias y sin sede inactiva con gente.
5. Tiempo de una búsqueda con tildes en PostgreSQL con los datos de demostración (PA-04: no
   notablemente más lenta).
6. Constancia de las dos copias (sección 2).

## 5. CA-21: la suite en GitHub (CMP-13, depende de `chore/ci-runner-propio`)

La rama no está fusionada y corre la suite en **MySQL 8.4**, no en SQLite como dice la spec. Cuando
esté en `develop`:

- `.github/ci/compose.yml`: cambiar `mysql:8.4` por `mariadb:10.11` y sumar `postgres:18`, sin
  puertos, en memoria.
- `.github/ci/Dockerfile`: `libpq-dev` y `pdo_pgsql`.
- **Permiso `PROCESS` para el usuario de MariaDB del flujo:** las pruebas de dos procesos
  (`tests/Feature/Compatibilidad/DosProcesosTestCase.php`) leen `information_schema.innodb_trx` para
  saber que el otro proceso está detenido por un bloqueo. Con `root` funciona; sin el permiso dan
  error.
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
- **CMP-02 se reabrió tras qa 1:** `backend` la corrige y `qa` la repite antes de seguir con CMP-03 y
  CMP-04. El orden del resto no cambia.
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
| Numerar pone en cola a quien registra: en PostgreSQL solo entre registros de la misma tabla y dependencia; en MariaDB, como hoy, sobre el último caso, también frente a quien lo atiende | Aceptado. **Volver a revisar con S3** (entrega 3): guardar archivos alarga el turno, sobre todo en la carga masiva |
| Código nuevo que numere o cuente bloqueando filas, o que bloquee una fila a la que otros apuntan con llave foránea, repite el bloqueo mutuo, y SQLite no lo ve | Las pruebas de dos procesos; la regla va en `docs/COMPATIBILIDAD-MOTORES.md` (CMP-11) |
| **MariaDB, tres o más registros de casos a la vez** pueden agotar los tres intentos: error 500 (`1213`), sin caso a medias ni archivo suelto. Con 5 a la vez, 8 de 30; con 3 sobre el primer caso, 2 de 3 (cifras en la sección 2). Ya pasa en producción, con un solo intento | Aceptado por la sesión principal, **pendiente de que José lo confirme**. Posible arreglo para después, **sin probar**: más intentos o una espera aleatoria entre ellos |
| El reintento también actúa ante `Lock wait timeout`: en MariaDB una petición puede esperar unos 150 s en vez de 50. Si el servidor web corta antes, la persona ve un 504 y el caso puede crearse después; al reenviar no se duplica (`clave_formulario` única), al abrir «Nuevo caso» otra vez sí puede quedar repetido | Aceptable según qa: exige un bloqueo de más de 50 s y la carga masiva está cerrada. **Repasar con S3** (entrega 3) |
| Archivo suelto (ya existía): la ruta se anota en `$rutas` cuando `guardarSoporte()` o `documento()` ya terminaron. Si el bloqueo mutuo salta al insertar la versión, después de `storeAs` (`AlmacenamientoDocumentos`), nadie borra el archivo; con el reintento la petición termina bien y sobra sin que se note | Muy improbable. No se arregla aquí (`AlmacenamientoDocumentos` no está en el plan). Candidato |
| **Ya existe en producción, no lo cambia la entrega:** en MariaDB, desactivar una sede mientras se registra un egreso en ella puede dar `1213`; pierde la desactivación (error 500) y el egreso se guarda | No se toca (reproducido). Candidato para después |
| El middleware de direcciones corre en todas las rutas web: un identificador válido podría dar 404 | `test_ca35_…` recorre las direcciones reales, también QR y vía pública |
| En PostgreSQL, un `?carpeta=` con el uuid en mayúsculas no encuentra la carpeta; en MariaDB sí | Menor: ninguna dirección que genera la aplicación va así. Candidato en la spec |
| Buscar el aviso con `like` depende de cómo se escribe el JSON | `test_ca30_…`, con casos cuyos números sean prefijo uno de otro (5 y 51) |
| Un error de la copia en MariaDB puede imprimir el valor repetido (un correo) | La salida de la copia no se pega en documentos ni en IA externas |
| La intercalación no determinista no usa índices en `LIKE` | Las búsquedas ya son `%texto%`; se mide en CMP-12 |

**Vuelta atrás.** Nada cambia datos ni esquema en MariaDB: se revierte el PR (`git revert`) y se
despliega. Las dos filas que quedan en `migrations` no estorban. En PostgreSQL las dos migraciones
se revierten con `migrate:rollback` (si algún número pasa de 32 767, volver a `smallint` falla a
propósito). `datos:copiar` no corre solo.
