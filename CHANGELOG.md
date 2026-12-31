# Cambios de Documenta

Cada versión que llega a producción se anuncia sola por la campana a todos los
usuarios, con el texto de su sección. Escribe la sección **antes** de fusionar a
`main`: el número es el que tendrá (mira el menú lateral en pruebas: `v2.N-beta`
quiere decir que la próxima es `v2.N`).

Mientras no se fusione a `main`, todo lo nuevo se suma a la misma sección: es una
sola versión. La siguiente sección se abre después de esa fusión.

Cada viñeta, corta y para quien no programa.

<!--
  «Sin publicar» (DOC-25): al fusionar a main, cambia el título por el número de la versión;
  el aviso de la campana solo lee secciones «## vN.N». Este comentario va fuera de la sección
  para que no salga en el aviso.
-->

## Sin publicar

Seguridad CCTV:

- **Filtro «Registró» en Seguridad CCTV:** en la lista y en el reporte se puede ver solo los casos que registró una persona (se elige una a la vez, por su nombre). Las cifras, el Excel y el ZIP salen con ese mismo filtro.

Usuarios HC (se publica cuando el superadministrador encienda el módulo):

- **Causa de fallecimiento en Usuarios HC:** al marcar a una persona como «Fallecida» en «Corregir» ahora se escribe la causa (si no se conoce, «No se conoce»). Se ve en la ficha solo para quienes pueden ver la caracterización (no para Lectura), no sale en la lista ni en Ingresos y egresos, y si se cambia queda en el historial.
- **Usuarios HC** (grupo «Personas atendidas» del menú): la ficha de cada habitante de calle atendido (en Estabilización, Resignificación y Atención y Cuidado; Básica no lo tiene). El superadministrador enciende el módulo en cada componente desde «Componentes y nodos»; lo abren todos los roles, desde Lectura.
- **Lista y búsqueda:** se busca por nombre, alias, documento o número de ficha, con varias palabras, sin importar tildes ni mayúsculas. Si se corrigió un dato, buscar el anterior lleva a la ficha vigente. Se ven las fichas de todos los componentes que tienen el módulo, nunca las de otra dependencia, y solo con los datos de identificación (sin fotos).
- **Nueva ficha:** se crea con tipo y número de documento (o «Sin documento» y un nombre provisional). Mientras se escribe, avisa si ya hay alguien parecido; un documento o un número de ficha repetido no deja guardar.
- **Foto de la persona:** se toma con la cámara o se elige de la galería, sin sello ni ubicación. No sale en la lista: se ve dentro de la ficha, al corregirla, y cada vez queda registrado quién la vio. Cambiarla conserva la anterior.
- **Corregir una ficha** (Edición en adelante del componente donde se creó, y Administración en cualquiera): cada corrección pide su motivo y queda en el historial con el dato anterior, quién y cuándo. Si otra persona cambió la ficha mientras se editaba, el sistema avisa y no pisa su cambio.
- **Caracterización** (salud y situación social: EPS, sustancias, discapacidad, tiempo en calle y más): todo es opcional. Cambiar o quitar un dato que ya estaba pide motivo; llenar uno vacío, no. La ven solo Edición en adelante del componente que creó la ficha, y Administración. Lectura y el otro componente ven la identificación, no la caracterización.
- **Componente o estado:** la lista de Usuarios HC dice en qué componente está activa cada persona (o «Inactivo» si no está dentro de ninguna sede). Se puede filtrar por **Estado** (Todos, Activos, Inactivos) y por **Componente** (donde está activa ahora).
- **Registrar ingreso desde la lista:** cada persona viva que no está dentro de una sede tiene el enlace «Registrar ingreso», que abre la ventana de Ingresos y egresos con la persona ya elegida (para quien puede registrar ingresos).

Ingresos y egresos (se publica cuando el superadministrador encienda el módulo, junto con Usuarios HC):

