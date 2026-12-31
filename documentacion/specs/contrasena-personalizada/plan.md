# Plan: Contraseña personalizada (DOC-35)

> **Estado: Aprobado por Edwar (2026-12-07)** con las respuestas por defecto de P-01 a P-04; P-04
> ajustado: una llave para Local y Pruebas, de vencimiento corto, y otra para Producción.
> **Desde la spec v1.2 (2026-12-29) las dos van sin vencimiento**, con renovación anotada a un año.
> Lo construye Edwar en `eduDev`.
>
> **Avance (2026-12-11): construido** (PWD-02 a PWD-09) y documentado (PWD-11). Falta PWD-10 (verificación en Pruebas) y PWD-12 (PA-09 antes de Producción).

| | |
|---|---|
| Spec | [spec.md](spec.md) **v1.0, aprobada** (Edwar, 2026-12-07, D-35). Tareas: [tasks.md](tasks.md) |
| Dueño de Producto | Edwar (aprueba la spec y este plan) |
| Redactó | Claude (arquitecto), 2026-12-07 |
| Base | DOC-22 construida: `AuthentikProvisioner`, `AuthentikController` (OIDC con Socialite), `SesionController` (emergencia), `PerfilController`, `Livewire\Usuarios`, `authentik:sincronizar-grupo`. `config/services.php` ya tiene `services.authentik.password_token` (`AUTHENTIK_PASSWORD_TOKEN`) |
| Bloquea Producción, no el desarrollo | **PA-09 / CA-26** (llaves viejas sin permiso de contraseñas) y la verificación en Pruebas (CA-25, CA-27 a CA-30) |

## La idea en una línea

Un servicio nuevo, **`App\Services\AuthentikContrasena`**, es el **único** lugar del código que lee
`password_token`: confirma la cuenta (`GET users/{pk}/`) y cambia la contraseña
(`POST users/{pk}/set_password/`). Lo llama un controlador nuevo, **`Auth\ContrasenaController`**,
que solo trabaja sobre `auth()->user()`, valida las reglas, cuenta los fallos con `RateLimiter`,
exige un ingreso reciente en Authentik (el `auth_time` del `id_token`, o un viaje a Authentik con
`prompt=login`) y, al lograrlo, quita la marca, audita y avisa por la campana. La marca es una
columna booleana en `users`; un middleware la hace cumplir en todas las rutas con sesión.

## Supuesto de entornos (nota de Edwar, por confirmar; no bloquea)

| Entorno | `AUTHENTIK_PASSWORD_TOKEN` |
|---|---|
| Local | **Vacía.** Las pruebas automáticas simulan Authentik (`Http::fake`); en el navegador se ve «El cambio de contraseña no está disponible en este servidor…» (CA-02) |
| Pruebas | Llave de `documenta-cambio-contrasena-pruebas`, sin vencimiento (spec v1.2) |
| Producción | Llave de `documenta-cambio-contrasena-prod`, sin vencimiento (spec v1.2) |

Dejar Local vacía es más estricto que la spec §7 («una para Local y Pruebas») y adelanta C-09. El código
no cambia: sin llave la opción no se ofrece. Si Edwar lo confirma, se ajusta el texto de §7 y de
CA-25 en la spec (PWD-11).

## Decisiones

### D1. Marca de cambio obligatorio (migración `2026_12_07_000001_debe_cambiar_password_en_users.php`)

- `users.debe_cambiar_password` boolean, `default(false)`, no nulo. Reversible. **Las cuentas que
  ya existen quedan en `false`** (PA-10: las personas con acceso hoy no quedan marcadas). Sin
  rellenar datos.
- `User`: cast `boolean`. **No va en `$fillable`**: solo se escribe con `forceFill` desde el
  código (D2, D5, D6); ningún formulario la puede poner ni quitar por asignación masiva.
- **Quién la pone:**
  - `AuthentikProvisioner::darAcceso`, en la rama `$pk === null` (cuenta creada por Documenta):
    `forceFill(['authentik_id' => $pk, 'debe_cambiar_password' => true])`. Es el único punto por
    donde pasan dar acceso (`UsuarioController::store/update`), «Sincronizar con Authentik»
    (`Usuarios::sincronizar`) y `authentik:sincronizar-grupo`: una línea cubre los tres. La rama
    «ya existía» no la toca.
  - La acción «Pedir cambio de contraseña» (D6).
- **Quién la quita:** solo un cambio exitoso en `ContrasenaController::update` (D3).

