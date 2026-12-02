# Plan: Cierres de periodo de Habitante de Calle (DOC-30)

> **Estado: Borrador para que Edwar lo apruebe.** Las preguntas técnicas P-01 a P-05 (al final)
> traen una respuesta por defecto. Construcción después del 15/12 (DOC-27 ocupa a Edwar hasta
> entonces), con lo que no depende de DOC-29 primero.

| | |
|---|---|
| Spec | [spec.md](spec.md) **v0.3, aprobada** (Edwar, 2026-12-02, con la propuesta de cada PA; `fuentes/decisiones-2026-12.md`, D-32). Tareas: [tasks.md](tasks.md) |
| Dueño de Producto | Edwar (aprueba la spec y este plan) |
| Redactó | Claude (arquitecto), 2026-12-02 |
| Base | **DOC-27 construida** salvo IYE-07 (sedes y capacidad, José) e IYE-08 (ver estadía, José): `RegistroEstadias`, `Estadia`, `Sede`, `SedeCapacidad`, `EstadiaPolicy`, `Livewire\IngresosEgresos\Estadias`, `ExigeRegistroDelComponente`. **DOC-29 en borrador** (José): el archivo del cierre es su reporte (PA-14) |
| Bloquea construir una parte | **PA-14**: sin DOC-29 aprobada y su generador construido, no hay «Cerrar periodo» (CIE-06). Todo lo demás se construye con cierres de prueba (fábrica) |
| Bloquea producción, no el desarrollo | PA-02 (plazo de conservación, jurídica), como DOC-26 y DOC-27 |

## La idea en una línea

Una tabla `cierres` (una fila por versión, con `DependenciaScope` y `DelComponente`) y **un servicio**
(`App\Services\CierresDePeriodo`) con tres métodos: `cerrar`, `reabrir` y `exigirAbiertos`. Este
último lo llama `RegistroEstadias` en cada escritura (y el cambio de capacidad de IYE-07), dentro de
su misma transacción: calcula qué meses de qué sedes toca el cambio, **bloquea esas sedes** y, si
alguno está cerrado, rechaza todo; si estaba reabierto, deja Desactualizadas sus versiones y avisa.
Cerrar bloquea la misma fila de la sede antes de leer nada, así que cerrar y cambiar no se
intercalan. El archivo lo hace el generador de DOC-29; se guarda en el disco de
`config/repositorio.php` y se entrega por un controlador con permiso y auditoría.

## Lo que se toma de DOC-27 y DOC-29

| Qué | De dónde | Estado | Lo usa |
|---|---|---|---|
| `RegistroEstadias` como único camino de escritura de estadías (DOC-27 plan D5, «Cierres de periodo (regla 11)») | DOC-27 | Construido | CIE-02 |
| Bloqueo de la fila de la sede (`Sede::whereKey()->lockForUpdate()`), orden fijo persona → sede | DOC-27 plan D5.4 | Construido | CIE-02, CIE-06 |
| `ExigeRegistroDelComponente` (módulo, dependencia y componente en `before`) | DOC-27 IYE-03 | Construido | CIE-01 |
| Patrón de aviso por la campana a Coordinación del componente y Administración activos (`FallecidaConEstadiaActiva::enviar`) | DOC-26 UHC-21 | Construido | CIE-03 |
| Patrón de descarga con permiso y auditoría (`UsuarioHcFotoController`) | DOC-26 UHC-09 | Construido | CIE-04 |
| Cambio de capacidad de una sede (transacción que bloquea la sede) | DOC-27 **IYE-07** | **Pendiente (José)** | CIE-07 |
| **Generador del reporte de cupos** | DOC-29 | **Spec en borrador; sin plan** | CIE-06 |

### Lo que DOC-30 necesita del generador de DOC-29 (para su plan)

El nombre y la firma los fija el plan de DOC-29 (José). DOC-30 solo necesita que exista **una
función** que la pantalla de Reportes y el cierre llamen igual, con esto:

1. Recibe **una sede** (o una lista de sedes) y un rango de días; devuelve el `.xlsx` (bytes o ruta
   temporal, como `App\Support\Xlsx::libro`). Sin elegir componente: la sede ya lo dice (ver
   «Huecos», punto 3).
2. **No autoriza ni audita adentro**: quien llama ya lo hizo (el cierre audita `CierreCreado`, no
   una descarga de reporte).
3. **No lee la petición ni abre su propia transacción ni conexión**: corre dentro de la transacción
   de `cerrar` y lee con lo que esa transacción ve (D4).
4. Escribe en el archivo los filtros (sede, desde, hasta) y la fecha y hora de generación (spec §2).
5. Usa `Estadia::diasDeEstadia` (DOC-27 D4), como ya prometió el plan de DOC-27.

