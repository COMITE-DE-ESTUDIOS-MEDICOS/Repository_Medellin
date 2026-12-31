# Spec: Seguridad CCTV · filtro por quién registró el caso

| | |
|---|---|
| Historia | DOC-40 (provisional) |
| Tipo | Cambio pequeño de comportamiento · agrega un filtro al reporte y a la lista de Seguridad CCTV · **no cambia ninguna regla RN**, no cambia permisos ni datos |
| Estado | **Aprobada por Edwar (2026-12-31)**; en construcción |
| Versión | 0.1 |
| Fuentes | Pedido de Edwar (Dueño de Producto), 2026-12-29: «tener en Seguridad CCTV unos filtros para saber qué usuarios crearon qué casos» |
| Base | DOC-33 v1.4 (§12, filtros del reporte) y v1.0 (§9, lista de casos) |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | — (sin aprobar) |

## Problema

Cada caso de Seguridad CCTV guarda quién lo registró, y el Excel ya trae la columna «Registró»
(`ReporteController.php:238`). Pero no hay forma de **filtrar**: para saber cuántos casos y cuáles
registró una persona hay que bajar todo el Excel y filtrar a mano. Edwar quiere filtrar por esa
persona en el reporte y en la lista.

Debe poder salir a producción hoy, desde una rama aparte de `main`: por eso el cambio es lo más
pequeño posible y **sin migración**.

## Cómo funciona hoy (verificado en el código)

- El caso guarda `creado_por` (la cuenta de quien lo registró): `database/migrations/2026_11_27_000001_crear_casos_cctv.php:38`
  (`foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete()`). La relación
  `creador()` existe en `app/Models/CasoCctv.php:186`.
- **Solo se registra desde la aplicación, con cuenta**: `CasoController::store`
  (`app/Http/Controllers/Admin/SeguridadCctv/CasoController.php:98`, `'creado_por' => $peticion->user()->id`).
  El enlace público (`/c`, `Publico/SeguridadCctvController`) solo **atiende** casos; no crea.
  Por eso un `creado_por` nulo solo ocurre si la cuenta se eliminó después (`nullOnDelete`).
- El reporte tiene `filtros()` (`ReporteController.php:122-143`), `consulta()` (`:149-169`) y
  `filtrosLegibles()` (`:205-220`); las cifras, el Excel y el ZIP comparten esos tres
  (`:58-64`, `:73-74`, `:85-86`). Los scopes de dependencia y componente actúan solos sobre
  `CasoCctv` (`CasoCctv.php:18`, `DelComponente`).
- La lista de casos (`app/Livewire/SeguridadCctv/Casos.php:84-101`) es una tabla de Filament con
  filtros de estado, entidad, comuna, nodo y fechas; no tiene el de quién registró.
- Ver el reporte y la lista: Edición en adelante (`CasoCctvPolicy::viewAny`, `:21-24`). El ZIP:
  Coordinación, Administración o Edición con la casilla (`descargarImagenes`, `:47-50`).

## Comportamiento

### 1. Un filtro nuevo: «Registró»

- En la pantalla **Reporte** se agrega la lista desplegable «Registró», junto a «Nodo». Sirve a
  las cifras de la pantalla, al Excel y al ZIP, igual que los demás filtros (§12 de DOC-33).
- En la **lista de casos** se agrega el mismo filtro, «Registró», con las mismas opciones.
- Sin elegir nada, todo queda como hoy.
- Se combina con los demás filtros (fechas, estado, entidad, comuna, nodo, búsqueda).
- Las cifras y la hoja «Resumen» siguen sin contar los anulados (§10 de DOC-33), aunque se filtre
  por una persona.

### 2. Qué opciones salen

- Solo las **personas que aparecen como quien registró alguno de los casos que quien consulta ya
  puede ver** (su dependencia y su componente). No sale ninguna persona que solo haya registrado
  casos de otro componente, ni una cuenta que nunca registró nada.
- Las opciones se sacan **de los propios casos visibles** (que ya vienen aislados por dependencia y
  componente), nunca de una consulta directa a todos los usuarios.
- Se muestra el **nombre** de la persona, en orden alfabético.
- Se ofrece **todas las personas que registraron**, sin importar el rango de fechas elegido (la
  lista no cambia al mover las fechas; si esa persona no tiene casos en el rango, las cifras dan 0).
- Si existe algún caso visible sin quien lo registró (la cuenta se eliminó), aparece al final la
  opción **«Sin usuario (cuenta eliminada)»**. Si no hay ninguno, no aparece.

### 3. El filtro viaja en la dirección y se valida

- Va en la dirección como los otros filtros (`?creador=…`), así el botón «Filtrar», «Descargar
  Excel» y «Excel + imágenes (ZIP)» lo conservan (la vista ya reenvía todos los filtros con valor,
  `reporte.blade.php:10`).
