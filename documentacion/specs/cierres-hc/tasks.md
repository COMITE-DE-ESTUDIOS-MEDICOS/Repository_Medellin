# Tareas: Cierres de periodo de Habitante de Calle (DOC-30)

> **Estado: Borrador**, con el plan, para que Edwar lo apruebe. Spec v0.3 aprobada (D-32).

Prefijo `CIE`. Plan: [plan.md](plan.md). Spec: [spec.md](spec.md) v0.3. Pruebas en
`tests/Feature/Cierres/`, con nombres `test_doc30_caNN_…`. Una tarea a la vez, cada una con la
suite completa pasando.

**Reparto:** Edwar construye DOC-30. José construye DOC-29 (el generador del reporte, que CIE-06
necesita) e IYE-07 (cambio de capacidad, que CIE-07 completa). Estimación en días-persona.
**Depende** nombra también las tareas y specs de otros (IYE-NN de DOC-27, DOC-29).

**Sin esperar a DOC-29:** CIE-01 a CIE-05 (y CIE-07 en cuanto exista IYE-07). Se prueban con
cierres de la fábrica (CIE-01). **Esperan a DOC-29:** CIE-06, y por ella CIE-08 y CIE-09.

## Tareas

| Tarea | Qué | CA | Tipo | Quién | Est. | Depende | PA | Estado |
|---|---|---|---|---|---|---|---|---|
| CIE-01 | **Esquema, modelo, Policy y auditoría.** Migración `crear_cierres` (plan D1: `periodo` `char(7)`, `version`, `ruta`, `tamano`, `cerrado_por`, `reabierto_*`, `motivo_reapertura`, `desactualizado_*`; único `(sede_id, periodo, version)`); modelo `Cierre` con `DependenciaScope` + `DelComponente`, relaciones, `nombrePeriodo()` («diciembre de 2026» con `locale('es')`), **sin método de borrar**; fábrica con `reabierto()`, `desactualizado()` y bytes fijos en `Storage::fake`; `CierrePolicy` con `ExigeRegistroDelComponente` (`viewAny`/`view`/`descargar` cualquier rol, por ahora; `create` y `reabrir` con `puedeGestionarEn`, `reabrir` solo sin `reabierto_en`); `Cierre::class` en la lista de Policies de `ModulosPorComponenteTest`; `CierreCreado`, `CierreReabierto`, `CierreDescargado` en `AccionAuditoria`. Pruebas de la Policy: Lectura, Edición, Coordinación, líder, superadministrador; otro componente; otra dependencia; sin módulo | CA-20 (Policy), CA-25 (modelo y Policy) | Backend | Edwar | 0,5 | DOC-27 (construida) | PA-06, PA-11 | Hecha 2026-12-02 |
| CIE-02 | **Bloqueo por periodo cerrado.** `App\Services\CierresDePeriodo::exigirAbiertos($accion, $estadia, $tramos)` (plan D3): meses que toca cada tramo `[desde, hasta)` en hora de Colombia, sedes bloqueadas en orden de `id`, **lectura con bloqueo** de `cierres` con `reabierto_en` nulo, rechazo en la clave `periodo` nombrando todos los periodos; sin consultar ninguna habilidad. Inyectado en `RegistroEstadias` y llamado en los seis métodos **después de escribir y antes de auditar**, con los tramos de la tabla del plan D3 (fecha de ingreso y de egreso de A a B; sede de antes y nueva; motivo, destino y proyección con toda la permanencia; procedencia, comuna, orientación, condiciones y observaciones, ninguno). `exigirDentroDelMes` y `pasarDelMes` no se tocan. Sin cambios en `Estadias.php` (ya muestra el error y deja la ventana abierta; una prueba de la ventana lo confirma) | CA-04, CA-05, CA-06, CA-07, CA-08, CA-09, CA-14 (en secuencia) | Backend | Edwar | 1,25 | CIE-01 | PA-05, PA-09, PA-10 | Hecha 2026-12-02 |
| CIE-03 | **Reabrir y Desactualizado.** `CierresDePeriodo::reabrir($cierreId, $motivo)` (plan D5: sede bloqueada, relectura con bloqueo, «ya está abierto» al doble envío, autorizar, motivo obligatorio hasta 500, `reabierto_*`, `CierreReabierto`); en `exigirAbiertos`, la marca de las versiones sin `desactualizado_en` de los periodos tocados (`desactualizado_accion`, `desactualizado_estadia_id`) y **un** aviso por periodo; notificación `CierreDePeriodo` (canal `database`, `mensaje` y `url` relativa) con `reabierto()` al coordinador líder y `desactualizado()` a Coordinación del componente y Administración, activos, sin quien hizo la acción (P-03); en `NotificacionController::TIPOS['usuarios_hc']` | CA-17 (sin la descarga), CA-18, CA-19 (reabrir sin cambios no marca), CA-23 (reabrir) | Backend | Edwar | 0,75 | CIE-02 | PA-06 | Hecha |
| CIE-04 | **Descargar cierre.** Ruta `GET ingresos-egresos/cierres/{cierre}/descargar` con `whereNumber` y `can:descargar,cierre`; `CierreController@descargar` (archivo del disco tal cual, `no-store`, `nosniff`, nombre de P-05, 404 si falta el archivo); `CierreDescargado` cada vez; `cierre` en `ModulosPorComponenteTest::parametrosEn()`. Pruebas: bytes idénticos después de cambiar nombre y documento de la persona, el nombre de la sede y, tras reabrir, una estadía; otro componente y otra dependencia, 404; sin módulo, 403; no hay otra dirección que entregue el archivo | CA-03 (con fábrica), CA-21 (descarga), CA-22, CA-23 (descarga) | Backend | Edwar | 0,5 | CIE-01 | PA-02 | Hecha |
| CIE-05 | **Pantalla «Cierres».** Ruta `GET ingresos-egresos/cierres` (`can:viewAny,App\Models\Cierre`); vista con los `@push` de Filament; `Livewire\IngresosEgresos\Cierres` (plan D7): consulta con scopes y subconsulta `periodo_cerrado`, columnas de §5, la más reciente arriba, filtros de sede (con inactivas), año y mes guardados por componente y página en la dirección; acciones «Descargar cierre» (enlace), «Reabrir periodo» (solo sin `reabierto_en`, motivo y confirmación, error + `halt()`), «Ver historial» (ventana con eventos en orden y sin valores, horas en 12 h); línea del menú debajo de «Ingresos y egresos». Cada acción con `->authorize()`. **Sin** «Cerrar periodo» (CIE-06). En claro, oscuro y celular | CA-20 (acción reabrir), CA-21 (lista y menú), CA-24, CA-25 (sin acción ni ruta) | Frontend | Edwar | 1 | CIE-03, CIE-04 | PA-11 | Hecha |
| CIE-06 | **Cerrar periodo.** `CierresDePeriodo::cerrar($sedeId, $periodo)` (plan D4): sede bloqueada como **primera** consulta de la transacción, autorizar, mes terminado en Colombia, no Cerrado (lectura con bloqueo), generador de DOC-29 con esa sede del día 1 al último, archivo en `repositorio.disco` (`cierres/{dependencia}/{sede}/{periodo}-v{n}-{uuid}.xlsx`), versión siguiente, `CierreCreado`; `UniqueConstraintViolationException` → «ya está cerrado»; error del generador → nada guardado y «Intenta de nuevo». Acción de encabezado «Cerrar periodo» (sede del componente con inactivas, `type="month"` con `max` = mes anterior, confirmación con el texto de §1). `CierrePolicy::viewAny/view/descargar` pasan a usar la habilidad de descarga de DOC-29. CA-03 se repite con un archivo real | CA-01, CA-02, CA-03 (archivo real), CA-11, CA-12, CA-13, CA-14, CA-15, CA-16, CA-19 (versión siguiente), CA-20 (acción cerrar), CA-23 (cerrar) | Backend + frontend | Edwar | 1 | CIE-05; **DOC-29 aprobada y su generador en `develop` (José)** | PA-01, PA-03, PA-07, PA-09, PA-14 | Espera a DOC-29 |
| CIE-07 | **Capacidad en periodo cerrado.** En «Cambiar capacidad» de IYE-07: dentro de su transacción y con la sede bloqueada, `exigirAbiertos('capacidad', null, [[sede, vigente_desde, siguiente vigente_desde o null]])` antes de escribir, salvo que la capacidad nueva sea igual a `capacidadEn(vigente_desde)` (P-01). Si José ya la puso en IYE-07, esta tarea es solo la prueba. Rechazo también para el superadministrador; una vigencia solo en meses abiertos se acepta | CA-10 | Backend | Edwar | 0,25 | CIE-02, **IYE-07 (José)** | PA-08 | **Hecha.** La comprobación quedó en `SedesIngresos::cambiarCapacidad` (tramo desde `vigente_desde` hasta la siguiente vigencia; igual a la vigente no se comprueba, P-01). El error `periodo` sale como aviso «No se guardó» en la acción de Filament. Prueba en `Cierres/CapacidadPeriodoCerradoTest` |
| CIE-08 | **Verificación.** Suite completa; `doc30` contra MySQL (`DB_CONNECTION=mysql DB_DATABASE=documenta_pruebas_mysql DB_URL= php artisan test --filter=doc30`) con las consultas del plan; concurrencia a mano con dos sesiones de `tinker` (plan, «Consultas que se verifican contra MySQL», punto 5) y tiempo de un cierre de la sede más grande; recorrido en el navegador con Lectura, Edición, Coordinación, líder y superadministrador en Básica y Estabilización, en celular y en oscuro: cerrar, rechazo de un egreso, reabrir, cambio, aviso, Desactualizado, cerrar v2, descargar, historial, Auditoría | — (repite CA-13, CA-14, CA-21 en MySQL) | Backend | Edwar | 0,5 | todas las anteriores | — | Pendiente |
| CIE-09 | **Documentación y manual.** La lista del plan («Documentación»): RN-65, sumas a RN-58/59/60, RN-04, RN-06, RN-38, estados, glosario, `docs/FILAMENT.md`, `CHANGELOG.md`, estado de spec y plan, `documentacion/README.md`; sección «Cierres» del manual | — | Frontend (docs) | Edwar | 0,5 | CIE-06, IYE-12 (José; si no está, CIE-09 agrega RN-57 a RN-61) | PA-02 | Pendiente |

