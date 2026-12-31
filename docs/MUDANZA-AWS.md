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
| `<dominio>` | El dominio de Documenta, que hoy es producción. El subdominio de ensayo no se usa (José, 2026-12-30) |
| `<ip_ensayo>` | La dirección del balanceador de ensayo. La da quien administra AWS; no se escribe aquí |
| `<usuario_copia>`, `<usuario_clon>`, `<usuario_vuelta>` | Los tres usuarios de MariaDB |
| `<clave>` | La contraseña de ese usuario. La escribe José; queda solo en los secretos de AWS |
| `<base_imagen>`, `<base_ensayo>`, `<base_prod>`, `<base_prod_2>` | Las bases de PostgreSQL en RDS. `<base_imagen>` no se usa el jueves 31: es la que se propone para probar las tareas programadas después del corte, y la única que se siembra (§2.10) |
| `<bucket>`, `<bucket_pruebas>` | El bucket real y el de pruebas |
| `<usuario>`, `<carpeta_usuario>` | El usuario con el que José entra por SSH al VPS (`root`, o el propio si `root` no entra) y su carpeta personal allí (la dice `echo $HOME`) |
| `<cluster>`, `<servicio-web>`, `<servicio-programador>`, `<tarea>`, `<revision>` | El grupo de contenedores, los dos servicios, una tarea y la definición de tarea con su número, en AWS. Los tiene quien administra AWS |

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
  configuración y sin reiniciarlo. **Excepción propuesta, pendiente de José (CAL-34):** el ensayo entero del
  jueves 31, de 7:00 a. m. a 2:00 p. m., es en horario de trabajo. Las horas las puso José; no dijo que acepta la
  excepción.

Antes del ensayo con datos reales: la zona horaria de la aplicación en producción confirmada (PA-12; se lee el
miércoles 30 en la noche, §2.4) y los registros de la base resueltos (PA-54).

**PA-54, antes de cargar datos reales.** Decidido por José (2026-12-30): «apagar esos registros solo para las
cuentas de Documenta. Si RDS no lo permite, vuelvo a decidir». **No se ha comprobado que RDS lo permita.**

**Propuesta, pendiente de José:** antes de cargar, que quien administra AWS diga por escrito qué apagó y en qué
cuentas, y que lo compruebe con un error provocado con datos inventados: en los registros de la base no salen ni
el dato ni la sentencia.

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

El tramo entre la tarea y el puente **no puede ir cifrado**: la MariaDB del VPS tiene `have_ssl DISABLED` (leído
por José, 2026-12-30) y habría que cambiar su configuración. Se acepta dentro de la red privada.

### 1.5 La base de destino

- Creada como la de `cem_app1`: dueña, la cuenta de Documenta; `UTF8`, `en_US.UTF-8`, proveedor libc.
- Solo `php artisan migrate --force`. La imagen de producción no migra ni siembra al arrancar; la del
  ensayo 3 **migra al arrancar** y solo siembra con la variable que no se pone.
- Las bases de ensayo y de producción son distintas. En la de producción nadie inicia sesión ni se corre
  `avisos:version` antes de copiar (`AWS_ANUNCIAR_VERSION` sin poner): dejan una fila y la copia se niega.
- Dejar una segunda base vacía y migrada (`<base_prod_2>`) por si la primera queda con datos.
- Comprobar desde una conexión nueva que `show jit;` da `off` (orden en §1.12).

#### Encender o cambiar el servicio: tres reglas

**Ya pasó, en el ensayo 3 (2026-12-28):** se cambió la imagen y se subió el servicio de 0 a 1 en el mismo
paso. ECS encendió también una tarea de la revisión anterior, que llegó primero a la base vacía, migró y
sembró; la del ensayo 3 falló al migrar porque la base ya no estaba vacía («already exists»). No fue el código.

**Quién:** AWS. Valen para el ensayo, para el corte y **para volver a subir en una vuelta atrás**.

1. **Nunca cambiar de versión y subir de 0 en el mismo paso.** Con el servicio en 0 se cambia solo la
   revisión; se comprueba la regla 2; y en **otro paso** se sube a una tarea. **Si** ya se hizo junto: poner
   el servicio en 0 y mirar la base (abajo).
2. **Antes de subir:** el servicio tiene **un solo despliegue** y **apunta a la revisión nueva**, con 0
   corriendo y 0 pendientes. **Si no:** no se sube; se queda en 0 hasta que dé eso.
3. **Al encender desde 0, vigilar que no aparezca una segunda tarea.** **Si aparece:** detener todo (el servicio
   en 0). Vale en el ensayo, el corte y las dos vueltas. **Con el servicio ya encendido, dos tareas a la vez son
   lo normal** (decidido por José, 2026-12-28).

**Cada encendido desde 0 se anota** (CA-56), con la **hora** y el **resultado** (cuántas tareas aparecieron,
de qué revisión y si quedó estable): en cada ensayo, en el corte a las 22:30 y al volver a subir en una vuelta.

Para mirar, solo lectura. **Estas órdenes no se han probado**; las corre AWS. Su respuesta trae
identificadores de la cuenta: no se copia a informes.

```
aws ecs describe-services --cluster <cluster> --services <servicio-web> --query "services[0].{deseadas:desiredCount,corriendo:runningCount,pendientes:pendingCount,definicion:taskDefinition,despliegues:deployments[].[status,taskDefinition]}"
```

```
aws ecs list-tasks --cluster <cluster> --service-name <servicio-web>
aws ecs describe-tasks --cluster <cluster> --tasks <tarea> --query "tasks[].[taskDefinitionArn,lastStatus]"
```

**Sale:** antes de subir, un despliegue con la revisión nueva y ninguna tarea; después, **una** tarea, de la
revisión nueva. La segunda orden se repite hasta que esa tarea quede estable.

**Si hubo una segunda tarea y la base ya se tocó** (sus registros muestran que migró o sembró, o no se puede
asegurar que no): **no se sigue sobre esa base.** Se recrea (en el corte, `<base_prod_2>`) y se repite desde
el principio.

### 1.6 El clon, paso a paso

El clon vive en el mismo MariaDB del VPS, como `documenta_clon`. No se instala código en el VPS: se migra
desde AWS. Lo hace José. **El primer ensayo usa un clon y cuenta como ensayo; el segundo copia de otro
clon nuevo**, sin detener producción.

**Calendario del corte del 31 de diciembre** (plan de José, 2026-12-30): hay **un solo ensayo, el jueves 31, de
7:00 a. m. a 2:00 p. m.**, con copia real. Es el que aquí se llama «ensayo 2», y **el ensayo de la imagen queda
dentro de él**. El ensayo 1 y el ensayo en seco no tienen día (incumple CAL-01 y CAL-02 de la spec).

**El orden del jueves 31.** Son de José las 7:00 a. m. y las 2:00 p. m.; las demás horas son **propuesta,
pendiente de José** (CAL-33). Ese mediodía corre el respaldo semanal del proveedor (hora exacta sin confirmar):
**mientras corre no existe ninguna base temporal.**

| Hora | Qué |
|---|---|
| 6:00 | AWS pone web y programador en `<base_ensayo>`; José quita `AWS_SOLO_CONSTRUIR` y corre `aws.yml` sobre el mismo commit (no reconstruye); el web sube a una tarea (§2.5). **Nadie entra a la aplicación hasta que la copia esté verificada** (el ingreso escribe auditoría y `datos:copiar` se negaría): solo se pide `/up`. Antes: la zona horaria (PA-12; §2.4), los registros de la base (PA-54) y que quien administra AWS confirme `AWS_IP_PUBLICA` |
| 7:00 | La hora del respaldo del proveedor, en su panel; las cuentas de MariaDB (PA-09); el clon (pasos 2 y 3) y los usuarios (§1.2); una pasada corta de archivos (paso 4) y copiar al bucket de pruebas las fotos nuevas (paso 5) |
| 8:00 | La copia (pasos 6 a 10) y `archivos:verificar` |
| 8:45 | **Primer ingreso a la aplicación**, por `hosts` y con la copia ya verificada: CA-05, CA-06, los componentes eliminados y CA-08 (§1.10), **antes de crear datos inventados** |
| 9:15 | La rapidez en los dos motores (§1.12): la de MariaDB usa `documenta_clon` |
| 9:45 | **Primero anotar el instante, en UTC**, que pide la vuelta de los archivos (§2.3 d); **después** los datos inventados, creados **encima de la copia** (CA-14), y el recorrido entrando por `hosts`; **no se siembra nada** |
| 10:30 | Vuelta de los datos a `documenta_vuelta` y vuelta de los archivos (§2.3 c y d) |
| 11:30 | Borrar en el VPS `documenta_clon`, `documenta_vuelta` y sus usuarios (§1.11), **antes del respaldo del mediodía**. Si el panel ya lo muestra empezado, se anota |
| 12:00 | Lo del ensayo de la imagen que no siembra, sobre `<base_ensayo>`: errores sin detalle, 300 archivos, ZIP y Excel, `http` a `https` y la IP real |
| 13:00 | Web y programador en 0, borrado en AWS (§1.11), constancia e informe |
| 14:00 | Decisión de José (§2.5) |

Entre las 7:00 y las 11:30 hay una base temporal con datos reales: **no se saca snapshot** (PA-52), así que tampoco
se fusiona nada a `main`. El programador, en **0** todo el jueves.

**Si el ensayo se atrasa** (**propuesta, pendiente de José**), se suelta en este orden, con esta hora límite para
decidirlo. Cada una deja sin cumplir una de las diez comprobaciones de «salió limpio» (§2.5):

| Orden | Qué se suelta | Hora límite | Deja sin cumplir |
|---|---|---|---|
| 1 | Las cargas grandes (300 archivos, ZIP y Excel; CA-48) | 12:45 | la 7 |
| 2 | La rapidez (CA-13) | 10:30 | la 6 |
| 3 | La vuelta de archivos (CA-53) | 11:00 | la 8 |
| 4 | El lado a lado (CA-08) | 10:30 | la 4 |

José tiene que haber dicho antes si acepta cortar sin ella. No se sueltan la copia, `archivos:verificar` ni el
borrado antes del respaldo.

No está medido que todo quepa. **Si la pasada o el grueso de las fotos no quedaron hechos el miércoles** (son
propuestas, §2.4), la primera pasada y los unos 50 GB van el jueves a las 7:00 y la copia se atrasa.

**Paso 1. El momento.** Horas tranquilas, sin tareas pesadas de las otras aplicaciones y con disco libre
(la base pesa unos 132 MB; la excepción del jueves, en §1.1). El jueves 31 ninguna base temporal llega al mediodía:
se borran a las 11:30 (§1.11).

**Antes del clon: quién más lee la base (PA-09, J25-17).** **Quién:** José, en el VPS, como `root`. Solo lee:
no muestra contraseñas ni sus huellas.

```
mariadb -t <<'SQL'
SELECT 'todo el servidor' AS alcance, GRANTEE AS cuenta,
       CONCAT(IF(SUM(PRIVILEGE_TYPE = 'SELECT') > 0, 'lee', 'no lee'), ', ', COUNT(*), ' permisos') AS permisos
  FROM information_schema.USER_PRIVILEGES WHERE PRIVILEGE_TYPE <> 'USAGE' GROUP BY GRANTEE
UNION ALL SELECT 'la base', GRANTEE, GROUP_CONCAT(PRIVILEGE_TYPE)
  FROM information_schema.SCHEMA_PRIVILEGES WHERE 'repository_medellin' LIKE TABLE_SCHEMA GROUP BY GRANTEE
UNION ALL SELECT 'alguna tabla', GRANTEE, GROUP_CONCAT(DISTINCT PRIVILEGE_TYPE)
  FROM information_schema.TABLE_PRIVILEGES WHERE TABLE_SCHEMA = 'repository_medellin' GROUP BY GRANTEE
UNION ALL SELECT 'alguna columna', GRANTEE, GROUP_CONCAT(DISTINCT PRIVILEGE_TYPE)
  FROM information_schema.COLUMN_PRIVILEGES WHERE TABLE_SCHEMA = 'repository_medellin' GROUP BY GRANTEE;
SELECT User AS cuenta, Host AS desde, Role AS rol FROM mysql.roles_mapping;
SELECT User AS rol_que_lee_todo FROM mysql.user WHERE is_role = 'Y' AND Select_priv = 'Y';
SELECT 'VIEW' AS tipo, CONCAT(TABLE_SCHEMA, '.', TABLE_NAME) AS objeto, DEFINER AS con_permisos_de
  FROM information_schema.VIEWS WHERE SECURITY_TYPE = 'DEFINER'
   AND (TABLE_SCHEMA = 'repository_medellin' OR VIEW_DEFINITION LIKE '%repository_medellin%')
UNION ALL SELECT ROUTINE_TYPE, CONCAT(ROUTINE_SCHEMA, '.', ROUTINE_NAME), DEFINER
  FROM information_schema.ROUTINES WHERE SECURITY_TYPE = 'DEFINER'
   AND (ROUTINE_SCHEMA = 'repository_medellin' OR ROUTINE_DEFINITION LIKE '%repository_medellin%');
SQL
```

**Sale**, en este orden (una tabla sin filas no se imprime):

1. Cada cuenta que puede entrar a `repository_medellin` y con qué alcance. Una línea que termina en `@''` es un
   rol, menos `'PUBLIC'@''`: **quiere decir todas las cuentas del servidor**. Si sale, José lo lleva a Edwar.
2. Quién tiene cada rol (quien lo creó también sale).
3. `rol_que_lee_todo`: roles que leen todo el servidor y **no salen en la primera**. Cada cuenta que la segunda
   tabla dé con uno de ellos lee la base.
4. Vistas y procedimientos que corren con los permisos de quien los creó (`SQL SECURITY DEFINER`) y tocan la
   base: quien pueda usarlos lee a través de ellos aunque no salga arriba. **La lista de cuentas no los cubre.**
   Se esperan ninguno; si hay alguno, se trata como una cuenta que nadie reconoce.

