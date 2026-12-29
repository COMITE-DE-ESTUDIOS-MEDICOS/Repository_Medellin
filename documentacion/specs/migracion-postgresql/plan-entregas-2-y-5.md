# DOC-39, entregas 2 «Datos» y 5 «Ensayo, corte y vuelta atrás»: plan

> **Aprobada (lo comunica José, 2026-12-28)**, spec v0.24. Se construye el código y los guiones. Nada de
> este plan autoriza a operar en el VPS, en AWS ni en GitHub: esos pasos los da José, uno por uno.
> Lo que sigue abierto está en §10, y lo que depende de la constitución, en §11. Los pasos de personas
> se citan como `J25-n` (tabla en las tareas), `J-n` (entrega 3) y `J4-n` (entrega 4).
> Puesto al día con la spec v0.25 (F-16: qué frena `main`, §2.5) y con el nombre de la marca de COR-01.
> **Ajustado a la spec v0.26** (2026-12-28), con los huecos que salieron al escribir y revisar el guion del
> corte (CA-05, 18, 49, 56 y 57, PA-37 y PA-56, el flujo a mano y las dos vueltas). José aprobó esos
> ajustes (lo comunica José, 2026-12-28).

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.26: §3, §3 bis, §4, §4-E, §5; PA-09, 12, 26, 37, 38, 39, 43, 50, 51, 52, 53, 55 y 56 |
| Tareas | [tasks-entregas-2-y-5.md](tasks-entregas-2-y-5.md) (prefijos `COP-` y `COR-`) |
| Criterios | Entrega 2: CA-05, 06, 08, 13 a 16, 54. Entrega 5: CA-17 a 20, 23 a 28, 51 a 53, 56 y 57. Del corte: CA-47 y 49. CA-29 y CA-55 son de la entrega 4 |
| Depende de | Entregas 1, 3 y 4 (orden de los PR: 1, PA-36, 3, 4, 2 y 5) |
| Fecha | 2026-12-28 |

Sin migraciones, sin permisos ni Policies, sin acciones de auditoría y sin cambios en
`config/repositorio.php` ni `Componente::REGLAS`. La copia no audita (PA-23): cada una se anota en el
historial de la spec (fecha, quién y filas). Casi todo es operación; el código nuevo es poco (§8).

Marcadores de este plan: `<ruta>`, `<dominio>`, `<base_ensayo>`, `<base_prod>`, `<usuario>`,
`<puente>`, `<bucket>`, `<bucket_pruebas>`. Ninguna contraseña, llave ni dirección se escribe aquí.

## 1. Qué espera el concepto jurídico y qué no

- **Los ensayos no lo esperan** (PA-10, PA-29 y PA-45): los hace José, con copia de producción y fotos
  reales, en la cuenta de AWS aprobada. El clon tampoco espera. Cada ensayo dura hasta 48 horas con los
  datos cargados y al terminar se borra todo, con constancia.
- **PA-18 de DOC-32 sigue en pie** (PA-51): lo escrito por Edwar pone los ensayos después del concepto
  **y de PA-18** (a nombre de quién está la cuenta y con qué presupuesto), y José levantó solo el concepto.
  Antes del primer ensayo con datos reales, José responde (J25-8).
- **El corte y abrir producción siguen abiertos** (PA-26): no se fija fecha sin eso resuelto (J25-20).

Se aparta de lo que Edwar escribió el 2026-12-18; la spec lo anota en «Contradicciones y riesgos».

**Base sintética** (ensayo en seco): se genera fuera de producción con los guiones de
`storage/app/doc39-medicion/`, que no se versionan y están en
`C:\laragon\www\Repository_Medellin_e4` (copiados el 2026-12-28 desde la carpeta de la entrega 1; conteos de «Medido en producción»). La crea José en el
MariaDB del VPS, en horas tranquilas (Q3), para ejercitar el puente. No trae archivos:
`archivos:verificar` **fallará, y es lo esperado**. Su duración es orientativa y no cuenta como ensayo
de PA-40. Ningún sembrador se corre en el VPS de producción.

## 2. Entrega 2: la copia

### 2.1 Camino

**`datos:copiar`, una vez, en la ventana** (PA-24). La herramienta ya está en `develop` y este plan no
le cambia nada.

Lo que ya hace (`app/Console/Commands/CopiarDatos.php`): exige destino vacío y las mismas
migraciones, tablas y columnas; copia en una sola transacción; no copia `migrations`, `sessions`,
`cache`, `cache_locks` ni la cola; ajusta los contadores; verifica filas, huella del contenido de
cada tabla, contadores, fechas futuras y tildes dañadas; termina distinto de 0 si algo difiere;
`--solo-verificar` repite la comprobación.

### 2.2 El puente y el túnel (Q4)

El puente ya existe (pila propia) y el túnel está probado; hoy está apagado. **Lo enciende y apaga
quien administra AWS, cuando José lo pide. El túnel lo abre José, como `root` y con la llave del
túnel.** MariaDB no se abre: la conexión sale del VPS. Sobre el tramo entre la tarea y el puente **se
le pregunta a AWS si puede ir cifrado; si no, se acepta dentro de la red privada.** Si puede, hace falta
un ajuste pequeño de la conexión `copia` en `config/database.php` (hoy no pide TLS para MariaDB).

El comando corre **en una tarea de AWS**, con la imagen de la aplicación (`pdo_pgsql` y `pdo_mysql`,
CA-48; la del ensayo 3 ya trae las dos):

| Conexión | Variables | Apunta a |
|---|---|---|
| Destino (la de la aplicación) | `DB_CONNECTION=pgsql`, `DB_*`, `DB_SSLMODE=require` | RDS, base de Documenta, directo (sin RDS Proxy ni PgBouncer) |
| Origen (`copia`) | `COPIA_DB_CONNECTION=mariadb`, `COPIA_DB_HOST=<puente>`, `COPIA_DB_PORT`, `COPIA_DB_DATABASE`, `COPIA_DB_USERNAME`, `COPIA_DB_PASSWORD` | El MariaDB del VPS, por el túnel |

No se ponen `COPIA_DB_URL` ni `COPIA_DB_CHARSET`. Las contraseñas van en los secretos de AWS.

**Usuarios de MariaDB, con lo mínimo** (los crea José como `root`, Q25; como el túnel sale del VPS,
MariaDB ve la conexión como local y se crean para ese origen):

| Usuario | Permisos | Para qué |
|---|---|---|
| De copia | **Solo `SELECT`** sobre la base de origen | El corte (`repository_medellin`). Con él, ni un error de configuración escribe en el origen (CA-18). **En el ensayo 2, sobre `documenta_clon`:** así se prueba que con solo lectura la copia funciona |
| Del clon | Todos, **solo** sobre `documenta_clon` | Migrar el clon y copiar en el ensayo 1. No alcanza la base real |
| De vuelta | Todos, **solo** sobre `documenta_vuelta` | La vuelta atrás y su ensayo |

### 2.3 La base de destino

- Creada como `cem_app1` (C-27): dueña la cuenta de Documenta, `UTF8`, `en_US.UTF-8`, libc.
- Solo `php artisan migrate`. **Nunca `db:seed`**. La imagen de producción no siembra ni migra al
  arrancar. La del ensayo 3 **migra al arrancar y solo siembra con `SEMBRAR_DEMO=si`**: en un ensayo con
  datos reales esa variable **no se pone**.
- La de los ensayos y la de producción son **bases distintas**. La de producción no se usa para
  ensayar y nadie inicia sesión en ella antes de copiar (el ingreso deja auditoría y `datos:copiar` se
  negaría).
- **`<base_prod>` no recibe `avisos:version` antes de la copia:** crea una fila en `avisos` aunque no
  haya usuarios. El flujo de la entrega 4 solo lo corre con `AWS_ANUNCIAR_VERSION` en `si`, que José pone
  cuando la copia del corte esté verificada (J4-9).
- Se deja además una **segunda base vacía y migrada** (`<base_prod_2>`), por si la primera queda con
  datos.
- La migración de la intercalación apaga el JIT de la cuenta y crea `unaccent`: se comprueba con
  `show jit;` desde una conexión nueva.

### 2.4 Verificación de conteos y sumas