**Suma:** 6,25 días-persona de Edwar (4 sin esperar a DOC-29: CIE-01 a CIE-05; 2,25 después).

## Criterios y pruebas

| CA | Tarea | Prueba |
|---|---|---|
| CA-01 | CIE-06 | `test_doc30_ca01_solo_se_cierra_un_mes_terminado_en_hora_de_colombia` |
| CA-02 | CIE-06 | `test_doc30_ca02_cerrar_crea_la_version_1_con_el_reporte_de_esa_sede_y_ese_mes` |
| CA-03 | CIE-04, CIE-06 | `test_doc30_ca03_la_descarga_es_el_archivo_guardado_byte_a_byte` ✓ (falta CIE-06) |
| CA-04 | CIE-02 | `test_doc30_ca04_ingreso_y_egreso_en_un_mes_cerrado_se_rechazan_sin_guardar_nada` ✓ |
| CA-05 | CIE-02 | `test_doc30_ca05_corregir_fecha_o_sede_reabrir_y_anular_que_tocan_un_mes_cerrado_se_rechazan` ✓ |
| CA-06 | CIE-02 | `test_doc30_ca06_nadie_salta_el_bloqueo_ni_coordinacion_ni_lider_ni_superadministrador` ✓ |
| CA-07 | CIE-02 | `test_doc30_ca07_los_bordes_de_las_doce_de_la_noche_con_diciembre_cerrado` ✓ |
| CA-08 | CIE-02 | `test_doc30_ca08_motivo_destino_y_proyeccion_se_bloquean_y_los_demas_datos_no` ✓ |
| CA-09 | CIE-02 | `test_doc30_ca09_un_cambio_que_toca_dos_periodos_cerrados_los_nombra_a_los_dos` ✓ |
| CA-10 | CIE-07 | `test_doc30_ca10_la_capacidad_de_un_mes_cerrado_no_cambia_ni_para_el_superadministrador` ✓ |
| CA-11 | CIE-06 | `test_doc30_ca11_cada_sede_y_cada_mes_se_cierran_por_separado` |
| CA-12 | CIE-06 | `test_doc30_ca12_cerrar_no_cambia_ninguna_estadia` |
| CA-13 | CIE-06 (+ MySQL en CIE-08) | `test_doc30_ca13_un_periodo_cerrado_no_se_vuelve_a_cerrar_y_dos_envios_dan_un_cierre` |
| CA-14 | CIE-02, CIE-06 (+ MySQL en CIE-08) | `test_doc30_ca14_lo_guardado_antes_de_cerrar_esta_en_el_archivo_y_lo_de_despues_se_rechaza` ✓ (secuencia de CIE-02; falta CIE-06) |
| CA-15 | CIE-06 | `test_doc30_ca15_si_el_archivo_falla_no_queda_cierre` |
| CA-16 | CIE-06 | `test_doc30_ca16_sede_inactiva_y_mes_sin_movimientos_se_cierran_con_ceros` |
| CA-17 | CIE-03 (+ descarga en CIE-04) | `test_doc30_ca17_reabrir_exige_motivo_conserva_la_version_y_avisa_al_lider` ✓ (sin la descarga, CIE-04) |
| CA-18 | CIE-03 | `test_doc30_ca18_el_primer_cambio_tras_reabrir_desactualiza_y_avisa_una_sola_vez` ✓ |
| CA-19 | CIE-03, CIE-06 | `test_doc30_ca19_reabrir_y_cerrar_sin_cambios_deja_la_anterior_vigente_y_crea_la_siguiente` (reabrir sin cambios ✓; falta cerrar de nuevo, CIE-06) |
| CA-20 | CIE-01, CIE-05, CIE-06 | `test_doc30_ca20_solo_coordinacion_lider_y_superadministrador_cierran_y_reabren` |
| CA-21 | CIE-04, CIE-05 (+ `ModulosPorComponenteTest`) | `test_doc30_ca21_solo_el_componente_de_la_sesion_y_otra_dependencia_no_encontrado` |
| CA-22 | CIE-04 | `test_doc30_ca22_el_archivo_solo_sale_por_la_descarga_con_permiso` |
| CA-23 | CIE-03, CIE-04, CIE-06 | `test_doc30_ca23_cerrar_reabrir_y_descargar_quedan_en_la_auditoria` (abre la pantalla de Auditoría) (solo reabrir ✓; faltan cerrar y descargar) |
| CA-24 | CIE-05 | `test_doc30_ca24_el_historial_muestra_cierres_reaperturas_y_desactualizaciones_en_orden` |
| CA-25 | CIE-01, CIE-05 | `test_doc30_ca25_no_hay_accion_ni_direccion_para_borrar_o_reemplazar_un_cierre` |

