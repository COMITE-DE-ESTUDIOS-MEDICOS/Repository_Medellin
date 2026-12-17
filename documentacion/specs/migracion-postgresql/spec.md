# Spec: Migración de la base de datos de MySQL a PostgreSQL, en AWS

| | |
|---|---|
| Historia | DOC-35 |
| Tipo | Mejora técnica · no cambia reglas de negocio `RN-NN`; **propone una enmienda a la constitución** (tabla «Stack aprobado» y principio VII) y **cambios a DOC-32** (motor de la base de datos en AWS) |
| Estado | **Borrador** |
| Versión | 0.3 |
| Fuentes | Decisión de Edwar de **migrar a PostgreSQL con AWS**, **comunicada por Brandon el 2026-12-17; Edwar la ratifica al aprobar esta spec**. No hay todavía evidencia escrita en `fuentes/` (PA-13). Lectura del código: `config/database.php`, `config/app.php`, `config/repositorio.php`, `.env.example`, `phpunit.xml`, `.github/workflows/deploy.yml`, `bin/deploy.sh`, las 65 migraciones de `database/migrations/`, las consultas de `app/` y las pruebas de `tests/` |
| Base | DOC-32 (infraestructura y migración a AWS, Borrador v0.6, en especial §3, §5, PA-10, PA-11, PA-24 y C-07) y la comparación `infraestructura/comparacion-aws-kvm8.md` |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | Pendiente (Edwar) |

## Problema

El 2026-11-23 Edwar decidió mudar Documenta a AWS (región Ohio) en enero de 2027 con **EC2 y RDS
para MySQL**, y dejar PostgreSQL para después de la mudanza (DOC-32, PA-10, PA-11 y PA-24). El
2026-12-17 Brandon informó que Edwar aprobó **migrar a PostgreSQL con AWS**. Esta spec dice qué
tiene que cumplir ese cambio de motor; el porqué de fondo lo da Edwar (la plantilla SDD y la
comparación de AWS que trajo Edwar ya proponían PostgreSQL).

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
modifica**: propone sus cambios abajo y Edwar los aprueba junto con ella.

## Palabras que se usan en esta spec

| Palabra | Qué es |
|---|---|
| **Motor (de base de datos)** | El programa que guarda los datos de Documenta. Hoy es MySQL; pasa a PostgreSQL |
| **PostgreSQL** | Otro motor de base de datos, gratuito, que AWS también administra en RDS |
| **RDS** | La base de datos que AWS administra (respaldos, actualizaciones, encendida). Existe para MySQL y para PostgreSQL |
| **SQLite** | Una base de datos pequeña, en memoria, donde corren hoy las pruebas automáticas porque es rápida. Deja pasar cosas que MySQL y PostgreSQL rechazan |
| **Intercalación** | La regla con que el motor compara y ordena textos: si «José» y «jose» son iguales, si «Á» va con la «A» |
| **Migraciones** | Los archivos del código que crean y cambian las tablas, uno por cambio. Hoy hay 65 |
| **Copia de producción** | Una copia completa de la base de datos real, con datos personales |
| **Ensayo** | Hacer toda la migración con una copia de producción, sin cambiar nada de lo que usa la gente, para encontrar problemas y medir cuánto dura |
| **Corte** | El rato en que el sitio queda en mantenimiento mientras se pasan los datos |
| **Vuelta atrás** | Los pasos para regresar a MySQL si algo falla |
| **GitHub Actions** | El servicio que hoy despliega Documenta cuando se fusiona a `develop` o `main`. También puede correr las pruebas automáticas antes de fusionar |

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
| Borrado lógico | Solo las derivaciones (RN-35) |
| Consultas escritas a mano | Unos 17 lugares |
| Búsquedas con LIKE | Unas 30 en el código, más los buscadores de las tablas hechas con Filament |
| Migraciones | 65 |
| Pruebas en GitHub Actions | **Ninguna.** El único flujo (`deploy.yml`) compila y despliega. Las pruebas se corren a mano antes de fusionar, y la verificación contra MySQL también (por ejemplo, con `DB_CONNECTION=mysql` y `--filter`) |
| Otras aplicaciones | Documenta tiene **una sola conexión**, a su propia base. Las apps comparten las cuentas de Authentik por la API de Authentik (DOC-22), no la base de datos. Producción comparte el VPS con SISPAM (`docs/context/project.md`): no se sabe si comparten también el servidor de MySQL (PA-09) |

### 1. Lo que los usuarios no deben notar

Fuera del corte (punto 2), **nadie debe notar el cambio de motor**:

