# Spec: Componentes libres · módulos asignables, documentos propios y nodos opcionales

| | |
|---|---|
| Historia | DOC-37 |
| Tipo | Historia de usuario · cambia RN-01, RN-08, RN-12, RN-29, RN-49 y RN-51; agrega RN-72 y RN-73 (ver «Reglas que cambian») · v0.2: los módulos pasan a una tabla y la migración de Documentos va por pasos seguros |
| Estado | **Aprobada (Edwar, 2026-12-15)** |
| Versión | 0.8 |
| Fuentes | Decisiones de Edwar del 2026-12-15 (v0.2, ver «Decisiones»). Pedido de Edwar, 2026-12-15: «quiero que yo pueda crear componentes libremente y con los módulos que existan, seleccionables, como el de documentos, y que eso se pueda asignar y sean de ese componente, y que no sea obligatorio un nodo; además, si necesito crear módulos, como estamos haciendo con Estabilización, ahí sí metamos código, pero que sean asignables allí» |
| Base | DOC-25 (acceso por componente), que dejó Documentos solo en Calle y dijo: «Si otro componente lo necesita, va en una spec propia». Esta es esa spec |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | Edwar, 2026-12-15, con las decisiones D-1 a D-12 y las propuestas de las PA abiertas. D-13 (v0.8, calendario): Edwar, 2026-12-16 |

## Problema

Edwar necesita crear componentes nuevos (por ejemplo, «Intervención») y decidir qué módulos usa
cada uno, sin pedir un desarrollo. Hoy puede crear el componente y marcarle módulos, pero choca
con tres límites:

1. **Documentos solo lo puede tener un componente.** Los documentos, las carpetas y los grupos de
   custodia pertenecen a la dependencia, no a un componente. Si un segundo componente abriera el
   módulo, vería los documentos de Calle; por eso la pantalla lo impide (RN-51).
2. **Pide un nodo aunque no haga falta.** El formulario abre con un nodo vacío que es obligatorio
   y no se puede quitar.
3. **Hay módulos que no funcionan solos y nadie lo avisa.** Derivaciones, Supervisión y la
   atención de Seguridad CCTV exigen que la persona de campo esté **en turno** (RN-43), así que
   sin Turnos nadie puede usarlos desde su enlace. Derivaciones y Supervisión, además, exigen
   elegir un nodo.

Aparte, crear un componente con un nodo estando en otro componente fallaba y lo dejaba creado a
medias (por eso decía «Ya existe un componente con ese nombre»). Es un error, no una regla: se
corrige por separado y no espera a esta spec.

## ¿Es viable?

**Sí, y no hace falta rehacer ni escalar el proyecto.** Más de la mitad ya existe desde DOC-25:

| Lo que se pide | Cómo está hoy | Qué falta | Tamaño |
|---|---|---|---|
| Crear componentes libremente | Construido | Nada | — |
| Elegir los módulos de cada componente | Construido: es un dato del componente | Nada | — |
| Que un módulo nuevo aparezca para asignarlo | Construido: al programarlo se agrega a la lista del sistema y sale solo en la pantalla, apagado | Dejarlo como regla y con prueba | Pequeño |
| Que cada módulo tenga sus propios datos por componente | Construido en Turnos, Derivaciones, Supervisión, Seguridad CCTV e Ingresos y egresos | Documentos | — |
| **Documentos propios por componente** | **No existe** | Todo el §3 y pasar lo que hay a Calle (§5) | **Grande: es el trabajo de esta spec** |
| Nodo opcional | Obligatorio al crear, y en Derivaciones y Supervisión | §4 | Pequeño |

**¿Es una relación en la base de datos?** Son dos cosas distintas:

- **Componente y módulos:** hoy cada componente guarda la lista de sus módulos dentro de un campo
  propio. Funciona, pero no se ve como relación en la base de datos. **v0.2 (D-4):** pasa a una
  tabla de catálogo de módulos y una de relación componente–módulo (§2.1). Un módulo sigue siendo
  pantallas y reglas programadas: la fila del catálogo solo lo hace asignable, no lo crea.
- **Componente y documentos:** esta sí es la relación que falta. Cada carpeta, documento, enlace
  de carga y grupo de custodia debe decir de qué componente es. El cómo lo decide el plan.

**Lo delicado no es el tamaño sino el riesgo:** se cambia quién ve documentos que ya están en
Producción. Un error ahí muestra documentos a quien no debe, o se los esconde a quien los usa. Por
eso va por entregas (§7), con conteo antes y después, y se revisa en Pruebas con una copia
representativa de los datos.

