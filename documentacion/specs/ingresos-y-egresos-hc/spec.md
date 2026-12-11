# Spec: Ingresos y egresos de Usuarios HC · estadías, sedes y capacidad

| | |
|---|---|
| Historia | DOC-27 |
| Tipo | Historia de usuario · módulo nuevo · propone RN-57 a RN-61 · la 1.2 cambia RN-13, RN-49, RN-55 y RN-56 y agrega RN-69 y RN-70 |
| Estado | **Aprobada** (v1.2: Básica como trazabilidad y foto al ingresar, F-13 D-34 y D-35). La 1.0 y la 1.1, **construidas** (IYE-01 a IYE-10 y UHC-19 a UHC-22). Falta: la verificación en MySQL y el recorrido en el servidor de pruebas (IYE-11, Edwar); lo de la 1.2 (IYE-16 a IYE-23, José); la foto de egreso y los diagnósticos de ingreso (IYE-13 e IYE-14, recortadas para después del 15/12/2026); el manual (IYE-15). A producción junto con DOC-26 y tras PA-01 y PA-09 |
| Versión | 1.2 |
| Fuentes | «Sistema_HC_Especificacion_v1_6» (propuesta: F-12), secciones 3.5, 4 a 4.8 y 8 (sedes y capacidad); lo que aquí se cita de él viene de la 0.1, como en DOC-26. Decisiones de Edwar, 2026-11-20. Decisiones de Edwar al aprobar, 2026-11-24. Sedes reales (F-13 D-31, 2026-12-02). Reunión con la PO de Inclusión Social (F-13 D-34, 4 y 7 de diciembre). Aprobación de la 1.2 con las propuestas (F-13 D-35, 2026-12-07) |
| Construye | Lo de la 1.0 y 1.1, según `tasks.md`. **Los cambios de la 1.2, José** |
| Depende de | **DOC-25** (acceso por componente), construida: módulos por componente, pantalla «Componentes y nodos», componente de la sesión, coordinador líder, avisos y auditoría por componente. **DOC-26** (Usuarios HC), aprobada: la ficha, sus permisos, la búsqueda y el catálogo CIE-10; la necesita en `develop` el **30/11/2026** (§9) |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | Edwar, 2026-11-24 (1.0) · Edwar, 2026-12-07 (1.2) |

## Problema

Los componentes con sede (Estabilización, Resignificación y Atención y Cuidado) necesitan saber
quién está dentro de cada sede, desde cuándo, cuándo salió y por qué. De esas horas reales salen
los cupos por día y la ocupación (DOC-28), así que los ingresos y egresos tienen que quedar con
su fecha y hora verdaderas, sin cruces y con rastro de cada corrección.

**(v1.2, D-34)** Básica (Centros de Atención Básica) **no usa este módulo**: trabaja en el CISP de
la secretaría. En Documenta solo importa saber **de qué lugar de Básica viene** cada persona que
ingresa a una sede (§3). Y quien ingresa debe quedar con **foto**, para reconocerla (§3.1).

## Vocabulario

- **Sede:** lugar de un componente donde se recibe a los Usuarios HC. Tiene una **capacidad**
  (cupos) que puede cambiar en el tiempo. Es un término nuevo: no es un nodo (PA-03).
- **Estadía:** el periodo entre un ingreso y su egreso en una sede.
- **Componente de la sesión:** el componente de quien trabaja; para el coordinador líder
  (Administración), el componente en el que está parado en el menú (DOC-25).
- **Días de estadía:** días calendario en que la persona estuvo dentro algún momento (§2).
- **Lugar de atención básica (v1.2):** el lugar de Básica del que viene la persona (Centro 24
  Horas, Diagnóstico y Derivación, Transitorio San Juan). **No es una sede de Documenta:** no
  tiene cupos ni estadías; es una opción de una lista, como la comuna.
- **Foto de ingreso (v1.2):** la foto de la persona tomada o subida al registrar su ingreso.

## Estados de una estadía

| Estado | Qué significa | Puede pasar a | Quién lo cambia |
|---|---|---|---|
| Activa | Ingresó y no ha salido | Egresada, Anulada | Egresada: Edición en adelante. Anulada: Coordinación en adelante, con motivo |
| Egresada | Tiene un egreso válido | Activa (reabrir), Anulada | Coordinación en adelante, con motivo |
| Anulada | El ingreso se invalidó; no cuenta para nada, pero sus datos quedan | — | — |

## Comportamiento

### 1. El módulo y las sedes

- **«Ingresos y egresos» es un módulo aparte**, distinto de Usuarios HC. Como todo módulo, se
  decide por componente y lo enciende **solo el superadministrador** (Edwar) desde «Componentes y
  nodos» (RN-49), en los **componentes que reciben personas en una sede**: Estabilización,
  Resignificación y Atención y Cuidado (v1.2, D-31 y D-34; los dos últimos son componentes nuevos
  que se crean en «Componentes y nodos»). **Calle y Básica no lo tienen** (Básica funciona en el
  CISP; PA-12: tampoco tiene Usuarios HC, RN-49). Edwar lo enciende junto con Usuarios HC, porque trabaja sobre sus fichas. Mientras no lo encienda, nadie lo ve. Quien es de
  un componente sin el módulo no lo ve en el menú y, si escribe la dirección, recibe «No tienes
  permiso».
- Cada sede pertenece a un componente, tiene nombre, estado (Activa / Inactiva) y capacidad.
- La capacidad es un **número entero mayor que cero con fecha «vigente desde»**. Crear la sede
  pide su primera capacidad y desde qué día vale. Cambiarla pide la nueva capacidad, desde qué
  día vale (pasado, hoy o futuro) y el **motivo**. Los valores anteriores se conservan: la
  ocupación de un día se calcula con la capacidad que estaba vigente ese día.
- **Solo el superadministrador** crea sedes, las renombra, las activa o desactiva y cambia su
  capacidad, en una sección «Sedes» dentro de la pantalla «Ingresos y egresos» que solo él ve
  (no hay Parametrizador). El coordinador líder y Coordinación no la ven. Todo queda en la
  auditoría.
- Una sede no se borra: se desactiva. **No se puede desactivar una sede con personas dentro:** se
  bloquea y el mensaje dice cuántas estadías activas tiene. Una sede inactiva no se ofrece para
  ingresos nuevos, pero **sigue apareciendo** en las estadías y en los informes de antes.
- Renombrar una sede no cambia el nombre con que quedaron las estadías anteriores.
- Los usuarios de un componente trabajan en **todas las sedes de su componente** (PA-04).

### 2. Pantalla «Ingresos y egresos»

- Lista de estadías **del componente de la sesión**. No hay filtro de componente: el coordinador
  líder ve el componente en el que está parado y, para ver el otro, cambia de componente en el
  menú.
- Búsqueda por nombre, documento, número de ficha o alias, con las mismas reglas de la búsqueda
  de Usuarios HC (DOC-26 §1). Filtros: fecha inicial y final (por defecto, del primer día del mes
  a hoy), estado (Todas, Activa, Egresada, **Anuladas**) y sede. «Todas» no incluye las anuladas:
  solo se ven eligiendo «Anuladas». El rango trae las estadías que tuvieron permanencia en esas
  fechas, aunque hayan empezado antes.
- Columnas: nombre completo · documento · ingreso · egreso (fecha y hora) · días de estadía ·
  motivo de egreso · estado · sede · acciones.
