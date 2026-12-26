# DOC-39, PA-36 «Dependencias por seguridad»: plan

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.21, PA-36 (ampliada; José, 2026-12-26) |
| Tareas | [tasks-pa36.md](tasks-pa36.md) (prefijo `DEP-`) |
| Meta | `composer audit` sin avisos altos ni críticos; lo que quede, en una lista con su razón |
| Límites | Ningún paquete cambia de versión mayor. Sin cambios de código de la aplicación. Commit local, sin push |
| Fecha | 2026-12-26 |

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
