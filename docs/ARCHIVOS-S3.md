# Archivos en S3: la pasada de cada noche

Para quien opera el VPS. Parte de DOC-39, entrega 3 (CA-47).

Mientras Documenta siga en el VPS, los archivos se guardan en su disco. Una vez por noche, una
**pasada** copia a S3 lo nuevo de `documentos/`, `usuarios-hc/` y `cierres/` (dentro de
`storage/app/private`). La pasada **solo sube: nunca borra** en el bucket.

Entre una pasada y otra, lo que entró en el día está solo en el VPS.

> **Instalar esto en el VPS lo hace José, con una autorización aparte.** Tener estos archivos en el
> servidor no instala ni programa nada. **La copia del guion se instala el jueves 31 de diciembre** y la
> pasada se corre a mano ese día y en la ventana del corte. **La línea de cron no se pone antes del corte**
> (José, 2026-12-30; PA-43). **Propuesta, pendiente de José:** instalarla y correr la primera pasada ya el
> miércoles 30 en la noche ([MUDANZA-AWS.md](MUDANZA-AWS.md) §2.4).

No se usa el cron de Documenta (`schedule:run`): sigue apagado. La pasada tiene su propia línea.

## Quién la corre

La corre **`root`**, desde **una copia del guion a su nombre y fuera de la carpeta web**:
`/usr/local/sbin/subir-archivos-s3.sh`. Cada despliegue deja la carpeta web a nombre de `www-data`;
así, la web no puede cambiar lo que `root` ejecuta en la pasada. Producción usa Apache, el VPS está en
hora UTC y la región del bucket es `us-east-2`.

Esa protección es **solo de la pasada, no del despliegue**: `bin/deploy.sh` sigue corriendo `composer` y
`artisan` como `root` en cada despliegue. Cambiarlo queda fuera de esta entrega (plan §11.6).

El guion:

- recibe la carpeta de Documenta en `DOCUMENTA_DIR` (la ruta completa, la que tiene `artisan`);
- **no sigue ningún enlace simbólico** (ver «Errores por enlaces»);
- no escribe nada en la carpeta web: el registro va en `/var/log/documenta` y el candado se toma sobre
  la propia copia del guion.

## De dónde sale cada dato

| Dato | Dónde se pone |
|---|---|
| Carpeta de Documenta (`DOCUMENTA_DIR`) | En la línea de cron |
| Bucket (`AWS_BUCKET`) y región (`AWS_DEFAULT_REGION`) | En la línea de cron **y** en el `.env` del VPS. No son secretos |
| Llave de subida | **Solo** en `/root/.aws/credentials` |

- La región es `us-east-2`. El `.env.example` trae `us-east-1`: en el VPS hay que poner `us-east-2`.
- Ponga bucket y región en el `.env` **antes** de `sudo -u www-data php artisan config:cache` (paso 8
  de la instalación). Con la configuración en caché, un cambio en el `.env` (o una variable puesta en la consola) no le llega a la aplicación.
- En el `.env`, `AWS_ACCESS_KEY_ID` y `AWS_SECRET_ACCESS_KEY` quedan **vacías**. Así la aplicación
  web no tiene la llave.
- `REPOSITORIO_DISCO` no se toca: la aplicación del VPS sigue guardando en su disco.
- El bucket y la región quedan en dos sitios: si no coinciden, la comprobación sale con faltantes.
- Los valores los pone José a mano. La llave nunca va en el repositorio, en este documento ni en una
  herramienta de IA.

## Instalación (solo José, con autorización)

En los ejemplos, cambie `<servidor>`, `<ruta>` (la carpeta de Documenta) y `<bucket>`.

1. Comprobar que el VPS tiene los programas `aws` y `flock` **donde cron los busca**. Cron no usa el
   `PATH` de la consola, así que se comprueba con el mismo de la línea de cron:

   ```
   sudo env -i PATH=/usr/local/bin:/usr/bin:/bin sh -c 'command -v aws; command -v flock'
   ```

   Deben salir dos rutas, una por programa. Si falta una, ese programa no está instalado o está en otra
   carpeta (por ejemplo, `/snap/bin`): la pasada a mano podría funcionar y la de las 06:00 UTC fallar.
   Instalarlo donde cron lo vea también necesita autorización.
