# Diagnóstico: Documenta en PostgreSQL 18 (2026-12-17)

| | |
|---|---|
| Spec | [DOC-39](spec.md) (insumo de la v0.3, cuando se numeraba DOC-35; desde la v0.4 es DOC-39, porque DOC-35 ya es «Contraseña personalizada») |
| Para | Edwar y el arquitecto, como insumo para aprobar la spec y escribir `plan.md` |
| Hecho por | Brandon, con Claude, en su equipo local |
| Código | Rama `brandondev`, commit `bb16b97` (sin cambios en el código de la aplicación) |
| Motor | PostgreSQL 18.7 en Docker (`postgres:18`), base vacía. PHP 8.3.37 de Laragon con `pdo_pgsql` |
| Datos | **Solo los de las pruebas y las fábricas.** No se usó ninguna copia de producción ni de pruebas (DOC-39 §5, PA-10) |

## Resumen

- **Las 65 migraciones corren de cero en PostgreSQL 18 sin cambios** y crean las mismas 53 tablas.
  Hoy no hace falta el punto de partida del esquema (PA-08).
- De 1326 pruebas, **1276 pasan igual que en SQLite**. **50 fallan solo en PostgreSQL**, por 8 causas.
  Seis de ellas ya estaban en la spec; dos son nuevas (la 3 y la 4) y otra (la 7) es una regla
  general.
- La causa 1 sola (el bloqueo al numerar casos) explica la mitad de las fallas: sin ella no se
  crean casos de derivación ni de Seguridad CCTV, ni funciona la carga masiva ni el cambio de sede
  activa.
- **El diagnóstico no prueba que las búsquedas ignoren las tildes:** ninguna prueba lo comprueba.
  Las mayúsculas sí aparecen, en una sola prueba.

## Cómo se corrió

En Git Bash, desde la carpeta del proyecto. No hace falta `.env`: estas variables mandan sobre él,
siempre que no haya caché de configuración (`bootstrap/cache/config.php`).

```bash
# 1. PostgreSQL 18 solo en el propio equipo (127.0.0.1), puerto 5433
docker run -d --name documenta-pg -p 127.0.0.1:5433:5432 \
  -e POSTGRES_USER=documenta -e POSTGRES_PASSWORD=<contraseña-local> \
  -e POSTGRES_DB=documenta_diag postgres:18
docker exec documenta-pg psql -U documenta -d documenta_diag -c "CREATE DATABASE documenta_test;"

# 2. PHP de Laragon con pdo_pgsql y zip activos en su php.ini; dependencias y compilación
composer install && npm ci && npm run build

# 3. Variables de la corrida (APP_KEY temporal; APP_TIMEZONE como en .env.example)
PHP="C:/laragon/bin/php/php-8.3.37-Win32-vs16-x64/php.exe"
export APP_KEY="base64:$("$PHP" -r 'echo base64_encode(random_bytes(32));')" \
  APP_TIMEZONE=America/Bogota DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 \
  DB_USERNAME=documenta DB_PASSWORD=<contraseña-local> DB_URL=

# 4. Migraciones en la base de diagnóstico y pruebas en la de pruebas
DB_DATABASE=documenta_diag "$PHP" artisan migrate --force
DB_DATABASE=documenta_test "$PHP" vendor/bin/phpunit --log-junit junit-pgsql.xml
```

La línea base es la misma suite en SQLite (`phpunit.xml`, sin las variables `DB_*`), en el mismo
equipo y con las mismas `APP_KEY` y `APP_TIMEZONE`. Las causas de los errores 500 se leyeron en
`storage/logs/laravel.log`, corriendo cada prueba dudosa sola con `--filter`.

## Resultados

### Migraciones

| | Resultado |
|---|---|
| Migraciones | 65 de 65, sin errores |
| Tablas creadas | 53 |
| También en PostgreSQL 17 | Sí (primera corrida, antes de saber que la versión es la 18) |

### Pruebas

