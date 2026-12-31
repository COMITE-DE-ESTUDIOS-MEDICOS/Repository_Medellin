# Plan: Número de versión y texto del aviso de versión (DOC-38)

| | |
|---|---|
| Estado | **Aprobado (Edwar, 2026-12-17)** |
| Spec | [spec.md](spec.md) v1.0, aprobada por Edwar el 2026-12-16 (opción B: el número sale del `CHANGELOG.md`) |
| Tareas | [tasks.md](tasks.md), prefijo `VER` |
| Plazo | Construido antes del PR de `eduDev` a `develop` (sábado 2026-12-19). `eduDev` llega a `main` el lunes 21 |
| Redactó | Claude (arquitecto), 2026-12-16 |

## Resumen

Una función lee el número del `CHANGELOG.md`. `bin/deploy.sh` la usa en los dos servidores y escribe el
archivo `VERSION`, como hoy. El menú, el manual y el aviso ya leen ese archivo: **sus vistas no se tocan**.
Si algo falla, el script lo anota, termina todo su trabajo y solo al final sale en rojo.

**Sin migraciones, sin permisos nuevos, sin clases nuevas y sin cambios en `config/repositorio.php` ni en
`Componente::REGLAS`.** La auditoría tampoco cambia: el registro de cada versión anunciada es su fila en
`avisos`, como hoy.

## Lo que ya existe y se reutiliza

| Pieza | Uso |
|---|---|
| `VERSION` → `config('app.version')` | Único lugar de donde sale el número en el menú (`sidebar.blade.php`), el manual (`manual/index`, `manual/pdf`) y el aviso (`avisos:version`). Ya cumple CA-05; falta su prueba |
| `VERSION` está en `.gitignore` | `git reset --hard` no lo toca: «conservar el número que tenía» es no reescribirlo |
| `Avisos::seccionDe()` | Lee una sección. Solo la usa el aviso de versión: limpiar ahí no afecta los avisos de Administración |
| `avisos.version`, columna única | La última anunciada y «una sola vez» |

## Archivos que se tocan

| Archivo | Cambio |
|---|---|
| `app/Services/Avisos.php` | Leer el número, calcular la beta, contar lo pendiente, limpiar el texto y enviar todo o nada (D1, D4, D5) |
| `routes/console.php` | Comando nuevo `version:calcular`; `avisos:version` dice qué pasó y devuelve error si no salió (D1, D4) |
| `config/app.php` | Solo el comentario de `version`, que hoy habla de contar fusiones |
| `bin/deploy.sh` | El bloque «Versión», el bloque «Aviso de versión» y el final (D2, D3) |
| `.github/workflows/deploy.yml` | Una línea: «Verificar que el sitio responde» corre también si el despliegue salió en rojo (D3) |
| `tests/Feature/AvisosTest.php`, `VersionTest.php` (nuevo), `DespliegueTest.php` (nuevo) | Pruebas |
| `documentacion/docs/context/domain.md`, `CHANGELOG.md`, `docs/turnos/README.md`, `documentacion/README.md`, `spec.md` (columna «Prueba») | Documentación (D7) |

## Decisiones

### D1. El número: una función en `Avisos`, un comando para el despliegue

En `Avisos`, que ya es quien lee el `CHANGELOG.md`:

| Método | Qué devuelve |
|---|---|
| `versionDe(string $changelog): ?string` | El número de la primera línea que empieza por `## vN.N`, o `null`. «Sin publicar» no tiene número y se salta sola |
| `versionDePruebas(string $changelog, string $deProduccion, int $k): ?string` | Usa `versionDe` con los dos archivos: si la propia es mayor, esa; si no, la siguiente a la de producción. Suma `-beta.K`. `null` si producción no se pudo leer |
| `ultimaAnunciada(): ?string` | La mayor de `avisos.version`; `null` si no hay ninguna, y entonces no se compara nada |
| `sinPublicar(string $changelog): int` | Cuántas líneas de «Sin publicar» empiezan por viñeta. Los subtítulos («Usuarios HC (se publica…)») no cuentan: hoy `main` da 7 |

- Se compara con `version_compare`, que ya entiende v2.10 > v2.9 (comprobado en PHP 8.3). La última
  anunciada se elige en PHP, no con `MAX()` ni `ORDER BY`, que comparan como texto. Así no hay diferencia
  entre SQLite y MySQL.
- `version:calcular {--produccion=} {--k=0} {--changelog=}` imprime **solo** el número y termina en 0. Si no
  puede, imprime la causa y termina en 1:
  - sin `--produccion`, es producción: además revisa que no sea menor que la última anunciada;
  - con `--produccion=<archivo>`, es pruebas: ese archivo es el `CHANGELOG.md` de `main`.
- `--changelog` (por defecto, el del proyecto) existe en los dos comandos para probarlos con un archivo
  propio.

