# Spec: Cierres de periodo de Habitante de Calle

| | |
|---|---|
| Historia | DOC-30 |
| Tipo | Historia de usuario · funcionalidad nueva dentro de «Ingresos y egresos» · propone RN-65 · agrega un bloqueo a las reglas de DOC-27 |
| Estado | **Aprobada** (Edwar, 2026-12-02, con las propuestas de todas las PA; F-13, D-32) |
| Versión | 0.3 |
| Fuentes | «Sistema_HC_Especificacion_v1_6» (propuesta: F-12; **no está registrada en `fuentes/`**, ver «Contradicciones y huecos»), secciones 6.3, 6.4 y 4.8, citadas como en la 0.1. Decisiones de Edwar, 2026-11-20. Plan de trabajo de Habitante de Calle (`../habitante-de-calle/plan-de-trabajo.md`): DOC-30 se construye después del 10/12 y antes de cerrar diciembre |
| Depende de | **DOC-27** (estadías, sedes y capacidad), aprobada y construida salvo la pantalla de sedes (IYE-07) y ver estadía (IYE-08). **DOC-29** (reporte de cupos), **en borrador**: el archivo del cierre es ese reporte (PA-14) |
| Se cruza con | DOC-28 (la ocupación del mes usa la capacidad que aquí se congela) y DOC-31 (unificar fichas con estadías en meses cerrados, PA-12) |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | Edwar, 2026-12-02 |

## Problema

Cuando termina un mes, la coordinación entrega sus cifras (personas atendidas, cupos por día). Si
después alguien corrige una fecha, reabre o anula una estadía de ese mes, las cifras cambian y
nadie se entera: lo entregado ya no coincide con lo que dice Documenta. Hoy el único freno es el
límite de un mes de DOC-27, y Coordinación lo puede pasar.

El cierre resuelve las dos cosas: **guarda el resultado del mes tal como se entregó** y **bloquea
los cambios que lo alterarían**. Si hay que corregir, se reabre con motivo, queda el rastro y el
cierre anterior se conserva.

## Alcance

**Entra:**

- Cerrar un mes terminado de una sede, guardando el reporte de cupos de ese mes como archivo que no
  cambia.
- Bloquear, en una sede y mes cerrados, los ingresos, egresos, correcciones, reaperturas,
  anulaciones y cambios de capacidad que alterarían ese mes.
- Reabrir un periodo con motivo, volver a cerrarlo como una versión nueva y marcar los cierres
  anteriores que quedaron desactualizados.
- La pantalla «Cierres»: lista, descarga del archivo guardado, historial.
- Auditoría y aviso por la campana.

**No entra:**

- Cierre de todas las sedes de un componente en un solo paso (candidato).
- Cierres por semana, por trimestre o por un rango libre: el periodo es siempre un mes calendario.
- Bloquear la ficha del Usuario HC (DOC-26): corregir el nombre, el documento, la caracterización o
  el estado vital no se bloquea; el archivo guardado conserva lo que tenía.
- Bloqueo por borradores de atenciones: el módulo Atenciones no existe (PA-04).
- Borrar o reemplazar un cierre: no existe esa acción (constitución IV).
- Generar un reporte nuevo distinto del de DOC-29.

## Vocabulario

- **Periodo:** un mes calendario de una sede, en hora de Colombia (del día 1 a las 12:00 a. m. al
  último día a las 11:59 p. m.). Ejemplo: «diciembre de 2026 de San Cristóbal».
- **Cierre:** la acción de cerrar un periodo, y lo que queda guardado de ella: el archivo, quién lo
  cerró, cuándo y su número de versión.
- **Versión del cierre:** cada vez que un mismo periodo se cierra recibe el número siguiente (1, 2,
  3…). Ninguna versión se borra ni se reemplaza.
- **Reapertura:** devolver un periodo cerrado a Abierto, con motivo.
- **Tocar un periodo:** un cambio toca un periodo si cambia quién estuvo dentro de esa sede en algún
  momento de ese mes, cuándo, o un dato de la estadía que sale en el archivo del cierre (§3).

## Estados

### Del periodo (sede y mes)

| Estado | Qué significa | Puede pasar a | Quién lo cambia |
|---|---|---|---|
| Abierto | Nunca se cerró, o se reabrió. Se registra y corrige con las reglas de DOC-27 | Cerrado | Coordinación en adelante del componente de la sede (§6), al cerrar |
| Cerrado | Tiene un cierre vigente; nada que lo toque se guarda | Abierto | Los mismos, al reabrir, con motivo (PA-06) |

