# DOC-39, PA-36 «Dependencias por seguridad»: plan

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.21, PA-36 (ampliada; José, 2026-12-26) |
| Tareas | [tasks-pa36.md](tasks-pa36.md) (prefijo `DEP-`) |
| Meta | `composer audit` sin avisos altos ni críticos; lo que quede, en una lista con su razón |
| Límites | Ningún paquete cambia de versión mayor. Sin cambios de código de la aplicación. Commit local, sin push |
| Fecha | 2026-12-26; decisión de José del 2026-12-27 (abajo) |

## Decisión de José (2026-12-27)

Con el primer commit (`f237551`) Filament quedó en 5.10.3 y la meta sin cumplir: 5 avisos altos.
José decidió:

> PA-36: opción 1. Ajusta solo esa prueba de DOC-26 para que espere el error en data.motivo y sube
> Filament a 5.12.7. Sigue sin error del servidor, que es lo que pide CA-14. El aviso alto que se
> cierra (GHSA-qvqf-qc49-v7f8, «Mounted action authorization can be bypassed», 7,1) afecta de 5.0.0
> a 5.12.0: está hoy en producción.

Donde choque con las secciones de abajo, manda esto. Se construye en DEP-07 a DEP-10.

- **Qué cambia:** los ocho paquetes de Filament suben de 5.10.3 a 5.12.7 (la versión exacta) y se
  ajusta **solo** la prueba `test_doc26_ca14_motivo_que_llega_como_arreglo_no_da_error_del_servidor`
  (`tests/Feature/UsuariosHc/UsuariosHcCaracterizacionCasosTest.php`) para que espere el error en
  `data.motivo`. Es la única excepción a «no se tocan las pruebas» (§2).
- **Ningún otro código de la aplicación cambia**, ni `composer.json`.
- **Ningún paquete cambia de versión mayor.**
- **`backend` se detiene y lo escribe** en `tasks-pa36.md` si, para llegar a 5.12.7, Composer quisiera
  cambiar algo que no sea Filament y sus dependencias, o si fallara otra prueba.
- **`git status` esperado** (amplía §3): `composer.lock`, esa prueba y los documentos de PA-36.
- **`qa`** (amplía §5) comprueba además que la prueba es el único cambio fuera del lock y los
  documentos.

Sin migraciones, permisos, auditoría, `config/repositorio.php` ni `Componente::REGLAS`. PA-36 no
tiene CA propios: se acepta con `composer audit`, las tres suites y `qa`.

## 1. Carpeta y rama (sesión principal)

Antes: este plan y sus tareas deben estar en un commit de `feature/doc39-mudanza-aws` (con permiso de
José), para que la rama salga con ellos.

```bash
git -C C:/laragon/www/Repository_Medellin_mudanza worktree add \
  C:/laragon/www/Repository_Medellin_pa36 -b feature/doc39-pa36-dependencias feature/doc39-mudanza-aws
cd C:/laragon/www/Repository_Medellin_pa36 && composer install
cp -r C:/laragon/www/Repository_Medellin_mudanza/public/build public/
```

No hay `.env` y no se copia: las pruebas van con variables de entorno
(`docs/COMPATIBILIDAD-MOTORES.md`, «Las pruebas»).

## 2. Cómo se actualiza

- **Qué se actualiza:** los paquetes con aviso (directos, indirectos y de desarrollo) y
  `laravel/framework` a la última 12.x. Lo demás solo si uno de esos lo arrastra: es una
  actualización por seguridad, no una puesta al día. La última 12.x cumple además el mínimo que pedía
  la 0.17 (12.77.0); DEP-01 lo confirma.
- **Avisos sin severidad y paquetes abandonados:** van a «Avisos que quedan» como dato, con su razón.
  No cuentan para la meta de altos y críticos, y un abandonado no se reemplaza aquí.
- **Nombrando los paquetes**, primero en seco:
  `composer update <paquetes> --minimal-changes --dry-run`. Si no resuelve, se suma `-w` solo para el
  paquete que lo pida, mirando qué arrastra. **Nunca `composer update` sin nombres ni `-W` a ciegas.**
- `composer.json` no cambia: `^12.0` y `^5.10` ya admiten las versiones nuevas. Si un arreglo solo
  existe en otra versión mayor, el aviso va a la lista.
