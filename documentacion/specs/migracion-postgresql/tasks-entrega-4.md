# DOC-39, entrega 4 «Documenta en AWS»: tareas

> **Aprobada (lo comunica José, 2026-12-28)**, spec v0.24. Los pasos J4 puestos al día con el calendario del 31 de
> diciembre (spec v0.31): J4-7 se funde en el ensayo único (J25-12).

Plan: [plan-entrega-4.md](plan-entrega-4.md). Prefijo `AWS`. Pruebas en `tests/Feature/Aws/`, con nombres
`test_caNN_…`. Rama `feature/doc39-entrega4-aws`, desde `714cf68` (entrega 3 con PA-36 unida). El código
de DOC-40 se lee con `git -C C:\laragon\www\Repository_Medellin_ensayo show ef76bff:<archivo>` (**solo
lectura**) y se rehace.

Toda tarea termina con sus pruebas en SQLite (`--filter`) y Pint sobre sus archivos. Las suites completas
en los tres motores las corre la sesión principal. Una tarea por agente. Ningún agente hace commit ni
push, ni corre `docker`, ni toca VPS, AWS o GitHub. Sin llaves, números de cuenta, ARN ni IP en ningún
archivo. No hay tareas de frontend.

**Depende de la enmienda de la constitución** (plan §10): AWS-05, AWS-06 y la parte de contenedores de
AWS-08. AWS-01 a 04 y AWS-07 no.

