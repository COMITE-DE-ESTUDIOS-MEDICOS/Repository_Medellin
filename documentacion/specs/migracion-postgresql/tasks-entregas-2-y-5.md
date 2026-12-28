# DOC-39, entregas 2 «Datos» y 5 «Ensayo, corte y vuelta atrás»: tareas

> **Aprobada (lo comunica José, 2026-12-28)**, spec v0.24.

Plan: [plan-entregas-2-y-5.md](plan-entregas-2-y-5.md). Prefijos `COP` (entrega 2) y `COR` (entrega 5).

Toda tarea termina con sus pruebas (`--filter`, nombres `test_caNN_…`) y Pint sobre sus archivos; las
suites completas en los tres motores las corre la sesión principal. Una tarea por agente. **Ningún agente
hace commit ni push, ni se conecta al VPS, a producción, a AWS ni a GitHub.** Sin contraseñas, llaves,
direcciones IP, ARN ni números de cuenta en ningún archivo. No hay tareas de frontend.

## Ramas

| Rama | Desde | Qué lleva | Cuándo se fusiona |
|---|---|---|---|
| `feature/doc39-entrega4-aws` | `714cf68` | Primer commit: spec v0.24 y los cuatro documentos. Después, AWS-01 a 09 | PR 4, tras PA-36 y 3 |
| `feature/doc39-entregas-2-y-5` | Punta de la entrega 4 | COP-01 a 05, COR-01 a 03 y 05 a 07 | PR 2 y 5, tras el 4. **COR-01 va aquí: se fusiona con las entregas, antes del corte** |
| `feature/doc39-cor08-main-aws` | Punta de la anterior | **Solo COR-08** | **No se fusiona hasta el corte:** después de abrir y confirmado que se sigue; primero a `develop` y de ahí a `main` (plan §4.7) |

Los PR van en orden (1, PA-36, 3, 4, 2 y 5), cada uno con **commit de fusión, sin «squash»**, para que las
ramas apiladas no repitan commits. Antes de abrir el PR de COR-08 se pone al día con `develop`.

## Entrega 2: datos

| Tarea | Qué | Archivos | Prueba | CA | Quién | Depende de | Estado |
|---|---|---|---|---|---|---|---|
| COP-01 | **Guion de la copia:** variables por nombre (`COPIA_DB_CONNECTION=mariadb`), los tres usuarios y sus permisos (el de solo lectura también en el ensayo 2), puente y túnel, destino, clon paso a paso con pasada y fotos, **la regla de migraciones pendientes de plan §2.5 (las esperadas según si `main` ya se desplegó: hoy 4 o 0; si sale otra cosa, parar)**, `datos:copiar`, borrado y constancia (RDS, jueves del VPS y snapshots), consultas de conteos y últimas fechas, lista de CA-05, 06, 08 y 14, y **las consultas de cada pantalla para medir la rapidez**, capturadas en local en los dos motores | `docs/MUDANZA-AWS.md` | `tests/Feature/Mudanza/GuionTest.php`: `test_ca18_el_guion_no_escribe_en_la_base_real`, `test_ca20_el_guion_no_trae_secretos_ni_direcciones` (en los bloques de órdenes no hay `db:seed`, `--databases`, `--all-databases`, `SEMBRAR_DEMO=si` ni direcciones IP), `test_ca54_el_guion_dice_las_migraciones_pendientes_en_los_dos_casos` y `test_ca13_el_guion_trae_las_consultas_de_cada_pantalla` | 54, 13, 18, 20 | backend | Nada | Pendiente |
| COP-02 | **Prueba de horas:** 12 h en pantalla, 24 h en los Excel de Nómina y «desde / hasta» con todo el día, en las dos clases de columna | `tests/Feature/Compatibilidad/HorasTest.php` | `test_ca05_las_horas_se_guardan_y_se_ven_en_hora_de_bogota`, en los tres motores | 05 | backend | Nada | Pendiente |
| COP-03 | **Base sintética** con los conteos de «Medido en producción», en local y sin datos personales. Parte de `storage/app/doc39-medicion/generar.php` de esta carpeta (copiado el 2026-12-28 desde `C:\laragon\www\Repository_Medellin_mudanza`, sin versionar; solo lectura) | `storage/app/doc39-medicion/` (**no se versiona**) | **Tarea de verificación, sin prueba automatizada** (no deja código versionado): contar las filas de la base generada con una consulta y compararlas, tabla por tabla, con «Medido en producción»; se anotan aquí | 13 (orientativo) | backend | Nada | Pendiente |
| COP-04 | **Ida y vuelta en local** siguiendo el guion al pie de la letra: MariaDB, clon migrado con `migrate --database=copia`, `datos:copiar` con usuario de solo lectura a PostgreSQL, y de vuelta a una MariaDB nueva. Los errores del guion se corrigen aquí | `docs/MUDANZA-AWS.md` | **Tarea de verificación:** `datos:copiar` termina en «Todo coincide» en los dos sentidos, `migrate:status` da lo esperado (plan §2.5) y `GuionTest` sigue en verde tras las correcciones; tiempos y resultado aquí | 54 | backend | COP-01, COP-03 | Pendiente |
| COP-05 | **Revisión** de COP-01 a 04 contra la spec: ningún paso puede escribir en la base real ni sembrar; sin secretos ni datos |  | Tarea de revisión: informe de `qa` con cada CA y su prueba o verificación | 18, 20 | qa | COP-04 | Pendiente |

