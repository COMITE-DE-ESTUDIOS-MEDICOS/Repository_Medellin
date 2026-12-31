# Spec: Seguridad CCTV

| | |
|---|---|
| Historia | DOC-33 |
| Tipo | Historia de usuario · módulo nuevo · cambia RN-01, RN-43, RN-48 y RN-49 · propone RN-67 y RN-68 · v1.1 cambia RN-67 · v1.2 cambia RN-67 y RN-68 · v1.5 cambia RN-67 |
| Estado | **Aprobada** (v1.4, Edwar, 2026-12-14: reporte de trazabilidad con filtros, Excel con enlaces y ZIP con las imágenes; v1.5, Edwar, 2026-12-15: pregunta «¿Se hizo la derivación?») |
| Versión | 1.5 |
| Fuentes | Pedido de Edwar, 2026-11-27, y sus decisiones del mismo día (quién cierra, quién registra, tiempos, evidencias; v1.1: asignación opcional por cédula y nodo del que atiende) |
| Base | DOC-20 (casos de derivación), DOC-23 (comuna), DOC-24 (soporte opcional), DOC-25 (módulos por componente) |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | Edwar, 2026-11-27 (v1.0 y v1.1); 2026-11-30 (v1.2); 2026-12-02 (v1.3); 2026-12-14 (v1.4); 2026-12-15 (v1.5) |

## Problema

En Calle llegan requerimientos de seguridad desde las cámaras, el 123 por Telegram, la Policía
o Espacio público. Hoy se llevan en una hoja de cálculo: no queda quién lo registró, a quién se
le pasó, cuándo se atendió ni con qué evidencias, y no hay cifras por entidad ni por comuna.
Se necesita lo mismo que ya hace Derivaciones, con sus propios campos, sin meta de tiempo y
con un responsable que cierra los casos.

## Comportamiento

### 1. El módulo

- **«Seguridad CCTV»** aparece en el menú, en el grupo **«Atención territorial»**, debajo de
  Derivaciones.
- Es un módulo que se enciende por componente, como los demás (RN-49). Se enciende en
  **Calle**; Básica y Estabilización no lo tienen.
- Todo lo que guarda pertenece a la dependencia y al componente: nadie de otro componente lo
  ve, ni por dirección directa, ni en listas, contadores o reportes (RN-01).

### 2. Responsable de Seguridad CCTV (casilla por usuario)

- En la ficha del usuario hay una casilla **«Responsable de Seguridad CCTV»**, junto a
  «Aprueba novedades de turno». La marcan o desmarcan **Coordinación o Administración**.
  Queda en la auditoría.
- La casilla solo da poder **sobre este módulo**. Sirve con rol Edición o mayor; con Lectura
  no tiene efecto (como «Aprueba novedades», RN-23).
- Ejemplo: Freddy queda con rol Edición y la casilla marcada.

### 3. Quién hace qué

| Acción | Quién |
|---|---|
| Ver la lista, la ficha y el reporte | Edición, Coordinación y Administración del componente |
| Registrar un caso, corregir sus datos, compartir el enlace | Responsable de Seguridad CCTV, Coordinación y Administración |
| Atender el caso | Por el enlace (punto 5): la persona asignada; si no hay asignada, cualquier persona de campo del componente en turno |
| Cerrar el caso | Responsable de Seguridad CCTV, Coordinación y Administración |
| Cerrar sin enlace un caso Abierto (v1.2) | Responsable de Seguridad CCTV, Coordinación y Administración |
| Anular el caso (con motivo) | Coordinación y Administración |

Lectura no entra al módulo. Edición sin la casilla solo consulta.

### 4. Registrar el caso

«Seguridad CCTV → **Nuevo caso**», pensado para el celular:

| Campo | Obligatorio | Cómo |
|---|---|---|
| Número de caso | — | Lo pone el sistema: **CCTV-001**, CCTV-002… Consecutivo por dependencia, nunca se repite ni se reinicia; aparte del DC de derivaciones |
| Entidad que solicita | Sí | Cámaras · 123 Telegram · Policía · Espacio público · Otras (con «Otras», se escribe cuál) |
| Fecha y hora del requerimiento | Sí | Un solo campo con fecha y hora. La escribe quien registra (cuándo llegó el requerimiento). No puede ser futura |
| A quién se le pasa la novedad | No | Se busca **por cédula** (no hay lista desplegable: son cerca de 430 personas). Se escribe la cédula, la pantalla muestra el nombre de la persona de campo **activa del componente** y se asigna. Una cédula que no existe, inactiva o de otro componente no se asigna y lo dice. Se puede dejar vacío |
| Nodo que atiende el requerimiento | No | Nodo activo del componente. Si se deja vacío, el caso toma el nodo de quien lo atiende (punto 5) |
| Descripción del caso | Sí | Texto, hasta 5000 caracteres |
| Ubicación del requerimiento | Sí | Texto, hasta 500 caracteres |
| Comuna | Sí | La lista de comunas y corregimientos que ya usan los casos (DOC-23) |
| Soporte del requerimiento | No | Una imagen (foto con la cámara o del dispositivo) |

Al guardar, la pantalla muestra el número **en grande** para dictárselo a la persona de campo.
Un doble toque en «Guardar» no crea dos casos.

### 5. Atender el caso (vía pública)

Quien registra comparte un **enlace de Seguridad CCTV** (enlace por cédula con QR, como el de
derivaciones). Se crea desde el módulo; lo crean y lo revocan los mismos que registran.

La persona de campo abre el enlace en el celular y:

1. Escribe su **cédula**: registrada, activa y **en turno** (RN-43). Solo ve el saludo
   recortado («Hola, Jos…»).