| Qué | Cómo | CA |
|---|---|---|
| Filas y contenido de cada tabla, horas, sí/no con sus tres valores, JSON, coordenadas, textos largos, contadores | `datos:copiar` termina en «Todo coincide». La tabla de conteos se guarda en el informe (sin datos personales) | 54, 13, 15 |
| Conteo y última fecha de cambio del origen: al cerrar el corte (23:02), y se repite **al abrir**, a la semana y al cerrar la vuelta atrás | Consultas de solo lectura del guion, comparadas con las del cierre | 18 |
| Horas, a ojo: marcaciones, derivaciones, CCTV, supervisiones, estadías y auditoría. La muestra completa, **en los ensayos** | Muestra una a una, pantalla contra pantalla (con rangos cerrados, contra producción en solo lectura) | 05 |
| Horas **en el corte**: **una marcación y un registro de auditoría** escogidos antes | Con el VPS abierto, antes de las 23:00, se anota pantalla, fecha y la hora que muestra; antes de abrir se mira la misma pantalla en AWS. Si una no coincide, no se abre. Además, la comprobación de `datos:copiar` (CA-54) | 05 |
| Reportes y cifras de CA-08 lado a lado | **En el ensayo 2** (imagen de producción): dos tareas de la misma imagen, una sobre PostgreSQL y otra con `DB_CONNECTION=mariadb` sobre el clon, mismos filtros. La del ensayo 3 no sirve para la segunda tarea: su arranque espera un PostgreSQL | 08 |
| Primer registro nuevo de cada tabla principal | En el ensayo, a mano, **después** de la verificación | 14 |
| Direcciones, `/t/`, `/d/`, CCTV, un QR impreso y un enlace de carga | En el ensayo, con direcciones de producción y su `APP_KEY` | 06 |
| Migraciones de cero en GitHub y que desplegar no repita ninguna | La parte de GitHub espera a COR-04; `migrate:status` en el ensayo | 16 |

Muestras y capturas con datos personales no salen del ambiente ni entran al informe.

### 2.5 La copia única en la ventana

Mantenimiento sin secreto y cron apagado en el VPS; conteos del origen; respaldo con `mysqldump` que se
queda en el VPS; encender el puente; `migrate:status` en las dos bases;
`php artisan datos:copiar copia --force`; «Todo coincide» o no se sigue; apagar el puente al abrir.

**El corte copia la base real, ya migrada, con `main` desbloqueado** (Q5). `datos:copiar` se niega si
origen y destino no tienen las mismas migraciones; el 2026-12-28 producción tiene 65 y el código de las
entregas, 69.

**Qué frena `main`.** Edwar respondió por escrito el 2026-12-28 (**F-16**, `../../fuentes/2026-12-28-respuesta-edwar-doc35-doc37.md`;
spec, «Nuevo en la 0.25: qué frena `main`»). Sigue bloqueado hasta que se cumplan **las dos**:

| Condición | Qué falta (F-16) | Quién y cuándo (lo comunica José; no es texto de Edwar) |
|---|---|---|
| DOC-35 | **PWD-01, PWD-10 y PWD-12**, en ese orden | Las ejecuta Brandon; José carga las llaves en cada `.env`. Previsto del 28 al 30 de diciembre |
| DOC-37 (no se publica como está) | **CLI-06, CLI-07, los textos, la revisión de `qa` y la verificación en MariaDB y en Pruebas.** Lo demás va en su siguiente versión | Sin fecha |

**Cuántas migraciones pendientes se esperan en un clon se calcula antes de cada ensayo; no es un número
fijo:** migraciones de la imagen que se va a usar menos filas de `migrations` en el origen. Cambia con
lo que publiquen DOC-35 y DOC-37. El 2026-12-28 dan 4 con producción sin desplegar:
`2026_12_07_000001_debe_cambiar_password_en_users` (DOC-35, PWD-02),
`2026_12_16_000001_componentes_creado_por_y_borrado` (DOC-37, CLI-02) y las dos del 2026-12-26
(DOC-39). DOC-37 tiene además `2026_12_17_000001_componente_en_documentos` (en un commit de su rama) y
`2026_12_22_000001_componente_obligatorio_en_documentos` (sin commit): el 2026-12-28 ninguna está en
`develop` ni en `main`. **Si DOC-37 (o cualquier otra spec) publica migraciones que la imagen no tiene,
la imagen se reconstruye antes de copiar.**

El cálculo depende de si ya se desplegó `main` (el ensayo 2 **no espera** ese paso, que no tiene fecha):

| El clon sale de | `migrate:status --database=copia` | Qué prueba |
|---|---|---|
| Producción **antes** de desplegar `main` | Pendientes, solo las que trae la imagen y producción no tiene (el número calculado) | La migración se prueba en el clon |
| Producción **ya migrada** por el despliegue | **Ninguna** pendiente | Además, la base que dejó el despliegue: la que se copia en el corte |

En los dos casos se anota el número esperado **antes** de mirar (migraciones de la imagen menos filas de
`migrations` en el origen). Si sale otro, o sale una que el origen tiene y la imagen no, parar.

## 3. El clon (PA-49)

**Vive en el mismo MariaDB del VPS**, como base `documenta_clon`: misma versión, intercalación y zona
horaria, el puente ya llega ahí y no sale ningún dato hasta la copia. **No se instala código en el
VPS:** el clon se migra desde la tarea de AWS. Lo hace José (Q6). **Cuenta como el primer ensayo**
(Q8); **el segundo copia de otro clon, sin detener producción** (Q20).

| Paso | Qué | Ojo |
|---|---|---|
| 1 | Elegir el momento: horas tranquilas y, **como propuesta, sin cruzar un jueves al mediodía** (abajo). Disco libre (la base pesa unos 132 MB) y sin tareas pesadas de las otras aplicaciones | MariaDB compartido |
| 2 | `CREATE DATABASE documenta_clon` con `utf8mb4` y `utf8mb4_unicode_ci` | La corre José |
| 3 | `mysqldump --single-transaction --default-character-set=utf8mb4 repository_medellin \| mysql documenta_clon`, como `root` por socket. Si pide contraseña, con `--defaults-extra-file` de `root`, 0600, fuera de la web y borrado al terminar | **Sin `--databases` ni `--all-databases`:** meterían un `USE repository_medellin` y se escribiría sobre la base real |
| 4 | Pasada de archivos a mano, **después** del volcado: así todo archivo que el clon nombra está en el bucket | La pasada nocturna no está instalada (PA-43) |
| 5 | Quien administra AWS, a orden de José y con el cambio revisado, copia las fotos al `<bucket_pruebas>` (unos 50 GB) | Q9 y Q26 |
| 6 | Crear el usuario del clon; pedir el puente; abrir el túnel | |
| 7 | En la tarea de AWS: destino `<base_ensayo>` vacía y migrada | La imagen del ensayo 3 lo hace al arrancar |
| 8 | `php artisan migrate:status --database=copia` | **Pendientes, las calculadas antes de este ensayo según §2.5** (imagen menos origen; 0 si producción ya recibió todo lo que trae la imagen). Si sale otra cosa, parar |
| 9 | `php artisan migrate --database=copia --force` | Las dos de PostgreSQL no hacen nada en MariaDB, pero quedan anotadas: es lo que pide la copia. Sin pendientes, no hace nada |
| 10 | `php artisan datos:copiar copia --force` | Cronometrar. En el ensayo 2, con el usuario de solo lectura |
| 11 | Verificaciones de §2.4 y rapidez (§4.1 bis) | |
| 12 | **Borrar, a las 48 horas como mucho** (§3.1) | |

### 3.1 Borrado y constancia (CA-20, CA-51)

Al terminar cada ensayo: `documenta_clon`, `documenta_vuelta` y la sintética, las que existan; sus
usuarios; `<base_ensayo>`; las fotos y **sus versiones** en `<bucket_pruebas>`; los secretos
`COPIA_DB_*` y **el de la `APP_KEY`**; los registros de CloudWatch del ensayo y las instantáneas
manuales que se hayan tomado; puente apagado.

**Lo que el borrado no alcanza, y la constancia anota** (fecha, quién y además):

- **RDS:** sus respaldos automáticos duran **14 días** (dato de AWS, 2026-12-28): la base borrada sigue en
  ellos hasta 14 días; basta borrarla y anotar hasta qué fecha (Q7).
- **RDS, copia manual:** hay 1 y **no vence sola**. La constancia anota su fecha y si tiene la base
  borrada. La instancia es compartida con PQRSD: no se borra sin que lo decida quien administra AWS. Las
  instantáneas manuales que se tomen para un ensayo sí se borran (arriba).
- **VPS:** el proveedor respalda cada semana el servidor completo (Documenta, `farmacia` y `sispam2`
  juntos) y guarda las copias en Estados Unidos, unas dos semanas (Q22). **Una base temporal que exista
  un jueves al mediodía queda en ese respaldo unas dos semanas**, aunque ya se haya borrado. Restaurar
  uno tarda unas 9 horas y devuelve todo el servidor: **no sirve como vuelta atrás de la mudanza.**
- Comprobar que el binlog, filtrado a `repository_medellin`, no anota el clon.
- **Snapshots manuales:** hoy no hay ninguno (el del 23 de diciembre ya no aparece). José saca uno antes
  de cada noche que toque producción (§4.2). Es del servidor completo. **Propuesta del arquitecto,
  pendiente de José (PA-52), que él no ha dicho:** no sacarlo mientras exista una base temporal con datos
  reales (se borra antes). Si aun así se saca, la constancia lo anota.