Se espera en la primera: `root` y las cuentas propias del servidor, la de la aplicación y, si ya se crearon, las
de la mudanza (§1.2). **Toda cuenta con alcance «todo el servidor» se revisa aunque diga «no lee»**: con
`REPLICATION SLAVE`, por ejemplo, recibe cada cambio de todas las bases. Se anotan los nombres para el escrito de
PA-09; la salida no se pega en el chat ni en el repositorio.

**Si aparece una cuenta que nadie reconoce:** **no se borra ni se cambia** (puede ser de otra aplicación del
servidor). Se anota su nombre y su alcance y José lo lleva a Edwar. El ensayo sigue; **el corte no se decide**
hasta saber de quién es: si de verdad lee la base, entra a la spec (PA-09).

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
esté en el bucket. Ver [ARCHIVOS-S3.md](ARCHIVOS-S3.md). Antes del corte no se pone la línea de cron.

**Paso 5. Fotos al bucket de pruebas.** A orden de José y con el cambio revisado antes, quien administra
AWS copia los archivos de `<bucket>` a `<bucket_pruebas>` (unos 50 GB).

**Paso 6. Acceso.** Crear `<usuario_clon>` (§1.2), pedir el puente y abrir el túnel (§1.4).

**Paso 7. Destino.** `<base_ensayo>` vacía y migrada (§1.5), con `COPIA_DB_DATABASE=documenta_clon`. Cada
ensayo usa una base **recién creada**: con datos de un ensayo anterior, la copia se niega. El servicio del
ensayo se enciende con las tres reglas de §1.5: la imagen del ensayo 3 migra al arrancar. Creada la base,
se mira la zona horaria de la tarea y se migra (si el jueves 31 ya la migró el flujo, el `migrate` no hace nada):

```
php artisan config:show app.timezone
php artisan migrate --force
```

**Sale:** `America/Bogota`, lo mismo que en el VPS (§2.4). **Si no:** no se copia.

**Paso 8. Migraciones pendientes del clon** (§1.7). Anotar el número esperado **antes** de mirar.

```
php artisan config:show database.connections.copia.database
php artisan migrate:status --database=copia
php artisan migrate:status
```

**La primera orden tiene que decir `documenta_clon`.** Sin `COPIA_DB_DATABASE`, la conexión `copia` usa una
base con el nombre por defecto (`laravel`): si dice otra cosa, se corrige la variable y se abre una tarea
nueva. Vale para toda orden con `--database=copia`.

La segunda orden mira el clon: las pendientes son las líneas que dicen «Pending». La segunda mira el
destino, que no puede tener ninguna.

**Paso 9. Migrar el clon.** Solo si el paso 8 dio lo esperado. Las dos migraciones propias de PostgreSQL
no hacen nada en MariaDB, pero quedan anotadas, que es lo que pide la copia. Sin pendientes, no hace nada.

```
php artisan config:show database.connections.copia.database
php artisan migrate --database=copia --force
```

**Sale:** primero `documenta_clon`. Si no, la segunda orden no se corre.

**Paso 10. Copiar** (§1.8). En el ensayo 2, antes de copiar, crear el usuario de solo lectura y cambiar en
la tarea `COPIA_DB_USERNAME` y su secreto.

**Paso 11. Verificar** (§1.10) y medir la rapidez (§1.12).

**Paso 12. Borrar y dejar constancia** (§1.11), a las 48 horas como mucho; el jueves 31, ese mismo día.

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

En el corte se corre al cerrar (con el VPS ya en mantenimiento), al abrir, a la semana y al cerrar la vuelta
atrás, y se comparan las salidas: tienen que ser iguales. Solo lee. Se guarda la consulta en un archivo:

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

Y se corre contra la base real, guardando cada salida en su archivo. `<momento>` es `cierre`, `apertura`,
`semana` o `final`:

```
umask 077
set -o noclobber
mariadb -t repository_medellin < /root/conteos.sql > /root/conteos-<momento>.txt
test -s /root/conteos-<momento>.txt; echo $?
set +o noclobber
```

Con `noclobber`, repetir la orden sobre un archivo que ya existe falla («cannot overwrite existing file») y
no lo toca. **Si sale «cannot overwrite existing file», no se corrió nada, aunque después salga `0`:** ese
`0` es del archivo de antes. El `echo` **tiene que dar 0**: el archivo no está vacío. Si da 1, la consulta falló; se quita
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
CA-14 son de los ensayos.** **CA-06 se comprueba en los ensayos y también después del corte**, con
direcciones tomadas de producción. **En la base del corte no se crea ningún dato inventado**: ni casos ni
marcas «de prueba». En el corte, CA-05 tiene además una comprobación propia: dos horas a ojo (§2.5 y
23:25), decidido por José, 2026-12-28.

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

**El celular y el QR no se prueban en el ensayo** (José, 2026-12-30): no se usa el subdominio de ensayo y el
celular no tiene ese `hosts`. **En el ensayo no se escanea ningún QR, ni impreso ni creado allí:** abre
producción, donde el enlace existe (el clon lleva su llave) y puede quedar una marcación real. **El celular con
QR se prueba en la noche del corte**, a las 23:50 y con el DNS ya cambiado (§2.6). CA-52 pide probarlo antes del
corte (CAL-42): si allí falla, el VPS ya está cerrado.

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
- [ ] Un QR impreso de los de la calle y un enlace de carga vigente, **solo después del corte**: en el ensayo
  no se escanea ninguno.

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

**Los componentes eliminados, en la copia:** la cuenta tiene que dar el mismo número en `documenta_clon` y en
`<base_ensayo>`. La columna llega con las migraciones de esta noche: puede ser 0 en las dos, y se anota.

En el VPS, sobre el clon:

```
mariadb -N -e "SELECT COUNT(*) FROM componentes WHERE deleted_at IS NOT NULL" documenta_clon
```

En una tarea suelta de AWS, sobre `<base_ensayo>`:

```
php artisan tinker --execute='echo DB::selectOne("SELECT COUNT(*) AS n FROM componentes WHERE deleted_at IS NOT NULL")->n, PHP_EOL;'
```

**Comprobación pendiente:** CA-13 pide además que los componentes eliminados sigan eliminados. La cuenta de arriba
solo prueba la copia; verlo en pantalla no está en este guion. Quién lo hace lo decide José (**PA-56**), y **tiene
que estar resuelta antes del corte**.

**CA-14, el primer registro nuevo** (solo ensayos; a mano, **después** de la verificación de la copia): se guarda sin
error y con un número mayor que todos los copiados.

- [ ] Documento y versión.
- [ ] Marcación y novedad.
- [ ] Caso de derivación y caso de Seguridad CCTV.
- [ ] Supervisión.
- [ ] Ficha de Usuarios HC y estadía.
- [ ] Auditoría y aviso.

### 1.11 Borrado y constancia

Al terminar cada ensayo, a las 48 horas como mucho. **El del jueves 31 se borra todo ese día** (José,
2026-12-30), antes de cualquier snapshot, en dos tiempos: **11:30 en el VPS**, antes del respaldo semanal del
proveedor, con las bases temporales que existan y sus usuarios; **13:00 en AWS**. La rapidez en MariaDB (§1.12)
usa `documenta_clon`: se mide **antes** de las 11:30.

**Cómo queda AWS el jueves** (quien administra AWS), en este orden:

1. **El web y el programador, en 0.** El programador está en 0 todo el jueves.
2. Después se borra `<base_ensayo>`.
3. La última revisión registrada apunta a una base que ya no existe: **AWS la cambia antes de otra corrida de
   `aws.yml`** (también si es esa noche, por una alta nueva). Si no, falla en `migrate`.

**Después de una vuelta atrás de verdad (§2.8), `documenta_vuelta` es producción: esto ya no se corre.**
Antes de borrarla se comprueba, como en §2.3 d, que el VPS no la esté usando.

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
| Respaldos automáticos de RDS | Duran **14 días** (dato del 2026-12-28): una base borrada sigue en ellos hasta 14 días. Se anota hasta qué fecha |
| Copia manual de RDS | Hay 1, que **no vence sola**. Se anota su fecha y si tiene la base borrada. La instancia se comparte con PQRSD: **no se borra sin que lo decida quien administra AWS** |
| Respaldo semanal del proveedor del VPS (jueves al mediodía) | Si alguna base temporal existía un jueves al mediodía: queda allí, en Estados Unidos, unas dos semanas |
| Snapshots manuales del VPS | Si se sacó alguno con una base temporal con datos reales creada |

El respaldo semanal es del servidor completo y **no sirve como vuelta atrás**. **No se saca snapshot mientras
exista una base temporal con datos reales; se borran antes** (PA-52; decidido por José, 2026-12-29). El jueves 31
las bases del VPS se crean a las 7:00 y se borran a las 11:30 (CAL-39).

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

Todas las horas son de **Colombia**. El VPS está en UTC: la hora de Colombia más 5.

| Marcador | Qué es |
|---|---|
| `<ruta>` | La carpeta de Documenta en el VPS, la que tiene `artisan` |
| `<ruta_pruebas>` | La misma carpeta en el **servidor de pruebas** |
| `<servidor>` | El VPS de producción, como lo llama José al conectarse |
| `<ip_aws>`, `<ip_vps>` | La dirección del balanceador de producción y la del VPS. No se escriben aquí |
| `<palabra>` | La palabra para entrar con el sitio en mantenimiento. La pone José esa noche; no se guarda |
| `<usuario_app>`, `<origen_app>` | El usuario de MariaDB de la aplicación del VPS y el origen con que se creó |
| `<fecha>` | La fecha de esa noche, así: `2026-12-30` |
| `<commit>` | El commit revisado que se publica |

En cada paso: **quién**, la orden, **sale** (lo que debe verse) y **si no**. Si sale otra cosa que no está
prevista, no se sigue. «AWS» es quien administra AWS, a orden de José. Las órdenes `php artisan` de AWS son
**tareas sueltas** con la imagen de producción ([DESPLIEGUE-AWS.md](DESPLIEGUE-AWS.md) §1): se escriben
sin `entrypoint.sh` y el resultado se lee en los registros de AWS.

### 2.1 Lo que tiene que estar resuelto antes de fijar la fecha

La fecha es el **jueves 31 de diciembre desde las 22:15**, si el ensayo de ese día sale limpio; si no, el
**viernes 1 de enero** a las mismas horas (decisión de José, 2026-12-30). Lo que ese plan incumple está en la spec
(CAL-22 y CAL-38 a CAL-43). José comunica que les dieron libertad total para la mudanza, incluido lo que esperaba a
Edwar (no está en `fuentes/`). Lo que él no nombró sigue como estaba.

| Qué | Quién |
|---|---|
| **PA-26**: si el corte y abrir producción pueden ir sin el concepto jurídico. Sin respuesta no hay fecha | Edwar (lo lleva José) |
| **PA-12**: zona horaria de la aplicación (**el miércoles 30 en la noche**, antes del ensayo de las 7:00; §2.4) y pico de conexiones (antes de decidir). **Propuesta, pendiente de José:** el pico **se vuelve a leer el jueves 31 a las 2:00 p. m.** MariaDB se reinició la noche del 29 y el contador empieza de cero con cada reinicio (leído por José, 2026-12-30). Se anota con desde cuándo cuenta: `SHOW GLOBAL STATUS LIKE 'Max_used_connections'` y `SHOW GLOBAL STATUS LIKE 'Uptime'` (segundos encendida); solo leen | José y Edwar |
| **PA-09** y CA-26: quién más lee la base de Documenta, escrito (las cuentas se listan con la orden de §1.6) | José y Edwar |
| **PA-51**, resuelta (José, 2026-12-30): cuenta de AWS a nombre de «Comite de Estudios Medicos»; presupuesto compartido de US$750 al mes | José |
| **CA-49**: ninguna vulnerabilidad alta o crítica sin atender o sin aceptar por escrito (Inspector; las altas las acepta José, con razón y fecha; las críticas, además Edwar). José firma 27 líneas (2026-12-30): las dos críticas de `perl` y 25 altas (`perl` 1, `krb5` 11, `sqlite3` 6, `openssl` 4, `glibc` 3). **Las dos críticas de `perl` (CVE-2026-151128 y CVE-2026-151129) siguen sin aceptar:** falta la línea de Edwar de cada una, que espera su respuesta escrita. **Sin ellas en `main`, el flujo sale en rojo y se detiene antes de migrar.** El ensayo 3 dio 0 críticas y 20 altas, de Debian y sin arreglo publicado (2026-12-28); la imagen de producción también trae `krb5` y `sqlite3`, así que se espera que el flujo se detenga hasta que se acepten, una línea cada una en `docker/produccion/vulnerabilidades-aceptadas.txt`, **ya en `main`** antes del flujo del día anterior. La aceptación va **en su propia rama** (José, 2026-12-30): en `main` el **miércoles 30**, y esa noche el flujo se corre sobre `main` (ya no se publica `ensayo/aws-4`). **Sin esto no se abre** | José (y Edwar) |
| **PA-37**, la decidió José (2026-12-30): Documenta gasta unos US$138 al mes, con balanceador propio; conexiones, 100 en producción y 60 en ensayo. **Falta decir:** la alerta de gasto, las ventanas de mantenimiento y cómo restaurar sin tocar a PQRSD | José |
| **PA-54**: los registros de la base en RDS. Decidido por José (2026-12-30): apagarlos solo para las cuentas de Documenta. Falta comprobar que RDS lo permita (§1.1) | José, con AWS |
| **PA-50**, resuelta (José, 2026-12-29): identidad temporal de solo lectura sobre el bucket de pruebas, el jueves 31 a las 10:30 (§2.3 d), con José presente | José y AWS |
| **PA-43**: José acepta, para estos días, la pasada como `root` (2026-12-30). Instala la copia del guion el jueves 31 y la corre a mano ese día y en la ventana; **sin cron antes del corte**. Propuesta, pendiente de José: instalarla y correr la primera el miércoles 30 en la noche (§2.4). El 30 a las 8:05 a. m. no había pasada instalada, ni marca, ni bases temporales (leído por José) | José |
| **P4-17** (José, 2026-12-30): dos tareas web de 1 vCPU y 8 GB; **se abre con una**. **Pregunta:** cuándo se enciende la segunda | José y AWS |
| **PA-52** y **PA-53**, resueltas (José, 2026-12-29): no se saca snapshot mientras exista una base temporal con datos reales, se borran antes; el `down` y `up` del miércoles 30 lleva snapshot (§2.4) | José |
| Desde qué ensayo cuenta la semana de CA-24 (el plan propone el primer ensayo real) | José |
| **PA-56**: quién comprueba antes del corte que los componentes eliminados siguen eliminados después de la copia (CA-13, §1.10) y lo demás que CA-27 pide sobre componentes. CA-27 está parcial. **Condición para fijar la fecha del corte** | José |
| **PA-55**: qué se hace la noche del corte con una alta nueva de la aplicación sin arreglo, o del sistema base con arreglo. **Mientras esté abierta, si esa noche sale una alta nueva de ese tipo, no se abre** | José |
| **Tipo de `documentos.uuid` en producción**, resuelto: `char(36)`, así que la vuelta se crea con `mysql` (§2.2; leído por José, 2026-12-30, 8:05 a. m.) | José |
| **PA-57**: qué quiere decir «salió limpio» el jueves a las 2:00 p. m. | José |
| Tiempo de vida actual del registro DNS de `<dominio>` | José |
| La enmienda de la constitución (PostgreSQL, Docker en AWS): sin escrito de Edwar. El corte depende de ella | Edwar |
| `main` desbloqueado (DOC-35 y DOC-37) y la base real ya migrada | Edwar y José |
| El ensayo del jueves hecho, con las cifras de §1.10 y §1.12. Es uno solo (incumple CAL-02) y el celular con QR (CA-52) queda para la noche del corte (CAL-42; José, 2026-12-30) | José y AWS |
| Las dos vueltas atrás ensayadas (§2.3) y CA-27 escrito | José y AWS |
| RDS sin puerta a internet y con la conexión cifrada (CA-25); alarmas de producción creadas (CA-29) | AWS |

