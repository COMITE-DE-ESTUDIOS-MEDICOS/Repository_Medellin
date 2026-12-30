# Tareas: Componentes libres, entrega 1 (DOC-37)

> **Estado: Aprobado (Edwar, 2026-12-15).** Spec v0.7 aprobada (2026-12-15); D-11 y D-12 confirmadas (CA-30 y CA-35 en firme). Plan: [plan.md](plan.md).
> **La construcción espera a que `eduDev` tenga `main` con la v2.4** (arreglo de CA-02, requisito previo). Hasta entonces, todas las tareas siguen «Pendiente».

Prefijo `CLI`. Pruebas en `tests/Feature/ComponentesLibres/`, con nombres `test_doc37_caNN_…`. Una tarea
a la vez, cada una con la suite completa pasando (`php artisan test`). Edwar trabaja en `eduDev`;
los agentes **backend**, **frontend** y **qa** hacen cada tarea y ninguno hace commit.
«Frontend (Filament)» incluye la lógica de esa pantalla y su prueba.

**CA de esta entrega:** CA-01 a CA-05, CA-18 a CA-21 y CA-28 a CA-35. **CA-20 entra en la entrega 1**
por decisión de Edwar (pregunta 6); va en CLI-06.

## Tareas

| Tarea | Qué | CA | Quién | Estado |
|---|---|---|---|---|
| CLI-01 | **Requisito previo, no se construye.** Comprobar que `eduDev` ya tiene `main` con la v2.4 (arreglo de crear con nodo y sus dos pruebas `test_doc25_ca10_…`): crear un componente con nodos estando en otro funciona y, si un nodo falla, no queda nada. Si no está, la entrega no arranca. No se aplica el stash | CA-02 | Edwar | Requisito |
| CLI-02 | **Migración y modelo.** `2026_12_16_000001_componentes_creado_por_y_borrado` (`creado_por` nullable con `nullOnDelete`; `deleted_at`; reversible, con prueba de subir y bajar). `Componente`: `SoftDeletes`, `creadoPor()`, se guarda `creado_por` al crear (en `guardar`). `AccionAuditoria`: `ComponenteEstado` y `ComponenteEliminado`, con etiqueta. `->whereNull('deleted_at')` en el `exists` de `GuardarColaboradorRequest` (la de enlaces de turno ya filtra `activo`). Archivos: la migración, `app/Models/Componente.php`, `app/Enums/AccionAuditoria.php`, `app/Http/Requests/GuardarColaboradorRequest.php` | Base de CA-30 y CA-32 | Backend | Hecha (2026-12-16) |
| CLI-03 | **Política.** `ComponentePolicy`: `create` = `puedeGestionarEn`; `update` = gestionar **y** el componente donde está parado; `administrar` y `delete` (solo `es_superadmin`; `delete` además inactivo). Pruebas por rol (superadministrador, Administración, Coordinación, Edición, Lectura). Archivos: `app/Policies/ComponentePolicy.php`, `tests/Feature/ComponentesLibres/AdministrarComponentesTest.php` | CA-01 y CA-21 (permiso), CA-28, CA-31 | Backend | Hecha (2026-12-16) |
| CLI-04 | **Base de los nodos opcionales.** `Componente::usaNodos()` (hay un nodo activo) y `Nodo::deleting` que impide borrar (los nodos se desactivan). Buscar antes cualquier `->delete()` sobre nodos en `app`, `database` y `tests`. Prueba: una petición armada a mano de la pantalla que omita un nodo existente no lo borra. Archivos: `app/Models/Componente.php`, `app/Models/Nodo.php`, `tests/Feature/ComponentesLibres/NodosOpcionalesTest.php` | Base de CA-18, CA-19 | Backend | Hecha (2026-12-17) |
| CLI-05 | **La lista con todos los componentes.** Consulta sin `ComponenteScope`: superadministrador y Administración, todos; Coordinación, el suyo y `creado_por = yo` (agrupado). `withCount` de nodos y personas sin `ComponenteScope`; columnas de estado y módulos; quitar el valor por defecto del filtro «Activo»; texto de estado vacío nuevo. La fila no abre datos. Archivo: `app/Livewire/Turnos/Componentes.php` | CA-32, CA-33, CA-34 (la lista) | Frontend (Filament) | Hecha (2026-12-17) |
| CLI-06 | **Acciones separadas.** «Reglas y nodos» (Coordinación; solo en el componente donde se está parado, con mensaje de ayuda si no), «Nombre y módulos» y «Desactivar» / «Activar» (solo superadministrador, desde cualquier componente), cada una con `visible` y `authorize`. «Nuevo componente» usa la política nueva y guarda `modulos` también al crear; `guardar()` guarda `modulos` al editar solo con `administrar`. Confirmación de crear: «Componente «X» creado.». Desactivar con `requiresConfirmation` («¿Estás seguro de desactivar el componente «X»?», «Sí, desactivar», «Cancelar»). Auditoría `ComponenteEstado`. **De qa (CLI-03):** en «Reglas y nodos», `guardar()` también descarta `nombre` y `activo` de una petición armada a mano si no hay `administrar` (hoy Coordinación puede cambiarlos con «Editar»), con su prueba; y la prueba de CA-21 comprueba los módulos guardados al crear. **CA-20:** función privada `cambioDeModulos()` en `Componentes.php` (compara `getPrevious()['modulos']` con los módulos nuevos tras guardar, con `array_diff` en ambos sentidos); el `after()` de «Nombre y módulos» y el de «Nuevo componente» agregan a la descripción «Encendió: …» y «Apagó: …» con los nombres de `Componente::MODULOS`, y nada si no cambió ninguno; `datos['cambios']` se conserva. Ajusta las dos pruebas del arreglo CA-02 que traen la v2.4 (`assertCanNotSeeTableRecords([$nuevo])` pasa a `assertCanSeeTableRecords`; mensaje nuevo) y las pruebas que usan `EditAction` (ver plan: `AccesoPorComponenteComponentesTest`, `AdminComponentesTest`, `CierreSinSalidaTest`, `ModuloUsuariosHcTest`) y la tabla de CA-01, 03, 05, 20, 21, 28, 29, 31, 34. Archivos: `Componentes.php`, esas cuatro pruebas, `AdministrarComponentesTest.php` | CA-01, CA-03, CA-05, CA-20, CA-21, CA-28, CA-29, CA-31, CA-34 | Frontend (Filament) | Hecha (2026-12-28) |
| CLI-07 | **Nodos opcionales en el formulario y aviso de Turnos.** El Repeater de nodos con `defaultItems(0)`; «quitar» visible solo en filas nuevas (no guardadas), con confirmación; `Componente::NECESITAN_TURNOS` y el aviso en «Módulos» (`live()`), que deja guardar. Archivos: `Componentes.php`, `app/Models/Componente.php` | CA-02 (nodos), CA-04 | Frontend (Filament) | Hecha (2026-12-29). Pruebas en `FormularioDeNodosYTurnosTest`. La confirmación al desactivar un nodo guardado es de CLI-10 |
| CLI-08 | **«Vacío» para eliminar.** `Componente::registrosPropios()`: por cada tabla con llave a `componentes` (menos `nodos` y `auditorias`), la cantidad con `DB::table`, sin scopes y contando lo eliminado con `SoftDeletes`; `dependencia_usuario` cuenta como «usuarios asignados»; `usuarios_hc` cuenta `componente_registro_id` además de `componente_id`. Prueba que recorre `Schema::getTableListing()` y `Schema::getForeignKeys()` y falla si aparece una tabla con llave a `componentes` que no esté en la lista ni en las dos excluidas. Una prueba por tabla (un registro la hace no vacía). Archivos: `Componente.php`, `tests/Feature/ComponentesLibres/EliminarComponenteTest.php` | CA-30 (vacío) | Backend | Pendiente |
| CLI-09 | **Acción «Eliminar».** Solo superadministrador y solo con el componente inactivo; si no está vacío, avisa qué tiene (usa `registrosPropios()`) y no elimina; pide escribir el nombre y un motivo; libera el `slug` (`{slug}-eliminado-{id}`) y hace `delete()`; auditoría `ComponenteEliminado` normal, con el componente como auditable, el nombre y el motivo. Comprueba que auditoría y selector toleran el eliminado. Archivo: `Componentes.php`, `EliminarComponenteTest.php` | CA-30 | Frontend (Filament) | Pendiente |
| CLI-10 | **Confirmaciones al apagar.** Primero una prueba mínima de si Filament 5 deja montar una acción de confirmación encima del formulario (`mountAction` + `halt`); si funciona, «Confirmar cambios» al apagar un módulo o desactivar un nodo (solo si se apaga algo; «Sí» guarda, «Cancelar» vuelve sin cambios); si no, la alternativa del plan (D7). Una prueba por acción: desactivar, eliminar, apagar módulo, desactivar nodo; encender y activar no preguntan. Archivos: `Componentes.php`, `AdministrarComponentesTest.php` | CA-35 | Frontend (Filament) | Pendiente |
| CLI-11 | **Derivaciones sin nodo.** Nodo obligatorio solo si `usaNodos()` en `Derivacion::reglas`, `Publico\DerivacionController` (atender y la persona de campo), `Admin\Turnos\DerivacionController::contingencia` y la edición; guardar `null`. Vistas: `publico/derivacion` y `admin/turnos/derivaciones/{edit,show}` (campo y asterisco condicionales). Pruebas: sin nodos se crea y atiende; con nodos, como hoy. Archivos: esos controladores y vistas, `app/Models/Derivacion.php`, `tests/Feature/ComponentesLibres/NodosDerivacionesTest.php` | CA-18, CA-19 | Backend | Hecha (2026-12-17) |
| CLI-12 | **Supervisión sin nodo.** `Publico\SupervisionController`: `nodo_id` obligatorio solo si `usaNodos()`; el `exists` no cambia; `$datos['nodo_id'] ?? null`. Vista `publico/supervision`. Prueba con y sin nodos, y con un nodo inactivo aceptado como hoy. Archivos: ese controlador, esa vista, `tests/Feature/ComponentesLibres/NodosSupervisionTest.php` | CA-18, CA-19 | Backend | Hecha (2026-12-17) |
| CLI-13 | **CCTV sin nodo.** `Publico\SeguridadCctvController`: con cero nodos activos no manda `nodos` ni exige elegir; `nodoElegido` devuelve `null`; con al menos uno, igual. Ajuste del script de `publico/seguridad-cctv` si exige la lista, y `admin/seguridad-cctv/_campos` si hace falta. Hacerla después de traer lo último de CCTV (plan, R6). Archivos: ese controlador, esas vistas, `tests/Feature/ComponentesLibres/NodosCctvTest.php` | CA-18, CA-19 | Backend | Hecha (2026-12-17) |
| CLI-14 | **Personas de campo sin nodo.** `GuardarColaboradorRequest`: nodo habitual obligatorio solo si el componente `usaNodos()`; `admin/turnos/colaboradores/_formulario` (el select filtrado por componente en el navegador: si el componente no tiene nodos activos, no es `required`); cargas masivas de personas y de casos: celda de nodo vacía válida si el componente de la fila no usa nodos. Archivos: la request, esa vista, `CargaMasivaColaboradoresController`, `CargaMasivaCasosController`, `tests/Feature/ComponentesLibres/NodosPersonasTest.php` | CA-18, CA-19 | Backend | Hecha (2026-12-17) |
| CLI-15 | **«Sin nodo» donde falta.** Listas, fichas y Excel de Derivaciones y Supervisión muestran «Sin nodo» (un caso abierto sigue en blanco); no se toca el Excel de Nómina de turnos. Archivos: `Admin\Turnos\DerivacionController` (exportación y lista), `Admin\Turnos\SupervisionController`, `admin/turnos/derivaciones/{index,show}`, `admin/turnos/supervisiones/index` | CA-18 | Frontend | Pendiente |
| CLI-16 | **Documentación.** `domain.md` (RN-29, RN-49, RN-72, tabla de la línea 737, excepción de eliminar), `CLAUDE.md` (la línea de excepciones de «Nada se borra del negocio» suma «los componentes creados por error: vacíos y desactivados, que se eliminan con `SoftDeletes`»), manual («Componentes y nodos», desde la línea 450 de `_contenido.blade.php`), `RolDependencia::descripcion`, `CHANGELOG.md` (con la auditoría de módulos) («Sin publicar») y `documentacion/README.md` (estado de DOC-37). No se toca `spec.md` ni las reglas de las entregas 3 y 4 | Todas (texto) | Frontend (docs) | Hecha (2026-12-29) para lo que se publica. La excepción de eliminar (`domain.md`, `CLAUDE.md`, manual y CHANGELOG) queda para CLI-09, porque la acción aún no existe |
| CLI-17 | **QA.** A `qa` se le pasan la spec y los archivos cambiados, no este informe. Revisa CA-01 a CA-05, CA-18 a CA-21 y CA-28 a CA-35 contra el código, intenta saltarse la pantalla con peticiones armadas a mano (superadministrador contra Coordinación, nodos borrados, módulos en la creación, eliminar un componente activo o con datos), y revisa que Calle no note ningún cambio. No corrige: reporta con pruebas que fallen | Todas | QA | Hecha (2026-12-29) sobre el recorte de Edwar. Corregido: un módulo mal formado daba 500. Sin corregir, ya venían de antes y solo salen con una petición armada a mano, sin tocar datos ajenos: `nodos` enviado como texto da 500, y un nodo de otro componente con clave `record-…` crea uno nuevo en el propio. Por decidir (Edwar): CA-01 dice que el nuevo aparece en el formulario de usuarios, pero Coordinación solo asigna gente a su componente |
| CLI-18 | **Verificación contra MySQL y en Pruebas.** Suite completa y `doc37` contra MySQL (`DB_CONNECTION=mysql DB_DATABASE=documenta_pruebas_mysql DB_URL= php artisan test --filter=doc37`, y las de componentes); migración subida y bajada en MySQL; recorrido en Pruebas (crear con Coordinación y con superadministrador, desactivar, eliminar, componente sin nodos con una derivación y una supervisión, Calle igual que antes) | CA-18, CA-19, CA-30, CA-32 (en MySQL) | Edwar | **Hecha** para lo que se publica (2026-12-30). Suite completa en MariaDB 10.11, el motor de producción ✔ (1.653), y la migración sube y baja ✔ (2026-12-29). Recorrido de Brandon en Pruebas ✔ (2026-12-30): crear con Coordinación y con superadministrador, quitar un nodo sin guardar, aviso de Turnos, desactivar y activar, componente sin nodos (personas de campo, una derivación y una supervisión, sin pedir nodo) y Calle, donde el nodo sigue siendo obligatorio. Eliminar no se recorrió: va en la siguiente versión (CLI-09). Seguridad CCTV sin nodos queda cubierta por sus pruebas automáticas, no por el recorrido |