| Tarea | Qué | Archivos | Prueba | CA | Quién | Depende de | Estado |
|---|---|---|---|---|---|---|---|
| AWS-01 | **`/health`** (plan §5.2): fuera del grupo `web` y abierta en mantenimiento; `select 1` (conexión con máximo de 5 s) y disco configurado con `exists()`; `200` o `503` sin detalle. `/up` sin cambios | `app/Http/Controllers/SaludController.php`, `bootstrap/app.php`, `config/database.php` | `SaludTest` (`test_ca48_…`): bien, sin base, sin permiso, bucket que falta, en mantenimiento, sin sesión. El disco S3 con un doble (`DiscoComoS3`); con S3 de verdad, en J4-6 | 48 | backend | Nada | **Hecha** (backend, 2026-12-28): `SaludController` (`select 1` y `exists()` en el disco; 200/503 sin detalle, motivo con `report()`), `/health` sin grupo y exceptuada del mantenimiento, `pgsql` con `PDO::ATTR_TIMEOUT => 5`. `SaludTest` 9/9 en SQLite, MariaDB y PostgreSQL (bucket que falta, con `MockHandler`). Para J4-6/J4-7: S3 y permisos reales; el rol necesita `s3:ListBucket` sobre el prefijo `salud/`; los 5 s cubren solo la conexión a la base |
| AWS-02 | **Proxies** (§5.3): confiar solo en la red de `PROXIES_CONFIABLES` | `config/repositorio.php`, `app/Providers/AppServiceProvider.php` | `ProxiesTest` (`test_ca48_…`): con la red, `https` e IP real; desde fuera, se ignoran; vacío, como hoy; el límite de la vía pública cuenta por la IP real | 48 | backend | Nada | **Hecha** (backend, 2026-12-28): `repositorio.proxies_confiables` (`PROXIES_CONFIABLES`, vacío; varias redes por coma) y `confiarEnProxies()` en `AppServiceProvider` (solo con red: `X-Forwarded-For`, `Port` y `Proto`; ni `Host` ni `Prefix`). `ProxiesTest` 6/6 en SQLite. Para J4-7: la red real del balanceador, la variable con la configuración cacheada y que solo se llegue por el balanceador |
| AWS-03 | **Programador** (§5.4): `onOneServer`; `withoutOverlapping` de 10, 10, 30 y 60 minutos; señal de fallo siempre y de éxito solo con `PROGRAMADOR_SALIDA`; `miniaturas:generar` con error si no pudo leer ninguna | `routes/console.php`, `config/repositorio.php` | `ProgramadorTest` (`test_ca12_…`): los cuatro vencimientos, las señales y ese error | 12 | backend | AWS-02 | **Hecha** (backend, 2026-12-28): `routes/console.php` con las cuatro tareas por `$programar` (`onOneServer`, candados de 10, 10, 30 y 60 min, señal «falló» siempre y «terminó bien» solo con `PROGRAMADOR_SALIDA`); `miniaturas:generar` sale con error si no pudo leer ninguna (`ArchivoNoLegible`; una foto perdida o dañada no cuenta); `repositorio.programador_salida`. `ProgramadorTest` 5/5; 298 pruebas relacionadas en SQLite; `schedule:list` igual. Para J4-3/J4-6/J4-7: `PROGRAMADOR_SALIDA` escribible en el contenedor, `LOG_LEVEL` info, caché compartida para los candados, una alarma por tarea, primera pasada de miniaturas a mano antes de encender |
| AWS-04 | **`programador:pendientes`**, solo lectura y sin datos personales | `app/Console/Commands/PendientesProgramador.php` | `PendientesTest` (`test_ca12_…`), también en MariaDB y PostgreSQL | 12 | backend | AWS-03 | **Hecha** (backend, 2026-12-28): `programador:pendientes` (solo lectura, sin datos personales, todas las dependencias); la regla sale de `Derivacion::vencidasSinAviso()` y `Marcador::abiertasVencidas()`, que usan también `derivaciones:recordar` y `turnos:cerrar-abiertas` (ahora decide cuáles están vencidas antes de cerrar la primera). `PendientesTest` 4/4 en SQLite, MariaDB y PostgreSQL; 108 pruebas relacionadas en SQLite. Falta verlo en la imagen (AWS-09) |
| AWS-05 | **Imagen** (§5.1): PHP 8.3 con Apache, ARM64, `pdo_mysql` y `pdo_pgsql`, sin siembra ni migración; `DocumentRoot` en `public/`, `mod_rewrite`, `AllowOverride All`, puerto 8080, sin `CustomLog`, errores sin `Referer`, escritura de `www-data` tras `config:cache`. El `entrypoint` respeta un `DB_CONNECTION` ya puesto (copia y CA-08) y, con argumentos, corre la orden con las variables traducidas | `docker/produccion/` (Dockerfile, `entrypoint.sh`, `apache.conf`, `php.ini`), `.dockerignore` | `ArranqueTest` (el `entrypoint` con `php` falso): `test_ca48_se_detiene_si_falta_un_dato_o_el_disco_no_es_s3`, `test_ca48_respeta_la_conexion_puesta_y_corre_la_orden_recibida`, `test_ca49_al_arrancar_no_siembra_ni_migra`. `ImagenTest` (lee los archivos): `test_ca48_la_imagen_trae_extensiones_y_limites_y_no_registra_accesos`, `test_ca49_en_docker_no_hay_llaves` (recorre `docker/`). **La imagen se construye y corre en local en AWS-09** | 48, 49 | backend | AWS-01, 02, 03 | **Hecha** (backend, 2026-12-28, sin construir la imagen): `docker/produccion/` (`Dockerfile`, `entrypoint.sh`, `apache.conf`, `php.ini`) y `.dockerignore`; no siembra ni migra al arrancar; versión por `--build-arg VERSION`; `STOPSIGNAL SIGWINCH` para Apache y las órdenes `php artisan` de hijo, que reciben `SIGTERM` (parada limpia de `schedule:work`). `ArranqueTest` e `ImagenTest` 6/6 en SQLite. La lista de lo que se comprueba construyendo va en AWS-09 |
| AWS-06 | **Flujo `aws.yml`** (§4): OIDC; `composer audit`; salta construir si la etiqueta existe; **espera a Inspector y falla sin resultado**; lista de aceptadas (alta: José; crítica: además Edwar); migración con su código de salida; servicios sin tocar cuántas tareas hay; `avisos:version` solo con `AWS_ANUNCIAR_VERSION=si`; disparo a mano y por `push` a `ensayo/aws-4`; **sin disparo por `main`**; no toca `deploy.yml`. La decisión sobre vulnerabilidades va en un guion PHP aparte | `.github/workflows/aws.yml`, `bin/revisar-vulnerabilidades.php`, `docker/produccion/vulnerabilidades-aceptadas.txt` | `FlujoAwsTest` (`test_ca49_…`: lee el archivo) y `VulnerabilidadesTest` (`test_ca49_…`: respuestas de ejemplo; sin resultado, alta sin aceptar, crítica con una sola firma, todo aceptado). **El flujo de verdad, en J4-7** | 49 | backend | AWS-05 | **Hecha** (backend, 2026-12-28, sin ejecutar el flujo): `.github/workflows/aws.yml` (OIDC; a mano o por `ensayo/aws-4`, no por `main`; `composer audit --no-dev`; no reconstruye una etiqueta que ya existe; ARM64 con `--build-arg VERSION`; espera a Inspector y sin resultado no despliega; migración con su código de salida; comprueba que cada servicio quedó en la revisión nueva; `avisos:version` solo con `AWS_ANUNCIAR_VERSION=si`), `bin/revisar-vulnerabilidades.php` y `docker/produccion/vulnerabilidades-aceptadas.txt` (vacío; una crítica pide la línea de José y la de Edwar). `FlujoAwsTest` y `VulnerabilidadesTest` 14/14 con `ImagenTest`. Acciones fijadas por commit, comprobadas contra sus etiquetas (sesión principal). `deploy.yml` sin cambios. Para J4-1/J4-2: permisos del rol y variables `AWS_*` del repositorio |
| AWS-07 | **Señal de la pasada** (§5.5): el guion publica el dato solo si las tres carpetas subieron; si publicar falla, lo anota. Vale corra quien corra (PA-43 abierta) | `bin/subir-archivos-s3.sh`, `docs/ARCHIVOS-S3.md`, `tests/Feature/ArchivosS3/SubidaTest.php` | `test_ca55_la_pasada_avisa_solo_si_todo_subio`, con `aws` falso. La alarma, en J4-6 | 55 | backend | Nada | **Hecha** (backend, 2026-12-28): `aws cloudwatch put-metric-data` (`Documenta` / `PasadaCorrecta`) solo si ninguna carpeta falló; si publicar falla, se anota y la pasada sigue bien. Dos pruebas `test_ca55_…` nuevas en `SubidaTest`; `ArchivosS3` 114/114. Para J4-5: `cloudwatch:PutMetricData` con condición de espacio `Documenta`; J4-6: alarma de 26 h con la falta de datos como incumplimiento; la copia de `root` se reinstala a mano |
| AWS-08 | **Guía:** variables y secretos por nombre, permisos del rol, servicios, conexiones, **alarmas de CA-29 y CA-55**, registros (30 días, sin direcciones), encendido de las tareas, migración incompatible (P4-22) y vuelta atrás. Sin valores | `docs/DESPLIEGUE-AWS.md` | `ImagenTest`: `test_ca49_la_guia_no_trae_ip_arn_ni_llaves`, `test_ca29_la_guia_nombra_cada_alarma` y `test_ca55_la_guia_trae_la_alarma_de_la_pasada`. El contenido lo revisa `qa` | 12, 29, 49, 50 | backend | AWS-01 a 07 | **Hecha** (backend, 2026-12-28): `docs/DESPLIEGUE-AWS.md` (variables y secretos por servicio, variables del repositorio, permisos de los roles, servicios con el programador en cero tareas, alarmas una por una, encendido tras el corte y vuelta atrás; sin valores). Tres pruebas nuevas en `ImagenTest` (CA-49, CA-29, CA-55), 5/5. Vacíos del plan, sin resolver: valor de `PROGRAMADOR_SALIDA`, registros de RDS frente a §10, despliegue a mano de P4-22, y los datos que faltan (PA-37, P4-17, umbrales, destinatarios, espera del balanceador) |
| AWS-10 | **Solo construir** (plan §4.1, P4-22): con la variable del repositorio `AWS_SOLO_CONSTRUIR=si` el flujo construye, sube y revisa, y no registra definiciones, no migra, no toca servicios ni anuncia | `.github/workflows/aws.yml` | `FlujoAwsTest`: `test_ca49_solo_construir_no_migra_ni_actualiza_los_servicios` | 49 | backend | AWS-06 | **Hecha** (backend, 2026-12-28, sin ejecutar el flujo): con `AWS_SOLO_CONSTRUIR=si` (sin distinguir mayúsculas) el flujo construye, sube y revisa, y termina ahí; cualquier valor que no sea vacío, `si` o `no` lo detiene antes de construir. Pruebas en `FlujoAwsTest`. En el mismo encargo, dos ajustes de AWS-06: ningún trabajo amplía `permissions`, y la lista `filter` de Composer 2.10 detiene (cada entrada cuenta como crítica). `qa`: lista |
| AWS-09 | **Verificación:** las tres suites y Pint (sesión principal); **construir la imagen con `docker` en local y correrla con PostgreSQL y datos inventados**, como la del ensayo 3: arranca, `/up`, `/health`, sin siembra al arrancar, `db:seed --force` a mano y entrada con ese usuario por el formulario (plan §5.8), sin registro de acceso, `.htaccess` actúa, `programador:pendientes`, `schedule:list` y la señal en la salida (sesión principal). Resultados aquí. ARM64 y S3 de verdad quedan para J4-7 |  | **Tarea de verificación, sin prueba automatizada:** cada punto de la columna «Qué» se anota aquí con la orden usada y lo que salió | 12, 48, 49 | sesión principal | Todas | **Hecha** (sesión principal, 2026-12-28). Imagen amd64 `doc39-aws09:prueba`, construida desde el índice que se guarda (árbol `6bcf732`), con PostgreSQL 18 local y un S3 falso (`adobe/s3mock`; MinIO ya no se publica en abierto). **Arranque:** solo cachés y Apache, sin migrar ni sembrar (0 tablas); `/up` 200; `/health` 200. **`/health`:** sin S3, 503 en 11,9 s; sin base (nombre que no resuelve), 503 en 15,6 s; vuelve a 200 al volver. **Migración** como tarea suelta (`php artisan migrate --force`): salida 0, 69 migraciones; la segunda dice «Nothing to migrate». **Primer usuario** (§5.8, sin prefijo): `php artisan db:seed --force` sale con 0; entrada por el formulario: `/ingresar` → `/inicio` → `/documentos` 200. El usuario sembrado no queda con `debe_cambiar_password`: el cambio en la primera entrada es a mano (paso 3 ter). **Registros:** ninguna línea de acceso; errores de Apache sin IP; trazas sin argumentos. **Errores:** 404 sin traza; `/.env` y `/composer.json` 404; `/.htaccess` 403 (actúa); POST sin token 419. **Límites:** 150 MB llegan a la aplicación (419 sin token) y 180 MB dan 413 (`post_max_size` 170M, `upload_max_filesize` 30M, 50 archivos, 512M). **Imagen:** `intl`, `zip`, `gd`, `pdo_mysql`, `pdo_pgsql`, `xmlreader` y OPcache; sin `gcc`; CSS de 75,38 kB y 684,55 kB; sin `.env`, `.git`, `tests` ni `documentacion` (sí `CLAUDE.md`, `docs/`, `docker/` y `bin/`, fuera de `public/`). **Programador:** `programador:pendientes` sale con 0 y sin datos personales; `schedule:list` muestra las cuatro tareas; `schedule:work` con `PROGRAMADOR_SALIDA=/proc/1/fd/1` escribe «Tarea programada derivaciones:recordar: terminó bien.» y la de `miniaturas:generar`. **Parada:** `docker stop` del programador sale con 0 (0 s) y la web con 0 (6 s, `SIGWINCH`). **Mantenimiento:** `php artisan down` desde otra tarea pone la web en 503 con `/health` y `/up` en 200; `up` lo devuelve. **Suites:** SQLite 1714/0/26, MariaDB 1714/0/9, PostgreSQL 1714/0/1; Pint sin observaciones nuevas. **`composer audit` del lock (2026-12-28):** 3 altas en `egulias/email-validator` 4.0.4 y 2 medias (`league/commonmark` 2.11.5, `masterminds/html5` 2.13.0); el flujo se detendría hasta actualizar o aceptarlas. Sin comprobar aquí: ARM64, S3 y RDS de verdad, y el flujo (J4-7) |

