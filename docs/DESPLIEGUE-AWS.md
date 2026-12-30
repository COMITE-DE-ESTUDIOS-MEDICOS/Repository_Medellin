# Documenta en AWS: despliegue y operación

Para quien administra AWS y para José. Parte de DOC-39, entrega 4 (CA-12, CA-29, CA-48, CA-49, CA-50 y
CA-55). El plan está en `documentacion/specs/migracion-postgresql/plan-entrega-4.md` y los pasos J4-1 a
J4-10, en `tasks-entrega-4.md`, en la misma carpeta.

> **Esta guía no autoriza a operar.** Los pasos en AWS, en GitHub y en el VPS los dan José y quien
> administra AWS. Usar este despliegue como producción depende además de las enmiendas a la constitución
> (plan §10).

**Aquí no van valores.** Ni llaves, ni contraseñas, ni identificadores de la cuenta, ni direcciones,
ni dominios. Lo que va entre `< >` es un marcador.

## 1. Qué corre

Una sola imagen (`docker/produccion/`, PHP 8.3 con Apache, ARM64) para tres usos:

| Uso | Orden de la tarea | Cuántas |
|---|---|---|
| Servicio web `<servicio-web>` | Ninguna: la de la imagen (Apache, puerto 8080) | Dos de 1 vCPU y 8 GB; se abre con una (P4-17; José, 2026-12-30) |
| Servicio del programador `<servicio-programador>` | `php artisan schedule:work` | **Cero hasta después del corte**; luego una |
| Tarea suelta (migración y órdenes a mano) | La orden sola, por ejemplo `php artisan migrate --force` | Se corre y termina |

- **La orden va sin prefijo.** La imagen ya entra por `entrypoint.sh`: no se escribe delante.
- Al arrancar, `entrypoint.sh` comprueba las variables, genera las cachés y corre la orden. **No migra ni
  siembra.** Si falta un dato, se detiene y el registro dice cuál.
- La migración es un paso del flujo de despliegue, con la definición de tarea del servicio web: lleva sus
  mismas variables y secretos. Las órdenes a mano usan esa misma definición.
- El nombre del contenedor `<contenedor>` es el mismo en las dos definiciones (web y programador).

## 2. Variables y secretos de la tarea

Se ponen en las definiciones de tarea y en el almacén de secretos de AWS. **Nunca en la imagen, el
repositorio ni GitHub.** La tarea no lleva `AWS_ACCESS_KEY_ID` ni `AWS_SECRET_ACCESS_KEY`: entra a AWS
con su rol.

### 2.1 Las que la imagen deja fijas (no se ponen)

`APP_ENV` (producción), `APP_DEBUG` (apagado) y `LOG_CHANNEL` (`stderr`, o sea CloudWatch). Aunque la
tarea traiga otro valor, la imagen los reemplaza.

### 2.2 Secretos (web, programador y tarea suelta)

| Nombre | Nota |
|---|---|
| `APP_KEY` | Puesta a mano. Producción usa **la misma de hoy**; el ensayo de esta entrega, una propia |
| `DB_PASSWORD` | La de la cuenta de Documenta en la base |
| `AUTHENTIK_CLIENT_SECRET` | Ingreso con Authentik |
| `AUTHENTIK_API_TOKEN` | **Vacío en los ensayos**: así no se escribe en el Authentik de producción |
| `AUTHENTIK_PASSWORD_TOKEN` | **Vacío en los ensayos**, por lo mismo |

### 2.3 Variables (web, programador y tarea suelta)

| Nombre | Qué pone |
|---|---|
| `APP_NAME` | El nombre que se ve en la pestaña, como hoy |
| `APP_URL` | La dirección `https` del sitio |
| `DB_HOST` | La dirección de la base |
| `DB_PORT` | Solo si no es el de PostgreSQL por defecto |
| `DB_NAME` (o `DB_DATABASE`) | La base de Documenta |
| `DB_USER` (o `DB_USERNAME`) | La cuenta de Documenta |
| `DB_SSLMODE` | `require` |
| `REPOSITORIO_DISCO` | `s3`. Con otro valor la tarea no arranca: el disco del contenedor se pierde |
| `S3_BUCKET` (o `AWS_BUCKET`) | El bucket de archivos |
| `AWS_REGION` (o `AWS_DEFAULT_REGION`) | La región del bucket |
| `APP_TIMEZONE` | `America/Bogota`, y la imagen la pone si falta. **Tiene que ser la misma de producción en el VPS** (PA-12; se lee con `config:show app.timezone`, [MUDANZA-AWS.md](MUDANZA-AWS.md) §2.4) |
| `APP_LOCALE` | `es`; la imagen lo pone si falta |
| `APP_MAINTENANCE_DRIVER` | `cache` |
| `APP_MAINTENANCE_STORE` | `database`, para que el mantenimiento valga en todos los contenedores |
| `CACHE_STORE` | `database`: la caché compartida de la que cuelgan los candados de las tareas y el límite de la vía pública |
| `SESSION_DRIVER` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `PROXIES_CONFIABLES` | La red del balanceador (varias, por coma). Vacía, no se confía en nadie: los enlaces firmados salen en `http` y todas las visitas traen la IP del balanceador |
| `LOG_LEVEL` | `info`. Con un nivel más alto no salen las líneas de éxito de las tareas |
| `AUTHENTIK_BASE_URL`, `AUTHENTIK_CLIENT_ID`, `AUTHENTIK_REDIRECT_URI`, `AUTHENTIK_GRUPO_ID` | Ingreso con Authentik |

