# Authentik en Documenta: puesta en marcha por entorno

Cómo se configura Authentik para Documenta con cuentas compartidas entre las apps (DOC-22).
La regla de negocio está en `documentacion/specs/authentik-cuentas-compartidas/spec.md`. La guía
general del Comité está en `c:\laragon\www\MedTech\docs\Authentik_multiplataforma.docx`.

**Authentik decide quién es la persona** (usuario = cédula, contraseña, segundo factor) y si
puede llegar a Documenta, porque está en su grupo. **Documenta decide qué puede hacer adentro**
(dependencia y rol). Los grupos de Authentik no son roles.

## Lo que ya existe (una sola vez para Documenta)

| Qué | Nombre | Cómo quedó |
|---|---|---|
| Cuenta de servicio | `repository-sync` | Tipo «service account». Su contraseña de aplicación no se usa |
| Rol | `Documenta aprovisionamiento` | Solo **Can view User** y **Can add User** (authentik Core). Nada más |
| Grupo de la cuenta | `repository-sync` | Sin padre, sin superusuario, con el rol, y su único miembro es `repository-sync` |
| Superadministrador | `adminDocumenta` | Usuario normal, **no** en «authentik Admins». En Documenta, su «Usuario» es `adminDocumenta` |

El permiso llega así: **rol → grupo `repository-sync` → cuenta `repository-sync`**. Si falta un
eslabón, la API responde 403. Para revisarlo, `GET /api/v3/core/users/me/` con el token dice de
quién es y en qué grupos está.

En Producción la cuenta y el grupo son propios: `repository-sync-prod` (visto con el verificador el
2026-12-29). Falta confirmar en Authentik que su rol tenga solo los dos permisos de la tabla.

## Por entorno (local ✔, pruebas, producción)

| Entorno | Grupo | Token |
|---|---|---|
| Local | `Documenta Local` (`27f178a9-85d4-4068-ab8b-fc77bc4c546c`) | `repository-sync-local` |
| Pruebas | `Documenta Pruebas` | `repository-sync-pruebas` |
| Producción | `Documenta` | `repository-sync-prod` |

1. **Grupo:** Directorio → Grupos → Crear.
   - Sin padre (que no quede «authentik Admins»), sin superusuario y sin roles.
   - **Comprobar en el listado que Padre dice «-».**
   - Copiar el UUID de la URL: lo que va después de `/groups/` y antes del `;`.
2. **Permisos en ese grupo:** Permisos → Role Object Permissions → Assign to new role →
   `Documenta aprovisionamiento` → solo **Can view Group**, **Add user to group** y **Remove
   user from group**.
3. **Superadministrador:** agregar `adminDocumenta` al grupo del entorno.
4. **Token:** Directorio → Tokens → Crear.
   - Usuario `repository-sync`, intención **API**, **sin vencimiento**.
   - Va directo al `.env` del servidor, **nunca** al chat ni al correo.
5. **`.env` del servidor:**
   ```
   AUTHENTIK_API_TOKEN=<token del paso 4>
   AUTHENTIK_GRUPO_ID=<UUID del paso 1>
   ```
   Después, `php artisan config:clear`.
6. **Revisar y meter a la gente actual:**
   ```
   php artisan authentik:revisar                     # solo lee: quién no tiene usuario o cuenta
   php artisan authentik:sincronizar-grupo --simular
   php artisan authentik:sincronizar-grupo
   ```
7. **Cerrar la puerta:** Aplicaciones → la de Documenta de ese entorno → Policy / Group / User
   Bindings → ligar solo el grupo del entorno. Se hace **después** del paso 6, para no dejar a
   nadie afuera.
8. **Comprobar:**
   - entra `adminDocumenta` por «Entrar con la cuenta institucional»;
   - una persona que no está en el grupo no pasa de Authentik.

El código de DOC-22 tiene que estar desplegado **antes** del paso 5. Con el código viejo, el token
nuevo no alcanza para lo que ese código intentaba hacer (cambiar cuentas y contraseñas).

## Operación diaria

- **Persona nueva:** se le da acceso en Documenta, con su cédula y su rol. Documenta crea la
  cuenta en Authentik sin contraseña, o la agrega al grupo si ya existía por otra app. Después,
  en Authentik → Directorio → Usuarios → la persona → **Crear enlace de recuperación** → se le
  entrega la URL, de un solo uso. **Dura 30 minutos** (ver PA-06, abajo): se crea cuando la persona ya puede abrirlo. **La marca de cambio obligatorio la pone Documenta sola** al crear
  la cuenta; no hay que hacer nada más para que la primera vez le pida una contraseña propia.
