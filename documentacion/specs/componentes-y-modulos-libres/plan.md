# Plan: Componentes libres, entrega 1 (DOC-37)

> **Estado: Aprobado (Edwar, 2026-12-15)**, con las siete preguntas en su respuesta por defecto, salvo la 6
> (CA-20 entra ya en la entrega 1). **La construcción espera a que `eduDev` tenga `main` con la v2.4.**
> Cubre solo la **entrega 1** de la spec (nodos opcionales, quién crea y administra componentes, aviso
> de módulos y auditoría de módulos). Las entregas 2 a 4 (módulos en tabla, documentos por componente)
> tendrán su propio plan.

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.7, **aprobada** (Edwar, 2026-12-15). Tareas: [tasks.md](tasks.md) |
| Redactó | Claude (arquitecto), 2026-12-15 |
| Rama | `eduDev` (Edwar). Agentes: backend, frontend y qa, una tarea a la vez |
| **Requisito previo** | El arreglo de crear un componente con nodo (CA-02) **sale antes**, en `feature/cctv-v2.4` (v2.4, hacia `main`), con sus dos pruebas `test_doc25_ca10_…`. **La entrega 1 arranca cuando `eduDev` tenga `main` con la v2.4.** No es una tarea de construcción de esta entrega y no se aplica ningún stash. Aquí solo se ajustan sus pruebas por CA-32 y CA-34 |
| CA de esta entrega | CA-01 a CA-05, CA-18 a CA-21, CA-28 a CA-35 |
| Fuera de esta entrega | CA-06 a CA-17 y CA-22 a CA-27 son de las entregas 2 a 4. **CA-20 ya no queda fuera**: Edwar la pasó a la entrega 1 (decisión 6); ver D3. Cuando la entrega 2 mueva los módulos a su tabla, la comparación de D3 deberá leer de ahí |

## La idea en una línea

La pantalla «Componentes y nodos» (`Livewire\Turnos\Componentes`) deja de ser un solo «Editar» y se
reparte en acciones con su permiso: **Reglas y nodos** (Coordinación), **Nombre y módulos**,
**Activar/Desactivar** y **Eliminar** (solo superadministrador). La lista muestra todos los
componentes a quien corresponde. Y una sola pregunta, `Componente::usaNodos()`, decide si las
pantallas piden nodo. No hay módulos nuevos, ni tablas nuevas, ni documentos: una migración que solo
agrega dos columnas.

## Lo comprobado en el código (y lo que salió distinto)

Todo lo que Edwar verificó se confirmó, con estos matices:

- **Roles:** `rolEn()` devuelve `Administracion` al superadministrador, así que `puedeGestionarEn`
  cubre Coordinación, Administración (el «coordinador líder») y superadministrador. Hay que separar
  «superadministrador» (`es_superadmin`) de «Administración» para las acciones de §1.1.
- **Arreglo CA-02:** ya no es de esta entrega (requisito previo, ver arriba). Lo que se parte de él: transacción y cambio temporal de componente al guardar los nodos al crear. El código de ese arreglo se lee en `eduDev` ya fusionado; si difiere de lo descrito aquí, CLI-06 se ajusta a lo que haya.
- **Eliminar:** confirmado, y es peor de lo que se pensaba. `Auditor::registrar` pone en
  `auditorias.componente_id` el id del propio componente cuando el auditable es un `Componente`
  (líneas 31-32), así que **la auditoría de su creación ya lo amarra** y el borrado físico
  falla siempre (ver D5).
- `withoutGlobalScopes()` sobre `Componente`: solo `RevisorEntradas` (filtra `activo`; un eliminado
  siempre está inactivo, no pasa nada) y `SimularDiaTurnos` (datos de demostración, local). Los demás
  usan `withoutGlobalScope(ComponenteScope::class)`, que conserva `SoftDeletes`: el selector, el
  formulario de usuarios y el middleware **no verán** los eliminados sin tocarlos.