- **Días de estadía:** se cuentan los días calendario en que la persona estuvo dentro algún
  momento, **contando el día de entrada y el de salida** (o hasta hoy si sigue activa), en hora
  de Colombia (America/Bogota). Ejemplos: entra el 3 a las 11:50 p. m. y sale el 4 a las
  12:10 a. m. → 2 días; entra y sale el mismo día → 1 día; una estadía que dura cero (salida a la
  misma hora de la llegada) → 0 días. **El mismo cálculo** se usa en esta lista, en el tablero
  (DOC-28) y en el reporte (DOC-29).
- Acciones según el estado y el rol:

| Estado | Acciones |
|---|---|
| Activa | Ver usuario HC · Ver estadía · Corregir ingreso · Registrar egreso · Anular |
| Egresada | Ver usuario HC · Ver estadía · Corregir ingreso · Corregir egreso · Reabrir estadía · Anular |
| Anulada | Ver usuario HC · Ver estadía |

- «Ver estadía» muestra el ingreso, el egreso si existe y el **historial de la estadía**: cada
  cambio con su valor anterior y nuevo, quién, cuándo y por qué, más las reaperturas y la
  anulación.
- Al guardar o cerrar una ventana se conservan la búsqueda, los filtros y la página.
- Las horas se muestran como en el resto de Documenta («5:09 p. m.»), siempre en hora de Colombia.
  **Las horas se registran al minuto, sin segundos.**

### 3. Registrar ingreso

Se abre desde Usuarios HC (con la persona ya elegida) o desde esta pantalla. Solo se ofrece si
la persona **no tiene una estadía activa** y su estado vital es **Viva**.

- **Cualquier componente con el módulo puede registrar el ingreso de cualquier persona de la
  dependencia**, aunque su ficha la haya creado otro componente. Ese ingreso le da acceso a su
  caracterización, como ya dice DOC-26 (§6 y §8), y **queda en la auditoría**.

| Campo | Obligatorio | Valores y reglas |
|---|---|---|
| Persona | Sí | Se busca y se elige entre las fichas de la dependencia (solo identificación, DOC-26 §6.1) |
| Sede | Sí | Sedes activas del componente de la sesión. Si hay una sola, viene puesta |
| Fecha y hora de ingreso | Sí | **Vacías al abrir, sin sugerencia.** Al minuto |
| Componente de procedencia | Sí | Estabilización · Intervención calle · Atención básica · Resignificación · Atención y cuidado · Altas necesidades de apoyo · Albergue · Resocialización (PA-05) |
| Comuna o corregimiento de procedencia | No | Solo aparece con «Intervención calle». La lista de comunas de Documenta. No se copia de la caracterización ni hacia ella |
| Lugar de atención básica (v1.2) | **Sí, con «Atención básica»** (PA-14) | Solo aparece con la procedencia «Atención básica». Lista configurable: Centro 24 Horas · Diagnóstico y Derivación · Transitorio San Juan. Con otra procedencia no aparece y no se acepta |
| Proyección de egreso | No | La misma lista de ocho opciones |
| Diagnósticos de ingreso | No | Varios, del catálogo CIE-10 de DOC-26. **Sale después del 15/12/2026** (§9) |
| Condiciones identificadas al ingreso | No | Varias: Consumo activo de sustancias · Necesidad de apoyo en autocuidado · Dificultades de comportamiento o convivencia · Vulnerabilidad sociofamiliar · Malestar emocional · Agitación o inquietud marcada · Conducta desorganizada · Dificultades aparentes de atención o memoria · Sin manifestaciones relevantes observadas · No valoradas. Las dos últimas excluyen a las demás y entre sí |
| Orientación al ingreso | No | Orientada · Desorientada · No valorada |
| Foto de ingreso | **Sí (v1.2, PA-15)**, salvo que se marque «No se pudo tomar la foto» con su motivo | Con la cámara o subiendo un archivo (§3.1, §8.1). **Ya no es recorte del 15/12** (PA-18) |
| Observación | No | Texto largo |

- El componente de la estadía es el de la sesión; no se elige.
- **Lugar de atención básica (v1.2).** Es trazabilidad: dice de qué lugar de Básica viene la
  persona, nada más. La lista vive en la configuración de Documenta, con el mismo formato que las
  demás listas (código y texto, opciones retiradas): agregar, renombrar o retirar un lugar no
  pide cambiar el programa. Guarda qué opción era y el texto que vio quien registró (ver «Listas
  de opciones» abajo). Si al corregir la procedencia deja de ser «Atención básica», el lugar se
  quita y queda en el historial de la estadía, como la comuna; si pasa a «Atención básica», se
  pide. Se ve en «Ver estadía» y en su historial; la auditoría de una corrección nombra el campo
  sin su valor. No sale en la lista de estadías (candidato: columna o filtro).
- Los diagnósticos y condiciones son **de esa estadía**, no de la persona: un reingreso puede
  traer otros sin cambiar los anteriores.
- **Sin estadías retroactivas:** un ingreso nuevo no puede quedar antes del egreso de la última
  estadía válida de la persona. Cargar estadías pasadas, anteriores a la última, no entra en esta
  versión (candidato).
- **Listas de opciones:** cada respuesta guarda **qué opción era y el texto que vio** quien la
  registró, como en DOC-26 §7. Una opción renombrada o retirada conserva su texto en las
  estadías que la tienen; una retirada no se ofrece para respuestas nuevas, y al corregir una
  estadía que ya la tiene se acepta sin cambiarla.

#### 3.1 Foto al ingresar (v1.2, D-34; aprobada en D-35)

- **Todo ingreso nuevo lleva foto de la persona** (PA-15). El campo ofrece dos caminos, igual que
  la foto de la ficha (DOC-26 §6.3): **«Tomar foto»** con la cámara del celular o del computador,
  y **«Elegir archivo»** (galería o una foto ya guardada). Sin sello y sin datos de ubicación
  (§8.1). Formatos y tamaños, los de la foto de la persona.
- **Sin cámara** (un computador sin cámara, un celular que no da permiso): se usa «Elegir
  archivo». El formulario lo dice en claro: «Si no puedes tomarla ahora, sube una foto o marca
  "No se pudo tomar la foto"».
- **Cuando no hay foto posible** (la persona no autoriza, no hay con qué tomarla): se marca
  **«No se pudo tomar la foto»** y se escribe el **motivo** (obligatorio). El ingreso se guarda
  igual: la llegada de una persona nunca espera a una foto. «Ver estadía» muestra «Sin foto» con
  el motivo (PA-17).
- **Agregar o cambiar la foto después:** con «Corregir ingreso», con motivo, como cualquier
  corrección. La foto anterior no se borra: queda en el historial de la estadía. Agregarla
  después no cambia la fecha real del ingreso (§7, regla 10).
- **La foto de la ficha (PA-16):** si la ficha de la persona **no tiene foto vigente**, la foto de
  ingreso queda **también** como foto de su ficha (DOC-26), y el cambio queda en el historial de
  la ficha con el motivo «Foto del ingreso en <sede>, <fecha>». Si la ficha ya tiene foto, no se
  toca: cambiarla sigue siendo desde la ficha (DOC-26 §5). Anular o reabrir la estadía no cambia
  la foto de la ficha.
- Doble clic o reintento de red no guardan dos fotos ni dos ingresos (§7, regla 8). Si el
  ingreso falla por otra razón, no queda la foto guardada a medias (§7).

### 4. Registrar egreso

