# DOC-39, entrega 3 «Archivos en S3»: plan

> **Entrega 3 aprobada** (spec v0.22; José, 2026-12-26). Se construye de ARC-01 a ARC-12, una tarea
> por agente, con `qa` antes de cada commit local y sin push.
>
> **2026-12-27:** ARC-13 se sumó después, en §11 (spec v0.23).

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.23 (aprobada en v0.22), §4-A. PA-01, 02, 20, 25, 27, 28, 30, 31 y 32 resueltas; P-1 a P-5 respondidas; respuestas del 2026-12-27 en §11 |
| Tareas | [tasks-entrega-3.md](tasks-entrega-3.md) (prefijo `ARC-`) |
| Criterios | CA-41, CA-42, CA-43, CA-44, CA-46 y CA-47 |
| Fuente del código | DOC-40, commit `ef76bff` (rama `ensayo/aws`, sin push) en `C:\laragon\www\Repository_Medellin_ensayo`, solo lectura. **No se fusiona: se rehace** (spec §4-A) |
| Base | Rama `feature/doc39-entrega3-s3`, desde la punta de la entrega 1 (`9b0239b`). Se construyó sin PA-36 (§3); el 2026-12-27 se le unió PA-36 (`c18af35`), con el `composer require` de ARC-01 repetido sobre su lock |
| Fecha | 2026-12-26; ajustado el 2026-12-27 (§11, spec v0.23) |

Sin migraciones, sin permisos ni Policies nuevas, sin acciones de auditoría nuevas (cambia **cuándo**
se registran seis), sin cambios en `config/repositorio.php`, `Componente::REGLAS` ni rutas. Sin
`CHANGELOG.md` ni manual: los usuarios no deben notar nada. Una sola vista nueva (aviso de archivo que
no se pudo abrir).

## 1. Qué se trae de DOC-40 y qué no

Igual que en la entrega 1: **se aplica el cambio, no se sobrescribe el archivo**, y no se copian los
comentarios que nombran el ensayo. El cambio se lee con
`git -C C:\laragon\www\Repository_Medellin_ensayo show ef76bff -- <archivo>` (su padre es `375f774`).

| Pieza de DOC-40 | Destino | Cómo | CA | Tarea |
|---|---|---|---|---|
| `composer.json`: `league/flysystem-aws-s3-v3:^3.25.1` | Se rehace | `composer require` en la rama. **El `composer.lock` del ensayo no se trae** (§3) | CA-41 | ARC-01 |
| `config/filesystems.php`: `report`, `retain_visibility => false`, `connect_timeout => 5` | Tal cual (misma base) | El diff. Sin `options.ACL`: AWS probó que no hace falta | CA-41, CA-43 | ARC-01 |
| `tests/Feature/ArchivosS3/DiscoComoS3.php` | Tal cual, más una forma de hacer fallar la lectura | Archivo nuevo | todos | ARC-01, ARC-04 |
| `AlmacenamientoDocumentos`: `rutaLocal` y `miniatura` bajan a un temporal | Tal cual (misma base) | El diff; el `RuntimeException` pasa a ser el aviso de ARC-04 | CA-41, CA-42 | ARC-02 |
| `AlmacenamientoDocumentos`: aviso si no se puede guardar o copiar | Tal cual | El diff | CA-44 | ARC-03 |
| `DescargaController`: `close()` comprobado y temporales borrados | Tal cual (misma base) | El diff | CA-42 | ARC-02 |
| `Admin/Turnos/DerivacionController` y `Admin/SeguridadCctv/ReporteController`: igual, en sus ZIP | **Se rehace** | La entrega 1 cambió los dos archivos: aplicar el cambio a mano | CA-42 | ARC-02 |
| `app/Support/ZipEvidencias.php` | Solo el comentario | | | ARC-02 |
| `DocumentosTest`, `FotosYCasosTest`, `ZipYExcelTest`, `FalloAlGuardarTest`, `AccesoTest`, `QaDoc40Test` | Se traen **renombradas** a los CA de DOC-39 (los números de DOC-40 chocan) | Ver la tabla de abajo | CA-41 a 44 | ARC-02, 03, 08, 09 |
| `ArranqueTest` | **En parte** | Las pruebas del disco (paquete, ACL, sin llaves, `local` por defecto) pasan a `ConfiguracionTest`; la de «sin llaves» se adapta, porque recorre `docker/`. Las que ejecutan `docker/ensayo/entrypoint.sh` **no**: ese archivo no existe en la rama | CA-41, CA-43 | ARC-01 |
| `docker/ensayo/Dockerfile` y `entrypoint.sh` | **No entra** | Solo del ensayo (PostgreSQL, `php -S`, siembra de demostración). La imagen de producción es de la entrega 4 | | |
| `.dockerignore` | No entra | Va con la imagen de la entrega 4 | | |
| `bootstrap/app.php`: `/health` y `trustProxies` de `10.20.0.0/23` | No entra | Es de AWS, no de los archivos: entrega 4. **El ensayo de AWS lo necesita** (§6 y P-4) | | |
| `ensayo-cambios.md` y spec, plan y tareas de DOC-40 | No entran | Se quedan en `ensayo/aws`; la spec ya los cita | | |