Si el plan de DOC-29 no puede cumplir alguno, se ajusta este plan antes de CIE-06.

## Decisiones

### D1. Modelo de datos (una migración, `2026_12_16_000001_crear_cierres.php`)

Fechada después de la de DOC-27. Reversible. Sin `SoftDeletes` (constitución IV), sin JSON.

**`cierres`** (modelo `Cierre`, `#[ScopedBy([DependenciaScope::class])]` + `use DelComponente`):

| Columna | Para qué |
|---|---|
| `dependencia_id`, `componente_id` | Aislamiento. Los pone el servicio desde la sede (no en `$fillable`) |
| `sede_id` FK (`restrictOnDelete`) | La sede |
| `periodo` (`char(7)`, `'2026-12'`) | El mes. Texto `AAAA-MM`: se compara igual en SQLite y en MySQL (`>=`, `<=`), sin la trampa de las columnas `date` de SQLite (DOC-27 D1) |
| `version` (entero sin signo) | 1, 2, 3… por sede y periodo |
| `ruta` (texto), `tamano` (entero) | El archivo en el disco `repositorio.disco` |
| `cerrado_por` FK `users`, `created_at` | Quién y cuándo cerró |
| `reabierto_por` FK `users` (nulo), `reabierto_en` (timestamp nulo), `motivo_reapertura` (texto nulo) | La reapertura de esa versión (una versión se reabre una vez como máximo: después el periodo está Abierto y el siguiente cierre es otra versión) |
| `desactualizado_en` (timestamp nulo), `desactualizado_accion` (`string(30)` nulo), `desactualizado_estadia_id` (nulo, sin FK) | El paso a Desactualizado: cuándo, qué acción (`registrar_ingreso`, `registrar_egreso`, `corregir_ingreso`, `corregir_egreso`, `reabrir`, `anular`, `capacidad`) y qué estadía (nula en capacidad). Sin valores (spec §5) |
| `updated_at` | |

Índices: **único `(sede_id, periodo, version)`**: es la garantía de «un solo cierre» ante dos cierres
simultáneos (CA-13), igual en los dos motores; `(dependencia_id, componente_id, periodo)` para la
lista.

**El estado del periodo no se guarda: se deduce.** Un periodo está **Cerrado** si tiene una versión
con `reabierto_en` nulo (solo puede ser la última: para volver a cerrar hay que reabrir, D4). Así no
hay una segunda fila que pueda quedar desalineada, y las consultas son un `whereNull`, sin
`GROUP BY` ni «la última por grupo». El estado del archivo es `desactualizado_en` nulo (Vigente) o
no (Desactualizado).

Modelo `Cierre`: relaciones `sede`, `cerradoPor`, `reabiertoPor`; `Cierre::nombrePeriodo(string $periodo): string`
→ «diciembre de 2026» (`Carbon::createFromFormat('Y-m', …)->locale('es')->translatedFormat('F \d\e Y')`,
sin depender de `APP_LOCALE`); fábrica con estados `reabierto()` y `desactualizado()` y un archivo
en el disco falso (`Storage::fake`). **Ningún método borra** un cierre ni su archivo (CA-25).

### D2. Rutas, menú y módulo

- **Sin módulo nuevo** (PA-11): todo cuelga de `ingresos_egresos`. En `routes/ingresos-egresos.php`
  (ya cargado con `"can:modulo,'ingresos_egresos'"`, D2 de DOC-27):

  | Método y dirección | Qué | Permiso | Tarea |
  |---|---|---|---|
  | `GET ingresos-egresos/cierres` | Pantalla «Cierres» (`Route::view` con la tabla) | `can:viewAny,App\Models\Cierre` | CIE-05 |
  | `GET ingresos-egresos/cierres/{cierre}/descargar` | El archivo guardado | `can:descargar,cierre` | CIE-04 |

  `{cierre}` con `whereNumber`. La vinculación pasa por los dos scopes: otra dependencia u otro
  componente → 404 (CA-21). Cerrar, reabrir y ver historial son acciones de Filament, no rutas.
  **No hay ruta ni acción de borrar o reemplazar** (CA-25; la prueba recorre las rutas con
  `{cierre}` y comprueba que solo hay un `GET`).
- **Menú** (`sidebar.blade.php`, grupo `personas`, debajo de «Ingresos y egresos»):
  `auth()->user()?->can('viewAny', App\Models\Cierre::class)` (la Policy ya mira el módulo).
- **`ModulosPorComponenteTest`:** `Cierre::class` en la lista de Policies (CIE-01) y `cierre` en
  `parametrosEn()` (CIE-04, cuando llega la ruta `{cierre}`). Con eso la prueba de cada `GET`
  cubre el rechazo sin módulo (CA-21).