- **Ingresos y egresos** (grupo «Personas atendidas» del menú): cada persona que entra a una sede y sale queda como una estadía, con su fecha y hora, su sede y sus datos. El superadministrador enciende el módulo en cada componente desde «Componentes y nodos». Lectura ve la lista; Edición en adelante registra, corrige y abre la estadía completa.
- **Registrar ingreso y egreso** (Edición en adelante): la fecha y la hora se escriben a mano, vacías al abrir, sin segundos. No se aceptan fechas futuras ni de hace más de un mes (Coordinación en adelante sí puede pasar del mes), ni estadías que se crucen con otra de la misma persona. Una persona solo puede estar dentro de una sede a la vez; si ya está en otro componente, el aviso dice cuál. Si algo no se puede guardar, el aviso dice qué corregir y lo escrito se conserva.
- **Aviso de capacidad:** al llegar o pasar la capacidad de la sede, el sistema avisa, pero deja guardar.
- **Sedes y capacidad** (solo el superadministrador): crear sedes, cambiarles el nombre, activarlas o desactivarlas y cambiar su capacidad (de 1 a 99.999, con fecha desde la que vale y motivo). Una sede con personas dentro no se desactiva. Las capacidades anteriores quedan guardadas.
- **Egreso por fallecimiento:** deja a la persona como «Fallecida» en su ficha. Si se quiere reabrir o anular, el sistema pregunta «¿La persona está viva?».
- **Corregir, reabrir y anular** (corregir: Edición en adelante; reabrir y anular: Coordinación en adelante): todo con motivo y sin borrar nada. Cada cambio queda en el historial de la estadía con el dato anterior, el nuevo, quién y cuándo. Una estadía anulada no cuenta y solo se ve con el filtro «Anuladas».
- **Ver estadía** (Edición en adelante): muestra el ingreso, el egreso, quién los registró y el historial completo. Cada vez que se abre, queda registrado en la auditoría.

## v2.38

- Cambiar mi contraseña: en «Mi perfil», sección «Contraseña», cada persona se pone una contraseña propia, sin salir de Documenta. Sirve para todas las aplicaciones del Comité. Por seguridad, si hace más de 10 minutos que escribiste tu contraseña, Authentik te la pide otra vez antes de dejarte cambiarla. Tiene mínimo 10 caracteres y no puede llevar tu cédula. Tras 5 intentos fallidos hay que esperar unos minutos.
- Cambio obligatorio: quien entra por primera vez con una contraseña temporal tiene que ponerse una propia antes de seguir. Mientras no lo haga, solo ve esa pantalla y «Cerrar sesión».
- Aviso en la campana: al cambiar tu contraseña llega un aviso con la fecha y la hora. Si no fuiste tú, avisa a tu coordinación.
- Pedir cambio de contraseña (Coordinación en adelante, en Administración → Usuarios): cuando le entregas una contraseña temporal a alguien, esta opción hace que tenga que cambiarla al entrar. Queda en la auditoría.
- Ayuda en el ingreso: la pantalla de ingreso dice a quién pedir ayuda si es tu primera vez o no recuerdas tu contraseña.
- Contraseña de emergencia (superadministrador): ahora pide la contraseña actual, mínimo 12 caracteres, no puede ser igual a la actual y limita los intentos. Al cambiarla se cierran las demás sesiones abiertas. Solo la puede cambiar el superadministrador.
- Componentes y nodos, crear un componente (Coordinación en adelante; antes, solo el superadministrador): basta con el nombre. Al crearlo se marcan los módulos que va a usar; después, solo los cambia el superadministrador. Crear un componente no da acceso a él: lo asigna Administración, en Usuarios.
- Lista de componentes: Administración ve todos los de la dependencia, activos e inactivos, con sus módulos y su estado. Coordinación ve el suyo y los que creó. Ver la fila no abre los datos de otro componente.
- Botones separados: «Reglas y nodos» para Coordinación, en su componente. «Nombre y módulos», «Activar» y «Desactivar», solo para el superadministrador. Desactivar pregunta antes y no borra nada.
- Nodos opcionales: un componente puede no tener nodos. En ese caso Documenta no pide nodo en derivaciones, supervisión, Seguridad CCTV ni personas de campo. Donde hay nodos, como en Calle, todo sigue igual.
- Aviso al marcar módulos: Derivaciones, Supervisión o Seguridad CCTV sin Turnos muestran un aviso, porque las personas de campo tienen que estar en turno para atender desde su enlace. Se puede guardar igual.
- Auditoría de módulos: al cambiar los módulos de un componente queda cuáles se encendieron y cuáles se apagaron.
- Supervisión, enlace público: la hora de la visita vuelve a salir llena con la hora actual. Antes el campo aparecía vacío.
- Correos: si un correo tiene un espacio por dentro, Documenta avisa y no lo guarda.