### D2. El servicio `App\Services\AuthentikContrasena`

> **Ajuste de la spec v1.1 (QA de PWD-03 a PWD-05, aprobado por Edwar):** hay un quinto resultado,
> `ResultadoCambio::SinConfirmar`. Si el envío de `set_password` sale y Authentik no responde, no se
> sabe si la contraseña cambió: el mensaje lo dice así, se audita `contrasena.cambio_sin_confirmar`
> (`AccionAuditoria::ContrasenaCambioSinConfirmar`), la marca sigue y no cuenta para el límite. Lo de
> «sigue siendo la misma» de `Fallo` vale solo cuando el envío no salió. Manda la spec.

Separado de `AuthentikProvisioner` a propósito: el aprovisionamiento nunca ve la llave de cambio
y este servicio nunca ve la de aprovisionamiento. Así CA-17 se cumple por construcción (y se
prueba), y la regla 2 del encabezado de `AuthentikProvisioner` («la contraseña no se envía nunca»)
sigue siendo cierta para esa clase.

| Método | Qué hace |
|---|---|
| `motivoNoDisponible(User $u): ?string` | `null` si se puede; si no, el texto fijo: sin `base_url` o sin `password_token` → «El cambio de contraseña no está disponible en este servidor. Comunícate con el administrador.»; sin `authentik_id` → «Tu cuenta todavía no está ligada a tu cuenta del Comité. Comunícate con tu coordinación.» Lo usan la vista de «Mi perfil», el controlador y el middleware (D5) |
| `cambiar(User $u, string $nueva): ResultadoCambio` | 1) `GET /api/v3/core/users/{authentik_id}/`: si `username !== $u->documento` (comparación exacta, como DOC-22) → `identidad`. 2) `POST /api/v3/core/users/{authentik_id}/set_password/` con `{"password": $nueva}` → `ok` con 2xx. Nada más se llama |

`ResultadoCambio`: un enum de respaldo con cuatro casos y su mensaje; nada más.

| Caso | Cuándo | Mensaje a la persona | ¿Cuenta como fallo (límite)? |
|---|---|---|---|
| `Ok` | 2xx en las dos llamadas | «Tu contraseña quedó cambiada. Úsala desde ahora en todas las aplicaciones del Comité.» | — |
| `Identidad` | El `username` no es la cédula | «No pudimos confirmar tu cuenta del Comité. Comunícate con tu coordinación.» | Sí |
| `Rechazada` | `set_password` responde **400** | El motivo conocido (tabla `MOTIVOS` de la clase: patrón del cuerpo → frase en español; arranca con «ya la usaste antes») o «Tu cuenta del Comité no aceptó esa contraseña. Prueba con otra más larga.» **Nunca** el texto de Authentik | Sí |
| `Fallo` | 401, 403, 404, 5xx, o sin respuesta (en cualquiera de las dos llamadas) | «No se pudo cambiar tu contraseña en este momento. Tu contraseña sigue siendo la misma. Inténtalo más tarde o avisa a tu coordinación.» | No (no es culpa de la persona) |

- Cliente HTTP igual al del aprovisionador (`baseUrl`, `withToken(password_token)`, `acceptJson`,
  `asJson`, `connectTimeout(5)`, `timeout(10)`), sin `->throw()`: se mira el estado.
  `ConnectionException` se atrapa.
- **Registro del servidor:** solo `Log::warning('Authentik: no se pudo cambiar la contraseña',
  ['usuario_id' => …, 'causa' => 'HTTP 403' | 'sin respuesta' | 'identidad'])`. **Nunca**
  `report($e)` ni el mensaje de la excepción (el de `RequestException` trae un trozo del cuerpo),
  ni la llave, ni la contraseña (CA-10).
- **Defensa:** si `$nueva` llega vacía, el método no llama a nada (en Authentik, `set_password`
  sin contraseña deja la cuenta sin contraseña usable: ver Riesgos, R1). Las reglas de D3 ya lo
  impiden; esta es la segunda línea.

### D3. Rutas y controlador `Auth\ContrasenaController`

Dentro del grupo con sesión de `routes/web.php` (auth, usuario.activo, dependencia), junto a
«Perfil propio»:

| Método y dirección | Nombre | Qué |
|---|---|---|
| `GET perfil/contrasena` | `perfil.contrasena` | Formulario (voluntario u obligatorio según la marca). Si no está disponible → vuelve a «Mi perfil» con el motivo. Si no hay ingreso reciente (D4) → `perfil.contrasena.verificar` |
| `PUT perfil/contrasena` | `perfil.contrasena.update` | El cambio |
| `GET perfil/contrasena/verificar` | `perfil.contrasena.verificar` | Va a Authentik a escribir la contraseña de nuevo (D4) |

**`update`, en este orden** (cada rechazo sale antes de llamar a Authentik):

1. `motivoNoDisponible($usuario)` → si hay motivo, `back()->withErrors(['password' => motivo])`.
   Sin llamada (CA-02, CA-03).
2. `RateLimiter::tooManyAttempts("contrasena:{$usuario->id}", 5)` → «Demasiados intentos. Espera
   unos minutos y vuelve a intentarlo.» (CA-11).
3. Ingreso reciente (D4); si no → redirección a `verificar`, sin guardar lo escrito (CA-12).
4. Validación con `Validator::make($request->only('password', 'password_confirmation'), …)`:
   `required|string|min:10|max:255|confirmed` + un cierre: la contraseña no contiene
   `$usuario->documento` (comparación sin distinguir mayúsculas, solo si el documento no está
   vacío). Mensajes de la spec §4. Si falla → `RateLimiter::hit($clave, 900)` y vuelve con los
   errores (CA-07). Los nombres `password` y `password_confirmation` están en la lista
   `dontFlash` de Laravel: no vuelven a la sesión (CA-10).
5. `AuthentikContrasena::cambiar($usuario, $nueva)`. `Identidad` o `Rechazada` → `hit` + error.
   `Fallo` → error, sin `hit`.
6. `Ok` →
   - `forceFill(['debe_cambiar_password' => false])->save()`;
   - `Auditor::registrar(AccionAuditoria::ContrasenaCambiada, $usuario, 'Cambió su contraseña')`
     (IP y navegador los pone el `Auditor`; sin `datos`);
   - `$usuario->notify(new ContrasenaCambiada(now()))`;
   - `RateLimiter::clear($clave)`;
   - redirección: si tenía la marca, a `inicio`; si no, a `perfil.edit`; con el mensaje de éxito.

**Solo la propia cuenta (CA-05, CA-24):** ninguno de los métodos recibe un usuario por ruta ni lee
otro campo que `password`/`password_confirmation`; todo sale de `$request->user()`.
`authentik_id` y `documento` vienen de la base, nunca del navegador.

**Sesión y falsificación (CA-13):** las rutas están en el grupo `auth` (sin sesión → ingreso) y
pasan por `ValidateCsrfToken` como todas. Para el texto del 419 se agrega a `lang/es.json`
`"Page Expired": "La página venció. Vuelve a cargarla."` (la vista 419 de Laravel lo traduce). La
prueba enlaza una subclase de `ValidateCsrfToken` con `runningUnitTests()` en `false`, porque en
pruebas Laravel no exige el token.

**Notificación `App\Notifications\ContrasenaCambiada`:** canal `database`; `mensaje` «Tu contraseña
del Comité se cambió el {j \d\e F, en español} a las {->hora()}. Si no fuiste tú, avisa de inmediato
a tu coordinación.»; `url` relativa a `perfil.edit`. Sin pestaña propia en
`NotificacionController::TIPOS`: sale en «Todas» (P-03).

**Auditoría (`AccionAuditoria`):** tres casos nuevos, con su etiqueta:

| Caso | Valor | Etiqueta |
|---|---|---|
| `ContrasenaCambiada` | `contrasena.cambiada` | Cambió su contraseña |
| `ContrasenaEmergenciaCambiada` | `contrasena.emergencia_cambiada` | Cambió su contraseña de emergencia |
| `ContrasenaCambioPedido` | `contrasena.cambio_pedido` | Pidió el cambio de contraseña de una persona |

### D4. Reautenticación reciente (PA-11, CA-12, CA-28)

Documenta no sabe cuándo se escribió la contraseña; **Authentik sí** y lo dice en el reclamo
`auth_time` del `id_token`. Socialite ya lo trae: `$remoto->accessTokenResponseBody['id_token']`
(el proveedor de `socialiteproviders/authentik` guarda la respuesta del token).

- **Al ingresar** (`AuthentikController::callback`): se decodifica la parte del medio del
  `id_token` (base64url → JSON) y se guarda `session(['authentik_auth_at' => auth_time])`. Sin
  verificar la firma: el `id_token` llega directo del endpoint de token por TLS, que OIDC Core
  §3.1.3.7 acepta. Si no hay `auth_time`, no se guarda nada (cuenta como «no reciente»).
