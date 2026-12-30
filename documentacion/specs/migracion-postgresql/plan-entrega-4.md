# DOC-39, entrega 4 «Documenta en AWS»: plan

> **Aprobada (lo comunica José, 2026-12-28)**, spec v0.24. Se construye. Nada de este plan autoriza a
> operar en el VPS, en AWS ni en GitHub: esos pasos los da José. Parte depende de una enmienda a la
> constitución que está **propuesta y sin escrito de Edwar** (§10).

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.24 (calendario: v0.31), §4-B, §4-C y §4-D. PA-34, 35, 41, 47 y 48 resueltas |
| Tareas | [tasks-entrega-4.md](tasks-entrega-4.md) (prefijo `AWS-`) |
| Criterios | CA-12, CA-29, CA-48, CA-49, CA-50 y CA-55 |
| Fuente del código | DOC-40, commit `ef76bff` (rama `ensayo/aws`, sin push). **No se fusiona: se rehace** |
| Base | Rama `feature/doc39-entrega4-aws` desde `714cf68` (entrega 3 con PA-36 unida). PR en orden 1, PA-36, 3, 4, 2 y 5 |
| Fecha | 2026-12-28 |

Sin migraciones, sin paquetes nuevos de Composer, sin Policies ni permisos nuevos, sin acciones de
auditoría nuevas y sin cambios en `Componente::REGLAS`. Sin vistas, manual ni `CHANGELOG.md`: los
usuarios no deben notar nada. Dos claves nuevas en `config/repositorio.php` (§3).

## 1. Qué se construye

| Pieza | Qué es | CA |
|---|---|---|
| Imagen de producción | `docker/produccion/`: PHP 8.3 con Apache, ARM64, sin siembra ni migración al arrancar | CA-48, CA-49 |
| `/health` | Comprueba base y archivos; el balanceador sigue usando algo que no dependa de ellos | CA-48 |
| `trustProxies` | La red del balanceador, como dato del ambiente | CA-48, CA-06 |
| Despliegue | Flujo de GitHub que asume un rol de AWS por OIDC, sin llaves | CA-49 |
| Tareas programadas | Servicio aparte con `schedule:work`, **con cero tareas hasta después del corte** | CA-12 |
| Aviso de la pasada de archivos | El guion publica una señal; AWS alarma si no llega | PA-41 |
| Monitoreo mínimo | Alarmas de AWS (configuración, no código) | CA-12, CA-48, CA-50 |

## 2. Qué se trae de DOC-40 y qué no

Se aplica el cambio, no se sobrescribe el archivo, y no se copian comentarios que nombran el ensayo.
Se lee con `git -C C:\laragon\www\Repository_Medellin_ensayo show ef76bff:<archivo>`.

| Pieza de DOC-40 | Destino | Cómo | CA | Tarea |
|---|---|---|---|---|
| `docker/ensayo/Dockerfile`: etapas `composer`, `vendor`, `assets` y extensiones `intl`, `zip`, `gd` (jpeg, webp, freetype) | **Se rehace** en `docker/produccion/` | Misma idea de etapas. La final es `php:8.3-apache`, sin compiladores ni paquetes `-dev`; suma `pdo_mysql` (CA-48) y `opcache`; sin `postgresql-client` | CA-48, CA-49 | AWS-05 |
| `entrypoint.sh`: exigir `APP_KEY` y `DB_HOST`; `DB_NAME`, `DB_USER`, `S3_BUCKET` y `AWS_REGION` traducidas a las de Laravel | Se rehace | Se trae la comprobación y la traducción | CA-48 | AWS-05 |
| `entrypoint.sh`: `APP_DEBUG=false`, `LOG_CHANNEL=stderr`, hora de Bogotá | Se rehace | `APP_ENV=production` y `APP_DEBUG=false` fijos | CA-48 | AWS-05 |
| `entrypoint.sh`: espera sin fin a la base y `migrate` al arrancar | **No entra** | Las migraciones son un paso del despliegue (§4) | CA-49 | AWS-06 |
| `entrypoint.sh`: siembra de demostración | **No entra** | Producción nunca siembra | CA-49 | AWS-05 |
| `php -S` en el puerto 8080 | **No entra** | Apache, en el mismo puerto 8080 | CA-48 | AWS-05 |
| `ensayo.ini` (64M, `memory_limit` 512M) | **No entra** | Límites propios (§5.1): 64M no deja pasar una tanda de 150 MB | CA-48 | AWS-05 |
| `.dockerignore` | Se trae y se amplía | Suma `bootstrap/cache/*.php` y `VERSION` local si no la escribió el flujo | CA-49 | AWS-05 |
| `bootstrap/app.php`: `health: '/health'` | **Se rehace** | `/up` se queda como está y `/health` es una ruta propia que sí mira base y bucket (§5.2) | CA-48 | AWS-01 |
| `bootstrap/app.php`: `trustProxies` con la red del balanceador escrita | Se rehace | La red va en una variable del ambiente; vacía, no se confía en nadie | CA-48 | AWS-02 |
| `docker/ensayo/LEEME.md` y `compose` | No entran | Son del piloto local | | |
| `despliegue-paso-a-paso.md` | No se copia | Se toman la cuenta de conexiones (§2.3) y las tres trampas; lo demás es del servidor viejo | CA-50 | AWS-08 |
| `ArranqueTest` (ejecuta el `entrypoint` con `php` falso) | Se rehace | Para el `entrypoint` de producción | CA-48, CA-49 | AWS-05 |

## 3. Archivos que se tocan