| Campo | Obligatorio | Valores y reglas |
|---|---|---|
| Persona, componente y sede | — | Solo lectura, de la estadía |
| Fecha y hora de egreso | Sí | **Vacías, sin sugerencia**, también después de una reapertura. Al minuto |
| Motivo de egreso | Sí | Evasión · Reintegro familiar · Derivación a otro componente · **Traslado a otra sede del componente** · Expulsión · Cumplimiento de tiempo · Fallecimiento · Traslado a unidad hospitalaria · Egreso voluntario · Vinculación laboral |
| Componente destino | Solo con «Derivación a otro componente» | La lista de ocho opciones. Si el motivo cambia a otro, el destino se quita y queda en el historial |
| Fecha de fallecimiento | No | Solo con «Fallecimiento». Propone la fecha del egreso; se puede corregir o borrar si no se conoce |
| Foto de egreso | No | Imagen (§8.1). **Sale después del 15/12/2026**. Sin cambios en la 1.2 (PA-19) |
| Observación | No | Texto largo |

- **Derivar o trasladar cierra la estadía de origen, pero no crea el ingreso**: lo registra quien
  recibe a la persona, en el otro componente o en la otra sede. Ese ingreso puede quedar a la
  misma hora del egreso (§7, regla 2).

### 5. Corregir, reabrir y anular

- **Corregir ingreso o egreso:** con **motivo obligatorio**. No borra el valor anterior: queda
  en el historial de la estadía con quién, cuándo y por qué. Si otra persona cambió el registro
  mientras estaba abierto, se avisa y no se guarda encima.
- **Reabrir estadía** (el documento también la llama «Anular egreso»): anula el egreso y la
  estadía vuelve a Activa. Pide motivo y confirmación. El egreso anulado conserva todos sus
  datos, con quién lo reabrió, cuándo y por qué. Antes de reabrir se comprueba que la persona no
  tenga otra estadía activa y que, sin ese egreso, no se cruce con otra estadía válida; si pasa,
  se bloquea y se dice cuál es el conflicto. El egreso que se registre después es uno nuevo, con
  su fecha y hora reales.
- **Anular:** invalida la estadía completa sin borrar sus datos, **esté Activa o Egresada**. Pide
  motivo y confirmación. Una estadía anulada no cuenta en indicadores ni reportes, no da acceso a
  la caracterización (DOC-26) y solo se ve con el filtro «Anuladas».
- Reabrir y anular son **solo de Coordinación en adelante** dentro de su componente (y del
  coordinador líder, parado en ese componente, y del superadministrador). No se delegan.

### 6. Fallecimiento

- Un egreso por **Fallecimiento** deja a la persona como **Fallecida** en su ficha, con la fecha
  de fallecimiento si se escribió, y el cambio queda en el historial de la ficha. La fecha de
  fallecimiento es independiente de la fecha y hora del egreso.
- **Reabrir o anular un egreso por Fallecimiento** pregunta **«¿La persona está viva?»**:
  - **Sí:** se reabre (o se anula) y la persona vuelve a **Viva**; el cambio queda en el historial
    de la ficha con el motivo, quién y cuándo.
  - **No:** no se reabre ni se anula.
- Corregir el motivo de un egreso **a** «Fallecimiento» deja a la persona Fallecida, como
  registrarlo; corregirlo **desde** «Fallecimiento» a otro motivo hace la misma pregunta.
- Marcar «Fallecida» desde la ficha **no egresa** sola: si hay estadía activa se avisa por la
  campana a la **Coordinación del componente de la estadía y al coordinador líder**
  (Administración), para que registren el egreso (DOC-26 §5, PA-16).
- Una persona fallecida no admite ingresos nuevos hasta que se corrija su estado.

### 7. Qué valida el sistema al guardar

Vale igual al registrar, corregir, reabrir y anular. Si algo falla, **no se guarda nada a
medias**, el formulario conserva lo escrito y el mensaje dice qué corregir.

1. **Una sola estadía activa por persona en toda la dependencia.** Si ya tiene una, se bloquea
   la llegada y se dice **en qué componente está activa**, sin mostrar nada más de ella.
2. **Las estadías de una persona no se cruzan en el tiempo**, aunque sean de sedes o componentes
   distintos. Sí se permite una llegada **exactamente a la hora** de la salida anterior.
3. La salida no puede ser anterior a la llegada. Con la misma fecha y hora, la estadía dura cero
   y no aporta presencia ni cupos.
4. **No se aceptan fechas futuras.** La hora que se compara es la del servidor, en hora de Colombia.
5. **Límite de un mes:** ingresos, egresos y correcciones de fecha aceptan hasta un mes
   calendario hacia atrás, contando el día completo (el 3 de noviembre se acepta desde el 3 de
   octubre a las 12:00 a. m.). Si el día no existe en el mes anterior, vale el último día de ese
   mes. **Al corregir, el límite vale para la fecha nueva y para la que se reemplaza:** una fecha
   de hace más de un mes no la corrige Edición, aunque la nueva sea reciente. **Coordinación en
   adelante** puede pasar de ese límite (PA-02); ese permiso no salta ninguna otra validación.
6. **La capacidad avisa, no bloquea:** al alcanzar o pasar la capacidad de la sede se muestra una
   advertencia y se deja continuar. La capacidad no sube sola.
7. **Sin estadías retroactivas:** un ingreso nuevo no queda antes del egreso de la última estadía
   válida de la persona (§3).
8. **Sin duplicados:** doble clic, reintento de red o dos personas guardando a la vez no crean
   dos movimientos.
9. Al guardar se vuelven a comprobar la dependencia, el módulo, el permiso, que la cuenta siga
   activa, el estado vital, que la sede y las opciones sigan activas, y los cruces.
10. La **fecha real** del ingreso o egreso y la **fecha en que se registró** son dos datos
    distintos; la segunda la pone el sistema. Completar un dato opcional después no cambia la
    fecha real.
11. Cuando existan los cierres de periodo (DOC-30), ningún cambio toca un mes cerrado sin
    reabrirlo antes.

Las reglas 5 y 6 (límite de un mes y «la capacidad avisa, no bloquea») son **decisión de Edwar
mientras llega la confirmación escrita** de la coordinación (PA-09).

### 8. Quién puede qué y datos sensibles

| Acción | Quién (en el componente de la sesión, con el módulo encendido) |
|---|---|
| Ver la lista de estadías, sin diagnósticos, condiciones ni fotos | Lectura en adelante |
| Ver la estadía completa (diagnósticos y condiciones de ingreso, observaciones, historial de la estadía) | Edición en adelante |
| Ver las fotos de ingreso y egreso | Edición en adelante del componente de la estadía; el superadministrador (§8.1) |
| Registrar ingreso y registrar egreso | Edición en adelante |
| Corregir ingreso y corregir egreso, con motivo | Edición en adelante (PA-02) |
| Registrar o corregir fechas de más de un mes | Coordinación en adelante |
| Reabrir y anular | Coordinación en adelante |
| Sedes y capacidad | Solo el superadministrador |

- El coordinador líder, parado en un componente, puede lo que puede Coordinación en ese componente.
- **Las estadías de otro componente no se ven ni se abren**, tampoco por dirección directa. De una
  persona activa en otro componente solo se sabe en cuál. **Una estadía de otra dependencia da
  «No encontrado»** en todo: verla, sus fotos, corregirla, reabrirla, anularla.
- **Auditoría:** queda en la auditoría de Documenta (quién, qué, cuándo, IP y navegador) cada
  registro, corrección, reapertura y anulación, cada cambio de sedes y capacidad, y **cada vez que
  se abre una estadía completa o una foto**. De una corrección la auditoría guarda **solo los
  nombres de los campos que cambiaron y el motivo, no los valores**, como en DOC-26 §6.2. Los
  valores quedan en el historial de la estadía, que se ve con el permiso de la estadía completa.

