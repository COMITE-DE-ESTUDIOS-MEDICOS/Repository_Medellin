# Dominio de Documenta

> **Estado:** borrador para aprobar por Edwar. Documenta lo construido hasta el 26 de
> octubre de 2026. Las specs citan estas reglas por su código (RN-NN) en vez de repetirlas.
> Cada regla dice de dónde sale (fuentes F-NN y decisiones D-NN en `../../fuentes/`) y
> dónde se cumple en el código.

## Áreas

| Área | De qué se encarga | Es dueña de |
|---|---|---|
| Repositorio | Documentos, carpetas, versiones, custodia, comentarios | `carpetas`, `documentos`, `documento_versiones`, `tipos_documento`, `etiquetas`, `grupos_custodia`, `comentarios_documento` |
| Recepción externa | Lo que llega de fuera por enlaces de carga | `enlaces_carga`, `recepciones` |
| Turnos | Personas de campo, marcación, novedades, catálogo de la malla, ausencias | `componentes`, `nodos`, `colaboradores`, `enlaces_turno`, `marcaciones`, `novedades_turno`, `tipos_turno`, `puntos_criticos`, `ausencias` |
| Atención territorial | Derivaciones y su respuesta; supervisión territorial; Seguridad CCTV | `derivaciones`, `supervisiones`, `casos_cctv` |
| Personas atendidas | Usuarios HC: la ficha de cada habitante de calle, su caracterización, su foto y su historial (DOC-26) | `usuarios_hc`, `usuario_hc_identidades`, `usuario_hc_caracterizaciones`, `usuario_hc_respuestas`, `usuario_hc_cambios`, `usuario_hc_fotos`, `catalogo_cie10`, `catalogo_paises` |
| Ingresos y egresos | Sedes con su capacidad, y las estadías de los Usuarios HC: ingreso, egreso, correcciones, reaperturas y anulaciones (DOC-27) | `sedes`, `sede_capacidades`, `estadias`, `estadia_respuestas`, `estadia_cambios` |
| Administración | Dependencias, usuarios (con su rol y su componente, DOC-25), auditoría, avisos | `dependencias`, `users`, `dependencia_usuario`, `auditorias`, `avisos`, `notifications` |

`enlaces_turno` lo comparten Turnos y Atención territorial: el mismo enlace por cédula
sirve para marcar, para reportar una derivación o para atender un caso de Seguridad CCTV según su `tipo`.

## Estados

Los estados reemplazan al borrado (constitución IV).

**Usuarios HC (DOC-26): el historial es el registro de verdad.** Al cambiar o quitar una
respuesta de la caracterización, la fila vigente de la respuesta se borra y se escribe la nueva;
la anterior queda completa en el historial de la ficha (`usuario_hc_cambios`): su código antes y
después, su texto, quién, cuándo y por qué. Ningún dato se pierde, pero la fila sí se borra: es
una **excepción explícita a «no borrar»** (constitución IV), decidida por Edwar (P-17 de DOC-26).
La ficha, sus identidades, sus fotos y su historial no se borran nunca (RN-55).

**Ingresos y egresos (DOC-27): el historial de la estadía es el registro de verdad.** Ninguna
estadía se borra: se **anula** con motivo (RN-60). Reabrir un egreso lo quita de la estadía, pero
antes lo escribe completo en el historial (`estadia_cambios`): fecha y hora, motivo, destino,
observación, quién lo registró y cuándo. Al corregir las condiciones de ingreso, las respuestas
vigentes (`estadia_respuestas`) que salen se borran y las nuevas se escriben; lo que había queda
completo en el historial (código y texto, quién, cuándo y por qué). Como en `usuario_hc_respuestas`,
es una **excepción explícita a «no borrar»** (constitución IV), la misma decisión de Edwar (P-17 de
DOC-26). Las sedes no se borran: se desactivan, y cada cambio de capacidad es una fila nueva en
`sede_capacidades`. El historial de una estadía no se borra nunca.

### Documento y carpeta

| Estado | Qué significa | Puede pasar a | Quién lo cambia |
|---|---|---|---|
| Activo | Se ve según permisos y custodia | Inactivo | Edición en adelante, con motivo |
| Inactivo | Retirado de la vista, intacto en la base | Activo | Documento: Administración. Carpeta: Coordinación en adelante |

### Recepción (lo que llega por un enlace de carga)

| Estado | Qué significa | Puede pasar a |
|---|---|---|
| Pendiente de clasificar | Llegó y espera revisión | Archivado, Descartado |
| Archivado en el repositorio | Quedó como documento en su carpeta | — |
| Descartado | No se archivó | — |

El análisis de seguridad del archivo tiene su propio estado: sin escanear, sin amenazas,
amenaza detectada, no se pudo verificar.

### Persona de campo

| Estado | Qué significa | Quién lo cambia |
|---|---|---|
| Por verificar | Se registró sola por el enlace | Edición en adelante la verifica |
| Verificada | Confirmada (o registrada por un líder) | — |
| Activa / Desactivada | Desactivada, los enlaces no reconocen su cédula; su historia queda | Edición en adelante |

### Marcación

| Estado | Qué significa |
|---|---|
| Vigente | Cuenta para las horas |
| Anulada | Se corrigió: queda tachada, con quién y por qué, y la reemplaza otra marcación |

### Novedad de turno

| Estado | Qué significa | Quién lo cambia |
|---|---|---|
| Pendiente | Nació al detectarse | — |
| Aprobada | Validada | Coordinación, Administración y Edición con «Aprueba novedades» (RN-23) |
| Rechazada | No se acepta; lleva comentario obligatorio | Los mismos |
| Corregida | La hora que la originó se corrigió, o la persona marcó después («no registró entrada») | El sistema |

### Derivación

| Estado | Qué significa | Puede pasar a | Quién lo cambia |
|---|---|---|---|
| Pendiente | Llegó; su tiempo corre desde la hora del requerimiento | Solucionada | Edición en adelante, al responder |
| Pendiente · vencida | Pendiente y ya pasó la meta de 3 h (se calcula, no se guarda) | Solucionada | Igual |
| Solucionada | Respondida: el tiempo quedó detenido | — | — |
| Eliminada | Retirada del reporte (borrado lógico) | — | Coordinación en adelante |

### Caso de Seguridad CCTV

| Estado | Qué significa | Puede pasar a | Quién lo cambia |
|---|---|---|---|
| Abierto | Registrado, espera la atención | Atendido, Anulado | A Atendido: la persona de campo (por el enlace). A Anulado: Coordinación, Administración |
| Atendido | Se envió la atención; el tiempo quedó fijo | Cerrado, Anulado | A Cerrado: Responsable de Seguridad CCTV, Coordinación, Administración. A Anulado: Coordinación, Administración |
| Cerrado | Revisado y terminado | Anulado | Coordinación, Administración |
| Anulado | Retirado con motivo; no cuenta en reportes | — | — |

### Estadía (Ingresos y egresos, DOC-27)

| Estado | Qué significa | Puede pasar a | Quién lo cambia |
|---|---|---|---|
| Activa | Ingresó y no ha salido | Egresada, Anulada | Egresada: Edición en adelante, al registrar el egreso. Anulada: Coordinación en adelante, con motivo |
| Egresada | Tiene un egreso válido | Activa (reabrir), Anulada | Coordinación en adelante, con motivo |
| Anulada | El ingreso se invalidó; no cuenta para nada, pero sus datos y su historial quedan | — | — |

Una persona tiene a lo más una estadía activa en toda la dependencia (RN-57). La anulada no cuenta
en los días de estadía ni da acceso a la caracterización (RN-56) y solo se ve con el filtro
«Anuladas». Lo que se ve y se hace en cada estado lo dice la spec DOC-27 (§2).

### Sede (Ingresos y egresos, DOC-27)

| Estado | Qué significa | Puede pasar a | Quién lo cambia |
|---|---|---|---|
| Activa | Se ofrece para ingresos nuevos | Inactiva | El superadministrador |
| Inactiva | No se ofrece para ingresos nuevos ni se puede reabrir una estadía en ella; **sigue apareciendo** en las estadías de antes con el nombre con que quedaron | Activa | El superadministrador. No se desactiva con personas dentro: el mensaje dice cuántas (RN-59) |