- **Entregar una contraseña genérica** (la pone Edwar en Authentik, distinta por tanda y con
  cambio obligatorio, y se entrega en persona): a quien ya tenía acceso, Coordinación le pone la marca
  con **Pedir cambio de contraseña** (Administración → Usuarios, en la fila). Así, al entrar, no sigue
  sin ponerse una propia. No llama a Authentik. Nunca se envía una contraseña por el chat o el correo.
- **Cambio de contraseña con la API caída o la llave vencida:** ver «Revocar o perder una llave».
- **Desactivar:** en Documenta, al guardar la ficha. La saca del grupo; su cuenta sigue viva para las otras
  apps. Reactivarla la devuelve al grupo. **No** se pone «Activo: No» dentro de Authentik: eso la
  bloquea en todas las aplicaciones, y es solo para quien sale de la empresa.
- **Usuario mal escrito:** se corrige a mano en Authentik (Directorio → Usuarios → Editar) y en
  Documenta. Quien ya entró sigue entrando, porque lo reconoce el `sub`.
- **Si Authentik falla al dar acceso:** queda en la auditoría y la fila dice «Falta en
  Authentik». Se reintenta con **Sincronizar con Authentik** en la fila (o guardando la ficha).
- **El superadministrador** tiene además el acceso de emergencia (formulario plegado de la
  pantalla de ingreso), con una contraseña que solo vive en Documenta (mínimo 12 caracteres; al cambiarla se cierran sus otras sesiones, lo que exige `SESSION_DRIVER=database`).

## Cambio de contraseña desde Documenta (DOC-35)

Cada persona cambia su contraseña de Authentik desde «Mi perfil». Documenta lo hace por la API,
con una llave propia que solo sirve para eso. La regla de negocio está en
`documentacion/specs/contrasena-personalizada/spec.md`.

### Las cuentas `documenta-cambio-contrasena-…`

| Qué | Cómo debe quedar |
|---|---|
| Cuenta de servicio | Una por llave: `documenta-cambio-contrasena-pruebas` y `documenta-cambio-contrasena-prod`, tipo «service account» |
| Rol | Solo **Reset Password** (`reset_user_password`) y **Can view User**, del modelo User (authentik Core), en Permissions → **Assigned global permissions**. Nada más |
| Grupo | Uno propio por cuenta, como `repository-sync`, con su rol, sin padre y sin superusuario; su único miembro es la cuenta |
| Llave | Directorio → Tokens → Crear, usuario la cuenta de ese entorno, intención **API**, **sin vencimiento** («Expiring» sin marcar) |
| Variable | `AUTHENTIK_PASSWORD_TOKEN` en el `.env` (la lee solo `App\Services\AuthentikContrasena`) |

**Dos llaves** (decisión de Edwar, 2026-12-07): una para Local y Pruebas, otra para Producción.

| Entorno | `AUTHENTIK_PASSWORD_TOKEN` | Renovar |
|---|---|---|
| Local y Pruebas | La misma llave (rol `documenta-cambio-contrasena-pruebas`). Las pruebas automáticas nunca la usan: simulan Authentik. Sin llave, la pantalla dice «El cambio de contraseña no está disponible en este servidor…» | Un año después de crearla |
| Producción | Otra llave, distinta de la de Pruebas (rol `documenta-cambio-contrasena-prod`) | Un año después de crearla |

**Por qué sin vencimiento** (spec v1.2, aprobada por Edwar): en Authentik, una llave de API que vence
cambia de valor sola, y el cambio de contraseña dejaría de funcionar en Documenta. A cambio, **una
llave filtrada sigue sirviendo hasta que alguien la revoque**. Si «Expiring» aparece marcado, no guardar la llave sin avisar antes a José.

La llave va directo al `.env` del servidor, **nunca** al chat, al correo ni a un documento. Después,
`php artisan config:clear`; en los servidores, como `www-data`:
`runuser -u www-data -- php artisan config:clear`. Con un solo Authentik, la llave puede cambiar la
contraseña de cualquier cuenta de cualquier app (riesgo aceptado en la spec): por eso solo vive en los
servidores y se renueva cada año. Separar la de Producción permite revocar la de Local y Pruebas sin
afectarla.

**Llave de aprovisionamiento aparte:** `AUTHENTIK_API_TOKEN` (`repository-sync`) no puede cambiar
contraseñas y la de cambio no puede crear cuentas, mover grupos ni generar enlaces de recuperación.

### Renovar una llave (una vez al año)

1. Crear la llave nueva sin vencimiento (misma cuenta, intención API).
2. Ponerla en `AUTHENTIK_PASSWORD_TOKEN` del servidor y correr `php artisan config:clear`.
3. Probar un cambio con una cuenta de prueba.
4. Borrar la llave vieja en Directorio → Tokens.

Anotar la fecha de la próxima renovación en un recordatorio propio: Documenta todavía no avisa
(candidato C-08).

### Revocar o perder una llave (R2)