- **Ingreso reciente** = `authentik_auth_at` existe y es de hace **≤ 600 s**. Una función en el
  controlador; los 10 minutos como constante de la clase (no cambia por componente ni por
  entorno; no va a `config/repositorio.php`).
- **`verificar`**: `session(['authentik_reautenticar' => true])` y
  `Socialite::driver('authentik')->with(['prompt' => 'login', 'max_age' => 0])->redirect()`.
  Misma URL de regreso que el ingreso: **no hay que registrar otra en Authentik**.
- **La ruta de regreso sale del grupo `guest`** (`routes/web.php`): hoy, con sesión abierta,
  `guest` la manda a `inicio` antes de llegar al controlador. `authentik.redirect` sigue en
  `guest`. En `callback`, si ya hay sesión:
  - sin `authentik_reautenticar` en la sesión → `redirect()->route('inicio')` (lo mismo que
    hacía `guest`);
  - con la marca (`session()->pull`): `cuentaLocalDe($remoto)` (el mismo método de hoy) tiene que
    ser **la misma persona** que tiene la sesión; si lo es, `authentik_auth_at` = `auth_time` del
    nuevo `id_token` (o `now()` si no viene: se pidió `prompt=login`) y vuelve a
    `perfil.contrasena`. Si no lo es: no cambia la sesión, `RateLimiter::hit`, y a «Mi perfil»
    con «No pudimos confirmar tu cuenta del Comité…». Si Authentik falla o la persona cancela →
    a «Mi perfil» con el error.
  - No se vuelve a hacer `Auth::login` ni se audita `Ingreso`.
- **Cambio obligatorio:** al entrar con la marca, `authentik_auth_at` ya es reciente (acaba de
  escribirla), así que no se le pide de nuevo (§3). Si entró con una sesión vieja de Authentik
  (de MedTech, por ejemplo), `auth_time` es viejo y se le pide: es lo correcto.
- Lo que no se puede probar aquí (que Authentik obligue a escribirla aunque haya sesión abierta)
  es CA-28, en Pruebas.

### D5. Middleware `ExigirContrasenaPropia` (CA-14, CA-15)

`App\Http\Middleware\ExigirContrasenaPropia`, alias `contrasena.propia` en `bootstrap/app.php`.

- Se agrega **después de `usuario.activo`** en los cuatro grupos con sesión (el de
  `routes/web.php` y los tres de `bootstrap/app.php`: turnos admin, Usuarios HC, Ingresos y
  egresos) y a `Livewire::addPersistentMiddleware` (`AppServiceProvider`), para que un clic de
  Filament tampoco lo salte. `routes/turnos-admin.php` solo cambia el comentario del encabezado.
- Lógica:
  1. Sin usuario, sin `debe_cambiar_password`, o con `session('ingreso_emergencia')` → sigue.
  2. Si `AuthentikContrasena::motivoNoDisponible($u)` no es nulo → **no bloquea**:
     `View::share('contrasenaTemporal', true)` y sigue (el layout pinta el aviso, PWD-09).
  3. Si la ruta es `perfil.contrasena`, `perfil.contrasena.update`, `perfil.contrasena.verificar`
     o `logout` → sigue. Cualquier otra → `redirect()->route('perfil.contrasena')`.
- `SesionController::store` pone `session(['ingreso_emergencia' => true])` después de
  `regenerate()`: el superadministrador que entra por el formulario no tiene cambio obligatorio
  (§3). El ingreso por Authentik no la pone (sesión nueva por `regenerate`, sin la clave).

### D6. «Pedir cambio de contraseña» (CA-16)

Acción de fila en `App\Livewire\Usuarios` (tabla de Filament de Administración → Usuarios), junto a
«Sincronizar con Authentik»:

- `->visible(fn (User $u) => $this->alcanza($u) && ! $u->debe_cambiar_password)`;
- `->authorize(fn (User $u) => app(ContextoDependencia::class)->puedeGestionar() && $this->alcanza($u))`
  (lección de `CLAUDE.md`: fuera de panel, cada acción con su `authorize`). Es la misma regla que
  «Editar» y «Sincronizar»: Coordinación en adelante, sobre quien está a su alcance;
- `->requiresConfirmation()`, encabezado «¿Pedir a {nombre} que cambie su contraseña?» y texto
  «Al entrar a Documenta tendrá que ponerse una contraseña propia antes de seguir. Úsalo cuando le
  entregues una contraseña temporal.»;