**Servidor:** no cambia nada por crear más componentes. Lo que crece es el espacio en disco, según
los archivos que suba cada equipo. Eso, y la migración a AWS, son de DOC-32.

## Comportamiento

### 1. Crear un componente

- Lo crean el **superadministrador** y **Coordinación** (D-1, v0.2), desde «Componentes y nodos» y
  estando en cualquier componente, para que crear componentes no dependa de un desarrollador.
  Crear uno no cambia el componente donde está parado. Quedan en la auditoría quién lo creó y
  cuándo.
- Lo único obligatorio es el **nombre**, que no se repite en la dependencia. Los módulos y los
  nodos se pueden dejar vacíos y completar después.
- El componente nuevo empieza **vacío**: no copia nada de otro.
- Aparece de inmediato en el selector «Componente» del menú y en el formulario de usuarios, para
  asignarle personas.
- Si algo falla al guardar, no queda nada creado y se puede reintentar con el mismo nombre.
- **Quién entra a trabajarlo (v0.3, D-8):** crear un componente no da acceso a él. Para que alguien
  trabaje dentro, se le asigna ese componente en «Administración → Usuarios», como hoy: cada
  usuario tiene un componente por dependencia. El coordinador líder y el superadministrador lo
  eligen en el menú.

### 1.0 La lista de «Componentes y nodos» y la confirmación (v0.4, D-9)

- Hoy la tabla de «Componentes y nodos» muestra **solo el componente donde está parado** el
  usuario (DOC-25, P-01), y además abre con el filtro «Activo: Sí». Por eso, al crear uno nuevo,
  no aparece en la lista y parece que no se creó.
- **Cambia:** el superadministrador y el coordinador líder ven en esa tabla **todos los componentes
  de la dependencia**, activos e inactivos, con su estado; el filtro «Activo» queda para usarlo,
  pero no oculta nada al abrir. Coordinación ve el suyo y los que creó.
- Ver la fila de un componente **no da acceso a sus datos**: muestra nombre, nodos, módulos,
  estado y cantidades. Sus documentos, turnos y casos se siguen viendo solo desde dentro de ese
  componente (RN-01).
- **Al crear un componente** la pantalla confirma: «Componente «Intervención» creado.» y el nuevo
  aparece de inmediato en la lista, sin recargar. Si no se pudo crear, dice por qué y no queda
  nada a medias (CA-02).

### 1.1 Activar, desactivar, editar y eliminar: solo el superadministrador (v0.3, D-7)

- **Activar y desactivar** un componente, **editarlo** (nombre y módulos, una vez creado) y
  **eliminarlo** lo hace **solo el superadministrador**. Coordinación crea el componente, con sus
  módulos y nodos iniciales, pero después no lo cambia, no lo apaga ni lo borra. En pantalla, a
  Coordinación no le salen esas acciones, y el servidor las rechaza aunque se envíen a mano.
- **Desactivar** no borra nada: el componente sale del selector y del formulario de usuarios, y
  sus usuarios dejan de entrar a él. Al activarlo otra vez, todo sigue ahí.
- **Eliminar** exige tres condiciones, en este orden (v0.6, D-11):
  1. **Desactivado antes.** Un componente activo no muestra «Eliminar»; primero se desactiva.
  2. **Vacío:** sin usuarios asignados y sin ningún registro propio (personas de campo, turnos,
     casos, documentos, sedes…). Si tiene algo, la pantalla dice qué tiene y no deja eliminarlo:
     se queda desactivado. El negocio no borra datos (constitución IV).
  3. **Confirmación:** escribir el nombre del componente y un motivo.
  Sirve para quitar los creados por error o de prueba. Queda en la auditoría quién lo eliminó,
  cuándo, su nombre y el motivo.
- **Toda acción que quita o apaga algo pide confirmación** (v0.7, D-12): desactivar o eliminar un
  componente, apagar un módulo y desactivar o quitar un nodo. Antes de hacerla, la pantalla
  pregunta «¿Estás seguro de desactivar el componente «Intervención»?» (o de lo que sea), dice en
  una línea qué va a pasar (por ejemplo: «Sus usuarios dejarán de entrar a él. No se borra nada.»)
  y ofrece **«Sí, desactivar»** y **«Cancelar»**. Con «Cancelar» no cambia nada. Activar o encender
  no pregunta.
- Las reglas del día a día del componente (cargos, salida mínima, tipos de turno, puntos
  críticos) y la gestión de turnos siguen siendo de la **Coordinación de ese componente** (D-10):
  el superadministrador maneja nombre, módulos y estado.