## Orden y paralelo

```
(v2.4 en eduDev) CLI-01 ─ CLI-02 ─ CLI-03 ─ CLI-05 ─ CLI-06 ─ CLI-07 ─ CLI-10 ─┐
                  │                    └─ CLI-09 ◄─ CLI-08 ───┤
                  └─ CLI-04 ─┬─ CLI-11 ─┐                     ├─ CLI-16 ─ CLI-17 ─ CLI-18
                             ├─ CLI-12 ─┼─ CLI-15 ────────────┤
                             ├─ CLI-14 ─┘                     │
                             └─ CLI-13 (tras lo último de CCTV)┘
```

Con CLI-04 hecha, **CLI-11 a CLI-14 son independientes de la pantalla de componentes** y se pueden
trabajar en paralelo con CLI-05 a CLI-10 (archivos distintos, también entre ellas). CLI-08 solo depende de CLI-02.

**Archivos compartidos:** `Componentes.php` (CLI-05, 06, 07, 09, 10: **en serie, nunca en
paralelo**), `Componente.php` (CLI-02, 04, 07, 08), `NodosOpcionalesTest.php` (solo CLI-04; CLI-11 a 14 usan cada una su archivo de prueba: `NodosDerivacionesTest`, `NodosSupervisionTest`, `NodosCctvTest` y `NodosPersonasTest`) y
`AdministrarComponentesTest.php` (CLI-03, 06, 10). CLI-11 a 14 no comparten archivos entre sí. Los controladores de CCTV (CLI-13) los toca también la rama de CCTV
que no está en `eduDev`: si llega segundo, se acomoda.