| Archivo | Qué | Por qué |
|---|---|---|
| `docker/produccion/Dockerfile`, `entrypoint.sh`, `apache.conf`, `php.ini`, `vulnerabilidades-aceptadas.txt` | Nuevos | La imagen |
| `.dockerignore` | Nuevo en esta base | Que no entren `.env`, pruebas ni archivos de `storage` |
| `bootstrap/app.php` | Ruta `/health` fuera del grupo `web` y exceptuada del mantenimiento | No debe abrir sesión en la base |
| `app/Http/Controllers/SaludController.php` | Nuevo | La comprobación |
| `app/Providers/AppServiceProvider.php` | `TrustProxies::at(…)` y `withHeaders(…)` | Se lee de la configuración, también en caché |
| `config/database.php` | Tiempo máximo de conexión de 5 s en PostgreSQL | `/health` no debe quedarse esperando |
| `config/repositorio.php` | `proxies_confiables` (`PROXIES_CONFIABLES`, vacío) y `programador_salida` (`PROGRAMADOR_SALIDA`, vacío) | Lo que cambia entre servidores es dato |
| `routes/console.php` | `onOneServer()`, candados que vencen en minutos, señal de éxito y fallo, salida configurable y `miniaturas:generar` con error si no lee ninguna | §5.4 |
| `app/Console/Commands/PendientesProgramador.php` | Nuevo, solo lectura | Contar antes de encender (§5.4) |
| `bin/subir-archivos-s3.sh` y `docs/ARCHIVOS-S3.md` | Señal de pasada correcta | PA-41 |
| `bin/revisar-vulnerabilidades.php` | Nuevo | La decisión sobre Inspector y las aceptadas, probada en local |
| `.github/workflows/aws.yml` | Nuevo | El despliegue. **`deploy.yml` y `bin/deploy.sh` no se tocan** |
| `docs/DESPLIEGUE-AWS.md` | Nuevo | Variables, permisos, alarmas, encendido y vuelta atrás, sin valores |
| `tests/Feature/Aws/` | Nuevo | Las pruebas |

**En el VPS y en el servidor de pruebas** no se confía en ningún proxy sin las variables nuevas y
`/health` pasa a responder. **Lo de `routes/console.php` sí aplica donde corra cron:** `onOneServer`,
los vencimientos y la línea de fallo. La línea de éxito se anota solo si `PROGRAMADOR_SALIDA` está
puesta: `derivaciones:recordar` sumaría unas 1.440 líneas al día al registro de esos servidores.

## 4. Despliegue desde GitHub (PA-35)

**Cómo entra a AWS.** El flujo pide a GitHub un testigo (`id-token: write`) y asume un rol con
`aws-actions/configure-aws-credentials`. No se guarda ninguna llave. El rol solo lo puede asumir este
repositorio desde la rama permitida (`repo:<organización>/<repositorio>:ref:refs/heads/main`). El rol,
la región, los nombres del grupo de contenedores y de los servicios y **las subredes y el grupo de
seguridad de la tarea suelta** son **variables del repositorio**, no texto del archivo. Las acciones de
terceros van **fijadas por commit**, no por etiqueta.

**Pasos del flujo**, uno a la vez (`concurrency`):

1. Descargar con la historia completa, calcular `VERSION` como `bin/deploy.sh` y correr
   `composer audit` sobre el `composer.lock`.
2. Las etiquetas por commit no se sobrescriben: **si la del commit ya está en el registro, se saltan
   los pasos 3 y 4** (así se puede repetir el flujo sobre el mismo commit).
3. Construir la imagen ARM64 (runner ARM si el plan de GitHub lo da; si no, con emulación, más lenta).
4. Subirla al registro de AWS (ECR) con la etiqueta del commit.
5. **Esperar el resultado de Inspector** (P4-19) y leerlo. **Se detiene** si no hay resultado o si hay una
   alta o crítica, de la imagen o de `composer audit`, que no esté en `vulnerabilidades-aceptadas.txt`
   (`identificador | razón | José o Edwar | AAAA-MM-DD`). Las altas las acepta José; las críticas, además
   Edwar (CA-49). **La fecha es la de hoy (hora de Bogotá) o una anterior**: una aceptación con fecha
   posterior, o una línea mal escrita, detiene el despliegue.
   **También detiene que la lista `filter` de Composer (paquetes maliciosos) no se pueda revisar:**
   - el flujo exige **Composer 2.10 o posterior** antes del `audit` (paso 1), porque sin eso esa lista no existe;
     si no puede leer la versión, también se detiene;
   - `bin/revisar-vulnerabilidades.php` se detiene si `composer.json` trae **`config.policy`**, porque con ella
     Composer oculta entradas de esa lista sin dejarlas en el JSON;
   - el guion se detiene también si una entrada de `repositories` trae **`"filter": false`** (o un objeto con
     alguna lista en `false`), que apaga esa lista sin pasar por `config.policy` (según el código de Composer
     2.10.3).
   Con Inspector el estado de la revisión en ECR queda en `ACTIVE`, no en `COMPLETE`: el flujo no usa la
   espera de la revisión básica (se confirma en la primera corrida).
6. Registrar una revisión nueva de cada definición de tarea cambiando **solo la imagen**. Variables y
   secretos los administra AWS, no el repositorio.
7. Correr una tarea suelta con `php artisan migrate --force` y **leer su código de salida**. Si falla,
   se detiene y sigue corriendo la versión anterior.
8. Actualizar el servicio web y el del programador, **sin tocar cuántas tareas tiene cada uno**.
9. Esperar a que queden estables y que el balanceador las vea sanas. Pedir `/health` desde fuera solo
   donde la entrada es pública (en el ensayo no: §7).