2. Escribe el **número del caso**: solo los dígitos, el «CCTV-» ya está puesto.
3. **Ve el caso que va a atender:** la descripción, la ubicación, la comuna y el soporte (si
   hay). Nada más: ni quién lo registró, ni a quién se le pasó, ni la entidad.
4. Al comienzo del paso de evidencias, antes de las fotos, responde **«¿Se hizo la derivación?»**
   (obligatoria, **Sí** o **No**; v1.5, ver punto 13).
5. Sube las **evidencias**: la **#1 obligatoria**, la #2 y la #3 opcionales. Cada una es una
   foto con el sello de fecha, hora y ubicación tomada en el momento, o una imagen del
   dispositivo (el mismo campo de derivaciones, RN-13).
6. Si quiere, escribe la **justificación en caso de no cumplir** (opcional).
7. Pulsa **Enviar atención**.

- **Ver el caso es la misma excepción de derivaciones (RN-48):** solo después de la cédula
  activa y en turno y del número exacto de un caso **Abierto** del mismo componente. La
  consulta va por POST, con el mismo límite de intentos (10 cada 10 min por IP y por cédula) y
  queda auditada. El soporte se abre por una dirección firmada que vence a los 10 min, sin
  caché. El servidor revalida todo al enviar y nada se guarda en el navegador.
- **Nunca datos personales** (RN-15): de la persona de campo, solo el saludo recortado; del
  caso, solo los cuatro datos del punto 3.
- Un número que no existe, de otro componente, ya atendido, cerrado o anulado recibe **el mismo
  mensaje**: «No hay un caso abierto con ese número», y no muestra nada. Hay límite de intentos
  y cada consulta y cada envío quedan en la auditoría (cédula, número, IP).
- **Quién puede atenderlo (v1.1):**
  - **Con persona asignada,** solo esa persona. Con otra cédula (válida y en turno) y el número
    de ese caso, el enlace responde «**Este caso está asignado a otra persona**», no muestra nada
    del caso y no dice a quién está asignado. Queda en la auditoría como las demás consultas.
  - **Sin persona asignada,** cualquier persona de campo del componente en turno (como en v1.0).
  - Si la asignada no puede atenderlo (no está en turno, se desactivó, no llegó), la oficina la
    quita o la cambia con «Corregir» (punto 7).
  - La ficha muestra las dos: a quién se le pasó («Sin asignar» si no hubo) y quién lo atendió.
- **Nodo (v1.1):** si el caso se registró **sin nodo**, al atenderlo toma **el nodo de la
  persona que lo atiende** (el de su registro de persona de campo). Si se registró **con
  nodo**, se respeta aunque quien atienda sea de otro. Si quien atiende no tiene nodo, el caso
  queda «Sin nodo» (ver PA-12).
- Un caso **se atiende una sola vez**. Si dos envíos llegan juntos, el segundo recibe «Este
  caso ya fue atendido» y sus fotos no quedan guardadas.

### 6. Tiempos (solo para trazabilidad)

- **Hora de respuesta:** la del servidor en el momento del envío. Nadie la escribe.
- **Tiempo de respuesta:** hora de respuesta menos fecha y hora del requerimiento, en horas y
  minutos («1 h 25 min»).
- **No hay meta de tiempo**, ni «vencido», ni avisos por tiempo. La justificación nunca se
  exige.

### 7. Cerrar, corregir y anular

- **Cerrar:** solo un caso **Atendido**. Lo cierra el responsable, Coordinación o
  Administración, después de revisar las evidencias. Queda quién y cuándo.
- **Cerrar sin enlace (v1.2):** un caso **Abierto** lo puede cerrar directamente el
  responsable, Coordinación o Administración, sin que nadie lo atienda por el enlace (se
  resolvió desde la central, la persona no pudo enviar el formulario…). En la ficha, botón
  **«Cerrar sin enlace»**, con:

  | Campo | Obligatorio | Cómo |
  |---|---|---|
  | Hora de respuesta | Sí | Fecha y hora; por defecto, ahora. No futura ni antes del requerimiento |
  | Quién lo atendió | No | Persona de campo activa del componente, **por cédula** (la misma búsqueda del registro); viene puesta la asignada si hay. No tiene que estar en turno. Vacío: «Atendido desde la oficina» |
  | Motivo | Sí | Por qué se cierra sin el enlace, hasta 1000 caracteres |
  | Justificación en caso de no cumplir | No | Como en el enlace |
  | ¿Se hizo la derivación? (v1.5) | Sí | Sí o No, como en el enlace |

  El caso pasa **directo a Cerrado**: queda la hora de respuesta, el tiempo de respuesta
  (cuenta en el reporte como los demás), quién lo atendió (si se dio), el nodo (el del caso
  o, si no tenía, el de quien lo atendió) y quién lo cerró, cuándo y con qué motivo. La ficha
  lo muestra como **«Cerrado sin enlace»** con el motivo. Las evidencias se completan después
  desde sus tarjetas en la ficha (DOC-34), por quienes ven las imágenes.
- **Pasarlo a otra persona:** ya existe: «Corregir» cambia o quita la persona asignada (v1.1).
  El responsable elige en cada caso: pasarlo o cerrarlo sin enlace.
- **Corregir:** mientras el caso no esté cerrado ni anulado, quienes registran corrigen los
  datos del registro y la justificación. Cambiar la fecha y hora del requerimiento exige
  **motivo**, no puede quedar futura ni después de la hora de respuesta, y recalcula el tiempo.
  La hora de respuesta y las evidencias no se cambian. **En un caso Atendido también se
  corrige la respuesta a «¿Se hizo la derivación?» (v1.5, PA-15).** **La persona asignada se puede quitar
  (dejar vacía) o cambiar por otra cédula**, con la misma búsqueda del registro; el nodo
  también se puede quitar o cambiar. Cada corrección queda en la auditoría con
  el valor anterior y el nuevo.
