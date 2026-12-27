# DOC-39, entrega 3 «Archivos en S3»: tareas

> **Entrega 3 aprobada** (spec v0.22; José, 2026-12-26). Rama `feature/doc39-entrega3-s3`, desde la
> punta de la entrega 1 (`9b0239b`), sin PA-36 (plan §3).

Plan: [plan-entrega-3.md](plan-entrega-3.md). Spec: [spec.md](spec.md) v0.22. Prefijo `ARC`.
Pruebas en `tests/Feature/ArchivosS3/`, con nombres `test_caNN_…` de DOC-39. El código de DOC-40 se
lee con `git -C C:\laragon\www\Repository_Medellin_ensayo show ef76bff -- <archivo>` (**solo
lectura**) y se aplica el cambio, sin sobrescribir archivos.

Toda tarea termina con sus pruebas en SQLite (con `--filter`) y con Pint sobre sus archivos. Un agente
que además pruebe en MariaDB o PostgreSQL mientras otro está en marcha usa **una base propia**, con
otro nombre que `documenta_pruebas`. Las suites completas en los tres motores las corre la sesión
principal en cada pasada de `qa`. Una tarea por agente; ningún agente hace commit ni push.

| Tarea | Qué | CA | Quién | Depende de | Estado |
|---|---|---|---|---|---|
| ARC-01 | **Paquete y disco.** `composer require league/flysystem-aws-s3-v3:"^3.25.1"` (sin `-W`, sobre el lock de la entrega 1; `composer.json` y `.lock`, y solo entran paquetes nuevos). `composer audit`: **los paquetes que entran no traen avisos altos ni críticos** y el total no crece (los 139 que ya estaban son de PA-36). Si Composer no resuelve por esos avisos, `--no-security-blocking` solo en esa orden y anotado aquí (plan §3). Disco `s3`: `report`, `retain_visibility`, `connect_timeout`. Línea `REPOSITORIO_DISCO=local` en `.env.example`. `DiscoComoS3` y `ConfiguracionTest` (lo de `ArranqueTest` que no usa `docker/`: el disco se construye, copiar no pide la ACL, sin llaves, `local` por defecto). La prueba de «sin llaves» de `ArranqueTest` recorre `docker/`, que no existe en esta base: **se adapta, no se copia** | CA-41, CA-43 | backend | Nada | Hecha |
| ARC-05 | **Aviso de archivo que no se pudo abrir.** Vista `resources/views/errors/archivo-no-disponible.blade.php`: sola (sirve también a la vía pública, sin sesión ni datos), en claro y oscuro, «No se pudo abrir el archivo. Inténtalo de nuevo en un momento.» y «Volver» | CA-44 | frontend | Nada | **Hecha** (frontend, 2026-12-26): extiende `publico._base` (sin sesión ni datos), sin variables; «Volver» a `url()->previous()` con `target="_top"` (vista previa en `iframe`). Falta mirarla en navegador (celular, claro y oscuro, dentro del `iframe`) |
| ARC-02 | **ZIP y Excel.** `rutaLocal` y `miniatura` con temporales; `close()` y borrado de temporales en los tres ZIP (en `DerivacionController` y `ReporteController`, a mano) y en los tres Excel sueltos; `Xlsx` comprueba `close()`; `set_time_limit` en el ZIP de carpeta. `ZipYExcelTest` | CA-41, CA-42 | backend | ARC-01 | **Hecha** (backend, 2026-12-26): `AlmacenamientoDocumentos` (`rutaLocal` y `miniatura` con temporal; `RuntimeException` si la lectura no llega completa, que ARC-04 cambia por el aviso), `DescargaController` (ZIP de carpeta con `close()`, temporal borrado y `set_time_limit` de `zip_reportes.segundos`), `DerivacionController` y `ReporteController` (ZIP a mano y Excel), `SupervisionController` (Excel), `Xlsx` (`open()` y `close()`; descarta lo anotado si falla), `ZipEvidencias` (comentario). `ZipYExcelTest` 15 de 15 en SQLite; 271 pruebas existentes relacionadas sin fallos. El ZIP de derivaciones conserva `set_time_limit(300)`; `ZipArchive::open` sin comprobar en los ZIP de carpeta y derivaciones (no lo pide el plan) |
| ARC-03 | **Fallo al guardar y al copiar.** `guardarVersion`, `copiarVersion` y `copiarDocumento` con su aviso. `FalloAlGuardarTest`, más la foto de una ficha de Usuarios HC con S3 caído | CA-44 | backend | ARC-02 (mismo archivo) | **Hecha** (backend, 2026-12-26): `guardarVersion` y `copiarVersion` por `guardarOAvisar`; `copiarDocumento` atrapa `UnableToCheckExistence` (ARC-04 debe mantener el aviso en el formulario al convertirla en `ArchivoNoLegible`). La persona ve «No se pudo guardar el archivo. Inténtalo de nuevo.» (enlaces y tandas: 422, sin gastar el uso; ficha de Usuarios HC: «No se pudo guardar la foto…», que ya funcionaba). Sin registros ni auditoría de lo que no ocurrió. `FalloAlGuardarTest` 14 de 14 (con las `pa03_qa`); 971 existentes relacionadas sin fallos en SQLite. Quedan archivos sueltos si falla a mitad de una subida múltiple (ya pasaba; el plan no lo pide) |
| ARC-04 | **Fallo al leer** (plan §4.2): `ArchivoNoLegible`, abrir antes de responder, y todos los lectores. `DiscoComoS3` aprende a fallar al leer y al preguntar. `FalloAlLeerTest`: cada descarga, foto, soporte, vista previa, ZIP y Excel avisa, sin 500, sin ZIP ni Excel incompleto; un archivo que no está sigue como hoy | CA-44, CA-42 | backend | ARC-03, ARC-05 | **Hecha** (backend, 2026-12-26): `ArchivoNoLegible` (503 con la vista de ARC-05, queda en el registro); en `AlmacenamientoDocumentos`, `existeRuta` la lanza, `respuesta()` abre antes de responder, `contenidoDeRuta` y `rutaLocal` comparan el tamaño y `copiarDocumento` la atrapa (aviso en el formulario); `CierreController`, `UsuarioHcFotoController`, `Publico/DerivacionController`, `Publico/SeguridadCctvController` y `Admin/SeguridadCctv/FichaController` leen por el servicio; `miniaturas:generar` registra la foto que no puede leer y sigue. Una miniatura que no se puede guardar también da el aviso (503). `ZipYExcelTest` espera 503 donde falla el disco. `FalloAlLeerTest` 17 de 17; `ArchivosS3` 81 de 81; suite SQLite 1595 sin fallos. Para `qa`: un soporte imagen de la vía pública mostrado con `<img>` se ve roto en vez del aviso; cada lectura de contenido consulta el tamaño en S3 |
| ARC-06 | **Auditar lo que se pudo entregar** en los seis lugares del plan §4.2. `AuditoriaDeEntregaTest`, con `s3` y con `local` | CA-44 | backend | ARC-04 | **Hecha** (backend, 2026-12-26): en `DescargaController::descargar` y `::descargarVersion`, `Admin/SeguridadCctv/FichaController::archivo`, `Admin/Turnos/DerivacionController::foto`, `CierreController::descargar` y `UsuarioHcFotoController::ver` se audita después de abrir o leer el archivo; mismas acciones, textos y permisos. Descargar y descargar versión ya no auditan cuando el archivo no está (404). `AuditoriaDeEntregaTest` 6 de 6 (`local` y `s3`); `ArchivosS3` 87 de 87; 754 existentes de auditoría y descargas sin fallos en SQLite |
| ARC-07 | **Miniaturas.** Partir `miniatura()`; `miniaturas:generar` lista una vez, salta las hechas, no baja ninguna y sigue si una foto falla. `MiniaturasTest` | CA-46 | backend | ARC-04 | Pendiente |
| ARC-08 | **Recorrido con S3** (solo pruebas): `DocumentosTest` y `FotosYCasosTest` | CA-41 | backend | ARC-02 | Pendiente |
| ARC-09 | **Acceso** (solo pruebas): `AccesoTest`, ninguna dirección del bucket, permisos y auditoría iguales, direcciones públicas sin cambio | CA-43 | backend | ARC-06 | Pendiente |
| ARC-10 | **`archivos:verificar`** (`app/Console/Commands/`), solo lectura. `VerificarArchivosTest`: falta, otro tamaño, todo bien, documentos inactivos incluidos | CA-47 | backend | ARC-01 | Pendiente |
| ARC-11 | **Pasada nocturna desde el VPS** (plan §4.5): `bin/subir-archivos-s3.sh` (`aws s3 sync` de `documentos/`, `usuarios-hc/` y `cierres/`, sin `--delete`, candado `flock -n`, registro de cada pasada, error si algo falla), su línea de cron y `docs/ARCHIVOS-S3.md` (de dónde salen bucket, región y llave, plan §4.5: `AWS_BUCKET` y `AWS_DEFAULT_REGION` en la línea de cron y en el `.env` del VPS **antes de `config:cache`**; la llave solo en `~/.aws/credentials` del usuario de la pasada, con `AWS_ACCESS_KEY_ID` y `AWS_SECRET_ACCESS_KEY` vacías en el `.env`; solo nombres, los valores los pone José a mano; instalación, permisos de AWS con P-1 en la entrega 4, pasada, la última del corte y verificación). Sin servicio de systemd ni `inotifywait`. `SubidaTest` en local con `aws` y `flock` falsos: tres carpetas, sin `--delete`, la segunda pasada no arranca, sale con error si `aws` falla; Con el `flock` falso **no se prueba el candado real** (Git Bash no trae `flock`): se comprueba en Linux, en J-3 o donde haya `flock`, sin crear contenedores para eso. **No instala nada en el VPS: eso lo autoriza José aparte** | CA-47 | backend | Nada | Pendiente |
| ARC-12 | **Verificación:** las tres suites completas, una tras otra, y Pint (sesión principal); recorrido en local con disco `local` (backend). Resultados aquí | CA-41 | sesión principal y backend | Todas | Pendiente |