**Propuesta para José (no decidida):** crear las bases temporales del VPS (sintética, clon y
`documenta_vuelta`) después del jueves al mediodía y borrarlas antes del jueves siguiente, con margen
(por ejemplo, solo entre viernes y miércoles; falta confirmar en qué zona horaria es ese «mediodía»).
Con ensayos de 48 horas como mucho, cabe. Si no se puede, la constancia lo anota.

## 4. Entrega 5: ensayo y corte

### 4.1 El clon de pruebas en AWS (CA-51, CA-52)

| Condición | Cómo |
|---|---|
| Sin cron | El programador de la entrega 4 queda en cero. **Única excepción:** el rato vigilado de J4-7, con datos inventados, nunca con la copia real (CA-12) |
| Sin correo | Documenta no envía correo |
| Sin escribir en Authentik | La tarea lleva **solo** el identificador y el secreto de cliente. **No** lleva `AUTHENTIK_API_TOKEN` ni `AUTHENTIK_PASSWORD_TOKEN`. Authentik no se toca (Q24) |
| Solo quien prueba | El balanceador admite solo sus direcciones; entran por el archivo `hosts` |
| Ni la base ni el bucket definitivos | `<base_ensayo>` y `<bucket_pruebas>`; el rol no alcanza el real |
| Fotos reales | Copia temporal al bucket de pruebas; se borran al terminar (Q9) |
| Llave de la aplicación | En el ensayo real, la `APP_KEY` de producción, en un secreto propio del ensayo, cargada por José a mano, con el detalle de errores apagado, y retirada al terminar (Q10) |

**Ingreso y celular.** El ingreso con Authentik se ensaya en `<dominio>` por `hosts`, con la dirección de
retorno de hoy. El celular, por un **subdominio de ensayo** que José crea en Hostinger (con su
certificado, validado por DNS), **en la vía pública** (marcar por el enlace no pide Authentik): solo para
esa prueba el clon pone `APP_URL` en el subdominio, se generan los QR desde el clon y el celular usa una
red admitida. **Un QR impreso de la calle apunta a producción: en el ensayo no se escanea ninguno.**

**Con la imagen del ensayo 3** (`docker/ensayo/LEEME.md` de la rama `ensayo/aws-3`): balanceador a
`/health` (la de producción usa `/up`); `DB_SSLMODE=require`; sin `SEMBRAR_DEMO`; 2 GB de memoria como
mínimo; toda orden con `entrypoint.sh php artisan …`; confía solo en la red escrita en `bootstrap/app.php`
de esa rama. **Como migra al arrancar, se enciende con las reglas de §4.3 bis**, también en los ensayos.

#### 4.1 bis. Los dos ensayos y la semana de PA-40

| Ensayo | Imagen | Origen | Producción | Datos cargados |
|---|---|---|---|---|
| En seco (J25-7) | La del ensayo 3 | Base sintética | No se detiene | Sin datos reales |
| Real 1 (J25-9) | **La del ensayo 3** (Q16) | Clon 1 | No se detiene | Hasta 48 h |
| Real 2 (J25-12), procedimiento final | **La de producción** (entrega 4) | **Clon 2** (Q20) | No se detiene | Hasta 48 h |

**La semana de CA-24** cuenta «desde el ensayo con la imagen del ensayo 3» (Q16). **Interpretación del
arquitecto, que José debe confirmar:** desde el ensayo **real 1**, no desde el ensayo en seco, que usa la
misma imagen pero no lleva datos reales. Los datos se borran tras cada ensayo (Q21): entre uno y otro la
semana corre sin ellos.

**Lo que ningún ensayo prueba:** la copia desde la base viva ni el mantenimiento largo del servidor viejo.
La producción migrada por el despliegue **solo se prueba si el ensayo 2 se hace después de desplegar
`main`** (§2.5); si va antes, se ve por primera vez en la ventana (lista previa y `migrate:status`). El
usuario de solo lectura se prueba en el ensayo 2 contra el clon (§2.2).

La imagen de producción del ensayo 2 sale de la rama de la entrega 4 (`ensayo/aws-4`, J4-7), **sin
desplegar a `main`**. La del corte es la del commit de `main` (§4.2).

**Rapidez (CA-13, PA-46), en los dos ensayos reales:**

- **Qué:** documentos y carpetas, auditoría, personas de campo, marcaciones, «En turno», derivaciones,
  supervisión, usuarios, Seguridad CCTV, Usuarios HC y las tablas con buscador; cada una con un término
  de muchas coincidencias, uno de pocas y uno de ninguna; mediana de cinco; PostgreSQL con `show jit;`
  en `off`.
- **Límite:** 1 s en AWS. Lo que pase se compara con MariaDB y José decide con las dos cifras.
- **Cómo se mide MariaDB sin segunda instalación:** **la misma consulta** en las dos bases: en MariaDB,
  con su cliente en el VPS sobre el clon (José); en PostgreSQL, desde la tarea de AWS. Las consultas de
  cada pantalla salen del guion (COP-01), capturadas en local. **Nunca por el puente.** Compara
  consultas, no pantallas completas: José lo confirma (§10).

El informe lleva fechas, resultado, duración de la copia y de la última pasada, cifras e incidentes, sin
datos personales.

#### 4.1 ter. Las dos vueltas atrás (Q19; CA-19, CA-53)

| Vuelta | Cómo se ensaya | Qué se toca en producción |
|---|---|---|
| Antes de abrir | `down` y `up` de un minuto, de noche, y comprobar que funciona (J25-13), en una noche propia, comprobando antes que no hay un despliegue en curso (§4.3, 23:00). **Propuestas, pendientes de José:** sacar snapshot del VPS antes (PA-53) y no sacarlo con bases temporales creadas (PA-52); se deciden en J25-3 (§4.2). **La marca no se prueba aquí** (abajo) | Solo mantenimiento |
| Después de abrir, los datos | De PostgreSQL (ensayo) a `documenta_vuelta`, y «Todo coincide». **Sin segunda instalación** | Solo la base aparte |
| Después de abrir, los archivos | **Propuesta para PA-50**, abajo | Una carpeta aparte, fuera de la web |

Queda sin ensayar: apuntar el `.env` del VPS a `documenta_vuelta`, igualar el código y reabrir.

**La marca de COR-01 (`/etc/documenta/no-desplegar`) se prueba en el servidor de pruebas, nunca en
producción** (J25-14): con las entregas ya en `develop` y sin un despliegue de pruebas en curso (GitHub y `pgrep -af bin/deploy.sh`), se pone la marca, se corre `bin/deploy.sh`, se ve que se detiene sin tocar nada y se
quita. Si la comprobación fallara, lo que corre es un despliegue de pruebas; en producción sería un
despliegue completo, con `migrate`. En producción, la noche del corte solo se comprueba que el archivo
de marca está (`ls`), sin llamar al guion.

**PA-50, cómo cumplir CA-53.** Con `bin/bajar-archivos-s3.sh` (COR-02), que baja **solo lo escrito en el
bucket desde un instante**:

1. En el ensayo, terminada la copia de fotos al bucket de pruebas, se anota el instante y se crean en la
   aplicación del ensayo unos documentos y fotos **inventados**.
2. Se copian los datos a `documenta_vuelta`.
3. Con José presente, AWS crea una **identidad temporal de solo lectura sobre `<bucket_pruebas>`** (listar,
   leer y descifrar).
4. En el VPS, como `www-data`, se bajan a una carpeta aparte los archivos desde el instante anotado: son
   los inventados, **ningún dato real queda en el disco del VPS**.
5. El guion comprueba contra la lista sacada de `documenta_vuelta` (ruta y tamaño de lo creado desde el
   instante) que están todos. Se borran la carpeta, la base y la identidad.

**La lista** la saca José en el VPS, con el cliente de MariaDB, con una consulta que escribe y prueba
COR-02 (`documento_versiones`, `recepciones`, `usuario_hc_fotos` y `cierres`). Ojo con la hora: la base
guarda la de Bogotá y el bucket, UTC; el instante se anota una vez y se convierte.

**Cómo llega el guion al VPS**, antes de que las entregas estén en `main`: José lo copia desde su equipo
a una carpeta temporal de `root` fuera de la web, con permiso de lectura y ejecución para `www-data`, lo
corre desde ahí y la borra al terminar. No se hace `git pull` ni se toca el código publicado. Por eso el
guion no depende de dónde esté ni del código de la aplicación. `aws` debe estar instalado en el VPS.

**Pendiente de José:** su respuesta a Q14 limita la identidad a una vuelta real. Si no la acepta para el
ensayo, hay que cambiar CA-53 y la bajada queda sin ensayar contra S3.