El mes en curso y los futuros siempre están Abiertos: no se pueden cerrar.

### Del archivo de cada versión

| Estado | Qué significa | Puede pasar a |
|---|---|---|
| Vigente | Desde que se generó, nada que toque ese periodo ha cambiado | Desactualizado (lo hace el sistema) |
| Desactualizado | Después de generarlo se guardó un cambio que toca ese periodo (tras una reapertura) | — (no vuelve a Vigente; para tener uno al día se cierra otra vez) |

Las versiones desactualizadas se siguen viendo y descargando: son la evidencia de lo que se
entregó.

## Comportamiento

### 1. Cerrar un periodo

- Desde la pantalla «Cierres», la acción **Cerrar periodo** pide **sede** (las del componente de la
  sesión, activas o inactivas) y **mes** (año y mes), y una confirmación: «Al cerrar, nadie podrá
  registrar ni corregir nada de este mes en esta sede hasta que se reabra».
- **Solo un mes ya terminado**, en hora de Colombia: diciembre se puede cerrar desde el 1 de enero a
  las 12:00 a. m. El mes en curso y los futuros no se ofrecen y, si llegan, se rechazan (PA-03).
- **No se puede cerrar un periodo que ya está Cerrado.** Para volver a cerrarlo hay que reabrirlo.
- El cierre es **por sede y por mes**. Cada sede es independiente y los meses no tienen que
  cerrarse en orden (PA-09).
- Se puede cerrar una sede **inactiva** y un mes **sin movimientos** (el archivo sale con ceros).
- Al cerrar, Documenta genera **el reporte de cupos de DOC-29** con: esa sede sola, del día 1 al
  último día del mes. Lo guarda como la **versión** siguiente del periodo, con quién lo cerró y
  cuándo, y el periodo queda **Cerrado**.
- Si el archivo no se puede generar, **no se crea el cierre** y el periodo sigue Abierto; el mensaje
  dice que se intente de nuevo.
- **Cerrar no egresa a nadie** ni cambia el estado de ninguna estadía: las activas siguen activas.
- Un doble clic o dos personas cerrando a la vez crean **un solo cierre**.
- Un cambio que se guarda justo mientras se cierra el mismo periodo **o queda dentro del archivo, o
  se rechaza**: nunca queda guardado un cambio que el archivo de un periodo Cerrado no tenga.

### 2. Qué queda guardado (la foto del mes)

- El archivo es **el reporte de cupos de DOC-29 tal como se generó** en el momento del cierre: sus
  dos hojas, los filtros (sede y mes) y la fecha y hora de generación.
- **Descargar un cierre entrega ese archivo guardado**, no uno recalculado: aunque después cambien el
  nombre o el documento de una persona, el nombre de la sede o, tras reabrir, una estadía, la
  descarga es idéntica a la de ese día.
- El reporte de DOC-29 se sigue pudiendo descargar en cualquier momento para cualquier rango: ese se
  calcula con los datos de hoy y **no bloquea nada** (DOC-29 CA-11). Si los dos difieren, lo que se
  entregó es el cierre.
- **Ojo con lo que la foto trae:** el reporte de DOC-29 muestra el egreso real de cada estadía, aunque
  haya ocurrido después del mes, y la columna «Estadía» cuenta hasta el momento de generarlo. Por
  eso un cierre hecho el 2 de enero y otro hecho el 10 de enero del mismo diciembre pueden diferir
  en esas columnas, sin que cambien las cifras del mes. Ver PA-07.
- El archivo trae nombres y documentos: es un dato personal guardado (constitución V, PA-02). Se
  guarda fuera de la web, no en el módulo Documentos, y solo se entrega pasando por el control de
  permisos y la auditoría (RN-06).

### 3. Qué bloquea un periodo cerrado

Mientras un periodo esté Cerrado, **no se guarda ningún cambio que lo toque**. Se rechaza todo el
cambio, no se guarda nada a medias, y el mensaje dice qué periodo lo impide y qué hacer: «No se
guardó: diciembre de 2026 de San Cristóbal está cerrado. Para cambiarlo, la coordinación tiene que
reabrirlo». Si el cambio toca varios periodos cerrados, los nombra todos, y hay que reabrirlos
todos.

Qué periodos toca cada acción de «Ingresos y egresos»:

| Acción | Toca, en la sede de la estadía… |
|---|---|
| Registrar ingreso con fecha F | Los meses desde el de F hasta hoy (la persona queda dentro desde F) |
| Registrar egreso con fecha F | Los meses desde el de F hasta hoy (la persona deja de estar dentro desde F) |
| Corregir la fecha y hora de ingreso o de egreso, de A a B | Los meses entre A y B: el tiempo que se gana o se pierde |
| Corregir la sede | Todos los meses con permanencia de la estadía, **en la sede de antes y en la nueva** |
| Corregir el motivo de egreso, el componente destino o la proyección de egreso | Todos los meses con permanencia de la estadía (salen en el archivo; PA-05) |
| Corregir procedencia, comuna, orientación, condiciones u observaciones | **Ninguno** (no cambian cifras ni salen en el archivo; PA-05) |
| Reabrir una estadía | Los meses desde el de su egreso hasta hoy |
| Anular una estadía | Todos los meses con permanencia de la estadía |
| Cambiar la capacidad de la sede (superadministrador) | Los meses con algún día cuya capacidad vigente cambiaría (PA-08) |

Reglas para leer la tabla:

- **El tiempo cuenta como en DOC-28:** una salida exactamente a las 12:00 a. m. del día 1 termina el
  mes anterior y no lo cambia. Ejemplos con diciembre cerrado:
  - Una persona entró el 20 de diciembre y sigue dentro: **su egreso del 3 de enero se acepta**
    (diciembre no cambia: estuvo dentro todo el resto del mes).
  - Su egreso el 1 de enero a las 12:00 a. m. se acepta; el 31 de diciembre a las 11:00 p. m. se
    rechaza.
  - Un ingreso el 1 de enero a las 12:00 a. m. se acepta.
  - Corregir un egreso del 5 de enero al 28 de diciembre se rechaza; del 5 al 8 de enero se acepta.
  - Corregir un ingreso del 3 al 5 de diciembre se rechaza, y también del 30 de noviembre al 2 de
    diciembre (aunque noviembre esté abierto).
- **Nadie salta el bloqueo:** ni Coordinación con el permiso de pasar del límite de un mes, ni el
  coordinador líder, ni el superadministrador. Para cambiar algo, se reabre (PA-10).
- El límite de un mes de DOC-27 **sigue igual** y se suma a este: Edición no usa fechas de hace más
  de un mes aunque el periodo esté abierto; Coordinación sí, si el periodo está abierto.
- **Lo demás de DOC-27 no cambia:** las validaciones de cruces, una sola activa, fallecimiento y
  capacidad se aplican igual. El aviso de capacidad sigue sin bloquear.
- **No bloquea:** la ficha del Usuario HC (nombre, documento, caracterización, foto, estado vital),
  ni descargar reportes, ni ver estadías.

### 4. Reabrir un periodo

- En la fila del cierre vigente de un periodo Cerrado, la acción **Reabrir periodo** pide **motivo
  obligatorio** (hasta 500 caracteres) y confirmación.
- El periodo pasa a **Abierto**. El cierre anterior **se conserva** con su archivo, su versión y su
  estado; nada se borra ni se regenera.
- Reabrir **avisa por la campana al coordinador líder** (PA-06).
- Reabrir y volver a cerrar **sin cambiar nada** deja la versión anterior Vigente y crea la nueva,
  también Vigente.
- **Cuando se guarda el primer cambio que toca el periodo reabierto,** todas sus versiones
  anteriores pasan a **Desactualizado** y se avisa por la campana a la **Coordinación del componente
  y al coordinador líder**: «Cambió diciembre de 2026 de San Cristóbal después de cerrarlo: el
  cierre v1 quedó desactualizado». Un aviso por reapertura, no uno por cada cambio.
- Para tener un archivo al día se **cierra otra vez**: se crea la versión siguiente con su propio
  archivo.

### 5. Pantalla «Cierres»

- Vive dentro del módulo **Ingresos y egresos** (PA-11), con su entrada en el menú. Muestra solo las
  sedes **del componente de la sesión**: no hay filtro de componente; el coordinador líder ve el
  componente donde está parado y cambia de componente en el menú, como en DOC-27.
- **Filtros:** sede (con las inactivas), año y mes.
- **Columnas:** periodo (mes y año) · sede · versión · fecha y hora del cierre · quién cerró ·
  estado del periodo (Abierto / Cerrado) · estado del archivo (Vigente / Desactualizado) · acciones.
  Una fila por versión; la más reciente arriba.