## Reglas de negocio

### Generales

**RN-01. Cada dependencia, y dentro de ella cada componente, ve solo lo suyo.** Ningún
usuario ve datos de una dependencia a la que no pertenece, ni por enlace directo. El filtro
va en la consulta. Desde DOC-25, dentro de la dependencia cada usuario ve y trabaja **solo
los datos de su componente**: personas de campo, ausencias, enlaces por cédula, marcaciones,
novedades, tipos de turno, puntos críticos, nodos, derivaciones, supervisiones y casos de
Seguridad CCTV. Un dato de
otro componente da «No encontrado» o «No tienes permiso», también por dirección directa, y no
sale en listas, contadores ni reportes. Administración y el superadministrador ven el
componente que eligen en el menú (RN-50). Desde DOC-37, en «Componentes y nodos» ven **todos** los
componentes de la dependencia, con su estado y sus cantidades, y Coordinación, el suyo y los que
creó; los datos de cada uno siguen aislados. Quien no tiene componente no ve ningún dato. Los
documentos, carpetas y enlaces de carga no tienen componente (RN-51). La vía pública (enlaces
por cédula) no cambia. **Excepción:** las fichas de Usuarios HC se buscan entre los componentes
con el módulo (RN-52).
*Origen:* F-02, DOC-25, DOC-37 · *Código:* `DependenciaScope`, `ComponenteScope`, trait `DelComponente`, `ContextoDependencia`, `EstablecerDependencia`.

**RN-02. Rol por dependencia, dentro de un componente.** El rol (Lectura, Edición,
Coordinación, Administración) se asigna por dependencia. Nadie gestiona a un usuario con rol
mayor; la cuenta de plataforma solo la gestiona otro superadministrador. Desde DOC-25,
Lectura, Edición y Coordinación se ejercen **dentro de un componente**: Coordinación es la
coordinación de un componente y deja de ver toda la dependencia. Administración es el
coordinador líder (RN-50): sin componente, con acceso total y administra los usuarios. Solo
el superadministrador da el rol Administración y gestiona esas cuentas; Coordinación gestiona
solo los usuarios de su componente (si no son de él, «No encontrado»).
*Origen:* F-02, DOC-25 · *Código:* `RolDependencia`, `UsuarioController::verificarRango`, `Livewire\Usuarios::alcanza`.

**RN-03. No hay registro público.** Las cuentas las crea Coordinación en adelante. Desde
DOC-25, dar acceso a una persona exige elegir **su componente** (uno solo por dependencia),
salvo con rol Administración, que no lleva componente. Coordinación solo asigna el suyo. En
su propia ficha nadie cambia su rol, su componente ni el estado de su cuenta, salvo el
superadministrador. Desde
DOC-22 la cuenta de Authentik es **una por persona, compartida entre las apps**:

- su usuario es la cédula (`^[0-9A-Z]{3,20}$`);
- dar acceso la crea sin contraseña, o la agrega al grupo de Documenta si ya existía;
- desactivar a la persona la saca del grupo, sin desactivar su cuenta;
- Documenta nunca cambia el nombre, el correo ni el usuario de esa cuenta. **La contraseña
  solo la cambia a pedido de la propia persona, sobre su propia cuenta y con la sesión
  abierta, desde «Mi perfil»**, con una llave de servicio exclusiva para eso (DOC-35). Dar
  acceso, editar, desactivar y sincronizar nunca envían contraseñas;
- la contraseña la define cada persona: con un enlace de recuperación de un solo uso, o con una
  contraseña temporal que Documenta obliga a cambiar antes de dejarla entrar; nunca se entrega
  una contraseña temporal sin esa marca;
- se entra por Authentik: la primera vez por el usuario, después por el `sub`, nunca por el
  correo;
- el formulario propio queda solo para el superadministrador, como acceso de emergencia;
- la contraseña de emergencia del superadministrador vive solo en Documenta, con largo mínimo,
  límite de intentos y auditoría.

*Origen:* F-02, DOC-22, DOC-25, DOC-35 · *Código:* `UsuarioController`, `AuthentikProvisioner`, `Auth\AuthentikController`, `Auth\SesionController`.

**RN-04. Todo cambio deja auditoría.** Quién, qué, cuándo, IP y navegador. Inactivar
exige motivo.
*Origen:* F-01, F-02 · *Código:* `Auditor`, `AccionAuditoria`.
**En Usuarios HC (DOC-26)** también se auditan las lecturas: abrir la caracterización y ver la
foto, cada vez (y abrir el historial, cuando exista su pantalla, UHC-11). La auditoría de una corrección lleva solo los nombres de los
campos y el motivo, **no los valores**: esos están en el historial de la ficha, que ve quien
puede ver la caracterización (RN-56).
**En Ingresos y egresos (DOC-27)** se audita cada registro, corrección, reapertura y anulación de
una estadía, cada cambio de sedes y capacidad, y también la lectura: **abrir una estadía completa
(«Ver estadía»), cada vez** (`EstadiaConsultada`, sin datos personales). La auditoría de una
corrección guarda solo los nombres de los campos y el motivo, no los valores; esos están en el
historial de la estadía, que ve quien puede abrirla (RN-60). Ver una foto de una estadía quedará
auditado cada vez cuando existan esas fotos (IYE-13, aún no construido).
⚠️ Excepción encontrada: borrar un comentario no se audita (`ComentarioDocumentoController::destroy`). Ver C-01.

**RN-49. Módulos por componente.** Cada componente tiene su lista de módulos; un usuario
solo abre los módulos de su componente y, dentro de ellos, lo que su rol permite. Coordinación
en adelante marca los módulos **al crear** un componente; después, encenderlos y apagarlos, y
cambiarle el nombre, activarlo o desactivarlo, es solo del superadministrador (DOC-37). Un módulo
nuevo del sistema llega apagado a todos los componentes. Apagar uno no borra nada: al encenderlo
vuelven sus datos. La auditoría dice qué módulos se encendieron y cuáles se apagaron. Derivaciones,
Supervisión y Seguridad CCTV sin Turnos se pueden guardar, con un aviso: sin turno, las personas de
campo no atienden desde su enlace. Los módulos son Documentos, Turnos, Derivaciones,
Supervisión y Seguridad CCTV (`seguridad_cctv`), más los de Habitante de Calle (Usuarios HC
(`usuarios_hc`, DOC-26) e Ingresos y egresos (`ingresos_egresos`, DOC-27), este distinto
del de Usuarios HC). Calle nace con Documentos, Turnos,
Derivaciones y Supervisión; los demás componentes nacen sin ninguno. El superadministrador
enciende **Usuarios HC** e **Ingresos y egresos** desde «Componentes y nodos» (sin migración ni
carga de datos) en los componentes que reciben personas en una sede: **Estabilización,
Resignificación y Atención y Cuidado**. **Básica no tiene módulos** (tampoco Usuarios HC):
funciona en el CISP de la secretaría y en Documenta solo es trazabilidad (RN-69). Ingresos y
egresos se enciende junto con Usuarios HC, porque trabaja sobre sus fichas.
Usuarios HC e Ingresos y egresos los abren todos los roles, desde Lectura (en Ingresos y egresos,
Lectura ve solo la lista: RN-60). Los demás los enciende el
superadministrador. El menú
muestra solo los módulos del componente, y abrir por dirección directa una pantalla, una
descarga o un reporte de un módulo que el componente no tiene da «No tienes permiso». Al
entrar, cada quien llega al primer módulo que puede abrir; si no hay ninguno, a una pantalla
de bienvenida que dice que su componente todavía no tiene módulos activos (o, sin componente,
que pida a su coordinación que se lo asignen). Perfil, campana, manual y tema siguen para
todos. Los módulos se marcan en «Componentes y nodos»: al crear, en «Nuevo componente»; después,
en «Nombre y módulos», que ve y guarda solo el superadministrador.
*Origen:* DOC-25, DOC-33, DOC-27 v1.2 (PA-12, D-34), DOC-37 (D-2, D-7, PA-01) · *Código:* `Componente::MODULOS`, `Componente::NECESITAN_TURNOS`, `ComponentePolicy`, `componentes.modulos`, Gate `modulo`, rutas `can:modulo,'…'`, trait `ExigeModulo` en las Policies, `InicioController`, `inicio.blade.php`.

