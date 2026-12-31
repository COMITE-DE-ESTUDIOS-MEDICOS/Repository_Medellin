# Spec: Cargo del usuario elegido de una lista del componente

| | |
|---|---|
| Historia | DOC-36 |
| Tipo | Mejora · Administración → Usuarios y «Componentes y nodos» · nueva RN-71 (ver «Reglas que cambian») |
| Estado | **Borrador para aprobación de Edwar** |
| Versión | 0.1 |
| Fuentes | Pedido de Edwar del 2026-12-07: «al crear o editar un usuario de Documenta, el cargo se elige de una lista con los cargos del componente; los cargos viven en base de datos». Viene de la reunión con la PO del 4 de diciembre (D-34): «guardar los cargos de Estabilización en la tabla y usarlos en el desplegable de cargo del formulario de usuario» (ver PA-08: esa frase no está escrita en D-34) |
| Base | DOC-3 (usuarios, roles y auditoría), DOC-25 (acceso por componente), RN-02, RN-03, RN-04, RN-50; cargos de las personas de campo en «Componentes y nodos» (DOC-11, DOC-21) |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | Pendiente |

## Problema

Los usuarios de Documenta (las personas de oficina: coordinación, psicología, trabajo social…)
tienen un **cargo que se escribe a mano** al crearlos o editarlos, y que cada persona también
puede cambiar en «Mi perfil». Cada quien lo escribe distinto («Psicologa», «psicóloga», «Prof.
psicosocial»), así que no sirve para saber quién es quién ni para filtrar. La PO pidió que en
Estabilización el cargo se elija de una lista con los cargos del componente.

Cómo está hoy (revisado en el código):

- El cargo del usuario es un texto libre de hasta 150 caracteres, opcional. Es **uno por
  persona**, aunque la persona tenga acceso a más de una dependencia; el componente, en cambio,
  se asigna por dependencia (DOC-25).
- Lo escriben quien crea o edita al usuario (Coordinación en adelante) y la propia persona en
  «Mi perfil». El cambio desde «Mi perfil» no deja auditoría; el de la ficha del usuario queda
  dentro de «Actualizó el acceso de…», sin decir que cambió el cargo.
- Al **dar acceso** a alguien que ya tiene cuenta en otra dependencia, el cargo que se escribe
  se ignora: su ficha no se toca.
- Cada componente ya tiene una lista **«Cargos»** en «Componentes y nodos», que es la de las
  **personas de campo**: se elige al registrarlas (también cuando se registran solas por el
  enlace de turnos y en la carga masiva), y de ella salen «Cargos que supervisan» (quién registra
  supervisiones, RN-39) y «Duración máxima por cargo» (cierre de turnos sin salida, RN-20). Si la
  lista está vacía, el cargo de la persona de campo es libre. Un cargo que la persona ya tenía y
  no está en la lista se muestra como «(actual)» y se conserva.

## Comportamiento

### 1. Una lista aparte: «Cargos de los usuarios»

- Cada componente tiene, además de «Cargos» (personas de campo), una segunda lista: **«Cargos de
  los usuarios»**, con los cargos de las personas de oficina que entran a Documenta (por ejemplo
  «Coordinador», «Psicólogo», «Trabajador social»).
- Son **independientes** (PA-01): cambiar una no cambia la otra. Un mismo cargo puede estar en las
  dos si hace falta. Así, agregar «Coordinador» para los usuarios no lo ofrece en el enlace por
  cédula a las personas de campo, y quitar un cargo de usuarios no toca turnos, cierres ni
  supervisión.
- La lista es un **dato del componente** guardado en la base de datos: se cambia en pantalla, sin
  desarrollo ni despliegue. Se guarda en el orden en que se escribió, sin repetidos y sin espacios
  sobrantes.
- Un componente sin «Cargos de los usuarios» funciona como hoy: el cargo del usuario se escribe a
  mano (PA-03).

### 2. Quién edita la lista y dónde

- En **«Componentes y nodos»**, al editar el componente, junto a «Cargos» y «Cargos que
  supervisan», con la ayuda: «Los que se eligen al crear o editar un usuario de este componente.
  Vacío: cargo libre.»
- La editan los mismos que hoy editan las reglas del componente: **Coordinación de ese componente,
  el coordinador líder y el superadministrador** (PA-02).
- La tabla de componentes muestra la lista, como muestra hoy «Cargos».