### 2.2 La conexión de la vuelta: se comprueba en producción

`migrate --database=copia` crea las columnas de identificador según la conexión: con
`COPIA_DB_CONNECTION=mariadb`, del tipo `uuid`; con `mysql`, `char(36)`. **La vuelta tiene que dejar el mismo
tipo que producción.** Se mira en la base real; solo lee.

**Quién:** José, en el VPS. **Antes del primer ensayo de la vuelta.**

```
mariadb -e "SHOW COLUMNS FROM documentos LIKE 'uuid'" repository_medellin
```

| La columna `Type` dice | En la vuelta se pone |
|---|---|
| `char(36)` | `COPIA_DB_CONNECTION=mysql` |
| `uuid` | `COPIA_DB_CONNECTION=mariadb` |
| Otra cosa, o no sale ninguna fila | Parar: no hay caso previsto |

**En producción es `char(36)`** (leído por José, 2026-12-30, 8:05 a. m.). Para crear `documenta_vuelta` va
**`COPIA_DB_CONNECTION=mysql`**.

Esto es solo para **crear `documenta_vuelta`**. La variable del mismo nombre con la que la copia **lee el origen** no cambia: sigue en
`mariadb` (§1.3 y §2.6).

### 2.3 Ensayos de la vuelta atrás

Van antes del corte. Son cuatro y cada uno tiene su noche o su rato.

**Corte del 31 de diciembre:** a), el **miércoles 30** en la noche; c) y d), el **jueves 31 a las 10:30**, dentro del
ensayo; b), sin día.

#### a) Vuelta de antes de abrir: `down` y `up` en producción

**Quién:** José, en el VPS, de noche (CA-19): el **miércoles 30, después de comprobar el despliegue a `main`**,
con **el mismo snapshot de esa noche** (§2.4) y sin bases temporales (PA-53, José, 2026-12-29). **Si el
despliegue del miércoles falla,** esa noche no se hace y **no queda noche de reserva**, porque el jueves es la
del corte (CAL-40): decide José. Sin él, la vuelta de antes de abrir queda sin ensayar (CA-19).
**No se corre `bin/deploy.sh` y no se pone la marca.**

Antes del `down`, que no haya un despliegue en curso (al terminar reabriría el sitio): en GitHub, ningún
«Desplegar» corriendo ni en cola, y en el VPS no sale nada con:

```
pgrep -af bin/deploy.sh
```

**Si** hay uno: esperar a que termine.

```
cd <ruta>
sudo -u www-data php artisan down
```

**Sale:** «Application is now in maintenance mode». El sitio muestra la página de mantenimiento.

Un minuto después:

```
sudo -u www-data php artisan up
```

**Sale:** «Application is now live». Entrar y abrir un documento. **Si no:** repetir el `up`; si el sitio
sigue caído, es un incidente: se atiende antes de seguir con la mudanza.

#### b) La marca que detiene el despliegue, solo en el servidor de pruebas

**Nunca en producción.** En producción, `bin/deploy.sh` sin la marca es un despliegue completo, con
`migrate`. La marca es el archivo `/etc/documenta/no-desplegar`.

**Quién:** José, como `root`, en el **servidor de pruebas**, con la comprobación de la marca ya en `develop`.

```
hostname
cd <ruta_pruebas> && grep -c no-desplegar bin/deploy.sh
```

**Sale:** el nombre del servidor de pruebas, **no el de producción** (José conoce los dos), y un número mayor
que 0. **Si** el nombre es el de producción: parar y salir. **Si no** (0, o `cd` falla): parar; o el código no trae la marca o no es el
servidor de pruebas.

Antes de poner la marca, que no haya un despliegue en curso en pruebas (la marca solo se mira al arrancar):
en GitHub, ningún «Desplegar» de `develop` corriendo ni en cola, y en ese servidor no sale nada con:

```
pgrep -af bin/deploy.sh
```

**Si** hay uno: esperar a que termine.

```
install -d -m 755 /etc/documenta
touch /etc/documenta/no-desplegar
```

```
cd <ruta_pruebas> && bash bin/deploy.sh; echo $?
```

**Sale:** «ERROR: despliegue detenido.» y después `1`. Un `1` sin ese mensaje no vale. **Si no** se detiene,
corre un despliegue de pruebas: se quita la marca y se reporta.

Quitar la marca, siempre:

```
rm /etc/documenta/no-desplegar
ls /etc/documenta/no-desplegar
```

**Sale:** «No such file or directory». Si queda puesta, ningún despliegue de `develop` funciona.

#### c) Vuelta de los datos, contra `documenta_vuelta`

**Quién:** José y AWS, en un ensayo con los datos ya copiados a `<base_ensayo>`. Se siguen los pasos 2 a 4
de §2.8, con `<base_ensayo>` como base de la aplicación. Termina en **«Todo coincide»**; no hace falta una
segunda instalación y producción no se toca.

#### d) Vuelta de los archivos, contra el bucket de pruebas (PA-50)

**El jueves 31 a las 10:30** (PA-50; José acepta la identidad temporal de solo lectura, 2026-12-29). Incluye c): los
inventados se crean antes de copiar.

1. Terminada la copia de fotos al bucket de pruebas (la última, si hubo dos), anotar el **instante, en UTC**. El
   jueves se anota a las 9:45, **antes** de crear el primer dato inventado (§1.6).
2. En la aplicación del ensayo, crear unos documentos y fotos **inventados**.
3. Correr c).
4. AWS crea ese día, **con José presente**, una identidad temporal de solo lectura sobre `<bucket_pruebas>`. La
   llave va **directo al VPS**: se teclea en la consola de «Correrlo», **nunca por el chat ni por correo**, y no
   se escribe en ningún archivo.
5. José crea las carpetas de abajo, copia `bin/bajar-archivos-s3.sh` desde su equipo a
   `/opt/documenta-vuelta/`, saca la lista y corre el guion como en el paso 6 de §2.8. El destino es
   `/opt/documenta-vuelta/archivos`, **nunca la carpeta del sitio**.

```
install -d -o root -g www-data -m 750 /opt/documenta-vuelta
install -d -o www-data -g www-data -m 700 /opt/documenta-vuelta/archivos
```

En «Correrlo», la línea del bucket es esta y no la de ese documento. El `echo` **tiene que decir el bucket de
pruebas**; si no, no se corre el guion:

```
export AWS_BUCKET=<bucket_pruebas> AWS_DEFAULT_REGION=us-east-2
echo "$AWS_BUCKET"
```

**Antes de correr el guion**, en esa misma consola, comprobar quién es la identidad, que solo lee y que solo lee
ese bucket (**no se han probado** contra AWS). `<clave_de_un_archivo_real>` es la ruta, desde `private/`, de un
archivo del VPS que AWS confirme que ya está en `<bucket>`; no se anota.

```
aws sts get-caller-identity
aws s3 ls "s3://$AWS_BUCKET/documentos/"
echo prueba | aws s3 cp - "s3://$AWS_BUCKET/documentos/comprobar-solo-lectura"
aws s3 rm "s3://$AWS_BUCKET/documentos/comprobar-solo-lectura"
aws s3 ls s3://<bucket>/documentos/
aws s3api get-object --bucket <bucket> --key <clave_de_un_archivo_real> /dev/null
```

| Orden | Bien | Mal |
|---|---|---|
| `get-caller-identity` | La identidad temporal que AWS acaba de crear (la respuesta no se copia) | La de subida del VPS u otra |
| `ls` del bucket de pruebas | Lista | Error: no puede leer |
| `cp` (escribir) | Sale un error con «AccessDenied» | No sale ningún error: puede escribir |
| `rm` (borrar) | «AccessDenied» | «delete:»: puede borrar |
| `ls` de `<bucket>` | «AccessDenied» | Lista: ve el bucket real |
| `get-object` de `<bucket>` | «AccessDenied» | Devuelve los datos del objeto: lee el bucket real |

**Si no:** no se corre el guion; AWS corrige la identidad (y borra `documentos/comprobar-solo-lectura` si llegó a
escribirse). **La identidad y la llave se borran hoy, salga como salga.**

Después se corre el guion. **Sale:** «fin: bien», y los archivos en S3 desde el instante son tantos como los de
la lista: los inventados. **Si no:** el guion dice cuál falta; revisar primero el instante. **La identidad y la
llave se borran hoy, salga como salga.**

**Al terminar, el mismo día.** El `exit` del bloque de «Correrlo» se deja para aquí. AWS **borra la identidad** y
José, en la misma consola, pega **solo esta orden**:

```
aws s3 ls "s3://$AWS_BUCKET/documentos/"
```

**Sale:** «InvalidAccessKeyId» o «AccessDenied». **Si lista,** la identidad sigue viva: no se cierra el paso.
Cualquier otro mensaje no prueba nada («Unable to locate credentials» es que esa consola ya no tiene la llave):
entonces AWS confirma desde su consola que borró la identidad, y la constancia lo dice. Con una de las dos
salidas o con esa confirmación, aparte:

```
exit
```

La llave solo estaba en esa consola y se va con el `exit`. Como `root`, que no quedó escrita:

```
ls ~www-data/.aws
```

**Sale:** «No such file or directory». **Si** hay un archivo con la llave, José lo borra. Después borra la
carpeta, y la base como se dice abajo.

```
rm -rf /opt/documenta-vuelta
```

**La constancia anota** (con la de §1.11): el día; quién creó la identidad y quién la borró, y a qué hora; que
leyó `<bucket_pruebas>` sin poder escribir ni borrar, y no pudo listar ni leer `<bucket>`; que borrada ya no listaba
(o que AWS confirmó el borrado desde su consola), y que la llave no quedó en el VPS. **La llave no se anota.**

**Cuidado: después de una vuelta de verdad, `documenta_vuelta` es producción.** Antes del `DROP`, comprobar
qué base usa el VPS:

```
cd <ruta>
sudo -u www-data php artisan db:show
```

**Sale:** en «Database», `repository_medellin`. **Si dice `documenta_vuelta`, o no se ve claro, no se borra.**
Solo entonces:

```sql
DROP DATABASE IF EXISTS documenta_vuelta;
```

### 2.4 La noche del paso a `main` (miércoles 30)

**Quién:** José. En este orden. Nunca se muestra el `.env`.

**1. Las dos condiciones de F-16** ([respuesta de Edwar](../documentacion/fuentes/2026-12-28-respuesta-edwar-doc35-doc37.md)):
DOC-35, con sus llaves en el `.env` de producción, y DOC-37. Sin las dos no se fusiona.

**2. Lo que `develop` debe traer: la aceptación de las altas (CA-49), ninguna migración de más y la versión.** En
el equipo de José, solo lee. Antes, los tres PR de hoy fusionados en `develop`, **en este orden** (José,
2026-12-30): 1) `feature/doc39-decisiones-del-30`, con este guion, que así llega a `main` y mañana se lee desde
allí; 2) los documentos de DOC-35 y DOC-37, de Brandon; 3) de último, el PR de
`feature/doc39-vulnerabilidades-aceptadas`, con la firma de José, fusionado en `develop` («tiene que estar en main
esta noche»), que trae también la sección del `CHANGELOG` y un arreglo del `Dockerfile`. **Se ve en el servidor de
pruebas antes de seguir.** El título del `CHANGELOG` se escribe en el último PR, con el número calculado cuando los
dos primeros ya están fusionados. Aquí se comprueba **con los tres ya en `develop`** (la tercera y la quinta orden).
La última orden va en Git Bash.

```
git fetch origin
git diff --name-only origin/main...origin/develop -- database/migrations
git rev-list --count --merges origin/main origin/develop --not v2.0
git show origin/develop:docker/produccion/vulnerabilidades-aceptadas.txt
git show origin/develop:CHANGELOG.md | grep -E -A3 "^##[[:space:]]+v2\.$(($(git rev-list --count --merges origin/main origin/develop --not v2.0)+1))([[:space:]]|\$)"
```