`DB_CONNECTION` no se pone: la imagen usa `pgsql`. Solo la tarea que compara contra el clon lo pone en
`mariadb`.

### 2.4 Solo en el programador

| Nombre | Qué pone |
|---|---|
| `PROGRAMADOR_SALIDA` | La ruta de la salida del proceso principal del contenedor (en Linux suele ser `/proc/1/fd/1`; se confirma que se puede escribir en J4-7). **Sin ella no hay líneas de éxito y las alarmas de las tareas avisan siempre** |

En el web, la tarea suelta y el VPS no se pone.

## 3. GitHub: variables del repositorio para `aws.yml`

En Settings, Secrets and variables, Actions, **Variables**. No hay secretos ni llaves: GitHub asume un rol
de AWS por OIDC.

| Variable | Qué pone | Obligatoria |
|---|---|---|
| `AWS_ROL` | El identificador completo del rol de despliegue | Sí |
| `AWS_REGION` | La región | Sí |
| `AWS_REGISTRO` | El nombre del repositorio de imágenes `<registro>` en ECR (el nombre, no la dirección) | Sí |
| `AWS_CLUSTER` | El grupo de contenedores `<cluster>` | Sí |
| `AWS_SERVICIO_WEB` | `<servicio-web>` | Sí |
| `AWS_SERVICIO_PROGRAMADOR` | `<servicio-programador>` | Sí |
| `AWS_CONTENEDOR` | `<contenedor>` | Sí |
| `AWS_SUBREDES` | Las subredes de la tarea suelta, separadas por coma | Sí |
| `AWS_GRUPO_SEGURIDAD` | El grupo de seguridad de la tarea suelta | Sí |
| `AWS_GRUPO_DESTINO` | El identificador completo del grupo de destino del balanceador | Sí |
| `AWS_IP_PUBLICA` | `ENABLED` si la tarea suelta necesita IP pública; sin poner, `DISABLED` | No |
| `AWS_URL_PUBLICA` | La dirección del sitio, para pedir `/health` al terminar. **Sin poner en el ensayo** (la entrada no es pública). En producción, **sin poner hasta que el DNS apunte a AWS** (antes, `/health` contestaría el VPS; la dirección propia del balanceador no sirve: certificado de otro nombre, o una redirección que cuenta como bien); después, `https://<dominio>` ([MUDANZA-AWS.md](MUDANZA-AWS.md) §2.6, 00:00) | No |
| `AWS_RUNNER` | `ubuntu-latest` si el plan de GitHub no da runner ARM (construye con emulación, más lento) | No |
| `AWS_ANUNCIAR_VERSION` | `si` para que cada despliegue anuncie la versión. **Sin poner hasta que la copia del corte esté verificada** (ver §9) | No |
| `AWS_SOLO_CONSTRUIR` | `si` para una migración incompatible (§10) y el miércoles 30 en la noche, para dejar la imagen del corte sin desplegar ([MUDANZA-AWS.md](MUDANZA-AWS.md) §2.4): el flujo construye, sube y revisa la imagen y termina ahí, sin registrar definiciones, migrar, tocar los servicios ni anunciar. Se quita al terminar. Solo admite vacío (sin poner), `si` o `no`, sin distinguir mayúsculas: cualquier otro valor detiene el flujo antes de construir | No |

**Cuándo corre:** al publicar la rama `ensayo/aws-4` o a mano. El botón de «a mano» solo aparece en GitHub
cuando el archivo del flujo ya está en la rama principal. **No corre por `main`:** ese disparo llega con la
entrega 5 (COR-08), junto con el fin del despliegue al VPS. `deploy.yml` sigue igual.

**Qué hace:** `composer audit`; construye la imagen (si la etiqueta del commit ya está, no la reconstruye);
espera a Inspector y **sin resultado no despliega**; se detiene con una vulnerabilidad alta o crítica que no
esté en `docker/produccion/vulnerabilidades-aceptadas.txt` (las altas las firma José; las críticas, además
Edwar; la fecha de cada firma es la de hoy en Bogotá o una anterior, y una fecha posterior o una línea mal
escrita detienen el despliegue); migra; actualiza los dos servicios sin cambiar cuántas tareas tiene cada
uno; y comprueba que quedaron en la versión nueva y que el balanceador ve sanas las tareas.