- `Rule::exists('componentes','id')` sin `activo`: solo `GuardarColaboradorRequest`; se le agrega
  `->whereNull('deleted_at')`. `GuardarEnlaceTurnoRequest` ya filtra `activo` y un eliminado está
  inactivo: no necesita nada.
- Supervisión pública valida `nodo_id` con `exists` **sin** `activo`; Derivaciones y CCTV sí con
  `activo`. No se uniforma (CA-19: Calle no nota nada).
- `Colaborador` tiene `DependenciaScope` además de `ComponenteScope`; para contar de otro
  componente se quita solo `ComponenteScope`, no los dos.
- CCTV: el formulario de administración ya tiene el nodo opcional. Lo que bloquea es la vía pública
  (`nodosActivos` manda lista vacía y el navegador exige elegir).

## Decisiones

### D1. Migración (única, solo agrega): `2026_12_15_000001_componentes_creado_por_y_borrado.php`

- `componentes.creado_por`: `foreignId` nullable, `nullOnDelete`, hacia `users`. Los existentes
  quedan en `null` (nadie «los creó» para esta regla). Sirve para «Coordinación ve el suyo y los que
  creó» (CA-32).
- `componentes.deleted_at` (`softDeletes`). Reversible (`dropConstrainedForeignId`, `dropSoftDeletes`).
  No toca datos ni índices.
- Sin otra migración: `nodo_id` ya es nullable en todas las tablas.

### D2. Quién puede qué (`ComponentePolicy`, siempre en la política)

| Método | Regla | Lo usa |
|---|---|---|
| `viewAny` | sin cambio: `puedeGestionarEn` | la pantalla |
| `create` | `puedeGestionarEn(dependencia actual)` (Coordinación, Administración y superadministrador; antes solo superadministrador) | «Nuevo componente» |
| `update` | `puedeGestionarEn` **y** el componente es donde está parado (`ContextoDependencia::componenteId()`) | «Reglas y nodos» |
| `administrar` (nuevo) | `es_superadmin` y misma dependencia | «Nombre y módulos», «Activar/Desactivar» |
| `delete` (nuevo) | `administrar` y el componente está inactivo | «Eliminar» |

- «Reglas y nodos» solo en el componente donde se está parado: los nodos se guardan con el trait
  `DelComponente`, que da 403 si el nodo es de otro componente. Así no hace falta cambiar de contexto
  al guardar (el cambio temporal del arreglo CA-02 queda solo para **crear**). Quien quiera ajustar
  las reglas de otro componente lo elige en el menú (D-10: son de la Coordinación de ese componente).
- Cada acción de Filament lleva su `->authorize(...)` (regla del proyecto fuera de un panel).
- **Guardar:** `guardar()` ya solo acepta `modulos` si hay permiso; ahora lo acepta también al
  **crear** para quien puede crear (D-2), y al **editar** solo si `administrar`.

### D3. La pantalla (`app/Livewire/Turnos/Componentes.php`)

- **Consulta:** sin `ComponenteScope`. Superadministrador y Administración: todos los de la
  dependencia. Coordinación: `(id = el suyo) OR (creado_por = yo)`, agrupado en un solo `where`.
  `DependenciaScope` y `SoftDeletes` se quedan.
- **Conteos** (`nodos_count`, `colaboradores_count`): `withCount` con `withoutGlobalScope(ComponenteScope::class)`
  dentro de cada relación; sin eso darían 0 en los demás componentes. Columnas nuevas: estado
  (con «Inactivo» visible) y módulos (insignias). El filtro «Activo» queda **sin valor por defecto**.
- **Ver la fila no abre nada (CA-33):** la tabla solo trae nombre, nodos, módulos, estado y cantidades;
  los datos siguen detrás de `ComponenteScope` y `DelComponente`. Se prueba con la dirección directa.
- **Acciones de fila:** «Reglas y nodos» (el `EditAction` de hoy, sin nombre, módulos ni «activo»),
  «Nombre y módulos» (formulario corto), «Desactivar» / «Activar» (una acción según el estado) y
  «Eliminar» (D5). Las tres últimas, `visible` y `authorize` solo para el superadministrador.
