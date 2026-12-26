# DOC-39, entrega 1 «Compatibilidad con los dos motores»: plan

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.21, entrega 1 **aprobada** (José, 2026-12-25, con la aprobación que le dio Edwar); PA-04 resuelta, con el criterio de rapidez nuevo y el JIT apagado (José, 2026-12-26) |
| Tareas | [tasks-entrega-1.md](tasks-entrega-1.md) (prefijo `CMP-`) |
| Criterios | CA-32 a CA-40; CA-01 a 04, 07, 09 a 11, 22, 30, 31; CA-21 |
| Parte de | `origin/ensayo/postgresql` (arreglos A a J, sin F ni G). **No se fusiona: se rehace** |
| Motores | SQLite, **MariaDB 10.11** (producción) y PostgreSQL 18. En esta entrega, donde la spec dice «MySQL» en una verificación se lee MariaDB 10.11 (PA-22), también en CA-21 |
| Fecha | 2026-12-25; ajustado el 2026-12-26 (PA-04: opción d, criterio de rapidez y JIT) |

Sin cambios de permisos, de `config/repositorio.php` ni de `Componente::REGLAS`. Sin auditoría nueva
(la copia es la excepción de PA-23). Sin `CHANGELOG.md`. Sin vistas: en las tablas de Filament solo
cambian el orden de tres columnas y la búsqueda de cuatro, dentro de la clase Livewire (tarea de
backend).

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
  sentencia con un solo intento. **Riesgo aceptado** (José, 2026-12-26): así, sin más intentos ni
  esperas en esta entrega (sección 8). En CMP-12 se repite con cinco a la vez en PostgreSQL
  (sección 4).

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
- **D (PA-04, opción d; José, 2026-12-26):** la intercalación ICU no determinista
  `documenta_ci_ai` (`und-u-ks-level1`) queda para **igualdad, repetidos y orden**, y **toda
  búsqueda de texto pasa por una macro** que en PostgreSQL compara con la extensión `unaccent`
  (abajo). Exige PostgreSQL 18, que es la versión de PA-03.
- **Diferencia con el piloto, por CA-36:** la lógica y las exclusiones van en
  `App\Support\IntercalacionPostgres` (`aplicar()`, `revertir()`, `columnasSinRegla()`), que usan la
  migración, la prueba y **toda migración futura con texto**, que solo llama a `aplicar()` (no hace
  nada fuera de PostgreSQL). No se usa `->collation('documenta_ci_ai')`: en MariaDB fallaría.
- La lista de columnas no está escrita a mano: sale del esquema al correr la migración.
- Quedan fuera las tablas del framework y `password`, `remember_token`, `authentik_id`,
  `authentik_sub`, `hash`, `token_hash`, `token_cifrado`, `ruta`: se comparan tal cual.
- CMP-06 trae también las pruebas de buscar, repetir, ordenar e ingreso (CA-01 a 04, 11, 36).
- **C, aceptado** (José, 2026-12-26): el campo «Orden» de los tipos de turno ya no acepta decimales.
- CMP-07 (nuevo): cada guardado de la fila 1 de la sección 1 atrapa
  `UniqueConstraintViolationException` y muestra el mensaje que ya da su regla de validación. La
  escritura va en `DB::transaction` y el error se atrapa **fuera** (en PostgreSQL, si no, todo lo que
  sigue falla). La prueba provoca la carrera metiendo la fila repetida entre la validación y el
  guardado. Al dar de alta una cuenta (`Admin\UsuarioController::store`) también se revalida y, si no
  hay mensaje que dar porque otra dependencia acaba de crear la cuenta, la transacción se repite una
  vez: corrige el 500 en MariaDB al dar acceso a la vez desde dos dependencias
  (`QaCuentaSimultaneaTest` y `QaAltaSimultaneaVariantesTest`).
- CMP-08 (nuevo): en las tres columnas, `->sortable(query: …)` que ordena primero por «está vacío»
  para dejar el vacío donde lo deja MariaDB (primero al subir, último al bajar).

#### La búsqueda (PA-04, opción d)

**Por qué no basta la intercalación.** Con ella, un `like` cuesta más o menos con el cuadrado del
largo del texto, en cada fila que no coincide, y se suma por columna. Medido en `doc39-pg`
(PostgreSQL 18.7, `count(*)`, sin coincidencias, un solo proceso, texto ficticio):

| Tabla simulada | Sin la regla | Con la intercalación | Con `unaccent` | MariaDB 10.11 |
|---|---|---|---|---|
| 52 000 textos de 50 (documentos) | 7 ms | **990 ms** | 58 ms | 22 ms |
| 200 000 de 100 (auditoría) | 33 ms | **13,7 s** | 400 ms | 150 ms |
| 2000 de 400 (descripciones) | 1 ms | **2,2 s** | 15 ms | |
| 4 de 5000 (máximo de un caso) | | **650 ms** | 0,4 ms | |