Una llave filtrada se revoca apenas se sepa: no deja de servir sola. Con la llave revocada (o
vencida, si alguien le puso vencimiento), cada intento de cambio falla, y **quien tiene el cambio
obligatorio queda atrapado** en la pantalla de cambio. Para evitarlo:

1. Revocar la llave en Authentik (Directorio → Tokens).
2. **Vaciar `AUTHENTIK_PASSWORD_TOKEN`** en el `.env` y correr `php artisan config:clear`. Sin llave,
   la opción deja de ofrecerse y quien tiene la marca entra con el aviso de contraseña temporal.
3. Poner la llave nueva cuando exista (ver «Renovar»).

### Verificación en Pruebas (PWD-10)

Con la llave de Pruebas en el `.env` del servidor de pruebas y una **cuenta de prueba** de Authentik
(no la de una persona real). Los criterios están en la spec (CA-25 a CA-30).

1. **Alcance de la llave (CA-25).** Con la llave: `GET /api/v3/core/users/{pk}/` y
   `POST /api/v3/core/users/{pk}/set_password/` funcionan; crear una cuenta (`POST /api/v3/core/users/`),
   `groups/{id}/add_user/` y `users/{pk}/recovery/` responden 403. La llave está
   sin vencimiento y con su fecha de renovación anotada; la de Producción es otra; revocar la de
   Pruebas no afecta a la de Producción (`GET users/me/` con cada una).
2. **Llave de aprovisionamiento (CA-26, PA-09).** Con `AUTHENTIK_API_TOKEN` de Pruebas,
   `set_password` responde 403, y `documenta-api-token` ya no existe en Directorio → Tokens.
3. **Cambio y uso (CA-27).** Cambiar la contraseña desde Documenta; entrar a Documenta y a MedTech
   con la nueva; la anterior ya no sirve.
4. **Reautenticación (CA-28).** Entrar, esperar 11 minutos con la sesión de Authentik abierta y pulsar
   «Cambiar mi contraseña»: Authentik pide la contraseña (no pasa derecho) y vuelve al formulario.
   Revisar que el `id_token` trae `auth_time`.
5. **Evento (CA-29).** Authentik → Eventos: hay un evento de cambio de contraseña, sin la contraseña.
6. **Recuperación (CA-30).** Crear un enlace de recuperación y usarlo; el segundo uso falla; uno
   vencido falla. Comprobar que dura 48 horas.
7. **Repetir contraseña (PA-04).** Poner la misma contraseña dos veces seguidas. Si Authentik la
   rechaza (400), anotar el cuerpo para la tabla `MOTIVOS` de `AuthentikContrasena`; si la acepta,
   queda como candidato C-07.
8. **Recorrido en el navegador:** cambio voluntario, cambio obligatorio (dar acceso a una cédula nueva
   y entrar con la genérica), «Pedir cambio de contraseña», aviso en la campana, Auditoría y
   contraseña de emergencia; en claro, oscuro y celular.

**Resultados** (recorrido de Brandon en Pruebas con una cuenta de prueba, 2026-12-29). Lo que dice
«Pendiente» o «Por confirmar» **no** está cumplido.

| Punto | Resultado |
|---|---|
| PA-04: ¿Authentik rechaza repetir la contraseña por la API? | **No la rechaza** (2026-12-29): acepta la misma contraseña (204). La tabla `MOTIVOS` no cambia y queda como candidato C-07 |
| R4: ¿el `id_token` trae `auth_time`? ¿`prompt=login` obliga a escribir la contraseña? | **Sí a las dos** (2026-12-29). Pidió la contraseña y volvió al formulario, y Documenta solo vuelve ahí si llega un `auth_time` reciente |
| Permiso exacto de `set_password` y versión de Authentik (R7) | **Authentik 2024.8.3** (2026-12-29). Pide `authentik_core.reset_user_password`, que en pantalla se llama «Reset Password», según el código de esa versión. Al actualizar Authentik se repite esta verificación |
| CA-25: alcance de la llave de cambio | **En parte** (2026-12-29): el alcance cumple (ver la tabla del verificador). Que revocar la de Pruebas no afecte a la de Producción se comprueba cuando exista la de Producción (PWD-12) |
| CA-26: la llave de aprovisionamiento no cambia contraseñas | **En parte** (2026-12-29): en Pruebas y en Producción, `set_password` responde 403, y ninguno de los dos usa la llave vieja. Falta retirarla: `documenta-api-token` seguía viva el 2026-12-28; se retira en PWD-12. El 2026-12-29, en el grupo `documenta-api` solo se ve `adminDocumenta`, y el computador de Brandon no usa ninguna llave. El de José todavía la usaba el 2026-12-30: lo pasa a `repository-sync-local` antes de borrarla. Falta el resultado del de Edwar |
| CA-27: la contraseña nueva sirve en Documenta y en MedTech; la anterior, no | **Cumple** (2026-12-29) |
| CA-28: pasados 10 minutos, Authentik la pide de nuevo | **Cumple** (2026-12-29), a los 11 minutos y con la sesión abierta |
| CA-29: el cambio queda en los eventos de Authentik, sin la contraseña | **Cumple** (2026-12-29). También llegó el aviso a la campana y quedó en la Auditoría |
| CA-30: el enlace de recuperación sirve una sola vez | **Cumple** (2026-12-29): el primer uso funcionó, el segundo lo negó y uno vencido también. Queda pendiente la duración (fila siguiente) |
| PA-06: el enlace dura 48 horas | **Pendiente**: hoy dura 30 minutos (2026-12-29). En 2024.8.3 la duración no se elige al crearlo: es la de «Default token duration» (Sistema → Configuración), igual para todas las aplicaciones. Ese ajuste general no se cambia hasta después del corte a AWS (lo comunica José, 2026-12-30). Mientras tanto, el enlace se entrega en el momento |
| Recorrido en el navegador (punto 8) | **En parte** (2026-12-29): cambio voluntario, obligatorio y «Pedir cambio de contraseña», en claro, oscuro y celular ✔. **Pendiente** la contraseña de emergencia: la tiene que escribir Edwar |