| Prueba de DOC-40 | Nombre en DOC-39 |
|---|---|
| `test_ca01` a `ca06` (documentos, enlaces, fotos, casos, fichas) | `test_ca41_…` |
| `test_ca07` a `ca10` (ZIP y Excel) | `test_ca42_…` |
| `test_ca11`, `ca12`, `ca14` (direcciones, permisos) y `ca13` (sin llaves) | `test_ca43_…` |
| `test_pa03_…` (fallo al guardar) | `test_ca44_…` |
| `test_ca07_qa…`, `ca08_qa…`, `pa03_qa…` | Dentro de las anteriores, en el archivo de su tema |

DOC-40 quedó guardado en `ef76bff`, sin push: solo existe en este equipo.

## 2. Lo que la spec pide y DOC-40 no hizo

| # | Qué falta | De dónde sale | CA | Tarea |
|---|---|---|---|---|
| 1 | Si no se puede **leer** un archivo (S3 sin respuesta o acceso negado), hoy sale error 500 en descargas, vista previa, fotos, soportes y miniaturas. Peor: si la lectura para una miniatura falla, el Excel sale **sin la foto y sin avisar** | §4-A; DOC-40 C-10 | CA-44 | ARC-04, ARC-05 |
| 2 | Seis lugares auditan **antes** de saber si el archivo se puede entregar | PA-31; DOC-40 C-06 | CA-44 | ARC-06 |
| 3 | `miniaturas:generar` baja en cada pasada todas las miniaturas ya hechas, y en consola sus temporales solo se borran al final | §4-A; DOC-40 C-08 | CA-46 | ARC-07 |
| 4 | Los tres Excel sueltos dejan su temporal (con nombres y cédulas) si fallan, y `Xlsx` no comprueba `close()` | §4-A; DOC-40 C-11 | CA-42 | ARC-02 |
| 5 | El ZIP de carpeta no amplía el tiempo de PHP | PA-30 | CA-42 | ARC-02 |
| 6 | No hay pasada nocturna con candado ni comprobación contra la base | §4-A; DOC-40 C-02 | CA-47 | ARC-10, ARC-11 |

Sin cambios de código, pero con CA: los límites de subida (entrega 4, CA-48) y el bucket y el rol
(§7).

## 3. La base: sin PA-36 (historia)

> **Historia.** Así se construyó, del 2026-12-26 al 2026-12-27. Ese día PA-36 se terminó (`c18af35`,
> Filament 5.12.7, `composer audit` sin avisos) y se unió a esta rama repitiendo el `composer require`
> de ARC-01 sobre su lock (cabecera y §8). Lo que sigue describe la base de entonces.

PA-36 quedó en commit local (`f237551`, rama `feature/doc39-pa36-dependencias`), pero **se detuvo en
un paquete** (Filament sigue en 5.10.3, con 15 avisos, 5 altos). Por decisión de José, en ese caso la
entrega 3 sale de la punta de la entrega 1. Esta rama tiene el lock de antes: Laravel 12.68.0 y 139
avisos en 28 paquetes. **Esos avisos son de PA-36 y aquí no se tocan.**

- ARC-01 hace `composer require league/flysystem-aws-s3-v3:"^3.25.1"`, **sin `-W`**.
- **Probado el 2026-12-26** sobre una copia de `composer.json` y `.lock` fuera del repositorio: entran
  5 paquetes (`aws/aws-sdk-php` 3.415.6, `aws/aws-crt-php` 1.2.7, `league/flysystem-aws-s3-v3` 3.35.3,
  `mtdowling/jmespath.php` 2.11.0 y `symfony/filesystem` 7.4.27), ninguno sube y **ninguno trae
  avisos** (siguen los 139). No hizo falta saltar el bloqueo de Composer.
- Criterio de `composer audit` para esta entrega: **los paquetes que entran no traen avisos altos ni
  críticos**, y el total no crece. El SDK usa el Guzzle del lock (7.15.5), que ya tiene un aviso alto:
  lo cierra PA-36.
- Si el día de construir Composer se niega a resolver por los avisos (Composer 2.10 bloquea esas
  versiones al resolver), se repite **solo esa orden** con `--no-security-blocking`, se anota en la
  tarea, y se comprueba igual que solo entren paquetes nuevos y sin avisos altos ni críticos. No se
  cambia `composer.json` para eso ni se sube otro paquete.
- **Quien se fusione segundo** (PA-36 o esta entrega) no resuelve `composer.lock` a mano: toma el de
  `develop` y repite su orden de Composer. Si PA-36 sube Laravel o Flysystem debajo de este código, se
  repite la suite (las respuestas de descarga de ARC-04 dependen de ellos).
- `composer require` dispara guiones (`filament:upgrade`, publicación): con `git status`, que de ellos
  no salga ningún cambio.