**Sale:** de la segunda, cuatro archivos, `2026_12_07_000001`, `2026_12_16_000001`, `2026_12_26_000001` y `2026_12_26_000002`.
**Si sale alguno más,** lo de «las cuatro» de abajo ya no vale: **no se fusiona todavía** y decide José.
De la tercera, un número: la versión será `v2.` y **ese número más 1** (el 30 daba 34; cada PR que entre antes
suma uno).
De la cuarta, las 27 líneas que firma José (2 críticas de `perl` y 25 altas), **sin `#` delante** (las que empiezan
por `#` son la explicación). Si Edwar ya respondió por escrito, salen además sus 2 líneas: 29.
**Si no están,** no se detiene el paso a `main`; pero el flujo de AWS de esta noche se detiene, y la línea necesita
otra fusión a `main` con su propio snapshot. Decide José si espera.
**Además, si no salen las 2 líneas de Edwar, las dos críticas de `perl` (CVE-2026-151128 y CVE-2026-151129) siguen
sin aceptar:** a la línea de José le falta la de Edwar, que espera su respuesta escrita. Sin ellas en `main`, el flujo sale en rojo y **no
despliega**: AWS puede registrar las revisiones a mano y con eso se ensaya (§2.5), pero **no se abre
producción**. El paso a `main` del VPS sí puede salir.
De la quinta, el título `## v2.N`, con el número de la versión, y sus viñetas debajo: es lo que sale por la
campana (José, 2026-12-30: esta noche sí se anuncia). **Si no sale nada, no se fusiona** hasta corregir el título en
`develop`: sin título exacto no hay aviso y tampoco error. Esa corrección es otro PR y **suma uno** al número: el
título nuevo lleva ya ese uno más. Después se repiten las órdenes.

**3. Que no quede ninguna base temporal.** En el VPS, como `root`:

```
mariadb -e "SHOW DATABASES LIKE 'documenta%'"
```

**Sale:** nada. **Si sale** `documenta_clon`, `documenta_vuelta` o `documenta_inventada`: se borra antes
(§1.11). **Si sale otra:** mirar de qué es antes de seguir.
El 30 a las 8:05 a. m. no había ninguna (leído por José). **Se mira igual esta noche.**

**La zona horaria de la aplicación (PA-12), sin falta antes de las 7:00 a. m. del jueves.** En el VPS. Solo lee y
no muestra el `.env`:

```
cd <ruta>
sudo -u www-data php artisan config:show app.timezone
```

**Sale:** una línea `app.timezone` con `America/Bogota`. Se anota, y **la tarea de AWS lleva ese mismo valor en
`APP_TIMEZONE`** (la imagen pone `America/Bogota` si falta; se comprueba en AWS con la misma orden, §1.6 y 22:45).

**Si sale `UTC`** (es lo que queda si el VPS no tiene la variable) **u otro valor: no se copia; decide José**, y esta
noche no se cambia nada en el VPS. Lo que pasaría, leído en el código: `datos:copiar` pasa cada hora **tal como está
escrita**, sin convertirla, y en PostgreSQL las columnas no llevan zona; las escribió la aplicación en su zona
(salvo ingreso y salida de las estadías, que van siempre en hora de Bogotá). Con AWS en `America/Bogota`, lo viejo
se vería como en el VPS pero quedaría cinco horas adelante de lo nuevo, y las pantallas que convierten de zona
(cierres) darían otra hora. Con AWS en `UTC`, todo se vería como en el VPS, pero lo guardado después no quedaría en
hora de Bogotá. **Ninguna de las dos cumple CA-05 entero.**

**4. Antes de fusionar,** en el panel del proveedor, sacar **a mano un snapshot del VPS** y **comprobar que
aparece en la lista**. Sin verlo, no se fusiona. **No se saca mientras exista una base temporal con datos
reales; se borran antes** (PA-52).

**5. Que no haya un respaldo corriendo** (José, 2026-12-29). Un respaldo que tenga tomada la tabla `users` deja
la migración esperando con el sitio cerrado, y por defecto MariaDB espera **24 horas** (medido en local). Solo
mira:

```
pgrep -l 'mysqldump|mariadb-dump|mariadb-backup|mariabackup'
```

**Sale:** nada. **Si** sale un proceso: esperar a que termine antes de fusionar.

**6.** Fusionar `develop` a `main` y **comprobar el despliegue**, sin darlo por bueno antes de **mirar el registro
de «Desplegar»** en GitHub (José, 2026-12-29). Esa noche corren cuatro migraciones, en un mismo lote (en local,
0,13 s): `2026_12_07_000001`, `2026_12_16_000001`, `2026_12_26_000001` y `2026_12_26_000002`.

**Sale:** «Desplegar» en verde, el registro termina en «==> Despliegue completado», las cuatro migraciones en
«DONE» y el sitio abre. Si falta una de las cuatro cosas, no se pasa al paso 7. El menú muestra la versión del
paso 2, **sin `-beta`**. **No será v2.8**, aunque el servidor de pruebas lo diga.
**Si muestra otro número o sale con `-beta`:** no es motivo para cerrar el sitio. Se anota y se reporta, y no se
empieza el corte sin aclararlo (§2.5).

**El aviso de versión:** en el registro, bajo «==> Aviso de versión», sale «Aviso de v2.N enviado a … personas.».
**Si dice «Nada que anunciar para v2.N.»** o sale un error, en ese despliegue no se envió. Sale también si ya se había
enviado (al repetir el despliegue): **mirar la campana antes de avisar a mano**, para no repetirlo. El despliegue
sigue en verde. **No es motivo para cerrar el sitio:** se anota y se reporta.

**Si el despliegue falla,** el sitio puede quedar **abierto a medias**: `bin/deploy.sh` hace `php artisan up` al
salir aunque hayan fallado `composer` o `migrate`. **Primero cerrar, después mirar.**

**a)** En «Desplegar», ver solo **en qué paso** falló. **Si fue antes de «Traer el codigo nuevo»,** en el servidor
no cambió nada: **no se cierra** y aquí termina.

**b) Cerrar ya** si falló en «Traer el codigo nuevo», «Subir los assets compilados», «Ejecutar el despliegue» o
«Verificar que el sitio responde». También si salió en verde pero alguna de las cuatro no sale «Ran» o el sitio
no abre.

```
cd <ruta>
sudo -u www-data php artisan down
```

**Sale:** «Application is now in maintenance mode». **Si no:** con las dependencias a medias `artisan` no corre
(carga `vendor/autoload.php` primero). No hay otra forma segura escrita de cerrar: **decide José**.

**c)** Con el sitio cerrado, leer el resto del registro y mirar las migraciones:

```
cd <ruta>
sudo -u www-data php artisan migrate:status
```

**No volver a correr «Desplegar»** sin que José lo decida: al salir hace `up` aunque falle y reabre el sitio. Con
una migración a medias, además, vuelve a fallar.

**A medias:** una migración puede salir «Pending» y haber dejado ya una columna creada. `migrate:rollback` no la
quita, y volver a migrar falla con «Duplicate column name».

**Decide José** qué se hace. `migrate:rollback` deshace **el último lote registrado**, sea cual sea:

- Con las cuatro en «Pending», **nunca**: desharía un lote **anterior** de producción.
- Solo si alguna de las cuatro salió «Ran», y si el número de lote más alto de `migrate:status` (entre
  corchetes) lo tienen ellas y ninguna otra.
- Se **pierden** las marcas de cambio de contraseña y quién creó o eliminó cada componente.
- Deshace la base, no el código: **el sitio sigue cerrado** hasta que el código y la base correspondan.

**7.** **Solo con el despliegue bien:** el `down` y `up` de §2.3 a), con ese mismo snapshot (PA-53). **Si el
despliegue falla,** esa noche no se hace y **no queda noche de reserva** (CAL-40): decide José (§2.3 a).

**8. Las variables del repositorio en GitHub** (Settings, Secrets and variables, Actions, Variables;
[DESPLIEGUE-AWS.md](DESPLIEGUE-AWS.md) §3). Los valores los da quien administra AWS y no se anotan aquí.

- Las **diez obligatorias**, que hacen falta aunque solo se construya: `AWS_ROL`, `AWS_REGION`, `AWS_REGISTRO`,
  `AWS_CLUSTER`, `AWS_SERVICIO_WEB`, `AWS_SERVICIO_PROGRAMADOR`, `AWS_CONTENEDOR`, `AWS_SUBREDES`,
  `AWS_GRUPO_SEGURIDAD` y `AWS_GRUPO_DESTINO`.
- `AWS_SOLO_CONSTRUIR` = `si`, **sin tilde** (con «sí» o `true` el flujo se detiene al empezar).
- **Sin poner:** `AWS_ANUNCIAR_VERSION` y `AWS_URL_PUBLICA`.
- `AWS_RUNNER`: solo si el plan de GitHub no da el runner ARM; entonces `ubuntu-latest`, y tarda bastante más.
- `AWS_IP_PUBLICA`: hoy no se usa (no corre ninguna tarea suelta).

**Antes,** quien administra AWS confirma que el rol del flujo **acepta `main`** y que existe el repositorio de
imágenes.

**9. `aws.yml` a mano sobre `main`** (GitHub, Actions, «Desplegar en AWS», «Run workflow»). **Construye la imagen,
la sube y la revisa.** No registra definiciones, no migra y no toca los servicios. **Es la imagen del corte.**

| Qué sale | Qué quiere decir |
|---|---|
| **Verde**, con los pasos desde «Renovar la sesion de AWS» saltados | La imagen está subida y todas sus altas y críticas están aceptadas |
| **Rojo en «Decidir sobre las vulnerabilidades»** | **La imagen ya quedó subida** (se sube antes de revisar), pero no está aceptada. **Se leen los identificadores que lista ese paso** (abajo) |
| Rojo en cualquier paso anterior a «Esperar a Inspector» | No quedó imagen subida o no se sabe: se lee el paso y se repite |
| Rojo en «Esperar a Inspector» | La imagen está subida y sin revisar: se vuelve a correr |

**Que la imagen ya esté subida** quiere decir que su etiqueta es el commit: otra corrida del mismo commit **no la
reconstruye**, pasa derecho a revisarla con el archivo de aceptación **de ese commit**. Para añadir las líneas de
Edwar hace falta otro commit en `main`: otra fusión con su snapshot y **otra imagen**. Por eso, después de esta
noche **nada más entra a `main`** (CAL-43). La versión de la imagen es la del paso 2, sin `-beta`.

**El rojo solo es el esperado** si lista exactamente `CVE-2026-151128` y `CVE-2026-151129` y lo que falta en las
dos es la firma de Edwar. **Cualquier otro identificador, o que falte José, se atiende esta noche**, que es cuando
todavía se puede sin perder «el día anterior» (CA-49). **Unos minutos después, que AWS vuelva a leer la lista de
Inspector**, salga verde o rojo: hoy creció de 22 a 25 altas en tres minutos.

**Propuestas para esta noche, pendientes de José:**

- **El aviso del mantenimiento por la campana** (CA-17 pide al menos el día anterior: es hoy; el jueves incumple,
  CAL-22). Texto: «el jueves 31 o el viernes 1, de 11:00 p. m. a 3:00 a. m.; todos vuelven a iniciar sesión y en
  ese rato nadie marca». Se confirma el jueves a las 2:00 p. m.
- **Bajar el tiempo de vida del DNS** de `<dominio>`, anotando antes el registro (§2.5).
- **Instalar la pasada de archivos y correr la primera** ([ARCHIVOS-S3.md](ARCHIVOS-S3.md)). José había dicho
  instalarla el jueves.
- **Que AWS copie el grueso de las fotos** a `<bucket_pruebas>`. Las 48 horas de la copia real empiezan ahí.

### 2.5 La semana y el día antes

**Con el corte el jueves 31** no hay «una semana antes»: la columna «Cuándo» dice la fecha más tardía en que cada
cosa todavía sirve (CAL-09). **Si el jueves a las 2:00 p. m. es «no», pasa al viernes 1** (abajo); qué se repite
entonces es PA-57.

| Cuándo | Quién | Qué | Si no |
|---|---|---|---|
| Mié 30, noche (23:47 del jue 31 menos el tiempo de vida actual) | José | **Propuesta, pendiente de José:** anotar el registro DNS actual de `<dominio>` y bajar su tiempo de vida en Hostinger | Sin el registro anotado no hay vuelta: no seguir |
| Mié 30, **hecho** | José | Certificado del VPS: vence el **20 de febrero de 2027** (leído por José, 2026-12-30). Cubre las dos semanas de vuelta (hasta el 14 o 15 de enero) | Si cambiara la fecha del certificado, renovarlo **antes** de cambiar el DNS |
| Mié 30, noche | José | Zona horaria de la aplicación en producción leída (PA-12; §2.4) | Sin ella no se copia |
| Mié 30, con el paso a `main` | José | El VPS ya tiene el `bin/deploy.sh` con la comprobación de la marca. **La marca todavía no se crea** | Sin ese código la marca no detiene nada |
| Mié 30, noche | José y AWS | Variables de GitHub y `aws.yml` solo para construir (§2.4, pasos 8 y 9): **esa es la imagen del corte** | Sin imagen subida no hay ensayo ni corte. Si solo sale en rojo por las firmas, la imagen sí está (§2.4, paso 9) |
| Mié 30, noche | José | **Propuesta, pendiente de José:** aviso por la campana («Enviar aviso»): mantenimiento el jueves 31 o el viernes 1, de 11:00 p. m. a 3:00 a. m.; **todos vuelven a iniciar sesión** y en ese rato nadie marca (CA-17) | Sin aviso no hay corte |
| Jue 31, antes de las 6:00 | AWS | Certificado de `<dominio>` en el balanceador; `<base_ensayo>` creada; la `APP_KEY` de producción y los `COPIA_DB_*` en los secretos del ensayo; identidad de subida del VPS ampliada a `usuarios-hc/*` y `cierres/*`; quitar del rol de despliegue la rama de ensayo; disponible jueves y viernes | No se ensaya |
| Jue 31, 6:00 | AWS y José | **Propuesta, pendiente de José:** web y programador en `<base_ensayo>`, quitar `AWS_SOLO_CONSTRUIR`, correr `aws.yml` sobre el mismo commit y subir el web a una tarea (abajo) | AWS registra las revisiones a mano. Si la imagen salió verde anoche y José no quiere la segunda corrida, el corte sigue siendo posible: lo que impide abrir es la falta de firmas (se ensaya, pero no se abre), no la falta de esta corrida |
| Jue 31, 7:00 a 13:00 | José y AWS | El ensayo, en el orden de §1.6 | No hay corte el jueves |
| Jue 31, 2:00 p. m. | José | **Decidir si se corta.** **Propuesta, pendiente de José:** leer además el pico de conexiones junto con el tiempo desde que MariaDB arrancó (PA-12; §2.1) y las cuentas que leen la base (PA-09; §1.6) | Si el ensayo no salió limpio, pasa al viernes 1 |