## v2.6

- Auditoría: la página ya no falla al mostrar la corrección de un caso de Seguridad CCTV. Cada cambio se lee completo: cómo estaba el dato y cómo quedó.
- También llegaron, sin aviso: en Seguridad CCTV, el reporte con filtros, el Excel con enlaces a las imágenes y la descarga en ZIP con las imágenes; y la pregunta «¿Se hizo la derivación?», que ahora hay que responder Sí o No al atender un caso o al cerrarlo sin enlace.

## v2.5

- **Seguridad CCTV, «¿Se hizo la derivación?»:** al atender un caso por el enlace, y al cerrarlo sin enlace, ahora hay que responder Sí o No. Es solo un dato: no crea ninguna derivación. Se ve en la ficha del caso y en la última columna de la hoja «Casos» del Excel; los casos anteriores salen con «—». Mientras el caso está Atendido, «Corregir» permite cambiar la respuesta.

## v2.4

- **Reporte de Seguridad CCTV con filtros:** además de las fechas, se filtra por estado, entidad, comuna, nodo o se busca por número de caso, cédula, nombre o texto. Las cifras, el Excel y el ZIP salen con los mismos filtros.
- **Excel de Seguridad CCTV:** las imágenes ahora van como enlace «Ver imagen» (abre en Documenta, solo si iniciaste sesión y tienes permiso, y queda en la auditoría), así que el archivo pesa mucho menos. Trae también quién registró, cerró o anuló cada caso y por qué.
- **Excel + imágenes (ZIP) en Seguridad CCTV** (responsable, Coordinación y Administración): el Excel y una carpeta por caso con su soporte y sus evidencias. En ese Excel cada imagen se ve en pequeño y «Ver imagen» abre la del ZIP, sin internet. Si el rango pesa demasiado, te pide acortarlo en vez de fallar.
- **Excel de derivaciones:** las fotos ahora van como enlace «Ver foto». El enlace abre la foto en Documenta, solo si iniciaste sesión y tienes permiso, y cada apertura queda en la auditoría. El soporte en PDF sigue igual. El Excel sale más rápido y liviano.
- **Excel con fotos (derivaciones, supervisión y CCTV):** ya no falla cuando el rango tiene muchas fotos.
- **Componentes y nodos:** crear un componente con nodos ya no falla ni lo deja creado a medias (al reintentar decía «Ya existe un componente con ese nombre»).

## v2.3