### D2. Cómo lo usa `deploy.sh`

```bash
ERROR=""
OPCIONES=()
if [ "$(git branch --show-current)" != "main" ]; then
  MAIN=storage/app/changelog-main.md   # ignorado por git; se reescribe en cada despliegue
  git show origin/main:CHANGELOG.md > "$MAIN" || true
  OPCIONES=(--produccion="$MAIN" --k="$(git rev-list --count --first-parent origin/main..HEAD || echo 0)")
fi
if NUEVA=$(php artisan version:calcular "${OPCIONES[@]}"); then
  echo "$NUEVA" > VERSION
else
  ERROR="${NUEVA:-No se pudo calcular la versión.} Se conserva $(cat VERSION 2>/dev/null || echo 'la anterior') y no se anunció nada."
fi
```

- **Producción** lee su propio `CHANGELOG.md`.
- **Pruebas** conoce la versión de producción por el `CHANGELOG.md` de `origin/main`. Ese dato está fresco:
  el paso anterior del despliegue hace `git fetch --all`.
- **Si no se puede leer el de producción,** pasa lo mismo que en producción sin número: se conserva el
  anterior y termina en rojo con la causa. La spec no lo dice para pruebas; inventar un número sería fallar
  en silencio.
- **K** son los pasos directos de `develop` que no están en `main` (`--first-parent`): un PR es un paso,
  traiga lo que traiga adentro. No lleva `--merges`, para que un «Squash» también cuente. Comprobado hoy:
  da **5**, el número de la spec; el método actual da 7.
- El bloque sigue en el mismo sitio: después de las migraciones (necesita la tabla `avisos`) y antes de
  `config:cache` (que es quien guarda el número).

### D3. Rojo sin dejar el sitio a medias

El script usa `set -e`: cualquier error suelto lo corta donde va, sin permisos ni recarga. Por eso
**ningún fallo de versión o de aviso corta**. Se guarda en `ERROR` y se sigue:

```bash
# Aviso de versión
if [ -z "$ERROR" ]; then
  php artisan avisos:version || ERROR="El aviso de $NUEVA no salió. La causa está arriba, en este registro."
fi
# … colas, permisos y recarga, igual que hoy …
echo "==> Despliegue completado"
if [ -n "$ERROR" ]; then
  echo "::error::El sitio quedó actualizado y funcionando. $ERROR"
  exit 1
fi
```

- Cuando sale en rojo ya corrieron las cachés, las colas, los permisos y la recarga. El `trap EXIT` de hoy
  levanta el sitio en cualquier salida y **no cambia el código de error**.
- **De SSH a GitHub:** `ssh` devuelve el código de salida del servidor, así que `exit 1` pone el paso en
  rojo. GitHub lee los avisos `::warning::` y `::error::` de la salida del paso, y la de `ssh` es esa misma
  salida: basta imprimirlos al comienzo de una línea. No se cambia el paso que llama al script.
- **Un efecto que hay que corregir:** hoy, si el despliegue sale en rojo, GitHub se salta «Verificar que el
  sitio responde». Se le pone `if: ${{ !cancelled() }}` para que también ese día confirme que el sitio está
  arriba.
- Un fallo de `composer`, de migraciones o de cachés sigue cortando como hoy.

**Probado en un borrador** (Git Bash, con `php` y `chown` simulados y un repositorio de mentira): en los dos
fallos corren colas, permisos y `up`, sale con código 1, y el número se conserva cuando no se pudo calcular.

**El despliegue que trae el cambio ya lo usa.** En `deploy.yml`, «Traer el codigo nuevo» hace
`git reset --hard` en una conexión, y «Ejecutar el despliegue» corre `bash bin/deploy.sh` en otra, después.
`deploy.yml` también es el de la rama que se despliega. El del sábado estrena el método en pruebas y el del
lunes, en producción.

### D4. Qué dice `avisos:version`

| Situación | Qué imprime | Código |
|---|---|---|
| Beta o copia local | «v2.7-beta.6 no se anuncia: solo se anuncian las versiones de producción.» Nada más | 0 |
| Hay viñetas en «Sin publicar» | Primero, `::warning::7 novedades siguen en «Sin publicar» y no se anunciaron.` (con una: «1 novedad sigue…»). Luego, una de las filas de abajo | — |
| Ya anunciada | «v2.6 ya se había anunciado. Este despliegue no trae una versión nueva.» | 0 |
| Nueva | «v2.7 se anunció a 23 personas.» | 0 |
| La sección existe pero no tiene viñetas | «La sección v2.7 de CHANGELOG.md está vacía: no hay qué anunciar.» | 1 |
| El envío falla | El error de Laravel | 1 |

- **La sección vacía da rojo.** La spec no nombra el caso; RN-37 dice «si el aviso no sale, rojo». Es el
  olvido más probable: crear el título y no pasar las viñetas.