## Orden y paralelismo

1. En paralelo: AWS-01, AWS-02 y AWS-07. AWS-03 después de AWS-02 (mismo archivo de configuración).
2. AWS-04 después de AWS-03.
3. AWS-05 → AWS-06 → AWS-10.
4. AWS-08 (lo que corrige `qa` sigue al plan; lo de `AWS_SOLO_CONSTRUIR`, después de AWS-10) y, al final, AWS-09.

**Pasadas de `qa`, cada una antes de su commit local (sin push):** 1 (AWS-01 a 04), 2 (AWS-05 y 06),
3 (AWS-07 y 08) y final (AWS-09).

## Pasos de José y de quien administra AWS, en orden

Ningún agente los hace. El orden frente a las entregas 2 y 5, con los snapshots manuales del VPS (J25-15 y
J25-23), está en `tasks-entregas-2-y-5.md`.

| Paso | Qué | Quién | CA | Depende de |
|---|---|---|---|---|
| J4-1 | Confirmar si la cuenta permite OIDC (lo pregunta José); proveedor, rol de despliegue (que admita `main`), registro de imágenes e Inspector | AWS | 49 | |
| J4-2 | Variables del repositorio en GitHub, sin llaves. `AWS_ANUNCIAR_VERSION` sin poner | José | 49 | J4-1 |
| J4-3 | Servicios web y programador (**cero tareas**), balanceador con `/up`, secretos a mano con una `APP_KEY` propia del ensayo, certificado y redirección a HTTPS; DNS de validación y subdominio en Hostinger (José); entrada solo para quien prueba; los dos tokens de Authentik vacíos | AWS y José | 48, 51 | Costo (P4-17) |
| J4-4 | Base: cuenta sin acceso a PQRSD, límite de conexiones (100 en producción y 60 en ensayo), las tres bases (`<base_ensayo>`, `<base_prod>`, `<base_prod_2>`), respaldos y restauración (abajo) | AWS | 50 | PA-37 (límites decididos por José, 2026-12-30; restauración, sin decir) |
| J4-5 | Identidad del VPS: `usuarios-hc/*`, `cierres/*` (P-1 del plan de la entrega 3) y publicar la señal | AWS | 47, 55 | AWS-07 |
| J4-6 | Alarmas, canal, registros a 30 días, registros de balanceador y cortafuegos apagados, alerta de gasto (abajo) | AWS; José elige destinatarios | 29, 48, 50, 55 | J4-3 |
| J4-7 | **Ya no es un paso aparte:** sus comprobaciones sin siembra ni programador van en J25-12 (jue 31, 12:00), sobre `<base_ensayo>` (abajo) | José y AWS | 48, 49 | J25-11 (la imagen) y J25-5 |
| J4-10 | **Registros de RDS:** apagarlos solo para las cuentas de Documenta (decisión de José, PA-54); si RDS no lo permite, vuelve a decidir. **Propuesta, pendiente de José:** que AWS diga por escrito qué apagó y probarlo con un error provocado. Hasta entonces no se activa la exportación a CloudWatch ni las consultas lentas. Va **antes del primer ensayo con copia real** | AWS; decide José | 29 | PA-54 |
| J4-9 | **Antes de copiar en el corte:** `<base_prod>` solo migrada y vacía (`avisos` incluida), nadie ha entrado, `AWS_ANUNCIAR_VERSION` sin poner; en `si` cuando la copia esté verificada | José | 54 | La ventana |
| J4-8 | **Después del corte, la primera semana como mucho:** probar las tareas **antes de encenderlas** (abajo; CAL-41), miniaturas, `programador:pendientes`, aviso a Coordinación, encender y mirar la primera hora | José y AWS | 12, 55 | El corte |