- Al arrastrar una carpeta a la carga de documentos, ahora avisa que se elijan los archivos de adentro (antes fallaba con «Se perdió la conexión»).
- **Completar evidencias desde la ficha:** en Derivaciones (casos Solucionados, Edición en adelante) y en Seguridad CCTV (casos Atendidos o Cerrados, responsables, Coordinación y Administración), las tarjetas «Sin archivo» se llenan con **Cargar evidencia**, desde el celular o el computador. No se reemplaza una evidencia que ya existe (para eso se sube una nueva versión en el repositorio) y el caso no cambia. El cierre a mano por contingencia sigue siendo solo del superadministrador.
- **Seguridad CCTV** (Atención territorial, solo en Calle): la oficina registra los requerimientos de seguridad que llegan de las cámaras, el 123 Telegram, la Policía o Espacio público, con su número (CCTV-001, CCTV-002…), entidad, fecha y hora, a quién se le pasa, nodo, descripción, ubicación, comuna y un soporte opcional.
- La persona de campo **atiende el caso** desde un enlace de Seguridad CCTV: escribe su cédula (en turno) y el número del caso, ve la descripción, la ubicación, la comuna y el soporte, y sube hasta 3 evidencias (la primera obligatoria). No hay meta de tiempo: el tiempo de respuesta queda solo como registro.
- Nueva casilla **Responsable de Seguridad CCTV** en la ficha del usuario (la marcan Coordinación o Administración): quien la tiene puede registrar, compartir el enlace y cerrar casos, solo en este módulo. Coordinación y Administración anulan casos con motivo.
- **Reporte de Seguridad CCTV** con casos por estado, tiempos de respuesta, y cantidad por entidad y por comuna, y descarga en Excel.
- Seguridad CCTV: al registrar o corregir un caso se elige el **punto crítico** (opcional) o **«Otro»** para escribirlo cuando la atención es fuera de los puntos críticos. Sale en la ficha y en el Excel.
- Al escribir la cédula de la persona a quien se le pasa el caso, el **nodo** de esa persona se pone solo (se puede cambiar).
- En el enlace de Seguridad CCTV, si ni el caso ni la persona tienen nodo, se pide elegir el nodo desde el que se atiende.
- Cuando terreno atiende un caso de Seguridad CCTV, llega un **aviso por la campana** a los responsables de Seguridad CCTV y a la Coordinación del componente, en la pestaña nueva **«Seguridad CCTV»** de Notificaciones.
- Cada persona trabaja en su **componente** (Calle, Básica o Estabilización) y ve solo lo de ese componente: sus pantallas y sus datos. Quienes ya usan Documenta quedan en Calle y ven lo mismo que antes.
- Se crearon los componentes **Básica** y **Estabilización**, todavía sin pantallas activas: quien entra en uno de ellos ve una bienvenida que lo explica.
- El menú muestra arriba el **componente** en el que estás. Administración trabaja en todos: toca «Componente» y elige otro.
- **Auditoría:** Coordinación ve solo lo de su componente, incluidas las marcas por QR, lo que llega por los enlaces y los cierres automáticos.
- **Usuarios:** al dar acceso o editar a alguien se elige su componente. Coordinación lo pone en el suyo; el rol Administración solo lo da el superadministrador.
- Los avisos de casos vencidos y de supervisiones importantes llegan a Edición y Coordinación del componente y también a Administración.
- **Enviar aviso:** se marcan los componentes a los que va (llega a las personas de esos componentes y a Administración), y cada envío queda en la auditoría.

## v2.2