El SDK pide `ext-simplexml`, `ext-json` y `ext-pcre`; `simplexml` viene con el paquete `php-xml`,
que el servidor ya necesita por `xmlreader`. Confirmarlo en pruebas y producción antes del PR, porque
`bin/deploy.sh` corre `composer install`.

## 4. Cómo se construye

### 4.1 Disco local y S3, el mismo código

`REPOSITORIO_DISCO` decide (`local` por defecto). Con `local`, `rutaLocal` devuelve la ruta real,
como hoy. Con otro disco, baja el archivo a un temporal que se borra al terminar la petición. No hay
ninguna otra rama por disco en la aplicación.

`.env.example`: se documenta `REPOSITORIO_DISCO=local` junto a las variables `AWS_` que ya están.

### 4.2 Leer (CA-44 y PA-31)

Todo lo nuevo vive en `AlmacenamientoDocumentos`:

- Una excepción, `ArchivoNoLegible` (extiende `RuntimeException`), que se registra y se pinta con
  `errors/archivo-no-disponible` (ARC-05): «No se pudo abrir el archivo. Inténtalo de nuevo en un
  momento.» Código 503. No redirige: la vista previa va dentro de un `iframe` de la misma ficha y
  una redirección metería la ficha dentro de sí misma.
- `existeRuta`: atrapa `UnableToCheckExistence` y lanza el aviso. Un archivo que de verdad no está
  sigue respondiendo como hoy (404, o se salta en los ZIP).
- Para entregar: **primero se abre el flujo** (`readStream`) y solo entonces se arma la respuesta,
  con las mismas cabeceras de hoy. `Storage::response` y `download` abren el archivo cuando ya
  salieron las cabeceras, y `HeadObject` responde aunque la llave de cifrado esté negada: no sirven
  de comprobación.
- `contenido`, `rutaLocal` y `miniatura`: si la lectura devuelve vacío o falla, el mismo aviso.
- `miniaturas:generar` atrapa el aviso por foto, lo registra y sigue con la siguiente.

Lectores que pasan por ahí: `DescargaController` (descargar, versión, vista previa y ZIP),
`Admin/Turnos/DerivacionController` (foto, enlace firmado, ZIP), `Admin/SeguridadCctv/FichaController`,
`Publico/DerivacionController` y `Publico/SeguridadCctvController` (soportes),
`UsuarioHcFotoController`, `CierreController` y, por `miniatura`, los Excel.

**Auditoría (PA-31).** En `descargar`, `descargarVersion`, `FichaController::archivo`,
`DerivacionController::foto`, `CierreController::descargar` y `UsuarioHcFotoController::ver`, la
línea `Auditor::registrar` pasa **después** de abrir el archivo. Los ZIP ya auditan después de
armarse. Las descargas que hoy no se auditan quedan igual (spec aparte). Un corte a mitad del envío
no se puede detectar: «entregado» quiere decir que el archivo se pudo abrir (P-3).

### 4.3 ZIP y Excel (CA-42, PA-30)

Los tres ZIP y los tres Excel sueltos borran sus temporales si algo falla (`try`/`catch`, como
DOC-40), `Xlsx` comprueba `close()`, y el ZIP de carpeta usa
`set_time_limit(config('repositorio.zip_reportes.segundos'))`.

PA-30 y P-2: CA-42 se comprueba contra **la descarga más grande que hoy se pide en producción**:
**medir en el ensayo el más grande que hoy se pide en producción** y
subir la espera del balanceador por encima (configuración de AWS, no código). Solo si no alcanza se
baja un tope o se arma aparte, y eso vuelve a la spec. No se agregan topes (P-2, decidido).

### 4.4 Miniaturas (CA-46)

`miniatura()` se parte en dos: **generar si falta** (sin medir ni bajar nada) y medir para el Excel.
`miniaturas:generar` lista `miniaturas/` **una vez**, salta las que están y llama solo a la primera
parte. Con `local` se porta igual. La primera pasada en AWS sí baja todas las fotos sin miniatura:
se corre una vez a mano, antes de encender el programador (entrega 4; PA-32).

### 4.5 Llevar los archivos de producción (CA-47, P-5)

> **Cambia el 2026-12-27 (§11).** La pasada la corre `root` desde una copia del guion fuera de la
> carpeta web: recibe la carpeta de la aplicación en `DOCUMENTA_DIR`, no sigue enlaces y no escribe en
> `storage/logs`. Donde esta sección diga otra cosa sobre el guion, su registro, su candado, la línea
> de cron o el usuario, vale §11. Quién corre `archivos:verificar` queda abierta (PA-42).

Sin código de la aplicación para subir. **Una pasada completa por cron cada noche**, sin servicio de
systemd ni `inotifywait`.

