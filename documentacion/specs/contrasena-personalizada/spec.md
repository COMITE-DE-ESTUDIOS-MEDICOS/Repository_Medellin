# Spec: Contraseña personalizada

| | |
|---|---|
| Historia | DOC-35 |
| Tipo | Mejora de seguridad · ingreso y perfil · **cambia RN-03 y DOC-22** (ver «Reglas que cambian») |
| Estado | **Aprobada y construida** (PWD-02 a PWD-09, PWD-11). Falta la verificación en Pruebas (PWD-10; en Pruebas ya cumplen CA-27 a CA-30 y, en parte, CA-25 y CA-26) y PWD-12 (PA-09 antes de Producción). |
| Versión | 1.2 |
| Fuentes | D-34 (reunión con la PO de Inclusión Social, 4 de diciembre; confirmada por Edwar el 7 de diciembre): «Authentik entrega una contraseña inicial genérica; cada persona debe poder ponerse una propia desde Documenta para entrar. El inicio de sesión sigue con Authentik, sin Google». En la reunión quedó por decidir si se obliga a cambiarla al primer ingreso y se pidió «asegurar la API de cambio de contraseña». Decisión de Edwar del 7 de diciembre sobre PA-01 y aprobación del mismo día con las propuestas (D-35; ver «Decisiones») |
| Base | DOC-22 (cuentas de Authentik compartidas entre las apps), RN-03, `docs/AUTHENTIK.md` |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | Edwar, 2026-12-07; v1.2, 2026-12-28 (confirmada el 2026-12-29) |

## Problema

Las personas entran a Documenta con su cuenta de Authentik, la misma de MedTech y las demás
apps del Comité (DOC-22). Según la reunión, cuando se le crea la cuenta a alguien recibe una
**contraseña inicial genérica**, y la PO pide que cada persona pueda ponerse **una propia desde
Documenta**.

Cómo está hoy (revisado en el código y en `docs/AUTHENTIK.md`):

- Documenta crea la cuenta en Authentik **sin contraseña** y nunca envía una (RN-03, DOC-22
  CA-05). La práctica escrita es que el administrador de Authentik genere un **enlace de
  recuperación de un solo uso** y se lo entregue a la persona, que con él define su contraseña.
  Si en la práctica se está poniendo una contraseña genérica, se hace a mano en Authentik, fuera
  de lo documentado (ver PA-02).
- El ingreso normal es por Authentik: la persona escribe su contraseña **en la pantalla de
  Authentik**, no en Documenta. Documenta solo recibe la confirmación de quién es; **no conoce la
  contraseña** ni sabe cuándo fue la última vez que la persona la escribió.
- En «Mi perfil», quien no es superadministrador ve «Tu contraseña se cambia en Authentik» y un
  enlace «Ir a mi cuenta en Authentik» que abre, en otra pestaña, la página general de su cuenta
  allá. No hay un camino directo a «cambiar contraseña» ni nada que obligue a cambiarla.
- Nadie obliga a cambiar una contraseña genérica: quien la conozca y sepa la cédula de alguien
  (que no es secreta) puede entrar a una cuenta que todavía no la cambió.
- El superadministrador tiene, además, la entrada de emergencia del formulario propio, con una
  contraseña que vive solo en Documenta. La cambia desde «Mi perfil»: pide la actual, pero no
  exige largo mínimo, no limita intentos y no deja auditoría.

## Comportamiento

### 1. Dónde vive la contraseña y quién la cambia

- La contraseña de una persona es **la de su cuenta de Authentik**, compartida por todas las
  apps. Documenta **no guarda una copia** ni tiene una contraseña aparte para las personas.
- Por decisión de Edwar (PA-01, camino (a)), **Documenta cambia esa contraseña en Authentik**
  cuando la persona lo pide desde «Mi perfil». La persona no sale de Documenta.
- Documenta solo cambia la contraseña de **quien tiene la sesión abierta**, y solo de la cuenta
  de Authentik que quedó ligada a esa persona en Documenta. Nunca la de otra persona y nunca una
  cuenta que se indique desde la pantalla: el formulario no recibe a quién cambiar.
- Para eso Documenta usa una **llave de servicio nueva y exclusiva** (punto 7), distinta de la
  que ya usa para dar acceso y sincronizar el grupo.

### 2. Cambiar la contraseña por gusto (cualquier persona con cuenta)

- En «Mi perfil», la sección «Contraseña» dice: «Tu contraseña es la de tu cuenta del Comité, la
  misma de las otras aplicaciones. Si la cambias aquí, cambia en todas.» y el botón **«Cambiar mi
  contraseña»**.
- Antes de mostrar el formulario, Documenta comprueba que quien está frente a la pantalla es la
  persona (PA-11, reautenticación reciente): si la persona no escribió su contraseña en Authentik
  en los últimos **10 minutos**, Documenta la manda a la pantalla de Authentik a escribirla de
  nuevo y la trae de vuelta al formulario. La contraseña actual nunca pasa por Documenta.
- El formulario pide **«Contraseña nueva»** y **«Confirmar contraseña»**, con las reglas del
  punto 4.
- Antes de cambiar, Documenta confirma con Authentik que la cuenta ligada a la persona es de
  verdad la suya (su usuario en Authentik es su cédula). Si no coincide, no cambia nada y dice:
  «No pudimos confirmar tu cuenta del Comité. Comunícate con tu coordinación.»