- **Anular:** Coordinación o Administración, con **motivo obligatorio**, en cualquier estado
  menos anulado. El caso no se borra: queda «Anulado», con quién, cuándo y por qué, y sale de
  los reportes. Sus archivos se conservan.

### 8. Estados

| Estado | Qué significa | Puede pasar a | Quién lo cambia |
|---|---|---|---|
| Abierto | Registrado, espera la atención | Atendido, Cerrado (v1.2), Anulado | A Atendido: la persona de campo (por el enlace). A Cerrado, sin enlace: responsable, Coordinación, Administración. A Anulado: Coordinación, Administración |
| Atendido | Se envió la atención; el tiempo quedó fijo | Cerrado, Anulado | A Cerrado: responsable, Coordinación, Administración. A Anulado: Coordinación, Administración |
| Cerrado | Revisado y terminado | Anulado | Coordinación, Administración |
| Anulado | Retirado con motivo; no cuenta en reportes | — | — |

### 9. Lista y ficha

- **Lista:** número, estado, entidad, fecha del requerimiento, comuna, nodo, a quién se le
  pasó, tiempo de respuesta. Filtros: estado, entidad, comuna, nodo y rango de fechas del
  requerimiento. Paginada como la de casos (25, 50, 100). Sin persona asignada se lee «Sin
  asignar»; sin nodo, «Sin nodo». Un caso sin nodo no sale al filtrar por un nodo hasta que
  se atiende y toma el de quien lo atendió.
- **Ficha:** todos los campos; quién lo registró y cuándo; quién lo atendió (cédula, nombre,
  cargo) y cuándo; **si se hizo la derivación (Sí, No o «—»; v1.5)**; quién lo cerró o anuló y cuándo; el soporte y las evidencias, que se abren
  por un control con permiso y auditoría (RN-06).
- **Las imágenes** (soporte y evidencias) dentro de la aplicación las ven **solo** los
  responsables de Seguridad CCTV y Coordinación y Administración del componente: quedan en la
  carpeta «Seguridad CCTV · Calle», con custodia del grupo de responsables. Edición sin la
  casilla ve la ficha sin abrir las imágenes. En el enlace, quien atiende ve solo el soporte
  del caso que atiende.

### 10. Reporte ejecutivo

Pantalla «Seguridad CCTV → **Reporte**», con rango de fechas del requerimiento (por defecto,
el mes en curso). Los anulados no cuentan.

- **Estados:** casos abiertos, atendidos y cerrados, y el total.
- **Tiempos de respuesta** (de los atendidos y cerrados): promedio, mediana, mínimo y máximo,
  en horas y minutos.
- **Por entidad:** cantidad de casos de cada una, con su tiempo promedio.
- **Por comuna:** cantidad de casos de cada comuna, con su tiempo promedio.

**Excel**, como el de derivaciones (encabezado negro, fotos dentro de sus celdas): una hoja
«Casos» con una fila por caso del rango y todas las columnas de la ficha (v1.5: la columna
**«¿Se hizo la derivación?»** va siempre la última de la hoja, con Sí, No o «—»), y una hoja «Resumen»
con las cifras de la pantalla.

**Nodo en el reporte (v1.1):** el reporte no agrupa por nodo (cuenta por estado, entidad y
comuna), así que la asignación opcional no cambia sus cifras. En la hoja «Casos» del Excel,
la columna de nodo dice «Sin nodo» y la de persona asignada «Sin asignar» cuando están
vacías; un caso registrado sin nodo muestra el de quien lo atendió una vez atendido.

### 11. Ajustes para la salida a producción (v1.3)

Pedido de Edwar, 2026-12-02, para que Freddy registre casos desde el 3 de diciembre.

- **Punto crítico del caso.** Al registrar (y al corregir) hay un campo **«Punto crítico»
  (opcional)**: la lista de puntos críticos activos del componente y, al final, **«Otro»**.
  Con «Otro» aparece «¿Cuál?», obligatorio, para escribirlo a mano (las atenciones suelen pasar
  fuera de los puntos críticos). «Ubicación» y «Comuna» siguen igual. La ficha y la hoja «Casos»
  del Excel muestran el punto crítico, el texto escrito con «Otro», o «Sin punto crítico». Los
  casos anteriores quedan sin punto crítico.
- **Nodo al asignar por cédula.** En el registro y en «Corregir», cuando la cédula escrita es de
  una persona de campo válida, además de su nombre la pantalla **pone su nodo en «Nodo que
  atiende»** si ese campo está vacío. Se puede cambiar. Si la persona no tiene nodo, el campo
  queda como estaba.
- **Nodo en el enlace de atención (/c).** El nodo se toma solo: el del caso; si no tiene, el de
  la persona que atiende. **Si ninguno tiene nodo, el enlace muestra la lista de nodos activos
  del componente y elegir uno es obligatorio.** Reemplaza el «Sin nodo» de PA-12 para los casos
  atendidos por el enlace (un caso cerrado sin enlace por alguien sin nodo puede seguir «Sin
  nodo»).
- **Aviso por la campana.** Cuando terreno atiende un caso por el enlace, llega un aviso a los
  **responsables de Seguridad CCTV del componente y a su Coordinación** (y al coordinador líder,
  como los demás avisos): «Caso CCTV n.º N atendido por Nombre», con enlace a la ficha. En
  Notificaciones hay una pestaña nueva **«Seguridad CCTV»**.
- **Avisos por componente.** Ya está construido en DOC-25 (CA-12): cada aviso llega solo a los
  usuarios del componente del registro y al coordinador líder, así que Básica no ve lo de Calle
  ni al revés. Llega a producción con DOC-25; el aviso nuevo sigue la misma regla.