- El valor tiene que ser **uno de la lista de opciones de arriba**, no cualquier número. Si alguien
  arma la dirección a mano con el número de una persona que no es una opción para él (otro
  componente, una cuenta que no registró nada, un número que no existe), recibe **el mismo error
  de validación** que con cualquier valor inválido de otro filtro, **sin ver nada** y sin poder
  distinguir si esa persona existe o no.
- En el Excel, la línea «Filtros» de la hoja «Resumen» dice «Registró: <nombre>» (o «Registró: sin
  usuario»).
- Cada descarga del ZIP ya guarda en la auditoría los filtros completos
  (`ReporteController.php:107-112`); el nuevo queda ahí, con el número de la persona. La descarga
  del Excel suelto hoy no se audita y **no cambia** en esta spec.

### 4. Lo que no cambia

- Permisos: quien ve el reporte y la lista hoy (Edición en adelante) los sigue viendo; el ZIP sigue
  igual. Ningún rol gana ni pierde acceso. Ver los nombres de quienes registraron ya es posible
  hoy: salen en la columna «Registró» del Excel.
- Datos: ninguna tabla ni columna nueva, **sin migración**, nada se borra ni se reescribe.
- Índice: `creado_por` es una llave foránea; **MySQL (InnoDB) crea solo un índice para toda llave
  foránea si no hay uno**, así que no hace falta agregarlo (comportamiento documentado de MySQL;
  no se verificó con `SHOW INDEX` en los servidores, ver Candidatos). Con los volúmenes del módulo
  (cientos de casos) igual no sería un problema.

## Preguntas abiertas

Ninguna bloquea. Las dudas están resueltas como propuesta en «Decisiones» para que Edwar las
confirme al aprobar.

## Criterios de aceptación

Todas las pruebas irán en `tests/Feature/SeguridadCctv/FiltroPorQuienRegistroTest.php`, con la
misma preparación que `ReporteTrazabilidadTest.php` (dependencia, componente Calle, casos de
varios creadores).

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | En el reporte, con `creador` = una persona, las cifras cuentan solo los casos que ella registró | Por construir: `test_ca01_las_cifras_se_filtran_por_quien_registro` |
| CA-02 | El Excel con ese filtro trae solo sus filas, y la línea «Filtros» de «Resumen» dice «Registró: <nombre>» | Por construir: `test_ca02_el_excel_se_filtra_y_dice_el_filtro` |
| CA-03 | El ZIP con ese filtro trae solo las carpetas de sus casos, y la auditoría de la descarga guarda el filtro `creador` | Por construir: `test_ca03_el_zip_se_filtra_y_audita_el_filtro` |
| CA-04 | Las opciones son solo quienes registraron casos del componente de quien consulta: una persona que registró solo casos de otro componente, o que nunca registró, no aparece (ni en el reporte ni en la lista) | Por construir: `test_ca04_las_opciones_son_solo_creadores_visibles` |
| CA-05 | Un usuario de otro componente, o de otra dependencia, que pide `creador` con el número de alguien que no es opción para él recibe el error de validación y ningún dato; el resultado es idéntico al de un número que no existe | Por construir: `test_ca05_un_creador_de_otro_componente_no_se_puede_filtrar` |
| CA-06 | Un valor que no es opción (texto, número inexistente, número de una cuenta que no registró) da error de validación en la pantalla, el Excel y el ZIP, sin descargar nada | Por construir: `test_ca06_una_opcion_invalida_da_error_en_pantalla_excel_y_zip` |
| CA-07 | Con `creador=sin` salen solo los casos sin quien los registró; la opción «Sin usuario (cuenta eliminada)» solo se ofrece si hay alguno, y `creador=sin` sin ninguno da error de validación | Por construir: `test_ca07_casos_sin_creador` |
| CA-08 | El filtro se combina con estado, entidad, comuna, nodo, fechas y búsqueda (el resultado es la intersección) | Por construir: `test_ca08_se_combina_con_los_otros_filtros` |
| CA-09 | Los casos anulados siguen fuera de las cifras aunque se filtre por quien los registró; con `estado=anulado` salen en el Excel pero no en las cifras | Por construir: `test_ca09_los_anulados_siguen_fuera_de_las_cifras` |
| CA-10 | La lista de casos tiene el filtro «Registró» con las mismas opciones y muestra solo los casos de esa persona; un valor manipulado por Livewire no muestra casos de otro componente | Por construir: `test_ca10_la_lista_filtra_por_quien_registro` (Livewire; establece la dependencia a mano) |
| CA-11 | Sin elegir el filtro, el reporte, el Excel y la lista dan lo mismo que antes; no cambia quién puede entrar (Lectura sigue sin ver el reporte) | Por construir: `test_ca11_sin_filtro_todo_sigue_igual` (más las pruebas actuales de `ReporteTest` y `ReporteTrazabilidadTest`, que deben seguir pasando) |