- Al lograrlo:
  - mensaje: «Tu contraseña quedó cambiada. Úsala desde ahora en todas las aplicaciones del
    Comité.»;
  - aviso en la campana de la persona: «Tu contraseña del Comité se cambió el 7 de diciembre a
    las 5:09 p. m. Si no fuiste tú, avisa de inmediato a tu coordinación.»;
  - entrada en la auditoría: «Cambió su contraseña», con quién, cuándo, IP y navegador, **sin la
    contraseña ni nada derivado de ella**.
- La opción **no se ofrece** (ni el botón ni el formulario; y si alguien envía el formulario de
  todos modos, se rechaza sin llamar a Authentik) cuando:
  - el servidor no tiene la llave de cambio de contraseña: «El cambio de contraseña no está
    disponible en este servidor. Comunícate con el administrador.»;
  - la persona no tiene cuenta de Authentik ligada en Documenta: «Tu cuenta todavía no está
    ligada a tu cuenta del Comité. Comunícate con tu coordinación.»

### 3. Cambio obligatorio al primer ingreso y tras un restablecimiento

- Documenta no conoce la contraseña, así que **no la compara** para saber si es la genérica. Usa
  una **marca en la cuenta de la persona en Documenta**: «debe cambiar la contraseña».
- Quién pone la marca (PA-10):
  - Documenta la pone sola cada vez que **crea** una cuenta en Authentik (al dar acceso o con
    «Sincronizar con Authentik», que también la crea si no existe): son las cuentas que reciben la
    genérica, según D-34;
  - Coordinación en adelante la pone con la acción **«Pedir cambio de contraseña»** en
    Administración → Usuarios, sobre quien puede editar (misma regla de editar), cuando se le
    pone o se le restablece una genérica a alguien. Pide confirmar y queda en la auditoría;
  - **no** se pone cuando la persona ya tenía cuenta en Authentik (por ejemplo, de MedTech): ya
    tiene su contraseña propia;
  - **las personas que ya tienen acceso a Documenta al publicar esta versión no quedan
    marcadas.** Si a alguna de ellas se le entrega una genérica, se marca con «Pedir cambio de
    contraseña».
- Mientras la cuenta tenga la marca, al entrar a Documenta la persona solo ve la pantalla
  **«Antes de seguir, ponte una contraseña propia. La que tienes es temporal.»**, con «Contraseña
  nueva» y «Confirmar contraseña». **No puede abrir ninguna otra pantalla de Documenta**; solo
  puede cambiarla o cerrar sesión.
- Como acaba de escribir su contraseña en Authentik para entrar, no se le pide de nuevo (cuenta
  como ingreso reciente, PA-11).
- Al cambiarla con éxito, la marca se quita y la persona sigue a Documenta como siempre. Si
  Authentik rechaza o no responde, la marca sigue y la persona sigue en esa pantalla.
- La marca solo obliga **en Documenta**. En MedTech y las demás apps la genérica sigue sirviendo
  hasta que la persona la cambie (PA-03).
- Si la persona cambia su contraseña por fuera de Documenta (en Authentik o en otra app),
  Documenta no se entera: la marca sigue y se le pedirá cambiarla una vez más en Documenta.
- Si la cuenta tiene la marca pero el servidor no tiene la llave o la persona no tiene cuenta
  ligada, **no se bloquea** (no tendría cómo salir): entra y ve arriba el aviso «Tu contraseña es
  temporal y todavía no puedes cambiarla desde aquí. Comunícate con tu coordinación.»
- El superadministrador que entra por el formulario de emergencia no tiene cambio obligatorio.

### 4. Reglas de la contraseña nueva

Las comprueba **Documenta antes de enviar nada a Authentik**, en el cambio voluntario y en el
obligatorio. Valores de PA-04:

- Mínimo **10 caracteres**. Sin exigir mayúsculas ni símbolos (se olvidan y se anotan en papel).
- No puede ser la cédula (el usuario) ni contenerla.
- Se escribe dos veces y tienen que coincidir.
- Mensajes en español claro que dicen qué hacer: «La contraseña debe tener al menos 10
  caracteres.», «No puedes usar tu número de cédula como contraseña.», «Las dos contraseñas no
  coinciden. Escríbelas de nuevo.»
- «No puede ser la genérica ni la anterior» **Documenta no lo puede comprobar**, porque no conoce
  ninguna de las dos. Solo lo haría Authentik, si su propia política se aplica a este cambio
  (PA-04).
- Si Authentik rechaza la contraseña por su propia política, se muestra el motivo **en español y
  sin detalles técnicos**, por ejemplo: «Tu cuenta del Comité no aceptó esa contraseña porque ya
  la usaste antes. Escribe otra.» Si el motivo no es uno de los conocidos: «Tu cuenta del Comité
  no aceptó esa contraseña. Prueba con otra más larga.» **Nunca** se muestra la respuesta de
  Authentik tal cual.
- **Límite de intentos:** tras 5 intentos fallidos en 15 minutos (por reglas, por rechazo de
  Authentik o por la comprobación de identidad), el siguiente recibe «Demasiados intentos. Espera
  unos minutos y vuelve a intentarlo.» y no se envía nada a Authentik.

### 5. Si Authentik falla

- Si Authentik rechaza la llave, no encuentra la cuenta, da un error o no responde, **todo queda
  igual**: la contraseña no cambia, la marca de cambio obligatorio sigue, no hay aviso en la
  campana ni entrada de «Cambió su contraseña» en la auditoría.
- La persona ve un mensaje corto y fijo, sin detalles técnicos: «No se pudo cambiar tu contraseña
  en este momento. Tu contraseña sigue siendo la misma. Inténtalo más tarde o avisa a tu
  coordinación.»