- **Cada módulo asignado es exclusivo del componente** (D-6, D-10): sus datos y su configuración
  son de ese componente y no se mezclan con los de otro que tenga el mismo módulo.

### 2. Asignar módulos

- «Módulos» muestra **todos los que existen en el sistema**, y se puede marcar cualquiera en
  cualquier componente, incluido Documentos.
- **Al crear** el componente, Coordinación le marca sus módulos, también Documentos (D-2, v0.2).
  **Después**, encender y apagar módulos es **solo del superadministrador** (v0.3, D-7).
- **Un módulo nuevo se programa** (con su spec, como los de Estabilización). Al publicarlo aparece
  en la lista, **apagado en todos los componentes**, y el superadministrador lo enciende donde
  haga falta. No se crea desde la pantalla.
- **Módulos que necesitan otro.** Al marcar Derivaciones, Supervisión o Seguridad CCTV sin Turnos,
  la pantalla avisa y **deja guardar** (PA-01): «Sin Turnos, las personas de campo no podrán
  atender desde su enlace: tienen que estar en turno.»
- **Apagar un módulo no borra nada:** deja de verse. Al encenderlo otra vez, todo sigue ahí.

### 2.1 Los módulos, como relación en la base de datos (v0.2)

Hoy la lista de módulos de cada componente se guarda **dentro de un campo del componente** (una
lista en formato JSON). Funciona, pero en la base de datos no se ve como relación, no tiene llave
foránea y no guarda quién encendió qué ni cuándo. Edwar pidió que quede bien organizado (D-4):

- **Catálogo de módulos:** una tabla con los módulos que existen (Documentos, Turnos,
  Derivaciones, Seguridad CCTV, Supervisión, Usuarios HC, Ingresos y egresos). Cada módulo nuevo
  que se programe agrega su fila y aparece como opción en todos los componentes, apagado.
- **Componente con módulo:** una tabla de relación entre componente y módulo, con si está
  encendido, quién lo encendió o apagó y cuándo. Apagar no borra la fila: la deja apagada.
- Lo que se ve en pantalla no cambia: los mismos checks en «Componentes y nodos».
- La lista vieja dentro del componente **se conserva una versión más** mientras la tabla nueva se
  comprueba en Producción, y se retira en una entrega posterior (§5.1).

### 3. Cada componente con sus documentos

- Cada **carpeta, documento, enlace de carga y grupo de custodia** pertenece a un componente: el
  elegido al crearlo.
- En Documentos cada quien ve **solo lo del componente donde está**: carpetas, búsqueda, filtros,
  contadores, vista previa, descargas, versiones y comentarios. Lo de otro componente da «No
  encontrado», también por dirección directa.
- Una subcarpeta y un documento son siempre del mismo componente que la carpeta que los contiene.
- **Copiar y mover** (RN-09) solo ofrece carpetas del mismo componente (PA-02).
- **Grupos de custodia** (RN-08): cada componente tiene los suyos, con sus usuarios. El grupo
  «Responsables de Seguridad CCTV» hoy existe solo para Calle y **queda de Calle** (D-3). Queda
  preparado para que, si otro componente enciende Seguridad CCTV, tenga su propio grupo: ser
  responsable en uno no deja ver las imágenes de otro.
- **Tipos de documento y etiquetas:** siguen compartidos por la dependencia (PA-03). Son nombres
  para clasificar; no muestran documentos de nadie.
- **Enlaces de carga** (RN-12): lo que llega por un enlace queda en el componente de su carpeta.
  **Los enlaces ya entregados siguen funcionando igual**, con la misma dirección.
- **Fotos y evidencias de los módulos** (turnos, derivaciones, supervisión, CCTV): quedan en el
  componente del registro, tenga o no encendido Documentos. Se siguen viendo desde su módulo, y
  si después se enciende Documentos, aparecen allí.
- **Coordinador líder y superadministrador** ven los documentos del componente que eligieron
  (RN-50), no los de todos juntos.
- **Carpetas iniciales (v0.2, D-2):** la primera vez que se enciende Documentos en un componente
  que no tiene carpetas, se crean solas las mismas cuatro para todos: «Actas de comité»,
  «Informes», «Normativa» y «Formatos» (las que tuvo Calle al empezar). Están vacías y cada
  componente las renombra, las inactiva o crea las suyas. La lista vive en la configuración de la
  plataforma, no en el código. Si el componente ya tiene carpetas, no se crea nada.

### 4. Nodos opcionales