| | SQLite (línea base) | PostgreSQL 18 |
|---|---|---|
| Pruebas | 1326 | 1326 |
| Fallan | 5 | 53 |
| Fallan solo en este motor | 2 | **50** |
| Fallan en los dos | 3 | 3 |
| Saltadas | 1 (`test_doc33_ca11_…`, solo corre en MySQL) | 1 (la misma) |

Las 5 de SQLite son del equipo, no del motor (ver al final).

### Causas de las 50 fallas

| # | Qué pasa | Dónde | Pruebas | En la spec |
|---|---|---|---|---|
| 1 | `FOR UPDATE is not allowed with aggregate functions`: al numerar un caso se bloquea y se saca el máximo a la vez. **No se crean casos** y no se cambia la sede activa | `CasoDerivacionController:102`, `SeguridadCctv\CasoController:90`, `CargaMasivaCasosController:188`, `SedesIngresos:90` | 25 (5 directas y 20 en cadena, porque el caso no existe) | Sí |
| 2 | `operator does not exist: boolean = integer`: se suma `casos_escalados = 1`. **La página de supervisión y su analítica dan error 500** | `SupervisionController:70` (el único `= 1` escrito a mano) | 7 | Sí |
| 3 | `operator does not exist: text ->> unknown`: se busca `data->derivacion_id` dentro de `notifications.data`, que es `text`. **Atender un caso de derivación da error** | `DerivacionPendiente::retirar` (línea 43) | 9 (5 directas y 4 con la transacción abortada por este error) | **Nueva en v0.3** |
| 4 | `value "65535" is out of range for type smallint`: las columnas «sin signo» pierden la mitad del rango y la validación deja pasar 65 535 | Tiempo en calle (`usuario_hc_caracterizaciones`) | 1 | **Nueva en v0.3** |
| 5 | `invalid input syntax for type uuid / bigint`, `out of range for type bigint`: **una dirección mal formada da 500** en vez de 404 | Documentos (`/documentos/456`), estadías, la cédula de CCTV | 3 | Sí |
| 6 | El dato repetido llega con el código `23505` y el código busca `23000`: **no sale el mensaje de documento repetido** | `UsuarioHcController:125` | 1 | Sí |
| 7 | `current transaction is aborted`: la prueba atrapa a propósito el error de una restricción y sigue consultando en la misma transacción. **La restricción sí funcionó**; hay que adaptar la prueba | `VersionadoTest`, `UsuariosHcModeloTest` (2) | 3 | Regla general en v0.3 |
| 8 | La búsqueda distingue mayúsculas: «restrepo» ya no encuentra «María Restrepo» | Búsqueda de personas de campo | 1 | Sí (CA-01) |

### Lo que el diagnóstico no ve

- **Tildes y «ñ» en las búsquedas:** ninguna prueba busca «jose» esperando «José». Las ~30 búsquedas
  con LIKE y los buscadores de Filament se comportarán distinto aunque la suite pase. Hacen falta
  las pruebas de CA-01 y CA-03.
- **Repetidos sin mayúsculas ni tildes** (sedes, tipos de documento, correos…): tampoco hay pruebas
  que lo comprueben en un motor que distinga (PA-06, CA-03).
- **Copia de datos y horas:** con base vacía no se puede ver si la copia corre las horas (CA-05),
  ni los números de identificación que siguen (CA-13). Eso es del ensayo con copia de producción.
- **Dos personas a la vez:** SQLite y una sola conexión no muestran los bloqueos reales (CA-09,
  CA-10).
- **Bloqueo de filas en PostgreSQL:** `test_doc33_ca11_…` se salta fuera de MySQL; hay que
  habilitarla también para PostgreSQL.

## Detalle por prueba