10. **Con la versión ya en servicio, y solo si la variable del repositorio `AWS_ANUNCIAR_VERSION` vale
    `si`**, `php artisan avisos:version` como tarea suelta. Si falla, el despliegue no se detiene, como
    hoy en `bin/deploy.sh` (`|| true`).

**El anuncio queda apagado hasta después de la copia del corte.** Con una versión que no es beta y su
sección en `CHANGELOG.md`, `avisos:version` crea la fila en `avisos` aunque no haya ningún usuario
(`app/Services/Avisos.php`). Si eso pasa en la base de producción antes de copiar, `datos:copiar` se
niega: «El destino no está vacío (tablas con datos: avisos)». La variable la pone José cuando la copia
esté verificada.

**Lista previa del corte** (entrega 5): antes de copiar, **el destino está vacío**: solo migrado, sin
filas en `avisos` ni en las demás tablas que se copian, y sin que nadie haya entrado ni corrido
comandos que escriban. `datos:copiar` lo vuelve a comprobar, pero en la ventana ya es tarde.

**Cuándo corre.** Antes del corte, **a mano sobre `main`**: el miércoles 30 en la noche con
`AWS_SOLO_CONSTRUIR=si` y el jueves 31 hacia las 6:00 sin ella (plan de las entregas 2 y 5, §0.5). La rama de ensayo
`ensayo/aws-4` (P4-2) ya no se publica; si el rol la admite, antes del corte se le quita. **Esta entrega no le pone el
disparo por `push` a `main`:** lo agrega COR-08, de la entrega 5, en un solo cambio con el fin del
despliegue al VPS, que **no se fusiona la noche del corte ni antes del lunes 4** (CA-53; P4-20). Imagen ARM64 con emulación si no
hay runner ARM y tarda menos de 20 minutos; si no, x86 (P4-4).

**Migraciones.** Corren con la versión anterior atendiendo: deben ser compatibles con ella. Una que no lo
sea (P4-22, aceptada): la señala `qa`, la decide José, **se apaga el despliegue automático antes de
fusionar y se despliega a mano en mantenimiento** (§4.1). Choca con el principio VIII y se reporta, no se
resuelve (§10).
Solo importa desde que COR-08 esté fusionado, y en las dos semanas de vuelta atrás no entran migraciones.

**Si la cuenta no permite OIDC** (no se puede crear el proveedor de identidad en IAM):
1. pedir a quien administra la cuenta que lo cree una vez; es una sola por cuenta;
2. si no puede, un usuario de IAM que solo sepa subir la imagen y desplegar, con sus llaves en los
   secretos de un ambiente de GitHub y cambio cada 90 días (PA-35). En el flujo cambia solo el paso de
   credenciales. No se construye hasta saber que hace falta.

### 4.1 Una migración incompatible: despliegue a mano (P4-22)

**Apagar el despliegue automático no es desactivar el flujo en GitHub** (desactivado tampoco se puede
correr a mano, y no habría imagen revisada). Es poner la variable del repositorio
**`AWS_SOLO_CONSTRUIR=si`** (AWS-10): el flujo, a mano o por `push`, corre los pasos 1 a 5 (construye,
sube y revisa) y **termina ahí**: no registra definiciones, no migra, no toca servicios ni anuncia.

**Antes de empezar:** fuera del cambio de turno y de las horas de reportes; la restauración probada
(J4-4); anotadas las revisiones que corren hoy del web y del programador, y cuántas tareas tiene cada
uno. Las imágenes anteriores siguen en el registro.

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

Toda tarea suelta usa las subredes y el grupo de seguridad del flujo, la orden va sin prefijo (§5.1) y
**se elige la revisión por su número**, no «la última».

**Vuelta atrás.** ⚠ **Restaurar pierde todo lo que se escribió después del snapshot** (marcaciones,
casos, documentos cargados). Antes del paso 8 no se pierde nada: el sitio estuvo en mantenimiento.
Después del `up`, lo decide José sabiendo eso.

| # | Paso (lo hace quien administra AWS) | Resultado esperado |
|---|---|---|
| 1 | `php artisan down` (si la base responde) y pasar **los dos servicios a cero** | Nadie conectado a la base de Documenta |
| 2 | Restaurar el snapshot en una **instancia aparte** y sacar de ella solo la base de Documenta. **Nunca encima de la compartida**: se llevaría lo de PQRSD | Copia de la base de Documenta |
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
se revierte o corrige antes de quitar `AWS_SOLO_CONSTRUIR`, o el siguiente despliegue repetiría la
migración. Mientras dure, las alarmas de sitio y de tareas pueden saltar: es lo esperado.

## 5. Cómo se construye

### 5.1 La imagen

Una sola imagen para tres usos, según la orden: web (Apache), programador (`schedule:work`) y la tarea
suelta del despliegue y del corte (`migrate`, `miniaturas:generar`, `datos:copiar`).

- **Apache con `mod_php`**, el mismo de producción hoy (P4-1). La imagen `php:8.3-apache` no sirve tal
  cual: `mod_rewrite` activado, `DocumentRoot` en `public/` con `AllowOverride All` (sin eso
  `public/.htaccess` no hace nada) y puerto 8080. Como el `entrypoint` corre `config:cache` como
  `root`, después deja `storage` y `bootstrap/cache` con escritura para `www-data`.
- **Sin registro de acceso de Apache.** Por defecto esa imagen lo manda a la salida, o sea a
  CloudWatch, y las direcciones llevan los códigos de los enlaces (`/t/`, `/d/`, `/c/`, `/s/`,
  `/enviar/`), que valen como contraseñas, firmas de enlaces y búsquedas con nombre o cédula (`?q=`,
  `?cedula=`). Se quitan todos los `CustomLog`, también el `other-vhosts-access-log` de la imagen. El
  registro de errores va sin el `Referer` (`ErrorLogFormat` propio). Lo que hizo cada quien lo dice la
  auditoría; los fallos, las métricas del balanceador.