- El formulario de un componente nuevo abre **sin nodos**. «Agregar nodo» sigue disponible, al
  crear o después.
- **Si el componente no tiene nodos activos,** las pantallas no piden nodo y el registro queda «Sin
  nodo» en listas, fichas y reportes. Aplica a Derivaciones, Supervisión, Seguridad CCTV, los
  enlaces por cédula y los enlaces de carga.
- **Si tiene al menos uno,** todo sigue como hoy: donde el nodo es obligatorio, lo sigue siendo.
  Calle no nota ningún cambio.

### 5. Lo que ya existe pasa a su componente

- Una foto o evidencia de un módulo pasa al componente de su registro (el turno, el caso o la
  supervisión).
- **Todo lo demás pasa al componente que hoy tiene Documentos:** Calle.
- Nada se borra, se renombra ni cambia de dirección.
- Los registros de auditoría antiguos que no dicen su componente los sigue viendo solo Calle. Hoy
  los ve «el componente que tenga Documentos»: sin este ajuste, al encenderlo en otro, ese otro
  vería la auditoría de Calle.
- Antes y después se cuentan carpetas, documentos, enlaces y grupos. Si los totales no coinciden, o
  algo no tiene un componente claro, la actualización se detiene y lo informa; no lo adivina.

### 5.1 Migración sin riesgo para Producción (v0.2, D-5)

Edwar pidió que la actualización de la base de Producción sea limpia y no pueda dañar lo que hay.
Va así, y cada paso se comprueba antes del siguiente:

1. **Solo agregar.** La primera migración agrega el componente como dato **opcional** a carpetas,
   documentos, grupos de custodia, recepciones y a la pertenencia de los enlaces de carga, y crea
   las tablas de módulos. No borra, no renombra y no cambia nada de lo que existe: lo de hoy
   sigue funcionando igual aunque el paso siguiente no se corra.
2. **Llenar en un paso aparte.** Un comando marca lo existente (§5) y copia los módulos de cada
   componente a la tabla nueva. Cuenta antes y después y compara; si algo no cuadra, deshace todo
   y se detiene, sin dejar nada a medias. No mueve archivos ni cambia rutas en el disco.
3. **Volver obligatorio** el componente solo después de comprobar que todo quedó lleno, en otra
   migración.
4. **Retirar la lista vieja** de módulos solo en una entrega posterior, con la tabla nueva ya
   probada en Producción.
5. **Copia de seguridad** completa de la base de Producción antes de desplegar, comprobando que se
   puede restaurar.
6. **Ensayo** con una copia de Producción en el servidor de Pruebas: la misma actualización, los
   mismos conteos y un recorrido de Calle que muestre todo igual que antes.
7. **Cada migración con su reversa**, por si hay que devolverse.

El despliegue corre las migraciones solo (`bin/deploy.sh`): por eso los pasos 2, 3 y 4 van en
despliegues distintos y el comando del paso 2 se corre a mano, después de revisar la copia de
seguridad. Juntar las entregas 3 y 4 (v0.8, D-13) no quita ningún paso: una sola entrega puede salir
en más de un despliegue. Lo que estos pasos dicen de las tablas de módulos (parte de los pasos 1 y
2, y el paso 4) va con la entrega 2, aplazada.

### 6. Auditoría

- Crear un componente y cambiar sus módulos ya queda en la auditoría. Al cambiar módulos, el
  registro dirá **cuáles se encendieron y cuáles se apagaron**.
- Lo que se hace con documentos, también lo que llega por enlaces de carga, queda en la auditoría
  de su componente.

### 7. Entregas

Orden y calendario según D-13 (v0.8): hay que entregar el **lunes 21/12/2026**. Se conservan los
números de antes para no confundir las referencias. Cada una se prueba y se publica sola:

- **Entrega 1. Nodos opcionales, quién crea componentes y aviso de módulos** (§1, §2, §4). No toca
  documentos. Ya permite crear «Intervención» con Turnos y Derivaciones.
- **Entrega 3+4. Documentos por componente, con sus carpetas iniciales** (§2, §3 y §5, con §5.1).
  Es una sola entrega, con dos partes en este orden:
  1. **Documentos amarrados a Calle, por dentro.** Todo queda con su componente y el módulo sigue
     solo en Calle. En pantalla no debe notarse nada; eso es lo que se comprueba.
  2. **Abrir Documentos a los demás, con sus carpetas iniciales.** Se quita el bloqueo, solo
     después de verificar la parte 1 en Producción.

  Puede salir en más de un despliegue, para cumplir todos los pasos de §5.1.