- En los paquetes `0.x`, pasar de `0.3` a `0.4` cuenta como cambio de versión mayor.
- **Si un paquete exige cambiar código de la aplicación** (una prueba falla o sus notas anuncian un
  cambio que nos toca): se devuelve ese paquete a su versión, se sigue con los demás y queda escrito
  en `tasks-pa36.md` (paquete, versión, aviso, severidad, qué pediría cambiar). No se toca `app/`,
  `config/`, `resources/` ni las pruebas. Decide José. Si el aviso es alto o crítico, la meta queda
  sin cumplir y se dice así.

## 3. Guiones de Composer y `git status`

`post-autoload-dump` corre `package:discover` y `filament:upgrade`; `post-update-cmd`,
`vendor:publish --tag=laravel-assets --force`. `public/js/filament`, `public/css/filament`,
`public/fonts/filament`, `public/build` y `vendor/` están en `.gitignore`.

**Se espera en `git status`:** `composer.lock` y los documentos de PA-36. Nada más. Si aparece otro
archivo (por ejemplo, `public/vendor/`), no se agrega al commit: se anota y se mira de dónde salió.

El CSS de Filament se importa de `vendor/`: después de actualizar se corre `npm ci && npm run build`,
para saber que compila y que las pruebas usan el `public/build` de estas versiones.

## 4. `npm`

La spec no lo pide. `npm audit` se corre y se anota como **dato y candidato**, no como meta. No se
actualiza ningún paquete de `npm` ni cambia `package-lock.json`.

## 5. Cómo se verifica

1. **Sesión principal:** las tres suites completas, una tras otra (SQLite, MariaDB 10.11 y
   PostgreSQL 18, con `APP_LOCALE=es`, en `doc39-mariadb` y `doc39-pg`, nada en paralelo). Se usa una
   base de pruebas, que se borra al correrlas.
2. **Pint** (puede haber subido de versión: si pide cambiar código, se anota y no se aplica).
3. **`qa`**, con la spec y la lista de archivos, sin el informe de `backend`. Mira:
   - que ningún paquete cambió de versión mayor, comparando los dos `composer.lock`;
   - que `composer.json` y el código de la aplicación no cambiaron;
   - `composer audit` contra la lista de `tasks-pa36.md`, y que cada razón se sostenga;
   - los cambios de comportamiento anunciados en las notas de versión de Laravel y Filament (y
     Livewire, si sube) entre la versión anterior y la nueva: sobre todo lo que las pruebas no ven
     (cargas de archivos, validación, sesiones, descargas, tablas y acciones de Filament);
   - `git status` según §3.
4. Commit local. **Sin push.** El PR va después del de la entrega 1.

## 6. Riesgos

| Riesgo | Qué se hace |
|---|---|
| Laravel o Filament cambian un comportamiento sin romper pruebas | Notas de versión (§5) y, tras desplegar en pruebas, ver el sitio funcionando |
| Un paquete nuevo pide más PHP o una extensión que el servidor no tiene (`bin/deploy.sh` corre `composer install`) | Revisar los requisitos que cambien; confirmar la versión de PHP de los servidores antes del PR |
| Salen avisos nuevos entre la actualización y el PR | Repetir `composer audit` justo antes del PR |

## 7. Relación con la entrega 3

Va primero PA-36. ARC-01 hace `composer require league/flysystem-aws-s3-v3:"^3.25.1"` sin `-W`
sobre lo ya actualizado (`plan-entrega-3.md` §3, todavía sin versionar). Si la entrega 3 se construyera
antes, quien se fusione segundo toma el `composer.lock` de `develop` y repite su cambio.

Los 24 hallazgos altos de Inspector son de la imagen y **no** entran aquí.

## Pregunta de José: ¿PA-36 como arreglo urgente desde main? (análisis, 2026-12-27)

**Respuesta corta: sí, con condiciones.** No son «solo `composer.lock`»: son **dos archivos**, el lock
y la prueba de DOC-26 CA-14. No depende de nada de lo que hoy detiene a `develop`.

Analizado sobre `origin/main` (`a0206ef`), `origin/develop` (`fa1debe`), `425a86c`, `f237551` y el
árbol de trabajo con DEP-07 a medio cerrar. No se corrió ninguna prueba.

### 1. `composer.json` y `composer.lock`

