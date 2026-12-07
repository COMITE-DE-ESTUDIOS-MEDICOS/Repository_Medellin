# Filament dentro de Documenta

Documenta usa **piezas de Filament 5** (tablas, formularios, ventanas y avisos, con
Livewire 4) **dentro de sus propias páginas**: mismo menú, misma barra, mismos permisos.
No hay panel aparte. Se adopta módulo a módulo, para las pantallas de mucha tabla.

Documentación oficial: <https://filamentphp.com/docs> (secciones *Tables*, *Forms*,
*Actions*; uso fuera del panel: «components»).

## Cómo está armado

| Pieza | Dónde |
|---|---|
| Componentes (uno por tabla) | `app/Livewire/<Módulo>/` (p. ej. `Turnos/TiposTurno.php`) |
| Vista común de una tabla | `resources/views/livewire/tabla-filament.blade.php` |
| Página que la contiene | Una vista normal que extiende `layouts.app` (ver `admin/turnos/catalogo.blade.php`) |
| Estilos de Filament | `resources/css/filament.css`, cargados **solo** en esas páginas con `@push('estilos')` |
| Colores (el azul de Documenta) | `FilamentColor::register` en `AppServiceProvider` |

## Reglas que no se pueden saltar

1. **Cada acción con su `authorize()`.** Fuera del panel Filament no revisa permisos
   solo: `CreateAction::make()->authorize('create', Modelo::class)`,
   `EditAction::make()->authorize('update')`, `DeleteAction::make()->authorize('delete')`.
2. **La consulta de la tabla filtra por dependencia y por componente** (DOC-25). Lo hacen
   los global scopes: `DependenciaScope` y `ComponenteScope` (trait `DelComponente`, que
   además rechaza guardar en otro componente). Si el modelo no tiene `dependencia_id` o
   `componente_id`, por su padre: `Modelo::query()->whereHas('componente')` (así hereda los
   dos). Quien se salta el de componente a propósito usa
   `withoutGlobalScope(ComponenteScope::class)`, **nunca** `withoutGlobalScopes()`, que quita
   también el de dependencia. Hoy solo lo hacen el selector de componente
   (`EstablecerDependencia`, `InicioController`) y los componentes de «Enviar aviso»
   (`AvisoController`), el campo «Componente» de Usuarios (`User::componentesAsignablesEn()`,
   `UsuarioController::componenteElegido()`), `Componentes::nombreUnico()` y
   `Componentes::documentosEnUno()` (plan D4). DOC-26 (plan D1) suma la relación
   `UsuarioHc::componenteRegistro()` y las opciones del filtro «Componente» de la lista de
   Usuarios HC (`UsuariosHc\Listado::componentesConElModulo()`): la lista cruza componentes
   dentro de la dependencia, nunca dependencias (spec DOC-26 §6.1).
   DOC-27 (plan D1) agrega los saltos de las estadías, y **solo por estos dos puntos**:
   `Estadia::scopeEntreComponentes()` (`Estadia::entreComponentes()`: devuelve la consulta con el
   filtro de dependencia puesto y sin el de componente) y `Estadia::componente()` (la relación
   que trae solo el nombre del componente; igual `CambioEstadia::componente()`). Los usan
   `RegistroEstadias` (una sola activa por persona, cruces, retroactivas, reabrir), las
   relaciones `UsuarioHc::estadiaActiva()` y `estadiasValidas()` (quién conoce y quién edita la
   ficha, UHC-19; la columna «Componente o estado», UHC-20), el filtro «Estado» y «Componente»
   de `UsuariosHc\Listado` y la lista de personas que se pueden ingresar en
   `IngresosEgresos\Estadias`. **De una estadía de otro componente al usuario solo le llega el
   nombre del componente**, nunca sus datos. No se agrega otro salto: QA lo busca con
   `grep -rn "withoutGlobalScope(ComponenteScope" app`.
3. **No quitar los middlewares persistentes** de `AppServiceProvider`
   (`Livewire::addPersistentMiddleware`): cada clic de la tabla es una petición nueva y,
   sin `EstablecerDependencia`, `DependenciaScope` no filtra y se verían datos de todas
   las dependencias (y, desde DOC-25, de todos los componentes: el mismo middleware fija el
   componente). Lo vigila `CatalogosMallaTest`.
4. **La ruta de la página lleva su permiso**: `->middleware('can:viewAny,App\Models\Modelo')`.
5. **Parámetros por nombre.** En los closures de Filament se inyecta por nombre:
   `$data`, `$record`, `$state`, `$get`, `$rule`… Con otro nombre (`$datos`, `$regla`)
   falla.