- **Crear:** el formulario junta lo corto (nombre, módulos) y lo de reglas y nodos. La confirmación
  dice «Componente «X» creado.» (CA-34), y la lista se refresca sola (Livewire; el selector del
  menú se actualiza al abrir la siguiente página: está fuera de Livewire y CA-34 solo pide la lista).
- **Auditoría:** `ComponenteGuardado` sigue para crear, editar nombre/módulos y reglas. Dos casos
  nuevos en `AccionAuditoria`: `ComponenteEstado` («Activó o desactivó un componente») y
  `ComponenteEliminado` («Eliminó un componente»).
- **Auditoría de módulos (CA-20, decisión 6 de Edwar):** no complica, porque no hace falta leer nada
  «antes de que Filament guarde». Después de `save()`, Laravel conserva el valor anterior de lo que
  cambió (`$record->wasChanged('modulos')` y `$record->getPrevious()['modulos']`, ya existe en Laravel 12,
  llega como JSON). Una función privada `Componentes::cambioDeModulos(Componente $c): array` compara
  esa lista con la nueva con `array_diff` en los dos sentidos y devuelve los encendidos y los apagados
  (sin importar el orden). Si ambos van vacíos, **no dice nada** (guardar sin tocar módulos, o solo
  reordenarlos, queda como hoy). Si hay cambio, el texto sale en la **descripción**, con los nombres
  de `Componente::MODULOS[$k][0]` (y la clave si un módulo ya no existe): «Actualizó el componente X.
  Encendió: Turnos, Derivaciones. Apagó: Seguridad CCTV.». La pantalla de auditoría ya muestra la
  descripción, así que no se toca. `datos['cambios']` se conserva tal cual (una prueba existente lo
  usa). Se llama desde el `after()` de «Nombre y módulos» y también de «Nuevo componente» (al crear,
  todo lo marcado es «Encendió»), con la misma función. Solo «Nombre y módulos» cambia módulos al
  editar; «Reglas y nodos» no los acepta (D2), así que ahí nunca aparece. `NECESITAN_TURNOS` (D6) solo
  avisa: no enciende ni apaga nada, no interviene. La confirmación de CLI-10 envuelve el mismo
  guardado, así que la auditoría se escribe igual tras «Sí» y no se escribe con «Cancelar».
- **Texto vacío** de la tabla: ya no dice que los crea el superadministrador.

### D4. Nodos opcionales (§4)

**Una sola pregunta:** `Componente::usaNodos(): bool` (existe al menos un nodo activo). Es la misma
idea de `IdentificadorColaborador` (`->nodos()->activos()->exists()`), puesta en un método.

| Dónde | Hoy | Cambia |
|---|---|---|
| `Derivacion::reglas` (alta y corrección) | `required` + `exists` activo | `required` solo si `usaNodos()`; si no, `nullable` |
| `Admin\Turnos\DerivacionController::contingencia` | `required` | igual; sin nodos, `nodo_id` queda `null` |
| `Publico\DerivacionController` (atender) | `required` + `exists` activo | igual; guarda `null` |
| `Publico\SupervisionController` | `required` + `exists` (sin activo) | `required` solo si `usaNodos()`; el `exists` **no cambia** (CA-19) |
| `Publico\SeguridadCctvController` | `nodosActivos` / `nodoElegido` | con cero nodos activos no manda `nodos` y `nodoElegido` devuelve `null`; con al menos uno, igual |
| `GuardarColaboradorRequest` + `_formulario` de personas | nodo habitual `required` | `required` solo si el componente de la persona `usaNodos()` (no está en §4, pero sin esto no se registra gente en un componente sin nodos; ver pregunta 4) |
| `CargaMasivaCasosController`, `CargaMasivaColaboradoresController` | el nodo debe ser del componente | la celda de nodo puede ir vacía si el componente de esa fila no usa nodos |