- **El envío es todo o nada.** Hoy el aviso se guarda antes de repartirlo. Si el reparto falla a la mitad,
  el siguiente despliegue diría «ya se había anunciado» y nadie lo recibiría. `anunciarVersion` lo envuelve
  en `DB::transaction` (las notificaciones van a la base, en el mismo momento). Para reintentar basta
  relanzar el despliegue en GitHub.

### D5. Limpieza del texto

Solo en `seccionDe()`, línea por línea: quitar `**` y acentos graves, y luego el guion del comienzo. El
título, las viñetas unidas con « · » y `enviar()` no cambian. Los avisos ya guardados no se tocan.

**Un error que se arregla en la misma línea:** hoy el guion se quita con `ltrim(…, '-*• ')`, que trabaja
byte por byte. Si una viñeta empieza por `“`, daña esa letra (comprobado). Se cambia por
`preg_replace('/^[-*•]\s+/u', '', …)`.

### D6. Cómo se prueba la parte de bash

`DespliegueTest` copia `bin/deploy.sh` a una carpeta temporal con un repositorio git propio y lo corre de
verdad. Los programas del servidor (`php`, `composer`, `chown`, `chmod`, `systemctl`) son funciones simuladas
que anotan cada llamada; se cargan con `BASH_ENV`, sin tocar el script. `origin/main` se crea con
`git update-ref`, sin red.

En Windows hay que usar el bash de Git y no el de WSL: se ubica a partir de `git --exec-path`. Si no hay
bash, la prueba se salta y lo dice.

### D7. Documentación

- **`domain.md`**: RN-37 con el texto de la spec, tal cual.
- **Cabecera del `CHANGELOG.md`**: los pasos del punto 2 de la spec. Se quita el comentario de DOC-25, que
  pedía cambiar el título. Ninguna línea de la cabecera puede empezar por `## v`: se leería como la versión.
- **`CHANGELOG.md`, «Sin publicar»**: se quita la viñeta de Auditoría (ya se anunció en la v2.6) y se agrega
  una: «**Avisos de versión:** en la campana se leen sin asteriscos».
- **`docs/turnos/README.md` §4**: se quita el paso de la etiqueta; el número sale del `CHANGELOG.md`; qué
  significa rojo, qué significa la advertencia y que se reintenta relanzando el despliegue.
- El manual no explica el número de versión: no cambia. `docs/turnos/PLAN.md` queda como historia.

## Qué se comprueba dónde

| Dónde | Qué |
|---|---|
| Pruebas automáticas | CA-01 a CA-11 |
| Servidor de pruebas (sábado) | Verde; `v2.7-beta.K` con la K esperada (6 si solo entra el PR de `eduDev`); el mismo número en menú, manual y PDF; ningún aviso ni advertencia |
| Producción (lunes) | CA-12: v2.7 en el menú, el aviso sin marcas y sin Usuarios HC ni Ingresos y egresos, verde con la advertencia |

Los rojos (CA-08 y CA-09) no se provocan en los servidores: los cubre `DespliegueTest`. La advertencia en
GitHub se ve por primera vez en Producción, porque en pruebas no sale. Si GitHub no la resaltara, el texto
queda igual en el registro.

## Riesgos

| R | Riesgo | Qué se hace |
|---|---|---|
| R1 | **`eduDev` todavía no trae la v2.6.** Con `main` se une sin choques; con `develop` **sí choca** en «Sin publicar», alrededor de la viñeta de Auditoría (comprobado) | Traer `main` y `develop` a `eduDev` antes del PR del sábado. Se conservan las viñetas de contraseña y se quita la de Auditoría |
| R2 | **DOC-37 tiene dos despliegues** y CLI-31 pide «dos secciones, una por despliegue». Si las dos llevan número desde el primero, producción saltaría a v2.8 y la v2.7 nunca se anunciaría | La segunda sección recibe su número **en el PR del segundo despliegue**. Mientras tanto, en «Sin publicar» |
| R3 | Llega el lunes sin crear la sección «v2.7» | No falla: sigue en v2.6, verde con advertencia. Se crea en otro PR y se anuncia. VER-05 la crea antes |
| R4 | **DOC-35 (contraseña) viaja en `eduDev`** y su tarea PWD-12 dice «no se fusiona a `main` sin esto»; sigue pendiente | No es de este plan, pero puede frenar el lunes: pregunta 1 de `tasks.md` |
| R5 | Un PR de `develop` a `main` con «Squash» | El número de producción no cambia. La K de pruebas sí queda alta, porque git ya no reconoce esos pasos en `main`. Se sigue usando «Create a merge commit» |

## No se hace

Revisar el PR antes de fusionar (C-02), el aviso como lista (C-01), borrar la etiqueta `v2.0`, y cambiar los
avisos ya enviados.