- **Acciones:**
  - **Cerrar periodo** (encabezado): §1.
  - **Descargar cierre:** el archivo guardado de esa versión (§2).
  - **Reabrir periodo:** solo en la versión más reciente de un periodo Cerrado (§4).
  - **Ver historial:** del periodo de esa fila: cada cierre (versión, quién, cuándo), cada
    reapertura (quién, cuándo, motivo) y cada paso a Desactualizado (cuándo y por qué cambio: la
    acción y la estadía, sin valores), en orden.
- Horas en 12 h («5:09 p. m.»), en hora de Colombia. Se conservan filtros y página al cerrar una
  ventana.

### 6. Quién puede qué

| Acción | Quién (en el componente de la sesión, con el módulo Ingresos y egresos) |
|---|---|
| Ver la lista de cierres, el historial y descargar un cierre | Quien puede descargar el reporte de cupos de ese componente en DOC-29 (hoy propuesto: Lectura en adelante, DOC-29 PA-03) |
| Cerrar un periodo | Coordinación en adelante del componente de la sede; el coordinador líder parado en ese componente; el superadministrador |
| Reabrir un periodo | Los mismos (PA-06) |

- No se delega a Edición ni con una marca por persona.
- **Aislamiento:** los cierres de otro componente no se ven ni se abren, tampoco por dirección
  directa (rechazo o «No encontrado», RN-01); los de otra dependencia dan «No encontrado» en todo:
  verlos, descargarlos, reabrirlos. Sin el módulo Ingresos y egresos, nadie del componente ve la
  pantalla ni sus direcciones (RN-49).
- **Nada se borra:** no hay acción para borrar o reemplazar un cierre ni su archivo. Reabrir no
  borra (constitución IV).
- **Auditoría:** quedan en la auditoría de Documenta (quién, qué, cuándo, IP y navegador) cerrar,
  reabrir (con el motivo) y **cada descarga** de un cierre, con la sede, el mes y la versión. Los
  rechazos por periodo cerrado no se auditan (no cambian datos). El paso a Desactualizado lo hace el
  sistema y queda en el historial del periodo.

## Preguntas abiertas

Las que bloquean van primero. **Resueltas (Edwar, 2026-12-02): todas con su propuesta.** PA-02
sigue pendiente de jurídica para producción.