- **Vistas:** `publico/derivacion`, `publico/supervision`, `admin/turnos/derivaciones/{edit,show}`,
  `admin/turnos/colaboradores/_formulario` y `admin/seguridad-cctv/_campos`: el campo y su asterisco
  salen solo si `usaNodos()`. Hoy las vistas pintan `$componente->nodos`, que ya viene de las
  consultas; se usa el mismo objeto, sin consultas nuevas por fila.
- **Sin pistas falsas:** una persona con un nodo habitual **inactivo** sigue contando como «sin
  nodo» (así ya lo trata CCTV).
- **«Sin nodo» (CA-18):** ya sale en CCTV y en la analítica. Falta en listas, fichas y Excel de
  Derivaciones y Supervisión: `?? 'Sin nodo'` donde se muestra el nodo. Un caso de derivación
  **abierto** sigue en blanco (aún no tiene nodo: el Excel ya lo hace así). **El Excel de Nómina de
  turnos no se toca.**
- **Formulario del componente:** el Repeater de nodos abre con `defaultItems(0)`. Se cierra la puerta
  trasera: `Repeater::deletable(false)` solo esconde el botón, y `saveToRelationship` **borra** todo
  nodo que falte en la petición (Filament, `Repeater.php`, línea 1062). Por eso `Nodo` rechaza
  `deleting` (los nodos no se borran, solo se desactivan; una marca perdería su nodo). Una fila **nueva**
  (clave `record-…` ausente) sí se puede quitar antes de guardar: `deleteAction` visible solo
  para esas filas.
- **Enlaces de carga sin cédula** piden «Nodo 1 a 6» fijo y no dicen de qué componente son hasta la
  entrega 3: **no cambian en la 1**. Documentos solo está en Calle, que tiene nodos.

### D5. Eliminar (CA-30)

- **`SoftDeletes` en `componentes`**, no borrado físico. Motivo: la auditoría de su creación ya lo
  referencia (FK sin `onDelete`) y el borrado físico además arrastraría en silencio, por cascada,
  `nodos`, `enlaces_turno`, `tipos_turno` y `puntos_criticos`. Excepción a la regla de CLAUDE.md
  («nada se borra») que se documenta: hoy están las derivaciones; se agrega «componentes creados por
  error, vacíos y desactivados», y se anota en `domain.md`.
- **Se libera el nombre:** al eliminar, `slug` pasa a `{slug}-eliminado-{id}` (el índice
  `unique(dependencia_id, slug)` ignora `deleted_at`), para poder crear otro con ese nombre.
- **Orden de las tres condiciones (D-11):** 1) inactivo (si está activo, la acción ni aparece y
  `delete` lo niega); 2) vacío; 3) confirmación con el nombre escrito y un motivo.
- **«Vacío»:** `Componente::registrosPropios(): array` (tabla, texto para la pantalla, cantidad).
  Cuenta con `DB::table($t)->where($col, $id)->count()`: sin scopes y contando lo ya eliminado por
  `SoftDeletes`. Tablas con llave foránea a `componentes` (revisadas en las migraciones):
  `dependencia_usuario` (usuarios asignados), `colaboradores`, `enlaces_turno`, `marcaciones`,
  `novedades_turno`, `derivaciones`, `tipos_turno`, `puntos_criticos`, `supervisiones`, `casos_cctv`,
  `usuarios_hc` (también `componente_registro_id`) y las tablas de Usuarios HC, Ingresos y egresos y
  cierres que tengan `componente_id`. **Se excluyen `nodos` (se van con él) y `auditorias`.**
- **Que no se escape una tabla nueva:** una prueba recorre `Schema::getTableListing()` y
  `Schema::getForeignKeys()`, y falla si una tabla con llave a `componentes` no está en la lista ni en
  las dos excluidas. Quien agregue una tabla con componente en el futuro verá el fallo.
- **PA-10 contra D-11 (contradicción resuelta):** PA-10 pedía contar la auditoría «salvo la de su
  creación»; D-11, posterior, exige desactivar antes, y desactivar **ya deja** auditoría
  (`ComponenteEstado`). Contarla haría imposible eliminar. **Manda D-11: la auditoría no cuenta.**
  **D-11 y D-12 están confirmadas por Edwar (v0.7): CA-30 y CA-35 van en firme, sin pregunta.**
