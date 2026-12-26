# DOC-39, PA-36 «Dependencias por seguridad»: tareas

Plan: [plan-pa36.md](plan-pa36.md). Spec: [spec.md](spec.md) v0.21, PA-36. Prefijo `DEP`. Se trabaja
**solo** en `C:\laragon\www\Repository_Medellin_pa36` (rama `feature/doc39-pa36-dependencias`), que
crea la sesión principal (plan §1). Ningún agente hace commit ni push. No hay tareas de frontend.

| Tarea | Qué | CA | Quién | Depende de | Estado |
|---|---|---|---|---|---|
| DEP-01 | **Inventario, solo lectura:** `composer audit` (paquete, versión, aviso, severidad, versión que lo arregla), `composer outdated --minor-only` y `composer outdated --major-only` (dato), `composer why` de los indirectos con aviso. Guarda una copia del `composer.lock` de partida fuera del repositorio. `npm audit` como dato. Llena «Inventario» | PA-36 | backend | Carpeta creada | Pendiente |
| DEP-02 | **Actualizar** (plan §2): los paquetes con aviso y Laravel 12.x, en seco primero; `composer.json` sin cambios; ninguna versión mayor. Leer las notas de versión de lo que suba. Si un paquete pide cambiar código, detenerse en ese paquete | PA-36 | backend | DEP-01 | Pendiente |
| DEP-03 | **Comprobar y anotar:** tabla de versiones antes y después, `composer audit`, «Avisos que quedan» con su razón, `npm ci && npm run build`, `git status` (plan §3) y suite SQLite. Llena lo de abajo | PA-36 | backend | DEP-02 | Pendiente |
| DEP-04 | **Las tres suites completas**, una tras otra, y Pint (plan §5) | PA-36 | sesión principal | DEP-03 | Pendiente |
| DEP-05 | **Revisión** (plan §5, punto 3) | PA-36 | qa | DEP-04 | Pendiente |
| DEP-06 | **Commit local**, sin push; `composer audit` se repite antes del PR | PA-36 | sesión principal | DEP-05 | Pendiente |

**Si MariaDB o PostgreSQL fallan en DEP-04** (o SQLite, o Pint por la actualización), vuelve a
`backend`, que devuelve o ajusta ese paquete y lo anota abajo; después se repiten las tres suites.
La sesión principal no lo corrige.

## Inventario (DEP-01)

Pendiente.

## Versiones antes y después (DEP-03)

Pendiente.

## Avisos que quedan

| Paquete | Aviso | Severidad | Por qué queda |
|---|---|---|---|
| Pendiente | | | |

## Paquetes detenidos por pedir cambios de código

Ninguno todavía.
