# Archivos en S3: la pasada de cada noche

Para quien opera el VPS. Parte de DOC-39, entrega 3 (CA-47).

Mientras Documenta siga en el VPS, los archivos se guardan en su disco. Una vez por noche, una
**pasada** copia a S3 lo nuevo de `documentos/`, `usuarios-hc/` y `cierres/` (dentro de
`storage/app/private`). La pasada **solo sube: nunca borra** en el bucket.

Entre una pasada y otra, lo que entró en el día está solo en el VPS.

> **Instalar esto en el VPS lo hace José, con una autorización aparte.** Tener estos archivos en el
> servidor no instala ni programa nada. **Todavía no se instala:** la pasada se hace a mano hasta la
> semana del ensayo.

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
9. Añadir la línea de cron (abajo).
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

**No está resuelto.** El riesgo sigue **abierto**: José **todavía no lo ha aceptado** (PA-43; plan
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

**Está pendiente decidir quién la corre y con qué llave (PA-42).** No se programa en cron y **no se
corre como `root`**: la orden vive en la carpeta web, así que `root` ejecutaría código que la web puede
cambiar, justo lo que la copia del guion evita.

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