- **Auditoría del eliminado:** normal, como las demás: `Auditor::registrar(ComponenteEliminado, $componente, "Eliminó el componente X", ['motivo' => …])`, con el componente como auditable. `AuditoriaController` solo filtra por componente a Coordinación; Administración y el superadministrador ven todo, y con `SoftDeletes` la fila del componente sigue existiendo.
- La auditoría vieja de un eliminado sigue con su `componente_id`; al mostrar «auditable» de una
  fila cuyo componente está eliminado devuelve `null` (`SoftDeletes`). La vista de auditoría ya
  tolera auditables que no existen; se comprueba en CLI-09.

### D6. Aviso de módulos que necesitan Turnos (CA-04)

`Componente::NECESITAN_TURNOS = ['derivaciones', 'seguridad_cctv', 'supervisiones']` (dato del
módulo, junto a `MODULOS`). En el formulario de módulos, un texto bajo la lista, visible cuando está
marcado alguno y no `turnos` (`live()` en el `CheckboxList`): «Sin Turnos, las personas de campo no
podrán atender desde su enlace: tienen que estar en turno.» Deja guardar (PA-01).

### D7. Confirmación «¿Estás seguro…?» (D-12, CA-35)

- **Desactivar y eliminar un componente:** `->requiresConfirmation()` con encabezado, una línea de
  qué pasa («Sus usuarios dejarán de entrar a él. No se borra nada.») y botones «Sí, desactivar» /
  «Cancelar». Ya se usa así en `Usuarios.php`, `Sedes.php` y `Cierres.php`. Activar no pregunta. En
  eliminar, el formulario (nombre y motivo) hace de confirmación; se le pone el mismo encabezado.
- **Apagar un módulo y desactivar o quitar un nodo** ocurren **dentro de un formulario**. Filament 5
  (v5.10.3) permite montar una acción encima de otra: `mountAction()` deja la acción de abajo en la
  pila, y `halt()` detiene el guardado de la de abajo; `cancelParentActions` decide si «Cancelar»
  cierra solo la pregunta o también el formulario (por defecto, la pregunta). **Camino elegido:** al
  enviar «Nombre y módulos» o «Reglas y nodos», una función compara lo enviado con lo guardado; si
  apaga un módulo o desactiva un nodo y no viene confirmado, monta «Confirmar cambios» con la lista
  de lo que se apaga y detiene el guardado; «Sí» guarda y «Cancelar» vuelve al formulario sin
  cambiar nada. Pregunta una sola vez por envío, aunque se apaguen varias cosas, y **solo si se
  apaga algo** (encender no pregunta).
- **Riesgo técnico:** no lo he podido probar. CLI-10 empieza con una prueba mínima de esa pila
  con `Livewire::test`. **Alternativa si no funciona:** una segunda ventana por reemplazo
  (`replaceMountedAction`) con los datos en los argumentos; o, la más simple, pedir la confirmación
  con una casilla obligatoria «Entiendo que se apagará…» que aparece en el propio formulario solo
  cuando se apaga algo (`live()`), sin ventanas apiladas. Sigue siendo «¿Estás seguro…?», con «Sí» y
  «Cancelar» como botones de la ventana; la casilla solo sirve de respaldo si la pila falla.

## Cómo se prueba cada CA

Pruebas nuevas en `tests/Feature/ComponentesLibres/` (`AdministrarComponentesTest`,
`NodosOpcionalesTest` (base, CLI-04), `NodosDerivacionesTest`, `NodosSupervisionTest`, `NodosCctvTest`,
`NodosPersonasTest` y `EliminarComponenteTest`), con nombres `test_doc37_caNN_…`. `Livewire::test` no
pasa por middlewares: la dependencia y el componente se ponen a mano (lección de CLAUDE.md).