- `entrypoint.sh`: se detiene con un mensaje claro si falta `APP_KEY`, `APP_URL`, la base, el bucket
  o la región, o si `REPOSITORIO_DISCO` no es `s3` (en Fargate el disco se pierde). Genera
  `config`, `route` y `view:cache` **al arrancar** (nunca al construir: dejaría valores dentro de la
  imagen) y ejecuta la orden: Apache con `exec`; las órdenes `php artisan`, como proceso hijo, para que la
  señal de parada les llegue.
- Variables que pone la tarea: `APP_MAINTENANCE_DRIVER=cache` y `APP_MAINTENANCE_STORE=database`
  (con `file`, el mantenimiento solo afectaría a un contenedor), `SESSION_SECURE_COOKIE=true`,
  `DB_SSLMODE=require` (CA-25) y `PROXIES_CONFIABLES`.
- El `entrypoint` respeta un `DB_CONNECTION` ya puesto: la tarea que compara contra el clon usa
  `mariadb`. Con argumentos corre esa orden con las variables traducidas. **La orden de una tarea va sin
  prefijo** (`php artisan …`): `entrypoint.sh` ya es el `ENTRYPOINT` de la imagen y la tarea solo cambia
  el `command`, como hace `aws.yml`.
- **Secretos** (`APP_KEY`, contraseña de la base y los tres de Authentik): del almacén de secretos de AWS,
  nunca en la imagen, el repositorio ni GitHub. Producción usa **la misma `APP_KEY` de hoy**, puesta a mano
  (CA-48). El ensayo de esta entrega, sin datos reales, usa una propia; en los ensayos reales va la de
  producción en un secreto propio del ensayo (plan de las entregas 2 y 5).
- **Límites:** `upload_max_filesize` algo por encima de 25 MB, `post_max_size` 170M (tanda de 150 MB),
  `max_file_uploads = 50`, `memory_limit` 512M, `max_execution_time` 120 como punto de partida (subir
  50 archivos a S3 puede pasar de los 30 s de fábrica; se mide). `display_errors` apagado.
- **Procesos:** `MaxRequestWorkers 20` por tarea (con 150 por defecto no alcanzan las conexiones) y
  `KeepAlive Off`, para que el balanceador no deje ocupados los 20 sin trabajo.
- Los registros de la aplicación salen por `stderr` a CloudWatch. Al detenerse, Apache intenta terminar
  lo que atiende, pero **Fargate corta a los 30 s** (se puede subir a 120): un despliegue puede cortar
  una descarga larga de ZIP que no alcance a terminar mientras el balanceador drena la tarea.

La aplicación no encola trabajos, no usa las subidas temporales de Livewire y no envía correos: no hay
trabajador de cola, ni disco compartido entre tareas, ni correo que configurar.

### 5.2 `/health` (CA-48)

- `/up` (el de Laravel, sin cambios): responde si la aplicación arranca. **Es el que usa el
  balanceador** para reemplazar tareas (P4-3).
- `/health`: una consulta `select 1`, con tiempo máximo de conexión de 5 s (hoy la base no tiene
  ninguno), y preguntar al disco configurado por un archivo que no existe con **`exists()`, no
  `fileExists()`**: `exists()` además lista, y así un bucket que falta también da error (se prueba).
  Un acceso negado o sin respuesta también lanza error. Responde `200 ok` o `503`, **sin ningún
  detalle**; el motivo queda en el registro. Sin sesión, sin auditoría, abierto en mantenimiento. La
  alarma la vigila.
- Si el balanceador usara `/health`, una caída de S3 haría que AWS matara y volviera a crear todas
  las tareas, también las pantallas que no tocan archivos.
- No comprueba la llave de cifrado del bucket: eso lo ve CA-44 al abrir un archivo.
- Es público, **sin límite de peticiones** (el límite de Laravel escribe en la base que se quiere
  comprobar), y cada visita consulta la base y S3. Si hace falta frenarlo, en el cortafuegos.

**Permisos de S3 del rol de la tarea** (solo sobre su bucket). Prefijos, según el código:

| Prefijo | `GetObject` | `PutObject` | `DeleteObject` | Quién lo usa |
|---|---|---|---|---|
| `documentos/*` | Sí | Sí | **Sí** | Versiones. Solo se borra el archivo recién subido cuando la operación falla (cargas, envíos, casos, supervisión, marcación) |
| `usuarios-hc/*` | Sí | Sí | **Sí** | Fotos de fichas. Igual: solo lo recién escrito si falla (`FichasUsuariosHc`) |
| `miniaturas/*` | Sí | Sí | No | Miniaturas de los Excel (`AlmacenamientoDocumentos`) |
| `cierres/*` | Sí | Sí | No | Hoy la aplicación solo los lee; se escribe para no romper la generación de cierres cuando llegue |
| `salud/*` | **Sí** | No | No | `/health` |

- **`/health` necesita `s3:GetObject` sobre `salud/*`**: `exists()` hace primero un `HeadObject`, que pide
  ese permiso y solo tolera «no está» (404). Sin él, `/health` da 503 sin parar. Después lista, así que
  `salud/` también entra en el listado.
- **`s3:ListBucket` sobre el bucket, sin condición por prefijo.** El bucket es solo de Documenta, y con una
  condición `s3:prefix` un `HeadObject` de un archivo que no está puede responder 403 en vez de 404. Se
  confirma en J4-7 que `/health` da `200` con la política definitiva.
- En el bucket definitivo, además la llave de cifrado (con `kms:Decrypt`).