### D3. La comprobación de periodo cerrado (§3; CA-04 a CA-10)

**Dónde:** `CierresDePeriodo::exigirAbiertos(string $accion, ?Estadia $estadia, array $tramos): void`,
llamado desde los seis métodos públicos de `RegistroEstadias` y desde el cambio de capacidad
(D9). **Independiente de `exigirDentroDelMes` y de `pasarDelMes`:** no consulta ninguna habilidad
ni el rol; nadie la salta (CA-06, PA-10). El límite del mes de DOC-27 sigue como está.

**Un tramo** es `[int $sedeId, CarbonInterface $desde, ?CarbonInterface $hasta]` en hora de Colombia
(el cast `HoraColombia` ya las da así), semiabierto `[desde, hasta)`; `hasta = null` es «sin fin».
**Meses que toca:** del mes de `desde` al mes de `hasta − 1 minuto` (las horas van al minuto,
DOC-27 D3); sin fin, de `desde` en adelante. Así una salida exactamente a las 12:00 a. m. del día 1
no toca el mes anterior (spec §3, como DOC-28). Un tramo de duración cero toca el mes de su
instante (P-02).

**Qué tramos arma cada método** (la tabla de §3, traducida):

| Método | Tramos (sede, desde, hasta) |
|---|---|
| `registrarIngreso` | `[sede, ingreso, null]` |
| `registrarEgreso` | `[sede, egreso, null]` |
| `corregirIngreso` | Si cambia la fecha de A a B: `[sede de antes, min(A,B), max(A,B)]`. Si cambia la sede: `[sede de antes, ingreso de antes, egreso]` y `[sede nueva, ingreso nuevo, egreso]`. Si cambia la proyección: `[sede, ingreso, egreso]` en cada sede de la estadía (antes y después). Procedencia, comuna, orientación, condiciones u observación: **ninguno** (PA-05) |
| `corregirEgreso` | Si cambia la fecha de A a B: `[sede, min(A,B), max(A,B)]`. Si cambia el motivo o el destino: `[sede, ingreso, max(A,B)]` (toda la permanencia, con el egreso de antes y el nuevo). Solo la observación o la fecha de fallecimiento de la ficha: **ninguno** |
| `reabrir` | `[sede, egreso, null]` |
| `anular` | `[sede, ingreso, egreso]` (`egreso` nulo si está activa) |

Si la lista queda vacía, `exigirAbiertos` no hace nada (ni bloquea).

**Cuándo:** **después de escribir la estadía y antes de auditar**, en los seis métodos (en
`registrarIngreso`, la estadía ya existe y su `id` va al historial del cierre). Si rechaza, la
excepción deshace la transacción entera: la estadía, el historial y el efecto en la ficha (CA-04,
«no se guarda nada a medias»). Las demás validaciones de DOC-27 salen antes, con sus mensajes; da
igual el orden porque ninguna se salta.

**Qué hace, en orden:**

1. **Bloquea las sedes** de los tramos, ordenadas por `id`
   (`Sede::whereIn('id', …)->orderBy('id')->lockForUpdate()->get()`), sin exigir que estén activas.
   Orden por `id` porque corregir la sede bloquea dos y dos personas podrían cruzarse (A→B y B→A);
   la sede nueva ya bloqueada por `bloquearSedeActiva` no estorba (se vuelve a pedir en la misma
   transacción).
2. **Busca los periodos cerrados** con una **lectura con bloqueo**:
   `Cierre::whereIn('sede_id', …)->where('periodo', '>=', …)->where('periodo', '<=', …)->whereNull('reabierto_en')->lockForUpdate()`
   (una consulta por tramo; son uno a tres). **Tiene que ser con bloqueo:** en MySQL
   (REPEATABLE READ) una lectura normal vería la foto tomada al empezar la transacción (el
   `Estadia::findOrFail` del principio) y no un cierre que se confirmó mientras se esperaba la sede
   (riesgo de CA-14; se verifica contra MySQL).
3. **Si hay alguno, rechaza** con una `ValidationException` en la clave `periodo`, nombrándolos todos
   (CA-09): «No se guardó: diciembre de 2026 de San Cristóbal está cerrado. Para cambiarlo, la
   coordinación tiene que reabrirlo.» / «…: diciembre de 2026 de San Cristóbal y diciembre de 2026
   de Buenos Aires están cerrados. Para cambiarlos, la coordinación tiene que reabrirlos.» Nombre de
   la sede: el actual. Las acciones de Filament ya muestran el primer mensaje de la excepción y
   dejan la ventana abierta (DOC-27 D7): **no cambia nada en `Estadias.php`**. No se audita
   (spec §6).