**ARC-01, hecha (2026-12-26).** `composer require` resolvió sin `--no-security-blocking`. Entran 5
paquetes (`aws/aws-sdk-php` 3.415.6, `aws/aws-crt-php` 1.2.7, `league/flysystem-aws-s3-v3` 3.35.3,
`mtdowling/jmespath.php` 2.11.0 y `symfony/filesystem` 7.4.27); ninguno sube ni sale. `composer audit`:
139 avisos en 28 paquetes antes y después, y ninguno de los que entran trae avisos. Pruebas:
`ConfiguracionTest`, 4 de 4 en SQLite, MariaDB y PostgreSQL.

**Pasada 1 de `qa` (ARC-01, 02 y 03): lista** (2026-12-26). Tras la revisión, `ZipYExcelTest` se endureció solo en pruebas (`TemporalesAnotados.php`: temporales en una carpeta propia del proceso) porque fallaba si otra corrida dejaba temporales en paralelo; `qa` revisó el arreglo. Suites completas sobre una copia fija: SQLite 1578 pruebas, 0 fallas, 26 omitidas; MariaDB 1578, 0, 9; PostgreSQL 1578, 0, 1.

**Pasada 2 de `qa` (ARC-04, 05 y 06): lista** (2026-12-27). Suites completas sobre una copia fija: SQLite 1601 pruebas, 0 fallas, 26 omitidas; MariaDB 1601, 0, 9; PostgreSQL 1601, 0, 1. Para José: una imagen que no se puede leer dentro de una página (`<img>`: soportes de la vía pública, vista previa de imagen de un documento, fotos de Usuarios HC) se ve rota en vez del aviso; sin error, archivo, auditoría ni datos personales. ¿Se da CA-44 por cumplido así? Si no, es un mensaje al fallar la imagen (frontend). Descargar y descargar versión ya no auditan el intento cuando el archivo no está (PA-31 y CA-44; no cambia ninguna `RN`).