### 5.3 `trustProxies`

Sin esto, detrás del balanceador los enlaces firmados salen en `http`, y **todas las visitas tienen la
IP del balanceador**: la auditoría quedaría mal y los límites de la vía pública (20 consultas por
minuto por IP) frenarían a todo el mundo a la vez. Se confía solo en la red de
`PROXIES_CONFIABLES` y en los encabezados del balanceador de AWS (`X-Forwarded-For`, `Port` y
`Proto`), como el ensayo.

### 5.4 Tareas programadas (CA-12, PA-48)

**Se construyen y quedan apagadas:** el servicio del programador existe con **cero tareas**. Encender
es pasarlo a una; el despliegue no cambia ese número. No hay interruptor en el código. El cron del VPS
sigue apagado (PA-32) y se queda apagado: así nunca corren en los dos sitios.

En `routes/console.php`, a las cuatro:

- `onOneServer()`, por si alguna vez hay dos programadores;
- `withoutOverlapping(minutos)`. **Hoy vence a las 24 horas:** si AWS detiene el contenedor a mitad de
  una tarea, el candado queda en la base y la tarea no vuelve a correr en un día, sin avisar. El
  vencimiento debe ser mayor que la corrida más larga (si no, corren dos a la vez, contra CA-12):

  | Tarea | Cada | Vence a los |
  |---|---|---|
  | `derivaciones:recordar` | minuto | 10 min |
  | `turnos:revisar-entradas` | 15 min | 10 min |
  | `turnos:cerrar-abiertas` | hora | 30 min |
  | `miniaturas:generar` | 10 min | 60 min |

  Son de partida: **la corrida más larga medida no debe pasar de la mitad**. `miniaturas:generar` a
  mano no toma ese candado: la primera pasada va **antes** de encender;
- al terminar bien o mal, una línea en el registro con el nombre de la tarea (sin datos). Con eso hay
  una alarma por tarea si pasa demasiado sin éxito;
- `miniaturas:generar` hoy sale bien aunque no pueda leer ninguna foto, y la alarma no saltaría: debe
  salir con error si ninguna de las que intentó se pudo leer;
- la salida de cada una va hoy a `/dev/null`, así que sus errores se perderían: `PROGRAMADOR_SALIDA`
  la lleva al registro del contenedor. En Linux **suele ser** `/proc/1/fd/1`; no está comprobado en
  Fargate: el valor y que se pueda escribir ahí **se confirman en J4-7** (P4-14).

El servicio se despliega sin solapar (primero detiene y después arranca) y con proceso de inicio,
para que la señal de parada llegue.

**Encender, después del corte, en este orden:**

1. `php artisan miniaturas:generar` como tarea suelta, hasta que termine (lee todas las fotos; su
   duración se mide con la copia, en J25-9 de las entregas 2 y 5) (C-14).
2. `php artisan programador:pendientes` (nuevo, solo lectura): cuántos casos vencidos sin aviso y
   cuántas entradas abiertas ya vencidas hay. Sin nombres ni cédulas.
3. **Avisar a Coordinación** con esas cifras, por fuera de la aplicación (P4-6). Revisar turnos y
   novedades desde el 11-nov (PA-32).
4. Pasar el servicio a una tarea, encender las alarmas y mirar la primera hora.

Se encienden **a más tardar la primera semana después del corte** (PA-48); el aviso a Coordinación sale por
el canal de siempre de José o Edwar (P4-6). Abrir no espera a CA-12. **En el ensayo se encienden un rato y
vigiladas** (P4-14), con datos de demostración o inventados, **nunca con la copia real** (CA-51).

Al encender salen de golpe todos los avisos de casos vencidos y se cierran todos los turnos abiertos
vencidos. «No registró entrada» solo mira las últimas 24 horas: lo anterior no se reconstruye, y **esos
avisos no los cuenta `programador:pendientes`**: también salen en la primera corrida.

### 5.5 Aviso de la pasada de archivos (PA-41)

El guion, **solo si las tres carpetas subieron bien**, publica un dato en CloudWatch
(`aws cloudwatch put-metric-data`, espacio `Documenta`). La alarma salta si pasan 26 horas sin ese
dato: cubre «falló» y «dejó de correr» con una sola regla. La identidad del VPS necesita ese permiso,
limitado a ese espacio. Si publicar falla, la pasada lo anota.

Es CA-55: **mientras la pasada nocturna esté instalada**, 26 horas sin una correcta dan alerta. Hoy **no se
instala** (PA-43, abierta: `root` o `www-data`; plan de las entregas 2 y 5 §4.4). La señal va en el guion
corra quien corra. La alarma se apaga después de la última pasada, en la ventana del corte.

**Cómo se configura** (la crea quien administra AWS, en la región del bucket):

| Ajuste | Valor |
|---|---|
| Métrica | `PasadaCorrecta`, espacio `Documenta`, sin dimensiones |
| Estadística | `Sum` |
| Periodo | 1 hora (3600 s) |
| Periodos evaluados y puntos para alarmar | 26 de 26 |
| Condición | Menor que 1 |
| Datos que faltan | **`breaching`** (cuentan como incumplimiento) |

El tiempo real hasta el aviso puede pasar algo de las 26 horas: se mide en J4-6.

### 5.6 Monitoreo mínimo (PA-34, CA-29)

Sin Redis, Prometheus ni Grafana. Alarmas de AWS, a un canal por correo (las direcciones no van al
repositorio):