- acción: `abort_unless(...)` (como `sincronizar`), `User::findOrFail($u->id)` (la fila trae
  columnas del join), `forceFill(['debe_cambiar_password' => true])->save()`,
  `Auditor::registrar(ContrasenaCambioPedido, $usuario, "Pidió a {$usuario->name} cambiar su contraseña al entrar")`,
  notificación de Filament. **No llama a Authentik.**

No hace falta Policy nueva: Usuarios no tiene `UserPolicy`; la regla de gestionar usuarios vive en
`alcanza()` + `puedeGestionar()` (DOC-25), y esta acción usa exactamente esa.

### D7. Contraseña de emergencia del superadministrador (CA-19 a CA-24)

En `PerfilController::actualizarPassword` (ruta `perfil.password`, sin cambio de dirección):

- `abort_unless($u->es_superadmin, 403, 'No tienes permiso.')` (la vista 403 muestra el mensaje).
- El campo `password_actual` pasa a llamarse **`current_password`**: está en la lista
  `dontFlash` de Laravel. Hoy `password_actual` **sí** vuelve a la sesión como entrada anterior
  cuando la validación falla (hallazgo; ver Riesgos, R8). La vista cambia con él (PWD-09).
- Límite: `RateLimiter` con clave `contrasena-emergencia:{id}`, 5 en 900 s, revisado **antes** de
  validar; cada validación fallida hace `hit` (CA-21).
- Reglas: `current_password` → `required|current_password`; `password` →
  `required|string|min:12|max:255|confirmed` + cierre «no igual a la actual»
  (`Hash::check($nueva, $u->password)` → «La contraseña nueva no puede ser igual a la actual.»).
- Al lograrlo:
  - `password` con `Hash::make`, `setRememberToken(Str::random(60))` (un «recordarme» en otro
    equipo deja de servir) y `save()`;
  - **cerrar las demás sesiones** (PA-07):
    `DB::table(config('session.table'))->where('user_id', $u->id)->where('id', '!=', $request->session()->getId())->delete()`.
    Funciona con el driver `database`, que es el de los servidores y el de `.env.example`
    (R6);
  - `Auditor::registrar(ContrasenaEmergenciaCambiada, $u, 'Cambió su contraseña de emergencia')`,
    sin `datos`;
  - `RateLimiter::clear`, mensaje «Tu contraseña de emergencia quedó cambiada.».
- No usa `AuthentikContrasena` ni `Http` (CA-22).

### D8. Vistas (PWD-09)

- **«Mi perfil»** (`perfil/edit.blade.php`): reemplaza el bloque «Tu contraseña se cambia en
  Authentik» por la sección «Contraseña» (§2) para **todos**: si `motivoNoDisponible` es nulo, el
  texto y el botón «Cambiar mi contraseña» (enlace a `perfil.contrasena`); si no, solo el motivo,
  sin botón ni campos. El superadministrador ve además, aparte, «Contraseña de emergencia»
  (campos `current_password`, `password`, `password_confirmation`; descripción con el mínimo de
  12, sin la frase «Sin largo mínimo ni más reglas»).
- **Formulario de cambio** (`perfil/contrasena.blade.php`, una sola vista): con la marca, el
  encabezado «Antes de seguir, ponte una contraseña propia. La que tienes es temporal.» y sin
  menú (solo «Cerrar sesión»); sin la marca, dentro del layout normal con «Volver a mi perfil».
  Campos «Contraseña nueva» y «Confirmar contraseña», con `autocomplete="new-password"` y una línea
  con las reglas (10 caracteres, sin la cédula).
- **Aviso de contraseña temporal** (CA-15) en `layouts/app.blade.php`, arriba del contenido,
  cuando `$contrasenaTemporal`: «Tu contraseña es temporal y todavía no puedes cambiarla desde aquí.
  Comunícate con tu coordinación.»
- **Ingreso** (`auth/login.blade.php`, CA-18): bajo el botón de Authentik, «¿Es tu primera vez o
  no recuerdas tu contraseña? Pídele a tu coordinación que te ayude a ponerla.»
- Colores con las variables de `app.css`, en claro y oscuro; celular.
- **Manual** (`resources/views/manual/`): «Mi perfil → Cambiar mi contraseña», el cambio
  obligatorio y «Pedir cambio de contraseña» para Coordinación.

## Cómo se prueba cada CA