| CA | Cómo |
|---|---|
| CA-01 | Superadministrador y Coordinación (parados en Calle) crean con solo el nombre; el contexto sigue en Calle; el nuevo está en `componentesAsignablesEn` y en el selector de las vistas del menú; Edición y Lectura: `assertActionHidden` y `callAction` rechazado |
| CA-02 | Con módulos y nodos guarda todo; con un nodo que falla no queda el componente y el nombre sigue libre. Las dos pruebas ya vienen con la v2.4; aquí se ajustan por CA-32/34 |
| CA-03 | Las opciones de «Módulos» son exactamente `array_keys(Componente::MODULOS)`; un componente existente tiene apagado un módulo que no tiene en `modulos` (`tieneModulo` falso). **Documentos en un segundo componente sigue bloqueado por RN-51 hasta la entrega 4**: la prueba lo declara así (el mensaje «Documentos ya es de…» se mantiene) |
| CA-04 | Con `derivaciones`, `supervisiones` o `seguridad_cctv` sin `turnos` el aviso está en la pantalla (`assertSee`) y guarda; con `turnos` el aviso no aparece |
| CA-05 | El superadministrador apaga `turnos` en un componente: la ruta da 403 «No tienes permiso»; lo enciende: los datos siguen ahí (mismo conteo) |
| CA-18 | Por módulo, en un componente sin nodos activos: alta y atención de derivación (pública y contingencia), supervisión y atención de CCTV por la vía pública, sin `nodo_id` y con 200 o redirección correcta; listas, fichas y Excel dicen «Sin nodo» |
| CA-19 | Los mismos envíos en un componente con un nodo activo dan el error «nodo» de siempre; un nodo inactivo sigue siendo válido en Supervisión pública (como hoy) |
| CA-21 | Coordinación crea con módulos (`turnos`, `derivaciones`); intentar `documentos` con Documentos ya en Calle da el mensaje de RN-51 (solo hasta la entrega 4); Edición y Lectura, rechazados |
| CA-28 | Coordinación: `assertActionHidden` y `callAction` rechazado en «Nombre y módulos», «Activar/Desactivar» y «Eliminar»; con la petición armada a mano, el servidor responde 403. Superadministrador: las tres funcionan |
| CA-29 | Desactivar saca el componente del selector y de `componentesAsignablesEn`; un usuario suyo entra sin componente (como hoy, CA-15); activar lo devuelve y sus nodos y datos siguen |
| CA-30 | Activo no muestra «Eliminar»; con un registro de cada tabla (una prueba por cada una) se niega y el mensaje dice cuál; vacío + nombre y motivo lo elimina (`SoftDeletes`), libera el nombre y deja la auditoría con el motivo; la prueba de llaves foráneas |
| CA-31 | Coordinación crea y su `componenteId()` no cambia; no ve los datos del nuevo; Administración se lo asigna en Usuarios y entonces sí entra |
| CA-32 | Superadministrador y Administración, parados en Calle, ven activos e inactivos de la dependencia (no de otra); Coordinación ve el suyo y los que creó, no los de otro; sin filtro «Activo» al abrir |
| CA-33 | Con la fila de otro componente a la vista, la dirección directa de un colaborador, un caso o un turno suyo da 404 |
| CA-34 | Al crear, la notificación dice «Componente «X» creado.» y `assertCanSeeTableRecords([$nuevo])` sin recargar |
| CA-20 | Superadministrador, en «Nombre y módulos», enciende `derivaciones` y apaga `turnos`: la auditoría `ComponenteGuardado` dice «Encendió: Derivaciones» y «Apagó: Turnos» con los nombres legibles. Guarda otra vez sin tocar módulos, y guarda solo con otro orden: la descripción es la de siempre, sin «Encendió» ni «Apagó». Al crear con módulos, dice «Encendió: …». «Reglas y nodos» nunca los menciona |
| CA-35 | Las cuatro acciones (desactivar, eliminar, apagar módulo, desactivar o quitar nodo): sin confirmar no cambia nada, con «Sí» lo hace, «Cancelar» deja igual; activar y encender no preguntan; los textos «¿Estás seguro…?», «Sí, …» y «Cancelar» |