| Qué | Señal |
|---|---|
| Sitio caído | `/health` desde fuera y tareas sanas en el balanceador |
| Errores | Respuestas 5xx y líneas de error en el registro (también las de `/health` y las de arranque); el filtro, abajo |
| Tareas programadas | Sin éxito en: derivaciones 15 min, entradas 1 h, miniaturas 1 h, cierre de turnos 3 h. Encendidas, **la falta de datos cuenta como falla**. **Apagadas mientras no esté encendido el programador** |
| Pasada de archivos | §5.5 |
| Base | Encendida, espacio libre y conexiones (la instancia es compartida: las cifras son de las dos aplicaciones) |
| Gasto | Alerta sobre el presupuesto compartido (CA-50) |

**Filtro de la alarma de errores**, sobre los registros de los dos servicios y de las tareas sueltas.
Basta cualquiera de estos términos:

```
?".ERROR:" ?".CRITICAL:" ?".ALERT:" ?".EMERGENCY:" ?"ERROR:" ?"[php:error]" ?"PHP Fatal error"
```

Los cuatro primeros son los niveles de Laravel; `ERROR:` es la línea con que `entrypoint.sh` se detiene al
arrancar si falta un dato; los dos últimos, los errores de PHP en Apache y en `artisan`.

**Qué sale en los registros:**

- Apache: sin registro de acceso (§5.1).
- Balanceador: **sus registros de acceso quedan apagados** (guardan la dirección completa).
- Cortafuegos web, si lo hay: **sin registro y sin muestras de peticiones**; si se necesita registro,
  ocultando la ruta, la cadena de consulta, `Cookie` y `Referer`.
- Errores de la aplicación: un error de la base incluye los valores de la consulta, **con cédulas**.
  Quedan en AWS 30 días, con acceso restringido, **sin enmascarar** (excepción de la spec §10).

**Esto es CA-29** (cambiado en la 0.24; pendiente del escrito de Edwar): alarmas sobre producción por
correo; sin registro de direcciones visitadas; errores **30 días** y solo para quien administra AWS y José,
como excepción al enmascarado hasta que DOC-32 lo resuelva (P4-9, P4-16). Grafana y el servidor de
pruebas, después.

### 5.7 PA-35, PA-36 y CA-50

- La revisión de vulnerabilidades va en el flujo (§4, pasos 1 y 5). Los 24 hallazgos altos del ensayo se
  atacan con la imagen base al día y sin herramientas de compilación; lo que no tenga arreglo en
  Debian se acepta por escrito (P4-7).
- CA-50 es configuración de la base y de AWS (§7).

### 5.8 El primer usuario y los datos inventados del ensayo

La imagen de producción no siembra al arrancar ni al desplegar, y el ensayo lleva la base vacía y los
tokens de Authentik vacíos: sin un paso a mano no hay quién entre.

- **Antes de sembrar**, en J4-7 se comprueba que desde una dirección no permitida no se entra (J4-3): la
  cuenta que se va a crear tiene una contraseña conocida.
- Después, AWS corre **una vez, como tarea suelta**, `php artisan db:seed --force` (sin prefijo,
  §5.1) sobre una base aparte (`<base_imagen>`, nunca `<base_prod>`, `<base_prod_2>` ni un destino de
  copia). Con el calendario del 31 solo se usaría después del corte, para probar las tareas (J4-8;
  propuesta). `DatabaseSeeder` no usa paquetes de desarrollo y deja el superadministrador de demostración,
  Inclusión Social y Calle.
- Se entra por el **formulario propio** (la entrada de emergencia del superadministrador), sin Authentik.
  La contraseña de ese usuario está escrita en el repositorio: **se cambia en la primera entrada**,
  desde el perfil (el sistema no lo obliga con esta cuenta). `<base_imagen>` se borra al terminar la prueba.
- Lo demás, **inventado**, desde las pantallas: personas, documentos, fotos, un turno abierto y un caso
  de derivación. Los sembradores de demostración que se niegan en producción no se usan.
- AWS-09 comprueba antes, en local, que esa orden corre dentro de la imagen.

## 6. Criterios, pruebas y dónde se verifican

| CA | En local | En GitHub | En el ensayo de AWS | Al corte o después |
|---|---|---|---|---|
| CA-12 | `ProgramadorTest`, `PendientesTest`; las pruebas de cada tarea, en PostgreSQL | | Un rato, vigiladas, sin la copia real | Encendido (§5.4). **Aquí se cierra** |
| CA-29 | La guía | | Provocar cada alarma | Alarmas activas sobre producción |
| CA-48 | `SaludTest`, `ProxiesTest`, `ArranqueTest`, `ImagenTest`; la imagen corriendo en local (AWS-09) | La imagen ARM64 se construye | 300 archivos en varias tandas, ZIP grandes, `https`, IP real, quitar base y bucket | |
| CA-49 | `FlujoAwsTest`, `VulnerabilidadesTest` | Despliegue con el rol; una vulnerabilidad sin aceptar detiene | Desplegar dos veces y volver | Informe antes de abrir |
| CA-50 | | | La cuenta de Documenta no abre PQRSD ni al revés; restaurar | Alerta de gasto activa |
| CA-55 | `test_ca55_la_pasada_avisa_solo_si_todo_subio` | | La alarma salta sin dato | Se apaga tras la última pasada |

**En local se puede casi todo:** `aws` y `php` falsos, un doble de S3 y `docker` en este equipo, con el que
ya se probó la imagen del ensayo 3 (la construye la sesión principal; los agentes no corren `docker`).
**Solo se ve en J:** el flujo de GitHub y el OIDC, ARM64 de verdad, Inspector, S3 y sus permisos, el
balanceador, los candados con dos tareas y las alarmas.

## 7. Lo que hace quien administra AWS (no es código)

