# Documentación de Documenta (SDD)

Documenta se documenta y se sigue construyendo con **Spec-Driven Development**: primero
se escribe qué debe hacer (spec), se aprueba, y después se construye. Como el sistema ya
existía cuando se adoptó el método (octubre de 2026), lo construido se documentó primero
«tal como está», y lo nuevo sigue el flujo completo.

## Orden de lectura

Cada capa es más específica que la anterior y nunca puede contradecirla.

| # | Capa | Archivo(s) | Pregunta que responde | Estado |
|---|---|---|---|---|
| 0 | Fuentes | [`fuentes/`](fuentes/README.md) | ¿Qué se pidió y qué se decidió? | Índice listo |
| 1 | Constitución | [`constitution.md`](constitution.md) | ¿Qué reglas aplican a todo? | Borrador para aprobar |
| 2 | Contexto | [`docs/context/`](docs/context/) | ¿Por qué existe, quién lo usa, qué reglas tiene el negocio? | Borrador para aprobar |
| 3 | Arquitectura | `docs/architecture/` | ¿Cómo está organizado técnicamente? | Fase 2 |
| 4 | Spec | `specs/<funcionalidad>/spec.md` | ¿Qué debe hacer esta funcionalidad? | Fase 3 (lo construido) y en adelante |
| 5 | Plan | `specs/<funcionalidad>/plan.md` | ¿Cómo la construimos? | Solo lo nuevo |
| 6 | Tareas | `specs/<funcionalidad>/tasks.md` | ¿Qué trabajo concreto hay? | Solo lo nuevo |

**Regla de oro:** si cambia una regla, se cambia primero la capa donde vive y después lo de
abajo. El código no es la fuente de verdad del comportamiento; la spec sí.

Las guías operativas que ya existían siguen en [`../docs/`](../docs/) (turnos, Filament,
geolocalización, interfaz, puesta en marcha) y se enlazan desde aquí; no se duplican.

## Códigos

| Código | Qué es | Dónde vive |
|---|---|---|
| `DOC-N` | Historia o mejora técnica | Cabecera de `spec.md` |
| `XXX-NN` | Tarea de una funcionalidad (prefijo de 3 o 4 letras por funcionalidad) | `tasks.md` |
| `F-NN` | Documento fuente | [`fuentes/README.md`](fuentes/README.md) |
| `D-NN` | Decisión de Edwar registrada en las fuentes | [`fuentes/decisiones-2026-10.md`](fuentes/decisiones-2026-10.md) |
| `RN-NN` | Regla de negocio | [`docs/context/domain.md`](docs/context/domain.md) |
| `CA-NN` | Criterio de aceptación | `spec.md` |
| `PA-NN` | Pregunta abierta: bloquea la construcción | `domain.md`, `spec.md` o `plan.md` |
| `C-NN` | Candidato para la siguiente versión: no bloquea | `spec.md`, `plan.md` |
| `ADR-NNNN` | Decisión de arquitectura | `docs/architecture/decisions/` |

## Plan de documentación

| Fase | Qué | Estado |
|---|---|---|
| 1 | `CLAUDE.md`, constitución, fuentes y contexto (proyecto, dominio, actores, glosario) | **Hecha, por aprobar** |
| 2 | Arquitectura tal como está: visión general, modelo de datos, seguridad y ADR de lo decidido | Pendiente |
| 3 | Una spec por módulo construido, con estado «Construida» y sus criterios ligados a las pruebas que ya existen | Pendiente |
| 4 | Lo pendiente como specs nuevas con el flujo completo (jornada por tipo de turno, planilla de nómina, recargos…) | Pendiente |

## Estado de las funcionalidades