## Orden y paralelo

```
DOC-27 (construida)
CIE-01 ─ CIE-02 ─ CIE-03 ─┐
   └──── CIE-04 ──────────┴─ CIE-05 ─ CIE-06 ─ CIE-08 ─ CIE-09
                                        ↑
                          DOC-29 aprobada + generador (José)
CIE-02 + IYE-07 (José) ─ CIE-07 ─ CIE-08
IYE-12 (José) ─ CIE-09
```

**Archivos compartidos:** `RegistroEstadias.php` (CIE-02, CIE-03; Edwar, que ya es su dueño desde
IYE-09). `routes/ingresos-egresos.php` y `sidebar.blade.php` (CIE-04, CIE-05; José los toca en
IYE-08: lo que llegue segundo se acomoda). `ModulosPorComponenteTest` (CIE-01 y CIE-04, después de
IYE-08). El componente de sedes de IYE-07 (José; CIE-07 lo toca después). El generador de DOC-29
(José; CIE-06 solo lo llama). `NotificacionController.php` (CIE-03).

## Calendario propuesto

Edwar está en DOC-26 y DOC-27 hasta el 15/12 (UHC-17 termina el 16/12 en la mañana,
`ingresos-y-egresos-hc/tasks.md`). Días hábiles después: 16 (tarde), 17, 18, 21, 22, 23, 24, 28,
29, 30 y 31/12 (25/12 festivo).