| Qué | Hoy, con MySQL | Con PostgreSQL debe |
|---|---|---|
| **Buscar** | En todos los buscadores (documentos, personas de campo, marcaciones por cédula, «En turno», derivaciones, supervisión, auditoría, usuarios, Seguridad CCTV, Usuarios HC y los buscadores de las tablas) «jose», «JOSE» y «josé» encuentran «José»; «pena» encuentra «Peña» | Lo mismo (la «ñ», PA-05). Cómo se logra lo elige el plan (PA-04) |
| **Signos en la búsqueda** | En documentos, «50%» y «a_b» se buscan como texto, no como comodines | Lo mismo |
| **Lo repetido** | Una sede «Belén» y otra «belen» en el mismo componente no pueden convivir; igual con grupos de custodia, tipos de documento, puntos críticos, códigos de tipo de turno y el correo, el documento y el alias de las cuentas | Lo mismo (PA-06), con el mensaje de hoy y nunca un error del servidor, también si dos personas guardan a la vez |
| **Orden alfabético** | La «Á» va con la «A» y las mayúsculas con las minúsculas: «Ángela» queda junto a «Andrés», no al final | Lo mismo |
| **Orden de las listas** | Buscar por cédula pone primero la coincidencia exacta; las derivaciones pendientes van primero; los datos vacíos quedan en su lugar | Lo mismo. (PostgreSQL pone los vacíos al otro extremo que MySQL: donde se vea, se corrige) |
| **Horas y fechas** | Hora de Bogotá; en pantalla en 12 h («5:09 p. m.»); en los Excel para Nómina y en los campos de fecha y hora, en 24 h; los filtros «desde / hasta» incluyen todo el día | Lo mismo, **para lo guardado antes y después del corte**: ni una hora corrida |
| **Direcciones** | Documentos, carpetas y recepciones se abren por su dirección; los enlaces por cédula `/t/…`, `/d/…` y el de Seguridad CCTV, los QR impresos y los enlaces de carga | **No cambian.** Los códigos de las direcciones pasan tal cual |
| **Dirección mal escrita** | Una dirección con el número o el código cambiado a mano responde «No encontrado» | Lo mismo, nunca un error del servidor |
| **Códigos de los casos** | DC-001, DC-002…; CCTV-001…: nunca se repiten ni se reinician (RN-29), aunque dos personas registren a la vez | Lo mismo |
| **Reportes y cifras** | Reporte de turnos para Nómina, indicadores y Excel de derivaciones, analítica de supervisión (con los casos escalados), reporte y Excel de Seguridad CCTV, numerito de cada pestaña de la campana, quién está en turno (la última marca de cada persona) | **Las mismas cifras** con los mismos filtros |
| **Ingreso** | Authentik liga por el usuario **tal cual** (DOC-22: «ADMINDOCUMENTA» no liga con «adminDocumenta»); el ingreso de emergencia encuentra la cuenta por documento, alias o correo | Lo mismo (el correo, según PA-06) |
| **Tareas programadas** | Cierre de turnos sin salida (RN-20), «no registró entrada» (RN-25), aviso de derivación vencida (RN-33) | Lo mismo, a su hora y una sola vez |
| **Usuarios HC: dos guardan la misma ficha a la vez** | El segundo recibe el mensaje de documento o ficha repetidos | Lo mismo, no un error |

### 2. Lo que sí notan

Lo mismo que ya dice DOC-32 para la mudanza: el rato de mantenimiento, **volver a iniciar sesión
una vez** (las sesiones no se copian), un formulario abierto en ese momento que responde «la página
expiró» y una carga por tandas a medias que hay que repetir. Si el motor cambia la misma noche de
la mudanza (PA-01), es **un solo corte y un solo aviso**; el corte puede durar más que una copia de
MySQL a MySQL, y lo que dure se mide en el ensayo.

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
  | Derivaciones eliminadas | Siguen eliminadas: no reaparecen en el reporte |

- **Los números siguen desde donde iban.** El primer documento, marcación, novedad, caso,
  supervisión, ficha, estadía o registro de auditoría que se cree después del corte recibe un
  número mayor que todos los copiados, sin error.
- **El registro de migraciones queda igual.** Después del corte, desplegar no intenta volver a
  crear tablas que ya existen.
- **Ensayo completo antes del corte real, con copia de producción** (propuesta: dos; el segundo con
  el procedimiento final y cronometrado). En cada ensayo se comprueba:
  - el conteo de filas **tabla por tabla igual** entre MySQL y PostgreSQL;
  - una **muestra campo por campo** de cada tabla principal, con los casos difíciles de la tabla de
    arriba;
  - **los reportes del punto 1** con los mismos filtros, lado a lado, en MySQL y en PostgreSQL;
  - que se recorren las pantallas principales y las direcciones (incluido un QR impreso);
  - **cuánto dura el corte** (se mide, no se supone).

  Queda un informe del ensayo **sin datos personales** en la carpeta de esta spec.

### 4. El corte y la vuelta atrás

- **Aviso** por la campana al menos el día anterior («Enviar aviso»: mantenimiento de tal a tal
  hora, todos vuelven a iniciar sesión). Coordinación sabe que **en ese rato nadie marca turnos**.
- **Franja:** de noche, entre semana, la de DOC-32 PA-08. Si el ensayo mide un corte más largo que
  la franja, se replantea con Coordinación antes de fijar la fecha.
- **Orden** (el mismo de DOC-32 §3): mantenimiento y cron apagado en el servidor viejo → copia final
  → comprobación de conteos y muestra → la aplicación apunta a PostgreSQL → comprobación de las
  pantallas principales → se abre.
- **La MySQL de origen queda intacta y sin escrituras de Documenta** desde que empieza el corte
  hasta que termine el periodo de vuelta atrás (PA-11). No se borra ni se cambia nada en ella.

| Si falla | Cómo se vuelve | Qué se pierde |
|---|---|---|
| Durante el corte, antes de abrir | La MySQL no se tocó: el servidor viejo sale de mantenimiento, se enciende su cron y la aplicación vuelve a MySQL (y el DNS, si fue la misma noche de la mudanza) | Nada: en PostgreSQL nadie alcanzó a escribir |
| Después de abrir | Ya hay datos nuevos en PostgreSQL (marcaciones, casos, documentos). Volver exige otro corte con la **copia de esos datos de PostgreSQL a MySQL**. El procedimiento queda escrito antes del corte (PA-11) | Lo que diga el ensayo; **nunca se vuelve sin traer los datos nuevos** |

Cada vuelta atrás queda anotada (fecha, motivo, quién) en el historial de esta spec.

### 5. Datos personales en el ensayo (Ley 1581 de 2012)

La copia de producción lleva cédulas, nombres, marcaciones con ubicación, casos y, con Usuarios HC,
**datos de salud**. El ensayo respeta lo que ya dice DOC-32 (PA-15b y PA-16):

- la copia **solo va a lugares aprobados** (PA-10): nunca a un equipo personal, a otra nube ni a
  una IA o servicio externo de conversión;
