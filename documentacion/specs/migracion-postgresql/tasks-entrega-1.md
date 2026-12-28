# DOC-39, entrega 1 «Compatibilidad con los dos motores»: tareas

Plan: [plan-entrega-1.md](plan-entrega-1.md). Spec: [spec.md](spec.md) v0.21. Las pruebas nuevas van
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
| CMP-06 | Paso 3 (D), **opción d** (plan §2, «La búsqueda»). **Ya existen, sin commit**, cuatro archivos: `app/Support/IntercalacionPostgres.php` (queda igual; se ajusta su comentario: las búsquedas van por la macro), `database/migrations/2026_12_26_000002_…` (suma `create extension if not exists unaccent` con mensaje claro si falla; `down` no la borra), `IntercalacionTest.php` (se amplía) y `MigracionesSoloPostgresqlTest.php` (igual). **Se suma:** macros `whereTexto` y `orWhereTexto` (`lower(unaccent(col::text collate "default"))` en PostgreSQL; `like` de hoy en los demás); las 35 comparaciones de los 13 archivos; las 4 columnas `->searchable()` con `query:` (`$query`, `$search`); `Documento::patronLike` y `ESCAPE_LIKE` públicos y fuera `comparacionLike`. **Pruebas:** `test_ca01_los_buscadores_…` con un texto **guardado** en mayúsculas con tilde y ñ («JOSÉ PEÑA») y, una vez, sobre una base con `LC_CTYPE` «C»; `test_ca01_ninguna_busqueda_usa_like_fuera_de_la_macro` (plan §2: `like`, `searchable()` sin `query:`, y muestra que lo detecta); `test_ca01_sin_permiso_para_crear_unaccent_la_migracion_falla_con_un_mensaje_claro` (solo PostgreSQL); `test_ca02_los_signos_se_buscan_como_texto` también en una columna de Filament; `test_ca03_…`, `test_ca04_…`, `test_ca11_…`, `test_ca36_…` y `test_ca32_las_migraciones_no_hacen_nada_fuera_de_postgresql` se conservan. **Medición** de rapidez una vez (plan §4), con el límite de entonces (1 s) | CA-01 a 04, 11, 32, 36 | backend | Hecha (2026-12-26): qa 3b lista en la segunda vuelta (corregido «¡» y los demás signos que `unaccent` vuelve `!`, `%`, `_` o `\`; prueba del SQL de la macro), commit de la pasada 3b. La medición no cumplía el límite de entonces (1 s) en documentos ni auditoría; José cambió el criterio (CMP-14 y 15) |
| CMP-07 | Guardados a la vez en grupos de custodia, tipos de documento, puntos críticos, tipos de turno y cuentas (correo, documento, alias): mensaje de la regla en vez de error. No está en el piloto. Amplía `test_ca03_…`. Tras CMP-06 | CA-03 | backend | Hecha (2026-12-26): qa 3b lista en la segunda vuelta (corregido el 500 en MariaDB al dar acceso a la vez desde dos dependencias: la transacción se repite una vez), commit de la pasada 3b |
| CMP-08 | Vacíos donde hoy al ordenar: último acceso (`Livewire\Usuarios`), comuna (`SeguridadCctv\Casos`), nodo (`Turnos\PuntosCriticos`). Amplía `test_ca04_…` subiendo y bajando. No está en el piloto. Tras CMP-07 | CA-04 | backend | Hecha (2026-12-26): qa 3b lista, commit de la pasada 3b |
| CMP-09 | Paso 4 (I): desempate por `id` en los 11 controladores, más `Jornadas` y las tablas agrupadas de supervisión y derivaciones, y dos más (plan §2, paso 4): «nodos sin responder» (`orderBy('id')` en `pendientes`) y la ficha de persona de campo (`ultimaId` y marcas sueltas, desempate por `id`). Prueba `test_ca37_los_empates_salen_siempre_igual` (pantalla, Excel y dos páginas sin repetir ni faltar; también una tabla de Filament). Tras CMP-08 y la qa 3b | CA-37 | backend | Hecha (2026-12-26): qa 4 lista en la segunda vuelta (sumados el Excel «Resumen mensual» de marcaciones, las anuladas y las novedades de la ficha), commit de la pasada 4 |
| CMP-10 | Paso 5 (H): `datos:copiar`, conexión `copia`, leer solo la base de la conexión en MySQL y MariaDB. Pruebas `test_ca38_la_copia_queda_igual_de_ida_y_de_vuelta` y `test_ca39_la_copia_no_deja_datos_a_medias` (con las 9 del piloto y que no salga la contraseña). Tras CMP-01; en paralelo con el resto | CA-38, CA-39 | backend | Hecha (2026-12-25): qa 1 lista (veredicto final), commit `2fe1910`; `CopiarDatosTest` se repite en la qa 3b (con CMP-06) y la copia en CMP-12 |
| CMP-11 | `pdo_pgsql` en la lista de producción de `CLAUDE.md` (**con autorización de José**) y `docs/COMPATIBILIDAD-MOTORES.md`: toda búsqueda de texto usa la macro, nunca `like` directo; la extensión `unaccent`; el `CHECK` en cada columna «sin signo» nueva; las variables `COPIA_DB_*`. Tras CMP-09 (y CMP-06 y 10) | Alcance de la entrega | backend | Hecha (2026-12-26): qa 4 lista en la segunda vuelta (corregido `COPIA_DB_URL`: con PostgreSQL también va `COPIA_DB_CONNECTION=pgsql`), commit de la pasada 4 |
| CMP-12 | Verificación (plan §4): tres suites completas con sus omitidas, CA-32 sobre MariaDB con datos, `datos:copiar` de ida y vuelta, simultaneidad, **cinco casos a la vez en PostgreSQL (si falla alguno, se detiene y se escribe)**, **rapidez con volumen** (pasa a CMP-15), resultados aquí y constancia de las copias en el historial de la spec (la escribe el `especificador`). Tras CMP-09, 10 y 11 | CA-01, 09, 22, 32, 33, 38 | backend | **Verificada salvo la rapidez** (2026-12-26; qa final): tres suites completas sin fallas (1512 en cada motor), CA-32, ida y vuelta de `datos:copiar`, simultaneidad y cinco a la vez en PostgreSQL (0 de 600); constancia de las copias en la spec v0.19. Commit `8b6e83f`. La rapidez no cumplía el límite de entonces (1 s: documentos 1419 ms, auditoría hasta 1291 ms, datos inventados); se cierra con CMP-14 y CMP-15 |
| CMP-13 | Flujo «Pruebas» con PostgreSQL 18 y MariaDB 10.11 (plan §5). **Bloqueada** hasta que `chore/ci-runner-propio` esté en `develop`; no detiene la entrega | CA-21, CA-16 | backend | Bloqueada |
| CMP-14 | **JIT apagado** (plan §2, paso 3, «El JIT»). En `2026_12_26_000002`, solo `pgsql`: al final del `up()`, `alter role current_user in database <current_database()> set jit = off` por SQL dinámico (bloque `do`), dentro de su propio `DB::transaction` (punto de guardado) con el `catch` fuera: **sin permiso, avisa y sigue** (consola y `Log::warning`, con base, cuenta, la sentencia para un administrador y `show jit`). En el `down()`, `reset jit` de la misma forma, antes de `revertir()`. Siguen siendo dos migraciones (CA-32 y `test_ca32_…` sin cambios). **Pruebas, solo PostgreSQL:** `test_ca01_la_cuenta_de_documenta_busca_sin_jit`: quita primero el ajuste (`reset jit`; sobrevive a `migrate:fresh` y haría pasar la prueba sola), migra sin transacción abierta (forma de `DosProcesosTestCase`), comprueba en una **conexión nueva** que `show jit` es `off`, y que tras el `down()` de `000002` otra conexión nueva ya no tiene el ajuste en `pg_db_role_setting`. Debe fallar si se quita la sentencia (comprobarlo una vez). `test_ca01_sin_permiso_para_apagar_el_jit_la_migracion_avisa_y_sigue`: fallo provocado en esa sentencia (por ejemplo, `beforeExecuting` que ponga `transaction_read_only` dentro del punto de guardado); termina sin excepción, la intercalación queda aplicada y sale el aviso. **Guía:** la subsección del JIT en `docs/COMPATIBILIDAD-MOTORES.md`, con `show jit` (contenido en el plan). Tres suites con `--filter` y Pint. Tras CMP-12; no en paralelo con CMP-15 | PA-04; CA-01, 32 | backend | Hecha (2026-12-26), sin commit y pendiente de la qa final: `JitApagadoTest` (archivo nuevo); `Compatibilidad/` sin fallas en SQLite (58 pruebas, 25 omitidas), MariaDB (58, 9) y PostgreSQL (58, 1); Pint limpio. También sin superusuario. Una cuenta siempre puede cambiar sus propios valores: el fallo de la sentencia solo se puede provocar (solo lectura en la prueba; bloqueo del catálogo a mano) |
| CMP-15 | **Medición de rapidez con la regla del plan §4** (fijada antes de medir): base nueva `documenta_medida_real` (53.500 documentos, 67.500 de auditoría, 37.500 marcaciones) y `documenta_medida` (referencia), en `doc39-pg` y `doc39-mariadb`; muchas, pocas y ninguna coincidencia; mediana de cinco; decide PostgreSQL con `max_parallel_workers_per_gather = 1` contra MariaDB con el volumen de producción (`= 0` y por defecto, referencia); JIT apagado y comprobado; equipo libre. Cada búsqueda: 1 s o menos, o como mucho 1,2 veces MariaDB. «En turno» sin buscar, en los dos motores (C-22). Llena las tablas de abajo. **Si no cumple, se detiene y queda escrito.** Ajusta los guiones de `storage/app/doc39-medicion/` (no se versionan). Tras CMP-14 | PA-04, CMP-12 de la spec | backend | Hecha (2026-12-26), sin commit y pendiente de la qa final: con el volumen de producción cumplen todas las búsquedas en los dos motores; con el inventado (referencia) tres no. Cifras abajo; crudos en `storage/app/doc39-medicion/resultado-cmp15-*.json` |
| CMP-16 | **Medición de crecimiento (solo medir, sin código)**, con la forma de datos y la regla del plan §4, «Medición de crecimiento» (fijada antes de medir): bases nuevas `documenta_medida_corte` y `documenta_medida_6m` en `doc39-pg` y `doc39-mariadb`; documentos y carpetas, auditoría, «En turno» y marcaciones; testigo de velocidad; referencia de contar y paginar en una consulta (SQL a mano). Llena las tablas de «Medición de crecimiento», abajo, con las marcas «pasa de 1 s» y PA-04. Ajusta los guiones de `storage/app/doc39-medicion/` (no se versionan). Sin cambios en la aplicación ni en las bases de CMP-15. Tras CMP-15; con el equipo libre, nada en paralelo | ninguno: dato para que José decida (C-28) | backend | **Medida, sin corrida válida** (2026-12-26): ni en la tarde (9 del corte, 3 de seis meses) ni de noche con el equipo libre (3 y 3) salió una; todas las descartó el testigo, que antes de medir, sin suites pero con `cai-scheduler-1` activo, ya variaba de 297 a 503 ms. Cifras indicativas abajo, en las dos tandas |

**Pasadas de `qa`** (plan §6): 1 (CMP-01, 02 y 10), 2 (CMP-03 y 04), 3a (CMP-05 sola) y 3b
(CMP-06, 07 y 08, commit `24a9d47`) y 4 (CMP-09 y 11), hechas. **Final:** CMP-14 y CMP-15, antes del commit y del PR, con las tres suites completas.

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

### Rapidez de búsqueda (CMP-15; regla en el plan §4)

Pantalla completa, en ms, **mediana de cinco** (la peor, entre paréntesis). PG es PostgreSQL con
`max_parallel_workers_per_gather = 1`. Cumple cada búsqueda con 1000 ms o menos, o como mucho 1,2
veces MariaDB.

#### Volumen de producción (decide)

Fecha, commit y condiciones (equipo libre, `show jit`): 2026-12-26, `8b6e83f` más los cambios sin
commit de CMP-14. Cada celda: PG (peor) / MariaDB (peor). Las dos últimas columnas son la mediana más
alta de los tres términos (referencia). `documenta_medida_real` recién creada en `doc39-pg` y
`doc39-mariadb`, con los conteos exactos de producción (53.462 documentos, 53.506 versiones, 67.432 de
auditoría, 37.470 marcaciones, 37.223 notificaciones, etc.) y los largos recortados a los máximos;
mismo texto y mismas llaves en los dos motores (huella comparada). `show jit` = `off` en conexiones
nuevas. Las cuatro corridas seguidas, sin suites ajenas (15 muestras) y sin otras consultas en las dos
bases; antes se esperó a que terminaran las suites de otro proyecto en `cai-app-1`. Otros contenedores
ajenos, con carga durante la medición (`vigia-cmp15-real.log`; % de un procesador): `cai-scheduler-1`
hasta **74,32 %** (aparece en 9 de las 15 muestras; 6 pasan de 25 % y 2 de 50 %), `conta_cem-db-1`
hasta 9,79 % y `cai-db-1` hasta 6,63 %. Procesador del equipo 16 % al empezar y 26 % al terminar.

«Pocas»: cuatro términos daban cero filas y se cambiaron mirando solo el número de filas (CCTV mes
«Nubia Ibáñez», 1; CCTV todo «niñez con», 7; personas de campo «Carlos Rúa», 8; usuarios «cuenta1»,
11). Derivaciones da 1. Marcaciones por cédula en todo el rango da 52 (más de una página): con estos
volúmenes toda cédula tiene 50 marcas o más y no hay término que dé menos.

**Desvío declarado** (plan §4): los cuatro términos se cambiaron a mano en `pocas-real.php`, no con
`buscar-pocas.php`; se cambiaron mirando solo el número de filas y antes de medir.

**Filas más ligeras que en producción** en `documenta_medida_real` (largo máximo, en caracteres, base
/ producción): `casos_cctv.descripcion` 648 / 1443; `notifications.data` 226 / 560;
`supervisiones.descripcion_punto` 260 / 433; `componentes.config` 170 / 857;
`derivaciones.gestion_realizada`, `respuesta` y `observacion` y `casos_cctv.justificacion`, vacías
(producción, 2000, 1354, 1809 y 2187); `avisos` sin filas (`mensaje`, 421). `auditorias.datos` solo
tiene valor en 15 filas, hasta 650 (889). Se revisa en el ensayo con datos reales.

| Pantalla | Muchas (PG / MariaDB) | Pocas (PG / MariaDB) | Ninguna (PG / MariaDB) | PG `= 0`, peor mediana | PG por defecto, peor mediana |
|---|---|---|---|---|---|
| Documentos y carpetas | 658 (661) / 908 (1070) | 636 (647) / 904 (969) | 348 (354) / 386 (472) | 705 | 675 |
| Auditoría | 216 (226) / 133 (182) | 392 (457) / 306 (349) | 202 (231) / 110 (130) | 408 | 403 |
| Derivaciones | 190 (194) / 136 (139) | 141 (151) / 90 (94) | 111 (113) / 78 (83) | 195 | 211 |
| Seguridad CCTV, mes en curso | 36 (37) / 35 (37) | 36 (38) / 37 (40) | 38 (39) / 36 (39) | 40 | 39 |
| Seguridad CCTV, todo el rango | 50 (52) / 42 (45) | 39 (40) / 38 (41) | 40 (43) / 39 (43) | 45 | 48 |
| Supervisión | 115 (121) / 107 (110) | 97 (108) / 90 (93) | 86 (87) / 74 (77) | 120 | 109 |
| Personas de campo | 70 (75) / 68 (70) | 65 (69) / 57 (60) | 55 (64) / 49 (52) | 70 | 70 |
| Marcaciones por cédula, mes en curso | 100 (102) / 102 (106) | 67 (68) / 60 (61) | 47 (51) / 42 (42) | 102 | 106 |
| Marcaciones por cédula, todo el rango | 125 (132) / 168 (195) | 92 (93) / 84 (86) | 47 (48) / 41 (45) | 119 | 131 |
| En turno | 248 (349) / 1219 (1273) | 266 (283) / 1243 (1367) | 38 (39) / 87 (101) | 277 | 299 |
| Usuarios | 69 (86) / 60 (63) | 71 (75) / 76 (77) | 43 (44) / 42 (47) | 79 | 77 |
| Usuarios HC, lista | 142 (144) / 147 (155) | 107 (118) / 93 (96) | 49 (51) / 43 (45) | 142 | 140 |
| Usuarios HC, selector del ingreso | 19 (21) / 21 (26) | 23 (31) / 25 (26) | 21 (22) / 25 (28) | 25 | 25 |
| Usuarios HC, aviso de parecidos | 13 (14) / 11 (12) | no tiene | 8 (9) / 7 (8) | 15 | 14 |
| Ingresos y egresos | 204 (216) / 201 (214) | 130 (134) / 121 (126) | 54 (56) / 53 (55) | 211 | 190 |
| Catálogo CIE-10 | 30 (34) / 28 (30) | 55 (58) / 44 (49) | 47 (130) / 43 (51) | 53 | 60 |
| Componentes | 50 (56) / 48 (49) | no tiene | 39 (44) / 37 (38) | 53 | 51 |
| Puntos críticos | 94 (105) / 74 (76) | 99 (115) / 77 (79) | 50 (52) / 45 (47) | 81 | 85 |
| Tipos de turno | 61 (65) / 54 (54) | 68 (72) / 70 (85) | 43 (46) / 44 (45) | 62 | 66 |

En la columna «Muchas», algunas búsquedas traen pocas filas en esta base y no ejercitan el caso de
muchas coincidencias: CCTV mes en curso 1, Usuarios 4 y En turno 14; también Componentes 2, Tipos de
turno 2 y Puntos críticos 11.

**¿Cumple?** **Sí, todas** (con `= 1` y también con `= 0` y por defecto). La más lenta en PostgreSQL es
documentos y carpetas: 658 ms con muchas coincidencias (MariaDB 908). Los dos motores dan el mismo
número de filas en todas.

#### Volumen inventado (referencia de margen)

`documenta_medida` (60.000 documentos, 250.000 de auditoría, 100.000 marcaciones), mismas condiciones;
JIT apagado a mano. 41 muestras sin suites ajenas. Otros contenedores ajenos, con carga durante la
medición (`vigia-cmp15-inv.log`; % de un procesador): `cai-scheduler-1` hasta **91,10 %** (aparece en 35
de las 41 muestras; 12 pasan de 25 % y 7 de 50 %), `conta_cem-db-1` hasta 21,41 %, `cai-queue-1` hasta
16,73 % (una muestra) y `cai-db-1` hasta 8,59 % (10,36 % en la toma final de `carga-cmp15-inv.log`).
**No decide.** Con `= 1`
pasan del tope tres búsquedas: documentos con muchas (1559 ms; tope 1021) y con pocas (2007; tope 1285)
y auditoría con pocas (1914; tope 1523). Con `= 0` o por defecto pasan además otras de esas dos
pantallas, derivaciones y CCTV. «Documentos y carpetas» con muchas no da las mismas filas (PostgreSQL
28.164, MariaDB 28.191; 0,1 %): el generador de esta base, del 26-dic por la mañana, repartía etiquetas
y tipos sin orden fijo; corregido en el guion, la base no se regeneró. Es la única con filas distintas.

| Pantalla | Muchas (PG / MariaDB) | Pocas (PG / MariaDB) | Ninguna (PG / MariaDB) | PG `= 0`, peor mediana | PG por defecto, peor mediana |
|---|---|---|---|---|---|
| Documentos y carpetas | **1559 (1626) / 851 (927): no** | **2007 (2468) / 1071 (1198): no** | 795 (832) / 451 (548) | 1584 | 2831 |
| Auditoría | 729 (748) / 386 (938) | **1914 (1967) / 1269 (1279): no** | 610 (729) / 322 (458) | 2814 | 1896 |
| Derivaciones | 658 (709) / 247 (254) | 754 (891) / 178 (188) | 382 (440) / 118 (131) | 897 | 1236 |
| Seguridad CCTV, mes en curso | 72 (78) / 45 (50) | 105 (122) / 32 (34) | 57 (65) / 36 (36) | 116 | 139 |
| Seguridad CCTV, todo el rango | 653 (677) / 451 (488) | 289 (296) / 67 (71) | 154 (165) / 57 (58) | 633 | 1166 |
| Supervisión | 225 (238) / 134 (142) | 285 (316) / 98 (100) | 135 (141) / 81 (90) | 235 | 420 |
| Personas de campo | 113 (126) / 65 (75) | 163 (165) / 70 (75) | 73 (75) / 43 (46) | 130 | 215 |
| Marcaciones por cédula, mes en curso | 155 (172) / 126 (134) | 148 (164) / 69 (76) | 58 (65) / 35 (37) | 265 | 293 |
| Marcaciones por cédula, todo el rango | 154 (157) / 325 (427) | 170 (202) / 92 (98) | 60 (65) / 36 (39) | 241 | 313 |
| En turno | 488 (506) / 5541 (5740) | 523 (570) / 9191 (15134) | 53 (59) / 170 (218) | 488 | 1104 |
| Usuarios | 86 (100) / 72 (75) | 106 (107) / 96 (100) | 54 (59) / 64 (67) | 104 | 211 |
| Usuarios HC, lista | 186 (264) / 133 (164) | 193 (306) / 120 (157) | 61 (70) / 56 (63) | 190 | 312 |
| Usuarios HC, selector del ingreso | 26 (31) / 20 (21) | 34 (35) / 38 (47) | 28 (32) / 23 (28) | 57 | 53 |
| Usuarios HC, aviso de parecidos | 23 (27) / 11 (13) | no tiene | 12 (17) / 7 (10) | 25 | 47 |
| Ingresos y egresos | 282 (287) / 189 (238) | 167 (177) / 173 (182) | 75 (77) / 59 (66) | 366 | 516 |
| Catálogo CIE-10 | 48 (74) / 39 (44) | 79 (84) / 75 (85) | 77 (94) / 40 (41) | 164 | 145 |
| Componentes | 70 (76) / 66 (71) | no tiene | 50 (52) / 38 (43) | 89 | 110 |
| Puntos críticos | 107 (120) / 110 (123) | 108 (130) / 114 (135) | 72 (80) / 46 (48) | 237 | 234 |
| Tipos de turno | 79 (89) / 65 (70) | 97 (108) / 71 (80) | 65 (122) / 44 (124) | 179 | 154 |

#### «En turno» sin buscar, con 37.500 marcaciones (C-22; solo se anota)

| Motor | Mediana | Peor |
|---|---|---|
| MariaDB 10.11 | 1368 ms | 1595 ms |
| PostgreSQL `= 1` | 526 ms | 587 ms |

### Medición de crecimiento (CMP-16; regla en el plan §4)

No es un criterio de aceptación: es el dato para que José decida si contar y paginar entra antes del
corte. Tiempos en ms.

> **Ninguna corrida es válida según la regla del testigo** (plan §4, punto 8): 9 del corte y 3 de seis
> meses, todas descartadas. **Las cifras de abajo son indicativas**, de corridas descartadas, y no
> cumplen la regla. Se repitió de noche, con el mismo resultado: ver «Repetición nocturna
> (2026-12-26)», más abajo. Falta que José decida qué hacer.

Fecha, commit y condiciones: 2026-12-26, código de `b1bed15`, forma de datos del plan §4 (comprobada,
igual en los dos motores), `show jit` = `off` desde conexión nueva, las mismas filas en MariaDB y en PostgreSQL
`= 1`, `= 0` y `= 2`. En las 202 muestras periódicas de vigilancia no hubo suites ajenas; las consultas
activas ajenas en `doc39-pg` y `doc39-mariadb` se comprobaron al empezar y al terminar cada corrida
completa (las cortadas, solo al empezar), con resultado 0. Sí hubo carga de contenedores ajenos (% de un
procesador, pico): `cai-scheduler-1` 97,4 (en 169 muestras), `conta_cem-db-1` 20,8 y `cai-db-1` 15,4. CPU del
equipo al empezar y al terminar, de 2 % a 20 %. Portátil con Ryzen 7 7735HS en plan de energía «Equilibrado»;
`shared_buffers` e `innodb_buffer_pool_size` en 128 MB.

Lectura de por qué y opciones para José: [plan §4](plan-entrega-1.md), «Por qué ninguna corrida fue válida (2026-12-26)».

| Tamaño | Testigo: primera mediana | Testigo: la que más se aparta | Corridas descartadas |
|---|---|---|---|
| Corte | de 300 a 433 ms según la corrida | 525 ms (+45,5 % en la 7); la peor desviación, +62,7 % (488 frente a 300, en la 9) | 9 de 9 |
| Seis meses | de 303 a 768 ms según la corrida | 772 ms (+154,5 % en la 3) | 3 de 3 |

Medianas del testigo de cada corrida, en orden (ms). Las corridas 1 a 6 del corte y 1 y 2 de seis meses se
cortaron en la primera desviación; las demás terminaron completas.

- Corte: 1) 391, 322. 2) 329, 505. 3) 388, 309. 4) 321, 305, 312, 451. 5) 433, 405, 332. 6) 368, 483.
  7) 361, 404, 525, 452, 315, 313, 520. 8) 341, 439, 340, 321, 440, 509, 434. 9) 300, 325, 488, 426, 288, 301, 314.
- Seis meses: 1) 401, 428, 755. 2) 768, 470. 3) 303, 491, 518, 772, 496, 465, 352.

El testigo oscila entre unos 300 y 500 ms (con picos de 770) sin ninguna suite en marcha. La causa no se
sabe. Con siete tomas por corrida, el margen del 15 % no se cumplió ninguna vez.

**Diferencia con la regla:** el plan compara cada toma contra la primera **del tamaño**; el guion comparó
contra la primera **de cada corrida**. Recalculado al pie de la letra con los registros (`carga-cmp16-*.log`;
primera del corte 391 ms, de seis meses 401 ms), tampoco habría salido ninguna corrida válida: las 12 tienen
al menos una toma fuera del 15 %.

#### Pantallas, tamaño del corte (90.000 documentos, 80.000 de auditoría, 45.000 marcaciones)

**Indicativo.** Corridas 7, 8 y 9 (completas): mediana de las tres medianas (la peor de las 15 medidas) / BD.
«n de 3»: en cuántas de las tres se da la marca.

**Desvío de la regla en «pocas»** (plan §4: volver a elegir en cada tamaño, de 5 a 20 filas): «Marcaciones
por cédula, todo el rango, pocas» da 62 filas y se usó la misma cédula en los dos tamaños. La búsqueda
es por cédula y la persona con menos marcas ya tiene 60 (corte) y 178 (seis meses).

| Pantalla y término | Filas | MariaDB: total / BD | PG `= 1`: total / BD | PG `= 0` | PG `= 2` | ¿Pasa de 1 s? (MariaDB / PG) | ¿Cumple PA-04? |
|---|---|---|---|---|---|---|---|
| Documentos y carpetas, muchas | 15240+86 | 711 (918) / 531 | 1093 (1562) / 837 | 733 (1039) / 596 | 891 (1696) / 728 | no / 2 de 3 | 1 de 3 |
| Documentos y carpetas, pocas | 7+0 | 754 (1213) / 598 | 948 (1351) / 792 | 1011 (1743) / 770 | 644 (1060) / 526 | no / 1 de 3 | 2 de 3 |
| Documentos y carpetas, ninguna | 0+0 | 272 (325) / 149 | 470 (909) / 335 | 673 (855) / 489 | 582 (813) / 377 | no / no | sí |
| Auditoría, muchas | 8622 | 114 (241) / 85 | 226 (409) / 191 | 195 (318) / 164 | 230 (444) / 198 | no / no | sí |
| Auditoría, pocas | 15 | 346 (657) / 310 | 409 (527) / 378 | 329 (542) / 301 | 417 (609) / 386 | no / no | sí |
| Auditoría, ninguna | 0 | 108 (131) / 82 | 207 (320) / 180 | 212 (318) / 184 | 254 (363) / 218 | no / no | sí |
| En turno, muchas | 16 | 1692 (2781) / 1499 | 560 (767) / 227 | 402 (760) / 170 | 434 (721) / 191 | sí / no | sí |
| En turno, pocas | 13 | 2428 (3214) / 2174 | 363 (604) / 148 | 385 (614) / 156 | 361 (634) / 164 | sí / no | sí |
| En turno, ninguna | 0 | 89 (170) / 57 | 69 (94) / 18 | 55 (78) / 14 | 54 (93) / 13 | no / no | sí |
| Marcaciones por cédula, mes en curso, muchas | 5299 | 120 (128) / 54 | 120 (176) / 62 | 147 (205) / 66 | 161 (195) / 71 | no / no | sí |
| Marcaciones por cédula, mes en curso, pocas | 8 | 108 (154) / 53 | 96 (118) / 57 | 105 (142) / 59 | 92 (122) / 50 | no / no | sí |
| Marcaciones por cédula, mes en curso, ninguna | 0 | 47 (56) / 25 | 83 (100) / 50 | 72 (98) / 43 | 82 (98) / 48 | no / no | sí |
| Marcaciones por cédula, todo el rango, muchas | 44265 | 178 (210) / 123 | 134 (250) / 77 | 197 (279) / 109 | 225 (311) / 138 | no / no | sí |
| Marcaciones por cédula, todo el rango, pocas | 62 | 114 (143) / 42 | 139 (181) / 54 | 119 (181) / 51 | 128 (187) / 48 | no / no | sí |
| Marcaciones por cédula, todo el rango, ninguna | 0 | 48 (50) / 24 | 70 (103) / 41 | 83 (106) / 52 | 71 (114) / 44 | no / no | sí |
| En turno, sin buscar (solo se anota) | 218 | 1940 (3207) / 1593 | 837 (1216) / 447 | 795 (962) / 416 | 952 (1221) / 485 | sí / no | no aplica |

#### Pantallas, tamaño de seis meses (240.000 documentos, 170.000 de auditoría, 130.000 marcaciones)

**Indicativo.** Una sola corrida completa (la 3): mediana de cinco (la peor) / BD.

**Desvío de la regla en «pocas»** (plan §4: volver a elegir en cada tamaño, de 5 a 20 filas): «Marcaciones
por cédula, todo el rango, pocas» da 180 filas y se usó la misma cédula en los dos tamaños. La búsqueda
es por cédula y la persona con menos marcas ya tiene 60 (corte) y 178 (seis meses).

| Pantalla y término | Filas | MariaDB: total / BD | PG `= 1`: total / BD | PG `= 0` | PG `= 2` | ¿Pasa de 1 s? (MariaDB / PG) | ¿Cumple PA-04? |
|---|---|---|---|---|---|---|---|
| Documentos y carpetas, muchas | 39959+223 | 1818 (2884) / 1402 | 2324 (3115) / 1943 | 2002 (3435) / 1689 | 1792 (2236) / 1462 | sí / sí | no |
| Documentos y carpetas, pocas | 12+0 | 2454 (2724) / 1817 | 2657 (2984) / 2350 | 2057 (2173) / 1775 | 2066 (2997) / 1681 | sí / sí | sí |
| Documentos y carpetas, ninguna | 0+0 | 3058 (3148) / 2490 | 1129 (1205) / 801 | 1115 (1763) / 783 | 1064 (1241) / 697 | sí / sí | sí |
| Auditoría, muchas | 18273 | 228 (247) / 192 | 405 (430) / 356 | 408 (422) / 370 | 274 (283) / 230 | no / no | sí |
| Auditoría, pocas | 13 | 1302 (1493) / 1258 | 556 (864) / 531 | 576 (767) / 551 | 457 (616) / 432 | sí / no | sí |
| Auditoría, ninguna | 0 | 231 (252) / 205 | 200 (355) / 178 | 553 (572) / 508 | 284 (316) / 244 | no / no | sí |
| En turno, muchas | 15 | 14729 (17673) / 14453 | 531 (652) / 259 | 371 (573) / 174 | 346 (788) / 158 | sí / no | sí |
| En turno, pocas | 20 | 16048 (16645) / 15730 | 540 (691) / 255 | 464 (524) / 222 | 521 (752) / 247 | sí / no | sí |
| En turno, ninguna | 0 | 282 (336) / 240 | 42 (53) / 10 | 55 (76) / 14 | 42 (62) / 10 | no / no | sí |
| Marcaciones por cédula, mes en curso, muchas | 5295 | 120 (122) / 53 | 184 (243) / 83 | 147 (154) / 64 | 148 (184) / 64 | no / no | sí |
| Marcaciones por cédula, mes en curso, pocas | 8 | 66 (73) / 34 | 171 (188) / 95 | 70 (74) / 37 | 103 (120) / 55 | no / no | sí |
| Marcaciones por cédula, mes en curso, ninguna | 0 | 55 (82) / 29 | 59 (90) / 36 | 77 (95) / 46 | 75 (85) / 45 | no / no | sí |
| Marcaciones por cédula, todo el rango, muchas | 128439 | 348 (360) / 291 | 147 (159) / 84 | 224 (252) / 115 | 164 (224) / 84 | no / no | sí |
| Marcaciones por cédula, todo el rango, pocas | 180 | 118 (157) / 44 | 257 (268) / 118 | 107 (119) / 49 | 146 (166) / 66 | no / no | sí |
| Marcaciones por cédula, todo el rango, ninguna | 0 | 77 (93) / 44 | 56 (60) / 32 | 73 (77) / 42 | 78 (93) / 47 | no / no | sí |
| En turno, sin buscar (solo se anota) | 218 | 15625 (15871) / 15184 | 1464 (2468) / 1080 | 1473 (2203) / 1068 | 1635 (2295) / 1168 | sí / sí | no aplica |

#### Referencia: contar y paginar en una consulta (solo consultas, sin pantalla)

**Indicativo**, de las mismas corridas y con el mismo formato (sin tiempo de BD aparte: todo es BD). Entre
paréntesis en la última columna, el total de coincidencias.

| Tamaño | Búsqueda | MariaDB: dos consultas | MariaDB: una | PG: dos consultas | PG: una | ¿Mismo total y mismos `id`? |
|---|---|---|---|---|---|---|
| Corte | Documentos, muchas | 555 (744) | 719 (829) | 664 (1205) | 297 (435) | sí (15240) |
| Corte | Documentos, pocas | 454 (871) | 956 (1652) | 468 (774) | 232 (441) | sí (7) |
| Corte | Documentos, ninguna | 515 (598) | 591 (1134) | 583 (726) | 302 (401) | sí (0) |
| Corte | Auditoría, muchas | 121 (193) | 201 (392) | 128 (151) | 145 (255) | sí (8622) |
| Corte | Auditoría, pocas | 374 (591) | 200 (246) | 280 (496) | 155 (186) | sí (15) |
| Corte | Auditoría, ninguna | 208 (523) | 145 (264) | 290 (591) | 102 (194) | sí (0) |
| Seis meses | Documentos, muchas | 1964 (2515) | 3154 (4061) | 1838 (2078) | 557 (573) | sí (39959) |
| Seis meses | Documentos, pocas | 1622 (1787) | 2591 (3019) | 1681 (2215) | 749 (881) | sí (12) |
| Seis meses | Documentos, ninguna | 1169 (1782) | 2610 (3215) | 1359 (1628) | 471 (510) | sí (0) |
| Seis meses | Auditoría, muchas | 175 (265) | 558 (935) | 238 (260) | 255 (303) | sí (18273) |
| Seis meses | Auditoría, pocas | 544 (586) | 506 (598) | 682 (1120) | 146 (291) | sí (13) |
| Seis meses | Auditoría, ninguna | 577 (750) | 314 (321) | 696 (855) | 248 (294) | sí (0) |

#### Repetición nocturna (2026-12-26)

Pedida por José: de noche, sin suites ni otros agentes, sin cambiar la regla del testigo. Que no hubiera otros
agentes lo garantizó la sesión principal; las muestras solo miran suites, `php.exe`, contenedores y consultas.

> **Tampoco salió ninguna corrida válida:** 3 de 3 del corte y 3 de 3 de seis meses, descartadas por el
> testigo. **Las cifras de abajo son indicativas.** El testigo no se sostuvo dentro del 15 % sin suites, pero
> con el contenedor ajeno `cai-scheduler-1` activo, hasta cerca de un procesador (98 % al empezar las 20 tomas en
> reposo, 53 % al terminar; aparece en 198 de las 218 muestras). Pararlo era una de las cosas que proponía la
> opción (a) del plan, y no se hizo.

**Condiciones.** Mismas bases, sin recargar: antes de medir se comprobó que forma, huella, `jit` = `off` y
número de filas de cada búsqueda seguían iguales, y los dos motores iguales. Código de `b1bed15`. Esta vez
el testigo se comparó contra **la primera toma del tamaño** (la del primer intento), como dice el plan.
Cada corrida terminó completa. Plan de energía activo (solo lectura): «Equilibrado». De 19:20 a 20:52.

**Testigo en reposo** (20 tomas cada 18 s, antes de medir; no son criterio), en ms: 469, 297, 482, 480,
471, 315, 299, 370, 350, 369, 410, 458, 503, 326, 317, 453, 418, 367, 318, 330. Mínimo 297, máximo 503,
mediana 370: de la menor a la mayor hay 1,7 veces. Al empezar, `cai-scheduler-1` marcaba 98 %, los demás
contenedores ajenos menos de 1 %, CPU del equipo 14 % y ningún `php.exe`.

| Tamaño | Testigo: primera del tamaño | Intento 1 | Intento 2 | Intento 3 |
|---|---|---|---|---|
| Corte | 374 | 374, 332, 512, 309, 515, 314, 444 (5 fuera) | 518, 838, 746, 308, 338, 419, 890 (5 fuera) | 502, 296, 412, 508, 474, 475, 317 (6 fuera) |
| Seis meses | 514 | 514, 303, 330, 485, 469, 871, 454 (3 fuera) | 489, 504, 569, 607, 552, 557, 533 (1 fuera: 607, +18 %) | 591, 518, 909, 508, 531, 370, 703 (3 fuera) |

**Carga ajena durante las corridas** (218 muestras, 206 periódicas y 12 de inicio y fin): sin suites y a lo
sumo un `php.exe`, el de la medición. Consultas activas ajenas, 0 en todas las muestras, con estas
exclusiones: en `doc39-pg` no se miraron la base que se medía, `documenta_medida_corte` (la del testigo, también
mientras se medía seis meses), `postgres` ni los procesos que no son de cliente; en `doc39-mariadb`, la base que
se medía y los hilos del sistema. Picos (% de un procesador): `cai-scheduler-1` 78,6 (en
198 muestras), `conta_cem-db-1` 19,9 y `cai-db-1` 15,9. CPU del equipo al empezar y al terminar, de 2 % a 26 %.

**Cómo leer las tablas:** mediana de las medianas de los tres intentos (la peor de las 15 medidas) / BD.
«n de 3»: en cuántos de los tres se da la marca.

##### Pantallas, tamaño del corte (indicativo)

**Desvío de la regla en «pocas»:** el mismo de arriba (marcaciones en todo el rango: 62 filas, misma cédula).

| Pantalla y término | Filas | MariaDB: total / BD | PG `= 1`: total / BD | PG `= 0` | PG `= 2` | ¿Pasa de 1 s? (MariaDB / PG) | ¿Cumple PA-04? |
|---|---|---|---|---|---|---|---|
| Documentos y carpetas, muchas | 15240+86 | 827 (1168) / 665 | 655 (1301) / 521 | 622 (791) / 523 | 861 (1522) / 712 | no / 1 de 3 | sí |
| Documentos y carpetas, pocas | 7+0 | 522 (955) / 422 | 898 (957) / 784 | 867 (1474) / 747 | 820 (1299) / 691 | no / no | sí |
| Documentos y carpetas, ninguna | 0+0 | 218 (284) / 139 | 335 (579) / 257 | 532 (756) / 384 | 368 (600) / 274 | no / no | sí |
| Auditoría, muchas | 8622 | 133 (202) / 107 | 187 (256) / 160 | 219 (406) / 186 | 170 (255) / 149 | no / no | sí |
| Auditoría, pocas | 15 | 358 (569) / 327 | 369 (790) / 342 | 520 (864) / 490 | 441 (531) / 407 | no / no | sí |
| Auditoría, ninguna | 0 | 91 (138) / 74 | 172 (196) / 151 | 202 (401) / 180 | 168 (238) / 147 | no / no | sí |
| En turno, muchas | 16 | 2197 (3342) / 2018 | 255 (408) / 126 | 303 (520) / 138 | 314 (601) / 144 | sí / no | sí |
| En turno, pocas | 13 | 1995 (2532) / 1881 | 213 (261) / 107 | 287 (588) / 132 | 310 (561) / 138 | sí / no | sí |
| En turno, ninguna | 0 | 90 (181) / 67 | 36 (85) / 11 | 32 (55) / 10 | 40 (58) / 12 | no / no | sí |
| Marcaciones por cédula, mes en curso, muchas | 5299 | 98 (143) / 55 | 81 (110) / 44 | 149 (265) / 79 | 89 (151) / 48 | no / no | sí |
| Marcaciones por cédula, mes en curso, pocas | 8 | 62 (171) / 33 | 82 (89) / 47 | 76 (83) / 45 | 72 (128) / 42 | no / no | sí |
| Marcaciones por cédula, mes en curso, ninguna | 0 | 37 (47) / 22 | 45 (55) / 28 | 53 (112) / 33 | 53 (115) / 33 | no / no | sí |
| Marcaciones por cédula, todo el rango, muchas | 44265 | 172 (182) / 131 | 118 (209) / 77 | 179 (277) / 114 | 125 (368) / 80 | no / no | sí |
| Marcaciones por cédula, todo el rango, pocas | 62 | 73 (203) / 31 | 111 (118) / 49 | 104 (106) / 45 | 97 (133) / 44 | no / no | sí |
| Marcaciones por cédula, todo el rango, ninguna | 0 | 39 (49) / 23 | 46 (49) / 29 | 49 (107) / 30 | 49 (78) / 30 | no / no | sí |
| En turno, sin buscar (solo se anota) | 218 | 2571 (4043) / 2246 | 620 (1065) / 374 | 773 (1250) / 451 | 635 (790) / 377 | sí / no | no aplica |

##### Pantallas, tamaño de seis meses (indicativo)

**Desvío de la regla en «pocas»:** el mismo de arriba (marcaciones en todo el rango: 180 filas, misma cédula).

| Pantalla y término | Filas | MariaDB: total / BD | PG `= 1`: total / BD | PG `= 0` | PG `= 2` | ¿Pasa de 1 s? (MariaDB / PG) | ¿Cumple PA-04? |
|---|---|---|---|---|---|---|---|
| Documentos y carpetas, muchas | 39959+223 | 2448 (4259) / 2123 | 2202 (2753) / 1874 | 2607 (4204) / 2234 | 2039 (3271) / 1778 | sí / sí | sí |
| Documentos y carpetas, pocas | 12+0 | 2186 (4000) / 1687 | 2308 (3740) / 2005 | 2620 (3932) / 2298 | 2074 (3347) / 1777 | sí / sí | sí |
| Documentos y carpetas, ninguna | 0+0 | 2426 (3524) / 2160 | 1190 (1491) / 882 | 1450 (2633) / 1150 | 1087 (1535) / 783 | sí / 2 de 3 | sí |
| Auditoría, muchas | 18273 | 447 (630) / 392 | 297 (347) / 266 | 757 (853) / 697 | 237 (404) / 203 | no / no | sí |
| Auditoría, pocas | 13 | 828 (1485) / 802 | 751 (948) / 722 | 816 (1177) / 788 | 698 (1248) / 672 | 1 de 3 / no | sí |
| Auditoría, ninguna | 0 | 227 (281) / 203 | 291 (518) / 266 | 437 (762) / 414 | 263 (338) / 229 | no / no | sí |
| En turno, muchas | 15 | 16668 (20474) / 16536 | 406 (634) / 201 | 405 (675) / 225 | 379 (597) / 193 | sí / no | sí |
| En turno, pocas | 20 | 17144 (21802) / 16921 | 513 (2399) / 258 | 526 (892) / 299 | 499 (889) / 264 | sí / no | sí |
| En turno, ninguna | 0 | 260 (387) / 229 | 47 (76) / 13 | 47 (70) / 14 | 40 (89) / 12 | no / no | sí |
| Marcaciones por cédula, mes en curso, muchas | 5295 | 240 (287) / 114 | 128 (152) / 69 | 135 (318) / 64 | 136 (194) / 64 | no / no | sí |
| Marcaciones por cédula, mes en curso, pocas | 8 | 146 (179) / 74 | 95 (103) / 55 | 90 (148) / 53 | 126 (169) / 75 | no / no | sí |
| Marcaciones por cédula, mes en curso, ninguna | 0 | 50 (68) / 28 | 55 (130) / 35 | 99 (109) / 63 | 55 (81) / 35 | no / no | sí |
| Marcaciones por cédula, todo el rango, muchas | 128439 | 649 (1040) / 563 | 153 (231) / 88 | 157 (302) / 97 | 149 (236) / 87 | no / no | sí |
| Marcaciones por cédula, todo el rango, pocas | 180 | 111 (232) / 46 | 127 (155) / 67 | 136 (235) / 73 | 133 (225) / 68 | no / no | sí |
| Marcaciones por cédula, todo el rango, ninguna | 0 | 55 (90) / 32 | 55 (172) / 35 | 93 (111) / 59 | 55 (75) / 35 | no / no | sí |
| En turno, sin buscar (solo se anota) | 218 | 17277 (24986) / 16918 | 1525 (2168) / 1217 | 1564 (2296) / 1254 | 1512 (2498) / 1205 | sí / sí | no aplica |

##### Referencia: contar y paginar en una consulta (indicativo)

| Tamaño | Búsqueda | MariaDB: dos consultas | MariaDB: una | PG: dos consultas | PG: una | ¿Mismo total y mismos `id`? |
|---|---|---|---|---|---|---|
| Corte | Documentos, muchas | 557 (1077) | 670 (1673) | 576 (1302) | 283 (791) | sí (15240) |
| Corte | Documentos, pocas | 540 (630) | 619 (996) | 794 (1288) | 496 (618) | sí (7) |
| Corte | Documentos, ninguna | 441 (645) | 886 (981) | 708 (1190) | 285 (409) | sí (0) |
| Corte | Auditoría, muchas | 111 (193) | 158 (260) | 151 (174) | 156 (187) | sí (8622) |
| Corte | Auditoría, pocas | 263 (381) | 201 (446) | 324 (390) | 137 (235) | sí (15) |
| Corte | Auditoría, ninguna | 304 (498) | 219 (411) | 225 (386) | 98 (146) | sí (0) |
| Seis meses | Documentos, muchas | 2013 (3627) | 2641 (3970) | 1897 (2916) | 908 (1188) | sí (39959) |
| Seis meses | Documentos, pocas | 2045 (2785) | 2824 (3587) | 1727 (2004) | 576 (1199) | sí (12) |
| Seis meses | Documentos, ninguna | 1499 (2632) | 3387 (5971) | 1740 (2302) | 757 (1282) | sí (0) |
| Seis meses | Auditoría, muchas | 235 (371) | 703 (1294) | 247 (283) | 251 (306) | sí (18273) |
| Seis meses | Auditoría, pocas | 970 (1691) | 614 (1085) | 761 (1132) | 214 (353) | sí (13) |
| Seis meses | Auditoría, ninguna | 769 (925) | 351 (763) | 661 (1109) | 252 (290) | sí (0) |

**Qué se repitió respecto de la primera tanda** (sigue siendo indicativo):

- «En turno» a seis meses: MariaDB 16,7 a 17,3 s (medianas de los tres intentos; por intento, de 15,2 a
  19,9 s); PostgreSQL 0,4 a 0,5 s con término y 1,5 s sin buscar.
- Documentos con una sola consulta, en las medianas: PostgreSQL mejora en los dos tamaños; MariaDB empeora.
  Por intento hay una excepción en cada motor (una sola / dos consultas): 1,31 en PostgreSQL (corte, muchas,
  intento 2) y 0,91 en MariaDB (seis meses, muchas, intento 3).
- Documentos a seis meses, pantalla: sobre 1 s en los dos motores con muchas y pocas. Con muchas, PA-04 salió
  «sí» en los tres intentos, y en la corrida de la tarde «no»: no se puede decidir con estas cifras.

**Qué no se repitió** (además de lo de PA-04 a seis meses):

- **Al corte**, documentos en PostgreSQL `= 1`, pantalla: con muchas pasó de 1093 ms («1 de 3» en PA-04) a
  655 ms («sí»); con pocas, de «2 de 3» a «sí» (948 a 898 ms). No se puede decidir con estas cifras.

### Antecedente: CMP-06 y CMP-12 (datos inventados, JIT activo, límite anterior de 1 s)

Pantalla completa, **peor de tres** (no se compara con las medianas de arriba). PostgreSQL con un proceso paralelo; entre paréntesis, sin límite.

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