**Con el web en 0 tareas** (CA-57) no mira el balanceador ni pide `/health`: comprueba que los dos servicios
quedaron en la versión nueva, lo avisa en la salida y termina en verde. **Ese verde no prueba que la tarea
arranque.** Lee cuántas tareas pide el web antes de esperar y después: solo se salta eso si las dos veces son
0, y si alguna no se puede saber, falla. Un `main` que todavía no tenga este cambio
(COR-09) termina en rojo con el web en 0, en «Esperar y comprobar la version en servicio», con «El balanceador
no ve sanas las tareas.».

**También detiene que la lista `filter` de Composer (paquetes maliciosos) no se pueda revisar:**

- el flujo exige **Composer 2.10 o posterior** antes del `audit`, porque sin eso esa lista no existe; si no
  puede leer la versión, también se detiene;
- se detiene si `composer.json` trae **`config.policy`**, porque con ella Composer oculta entradas de esa
  lista sin dejarlas en el JSON;
- se detiene también si una entrada de `repositories` trae **`"filter": false`**, que apaga esa lista sin
  pasar por `config.policy`.

Para la primera corrida, los dos servicios ya tienen que existir, cada uno con su definición de tarea.
Conviene que el web tenga una tarea: sin tarea el flujo termina en verde, sin probar que la aplicación
arranque.

## 4. Permisos

### 4.1 Rol de despliegue (el que asume GitHub)

Solo lo puede asumir este repositorio desde las ramas permitidas: antes del corte, `main` y `ensayo/aws-4`;
**antes del corte se le quita la del ensayo**.

| Servicio | Acciones | Límite |
|---|---|---|
| ECR | `ecr:GetAuthorizationToken` | No admite limitar por recurso |
| ECR | `ecr:DescribeRepositories`, `ecr:DescribeImages`, `ecr:DescribeImageScanFindings`, `ecr:BatchCheckLayerAvailability`, `ecr:BatchGetImage`, `ecr:InitiateLayerUpload`, `ecr:UploadLayerPart`, `ecr:CompleteLayerUpload`, `ecr:PutImage` | Solo `<registro>` |
| Inspector | `inspector2:ListCoverage`, `inspector2:ListFindings` | Para leer los hallazgos; se confirma en la primera corrida |
| ECS | `ecs:DescribeServices`, `ecs:UpdateService` | Los dos servicios |
| ECS | `ecs:DescribeTaskDefinition`, `ecs:RegisterTaskDefinition` | |
| ECS | `ecs:RunTask`, `ecs:DescribeTasks` | `<cluster>` y las definiciones de Documenta |
| Balanceador | `elasticloadbalancing:DescribeTargetHealth` | |
| IAM | `iam:PassRole` | **Solo** los roles de esas definiciones (el de la tarea y el de ejecución), y solo hacia `ecs-tasks.amazonaws.com` |

**Si la cuenta no permite OIDC:** se pide a quien la administra que cree el proveedor una vez; si no puede,
un usuario de IAM que solo sepa subir la imagen y desplegar, con llaves en los secretos de un ambiente de
GitHub y cambio cada 90 días (PA-35). Eso no está construido.

### 4.2 Rol de la tarea (la aplicación)

Sin llaves y solo sobre su bucket `<bucket>`:

| Prefijo | `s3:GetObject` | `s3:PutObject` | `s3:DeleteObject` | Para qué |
|---|---|---|---|---|
| `documentos/*` | Sí | Sí | Sí | Versiones. Solo se borra lo recién subido cuando la operación falla |
| `usuarios-hc/*` | Sí | Sí | Sí | Fotos de fichas. Igual: solo lo recién escrito si falla |
| `miniaturas/*` | Sí | Sí | No | Miniaturas de los Excel |
| `cierres/*` | Sí | Sí | No | Hoy solo se leen; escribir es para cuando se generen |
| `salud/*` | Sí | No | No | `/health` |

- **Sin `s3:GetObject` sobre `salud/*`, `/health` da `503` sin parar.**
- **`s3:ListBucket` sobre el bucket, sin condición por prefijo.** El bucket es solo de Documenta, y con una
  condición `s3:prefix` un archivo que no está puede responder 403 en vez de 404. Que `/health` dé `200`
  con la política definitiva se confirma en J4-7.
- En el bucket definitivo, además la llave de cifrado, incluido `kms:Decrypt`. El rol del ensayo no la tiene.

El rol de ejecución de ECS (distinto) baja la imagen, escribe los registros y lee los secretos de §2.2.