4. **Si no, marca Desactualizado** (D5): con la misma lectura con bloqueo, las versiones de los
   periodos tocados con `desactualizado_en` nulo (todas están reabiertas: si no, el paso 3 habría
   rechazado) reciben `desactualizado_en = now()`, `desactualizado_accion` y
   `desactualizado_estadia_id`; y por cada periodo que tuvo versiones marcadas, **un** aviso (D5).
   Un segundo cambio no encuentra versiones sin marcar y no avisa (CA-18).

**Nada en `Componente::REGLAS` ni en `config/repositorio.php`:** el bloqueo es igual para todos los
componentes. Se reutiliza `repositorio.horario.zona` y `repositorio.disco`.

### D4. Cerrar (`CierresDePeriodo::cerrar(int $sedeId, string $periodo): Cierre`; CA-01, 02, 11 a 16)

En una `DB::transaction`, en este orden:

1. **Bloquear la sede, como primera consulta de la transacción:**
   `Sede::whereKey($sedeId)->lockForUpdate()->firstOrFail()` (con scopes: otro componente u otra
   dependencia, 404). Ninguna lectura antes dentro de la transacción: en MySQL la foto de la
   transacción se toma en la primera lectura normal, y tiene que tomarse **después** de tener la
   sede, para que el archivo vea todo cambio ya confirmado (CA-14).
2. **Autorizar** `Gate::authorize('create', Cierre::class)` y cuenta activa (como `RegistroEstadias::autorizar`).
3. **Validar:** `periodo` con formato `AAAA-MM` y **anterior al mes en curso en Colombia**
   (`$periodo < now($zona)->format('Y-m')`; CA-01: el 31/12/2026 a las 11:59 p. m. rechaza
   diciembre, el 1/1/2027 a las 12:00 a. m. lo acepta); **no Cerrado** (lectura con bloqueo de una
   versión con `reabierto_en` nulo → «Diciembre de 2026 de San Cristóbal ya está cerrado. Para
   volver a cerrarlo, primero hay que reabrirlo.»). Sede inactiva y mes sin movimientos se aceptan
   (CA-16).
4. **Generar** con el generador de DOC-29: esa sede, del día 1 a las 12:00 a. m. al último día
   (PA-07: tal cual, con la fecha y hora de generación).
5. **Guardar el archivo** en `Storage::disk(config('repositorio.disco'))`,
   `cierres/{dependencia_id}/{sede_id}/{periodo}-v{version}-{uuid}.xlsx` (fuera de la web, fuera de
   Documentos). `version` = mayor versión del periodo + 1 (lectura con bloqueo).
6. **Crear la fila**, auditar `CierreCreado` y devolver.

- **Si falla la generación o el guardado** (excepción), la transacción se deshace: no queda cierre y
  el periodo sigue Abierto; la acción muestra «No se pudo generar el archivo del cierre. Intenta de
  nuevo.» (CA-15). Si el archivo alcanzó a escribirse y lo que falla es el `INSERT` o el `COMMIT`,
  queda un archivo huérfano sin fila: no es un dato del negocio y nadie lo sirve; **no se borra
  nada** a propósito (no hay código de borrado en DOC-30).
- **Doble clic o dos personas (CA-13):** el botón se deshabilita mientras guarda; el bloqueo de la
  sede serializa; y el índice único `(sede_id, periodo, version)` es el respaldo:
  `UniqueConstraintViolationException` → el mismo mensaje de «ya está cerrado».
- **Cerrar no toca estadías (CA-12):** el servicio no escribe en `estadias` (la prueba compara la
  tabla antes y después).
- **Duración de la transacción:** el reporte de una sede en un mes (cientos de estadías, 31 filas
  de resumen) se genera en menos de un segundo; mientras tanto, los cambios de **esa** sede
  esperan. Aceptable (riesgos).

### D5. Reabrir y Desactualizado (§4; CA-17 a CA-19)

**`CierresDePeriodo::reabrir(int $cierreId, string $motivo): Cierre`**, en una transacción:

1. Leer el cierre con scopes (`Cierre::findOrFail`, 404 si es de otra dependencia o componente) para
   saber su sede, y **bloquear la sede** (mismo orden que cerrar). Releer el cierre con bloqueo.
2. Si ya tiene `reabierto_en` (doble envío, o no es la versión vigente) → «Este periodo ya está
   abierto. Recarga para ver cómo quedó.»; autorizar `reabrir` sobre lo releído; motivo
   obligatorio, recortado, hasta 500 caracteres (los mensajes de `RegistroEstadias::abrirCorreccion`).