#### 8.1 Fotos de ingreso y egreso (la de egreso, después del 15/12/2026; la de ingreso, PA-18)

- Las ve **solo el componente de la estadía** (Edición en adelante, y el coordinador líder parado
  en ese componente) **y el superadministrador**. Otro componente que conozca a la persona no las
  ve, aunque vea su caracterización. **(v1.2)** Esto no cambia con la foto obligatoria: Lectura
  sigue sin verlas. Cuando la foto de ingreso pasa a la ficha (§3.1, PA-16), **esa copia** es la
  foto de la persona y la ve quien ve la ficha (DOC-26: todos los roles de los componentes con
  Usuarios HC), con su propia auditoría.
- Se ven solo al abrir «Ver estadía» (la lista no muestra fotos, como en DOC-26 PA-17).
- Se aceptan los mismos formatos y tamaños que la foto de la persona (DOC-26 §6.3).
- **Sin sello** de hora, fecha, dirección y coordenadas, y **sin datos de ubicación**: los datos
  internos de la foto (EXIF) se quitan en el navegador y también en el servidor.
- No se guardan en el módulo Documentos; solo se abren pasando por el permiso y la auditoría
  (RN-06), y el navegador no las guarda en su caché.

### 9. Calendario y producción

- DOC-27 necesita de DOC-26, en `develop` el **30/11/2026**, la tabla de fichas, sus permisos y la
  búsqueda.
- **Punto de control el 4/12/2026:** si ese día registrar ingresos y egresos no funciona en el
  servidor de pruebas, corregir, reabrir y anular pasan a la semana siguiente.
- **Recortes del 15/12/2026:** los diagnósticos de ingreso (con el CIE-10 de DOC-26) y la foto de
  egreso salen después. **(v1.2, PA-18)** La foto de ingreso deja de ser recorte: se construye
  antes de pasar a producción (que de todos modos espera la Ley 1581). El lugar de atención básica
  también.
- **Producción:** DOC-27 sale **junto con DOC-26**, y las dos esperan las respuestas de jurídica
  sobre la Ley 1581 (DOC-26, PA-09 y PA-18).