## Entrega 5: ensayo, corte y vuelta atrás

| Tarea | Qué | Archivos | Prueba | CA | Quién | Depende de | Estado |
|---|---|---|---|---|---|---|---|
| COR-01 | **La marca que impide desplegar:** `bin/deploy.sh` se detiene, con mensaje y código distinto de 0, antes de su `trap` y de tocar nada, si existe el archivo de marca (fuera del repositorio; ruta por defecto en `/etc/documenta/`, cambiable por variable para la prueba). Sin marca, todo igual. **Se fusiona con las entregas, antes del corte** | `bin/deploy.sh`, `tests/Feature/Mudanza/MarcaTest.php` | `test_ca53_con_la_marca_el_despliegue_no_toca_nada` y `test_ca53_sin_la_marca_el_despliegue_sigue_igual`, con `php` y `composer` falsos. En un servidor real, solo en pruebas (J25-14) | 53 | backend | Nada | Pendiente |
| COR-02 | **Traer los archivos** (plan §4.1 ter y §5.2): lista con `aws s3api list-objects-v2` lo escrito en `documentos/`, `usuarios-hc/` y `cierres/` **desde un instante** y lo baja a la carpeta de destino, en paralelo, sin borrar nada; corre como `www-data` (**se niega como `root`**); credenciales temporales del ambiente, nunca escritas; **no sigue enlaces**; rechaza rutas con `..`; admite espacios; comprueba tamaños y, con una lista de ruta y tamaño sacada de la base, que no falte ninguno; error si algo falla. No baja miniaturas. **Produce además la consulta que saca de `documenta_vuelta` la lista de ruta y tamaño** (`documento_versiones`, `recepciones`, `usuario_hc_fotos`, `cierres`) de lo creado desde el instante, en `docs/ARCHIVOS-S3.md`, con la conversión de UTC a hora de Bogotá; confirma en el código si alguna fila se reescribe con ruta nueva. El guion recibe la carpeta y la lista, no depende de dónde esté: antes de `main` José lo copia al VPS (plan §4.1 ter) | `bin/bajar-archivos-s3.sh`, `docs/ARCHIVOS-S3.md`, `tests/Feature/ArchivosS3/BajadaTest.php` | `BajadaTest`, con `aws` e `id` falsos: `test_ca53_baja_solo_lo_escrito_desde_el_instante`, `test_ca53_falla_si_falta_un_archivo_o_cambia_el_tamano`, `test_ca53_no_sigue_enlaces_ni_rutas_con_dos_puntos`, `test_ca19_se_niega_como_root_y_corre_desde_cualquier_carpeta` y `test_ca53_la_consulta_de_la_lista_trae_las_cuatro_tablas` (la toma del documento; en los tres motores) | 53, 19 | backend | AWS-07 (mismo documento) | Pendiente |
| COR-03 | **Armar Documenta de cero en PostgreSQL**, con datos de demostración y simulación de turnos; se conserva lo de MariaDB mientras dure | `docs/INICIO.md`, `.env.example` | **Tarea de verificación:** seguir el documento en una base PostgreSQL vacía local (`migrate --seed`, `DemoTurnosSeeder`, `turnos:simular-dia`) y anotar el resultado; las suites pasan | 23 | backend | Nada | Pendiente |
| COR-04 | Suite en PostgreSQL y MariaDB en los PR a `main`, con bases de usar y tirar, y migrar y revertir de cero | `.github/workflows/` | Se verifica en GitHub, en el primer PR a `main`; sin prueba local | 16, 21, 28 | backend | **Edwar** | **Esperando a Edwar; no se construye** |
| COR-05 | **Guion del corte y de la vuelta:** snapshot manual antes de cada noche que toque producción (la regla de no sacarlo con bases temporales, **como propuesta pendiente de José, PA-52**), PA-51, la regla de migraciones pendientes, lista previa, ventana con sus decisiones, pasada y conteo, `archivos:verificar`, despliegue previo de `main`, `AWS_ANUNCIAR_VERSION`, alarma de la pasada, `DocumentaFotosReales`, paso a producción, DNS en Hostinger, las dos vueltas y su ensayo, publicar a mano con la marca, copias del VPS y constancia (jueves), miniaturas, programador y cierre a las dos semanas. Enlaza `docs/ARCHIVOS-S3.md` | `docs/MUDANZA-AWS.md` (segunda parte) | En `GuionTest`: `test_ca17_el_guion_tiene_aviso_franja_y_hora_limite` (1:00 a. m., hora de Colombia), `test_ca19_el_guion_tiene_las_dos_vueltas_y_prueba_la_marca_solo_en_pruebas` y `test_ca47_el_guion_hace_la_ultima_pasada_y_verifica_antes_de_abrir`; las de COP-01 siguen en verde sobre lo nuevo | 17, 19, 47 | backend | COP-01, COR-01, COR-02 | Pendiente |
| COR-06 | **Repetir en PostgreSQL** las verificaciones de DOC-26 (UHC-17), DOC-27, DOC-33, DOC-34, DOC-37 y DOC-38 y **reportar**; lo anota el `arquitecto` en cada `tasks.md`. Lo manual queda señalado. Sin datos reales. DOC-37, solo lo que esté en esta rama |  | Tarea de verificación: informe de `qa` con las suites en PostgreSQL y, por spec, qué se comprobó, cómo y qué quedó manual | 27 | qa | Nada | Pendiente |
| COR-07 | **Revisión** de COR-01 a 03 y 05, y suites en los tres motores (sesión principal). COR-08 se revisa en su rama |  | Tarea de revisión: informe de `qa` y las tres suites | 23, 53 | qa | COR-05 | Pendiente |
| COR-08 | **`main` pasa a AWS, en un solo cambio:** disparo por `push` a `main` en `aws.yml` y fin del despliegue al VPS en `deploy.yml` (`develop` igual), con cómo se revierte. **Se construye, se revisa y queda en su rama: NO se fusiona hasta el corte**. Camino: rama, `develop` tras el corte, `main` (plan §4.7); el PR a `main` no puede traer migraciones (Q27) ni cambios ajenos a COR-08; choque parcial con la constitución VIII, declarado | `.github/workflows/aws.yml`, `deploy.yml`, `docs/DESPLIEGUE-AWS.md`, `tests/Feature/Aws/FlujoAwsTest.php` | `test_ca53_main_publica_en_aws_y_no_en_el_vps`, leyendo los archivos; el flujo de verdad se ve en J25-24 | 53 | backend y qa | AWS-06, AWS-08, COR-07 | Pendiente |

