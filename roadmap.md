# Roadmap de Documenta

Punto de entrada para retomar el trabajo. El detalle está en cada spec. Última revisión: 2026-12-28.

## Cómo retomar

1. Busca la primera historia `En curso`; si no hay, la siguiente `Lista`.
2. Abre solo su spec, su plan y sus tareas.
3. Al cerrar una tarea, actualiza su `tasks.md` y esta tabla en el mismo cambio.

Hoy la primera `En curso` es **DOC-37** (Componentes libres, entrega 1). Abre
[tasks.md](documentacion/specs/componentes-y-modulos-libres/tasks.md): sigue CLI-18, el recorrido en Pruebas.
La parte de Documentos por componente la hace José en la rama `feature/doc37-documentos`
([tasks-documentos.md](documentacion/specs/componentes-y-modulos-libres/tasks-documentos.md)).
Después viene DOC-38.

## Historias

| Historia | Qué hace | Spec | Estado | Falta |
|---|---|---|---|---|
| DOC-37 · entrega 1 | Componentes libres: crear, activar y desactivar componentes, con nodos opcionales (eliminar, en la siguiente versión) | [spec](documentacion/specs/componentes-y-modulos-libres/spec.md) · [tareas](documentacion/specs/componentes-y-modulos-libres/tasks.md) | En curso (12 de 17 tareas hechas: CLI-02 a CLI-07, CLI-11 a CLI-14, CLI-16 y CLI-17; CLI-01 era un requisito previo) | Para publicar: CLI-18 (el recorrido en Pruebas). En la siguiente versión (recorte de Edwar, 2026-12-28): CLI-08 a CLI-10 («Vacío», eliminar, confirmaciones) y CLI-15 (Sin nodo) |
| DOC-37 · entrega 3+4 | Documentos propios por cada componente | [plan](documentacion/specs/componentes-y-modulos-libres/plan-documentos.md) · [tareas](documentacion/specs/componentes-y-modulos-libres/tasks-documentos.md) | Lista (aprobada por Edwar el 2026-12-17); la hace José | CLI-19 a CLI-35, las 17 pendientes, en la rama `feature/doc37-documentos` |
| DOC-37 · entrega 2 | Módulos de componente en una tabla | spec de DOC-37 | Aplazada (D-13) | Nada por ahora |
| DOC-38 | Número de versión y texto del aviso de versión | [spec](documentacion/specs/version-y-aviso-de-version/spec.md) · [tareas](documentacion/specs/version-y-aviso-de-version/tasks.md) | Lista (plan aprobado el 2026-12-17) | VER-01 a VER-05, las 5 pendientes. VER-01 a VER-04 antes del PR a `develop` del 2026-12-19 |
| DOC-35 (PWD) | Contraseña personalizada: cambio desde Documenta, cambio obligatorio al primer ingreso y restablecimiento | [spec](documentacion/specs/contrasena-personalizada/spec.md) · [tareas](documentacion/specs/contrasena-personalizada/tasks.md) | En validación (PWD-02 a PWD-09 y PWD-11 hechas) | PWD-10: verificar en Pruebas (en curso). PWD-12: condición de Producción antes de fusionar a `main`. PWD-01 está en la lista como «Pendiente» |
| DOC-33 (CCTV) | Seguridad CCTV (Calle): casos, enlace de atención, cierre por responsable y reporte | [spec](documentacion/specs/seguridad-cctv/spec.md) · [tareas](documentacion/specs/seguridad-cctv/tasks.md) | En validación (23 de 24 tareas hechas) | CCTV-10: cierre de la tanda 1 con qa. Del reporte (CCTV-17), falta la verificación en MySQL y en Pruebas |
| DOC-34 (EVF) | Cargar evidencias desde la ficha (Derivaciones y Seguridad CCTV) | [spec](documentacion/specs/evidencias-desde-la-ficha/spec.md) · [tareas](documentacion/specs/evidencias-desde-la-ficha/tasks.md) | En validación (EVF-01 a EVF-04 hechas) | La spec la marca «En construcción»; falta confirmar el cierre |
| DOC-26 (UHC) | Usuarios HC: ficha, caracterización, búsqueda y edición con historial | [spec](documentacion/specs/usuarios-hc/spec.md) · [tareas](documentacion/specs/usuarios-hc/tasks.md) | En validación | Verificación en MySQL y en navegador (UHC-17); manual; catálogos y datos de demostración. A Producción junto con DOC-27 |
| DOC-27 (IYE) | Ingresos y egresos de Usuarios HC, sedes y capacidad | [spec](documentacion/specs/ingresos-y-egresos-hc/spec.md) · [tareas](documentacion/specs/ingresos-y-egresos-hc/tasks.md) | En curso: 1.0 y 1.1 construidas; la 1.2 la construye José | IYE-11 (verificación en MySQL), IYE-13 y IYE-14 (recortadas), IYE-15 (manual) e IYE-16 a IYE-23 (v1.2). A Producción tras PA-01, PA-09 y la Ley 1581 (PA-17) |
| DOC-30 | Cierres de periodo de Habitante de Calle | [spec](documentacion/specs/cierres-hc/spec.md) · [tareas](documentacion/specs/cierres-hc/tasks.md) | Lista (aprobada por Edwar el 2026-12-02) | Se construye después de DOC-29 |
| DOC-28 | Dashboard de Habitante de Calle: cupos por día y ocupación | [spec](documentacion/specs/dashboard-hc/spec.md) | Por aprobar | Aprobación de Edwar |
| DOC-29 | Reportes de Habitante de Calle: reporte de cupos | [spec](documentacion/specs/reportes-hc/spec.md) | Por aprobar | Aprobación de Edwar |
| DOC-31 | Unificar fichas duplicadas de Usuarios HC | [spec](documentacion/specs/unificacion-usuarios-hc/spec.md) | Por aprobar | Aprobación de Edwar |
| DOC-32 | Infraestructura: Docker y monitoreo en pruebas, migración a AWS en enero de 2027 | [spec](documentacion/specs/infraestructura/spec.md) | Por aprobar | Aprobación de Edwar |
| DOC-36 | Cargo del usuario elegido de una lista del componente | [spec](documentacion/specs/cargo-del-usuario/spec.md) | Por aprobar | Aprobación de Edwar |
| DOC-39 | Migración a PostgreSQL | [piloto local](documentacion/specs/migracion-postgresql/piloto-local.md) | Por especificar: solo hay un piloto local de Brandon, sin aprobar la migración ni su fecha | La spec está en la rama `brandondev`; el piloto se revisa la semana del 21 de diciembre |
| DOC-9 | Planilla mensual con códigos para Nómina | Aún no hay spec | Por especificar | Escribir la spec |
| DOC-10 | Recargos nocturno, dominical y festivo | Aún no hay spec | Por especificar | Escribir la spec |

