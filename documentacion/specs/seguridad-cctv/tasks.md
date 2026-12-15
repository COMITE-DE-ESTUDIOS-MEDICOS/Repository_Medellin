# Tareas: Seguridad CCTV (DOC-33)

Prefijo `CCTV`. Plan: [plan.md](plan.md). Pruebas en `tests/Feature/SeguridadCctv/`, un archivo
por tarea (para que las tareas en paralelo no choquen), con nombres `test_doc33_caNN_…`.

| Tarea | Qué | CA | Quién | Estado |
|---|---|---|---|---|
| CCTV-01 | **Base.** Migración (`casos_cctv` + `dependencia_usuario.responsable_cctv`), `CasoCctv` (+ `carpetaPara()` con la custodia), factory, `CasoCctvPolicy`, `User::puedeGestionarCctvEn` y `withPivot` en `User`/`Dependencia`, `Componente::MODULOS`, `EnlaceTurno` (tipo `seguridad_cctv`, `url()`, `esSeguridadCctv()`), `AccionAuditoria`, **todas** las rutas de `routes/turnos-admin.php` y `routes/turnos-publico.php`. Suite completa en verde (ajustar las pruebas que cuentan módulos). Prueba: `BaseTest` | CA-01 (política sin módulo), CA-04 (matriz de la política) | backend | Hecha |
| CCTV-02 | **Casilla en usuarios.** `UsuarioController` store/update + `_formulario.blade.php`: «Responsable de Seguridad CCTV» junto a «Aprueba novedades», auditada con antes/después; sincroniza el grupo de custodia «Responsables de Seguridad CCTV». Prueba: `CasillaTest` (marca Coordinación/Administración, Edición no llega al formulario, no da poder fuera del módulo, Edición sin casilla no abre la carpeta en el repositorio y con casilla sí) | CA-03, CA-04, CA-19 (repositorio) | backend | Hecha |
| CCTV-03 | **Registrar y corregir.** `Admin\SeguridadCctv\CasoController` (create/store/edit/update) + vistas `create`, `edit`, `_campos` (celular, `datetime-local`, `<x-campo-archivo nombre="soporte" camara formatos="imagenes" sello="Seguridad CCTV">`, número en grande al guardar). Prueba: `RegistrarTest` | CA-04 (registra), CA-05, CA-06, CA-13, CA-15 (registrar, corregir) | backend | Hecha |
| CCTV-04 | **Ficha, cerrar, anular, imágenes.** `Admin\SeguridadCctv\FichaController` (show/cerrar/anular/archivo) + vista `show` (asignado y quien atendió, tiempos, quién cerró o anuló; imágenes solo con `@can('verImagenes')`). Prueba: `FichaTest` | CA-01 y CA-02 (ficha), CA-04 (cierra), CA-10 (se ve «1 h 25 min», sin «vencido»), CA-12, CA-14, CA-15 (cerrar, anular, archivo), CA-19 (app) | backend | Hecha |
| CCTV-05 | **Lista con Filament.** `App\Livewire\SeguridadCctv\Casos` (columnas y filtros de la spec, 25/50/100, fila → ficha) + página `index.blade.php` con «Nuevo caso» y «Enlace para atender». Prueba: `ListaTest` (`Livewire::test` con dependencia y componente a mano) | CA-01 y CA-02 (lista) | frontend | Hecha |
| CCTV-06 | **Enlace público `/c/{token}`.** `Publico\SeguridadCctvController` (mostrar/cedula/caso/soporte/atender) + `publico/seguridad-cctv.blade.php` (de `publico/derivacion.blade.php`). Prueba: `EnlaceTest` | CA-01 (enlace de un componente sin el módulo), CA-07, CA-08, CA-18, CA-09, CA-10 (cálculo), CA-11, CA-15 (consultar, atender) | backend | Hecha |
| CCTV-07 | **Crear y revocar el enlace CCTV.** `EnlaceTurnoController` (store/revocar: `authorize('compartirEnlace')` si el tipo es CCTV), `enlaces/create.blade.php` (opción solo para quien puede), `enlaces/index.blade.php` (contador). Prueba: `EnlaceAdminTest` | CA-04 (comparte el enlace; Edición sin casilla no) | backend | Hecha |
| CCTV-08 | **Menú.** `sidebar.blade.php`: «Seguridad CCTV» en «Atención territorial», debajo de Derivaciones. **Avisar a José (UHC-06 toca el mismo archivo).** Prueba: `MenuTest` | CA-01 (menú) | frontend | Hecha |
| CCTV-09 | **Manual mínimo y documentación.** Sección del manual (`manual/_contenido.blade.php`): registrar, compartir el enlace, atender, cerrar. `CHANGELOG.md`. En `documentacion/docs/context/`: RN-01, RN-43, RN-48, RN-49 cambiadas, RN-67 y RN-68 nuevas, glosario y tabla de estados. `docs/` sin cambios | — | frontend | Hecha |
| CCTV-10 | **Cierre de la tanda 1.** Suite completa; contra MySQL local: dos registros a la vez (número único) y dos atenciones a la vez; `npm run build`. Después del despliegue: el superadministrador enciende el módulo en Calle y marca a Freddy (Edición + casilla). Estado en la spec y en `documentacion/README.md` | — | qa | Pendiente |
| CCTV-11 | **Reporte ejecutivo.** `Admin\SeguridadCctv\ReporteController@index` + `reporte.blade.php` + botón «Reporte» en `index.blade.php`. Cálculo en PHP sobre una consulta plana (plan D8). Prueba: `ReporteTest` con tiempos conocidos (p. ej. 30, 60, 90, 240 min → promedio 1 h 45 min, mediana 1 h 15 min, mín 30 min, máx 4 h). Verificar la consulta en MySQL | CA-16, CA-01 y CA-02 (reporte), CA-14 (anulado no cuenta) | backend | Hecha |
| CCTV-12 | **Excel.** `ReporteController@exportar` con `Xlsx::libro`: hoja «Casos» (todas las columnas de la ficha, fotos con `Xlsx::miniatura` solo si `verImagenes`) y hoja «Resumen» (las cifras de CCTV-11). Prueba: `ExcelTest` | CA-17, CA-01 y CA-02 (Excel), CA-19 (Excel sin fotos para Edición sin casilla) | backend | Hecha |
| CCTV-13 | **Asignación opcional por cédula y nodo del que atiende (spec v1.1).** Persona asignada y nodo opcionales al registrar y al corregir; búsqueda por cédula (muestra el nombre de la persona de campo activa del componente, sin lista desplegable); en el enlace, con asignada solo ella atiende y las demás reciben «Este caso está asignado a otra persona» (también al enviar); sin asignada, cualquiera en turno; sin nodo, toma el de quien atiende; «Sin asignar» y «Sin nodo» en lista, ficha y Excel. Manual (`manual/_contenido.blade.php`) ajustado. Prueba: `AsignacionTest` | CA-05 (ajuste), CA-20, CA-21, CA-22, CA-23, CA-24, CA-25 | backend+frontend | Hecha |
| CCTV-14 | **Cerrar sin enlace (spec v1.2).** Migración: `motivo_cierre_sin_enlace` (texto, nulo) en `casos_cctv`. Policy `cerrarSinEnlace` = `puedeGestionarCctvEn` y estado Abierto. `FichaController@cerrarSinEnlace` (PATCH `cctv/{caso}/cerrar-sin-enlace`): valida hora de respuesta (no futura, no antes del requerimiento), cédula opcional (persona de campo activa del componente, sin exigir turno), motivo obligatorio (≤1000), justificación opcional; en transacción con `lockForUpdate` revalida Abierto; llena atendido_at, tiempo, persona, nodo (el del caso o el de la persona), cerrado_por/at y el motivo; estado Cerrado; auditoría. Ficha: botón y formulario «Cerrar sin enlace» y la marca «Cerrado sin enlace» con el motivo. Manual. Prueba: `CerrarSinEnlaceTest` (`test_caNN_…`) | CA-26, CA-27, CA-28 | backend+frontend | Hecha |
| CCTV-15 | **Punto crítico con «Otro» y nodo por cédula (spec v1.3, §11).** Migración: `punto_critico_id` (nulo, FK) y `punto_critico_otro` (texto, nulo) en `casos_cctv`. Registro y «Corregir»: lista de puntos críticos activos del componente + «Otro» con «¿Cuál?» obligatorio; se rechaza uno de otro componente o inactivo; auditoría de «Corregir» con antes y después. Ficha y hoja «Casos» del Excel: punto, texto de «Otro» o «Sin punto crítico». La búsqueda por cédula devuelve también el nodo de la persona y la pantalla lo pone en «Nodo que atiende» si está vacío | CA-29, CA-30 | Backend + frontend | 0,5 | Hecha 2026-12-02 · `PuntoCriticoYNodoPorCedulaTest` (`test_ca29_…`, `test_ca30_…`) |
| CCTV-16 | **Nodo en el enlace y aviso por la campana (spec v1.3, §11).** En /c, si el caso y la persona que atiende no tienen nodo, el enlace pide un nodo activo del componente (obligatorio; validado en el servidor); si alguno tiene, no se pregunta. Notificación `CasoCctvAtendido` (canal `database`, `mensaje` y `url` relativa a la ficha) a responsables CCTV y Coordinación del componente y al coordinador líder (`usuariosDelComponente`); pestaña «Seguridad CCTV» en `NotificacionController::TIPOS` | CA-31, CA-32 | Backend + frontend | 0,5 | Hecha 2026-12-02 |
| CCTV-17 | **Reporte de trazabilidad (spec v1.4, §12).** `ReporteController`: filtros (`filtros()` / `consulta()`), Excel con enlace «Ver imagen» a `cctv.archivo` (o «Con archivo» sin permiso), columnas de trazabilidad al final, `imagenes()` con el ZIP (en su Excel, miniatura de `AlmacenamientoDocumentos::miniatura()` y enlace relativo a la imagen del ZIP; `App\Support\ZipEvidencias`: tope de `config('repositorio.zip_reportes')`, sin recomprimir, `addFile` desde el disco). Policy `descargarImagenes`; `AccionAuditoria::CasoCctvImagenesDescargadas`; ruta `cctv.imagenes`; filtros y botón en `reporte.blade.php`. Pruebas `ReporteTrazabilidadTest`; `ExcelTest` y `EvidenciasDesdeLaFicha\LoQueNoCambiaTest` ajustadas (enlace en vez de miniatura). CHANGELOG, manual y RN-67 | CA-33 a CA-37 | Edwar | Hecha en local (2026-12-14): suite completa ✔ en SQLite (1409). Falta: la consulta de filtros contra MySQL y el ZIP con un rango real en Pruebas (`fastcgi_read_timeout` de nginx ≥ 300 s) |