- **Excepción (v1.1):** si el envío del cambio salió pero Authentik no respondió, no se sabe si la
  contraseña cambió. La persona ve: «No recibimos respuesta de Authentik y no sabemos si tu
  contraseña cambió. Prueba entrar con la nueva; si no funciona, sigue con la anterior.» Queda en
  la auditoría «Intentó cambiar su contraseña y Authentik no confirmó el cambio»; la marca sigue y
  no hay aviso de «se cambió». No cuenta para el límite de intentos.
- El registro del servidor guarda solo la causa corta (el estado de la respuesta o «sin
  respuesta»), como el botón «Sincronizar con Authentik» de DOC-22. **Nunca** la llave, la
  contraseña ni el cuerpo de la respuesta.

### 6. Restablecer una contraseña olvidada

- **Quién lo pide:** la persona a su coordinación; Coordinación (de su componente),
  Administración o el superadministrador lo piden al administrador de Authentik.
- **Quién lo hace:** el administrador de Authentik (hoy Edwar), con **«Crear enlace de
  recuperación»** sobre la cuenta de la persona, o poniéndole una genérica. La genérica la pone
  **Edwar en Authentik**, **distinta para cada tanda** de altas o restablecimientos y siempre con
  la marca de cambio obligatorio (PA-02). Documenta no tiene botón para restablecer en esta
  versión (PA-05, C-01).
- **Cómo le llega a la persona:** se le entrega **el enlace o la genérica en persona**, impresa,
  o por mensaje a su propio celular. Nunca en grupos de WhatsApp, correos con copia ni
  carteleras. El enlace sirve **una sola vez** y vence (PA-06).
- Si se le pone una genérica, se marca en Documenta con «Pedir cambio de contraseña» (punto 3).
  Una genérica sin la marca no se permite.
- En la pantalla de ingreso de Documenta, bajo el botón de Authentik: «¿Es tu primera vez o no
  recuerdas tu contraseña? Pídele a tu coordinación que te ayude a ponerla.» Documenta no envía
  correos de recuperación (fuera de alcance, `project.md`).

### 7. La llave de cambio de contraseña y su riesgo

**La llave.** Edwar crea en Authentik:

- una cuenta de servicio **`documenta-cambio-contrasena`**, solo para esto, y una por llave
  (v1.2): `documenta-cambio-contrasena-pruebas` y `documenta-cambio-contrasena-prod`;
- un rol con **solo dos permisos**: cambiar la contraseña de una cuenta y ver cuentas (el
  segundo, para confirmar que la cuenta es de la persona antes de cambiar);
- **dos llaves** (tokens): **una para Local y Pruebas**, y **otra distinta para Producción**
  (decisión de Edwar, 2026-12-07). Van **sin vencimiento** en Authentik y se renuevan a mano una
  vez al año, con la fecha anotada (v1.2; ver «Decisiones»).

**Ojo con el alcance de la separación.** Authentik es uno solo para todos los entornos (los
entornos solo se distinguen por su grupo, DOC-22, `docs/AUTHENTIK.md`), y las cuentas de las
personas son las mismas. Por eso separar las llaves **no limita lo que puede hacer cada una**:
la de Local y Pruebas también puede cambiar la contraseña de cualquier cuenta real. Lo que sí da
es que cada llave **se revoca por separado**: si se filtra la de Local y Pruebas, se revoca sin
tocar Producción.

La llave vive solo en la configuración del servidor (`AUTHENTIK_PASSWORD_TOKEN`). Sin ella, la
opción no se ofrece (punto 2). La llave que ya existe para dar acceso y sincronizar el grupo
(`AUTHENTIK_API_TOKEN`) **no cambia de función** y **no** sirve para contraseñas: si alguna de
las llaves viejas tiene ese permiso, se le quita (PA-09).

**Riesgo aceptado por Edwar.** Authentik no permite limitar la llave a «la contraseña propia»:
con ella se puede cambiar la contraseña de **cualquier cuenta de cualquier app del Comité**
(MedTech incluida) y entrar como esa persona. Edwar acepta este riesgo el 7 de diciembre, con
estas mitigaciones, que son obligatorias:

| Mitigación | Qué significa |
|---|---|
| Permiso único | La cuenta de servicio solo puede cambiar contraseñas y ver cuentas: no crea, no borra, no mueve grupos, no genera enlaces de recuperación |
| Renovación anual a mano (v1.2) | La llave no vence en Authentik; se cambia por una nueva cada año, en la fecha anotada. **Una filtrada sigue sirviendo hasta que alguien la revoque:** se revoca apenas se sepa |
| Llave aparte para Producción | Una para Local y Pruebas, otra para Producción: cada una se revoca sin tocar la otra. No limita su alcance (ver «Ojo con el alcance de la separación») |
| Solo en el servidor | Nunca llega al navegador, a las pantallas, a los Excel ni al repositorio |
| Nunca en registros ni errores | No aparece en el registro del servidor, en la auditoría, en los mensajes de error ni en las notificaciones |
| Solo la propia cuenta | Documenta solo la usa sobre la cuenta ligada a quien tiene la sesión (punto 1), tras confirmar que es la suya (punto 2) |
| Límite de intentos | 5 intentos fallidos en 15 minutos por persona (punto 4) |
| Auditoría | Cada cambio queda en la auditoría de Documenta, sin la contraseña; Authentik además deja su propio evento |
| Aviso por la campana | La persona recibe un aviso cada vez que su contraseña cambia desde Documenta (punto 2) |