**RN-50. Coordinador líder.** Es el rol Administración: no pertenece a ningún componente,
ve y trabaja todos los de la dependencia y da los permisos (crea usuarios y les asigna
componente y rol). Trabaja un componente a la vez: lo elige en el grupo «Componente» del
menú y ve lo que vería una persona de ese componente con acceso total. El superadministrador
hace lo mismo en todas las dependencias. El rol Administración lo da solo el
superadministrador, y solo él cambia el acceso de esas cuentas; cada una corrige sus propios
datos en su ficha.
*Origen:* DOC-25 (decisiones de Edwar del 2026-11-23, PA-01, PA-03, PA-05) · *Código:* `EstablecerDependencia` (componente de la sesión), `InicioController::cambiarComponente`.

**RN-51. Documentos es de Calle.** El repositorio documental pertenece a un solo componente
mientras documentos y carpetas no tengan componente. Encender el módulo Documentos en un
segundo componente mostraría los documentos de Calle; por eso la pantalla de módulos no lo
deja: «Documentos ya es de Calle: no se puede usar en dos componentes».
*Origen:* DOC-25 (decisión de Edwar del 2026-11-20) · *Código:* rutas `can:modulo,'documentos'`, `DocumentoPolicy`, `CarpetaPolicy`, `EnlaceCargaPolicy` con `ExigeModulo`.

**RN-72. Nodos opcionales.** Un componente puede no tener nodos. Sin nodos activos, ninguna
pantalla pide nodo y el registro queda sin nodo: vale para derivaciones (RN-29), supervisión,
Seguridad CCTV (RN-67) y el nodo habitual de una persona de campo. Con al menos un nodo activo,
el nodo sigue siendo obligatorio donde ya lo era. Un nodo guardado no se borra: se desactiva; solo
se quita del formulario el que todavía no se ha guardado.
*Origen:* DOC-37 (§4; decisión 4 de Edwar del 2026-12-15) · *Código:* `Componente::usaNodos`, `Nodo::booted`, `Livewire\Turnos\Componentes`.

### Usuarios HC

**RN-52. Una ficha por persona.** El Usuario HC tiene una sola ficha en la dependencia; no
pertenece a una sede ni a un componente, pero guarda su **componente de registro** (el de quien
la crea; para el coordinador líder, el que tenía elegido), que no cambia al editarla. Buscarla
está permitido entre los componentes con el módulo Usuarios HC, y solo muestra la
identificación (la lista no muestra fotos). **Es la excepción a RN-01 que DOC-25 dejó
anunciada;** no cruza dependencias, y toda acción sobre la ficha comprueba la dependencia: la
ficha de otra dependencia da «No encontrado», también por dirección directa y aunque quien lo
intente sea coordinador líder en la suya.
*Origen:* DOC-26 (PA-01, PA-03) · *Código:* `UsuarioHc` (`DependenciaScope`, sin `ComponenteScope`), `UsuarioHcPolicy::before`, `Listado`.

**RN-53. Identidad.** Tipo más número de documento es único en la dependencia (aunque la otra
ficha se haya creado en otro componente); el número solo lleva letras A–Z (sin tildes ni «ñ»)
y números (1 a 20), se guarda como se escribió y se compara sin importar mayúsculas; sin
documento («Sin documento») no hay número. El número de ficha se guarda en mayúsculas y lleva letras A–Z, números y guion (1 a 30, con al menos una letra o un número), se
compara sin guiones («F-120» = «F120») y es único entre los vigentes. Las identidades anteriores
(un nombre, un documento o una ficha corregidos) siguen buscables y llevan a la ficha vigente.
Un nombre parecido a otro (mismo primer nombre y primer apellido, mismo alias, o mismo número
con otro tipo de documento) avisa con solo la identificación de la otra ficha, y deja crear;
un documento o una ficha repetidos no dejan.
*Origen:* DOC-26 (PA-19 a PA-23) · *Código:* `GuardarUsuarioHcRequest`, `UsuarioHc::normalizarCodigo`, `UsuarioHc::buscar`, `usuario_hc_identidades`.

**RN-54. La caracterización es opcional.** Se guarda con todos los campos vacíos o con solo
algunos; vacío es «no informado». Las listas de opciones viven en la configuración y una opción
retirada sigue mostrándose en las fichas que ya la tienen. Las opciones que excluyen a las
demás (como «No consume» o «Ninguna») no se guardan junto con otras; cuáles son lo dice la
configuración (`excluyentes`).
*Origen:* DOC-26 (PA-05) · *Código:* `config/repositorio.php` (`usuarios_hc`), `UsuarioHc::CAMPOS`, `FichasUsuariosHc::guardarCaracterizacion`.

**RN-55. Corregir con motivo e historial.** Corregir la identificación, el estado vital o la
foto pide **motivo** siempre, aunque el dato estuviera vacío (también la primera foto).
**Excepción (DOC-27 v1.2, PA-16):** cuando la foto de un ingreso pasa a una ficha sin foto
vigente (RN-70), el motivo lo pone el sistema («Foto del ingreso en <sede>, <fecha>»), no quien
registra; si la ficha ya tiene foto, no se toca. En la
caracterización, el motivo se pide al cambiar o quitar un dato que ya estaba informado; llenar
un campo vacío no lo pide, pero queda en el historial.
**(v1.3, decisiones de José; por ratificar por Edwar)** Al pasar de «Viva» a «Fallecida» desde la
ficha se pide además la **causa de fallecimiento**, texto libre de hasta 500 caracteres («No se
conoce» si no se sabe). Es el único guardado que la exige: corregir cualquier otra cosa de una
Fallecida sin causa, también la fecha, no la pide. Ya escrita, no se vacía mientras siga
Fallecida. Volver a Viva quita la fecha y la causa, que quedan en el historial. Ingresos y
egresos no la pide ni la cambia, salvo al volver a Viva.
Si otra persona cambió la ficha mientras se editaba, el segundo guardado se rechaza con un
aviso. Edita el componente donde la persona está activa o, sin estadías válidas, el componente
de registro; con estadías pero ninguna activa, nadie salvo el coordinador líder y el
superadministrador (que editan siempre); Lectura nunca. Quien no puede recibe rechazo al abrir
la edición, por dirección directa y al guardar (`editablePor`, con las estadías de DOC-27 desde
UHC-19).
Nunca se pierde el valor anterior: la respuesta vigente de la caracterización se borra y se
reemplaza, y la anterior queda completa en el historial (código antes y después, texto, quién,
cuándo y motivo), que es el registro de verdad; la foto anterior se conserva. Borrar esa fila es
una **excepción explícita a «no borrar»** (constitución IV; ver «Estados»). La ficha, sus
identidades, sus fotos y su historial no se borran nunca.
*Origen:* DOC-26 (PA-04, PA-28, P-17), DOC-27 v1.2 (PA-16) · *Código:* `FichasUsuariosHc::corregir`, `cambiarEstadoVital`, `guardarCaracterizacion`, `usuario_hc_cambios`, `UsuarioHcPolicy::update`.