2. Comprobar que ninguna carpeta de archivos es hoy un enlace:

   ```
   ls -ld <ruta>/storage <ruta>/storage/app <ruta>/storage/app/private <ruta>/storage/app/private/*
   find <ruta>/storage/app/private -type l
   ```

   El `find` no debe dar nada. Si `documentos`, `usuarios-hc` o `cierres` fuera un enlace, hay que
   montar su destino en ese lugar (`mount --bind`) o revisar el plan antes de seguir.
3. Comprobar que el sistema frena los enlaces duros ajenos: `sysctl fs.protected_hardlinks` debe dar
   `1`.
4. **Desde el equipo de José** (el commit revisado), copiar el guion a `/root` en el VPS. No se toma de
   la carpeta web, que la web puede haber cambiado, ni se corre `git` como `root` dentro de ella.

   ```
   scp bin/subir-archivos-s3.sh root@<servidor>:/root/
   ```

   Si `root` no entra por SSH, copiarlo a la carpeta del usuario propio:

   ```
   scp bin/subir-archivos-s3.sh <usuario>@<servidor>:
   ```

5. En el VPS, como `root`:

   ```
   install -o root -g root -m 0700 /root/subir-archivos-s3.sh /usr/local/sbin/subir-archivos-s3.sh
   install -d -o root -g root -m 0700 /var/log/documenta
   ```

   Si el guion quedó en la carpeta del usuario propio, entrar con ese usuario y correr, en lugar de lo
   anterior:

   ```
   sudo install -o root -g root -m 0700 ~/subir-archivos-s3.sh /usr/local/sbin/subir-archivos-s3.sh
   sudo install -d -o root -g root -m 0700 /var/log/documenta
   ```

6. Comprobar dueño, lugar y permisos: `ls -l /usr/local/sbin/subir-archivos-s3.sh` (`-rwx------ root
   root`) y `ls -ld /var/log/documenta` (`drwx------ root root`).
7. Guardar la llave, si no está ya, con `sudo -H aws configure`, que la pide por pantalla y la deja en
   `/root/.aws/credentials`.
8. Poner `AWS_BUCKET` y `AWS_DEFAULT_REGION` en el `.env` y, desde `<ruta>`, correr
   `sudo -u www-data php artisan config:cache`. No se corre como `root`: `artisan` está en la carpeta
   web, que es de `www-data`, y `root` ejecutaría código que la web puede cambiar (PA-42).
9. **Antes del corte no se pone la línea de cron** (PA-43; José, 2026-12-30). Para después no hay nada decidido:
   la línea de abajo no se añade sin que José lo diga.
10. Probar la pasada a mano y revisar el registro, con un archivo subido **ese mismo día**.
11. **Probar el candado:** lanzar dos pasadas a la vez y ver que la segunda no arranca. Es la única
    prueba real del candado: las pruebas automáticas usan un `flock` de mentira.

### Actualizar la copia

Un despliegue **no** toca la copia: si el guion cambia en el repositorio, el VPS sigue con la vieja
hasta que José la reemplace.

1. Ver que no haya una pasada en marcha (`pgrep -af subir-archivos-s3`). El candado está sobre la
   propia copia: si se reemplaza mientras corre, otra pasada podría arrancar a la vez.
2. Copiar el guion nuevo desde su equipo a `/root` o a la carpeta del usuario propio (paso 4).
3. Mirar qué cambia: `diff /usr/local/sbin/subir-archivos-s3.sh /root/subir-archivos-s3.sh`, o
   `sudo diff /usr/local/sbin/subir-archivos-s3.sh ~/subir-archivos-s3.sh`.
4. Repetir el primer `install` del paso 5, en la forma que corresponda.

## La línea de cron

Se pone en el cron de `root` (`sudo crontab -e`), en **una sola línea**:

```
0 6 * * * DOCUMENTA_DIR="<ruta>" PATH=/usr/local/bin:/usr/bin:/bin AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2 bash /usr/local/sbin/subir-archivos-s3.sh >> /var/log/documenta/subir-archivos-s3.log 2>&1
```

El VPS está en UTC: `0 6` es la 1:00 a. m. de Colombia.

## Cómo saber si salió bien