6. **Lo que el navegador no debe cambiar va con `#[Locked]`, y `boot()` autoriza en cada
   petición.** Livewire deja que el navegador reescriba las propiedades públicas. El id del
   registro y la revisión (para el aviso de «otra persona cambió la ficha») llevan
   `#[Locked]`, y `boot()` vuelve a comprobar el permiso y a buscar el registro **con scope**
   en cada petición: la ruta solo protege la primera carga. Ejemplo:
   `app/Livewire/UsuariosHc/Caracterizacion.php` (`$fichaId`, `$revision`).

## Columnas de una `Section` según su ancho

Las columnas de un `Schema` dependen por defecto del ancho de la pantalla, así que una
sección a media fila se aprieta como si tuviera la pantalla entera. Para que dependan del
ancho de la sección: `->gridContainer()->columns(['default' => 1, '@md' => 2, '@4xl' => 3])`
(las claves con `@` miden el contenedor). Ejemplo: `Caracterizacion::form()`.

## Fechas y horas reales: `datetime-local`, no `DateTimePicker`

Cuando la fecha y la hora son un **dato real** (el ingreso o el egreso de una estadía) se usa
`TextInput::make(...)->type('datetime-local')`, no `DateTimePicker`:

- Abre **vacía y sin sugerencia** (spec DOC-27, CA-02): quien registra escribe la hora verdadera.
- `DateTimePicker` convierte la hora a la zona del servidor o del navegador sin avisar; un
  servidor sin `APP_TIMEZONE` correría las horas 5 h. Con `datetime-local` el texto llega tal
  cual, el servicio lo lleva a hora de Colombia (`config('repositorio.horario.zona')`) y a
  minuto exacto (descarta los segundos) y el cast `HoraColombia` lo guarda sin mover la hora.
- Se ve en 24 h (así lo dibuja el navegador): es la excepción a las horas de 12 h, que valen
  para lo que se **muestra** (`->hora()`, `->fechaHora()`).
- El tope de «no futuras» va con `extraInputAttributes(['max' => …])` como ayuda; la regla de
  verdad está en el servicio. Ejemplo: `Estadias::campoFechaHora()`.

Un filtro de rango por día (sin hora) sí puede usar `DatePicker` (`Estadias::filtroFechas()`).

## Abrir una acción de una tabla desde la dirección

Para que un enlace de otra pantalla abra una ventana de acción con datos puestos (p. ej. «Registrar
ingreso» desde la lista de Usuarios HC, UHC-22, plan D7), la dirección lleva tres parámetros:

```
route('ingresos-egresos.index', [
    'tableAction' => 'registrarIngreso',
    'tableActionArguments' => ['usuario_hc' => $record->id],
    'actionComponent' => 'estadias',
])
```

- **`tableAction`**: el nombre de la acción de encabezado (`Action::make('registrarIngreso')`).
- **`tableActionArguments`**: lo que se le pasa; llega al `fillForm(fn (array $arguments) => …)`.
- **`actionComponent`**: a cuál componente de la página va. Se define en el componente con
  `getDefaultActionUrlIdentifier()` (aquí `'estadias'`); sin él, si la página tiene dos
  componentes (la lista y «Sedes»), no se sabe cuál abre la ventana.
- El enlace del que sale (`Listado`, acción `registrarIngreso`) lleva su propio `->authorize()` y
  su `->visible()`; el destino **vuelve a comprobar todo** (`Estadias::personaDeLaDireccion()`):
  el ID viene de la dirección y puede ser cualquier cosa. Solo dígitos, que la persona sea de la
  dependencia, esté viva y no tenga estadía activa; si no, el campo queda vacío con un aviso, sin
  contar de quién se trata.
- **Lección: Filament nunca limpia esos parámetros de la dirección.** Después de guardar o
  cerrar la ventana la dirección conserva `tableAction` y `tableActionArguments`: recargar la
  página **vuelve a abrir la ventana** y deja a la vista el ID de la persona. Hay que limpiarlos
  a mano al leerlos: `$this->defaultTableAction = $this->defaultTableActionArguments =
  $this->defaultActionComponent = null;` (se hace en `personaDeLaDireccion()`; la ventana ya
  está abierta, esto solo limpia la dirección). Se prueba con
  `Livewire::withQueryParams([...])`.

## Filtros de Filament: esperan «Aplicar»

Los filtros de una tabla de Filament **esperan el botón «Aplicar»** (así vienen por defecto): lo
que se elige queda en `tableDeferredFilters` y
solo al aplicar pasa a `tableFilters`. Ese camino (`applyTableFilters`) **no pasa por
`updatedTableFilters`**, así que sanear ahí no cubre todo (QA de UHC-06 y UHC-20: «Aplicar» con un
arreglo en el valor rompía la tabla con un error 500). Donde sanear:

- **`handleTableFilterUpdates()`**: lo llama todo cambio de filtros (cambiar un valor, «Aplicar»,
  quitar uno, restablecer). Se sobreescribe, se sanean `tableFilters` **y** `tableDeferredFilters`
  y después se llama al original (`use InteractsWithTable { handleTableFilterUpdates as … }`).
- **`bootedInteractsWithTable()`**: lo que **vuelve de la sesión** (filtros guardados con
  `persistFiltersInSession()`) no pasa por ninguno de los dos; se sanea al arrancar y, si se
  quitó algo, se vuelve a guardar. Sin esto, un componente que perdió el módulo después de
  guardarse dejaba la lista sin filtrar.
- Cada filtro solo acepta lo que ofrece (un componente de la dependencia con el módulo, un estado
  de la lista): cualquier otro valor se quita. Ejemplo: `UsuariosHc\Listado::sanearFiltros()`.

## Agregar una tabla

1. Copiar `app/Livewire/Turnos/PuntosCriticos.php` como punto de partida.
2. Política del modelo en `app/Policies`.
3. Ruta con `Route::view(..., 'admin.turnos.catalogo', [...])` o una vista propia con los
   mismos `@push('estilos')` / `@push('scripts')`.
4. Prueba con `Livewire::test(...)`: acciones con `TestAction::make(...)->table()`,
   visibilidad con `assertCanSeeTableRecords` / `assertCanNotSeeTableRecords`. Livewire::test
   no pasa por los middlewares: establecer la dependencia y el componente a mano
   (`$contexto->establecer($dependencia)` y `$contexto->establecerComponente($componente)`,
   con `$contexto = app(ContextoDependencia::class)`). Sin `establecerComponente`,
   `ComponenteScope` no filtra.

## Despliegue

`composer install` corre `php artisan filament:upgrade` (publica sus assets en
`public/css|js|fonts/filament`, ignorados por git) y el despliegue compila
`resources/css/filament.css` con `npm run build`. El servidor necesita las extensiones
de PHP **intl**, **xmlreader** y **zip**.

## Tablas con Filament

| Página | Se abre desde | Quién |
|---|---|---|
| Usuarios (crear y editar siguen en UsuarioController) | Administración → «Usuarios» | Coordinación en adelante |
| Componentes y nodos (panel lateral con reglas y nodos) | Administración → «Componentes y nodos» | Coordinación en adelante |
| Tipos de turno | Personas de campo → «Tipos de turno» | Edición en adelante |
| Puntos críticos (con «Ver en el mapa») | En turno ahora → «Puntos críticos» | Edición en adelante |
| En turno ahora (solo consulta: páginas, búsqueda y filtros) | Turnos → «En turno ahora» | Edición en adelante |
| Usuarios HC (búsqueda con `UsuarioHc::buscar()`, búsqueda y filtros guardados en la sesión, página en la dirección) | Personas atendidas → «Usuarios HC» | Todos los roles de un componente con el módulo |
| Usuarios HC, columna «Componente o estado» y filtros «Estado» y «Componente» por donde está activa (DOC-26 UHC-20; filtros saneados en `handleTableFilterUpdates()`), y acción de fila «Registrar ingreso» que abre la ventana de Ingresos y egresos con `tableAction` (UHC-22) | La misma lista de Usuarios HC | «Registrar ingreso»: quien puede crear estadías en un componente con el módulo |
| Ingresos y egresos: estadías del componente de la sesión (`IngresosEgresos\Estadias`: búsqueda con `UsuarioHc::buscar()`, filtros de fechas, estado y sede guardados en la sesión por componente, página en la dirección; acciones «Registrar ingreso», «Registrar egreso», «Ver estadía», y en «Más»: corregir, reabrir y anular, cada una con su `authorize()`) | Personas atendidas → «Ingresos y egresos» | La lista, todos los roles de un componente con el módulo; registrar y corregir, Edición en adelante; reabrir y anular, Coordinación en adelante |
| Sedes (`IngresosEgresos\Sedes`, debajo de la lista de estadías: crear, renombrar, cambiar capacidad, activar y desactivar; escribe `SedesIngresos`) | «Ingresos y egresos» → sección «Sedes» | Solo el superadministrador |
| Caracterización de un Usuario HC (un formulario de Filament en una sola pantalla, armado desde `UsuarioHc::CAMPOS`; `#[Locked]` en la ficha y la revisión, deshabilitado si no puede editar) | «Usuarios HC» → acción «Caracterización» de la fila | Edición en adelante del componente que conoce a la persona; el coordinador líder y el superadministrador |
