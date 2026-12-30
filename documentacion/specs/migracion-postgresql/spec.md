# Spec: Mudanza de Documenta a AWS, con PostgreSQL y los archivos en S3

> **Cómo leer la versión 0.31** (lo comunica José, 2026-12-30; no está en `fuentes/`). **El corte pasa a
> la noche del jueves 31 de diciembre** (o del viernes 1 si el ensayo de ese día, de 7:00 a. m. a
> 2:00 p. m., no sale limpio). CA-12 y CA-52 cambian: las tareas programadas y el celular se prueban
> después o en la noche del corte. Lo que abajo diga de un corte el 1, el 3 o el 10 es historia. Ver
> «Calendario del 31 de diciembre» y «Nuevo en la 0.31».
>
> **Cómo leer la versión 0.30** (lo comunica José, 2026-12-30; no está en `fuentes/`). **El corte pasa a
> la noche del viernes 1 de enero**, con el único ensayo con copia real el jueves 31. José resuelve
> **PA-37, PA-43, PA-51, PA-54 y P4-17**; siguen abiertas PA-55, PA-56 y PA-57 (las responde el jueves).
> Lo que abajo diga del sábado 2, el domingo 3 o el domingo 10 es historia. Ver «Calendario del 1 de
> enero» y «Nuevo en la 0.30».
>
> **Cómo leer la versión 0.29** (lo comunica José, 2026-12-30; no está en `fuentes/`). Respuestas de la
> mañana: el ensayo del `down` y `up` ya tiene fechas de reserva; **José estará presente** cuando se cree
> la identidad temporal del sábado; **§2.9 se prueba el viernes 1** y sigue «sin probar» hasta entonces;
> **COR-08** va después del corte y antes del primer cambio que se publique, no antes del lunes 4; y un
> candidato nuevo (C-32). Qué choques cierran y cuáles abren: «Contradicciones y riesgos», «Nuevo en la
> 0.29». El mismo día llegaron **datos de AWS y del servidor actual** (§4, «Datos del 2026-12-30»):
> **PA-51 queda resuelta en parte** e Inspector suma **dos vulnerabilidades críticas**, sin aceptar.
>
> **Cómo leer la versión 0.28** (lo comunica José, 2026-12-29 por la tarde; no está en `fuentes/`).
> **PA-50, PA-52 y PA-53 quedan resueltas**; la aceptación de una vulnerabilidad puede ir en el PR de
> COR-08, que **no se fusiona la noche del corte**; y los `rm` de §2.9 del guion quedan «sin probar»
> hasta que José los pruebe. Las entregas 4, 2 y 5 ya están en `develop`. Los choques, en
> «Contradicciones y riesgos», «Nuevo en la 0.28».
>
> **Cómo leer la versión 0.27** (lo comunica José, 2026-12-29; no está en `fuentes/`). **Fecha nueva:**
> el corte pasa a la noche del **domingo 3 de enero de 2027**, para amanecer el lunes 4 en AWS; con
> **un solo ensayo con copia real** y el servidor de pruebas en PostgreSQL **después** del corte. Varias
> reglas y decisiones escritas quedan **incumplidas o apretadas**: ninguna se cambió ni se da por
> resuelta. Ver «Calendario del 3 de enero: lo que incumple o aprieta». Pregunta nueva: **PA-57**.
>
> **Cómo leer la versión 0.26** (lo comunica José, 2026-12-28, con la aprobación de Edwar; no está en
> `fuentes/`). Tres **reglas para encender el servicio en AWS**, salidas del primer intento del ensayo 3
> (§4; CA-56); qué se compara en el corte para las horas (CA-05); qué vulnerabilidad se puede aceptar la
> noche del corte (CA-49); **COR-09** (CA-57) y dos condiciones para el guion que despliega el servidor
> viejo (CA-53). Datos de AWS del mismo día. CA-27 queda **parcial**. Preguntas nuevas: **PA-55** y
> **PA-56**.
>
> **Cómo leer la versión 0.25** (2026-12-28). Edwar respondió **por escrito** sobre lo que frena `main`
> (**F-16**): faltan **PWD-01, PWD-10 y PWD-12** de DOC-35, en ese orden, y **DOC-37 no se publica como
> está**. **`main` sigue bloqueado hasta que se cumplan las dos** (ver «Contradicciones y riesgos»,
> «Nuevo en la 0.25»). Además (lo comunica José): **la entrega 3 ya está en `develop` y en el servidor de
> pruebas** (PR #122), con las comprobaciones a mano pasadas, y **AWS está construyendo la imagen del
> ensayo 3**. No cambia el comportamiento ni los criterios. Lo que las notas de abajo dicen de «sin push»
> o de que José espera la respuesta de Edwar queda como historia.
>
> **Cómo leer la versión 0.24** (lo comunica José, 2026-12-28, con la aprobación completa de Edwar; no
> está en `fuentes/`). **Las entregas 4, 2 y 5 quedan aprobadas:** con la 1 y la 3, las cinco. Los
> ensayos con datos reales **los hace José, sin esperar el concepto jurídico**, en la cuenta de AWS
> aprobada, y la copia se borra al terminar cada uno. **DOC-32 PA-18 sigue en pie** antes del primero
> (PA-51). **Abierta también PA-54:** los registros de la base en RDS frente a §10. **Sigue abierto** si el corte y abrir producción
> pueden ir sin el concepto (PA-26), y la pasada nocturna **no se instala todavía** (PA-43). Lo que se
> aparta de lo escrito por Edwar, y los choques con la constitución, están en «Contradicciones y
> riesgos». Lo que abajo cuenta la 0.23 queda como historia.
>
> **Cómo leer la versión 0.23** (2026-12-27; lo comunica José). **La entrega 3 está construida**
> (commits locales, sin push; falta probarla en AWS e instalar la pasada en el VPS) y **PA-36 está
> hecha** (commit `c18af35`, unido a la rama de la entrega 3; fusionada en `develop` por PR, desplegada en el servidor de pruebas y probada a mano por José el 2026-12-28; todavía no está en `main`, que sigue bloqueado; 0.25: qué lo frena, F-16). **PA-40 y PA-41 quedan resueltas:** el servidor de pruebas
> **sigue en MariaDB hasta el corte** y lo que se prueba en PostgreSQL antes es el ensayo de AWS
> (CA-24). Hay preguntas nuevas, **PA-42 a PA-49**; la más pesada es que los ensayos con datos reales
> siguen esperando el concepto jurídico (PA-26, PA-45). Las entregas 2, 4 y 5 siguen en Borrador: José
> solo dio insumos.
>
> **Cómo leer la versión 0.22.** **La entrega 3 (archivos en S3) queda aprobada** y **PA-01, PA-02,
> PA-20 y PA-32 quedan resueltas** (lo comunica José, con la aprobación completa de Edwar): sí se
> migra, a Fargate, DOC-39 manda, y motor, proveedor y archivos cambian la misma noche. Donde el texto
> anterior diga «si Edwar decide migrar», la decisión ya está tomada. Los archivos se suben a S3 con
> **una pasada por cron cada noche**, sin servicio ni `inotifywait`. Las entregas salen en este orden:
> **1, PA-36, 3, 4, 2 y 5**. La **entrega 1** (arreglos de compatibilidad) está en `develop` y en el
> servidor de pruebas; hay un bloqueo anotado para el PR a `main` (ver «Contradicciones y riesgos»; 0.25:
> Edwar respondió, F-16).
> Las entregas 2, 4 y 5 siguen en Borrador. **En `fuentes/` no hay ninguna aprobación de la mudanza:**
> todo esto lo comunica José, que desde el 2026-12-25 tiene la aprobación completa de Edwar (ver
> «Decisiones»).

| | |
|---|---|
| Historia | DOC-39 (hasta la v0.3 se numeró DOC-35, que ya es «Contraseña personalizada») |
| Tipo | Mejora técnica · no cambia reglas de negocio `RN-NN`; **propone una enmienda a la constitución** (tabla «Stack aprobado» y principio VII) y **cambios a DOC-32** (motor de la base de datos en AWS). **Se migra** (PA-01, resuelta en la 0.22; lo comunica José, no está en `fuentes/`); la fecha del corte la fija el ensayo (PA-38). La enmienda a la constitución y los cambios a DOC-32 siguen sin aplicarse |
| Estado | **Entregas 1 a 5: Aprobadas** (la 4, la 2 y la 5 desde la 0.24, con preguntas abiertas). La enmienda a la constitución y los cambios a DOC-32: **propuestos, sin aplicar** |
| Versión | 0.31 |
| Fuentes (0.31) | **Lo comunica José** (2026-12-30, cerca de las 11:15 a. m.): plan nuevo con el corte el 31. No está en `fuentes/` |
| Fuentes (0.30) | **Lo comunica José** (2026-12-30): cambio de fecha del corte y decisiones sobre PA-37, PA-43, PA-51, PA-54, P4-17, las fotos del ensayo, §2.9, COR-08 y el aviso. No está en `fuentes/` |
| Fuentes (0.29) | **Lo comunica José** (2026-12-30): cinco respuestas, lo que ya entró a `main` y `develop`, y la rama de la aceptación de vulnerabilidades; después, datos de AWS (cuenta, presupuesto, Inspector, ensayo 3, bucket de pruebas) y del servidor actual (leídos a las 8:05 a. m.). No está en `fuentes/` |
| Fuentes (0.28) | **Lo comunica José** (2026-12-29, tarde): decisiones sobre PA-50, PA-52, PA-53, COR-08 y §2.9 del guion, y lo que ya entró a `develop`. No está en `fuentes/` |
| Fuentes (0.27) | **Lo comunica José** (2026-12-29): calendario del corte y lo que se recorta. No está en `fuentes/` |
| Fuentes (0.26) | **Lo comunica José** (2026-12-28): decisiones con la aprobación de Edwar, lo que pasó en el ensayo 3 y datos de AWS. No está en `fuentes/`. Para CA-27: la tarea COR-06 (`tasks-entregas-2-y-5.md`) |
| Fuentes (0.25) | **F-16**, respuesta escrita de Edwar del 2026-12-28 sobre DOC-35 y DOC-37 (`fuentes/2026-12-28-respuesta-edwar-doc35-doc37.md`). Los avances de la entrega 3 y de la imagen del ensayo 3 los comunica José |
| Fuentes (0.10) | **F-15**, «Mudanza de Documenta a AWS: esquema con réplica continua» (Ricardo Matheus, 2026-12-23): es una propuesta técnica, no una decisión. **Lo que comunica José** (2026-12-23 a 2026-12-25): mediciones de producción, lo ya hecho y decisiones de Edwar **que aún no están en `fuentes/`**. De la rama `ensayo/postgresql`: `despliegue-paso-a-paso.md` (§2.2; su parte 2 es un borrador no aprobado) y `ensayo-cambios.md`. De la rama `ensayo/aws`: `ensayo-cambios.md` («Ensayo en AWS») y DOC-40 (`specs/ensayo-archivos-s3/`; commit local `ef76bff`, sin push) |
| Fuentes | **Edwar, 2026-12-17, por escrito:** «Piloto local: Documenta en PostgreSQL 18» (`piloto-local.md`, en la rama `eduDev`, commit `26aa203`; no se copia a esta rama). Dice: «Queremos saber qué pasaría si migramos, incluso en los peores casos. Este piloto no aprueba la migración ni su fecha». En AWS ya hay un RDS PostgreSQL. El orden de la mudanza (motor primero en pruebas, o junto con AWS) lo decide Edwar con el resultado del piloto. **Comunicado de palabra por Brandon** el mismo día: la intención de migrar a PostgreSQL con AWS «de inmediato» y la versión 18 (PA-13); prevalece lo escrito. Diagnóstico del 2026-12-17 ([`diagnostico-2026-12-17.md`](diagnostico-2026-12-17.md)). Lectura del código: `config/database.php`, `config/app.php`, `config/repositorio.php`, `.env.example`, `phpunit.xml`, `.github/workflows/deploy.yml`, `bin/deploy.sh`, las 65 migraciones de `database/migrations/`, las consultas de `app/` y las pruebas de `tests/`. De otras ramas (leídas en copia, sin traerlas): el flujo «Pruebas» de `chore/ci-runner-propio` y las dos migraciones que llegaron a `develop` el 2026-12-17. Del piloto, en la rama `ensayo/postgresql` (leídas, sin traerlas): la bitácora de arreglos `ensayo-cambios.md` (A a J) y la guía `despliegue-paso-a-paso.md`. **Revisión del resultado del piloto, 2026-12-18** (texto que recibió Brandon). **Edwar, 2026-12-18, por escrito:** las decisiones de la sección «Decisiones» (autorización de los arreglos, PA-03, PA-10 y fecha de revisión de PA-01) |
| Base | DOC-32 (infraestructura y migración a AWS, Borrador v0.6, en especial §3, §5, PA-10, PA-11, PA-24 y C-07) y la comparación `infraestructura/comparacion-aws-kvm8.md`. Para §9: DOC-37 (Aprobada v0.8) y DOC-38 (Aprobada v1.0), en la rama `eduDev` |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | **Entrega 1:** José, 2026-12-25. **Entrega 3:** José, 2026-12-26 (v0.22). **Entregas 4, 2 y 5:** José, 2026-12-28 (v0.24). Todas con la aprobación completa que le dio Edwar (lo comunica José; no está en `fuentes/`). **Enmienda a la constitución y cambios a DOC-32:** pendientes |

## Problema

El 2026-11-23 Edwar decidió mudar Documenta a AWS (región Ohio) en enero de 2027 con **EC2 y RDS
para MySQL**, y dejar PostgreSQL para después de la mudanza (DOC-32, PA-10, PA-11 y PA-24). El
2026-12-17 Brandon comunicó de palabra que Edwar quería **migrar a PostgreSQL con AWS**, de
inmediato. Lo que Edwar escribió ese mismo día (`piloto-local.md`, rama `eduDev`) dice menos, y es
lo que vale: «Queremos saber qué pasaría si migramos, incluso en los peores casos. **Este piloto no
aprueba la migración ni su fecha**». Pidió un **piloto local**, contó que en AWS ya hay un RDS
PostgreSQL y dejó escrito que el orden de la mudanza lo decide él con el resultado del piloto.

Esta spec dice qué tendría que cumplir el cambio de motor **si se hace**, y recoge el resultado del
piloto (al final). La migración quedó decidida en la 0.22 (PA-01); la fecha la fija el ensayo. La
plantilla SDD y la comparación de AWS que trajo Edwar ya proponían PostgreSQL.

Cambiar de motor no es solo copiar las tablas. Documenta depende, sin que esté escrito en ninguna
parte, de cómo se comporta MySQL:

- **MySQL no distingue mayúsculas ni tildes al comparar textos.** Por eso hoy «jose» encuentra
  «José» en todos los buscadores sin que el código haga nada especial, y una sede «Belén» y otra
  «belen» cuentan como el mismo nombre. PostgreSQL sí las distingue: sin hacer nada, las búsquedas
  dejarían de encontrar y lo repetido dejaría de rechazarse.
- **Hay consultas que MySQL acepta y PostgreSQL rechaza.** Leído en el código: la analítica de
  supervisión (casos escalados), la forma en que se numeran los casos nuevos de derivaciones y de
  Seguridad CCTV, y la de comprobar que una sede no tiene personas dentro antes de desactivarla.
  Sin cambios, **crear un caso de derivación o de Seguridad CCTV daría un error** en PostgreSQL.
- **Las horas se guardan de dos maneras** en MySQL, y una de ellas depende de la zona horaria de
  la conexión: una copia descuidada correría todas las horas cinco horas.
- **Las pruebas automáticas corren en SQLite** y lo que SQLite no revisa se verifica a mano contra
  MySQL (constitución VII). Esa verificación ya no sirve para PostgreSQL.

La constitución («Stack aprobado» y principio VII) y DOC-32 dicen MySQL. Esta spec **no los
modifica**: propone sus cambios abajo, y se aplican solo si Edwar decide migrar.

**Desde la 0.10 esta spec cubre la mudanza completa**, no solo el motor: el 2026-12-23 llegó el
esquema F-15, que cambia a la vez **motor, proveedor y lugar de los archivos**. En eso **esta spec
manda sobre DOC-32** (PA-20, resuelta en la 0.22).

## Entregas

| Entrega | Qué trae | Necesita AWS | Depende de | Estado |
|---|---|---|---|---|
| **1. Compatibilidad** | Los arreglos A a J del piloto (sin F ni G): Documenta funciona en los dos motores | No | Nada | **Aprobada** (2026-12-25, lo comunica José); sin preguntas abiertas que la bloqueen. Construida y verificada, con la rapidez cumplida con el criterio de la 0.21 (PA-04; 2026-12-26). **En `develop` y en el servidor de pruebas** (PR 120; ver «Ya hecho»). No está en `main`, bloqueado por DOC-35 y DOC-37 (0.25, F-16) |
| **2. Datos** | Pasar la base de MariaDB a PostgreSQL y demostrar que quedó igual | Sí | 1 | **Aprobada** (0.24; lo comunica José, 2026-12-28). **Construida y en `develop`** (PR 126; 0.28): el guion de la copia, la prueba de horas y una ida y vuelta en local con datos inventados (COP-01 a 05). No está en `main`. Faltan COR-04 (la suite en GitHub; espera a Edwar) y todo lo de AWS y el VPS |
| **3. Archivos** | Documenta guarda y lee los archivos en S3; los de producción quedan copiados | Sí | Nada de 2 | **Aprobada** (0.22; lo comunica José). **Construida** (0.23): ARC-01 a ARC-13. **0.25 (lo comunica José, 2026-12-28): fusionada en `develop` (PR #122), desplegada en el servidor de pruebas y con las comprobaciones a mano pasadas.** No está en `main`. Falta J-1 a J-3 (ensayo en AWS y la pasada en el VPS) |
| **4. Documenta en AWS** | La versión de producción, las tareas programadas, lo compartido, el monitoreo mínimo y la seguridad | Sí | 1 y 3 | **Aprobada** (0.24; lo comunica José, 2026-12-28). **Construida y completa** (commit `3d8e891`) **y en `develop`** (PR 126; 0.28). No está en `main`. Falta verla en AWS. Choca con la fila «Ambiente» de la constitución (ver «Contradicciones y riesgos») |
| **5. Ensayo, corte y vuelta atrás** | El ensayo completo, la noche del corte y las dos semanas siguientes | Sí | 1 a 4 | **Aprobada** (0.24; lo comunica José, 2026-12-28). **Construida en parte y en `develop`** (PR 126; 0.28): la marca, la bajada de archivos, armar de cero en PostgreSQL, el guion del corte y de la vuelta, y COR-09. No está en `main`. Faltan COR-04 (espera a Edwar), COR-08 (en su rama; va después del corte, con la copia verificada y antes del primer cambio que se publique, no antes del lunes 4; 0.29), los ensayos y todo lo de AWS y el VPS. Antes del primer ensayo con datos reales falta PA-51; antes del corte, PA-26 |

Cada entrega lleva su plan, sus tareas, QA y sus PR. Aprobar una no aprueba las siguientes. Aprobar no
autoriza a operar en el VPS, en AWS ni en GitHub: esos pasos los da José uno por uno.

**Orden de las entregas** (0.22; lo comunica José): **1, PA-36** (dependencias, que va por fuera de
DOC-39), **3, 4, 2 y 5**. La fecha del corte la fija el ensayo (PA-38). La entrega 3 sale de la punta
de la entrega 1 y no de PA-36, porque PA-36 se detuvo en un paquete (ver «Ya hecho»): quien se fusione
segundo resuelve `composer.lock` como dice `plan-entrega-3.md` §3. Después, PA-36 se terminó y se
unió a la rama de la entrega 3.

## Calendario del 31 de diciembre: lo que incumple o aprieta

**Decisión de José** (0.31; lo comunica José, 2026-12-30, cerca de las 11:15 a. m.; no está en
`fuentes/`). Su texto:

> «Plan nuevo, decisión mía de hoy (lo comunica José): adelantamos un día más.
> - Esta noche: develop a main, down y up, variables de GitHub y el flujo de AWS con AWS_SOLO_CONSTRUIR
>   en si.
> - Jueves 31, 7:00 a. m.: el único ensayo con copia real (base, fotos y vueltas atrás). El ensayo de la
>   imagen con datos inventados queda dentro de ese; las tareas programadas se prueban después del corte,
>   antes de encenderlas.
> - Jueves, 2:00 p. m.: decisión. Si salió limpio, el corte es esa misma noche, jueves 31 desde las
>   22:15. Si no, viernes 1.
> - No se usa documenta-ensayo: entro por el archivo hosts y el celular se prueba la noche del corte.»

**Las horas:** de 22:15 a 00:00, franja de 23:00 a 03:00 y decisión a más tardar a la 1:00 a. m. del
viernes 1, cuando Documenta amanece en AWS. **Si no sale limpio, el corte es el viernes 1** a las mismas
horas; no dijo si hay que repetir el ensayo.

Los calendarios del 3 y del 1 de enero quedan en el historial. Las notas anteriores de las preguntas y
los criterios que nombren el sábado, el domingo o el corte del 1 son historia: **vale la fila CAL de
aquí.** «Las 7:00», «las 14:00» y «las 22:15» son de José; las demás horas son propuestas.

**Incumple:** la regla no se puede cumplir, o pedía algo antes de un momento que ya pasó. **Aprieta:**
se puede cumplir si algo pasa a tiempo. Los números J25 y J4 son de los planes.

### Incumple

| N.º | Regla o decisión | Qué pasa con el plan del 31 | Decide |
|---|---|---|---|
| CAL-01 | El código corre en PostgreSQL en AWS «**al menos una semana**» (PA-40, CA-24) | Del ensayo real al corte hay horas | José |
| CAL-04 | «Segunda quincena de enero, fuera de cierres de Nómina» (PA-38, DOC-32 PA-19) | El 31 de diciembre no es enero. De Nómina no dijo nada | José |
| CAL-05 | Sin el concepto jurídico en `fuentes/` no hay corte (PA-26, DOC-32 PA-16) | No está y José no lo nombró | José; DOC-32 es de Edwar |
| CAL-06 | PA-37 completa «antes de fijar la fecha» | Decididos gasto y conexiones; faltan alerta de gasto, ventanas y restauración sin tocar PQRSD | José, con PQRSD |
| CAL-07 | Quién comprueba componentes (CA-27), antes de fijar la fecha (PA-56) | Fecha fijada sin esa respuesta | José |
| CAL-08 | Condiciones del plan para fijar la fecha (J25-20): vuelta ensayada, pico de conexiones, PA-09, CA-26, CA-27 | No están completas. José lee el pico y las cuentas el jueves a las 14:00 (propuesta) | José |
| CAL-09 | DNS, certificado, bases, `APP_KEY` y marca «una semana antes» | No hubo semana. Bajar el tiempo de vida del DNS **hoy** (propuesta) | José |
| CAL-10 | Constitución: base de datos «MySQL (pruebas en SQLite)» y principio VII | Producción en PostgreSQL el viernes 1, sin enmienda | Edwar |
| CAL-11 | Constitución: «Ubuntu + nginx + php-fpm» | Producción en Docker sobre Fargate, sin enmienda | Edwar |
| CAL-12 | La suite en PostgreSQL y en MySQL en cada PR a `main` (CA-21, CA-28) | `develop` a `main` es esta noche; COR-04 no la nombró. Se cumple solo si sale antes | Edwar |
| CAL-13 | «PostgreSQL 18 en local, GitHub Actions, pruebas y producción» (PA-03) | Pruebas sigue en MariaDB | Edwar |
| CAL-30 | Escritos pendientes de Edwar (CA-29, PA-34, PA-47, DOC-32) | Se abre sin ellos | Edwar |
| CAL-34 | En el MariaDB del VPS, «fuera de las horas de uso» (guion) | Todo el ensayo es en horario de trabajo, de 7:00 a 14:00 | José |

### Aprieta

| N.º | Regla o decisión | Qué tiene que pasar | Decide |
|---|---|---|---|
| CAL-14 | No fusionar a `main` sin ver el cambio en pruebas (constitución VIII) | La rama de vulnerabilidades (Dockerfile, aceptación y `CHANGELOG`) se ve en pruebas esta noche antes de `main` | José; la regla es de Edwar |
| CAL-15 | DOC-35 y DOC-37 como pidió Edwar (F-16) | Cerradas antes del paso a `main` de esta noche. Comunica José: «Brandon reporta CLI-18 completo en Pruebas. PWD-12 de DOC-35 lo cierro yo esta tarde en Authentik». Aquí no se revisa ni se da por cerrado | Edwar |
| CAL-16 | Sin altas ni críticas sin aceptar; imagen del corte construida el día anterior (CA-49) | La imagen del corte es la de **esta noche**. **Faltan las dos firmas de Edwar:** sin ellas el flujo sale en rojo y no despliega, y añadirlas después es otra imagen. A las 15:00 José dice si cambia la regla. El `Dockerfile` sin `linux-libc-dev` (commit local `11a3b45`) y las 27 líneas de José (`2f6b38a`) están en la rama de vulnerabilidades; **falta que lleguen a `develop`** | José; las críticas, además Edwar |
| CAL-17 | Alta nueva de la aplicación sin arreglo, o del sistema con arreglo (PA-55) | Respuesta antes del jueves a las 14:00 | José |
| CAL-18 | Cuenta y presupuesto antes de ensayar con datos reales (PA-51, DOC-32 PA-18) | José dio los dos; DOC-32 PA-18 no la nombró. Antes de las 7:00 | José |
| CAL-19 | Registros de RDS antes de la copia real (PA-54) | Decidido apagarlos para las cuentas de Documenta; falta comprobar que RDS lo permita. Antes de las 7:00 (propuesta) | José, con AWS |
| CAL-20 | Snapshot antes de cada noche que toque producción | Esta noche, y el jueves antes de las 22:15, sin bases temporales | José |
| CAL-21 | Las dos vueltas ensayadas y la marca probada en pruebas (CA-19, CA-53) | Las vueltas, dentro del ensayo. La prueba de la marca (J25-14) sigue sin día. Presencia de José al crear la identidad el jueves: sin confirmar | José |
| CAL-22 | Aviso por la campana «al menos el día anterior» (CA-17) | **El día anterior es hoy.** Si no sale esta noche, incumple. **Propuesta:** «el jueves 31 o el viernes 1, de 11:00 p. m. a 3:00 a. m.», y confirmarlo el jueves a las 14:00 | José |
| CAL-24 | Pruebas en PostgreSQL «la misma semana del corte», antes del primer cambio (PA-44) | La semana acaba el domingo 3 | José |
| CAL-25 | Lo de AWS antes de ensayar (J4-1 a J4-6) | Antes de las 7:00: certificado, **tres bases** (`<base_ensayo>`, `<base_prod>`, `<base_prod_2>`), secretos, `APP_KEY`, rol del flujo para `main`, identidad de subida ampliada; `AWS_SOLO_CONSTRUIR` quitado y el programador en 0. `<base_imagen>` no hace falta el jueves | José, con AWS |
| CAL-26 | Todo lo que se comprueba en ensayo (CA-41 a CA-49, CA-13) | Cabe de 7:00 a 14:00 solo si todo va seguido, con las fotos (unos 50 GB). **No se ha medido** | José |
| CAL-28 | Verificaciones repetidas en PostgreSQL antes del corte (CA-27) | DOC-38, lo manual y lo de DOC-37, antes del jueves | José |
| CAL-31 | Restaurar un respaldo y ver abrir Documenta (DOC-32 CA-26) | El plan no lo trae | Edwar |
| CAL-35 | El flujo migra la base de la revisión del web | **Propuesta:** antes de las 7:00 la revisión apunta a `<base_ensayo>`, que queda migrada y vacía y recibe la copia; las dos de producción se migran aparte. No se siembra nada | José |
| CAL-36 | La ventana usa la MariaDB del VPS | Se reinició la noche del 29 sin causa conocida | José |
| CAL-38 | «Fuera de cierres de Nómina» (PA-38) y gente disponible | Es la noche de fin de año: turnos que cruzan la medianoche, fin de mes y de quincena, y AWS, Coordinación y José esa noche y el festivo. Que Nómina cierre ese día es un supuesto | José |
| CAL-39 | Ninguna base temporal mientras corre el respaldo semanal | Cae dentro del ensayo (jueves al mediodía, hora sin confirmar): borrar `documenta_clon` y `documenta_vuelta` antes (11:30, propuesta) | José |
| CAL-40 | La vuelta antes de abrir, ensayada (CA-19) | El `down` y `up` ya no tiene noche de reserva: si no se puede esta noche, queda sin ensayar | José |
| CAL-43 | Imagen del corte construida el día anterior (CA-49) | Cualquier commit en `main` después de esta noche es otra imagen. Una alta nueva el jueves pide fusión, snapshot e imagen el mismo día: incumpliría CA-49 y llevaría el corte al viernes | José |

### Decidido por José, o sin problema

| N.º | Regla o decisión | Cómo queda |
|---|---|---|
| CAL-02 | Dos ensayos completos con datos reales (PA-40, CA-13) | **Decidida:** un solo ensayo. Esos textos siguen diciendo dos |
| CAL-03 | De noche, entre semana, de 23:00 a 03:00 | Se cumple: es jueves |
| CAL-23 | «La fecha la fija el ensayo» (PA-38) | **Decidida:** se decide a las 14:00, el 31 o el 1. Falta qué es «salió limpio» (PA-57) |
| CAL-27 | Pasada de archivos cada noche por cron (CA-47, CA-55) | **Decidida:** sin cron antes del corte. Instalarla y correr la primera esta noche es propuesta; antes dijo que la instalaba el jueves |
| CAL-29 | Sin migraciones a `main` en las dos semanas de vuelta | Hasta el jueves 14 o el viernes 15 de enero; un día más si el corte es el viernes |
| CAL-32 | Hasta 48 horas con datos cargados (CA-51) | Se cumple si se borra a las 13:00 (propuesta) |
| CAL-33 | Orden: clon, pasada y fotos | Vuelve a ser el orden del guion |
| CAL-37 | Anunciar lo visible (constitución VI) | **Decidida:** esta noche sí se anuncia |
| CAL-41 | Las tareas programadas se ven correr en el ensayo (CA-12, CA-55) | **Decidida, cambia CA-12:** se prueban después del corte, antes de encenderlas. **Antes de abrir queda sin comprobar** que corran en AWS, una sola vez, y que su alerta salte. De las demás alarmas no dijo nada |
| CAL-42 | Celular y QR contra AWS antes del corte (CA-52) | **Decidida, cambia CA-52:** la noche del corte, sin `documenta-ensayo`. **Riesgo:** si falla, se descubre con el VPS cerrado y el DNS cambiado; ahí se decide abrir o volver |

### Lo que espera a Edwar

José comunica «libertad total, incluido lo que esperaba a Edwar» (no está en `fuentes/`), y decidió él
PA-37 (CAL-06). **No nombró, y no se da por resuelto:** COR-04 (CAL-12), el concepto o PA-26 (CAL-05),
DOC-32 PA-18 (CAL-18), las dos enmiendas de la constitución (CAL-10 y CAL-11), PA-09, PA-12 (la zona
horaria, **antes de las 7:00 del jueves**), CA-26 y los escritos pendientes (CAL-30). Siguen además los
pasos de administrador de DOC-35 (CAL-15), **la firma de las dos críticas, hoy** (CAL-16) y, para el
servidor de pruebas, PA-15.

### Hechos y supuestos

- **Hechos:** hoy es miércoles 30; jueves 31 y viernes 1 (festivo). A la semana del corte, jueves 7 o
  viernes 8; a las dos semanas, jueves 14 o viernes 15. Respaldos semanales del proveedor: jueves 31, 7 y
  14 al mediodía (el del 7 se lleva el respaldo de la noche del corte si sigue en el VPS). COR-08, no
  antes del lunes 4. El certificado del servidor actual vence el 20 de febrero. Ninguna regla `RN-NN`
  cambia; RN-20, RN-25 y RN-33 siguen sin cumplirse hasta encender las tareas.
- **Sin comprobar (supuestos):** que el 31 no coincida con un cierre de Nómina; que AWS y Coordinación
  estén disponibles esa noche y el festivo; que el ensayo quepa de 7:00 a 14:00; y que la noche de fin de
  año tenga tan pocas marcaciones como la franja medida.

## El esquema F-15 y lo que cambió

**Lo que propone F-15:** PostgreSQL 18 en RDS sin acceso desde internet y archivos en S3. Los
datos pasan con el **binlog** (el registro de cambios) de MariaDB, leído por **AWS DMS** (un
servicio de AWS que copia una base en otra y la mantiene al día) hacia tablas creadas con las
migraciones, sin sesiones, caché ni colas. Un servicio en el VPS sube cada archivo al guardarse y
hay una pasada completa cada noche. Todas las conexiones salen del VPS; MariaDB no se abre. Las
pruebas van sobre un clon, con el dominio puesto en el archivo `hosts` del equipo, cron apagado,
correo atrapado y sin escribir en Authentik. El corte es una noche y la vuelta atrás dura dos
semanas, con copia inversa.

**Desde la 0.11 los datos no pasan así:** van con una copia única en la ventana, sin DMS (§3 bis).
El resto del esquema sigue como referencia.

F-15 deja a Edwar tres decisiones (concepto jurídico, copia permanente en AWS y los tres cambios a
la vez) y al arquitecto dos (copia inversa y prueba en celulares).

**Lo que cambió frente a F-15** (lo comunica José, 2026-12-25):

| F-15 decía | Hoy |
|---|---|
| Un servidor EC2 en `us-east-1` | **Fargate** (contenedores que administra AWS, ARM64) en **`us-east-2`**, la única región permitida en la cuenta, con balanceador, dominio y certificado |
| PostgreSQL 18 en RDS | **PostgreSQL 18.3, Multi-AZ**. El RDS **lo comparte PQRSD**, en una base aparte |
| Fase 3: un trigger que convierte las rutas de las fotos | **No hace falta:** las rutas ya son relativas |
| Un servicio en el VPS sube cada archivo al guardarse, más una pasada cada noche | **Solo la pasada de cada noche, por cron** (0.22; P-5) |

## Medido en producción y ya hecho

Todo lo de esta sección **lo comunica José**; se midió o se hizo entre el 23 y el 26 de diciembre
de 2026.

**MariaDB (no MySQL: PA-22).** Versión 10.11.14; zona horaria `SYSTEM`, que es UTC; 53 tablas,
todas `utf8mb4_unicode_ci` y con llave primaria; la base pesa unos 132 MB. `usuarios_hc` tiene 0
filas. Sesiones, caché y cola están en la base; la cola está vacía. Casi no hay marcaciones entre
las 22:00 y las 03:00.

**Volúmenes (26-dic; 0.21; no está en `fuentes/`).** Solo conteos y largos, sin datos personales.

| Tabla | Filas | | Tabla | Filas |
|---|---|---|---|---|
| `documento_versiones` | 53.506 | | `derivaciones` | 1.533 |
| `documentos` | 53.462 | | `recepciones` | 891 |
| `auditorias` | 67.432 | | `carpetas` | 726 |
| `marcaciones` | 37.470 | | `colaboradores` | 722 |
| `notifications` | 37.223 | | `ausencias` | 450 |
| `novedades_turno` | 5.854 | | `casos_cctv` | 85 |
| `supervisiones` | 1.576 | | `users` | 25 |
| `migrations` | 65 | | | |

Vacías: `usuarios_hc` y sus tablas, estadías, sedes, cierres y catálogos. `cache` (23.023 filas) y
`sessions` (296) no se copian.

| Texto | Largo máximo | | Texto | Largo máximo |
|---|---|---|---|---|
| `derivaciones.descripcion` | 4.103 | | `componentes.config` | 857 |
| `casos_cctv.justificacion` | 2.187 | | `notifications.data` | 560 |
| `derivaciones.gestion_realizada` | 2.000 | | `supervisiones.descripcion_punto` | 433 |
| `derivaciones.observacion` | 1.809 | | `avisos.mensaje` | 421 |
| `casos_cctv.descripcion` | 1.443 | | `auditorias.descripcion` | 184 |
| `derivaciones.respuesta` | 1.354 | | `documentos.descripcion` | 112 |
| `auditorias.datos` | 889 | | `documentos.nombre` | 72 |

**Crecimiento:** `documentos` sube unas 1.000 filas por día.

**Archivos.** Solo `storage/app/private/documentos`. El 24-dic a las 23:23 UTC había **52 189
archivos y 49 231 621 798 bytes**; entran unos mil por día; 13 pasan de 8 MB y el mayor pesa
14 MB.

**Tareas programadas.** **El cron de Documenta no corre en producción desde el 2026-11-11.** El
último aviso de derivaciones fue ese día a las 19:44, hay 0 novedades «sin entrada» y 10 casos
pendientes quedaron sin aviso (PA-32).

**Ya hecho:**

| Cuándo | Qué |
|---|---|
| 23-dic, 22:00 | Binlog encendido: formato ROW, imagen FULL, solo `repository_medellin`, 10 días, `log_bin_trust_function_creators` en 1. Crece unos 28 MB por día. MariaDB se reinició sola el 24-dic a las 06:03 UTC y volvió con el binlog; **la causa no está confirmada**. Se encendió para DMS, que ya no se usa (PA-39) |
| 24-dic | Ensayo en AWS con datos de demostración (rama `ensayo/aws`), con la base `cem_app1` aislada de PQRSD |
| 24-dic | El bucket de producción quedó solo para Documenta. El interruptor `DocumentaFotosReales` está en «no»: hasta el corte nadie lee ni borra. Solo sube una identidad del VPS, a `documentos/*`, desde su IP, y vence el 2027-03-31. Hay un bucket de pruebas aparte. SISPAM perdió su permiso sobre el bucket, con el visto bueno de José |
| 24-dic | **Primera copia de los archivos de producción a S3**, completa y verificada por los dos lados (ver el aviso de abajo). La llave de subida se borró el 25-dic |
| 25-dic | DOC-40 construida y en verificación en AWS (imagen `ensayo-2`). La verificación (ARS-07) va a medias |
| 26-dic | 18:29 UTC: segunda subida de archivos de producción a S3, con llave nueva del usuario de subida. Subió 1.351 archivos nuevos, sin errores. El bucket quedó con 53.540 objetos y 50.487.256.785 bytes; el servidor tenía 53.543 archivos en ese momento (3 llegaron mientras corría). El conteo exacto se hace en la ventana del corte (CA-47) |
| 26-dic | **Puente del camino B (§3 bis)** (lo comunica José, 2026-12-26; no está en `fuentes/`). AWS lo creó: pila `cem-prod-documenta-puente`, 8 recursos nuevos, nada en `cem-prod` ni en el grupo de la base. José probó el túnel desde el VPS a las 19:07 UTC: el 3306 del puente respondió con el saludo de MariaDB 10.11.14, sin usuario ni consultas. No viajó ningún dato. El túnel se cierra y el puente queda apagado hasta el ensayo con datos reales |

**La pasada nocturna todavía no está instalada** (desde la 0.22 no hay servicio al guardar). **0.23
(José, 2026-12-27; lo comunica José):** no se instala aún; José sigue **con la pasada a mano** hasta la
semana del ensayo. La última fue el 26-dic (el bucket quedó en 53.540 objetos): lo que entró a
producción después no está en S3.

**Datos del servidor de producción, confirmados** (0.23; lo comunica José, 2026-12-27; no está en
`fuentes/`): el servidor web es **Apache**, el VPS está en hora **UTC** y la región es **`us-east-2`**.
La zona horaria de la aplicación sigue sin confirmarse (PA-12).

**Dominio y respaldos del VPS** (0.24; lo comunica José, 2026-12-28; no está en `fuentes/`):

- **El DNS del dominio lo administra José, desde la cuenta de Hostinger.** El cambio de la noche del
  corte y el subdominio del ensayo los hace él.
- El VPS tiene **respaldos automáticos del proveedor cada semana, del servidor completo**
  (Documenta, `farmacia` y `sispam2` juntos), **guardados en Estados Unidos**. Hay dos, del 17 y del
  24 de diciembre (245 y 274 GB), lo que indica que **se conservan unas dos semanas**. Restaurar uno
  tarda **unas 9 horas y devuelve todo el servidor**.
- **No sirven como vuelta atrás de la mudanza:** para eso va el respaldo propio de la noche del
  corte.
- **Snapshots manuales del VPS:** hoy **no hay ninguno** (el del 23 de diciembre ya no aparece).
  **José saca uno nuevo a mano antes de cada noche que toque producción** (el paso a `main` y el
  corte). El snapshot también copia el servidor completo: **no se saca mientras exista una base
  temporal con datos reales; se borran antes** (PA-52; 0.28). Cuánto se conserva un snapshot manual
  no está dicho.

**Entrega 3, construida** (0.23; 2026-12-27). ARC-01 a ARC-13, **sin push**: ARC-01 a ARC-12 en los
commits locales `3f5f472` a `0a8bb61`, y ARC-13 (la pasada como `root`, PA-43) en un commit local
posterior. Hasta ARC-12, suites completas sin fallas en SQLite, MariaDB y PostgreSQL, y recorrido en
local con los archivos en disco. ARC-13 se anotó con sus pruebas en SQLite (`tasks-entrega-3.md`).
**No se ha probado contra S3 de verdad:** falta J-1 a J-3, en AWS y en el VPS.

**Entrega 3, en pruebas** (0.25; lo comunica José, 2026-12-28). **Fusionada en `develop` (PR #122)** y
desplegada en el servidor de pruebas; **las comprobaciones a mano pasaron**. Reemplaza el «sin push» del
párrafo anterior; J-1 a J-3 siguen pendientes. Las **carpetas y ramas** de la entrega 1 y de PA-36, ya
fusionadas, **se borraron**. La rama de la entrega 3 se borró en GitHub; **la local sigue**.

**Imagen del ensayo 3** (0.25; lo comunica José, 2026-12-28): **AWS la está construyendo** con el zip.
Todavía no se informa que esté lista.

**Ensayo 3 en AWS, primer intento** (0.26; lo comunica José, 2026-12-28). **No arrancó.** AWS cambió la
imagen y subió el servicio de 0 a 1 en el mismo paso, y se encendió también una tarea de la versión
anterior (la del ensayo 2). Esa llegó primero a la base vacía, corrió sus migraciones y sembró los datos
de demostración. La del ensayo 3 falló después en
`2026_12_26_000001_numeros_sin_signo_en_postgresql` (`SQLSTATE[42710]`: la restricción ya existía).
**No fue el código:** la base ya no estaba vacía. AWS dejó el servicio en 0 y reintenta con la base
recreada y una sola versión; **todavía no se informa el resultado**. De ahí salen las reglas de §4 para
encender el servicio.

**Datos de AWS del 2026-12-28** (0.26; lo comunica José):

| Qué | Dato |
|---|---|
| Respaldos de la base de producción en RDS | Automáticos, **14 días**. La base es Multi-AZ y tiene protección contra borrado. Hay **1 copia manual** (según el plan, no vence sola). Contesta lo pedido a AWS para la pregunta Q7 del plan |
| Archivos del ensayo de DOC-40 | Los **203** se borraron del bucket de pruebas el 2026-12-28 a las **18:23:52 UTC**. Es la constancia de la **PA-04 de DOC-40** (no la PA-04 de esta spec). Ese bucket **nunca tuvo el versionado activo** |
| Cargas por partes a medias | Se borran solas: al día en el bucket de pruebas y a los 7 días en el definitivo |
| Permisos de la tarea del ensayo | Ya sin `GetObjectAcl`. **Conserva `PutObjectAcl` hasta probar una subida sin él** (pendiente) |
| Inspector, imagen del ensayo 3 | **0 críticas y 20 altas**, todas de paquetes de Debian sin arreglo publicado: `krb5` 11, `sqlite3` 6, `git` 2 y `liberror-perl` 1. `git` y `liberror-perl` solo hacen falta para construir, y **la imagen de producción construida en local no los trae** |
| Espera del balanceador | **120 s** desde el 18 de diciembre |
| Tamaño de la tarea del ensayo | 1 vCPU y 8 GB |

**Datos del 2026-12-30** (0.29; lo comunica José; los del servidor actual, leídos por él a las
8:05 a. m.):

| Qué | Dato |
|---|---|
| Cuenta de AWS de producción | A nombre de «Comite de Estudios Medicos», Colombia |
| Presupuesto | **US$750 al mes, compartidos.** La parte de Documenta (unos US$138) **la confirma Edwar** en PA-37 |
| Inspector | **Anticipo, leído de la imagen del ensayo 3:** **2 críticas** en `perl` (CVE-2026-151128 y CVE-2026-151129, `Module::Load`) y unas **25 altas sin arreglo**: `krb5` 11, `sqlite3` 6, `openssl` 4, `glibc` 3 y `perl` 1. El 29 a las 2:50 p. m. Inspector sumó 10 a las 20 que anota el plan. **Nada está aceptado** |
| Imagen para la revisión | AWS construye hoy la de producción **solo para que Inspector la revise** (etiqueta `revision-ef08a0f`), sin desplegarla. No es la imagen del corte |
| **Lista de la imagen de producción** (cerca de las 11 a. m.; reemplaza el anticipo) | **27 sin arreglo en Debian 12:** 2 críticas (`perl`) y 25 altas (`perl` 1, `krb5` 11, `sqlite3` 6, `openssl` 4, `glibc` 3). Composer: 0 avisos. José firma sus 27 líneas con fecha 2026-12-30; las 2 de Edwar, sin respuesta escrita todavía. AWS vuelve a leer la lista el viernes al mediodía y a las 22:45 |
| `linux-libc-dev` | La imagen revisada **todavía lo trae** (en el ensayo 3 dio 17 críticas y 189 altas, aparecidas un día después de subirla). Corregido en el `Dockerfile`, construido y revisado en la rama de vulnerabilidades (commit local `11a3b45`); falta que llegue a `develop` |
| Plan B de AWS: quitar `perl` de la imagen | **No se hace todavía** (José). Se está averiguando |
| Ensayo 3 | En 0 (7:57 a. m.) |
| Bucket de pruebas | Vacío (8:06 a. m.; 18 archivos), con la constancia de la PA-04 de DOC-40 en el documento de AWS |
| Secreto | Se puede borrar y recrear con el mismo nombre |
| Subredes del balanceador | Son las de `PROXIES_CONFIABLES` |
| `documentos.uuid` en producción | `char(36)`: la base de la vuelta atrás (`documenta_vuelta`) se crea con la conexión `mysql` |
| Certificado del servidor actual | Vence el **20 de febrero de 2027**: cubre las dos semanas de vuelta atrás, también si el corte pasa al 10 |
| Correos con un espacio dentro, en producción | **0 usuarios y 0 personas de campo**: la regla nueva no deja a nadie sin poder guardar su ficha |
| MariaDB del servidor actual | Sin cifrado de conexiones (`have_ssl DISABLED`) |
| Bases temporales, marca y pasada nocturna | Ninguna a las 8:05 a. m. |
| Pico de conexiones | **El de hoy no sirve**: MariaDB se reinició la noche del 29. Se vuelve a leer antes del corte (PA-12; 0.30: se propone el viernes 1 al mediodía) |

**Entrega 1, en pruebas** (0.22; lo comunica José, 2026-12-26; no está en `fuentes/`). El **PR 120 se
fusionó en `develop` (`fa1debe`)** y está desplegado en el servidor de pruebas, con GitHub Actions en
verde. El PR llevó hasta el commit `b1bed15`. José probó a mano el ingreso, la búsqueda con y sin
tilde, la auditoría, un caso de derivación, uno de CCTV y un Excel: **todo funcionó**.

**PA-36, dependencias** (hecha, 2026-12-27). Commit `c18af35`, unido a la rama de la entrega 3.
**Fusionada en `develop` por PR, desplegada en el servidor de pruebas y probada a mano por José**
(2026-12-28). Todavía **no está en `main`**, que sigue bloqueado (0.25: por DOC-35 y DOC-37, F-16). El
detalle está en `tasks-pa36.md`.

- Laravel quedó en **12.78.0** y Filament en **5.12.7**, sin cambiar de versión mayor.
  `composer audit`, **sin avisos**.
- La primera tanda (commit `f237551`, 2026-12-26) detuvo Filament en 5.10.3, con 5 avisos altos y 10
  medios: la 5.12.x hacía fallar una prueba de DOC-26 CA-14. **0.23 (José, 2026-12-27; lo comunica
  José), opción 1:** se ajustó **solo** esa prueba para que espere el error de validación en el
  motivo (`data.motivo`). Sigue sin haber error del servidor.
- Entre lo que se cierra está un aviso alto (GHSA-qvqf-qc49-v7f8, «Mounted action authorization can
  be bypassed», 7,1) que afecta de 5.0.0 a 5.12.0: **sigue en producción hasta que esto llegue a `main`**.
- `npm audit`, como dato de la primera tanda: 3 críticos y 3 altos, todos en dependencias de
  desarrollo.

> **Contradicción abierta (PA-25).** La copia de los archivos de producción a AWS **ya se hizo**.
> Pero DOC-32 (PA-16 y CA-21) y esta spec (§5, PA-10 y CA-20) dicen que ninguna copia sale a AWS
> antes del concepto jurídico sobre la Ley 1581, y las fotos de personas son datos personales
> (constitución V). DOC-40 (rama `ensayo/aws`) dice además que ningún dato ni foto de producción
> va a AWS. José comunica que el 24-dic Edwar aplazó el concepto y autorizó empezar la subida; **no
> está escrito en `fuentes/`**. Esta spec no la resuelve.
>
> **0.21 (José, 2026-12-26; lo comunica José):** ratificó la copia del 24-dic y que se sigan
> subiendo los archivos nuevos (PA-25), y aceptó la excepción para que se queden en el bucket hasta
> el corte (PA-27). Edwar dijo que sí; **su mensaje escrito queda pendiente para `fuentes/`**.
> Mientras tanto, el choque con los textos citados arriba sigue a la vista, y el concepto jurídico
> para la base sigue abierto (PA-26).
>
> **0.24 (lo comunica José, 2026-12-28):** los ensayos con copia de producción (base y fotos) van a AWS
> sin esperar el concepto (PA-26, PA-45). Para el corte, sigue abierto. Ver «Contradicciones y
> riesgos».

## Palabras que se usan en esta spec

| Palabra | Qué es |
|---|---|
| **Motor (de base de datos)** | El programa que guarda los datos de Documenta. Hoy es MySQL; si Edwar decide migrar, pasa a PostgreSQL |
| **PostgreSQL** | Otro motor de base de datos, gratuito, que AWS también administra en RDS |
| **RDS** | La base de datos que AWS administra (respaldos, actualizaciones, encendida). Existe para MySQL y para PostgreSQL. En AWS ya hay uno de PostgreSQL (Edwar, 2026-12-17) |
| **SQLite** | Una base de datos pequeña, en memoria, donde corren hoy las pruebas automáticas porque es rápida. Deja pasar cosas que MySQL y PostgreSQL rechazan |
| **Intercalación** | La regla con que el motor compara y ordena textos: si «José» y «jose» son iguales, si «Á» va con la «A» |
| **Migraciones** | Los archivos del código que crean y cambian las tablas, uno por cambio. Hoy hay 65 |
| **Copia de producción** | Una copia completa de la base de datos real, con datos personales |
| **Piloto local** | La prueba que pidió Edwar el 2026-12-17: Documenta en PostgreSQL 18, en el equipo de Brandon, con datos de demostración, para saber qué pasaría si se migra. Nunca usa una copia de producción ni se conecta a AWS. **No es el ensayo** ni aprueba la migración |
| **Rama de ensayo** | `ensayo/postgresql`, sacada de `develop` para el piloto. Lleva los arreglos que se le hicieron a Documenta para que funcione en PostgreSQL. No se fusiona con nada ni lleva PR |
| **Contador (secuencia)** | El número que la base le da al siguiente registro de cada tabla. Después de copiar, debe quedar por encima del último número copiado |
| **Transacción** | Un grupo de cambios que la base guarda entero o no guarda: si algo falla a la mitad, se deshace todo |
| **Ensayo** | Hacer toda la migración con una copia de producción, sin cambiar nada de lo que usa la gente, para encontrar problemas y medir cuánto dura |
| **Corte** | El rato en que el sitio queda en mantenimiento mientras se pasan los datos |
| **Vuelta atrás** | Los pasos para regresar a MySQL si algo falla |
| **GitHub Actions** | El servicio que hoy despliega Documenta cuando se fusiona a `develop` o `main`. También puede correr las pruebas automáticas antes de fusionar, en un servidor propio (la rama `chore/ci-runner-propio` lo pone en el VPS) |
| **PR** | La solicitud para fusionar una rama en otra (por ejemplo, de `develop` a `main`), donde se revisa antes de aceptarla |

## Comportamiento

### 0. Cómo está hoy (leído del código)

| Tema | Hoy |
|---|---|
| Motor | MySQL en local (Laragon), en pruebas y en producción. Las pruebas automáticas, en SQLite |
| Cómo compara los textos | La base se crea con la intercalación `utf8mb4_unicode_ci` (`docs/INICIO.md` y el valor por defecto de la configuración; en producción se confirma, PA-12): **no distingue mayúsculas ni tildes, y trata la «ñ» como «n»** |
| Zona horaria | La aplicación trabaja con la hora de Bogotá (`America/Bogota` en `.env.example` y en el horario hábil de `config/repositorio.php`; la de cada servidor se confirma, PA-12). La conexión a MySQL no fija zona: usa la del servidor de MySQL |
| Fechas y horas | Dos maneras: la mayoría de las columnas (creado, marcada, atendida, respondida…) usan un tipo que MySQL convierte según la zona de la conexión; otras (la visita de supervisión, las horas de los casos de Seguridad CCTV, el ingreso y el egreso de las estadías) se guardan tal cual. Además hay fechas solas (fecha del documento, ausencias) y horas solas (hora del requerimiento, horario de los tipos de turno) |
| Sí/no | Unas treinta columnas, guardadas por MySQL como 0 y 1. Tres pueden quedar sin respuesta: EPP recibidos, «¿Se cumplió?» y «¿Se hizo la derivación?» |
| Datos en formato JSON | Seis columnas: la configuración y los módulos del componente, los días de los tipos de turno, los días de descanso de las personas de campo, los roles de los avisos y los datos de la auditoría. Ninguna consulta busca dentro de esas seis: se leen enteras. **Pero sí se busca dentro de los avisos de la campana**, que la base guarda como texto y no como JSON: al atender una derivación se retiran sus recordatorios buscando el número de la derivación dentro del aviso (corregido en v0.3; el diagnóstico lo encontró) |
| `enum` y datos binarios | **No hay.** Los estados y tipos se guardan como texto; los archivos están en el disco, no en la base |
| Números «sin signo» | Unas treinta columnas de números están declaradas «sin signo». En MySQL eso impide guardar negativos y da el doble de rango; **PostgreSQL no tiene ese tipo**: acepta negativos y el tope se reduce a la mitad. Solo importa en seis columnas pequeñas (tiempo en calle en años, meses y semanas, minutos tarde de una marca y dos de orden), que pasan de 65 535 a 32 767. El tiempo en calle acepta hoy hasta 65 535 a propósito (DOC-26 CA-11) |
| Borrado lógico | En esta rama, solo las derivaciones (RN-35). **A `develop` llegó el 2026-12-17 el de los componentes** (DOC-37, CLI-02): el superadministrador elimina un componente desactivado y vacío, y queda guardado como eliminado, igual que una derivación |
| Consultas escritas a mano | Unos 17 lugares |
| Búsquedas con LIKE | Unas 30 en el código, más los buscadores de las tablas hechas con Filament |
| Migraciones | 65 en esta rama. A `develop` llegaron dos más el 2026-12-17: la de «Contraseña personalizada» (DOC-35: un sí/no «debe cambiar la contraseña» en las cuentas) y la de DOC-37 (quién creó cada componente y su borrado lógico). El piloto las prueba (su sección 2) |
| Pruebas en GitHub Actions | **Ninguna en las ramas fusionadas.** El único flujo (`deploy.yml`) compila y despliega. Las pruebas se corren a mano antes de fusionar, y la verificación contra MySQL también (por ejemplo, con `DB_CONNECTION=mysql` y `--filter`). La rama `chore/ci-runner-propio`, **sin fusionar**, agrega un flujo «Pruebas» que corre la suite en MySQL 8.4 (§7), **solo en los PR a `main` y a mano**, en un servidor propio en el VPS y dentro de Docker |
| AWS | En AWS ya hay un RDS PostgreSQL (Edwar, 2026-12-17). Documenta no lo usa: todos sus ambientes siguen en MySQL. Su versión y para qué ambiente es no se conocen (PA-03) |
| Otras aplicaciones | Documenta tiene **una sola conexión**, a su propia base. Las apps comparten las cuentas de Authentik por la API de Authentik (DOC-22), no la base de datos. Producción comparte el VPS con SISPAM (`docs/context/project.md`): no se sabe si comparten también el servidor de MySQL (PA-09) |

### Entrega 1. Compatibilidad con los dos motores

**Aprobada** (José, 2026-12-25, con la aprobación que le dio Edwar; lo comunica José). El
2026-12-26 José resolvió cómo se busca sin tildes ni mayúsculas (PA-04): la entrega 1 cambia
también las búsquedas, para que todas pasen por un solo punto común.

Se rehacen por el flujo normal los arreglos que el piloto hizo en la rama `ensayo/postgresql`. El
código de allí **no se fusiona**. Funcionan igual con el motor de hoy, así que pueden llegar a
`develop` y a `main` **antes** del cambio de motor, sin AWS y sin importar cómo se pasen los datos.
Sin esta entrega en `main` no se puede ensayar la copia con datos reales.

**En este orden** (guía `despliegue-paso-a-paso.md` §2.2, rama `ensayo/postgresql`):

| Paso | Arreglo | Qué queda funcionando en PostgreSQL | ¿Cambia algo hoy? |
|---|---|---|---|
| 0 | J, parte 3, y «Pruebas» | Las pruebas que fallaban en MySQL (7, medidas el 2026-12-17) vuelven a pasar y la suite completa no se corta a los 5 minutos en Windows | No: solo pruebas |
| 1 | A y J parte 1, **juntas** | Se crean casos de derivación y de Seguridad CCTV, la carga masiva, y se desactivan sedes, sin repetir códigos aunque haya casos viejos sin número | En MariaDB nada visible, salvo que se corrige el error `1213` al numerar dos casos a la vez (CA-09), como CMP-07 hace con los repetidos |
| 2 | B y J parte 2 | Atender una derivación (primero), la analítica de supervisión, «No encontrado» ante una dirección mal escrita y el mensaje de documento repetido en Usuarios HC | Casi nada: ver abajo |
| 3 | C y D | Números sin signo, y buscar, repetir y ordenar sin distinguir mayúsculas ni tildes. Son dos migraciones que **con el motor de hoy no hacen nada**. Además, toda búsqueda pasa por un solo punto común, que con el motor de hoy hace la misma consulta (PA-04) | Solo el campo «Orden»: ver abajo |
| 4 | I | Las filas empatadas salen siempre en el mismo orden | Sí, apenas: ver abajo |
| 5 | H | La herramienta que copia todos los datos de un motor al otro, en los dos sentidos, y comprueba que quedaron iguales | No: es para quien opera el servidor |

**F y G (Docker y GitHub del ensayo) no se llevan.**

**Entra además, aunque el piloto no lo cubre** (José, 2026-12-25; lo comunica José): la tarea
CMP-07 del plan, sobre dos guardados al mismo tiempo. Hoy, en grupos de custodia, tipos de
documento, puntos críticos, tipos de turno y cuentas, el segundo recibe un error del servidor; debe
recibir el mensaje de dato repetido (CA-03).

Es del mismo tipo la corrección al numerar los casos (CA-09): hoy, con MariaDB en producción, dos
registros que se cruzan pueden dejar a uno con un error del servidor. Arregla un error y no cambia
lo que se ve.

**Con ellos van** (guía §2.2): las dos migraciones de C y D; la suite en PostgreSQL en GitHub
Actions en los PR a `main` (CA-21, PA-07); `pdo_pgsql` en la lista de producción de
`CLAUDE.md`; y, anotadas para quien programe, las reglas que deja D (§2.7 de la guía): toda columna
de texto nueva lleva la misma regla de comparación (salvo las excluidas en CA-36), no se usa `ILIKE`, toda búsqueda de texto pasa
por el punto común (PA-04), se cuida dónde quedan los
vacíos al ordenar y los empates se resuelven con el número de identificación.

**Lo que deben notar los usuarios: nada en el uso normal, con dos excepciones** (la dirección mal
escrita y el campo «Orden»). No lleva entrada en `CHANGELOG.md`.
Tres detalles, para que Edwar los conozca:

- **Orden entre empates (I).** En auditoría, marcaciones, derivaciones, novedades y otras listas y
  sus Excel, dos registros con la misma fecha y hora pueden salir en un orden distinto al de hoy.
  A partir de ahí salen siempre igual. No cambia ningún criterio de orden.
- **Dirección mal escrita (B): es un cambio visible**, una corrección del mismo tipo que las de
  CA-09 y CMP-07. Hoy MariaDB acepta letras pegadas al número y abre el registro de ese número
  (comprobado por `qa`): `/colaboradores/1abc` abre la persona 1, `PATCH /colaboradores/1abc/estado`
  **la desactiva**, `/admin/usuarios/1abc` abre la ficha y el `PUT` la guarda; pasa igual en
  derivaciones, Seguridad CCTV y enlaces de turno. Con CMP-04 todas responden «No encontrado» (404)
  en los dos motores. No era una puerta abierta: los permisos se comprueban sobre el registro que se
  abre. Las direcciones bien escritas no cambian, y ninguna que genere la aplicación va así.
- **Campo «Orden» de los tipos de turno: ya no acepta decimales.** Antes se podía guardar un 1.5;
  ahora pide un número entero de 0 a 65535 (CA-31). **Aceptado** (José, 2026-12-26; lo comunica
  José).

**Además, dos mejoras en casos de borde** (salieron al construir CMP-07). Corrigen fallos, no son
excepciones al uso normal:

- Dar de alta un tipo de documento como «Acta-1» cuando ya existe «Acta 1» hoy da un error del
  servidor, aunque nadie más esté guardando. Ahora da el mensaje de nombre repetido.
- Cuando dos administradores dan acceso a la misma persona a la vez, el segundo ya no pisa en
  silencio el rol que dio el primero: recibe «Esa persona ya tiene acceso aquí; edítala desde la
  lista.».

**El código avanzó desde el piloto.** Lo que haya entrado a `develop` después del 2026-12-18
(consultas, listas, columnas de texto o números nuevos) también debe cumplir los criterios de
esta entrega: no basta con copiar los cambios de la rama de ensayo.

### 1. Lo que los usuarios no deben notar

Fuera del corte (punto 2) y de las dos excepciones de la entrega 1 (la dirección mal escrita y el
campo «Orden») y de las diferencias menores que se listan debajo de la tabla, **nadie debe notar el
cambio de motor**:

| Qué | Hoy, con MySQL | Con PostgreSQL debe |
|---|---|---|
| **Buscar** | En todos los buscadores (documentos, personas de campo, marcaciones por cédula, «En turno», derivaciones, supervisión, auditoría, usuarios, Seguridad CCTV, Usuarios HC y los buscadores de las tablas) «jose», «JOSE» y «josé» encuentran «José»; «pena» encuentra «Peña» | Lo mismo (la «ñ», PA-05), y con el volumen de producción **ninguna búsqueda tarda a la vez más de 1 s y más de un 20 % por encima de MariaDB** (PA-04). Todas pasan por un solo punto común; el detalle lo fija el plan |
| **Signos en la búsqueda** | En documentos, «50%» y «a_b» se buscan como texto, no como comodines | Lo mismo |
| **Lo repetido** | Una sede «Belén» y otra «belen» en el mismo componente no pueden convivir; igual con grupos de custodia, tipos de documento, puntos críticos, códigos de tipo de turno y el correo, el documento y el alias de las cuentas | Lo mismo (PA-06), con el mensaje de hoy y nunca un error del servidor, también si dos personas guardan a la vez |
| **Orden alfabético** | La «Á» va con la «A» y las mayúsculas con las minúsculas: «Ángela» queda junto a «Andrés», no al final | Lo mismo |
| **Orden de las listas** | Buscar por cédula pone primero la coincidencia exacta; las derivaciones pendientes van primero; los datos vacíos quedan en su lugar | Lo mismo. (PostgreSQL pone los vacíos al otro extremo que MySQL: donde se vea, se corrige) |
| **Horas y fechas** | Hora de Bogotá; en pantalla en 12 h («5:09 p. m.»); en los Excel para Nómina y en los campos de fecha y hora, en 24 h; los filtros «desde / hasta» incluyen todo el día | Lo mismo, **para lo guardado antes y después del corte**: ni una hora corrida |
| **Direcciones** | Documentos, carpetas y recepciones se abren por su dirección; los enlaces por cédula `/t/…`, `/d/…` y el de Seguridad CCTV, los QR impresos y los enlaces de carga | **No cambian.** Los códigos de las direcciones pasan tal cual |
| **Dirección mal escrita** | Una dirección con el número o el código cambiado a mano responde «No encontrado», salvo un número con letras pegadas, que abre el registro del número | «No encontrado» también en ese caso (entrega 1), nunca un error del servidor |
| **Códigos de los casos** | DC-001, DC-002…; CCTV-001…: nunca se repiten ni se reinician (RN-29), aunque dos personas registren a la vez | Lo mismo |
| **Reportes y cifras** | Reporte de turnos para Nómina, indicadores y Excel de derivaciones, analítica de supervisión (con los casos escalados), reporte y Excel de Seguridad CCTV, numerito de cada pestaña de la campana, quién está en turno (la última marca de cada persona) | **Las mismas cifras** con los mismos filtros |
| **Ingreso** | Authentik liga por el usuario **tal cual** (DOC-22: «ADMINDOCUMENTA» no liga con «adminDocumenta»); el ingreso de emergencia encuentra la cuenta por documento, alias o correo | Lo mismo (el correo, según PA-06) |
| **Tareas programadas** | Cierre de turnos sin salida (RN-20), «no registró entrada» (RN-25), aviso de derivación vencida (RN-33) | Lo mismo, a su hora y una sola vez |
| **Usuarios HC: dos guardan la misma ficha a la vez** | El segundo recibe el mensaje de documento o ficha repetidos | Lo mismo, no un error |

**Diferencias conocidas entre motores después de la entrega 1:**

- En PostgreSQL, al buscar, «¡» y «!» se encuentran entre sí, igual que «é» y «e»; en MariaDB no.
- En un buscador que no trata los signos como texto, teclear `\` justo antes de un signo poco común
  que PostgreSQL convierte en comodín (`%` o `_`; por ejemplo «﹪») deja un comodín suelto. No da
  error ni salta permisos.

### 2. Lo que sí notan

Lo mismo que ya dice DOC-32 para la mudanza: el rato de mantenimiento, **volver a iniciar sesión
una vez** (las sesiones no se copian), un formulario abierto en ese momento que responde «la página
expiró» y una carga por tandas a medias que hay que repetir. El motor cambia la misma noche de la
mudanza (PA-01), así que es **un solo corte y un solo aviso**; el corte puede durar más que una copia
de MySQL a MySQL, y lo que dure se mide en el ensayo.

### 3. Migración de los datos

- **Se copian todas las tablas del negocio**, con sus números de identificación. **No se copian**
  la caché, las sesiones ni la cola de trabajos (con DOC-32 pasan a Redis en enero); por eso todos
  vuelven a iniciar sesión. Si Redis no llegara en enero, esas tablas nacen vacías en PostgreSQL.
- **Se cuida cada clase de dato:**

  | Dato | Qué tiene que quedar igual |
  |---|---|
  | Textos | Tildes, «ñ», emojis y saltos de línea, sin cambiar ni un carácter. Lo que PostgreSQL no admita en un texto se detecta en el ensayo, no en el corte |
  | Sí/no | Cada respuesta; y en las tres que pueden quedar sin responder, los tres valores: Sí, No y sin respuesta |
  | Fechas y horas | La fecha y la hora que se ven hoy en pantalla, en las dos maneras de guardar de MySQL (punto 0). La zona de la conexión de la copia es la causa típica de un corrimiento de cinco horas |
  | Fechas solas y horas solas | Iguales |
  | JSON | El mismo contenido (la configuración de cada componente, sus módulos, los días de turno y de descanso, los roles de los avisos y los datos de la auditoría) |
  | Coordenadas | Los mismos siete decimales |
  | Códigos de las direcciones | Iguales, para que no cambie ninguna dirección |
  | Derivaciones y componentes eliminados | Siguen eliminados, con su fecha de eliminación: las derivaciones no reaparecen en el reporte, y los componentes (DOC-37) no reaparecen donde hoy no se ven, como el selector «Componente». Quién creó cada componente (DOC-37) también pasa igual, y queda vacío en los que no lo dicen |

- **Los números siguen desde donde iban.** El primer documento, marcación, novedad, caso,
  supervisión, ficha, estadía o registro de auditoría que se cree después del corte recibe un
  número mayor que todos los copiados, sin error.
- **El registro de migraciones queda igual.** Después del corte, desplegar no intenta volver a
  crear tablas que ya existen.
- **Ensayo completo antes del corte real, con copia de producción: dos** (PA-40, resuelta en la
  0.23), el segundo con el procedimiento final y cronometrado. **0.24 (lo comunica José, 2026-12-28):**
  los hace José, **sin esperar el concepto jurídico** (§5). El primero copia desde un **clon** de la
  base (PA-49) y el segundo, **desde otro clon**: para ensayar no se detiene producción. En cada ensayo
  se comprueba (**calendario del 2026-12-29: incumple «dos ensayos», sin resolver; CAL-02**):
  - el conteo de filas **tabla por tabla igual** entre MySQL y PostgreSQL;
  - una **muestra campo por campo** de cada tabla principal, con los casos difíciles de la tabla de
    arriba;
  - **los reportes del punto 1** con los mismos filtros, lado a lado, en MySQL y en PostgreSQL;
  - que se recorren las pantallas principales y las direcciones (incluido un QR impreso);
  - **cuánto dura el corte** (se mide, no se supone).

  Queda un informe del ensayo **sin datos personales** en la carpeta de esta spec.

#### 3 bis. Cómo pasan los datos: copia única en la ventana (PA-24, resuelta)

**Decidido (José, 2026-12-25, con la aprobación completa de Edwar que él comunica): los datos pasan
con una copia única en la ventana del corte**, con la herramienta `datos:copiar` (arreglo H),
**sin réplica con DMS** (camino B). El corte pasa de 5 a 15 minutos a **30 a 60 minutos sin
escritura**, y la copia cuesta menos de USD 1 frente a USD 20 a 34 al mes y 3 a 5 días de trabajo
de la réplica (lo informa AWS, lo comunica José). Se aparta de F-15 en este punto.

- Cada ensayo y el corte copian la base de una vez; no queda una copia viva en AWS.
- El clon de pruebas se llena con la misma herramienta, no desde una base replicada.
- La copia necesita un camino entre las dos bases sin abrir MariaDB; lo define el plan. El puente ya
  está creado y probado, y queda apagado hasta el ensayo con datos reales (lo comunica José,
  2026-12-26; ver «Medido en producción y ya hecho»).
- El binlog ya no hace falta para la mudanza: qué se hace con él, PA-39.

**Entregas 2 y 5** (insumos de la 0.23, José, 2026-12-27; aprobadas en la 0.24, lo comunica José,
2026-12-28):

- El puente ya existe y el túnel está probado.
- La copia es única, en la ventana del corte.
- El plan debe traer una **alternativa para ensayar con datos reales sin esperar a `main`:** copiar
  desde un **clon de la base** de producción, llevado antes a las migraciones nuevas. Sigue siendo una
  copia con datos personales, así que le valen §5 y PA-26. Dónde vive el clon y si cuenta como ensayo
  completo: PA-49.
- **0.24:** el clon vive en el servidor actual o dentro de AWS, sin tocar la base que usa la gente ni
  las de `farmacia` y `sispam2`, y **cuenta como el primer ensayo**. En el servidor actual se crean
  solo la base inventada de prueba, el clon y la base de vuelta, **en horas tranquilas, una por una
  por José**, y se borran al terminar. El túnel lo abre José, como `root` y con la llave del túnel; el
  puente lo enciende y apaga quien administra AWS, cuando José lo pide. **El corte copia la base real,
  ya migrada y con `main` desbloqueado**; el clon migrado sirve solo para ensayar. **El borrado no
  alcanza los respaldos del VPS:** si la base inventada, el clon o `documenta_vuelta` existió un
  jueves al mediodía, queda en el respaldo del proveedor unas dos semanas (§5).

La comparación que sigue queda como registro de la decisión. **La columna A está descartada.**

| | **A. Copia continua con DMS** (F-15) | **B. Copiar en la ventana del corte** con la herramienta `datos:copiar` (arreglo H) |
|---|---|---|
| Cómo es | AWS carga la base y la mantiene al día desde el binlog hasta el corte | Con el sitio en mantenimiento, se copia toda la base de una vez |
| A favor | La noche del corte los datos ya están. El clon de pruebas se refresca cuando se quiera. El binlog ya está encendido | Ya existe, verifica filas, contenido, contadores, horas y tildes, y **sirve también de vuelta**. Sin piezas nuevas en AWS. No deja una copia permanente. Con 0,1 GB, F-15 calcula minutos |
| Lo que cuesta | Una instancia de DMS (del presupuesto compartido), un usuario de réplica, un túnel permanente y alarmas. Aplicar cada migración en los dos lados y congelar el esquema antes del corte | Construir el camino entre las dos bases sin abrir MariaDB (lo define el plan). El rato de la copia va dentro de la ventana |
| Lo que arriesga | **Sin probar** de MariaDB 10.11 a PostgreSQL 18, ni con el binlog filtrado. Puede cortar textos largos dejando solo un aviso, no mueve los contadores, puede convertir mal horas, sí/no o JSON, y una tarea reiniciada puede vaciar el destino. Deja en AWS una copia viva de datos personales (PA-27) | **Nunca se probó con MariaDB** (el piloto usó MySQL 8.0.46) ni con datos reales: falta medir cuánto dura. *(0.24: después se probó con MariaDB en CA-38, con datos de demostración)* |
| Lo que dura la ventana | La ponen las verificaciones y las pruebas | Lo mismo, más la copia (se mide) |

F-15 dice que la ventana la ponen las verificaciones, no el movimiento de datos.

**En cada copia:**

- las tablas las crean las migraciones en una base vacía; **no se copian** sesiones, caché, cola
  **ni el registro de migraciones** (F-15 no nombra este último y sin excluirlo la base nueva puede
  quedar sin la regla de tildes: guía §2.2, «Trampa 1»);
- nunca se cargan datos de demostración en la base de destino;
- **la copia se conecta directo a la base**, no a través de un intermediario que reparta sesiones
  (RDS Proxy, o PgBouncer en modo transacción): la herramienta usa candados de sesión para
  comprobar que origen y destino no son la misma base;
- se comprueba lo de la tabla del §3 y además: unas 32 columnas sí/no en 22 tablas (tres con «sin
  respuesta»), las 6 columnas JSON, los números sin signo, las coordenadas, los textos más largos
  completos, los contadores, y **las horas** (la guía avisa de un posible corrimiento de cinco
  horas; con MariaDB en UTC se comprueba, no se supone).

**Retirado en la 0.11** (solo valía con DMS): la comparación entre una carga de DMS y una de
`datos:copiar`, la prohibición de escribir en la base replicada, las alarmas de réplica y de túnel,
y eliminar la tarea y los permisos de su usuario en el corte. **La alarma de que dejaron de subirse
archivos sigue valiendo** (entrega 3): no depende de DMS.

### 4. El corte y la vuelta atrás

- **Aviso** por la campana al menos el día anterior («Enviar aviso»: mantenimiento de tal a tal
  hora, todos vuelven a iniciar sesión). Coordinación sabe que **en ese rato nadie marca turnos**.
- **Franja:** de noche, entre semana, la de DOC-32 PA-08. Si el ensayo mide un corte más largo que
  la franja, se replantea con Coordinación antes de fijar la fecha. **Calendario del 2026-12-29:
  incumple «entre semana» (CAL-03) y aprieta el aviso (CAL-22); sin resolver.**
- **Orden** (el mismo de DOC-32 §3): mantenimiento y cron apagado en el servidor viejo → copia final
  → comprobación de conteos y muestra → la aplicación apunta a PostgreSQL → comprobación de las
  pantallas principales → se abre.
- **La MySQL de origen queda intacta y sin escrituras de Documenta** desde que empieza el corte
  hasta que termine el periodo de vuelta atrás (PA-11). No se borra ni se cambia nada en ella.
- **0.24 (lo comunica José, 2026-12-28):** se decide abrir o volver **a más tardar a la 1:00 a. m.,
  hora de Colombia** (como la cuenta el plan; el servidor está en UTC). Durante las dos semanas de vuelta atrás **no entran migraciones a `main`**. El paso del despliegue a
  AWS y el fin del despliegue al servidor viejo se publican **juntos, después de abrir**. Según el plan,
  ese cambio (COR-08) llega a `main` **pasando por `develop`, después del corte**. Lo que se aparta del
  principio VIII queda como choque abierto en «Contradicciones y riesgos».
  **0.28 (lo comunica José, 2026-12-29):** «COR-08 no se fusiona la noche del corte; el día lo decido
  después.» **0.29 (lo comunica José, 2026-12-30):** «COR-08 va después del corte, con la copia
  verificada y antes del primer cambio que se publique. No antes del lunes 4.»
- **0.28 (lo comunica José, 2026-12-29):** el `down` y `up` de la vuelta de antes de abrir lleva
  snapshot (PA-53). José: «Lo hago el miércoles 30, después de comprobar el despliegue a main y con el
  mismo snapshot de esa noche, sin bases temporales. Si el despliegue da problemas, ese ensayo pasa a
  otra noche con su propio snapshot.» **0.29 (lo comunica José, 2026-12-30):** «Si el despliegue de esta
  noche falla, el down y up pasa al jueves 31 en la noche, con su propio snapshot; si no se puede, al
  viernes 1.»
- **0.28 (lo comunica José, 2026-12-29):** publicar un arreglo a mano en el servidor viejo (§2.9 del
  guion): la parte de los `rm` «queda marcada como «sin probar» hasta que yo la pruebe». **0.29 (lo comunica José, 2026-12-30):**
  «§2.9: la pruebo el viernes 1, como dice el guion: en el VPS, en la carpeta aparte y sin tocar el
  sitio. Hasta entonces sigue «sin probar».»
- **0.24 (lo comunica José, 2026-12-28):** **el DNS lo cambia José** esa noche, desde la cuenta de
  Hostinger. **Los respaldos semanales del proveedor no son la vuelta atrás de la mudanza**
  (restaurar uno tarda unas 9 horas y devuelve todo el servidor, con `farmacia` y `sispam2`): para
  eso va **el respaldo propio de la noche del corte**.
- **0.24 (lo comunica José, 2026-12-28):** **antes de la noche del paso a `main` y de la noche del
  corte, José saca a mano un snapshot del VPS.** Se suma al respaldo propio de la noche del corte, no
  lo reemplaza.

| Si falla | Cómo se vuelve | Qué se pierde |
|---|---|---|
| Durante el corte, antes de abrir | La MySQL no se tocó: el servidor viejo sale de mantenimiento, se enciende su cron y la aplicación vuelve a MySQL (y el DNS, si fue la misma noche de la mudanza) | Nada: en PostgreSQL nadie alcanzó a escribir |
| Después de abrir | Ya hay datos nuevos en PostgreSQL (marcaciones, casos, documentos). Volver exige otro corte con la **copia de esos datos de PostgreSQL a MySQL**. El procedimiento queda escrito antes del corte (PA-11) | Lo que diga el ensayo; **nunca se vuelve sin traer los datos nuevos** |

Cada vuelta atrás queda anotada (fecha, motivo, quién) en el historial de esta spec.

**Con AWS y S3, además** (entrega 5):

- **Franja** (PA-38): casi no hay marcaciones entre las 22:00 y las 03:00. Con la copia única, el
  rato sin escritura se estima en **30 a 60 minutos** (lo informa AWS, lo comunica José); el ensayo
  lo mide.
- **Antes de abrir:** no queda archivo sin pasar a S3; cada archivo que la base nombra existe en el
  bucket; los contadores siguen; se prueba entrando por el archivo `hosts`; el dominio se cambia con
  Documenta en mantenimiento y se lee un QR real con un celular.
- **El servidor viejo queda en mantenimiento, sin cron y sin que un despliegue lo reabra** (hoy
  cada fusión a `main` lo despliega y lo abre: guía, «Trampa 2»).
- **Volver después de abrir** trae **los datos y también los archivos** subidos desde el corte. La
  copia inversa de datos ya existe en `datos:copiar`: se probó en el piloto de PostgreSQL a MySQL y, en
  la entrega 1, de PostgreSQL a una MariaDB recién migrada **con datos de demostración** (CA-38); **con
  datos reales no se ha probado**;
  el guion para traer los archivos de S3 al VPS ya existe (`bin/bajar-archivos-s3.sh`); faltan el
  permiso temporal de lectura, que hoy no existe, y el ensayo. Se ensaya una vez antes del corte.
- **0.24 (lo comunica José, 2026-12-28):** ese permiso se da **solo en una vuelta atrás, con José
  presente:** una identidad **temporal y de solo lectura** que AWS crea en ese momento, y los archivos
  quedan a nombre del usuario de la web (`www-data`). Para ensayar **no se detiene producción**: la
  vuelta de antes de abrir es apagar y encender el sitio (`down` y `up`) un minuto, de noche; la de
  después de abrir se ensaya contra una base aparte (`documenta_vuelta`) y **se da por buena con la
  verificación de contenido, sin una segunda instalación**. Cómo se ensaya la vuelta de los archivos:
  PA-50.
- **0.28 (lo comunica José, 2026-12-29):** para ensayarla, «acepto la identidad temporal de solo
  lectura sobre el bucket de pruebas, para el sábado 2. La crea AWS ese día, la llave va directo al
  VPS y se borra el mismo día, con constancia.» **0.29 (lo comunica José, 2026-12-30):** «Sí, voy a
  estar presente el sábado cuando AWS cree la identidad temporal.» **0.30:** el ensayo pasa al jueves
  31 en la tarde; su presencia ese día está sin confirmar (CAL-21).

**Encender el servicio en AWS** (0.26; lo comunica José, 2026-12-28, con la aprobación de Edwar). Valen
en el ensayo, en el corte y en las dos vueltas atrás:

1. **Nunca se cambia de versión y se sube de 0 en el mismo paso.**
2. **Antes de subir**, se comprueba que el servicio tiene **un solo despliegue** y que apunta a la
   **versión nueva**.
3. **Si aparece una segunda tarea, se detiene todo.** Esta regla vale **solo al encender desde 0:** con
   el servicio ya encendido, dos tareas a la vez son lo normal de un relevo.

**Las horas en el corte** (0.26): antes del corte se escogen una marcación y un registro de auditoría y
se anota la hora que muestra el VPS; antes de abrir se mira la misma pantalla en AWS (CA-05).

**Vulnerabilidades la noche del corte** (0.26): la imagen del corte se construye y se revisa **el día
anterior**, y esa noche **no se reconstruye**. No se abre sin aceptación escrita. Esa noche José solo
acepta una alta nueva si es **del sistema base y no tiene arreglo publicado**. Si es de un paquete de la
aplicación y tiene arreglo, **no se abre y se vuelve atrás**. Una crítica no se acepta esa noche. Los
casos que esto no nombra, PA-55 (CA-49). **0.28 (lo comunica José, 2026-12-29):** «La aceptación de una
vulnerabilidad sí puede ir en el PR de COR-08.» Eso es para la que aparezca la noche del corte.
**0.29 (lo comunica José, 2026-12-30):** la aceptación de las altas de la imagen de producción la
prepara una rama propia, aparte del PR de COR-08, y «tiene que estar en main esta noche y en
ensayo/aws-4 mañana». Falta la lista de AWS y la firma de José (la lista ya llegó: «Datos del
2026-12-30»). **Datos del 30:** el anticipo trae
**dos críticas** en `perl`, que necesitan la firma de José **y la de Edwar**; nada está aceptado
(«Datos del 2026-12-30»). **0.30:** la imagen del corte es la del jueves 31 en la mañana, a mano sobre
`main`; `ensayo/aws-4` ya no se publica (CAL-16).

**El flujo que despliega a AWS, con el servicio en 0** (0.26; COR-09, aprobada): no termina en rojo por
eso, y comprueba que el servicio quedó apuntando a la versión nueva (CA-57).

**El guion que despliega el servidor viejo** (0.26): sin la marca que impide desplegar, se comporta
exactamente igual que hoy; con la marca, no hace ningún cambio (CA-53). Va en la rama de las entregas 2
y 5, junto con los cambios de `docs/INICIO.md` y `.env.example` (ninguno de los tres lo tocan DOC-35 ni
DOC-37), y `qa` revisa ese guion **aparte**, no dentro de una pasada grande.

### 4-A. Archivos en S3 (entrega 3)

Es el candidato C-06 de DOC-32, con lo aprendido en DOC-40 (rama `ensayo/aws`). **El código del
ensayo no se fusiona:** se rehace por el flujo normal.

**Aprobada** (0.22; José, 2026-12-26, con la aprobación completa de Edwar; lo comunica José; no está
en `fuentes/`), con las respuestas P-1 a P-5 del plan (ver «Preguntas del plan de la entrega 3»).

| Qué debe pasar | De dónde sale |
|---|---|
| Todo lo que hoy se sube, se abre, se copia y se descarga sigue funcionando, con el mismo contenido. Nada queda en el disco de la tarea, que se pierde al reiniciar | DOC-40 §2 |
| Toda descarga pasa por Documenta, con los permisos de hoy. Nunca se entrega una dirección del bucket, ni temporal. Las direcciones de los QR y de la vía pública no cambian | DOC-40 §3; constitución V; RN-06 |
| Si el archivo no se puede guardar, la pantalla dice que se intente de nuevo y no queda un registro sin archivo. Si no se puede leer, un aviso en español, no un error del servidor. **Una imagen que va dentro de una página** (soportes de la vía pública, vista previa de un documento que es imagen, fotos de Usuarios HC) y no se puede leer **se ve rota: es lo esperable ahí** (0.23; José, 2026-12-27) | DOC-40 PA-03 y C-10 |
| **ZIP grandes:** la descarga más grande que hoy se pide en producción, medida en el ensayo, no se corta. Los ZIP de carpeta y de derivaciones no tienen tope; si hace falta ponerlo, primero entra a esta spec (P-2). Medido: entre 59 y 92 ms por archivo antes de que empiece a bajar; el balanceador espera 60 s por defecto, así que se corta entre unos 650 y 1 000 archivos. El ZIP de Seguridad CCTV admite hoy hasta 3 000 (PA-30). **0.26:** la espera del balanceador es de **120 s** desde el 18 de diciembre (lo comunica José); las cifras de archivos de arriba son las de 60 s y el corte con 120 s no se ha medido | DOC-40 C-01 |
| Un ZIP o Excel que falla no queda a medias ni deja temporales con nombres y cédulas | DOC-40 C-11 |
| **Miniaturas:** se generan las que faltan **sin volver a bajar las ya hechas**. La copia a S3 no las incluye: habrá que hacerlas para los archivos existentes, sin frenar el sitio | DOC-40 C-08 |
| La descarga se audita cuando de verdad se entrega (PA-31). «Entregado» quiere decir que el archivo se pudo abrir: un corte de red a mitad del envío no se detecta (P-3) | DOC-40 C-06 y C-09 |
| **Permisos:** Documenta usa el rol de la tarea, sin llaves, solo sobre su bucket: listar (sin él, un archivo que falta da error en vez de «no está»), leer, escribir, borrar solo lo que hoy se borra y la llave de cifrado del bucket real, que el rol del ensayo no tiene. Pasar los archivos grandes por partes | DOC-40, plan y ARS-07 |
| El bucket es privado, cifrado, sin borrado automático de archivos, y conserva la versión anterior si un archivo se pisa o se borra | F-15, fase 2 |
| Los archivos de producción quedan completos en S3 antes de abrir: los de la primera copia y los que entran después, con **una pasada completa por cron cada noche** (sin servicio al guardar ni `inotifywait`), **con candado para que no se monten dos** y **la última en la ventana del corte**, con conteo y comprobación contra la base. Entre una pasada y otra, lo nuevo del día está solo en el VPS. Es una línea de cron propia: el cron de Documenta sigue apagado (PA-32). Instalarla en el VPS lo autoriza José aparte. El VPS solo puede subir y listar, nunca borrar, en `documentos/*`, `usuarios-hc/*` y `cierres/*`; la ampliación a las dos últimas se hace en AWS con la entrega 4 (P-1). **Quién la corre** (0.23; José, 2026-12-27): `root`, desde **una copia del guion a nombre de `root` y fuera de la carpeta web** (por ejemplo, `/usr/local/sbin`), con la llave en `/root/.aws` como hoy. **La web no puede cambiar lo que `root` ejecuta.** El registro, el candado y la comprobación contra la base, PA-42 y PA-43 | F-15; DOC-40 C-02; P-1 y P-5 |
| Los límites de subida de producción dejan pasar una tanda completa (50 archivos o 150 MB, 25 MB por archivo) | DOC-40 C-03; RN-10 |

**0.30 (lo comunica José, 2026-12-30):** la corre `root`; José acepta el riesgo para estos días. **No se
programa en cron antes del corte:** instala el guion el jueves 31 y lo corre a mano ese día y en la
ventana (PA-43; CAL-27).

**0.24 (lo comunica José, 2026-12-28):** la pasada nocturna **no se instala todavía**: quién la corre
está otra vez en estudio (PA-43). La comprobación contra la base se corre **desde AWS, con el rol de la
tarea** (PA-42). La regla «el VPS solo puede subir y listar» tiene una excepción: la identidad temporal
de lectura de una vuelta atrás (§4). **0.28:** también la del ensayo del sábado 2, solo sobre el bucket
de pruebas (PA-50).

### 4-B. Las tareas programadas en AWS (entrega 4)

En contenedores no hay cron. Hoy son **cuatro**: cerrar turnos sin salida (cada hora), «no
registró entrada» (cada 15 minutos), aviso de derivación vencida (cada minuto) y generar miniaturas
(cada 10 minutos).

- Cada una corre a su hora y **una sola vez**, también si hay dos tareas de la aplicación.
- Nunca corren a la vez en el VPS y en AWS. En el clon, apagadas.
- Si una deja de correr, alguien se entera (hoy llevan desde el 11-nov sin correr y nadie lo supo).
- La primera corrida tras encenderlas no sorprende a nadie (PA-32).

**Entrega 4** (insumo de la 0.23; aprobada en la 0.24, lo comunica José, 2026-12-28): las tareas
programadas **se construyen, pero se encienden después del corte, a más tardar la primera semana**
(PA-48). Antes de encenderlas, **las miniaturas se hacen a mano** (C-14; la pasada arranca apenas se
abre) y **se avisa a Coordinación**, José o Edwar por su canal de siempre. Que CA-12 siga sin cerrar no
frena la apertura.

**Una excepción a «en el clon, apagadas»** (0.24): en el ensayo se encienden **un rato y vigiladas**,
con base y bucket de ensayo y sin escribir en Authentik, para ver correr cada una y que la alerta
salte. Nunca con la copia real cargada: solo con datos de demostración o inventados. **0.31 (decisión
de José, 2026-12-30):** esto ya no pasa en el ensayo: las tareas **se prueban después del corte, antes de
encenderlas** (CAL-41), nunca sobre producción. **Propuesta:** en `<base_imagen>`, con datos inventados.

### 4-C. La versión de producción (entrega 4)

El ensayo corre con el servidor de desarrollo de PHP. **Producción no:** servidor web de verdad,
detrás del balanceador, con HTTPS y enlaces firmados en `https`; `APP_ENV=production` y sin
detalle de errores en pantalla (DOC-40 C-13); límites de subida y `max_file_uploads = 50`; los
registros visibles fuera del contenedor; se detiene ordenadamente; la comprobación de salud avisa
si no llega a la base o al bucket (DOC-40 C-04); nunca siembra datos de demostración; y se
despliega como dice la constitución VIII (PA-35). Los respaldos de la base y de los archivos se
prueban restaurando (DOC-32 CA-26).

**Sembrar a mano en el ensayo no contradice lo anterior:** la versión de producción nunca siembra
sola; en el ensayo se siembran datos de demostración a mano, una vez, solo en una base propia de ese
ensayo, con la entrada restringida y la base borrada al terminar (§4-B; plan de la entrega 4, §5.8).

**Seguridad antes de abrir** (PA-36; lo comunica José): Laravel 12.68.0 tiene avisos corregidos
desde la 12.74.0 (se actualiza por fuera de DOC-39, junto con las demás dependencias: PA-36), y la imagen
del ensayo tiene 24 hallazgos altos en Inspector (la revisión de vulnerabilidades de AWS).

**Entrega 4, aprobada** (0.24; lo comunica José, 2026-12-28): PA-34 y PA-35 como propone la spec. Para
desplegar, **un rol de AWS que GitHub asume, sin llaves guardadas**, si la cuenta lo permite (lo
pregunta José). El servidor web es **Apache, como hoy**. La revisión de vulnerabilidades es la de
**Inspector**; una alta sin arreglo la acepta José por escrito, con razón y fecha, y una crítica,
además Edwar. **0.26 (lo comunica José, 2026-12-28):** las altas de `krb5` y `sqlite3` las aceptará
por escrito cuando salga la lista de la imagen de producción; **todavía no están aceptadas**. La noche
del corte, la regla de §4. El ensayo usa el dominio real por el archivo `hosts`, y un **subdominio solo para probar
con celular**. **0.31 (decisión de José):** no se usa `documenta-ensayo`; el celular se prueba la noche
del corte.

### 4-D. Lo compartido con PQRSD (entrega 4)

El RDS es el mismo de PQRSD y el presupuesto de **USD 750 al mes** también; al 25-dic iban
**USD 397** (lo comunica José). **0.29:** la parte de Documenta serían unos USD 138, **sin
confirmar** por Edwar (PA-37). Documenta tiene su base y su usuario, que no ven las de PQRSD ni al
revés; respeta un límite de conexiones; y se puede restaurar sin tocar la base de PQRSD (PA-37).

**0.30 (decisión de José, 2026-12-30):** gasto de Documenta, unos **US$138 al mes con balanceador
propio**; conexiones, **100 en producción y 60 en el ensayo**; **dos tareas web de 1 vCPU y 8 GB, y se
abre con una** (P4-17). No dijo cuándo se enciende la segunda (pregunta nueva, **PA-58**), ni nada de la
alerta de gasto, las ventanas de mantenimiento o cómo restaurar sin tocar la base de PQRSD (PA-37).

### 4-E. Dónde se prueba y con qué datos (entregas 2 a 5)

- **Antes de `main`** (PA-28, resuelta): la constitución VIII pide ver el cambio funcionando en
  pruebas, y la guía (§2.5) pone primero el servidor de pruebas. **Cada entrega pasa por `develop` y
  el servidor de pruebas, como hoy, con los archivos en disco.** En ese servidor no se configuran S3
  ni llaves de AWS: lo de S3 se prueba en el ensayo de AWS, con el bucket de pruebas. El clon de AWS
  no reemplaza al servidor de pruebas.
- **El servidor de pruebas sigue en MariaDB hasta el corte** (0.23; PA-40, José, 2026-12-27). Lo que
  corre en PostgreSQL antes de producción es **el ensayo de AWS con el código de las entregas**: al
  menos una semana, con dos ensayos completos con datos reales (CA-24). Lo propio de PostgreSQL, como
  lo propio de S3, **no se ve en el servidor de pruebas**. Qué motor lleva después del corte: PA-44.
- **Clon de ensayo** (F-15): entra por el archivo `hosts` solo quien prueba, con las puertas web
  abiertas solo a sus direcciones; cron apagado, correo atrapado y **sin escribir en Authentik**, que
  es el de producción (ni crear cuentas ni cambiar contraseñas). Usa una base copiada y un bucket de
  pruebas, nunca los reales.
- **Datos reales** (PA-29): el clon lleva una copia de producción y fotos reales. **Los ensayos los
  hace José** (0.24; lo comunica José, 2026-12-28). Las fotos se copian al bucket de pruebas durante
  el ensayo y se borran al terminar. La llave de la aplicación de producción (`APP_KEY`) se lleva al
  ensayo real, a un secreto propio del ensayo, puesta a mano por José, con el detalle de errores
  apagado, y se retira al terminar.
- **Imagen del ensayo de AWS** (0.22; P-4): sale de una rama desechable, sin PR, con la rama de la
  entrega 3 más los archivos propios del ensayo. La arma José. **0.24:** el primer ensayo real puede ir
  con la imagen del ensayo 3; el segundo, con la de producción (entrega 4).
- **Celulares:** un celular no tiene archivo `hosts`; marcar con QR, cámara y ubicación se prueba
  antes del corte (F-15 lo deja al arquitecto). **0.24:** por el subdominio, en la vía pública.
  **0.31 (decisión de José):** sin subdominio; se prueba la noche del corte (CA-52, CAL-42).
- **Authentik no se toca** (0.24): el ingreso se ensaya en el dominio real, por `hosts`.

### 5. Datos personales en el ensayo (Ley 1581 de 2012)

La copia de producción lleva cédulas, nombres, marcaciones con ubicación, casos y, con Usuarios HC,
**datos de salud**. El ensayo respeta lo que ya dice DOC-32 (PA-15b y PA-16):

- **el piloto local no usa copia de producción** (regla de Edwar, 2026-12-17): solo datos de
  demostración y de las pruebas, en el equipo de Brandon;
- la copia **solo va a lugares aprobados** (PA-10): nunca a un equipo personal, a otra nube ni a
  una IA o servicio externo de conversión;
- **los ensayos con copia de producción los hace José, en la cuenta de AWS aprobada, sin esperar el
  concepto jurídico** (0.24; lo comunica José, 2026-12-28; cambia lo que Edwar escribió el 2026-12-18:
  ver «Contradicciones y riesgos»);
- **DOC-32 PA-18 sigue en pie:** lo escrito por Edwar pone los ensayos después del concepto **y de
  PA-18** (a nombre de quién está la cuenta de AWS y con qué presupuesto), y José solo levantó el
  concepto. Antes del primer ensayo con datos reales: PA-51 (**0.29: resuelta en parte**; ya se sabe
  a nombre de quién está la cuenta y el presupuesto compartido; **0.30: resuelta por José**, y DOC-32
  PA-18 no la nombró);
- **para el corte y para abrir producción, sigue abierto** si pueden ir sin el concepto de DOC-32 PA-16
  en `fuentes/` (PA-26): la decisión de la 0.24 habla de los ensayos;
- **cada ensayo puede durar hasta 48 horas con los datos cargados**; al terminar, las copias se borran
  (base, clon, base de vuelta, fotos del bucket de pruebas y sus versiones, y la `APP_KEY` del ensayo)
  y queda constancia (fecha y quién) en el historial;
- los respaldos automáticos del RDS conservan la base borrada hasta que vencen: **basta borrarla y
  anotar en la constancia cuántos días son**. **0.26:** son **14 días** (dato de AWS; lo comunica José).
  Hay además **1 copia manual**, que según el plan no vence sola: la constancia anota su fecha y si
  contiene la base borrada;
- **los respaldos semanales del VPS** (0.24; lo comunica José, 2026-12-28) son del servidor completo,
  están en Estados Unidos y se conservan unas dos semanas. **Si una base temporal del VPS (la
  inventada, el clon o `documenta_vuelta`) existió un jueves al mediodía, queda en el respaldo del
  proveedor unas dos semanas**, aunque ya se haya borrado del servidor;
- **los snapshots manuales del VPS:** José saca uno nuevo a mano antes de cada noche que toque
  producción, el paso a `main` y el corte (0.24; lo comunica José, 2026-12-28). También son del
  servidor completo. **No se saca ninguno mientras exista una base temporal con datos reales; se
  borran antes** (PA-52; 0.28; lo comunica José, 2026-12-29). Si aun así se saca uno con esa base
  creada, la base queda en él mientras el snapshot exista, y la constancia lo anota;
- **la constancia anota las dos cosas:** cuántos días conservan la base borrada los respaldos del
  RDS y los del VPS (en el VPS, si alguna de esas bases existió un jueves al mediodía). Cómo choca
  con lo de arriba, sin resolver: «Contradicciones y riesgos»;
- las contraseñas de las bases solo viven en los servidores y en los secretos de GitHub y de AWS.

### 6. Consultas y migraciones escritas pensando en MySQL

Lo que debe conservarse, sin importar cómo se arregle cada consulta. **La lista detallada, archivo
por archivo, va en `plan.md`**; aquí van los casos con nombre, los que ya encontró DOC-32 y los que
aparecieron al leer el código:

- **Analítica de supervisión:** cuenta los casos escalados comparando un sí/no con un número; en
  PostgreSQL esa consulta falla. Debe dar el mismo conteo.
- **Indicadores de derivaciones:** abiertos, vencidos, atendidos a tiempo, tiempo promedio y casos
  por persona de campo: mismas cifras.
- **Campana:** el numerito de cada pestaña.
- **Última marca de cada persona** (quién está en turno): la misma persona y la misma marca.
- **Códigos de los casos y sedes:** la numeración de los casos nuevos de derivaciones, de Seguridad
  CCTV y de la carga masiva, y la comprobación de personas dentro al desactivar una sede, usan un
  bloqueo que PostgreSQL **no acepta en esa forma**. Debe seguir valiendo «el código nunca se
  repite» y «no se desactiva una sede con personas dentro», también con dos personas a la vez.
- **Dato repetido en Usuarios HC:** el mensaje amable depende de un código de error que en
  PostgreSQL es otro.
- **Buscar por cédula** con la coincidencia exacta primero, y **los pendientes primero** en
  derivaciones.
- **Ingreso con Authentik:** el código dice que la base «puede comparar sin distinguir mayúsculas
  (MySQL)» y por eso confirma el usuario aparte. El comportamiento (tal cual, DOC-22) no cambia.
- **Migraciones escritas paso a paso para MySQL**, como la que quitó la bandeja de enlaces y
  recepciones: las 65 deben poder correr de cero en un PostgreSQL vacío, **sin editar una migración
  ya desplegada** (constitución VIII, PA-08). **Diagnóstico del 2026-12-17: las 65 corren de cero
  en PostgreSQL 18 sin cambios** ([`diagnostico-2026-12-17.md`](diagnostico-2026-12-17.md)).
- **Direcciones con códigos:** en PostgreSQL, buscar un código mal formado por la dirección da
  error en vez de «No encontrado»: debe seguir dando «No encontrado».
- **Recordatorios de derivaciones:** al atender un caso, sus avisos de la campana se retiran. En
  PostgreSQL esa búsqueda falla, porque mira dentro de un aviso guardado como texto, y el caso no se
  puede atender. Debe seguir retirándolos.
- **Números «sin signo»:** lo que hoy se acepta se sigue aceptando (el tiempo en calle, hasta
  65 535) y lo que hoy se rechaza se sigue rechazando (los negativos), aunque PostgreSQL ya no lo
  frene por su cuenta.
- **Un error de la base a mitad de una operación:** en MySQL, si una consulta falla dentro de una
  transacción, las siguientes se pueden seguir haciendo; en PostgreSQL no, todo lo que sigue falla
  hasta deshacerla. Donde hoy se atrapa un error de la base para dar un mensaje amable (por ejemplo,
  un dato repetido) y se sigue, el usuario debe recibir el mismo mensaje, no un error.

**Mientras producción siga en MySQL, todo lo que se publique funciona en los dos motores.** Los
arreglos para PostgreSQL no pueden romper producción antes del corte.

### 7. Pruebas

Edwar decidió por escrito el 2026-12-17 que **las pruebas en GitHub van solo en los PR a `main`**.
Propuesta para el principio VII con esa decisión (PA-07):

- En local las pruebas **siguen corriendo en SQLite** (rápidas).
- **En cada PR hacia `main`, GitHub Actions corre la suite completa en PostgreSQL** (la misma
  versión de producción, PA-03), y un fallo impide fusionar.
- **Dónde.** En las ramas fusionadas no hay ningún flujo que corra pruebas. La rama
  `chore/ci-runner-propio`, sin fusionar, trae uno («Pruebas») que ya corre solo en los PR a
  `main` y a mano, en un servidor propio en el VPS y dentro de Docker; hoy corre la suite en
  **MySQL 8.4** (lo leyó el arquitecto; hasta la v0.12 esta spec decía SQLite). Para CA-21 hay que
  pasarla a **MariaDB 10.11** y sumar **PostgreSQL 18**. Además cambia las mismas cinco pruebas que
  la primera tarea de la entrega 1 (CMP-01): al juntarlas quedan las de la entrega. **Edwar la
  fusiona cuando vuelva** (lo comunica José). La entrega no la espera: CA-33 se cumple a mano.
- **Con una base de usar y tirar:** cada corrida crea su propia base, vacía, y la borra al
  terminar. Nunca corre contra la base de pruebas, la de producción ni el RDS de AWS.
- **Hasta el fin del periodo de vuelta atrás**, en los mismos PR a `main` corre la suite también
  en MySQL (también de usar y tirar), porque producción sigue ahí hasta el corte.
- **En los PR a `develop` no corre nada en GitHub**, como en la rama `chore/ci-runner-propio`: la
  suite se corre en local antes de abrir el PR. Si hace falta sumar ahí la suite en PostgreSQL
  cuando el servidor de pruebas pase a ese motor, lo decide Edwar en PA-15.
- Las pruebas que hoy solo corren contra MySQL (por ejemplo, la del bloqueo al atender un caso de
  Seguridad CCTV) corren también contra PostgreSQL.
- La técnica para ignorar tildes (PA-04) solo existe en PostgreSQL: sus pruebas corren solo en
  PostgreSQL. Por eso la suite en PostgreSQL de los PR a `main` es obligatoria y no una
  verificación a mano. Antes de llegar a `develop`, esas pruebas no las corre nadie si no se
  corren en local en PostgreSQL (PA-15).

### 8. Ambientes

| Ambiente | Hoy | Después |
|---|---|---|
| Local | Laragon con MySQL | PostgreSQL, **la misma versión** que producción (PA-03). Los datos locales no se copian: se rehacen con las migraciones, los datos de demostración y la simulación de turnos |
| GitHub Actions | Solo despliega (el flujo «Pruebas» está en una rama sin fusionar) | Además, **en los PR a `main`**, la suite en PostgreSQL (y en MySQL durante la transición), con bases de usar y tirar. En los PR a `develop`, según PA-15 |
| Pruebas (`develop`) | MariaDB del servidor de pruebas | **Sigue en MariaDB hasta el corte** (0.23; PA-40). Antes de producción, PostgreSQL corre en el ensayo de AWS (CA-24). **Pasa a PostgreSQL 18 la semana del corte**, antes del primer cambio que se publique después (0.24; PA-44). **Calendario del 2026-12-29: «después del corte»; aprieta, sin resolver (CAL-24)** |
| Producción (`main`) | MySQL del VPS srv1915154 | **RDS para PostgreSQL**, en Ohio, sin puerta a internet y con la conexión cifrada (DOC-32 §3). Si es el RDS PostgreSQL que ya existe u otro, PA-03 |

**Otras aplicaciones.** En el código no hay rastro de que otra app lea la base de Documenta: tiene
una sola conexión, a su base, y las apps comparten cuentas por Authentik, no la base (DOC-22). Pero
producción comparte el VPS con SISPAM, y no se sabe si comparten el servidor de MySQL ni si alguien
saca reportes con una herramienta conectada directo a la base. Si alguna lo hace, entra en esta spec
y se adapta y se prueba antes del corte (PA-09).

### 9. Lo que está en construcción

DOC-26 (la verificación UHC-17, pendiente, de Edwar), DOC-27, DOC-33 (CCTV-10, pendiente) y DOC-34
se verifican hoy contra MySQL. Además vienen DOC-37 (entrega 1 en construcción) y DOC-38 (por
construir), aprobadas por Edwar el 2026-12-15 y el 2026-12-16 y en la rama `eduDev`:

- **DOC-37 (componentes libres) sí toca la base:**
  - Entrega 1: quién creó cada componente y el **borrado lógico de componentes** (CLI-02). Su
    migración llegó a `develop` el 2026-12-17 y la prueba el piloto (su sección 2). La copia de
    datos los conserva como están (§3).
  - Entrega 3+4: cada carpeta, documento, enlace de carga, recepción y grupo de custodia pasa a
    decir de qué componente es, con un comando que llena lo que ya existe, cuenta antes y después y
    deshace todo si no cuadra (DOC-37 §5.1). Entrega 2, aplazada: las tablas de módulos.
  - Sus verificaciones «también contra MySQL» (DOC-37 CA-14, CA-23 y CA-25) y la de revertir cada
    migración nueva sin perder datos (CA-26) se repiten en PostgreSQL.
  - Los grupos de custodia pasan a ser de cada componente: sus nombres siguen sin admitir repetidos
    que solo cambian en mayúsculas o tildes (PA-06). El nombre repetido de un componente ya no
    depende del motor: se compara en una forma sin tildes ni mayúsculas.
- **DOC-38 (número de versión y texto del aviso) no cambia la base:** no agrega tablas, columnas ni
  migraciones, y todavía no tiene código. Sí lee de ella la versión de los avisos ya enviados, para
  anunciar cada versión una sola vez; basta con que sus pruebas pasen también en PostgreSQL.

Con esta spec:

- **Todo lo que llegue a producción antes del corte se sigue verificando contra MySQL**, como hoy:
  producción es MySQL hasta el corte.
- **Antes del corte, esas mismas verificaciones se repiten en PostgreSQL**, con su resultado en el
  `tasks.md` de cada una.
- **Ojo:** dos de esas verificaciones **no se trasladan**. La numeración de los casos de Seguridad
  CCTV (DOC-33, CCTV-03 y CCTV-10) y la de las derivaciones, y la comprobación de personas dentro al
  desactivar una sede (DOC-27), funcionan en MySQL y fallan en PostgreSQL (punto 6): hay que
  arreglarlas y volver a probarlas, no solo repetir la prueba.
- La búsqueda de Usuarios HC (DOC-26) **ya no depende del motor**: compara nombres y documentos
  guardados sin tildes ni signos. Es el único buscador así.

### 10. Monitoreo

Donde DOC-32 vigila MySQL (CA-16), se vigila **PostgreSQL**: que esté encendida, el espacio que
ocupa y las conexiones en uso, con alerta (DOC-32 PA-03) si se cae o se acerca al límite de
espacio. Durante la transición, cada ambiente con su motor. Los registros de errores y de consultas
lentas de la base pueden traer cédulas y textos de los casos: salen del servidor solo con la regla
de DOC-32 §4 (enmascarados, con plazo).

**0.24, para AWS** (lo comunica José, 2026-12-28):

- **Monitoreo mínimo de producción con alarmas de AWS**, sin Redis; Grafana y el servidor de pruebas,
  después (PA-47, CA-29; pendiente del escrito de Edwar).
- **No se guarda ningún registro de las direcciones visitadas** (ni del servidor web, ni del
  balanceador, ni del cortafuegos): llevan los códigos de los enlaces y búsquedas con nombre o cédula.
- **Excepción a «enmascarados»:** los errores de la aplicación pueden traer cédulas y quedan en AWS sin
  enmascarar, **30 días**, a la vista solo de quien administra AWS y de José, hasta que DOC-32 lo
  resuelva.

## Lo encontrado en el código (para el plan)

No es parte del comportamiento; es lo que el arquitecto debe mirar primero. El plan lo completa.

| Qué | Dónde | Qué pasa en PostgreSQL |
|---|---|---|
| Bloqueo con conteo o máximo (`lockForUpdate()->max('numero')`, `->count()`) | `CasoDerivacionController` (nuevo caso), `SeguridadCctv\CasoController` (nuevo caso), `CargaMasivaCasosController`, `SedesIngresos::cambiarActiva` | PostgreSQL rechaza `FOR UPDATE` con funciones de agregado: **error al crear un caso** o al desactivar una sede. SQLite no bloquea y por eso las pruebas pasan |
| `casos_escalados = 1` | `Admin\Turnos\SupervisionController::analitica` | Un sí/no no se compara con un número: la consulta falla |
| Código de error `'23000'` | `UsuarioHcController::repetido` | PostgreSQL usa `23505` para el único repetido: el mensaje amable se vuelve un error 500 |
| LIKE sin distinguir mayúsculas ni tildes | ~30 lugares en 15 archivos (`DocumentoController`, `Documento::scopeBuscar`, `ColaboradorController::buscar`, `MarcacionController`, `DerivacionController::consulta`, `SupervisionController`, `AuditoriaController`, `SeguridadCctv\ReporteController`, `Livewire\Usuarios`, `Livewire\Turnos\EnTurno`, …) y los `->searchable()` de Filament | Distingue mayúsculas y tildes. El diagnóstico lo confirma con una sola prueba (`AdminColaboradoresTest::test_tambien_busca_por_nombre`: «restrepo» ya no encuentra «María Restrepo»); **ninguna prueba cubre las tildes**, así que hacen falta las de CA-01 |
| Únicos que hoy ignoran mayúsculas y tildes | Índices y `Rule::unique` de `sedes`, `grupos_custodia`, `tipos_documento`, `puntos_criticos`, `tipos_turno.codigo`, `users.email/documento/usuario`; comentario de `SedesIngresos::guardando` | Dejan pasar «Belén» y «belen» |
| `orWhere('email', $valor)` en el ingreso de emergencia | `User::porIdentificador` | Distingue mayúsculas del correo |
| Direcciones por `uuid` y por número sin `whereNumber` | `Documento`, `Carpeta`, `Recepcion` (`getRouteKeyName`), rutas de `turnos-admin.php` y `web.php` | Un valor mal formado da error 500 en vez de 404 |
| Prueba que solo corre en MySQL | `tests/Feature/SeguridadCctv/EnlaceTest.php` (`test_doc33_ca11_…`, `markTestSkipped` si no es `mysql`) | Se saltaría en PostgreSQL |
| Columnas `timestamp` y `dateTime` mezcladas, conexión sin zona | Migraciones; `config/database.php` | Riesgo de horas corridas al copiar |
| Configuración por defecto | `config/database.php` (`default` = `sqlite`), `.env.example` (`mysql`, puerto 3306) | Se ajusta en el plan |
| Buscar dentro del aviso (`where('data->derivacion_id', …)`) | `App\Notifications\DerivacionPendiente::retirar` | `notifications.data` es `text`, no JSON: el operador `->>` no existe para texto y **atender una derivación da error**. Lo encontró el diagnóstico (v0.3) |
| Columnas `unsigned` | `unsignedSmallInteger`: `usuario_hc_caracterizaciones.calle_anios/calle_meses/calle_semanas`, `marcaciones.minutos_tarde` y dos `orden`; `unsignedInteger` y `unsignedTinyInteger` en otras ~25 | PostgreSQL ignora el «sin signo»: `smallint` llega a 32 767 (65 535 en MySQL) y la validación de tiempo en calle deja pasar 65 535 → **error 500**; además ninguna columna rechaza negativos por su cuenta. `integer` (hasta 2 147 483 647) no tiene riesgo práctico |
| Errores atrapados dentro de una transacción | General; por ejemplo `UsuarioHcController::repetido` | `SQLSTATE[25P02]`: después del primer error, todo falla hasta el `rollback`. Atrapar el error y seguir exige un punto de guardado (*savepoint*) o hacerlo fuera de la transacción. En el diagnóstico aparece en 3 pruebas que atrapan a propósito el error de una restricción y siguen consultando (`VersionadoTest`, dos de `UsuariosHcModeloTest`): **la restricción sí funcionó**; hay que adaptar la prueba, no la aplicación |
| Migraciones | `database/migrations` (65) | **Corren de cero en PostgreSQL 18 sin cambios** (diagnóstico del 2026-12-17) |
| Migraciones nuevas en `develop` (2026-12-17), no en esta rama | `debe_cambiar_password_en_users` (DOC-35, «Contraseña personalizada»: un `boolean` con valor por defecto) y `componentes_creado_por_y_borrado` (DOC-37 CLI-02: `componentes.creado_por`, que apunta a `users`, y `softDeletes`) | Leídas, **sin correr**: solo agregan columnas comunes y nada propio de MySQL a la vista. `deleted_at` es otra columna `timestamp` (las que MySQL convierte según la zona). Las corre el piloto (su sección 2) |
| Ya independiente del motor | Búsqueda de Usuarios HC (columnas normalizadas); comparaciones en PHP de duplicados de derivaciones, días de estadía y mediana de CCTV; nombre repetido de un componente (`Livewire\Turnos\Componentes` compara el `slug`, sin tildes ni mayúsculas) | Nada que hacer |

## Enmienda propuesta a la constitución

Para aprobar por Edwar junto con esta spec (la migración ya está decidida: PA-01, 0.22). **No se ha
modificado `constitution.md`.** Reemplaza la fila «Base de datos» que proponía DOC-32.

**Tabla «Stack aprobado», fila «Base de datos»:**

| Capa | Tecnología | Diferencia con la plantilla SDD |
|---|---|---|
| Base de datos | **PostgreSQL**; en producción, **RDS para PostgreSQL en AWS**. Pruebas en SQLite en local y en PostgreSQL en GitHub Actions, en los PR a `main`. MySQL hasta el corte de DOC-39 y su periodo de vuelta atrás | La plantilla dice PostgreSQL: ahora coincide |

**Principio VII**, la tercera viñeta pasa a decir:

> - Las consultas con agrupación, uniones, JSON, bloqueos o búsquedas de texto **DEBEN** probarse
>   contra PostgreSQL. La suite completa **DEBE** pasar en PostgreSQL en GitHub Actions antes de
>   fusionar a `main`; en local puede correr en SQLite.

y se agrega, **solo mientras dure la transición**:

> - Hasta el corte de DOC-39 y el fin de su periodo de vuelta atrás, lo que se publique en
>   producción **DEBE** funcionar también en MySQL.

Si en PA-15 Edwar decide sumar los PR a `develop`, la primera de estas viñetas dice «antes de
fusionar a `develop` y a `main`».

**Tabla «Stack aprobado», fila «Ambiente»** (0.24; lo comunica José, 2026-12-28; **pendiente del
escrito de Edwar**; la aprueba quien aprueba la constitución):

| Capa | Tecnología | Diferencia con la plantilla SDD |
|---|---|---|
| Ambiente | Laragon (local); en producción, **Docker en AWS Fargate con Apache**. El servidor de pruebas sigue como hoy | La plantilla dice Docker: ahora coincide en producción |

**Principio VIII**, solo si Edwar elige en PA-08 el punto de partida del esquema:

> - Un punto de partida del esquema (la foto de todas las tablas, de la que arranca un ambiente
>   nuevo) no edita migraciones ya desplegadas; se aprueba como cualquier cambio de base de datos.

**Extensión `pdo_pgsql`.** La constitución no lista extensiones de PHP; van en el checklist de
producción de `CLAUDE.md` y en DOC-32 (CA-01 y CA-12): ahí `pdo_pgsql` se suma a `pdo_mysql`
durante la transición y lo reemplaza al cerrarla (ver «Cambios propuestos a DOC-32»).

## Cambios propuestos a DOC-32

> **0.10:** la tabla es anterior a F-15 y habla de EC2. Si Edwar confirma Fargate (PA-02), las filas
> de PA-10, PA-24 y §3 dicen Fargate, y los archivos pasan a S3 (PA-22 y C-06 de DOC-32 quedan
> cubiertos por la entrega 3). En DOC-32 solo se agregó el aviso de la contradicción (su PA-25).
>
> **0.22:** se migra (PA-01), es Fargate (PA-02) y **DOC-39 manda** en motor, arquitectura de AWS,
> datos, archivos, tareas programadas y corte (PA-20); DOC-32 conserva monitoreo, seguridad del
> servidor y su fase 1. Donde la tabla diga EC2, o «salvo que Edwar elija Fargate», vale Fargate.
> `infraestructura/spec.md` sigue sin cambiarse.

Para aprobar por Edwar junto con esta spec. **De `infraestructura/spec.md` no se ha cambiado
ninguna decisión.** Los cambios que dicen PostgreSQL se aplican **solo si Edwar decide migrar** (PA-01); mientras tanto,
DOC-32 sigue diciendo RDS para MySQL. Los que solo registran el piloto (PA-11 y «Decisiones») se
pueden aplicar ya.

| Dónde | Hoy dice | Propuesta |
|---|---|---|
| Glosario, «RDS» | La base de datos MySQL que AWS administra | La base de datos que AWS administra; en Documenta, **PostgreSQL** (DOC-39) |
| §1a, extensiones | `intl`, `xmlreader`, `zip`, `gd`, `pdo_mysql` | Sin cambio en el servidor actual (sigue en MySQL hasta el corte), salvo que Edwar elija en DOC-39 PA-01 cambiar el motor antes de AWS (opción b) |
| §2a, contenedores | En pruebas se usa la MySQL que ya tiene el servidor | La base de pruebas fuera de los contenedores: MySQL hasta que pruebas pase a PostgreSQL (DOC-39 §8). La imagen de PHP lleva `pdo_pgsql` y, durante la transición, también `pdo_mysql` |
| §2b, qué se vigila | MySQL y Redis encendidos | **PostgreSQL** (o MySQL mientras el ambiente siga en él) y Redis encendidos |
| §3, tabla, «Base de datos» | RDS para MySQL | **RDS para PostgreSQL** (en AWS ya hay uno: DOC-39 PA-03) |
| §3, tabla, «Motor de base de datos» | Se mantiene MySQL; PostgreSQL después (PA-11) | **PostgreSQL, según DOC-39.** Si se cambia, cuándo y en qué orden: DOC-39 PA-01 |
| §3, «Hay otra propuesta…» | La comparación usa PostgreSQL; esta spec MySQL | Coinciden en el motor; siguen difiriendo en EC2 o Fargate (DOC-39 PA-02) |
| §3, «Base de datos» (lo que debe cumplir) | La versión de MySQL en RDS es la de hoy o una compatible | La copia, el conteo, los números que siguen y la versión los fija DOC-39 (§3, PA-03) |
| §5, «¿Se migra de MySQL a PostgreSQL?» | Se evalúa después de la migración | **Pasa a DOC-39** |
| Enmienda, fila «Base de datos» | MySQL; RDS para MySQL; PostgreSQL después | La de DOC-39 |
| «Reglas que cambian» | VII si después se aprueba PostgreSQL | VII según DOC-39 |
| PA-01 | Versión de MySQL de producción | Se mantiene: la copia la necesita (DOC-39 PA-12) |
| PA-10 | Resuelta: EC2 + RDS para MySQL | EC2 con Docker + **RDS para PostgreSQL** (DOC-39 PA-02) |
| PA-11 | No en la mudanza; se evalúa después | **Se evalúa con un piloto local** (Edwar, 2026-12-17, por escrito); si se migra, cuándo y en qué orden, DOC-39 PA-01 |
| PA-24 | Resuelta: EC2 con MySQL | EC2 con **PostgreSQL**, salvo que Edwar elija Fargate (DOC-39 PA-02) |
| CA-01 | … y las extensiones … `pdo_mysql` | Sin cambio (servidor actual), salvo la opción (b) de DOC-39 PA-01 |
| CA-10 | … y la MySQL fuera de los contenedores | … y **la base de datos** (MySQL o PostgreSQL, según DOC-39 §8) fuera de los contenedores |
| CA-12 | El `php.ini` con los valores de CA-01 | … con los valores de CA-01 **y `pdo_pgsql`** |
| CA-16 | … MySQL, Redis … | … **PostgreSQL** (o MySQL mientras el ambiente siga en él), Redis … |
| CA-22 | Ensayo: conteo, números, archivos | Igual, y además lo que pide DOC-39 CA-13 a CA-15 |
| CA-26 | Restaurar un respaldo de la base | Un respaldo de **RDS para PostgreSQL** |
| Decisiones | En AWS: EC2 con Docker y RDS para MySQL | Se agregan las escritas por Edwar el 2026-12-17 (piloto local; en AWS ya hay un RDS PostgreSQL; el orden de la mudanza lo decide él con el resultado del piloto) y la que tome en DOC-39 PA-01 |
| Decisiones, «propuesto» | Mantener MySQL en la mudanza | Se retira si Edwar decide migrar |
| C-07 | Evaluación de PostgreSQL | Se retira: es DOC-39 |

Y en `infraestructura/comparacion-aws-kvm8.md`, la línea «Estado» («Edwar decidió EC2 con MySQL»)
se actualiza al aprobar.

## Preguntas abiertas

| PA | Pregunta | Propuesta | Bloquea |
|---|---|---|---|
| PA-01 | **¿Se migra, y si es así, cuándo y en qué orden?** Edwar, por escrito el 2026-12-17: «Este piloto no aprueba la migración ni su fecha». En AWS ya hay un RDS PostgreSQL. El orden de la mudanza (motor primero en pruebas, o junto con AWS) lo decide Edwar con el resultado del piloto. Lo comunicado de palabra ese día («de inmediato») queda acotado por lo escrito: **lo inmediato es el piloto**. **Contexto, no respuesta** (lo analizado en la v0.3): (a) **junto con AWS**, la misma noche de la mudanza: un solo corte y un solo aviso, pero DOC-32 no lo quería así («si algo falla no se sabe si fue la mudanza o el motor»); lo atenúan que pruebas pase antes a PostgreSQL (por ejemplo, dos semanas), dos ensayos completos con copia de producción y una fecha de decisión antes del corte. (b) **Motor primero, en el servidor actual:** obliga a instalar PostgreSQL en el VPS que comparte SISPAM, trabajo que se pierde con la mudanza, y suma un corte. (c) **Después de la mudanza:** aísla los riesgos, pero cuesta dos cortes, dos avisos y armar RDS dos veces. No queda escrito si «motor primero en pruebas» quiere decir solo adelantar el servidor de pruebas (cabe en a) o también producción antes de AWS (b): Edwar lo precisa al decidir | **Resuelta (0.22; 2026-12-26; lo comunica José, con la aprobación completa de Edwar; no está en `fuentes/`):** sí se migra, siguiendo F-15 con la copia única: **motor, proveedor y archivos cambian la misma noche**. Orden de entregas: 1, PA-36, 3, 4, 2 y 5. La fecha la fija el ensayo (PA-38). *Lo anterior:* Sigue abierta (Edwar, 2026-12-18): la decide la semana del 21 de diciembre de 2026, con el piloto completo, incluido el recorrido a mano de Brandon.** **Decide Edwar, con el resultado del piloto** (sección «Resultado del piloto local»). Esta spec no propone orden ni fecha. Sea cual sea, se cumplen §3 y §4: ensayo con copia de producción antes del corte, vuelta atrás escrita antes de abrir y aviso por la campana | — |
| PA-02 | **¿EC2 con Docker y RDS para PostgreSQL** (solo cambia el motor) **o la propuesta completa de Fargate** de la comparación (contenedores administrados, PostgreSQL Multi-AZ, balanceador, WAF…)? | **EC2 con Docker y RDS para PostgreSQL**, salvo que Edwar diga otra cosa. Fargate cambia además el cron y obliga a sacar los archivos del disco (DOC-32 C-06) en la misma mudanza. El tamaño de RDS y si va en dos zonas lo deciden DOC-32 PA-01 y PA-18. **Resuelta (0.22; lo comunica José): Fargate**, distinto de lo propuesto | — |
| PA-03 | **¿Qué versión de PostgreSQL y cómo queda el ambiente local?** El piloto de Edwar usa **PostgreSQL 18** (`piloto-local.md`); que sea la versión de todos los ambientes se comunicó de palabra (PA-13). **En AWS ya hay un RDS PostgreSQL**, del que esta spec no conoce la versión, la región ni para qué ambiente es; y el piloto prohíbe conectarse a él | **Resuelta (Edwar, 2026-12-18).** **PostgreSQL 18 en local, GitHub Actions, pruebas y producción**, la misma versión mayor en todos. **La versión, la región y el uso del RDS que ya existe los lee Edwar en la consola de AWS, sin conectarse a la base y sin compartir contraseñas.** Si no es la 18 o no está en Ohio (`us-east-2`), Edwar decide antes del primer ensayo si se cambia o si todos los ambientes usan la del RDS; mientras tanto, el piloto sigue en 18. Se confirma también que la versión elegida tiene soporte estándar en RDS. En local, PostgreSQL de Laragon o el contenedor de la configuración de Docker de DOC-32; lo eligen Edwar y José en el plan. Los datos locales no se copian (son de demostración). La MySQL local sirve, mientras pruebas siga en MySQL, para verificar a mano lo que va a `develop` (PA-15); deja de hacer falta al cerrar el periodo de vuelta atrás (C-03). **0.23:** PA-40 deja el servidor de pruebas en MariaDB hasta el corte, así que «PostgreSQL 18 en pruebas» solo puede cumplirse desde el corte (PA-44). **0.24:** PA-44 resuelta: pruebas pasa a PostgreSQL 18 la semana del corte. **Calendario del 2026-12-29: incumplida hasta después del corte, sin resolver (CAL-13)** | — |
| PA-04 | **¿Cómo se ignoran las tildes en PostgreSQL?** Es un requisito de comportamiento (§1, CA-01) | La técnica la elige el plan. Hay tres familias: guardar una versión del texto sin tildes ni mayúsculas para buscar (lo que ya hace Usuarios HC, y se prueba también en SQLite); una función de PostgreSQL que quita las tildes al comparar; o una intercalación que no las distinga. Esta spec solo pide el resultado, que se pruebe en PostgreSQL y que una búsqueda no se vuelva notablemente más lenta. **Resuelta (José, 2026-12-25; lo comunica José):** el arquitecto parte de la técnica ya probada en el piloto (arreglo D, la intercalación `documenta_ci_ai`), salvo que encuentre una razón para cambiarla. Se reabrió el 2026-12-26 (0.16) porque con esa técnica buscar era notablemente más lento. **Resuelta (0.17; José, 2026-12-26; lo comunica José):** la intercalación queda para igualdad, repetidos y orden, y toda búsqueda pasa por un solo punto común (detalle debajo de esta tabla). **0.21 (José, 2026-12-26):** cambia el criterio de rapidez (punto 2 de ese detalle) | — |
| PA-05 | **La «ñ».** Hoy, con la intercalación de MySQL, «pena» encuentra «Peña» y «peña» encuentra «Pena». ¿Se conserva? ¿Y en el orden alfabético? | **En la búsqueda, igual que hoy** (se confirma en el ensayo con la intercalación real, PA-12). En el orden basta que la «ñ» quede junto a la «n» (regla del español), aunque algún empate cambie de lugar. **Resuelta: se acepta la propuesta** (José, 2026-12-25; lo comunica José) | — |
| PA-06 | **¿Lo que hoy es repetido sin mayúsculas ni tildes se sigue rechazando?** Sedes, grupos de custodia, tipos de documento, puntos críticos, códigos de tipo de turno, y el correo, el documento y el alias de las cuentas (también al entrar por el formulario de emergencia con el correo en otras mayúsculas) | **Sí, igual que hoy**, con el mismo mensaje. El usuario de Authentik sigue comparándose tal cual (DOC-22). Las personas de campo y Usuarios HC ya comparan cédulas y documentos normalizados: sin cambio. **Resuelta: se acepta la propuesta** (José, 2026-12-25; lo comunica José) | — |
| PA-07 | **¿Cómo queda el principio VII?** (1) SQLite y verificación a mano contra PostgreSQL, como hoy con MySQL; (2) SQLite en local y la suite completa en PostgreSQL en GitHub Actions, obligatoria; (3) todo en PostgreSQL, también en local. **Edwar decidió por escrito el 2026-12-17 que las pruebas en GitHub van solo en los PR a `main`** | **(2), en los PR a `main`** (§7): la suite completa en PostgreSQL y, durante la transición, también en MySQL, cada una con una base de usar y tirar; un fallo impide fusionar. Se suma al flujo «Pruebas» de la rama `chore/ci-runner-propio` (sin fusionar), que ya corre solo en PR a `main` y a mano; hoy corre la suite en MySQL 8.4 (dato corregido en la 0.13; ver §7). Los PR a `develop`: PA-15. **Resuelta: se acepta la propuesta** (José, 2026-12-25; lo comunica José) | — |
| PA-08 | **Migraciones que no corran en PostgreSQL.** La constitución VIII prohíbe editar una migración ya desplegada | No se edita ninguna. Si alguna de las 65 no corre de cero en PostgreSQL, se arma un **punto de partida del esquema** para PostgreSQL (la foto de todas las tablas al día del corte, de la que arrancan los ambientes nuevos y las pruebas; las migraciones nuevas siguen desde ahí), con la viñeta del principio VIII propuesta arriba. Editar una migración desplegada solo como excepción escrita por Edwar. **Diagnóstico del 2026-12-17: las 65 corren de cero en PostgreSQL 18 sin cambios, así que hoy no hace falta el punto de partida**; se vuelve a comprobar con cada migración nueva (CA-16). **Resuelta: se acepta la propuesta** (José, 2026-12-25; lo comunica José) | — |
| PA-09 | **¿Alguna otra app, reporte o persona lee directo la base de Documenta?** ¿SISPAM comparte el servidor de MySQL de producción? | En el código no hay rastro (§8). Edwar lo confirma; en el primer ensayo se listan las cuentas de MySQL de producción con acceso a la base de Documenta. Si aparece alguna, entra en esta spec. Si SISPAM comparte el servidor de MySQL, la vuelta atrás y la baja del servidor viejo (DOC-32 C-02) no tocan su base. **Calendario del 2026-12-29: antes del 3; aprieta (CAL-08)**. **0.30:** antes del viernes 1; José no la nombró, sigue abierta. **0.31:** antes del jueves 31 a las 14:00 | **Sí (corte)** |
| PA-10 | **¿Dónde y quién hace los ensayos con copia de producción?** (Ley 1581, DOC-32 PA-15b y PA-16) | **Resuelta (Edwar, 2026-12-18).** **En la cuenta de AWS aprobada** (después del concepto legal de DOC-32 PA-16 y de PA-18), **los hace Edwar** (tiene el acceso a producción). La conversión corre dentro de AWS o en el servidor actual, nunca en un equipo personal ni en un servicio externo. Las copias se borran al terminar cada ensayo, con constancia en el historial. Sin el concepto de PA-16 no hay ensayo con copia de producción, y sin ensayo no hay corte. **0.24 (lo comunica José, 2026-12-28): cambiada.** **Los ensayos con datos reales los hace José**, en la cuenta de AWS aprobada, **sin esperar el concepto**; la copia se borra al terminar cada ensayo, con constancia. Contradice lo escrito arriba (ver «Contradicciones y riesgos»). La constancia anota además los respaldos del RDS y los del VPS (§5) | — |
| PA-11 | **¿Cuánto dura el periodo de vuelta atrás y cómo se vuelve después de abrir?** | El de DOC-32 PA-09 (dos semanas sin incidentes): la MySQL de origen intacta y sin escrituras de Documenta; el procedimiento para copiar de vuelta los datos nuevos de PostgreSQL a MySQL, escrito antes del corte y **ensayado una vez** (en el segundo ensayo). Al cerrarlo, una copia final de la MySQL se guarda como respaldo el tiempo de DOC-32 PA-23 y la base de Documenta en el servidor viejo se da de baja. **Calendario del 2026-12-29: no hay segundo ensayo; cabe en el único si se hace ahí; aprieta (CAL-21)** | **Sí (corte)** |
| PA-12 | **Datos de producción que faltan:** zona horaria de la aplicación y del servidor de MySQL, intercalación de cada tabla, versión de MySQL (DOC-32 PA-01) y tamaño de la base y de sus tablas más grandes (auditoría, marcaciones, notificaciones) | Edwar los informa **sin compartir el `.env` ni contraseñas**. Con eso el plan elige cómo copiar y estima el corte; el ensayo lo confirma (CA-05, CA-13). **(0.17; José, 2026-12-26; lo comunica José):** también se piden los conteos y largos máximos de auditoría, documentos, casos y supervisiones, sin datos; los saca José cuando vuelva. Mientras tanto se mide con 60 000 documentos y 250 000 filas de auditoría inventados. **Resuelta en parte (0.21; 2026-12-26; lo comunica José):** llegaron los conteos y los largos máximos («Medido en producción»). Con lo de antes (zona e intercalación de MariaDB, versión y tamaño), **quedan abiertos la zona horaria de la aplicación en producción y el pico de conexiones**. **0.24:** la zona horaria de la aplicación se necesita **antes del primer ensayo**: sin ella no se puede comprobar CA-05 (paso J25-2 del plan). **Calendario del 2026-12-29: la zona, antes del primer ensayo, y el pico de conexiones, que el plan pide antes de fijar la fecha; incumple lo segundo (CAL-08)**. **0.29:** el pico leído el 30 no sirve (MariaDB se reinició la noche del 29); se vuelve a leer el **domingo 3**, el mismo día de la decisión. **0.30:** con el corte el 1, se propone leerlo el viernes al mediodía. La zona horaria sigue sin responder y **bloquea el ensayo del jueves 31**; José no la nombró. **0.31:** la zona, **antes de las 7:00** del jueves; el pico, el jueves a las 14:00 (propuesta) | **Sí (ensayo)**, solo lo que queda; la zona, antes del primero |
| PA-13 | **Lo del 2026-12-17, ¿qué está escrito?** Ya hay evidencia escrita de Edwar: `piloto-local.md`, en la rama `eduDev` (commit `26aa203`). Pide el piloto, fija sus reglas y dice que no aprueba la migración ni su fecha. No está en `fuentes/`. Lo que solo se comunicó de palabra (migrar «de inmediato» y PostgreSQL 18 como versión de todos los ambientes) no lo escribió Edwar el 2026-12-17; **el 2026-12-18 sí escribió la versión 18 (PA-03) y la autorización de los arreglos de la rama de ensayo (sección «Decisiones»)**. Queda solo de palabra lo de migrar «de inmediato», acotado por lo escrito | **Prevalece lo escrito.** Lo comunicado de palabra no se toma como decisión hasta que Edwar lo escriba o lo ratifique al aprobar esta spec. Si Edwar quiere, `piloto-local.md` se registra como fuente (F-NN) o como decisión (D-NN) en `fuentes/` (esta spec no escribe en `fuentes/`) | No |
| PA-14 | **¿Alcanza el calendario?** Hoy es 17/12. Edwar revisa el resultado del piloto la semana del 21 de diciembre, y el piloto no toca la entrega del lunes 21. La mudanza es en la segunda quincena de enero (DOC-32 PA-19), con fiestas de por medio y DOC-26, DOC-27, DOC-33, DOC-34, DOC-37 y DOC-38 en construcción con las mismas personas | El plan estima el trabajo sin inventar cifras aquí; Edwar lo tiene en cuenta al decidir PA-01 | No |
| PA-15 | **¿La suite en PostgreSQL también debe correr en los PR a `develop`?** Edwar decidió que en GitHub van solo en los PR a `main`. Pero `develop` despliega solo al servidor de pruebas, y lo que falla solo en PostgreSQL (crear un caso, atender una derivación: §6) no lo ve SQLite: con pruebas ya en PostgreSQL, un PR a `develop` podría dejar ese servidor sin crear casos hasta que alguien lo note. Y las pruebas de la búsqueda sin tildes (PA-04) corren solo en PostgreSQL: con SQLite en local nadie las corre antes de fusionar a `develop`, aunque la constitución VII pide que todas pasen antes de fusionar | **Mientras pruebas siga en MySQL, no**: basta lo que decidió Edwar y, como hoy con MySQL, verificar a mano contra PostgreSQL las consultas con agrupación, JSON, bloqueos o búsquedas (el flujo «Pruebas» se puede correr a mano sobre una rama). **Desde que pruebas pase a PostgreSQL, sí**: también en los PR a `develop`, solo la suite en PostgreSQL (la de MySQL sigue solo en los PR a `main`). Lo decide Edwar. **0.23:** pruebas no pasa a PostgreSQL antes del corte (PA-40), así que esto queda para entonces (PA-44). **Calendario del 2026-12-29: ese paso es después del corte** | Antes de que pruebas pase a PostgreSQL |

### PA-04, resuelta (0.17): cómo se busca sin tildes ni mayúsculas

**Decidido** (José, 2026-12-26; lo comunica José, que tiene la aprobación completa de Edwar desde
el 2026-12-25; no está en `fuentes/`):

1. **Opción d, ahora, en la entrega 1.** La intercalación que ignora mayúsculas y tildes
   (`documenta_ci_ai`) queda para saber si dos textos son iguales, rechazar lo repetido y ordenar.
   **Toda búsqueda pasa por un solo punto común** (una macro). Se acepta tocar las búsquedas.
2. **«Notablemente más lenta» (criterio vigente desde la 0.21; José, 2026-12-26; lo comunica José;
   no está en `fuentes/`):** una búsqueda **cumple** si en pantalla tarda **como mucho 1 s**, **o
   como mucho un 20 % más que la misma búsqueda en MariaDB**, con el mismo volumen y en la misma
   medición. Basta con cumplir una de las dos. **Solo falla la que pasa de las dos:** tarda más de
   1 s y además más de un 20 % por encima de MariaDB.

   | La búsqueda en PostgreSQL | ¿Cumple? |
   |---|---|
   | Tarda 1 s o menos, sea cual sea el tiempo de MariaDB | Sí |
   | Tarda más de 1 s, pero no más de un 20 % por encima de MariaDB | Sí |
   | Tarda más de 1 s y más de un 20 % por encima de MariaDB | No |

   Texto de José: «ninguna búsqueda tarda más de 1 s, o más de un 20 % por encima de lo que tarda
   MariaDB con el mismo volumen en la misma medición». Su razón: el límite de 1 s quedó más exigente
   que lo que hay hoy, porque MariaDB tampoco lo cumple con ese volumen.
   **Con qué volumen:** el de producción («Medido en producción»): 53.500 documentos, 67.500 filas
   de auditoría y 37.500 marcaciones. La medición con datos inventados (60 000 documentos y 250 000
   filas de auditoría) se repite como **referencia de margen**.
   *Historia (0.17):* ninguna búsqueda pasa de 1 s con el volumen de producción.
3. **La extensión `unaccent` (quita las tildes): sí.** Es propia de cada base y no toca a PQRSD. La
   migración la crea con `IF NOT EXISTS` y, si no tiene permiso, falla con un mensaje claro.
   **Confirmado con AWS** (0.20; lo comunica José, 2026-12-26; no está en `fuentes/`): `unaccent`
   1.1 está disponible en el RDS (PostgreSQL 18.3), sin restricción de extensiones y sin reinicio.
   La cuenta de Documenta es dueña de su base y la crea ella misma con
   `CREATE EXTENSION IF NOT EXISTS unaccent`. **Lo construido no cambia:** la migración ya hace eso,
   y el mensaje para cuando falta el permiso queda como resguardo.
   La base `cem_app1` está en `en_US.UTF-8` (LC_COLLATE y LC_CTYPE, libc, UTF8): ahí `lower()` sí
   baja las mayúsculas con tilde. Si `lower(unaccent(x))` se queda como refuerzo es criterio del
   arquitecto, y queda en `plan-entrega-1.md`.
4. **Conteos y largos máximos de producción, sin datos: sí** (PA-12). Los saca José cuando vuelva.
   Mientras tanto se mide con **60 000 documentos y 250 000 filas de auditoría inventados**.
   *0.21: ya llegaron (2026-12-26).*
5. **CMP-12 mide con volumen**, con datos inventados. *0.21: con los dos volúmenes (punto 2), el de
   producción (solo sus conteos; las filas siguen siendo inventadas) y el inventado.*

La forma exacta de la búsqueda la fija el plan.

**Antecedente (0.16).** Al construir CMP-06 se vio que, con la intercalación sola, buscar un texto
dentro de otro en PostgreSQL cuesta cientos de veces más. Mediciones del arquitecto (PostgreSQL
18.7 local, texto ficticio, búsquedas sin coincidencias):

| Caso | Con la regla (D) | Con la otra forma (`unaccent(lower())`) | MariaDB |
|---|---|---|---|
| 52 000 textos de 50 caracteres (volumen de documentos de hoy) | 990 ms | 58 ms | 22 ms |
| 200 000 de 100 (auditoría) | 13,7 s | 400 ms | 150 ms |

La sesión principal lo confirmó aparte: 5000 filas de 135 caracteres tardan 1,7 ms sin la regla y
680 ms con ella. Análisis completo en `plan-entrega-1.md`, §2 paso 3.

**Opciones que se evaluaron** (se eligió la **d**, la que recomendaba el arquitecto):

- **a.** Dejar la intercalación como estaba: no cumple la rapidez.
- **b.** Ponerla solo en los textos cortos: los largos dejaban de ignorar tildes y seguía lento.
- **c.** Quitarla y comparar de otra forma en todas partes: rápida, pero la que más trabajo pide.
- **d.** Intercalación para igualdad, repetidos y orden, y las búsquedas por un solo punto común,
  que en MariaDB hace la misma consulta de hoy. Al evaluarla: 35 comparaciones en 13 archivos,
  unas 3 veces el tiempo de MariaDB.

### Preguntas nuevas y novedades (0.10)

Los números PA-16 a PA-19 se dejan libres para no confundirlos con el «PA-16» de DOC-32 (el
concepto jurídico). **«E1» a «E5» son las entregas.**

**Novedades en preguntas anteriores** (ninguna se da por resuelta):

- **PA-01:** José comunica que Edwar decidió seguir el esquema F-15. No está en `fuentes/`.
  *Propuesta:* Edwar lo ratifica por escrito, diciendo si acepta cambiar motor, proveedor y
  archivos la misma noche. (0.11: en cómo pasan los datos, José decidió apartarse de F-15; PA-24.)
- **PA-02:** el ensayo ya corre en Fargate (ARM64). *Propuesta nueva:* Fargate, que reemplaza la de
  EC2. Edwar lo escribe.
- **PA-03:** el RDS es PostgreSQL 18.3, Multi-AZ, en `us-east-2` (única región permitida), compartido
  con PQRSD (lo comunica José). Cumple la versión y la región decididas.
- **PA-09:** según F-15, `farmacia` y `sispam2` usan **el mismo MariaDB**. Reiniciarlo o cambiar su
  configuración los toca. Falta confirmar que nadie lee la base de Documenta.
- **PA-12:** respondida en parte («Medido en producción»; los conteos y largos, en la 0.21). Faltan
  la zona de la aplicación en producción y el pico de conexiones (0.30: el pico, se propone el viernes 1 al mediodía).

| PA | Pregunta | Propuesta | Bloquea |
|---|---|---|---|
| PA-20 | **¿Qué documento manda en la mudanza?** DOC-32 dice EC2 con MySQL y archivos en disco (PA-10, PA-22, PA-24); F-15 y el ensayo, Fargate, PostgreSQL y S3 | **DOC-39 manda** en motor, arquitectura de AWS, datos, archivos, tareas programadas y corte. DOC-32 conserva monitoreo, seguridad del servidor y su fase 1. **Resuelta (0.22; lo comunica José): DOC-39 manda** | — |
| PA-21 | **¿Autoriza llevar los arreglos A a J (sin F ni G) a `develop` y a `main`, aunque PA-01 siga abierta?** Su autorización del 2026-12-18 es solo para la rama de ensayo | **Sí, los de la entrega 1, por el flujo normal.** No cambian nada hoy y sin ellos no se puede ensayar con datos reales. **Resuelta: sí** (José, 2026-12-25; lo comunica José) | — |
| PA-22 | **Producción es MariaDB 10.11.14, no MySQL.** La constitución («Stack aprobado» y VII), DOC-32 y el piloto (MySQL 8.0.46) dicen MySQL | Antes de pasar la entrega 1 a `main`, la suite completa y `datos:copiar` se corren una vez contra **MariaDB 10.11**, y en adelante «MySQL» en las verificaciones significa ese motor. Edwar decide si se corrige la constitución. **Resuelta** (José, 2026-12-25; lo comunica José): la suite completa y `datos:copiar` se corren contra MariaDB 10.11 antes de pasar a `main`. **La constitución no se toca por esto:** queda para la enmienda del cambio de motor | — |
| PA-23 | **La herramienta de copia no deja auditoría** (a propósito: un registro nuevo rompería la comparación). La constitución IV dice que toda acción que cambia datos la deja | Excepción escrita por Edwar: es una operación de servidor, y queda constancia (fecha, quién, filas) en el historial de esta spec. Si no la acepta, deja su registro después de verificar. **Resuelta: se acepta la excepción** (José, 2026-12-25; lo comunica José). La copia no deja auditoría; la constancia de **cada copia** (fecha, quién y filas) queda en el historial de esta spec | — |
| PA-24 | ~~¿Cómo pasan los datos: DMS (A) o `datos:copiar` en el corte (B)?~~ | **Resuelta (José, 2026-12-25; lo comunica José, con la aprobación completa de Edwar):** copia única en la ventana con `datos:copiar`, sin DMS (§3 bis). CA-45 queda retirado | — |
| PA-25 | **¿Ratifica por escrito la copia de los archivos de producción a S3 del 24-dic, antes del concepto jurídico?** ¿Qué se hace si no? | Que lo escriba en `fuentes/` con fecha y alcance, y diga si se siguen subiendo. **Si no la ratifica:** no se sube nada más, se borran los objetos y sus versiones del bucket de producción, se anota quién y cuándo, y se vuelve a copiar después del concepto. **Resuelta (José, 2026-12-26; lo comunica José):** ratifica la copia del 24 de diciembre y **se siguen subiendo los archivos nuevos**. Edwar dijo que sí; su mensaje escrito queda pendiente para `fuentes/` | — |
| PA-26 | **¿Hasta dónde llega el aplazamiento del concepto jurídico?** ¿Pueden ir a AWS la base real (las copias de ensayo, el clon y la del corte) y abrir producción sin él? | **No:** lo aplazado sería solo lo que Edwar escriba sobre los archivos. Ningún dato de la base sale, y no hay corte, sin el concepto en `fuentes/`. **0.23 (lo comunica José, 2026-12-27): sin cambio; sigue con Edwar.** Condiciona los dos ensayos con datos reales (PA-40) y la medición que decide la rapidez (CMP-16): ver PA-45. **0.24 (lo comunica José, 2026-12-28): resuelta en parte.** Las copias de los ensayos y el clon **sí van a AWS sin el concepto**. **Sigue abierto el corte:** si la base real puede ir a AWS y abrirse producción sin él. No se da por incluido. **Calendario del 2026-12-29: corte el 3 con esto abierto; incumple, sin resolver (CAL-05)**. **0.30:** el corte es el viernes 1 y José no la nombró: **sigue abierta**. Se le preguntó hoy. **0.31:** el corte es el jueves 31: hace falta antes de las 14:00 de ese día | **El corte** |
| PA-27 | **Copia permanente en AWS.** Esta spec pide borrar la copia al terminar cada ensayo. Sin DMS (PA-24), la base ya no queda copiada de forma continua: **la pregunta queda para los archivos**, los ya subidos y los que se sigan subiendo hasta el corte | Excepción escrita: los archivos de producción pueden quedar en el bucket definitivo, cifrados y sin que nadie los lea, con fecha límite; las copias de ensayo (clon y bucket de pruebas) sí se borran. Si se cancela la mudanza, se borra todo. **Resuelta: se acepta la excepción** (José, 2026-12-26; lo comunica José). Los archivos de producción quedan en el bucket definitivo, cifrados y sin que nadie los lea, hasta el corte, con **fecha límite 2027-03-31**; las copias de ensayo sí se borran; si se cancela la mudanza, se borra todo | — |
| PA-28 | **¿Dónde se prueba antes de `main`?** ¿El clon de AWS cuenta como «pruebas» para la constitución VIII? | Cada entrega pasa primero por `develop` y el servidor de pruebas, como hoy (con un bucket de pruebas para lo de S3). El clon es un ensayo más, no lo reemplaza. **Resuelta, distinto de lo propuesto** (José, 2026-12-26; lo comunica José): cada entrega pasa por `develop` y el servidor de pruebas, como hoy, **con los archivos en disco**. En ese servidor **no se configuran S3 ni llaves de AWS**: lo de S3 se prueba en el ensayo de AWS, con el bucket de pruebas | — |
| PA-29 | **¿Quién prueba con datos y fotos reales, y cómo se llena el clon** si `DocumentaFotosReales` está en «no»? | Solo Edwar y quien él nombre por escrito; se habilita la copia al bucket de pruebas por el tiempo del ensayo; al terminar se borran base y bucket, con constancia. **Resuelta (lo comunica José, 2026-12-28):** los ensayos con datos reales **los hace José**. Las fotos se copian al bucket de pruebas durante el ensayo y se borran al terminar. La constancia anota los respaldos del RDS y los del VPS (§5) | — |
| PA-30 | **ZIP de carpetas y reportes grandes** | Medir en el ensayo el más grande que hoy se pide en producción. Como mínimo, subir la espera del balanceador por encima de lo medido; si aun así no alcanza, bajar el tope por descarga (con su mensaje) o armar el ZIP aparte y avisar por la campana (otra spec). **Resuelta: como propone la spec** (José, 2026-12-26; lo comunica José) | — |
| PA-31 | **Auditoría de las descargas.** Hoy se audita antes de entregar (DOC-40 C-06), y varias no se auditan: ZIP y Excel de derivaciones, Excel de supervisión y de CCTV, vista previa, enlace firmado y soportes por `/d/` y `/c/` (C-09). La constitución V pide auditoría en toda descarga salvo los enlaces firmados | En la entrega 3, auditar solo lo que se pudo entregar. Las que hoy no se auditan, en una spec aparte que Edwar prioriza. **Resuelta: como propone la spec** (José, 2026-12-26; lo comunica José). **0.23 (José, 2026-12-27):** aceptado que descargar un archivo que no existe ya no deje auditoría; auditar los intentos queda como candidato (C-31) | — |
| PA-32 | **El cron no corre en producción desde el 11-nov** (RN-20, RN-25 y RN-33 sin cumplirse). ¿Se enciende ya en el VPS? Al hacerlo salen de golpe los avisos pendientes (10 casos) y se cierran turnos abiertos | **Por ahora, no** (José, 2026-12-25; lo comunica José): **el cron sigue apagado en el VPS** y se decide junto con las miniaturas al revisar las entregas 3 y 4 (C-14). Cuando se encienda: antes se cuenta lo que va a salir, se avisa a Coordinación y se revisa qué turnos y novedades quedaron mal desde esa fecha. *Antes:* seguía abierto cuándo y cómo. **Resuelta (0.22; lo comunica José): sin cambio; el cron sigue apagado en el VPS.** Lo previsto para cuando se encienda sigue valiendo | — |
| PA-34 | **Redis y monitoreo.** DOC-32 dice Redis en enero con AWS (decisión de Edwar) y Prometheus y Grafana; F-15 y el ensayo dejan sesiones y caché en la base | La mudanza va **sin Redis** y con un monitoreo mínimo de AWS (sitio, errores, tareas que corrieron, espacio y conexiones, con alerta). Lo demás de DOC-32, después. Edwar lo escribe. **0.23, insumo para el plan de la entrega 4** (José, 2026-12-27; lo comunica José): como propone la spec. La entrega no queda aprobada. Ojo con CA-29 (PA-47). **0.24 (lo comunica José, 2026-12-28): resuelta como propone la spec**, al aprobar la entrega 4; queda pendiente del escrito de Edwar | — |
| PA-35 | **¿Cómo se despliega a AWS?** La constitución VIII pide GitHub Actions; la imagen del ensayo la construyó AWS a partir de un zip | GitHub Actions desde `main`, con sus llaves en los secretos de GitHub. **0.23, insumo para el plan de la entrega 4** (José, 2026-12-27; lo comunica José): como propone la spec y, mejor, con **un rol de AWS que GitHub asume, sin llaves guardadas**, si la cuenta lo permite; las llaves guardadas quedan solo si no. La entrega no queda aprobada. **0.24 (lo comunica José, 2026-12-28): resuelta así**, al aprobar la entrega 4. Si la cuenta permite ese rol, lo pregunta José a quien administra AWS | E4 (solo esa respuesta) |
| PA-36 | **Vulnerabilidades:** Laravel 12.68.0 y 24 hallazgos altos en la imagen | Requisito para abrir en AWS: sin vulnerabilidades altas o críticas conocidas, o cada una aceptada por escrito. La de Laravel no debería esperar a la mudanza: producción de hoy usa esa versión. **Por qué camino se actualiza no lo decide esta spec**. **Resuelta en parte** (José, 2026-12-25; lo comunica José): la actualización de Laravel **no espera a la mudanza** y va por su cuenta, fuera de DOC-39. **(0.17; José, 2026-12-26; lo comunica José):** se actualiza de 12.68.0 a la 12.x más reciente (**12.77.0 o posterior**), con `composer audit` sin avisos, en una rama propia desde `develop`, en una carpeta de trabajo aparte y después de la entrega 1. **Ampliada (0.21; José, 2026-12-26; lo comunica José), reemplaza lo de la 0.17:** es una actualización de dependencias por seguridad, no solo de Laravel. Va en una rama propia que sale **de la punta de `feature/doc39-mudanza-aws`** (ya no de `develop`), en una carpeta de trabajo aparte, para probarla en los tres motores; su PR va después del de la entrega 1. **Ningún paquete cambia de versión mayor.** Meta: `composer audit` **sin avisos altos ni críticos**; lo que quede va en una lista, con su razón. Lleva suite completa en los tres motores, Pint, `qa` y commit local, **sin push**. Si un paquete obliga a cambiar código de la aplicación, se detiene en ese paquete y queda escrito. **Siguen abiertos los 24 hallazgos altos de Inspector**. **0.22:** construida en local y detenida en Filament 5.10.3; quedan 5 avisos altos y 10 medios, así que la meta no se cumple (ver «Ya hecho»). **0.23 (José, 2026-12-27; lo comunica José): opción 1,** ajustar solo la prueba de DOC-26 y subir Filament a 5.12.7. **Hecha** (2026-12-27): commit local `c18af35`, con Laravel 12.78.0, Filament 5.12.7 y `composer audit` sin avisos; unida a la rama de la entrega 3. **Fusionada en `develop` por PR, desplegada en el servidor de pruebas y probada a mano por José** (2026-12-28; lo comunica José); todavía no está en `main`, que sigue bloqueado | E4 (los 24 hallazgos de la imagen) |
| PA-37 | **Lo compartido:** presupuesto (USD 397 de 750 al 25-dic) y RDS con PQRSD. F-15 suma un segundo bucket (DMS ya no va, PA-24) | Edwar fija cuánto del presupuesto es de Documenta, con alerta de gasto, y acuerda con PQRSD las ventanas de mantenimiento, el límite de conexiones y cómo se restaura una base sin tocar la otra. **Resuelta (0.30; decisión de José, 2026-12-30):** «la decido yo. Gasto de Documenta, unos US$138 al mes con balanceador propio; conexiones, 100 producción y 60 ensayo.» **Sin decir:** la alerta de gasto, las ventanas de mantenimiento y la restauración sin tocar PQRSD | E2, E4 |
| PA-38 | **Franja y fecha del corte** (DOC-32 PA-08 y PA-19) | Noche entre semana, de 23:00 a 03:00, en la segunda quincena de enero, fuera de cierres de Nómina. Con la copia única se estiman 30 a 60 minutos sin escritura (PA-24), que caben en esa franja; el aviso a Coordinación y por la campana usa lo que mida el ensayo. Si mide más, se replantea. **0.22 (lo comunica José): la fecha la fija el ensayo.** **Calendario del 2026-12-29: domingo 3 de enero; incumple «entre semana» y «segunda quincena» (CAL-03, CAL-04) y aprieta «la fija el ensayo» (CAL-23); sin resolver**. **0.30 (decisión de José, 2026-12-30):** viernes 1 de enero en la noche, a las horas que el guion tenía para el 3. Si el ensayo no sale bien, se mueve, sin fecha. No dijo nada de «entre semana», la quincena ni Nómina. **0.31 (decisión de José):** **jueves 31 de diciembre desde las 22:15**, si el ensayo de ese día sale limpio; si no, viernes 1 (CAL-04, CAL-38) | E5 |
| PA-39 | **El binlog de producción** se encendió el 23-dic para DMS (formato ROW, unos 28 MB por día, 10 días de retención), y DMS ya no va (PA-24). ¿Se apaga o se deja? Apagarlo exige otro reinicio de MariaDB, que detiene también `farmacia` y `sispam2` | **Dejarlo hasta cerrar la vuelta atrás y apagarlo entonces, en un reinicio planeado y avisado** (o antes, si hay otro reinicio planeado). Con 10 días de retención ocupa unos 280 MB, y F-15 midió espacio de sobra en el disco; un reinicio aparte no se justifica, y el del 24-dic no tiene causa confirmada. Al apagarlo se devuelve también `log_bin_trust_function_creators` a como estaba | No |
| PA-40 | **¿Cuánto tiempo debe correr el servidor de pruebas en PostgreSQL antes del corte?** CA-24 lo dejaba para cuando se decidiera PA-01, y PA-01 se resolvió sin fijarlo | Al menos dos semanas, como ya proponía §8. **Resuelta, distinto de lo propuesto** (José, 2026-12-27; lo comunica José): **al menos una semana, y cuenta el ensayo de AWS corriendo el código de las entregas, con dos ensayos completos con datos reales. El servidor de pruebas sigue en MariaDB hasta el corte.** Ver CA-24, PA-44 y PA-45. **Calendario del 2026-12-29: un ensayo real y sin la semana; incumple, sin resolver (CAL-01, CAL-02)** | — |
| PA-41 | **¿Cómo se entera alguien si la pasada nocturna de archivos deja de correr o falla?** §3 bis pide una alarma, y ni los criterios ni las tareas de la entrega 3 la traen | Cada pasada deja su registro y se revisa con la comprobación contra la base; la alarma automática, con el monitoreo de la entrega 4. **Resuelta: como propone la spec** (José, 2026-12-27; lo comunica José). Quién corre la comprobación, PA-42 | — |

### Preguntas nuevas (0.23)

| PA | Pregunta | Propuesta | Bloquea |
|---|---|---|---|
| PA-42 | **¿Quién corre la comprobación contra la base (`php artisan archivos:verificar`) y con qué llave?** La decisión del 2026-12-27 protege el guion, pero la comprobación vive dentro de la carpeta web, que cada despliegue deja a nombre de `www-data`. Si la corre `root` con la llave de `/root/.aws`, **quien tome el control de la web podría cambiar lo que `root` ejecuta**: el mismo riesgo que la decisión quiere evitar. Lo advirtió la revisión de `qa` (pasada 3). Desde ARC-13, `docs/ARCHIVOS-S3.md` ya no da la orden para correrla como `root`: la deja pendiente de esta pregunta y no se programa en cron | Decide José. **(a)** Correrla desde AWS, con el rol de la tarea, contra la base ya copiada: `root` no ejecuta nada de la web; solo sirve cuando la base está en AWS (ensayo y corte) y mientras tanto no se comprueba. **(b)** Correrla como `root` solo en el corte, en presencia de José, con el código recién desplegado y sin despliegues en medio: menos exposición, no nula. **(c)** Un usuario sin privilegios con una llave propia que **solo liste:** si la web se ve comprometida, se pierde esa llave y no el servidor. **(d)** Que `root` saque solo el listado del bucket y otro usuario sin llave lo compare con la base: pide construir algo nuevo. Se recomienda (a) para el corte, y (c) si se quiere comprobar antes **Resuelta (lo comunica José, 2026-12-28): opción (a)**, desde AWS con el rol de la tarea | — |
| PA-43 | **La copia del guion a nombre de `root`: ¿dónde quedan el registro y el candado, y quién la actualiza?** **Construido en ARC-13 con el valor por defecto de la columna siguiente; la pregunta sigue abierta hasta que José lo confirme.** **Riesgo que queda, a la espera de que José lo acepte:** la pasada de `root` lee carpetas que la web puede escribir. Entre que el guion comprueba que no hay enlaces y `aws` lee, quien controle la web puede cambiar por un enlace un archivo, una subcarpeta, o `storage`, `app` o `private`. Con miles de archivos, ese intervalo no es corto. Podría terminar en el bucket un archivo de `root`, **incluida la llave**. El daño queda acotado porque el VPS no puede leer el bucket, pero el archivo quedaría allí | **Por defecto, lo construido:** el guion corre desde una copia a nombre de `root`, fuera de la carpeta web, y recibe la carpeta de Documenta en `DOCUMENTA_DIR`. El registro va en `/var/log/documenta` y el candado, sobre la propia copia; en `storage/logs` no escribe. **No sigue ningún enlace:** cualquiera que encuentre es un error visible y no hay forma de declararlo (si es un enlace `storage`, `app` o `private`, no sube nada; si lo es una carpeta de archivos, no sube esa; si está dentro, sube lo demás). La copia la instala y la actualiza José a mano, revisando los cambios; un despliegue no la toca. **Sobre el riesgo:** José decide si lo acepta o pide cerrarlo antes de instalar; la spec no lo da por resuelto. **Resuelta (0.30; decisión de José, 2026-12-30):** «acepto el riesgo de la pasada como root para estos días. No se programa en cron antes del corte: instalo el guion el jueves y lo corro a mano el jueves y en la ventana.» **Sin decir:** qué pasa con la pasada después del corte y quién actualiza la copia. **0.24 (lo comunica José, 2026-12-28): quedaba abierta.** **La pasada nocturna no se instala todavía.** Antes de instalarla, José quiere **comparar lo construido (`root`) con correrla como `www-data`, con una llave propia que solo suba y sin seguir enlaces**. Para la comparación: la pasada de hoy, además de subir, necesita **listar** el bucket; una llave que solo suba pediría cambiar cómo sube. **Calendario del 2026-12-29: antes del 3; aprieta (CAL-27)** | **J-3** (instalar la pasada) |
| PA-44 | **¿Qué motor tiene el servidor de pruebas después del corte, y desde cuándo?** PA-40 lo deja en MariaDB hasta el corte, pero Edwar escribió el 2026-12-18 «PostgreSQL 18 en local, GitHub Actions, pruebas y producción» (PA-03). Si sigue en MariaDB después, los cambios se ven en pruebas con un motor distinto del de producción (constitución VIII), y PA-15 nunca se activa | Pasa a PostgreSQL 18 la misma semana del corte, antes del primer cambio que se publique después; hasta entonces, nada se publica sin la suite en PostgreSQL (CA-21). Edwar confirma que su «pruebas» admite esta fecha. **Resuelta: como propone la spec** (lo comunica José, 2026-12-28, con la aprobación completa de Edwar). **Calendario del 2026-12-29: «después del corte»; aprieta, y el paso a `main` sin la suite en PostgreSQL la incumple; sin resolver (CAL-24, CAL-12)** | — |
| PA-45 | **¿Cómo se hacen los dos ensayos con datos reales, y la medición que decide, si el concepto jurídico no está?** §5: «ninguna copia sale a AWS […] antes de que esté en `fuentes/` el concepto jurídico». PA-10 (Edwar, por escrito): «Sin el concepto de PA-16 no hay ensayo con copia de producción, y sin ensayo no hay corte», y los ensayos «los hace Edwar». PA-26 sigue abierta. Con datos de demostración (DOC-40) no se cumplen PA-40 ni la medición de CMP-16. Y hay que sumar al menos una semana antes del corte, que la spec propone para la segunda quincena de enero (PA-38) | Pedir a Edwar el concepto ya, con fecha; decir si los ensayos los sigue haciendo él (PA-10) o también quien nombre por escrito (PA-29). Sin concepto escrito no se ensaya con datos reales y la fecha del corte se corre; no se reemplaza por datos inventados sin una decisión escrita. **Resuelta, distinto de lo propuesto** (lo comunica José, 2026-12-28): **no se espera el concepto**; los ensayos los hace José en la cuenta de AWS aprobada y la copia se borra al terminar cada uno. Lo del corte, PA-26. Lo que el borrado no alcanza en los respaldos del VPS, §5 | — |
| PA-46 | **En el ensayo en AWS, ¿contra qué se decide la rapidez?** El criterio vigente (PA-04) es 1 s, o un 20 % más que MariaDB «con el mismo volumen en la misma medición», y en AWS no hay MariaDB con qué comparar | Medir en AWS contra el límite de 1 s; lo que pase de 1 s se compara con la misma búsqueda en MariaDB sobre la copia (en el VPS o en un equipo aprobado por PA-10), y José decide con las dos cifras. **Resuelta: como propone la spec** (lo comunica José, 2026-12-28) | — |
| PA-47 | **CA-29 pide Grafana, también para PostgreSQL en pruebas.** El insumo de la entrega 4 es el monitoreo mínimo de AWS (PA-34), y pruebas no tendrá PostgreSQL antes del corte (PA-40) | Al planear la entrega 4, CA-29 pasa a pedir el monitoreo mínimo de AWS sobre producción; Grafana y pruebas, después. No se cambia hasta que José apruebe la entrega. **Resuelta: como propone la spec** (lo comunica José, 2026-12-28); CA-29 cambiado; pendiente del escrito de Edwar | — |
| PA-48 | **¿Cuánto después del corte se encienden las tareas programadas?** Mientras, en AWS no se cumplen RN-20, RN-25 ni RN-33 (hoy tampoco, PA-32), y CA-12 pide verlas correr en AWS sin decir cuándo | Fijar una fecha tope (por ejemplo, la primera semana después del corte); antes del corte, sus pruebas pasan y se ve correr cada una en el ensayo con el correo atrapado; CA-12 se cierra al encenderlas. **Resuelta: como propone la spec** (lo comunica José, 2026-12-28): la fecha tope es la primera semana después del corte, y abrir no espera a CA-12. **0.31 (decisión de José):** ya no se ven correr en el ensayo: se prueban después del corte, antes de encenderlas (CAL-41) | — |
| PA-49 | **La alternativa del clon de la base** (insumo de las entregas 2 y 5): ¿dónde vive el clon y quién lo hace? ¿Cuenta como uno de los dos ensayos completos de PA-40? | El clon se crea en el servidor actual o dentro de AWS, nunca en un equipo personal (PA-10), sin tocar la base que usa la gente ni las de las otras aplicaciones del mismo MariaDB, y se borra al terminar, con constancia. Sirve como primer ensayo; el segundo se hace con el procedimiento final. **Resuelta: como propone la spec** (lo comunica José, 2026-12-28). El segundo ensayo copia de **otro clon**. Si el clon existió un jueves al mediodía, queda unas dos semanas en el respaldo del proveedor, y la constancia lo anota (§5). **Calendario del 2026-12-29: sin segundo ensayo; incumple, sin resolver (CAL-02)** | — |
| PA-50 | **¿Cómo se ensaya la vuelta de los archivos (CA-53)?** (nueva en la 0.24) CA-53 pide ensayar la vuelta con datos **y archivos** creados después del corte, sin perder ninguno. Desde la 0.24 no hay segunda instalación y la vuelta se da por buena con la verificación de contenido, que mira la base y no los archivos; además, la identidad de lectura se crea solo en una vuelta real | En el ensayo, con José presente, una identidad temporal de solo lectura **sobre el bucket de pruebas**: bajar a una carpeta aparte (nunca la del sitio) los archivos creados después de la copia, comparar cuántos son y su tamaño, y borrarla. Si José no la acepta, CA-53 se cambia y la bajada de archivos queda sin ensayar contra S3. **Calendario del 2026-12-29: antes del sábado 2; aprieta (CAL-21).** **Resuelta (0.28; lo comunica José, 2026-12-29):** «acepto la identidad temporal de solo lectura sobre el bucket de pruebas, para el sábado 2. La crea AWS ese día, la llave va directo al VPS y se borra el mismo día, con constancia.» **0.29:** «Sí, voy a estar presente el sábado cuando AWS cree la identidad temporal.» **0.30:** la vuelta se ensaya el jueves 31 en la tarde; su presencia ese día, sin confirmar (CAL-21). **0.31:** dentro del ensayo del jueves, con la identidad creada ese día (10:15, propuesta) | — |
| PA-51 | **¿Los ensayos con datos reales esperan DOC-32 PA-18?** (nueva en la 0.24) Edwar escribió el 2026-12-18 que se hacen en la cuenta de AWS aprobada «después del concepto legal de DOC-32 PA-16 **y de PA-18**» (a nombre de quién está la cuenta de AWS y con qué presupuesto). José levantó solo el concepto: **PA-18 sigue en pie**, y en DOC-32 sigue abierta | José dice, antes del primer ensayo con datos reales, a nombre de quién está la cuenta y con qué presupuesto, o si también se ensaya sin esperarlo (sería otro cambio a lo escrito por Edwar y se anotaría en «Contradicciones y riesgos»). Mientras no responda, PA-18 se trata como condición del ensayo. **Calendario del 2026-12-29: antes del sábado 2; aprieta (CAL-18)**. **Resuelta en parte (0.29; lo comunica José, 2026-12-30):** la cuenta de AWS de producción está a nombre de «Comite de Estudios Medicos», Colombia; presupuesto de US$750 al mes compartidos, con unos US$138 para Documenta **sin confirmar**. **Sigue abierto:** la cifra de Documenta y su alerta de gasto (PA-37, Edwar) y **DOC-32 PA-18**, que es de Edwar, pide que él diga el presupuesto y no se ha cambiado. **Resuelta (0.30; decisión de José, 2026-12-30):** «cuenta a nombre de "Comite de Estudios Medicos"; presupuesto de US$750 al mes compartido», y la parte de Documenta la fijó él (PA-37). **Sin decir:** DOC-32 PA-18, que está en el documento de Edwar y no se ha cambiado; se le preguntó hoy | — (DOC-32 PA-18, sin nombrar) |
| PA-52 | **¿Se puede sacar el snapshot manual del VPS mientras exista una base temporal con datos reales?** (nueva en la 0.24) José saca uno antes de cada noche que toque producción; no dijo nada sobre las bases temporales. El snapshot copia el servidor completo, con ellas | **Propuesta del arquitecto:** no sacarlo mientras exista una; se borran antes. Si aun así se saca, la constancia lo anota (§5). Decide José. **Calendario del 2026-12-29: la primera de esas noches es la del miércoles 30; aprieta (CAL-20).** **Resuelta (0.28; lo comunica José, 2026-12-29):** «acepto la propuesta. No se saca snapshot mientras exista una base temporal con datos reales; se borran antes.» | — |
| PA-53 | **¿La noche del `down` y `up` cuenta como «noche que toca producción» y lleva snapshot manual?** (nueva en la 0.24) José pidió ensayar la vuelta de antes de abrir con «un down y up de un minuto, de noche», y saca un snapshot «antes de cada noche que toque producción (el paso a main y el corte)»: no nombró esta | **El plan propone que sí:** en una noche propia, sin bases temporales creadas y con snapshot antes. Decide José. **Calendario del 2026-12-29: no trae esa noche; aprieta (CAL-21).** **Resuelta (0.28; lo comunica José, 2026-12-29):** «sí, el down y up lleva snapshot. Lo hago el miércoles 30, después de comprobar el despliegue a main y con el mismo snapshot de esa noche, sin bases temporales. Si el despliegue da problemas, ese ensayo pasa a otra noche con su propio snapshot.» No va en una noche propia, como proponía el plan, salvo que el despliegue dé problemas. **0.29:** entonces pasa al jueves 31 en la noche, con su propio snapshot; si no se puede, al viernes 1 | — |
| PA-55 | **¿Qué se hace la noche del corte con una alta nueva de la aplicación sin arreglo, o del sistema base con arreglo?** (nueva en la 0.26) José dijo que esa noche «solo» acepta una alta del sistema base sin arreglo, y que se vuelve atrás con una de la aplicación que tiene arreglo. No nombró estos dos casos | Leyendo ese «solo», **tampoco se aceptan: no se abre y se vuelve atrás**. Para la del sistema con arreglo, además, la imagen no se reconstruye esa noche: el arreglo entra en una imagen nueva, revisada el día anterior a otra fecha. Lo confirma José. **Calendario del 2026-12-29: antes del domingo 3; aprieta (CAL-17)**. **0.29:** Inspector sumó 10 hallazgos en un día, dos críticos (ver «Nuevo en la 0.29»). **0.30:** abierta; José responde el jueves 31. **0.31:** antes de las 14:00 del jueves | **La noche del corte** (CA-49) |
| PA-56 | **¿Quién comprueba antes del corte lo que CA-27 pide sobre componentes?** (nueva en la 0.26) Falta probar que los componentes eliminados siguen eliminados después de la copia (también lo pide CA-13) y lo de DOC-37 que no está en la rama de la mudanza. La prueba que se hizo usa derivaciones, por orden de José | **Decide José.** Propuesta: quien ejecuta DOC-37, con sus resultados en el `tasks.md` de DOC-37, antes de fijar la fecha del corte. **Calendario del 2026-12-29: la fecha ya está fijada; incumple, sin resolver (CAL-07)**. **0.30:** abierta; José responde el jueves 31. **0.31:** antes de las 14:00 del jueves | **El corte** (CA-27) |
| PA-54 | **¿Qué se hace con los registros de la base en RDS para cumplir §10?** (nueva en la 0.24; la señaló la revisión de `qa` de AWS-08) §10 dice que los registros de errores y de consultas lentas de la base pueden traer cédulas y textos de los casos, y que salen del servidor solo enmascarados y con plazo. La excepción de la 0.24 cubre **solo los errores de la aplicación**, no los de la base. Ni `docs/DESPLIEGUE-AWS.md` ni `plan-entrega-4.md` dicen cuánto se guardan, quién los lee ni si se copian a CloudWatch. La instancia **se comparte con PQRSD**: cambiar un parámetro de la instancia puede afectarlo, y falta saber quién de PQRSD puede leer esos registros. **Por lo que se sabe de PostgreSQL, sin verificar en este RDS:** por defecto un error queda con su detalle (un repetido escribe la cédula: «Key (cedula)=(…) already exists») y con el texto de la sentencia; las consultas lentas solo se registran si alguien las activa, y entonces salen también los valores; RDS guarda los registros unos días en la instancia y solo los manda a CloudWatch si se activa la exportación | **Responde José, con quien administra AWS.** Antes, mirar en la consola qué está puesto hoy: parámetros, plazo, exportación y quién tiene acceso. **Opciones, sin elegir ninguna:** **(a)** No exportar a CloudWatch, dejar el plazo de la instancia en el mínimo y dar acceso solo a quien administra AWS. No toca los parámetros de PQRSD; bajar el plazo o cerrar el acceso sí le quitaría historia o acceso a PQRSD. Se pierde diagnóstico de días atrás. Los registros siguen **sin enmascarar**: habría que decir que así se cumple §10 o ampliar la excepción. **(b)** Cambiar parámetros: registrar los errores sin detalle (`log_error_verbosity = TERSE`), sin el texto de la sentencia (`log_min_error_statement`) y no activar las consultas lentas. Se pierde diagnóstico, y en toda la instancia también PQRSD; queda por verificar si se puede limitar a la cuenta o la base de Documenta. No garantiza que ningún mensaje traiga datos, y no fija plazo ni lectores. **(c)** Una mezcla: no exportar, plazo corto, acceso restringido y el ajuste de parámetros que se pueda limitar a Documenta. Pierde lo de ambas en lo que se aplique | **Propuesta, pendiente de José:** el primer ensayo con copia real, como PA-51. Los ensayos con datos inventados no traen cédulas reales. **Calendario del 2026-12-29: antes del sábado 2; aprieta (CAL-19)**. **Resuelta (0.30; decisión de José, 2026-12-30):** «la propuesta de AWS: apagar esos registros solo para las cuentas de Documenta. Si RDS no lo permite, vuelvo a decidir.» **Falta comprobar** que RDS lo permita por cuenta. **Propuesta, pendiente de José:** comprobarlo antes del jueves en la tarde y no ensayar con copia real sin ello | **El ensayo con copia real** (propuesta) |
| PA-57 | **¿Qué es «salir bien» el ensayo del sábado, qué vueltas incluye y qué se repite si el corte se mueve al 10?** (nueva en la 0.27) José escribió «si el ensayo no sale bien, se mueve al domingo 10» y «la prueba de vuelta atrás», sin más | **Sale bien** si se cumplen todos los criterios que se comprueban en ensayo; cualquiera sin cumplir lo mueve. La prueba de vuelta incluye las dos de CA-19 y la de archivos (PA-50). Si se mueve al 10, se repite el ensayo con copia real desde otro clon, con lo que además volverían a ser dos. Decide José. **0.30:** abierta; la responde el jueves 31. **0.31:** falta decir qué es «salió limpio» antes de las 14:00 del jueves (mejor, antes de las 7:00) y si, al pasar al viernes, se repite algo | **La decisión del jueves 31** |
| PA-58 | **¿Cuándo se enciende la segunda tarea web?** (nueva en la 0.30) José: «dos tareas web de 1 vCPU y 8 GB; se abre con una» | Decide José. Se propone decirlo antes del corte, con qué señal se enciende y quién lo hace. **0.31:** antes de las 14:00 del jueves 31 | No bloquea el corte |

### Preguntas del plan de la entrega 3, resueltas (0.22)

Las preguntó el arquitecto (`plan-entrega-3.md` §10). Las respondió José el 2026-12-26, con la
aprobación completa de Edwar; lo comunica José; no está en `fuentes/`.

| P | Pregunta | Respuesta |
|---|---|---|
| P-1 | ¿Se amplía la identidad del VPS, que solo sube `documentos/*`, a `usuarios-hc/*` y `cierres/*`? | **Sí.** El cambio en AWS va con la entrega 4 |
| P-2 | ¿Contra qué descarga se comprueba CA-42, si los ZIP de carpeta y de derivaciones no tienen tope? | **Como propone el arquitecto:** contra la más grande que hoy se pide en producción; un tope, si hace falta, va a la spec |
| P-3 | ¿Basta, para auditar, con que el archivo se haya podido abrir? | **Sí**, como propone el arquitecto |
| P-4 | ¿Cómo se arma la imagen del ensayo de AWS con este código? | **Como propone el arquitecto** (§4-E) |
| P-5 | ¿Vale cambiar el servicio que sube al guardar por una pasada por cron? | **Sí.** Texto de José: «sí, cámbialo. Sin servicio ni inotifywait: una pasada por cron cada noche, con candado para que no se monten dos, y la última en la ventana del corte. Que el especificador ajuste la spec. No se instala nada en el VPS: eso lo autorizo yo aparte.» |

## Criterios de aceptación

Las pruebas automáticas nuevas corren en PostgreSQL (§7). Las verificaciones se escriben en
`tasks.md` como pasos que cualquiera puede repetir.

### Entrega 1. Compatibilidad (aprobada)

Ninguno necesita AWS ni datos reales. «MariaDB» es el motor de producción (PA-22).

| CA | Criterio | Prueba |
|---|---|---|
| CA-32 | **Nada cambia para los usuarios** (salvo las dos excepciones de § «Entrega 1»): con las dos migraciones aplicadas sobre una base MariaDB que ya tiene datos, no cambia ninguna tabla, columna ni dato; la suite completa que ya existía pasa sin cambiar lo que comprueba cada prueba | **Construido y verificado** (`test_ca32_las_migraciones_no_hacen_nada_fuera_de_postgresql` + suite completa; CMP-12) |
| CA-33 | La suite completa de `develop` al día pasa sin fallas en SQLite, MariaDB 10.11 y PostgreSQL 18; lo omitido en cada motor queda listado con su razón. Incluye las pruebas que fallaban en MySQL el 2026-12-17 y la suite completa no se corta a los 5 minutos en Windows | **Verificado** (CMP-12, 2026-12-26; resultado en `tasks-entrega-1.md`) |
| CA-34 | Con casos viejos sin número y otro con el 7, el siguiente es el 8, en los dos motores (derivación, Seguridad CCTV y carga masiva). En Seguridad CCTV el número es obligatorio en la base: allí no puede haber casos sin número y solo se comprueba que tras el 7 viene el 8. La carga masiva solo acepta filas del componente en el que está el usuario: «con y sin nodo» son dos cargas, una por componente | **Construido** (`test_ca34_el_consecutivo_ignora_los_casos_sin_numero`) |
| CA-35 | El archivo de una derivación pedido con un código mal escrito responde «No encontrado»; las direcciones de documentos, carpetas, recepciones (si existen: hoy ninguna ruta web de recepciones lleva identificador), `/t/…`, `/d/…`, Seguridad CCTV y enlaces de carga, bien escritas, responden igual que hoy | **Construido** (`test_ca35_las_direcciones_validas_no_cambian`) |
| CA-36 | En PostgreSQL, **toda** columna de texto del negocio que hoy ignora mayúsculas y tildes las ignora, también las creadas después del piloto; una columna nueva sin esa regla hace fallar la prueba. **Excepción:** las contraseñas, los tokens, los identificadores de Authentik, las huellas (hash) y las rutas de archivos se comparan exactas, como en el piloto | **Construido** (`test_ca36_ninguna_columna_de_texto_queda_sin_la_regla`) |
| CA-37 | En auditoría, marcaciones, novedades, derivaciones, supervisión, Seguridad CCTV, personas de campo, avisos, enlaces y Usuarios HC, dos filas empatadas salen siempre en el mismo orden, en pantalla y en Excel, en los dos motores; pasando páginas no se repite ni falta ninguna; el criterio principal de orden no cambia | **Construido** (`test_ca37_los_empates_salen_siempre_igual`) |
| CA-38 | La herramienta copia de MariaDB a PostgreSQL y de vuelta a una MariaDB vacía: mismas filas y contenido en cada tabla, contadores que siguen, sí/no, JSON, tildes, horas y filas que apuntan a otras de su tabla. No copia sesiones, caché, cola ni el registro de migraciones | **Construido y verificado** (`test_ca38_la_copia_queda_igual_de_ida_y_de_vuelta`; ida y vuelta con MariaDB y datos de demostración, CMP-12) |
| CA-39 | La herramienta no escribe nada si el destino tiene datos, si las migraciones difieren, si origen y destino son la misma base o si hay trabajos pendientes; si algo falla a la mitad, el destino queda vacío y dice la tabla y la fila; nunca muestra contraseñas | **Construido** (`test_ca39_la_copia_no_deja_datos_a_medias`) |
| CA-01 | Con PostgreSQL, cada buscador (documentos, personas de campo, marcaciones por cédula, «En turno», derivaciones, supervisión, auditoría, usuarios, Seguridad CCTV, Usuarios HC y los de las tablas) encuentra «José Peña» al escribir «jose», «JOSE», «josé» y «pena». La prueba incluye además un texto **guardado** en mayúsculas con tilde y ñ (por ejemplo, «JOSÉ PEÑA») | **Construido** (`test_ca01_los_buscadores_ignoran_mayusculas_y_tildes`) |
| CA-02 | En la búsqueda de documentos, «50%» y «a_b» se buscan como texto: no traen documentos que no los contienen | **Construido** (`test_ca02_los_signos_se_buscan_como_texto`) |
| CA-03 | Crear una sede «belen» donde ya hay «Belén» (y lo mismo en grupos de custodia, tipos de documento, puntos críticos, códigos de tipo de turno y correos de cuentas) se rechaza con el mensaje de hoy; dos guardados a la vez dejan uno y el otro recibe el mensaje, nunca un error del servidor | **Construido** (`test_ca03_lo_repetido_sin_mayusculas_ni_tildes_se_rechaza`) |
| CA-04 | «Ángela», «andrés» y «Beatriz» se ordenan A-a-B; buscar por cédula pone primero la coincidencia exacta; las derivaciones pendientes salen primero; una fila con un dato vacío queda en el mismo lugar que hoy en las listas que ordenan por ese dato | **Construido** (`test_ca04_el_orden_de_las_listas_no_cambia`) |
| CA-07 | Una dirección con el identificador mal escrito o cambiado a mano (letras donde va un número, un código de documento incompleto) responde «No encontrado», nunca un error del servidor | **Construido** (`test_ca07_una_direccion_mal_escrita_da_no_encontrado`) |
| CA-09 | En PostgreSQL, crear un caso de derivación y uno de Seguridad CCTV da el código siguiente; dos registros al mismo tiempo dan dos códigos distintos, sin error; un código no se repite aunque el anterior esté eliminado (RN-29). Desactivar una sede con personas dentro se rechaza, también si alguien ingresa a la vez. **La simultaneidad se verifica también en MariaDB:** dos registros que se cruzan no dan error del servidor a ninguno (hoy en producción pueden darlo, error `1213`; se corrige reintentando) | **Construido y verificado** (`test_ca09_los_codigos_de_los_casos_siguen_sin_repetirse`; simultaneidad en PostgreSQL y en MariaDB, CMP-12; el riesgo en MariaDB con tres o más a la vez, en «Contradicciones y riesgos») |
| CA-10 | Usuarios HC: dos fichas con el mismo documento guardadas al mismo tiempo: la segunda recibe el mensaje de documento repetido, no un error | **Construido** (`test_ca10_ficha_repetida_a_la_vez_da_el_mensaje`) |
| CA-11 | Authentik liga el usuario tal cual («ADMINDOCUMENTA» no entra como «adminDocumenta», DOC-22); el ingreso de emergencia encuentra la cuenta por documento, alias o correo como hoy | **Construido** (`test_ca11_el_ingreso_compara_como_hoy`) |
| CA-30 | En PostgreSQL, al atender un caso de derivación vencido, sus avisos salen de la campana de todos los que los tenían, igual que hoy (DOC-20 CA-11); atender no da error | **Construido** (`test_ca30_atender_retira_los_avisos_del_caso_en_postgresql`) |
| CA-31 | En PostgreSQL, el tiempo en calle acepta hasta 65 535 y rechaza negativos, decimales y lo que pase del tope con el mismo mensaje de hoy (DOC-26 CA-11); los minutos tarde y los campos de orden no aceptan negativos (el «Orden» de los tipos de turno pide, en los dos motores, un entero de 0 a 65535: ya no acepta decimales); ningún valor que la pantalla deje pasar termina en error 500 | **Construido** (`test_ca31_los_numeros_sin_signo_se_validan_igual_en_postgresql`) |
| CA-22 | La prueba del bloqueo al atender un caso de Seguridad CCTV, que hoy solo corre en MySQL, corre y pasa en PostgreSQL | **Verificado** (CMP-02 y las suites de CMP-12) |
| CA-40 | La supervisión y su analítica cuentan los casos escalados igual en los dos motores | **Construido** (`test_ca40_la_analitica_cuenta_los_casos_escalados`) |

A esta entrega pertenece además **CA-21** (la suite en PostgreSQL en GitHub Actions; PA-07).
Si el servidor de pruebas de GitHub no está listo, CA-33 se cumple a mano y CA-21 no la detiene.

**Verificación con volumen (CMP-12; José, 2026-12-26):** con el volumen de producción (53.500
documentos, 67.500 filas de auditoría y 37.500 marcaciones, con datos inventados), cada búsqueda en
PostgreSQL tarda como mucho 1 s, o como mucho un 20 % más que en MariaDB en la misma medición
(criterio de PA-04, 0.21). Se repite además con 60 000 documentos y 250 000 filas de auditoría
inventados, como referencia de margen. Se mide también «En turno» con 37.500 marcaciones en MariaDB
y en PostgreSQL, para saber cuánto tarda hoy (C-22). Además se repite la prueba de cinco registros de casos
a la vez en PostgreSQL y se anota el resultado; si falla alguno, se detiene y se deja escrito.

**Resultados de la verificación (CMP-12, 2026-12-26):**

- **CA-32 cumple:** al migrar con la rama una base de `develop` con datos, solo cambian las dos filas
  de la tabla `migrations` (el registro de migraciones).
- **CA-38 cumple:** la copia de MariaDB a PostgreSQL y la vuelta a una MariaDB recién migrada dieron
  «Todo coincide» (ver «Constancia de copias (PA-23)», al final).
- **Cinco registros de casos a la vez en PostgreSQL:** 0 errores en 600 intentos.
- **Rapidez: cumple** (medición CMP-15, con el JIT apagado, 2026-12-26; cifras completas en
  `tasks-entrega-1.md`). La medición anterior (código `e665cb1`, límite de 1 s) no cumplía en
  documentos ni en auditoría; José cambió el criterio y decidió apagar el JIT (0.21).

**Lo que decide** es el volumen de producción, PostgreSQL con un ayudante y JIT apagado, en
pantalla completa, mediana de cinco: **cumplen todas las búsquedas, en todas las pantallas**. Las más
cercanas al tope, en milisegundos:

| Búsqueda | PostgreSQL | MariaDB | Tope |
|---|---|---|---|
| Documentos y carpetas, muchas coincidencias | 658 | 908 | 1090 |
| Documentos y carpetas, pocas coincidencias | 636 | 904 | 1085 |

Auditoría tarda como mucho 392 ms en PostgreSQL. Sin ayudantes y con el valor por defecto de
ayudantes también cumplen: las peores medianas son 705 y 675 ms, en documentos.

**Para revisar en el ensayo con datos reales:** en otras tablas, la base medida con el volumen de
producción tiene filas más ligeras que las reales (descripciones de casos de CCTV de hasta 648
caracteres frente a 1.443, avisos de la campana de 226 frente a 560, puntos de supervisión de 260
frente a 433, la gestión, respuesta y observación de las derivaciones y la justificación de los casos
vacías, y solo 15 registros de auditoría con datos). La búsqueda de derivaciones no mira esos tres
textos suyos, así que ahí solo cambia el ancho de la fila; el margen es grande y el veredicto no
cambia.

**Referencia de margen, volumen inventado** (60.000 documentos y 250.000 filas de auditoría; **no
decide**). Con un ayudante pasan del tope tres búsquedas:

| Búsqueda | PostgreSQL | MariaDB | Tope |
|---|---|---|---|
| Documentos y carpetas, muchas coincidencias | 1559 | 851 | 1021 |
| Documentos y carpetas, pocas coincidencias | 2007 | 1071 | 1285 |
| Auditoría, pocas coincidencias | 1914 | 1269 | 1523 |

Sin ayudantes o con el valor por defecto pasan además otras de esas dos pantallas, de derivaciones y
de Seguridad CCTV. Sus filas de documentos son además más anchas que las reales. Sobre esto y sobre
el crecimiento de `documentos` hasta el corte, ver «Contradicciones y riesgos».

**«En turno» sin buscar** (C-22; solo se anota), con 37.470 marcaciones (218 filas): MariaDB, 1368 ms
(la peor, 1595); PostgreSQL con un ayudante, 526 ms (la peor, 587).

### Entrega 2. Datos

| CA | Criterio | Prueba |
|---|---|---|
| CA-05 | Las fechas y horas copiadas se ven iguales que en MariaDB (muestra de marcaciones, casos de derivación y de Seguridad CCTV, supervisiones, estadías y auditoría, comparada una a una en el ensayo); lo guardado después se ve en hora de Bogotá, en 12 h en pantalla y 24 h en los Excel de Nómina; «desde / hasta» incluye todo el día. **En el corte** (0.26): una marcación y un registro de auditoría escogidos antes, con la hora que muestra el VPS anotada, muestran **la misma hora** en la misma pantalla de AWS antes de abrir | Con prueba (`test_ca05_las_horas_se_guardan_y_se_ven_en_hora_de_bogota`) y pasos en el guion (`docs/MUDANZA-AWS.md` §1.10 y §2.5). Falta comparar en los ensayos y en el corte |
| CA-06 | Documentos, carpetas y recepciones abren por la misma dirección que antes; los enlaces `/t/…`, `/d/…` y el de Seguridad CCTV, un QR impreso de los que están en la calle y un enlace de carga vigente funcionan igual | Por construir (verificación en el ensayo y después del corte, con direcciones tomadas de producción) |
| CA-08 | Con los mismos filtros, en MariaDB y en PostgreSQL dan las mismas cifras: reporte de turnos para Nómina del último mes cerrado, indicadores y Excel de derivaciones, analítica de supervisión (con casos escalados), reporte y Excel de Seguridad CCTV, numerito de cada pestaña de la campana y lista de quién está en turno | Por construir (verificación en el ensayo, lado a lado) |
| ~~CA-45~~ | **Retirado en la 0.11:** validaba la réplica con DMS, que no va (PA-24) | — |
| CA-54 | En cada ensayo y en el corte, antes de abrir, la copia queda verificada: mismas filas y contenido en cada tabla, horas sin corrimiento, sí/no (unas 32 columnas en 22 tablas, tres con «sin respuesta»), las 6 columnas JSON, números, coordenadas, textos largos completos y contadores que siguen; no se copian sesiones, caché, cola ni el registro de migraciones. Si algo difiere, no se abre. Queda anotado cuánto duró la copia | La herramienta verifica (`test_ca38_…`) y el guion trae los pasos (`test_ca54_el_guion_dice_las_migraciones_pendientes_en_los_dos_casos`; §1.10). Probado en local con datos inventados. Falta verificarlo en los ensayos y en el corte |
| CA-13 | Hubo **dos ensayos completos** (PA-40) con copia de producción en el lugar de PA-10, hechos por José (el primero desde un clon; el segundo desde otro, con el procedimiento final), y en ellos se midió la rapidez que decide (PA-46): conteo de filas tabla por tabla igual; muestra campo por campo igual (textos con tildes, «ñ» y emojis, fechas, horas, JSON, coordenadas); derivaciones y componentes eliminados siguen eliminados; duración del corte medida | El guion ya existe (`test_ca13_el_guion_trae_las_consultas_de_cada_pantalla`; §1.10, §1.12 y §1.13). Faltan los dos ensayos y su informe, sin datos personales; los componentes eliminados, PA-56. **Calendario del 2026-12-29: un solo ensayo real; lo incumple, sin resolver (CAL-02)** |
| CA-14 | Después de la copia, el primer registro nuevo de cada tabla principal (documento, versión, marcación, novedad, caso de derivación y de CCTV, supervisión, ficha, estadía, auditoría, aviso) se guarda sin error y con un número mayor que todos los copiados | Por construir (verificación en el ensayo) |
| CA-15 | EPP recibidos, «¿Se cumplió?» y «¿Se hizo la derivación?» tienen, en PostgreSQL, el mismo número de Sí, de No y de sin respuesta que en MySQL | Por construir (verificación en el ensayo) |
| CA-16 | Todas las migraciones corren de cero en un PostgreSQL vacío en GitHub Actions (o desde el punto de partida de PA-08), las reversibles se revierten, y después del corte desplegar no vuelve a correr ninguna ya aplicada | Por construir (verificación en GitHub Actions y en el ensayo). **Calendario del 2026-12-29: lo de GitHub espera COR-04 (CAL-12)** |
| CA-17 | Los usuarios recibieron por la campana, al menos el día anterior, el aviso del mantenimiento y de volver a iniciar sesión; durante el corte la aplicación estuvo en mantenimiento con el cron apagado, y el corte duró lo medido en el ensayo o menos, dentro de la franja de DOC-32 PA-08 | El guion ya existe (`test_ca17_el_guion_tiene_aviso_franja_y_hora_limite`; parte 2). Falta enviar el aviso y verificar la noche del corte. **Calendario del 2026-12-29: un domingo; incumple la franja (CAL-03) y aprieta el aviso (CAL-22); sin resolver**. **0.30:** la noche del viernes 1; el aviso sale el jueves 31. **0.31:** la noche del jueves 31 (o del viernes 1): el aviso tiene que salir **hoy, miércoles 30** (CAL-22) |
| CA-18 | Desde el comienzo del corte y hasta el fin del periodo de vuelta atrás, la base MySQL de origen no recibió escrituras de Documenta: conteo de filas y última fecha de cambio iguales a las del cierre del corte | El guion ya existe (`test_ca18_se_comprueba_el_origen_al_abrir_y_a_la_semana`; §1.9 y parte 2). Falta verificarlo al abrir, a la semana y al cerrar el periodo |
| CA-19 | La vuelta atrás antes de abrir se ensayó (un minuto, de noche: el servidor viejo se apagó, reabrió con su MySQL y funcionó), y la de después de abrir (PA-11) estaba escrita antes del corte y ensayada una vez contra `documenta_vuelta`, con la verificación de contenido y sin segunda instalación | El guion ya existe (`test_ca19_el_guion_tiene_las_dos_vueltas_y_prueba_la_marca_solo_en_pruebas`; §2.3). Faltan los ensayos de las dos vueltas. **Calendario del 2026-12-29: lo aprieta, sin resolver (CAL-21).** **0.28:** la de antes de abrir, el miércoles 30, o en otra noche si el despliegue da problemas (PA-53). **0.29:** la reserva es el jueves 31 en la noche o, si no se puede, el viernes 1. **0.30:** la reserva del viernes ya no sirve (es la noche del corte): si el jueves tampoco, decide José. La de después de abrir, en el ensayo del jueves en la tarde. **0.31:** la de antes de abrir, **esta noche, sin reserva** (CAL-40); la de después, en el ensayo del jueves en la mañana |
| CA-20 | La copia de producción solo estuvo en los lugares de PA-10; nunca en un equipo personal ni en el piloto local, ni pasó por una IA o servicio externo; las copias de cada ensayo (bases y fotos) se borraron al terminarlo, sin pasar de 48 horas cargadas, y el historial lo dice (fecha, quién, cuántos días conservan la base borrada los respaldos del RDS y los del VPS, y si alguna base temporal del VPS existió un jueves al mediodía; y, si se sacó un snapshot manual del VPS con una base temporal con datos reales creada, también eso) | El guion ya trae el borrado y la constancia (§1.11; `test_ca20_el_guion_no_trae_secretos_ni_direcciones`). Falta la verificación documental tras cada ensayo |

### Pruebas

| CA | Criterio | Prueba |
|---|---|---|
| CA-21 | En cada PR hacia `main`, GitHub Actions corre la suite completa en PostgreSQL (versión de PA-03) y, hasta el fin del periodo de vuelta atrás, también en MySQL, cada una con una base creada para esa corrida y borrada al terminar; un PR con una prueba rota no se puede fusionar. En los PR a `develop`, lo que decida Edwar en PA-15 | Por construir (verificación: un PR de ensayo hacia `main` con una prueba rota queda bloqueado, y al terminar la corrida no queda ninguna base de ella). **Calendario del 2026-12-29: paso a `main` el 30 sin esto; lo incumple si no sale antes (CAL-12)** |

### Entrega 3. Archivos en S3

| CA | Criterio | Prueba |
|---|---|---|
| CA-41 | Con los archivos en S3, documentos, versiones, copias, enlaces de carga, fotos de turnos y de supervisión, soportes y evidencias de casos, carga masiva y fotos de fichas se guardan y se abren idénticos, siguen ahí al reiniciar la tarea y nada queda en su disco; con los archivos en disco todo funciona igual que hoy | **Construido**, con pruebas (`test_ca41_…`). Falta verlo en AWS (J-2). **Calendario del 2026-12-29: lo aprieta (CAL-26)** |
| CA-42 | Los tres ZIP y los Excel con fotos salen completos; la descarga más grande que hoy se pide en producción, medida en el ensayo, termina sin que nada la corte | **Construido**, con pruebas (`test_ca42_…`). Falta medir la descarga más grande en AWS (J-2). **Calendario del 2026-12-29: lo aprieta (CAL-26)** |
| CA-43 | Ninguna pantalla, redirección, Excel ni ZIP entrega una dirección del bucket; quien no tiene permiso no recibe el archivo; el bucket no responde sin permiso; no hay llaves en el código, la imagen ni la tarea, y el rol no alcanza otros buckets | **Construido**, con pruebas (`test_ca43_…`). Falta verificar en AWS el bucket cerrado, la tarea sin llaves y el rol (J-1 y J-2). **Calendario del 2026-12-29: lo aprieta (CAL-26)** |
| CA-44 | Si S3 no responde o niega el acceso, al guardar no queda un registro sin archivo y al abrir sale un aviso en español, sin error del servidor; lo que no se entregó (no se pudo abrir) no queda auditado como descargado. **Una imagen que va dentro de una página y no se puede leer se ve rota, y con eso se cumple** (0.23; José, 2026-12-27) | **Construido**, con pruebas (`test_ca44_…`). Falta verlo en AWS quitando el permiso de lectura (J-2). **Calendario del 2026-12-29: lo aprieta (CAL-26)** |
| CA-46 | Generar miniaturas no baja del bucket las ya hechas | **Construido**, con pruebas (`test_ca46_…`). Falta verlo en AWS (J-2). **Calendario del 2026-12-29: lo aprieta (CAL-26)** |
| CA-47 | Antes de abrir, cada archivo que la base nombra, en cualquiera de sus carpetas, existe en el bucket con el mismo tamaño, también los subidos después de la primera copia. Los sube una pasada por cron cada noche, sin servicio al guardar; si una pasada sigue en marcha, no arranca otra; la última corre en la ventana del corte, y la comprobación contra la base se hace después de ella. El VPS no puede borrar en el bucket. Si la corre `root`, lo que ejecuta es una copia del guion a su nombre y fuera de la carpeta web, que el usuario de la web no puede cambiar | Con pruebas (`test_ca47_…`, incluido el candado) y la última pasada en el guion. Faltan el informe del ensayo y del corte y, al instalar (PA-43), comprobar el dueño, el lugar y los permisos de la copia. **Calendario del 2026-12-29: lo aprieta (CAL-27)**. **0.30 (decisión de José):** antes del corte **no hay cron**; la pasada se corre a mano el jueves 31 y en la ventana. Cambia, para antes del corte, el «por cron cada noche» de este criterio |

### Entrega 4. Documenta en AWS

| CA | Criterio | Prueba |
|---|---|---|
| CA-12 | Cierre de turnos sin salida, «no registró entrada», aviso de derivación vencida y miniaturas: sus pruebas pasan en PostgreSQL y en AWS corren a su hora, una sola vez, nunca a la vez que en el VPS; si una deja de correr, sale una alerta. Se encienden a más tardar la primera semana después del corte; **antes de encenderlas y después del corte, se ve correr cada una, sin tocar producción** (0.31, decisión de José; antes: en el ensayo, antes del corte). Se cierra al encenderlas y **no frena la apertura** | **0.31:** antes de abrir queda sin comprobar que corran en AWS, una sola vez, y que su alerta salte. **Construido** (AWS-03 y 04; `test_ca12_…`). Falta verlas correr en el ensayo y en AWS, con sus alarmas (J4-6 y J4-7), y encenderlas tras el corte (J4-8). **Calendario del 2026-12-29: lo aprieta (CAL-25)** |
| CA-48 | La versión de producción no usa el servidor de desarrollo de PHP (es Apache), está en `APP_ENV=production` sin detalle de errores, recibe **300 archivos en varias tandas** (cada una de hasta 50 archivos o 150 MB) y avisa si no llega a la base o al bucket. Puede hablar con los **dos motores** (`pdo_pgsql` y `pdo_mysql`, para la copia y la vuelta). Producción usa la **misma `APP_KEY` de hoy**, puesta a mano, sin pasar por el repositorio ni por una IA | **Construido** (`test_ca48_…`; imagen construida y comprobada en local, AWS-09). Falta en AWS (J4-7): ARM64, S3 y RDS de verdad y la carga por tandas; y la `APP_KEY` de producción |
| CA-49 | Se despliega como diga PA-35, sin sembrar datos; antes de abrir no quedan vulnerabilidades altas o críticas sin atender o sin aceptar por escrito (revisión de Inspector; las altas las acepta José, con razón y fecha; las críticas, además Edwar). **La imagen del corte** (0.26) se construye y se revisa el día anterior y esa noche no se reconstruye. Esa noche no se abre sin aceptación escrita; una alta nueva solo se acepta si es del sistema base y no tiene arreglo publicado; si es de un paquete de la aplicación y tiene arreglo, no se abre y se vuelve atrás; una crítica no se acepta esa noche. Lo no nombrado, PA-55 | Con pruebas (`test_ca49_…`: el flujo, la revisión de vulnerabilidades, la imagen y el guion). Falta verificarlo con Inspector sobre la imagen de producción, con las aceptaciones por escrito, y la noche del corte. **Calendario del 2026-12-29: lo aprieta (CAL-16)**. **0.29:** las altas de la imagen se aceptan en una rama propia; falta la firma de José. Además hay **dos críticas** anticipadas en `perl`, sin aceptar, que piden las firmas de José y de Edwar. **0.30:** siguen sin aceptar y el criterio no cambia; la imagen del corte es la del jueves 31. **0.31:** la imagen del corte es la de **esta noche**, miércoles 30; sin las firmas de Edwar el flujo no despliega (CAL-16, CAL-43) |
| CA-50 | El usuario de Documenta no puede leer las bases de PQRSD ni al revés; una base de Documenta se restaura sin tocar la de PQRSD; hay alerta de gasto | Por construir (verificación). **Calendario del 2026-12-29: lo aprieta (CAL-25)** |
| CA-55 | Mientras la pasada nocturna de archivos esté instalada, si pasan **26 horas sin una pasada correcta**, sale una alerta (0.24; PA-41). La alerta se apaga después de la última pasada, en la ventana del corte | **Construido** (AWS-07; `test_ca55_la_pasada_avisa_solo_si_todo_subio`). Faltan la alarma en AWS (J4-6) y la pasada instalada (PA-43). **Calendario del 2026-12-29: lo aprieta (CAL-25)**. **0.31:** José no dijo que la alarma de la pasada se deje para después; si se pone, hay que verla antes de abrir o declararla sin comprobar |
| CA-57 | (0.26; COR-09) Con el servicio de AWS en 0, el flujo que despliega **no termina en rojo** por no haber tareas, y **comprueba que el servicio quedó apuntando a la versión nueva**; si no quedó, o falla otro paso, termina en rojo. Con el servicio encendido sigue comprobando lo de hoy. La comprobación antes de subir (CA-56) se sigue haciendo | **Construido** (COR-09), con pruebas (`test_ca57_…`). El flujo cuenta las tareas antes y después de esperar y solo si las dos veces son 0 termina sin mirar el balanceador; si cambian durante la espera, lo mira como con el servicio encendido. Falta verlo en AWS |

### Entrega 5. Ensayo, corte y vuelta atrás

| CA | Criterio | Prueba |
|---|---|---|
| CA-51 | En el clon no corre el cron, no sale ningún correo, no se escribe en Authentik, solo entran las direcciones de quienes prueban y no usa la base ni el bucket definitivos; al terminar **cada ensayo**, y a más tardar 48 horas después de cargarlos, se borran sus datos y sus fotos y se retira la `APP_KEY` de producción. **Única excepción al cron:** las tareas programadas, un rato y vigiladas, sin la copia real cargada (CA-12; 0.31: después del corte, no en el ensayo) | Por construir (verificación en el ensayo) |
| CA-52 | **La noche del corte** se marca un turno con un celular y un QR contra AWS (0.31, decisión de José; antes: «antes del corte») | Por construir (verificación en la noche del corte; el guion la pone a las 23:50, antes de abrir). Sin `documenta-ensayo`. **Antes de ese momento queda sin comprobar** la cámara, la ubicación y el QR contra AWS; si falla, se decide ahí abrir o volver (CAL-42) |
| CA-53 | Durante la vuelta atrás ningún despliegue reabre el servidor viejo y no entran migraciones a `main`; la vuelta se ensayó con datos **y archivos** creados después del corte, y no se pierde ninguno (los datos, contra `documenta_vuelta` con la verificación de contenido; los archivos, PA-50). La marca que impide desplegar (COR-01) se prueba **en el servidor de pruebas, nunca en producción** (paso J25-14 del plan de las entregas 2 y 5; es una precaución que **propone el plan, no una decisión de José**). **0.26 (José):** **sin la marca**, el guion que despliega el servidor viejo se comporta **exactamente igual que hoy**; **con la marca**, no hace **ningún cambio**; hay una prueba de cada cosa y `qa` revisa ese guion aparte | La marca y la bajada de archivos, con sus pruebas (`test_ca53_sin_la_marca_el_despliegue_sigue_igual`, `test_ca53_con_la_marca_el_despliegue_no_toca_nada` y las de la bajada). **Revisión aparte de `qa` del guion: lista** (2026-12-29; commit `407a818`): en Ubuntu comparó el `deploy.sh` anterior y el nuevo, sin la marca, en 144 combinaciones, sin diferencias; con la marca, 0 llamadas y 0 archivos cambiados. Faltan los ensayos (el de la vuelta y el de la marca en el servidor de pruebas). **Calendario del 2026-12-29: lo aprieta, sin resolver (CAL-21, CAL-29).** **0.28:** la identidad de lectura para la vuelta de los archivos está aceptada para el sábado 2 (PA-50). **0.29:** José estará presente cuando AWS la cree. **0.30:** el ensayo es el jueves 31; su presencia ese día, sin confirmar. **0.31:** la vuelta con datos y archivos, en el ensayo del jueves de 7:00 a 14:00; la marca en el servidor de pruebas sigue sin día; sin migraciones a `main` hasta el 14 o 15 de enero (un día más si el corte es el viernes) |
| CA-56 | (0.26) En el ensayo, en el corte y en las dos vueltas: el cambio de versión y la subida desde 0 van en **pasos separados**; antes de subir hay **un solo despliegue**, que apunta a la versión nueva; y si al encender desde 0 aparece una segunda tarea, **se detiene todo**. Con el servicio ya encendido, dos tareas a la vez no detienen nada | Por construir (verificación en el ensayo y en el corte, anotada con hora y resultado) |

Acompañan además el corte (entrega 5) los criterios CA-17 a CA-20, de la tabla de la entrega 2, y
CA-23 a CA-29, de las tablas de abajo. CA-16 y CA-21 empiezan en la entrega 1.

### Ambientes

| CA | Criterio | Prueba |
|---|---|---|
| CA-23 | Una persona arma Documenta de cero en PostgreSQL en su equipo siguiendo `docs/INICIO.md` actualizado; los datos de demostración y la simulación de turnos funcionan | **Verificado** (COR-03, 2026-12-28) en una base PostgreSQL 18 vacía. **Sin comprobar:** la instalación en Windows desde cero |
| CA-24 | Antes del corte, **el código de las entregas corrió en PostgreSQL en el ensayo de AWS al menos una semana**, con **dos ensayos completos con datos reales** y sin incidentes del motor. El servidor de pruebas sigue en MariaDB hasta el corte (PA-40, 0.23). **0.24:** la semana cuenta desde el ensayo con la imagen del ensayo 3; el primer ensayo real puede ir con esa imagen y el segundo va con la de producción. **Interpretación del plan, pendiente de que José la confirme** (Q16): la semana cuenta **desde el ensayo real 1**, no desde el ensayo en seco, que usa la misma imagen sin datos reales. José dijo: «la semana cuenta desde el ensayo con la imagen del ensayo 3». Los datos reales están cargados hasta 48 horas por ensayo: el resto de la semana corre sin ellos | Por construir (verificación en el ensayo: fechas y resultado de cada uno en el informe). **Calendario del 2026-12-29: un ensayo real y sin la semana; lo incumple, sin resolver (CAL-01, CAL-02)** |
| CA-25 | Producción corre en RDS para PostgreSQL, con la versión de PA-03, sin puerta a internet y con la conexión cifrada | Por construir (verificación, con DOC-32 CA-24) |
| CA-26 | Queda escrito (PA-09) que ninguna otra app, reporte o persona lee la base de Documenta directo, o la que lo hace se adaptó y se probó antes del corte | Por construir (verificación documental). **Calendario del 2026-12-29: antes del 3; aprieta (CAL-08)**. **0.30:** antes del 1; José no lo nombró |

### Lo que está en construcción

| CA | Criterio | Prueba |
|---|---|---|
| CA-27 | Antes del corte, las verificaciones contra MySQL de DOC-26 (UHC-17), DOC-27, DOC-33 (CCTV-10, CCTV-11), DOC-34 y DOC-37 (CA-14, CA-23 y CA-25, y revertir cada migración nueva, CA-26) se repitieron en PostgreSQL, con su resultado en el `tasks.md` de cada una; las migraciones de DOC-37 corren de cero en PostgreSQL y los componentes eliminados siguen eliminados después de la copia. DOC-38, que no cambia la base, pasa sus pruebas en PostgreSQL | **Calendario del 2026-12-29: lo aprieta (CAL-28).** **Parcial** (0.26; COR-06, 2026-12-28): ningún fallo propio de PostgreSQL en lo construido de DOC-26, 27, 33 y 34, ni en lo de DOC-37 que hay en la rama; los registros eliminados (derivaciones) siguen eliminados tras la copia (`test_ca27_los_registros_eliminados_siguen_eliminados_despues_de_la_copia`). **Falta:** DOC-38 (no construido en esa rama), lo manual y lo de DOC-37, incluidos los componentes eliminados (quién, PA-56) |
| CA-28 | Hasta el corte, lo que se publica en producción sigue funcionando en MySQL: la suite en MySQL de CA-21 pasa en cada PR a `main` | Por construir (verificación). **Calendario del 2026-12-29: paso a `main` el 30; lo incumple si COR-04 no sale antes (CAL-12)** |

### Monitoreo

| CA | Criterio | Prueba |
|---|---|---|
| CA-29 | **Entrega 4** (cambiado en la 0.24; PA-47; pendiente del escrito de Edwar). Alarmas de AWS sobre **producción** avisan por correo si el sitio se cae, si hay errores, si la base deja de responder o se acerca al límite de espacio o de conexiones, y si el gasto pasa del presupuesto. No queda registro de las direcciones visitadas; los errores, 30 días y solo para quien administra AWS y José (excepción al enmascarado, §10). Grafana y el servidor de pruebas, después | Por construir (verificación en el ensayo: provocar cada alarma). **Calendario del 2026-12-29: lo aprieta (CAL-25, CAL-30)** |

## Reglas que cambian

- **Reglas de negocio `RN-NN`:** ninguna. La spec exige que todo se comporte igual que hoy.
- **Constitución (0.10):** además de lo de abajo, la fila «Base de datos» dice MySQL y producción es
  MariaDB (PA-22); la herramienta de copia pide una excepción al principio IV (PA-23).
- **Constitución:** la enmienda de arriba (fila «Base de datos», principio VII y, según PA-08, una
  viñeta del VIII), solo si Edwar decide migrar. Lo decide Edwar.
- **DOC-32:** los cambios de la tabla de arriba. Lo decide Edwar.

**Documentación a corregir** (si Edwar decide migrar; no se editó nada):

- **`CLAUDE.md`:** «MySQL en local y en los servidores; las pruebas corren en SQLite»; la lección
  «SQLite deja pasar consultas que MySQL rechaza» (pasa a PostgreSQL y suma los bloqueos y el
  `Rule::exists(...)->where('col', false)`, que en PostgreSQL da error en vez de no encontrar); el
  checklist de producción (`pdo_mysql` → `pdo_pgsql`); y, cuando se fusione
  `chore/ci-runner-propio`, su sección «GitHub Actions» (la suite en PostgreSQL y en MySQL en los
  PR a `main`).
- **`docs/INICIO.md`:** stack, «Crear la base de datos» (comando de MySQL y `pdo_mysql`). Ya de paso:
  dice «No se usa `SoftDeletes`», y las derivaciones sí lo usan (RN-35).
- **`.claude/agents/arquitecto.md`, `backend.md` y `qa.md`:** dicen verificar contra MySQL.
- **`docs/prompts/`** (`PROMPT-PRUEBAS.md`, `PROMPT-DATOS-Y-HORARIOS.md`, `PROMPT-MEJORAS.md`):
  mencionan MySQL.
- **`.env.example`:** conexión y puerto de MySQL (lo hace el plan, es código).
- **`docs/architecture/`** (cuando exista): una ADR del cambio de motor.
- **Constitución, «Stack aprobado», fila «Ambiente»** (0.22): dice «Ubuntu + nginx + php-fpm
  (servidores)» y PA-02 decide Fargate. La enmienda propuesta solo toca la fila «Base de datos» y el
  principio VII. No se cambió.
- **`CLAUDE.md`, «Stack»** (0.22): dice «Almacenamiento local abstraído» y la entrega 3 lo lleva a
  S3. No se cambió.
- **`CLAUDE.md`, «Stack»** (0.23): dice «servidores: Ubuntu + nginx + php8.3-fpm» y José confirma que
  **producción usa Apache** (2026-12-27; lo comunica José). Falta saber si el servidor de pruebas es
  igual y si la fila «Ambiente» de la constitución, que dice nginx, debe cambiar. No se cambió.

## Contradicciones y riesgos

### Nuevo en la 0.31 (2026-12-30; lo comunica José)

Se anotan; **no se resuelven aquí.** El detalle está en «Calendario del 31 de diciembre».

- **Constitución** (stack y principio VII): producción en PostgreSQL y Fargate el viernes 1, sin las
  enmiendas (CAL-10, CAL-11). **Constitución VIII:** esta noche llega a `main` lo que solo se vio en
  pruebas con MariaDB (CAL-13, CAL-14).
- **`docs/context`:** RN-20, RN-25 y RN-33 siguen sin cumplirse hasta encender las tareas, que ahora se
  prueban después del corte (CAL-41). Ninguna regla cambia de texto.
- **Cambia CA-12 y CA-52** por decisión de José (CAL-41, CAL-42). También queda reemplazado el
  subdominio de prueba para el celular (§4-C y §4-E, de la 0.24).
- **Las dos críticas sin firma frenan el corte:** con la revisión en rojo el flujo no despliega, y
  añadir las firmas después es otra imagen (CAL-16, CAL-43). Registrar la revisión a mano permitiría
  ensayar, pero no abrir: CA-49 sigue igual.
- **§2.9:** José la puso el viernes 1 en la mañana, que ya no sirve para un corte el jueves. **Propuesta:**
  el jueves a las 15:00. Sin decidir.

### Nuevo en la 0.30 (2026-12-30; lo comunica José)

**0.31:** lo que abajo diga del corte el viernes o el sábado es del calendario anterior.

Se anotan; **no se resuelven aquí.** El detalle está en «Calendario del 1 de enero».

- **Constitución VI:** José había decidido no anunciar esta noche y lo cambió: **sí se anuncia**
  (CAL-37). Ya no es un choque.
- **Constitución (stack y principio VII):** producción pasaría a PostgreSQL y Fargate el sábado 2 sin las
  enmiendas (CAL-10 y CAL-11). La «libertad total» que José comunica no las nombra ni está en `fuentes/`.
- **Constitución VIII:** las entregas llegan a `main` sin haberse visto en un servidor de pruebas con el
  motor de producción (CAL-13 y CAL-14).
- **La pasada de archivos sin cron** cambia, hasta el corte, lo que dicen §4-A, CA-47 y CA-55 (CAL-27).
- **Sin decidir y que frenan:** la zona horaria (PA-12) el ensayo del jueves; PA-54, el ensayo con copia
  real hasta comprobar que RDS lo permite (propuesta, pendiente de José); las dos críticas, la imagen y la apertura (CA-49); PA-26, PA-55, PA-56 y PA-57, el
  corte.
- **Si el ensayo del jueves no sale bien, no hay fecha de corte.**

### Nuevo en la 0.29 (2026-12-30; lo comunica José)

**0.30:** lo que abajo diga del sábado o el domingo es del calendario anterior.

**Lo que abren los datos de AWS del mismo día. No se resuelve aquí:**

- **Riesgo para la noche del corte: Inspector cambia de un día para otro.** El 29 sumó 10 hallazgos,
  dos de ellos críticos. Una crítica sin aceptar **no deja abrir** (§4 y CA-49; plan §4.2 bis), y «una
  crítica no se acepta esa noche». La imagen del corte se revisa el día anterior: si ahí, o la noche del
  corte, aparece otra, hacen falta las dos firmas antes y otro cambio en `main`, o se mueve el corte.
  Lo que PA-55 no nombra sigue abierto.
- **Las dos críticas piden a Edwar hoy.** La aceptación «tiene que estar en main esta noche» y las
  críticas llevan su firma además de la de José. No consta que se le haya pedido ni que haya firmado.
  Sin eso, el flujo se detiene. No se ha dicho si las dos críticas tienen arreglo.
- **Hay altas que José no había anunciado que aceptaría.** En la 0.26 nombró `krb5` y `sqlite3`; el
  anticipo trae además `openssl`, `glibc` y `perl`. Las cuentas cuadran si los 10 nuevos son esas 8
  altas y las 2 críticas, sin contar `git` y `liberror-perl`, que la imagen de producción no trae
  (deducción, no lo dijo nadie). La lista de la imagen de producción lo confirma.
- **PA-51 y DOC-32 PA-18.** José contestó la cuenta y el presupuesto compartido; PA-18 espera que el
  presupuesto lo diga Edwar, y la parte de Documenta está sin confirmar. Si el sábado no se ha dicho
  que basta, no está claro que se pueda ensayar con datos reales.
- **El pico de conexiones se lee el domingo 3**, el día de la decisión y del corte. El plan lo pide
  antes de fijar la fecha (CAL-08), y una lectura de cuatro días puede no mostrar el pico de un día
  de mucho uso.

**Lo que abren las respuestas de la mañana. No se resuelve aquí:**

- **La prueba del viernes no corre los `rm` que están «sin probar».** «Probarlo antes del corte», en el
  guion, sube el paquete, lo abre en una carpeta aparte y borra esa carpeta. No ejecuta los borrados de
  la publicación sobre `public/build` (§2.9). Falta que José diga si con esa prueba quita la marca.
- **COR-08: «con la copia verificada» no es «confirmado que se sigue».** El plan y el guion lo fusionan
  cuando se confirma que no habrá vuelta. José puso otra condición: copia verificada, no antes del lunes
  4 y antes del primer cambio publicado. Si se fusiona y después hay vuelta atrás (hasta dos semanas),
  hay que revertirlo, como ya prevé el plan (§5.2).
- **COR-08 y las migraciones congeladas.** Su PR a `main` sale de `develop` y lleva todo lo que `develop`
  tenga. Si para entonces hay allí una migración que `main` no tiene, o cualquier otro cambio, ese PR no
  se puede fusionar sin romper «no entran migraciones a `main`» o el plan (§4.7). Mientras no se fusione,
  tampoco se puede publicar otra cosa.
- **El `down` y `up` solo tiene reserva hasta el viernes 1.** Si tampoco se puede ese día, no hay fecha y
  CA-19 lo pide antes del corte.

### Nuevo en la 0.28 (2026-12-29, tarde; lo comunica José)

Se registran las decisiones como José las dijo. Los choques **no se resuelven aquí**. **0.29:** las
respuestas del 30 cierran tres y dejan uno en parte, como se anota en cada uno.

- **La identidad de lectura ya no es solo de una vuelta real.** La 0.24 dice que «ese permiso se da
  **solo en una vuelta atrás, con José presente**»; ahora hay además una el sábado 2, sobre el bucket de
  pruebas (PA-50). Es un cambio de José sobre una decisión suya. Al aceptarla no dijo si tiene que
  estar presente. **Cerrado (0.29):** José estará presente.
- **COR-08 sin día.** Mientras no se fusione, una fusión a `main` después del corte no despliega sola en
  AWS y el flujo del servidor viejo sigue cambiando su código, aunque la marca frene lo demás. La
  aceptación de una vulnerabilidad que vaya en ese PR tampoco llega a `main` hasta ese día, y un flujo
  de AWS que se corra antes se detendría por ella (CA-49; plan §4.2 bis). **Cerrado (0.29):** va antes
  del primer cambio que se publique; las altas de la imagen van en su propia rama. Lo que abre la
  respuesta, arriba.
- **§2.9 sin probar y la fecha ya fijada.** El plan (§4.7) dice que ese camino va «probado antes del
  corte» y el guion, que sin esa prueba «no se fija la noche». José no puso día para probarlo. Hasta
  entonces, la vuelta atrás que dependa de publicar a mano no está comprobada. **Cerrado en parte
  (0.29):** se prueba el viernes 1, antes del corte; sigue «sin probar» hasta entonces, y la fecha ya
  estaba fijada.
- **El `down` y `up` del miércoles depende del despliegue de esa noche.** Si da problemas, pasa a otra
  noche sin fecha, y CA-19 lo pide antes del corte. **Cerrado (0.29):** pasa al jueves 31 o al viernes
  1, con su snapshot. PA-52 sigue valiendo: el calendario no crea ninguna base temporal con datos reales
  antes del sábado.

### Nuevo en la 0.26 (2026-12-28)

- **DOC-40 PA-04** (aprobada por Edwar el 2026-12-24, lo comunica José) dice «**Vaciarlo y borrarlo**, y
  anotarlo en `ensayo-cambios.md`». Los 203 archivos se borraron, pero **no se informa que el bucket de
  pruebas se haya borrado**, y esta spec lo sigue usando para los ensayos (§4-E; se borra al cerrar la
  vuelta atrás, C-10). Se anota; DOC-40 no se cambió. **0.29:** el 30 a las 8:06 a. m. quedó **vacío**
  (18 archivos, con constancia en el documento de AWS). Sigue sin borrarse.
- **La marca no frena todo el despliegue.** La condición «con la marca, ningún cambio» es del guion que
  despliega. Según la tarea COR-01, el flujo de GitHub **actualiza el código del servidor viejo antes de
  llamarlo**, y la marca no lo evita. Así, con la marca el guion no reabre el sitio ni migra, pero una
  fusión a `main` durante la vuelta atrás **sí cambiaría el código** del servidor viejo. La marca sola no
  lo impide. Para que el plan lo tenga presente.
- **Permisos de la tarea:** `PutObjectAcl` no está entre los que pide §4-A. Se conserva en el ensayo
  hasta probar una subida sin él.

### Nuevo en la 0.25 (2026-12-28): qué frena `main`

Edwar respondió por escrito (**F-16**). Quién ejecuta, los pasos de servidor y las fechas **no son texto
de Edwar**: lo comunica José.

**`main` sigue bloqueado hasta que se cumplan las dos:**

| Qué | Qué falta (F-16) | Quién y cuándo (lo comunica José) |
|---|---|---|
| **DOC-35** (contraseña personalizada) | **PWD-01, PWD-10 y PWD-12, en ese orden.** El guion está en `docs/AUTHENTIK.md`. Los pasos que piden administrador de Authentik, **juntos con Edwar**. Las llaves van directo al servidor, no por chat | La ejecuta **Brandon**; José hace los pasos de servidor (las llaves en cada `.env`). Previsto: PWD-01 el 28, PWD-10 el 29 y PWD-12 el 30 de diciembre |
| **DOC-37** (componentes libres) | **No se publica como está.** Espera CLI-06, CLI-07, los textos, la revisión de `qa` y la verificación en MariaDB y en Pruebas. Lo demás va en la siguiente versión de DOC-37 | Sin fecha |

- **Diferencia con lo que esta spec decía.** Desde la 0.22 decía que a DOC-35 le faltaban **PWD-10 y
  PWD-12**. F-16 nombra **tres**: falta también **PWD-01** (la configuración en Authentik), que en el
  `tasks.md` de DOC-35 ya figuraba como «Pendiente».
- **Los archivos de DOC-35 y DOC-37 no se cambiaron aquí:** los actualiza quien las ejecuta.
- **Las migraciones y el «hoy 4» del plan de las entregas 2 y 5 (§2.5).** De las 4 que la imagen trae y
  producción no tiene, **una es de DOC-35** (`2026_12_07_000001_debe_cambiar_password_en_users`), **una
  de DOC-37** (`2026_12_16_000001_componentes_creado_por_y_borrado`) y dos son de la entrega 1 de DOC-39
  (las de PostgreSQL del 2026-12-26). Por eso el número **depende de lo que publiquen DOC-35 y DOC-37**:
  - mientras producción no reciba nada, siguen siendo 4;
  - si `main` recibe de una vez lo que la imagen trae, pasan a 0;
  - el `plan-documentos.md` de DOC-37 trae además `2026_12_17_000001_componente_en_documentos` y
    `2026_12_22_000001_componente_obligatorio_en_documentos`, que no están entre las 4. F-16 no dice
    cuál es «la siguiente versión» ni las nombra. Si alguna llega a producción antes del corte, la
    imagen se reconstruye antes de copiar (plan §2.5).

### Nuevo en la 0.24 (lo comunica José, 2026-12-28)

**Contra lo escrito por Edwar.** José comunica que tiene la aprobación completa de Edwar; **nada de esto
está escrito por Edwar ni en `fuentes/`**, y PA-13 dice que prevalece lo escrito.

| Edwar escribió (cita) | Dónde está | La decisión nueva |
|---|---|---|
| «**En la cuenta de AWS aprobada** (después del concepto legal de DOC-32 PA-16 y de PA-18), **los hace Edwar** (tiene el acceso a producción).» | PA-10, 2026-12-18 | Los hace José y sin esperar el concepto. **DOC-32 PA-18 sigue en pie:** José no la levantó (PA-51) |
| «los ensayos con copia de producción se hacen en la cuenta de AWS aprobada, después del concepto legal de DOC-32 PA-16. Los hace Edwar, nunca en un equipo personal ni en un servicio externo, y las copias se borran al terminar, con constancia.» | «Decisiones», 2026-12-18 | Cambian «después del concepto» y «los hace Edwar». Lo demás se mantiene |
| «Sin el concepto de PA-16 no hay ensayo con copia de producción, y sin ensayo no hay corte» (texto de la spec que Edwar resolvió «como propone la spec») | PA-10 | Hay ensayo sin concepto. Lo del corte sigue abierto (PA-26) |
| «**PostgreSQL 18 en local, GitHub Actions, pruebas y producción**, la misma versión mayor en todos.» | PA-03, 2026-12-18 | Pruebas sigue en MariaDB hasta el corte y pasa a PostgreSQL esa semana (PA-40, PA-44) |
| «Edwar quiere nginx en producción, Redis, Docker y monitoreo» (registrado por DOC-32; no es cita textual de Edwar) | `infraestructura/spec.md`, «Problema» | Producción en AWS con Apache, sin Redis y con monitoreo mínimo de AWS (PA-34, PA-47, CA-29). **Pendiente del escrito de Edwar** |

**Los respaldos semanales del VPS, en Estados Unidos y con las tres aplicaciones juntas** (dato de
José, 2026-12-28). Se anota y **no se resuelve**:

- **§5 y CA-20 (lugares de la copia):** §5 pide que la copia solo vaya a lugares aprobados (PA-10) y
  que se borre al terminar. La base temporal que exista un jueves al mediodía queda además en el
  respaldo del proveedor unas dos semanas, un lugar que PA-10 no nombra, y el borrado no la alcanza.
  Como el respaldo es del servidor completo, va junto con `farmacia` y `sispam2`.
- **Concepto jurídico (PA-26, DOC-32 PA-16):** DOC-32 §4 dice que guardar en otro país datos y
  respaldos es una transferencia internacional y pide el concepto para la fase 3, que mira a AWS.
  Según este dato, **los datos de producción de hoy ya tienen respaldo en Estados Unidos**, sin
  mudanza de por medio. La viñeta que DOC-32 propone para el principio V (concepto antes de alojar
  respaldos fuera de Colombia) no está aplicada a la constitución.
- **Respaldo de la noche del corte:** si queda en el VPS un jueves al mediodía, también entra en el
  del proveedor.
- **Snapshots manuales** (antes del paso a `main` y antes del corte): son otra copia del servidor
  completo, un lugar que PA-10 tampoco nombra. Sacado con una base temporal con datos reales creada,
  la incluiría: por eso **no se saca entonces; las bases se borran antes** (PA-52; 0.28). José no
  dice dónde se guardan ni cuánto se conservan.

**Contra otros documentos, que no se cambiaron:**

- **DOC-32** (borrador): «La fase 3 no empieza sin ese concepto por escrito en `fuentes/`» (PA-16) y
  CA-21. Los ensayos empiezan sin él.
- **DOC-40** (§ de datos; José comunica que Edwar la aprobó el 2026-12-24): «DOC-32 PA-16 (Ley 1581)
  sigue en pie: ningún dato ni foto de producción va a AWS.» Los ensayos llevan datos y fotos.
- **PA-27** (excepción de la 0.21): los archivos del bucket definitivo quedan «sin que nadie los lea»
  hasta el corte. Para el ensayo se copian al bucket de pruebas, y eso los lee.
- **DOC-32 §4** (registros): pide enmascarar las cédulas y guardar de las visitas la ruta sin
  parámetros. En AWS los errores quedan sin enmascarar y no hay registro de visitas (§10).

**Choques con la constitución (no los resuelve esta spec; está por encima de ella):**

- **«Stack aprobado», fila «Ambiente»:** «Ubuntu + nginx + php-fpm (servidores)». La entrega 4,
  aprobada, construye Docker con Apache en Fargate. **La enmienda está propuesta y pendiente del escrito
  de Edwar** (P4-15).
- **«Stack aprobado», «Base de datos», y principio VII:** dicen MySQL. Las entregas 2 y 5, aprobadas,
  llevan producción a PostgreSQL. La enmienda sigue sin aplicarse.
- **Principio VIII** («`develop` despliega al servidor de pruebas y `main` a producción, por GitHub
  Actions»): una migración que no sea compatible con la versión en servicio se desplegaría **a mano, en
  mantenimiento**, con el flujo automático apagado (la decide José; la señala `qa`). Es la propuesta
  P4-22 del plan, aceptada. **Se reporta, no se resuelve.** Durante las dos semanas de vuelta atrás no
  aplica, porque las migraciones quedan congeladas.
- **Principio VIII, el paso de `main` a AWS (choque abierto):** COR-08 llega a `main` pasando por
  `develop` después del corte, pero **el disparo de `main` hacia AWS no se puede ver antes en pruebas**.
  El plan lo cubre con una prueba automática y corriendo ese despliegue a mano sobre `main` antes del
  corte; eso no es verlo funcionando en pruebas. **0.28:** COR-08 no se fusiona la noche del corte; el
  día lo decide José después.
- **Principio VIII, publicar un arreglo a mano (choque abierto):** durante la vuelta atrás, con la marca
  puesta en el servidor viejo (la que impide desplegar, COR-01), un arreglo se publicaría allí **a
  mano**, no por GitHub Actions. **Los dos choques se reportan, no se resuelven.**
- **Principio II** (la spec la aprueba Edwar): las entregas 4, 2 y 5 las aprueba José en su nombre, como
  la 1 y la 3.

**Reglas `RN`:** ninguna cambia ni se contradice. RN-20, RN-25 y RN-33 siguen sin cumplirse hasta que se
enciendan las tareas, como mucho una semana después del corte.

**Para que el arquitecto ajuste los planes:**

- **La imagen del ensayo 3 del 2026-12-28 sirve para copiar en el primer ensayo real** (rama
  `ensayo/aws-3`, sobre `714cf68`; las del ensayo anterior no servían): trae la conexión a los dos
  motores (`pdo_mysql` y `pdo_pgsql`); **no siembra datos de demostración por defecto**, solo si la
  tarea pide `SEMBRAR_DEMO=si` (`APP_ENV=local` solo hace falta para las fichas de Usuarios HC); al
  arrancar, lo único que hace es `migrate --force` y `storage:link`; y fuerza `APP_DEBUG=false`. (0.25:
  AWS la está construyendo con el zip; lo comunica José.) **En un
  ensayo con datos reales `SEMBRAR_DEMO` no se pone:** la copia se negaría y quedaría una cuenta de
  demostración junto a datos reales.
- **Ningún ensayo prueba** la copia desde la base viva con el usuario de solo lectura ni el
  mantenimiento largo del servidor viejo: los dos copian de un clon. **Tampoco la producción migrada
  por el despliegue, salvo que el ensayo 2 vaya después del paso a `main`** (ver el plan de las
  entregas 2 y 5).
- **El tramo entre AWS y el puente:** se le pregunta a AWS si puede ir cifrado; **si no, se acepta**
  dentro de la red privada. **0.29:** no puede ir cifrado sin cambiar la configuración de MariaDB
  (`have_ssl DISABLED`; lo comunica José, 2026-12-30), así que vale lo segundo.

### Nuevo en la 0.23 (2026-12-27; lo comunica José)

- **Datos reales sin concepto jurídico.** PA-40 y CMP-16 piden ensayos y mediciones «con datos
  reales» en AWS; §5, PA-10 (escrita por Edwar), PA-26 (abierta) y DOC-40 (solo demostración) no lo
  permiten todavía. No se contradicen en el texto, pero **lo decidido no se puede cumplir hasta que
  esté el concepto** (PA-45). La excepción de PA-27 es solo para los archivos en el bucket
  definitivo, sin que nadie los lea; no cubre la base ni el clon.
- **El servidor de pruebas en MariaDB hasta el corte** choca con lo que Edwar escribió el 2026-12-18
  (PostgreSQL 18 también en pruebas, PA-03) y deja sin ver en pruebas lo propio de PostgreSQL, antes
  y quizá después del corte (PA-44). CA-24 se cambió como pidió José; CA-29 sigue pidiendo Grafana
  para pruebas (PA-47).
- **`root` y la comprobación contra la base:** la copia protegida del guion no protege
  `archivos:verificar`, que vive en la carpeta web (PA-42). El registro y el candado, que estaban en
  la carpeta web, ya salieron de ella (ARC-13).
- **`root` lee lo que la web puede escribir:** la decisión impide que la web cambie lo que `root`
  ejecuta, no lo que `root` lee mientras dura la pasada. Podría llegar al bucket un archivo de `root`,
  incluida la llave. Sin resolver; a la espera de que José lo acepte (PA-43).
- **DOC-26 CA-14 y la decisión de PA-36:** no hay contradicción. El texto de CA-14 pide historial y
  que «sin motivo no se guarda una corrección»; no habla de un motivo mal formado ni de errores del
  servidor (eso lo protege el nombre de la prueba). Solo con una petición armada a mano cambia algo:
  sale el error de validación, también al llenar un campo vacío, que normalmente no pide motivo
  (DOC-26 CA-37).
- **Las tareas programadas, después del corte** (insumo de la entrega 4): RN-20, RN-25 y RN-33 siguen
  sin cumplirse hasta encenderlas (PA-48).
- **La alternativa del clon** permite ensayar sin la entrega 1 en `main`, contra lo que dice «Entrega
  1» («sin esta entrega en `main` no se puede ensayar la copia con datos reales»): valdría solo para
  el ensayo. El corte sigue copiando la base real.

**Nuevo en la 0.22 (2026-12-26). Datos para que José los vea; no son decisiones.**

- **Bloqueo del PR a `main`** (lo comunica José, «para que quede anotado»). En `develop` están
  DOC-35, al que le faltan PWD-10 y PWD-12 («no se fusiona a `main` sin esto»), y la entrega 1 de
  DOC-37 a medias. José ya le preguntó a Edwar. No se hace nada con eso. Mientras dure, la entrega 1
  de DOC-39 tampoco llega a `main`, y sin ella en `main` no se puede ensayar la copia con datos
  reales (§ «Entrega 1»).
  **0.25 (F-16):** Edwar respondió. A DOC-35 le faltan **PWD-01, PWD-10 y PWD-12** (aquí no se nombraba
  PWD-01) y DOC-37 no se publica como está (ver «Nuevo en la 0.25»). La frase sobre los datos reales es de
  la 0.22: desde la 0.24 el ensayo puede copiar de un clon sin esperar a `main`.
- **PA-36, hecha pero todavía no en `main`:** `composer audit` queda sin avisos (commit `c18af35`).
  Está fusionada en `develop` por PR, desplegada en el servidor de pruebas y probada a mano por José
  (2026-12-28). `main` sigue bloqueado (0.25: DOC-35 y DOC-37, F-16). Mientras no llegue a producción, el aviso alto de Filament
  sobre las acciones sigue allí. CA-49 no deja abrir en AWS con vulnerabilidades altas sin atender o sin aceptar por escrito, y
  siguen abiertos los 24 hallazgos altos de la imagen.
- **Riesgo: «En turno» en MariaDB, mientras producción siga en MariaDB.** En la medición de
  crecimiento (CMP-16), con 130.000 marcaciones (el volumen calculado a seis meses) la pantalla tarda
  **de 15 a 20 s** en MariaDB; en PostgreSQL, menos de 1 s al buscar y cerca de 1,5 s sin buscar. Con
  el volumen del corte (45.000 marcaciones), de 1,7 a 2,6 s en MariaDB. Si el corte se demora, la
  gente podría acercarse a esos tiempos en la pantalla de hoy. No se ha calculado cuándo. **José
  decide** si se atiende antes del corte (C-22). **0.23 (José, 2026-12-27): riesgo aceptado.** MariaDB
  sale en el corte; **si el corte pasara de febrero de 2027, se revisa.**
- **CMP-16 no tiene ninguna corrida válida.** Se midió dos veces, de tarde y de noche, y la regla del
  testigo, que no se cambió, descartó todas. **Las cifras son indicativas** (`tasks-entrega-1.md`,
  CMP-16). Se repite en las dos tandas: contar y paginar en una sola consulta baja documentos en
  PostgreSQL (más o menos a la mitad al corte y a un tercio a los seis meses) y los empeora en
  MariaDB; y documentos, a los seis meses, tarda unos 2 s en los dos motores al buscar con
  coincidencias (C-28). **0.23 (José, 2026-12-27): CMP-16 queda cerrada con cifras indicativas** y no
  se repite más en el equipo local. **La medición que decide se hace en el ensayo con datos reales en
  AWS** (PA-45, PA-46). Contar y paginar en una consulta, primera mejora después del corte (C-28).

**Rapidez de búsqueda: riesgo cumplido (0.21, 2026-12-26).** Nuevo en la 0.18: con volumen, dos
pantallas no cumplían el límite de 1 s (resultado de verificar PA-04). Con el criterio nuevo y el JIT
apagado, **con el volumen de producción cumplen todas las búsquedas** (ver «Resultados de la
verificación (CMP-12)»). Queda a la vista lo que sigue sobre el crecimiento. Las cifras de «Lo que se
sabía al decidir» son **anteriores a la decisión** y se leen contra el límite de entonces.

**Hecho a la vista: al corte, `documentos` tendrá más filas que las medidas con el ancho real**
(cálculo, con las 1.000 filas por día de «Medido en producción»). Pasa de 60.000 filas hacia el 2 de
enero de 2027 y llegaría al corte, en la segunda quincena de enero, con unas 73.000 a 89.000.
**Por encima de 53.462 documentos con filas del ancho real, no se ha medido.** La medición de
referencia, con 60.000 documentos inventados, **no cumple** en documentos (1559 ms con muchas
coincidencias y 2007 ms con pocas, con un ayudante), pero no difiere solo en el número de filas: sus
descripciones tienen unos 300 caracteres, y algunas llegan a 2000, y sus nombres llegan a 255; en
producción los máximos son 112 y 72. Como sus filas son más anchas que las reales, ese fallo no
predice por sí solo lo que pasará al corte. La decisión de José no cambia: el índice o el conteo en
una sola consulta se revisan después del corte (C-28, C-29). Es para que José lo vea; lo decide él.

**Decidido (José, 2026-12-26; lo comunica José; no está en `fuentes/`):**

- **El criterio de rapidez cambia** (PA-04, punto 2): como mucho 1 s, o como mucho un 20 % más que
  MariaDB en la misma medición.
- **JIT apagado solo para la cuenta de Documenta**, con el `ALTER ROLE` en la migración
  `2026_12_26_000002`, su prueba y la línea en la guía.
- **Contar y paginar en una sola consulta: ahora no.** Queda como candidato (C-28) y se decide con
  los volúmenes reales, en el ensayo con datos reales. José no quiere sumar código nuevo en
  documentos y auditoría para cerrar esta entrega.
- **`pg_trgm`: después**, con los volúmenes reales (C-29).
- **Se mide de nuevo en pantalla**, con el equipo libre, contra el criterio nuevo, con el
  volumen de producción y, como referencia de margen, con el inventado (PA-04, punto 2). Si no
  cumple, se detiene y se deja escrito. *Hecho (2026-12-26): cumple.*
- **Crecimiento** (más tarde el mismo día): `documentos` sube unas 1.000 filas por día, así que su
  búsqueda se duplica en dos meses en cualquier motor. El índice (`pg_trgm`) o el conteo en una
  sola consulta **se revisan después del corte** (C-28, C-29).

**Lo que se sabía al decidir:**

Medición de CMP-12 (código final, commit `e665cb1`): pantalla completa, peor de tres y peor término,
sobre **datos inventados, no de producción** (60 000 documentos y 250 000 filas de auditoría). En
PostgreSQL 18 se midió con un ayudante (un segundo proceso que ayuda en la consulta), con un solo
proceso y sin límite; MariaDB 10.11, el motor de hoy, va como referencia. En milisegundos (1000 ms
son 1 s):

| Pantalla | PostgreSQL, un ayudante | PostgreSQL, un solo proceso | PostgreSQL, sin límite | MariaDB |
|---|---|---|---|---|
| Documentos y carpetas | **1419** | **1266** | **1396** | 901 |
| Auditoría | 970 | **1291** | **1011** | **1151** |

- **El peor caso de auditoría es un término con pocas coincidencias** (12 filas de 250 000):
  PostgreSQL recorre hacia atrás el índice de fechas esperando llenar la página. La medición anterior
  no lo probaba; ahora cada pantalla se mide con tres términos (ninguna, muchas y pocas
  coincidencias), salvo componentes, que solo tiene 6 filas y no tiene el de pocas. El de pocas
  (de 5 a 20 filas) se midió en todas las demás listas: ese recorrido hacia atrás solo apareció en
  auditoría. Documentos pasa de 1 s también con muchas coincidencias.
- **MariaDB también pasa de 1 s en ese caso** de auditoría (1151 ms). En documentos queda por debajo
  (901 ms).
- Las demás pantallas quedan por debajo de 0,53 s en PostgreSQL. En MariaDB, «En turno» tarda
  4762 ms; según el plan, no lo causa la búsqueda.
- *Antecedente (CMP-06, superado):* documentos 1345 ms y auditoría 1138 ms en PostgreSQL; 1046 y
  974 ms en MariaDB.
- **Recomendación del arquitecto antes de la decisión** (`plan-entrega-1.md` §4, «Decisión pendiente
  de José: rapidez con volumen»), juntar dos cambios:
  - contar y paginar en una sola consulta (solo en PostgreSQL), apartando primero las
    coincidencias;
  - apagar el JIT (PostgreSQL prepara cada consulta antes de correrla, y aquí eso cuesta más de lo
    que ahorra) solo para la cuenta de Documenta. La propia cuenta puede hacerlo y no toca a PQRSD.
- Con las dos, las consultas de las dos pantallas quedan entre 0,40 y 0,48 s. **En pantalla
  completa no se han medido.**
- Esas cifras son con un ayudante; con un solo proceso, la auditoría llega a 0,58 s, y la pantalla
  completa sumaría unos 0,1 s (calculado).
- **`pg_trgm`** (índices de búsqueda, que piden otra extensión) **no hace falta** con este volumen.
  Si algún día se indexa: `unaccent()` no es inmutable y en RDS no se le puede cambiar esa marca;
  haría falta una función propia, inmutable, que llame a
  `public.unaccent('public.unaccent', texto)` (0.20; lo comunica José).
- **La salida más pequeña que propuso el arquitecto** sin contar y paginar en una sola consulta era
  apagar el JIT **y además** que la página de auditoría no usara ese índice de fechas: cumplía el
  límite de entonces con poco margen, y solo se midió en las consultas, no en pantalla. **José
  decidió apagar el JIT**; del índice de fechas no dijo nada.
- CMP-12 no se daba por cumplida en este punto hasta que la nueva medición cumpliera el criterio.
  Lo cumple (2026-12-26).

**Nuevas en la 0.10** (ninguna resuelta):

- **Copia de producción en AWS antes del concepto jurídico** (PA-25, PA-26): contradice DOC-32 PA-16
  y CA-21, esta spec (§5, PA-10, CA-20) y DOC-40. **0.21:** José ratificó la copia de los archivos
  y aceptó que se queden hasta el corte, con fecha límite 2027-03-31 (PA-25, PA-27); el mensaje
  escrito de Edwar sigue pendiente para `fuentes/`, los textos citados no se han cambiado y PA-26
  sigue abierta.
- **DOC-32 dice EC2, MySQL y archivos en disco;** F-15 y el ensayo, Fargate, PostgreSQL y S3 (PA-20).
- **Producción es MariaDB**, no MySQL (constitución «Stack aprobado» y VII; DOC-32) (PA-22). Todo lo
  que se verificó «contra MySQL» en el piloto no está probado contra MariaDB.
- **La herramienta de copia no audita** (constitución IV) (PA-23).
- **Descargas sin auditoría desde antes** (constitución V) (PA-31).
- **El cron no corre en producción:** RN-20, RN-25 y RN-33 no se cumplen desde el 11-nov (PA-32).
- **Constitución VIII:** el clon de AWS no es «pruebas» y la imagen del ensayo no salió de GitHub
  Actions (PA-28, PA-35). **0.21:** PA-28 resuelta: cada entrega pasa por el servidor de pruebas con
  los archivos en disco, así que **lo propio de S3 no se ve funcionando allí**, solo en el ensayo de
  AWS. PA-35 sigue abierta.
- **F-15 no excluye el registro de migraciones** de la réplica (§3 bis). Sin efecto desde la 0.11:
  no hay réplica, y la herramienta de copia ya lo excluye.
- **(0.11) Quién aprueba.** José comunica que Edwar le dio aprobación completa de DOC-39 y que las
  decisiones las toma él. `CLAUDE.md` y la constitución (principio II) siguen diciendo que la spec
  la aprueba Edwar, y PA-13 que prevalece lo escrito. No está en `fuentes/`.
- **(0.11) El cron apagado en el VPS** (PA-32) mantiene sin cumplirse RN-20, RN-25 y RN-33. **0.22:**
  José confirma que sigue apagado; no dice hasta cuándo.
- **(0.11) Los datos se apartan de F-15** (copia única, sin DMS), que José había comunicado que
  Edwar quería seguir (PA-01).
- **F-15 pide construir la copia inversa;** la herramienta del piloto ya copia en los dos sentidos,
  se probó en el piloto de PostgreSQL a MySQL y, en la entrega 1, de PostgreSQL a una MariaDB recién
  migrada con datos de demostración (CA-38). Con datos reales y con archivos no se ha probado.
- **Tres cambios la misma noche** (motor, proveedor y archivos): si algo falla, cuesta saber cuál.
- **El binlog vive en un MariaDB compartido** y el reinicio del 24-dic no tiene causa confirmada.
- **La brecha de archivos crece** unos mil por día mientras no esté instalada la pasada nocturna.
  Después, lo de cada día queda solo en el VPS hasta la noche (0.22; P-5).

**Anteriores:**

- **Constitución, «Stack aprobado» y principio VII:** dicen MySQL. Esta spec propone la enmienda y
  no modifica `constitution.md`. Edwar la aprueba.
- **Lo comunicado de palabra frente a lo escrito (resuelta en la v0.4):** Brandon comunicó el
  2026-12-17 «migrar a PostgreSQL con AWS, de inmediato»; Edwar escribió ese mismo día «Este piloto
  no aprueba la migración ni su fecha». Prevalece lo escrito: desde la v0.4 la spec dejó de dar la
  migración por decidida (PA-13). Se decidió después, en la 0.22 (PA-01).
- **DOC-32 (Borrador v0.6):** Edwar decidió el 2026-11-23 RDS para MySQL y PostgreSQL después
  (PA-10, PA-11, PA-24), y DOC-32 lo sigue diciendo. Edwar escribe ahora que en AWS ya hay un RDS
  PostgreSQL: no se sabe si hay también uno de MySQL ni para qué ambiente es el de PostgreSQL
  (PA-03). Que exista dice que ya hay cuenta de AWS; a nombre de quién y con qué presupuesto sigue
  en DOC-32 PA-18, y llevar datos personales allí sigue esperando el concepto jurídico de DOC-32
  PA-16 (§5). Esta spec no da esas preguntas por resueltas.
- **Constitución VIII («nunca se edita una migración ya desplegada»):** si alguna migración no
  corre en PostgreSQL, choca con esta regla. PA-08 propone cómo cumplirla.
- **Constitución VII («todas las pruebas pasan antes de fusionar»):** hoy no lo verifica ninguna
  máquina; con esta spec, GitHub Actions lo hace en los PR a `main`. En los PR a `develop` sigue
  dependiendo de correr la suite en local, y las pruebas que solo corran en PostgreSQL no las corre
  SQLite (PA-15).
- **La razón de DOC-32 para no cambiar el motor la misma noche** sigue en pie si no se prueba antes.
  Es una de las cosas que Edwar pesa en PA-01 con el resultado del piloto.
- **Dos motores a la vez durante semanas:** todo cambio debe funcionar en SQLite, MySQL y
  PostgreSQL hasta el corte. Es más trabajo para cada tarea de DOC-26, DOC-27, DOC-33, DOC-34,
  DOC-37 y DOC-38.
- **Fallos que solo se ven en PostgreSQL:** CA-10, CA-30 y CA-40 solo pueden fallar en ese motor.
  Hasta que las pruebas corran en PostgreSQL de forma automática (CMP-13), una regresión ahí solo
  se ve corriendo la suite a mano en PostgreSQL.
- **Calendario:** fiestas de fin de año, cuatro funcionalidades en construcción y la mudanza en
  enero (PA-14).
- **SISPAM en el mismo VPS de producción** (`docs/context/project.md`): DOC-32 no lo menciona. La
  vuelta atrás y la baja del servidor viejo (DOC-32 C-02) deben tenerlo en cuenta (PA-09).
- **Lo que hoy fallaría en PostgreSQL** (ver «Lo encontrado en el código» y «Resultado del piloto
  local»): crear casos de derivación y de Seguridad CCTV, la carga masiva, desactivar una sede,
  atender una derivación, la analítica de supervisión, el mensaje de ficha repetida en Usuarios HC,
  un tiempo en calle de 65 535 y una dirección mal escrita. Ninguna prueba lo detecta hoy porque
  corren en SQLite. En la rama de ensayo todo eso ya funciona (arreglos A a D y J), pero no está en
  `develop`: hasta que se rehaga por el flujo normal, sigue siendo cierto en el código que se publica.
- **Los arreglos de la rama de ensayo frente a la regla escrita del piloto:** Edwar escribió «No
  arregles el código todavía. Si necesitas un cambio mínimo para seguir probando, déjalo solo en la
  rama de ensayo y anótalo». La rama tiene diez arreglos (A a J), algunos más que mínimos: una
  herramienta de copia, Documenta en Docker y un flujo de GitHub. Brandon comunicó el 2026-12-17
  que Edwar los autorizó, y **Edwar lo dejó por escrito el 2026-12-18** (sección «Decisiones»):
  los diez, solo en esa rama. Ninguno sale de la rama de ensayo sin su decisión.
- **La intercalación que ignora mayúsculas y tildes (arreglo D) trae reglas propias:**
  - en las columnas que la llevan, PostgreSQL **no admite `ILIKE` ni expresiones regulares**. El
    código hoy no los usa; un `LIKE` normal ya ignora mayúsculas y tildes, pero es muy lento;
  - **toda columna de texto nueva necesita la intercalación** (salvo las excluidas en CA-36); sin
    ella, esa columna vuelve a distinguir mayúsculas y tildes, y las pruebas en SQLite no lo notan;
  - según las notas de versión de PostgreSQL, `LIKE` funciona con esta clase de intercalación
    desde la versión 18 (se confirma en el plan). Si el RDS que ya existe fuera de una versión
    anterior (PA-03), un `LIKE` sobre esas columnas fallaría;
  - **un `LIKE` directo sobre esas columnas es mucho más lento** (PA-04, resuelta): **toda búsqueda
    nueva debe pasar por el punto común**. Ni las pruebas en SQLite ni los datos de demostración
    muestran la lentitud: se mide con volumen (CMP-12).
- **Los vacíos al ordenar:** MySQL pone los datos vacíos al principio al ordenar de menor a mayor, y
  PostgreSQL al final (al revés de mayor a menor). Todo orden nuevo sobre una columna que admite
  vacíos debe dejarlos donde están hoy. Ya pasó una vez, con consecuencias graves: al rehacer la
  numeración de los casos para PostgreSQL (arreglo A), el siguiente caso salía DC-001; lo encontró
  QA y lo arregló J. El código de hoy no tiene ese fallo: toma el número más alto con `max`, que no
  cuenta los vacíos en ningún motor.
- **Los empates de orden se resuelven siempre con el número de identificación (`id`)** (arreglo I):
  cada motor desempata a su manera, y en una lista por páginas una fila en el borde puede salir dos
  veces o ninguna.
- **El límite de conexiones:** PostgreSQL admite 100 por defecto (MySQL, 151; en RDS depende del
  tamaño). Con todas ocupadas, todas las pantallas dan error del servidor, también la de entrar. Los
  procesos de PHP, el cron y la cola deben quedar por debajo del límite, o se pone un agrupador de
  conexiones (piloto, sección 5, caso 9). Es un ajuste obligatorio del servidor. **La cuenta**
  (guía de despliegue, 2.3): con `pm.max_children = 20`, cada servidor de la aplicación usa hasta
  30; con 25 % de margen y las 3 que guarda PostgreSQL, `max_connections` debe ser al menos 41 si
  cada ambiente tiene su base, o 79 si pruebas y producción comparten la instancia. Las 100 por
  defecto alcanzan. **No cabe** Apache con `mod_php` y sus 150 procesos por defecto: hoy no se sabe
  cuál de los dos atiende producción (DOC-32 PA-04). El pico real se confirma en la MySQL de
  producción (`Max_used_connections`). **0.23:** producción usa Apache (lo comunica José); no se sabe
  si con `mod_php` o con php-fpm. En AWS el servidor será otro (§4-C).
- **Cuenta de demostración del `DatabaseSeeder`:** pendiente de la confirmación de Edwar, que la
  revisa en producción el 2026-12-18 (la guía de despliegue, trampa 3, deja claro que el corte nunca
  siembra). Esta spec no anota el resultado ni datos de la cuenta. Spec aparte: C-06.
- **Pruebas de MySQL que fallaban en `develop` sin que nadie lo notara:** 6 de Usuarios HC y 1 que
  fallaba a veces (arreglo J). CA-21 y CA-28 piden que la suite de MySQL pase en cada PR a `main`;
  hoy nadie la corre de forma automática, y esto muestra que correrla a mano no basta.
- **Migraciones que solo actúan en PostgreSQL** (arreglos C y D): en un servidor con MySQL «corren»
  sin hacer nada, pero quedan anotadas como hechas. Si se copiara ese registro a PostgreSQL, la base
  nueva quedaría sin la intercalación. Por eso la base de PostgreSQL se crea siempre con las
  migraciones y la tabla de migraciones no se copia (guía de despliegue, «Trampa 1»).
- **§3 frente a la herramienta de copia (resuelta en la v0.5):** la primera versión de la
  herramienta del piloto copiaba también la cola de trabajos, y §3 dice que no se copia. Se ajustó
  la herramienta (arreglo H), no la spec: deja fuera `jobs`, `job_batches` y `failed_jobs`. Si el
  origen tiene trabajos pendientes, no copia nada y pide dejarlos terminar, para no perderlos en
  silencio; los fallidos se avisan y quedan en la base de origen. La aplicación hoy no pone
  trabajos en la cola (ninguno en el código), así que en la práctica esas tablas están vacías.
- **Bloqueos mutuos al numerar casos y al desactivar sedes** (salieron de construir y revisar la
  entrega 1; lo comunica José, 2026-12-25). La forma de numerar que seguía al piloto podía trabar a
  quien registra un caso con quien atiende el último, y en PostgreSQL la desactivación de una sede
  podía hacer perder un egreso. El diseño cambió (`plan-entrega-1.md` §2, paso 1) sin cambiar lo que
  pide CA-09. En MariaDB queda la forma de hoy, con reintento al numerar. Lo de sedes que sigue
  pasando en MariaDB es C-17. **Medido por `qa`:** en MariaDB, con dos registros a la vez no hubo
  ningún error; con tres o más pueden salir errores 500 incluso con tres intentos. **Riesgo aceptado**
  (José, 2026-12-26; lo comunica José): CA-09 pide dos a la vez y se cumple (0 de 60).
  **Cifra nueva, para que José la vea (verificación de CMP-12, 2026-12-26):** en MariaDB, con cinco
  a la vez saliendo juntos (una barrera común los suelta en el mismo momento), **68 de 180 terminan
  con error `1213`** (derivación, 33 de 90; CCTV, 35 de 90). Con tres a la vez, 0 de 108; con dos,
  0 de 120: en esta verificación el error se vio con cinco, no con tres. Reemplaza el ejemplo
  anterior de `qa` (8 de 30 con cinco a la vez).
  **José lo mantiene aceptado** con esta cifra (38 %) (0.21; 2026-12-26; lo comunica José), porque
  con dos o tres a la vez no falla, hoy producción tiene un solo intento y en PostgreSQL no falló
  ninguno.
  **En PostgreSQL, 0 errores:** 600 intentos de cinco a la vez; 180 en la serie de cinco a la vez
  con barrera común (la misma que dio 68 de 180 en MariaDB); y 108 con tres.
  **La condición que puso José para PostgreSQL se cumple.**
- **Carga masiva de casos, si se reabre:** cerró el 2026-11-30 (`config/repositorio.php`). Si se
  vuelve a abrir, en MariaDB registrar un caso y atender el último esperan mientras dure el lote,
  como pasa hoy.

## Decisiones

**José, 2026-12-30, cerca de las 11:15 a. m.** (0.31; decisión suya, él la comunica; no está en
`fuentes/`; el texto completo, en «Calendario del 31 de diciembre»):

- Corte el **jueves 31 desde las 22:15** si el ensayo sale limpio; si no, el viernes 1.
- Un solo ensayo con copia real, el jueves de 7:00 a. m. a 2:00 p. m., con el de la imagen dentro.
- **Las tareas programadas se prueban después del corte, antes de encenderlas.**
- **No se usa `documenta-ensayo`:** entra por el archivo `hosts` y **el celular se prueba la noche del
  corte**.
- Esta noche: `develop` a `main`, `down` y `up`, variables de GitHub y el flujo de AWS solo construyendo.

**José, 2026-12-30, antes** (0.30; decisiones suyas, él las comunica; no están en `fuentes/`; las fechas
que traen quedaron reemplazadas por las de arriba):

1. **PA-37:** «la decido yo. Gasto de Documenta, unos US$138 al mes con balanceador propio; conexiones,
   100 producción y 60 ensayo.»
2. **PA-51:** «cuenta a nombre de "Comite de Estudios Medicos"; presupuesto de US$750 al mes compartido.»
3. **PA-54:** «la propuesta de AWS: apagar esos registros solo para las cuentas de Documenta. Si RDS no lo
   permite, vuelvo a decidir.»
4. **P4-17:** «dos tareas web de 1 vCPU y 8 GB; se abre con una.»
5. **Fotos del ensayo:** «sí van las reales al bucket de pruebas, el jueves al mediodía, y se borran con
   sus versiones al terminar.»
6. **PA-43:** «acepto el riesgo de la pasada como root para estos días. No se programa en cron antes del
   corte: instalo el guion el jueves y lo corro a mano el jueves y en la ventana.»
7. **§2.9 y COR-08:** «§2.9 se prueba el viernes 1 en la mañana. COR-08, después del corte.»
8. **Aviso:** «Esta noche no se anuncia versión por la campana. El aviso que sale es el del mantenimiento
   del viernes, y sale el jueves.» **Cambiada cerca de las 11 a. m. en lo de esta noche (10).**
9. **PA-55, PA-56 y PA-57:** «te las respondo mañana.»
10. **Aviso de la versión** (cambia la 8): «Constitución VI: tienes razón, esta noche sí se anuncia la
    versión por la campana. Prepara la sección del CHANGELOG con el número que va a calcular deploy.sh, en
    el último PR a develop.» El aviso del mantenimiento del viernes sigue saliendo el jueves: son dos.
11. **Vulnerabilidades:** José firma sus 27 líneas con fecha 2026-12-30. Las 2 de Edwar **no se
    escriben**: se le pide respuesta escrita y, si a las 3 p. m. no la tiene, dirá si se cambia la regla.
    CA-49 no cambia.
12. **Dockerfile:** pidió quitar esta noche `linux-libc-dev` de la imagen, en la rama de la aceptación.
    **Construido y revisado** (commit local `11a3b45`), como las 27 líneas de José (`2f6b38a`); falta que
    lleguen a `develop`. Las 2 de Edwar siguen pendientes.
13. **Orden de hoy en `develop`:** «primero feature/doc39-decisiones-del-30, después el PR de documentos
    de Brandon (DOC-35 y DOC-37, hacia las 5 p. m.) y de último» el de vulnerabilidades. Con los tres, la
    versión prevista es la **v2.38**.
14. **CHANGELOG:** la sección de la versión lleva solo lo que se publica esta noche; Usuarios HC e
    Ingresos y egresos siguen en «Sin publicar».

**José, 2026-12-30, por la mañana** (lo comunica José; no está en `fuentes/`):

- **Correo con espacio en el Excel:** «Espacio al final del correo en el Excel de personas: no ahora.
  Anótalo como candidato para la siguiente versión, junto a DOC-37.» (C-32)
- **§2.9:** «la pruebo el viernes 1, como dice el guion: en el VPS, en la carpeta aparte y sin tocar el
  sitio. Hasta entonces sigue «sin probar».»
- **`down` y `up`:** «Si el despliegue de esta noche falla, el down y up pasa al jueves 31 en la noche,
  con su propio snapshot; si no se puede, al viernes 1.»
- **PA-50:** «Sí, voy a estar presente el sábado cuando AWS cree la identidad temporal.»
- **COR-08:** «COR-08 va después del corte, con la copia verificada y antes del primer cambio que se
  publique. No antes del lunes 4.»

**Hechos** (2026-12-30): `main` está en `3db988b` (PR 127, Livewire 4.4.14, publicado el 29 en la noche)
y `develop` en `ef08a0f` (PR 128, 129 y 130). Los datos de AWS y del servidor actual del mismo día,
en §4, «Datos del 2026-12-30». De ellos es decisión de José: el plan B de quitar `perl` **no se hace
todavía**. Las dos críticas **no están aceptadas**. Quedaban para la tarde PA-43, PA-54 a PA-57 y P4-17 (lo respondido, arriba).

**José, 2026-12-29, por la tarde** (lo comunica José; no está en `fuentes/`):

- **PA-52:** «acepto la propuesta. No se saca snapshot mientras exista una base temporal con datos
  reales; se borran antes.»
- **PA-53:** «sí, el down y up lleva snapshot. Lo hago el miércoles 30, después de comprobar el
  despliegue a main y con el mismo snapshot de esa noche, sin bases temporales. Si el despliegue da
  problemas, ese ensayo pasa a otra noche con su propio snapshot.»
- **PA-50:** «acepto la identidad temporal de solo lectura sobre el bucket de pruebas, para el sábado 2.
  La crea AWS ese día, la llave va directo al VPS y se borra el mismo día, con constancia.»
- **Vulnerabilidades y COR-08:** «La aceptación de una vulnerabilidad sí puede ir en el PR de COR-08.
  COR-08 no se fusiona la noche del corte; el día lo decido después.»
- **§2.9 del guion (los `rm`):** «Esa parte queda marcada como «sin probar» hasta que yo la pruebe.»

**José, 2026-12-29** (lo comunica José; no está en `fuentes/`): el corte pasa a la noche del domingo 3
de enero de 2027; si el ensayo no sale bien, al domingo 10. **Se recorta:** un ensayo real en vez de
dos, y el servidor de pruebas pasa a PostgreSQL después del corte. El texto completo y lo que incumple
o aprieta, sin resolver, en «Calendario del 3 de enero» (desde la 0.30, «Calendario del 1 de enero»,
con la fecha nueva).

**Edwar, 2026-11-23 (registradas en DOC-32):**

- Documenta se muda a AWS, región Ohio (`us-east-2`), probablemente en enero de 2027.
- En AWS: EC2 con Docker y RDS para MySQL; PostgreSQL se evaluaría después de la mudanza.

**Edwar, 2026-12-17, por escrito** (`piloto-local.md`, rama `eduDev`, commit `26aa203`; prevalece
sobre lo comunicado de palabra ese mismo día):

- **Piloto local, ya:** «Queremos saber qué pasaría si migramos, incluso en los peores casos».
  **«Este piloto no aprueba la migración ni su fecha»**, y no toca la entrega del lunes 21.
- **Reglas del piloto:**
  - todo en el equipo de Brandon, con PostgreSQL 18 en Docker y datos de demostración; **nunca con
    una copia de producción**;
  - en la rama `ensayo/postgresql`, sacada de `develop`, que no se fusiona ni lleva PR;
  - sin usar «Desplegar» en GitHub con esa rama (reemplazaría el sitio de pruebas);
  - **sin conectarse al RDS de AWS**;
  - sin arreglar el código todavía: un cambio mínimo para seguir probando queda solo en la rama de
    ensayo, anotado.
- **En AWS ya hay un RDS PostgreSQL** (PA-03).
- **El orden de la mudanza** (motor primero en pruebas, o junto con AWS) **lo decide Edwar con el
  resultado del piloto** (PA-01).
- **Las pruebas en GitHub van solo en los PR a `main`** (§7, PA-07; `develop`, PA-15).
- El resultado del piloto se entrega en la tabla «Resultado del piloto local», al final de esta
  spec, incluido lo que no se alcance a probar, y se revisa la semana del 21 de diciembre.
- Esta spec pasa a ser **DOC-39**: DOC-35 ya es «Contraseña personalizada».

**Comunicado de palabra por Brandon, 2026-12-17** (Edwar no lo escribió; no son decisiones
mientras no las escriba o las ratifique al aprobar esta spec, PA-13):

- Migrar a PostgreSQL con AWS, **de inmediato**. Lo escrito el mismo día lo acota: lo inmediato es
  el piloto; la migración y su fecha, según su resultado (PA-01).
- PostgreSQL 18 en todos los ambientes. El piloto de Edwar usa esa versión; la del RDS que ya
  existe se confirma en PA-03.
- Se le comunicó a Brandon que Edwar autorizó los cambios de código en la rama de ensayo: **lo
  dejó por escrito el 2026-12-18** (bloque siguiente).

**Revisión del resultado del piloto, 2026-12-18** (texto que recibió Brandon):

- Da el piloto por aprobado, con pendientes: el recorrido a mano, la autorización escrita (ya
  escrita, ver el bloque siguiente), la cuenta de demostración, el límite de conexiones, la
  sección 2 y el orden de los arreglos.
- Si se migra, los arreglos A a J **se rehacen por el flujo normal** (spec, plan, tareas, QA); no
  se pasan tal cual. Primero la numeración con vacíos (J) y el retiro de los avisos al atender una
  derivación (B). El orden propuesto está al final de «Resultado del piloto local».
- C-05 lo toman en DOC-37.
- Siguen siendo de Edwar: PA-01, PA-03 y PA-10 (las tres, tratadas el 2026-12-18 en el bloque
  siguiente).

**Edwar, 2026-12-18, por escrito:**

- **Autoriza los arreglos A a J de `ensayo-cambios.md`, solo en la rama `ensayo/postgresql`**,
  nombrados uno por uno (los títulos son los de «Arreglos en la rama de ensayo»):
  - **A** · Numerar los casos (derivaciones, Seguridad CCTV y carga masiva) y contar las personas
    dentro de una sede sin pedir el bloqueo junto con el conteo.
  - **B** · La analítica de supervisión, el retiro de los avisos al atender una derivación, las
    direcciones mal escritas que dan «No encontrado» y el mensaje de documento repetido en Usuarios HC.
  - **C** · Los números «sin signo» (migración que solo actúa en PostgreSQL).
  - **D** · Buscar, repetir y ordenar sin distinguir mayúsculas ni tildes (migración que solo actúa
    en PostgreSQL).
  - **E** · «Pruebas»: el ajuste en la preparación de las pruebas para que la suite completa no se
    corte a los 300 s en Windows. En la bitácora esa fila no lleva letra (está entre D y F).
  - **F** · Documenta en Docker con PostgreSQL 18.
  - **G** · El flujo «Ensayo PostgreSQL 18» en GitHub y el candado para que «Desplegar» no corra
    desde esta rama.
  - **H** · La herramienta de copia `php artisan datos:copiar`, de ida y de vuelta.
  - **I** · El número de identificación como último criterio de orden, en 11 controladores.
  - **J** · Lo que encontró QA: la numeración con vacíos, la dirección del archivo de una
    derivación mal escrita y las pruebas que fallaban en MySQL.
- **Alcance:** sin fusión ni PR, sin datos de producción, sin conectarse al RDS y sin usar
  «Desplegar». Si se migra, se rehacen por el flujo normal (spec, plan, tareas, QA) antes de llegar
  a `develop`. Lo que cambia la rama frente a su base en `develop` (`047f609`): 52 archivos, con
  2 773 líneas nuevas y 44 quitadas. De la aplicación son 26 archivos y 989 líneas: la herramienta
  de copia (H) suma 694, las dos migraciones que solo actúan en PostgreSQL (C y D) 186, y el resto
  son 22 archivos y unas 110 líneas. Además, 16 archivos de pruebas (858 líneas) y 10 que solo usa
  el ensayo (Docker, GitHub y documentación, 926 líneas). Las cifras de 151 archivos y unas 10 800
  líneas comparan con `main`, que todavía no tiene lo que ya está en `develop`.
- **PA-03, resuelta:** PostgreSQL 18 en local, GitHub Actions, pruebas y producción. La versión, la
  región y el uso del RDS que ya existe los lee Edwar en la consola de AWS, sin conectarse a la
  base. Si no es la 18 o no está en `us-east-2`, decide antes del primer ensayo.
- **PA-10, resuelta como propone la spec:** los ensayos con copia de producción se hacen en la
  cuenta de AWS aprobada, después del concepto legal de DOC-32 PA-16. Los hace Edwar, nunca en un
  equipo personal ni en un servicio externo, y las copias se borran al terminar, con constancia.
- **PA-01 sigue abierta:** la decide Edwar la semana del 21 de diciembre de 2026, con el piloto
  completo, incluido el recorrido a mano de Brandon.
- **Cuenta de demostración del seeder:** la revisa Edwar en producción el 2026-12-18; está
  pendiente de su confirmación (ver «Contradicciones y riesgos»).
- **Límite de conexiones:** las lecturas y la regla (si el pico pasa de 20, el límite es pico × 1,5)
  están en la guía de despliegue, 2.3, en la rama de ensayo.

**Aprobación y decisiones del 2026-12-25 (lo comunica José; no están en `fuentes/`):**

- **Edwar le dio a José aprobación completa de DOC-39, y las decisiones las toma José.** Se relaciona
  con PA-13 (prevalece lo escrito sobre lo dicho de palabra), que queda como está.
- **José:** los datos pasan con una copia única en la ventana del corte (`datos:copiar`, arreglo H),
  sin réplica con DMS (PA-24; antes, C-11).
- **José:** el cron sigue apagado en el VPS; se decide junto con las miniaturas al revisar las
  entregas 3 y 4 (PA-32, C-14).
- **José:** C-12, C-13 y C-14 pasan a criterios o preguntas abiertas en esa misma revisión de las
  entregas 3 y 4.
- **José:** el tamaño de envío es el de esta spec, **150 MB por tanda** (§4-A; C-15).
- **José: acepta las propuestas de PA-04, PA-05, PA-06, PA-07, PA-08, PA-21, PA-22 y PA-23**, con
  tres precisiones: el arquitecto parte de la técnica del arreglo D salvo que haya una razón para
  cambiarla (PA-04); la suite y `datos:copiar` se corren contra MariaDB 10.11 antes de `main`, sin
  tocar la constitución (PA-22). *PA-04 se reabrió y se resolvió el 2026-12-26 (abajo).* Y la copia no audita, con constancia de cada copia (fecha, quién y
  filas) en el historial de esta spec (PA-23).
- **José: la entrega 1 queda aprobada.** El resto de la spec sigue en Borrador.
- **José:** la actualización de seguridad de Laravel no espera a la mudanza y va por su cuenta,
  fuera de DOC-39 (PA-36, resuelta en parte).

Sobre el plan de la entrega 1, el mismo día (José, con la aprobación que le dio Edwar; lo comunica
José):

- **Se aceptan las exclusiones de CA-36:** contraseñas, tokens, identificadores de Authentik,
  huellas (hash) y rutas de archivos se comparan exactas.
- **La rama `chore/ci-runner-propio` la fusiona Edwar cuando vuelva.** La entrega 1 no la espera:
  CA-33 se cumple a mano.
- **CMP-07 entra en la entrega 1:** los guardados al mismo tiempo que hoy dan error del servidor
  (CA-03, sin cambios).

**José, 2026-12-26** (con la aprobación completa de Edwar; lo comunica José; no está en
`fuentes/`):

- **PA-04, resuelta:** opción d en la entrega 1; ninguna búsqueda por encima de 1 s; extensión
  `unaccent` (pendiente de que José la confirme con AWS; **confirmada después**, ver PA-04, 0.20);
  conteos y largos máximos sin datos, que
  saca José al volver; CMP-12 mide con volumen y datos inventados.
- **CA-01:** su prueba incluye un texto guardado en mayúsculas con tilde y ñ.
- **Riesgo aceptado:** en MariaDB, con tres o más registros de casos a la vez alguno puede dar error.
  La prueba de cinco a la vez se repite en PostgreSQL en CMP-12.
- **Aceptado:** el campo «Orden» de los tipos de turno ya no acepta decimales.
- **PA-36:** Laravel a la 12.x más reciente (12.77.0 o posterior), sin avisos de `composer audit`,
  en una rama propia desde `develop`, en una carpeta aparte y después de la entrega 1. Sigue fuera
  de DOC-39. *Ampliada y cambiada más tarde el mismo día (abajo).*

**José, 2026-12-26, segunda tanda** (0.21; con la aprobación completa de Edwar; lo comunica José; no
está en `fuentes/`):

- **PA-04, criterio de rapidez:** como mucho 1 s, o como mucho un 20 % más que MariaDB con el mismo
  volumen en la misma medición. JIT apagado solo para la cuenta de Documenta. Contar y paginar en
  una sola consulta, ahora no (C-28); `pg_trgm`, después (C-29). Se mide de nuevo; si no cumple, se
  detiene.
- **Riesgo en MariaDB con cinco a la vez (38 %):** sigue aceptado.
- **`CLAUDE.md`:** autoriza la fila que apunta a `docs/COMPATIBILIDAD-MOTORES.md`. No autoriza
  cambiar «MySQL» por MariaDB (C-26).
- **No se sube nada:** el push y el PR a `develop` los pide José.
- **Entrega 3:** PA-25 (ratifica la copia; se siguen subiendo), PA-27 (excepción, hasta el
  2027-03-31), PA-28 (pruebas con los archivos en disco, sin S3), PA-30 y PA-31 (como propone la
  spec). El plan de la entrega 3 se escribe sin construir y José lo revisa antes.
- **PA-36, ampliada:** dependencias por seguridad, sin cambiar de versión mayor; rama desde la punta
  de `feature/doc39-mudanza-aws`; `composer audit` sin avisos altos ni críticos; sin push.
- **Volúmenes de producción** (más tarde el mismo día): conteos y largos en «Medido en producción»
  (PA-12, resuelta en parte). CMP-12 se mide con ellos y, además, con los inventados; «En turno» se
  mide con 37.500 marcaciones (C-22); C-28 y C-29 se revisan después del corte.

**José, 2026-12-26, tercera tanda** (0.22; con la aprobación completa de Edwar; lo comunica José; no
está en `fuentes/`):

- **PA-01:** sí se migra, siguiendo F-15 con la copia única: motor, proveedor y archivos cambian la
  misma noche. Orden de entregas: 1, PA-36, 3, 4, 2 y 5. La fecha la fija el ensayo (PA-38).
- **PA-02:** Fargate. **PA-20:** DOC-39 manda. **PA-32:** sin cambio; el cron sigue apagado en el VPS.
- **P-1 a P-5** del plan de la entrega 3 (tabla en «Preguntas abiertas»).
- **La entrega 3 queda aprobada:** se construye de ARC-01 a ARC-12 en su propia rama, con `qa` antes
  de cada commit local. No se instala nada en el VPS: José lo autoriza aparte.

**José, 2026-12-27** (0.23; con la aprobación completa de Edwar; lo comunica José; no está en
`fuentes/`):

- **PA-36:** opción 1. Ajustar solo la prueba de DOC-26 para que espere el error en `data.motivo` y
  subir Filament a 5.12.7.
- **«En turno» en MariaDB a seis meses:** aceptado; MariaDB sale en el corte. Si el corte pasara de
  febrero, se revisa.
- **CA-44:** se da por cumplido con la imagen ilegible que se ve rota dentro de una página.
- **Los tres ZIP con disco local que dan error del servidor:** candidato (C-30); no se arregla ahora.
  Ya pasaba, y con S3 sale el aviso.
- **Pasada nocturna:** `root`, con una copia del guion a su nombre fuera de la carpeta web y la llave
  en `/root/.aws`. Producción usa Apache, el VPS está en UTC y la región es `us-east-2`. No se instala
  todavía: pasada a mano (la última, el 26-dic, 53.540 objetos) hasta la semana del ensayo.
- **PA-40:** al menos una semana, contando el ensayo de AWS con el código de las entregas, con dos
  ensayos completos con datos reales. El servidor de pruebas sigue en MariaDB hasta el corte.
- **PA-41:** como propone la spec.
- **Descarga de un archivo que no existe, sin auditoría:** aceptado (PA-31); auditar los intentos,
  candidato (C-31).
- **PA-26:** sin cambio; sigue con Edwar.
- **CMP-16:** cerrada con cifras indicativas; decide la medición del ensayo con datos reales en AWS.
  Contar y paginar en una consulta, primera mejora después del corte (C-28).
- **Insumos, sin aprobar las entregas:** entrega 4 (§4-B y §4-C) y entregas 2 y 5 (§3 bis).

**José, 2026-12-28** (0.24; con la aprobación completa de Edwar; lo comunica José; no está en
`fuentes/`). Lo que se aparta de lo escrito está en «Contradicciones y riesgos».

- **Las entregas 4, 2 y 5 quedan aprobadas.** Orden de trabajo: registrar y ajustar los planes; rehacer
  la rama del ensayo 3; construir la entrega 4 y el código de la 2 y la 5, con `qa` antes de cada commit
  local (COR-04, los flujos de pruebas en GitHub de CA-16, CA-21 y CA-28, **espera a Edwar**). Sin push,
  y nada en el VPS, en AWS ni en GitHub: esos pasos los da José.
- **PA-10, PA-26, PA-29 y PA-45:** los ensayos con datos reales los hace José, sin esperar el concepto,
  en la cuenta de AWS aprobada; la copia se borra al terminar cada uno. El clon tampoco espera. Lo
  decidido no levanta DOC-32 PA-18 (PA-51).
- **`main`:** José ya le avisó a Edwar del bloqueo por DOC-35 y DOC-37. **Sigue bloqueado hasta que él
  responda.** (0.25: respondió el mismo día, F-16; ver abajo.)
- **PA-42:** desde AWS con el rol de la tarea. **PA-43:** abierta; la pasada no se instala todavía.
- **PA-44, PA-46, PA-47, PA-48 y PA-49:** como propone la spec.
- **Entregas 2 y 5:** base inventada, clon y `documenta_vuelta` en el servidor actual, en horas
  tranquilas y borradas al terminar; puente y túnel (§3 bis); corte con la base real migrada; el clon
  cuenta como primer ensayo y el segundo copia de otro clon, sin parar producción; fotos al bucket de
  pruebas; `APP_KEY` en el ensayo real; hasta 48 horas con datos cargados; respaldos del RDS anotados en
  la constancia; decidir abrir o volver a la 1:00 (hora de Colombia); miniaturas a mano apenas se abra; vuelta atrás
  (§4); semana desde el ensayo con la imagen del ensayo 3; Authentik sin cambios; en el servidor actual
  crea usuarios José como `root`; en AWS, quien administra, a su orden y con el cambio revisado antes
  (también el permiso de leer las fotos reales); migraciones congeladas en `main` las dos semanas. En lo
  demás (la marca que impide desplegar, dónde queda el respaldo de la noche del corte), lo que propone
  el plan.
- **Entrega 4:** como propone el plan, con Apache; el rol sin llaves y el costo los pregunta José a AWS;
  el monitoreo mínimo y la fila «Ambiente», de acuerdo y pendientes del escrito de Edwar; `hosts` para
  el ensayo y un subdominio solo para el celular; Inspector.
- **DNS (Q12 y la parte de DNS de P4-18), resuelto:** lo administra José desde la cuenta de
  Hostinger; hace él el cambio de la noche del corte y el subdominio del ensayo. El dato no trae el
  tiempo de vida actual del registro.
- **Respaldos del VPS (Q22), resuelto:** semanales, del servidor completo, en Estados Unidos y por
  unas dos semanas (ver «Medido en producción y ya hecho»). No son la vuelta atrás de la mudanza.
  El plan lo dice y la constancia de borrado de los ensayos lo anota (§5).

**Edwar, 2026-12-28, por escrito** (0.25; **F-16**, con el texto literal):

- **DOC-35:** delega PWD-01, PWD-10 y PWD-12, en ese orden; los pasos con administrador de Authentik, con
  Edwar; las llaves, directo al servidor. (Que la ejecuta Brandon, que José hace los pasos de servidor y
  las fechas del 28 al 30 de diciembre lo comunica José.)
- **DOC-37:** no se publica como está; espera CLI-06, CLI-07, los textos, la revisión de `qa` y la
  verificación en MariaDB y en Pruebas. Lo demás, en la siguiente versión.

**José, 2026-12-28** (0.26; con la aprobación de Edwar; lo comunica José; no está en `fuentes/`):

- **Ensayo 3:** aprueba los cambios del plan con las tres reglas para encender el servicio, en el
  ensayo, el corte y las dos vueltas; «detener todo si aparece una segunda tarea» vale solo al encender
  desde 0 (§4; CA-56).
- **Horas en el corte:** una marcación y una auditoría escogidas antes (CA-05).
- **Vulnerabilidades la noche del corte:** la regla de §4 (CA-49). Casos sin nombrar, PA-55.
- **COR-09:** aprobada (CA-57).
- **`krb5` y `sqlite3`:** aceptará las altas por escrito cuando salga la lista de la imagen de
  producción; **aún no están aceptadas**.
- **`docs/INICIO.md`, `.env.example` y `bin/deploy.sh`:** en la rama de las entregas 2 y 5. Para el
  guion, sin la marca igual que hoy y con la marca ningún cambio, con prueba de las dos cosas y revisión
  de `qa` aparte (CA-53).

**Comunicado por José, pendiente de quedar escrito en `fuentes/`** (no son decisiones mientras
tanto; lo de la 0.22 y las tandas anteriores se trata como decisión porque José tiene la aprobación
completa):

- Edwar: seguir el esquema F-15 (PA-01).
- Edwar, 2026-12-24: aplazar el concepto jurídico (DOC-32 PA-16) y empezar la subida de los
  archivos de producción (PA-25, PA-26).
- Edwar: dijo que sí a ratificar la copia del 24-dic y a seguir subiendo (PA-25, resuelta por José);
  su mensaje escrito está pendiente.
- Edwar, 2026-12-24: aprobó la spec y el plan de DOC-40, con sus cuatro PA.

**Propuesto y pendiente de Edwar** (no son decisiones todavía):

- *(PA-01 y PA-02 salieron de esta lista en la 0.22.)*
- En los PR a `develop`, la suite en PostgreSQL desde que pruebas pase a ese motor (PA-15).
- *(PA-05 a PA-08 salieron de esta lista en la 0.12: ver las decisiones del 2026-12-25.)*

## Candidatos para la siguiente versión

| C | Candidato |
|---|---|
| C-01 | Escribir en `domain.md`, como regla general, que toda búsqueda ignora mayúsculas y tildes, para que no vuelva a depender de un motor |
| C-02 | Búsqueda de texto completo en documentos (por palabras y en el contenido), que PostgreSQL facilita, con su propia spec |
| C-03 | Al cerrar el periodo de vuelta atrás: quitar la suite en MySQL de GitHub Actions, `pdo_mysql` de la imagen de PHP y las menciones a MySQL que queden en la documentación |
| C-04 | Revisar si la auditoría y la configuración de los componentes ganan algo con el tipo JSON propio de PostgreSQL, si algún día se busca dentro de ellas |
| C-05 | **Hallazgo para DOC-37, fuera del piloto; no depende del motor.** Al revisar si el nombre de un componente ya existe, no se cuentan los componentes eliminados (`Componentes::nombreUnico` no usa `withTrashed`), pero la regla de la base que impide repetir el nombre en la dependencia (índice único `(dependencia_id, slug)`) sí los cuenta. Cuando exista la acción de eliminar, crear un componente con el nombre de uno eliminado dará error del servidor en vez de «Ya existe un componente con ese nombre». Se lleva a DOC-37. **Lo toman en DOC-37** (revisión del 2026-12-18): sale del alcance de esta spec |
| C-06 | **Spec corta aparte, para después del lunes 2026-12-21:** que el `DatabaseSeeder` deje de crear una contraseña fija en la cuenta de demostración. No depende del motor |

**De la 0.10** (de DOC-40, rama `ensayo/aws`, y F-15):

| C | Candidato |
|---|---|
| C-07 | La página de error del servidor sale en inglés (DOC-40 C-07) |
| C-08 | Sin Authentik configurado, el botón de la cuenta institucional da error del servidor (DOC-40 C-12). No pasa en producción |
| C-09 | Armar los ZIP y Excel grandes aparte y avisar por la campana (DOC-32 C-01; ver PA-30) |
| C-10 | Al cerrar la vuelta atrás: subir el tiempo del DNS, borrar el clon y el bucket de pruebas, retirar la identidad de subida del VPS y apagar o no el binlog, según PA-39 |

**Insumos del 2026-12-25, posteriores a la 0.10.** **No cambian el alcance, los criterios, las
decisiones ni la entrega 1**, y no resuelven ninguna pregunta abierta.

| C | Candidato |
|---|---|
| C-11 | **Pasó a decisión en la 0.11** (José, 2026-12-25; PA-24 resuelta). **Copia única en la ventana en vez de DMS.** Texto de cuando era candidato: AWS recomienda `datos:copiar` (arreglo H) en la ventana del corte: menos de USD 1, frente a USD 20 a 34 al mes y 3 a 5 días de trabajo de la réplica; a cambio, el rato sin escritura del corte pasa de 5 a 15 minutos a entre 30 y 60 (lo informa AWS, lo comunica José). Cambia el plan de F-15: **lo decide Edwar**, y José ya le preguntó (lo comunica José). Si va la copia única, CA-45 no aplica, y el tiempo cuenta para la franja (PA-38) |
| C-12 | **Pasa a criterio o PA al revisar las entregas 3 y 4** (José, 2026-12-25). **La llave de la aplicación (`APP_KEY`) de producción tiene que llegar a AWS** (entregas 4 y 5). Los enlaces de carga y de turnos guardan su código cifrado con ella. Con otra llave, los enlaces ya repartidos siguen entrando (se buscan por una huella SHA-256), pero Documenta no puede volver a mostrarlos (lo comunica José). Leyendo el código, tampoco valdrían los enlaces firmados ya repartidos, como el PDF de 30 días del reporte de derivaciones (CA-06). La llave se lleva **a mano**, sin pasar por el repositorio ni por ninguna IA |
| C-13 | **Pasa a criterio o PA al revisar las entregas 3 y 4** (José, 2026-12-25). **La imagen de producción necesita las extensiones de los dos motores**, `pdo_pgsql` y `pdo_mysql`, para la tarea de copia y la copia de regreso (entregas 4 y 5). La imagen del ensayo instala `intl`, `zip`, `gd` y `pdo_pgsql`, sin `pdo_mysql`, en las ramas `ensayo/aws` y `ensayo/postgresql` (lo comunica José; comprobado en el archivo de las dos ramas el 2026-12-25). Toca también la lista de extensiones de `CLAUDE.md`. **0.24 (2026-12-28):** la imagen del ensayo 3 (rama `ensayo/aws-3`) ya trae las dos; la de producción sigue siendo de la entrega 4 (CA-48) |
| C-14 | **Resuelto en parte (0.22): lo de la entrega 3 quedó en CA-46** (generar miniaturas no baja las ya hechas), aprobado con ella. **Queda para la entrega 4:** correr **la primera pasada de miniaturas**, que lee todas las fotos completas, **antes de encender el programador** en AWS. **Miniaturas con S3** (DOC-40 C-08). La tarea de cada 10 minutos recorre todas las versiones que son foto, sin tope. En producción no hay miniaturas guardadas y el cron está apagado desde el 11-nov (lo comunica José). En el VPS sigue apagado (PA-32, resuelta en la 0.22: sin cambio) |
| C-15 | **Decidido (José, 2026-12-25): 150 MB por tanda, como dice §4-A.** **Si se usa nginx**, `client_max_body_size` de 64 MB o más; por defecto es 1 MB (lo comunica José; entrega 4). **Ojo:** 64 MB no alcanza para lo que ya pide §4-A, una tanda completa de hasta 150 MB (RN-10, DOC-32 PA-05): vale lo de §4-A. **Nota para el arquitecto de la entrega 4** (pedida por José, 2026-12-25): además del tamaño (más de 150 MB por petición), **revisar los tiempos**: el balanceador corta a los 60 s sin tráfico, nginx tiene su límite en `fastcgi_read_timeout` y PHP el suyo en `max_execution_time`. Va con los ZIP grandes (PA-30, CA-42) |
| C-16 | **El programador de tareas en AWS** (entrega 4, §4-B): un servicio pequeño con `schedule:work`, USD 7,21 al mes, porque el aviso de derivación vencida corre cada minuto (lo comunica José). Cuenta para el presupuesto compartido (PA-37) y debe cumplir que cada tarea corra una sola vez (CA-12) |
| C-17 | **No se toca en la entrega 1:** en MariaDB, si alguien desactiva una sede mientras se registra un egreso en ella, puede salir el error `1213`. Se pierde la desactivación (error del servidor) y el egreso queda guardado. Ya pasa hoy en producción |
| C-18 | **No se arregla en la entrega 1: un archivo puede quedar suelto al guardar un soporte o un documento.** El archivo se guarda antes de anotar su versión en la base, y su ruta solo queda para borrarlo cuando el guardado termina. Si la base falla justo entre las dos cosas, queda en el disco sin versión. Ya pasa hoy; con el reintento al numerar (CA-09) la petición termina bien y nadie se entera. Es muy improbable |
| C-19 | **No se arregla en la entrega 1:** en PostgreSQL, una dirección con `?carpeta=` y el código de la carpeta (uuid) en mayúsculas no la encuentra; en MariaDB sí. Ninguna dirección que genera la aplicación va así, pero quien la escriba o pegue en mayúsculas verá, después del cambio de motor, la lista sin filtrar |
| C-20 | En el explorador de documentos, una fecha ilegible en la dirección (`/documentos?desde=abc` o `?hasta=abc`) da error del servidor, igual que `?desde[]=x`. Ya pasaba antes, también en SQLite, y no depende del motor. La pantalla vuelve a mostrar la fecha recibida, así que hay que descartar la ilegible antes de llegar a ella |
| C-21 | `/documentos?tipo[]=x` no da error, pero filtra por el tipo 1. Es del mismo tipo que las direcciones con letras de CMP-04, en un parámetro de la consulta. Ya pasaba antes |
| C-22 | **«En turno» es lento en MariaDB, el motor de producción de hoy.** Con 100 000 marcaciones inventadas y 16 tipos de turno, la pantalla tarda unos 6,9 s. La causa es la forma en que busca la última marca de cada persona (una subconsulta correlacionada en `Marcacion::entradasAbiertas()`, `marcada_at = (select max(...))`). En PostgreSQL, con los mismos datos, la base tarda unos 210 ms. **Puede afectar hoy:** hay que saber cuántas marcaciones tiene producción. **0.21:** son 37.470 (26-dic; lo comunica José). Se mide «En turno» con 37.500 marcaciones en MariaDB y en PostgreSQL, para saber cuánto tarda hoy. **Medido (2026-12-26)**, «En turno» sin buscar, con 37.470 marcaciones (218 filas): MariaDB, **1368 ms** (la peor, 1595); PostgreSQL con un ayudante, 526 ms (la peor, 587). La cifra de MariaDB es lo que tarda hoy con el motor de producción, medida en local con datos inventados del mismo volumen. **0.22, dato de crecimiento (CMP-16, indicativo, sin corrida válida):** en MariaDB, 1,7 a 2,6 s con 45.000 marcaciones y **15 a 20 s con 130.000** (seis meses); en PostgreSQL, menos de 1 s al buscar y cerca de 1,5 s sin buscar. Ver el riesgo en «Contradicciones y riesgos»; **lo decide José**. **0.23 (José, 2026-12-27): aceptado;** se revisa si el corte pasa de febrero de 2027 |
| C-23 | **El sembrador `PoliticaDatosSeeder` está roto:** usa `App\Models\PoliticaDatos`, que no existe, y falla si se corre |
| C-24 | **Guardar tipos de documento, puntos críticos y tipos de turno no deja auditoría.** Viene de antes y contradice la regla de `CLAUDE.md` («toda acción que cambia datos deja auditoría»). Lo vieron `backend` y `qa` en CMP-07 |
| C-25 | **Dos marcas a la misma hora.** `Marcador::ultimaDe`, `Marcador::vecina` y `Novedades::entradaDe` eligen una marca por `marcada_at` sin desempate: la regla de turnos podría decidir distinto según el motor. No son listas, así que no entran en CA-37. Lo anotó el arquitecto (`plan-entrega-1.md` §8) |
| C-26 | **`CLAUDE.md` dice «MySQL en local y en los servidores»** y producción es MariaDB 10.11: ver PA-22 y «Documentación a corregir». **0.21:** José **no autoriza todavía** cambiar «MySQL» por MariaDB en `CLAUDE.md`: queda para la enmienda del cambio de motor. Sí autorizó la fila que apunta a `docs/COMPATIBILIDAD-MOTORES.md` (2026-12-26; lo comunica José) |
| C-27 | **Para la entrega 2** (así lo llama José; 0.20, 2026-12-26; lo comunica José; no está en `fuentes/`): la base de producción que se cree en el RDS debe quedar igual que `cem_app1`, con la cuenta de Documenta como dueña, en `en_US.UTF-8` (LC_COLLATE y LC_CTYPE), libc, UTF8 |
| C-28 | **Contar y paginar en una sola consulta** (solo en PostgreSQL), en documentos y auditoría. **Ahora no** (José, 2026-12-26). **Se revisa después del corte:** `documentos` sube unas 1.000 filas por día, así que su búsqueda se duplica en dos meses en cualquier motor. (Antes, el mismo día, José había dicho que se decidía con los volúmenes reales, en el ensayo con datos reales). **Hecho a la vista (2026-12-26), sin cambiar la decisión:** a ese ritmo, al corte `documentos` tendrá unas 73.000 a 89.000 filas, y por encima de 53.462 con filas del ancho real no se ha medido. La medición de referencia no cumple con 60.000, pero sus filas son más anchas que las reales (ver «Contradicciones y riesgos»). **0.22, dato de crecimiento para José (CMP-16, indicativo, sin corrida válida), sin decidir:** una sola consulta baja documentos en PostgreSQL (más o menos a la mitad al corte y a un tercio a los seis meses) y los empeora en MariaDB; documentos a los seis meses, unos 2 s en los dos motores al buscar con coincidencias. **0.23 (José, 2026-12-27): es la primera mejora después del corte.** CMP-16 queda cerrada; la medición que decide es la del ensayo con datos reales en AWS |
| C-29 | **Índices de búsqueda con `pg_trgm`:** después, con los volúmenes reales; **se revisa después del corte**, junto con C-28 (José, 2026-12-26). Ver la nota técnica en «Contradicciones y riesgos», y allí el volumen de `documentos` que se calcula para el corte y lo que no se ha medido |

**De la 0.23** (José, 2026-12-27; lo comunica José):

| C | Candidato |
|---|---|
| C-30 | **Con los archivos en disco, los tres ZIP dan error del servidor, y no el aviso, si un archivo no se puede leer.** No se arregla ahora: ya pasaba antes de la entrega 3, y con S3 sale el aviso |
| C-31 | **Auditar los intentos de descargar un archivo que no existe**, si Edwar quiere. Desde la entrega 3 no dejan auditoría (PA-31) |
| C-32 | **Junto a DOC-37** (José, 2026-12-30: «no ahora»): en la carga de personas por Excel, un correo con un **espacio duro** al inicio o al final hoy entra y se guarda así. El arreglo iría en `CargaMasivaColaboradoresController.php`, que comparte con DOC-37: se coordina con quien la ejecuta |
| C-33 | **Que el flujo espere unos minutos** después de que Inspector diga «terminado» y vuelva a leer: el 30 la primera lectura salió con 22 altas y a los tres minutos eran 25. Lo propone AWS; sin decidir |

## Resultado del piloto local

Es la entrega que pide Edwar en `piloto-local.md` (rama `eduDev`, 2026-12-17), y la revisa la
semana del 21 de diciembre. El piloto se hace en el equipo de Brandon, con PostgreSQL 18 en Docker
y datos de demostración, **nunca con una copia de producción** y sin conectarse al RDS de AWS.
**No aprueba la migración ni su fecha.**

Las primeras filas, hasta la de la prueba que se salta, salen del diagnóstico del 2026-12-17
([`diagnostico-2026-12-17.md`](diagnostico-2026-12-17.md)), hecho antes del piloto sobre esta rama
(`brandondev`, commit `bb16b97`), con una base vacía y los datos de las pruebas automáticas. Hay
una fila por cada causa de las 50 pruebas que fallan solo en PostgreSQL. Las filas de la sección 2
en adelante salen de la rama de ensayo (`ensayo/postgresql`), y cada una dice su rama y su motor:
PostgreSQL 18.7 y MySQL 8.0.46, los dos en Docker. **Hasta la de las 43 pantallas, con el código de
`develop` sin arreglos; desde la de los arreglos A a D, con el código arreglado de la rama de
ensayo** (ver «Arreglos en la rama de ensayo», debajo de la tabla). «Error del servidor» es la
página de error que ve la persona en vez de lo que esperaba.

| Qué probé | Qué pasó | ¿Se pierden datos? | Cómo se arregla o se evita | ¿Impide migrar? |
|---|---|---|---|---|
| Las 65 migraciones, de cero, en un PostgreSQL 18 vacío | Corren todas sin errores y crean las mismas 53 tablas. También en PostgreSQL 17 | No: no había datos que perder | Nada que arreglar. Se repite con cada migración nueva (CA-16); las dos que llegaron a `develop` el 2026-12-17 ya se probaron (filas de la sección 2, más abajo) | No |
| La suite completa (1326 pruebas) en PostgreSQL 18, frente a la misma en SQLite | 1276 pasan igual que en SQLite. **50 fallan solo en PostgreSQL**, por 8 causas (filas siguientes). 3 fallan también en SQLite, por cómo está armado el equipo y no por el motor. 1 se salta (última fila del diagnóstico) | Ver cada causa | Ver cada causa | Ver cada causa |
| Causa 1 · Crear un caso de derivación o de Seguridad CCTV, la carga masiva de casos y desactivar una sede (25 pruebas: 5 directas y 20 en cadena, porque el caso no llega a existir) | **Error del servidor.** Para numerar el caso, o para contar las personas dentro de la sede, se bloquea y se cuenta a la vez, y PostgreSQL no lo acepta. No se crea ningún caso ni se desactiva la sede | No se daña nada de lo guardado. El caso que se intentaba crear no queda guardado: lo escrito se pierde, y repetirlo da el mismo error | Cambiar cómo se numera y cómo se cuentan las personas dentro, sin perder «el código nunca se repite» (RN-29) ni «no se desactiva una sede con personas dentro», también con dos personas a la vez (§6, CA-09) | **Sí, hasta arreglarlo** |
| Causa 2 · La página de supervisión y su analítica (7 pruebas) | **Error del servidor**: la cuenta de casos escalados compara un sí/no con un número, y PostgreSQL no lo acepta | No: es una consulta; no guarda ni borra nada. Pero la página no abre | Comparar el sí/no como sí/no; mismas cifras que en MySQL (§6, CA-08) | **Sí, hasta arreglarlo** |
| Causa 3 · Atender un caso de derivación (9 pruebas: 5 directas y 4 en cadena). Es el fallo confirmado del retiro de los avisos de la campana (`DerivacionPendiente`) | **Error del servidor.** Al atender, se buscan los avisos del caso dentro de su contenido, que la base guarda como texto y no como JSON; PostgreSQL no busca así dentro de un texto, y lo que sigue en la misma operación también falla | No se daña nada de lo guardado. En el recorrido a mano (2026-12-18, con los arreglos) la atención quedó completa: el caso, sus 3 fotos y la hora de cierre. Ese caso se atendió antes de vencer y no tenía aviso pendiente: el retiro de un aviso que sí existe solo lo prueba la suite | Buscar el caso en sus avisos de una forma que sirva en los dos motores (§6, CA-30) | **Sí, hasta arreglarlo** |
| Causa 4 · Tiempo en calle de 65 535 en la caracterización de Usuarios HC (1 prueba) | **Error del servidor** en vez de guardarse: las columnas «sin signo» llegan solo a 32 767 en PostgreSQL y la pantalla deja pasar hasta 65 535 | No se daña nada de lo guardado; esa ficha no se guarda. Si alguna fila copiada pasara de 32 767, la copia no la aceptaría: se revisa al copiar (piloto, secciones 4 y 5) | Que la pantalla y la base acepten lo mismo: hasta 65 535 y nada negativo (§6, CA-31) | **Sí, hasta arreglarlo** (pasa solo con un valor fuera de lo común, pero la persona ve un error) |
| Causa 5 · Una dirección o una cédula mal formada: documentos, estadías y la cédula de Seguridad CCTV (3 pruebas) | **Error del servidor** en vez de «No encontrado» | No | Que un valor mal formado responda «No encontrado» (§6, CA-07) | **Sí, hasta arreglarlo** |
| Causa 6 · Crear una ficha de Usuarios HC con un documento repetido (1 prueba) | La base sí rechaza el repetido, pero la persona ve un **error del servidor** en vez del mensaje de documento repetido: PostgreSQL avisa con otro código | No: la ficha repetida no se guarda, como debe ser | Reconocer el aviso de dato repetido de los dos motores, sin seguir trabajando en una operación que ya falló (§6, CA-10) | **Sí, hasta arreglarlo** |
| Causa 7 · Tres pruebas que provocan a propósito el error de una regla de la base y siguen consultando (versiones de documentos y Usuarios HC) | Falla la prueba, no la aplicación: **la regla de la base sí funcionó**. En PostgreSQL, después de un error, la operación no deja seguir hasta deshacerla | No | Adaptar las tres pruebas. En la aplicación, el diagnóstico solo lo vio dentro de las causas 3 y 6 | No |
| Causa 8 · Buscar personas de campo por nombre (1 prueba) | «restrepo» ya no encuentra «María Restrepo»: la búsqueda distingue mayúsculas. **Las tildes y la «ñ» no se midieron**: ninguna prueba las busca | No se pierde nada, pero la persona no encuentra lo que existe | Que todas las búsquedas ignoren mayúsculas y tildes como hoy (PA-04, PA-05, CA-01) | **Sí, hasta arreglarlo** |
| La prueba del bloqueo al atender un caso de Seguridad CCTV | Se salta: está escrita para correr solo en MySQL. En PostgreSQL ese bloqueo **no se probó** | No se sabe | Habilitarla también en PostgreSQL (CA-22) | No se sabe hasta correrla |
| Sección 2 · Las dos migraciones que llegaron a `develop` el 2026-12-17 (la de «Contraseña personalizada», DOC-35, y la de componentes, DOC-37), sobre una base que ya tenía las 65 y filas guardadas: dos cuentas y un componente creados antes. Rama `ensayo/postgresql` (sacada de `develop`, commit `047f609`), PostgreSQL 18.7 | Se aplican sin error. Las cuentas que ya existían quedan **sin obligación de cambiar la contraseña**: nadie queda obligado de golpe, como pide DOC-35. Los componentes que ya existían quedan sin autor y sin borrar. Si se borrara la cuenta que creó un componente, el componente quedaría sin autor, igual que en MySQL | No | Nada que arreglar | No |
| Sección 2 · Las 67 migraciones (las 65 y las dos nuevas), de cero en una base vacía, y después revertirlas todas. Misma rama y motor | Corren en 5,2 s y crean 53 tablas. Se revierten todas sin error (queda solo el registro de migraciones) y vuelven a correr sin error | No | Nada que arreglar | No |
| Sección 2 · La suite completa de `develop` (1437 pruebas, 111 más que en el diagnóstico), corrida sola en PostgreSQL 18.7. Misma rama | **Las mismas 50 pruebas fallan solo en PostgreSQL, por las mismas 8 causas; ninguna nueva.** Lo construido de «Contraseña personalizada» (DOC-35) y de la entrega 1 de DOC-37 no agrega fallas propias de PostgreSQL. En SQLite fallan 2, las mismas que ya fallaban en `main` (`EnvioPublicoTest::test_un_exe_renombrado_a_pdf_se_rechaza` y `CargarTest::test_doc34_ca07…`): no dependen del motor. 1 se salta, la de MySQL de siempre | Ver cada causa | Las de cada causa, arriba. **Ojo:** correr dos suites a la vez en la misma carpeta da fallas falsas, porque comparten la carpeta de archivos de prueba; así aparecieron 3 fallas que desaparecieron al correrlas solas. Cada suite se corre sola | Ver cada causa |
| Sección 2 · Repetir lo mismo con lo que llegó a `develop` el 2026-12-18 (PR #119, commit `273d71b`: CLI-05 y CLI-11 a CLI-14 de DOC-37; sin migraciones nuevas). Carpetas aparte y bases nuevas, PostgreSQL 18.7, el 2026-12-18 | **Hecho: nada nuevo propio de PostgreSQL.** (1) Migraciones: las 67, de cero, en 7,6 s y 53 tablas; se revierten todas y vuelven a correr sin error. Como no hay migraciones nuevas, no hay nada que aplicar sobre una base con datos. (2) La suite de `develop`, sin los arreglos: 1456 pruebas (19 nuevas). En PostgreSQL fallan 53: las mismas 50 de antes y 3 de las pruebas nuevas, que caen en causas ya conocidas. Las dos de derivaciones sin nodo caen en la causa 3 (el retiro de los avisos, `DerivacionPendiente.php:43`); la de la carga masiva sin nodo, en la causa 1 (el bloqueo con `max`, `CargaMasivaCasosController.php:188`); cada una se corrió sola para confirmarlo. En SQLite no falla ninguna: las 2 que fallaban la primera vez no cambiaron y hoy pasan, así que dependían del equipo o del momento, no del motor. 1 se salta, la de MySQL. (3) Con los arreglos: la rama de ensayo combinada con `develop` en una carpeta aparte, sin commit; git las juntó sin conflictos y con los mismos cambios en los mismos 52 archivos. **1480 de 1480 en PostgreSQL**, también las 19 nuevas | No | Nada nuevo que arreglar: los arreglos A y B ya cubren lo que trajo DOC-37 (CA-16, CA-27). Cuando A y B se rehagan por el flujo normal, sus pruebas incluyen también estos casos sin nodo | No |
| Sección 2 · Repetir lo mismo con cada entrega de DOC-37 y de DOC-38 que llegue a `develop` después del 2026-12-18 | **No se probó todavía. Tarea que se repite; responsable: Brandon.** El 2026-12-18 apareció en GitHub la rama `feature/doc37-documentos`, que todavía no llega a `develop`; DOC-38 aún no tiene código | No se sabe | Con cada entrega: sus migraciones de cero y sobre una base con datos, revertirlas, y la suite en PostgreSQL; primero sin los arreglos, para ver si aparecen fallas nuevas propias de PostgreSQL, y después con ellos, para ver que siguen bastando (CA-16, CA-27). Cada suite en su carpeta y con su base | No se sabe hasta probarlo |
| Datos de demostración en PostgreSQL, para el recorrido: los cuatro que hay (`DatabaseSeeder`, `DemoTurnosSeeder`, `DemoUsuariosHcSeeder` y `DemoIngresosEgresosSeeder`). Misma rama | Corren sin error, en 2,1 s, 37 s, 3,6 s y 2,0 s | No | Nada que arreglar | No |
| Sección 3, primera parte · Abrir pantallas, sin guardar nada, con la cuenta de administración local. Son 43, en todos los componentes de demostración: documentos, carpetas, tipos, custodia, enlaces, avisos, usuarios, auditoría, campana, perfil, manual, componentes, personas de campo, tipos de turno, puntos críticos, marcaciones y su Excel, «En turno», novedades y su Excel, derivaciones (lista, crear y Excel), Seguridad CCTV (lista, nuevo, reporte y Excel), Usuarios HC (lista y nueva) e Ingresos y egresos (lista y cierres). Misma rama | **Todas abren, menos Supervisión y su Excel**: error del servidor, por la causa 2. Ningún componente de demostración trae encendido Seguridad CCTV, tampoco en MySQL: se le encendió a «DEMO · Calle» solo en la base de ensayo, para poder abrirlo | No: no se guardó nada | Supervisión: arreglar la causa 2. Guardar (crear casos, atender, la carga masiva, desactivar sedes) falla por las causas 1 y 3, como dicen sus filas. El recorrido a mano de Brandon se hizo el 2026-12-18, con los arreglos (fila siguiente) | **Sí, hasta arreglar la causa 2** |
| Arreglos A a D · La suite completa (1447 pruebas: las 1437 de `develop` y las nuevas de los arreglos) con los arreglos A a D. Rama `ensayo/postgresql` (commits `739f7c0` y `9bd7fdb`, ya subidos), PostgreSQL 18.7 | **Pasan 1447 de 1447, con 0 omitidas.** Pasa también la prueba del bloqueo al atender un caso de Seguridad CCTV, que antes se saltaba. **Las 8 causas quedan resueltas en la rama de ensayo.** Supervisión y su Excel ya abren (sección 3, segunda parte) | No | Rehacer los arreglos por el flujo normal (spec aprobada, plan, tareas, QA) antes de llevarlos a `develop`. Cada uno sigue funcionando igual en MySQL | **No, siempre que los arreglos se rehagan por el flujo normal** |
| Todos los arreglos (A a J) · La suite completa en cada motor, una después de otra. Rama `ensayo/postgresql` (H, I y J en el commit `981a342`, ya subido), PostgreSQL 18.7, MySQL 8.0.46 y SQLite | **1459 pruebas y 0 fallas en los tres motores.** PostgreSQL: 0 omitidas (13 min). MySQL: 1 omitida, la del carácter nulo, que solo aplica a PostgreSQL (13,5 min). SQLite: 7 omitidas, las 5 de la intercalación y la del carácter nulo, que no aplican, y la del bloqueo de Seguridad CCTV, que SQLite no hace (3,5 min). Las 7 de MySQL que fallaban ya pasan. Después se agregaron las 2 pruebas de la cola en la copia (fila de la sección 4): pasan en los tres motores | No | Nada que arreglar | No |
| GitHub y Docker · El flujo «Ensayo PostgreSQL 18» en GitHub Actions: la suite en PostgreSQL 18 y Documenta en Docker con un recorrido de pantallas (arreglos F y G). Rama `ensayo/postgresql` | **Corrió tres veces, en verde:** las dos primeras con 1447 pruebas y la tercera, con todos los arreglos (A a J, commit `981a342`), con 1461; todas sin fallas; 15 de 15 direcciones con la respuesta esperada (una mal escrita a propósito da «No encontrado»); unos 5 minutos. «Desplegar» no se activa con esta rama. Edwar puede abrir Documenta en su equipo con `docker compose -f compose.ensayo.yaml up --build` (guía `docker/ensayo/LEEME.md`, en la rama de ensayo) | No: no usa secretos ni toca ningún servidor | Nada que arreglar. Es solo del ensayo: no es el flujo de los PR a `main` que pide CA-21 (§7) | No |
| Sección 3, primera parte · El recorrido a mano de Brandon, con la lista de `COMO-PROBAR.md`: crear casos de derivación y de Seguridad CCTV, la carga masiva, atender una derivación y desactivar una sede. Rama `ensayo/postgresql` con los arreglos A a J (el código del commit `981a342`), PostgreSQL 18.7 y datos de demostración | **Hecho el 2026-12-17 y el 2026-12-18: todo salió como se esperaba.** Brandon lo reporta así, y la auditoría y los avisos de la base de ensayo lo confirman (entre paréntesis, el número del registro de la auditoría). (0) Subir y descargar un documento, el 17 a las 8:00 p. m.: funcionó (337 y 338). Preparación, el 18: se crearon los enlaces de derivaciones y de Seguridad CCTV de «DEMO · Calle» (340 y 341) y la persona de campo de prueba Ana Restrepo marcó entrada sin ubicación (342); a la campana llegó el aviso «Sin ubicación», como debe. (1) Una derivación con «Señora en situación de calle, Peñalosa»: salió **DC-001**, el primero, con la «ñ» y las tildes intactas (343). (2) Atenderla desde el enlace por cédula, con 3 fotos: quedó atendida en 4 minutos, a tiempo, con sus 3 fotos y su hora de cierre (344 y 345); a la campana llegó «DC-001 atendido por Ana Restrepo (DEMO) en 4 min (a tiempo): se cumplió el requerimiento». (3) Un caso de Seguridad CCTV: salió **CCTV-001** (346); atendido desde su enlace, con una foto, en 7 minutos (348 y 349); a la campana llegó «Caso CCTV n.º 1 atendido por Ana Restrepo (DEMO)». (4) La carga masiva **no se pudo hacer a mano**: se cerró sola el 2026-11-30 (`casos_carga_masiva.abierta_hasta`, la misma fecha en `develop`) y el botón no aparece; no es un fallo de PostgreSQL. (5) Desactivar «San Cristóbal (DEMO)», con 3 personas dentro: aviso «No se guardó: San Cristóbal (DEMO) tiene 3 personas dentro; regístrales el egreso antes de desactivarla», y siguió activa (un rechazo no deja registro). (6) Desactivar «Casa de paso (DEMO)», sin nadie dentro: «Sede desactivada»; después, volver a activarla: «Sede activada» (347 y 350) | No | Nada que arreglar. La carga masiva la cubre la suite de PostgreSQL (fila de los arreglos). El recorrido no cubre dos cosas, que cubre la suite: `develop` sin los arreglos (ahí crear y atender fallan por las causas 1 y 3) y el retiro de un aviso de caso vencido que sí existe (DC-001 se atendió antes de vencer) | No |
| Sección 3, segunda parte · Reportes y Excel con los mismos datos (los de demostración, copiados de MySQL a PostgreSQL): 22 pantallas y Excel, pedidos a las dos aplicaciones uno tras otro. Los Excel se compararon celda por celda; las pantallas, por el texto visible. Son de: documentos, usuarios, auditoría, campana, personas de campo, marcaciones y su Excel (el reporte de turnos para Nómina, con el rango de todo 2026, que incluye septiembre: el mes cerrado con las 300 marcaciones de demostración), novedades y su Excel, «En turno», derivaciones y su Excel, supervisión y su Excel, Seguridad CCTV con su reporte y su Excel, Usuarios HC e ingresos y egresos (en los componentes Básica y Estabilización) y cierres. Rama `ensayo/postgresql`, antes del arreglo I; MySQL 8.0.46 y PostgreSQL 18.7 | **18 idénticas.** En 4 (auditoría, marcaciones, derivaciones y su Excel) salen los mismos registros en otro orden: ordenan por una fecha y hora que se repite, y cada motor desempata a su manera | No se pierde nada de lo guardado. Pero en una lista por páginas, una fila en el borde de una página puede salir dos veces o ninguna | Arreglo I: el número de identificación (`id`) como último criterio de orden, en 11 controladores | No (arreglado en I) |
| Sección 3, segunda parte · Lo mismo, con el arreglo I. Misma rama y motores | **22 de 22 idénticas**, también en el orden. Repetido con todos los arreglos (A a J) y una copia nueva: otra vez 22 de 22. Los datos de demostración no traen visitas de supervisión, así que se agregaron 4 en MySQL antes de la última copia: una con caso escalado, una crítica y dos a la misma hora (prueba el desempate). La analítica y el Excel de supervisión salieron idénticos. Dos diferencias de un minuto («Actualizado a las…» de «En turno» y el tiempo transcurrido de los casos abiertos de CCTV) se debieron a que los dos pedidos cayeron en minutos distintos; repetidos, iguales | No | Nada más que arreglar | No |
| Sección 4 · **Filas:** la misma cantidad en cada tabla. Copia de los datos de demostración de MySQL 8.0.46 a PostgreSQL 18.7 con la herramienta nueva `php artisan datos:copiar` (arreglo H). Rama `ensayo/postgresql` | Las 46 tablas que se copian (todas menos `migrations`, `sessions`, `cache`, `cache_locks` y las tres de la cola de trabajos: `jobs`, `job_batches` y `failed_jobs`) tienen las mismas filas y el mismo contenido, comprobado con una huella del contenido de cada tabla. Unas mil filas de demostración, en 7 s. La primera versión de la herramienta copiaba también la cola (49 tablas, 8 s); se cambió para cumplir §3 | No | Nada que arreglar. Esas siete no se copian a propósito: las sesiones y la caché (todos vuelven a iniciar sesión), la cola de trabajos (§3) y el registro de migraciones (ver «Contradicciones y riesgos»). La aplicación hoy no pone trabajos en la cola; si el origen tuviera alguno pendiente, la herramienta no copia nada y pide dejarlo terminar, y los fallidos solo se avisan (2 pruebas nuevas). Con datos reales, lo que tarda se mide en el ensayo (CA-13) | No |
| Sección 4 · **Secuencias:** el siguiente número de cada tabla no choca con uno copiado. Misma copia | Cada contador queda en «máximo + 1»: la primera derivación nueva tomó el número de identificación 14 | No | Lo hace la herramienta, y su verificación lo revisa. Si quedara atrás: sección 5, caso 2 | No |
| Sección 4 · **Consecutivos:** los códigos DC y CCTV siguen donde iban. Misma copia | DC sigue en 14 y CCTV en 6. **La revisión de QA encontró además un fallo grave, solo de PostgreSQL** (arreglo J): las derivaciones anteriores a la numeración tienen el número vacío (así las dejó la migración que creó la numeración, `2026_11_10_000001_casos_de_derivacion`; también en producción). En PostgreSQL los vacíos van primero al ordenar de mayor a menor, y el siguiente caso salía DC-001: chocaba con un código que ya existe (error del servidor al crear o en la carga masiva) o la numeración volvía a empezar (RN-29). **El fallo lo trajo el arreglo A:** para poder bloquear, cambió `max('numero')`, que no cuenta los vacíos en ningún motor, por «el número más alto ordenando de mayor a menor». El código de hoy usa `max`, así que **hoy no pasa en producción**; pasaría si A se rehiciera sin J | Lo ya guardado no se toca. Sin el arreglo, el caso nuevo no se guarda o la numeración vuelve a empezar | **Arreglado en J, con prueba:** el número más alto se busca sin contar los vacíos (con un caso viejo sin número y otro con el 7, el siguiente sale DC-008) | **No con el arreglo J; sin él, sí** |
| Sección 4 · **Fechas:** la misma hora de Bogotá antes y después. Misma copia | Las marcaciones (en MySQL, del tipo que se convierte según la zona de la conexión, §0), las derivaciones y la auditoría quedan iguales al segundo. La copia lee las horas con la misma zona que la aplicación | No | Nada que arreglar. Lo que lo dañaría: sección 5, caso 3 | No |
| Sección 4 · **Búsquedas con LIKE:** «jose» encuentra «José», y «belen» no se puede crear si ya existe «Belén». Misma copia, con la intercalación del arreglo D | **Iguales en los dos motores.** «jose» encuentra «José Peña Álvarez», «nunez» encuentra «ÁLVARO NÚÑEZ», «nandu» encuentra «Ñandú» y «senora pena» encuentra «Señora Peña». «belen», «BELÉN» y «  Belen  » (con espacios) no se pueden crear porque existe «Belén», con el mensaje de hoy: «Ya hay una sede con ese nombre en el componente» | No | Arreglo D. Deja reglas para lo que se construya después (ver «Contradicciones y riesgos») | No |
| Sección 4 · **JSON guardado como texto:** la lista completa de campos, además de `notifications.data`. Misma rama, los dos motores | Entre los datos de la aplicación, **solo `notifications.data`** (los avisos de la campana), que la aplicación consulta con LIKE (arreglo B). Las columnas internas de Laravel que también guardan JSON como texto (`jobs.payload`, `failed_jobs.payload` y `job_batches.failed_job_ids`) la aplicación no las consulta. Las 6 columnas JSON (`auditorias.datos`, `avisos.roles`, `colaboradores.dias_descanso`, `componentes.config`, `componentes.modulos` y `tipos_turno.dias`) son de tipo JSON en los dos motores, y ninguna consulta usa operadores JSON. MySQL reordena las claves dentro del JSON: a la aplicación no le afecta; a 6 pruebas sí | No | Las 6 pruebas, arregladas en J: comparan sin importar el orden de las claves | No |
| Sección 4 · **Autorreferencias** (filas que apuntan a otra fila de la misma tabla). Misma copia | Las marcaciones corregidas apuntan a filas más nuevas, y una carpeta quedó movida dentro de otra más nueva. Se copiaron bien: la herramienta las enlaza al final | No | Nada que arreglar | No |
| Sección 5, caso 1 · **La copia se corta a la mitad.** Se mató la copia con su transacción abierta, mientras escribía. Rama `ensayo/postgresql`, de MySQL 8.0.46 a PostgreSQL 18.7 | Quedaron 0 filas y ninguna transacción colgada. Repetirla desde cero dio «Todo coincide» en 9 s. Si la copia ya hubiera terminado, la herramienta se niega a copiar encima («El destino no está vacío»), así que no puede duplicar | No | Repetir desde cero | No |
| Sección 5, caso 2 · **Las secuencias quedan atrasadas** (provocado: un contador devuelto a 1). Misma rama, PostgreSQL 18.7 | La persona ve «500 Server Error» al guardar y no se guarda nada (PostgreSQL avisa de un número repetido, código 23505). Pierde lo que había escrito en el formulario, y cada intento gasta un número | De lo guardado, nada. Lo que la persona estaba escribiendo, sí | **Se evita:** la copia ajusta los contadores y su verificación lo detecta antes de abrir («está atrás» y «NO abra el sitio»). La guía de despliegue trae la instrucción que los corrige | No |
| Sección 5, caso 3 · **Las horas quedan corridas cinco horas** (provocado). Misma rama, PostgreSQL 18.7 | Las 3 tablas tocadas salen con las mismas filas pero «DIFIERE», con avisos de fechas en el futuro (por ejemplo, 48 auditorías y 9 derivaciones). **Se detecta antes de abrir** | No, si no se abre: la verificación lo marca | La causa típica sería otra herramienta que lea las horas en UTC (la hora universal). Esta lee con la zona de la aplicación, y la guía prohíbe cambiar su conexión (`COPIA_DB_URL` y `COPIA_DB_CHARSET`) | No |
| Sección 5, caso 4 · **Las tildes se dañan al copiar** («BÃ¡sica»; ya pasó en una base local). Provocado de dos maneras. Misma rama, de MySQL 8.0.46 a PostgreSQL 18.7 | (a) Leyendo MySQL en latin1 (otra codificación), la copia se detiene en la primera tilde: PostgreSQL rechaza el carácter, la copia se deshace entera y dice la tabla y el id. (b) Si el daño ocurre después de copiar, la verificación marca «DIFIERE» y «2 valores con tildes dañadas en el destino y 0 en el origen» | Con tildes, no: se detiene o se detecta. **Riesgo que queda:** si se forzara latin1 con textos sin tildes pero con emojis, los emojis quedarían como «?» sin aviso | La guía prohíbe cambiar la codificación de la copia (`COPIA_DB_CHARSET`) | No |
| Sección 5, caso 5 · **Un dato que PostgreSQL no acepta:** un carácter nulo (`\0`) en un nombre, que MySQL sí acepta. Misma rama, de MySQL 8.0.46 a PostgreSQL 18.7 | La copia se detiene con «tabla colaboradores, id=3: el valor de nombre trae el carácter nulo» y el destino queda vacío | No: nada se pierde en silencio | Se corrige el dato en MySQL y se repite la copia | No |
| Sección 5, caso 6 · **Dos personas a la vez.** La misma sede, 3 rondas de 2 procesos en cada motor; y casos creados a la vez, con el arreglo A (2 procesos). Misma rama, PostgreSQL 18.7 y MySQL 8.0.46 | Sede: en todas las rondas, uno la crea y el otro recibe el mensaje de repetida; sin duplicados ni error del servidor. Casos: sin códigos repetidos en PostgreSQL ni en MySQL; y, según la bitácora, ninguna sede quedó desactivada con personas dentro | No | Casos: arreglo A. Nada más | No |
| Sección 5, caso 7 · **Una migración falla a la mitad** (una provocada, que agrega una columna y después falla). Misma rama, PostgreSQL 18.7 y MySQL 8.0.46 | PostgreSQL deshace toda la migración (ni la columna ni su registro), y el reintento parte de una base limpia. MySQL deja la columna creada y el reintento falla con «columna duplicada»: hay que limpiar a mano | No | Nada: en esto PostgreSQL es mejor que hoy | No |
| Sección 5, caso 8 · **PostgreSQL se apaga en seco** (`docker kill`) mientras se simulaban las marcaciones de 150 personas. Misma rama, PostgreSQL 18.7 | El simulador recibió el error de conexión y se detuvo. Al encender, PostgreSQL se recuperó solo en 0,07 s, con las 336 marcaciones confirmadas: ninguna duplicada ni sin persona. Repetir la simulación siguió normal (523 marcaciones, sin duplicados). En el código, cada marcación es una transacción y, si falla, se borra la foto ya escrita: la persona ve un error y debe volver a marcar | Lo no confirmado no se guarda, y la persona lo ve | La persona vuelve a marcar. Nada que arreglar | No |
| Sección 5, caso 9 · **Entran 400 personas** (`turnos:simular-dia --personas=400`, dos veces por motor). Misma rama, PostgreSQL 18.7 y MySQL 8.0.46 | MySQL tardó 139,7 s y 119,6 s; PostgreSQL, 127,3 s y 127,9 s. Sin errores: **no es más lento** | No | Nada que arreglar | No |
| Sección 5, caso 9 · **Se agotan las conexiones** (se ocuparon las 100 de PostgreSQL). Misma rama, PostgreSQL 18.7 | Cualquier pantalla, también la de entrar, mostró «500 Server Error» hasta que se liberaron; después volvió sola. MySQL hace lo mismo, con 151 por defecto | No se pierde lo guardado | Los procesos de PHP (`pm.max_children` de php-fpm, o los de Apache), más el cron y la cola, por debajo de `max_connections`, con margen; o un agrupador de conexiones (PgBouncer o RDS Proxy). **La cuenta está en la guía de despliegue (2.3).** Por cada servidor de la aplicación: los procesos de PHP, más 5 del cron, 0 de la cola (no hay trabajador, DOC-32 PA-07) y 5 a mano. Se propone `pm.max_children = 20`: así cada servidor usa hasta 30. Con 25 % de margen y las 3 que guarda PostgreSQL, `max_connections` debe ser al menos 41 si cada ambiente tiene su base, o 79 si pruebas y producción comparten la instancia; las 100 por defecto alcanzan. No cabe Apache con `mod_php` y sus 150 procesos por defecto. Se confirma con el pico real de la MySQL de producción (`Max_used_connections`) | **No, pero es un ajuste obligatorio del servidor** |
| Sección 5, caso 10 · **Ya se abrió, hay registros nuevos y toca volver a MySQL.** Misma rama, de PostgreSQL 18.7 a una MySQL 8.0.46 nueva | Después de crear en PostgreSQL una derivación (DC-014) y tres sedes, la misma herramienta copió PostgreSQL a una MySQL nueva: todas las tablas iguales en 7 s, y los contadores siguen (la próxima derivación es la 15 y la próxima sede la 10). Con la versión final de la herramienta (46 tablas, sin la cola), la vuelta tardó 5 s, con «Todo coincide». La MySQL original no se toca | No | El procedimiento está en `despliegue-paso-a-paso.md`, 2.6 (rama de ensayo). Antes del corte se ensaya una vez con la copia de producción (PA-11) | No |
| Revisión de QA de los arreglos A a G (2026-12-17). Rama `ensayo/postgresql` | **1 bloqueante, solo de PostgreSQL:** la numeración con vacíos (fila «Consecutivos» de la sección 4). **Menores:** la dirección del archivo de una derivación con el código mal escrito daba error en vez de «No encontrado»; y las credenciales de demostración, que ya están en los datos de demostración de `develop` (`DatabaseSeeder`) y las usa el recorrido automático del ensayo. **Revisado el 2026-12-18:** el despliegue no siembra datos. `bin/deploy.sh` solo corre `migrate --force`, y `db:seed` aparece solo en `docker/ensayo/entrypoint.sh`, que es del ensayo local. **Falta que Edwar confirme que en producción esa cuenta no existe o tiene otra contraseña** | No | El bloqueante y la dirección, arreglados en J. Las credenciales: nada que cambiar en el piloto. La guía de despliegue lo deja escrito (trampa 3): en el corte, la base de destino se deja vacía, solo con `migrate`, y **nunca se corre `db:seed`**. Si se sembrara antes de copiar, `datos:copiar` se negaría («El destino no está vacío»). Si se sembrara después, crearía esa cuenta de superadministración en producción, si allí no existe | No (con J) |
| Revisión de QA · La suite en MySQL 8.0.46. Misma rama | 6 pruebas de Usuarios HC fallaban, y ya fallaban en `develop`: MySQL reordena las claves del JSON de la auditoría. Otra prueba fallaba a veces, por un empate de orden | No: fallaban las pruebas, no la aplicación | Arreglado del lado de las pruebas, en J | No. Pero nadie lo había notado (ver «Contradicciones y riesgos») |
| Revisión de QA · Las dos migraciones nuevas que solo actúan en PostgreSQL (arreglos C y D) reescriben tablas enteras. Misma rama, PostgreSQL 18.7 | En el corte corren sobre la base vacía, antes de copiar. Con 6 144 filas, una tardó 0,85 s y la otra 0,35 s | No | Nada que arreglar | No |
| Revisión de QA · Los criterios de aceptación con prueba automática. Misma rama | Cubiertos en parte: la rama tiene pruebas nuevas para CA-01, CA-02, CA-03, CA-04, CA-07, CA-09, CA-10, CA-30 y CA-31, y una del ingreso (CA-11); la del bloqueo de Seguridad CCTV (CA-22) ya corre en PostgreSQL | No | El resto se escribe cuando los arreglos se rehagan por el flujo normal. En esta spec los CA siguen «Por construir»: esas pruebas están solo en la rama de ensayo | No |

**Lo que no se alcanzó a probar, o el piloto no permite.** En la tabla, con «No se probó», queda
una tarea de Brandon que se repite: la sección 2 con cada entrega nueva de DOC-37 y de DOC-38
(la del 2026-12-18 ya se probó). El recorrido a mano se hizo el 2026-12-18; de él, la carga
masiva no se pudo probar a mano, porque se cerró el 2026-11-30.

Por las reglas del piloto (sin copia de producción y sin conectarse a AWS), lo siguiente queda para
el ensayo con copia de producción (§3, PA-10). La guía de despliegue (2.4) lo trae como lista:

- cuánto dura la copia con datos reales, de ida y de vuelta (CA-13);
- la intercalación y la zona horaria reales de producción (PA-12);
- el RDS PostgreSQL que ya existe (PA-03);
- los QR impresos y los enlaces vigentes (CA-06);
- el pico real de conexiones (2.3).

**Arreglos en la rama de ensayo.** Están solo en la rama `ensayo/postgresql` y anotados en
`ensayo-cambios.md`, en esa rama, con los archivos que tocan y sus pruebas. Cada uno sigue
funcionando igual en MySQL. Los tres commits (`739f7c0`, `9bd7fdb` y `981a342`) ya se subieron.

- **A** · Numerar los casos (derivaciones, Seguridad CCTV y carga masiva) y contar las personas
  dentro de una sede sin pedir el bloqueo junto con el conteo (causa 1).
- **B** · La analítica de supervisión, el retiro de los avisos al atender una derivación, las
  direcciones mal escritas que dan «No encontrado» y el mensaje de documento repetido en Usuarios HC
  (causas 2, 3, 5 y 6).
- **C** · Los números «sin signo»: una migración que solo actúa en PostgreSQL agranda las seis
  columnas pequeñas y rechaza los negativos en 48 columnas; tres pruebas adaptadas (causas 4 y 7).
- **D** · Buscar, repetir y ordenar sin distinguir mayúsculas ni tildes: una migración que solo
  actúa en PostgreSQL crea la intercalación `documenta_ci_ai` y la pone en 181 columnas de texto
  (causa 8).
- **Pruebas** · Un ajuste en la preparación de las pruebas para que la suite completa no se corte a
  los 300 s en Windows. No toca la aplicación.
- **F** · Documenta en Docker con PostgreSQL 18 (lo pidió Edwar, según la bitácora).
- **G** · El flujo «Ensayo PostgreSQL 18» en GitHub y un candado para que «Desplegar» no corra
  desde esta rama (lo pidió Edwar, según la bitácora).
- **H** · La herramienta de copia `php artisan datos:copiar`, de ida y de vuelta (secciones 4 y 5).
  No copia la cola de trabajos (§3).
- **I** · El número de identificación como último criterio de orden, en 11 controladores
  (sección 3).
- **J** · Lo que encontró QA, en tres partes: (1) la numeración con vacíos, un fallo que había
  traído A; (2) la dirección del archivo de una derivación con el código mal escrito; (3) las
  pruebas que fallaban en MySQL.

**Autorización.** La regla escrita de Edwar es «No arregles el código todavía. Si necesitas un
cambio mínimo para seguir probando, déjalo solo en la rama de ensayo y anótalo». Brandon comunicó el
2026-12-17 que Edwar autorizó los cambios de código en la rama de ensayo; **Edwar lo dejó por
escrito el 2026-12-18** (ver «Decisiones»). **Ninguno llega a `develop` ni a `main` sin su
decisión:** si decide migrar, cada uno se rehace por el flujo normal (spec aprobada, plan, tareas,
QA).

**Orden propuesto para rehacerlos** (pedido en la revisión del 2026-12-18). Rige solo si Edwar
decide migrar. Cada pieza lleva su spec, su plan, sus tareas y QA, con un PR a `develop` y después
a `main`.

Todos funcionan igual en MySQL, así que pueden llegar a producción antes del cambio de motor.
Ninguno arregla algo que hoy falle en producción: lo que arreglan falla solo en PostgreSQL. Por
eso el orden sigue dos criterios: qué dejaría sin funcionar a la gente el día del cambio, y qué
depende de qué.

0. **Antes, o a la par, la parte 3 de J y el ajuste «Pruebas».** Solo tocan pruebas. Con ellos
   vuelven a pasar las 7 pruebas de MySQL que hoy fallan en `develop`. Así la suite de MySQL queda
   limpia y sirve para verificar lo demás.
1. **La numeración de los casos y las sedes: A y la parte 1 de J, juntas.** Sin esto, en
   PostgreSQL no se crea ningún caso (derivación, Seguridad CCTV ni carga masiva) ni se desactiva
   una sede (causa 1). J no va sola: corrige el fallo que trajo A. Y A sin J daría DC-001 con las
   derivaciones viejas sin número, que también existen en producción.
2. **B, con la parte 2 de J.** Primero el retiro de los avisos al atender una derivación: sin él,
   en PostgreSQL no se atiende ningún caso. Después la analítica de supervisión, las direcciones
   mal escritas (la parte 2 de J es una más) y el mensaje de repetido de Usuarios HC.
3. **C y D, las dos migraciones que solo actúan en PostgreSQL** (números sin signo e intercalación).
   En MySQL no hacen nada. Deben estar en `main` antes del corte, porque el corte crea la base con
   ellas. D trae, además, la regla para las columnas de texto nuevas.
4. **I, el desempate por `id`.** No rompe nada sin él, pero deja las listas iguales en los dos
   motores y estables entre páginas, también en MySQL.
5. **H, la herramienta de copia.** Hace falta antes del ensayo con copia de producción (PA-10) y
   del corte.

F y G (Docker y GitHub del ensayo) no se llevan: la configuración de Docker la trae DOC-32, y las
pruebas en PostgreSQL de los PR a `main` las pide CA-21.

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.12 | 2026-12-25 | **La entrega 1 queda aprobada** por José, con la aprobación que le dio Edwar (lo comunica José; no está en `fuentes/`). PA-04, 05, 06, 07, 08, 21, 22 y 23 resueltas. PA-36 resuelta en parte (Laravel no espera a la mudanza). Nota de tiempos en C-15. En los criterios de la entrega 1 solo se quitó el «según PA-0X». El resto de la spec sigue en Borrador. Redactó el especificador |
| 0.13 | 2026-12-25 | Tres decisiones de José sobre el plan de la entrega 1, con la aprobación que le dio Edwar (lo comunica José): CA-36 suma sus exclusiones; la rama `chore/ci-runner-propio` la fusiona Edwar al volver y la entrega no la espera; CMP-07 entra. Corregido el dato de esa rama: corre la suite en MySQL 8.4, no en SQLite. Redactó el especificador |
| 0.14 | 2026-12-25 | Notas de construir y revisar la entrega 1 (lo comunica José). CA-09: la simultaneidad se verifica también en MariaDB y se corrige el error `1213` que ya pasa al numerar. CA-34: precisiones sobre Seguridad CCTV y carga masiva, sin cambiar lo que pide. «Contradicciones y riesgos»: bloqueos mutuos (con lo medido por `qa` con tres o más registros a la vez) y carga masiva. §3 bis: la copia se conecta directo a la base. Candidatos C-17 y C-18. Redactó el especificador |
| 0.15 | 2026-12-26 | Notas de la pasada 2 de `qa` (CMP-03 y CMP-04; lo comunica José). Dirección con letras pegadas al número: es un cambio visible y queda anotado (§ «Entrega 1» y §1). CA-35: precisiones sobre «recepciones» y sobre las direcciones «bien escritas», sin cambiar lo que pide. «Contradicciones y riesgos»: fallos que solo se ven en PostgreSQL. Candidato C-19. Redactó el especificador |
| 0.16 | 2026-12-26 | **PA-04 reabierta:** con la técnica elegida, buscar en PostgreSQL es mucho más lento; bloquea CMP-06 y las tareas que siguen. Opciones a a d; el arquitecto recomienda d y decide José. «Contradicciones y riesgos»: con los datos de demostración no se ve. Candidatos C-20 y C-21. Redactó el especificador |
| 0.17 | 2026-12-26 | **Decisiones de José** (con la aprobación completa de Edwar; lo comunica José). **PA-04 resuelta:** la intercalación queda para igualdad, repetidos y orden, y toda búsqueda pasa por un solo punto común, en la entrega 1; ninguna búsqueda pasa de 1 s; extensión `unaccent` (falta confirmarla con AWS); CMP-12 mide con volumen. CA-01: precisión de su prueba. CA-31, CA-32, § «Entrega 1» y §1: «Orden» ya no acepta decimales (segunda excepción a «no cambia nada»). Riesgo en MariaDB con tres o más a la vez, aceptado. PA-12: conteos y largos máximos. PA-36: Laravel 12.77.0 o posterior. Redactó el especificador |
| 0.18 | 2026-12-26 | Hallazgos de construir y medir la entrega 1, con datos inventados. **Riesgo abierto:** documentos y auditoría pasan de 1 s con volumen (también MariaDB en documentos); decide José y CMP-12 no se da por cumplida en ese punto. Diferencias conocidas entre motores al buscar (§1). Dos mejoras en casos de borde (§ «Entrega 1»). Candidatos C-22 a C-26. **Sin cambios en lo que construye la entrega 1, en los criterios ni en PA-04.** Redactó el especificador |
| 0.19 | 2026-12-26 | Resultados de la verificación de CMP-12: CA-32 y CA-38 cumplen; cinco registros de casos a la vez en PostgreSQL, 0 errores de 600. Riesgo aceptado en MariaDB: cifra nueva (68 de 180 con cinco a la vez). Constancia de las dos copias con datos de demostración (PA-23). Rapidez: entran las cifras de la medición final (CMP-12), que no cumple en documentos ni en auditoría, y la recomendación del arquitecto; sigue pendiente de la decisión de José. **Sin cambios en los criterios de aceptación.** Redactó el especificador |
| 0.20 | 2026-12-26 | Dato de AWS (lo comunica José, con la aprobación completa de Edwar desde el 2026-12-25; no está en `fuentes/`). **PA-04, punto 3, confirmado:** `unaccent` 1.1 disponible en el RDS (PostgreSQL 18.3) y la cuenta de Documenta puede crearla; lo construido no cambia. `cem_app1` en `en_US.UTF-8`. Nota para un índice futuro («Contradicciones y riesgos»). Candidato C-27 para la entrega 2. **Sin cambios en los criterios de aceptación ni en las reglas; la rapidez sigue abierta.** Redactó el especificador |
| 0.21 | 2026-12-26 | **Decisiones y datos de José** (con la aprobación completa de Edwar; lo comunica José; no está en `fuentes/`). **PA-04, criterio de rapidez nuevo:** como mucho 1 s, o como mucho un 20 % más que MariaDB en la misma medición, con el volumen de producción; el inventado, como referencia (§1, PA-04 y CMP-12). JIT apagado para la cuenta de Documenta; contar y paginar (C-28) y `pg_trgm` (C-29), se revisan después del corte; falta medir. **Volúmenes de producción** en «Medido en producción»; PA-12 resuelta en parte (faltan la zona de la aplicación y el pico de conexiones). C-22: medir «En turno» con 37.500 marcaciones. Riesgo en MariaDB con cinco a la vez, sigue aceptado. C-26: no se cambia «MySQL» en `CLAUDE.md`. **PA-25, PA-27 (límite 2027-03-31), PA-28, PA-30 y PA-31 resueltas**; PA-28, distinto de lo propuesto: el servidor de pruebas va con archivos en disco y sin S3 (§4-E). **PA-36 ampliada** a las dependencias, desde la punta de `feature/doc39-mudanza-aws`. **Ampliada el mismo día, sin cambiar de versión:** resultados de la rapidez con el JIT apagado (CMP-15): con el volumen de producción cumplen todas las búsquedas (CMP-12 y «Contradicciones y riesgos»); con el inventado, que no decide, no cumplen tres. A la vista, para José: a 1.000 filas por día, `documentos` llegaría al corte con más filas que las medidas; por encima de 53.462 con filas del ancho real no se ha medido, y el inventado, con filas más anchas que las reales, no lo predice por sí solo (C-28, C-29; su decisión no cambia). Para revisar en el ensayo con datos reales: la base medida con el volumen de producción tiene filas más ligeras en otras tablas (CMP-12; el veredicto no cambia). **Puente del camino B** creado por AWS y probado (lo comunica José, 2026-12-26; no está en `fuentes/`): sin usuario, consultas ni datos; queda apagado hasta el ensayo con datos reales («Medido en producción y ya hecho» y §3 bis). C-22 medido: «En turno», 1368 ms en MariaDB y 526 ms en PostgreSQL. Segunda subida de archivos a S3 en «Medido en producción y ya hecho». La entrega 1, construida y verificada; faltan la revisión final de `qa` y el commit. **Sin cambios en los criterios de aceptación `CA` ni en las reglas `RN`.** Redactó el especificador |
| 0.22 | 2026-12-26 | **La entrega 3 queda aprobada** (José, con la aprobación completa de Edwar; lo comunica José; no está en `fuentes/`). **PA-01** (se migra; motor, proveedor y archivos la misma noche; orden 1, PA-36, 3, 4, 2 y 5), **PA-02** (Fargate), **PA-20** (DOC-39 manda) y **PA-32** (el cron sigue apagado) resueltas; P-1 a P-5 del plan respondidas. **P-5:** pasada por cron cada noche, con candado y la última en la ventana del corte, sin servicio ni `inotifywait` (§4-A y CA-47). CA-42 (P-2) y CA-44 (P-3) ajustados; §4-E (P-4). Datos anotados: entrega 1 en `develop` (PR 120), bloqueo del PR a `main`, resultado de PA-36 y cifras indicativas de CMP-16. PA-40 y PA-41 nuevas. DOC-40 ya tiene commit local (`ef76bff`, rama `ensayo/aws`, sin push). Correcciones pedidas por `qa`: C-14 (queda para la entrega 4 la primera pasada de miniaturas), CA-24 apunta a PA-40, la nota sobre PA-01 en «Contradicciones y riesgos», y se declaran la fila «Ambiente» de la constitución y el almacenamiento local de `CLAUDE.md`. Sin cambios en las reglas `RN`. Redactó el especificador |
| 0.23 | 2026-12-27 | **Decisiones de José** (con la aprobación completa de Edwar; lo comunica José; no está en `fuentes/`). PA-36, opción 1 (en curso). **PA-40** (al menos una semana en el ensayo de AWS, dos ensayos completos con datos reales, pruebas en MariaDB hasta el corte) y **PA-41** resueltas; **CA-24** cambia, y §3, §4-E, §8 y CA-13 con él. **CA-44** precisado (imagen rota). **Pasada nocturna como `root`** con copia del guion fuera de la web (§4-A, CA-47). «En turno» aceptado; CMP-16 cerrada; C-28, primera mejora tras el corte; C-30 y C-31 nuevos. Insumos, sin aprobar, para las entregas 4, 2 y 5. Estado: entrega 3 construida (`3f5f472` a `0a8bb61`, sin push). Apache, UTC y `us-east-2` confirmados. **PA-42 a PA-49** nuevas. Sin cambios en las reglas `RN`. **Puesta al día el mismo día, por la revisión de `qa` (pasada 4 de la entrega 3):** ARC-13 construida; PA-36 hecha (`c18af35`); PA-42 y PA-43 según lo construido, con PA-43 abierta y un riesgo nuevo de la pasada como `root` a la espera de José. Sin cambios en los criterios, las decisiones ni el estado de las entregas. Redactó el especificador |
| 0.24 | 2026-12-28 | **Lo comunica José, con la aprobación completa de Edwar** (no está en `fuentes/`). **Las entregas 4, 2 y 5 quedan aprobadas.** Ensayos con datos reales por José, sin esperar el concepto jurídico, con borrado al terminar cada uno y hasta 48 horas cargados (§3, §4-E, §5). **PA-10, PA-29, PA-34, PA-35, PA-42 y PA-44 a PA-49** resueltas; **PA-26** solo en parte (el corte sigue abierto); **PA-43** abierta (la pasada no se instala); **PA-50** nueva (ensayo de la vuelta de los archivos). Criterios: cambian CA-12, 13, 19, 20, 24, 29, 48, 49, 51 y 53; **CA-55** nuevo (alerta de la pasada). Vuelta atrás, monitoreo y registros ajustados (§4, §10); enmienda propuesta a la fila «Ambiente». **Contradicciones con lo escrito por Edwar y choques con la constitución, a la vista.** Sin cambios en las reglas `RN`. **Datos que faltaban, el mismo día y sin cambiar de versión** (lo comunica José): el DNS lo administra él desde Hostinger (Q12 y la parte de DNS de P4-18); el VPS tiene respaldos semanales del proveedor, del servidor completo y en Estados Unidos, por unas dos semanas (Q22), que no son la vuelta atrás. La constancia de borrado anota los respaldos del RDS y los del VPS (§5, CA-20); el choque de esos respaldos con §5 y con el concepto jurídico queda anotado, sin resolver. **Ajustes tras los planes, el mismo día y sin cambiar de versión** (los pidió el arquitecto): la imagen del ensayo 3 del 2026-12-28 (`ensayo/aws-3`) trae las dos extensiones, no siembra por defecto y fuerza el detalle de errores apagado (nota para el arquitecto y C-13); José saca a mano un snapshot del VPS antes de cada noche que toque producción (lo comunica José; §4, §5, «Contradicciones y riesgos»); no sacarlo con una base temporal con datos reales creada es propuesta del arquitecto, pendiente de José (PA-52); §4 precisa que la copia inversa a MariaDB está probada solo con datos de demostración (CA-38). Antes de la revisión de `qa`: la misma precisión en «Contradicciones y riesgos» y una nota en la tabla de la decisión A/B (§3 bis), sin reescribirla; CA-20 nombra además los snapshots manuales, **por coherencia con §5, no es una regla nueva**. Sin otros cambios en criterios ni en reglas `RN`. **Correcciones tras `qa`, sin cambiar de versión:** la regla de no sacar snapshot con una base temporal con datos reales queda como propuesta del arquitecto, no como dicho de José (§5, «Medido en producción», «Contradicciones y riesgos»; **PA-52** nueva); **DOC-32 PA-18 sigue en pie** antes del primer ensayo con datos reales, porque José solo levantó el concepto (**PA-51** nueva); la frase de que ningún ensayo prueba la producción migrada por el despliegue queda condicionada al orden del ensayo 2 frente al paso a `main` (lo fija el plan); la 1:00 es hora de Colombia. **Ajustes para coincidir con los planes, sin cambiar de versión:** dos choques abiertos con el principio VIII (el disparo de `main` hacia AWS no se ve antes en pruebas, y publicar un arreglo a mano con la marca puesta; §4 y «Contradicciones y riesgos»); CA-53 dice que la marca se prueba en el servidor de pruebas; CA-24 señala como interpretación del plan, sin confirmar, que la semana cuenta desde el ensayo real 1 (Q16); PA-12 pide la zona horaria antes del primer ensayo; **PA-53** nueva (snapshot en la noche del `down` y `up`). **Observaciones de `qa`, sin cambiar de versión:** CA-53 dice que probar la marca solo en el servidor de pruebas lo propone el plan y no es decisión de José; §4-C aclara que sembrar a mano en la base propia del ensayo no contradice que la versión de producción nunca siembra sola. **Avance de PA-36, sin cambiar de versión** (lo comunica José, 2026-12-28): «el PR de PA-36 ya está fusionado en develop y desplegado en el servidor de pruebas. Probé el sitio a mano y todo sigue funcionando.» Se corrige el estado en la nota de la 0.23, «Ya hecho», la fila PA-36 y «Contradicciones y riesgos»; todavía no está en `main`, que sigue bloqueado. **Sin cambiar de versión:** PA-54 abierta: registros de RDS frente a §10 (señalado por qa de AWS-08, 2026-12-28). Sin cambios en los criterios ni en lo decidido |
| 0.25 | 2026-12-28 | **Respuesta escrita de Edwar (F-16)** sobre lo que frena `main`: a DOC-35 le faltan **PWD-01, PWD-10 y PWD-12**, en ese orden (la spec decía solo PWD-10 y PWD-12), y **DOC-37 no se publica como está** (CLI-06, CLI-07, textos, `qa` y verificación en MariaDB y en Pruebas). `main` sigue bloqueado hasta que se cumplan las dos. Lo comunica José: Brandon ejecuta DOC-35, José hace los pasos de servidor, previsto del 28 al 30 de diciembre; la entrega 3 está en `develop` (PR #122) y en el servidor de pruebas, con las comprobaciones a mano pasadas; carpetas y ramas de la entrega 1 y PA-36 borradas, y la rama remota de la entrega 3; AWS construye la imagen del ensayo 3. Anotado que 2 de las 4 migraciones pendientes son de DOC-35 y DOC-37. Sin cambios en criterios, preguntas abiertas ni reglas `RN`. Redactó el especificador |
| 0.26 | 2026-12-28 | **Lo comunica José, con la aprobación de Edwar** (no está en `fuentes/`). Tres reglas para encender el servicio en AWS, tras el primer intento fallido del ensayo 3 (§4; **CA-56** nuevo); comparación de una marcación y una auditoría en el corte (**CA-05**); regla de vulnerabilidades de la noche del corte (**CA-49**; **PA-55** nueva); COR-09 (**CA-57** nuevo); el guion del servidor viejo sin y con la marca (**CA-53**). **CA-27 pasa a parcial** (COR-06; **PA-56** nueva). Datos de AWS: respaldos del RDS (14 días, 1 copia manual), 203 archivos de DOC-40 borrados, cargas a medias, permisos del ensayo, Inspector del ensayo 3, balanceador a 120 s y tamaño de la tarea. Contradicciones a la vista (DOC-40 PA-04; alcance de la marca). Retirada la nota «Para el arquitecto» de la 0.25. Sin cambios en las reglas `RN`. Redactó el especificador. **Puesta al día de estados, sin cambiar de versión** (2026-12-29): la tabla «Entregas», §4 (la bajada de archivos ya existe) y la columna «Prueba» de CA-05, 13, 17, 18, 19, 20, 23, 47, 49, 53, 54 y 57 dicen lo construido y lo que falta; después, también CA-12, 48 y 55 y los de las entregas 1 y 3, según sus tareas, y la revisión aparte de `qa` del guion (CA-53). Sin cambios en criterios ni reglas |
| 0.27 | 2026-12-29 | **Lo comunica José:** el corte pasa a la noche del domingo 3 de enero (o del 10 si el ensayo no sale bien), con un solo ensayo con copia real y el servidor de pruebas en PostgreSQL después del corte. Sección nueva «Calendario del 3 de enero: lo que incumple o aprieta» (CAL-01 a CAL-32); PA-57 nueva; anotados los criterios y preguntas afectados. **Ningún criterio cambió de texto, ninguna pregunta se cerró y ninguna regla `RN-NN` cambia.** Redactó el especificador |
| 0.28 | 2026-12-29 | **Lo comunica José** (tarde): PA-50, PA-52 y PA-53 resueltas; la aceptación de una vulnerabilidad puede ir en el PR de COR-08, que no se fusiona la noche del corte; los `rm` de §2.9 del guion, «sin probar». Entregas 4, 2 y 5 en `develop` (PR 126). Choques en «Nuevo en la 0.28». **Ningún criterio cambió de texto y ninguna regla `RN-NN` cambia.** Redactó el especificador |
| 0.29 | 2026-12-30 | **Lo comunica José:** reserva del `down` y `up` (31 o 1); presencia suya al crear la identidad de PA-50; §2.9 se prueba el viernes 1 y sigue «sin probar»; COR-08 después del corte y antes del primer cambio publicado, no antes del 4; C-32 nuevo; `main` en `3db988b` y `develop` en `ef08a0f`; las altas de la imagen, en rama propia. **Datos de AWS y del servidor actual:** cuenta y presupuesto compartido (PA-51, resuelta en parte); anticipo de Inspector con 2 críticas y unas 25 altas, sin aceptar; `perl` no se quita todavía; ensayo 3 en 0 y bucket de pruebas vacío; `char(36)`; certificado al 20 de febrero; 0 correos con espacio dentro; tramo al puente sin cifrar; pico de conexiones el domingo 3. **Ningún criterio cambió de texto y ninguna regla `RN-NN` cambia.** Redactó el especificador |
| 0.30 | 2026-12-30 | **Lo comunica José:** el corte pasa a la noche del viernes 1 de enero (sin fecha de reserva), con el único ensayo real el jueves 31. PA-37, PA-43, PA-51, PA-54 y P4-17 resueltas por él; PA-55, PA-56 y PA-57 abiertas; PA-58 nueva. Calendario rehecho (CAL-01 a CAL-37). CA-47 anota que antes del corte no hay cron. Más tarde: esta noche sí se anuncia la versión; llegó la lista de Inspector (2 críticas y 25 altas; José firma las suyas, las de Edwar pendientes); `linux-libc-dev`, en corrección; C-33. **Ningún criterio perdió texto y ninguna regla `RN-NN` cambia.** Redactó el especificador |
| 0.31 | 2026-12-30 | **Lo comunica José:** corte la noche del jueves 31 (o del viernes 1), con el único ensayo ese día de 7:00 a 14:00. Reemplaza el calendario del 1 de enero (ensayo el 31 y corte el 1). CA-12 y CA-52 cambian; CAL-38 a CAL-43 nuevas. Ninguna regla `RN-NN` cambia. Redactó el especificador |
| 0.11 | 2026-12-25 | **Lo comunica José:** Edwar le dio aprobación completa de DOC-39 y las decisiones las toma él (no está en `fuentes/`). Decisiones de José: copia única en la ventana con `datos:copiar`, sin DMS (PA-24 resuelta, CA-45 retirado, CA-54 nuevo, corte de 30 a 60 minutos); el cron sigue apagado en el VPS (PA-32, sigue abierta); C-12 a C-14 pasan a criterio o PA al revisar las entregas 3 y 4; 150 MB por tanda (C-15). PA-39 nueva (binlog). Ajustadas PA-26, PA-27, PA-37 y PA-38. **Entrega 1, sus criterios y sus preguntas, sin cambios.** Redactó el especificador |
| 0.10 | 2026-12-25 | **La spec cubre la mudanza completa y sale por entregas** (pedido de José). Entra F-15, lo medido en producción y lo ya hecho (lo comunica José). Entrega 1 (arreglos A a J sin F ni G) aprobable sola, con CA-32 a CA-40 y los CA-01 a 04, 07, 09 a 11, 22, 30 y 31. Dos caminos para los datos (DMS o `datos:copiar`), archivos en S3, tareas programadas, versión de producción, lo compartido, pruebas y corte. PA-20 a PA-38 (sin PA-33) y CA-41 a CA-53. Se deja a la vista la copia de producción hecha antes del concepto jurídico. **Nada queda aprobado.** Después, el mismo día, candidatos C-11 a C-16 con los insumos de José (algunos informados por AWS): no cambian el alcance, los criterios ni la entrega 1. Redactó el especificador |
| 0.9 | 2026-12-18 | **Decisiones de Edwar, 2026-12-18, por escrito.** (1) Autoriza los arreglos A a J de la rama de ensayo, solo allí; ya no es un comunicado de palabra. (2) PA-03 resuelta: PostgreSQL 18 en todos los ambientes; la versión y la región del RDS las lee en la consola de AWS. (3) PA-10 resuelta como proponía la spec. (4) PA-01 sigue abierta; la decide la semana del 21 de diciembre con el piloto completo. (5) Lecturas de conexiones y regla (pico sobre 20: pico × 1,5) en la guía de despliegue. (6) Cuenta de demostración del seeder: pendiente de su confirmación; candidato C-06. **Sin cambios en los criterios de aceptación.** Edwar decide; redactó el especificador |
| 0.8 | 2026-12-18 | **La sección 2, repetida con lo que llegó a `develop` el 2026-12-18** (commit `273d71b`: CLI-05 y CLI-11 a CLI-14 de DOC-37). Las 67 migraciones, de cero y revertidas, sin error. Sin los arreglos, en PostgreSQL fallan las mismas 50 y 3 de las 19 pruebas nuevas, por las causas 1 y 3 ya conocidas; ninguna causa nueva. Con los arreglos, 1480 de 1480. En SQLite no falla ninguna. La repetición queda como tarea de Brandon para cada entrega nueva de DOC-37 y DOC-38. **Sin cambios en el estado, las preguntas abiertas ni los criterios de aceptación** |
| 0.7 | 2026-12-18 | **El recorrido a mano de Brandon, hecho** (rama `ensayo/postgresql` con los arreglos, PostgreSQL 18.7): la derivación DC-001 creada y atendida, el caso de Seguridad CCTV-001 creado y atendido, la sede con personas dentro rechazada y la sede vacía desactivada y vuelta a activar; todo como se esperaba, con los registros de la auditoría. La carga masiva no se pudo probar a mano: se cerró el 2026-11-30. La causa 3 suma que la atención quedó completa. Queda una tarea de Brandon: la sección 2. **Sin cambios en el estado, las preguntas abiertas ni los criterios de aceptación** |
| 0.6 | 2026-12-18 | **Respuesta a la revisión del resultado del piloto** (2026-12-18). (1) Recorrido a mano: a mano solo se subió y se descargó un documento; lo demás queda pendiente, con responsable. (2) Autorización: se pide por escrito, con su alcance, y se dan las cifras reales de la rama frente a `develop` (52 archivos; las de 151 comparaban con `main`). (3) Cuenta de demostración: el despliegue no siembra, y la guía lo deja escrito como trampa 3: nunca `db:seed` en el corte. Falta la confirmación de Edwar. (4) Conexiones: la cuenta con números, con `pm.max_children = 20` y `max_connections` de al menos 41 o 79. (5) Sección 2: tarea con responsable, y lo que ya llegó a `develop` el 2026-12-18. (6) Orden propuesto para rehacer los arreglos. **Corrección:** el fallo DC-001 lo trajo el arreglo A y hoy no pasa en producción, que numera con `max`. La lista de lo que mide el ensayo con copia de producción. C-05 lo toman en DOC-37. La tercera corrida en GitHub dio 1461 de 1461. **Sin cambios en el estado, las preguntas abiertas ni los criterios de aceptación** |
| 0.5 | 2026-12-17 | **Resultado del piloto local, terminado salvo el recorrido a mano de Brandon** (rama `ensayo/postgresql`, PostgreSQL 18.7 y MySQL 8.0.46). Con los arreglos A a D, la suite pasa 1447 de 1447 en PostgreSQL, también la prueba del bloqueo de Seguridad CCTV; las 8 causas quedan resueltas en la rama de ensayo. El flujo «Ensayo PostgreSQL 18» en GitHub y Docker, dos veces en verde. Sección 3: 22 de 22 pantallas y Excel idénticas después del arreglo I. Suite con todos los arreglos (A a J): 1459 pruebas y 0 fallas en PostgreSQL, MySQL y SQLite. Sección 4: copia con `datos:copiar`, 46 tablas iguales (la cola de trabajos ya no se copia, como dice §3), contadores y consecutivos que siguen, y el fallo grave de la numeración con vacíos que encontró QA (arreglo J). Sección 5: los diez «¿qué pasa si…?», ninguno impide migrar; el límite de conexiones es un ajuste obligatorio del servidor. Revisión de QA. Lista de los arreglos A a J y su autorización, comunicada por Brandon (conviene que Edwar la escriba). «Contradicciones y riesgos» suma la regla escrita frente a los arreglos, la intercalación (`ILIKE`, columnas nuevas, versión 18), los vacíos al ordenar, los empates, las conexiones, las pruebas de MySQL que fallaban en `develop`, las migraciones solo de PostgreSQL y la cola de trabajos en la copia (resuelta: la herramienta se ajustó a §3). Nuevo C-05 (hallazgo de DOC-37). Glosario: rama de ensayo, contador y transacción. **Sin cambios en el estado, las preguntas abiertas ni los criterios de aceptación:** el piloto no aprueba la migración ni su fecha |
| 0.4 | 2026-12-17 | Más tarde el mismo día: «Resultado del piloto local» suma lo medido en la rama `ensayo/postgresql` (commit `047f609`, PostgreSQL 18.7): la sección 2 (las dos migraciones nuevas, las 67 de cero y revertidas, la suite de `develop` con las mismas 50 fallas y ninguna nueva), los datos de demostración y la primera parte de la sección 3 (43 pantallas abiertas sin guardar; falla Supervisión, causa 2). Nota de los arreglos en la rama de ensayo |
| 0.4 | 2026-12-17 | Ajustes que pidió Edwar por escrito en `piloto-local.md` (rama `eduDev`, sección 1). **El número pasa de DOC-35 a DOC-39** (DOC-35 ya es «Contraseña personalizada»), también en el diagnóstico y en el índice. «Fuentes» y PA-01: en AWS ya hay un RDS PostgreSQL y el orden de la mudanza lo decide Edwar con el resultado del piloto; PA-01 deja de proponer la opción (a) y PA-03 pide la versión del RDS sin conectarse a él. Las pruebas en GitHub, solo en los PR a `main` (§7, §8, PA-07, CA-21 y enmienda al VII), con la rama `chore/ci-runner-propio` como contexto; nueva PA-15 para los PR a `develop`. DOC-37 y DOC-38 en §9 y CA-27; el borrado lógico de componentes (DOC-37) en §0, §3 y CA-13. **Prevalece lo escrito sobre lo comunicado de palabra:** la migración y su fecha no están aprobadas («Problema», «Decisiones», PA-01, PA-13). Nuevas decisiones de Edwar del 2026-12-17 y nueva sección «Resultado del piloto local», con lo ya medido en el diagnóstico |
| 0.3 | 2026-12-17 | Diagnóstico en PostgreSQL 18 ([`diagnostico-2026-12-17.md`](diagnostico-2026-12-17.md)): las 65 migraciones corren sin cambios (PA-08); 50 pruebas fallan solo en PostgreSQL. Se corrige §0 (sí se busca dentro de los avisos de la campana) y se agregan los números «sin signo» y los errores dentro de una transacción (§0, §6, «Lo encontrado en el código»); nuevos CA-30 y CA-31 |
| 0.2 | 2026-12-17 | Quien comunicó la decisión es Brandon (no Geancarlo). Edwar pide la migración **de inmediato**: queda en «Decisiones» y en PA-01. La versión es **PostgreSQL 18** (PA-03) |
| 0.1 | 2026-12-17 | Borrador. Parte de la decisión de migrar a PostgreSQL con AWS, comunicada por Brandon el 2026-12-17 (Edwar la ratifica al aprobar esta spec), de DOC-32 §5 y de la lectura del código. Propone la enmienda a la constitución (Stack, VII y, según PA-08, VIII) y los cambios a DOC-32, sin modificarlos |

### Constancia de copias (PA-23)

La herramienta de copia (`datos:copiar`) no deja auditoría: cada copia se anota aquí. Las dos se
hicieron en bases locales, con **datos de demostración, sin datos personales**. Horas de Colombia.

| | Copia 1 (ida) | Copia 2 (vuelta) |
|---|---|---|
| Fecha y hora | 2026-12-26, de 11:50:27 a 11:50:32 a. m. | 2026-12-26, de 11:50:53 a 11:50:56 a. m. |
| Quién | El agente `backend`, en la sesión de Claude Code de José | El mismo |
| Origen | MariaDB 10.11, `documenta_cmp12_a` | PostgreSQL 18, `documenta_cmp12_pg` |
| Destino | PostgreSQL 18, `documenta_cmp12_pg` | MariaDB 10.11, `documenta_cmp12_vuelta`, recién migrada |
| Resultado | 46 tablas, 899 filas, «Todo coincide», 4,9 s | 46 tablas, 901 filas, «Todo coincide», 3,4 s |

**Filas por tabla, copia 1:**

- **Con filas (27 tablas):** dependencias 2, notifications 1, users 1, componentes 6,
  grupos_custodia 1, tipos_documento 8, auditorias 325, carpetas 6, dependencia_usuario 1, nodos 9,
  sedes 3, usuarios_hc 20, documentos 2, estadias 6, sede_capacidades 3, usuario_hc_cambios 84,
  usuario_hc_caracterizaciones 11, usuario_hc_fotos 1, usuario_hc_identidades 2,
  usuario_hc_respuestas 54, colaboradores 7, documento_versiones 2, enlaces_turno 1, casos_cctv 2,
  derivaciones 2, marcaciones 298, novedades_turno 41.
- **Con 0 filas (19 tablas):** catalogo_cie10, catalogo_paises, password_reset_tokens, avisos,
  etiquetas, grupo_custodia_usuario, tipos_turno, carpeta_lider, cierres, enlaces_carga,
  puntos_criticos, comentarios_documento, documento_etiqueta, estadia_cambios, estadia_respuestas,
  ausencias, recepciones, supervisiones, comentarios_derivacion.

**Copia 2:** las mismas filas que la copia 1, salvo **carpetas 7 y derivaciones 3**. Antes de volver
se creó en PostgreSQL una carpeta y una derivación para comprobar que llegaban, y llegaron. Las
mismas 19 tablas en 0.