- **ninguna copia sale a AWS** antes de que esté en `fuentes/` el concepto jurídico de DOC-32
  PA-16;
- al terminar cada ensayo, las copias se borran y queda constancia (fecha y quién) en el historial;
- las contraseñas de las bases solo viven en los servidores y en los secretos de GitHub.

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

Propuesta para el principio VII (PA-07):

- En local las pruebas **siguen corriendo en SQLite** (rápidas).
- **GitHub Actions corre la suite completa en PostgreSQL** (la misma versión de producción) en cada
  PR hacia `develop` y `main`, y un fallo impide fusionar. Hoy no hay ningún flujo que corra
  pruebas: es nuevo.
- **Hasta el fin del periodo de vuelta atrás**, GitHub Actions corre la suite también en MySQL,
  porque producción sigue ahí hasta el corte.
- Las pruebas que hoy solo corren contra MySQL (por ejemplo, la del bloqueo al atender un caso de
  Seguridad CCTV) corren también contra PostgreSQL.
- Si la técnica para ignorar tildes (PA-04) solo existe en PostgreSQL, sus pruebas corren solo en
  PostgreSQL: por eso la suite en PostgreSQL es obligatoria y no una verificación a mano.

### 8. Ambientes

| Ambiente | Hoy | Después |
|---|---|---|
| Local | Laragon con MySQL | PostgreSQL, **la misma versión** que producción (PA-03). Los datos locales no se copian: se rehacen con las migraciones, los datos de demostración y la simulación de turnos |
| GitHub Actions | Solo despliega | Además, la suite en PostgreSQL (y en MySQL durante la transición) |
| Pruebas (`develop`) | MySQL del servidor de pruebas | **PostgreSQL primero que producción** (propuesta: al menos dos semanas antes del corte), en AWS si se muda antes (DOC-32 PA-15b) |
| Producción (`main`) | MySQL del VPS srv1915154 | **RDS para PostgreSQL**, en Ohio, sin puerta a internet y con la conexión cifrada (DOC-32 §3) |

**Otras aplicaciones.** En el código no hay rastro de que otra app lea la base de Documenta: tiene
una sola conexión, a su base, y las apps comparten cuentas por Authentik, no la base (DOC-22). Pero
producción comparte el VPS con SISPAM, y no se sabe si comparten el servidor de MySQL ni si alguien
saca reportes con una herramienta conectada directo a la base. Si alguna lo hace, entra en esta spec
y se adapta y se prueba antes del corte (PA-09).

### 9. Lo que está en construcción

DOC-26 (la verificación UHC-17, pendiente, de Edwar), DOC-27, DOC-33 (CCTV-10, pendiente) y DOC-34
se verifican hoy contra MySQL. Con esta spec:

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
| Ya independiente del motor | Búsqueda de Usuarios HC (columnas normalizadas); comparaciones en PHP de duplicados de derivaciones, días de estadía y mediana de CCTV | Nada que hacer |

## Enmienda propuesta a la constitución

Para aprobar por Edwar junto con esta spec. **No se ha modificado `constitution.md`.** Reemplaza la
fila «Base de datos» que proponía DOC-32.

**Tabla «Stack aprobado», fila «Base de datos»:**

| Capa | Tecnología | Diferencia con la plantilla SDD |
|---|---|---|
| Base de datos | **PostgreSQL**; en producción, **RDS para PostgreSQL en AWS**. Pruebas en SQLite en local y en PostgreSQL en GitHub Actions. MySQL hasta el corte de DOC-35 y su periodo de vuelta atrás | La plantilla dice PostgreSQL: ahora coincide |

**Principio VII**, la tercera viñeta pasa a decir:

> - Las consultas con agrupación, uniones, JSON, bloqueos o búsquedas de texto **DEBEN** probarse
>   contra PostgreSQL. La suite completa **DEBE** pasar en PostgreSQL en GitHub Actions antes de
>   fusionar a `develop` y a `main`; en local puede correr en SQLite.

y se agrega, **solo mientras dure la transición**:

> - Hasta el corte de DOC-35 y el fin de su periodo de vuelta atrás, lo que se publique en
>   producción **DEBE** funcionar también en MySQL.

**Principio VIII**, solo si Edwar elige en PA-08 el punto de partida del esquema:

> - Un punto de partida del esquema (la foto de todas las tablas, de la que arranca un ambiente
>   nuevo) no edita migraciones ya desplegadas; se aprueba como cualquier cambio de base de datos.

**Extensión `pdo_pgsql`.** La constitución no lista extensiones de PHP; van en el checklist de
producción de `CLAUDE.md` y en DOC-32 (CA-01 y CA-12): ahí `pdo_pgsql` se suma a `pdo_mysql`
durante la transición y lo reemplaza al cerrarla (ver «Cambios propuestos a DOC-32»).

## Cambios propuestos a DOC-32

Para aprobar por Edwar junto con esta spec. **No se ha modificado `infraestructura/spec.md`.**