Todo queda en `/var/log/documenta/subir-archivos-s3.log` (se lee con `sudo`). Cada pasada anota el
inicio, el resultado de cada carpeta y el fin:

- `fin de la pasada: bien`: todo subió.
- `señal de la pasada: ERROR (no se pudo publicar; …)`: los archivos sí subieron, pero AWS no se enteró
  (ver «Aviso si la pasada falla o deja de correr»).
- `fin de la pasada: CON ERRORES`: arriba dice qué carpeta falló y el motivo. Las otras sí se
  subieron.
- `no se pudo tomar el candado`: había otra pasada en marcha y esta no hizo nada.
- Un `ERROR` sin `inicio de la pasada`: no arrancó (falta un dato o un programa, o `DOCUMENTA_DIR` no
  es la carpeta de Documenta) y no subió nada.
- Un `inicio` sin su `fin`: la pasada sigue en marcha o se cortó.

### Aviso si la pasada falla o deja de correr

Si ninguna carpeta falló, la pasada publica en CloudWatch un dato: `PasadaCorrecta`, en el espacio
`Documenta`, en la misma región del bucket (CA-55). Una carpeta vacía o que no existe no cuenta como
falla. Si algo falla, o la pasada no corre, no hay dato.

Publicar tiene **60 segundos** de límite, para que una `aws` colgada no retenga el candado. Si se pasan, se
anota `señal de la pasada: ERROR (… código 124)` y la pasada sigue siendo correcta.

La alarma **Pasada de archivos** avisa por correo si pasan **26 horas sin ese dato**: la falta de datos
cuenta como falla. La crea quien administra AWS; mientras no esté creada y probada, **nadie recibe un
aviso** y hay que mirar el registro.

- La alarma vale **mientras la pasada nocturna esté instalada**: sin la línea de cron avisaría siempre.
- En el corte, se apaga después de la última pasada.
- Una pasada a mano que sale bien también publica el dato y reinicia las 26 horas.
- Mientras la identidad del VPS no tenga el permiso de publicar, cada pasada buena anota el `ERROR` de
  la señal y sube los archivos igual.

### Errores por enlaces

Documenta no crea enlaces en esas carpetas: si aparece uno, alguien lo puso y hay que mirarlo. Como la
pasada la corre `root`, seguirlo podría subir al bucket un archivo del servidor.

| Mensaje | Qué pasó | Qué se subió |
|---|---|---|
| `… es un enlace; no se sigue` (con la ruta de `storage`, `app` o `private`) | Una carpeta del camino es un enlace | Nada |
| `<carpeta>: ERROR (es un enlace; no se sigue)` | `documentos`, `usuarios-hc` o `cierres` es un enlace, exista o no su destino | Las otras carpetas |
| `<carpeta>: ERROR (tiene enlaces dentro; …)` | Hay al menos un enlace dentro | Todo menos lo que está detrás de los enlaces (`lo demás se subió`) |

Para encontrarlos (el registro no anota sus nombres):

```
find <ruta>/storage/app/private -type l
```

Un volumen **montado** sobre una carpeta no es un enlace y sube como siempre.

### Lo que el guion no cierra

`root` lee unas carpetas en las que la web puede escribir. El guion comprueba los enlaces (`-L`)
**antes** de subir, y después de esa comprobación la web todavía puede cambiar lo que `root` va a leer:

- un archivo por un enlace, entre que `aws` lo lista y lo abre;
- una subcarpeta por un enlace;
- `storage`, `app` o `private` por un enlace.

Con miles de archivos en cola, esa ventana **no es corta**. Quien ya controlara la web podría hacer que
un archivo de `root`, **incluida la llave de `/root/.aws`**, termine en el bucket.

El daño queda acotado porque el VPS no puede leer el bucket: su identidad solo sube y lista. El archivo
sí queda allí, a la vista de quien tenga permiso de lectura en el bucket.

**No está resuelto.** El riesgo sigue **abierto**: José lo **aceptó para estos días** (2026-12-30; PA-43; plan
§11.7, R-1).

## La última pasada, en el corte

1. Poner la aplicación en mantenimiento (`sudo -u www-data php artisan down`, desde `<ruta>`) y no
   desplegar mientras dure.