- **Sedes reales (PA-01, F-13 D-31, Edwar 2026-12-02; corregido en v1.2 con D-34).** Las crea el
  superadministrador en «Sedes» (IYE-07); los componentes nuevos, en «Componentes y nodos». No van
  en código ni en seeders. Mientras falten datos se prueba con sedes de prueba. **Solo estas tres
  sedes reciben personas:**

  | Componente | Sede | Dirección | Cupos |
  |---|---|---|---|
  | Estabilización | Buenos Aires | Calle 45 # 22A - 67, Buenos Aires | 150 |
  | Resignificación (componente nuevo) | Santa Elena | Cra. 6a # 55H - 138, Santa Elena | 150 |
  | Atención y Cuidado (componente nuevo) | San Cristóbal | Falta | 300 |

  **Básica no tiene sedes en Documenta (v1.2).** Sus tres lugares (Centro 24 Horas, Calle 57B
  # 52 - 99; Diagnóstico y Derivación, Carrera 60 # 48 - 37; Transitorio San Juan, Calle 44
  # 46 - 15) son las opciones del **lugar de atención básica** (§3), sin cupos ni estadías. Ya no
  hacen falta sus cupos. Si en el servidor de pruebas se crearon como sedes, se desactivan (no se
  borran).

  Intervención calle, Resocialización, Albergue, Altas necesidades de apoyo y Reducción de
  riesgos y daños no tienen sede por ahora. Faltan la dirección de San Cristóbal y la fecha
  «vigente desde» de cada capacidad. La spec no guarda la dirección de la sede (§1: nombre,
  estado y capacidad); si se quiere guardar, es candidato.

## Preguntas abiertas

**Resueltas por Edwar al aprobar (2026-11-24)**, salvo PA-01 (sedes reales) y PA-09
(confirmación escrita), que no bloquean el desarrollo.

| PA | Pregunta | Decisión | Estado |
|---|---|---|---|
| PA-01 | ¿Cuáles son las sedes de Básica y de Estabilización, con qué capacidad y desde qué fecha? El documento no las trae (la reunión del 9-10-2026 nombra San Cristóbal y Buenos Aires) | Edwar las pide hoy a cada coordinación por escrito (sede, capacidad, desde qué fecha) y quedan en `fuentes/` (constitución I). Sin eso, se construye con sedes de prueba | **Respondida en parte** (Edwar, 2026-12-02; F-13 D-31): la tabla de «Sedes reales» arriba. **v1.2 (D-34):** Básica no tiene sedes, ya no faltan sus cupos. Faltan la dirección de San Cristóbal y las fechas. Bloquea el uso real, no el desarrollo |
| PA-02 | El documento da un permiso separado para cada acción. ¿Se traduce como en §8? | **Sí:** Edición registra y corrige; pasar del mes, reabrir y anular son de Coordinación. Sin permisos sueltos | **Resuelta** con la propuesta |
| PA-03 | ¿«Sede» es un concepto nuevo o es un **nodo** del componente? | **Nuevo:** tiene capacidad con fechas y la maneja el superadministrador dentro de «Ingresos y egresos» (§1) | **Resuelta** (Edwar, 2026-11-24) |
| PA-04 | ¿Al usuario se le asignan sedes o accede a todas las de su componente? | Sin sedes por usuario: cada quien trabaja todas las de su componente | **Resuelta** con la propuesta |
| PA-05 | Los ocho «componentes» de procedencia, destino y proyección, ¿son los componentes de Documenta? | **No se enlazan:** es una lista de opciones que guarda código y texto (§3) | **Resuelta** con la propuesta |
| PA-06 | Al documento le faltan las secciones 4.5 y 4.6 | **Se construye sin ellas**, con lo que sí está (4.4, 4.7 y 4.8) | **Resuelta** (Edwar, 2026-11-24) |
| PA-07 | ¿Cómo se cuentan los «Días de estadía»? | Días calendario con alguna permanencia, contando el de entrada y el de salida, en hora de Colombia; el mismo cálculo en lista, tablero y reporte (§2) | **Resuelta** (Edwar, 2026-11-24) |
| PA-08 | ¿Quién ve las fotos de ingreso y egreso? | Solo el componente de la estadía y el superadministrador; sin sello ni ubicación (§8.1). Salen después del 15/12 | **Resuelta** (Edwar, 2026-11-24) |
| PA-09 | El límite de un mes y «la capacidad avisa, no bloquea»: ¿quién los confirma por escrito? | **Quedan como decisión de Edwar** mientras llega la confirmación escrita de la coordinación, que se guardará en `fuentes/` | **Abierta** (confirmación escrita). No bloquea |
| PA-10 | ¿Hay estadías que cargar al empezar? | Las personas que hoy están dentro se registran a mano con su fecha real (Coordinación puede pasar del mes). Las estadías pasadas, anteriores a la última, no se cargan en esta versión (candidato) | **Resuelta** (Edwar, 2026-11-24) |
| PA-11 | **Nueva.** ¿Se acepta un ingreso de un día anterior a la primera capacidad de la sede? | Sí; esos días se muestran sin capacidad en el tablero (DOC-28) | No bloquea; se acepta la propuesta salvo que Edwar diga otra cosa |

**Nuevas en la 1.2 (D-34). Resueltas por Edwar el 2026-12-07 con su propuesta (D-35)**, salvo
PA-17, que sigue bloqueando el paso a producción como ya estaba.

| PA | Pregunta | Propuesta | Estado |
|---|---|---|---|
| PA-12 | **Contradice RN-49.** D-34 dice «Básica no lleva módulos por ahora», pero RN-49 (y DOC-25, DOC-26) dicen que a Básica se le enciende Usuarios HC. ¿Básica tampoco tiene Usuarios HC? | En **esta** spec: Ingresos y egresos no se enciende en Básica (es un dato en «Componentes y nodos», no código). Usuarios HC en Básica se decide en DOC-26: la propuesta es **apagarlo también** y actualizar RN-49 («Básica no tiene módulos; funciona en el CISP»). Encender o apagar es dato, no hay que construir nada | **Resuelta** con la propuesta (Edwar, 2026-12-07): Básica sin módulos, también sin Usuarios HC. RN-49 reescrita; DOC-25 v1.5 y DOC-26 v1.4 ajustadas |
| PA-13 | D-34 pide «un módulo de cupos para Estabilización, Resignificación y Atención y cuidado». ¿Es este módulo (Ingresos y egresos, con el tablero de DOC-28) o uno nuevo? | **Es este**, encendido en esos tres componentes; los cupos por día y disponibles los muestra DOC-28. Renombrar el módulo a «Cupos» queda como candidato, como dice D-34 («solo como propuesta») | **Resuelta** con la propuesta (Edwar, 2026-12-07): el «módulo de cupos» es este |
| PA-14 | ¿El lugar de atención básica es obligatorio cuando la procedencia es «Atención básica»? ¿Hace falta «No se conoce»? | **Obligatorio**, porque es la razón de pedirlo (trazabilidad). Sin «No se conoce»: quien recibe a alguien de Básica sabe de qué lugar viene. Si hace falta, se agrega a la lista sin tocar el programa. No hay estadías en producción, así que no hace falta regla de transición | **Resuelta** con la propuesta (Edwar, 2026-12-07): obligatorio |
| PA-15 | ¿La foto de ingreso es obligatoria **en todo ingreso** o **solo si la ficha no tiene foto**? | **En todo ingreso**: es una regla que se explica sola, cada estadía queda con cómo llegó la persona, y la apariencia de quien vive en calle cambia entre un ingreso y otro. Con la salida «No se pudo tomar la foto» + motivo, para que la llegada nunca se bloquee (§3.1) | **Resuelta** con la propuesta (Edwar, 2026-12-07): en todo ingreso, con «No se pudo tomar la foto» y motivo |
| PA-16 | ¿La foto de ingreso actualiza la foto de la ficha (DOC-26) o queda solo en la estadía? **Toca dos reglas:** RN-55 pide que cambiar la foto de la ficha lleve un **motivo escrito por el usuario** (también la primera), y la decisión 11 / PA-08 dejó las fotos de ingreso **solo para el componente de la estadía**, mientras la foto de la ficha la ve todo componente con Usuarios HC, desde Lectura | **Pasa a la ficha solo si la ficha no tiene foto vigente**, con un motivo puesto por el sistema («Foto del ingreso en <sede>, <fecha>»): excepción a RN-55. La copia de la ficha se rige por DOC-26 (identificación); la de la estadía, por §8.1. Si la ficha ya tiene foto, no se toca. Alternativa sin excepciones: la foto queda solo en la estadía y la ficha sigue sin foto | **Resuelta** con la propuesta (Edwar, 2026-12-07). RN-55 y RN-56 cambiadas; la decisión 11 sigue para la foto de la estadía |
| PA-17 | Una foto obligatoria de una persona, ¿qué pasa si **no autoriza** que se la tomen (Ley 1581)? | La salida «No se pudo tomar la foto» con motivo (p. ej., «La persona no autoriza») cubre ese caso. Qué consentimiento pedir lo confirma jurídica, junto con DOC-26 PA-09 y PA-18, que ya bloquean producción | **Resuelta para el desarrollo** con la propuesta. **Sigue abierta para producción** (Ley 1581, jurídica), como ya estaba |
| PA-18 | La foto de ingreso estaba recortada para después del 15/12. ¿Sigue así? | **Deja de ser recorte:** se construye antes de pasar a producción (que espera la Ley 1581). La foto de egreso y los diagnósticos siguen recortados | **Resuelta** con la propuesta (Edwar, 2026-12-07) |
| PA-19 | La reunión mencionó también foto de egreso. ¿Cambia? | **No cambia:** opcional, sin sello, recortada para después del 15/12, con los mismos permisos (§8.1). Hacerla obligatoria es candidato | **Resuelta** con la propuesta (Edwar, 2026-12-07) |

## Criterios de aceptación

Los marcados **«después del 15/12»** salen con los diagnósticos y la foto de egreso (§9). CA-37 a
CA-44 son de la 1.2, aprobada el 2026-12-07.

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | Solo el superadministrador crea sedes, las renombra, las activa o desactiva y cambia su capacidad; cada cambio de capacidad exige fecha «vigente desde» y motivo, conserva el valor anterior y se audita. El coordinador líder, Coordinación y los demás reciben rechazo, también por dirección directa | Por construir |
| CA-02 | Se registra un ingreso con fecha y hora escritas por el usuario; el formulario abre con fecha y hora vacías; se guarda al minuto, sin segundos | Por construir |
| CA-03 | No se ofrece ni se acepta un ingreso para una persona con estadía activa (en cualquier componente) o fallecida; si la estadía activa es de otro componente, el mensaje dice cuál y nada más | Por construir |
| CA-04 | Un ingreso o egreso que se cruza con otra estadía válida de la persona se rechaza, aunque sea de otra sede o componente; uno a la hora exacta de la salida anterior se acepta | Por construir |
| CA-05 | Se rechazan: fecha futura, salida anterior a la llegada, y fechas de más de un mes para Edición; Coordinación sí puede pasar del mes, pero no de las demás reglas | Por construir |
| CA-06 | El límite de un mes cuenta el día completo y usa el último día cuando el mes anterior no lo tiene (31 de marzo → desde el 28 o 29 de febrero) | Por construir |
| CA-07 | Al alcanzar o pasar la capacidad vigente de la sede se advierte y se deja guardar; la capacidad no cambia | Por construir |
| CA-08 | Enviar dos veces el mismo ingreso o egreso, o guardarlo dos personas a la vez, crea uno solo | Por construir |
| CA-09 | «No valoradas» y «Sin manifestaciones relevantes observadas» no se guardan con otras condiciones ni entre sí | Por construir |
| CA-10 | La comuna de procedencia solo se pide con «Intervención calle»; el componente destino, solo con «Derivación a otro componente», y se quita al cambiar el motivo, quedando en el historial | Por construir |
| CA-11 | Registrar un egreso deja la estadía Egresada con su motivo; un egreso por derivación no crea ingreso en otro componente | Por construir |
| CA-12 | Corregir un ingreso o un egreso exige motivo y deja en el historial de la estadía el valor anterior, el nuevo, el autor y la fecha | Por construir |
| CA-13 | Si el registro cambió mientras otro lo editaba, el segundo guardado se rechaza con aviso | Por construir |
| CA-14 | Reabrir una estadía exige motivo, conserva el egreso anulado con sus datos y deja la estadía Activa; se bloquea si la persona tiene otra activa o si habría cruce, diciendo el conflicto. El nuevo egreso abre con fecha y hora vacías | Por construir |
| CA-15 | Anular una estadía Activa exige motivo, conserva los datos y la saca de las activas, de los indicadores y de los reportes | Por construir |
| CA-16 | Edición recibe rechazo al reabrir o anular; Coordinación de otro componente, también, incluso por dirección directa | Por construir |
| CA-17 | Un egreso por Fallecimiento deja a la persona Fallecida, con historial en la ficha. Reabrirlo o anularlo pregunta «¿La persona está viva?»: con «Sí» se reabre y la persona vuelve a Viva, con historial en la ficha; con «No» no se reabre ni se anula. Corregir el motivo a «Fallecimiento» la deja Fallecida; corregirlo desde «Fallecimiento» hace la misma pregunta | Por construir |
| CA-18 | Un usuario de un componente no ve ni abre estadías de otro (rechazo, no solo lista vacía); Lectura ve la lista pero no diagnósticos, condiciones, observaciones, historial ni fotos | Por construir |
| CA-19 | Abrir una estadía completa y abrir una foto quedan en la auditoría, cada vez | Por construir |
| CA-20 | Si una validación falla no se guarda nada y el formulario conserva lo escrito | Por construir |
| CA-21 | **Nuevo.** Mientras el superadministrador no enciende «Ingresos y egresos» en un componente, nadie de ese componente lo ve en el menú y la dirección directa da rechazo (lista, estadía, fotos, guardar); al encenderlo aparece sin otro paso. Calle no lo tiene; **(v1.2)** Básica tampoco | Por construir |
| CA-22 | **Nuevo.** La lista muestra solo las estadías del componente de la sesión, sin filtro de componente; el coordinador líder ve las del componente en que está parado. El rango de fechas trae las estadías con permanencia en él aunque empezaran antes. «Todas» no incluye anuladas; el filtro «Anuladas» las muestra | Por construir |
| CA-23 | **Nuevo.** Los días de estadía cuentan los días calendario con alguna permanencia, incluidos el de entrada y el de salida, en hora de Colombia: 3 a las 11:50 p. m. → 4 a las 12:10 a. m. da 2; entrar y salir el mismo día da 1; duración cero da 0; una activa cuenta hasta hoy. El mismo cálculo sirve al tablero y al reporte | Por construir |
| CA-24 | **Nuevo.** Corregir una estadía deja en la auditoría general solo los nombres de los campos cambiados y el motivo, **sin los valores**; los valores se ven solo en el historial de la estadía, con permiso de estadía completa | Por construir |
| CA-25 | **Nuevo.** El egreso «Traslado a otra sede del componente» cierra la estadía sin crear el ingreso; el ingreso en la otra sede, a la misma hora del egreso, se acepta | Por construir |
| CA-26 | **Nuevo.** Desactivar una sede con estadías activas se rechaza diciendo cuántas hay; una sede inactiva no se ofrece para ingresos nuevos y sigue apareciendo en las estadías y los informes anteriores; renombrarla no cambia el nombre guardado en las estadías anteriores | Por construir |
| CA-27 | **Nuevo.** Coordinación anula una estadía Egresada, con motivo; la estadía deja de contar y deja de dar acceso a la caracterización (DOC-26 CA-25) | Por construir |
| CA-28 | **Nuevo.** Edición no puede corregir una fecha de hace más de un mes, aunque la nueva esté dentro del mes; Coordinación sí | Por construir |
| CA-29 | **Nuevo.** Un ingreso anterior al egreso de la última estadía válida de la persona se rechaza con un mensaje que lo explica | Por construir |
| CA-30 | **Nuevo.** Un componente registra el ingreso de una persona cuya ficha creó otro componente; el ingreso queda en la auditoría y, desde ahí, Edición de ese componente ve la caracterización | Por construir |
| CA-31 | **Nuevo.** Marcar «Fallecida» desde la ficha a una persona con estadía activa no la egresa y avisa a la Coordinación del componente de la estadía y al coordinador líder | Por construir (la misma de DOC-26 CA-26) |
| CA-32 | **Nuevo.** Rechazos: una estadía o una sede de otra dependencia da «No encontrado» al verla, abrir sus fotos, corregirla, reabrirla o anularla, también por dirección directa; Lectura recibe rechazo al registrar, corregir, reabrir o anular; sin sesión no se abre nada | Por construir |
| CA-33 | **Nuevo.** Las respuestas de listas guardan opción y texto: una opción renombrada o retirada conserva su texto en las estadías que la tienen; la retirada no se ofrece en estadías nuevas y una corrección que no la toca se guarda | Por construir |
| CA-34 | **Nuevo.** Si entre abrir el formulario y guardar se desactiva la cuenta, se desactiva la sede, se retira una opción elegida o la persona pasa a Fallecida, el guardado se rechaza con un mensaje que dice qué pasó | Por construir |
| CA-35 | **Nuevo.** Las fotos de ingreso y egreso se guardan sin sello y sin datos de ubicación (también si no pasaron por el navegador); las abre Edición en adelante del componente de la estadía y el superadministrador; otro componente que conozca a la persona recibe rechazo; la respuesta no deja que el navegador la guarde en caché | Por construir (foto de egreso después del 15/12; foto de ingreso antes de producción, PA-18) |
| CA-36 | **Nuevo.** Los diagnósticos de ingreso se eligen del catálogo CIE-10 de DOC-26, varios por estadía, sin cambiar los de otras estadías ni la caracterización; el selector muestra el texto guardado aunque el código se haya renombrado | Por construir (después del 15/12) |
| CA-37 | **v1.2.** Con la procedencia «Atención básica» aparece «Lugar de atención básica» con las opciones vigentes de la lista configurada, y sin él no se guarda; con otra procedencia el campo no aparece y, si llega al servidor, se rechaza | Por construir (`test_ca37_…`) |
| CA-38 | **v1.2.** Agregar, renombrar o retirar un lugar en la configuración cambia lo que ofrece el formulario sin tocar el programa; un lugar renombrado o retirado conserva su texto en las estadías que lo tienen, el retirado no se ofrece en ingresos nuevos y una corrección que no lo toca se guarda | Por construir (`test_ca38_…`) |
| CA-39 | **v1.2.** Al corregir la procedencia desde «Atención básica» a otra, el lugar se quita y queda en el historial de la estadía; al corregirla a «Atención básica» se pide el lugar. La auditoría de esa corrección nombra el campo sin su valor; «Ver estadía» muestra el lugar | Por construir (`test_ca39_…`) |
| CA-40 | **v1.2.** Registrar un ingreso sin foto y sin marcar «No se pudo tomar la foto» se rechaza sin guardar nada y el formulario conserva lo escrito; marcarlo sin motivo también se rechaza; con motivo se guarda y «Ver estadía» muestra «Sin foto» y el motivo | Por construir (`test_ca40_…`) |
| CA-41 | **v1.2.** La foto de ingreso se acepta tomada con la cámara o elegida como archivo, en los formatos y tamaños de la foto de la persona; se guarda sin sello y sin datos de ubicación, también si llega sin pasar por el navegador | Por construir (`test_ca41_…`) |
| CA-42 | **v1.2.** Agregar o cambiar la foto de ingreso con «Corregir ingreso» exige motivo, conserva la anterior en el historial de la estadía y no cambia la fecha real del ingreso ni la de registro | Por construir (`test_ca42_…`) |
| CA-43 | **v1.2 (PA-16).** Si la ficha no tiene foto vigente, la foto de ingreso queda también como foto de la ficha, con el cambio y su motivo en el historial de la ficha; si la ficha ya tiene foto, no cambia; anular o reabrir la estadía no cambia la foto de la ficha | Por construir (`test_ca43_…`) |
| CA-44 | **v1.2.** Lectura del componente de la estadía, y Edición de otro componente que conoce a la persona, reciben rechazo al abrir la foto de ingreso, también por dirección directa; la lista de estadías no muestra fotos; enviar dos veces el ingreso con foto guarda un ingreso y una foto | Por construir (`test_ca44_…`) |

## Reglas que cambian

Propuestas para `docs/context/domain.md` (el número lo fija quien lo actualice):

- **RN-57. Una estadía activa por persona.** En toda la dependencia; las estadías de una
  persona no se cruzan; no se cargan estadías anteriores a la última.
- **RN-58. Fechas reales.** Las escribe quien registra, sin sugerencia, al minuto; no futuras;
  hasta un mes atrás (la fecha nueva y la que se corrige), salvo Coordinación. La fecha de
  registro la pone el sistema. *Decisión de Edwar, pendiente de confirmación escrita (PA-09).*
- **RN-59. La capacidad advierte, no bloquea.** Se guarda con su fecha de vigencia; una sede con
  personas dentro no se desactiva. *Decisión de Edwar, pendiente de confirmación escrita (PA-09).*
- **RN-60. Corregir, reabrir y anular sin borrar.** Con motivo e historial de la estadía; la
  auditoría general guarda los campos y el motivo, no los valores. Reabrir y anular (también una
  estadía egresada), solo Coordinación en adelante.
- **RN-61. Fallecimiento.** El egreso por fallecimiento deja a la persona Fallecida; reabrirlo
  pregunta si está viva; el estado vital no egresa solo y su aviso va a la Coordinación del
  componente y al coordinador líder.
**Aplicadas en `domain.md` el 2026-12-07 (v1.2):** RN-49, RN-55, RN-56, RN-13 y las nuevas RN-69 y
RN-70. RN-57 a RN-61 siguen pendientes de pasar a `domain.md` en IYE-12 (José).

- **RN-49:** se agrega el módulo **Ingresos y egresos**, encendido por el superadministrador desde
  «Componentes y nodos» en **Estabilización, Resignificación y Atención y Cuidado** (v1.2; antes
  decía Básica y Estabilización). **Básica sin módulos**, tampoco Usuarios HC (PA-12, aprobada).
- **RN-69 (nueva, v1.2). Básica como trazabilidad:** quien ingresa con procedencia «Atención
  básica» lleva el lugar de Básica del que viene, de una lista configurable; Básica no tiene sedes
  ni módulos en Documenta.
- **RN-70 (nueva, v1.2). Foto al ingresar:** todo ingreso lleva foto de la persona, con cámara o
  archivo, salvo «No se pudo tomar la foto» con motivo; se agrega o cambia después con motivo, sin
  perder la anterior (PA-15, PA-17).
- **RN-55 (PA-16):** excepción: la foto de ingreso que pasa a una ficha sin foto lleva un
  motivo puesto por el sistema, no escrito por el usuario.
- **RN-56 (PA-16):** la foto de ingreso copiada a la ficha es la foto de la persona y se ve
  como ella; la de la estadía sigue solo para su componente.
- **RN-04 y RN-06:** se extienden a las estadías y sus fotos, incluidas las lecturas (abrir la
  estadía completa, ver una foto).
- **RN-13:** excepción para las fotos de ingreso y egreso, sin sello ni ubicación (como la foto
  de la persona en DOC-26). **(v1.2)** Se pueden tomar con la cámara o elegir como archivo (no
  aplica RN-42).
- **`glossary.md` (v1.2):** Lugar de atención básica, Foto de ingreso.
- **RN-38:** la campana necesita un tipo para los avisos de Usuarios HC (el mismo de DOC-26).
- **Estados:** agregar la estadía (Activa, Egresada, Anulada) y la sede (Activa, Inactiva).
- **`glossary.md`:** Sede, Capacidad, Estadía, Ingreso, Egreso, Reabrir, Días de estadía. En
  **Módulo**, agregar Ingresos y egresos.

## Notas para el arquitecto

No cambian el comportamiento; son puntos que el `plan.md` debe resolver.

- **Módulo:** una clave nueva en `Componente::MODULOS` con la etiqueta «Ingresos y egresos»,
  distinta de la de Usuarios HC. Revisar que no choque con un parámetro de ruta.
- **Aislamiento:** la estadía pertenece a un componente (filtro de dependencia y de componente);
  la sede, también. Saber en qué componente está activa una persona es la única consulta que
  cruza componentes (DOC-26 §6.1).
- **Días de estadía:** un solo cálculo compartido con DOC-28 y DOC-29, en America/Bogota;
  probar contra MySQL si se hace en la consulta.
- **Duplicados y cruces:** comprobarlos dentro de la misma transacción que guarda.
- **Datos de prueba:** sedes y estadías ficticias.
- **(v1.2) Lugar de atención básica:** «Atención básica» pasa a ser un código con efecto (pide el
  lugar), como «Intervención calle»: no se retira ni se le cambia el código. La lista va en la
  configuración junto a las demás de Ingresos y egresos.
- **(v1.2) Foto de ingreso:** reusar lo de la foto de la ficha (recodificación, quitar datos de
  ubicación, campo de cámara sin sello) y lo planeado en IYE-13; la foto y la estadía se guardan en
  la misma transacción.
- **(v1.2) Datos de demostración:** `DemoUsuariosHcSeeder` y `DemoIngresosEgresosSeeder` cuelgan
  fichas y sedes de «DEMO · Básica». Con Básica sin módulos deberían pasar a Estabilización,
  Resignificación o Atención y Cuidado (solo datos locales; no cambia ninguna regla).
- **(v1.2) Servidor de pruebas:** si allí Usuarios HC o Ingresos y egresos están encendidos en
  Básica, Edwar los apaga en «Componentes y nodos». Las fichas ya creadas en Básica no se pierden:
  se siguen buscando y las ve el coordinador líder (RN-56), pero ningún componente las conoce hasta
  que tengan una estadía en otro.

## Decisiones (Edwar, 2026-11-20)

- Dentro de Documenta, con Authentik.
- Sin Parametrizador: sedes, capacidades y listas las cambia solo el superadministrador.
- Solo el coordinador líder ve varios componentes.
- Se empieza por Básica y Estabilización. *(v1.2: Básica sale; ver D-34 y PA-12.)*

## Decisiones al aprobar (Edwar, 2026-11-24)

> Se conservan como se aprobaron. Donde dicen «Básica y Estabilización», la 1.2 (aprobada el
> 2026-12-07) dice Estabilización, Resignificación y Atención y Cuidado (D-34); donde dicen que las
> fotos salen después del 15/12, la 1.2 saca la de ingreso antes de producción (PA-18).

1. «Ingresos y egresos» es un módulo aparte, que Edwar enciende en Básica y Estabilización; las
   sedes y su capacidad las maneja él como superadministrador en esa pantalla.
2. La auditoría guarda solo qué campos cambiaron y el motivo; los valores quedan en el historial
   de la estadía.
3. Nuevo motivo de egreso «Traslado a otra sede del componente»; la otra sede registra el ingreso.
4. No se desactiva una sede con personas dentro (se dice cuántas); las inactivas siguen en los
   informes anteriores.
5. Reabrir un egreso por fallecimiento pregunta «¿La persona está viva?»: sí → vuelve a Viva,
   con historial en la ficha; no → no se reabre.
6. Coordinación puede anular directamente una estadía egresada, con motivo; las anuladas se ven
   con el filtro «Anuladas».
7. Sin estadías retroactivas en esta versión (candidato).
8. El límite de un mes vale para la fecha nueva y para la vieja.
9. Horas al minuto, sin segundos.
10. Días de estadía: días calendario con alguna permanencia, contando entrada y salida; el mismo
    cálculo en lista, tablero y reporte, en America/Bogota.
11. Fotos de ingreso y egreso sin sello ni ubicación, EXIF quitado; las ven solo el componente de
    la estadía y el superadministrador. Salen después del 15/12.
12. Diagnósticos de ingreso después del 15/12, con el CIE-10 de DOC-26.
13. Cualquier componente registra el ingreso de cualquier persona de la dependencia; eso le da
    acceso a su caracterización (DOC-26), auditado.
14. El límite de un mes y «la capacidad avisa, no bloquea» quedan como decisión de Edwar mientras
    llega la confirmación escrita.
15. Se construye sin las secciones 4.5 y 4.6 del documento de origen.
16. Recortes: diagnósticos y fotos después del 15/12; si el 4/12 ingresos y egresos no funcionan
    en pruebas, corregir, reabrir y anular pasan a la semana siguiente. Producción con DOC-26,
    después de la Ley 1581.
17. Las sedes reales las pide Edwar por escrito a cada coordinación; sin ellas, sedes de prueba.

Alineado con DOC-25 y DOC-26: el componente es el de la sesión, sin filtro de componente; el aviso
por fallecimiento va también al coordinador líder; las opciones guardan código y texto; la
capacidad tiene historial por fecha.

## Decisiones al aprobar la 1.2 (Edwar, 2026-12-07, D-35)

PA-12 a PA-19 con su propuesta:

1. **Básica sin módulos** (PA-12): ni Ingresos y egresos ni Usuarios HC; funciona en el CISP.
   Apagarlo es un dato en «Componentes y nodos». RN-49 se reescribe.
2. El **«módulo de cupos»** de D-34 es este módulo, encendido en Estabilización, Resignificación y
   Atención y Cuidado (PA-13). Renombrarlo a «Cupos» sigue como candidato.
3. El **lugar de atención básica es obligatorio** con la procedencia «Atención básica», sin «No se
   conoce» (PA-14).
4. **Foto en todo ingreso**, con cámara o archivo, con la salida «No se pudo tomar la foto» y su
   motivo (PA-15).
5. La foto de ingreso **pasa a la ficha solo si la ficha no tiene foto**, con un motivo puesto por
   el sistema (PA-16): excepción a RN-55.
6. Sin autorización de la persona se usa «No se pudo tomar la foto»; el consentimiento lo define
   jurídica y **PA-17 (Ley 1581) sigue bloqueando producción**, como ya estaba.
7. La foto de ingreso **deja de ser recorte del 15/12** (PA-18).
8. La foto de egreso **no cambia** (PA-19).

## Candidatos para la siguiente versión

- Cargar estadías pasadas, anteriores a la última de la persona (retroactivas) (decisión 7, PA-10).
- Asignar sedes a un usuario, si hace falta separar equipos dentro de un componente.
- Permisos sueltos por acción (corregir ingreso, corregir egreso).
- Sede destino en el egreso por traslado, si hace falta saber a cuál va antes de que la reciban.
- «Anular» revisará las atenciones asociadas cuando exista ese módulo (desarrollo futuro).
- **(v1.2)** Renombrar el módulo a «Cupos» (D-34, «solo como propuesta»; PA-13).
- **(v1.2)** Lugar de atención básica como columna o filtro de la lista de estadías, y en el
  reporte de DOC-29 (cuántos llegan de cada lugar de Básica).
- **(v1.2)** Foto de egreso obligatoria, o solo para ciertos motivos (PA-19).
- **(v1.2)** Ver en «Ver estadía» las fotos de ingreso anteriores (ya se conservan en el historial).
- **(v1.2)** Ofrecer, al ingresar, «usar esta foto también en la ficha» aunque la ficha ya tenga
  foto (hoy se cambia desde la ficha).

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 1.2 (aprobada) | 2026-12-07 | **Aprobada por Edwar** con las propuestas de PA-12 a PA-19 (F-13 D-35). Básica sin módulos (tampoco Usuarios HC); el «módulo de cupos» es este; lugar de atención básica obligatorio; foto en todo ingreso con «No se pudo tomar la foto» y motivo; la foto pasa a la ficha solo si no tiene foto, con motivo del sistema; la foto de ingreso deja de ser recorte; la de egreso no cambia. PA-17 sigue bloqueando producción. Aplicadas en `domain.md` RN-13, RN-49, RN-55 y RN-56, y nuevas RN-69 (Básica como trazabilidad) y RN-70 (foto al ingresar); ajustadas DOC-25 (v1.5) y DOC-26 (v1.4) |
| 1.2 | 2026-12-07 | **Para aprobación de Edwar** (F-13 D-34). **Básica como trazabilidad:** Básica sin módulo ni sedes en Documenta; campo «Lugar de atención básica» (lista configurable, obligatorio con la procedencia «Atención básica»); el módulo se enciende en Estabilización, Resignificación y Atención y Cuidado; la tabla de sedes reales queda con Buenos Aires, Santa Elena y San Cristóbal. **Foto al ingresar** (§3.1): obligatoria en todo ingreso, con cámara o archivo, con la salida «No se pudo tomar la foto» y motivo; pasa a la ficha si no tiene foto; deja de ser recorte del 15/12. Foto de egreso sin cambios. PA-01 actualizada; PA-12 a PA-19 nuevas (PA-12 contradice RN-49; PA-16 toca RN-55 y la decisión 11); CA-21 y CA-35 ajustados; CA-37 a CA-44 nuevos. Construye José |
| 1.1 | 2026-12-02 | Sedes reales de Edwar (F-13 D-31): PA-01 respondida en parte; componentes nuevos Resignificación y Atención y Cuidado |
| 1.0 | 2026-11-24 | **Aprobada por Edwar.** Diecisiete decisiones: módulo aparte «Ingresos y egresos» con las sedes a cargo del superadministrador; auditoría sin valores (historial de la estadía); motivo «Traslado a otra sede del componente»; no se desactiva una sede con personas dentro; reabrir o anular un egreso por fallecimiento pregunta si la persona está viva; Coordinación anula estadías egresadas y filtro «Anuladas»; sin estadías retroactivas; límite de un mes también para la fecha vieja; horas al minuto; días de estadía definidos (America/Bogota); fotos sin sello ni ubicación, solo del componente de la estadía y del superadministrador; diagnósticos y fotos después del 15/12; ingreso desde cualquier componente; mes y capacidad como decisión provisional de Edwar; sin secciones 4.5 y 4.6; punto de control el 4/12 y producción con DOC-26 tras la Ley 1581; sedes reales pedidas por escrito. Alineada con DOC-25 y DOC-26: componente de la sesión sin filtro de componente, aviso también al coordinador líder, opciones con código y texto. PA-02 a PA-08 y PA-10 resueltas; PA-01 y PA-09 abiertas sin bloquear el desarrollo; PA-11 nueva. CA-01 a CA-05, CA-07, CA-08, CA-10, CA-12, CA-14 a CA-18 ajustados; CA-21 a CA-36 nuevos |
| 0.1 | 2026-11-20 | Borrador a partir del documento v1.6 y las decisiones de Edwar |