Si la llave se filtra: Edwar la revoca en Authentik y crea otra; Documenta deja de ofrecer el
cambio en cuanto la llave deja de funcionar (punto 5), sin afectar el ingreso.

### 8. Seguridad del cambio dentro de Documenta

Documenta no tiene API pública (constitución, «Stack aprobado»): el cambio es un formulario de
«Mi perfil». Tanto el de las personas (puntos 2 y 3) como el de emergencia del superadministrador
(punto 9) deben:

- exigir sesión iniciada; sin ella lleva al ingreso;
- exigir la protección contra envíos falsificados de las demás pantallas (un envío desde otro
  sitio se rechaza con «La página venció. Vuelve a cargarla.»);
- cambiar **solo la contraseña de quien tiene la sesión**: no reciben a quién cambiar, y si el
  envío trae el identificador de otra cuenta (de Documenta o de Authentik) se ignora;
- tener el límite de intentos;
- no devolver nunca la contraseña ni la llave en la respuesta.

### 9. El formulario propio y el superadministrador

- El formulario de ingreso propio **sigue solo para el superadministrador**, como entrada de
  emergencia (RN-03). A las demás personas les sigue diciendo «Las credenciales no coinciden con
  nuestros registros.», sin revelar quién es superadministrador. Esta spec no lo cambia.
- La contraseña de emergencia sigue viviendo **solo en Documenta** (no es la de Authentik). Su
  cambio, en «Mi perfil», se endurece:
  - pide la contraseña actual, la nueva y su confirmación;
  - mínimo **12 caracteres** (es la llave de toda la plataforma);
  - no puede ser igual a la actual;
  - **límite de intentos**: tras 5 intentos fallidos en 15 minutos, «Demasiados intentos. Espera
    unos minutos y vuelve a intentarlo.»;
  - al lograrlo: «Tu contraseña de emergencia quedó cambiada.», y se cierran las demás sesiones
    abiertas de esa cuenta (la actual sigue, PA-07);
  - queda en la auditoría «Cambió su contraseña de emergencia», con quién, cuándo, IP y
    navegador, **sin la contraseña ni nada derivado de ella**.
- Si el superadministrador también tiene cuenta de Authentik ligada, ve además «Cambiar mi
  contraseña» (punto 2) para la de Authentik. Son dos secciones separadas y con nombres
  distintos, para que no se confundan.

### 10. Qué no cambia

- El ingreso sigue con Authentik, sin Google ni otras cuentas externas.
- Dar acceso, editar, desactivar, reactivar y «Sincronizar con Authentik» siguen creando la
  cuenta **sin contraseña** o moviendo el grupo (DOC-22), con su llave de siempre. **Ninguno**
  envía contraseñas a Authentik: la única contraseña que viaja es la que la propia persona
  escribe en «Cambiar mi contraseña».
- La primera vez se liga por la cédula y después por el `sub` (DOC-22).

## Preguntas abiertas

Todas resueltas por Edwar el 2026-12-07 con su propuesta (D-35), con las precisiones que dice la
columna «Estado». PA-09 se resuelve con la propuesta, pero su verificación sigue siendo
**condición antes de Producción**.