Descartadas: la intercalación solo en columnas cortas (las largas dejan de ignorar tildes y 50
caracteres ya tardan 1 s); quitarla y comparar con expresiones en todas partes (índices y reglas
`unique` nuevos); `translate` (4 a 6 veces más lento y con la lista de letras a mano); cambiar la
gramática de PostgreSQL (depende del interior de Laravel); columnas normalizadas (cambian el
esquema de MariaDB); `strpos` (igual de lento).

**La macro.** Dos, en `AppServiceProvider`, sobre `Illuminate\Database\Query\Builder` (Eloquent las
hereda), y es el **único** sitio que escribe la expresión:

```php
whereTexto(string $columna, string $patron, ?string $escape = null)
orWhereTexto(string $columna, string $patron, ?string $escape = null)
```

| Motor | SQL (la columna, siempre envuelta por la gramática) |
|---|---|
| PostgreSQL | `lower(unaccent(col::text collate "default")) like (patrón pasado por unaccent letra a letra y luego por lower)` |
| MariaDB y SQLite | `col like ?`, la consulta de hoy |

Con `$escape` se añade `escape '!'`. El patrón lo arma quien llama, como hoy (en PostgreSQL y
MariaDB, sin `escape` declarado, `\` escapa en los dos). En MariaDB y SQLite la macro no lo cambia.
En PostgreSQL una subconsulta lo pasa por `unaccent` letra a letra: los `! % _ \` que puso quien
llama quedan como llegan, y lo que `unaccent` produzca de cualquier otro carácter se escapa con el
escape de ese buscador (`!`, o `\` si no declara ninguno). Después se aplica `lower`.

**Escape del patrón y `Documento`.** `Documento::patronLike()` y `ESCAPE_LIKE` (`!`) pasan a
públicos; `comparacionLike()` **desaparece** y `scopeBuscar` llama a
`whereTexto('documentos.nombre', $like, Documento::ESCAPE_LIKE)` y `orWhereTexto(…)`. En
PostgreSQL 18, `unaccent` no solo convierte los signos de ancho completo (`！ ％ ＿ ＼`): también
`¡ ‼ ⁈ ⁉ ︕ ﹗` en `!`, `∖ ﹨` en `\` y `﹪` en `%`, y «¡» es un signo normal en español. Por eso
se escapa la salida de `unaccent`: se buscan como texto. Lo cubren `QaSignosDeAperturaTest` y las
pruebas de `BusquedaPorLaMacroTest`.

**Por qué `lower(unaccent(x))` y no `unaccent(lower(x))`** (nota de José; medido el 2026-12-26):

| Base | `unaccent(lower(x))` | `lower(unaccent(x))` |
|---|---|---|
| `en_US.utf8`: «José Peña», «JOSÉ PEÑA» y «jose pena», buscando «jose», «JOSÉ», «pena», «PEÑA» | Todas | Todas |
| `LC_COLLATE` y `LC_CTYPE` «C», buscando «jose», «JOSE», «josé», «pena» | **No sale «JOSÉ PEÑA»** | Todas |
| La misma base «C», buscando «JOSÉ» o «PEÑA» | **Solo sale «JOSÉ PEÑA»** | Todas |
| Signos que `unaccent` convierte en letras con mayúsculas (`©` en `(C)`) | No coincide | Coincide |

Con 250 000 textos de 100 caracteres, un solo proceso: 0,57 a 0,74 s contra 0,58 s; con 60 000
documentos en tres columnas, 445 contra 448 ms. **No cuesta nada y no depende del idioma de la
base.** El `collate "default"` es obligatorio: sin él, `lower()` y `like` seguirían bajo la
intercalación lenta. Las tildes escritas como carácter combinado también salen.

**Se queda así** (arquitecto, 2026-12-26). `cem_app1` está en `en_US.UTF-8` (lo comunica José), donde
los dos órdenes encuentran las mismas letras; cambiarlo no ganaría nada, pediría tocar código ya
probado y quitaría el resguardo para una base creada en otro idioma. No hay tarea nueva.

**Qué pasa por la macro:**

- Las **35 comparaciones** en 13 archivos: `Documento` 4, `SeguridadCctv\ReporteController` 6,
  `DerivacionController` 4, `ColaboradorController` 3, `UsuarioHcController` 3, `UsuarioHc` 3,
  `Livewire\Usuarios` 3, `MarcacionController` 2, `Livewire\Turnos\EnTurno` 2, `FichasUsuariosHc` 2,
  `DocumentoController`, `SupervisionController` y `AuditoriaController` 1.
- Las **4 columnas con `->searchable()` sin consulta propia** (`Componentes` nombre, `PuntosCriticos`
  nombre, `TiposTurno` código y nombre): sin ella seguirían con la intercalación. Quedan así, sin
  cambiar lo que encuentran en MariaDB (Filament ya escapaba con `!` y sigue partiendo por
  palabras):

  ```php
  ->searchable(query: fn ($query, $search) => $query->whereTexto('nombre', Documento::patronLike($search), Documento::ESCAPE_LIKE))
  ```

  Filament inyecta por nombre: los parámetros se llaman `$query` y `$search`.
- **Fuera, porque no son búsquedas de lo que una persona teclea** (patrones fijos o valores de una
  lista): el filtro de año y mes de `Cierres` (2), el retiro de avisos de `DerivacionPendiente` (2,
  sobre `notifications.data`, sin la intercalación), los `SIM%` de los dos comandos de simulación (3)
  y el `image/%` de `miniaturas:generar` en `routes/console.php` (1).

**La prueba que lo cuida** (`test_ca01_ninguna_busqueda_usa_like_fuera_de_la_macro`, estática, corre
en los tres motores) revisa `app/` y `routes/`:

1. Con `PhpToken` (los comentarios no cuentan): ningún texto con la palabra `like` o `ilike` y ninguna
   llamada `whereLike`, `orWhereLike` o `whereNotLike`, salvo la macro y la lista de excepciones de
   arriba, anotada como **archivo y número de apariciones** (una más en un archivo exceptuado también
   falla).
2. Toda cadena `…Column::make(…)` con `->searchable(` lleva `query:` como primer argumento. El
   `->searchable()` de la tabla (con `searchUsing`) y el de un `Select` con opciones fijas o
   `getSearchResultsUsing` no cuentan.
3. Ningún `Select` o `SelectFilter` junta `->relationship(` y `->searchable(` sin
   `getSearchResultsUsing` (Filament armaría su propio `like`). Hoy no hay ninguno.

La prueba aplica su propio revisor a un fragmento con cada falta, para mostrar que la detecta. Lo que
no ve: SQL armado por partes o dentro de `vendor`.

**La extensión.** Va en `2026_12_26_000002` (con commit `24a9d47`, sin desplegar; así siguen siendo **dos**
migraciones, como dicen CA-32 y la spec), antes de `aplicar()`, no dentro de él:

- `up()`: si el motor no es `pgsql`, nada. Si lo es, `create extension if not exists unaccent`; si
  falla, lanza una `RuntimeException` que nombra la base, dice que la cuenta necesita `CREATE` sobre
  ella (o que un administrador corra `CREATE EXTENSION unaccent;` y se repita la migración) y
  conserva el error original. Falla antes de tocar ninguna columna.
- Comprobado en `doc39-pg`: `unaccent` es una extensión «de confianza» (la crea quien tenga `CREATE`
  en la base, sin ser superusuario); sin permiso da `42501`; si ya existe, quien no tiene permiso
  solo recibe un aviso.
- `down()`: devuelve las columnas y borra la intercalación; **no borra la extensión**. Puede haberla
  creado un administrador (borrarla exige ser su dueño) y dejarla no cambia nada.
- **RDS** (dato de AWS del 2026-12-26, lo comunica José): `unaccent` 1.1 está disponible en
  `cem-prod-db` (PostgreSQL 18.3), sin restricción de extensiones y sin reinicio. La cuenta de
  Documenta es dueña de su base y puede crear la extensión ella misma; es por base y no toca la de
  PQRSD. El mensaje para cuando falta el permiso queda como resguardo.
- **Sin confirmar en el RDS:** la migración nunca ha corrido allí. El dato no habla de la
  intercalación ICU no determinista (`und-u-ks-level1`) que crea `aplicar()`. Las pruebas y las
  mediciones se hicieron en PostgreSQL 18.7, no en 18.3.

**El JIT** (José, 2026-12-26; CMP-14). PostgreSQL compila cada consulta antes de correrla y en estas
pantallas eso cuesta más de lo que ahorra. Se apaga **solo para la cuenta de Documenta en su base**,
en la misma migración `000002` (ya con commit local, sin haber corrido en ningún servidor
compartido; las bases locales que la corrieron reciben la sentencia a mano). Siguen siendo dos
migraciones y CA-32 no cambia.

- `up()`, solo en `pgsql`, **al final**, después de `aplicar()`:

  ```php
  DB::unprepared(<<<'SQL'
  do $$ begin
      execute format('alter role current_user in database %I set jit = off', current_database());
  end $$
  SQL);
  ```

  El nombre de la base lo da el servidor (`current_database()`), no la configuración: es la base a la
  que de verdad está conectada, y `%I` lo pone entre comillas si hace falta. Vale para conexiones
  nuevas.
- `down()`: la misma forma con `reset jit`, antes de `revertir()`. Quita solo ese parámetro.
- **Sin permiso, la migración sigue y avisa** (arquitecto). El JIT solo afecta la velocidad: no
  cambia datos ni resultados, y detener el `migrate` del despliegue o del corte por eso cuesta más
  que arreglarlo después. `unaccent` sí detiene porque sin ella no se puede buscar. Además, detener
  sería un callejón: aunque un administrador hiciera el ajuste, al repetir la migración la cuenta
  volvería a fallar. La sentencia va en su propio `DB::transaction` (punto de guardado; en
  PostgreSQL, sin él, el fallo atrapado deja abortada la migración entera) y el `catch` va **fuera**.
  El aviso sale en la consola y en el registro (`Log::warning`), nombra la base y la cuenta, trae la
  sentencia para un administrador y dice que se compruebe con `show jit`. La guía manda comprobarlo
  siempre, haya aviso o no.
- En el papel la cuenta siempre puede cambiar sus propios valores (comprobado en local como cuenta
  sin superusuario al evaluar las opciones). **En el RDS está por confirmar** (sección 8).
- **La guía:** `docs/COMPATIBILIDAD-MOTORES.md`, subsección nueva después de «La extensión
  `unaccent`», con este contenido: la migración apaga el JIT para la cuenta de Documenta en su base
  (no toca otras bases ni a PQRSD); tras migrar, desde una conexión nueva con esa cuenta, `show jit;`
  responde `off`; si responde `on` (hubo aviso, cambió la cuenta, la base se restauró en otro
  servidor o `migrate` corrió con otra cuenta), se corre
  `ALTER ROLE "<cuenta>" IN DATABASE "<base>" SET jit = off;` con la cuenta de Documenta o un
  administrador. La guía de despliegue (`despliegue-paso-a-paso.md` §2.5) **no está en esta rama**
  (vive en `ensayo/postgresql`): cuando se traiga, su comprobación lleva la misma línea de `show jit`.

**Rapidez:** el criterio y la regla de medición están en la sección 4.

### Paso 4 · I (CMP-09)

- El `id` como último criterio, en el mismo sentido, en los 11 controladores del piloto.
- Además: `orderBy('id')` en `Jornadas`; `orderBy` por las columnas agrupadas (nombre e
  identificador) en las consultas de `SupervisionController::analitica` y en la de personas de
  `DerivacionController::trazabilidad`. El criterio principal no cambia.
- Dos empates que el piloto no tiene y también son de CA-37:
  - `DerivacionController::trazabilidad`: `->orderBy('id')` en la consulta de `pendientes`. «Nodos
    sin responder» se agrupa y ordena en PHP, así que a igual antigüedad queda primero el nodo del
    caso registrado antes.
  - `ColaboradorController`, ficha: `ultimaId` pasa a `->latest('marcada_at')->latest('id')`, y la
    consulta de `$vigentes` (de donde sale la lista de marcas sueltas) lleva `->orderByDesc('id')`.
    A igual hora gana la marca registrada después.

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
  correr las pruebas en los tres motores. Además:
  - **Toda búsqueda de texto usa la macro `whereTexto` / `orWhereTexto`, nunca `like` directo**; una
    columna de Filament con `->searchable()` lleva su `query:`.
  - PostgreSQL necesita la extensión **`unaccent`** en la base (la crea la migración; con `CREATE`
    sobre la base, o antes un administrador).
  - Cada columna «sin signo» nueva necesita su `CHECK` en PostgreSQL.
  - Las variables `COPIA_DB_*` de `datos:copiar` (solo los nombres y para qué son, sin valores).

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
5. **Rapidez de la búsqueda** (PA-04), completa, con la regla de abajo (CMP-15, después de CMP-14).
6. **Cinco registros de casos a la vez en PostgreSQL** (derivación y CCTV, por las rutas reales, con
   la pausa del punto 4, sobre el primer caso y con uno previo): se anota el resultado. **Si allí
   falla alguno, la entrega se detiene y se deja escrito.**
7. Constancia de las dos copias (sección 2).

### Medición de rapidez (CMP-15)

**Esta regla se fija antes de medir (2026-12-26) y no se cambia al ver las cifras.**

**Criterio** (PA-04, spec 0.21). Se aplica **a cada búsqueda por separado** (una pantalla con un
término): cumple si en PostgreSQL tarda como mucho 1000 ms, **o** como mucho 1,2 veces lo que tarda
la misma búsqueda en MariaDB en la misma corrida. Falla solo la que pasa de las dos.

**Qué decide y qué es referencia:**

| Medición | Volumen | `max_parallel_workers_per_gather` | ¿Decide? |
|---|---|---|---|
| PostgreSQL `= 1` contra MariaDB | Producción | 1 | **Sí** |
| PostgreSQL `= 0` y por defecto (2) | Producción | 0 y 2 | No: referencia |
| Las tres de PostgreSQL y MariaDB | Inventado | 1, 0 y 2 | No: referencia de margen |

**Por qué decide `= 1`:** son dos procesos, lo que cabe en una instancia de 2 procesadores, y no se
conoce el tamaño del RDS. Ya era la condición escrita antes de la decisión de José. El valor por
defecto, que es lo que correrá si nadie toca el RDS, en este equipo (con muchos procesadores libres)
da cifras optimistas; `= 0` es lo que pasa cuando no queda ayudante libre porque el RDS se comparte
con PQRSD. Si `= 1` cumple y `= 0` o el valor por defecto no, **no se detiene**, pero se escribe en
el informe: se revisa al saber el tamaño del RDS.

**Cifra que cuenta:** una corrida de calentamiento y **cinco** medidas; **decide la mediana**, igual
en los dos motores. Se anota además la peor. Cambia respecto de CMP-06 y CMP-12 (peor de tres): se
comparan dos motores con un margen del 20 %, y entre dos tandas iguales se vio hasta un 50 % de
diferencia; la peor de pocas medidas compararía el ruido. Las cifras viejas no se comparan con las
nuevas.

**Pantallas** (completas: petición con una cuenta, permisos, juntas, conteo de la paginación y
vista; en las tablas de Filament, `searchTable`): las de la tabla «Rapidez de búsqueda» de
`tasks-entrega-1.md`.

**Términos**, los mismos en los dos motores:

| Pantalla | Muchas | Ninguna |
|---|---|---|
| Documentos y carpetas, auditoría, derivaciones, CCTV, puntos críticos, catálogo CIE-10 | `atención` | `xilófono` |
| Supervisión, personas de campo, «En turno», usuarios, Usuarios HC (lista y selector), ingresos y egresos | `josé` | `xilófono` |
| Aviso de parecidos (nombre y apellido) | `josé`, `Peña` | `xilófono`, `xilófono` |
| Marcaciones por cédula | `10` | `999999999` |
| Tipos de turno | `mañana` | `xilófono` |
| Componentes | `calle` | `xilófono` |

**Pocas** (al menos una fila y menos de las que caben en una página; se busca que dé de 5 a 20): los
términos que ya trae `medir.php`. Si en la base de producción simulada alguno da cero o llena la
página, se cambia con `buscar-pocas.php` **antes de tomar tiempos**, mirando solo el número de filas,
y se anota. Componentes y el aviso de parecidos no tienen este término. Cada búsqueda debe encontrar
**el mismo número de filas en los dos motores**; si no, se anota y se averigua por qué antes de dar
la cifra por buena.

**Los dos volúmenes**, datos inventados y semilla fija, en `doc39-pg` y `doc39-mariadb`:

| Qué | Producción (`documenta_medida_real`, base nueva) | Inventado (`documenta_medida`, ya existe) |
|---|---|---|
| Documentos, con una versión cada uno | 53.500 | 60.000 |
| Auditoría | 67.500 | 250.000 |
| Marcaciones | 37.500 | 100.000 |
| Personas de campo; cuentas | 722; 25 | 1000; 300 |
| Derivaciones; casos de CCTV; supervisiones; carpetas | 1533; 85; 1576; 726 | 5000; 5000; 3000; 500 |
| Usuarios HC, estadías, catálogo CIE-10, puntos críticos, tipos de turno | Como el inventado: en producción están vacías o no se contaron | 5000; 3000; 12.500; 200; 20 |

En la base de producción simulada, los largos de siempre **recortados al máximo medido**: nombre de
documento 72 (no 255), descripción de documento 112, descripción de auditoría 184, descripción de
derivación 4103, de CCTV 1443, de punto en supervisión 433. `documenta_medida` **no se toca** salvo
el ajuste del JIT. Nunca contra producción ni el RDS.

**Condiciones:**

- **La misma corrida:** por cada volumen, MariaDB y PostgreSQL (`= 1`, `= 0`, por defecto) se miden
  seguidos, uno tras otro, en la misma sesión y con el mismo código. Nada en paralelo.
- **Equipo libre:** sin suites, sin otros agentes y sin otra medición. Antes y después se mira que no
  haya otras consultas en las dos bases (`pg_stat_activity`, `show processlist`) ni contenedores
  cargando el equipo (`docker stats --no-stream`; no se detiene ninguno que no sea de la medición).
  Una corrida solo se descarta si hubo otra carga, **nunca por sus cifras**; se repite entera, en los
  dos motores, y se anotan las dos.
- **JIT:** en `documenta_medida_real` lo deja la migración `000002`. En `documenta_medida`, donde ya
  había corrido, se corre a mano la misma sentencia. Antes de medir, `show jit` desde una conexión
  nueva responde `off` en las dos, y se anota.
- El límite de ayudantes se pone con `alter database … set max_parallel_workers_per_gather` y se
  quita al terminar. Después de cargar, `vacuum analyze` y `analyze table`.

**«En turno» (C-22):** además de sus tres búsquedas, se mide **sin buscar nada** en MariaDB y en
PostgreSQL con 37.500 marcaciones. Sin buscar no es una búsqueda: solo se anota cuánto tarda hoy.

**Si no cumple** (cualquier búsqueda, con el volumen de producción y `= 1`): **se detiene y queda
escrito** en `tasks-entrega-1.md` (pantalla, término, filas, las dos cifras y la consulta más
lenta). No se añaden índices, extensiones ni ajustes, no se toca el código de las búsquedas y no se
repite la corrida hasta que salga. Decide José.

**Dónde queda:** tabla «Rapidez de búsqueda» de `tasks-entrega-1.md`. Los guiones siguen en
`storage/app/doc39-medicion/` (no se versionan); `generar.php` y `medir.php` se ajustan para la base
nueva (su guarda hoy solo admite `documenta_medida`), la mediana de cinco y las cifras de producción.
Las bases de medición se borran al cerrar la entrega.

### Decisión de José: JIT apagado (2026-12-26)

De las opciones que se midieron se hace **solo la b**: apagar el JIT para la cuenta de Documenta
(sección 2, paso 3; CMP-14). La **d** (contar y paginar en una consulta) queda como candidato
**C-28** y la **c** (`pg_trgm`) como **C-29**: se revisan **después del corte** (`documentos` sube
unas 1.000 filas por día). No entra la salida del índice de fechas de la auditoría. El criterio de
rapidez pasó a «1 s, o como mucho un 20 % más que MariaDB».

**Antecedente** (CMP-12, código de `e665cb1`, datos inventados, JIT activo, peor de tres, contra el
límite anterior de 1 s), en ms:

| Pantalla | PG `= 1` | PG `= 0` | PG sin límite | MariaDB |
|---|---|---|---|---|
| Documentos y carpetas | 1419 | 1266 | 1396 | 901 |
| Auditoría | 970 | 1291 | 1011 | 1151 |

Cada búsqueda son dos consultas (el conteo de la paginación y la página). En documentos las dos
recorren la tabla y el JIT suma 308 de los 686 ms de la página. En auditoría, con pocas
coincidencias, la página recorre hacia atrás `auditorias_dependencia_id_created_at_index` y lee la
tabla entera. Con el JIT apagado, en pantalla y `= 1` (una tanda): documentos 818 / 892 / 449 ms y
auditoría 1201 / 369 / 426 (con pocas / muchas / ninguna).

**Para cuando se retomen C-28 y C-29** (medido en el arquitecto, solo consultas, `= 1`, peor de tres;
documentos / auditoría): como está, 1536 / 1164; JIT apagado, 758 / 1258; contar y paginar apartando
primero las coincidencias (`with c as materialized (…)` y `count(*) over()`) con JIT apagado, 475 /
481; `pg_trgm` con JIT apagado y las dos consultas de hoy, 698 / 971 (solo los índices no bastan:
la página sigue en el índice de fechas); las dos cosas, 352 / 247. `pg_trgm` son 5 índices (unos
50 MB), otra extensión y una función inmutable propia que llame a
`public.unaccent('public.unaccent', texto)`; AWS no lo ha nombrado.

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
CMP-01 -> CMP-02 -> [qa 1] -> CMP-03 | CMP-04 -> [qa 2] -> CMP-05 -> [qa 3a]
-> CMP-06 -> CMP-07 -> CMP-08 -> [qa 3b] -> CMP-09 -> CMP-11 -> [qa 4] -> CMP-12
-> CMP-14 -> CMP-15 -> [qa final, antes del PR] -> commit local
CMP-10 fue en la pasada 1. CMP-13, cuando exista el flujo.
```

- **Hechas y revisadas, con commit local:** CMP-01 a 11 (pasada 1, `2fe1910`; 2, `2e291ee`;
  3a, `dff3b98`; 3b, `24a9d47`; 4, `e665cb1`).
- **Pasada 3b:** CMP-06, 07 y 08. **Pasada 4:** CMP-09 y 11 (hechas y revisadas, commit `e665cb1`).
  CMP-12 tiene commit (`8b6e83f`). **Cierre:** CMP-14 (JIT) y CMP-15 (medición, 2026-12-26: la rapidez
  **cumple**) están hechas; faltan la `qa` final y el commit. `qa` corre las tres suites completas,
  porque cambia una migración.
- CMP-07 y CMP-08 comparten `Livewire\Turnos\PuntosCriticos`; CMP-06 cambia además las tablas que
  tocan las dos, y CMP-09 controladores que tocó CMP-06: van en ese orden.
- `qa` va antes de cada commit, con la spec y la lista de archivos, y corre SQLite y las pruebas de
  lo tocado en los dos motores. En la 3b corre además `CopiarDatosTest` y `test_ca01_…` sobre una
  base PostgreSQL creada con `LC_COLLATE` y `LC_CTYPE` «C». Suite completa en los tres: tras qa 1,
  tras qa 3b y en CMP-12, una tras otra.

## 7. Rama y git

**Se construye en esta rama, `feature/doc39-mudanza-aws`**; las entregas siguientes, cada una en la
suya. Los agentes no hacen commit.

- **Desde el 2026-12-26** (José): la sesión principal hace **un commit local por cada pasada de `qa`
  aprobada**, solo con los archivos de esa pasada y la firma del proyecto. **Ningún push ni PR.** Si
  no puede hacer el commit, sigue y guarda las huellas de cada pasada para que José lo haga.
- El push y el PR a `develop` los pide José al volver, con `origin/develop` traído antes.

Después de `develop`, **ver el sitio de pruebas funcionando** (constitución VIII) y recién ahí el PR
a `main`. Ojo: ese PR lleva todo lo que `develop` tenga y `main` no (hoy, parte de DOC-37).

## 8. Riesgos y vuelta atrás

| Riesgo | Qué se hace |
|---|---|
| **Trampa de `migrations`:** en MariaDB las dos migraciones quedan anotadas sin haber hecho nada. Si esa tabla se copiara, PostgreSQL quedaría sin la intercalación | La herramienta no la copia; la base destino se crea con `migrate`; `test_ca36_…` y la consulta de la guía §2.5 lo comprueban |
| Una columna de texto nueva, o un `->change()`, pierde la regla y SQLite y MariaDB no lo ven | `test_ca36_…` en PostgreSQL. Sin CI, solo se nota al correr a mano: por eso CMP-13 |
| Numerar pone en cola a quien registra: en PostgreSQL solo entre registros de la misma tabla y dependencia; en MariaDB, como hoy, sobre el último caso, también frente a quien lo atiende | Aceptado. **Volver a revisar con S3** (entrega 3): guardar archivos alarga el turno, sobre todo en la carga masiva |
| Código nuevo que numere o cuente bloqueando filas, o que bloquee una fila a la que otros apuntan con llave foránea, repite el bloqueo mutuo, y SQLite no lo ve | Las pruebas de dos procesos; la regla va en `docs/COMPATIBILIDAD-MOTORES.md` (CMP-11) |
| **MariaDB, tres o más registros de casos a la vez** pueden agotar los tres intentos: error 500 (`1213`), sin caso a medias ni archivo suelto. Medido en CMP-12: con 5 a la vez, **68 de 180** con `1213` (derivación, 33 de 90; CCTV, 35 de 90); con tres, 0 de 108; con dos, 0 de 120. En PostgreSQL, 0 de 600 con cinco a la vez. Ya pasa en producción, con un solo intento | **Aceptado por José** (2026-12-26). La condición de PostgreSQL se cumple. Posible arreglo para después, **sin probar**: más intentos o una espera aleatoria entre ellos |
| El reintento también actúa ante `Lock wait timeout`: en MariaDB una petición puede esperar unos 150 s en vez de 50. Si el servidor web corta antes, la persona ve un 504 y el caso puede crearse después; al reenviar no se duplica (`clave_formulario` única), al abrir «Nuevo caso» otra vez sí puede quedar repetido | Aceptable según qa: exige un bloqueo de más de 50 s y la carga masiva está cerrada. **Repasar con S3** (entrega 3) |
| Archivo suelto (ya existía): la ruta se anota en `$rutas` cuando `guardarSoporte()` o `documento()` ya terminaron. Si el bloqueo mutuo salta al insertar la versión, después de `storeAs` (`AlmacenamientoDocumentos`), nadie borra el archivo; con el reintento la petición termina bien y sobra sin que se note | Muy improbable. No se arregla aquí (`AlmacenamientoDocumentos` no está en el plan). Candidato |
| **Ya existe en producción, no lo cambia la entrega:** en MariaDB, desactivar una sede mientras se registra un egreso en ella puede dar `1213`; pierde la desactivación (error 500) y el egreso se guarda | No se toca (reproducido). Candidato para después |
| El middleware de direcciones corre en todas las rutas web: un identificador válido podría dar 404 | `test_ca35_…` recorre las direcciones reales, también QR y vía pública |
| En PostgreSQL, un `?carpeta=` con el uuid en mayúsculas no encuentra la carpeta; en MariaDB sí | Menor: ninguna dirección que genera la aplicación va así. Candidato en la spec |
| Buscar el aviso con `like` depende de cómo se escribe el JSON | `test_ca30_…`, con casos cuyos números sean prefijo uno de otro (5 y 51) |
| Un error de la copia en MariaDB puede imprimir el valor repetido (un correo) | La salida de la copia no se pega en documentos ni en IA externas |
| **`unaccent` en otra base** (la de producción, aún por crear): que la cuenta de Documenta no tenga `CREATE` en ella | En `cem-prod-db` AWS confirma que está disponible y que la cuenta, dueña de su base, puede crearla (2026-12-26). La migración falla con un mensaje claro antes de cambiar nada |
| **La intercalación ICU no determinista no se ha creado en el RDS** (18.3; aquí todo se probó en 18.7) | Por confirmar con AWS o al correr ahí la primera migración |
| **Rapidez de documentos y auditoría:** con el límite anterior (1 s) no cumplían. Con el criterio nuevo y el JIT apagado **cumplen** (CMP-15, 2026-12-26, volumen de producción). La más ajustada, documentos: 658 ms en PostgreSQL frente a 908 en MariaDB, con un tope de 1090 | Medido; cifras completas en `tasks-entrega-1.md`, «Rapidez de búsqueda» |
| **El `ALTER ROLE` del JIT en el RDS:** no se ha probado allí; tampoco se sabe si el RDS trae el JIT activo | La migración avisa y sigue; la guía manda comprobar `show jit`. Por confirmar con AWS |
| **El planificador estima mal las búsquedas** (1250 filas donde hay 12) y elige el índice de fechas en una lista paginada. **Se buscó en todas las listas** (CMP-12, término de 5 a 20 filas; componentes no, tiene 6) **y solo apareció en auditoría**; las demás no pasan de 1 s. Puede aparecer en otra cuando crezca su tabla | CMP-15 volvió a medir las pantallas con el volumen de producción, también con pocas coincidencias, y cumplen (`tasks-entrega-1.md`, «Rapidez de búsqueda») |
| `Marcador` (`ultimaDe`, `vecina`) y `Novedades::entradaDe` eligen una marca por `marcada_at` sin desempate: con dos marcas a la misma hora, cada motor puede elegir una distinta | No son listas (fuera de CA-37) y deciden reglas de turnos: no se tocan aquí. Candidato C-25 de la spec (v0.18) |
| La búsqueda nueva no usa índices; crece con las filas (`documentos`, unas 1.000 por día). Al corte tendría unas 73.000 a 89.000, por encima de lo medido (spec, «Contradicciones y riesgos») | Medida con el volumen de producción (CMP-15): cumple. Índices o contar y paginar, después del corte (C-28, C-29) |
| Un `like` nuevo directo sobre columnas con la intercalación vuelve a ser lento, y ni SQLite ni los datos de demostración lo muestran | La macro, su prueba estática y `docs/COMPATIBILIDAD-MOTORES.md` |
| En PostgreSQL, «¡» y «!» se encuentran entre sí al buscar, como «é» y «e»; en MariaDB no | Diferencia conocida |
| En un buscador que no escapa, `\` tecleado justo antes de un carácter que `unaccent` vuelva `%` o `_` deja un comodín suelto | Diferencia conocida: no da error ni salta permisos |

### Hallazgos fuera de la entrega 1

No se resuelven aquí. La sesión principal los pasa al `especificador` y a José.

- **«En turno» en MariaDB, el motor que usa hoy producción:** 4762 ms en CMP-12, con 20 tipos de turno
  y 100 000 marcaciones inventadas. Pesa la subconsulta correlacionada de
  `Marcacion::entradasAbiertas()`, no la búsqueda. Producción tiene 37.470 marcaciones: CMP-15 lo midió
  con ese volumen, sin buscar nada: 1368 ms de mediana en MariaDB y 526 ms en PostgreSQL (C-22).
- **`PoliticaDatosSeeder` está roto:** usa `App\Models\PoliticaDatos`, que no existe. La medición lo
  omitió.

**Vuelta atrás.** Nada cambia datos ni esquema en MariaDB: se revierte el PR (`git revert`) y se
despliega. Las dos filas que quedan en `migrations` no estorban. En PostgreSQL las dos migraciones
se revierten con `migrate:rollback` (la extensión `unaccent` se queda; si algún número pasa de 32 767, volver a `smallint` falla a
propósito). `datos:copiar` no corre solo.