| Dónde | Hoy dice | Propuesta |
|---|---|---|
| Glosario, «RDS» | La base de datos MySQL que AWS administra | La base de datos que AWS administra; en Documenta, **PostgreSQL** (DOC-35) |
| §1a, extensiones | `intl`, `xmlreader`, `zip`, `gd`, `pdo_mysql` | Sin cambio en el servidor actual (sigue en MySQL hasta el corte), salvo que PA-01 de DOC-35 elija la opción (b) |
| §2a, contenedores | En pruebas se usa la MySQL que ya tiene el servidor | La base de pruebas fuera de los contenedores: MySQL hasta que pruebas pase a PostgreSQL (DOC-35 §8). La imagen de PHP lleva `pdo_pgsql` y, durante la transición, también `pdo_mysql` |
| §2b, qué se vigila | MySQL y Redis encendidos | **PostgreSQL** (o MySQL mientras el ambiente siga en él) y Redis encendidos |
| §3, tabla, «Base de datos» | RDS para MySQL | **RDS para PostgreSQL** |
| §3, tabla, «Motor de base de datos» | Se mantiene MySQL; PostgreSQL después (PA-11) | **PostgreSQL, según DOC-35.** Cuándo cambia el motor: DOC-35 PA-01 |
| §3, «Hay otra propuesta…» | La comparación usa PostgreSQL; esta spec MySQL | Coinciden en el motor; siguen difiriendo en EC2 o Fargate (DOC-35 PA-02) |
| §3, «Base de datos» (lo que debe cumplir) | La versión de MySQL en RDS es la de hoy o una compatible | La copia, el conteo, los números que siguen y la versión los fija DOC-35 (§3, PA-03) |
| §5, «¿Se migra de MySQL a PostgreSQL?» | Se evalúa después de la migración | **Pasa a DOC-35** |
| Enmienda, fila «Base de datos» | MySQL; RDS para MySQL; PostgreSQL después | La de DOC-35 |
| «Reglas que cambian» | VII si después se aprueba PostgreSQL | VII según DOC-35 |
| PA-01 | Versión de MySQL de producción | Se mantiene: la copia la necesita (DOC-35 PA-12) |
| PA-10 | Resuelta: EC2 + RDS para MySQL | EC2 con Docker + **RDS para PostgreSQL** (DOC-35 PA-02) |
| PA-11 | No en la mudanza; se evalúa después | **Sí, PostgreSQL** (decisión comunicada el 2026-12-17); cuándo, DOC-35 PA-01 |
| PA-24 | Resuelta: EC2 con MySQL | EC2 con **PostgreSQL**, salvo que Edwar elija Fargate (DOC-35 PA-02) |
| CA-01 | … y las extensiones … `pdo_mysql` | Sin cambio (servidor actual), salvo opción (b) de DOC-35 PA-01 |
| CA-10 | … y la MySQL fuera de los contenedores | … y **la base de datos** (MySQL o PostgreSQL, según DOC-35 §8) fuera de los contenedores |
| CA-12 | El `php.ini` con los valores de CA-01 | … con los valores de CA-01 **y `pdo_pgsql`** |
| CA-16 | … MySQL, Redis … | … **PostgreSQL** (o MySQL mientras el ambiente siga en él), Redis … |
| CA-22 | Ensayo: conteo, números, archivos | Igual, y además lo que pide DOC-35 CA-13 a CA-15 |
| CA-26 | Restaurar un respaldo de la base | Un respaldo de **RDS para PostgreSQL** |
| Decisiones | En AWS: EC2 con Docker y RDS para MySQL | Se agrega la del 2026-12-17 (PostgreSQL con AWS, comunicada por Brandon; Edwar la ratifica al aprobar DOC-35) |
| Decisiones, «propuesto» | Mantener MySQL en la mudanza | Se retira |
| C-07 | Evaluación de PostgreSQL | Se retira: es DOC-35 |

Y en `infraestructura/comparacion-aws-kvm8.md`, la línea «Estado» («Edwar decidió EC2 con MySQL»)
se actualiza al aprobar.

## Preguntas abiertas