### 4.2 Antes de la noche

| Cuándo | Qué |
|---|---|
| **Antes de la primera noche que toque producción** | **José decide PA-52** (sacar o no el snapshot con bases temporales) **y PA-53** (si la noche del `down`/`up` lleva snapshot). Se deciden en J25-3; si el paso a `main` llega antes, PA-52 se decide antes de J25-15 |
| **Antes del primer ensayo** | **PA-12, zona horaria de la aplicación en producción** (J25-2): sin ella no se puede comprobar CA-05 y, si la tarea de AWS usa otra, todas las horas salen corridas |
| Antes del primer ensayo con datos reales | **PA-51** (DOC-32 PA-18): a nombre de quién está la cuenta y con qué presupuesto (J25-8). **Propuesta, pendiente de José:** también **PA-54** (los registros de la base en RDS frente a §10 de la spec; ver `plan-entrega-4.md` §11) |
| **Noche del paso a `main`** (J25-16), antes de fusionar | **PA-52 decidida. José saca a mano un snapshot del VPS y comprueba que aparece** en la lista del proveedor (J25-15). Sin verlo, no se fusiona |
| Al fijar la fecha (J25-20) | **CA-49 y PA-37** (§4.2 bis); **PA-56 resuelta** (quién comprueba lo de componentes que CA-27 pide; CA-27 está parcial); **PA-26 resuelta** para el corte; `main` desbloqueado y la base real migrada (Q5); los dos ensayos hechos y la vuelta ensayada (CA-19); PA-12 (conexiones), PA-09 y CA-26 escritos; CA-27; **PA-43 decidida** (J25-18); PA-52 decidida |
| Una semana antes | José baja el tiempo de vida del DNS en Hostinger (**falta saber el valor actual**) y anota el registro actual; certificado de `<dominio>` emitido en el balanceador; `<base_prod>` creada, migrada y vacía; `APP_KEY` cargada; usuario de solo lectura, **y al crearlo su clave va al secreto `COPIA_DB_PASSWORD`** (los secretos `COPIA_DB_*` se borran tras cada ensayo, §3.1); identidad de subida ampliada a `usuarios-hc/*` y `cierres/*` (P-1 del plan de la entrega 3); `<base_prod_2>` lista; `bin/deploy.sh` con la comprobación de la marca ya en el VPS (**`/etc/documenta/no-desplegar` todavía no se crea**); fecha de vencimiento del certificado del VPS; quitar del rol de despliegue la rama de ensayo |
| La semana antes | Pasadas de archivos (a mano, o cada noche según se resuelva PA-43), para que la última sea corta |
| La semana antes | **Propuesta, pendiente de José:** probar el puente, el túnel y el usuario de solo lectura del corte (abajo) |
| La semana antes | José prueba el camino de `public/build/` del guion §2.9, sin tocar producción más de lo que diga el guion |
| A más tardar el día anterior | **Desplegar en AWS el commit de `main`** (constitución VIII): José corre `aws.yml` a mano sobre `main`, con `AWS_ANUNCIAR_VERSION` y `AWS_URL_PUBLICA` sin poner. Con COR-09 en `main` termina en verde también con el servicio en 0; §4.2 ter dice cómo se comprueba el commit. **Es la imagen del corte:** se revisa ese día y no se reconstruye |
| El día antes | Aviso por la campana (CA-17). Coordinación confirma que en la ventana nadie marca |
| El día, antes de las 23:00 (VPS abierto) | José escoge una marcación y un registro de auditoría y anota pantalla, fecha y **hora que muestra el VPS**, sin nombres ni cédulas (CA-05). Sin las dos anotadas no se pone el VPS en mantenimiento |
| El día | Nada se fusiona a `main`; el paso del servicio a producción se hace en la ventana (22:15) |
| **Noche del corte**, antes de las 22:15 | **PA-52 decidida.** (J25-23) **José saca a mano un snapshot del VPS y comprueba que aparece.** Sin verlo, no se empieza. Va **además** del respaldo propio de las 23:02 |

**El certificado del VPS.** Con el DNS apuntando a AWS puede no renovarse solo. Si vence dentro de las dos
semanas, se renueva antes de cambiar el DNS: un certificado vencido frena la vuelta.

**El respaldo del proveedor.** El corte es de noche y el respaldo propio se queda en el VPS hasta el
cierre (§5.3): **pasará por al menos un jueves** y entrará en el respaldo semanal. No se puede evitar; se
anota al borrarlo.

**Propuesta, pendiente de José: estrenar el camino del corte antes de la noche.** Encender el puente, abrir
el túnel y, en una tarea suelta con las variables de la copia, correr **solo**
`php artisan migrate:status --database=copia` (lee la tabla `migrations`, sin datos personales); cerrar el
túnel y apagar el puente. Evita descubrir a las 23:05, con el VPS cerrado, que el puente, el túnel, la clave o
el permiso fallan.

| Costo | Riesgo |
|---|---|
| Un rato de José y de quien administra AWS, y el puente encendido ese rato | Abre antes del corte un camino de AWS a la base real con un usuario que **puede leerla entera**: una orden equivocada (`datos:copiar --force`) llevaría datos reales a AWS antes de tiempo, con PA-26 abierta para el corte. Por eso, solo esa orden y revisada antes. Con solo lectura, no puede escribir en el origen |

No mide la duración de la copia ni reemplaza la comprobación de las 23:05.

#### 4.2 bis. Condiciones antes de abrir: CA-49 y PA-37

| Condición | Qué se pide | Cuándo | Si no |
|---|---|---|---|
| **CA-49** | Ninguna vulnerabilidad alta o crítica de la imagen sin atender o sin aceptar por escrito (Inspector). Las altas las acepta José, con razón y fecha; las críticas, además Edwar | Antes de J4-7 (el flujo se detiene sin eso), antes del commit final de `main`, en la lista previa de las 22:45 y en la decisión de las 23:45 | El flujo no migra ni despliega; no se abre |
| **PA-37** | Edwar fija cuánto del presupuesto es de Documenta, con alerta de gasto, y acuerda con PQRSD las ventanas de mantenimiento, el límite de conexiones y cómo se restaura una base sin tocar la otra | Antes de J4-4 (J25-10) y, en todo caso, antes de fijar la fecha | No se fija la fecha ni se abre |

**Lo que ya se sabe (2026-12-28).** Inspector dio en la imagen del ensayo 3 **0 críticas y 20 altas, todas
de paquetes de Debian sin arreglo publicado**: `krb5` 11, `sqlite3` 6, `git` 2 y `liberror-perl` 1. La de
producción no trae `git` ni `liberror-perl`; **sí `krb5` y `sqlite3`**, así que se espera que el flujo se
detenga hasta que se acepten. José las aceptará por escrito cuando salga la lista de la imagen de
producción (spec 0.26); **todavía no están aceptadas**. La cifra de la imagen de producción la da Inspector sobre ella (J4-7),
no se copia de la del ensayo. La aceptación es una línea por identificador en
`docker/produccion/vulnerabilidades-aceptadas.txt`, que escribe quien firma o con su respuesta escrita.
**Va dentro del commit:** tiene que estar en `main` antes de correr el flujo del día anterior.

**La noche del corte.** La imagen se construye y se revisa **el día anterior**; **esa noche no se
reconstruye** ni se corre el flujo. **No se abre sin aceptación escrita.** Si Inspector muestra una que no
estaba aceptada, **«no se abre»** quiere decir: **antes de las 23:00**, con el VPS todavía abierto, **no se
empieza**; **después**, **se vuelve atrás** (§5.1).

| Qué aparece | Qué se hace |
|---|---|
| Alta nueva del sistema base y sin arreglo publicado | José puede aceptarla por escrito esa noche |
| De un paquete de la aplicación y con arreglo publicado | No se abre |
| Crítica | No se acepta esa noche: no se abre |
| Alta de la aplicación sin arreglo, o del sistema base con arreglo | **PA-55, abierta. Mientras tanto, no se abre** |
| Cualquier otro caso | No se abre |

**Lo aceptado esa noche tiene que entrar después en `vulnerabilidades-aceptadas.txt` por un commit**, o el
siguiente flujo se detiene.

| Qué | Quién y cuándo |
|---|---|
| La aceptación escrita (identificador, razón, firma y fecha) | José, esa noche, antes de abrir |
| La línea y el commit | José, o quien él pida con su respuesta escrita: al día siguiente, en su rama y por PR a `develop` |
| Llegar a `main`, si se abrió | **Propuesta del arquitecto, pendiente de José:** en el mismo PR de `develop` a `main` que lleva COR-08 (§4.7), como única excepción a «solo COR-08». Así no se toca el VPS: esa fusión ya no lo publica. Nunca después de COR-08 |
| Llegar a `main`, si se volvió atrás | Antes de correr otra vez el flujo |