Estados: `Por especificar` · `Por aprobar` · `Lista` · `En curso` · `En validación` · `Terminada`.

Las historias DOC-1 a DOC-8, DOC-11 a DOC-25 están `Terminadas`; su lista está en
[documentacion/README.md](documentacion/README.md). Los estados de esta tabla salen de las
tareas «Hecha» y «Pendiente» de cada `tasks.md`.

## Construido antes de las specs

| Área | Dónde vive | Deuda conocida |
|---|---|---|
| Repositorio documental: carpetas, versiones, custodia, lotes (DOC-1) | [documentacion/README.md](documentacion/README.md), [docs/INICIO.md](docs/INICIO.md) | Ninguna anotada |
| Enlaces de carga y recepción externa (DOC-2) | [documentacion/README.md](documentacion/README.md) | Ninguna anotada |
| Usuarios, roles y auditoría (DOC-3) | [documentacion/README.md](documentacion/README.md), [docs/AUTHENTIK.md](docs/AUTHENTIK.md) | Ninguna anotada |
| Turnos de personas de campo, turnos automáticos y ausencias (DOC-4, DOC-5) | [docs/turnos/README.md](docs/turnos/README.md) | Faltan la planilla para Nómina (DOC-9) y los recargos (DOC-10) |
| Derivaciones, respuesta territorial y casos (DOC-6, DOC-20, DOC-23, DOC-24) | [documentacion/specs/casos-de-derivacion/](documentacion/specs/casos-de-derivacion/spec.md) | La carga de casos ya atendidos falta probarla con un Excel real (PA-03) |
| Notificaciones, avisos y manual (DOC-7) | [docs/MANUAL-USUARIO.md](docs/MANUAL-USUARIO.md), `resources/views/manual/` | Ninguna anotada |
| Supervisión territorial, EPP y cámara, analítica, anular marcas (DOC-11 a DOC-19, DOC-21) | [documentacion/specs/](documentacion/specs/) | Ninguna anotada |
| Cuentas de Authentik compartidas (DOC-22) | [documentacion/specs/authentik-cuentas-compartidas/](documentacion/specs/authentik-cuentas-compartidas/spec.md) | Lo de la v1.5 se construye con DOC-35 |
| Acceso por componente (DOC-25) | [documentacion/specs/acceso-por-componente/](documentacion/specs/acceso-por-componente/spec.md) | Ninguna anotada |
| Fotos con sello y ubicación | [docs/GEOLOCALIZACION.md](docs/GEOLOCALIZACION.md), [docs/RESOLUCION-FOTOS.md](docs/RESOLUCION-FOTOS.md) | Ninguna anotada |
| Filament dentro de Documenta e interfaz | [docs/FILAMENT.md](docs/FILAMENT.md), [docs/INTERFAZ.md](docs/INTERFAZ.md) | Ninguna anotada |
| Reglas del negocio y glosario | [documentacion/docs/context/](documentacion/docs/context/domain.md) | Constitución y contexto siguen «por aprobar»; la arquitectura (fase 2) y las specs de lo construido (fase 3) están pendientes |
| Cambios publicados | [CHANGELOG.md](CHANGELOG.md) | La sección «Sin publicar» se cierra al fusionar a `main` |

## Bloqueos externos

| Qué | A quién espera | Qué detiene |
|---|---|---|
| Probar en Pruebas con una cuenta de prueba de Authentik y la llave de cambio de Pruebas | Edwar (configuración de Authentik) | PWD-10 |
| Quitar el permiso de contraseñas a la llave de Producción y poner la llave de cambio propia (PA-09) | Edwar (configuración de Authentik) | PWD-12: no se fusiona DOC-35 a `main` sin esto |
| Copia de Producción para el ensayo de DOC-37, en el equipo de Edwar; se borra al terminar | Edwar, sábado 19 | El PR de DOC-37 Documentos a `develop` |
| Revisión del resultado del piloto de PostgreSQL | Brandon entrega; Edwar decide el orden de la mudanza, semana del 21 de diciembre | Cualquier decisión sobre la migración (DOC-39) |
| Confirmación escrita de la coordinación sobre el límite de un mes y «la capacidad avisa, no bloquea» (PA-09 de DOC-27) | Coordinación; mientras tanto decide Edwar | Producción de DOC-27 |
| Cómo se trata a quien no autoriza la foto (Ley 1581, PA-17) | Edwar | Producción de DOC-27 |
| Verificación de lo de Usuarios HC y Ingresos y egresos en MySQL y en el servidor de pruebas | Edwar | Producción de DOC-26 y DOC-27 |