Pruebas en `tests/Feature/ContrasenaPersonalizadaTest.php` (personas, CA-01 a CA-18) y
`tests/Feature/ContrasenaEmergenciaTest.php` (CA-19 a CA-24). Nunca un Authentik real:
`Http::fake` por URL (`*/api/v3/core/users/{pk}/` y `*/set_password/`), Socialite simulado como en
`IngresoAuthentikTest::authentikDevuelve` (con `setAccessTokenResponseBody(['id_token' => …])` para
`auth_time`). Un ayudante de la prueba arma el `id_token` (tres partes base64url, firma vacía).

| CA | Cómo |
|---|---|
| CA-01 | Llave y `authentik_id` → `GET perfil.edit` ve «Cambiar mi contraseña» y el texto de la sección |
| CA-02 | `password_token` nulo → ve el motivo, no ve el botón; `PUT` con reciente → error con el motivo; `Http::assertNothingSent()` |
| CA-03 | Igual, con `authentik_id` nulo |
| CA-04 | `Http::fake` 200 + 204 → exactamente un `set_password` sobre el `authentik_id` propio, `Authorization: Bearer` = llave de cambio (≠ `api_token`); mensaje de éxito; una `ContrasenaCambiada` en `notifications` con el texto; una auditoría `contrasena.cambiada` con `ip` y `agente` |
| CA-05 | `PUT` con `user_id`, `id`, `authentik_id`, `pk`, `usuario` de otra persona → solo se llama sobre el propio; `Http::assertNotSent` con el `pk` ajeno |
| CA-06 | `GET users/{pk}/` devuelve otro `username` → `assertNotSent` a `set_password`, mensaje de identidad |
| CA-07 | 9 caracteres; una que contiene la cédula; confirmación distinta → cada mensaje; `assertNothingSent` |
| CA-08 | `set_password` 400 con un cuerpo de texto raro → el genérico, `assertDontSee` del cuerpo; con el patrón conocido → la frase; sin aviso, sin auditoría, marca sigue |
| CA-09 | Proveedor de datos: 401, 403, 404, 500 y `Http::fake(fn () => throw new ConnectionException)` → mensaje fijo; 0 notificaciones; 0 auditorías `contrasena.cambiada`; marca sigue |
| CA-10 | En los casos de CA-08 y CA-09 y en el éxito: `Log::spy()` y ningún argumento contiene la llave ni la contraseña; `assertDontSee` de las dos en la respuesta seguida; `session()->all()` serializado no las contiene; `auditorias` y `notifications` tampoco |
| CA-11 | 5 envíos fallidos (reglas) y el sexto válido → «Demasiados intentos…», `assertNothingSent` al sexto; `travel(16)->minutes()` y vuelve a llegar |
| CA-12 | `authentik_auth_at` de hace 11 min → `GET` y `PUT` redirigen a `verificar`, `assertNothingSent`; `verificar` redirige a Authentik con `prompt=login` (Socialite simulado recibe `with`); el regreso con la misma persona vuelve a `perfil.contrasena`; con otra persona, error y sesión intacta; con 10 min exactos, el cambio se envía |
| CA-13 | Sin sesión → `ingresar`; con la subclase de `ValidateCsrfToken` y sin `_token` → 419 con «La página venció. Vuelve a cargarla.»; `assertNothingSent` |
| CA-14 | Con marca: `inicio`, `documentos.index`, `admin.usuarios.index`, una de turnos, una de Usuarios HC → todas a `perfil.contrasena`; `Livewire::getPersistentMiddleware()` incluye `ExigirContrasenaPropia` (`Livewire::test` no pasa por middlewares); `logout` funciona; cambio exitoso → marca en `false` y `inicio` abre; con `Fallo`, la marca sigue y `inicio` sigue redirigiendo |
| CA-15 | Marca sin llave y marca sin `authentik_id` → `inicio` responde 200 con el aviso |
| CA-16 | Dar acceso a una cédula que Authentik no tiene → marca `true`; que sí tiene → `false`; lo mismo por `sincronizar` (Livewire) y el comando; un usuario creado antes (fábrica) → `false`; acción «Pedir cambio» con Coordinación sobre Edición → marca, auditoría `contrasena.cambio_pedido`, `assertNothingSent`; sobre alguien fuera de su alcance → no visible y `callTableAction` rechazado |
| CA-17 | Crear, editar, desactivar, reactivar, sincronizar con `api_token` y `password_token` distintos → `assertNotSent` a `set_password`, a `recovery`, ningún cuerpo con `password`, y ningún `Authorization` con la llave de cambio |
| CA-18 | `GET ingresar` ve el texto |
| CA-19 | Edición `PUT perfil.password` → 403 con «No tienes permiso»; su `password` sigue igual |
| CA-20 | 11 caracteres; confirmación distinta; igual a la actual; actual incorrecta → cada error; `Hash::check` de la anterior sigue |
| CA-21 | 5 fallos y el sexto correcto → «Demasiados intentos…»; no cambió |
| CA-22 | Cambio válido → mensaje; `POST ingresar` con la nueva entra y con la anterior no; auditoría con `ip`/`agente`; ni la nueva ni su `Hash` en `auditorias` ni en `Log::spy`; `Http::assertNothingSent` |
| CA-23 | Se inserta una fila en `sessions` con su `user_id` y otro `id` → después del cambio no existe; la petición siguiente con la sesión actual sigue autenticada; `remember_token` cambió |
| CA-24 | `PUT perfil.password` con `user_id`/`id` de otro superadministrador → solo cambia la propia |
| CA-25 a CA-30 | A mano en Pruebas, con el guion de `docs/AUTHENTIK.md` (PWD-10). CA-26 también en Producción (PWD-12) |