Si hay que correr `aws.yml` antes de COR-08, la línea va primero en ese commit.

#### 4.2 ter. Correr `aws.yml` a mano el día anterior

Leído en el archivo, no ejecutado. El flujo parte de la **última revisión de cada familia** (no de la que
el servicio esté usando), le cambia solo la imagen, **corre `migrate --force` en una tarea suelta contra la
base de esa revisión** y actualiza los dos servicios sin tocar cuántas tareas tienen.

- **`AWS_URL_PUBLICA` sin poner** hasta que el DNS apunte a AWS: antes, el `/health` del flujo le preguntaría
  al VPS.
- **Antes:** AWS dice a qué base apunta la última revisión del web. Tiene que existir: **`<base_prod>`**,
  que además necesita las migraciones de ese commit. El flujo no migra `<base_prod_2>`: AWS corre en ella
  el mismo `migrate --force` como tarea suelta. Nunca la de un ensayo ya borrada.
- **Con COR-09 en `main`** (CA-57): con el web en 0 **antes y después de esperar** termina **en verde**, sin mirar el
  balanceador ni pedir `/health`, y comprueba que el servicio quedó apuntando a la versión nueva. Con el web encendido, como
  hoy. Si no puede saber cuántas tareas hay, falla. **Verde con 0 tareas no prueba que la tarea arranque.**
- **Si COR-09 todavía no está** en el `main` que se corre: con el web en 0, `Migrar` y `Actualizar los
  servicios` pasan y el flujo **termina en rojo** en «Esperar y comprobar la version en servicio», con «El
  balanceador no ve sanas las tareas.».
- **Cualquier otro rojo no se da por bueno:** se comprueba el commit, como abajo. «No se pudo saber cuántas
  tareas pide el servicio web» puede salir con el commit ya desplegado; con una alta sin aceptar, el flujo se
  detiene antes de migrar.
- **Comprobar el commit** (AWS, solo lectura; las respuestas traen identificadores de la cuenta y no se
  copian a informes): `aws ecs describe-services` da, para el web y el programador, **un solo despliegue**
  y su revisión; `aws ecs describe-task-definition` de esa revisión da la imagen, cuya etiqueta es **el
  commit completo de `main`**.

### 4.3 La ventana, minuto a minuto

Franja de PA-38: 23:00 a 03:00 (30 a 60 minutos sin escritura). **Los minutos son una previsión: se
reemplazan por los del segundo ensayo.** Todas las horas son de Colombia; el VPS está en UTC.

| Hora | Dónde y quién | Qué | Si falla |
|---|---|---|---|
| Antes de las 22:15 | José, en el panel del proveedor | Snapshot manual del VPS sacado y **visible en la lista** (J25-23), sin bases temporales creadas (propuesta, PA-52) | No se empieza |
| 22:15 | AWS (quien administra, a orden de José) | **Pasar el servicio de ensayo a producción:** `<base_prod>`, bucket real, `APP_URL=https://<dominio>`, secretos de producción, balanceador con `/up`, programador en cero. La imagen ya es la del commit de `main`. En la ventana no se corre el flujo. **En pasos separados (§4.3 bis):** web en 0, revisión nueva y comprobar un solo despliegue. **Comprobar que el secreto `COPIA_DB_PASSWORD` está puesto, sin mostrar su valor.** **Todavía no se sube** | No se empieza |
| 22:30 | AWS (quien administra, con José) | Con el web en 0, `php artisan down --secret=<palabra>` en una tarea suelta de la revisión nueva, **antes de que nadie pueda entrar**. **Después, en otro paso, subir a una tarea** (§4.3 bis) | No se sube ni se empieza. Con una segunda tarea, detener todo |
| 22:45 | José y AWS | Lista previa: sin despliegues ni pasada en marcha, puente listo y **destino vacío** (`avisos` incluida); `AWS_ANUNCIAR_VERSION` sin poner; nadie ha entrado ni corrido comandos que escriban (J4-9); en AWS corre el commit de `main`; **CA-49:** Inspector de esa imagen sin altas ni críticas sin aceptar (lo nuevo, con la regla de la noche, §4.2 bis); **PA-37** escrita | Sin CA-49 o PA-37, no se empieza. Destino con datos: `<base_prod_2>`, **repitiendo desde las 22:15**; si tampoco está vacía, no se empieza |
| 23:00 | VPS (José) | **Antes del `down`, que no haya un despliegue en curso** (GitHub: ningún «Desplegar» corriendo ni en cola; VPS: `pgrep -af bin/deploy.sh` sin salida): la marca solo se mira al arrancar y uno en marcha reabriría el sitio. `php artisan down --retry=60`, sin `--secret`. **Ya en mantenimiento, poner la marca** (`/etc/documenta/no-desplegar`) **y comprobarlo otra vez**; si apareció uno, esperar a que termine y repetir el `down`. Apagar el cron de la pasada, si está instalado, y confirmar que el de Documenta sigue apagado. Esperar a que terminen las peticiones abiertas | §5.1 |
| 23:02 | VPS (José) | Conteos y últimas fechas del origen (CA-18) y respaldo (§5.3) | §5.1 |
| 23:03 | VPS (José) | **Última pasada** de archivos (como se resuelva PA-43), en paralelo con la copia | Repetir; si no termina, §5.1 |
| 23:05 | AWS y José | Encender el puente, abrir el túnel, `migrate:status` en las dos bases | §5.1 |
| 23:07 | AWS | **Primero sin `--force`** (`php artisan datos:copiar copia`): muestra origen y destino, pregunta y, sin terminal, se cancela sola; José lee las dos líneas. Solo si están bien, con `--force`. Usuario de solo lectura | |
| 23:17 | AWS | **Decisión 1:** «Todo coincide». Se guarda la tabla de conteos | Una repetición sobre `<base_prod_2>`, **volviendo a poner el mantenimiento antes de subir el servicio** (abajo); si no, §5.1 |
| 23:17 | José | Con «Todo coincide», `AWS_ANUNCIAR_VERSION` en `si` (J4-9) | No frena el corte |
| 23:18 | AWS (quien administra, a orden de José, con el cambio revisado antes; Q26) | **Encender `DocumentaFotosReales`:** el rol de la tarea queda con leer, escribir y borrar en el bucket real, con la llave de cifrado | §5.1 |
| 23:20 | AWS, con el rol de la tarea (PA-42) | `php artisan archivos:verificar`: 0 faltantes, 0 de otro tamaño, sin filas sin ruta. **Y el conteo** de CA-47: archivos en las tres carpetas del VPS frente a objetos en el bucket, anotados | Otra pasada y repetir; si no, §5.1 |
| 23:25 | AWS, por `hosts`, con la palabra | Recorrido: entrar (formulario y Authentik), documentos y carpetas, archivos viejos y del día, buscar «pena», marcaciones, derivaciones, CCTV, supervisión y un Excel, auditoría. **La hora a ojo (CA-05):** la misma marcación y el mismo registro de auditoría anotados antes, en la misma pantalla; las dos tienen que coincidir. Sin crear casos ni marcas | §5.1 |
| 23:45 | José | **Decisión 2: abrir o volver. A más tardar a la 1:00 a. m. (hora de Colombia)** (Q11). Para abrir: las dos horas coinciden, CA-49 (§4.2 bis) y PA-37 | §5.1 |
| 23:47 | José, en Hostinger | Cambiar el registro de `<dominio>` para que apunte al balanceador, con AWS todavía en mantenimiento | Devolver el registro anotado |
| 23:50 | Celular (José) | Leer un QR real impreso: debe llegar a AWS | §5.1 |
| 23:55 | AWS (quien administra, con José) | **Abrir** (`php artisan up`), solo con CA-49 y PA-37 cumplidas (§4.2 bis). El VPS **queda en mantenimiento y con la marca** | Desde aquí, §5.2 |
| 00:00 | AWS y José | **Repetir en el VPS los conteos del origen («al abrir», CA-18)** y compararlos con los de las 23:02. **Arrancar a mano `miniaturas:generar`** (Q13). Apagar el puente. **Apagar la alarma de la pasada** (CA-55). Anotar inicio, fin, filas y quién (PA-23) | Si la alarma no se apaga, avisa en falso |

La entrega 4 guarda el mantenimiento en la base (`APP_MAINTENANCE_DRIVER=cache`): vale para todas las
tareas y no cuenta para el «destino vacío». Quien prueba entra con la palabra, **solo después de la
decisión 1**.

**La corrida sin `--force` solo se frena con `APP_ENV=production`**, que la imagen de producción fija al
arrancar. **Con otra imagen o sin esa variable no pregunta y copia:** antes se revisan las variables.