- `bin/subir-archivos-s3.sh`:
  - `aws s3 sync` de `documentos/`, `usuarios-hc/` y `cierres/` de `storage/app/private` a las mismas
    rutas del bucket. **Nunca `--delete`.** Bucket y región por variables de entorno (abajo).
  - **Candado** con `flock -n`: si hay una pasada en marcha, la nueva no arranca, lo anota y sale con
    error. El sistema suelta el candado aunque el proceso muera o la máquina se reinicie. Con el
  `flock` falso de las pruebas solo se ve que el guion respeta su respuesta: **el candado real se
  comprueba en Linux** (J-3, o donde haya `flock`).
  - Salta la carpeta que no tenga archivos. Si una falla, sigue con las otras y sale con error.
  - Cada pasada anota inicio, fin y resultado (PA-41).
- **Cron:** una línea propia, una vez por noche, que llama al guion con `bash` y guarda la salida en
  un archivo. **No se usa `schedule:run`:** encenderlo dispararía lo pendiente desde el 11-nov (PA-32).
- **La última pasada** se corre a mano en la ventana del corte, con la aplicación en mantenimiento. Si
  la de la noche sigue en marcha, se espera a que termine y se corre otra.
- `php artisan archivos:verificar`, **después de la última pasada** (solo lee, sin auditoría porque no
  cambia datos): junta las rutas de `documento_versiones`, `recepciones`, `usuario_hc_fotos` y
  `cierres`, lista una vez cada carpeta que la base nombra y dice cuántas faltan y cuántas tienen otro
  tamaño (las rutas no llevan datos personales). Sale con error si hay alguna. Usa el disco `s3`
  aunque `REPOSITORIO_DISCO` sea `local`. Desde dónde y con qué llave se corre está abierto (PA-42;
  la recomendación es correrla desde AWS); nunca como `root` en el VPS.

**De dónde sale cada dato en el VPS.** `bin/deploy.sh` corre `config:cache`: con la configuración en
caché, una variable puesta en la consola o en la línea de cron **no llega** a la aplicación.

| Dato | Lo lee el guion | Lo lee `archivos:verificar` |
|---|---|---|
| Bucket y región (no son secretos) | `AWS_BUCKET` y `AWS_DEFAULT_REGION`, puestas en la línea de cron (o en la consola, en la última pasada) | Las mismas dos variables en el `.env` del VPS, **seguidas de `sudo -u www-data php artisan config:cache`** (nunca como `root`) |
| Llave de subida | `/root/.aws/credentials`: la pasada la corre `root` (§11) | **No la de `root`:** `archivos:verificar` no se corre como `root`; quién la corre y con qué llave sigue abierto (PA-42, §11.7). En el `.env`, `AWS_ACCESS_KEY_ID` y `AWS_SECRET_ACCESS_KEY` quedan vacías |

- La llave queda en un solo sitio, fuera del repositorio y del `.env`: la aplicación web no la tiene.
  `archivos:verificar` **no se corre como `root`** (la orden vive en la carpeta web, que la web puede
  cambiar): **sigue abierto quién la corre y con qué llave** (PA-42, §11.7).
- El bucket y la región quedan en dos sitios: si no coinciden, la comprobación sale con faltantes.
- `docs/ARCHIVOS-S3.md` solo nombra las variables y el archivo. **Los valores los pone José a mano:**
  ninguna llave pasa por el repositorio ni por una IA.

**En esta entrega no se instala nada en el VPS:** ni el cron, ni programas, ni llaves. ARC-11 deja el
guion, la línea de cron y la documentación, y prueba en local lo que se puede. Instalarlo lo autoriza
José aparte (J-3); antes se confirma que el VPS tiene `aws` y `flock`. Las llaves van solo en el VPS,
nunca en el repositorio; la segunda subida (26-dic) usó una llave nueva.

**P-1 (decidido: sí).** La identidad del VPS pasa a cubrir también `usuarios-hc/*` y `cierres/*`, pero
**el cambio en AWS va con la entrega 4**. Aquí solo toca el guion (tres carpetas) y la documentación
de permisos (ARC-11); `archivos:verificar` (ARC-10) ya mira todas las rutas de la base. Si antes de
ese cambio aparece un archivo en esas dos carpetas, la pasada sube `documentos/`, falla en la otra y
queda anotado.

## 5. Criterios y pruebas

| CA | Prueba (`tests/Feature/ArchivosS3/`) | Además | Tareas |
|---|---|---|---|
| CA-41 | `ConfiguracionTest`, `DocumentosTest`, `FotosYCasosTest` | AWS: reiniciar y reabrir; nada en el disco de la tarea. Pruebas: igual que hoy con disco | ARC-01, 02, 08 |
| CA-42 | `ZipYExcelTest` | AWS: medir los ZIP y los Excel más grandes | ARC-02, J-2 |
| CA-43 | `ConfiguracionTest`, `AccesoTest` | AWS: bucket cerrado sin permiso, tarea sin llaves, rol solo sobre su bucket | ARC-01, 09, J-2 |
| CA-44 | `FalloAlGuardarTest`, `FalloAlLeerTest`, `AuditoriaDeEntregaTest` | AWS: con el permiso de lectura quitado | ARC-03 a 06, J-2 |
| CA-46 | `MiniaturasTest` | AWS: dos pasadas seguidas | ARC-07, J-2 |
| CA-47 | `VerificarArchivosTest`, `SubidaTest` (con `aws` y `flock` falsos; el candado real, donde haya `flock`) | Ensayo y corte: informe del comando; dos pasadas a la vez en el VPS; el VPS no puede borrar | ARC-10, 11, J-3 |

