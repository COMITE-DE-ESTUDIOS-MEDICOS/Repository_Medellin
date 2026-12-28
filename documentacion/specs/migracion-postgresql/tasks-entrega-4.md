# DOC-39, entrega 4 «Documenta en AWS»: tareas

> **Aprobada (lo comunica José, 2026-12-28)**, spec v0.24.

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
| AWS-09 | **Verificación:** las tres suites y Pint (sesión principal); **construir la imagen con `docker` en local y correrla con PostgreSQL y datos inventados**, como la del ensayo 3: arranca, `/up`, `/health`, sin siembra al arrancar, `db:seed --force` a mano y entrada con ese usuario por el formulario (plan §5.8), sin registro de acceso, `.htaccess` actúa, `programador:pendientes`, `schedule:list` y la señal en la salida (sesión principal). Resultados aquí. ARM64 y S3 de verdad quedan para J4-7 |  | **Tarea de verificación, sin prueba automatizada:** cada punto de la columna «Qué» se anota aquí con la orden usada y lo que salió | 12, 48, 49 | sesión principal | Todas | Pendiente |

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
| J4-1 | Confirmar si la cuenta permite OIDC (lo pregunta José); proveedor, rol de despliegue (que admita `main` y `ensayo/aws-4`), registro de imágenes e Inspector | AWS | 49 | |
| J4-2 | Variables del repositorio en GitHub, sin llaves. `AWS_ANUNCIAR_VERSION` sin poner | José | 49 | J4-1 |
| J4-3 | Servicios web y programador (**cero tareas**), balanceador con `/up`, secretos a mano con una `APP_KEY` propia del ensayo, certificado y redirección a HTTPS; DNS de validación y subdominio en Hostinger (José); entrada solo para quien prueba; los dos tokens de Authentik vacíos | AWS y José | 48, 51 | Costo (P4-17) |
| J4-4 | Base: cuenta sin acceso a PQRSD, límite de conexiones, respaldos y restauración (abajo) | AWS | 50 | PA-37 |
| J4-5 | Identidad del VPS: `usuarios-hc/*`, `cierres/*` (P-1 del plan de la entrega 3) y publicar la señal | AWS | 47, 55 | AWS-07 |
| J4-6 | Alarmas, canal, registros a 30 días, registros de balanceador y cortafuegos apagados, alerta de gasto (abajo) | AWS; José elige destinatarios | 29, 48, 50, 55 | J4-3 |
| J4-7 | **Ensayo de la imagen de producción** (abajo), sin datos reales | José y AWS | 12, 48, 49 | J4-1 a J4-6; AWS-09; **`push` autorizado** |
| J4-10 | **Registros de RDS:** aplicar lo que José decida en PA-54. Hasta entonces no se activa la exportación a CloudWatch ni las consultas lentas. Va **antes del primer ensayo con copia real** | AWS; decide José | 29 | PA-54 |
| J4-9 | **Antes de copiar en el corte:** `<base_prod>` solo migrada y vacía (`avisos` incluida), nadie ha entrado, `AWS_ANUNCIAR_VERSION` sin poner; en `si` cuando la copia esté verificada | José | 54 | La ventana |
| J4-8 | **Después del corte, la primera semana como mucho:** miniaturas, `programador:pendientes`, aviso a Coordinación, encender y mirar la primera hora | José | 12 | El corte |

Cada resultado se anota en el informe (fecha, quién y qué salió), sin datos personales ni valores de la
cuenta.

**J4-4, base (CA-50)**

| # | Paso | Se espera |
|---|---|---|
| 1 | Con la cuenta de Documenta, intentar abrir la base de PQRSD, y al revés | Los dos se rechazan |
| 2 | Contar tres tablas, restaurar el respaldo en una instancia aparte, sacar solo la base de Documenta y cargarla en una nueva | Coinciden; PQRSD sin tocar; duración anotada |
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

**J4-7, ensayo (CA-12, CA-48, CA-49)**

| # | Paso | Se espera |
|---|---|---|
| 1 | Publicar `ensayo/aws-4` y dejar correr el flujo; repetirlo sobre el mismo commit | Desplegado; la segunda vez no reconstruye; ningún aviso de versión |
| 2 | Leer Inspector y `composer audit` | Ninguna alta o crítica fuera de la lista aceptada |
| 3 | Desplegar un segundo commit y volver a la revisión anterior | Responde en las dos; el despliegue no crea cuentas |
| 3 bis | **Antes de sembrar:** abrir desde una dirección no permitida | No entra. Si entra, no se siembra |
| 3 ter | **Primer usuario y datos** (plan §5.8): tarea suelta `db:seed --force`, solo sobre `<base_imagen>`; entrar por el formulario y **cambiar la contraseña en esa primera entrada**, desde el perfil; crear a mano los datos inventados | Entra el superadministrador de demostración; con la contraseña ya cambiada; los pasos 4 a 8 tienen con qué probarse |
| 4 | Provocar un error y mirar pantalla y registros | Sin detalle; en CloudWatch no aparece `/t/`, `/d/`, `/c/`, `/s/`, `/enviar/`, firmas ni búsquedas |
| 5 | 300 archivos en varias tandas, incluida una de 150 MB; ZIP y Excel más grandes | Llegan los 300; nada se corta; tiempos anotados |
| 6 | Entrar por `http://`, abrir un enlace firmado, mirar la IP en la auditoría | Redirige a `https`; abre; IP de quien prueba |
| 7 | Con datos de demostración o inventados (**nunca la copia real**): encender una tarea del programador, verlas correr, detenerla a mitad y apagarlo; tokens de Authentik vacíos | Cada una corre una vez; vuelve al vencer su candado; salta la alarma al faltar la señal; queda en cero |
| 8 | Subir unas fotos inventadas y correr `miniaturas:generar` como tarea suelta | Quedan sus miniaturas |