**El mantenimiento vive en la base, así que cambiar de base lo levanta.** Para repetir sobre
`<base_prod_2>`: web en 0; revisión nueva con esa base; `php artisan down --secret=<palabra>` en una tarea
suelta **de esa revisión**; comprobar un solo despliegue en la revisión nueva; en otro paso, subir a una
tarea (§4.3 bis). Vale cada vez que se cambie la base del servicio con el sitio cerrado.

#### 4.3 bis. Encender el servicio en ECS (ensayo, corte y vuelta; CA-56)

**Lo que pasó (lo comunica José, ensayo 3, 2026-12-28):** AWS cambió la imagen y subió el web de 0 a 1 en
el mismo paso; ECS encendió también una tarea de la revisión anterior, que llegó primero a la base vacía,
migró y sembró, y la nueva falló al migrar. **Reglas** (spec §4; las aplica quien administra AWS y se anotan
con hora y resultado):

1. **Nunca cambiar de versión y subir de 0 en el mismo paso.**
2. **Antes de subir:** un **solo despliegue**, que apunte a la **revisión nueva**, sin tareas corriendo ni
   pendientes. Si no, se queda en 0.
3. **Si al encender desde 0 aparece una segunda tarea, detener todo** (web en 0). Vale solo ahí: con el
   servicio ya encendido, dos tareas a la vez son lo normal de un relevo. Si tocó la base, o no se puede
   asegurar que no, se recrea (en el corte, `<base_prod_2>`) y se repite desde el principio.

Valen para los ensayos (J25-5, 7, 9, 11 y 12), el corte (J25-24), volver a subir en cualquiera de las dos
vueltas y encender el programador (J25-25).

**`aws.yml` frente a estas reglas** (leído, no ejecutado):

| Servicio | Qué hace el flujo | Cumple |
|---|---|---|
| En 0 | Solo cambia la revisión: nunca fija cuántas tareas. No enciende nada | La 1, sí. La 2: espera a que el servicio quede estable (un solo despliegue) y comprueba la revisión (con COR-09, en verde; §4.2 ter), y **la comprobación antes de subir la sigue haciendo AWS** (CA-57) |
| Encendido | Cambia la revisión con el servicio atendiendo: ECS tiene a la vez la tarea anterior y la nueva hasta que la nueva está sana | No sube de 0, así que la 1 no se rompe. **La regla 3 no aplica:** dos tareas son el relevo. Depende de que la imagen de producción no migra ni siembra al arrancar y de que cada migración sirva a la versión anterior. No vigila cuántas tareas aparecen |

Con la imagen del ensayo 3, que sí migra al arrancar, el flujo no se usa: ahí las tres reglas son a mano.

### 4.4 La pasada de archivos y PA-43

`docs/ARCHIVOS-S3.md` tiene la pasada y sus trampas. `archivos:verificar` corre **desde AWS con el rol de
la tarea** (PA-42 y Q15). **La pasada nocturna no se instala todavía:** antes, José quiere comparar lo
construido con correrla como `www-data` (PA-43). La comparación:

| | **`root`, con copia del guion fuera de la web** (ARC-13) | **`www-data`, llave propia que solo sube, sin seguir enlaces** |
|---|---|---|
| Si toman la web | No cambian lo que `root` ejecuta. Queda el riesgo del enlace puesto entre la comprobación y la subida: podría subirse un archivo de `root`, incluida la llave | Se puede leer la llave y con ella subir o pisar objetos (el bucket conserva la versión anterior); no leer ni borrar. Un enlace solo expone lo que `www-data` ya lee |
| Qué hay que construir | Nada | La pasada de hoy usa `aws s3 sync`, que **necesita listar**: una llave que solo suba pide cambiar cómo sube (saber qué ya está sin preguntarle al bucket), además del lugar del registro y del candado |
| Instalación | Cron y llave de `root` | Cron y llave de `www-data`, fuera de la carpeta pública |

Las dos necesitan el permiso de publicar la señal de CA-55. Si José elige `www-data`, es una tarea nueva
de backend sobre el guion, antes de instalar.

### 4.5 El cambio de DNS (Q12)

Lo administra y lo cambia **José, desde Hostinger**. Se anota el registro actual antes de tocarlo (es lo
que se devuelve en una vuelta). **Falta el tiempo de vida actual.** `<dominio>` es un subdominio, así que
puede apuntar al nombre del balanceador (CNAME). Quien tenga la dirección vieja en caché ve el
mantenimiento del VPS. Los QR y `/t/`, `/d/` no cambian. El tiempo de vida se sube al cerrar la vuelta
atrás (C-10).

### 4.6 Las tareas programadas (PA-48)

Se construyen en la entrega 4 y se encienden **después del corte, a más tardar la primera semana**.
Abrir no espera a CA-12.

1. Apenas se abre, `php artisan miniaturas:generar` a mano (C-14, Q13). Puede tardar horas; no va en la
   ventana. Mientras, un Excel con fotos las genera al vuelo y puede pasar del tiempo del balanceador
   (120 s desde el 18 de diciembre; qué ZIP o Excel cabe en ese tiempo no se ha medido, PA-30).
2. `php artisan programador:pendientes` y aviso a Coordinación, José o Edwar por su canal de siempre;
   revisar turnos y novedades desde el 11-nov (PA-32).
3. Encender el programador, con las reglas de §4.3 bis, y ver correr las cuatro (CA-12).

Mientras tanto no se cumplen RN-20, RN-25 ni RN-33.

### 4.7 El servidor viejo y los despliegues (CA-53)

Hoy cada fusión a `main` despliega al VPS y `bin/deploy.sh` termina con `php artisan up` aunque falle.
Además, antes de llamar al guion, `deploy.yml` ya hizo `git reset --hard` y `rsync --delete public/build/`.

| Cambio | Cuándo se fusiona | Cuándo actúa |
|---|---|---|
| `bin/deploy.sh` se detiene si existe la **marca**, `/etc/documenta/no-desplegar` (un archivo de `root` fuera del repositorio), antes de su `trap` y de tocar nada (COR-01) | Antes del corte, con las entregas. Sin marca no hace nada | Desde que se pone la marca |
| **En un solo PR:** `aws.yml` gana el disparo por `push` a `main` y `deploy.yml` deja de publicar `main` en el VPS; `develop` sigue igual (COR-08) | **Después de abrir**, confirmado que se sigue. **Se construye antes, pero no se fusiona** | Desde esa fusión |

**El camino de COR-08 frente a la constitución VIII** (`main` se ve antes en pruebas). COR-08 **no entra a
`develop` antes del corte**: iría a `main` con la primera publicación. Confirmado que se sigue: PR de su
rama a `develop`, se comprueba que el servidor de pruebas despliega igual, y PR de `develop` a `main`,
solo con lo ya visto en pruebas. **Ese PR lleva todo lo que haya en `develop`:** antes de abrirlo y de
fusionarlo se revisa `git diff --name-status origin/main...origin/develop`. No puede traer nada en
`database/migrations/` (Q27: migraciones congeladas en `main` las dos semanas) ni cambios que no sean de
COR-08. **Propuesta, pendiente de José:** admitir como única excepción la línea de una vulnerabilidad
aceptada la noche del corte (§4.2 bis). Si trae algo más, no se fusiona y lo deciden José y Edwar. **Choque que queda, declarado:** el disparo por `main` hacia AWS no se
puede ver funcionando en pruebas antes de usarlo; se cubre con `FlujoAwsTest` y con `aws.yml` corrido a
mano sobre `main` antes del corte (§4.2). Si Edwar o José prefieren el PR directo a `main`, es apartarse
de VIII y se anota.

**La marca no evita el `git reset --hard` ni el `rsync` de `deploy.yml`:** ocurren antes de llamar al
guion, así que con la marca puesta el código y `public/build/` del VPS igual cambian; lo que no corre es
`composer`, `migrate`, las cachés ni el `up`. La variable `DOCUMENTA_MARCA` cambia la ruta y la usan las
pruebas; en los servidores no se define.

**La marca solo se pone con el VPS ya en mantenimiento.** Puesta con el sitio abierto, un despliegue
dejaría producción sirviendo código nuevo sin `composer install`, sin `migrate` y con la caché vieja.
**Durante las dos semanas no entran migraciones a `main`** (Q27).

**Publicar un arreglo a mano, con la marca puesta:** en el VPS, en mantenimiento, `git fetch` y
`git reset --hard` al commit revisado; llevar el `public/build/` de ese commit **por el camino que fija el
guion (§2.9), probado antes del corte** (J25-22): el `rsync` desde el equipo de José no sirve (Git Bash no lo
trae y `root` quizá no entra por SSH);
`composer install --no-dev --optimize-autoloader`; `php artisan optimize:clear`, `config:cache`,
`route:cache` y `view:cache`; `chown` a `www-data`; recargar Apache. **Sin `migrate` contra la base
original** (CA-18) y sin `up` hasta que se decida reabrir.