| Fecha | Edwar | Depende de José |
|---|---|---|
| 16/12 (tarde) | CIE-01 (0,5) | — |
| 17/12 | CIE-02 (1) | — |
| 18/12 | CIE-02 (0,25), CIE-03 (0,75) | — |
| 21/12 | CIE-04 (0,5), CIE-05 (0,5) | IYE-07 en `develop` → CIE-07 |
| 22/12 | CIE-05 (0,5), CIE-07 (0,25); holgura 0,25 | — |
| 23/12 en adelante | **CIE-06 (1)** en cuanto llegue el generador; después CIE-08 (0,5) y CIE-09 (0,5) | DOC-29 aprobada y su generador en `develop` |

**¿Llega antes del primer cierre?** El de diciembre se puede hacer desde el 1/1/2027 y no se pierde
nada si se hace unos días después (el bloqueo empieza al cerrar). Sin DOC-29, DOC-30 llega al 22/12
con todo menos el botón «Cerrar periodo». **El riesgo es DOC-29:** si su generador no está en
`develop` hacia el 28/12, el primer cierre se corre a la primera semana de enero. Producción espera
además a jurídica (PA-02) y a que DOC-26 y DOC-27 salgan.

## Solo Edwar

| Qué | Para qué | Cuándo |
|---|---|---|
| Aprobar este plan; responder P-01 a P-05 (o dejar las respuestas por defecto) | Empezar el 16/12 | Antes del 16/12 |
| Aprobar DOC-29 (sus PA-01, PA-02 y PA-03) y acordar con José la fecha del generador y el contrato del plan («Lo que DOC-30 necesita del generador») | CIE-06 | Antes del 21/12 |
| Avisar a José (o anotar en la fila de IYE-07 de `ingresos-y-egresos-hc/tasks.md`) que «Cambiar capacidad» va en transacción con la sede bloqueada y llama `exigirAbiertos` si CIE-02 ya está (plan D9) | CA-10 | Al aprobar este plan |
| Corregir la cabecera de la spec (dice v0.2 y «Aprobó: Pendiente») | Consistencia | Cuando quiera |

## Pendiente para salir a producción

- PA-02 (plazo de conservación de los archivos, jurídica).
- DOC-29 en producción (el cierre usa su generador) y DOC-26 y DOC-27 en producción.
- `CHANGELOG.md` con la sección de la versión.