**RN-56. Datos sensibles del Usuario HC.** La caracterización y el historial los ven, desde
Edición, los componentes que **conocen** a la persona (el de registro; con DOC-27, también el
de una estadía activa o egresada, no el de una estadía anulada), el coordinador líder y el
superadministrador. Lectura y los componentes que no la conocen ven la identificación y reciben
rechazo al abrirlos (`conocidaPor`, con las estadías desde UHC-19). Abrir la caracterización y
ver la foto queda auditado cada vez; la auditoría
general guarda de cada corrección solo los campos y el motivo, no los valores. La foto es parte
de la identificación (la puede ver todo componente con el módulo), no sale en la lista: se ve
solo dentro de la ficha (al verla y en la pantalla de corregir), se
guarda sin datos de ubicación y el navegador no la guarda en su caché. **(DOC-27 v1.2, PA-16)**
La foto de ingreso que se copia a una ficha sin foto es la foto de la persona y se ve como ella;
la foto de la estadía sigue viéndose solo en su componente (Edición en adelante) y por el
superadministrador. Marcar «Fallecida» a
alguien con estadía activa avisa por la campana a la Coordinación de ese componente y al
coordinador líder (UHC-21). Con DOC-27, la lista dice en una columna «Componente o estado» el
componente donde la persona está activa (de cualquier componente de la dependencia: solo se
muestra su nombre) o «Inactivo», y tiene los filtros «Estado» (Todos, Activos, Inactivos) y
«Componente», que filtra por **donde está activa** (UHC-20).
**(v1.3, decisiones de José; por ratificar por Edwar)** La **causa de fallecimiento**, aunque se
escribe con el estado vital, es un dato de salud: la ven los mismos que ven la caracterización.
Lectura y los componentes que no conocen a la persona ven el estado vital y la fecha, no la
causa. No sale en la lista, la búsqueda, los avisos ni en Ingresos y egresos. Verla no se audita,
como la edad (PA-34); sus correcciones se auditan sin el texto.
*Origen:* DOC-26 (PA-11, PA-15, PA-17), DOC-27 v1.2 (PA-16) · *Código:* `UsuarioHcPolicy::verCaracterizacion`, `UsuarioHc::conocidaPor`, `UsuarioHcFotoController`, `AccionAuditoria::UsuarioHcConsultado`, `UsuarioHcFotoVista`.

### Ingresos y egresos

RN-57 a RN-61 (DOC-27) pasan a esta sección con IYE-12 (José); mientras tanto están solo en su
spec.

**RN-69. Básica como trazabilidad.** Básica no tiene sedes ni módulos en Documenta: funciona en
el CISP de la secretaría. Quien ingresa a una sede con la procedencia «Atención básica» lleva,
obligatorio, el **lugar de atención básica** del que viene (Centro 24 Horas, Diagnóstico y
Derivación, Transitorio San Juan), de una lista configurable que guarda opción y texto; no tiene
cupos ni estadías. Con otra procedencia, el campo no se pide ni se acepta.
*Origen:* D-34, DOC-27 v1.2 (PA-12, PA-14; D-35) · *Código:* aún no construido.

**RN-70. Foto al ingresar.** Todo ingreso lleva foto de la persona, tomada con la cámara o
elegida como archivo, sin sello ni datos de ubicación. Si no se puede (la persona no autoriza, no
hay con qué), se marca «No se pudo tomar la foto» con su motivo obligatorio y el ingreso se guarda
igual. La foto se agrega o cambia después con «Corregir ingreso», con motivo, sin perder la
anterior. Si la ficha no tiene foto, la de ingreso pasa también a la ficha (RN-55, RN-56). La foto
de egreso no cambia: opcional.
*Origen:* D-34, DOC-27 v1.2 (PA-15 a PA-19; D-35). PA-17 (Ley 1581) bloquea producción · *Código:* aún no construido.

### Ingresos y egresos

**RN-57. Una estadía activa por persona.** En toda la dependencia, no solo en un componente: si
la persona ya está dentro de una sede, no se le registra otro ingreso y el mensaje dice **solo en
qué componente** está activa. Las estadías de una persona no se cruzan en el tiempo (aunque sean
de sedes o componentes distintos; una llegada exactamente a la hora de la salida anterior sí se
acepta) y no se cargan estadías anteriores a la última: un ingreso nuevo no queda antes del egreso
de la última estadía válida. Una persona fallecida no admite ingresos nuevos. Cualquier componente
con el módulo registra el ingreso de cualquier persona de la dependencia, aunque su ficha la haya
creado otro; eso le da acceso a su caracterización (RN-56) y queda auditado. Se registra desde
«Ingresos y egresos» o desde la lista de Usuarios HC, con la acción «Registrar ingreso», que abre
la ventana con la persona puesta (UHC-22). Derivar o trasladar cierra la estadía de origen, pero
no crea el ingreso: lo registra quien recibe a la persona.
*Origen:* DOC-27 (§3, §7, PA-10) · *Código:* `RegistroEstadias::registrarIngreso`, `estadias.activa_usuario_hc_id` (índice único), `Estadia::scopeEntreComponentes`.

**RN-58. Fechas reales.** La fecha y hora del ingreso y del egreso las escribe quien registra,
**sin sugerencia** (la ventana abre vacía, también después de una reapertura) y **al minuto, sin
segundos**; no pueden ser futuras (se compara con la hora de Colombia, la del servidor). Se
aceptan hasta **un mes calendario hacia atrás**, contando el día completo (el 3 de noviembre se
acepta desde el 3 de octubre a las 12:00 a. m.; si el día no existe en el mes anterior, vale el
último de ese mes). Al corregir, el límite vale para la fecha nueva **y** para la que se
reemplaza, y solo si cambia una fecha. **Coordinación en adelante** puede pasar de ese límite;
ese permiso no salta ninguna otra regla. La salida no puede ser anterior a la llegada. La fecha
real y la fecha en que se registró son dos datos distintos: la segunda la pone el sistema y
completar un dato opcional después no cambia la real. Los **días de estadía** son los días
calendario en que la persona estuvo dentro algún momento, contando el de entrada y el de salida
(o hasta hoy si sigue activa), en hora de Colombia: entrar el 3 a las 11:50 p. m. y salir el 4 a
las 12:10 a. m. son 2 días; entrar y salir el mismo día, 1; salida a la misma hora de la llegada,
0; una anulada no cuenta. Un mismo cálculo para la lista, el tablero (DOC-28) y el reporte
(DOC-29). *Decisión de Edwar, pendiente de confirmación escrita (PA-09).* Los cierres de periodo
(DOC-30) tienen sus propias reglas.
*Origen:* DOC-27 (§2, §7, PA-07, PA-09) · *Código:* `RegistroEstadias::exigirFechaPermitida`, `exigirFechaCorregida`, `Estadia::diasDeEstadia`, cast `HoraColombia`, `Policy::pasarDelMes`.

**RN-59. La capacidad advierte, no bloquea.** Cada sede pertenece a un componente y tiene una
capacidad: un **número entero de 1 a 99.999**, con la fecha desde la que vale. Cambiarla pide la
nueva capacidad, desde qué día vale (pasado, hoy o futuro) y el motivo; las anteriores se
conservan y la ocupación de un día se calcula con la que estaba vigente ese día. Al registrar un
ingreso, al reabrir o al cambiar de sede una estadía, si la sede alcanza o pasa su capacidad se
**avisa y se deja guardar**; la capacidad no sube sola, y sin capacidad vigente ese día no hay
aviso. **Solo el superadministrador** crea sedes, las renombra, las activa o desactiva y cambia su
capacidad, en la sección «Sedes» de «Ingresos y egresos» (nadie más la ve, tampoco el coordinador
líder), y todo queda en la auditoría. Una sede no se borra: se desactiva, y **una sede con
personas dentro no se desactiva**: el mensaje dice cuántas hay. Una sede inactiva no se ofrece para
ingresos nuevos ni se reabre una estadía en ella, pero sigue apareciendo en las estadías de antes.
Renombrarla no cambia el nombre con que quedaron esas estadías. Dentro de un componente no hay
dos sedes con el mismo nombre (sin importar mayúsculas ni tildes en MySQL). Los usuarios de un
componente trabajan en todas sus sedes. *Decisión de Edwar, pendiente de confirmación escrita
(PA-09).*
*Origen:* DOC-27 (§1, §7, PA-01, PA-03, PA-04, PA-09) · *Código:* `SedesIngresos`, `Sede::capacidadEn`, `RegistroEstadias::avisoDeCapacidad`, `SedePolicy`.