## 5. Vuelta atrás

### 5.1 Antes de abrir

1. **AWS se cierra del todo:** `php artisan down` **sin `--secret`**, para que la palabra de la noche deje de
   servir. Devolver el DNS si se cambió; `DocumentaFotosReales` de nuevo en «no»; quitar
   `AWS_ANUNCIAR_VERSION` si se puso; apagar el puente. **Quitar de `hosts`, en cada equipo que probó, la
   línea que apunta a AWS, antes de revisar el VPS:** si queda, se estaría mirando AWS. **Pasadas las 23:47,**
   con el DNS ya cambiado, el nombre sigue resolviendo a AWS aunque `hosts` esté limpio, hasta que se
   devuelve el DNS y pasa su tiempo de vida: se vuelve a comprobar entonces. Si hay que volver a
   subir el servicio, §4.3 bis.
2. **Si hubo una fusión a `main` con la marca puesta**, el código del VPS quedó a medias y lo decide José:
   - **Abrir desplegando:** quitar la marca y volver a correr «Desplegar». `bin/deploy.sh` **migra la base
     real y abre el sitio él solo** al terminar, **también si falla**. Se mira enseguida. **Si salió bien,** el
     paso 3 no va: solo volver a las pasadas. **Si falló:** `php artisan down`, **volver a poner la marca**,
     publicar a mano (§4.7) y seguir con el paso 3.
   - **Sin migrar ni abrir todavía:** publicar a mano (§4.7) **con la marca puesta**, y después el paso 3.
3. En el VPS, quitar la marca (`/etc/documenta/no-desplegar`), `php artisan up`, comprobar que funciona y
   volver a las pasadas.
4. Si el respaldo de las 23:02 se va a borrar al día siguiente (§5.3) y ese día es jueves, borrarlo antes
   del mediodía.
5. Anotar (fecha, motivo, quién).

**No se pierde nada:** nadie escribió en PostgreSQL. Los archivos subidos a S3 se quedan.

### 5.2 Después de abrir

1. Programador apagado y `php artisan down` en AWS, **sin `--secret`**: la palabra de la noche del corte no
   vuelve a servir. **Anotar la hora.** Si hay que cambiar de versión o volver a
   subir el servicio, §4.3 bis.
2. Crear en el MariaDB del VPS una base **nueva** `documenta_vuelta` (`utf8mb4_unicode_ci`); la original
   no se toca (CA-18). Permisos sobre ella al usuario de la aplicación del VPS y usuario de vuelta (§2.2).
3. Encender el puente. En una tarea de AWS, con `copia` apuntando a `documenta_vuelta`: cambiar
   `COPIA_DB_DATABASE`, `COPIA_DB_USERNAME` **y el secreto `COPIA_DB_PASSWORD`** por los del usuario de vuelta, y
   poner `COPIA_DB_CONNECTION` **según el tipo de `documentos.uuid` en producción**: `uuid` → `mariadb`;
   `char(36)` → `mysql`. Comprobar que la base de `copia` es `documenta_vuelta`;
   `php artisan migrate --database=copia --force`; comprobar en el VPS que `documentos.uuid` quedó del mismo
   tipo; `php artisan datos:copiar pgsql --hacia=copia` **sin `--force`** (leer origen y destino, como a las
   23:07) y después con `--force`. «Todo coincide».
4. **Poner el código del VPS a la par de AWS** (§4.7).
5. **Traer los archivos** (Q14): **con José presente**, AWS crea en ese momento una identidad **temporal y
   de solo lectura** sobre `<bucket>` (listar, leer y descifrar). Como `www-data`, con esas credenciales
   en el ambiente y sin escribirlas en disco, `bin/bajar-archivos-s3.sh` baja lo escrito desde la apertura
   y lo comprueba contra la lista de `documenta_vuelta` (§4.1 ter). Los archivos quedan a nombre de `www-data`. La identidad se
   retira al terminar.
6. Comprobar que no hay un despliegue en curso (como a las 23:00, §4.3). En el VPS, `php artisan down --secret=<palabra>` otra vez, apuntar el `.env` a `documenta_vuelta`,
   `config:cache` y revisar entrando con la palabra. **El DNS todavía apunta a AWS:** se revisa con una
   línea en `hosts` que lleve `<dominio>` a la dirección del VPS, comprobada antes de entrar.
7. Devolver el DNS en Hostinger (con el certificado vigente), quitar esa línea de `hosts`,
   `php artisan up` y quitar la marca.
8. Si COR-08 ya se fusionó, **revertirlo**. Volver a las pasadas y, si estaban instaladas, a su alarma.
9. **Cerrar lo que la vuelta dejó abierto:** cerrar el túnel y apagar el puente; `DocumentaFotosReales` de
   nuevo en «no»; quitar `AWS_ANUNCIAR_VERSION`; retirar los usuarios de la mudanza (el de copia y el de
   vuelta, con sus secretos `COPIA_DB_*` en AWS; **no** el de la aplicación del VPS, que ahora usa
   `documenta_vuelta`); borrar la carpeta temporal del guion y de la lista.

**Desde aquí, producción es `documenta_vuelta`.** No se borra como base temporal (§3.1 es de los ensayos),
y **la parte 2 del guion (el corte y la vuelta) no se repite sin reescribirla:** nombra la base original
como origen y crea `documenta_vuelta` de cero.

**Límites:** el sitio queda cerrado otra vez y todos vuelven a iniciar sesión; nada se borra del bucket;
las miniaturas se regeneran; lo que las tareas programadas crearon vuelve con los datos. Pasadas las dos
semanas (PA-11) no hay vuelta: copia final de la MariaDB original, baja de la base en el VPS **sin tocar
las de SISPAM ni `farmacia`**, retiro de usuarios, puente e identidad de subida, binlog según PA-39.

### 5.3 Las copias con datos personales en el VPS (Q23)

| Copia | Dónde | Permisos | Cuándo se borra |
|---|---|---|---|
| Respaldo de las 23:02 (`mysqldump`) | `/root/documenta-respaldos/`, fuera de la web | Carpeta 0700 y archivo 0600, de `root` (`umask 077`), comprimido | Al hacer la copia final; si se aborta el corte, al día siguiente, comprobado el sitio |
| Copia final al cerrar la vuelta atrás | La misma carpeta | Igual | Cumplido el plazo de DOC-32 PA-23 (PA-11) |

Nunca salen del VPS a un equipo personal. **El respaldo semanal del proveedor se las lleva** (§3.1): al
borrarlas, la constancia anota que persisten allí unas dos semanas más. Ese respaldo propio **es la red de
la noche del corte**; el semanal del proveedor y el snapshot manual no la reemplazan (restaurarlos devuelve
todo el servidor, unas 9 horas). El snapshot manual se suma a él, no lo sustituye.

`datos:copiar` se verificó de ida y vuelta contra MariaDB 10.11 con datos de demostración (CA-38); con
datos reales, por el puente y con los archivos, solo lo probará el ensayo.

## 6. El servidor de pruebas

Sigue en MariaDB hasta el corte (PA-40). **Pasa a PostgreSQL 18 la misma semana del corte**, antes del
primer cambio que se publique después (PA-44): PostgreSQL en ese servidor, `pdo_pgsql`, `.env`,
`migrate`, `datos:copiar` desde su MariaDB y CA-05 a ojo. **COR-08 se publica antes (J25-24) y no cuenta
como ese primer cambio:** solo toca los flujos de publicación, su prueba y su guía, no la aplicación ni la
base. Desde ese día aplica PA-15. Hasta el corte y su
vuelta atrás, lo que se publique funciona en los dos motores (CA-28).

## 7. Qué se verifica dónde

| Dónde | Qué |
|---|---|
| Local (sin VPS, AWS ni GitHub) | Suites; CA-05; COR-01 y COR-02 con programas falsos (`php`, `composer`, `aws`, `id`); COR-08 y COR-09 leyendo y corriendo el flujo con programas falsos; ida y vuelta con la base sintética (COP-04); CA-23 |
| Solo en J | Puente y túnel, tiempos reales, identidad temporal, `aws s3api` de verdad, candado y permisos en Linux, el flujo de GitHub, la marca (en el servidor de pruebas), DNS, celular |
| Ensayo en AWS con base sintética | Puente, duración orientativa, ventana en seco, celular |
| Ensayos reales | CA-05, 06, 08, 13, 14, 15, 19, 20, 24, 51, 53, 54, 56 |
| Corte | CA-05, 17, 25, 47, 49, 54, 56 |
| Después | CA-18, CA-12, CA-20, CA-28 |

## 8. Código y documentos que se tocan