## Reglas que cambian

Ninguna. Se respeta RN-01 (cada dependencia y componente ve solo lo suyo) y RN-49 (módulo por
componente). No se agrega ni se modifica ninguna regla RN.

## Decisiones (propuestas, Edwar confirma al aprobar)

| D | Decisión propuesta | Por qué |
|---|---|---|
| D-01 | El filtro va en el **reporte y en la lista**. El reporte es lo imprescindible (cifras, Excel y ZIP en un solo cambio); la lista es una línea más de Filament | Pide «saber qué usuarios crearon qué casos»: la lista es donde se miran los casos uno a uno. Si Edwar quiere lo mínimo absoluto, se deja solo el reporte y se retira CA-10 |
| D-02 | Opciones = quienes aparecen como quien registró en los casos visibles, tomadas **de los casos** (con sus scopes), luego se buscan sus nombres | Garantiza que no se muestre ningún usuario de otro componente sin escribir filtros a mano |
| D-03 | Mostrar solo el **nombre**, sin correo ni cédula | Lo mismo que ya muestra el Excel en «Registró»; sin datos personales nuevos |
| D-04 | Una persona que es opción hoy sigue siéndolo aunque su rol cambie o la desactiven: si registró casos visibles, aparece | El filtro es sobre los casos, no sobre quién tiene hoy permiso |
| D-05 | Las opciones **no dependen del rango de fechas** | Más simple y la lista no «baila»; con rango sin casos las cifras dan 0 |
| D-06 | Opción «Sin usuario (cuenta eliminada)» solo si existe algún caso así | `creado_por` nulo solo pasa si se borra la cuenta (`nullOnDelete`); no hay creación por el enlace público |
| D-07 | Valor inválido o de otro componente: **el mismo error de validación** (`Rule::in` con las opciones), igual que los otros filtros | No revela si la persona existe |
| D-08 | Un solo filtro (una persona), no varias a la vez | Lo mínimo; varias personas va a Candidatos |
| D-09 | Sin migración ni índice nuevo | La llave foránea de MySQL ya indexa la columna |
| D-10 | El nombre en la dirección es `creador` (`?creador=12` o `?creador=sin`) | Coincide con la relación `creador()` del modelo |

## Tareas propuestas

Un cambio chico: se hace en este orden, una tarea a la vez. No hace falta `plan.md`.

| T | Tipo | Qué | Archivos |
|---|---|---|---|
| T-01 | backend | Método en el modelo que devuelve las opciones (`id => nombre`, ordenadas, más `'sin'` si hay casos sin creador) a partir de `CasoCctv::query()` (con sus scopes); el controlador del reporte agrega `creador` a `filtros()` (`Rule::in` con esas opciones), a `consulta()` (`where('creado_por', …)` o `whereNull`), a `filtrosLegibles()` y pasa las opciones a la vista. La auditoría del ZIP ya guarda `filtros`; la prueba lo confirma | `app/Models/CasoCctv.php`, `app/Http/Controllers/Admin/SeguridadCctv/ReporteController.php` |
| T-02 | backend | Filtro «Registró» en la tabla de casos con las mismas opciones; su consulta solo filtra por el valor (los scopes del modelo impiden ver casos de otro componente) | `app/Livewire/SeguridadCctv/Casos.php` |
| T-03 | frontend | Lista desplegable «Registró» en el formulario del reporte, junto a «Nodo» (con «Todos»), conservando el valor al filtrar | `resources/views/admin/seguridad-cctv/reporte.blade.php` |
| T-04 | backend | Las pruebas CA-01 a CA-11 | `tests/Feature/SeguridadCctv/FiltroPorQuienRegistroTest.php` |
| T-05 | frontend | Una línea en el manual del reporte y una entrada en `CHANGELOG.md` (la versión que lo publica) | `resources/views/manual/`, `CHANGELOG.md` |

Verificación de T-01: la consulta de opciones usa `distinct` sobre `creado_por`; si lleva un
`ORDER BY` heredado, usar `reorder()`. Revisarla contra MySQL además de SQLite
(lección del proyecto).

## Candidatos para la siguiente versión

| C | Candidato |
|---|---|
| C-01 | Elegir varias personas a la vez en el filtro |
| C-02 | Cifras «por quien registró» en el reporte (una tabla más, como «Por entidad») |
| C-03 | Filtrar también por quien cerró o anuló el caso |
| C-04 | Auditar también la descarga del Excel suelto (hoy solo se audita el ZIP) |
| C-05 | Confirmar con `SHOW INDEX FROM casos_cctv` en los servidores que `creado_por` tiene índice |

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.1 | 2026-12-29 | Borrador a partir del pedido de Edwar; por aprobar |
| 0.2 | 2026-12-31 | Aprobada por Edwar tal como está (lista y reporte, una persona a la vez, solo el nombre) |