| PA | Pregunta | Propuesta | Bloquea |
|---|---|---|---|
| PA-01 | **¿Cuándo se cambia el motor?** Edwar pide hacerlo **de inmediato** (comunicado por Brandon el 2026-12-17): falta saber si eso es empezar ya el trabajo para que el corte sea con la mudanza de enero, o pasar producción a PostgreSQL ya, antes de AWS (b). (a) La misma noche de la mudanza a AWS, con ensayo previo; parece ser lo que aprobó Edwar. (b) Antes, en el servidor actual. (c) Después de la mudanza. DOC-32 no lo quería la misma noche: «si algo falla no se sabe si fue la mudanza o el motor» | **(a), con condiciones** que atienden esa razón: (1) **pruebas pasa a PostgreSQL al menos dos semanas antes**, así el motor ya se probó cuando llega la noche; (2) **dos ensayos completos** con copia de producción, el segundo cronometrado y con el procedimiento final; (3) **una fecha de decisión una semana antes del corte**: si el segundo ensayo no cumplió CA-01 a CA-20, Edwar elige entre mudarse con RDS para MySQL y cambiar el motor después (c) o mover la fecha. (b) no se propone: obliga a instalar PostgreSQL en el VPS que comparte SISPAM, trabajo que se pierde en enero (DOC-32 no hace casi nada en el servidor actual), y suma un corte. (c) aísla los riesgos pero cuesta dos cortes, dos avisos y armar RDS dos veces | **Sí** |
| PA-02 | **¿EC2 con Docker y RDS para PostgreSQL** (solo cambia el motor) **o la propuesta completa de Fargate** de la comparación (contenedores administrados, PostgreSQL Multi-AZ, balanceador, WAF…)? | **EC2 con Docker y RDS para PostgreSQL**, salvo que Edwar diga otra cosa. Fargate cambia además el cron y obliga a sacar los archivos del disco (DOC-32 C-06) en la misma mudanza. El tamaño de RDS y si va en dos zonas lo deciden DOC-32 PA-01 y PA-18 | **Sí** |
| PA-03 | **¿Qué versión de PostgreSQL y cómo queda el ambiente local?** La versión es **PostgreSQL 18** (comunicado por Brandon el 2026-12-17; Edwar la ratifica al aprobar esta spec). Falta el ambiente local | **PostgreSQL 18 en local, GitHub Actions, pruebas y producción**, la misma versión mayor en todos; antes del primer ensayo se confirma que RDS ofrece la 18 en Ohio (`us-east-2`) con soporte estándar. En local, PostgreSQL de Laragon o el contenedor de la configuración de Docker de DOC-32; lo eligen Edwar y José en el plan. Los datos locales no se copian (son de demostración). La MySQL local deja de hacer falta cuando la suite en MySQL corra en GitHub Actions | **Sí** |
| PA-04 | **¿Cómo se ignoran las tildes en PostgreSQL?** Es un requisito de comportamiento (§1, CA-01) | La técnica la elige el plan. Hay tres familias: guardar una versión del texto sin tildes ni mayúsculas para buscar (lo que ya hace Usuarios HC, y se prueba también en SQLite); una función de PostgreSQL que quita las tildes al comparar; o una intercalación que no las distinga. Esta spec solo pide el resultado, que se pruebe en PostgreSQL y que una búsqueda no se vuelva notablemente más lenta | Sí (el plan) |
| PA-05 | **La «ñ».** Hoy, con la intercalación de MySQL, «pena» encuentra «Peña» y «peña» encuentra «Pena». ¿Se conserva? ¿Y en el orden alfabético? | **En la búsqueda, igual que hoy** (se confirma en el ensayo con la intercalación real, PA-12). En el orden basta que la «ñ» quede junto a la «n» (regla del español), aunque algún empate cambie de lugar | Sí (el plan) |
| PA-06 | **¿Lo que hoy es repetido sin mayúsculas ni tildes se sigue rechazando?** Sedes, grupos de custodia, tipos de documento, puntos críticos, códigos de tipo de turno, y el correo, el documento y el alias de las cuentas (también al entrar por el formulario de emergencia con el correo en otras mayúsculas) | **Sí, igual que hoy**, con el mismo mensaje. El usuario de Authentik sigue comparándose tal cual (DOC-22). Las personas de campo y Usuarios HC ya comparan cédulas y documentos normalizados: sin cambio | Sí (el plan) |
| PA-07 | **¿Cómo queda el principio VII?** (1) SQLite y verificación a mano contra PostgreSQL, como hoy con MySQL; (2) SQLite en local y la suite completa en PostgreSQL en GitHub Actions, obligatoria; (3) todo en PostgreSQL, también en local | **(2)** (§7). Hoy ningún flujo corre las pruebas: hay que crearlo. Durante la transición, también en MySQL | **Sí** |
| PA-08 | **Migraciones que no corran en PostgreSQL.** La constitución VIII prohíbe editar una migración ya desplegada | No se edita ninguna. Si alguna de las 65 no corre de cero en PostgreSQL, se arma un **punto de partida del esquema** para PostgreSQL (la foto de todas las tablas al día del corte, de la que arrancan los ambientes nuevos y las pruebas; las migraciones nuevas siguen desde ahí), con la viñeta del principio VIII propuesta arriba. Editar una migración desplegada solo como excepción escrita por Edwar. **Diagnóstico del 2026-12-17: las 65 corren de cero en PostgreSQL 18 sin cambios, así que hoy no hace falta el punto de partida**; se vuelve a comprobar con cada migración nueva (CA-16) | Sí (el plan) |
| PA-09 | **¿Alguna otra app, reporte o persona lee directo la base de Documenta?** ¿SISPAM comparte el servidor de MySQL de producción? | En el código no hay rastro (§8). Edwar lo confirma; en el primer ensayo se listan las cuentas de MySQL de producción con acceso a la base de Documenta. Si aparece alguna, entra en esta spec. Si SISPAM comparte el servidor de MySQL, la vuelta atrás y la baja del servidor viejo (DOC-32 C-02) no tocan su base | **Sí (corte)** |
| PA-10 | **¿Dónde y quién hace los ensayos con copia de producción?** (Ley 1581, DOC-32 PA-15b y PA-16) | **En la cuenta de AWS aprobada** (después de DOC-32 PA-16 y PA-18), **los hace Edwar** (tiene el acceso a producción). La conversión corre dentro de AWS o en el servidor actual, nunca en un equipo personal ni en un servicio externo. Las copias se borran al terminar cada ensayo, con constancia en el historial. Sin el concepto de PA-16 no hay ensayo con copia de producción, y sin ensayo no hay corte | **Sí** |
| PA-11 | **¿Cuánto dura el periodo de vuelta atrás y cómo se vuelve después de abrir?** | El de DOC-32 PA-09 (dos semanas sin incidentes): la MySQL de origen intacta y sin escrituras de Documenta; el procedimiento para copiar de vuelta los datos nuevos de PostgreSQL a MySQL, escrito antes del corte y **ensayado una vez** (en el segundo ensayo). Al cerrarlo, una copia final de la MySQL se guarda como respaldo el tiempo de DOC-32 PA-23 y la base de Documenta en el servidor viejo se da de baja | **Sí (corte)** |
| PA-12 | **Datos de producción que faltan:** zona horaria de la aplicación y del servidor de MySQL, intercalación de cada tabla, versión de MySQL (DOC-32 PA-01) y tamaño de la base y de sus tablas más grandes (auditoría, marcaciones, notificaciones) | Edwar los informa **sin compartir el `.env` ni contraseñas**. Con eso el plan elige cómo copiar y estima el corte; el ensayo lo confirma (CA-05, CA-13) | **Sí (ensayo)** |
| PA-13 | La decisión del 2026-12-17 llegó por Brandon y no está en `fuentes/` | Edwar la ratifica al aprobar esta spec y se registra como decisión (D-NN) en `fuentes/` (esta spec no escribe en `fuentes/`) | No |
| PA-14 | **¿Alcanza el calendario?** Hoy es 17/12; la mudanza es en la segunda quincena de enero (DOC-32 PA-19), con fiestas de por medio y DOC-26, DOC-27, DOC-33 y DOC-34 en construcción con las mismas personas | El plan estima el trabajo sin inventar cifras aquí; si no cabe, decide la fecha de decisión de PA-01 | No |