### 4.3 Identidad del VPS (la pasada de archivos)

- Subir y listar en `documentos/*`, `usuarios-hc/*` y `cierres/*`. **Nunca borrar ni leer.** Solo desde la
  IP del VPS y con vencimiento.
- `cloudwatch:PutMetricData`, limitado al espacio `Documenta` (condición `cloudwatch:namespace`). Ver
  `docs/ARCHIVOS-S3.md`.

## 5. Servicios, red y archivos

- **Web:** puerto 8080. **El balanceador comprueba `/up`, no `/health`**: con `/health`, una caída de S3
  haría que AWS reemplazara todas las tareas. Reversión automática de un despliegue fallido.
- **`/health`:** mira la base y el bucket; responde `200` o `503` sin detalle, el motivo queda en el
  registro, y sigue abierto en mantenimiento. Es la que vigila la alarma. No comprueba la llave de cifrado.
  Es público y sin límite de peticiones, y cada visita consulta la base y el bucket: si hay que frenarlo, en
  el cortafuegos.
- **Programador:** existe con **cero tareas**. Se despliega sin solapar (primero detiene y después arranca:
  mínimo sano 0 %, máximo 100 %) y con proceso de inicio, para que la señal de parada llegue.
- **Balanceador:** HTTPS con certificado, redirección de HTTP a HTTPS y espera por encima de la descarga ZIP
  más grande medida (PA-30). Si hay cortafuegos web, que no rechace las cargas de 150 MB.
- **Parada:** Fargate corta a los 30 s; se puede subir a 120. Desplegar fuera del cambio de turno y de las
  horas de reportes.
- **Entrada en los ensayos:** solo las direcciones de quien prueba, con base y bucket de ensayo.
- **DNS:** lo administra José en Hostinger: validación del certificado y el cambio del corte (el
  subdominio del ensayo no se usa; José, 2026-12-30).
- **Red:** la tarea sale hacia S3 y Authentik.
- **Imágenes:** registro con etiquetas que no se sobrescriben e Inspector activado.
- **Bucket:** privado, cifrado, con versiones y sin borrado automático; el de ensayo, aparte.

## 6. Base de datos

- PostgreSQL en la instancia que se comparte con PQRSD. Documenta tiene **su base y su cuenta, que no abren
  las de PQRSD, ni al revés** (J4-4).
- La cuenta de Documenta puede crear la extensión `unaccent` en su base: la pide una migración.
- Respaldos, y **restauración probada**: restaurar en una instancia aparte y sacar solo la base de
  Documenta. Los archivos se prueban recuperando una versión anterior en el bucket.
- La base se crea vacía y solo con `php artisan migrate`.

### Conexiones (PA-12, PA-37)

| Quién | Cuántas |
|---|---|
| Cada tarea web | 20 (los 20 procesos de Apache) |
| Programador | Unas 5 |
| A mano (migración, tareas sueltas) | 5 |

| Tareas web a la vez | Conexiones de Documenta |
|---|---|
| 2 | 50 |
| 4 (dos tareas, **durante un despliegue**) | 90 |

- Lo que cabe es `max_connections` **menos lo que use PQRSD** y las reservadas de PostgreSQL y de RDS.
- La cuenta de Documenta lleva un límite de conexiones `<limite>`, y el servicio web, un tope de tareas
  extra al desplegar que no lo pase.
- **Decidido por José (2026-12-30):** 100 conexiones en producción y 60 en ensayo (PA-37), y dos tareas web de
  1 vCPU y 8 GB, abriendo con una (P4-17). **Sin decir:** cuándo se enciende la segunda. El pico real de
  conexiones de producción sigue sin dato (PA-12).
- Si se agotan, todas las pantallas dan error, también la de entrar.

## 7. Registros

- **No queda registro de las direcciones visitadas**: llevan códigos de enlaces (que valen como
  contraseñas) y búsquedas con nombre o cédula.
  - Apache: sin registro de acceso (así viene la imagen).
  - Balanceador: **registros de acceso apagados**.
  - Cortafuegos web, si lo hay: sin registro y sin muestras de peticiones. Si se necesita registro,
    ocultando la ruta, la cadena de consulta, `Cookie` y `Referer`.
- Los errores de la aplicación pueden traer cédulas y quedan sin enmascarar: grupos de registros con
  **30 días** de plazo y a la vista **solo de quien administra AWS y de José**.
- **Registros de la base en RDS: sin decidir (PA-54).** Hasta que José responda, **no se activa la
  exportación de los registros de RDS a CloudWatch ni las consultas lentas, y no se hace el primer ensayo
  con copia real**. Con la respuesta, J4-10.

## 8. Alarmas