| Archivo | Por qué | Tarea |
|---|---|---|
| `docs/MUDANZA-AWS.md` (nuevo) y `tests/Feature/Mudanza/GuionTest.php` | Guion de la copia, el corte y la vuelta | COP-01, COR-05 |
| `tests/Feature/Compatibilidad/HorasTest.php` (nuevo) | CA-05 | COP-02 |
| `tests/Feature/Compatibilidad/CopiarDatosTest.php` | CA-27: los registros eliminados siguen eliminados tras la copia, probado con derivaciones (orden de José: los componentes son de DOC-37 y quedan en PA-56) | COR-06b |
| `bin/deploy.sh` y su prueba | La marca (CA-53) | COR-01 |
| `bin/bajar-archivos-s3.sh` (nuevo), `docs/ARCHIVOS-S3.md` (con la consulta de la lista) y su prueba | Traer y comprobar los archivos | COR-02 |
| `docs/INICIO.md`, `.env.example` | CA-23 | COR-03 |
| `.github/workflows/` (suite en los PR a `main`) | CA-16, 21, 28. **Espera a Edwar** | COR-04 |
| `.github/workflows/aws.yml`, `tests/Feature/Aws/FlujoAwsTest.php`, `docs/DESPLIEGUE-AWS.md` y `docs/MUDANZA-AWS.md` | El flujo no sale en rojo con el servicio en 0 (CA-57) | COR-09 |
| `.github/workflows/aws.yml` y `deploy.yml` | Después de abrir | COR-08 |

No se toca `datos:copiar`. **Ramas:** COP, COR-01 a 07 y COR-09 en `feature/doc39-entregas-2-y-5`, desde la punta
de la entrega 4; COR-08 aparte, en `feature/doc39-cor08-main-aws`, que **no se fusiona hasta el corte**
(detalle en las tareas).

## 9. Riesgos

| Riesgo | Qué se hace |
|---|---|
| PA-26 sin resolver al acercarse el corte | Los ensayos siguen; la fecha no se fija. Si el corte pasa de febrero, se revisa «En turno» |
| `main` sigue bloqueado (F-16: DOC-35 y DOC-37, §2.5) | No hay corte (Q5) ni fusión de COR-08 |
| `migrate` apuntando a la base real por un nombre mal puesto | Usuarios separados; `migrate:status` antes |
| `mysqldump` del clon escribe sobre la real | Sin `--databases`; revisar la orden antes |
| Trabajo en el MariaDB compartido (se reinició solo el 24-dic) | Fuera de horas de uso; no cambiar su configuración; no reiniciarlo |
| El túnel se cae mientras copia | Una sola transacción: el destino queda vacío y se repite |
| El túnel se cae al verificar o al ajustar contadores | Los datos ya están: `--solo-verificar`; si fue en los contadores, sobre `<base_prod_2>` |
| `SEMBRAR_DEMO=si` puesto en un ensayo con datos reales | No se pone; si se sembró, base nueva |
| Datos reales en el respaldo del proveedor, fuera de Colombia | §3.1 y §5.3; constancia |
| La imagen de producción no está lista para el ensayo 2 | Depende del flujo de la entrega 4 y de un `push` autorizado; el ensayo 1 no depende de ellos |
| Horas corridas | PA-12 antes del primer ensayo; CA-05 a ojo en los dos ensayos; en el corte, una marcación y una auditoría, además de `datos:copiar` (CA-54) |
| ECS enciende una tarea de la revisión anterior | §4.3 bis |
| El flujo del día anterior no deja claro si desplegó | §4.2 ter: comprobar la etiqueta de la imagen, sea cual sea el color |
| Altas sin arreglo detienen el flujo o la apertura | §4.2 bis: aceptarlas antes del commit final de `main`; mirar Inspector otra vez a las 22:45; regla de la noche en §4.2 bis |
| El snapshot manual tarda o no aparece en la lista | Sacarlo con tiempo esa tarde; sin verlo, no se toca producción |
| Tres cambios la misma noche | Dos puntos de decisión y cada verificación por separado |

## 10. Lo que queda abierto

| Qué | Quién |
|---|---|
| PA-26: ¿pueden ir el corte y abrir producción sin el concepto jurídico? | Edwar (José lo lleva) |
| PA-51 (DOC-32 PA-18): a nombre de quién está la cuenta de AWS y con qué presupuesto. Antes del primer ensayo con datos reales | José |
| PA-52: propuesta del arquitecto de no sacar el snapshot con una base temporal con datos reales creada. Antes de la noche del paso a `main` y de la del corte | José |
| Q16: confirmar que la semana de CA-24 cuenta desde el ensayo real 1 (§4.1 bis) | José |
| **PA-53:** ¿la noche del `down`/`up` cuenta como «noche que toca producción»? El plan propone que sí, con snapshot antes | José |
| **PA-54:** los registros de la base en RDS (errores con su detalle, consultas lentas) frente a §10 de la spec. Propuesta: frena el primer ensayo con copia real | José, con quien administra AWS |
| PA-50: ¿se acepta la identidad temporal sobre el bucket de pruebas en el ensayo (§4.1 ter)? Si no, cambia CA-53 | José |
| PA-43: comparar `root` y `www-data` (§4.4) y decidir antes de instalar la pasada | José |
| Fechas de las bases temporales respecto al jueves al mediodía (§3.1) y en qué zona horaria es | José |
| Medir MariaDB por consulta y no por pantalla (§4.1 bis) | José |
| Tiempo de vida actual del registro DNS | José |
| Desbloqueo de `main`: las dos condiciones de F-16 (§2.5). DOC-35: PWD-01, PWD-10 y PWD-12. DOC-37: CLI-06, CLI-07, textos, `qa` y verificación en MariaDB y en Pruebas | DOC-35: Brandon y José (28 al 30 de diciembre). DOC-37: sin fecha |
| COR-04 (suite en GitHub) | Edwar |
| PA-12: zona horaria de la aplicación (antes del primer ensayo) y pico de conexiones (antes de fijar fecha); PA-09 y CA-26 | José y Edwar |
| Enmienda de la constitución (§11) | Edwar |
| ¿Puede ir cifrado el tramo hasta el puente? | AWS (José pregunta) |
| CA-49: aceptar por escrito las altas de `krb5` y `sqlite3` cuando salga la lista de la imagen de producción (§4.2 bis) | José |
| **PA-55:** alta nueva de la aplicación sin arreglo, o del sistema base con arreglo, la noche del corte. Mientras tanto, no se abre | José |
| Propuesta: probar en la semana previa el puente, el túnel y el usuario de solo lectura del corte con `migrate:status` (§4.2) | José |
| Propuesta: que la línea de una vulnerabilidad aceptada la noche del corte llegue a `main` en el PR de COR-08, como única excepción (§4.2 bis y §4.7) | José |
| **PA-56:** quién comprueba antes del corte lo que CA-27 pide sobre componentes. Condición para fijar la fecha | José |
| PA-37 (presupuesto, alerta, conexiones, ventanas y restauración con PQRSD): condición antes de abrir (§4.2 bis) | Edwar |
| PA-39 (binlog), al cerrar la vuelta atrás | José |

## 11. La constitución: qué depende de la enmienda y qué no

Está por encima de la spec; este plan no la resuelve. La enmienda está **propuesta y sin escrito de Edwar**.

**Fila «Base de datos»** del «Stack aprobado» («MySQL (pruebas en SQLite)») y **principio VII** (las
consultas con agrupación, uniones o JSON se prueban contra MySQL). Pasar producción a PostgreSQL choca con
las dos. La fila «Ambiente» (Docker y AWS) está en el §10 del plan de la entrega 4 y afecta aquí a lo mismo.

| Depende de la enmienda | No depende |
|---|---|
| **El corte** y abrir producción en PostgreSQL (J25-22 a J25-25) | La copia: el guion, la prueba de horas, la base sintética y la ida y vuelta (COP-01 a 05); `datos:copiar` ya existe |
| Pasar el servidor de pruebas a PostgreSQL (J25-26) | Los ensayos: no publican nada ni cambian producción |
| Fusionar a `main` COR-08, y COR-04 si la suite de PostgreSQL sustituye a la verificación contra MySQL | La marca, la bajada de archivos y los guiones (COR-01, 02 y 05), que además sirven para volver a MariaDB |
| Publicar COR-03 como la forma de armar Documenta (mientras tanto conserva MariaDB) | COR-06 y COR-07: verificar y revisar |

Hasta el corte, lo que se publique funciona en los dos motores (CA-28), así que fusionar el código de las
entregas no cambia el motor de nadie.

**Principio VIII** (`main` se publica por GitHub Actions y se ve antes en pruebas): chocan COR-08 en el
disparo hacia AWS y publicar un arreglo a mano con la marca puesta, durante la vuelta atrás (§4.7). Se
reporta, no se resuelve.