## Criterios de aceptación

Las pruebas automáticas nuevas corren en PostgreSQL (§7). Las verificaciones se escriben en
`tasks.md` como pasos que cualquiera puede repetir.

### Lo que los usuarios no deben notar

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | Con PostgreSQL, cada buscador (documentos, personas de campo, marcaciones por cédula, «En turno», derivaciones, supervisión, auditoría, usuarios, Seguridad CCTV, Usuarios HC y los de las tablas) encuentra «José Peña» al escribir «jose», «JOSE», «josé» y, según PA-05, «pena» | Por construir (`test_ca01_los_buscadores_ignoran_mayusculas_y_tildes`) |
| CA-02 | En la búsqueda de documentos, «50%» y «a_b» se buscan como texto: no traen documentos que no los contienen | Por construir (`test_ca02_los_signos_se_buscan_como_texto`) |
| CA-03 | Según PA-06: crear una sede «belen» donde ya hay «Belén» (y lo mismo en grupos de custodia, tipos de documento, puntos críticos, códigos de tipo de turno y correos de cuentas) se rechaza con el mensaje de hoy; dos guardados a la vez dejan uno y el otro recibe el mensaje, nunca un error del servidor | Por construir (`test_ca03_lo_repetido_sin_mayusculas_ni_tildes_se_rechaza`) |
| CA-04 | «Ángela», «andrés» y «Beatriz» se ordenan A-a-B; buscar por cédula pone primero la coincidencia exacta; las derivaciones pendientes salen primero; una fila con un dato vacío queda en el mismo lugar que hoy en las listas que ordenan por ese dato | Por construir (`test_ca04_el_orden_de_las_listas_no_cambia`) |
| CA-05 | Las fechas y horas copiadas se ven iguales que en MySQL (muestra de marcaciones, casos de derivación y de Seguridad CCTV, supervisiones, estadías y auditoría, comparada una a una en el ensayo); lo guardado después se ve en hora de Bogotá, en 12 h en pantalla y 24 h en los Excel de Nómina; «desde / hasta» incluye todo el día | Por construir (verificación en el ensayo + `test_ca05_las_horas_se_guardan_y_se_ven_en_hora_de_bogota`) |
| CA-06 | Documentos, carpetas y recepciones abren por la misma dirección que antes; los enlaces `/t/…`, `/d/…` y el de Seguridad CCTV, un QR impreso de los que están en la calle y un enlace de carga vigente funcionan igual | Por construir (verificación en el ensayo y después del corte, con direcciones tomadas de producción) |
| CA-07 | Una dirección con el identificador mal escrito o cambiado a mano (letras donde va un número, un código de documento incompleto) responde «No encontrado», nunca un error del servidor | Por construir (`test_ca07_una_direccion_mal_escrita_da_no_encontrado`) |
| CA-08 | Con los mismos filtros, en MySQL y en PostgreSQL dan las mismas cifras: reporte de turnos para Nómina del último mes cerrado, indicadores y Excel de derivaciones, analítica de supervisión (con casos escalados), reporte y Excel de Seguridad CCTV, numerito de cada pestaña de la campana y lista de quién está en turno | Por construir (verificación en el ensayo, lado a lado + `test_ca08_la_analitica_cuenta_los_casos_escalados`) |
| CA-09 | En PostgreSQL, crear un caso de derivación y uno de Seguridad CCTV da el código siguiente; dos registros al mismo tiempo dan dos códigos distintos, sin error; un código no se repite aunque el anterior esté eliminado (RN-29). Desactivar una sede con personas dentro se rechaza, también si alguien ingresa a la vez | Por construir (`test_ca09_los_codigos_de_los_casos_siguen_sin_repetirse` + verificación de simultaneidad en PostgreSQL) |
| CA-10 | Usuarios HC: dos fichas con el mismo documento guardadas al mismo tiempo: la segunda recibe el mensaje de documento repetido, no un error | Por construir (`test_ca10_ficha_repetida_a_la_vez_da_el_mensaje`) |
| CA-11 | Authentik liga el usuario tal cual («ADMINDOCUMENTA» no entra como «adminDocumenta», DOC-22); el ingreso de emergencia encuentra la cuenta por documento, alias o correo como hoy (el correo según PA-06) | Por construir (`test_ca11_el_ingreso_compara_como_hoy`) |
| CA-12 | Cierre de turnos sin salida, «no registró entrada» y aviso de derivación vencida: sus pruebas pasan en PostgreSQL y, la primera noche después del corte, corren a su hora sin avisos dobles ni cierres que falten | Por construir (pruebas existentes en PostgreSQL + verificación en producción, con DOC-32 CA-25) |
| CA-30 | En PostgreSQL, al atender un caso de derivación vencido, sus avisos salen de la campana de todos los que los tenían, igual que hoy (DOC-20 CA-11); atender no da error | Por construir (`test_ca30_atender_retira_los_avisos_del_caso_en_postgresql`) |
| CA-31 | En PostgreSQL, el tiempo en calle acepta hasta 65 535 y rechaza negativos, decimales y lo que pase del tope con el mismo mensaje de hoy (DOC-26 CA-11); los minutos tarde y los campos de orden no aceptan negativos; ningún valor que la pantalla deje pasar termina en error 500 | Por construir (`test_ca31_los_numeros_sin_signo_se_validan_igual_en_postgresql`) |

### Migración de los datos