- Proveedor OIDC de GitHub y el rol de despliegue: subir al registro, **consultar las etiquetas y leer
  los hallazgos** de la revisión (también los de Inspector, si se usa), registrar y **describir**
  definiciones, correr la tarea suelta y **describir tareas** (código de salida), actualizar y
  **describir servicios**, ver la salud del balanceador y pasar **solo** los roles de esas tareas.
- **Dominio, DNS y certificado TLS**, del ensayo (con el subdominio para probar con celular) y de
  producción, y **redirección de HTTP a HTTPS** en
  el balanceador (P4-18).
- **Ensayo** (§4-E, CA-51): entra solo quien prueba; `AUTHENTIK_API_TOKEN` y
  `AUTHENTIK_PASSWORD_TOKEN` **vacíos** (el clon no escribe en el Authentik de producción); base y
  bucket de ensayo. Como GitHub y una comprobación externa no entran, el flujo del ensayo se queda con
  la salud del balanceador, y `/health` lo pide quien prueba; la alarma se ensaya con la línea de
  error que deja en el registro.
- **DNS:** lo administra José desde Hostinger: registros de validación del certificado, subdominio del
  ensayo y el cambio del corte.
- Inspector activado sobre el registro de imágenes.
- Registro de imágenes con revisión de vulnerabilidades y etiquetas que no se sobrescriben.
- Servicio web (puerto 8080, balanceador con `/up`, reversión automática de un despliegue fallido) y
  servicio del programador con **cero tareas**, sin solapar al desplegar y con proceso de inicio.
- Rol de la tarea (el de la entrega 3), sin llaves, con los permisos por prefijo de §5.2; salida hacia S3 y
  Authentik.
- Secretos y variables de la tarea; `APP_KEY` puesta a mano (en el ensayo de esta entrega, una propia del
  ensayo).
- Balanceador: HTTPS, espera por encima del ZIP más grande medido (PA-30). Si hay cortafuegos web
  (WAF), que no rechace las cargas de 150 MB.
- Base: cuenta y base propias sin acceso a las de PQRSD, límite de conexiones para la cuenta,
  respaldos y **procedimiento de restauración probado** (restaurar en una instancia aparte y sacar
  solo la base de Documenta). Respaldos de los archivos: versiones del bucket, probadas restaurando.
- Identidad del VPS: ampliar a `usuarios-hc/*` y `cierres/*` (P-1 del plan de la entrega 3) y permitir publicar la señal (§5.5).
- Alarmas, canal, plazo de los registros y alerta de gasto.
- Registros de RDS: PA-54, decidida por José (2026-12-30): apagarlos para las cuentas de Documenta; J4-10.

**Tres bases el jueves 31** (`<base_ensayo>`, `<base_prod>`, `<base_prod_2>`): el web atiende
solo una a la vez, así que no cambian las cuentas de conexiones ni los límites de 100 y 60.

**Conexiones.** 20 por tarea web, unas 5 del programador y 5 a mano. Con dos tareas, 50; **durante un
despliegue puede haber cuatro tareas, 90**. La cuenta de la guía de DOC-40 (41 por instancia, o 79 con
pruebas y producción de Documenta en la misma) no incluye a PQRSD: lo que cabe es `max_connections`
**menos lo que use PQRSD** y las reservadas (PA-37). Se limita cuántas tareas extra arranca el
despliegue.

**P4-17, decidida (José, 2026-12-30):** dos tareas web de 1 vCPU y 8 GB; **se abre con una**. Falta decir
cuándo se enciende la segunda y quién. Con el límite de PA-37 (100 en producción) caben las cuatro tareas
de un relevo (90); el de ensayo (60) alcanza para una tarea y su relevo (50), no para dos. Con las reglas de
encendido no choca: desde 0 se sube a **una**, y pasar de una a dos no es encender desde 0. El flujo no cambia
cuántas tareas hay.

## 8. Orden de despliegue y ramas

1. Construir en `feature/doc39-entrega4-aws` (desde `714cf68`), con `qa` antes de cada commit local. El
   primer commit lleva la spec v0.24 y los planes y tareas.
2. A `develop` cuando José lo pida, después de PA-36 y de la entrega 3, con commit de fusión: en el
   servidor de pruebas se comprueba que nada cambió (no corre la imagen: eso se ve en AWS).
3. Miércoles 30: imagen del corte (`aws.yml` sobre `main`, solo construir). Jueves 31: ensayo único, con las
   comprobaciones de J4-7 dentro. Necesita J4-1 a J4-6 y el paso a `main`.
4. A `main` cuando se cumplan las **dos** condiciones que escribió Edwar (2026-12-28, **F-16**,
   `../../fuentes/2026-12-28-respuesta-edwar-doc35-doc37.md`): DOC-35 (**PWD-01, PWD-10 y PWD-12**; las ejecuta
   Brandon y José carga las llaves, previsto del 28 al 30 de diciembre, lo comunica José) y DOC-37
   (**CLI-06, CLI-07, los textos, `qa` y la verificación en MariaDB y en Pruebas**). **Esa noche, antes de fusionar, José saca a mano un
   snapshot del VPS y comprueba que aparece** (paso J25-15 de las entregas 2 y 5; no se saca mientras exista una base
   temporal con datos reales; se borran antes: PA-52, José, 2026-12-29). Hasta entonces AWS no puede ser
   producción.

Las entregas 2 y 5 siguen en `feature/doc39-entregas-2-y-5`, desde la punta de esta.

## 9. Riesgos y vuelta atrás