- **Entrega 2, aplazada y sin fecha. Módulos en tabla** (§2.1, pasos 1 y 2 de §5.1 para los
  módulos). En pantalla no cambia nada. Mientras tanto, los módulos de cada componente siguen en la
  lista de hoy; esa lista se retira en una entrega posterior a esta (paso 4 de §5.1).

### 8. Qué no cambia

- Los roles, quién crea usuarios y que cada usuario tiene **un solo componente** por dependencia.
- Usuarios HC sigue con **una ficha por persona** para todos los componentes (RN-52).
- Una persona de campo se registra una sola vez en la dependencia: la misma cédula no puede estar
  en dos componentes (ver C-04).
- Las direcciones de los QR y enlaces ya entregados.

## Preguntas abiertas

Con la aprobación del 2026-12-15 quedan aceptadas las propuestas de PA-01 a PA-06 y PA-10.

| PA | Pregunta | Propuesta | Bloquea |
|---|---|---|---|
| PA-01 | Al marcar Derivaciones, Supervisión o Seguridad CCTV sin Turnos, ¿avisar, impedirlo o marcar Turnos solo? | **Avisar y dejar guardar**: la oficina sí puede registrar casos, y Turnos se puede encender después | Entrega 1 |
| PA-02 | ¿Se puede pasar un documento de un componente a otro? | **No en esta versión.** Se descarga y se sube en el otro. Moverlo cambia quién lo ve y necesita sus propios permisos (C-01) | Entrega 3+4 |
| PA-03 | Tipos de documento y etiquetas, ¿compartidos o de cada componente? | **Compartidos**, como hoy: «Acta» o «Informe» sirven a todos | Entrega 3+4 |
| PA-04 | ¿Habrá documentos comunes que vean todos los componentes (formatos, normativa)? | **No en esta versión** (C-02). Primero que cada uno vea solo lo suyo | Entrega 3+4 |
| PA-05 | Si se apaga Documentos en un componente, ¿sus enlaces de carga vigentes siguen recibiendo? | **Sí**, hasta que venzan o se revoquen: quien envía es externo y no debe perder su envío. Lo recibido se ve al encender el módulo | Entrega 3+4 |
| PA-06 | ¿Hay carpetas en Documentos de Calle que en realidad sean de otro componente? | Edwar lo revisa en Producción antes de la entrega 3+4. Si las hay, da la lista y se asignan en la misma actualización | Entrega 3+4 |
| PA-07 | (v0.2) Coordinación crea componentes y enciende módulos: ¿en cualquier componente de la dependencia o solo en el suyo y en los que crea? | **Resuelta por D-7 (v0.3):** Coordinación solo crea, con módulos y nodos iniciales; después, editar, encender o apagar módulos, activar, desactivar y eliminar es solo del superadministrador | — |
| PA-08 | (v0.2) Un usuario de Coordinación pertenece a un solo componente: ¿al crear uno nuevo, cómo entra a trabajarlo? | **Resuelta por D-8 (v0.3):** se le asigna el componente en «Administración → Usuarios». Ojo: como cada usuario tiene un componente por dependencia, una coordinación que se asigna el nuevo deja el suyo (C-05) | — |
| PA-09 | (v0.3) «Solo el superadministrador edita el componente»: ¿incluye las reglas del día a día (cargos, salida mínima, tipos de turno, puntos críticos)? | **Resuelta por D-10 (v0.5):** no. El superadministrador maneja nombre, módulos y estado; las reglas y la gestión de turnos son de la Coordinación de cada componente | — |
| PA-10 | (v0.3) ¿Qué cuenta como «nunca se usó» para poder eliminar? | Sin usuarios asignados y sin filas propias en ninguna tabla con componente (incluida la auditoría, salvo la de su creación). Los nodos y las reglas que se le pusieron al crearlo se eliminan con él | Entrega 1 |