- Son **el mismo archivo** en `origin/main`, `origin/develop` y `425a86c` (lock `534aff5`, json
  `3d0f291`). No hay que rehacer el `composer update`: el lock final de PA-36 (DEP-07 en adelante,
  no el de `f237551`) se copia a `main` **tal cual**, byte por byte.
- Por eso el inventario de DEP-01 es el de producción: 139 avisos, 30 altos.
- `composer audit --locked` sobre el lock del árbol de trabajo (2026-12-27): sin avisos.
- Solo se rehace si antes del PR sale un aviso nuevo, y entonces se cambia en las dos ramas a la vez.

### 2. El código de `main`

- **La prueba de DOC-26 existe en `main`** (`UsuariosHcCaracterizacionCasosTest`, línea 98) y el
  archivo es idéntico en `main`, `develop` y `425a86c`. Con Filament 5.12.7 y sin el ajuste, falla:
  la constitución (VII) no deja fusionar así.
- `main` no tiene pantallas con Filament que `develop` no tenga. `develop` suma
  `IngresosEgresos/Cierres`, y sus `Usuarios`, `Turnos/Componentes`, `Turnos/EnTurno`,
  `PuntosCriticos`, `TiposTurno`, `UsuariosHc/Listado` y `SeguridadCctv/Casos` son distintas. **Las
  tres suites de PA-36 corrieron sobre el código de `develop`: no valen como prueba de `main`.**
- Lo que en `main` toca lo que cambia: diez componentes de `app/Livewire` con Filament (con
  `Repeater` en `Turnos/Componentes`), OpenSpout en las dos cargas masivas, `Http` hacia Authentik
  (`AuthentikProvisioner`) y Socialite, «recordarme» (`SesionController`) y enlaces firmados
  (`derivaciones.archivo`, `derivacion.soporte`, `cctv.soporte`). No se vio nada que pida cambiar
  código; lo confirma la suite.
- No hay migraciones, ni cambios de configuración, ni de `npm`.

### 3. Qué habría que probar

**`main` no corre pruebas en GitHub:** `deploy.yml` solo instala, compila, despliega y mira que el
sitio responda. El CI está en `chore/ci-runner-propio` (contra MySQL 8.4), sin fusionar. Todo se
corre a mano, en una carpeta nueva desde `origin/main`:

1. Suite en **SQLite** y en **MariaDB 10.11**. PostgreSQL no aplica: `main` no lo usa.
2. **Primero la línea de base** (lock viejo) y después el lock nuevo. `main` no tiene los arreglos de
   la entrega 1, así que en MariaDB puede haber fallas que ya estaban; solo cuentan las nuevas.
3. **En un contenedor Linux, no en Windows:** el `TestCase` de `main` no tiene el `set_time_limit(0)`
   que se añadió en `develop`, y en Windows la suite muere a los 300 s de la primera descarga de Excel.
4. `composer audit`, `npm ci && npm run build` y `qa` sobre los dos archivos.

**En el servidor de pruebas** (constitución VIII: nada a `main` sin haberlo visto en pruebas):
ingreso por Authentik y crear una cuenta, «recordarme», una carga masiva por Excel y un reporte en
Excel, subir archivos y fotos, las acciones de las tablas con Lectura, Edición, Coordinación y
Administración, y un enlace firmado emitido antes de actualizar.

**En producción, antes:** versión de PHP **8.3** (`league/csv` ya la pide) tanto en consola como en
el `mod_php` de Apache. `composer check-platform-reqs --no-dev` a secas **no sirve**: en el servidor
revisa lo que hay en `vendor/` (el lock viejo). Si se quiere revisar los requisitos nuevos, es con
`composer check-platform-reqs --lock --no-dev` sobre el lock nuevo (con su `composer.json`, en una
carpeta aparte).

**Si `composer install` falla en el despliegue:** el código ya es el nuevo y `deploy.sh` (`set -e`)
se corta ahí. El `trap` solo **intenta** levantar el sitio (`php artisan up >/dev/null 2>&1 || true`):

- Si `vendor/` quedó roto, artisan no arranca y el sitio **se queda en mantenimiento**; el registro
  del despliegue no dice que ese `up` falló.
- Si Composer falló antes de tocar `vendor/` (por ejemplo, por la versión de PHP), el sitio sube con
  el código nuevo y el `vendor/` viejo.