**Lo que imprima el verificador** (`verificar-llaves.php`, lo corre José en cada servidor; no está en el
repositorio y no se borra). Se anota el resultado de cada línea, **sin llaves, huellas, cédulas ni nombres**. En
Producción se corre sin cambiar contraseñas, salvo una sola vez, completo y con la cuenta de prueba, para
comprobar que la llave sirve (lo autoriza José, con las decisiones que Edwar le dejó; lo comunica José,
2026-12-30).

| Comprobación | Pruebas | Producción |
|---|---|---|
| Fecha y versión de Authentik (la versión se mira en Authentik) | 2026-12-29 · 2024.8.3 | 2026-12-29 (con la llave puesta, sin `--pruebas`) · 2024.8.3 |
| `AUTHENTIK_API_TOKEN` es de `repository-sync` y no de `documenta-api-token` | OK: cuenta y grupo `repository-sync`, sin superusuario | OK: cuenta y grupo `repository-sync-prod`, sin superusuario |
| `AUTHENTIK_PASSWORD_TOKEN` es de la cuenta de cambio de ese entorno | OK: cuenta y grupo `documenta-cambio-contrasena-pruebas`, sin superusuario | OK: cuenta `documenta-cambio-contrasena-prod`, sin superusuario y distinta de la de Pruebas |
| CA-26: con la llave de aprovisionamiento, `set_password` da 403 | OK: 403 | OK: 403. La primera vez no se pudo comprobar porque al rol de la llave de cambio le faltaban permisos; se corrigió ese día en Authentik |
| CA-25: ver la cuenta y cambiar la contraseña funcionan | OK: 200 y 204 | Pendiente |
| CA-25: crear cuentas, agregar a un grupo y generar enlaces dan 403 | OK: 403 en las tres | Pendiente |
| PA-04: repetir la misma contraseña | La acepta (204): candidato C-07 | Pendiente |
| Fallas y por revisar (última línea) | Fallas: 0. Por revisar: 0 | Fallas: 0. Por revisar: 0 (con el rol corregido) |

### Condición antes de Producción (PA-09, PWD-12)

**No se fusiona a `main` sin esto:**

- con `AUTHENTIK_API_TOKEN` de Producción, `set_password` responde 403;
- `documenta-api-token` está borrada, con su grupo y su rol (ver «Al final…», abajo);
- la llave de cambio de Producción está en el `.env` de producción y es distinta de la de Pruebas;
- se corrió `php artisan config:clear`.

## Pendiente: una aplicación por entorno

Hoy hay una sola aplicación, «Documenta», **sin bindings**: cualquier cuenta de Authentik llega a
la pantalla de Documenta, y Documenta la rechaza si no tiene cuenta local activa. Antes de ligar
un grupo hay que revisar las Redirect URIs de su proveedor:

- si la aplicación sirve a varios entornos, se crea una por entorno («Documenta Local»,
  «Documenta Pruebas», «Documenta»), cada una con su proveedor, y se cambian `AUTHENTIK_CLIENT_ID`
  y `AUTHENTIK_CLIENT_SECRET` en el `.env` de cada entorno;
- después, cada una se liga solo a su grupo (paso 7).

## Al final, cuando los tres entornos usen `repository-sync`

Retirar lo viejo:

1. sacar a `adminDocumenta` del grupo `documenta-api`;
2. borrar el token `documenta-api-token`;
3. retirar el grupo `documenta-api` y el rol `documenta-api-role`;
4. vaciar o retirar el grupo general que se usaba antes.