### 12. Reporte de trazabilidad: filtros, Excel con enlaces y ZIP con las imágenes (v1.4)

Pedido de Edwar (2026-12-14): que el reporte de Seguridad CCTV funcione como el de derivaciones.
Cambia la parte del Excel de §10 y agrega filtros y un ZIP.

- **Filtros** en la pantalla «Reporte», los mismos para las cifras, el Excel y el ZIP:
  fechas del requerimiento (por defecto, el mes en curso), estado (Abiertos, Atendidos, Cerrados
  o Anulados; sin elegir, todos menos los anulados), entidad, comuna (o «Sin comuna»), nodo y una
  búsqueda por código («CCTV-12» o «12»), cédula o nombre de quien atendió, descripción,
  ubicación o la entidad o el punto crítico escritos con «Otra/Otro». Las cifras de la pantalla y
  de la hoja «Resumen» nunca cuentan los anulados (§10), aunque el filtro los pida.
- **Excel con enlaces, sin fotos dentro.** Las columnas de soporte y evidencias llevan un enlace
  «Ver imagen» a Documenta: abre solo con sesión y con el permiso de CA-19, y cada apertura queda
  en la auditoría («Abrió una imagen de un caso de Seguridad CCTV»). A quien no puede ver
  imágenes la celda le dice «Con archivo», sin enlace. Ya no se incrustan miniaturas: era lo que
  hacía pesado el archivo.
- **Columnas de trazabilidad**, al final para no mover las de siempre: quién lo registró y
  cuándo, quién lo cerró, el motivo del cierre sin enlace (C-08), y quién lo anuló, cuándo y por
  qué.
- **«Excel + imágenes (ZIP)»**, solo para quien puede ver imágenes (CA-19): el Excel y una
  carpeta por caso («CCTV-007 2026-12-03») con el soporte y las evidencias que tenga, con su
  extensión. En el Excel del ZIP cada imagen se ve como miniatura en su celda y su «Ver imagen»
  abre la imagen de la carpeta del caso (enlace relativo: funciona sin internet ni sesión, con el
  ZIP descomprimido); el Excel suelto sigue con el enlace a Documenta. Para que un rango grande
  salga completo:
  - se cuenta antes cuánto pesan y cuántos archivos son; si pasan del tope
    (`config('repositorio.zip_reportes')`: 1.024 MB y 3.000 archivos por defecto), no se arma:
    la pantalla dice cuánto pesa el rango y pide acortar las fechas o filtrar;
  - las imágenes se guardan sin volver a comprimirlas y se leen del disco al cerrar el ZIP, sin
    cargarlas todas en memoria; el servidor tiene hasta 5 minutos para armarlo;
  - una imagen que falta en el disco no detiene la descarga: se salta.
  - cada descarga del ZIP queda en la auditoría con los filtros, la cantidad de casos y de
    archivos.

### 13. Pregunta «¿Se hizo la derivación?» (v1.5)

Pedido de Edwar, 2026-12-15, a pedido de un usuario.

- **En el enlace**, al comienzo del paso «Evidencias» y antes de las fotos, hay una pregunta
  **obligatoria** con una lista de dos opciones: **Sí** y **No**. Sin respuesta no se envía
  la atención, ni con un envío directo al servidor.
- Con **«No» no se pide nada más**; con «Sí» tampoco: es solo un dato.
- **No crea ni enlaza un caso del módulo Derivaciones.** Es únicamente un dato del caso Seguridad CCTV.
- **Se ve** en la ficha del caso y en una columna nueva, la última de la hoja «Casos» del Excel.
- **«Cerrar sin enlace»** (oficina) también la pregunta, para que los casos cerrados la tengan.
- **Casos anteriores:** los ya atendidos o cerrados antes de este cambio quedan sin respuesta y
  se ven como «—». «Cerrar caso» (el de un caso Atendido) no la pregunta: un caso atendido
  antes del cambio y cerrado después sigue en «—» (PA-16).
- «Corregir» permite cambiar la respuesta mientras el caso esté Atendido (PA-15); en Abierto
  no hay respuesta, y Cerrado o Anulado no se corrigen. Cada cambio queda auditado.
- No cambia el reporte en pantalla ni el «Resumen».

## Preguntas abiertas

Todas resueltas por Edwar al aprobar (2026-11-27). PA-02, PA-03 y PA-05 cambian en v1.1.
PA-13 a PA-18 (v1.5), aprobadas por Edwar como estaban propuestas (2026-12-15).