2. Si la pasada de la noche sigue en marcha, esperar a que termine.
3. Correr la pasada a mano, con las mismas variables del cron:

   ```
   sudo -H env DOCUMENTA_DIR="<ruta>" AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2 bash -c 'bash /usr/local/sbin/subir-archivos-s3.sh >> /var/log/documenta/subir-archivos-s3.log 2>&1'
   sudo tail -n 20 /var/log/documenta/subir-archivos-s3.log
   ```

4. **Después**, comprobar contra la base (ver abajo).

## Comprobar contra la base

`php artisan archivos:verificar` compara los archivos que la base nombra con los del bucket.

**La corre AWS, en una tarea suelta, con el rol de la tarea** (PA-42, resuelta; spec 0.24). En el corte,
a las 23:20 ([MUDANZA-AWS.md](MUDANZA-AWS.md) §2.6). No se programa en cron y **no se corre como `root` en
el VPS**: la orden vive en la carpeta web, así que `root` ejecutaría código que la web puede cambiar, justo
lo que la copia del guion evita.

Cómo leer su resultado:

- Solo lee: dice cuántos archivos faltan y cuántos tienen otro tamaño, y termina con error si hay
  alguno. En ese caso, correr otra pasada y repetirla.
- `Sin ruta válida: tabla …, id …` es una fila de la base que no dice dónde está su archivo. Otra
  pasada no lo arregla: hay que revisar esa fila.
- Si dice `No se pudo revisar la carpeta …`, la comprobación no se completó: no dio ningún resultado.
  El motivo queda en `storage/logs` (normalmente `laravel.log`). Ese registro puede nombrar el bucket y
  su dirección: no lo copie fuera del servidor sin revisarlo.

## Permisos en AWS

Los pone quien administra AWS, no el guion.

- La identidad del VPS puede **subir y listar, nunca borrar**; solo desde la IP del VPS y vence el
  2027-03-31.
- Para la señal de la pasada necesita además `cloudwatch:PutMetricData`, limitado al espacio
  `Documenta` (condición `cloudwatch:namespace`). No le da permiso de leer métricas ni alarmas.
- Hoy solo alcanza `documentos/*`. La ampliación a `usuarios-hc/*` y `cierres/*` se hace en AWS con
  la **entrega 4**. Antes de eso, si aparece un archivo en esas carpetas, la pasada sube
  `documentos/`, falla en la otra y lo deja anotado.

## Traer los archivos de vuelta (solo en una vuelta atrás)

Si después de abrir en AWS hay que volver al VPS, los archivos creados allá solo están en el bucket.
`bin/bajar-archivos-s3.sh` baja a una carpeta lo escrito en `documentos/`, `usuarios-hc/` y `cierres/`
**desde un instante** y comprueba que no falte nada de lo que nombra la base (CA-53).

- Solo lee del bucket. En el destino no borra ni reemplaza: si un archivo ya está con el mismo tamaño,
  lo deja; si está con otro, lo anota como error y no lo toca.
- No sigue enlaces, ni en la carpeta de destino ni dentro de ella, y rechaza las rutas con `..`.
- No baja `miniaturas/`: se regeneran.
- Sale con error si algo falla. Se puede volver a correr: lo que ya bajó no se baja otra vez.

### Antes: el instante, la identidad y el guion

1. **El instante**, anotado **una sola vez, en UTC**: la hora en que se abrió en AWS (en el ensayo, el
   momento en que terminó la copia de fotos al bucket de pruebas). Se escribe así:
   `2026-12-30T04:00:00Z`.
2. **La identidad:** quien administra AWS crea, **con José presente**, una identidad **temporal y de
   solo lectura** sobre el bucket (listar, leer y descifrar) y la retira al terminar.
3. **El guion:** José lo copia desde su equipo a una carpeta temporal de `root`, fuera de la web, que
   `www-data` pueda leer. No depende de dónde esté ni del código de la aplicación. `aws` tiene que estar
   instalado.

### La lista de la base

Sale de `documenta_vuelta`, la copia de los datos de AWS (en el ensayo, la del ensayo).

El bucket fecha en UTC y **la base guarda la hora de Bogotá** (UTC menos 5, todo el año). Convierta el
instante:

```
TZ=COT5 date -d '2026-12-30T04:00:00Z' '+%F %T'
```

En el ejemplo da `2026-12-29 23:00:00`. Ese resultado reemplaza a `<desde_bogota>` en la consulta. Si
`APP_TIMEZONE` en producción no fuera `America/Bogota` (PA-12), va en la hora de esa zona.

<!-- consulta-de-la-lista -->

```sql
SELECT ruta, tamano FROM documento_versiones WHERE created_at >= '<desde_bogota>'
UNION
SELECT ruta, tamano FROM recepciones WHERE created_at >= '<desde_bogota>'
UNION
SELECT ruta, tamano FROM usuario_hc_fotos WHERE created_at >= '<desde_bogota>'
UNION
SELECT ruta, tamano FROM cierres WHERE created_at >= '<desde_bogota>'
ORDER BY ruta
```

Guarde la consulta en `consulta.sql` y sáquela con el cliente de MariaDB, una línea por archivo (ruta,
tabulador, tamaño), sin encabezado:

```
mariadb --batch --skip-column-names documenta_vuelta < consulta.sql > lista.tsv
```

`UNION` cuenta una sola vez el archivo que comparten una recepción y su versión. Basta con la fecha de
creación porque **ninguna fila cambia de archivo después de creada**: subir otra versión, copiar un
documento o cambiar una foto crea una fila nueva con un archivo nuevo, y reabrir un cierre no toca su
archivo. Hoy la aplicación no genera cierres (`cierres/` está vacía); la consulta los incluye para
cuando lo haga. Si eso cambiara (una fila que pasa a apuntar a otro archivo), la lista ya no estaría
completa.

### Correrlo

Como **`www-data`** (el guion se niega a correr como `root`), para que los archivos queden a su nombre.
Las credenciales se ponen en el ambiente de esa consola, **sin escribirlas en ningún archivo ni en la
línea de órdenes**: `read -rsp` las pide por su nombre, sin mostrarlas y sin dejarlas en el historial.

```
sudo -u www-data bash
cd /tmp
read -rsp 'Llave de acceso: ' AWS_ACCESS_KEY_ID; echo; export AWS_ACCESS_KEY_ID
read -rsp 'Llave secreta: ' AWS_SECRET_ACCESS_KEY; echo; export AWS_SECRET_ACCESS_KEY
read -rsp 'Token: ' AWS_SESSION_TOKEN; echo; export AWS_SESSION_TOKEN   # solo si la identidad trae token
export AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2
bash <carpeta_del_guion>/bajar-archivos-s3.sh 2026-12-30T04:00:00Z <destino> <carpeta_de_la_lista>/lista.tsv
exit
```

| | `<destino>` |
|---|---|
| Ensayo | Una carpeta aparte, vacía y **fuera de la web**, que se borra al terminar junto con la lista |
| Vuelta real | `<ruta>/storage/app/private` (la ruta completa) |

El `exit` cierra la consola y con ella se van las credenciales. Antes de correrlo, mire que haya espacio
en el disco.

**Cuánto tarda.** La bajada abre 8 procesos a la vez (`EN_PARALELO` lo cambia), y cada archivo es una
ejecución de `aws`. Con muchos archivos tarda: en una prueba, en un equipo cargado, 1210 archivos
diminutos tomaron 14 minutos. **Medirlo en el ensayo** antes de calcular cuánto dura una vuelta.

### Cómo leer el resultado

- La segunda línea dice cuántos archivos hay en S3 desde el instante y sus bytes.
- `fin: bien; …`: todo lo de la lista está en el destino con su tamaño.
- Compare las dos cuentas: los archivos en S3 desde el instante y los de la lista deben ser los mismos.
  Si la lista trae **menos**, el guion no lo marca: revise la hora puesta en la consulta.
- `fin: CON ERRORES`: arriba dice qué archivo y por qué. `falta:` es un archivo que la base nombra y que
  no está ni en el destino ni en el bucket desde ese instante; revise el instante antes que nada.
- `la lista de la base está vacía`: casi siempre es la consulta o el instante. Solo si de verdad no se
  creó nada no hay archivos que traer.
- Si se corta a la mitad pueden quedar temporales `.bajando-…` en el destino: no son archivos de
  Documenta.