## Criterios de aceptación

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | El superadministrador o Coordinación (v0.2, D-1), estando en Calle, crea un componente solo con el nombre, sin módulos ni nodos; sigue en Calle y el nuevo aparece en el selector y en el formulario de usuarios. Edición y Lectura no pueden crearlo | Por construir |
| CA-02 | Crear un componente con módulos y nodos guarda todo; si falla un nodo, no queda nada y el nombre sigue libre | Por construir (el error se corrige aparte, con su prueba) |
| CA-03 | «Módulos» muestra todos los del sistema; un módulo recién agregado aparece ahí y está apagado en los componentes que ya existían | Por construir |
| CA-04 | Marcar Derivaciones, Supervisión o Seguridad CCTV sin Turnos muestra el aviso y deja guardar (según PA-01) | Por construir |
| CA-05 | Apagar un módulo y volver a encenderlo conserva sus datos; mientras está apagado, sus pantallas dan «No tienes permiso» | Por construir |
| CA-06 | Documentos se puede encender en dos componentes a la vez (entrega 3+4) | Por construir |
| CA-07 | Con Documentos en Calle y en otro componente, cada usuario ve en la lista, la búsqueda, los filtros y los contadores solo lo del suyo | Por construir |
| CA-08 | Abrir, previsualizar, descargar, editar, versionar, comentar o inactivar por dirección directa algo de otro componente da «No encontrado», también a Coordinación | Por construir |
| CA-09 | No se puede crear, copiar ni mover una carpeta o un documento hacia una carpeta de otro componente, aunque se envíe a mano | Por construir |
| CA-10 | Un grupo de custodia solo se ve y se asigna en su componente, y solo admite a sus usuarios; un responsable de CCTV de un componente no ve las imágenes de otro | Por construir |
| CA-11 | El coordinador líder ve los documentos del componente elegido y, al cambiarlo, los del otro | Por construir |
| CA-12 | Un enlace de carga entregado antes de la actualización recibe archivos con la misma dirección y quedan en el componente de su carpeta | Por construir |
| CA-13 | Las fotos y evidencias de un componente sin Documentos se ven desde su módulo y no aparecen en los Documentos de otro componente | Por construir |
| CA-14 | Tras la actualización, los totales de carpetas, documentos, enlaces y grupos son los mismos; cada evidencia quedó en el componente de su registro y lo demás en Calle | Por construir (también contra MySQL) |
| CA-15 | Si algo no tiene un componente claro, la actualización se detiene, dice qué es y no deja cambios a medias | Por construir |
| CA-16 | Un usuario de Calle ve en Documentos exactamente lo mismo antes y después de la entrega 3+4 | Por construir y recorrido en Pruebas |
| CA-17 | Otro componente con Documentos no ve la auditoría antigua de Calle; la de sus documentos y enlaces sí la ve | Por construir |
| CA-18 | En un componente sin nodos activos se crea y atiende una derivación, se registra una supervisión y se atiende un caso de CCTV sin que se pida nodo; listas y reportes dicen «Sin nodo» | Por construir |
| CA-19 | En un componente con nodos activos, el nodo sigue siendo obligatorio donde hoy lo es | Por construir |
| CA-20 | Cambiar los módulos deja en la auditoría cuáles se encendieron y cuáles se apagaron | Por construir |
| CA-21 | (v0.2) Coordinación crea un componente y al crearlo le marca módulos, incluido Documentos (después, solo el superadministrador los cambia: CA-28); Edición y Lectura no pueden crearlo | Por construir |
| CA-22 | (v0.2) Encender Documentos en un componente sin carpetas crea «Actas de comité», «Informes», «Normativa» y «Formatos», vacías y solo en ese componente; encenderlo en uno que ya tiene carpetas, o apagarlo y encenderlo otra vez, no crea nada | Por construir |
| CA-23 | (v0.2) Tras la entrega 2 (aplazada, D-13), cada componente tiene en la tabla nueva exactamente los mismos módulos que tenía en la lista; encender y apagar desde la pantalla guarda quién y cuándo, y apagar no borra la fila | Por construir (también contra MySQL) |
| CA-24 | (v0.2) La primera migración solo agrega: con ella aplicada y sin correr el comando de llenado, Documentos y todos los módulos funcionan igual que antes | Por construir |
| CA-25 | (v0.2) El comando de llenado, si un conteo no cuadra, deshace todo y no deja datos a medias; corrido dos veces, no duplica ni cambia nada | Por construir (también contra MySQL) |
| CA-26 | (v0.2) Cada migración nueva se revierte sin perder datos | Por construir |
| CA-27 | (v0.2) El grupo «Responsables de Seguridad CCTV» queda en Calle con sus mismos usuarios; los responsables siguen viendo las imágenes como antes | Por construir |
| CA-28 | (v0.3) Solo el superadministrador activa, desactiva, edita (nombre y módulos) y elimina componentes; Coordinación no ve esas acciones y el servidor las rechaza aunque se envíen a mano | Por construir |
| CA-29 | (v0.3) Desactivar un componente lo saca del selector y del formulario de usuarios y sus usuarios no entran; activarlo de nuevo lo devuelve con todos sus datos | Por construir |
| CA-35 | (v0.7) Desactivar o eliminar un componente, apagar un módulo y desactivar o quitar un nodo muestran «¿Estás seguro…?» con lo que va a pasar; «Cancelar» no cambia nada y «Sí» hace la acción; activar o encender no pregunta | Por construir |
| CA-30 | (v0.6) Eliminar exige que el componente esté desactivado, vacío (sin usuarios ni registros) y que se escriba su nombre y un motivo; activo no muestra «Eliminar»; con cualquier registro no se elimina y la pantalla dice qué tiene; lo eliminado queda en la auditoría con el motivo | Por construir |
| CA-31 | (v0.3) Crear un componente no da acceso a quien lo crea; asignarlo en «Usuarios» sí | Por construir |
| CA-32 | (v0.4) El superadministrador y el coordinador líder ven en «Componentes y nodos» todos los componentes de la dependencia, activos e inactivos, estando en cualquiera; Coordinación ve el suyo y los que creó | Por construir |
| CA-33 | (v0.4) Ver la fila de otro componente no muestra ni abre sus documentos, turnos ni casos | Por construir |
| CA-34 | (v0.4) Al crear un componente sale la confirmación con su nombre y aparece en la lista sin recargar | Por construir |