- Derivaciones con código de caso: la oficina crea el caso (DC-001, DC-002…) desde el celular en Atención territorial → Derivaciones → **Nuevo caso**, con el mensaje, quién lo envía (Alcaldía, Autoridades locales del sector u Otra), la ubicación y el soporte. Desde ese momento corren las 3 horas.
- La persona de campo **atiende el caso** desde su enlace de derivaciones: escribe su cédula y el número del caso, ve lo que subió la oficina, elige el nodo, sube las 3 evidencias (foto con sello o del celular) y responde «¿Se cumplió con el requerimiento?». Al enviar se detiene el tiempo. Cada caso se atiende una sola vez.
- La ficha de cada caso muestra la trazabilidad: quién lo creó y cuándo, quién lo atendió (persona y nodo) y cuándo, el tiempo y si cumplió la meta. Arriba de la lista aparecen los casos atendidos por cada persona de campo, con su tiempo promedio. El Excel trae columnas nuevas al final.
- Cada caso lleva su **comuna** de Medellín (las 16 comunas y los 5 corregimientos), obligatoria al crearlo. La lista de casos se filtra por comuna y se ve de a 25, 50 o 100.
- Al atender, la persona de campo escribe la **atención o gestión realizada**, obligatoria. El Excel suma al final las columnas COMUNA y GESTIÓN REALIZADA.
- Al crear un caso, el **soporte ya no es obligatorio**: se sube si lo hay.
- **Carga de casos ya atendidos** (solo Coordinación, hasta el 30/11/2026): los casos que se atendieron y no se habían subido entran por un Excel, con su hora de inicio y de cierre y las imágenes dentro de las celdas. Quedan marcados «Carga masiva». El Excel de derivaciones suma al final la columna ORIGEN.
- **Comentarios en el caso**, como en los documentos: Coordinación deja indicaciones y Edición responde; avisa por la campana. La conversación se pliega con un clic. La persona de campo no los ve.
- Los avisos de derivaciones ya no llegan cada 30 minutos: llega uno solo cuando un caso pasa 3 horas sin atención, y otro a quien lo creó cuando lo atienden.
- Las horas de los casos y el «¿Se cumplió?» los corrige solo el superadministrador (plan de contingencia), con motivo. Edición y Coordinación corrigen los textos. Las derivaciones anteriores siguen en la lista, marcadas «registro anterior».
- Turnos: el turno se confirma con la entrada y la salida. El viernes, entrar a las 6:00 y salir a las 10:05 es T4; salir a las 12:35 es N1 con tardanza. Si la salida cambia el turno, la tardanza se corrige sola. El turno habitual ya no se impone: solo desempata.
- Cada turno se compara con **su** jornada: un T4 espera 4 h y un N1 7 h, descontado el descanso. Un T4 completo ya no sale como «turno corto».
- El descanso se descuenta según el horario del turno: un T4 nunca tiene descuento, aunque salga un rato después; un N1 descuenta 30 min. En el componente, debajo del descanso, se ve lo que da cada turno con los valores puestos.
- Tolerancia de horas extra, aparte de la de tardanza (de 40 a 60 minutos, en el componente): salir un rato después del fin del turno ya no genera horas extra para aprobar.
- Si alguien no marca la salida, el turno se cierra solo al terminar su turno más esa tolerancia (un N1 a la 1:30 p. m., un C13 a las 7:00 p. m.). Los conductores tienen su propio máximo: se configura en el componente, en «Duración máxima por cargo». En el reporte, ese turno dice «Cierre automático · por corregir» hasta que Coordinación lo revise.
- Si alguien no marcó la salida y vuelve a marcar al día siguiente, esa marca es su **entrada**, ya no la salida de ayer.
- La pantalla «En turno» marca como excedido a quien pasó el fin de su turno.
- El reporte de turnos trae la columna «Turno» (N1, T4, N7…) con el turno reconocido, y el Excel respeta los filtros de la pantalla. Ya no se queda «cargando» al descargar.
- Al descargar una carpeta en ZIP, los documentos y las carpetas inactivados ya no se incluyen.
- Una sola cuenta institucional (Authentik) para Documenta y las demás apps del Comité. El usuario es la cédula, sin puntos ni espacios. Se entra con «Entrar con la cuenta institucional».
- La contraseña ya no la pone el administrador: cada persona la define en Authentik. Para alguien nuevo, el administrador le entrega un enlace de recuperación de un solo uso que se genera en Authentik.
- Desactivar a alguien en Documenta solo le quita Documenta, no las otras apps. Corregir su usuario en Documenta no lo cambia en Authentik: eso se hace allá.
- Usuarios: cada persona tiene «Sincronizar con Authentik». Si está activa, la deja con acceso; si está inactiva, se lo quita. Si algo falla, dice la causa en palabras simples.
- Al elegir carpeta («Dentro de», «Copiar», «Mover») hay un buscador: se escribe parte del nombre o de la ruta (varias palabras, sin tildes) y aparece una lista corta con el nombre de la carpeta y dónde está.
- **En turno ahora** se ve por páginas de 25, 50 o 100, y se busca por nombre o cédula.

## v2.1