| Riesgo | Qué se hace |
|---|---|
| `develop` → `main` sigue bloqueado al acercarse el corte | Sin `main` no hay corte. Edwar respondió (F-16): faltan las dos condiciones del §8, punto 4 |
| El flujo de GitHub y la imagen ARM64 se prueban tarde | La imagen corre antes en local (AWS-09); primera corrida el miércoles 30, con J4-1 a J4-6 |
| Construir ARM64 con emulación tarda mucho y gasta minutos | Runner ARM; si no, medir y decidir (P4-4) |
| 20 procesos no alcanzan en el cambio de turno o con varios ZIP a la vez | Medir en el ensayo; sumar tareas antes que procesos (ojo con las conexiones) |
| Durante un despliegue conviven dos versiones: una pantalla puede pedir estilos que la otra no tiene | Segundos; desplegar fuera del cambio de turno |
| Candado o salida del programador no se comportan como se espera | Se ven al probar las tareas después del corte, antes de encenderlas (J4-8) |
| Fargate corta a los 30 s (máximo 120) las descargas largas al desplegar | Subir a 120 y desplegar fuera de las horas de reportes |
| Una migración incompatible se aplica sola con un `push` a `main` | P4-22: `AWS_SOLO_CONSTRUIR=si` antes de fusionar y desplegar a mano (§4.1) |
| Un aviso de versión en la base de producción antes de copiar detiene el corte | Anuncio apagado hasta después de la copia (§4) y destino vacío en la lista previa |
| El programador con 0,5 GB no alcanza para miniaturas grandes | Medir; la primera pasada va aparte, con más memoria |
| Tareas apagadas tras el corte: RN-20, RN-25 y RN-33 sin cumplirse | Fecha tope: la primera semana (PA-48) |
| Edwar no escribe la enmienda o la rechaza | §10: se sabe qué partes se caen |
| `/health` es público y toca la base y el bucket, también en el VPS | No devuelve nada; el costo por visita es mínimo |
| DOC-37 cambia `bootstrap/app.php` o `routes/console.php` | Quien se fusione segundo resuelve y corre la suite |

**Vuelta atrás.** Antes del corte producción no usa nada de esto: basta apagar los servicios de AWS.
En AWS, un despliegue malo se revierte a la revisión anterior de la definición de tarea; si hubo una
migración incompatible, es caso de restauración (§4.1). El programador se apaga pasando a cero. El código en
el VPS se revierte como cualquier otro cambio. Volver del todo al VPS después de abrir es de la
entrega 5.

## 10. La constitución: qué depende de la enmienda y qué no

Está por encima de la spec; este plan no la resuelve.

**Fila «Ambiente»** («Ubuntu + nginx + php-fpm»; la plantilla dice Docker). La entrega 4 construye Docker con
Apache en Fargate. La enmienda está **propuesta y pendiente del escrito de Edwar** (P4-15).

| Depende de la enmienda | No depende (sirve igual en un servidor) |
|---|---|
| AWS-05 (la imagen), AWS-06 (construir y desplegar contenedores), la parte de contenedores de AWS-08, J4-1 a J4-3 y J4-7 | AWS-01 (`/health`), AWS-02 (proxies, necesaria tras cualquier balanceador), AWS-03 y 04 (programador), AWS-07 (señal de la pasada) |
| Y, de la entrega 5: la imagen del ensayo real, el corte y COR-08 | El guion de la copia, la marca, la bajada de archivos |

Construir en una rama no la contradice en lo publicado; **fusionar a `main` y abrir en AWS sin la enmienda
sí**. Lo decide Edwar.

**Fila «Base de datos»** («MySQL (pruebas en SQLite)») y **principio VII** (verificar contra MySQL). El
destino de la imagen en producción es PostgreSQL. **Ninguna tarea de esta entrega depende de esa
enmienda para construirse ni para ensayarse** (la imagen trae `pdo_mysql` y `pdo_pgsql`, y AWS-01 y 04
se prueban en los tres motores). Depende de ella **usar este despliegue como producción**: la base de
producción en PostgreSQL con datos reales, J4-9 y J4-8 (detalle en el §11 del plan de las entregas 2 y
5). Tampoco se resuelve aquí.

**Principio VIII** («`main` a producción, por GitHub Actions»): choca con P4-22 (una migración incompatible
se despliega a mano). Solo afecta a cómo se opera después de COR-08 y a lo que AWS-08 documenta; ninguna
tarea cambia de diseño. Se reporta, no se resuelve.

## 11. Respuestas y lo que queda abierto

**P4-1 a P4-22, respondidas** (José, 2026-12-28): todas como se propusieron, con Apache (P4-1), los errores
30 días sin enmascarar y sin registros de acceso (P4-9, P4-16), el rato de programador en el ensayo (P4-14),
`hosts` más un subdominio solo para el celular (P4-18) e Inspector (P4-19). Su contenido está en las
secciones de arriba.

| Abierto | Quién |
|---|---|
| Escrito sobre CA-29 (P4-10) y sobre la fila «Ambiente» (P4-15); la enmienda de «Base de datos» y VII (§10) | Edwar |
| ¿La cuenta deja crear el proveedor OIDC? (P4-5) Si no, llaves de un usuario mínimo (§4) | AWS (José pregunta) |
| P4-17: **decidida** (José, 2026-12-30); falta cuándo se enciende la segunda tarea web | José |
| PA-37: presupuesto y límite de conexiones con PQRSD | Edwar |
| PA-43: quién corre la pasada (no cambia AWS-07) | José |
| Desbloqueo de `main`: las dos condiciones de F-16 (§8, punto 4) | DOC-35: Brandon y José. DOC-37: sin fecha |
| **PA-54:** **decidida** (José, 2026-12-30): apagar los registros de RDS solo para las cuentas de Documenta; si RDS no lo permite, vuelve a decidir (J4-10). Falta comprobar que se pueda | José, con quien administra AWS |
