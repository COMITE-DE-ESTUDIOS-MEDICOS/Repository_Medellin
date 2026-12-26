# DOC-39, entrega 1 «Compatibilidad con los dos motores»: tareas

Plan: [plan-entrega-1.md](plan-entrega-1.md). Spec: [spec.md](spec.md) v0.16. Las pruebas nuevas van
en `tests/Feature/Compatibilidad/`. Toda tarea termina con sus pruebas en SQLite, MariaDB 10.11 y
PostgreSQL 18 (con `--filter`) y con Pint sobre sus archivos. Ningún agente hace commit.
**Quién:** todo es backend; no hay tareas de frontend.

| Tarea | Qué | CA | Quién | Estado |
|---|---|---|---|---|
| CMP-01 | Paso 0 (J3 y «Pruebas»): `TestCase` (`set_time_limit(0)`, `assertMismosDatos`), cuatro pruebas de Usuarios HC y `QaCie03Test`. Sin dependencias | CA-33 | backend | Hecha (2026-12-25), sin commit: qa 1 lista; la suite completa ya no se corta (MariaDB 9 min 30 s) |
| CMP-02 | Paso 1 (A y J1): `Dependencia::ultimoNumero`, los tres controladores que numeran, `SedesIngresos::cambiarActiva`, `EnlaceTest` de CCTV. Pruebas `test_ca34_el_consecutivo_ignora_los_casos_sin_numero` (derivación, CCTV y carga masiva, con y sin nodo) y `test_ca09_los_codigos_de_los_casos_siguen_sin_repetirse`. **Corrección tras qa 1 (plan §2, paso 1):** no bloquear la dependencia (bloqueo consultivo en PostgreSQL, `max()` bloqueante como hoy en MariaDB), tres intentos de transacción al numerar, sede sin bloquear estadías en PostgreSQL, y las pruebas de dos procesos y de segunda dependencia. Tras CMP-01 | CA-09, CA-22, CA-34 | backend | Hecha (2026-12-25), sin commit: qa 1 lista (veredicto final tras dos ajustes de pruebas) |
| CMP-03 | Paso 2 (B): retiro de avisos, `casos_escalados is true`, ficha repetida (`23505`). Pruebas `test_ca30_atender_retira_los_avisos_del_caso_en_postgresql`, `test_ca40_la_analitica_cuenta_los_casos_escalados`, `test_ca10_ficha_repetida_a_la_vez_da_el_mensaje`. Tras CMP-02 | CA-10, CA-30, CA-40 | backend | Hecha (2026-12-26), sin commit: qa 2 lista (veredicto final tras dos ajustes de pruebas) |
| CMP-04 | Paso 2 (B y J2): `ValidarLlavesDeRuta`, `bootstrap/app.php`, `Carpeta::conUuid` y sus tres controladores, 404 en `DerivacionController::archivo`; anotar qué responde hoy MariaDB a un número con letras. Pruebas `test_ca07_una_direccion_mal_escrita_da_no_encontrado` y `test_ca35_las_direcciones_validas_no_cambian`. Tras CMP-02, en paralelo con CMP-03 | CA-07, CA-35 | backend | Hecha (2026-12-26), sin commit: qa 2 lista (veredicto final; también `?carpeta[]=` y `?q[]=`) |
| CMP-05 | Paso 3 (C): migración `2026_12_26_000001` de números sin signo; comparar la lista con las columnas `unsigned` de MariaDB; adaptar `VersionadoTest` y `UsuariosHcModeloTest` (punto de guardado). Prueba `test_ca31_los_numeros_sin_signo_se_validan_igual_en_postgresql`. Tras CMP-03 y 04 | CA-31 | backend | Hecha (2026-12-26), sin commit: qa 3a lista, sola y sin CMP-06 (SQLite suite completa 1492, 0 fallas) |
| CMP-06 | Paso 3 (D): `App\Support\IntercalacionPostgres` y migración `2026_12_26_000002`. Pruebas `test_ca01_los_buscadores_…`, `test_ca02_los_signos_se_buscan_como_texto`, `test_ca03_lo_repetido_…`, `test_ca04_el_orden_de_las_listas_no_cambia`, `test_ca11_el_ingreso_compara_como_hoy`, `test_ca36_ninguna_columna_de_texto_queda_sin_la_regla` (que también muestre que detecta una columna sin la regla) y `test_ca32_las_migraciones_no_hacen_nada_fuera_de_postgresql` (cero sentencias, `up` y `down`, de las dos). En paralelo con CMP-05 | CA-01 a 04, 11, 32, 36 | backend | **Detenida (2026-12-26): decide José.** Construida con la técnica D y en verde, pero PA-04 no se cumple: en PostgreSQL, buscar en textos largos es cientos de veces más lento (5000 filas de 135 caracteres: 1,7 ms sin la regla, 680 ms con ella). Opciones en el plan §2 paso 3 |
| CMP-07 | Guardados a la vez en grupos de custodia, tipos de documento, puntos críticos, tipos de turno y cuentas (correo, documento, alias): mensaje de la regla en vez de error. No está en el piloto. Amplía `test_ca03_…`. Tras CMP-06 | CA-03 | backend | Pendiente: espera la decisión de PA-04 (amplía la prueba de CA-03 de CMP-06) |
| CMP-08 | Vacíos donde hoy al ordenar: último acceso (`Livewire\Usuarios`), comuna (`SeguridadCctv\Casos`), nodo (`Turnos\PuntosCriticos`). Amplía `test_ca04_…` subiendo y bajando. No está en el piloto. Tras CMP-07 | CA-04 | backend | Pendiente |
| CMP-09 | Paso 4 (I): desempate por `id` en los 11 controladores, más `Jornadas` y las tablas agrupadas de supervisión y derivaciones. Prueba `test_ca37_los_empates_salen_siempre_igual` (pantalla, Excel y dos páginas sin repetir ni faltar; también una tabla de Filament). Tras CMP-08 | CA-37 | backend | Pendiente |
| CMP-10 | Paso 5 (H): `datos:copiar`, conexión `copia`, leer solo la base de la conexión en MySQL y MariaDB. Pruebas `test_ca38_la_copia_queda_igual_de_ida_y_de_vuelta` y `test_ca39_la_copia_no_deja_datos_a_medias` (con las 9 del piloto y que no salga la contraseña). Tras CMP-01; en paralelo con el resto | CA-38, CA-39 | backend | Hecha (2026-12-25), sin commit: qa 1 lista (veredicto final); repetir cuando estén CMP-05 y CMP-06 |
| CMP-11 | `pdo_pgsql` en la lista de producción de `CLAUDE.md` (**con autorización de José**) y `docs/COMPATIBILIDAD-MOTORES.md`. Tras CMP-06 y CMP-10 | Alcance de la entrega | backend | Pendiente |
| CMP-12 | Verificación (plan §4): tres suites completas con sus omitidas, CA-32 sobre MariaDB con datos, `datos:copiar` de ida y vuelta, simultaneidad, tiempo de búsqueda, resultados aquí y constancia de las copias en el historial de la spec (la escribe el `especificador`). Tras CMP-09, 10 y 11 | CA-09, 22, 32, 33, 38 | backend | Pendiente |
| CMP-13 | Flujo «Pruebas» con PostgreSQL 18 y MariaDB 10.11 (plan §5). **Bloqueada** hasta que `chore/ci-runner-propio` esté en `develop`; no detiene la entrega | CA-21, CA-16 | backend | Bloqueada |