| PA | Pregunta | Propuesta | Estado |
|---|---|---|---|
| ~~PA-01~~ | ~~¿Camino (a) o (b)?~~ | **Decidida: (a)**, Edwar 2026-12-07. Ver «Decisiones» | **Resuelta** |
| PA-02 | La reunión habla de una «contraseña inicial genérica», pero RN-03 y `docs/AUTHENTIK.md` dicen que la cuenta se crea **sin contraseña** y se entrega un enlace de recuperación. ¿Hoy se está poniendo de verdad una genérica? ¿Quién la pone, en qué app y es la misma para todos? | Que la genérica, si se usa, sea **distinta por cada tanda de altas** y siempre con la marca de cambio obligatorio (PA-10). El enlace de recuperación sigue siendo la forma preferida | **Resuelta** con la propuesta. Precisión: la genérica **la pone Edwar en Authentik**, siempre con cambio obligatorio y distinta por tanda (punto 6) |
| PA-03 | El cambio obligatorio solo obliga en Documenta: en MedTech la genérica sigue sirviendo hasta que la persona la cambie. ¿Basta? | Sí para esta versión. Si se quiere que obligue en todas las apps, Edwar puede activar además el cambio obligatorio en el ingreso de Authentik, coordinado con MedTech (C-06) | **Resuelta** con la propuesta |
| PA-04 | Valores: largo mínimo, intentos y espera. ¿La política de contraseñas de Authentik (historial, «no la anterior») se aplica también a un cambio hecho por la API? | Personas: mínimo 10, sin la cédula, 5 intentos en 15 minutos. Superadministrador: mínimo 12, 5 intentos en 15 minutos. Edwar verifica en Pruebas si Authentik aplica su política a este cambio; si no, «no la genérica ni la anterior» queda sin comprobar y pasa a C-07 | **Resuelta** con la propuesta. Verificado en Pruebas (2026-12-29): Authentik acepta repetir la misma contraseña por la API, así que pasa a C-07 |
| PA-05 | ¿Puede Administración o el superadministrador restablecer la contraseña **desde Documenta** (botón «Generar enlace de recuperación» o «Poner contraseña temporal»)? | **No en esta versión.** Usaría la misma clase de poder sobre cuentas ajenas que se acepta aquí solo para la propia. Lo hace el administrador de Authentik. Ver C-01 | **Resuelta** con la propuesta |
| PA-06 | ¿Cuánto dura el enlace de recuperación? | 48 horas: alcanza si se entrega un viernes en campo. Un solo uso | **Resuelta** con la propuesta |
| PA-07 | ¿Cerrar las demás sesiones del superadministrador al cambiar su contraseña de emergencia? | Sí, la actual sigue | **Resuelta** con la propuesta |
| PA-08 | ~~¿Basta con los eventos de Authentik como rastro del cambio de las personas?~~ | **Ya no aplica:** con (a) el cambio ocurre en Documenta y queda en su auditoría (punto 2), además del evento de Authentik | — |
| PA-09 | Hay dos llaves de aprovisionamiento: la de `repository-sync` (la que DOC-22 pone en `AUTHENTIK_API_TOKEN`) y la vieja `documenta-api-token`, con permisos más amplios, que DOC-22 manda retirar. La decisión del 7 de diciembre las nombra como si fueran la misma. ¿Cuál está hoy en `AUTHENTIK_API_TOKEN` en cada entorno? | La que quede para sincronizar el grupo **pierde el permiso de cambiar contraseñas** antes de publicar; la otra se retira como dice DOC-22. Verificar también que la versión de Authentik instalada acepte llaves con vencimiento y pantallas de ingreso en español | **Resuelta** con la propuesta. **Sigue siendo condición antes de Producción:** Edwar la verifica (CA-26) antes de fusionar a `main` |
| PA-10 | ¿Quién pone la marca «debe cambiar la contraseña»? ¿Qué pasa con las personas que ya tienen acceso hoy? | Documenta la pone sola al **crear** una cuenta en Authentik; Coordinación en adelante, con «Pedir cambio de contraseña», cuando se entrega una genérica. Las cuentas que ya existían en Authentik no se marcan. Para las personas actuales: Edwar decide en la puesta en marcha a quiénes marcar (por ejemplo, las que nunca han cambiado la genérica, si Authentik lo sabe) | **Resuelta** con la propuesta. Precisión de Edwar: **las personas que ya tienen acceso hoy no quedan marcadas**; la marca se pone sola al crear una cuenta en Authentik y, en adelante, la pone Coordinación con «Pedir cambio de contraseña» (punto 3) |
| PA-11 | Documenta no conoce la contraseña actual. ¿Cómo se comprueba que es la persona antes de cambiarla? | **(i) Ingreso reciente en Authentik (recomendado):** si la persona no escribió su contraseña en Authentik en los últimos 10 minutos, Documenta le pide a Authentik que se la vuelva a pedir y la trae de vuelta al formulario. Lo hace Authentik, con su propio límite de intentos, y la contraseña actual nunca pasa por Documenta. Edwar verifica en Pruebas que Authentik obligue a escribirla de nuevo aunque haya sesión abierta allá. **(ii) Validar la actual contra Authentik:** Documenta pediría la actual y la probaría con Authentik; Authentik no ofrece «comprobar contraseña» a una llave de administración, habría que simular un ingreso completo, y la contraseña actual pasaría por Documenta. **(iii) Basta la sesión abierta:** la más débil; quien encuentre una sesión abierta podría cambiarla. | **Resuelta: (i)**, reautenticación reciente en Authentik, 10 minutos (punto 2) |

## Criterios de aceptación

Las pruebas automáticas simulan Authentik (`Http::fake`): ninguna llama al Authentik real. Los
que dicen «verificación en Pruebas» se comprueban en el servidor de pruebas contra Authentik,
con un guion en `docs/AUTHENTIK.md`, porque ocurren fuera de Documenta.

**Cambio de contraseña de las personas**

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | Con la llave de cambio configurada y la cuenta ligada, «Mi perfil» muestra la sección «Contraseña» con «Cambiar mi contraseña» | Por construir (`test_ca01_…`) |
| CA-02 | Sin la llave de cambio configurada, «Mi perfil» muestra «El cambio de contraseña no está disponible en este servidor…» y ningún botón ni campo; un envío directo del formulario se rechaza y no se hace ninguna llamada a Authentik | Por construir (`test_ca02_…`, `Http::fake` + `assertNothingSent`) |
| CA-03 | Una persona sin cuenta de Authentik ligada ve «Tu cuenta todavía no está ligada…»; un envío directo se rechaza sin llamar a Authentik | Por construir (`test_ca03_…`) |
| CA-04 | Un cambio válido hace exactamente una llamada de cambio de contraseña a Authentik, sobre la cuenta ligada a quien tiene la sesión, con la llave de cambio (no con la de aprovisionamiento); muestra «Tu contraseña quedó cambiada…», deja el aviso en la campana de la persona y la entrada «Cambió su contraseña» en la auditoría con IP y navegador | Por construir (`test_ca04_…`, `Http::fake` + `assertSent`) |
| CA-05 | Un envío que trae el identificador de otra persona (de Documenta o de Authentik), en cualquier campo, cambia solo la cuenta de quien tiene la sesión; sobre la otra cuenta no se envía nada | Por construir (`test_ca05_…`) |
| CA-06 | Si Authentik dice que la cuenta ligada tiene un usuario distinto de la cédula de la persona, no se envía el cambio y se muestra «No pudimos confirmar tu cuenta del Comité…» | Por construir (`test_ca06_…`) |
| CA-07 | Se rechazan con su mensaje, sin llamar a Authentik: menos de 10 caracteres, una que contiene la cédula y una confirmación distinta | Por construir (`test_ca07_…`, `assertNothingSent`) |
| CA-08 | Si Authentik rechaza la contraseña por su política, se muestra un motivo en español de la lista conocida o el genérico «…no aceptó esa contraseña…», nunca el texto de la respuesta; todo queda igual como en CA-09 | Por construir (`test_ca08_…`) |
| CA-09 | Si Authentik responde llave rechazada, cuenta no encontrada, error del servidor o no responde: la persona ve «No se pudo cambiar tu contraseña en este momento…», no hay aviso en la campana ni «Cambió su contraseña» en la auditoría, y la marca de cambio obligatorio sigue | Por construir (`test_ca09_…`, `Http::fake` con 401, 403, 404, 500 y sin conexión) |
| CA-10 | En ningún caso (éxito, rechazo, error, sin conexión) la llave de cambio ni la contraseña nueva aparecen en la respuesta al navegador, en los mensajes de la sesión, en el registro del servidor, en la auditoría ni en la notificación; el registro guarda solo la causa corta | Por construir (`test_ca10_…`, `Log::spy` y revisión de la respuesta y la auditoría) |
| CA-11 | Tras 5 intentos fallidos en 15 minutos, el sexto (aunque sea válido) recibe «Demasiados intentos…» y no se envía nada a Authentik | Por construir (`test_ca11_…`) |
| CA-12 | Si la persona no escribió su contraseña en Authentik en los últimos 10 minutos, abrir el formulario o enviarlo no llama al cambio de contraseña de Authentik y la lleva a Authentik a escribirla de nuevo, con regreso al formulario; con un ingreso de hace 10 minutos o menos, el cambio se envía | Por construir (`test_ca12_…`) |
| CA-13 | El envío sin sesión lleva al ingreso; sin la protección contra envíos falsificados se rechaza; en ninguno se llama a Authentik | Por construir (`test_ca13_…`) |

