# Tareas: Contraseña personalizada (DOC-35)

> **Estado: Aprobadas por Edwar (2026-12-07)**, con el plan (P-01 a P-04 por defecto). Spec v1.0 aprobada (D-35).

Prefijo `PWD`. Plan: [plan.md](plan.md). Spec: [spec.md](spec.md) v1.0. Pruebas en
`tests/Feature/ContrasenaPersonalizadaTest.php` y `tests/Feature/ContrasenaEmergenciaTest.php`, con
nombres `test_doc35_caNN_…`. Una tarea a la vez, cada una con la suite completa pasando.

**Reparto:** todo lo construye **Edwar** en `eduDev`. Estimación en días-persona.
**Sin esperar a nadie:** PWD-02 a PWD-09 se construyen con `Http::fake`. PWD-01 (Authentik) solo
hace falta antes de PWD-10; conviene hacerla primero para confirmar el endpoint y el permiso
(plan, R7). **Producción espera a PWD-12** (PA-09, CA-26).

## Tareas

| Tarea | Qué | CA | Tipo | Quién | Est. | Depende | Estado |
|---|---|---|---|---|---|---|---|
| PWD-01 | **Configuración en Authentik (a mano, sin código).** Cuenta de servicio `documenta-cambio-contrasena`; rol con **solo** «Can reset user password» y «Can view User» (grupo propio, como `repository-sync`); llaves de intención API **sin vencimiento** (spec v1.2; antes, con vencimiento), una de Pruebas y otra de Producción, cada una con su cuenta y su renovación anotada a un año, y Local sin llave (supuesto del plan, P-04). Cada llave va directo al `.env` de su servidor, nunca al chat. **PA-09:** revisar qué llave hay en `AUTHENTIK_API_TOKEN` de cada entorno y quitarle a su rol cualquier permiso de contraseñas; anotar si `documenta-api-token` sigue viva (se retira en PWD-12). Confirmar en la versión instalada: `POST /api/v3/core/users/{pk}/set_password/` y el permiso que pide (R7), `prompt=login` y `auth_time` en el `id_token` del proveedor de Documenta | CA-25, CA-26 (preparación) | Config. Authentik | Edwar | 0,25 | — | **En curso** (2026-12-28): lo de Pruebas está creado en Authentik (rol, grupo, cuenta y llave API). Lo de Producción también (2026-12-29), a su rol le faltaban permisos y se le agregaron ese día («Reset Password» y «Can view User»). `documenta-api-token` sigue viva. Llaves sin vencimiento: aprobado por Edwar (spec v1.2, «Decisiones») |
| PWD-02 | **Marca y auditoría.** Migración `2026_12_07_000001_debe_cambiar_password_en_users` (booleana, `default(false)`, reversible; las cuentas existentes quedan en `false`); cast en `User`, **fuera de `$fillable`**; en `AuthentikProvisioner::darAcceso`, rama de cuenta creada, `forceFill(['authentik_id' => $pk, 'debe_cambiar_password' => true])`; `ContrasenaCambiada`, `ContrasenaEmergenciaCambiada` y `ContrasenaCambioPedido` en `AccionAuditoria` con su etiqueta. Pruebas: dar acceso (cédula nueva → marca; existente → no), `sincronizar` (Livewire) y `authentik:sincronizar-grupo`; usuario previo sin marca; CA-17 con las dos llaves distintas | CA-16 (marca al crear y personas actuales), CA-17 | Backend | Edwar | 0,25 | — | **Hecha** (2026-12-07). Pruebas en `tests/Feature/ContrasenaPersonalizada/MarcaYAprovisionamientoTest.php`; la marca se pone con una bandera `$creada` en `darAcceso` (la rama «ya existía» no la toca) |
| PWD-03 | **Servicio `AuthentikContrasena`** (plan D2): `motivoNoDisponible(User)`; `cambiar(User, string)` con `GET users/{pk}/` (usuario = cédula, exacto) y `POST users/{pk}/set_password/`; enum `ResultadoCambio` (`Ok`, `Identidad`, `Rechazada`, `Fallo`) con sus mensajes fijos y tabla `MOTIVOS`; cliente con `password_token`, tiempos cortos, sin `throw`; `ConnectionException` atrapada; log solo con `usuario_id` y causa corta; sin llamada si la contraseña llega vacía (R1). Pruebas del servicio con `Http::fake`: identidad, 400 conocido y desconocido, 401/403/404/500/sin conexión, llave en el encabezado, `Log::spy` | CA-06, CA-08, CA-09 y CA-10 (servicio) | Backend | Edwar | 0,5 | PWD-02 | **Hecha** (2026-12-07). `app/Services/AuthentikContrasena.php` y `app/Enums/ResultadoCambio.php`; pruebas en `tests/Feature/ContrasenaPersonalizada/AuthentikContrasenaTest.php`. El motivo conocido de un 400 lo da `mensaje($resultado)` del servicio (el enum solo trae los fijos); `MOTIVOS` arranca con un patrón provisional hasta PWD-10 |
| PWD-04 | **Reautenticación reciente** (plan D4): en `AuthentikController::callback`, `auth_time` del `id_token` a `session('authentik_auth_at')`; la ruta `authentik.callback` sale del grupo `guest`; rama con sesión: sin `authentik_reautenticar` → `inicio`; con ella → misma persona (`cuentaLocalDe`) → `authentik_auth_at` y regreso a `perfil.contrasena`; otra persona o error → «Mi perfil» con el mensaje, sesión intacta, `RateLimiter::hit`. Crea `Auth\ContrasenaController` con `verificar` (`prompt=login` y `max_age=0`) y `edit` mínimo (sin ingreso reciente → `verificar`), y sus rutas `perfil.contrasena` y `perfil.contrasena.verificar`. Ayudante de prueba que arma el `id_token`. `IngresoAuthentikTest` y `SesionIniciadaRedireccionTest` siguen pasando | CA-12 | Backend | Edwar | 0,5 | — | **Hecha** (2026-12-07). `Auth\ContrasenaController` (constante `SEGUNDOS_INGRESO_RECIENTE`, `ingresoReciente()`, `verificar`, `edit` mínimo que con ingreso reciente solo vuelve a «Mi perfil»: el formulario es PWD-05/09); pruebas en `tests/Feature/ContrasenaPersonalizada/ReautenticacionTest.php`; la persona distinta se rechaza con `RateLimiter::hit` y `Log::warning` (sin auditoría: el plan no la pide) |
| PWD-05 | **Cambio de la persona** (plan D3): en `ContrasenaController`, `edit` completo (no disponible → «Mi perfil» con el motivo) y `update` con su ruta `perfil.contrasena.update`; orden de `update` (disponible → límite → reciente → reglas → servicio), reglas de §4 con sus mensajes, `RateLimiter` 5 en 900 s solo con fallos de la persona, éxito (quita la marca, audita `ContrasenaCambiada`, notificación `ContrasenaCambiada` con fecha en español y `->hora()`, `url` relativa), `"Page Expired"` en `lang/es.json`. Vista mínima del formulario (la final es PWD-09). Pruebas con el controlador | CA-02 y CA-03 (envío directo), CA-04, CA-05, CA-07, CA-09, CA-10, CA-11, CA-13 | Backend | Edwar | 0,75 | PWD-03, PWD-04 | **Hecha** (2026-12-07). `update` y `edit` en `ContrasenaController`, notificación `ContrasenaCambiada`, vista mínima `perfil/contrasena`; pruebas en `tests/Feature/ContrasenaPersonalizada/CambioDeContrasenaTest.php`; `edit` ya muestra el formulario (las pruebas de PWD-04 se ajustaron: ahora piden llave y cuenta ligada). No olvida `authentik_auth_at` (el plan no lo pide) |
| PWD-06 | **Cambio obligatorio** (plan D5): middleware `ExigirContrasenaPropia` (alias `contrasena.propia`) después de `usuario.activo` en los cuatro grupos con sesión y en `Livewire::addPersistentMiddleware`; deja pasar las tres rutas de contraseña y `logout`; sin llave o sin cuenta ligada no bloquea y comparte `contrasenaTemporal`; `SesionController::store` pone `ingreso_emergencia`. Al lograr el cambio con la marca, a `inicio` | CA-14, CA-15 (sin el texto del aviso) | Backend | Edwar | 0,5 | PWD-05 | **Hecha** (2026-12-07): `ExigirContrasenaPropia`; `ingreso_emergencia` se pone en `SesionController` y se olvida en el callback de Authentik; Livewire/JSON reciben 403. Pruebas en `CambioObligatorioTest` |
| PWD-07 | **Contraseña de emergencia** (plan D7): `abort_unless(…, 403, 'No tienes permiso.')`; campo `current_password` (R8); límite 5 en 900 s antes de validar; mínimo 12, confirmada, distinta de la actual; al lograrlo, `remember_token` nuevo, borrar las demás filas de `sessions` del usuario, auditoría `ContrasenaEmergenciaCambiada`, mensaje. Actualizar `test_doc22_mi_perfil_solo_el_superadministrador_cambia_su_contrasena` y el campo en la vista de «Mi perfil» | CA-19, CA-20, CA-21, CA-22, CA-23, CA-24 | Backend | Edwar | 0,5 | PWD-02 | Hecha |
| PWD-08 | **«Pedir cambio de contraseña»** (plan D6): acción de fila en `Livewire\Usuarios` con `visible`, `authorize` (`puedeGestionar` + `alcanza`), confirmación con el texto del plan, `findOrFail`, marca, auditoría `ContrasenaCambioPedido`, notificación de Filament; sin llamar a Authentik | CA-16 (la acción) | Frontend (Filament) | Edwar | 0,25 | PWD-02 | Hecha |
| PWD-09 | **Pantallas y manual** (plan D8): sección «Contraseña» de «Mi perfil» (botón o motivo) y «Contraseña de emergencia» aparte para el superadministrador; vista `perfil/contrasena` (obligatoria sin menú, voluntaria con «Volver a mi perfil»); aviso de contraseña temporal en `layouts/app`; texto de ayuda en la pantalla de ingreso; claro, oscuro y celular; manual: «Cambiar mi contraseña», cambio obligatorio, «Pedir cambio de contraseña» | CA-01, CA-02 y CA-03 (pantalla), CA-15 (aviso), CA-18 | Frontend | Edwar | 0,75 | PWD-05, PWD-06, PWD-07 | Hecha |
| PWD-10 | **Verificación.** Suite completa; `doc35` contra MySQL (`DB_CONNECTION=mysql DB_DATABASE=documenta_pruebas_mysql DB_URL= php artisan test --filter=doc35`); despliegue a Pruebas con la llave de Pruebas; guion del plan («Verificación a mano en Pruebas») con una cuenta de prueba de Authentik, no de una persona real; anotar el resultado de PA-04 (tabla `MOTIVOS` o C-07) y de R4 | CA-25, CA-27, CA-28, CA-29, CA-30 (y CA-26 en Pruebas) | Backend | Edwar | 0,5 | PWD-01 a PWD-09 | **En curso** (2026-12-09): suite completa ✔ (1364); contraseña e ingreso contra MySQL ✔ (83). En Pruebas (2026-12-29): CA-27 a CA-30 ✔; con el verificador, el alcance de la llave (CA-25) y CA-26 en Pruebas ✔, y PA-04: Authentik acepta repetir la contraseña (C-07). **Pendientes** (2026-12-30): probar la contraseña de emergencia y que el enlace dure 48 horas (PA-06; hoy 30 minutos: el ajuste general de Authentik no se cambia hasta después del corte a AWS, lo comunica José); lo demás del recorrido (punto 8) ✔ (resultados en `docs/AUTHENTIK.md`) |
| PWD-11 | **Documentación.** `docs/AUTHENTIK.md` (cuenta `documenta-cambio-contrasena`, llaves por entorno, renovación y revocación con R2, guion de verificación, operación diaria con la marca y la genérica por tanda); `CHANGELOG.md`; estado de la spec y del plan; §7 y CA-25 de la spec si se confirma P-04; `documentacion/README.md` | — | Frontend (docs) | Edwar | 0,25 | PWD-10 | **Hecha (pendiente de los resultados de PWD-10)** (2026-12-11). `docs/AUTHENTIK.md` con el guion, la cuenta y la operación; resultados de PA-04, R4 y R7 marcados «por confirmar en PWD-10». §7 y CA-25 de la spec sin tocar (ver informe) |
| PWD-12 | **Condición antes de Producción (PA-09).** Con `AUTHENTIK_API_TOKEN` de Producción, `set_password` → 403; `documenta-api-token` borrada (y su grupo y rol, como dice `docs/AUTHENTIK.md`); la llave de cambio de Producción en el `.env` de producción, distinta de la de Pruebas; `php artisan config:clear`. **No se fusiona a `main` sin esto** | CA-26 (Producción) | Config. Authentik | Edwar | 0,25 | PWD-10 | **En curso** (2026-12-29): creados en Authentik el rol, el grupo, la cuenta y la llave `documenta-cambio-contrasena-prod`. Edwar autorizó ese día ponerla en Producción. El verificador pasó en Pruebas sin fallas, y ningún servidor usa ya `documenta-api-token` (Pruebas: `repository-sync`; Producción: `repository-sync-prod`). La llave ya está en el servidor de Producción, con `config:clear`, y allá el verificador también pasó sin fallas (CA-26: 403), después de agregarle a su rol los permisos que le faltaban. Falta (2026-12-30): pasar el computador de José a `repository-sync-local`, el resultado del de Edwar, borrar `documenta-api-token` con su grupo y su rol, comprobar que revocar una llave no afecta a la otra (CA-25) y correr una vez la prueba completa en Producción con la cuenta de prueba (la autoriza José; lo comunica José) |