Sobre producción, a un canal por correo. Los destinatarios los elige José y no van al repositorio. Las
crea quien administra AWS (J4-6). `<umbral>` es una cifra por decidir.

| Alarma | Salta cuando | Cómo se mide | Notas |
|---|---|---|---|
| **Salud** | `/health` responde `503` o no responde | Comprobación desde fuera | En el ensayo, donde no se entra desde fuera, se prueba con la línea de error que deja en el registro |
| **Sitio caído** | El balanceador se queda sin tareas sanas | Métrica de destinos sanos | |
| **Errores** | Hay respuestas 5xx o líneas de error | Métricas 5xx del balanceador y filtro de registros (abajo) | Incluye las de `/health`, las de arranque y las de tarea que falló |
| **Tarea derivaciones:recordar** | 15 minutos sin éxito | Filtro: `"Tarea programada derivaciones:recordar: terminó bien."` | La falta de datos cuenta como falla |
| **Tarea turnos:revisar-entradas** | 1 hora sin éxito | Filtro: `"Tarea programada turnos:revisar-entradas: terminó bien."` | La falta de datos cuenta como falla |
| **Tarea miniaturas:generar** | 1 hora sin éxito | Filtro: `"Tarea programada miniaturas:generar: terminó bien."` | La falta de datos cuenta como falla |
| **Tarea turnos:cerrar-abiertas** | 3 horas sin éxito | Filtro: `"Tarea programada turnos:cerrar-abiertas: terminó bien."` | La falta de datos cuenta como falla |
| **Pasada de archivos** | 26 horas sin una pasada correcta | Métrica `PasadaCorrecta`, espacio `Documenta`, en la región del bucket (ajustes abajo) | **La falta de datos cuenta como incumplimiento** (CA-55) |
| **Base encendida** | La instancia deja de responder | Métricas o eventos de RDS | La instancia es compartida |
| **Base: espacio** | El espacio libre baja de `<umbral>` | Métrica de RDS | Cifras de las dos aplicaciones |
| **Base: conexiones** | Las conexiones pasan de `<umbral>` | Métrica de RDS | Cifras de las dos aplicaciones |
| **Gasto** | El gasto pasa de `<presupuesto>` | Alerta de presupuesto | El presupuesto es compartido; la parte de Documenta está sin decidir (PA-37) |

**Filtro de la alarma de errores.** Va sobre los registros de **los dos servicios y de las tareas sueltas**;
basta cualquiera de los términos:

```
?".ERROR:" ?".CRITICAL:" ?".ALERT:" ?".EMERGENCY:" ?"ERROR:" ?"[php:error]" ?"PHP Fatal error"
```

Los cuatro primeros son los niveles de la aplicación; `ERROR:` es la línea con que la imagen se detiene al
arrancar si falta un dato; los dos últimos, los errores de PHP en Apache y en `artisan`.

**Alarma de la pasada de archivos.** En la región del bucket:

| Ajuste | Valor |
|---|---|
| Métrica | `PasadaCorrecta`, espacio `Documenta`, sin dimensiones |
| Estadística | `Sum` |
| Periodo | 1 hora (3600 s) |
| Periodos evaluados y puntos para alarmar | 26 de 26 |
| Condición | Menor que 1 |
| Datos que faltan | `breaching` (cuentan como incumplimiento) |

**Notas:**

- **Las cuatro alarmas de tareas quedan sin avisar mientras el programador esté en cero.** Se activan al
  encenderlo (§9).
- Cada tarea tiene dos líneas posibles: `terminó bien.` y `falló.`. **La que se salta porque su candado
  sigue puesto no deja ninguna**: por eso la alarma mira cuánto hace del último éxito.
- En mantenimiento (`php artisan down`) las tareas no corren y sus alarmas saltan.
- **Pasada de archivos:** vale mientras la pasada nocturna esté instalada (hoy no lo está, PA-43): antes
  avisaría siempre. Se apaga después de la última pasada, en la ventana del corte. El tiempo real que tarda
  en avisar puede pasar algo de las 26 horas: se mide en J4-6.

## 9. Encender las tareas, después del corte

A más tardar **la primera semana después del corte** (PA-48). En este orden:

1. `php artisan miniaturas:generar` como tarea suelta, hasta que termine. Va antes de encender porque a mano
   no toma el candado. Lee todas las fotos: puede tardar horas y pedir más memoria que el programador.
2. `php artisan programador:pendientes` (solo lee): cuántos casos vencidos sin aviso y cuántas entradas
   abiertas ya vencidas hay. No cuenta los «no registró entrada» de las últimas 24 horas, que también salen
   en la primera corrida.
3. **Avisar a Coordinación** con esas cifras, por fuera de la aplicación, por el canal de siempre de José o
   Edwar. Revisar turnos y novedades desde el 11 de noviembre.