3. `reabierto_por`, `reabierto_en`, `motivo_reapertura`. **Nada más cambia**: ni el archivo ni la
   versión ni `desactualizado_*` (CA-17, CA-19).
4. Auditar `CierreReabierto` y avisar `CierreDePeriodo::reabierto($cierre)`.

**Avisos (RN-38): una sola notificación nueva, `App\Notifications\CierreDePeriodo`** (canal
`database`, `mensaje` y `url` relativa a `ingresos-egresos.cierres`, con el filtro de sede y mes), con
dos constructores estáticos, como `FallecidaConEstadiaActiva::enviar`:

| Cuándo | A quién | Mensaje |
|---|---|---|
| `reabierto($cierre)` | Coordinador líder: Administración de la dependencia, activos (`usuariosDelComponente(...)->wherePivot('rol', Administracion)`), **menos quien reabrió** (P-03) | «{Nombre} reabrió diciembre de 2026 de San Cristóbal: {motivo}» |
| `desactualizado($sede, $periodo, $versiones)` | Coordinación del componente y Administración, activos (exactamente los destinatarios de `FallecidaConEstadiaActiva`), menos quien hizo el cambio | «Cambió diciembre de 2026 de San Cristóbal después de cerrarlo: el cierre v1 quedó desactualizado» (o «los cierres v1 y v2 quedaron desactualizados») |

Va en la pestaña `usuarios_hc` («Usuarios HC») de `NotificacionController::TIPOS`, la de DOC-26 y
DOC-27 (spec, RN-38). Se escribe dentro de la transacción del cambio: si el cambio se deshace, el
aviso también (canal `database`, misma conexión).

**Un aviso por reapertura** sale solo de los datos (D3.4): la primera vez se marcan todas las
versiones y se avisa; después no queda ninguna sin marcar. Reabrir, cerrar v2 sin cambios, reabrir
y cambiar marca v1 y v2 juntas con un aviso.

### D6. Permisos: `CierrePolicy`

Con `ExigeRegistroDelComponente` (`MODULO = 'ingresos_egresos'`): sin módulo, todo negado (también
el superadministrador); un cierre de otra dependencia u otro componente, negado. La primera defensa
es el 404 de los scopes.

| Método | Regla (rol en la dependencia, parado en el componente) | CA |
|---|---|---|
| `viewAny`, `view`, `descargar` | **La de descargar el reporte de cupos de DOC-29** (spec §6). Hoy: cualquier rol (Lectura en adelante, la propuesta de DOC-29 PA-03). En CIE-06 pasa a llamar la habilidad de DOC-29 para que no queden dos reglas | CA-20, CA-21 |
| `create` (cerrar), `reabrir` (cierre sin `reabierto_en`) | `puedeGestionarEn()`: Coordinación en adelante; el coordinador líder y el superadministrador tienen Administración en `rolEn` (DOC-27 D6) | CA-20 |

- No hay `update` ni `delete` (CA-25). No se delega a Edición (spec §6).
- Cada acción de Filament lleva su `->authorize()`; el servicio vuelve a autorizar sobre lo releído.
- La sede que se elige al cerrar sale de `Sede::query()` (scopes: solo el componente de la sesión,
  activas e inactivas); el servicio la vuelve a buscar con scopes (otro componente por la petición
  manipulada → 404, CA-20).

### D7. Pantalla «Cierres» (§5)

| Pieza | Cómo | Quién |
|---|---|---|
| `resources/views/ingresos-egresos/cierres.blade.php` | Layout de Documenta con `@livewire(Cierres)` y los `@push` de Filament (como `index.blade.php`) | Lectura en adelante |
| `App\Livewire\IngresosEgresos\Cierres` | Tabla Filament (patrón `Estadias`) | Lectura en adelante |
| `App\Http\Controllers\CierreController@descargar` | Entrega el archivo guardado | Lectura en adelante |

**Tabla:**

- Consulta: `Cierre::query()->with(['sede', 'cerradoPor'])` (los dos scopes: solo el componente de la
  sesión, CA-21) y la columna calculada del estado del periodo como **subconsulta correlacionada**
  `addSelect(['periodo_cerrado' => Cierre::from('cierres as c2')->selectRaw('1')->whereColumn('c2.sede_id', 'cierres.sede_id')->whereColumn('c2.periodo', 'cierres.periodo')->whereNull('c2.reabierto_en')->limit(1)])`
  (sin `GROUP BY`; se prueba en MySQL). Orden por defecto: `periodo desc`, `version desc` («la más
  reciente arriba»).