## Pruebas por CA

| CA | Tarea | Prueba |
|---|---|---|
| CA-01 | CLI-03, CLI-06 | `test_doc37_ca01_superadministrador_y_coordinacion_crean_un_componente_solo_con_el_nombre` |
| CA-02 | CLI-01 (previo), CLI-06, CLI-07 | Las dos `test_doc25_ca10_…` de la v2.4, ajustadas en CLI-06; más `test_doc37_ca02_crear_con_modulos_y_nodos_guarda_todo` |
| CA-03 | CLI-06 | `test_doc37_ca03_modulos_muestra_todos_los_del_sistema_y_uno_nuevo_esta_apagado` (Documentos en un segundo componente sigue bloqueado hasta la entrega 4) |
| CA-04 | CLI-07 | `test_doc37_ca04_sin_turnos_avisa_y_deja_guardar` |
| CA-05 | CLI-06 | `test_doc37_ca05_apagar_un_modulo_da_403_y_encenderlo_conserva_los_datos` |
| CA-18 | CLI-11 a CLI-15 | `test_doc37_ca18_derivacion_supervision_y_cctv_sin_nodos_no_piden_nodo_y_dicen_sin_nodo` (una por módulo) |
| CA-19 | CLI-11 a CLI-14 | `test_doc37_ca19_con_nodos_activos_el_nodo_sigue_siendo_obligatorio` (una por módulo) |
| CA-20 | CLI-06 | `test_doc37_ca20_la_auditoria_dice_que_modulos_se_encendieron_y_cuales_se_apagaron` (más sin cambio de módulos y solo reorden: sin anuncio) |
| CA-21 | CLI-03, CLI-06 | `test_doc37_ca21_coordinacion_crea_con_modulos_y_edicion_y_lectura_no` |
| CA-28 | CLI-03, CLI-06, CLI-09 | `test_doc37_ca28_solo_el_superadministrador_edita_activa_y_elimina_y_el_servidor_lo_rechaza` |
| CA-29 | CLI-06 | `test_doc37_ca29_desactivar_saca_del_selector_y_de_usuarios_y_activar_lo_devuelve` |
| CA-30 | CLI-08, CLI-09 | `test_doc37_ca30_eliminar_exige_inactivo_vacio_nombre_y_motivo`, `test_doc37_ca30_cada_tabla_con_componente_impide_eliminar` y `test_doc37_ca30_ninguna_tabla_con_llave_a_componentes_queda_sin_contemplar` |
| CA-31 | CLI-03, CLI-06 | `test_doc37_ca31_crear_no_da_acceso_y_asignarlo_en_usuarios_si` |
| CA-32 | CLI-05 | `test_doc37_ca32_la_lista_muestra_todos_a_superadministrador_y_administracion_y_a_coordinacion_los_suyos` |
| CA-33 | CLI-05 | `test_doc37_ca33_ver_la_fila_no_abre_los_datos_de_otro_componente` |
| CA-34 | CLI-05, CLI-06 | `test_doc37_ca34_al_crear_confirma_con_el_nombre_y_aparece_en_la_lista` |
| CA-35 | CLI-06, CLI-09, CLI-10 | `test_doc37_ca35_las_acciones_que_apagan_o_quitan_piden_confirmacion` |