| PA | Pregunta | Propuesta | Bloquea |
|---|---|---|---|
| PA-14 | **Nueva.** DOC-29 está en borrador y sus PA-01 (un solo reporte fijo), PA-02 (cómo se cuenta la columna «Estadía») y PA-03 (si Lectura descarga nombres y documentos) deciden qué trae el archivo del cierre y quién lo descarga | Aprobar DOC-29 antes o junto con DOC-30, y construir DOC-29 primero. Sin el reporte no hay cierre | **Sí** |
| PA-05 | **Nueva.** ¿Qué correcciones, además de las fechas, bloquea un periodo cerrado? | Bloquean las que cambian el archivo: sede, motivo de egreso, componente destino y proyección de egreso. No bloquean procedencia, comuna, orientación, condiciones ni observaciones, que no salen en el reporte de cupos (§3) | **Sí** |
| PA-06 | **Nueva.** ¿Quién reabre un periodo? La 0.1 dice Coordinación en adelante, la misma que cierra: un coordinador puede reabrir y cambiar su propio mes | **Coordinación en adelante**, como en la 0.1, **con aviso por la campana al coordinador líder** en cada reapertura. Alternativa más estricta: solo el coordinador líder y el superadministrador | **Sí** |
| PA-07 | **Nueva.** La foto del mes depende del día en que se cierra: el reporte de DOC-29 trae el egreso real aunque sea del mes siguiente, y la columna «Estadía» cuenta hasta el momento de generarlo (§2). ¿Se acepta, o el archivo del cierre debe cortar a las 11:59 p. m. del último día del mes? | **Se acepta:** el cierre usa el reporte de DOC-29 tal cual, y el archivo dice la fecha y hora de generación. Cortar al fin del mes obliga a cambiar DOC-29. Las cifras del mes (resumen diario) no cambian | **Sí** (contenido del archivo) |
| PA-01 | ¿Hay una fecha en que haga falta el primer cierre? | Construir después del 10/12 (plan de trabajo); el primer cierre es el de diciembre de 2026, que se puede hacer desde el 1/1/2027 | **Sí** (para el plan) |
| PA-02 | El cierre guarda nombres y documentos «como estaban». ¿Cuánto tiempo se conservan esos archivos? (constitución V) | Lo define el Comité con jurídica, junto con las preguntas de la Ley 1581 de DOC-26 (PA-09 y PA-18); mientras tanto no se borran | No (sí para producción, como DOC-26 y DOC-27) |
| PA-03 | ¿Un cierre se puede crear con el mes en curso para una entrega parcial? | No: para eso está el reporte de DOC-29, que no bloquea | No |
| PA-04 | El documento bloquea el cierre si hay borradores de atenciones | No aplica: Atenciones es desarrollo futuro (candidato) | No |
| PA-08 | **Nueva.** El reporte de cupos no trae la capacidad. ¿Se congela igual el cambio de capacidad en un mes cerrado? | **Sí:** la ocupación del mes en el tablero (DOC-28) depende de ella. El superadministrador reabre como los demás | No |
| PA-09 | **Nueva.** ¿Hay que cerrar los meses en orden (no cerrar enero si diciembre está abierto)? | No: cada sede y cada mes son independientes. Un cambio en diciembre que se extiende a enero cerrado se rechaza igual (§3) | No |
| PA-10 | **Nueva.** ¿El superadministrador puede saltar el bloqueo, como plan de contingencia? | No: reabre con motivo como los demás, y queda el rastro | No |
| PA-11 | **Nueva.** ¿Dónde vive la pantalla «Cierres»? | Dentro del módulo Ingresos y egresos, sin módulo nuevo que encender | No |
| PA-12 | **Nueva.** Unificar fichas (DOC-31) cambia «personas con presencia» de un mes cerrado (dos fichas pasan a ser una persona). ¿Se bloquea? | No se bloquea (es una corrección de identidad); deja Desactualizados los cierres de los periodos tocados y avisa como en §4. Se decide al aprobar DOC-31 | No |
| PA-13 | **Nueva.** ¿Se avisa cuando un mes terminado lleva días sin cerrarse? | No en esta versión (candidato) | No |

