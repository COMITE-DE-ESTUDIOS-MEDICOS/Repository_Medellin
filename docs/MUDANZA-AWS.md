# Mudanza de Documenta a AWS: guion

El paso a paso de la mudanza (DOC-39). Lo siguen José y quien administra AWS. La **parte 1** es la
copia de la base, que sirve para los dos ensayos y para el corte; la **parte 2**, el corte y la vuelta
atrás.

**Este guion no autoriza nada.** Cada paso en el VPS, en AWS o en GitHub lo da o lo ordena José, uno por
uno. Aquí no se escribe ninguna contraseña, llave ni dirección de servidor.

- Archivos (pasada a S3 y comprobación): [ARCHIVOS-S3.md](ARCHIVOS-S3.md).
- La tarea, sus variables y el despliegue: [DESPLIEGUE-AWS.md](DESPLIEGUE-AWS.md).

## Marcadores

Se cambian al correr cada orden, sin guardarlos en el repositorio.

| Marcador | Qué es |
|---|---|
| `<puente>`, `<puerto>` | La máquina puente vista desde la tarea de AWS, y su puerto |
| `<origen>` | El equipo desde el que MariaDB ve llegar la conexión del túnel (§1.2) |
| `<dominio>`, `<subdominio>` | El dominio de Documenta, que hoy es producción, y el subdominio de ensayo (§1.10) |
| `<ip_ensayo>` | La dirección del balanceador de ensayo. La da quien administra AWS; no se escribe aquí |
| `<usuario_copia>`, `<usuario_clon>`, `<usuario_vuelta>` | Los tres usuarios de MariaDB |
| `<clave>` | La contraseña de ese usuario. La escribe José; queda solo en los secretos de AWS |
| `<base_ensayo>`, `<base_prod>`, `<base_prod_2>` | Las bases de PostgreSQL en RDS |
| `<bucket>`, `<bucket_pruebas>` | El bucket real y el de pruebas |

## Parte 1. La copia de la base

### 1.1 Reglas que no se saltan

- **La base real del VPS solo se lee.** El clon y la base de vuelta son bases aparte.
- La base de destino se crea **solo** con `php artisan migrate`. **Nunca `db:seed`**, y en un ensayo con
  datos reales no se pone la variable `SEMBRAR_DEMO`.
- El volcado del clon se saca **sin** las opciones que nombran bases: meterían en él la orden de usar la
  base real y se escribiría sobre ella.
- La copia de producción solo va a los lugares aprobados: nunca a un equipo personal, a otra nube ni a
  una IA. Cada ensayo dura **48 horas como mucho** con los datos cargados.
- Los mensajes de error, las muestras y las capturas pueden traer datos personales: no salen del
  ambiente ni van a un informe.
- En el MariaDB del VPS, que comparte con otras aplicaciones: fuera de las horas de uso, sin cambiar su
  configuración y sin reiniciarlo.

Antes del primer ensayo con datos reales: la zona horaria de la aplicación en producción confirmada
(PA-12) y lo que José tenga que decidir de PA-51 y PA-54.

### 1.2 Usuarios de MariaDB

Los crea José como `root`, cada uno con lo mínimo. Como el túnel sale del VPS, MariaDB ve la conexión
como local; `<origen>` es `localhost` o la dirección local del equipo, según cómo resuelva nombres el
servidor. Si la primera orden que se conecta (paso 8 o `datos:copiar`) responde «Access denied for user
'usuario'@'algo'», ese «algo» es el origen con el que llegó: si no es el que se puso, borrar el usuario
(`DROP USER`) y crearlo de nuevo con ese. El mismo mensaje sale con una contraseña mal puesta.

| Usuario | Permisos | Para qué |
|---|---|---|
| `<usuario_copia>` | **Solo `SELECT`** sobre la base de origen | El corte (`repository_medellin`). En el ensayo 2, sobre `documenta_clon`: así se prueba que con solo lectura la copia funciona |
| `<usuario_clon>` | Todos, **solo** sobre `documenta_clon` | Migrar el clon (y copiar en el ensayo 1) |
| `<usuario_vuelta>` | Todos, **solo** sobre `documenta_vuelta` | La vuelta atrás y su ensayo (parte 2) |

Para que las contraseñas no queden en el historial del cliente, entrar con `MYSQL_HISTFILE=/dev/null mariadb`.

Usuario del clon (ensayos 1 y 2):

En un `GRANT`, el `_` del nombre de la base es un comodín: por eso va entre comillas invertidas y como `\_`.
Se copia tal cual.

```sql
CREATE USER '<usuario_clon>'@'<origen>' IDENTIFIED BY '<clave>';
GRANT ALL PRIVILEGES ON `documenta\_clon`.* TO '<usuario_clon>'@'<origen>';
```

Usuario de solo lectura en el **ensayo 2**, sobre el clon:

```sql
CREATE USER '<usuario_copia>'@'<origen>' IDENTIFIED BY '<clave>';
GRANT SELECT ON `documenta\_clon`.* TO '<usuario_copia>'@'<origen>';
```

Usuario de solo lectura para el **corte**, sobre la base real:

```sql
CREATE USER '<usuario_copia>'@'<origen>' IDENTIFIED BY '<clave>';
GRANT SELECT ON `repository\_medellin`.* TO '<usuario_copia>'@'<origen>';
```

Usuario de la **vuelta atrás y su ensayo** (parte 2), sobre una base nueva:

```sql
CREATE USER '<usuario_vuelta>'@'<origen>' IDENTIFIED BY '<clave>';
GRANT ALL PRIVILEGES ON `documenta\_vuelta`.* TO '<usuario_vuelta>'@'<origen>';
```

### 1.3 Variables de la tarea de copia

La copia corre en una **tarea suelta de AWS**, con la imagen de la aplicación. El destino es la conexión
de la aplicación y el origen, la conexión `copia`.

| Conexión | Variables |
|---|---|
| Destino (RDS, directo, sin proxy) | `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE` (o `DB_NAME`), `DB_USERNAME` (o `DB_USER`), `DB_PASSWORD`, `DB_SSLMODE=require` |
| Origen (MariaDB del VPS, por el puente) | `COPIA_DB_CONNECTION=mariadb`, `COPIA_DB_HOST`, `COPIA_DB_PORT`, `COPIA_DB_DATABASE`, `COPIA_DB_USERNAME`, `COPIA_DB_PASSWORD` |

**No** se ponen `COPIA_DB_URL` ni `COPIA_DB_CHARSET`. Las contraseñas van en los secretos de AWS. La tarea
lee las variables al arrancar: un cambio pide una tarea nueva.

Valores para un ensayo (la contraseña no se escribe aquí):

```
COPIA_DB_CONNECTION=mariadb
COPIA_DB_HOST=<puente>
COPIA_DB_PORT=<puerto>
COPIA_DB_DATABASE=documenta_clon
COPIA_DB_USERNAME=<usuario_clon>
```

Las órdenes se escriben como van en la imagen de producción. **Con la imagen del ensayo 3**, cada una va
precedida de `entrypoint.sh`.

### 1.4 Puente y túnel

1. **José pide** encender el puente. Lo enciende y lo apaga **quien administra AWS**.
2. **José abre el túnel**, como `root` en el VPS y con la llave del túnel (la misma forma que se probó el
   2026-12-26). MariaDB no se abre a internet: la conexión sale del VPS.
3. Al terminar, José cierra el túnel y pide apagar el puente.

Antes del primer ensayo, preguntar a AWS si el tramo entre la tarea y el puente puede ir cifrado; si no
puede, se acepta dentro de la red privada. Si puede, hace falta un cambio en `config/database.php`.

### 1.5 La base de destino

- Creada como la de `cem_app1`: dueña, la cuenta de Documenta; `UTF8`, `en_US.UTF-8`, proveedor libc.
- Solo `php artisan migrate --force`. La imagen de producción no migra ni siembra al arrancar; la del
  ensayo 3 **migra al arrancar** y solo siembra con la variable que no se pone.
- Las bases de ensayo y de producción son distintas. En la de producción nadie inicia sesión ni se corre
  `avisos:version` antes de copiar (`AWS_ANUNCIAR_VERSION` sin poner): dejan una fila y la copia se niega.
- Dejar una segunda base vacía y migrada (`<base_prod_2>`) por si la primera queda con datos.
- Comprobar desde una conexión nueva que `show jit;` da `off` (orden en §1.12).

### 1.6 El clon, paso a paso

El clon vive en el mismo MariaDB del VPS, como `documenta_clon`. No se instala código en el VPS: se migra
desde AWS. Lo hace José. **El primer ensayo usa un clon y cuenta como ensayo; el segundo copia de otro
clon nuevo**, sin detener producción.

**Paso 1. El momento.** Horas tranquilas, sin tareas pesadas de las otras aplicaciones y con disco libre
(la base pesa unos 132 MB). Propuesta pendiente de José: que ninguna base temporal exista un jueves al
mediodía (§1.11).

**Paso 2. Crear la base del clon.** Si la orden falla porque ya existe, **parar** y no seguir.

Si `root` pide contraseña (responde «Access denied … using password: NO»), todas las órdenes `mariadb`,
`mysqldump` y `mysql` de este guion llevan como primera opción `--defaults-extra-file=<archivo>`, con un
archivo de `root`, 0600, fuera de la web, que se borra al terminar.