**RN-60. Corregir, reabrir y anular sin borrar.** Corregir un ingreso o un egreso pide **motivo** y
no borra el valor anterior: queda en el historial de la estadía con quién, cuándo y por qué (RN-04
y «Estados»); si otra persona cambió la estadía mientras estaba abierta, el segundo guardado se
rechaza con aviso. **Reabrir** (anular el egreso) deja la estadía Activa, conserva el egreso
completo en el historial y se bloquea si la persona tiene otra activa, si habría un cruce o si la
sede está inactiva, diciendo el conflicto; el egreso que se registre después es uno nuevo.
**Anular** invalida la estadía entera, esté Activa o Egresada, con motivo: no cuenta en los días ni
da acceso a la caracterización, y solo se ve con el filtro «Anuladas». La auditoría general guarda
de una corrección solo los nombres de los campos y el motivo, no los valores. Quién puede (dentro
de su componente, con el módulo): **Lectura** ve la lista, sin diagnósticos, condiciones ni
fotos; **Edición en adelante** abre la estadía completa («Ver estadía»: cada apertura queda
auditada), registra ingresos y egresos y los corrige; **Coordinación en adelante** pasa del límite
del mes (RN-58), reabre y anula, y no se delega. El coordinador líder, parado en un componente,
puede lo que Coordinación en ese componente; el superadministrador, también. Las estadías de otro
componente no se ven ni se abren (también por dirección directa), y las de otra dependencia dan
«No encontrado». Si una regla falla, no se guarda nada a medias y el formulario conserva lo
escrito. Cada lista de opciones (procedencia, destino, proyección, condiciones, orientación,
motivo de egreso) guarda **la opción y el texto que vio** quien registró: una renombrada o
retirada conserva su texto, no se ofrece en estadías nuevas y una corrección que no la toca se
guarda.
*Origen:* DOC-27 (§5, §7, §8, PA-02) · *Código:* `RegistroEstadias::corregirIngreso`, `corregirEgreso`, `reabrir`, `anular`, `EstadiaPolicy`, `estadia_cambios`, `AccionAuditoria::EstadiaCorregida`, `EstadiaConsultada`.

**RN-61. Fallecimiento.** Un egreso por «Fallecimiento» deja a la persona **Fallecida** en su
ficha, con la fecha de fallecimiento si se escribió (independiente de la hora del egreso), y el
cambio queda en el historial de la ficha. Corregir el motivo **a** «Fallecimiento» la deja
Fallecida, igual que registrarlo. **Reabrir o anular** un egreso por fallecimiento, o corregir su
motivo a otro, pregunta **«¿La persona está viva?»**: con «Sí» se hace y la persona vuelve a
**Viva** (con historial en la ficha, motivo, quién y cuándo); con «No», no se hace. No se reabre la
estadía de una persona marcada Fallecida en su ficha por otra vía: primero se corrige la ficha.
Marcar «Fallecida» desde la ficha **no egresa** sola: si hay estadía activa se avisa por la
campana (RN-38) a la Coordinación del componente de la estadía y a Administración, para que
registren el egreso; egresar por fallecimiento no dispara ese aviso.
*Origen:* DOC-27 (§6, PA-16 de DOC-26) · *Código:* `RegistroEstadias`, `FichasUsuariosHc::cambiarEstadoVital`, `FallecidaConEstadiaActiva`.

*Pendiente de DOC-27 (no construido):* las fotos de ingreso y egreso (IYE-13, CA-35) y los
diagnósticos de ingreso con el CIE-10 (IYE-14, CA-36) salen después del 15/12/2026; el campo de
diagnósticos y el de fotos no aparecen en las ventanas.

### Seguridad CCTV

**RN-67. Seguridad CCTV: quién registra y quién cierra.** Registran, corrigen y cierran
quienes tienen «Responsable de Seguridad CCTV» (con rol Edición o mayor), Coordinación y
Administración del componente; anulan, con motivo, Coordinación y Administración. La casilla
la marcan Coordinación o Administración y no da poder fuera del módulo. Atiende, por el
enlace y en turno, la persona de campo asignada al caso; si no hay asignada, cualquier
persona de campo del componente. La asignación es opcional, se hace por cédula y la oficina
la quita o la cambia con «Corregir»; con otra cédula, el enlace responde «Este caso está
asignado a otra persona» sin decir a quién. El nodo también es opcional: un caso sin nodo
toma, al atenderse, el nodo de quien lo atiende (DOC-33 v1.1). Las imágenes del caso las ven solo
los responsables, Coordinación y Administración, también desde el reporte: en el Excel como
enlace «Ver imagen» que pide sesión y queda en la auditoría (a los demás, «Con archivo»), y en
el «Excel + imágenes (ZIP)», que solo ellos descargan, con tope de peso (DOC-33 v1.4). Los mismos que cierran completan, desde la
ficha, las evidencias vacías de un caso Atendido o Cerrado, sin reemplazar ninguna y sin
cambiar el caso (DOC-34). Quien atiende por el enlace, y quien cierra sin enlace, responde si se
hizo la derivación (Sí o No); es solo un dato del caso Seguridad CCTV (DOC-33 v1.5).
*Origen:* DOC-33 (v1.1: asignación opcional, 2026-11-27; v1.4: reporte, 2026-12-14; v1.5: pregunta de derivación, 2026-12-15), DOC-34 · *Código:* `CasoCctvPolicy`, `users.responsable_cctv`, `SeguridadCctv\ReporteController`, `ZipEvidencias`.

**RN-68. Seguridad CCTV: tiempo sin meta.** La fecha y hora del requerimiento la escribe
quien registra (no futura); la hora de respuesta es la del servidor al enviar la atención.
El tiempo de respuesta es solo trazabilidad: no hay meta, vencimiento ni avisos.
*Origen:* DOC-33 · *Código:* `CasoCctv`.

### Repositorio

**RN-05. Una carga nunca sobrescribe.** Subir sobre un documento crea una versión nueva
con su autor y comentario; el historial completo se puede descargar.
*Origen:* F-01, F-02.

**RN-06. Ningún archivo por URL directa.** Toda descarga y vista previa pasa por un
control de permisos y queda registrada. Lo mismo vale para las fotos de Usuarios HC
(`UsuarioHcFotoController`): se ven solo al abrir la ficha, cada vista queda registrada y el
navegador no las guarda en su caché (RN-56). Igual valdrá para las fotos de ingreso y egreso de
una estadía (DOC-27, §8.1: las ve solo Edición en adelante del componente de la estadía y el
superadministrador, y cada vista queda registrada); **esas fotos aún no están construidas**
(IYE-13, después del 15/12/2026). La estadía completa ya se abre solo con permiso y cada apertura
queda registrada (RN-04).
*Origen:* F-02, DOC-26, DOC-27 · *Código:* `DescargaController`, `AlmacenamientoDocumentos`, `UsuarioHcFotoController`, `EstadiaController::show`.

**RN-07. Inactivar en vez de borrar.** Edición inactiva documentos (con motivo) y
carpetas que puede ver. Reactivar documentos: Administración (la única que ve lo
inactivo). Reactivar carpetas: Coordinación en adelante.
*Origen:* F-02, F-05 §2a, D-03.

**RN-08. Custodia por grupo.** Coordinación en adelante asigna una carpeta a un grupo; las
subcarpetas lo heredan. Solo el grupo (y Coordinación y Administración) la ve y la
trabaja; los miembros con Lectura revisan sin modificar. Abrir un documento custodiado
queda en la auditoría.
*Origen:* F-05 §4 · *Código:* `App\Rules\CarpetaAccesible`, `CarpetaPolicy`.

**RN-09. Copiar y mover por lotes.** Edición en adelante; hasta 200 documentos por
operación, todo o nada, una entrada de auditoría por pieza. Copiar duplica en el servidor.
*Origen:* F-05 §1 · *Código:* `LoteController`.

**RN-10. Cargas grandes por tandas.** Hasta 300 archivos por vez, enviados en tandas de
50 (o menos por peso). Si el servidor recibe menos archivos de los enviados, la tanda se
rechaza entera con un aviso; reintentar no duplica (mismo contenido en la misma carpeta).
*Origen:* F-05 §3 · *Código:* `CargaPorTandas`, `resources/js/carga-tandas.js`.

**RN-11. Comentarios.** Cualquiera que vea el archivo comenta; avisa a quien lo subió (o a
quien creó el enlace por el que llegó) y a quienes ya comentaron, nunca al autor. Lo borra
quien lo escribió o Coordinación en adelante.
*Origen:* D-05 · *Código:* `ComentarioDocumentoController`.

### Recepción externa

