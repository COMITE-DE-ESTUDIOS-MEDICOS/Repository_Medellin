# Archivos en S3: la pasada de cada noche

Para quien opera el VPS. Parte de DOC-39, entrega 3 (CA-47).

Mientras Documenta siga en el VPS, los archivos se guardan en su disco. Una vez por noche, una
**pasada** copia a S3 lo nuevo de `documentos/`, `usuarios-hc/` y `cierres/` (dentro de
`storage/app/private`). La pasada **solo sube: nunca borra** en el bucket.

Entre una pasada y otra, lo que entró en el día está solo en el VPS.

> **Instalar esto en el VPS lo hace José, con una autorización aparte.** Tener estos archivos en el
> servidor no instala ni programa nada.

No se usa el cron de Documenta (`schedule:run`): sigue apagado. La pasada tiene su propia línea.

## De dónde sale cada dato

| Dato | Dónde se pone |
|---|---|
| Bucket (`AWS_BUCKET`) y región (`AWS_DEFAULT_REGION`) | En la línea de cron **y** en el `.env` del VPS. No son secretos |
| Llave de subida | **Solo** en `~/.aws/credentials` del usuario que corre la pasada |

- La región del bucket es `us-east-2`. El `.env.example` trae `us-east-1`: en el VPS hay que poner
  `us-east-2`.
- Ponga las dos variables en el `.env` **antes** de `php artisan config:cache`. Con la configuración
  en caché, un cambio en el `.env` (o una variable puesta en la consola) no le llega a la aplicación.
- En el `.env`, `AWS_ACCESS_KEY_ID` y `AWS_SECRET_ACCESS_KEY` quedan **vacías**. Así la aplicación
  web no tiene la llave.
- `REPOSITORIO_DISCO` no se toca: la aplicación del VPS sigue guardando en su disco.
- El bucket y la región quedan en dos sitios: si no coinciden, la comprobación sale con faltantes.
- Los valores los pone José a mano. La llave nunca va en el repositorio, en este documento ni en una
  herramienta de IA.

## El usuario de la pasada

Tiene que ser **distinto del usuario de la aplicación web** (el de php-fpm, o el de Apache;
normalmente `www-data`), para que la aplicación no tenga la llave. José lo confirma al instalar.

Ese usuario necesita:

- **leer los archivos** de `storage/app/private`. **Ojo:** Documenta crea las carpetas nuevas de modo
  que solo `www-data` (y `root`) puede entrar en ellas. Un usuario corriente, aunque sea del grupo
  `www-data`, no las puede leer. Cómo darle lectura (o usar `root`) se decide al instalar, y se
  comprueba con un archivo subido **ese mismo día**;
- leer la aplicación, el `.env` y la configuración en caché (para la comprobación);
- escribir en `storage/logs`. Cada despliegue devuelve todo a `www-data`: hay que comprobar que
  después de desplegar sigue pudiendo escribir;
- si es `root`: después de la comprobación, ningún archivo de `storage/logs` debe quedar solo para
  `root`, o la aplicación fallará al escribir en él.

Cada despliegue deja también el guion a nombre de `www-data`, que podría cambiarlo. Antes de instalar,
decida si la línea de cron llama a ese archivo o a uno protegido (hoy el guion solo funciona desde la
carpeta `bin/` de la aplicación).

## Instalación (solo José, con autorización)

1. Comprobar que el VPS tiene los programas `aws` y `flock` (`command -v aws flock`). Si falta
   alguno, instalarlo también necesita autorización.
2. Crear o elegir el usuario de la pasada (ver arriba).
3. Como ese usuario, guardar la llave con `aws configure`, que la pide por pantalla y la deja en
   `~/.aws/credentials`. Ese archivo solo lo debe poder leer su dueño.
4. Poner `AWS_BUCKET` y `AWS_DEFAULT_REGION` en el `.env` y correr `php artisan config:cache`.
5. Añadir la línea de cron (abajo).
6. Probar: correr la pasada a mano y luego la comprobación.
7. **Probar el candado:** lanzar dos pasadas a la vez y ver que la segunda no arranca. Es la única
   prueba real del candado: las pruebas automáticas usan un `flock` de mentira.

## La línea de cron

Se pone en el cron del usuario de la pasada (`sudo crontab -u <usuario> -e`), en **una sola línea**.
Cambie `<usuario>`, `<ruta>` (la carpeta de Documenta) y `<bucket>`:

```
0 6 * * * cd <ruta> && PATH=/usr/local/bin:/usr/bin:/bin AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2 bash bin/subir-archivos-s3.sh >> storage/logs/subir-archivos-s3.log 2>&1
```

`0 6` es la 1:00 a. m. de Colombia **si el servidor está en hora UTC** (compruébelo con
`timedatectl`).

## Cómo saber si salió bien

Todo queda en `storage/logs/subir-archivos-s3.log`. Cada pasada anota el inicio, el resultado de cada
carpeta y el fin:

- `fin de la pasada: bien`: todo subió.
- `fin de la pasada: CON ERRORES`: arriba dice qué carpeta falló y el motivo. Las otras sí se
  subieron.
- `no se pudo tomar el candado`: había otra pasada en marcha y esta no hizo nada.
- Un `inicio` sin su `fin`: la pasada sigue en marcha o se cortó.

**Nadie recibe todavía un aviso** si la pasada falla o deja de correr: hay que mirar el registro. La
alarma queda para la entrega 4.

## La última pasada, en el corte

1. Poner la aplicación en mantenimiento (`php artisan down`) y no desplegar mientras dure.
2. Si la pasada de la noche sigue en marcha, esperar a que termine.
3. Correr la pasada a mano, como el usuario de la pasada:

   ```
   cd <ruta>
   sudo -u <usuario> -H env AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2 bash -c 'bash bin/subir-archivos-s3.sh >> storage/logs/subir-archivos-s3.log 2>&1'
   tail -n 20 storage/logs/subir-archivos-s3.log
   ```

4. **Después**, comprobar contra la base:

   ```
   sudo -u <usuario> -H php artisan archivos:verificar
   ```

   El `-H` es necesario: sin él, la llave se busca en la carpeta de otro usuario. La comprobación solo
   lee: dice cuántos archivos faltan y cuántos tienen otro tamaño, y termina con error si hay alguno.
   En ese caso, correr otra pasada y repetirla.

   `Sin ruta válida: tabla …, id …` es una fila de la base que no dice dónde está su archivo. Otra
   pasada no lo arregla: hay que revisar esa fila.

   Si dice `No se pudo revisar la carpeta …`, la comprobación no se completó: no dio ningún
   resultado. El motivo queda en `storage/logs` (normalmente `laravel.log`). Ese registro puede
   nombrar el bucket y su dirección: no lo copie fuera del servidor sin revisarlo.

## Permisos en AWS

Los pone quien administra AWS, no el guion.

- La identidad del VPS puede **subir y listar, nunca borrar**; solo desde la IP del VPS y vence el
  2027-03-31.
- Hoy solo alcanza `documentos/*`. La ampliación a `usuarios-hc/*` y `cierres/*` se hace en AWS con
  la **entrega 4**. Antes de eso, si aparece un archivo en esas carpetas, la pasada sube
  `documentos/`, falla en la otra y lo deja anotado.