**La decisión de las 2:00 p. m.** «Salió limpio» son las diez comprobaciones del plan
([plan de las entregas 2 y 5](../documentacion/specs/migracion-postgresql/plan-entregas-2-y-5.md) §0.3): es
**propuesta, pendiente de José** (PA-57).

**Si es «sí», de 2:30 p. m. a las 10:15 p. m.**, en este orden (horas propuestas):

| Cuándo | Quién | Qué | Si no |
|---|---|---|---|
| 1. Jue 31, 14:30 | José | Usuario de solo lectura sobre `repository_medellin` (§1.2), **después del último ensayo y de su borrado**, **con su clave puesta por José en el secreto `COPIA_DB_PASSWORD`** (nunca por chat ni correo). §1.11 borró el usuario y el secreto del ensayo. **Propuesta, pendiente de José:** comprobar que ese usuario entra (abajo) | No se sigue. **Si José dice que no** a probarlo, se estrena a las 23:05 con el VPS cerrado; si falla y no se corrige antes de la 1:00 a. m., §2.7 |
| 2. Jue 31, 14:30 | AWS | `<base_prod>` y `<base_prod_2>` creadas, migradas y vacías (órdenes abajo) | No se sigue |
| 3. Jue 31, 14:30 | José y AWS | Los secretos de producción, con la `APP_KEY` puesta a mano; anotar el registro DNS | No se sigue |
| 4. Jue 31, 15:00 | José | Probar la copia de `public/build` de §2.9 («Probarlo antes») | Sin esa prueba, una vuelta puede quedarse a medias: decide José |
| 5. Jue 31, 16:00 | José | Coordinación confirma que en la ventana nadie marca, incluidos los turnos de noche de fin de año | Se cambia la noche |
| 6. Jue 31, 16:00 | José | Pasada corta de archivos ([ARCHIVOS-S3.md](ARCHIVOS-S3.md)), a mano y sin cron (PA-43). Desde esa hora nada se fusiona a `main` | La última puede no caber en la franja |
| 7. Jue 31, 21:30 | AWS | **Volver a leer la lista de Inspector** de la imagen del corte | Ver las 22:45 |
| 8. Jue 31, 21:30 | José | Ninguna base temporal y **snapshot visible** (§2.6) | No se empieza |
| Desde la imagen del mié 30 | Todos | Nada entra a `main`, salvo una alta nueva que obligue a otra imagen (CAL-43) | — |
| El día, **antes de las 23:00** (con el VPS abierto) | José | Escoger **una marcación y un registro de auditoría** y anotar, de cada uno, la pantalla, la fecha y **la hora que muestra el VPS** (CA-05). **El papel no lleva nombres ni cédulas** | Sin las dos horas anotadas no se pone el VPS en mantenimiento |

#### Si el jueves a las 2:00 p. m. es «no»

El corte pasa al **viernes 1 de enero, a las mismas horas**, para amanecer el sábado 2 en AWS. José no dijo si hay
que repetir el ensayo ni qué (PA-57). **El borrado de las 11:30 y las 13:00 se hace igual.** Se corren:

- La imagen del miércoles sirve solo si no hubo que cambiar código ni firmas en `main`. AWS relee Inspector el
  viernes al mediodía y a las 22:45. Si hay que corregir: PR, snapshot y otra corrida con `AWS_SOLO_CONSTRUIR` =
  `si`, y antes AWS cambia la base de la última revisión del web y del programador (la del ensayo ya no existe).
- El aviso tiene que nombrar las dos noches, y se confirma la disponibilidad de AWS y Coordinación el viernes.
- Los pasos 1 a 8 de arriba, al viernes antes de las 22:15 (el usuario de solo lectura no se deja creado de un día
  para otro). La última pasada de las 23:03 y la franja, igual.
- «A la semana», el viernes 8 o el sábado 9; las dos semanas, el viernes 15 o el sábado 16 (§2.10 y §2.12).
- COR-08 sigue sin poder ir antes del lunes 4.
- CA-49 pide la imagen construida el día anterior: la del miércoles tendría dos días (CAL-43).

#### El jueves 31: el usuario de solo lectura entra

**Con el corte el jueves 31:** ese día, entre las 2:30 p. m. y las 22:15, después del borrado del ensayo.

**Propuesta, pendiente de José.** Abre antes del corte un camino de AWS a la base real con un usuario que la
puede leer entera: solo las dos órdenes de abajo. **Si José dice que no**, este paso no se hace y el puente, el
túnel, la clave y el permiso se estrenan a las 23:05; antes solo se comprueba a las 22:15 que el secreto está
puesto.

**Quién:** AWS enciende el puente y José abre el túnel (§1.4). Una tarea suelta con las variables de las 22:15
y el secreto `COPIA_DB_PASSWORD`. Las dos órdenes solo leen.

```
php artisan config:show database.connections.copia.database
php artisan migrate:status --database=copia
```

**Sale:** `repository_medellin` y la lista de migraciones, sin «Access denied». **Si no:** se corrige la clave en el
secreto, o el usuario (§1.2), y se repite con una tarea nueva. Al terminar se apagan el puente y el túnel.

#### `aws.yml` a mano: qué debe salir

Son **dos corridas sobre el mismo commit de `main`**:

1. **El miércoles 30 en la noche**, solo para construir (§2.4, pasos 8 y 9). **Esa es la imagen del corte**: se
   construye y se revisa el día anterior (CA-49). Ya no se publica `ensayo/aws-4` ni hace falta el commit vacío.
2. **El jueves 31 hacia las 6:00 a. m.**, sin `AWS_SOLO_CONSTRUIR` (**propuesta, pendiente de José**): no
   reconstruye, y despliega y migra, así se ve el flujo completo antes del corte. **Si no**, AWS registra la
   revisión con esa imagen y migra a mano. **Sin las firmas de Edwar esa segunda corrida también sale en rojo:**
   a mano se puede ensayar, pero **eso no permite abrir producción**.

**Si aparece una alta nueva** que hay que aceptar: otra fusión a `main` con su propio snapshot y otra imagen. El
mismo jueves incumple «el día anterior» (CA-49) y lleva el corte al viernes (CAL-43).

Lo que hace, leído del flujo: de cada servicio toma la **última revisión registrada** de su familia (no
necesariamente la que está en servicio), cambia solo la imagen y registra otra; corre `migrate` en una tarea
suelta; actualiza el web y el programador **sin cambiar cuántas tareas tienen**; espera, comprueba que los
dos quedaron en la revisión nueva y, si el web pide alguna tarea, exige que el balanceador las vea sanas.

**Antes de la segunda corrida:**

- AWS comprueba que la última revisión de cada familia es la que se quiere (variables y secretos, `APP_TIMEZONE`
  entre ellas) y **a qué base apunta la del web**: ahí corre el `migrate`, y la base tiene que existir.
  **Propuesta, pendiente de José (CAL-35):** apunta a **`<base_ensayo>`**, creada y vacía. **No se siembra** y
  nadie entra antes de la copia: con una sola fila, `datos:copiar` se niega.
- **El programador** también apunta a `<base_ensayo>`, y queda en **0** todo el jueves (§1.6). Después del flujo,
  AWS sube el web a una tarea, en otro paso (tres reglas de §1.5).
- El flujo **no migra `<base_prod>` ni `<base_prod_2>`**: AWS corre en cada una, con la misma imagen y en una tarea
  suelta con las variables de esa base, las dos órdenes de abajo, el jueves a las 14:30 (§2.5, paso 2).
- Que `<base_prod>` y `<base_prod_2>` sigan vacías se comprueba otra vez antes del corte, en la lista de las 22:45
  (§2.6).
- Las altas de CA-49 ya aceptadas en ese commit, y **las dos críticas de `perl` (CVE-2026-151128 y CVE-2026-151129)**,
  hoy sin aceptar: José firma la suya (con sus 25 altas) y falta la de Edwar, que espera su respuesta escrita.
  Sin ellas en `main`, el flujo se detiene antes de migrar.
- La variable `AWS_URL_PUBLICA` **sin poner** hasta que el DNS de `<dominio>` apunte a AWS. Puesta, con tareas
  en el web, `/health` se pide a `<dominio>`, que todavía es el VPS: el verde no hablaría de AWS. Tampoco sirve
  la dirección propia del balanceador: el certificado es de `<dominio>`, y por `http` una redirección cuenta
  como bien sin llegar a la aplicación. Se pone a las 00:00.
- `AWS_ANUNCIAR_VERSION` **sin poner**, y para la segunda corrida también `AWS_SOLO_CONSTRUIR`: en `si` no se
  migra ni se actualizan los servicios.

```
php artisan migrate --force
php artisan tinker --execute='foreach (Schema::getTables(schema: "public") as $t) if (! in_array($t["name"], ["migrations", "sessions", "cache", "cache_locks", "jobs", "job_batches", "failed_jobs"]) && DB::table($t["name"])->exists()) echo "con datos: ", $t["name"], PHP_EOL; echo "revisada: ", DB::getDatabaseName(), PHP_EOL;'
```

**Sale:** ninguna línea «con datos» y «revisada: » con el nombre de esa base. **Si sale «con datos»** o el nombre
es otro: esa base no sirve para la copia. (La segunda orden se probó en local con PostgreSQL 18; en RDS, no.)

| Tareas del web antes de correrlo | Qué sale |
|---|---|
| **0** | Termina en verde, con el aviso «El servicio web pide 0 tareas» en «Esperar y comprobar la version en servicio»: comprueba que los dos servicios apuntan a la revisión nueva, sin mirar el balanceador ni pedir `/health`. **Verde no prueba que la tarea arranque**. Si `AWS_ANUNCIAR_VERSION` está puesta, aun así llega a anunciar y escribe en `avisos`, y `datos:copiar` se negaría: por eso va sin poner |
| **1 o más** | Termina en verde. Durante el relevo hay dos tareas, la anterior y la nueva: es lo normal, no el caso de la regla 3 de §1.5. Con la imagen del ensayo 3, que migra al arrancar, el flujo no se usa |

**Si el `main` que se corre todavía no tiene COR-09** (CA-57), con el web en 0 sale otra cosa: «Migrar» y
«Actualizar los servicios» en verde y **rojo en «Esperar y comprobar la version en servicio»**, con «El
balanceador no ve sanas las tareas.». Se saltan `/health` y el aviso de versión. Ahí ese rojo no indica que
el despliegue fallara: se comprueba el commit, como abajo.

**Cualquier otro rojo no se da por bueno**, y el color no dice si el commit quedó desplegado: el de «No se
pudo saber cuántas tareas pide el servicio web» puede salir con él ya desplegado. Se comprueba el commit, como
abajo. Con una alta sin aceptar se detiene antes de migrar. Con 0 tareas, la comprobación antes de subir (§1.5)
la sigue haciendo AWS. En local no se puede saber cuántas tareas habrá ni cómo responde AWS.

**Qué commit quedó en AWS** (verde o rojo, el color no lo dice). Solo lectura, sin probar; las respuestas
traen identificadores de la cuenta y no se copian a informes. La primera tiene que dar, para los dos
servicios, **un solo despliegue** y su revisión; la segunda se corre con cada revisión:

```
aws ecs describe-services --cluster <cluster> --services <servicio-web> <servicio-programador> --query "services[].{servicio:serviceName,deseadas:desiredCount,despliegues:deployments[].[status,taskDefinition]}"
aws ecs describe-task-definition --task-definition <revision> --query "taskDefinition.containerDefinitions[].image" --output text
```

Y en el equipo de José:

```
git fetch origin
git rev-parse origin/main
```

**Sale:** la imagen termina en `:` y **el mismo commit**, completo, que da `git rev-parse`. **Si no:** no se
empieza.

**Que producción no salga como beta.** La imagen guarda la versión con que se construyó: desde una rama que no
es `main` queda `-beta`, aunque el commit sea el mismo, y si ya existe no se reconstruye. AWS, en una tarea
suelta con la revisión del web:

```
php artisan config:show app.version
```

Y José, en el VPS:

```
cat <ruta>/VERSION
```

**Sale:** las dos dicen **la misma versión**, `v2.` y un número, **sin `-beta`** (tampoco `v2.0` ni `v2.x-dev`).
**Si no:** no se empieza. Si la de AWS está mal, AWS borra esa imagen (con el web en 0) y José vuelve a correr
`aws.yml` sobre `main`; si es la del VPS, mirar que su «Desplegar» de `main` haya terminado bien. Después se
comparan otra vez.

### 2.6 La noche del corte

**Jueves 31 de diciembre**, para amanecer el viernes 1 en AWS. La decisión de seguir con esta noche la toma José el
jueves a las 2:00 p. m.; si es «no», estos mismos pasos a las mismas horas la noche del viernes 1 (§2.5). Es la
noche de fin de año: hay turnos que cruzan la medianoche, se cierran mes y quincena, y AWS, Coordinación y José
tienen que estar esa noche y el festivo (CAL-38). Es entre semana y no es «segunda quincena de enero» (CAL-03 y
CAL-04).