**Suma:** 5,25 días-persona de Edwar (4,25 de construcción, PWD-02 a PWD-09 y PWD-11; 1 de
Authentik y verificación, PWD-01, PWD-10 y PWD-12).

## Criterios y pruebas

| CA | Tarea | Prueba |
|---|---|---|
| CA-01 | PWD-09 | `test_doc35_ca01_con_llave_y_cuenta_ligada_mi_perfil_ofrece_cambiar_mi_contrasena` |
| CA-02 | PWD-05, PWD-09 | `test_doc35_ca02_sin_llave_no_se_ofrece_y_el_envio_directo_no_llama_a_authentik` |
| CA-03 | PWD-05, PWD-09 | `test_doc35_ca03_sin_cuenta_ligada_no_se_ofrece_y_el_envio_directo_no_llama_a_authentik` |
| CA-04 | PWD-05 | `test_doc35_ca04_un_cambio_valido_llama_una_vez_con_la_llave_de_cambio_avisa_y_audita` |
| CA-05 | PWD-05 | `test_doc35_ca05_un_identificador_ajeno_en_el_envio_se_ignora` |
| CA-06 | PWD-03 | `test_doc35_ca06_si_el_usuario_en_authentik_no_es_la_cedula_no_se_cambia` |
| CA-07 | PWD-05 | `test_doc35_ca07_las_reglas_se_comprueban_antes_de_llamar_a_authentik` |
| CA-08 | PWD-03 | `test_doc35_ca08_un_rechazo_por_politica_se_muestra_en_espanol_sin_el_texto_de_authentik` |
| CA-09 | PWD-03, PWD-05 | `test_doc35_ca09_si_authentik_falla_todo_queda_igual` (401, 403, 404, 500 y sin conexión) |
| CA-10 | PWD-03, PWD-05 | `test_doc35_ca10_la_llave_y_la_contrasena_no_aparecen_en_ningun_lado` |
| CA-11 | PWD-05 | `test_doc35_ca11_tras_cinco_fallos_en_quince_minutos_el_sexto_no_llega_a_authentik` |
| CA-12 | PWD-04 | `test_doc35_ca12_sin_ingreso_reciente_se_pide_la_contrasena_en_authentik_y_vuelve_al_formulario` |
| CA-13 | PWD-05 | `test_doc35_ca13_sin_sesion_o_sin_proteccion_contra_falsificacion_no_se_llama_a_authentik` |
| CA-14 | PWD-06 | `test_doc35_ca14_con_la_marca_solo_se_abre_la_pantalla_de_cambio_hasta_lograrlo` |
| CA-15 | PWD-06, PWD-09 | `test_doc35_ca15_con_la_marca_sin_llave_o_sin_cuenta_ligada_entra_con_el_aviso` |
| CA-16 | PWD-02, PWD-08 | Los `test_doc35_ca16_…` de `MarcaYAprovisionamientoTest` (marca al crear la cuenta y con «Pedir cambio de contraseña») |
| CA-17 | PWD-02 | `test_doc35_ca17_aprovisionar_no_envia_contrasenas_ni_usa_la_llave_de_cambio` |
| CA-18 | PWD-09 | `test_doc35_ca18_la_pantalla_de_ingreso_dice_a_quien_pedir_ayuda` |
| CA-19 | PWD-07 | `test_doc35_ca19_quien_no_es_superadministrador_no_cambia_la_contrasena_de_emergencia` |
| CA-20 | PWD-07 | `test_doc35_ca20_la_contrasena_de_emergencia_exige_doce_confirmacion_distinta_y_la_actual` |
| CA-21 | PWD-07 | `test_doc35_ca21_tras_cinco_fallos_el_sexto_cambio_de_emergencia_se_rechaza` |
| CA-22 | PWD-07 | `test_doc35_ca22_el_cambio_de_emergencia_sirve_para_entrar_y_se_audita_sin_la_contrasena` |
| CA-23 | PWD-07 | `test_doc35_ca23_el_cambio_de_emergencia_cierra_las_demas_sesiones` |
| CA-24 | PWD-07 | `test_doc35_ca24_el_formulario_de_emergencia_solo_cambia_la_propia` |
| CA-25 | PWD-01, PWD-10 | Verificación en Pruebas (guion del plan, punto 1) |
| CA-26 | PWD-01, PWD-10, PWD-12 | Verificación en Pruebas y en Producción (punto 2; PWD-12) |
| CA-27 | PWD-10 | Verificación en Pruebas (punto 3) |
| CA-28 | PWD-10 | Verificación en Pruebas (punto 4) |
| CA-29 | PWD-10 | Verificación en Pruebas (punto 5) |
| CA-30 | PWD-10 | Verificación en Pruebas (punto 6) |