**Pruebas que ya existen y cambian** (porque cambia la regla, no por error):

| Prueba | Qué cambia |
|---|---|
| `AccesoPorComponenteComponentesTest::test_doc25_ca10_solo_el_superadministrador_crea_componentes` | Ya no es «solo el superadministrador»: Coordinación crea; Edición y Lectura no. Se renombra a `…ca10_crean_el_superadministrador_y_coordinacion` |
| `…::test_doc25_ca10_el_superadministrador_cambia_los_modulos…` | `EditAction` pasa a la acción «Nombre y módulos»; `datos['cambios']` sigue conteniendo `modulos` (se conserva a propósito por CA-20) |
| `…::test_doc25_ca10_administracion_y_coordinacion_editan_lo_suyo_sin_tocar_los_modulos` | «Reglas y nodos»; ya no hay campo de módulos ahí |
| `…::test_doc25_ca10_el_campo_modulos_solo_lo_ve_el_superadministrador` | Pasa a «Nombre y módulos solo para el superadministrador» (la acción, no el campo) |
| `…::test_doc25_ca10_coordinacion_solo_ve_su_componente` | Ahora ve el suyo y los que creó |
| `…::test_doc25_ca11_documentos_no_se_enciende_en_un_segundo_componente`, `…encender_un_modulo_desde_el_panel…`, `…el_nombre_no_se_repite…` | Cambian de acción: `EditAction` a «Nombre y módulos». La regla RN-51 **sigue** |
| `AccesoPorComponenteComponentesTest`: las dos pruebas del arreglo CA-02 (nodos al crear y fallo de un nodo), que llegan con la v2.4 | `assertCanNotSeeTableRecords([$nuevo])` pasa a `assertCanSeeTableRecords` (CA-32/34) y el mensaje de éxito es el nuevo; el resto queda igual |
| `Turnos/AdminComponentesTest` (`test_editar_no_borra…`, `test_editar_nodos_desactivar…`, `test_coordinacion_entra_y_edicion_no`, `…crear…`) | `EditAction` a «Reglas y nodos»; crear con Coordinación; el Repeater ya no abre con un nodo |
| `Turnos/CierreSinSalidaTest` (líneas 250-275) | `EditAction` a «Reglas y nodos» |
| `UsuariosHc/ModuloUsuariosHcTest::test_doc26_ca35…` (línea 81) | El superadministrador enciende con «Nombre y módulos» |
| `AislamientoPorComponenteTest` | Probablemente no cambia (no usa la pantalla); si hay una afirmación sobre la lista, se ajusta en QA |

**Textos que se revisan:** `RolDependencia::descripcion` (Coordinación: «crea componentes y ajusta las
reglas del suyo»; Administración: «lista todos los componentes»), estado vacío de la tabla, manual
(`resources/views/manual/_contenido.blade.php`, desde la línea 450: «Componentes y nodos»).

## Riesgos