## Orden de construcción

1. Entrega 4 completa (AWS-01 a 09).
2. En paralelo: COP-02, COP-03, COR-01, COR-03 y COR-06.
3. COP-01 → COP-04 → COP-05. COR-02.
4. COR-05 → COR-07.
5. COR-08, en su rama, al final.

**Pasadas de `qa` antes de cada commit local:** 1 (COP-01 a 05), 2 (COR-01, 02 y 03), 3 (COR-05 y COR-07),
4 (COR-08, en su rama). COP-03 no genera commit.

## Pasos de José y de quien administra AWS, en orden

Ningún agente los hace. «AWS» = quien administra AWS, a orden de José y con el cambio revisado antes. Tres
numeraciones, sin mezclar: **`J25-n`**, los de estas entregas (esta tabla); **`J4-n`**, los de la entrega 4
([tasks-entrega-4.md](tasks-entrega-4.md)); **`J-1` a `J-3`**, solo los de la entrega 3
(`tasks-entrega-3.md`: `J-1` imagen del ensayo, `J-2` ensayo de archivos en AWS, `J-3` instalar la pasada).
Todas las horas son de Colombia.

| Paso | Qué | Quién | CA | Depende de |
|---|---|---|---|---|
| J25-1 | Preguntar a AWS: rol por OIDC (P4-5), costo (P4-17), cifrado del tramo al puente, días de respaldo del RDS | José | | |
| J25-2 | **Zona horaria de la aplicación en producción** (PA-12), sin compartir el `.env`. **Antes del primer ensayo** | José y Edwar | 05 | |
| J25-3 | Decidir PA-50 (identidad de lectura en el ensayo), las fechas de las bases temporales y confirmar Q16 (desde qué ensayo cuenta la semana). **Decidir las dos propuestas sobre el snapshot: PA-52** (no sacarlo con bases temporales creadas; antes de J25-15 si el paso a `main` llega primero) **y PA-53** (si la noche del `down`/`up` de J25-13 lleva snapshot) | José | 53, 20, 24 | |
| J25-4 | Puente, secretos de las dos conexiones y tarea para comandos | AWS | 54 | J25-1 |
| J25-5 | Ambiente de ensayo con la imagen del ensayo 3: `<base_ensayo>`, `<bucket_pruebas>`, balanceador a `/health` solo para quienes prueban, sin programador ni los dos tokens de Authentik; DNS de validación y subdominio (José, en Hostinger) | AWS y José | 51, 52 | J25-4; J-1 y J-2 |
| J25-6 | Crear a mano, en horas tranquilas, los usuarios y la base sintética; probar el puente y el túnel | José | 13 | COP-04, J25-4 |
| J25-7 | **Ensayo en seco** con la sintética: copia, ida a `documenta_vuelta`, ventana y celular con QR. `archivos:verificar` fallará, y es lo esperado. Borrar | José y AWS | 51, 52 | J25-2, J25-5, J25-6, COR-05 |
| J25-8 | **PA-51** (DOC-32 PA-18): a nombre de quién está la cuenta de AWS y con qué presupuesto. **Antes del primer ensayo con datos reales** | José | | |
| J25-9 | **Ensayo real 1** (clon 1, imagen del ensayo 3; semana de CA-24, ver J25-3): plan §3, §2.4 y rapidez; datos inventados y vuelta de datos a `documenta_vuelta`; si PA-50 se acepta, la de archivos, copiando antes el guion al VPS. Borrar a las 48 h como mucho, con constancia | José y AWS | 05, 06, 13 a 15, 19, 20, 24, 53, 54 | J25-7, J25-8 |
| J25-10 | Infraestructura de la imagen de producción: **J4-1 a J4-6** (incluidas la base con restauración probada, J4-4, y las alarmas, J4-6) | AWS y José | 29, 48 a 50, 55 | J25-1; AWS-09; PA-37 |
| J25-11 | **J4-7**, ensayo de la imagen de producción, sin datos reales. Necesita `push` autorizado. No toca `main` | José y AWS | 12, 48, 49 | J25-10 |
| J25-12 | **Ensayo real 2**, procedimiento final y cronometrado: **otro clon, imagen de producción**, usuario de solo lectura, segunda tarea sobre el clon para CA-08, rapidez; vuelta de datos y archivos. **No espera a `main`**: se anotan las migraciones pendientes esperadas (4 antes de desplegar, 0 después). Borrar con constancia; informe | José y AWS | 08, 13, 19, 24, 53, 54 | J25-9, J25-11 |
| J25-13 | **Vuelta de antes de abrir:** en una noche propia, `down` y `up` de un minuto en producción. Sin `bin/deploy.sh`. **Según se decida en J25-3** (propuestas pendientes de José): snapshot del VPS antes, comprobando que aparece (PA-53), y las bases temporales borradas al sacarlo (PA-52) | José | 19 | J25-12, J25-3 |
| J25-14 | **Probar la marca en el servidor de pruebas** (plan §4.1 ter): ponerla, correr `bin/deploy.sh`, ver que se detiene y quitarla. Nunca en producción | José | 53 | COR-01 en `develop` |
| J25-15 | **La noche del paso a `main`, antes de fusionar: snapshot manual del VPS**, sacado a mano; **comprobar que aparece** en la lista del proveedor. Sin verlo, no se fusiona. Sin bases temporales creadas (propuesta, PA-52) | José | | PA-52 |
| J25-16 | Desbloquear `main` y desplegar, con la base real migrada. **Sin fecha; puede ocurrir antes que cualquier paso anterior** (con su J25-15) y no frena los ensayos | Edwar y José | 16 | DOC-35, DOC-37; J25-15 |
| J25-17 | Pico de conexiones (PA-12) y confirmar que nadie más lee la base (PA-09) | José y Edwar | 26 | |
| J25-18 | **Decidir PA-43** (quién corre la pasada). Antes de fijar la fecha | José | 47 | Plan §4.4 |
| J25-19 | Según J25-18: instalar la pasada (`J-3`, o su versión de `www-data` cuando esté construida) o seguir a mano | José | 47, 55 | J25-18; J4-5 |
| J25-20 | **Resolver PA-26**, informar CA-26 y fijar fecha y franja con Coordinación | José y Edwar | 17, 26 | J25-12 a J25-18 |
| J25-21 | `<base_prod>` y `<base_prod_2>` migradas y vacías, sin `avisos:version`; certificado; identidad del VPS ampliada; `APP_KEY` puesta por José | AWS y José | 25 | J25-20 |
| J25-22 | Semana previa (plan §4.2): DNS en Hostinger, pasadas, certificado del VPS, `aws.yml` a mano sobre `main`, quitar la rama de ensayo del rol, aviso por la campana | José | 17, 47 | J25-20, J25-21, COR-01 en `main` |
| J25-23 | **La noche del corte, antes de las 22:15: snapshot manual del VPS**, sacado a mano; **comprobar que aparece**. Sin verlo, no se empieza. Va además del respaldo propio de las 23:02. Sin bases temporales creadas (propuesta, PA-52) | José | | J25-22; PA-52 |
| J25-24 | **El corte** (plan §4.3), con J4-9 antes de copiar; decidir abrir o volver a más tardar a la 1:00 a. m. (hora de Colombia). Constancia. Confirmado que se sigue, **COR-08 a `develop` y de ahí a `main`**, comprobando antes que ese PR no trae migraciones (Q27) ni nada que no sea de COR-08 (plan §4.7) | José y AWS | 17, 25, 47, 53, 54 | J25-23 |
| J25-25 | Miniaturas apenas se abre; aviso a Coordinación; encender las tareas, a más tardar la primera semana (J4-8) | José | 12 | J25-24 |
| J25-26 | Pasar el servidor de pruebas a PostgreSQL, la semana del corte y antes del primer cambio (COR-08, que se publica antes en J25-24, solo cambia flujos y no cuenta) | José | | J25-24 |
| J25-27 | Comprobar el origen a la semana y al cerrar; a las dos semanas, copia final, borrado de respaldos (plan §5.3, con la constancia del respaldo del proveedor), bajas, binlog, DNS y retiro del ambiente de ensayo | José y AWS | 18, 20 | J25-24 |

El historial y las constancias los escribe el `especificador` en la spec.