## Orden y paralelismo

1. **ARC-01, primero y solo:** su `composer require` cambia `vendor`, y nada corre pruebas mientras
   tanto.
2. Después, **ARC-02 → ARC-03 → ARC-04 → ARC-06**, una tras otra: comparten
   `AlmacenamientoDocumentos` y los controladores. **ARC-05** (frontend) va antes de ARC-04.
3. En paralelo con esa cadena: **ARC-05**, **ARC-11**, **ARC-10** y **ARC-08** (tras ARC-02; solo
   pruebas).
4. **ARC-07** tras ARC-04; **ARC-09** tras ARC-06.
5. **ARC-12** al final.

**Pasadas de `qa`:** 1 (ARC-01, 02 y 03), 2 (ARC-04, 05 y 06), 3 (ARC-07 a 11) y final (ARC-12).
En cada pasada la sesión principal corre las suites completas en los tres motores, una tras otra y sin
agentes escribiendo en la carpeta. Lo que falle vuelve a quien lo construyó. Tras cada pasada, **commit local de la sesión principal, sin
push**, solo con los archivos de las tareas revisadas (ARC-05, 10 y 11 pueden estar hechas antes de su
pasada).

## Lo que no es de un agente (José, con quien administra AWS)

Nada de esto se hace al construir.

| Paso | Qué | CA | Depende de |
|---|---|---|---|
| J-1 | Imagen del ensayo con este código (plan §6, P-4) y permisos del plan §7 | CA-43 | ARC-12 |
| J-2 | En AWS, con el bucket de pruebas y archivos inventados: subir, reiniciar, copiar, archivo de más de 16 MB, los tres ZIP, los Excel con fotos, marcar con celular, acceso negado sin sesión, quitar el permiso de lectura y ver el aviso, dos pasadas de miniaturas. **Medir** el ZIP y el Excel más grandes que hoy se piden en producción (auditoría de carpetas y CCTV; las derivaciones, por sus conteos) y ajustar la espera del balanceador | CA-41 a 44, 46 | J-1 |
| J-3 | **Con autorización aparte de José:** comprobar `aws` y `flock` en el VPS; poner a mano la llave, la línea de cron y las variables del `.env`, y correr `config:cache`; confirmar que el usuario de la pasada puede correr `archivos:verificar`; lanzar dos pasadas a la vez y ver que la segunda no arranca (**aquí se prueba el candado real**). En el ensayo y en el corte: última pasada, después `archivos:verificar`, y comprobar que el VPS no puede borrar | CA-47 | ARC-10 y 11 en el VPS; PA-26. Antes del corte, la ampliación de P-1 (entrega 4) |