**Cambio obligatorio**

| CA | Criterio | Prueba |
|---|---|---|
| CA-14 | Una persona con la marca que abre cualquier pantalla de Documenta llega a «Antes de seguir, ponte una contraseña propia…»; puede cerrar sesión; tras un cambio exitoso la marca se quita y entra a las demás pantallas; si Authentik falla, la marca sigue | Por construir (`test_ca14_…`) |
| CA-15 | Con la marca pero sin llave de cambio o sin cuenta ligada, la persona no queda bloqueada: entra y ve el aviso «Tu contraseña es temporal y todavía no puedes cambiarla desde aquí…» | Por construir (`test_ca15_…`) |
| CA-16 | Dar acceso, o «Sincronizar con Authentik», a alguien que no existe en Authentik crea la cuenta y deja la marca; a alguien que ya existía, no. Las personas que ya tenían acceso antes de esta versión quedan sin la marca. «Pedir cambio de contraseña» la pone, solo para quien puede editar a esa persona, pide confirmar y deja auditoría; no envía nada a Authentik | Por construir (`test_ca16_…`) |

**Aprovisionamiento, ingreso y superadministrador**

| CA | Criterio | Prueba |
|---|---|---|
| CA-17 | Crear, editar, desactivar, reactivar y «Sincronizar con Authentik» no envían ninguna contraseña a Authentik, no llaman a su cambio de contraseña ni a sus enlaces de recuperación, y no usan la llave de cambio | Por construir (`test_ca17_…`, `Http::fake` + `assertNotSent`) |
| CA-18 | La pantalla de ingreso muestra «¿Es tu primera vez o no recuerdas tu contraseña? Pídele a tu coordinación que te ayude a ponerla.» | Por construir (`test_ca18_…`) |
| CA-19 | Una persona que no es superadministradora que envía el formulario de contraseña de emergencia recibe «No tienes permiso» y su contraseña local no cambia | Por construir (`test_ca19_…`) |
| CA-20 | Superadministrador: se rechaza con su mensaje una contraseña de emergencia de menos de 12 caracteres, una que no coincide con la confirmación, una igual a la actual y una actual incorrecta; en todos los casos sigue igual | Por construir (`test_ca20_…`) |
| CA-21 | Superadministrador: tras 5 intentos fallidos en 15 minutos, el sexto (aunque sea correcto) recibe «Demasiados intentos…» y la contraseña de emergencia no cambia | Por construir (`test_ca21_…`) |
| CA-22 | Superadministrador: un cambio válido muestra «Tu contraseña de emergencia quedó cambiada.», permite entrar por el formulario con la nueva y no con la anterior, y deja «Cambió su contraseña de emergencia» con IP y navegador; ni la contraseña ni su versión cifrada aparecen en la auditoría ni en el registro; no se llama a Authentik | Por construir (`test_ca22_…`) |
| CA-23 | Superadministrador: tras el cambio de emergencia, otra sesión abierta de su cuenta queda cerrada y la actual sigue | Por construir (`test_ca23_…`) |
| CA-24 | Un superadministrador que envía en el formulario de emergencia el identificador de otra cuenta cambia solo la suya | Por construir (`test_ca24_…`) |

**Verificación en Pruebas (Authentik real)**