En los dos casos no se llega al `chown` (ni a regenerar las cachés ni a recargar Apache).

**En producción, después:** la misma lista corta (sin crear datos de prueba que no se puedan
inactivar), revisar el registro de errores y avisar que **recarguen las páginas abiertas**.

### 4. Cómo cambia el flujo de ramas

Recomendado, sin tocar `develop` más de lo que ya se iba a tocar:

1. Rama `hotfix/pa36-dependencias` **desde `origin/main`**, un solo commit, trayendo los dos archivos:
   `git checkout feature/doc39-pa36-dependencias -- composer.lock tests/Feature/UsuariosHc/UsuariosHcCaracterizacionCasosTest.php`.
   **No usar `cherry-pick`:** los commits de PA-36 traen documentos de `migracion-postgresql` que en
   `main` no existen y chocan.
2. PR de esa rama **primero a `develop`**. Entra limpio (los dos archivos son hoy iguales en ambas),
   despliega en pruebas y ahí se prueba. Lo detenido es `develop` → `main`, no lo que entra a
   `develop`.
3. PR **de la misma rama a `main`**. No hace falta traer `main` a `develop` después.

(Si se quisiera ver en pruebas el código exacto de `main`: lanzar `deploy.yml` a mano sobre la rama
`hotfix`; va al servidor de pruebas, con la base ya migrada de `develop`, y después hay que volver a
desplegar `develop`. No parece necesario.)

**Choques de `composer.lock`:**

| Rama | Qué pasa |
|---|---|
| `develop` | Nada, con el lock copiado tal cual |
| `feature/doc39-pa36-dependencias` | Nada en el lock ni en la prueba (contenido idéntico); sus documentos entran después |
| `feature/doc39-entrega3-s3` y `ensayo/aws` | Cambian el lock (Flysystem S3): chocan al juntar PA-36, **con o sin arreglo urgente**. Se toma el lock de PA-36 y se repite el `composer require` (§7) |
| `josedev`, `eduDev`, `brandondev`, `doc37`, `doc38`, `mudanza` | No tocan el lock. Solo `composer install` después de actualizar |

**Reglas del proyecto:**

- `CLAUDE.md` describe `eduDev`/`josedev` → `develop` → `main`; una rama desde `main` es una
  excepción, con precedente (`hotfix/evidencias-derivaciones`, PR 84;
  `hotfix/auditoria-datos-anidados`, PR 116). Commit, push y PR solo cuando Edwar lo pida.
- Este plan (§5) decía que el PR de PA-36 va después del de la entrega 1. Eso cambia.
- `CHANGELOG.md`: la checklist pide la sección de la versión. Sería **v2.7**, por ejemplo «Actualización
  de seguridad». Sin la sección se despliega igual y no se anuncia. Como `develop` escribió en el
  mismo sitio, al juntar puede haber un choque pequeño de texto (se conservan las dos partes). Si va,
  son tres archivos.
- Resto de la checklist: extensiones, cron y `php.ini` no cambian; no hay migraciones.

### 5. Riesgos y recomendación

| Riesgo | Qué se hace |
|---|---|
| Un comportamiento de Laravel o Filament que las pruebas no ven | Prueba a mano en el servidor de pruebas (§3) |
| PHP de producción distinto del esperado | Mirarlo antes del PR |
| Hay que devolverlo | `revert` de la fusión en `main` y se redespliega; no hay base de datos de por medio. Ojo al traer ese `revert` a `develop` |
| Esperar | Sigue en producción el salto de autorización en acciones de Filament (7,1), además de los altos de Laravel, Symfony y otros |

**Recomendación:** hacerlo como arreglo urgente, apenas cierren DEP-08 y DEP-09 (tres suites y `qa`),
más la suite de `main` en SQLite y MariaDB.

**Para decidir (José o Edwar):**

1. ¿Edwar autoriza la rama desde `main` y sus dos PR (`develop` y `main`)?
2. ¿Vale que sean dos archivos (tres con `CHANGELOG.md`) y no solo el lock? ¿Va la sección v2.7?
3. ¿Quién mira la versión de PHP en producción y a qué hora se despliega (hay un corte corto por
   mantenimiento; mejor fuera de los cambios de turno)?