```
mariadb -e "CREATE DATABASE documenta_clon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

**Paso 3. Volcar la base real en el clon**, como `root` por socket. Revisar la línea antes de dar Enter:
el volcado borra y crea tablas en la base que va **después** de la barra.

```
set -o pipefail
mysqldump --single-transaction --default-character-set=utf8mb4 repository_medellin | mysql documenta_clon
echo $?
```

**Tiene que dar 0.** `pipefail` no avisa solo: hace que ese número refleje también el fallo del volcado. El
`echo $?` va inmediatamente después, sin otra orden en medio. Si da otra cosa, el clon quedó a medias:
borrar `documenta_clon` (`DROP DATABASE`, §1.11) y repetir desde el paso 2.

**Paso 4. Pasada de archivos a mano**, **después** del volcado, para que todo archivo que el clon nombra
esté en el bucket. Ver [ARCHIVOS-S3.md](ARCHIVOS-S3.md). La pasada nocturna no se instala.

**Paso 5. Fotos al bucket de pruebas.** A orden de José y con el cambio revisado antes, quien administra
AWS copia los archivos de `<bucket>` a `<bucket_pruebas>` (unos 50 GB).

**Paso 6. Acceso.** Crear `<usuario_clon>` (§1.2), pedir el puente y abrir el túnel (§1.4).

**Paso 7. Destino.** `<base_ensayo>` vacía y migrada (§1.5), con `COPIA_DB_DATABASE=documenta_clon`. Cada
ensayo usa una base **recién creada**: con datos de un ensayo anterior, la copia se niega. Creada la base,
se migra desde una tarea:

```
php artisan migrate --force
```

**Paso 8. Migraciones pendientes del clon** (§1.7). Anotar el número esperado **antes** de mirar.

```
php artisan migrate:status --database=copia
php artisan migrate:status
```

La primera orden mira el clon: las pendientes son las líneas que dicen «Pending». La segunda mira el
destino, que no puede tener ninguna.

**Paso 9. Migrar el clon.** Solo si el paso 8 dio lo esperado. Las dos migraciones propias de PostgreSQL
no hacen nada en MariaDB, pero quedan anotadas, que es lo que pide la copia. Sin pendientes, no hace nada.

```
php artisan migrate --database=copia --force
```

**Paso 10. Copiar** (§1.8). En el ensayo 2, antes de copiar, crear el usuario de solo lectura y cambiar en
la tarea `COPIA_DB_USERNAME` y su secreto.

**Paso 11. Verificar** (§1.10) y medir la rapidez (§1.12).

**Paso 12. Borrar y dejar constancia** (§1.11), a las 48 horas como mucho.

Condiciones del ambiente del ensayo (CA-51): programador en cero, sin `AUTHENTIK_API_TOKEN` ni
`AUTHENTIK_PASSWORD_TOKEN`, detalle de errores apagado, balanceador solo para quien prueba, base y bucket
de ensayo, y la `APP_KEY` de producción en un secreto propio del ensayo que José carga a mano. **Cómo se
entra al ensayo sin tocar producción está en §1.10 y se lee antes de abrir la aplicación.**

### 1.7 La regla de migraciones pendientes

`datos:copiar` se niega si origen y destino no tienen las mismas migraciones. Cuántas pendientes se
esperan en `migrate:status --database=copia` **no es un número fijo: se calcula antes de cada ensayo y se
anota antes de mirar**:

**pendientes esperadas = migraciones de la imagen que se va a usar − filas de `migrations` en el origen**

| De dónde sale el clon | Pendientes que se esperan | Qué prueba |
|---|---|---|
| Producción **antes** de desplegar `main` | El número calculado (las que trae la imagen y producción no tiene) | La migración se prueba en el clon |
| Producción **ya migrada** por el despliegue de `main`, con todo lo que trae la imagen | **0** (ninguna) | Además, la base que dejó el despliegue: la que se copia en el corte |

Como referencia, **no como número a esperar**: el 2026-12-28, con producción sin desplegar, daban 4 (69 de
la imagen menos 65 de producción): una de DOC-35 (`2026_12_07_000001_debe_cambiar_password_en_users`), una
de DOC-37 (`2026_12_16_000001_componentes_creado_por_y_borrado`) y las dos de PostgreSQL de DOC-39
(`2026_12_26_000001` y `2026_12_26_000002`). Cambia con lo que publiquen DOC-35 y DOC-37.

**Si sale otro número, parar.** También parar si el origen tiene una migración que la imagen no trae
(`migrate:status` no la muestra: se nota porque las cuentas no cuadran). Si se publican migraciones que la
imagen no trae, **la imagen se reconstruye antes de copiar**.

Filas en el origen (en el VPS, sobre el clon):

```
mariadb -N -e "SELECT COUNT(*) FROM migrations" documenta_clon
```

Migraciones de la imagen (tarea suelta):

```
sh -c "ls database/migrations | wc -l"
```

El corte copia la base real **ya migrada**: allí se esperan 0 pendientes en las dos bases.

### 1.8 Copiar

`datos:copiar` exige el destino vacío y las mismas migraciones, tablas y columnas; copia en una sola
transacción; no copia `migrations`, `sessions`, `cache`, `cache_locks` ni la cola; ajusta los contadores y
verifica filas, contenido de cada tabla, contadores, fechas futuras y tildes dañadas. No deja auditoría.
Cronometrar.

```
php artisan datos:copiar copia --force
```

Tiene que terminar en **«Todo coincide»** y con código 0. Guardar la tabla de conteos para el informe. La
duración sale en esa última línea, «Todo coincide (N s)», y ya incluye la verificación.

| Si | Qué hacer |
|---|---|
| Se niega antes de copiar (destino con datos, migraciones distintas) | No copió nada. Arreglar lo que dice; si el destino tiene datos, usar otra base vacía y migrada |
| Se corta el túnel **mientras copia** | El destino queda vacío: reabrir el túnel y repetir |
| Se corta **al verificar** | Los datos están: `php artisan datos:copiar copia --solo-verificar` |
| Falla **al ajustar los contadores** | No usar esa base: crear otra, migrar y repetir |
| Encuentra diferencias | **No se abre.** Una repetición sobre otra base vacía; si sigue, parar |

```
php artisan datos:copiar copia --solo-verificar
```

Anotar en el historial de la spec (PA-23): fecha, quién, cuánto duró y cuántas filas. Los avisos de fecha
futura se revisan uno a uno: pueden ser vencimientos o una hora corrida.

### 1.9 Conteos y últimas fechas del origen (CA-18)

En el corte se corre al cerrar (con el VPS ya en mantenimiento), a la semana y al cerrar la vuelta atrás,
y se comparan las tres salidas: tienen que ser iguales. Solo lee. Se guarda la consulta en un archivo:

```
cat > /root/conteos.sql <<'SQL'
SET SESSION group_concat_max_len = 1000000;
SELECT CONCAT(GROUP_CONCAT(consulta ORDER BY tabla SEPARATOR ' UNION ALL '), ' ORDER BY tabla')
  INTO @todo
  FROM (
    SELECT t.table_name AS tabla,
           CONCAT('SELECT ''', t.table_name, ''' AS tabla, COUNT(*) AS filas, ',
             IF(COUNT(c.column_name) = 0, '''-''',
               CONCAT('GREATEST(', GROUP_CONCAT('COALESCE(MAX(`', c.column_name, '`), ''1000-01-01'')' ORDER BY c.column_name), ', ''1000-01-01'')')),
             ' AS ultimo_cambio FROM `', t.table_name, '`') AS consulta
      FROM information_schema.tables t
      LEFT JOIN information_schema.columns c
        ON c.table_schema = t.table_schema AND c.table_name = t.table_name AND c.data_type IN ('datetime', 'timestamp')
     WHERE t.table_schema = DATABASE() AND t.table_type = 'BASE TABLE'
       AND t.table_name NOT IN ('sessions', 'cache', 'cache_locks')
     GROUP BY t.table_name
  ) AS por_tabla;
PREPARE conteo FROM @todo;
EXECUTE conteo;
SQL
```

Y se corre contra la base real, guardando cada salida en su archivo. `<momento>` es `cierre`, `semana` o
`final`:

```
umask 077
set -o noclobber
mariadb -t repository_medellin < /root/conteos.sql > /root/conteos-<momento>.txt
test -s /root/conteos-<momento>.txt; echo $?
set +o noclobber
```

Con `noclobber`, repetir la orden sobre un archivo que ya existe falla («cannot overwrite existing file») y
no lo toca. El `echo` **tiene que dar 0**: el archivo no está vacío. Si da 1, la consulta falló; se quita
ese archivo solo si está vacío y se repite:

```
find /root -maxdepth 1 -name 'conteos-<momento>.txt' -empty -delete
```

Comparar contra la del cierre (sin salida quiere decir iguales):

```
diff /root/conteos-cierre.txt /root/conteos-semana.txt
diff /root/conteos-cierre.txt /root/conteos-final.txt
```

**Lo que esta consulta no detecta:** en una tabla sin columnas de fecha y hora (`-`) solo ve que cambie el
número de filas, no que se cambie una fila; y en las demás no ve un cambio que no mueva ninguna fecha.

`ultimo_cambio` es la fecha más nueva de cualquier columna de fecha y hora; `-` o `1000-01-01` quiere
decir que la tabla no tiene o está vacía. No se cuentan `sessions`, `cache` ni `cache_locks`.

### 1.10 Verificación de cada copia

**CA-54, la copia** (antes de abrir):

- [ ] «Todo coincide»: mismas filas y contenido en cada tabla (cubre horas, sí/no con sus tres valores,
  JSON, números, coordenadas y textos largos) y contadores que siguen.
- [ ] Anotado cuánto duró.

Si hace falta `--solo-verificar`, se corre **antes** de usar la aplicación sobre cualquiera de las dos
bases: lo que ella escribe (auditoría, sesiones de trabajo, registros nuevos) sale como diferencia.

**Qué vale para cada copia.** CA-54 vale para toda copia, también la del corte. **CA-05, CA-08, CA-13 y
CA-14 son solo de los ensayos.** **CA-06 se comprueba en los ensayos y también después del corte**, con
direcciones tomadas de producción. **En la base del corte no se crea ningún dato inventado**: ni casos ni
marcas «de prueba».

#### Antes de abrir o crear nada: cómo se entra al ensayo

**`<dominio>` es producción.** Al ensayo se llega desde el equipo de quien prueba, sin VPN ni proxy, con
esta línea en su archivo `hosts` (en Windows, `C:\Windows\System32\drivers\etc\hosts`, como
administrador):

```
<ip_ensayo> <dominio>
```

Si la línea falta o no está actuando, **todo lo que se haga cae en producción, y una marcación no se puede
borrar**. Se comprueba antes de ingresar, de crear algo y de abrir una dirección copiada de producción, y
otra vez si se reinicia el equipo o cambia de red:

- [ ] Con el navegador cerrado, `ping -n 1 <dominio>` muestra `<ip_ensayo>` (vale aunque no responda).
- [ ] En el navegador, abrir `https://<dominio>/up` (no pide ingreso ni guarda nada) con las herramientas
  abiertas (F12, «Red»): la «dirección remota» de esa petición es `<ip_ensayo>`.

Al terminar: cerrar las pestañas del ensayo, quitar la línea y comprobar con el mismo `ping` que ya no
sale `<ip_ensayo>`.

**Los enlaces copiados del ensayo** (`/t/`, `/d/`, supervisión, CCTV) llevan `<dominio>`: **ninguno se abre
ni se envía a un equipo sin la línea de `hosts`**, celular incluido, porque allí abre producción.

**Comparar con producción** (CA-05 y CA-13): producción se mira desde **otro equipo, sin esa línea**, solo
para leer (sin crear, editar ni marcar nada). En el equipo del ensayo la línea **no se quita ni se pone
durante la comparación**: con ella, lo que se abre en `<dominio>` es el ensayo y siempre daría igual.

**El celular y el QR.** El celular no tiene ese `hosts`: se prueba por `<subdominio>`, desde una red
admitida y **en la vía pública**, con `APP_URL=https://<subdominio>` en la tarea solo para esa prueba.
**`APP_URL` no basta:** el enlace y su QR salen con la dirección por la que se está navegando. Un QR creado
entrando por `<dominio>` y escaneado con el celular abre producción, donde ese enlace existe (el clon lleva
su llave) y deja una marcación real.

- [ ] Para crear el enlace y mostrar su QR se navega por `https://<subdominio>`, no por `<dominio>`.
- [ ] **Antes de escanear**, el texto de «Link para compartir por WhatsApp» (es el mismo que lleva el QR)
  empieza por `https://<subdominio>/`. Si empieza por otra cosa, no se escanea.
- [ ] Al escanear, la dirección que muestra el celular antes de abrirla es la de `<subdominio>`. Si no, no
  se abre.

**Pendiente de José, sin lo cual no se prueba el celular:** para navegar por `<subdominio>` hay que ingresar
allí. Authentik devuelve a `<dominio>`, y el formulario propio solo admite al superadministrador. Falta
decidir con qué cuenta se entra.

**CA-05, horas, a ojo** (solo ensayos), una a una contra producción, vista desde otro equipo sin la línea de
`hosts`, en solo lectura y con rangos de fechas cerrados:

- [ ] Marcaciones, casos de derivación, casos de Seguridad CCTV, supervisiones, estadías y auditoría.
- [ ] Algo guardado después de la copia se ve en hora de Bogotá, en 12 h en pantalla y 24 h en los Excel
  de Nómina.
- [ ] «Desde / hasta» incluye todo el día.

**CA-06, lo que no puede cambiar de dirección** (ensayos y después del corte; con direcciones tomadas de
producción y su `APP_KEY`). En el ensayo, **solo con el `hosts` recién comprobado**:

- [ ] Documentos, carpetas y recepciones abren por la misma dirección.
- [ ] Un enlace `/t/…`, uno `/d/…` y el de Seguridad CCTV.
- [ ] Un QR impreso de los de la calle y un enlace de carga vigente. **En el ensayo no se escanea un QR
  impreso: apunta a producción.** El celular se prueba con un QR generado desde el clon.

**CA-08, mismas cifras en los dos motores** (solo ensayos; ensayo 2, lado a lado, mismos filtros):

- [ ] Reporte de turnos para Nómina del último mes cerrado.
- [ ] Indicadores y Excel de derivaciones.
- [ ] Analítica de supervisión, con casos escalados.
- [ ] Reporte y Excel de Seguridad CCTV.
- [ ] El numerito de cada pestaña de la campana.
- [ ] La lista de quién está en turno.

Para MariaDB se usa una segunda tarea con la imagen de producción, con `DB_CONNECTION=mariadb`,
`DB_HOST=<puente>`, `DB_PORT=<puerto>` (sin él busca el puerto de fábrica), `DB_DATABASE=documenta_clon`,
`DB_USERNAME=<usuario_clon>` y su contraseña en `DB_PASSWORD` (la aplicación escribe sesiones y auditoría:
**nunca contra la base real**). La del ensayo 3 no sirve para esta tarea.

**CA-13, muestra campo por campo y lo eliminado** (solo ensayos). Los mismos registros en producción, vista
desde otro equipo sin la línea de `hosts` y en solo lectura, y en el ensayo:

- [ ] Textos con tildes.
- [ ] Textos con «ñ».
- [ ] Textos con emojis.
- [ ] Fechas.
- [ ] Horas.
- [ ] Datos JSON (configuraciones y listas de opciones que la pantalla muestra).
- [ ] Coordenadas.
- [ ] Las derivaciones eliminadas siguen eliminadas: no salen en la lista ni en las cifras, y la cuenta de
  abajo da el mismo número en las dos bases de ese ensayo: `documenta_clon` (MariaDB) y `<base_ensayo>`
  (PostgreSQL). Si no hay ninguna, se anota.

En el VPS, sobre el clon:

```
mariadb -N -e "SELECT COUNT(*) FROM derivaciones WHERE deleted_at IS NOT NULL" documenta_clon
```

En una tarea suelta de AWS, sobre `<base_ensayo>` (el número sale después de los avisos de arranque):

```
php artisan tinker --execute='echo DB::selectOne("SELECT COUNT(*) AS n FROM derivaciones WHERE deleted_at IS NOT NULL")->n, PHP_EOL;'
```

**Comprobación pendiente:** CA-13 pide además que los componentes eliminados sigan eliminados. Todavía no
está en este guion. Quién la hace lo decide José, y **tiene que estar resuelta antes del corte**.

**CA-14, el primer registro nuevo** (solo ensayos; a mano, **después** de la verificación de la copia): se guarda sin
error y con un número mayor que todos los copiados.

- [ ] Documento y versión.
- [ ] Marcación y novedad.
- [ ] Caso de derivación y caso de Seguridad CCTV.
- [ ] Supervisión.
- [ ] Ficha de Usuarios HC y estadía.
- [ ] Auditoría y aviso.

### 1.11 Borrado y constancia

Al terminar cada ensayo, a las 48 horas como mucho. En el VPS, las bases temporales que existan y sus
usuarios:

```sql
DROP DATABASE IF EXISTS documenta_clon;
DROP DATABASE IF EXISTS documenta_vuelta;
DROP DATABASE IF EXISTS documenta_inventada;
DROP USER IF EXISTS '<usuario_clon>'@'<origen>';
DROP USER IF EXISTS '<usuario_vuelta>'@'<origen>';
DROP USER IF EXISTS '<usuario_copia>'@'<origen>';
```

`documenta_inventada` es la base de datos inventados del ensayo en seco: se crea en el VPS con ese nombre.

Y los archivos de la medición (§1.12), en el VPS:

```
rm -rf /root/documenta-medicion
```

- [ ] `<base_ensayo>` borrada en RDS.
- [ ] Fotos de `<bucket_pruebas>` **y todas sus versiones**.
- [ ] Secretos `COPIA_DB_*` y el de la `APP_KEY` del ensayo.
- [ ] Registros de CloudWatch del ensayo e instantáneas manuales que se hayan tomado.
- [ ] Puente apagado y túnel cerrado.
- [ ] Borrado `/root/documenta-medicion` del VPS.
- [ ] Quitada la línea de `hosts` en cada equipo que probó.
- [ ] Comprobado que el binlog, filtrado a la base real, no anotó el clon.

**Lo que el borrado no alcanza, y la constancia anota** en el historial de la spec:

| Qué | Qué se anota |
|---|---|
| Fecha y quién | Siempre |
| Respaldos automáticos de RDS | Cuántos días conservan la base borrada (se le pide a AWS) |
| Respaldo semanal del proveedor del VPS (jueves al mediodía) | Si alguna base temporal existía un jueves al mediodía: queda allí, en Estados Unidos, unas dos semanas |
| Snapshots manuales del VPS | Si se sacó alguno con una base temporal con datos reales creada |

El respaldo semanal es del servidor completo y **no sirve como vuelta atrás**. Propuestas pendientes de
José: crear las bases temporales después del jueves al mediodía y borrarlas antes del siguiente, y no
sacar un snapshot mientras exista una (PA-52).

### 1.12 Rapidez (CA-13): cómo se mide

En los dos ensayos reales. **La misma consulta en las dos bases**, nunca por el puente: en MariaDB, con su
cliente en el VPS sobre `documenta_clon` (José); en PostgreSQL, desde una tarea de AWS sobre
`<base_ensayo>`. Compara consultas, no pantallas completas.

- Cada búsqueda, con un término de **muchas** coincidencias, uno de **pocas** y uno de **ninguna**.
- **Mediana de cinco.** En PostgreSQL, con `jit` en `off`.
- **Límite: 1 s en AWS.** Lo que pase se compara con MariaDB y José decide con las dos cifras.
- El informe lleva el identificador de cada consulta (DOC3, DER1…) y sus tiempos, **sin** los términos
  usados ni resultados.
- **Los términos no identifican a nadie:** trozos cortos (una sílaba, dos o tres dígitos) o inventados.
  **Nunca un nombre completo, un correo ni una cédula entera**: quedan escritos en el archivo del VPS y en
  la tarea de AWS.

Valores que se ponen en los marcadores de §1.13: `<dep>` y `<comp>`, los identificadores de la dependencia
y del componente con más datos; `<usuario_id>`, el de quien prueba; `<carpeta_id>`, la carpeta con más
documentos; `<desde>` y `<hasta>`, el primer día del mes y hoy (en la forma `2000-01-31`); `<termino>`, lo
que se busca, y `<TERMINO>`, lo mismo en mayúsculas y sin tildes ni puntos.

Identificadores y carpeta:

```sql
SELECT dependencia_id, componente_id, COUNT(*) FROM marcaciones GROUP BY dependencia_id, componente_id ORDER BY 3 DESC LIMIT 3;
SELECT carpeta_id, COUNT(*) FROM documentos WHERE carpeta_id IS NOT NULL GROUP BY carpeta_id ORDER BY 2 DESC LIMIT 3;
```

**MariaDB** (una consulta por archivo, con los marcadores ya cambiados; la orden la corre cinco veces y
ordena los tiempos, en segundos: **la mediana es el tercero**). El archivo va en una carpeta de `root`,
fuera de la web, con permisos 0600, y se escribe con un editor, no con `echo` ni con `<<` (quedarían en el
historial):

```
install -d -m 700 /root/documenta-medicion
umask 077
nano /root/documenta-medicion/consulta.sql
for i in 1 2 3 4 5; do mariadb -vvv documenta_clon < /root/documenta-medicion/consulta.sql | grep "sec)"; done | sed -E 's/.*\(([0-9.]+) sec\).*/\1/' | sort -n
```

**PostgreSQL** (tarea suelta; la consulta va en la variable `CONSULTA` de la tarea):

```
php artisan tinker --execute='$t=[]; foreach (range(1,5) as $i) { $a=hrtime(true); DB::select(getenv("CONSULTA")); $t[]=(hrtime(true)-$a)/1e6; } sort($t); echo round($t[2]), " ms", PHP_EOL;'
```

**La variable `CONSULTA` queda registrada en AWS** con la tarea, y los errores, en CloudWatch (que se
borra en §1.11). Lo que AWS guarda de las órdenes que lanzan tareas puede no dejarse borrar. Por eso se
evita: la consulta solo lleva identificadores, fechas y términos que no identifican a nadie. Si alguna vez
se escribe un dato personal, se avisa a José y se anota en la constancia.

La orden vale si imprime «N ms» (antes salen los avisos de arranque de la imagen). **Con una consulta mal
escrita, `tinker` muestra el error y termina igual con código 0**: se mira la salida, no el código.

Para ver `jit`:

```
php artisan tinker --execute='echo DB::selectOne("show jit")->jit, PHP_EOL;'
```

### 1.13 Las consultas de cada pantalla

Capturadas en local, con el código de las entregas, en MariaDB y en PostgreSQL 18. No van las consultas
por identificador que completan cada fila ni los catálogos pequeños de los filtros. Si cambia el código de
una pantalla antes del ensayo, se vuelven a capturar.

#### En todas las pantallas (menú y campana)

Los numeritos del menú y de la campana.

MariaDB

```sql
-- G1
select count(*) as aggregate
  from `colaboradores`
  where `activo` = true and `verificado_at` is null and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>;

-- G2
select count(*) as aggregate
  from `novedades_turno`
  where `estado` = 'pendiente' and `novedades_turno`.`dependencia_id` = <dep> and `novedades_turno`.`componente_id` = <comp>;

-- G3
select count(*) as aggregate
  from `notifications`
  where `notifications`.`notifiable_type` = 'App\\Models\\User' and `notifications`.`notifiable_id` = <usuario_id> and `notifications`.`notifiable_id` is not null and `read_at` is null;
```

PostgreSQL

```sql
-- G1
select count(*) as aggregate
  from "colaboradores"
  where "activo" = true and "verificado_at" is null and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>;

-- G2
select count(*) as aggregate
  from "novedades_turno"
  where "estado" = 'pendiente' and "novedades_turno"."dependencia_id" = <dep> and "novedades_turno"."componente_id" = <comp>;

-- G3
select count(*) as aggregate
  from "notifications"
  where "notifications"."notifiable_type" = 'App\Models\User' and "notifications"."notifiable_id" = <usuario_id> and "notifications"."notifiable_id" is not null and "read_at" is null;
```

#### Documentos y carpetas

La raíz, una carpeta abierta y la búsqueda.

MariaDB

```sql
-- DOC1
select `carpetas`.*, (select count(*) from `documentos` where `carpetas`.`id` = `documentos`.`carpeta_id` and `documentos`.`dependencia_id` = <dep>) as `documentos_count`
  from `carpetas`
  where `carpeta_id` is null and `carpetas`.`dependencia_id` = <dep>
  order by `nombre` asc;

-- DOC2
select count(*) as aggregate
  from `documentos`
  where `carpeta_id` is null and `documentos`.`dependencia_id` = <dep>;

-- DOC3
select `carpetas`.*, (select count(*) from `documentos` where `carpetas`.`id` = `documentos`.`carpeta_id` and `documentos`.`dependencia_id` = <dep>) as `documentos_count`
  from `carpetas`
  where `carpeta_id` = <carpeta_id> and `carpetas`.`dependencia_id` = <dep>
  order by `nombre` asc;

-- DOC4
select count(*) as aggregate
  from `documentos`
  where `carpeta_id` = <carpeta_id> and `documentos`.`dependencia_id` = <dep>;

-- DOC5
select *
  from `documentos`
  where `carpeta_id` = <carpeta_id> and `documentos`.`dependencia_id` = <dep>
  order by `created_at` desc, `id` desc limit 25 offset 0;

-- DOC6
select `carpetas`.*, (select count(*) from `documentos` where `carpetas`.`id` = `documentos`.`carpeta_id` and `documentos`.`dependencia_id` = <dep>) as `documentos_count`
  from `carpetas`
  where `nombre` like '%<termino>%' and `carpetas`.`dependencia_id` = <dep>
  order by `nombre` asc;

-- DOC7
select count(*) as aggregate
  from `documentos`
  where (`documentos`.`nombre` like '%<termino>%' escape '!' or `documentos`.`descripcion` like '%<termino>%' escape '!' or exists (select * from `documento_versiones` where `documentos`.`id` = `documento_versiones`.`documento_id` and `documento_versiones`.`nombre_original` like '%<termino>%' escape '!') or exists (select * from `etiquetas` inner join `documento_etiqueta` on `etiquetas`.`id` = `documento_etiqueta`.`etiqueta_id` where `documentos`.`id` = `documento_etiqueta`.`documento_id` and `etiquetas`.`nombre` like '%<termino>%' escape '!')) and `documentos`.`dependencia_id` = <dep>;

-- DOC8
select *
  from `documentos`
  where (`documentos`.`nombre` like '%<termino>%' escape '!' or `documentos`.`descripcion` like '%<termino>%' escape '!' or exists (select * from `documento_versiones` where `documentos`.`id` = `documento_versiones`.`documento_id` and `documento_versiones`.`nombre_original` like '%<termino>%' escape '!') or exists (select * from `etiquetas` inner join `documento_etiqueta` on `etiquetas`.`id` = `documento_etiqueta`.`etiqueta_id` where `documentos`.`id` = `documento_etiqueta`.`documento_id` and `etiquetas`.`nombre` like '%<termino>%' escape '!')) and `documentos`.`dependencia_id` = <dep>
  order by `created_at` desc, `id` desc limit 25 offset 0;
```

PostgreSQL

```sql
-- DOC1
select "carpetas".*, (select count(*) from "documentos" where "carpetas"."id" = "documentos"."carpeta_id" and "documentos"."dependencia_id" = <dep>) as "documentos_count"
  from "carpetas"
  where "carpeta_id" is null and "carpetas"."dependencia_id" = <dep>
  order by "nombre" asc;

-- DOC2
select count(*) as aggregate
  from "documentos"
  where "carpeta_id" is null and "documentos"."dependencia_id" = <dep>;

-- DOC3
select "carpetas".*, (select count(*) from "documentos" where "carpetas"."id" = "documentos"."carpeta_id" and "documentos"."dependencia_id" = <dep>) as "documentos_count"
  from "carpetas"
  where "carpeta_id" = <carpeta_id> and "carpetas"."dependencia_id" = <dep>
  order by "nombre" asc;

-- DOC4
select count(*) as aggregate
  from "documentos"
  where "carpeta_id" = <carpeta_id> and "documentos"."dependencia_id" = <dep>;

-- DOC5
select *
  from "documentos"
  where "carpeta_id" = <carpeta_id> and "documentos"."dependencia_id" = <dep>
  order by "created_at" desc, "id" desc limit 25 offset 0;

-- DOC6
select "carpetas".*, (select count(*) from "documentos" where "carpetas"."id" = "documentos"."carpeta_id" and "documentos"."dependencia_id" = <dep>) as "documentos_count"
  from "carpetas"
  where lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) and "carpetas"."dependencia_id" = <dep>
  order by "nombre" asc;

-- DOC7
select count(*) as aggregate
  from "documentos"
  where (lower(unaccent("documentos"."nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!' or lower(unaccent("documentos"."descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!' or exists (select *
  from "documento_versiones"
  where "documentos"."id" = "documento_versiones"."documento_id" and lower(unaccent("documento_versiones"."nombre_original"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!') or exists (select *
  from "etiquetas"
  inner join "documento_etiqueta" on "etiquetas"."id" = "documento_etiqueta"."etiqueta_id"
  where "documentos"."id" = "documento_etiqueta"."documento_id" and lower(unaccent("etiquetas"."nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!')) and "documentos"."dependencia_id" = <dep>;

-- DOC8
select *
  from "documentos"
  where (lower(unaccent("documentos"."nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!' or lower(unaccent("documentos"."descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!' or exists (select *
  from "documento_versiones"
  where "documentos"."id" = "documento_versiones"."documento_id" and lower(unaccent("documento_versiones"."nombre_original"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!') or exists (select *
  from "etiquetas"
  inner join "documento_etiqueta" on "etiquetas"."id" = "documento_etiqueta"."etiqueta_id"
  where "documentos"."id" = "documento_etiqueta"."documento_id" and lower(unaccent("etiquetas"."nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!')) and "documentos"."dependencia_id" = <dep>
  order by "created_at" desc, "id" desc limit 25 offset 0;
```

#### Auditoría

La lista y la búsqueda.

MariaDB

```sql
-- AUD1
select count(*) as aggregate
  from `auditorias`
  where `dependencia_id` = <dep>;

-- AUD2
select *
  from `auditorias`
  where `dependencia_id` = <dep>
  order by `created_at` desc, `id` desc limit 50 offset 0;

-- AUD3
select count(*) as aggregate
  from `auditorias`
  where `dependencia_id` = <dep> and `descripcion` like '%<termino>%';

-- AUD4
select *
  from `auditorias`
  where `dependencia_id` = <dep> and `descripcion` like '%<termino>%'
  order by `created_at` desc, `id` desc limit 50 offset 0;
```

PostgreSQL

```sql
-- AUD1
select count(*) as aggregate
  from "auditorias"
  where "dependencia_id" = <dep>;

-- AUD2
select *
  from "auditorias"
  where "dependencia_id" = <dep>
  order by "created_at" desc, "id" desc limit 50 offset 0;

-- AUD3
select count(*) as aggregate
  from "auditorias"
  where "dependencia_id" = <dep> and lower(unaccent("descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n));

-- AUD4
select *
  from "auditorias"
  where "dependencia_id" = <dep> and lower(unaccent("descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n))
  order by "created_at" desc, "id" desc limit 50 offset 0;
```

#### Personas de campo

La lista, la búsqueda por nombre (PER3 y PER4) y por cédula (PER5 y PER6). Con cédula, `<termino>` son solo dígitos.

MariaDB

```sql
-- PER1
select count(*) as aggregate
  from `colaboradores`
  where `activo` = true and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>;

-- PER2
select *
  from `colaboradores`
  where `activo` = true and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>
  order by `nombre` asc, `id` asc limit 25 offset 0;

-- PER3
select count(*) as aggregate
  from `colaboradores`
  where (`nombre` like '%<termino>%' or `documento` like '<TERMINO>%') and `activo` = true and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>;

-- PER4
select *
  from `colaboradores`
  where (`nombre` like '%<termino>%' or `documento` like '<TERMINO>%') and `activo` = true and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>
  order by `nombre` asc, `id` asc limit 25 offset 0;

-- PER5
select count(*) as aggregate
  from `colaboradores`
  where `documento` like '<termino>%' and `activo` = true and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>;

-- PER6
select *
  from `colaboradores`
  where `documento` like '<termino>%' and `activo` = true and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>
  order by documento = '<termino>' desc, `nombre` asc, `id` asc limit 25 offset 0;
```

PostgreSQL

```sql
-- PER1
select count(*) as aggregate
  from "colaboradores"
  where "activo" = true and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>;

-- PER2
select *
  from "colaboradores"
  where "activo" = true and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>
  order by "nombre" asc, "id" asc limit 25 offset 0;

-- PER3
select count(*) as aggregate
  from "colaboradores"
  where (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("documento"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('<TERMINO>%', null)) with ordinality as s(c, n))) and "activo" = true and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>;

-- PER4
select *
  from "colaboradores"
  where (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("documento"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('<TERMINO>%', null)) with ordinality as s(c, n))) and "activo" = true and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>
  order by "nombre" asc, "id" asc limit 25 offset 0;

-- PER5
select count(*) as aggregate
  from "colaboradores"
  where lower(unaccent("documento"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('<termino>%', null)) with ordinality as s(c, n)) and "activo" = true and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>;

-- PER6
select *
  from "colaboradores"
  where lower(unaccent("documento"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('<termino>%', null)) with ordinality as s(c, n)) and "activo" = true and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>
  order by documento = '<termino>' desc, "nombre" asc, "id" asc limit 25 offset 0;
```

#### Marcaciones

El periodo de partida: del primer día del mes a hoy.

MariaDB

```sql
-- MAR1
select count(*) as aggregate
  from `marcaciones`
  where `marcada_at` between '<desde> 00:00:00' and '<hasta> 23:59:59' and `marcaciones`.`dependencia_id` = <dep> and `marcaciones`.`componente_id` = <comp>;

-- MAR2
select *
  from `marcaciones`
  where `marcada_at` between '<desde> 00:00:00' and '<hasta> 23:59:59' and `marcaciones`.`dependencia_id` = <dep> and `marcaciones`.`componente_id` = <comp>
  order by `marcada_at` desc, `id` desc limit 25 offset 0;
```

PostgreSQL

```sql
-- MAR1
select count(*) as aggregate
  from "marcaciones"
  where "marcada_at" between '<desde> 00:00:00' and '<hasta> 23:59:59' and "marcaciones"."dependencia_id" = <dep> and "marcaciones"."componente_id" = <comp>;

-- MAR2
select *
  from "marcaciones"
  where "marcada_at" between '<desde> 00:00:00' and '<hasta> 23:59:59' and "marcaciones"."dependencia_id" = <dep> and "marcaciones"."componente_id" = <comp>
  order by "marcada_at" desc, "id" desc limit 25 offset 0;
```

#### En turno

La lista y la búsqueda.

MariaDB

```sql
-- TUR1
select count(*) as aggregate
  from `marcaciones`
  where `marcaciones`.`anulada_at` is null and `tipo` = 'entrada' and marcada_at = (select max(m2.marcada_at) from marcaciones m2 where m2.colaborador_id = marcaciones.colaborador_id and m2.anulada_at is null) and `marcaciones`.`dependencia_id` = <dep> and `marcaciones`.`componente_id` = <comp>;

-- TUR2
select *
  from `marcaciones`
  where `marcaciones`.`anulada_at` is null and `tipo` = 'entrada' and marcada_at = (select max(m2.marcada_at) from marcaciones m2 where m2.colaborador_id = marcaciones.colaborador_id and m2.anulada_at is null) and `marcaciones`.`dependencia_id` = <dep> and `marcaciones`.`componente_id` = <comp>
  order by `marcada_at` asc, `marcaciones`.`id` asc limit 25 offset 0;

-- TUR3
select count(*) as aggregate
  from `marcaciones`
  where `marcaciones`.`anulada_at` is null and `tipo` = 'entrada' and marcada_at = (select max(m2.marcada_at) from marcaciones m2 where m2.colaborador_id = marcaciones.colaborador_id and m2.anulada_at is null) and ((exists (select *
  from `colaboradores`
  where `marcaciones`.`colaborador_id` = `colaboradores`.`id` and (`nombre` like '%<termino>%' or `documento` like '%<termino>%') and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>))) and `marcaciones`.`dependencia_id` = <dep> and `marcaciones`.`componente_id` = <comp>;

-- TUR4
select *
  from `marcaciones`
  where `marcaciones`.`anulada_at` is null and `tipo` = 'entrada' and marcada_at = (select max(m2.marcada_at) from marcaciones m2 where m2.colaborador_id = marcaciones.colaborador_id and m2.anulada_at is null) and ((exists (select *
  from `colaboradores`
  where `marcaciones`.`colaborador_id` = `colaboradores`.`id` and (`nombre` like '%<termino>%' or `documento` like '%<termino>%') and `colaboradores`.`dependencia_id` = <dep> and `colaboradores`.`componente_id` = <comp>))) and `marcaciones`.`dependencia_id` = <dep> and `marcaciones`.`componente_id` = <comp>
  order by `marcada_at` asc, `marcaciones`.`id` asc limit 25 offset 0;
```

PostgreSQL

```sql
-- TUR1
select count(*) as aggregate
  from "marcaciones"
  where "marcaciones"."anulada_at" is null and "tipo" = 'entrada' and marcada_at = (select max(m2.marcada_at) from marcaciones m2 where m2.colaborador_id = marcaciones.colaborador_id and m2.anulada_at is null) and "marcaciones"."dependencia_id" = <dep> and "marcaciones"."componente_id" = <comp>;

-- TUR2
select *
  from "marcaciones"
  where "marcaciones"."anulada_at" is null and "tipo" = 'entrada' and marcada_at = (select max(m2.marcada_at) from marcaciones m2 where m2.colaborador_id = marcaciones.colaborador_id and m2.anulada_at is null) and "marcaciones"."dependencia_id" = <dep> and "marcaciones"."componente_id" = <comp>
  order by "marcada_at" asc, "marcaciones"."id" asc limit 25 offset 0;

-- TUR3
select count(*) as aggregate
  from "marcaciones"
  where "marcaciones"."anulada_at" is null and "tipo" = 'entrada' and marcada_at = (select max(m2.marcada_at) from marcaciones m2 where m2.colaborador_id = marcaciones.colaborador_id and m2.anulada_at is null) and ((exists (select *
  from "colaboradores"
  where "marcaciones"."colaborador_id" = "colaboradores"."id" and (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("documento"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n))) and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>))) and "marcaciones"."dependencia_id" = <dep> and "marcaciones"."componente_id" = <comp>;

-- TUR4
select *
  from "marcaciones"
  where "marcaciones"."anulada_at" is null and "tipo" = 'entrada' and marcada_at = (select max(m2.marcada_at) from marcaciones m2 where m2.colaborador_id = marcaciones.colaborador_id and m2.anulada_at is null) and ((exists (select *
  from "colaboradores"
  where "marcaciones"."colaborador_id" = "colaboradores"."id" and (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("documento"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n))) and "colaboradores"."dependencia_id" = <dep> and "colaboradores"."componente_id" = <comp>))) and "marcaciones"."dependencia_id" = <dep> and "marcaciones"."componente_id" = <comp>
  order by "marcada_at" asc, "marcaciones"."id" asc limit 25 offset 0;
```

#### Derivaciones

La lista con sus cifras de seguimiento, y lo mismo buscando.

MariaDB

```sql
-- DER1
select count(*) as aggregate
  from `derivaciones`
  where `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null;

-- DER2
select *
  from `derivaciones`
  where `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null
  order by estado = 'pendiente' desc, `fecha_requerimiento` desc, `hora_requerimiento` desc, `id` desc limit 25 offset 0;

-- DER3
select *
  from `derivaciones`
  where `estado` = 'pendiente' and `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null
  order by `id` asc;

-- DER4
select count(*) as total, sum(case when tiempo_respuesta_min <= 180 then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio
  from `derivaciones`
  where `estado` = 'solucionada' and `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null limit 1;

-- DER5
select nombre, cedula, count(*) as total, sum(case when tiempo_respuesta_min <= 180 then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio
  from `derivaciones`
  where `estado` = 'solucionada' and `numero` is not null and `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null
  group by `colaborador_id`, `nombre`, `cedula`
  order by `total` desc, `nombre` asc, `colaborador_id` asc, `cedula` asc;

-- DER6
select count(*) as aggregate
  from `derivaciones`
  where (`nombre` like '%<termino>%' or `cedula` like '%<termino>%' or `entidad` like '%<termino>%' or `descripcion` like '%<termino>%') and `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null;

-- DER7
select *
  from `derivaciones`
  where (`nombre` like '%<termino>%' or `cedula` like '%<termino>%' or `entidad` like '%<termino>%' or `descripcion` like '%<termino>%') and `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null
  order by estado = 'pendiente' desc, `fecha_requerimiento` desc, `hora_requerimiento` desc, `id` desc limit 25 offset 0;

-- DER8
select *
  from `derivaciones`
  where (`nombre` like '%<termino>%' or `cedula` like '%<termino>%' or `entidad` like '%<termino>%' or `descripcion` like '%<termino>%') and `estado` = 'pendiente' and `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null
  order by `id` asc;

-- DER9
select count(*) as total, sum(case when tiempo_respuesta_min <= 180 then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio
  from `derivaciones`
  where (`nombre` like '%<termino>%' or `cedula` like '%<termino>%' or `entidad` like '%<termino>%' or `descripcion` like '%<termino>%') and `estado` = 'solucionada' and `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null limit 1;

-- DER10
select nombre, cedula, count(*) as total, sum(case when tiempo_respuesta_min <= 180 then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio
  from `derivaciones`
  where (`nombre` like '%<termino>%' or `cedula` like '%<termino>%' or `entidad` like '%<termino>%' or `descripcion` like '%<termino>%') and `estado` = 'solucionada' and `numero` is not null and `derivaciones`.`dependencia_id` = <dep> and `derivaciones`.`componente_id` = <comp> and `derivaciones`.`deleted_at` is null
  group by `colaborador_id`, `nombre`, `cedula`
  order by `total` desc, `nombre` asc, `colaborador_id` asc, `cedula` asc;
```

PostgreSQL

```sql
-- DER1
select count(*) as aggregate
  from "derivaciones"
  where "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null;

-- DER2
select *
  from "derivaciones"
  where "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null
  order by estado = 'pendiente' desc, "fecha_requerimiento" desc, "hora_requerimiento" desc, "id" desc limit 25 offset 0;

-- DER3
select *
  from "derivaciones"
  where "estado" = 'pendiente' and "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null
  order by "id" asc;

-- DER4
select count(*) as total, sum(case when tiempo_respuesta_min <= 180 then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio
  from "derivaciones"
  where "estado" = 'solucionada' and "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null limit 1;

-- DER5
select nombre, cedula, count(*) as total, sum(case when tiempo_respuesta_min <= 180 then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio
  from "derivaciones"
  where "estado" = 'solucionada' and "numero" is not null and "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null
  group by "colaborador_id", "nombre", "cedula"
  order by "total" desc, "nombre" asc, "colaborador_id" asc, "cedula" asc;

-- DER6
select count(*) as aggregate
  from "derivaciones"
  where (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("cedula"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("entidad"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n))) and "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null;

-- DER7
select *
  from "derivaciones"
  where (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("cedula"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("entidad"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n))) and "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null
  order by estado = 'pendiente' desc, "fecha_requerimiento" desc, "hora_requerimiento" desc, "id" desc limit 25 offset 0;

-- DER8
select *
  from "derivaciones"
  where (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("cedula"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("entidad"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n))) and "estado" = 'pendiente' and "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null
  order by "id" asc;

-- DER9
select count(*) as total, sum(case when tiempo_respuesta_min <= 180 then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio
  from "derivaciones"
  where (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("cedula"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("entidad"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n))) and "estado" = 'solucionada' and "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null limit 1;

-- DER10
select nombre, cedula, count(*) as total, sum(case when tiempo_respuesta_min <= 180 then 1 else 0 end) as a_tiempo, avg(tiempo_respuesta_min) as promedio
  from "derivaciones"
  where (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("cedula"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("entidad"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("descripcion"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n))) and "estado" = 'solucionada' and "numero" is not null and "derivaciones"."dependencia_id" = <dep> and "derivaciones"."componente_id" = <comp> and "derivaciones"."deleted_at" is null
  group by "colaborador_id", "nombre", "cedula"
  order by "total" desc, "nombre" asc, "colaborador_id" asc, "cedula" asc;
```

#### Supervisión

La lista y la analítica.

MariaDB

```sql
-- SUP1
select count(*) as aggregate
  from `supervisiones`
  where `supervisiones`.`dependencia_id` = <dep> and `supervisiones`.`componente_id` = <comp>;

-- SUP2
select *
  from `supervisiones`
  where `supervisiones`.`dependencia_id` = <dep> and `supervisiones`.`componente_id` = <comp>
  order by `visita_at` desc, `id` desc limit 25 offset 0;

-- SUP3
select count(*) as total, avg((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as promedio, avg(calificacion_global) as global, sum(case when incidencia in ('relevante', 'critica') then 1 else 0 end) as relevantes, sum(case when incidencia = 'critica' then 1 else 0 end) as criticas, sum(case when casos_escalados is true then 1 else 0 end) as escalados, sum(case when lat is null then 1 else 0 end) as sin_ubicacion, avg(c_horario) as c_horario, avg(c_presencia) as c_presencia, avg(c_territorio) as c_territorio, avg(c_aplicativos) as c_aplicativos, avg(c_protocolos) as c_protocolos, avg(c_epp) as c_epp, avg(c_comunidad) as c_comunidad, avg(c_mediacion) as c_mediacion, avg(c_presentacion) as c_presentacion
  from `supervisiones`
  where `supervisiones`.`dependencia_id` = <dep> and `supervisiones`.`componente_id` = <comp> limit 1;

-- SUP4
select dinamizador1_id as id, count(*) as visitas, sum((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as suma, sum(calificacion_global) as suma_global, max(visita_at) as ultima
  from `supervisiones`
  where `supervisiones`.`dependencia_id` = <dep> and `supervisiones`.`componente_id` = <comp> and `dinamizador1_id` is not null
  group by `dinamizador1_id`
  order by `dinamizador1_id` asc;

-- SUP5
select dinamizador2_id as id, count(*) as visitas, sum((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as suma, sum(calificacion_global) as suma_global, max(visita_at) as ultima
  from `supervisiones`
  where `supervisiones`.`dependencia_id` = <dep> and `supervisiones`.`componente_id` = <comp> and `dinamizador2_id` is not null
  group by `dinamizador2_id`
  order by `dinamizador2_id` asc;

-- SUP6
select supervisor_nombre as nombre, count(*) as visitas, avg((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as promedio, avg(calificacion_global) as global
  from `supervisiones`
  where `supervisiones`.`dependencia_id` = <dep> and `supervisiones`.`componente_id` = <comp>
  group by `supervisor_id`, `supervisor_nombre`
  order by `supervisor_nombre` asc, `supervisor_id` asc;

-- SUP7
select nodo_id, count(*) as visitas, avg((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as promedio, sum(case when incidencia in ('relevante', 'critica') then 1 else 0 end) as relevantes
  from `supervisiones`
  where `supervisiones`.`dependencia_id` = <dep> and `supervisiones`.`componente_id` = <comp>
  group by `nodo_id`
  order by nodo_id is not null, `nodo_id` asc;
```

PostgreSQL

```sql
-- SUP1
select count(*) as aggregate
  from "supervisiones"
  where "supervisiones"."dependencia_id" = <dep> and "supervisiones"."componente_id" = <comp>;

-- SUP2
select *
  from "supervisiones"
  where "supervisiones"."dependencia_id" = <dep> and "supervisiones"."componente_id" = <comp>
  order by "visita_at" desc, "id" desc limit 25 offset 0;

-- SUP3
select count(*) as total, avg((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as promedio, avg(calificacion_global) as global, sum(case when incidencia in ('relevante', 'critica') then 1 else 0 end) as relevantes, sum(case when incidencia = 'critica' then 1 else 0 end) as criticas, sum(case when casos_escalados is true then 1 else 0 end) as escalados, sum(case when lat is null then 1 else 0 end) as sin_ubicacion, avg(c_horario) as c_horario, avg(c_presencia) as c_presencia, avg(c_territorio) as c_territorio, avg(c_aplicativos) as c_aplicativos, avg(c_protocolos) as c_protocolos, avg(c_epp) as c_epp, avg(c_comunidad) as c_comunidad, avg(c_mediacion) as c_mediacion, avg(c_presentacion) as c_presentacion
  from "supervisiones"
  where "supervisiones"."dependencia_id" = <dep> and "supervisiones"."componente_id" = <comp> limit 1;

-- SUP4
select dinamizador1_id as id, count(*) as visitas, sum((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as suma, sum(calificacion_global) as suma_global, max(visita_at) as ultima
  from "supervisiones"
  where "supervisiones"."dependencia_id" = <dep> and "supervisiones"."componente_id" = <comp> and "dinamizador1_id" is not null
  group by "dinamizador1_id"
  order by "dinamizador1_id" asc;

-- SUP5
select dinamizador2_id as id, count(*) as visitas, sum((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as suma, sum(calificacion_global) as suma_global, max(visita_at) as ultima
  from "supervisiones"
  where "supervisiones"."dependencia_id" = <dep> and "supervisiones"."componente_id" = <comp> and "dinamizador2_id" is not null
  group by "dinamizador2_id"
  order by "dinamizador2_id" asc;

-- SUP6
select supervisor_nombre as nombre, count(*) as visitas, avg((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as promedio, avg(calificacion_global) as global
  from "supervisiones"
  where "supervisiones"."dependencia_id" = <dep> and "supervisiones"."componente_id" = <comp>
  group by "supervisor_id", "supervisor_nombre"
  order by "supervisor_nombre" asc, "supervisor_id" asc;

-- SUP7
select nodo_id, count(*) as visitas, avg((c_horario + c_presencia + c_territorio + c_aplicativos + c_protocolos + c_epp + c_comunidad + c_mediacion + c_presentacion) / 9.0) as promedio, sum(case when incidencia in ('relevante', 'critica') then 1 else 0 end) as relevantes
  from "supervisiones"
  where "supervisiones"."dependencia_id" = <dep> and "supervisiones"."componente_id" = <comp>
  group by "nodo_id"
  order by nodo_id is not null, "nodo_id" asc;
```

#### Usuarios

La tabla y su buscador. En USU3 y USU4, el último patrón es el término como se normaliza un documento (mayúsculas, sin puntos).

MariaDB

```sql
-- USU1
select count(*) as aggregate
  from `users`
  inner join `dependencia_usuario` as `du` on `du`.`user_id` = `users`.`id`
  left join `componentes` as `c` on `c`.`id` = `du`.`componente_id`
  where `du`.`dependencia_id` = <dep>;

-- USU2
select `users`.*, `du`.`rol` as `rol_aqui`, `du`.`aprueba_novedades` as `aprueba_aqui`, `c`.`nombre` as `componente_aqui`
  from `users`
  inner join `dependencia_usuario` as `du` on `du`.`user_id` = `users`.`id`
  left join `componentes` as `c` on `c`.`id` = `du`.`componente_id`
  where `du`.`dependencia_id` = <dep>
  order by `name` asc, `users`.`id` asc limit 10 offset 0;

-- USU3
select count(*) as aggregate
  from `users`
  inner join `dependencia_usuario` as `du` on `du`.`user_id` = `users`.`id`
  left join `componentes` as `c` on `c`.`id` = `du`.`componente_id`
  where `du`.`dependencia_id` = <dep> and (((`users`.`name` like '%<termino>%' or `users`.`email` like '%<termino>%' or `users`.`documento` like '%<TERMINO>%')));

-- USU4
select `users`.*, `du`.`rol` as `rol_aqui`, `du`.`aprueba_novedades` as `aprueba_aqui`, `c`.`nombre` as `componente_aqui`
  from `users`
  inner join `dependencia_usuario` as `du` on `du`.`user_id` = `users`.`id`
  left join `componentes` as `c` on `c`.`id` = `du`.`componente_id`
  where `du`.`dependencia_id` = <dep> and (((`users`.`name` like '%<termino>%' or `users`.`email` like '%<termino>%' or `users`.`documento` like '%<TERMINO>%')))
  order by `name` asc, `users`.`id` asc limit 10 offset 0;
```

PostgreSQL

```sql
-- USU1
select count(*) as aggregate
  from "users"
  inner join "dependencia_usuario" as "du" on "du"."user_id" = "users"."id"
  left join "componentes" as "c" on "c"."id" = "du"."componente_id"
  where "du"."dependencia_id" = <dep>;

-- USU2
select "users".*, "du"."rol" as "rol_aqui", "du"."aprueba_novedades" as "aprueba_aqui", "c"."nombre" as "componente_aqui"
  from "users"
  inner join "dependencia_usuario" as "du" on "du"."user_id" = "users"."id"
  left join "componentes" as "c" on "c"."id" = "du"."componente_id"
  where "du"."dependencia_id" = <dep>
  order by "name" asc, "users"."id" asc limit 10 offset 0;

-- USU3
select count(*) as aggregate
  from "users"
  inner join "dependencia_usuario" as "du" on "du"."user_id" = "users"."id"
  left join "componentes" as "c" on "c"."id" = "du"."componente_id"
  where "du"."dependencia_id" = <dep> and (((lower(unaccent("users"."name"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("users"."email"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("users"."documento"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n)))));

-- USU4
select "users".*, "du"."rol" as "rol_aqui", "du"."aprueba_novedades" as "aprueba_aqui", "c"."nombre" as "componente_aqui"
  from "users"
  inner join "dependencia_usuario" as "du" on "du"."user_id" = "users"."id"
  left join "componentes" as "c" on "c"."id" = "du"."componente_id"
  where "du"."dependencia_id" = <dep> and (((lower(unaccent("users"."name"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("users"."email"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("users"."documento"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n)))))
  order by "name" asc, "users"."id" asc limit 10 offset 0;
```

#### Seguridad CCTV

La lista y el reporte del mes.

MariaDB

```sql
-- CCTV1
select count(*) as aggregate
  from `casos_cctv`
  where `casos_cctv`.`dependencia_id` = <dep> and `casos_cctv`.`componente_id` = <comp>;

-- CCTV2
select *
  from `casos_cctv`
  where `casos_cctv`.`dependencia_id` = <dep> and `casos_cctv`.`componente_id` = <comp>
  order by `requerido_at` desc, `casos_cctv`.`id` desc limit 25 offset 0;

-- CCTV3
select *
  from `casos_cctv`
  where `requerido_at` >= '<desde> 00:00:00' and `requerido_at` <= '<hasta> 23:59:59' and `estado` != 'anulado' and `casos_cctv`.`dependencia_id` = <dep> and `casos_cctv`.`componente_id` = <comp>
  order by `requerido_at` asc, `id` asc;
```

PostgreSQL

```sql
-- CCTV1
select count(*) as aggregate
  from "casos_cctv"
  where "casos_cctv"."dependencia_id" = <dep> and "casos_cctv"."componente_id" = <comp>;

-- CCTV2
select *
  from "casos_cctv"
  where "casos_cctv"."dependencia_id" = <dep> and "casos_cctv"."componente_id" = <comp>
  order by "requerido_at" desc, "casos_cctv"."id" desc limit 25 offset 0;

-- CCTV3
select *
  from "casos_cctv"
  where "requerido_at" >= '<desde> 00:00:00' and "requerido_at" <= '<hasta> 23:59:59' and "estado" != 'anulado' and "casos_cctv"."dependencia_id" = <dep> and "casos_cctv"."componente_id" = <comp>
  order by "requerido_at" asc, "id" asc;
```

#### Usuarios HC

La tabla y su buscador. Con la tabla vacía en producción, dan cero filas.

MariaDB

```sql
-- HC1
select count(*) as aggregate
  from `usuarios_hc`
  where `usuarios_hc`.`dependencia_id` = <dep>;

-- HC2
select *
  from `usuarios_hc`
  where `usuarios_hc`.`dependencia_id` = <dep>
  order by `nombre_completo` asc, `usuarios_hc`.`id` asc limit 25;

-- HC3
select count(*) as aggregate
  from `usuarios_hc`
  where (((`usuarios_hc`.`nombre_busqueda` like '%<termino>%' or `usuarios_hc`.`alias_busqueda` like '%<termino>%')) or `usuarios_hc`.`documento_normalizado` like '%<TERMINO>%' or `usuarios_hc`.`ficha_normalizada` = '<TERMINO>' or `usuarios_hc`.`id` in (select `usuario_hc_identidades`.`usuario_hc_id`
  from `usuario_hc_identidades`
  where ((`usuario_hc_identidades`.`campo` = 'nombre' and (`usuario_hc_identidades`.`valor_busqueda` like '%<termino>%')) or (`usuario_hc_identidades`.`campo` = 'documento' and `usuario_hc_identidades`.`valor_busqueda` like '%<TERMINO>%'))) or (`usuarios_hc`.`id` in (select `usuario_hc_identidades`.`usuario_hc_id` from `usuario_hc_identidades` where `usuario_hc_identidades`.`campo` = 'ficha' and `usuario_hc_identidades`.`valor_busqueda` = '<TERMINO>') and not exists (select 1 from `usuarios_hc` as `ficha_vigente` where `ficha_vigente`.`ficha_normalizada` = '<TERMINO>' and `ficha_vigente`.`dependencia_id` = `usuarios_hc`.`dependencia_id`))) and `usuarios_hc`.`dependencia_id` = <dep>;

-- HC4
select *
  from `usuarios_hc`
  where (((`usuarios_hc`.`nombre_busqueda` like '%<termino>%' or `usuarios_hc`.`alias_busqueda` like '%<termino>%')) or `usuarios_hc`.`documento_normalizado` like '%<TERMINO>%' or `usuarios_hc`.`ficha_normalizada` = '<TERMINO>' or `usuarios_hc`.`id` in (select `usuario_hc_identidades`.`usuario_hc_id`
  from `usuario_hc_identidades`
  where ((`usuario_hc_identidades`.`campo` = 'nombre' and (`usuario_hc_identidades`.`valor_busqueda` like '%<termino>%')) or (`usuario_hc_identidades`.`campo` = 'documento' and `usuario_hc_identidades`.`valor_busqueda` like '%<TERMINO>%'))) or (`usuarios_hc`.`id` in (select `usuario_hc_identidades`.`usuario_hc_id` from `usuario_hc_identidades` where `usuario_hc_identidades`.`campo` = 'ficha' and `usuario_hc_identidades`.`valor_busqueda` = '<TERMINO>') and not exists (select 1 from `usuarios_hc` as `ficha_vigente` where `ficha_vigente`.`ficha_normalizada` = '<TERMINO>' and `ficha_vigente`.`dependencia_id` = `usuarios_hc`.`dependencia_id`))) and `usuarios_hc`.`dependencia_id` = <dep>
  order by `nombre_completo` asc, `usuarios_hc`.`id` asc limit 25;
```

PostgreSQL

```sql
-- HC1
select count(*) as aggregate
  from "usuarios_hc"
  where "usuarios_hc"."dependencia_id" = <dep>;

-- HC2
select *
  from "usuarios_hc"
  where "usuarios_hc"."dependencia_id" = <dep>
  order by "nombre_completo" asc, "usuarios_hc"."id" asc limit 25;

-- HC3
select count(*) as aggregate
  from "usuarios_hc"
  where (((lower(unaccent("usuarios_hc"."nombre_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("usuarios_hc"."alias_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)))) or lower(unaccent("usuarios_hc"."documento_normalizado"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n)) or "usuarios_hc"."ficha_normalizada" = '<TERMINO>' or "usuarios_hc"."id" in (select "usuario_hc_identidades"."usuario_hc_id"
  from "usuario_hc_identidades"
  where (("usuario_hc_identidades"."campo" = 'nombre' and (lower(unaccent("usuario_hc_identidades"."valor_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)))) or ("usuario_hc_identidades"."campo" = 'documento' and lower(unaccent("usuario_hc_identidades"."valor_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n))))) or ("usuarios_hc"."id" in (select "usuario_hc_identidades"."usuario_hc_id" from "usuario_hc_identidades" where "usuario_hc_identidades"."campo" = 'ficha' and "usuario_hc_identidades"."valor_busqueda" = '<TERMINO>') and not exists (select 1 from "usuarios_hc" as "ficha_vigente" where "ficha_vigente"."ficha_normalizada" = '<TERMINO>' and "ficha_vigente"."dependencia_id" = "usuarios_hc"."dependencia_id"))) and "usuarios_hc"."dependencia_id" = <dep>;

-- HC4
select *
  from "usuarios_hc"
  where (((lower(unaccent("usuarios_hc"."nombre_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("usuarios_hc"."alias_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)))) or lower(unaccent("usuarios_hc"."documento_normalizado"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n)) or "usuarios_hc"."ficha_normalizada" = '<TERMINO>' or "usuarios_hc"."id" in (select "usuario_hc_identidades"."usuario_hc_id"
  from "usuario_hc_identidades"
  where (("usuario_hc_identidades"."campo" = 'nombre' and (lower(unaccent("usuario_hc_identidades"."valor_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)))) or ("usuario_hc_identidades"."campo" = 'documento' and lower(unaccent("usuario_hc_identidades"."valor_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n))))) or ("usuarios_hc"."id" in (select "usuario_hc_identidades"."usuario_hc_id" from "usuario_hc_identidades" where "usuario_hc_identidades"."campo" = 'ficha' and "usuario_hc_identidades"."valor_busqueda" = '<TERMINO>') and not exists (select 1 from "usuarios_hc" as "ficha_vigente" where "ficha_vigente"."ficha_normalizada" = '<TERMINO>' and "ficha_vigente"."dependencia_id" = "usuarios_hc"."dependencia_id"))) and "usuarios_hc"."dependencia_id" = <dep>
  order by "nombre_completo" asc, "usuarios_hc"."id" asc limit 25;
```

#### Ingresos y egresos

Las estadías del mes y su buscador.

MariaDB

```sql
-- IYE1
select count(*) as aggregate
  from `estadias`
  where (`estadias`.`ingreso_en` <= '<hasta> 23:59:59' and (`estadias`.`egreso_en` is null or `estadias`.`egreso_en` >= '<desde> 00:00:00') and `estadias`.`estado` in ('activa', 'egresada')) and `estadias`.`dependencia_id` = <dep> and `estadias`.`componente_id` = <comp>;

-- IYE2
select *
  from `estadias`
  where (`estadias`.`ingreso_en` <= '<hasta> 23:59:59' and (`estadias`.`egreso_en` is null or `estadias`.`egreso_en` >= '<desde> 00:00:00') and `estadias`.`estado` in ('activa', 'egresada')) and `estadias`.`dependencia_id` = <dep> and `estadias`.`componente_id` = <comp>
  order by `ingreso_en` desc, `estadias`.`id` desc limit 25;

-- IYE3
select count(*) as aggregate
  from `estadias`
  where (`estadias`.`ingreso_en` <= '<hasta> 23:59:59' and (`estadias`.`egreso_en` is null or `estadias`.`egreso_en` >= '<desde> 00:00:00') and `estadias`.`estado` in ('activa', 'egresada')) and `estadias`.`usuario_hc_id` in (select `usuarios_hc`.`id`
  from `usuarios_hc`
  where (((`usuarios_hc`.`nombre_busqueda` like '%<termino>%' or `usuarios_hc`.`alias_busqueda` like '%<termino>%')) or `usuarios_hc`.`documento_normalizado` like '%<TERMINO>%' or `usuarios_hc`.`ficha_normalizada` = '<TERMINO>' or `usuarios_hc`.`id` in (select `usuario_hc_identidades`.`usuario_hc_id`
  from `usuario_hc_identidades`
  where ((`usuario_hc_identidades`.`campo` = 'nombre' and (`usuario_hc_identidades`.`valor_busqueda` like '%<termino>%')) or (`usuario_hc_identidades`.`campo` = 'documento' and `usuario_hc_identidades`.`valor_busqueda` like '%<TERMINO>%'))) or (`usuarios_hc`.`id` in (select `usuario_hc_identidades`.`usuario_hc_id` from `usuario_hc_identidades` where `usuario_hc_identidades`.`campo` = 'ficha' and `usuario_hc_identidades`.`valor_busqueda` = '<TERMINO>') and not exists (select 1 from `usuarios_hc` as `ficha_vigente` where `ficha_vigente`.`ficha_normalizada` = '<TERMINO>' and `ficha_vigente`.`dependencia_id` = `usuarios_hc`.`dependencia_id`))) and `usuarios_hc`.`dependencia_id` = <dep>) and `estadias`.`dependencia_id` = <dep> and `estadias`.`componente_id` = <comp>;

-- IYE4
select *
  from `estadias`
  where (`estadias`.`ingreso_en` <= '<hasta> 23:59:59' and (`estadias`.`egreso_en` is null or `estadias`.`egreso_en` >= '<desde> 00:00:00') and `estadias`.`estado` in ('activa', 'egresada')) and `estadias`.`usuario_hc_id` in (select `usuarios_hc`.`id`
  from `usuarios_hc`
  where (((`usuarios_hc`.`nombre_busqueda` like '%<termino>%' or `usuarios_hc`.`alias_busqueda` like '%<termino>%')) or `usuarios_hc`.`documento_normalizado` like '%<TERMINO>%' or `usuarios_hc`.`ficha_normalizada` = '<TERMINO>' or `usuarios_hc`.`id` in (select `usuario_hc_identidades`.`usuario_hc_id`
  from `usuario_hc_identidades`
  where ((`usuario_hc_identidades`.`campo` = 'nombre' and (`usuario_hc_identidades`.`valor_busqueda` like '%<termino>%')) or (`usuario_hc_identidades`.`campo` = 'documento' and `usuario_hc_identidades`.`valor_busqueda` like '%<TERMINO>%'))) or (`usuarios_hc`.`id` in (select `usuario_hc_identidades`.`usuario_hc_id` from `usuario_hc_identidades` where `usuario_hc_identidades`.`campo` = 'ficha' and `usuario_hc_identidades`.`valor_busqueda` = '<TERMINO>') and not exists (select 1 from `usuarios_hc` as `ficha_vigente` where `ficha_vigente`.`ficha_normalizada` = '<TERMINO>' and `ficha_vigente`.`dependencia_id` = `usuarios_hc`.`dependencia_id`))) and `usuarios_hc`.`dependencia_id` = <dep>) and `estadias`.`dependencia_id` = <dep> and `estadias`.`componente_id` = <comp>
  order by `ingreso_en` desc, `estadias`.`id` desc limit 25;
```

PostgreSQL

```sql
-- IYE1
select count(*) as aggregate
  from "estadias"
  where ("estadias"."ingreso_en" <= '<hasta> 23:59:59' and ("estadias"."egreso_en" is null or "estadias"."egreso_en" >= '<desde> 00:00:00') and "estadias"."estado" in ('activa', 'egresada')) and "estadias"."dependencia_id" = <dep> and "estadias"."componente_id" = <comp>;

-- IYE2
select *
  from "estadias"
  where ("estadias"."ingreso_en" <= '<hasta> 23:59:59' and ("estadias"."egreso_en" is null or "estadias"."egreso_en" >= '<desde> 00:00:00') and "estadias"."estado" in ('activa', 'egresada')) and "estadias"."dependencia_id" = <dep> and "estadias"."componente_id" = <comp>
  order by "ingreso_en" desc, "estadias"."id" desc limit 25;

-- IYE3
select count(*) as aggregate
  from "estadias"
  where ("estadias"."ingreso_en" <= '<hasta> 23:59:59' and ("estadias"."egreso_en" is null or "estadias"."egreso_en" >= '<desde> 00:00:00') and "estadias"."estado" in ('activa', 'egresada')) and "estadias"."usuario_hc_id" in (select "usuarios_hc"."id"
  from "usuarios_hc"
  where (((lower(unaccent("usuarios_hc"."nombre_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("usuarios_hc"."alias_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)))) or lower(unaccent("usuarios_hc"."documento_normalizado"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n)) or "usuarios_hc"."ficha_normalizada" = '<TERMINO>' or "usuarios_hc"."id" in (select "usuario_hc_identidades"."usuario_hc_id"
  from "usuario_hc_identidades"
  where (("usuario_hc_identidades"."campo" = 'nombre' and (lower(unaccent("usuario_hc_identidades"."valor_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)))) or ("usuario_hc_identidades"."campo" = 'documento' and lower(unaccent("usuario_hc_identidades"."valor_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n))))) or ("usuarios_hc"."id" in (select "usuario_hc_identidades"."usuario_hc_id" from "usuario_hc_identidades" where "usuario_hc_identidades"."campo" = 'ficha' and "usuario_hc_identidades"."valor_busqueda" = '<TERMINO>') and not exists (select 1 from "usuarios_hc" as "ficha_vigente" where "ficha_vigente"."ficha_normalizada" = '<TERMINO>' and "ficha_vigente"."dependencia_id" = "usuarios_hc"."dependencia_id"))) and "usuarios_hc"."dependencia_id" = <dep>) and "estadias"."dependencia_id" = <dep> and "estadias"."componente_id" = <comp>;

-- IYE4
select *
  from "estadias"
  where ("estadias"."ingreso_en" <= '<hasta> 23:59:59' and ("estadias"."egreso_en" is null or "estadias"."egreso_en" >= '<desde> 00:00:00') and "estadias"."estado" in ('activa', 'egresada')) and "estadias"."usuario_hc_id" in (select "usuarios_hc"."id"
  from "usuarios_hc"
  where (((lower(unaccent("usuarios_hc"."nombre_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) or lower(unaccent("usuarios_hc"."alias_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)))) or lower(unaccent("usuarios_hc"."documento_normalizado"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n)) or "usuarios_hc"."ficha_normalizada" = '<TERMINO>' or "usuarios_hc"."id" in (select "usuario_hc_identidades"."usuario_hc_id"
  from "usuario_hc_identidades"
  where (("usuario_hc_identidades"."campo" = 'nombre' and (lower(unaccent("usuario_hc_identidades"."valor_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)))) or ("usuario_hc_identidades"."campo" = 'documento' and lower(unaccent("usuario_hc_identidades"."valor_busqueda"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), chr(92), chr(92) || chr(92)), '%', chr(92) || '%'), '_', chr(92) || '_') end, '' order by s.n))
  from unnest(string_to_array('%<TERMINO>%', null)) with ordinality as s(c, n))))) or ("usuarios_hc"."id" in (select "usuario_hc_identidades"."usuario_hc_id" from "usuario_hc_identidades" where "usuario_hc_identidades"."campo" = 'ficha' and "usuario_hc_identidades"."valor_busqueda" = '<TERMINO>') and not exists (select 1 from "usuarios_hc" as "ficha_vigente" where "ficha_vigente"."ficha_normalizada" = '<TERMINO>' and "ficha_vigente"."dependencia_id" = "usuarios_hc"."dependencia_id"))) and "usuarios_hc"."dependencia_id" = <dep>) and "estadias"."dependencia_id" = <dep> and "estadias"."componente_id" = <comp>
  order by "ingreso_en" desc, "estadias"."id" desc limit 25;
```

#### Tablas con buscador de los catálogos

Componentes (CAT1 y CAT2), puntos críticos (CAT3 y CAT4) y tipos de turno (CAT5 y CAT6).

MariaDB

```sql
-- CAT1
select count(*) as aggregate
  from `componentes`
  where ((`nombre` like '%<termino>%' escape '!')) and `componentes`.`dependencia_id` = <dep> and `componentes`.`deleted_at` is null;

-- CAT2
select `componentes`.*, (select count(*) from `nodos` where `componentes`.`id` = `nodos`.`componente_id`) as `nodos_count`, (select count(*) from `colaboradores` where `componentes`.`id` = `colaboradores`.`componente_id` and `colaboradores`.`dependencia_id` = <dep>) as `colaboradores_count`
  from `componentes`
  where ((`nombre` like '%<termino>%' escape '!')) and `componentes`.`dependencia_id` = <dep> and `componentes`.`deleted_at` is null
  order by `nombre` asc, `componentes`.`id` asc limit 10 offset 0;

-- CAT3
select count(*) as aggregate
  from `puntos_criticos`
  where exists (select * from `componentes` where `puntos_criticos`.`componente_id` = `componentes`.`id` and `componentes`.`dependencia_id` = <dep> and `componentes`.`deleted_at` is null and `componentes`.`id` = <comp>) and (`puntos_criticos`.`activo` = true) and ((`nombre` like '%<termino>%' escape '!')) and `puntos_criticos`.`componente_id` = <comp>;

-- CAT4
select *
  from `puntos_criticos`
  where exists (select * from `componentes` where `puntos_criticos`.`componente_id` = `componentes`.`id` and `componentes`.`dependencia_id` = <dep> and `componentes`.`deleted_at` is null and `componentes`.`id` = <comp>) and (`puntos_criticos`.`activo` = true) and ((`nombre` like '%<termino>%' escape '!')) and `puntos_criticos`.`componente_id` = <comp>
  order by `nombre` asc, `puntos_criticos`.`id` asc limit 25 offset 0;

-- CAT5
select count(*) as aggregate
  from `tipos_turno`
  where exists (select * from `componentes` where `tipos_turno`.`componente_id` = `componentes`.`id` and `componentes`.`dependencia_id` = <dep> and `componentes`.`deleted_at` is null and `componentes`.`id` = <comp>) and (`tipos_turno`.`activo` = true) and ((`codigo` like '%<termino>%' escape '!') or (`nombre` like '%<termino>%' escape '!')) and `tipos_turno`.`componente_id` = <comp>;

-- CAT6
select *
  from `tipos_turno`
  where exists (select * from `componentes` where `tipos_turno`.`componente_id` = `componentes`.`id` and `componentes`.`dependencia_id` = <dep> and `componentes`.`deleted_at` is null and `componentes`.`id` = <comp>) and (`tipos_turno`.`activo` = true) and ((`codigo` like '%<termino>%' escape '!') or (`nombre` like '%<termino>%' escape '!')) and `tipos_turno`.`componente_id` = <comp>
  order by `orden` asc, `tipos_turno`.`id` asc limit 25 offset 0;
```

PostgreSQL

```sql
-- CAT1
select count(*) as aggregate
  from "componentes"
  where ((lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!')) and "componentes"."dependencia_id" = <dep> and "componentes"."deleted_at" is null;

-- CAT2
select "componentes".*, (select count(*) from "nodos" where "componentes"."id" = "nodos"."componente_id") as "nodos_count", (select count(*) from "colaboradores" where "componentes"."id" = "colaboradores"."componente_id" and "colaboradores"."dependencia_id" = <dep>) as "colaboradores_count"
  from "componentes"
  where ((lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!')) and "componentes"."dependencia_id" = <dep> and "componentes"."deleted_at" is null
  order by "nombre" asc, "componentes"."id" asc limit 10 offset 0;

-- CAT3
select count(*) as aggregate
  from "puntos_criticos"
  where exists (select * from "componentes" where "puntos_criticos"."componente_id" = "componentes"."id" and "componentes"."dependencia_id" = <dep> and "componentes"."deleted_at" is null and "componentes"."id" = <comp>) and ("puntos_criticos"."activo" = true) and ((lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!')) and "puntos_criticos"."componente_id" = <comp>;

-- CAT4
select *
  from "puntos_criticos"
  where exists (select * from "componentes" where "puntos_criticos"."componente_id" = "componentes"."id" and "componentes"."dependencia_id" = <dep> and "componentes"."deleted_at" is null and "componentes"."id" = <comp>) and ("puntos_criticos"."activo" = true) and ((lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!')) and "puntos_criticos"."componente_id" = <comp>
  order by "nombre" asc, "puntos_criticos"."id" asc limit 25 offset 0;

-- CAT5
select count(*) as aggregate
  from "tipos_turno"
  where exists (select * from "componentes" where "tipos_turno"."componente_id" = "componentes"."id" and "componentes"."dependencia_id" = <dep> and "componentes"."deleted_at" is null and "componentes"."id" = <comp>) and ("tipos_turno"."activo" = true) and ((lower(unaccent("codigo"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!') or (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!')) and "tipos_turno"."componente_id" = <comp>;

-- CAT6
select *
  from "tipos_turno"
  where exists (select * from "componentes" where "tipos_turno"."componente_id" = "componentes"."id" and "componentes"."dependencia_id" = <dep> and "componentes"."deleted_at" is null and "componentes"."id" = <comp>) and ("tipos_turno"."activo" = true) and ((lower(unaccent("codigo"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!') or (lower(unaccent("nombre"::text collate "default")) like (select lower(string_agg(case when s.c in ('!', '%', '_', chr(92)) then s.c else replace(replace(replace(unaccent(s.c), '!', '!' || '!'), '%', '!' || '%'), '_', '!' || '_') end, '' order by s.n))
  from unnest(string_to_array('%<termino>%', null)) with ordinality as s(c, n)) escape '!')) and "tipos_turno"."componente_id" = <comp>
  order by "orden" asc, "tipos_turno"."id" asc limit 25 offset 0;
```

## Parte 2. El corte y la vuelta atrás

Pendiente: la escribe la tarea COR-05. Antes de tener esta parte no se hace ningún corte.