## Reglas que cambian

Se aplican al aprobar esta spec, cada una con su entrega.

- **RN-51 (se reemplaza, entrega 3+4):** «**Documentos de cada componente.** Cada carpeta, documento,
  enlace de carga y grupo de custodia pertenece a un componente y solo se ve desde él. Documentos se
  puede encender en cualquier componente. Los tipos de documento y las etiquetas se comparten en la
  dependencia.»
- **RN-01 (entrega 3+4):** deja de decir que documentos, carpetas y enlaces de carga no tienen
  componente.
- **RN-08 (entrega 3+4):** los grupos de custodia son de un componente, también el de responsables de
  Seguridad CCTV.
- **RN-12 (entrega 3+4):** lo recibido queda en el componente de la carpeta del enlace.
- **RN-29 (entrega 1):** el nodo se pide solo si el componente tiene nodos activos. Lo mismo vale
  para supervisión y para atender un caso de CCTV (RN-67).
- **RN-49 (entrega 1):** un módulo nuevo llega apagado a todos los componentes; apagarlo no borra.
- **RN-49 (entrega 1, v0.3):** Coordinación marca los módulos al crear un componente; después,
  encenderlos y apagarlos, y activar, desactivar, editar y eliminar el componente, es solo del
  superadministrador (D-7). **(Entrega 2, aplazada por D-13)** la relación componente–módulo vive en su propia
  tabla, con quién y cuándo.
- **RN-73 (nueva, entrega 3+4, v0.2):** «**Carpetas iniciales.** La primera vez que un componente
  enciende Documentos sin tener carpetas, recibe «Actas de comité», «Informes», «Normativa» y
  «Formatos», vacías. La lista es configuración de la plataforma.»
- **RN-72 (nueva, entrega 1):** «**Nodos opcionales.** Un componente puede no tener nodos. Sin nodos
  activos, ninguna pantalla pide nodo y el registro queda «Sin nodo».» (RN-71 está reservada por
  DOC-36.)

## Decisiones

Edwar, 2026-12-15 (v0.2):

| D | Decisión |
|---|---|
| D-1 | Los componentes los crean el superadministrador y también Coordinación, «para que sea autosustentable» y no dependa de soporte diario |
| D-2 | Coordinación también enciende Documentos en un componente. Las carpetas iniciales son las mismas cuatro para todos («Actas de comité», «Informes», «Normativa» y «Formatos»); cada componente las cambia si quiere |
| D-3 | El grupo de responsables de Seguridad CCTV es hoy solo de Calle y así queda; se deja preparado para otros componentes |
| D-4 | La relación componente–módulo debe verse en la base de datos como relación, no como una lista dentro del componente |
| D-5 | La migración de Producción tiene que ser limpia: no puede dañar lo que está en Producción (§5.1) |
| D-6 | Los datos de cada componente son independientes; solo se comparten los usuarios del sistema (Administración). Se mantiene, como excepción ya vigente, Usuarios HC con una ficha por persona (RN-52) |
| D-7 | (v0.3) Coordinación crea componentes, pero activar, desactivar, editar y eliminar componentes es solo del superadministrador (Edwar: «solo yo») |
| D-8 | (v0.3) Para trabajar en un componente, a la persona se le asigna en «Usuarios» a qué componente tiene acceso |
| D-12 | (v0.7) Toda acción negativa (desactivar, eliminar, apagar) pregunta «¿Estás seguro…?» y se responde sí o cancelar |
| D-11 | (v0.6) Para eliminar un componente: primero desactivado, después vacío, y se confirma con su nombre y un motivo |
| D-10 | (v0.5) Las reglas del día a día y la gestión de turnos son de la Coordinación de cada componente; lo que se asigna a un componente queda parametrizado y exclusivo de él |
| D-9 | (v0.4) «Componentes y nodos» lista todos los componentes creados en el sistema, y al crear uno la pantalla lo confirma. Eliminar, solo un componente vacío (ratificado) |
| D-13 | (v0.8, 2026-12-16) Cambio de calendario: hay que entregar el lunes 21/12. Se aplaza la entrega 2 (módulos en tabla) y se juntan la 3 y la 4 (Documentos por componente, con sus carpetas iniciales) en una sola entrega (§7). Ninguna otra regla cambia: D-4 sigue en pie, solo se aplaza, y los pasos de §5.1 se mantienen |