### 3. El cargo al crear o editar un usuario

- El campo «Cargo» del formulario de usuario muestra **los cargos de la lista del componente
  elegido**. Si se cambia el componente en el formulario, el desplegable cambia con él.
- Con lista, **el cargo es obligatorio** (PA-03): «Elige el cargo de la persona.» El servidor
  acepta solo un cargo de la lista del componente que se guarda; uno de otro componente o
  inventado se rechaza: «Ese cargo no es de los del componente elegido.»
- Sin lista (componente sin «Cargos de los usuarios»), el campo sigue como hoy: texto libre y
  opcional.
- Al **dar acceso** a alguien que ya tenía cuenta en otra dependencia, su cargo no se toca, como
  hoy (PA-06).

### 4. Coordinador líder y superadministrador

- El coordinador líder (rol Administración) no tiene componente (RN-50): **su cargo es libre**,
  como hoy. Al marcar el rol Administración en el formulario, el campo «Cargo» pasa a texto
  libre (PA-04).
- El superadministrador (cuenta de plataforma) también tiene cargo libre.

### 5. Si cambia el componente del usuario

- Si el cargo que tenía está en la lista del componente nuevo, se conserva.
- Si no está, **hay que elegir uno de la lista nueva** para guardar; el anterior no se arrastra
  (PA-05). Si el componente nuevo no tiene lista, el cargo queda libre y se conserva el que tenía.
- Si pasa a Administración (sin componente), el cargo se conserva y queda libre.

### 6. Cargos fuera de la lista (escritos a mano antes, o retirados)

- Un usuario cuyo cargo no está en la lista de su componente —porque se escribió a mano antes de
  esta versión o porque luego se quitó de la lista— **lo conserva**: se sigue viendo igual en la
  lista de usuarios, en su ficha y en «Mi perfil». Quitar un cargo de la lista no cambia a nadie.
- Al **abrir su ficha para editarla**, el desplegable muestra ese cargo marcado como «(actual,
  fuera de la lista)» y un aviso: «Su cargo actual no está en la lista del componente: elige uno
  para guardar.» Para guardar la ficha hay que elegir uno de la lista (PA-05).
- El cargo anterior no se pierde: queda en la auditoría del cambio (punto 8).

### 7. «Mi perfil»

- Si el componente de la persona tiene «Cargos de los usuarios», en «Mi perfil» **el cargo se ve
  pero no se edita**: «Tu cargo lo asigna quien administra los usuarios.» El servidor ignora un
  cargo enviado desde «Mi perfil» en ese caso (PA-07).
- Sin lista (y para el coordinador líder y el superadministrador), «Mi perfil» sigue como hoy.

### 8. Auditoría

- Cambiar el cargo de un usuario desde su ficha deja en la auditoría, dentro de «Actualizó el
  acceso de…», el texto **«cargo de «Psicóloga» a «Psicólogo»»** (o «de sin cargo a…»), con el
  cargo antes y después en el detalle, además de quién, cuándo, IP y navegador (RN-04).
- Crear un usuario deja su cargo en el detalle de «Creó la cuenta de…».
- Cambiar la lista de un componente queda, como hoy, en «Actualizó el componente…».
- Cambiar el cargo desde «Mi perfil» (cuando se puede) también deja auditoría (hoy no la deja;
  ver «Contradicciones encontradas»).

### 9. Los cargos de Estabilización

- La PO enviará los cargos de los usuarios de Estabilización (tarea de Francis). Cuando lleguen,
  se escriben en «Cargos de los usuarios» de Estabilización **primero en el servidor de Pruebas**,
  se revisa con la PO y después se escriben en Producción. Es un dato: no hay migración ni carga
  por código (PA-09).
- Los demás componentes (Calle, Resignificación, Atención y Cuidado…) quedan con la lista vacía
  hasta que su coordinación la llene: siguen con cargo libre.

### 10. Qué no cambia

- La lista «Cargos» de las personas de campo, «Cargos que supervisan», «Duración máxima por
  cargo», el enlace por cédula, la carga masiva, los turnos y la supervisión.
- El cargo no da permisos: los permisos siguen siendo el rol, el componente y las casillas
  (RN-02, RN-23, RN-67).
- Authentik: el cargo no viaja (DOC-22).

## Preguntas abiertas