## Orden, tandas y paralelo

| Tarea | Tanda | Tipo | Horas | Depende de | En paralelo con |
|---|---|---|---|---|---|
| CCTV-01 | 1 | backend | 1,5 | — | nada: va sola y primero |
| CCTV-02 | 1 | backend | 1 | 01 | 03, 04, 05, 06, 07, 08, 09 |
| CCTV-03 | 1 | backend | 2 | 01 | 02, 04, 05, 06, 07, 08, 09 |
| CCTV-04 | 1 | backend | 1,5 | 01 | 02, 03, 05, 06, 07, 08, 09 |
| CCTV-05 | 1 | frontend | 1,5 | 01 | 02, 03, 04, 06, 07, 08, 09 |
| CCTV-06 | 1 | backend | 2,5 | 01 | 02, 03, 04, 05, 07, 08, 09 |
| CCTV-07 | 1 | backend | 0,5 | 01 | 02, 03, 04, 05, 06, 08, 09 |
| CCTV-08 | 1 | frontend | 0,25 | 01 | todas las de la tanda 1 |
| CCTV-09 | 1 | frontend | 1 | 01 | todas las de la tanda 1 |
| CCTV-10 | 1 | qa | 0,75 | 02 a 09 | — |
| CCTV-11 | 2 | backend | 2 | 05 (botón en `index.blade.php`) | puede empezar en paralelo con la tanda 1 si deja el botón para el final |
| CCTV-12 | 2 | backend | 1,5 | 11 (mismo controlador) | — |

