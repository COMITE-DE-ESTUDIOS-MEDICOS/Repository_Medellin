# DOC-39, entrega 1 «Compatibilidad con los dos motores»: tareas

Plan: [plan-entrega-1.md](plan-entrega-1.md). Spec: [spec.md](spec.md) v0.19. Las pruebas nuevas van
en `tests/Feature/Compatibilidad/`. Toda tarea termina con sus pruebas en SQLite, MariaDB 10.11 y
PostgreSQL 18 (con `--filter`) y con Pint sobre sus archivos. Ningún agente hace commit: la sesión
principal hace uno local por cada pasada de `qa` aprobada (plan §7).
**Quién:** todo es backend; no hay tareas de frontend.

| Tarea | Qué | CA | Quién | Estado |
|---|---|---|---|---|
| CMP-01 | Paso 0 (J3 y «Pruebas»): `TestCase` (`set_time_limit(0)`, `assertMismosDatos`), cuatro pruebas de Usuarios HC y `QaCie03Test`. Sin dependencias | CA-33 | backend | Hecha (2026-12-25): qa 1 lista, commit `2fe1910`; la suite completa ya no se corta (MariaDB 9 min 30 s) |
| CMP-02 | Paso 1 (A y J1): `Dependencia::ultimoNumero`, los tres controladores que numeran, `SedesIngresos::cambiarActiva`, `EnlaceTest` de CCTV. Pruebas `test_ca34_el_consecutivo_ignora_los_casos_sin_numero` (derivación, CCTV y carga masiva, con y sin nodo) y `test_ca09_los_codigos_de_los_casos_siguen_sin_repetirse`. **Corrección tras qa 1 (plan §2, paso 1):** no bloquear la dependencia (bloqueo consultivo en PostgreSQL, `max()` bloqueante como hoy en MariaDB), tres intentos de transacción al numerar, sede sin bloquear estadías en PostgreSQL, y las pruebas de dos procesos y de segunda dependencia. Tras CMP-01 | CA-09, CA-22, CA-34 | backend | Hecha (2026-12-25): qa 1 lista (veredicto final tras dos ajustes de pruebas), commit `2fe1910` |
| CMP-03 | Paso 2 (B): retiro de avisos, `casos_escalados is true`, ficha repetida (`23505`). Pruebas `test_ca30_atender_retira_los_avisos_del_caso_en_postgresql`, `test_ca40_la_analitica_cuenta_los_casos_escalados`, `test_ca10_ficha_repetida_a_la_vez_da_el_mensaje`. Tras CMP-02 | CA-10, CA-30, CA-40 | backend | Hecha (2026-12-26): qa 2 lista (veredicto final tras dos ajustes de pruebas), commit `2e291ee` |
| CMP-04 | Paso 2 (B y J2): `ValidarLlavesDeRuta`, `bootstrap/app.php`, `Carpeta::conUuid` y sus tres controladores, 404 en `DerivacionController::archivo`; anotar qué responde hoy MariaDB a un número con letras. Pruebas `test_ca07_una_direccion_mal_escrita_da_no_encontrado` y `test_ca35_las_direcciones_validas_no_cambian`. Tras CMP-02, en paralelo con CMP-03 | CA-07, CA-35 | backend | Hecha (2026-12-26): qa 2 lista (veredicto final; también `?carpeta[]=` y `?q[]=`), commit `2e291ee` |
| CMP-05 | Paso 3 (C): migración `2026_12_26_000001` de números sin signo; comparar la lista con las columnas `unsigned` de MariaDB; adaptar `VersionadoTest` y `UsuariosHcModeloTest` (punto de guardado). Prueba `test_ca31_los_numeros_sin_signo_se_validan_igual_en_postgresql`. Tras CMP-03 y 04 | CA-31 | backend | Hecha (2026-12-26): qa 3a lista, sola y sin CMP-06 (SQLite suite completa 1492, 0 fallas), commit `dff3b98` |
| CMP-06 | Paso 3 (D), **opción d** (plan §2, «La búsqueda»). **Ya existen, sin commit**, cuatro archivos: `app/Support/IntercalacionPostgres.php` (queda igual; se ajusta su comentario: las búsquedas van por la macro), `database/migrations/2026_12_26_000002_…` (suma `create extension if not exists unaccent` con mensaje claro si falla; `down` no la borra), `IntercalacionTest.php` (se amplía) y `MigracionesSoloPostgresqlTest.php` (igual). **Se suma:** macros `whereTexto` y `orWhereTexto` (`lower(unaccent(col::text collate "default"))` en PostgreSQL; `like` de hoy en los demás); las 35 comparaciones de los 13 archivos; las 4 columnas `->searchable()` con `query:` (`$query`, `$search`); `Documento::patronLike` y `ESCAPE_LIKE` públicos y fuera `comparacionLike`. **Pruebas:** `test_ca01_los_buscadores_…` con un texto **guardado** en mayúsculas con tilde y ñ («JOSÉ PEÑA») y, una vez, sobre una base con `LC_CTYPE` «C»; `test_ca01_ninguna_busqueda_usa_like_fuera_de_la_macro` (plan §2: `like`, `searchable()` sin `query:`, y muestra que lo detecta); `test_ca01_sin_permiso_para_crear_unaccent_la_migracion_falla_con_un_mensaje_claro` (solo PostgreSQL); `test_ca02_los_signos_se_buscan_como_texto` también en una columna de Filament; `test_ca03_…`, `test_ca04_…`, `test_ca11_…`, `test_ca36_…` y `test_ca32_las_migraciones_no_hacen_nada_fuera_de_postgresql` se conservan. **Medición** de rapidez una vez (plan §4), ninguna búsqueda sobre 1 s | CA-01 a 04, 11, 32, 36 | backend | Hecha (2026-12-26): qa 3b lista en la segunda vuelta (corregido «¡» y los demás signos que `unaccent` vuelve `!`, `%`, `_` o `\`; prueba del SQL de la macro), commit de la pasada 3b. **La medición no cumple 1 s en documentos ni auditoría: decide José** (plan §4) |
| CMP-07 | Guardados a la vez en grupos de custodia, tipos de documento, puntos críticos, tipos de turno y cuentas (correo, documento, alias): mensaje de la regla en vez de error. No está en el piloto. Amplía `test_ca03_…`. Tras CMP-06 | CA-03 | backend | Hecha (2026-12-26): qa 3b lista en la segunda vuelta (corregido el 500 en MariaDB al dar acceso a la vez desde dos dependencias: la transacción se repite una vez), commit de la pasada 3b |
| CMP-08 | Vacíos donde hoy al ordenar: último acceso (`Livewire\Usuarios`), comuna (`SeguridadCctv\Casos`), nodo (`Turnos\PuntosCriticos`). Amplía `test_ca04_…` subiendo y bajando. No está en el piloto. Tras CMP-07 | CA-04 | backend | Hecha (2026-12-26): qa 3b lista, commit de la pasada 3b |
| CMP-09 | Paso 4 (I): desempate por `id` en los 11 controladores, más `Jornadas` y las tablas agrupadas de supervisión y derivaciones, y dos más (plan §2, paso 4): «nodos sin responder» (`orderBy('id')` en `pendientes`) y la ficha de persona de campo (`ultimaId` y marcas sueltas, desempate por `id`). Prueba `test_ca37_los_empates_salen_siempre_igual` (pantalla, Excel y dos páginas sin repetir ni faltar; también una tabla de Filament). Tras CMP-08 y la qa 3b | CA-37 | backend | Hecha (2026-12-26): qa 4 lista en la segunda vuelta (sumados el Excel «Resumen mensual» de marcaciones, las anuladas y las novedades de la ficha), commit de la pasada 4 |
| CMP-10 | Paso 5 (H): `datos:copiar`, conexión `copia`, leer solo la base de la conexión en MySQL y MariaDB. Pruebas `test_ca38_la_copia_queda_igual_de_ida_y_de_vuelta` y `test_ca39_la_copia_no_deja_datos_a_medias` (con las 9 del piloto y que no salga la contraseña). Tras CMP-01; en paralelo con el resto | CA-38, CA-39 | backend | Hecha (2026-12-25): qa 1 lista (veredicto final), commit `2fe1910`; `CopiarDatosTest` se repite en la qa 3b (con CMP-06) y la copia en CMP-12 |
| CMP-11 | `pdo_pgsql` en la lista de producción de `CLAUDE.md` (**con autorización de José**) y `docs/COMPATIBILIDAD-MOTORES.md`: toda búsqueda de texto usa la macro, nunca `like` directo; la extensión `unaccent`; el `CHECK` en cada columna «sin signo» nueva; las variables `COPIA_DB_*`. Tras CMP-09 (y CMP-06 y 10) | Alcance de la entrega | backend | Hecha (2026-12-26): qa 4 lista en la segunda vuelta (corregido `COPIA_DB_URL`: con PostgreSQL también va `COPIA_DB_CONNECTION=pgsql`), commit de la pasada 4 |
| CMP-12 | Verificación (plan §4): tres suites completas con sus omitidas, CA-32 sobre MariaDB con datos, `datos:copiar` de ida y vuelta, simultaneidad, **cinco casos a la vez en PostgreSQL (si falla alguno, se detiene y se escribe)**, **rapidez con volumen y datos inventados** (plan §4: 60 000 documentos, 250 000 de auditoría; ninguna sobre 1 s), resultados aquí y constancia de las copias en el historial de la spec (la escribe el `especificador`). Tras CMP-09, 10 y 11 | CA-01, 09, 22, 32, 33, 38 | backend | **Verificada salvo la rapidez** (2026-12-26; qa final): tres suites completas sin fallas (1512 en cada motor), CA-32, ida y vuelta de `datos:copiar`, simultaneidad y cinco a la vez en PostgreSQL (0 de 600); constancia de las copias en la spec v0.19. **La rapidez no cumple 1 s y espera la decisión de José** (plan §4, «Decisión pendiente»): documentos 1419 ms y auditoría hasta 1291 ms con datos inventados |
| CMP-13 | Flujo «Pruebas» con PostgreSQL 18 y MariaDB 10.11 (plan §5). **Bloqueada** hasta que `chore/ci-runner-propio` esté en `develop`; no detiene la entrega | CA-21, CA-16 | backend | Bloqueada |

**Pasadas de `qa`** (plan §6): 1 (CMP-01, 02 y 10), 2 (CMP-03 y 04), 3a (CMP-05 sola) y 3b
(CMP-06, 07 y 08, commit `24a9d47`) y 4 (CMP-09 y 11), hechas. **Final:** CMP-12, antes del PR.

**Suites completas tras qa 1** (2026-12-26, sobre una copia idéntica a los archivos de la pasada 1):
SQLite 1482 pruebas, 0 fallas, 9 omitidas (2 min 31 s); MariaDB 10.11 1482, 0 fallas, 3 omitidas
(9 min 31 s); PostgreSQL 18 1482, 13 errores y 14 fallas (8 min 41 s), todas de tareas siguientes:
`boolean = integer` y `text ->>` (CMP-03), número fuera de rango en bigint (CMP-04), `65535` en
smallint (CMP-05), sus cascadas `25P02` y buscar por nombre (CMP-06). Ninguna de la pasada 1.

**Suites completas tras qa 3b** (2026-12-26, sobre una copia idéntica al commit `24a9d47`): SQLite
1510 pruebas, 0 fallas, 24 omitidas (4 min 23 s); MariaDB 10.11 1510, 0 fallas, 7 omitidas (11 min
52 s); **PostgreSQL 18 1510, 0 fallas**, 1 omitida (11 min 29 s). Omitidas en MariaDB: 6 propias de
PostgreSQL (macro, `unaccent`, intercalación, secuencias de la copia) y el cruce de sede y egreso
(1213 ya hoy, plan §8). En PostgreSQL: `test_ca32_…`, porque allí las migraciones sí actúan. En
SQLite: las de motor (tildes, intercalación, simultaneidad, bloqueo, copia, números sin signo).

## Verificaciones (las llena CMP-12)

| Qué | SQLite | MariaDB 10.11 | PostgreSQL 18 |
|---|---|---|---|
| Suite completa (pruebas, fallas, omitidas y por qué) | 1512 pruebas, 0 fallas, 24 omitidas (tildes, intercalación, simultaneidad, bloqueo, copia y números sin signo, que SQLite no tiene); 4 min 25 s. 2026-12-26, copia idéntica a `e665cb1` | 1512, 0 fallas, 7 omitidas (6 propias de PostgreSQL y el cruce de sede y egreso, plan §8); 12 min 5 s | **1512, 0 fallas**, 1 omitida (`test_ca32_…`: allí las migraciones sí actúan); 13 min 34 s |
| CA-09 y CA-03 con dos procesos a la vez | no aplica | Cumple (2026-12-26): dos registros a la vez, 0 errores de 120; registrar mientras se atiende el último, 0 de 72; ficha repetida (CA-10), 10 de 10 con su mensaje; los seis guardados de CA-03, 30 de 30 con su mensaje. Sin repetidos, casos a medias, archivos sueltos ni sede inactiva con gente. Tres a la vez, 0 de 108. Cruce de sede y egreso: 5 de 5 con `1213` en la desactivación, el riesgo ya existente (plan §8) | Cumple (2026-12-26): dos registros, 0 de 120; registrar mientras se atiende, 0 de 72; CA-10, 10 de 10; CA-03, 30 de 30. Sin repetidos, casos a medias, archivos sueltos ni sede inactiva con gente (cruces con ingreso y egreso, 25 de 25 sin error). Tres a la vez, 0 de 108 |
| CA-32: esquema y datos sin cambios | no aplica | Cumple (2026-12-26): base migrada y sembrada con `origin/develop` (`273d71b`), después migrada con la rama. Esquema, `CHECKSUM TABLE` de las tablas y volcado de datos iguales salvo `migrations` (dos filas nuevas y su contador, 68 a 70) | no aplica |
| CA-38: ida y vuelta (tablas, filas, tiempo) | no aplica | Cumple (2026-12-26). Vuelta, desde PostgreSQL a una MariaDB vacía: 46 tablas, 901 filas, 3,4 s; todo coincide. Frente al origen, el volcado solo suma las dos filas creadas en PostgreSQL. Con otra base ajena en el servidor | Cumple (2026-12-26). Ida, desde MariaDB: 46 tablas, 899 filas, 4,9 s; todo coincide. Horas de marcaciones iguales en las tres bases (contenedores en UTC). 19 tablas viajaron vacías (los sembradores no las llenan) |
| Cinco casos a la vez, derivación y CCTV (registros con error) | no aplica | no se exige. Medido (2026-12-26): **68 de 180** con `1213` (derivación 33 de 90, CCTV 35 de 90), sin casos a medias, repetidos ni archivos sueltos | Cumple (2026-12-26): **0 de 600** (primer caso y con uno previo; pausas 0, 0,05 y 1 s) y 0 de 180 en la tanda del punto 4 |
| Antes de `main`: repetida con `develop` al día | | | |

### Rapidez de búsqueda (plan §4; datos inventados, umbral 1 s en PostgreSQL)

Pantalla completa, peor de tres. PostgreSQL con un proceso paralelo; entre paréntesis, sin límite.

| Pantalla | CMP-06 PostgreSQL | CMP-12 PostgreSQL | CMP-12 MariaDB 10.11 (referencia) |
|---|---|---|---|
| Documentos y carpetas | **1345 ms** (**1413**) | **1419 ms** (0: **1266**; sin límite: **1396**) | 901 ms |
| Auditoría | **1138 ms** (**1001**) | 970 ms (0: **1291**; sin límite: **1011**) | **1151 ms** |
| Derivaciones | 471 ms (540) | 413 ms (0: 421; sin límite: 455) | 264 ms |
| Seguridad CCTV | 442 ms (442) | 455 ms (0: 523; sin límite: 484) | 522 ms |
| Supervisión | 234 ms (143) | 135 ms (0: 139; sin límite: 140) | 145 ms |
| Personas de campo | 71 ms (74) | 73 ms (0: 71; sin límite: 69) | 66 ms |
| Marcaciones por cédula | 109 ms (113) | 111 ms (0: 109; sin límite: 106) | 262 ms |
| En turno | **2144 ms** (**2267**) | 340 ms (0: 406; sin límite: 410) | **4762 ms** |
| Usuarios | 76 ms (78) | 79 ms (0: 98; sin límite: 97) | 96 ms |
| Usuarios HC (lista y selector) | 159 ms (138) | 168 ms (0: 168; sin límite: 167) | 119 ms |
| Catálogo CIE-10 | 59 ms (56) | 51 ms (0: 52; sin límite: 51) | 45 ms |
| Componentes, puntos críticos, tipos de turno | 92 ms (99) | 115 ms (0: 87; sin límite: 111) | 81 ms |
| Ingresos y egresos (lista) | 233 ms (237) | 195 ms (0: 183; sin límite: 183) | 173 ms |

Las columnas de CMP-12 dan el peor caso de cada pantalla e incluyen el término de pocas coincidencias (5 a 20 filas); componentes no lo tiene (son 6 filas). CMP-06 lo midió sin ese término.