Cada resultado se anota en el informe (fecha, quién y qué salió), sin datos personales ni valores de la
cuenta.

**J4-4, base (CA-50)**

| # | Paso | Se espera |
|---|---|---|
| 1 | Con la cuenta de Documenta, intentar abrir la base de PQRSD, y al revés | Los dos se rechazan |
| 2 | Contar tres tablas, restaurar el respaldo en una instancia aparte, sacar solo la base de Documenta y cargarla en una nueva, reponiendo y comprobando permisos, límite y `jit` como en el plan, §4.1 | Coinciden; PQRSD sin tocar y sin poder abrir la base nueva; duración anotada |
| 3 | Pisar y borrar un archivo inventado del bucket de pruebas y recuperar la versión anterior | Vuelve idéntico |

**J4-6, alarmas y gasto (CA-29, CA-48, CA-50, CA-55)**

| # | Paso | Se espera |
|---|---|---|
| 1 | Quitar el permiso sobre el bucket, pedir `/health` y devolverlo | `503` sin detalle y correo de la alarma; después `200` |
| 2 | Cortar la base, pedir `/health` y `/up`, y devolverla | `/health` `503` y alarma; `/up` `200` y AWS no reemplaza tareas |
| 3 | Detener el servicio web un momento | Alarma de sitio caído |
| 4 | Bajar por un momento los umbrales de gasto, espacio y conexiones | Llega cada aviso; se dejan los definitivos |
| 5 | Publicar la señal de la pasada y dejar de publicarla 26 horas | Salta la alarma (CA-55) |
| 6 | Revisar plazo de registros y que nadie registre direcciones | 30 días; solo AWS y José; sin registros de acceso |