- Columnas de §5: periodo («diciembre de 2026», `Cierre::nombrePeriodo`), sede (nombre actual, P-04),
  versión («v1»), fecha y hora del cierre (`->setTimezone($zona)->fechaHora()`), quién cerró,
  estado del periodo (Abierto/Cerrado), estado del archivo (Vigente/Desactualizado).
- Filtros: sede (del componente, con las inactivas), año, mes. Filtros y búsqueda en la sesión **por
  componente** y página en la dirección, como hizo IYE-06 en `Estadias.php`.
- **Acción de encabezado «Cerrar periodo»** (`->authorize('create', Cierre::class)`): sede
  (`Select` con las del componente, activas e inactivas) y mes (`<input type="month">`:
  `TextInput::make('periodo')->type('month')` con `max` = mes anterior en Colombia; el servidor
  vuelve a validar, CA-01), `->requiresConfirmation()` con el texto de §1. Errores del servicio:
  notificación de error + `$action->halt()` (DOC-27 D7). Éxito: «Se cerró diciembre de 2026 de San
  Cristóbal (v1)».
- **Acciones de fila:** «Descargar cierre» (enlace a la ruta, `->authorize('descargar')`);
  «Reabrir periodo» (`->visible()` solo si `reabierto_en` es nulo, `->authorize('reabrir')`, motivo
  obligatorio hasta 500, confirmación); «Ver historial» (ventana de solo lectura con una vista
  Blade, `->authorize('view')`).
- **Ver historial (CA-24):** todas las versiones de esa sede y periodo (`Cierre::where(sede, periodo)`,
  con scopes) convertidas en eventos y ordenadas por fecha: «Cerró v1 · Nombre · 2/1/2027 9:05 a. m.»;
  «Reabrió · Nombre · motivo»; «Quedaron desactualizadas v1 y v2 · Corregir egreso de la estadía
  n.º 123» (las versiones marcadas en el mismo instante van en una línea). **Sin valores** del
  cambio. Horas en 12 h.
- `#[Locked]` no hace falta: la tabla no guarda ids en propiedades; las acciones resuelven el
  registro con la consulta de la tabla (scopes) y el servicio relee.

**Descarga (`CierreController@descargar`, CA-03, CA-22, CA-23):** `can:descargar,cierre` en la ruta;
`abort_if(! $disco->exists($cierre->ruta), 404)`; audita `CierreDescargado` **cada vez**; responde
`$disco->download($cierre->ruta, "Cierre {periodo} {sede} v{version}.xlsx")` con
`Cache-Control: no-store` y `X-Content-Type-Options: nosniff`. Los bytes salen tal cual del disco:
idénticos a los guardados (CA-03).

En claro y oscuro, en celular, con las variables de `app.css`.

### D8. Auditoría

Acciones nuevas en `AccionAuditoria`, con `Auditor::registrar` y el cierre como auditable (así
`auditorias.componente_id` sale del registro). `datos` planos (la pantalla de Auditoría hace
`implode`, DOC-27 D8):

| Acción | Cuándo | `datos` |
|---|---|---|
| `CierreCreado` («Cerró un periodo») | Cerrar | `['sede' => nombre, 'mes' => '2026-12', 'version' => 1]` |
| `CierreReabierto` («Reabrió un periodo») | Reabrir | lo mismo + `'motivo' => …` |
| `CierreDescargado` («Descargó un cierre») | Cada descarga | lo mismo que `CierreCreado` |

IP y navegador los pone `Auditor`. Los rechazos por periodo cerrado y el paso a Desactualizado no se
auditan (spec §6): el segundo queda en `cierres.desactualizado_*` y en el historial.

### D9. Capacidad de las sedes (IYE-07, José; CA-10, PA-08)

IYE-07 todavía no existe. Su «Cambiar capacidad» **tiene que** correr en una transacción que
bloquee la sede y, antes de escribir la fila de `sede_capacidades`, llamar:

```php
app(CierresDePeriodo::class)->exigirAbiertos('capacidad', null, [[$sede->id, $desde, $hasta]]);
```

- `$desde` = el día `vigente_desde` a las 12:00 a. m.; `$hasta` = el siguiente `vigente_desde`
  mayor que ese de la misma sede (12:00 a. m.), o `null` si no hay. En ese tramo la capacidad
  vigente hoy es una sola (`capacidadEn($desde)`).
- **Si la capacidad nueva es igual a `capacidadEn($desde)`, no toca ningún día** y no se llama
  (P-01: «cuya capacidad vigente cambiaría»).
- Crear una sede con su primera capacidad no se comprueba: una sede nueva no tiene cierres.
- Vale para el superadministrador (único que cambia capacidad): no hay salto (CA-10).