| R | Riesgo | Qué se hace |
|---|---|---|
| R1 | MySQL deja pasar menos que SQLite: el `where (id = ? OR creado_por = ?)` agrupado, los `withCount` con subconsulta sin scope y `SoftDeletes` en `Componente` | CLI-18 corre las pruebas `doc37` y las de componentes contra MySQL (`DB_CONNECTION=mysql DB_DATABASE=documenta_pruebas_mysql DB_URL= php artisan test --filter=doc37`). Sin `GROUP BY` ni JSON nuevos en consultas; `modulos` sigue en memoria |
| R2 | Un componente eliminado con `SoftDeletes` desaparece de todas las consultas normales; algo que lo muestre por `auditable` o por relación podría fallar | Solo se puede eliminar uno vacío (sin datos que lo apunten), y las vistas de auditoría ya manejan auditables inexistentes. CLI-09 lo prueba |
| R3 | `Nodo::deleting` rechazado rompe una prueba o seeder que borre nodos | Se busca `->delete()` sobre nodos en `app`, `database` y `tests` antes de cerrar CLI-04 |
| R4 | El cambio de contexto temporal al crear (arreglo CA-02 de la v2.4) deja al usuario en otro componente si algo falla antes de `after()` | El parche corre dentro de una transacción; se prueba que, con el fallo de un nodo, el contexto vuelve al de antes |
| R5 | Una petición armada a mano salta lo que la pantalla esconde | Todo se decide en la política y en `guardar()`, nunca solo en la vista (CA-28 tiene su prueba) |
| R6 | **Mezcla de ramas:** `develop` no contiene `eduDev`, y `eduDev` no tiene lo último de CCTV (`ReporteController`, `CasoPolicy`/`CasoCctvPolicy`, CHANGELOG) | Esta entrega toca los mismos archivos de CCTV que esa rama (`SeguridadCctvController`, vistas y su CHANGELOG): se espera ese merge antes de CLI-13, o se resuelven los conflictos a mano. CLI-13 se hace la última de los módulos |
| R7 | El selector «Componente» del menú está fuera de Livewire: el nuevo aparece al abrir la siguiente página | Es lo esperado (CA-34 solo pide la lista); se dice en el manual |
| R8 | La entrega no puede arrancar sin el arreglo CA-02 en `eduDev` (requisito previo): sin él, crear con nodos estando en otro componente da 403 y lo deja a medias | CLI-01 es solo la comprobación de que `eduDev` ya tiene `main` con la v2.4 |

## Documentación (CLI-16)

- `documentacion/docs/context/domain.md`: **RN-29** (el nodo se pide solo si el componente tiene nodos
  activos; vale para supervisión y para atender un caso de CCTV, RN-67), **RN-49** (un módulo nuevo
  llega apagado y apagarlo no borra; Coordinación marca los módulos al crear; después lo cambia solo
  el superadministrador; activar, desactivar, editar y eliminar, solo el superadministrador; el registro de auditoría dice qué módulos se encendieron y cuáles se apagaron) y
  **RN-72** (nodos opcionales), más la fila de la tabla de la línea 737 y la excepción de «eliminar un
  componente vacío». **RN-51 y RN-08/12 no se tocan** (son de las entregas 3 y 4).
  De **RN-01** se adelanta solo la nota de la lista de componentes (Edwar, 2026-12-17); el resto, en la 3 y 4.
- Manual: «Componentes y nodos» (quién crea, qué ve cada rol, activar, desactivar, eliminar, nodos
  opcionales, el aviso de Turnos y las preguntas «¿Estás seguro?»).
- `CHANGELOG.md`, sección «Sin publicar», con viñetas cortas.
- `documentacion/README.md`: estado de DOC-37 («entrega 1 construida»).

## Decisiones de Edwar (2026-12-15)

Las siete preguntas del plan quedaron resueltas así (la 6 cambió). Texto completo en
[tasks.md](tasks.md), sección «Decisiones tomadas».

| P | Decisión | Quién |
|---|---|---|
| 1 | Eliminar usa `SoftDeletes` y libera el nombre; excepción documentada a «nada se borra» | Edwar, 2026-12-15 |
| 2 | «Reglas y nodos» solo en el componente donde se está parado | Edwar, 2026-12-15 |
| 3 | Los componentes viejos no tienen «quién los creó»; Coordinación ve el suyo y los que cree | Edwar, 2026-12-15 |
| 4 | El nodo habitual de la persona de campo tampoco es obligatorio sin nodos (CLI-14) | Edwar, 2026-12-15 |
| 5 | Crean componentes Coordinación, Administración y superadministrador | Edwar, 2026-12-15 |
| 6 | **Cambió:** CA-20 entra en la entrega 1 (ver D3), en vez de esperar a la 2 | Edwar, 2026-12-15 |
| 7 | CA-03 y CA-21 se cubren salvo Documentos en un segundo componente (RN-51, hasta la entrega 4) | Edwar, 2026-12-15 |