4. Pasar `<servicio-programador>` a **una** tarea, activar sus cuatro alarmas y mirar la primera hora.

Al encender salen de golpe los avisos de casos vencidos y se cierran los turnos abiertos vencidos. El cron
del VPS se queda apagado: las tareas nunca corren en los dos sitios.

| Tarea | Cada | Su candado vence a los |
|---|---|---|
| `derivaciones:recordar` | minuto | 10 min |
| `turnos:revisar-entradas` | 15 min | 10 min |
| `turnos:cerrar-abiertas` | hora | 30 min |
| `miniaturas:generar` | 10 min | 60 min |

La corrida más larga medida no debe pasar de la mitad de ese vencimiento.

### Antes de copiar en el corte (J4-9)

- La base de producción está solo migrada y **vacía** (`avisos` incluida), nadie ha entrado y no se ha
  corrido nada que escriba. `AWS_ANUNCIAR_VERSION` sigue sin poner: un aviso de versión deja una fila y la
  copia se niega a empezar. Se pone en `si` cuando la copia esté verificada.
- **Nunca `php artisan db:seed`** en una base de producción ni en un destino de copia: crea una cuenta de
  superadministración con una contraseña escrita en el repositorio.
- **La tabla `migrations` no se copia** de la base vieja: la nueva se crea con `php artisan migrate`, o
  quedaría sin la comparación de textos sin mayúsculas ni tildes.
- **En la ventana no se fusiona nada a `main` ni se corre «Desplegar»** en GitHub: `bin/deploy.sh` reabre el
  sitio del VPS al terminar.

## 10. Migración incompatible y vuelta atrás

El flujo migra **con la versión anterior atendiendo**: cada migración tiene que ser compatible con ella. En
las dos semanas de vuelta atrás del corte no entran migraciones.

### 10.1 Una migración incompatible: despliegue a mano (P4-22)

La señala `qa` y la decide José. **Apagar el despliegue automático es poner la variable del repositorio
`AWS_SOLO_CONSTRUIR=si`**, no desactivar el flujo en GitHub: desactivado tampoco se puede correr a mano y no
habría imagen revisada.

**Antes de empezar:** fuera del cambio de turno y de las horas de reportes; la restauración probada (J4-4);
anotadas las revisiones que corren hoy del web y del programador, y cuántas tareas tiene cada uno.

| # | Quién | Paso | Resultado esperado |
|---|---|---|---|
| 1 | José | Poner `AWS_SOLO_CONSTRUIR=si` y **después** fusionar (o publicar, o correr el flujo a mano sobre el commit) | El flujo termina bien sin desplegar; en el registro está la imagen con la etiqueta del commit, revisada |
| 2 | AWS | **Registrar la revisión nueva** de la definición del web y de la del programador, cambiando **solo la imagen**. No se actualiza ningún servicio | Dos revisiones nuevas, con sus números anotados |
| 3 | AWS | Pasar el programador a cero y correr `php artisan down` como tarea suelta, con la revisión **anterior** | Código 0; las pantallas responden 503 y `/up` 200 |
| 4 | AWS | **Snapshot manual de RDS**, con todo ya en mantenimiento, y esperar a que termine. Es de la instancia compartida | Snapshot disponible, con la hora anotada |
| 5 | AWS | `php artisan migrate:status` como tarea suelta **con la revisión nueva** del web | Aparece pendiente la migración esperada. **Si no aparece, parar**: la imagen o la revisión no son las nuevas |
| 6 | AWS | `php artisan migrate --force`, también con la revisión nueva | Código 0 y nombra la migración. **«Nothing to migrate» es un error**: no se sigue |
| 7 | AWS | Actualizar los dos servicios a las revisiones nuevas (el programador sigue en cero) y esperar a que queden estables | El balanceador ve sanas las tareas web |
| 8 | AWS y José | `php artisan up`, pedir `/health`, revisar la pantalla afectada y devolver el programador a las tareas que tenía | `200 ok`; la pantalla funciona |
| 9 | José | Quitar `AWS_SOLO_CONSTRUIR` | El siguiente despliegue vuelve a ser automático |

Toda tarea suelta usa las subredes y el grupo de seguridad del flujo, la orden va sin prefijo (§1) y **se
elige la revisión por su número**, no «la última». Mientras dure, las alarmas de sitio y de tareas pueden
saltar: es lo esperado.

### 10.2 Vuelta atrás de una migración incompatible

**Restaurar pierde todo lo que se escribió después del snapshot** (marcaciones, casos, documentos
cargados). Antes del paso 8 de §10.1 no se pierde nada: el sitio estuvo en mantenimiento. Después del `up`, lo decide
José sabiendo eso.