**RN-12. Enlace de carga.** Temporal, con vencimiento, tope de usos y revocable. Quien
envía declara quién es (o solo su cédula, si es persona de campo registrada). Se guarda
IP, navegador, huella SHA-256, si llegó en horario hábil y cuánto tardó desde la entrega
del enlace.
*Origen:* F-01, F-03 · *Código:* `EnlaceCarga`, `Recepcion`, `EnvioPublicoController`.

**RN-13. Fotos con sello.** Las fotos tomadas con la cámara llevan hora grande, fecha,
dirección y coordenadas, sin logos. **Excepción:** la foto de la persona en Usuarios HC va
sin sello ni coordenadas: es un retrato para identificar, no la evidencia de una actuación, y
las coordenadas serían un dato personal más sin uso (PA-15 de DOC-26). Se puede tomar con la
cámara o elegir de la galería. **Lo mismo vale para las fotos de ingreso y egreso** de Ingresos y
egresos (DOC-27): sin sello ni ubicación, y se pueden tomar con la cámara o elegir como archivo
(no aplica RN-42). Los datos internos de la foto (EXIF) se quitan en el navegador y en el
servidor. **Aún no están construidas** (IYE-18 a IYE-20; la de egreso, IYE-13).
*Origen:* D-01, DOC-26, DOC-27 v1.2 · *Código:* `resources/js/foto-georreferencial.js`, `x-campo-archivo` sin `data-sello`.

### Turnos

**RN-14. La persona de campo no es usuario.** Se identifica por cédula normalizada (sin
puntos), única por dependencia. Sus datos se llenan una vez.
*Origen:* F-03 §1.

**RN-15. El enlace por cédula no revela datos.** Al reconocer una cédula solo muestra el
saludo recortado («Hola, Jos…»); la consulta tiene límite de intentos.
*Origen:* F-03 §2 · *Código:* `Colaborador::saludo`, limitador `cedula-consulta`.

**RN-16. El servidor decide y su hora vale.** El sistema decide si toca entrada o salida;
la hora que cuenta es la del servidor (la del teléfono se guarda aparte).
*Origen:* F-03 §1, F-04 §5.

**RN-17. Las marcaciones no se editan.** Corregir anula la original y crea otra con
motivo y autor. No se permite una salida antes de su entrada, una hora del futuro ni
corregir dos veces la misma marca. Las novedades que dependían de ella pasan a
«Corregida» y el turno se vuelve a juzgar. Coordinación y Administración además pueden
**cambiarle el tipo** (entrada ↔ salida, misma hora, sin exigir coherencia con las vecinas) o
**anularla** sin reemplazo; tampoco se borra: queda tachada con quién y por qué (DOC-18).
*Origen:* F-03 §1, F-04 §2, DOC-18 · *Código:* `Marcador::corregir`, `Marcador::anular`, `Marcacion::vigentes`.

**RN-18. Sin señal se marca igual.** Sin ubicación se marca y queda la novedad «Sin
ubicación», salvo que el componente exija ubicación. Fuera del radio del nodo: «Fuera de
zona».
*Origen:* F-03 §1.

**RN-19. Turnos por día.** Cumplidos los turnos del día que permite el componente, el
enlace ya no deja marcar; lo que falte lo corrige un líder.
*Origen:* F-04 §1.

**RN-20. Cierre automático.** Una entrada sin salida se cierra sola y queda la novedad «Sin
salida». El turno aparece en el reporte desde ese momento, marcado «Cierre automático · por
corregir», hasta que se revisa. Se cierra así:

- si el cargo tiene un máximo propio (Duración máxima por cargo; los conductores, 15 h), a esas
  horas de la entrada;
- si no, al fin del turno más largo que esa entrada podría ser, más la tolerancia de horas extra
  (60 min);
- si ningún turno encaja, a la duración máxima del componente.

No depende del cron: quien marca con una entrada vencida la cierra primero y lo nuevo queda como
entrada.
*Origen:* F-04 §4, DOC-21 · *Código:* `Marcador::tope`, `cerrarSinSalida`, `turnos:cerrar-abiertas` (cada hora).

**RN-21. Trabajo real = permanencia − descanso.** El descanso no remunerado va por tramos,
configurables por componente. Valores de fábrica: hasta 4 h, nada; hasta 6 h, 30 min; más
de 6 h, 1 h. En Calle se usan 30 min en los dos tramos. Desde DOC-8, el tramo se toma
del **horario del turno reconocido**: un T4 (4 h) no descuenta nada aunque se quede de más,
y un N1 (7 h 30 min) descuenta 30 min. Nunca se descuenta más de lo que daría el tiempo en
el sitio: un N1 que se va a las 3 h no descuenta. Sin turno con horario, va por el tiempo en
el sitio.
*Origen:* F-04 §2, F-05 §5 · *Código:* `Componente::minutosTrabajados`, `descansoPara`.
Ver PA-01 y PA-02.

**RN-22. Horas extra y turno corto.** La jornada esperada es la del turno reconocido: su
horario menos el descanso que le toca (T4 → 4 h; N1 → 7 h). Sin turno con horario, la del
componente. Si el trabajo real pasa de esa jornada más la **tolerancia de horas extra** (40 a
60 min, por componente), nace «Horas extra». Si queda por debajo de la jornada menos la
tolerancia, nace «Turno corto». Las dos quedan pendientes.
*Origen:* F-04 §2, DOC-8 · *Código:* `Componente::jornadaPara`, `Novedades::evaluarDuracion`.

**RN-23. Quién aprueba novedades de turno.** Coordinación y Administración siempre; de
Edición, solo quien tenga «Aprueba novedades de turno» (se marca por persona en
Usuarios). Rechazar exige comentario. A quien aprueba le llegan las novedades por la
campana. Desde DOC-25, cada quien aprueba solo las novedades de su componente (RN-01), y el
aviso va a quienes aprueban **en el componente de la persona de campo**, más el coordinador
líder (RN-50), no a toda la dependencia.
*Origen:* F-04 §2, D-13, DOC-25 · *Código:* `User::puedeAprobarNovedadesEn`, `Novedades::avisar`.

**RN-24. El turno se reconoce por la entrada y la salida.** Entran los turnos cuyo inicio cae
entre 90 min antes y 180 min después de la entrada. Al marcar la entrada se elige el de inicio
más cercano (provisional, para la tardanza). Con la salida, el que mejor encaja con las dos
horas, y ese es el que va al reporte. El turno habitual solo desempata. En festivo solo cuentan
los turnos de domingos y festivos o de todos los días. Pasada la tolerancia queda «Tardanza», que
se corrige o se ajusta sola cuando la salida cambia el turno.
*Origen:* F-04, D-06, DOC-21 · *Código:* `Programacion::reconocer`, `Novedades::revisarTardanza`.

**RN-25. «No registró entrada».** A quien se esperaba (turno habitual que aplica ese día,
sin día de descanso ni ausencia) y 30 min después del inicio no ha marcado, le nace la
novedad y se avisa a Edición, Coordinación y Administración. Si marca después, se cierra
sola como «Corregida» y queda la tardanza. Desde DOC-25 el aviso va a Edición y Coordinación
**del componente de la persona** y al coordinador líder (RN-50), no a toda la dependencia.
*Origen:* F-04, D-08, DOC-25 · *Código:* `RevisorEntradas`, `turnos:revisar-entradas` (cada 15 min).

**RN-26. Ausencias.** Por rango de fechas, con un código que no es turno (D, VAC, I, P,
PNR, F, EVENT). Esos días no se espera a la persona.
*Origen:* D-09.

**RN-27. 42 horas semanales: se señala, no se bloquea.** El reporte compara cada semana
(lunes a domingo) con 42 h y la marca en rojo si se pasa. Nunca bloquea ni inactiva.
*Origen:* F-05 §2b y §5.

**RN-28. Documenta no calcula salarios.** Entrega horas por tipo y el porcentaje que
aplica; los valores en pesos los calcula Nómina.
*Origen:* F-05 §5, D-11.

### Atención territorial