| PA | Pregunta | Respuesta | Bloquea |
|---|---|---|---|
| PA-01 | ¿Cómo se ve el número de caso? | Confirmada: **CCTV-001**, consecutivo por dependencia, aparte de DC | No |
| PA-02 | ¿«A quién se le pasa la novedad» es una persona de campo de la lista o texto libre? | **Cambia (v1.1):** opcional. Persona de campo activa del componente, buscada **por cédula** (no lista: ~430 personas); se puede dejar vacía | No |
| PA-03 | ¿Solo puede atender la persona a quien se le pasó la novedad? | **Cambia (v1.1):** con persona asignada, solo ella; con otra cédula, «Este caso está asignado a otra persona», sin decir a quién. Sin asignada, cualquier persona de campo del componente en turno. La oficina quita o cambia la asignación con «Corregir» | No |
| PA-04 | ¿El enlace debe mostrar la descripción y el soporte del caso, como en derivaciones? | **Cambia: sí.** Después de cédula en turno y número de caso, muestra la descripción, la ubicación, la comuna y el soporte (si hay). Nunca datos personales. Entra en la misma excepción de derivaciones (RN-48) | No |
| PA-05 | ¿El nodo lo elige quien registra o la persona de campo al atender? | **Cambia (v1.1):** quien registra, opcional. Si se deja vacío, al atender el caso toma el nodo de la persona que lo atiende; si se registró con nodo, se respeta | No |
| PA-06 | ¿Quién atiende debe estar en turno? | Sí, como en derivaciones (RN-43) | No |
| PA-07 | ¿Edición sin la casilla ve el módulo? ¿Y Lectura? | Edición consulta (lista, ficha, reporte); Lectura no entra | No |
| PA-08 | ¿Las fotos pueden venir de la galería o solo de la cámara? | Las dos, como en derivaciones | No |
| PA-09 | ¿Dónde quedan los archivos y quién ve las imágenes? | Confirmada: carpeta «Seguridad CCTV · Calle» con custodia del grupo de responsables. Las ven solo los responsables, Coordinación y Administración del componente; en el enlace, quien atiende ve solo el soporte de su caso | No |
| PA-10 | ¿Cuánto tiempo se guardan las imágenes de cámaras? (constitución V, Ley 1581) | El mismo plazo que se defina para las fotos de turnos (PA-10 del dominio) | No |
| PA-11 | ¿Se avisa por la campana al atender un caso? | No en esta versión; la lista filtra «Atendido» (ver C-01) | No |
| PA-12 | (v1.1) Si el caso no tiene nodo y quien lo atiende tampoco tiene nodo en su registro, ¿qué pasa? | **Propuesta:** se atiende igual y el caso queda «Sin nodo»; la oficina puede ponerlo con «Corregir» mientras no esté cerrado. Pendiente de confirmar por Edwar | No |
| PA-13 | (v1.5) ¿La pregunta «¿Se hizo la derivación?» es obligatoria en el enlace? ¿Y los casos ya atendidos? | Obligatoria en el enlace (Sí o No, sin respuesta no se guarda). Los casos ya atendidos quedan sin respuesta y se ven como «—» | No |
| PA-14 | (v1.5) Con «No», ¿se pide algo más (motivo)? | No, nada más | No |
| PA-15 | (v1.5) ¿«Corregir» puede cambiar la respuesta de un caso Atendido si se marcó mal? | Sí, mientras esté Atendido (no en Cerrado ni Anulado), con auditoría. Es lo más coherente: la justificación, otro dato de la atención, ya se corrige así | No |
| PA-16 | (v1.5) Un caso atendido antes del cambio y cerrado después con «Cerrar caso», ¿queda en «—»? | Sí. Contradice en parte «todos los casos cerrados la tengan» (PA-17); la oficina puede llenarla con «Corregir» antes de cerrar | No |
| PA-17 | (v1.5) ¿«Cerrar sin enlace» también la pregunta? | Sí, obligatoria, para que los casos cerrados sin enlace la tengan | No |
| PA-18 | (v1.5) ¿Dónde se ve la respuesta? | En la ficha y en una columna nueva al final de la hoja «Casos» del Excel (siempre la última) | No |