**Pruebas que ya existen y cambian:**
`IngresoAuthentikTest::test_doc22_mi_perfil_solo_el_superadministrador_cambia_su_contrasena`
(texto de la sección y campo `current_password`) y, si mira el texto de la pantalla de ingreso,
`test_doc22_la_pantalla_de_ingreso_destaca_la_cuenta_institucional`. Las de
`AuthentikCuentasCompartidasTest` deben seguir pasando sin tocarse (D1 solo agrega la marca).

## Riesgos

| R | Riesgo | Qué se hace |
|---|---|---|
| R1 | En Authentik, `set_password` **con la contraseña vacía deja la cuenta sin contraseña usable** (en todas las apps) | Las reglas (mínimo 10) salen antes; además el servicio no llama si llega vacía (D2). Una prueba lo cubre dentro de CA-07 |
| R2 | La llave se revoca, o vence si alguien le pone vencimiento: cada intento da `Fallo`, y **una persona con la marca queda atrapada** en la pantalla obligatoria (con llave configurada pero inválida, D5 sí bloquea). La spec §7 dice «deja de ofrecer el cambio en cuanto la llave deja de funcionar»; el código no lo puede saber sin llamar | Procedimiento en `docs/AUTHENTIK.md`: al revocar, **vaciar `AUTHENTIK_PASSWORD_TOKEN` y `php artisan config:clear`** hasta poner la nueva; así aplica CA-15 (entra con el aviso). Recordatorio de renovación: C-08. Ver P-01 |
| R3 | Authentik **no aplica su política de contraseñas** a `set_password` (lo más probable): CA-08 solo se ve con un 400 y «no la genérica ni la anterior» queda sin comprobar | Lo dice la spec (PA-04 → C-07). Se verifica en Pruebas (PWD-10); la tabla `MOTIVOS` se llena con lo que se vea |
| R4 | `auth_time` no llega en el `id_token`, o Authentik **no obliga** a escribir la contraseña con `prompt=login` si hay sesión abierta allá (CA-28) | Sin `auth_time`: siempre se pide reautenticar (más seguro, un paso más). Si `prompt=login` no obliga, PA-11 se debilita a «basta la sesión»: **se detiene y se le reporta a Edwar** antes de Producción. Alternativa en Authentik: un flujo de autenticación con la etapa de contraseña siempre (sin código) |
| R5 | Sacar la ruta de regreso de `guest` cambia un camino de ingreso | El controlador conserva lo de `guest` (con sesión y sin marca → `inicio`); las pruebas de `IngresoAuthentikTest` y `SesionIniciadaRedireccionTest` deben seguir pasando |
| R6 | Cerrar las demás sesiones (CA-23) solo funciona con `SESSION_DRIVER=database` | Es el de los servidores y el de `.env.example`; se anota en `docs/AUTHENTIK.md`. `remember_token` se rota igual en cualquier driver |
| R7 | El permiso exacto que pide `set_password` y el nombre del endpoint dependen de la versión de Authentik instalada | PWD-01 lo confirma antes de construir el servicio; si difiere, solo cambian la URL o el permiso, no el plan |
| R8 | **Hallazgo:** hoy el formulario de emergencia usa `password_actual`, que **no** está en `dontFlash`: si la validación falla, la contraseña actual queda guardada en la sesión como entrada anterior | Se corrige en PWD-07 al renombrar a `current_password` |
| R9 | MySQL vs SQLite | Sin `GROUP BY`, juntas nuevas ni JSON en base. La columna nueva es booleana. El `DELETE` de `sessions` es simple. Igual se corre `doc35` contra MySQL en PWD-10 |
| R10 | Riesgo aceptado por Edwar (§7): la llave puede cambiar la contraseña de cualquier cuenta de cualquier app | Las mitigaciones de §7 están en D2 a D5; las de Authentik (permiso único, renovación anual a mano) en PWD-01 y se verifican en CA-25 |