## Solo Edwar

| Qué | Para qué | Cuándo |
|---|---|---|
| Fusionar `feature/cctv-v2.4` a `main` y traer `main` a `eduDev` | Requisito previo (CLI-01) | Antes de CLI-02 |
| ~~Aprobar este plan y contestar las preguntas~~ Hecho (2026-12-15) | Empezar | Hecho |
| Traer lo último de CCTV a `eduDev` | Evitar un choque en CLI-13 | Antes de CLI-13 |
| CLI-18 (MySQL y Pruebas) | Verificar | Antes de fusionar a `develop` |

## Decisiones tomadas (Edwar, 2026-12-15)

| P | Decisión | Quién |
|---|---|---|
| 1 | Eliminar usa **`SoftDeletes`** (el componente queda oculto, no borrado) y libera su nombre. Es una excepción a «nada se borra» (como las derivaciones). Respuesta: **Sí; se documenta en `domain.md`**. | Edwar, 2026-12-15 |
| 2 | **Reglas y nodos solo en el componente donde se está parado** (para cambiar los de otro, se elige en el menú). El superadministrador maneja nombre, módulos y estado desde cualquier componente (D-10, PA-09). Respuesta: **Sí**. | Edwar, 2026-12-15 |
| 3 | Los componentes que ya existen no tienen «quién los creó». Coordinación ve el suyo y los que cree desde ahora; los viejos de otros no. Respuesta: **Sí**. | Edwar, 2026-12-15 |
| 4 | El **nodo habitual de una persona de campo** tampoco será obligatorio en un componente sin nodos (§4 no lo nombra, pero sin eso no se puede registrar gente). Respuesta: **Sí (CLI-14)**. | Edwar, 2026-12-15 |
| 5 | Crear componentes lo hace quien tiene Coordinación en adelante, o sea también **Administración (el coordinador líder)**, porque los roles son acumulativos. Respuesta: **Sí**. | Edwar, 2026-12-15 |
| 6 | **CA-20** (auditar qué módulos se encendieron y apagaron) (la spec no la asignó a una entrega). **Cambió:** entra en la **entrega 1**. La auditoría de «Actualizó el componente» dice qué módulos se encendieron y cuáles se apagaron, comparando antes y después (CLI-06). Edwar: «Si eso complica algo, dime por qué y lo dejamos para la entrega 2»; se revisó y no complica. | Edwar, 2026-12-15 |
| 7 | **CA-03 y CA-21** dicen «incluido Documentos», pero RN-51 sigue bloqueando Documentos en un segundo componente hasta la entrega 4: en la 1 se cubren salvo ese punto. Respuesta: **Sí**. | Edwar, 2026-12-15 |

D-11 y D-12 están confirmadas (v0.7): la contradicción entre PA-10 y D-11 se resolvió a favor de D-11 (la auditoría no cuenta para «vacío») y CA-30 y CA-35 van en firme.