| Funcionalidad | Historia | spec.md | Estado |
|---|---|---|---|
| Repositorio documental (carpetas, versiones, custodia, lotes) | DOC-1 | Fase 3 | Construida |
| Enlaces de carga y recepción externa | DOC-2 | Fase 3 | Construida |
| Usuarios, roles y auditoría | DOC-3 | Fase 3 | Construida |
| Turnos de personas de campo | DOC-4 | Fase 3 | Construida |
| Turnos automáticos y ausencias | DOC-5 | Fase 3 | Construida |
| Derivaciones y respuesta territorial | DOC-6 | Fase 3 | Construida |
| Notificaciones, avisos y manual | DOC-7 | Fase 3 | Construida |
| Jornada esperada por tipo de turno · tolerancia de horas extra | DOC-8 | [Aprobada](specs/jornada-por-tipo-de-turno/spec.md) | Construida |
| Planilla mensual con códigos para Nómina | DOC-9 | Por escribir | Por especificar |
| Recargos nocturno, dominical y festivo (RN, RFD, RFN) | DOC-10 | Por escribir | Por especificar |
| Registro de supervisión territorial | DOC-11 | [Aprobada](specs/supervision-territorial/spec.md) | Construida |
| EPP al marcar entrada y foto solo con la cámara | DOC-12 | [Aprobada](specs/turno-epp-y-camara/spec.md) | Construida |
| Ubicación imprecisa (iPhone) y nombres largos de archivo | DOC-15 | [Aprobada](specs/ubicacion-imprecisa/spec.md) | Construida |
| Analítica de supervisión y Excel con resumen | DOC-14 | [Aprobada](specs/analitica-supervision/spec.md) | Construida |
| Registrar solo en turno · avisos de supervisión | DOC-13 | [Aprobada](specs/registro-en-turno-y-avisos-supervision/spec.md) | Construida |
| Salida mínima: reintentos que no son salida | DOC-17 | [Aprobada](specs/salida-minima/spec.md) | Construida |
| Anular una marca o cambiarle el tipo | DOC-18 | [Aprobada](specs/anular-y-cambiar-tipo-de-marca/spec.md) | Construida |
| Reporte con el turno reconocido y sin ceros por nodo | DOC-19 | [Aprobada](specs/reporte-turno-reconocido-y-nodo/spec.md) | Construida |
| Casos de derivación creados por la oficina (DC-001) | DOC-20 | [Aprobada](specs/casos-de-derivacion/spec.md) | Construida |
| Turno por entrada y salida · cierre sin salida por cargo | DOC-21 | [Aprobada](specs/turno-por-entrada-y-salida/spec.md) | Construida |
| Cuentas de Authentik compartidas entre las apps | DOC-22 | [Aprobada](specs/authentik-cuentas-compartidas/spec.md); v1.5 ajustada por DOC-35 | Construida; lo de la v1.5 se construye con DOC-35 |
| Casos: comuna, gestión realizada, comentarios y paginación | DOC-23 | [Aprobada](specs/casos-comuna-gestion-y-comentarios/spec.md) | Construida |
| Casos: soporte opcional y carga única de casos ya atendidos | DOC-24 | [Aprobada](specs/casos-soporte-opcional-y-carga-masiva/spec.md) | Construida · falta probar con un Excel real (PA-03) |
| Acceso por componente · componentes Básica y Estabilización | DOC-25 | [Aprobada](specs/acceso-por-componente/spec.md); v1.5: Básica sin módulos (DOC-27 v1.2) | Construida (la v1.5 es un dato, sin código) |
| Usuarios HC: ficha, caracterización, búsqueda y edición con historial | DOC-26 | [Aprobada v1.1](specs/usuarios-hc/spec.md); v1.3 (causa de fallecimiento) construida, por ratificar por Edwar; v1.4 (Básica sin Usuarios HC) aprobada con DOC-27 v1.2 | Construida con DOC-26 sola, salvo la ficha y el historial (UHC-11) los catálogos CIE-10 y países (UHC-15) y los datos de demostración (UHC-16); lo de las estadías (UHC-19 a UHC-22) ya está, con DOC-27; verificación en MySQL y navegador (UHC-17) pendiente; manual después del 15/12. A producción junto con DOC-27 y tras PA-09 y PA-18 |
| Ingresos y egresos de Usuarios HC · sedes y capacidad | DOC-27 | [Aprobada v1.2](specs/ingresos-y-egresos-hc/spec.md) (Edwar, 2026-12-07: Básica como trazabilidad, foto al ingresar) | La 1.0 y la 1.1, construidas (IYE-01 a IYE-10 y UHC-19 a UHC-22), salvo la verificación en MySQL y el recorrido en pruebas (IYE-11), la foto de egreso y los diagnósticos de ingreso (IYE-13 e IYE-14, recortadas) y el manual (IYE-15). La 1.2 (IYE-16 a IYE-23) la construye José. A producción junto con DOC-26 y tras PA-01, PA-09 y la Ley 1581 (PA-17) |
| Dashboard de Habitante de Calle: cupos/día y ocupación | DOC-28 | [Borrador](specs/dashboard-hc/spec.md) | Por aprobar |
| Reportes de Habitante de Calle: reporte de cupos | DOC-29 | [Borrador](specs/reportes-hc/spec.md) | Por aprobar |
| Cierres de periodo de Habitante de Calle | DOC-30 | [Aprobada v0.3](specs/cierres-hc/spec.md) | Aprobada (Edwar, 2026-12-02); construir después de DOC-29 |
| Unificar fichas duplicadas de Usuarios HC | DOC-31 | [Borrador resumido](specs/unificacion-usuarios-hc/spec.md) | Por aprobar |
| Infraestructura: Docker y monitoreo en pruebas, migración a AWS (Ohio) en enero de 2027 | DOC-32 | [Borrador](specs/infraestructura/spec.md) | Por aprobar |
| Seguridad CCTV (Calle): casos, enlace de atención, cierre por responsable y reporte | DOC-33 | [Aprobada v1.0](specs/seguridad-cctv/spec.md) | En construcción |
| Cargar evidencias desde la ficha (Derivaciones y Seguridad CCTV) | DOC-34 | [Aprobada v1.0](specs/evidencias-desde-la-ficha/spec.md) | En construcción |
| Contraseña personalizada: cambio desde Documenta, cambio obligatorio al primer ingreso y restablecimiento | DOC-35 | [Aprobada v1.2](specs/contrasena-personalizada/spec.md) (Edwar, 2026-12-07; v1.2, 2026-12-28) | Construida (PWD-02 a PWD-09) y documentada (PWD-11). Falta terminar la verificación en Pruebas (PWD-10, en curso) y, antes de Producción, PWD-12 / PA-09 (llave de aprovisionamiento sin permiso de contraseñas) |
| Cargo del usuario elegido de una lista del componente | DOC-36 | [Borrador](specs/cargo-del-usuario/spec.md) | Por aprobar |
| Componentes libres: módulos asignables, documentos propios por componente y nodos opcionales | DOC-37 | [Aprobada v0.8](specs/componentes-y-modulos-libres/spec.md) (Edwar, 2026-12-16) | Entrega 1: CLI-02 a CLI-07, CLI-11 a CLI-14 y CLI-16 a CLI-18 hechas, con el recorrido en Pruebas (2026-12-30); lista para publicar. CLI-08 a CLI-10 y CLI-15 van en la siguiente versión (recorte de Edwar, 2026-12-28); entrega 3+4 (Documentos por componente) con el plan aprobado (2026-12-17), por construir; entrega 2 (módulos en tabla) aplazada (D-13) |
| Número de versión y texto del aviso de versión | DOC-38 | [Aprobada v1.0](specs/version-y-aviso-de-version/spec.md) (Edwar, 2026-12-16) | Plan aprobado (2026-12-17); por construir |
| Mudanza a AWS: PostgreSQL y archivos en S3, por entregas (antes «Migración de MySQL a PostgreSQL») | DOC-39 | [Las cinco entregas aprobadas, v0.31](specs/migracion-postgresql/spec.md) (aprobadas en la v0.24; lo comunica José, 2026-12-28). **Corte: noche del jueves 31 de diciembre de 2026**, o la del viernes 1 si el ensayo de ese día no sale limpio (decisión de José, 2026-12-30), con reglas incumplidas o apretadas y sin resolver | Entrega 1 (compatibilidad con los dos motores), PA-36 (dependencias, Filament 5.12.7) y entrega 3 (archivos en S3, PR #122) en `develop` y en el servidor de pruebas; falta lo de AWS y el VPS de la entrega 3 (J-1 a J-3). Entregas 4, 2 y 5 en `develop` (PR 126), las 2 y 5 construidas en parte (planes `plan-entrega-4.md` y `plan-entregas-2-y-5.md`); quedan COR-04 (espera a Edwar), COR-08 (en su rama; después del corte y antes del primer cambio publicado, no antes del 4 de enero), los ensayos y lo de AWS y el VPS. `main` bloqueado: DOC-35 (PWD-01, 10 y 12) y DOC-37 (F-16) |
| Habitante de Calle: plan de trabajo (calendario y alcance de DOC-25 a DOC-31) | — | [Plan de trabajo](specs/habitante-de-calle/plan-de-trabajo.md) | Borrador |
Seguimiento: en el repositorio (`tasks.md`). Notion queda para cuando se conecte.