| # | Paso (lo hace quien administra AWS) | Resultado esperado |
|---|---|---|
| 1 | `php artisan down` (si la base responde) y pasar **los dos servicios a cero** | Nadie conectado a la base de Documenta |
| 2 | Restaurar el snapshot en una **instancia aparte** y sacar de ella solo la base de Documenta. **Nunca encima de la instancia compartida con PQRSD**: se llevaría lo de PQRSD | Copia de la base de Documenta |
| 3 | En la instancia compartida, renombrar la base dañada (no se borra), crear una **vacía con el nombre de siempre**, con la misma dueña, codificación y configuración regional, **cerrarla a todos** (`REVOKE ALL ON DATABASE "<base>" FROM PUBLIC;`). **Si responde con `WARNING`, parar** y correrlo **como la dueña** (abajo). **Comprobar el `datacl` en `pg_database`** y solo entonces cargar la copia, con los objetos a nombre de la cuenta de Documenta | Sin `WARNING` en el `REVOKE` que vale; la consulta del `datacl` da `cerrada = t` (ninguna entrada empieza por `=`) **antes de cargar**. Mismo `DB_NAME`, sin cambiar variables; las tablas son de la cuenta de Documenta |
| 4 | **Reponer lo que la base nueva no trae** (abajo): permisos de conexión, límite de conexiones y `jit` | Igual que en la base renombrada |
| 5 | **Comprobar** (abajo): aislamiento como en J4-4, paso 1, límite, `jit`, intercalación y `unaccent`. **Si algo falla, no se sigue** | Las dos conexiones cruzadas se rechazan; `show jit;` da `off` |
| 6 | Poner los dos servicios en la **revisión anterior** y devolver las tareas del web | Tareas sanas; las pantallas siguen en 503 (el mantenimiento viaja en el snapshot). Si no, `down` |
| 7 | `php artisan up` con la revisión anterior, `/health` y devolver el programador | `200 ok` con la versión anterior |
| 8 | Borrar la instancia aparte. La base dañada y el snapshot se conservan hasta que José diga | Sin instancia de más |

**Lo que una base nueva no trae (pasos 3 a 5).** El destino es siempre una base nueva en la instancia
compartida, aunque la copia salga de una instancia restaurada que sí conserve los ajustes. Por cómo funciona
PostgreSQL (**sin verificar en RDS**), los permisos sobre la base y sus ajustes no viajan con su contenido, y
una base recién creada deja conectar a cualquiera. La base renombrada los conserva y sirve de referencia:

```sql
-- Referencia: antes de cerrar y reponer, y después. Las dos bases deben coincidir.
select datname, pg_get_userbyid(datdba) as duena, datacl, datconnlimit,
       pg_encoding_to_char(encoding) as codificacion, datlocprovider, datcollate, datctype, datlocale
  from pg_database where datname in ('<base>', '<base_dañada>');
select d.datname, r.rolname, s.setconfig
  from pg_db_role_setting s
  join pg_database d on d.oid = s.setdatabase
  left join pg_roles r on r.oid = s.setrole
 where d.datname in ('<base>', '<base_dañada>');
select rolconnlimit from pg_roles where rolname = '<cuenta>';

-- Paso 3: cerrar la base recién creada (quien administra la base).
REVOKE ALL ON DATABASE "<base>" FROM PUBLIC;
GRANT CONNECT ON DATABASE "<base>" TO "<cuenta>";
-- Si alguna de las dos responde WARNING, no hizo nada: parar y repetirlas como la dueña
-- (o conectado como ella):
--   SET ROLE "<cuenta>";
--   REVOKE ALL ON DATABASE "<base>" FROM PUBLIC;
--   GRANT CONNECT ON DATABASE "<base>" TO "<cuenta>";
--   RESET ROLE;

-- Antes de cargar la copia. Resultado esperado: una fila con cerrada = t.
select datacl,
       datacl is not null
       and not exists (select 1 from unnest(datacl) as a where a::text like '=%') as cerrada
  from pg_database where datname = '<base>';

-- Paso 4: reponer (quien administra la base).
ALTER ROLE "<cuenta>" CONNECTION LIMIT <limite>;
ALTER ROLE "<cuenta>" IN DATABASE "<base>" SET jit = off;
```

- **El `REVOKE` puede no hacer nada y terminar bien.** Reproducido en PostgreSQL 18 con un administrador
  que no es superusuario (como en RDS) y es miembro de la dueña sin `INHERIT`: `CREATE DATABASE … OWNER`
  funciona, el `REVOKE` solo responde `WARNING: no privileges could be revoked`, el `datacl` queda
  `{=Tc/<cuenta>,…}` y la cuenta de PQRSD puede entrar. La entrada que empieza por `=` es la de `PUBLIC`.
  Un `datacl` vacío (`NULL`) son los permisos de fábrica, que también dejan entrar a `PUBLIC`: por eso
  `cerrada` exige las dos cosas. Con `cerrada = f` **no se carga la copia**.