| CA | Criterio | Prueba |
|---|---|---|
| CA-25 | La llave de `documenta-cambio-contrasena` puede cambiar una contraseña y ver una cuenta, pero Authentik le rechaza crear cuentas, mover grupos y generar enlaces de recuperación; no vence en Authentik y tiene anotada su fecha de renovación, a un año (v1.2); la de Producción es distinta de la de Local y Pruebas, y revocar una no afecta a la otra | **En parte** (Pruebas, 2026-12-29): el alcance de la llave cumple; falta comprobar que revocar una no afecta a la otra (PWD-12) |
| CA-26 | La llave de aprovisionamiento (`AUTHENTIK_API_TOKEN`) de cada entorno ya no puede cambiar contraseñas y `documenta-api-token` está retirada (PA-09). **Condición antes de Producción** | **En parte** (2026-12-29): en Pruebas y en Producción la llave ya no cambia contraseñas; falta retirar `documenta-api-token`, antes de fusionar a `main` |
| CA-27 | Una contraseña cambiada desde Documenta sirve para entrar a Documenta y a MedTech; la anterior ya no | **Cumple** (Pruebas, 2026-12-29) |
| CA-28 | Pasados 10 minutos desde que la persona escribió su contraseña en Authentik, la comprobación de identidad (PA-11) hace que Authentik la pida de nuevo aunque haya sesión abierta allá | **Cumple** (Pruebas, 2026-12-29) |
| CA-29 | Cada cambio queda también en los eventos de Authentik, sin la contraseña | **Cumple** (Pruebas, 2026-12-29) |
| CA-30 | Un enlace de recuperación sirve una vez: el segundo uso y el uso después de vencido no dejan poner contraseña | **Cumple** (Pruebas, 2026-12-29). **Pendiente** que dure 48 horas (PA-06): hoy dura 30 minutos, por un ajuste general de Authentik que no se cambia hasta después del corte a AWS (lo comunica José, 2026-12-30) |

## Reglas que cambian

**Aplicadas el 2026-12-07** al aprobar esta spec: RN-03 en `domain.md` y DOC-22 v1.5.

**RN-03** (`documentacion/docs/context/domain.md`). Las viñetas sobre la contraseña quedan así:

> - Documenta nunca cambia el nombre, el correo ni el usuario de esa cuenta. **La contraseña
>   solo la cambia a pedido de la propia persona, sobre su propia cuenta y con la sesión
>   abierta, desde «Mi perfil»**, con una llave de servicio exclusiva para eso (DOC-35). Dar
>   acceso, editar, desactivar y sincronizar nunca envían contraseñas;
> - la contraseña la define cada persona: con un enlace de recuperación de un solo uso, o con una
>   contraseña temporal que Documenta obliga a cambiar antes de dejarla entrar; nunca se entrega
>   una contraseña temporal sin esa marca;
> - la contraseña de emergencia del superadministrador vive solo en Documenta, con largo mínimo,
>   límite de intentos y auditoría.

*Origen* agrega DOC-35.

**DOC-22** (`documentacion/specs/authentik-cuentas-compartidas/spec.md`), con una entrada en su
historial que remita a DOC-35:

- Punto 4, «La gestiona Authentik. Documenta no la toca nunca, ni siquiera al crear la cuenta.»
  pasa a: «La gestiona Authentik. Al crear la cuenta, editarla o sincronizarla Documenta no la
  toca. La única excepción es DOC-35: la propia persona la cambia desde "Mi perfil", con una
  llave aparte.»
- **CA-05**, «Ninguna contraseña viaja a Authentik», pasa a: «Ninguna contraseña viaja a
  Authentik al dar acceso, editar, desactivar, reactivar o sincronizar. La única que viaja es la
  que la propia persona pone en "Cambiar mi contraseña" (DOC-35), con la llave de cambio.»
- «Configuración» agrega `AUTHENTIK_PASSWORD_TOKEN` (llave de `documenta-cambio-contrasena`: una
  para Local y Pruebas, otra para Producción) y aclara que `AUTHENTIK_API_TOKEN` no tiene permiso
  de contraseñas.

## Decisiones

- **PA-01 → (a), Edwar 2026-12-07: Documenta cambia la contraseña en Authentik por la API.**
  Edwar administra Authentik y el servidor. Condiciones:
  - llave **nueva y exclusiva**: cuenta de servicio `documenta-cambio-contrasena`, con un rol que
    solo puede cambiar contraseñas y ver cuentas, con vencimiento (1 año); una llave para Local y
    Pruebas y otra distinta para Producción (precisión del 2026-12-07; en la v0.2 decía «distinta
    en cada entorno»). Va en `AUTHENTIK_PASSWORD_TOKEN` (ya agregada a la configuración y al
    ejemplo de `.env`). Sin ella la opción no se ofrece;
  - la llave de aprovisionamiento (`AUTHENTIK_API_TOKEN`) se queda solo con sincronizar el grupo
    y pierde el permiso de contraseñas (PA-09);
  - Documenta solo cambia la contraseña de quien tiene la sesión, por la cuenta de Authentik
    ligada a esa persona en Documenta; nunca la de otra, nunca por un identificador que venga
    del navegador;
  - **riesgo aceptado:** la llave puede cambiar la contraseña de cualquier cuenta, porque
    Authentik no la limita a la propia. Mitigaciones obligatorias en el punto 7.
  - Antes (v0.1) la spec recomendaba (b), llevar a la persona a la pantalla de cambio de
    Authentik, porque la llave no ganaba poder sobre contraseñas ajenas y cumplía RN-03. Edwar
    eligió (a) para que la persona no salga de Documenta.

**Aprobación (Edwar, 2026-12-07, D-35): todas las PA con su propuesta.** Precisiones:

- **PA-10:** las personas que ya tienen acceso hoy **no** quedan marcadas. La marca se pone sola al
  crear una cuenta en Authentik y, en adelante, la pone Coordinación con «Pedir cambio de
  contraseña».
