# Tareas: Cargar evidencias desde la ficha (DOC-34)

Prefijo `EVF`. Plan: [plan.md](plan.md). Pruebas en `tests/Feature/EvidenciasDesdeLaFicha/`, un
archivo por tarea (para que las tareas en paralelo no choquen), con nombres `test_doc34_caNN_…`.

**Orden:** EVF-01 y EVF-03 pueden ir **en paralelo** (no comparten archivos). EVF-02 empieza
cuando EVF-01 deja las rutas y las habilidades. EVF-04 al final.

| Tarea | Qué | CA | Quién | Horas | Estado |
|---|---|---|---|---|---|
| EVF-01 | **Cargar (servidor).** `Derivacion::carpetaPara()`, `cargarEvidencia` en `DerivacionPolicy` (Edición en adelante + Solucionado; **`corregirHoras` sin tocar**) y en `CasoCctvPolicy` (`verImagenes` + Atendido/Cerrado), `Admin\EvidenciaFichaController` (`derivacion`, `cctv`, `cargar()` privado: validar, transacción con relectura `lockForUpdate`, rechazo si la tarjeta ya tiene archivo, `Documento` con `creado_por`, `guardarVersion`, solo la columna `evidenciaN_documento_id`, borrar el archivo en el `catch`, auditoría), las dos rutas `POST …/evidencias/{n}` en `routes/turnos-admin.php`, `AccionAuditoria::EvidenciaCargadaDesdeFicha`. Prueba: `CargarTest` | CA-01, CA-02, CA-03 (dirección directa: Lectura en Derivaciones; Edición sin casilla y Lectura en CCTV), CA-04, CA-05, CA-06, CA-07, CA-08 (relectura en la transacción), CA-09 | backend | 4 | Hecha |
| EVF-02 | **Tarjetas en las dos fichas.** Componente `x-tarjeta-evidencia`; `derivaciones/show.blade.php` y `seguridad-cctv/show.blade.php` lo usan (CCTV: las 4 tarjetas con «Sin archivo», siempre dentro de `@can('verImagenes')`); botón «Cargar evidencia» con `x-campo-archivo` solo con `@can('cargarEvidencia')` y en tarjeta vacía de evidencia (no soporte); «Abrir en el repositorio» con `@can('view', $documento)`; «Cargada desde la ficha por… el…» (`creado_por`) y «Versión N · cambiada el… por…» (`versionActual->numero > 1`). Eager loads en `DerivacionController::show` y `FichaController::show` (sin `array_filter`). Prueba: `TarjetasTest` | CA-01 y CA-02 (texto en la tarjeta), CA-03 (sin botón), CA-04 (sin botón en tarjeta llena), CA-05 (sin botón en Pendiente/Abierto/Anulado), CA-10, CA-11 (texto «Versión 2…») | frontend | 3 | Hecha |
| EVF-03 | **Lo que no cambia.** Solo pruebas sobre código existente. CA-12: Edición, Coordinación y Administración no ven «Cerrar a mano (contingencia)» en la ficha de una derivación Pendiente y el `PATCH derivaciones/{id}/contingencia` les da 403; el superadministrador sí. CA-11 (servidor): con una versión 2 subida por `documentos.versiones` (o `guardarVersion`), `cctv.archivo`, el Excel/ZIP de derivaciones y el Excel de CCTV sirven la versión 2; la 1 sigue en `documento_versiones`; el caso no cambia. Prueba: `LoQueNoCambiaTest` | CA-11 (versión vigente en ficha, Excel y ZIP), CA-12 | backend | 2 | Hecha |
| EVF-04 | **Documentación y cierre.** `documentacion/docs/context/domain.md`: RN-32 y RN-67 con el texto de la spec. Manual (`resources/views/manual/`): completar evidencias desde la ficha y cambiar una existente por el repositorio. `CHANGELOG.md`. Contra MySQL local: dos cargas a la vez en la misma tarjeta (queda una, la segunda ve el mensaje, sin archivo huérfano en `storage`). Suite completa y `npm run build` | CA-08 (MySQL) | frontend | 1,5 | Hecha (documentación, manual y CHANGELOG; en MySQL: `CargarTest` pasa 10/10 con `DB_CONNECTION=mysql DB_DATABASE=documenta_pruebas_mysql DB_URL=`, incluida la relectura con `lockForUpdate`; la carrera real de dos procesos a la vez no se automatizó y falta probarla a mano (probada con dos procesos en PostgreSQL 18 el 2026-12-28, ver abajo); suite completa y `npm run build` pendientes de cerrar con EVF-02) |

## Verificación en PostgreSQL 18 (COR-06 de DOC-39, 2026-12-28)

Informe de `qa` sobre el árbol de `feature/doc39-entregas-2-y-5` (`3d8e891` más cambios sin commit), en
una base local de usar y tirar (`documenta_cor06`, ya borrada). Sin datos reales. Comprobaciones comunes:
las 69 migraciones suben de cero, se revierten todas y vuelven a subir sin errores; los cuatro seeders de
demostración corren en PostgreSQL; las pantallas por GET como superadministrador dan 200 (solo se miró el
código de respuesta). **No es una verificación contra MySQL.** El estado de las tareas no cambia. Resumen en
la fila COR-06 de [tasks-entregas-2-y-5.md](../migracion-postgresql/tasks-entregas-2-y-5.md).

- `php artisan test --filter=EvidenciasDesdeLaFicha`: 22 de 22.
- **La carrera de EVF-04, que quedaba «falta probarla a mano», ya se probó con dos procesos a la vez** sobre
  una tarjeta de Derivaciones: la segunda carga recibe «Esta evidencia ya tiene un archivo; no se reemplaza»,
  con 0 archivos huérfanos y 1 documento. CCTV usa el mismo método, pero no se corrió por separado. Fue en
  PostgreSQL, no en MySQL.

**Queda manual:** la prueba visual desde la ficha.