## Criterios de aceptación

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | No se puede cerrar el mes en curso ni uno futuro, en hora de Colombia: el 31/12/2026 a las 11:59 p. m. diciembre se rechaza; el 1/1/2027 a las 12:00 a. m. se acepta | Por construir |
| CA-02 | Cerrar diciembre de una sede crea la versión 1 con el reporte de cupos de DOC-29 de esa sede sola, del 1 al 31 de diciembre, con quién y cuándo; el periodo queda Cerrado y el archivo Vigente | Por construir |
| CA-03 | Descargar un cierre entrega el archivo guardado, idéntico byte a byte, aunque después cambien el nombre o el documento de la persona, el nombre de la sede o (tras reabrir) una estadía | Por construir |
| CA-04 | En una sede y mes cerrados se rechazan, sin guardar nada, un ingreso y un egreso con fecha de ese mes, y el mensaje nombra el mes y la sede | Por construir |
| CA-05 | En una sede y mes cerrados se rechazan corregir una fecha que entra o sale de ese mes (de abierto a cerrado y de cerrado a abierto), corregir la sede, reabrir una estadía cuyo egreso es de ese mes y anular una estadía con permanencia en él | Por construir |
| CA-06 | Coordinación (con el permiso de pasar del mes), el coordinador líder y el superadministrador reciben el mismo rechazo de CA-04 y CA-05 | Por construir |
| CA-07 | Con diciembre cerrado se aceptan: el egreso del 3 de enero de una estadía que entró en diciembre; un egreso y un ingreso exactamente el 1 de enero a las 12:00 a. m.; corregir un egreso del 5 al 8 de enero. Se rechaza un egreso el 31 de diciembre a las 11:00 p. m. | Por construir |
| CA-08 | Con diciembre cerrado, corregir el motivo de egreso, el destino o la proyección de una estadía con permanencia en diciembre se rechaza; corregir sus observaciones, condiciones, procedencia, comuna u orientación se acepta (según PA-05) | Por construir |
| CA-09 | Un cambio que toca dos periodos cerrados (dos meses, o la sede de antes y la nueva) se rechaza nombrando los dos | Por construir |
| CA-10 | Cambiar la capacidad de una sede con una vigencia que cambia algún día de un mes cerrado se rechaza, también para el superadministrador; una que solo cambia días de meses abiertos se acepta | Por construir |
| CA-11 | Cerrar una sede no bloquea otra sede del mismo componente ni otro mes de la misma sede; se puede cerrar enero con diciembre abierto | Por construir |
| CA-12 | Cerrar un mes no cambia el estado ni los datos de ninguna estadía | Por construir |
| CA-13 | No se puede cerrar un periodo ya Cerrado; un doble envío o dos personas cerrando a la vez crean un solo cierre | Por construir |
| CA-14 | Un cambio guardado antes de cerrar aparece en el archivo; uno que llega después de cerrar se rechaza (verificado también contra MySQL) | Por construir |
| CA-15 | Si el archivo no se puede generar, no queda cierre y el periodo sigue Abierto | Por construir |
| CA-16 | Se puede cerrar una sede inactiva y un mes sin movimientos; el archivo trae una fila por día, en cero | Por construir |
| CA-17 | Reabrir exige motivo; el periodo queda Abierto; la versión anterior se conserva, sigue descargable e idéntica; el coordinador líder recibe el aviso de la reapertura | Por construir |
| CA-18 | Tras reabrir, el primer cambio que toca el periodo deja Desactualizadas todas sus versiones anteriores y avisa una sola vez a la Coordinación del componente y al coordinador líder; un segundo cambio no repite el aviso | Por construir |
| CA-19 | Reabrir y volver a cerrar sin cambios deja la versión anterior Vigente; volver a cerrar crea la versión siguiente (2, 3…) con su propio archivo, sin tocar las anteriores | Por construir |
| CA-20 | Edición y Lectura reciben rechazo al cerrar o reabrir; Coordinación de otro componente también, incluso por dirección directa; Coordinación del componente, el coordinador líder parado en él y el superadministrador sí pueden | Por construir |
| CA-21 | La lista muestra solo los cierres del componente de la sesión, sin filtro de componente; un cierre de otro componente da rechazo y uno de otra dependencia «No encontrado» al verlo, descargarlo o reabrirlo, también por dirección directa; sin el módulo Ingresos y egresos no hay menú ni dirección | Por construir |
| CA-22 | El archivo solo se obtiene por la acción «Descargar cierre» con permiso: no hay dirección directa al archivo | Por construir |
| CA-23 | Cerrar, reabrir (con su motivo) y cada descarga quedan en la auditoría con quién, cuándo, IP, navegador, sede, mes y versión | Por construir |
| CA-24 | «Ver historial» muestra, en orden, cada cierre, cada reapertura con su motivo y cada paso a Desactualizado con la acción que lo causó, sin valores | Por construir |
| CA-25 | No existe ninguna acción ni dirección para borrar o reemplazar un cierre o su archivo | Por construir |

## Reglas que cambian

Propuestas para `docs/context/domain.md` (el número lo fija quien lo actualice):

- **RN-65. Cierre por sede y mes.** Un mes terminado de una sede se cierra guardando el reporte de
  cupos como versión que no cambia. Mientras esté cerrado no se guarda ningún cambio que lo toque,
  para nadie. Reabrir exige motivo, conserva las versiones anteriores y, si después cambian los
  datos, las deja Desactualizadas con aviso. Cierran y reabren Coordinación en adelante del
  componente (PA-06); cerrar, reabrir y descargar se auditan.
- **RN-58 (DOC-27, fechas reales):** se le suma «y el periodo que toca tiene que estar abierto;
  el permiso de Coordinación para pasar del mes no salta un periodo cerrado».
- **RN-59 (DOC-27, capacidad):** cambiar la capacidad tampoco toca un periodo cerrado.
- **RN-60 (DOC-27, corregir, reabrir y anular):** se le suma «sin tocar un periodo cerrado».
- **RN-04 y RN-06:** se extienden a los cierres (descargar un cierre se audita y pasa por permiso).
- **RN-38:** los avisos de reapertura y de cierre desactualizado van en el tipo de la campana de
  Habitante de Calle (el de DOC-26 y DOC-27).
- **Estados:** agregar el periodo (Abierto, Cerrado) y el archivo del cierre (Vigente,
  Desactualizado).
- **`glossary.md`:** Periodo, Cierre, Versión del cierre, Reapertura, Tocar un periodo.

## Contradicciones y huecos encontrados

Ninguno contradice una regla RN ni la constitución en lo que esta spec construye; son huecos de
documentación para que Edwar los decida:

1. **RN-57 a RN-64 no están en `domain.md`.** DOC-27 está aprobada y construida, pero sus reglas
   RN-57 a RN-61 siguen solo en su spec (domain.md salta de RN-56 a RN-67), y las RN-62 a RN-64 de
   DOC-28 y DOC-29 son propuestas. Esta spec cambia RN-58 a RN-60, que formalmente aún no existen
   en la capa de contexto.
2. **La fuente F-12 no existe en `fuentes/`.** «Sistema_HC_Especificacion_v1_6» no está registrada
   en `fuentes/README.md` ni en el repositorio; las secciones 6.3, 6.4 y 4.8 se citan desde la 0.1
   sin poder verificarlas (constitución I; mismo riesgo que anota el plan de trabajo).
3. **Filtro de componente en la 0.1.** La 0.1 pedía filtrar la pantalla por componente; DOC-25 y
   DOC-27 decidieron trabajar en el componente de la sesión sin ese filtro. Se alineó con lo
   decidido (§5).
4. **Aviso solo a Coordinación en la 0.1.** Los avisos de DOC-25 a DOC-27 van también al coordinador
   líder (RN-50); se alineó (§4).
5. **Datos personales guardados sin plazo.** El cierre conserva nombres y documentos sin plazo de
   retención mientras jurídica no responda (constitución V; DOC-26 PA-09 y PA-18). No bloquea
   construir, sí publicar.

## Notas para el arquitecto

No cambian el comportamiento; son puntos que el `plan.md` debe resolver.

- **Un solo punto de comprobación.** El plan de DOC-27 dejó dicho que `RegistroEstadias` es el único
  camino de escritura de las estadías y que DOC-30 pone ahí su comprobación (regla 11). Es
  independiente de `exigirDentroDelMes` y de la habilidad `pasarDelMes`: el bloqueo por periodo
  cerrado va aparte y ninguna habilidad lo salta.
- **La capacidad:** la pantalla de sedes (IYE-07) aún no está construida; su cambio de capacidad
  debe pasar por la misma comprobación.
- **Concurrencia (CA-13, CA-14):** cerrar y guardar un cambio del mismo periodo no pueden
  intercalarse; resolverlo con bloqueo y dentro de la misma transacción, y probarlo contra MySQL
  (constitución VII).
- **El archivo:** se genera con el mismo código del reporte de DOC-29, se guarda en el disco de
  `config/repositorio.php` fuera de la web y se sirve por un controlador con permiso y auditoría.
- **Desactualizado:** una marca por versión con la fecha y el cambio que la causó; el aviso, una vez
  por reapertura.

## Decisiones (Edwar, 2026-11-20)

- Dentro de Documenta; las facultades de «coordinaciones» del documento son las de Coordinación en
  adelante, por componente, y las del coordinador líder.

## Candidatos para la siguiente versión

- Bloqueo por borradores de atenciones, cuando exista ese módulo (PA-04).
- Cierre de todas las sedes de un componente en un solo paso.
- Aviso cuando un mes terminado lleva días sin cerrarse (PA-13).
- Corregir solo la fecha de fallecimiento de un egreso por Fallecimiento en un mes cerrado hoy no
  se bloquea (QA de CIE-02). Si el reporte de DOC-29 trae esa fecha, debe bloquear: decidir al
  aprobar DOC-29.
- Guardar la huella del archivo (SHA-256, como en RN-12) y mostrarla en el historial, para probar
  ante terceros que el archivo no cambió.
- Una hoja con los indicadores del tablero (cupos/día ejecutados y posibles, ocupación) dentro del
  archivo del cierre.

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.3 | 2026-12-02 | Aprobada por Edwar con las propuestas de PA-01 a PA-14 |
| 0.2 | 2026-12-02 | Spec completa para aprobación: alcance, vocabulario y estados; qué toca cada acción (tabla de §3, con el límite de las 12:00 a. m. de DOC-28); nadie salta el bloqueo; capacidad congelada; qué trae la foto del mes y su relación con DOC-29; reapertura con aviso al coordinador líder; Desactualizado con un aviso por reapertura; pantalla sin filtro de componente, dentro de Ingresos y egresos; aislamiento, auditoría y nada se borra. PA-05 a PA-14 nuevas; CA-01 a CA-25 reescritos |
| 0.1 | 2026-11-20 | Borrador resumido a partir del documento v1.6 |