| Causa | Prueba | Primer mensaje |
|---|---|---|
| 1 · bloqueo con máximo o conteo | `AislamientoPorComponenteTest::test_doc25_ca06_guardar_un_registro_en_otro_componente_se_rechaza` | Expected response status code [403] but received 500. |
| 1 · bloqueo con máximo o conteo | `IngresosEgresos\SedesTest::test_doc27_ca01_solo_el_superadministrador_gestiona_sedes_y_capacidad_con_motivo_e_historial` | FOR UPDATE is not allowed with aggregate functions |
| 1 · bloqueo con máximo o conteo | `IngresosEgresos\SedesTest::test_doc27_ca26_sede_con_personas_no_se_desactiva_e_inactiva_sigue_en_lo_anterior` | FOR UPDATE is not allowed with aggregate functions |
| 1 · bloqueo con máximo o conteo | `IngresosEgresos\SedesTest::test_doc27_ca26_una_sede_inactiva_no_sale_entre_las_sedes_para_ingresar` | FOR UPDATE is not allowed with aggregate functions |
| 1 · bloqueo con máximo o conteo | `IngresosEgresos\SedesTest::test_doc27_iye07_cada_accion_deja_auditoria_sin_datos_anidados` | FOR UPDATE is not allowed with aggregate functions |
| 1 · en cadena: el caso no se creó | `AislamientoPorComponenteTest::test_doc25_ca06_el_aviso_de_caso_duplicado_no_muestra_un_codigo_de_otro_componente` | Session is missing expected key [errors]. |
| 1 · en cadena: el caso no se creó | `CasosComunaYGestionTest::test_doc23_ca02_crear_un_caso_exige_una_comuna_de_la_lista` | No query results for model [App\Models\Derivacion]. |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\AsignacionTest::test_doc33_ca20_se_registra_sin_persona_y_sin_nodo_y_se_muestra_sin_asignar` | No query results for model [App\Models\CasoCctv]. |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\PreguntaDerivacionTest::test_doc33_ca42_registrar_un_caso_ignora_el_campo` | ErrorException: Attempt to read property "derivacion_realizada" on null |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\PuntoCriticoYNodoPorCedulaTest::test_ca29_otro_exige_cual_y_se_guarda_el_texto` | No query results for model [App\Models\CasoCctv]. |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\PuntoCriticoYNodoPorCedulaTest::test_ca29_un_punto_activo_del_componente_se_acepta_y_es_opcional` | No query results for model [App\Models\CasoCctv]. |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\QaV13Test::test_qa_texto_de_otro_con_un_punto_de_la_lista_no_se_guarda` | ErrorException: Attempt to read property "punto_critico_id" on null |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\RegistrarTest::test_doc33_ca04_quien_tiene_la_casilla_registra_y_edicion_sin_ella_no` | Expected response status code [201, 301, 302, 303, 307, 308] but received 500. |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\RegistrarTest::test_doc33_ca05_registrar_exige_los_datos_y_el_soporte_es_opcional_e_imagen` | No query results for model [App\Models\CasoCctv]. |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\RegistrarTest::test_doc33_ca06_consecutivo_por_dependencia_independiente_y_doble_toque` | Failed asserting that null matches expected 'CCTV-001'. |
| 1 · en cadena: el caso no se creó | `SeguridadCctv\RegistrarTest::test_doc33_ca15_registrar_deja_auditoria` | No query results for model [App\Models\CasoCctv]. |
| 1 · en cadena: el caso no se creó | `Turnos\CargaMasivaCasosTest::test_doc24_ca05_ca09_ca10_cada_fila_nace_como_caso_atendido_con_las_horas_y_las_imagenes_del_archivo` | Expected response status code [201, 301, 302, 303, 307, 308] but received 500. |
| 1 · en cadena: el caso no se creó | `Turnos\CargaMasivaCasosTest::test_doc24_ca05_tambien_lee_las_imagenes_flotantes_sobre_la_celda` | Failed asserting that null matches expected 'Se cargó 1 caso: DC-001.'. |
| 1 · en cadena: el caso no se creó | `Turnos\CargaMasivaCasosTest::test_doc24_ca07_las_filas_repetidas_entre_si_o_con_un_caso_que_ya_existe_rechazan_el_archivo` | Session is missing expected key [exito]. |
| 1 · en cadena: el caso no se creó | `Turnos\CargaMasivaCasosTest::test_doc25_ca06_la_huella_de_repetidos_no_cruza_componentes` | Session is missing expected key [exito]. |
| 1 · en cadena: el caso no se creó | `Turnos\CasosDerivacionCrearTest::test_doc20_ca01_edicion_crea_caso_consecutivo_con_hora_del_servidor` | Expected response status code [201, 301, 302, 303, 307, 308] but received 500. |
| 1 · en cadena: el caso no se creó | `Turnos\CasosDerivacionCrearTest::test_doc20_ca02_el_codigo_no_se_repite_y_la_misma_clave_devuelve_el_mismo_caso` | Failed asserting that two arrays are identical. |
| 1 · en cadena: el caso no se creó | `Turnos\CasosDerivacionCrearTest::test_doc20_los_campos_son_obligatorios` | No query results for model [App\Models\Derivacion]. |
| 1 · en cadena: el caso no se creó | `Turnos\CasosDerivacionCrearTest::test_doc20_un_posible_duplicado_se_avisa_y_se_puede_confirmar` | Session is missing expected key [errors]. |
| 1 · en cadena: el caso no se creó | `Turnos\CasosDerivacionCrearTest::test_doc24_ca01_ca02_el_caso_se_crea_sin_soporte` | No query results for model [App\Models\Derivacion]. |
| 2 · sí/no comparado con 1 | `AislamientoPorComponenteTest::test_doc25_ca06_administracion_ve_el_componente_donde_esta_parado` | Expected response status code [200] but received 500. |
| 2 · sí/no comparado con 1 | `AislamientoPorComponenteTest::test_doc25_ca06_calle_y_basica_no_ven_ni_tocan_los_datos_del_otro` | Expected response status code [200] but received 500. |
| 2 · sí/no comparado con 1 | `DatosDemoPorComponenteTest::test_doc25_acc13_quien_esta_en_demo_abre_turnos_derivaciones_y_supervision` | Expected response status code [200] but received 500. |
| 2 · sí/no comparado con 1 | `ModulosPorComponenteTest::test_doc25_ca05_basica_recibe_403_en_cada_ruta_de_cada_modulo_y_calle_sigue_entrando` | Expected response status code [200] but received 500. |
| 2 · sí/no comparado con 1 | `Turnos\SupervisionTerritorialTest::test_ca07_sin_ubicacion_se_registra_igual` | Failed asserting that 'la página no muestra lo esperado |
| 2 · sí/no comparado con 1 | `Turnos\SupervisionTerritorialTest::test_ca08_los_lideres_consultan_filtran_y_descargan` | Expected response status code [200] but received 500. |
| 2 · sí/no comparado con 1 | `Turnos\SupervisionTerritorialTest::test_doc14_la_analitica_resume_por_criterio_dinamizador_supervisor_y_nodo` | Expected response status code [200] but received 500. |
| 3 · busca dentro del aviso (texto) | `AvisosCampanaPorComponenteTest::test_doc25_ca12_derivacion_vencida_avisa_solo_al_componente_y_a_administracion` | operator does not exist: text ->> unknown |
| 3 · busca dentro del aviso (texto) | `Turnos\CasosDerivacionAtenderTest::test_doc20_ca06_atender_exige_nodo_evidencias_y_si_no_y_cierra_a_hora_del_servidor` | Expected response status code [201, 301, 302, 303, 307, 308] but received 500. |
| 3 · busca dentro del aviso (texto) | `Turnos\CasosDerivacionPanelTest::test_doc20_ca11_un_solo_aviso_al_vencer_y_al_atender_se_retira` | operator does not exist: text ->> unknown |
| 3 · busca dentro del aviso (texto) | `Turnos\CasosDerivacionPanelTest::test_doc20_ca12_los_anteriores_siguen_y_su_hora_de_cierre_solo_la_ajusta_el_superadmin` | operator does not exist: text ->> unknown |
| 3 · busca dentro del aviso (texto) | `ViaPublicaPorComponenteTest::test_doc25_ca14_con_sesion_de_basica_abierta_se_consulta_y_atiende_un_caso_de_calle` | Expected response status code [201, 301, 302, 303, 307, 308] but received 500. |
| 3 · en cadena: transacción abortada | `CasosComunaYGestionTest::test_doc23_ca09_atender_exige_la_gestion_realizada_y_se_ve_en_la_ficha_y_el_excel` | current transaction is aborted, commands ignored until end |
| 3 · en cadena: transacción abortada | `Turnos\CasosDerivacionAtenderTest::test_doc20_ca07_pasadas_3h_exige_justificacion` | current transaction is aborted, commands ignored until end of transaction block |
| 3 · en cadena: transacción abortada | `Turnos\CasosDerivacionAtenderTest::test_doc20_ca08_no_se_atiende_dos_veces_y_no_deja_archivos` | current transaction is aborted, commands ignored until end of transactio |
| 3 · en cadena: transacción abortada | `Turnos\CasosDerivacionPanelTest::test_doc20_ca09_cierre_a_mano_solo_superadmin` | current transaction is aborted, commands ignored until end of transaction block |
| 4 · número «sin signo» fuera de rango | `UsuariosHc\UsuariosHcCaracterizacionCasosTest::test_doc26_ca11_tiempo_en_calle_rechaza_negativos_decimales_y_enormes` | value "65535" is out of range for type smallint |
| 5 · dirección mal formada da 500 | `IngresosEgresos\VerEstadiaTest::test_doc27_ca32_una_direccion_que_no_es_un_numero_da_404` | Expected response status code [404] but received 500. |
| 5 · dirección mal formada da 500 | `IntentaRomperloTest::test_ninguna_ruta_acepta_el_id_numerico_en_lugar_del_uuid` | Rutas que resuelven con el id numérico: |
| 5 · dirección mal formada da 500 | `SeguridadCctv\AsignacionTest::test_doc33_ca21_la_cedula_muestra_solo_el_nombre_de_una_persona_activa_del_componente` | Expected response status code [404] but received 500. |
| 6 · código de error de MySQL | `UsuariosHc\UsuariosHcCrearTest::test_doc26_ca06_no_se_repite_documento_ni_ficha_en_la_dependencia` | Session is missing expected key [errors]. |
| 7 · solo la prueba: sigue tras atrapar el error | `UsuariosHc\UsuariosHcModeloTest::test_doc26_uhc02_los_indices_unicos_admiten_vacios_y_comparan_lo_normalizado` | current transaction is aborted, commands ignored until e |
| 7 · solo la prueba: sigue tras atrapar el error | `UsuariosHc\UsuariosHcModeloTest::test_doc26_uhc02_una_ficha_con_historial_no_se_puede_borrar` | current transaction is aborted, commands ignored until end of transaction |
| 7 · solo la prueba: sigue tras atrapar el error | `VersionadoTest::test_no_pueden_existir_dos_versiones_con_el_mismo_numero` | current transaction is aborted, commands ignored until end of transaction block |
| 8 · la búsqueda distingue mayúsculas | `Turnos\AdminColaboradoresTest::test_tambien_busca_por_nombre` | Failed asserting that 'la página no muestra lo esperado |

## Fallas que no son de PostgreSQL

Salen en este equipo por cómo está armado. No cuentan en las 50.

| Prueba | Motivo |
|---|---|
| `MensajesDeValidacionTest::test_los_mensajes_salen_en_espanol` y `…_el_idioma_de_respaldo_es_ingles` | Sin `.env` no hay `APP_LOCALE=es`: los mensajes salen en inglés |
| `Turnos\AdminMarcacionesYNovedadesTest::test_el_resumen_mensual_compara_cada_semana_con_las_42_horas` | Busca la etiqueta en español «Sem. 7 sep.–13 sep.»; mismo motivo (idioma) |
| `EnvioPublicoTest::test_si_uno_de_los_archivos_no_sirve_no_entra_ninguno` y `EvidenciasDesdeLaFicha\LoQueNoCambiaTest::test_doc34_ca11_…` | Fallan en SQLite y pasan en PostgreSQL; no se investigaron |