| CA | Criterio | Prueba |
|---|---|---|
| CA-13 | Hubo al menos un ensayo completo (propuesta: dos) con copia de producción en el lugar de PA-10: conteo de filas tabla por tabla igual; muestra campo por campo igual (textos con tildes, «ñ» y emojis, fechas, horas, JSON, coordenadas); derivaciones eliminadas siguen eliminadas; duración del corte medida | Por construir (informe del ensayo, sin datos personales) |
| CA-14 | Después de la copia, el primer registro nuevo de cada tabla principal (documento, versión, marcación, novedad, caso de derivación y de CCTV, supervisión, ficha, estadía, auditoría, aviso) se guarda sin error y con un número mayor que todos los copiados | Por construir (verificación en el ensayo) |
| CA-15 | EPP recibidos, «¿Se cumplió?» y «¿Se hizo la derivación?» tienen, en PostgreSQL, el mismo número de Sí, de No y de sin respuesta que en MySQL | Por construir (verificación en el ensayo) |
| CA-16 | Todas las migraciones corren de cero en un PostgreSQL vacío en GitHub Actions (o desde el punto de partida de PA-08), las reversibles se revierten, y después del corte desplegar no vuelve a correr ninguna ya aplicada | Por construir (verificación en GitHub Actions y en el ensayo) |
| CA-17 | Los usuarios recibieron por la campana, al menos el día anterior, el aviso del mantenimiento y de volver a iniciar sesión; durante el corte la aplicación estuvo en mantenimiento con el cron apagado, y el corte duró lo medido en el ensayo o menos, dentro de la franja de DOC-32 PA-08 | Por construir (verificación) |
| CA-18 | Desde el comienzo del corte y hasta el fin del periodo de vuelta atrás, la base MySQL de origen no recibió escrituras de Documenta: conteo de filas y última fecha de cambio iguales a las del cierre del corte | Por construir (verificación al abrir, a la semana y al cerrar el periodo) |
| CA-19 | La vuelta atrás antes de abrir se ensayó (el servidor viejo reabrió con su MySQL y funcionó), y la de después de abrir (PA-11) estaba escrita antes del corte y ensayada una vez | Por construir (verificación en el ensayo) |
| CA-20 | La copia de producción solo estuvo en los lugares de PA-10; nunca en un equipo personal ni pasó por una IA o servicio externo; las copias de cada ensayo se borraron y el historial lo dice (fecha y quién) | Por construir (verificación documental) |

### Pruebas

| CA | Criterio | Prueba |
|---|---|---|
| CA-21 | En cada PR hacia `develop` y `main`, GitHub Actions corre la suite completa en PostgreSQL (versión de PA-03) y, hasta el fin del periodo de vuelta atrás, también en MySQL; un PR con una prueba rota no se puede fusionar | Por construir (verificación: un PR de ensayo con una prueba rota queda bloqueado) |
| CA-22 | La suite completa pasa en SQLite y en PostgreSQL; las pruebas que hoy se saltan fuera de MySQL (el bloqueo al atender un caso de Seguridad CCTV) corren en PostgreSQL | Por construir (verificación) |

### Ambientes

| CA | Criterio | Prueba |
|---|---|---|
| CA-23 | Una persona arma Documenta de cero en PostgreSQL en su equipo siguiendo `docs/INICIO.md` actualizado; los datos de demostración y la simulación de turnos funcionan | Por construir (verificación) |
| CA-24 | Pruebas (`develop`) corrió en PostgreSQL el tiempo de PA-01 antes del corte de producción, sin incidentes del motor | Por construir (verificación) |
| CA-25 | Producción corre en RDS para PostgreSQL, con la versión de PA-03, sin puerta a internet y con la conexión cifrada | Por construir (verificación, con DOC-32 CA-24) |
| CA-26 | Queda escrito (PA-09) que ninguna otra app, reporte o persona lee la base de Documenta directo, o la que lo hace se adaptó y se probó antes del corte | Por construir (verificación documental) |

### Lo que está en construcción

| CA | Criterio | Prueba |
|---|---|---|
| CA-27 | Antes del corte, las verificaciones contra MySQL de DOC-26 (UHC-17), DOC-27, DOC-33 (CCTV-10, CCTV-11) y DOC-34 se repitieron en PostgreSQL, con su resultado en el `tasks.md` de cada una | Por construir (verificación) |
| CA-28 | Hasta el corte, lo que se publica en producción sigue funcionando en MySQL: la suite en MySQL de CA-21 pasa en cada PR a `main` | Por construir (verificación) |

### Monitoreo

| CA | Criterio | Prueba |
|---|---|---|
| CA-29 | Grafana muestra para PostgreSQL (pruebas y producción) si está encendida, el espacio que ocupa y las conexiones en uso, y avisa por el canal de DOC-32 PA-03 si se cae o se acerca al límite de espacio; lo que sale de sus registros no lleva cédulas sin enmascarar (DOC-32 §4) | Por construir (verificación, con DOC-32 CA-16, CA-17 y CA-19) |

## Reglas que cambian

- **Reglas de negocio `RN-NN`:** ninguna. La spec exige que todo se comporte igual que hoy.
- **Constitución:** la enmienda de arriba (fila «Base de datos», principio VII y, según PA-08, una
  viñeta del VIII). Lo decide Edwar.
- **DOC-32:** los cambios de la tabla de arriba. Lo decide Edwar.

**Documentación a corregir** (al aprobarse; no se editó nada):

- **`CLAUDE.md`:** «MySQL en local y en los servidores; las pruebas corren en SQLite»; la lección
  «SQLite deja pasar consultas que MySQL rechaza» (pasa a PostgreSQL y suma los bloqueos y el
  `Rule::exists(...)->where('col', false)`, que en PostgreSQL da error en vez de no encontrar); el
  checklist de producción (`pdo_mysql` → `pdo_pgsql`).
- **`docs/INICIO.md`:** stack, «Crear la base de datos» (comando de MySQL y `pdo_mysql`). Ya de paso:
  dice «No se usa `SoftDeletes`», y las derivaciones sí lo usan (RN-35).