- **PA-02:** la contraseña genérica la pone Edwar en Authentik, siempre con cambio obligatorio y
  distinta por tanda.
- **PA-11:** reautenticación reciente en Authentik (10 minutos).
- **Llaves:** una para Local y Pruebas, y otra distinta para Producción. Las cuentas de servicio,
  con un solo permiso, como está escrito (punto 7).
- **PA-09** sigue siendo condición antes de Producción (CA-26).
- PA-03 a PA-07 con su propuesta; PA-08 no aplica.
- Se aplican RN-03 y DOC-22 (v1.5).

**Llaves sin vencimiento (v1.2).** Fuente: aprobación de Edwar del 2026-12-28, comunicada por José
el 2026-12-29 y confirmada por Edwar a Brandon ese mismo día.

- **Qué cambia:** las dos llaves van sin vencimiento en Authentik, con la renovación anotada a un
  año. Reemplaza el «con vencimiento (1 año)» de PA-01.
- **Por qué:** en Authentik, una llave de API que vence cambia de valor sola. Documenta se quedaría
  con la vieja y nadie podría cambiar su contraseña (R2 del plan). Además, según José, en nuestro
  Authentik una llave de API con vencimiento vuelve a 30 minutos en cada guardado: una «a 1 año»
  no se puede crear.
- **Qué se pierde:** una llave filtrada ya no deja de servir sola. Queda revocarla a mano y
  renovarla cada año. El riesgo aceptado en el punto 7 es el mismo, pero sin ese límite de tiempo.
- **Una cuenta por llave:** cada entorno tiene su cuenta, su rol y su grupo (`-pruebas` y `-prod`),
  con los mismos dos permisos.

## Candidatos para la siguiente versión

| C | Candidato |
|---|---|
| C-01 | Botón «Generar enlace de recuperación» en Administración → Usuarios, con una cuenta de servicio aparte, solo para eso y con su propia llave (PA-05) |
| C-02 | ~~Aviso por la campana cuando cambia la contraseña~~ → entra en esta versión para el cambio desde Documenta (punto 2). Queda pendiente avisar cuando se restablece desde Authentik |
| C-03 | Segundo factor (código en el celular) obligatorio para Administración y el superadministrador |
| C-04 | Que `authentik:revisar` diga qué cuentas siguen con la marca de cambio obligatorio |
| C-05 | Cerrar las demás sesiones de Documenta de una persona cuando cambia su contraseña o se le restablece |
| C-06 | Cambio obligatorio también en el ingreso de Authentik, para que obligue en todas las apps (PA-03) |
| C-07 | Comprobar «no la genérica ni la anterior» si Authentik no lo hace en el cambio por la API (PA-04) |
| C-08 | Avisar a Administración cuando se acerque la fecha de renovar la llave de cambio (no vence sola: hoy la fecha la lleva una persona) |
| C-09 | No poner la llave real de cambio en Local (las pruebas automáticas ya simulan Authentik) y dejarla solo en el servidor de Pruebas, para que no viva en los computadores de desarrollo: como Authentik es uno solo, esa llave puede cambiar contraseñas de cuentas reales (punto 7) |

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.1 | 2026-12-07 | Borrador con el pedido de D-34: comparación de caminos (recomendado b), cambio obligatorio, reglas, restablecimiento, formulario de emergencia y seguridad del cambio |
| 0.2 | 2026-12-07 | Edwar decide PA-01 → (a). Se reescribe para el cambio por la API: llave exclusiva `documenta-cambio-contrasena` con riesgo aceptado y mitigaciones, solo la propia cuenta, cambio obligatorio con marca en Documenta, reglas comprobadas por Documenta, fallos de Authentik, aviso por la campana y auditoría. PA-08 deja de aplicar; nuevas PA-10 (quién marca) y PA-11 (cómo comprobar que es la persona); PA-03 y PA-05 dejan de bloquear. CA renumerados (CA-01 a CA-30). Redactado el cambio de RN-03 y de DOC-22 |
| 1.0 | 2026-12-07 | **Aprobada por Edwar** con las propuestas de todas las PA (D-35). PA-02: la genérica la pone Edwar en Authentik, distinta por tanda y con cambio obligatorio. PA-10: las personas con acceso hoy no quedan marcadas; la marca la pone Documenta al crear la cuenta (también con «Sincronizar») y Coordinación con «Pedir cambio de contraseña». PA-11: reautenticación en Authentik, 10 minutos. Llaves: una para Local y Pruebas y otra para Producción; se aclara que, con un solo Authentik, separarlas permite revocarlas por separado pero no limita su alcance. PA-09 sigue como condición antes de Producción. Ajustados puntos 2, 3, 4, 6 y 7, CA-12, CA-16, CA-25, CA-26 y CA-28; nuevo C-09. Aplicados RN-03 y DOC-22 (v1.5) |
| 1.1 | 2026-12-07 | Edwar, tras QA: si Authentik no responde al envío del cambio, mensaje «no sabemos si cambió» y auditoría «cambio sin confirmar» (punto 5), en vez de afirmar que sigue igual |
| 1.2 | 2026-12-29 | Llaves de cambio **sin vencimiento** en Authentik, con renovación anotada a un año, y una cuenta de servicio por entorno (`-pruebas`, `-prod`). Cambian el punto 7, CA-25 y C-08. Fuente: aprobación de Edwar del 2026-12-28, comunicada por José y confirmada por Edwar a Brandon el 2026-12-29. Se anotan los resultados de PWD-10 en CA-25 a CA-30 y PA-04 |