## Criterios de aceptación

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | El módulo sale en «Atención territorial» solo en un componente que lo tiene encendido; sin él, la lista, la ficha, el reporte y el Excel dan «No tienes permiso», también por dirección directa | Por construir |
| CA-02 | Un caso de otro componente no sale en la lista, el reporte ni el Excel, y su ficha da «No encontrado» o «No tienes permiso» | Por construir |
| CA-03 | Coordinación y Administración marcan la casilla «Responsable de Seguridad CCTV»; Edición no puede marcarla; el cambio queda auditado | Por construir |
| CA-04 | Edición con la casilla registra, comparte el enlace y cierra; Edición sin la casilla solo consulta; Lectura no entra; la casilla no da ningún permiso fuera del módulo | Por construir |
| CA-05 | Registrar exige entidad (y el texto con «Otras»), fecha y hora no futura, descripción, ubicación y comuna de la lista; el soporte es opcional y solo imagen. (v1.1: la persona de campo y el nodo pasan a opcionales, ver CA-20) | Por construir (ajuste en CCTV-13) |
| CA-06 | Cada caso recibe CCTV-NNN consecutivo y sin repetir, independiente de DC; el doble envío del formulario devuelve el mismo caso | Por construir |
| CA-07 | En el enlace, una cédula no registrada, inactiva o fuera de turno no atiende ni ve ningún caso; con una válida solo se ve el saludo recortado. Con cédula válida y el número de un caso Abierto del componente se ven la descripción, la ubicación, la comuna y el soporte (si hay), y nada más: ni la entidad, ni quién registró, ni a quién se le pasó, ni datos personales | Por construir |
| CA-08 | Un número inexistente, de otro componente, atendido, cerrado o anulado recibe el mismo mensaje y no muestra nada del caso; la consulta va por POST con límite de 10 cada 10 min por IP y por cédula; cada consulta y cada envío quedan auditados | Por construir |
| CA-18 | El soporte en el enlace se abre solo por una dirección firmada que vence a los 10 min, sin caché, y solo el del caso consultado; vencida o de otro caso, no abre | Por construir |
| CA-19 | Dentro de la aplicación, el soporte y las evidencias los abren solo el responsable de Seguridad CCTV, Coordinación y Administración del componente; Edición sin la casilla ve la ficha pero no abre las imágenes, tampoco por dirección directa ni por el repositorio | Por construir |
| CA-09 | Atender exige la evidencia #1; la #2, la #3 y la justificación son opcionales; el caso pasa a Atendido con la hora del servidor y quién lo atendió | Por construir |
| CA-10 | El tiempo de respuesta es la hora de respuesta menos la del requerimiento y se muestra en horas y minutos; no hay meta, «vencido» ni justificación exigida | Por construir |
| CA-11 | Un caso no se atiende dos veces; el segundo envío recibe «Este caso ya fue atendido» y no deja archivos guardados | Por construir |
| CA-12 | Solo un caso Atendido se cierra, y solo lo cierran el responsable, Coordinación o Administración | Por construir |
| CA-13 | Corregir la fecha del requerimiento exige motivo, no acepta una fecha futura ni posterior a la respuesta, recalcula el tiempo y audita el antes y el después; un caso cerrado o anulado no se corrige | Por construir |
| CA-14 | Anular exige motivo y es solo de Coordinación y Administración; el caso no se borra, queda Anulado y sale de los reportes | Por construir |
| CA-15 | Registrar, corregir, cerrar, anular, atender y abrir un archivo dejan auditoría | Por construir |
| CA-16 | El reporte, en el rango de fechas, da abiertos, atendidos, cerrados, la cantidad por entidad y por comuna, y el promedio, la mediana, el mínimo y el máximo del tiempo (con un caso de prueba de tiempos conocidos) | Por construir; verificar la consulta también contra MySQL |
| CA-17 | El Excel trae la hoja «Casos» con una fila por caso del rango (sin anulados) y la hoja «Resumen» con las mismas cifras de la pantalla | Por construir |
| CA-20 | (v1.1) Se registra un caso sin persona asignada y sin nodo; si se dan, la persona tiene que ser de campo, activa y del componente, y el nodo activo del componente; la lista, la ficha y el Excel muestran «Sin asignar» y «Sin nodo» | Por construir (CCTV-13) |
| CA-21 | (v1.1) La persona se asigna escribiendo su cédula: con una cédula de una persona de campo activa del componente se muestra su nombre y se asigna; con una inexistente, inactiva o de otro componente no se asigna y se dice por qué, sin mostrar nombres de otro componente. No hay lista desplegable de personas | Por construir (CCTV-13) |
| CA-22 | (v1.1) Con persona asignada, solo ella atiende por el enlace. Otra cédula válida y en turno, con el número de ese caso Abierto, recibe «Este caso está asignado a otra persona», no ve nada del caso (ni el nombre ni la cédula de la asignada) y no puede enviar la atención, tampoco con un POST directo; la consulta queda auditada | Por construir (CCTV-13) |
| CA-23 | (v1.1) Sin persona asignada, cualquier persona de campo del componente en turno ve el caso y lo atiende (lo de CA-07 a CA-09 sigue igual) | Por construir (CCTV-13) |
| CA-24 | (v1.1) Un caso registrado sin nodo, al atenderse, queda con el nodo de la persona que lo atendió; uno registrado con nodo conserva el suyo aunque lo atienda alguien de otro nodo | Por construir (CCTV-13) |
| CA-25 | (v1.1) «Corregir», mientras el caso no esté cerrado ni anulado, quita la persona asignada (después la atiende cualquiera en turno) o la cambia por otra cédula (después solo la nueva atiende); también quita o cambia el nodo. Cada cambio queda auditado con el antes y el después | Por construir (CCTV-13) |
| CA-26 | (v1.2) El responsable, Coordinación y Administración cierran sin enlace un caso Abierto con hora de respuesta (no futura ni antes del requerimiento) y motivo; Edición sin la casilla y Lectura no; un caso Atendido, Cerrado o Anulado no se cierra sin enlace | Hecha: `CerrarSinEnlaceTest::test_ca26_…` |
| CA-27 | (v1.2) Cerrado sin enlace, el caso queda Cerrado con su tiempo de respuesta, quién lo atendió (si se dio, persona de campo activa del componente por cédula, sin exigir turno), el nodo del caso o el de esa persona, y el motivo; la ficha dice «Cerrado sin enlace»; cuenta en los tiempos del reporte; queda en la auditoría | Hecha: `CerrarSinEnlaceTest::test_ca27_…` |
| CA-28 | (v1.2) Si mientras se cierra sin enlace la persona de campo envía la atención por el enlace, gana el primero: el segundo recibe «Este caso ya fue atendido» (o «ya fue cerrado») y no deja nada guardado | Hecha: `CerrarSinEnlaceTest::test_ca28_…` |
| CA-29 | (v1.3) El punto crítico es opcional; se elige de los puntos críticos activos del componente o «Otro» con «¿Cuál?» obligatorio; un punto de otro componente o inactivo se rechaza; la ficha y el Excel lo muestran o dicen «Sin punto crítico» | Construido (CCTV-15) · `PuntoCriticoYNodoPorCedulaTest` |
| CA-30 | (v1.3) Al escribir la cédula de una persona de campo válida con nodo, «Nodo que atiende» vacío se llena con su nodo; si ya tenía uno elegido no se cambia | Construido (CCTV-15) · `PuntoCriticoYNodoPorCedulaTest` |
| CA-31 | (v1.3) En el enlace, si el caso no tiene nodo y la persona que atiende tampoco, se pide elegir un nodo activo del componente y sin él no se guarda; si alguno tiene nodo, no se pregunta y el caso queda con el del caso o el de la persona | `NodoEnEnlaceYAvisoTest::test_ca31_*` |
| CA-32 | (v1.3) Al atender por el enlace llega un aviso a los responsables de Seguridad CCTV y a la Coordinación del componente del caso (y al coordinador líder), no a otros componentes, con enlace a la ficha, en la pestaña «Seguridad CCTV» de Notificaciones | `NodoEnEnlaceYAvisoTest::test_ca32_*` |
| CA-33 | (v1.4) Los filtros (fechas, estado, entidad, comuna o «Sin comuna», nodo y búsqueda por código, cédula, nombre o texto) cambian la lista de la hoja «Casos» y la del ZIP; sin estado, no salen anulados; con «Anulados», solo ellos; las cifras nunca cuentan anulados | Construido · `ReporteTrazabilidadTest` |
| CA-34 | (v1.4) En el Excel, el soporte y las evidencias son un enlace «Ver imagen» a la ruta de la ficha, que pide sesión y permiso (CA-19) y deja auditoría; sin permiso, la celda dice «Con archivo» y no hay enlace; el Excel no trae imágenes incrustadas | Construido · `ExcelTest`, `ReporteTrazabilidadTest` |
| CA-35 | (v1.4) La hoja «Casos» trae, al final, quién registró y cuándo, quién cerró, el motivo del cierre sin enlace, y quién anuló, cuándo y por qué | Construido · `ReporteTrazabilidadTest` |
| CA-36 | (v1.4) El ZIP trae el Excel y una carpeta por caso con sus archivos; en ese Excel, cada imagen es una miniatura con el enlace «Ver imagen» a su archivo dentro del ZIP; lo descargan el responsable, Coordinación y Administración; Edición sin la casilla y Lectura reciben prohibido; cada descarga deja auditoría | Construido · `ReporteTrazabilidadTest` |
| CA-37 | (v1.4) Si el rango pasa del tope de MB o de archivos, no se arma el ZIP: se vuelve al reporte con el mensaje de cuánto pesa y que se acorte el rango | Construido · `ReporteTrazabilidadTest` |
| CA-38 | (v1.5) En el enlace, el paso «Evidencias» muestra al comienzo «¿Se hizo la derivación?» con Sí y No; sin elegir no se envía, y un envío directo al servidor sin respuesta o con otro valor se rechaza y no guarda nada | Construido · `PreguntaDerivacionTest` |
| CA-39 | (v1.5) Con Sí o con No, la atención se guarda y no se pide nada más; la respuesta queda en el caso y no crea ni enlaza un caso de Derivaciones | Construido · `PreguntaDerivacionTest` |
| CA-40 | (v1.5) La ficha muestra Sí, No o «—» (casos sin respuesta); en el Excel la columna «¿Se hizo la derivación?» es la última de la hoja «Casos» | Construido · `PreguntaDerivacionTest` |
| CA-41 | (v1.5) «Cerrar sin enlace» exige la respuesta Sí o No; «Cerrar caso» no la pide y deja «—» en un caso atendido antes del cambio | Construido · `PreguntaDerivacionTest` |
| CA-42 | (v1.5) «Corregir» cambia la respuesta en un caso Atendido y deja auditado el antes y el después; en Abierto, Cerrado o Anulado no | Construido · `PreguntaDerivacionTest` |