**Franja: de 23:00 a 03:00**, entre semana; se esperan entre 30 y 60 minutos sin escritura. **La decisión de
abrir o volver se toma a más tardar a la 1:00 a. m. (hora de Colombia)**, las 06:00 UTC. Si a esa hora no se
ha abierto, se vuelve (§2.7). Las horas son una previsión: se cambian por las del ensayo del jueves.

| Hora | Quién | Paso |
|---|---|---|
| Antes de las 22:15 | José | Snapshot |
| 22:15 | AWS | Servicio a producción, en 0 |
| 22:30 | AWS | Mantenimiento y subir |
| 22:45 | José y AWS | Lista previa |
| 23:00 | José | VPS en mantenimiento y marca |
| 23:02 | José | Conteos y respaldo |
| 23:03 | José | Última pasada de archivos |
| 23:05 | AWS y José | Puente, túnel y migraciones |
| 23:07 | AWS | Copia |
| 23:17 | AWS y José | **Decisión 1** |
| 23:18 | AWS | Fotos reales |
| 23:20 | AWS | Comprobar archivos |
| 23:25 | José | Recorrido |
| 23:45 | José | **Decisión 2: abrir o volver** |
| 23:47 | José | DNS |
| 23:50 | José | Celular |
| 23:55 | AWS | Abrir |
| 00:00 | AWS y José | Cerrar la noche |

#### Antes de las 22:15: snapshot

**Quién:** José, en el panel del proveedor. Snapshot manual del VPS, **visible en la lista**. **No se saca
mientras exista una base temporal con datos reales; se borran antes** (PA-52). Va además del respaldo de las 23:02, no lo reemplaza.
**Si no aparece: no se empieza.**

#### 22:15: el servicio pasa a producción, en 0

**Quién:** AWS. Deja el servicio y las tareas sueltas con `<base_prod>`, el bucket real,
`APP_URL=https://<dominio>`, los secretos de producción, el balanceador en `/up` y el programador en cero.
La imagen ya es la del commit de `main`; en la ventana **no se corre el flujo**.

**También se registra la revisión del programador** con `<base_prod>`; **sigue en 0**.

Con las **tres reglas de §1.5**, en pasos separados:

1. El servicio web en **0**.
2. Cambiar la revisión, **todavía en 0**.
3. Comprobar: **un solo despliegue**, con la **revisión nueva**. **Si no:** no se sube.

**Todavía no se sube:** primero el mantenimiento (22:30).

Las variables de la copia (aquí se lee el origen: va `mariadb`; la `mysql` de §2.2 es solo para la vuelta):

```
COPIA_DB_CONNECTION=mariadb
COPIA_DB_HOST=<puente>
COPIA_DB_PORT=<puerto>
COPIA_DB_DATABASE=repository_medellin
COPIA_DB_USERNAME=<usuario_copia>
```

`<usuario_copia>` **solo puede leer**. La revisión nueva toma además **el secreto `COPIA_DB_PASSWORD`** (el que José puso el
jueves 31, antes de las 22:15) y la `APP_KEY` de producción. **Si no** queda así: no se empieza.

Que están puestos, sin mostrar el valor, en una tarea suelta con esa revisión:

```
php artisan tinker --execute='foreach (["database.connections.copia.password", "app.key"] as $c) echo $c, ": ", config($c) ? "puesta" : "SIN PONER", PHP_EOL;'
```

**Sale:** dos líneas, las dos con «puesta». **Si** una dice «SIN PONER»: se pone el secreto, se cambia la revisión
(tres reglas de §1.5) y se repite. **No se sigue** así: a las 23:05 saldría «Access denied» con el VPS ya cerrado.

#### 22:30: AWS en mantenimiento, y subir

**Quién:** AWS, con José. Antes de que nadie pueda entrar. Con el servicio todavía en 0, una tarea suelta con
la revisión nueva:

```
php artisan down --secret=<palabra>
```

**Sale:** «Application is now in maintenance mode». **Si no:** no se sube y no se empieza.

Con eso, **en otro paso, subir a una tarea** y vigilar (§1.5). **Si aparece una segunda tarea:** detener
todo (servicio en 0). Si tocó `<base_prod>`, se sigue solo con `<base_prod_2>`, desde las 22:15.

**Anotar la hora y el resultado del encendido** (CA-56), haya salido bien o no.

#### 22:45: lista previa

**Quién:** José y AWS. Cada línea tiene que cumplirse.

- [ ] Ningún despliegue en marcha en GitHub.
- [ ] CA-49: en la imagen que corre, ninguna vulnerabilidad alta o crítica sin atender o sin aceptar por
  escrito. **AWS vuelve a leer ahora la lista de Inspector**; no vale la del mediodía.
- [ ] PA-37 escrita (§2.1).
- [ ] El commit de la imagen de AWS es el de `main` (se mira como en §2.5). **En el equipo de José:**

```
git fetch origin
git rev-parse origin/main
```

- [ ] La versión no es beta. **AWS**, en una tarea suelta con la revisión de producción:

```
php artisan config:show app.version
php artisan config:show app.timezone
```

**José, en el VPS:**

```
cat <ruta>/VERSION
```

**Sale:** la misma versión en las dos, `v2.` y un número, **sin `-beta`** (§2.5), y la zona horaria, la misma que
se leyó en el VPS (§2.4). **Si no:** **no se empieza**;
todavía son antes de las 23:00 y no hay nada que deshacer. Esa noche no se reconstruye: se cambia la fecha.

- [ ] En el VPS no hay una pasada en marcha (no sale nada):

```
pgrep -af subir-archivos-s3
```

- [ ] El VPS tiene la comprobación de la marca (sale un número mayor que 0) y la marca **todavía no existe**:

```
grep -c no-desplegar <ruta>/bin/deploy.sh
ls -l /etc/documenta/no-desplegar
```

- [ ] `<base_prod>` solo migrada y vacía, `avisos` incluida: nadie ha entrado ni corrido nada que escriba.
  `AWS_ANUNCIAR_VERSION` sin poner.
- [ ] La variable `AWS_URL_PUBLICA` sin poner en GitHub (§2.5).
- [ ] El puente listo para encender.

**Si** `<base_prod>` tiene datos: usar `<base_prod_2>`. Cambiar de base es cambiar de revisión (tres reglas
de §1.5), así que **se repite desde las 22:15**: el mantenimiento vive en la base y va antes de subir.
Si tampoco está vacía, o falla otra línea: no se empieza.

**Vulnerabilidades esa noche** (CA-49; decidido por José, 2026-12-28). **No se abre sin aceptación escrita.**
La imagen del corte se construye y se revisa **el día anterior**; **esa noche no se reconstruye.** Si aparece
una que no estaba aceptada, **«no se abre»** quiere decir: **antes de las 23:00**, con el VPS todavía abierto,
**no se empieza**; **después de las 23:00**, **se vuelve atrás (§2.7)**.

| Qué aparece | Qué se hace |
|---|---|
| Alta nueva del sistema base y sin arreglo publicado | José puede aceptarla por escrito esa noche |
| De un paquete de la aplicación y con arreglo publicado | **No se abre** |
| Crítica | **No se acepta esa noche: no se abre** |
| Alta de la aplicación sin arreglo, o del sistema base con arreglo | **PA-55, abierta. Mientras tanto, no se abre** |
| Cualquier otro caso | **No se abre** |

Lo que se acepte esa noche se lleva después a `docker/produccion/vulnerabilidades-aceptadas.txt`: sin esa
línea, el siguiente flujo se detiene. **Puede ir en el PR de COR-08** (José, 2026-12-29), que no se fusiona la
noche del corte y todavía no tiene día: hasta que la línea llegue a `main`, un flujo de AWS se detiene por ella.

#### 23:00: VPS en mantenimiento y marca

**Quién:** José, como `root` en el VPS. En este orden. Aquí el `down` va **sin** `--secret`.

**Primero, que no haya un despliegue en curso.** La marca solo se mira al arrancar: uno que ya venga andando
reabriría el sitio al terminar. En GitHub, ningún «Desplegar» corriendo ni en cola; y en el VPS:

```
pgrep -af bin/deploy.sh
```

**Sale:** nada. **Si** hay uno: esperar a que termine y mirar otra vez.

```
cd <ruta>
sudo -u www-data php artisan down --retry=60
```

**Sale:** «Application is now in maintenance mode». **Si no:** no se empieza; no hay nada que deshacer.

Con el sitio ya cerrado, y no antes, la marca:

```
install -d -m 755 /etc/documenta
touch /etc/documenta/no-desplegar
ls -l /etc/documenta/no-desplegar
pgrep -af bin/deploy.sh
```

**Sale:** el archivo, de `root`, y ningún despliegue. **Si** el archivo no sale: §2.7. **Si** aparece un
despliegue (arrancó antes de la marca): esperar a que termine, **repetir el `down`** y mirar otra vez. La marca
no evita el `git reset --hard` ni el `rsync` de `deploy.yml`, que corren antes: por eso no se fusiona nada.

El cron. Si la pasada está instalada, comentar su línea (`crontab -e`). La de Documenta (`schedule:run`)
tiene que seguir apagada. (El 30 a las 8:05 a. m. la pasada no estaba instalada,
leído por José; **se mira igual esa noche**.)

```
crontab -l
crontab -u www-data -l
```

**Sale:** ninguna línea activa de `schedule:run` ni de la pasada. **Si** queda una: comentarla (`crontab -e`, o
`crontab -u www-data -e`) y mirar otra vez; si no se puede, §2.7. Esperar un par de minutos a que terminen
las peticiones abiertas.

#### 23:02: conteos y respaldo

**Quién:** José, en el VPS. Primero los conteos de §1.9, con `<momento>` = `cierre`. Si ya hay un archivo de
un intento anterior, se aparta antes:

```
mv /root/conteos-cierre.txt /root/conteos-cierre-<fecha>.txt
```

Después, el respaldo propio de la noche. **Es la red del corte.**

```
install -d -m 700 /root/documenta-respaldos
umask 077
set -o noclobber
```

```
set -o pipefail
mysqldump --single-transaction --default-character-set=utf8mb4 repository_medellin | gzip > /root/documenta-respaldos/corte-<fecha>.sql.gz
echo $?
```

**Tiene que dar 0.** Comprobarlo:

```
set +o noclobber
gzip -t /root/documenta-respaldos/corte-<fecha>.sql.gz; echo $?
zcat /root/documenta-respaldos/corte-<fecha>.sql.gz | tail -n 1
ls -l /root/documenta-respaldos/
```

**Sale:** `0`, «-- Dump completed on …» y el archivo con `-rw-------`. **Si no:** repetir con otro nombre;
si vuelve a fallar, §2.7.

#### 23:03: última pasada de archivos

**Quién:** José, en el VPS, en otra terminal: corre a la vez que la copia. Es lo construido hoy (copia del
guion a nombre de `root`), que José instaló el jueves 31: se corre a mano, sin cron (PA-43). Ver
[ARCHIVOS-S3.md](ARCHIVOS-S3.md), «La última pasada, en el corte».

```
sudo -H env DOCUMENTA_DIR="<ruta>" AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2 bash -c 'bash /usr/local/sbin/subir-archivos-s3.sh >> /var/log/documenta/subir-archivos-s3.log 2>&1'
sudo tail -n 20 /var/log/documenta/subir-archivos-s3.log
```

**Sale:** «fin de la pasada: bien», **con hora de esta noche**: posterior a las 04:00 UTC (23:00 de Colombia).
Una línea de antes es de otra pasada. Un «señal de la pasada: ERROR» no frena: los archivos sí subieron.
**Si no:** repetirla; si no termina bien, §2.7.

#### 23:05: puente, túnel y migraciones

**Quién:** AWS enciende el puente; José abre el túnel (§1.4).

```
php artisan config:show database.connections.copia.database
php artisan migrate:status --database=copia
php artisan migrate:status
```

**Sale:** `config:show` tiene que decir `repository_medellin` (si dice otra cosa, `laravel` incluido, se corrige
la variable con una tarea nueva) y ningún `migrate:status` muestra líneas «Pending» (§1.7).

| Si | Qué hacer |
|---|---|
| Hay pendientes en `migrate:status --database=copia` (la base real) | **No se migra la base real a mano.** §2.7 |
| Hay pendientes en `migrate:status`, sin `--database` (`<base_prod>`) | `php artisan migrate --force` y mirar otra vez |
| No conecta | Revisar túnel y puente; si no, §2.7 |

En el corte **no** se corre `php artisan migrate --database=copia`.

#### 23:07: la copia

**Quién:** AWS. **Primero sin `--force`:** es la última comprobación. Mira migraciones y destino vacío,
muestra «Origen:» y «Destino:» y pregunta. Una tarea suelta no tiene terminal: se contesta sola que no.

```
php artisan datos:copiar copia
```

**Sale:** las dos líneas, «Cancelado. No se copió nada.» y código 1. José lee: **Origen** es `mariadb`, el
puente y `repository_medellin`; **Destino** es `pgsql` y la base de producción.

| Si | Qué hacer |
|---|---|
| Origen o destino no son esos | Corregir las variables y repetir con una tarea nueva |
| «No se copió nada. Hay que arreglar esto primero» | Lo que diga (§1.8) |
| La tarea pregunta y espera (tiene terminal) | Contestar `no` |

Solo si las dos líneas están bien:

```
php artisan datos:copiar copia --force
```

**Sale:** **«Todo coincide»** y código 0. Guardar la tabla de conteos. **Si no:** la tabla de §1.8.

#### 23:17: decisión 1, ¿coincide?

**Quién:** AWS y José.

- **«Todo coincide»:** seguir. José pone la variable `AWS_ANUNCIAR_VERSION` en `si` en GitHub. No corre
  nada en ese momento; si falla, no frena el corte.