| PA | Pregunta | Propuesta | Bloquea |
|---|---|---|---|
| PA-01 | ¿Misma lista que la de las personas de campo o una aparte? | **Aparte** («Cargos de los usuarios»). La de campo alimenta el enlace por cédula (autorregistro), la carga masiva, la supervisión y el cierre de turnos por cargo: mezclar «Coordinador» o «Psicólogo» ahí se lo ofrecería a las personas de campo, y quitar un cargo de oficina podría tocar turnos | Sí |
| PA-02 | ¿Quién edita «Cargos de los usuarios»? | Los mismos que editan las reglas del componente: Coordinación de ese componente, el coordinador líder y el superadministrador. Alternativa: solo el coordinador líder y el superadministrador, si se quiere que Coordinación no invente cargos | Sí |
| PA-03 | Con lista, ¿el cargo es obligatorio? Sin lista, ¿sigue libre? | Con lista, obligatorio. Sin lista, libre y opcional como hoy (así ningún componente se rompe el día que se publique) | Sí |
| PA-04 | El coordinador líder no tiene componente: ¿qué lista ve? | Cargo libre, como hoy (son pocas cuentas y no hay dónde guardar una lista de la dependencia). Si se quiere lista, ver C-02 | No |
| PA-05 | Cargo fuera de la lista (escrito antes, retirado o de otro componente tras cambiarlo): al editar la ficha, ¿se obliga a elegir uno o se deja guardar con el que tiene? | **Obligar a elegir** al guardar la ficha, como pidió Edwar; el anterior queda en la auditoría. Mientras nadie edite la ficha, lo conserva. Alternativa: aceptarlo como «(actual)» hasta que alguien lo cambie, como ya hacen las personas de campo; evita que corregir un correo obligue a decidir un cargo | Sí |
| PA-06 | El cargo es **uno por persona**, pero el componente es **por dependencia**. Quien tiene acceso a dos dependencias tiene un solo cargo: ¿contra qué lista se valida? | Se valida contra la lista del componente en la dependencia donde se edita (la última que lo edite manda). Hoy casi nadie está en dos dependencias. Si hace falta un cargo por dependencia, va como C-03 | No |
| PA-07 | Con lista, ¿la persona puede cambiar su cargo en «Mi perfil»? | No: lo ve, no lo edita (lo asigna quien administra). Alternativa: elegirlo de la misma lista desde «Mi perfil» | Sí |
| PA-08 | La frase de la PO sobre los cargos de Estabilización no está escrita en D-34 (`fuentes/decisiones-2026-12.md`). | Que Edwar la agregue a D-34 o registre una decisión nueva; la spec no modifica las fuentes | No |
| PA-09 | ¿Quién escribe los cargos de Estabilización en Pruebas y en Producción, y cuándo llegan? | Edwar (o la Coordinación de Estabilización) en «Componentes y nodos», al recibir la lista de Francis. No bloquea la construcción: sin lista, el cargo sigue libre | No (bloquea solo la puesta en marcha en Estabilización) |