**Quién lo pone:** si CIE-02 está en `develop` cuando José construye IYE-07, José hace la llamada
ahí; si no, CIE-07 (Edwar) la agrega después. En los dos casos CIE-07 escribe la prueba de CA-10.

## Qué cambia en la configuración y en `Componente`

- `Componente::MODULOS`: nada (PA-11). `Componente::REGLAS`: nada.
- `config/repositorio.php`: nada nuevo; se reutilizan `disco` y `horario.zona`.
- `NotificacionController::TIPOS['usuarios_hc']`: agrega `CierreDePeriodo::class`.

## Pruebas

- Carpeta `tests/Feature/Cierres/`: `CierrePolicyTest`, `PeriodoCerradoBloqueaTest`,
  `ReabrirPeriodoTest`, `DescargarCierreTest`, `PantallaCierresTest`, `CerrarPeriodoTest`,
  `CapacidadEnPeriodoCerradoTest`. Nombres `test_doc30_caNN_…` (tabla en tasks.md). Reutilizan
  `tests/Feature/IngresosEgresos/PreparaEstadias.php`.
- **El reloj:** toda prueba de fechas fija `Carbon::setTestNow()` en Colombia (CA-01 con el
  31/12/2026 11:59 p. m. y el 1/1/2027 12:00 a. m.; CA-07 con diciembre cerrado y «hoy» en enero).
- **Archivos:** `Storage::fake(config('repositorio.disco'))`. Hasta que llegue DOC-29, los cierres
  de prueba salen de la fábrica (CIE-01) con unos bytes fijos.
- **CA-15:** se reemplaza el generador de DOC-29 en el contenedor por uno que lanza una excepción.
- **CA-02 y CA-16** leen el `.xlsx` con el mismo lector que usen las pruebas de DOC-29.
- Livewire: dependencia y componente fijados a mano (`docs/FILAMENT.md`). Aserciones sobre la base
  con `withoutGlobalScopes()`.

### Consultas que se verifican contra MySQL (constitución VII)

`DB_CONNECTION=mysql DB_DATABASE=documenta_pruebas_mysql DB_URL= php artisan test --filter=doc30`
(base aparte, sin tocar el `.env`), en CIE-08. No hay `GROUP BY` ni JSON; sí subconsulta
correlacionada, bloqueos y comparación de texto:

1. `exigirAbiertos`: bloqueo de varias sedes ordenadas y **lectura con bloqueo** de `cierres`
   (`for update` en el registro de consultas de MySQL; en SQLite no aparece).
2. La subconsulta correlacionada `periodo_cerrado` de la tabla, con filtros, orden y el conteo de la
   paginación de Filament.
3. `periodo` como `char(7)` con `>=` y `<=` (orden de texto igual en las dos).
4. Índice único `(sede_id, periodo, version)` y su `UniqueConstraintViolationException`.
5. **Concurrencia (CA-13, CA-14), a mano**, con dos sesiones de `php artisan tinker` contra la base
   de pruebas MySQL: (a) la sesión 1 abre una transacción y corrige una estadía de diciembre sin
   confirmar; la sesión 2 cierra diciembre de esa sede (espera); la 1 confirma; el archivo de la 2
   trae el cambio. (b) La sesión 1 cierra y no confirma; la 2 intenta un egreso de diciembre (espera);
   la 1 confirma; la 2 recibe el rechazo. (c) Dos cierres a la vez: uno solo queda. Se anota el
   resultado en CIE-08.
6. La pantalla de Auditoría con registros de cierre.

## Riesgos

| Riesgo | Qué pasa | Cómo se baja |
|---|---|---|
| Lectura normal de `cierres` en MySQL | Un cambio pasa justo después de cerrar y queda fuera del archivo (rompe CA-14) | Lectura con bloqueo en `exigirAbiertos` y en `cerrar`; la sede se bloquea como primera consulta al cerrar (D3, D4); verificación a mano en MySQL (arriba, punto 5) |
| Deadlock al corregir la sede | Error 500 en un cruce A→B y B→A | Sedes bloqueadas en orden de `id` (D3.1); persona siempre antes que sede |
| Transacción larga al cerrar | Los cambios de esa sede esperan mientras se genera | Un mes de una sede es pequeño; se mide en CIE-08. Si un día tarda, se genera antes del bloqueo y se compara (candidato) |
| Una escritura de estadías que no pase por `RegistroEstadias` | Se salta el bloqueo | Regla de DOC-27 (único camino); QA lo busca con `grep -rn "Estadia::\(create\|query\)\|->save()" app` fuera del servicio. DOC-31 (unificar) debe llamar a `exigirAbiertos` o marcar Desactualizado (PA-12) en su plan |
| IYE-07 se construye sin la comprobación | La capacidad de un mes cerrado cambia (rompe CA-10) | D9, CIE-07 y nota en la fila de IYE-07 de `ingresos-y-egresos-hc/tasks.md` (la pone Edwar al aprobar este plan) |
| DOC-29 tarda o cambia (PA-14) | No hay «Cerrar periodo» | CIE-01 a CIE-05 no dependen de DOC-29; el contrato del generador está escrito arriba para su plan |
| Dos reglas de «quién ve» (cierres y reporte) | Divergen si DOC-29 PA-03 cambia | CIE-06 hace que `CierrePolicy::viewAny/descargar` llame la habilidad de DOC-29 |
| Archivos con nombres y documentos sin plazo (PA-02) | Riesgo legal en producción | Bloquea producción, no el desarrollo; se guardan fuera de la web y cada descarga se audita |