- Los permisos sobre la base que se repongan se dan igual: si responden `WARNING`, como la dueña.
- **Cualquier otro permiso o ajuste** que la primera consulta o la segunda muestren en la renombrada se repone
  igual. Si el límite está puesto en la base (`datconnlimit` distinto de `-1`):
  `ALTER DATABASE "<base>" CONNECTION LIMIT <limite>;`. El de la cuenta no se pierde; se comprueba.
- **`jit`** lo puso la migración `2026_12_26_000002`, que en la copia ya figura como corrida: `migrate` **no**
  lo repone.
- **Intercalación `documenta_ci_ai` y extensión `unaccent`** viven dentro de la base y llegan con la copia; se
  comprueba que estén (`select collname from pg_collation where collname = 'documenta_ci_ai';` y
  `select extname from pg_extension where extname = 'unaccent';`, una fila cada una).
- **`search_path` y la zona horaria** no tienen ajuste en la base: el primero lo pone la aplicación al
  conectar (`config/database.php`).
- **Comprobación:** con la cuenta de Documenta, abrir la base de PQRSD, y con la de PQRSD, abrir `<base>`: las
  dos se rechazan (CA-50). Desde una conexión **nueva** con la cuenta de Documenta, `show jit;` da `off`.

El orden importa: **primero la base, después la imagen anterior, y el `up` de último.** El código fusionado
se revierte o corrige **antes** de quitar `AWS_SOLO_CONSTRUIR`, o el siguiente despliegue repetiría la
migración.

### 10.3 Vuelta atrás de lo demás

| Qué pasó | Qué se hace |
|---|---|
| Antes del corte | Apagar los servicios de AWS: producción no usa nada de esto |
| Un despliegue malo | Poner el servicio web y el del programador en la revisión anterior de su definición de tarea |
| Hubo una migración incompatible | No basta con la revisión anterior: seguir §10.2 |
| Las tareas programadas hacen algo mal | Pasar `<servicio-programador>` a cero |
| Volver al VPS después de abrir | Es de la entrega 5 |

Volver a la revisión anterior necesita que su imagen siga en el registro.

## 11. El ensayo de la imagen

Desde el plan de José del 2026-12-30 queda **dentro del ensayo del jueves 31** ([MUDANZA-AWS.md](MUDANZA-AWS.md)
§1.6): sobre `<base_ensayo>`, que lleva la copia real, con datos inventados creados encima, **sin sembrar nada** y
con el programador en 0.

Las tareas programadas se prueban **después del corte y antes de encenderlas**, nunca sobre producción. **Propuesta,
pendiente de José:** así, con `APP_KEY` propia, los dos tokens de Authentik vacíos y sin `AWS_URL_PUBLICA` ni
`AWS_ANUNCIAR_VERSION`:

1. **Antes de sembrar**, comprobar que desde una dirección no permitida no se entra. Si entra, no se siembra.
2. Una sola vez, como tarea suelta, `php artisan db:seed --force` sobre una base propia, `<base_imagen>`.
   **Nunca** sobre la base de producción ni sobre un destino de copia.
3. Entrar por el formulario propio y **cambiar la contraseña en esa primera entrada**, desde el perfil (la
   de fábrica está escrita en el repositorio y el sistema no obliga a cambiarla).
4. Crear a mano los datos inventados. Al terminar, la base se borra.
5. Las tareas programadas se encienden un rato y vigiladas, con datos de demostración o inventados,
   **nunca con la copia real** (CA-51).

## 12. Lo que solo se ve en AWS

Las pruebas y la imagen corriendo en un equipo no cubren esto. Cada resultado se anota en el informe con
fecha y quién, sin datos personales ni valores de la cuenta.

| Qué | Paso |
|---|---|
| OIDC, rol de despliegue, registro e Inspector | J4-1 |
| Variables del repositorio | J4-2 |
| Servicios, balanceador, secretos, certificado y redirección a HTTPS, entrada restringida | J4-3 |
| Cuenta de la base sin acceso a PQRSD, límite de conexiones, restauración | J4-4 |
| Permisos de la identidad del VPS y la señal | J4-5 |
| Cada alarma provocada, plazo de registros y sin direcciones, alerta de gasto | J4-6 |
| El flujo de verdad, ARM64, Inspector; S3 y sus permisos; `https` e IP real detrás del balanceador; 300 archivos y ZIP grandes; candados, `PROGRAMADOR_SALIDA` y alarmas de las tareas; volver a la revisión anterior | J4-7 |
| Encendido de las tareas | J4-8 |
| Destino vacío antes de copiar | J4-9 |
| Registros de RDS, según lo que José responda en PA-54. **Antes del primer ensayo con copia real** | J4-10 |