`qa` va después de CMP-02, de CMP-03 y 04, de CMP-05 a 08, de CMP-09 a 11 y después de CMP-12, antes
del PR (plan §6).

**Suites completas tras qa 1** (2026-12-26, sobre una copia idéntica a los archivos de la pasada 1):
SQLite 1482 pruebas, 0 fallas, 9 omitidas (2 min 31 s); MariaDB 10.11 1482, 0 fallas, 3 omitidas
(9 min 31 s); PostgreSQL 18 1482, 13 errores y 14 fallas (8 min 41 s), todas de tareas siguientes:
`boolean = integer` y `text ->>` (CMP-03), número fuera de rango en bigint (CMP-04), `65535` en
smallint (CMP-05), sus cascadas `25P02` y buscar por nombre (CMP-06). Ninguna de la pasada 1.

## Verificaciones (las llena CMP-12)

| Qué | SQLite | MariaDB 10.11 | PostgreSQL 18 |
|---|---|---|---|
| Suite completa (pruebas, fallas, omitidas y por qué) | | | |
| CA-09 y CA-03 con dos procesos a la vez | no aplica | | |
| CA-32: esquema y datos sin cambios | no aplica | | no aplica |
| CA-38: ida y vuelta (tablas, filas, tiempo) | no aplica | | |
| Antes de `main`: repetida con `develop` al día | | | |