## Documentación (CIE-09)

- `documentacion/docs/context/domain.md`: RN-65 (la de la spec); lo que se suma a RN-58, RN-59 y
  RN-60 (si IYE-12 ya las pasó a `domain.md`; si no, se agregan con su texto de DOC-27 y la suma);
  RN-04 y RN-06 (descarga de cierres), RN-38 (avisos en la pestaña Usuarios HC); estados del periodo
  y del archivo del cierre.
- `glossary.md`: Periodo, Cierre, Versión del cierre, Reapertura, Tocar un periodo.
- `docs/FILAMENT.md`: la pantalla «Cierres» en «Tablas con Filament».
- `CHANGELOG.md` (sección de la versión), estado de la spec y del plan, `documentacion/README.md`.
- Manual (`resources/views/manual/`): sección «Cierres» dentro de Ingresos y egresos: cuándo se
  cierra, qué bloquea, cómo reabrir y por qué una versión queda Desactualizada.

## Preguntas técnicas para Edwar

Cada una trae la respuesta por defecto; si estás de acuerdo, no hay que hacer nada.

- **P-01. Capacidad igual a la vigente.** Cambiar la capacidad a la misma cifra desde un día de un
  mes cerrado no cambia ningún día: por defecto **se acepta** (lectura literal de «cambiaría»).
- **P-02. Estadía de duración cero** (salida igual a la llegada). No tiene permanencia, pero por
  defecto **toca el mes de ese instante** (anularla en diciembre cerrado se rechaza). Es lo prudente
  y es un caso raro.
- **P-03. Aviso a quien hizo la acción.** Por defecto, quien reabre o quien hace el cambio **no se
  avisa a sí mismo** (si el coordinador líder reabre, no recibe su propio aviso).
- **P-04. Nombre de la sede en la lista.** Por defecto el **actual** (el archivo conserva el de su
  día, spec §2). Guardarlo al cerrar es una columna más.
- **P-05. Nombre del archivo descargado.** Por defecto «Cierre 2026-12 San Cristóbal v1.xlsx».

## Contradicciones y huecos encontrados

Ninguno contradice la constitución ni una RN. Para que Edwar decida:

1. **PA-14 sigue abierta en la práctica.** La spec la da por resuelta («aprobar DOC-29 antes o
   junto con DOC-30»), pero DOC-29 está en **borrador**, sin plan, y sus PA-01, PA-02 y PA-03
   (bloqueantes) deciden qué trae el archivo del cierre y quién lo ve. **CIE-06 no puede empezar
   hasta que DOC-29 esté aprobada y su generador construido.**
2. **Cabecera de la spec desalineada:** dice «Versión 0.2» y «Aprobó: Pendiente (Edwar)», mientras
   «Estado» y el historial dicen 0.3 aprobada. Corrección de texto, no cambia nada.
3. **DOC-29 §1 elige «componente, sede (una o todas)»**, mientras DOC-27 y DOC-30 trabajan en el
   componente de la sesión sin filtro de componente (el mismo hueco 3 de esta spec). El generador
   tiene que aceptar una sede sola sin pedir componente (contrato arriba): conviene que el plan de
   DOC-29 lo recoja.
4. **RN-57 a RN-61 siguen fuera de `domain.md`** (IYE-12, José, pendiente): CIE-09 depende de eso o
   las agrega.
5. **DOC-31 (PA-12):** unificar fichas debe dejar Desactualizados los cierres tocados. Este plan deja
   `exigirAbiertos` con la marca y el aviso; el plan de DOC-31 decide si lo llama sin rechazar (hoy
   el método rechaza en periodos cerrados, y PA-12 dice que unificar **no** se bloquea). Hará falta
   un segundo método o un parámetro cuando se planee DOC-31; no se construye ahora.
6. **Fuente F-12** sigue sin estar en `fuentes/` (hueco 2 de la spec); no afecta lo que se construye.