## Criterios de aceptación

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | En «Componentes y nodos», al editar un componente, aparece «Cargos de los usuarios»; se guarda sin repetidos ni espacios sobrantes, en el orden escrito, y no cambia «Cargos», «Cargos que supervisan» ni «Duración máxima por cargo» | Por construir (`test_ca01_…`) |
| CA-02 | Coordinación de un componente edita la lista del suyo y no la de otro; el coordinador líder y el superadministrador, la de cualquiera; Edición y Lectura, ninguna (según PA-02) | Por construir (`test_ca02_…`) |
| CA-03 | Un cargo que está solo en «Cargos de los usuarios» no se acepta al registrar una persona de campo (por la oficina, por el enlace por cédula ni por la carga masiva), ni cuenta como «Cargo que supervisa» | Por construir (`test_ca03_…`) |
| CA-04 | Crear un usuario en un componente con lista: el formulario ofrece solo esos cargos; sin cargo se rechaza con «Elige el cargo de la persona.»; un cargo de otro componente o inventado se rechaza con «Ese cargo no es de los del componente elegido.» | Por construir (`test_ca04_…`) |
| CA-05 | Crear o editar un usuario en un componente sin lista acepta un cargo escrito a mano o ninguno, como hoy | Por construir (`test_ca05_…`) |
| CA-06 | Con el rol Administración (sin componente) el cargo es libre; el superadministrador también tiene cargo libre | Por construir (`test_ca06_…`) |
| CA-07 | Al cambiar el componente de un usuario: si su cargo está en la lista nueva, se guarda; si no, se rechaza hasta elegir uno de la lista nueva; si la nueva está vacía, conserva el que tenía | Por construir (`test_ca07_…`) |
| CA-08 | Un usuario con un cargo fuera de la lista lo sigue mostrando en la lista de usuarios y en «Mi perfil»; quitar un cargo de la lista no cambia el cargo de nadie | Por construir (`test_ca08_…`) |
| CA-09 | Al editar a ese usuario, el formulario muestra su cargo como «(actual, fuera de la lista)» y el aviso «Su cargo actual no está en la lista…»; guardar sin elegir uno de la lista se rechaza (según PA-05) | Por construir (`test_ca09_…`) |
| CA-10 | Cambiar el cargo deja en la auditoría «cargo de «A» a «B»» con el antes y el después, quién, IP y navegador; guardar sin cambiarlo no lo menciona; crear un usuario deja su cargo en el detalle | Por construir (`test_ca10_…`) |
| CA-11 | Dar acceso a quien ya tenía cuenta en otra dependencia no cambia su cargo | Por construir (`test_ca11_…`) |
| CA-12 | En «Mi perfil», con lista en su componente, el cargo se ve sin campo para editarlo y un envío con otro cargo no lo cambia; sin lista, se edita como hoy y deja auditoría (según PA-07) | Por construir (`test_ca12_…`) |
| CA-13 | Coordinación solo ve en el desplegable los cargos de su componente, aunque envíe a mano un cargo de otro componente (se rechaza) | Por construir (`test_ca13_…`) |
| CA-14 | Los cargos de Estabilización quedan escritos en Pruebas, revisados con la PO, y después en Producción, sin despliegue de código | Por construir (verificación en Pruebas y Producción) |

## Reglas que cambian

Se aplican al aprobar esta spec.

**Nueva RN-71** (`documentacion/docs/context/domain.md`, sección «Generales», después de RN-50):

> **RN-71. Cargo del usuario.** El cargo de un usuario de Documenta se elige de «Cargos de los
> usuarios» de su componente, una lista aparte de la de las personas de campo, que se edita en
> «Componentes y nodos». Sin lista, el cargo es libre; el coordinador líder y el
> superadministrador lo tienen libre. Un cargo que ya no está en la lista se conserva hasta que
> alguien edite la ficha, que pide elegir uno; el anterior queda en la auditoría. El cargo no da
> permisos.
> *Origen:* DOC-36, D-34 · *Código:* aún no construido.

**«Parámetros del negocio»** (`domain.md`), fila «Reglas del componente»: «cargos» pasa a «cargos
de las personas de campo y de los usuarios».

**RN-04:** sin cambio de texto; esta spec cierra el hueco de «Mi perfil» para el cargo (ver
«Contradicciones encontradas»).

## Decisiones

Ninguna todavía.

## Contradicciones encontradas

- **RN-04 (todo cambio deja auditoría) y «Mi perfil»:** hoy guardar el nombre o el cargo desde
  «Mi perfil» no deja auditoría. Esta spec la pide para el cargo; el nombre queda en C-04.
- **D-34:** la frase sobre los cargos de Estabilización que se cita como origen no está en el texto
  de D-34 (PA-08).

## Candidatos para la siguiente versión

| C | Candidato |
|---|---|
| C-01 | Filtro por cargo en la lista de usuarios |
| C-02 | Una lista de cargos para el coordinador líder (sin componente), si hace falta |
| C-03 | Cargo por dependencia (hoy es uno por persona) para quien trabaja en dos (PA-06) |
| C-04 | Auditar el cambio de nombre desde «Mi perfil» (RN-04) |
| C-05 | Que la auditoría de «Actualizó el componente…» diga qué cargos se agregaron y cuáles se quitaron |
| C-06 | Un informe de usuarios con cargo fuera de la lista, para que cada coordinación los corrija de una vez |

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.1 | 2026-12-07 | Borrador con el pedido de Edwar y de la reunión con la PO (D-34): lista aparte «Cargos de los usuarios» por componente, quién la edita, coordinador líder y superadministrador, cambio de componente, cargos fuera de la lista, «Mi perfil», auditoría y carga de los cargos de Estabilización |