- Turnos: las personas de campo marcan entrada y salida con el QR o el link de su componente, solo con su cédula.
- Evidencias: en los enlaces de carga de un componente basta la cédula; los datos se llenan una sola vez.
- Los líderes (rol Edición) gestionan los turnos: enlaces, personas de campo, quién está en turno, novedades y reporte. Coordinación crea los componentes (Calle, Básica…).
- Novedades de turno (horas extra, turno corto, sin salida, sin ubicación) llegan por la campana; se aprueban, se rechazan con motivo o se corrige la hora.
- Las horas extra se calculan sobre el trabajo real, descontando el descanso: nada en turnos de hasta 4 h, 30 min hasta 6 h y 1 h en turnos más largos.
- Reporte de turnos en Excel con dos pestañas: el detalle de cada turno (tiempo en el sitio, descanso, horas trabajadas, ordinarias, extra y si se aprobaron) y un resumen mensual por persona con días trabajados, horas de cada semana contra las 42 h (en rojo si pasan), extras aprobadas y pendientes, turnos cortos y cumplimiento.
- Se pueden cargar hasta 300 archivos de una vez: se envían solos por pasos de 50, con barra de progreso, y si se corta la conexión se retoma sin duplicar.
- En el explorador se marcan varios documentos (con su check) y carpetas (con «Seleccionar» en el menú ⋮ de cada una) y se copian o mueven a otra carpeta de una vez, sin descargar ni volver a subir.
- Carpetas bajo custodia: Coordinación asigna una carpeta a un grupo (por ejemplo, los líderes de un nodo) y solo ese grupo la ve y la trabaja; abrir sus documentos queda registrado.
- Las fotos tomadas con la cámara llevan un sello visible: hora grande, fecha, dirección (calle, barrio, municipio), y coordenadas.
- La auditoría muestra por dónde entró cada archivo (aplicación o enlace de carga) y a qué carpeta fue; se busca por nombre de archivo. Los registros anteriores se completan solos.
- Derivaciones y respuesta territorial: formulario por pasos, por enlace o QR, solo para cédulas registradas, con soporte y 3 evidencias fotográficas obligatorias con sello; tiempo de respuesta calculado (más de 3 h exige justificación); consulta, corrección y eliminación; reporte en Excel con encabezado negro y las fotos dentro de sus celdas (se ven sin cuenta de Documenta), y ZIP con las fotos en tamaño original.
- Derivaciones: llegan pendientes y el tiempo corre desde el requerimiento hasta que un líder las responde en Documenta («Marcar como solucionada»). Los líderes reciben un aviso al llegar y cada 30 minutos mientras sigan sin respuesta; pasadas las 3 horas, el aviso dice que está vencida. La lista muestra primero las pendientes, con su tiempo corriendo, y arriba el seguimiento: cuántas siguen sin respuesta (y vencidas), el cumplimiento, qué nodos tienen casos sin responder y quién ha respondido con su tiempo promedio.
- Notificaciones separadas en pestañas: Derivaciones, Turnos, Documentos y Avisos. El recordatorio de una derivación reemplaza al anterior del mismo caso y desaparece al responderla.
- Novedades de turno: botón «Descargar Excel» con el filtro de la pantalla. Las aprueban Coordinación, Administración y los usuarios de Edición con «Aprueba novedades de turno», que se marca persona por persona al editar el usuario; a ellos también les llegan por la campana.
- Los enlaces por cédula se crean en un solo lugar eligiendo para qué son: turnos o derivaciones.
- Los editores pueden inactivar documentos (con motivo) y carpetas; la custodia sigue protegiendo lo de otros nodos. Reactivar documentos sigue siendo de Administración.
- Al copiar, mover o elegir carpeta se ve la ruta completa («Calle / Nodo 2 / Octubre») y hay un buscador para no recorrer la lista a ojo.
- Si el servidor recibe menos archivos de los enviados (límite de PHP), la carga se detiene con un aviso claro en vez de guardar solo una parte; las tandas nunca pasan de ese límite.
- Dentro de una carpeta se pasa de un archivo a otro con las flechas (botones o teclas ← →), sin volver a la lista; se ve «3 de 25».
- Comentarios en cada archivo («la foto está mal tomada»): a quien lo subió, y a quienes ya comentaron, les llega por la campana con un enlace directo al comentario.
- Catálogo de la malla dentro de Documenta: tipos de turno (N1, T3, N7, C13, D, I… con horario y horas de nómina) y puntos críticos con «Ver en el mapa». Los manejan los líderes; se abren desde Personas de campo y En turno ahora. Tablas con búsqueda, filtros y columnas configurables.
- Supervisión territorial (Atención territorial → Supervisión): el Apoyo al control territorial registra cada visita con su cédula, por un enlace o QR de tipo «Supervisión territorial»: punto crítico, dinamizadores por cédula, nueve criterios de 1 a 5, hallazgos y dos evidencias tomadas con la cámara. Lista con filtros, detalle y Excel con las fotos. El cargo que puede supervisar se elige en Componentes y nodos («Cargos que supervisan»).
- Al marcar entrada se responde «¿Recibiste los elementos de protección personal (EPP)?». Un «No» llega como novedad «Sin EPP». La respuesta sale en Marcaciones y en el reporte.
- La foto del turno se toma solo con la cámara: ya no se puede elegir de la galería.
- Ubicación aproximada (iPhone con «Ubicación exacta» apagada): al marcar, el teléfono avisa cómo activarla y deja «Registrar de todos modos»; la marca ya no sale como «fuera de zona» falsa, sino como novedad «Ubicación imprecisa». Se ajusta en Componentes y nodos («Precisión mínima»).
- Si el turno exige ubicación y el teléfono no la da, el enlace avisa antes de enviar y no se pierde la foto tomada.
- Los nombres de archivo muy largos se parten en varias líneas y ya no se salen de la tarjeta.
- Para registrar una supervisión, una derivación o enviar evidencias con la cédula hay que estar en turno (entrada marcada). En supervisión, los dinamizadores también. Si no, el formulario dice «marca tu entrada primero».
- Las supervisiones con incidencia relevante o crítica, casos escalados o calificación global de 1 o 2 avisan a líderes y Coordinación, en la pestaña «Supervisión» de la campana.
- Supervisión con analítica: total, promedio de criterios y de la calificación global, incidencias relevantes y críticas, el promedio de cada criterio (del más bajo al más alto) y los dinamizadores con promedio más bajo; además, tablas por dinamizador, por quien supervisa y por nodo. Todo respeta los filtros, y el Excel trae esas hojas además del detalle.
- En Marcaciones y en la ficha de la persona, cada entrada muestra «EPP ✓» si confirmó los elementos de protección personal, o «Sin EPP» si no.
- Usuarios: la lista es una tabla con búsqueda (también por documento con puntos), filtros por rol, estado y «aprueba novedades», y «Revocar» con confirmación. La ficha para dar acceso o editar va por secciones (persona, rol, contraseña) con un panel al lado que resume la cuenta (Authentik, último acceso) y el interruptor de cuenta activa.
- Mi perfil y la ficha de persona de campo (registrar y editar) con el mismo diseño de la de usuarios: tarjetas por tema y un panel lateral con el resumen y los botones. Los días de descanso se eligen tocando cada día; el tema, con tarjetas de claro, oscuro y sistema.
- Las barras de scroll (tablas anchas, listas) con los colores de Documenta, delgadas y en el tema claro u oscuro.
- Componentes y nodos en una sola pantalla: tabla con búsqueda y filtros, y un panel lateral para crear o editar el componente con sus reglas por secciones, los cargos como etiquetas y los nodos (con su zona) que se agregan, ordenan arrastrando y desactivan ahí mismo. Editar un componente ya no apaga las reglas del turno automático.
- Menú: «Componentes y nodos» pasa a Administración y «Derivaciones» a su propio grupo, Atención territorial.
- Turnos automáticos: cada persona tiene su turno, punto crítico y días de descanso habituales; al marcar, el turno se reconoce solo por la hora y queda la tardanza. Si alguien con turno no marca entrada a los 30 minutos, llega el aviso «No registró entrada» a líderes y Coordinación (y se cierra solo si después marca). Descansos, vacaciones, incapacidades y permisos se registran por fechas desde la ficha o justificando la novedad.
- El QR de un enlace puede ser de un punto crítico: quien marca con él queda en ese punto ese día.
- Manual de usuario con la imagen del Comité, para todos los roles (menú de la cuenta y Administración), con descarga en PDF lista para compartir.
- Una hora mal marcada se corrige; la original queda en el historial.
- Con el turno del día cerrado, el enlace ya no deja volver a marcar.
- El menú se organiza por grupos que se pliegan, en el orden del trabajo.
- La versión del sistema aparece en el menú lateral, y los avisos importantes llegan por la campana.