**RN-29. El caso lo crea la oficina y lo atiende la persona de campo.** Edición en
adelante crea el caso con el mensaje, quién lo envía (Alcaldía, Autoridades locales del
sector u Otra), la comuna de Medellín (lista en `config/repositorio.php` → `comunas`, DOC-23),
la ubicación y un soporte opcional (DOC-24). Recibe un código consecutivo por
dependencia (DC-001, DC-1000…), que nunca se repite ni se reinicia. La persona de campo lo
atiende desde su enlace de derivaciones: cédula registrada, activa y en turno, código
exacto, nodo que atiende (solo si el componente tiene nodos activos, RN-72), la atención o gestión realizada (obligatoria, DOC-23), tres
evidencias fotográficas y «¿Se cumplió?» (con No, la observación es obligatoria). Un caso se atiende una sola vez. Las derivaciones del flujo
anterior (sin código) se conservan como «registro anterior».
*Origen:* D-16, D-17, DOC-20 · *Código:* `CasoDerivacionController`, `Publico\DerivacionController`.

**RN-30. El tiempo corre desde la creación.** La hora del servidor al crear el caso es el
inicio. Nadie la escribe. **Excepción única (DOC-24, noviembre de 2026):** los casos
represados, ya atendidos, entran por un Excel que sube Coordinación, con su hora de inicio
y de cierre; quedan marcados «Carga masiva» y auditados. La carga se cierra sola el
30/11/2026.
*Origen:* D-19, DOC-20, DOC-24 · *Código:* `Derivacion::requeridaAt`, `minutos`, `CargaMasivaCasosController`, `DerivacionPolicy::cargarMasivo`.

**RN-31. Meta de 3 horas.** Atender después de 3 h exige justificación.
*Origen:* D-18 · *Código:* `Derivacion::META_MINUTOS`.

**RN-32. Enviar la atención detiene el tiempo.** El envío de la persona de campo es la
marca de cierre, con la hora del servidor. Edición y Coordinación solo corrigen textos.
Edición en adelante (Edición, Coordinación, Administración y el superadministrador)
completan, desde la ficha, las evidencias vacías de un caso Solucionado; nunca reemplazan una
que ya existe y no cambian horas ni el estado (DOC-34). Las horas, el «¿Se cumplió?» y el cierre a mano (plan de contingencia) son solo del
superadministrador de la plataforma, con motivo y auditoría. Lo mismo vale para la hora
de cierre de los registros anteriores. Los casos de la carga única (DOC-24, ver RN-30)
nacen con las horas del archivo; corregirlas después sigue siendo del superadministrador.
*Origen:* D-19, DOC-20, DOC-24, DOC-34 · *Código:* `DerivacionPolicy::corregirHoras`, `cargarEvidencia`.

**RN-33. Avisos de derivaciones.** Un solo aviso cuando el caso pasa 3 h sin atención,
para Edición y Coordinación **del componente del caso** y para el coordinador líder (RN-50):
Administración también lo recibe (DOC-25; antes iba a toda la dependencia). Al atenderse,
quien lo creó recibe el suyo y se retira el de vencido. Ya no hay recordatorio cada 30 min.
*Origen:* D-19, D-21, DOC-20, DOC-25 · *Código:* `DerivacionPendiente`, `CasoAtendido`, `derivaciones:recordar`.

**RN-34. Trazabilidad.** La lista y la ficha muestran quién creó el caso y cuándo, quién
lo atendió (persona de campo y nodo) y cuándo, el tiempo, la meta y el «¿Se cumplió?». Los
indicadores, con los filtros aplicados, dan los abiertos y vencidos, el cumplimiento, los
nodos con casos abiertos y los casos atendidos por cada persona de campo con su tiempo
promedio. Desde DOC-23 se filtra también por comuna, y la ficha trae la gestión realizada y
los comentarios: escribe Edición en adelante, avisa por la campana a quien creó el caso y a
quienes ya comentaron, y la vía pública no los ve. La ficha de un caso de la carga única
(DOC-24) dice «Carga masiva», quién lo cargó y cuándo.
*Origen:* D-20, DOC-20, DOC-23, DOC-24 · *Código:* `Admin\Turnos\DerivacionController::trazabilidad`, `ComentarioDerivacionController`.

**RN-35. Eliminar derivaciones.** Solo Coordinación en adelante, como borrado lógico: sale
del reporte y sus fotos siguen en el repositorio. Es una excepción explícita a «no borrar».
*Origen:* código (`DerivacionPolicy::delete`).

**RN-36. Reporte de derivaciones.** Excel con encabezado negro y las columnas de la hoja
original; cada foto como enlace «Ver foto» que pide iniciar sesión en Documenta, con el
permiso de ver la derivación, y queda en la auditoría (desde D-33; antes iban dentro de sus
celdas); el soporte en PDF como enlace firmado que vence a los 30 días; un ZIP con las fotos
originales. Desde DOC-20, al final se agregan el
código, quién lo creó, la creación, la atención, el «¿Se cumplió?» y la observación; desde
DOC-23, la comuna y la gestión realizada; desde DOC-24, el origen («Carga masiva»).
*Origen:* D-16, DOC-20, DOC-23, DOC-24, D-33.

**RN-39. Quién supervisa.** Solo registran supervisiones las personas de campo activas
cuyo cargo está en «Cargos que supervisan» del componente (en Calle: «Apoyo al control
territorial»), sin importar mayúsculas ni espacios.
*Origen:* DOC-11 · *Código:* `Componente::supervisaConCargo`.

**RN-40. A quién se supervisa.** Los dinamizadores se identifican por cédula y deben ser
personas de campo registradas y activas de la dependencia; no pueden ser quien supervisa.
El enlace solo muestra su saludo recortado.
*Origen:* DOC-11 · *Código:* `Publico\SupervisionController`.

**RN-41. EPP al entrar.** Toda entrada por el enlace de turnos responde si recibió los
elementos de protección personal. Un «No» crea la novedad «Sin EPP», pendiente.
*Origen:* DOC-12 · *Código:* `TurnoController::marcar`, `Novedades::evaluar`.

**RN-42. Foto de turno solo con la cámara.** En el enlace de turnos (y en el de
supervisión) la foto se toma en el momento; no se elige de la galería.
*Origen:* DOC-12, DOC-11 · *Código:* `<x-campo-archivo :galeria="false">`.

**RN-43. Registrar solo en turno.** Para registrar una supervisión, una derivación, atender un
caso de Seguridad CCTV o enviar evidencias por cédula, la persona tiene que estar en turno: su última marcación
vigente es una entrada. Una cédula nueva no está en turno (se registra marcando entrada).
*Origen:* DOC-13 · *Código:* `Marcador::estaEnTurno`.

**RN-44. Se supervisa a quien está en turno.** Los dinamizadores de una supervisión
también tienen que estar en turno.
*Origen:* DOC-13.

**RN-45. Avisos de supervisión.** Incidencia Relevante o Crítica, casos escalados o
calificación global de 1 o 2 avisan por la campana a Edición y Coordinación, en la pestaña
«Supervisión». Desde DOC-25 el aviso va a Edición y Coordinación **del componente de la
supervisión** y al coordinador líder (RN-50): Administración también lo recibe.
*Origen:* DOC-13, DOC-25 · *Código:* `SupervisionImportante`.

**RN-46. Ubicación imprecisa.** Una ubicación con error mayor a la «Precisión mínima» del
componente (500 m de fábrica; típico de un iPhone con «Ubicación precisa» apagada) se
guarda y cuenta como ubicación, pero no se juzga «fuera de zona»: queda la novedad
«Ubicación imprecisa». El teléfono avisa antes de enviar, con las instrucciones de su
sistema, y deja «Registrar de todos modos».
*Origen:* DOC-15 · *Código:* `Marcador::marcar`, `resources/js/turno.js`.

**RN-47. Salida mínima.** Una marca antes de la «Salida mínima» del componente (30 min de
fábrica) después de la última marca —entrada o salida— no cambia el tipo: es un reintento de
quien creyó que la anterior no llegó. Se responde «Ya estaba registrada tu entrada/salida» y
no se crea nada; al poner la cédula, el botón dice «Tu marca ya quedó registrada ✓» y no deja
enviar. Una salida o entrada real antes de ese tiempo la agrega Coordinación.
*Origen:* DOC-17 · *Código:* `Marcador::esReintento`, `resources/js/turno.js`.