- **`.claude/agents/arquitecto.md`, `backend.md` y `qa.md`:** dicen verificar contra MySQL.
- **`docs/prompts/`** (`PROMPT-PRUEBAS.md`, `PROMPT-DATOS-Y-HORARIOS.md`, `PROMPT-MEJORAS.md`):
  mencionan MySQL.
- **`.env.example`:** conexión y puerto de MySQL (lo hace el plan, es código).
- **`docs/architecture/`** (cuando exista): una ADR del cambio de motor.

## Contradicciones y riesgos

- **Constitución, «Stack aprobado» y principio VII:** dicen MySQL. Esta spec propone la enmienda y
  no modifica `constitution.md`. Edwar la aprueba.
- **DOC-32 (Borrador v0.6):** Edwar decidió el 2026-11-23 RDS para MySQL y PostgreSQL después
  (PA-10, PA-11, PA-24). La decisión nueva **llegó por Brandon, no directamente de Edwar**, y no
  está en `fuentes/`: vale cuando Edwar la ratifique al aprobar esta spec (PA-13).
- **Constitución VIII («nunca se edita una migración ya desplegada»):** si alguna migración no
  corre en PostgreSQL, choca con esta regla. PA-08 propone cómo cumplirla.
- **Constitución VII («todas las pruebas pasan antes de fusionar»):** hoy no lo verifica ninguna
  máquina; con esta spec, GitHub Actions lo hace.
- **La razón de DOC-32 para no cambiar el motor la misma noche** sigue en pie si no se prueba antes.
  PA-01 la atiende con pruebas en PostgreSQL primero, dos ensayos y una fecha de decisión.
- **Dos motores a la vez durante semanas:** todo cambio debe funcionar en SQLite, MySQL y
  PostgreSQL hasta el corte. Es más trabajo para cada tarea de DOC-26, DOC-27, DOC-33 y DOC-34.
- **Calendario:** fiestas de fin de año, cuatro funcionalidades en construcción y la mudanza en
  enero (PA-14).
- **SISPAM en el mismo VPS de producción** (`docs/context/project.md`): DOC-32 no lo menciona. La
  vuelta atrás y la baja del servidor viejo (DOC-32 C-02) deben tenerlo en cuenta (PA-09).
- **Lo que hoy fallaría en PostgreSQL** (ver «Lo encontrado en el código»): crear casos de
  derivación y de Seguridad CCTV, la carga masiva, desactivar una sede, la analítica de supervisión
  y el mensaje de ficha repetida en Usuarios HC. Ninguna prueba lo detecta hoy porque corren en
  SQLite.

## Decisiones

**Edwar, 2026-11-23 (registradas en DOC-32):**

- Documenta se muda a AWS, región Ohio (`us-east-2`), probablemente en enero de 2027.
- En AWS: EC2 con Docker y RDS para MySQL; PostgreSQL se evaluaría después de la mudanza.

**Edwar, 2026-12-17 (comunicada por Brandon el 2026-12-17; Edwar la ratifica al aprobar esta
spec):**

- **Migrar a PostgreSQL con AWS.**
- **De inmediato**: Edwar pide que la migración se haga ya. Qué significa para la fecha del corte
  lo decide PA-01.
- **PostgreSQL 18** (PA-03).

**Propuesto y pendiente de Edwar** (no son decisiones todavía):

- El motor cambia la misma noche de la mudanza, con pruebas en PostgreSQL primero, dos ensayos y
  fecha de decisión (PA-01).
- EC2 con Docker y RDS para PostgreSQL, no Fargate (PA-02).
- Misma versión de PostgreSQL en todos los ambientes (PA-03).
- Búsqueda y repetidos como hoy, sin distinguir mayúsculas ni tildes (PA-05, PA-06).
- SQLite en local y la suite completa en PostgreSQL en GitHub Actions, obligatoria (PA-07).
- No editar migraciones desplegadas; punto de partida del esquema si hace falta (PA-08).
- Ensayos en la cuenta de AWS aprobada, por Edwar, con borrado de las copias (PA-10).

## Candidatos para la siguiente versión

| C | Candidato |
|---|---|
| C-01 | Escribir en `domain.md`, como regla general, que toda búsqueda ignora mayúsculas y tildes, para que no vuelva a depender de un motor |
| C-02 | Búsqueda de texto completo en documentos (por palabras y en el contenido), que PostgreSQL facilita, con su propia spec |
| C-03 | Al cerrar el periodo de vuelta atrás: quitar la suite en MySQL de GitHub Actions, `pdo_mysql` de la imagen de PHP y las menciones a MySQL que queden en la documentación |
| C-04 | Revisar si la auditoría y la configuración de los componentes ganan algo con el tipo JSON propio de PostgreSQL, si algún día se busca dentro de ellas |

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.3 | 2026-12-17 | Diagnóstico en PostgreSQL 18 ([`diagnostico-2026-12-17.md`](diagnostico-2026-12-17.md)): las 65 migraciones corren sin cambios (PA-08); 50 pruebas fallan solo en PostgreSQL. Se corrige §0 (sí se busca dentro de los avisos de la campana) y se agregan los números «sin signo» y los errores dentro de una transacción (§0, §6, «Lo encontrado en el código»); nuevos CA-30 y CA-31 |
| 0.2 | 2026-12-17 | Quien comunicó la decisión es Brandon (no Geancarlo). Edwar pide la migración **de inmediato**: queda en «Decisiones» y en PA-01. La versión es **PostgreSQL 18** (PA-03) |
| 0.1 | 2026-12-17 | Borrador. Parte de la decisión de migrar a PostgreSQL con AWS, comunicada por Brandon el 2026-12-17 (Edwar la ratifica al aprobar esta spec), de DOC-32 §5 y de la lectura del código. Propone la enmienda a la constitución (Stack, VII y, según PA-08, VIII) y los cambios a DOC-32, sin modificarlos |