## Reglas que cambian

- **RN-01:** los casos de Seguridad CCTV se suman a los datos que cada componente ve solo suyos.
- **RN-43:** atender un caso de Seguridad CCTV también exige estar en turno.
- **RN-48:** la excepción deja de ser solo de derivaciones. Queda: «Es la única vez que la
  vía pública muestra contenido de un caso, y solo en el enlace de derivaciones **y en el de
  Seguridad CCTV**». Con las mismas condiciones (cédula activa y en turno, número exacto de un
  caso abierto del mismo componente, mismo mensaje para todo lo demás, POST con límite, cada
  consulta auditada, soporte por dirección firmada de 10 min sin caché, revalidación al enviar,
  nada en el navegador). En Seguridad CCTV se muestra solo la descripción, la ubicación, la
  comuna y el soporte.
- **RN-49:** se agrega el módulo **Seguridad CCTV** (clave `seguridad_cctv`), encendido en Calle.
- **RN-67 (nueva). Seguridad CCTV: quién registra y quién cierra.** Registran, corrigen y
  cierran quienes tienen «Responsable de Seguridad CCTV» (con rol Edición o mayor),
  Coordinación y Administración del componente; anulan, con motivo, Coordinación y
  Administración. La casilla la marcan Coordinación o Administración y no da poder fuera del
  módulo. Atiende cualquier persona de campo del componente en turno, por el enlace. Las
  imágenes del caso las ven solo los responsables, Coordinación y Administración.
  **v1.1 cambia RN-67:** «Atiende, por el enlace y en turno, la persona de campo asignada al
  caso; si no hay asignada, cualquier persona de campo del componente. La asignación es
  opcional, se hace por cédula y la oficina la quita o la cambia con "Corregir". Un caso sin
  nodo toma, al atenderse, el nodo de quien lo atiende».
- **RN-68 (nueva). Seguridad CCTV: tiempo sin meta.** La fecha y hora del requerimiento la
  escribe quien registra (no futura); la hora de respuesta es la del servidor al enviar la
  atención. El tiempo de respuesta es solo trazabilidad: no hay meta, vencimiento ni avisos.
  **v1.2 cambia RN-68:** «…la hora de respuesta es la del servidor al enviar la atención por
  el enlace o, si el caso se cierra sin enlace, la que escribe quien lo cierra (no futura ni
  antes del requerimiento)».
- **v1.2 cambia RN-67:** se agrega «Un caso Abierto lo pueden cerrar sin enlace, con motivo,
  quienes cierran (responsable, Coordinación y Administración)».
- **v1.5 cambia RN-67:** se agrega «Quien atiende por el enlace, y quien cierra sin enlace,
  responde si se hizo la derivación (Sí o No); es solo un dato del caso Seguridad CCTV».
  RN-68 no cambia.
- **Glosario:** «Caso CCTV», «Responsable de Seguridad CCTV» y el tipo de enlace «Seguridad
  CCTV» en «Enlace por cédula».
- **Estados del dominio:** se agrega la tabla «Caso de Seguridad CCTV» (punto 8).