Tanda 1: unas 12,5 h de trabajo; en reloj, con 02 a 09 en paralelo, unas 5 h
(01 → 06, la más larga → 10). Tanda 2: 3,5 h seguidas.

**Archivos de cada tarea (ninguno se repite entre 02 y 09):**

- 01: migración, `CasoCctv`, factory, `CasoCctvPolicy`, `User`, `Dependencia`, `Componente`,
  `EnlaceTurno`, `AccionAuditoria`, `routes/turnos-admin.php`, `routes/turnos-publico.php`.
- 02: `UsuarioController`, `admin/usuarios/_formulario.blade.php`.
- 03: `SeguridadCctv/CasoController`, `seguridad-cctv/{create,edit,_campos}`.
- 04: `SeguridadCctv/FichaController`, `seguridad-cctv/show`.
- 05: `Livewire/SeguridadCctv/Casos`, `seguridad-cctv/index`.
- 06: `Publico/SeguridadCctvController`, `publico/seguridad-cctv`.
- 07: `EnlaceTurnoController`, `enlaces/{create,index}`.
- 08: `sidebar.blade.php`.
- 09: manual, `CHANGELOG.md`, `documentacion/docs/context/`.
- 11-12: `SeguridadCctv/ReporteController`, `seguridad-cctv/reporte`, una línea en `seguridad-cctv/index`.

Nadie fuera de CCTV-01 toca `routes/`, `Componente.php`, `User.php`, `EnlaceTurno.php` ni
`AccionAuditoria.php`. Si una tarea necesita algo ahí, lo pide; no lo agrega.

## Consultas a verificar en MySQL

- CCTV-03: `lockForUpdate()->max('numero')` con el índice único `(dependencia_id, numero)`.
- CCTV-06: `lockForUpdate` del caso al atender (SQLite no lo prueba).
- CCTV-05, 11, 12: filtro de rango sobre `requerido_at` (datetime) y el orden de la lista.
- CCTV-11: la consulta del reporte (plana, sin `GROUP BY`; si alguien la pasa a SQL agrupado,
  `reorder()` y verificar `ONLY_FULL_GROUP_BY`).

## Candidatos

Los de la spec (C-01 a C-07). Del plan: ocultar el grupo de custodia de CCTV de la pantalla
de grupos si se desalinea de la casilla.