- **No coincide:** una sola repetición sobre `<base_prod_2>`. AWS, con las tres reglas de §1.5 y en pasos
  separados: web en 0; revisión nueva con esa base; **`down --secret` en una tarea suelta de esa revisión**
  (como a las 22:30: el mantenimiento vive en la base); comprobar un solo despliegue; y **después** subir a
  una tarea. Se repite desde las 23:05. Si tampoco, §2.7.

#### 23:18: fotos reales

**Quién:** AWS, con el cambio revisado antes por José. Poner `DocumentaFotosReales` en «sí»: el rol de la
tarea queda con leer, escribir y borrar en el bucket real, con la llave de cifrado. **Si no:** §2.7.

#### 23:20: cada archivo está en el bucket (CA-47)

**Quién:** AWS, con el rol de la tarea. La última pasada tiene que haber terminado.

```
php artisan archivos:verificar
```

**Sale:** «Faltan: 0. Con otro tamaño: 0.», sin «Sin ruta válida», y código 0. **Si no:** otra pasada y
repetir; si sigue, §2.7. Una fila «Sin ruta válida» no la arregla otra pasada.

Y el conteo. José, en el VPS:

```
find <ruta>/storage/app/private -type f \( -path '*/private/documentos/*' -o -path '*/private/usuarios-hc/*' -o -path '*/private/cierres/*' \) | wc -l
```

AWS, en el bucket (se suman los tres «Total Objects»):

```
aws s3 ls s3://<bucket>/documentos/ --recursive --summarize
aws s3 ls s3://<bucket>/usuarios-hc/ --recursive --summarize
aws s3 ls s3://<bucket>/cierres/ --recursive --summarize
```

**Sale:** el bucket tiene tantos como el VPS, o más (nunca borra). Anotar los dos números. **Si** el bucket
tiene menos: otra pasada; si sigue, §2.7.

#### 23:25: recorrido en AWS

**Quién:** José. El DNS sigue apuntando al VPS: en su equipo, línea en `hosts`, comprobada como en §1.10
(con `ping` y F12) pero con `<ip_aws>`.

```
<ip_aws> <dominio>
```

Entrar primero por `https://<dominio>/<palabra>`. Después:

- [ ] Ingreso por el formulario y por Authentik.
- [ ] Documentos y carpetas; un archivo viejo y uno del día.
- [ ] Buscar «pena».
- [ ] Marcaciones, derivaciones, Seguridad CCTV, supervisión, un Excel y auditoría.
- [ ] **La hora a ojo (CA-05):** abrir en AWS la misma marcación y el mismo registro de auditoría anotados antes y
  comparar la hora. **Las dos tienen que coincidir. Si no coincide una, no se abre:** §2.7.

**Sin crear casos ni marcas, sin datos inventados** y sin crear cuentas ni cambiar contraseñas. Entrar deja
auditoría en PostgreSQL: es lo esperado, y desde aquí `--solo-verificar` ya daría diferencias. **Si** algo no
abre: §2.7.

#### 23:45: decisión 2, abrir o volver

**Quién:** José. **A más tardar a la 1:00 a. m. (hora de Colombia).**

- **Abrir:** todo lo anterior salió bien y no hay ninguna vulnerabilidad alta o crítica sin atender o sin
  aceptar por escrito (CA-49; los casos, en las 22:45), PA-37 está escrita y las dos horas a ojo coinciden
  (CA-05). Seguir.
- **Volver:** cualquier duda sin resolver. §2.7.

#### 23:47: DNS

**Quién:** José, en Hostinger. Apuntar `<dominio>` al balanceador, **con AWS todavía en mantenimiento**.
Quitar de `hosts` la línea de `<ip_aws>`. **Si no** se puede: devolver el registro anotado y §2.7.

#### 23:50: celular

**Quién:** José, con un celular sin VPN. Abrir `https://<dominio>/<palabra>` y después leer un QR real
impreso. **No marcar.**

El QR se abre en **el mismo navegador** donde entró la palabra; en otro, saldría mantenimiento.

**Sale:** la palabra deja pasar y se ve la pantalla del enlace: llegó a AWS (el VPS no tiene palabra). Es la
primera prueba con celular (CA-52; CAL-42).
**Si** muestra mantenimiento: es el DNS todavía; esperar el tiempo de vida y repetir. Si no llega antes de
la 1:00 a. m., devolver el DNS y §2.7.

**Si** llega a AWS y falla (aviso de certificado, la palabra no entra, error o el enlace del QR no existe):
**no se abre**. Se anota qué salió. José decide: corregir si basta cambiar una variable (tres reglas de §1.5,
sin reconstruir) y repetir, o devolver el DNS y §2.7. A más tardar a la 1:00 a. m.

#### 23:55: abrir

**Quién:** AWS, con José.

```
php artisan up
```

**Sale:** «Application is now live». Entrar desde un equipo sin la línea de `hosts`. **El VPS queda en
mantenimiento y con la marca.** Desde aquí, una vuelta atrás es la de §2.8. **Si no** abre: repetir; todavía
nadie ha escrito, se puede volver por §2.7.

Anotar la hora exacta, **en UTC**: es el instante que pide la vuelta de los archivos.

#### 00:00: cerrar la noche

**Quién:** AWS y José.

**Primero: el origen sigue igual, «al abrir» (CA-18).** José, en el VPS. Si ya hay un archivo de `apertura` de
un intento anterior, se aparta antes con otro nombre.

```
umask 077
set -o noclobber
mariadb -t repository_medellin < /root/conteos.sql > /root/conteos-apertura.txt
test -s /root/conteos-apertura.txt; echo $?
set +o noclobber
diff /root/conteos-cierre.txt /root/conteos-apertura.txt
```

**Sale:** `0` y el `diff` sin nada. **Si hay diferencias:** algo escribió en la base original después del
cierre. Se anota qué tabla y decide José: si es un dato que falta en AWS, §2.8.

Después:

1. Arrancar las miniaturas. Puede tardar horas; no hay que esperarla. Mientras tanto, un Excel con fotos las
   genera al vuelo y puede pasar de los 120 s que espera el balanceador:

```
php artisan miniaturas:generar
```

2. José cierra el túnel y AWS apaga el puente.
3. AWS **apaga la alarma de la pasada** (CA-55). Si no se apaga, avisará en falso.
4. José pone en GitHub la variable `AWS_URL_PUBLICA` = `https://<dominio>`: el DNS ya apunta a AWS.
5. CA-06, con direcciones de producción: documentos y carpetas abren por la misma dirección, y un enlace
   `/t/`, uno `/d/`, el de Seguridad CCTV, un QR impreso y un enlace de carga funcionan. **Sin marcar.**
6. Anotar en el historial de la spec (PA-23): fecha, quién, inicio y fin, filas y duración de la copia,
   frente a la del ensayo (CA-17).

### 2.7 Vuelta atrás antes de abrir

**Quién:** José, con AWS. En PostgreSQL nadie ha escrito datos: **no se pierde nada**. En este orden.

**1. AWS se cierra del todo.** AWS corre, sin `--secret`, para que la palabra deje de servir:

```
php artisan down
```

**Sale:** «Maintenance mode options updated» (o «now in maintenance mode»). Después, `DocumentaFotosReales` en
«no» y puente apagado; José cierra el túnel. Si hay que cambiar de versión o volver a subir el servicio,
valen las tres reglas de §1.5, y se anotan la hora y el resultado de cada encendido desde 0 (CA-56).

**2. Fuera la línea de `hosts`.** **En cada equipo** que puso `<ip_aws> <dominio>`: quitarla, cerrar el
navegador, borrar las cookies del sitio (también en el celular) y comprobar como en §1.10 que
`ping -n 1 <dominio>` **ya no** muestra `<ip_aws>`. Sin esto, lo que parece «el VPS» es AWS y lo que se
escriba cae en PostgreSQL. **Pasadas las 23:47**, con el DNS ya cambiado, el `ping` seguirá mostrando
`<ip_aws>` aunque `hosts` esté limpio: no es que la línea siga puesta. Se hace el paso 3 y, pasado el tiempo de
vida del DNS, se repite el `ping`.

**3.** Devolver el DNS al registro anotado, si se cambió, y quitar `AWS_ANUNCIAR_VERSION` y `AWS_URL_PUBLICA`, si
se pusieron.

**4. ¿Hubo una fusión a `main` con la marca puesta?** (el flujo «Desplegar» salió en rojo).

| Caso | Qué hacer |
|---|---|
| No | Seguir en el paso 5 |
| Sí, y decide José abrir desplegando | Quitar la marca y volver a correr «Desplegar». **Migra la base real y abre el sitio él solo** al terminar, **también si falla** (`bin/deploy.sh` hace `up` al salir). Mirarlo enseguida. **Si salió bien, el paso 5 no va** (ya no hay marca y el sitio está abierto): seguir en el 6. **Si falló:** `cd <ruta>`, `sudo -u www-data php artisan down`, **volver a poner la marca** (`touch /etc/documenta/no-desplegar`), §2.9 y después el paso 5 |
| Sí, y todavía no se quiere migrar ni abrir | §2.9, **con la marca puesta**, y después el paso 5 |

**5.** En el VPS, quitar la marca y abrir:

```
rm /etc/documenta/no-desplegar
cd <ruta>
sudo -u www-data php artisan up
```

**Sale:** «Application is now live». Entrar, abrir un documento. **Si no:** revisar el registro del VPS; el
respaldo de la noche no se restaura sin decidirlo José.

**6.** Volver a las pasadas de archivos. Los archivos ya subidos a S3 se quedan.

**7.** El respaldo de la noche se borra al día siguiente, comprobado el sitio. **Si ese día es jueves, antes
del mediodía** (el respaldo semanal del proveedor lo copiaría):

```
rm /root/documenta-respaldos/corte-<fecha>.sql.gz
```

**8.** Anotar fecha, motivo y quién. Para otro intento, `<base_prod>` ya tiene datos: hace falta una base
vacía.

### 2.8 Vuelta atrás después de abrir

Ya hay datos y archivos nuevos en AWS. **Nunca se vuelve sin traerlos.** Solo hasta las dos semanas.
Durante ese tiempo **no entran migraciones a `main`**.

**Paso 1. Cerrar AWS.** **Quién:** AWS. Programador en cero y:

```
php artisan down
```

**Sale:** «Application is now in maintenance mode». Anotar la hora. **Si no:** no seguir: se seguiría
escribiendo mientras se copia. Si en la vuelta hay que cambiar de versión o volver a subir el servicio, valen
las tres reglas de §1.5: **nunca las dos cosas en el mismo paso**, un solo despliegue en la revisión nueva
antes de subir, y detener todo si al encender desde 0 aparece una segunda tarea. De cada encendido desde 0 se
anotan la hora y el resultado (CA-56).

**Paso 2. La base nueva.** **Quién:** José, en el VPS. La original **no se toca**.

```
mariadb -e "CREATE DATABASE documenta_vuelta CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

**Si** ya existe: parar y mirar de qué es antes de borrar nada. Después, el usuario de vuelta (§1.2) y, solo
en una vuelta de verdad, permiso para el usuario de la aplicación del VPS:

```sql
GRANT ALL PRIVILEGES ON `documenta\_vuelta`.* TO '<usuario_app>'@'<origen_app>';
```

**Paso 3. Crear las tablas.** **Quién:** AWS y José. Encender el puente, abrir el túnel y usar una tarea
nueva con estas variables. Con `<usuario_vuelta>` se cambia **también el secreto `COPIA_DB_PASSWORD`**, por su
contraseña. La conexión es **una de las dos, según §2.2**.
**En producción va la primera, `mysql`** (`char(36)`; leído por José, 2026-12-30). La segunda queda para un tipo
`uuid`. No es la `mariadb` con la que la copia del corte lee el origen:

```
COPIA_DB_DATABASE=documenta_vuelta
COPIA_DB_USERNAME=<usuario_vuelta>
COPIA_DB_CONNECTION=mysql
```

```
COPIA_DB_DATABASE=documenta_vuelta
COPIA_DB_USERNAME=<usuario_vuelta>
COPIA_DB_CONNECTION=mariadb
```

```
php artisan config:show database.connections.copia.database
php artisan migrate --database=copia --force
```

**La primera tiene que decir `documenta_vuelta`.** Si dice otra cosa (`laravel` es la variable sin poner), no
se corre la segunda.

Comprobar en el VPS que quedó el mismo tipo que en producción:

```
mariadb -e "SHOW COLUMNS FROM documentos LIKE 'uuid'" documenta_vuelta
```

**Sale:** el mismo `Type` que en §2.2. **Si no:** borrar `documenta_vuelta` y repetir con la otra conexión.

**Paso 4. Copiar de vuelta.** **Quién:** AWS. Primero sin `--force`, como en el corte:

```
php artisan datos:copiar pgsql --hacia=copia
```

**Sale:** «Origen: pgsql …» con la base de AWS, «Destino: …» con **`documenta_vuelta`** y «Cancelado». **Si**
el destino es otro: no seguir. Con la imagen del ensayo 3 no se da por hecho que pregunte: revisar antes las
variables.

```
php artisan datos:copiar pgsql --hacia=copia --force
```

**Sale:** **«Todo coincide»**. **Si no:** borrar `documenta_vuelta` y repetir desde el paso 2; si sigue,
parar y dejar AWS cerrado. Si se cortó solo al verificar:

```
php artisan datos:copiar pgsql --hacia=copia --solo-verificar
```

**En el ensayo (§2.3 c) se termina aquí.**

**Paso 5. El código del VPS, a la par de AWS.** **Quién:** José. §2.9, con el commit que corre en AWS. Sin
`migrate` y sin `up`.

**Paso 6. Traer los archivos.** **Quién:** AWS y **José presente**. AWS crea en ese momento una identidad
**temporal y de solo lectura** sobre `<bucket>`. Se sigue [ARCHIVOS-S3.md](ARCHIVOS-S3.md), «Traer los
archivos de vuelta». Carpeta de trabajo, y ahí el guion (copiado desde el equipo de José) y `consulta.sql`
(la consulta de ese documento, con la hora de Bogotá):

```
install -d -o root -g www-data -m 750 /opt/documenta-vuelta
nano /opt/documenta-vuelta/consulta.sql
```

```
mariadb --batch --skip-column-names documenta_vuelta < /opt/documenta-vuelta/consulta.sql > /opt/documenta-vuelta/lista.tsv
chmod 644 /opt/documenta-vuelta/consulta.sql /opt/documenta-vuelta/lista.tsv /opt/documenta-vuelta/bajar-archivos-s3.sh
```

La orden se corre como **`www-data`**, con las credenciales en el ambiente, como está en «Correrlo» de ese
documento:

| Valor | En la vuelta de verdad |
|---|---|
| Instante | La hora en que se abrió en AWS (paso de las 23:55), en UTC |
| Destino | `<ruta>/storage/app/private` |
| Lista | `/opt/documenta-vuelta/lista.tsv` |

**Sale:** «fin: bien». **Si no:** corregir y volver a correr; no se abre con archivos faltantes. Al terminar,
AWS **retira la identidad**.

**Paso 7. Apuntar el VPS a `documenta_vuelta`.** **Quién:** José. En el `.env` del VPS, cambiar solo:

```
DB_DATABASE=documenta_vuelta
```

Antes de seguir, comprobar que no haya un despliegue en curso: en GitHub, ningún «Desplegar» corriendo ni en cola, y
en el VPS no sale nada con:

```
pgrep -af bin/deploy.sh
```

**Si** hay uno: esperar a que termine.

```
cd <ruta>
sudo -u www-data php artisan down --secret=<palabra>
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan db:show
```

**Sale:** «Maintenance mode options updated» y, en «Database», `documenta_vuelta`. **Si no:** no seguir.

Revisar con el sitio cerrado. El DNS sigue en AWS: en el equipo de José, línea en `hosts`, comprobada como
en §1.10, y entrar por `https://<dominio>/<palabra>`:

```
<ip_vps> <dominio>
```

**Sale:** se ven los registros y archivos creados en AWS. **Si no:** no se abre.

**Paso 8. Reabrir.** **Quién:** José. Devolver el DNS en Hostinger (con el certificado vigente), quitar la
línea de `hosts` y:

```
sudo -u www-data php artisan up
rm /etc/documenta/no-desplegar
```

**Sale:** «Application is now live».

**Paso 9. Después.** Si COR-08 ya se fusionó, **revertirlo** (PR a `develop` y de ahí a `main`). Volver a las
pasadas y, si estaban instaladas, a su alarma. Anotar fecha, motivo y quién. Todos vuelven a iniciar sesión;
las miniaturas se regeneran; nada se borra del bucket.

**Paso 10. Cerrar lo que se abrió.** **Quién:** José y AWS.

- AWS apaga el puente y José cierra el túnel.
- AWS deja `DocumentaFotosReales` en «no».
- José quita las variables `AWS_ANUNCIAR_VERSION` y `AWS_URL_PUBLICA` en GitHub.
- José retira los usuarios de la mudanza y AWS, sus secretos `COPIA_DB_*`. **`<usuario_app>` no:** con él
  funciona el VPS.

```sql
DROP USER IF EXISTS '<usuario_vuelta>'@'<origen>';
DROP USER IF EXISTS '<usuario_copia>'@'<origen>';
DROP USER IF EXISTS '<usuario_clon>'@'<origen>';
```

- José borra la carpeta de trabajo, con la lista y el guion:

```
rm -rf /opt/documenta-vuelta
```

**Desde aquí, producción es `documenta_vuelta`.** La parte 2 **no se reutiliza sin reescribirla**: §1.9, §2.3,
§2.6 y §2.12 nombran `repository_medellin`, que quedó vieja. **No se corre ningún `DROP DATABASE` de este
guion.**

### 2.9 Publicar un arreglo a mano, con la marca puesta

Solo en el VPS durante las dos semanas, **con el sitio en mantenimiento**. Se aparta del principio VIII de
la constitución (queda declarado). Si alguien fusiona a `main` con la marca puesta, el flujo sale en rojo,
el código y `public/build/` del VPS **igual cambian** y no corre nada más.

**Quién:** José. En su equipo, **parado en `<commit>`** y sin cambios propios (`git status --short` no dice
nada), compilar y subir:

```
git status --short
git fetch origin
git checkout <commit>
composer install
npm ci
npm run build
tar -czf ../build-<commit>.tar.gz -C public build
scp ../build-<commit>.tar.gz <usuario>@<servidor>:
```

**Sale:** la copia llega al 100 %. Sirve en Git Bash o en PowerShell; no hace falta `rsync`. **Si** `scp` falla:
repetir; en el VPS no ha cambiado nada. El paquete se crea **fuera del repositorio** (`../`), para que
`git status` siga sin decir nada; se puede borrar al terminar.

> **SIN PROBAR** (José, 2026-12-29). El bloque del VPS de abajo no se ha corrido: un control negó sus `rm`, y
> queda así hasta que José lo pruebe. «Probarlo antes del corte» comprueba la conexión, el usuario, la
> compilación, la subida y que el paquete se descomprime en una carpeta aparte. **No pasa** por las líneas que
> cambian `public/build` del sitio (los dos `rm`, el `mkdir` y la línea larga de `tar`, `mv` y `rm`), ni por
> `git fetch`, `git reset`, `composer`, `chown`, `chmod`, `artisan` o la recarga.

En el VPS, como `root`:

```
cd <ruta>
git -C <ruta> fetch origin
git -C <ruta> reset --hard <commit>
composer install --no-dev --optimize-autoloader
[ ! -d <ruta>/public/build ] || rm -rf <ruta>/public/build.viejo
rm -rf <ruta>/public/build.nuevo
mkdir <ruta>/public/build.nuevo
tar -xzf <carpeta_usuario>/build-<commit>.tar.gz -C <ruta>/public/build.nuevo --strip-components=1 --no-same-owner && chmod -R u=rwX,go=rX <ruta>/public/build.nuevo && test -s <ruta>/public/build.nuevo/manifest.json && { [ ! -d <ruta>/public/build ] || mv <ruta>/public/build <ruta>/public/build.viejo; } && mv <ruta>/public/build.nuevo <ruta>/public/build && rm -rf <ruta>/public/build.viejo; echo $?
chown -R www-data:www-data <ruta>
chmod -R ug+rwX <ruta>/storage <ruta>/bootstrap/cache
sudo -u www-data php artisan optimize:clear
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
systemctl reload apache2
```

**Sale:** la línea de `tar` termina en `0` (la carpeta se cambia entera, sin archivos viejos), sin errores y el
sitio sigue mostrando mantenimiento. **Si** no sale `0`, o se cortó la conexión: volver a entrar como `root` y
**repetir el bloque entero, desde `cd <ruta>`**; sirve quede como quede. Si sigue sin salir `0` y
`ls <ruta>/public` muestra `build.viejo` pero no `build`: `mv <ruta>/public/build.viejo <ruta>/public/build`. Con el `0`, se borra
la copia: `rm <carpeta_usuario>/build-<commit>.tar.gz`. **Sin `migrate`** contra la base original
(CA-18) y **sin `up`** hasta que se decida reabrir. **Si** algo falla: el sitio se queda cerrado.

#### Probarlo antes del corte

**Con el corte el jueves 31:** José la había dicho para el viernes 1 en la mañana (2026-12-30), y eso ya no sirve.
**Propuesta, pendiente de José:** el **jueves 31 a las 3:00 p. m.**, en el VPS, en la carpeta aparte. **No pasa por
los `rm`** de la publicación ni cambia `public/build`: ese bloque sigue «sin probar» hasta que José diga otra cosa.

**Quién:** José. Prueba la conexión y la copia **sin tocar el sitio**. En su equipo (el paquete queda fuera del
repositorio, en `../`):

```
composer install
npm ci
npm run build
tar -czf ../build-prueba.tar.gz -C public build
scp ../build-prueba.tar.gz <usuario>@<servidor>:
```

En el VPS, como `root`, en una carpeta aparte:

```
mkdir /root/prueba-build
tar -xzf <carpeta_usuario>/build-prueba.tar.gz -C /root/prueba-build --no-same-owner && test -s /root/prueba-build/build/manifest.json; echo $?
rm -rf /root/prueba-build <carpeta_usuario>/build-prueba.tar.gz
```

**Sale:** `0`. **Si no:** se arregla antes del corte (la conexión, el usuario o la compilación).

### 2.10 Después de abrir: la primera semana

**Con el corte el jueves 31:** del viernes 1 al jueves 7; «a la semana», el jueves 7 o el viernes 8 (si el corte fue
el viernes, un día más). El proveedor respalda el VPS el jueves 7 y el 14 al mediodía: el del 7 se lleva el respaldo
de la noche si sigue allí.

**Las tareas programadas se prueban después del corte y antes de encenderlas** (José, 2026-12-30), **nunca sobre
producción**. CA-12 y CA-55 pedían verlas en el ensayo, antes (CAL-41). **Propuesta, pendiente de José:** sobre
`<base_imagen>`, sembrada con datos inventados ([DESPLIEGUE-AWS.md](DESPLIEGUE-AWS.md) §11), en la primera semana
(PA-48).

| Cuándo | Quién | Qué | Si no |
|---|---|---|---|
| El día que José decida, confirmado que se sigue, con la copia verificada y antes del primer cambio que se publique; **no antes del lunes 4** y **no la noche del corte** | José | **COR-08**: PR de su rama a `develop`, ver que el servidor de pruebas despliega, y PR de `develop` a `main`. Antes de abrirlo y de fusionarlo, la comprobación de abajo. Si lleva la línea de una vulnerabilidad aceptada, el diff trae además `docker/produccion/vulnerabilidades-aceptadas.txt` | No se fusiona; lo deciden José y Edwar |
| A la semana | José | Los conteos de §1.9 con `semana`, comparados con los del cierre (CA-18; orden abajo) | Algo escribió en la base original: saber qué antes de cerrar |
| Terminadas las miniaturas | AWS | `programador:pendientes` (solo lee) | No se enciende el programador |
| Después | José o Edwar | Avisar a Coordinación con esas cifras y revisar turnos y novedades desde el 11 de noviembre | No se enciende |
| Antes de encender el programador | AWS | Las tareas programadas probadas fuera de producción (arriba) | No se enciende |
| Después, a más tardar la primera semana | AWS | **Antes,** comprobar que la revisión del programador apunta a la base que quedó en producción (`<base_prod>` o, si se usó, `<base_prod_2>`), no a una base borrada. Después, programador a **una** tarea (tres reglas de §1.5), activar sus cuatro alarmas y ver correr las cuatro (CA-12) | Programador en cero y se revisa |
| Esa semana, antes del primer cambio | José | Pasar el servidor de pruebas a PostgreSQL | No se publica nada más |

```
git fetch origin
git diff --name-status origin/main...origin/develop
```

**Sale:** solo los archivos de COR-08; **nada** en `database/migrations/`.

```
php artisan programador:pendientes
```

A la semana, en el VPS:

```
diff /root/conteos-cierre.txt /root/conteos-semana.txt
```

**Sale:** nada.

El detalle de las tareas está en [DESPLIEGUE-AWS.md](DESPLIEGUE-AWS.md) §9. Mientras no se enciendan no se
cumplen RN-20, RN-25 ni RN-33.

### 2.11 Las copias en el VPS y la constancia

| Copia | Dónde | Cuándo se borra |
|---|---|---|
| Respaldo de la noche del corte | `/root/documenta-respaldos/` (carpeta 0700, archivo 0600) | Al hacer la copia final; si se aborta, al día siguiente |
| Copia final | La misma carpeta | Cumplido el plazo de DOC-32 PA-23 |

Nunca salen del VPS a un equipo personal. El proveedor respalda el servidor completo cada semana, lo guarda
en Estados Unidos unas dos semanas y **el respaldo de la noche entra en él** (pasa por al menos un jueves).
No sirve como vuelta atrás: devuelve todo el servidor y tarda unas 9 horas. La constancia anota: fecha y
quién, qué se borró, que persiste allí unas dos semanas más; que los respaldos automáticos del RDS conservan
lo borrado hasta **14 días**, si la copia manual (no vence sola) lo tiene, y si se sacó un snapshot con una
base temporal creada.

### 2.12 Cierre a las dos semanas

**Con el corte el jueves 31:** el jueves 14 o el viernes 15 de enero (si el corte fue el viernes, un día más). Hasta entonces no entran migraciones a `main`.

Solo si no hubo vuelta atrás. **Quién:** José, con AWS.

1. Al cerrar, los conteos de §1.9 con `final`, comparados con los del cierre (el de la semana ya se hizo,
   §2.10). **Si difieren:** algo escribió en la base original; no se cierra hasta saber qué (CA-18).
2. La copia final:

```
install -d -m 700 /root/documenta-respaldos
umask 077
set -o noclobber
```

```
set -o pipefail
mysqldump --single-transaction --default-character-set=utf8mb4 repository_medellin | gzip > /root/documenta-respaldos/final-<fecha>.sql.gz
echo $?
```

```
set +o noclobber
gzip -t /root/documenta-respaldos/final-<fecha>.sql.gz; echo $?
zcat /root/documenta-respaldos/final-<fecha>.sql.gz | tail -n 1
```

**Sale:** `0`, `0` y «-- Dump completed on …». **Si no:** no se borra nada.

3. Borrar el respaldo de la noche del corte:

```
rm /root/documenta-respaldos/corte-<fecha>.sql.gz
```

4. Dar de baja la base `repository_medellin` del VPS. **La orden no se escribe en este guion:** la decide y
   la da José, con la copia final comprobada. **Las bases de SISPAM y `farmacia` no se tocan.**
5. Retirar los usuarios de MariaDB de la mudanza (§1.11). AWS retira el puente, la identidad de subida del
   VPS y el ambiente de ensayo.
6. José sube el tiempo de vida del DNS. El binlog, según PA-39.
7. Escribir la constancia (§2.11).