## Orden y paralelo

```
PWD-01 (Authentik, a mano) ───────────────────────────────┐
PWD-02 ─ PWD-03 ─┐                                         │
PWD-04 ──────────┴─ PWD-05 ─ PWD-06 ─┐                     │
PWD-02 ─ PWD-07 ─────────────────────┼─ PWD-09 ─ PWD-10 ───┴─ PWD-11 ─ PWD-12 ─ main
PWD-02 ─ PWD-08 ─────────────────────┘
```

**Archivos compartidos:** `routes/web.php` (PWD-04, PWD-05), `bootstrap/app.php` y
`AppServiceProvider.php` (PWD-06), `Livewire/Usuarios.php` (PWD-08), `perfil/edit.blade.php`
(PWD-07 el campo, PWD-09 la sección), `IngresoAuthentikTest.php` (PWD-04, PWD-07). José no toca
ninguno en sus tareas abiertas que se conozcan; si toca `bootstrap/app.php` (grupos de rutas), lo
que llegue segundo se acomoda.

## Solo Edwar

| Qué | Para qué | Cuándo |
|---|---|---|
| Aprobar este plan; responder P-01 a P-04 (o dejar las respuestas por defecto) | Empezar | Antes de PWD-02 |
| PWD-01 en Authentik | Confirmar endpoint y permiso (R7) | Antes de PWD-03, idealmente |
| PWD-12 | Condición de Producción (PA-09) | Antes de fusionar a `main` |