**Lo que queda de J4-7, dentro de J25-12** (jue 31; sobre la copia, sin siembra ni programador)

| # | Paso | Se espera |
|---|---|---|
| 1 | Las dos corridas de `aws.yml` sobre el mismo commit: la del mié 30 con `AWS_SOLO_CONSTRUIR=si` y la de las 6:00 sin ella | La segunda no reconstruye y despliega; ningún aviso de versión |
| 2 | Leer Inspector y `composer audit` | Ninguna alta o crítica fuera de la lista aceptada |
| 3 | Antes de cargar la copia: pedir `/up` desde una dirección no permitida (nadie entra antes de la copia: el ingreso escribe auditoría) | No entra. Si entra, no se copia |
| 4 | Provocar un error y mirar pantalla y registros | Sin detalle; en CloudWatch no aparece `/t/`, `/d/`, `/c/`, `/s/`, `/enviar/`, firmas ni búsquedas |
| 5 | 300 archivos inventados en varias tandas, incluida una de 150 MB; ZIP y Excel más grandes | Llegan los 300; nada se corta; tiempos anotados |
| 6 | Entrar por `http://`, abrir un enlace firmado, mirar la IP en la auditoría | Redirige a `https`; abre; IP de quien prueba |

**Las tareas programadas, en J4-8** (después del corte y antes de encenderlas). **Propuesta, pendiente de
José:** una base aparte (`<base_imagen>`) con datos inventados, nunca producción; el programador apunta ahí,
corre cada tarea una vez, se detiene a mitad y vuelve al vencer su candado, y salta la alarma al faltar la
señal (CA-12, CA-55). Al terminar vuelve a 0 y AWS lo devuelve a la base de producción antes de encenderlo.
`db:seed --force` (plan §5.8) solo sobre `<base_imagen>`.

**Queda sin probar:** volver a una imagen anterior (no hay segundo commit ni hora en el calendario) y la
reversión automática de ECS ante un despliegue que falle.