Las pruebas comparan el **contenido**, no solo el código 200. Cada agente prueba las suyas en SQLite
(o en MariaDB y PostgreSQL con una base propia, nunca `documenta_pruebas` si hay otro en marcha); las
suites completas en los tres motores las corre la sesión principal en cada pasada de `qa`. La única
consulta nueva (`archivos:verificar`) lee columnas sueltas, sin agrupación, juntas ni JSON.

## 6. Qué se verifica dónde (PA-28)

| Dónde | Disco | Qué |
|---|---|---|
| Local (pruebas) | `DiscoComoS3` y `local` | Toda la lógica de los dos caminos; suite completa en los tres motores |
| Servidor de pruebas (`develop`) | `local`, **sin S3 ni llaves** | Que todo lo de hoy sigue igual: subir, abrir, copiar, los tres ZIP, los Excel con fotos, la vía pública |
| Ensayo de AWS | `s3`, **bucket de pruebas** | El paquete, el rol, los permisos, el cifrado, los tiempos, las partes en archivos grandes, el reinicio, las miniaturas y el fallo al leer |
| Corte (entrega 5) | bucket definitivo | `archivos:verificar` (desde dónde y quién, PA-42); que el VPS no pueda borrar |

`report => true` y el paquete llegan a producción inactivos. **Lo propio de S3 no se ve en el
servidor de pruebas** (ya anotado en la spec).

**El ensayo de AWS necesita una imagen** (P-4, decidido) con este código más lo del ensayo (`docker/ensayo/`,
`/health`, `trustProxies`, puerto 8080). Sale de una rama desechable, sin PR, con la rama de la
entrega 3 más esos archivos; la arma José.

## 7. Lo que hace quien administra AWS (no es código)

> **2026-12-27 (§11.6):** no hay nada nuevo que pedir a AWS. La región es `us-east-2`, confirmada. Que
> la identidad del VPS **no pueda leer** el bucket pasa a importar también por §11.3.

- Bucket definitivo privado, cifrado, sin borrado automático y con versiones; el de pruebas, aparte.
- Rol de la aplicación, sin llaves y solo sobre su bucket: listar, leer, escribir, borrar solo lo que
  hoy se borra y, en el real, la llave de cifrado (incluido `kms:Decrypt`). Es el rol de la tarea de
  Fargate (PA-02).
- Identidad del VPS: subir y listar, **nunca borrar**; desde su IP; vence el 2027-03-31. Ampliarla a
  `usuarios-hc/*` y `cierres/*` (P-1), con la entrega 4.
- Balanceador: la espera por encima de lo medido (PA-30), junto con nginx y PHP (C-15, entrega 4).
- PA-27: en el bucket definitivo nadie lee hasta el corte, con fecha límite 2027-03-31; las copias
  de ensayo se borran.

## 8. Riesgos y vuelta atrás

| Riesgo | Qué se hace |
|---|---|
| **Carpetas y derivaciones no tienen tope** en el ZIP: cada archivo cuesta 59 a 92 ms antes de empezar a bajar | J-2 mide el mayor real; P-2 |
| Excel de supervisión y de derivaciones: preguntan a S3 archivo por archivo (hay 1 576 supervisiones y 1 533 derivaciones) y podrían pasar de 60 s | J-2 los mide; si no alcanzan, se decide con la cifra. No se optimiza antes |
| Los ZIP bajan todo antes de armarse: ocupan el doble en disco | El de CCTV ya tiene tope de 1 GB; vigilar el disco de la tarea en J-2 |
| Fotos fuera de `documentos/` (`usuarios-hc/`, `cierres/`): la identidad del VPS no las puede subir hasta la entrega 4 | Hoy esas tablas están vacías; la pasada falla a la vista y `archivos:verificar` las delata (P-1) |
| La pasada nocturna deja de correr o falla y nadie lo ve (PA-41, abierta) | Cada pasada deja registro y sale con error; la alarma, con el monitoreo de la entrega 4 |
| Hasta instalar la pasada, lo nuevo (unos mil archivos por día) no está en S3; el guion y `archivos:verificar` llegan al VPS con la fusión a `main`, hoy bloqueada | Lo decide José (J-3); `archivos:verificar` delata lo que falte |
| La rama no tiene PA-36: el código se prueba sobre versiones que van a cambiar. **Historia:** desde el 2026-12-27 tiene PA-36 unido (`c18af35`) | Quien se fusione segundo repite Composer y la suite (§3); el `composer require` de ARC-01 ya se repitió sobre el lock de PA-36 |
| Una foto que no se puede reducir se vuelve a bajar en cada pasada de miniaturas | Se acepta: son pocas y queda en el registro |
| Conflictos con DOC-37 en `DerivacionController` y `AlmacenamientoDocumentos` | El que se fusione segundo resuelve y corre la suite en los tres motores |