## Verificación a mano en Pruebas (PWD-10)

Con la llave de Pruebas en el `.env` del servidor de pruebas y una cuenta de prueba en Authentik
(no la de una persona real):

1. **CA-25:** con la llave, `GET /api/v3/core/users/{pk}/` y `set_password` funcionan;
   `POST /api/v3/core/users/` (crear), `groups/{id}/add_user/` y `users/{pk}/recovery/` → 403. La
   llave está sin vencimiento y con su fecha de renovación anotada (spec v1.2); la de Producción es
   otra; revocar la de Pruebas no afecta a la de Producción (`GET users/me/` con cada una).
2. **CA-26 (PA-09):** con `AUTHENTIK_API_TOKEN` de Pruebas, `set_password` → 403;
   `documenta-api-token` no existe en Directorio → Tokens.
3. **CA-27:** cambiar desde Documenta; entrar a Documenta y a MedTech con la nueva; la anterior ya
   no sirve.
4. **CA-28:** entrar, esperar 11 minutos con la sesión de Authentik abierta, «Cambiar mi
   contraseña» → Authentik pide la contraseña (no pasa derecho); vuelve al formulario. Revisar que
   el `id_token` trae `auth_time` (si no, anotar R4).
5. **CA-29:** Authentik → Eventos: hay un evento de cambio de contraseña, sin la contraseña.
6. **CA-30:** crear un enlace de recuperación; usarlo; el segundo uso falla; uno vencido falla.
   Verificar que dura 48 h (PA-06).
7. **PA-04:** intentar poner la misma contraseña dos veces seguidas: si Authentik la rechaza
   (400), anotar el cuerpo para la tabla `MOTIVOS`; si la acepta, queda C-07.
8. Recorrido en el navegador: cambio voluntario, cambio obligatorio (dar acceso a una cédula
   nueva y entrar con la genérica), «Pedir cambio de contraseña», aviso en la campana, Auditoría,
   contraseña de emergencia; claro, oscuro y celular.

## Documentación (PWD-11)

- `docs/AUTHENTIK.md`: la cuenta `documenta-cambio-contrasena` (rol, permisos, llaves por
  entorno, renovación y revocación con R2), el guion de verificación de arriba, y en
  «Operación diaria»: persona nueva → la marca queda sola; genérica → siempre con «Pedir cambio
  de contraseña», distinta por tanda, entregada en persona.
- `CHANGELOG.md`: sección de la versión.
- Spec: estado «En construcción» → «Construida»; §7 y CA-25 si Edwar confirma el supuesto de
  entornos. `documentacion/README.md`: estado de DOC-35.

## Preguntas técnicas (con respuesta por defecto; no bloquean)

| P | Pregunta | Por defecto |
|---|---|---|
| P-01 | R2: con la marca y la llave **inválida** la persona queda en la pantalla obligatoria hasta que se vacíe la llave. ¿Basta el procedimiento de `docs/AUTHENTIK.md`, o se quiere que un `Fallo` 401/403 deje pasar a quien tiene la marca (con el aviso de CA-15) durante esa sesión? | El procedimiento. Lo otro es una línea en D5 si Edwar lo pide |
| P-02 | ¿Los fallos de Authentik al cambiar la contraseña van también a la auditoría como `AuthentikFallo` (como el aprovisionamiento) o solo al registro del servidor? | Solo al registro, como dice la spec §5 |
| P-03 | ¿La notificación «Tu contraseña del Comité se cambió…» va en una pestaña de la campana? | No: sale en «Todas» |
| P-04 | ¿Se confirma el supuesto de entornos (Local sin llave, Pruebas con vencimiento corto)? | No del todo: Edwar creó **una llave para Local y Pruebas** y otra para Producción (2026-12-07), como dicen §7 y CA-25 de la spec; la spec no cambia |