No cambian RN-29 a RN-36: Derivaciones sigue igual (RN-48 solo suma el enlace de Seguridad
CCTV; para derivaciones nada cambia).

## Decisiones (Edwar, 2026-11-27)

- Módulo aparte, muy parecido a Derivaciones, en «Atención territorial», encendido por
  componente.
- Cierra quien tiene la casilla «Responsable de Seguridad CCTV», y también Coordinación y
  Administración. La casilla solo da poder sobre este módulo.
- Registran quien tiene la casilla y Coordinación y Administración, y comparten un enlace para
  que la persona en territorio atienda con su cédula y el número del caso.
- No hay tiempo meta: el tiempo es solo trazabilidad; la justificación es opcional.
- Evidencias con sello de fecha, hora y ubicación: la #1 obligatoria, la #2 y la #3 opcionales.
- Al aprobar: el enlace sí muestra el caso a quien va a atender (descripción, ubicación, comuna
  y soporte), en la misma excepción RN-48 de derivaciones, nunca datos personales (PA-04). Las
  imágenes en la aplicación, solo responsables, Coordinación y Administración (PA-09).
  CCTV-001 por dependencia (PA-01). Atiende cualquier persona de campo del componente en
  turno (PA-03). Las demás PA, con su respuesta por defecto.
- **v1.1:** persona a quien se le pasa y nodo son opcionales al registrar. La persona se asigna
  buscando por cédula (no lista: ~430 personas de campo en producción). Con persona asignada,
  solo ella atiende; con otra cédula, «Este caso está asignado a otra persona», sin revelar a
  quién. Sin asignada, atiende cualquiera del componente en turno. Si la asignada no puede, la
  oficina la quita o la cambia con «Corregir». Sin nodo, el caso toma el nodo de quien lo
  atiende; con nodo, se respeta (PA-02, PA-03 y PA-05 cambian).

## Candidatos para la siguiente versión

| C | Candidato |
|---|---|
| C-01 | Aviso por la campana al responsable cuando un caso queda Atendido |
| C-02 | Alertas por tiempo (por ejemplo, un caso abierto más de N horas), si se fija una meta |
| C-04 | Comentarios en la ficha, como en los casos de derivación (DOC-23) |
| C-05 | Reabrir un caso cerrado, con motivo |
| C-06 | ~~Cierre a mano en contingencia por el superadministrador~~ → entra en v1.2 como «Cerrar sin enlace», para responsable, Coordinación y Administración |
| C-08 | ~~(v1.2) Columna «Cerrado sin enlace» y su motivo en el Excel~~ → entra en v1.4 (§12) |
| C-07 | Gráficas en el reporte (por mes, por entidad) |
| C-09 | (v1.5) Contar en el reporte cuántos casos tuvieron derivación; pedir motivo con «No»; que «Cerrar caso» exija la respuesta |

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.1 | 2026-11-27 | Borrador con el pedido y las decisiones de Edwar |
| 1.0 | 2026-11-27 | Aprobada por Edwar. PA-04 cambia: el enlace muestra el caso (excepción RN-48, se agregan CA-18 y la propuesta de cambio a RN-48; se retira C-03). PA-09: imágenes solo para responsables, Coordinación y Administración (CA-19). PA-01 y PA-03 confirmadas; las demás PA con su respuesta por defecto |
| 1.1 | 2026-11-27 | Aprobada por Edwar. Persona asignada y nodo opcionales; asignación por cédula; con asignada solo ella atiende («Este caso está asignado a otra persona»); sin asignada, cualquiera en turno; sin nodo toma el de quien atiende; «Corregir» quita o cambia la asignación. Cambian PA-02, PA-03, PA-05, CA-05 y RN-67; nuevas PA-12 (propuesta, no bloquea) y CA-20 a CA-25. Se construye en CCTV-13 (incluye el manual) |
| 1.3 | 2026-12-02 | Aprobada por Edwar. Pedido de Edwar para la salida a producción: punto crítico con «Otro», nodo de la persona al asignar por cédula, nodo obligatorio en el enlace cuando falta, aviso «Seguridad CCTV» por la campana. Nuevas CA-29 a CA-32; PA-12 cambia para el enlace |
| 1.4 | 2026-12-14 | Aprobada por Edwar (2026-12-14). Pedido de Edwar: reporte de trazabilidad como el de derivaciones (§12): filtros, Excel con enlaces en vez de fotos incrustadas, columnas de trazabilidad (entra C-08) y «Excel + imágenes (ZIP)» con tope de peso. Nuevas CA-33 a CA-37. Ajuste del mismo día, al probarla: el Excel del ZIP trae la miniatura y el enlace a la imagen del ZIP (CA-36) |
| 1.5 | 2026-12-15 | Aprobada por Edwar, con PA-13 a PA-18 como estaban propuestas. Pedido de Edwar: pregunta obligatoria «¿Se hizo la derivación?» (Sí/No) al atender por el enlace y al cerrar sin enlace; se ve en la ficha y al final de la hoja «Casos». Nuevas PA-13 a PA-18, CA-38 a CA-42, C-09; cambia RN-67 |
| 1.2 | 2026-11-30 | Aprobada por Edwar, con las recomendaciones (Excel en C-08). Pedido de Edwar: el responsable (Freddy) puede pasar un caso abierto a otra persona (ya existe con «Corregir») o cerrarlo él mismo. Nuevo «Cerrar sin enlace» para un caso Abierto: hora de respuesta, quién lo atendió opcional por cédula, motivo obligatorio; pasa directo a Cerrado y las evidencias se completan desde las tarjetas (DOC-34). Cambian RN-67, RN-68 y la tabla de estados; nuevas CA-26 a CA-28; C-06 entra; nuevo C-08 |