**Vuelta atrás:** quitar `REPOSITORIO_DISCO` de la tarea deja la aplicación en `local`, sin
reconstruir la imagen; lo subido a S3 sigue en el bucket. Antes del corte producción no cambia de
disco. Traer de S3 al VPS lo subido después del corte es de la entrega 5 (CA-53). No hay migraciones
que revertir.

## 9. Preguntas

Resueltas en la spec v0.22: PA-01 (se migra; orden 1, PA-36, 3, 4, 2 y 5), PA-02 (Fargate: el rol es
el de la tarea y la primera pasada de miniaturas corre allí), PA-20 (manda DOC-39) y PA-32 (el cron
sigue apagado; la pasada nocturna va aparte).

| Abierta | Qué toca aquí | Tareas |
|---|---|---|
| PA-41 (quién se entera si la pasada deja de correr) | No frena: el guion deja registro y sale con error. La alarma, con la entrega 4 | ARC-11, J-3 |
| PA-40 (días en PostgreSQL en el servidor de pruebas) | Nada: es del corte | Ninguna |
| PA-26 y PA-29 (datos reales) | J-3 usa la base real; probar con fotos reales, solo quien Edwar nombre | J-2 con fotos reales, J-3 |

PA-25 quedó resuelta, pero el mensaje escrito de Edwar sigue pendiente para `fuentes/`.

## 10. Respuestas de José al plan (2026-12-26)

| # | Decidido |
|---|---|
| P-1 | Sí: la identidad del VPS se amplía a `usuarios-hc/*` y `cierres/*`; el cambio en AWS va con la entrega 4 (§4.5) |
| P-2 | CA-42 se comprueba contra la descarga más grande que hoy se pide en producción; un tope, si hace falta, va a la spec (§4.3) |
| P-3 | Para auditar basta con que el archivo se haya podido abrir (§4.2) |
| P-4 | La imagen del ensayo sale de una rama desechable, sin PR (§6) |
| P-5 | Una pasada por cron cada noche, con candado y la última en la ventana del corte; sin servicio ni `inotifywait`. No se instala nada en el VPS (§4.5) |

## 11. Respuestas de José del 2026-12-27 (spec v0.23)

| # | Decidido | Qué cambia |
|---|---|---|
| 3 | Imagen ilegible dentro de una página: CA-44 se da por cumplido; una imagen rota es lo esperable ahí | Sin código. La spec ya lo dice (§4-A y CA-44). No se hace el mensaje al fallar la imagen que la pasada 2 de `qa` dejó como opción |
| 5 | La pasada corre como `root`, desde una copia del guion a nombre de `root` y fuera de la carpeta web (p. ej. `/usr/local/sbin`), con la llave en `/root/.aws`. La web no puede cambiar lo que `root` ejecuta. Producción usa Apache, el VPS está en UTC y la región es `us-east-2`. No se instala todavía: pasada a mano (la última, el 26-dic, 53.540 objetos) hasta la semana del ensayo | El guion, `docs/ARCHIVOS-S3.md` y `SubidaTest` (ARC-13). Sustituye lo de §4.5 sobre usuario, registro, candado y cron, y lo de ARC-11 sobre seguir enlaces (`find -L`) |
| 8 | Descargar un archivo que no existe ya no deja auditoría: aceptado (PA-31). Auditar los intentos queda como candidato (C-31) | Sin código: es lo que hace ARC-06 |

### 11.1 La carpeta de la aplicación

El guion deja de deducirla de dónde está (`cd "$(dirname "$0")/.."`). La recibe en la variable
**`DOCUMENTA_DIR`**, como el bucket y la región, sin valor por defecto. No entra en la carpeta web
(`cd`): usa rutas completas. Sale con un error que dice qué falta, antes del candado y sin llamar a
`aws`, si:

- la variable falta o está vacía;
- no empieza por `/` (en cron, una ruta relativa dependería de dónde arranque);
- no es una carpeta, o no tiene `artisan` (no es Documenta);
- no se puede leer `storage/app/private`;
- `storage`, `app` o `private` son un enlace (se mira cada una con `-L`). **Es la variante que se
  aceptó** (fila de ARC-13): el plan pedía comparar rutas reales con `pwd -P`; `-L` da el mismo
  resultado sin entrar a la carpeta web.

### 11.2 Registro y candado (PA-43, con la propuesta de la spec por defecto)

| Qué | Dónde | Cómo |
|---|---|---|
| Registro | `/var/log/documenta/subir-archivos-s3.log`, carpeta `root:root` 0700 | Como hoy, el guion escribe en la salida y la línea de cron la redirige. El guion no nombra ningún archivo de registro |
| Candado | **La propia copia del guion** (`exec 9<"$0"`, `flock -n 9`) | Sin archivo ni variable aparte. La copia queda 0700 de `root`, así que la web no la puede abrir ni tomar el candado. No se usa `/var/lock`: cualquiera puede crear archivos allí |