### Comunicación

**RN-48. Ver un caso desde la vía pública (excepción).** Es la única vez que la vía
pública muestra contenido de un caso, y solo en el enlace de derivaciones y en el de
Seguridad CCTV. Primero va la
cédula activa y en turno. Después, el código exacto de un caso abierto del mismo
componente; cualquier otro resultado recibe el mismo mensaje. La consulta va por POST,
con un límite de 10 cada 10 min por IP y por cédula, y cada consulta queda auditada. El
soporte se abre por una URL firmada que vence a los 10 min, sin caché. En derivaciones se
muestra solo el mensaje, quién lo envía, la ubicación y el soporte; en Seguridad CCTV, solo la
descripción, la ubicación, la comuna y el soporte. El servidor revalida todo al enviar y
nada se guarda en el navegador.
*Origen:* DOC-20 (P-2, autorizada por Edwar), DOC-33 · *Código:* `Publico\DerivacionController::caso`, `soporte`, `Publico\SeguridadCctvController`.

**RN-37. Avisos de versión.** Al desplegar, si `CHANGELOG.md` tiene la sección de esa
versión, se anuncia una vez por la campana a todos los usuarios activos.
*Origen:* F-03 §8.4, F-04 §4.

**RN-38. Notificaciones por tipo.** La campana separa derivaciones, supervisión, turnos,
documentos, **Usuarios HC**, Seguridad CCTV y avisos. La pestaña «Usuarios HC» lleva el aviso de
UHC-21: marcar «Fallecida» a alguien con estadía activa avisa solo a Coordinación del componente
de la estadía y a Administración, activos (RN-61).
*Origen:* D-21, DOC-26, DOC-27 · *Código:* `NotificacionController::TIPOS`, `Notifications\FallecidaConEstadiaActiva`.

## Parámetros del negocio

No hay tabla `parametros` (constitución, stack). Los valores viven en tres lugares:

| Dónde | Qué controla | Quién lo cambia |
|---|---|---|
| `config/repositorio.php` | Formatos y tamaño máximo (25 MB), cargas por tandas (300 / 50 / 150 MB), lado máximo de las fotos, horario hábil, festivos 2026–2027, elementos por página | Desarrollo (y variables del `.env`) |
| Reglas del componente (`Componente::REGLAS`, pantalla «Componentes y nodos») | Jornada esperada, tolerancia, duración máxima, turnos por día, tramos de descanso, ventanas de reconocimiento (90/180 min), aviso «no registró entrada» (30 min), foto y ubicación obligatorias, autorregistro, cargos | Coordinación en adelante |
| Módulos del componente (`componentes.modulos`, DOC-25) | Qué módulos abre cada componente: Documentos, Turnos, Derivaciones, Supervisión, Seguridad CCTV y los de Habitante de Calle (RN-49) | Coordinación en adelante, al crear el componente; después, solo el superadministrador, en «Componentes y nodos» → «Nombre y módulos» (DOC-37). Al arrancar, Calle tiene los cuatro primeros y Básica y Estabilización ninguno (migración); **Usuarios HC** (`usuarios_hc`, DOC-26) e **Ingresos y egresos** (`ingresos_egresos`, DOC-27) los enciende el superadministrador en Estabilización, Resignificación y Atención y Cuidado, sin migración. Básica no tiene módulos (RN-49) |
| Listas de Usuarios HC (`config/repositorio.php`, bloque `usuarios_hc`, DOC-26) | Las opciones cortas de la caracterización (tipos de documento, EPS, sustancias, discapacidad…), cuáles están retiradas y cuáles se excluyen entre sí (RN-54) | Desarrollo (Edwar) y despliegue; sin pantalla. Una opción retirada se marca, no se quita |
| Listas de Ingresos y egresos (`config/repositorio.php`, bloque `ingresos_egresos`, DOC-27) | Las opciones de **procedencia, destino y proyección de egreso** (una sola lista de ocho componentes, `componentes_hc`), **condiciones** de ingreso (con `excluyentes`: «Sin manifestaciones relevantes observadas» y «No valoradas»), **orientación** y **motivos de egreso**; cuáles están retiradas. Tres códigos tienen efecto y no se retiran ni se cambia su código (el texto sí): `intervencion_calle` (pide la comuna, que usa la lista de comunas de `config/repositorio.php`), `derivacion` (pide el destino) y `fallecimiento` (deja Fallecida a la persona); están como constantes en `Estadia`. Las **sedes y su capacidad** no son parámetros del archivo: son datos que maneja el superadministrador en «Ingresos y egresos» (RN-59) | Desarrollo (Edwar) y despliegue; sin pantalla. Una opción retirada se marca, no se quita |
| Catálogos CIE-10 y países (`catalogo_cie10`, `catalogo_paises`, DOC-26) | Diagnósticos y nacionalidad: tablas de referencia de SISPRO, solo lectura, no son parámetros del negocio | Edwar, con un comando que se corre **una sola vez** en cada servidor y con el archivo fuera del repositorio. **Aún no construido** (UHC-15): hasta entonces los campos de diagnóstico y nacionalidad no aparecen |
| Catálogo de la malla («Tipos de turno», «Puntos críticos») | Códigos, horarios, días y horas de nómina; puntos con ubicación | Edición en adelante |
| Constantes en código | Meta de derivaciones (180 min), recordatorio (30 min), 42 h semanales, 200 documentos por lote | Desarrollo. Candidatas a parámetro (C-02) |

## Preguntas abiertas

| # | Pregunta | Dueño | Bloquea |
|---|---|---|---|
| ~~PA-01~~ | Resuelta en DOC-8: cada turno se compara con la jornada de su horario | Edwar | DOC-8 |
| PA-02 | Calle: ¿mañana, tarde y noche descuentan 30 min (7 h 30 en el sitio = 7 h)? Con los tramos de fábrica descuentan 1 h. ¿El tramo largo pasa a «más de 8 h»? (D-15) | Talento Humano | DOC-8 |
| PA-03 | Domingos (C13): ¿de 7:00 a 18:00 con 1 h de almuerzo, 10 h de nómina? Hoy está cargado de 6:00 a 18:00 con 12 h (D-15) | Talento Humano | DOC-8 |
| PA-04 | Talento Humano pidió 1 h de almuerzo a los turnos que empiezan entre las 8 y las 11 a. m. ¿Aplica a T3 (10:00–17:30) aunque los demás turnos descuenten 30 min? (F-05 §5) | Talento Humano | DOC-8 |
| PA-05 | ¿Qué significan los códigos C («corrió 12»), U, R, H y Z de la malla y de Nómina? ¿Se agregan IA (incapacidad ARL) y LR (licencia remunerada)? (F-09) | Nómina | DOC-9 |
| PA-06 | EVENT tiene 0 horas de nómina: ¿cuenta como día laborado? | Nómina | DOC-9 |
| PA-07 | ¿Las horas de 12 a 6 a. m. de un domingo, en un turno que empezó el sábado, van al 125 %? ¿Cómo se combinan extras y recargos? (F-05 §5) | Nómina | DOC-10 |
| PA-08 | ¿N1 y N1. pasan a N1 y N2 para no confundirse? | Nómina | No |
| ~~PA-09~~ | Resuelta en DOC-25: el aviso de derivación vencida va a Edición y Coordinación del componente del caso y al coordinador líder (Administración) (RN-33) | Edwar | No |
| PA-10 | Plazos de retención de las fotos de turnos (se propuso: reducir a los 3 meses, borrar a los 3 años) | Talento Humano / jurídica | No |

## Candidatos para la siguiente versión

| # | Candidato |
|---|---|
| C-01 | Auditar el borrado de comentarios (RN-04) |
| C-02 | Pasar a parámetros editables la meta de derivaciones, el recordatorio y el tope semanal |
| C-03 | PIN de 4 dígitos además de la cédula, si aparece suplantación (F-03 §7) |
| C-04 | Malla mensual editable en Documenta e importador del Excel de la malla (F-08) |
| C-05 | Quitar la carga masiva de personas de campo cuando termine el ingreso inicial (D-14) |