## Para tener en cuenta en el plan

- Un enlace de carga ya puede tener un componente, pero con **otro significado**: indica que quien
  envía se identifica con su cédula. Sin él, pide nombre y correo. Llenar ese dato en los enlaces
  viejos para decir «es de Calle» les cambiaría el formulario: la pertenencia va aparte.
- Las carpetas de los módulos se reconocen hoy por su nombre («Turnos · Calle»). Para asignar lo que
  ya existe manda el registro al que pertenece cada archivo, no el nombre de la carpeta.

## Candidatos para la siguiente versión

| C | Candidato |
|---|---|
| C-01 | Pasar una carpeta o un documento de un componente a otro, con permiso y auditoría |
| C-02 | Documentos comunes a todos los componentes (formatos, normativa), solo para leer |
| C-03 | Crear un componente copiando la configuración de otro (reglas, cargos, tipos de turno) |
| C-04 | Una persona de campo en dos componentes a la vez |
| C-05 | Un usuario con acceso a más de un componente sin ser coordinador líder |
| C-06 | Espacio en disco usado por cada componente |

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.8 | 2026-12-16 | D-13, decisión de Edwar (calendario): entregar el lunes 21/12; la entrega 2 (módulos en tabla) se aplaza y la 3 y la 4 se juntan en una sola (§7). Se ajustan las menciones de entrega en §5.1, preguntas, criterios y reglas. Ninguna regla ni criterio cambia |
| 0.7 | 2026-12-15 | **Aprobada por Edwar.** La aprobación se dio sobre la v0.5 (D-1 a D-10 y las propuestas de PA-01 a PA-06 y PA-10); D-11 y D-12 son decisiones suyas del mismo día, agregadas después |
| 0.7 | 2026-12-15 | D-12: confirmación «¿Estás seguro…?» con «Sí» y «Cancelar» en toda acción que quita o apaga algo (§1.1, CA-35) |
| 0.6 | 2026-12-15 | D-11: eliminar exige componente desactivado, vacío y confirmación con nombre y motivo (§1.1, CA-30) |
| 0.5 | 2026-12-15 | D-10: reglas y turnos, de la Coordinación de cada componente (PA-09 resuelta); cada módulo asignado es exclusivo del componente |
| 0.4 | 2026-12-15 | D-9: la tabla de «Componentes y nodos» lista todos los componentes de la dependencia para el superadministrador y el coordinador líder (§1.0), con confirmación al crear; Edwar ratifica eliminar solo componentes vacíos. CA-32 a CA-34 |
| 0.3 | 2026-12-15 | Decisiones de Edwar D-7 y D-8: solo el superadministrador activa, desactiva, edita y elimina componentes (§1.1; eliminar solo si nunca se usó); Coordinación solo crea; el acceso se da en «Usuarios». PA-07 y PA-08 resueltas; nuevas PA-09 y PA-10; CA-28 a CA-31 |
| 0.2 | 2026-12-15 | Decisiones de Edwar (D-1 a D-6): Coordinación crea componentes y enciende módulos, incluido Documentos; carpetas iniciales; grupo de CCTV queda en Calle; módulos en tabla de relación (§2.1); migración por pasos sin riesgo para Producción (§5.1); cuatro entregas; PA-07 y PA-08; CA-21 a CA-27; RN-73 |
| 0.1 | 2026-12-15 | Borrador con el pedido de Edwar: componentes libres, todos los módulos asignables, documentos propios por componente y nodos opcionales; con el análisis de viabilidad |