Ya no se escribe en `storage/logs`: la web no puede desviar ninguna escritura de `root`. Efecto a
saber: mientras se reemplaza la copia (§11.4) no debe haber una pasada en marcha.

### 11.3 Enlaces simbólicos

**El guion no sigue ningún enlace, tampoco el de la carpeta de primer nivel.** `bin/deploy.sh` deja
`storage/app/private` a nombre de `www-data`: quien controle la web puede cambiar `documentos/` por un
enlace a `/root/.aws`, o poner dentro un enlace a un archivo de `root`, y `root` lo subiría. Seguir
solo el primer nivel dejaría abierto justo ese camino.

Lo que `qa` pidió sigue en pie (que nada se dé por vacío en silencio), porque **todo enlace es un error
visible** y la pasada sale con 1:

| Caso | Qué hace |
|---|---|
| `documentos`, `usuarios-hc` o `cierres` es un enlace (exista o no el destino) | `<carpeta>: ERROR (es un enlace; no se sigue)`; no se sube y sigue con las demás |
| Hay algún enlace dentro (`find <carpeta> -type l`) | `<carpeta>: ERROR (tiene enlaces dentro; no se siguen y lo que hay detrás no se sube)`; **sube lo demás** con `--no-follow-symlinks` |
| Sin enlaces | Como hoy. `find` sin `-L` y `aws s3 sync` **siempre** con `--no-follow-symlinks` |

- Cada carpeta cuenta una sola vez en «CON ERRORES en N carpeta(s)». No se anota el nombre del enlace
  (lo pone quien lo creó); la documentación dice con qué orden encontrarlo.
- Documenta no crea enlaces en esas carpetas. Un volumen **montado** sobre la carpeta no es un enlace y
  sube como siempre.
- La spec (PA-43) dice que si hoy alguna es un enlace «se declara». **No se construye una forma de
  declararlo:** no se sabe de ninguna. J-3 lo comprueba antes de instalar; si la hay, se monta el
  destino en ese lugar (`mount --bind`) o se vuelve al plan.
- **Riesgo de carrera, que no se cierra con este guion (R-1, §11.7).** `root` lee una carpeta que la web
  puede escribir, y las comprobaciones de enlaces se hacen antes de que `aws` lea:
  - se puede cambiar por un enlace un archivo, entre que `aws` lo lista y lo abre;
  - también una subcarpeta, o `storage`, `app` o `private`, después de la comprobación con `-L`
    (`--no-follow-symlinks` no cubre un enlace puesto en la ruta después de revisarla);
  - con miles de archivos en cola, esa ventana no es corta;
  - quien controle la web podría hacer que termine en el bucket un archivo de `root`, incluida la llave
    de `/root/.aws`.

  El daño queda acotado porque el VPS no puede leer el bucket (la identidad solo sube y lista): lo subido
  no vuelve a quien lo provocó, pero queda en el bucket.
- Los enlaces duros los frena el sistema (`fs.protected_hardlinks = 1`; J-3 lo mira).

### 11.4 La copia de `root`: instalar y actualizar a mano

**Ahora no se instala nada.** Para J-3, y queda escrito en `docs/ARCHIVOS-S3.md`:

1. José copia `bin/subir-archivos-s3.sh` **desde su equipo** (el commit que revisó) a `/root` en el VPS,
   no desde la carpeta web, que la web puede haber cambiado. No se corre `git` como `root` dentro de la
   carpeta web.
2. `install -o root -g root -m 0700 /root/subir-archivos-s3.sh /usr/local/sbin/subir-archivos-s3.sh`
3. `install -d -o root -g root -m 0700 /var/log/documenta`
4. Comprobar dueño, lugar y permisos (`ls -l`, `ls -ld`; CA-47).

**Si `root` no entra por SSH**, como dice `docs/ARCHIVOS-S3.md`: en 1, `scp` a la carpeta del usuario
propio; en 2 y 3, con ese usuario,
`sudo install -o root -g root -m 0700 ~/subir-archivos-s3.sh /usr/local/sbin/subir-archivos-s3.sh` y
`sudo install -d -o root -g root -m 0700 /var/log/documenta`.

**Actualizar** es repetir 1 y 2 (en la forma que corresponda), mirando antes el `diff` con la copia
instalada y sin una pasada en marcha. Un despliegue no la toca: si el guion cambia en el repositorio, el VPS sigue con la copia vieja
hasta que José la reemplace.

### 11.5 La línea de cron (cron de `root`, Apache, UTC, `us-east-2`)

```
0 6 * * * DOCUMENTA_DIR="<ruta>" PATH=/usr/local/bin:/usr/bin:/bin AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2 bash /usr/local/sbin/subir-archivos-s3.sh >> /var/log/documenta/subir-archivos-s3.log 2>&1
```

06:00 UTC es la 1:00 a. m. de Colombia. En el corte, a mano y con las mismas variables, con `sudo -H`
y la redirección dentro de `bash -c`. J-3 confirma que el `PATH` de cron alcanza, con la misma orden de
`docs/ARCHIVOS-S3.md`:
`sudo env -i PATH=/usr/local/bin:/usr/bin:/bin sh -c 'command -v aws; command -v flock'`
(dos `command -v`: en Ubuntu `sh` es dash, y con los dos nombres juntos puede informar solo del
primero).

### 11.6 Qué dice `docs/ARCHIVOS-S3.md`

- La corre `root`; fuera la sección del usuario aparte y sus permisos sobre `storage`.
- Instalación y actualización (§11.4), cron (§11.5), pasada del corte y registro en `/var/log/documenta`.
- `DOCUMENTA_DIR` junto a bucket y región; la llave, en `/root/.aws/credentials`; las llaves del `.env`,
  vacías, como hoy.
- Qué significa cada error de enlaces y cómo encontrarlos: `find <ruta>/storage/app/private -type l`.
- `archivos:verificar`: **pendiente de decidir quién la corre (PA-42).** No se programa en cron y no se
  da la orden para correrla como `root`; se dice por qué (ejecutaría código que la web puede cambiar).
- Región `us-east-2`, Apache y UTC como datos confirmados (fuera el «compruébelo» de la hora).

Sin cambios en la aplicación, migraciones, permisos, auditoría, `config/repositorio.php`,
`Componente::REGLAS` ni `bin/deploy.sh`.

**Fuera de esta entrega, para que José lo sepa:** `bin/deploy.sh` ya corre como `root` código de la
carpeta web (`composer`, `artisan`), que queda a nombre de `www-data`. Esta decisión protege la pasada,
no el despliegue. Candidato; no se toca aquí.

### 11.7 Preguntas abiertas

| # | Pregunta | Propuesta | Toca |
|---|---|---|---|
| PA-42 | ¿Quién corre `archivos:verificar` y con qué llave? | (a) de la spec para el ensayo y el corte: desde AWS, contra la base ya copiada. Si José quiere comprobar antes, (c): usuario sin privilegios con una llave que solo liste. Con (a), la orden debe correr en una tarea cuyo rol liste el bucket; no cambia código | `docs/ARCHIVOS-S3.md`, J-3, corte |
| PA-43 | ¿Dónde van el registro y el candado y quién actualiza la copia? | §11.2 y §11.4 (la de la spec), salvo que ningún enlace se sigue ni se declara (§11.3). Se construye así y José puede cambiarlo | ARC-13, J-3 |
| R-1 | **Riesgo de carrera de §11.3: ¿José lo acepta así o se cierra en J-3?** **Sigue abierta** | Aceptarlo, o probar en J-3 el montaje de abajo, con todos sus límites | J-3, `docs/ARCHIVOS-S3.md` |

**R-1: el montaje que se podría probar (sin comprobar en el VPS).** Una carpeta de `root` fuera de la
web, con un `artisan` vacío y en `storage/app/private` un montaje (`mount --bind`) de la carpeta real,
remontado `ro,nosymfollow` (Linux 5.10 o posterior), y `DOCUMENTA_DIR` apuntando allí.

- **Qué da:** `nosymfollow` impide seguir enlaces dentro del montaje, aunque aparezcan a mitad de la
  pasada. `ro` solo impide escribir por el montaje: **no protege de la web**, que sigue escribiendo por
  la ruta original.
- **Si el montaje no está** (por ejemplo, tras un reinicio), la pasada dice «fin de la pasada: bien»
  sin subir nada: `qa` lo reprodujo (tres «sin archivos, se salta» y salida 0). Haría falta dejar el
  montaje persistente y comprobarlo con `mountpoint` en **cada** pasada, también la del corte, con
  error visible si falta. El guion de hoy no lo hace: es un cambio en él o en la línea de cron.
- **`mount --bind` sigue enlaces.** Si `storage`, `app` o `private` ya es un enlace al montar o al
  volver a montar, se monta otra carpeta, y el `-L` del guion no lo ve (mira la carpeta montada). Si la
  web reemplaza cualquiera de las tres, el montaje sigue mostrando la carpeta vieja sin avisar, y
  rehacerlo vuelve a abrir esta carrera.
- **Un `--bind` simple no trae los volúmenes montados debajo.** Una carpeta que hoy es un enlace y se
  monte en su lugar (§11.3) se vería vacía en el montaje, y la pasada la daría por «sin archivos». Con
  `--rbind` sí aparecen, pero `ro,nosymfollow` no se aplica por sí solo a los submontajes.
- **`nosymfollow` en Ubuntu (sin comprobar):** puede que el `mount` de Ubuntu 22.04 (util-linux 2.37)
  no reconozca la opción y la ignore sin error. J-3 prueba el **efecto**, con un enlace inventado dentro
  del montaje que no se pueda abrir, y no solo que la orden se acepte.
