# Plan: Documentos por componente, entrega 3+4 (DOC-37)

> **Estado: Aprobado (Edwar, 2026-12-17)**, con las siete recomendaciones de «Preguntas para Edwar». El
> mantenimiento para el llenado en Producción es de noche, después de las 11 p. m.
> Cubre la **entrega 3+4** de la spec (D-13): Documentos amarrados a Calle por dentro y, después,
> abiertos a los demás componentes con sus carpetas iniciales.

| | |
|---|---|
| Spec | [spec.md](spec.md) v0.8, **aprobada** (D-13 del 2026-12-16). Tareas: [tasks-documentos.md](tasks-documentos.md) (CLI-19 a CLI-35) |
| Plan hermano | [plan.md](plan.md), entrega 1 (CLI-01 a CLI-18), en construcción a la vez |
| Redactó | Claude (arquitecto), 2026-12-16 |
| CA de esta entrega | CA-06 a CA-17, CA-22 y CA-24 a CA-27 |
| Fuera | La tabla de módulos (entrega 2, aplazada): los módulos siguen en la lista de `componentes.modulos`. CA-23 es de esa entrega |

## Resumen para decidir

1. **Son dos despliegues, no uno.** El primero solo agrega y deja Documentos únicamente en Calle. Entre
   los dos, usted corre a mano un comando que llena. El segundo trae **una sola migración**, la que
   vuelve obligatorio el componente, y es la que abre la puerta a los demás.
2. **La puerta es la propia base de datos.** Documentos no se puede encender en otro componente mientras
   el dato siga siendo opcional, y no puede volverse obligatorio mientras quede algo sin llenar. No
   depende de que alguien se acuerde.
3. **Entre el despliegue y el llenado no se nota nada:** lo que falta por llenar se sigue viendo como
   hoy y lo nuevo ya nace con su componente.
4. **El lunes 21 cabe en Producción** la entrega 1 y Documentos amarrado a Calle, si el jueves y el
   viernes rinden como los mejores días del proyecto. **Abrir Documentos a otros, en Producción, lo
   recomiendo para el martes 22**, después de un día real de uso. Ver «Calendario».

## Lo comprobado en el código

- `Documento`, `Carpeta`, `EnlaceCarga`, `Recepcion` y `GrupoCustodia` solo filtran por dependencia.
  El filtro por componente ya existe (`ComponenteScope`) y se reutiliza.
- El filtro **actúa antes de abrir la dirección** (`bootstrap/app.php`: la dependencia y el componente se
  fijan antes de buscar el registro). Con el filtro puesto, abrir, descargar, versionar, comentar o
  inactivar algo ajeno da «No encontrado» sin tocar cada pantalla.
- **En la vía pública y en consola no filtra.** Ahí el componente se pasa expresamente.
- `enlaces_carga.componente_id` ya existe y significa «quien envía se identifica con su cédula». Además
  `Auditor` lo toma como «el componente del registro», que no es lo mismo: se corrige (D4).
- La carpeta de cada módulo se busca **solo por nombre** («Turnos · Calle»). Si un componente cambia de
  nombre y otro nuevo toma el anterior, sus fotos caerían en la carpeta del primero. Buscar también por
  componente lo evita.
- El índice de `grupos_custodia` no permite repetir nombre en la dependencia: otro componente no podría
  tener su grupo «Responsables de Seguridad CCTV».
- **Un componente sin Documentos hoy no puede abrir sus fotos de Turnos ni de Supervisión:** el enlace
  lleva a `documentos.show`, que le responde «No tienes permiso». En Derivaciones, la ficha no ofrece
  «Ver imagen». CA-13 pide que se vean desde el módulo (D6).
- La consulta de apoyo de PA-06 (al final) se corrió en solo lectura contra el MySQL 8.4.3 local y funciona.

### Inventario: dónde nacen documentos y carpetas

Son **11** `Documento::create`, no 13, más 9 puntos de carpeta en la aplicación, 3 de grupo, 2 de enlace
y 1 de recepción. Líneas al 2026-12-16; la entrega 1 las puede mover. No hay otros con `new`,
`replicate` ni inserciones directas.

| # | Documento se crea en | Línea | De dónde sale el componente |
|---|---|---|---|
| 1 | `DocumentoController::store` (subir) | 134 | La carpeta; en la raíz, donde está parado el usuario |
| 2 | `AlmacenamientoDocumentos::copiarDocumento` (copiar, lote) | 93 | La carpeta de destino; en la raíz, el del original |
| 3 | `EnvioPublicoController::recibir` (enlace de carga) | 215 | La carpeta del enlace |
| 4 | `Services\Turnos\Marcador::guardarFoto` | 612 | El componente de la marcación |
| 5 | `CasoDerivacionController::guardarSoporte` | 193 | El caso |
| 6 | `CargaMasivaCasosController::documento` | 272 | El caso |
| 7 | `Publico\DerivacionController::guardarEvidencia` | 371 | El caso |
| 8 | `Publico\SupervisionController::guardar` | 333 | La supervisión |
| 9 | `Publico\SeguridadCctvController::guardarEvidencia` | 364 | El caso |
| 10 | `SeguridadCctv\CasoController::guardarSoporte` | 238 | El caso |
| 11 | `EvidenciaFichaController::cargar` (Derivaciones y CCTV) | 72 | El caso |

| Carpeta, grupo, enlace o recepción | Línea | De dónde sale |
|---|---|---|
| `CarpetaController::store` | 43 | La carpeta que la contiene; en la raíz, donde está parado |
| `AlmacenamientoDocumentos::copiarCarpeta` | 125 | La carpeta de destino; en la raíz, el de la original |
| `firstOrCreate`: `Marcador` 606, `CasoDerivacionController` 187, `CargaMasivaCasosController` 266, `Publico\DerivacionController` 365, `Publico\SupervisionController` 325, `Derivacion::carpetaPara` 142, `CasoCctv::carpetaPara` 142 | — | El componente del registro. Las siete pasan a un solo método (D3) |
| `DatabaseSeeder` (instalación nueva) | 66 | Calle: hoy crea las carpetas **antes** que Calle; se invierte el orden |
| `GrupoCustodia`: `GrupoCustodiaController::store` 44, `UsuarioController::sincronizarCustodiaCctv` 261, `CasoCctv::carpetaPara` 137 | — | Donde está parado; el componente del usuario; el del caso |
| `EnlaceCarga`: `EnlaceCargaController::store` 85, comando `enlace:crear` (`routes/console.php` 61) | — | La carpeta del enlace |
| `Recepcion`: `EnvioPublicoController` | 237 | El enlace |

## Decisiones

### D1. Los despliegues y el choque con `bin/deploy.sh`

`bin/deploy.sh` corre **todas** las migraciones que encuentre. Si la de «obligatorio» viajara en el mismo
despliegue, correría antes de llenar. Por eso **su archivo no existe en `eduDev`**: vive en una rama
aparte (`feature/doc37-obligatorio`) que solo se fusiona cuando lo anterior quedó comprobado.

| Paso | Qué lleva | Qué ve la gente |
|---|---|---|
| **Despliegue 1** | Entrega 1 y todo el código de Documentos por componente, con la migración que **solo agrega** | Nada nuevo en Documentos. Sigue solo en Calle, con el mismo mensaje de hoy si alguien lo intenta en otro |
| **Llenado, a mano** | `documentos:asignar-componente --aplicar`, con la copia de seguridad comprobada y el sitio en mantenimiento | «En mantenimiento» mientras corre. La duración se mide el sábado |
| **Comprobación** | Conteos, recorrido de Calle y uso real | Nada |
| **Despliegue 2** | **Un archivo:** la migración «obligatorio». Nada de código nuevo | El superadministrador ya puede encender Documentos en otro componente; Coordinación, marcarlo al crear uno |

Esto cumple §7: se amarra, se verifica en Producción y solo después se abre.

**Entre el despliegue 1 y el llenado:**

- **Nada falla ni desaparece.** El filtro de estas cinco tablas deja pasar «lo mío y lo que todavía no
  tiene componente». Es exactamente lo que se ve hoy (CA-24).
- **Nada se filtra a otro componente.** Las pantallas de Documentos solo abren donde está encendido el
  módulo, que sigue siendo uno solo. Lo pendiente solo lo alcanza otro componente desde la ficha de un
  registro suyo, como hoy.
- **Nada nuevo queda sin componente.** Lo pone el modelo al crear (D3). Si no puede saberlo, no guarda.
- **No hay apuro:** la ventana puede durar minutos o días con el mismo comportamiento.

**Qué impide abrir antes de tiempo.** Tres cerrojos, cada uno suficiente para detenerse:

1. `Documento::pertenenciaObligatoria()` pregunta a la base si `documentos.componente_id` ya no admite
   vacío. Mientras lo admita, la pantalla aplica la regla RN-51 de hoy, para todos los roles.
2. La migración «obligatorio» cuenta los vacíos en las cinco tablas **antes de tocar nada**. Si hay uno,
   falla diciendo en qué tabla, y la puerta sigue cerrada. `documentos` es la última tabla que cambia.
3. Esa migración solo llega a `main` cuando usted lo pide.

Si el despliegue 2 falla, el script se detiene con el sitio arriba y Documentos como estaba. Antes de
fusionarlo se corre el comando en modo revisión: así no se llega a ese punto.

### D2. Migraciones

**La que solo agrega**, `2026_12_17_000001_componente_en_documentos.php` (despliegue 1):

- `componente_id`, **opcional**, en `carpetas`, `documentos`, `grupos_custodia` y `recepciones`.
- `componente_dueno_id`, **opcional**, en `enlaces_carga`. Nombre aparte: `componente_id` se queda como
  está y los formularios ya entregados no cambian.
- Llave a `componentes` con **`restrictOnDelete`**. No `nullOnDelete`: con ella MySQL rechaza volver
  obligatoria la columna, y SQLite no avisa.
- El índice de `grupos_custodia` pasa de (dependencia, nombre) a (dependencia, componente, nombre). Se
  crea el nuevo **antes** de quitar el viejo, porque MySQL usa ese índice para la llave de dependencia.
  No cambia ningún dato, solo permite nombres repetidos entre componentes.
- Cada columna se agrega solo si falta: MySQL no deshace una migración a medias, y así se puede repetir.

**La obligatoria**, `2026_12_22_000001_componente_obligatorio_en_documentos.php` (despliegue 2): comprueba
que no haya vacíos y vuelve obligatorias las cinco columnas, con `documentos` de última.
`auditorias.componente_id` sigue opcional: un ingreso al sistema no tiene componente.

**Reversas:**

| Situación | Cómo se devuelve | Qué se pierde |
|---|---|---|
| Despliegue 1, antes o después de llenar | Se devuelve el **código** y se dejan las columnas. El código anterior no las mira. Al volver, se corre el comando otra vez: llena lo creado mientras tanto | Nada |
| Además, quitar las columnas | `down()` de la primera. **Se niega** si otro componente ya usó Documentos (abajo) | Solo la marca, que el comando reconstruye. Si se usó la lista de PA-06, hay que volver a pasarla |
| Despliegue 2, sin otro componente usando Documentos | **Primero** `php artisan migrate:rollback` (esa migración va sola en su lote) y **después** el código. Al revés, el código anterior no podría guardar nada | Nada |
| Otro componente ya tiene Documentos | **No se devuelve.** El código anterior mostraría sus documentos a Calle. Se corrige hacia adelante y, mientras tanto, se apaga Documentos en ese componente: no se borra nada | — |

`down()` de la primera se niega si hay más de un componente con Documentos, o si hay carpetas creadas por
una persona, documentos en la raíz, enlaces, recepciones o grupos de un componente distinto del que tiene
Documentos. El **punto sin retorno** es encender Documentos en el segundo componente, no el despliegue 2.

### D3. El componente se pone en un solo lugar

Un trait nuevo, `App\Models\Concerns\PerteneceAComponente`, en los cinco modelos:

- **Filtra** con `ComponenteScope`, que recibe una opción para dejar pasar lo pendiente. Después del
  despliegue 2 esa opción no cambia nada, porque ya no hay pendientes; se retira en una limpieza posterior.
- **Al crear**, pone el componente en este orden: el que se le pasó, el de la carpeta que lo contiene,
  donde está parado el usuario y, solo mientras dura la ventana, el único que tiene Documentos. Si no
  hay ninguno, falla y no guarda.
- **Al guardar**, exige que documento, subcarpeta, enlace y recepción sean del mismo componente que su
  carpeta. Esto cierra CA-09 aunque la petición se arme a mano; `CarpetaAccesible` ya lo rechaza antes,
  con su mensaje.

`Carpeta::deModulo(Componente $c, string $prefijo, array $extra = [])` reemplaza los siete
`firstOrCreate`. Busca por nombre **y** componente; durante la ventana acepta también la que aún no lo
tiene, para no duplicar «Turnos · Calle». Los `Documento::create` de los módulos no se tocan: toman el
componente de esa carpeta.

### D4. Enlaces de carga, recepciones y avisos

- `componente_dueno_id` es el componente de la carpeta. El token, la dirección y el formulario no cambian
  (CA-12). Un enlace vigente sigue recibiendo aunque se apague Documentos (PA-05): ya funciona así.
- `Auditor`: si lo auditado es un enlace de carga, usa `componente_dueno_id`.
- `enlace:crear` (consola) busca la carpeta por nombre. Con varios «Informes» tomaría cualquiera: se
  agrega `--componente=` y, si el nombre se repite y no se indicó, se detiene.
- **Notificaciones:** «te enviaron un archivo» y «comentaron en…» solo llegan a quien hoy es de ese
  componente o es coordinador líder o superadministrador. Hoy le llegarían, con el nombre del documento,
  a quien ya pasó a otro equipo.

### D5. Custodia y responsables de Seguridad CCTV

- La pantalla de grupos, el selector de «Editar carpeta» y la validación solo ofrecen los grupos y las
  personas del componente (más Administración).
- Cada componente con CCTV tiene su grupo «Responsables de Seguridad CCTV», que nace con su primer caso
  o su primer responsable. El actual queda en Calle con sus mismos usuarios (CA-27).
- Si un responsable cambia de componente, sale del grupo anterior. La casilla «Responsable» sigue mandando.
- **Ojo:** si el grupo de Calle tiene hoy a alguien de otro equipo, sigue en la lista pero ya no ve nada,
  y sale la próxima vez que se guarde el grupo. El comando dice cuántos son.

### D6. Fotos desde su módulo (CA-13)

- Dos rutas nuevas, con permiso y auditoría, en `EvidenciaFichaController`: la foto de una marcación y la
  de una supervisión. Derivaciones y CCTV ya tienen la suya; la ficha de Derivaciones empieza a ofrecer
  «Ver imagen».
- «Abrir en el repositorio» sale solo si el componente tiene Documentos. Calle conserva los dos caminos.
- Los enlaces firmados de los Excel ya entregados siguen abriendo. Miniaturas, ZIP y reportes no cambian:
  parten del registro del módulo, que ya está filtrado.

### D7. Auditoría vieja

- El comando escribe **Calle** en los registros de la dependencia que no tienen componente. Solo ese dato;
  el texto, la persona, la fecha y los detalles no se tocan.
- Los que tampoco tienen dependencia (ingresos al sistema) se quedan como están: hoy no los ve ningún
  componente.
- `AuditoriaController` deja de mostrar «lo que no tiene componente» en cuanto el dato es obligatorio. Así
  el segundo componente con Documentos no ve nada viejo de Calle (CA-17).

### D8. Carpetas iniciales (CA-22, RN-73)

- `config/repositorio.php`: `carpetas_iniciales` con las cuatro. `DatabaseSeeder` usa la misma lista.
- Se crean al guardar un componente con Documentos recién encendido, también al crearlo, dentro de la
  misma transacción y con auditoría.
- «No tiene carpetas» se lee como «no tiene carpetas **hechas por una persona**». Un componente que ya usa
  Turnos tiene «Turnos · Básica», que creó el sistema, y sin esto nunca recibiría las cuatro (pregunta 2).
  Se reconocen por `creado_por`, que en las del sistema está vacío.

### D9. Eliminar un componente (se cruza con la entrega 1)

CLI-08 hace fallar una prueba si una tabla con llave a `componentes` no está en la lista de «vacío». Al
juntar las ramas fallará, y es lo correcto: se agregan `documentos`, `recepciones`, `grupos_custodia` y
`enlaces_carga` (las dos columnas). **`carpetas` se excluye, como los nodos** (pregunta 3): si no, un
componente creado por error con Documentos tendría cuatro carpetas vacías y nunca se podría eliminar.

### D10. Lo que habrá que adaptar cuando llegue la entrega 2

Al pasar los módulos a su tabla: `Componente::tieneModulo()` (de ahí leen el menú, las políticas y la
puerta), el momento en que se crean las carpetas iniciales, la revisión de `down()` de D2, que lee la
lista, la de «vacío» (la tabla nueva también tendrá llave a `componentes`) y la auditoría de módulos de la
entrega 1. El comando de llenado ya habrá cumplido y se puede retirar. Las tablas de módulos de §5.1 **no**
van en las migraciones de este plan.

## El comando de llenado

`php artisan documentos:asignar-componente {--aplicar} {--carpeta=*}`

- **Sin `--aplicar` hace todo, muestra el resultado y lo deshace.** La revisión y la ejecución son el mismo
  código: lo ensayado es lo que corre.
- Todo va en **una transacción**. Con cualquier diferencia o duda, deshace y termina con error (CA-15, CA-25).
- Solo toca lo que está vacío: corrido dos veces, la segunda cambia cero.
- Escribe sin pasar por los modelos: no cambia «última modificación» ni toca archivos.
- Imprime **solo cantidades e identificadores**, nunca nombres de personas ni de documentos.

**Orden:**

1. Por dependencia, el dueño es el único componente con Documentos. Si hay datos y no hay dueño, o hay
   dos, se detiene. No se busca por el nombre «Calle».
2. Cuenta las cinco tablas, la auditoría y los miembros de los grupos.
3. Cada documento enlazado a una marcación, una derivación (también eliminada), una supervisión o un caso
   de CCTV toma el componente de ese registro.
4. Carpetas de la lista de PA-06 (`--carpeta=ID:componente`), con todo lo que contienen.
5. Cada carpeta que solo tiene evidencias de **un** componente pasa a ese. Las demás, al dueño.
6. Los demás documentos toman el de su carpeta; los de la raíz, el dueño.
7. Enlaces, el de su carpeta; recepciones, el de su documento o, si no lo tienen, el de su enlace. Grupos
   y auditoría vieja, el dueño.
8. Comprueba: mismos totales, cero vacíos, nada distinto de su carpeta y los mismos miembros.
9. Con `--aplicar`, guarda y deja un registro de auditoría con las cantidades.

**Se detiene y dice qué es, sin adivinar**, si:

- un documento pertenece a registros de dos componentes;
- una carpeta mezcla evidencias de otro componente con otros documentos, o de dos componentes;
- una subcarpeta queda en un componente distinto del de su carpeta;
- una carpeta de otro componente está bajo un grupo de custodia de Calle.

Eso se arregla moviendo el archivo en pantalla o con la lista de PA-06, y se repite.

**¿Y si alguien crea algo entre el conteo y el llenado?** Tres protecciones: `--aplicar` **exige el sitio
en mantenimiento** (`php artisan down`), que también detiene las tareas programadas; la transacción de
MySQL ve una foto fija; y lo creado desde el despliegue 1 ya tiene su componente, que el comando no toca.
Al volver a abrir se corre la revisión: debe decir cero pendientes.

## Qué se revisó para que nada se escape

| Dónde | Cómo queda |
|---|---|
| Lista, búsqueda, filtros, contadores, vecinos, migas | Filtro del modelo. `TipoDocumentoController` cuenta solo los del componente |
| Dirección directa: ver, previsualizar, descargar, versiones, ZIP de carpeta, editar, comentar, inactivar | «No encontrado», también a Coordinación |
| Copiar, mover y lote; enlaces; grupos | Filtro, `CarpetaAccesible` y la exigencia al guardar |
| `idsRetiradas`, `custodiaEfectiva` (leen toda la dependencia) | Se quedan: solo sirven para **quitar** de una lista ya filtrada |
| Coordinador líder y superadministrador | El componente elegido en el menú (RN-50) |
| Comandos programados | No crean documentos; `miniaturas:generar` trabaja por versión y sin filtro, como hoy |
| Tipos y etiquetas | Compartidos (PA-03) |

**SQLite y MySQL:** sin consultas con agrupación ni JSON nuevas en la aplicación; el comando arma los
grupos en PHP. Lo que sí difiere son las migraciones y la foto fija de la transacción: por eso se prueban
contra MySQL 8.4 (CLI-33), además del ensayo. En SQLite, cambiar una
tabla la vuelve a crear, y dentro de la transacción de `RefreshDatabase` eso puede borrar en cascada las
versiones de los documentos: las pruebas de reversa **con datos** usan `DatabaseMigrations`.

## Ensayo del sábado 19

**Los datos.** La copia trae datos personales y de salud:

- Va en `C:\ensayo-doc37\`: fuera del repositorio, de `C:\laragon\www` y de OneDrive u otra carpeta que se
  sincronice. No se versiona, no se envía y no sale del equipo.
- Base propia, `documenta_ensayo`, en el MySQL local (8.4.3, igual que los servidores).
- Worktree aparte, con un `.env` de ensayo que crea Edwar: otra `APP_KEY`, Authentik y correo vacíos. El
  `.env` de Producción **no** se copia.
- **Los agentes solo reciben cantidades e identificadores.** El recorrido en pantalla lo hace Edwar.
- La copia no incluye los archivos: las fotos dirán que no están. Es normal; se comprueba que sus rutas no
  cambiaron.

**Pasos:**

1. Cargar la copia sin dejarla en el registro binario (`--init-command="SET sql_log_bin=0"`).
2. Con el código de **Producción de hoy**, tomar los conteos y la **huella**: por cada rol de Calle, y por
   un responsable de CCTV y alguien que no lo es, cuántas carpetas y documentos ve y un resumen (md5) de
   sus identificadores.
3. Pasar al código nuevo y migrar. Medir el tiempo. **Huella: debe ser idéntica** (CA-24).
4. Sin llenar todavía: subir un documento, usar un enlace ya entregado (cambiando solo el dominio),
   registrar una entrada con foto. Todo funciona y nace con su componente.
5. Correr el comando en revisión. Resolver lo que reporte con la lista de PA-06.
6. `php artisan down`, `--aplicar`, `php artisan up`. Medir el tiempo. Correrlo otra vez: cero cambios.
7. Conteos y huella otra vez. Recorrido de Calle.
8. Migración «obligatorio». Encender Documentos en un componente de prueba: salen las cuatro carpetas y no
   se ve nada de Calle, ni por dirección directa.
9. **Sobre una copia recién cargada:** (a) provocar un conflicto y comprobar que se detiene sin cambiar
   nada; (b) llenar, volver al código de hoy y comprobar que funciona; (c) `down()` de las dos migraciones
   y comparar conteos; (d) con otro componente usando Documentos, comprobar que `down()` se niega.
10. Borrar todo (abajo).

**Conteos, antes y después** (además, la suma de identificadores y un resumen de las rutas):

| Qué | Debe dar |
|---|---|
| `carpetas`, `documentos`, `documento_versiones`, `comentarios_documento` | Igual |
| `enlaces_carga`: total, vigentes y con `componente_id` lleno | Igual los tres |
| `recepciones`, `grupos_custodia`, `grupo_custodia_usuario`, `carpeta_lider` | Igual |
| `auditorias` | Igual más **un** registro, el del comando (y lo que se haga en el paso 4, anotado aparte) |
| Por componente: documentos, carpetas y evidencias | Suma el total; las evidencias coinciden con sus registros |
| Sin componente en las cinco tablas | Cero |

**Recorrido de Calle**, con Lectura, Edición, Coordinación y coordinador líder: entrar a tres carpetas y
una subcarpeta; buscar por nombre y por etiqueta; filtrar por tipo y fecha; abrir un documento, sus
versiones y comentarios; copiar y mover; descargar una carpeta; un grupo de custodia y una carpeta con
candado; crear y revocar un enlace; la auditoría vieja; y desde los módulos, una foto de turno, una de
supervisión, una derivación y un caso de CCTV, con y sin ser responsable.

**Pasa** solo si se cumple **todo**: conteos iguales, cero vacíos, huella idéntica, recorrido sin
diferencias, segunda corrida en cero, las cuatro pruebas del paso 9 y el enlace viejo recibiendo con la
misma dirección. La única diferencia de huella permitida son las evidencias de otro componente que el
comando haya listado y que Edwar reconozca. **No pasa** con cualquier otra cosa: se corrige y se repite
**completo** desde el paso 1. No hay «casi pasa».

**Al terminar:** borrar la base `documenta_ensayo`, la carpeta `C:\ensayo-doc37\` (y vaciar la papelera),
el worktree del ensayo con sus registros y exportaciones, y los registros binarios del MySQL local
(`FLUSH BINARY LOGS; PURGE BINARY LOGS BEFORE NOW();`), porque guardan los cambios del ensayo. Se anota en
las tareas la fecha y quién lo borró. Solo quedan las cantidades.

## El día en Producción

1. Copia de seguridad completa y **comprobada**: restaurarla en otra base y comparar conteos. Sin eso no se
   sigue.
2. Fusionar a `main` (despliegue 1). Comprobar que Documentos se ve igual y que el comando, en revisión,
   dice lo mismo que en el ensayo.
3. A una hora sin cambio de turno: `down`, `--aplicar` (con la lista de PA-06), `up`.
4. Revisión otra vez (cero pendientes), conteos y recorrido corto de Calle.
5. Un día de uso real. Luego, revisión otra vez y despliegue 2.
6. Encender Documentos en el primer componente nuevo, con Edwar mirando.

**Si algo sale mal antes del paso 5**, se devuelve el código y ya. La copia de seguridad solo se restaura si
hubiera daño de datos: perdería las marcaciones hechas después de tomarla.

## Calendario

| Día | Entrega 1 (carpeta `edudev`) | Documentos (worktree aparte) | Edwar |
|---|---|---|---|
| **Mié 16, tarde** | CLI-02, en curso | Este plan | — |
| **Jue 17** | CLI-03 a CLI-06; en los huecos, CLI-04, CLI-08 y CLI-11 a CLI-14 | **CLI-19 primero**; después CLI-20 a CLI-22, CLI-24 y CLI-25 | **Temprano: aprobar y responder.** Correr la consulta de PA-06 en Producción |
| **Vie 18** | CLI-07, CLI-10, CLI-09, CLI-15 a CLI-17 | CLI-26, CLI-27; tras la entrega 1, CLI-23 y CLI-28. Juntar con `eduDev`, CLI-29 a CLI-32 | **Al mediodía: la lista de PA-06.** Al cierre: decidir si Documentos va el lunes |
| **Sáb 19** | CLI-18 (MySQL) | CLI-33: suite en MySQL y **ensayo** | Trae la copia, recorre Calle, borra la copia. PR a `develop`; lo fusiona cuando usted lo pida |
| **Dom 20** | — | Solo si el ensayo no pasó: corregir y repetirlo | Decidir |
| **Lun 21** | Con la 3+4 | Temprano, Pruebas completo, con las dos partes. Después **Producción: despliegue 1, llenado y comprobación** (CLI-34) | Copia de seguridad, «fusiona», recorrido |
| **Mar 22** | — | **Producción: despliegue 2** (CLI-35) | «Fusiona», primer componente nuevo |

**Ruta crítica:** aprobación → CLI-19 → CLI-25 → juntar con `eduDev` → qa → ensayo → despliegue 1. La
entrega 1 la cruza en un punto: CLI-28 espera a CLI-10, que es la última de una fila de cinco tareas
sobre el mismo archivo (`Componentes.php`).

### ¿Alcanza?

**Alcanza, pero sin margen.** Quedan unas 16 tareas de la entrega 1 y 14 de Documentos antes del ensayo:
alrededor de **15 por día** el jueves y el viernes. El historial del proyecto muestra normalmente de 4 a 9
entregas por día y un pico de 14 (30/11). Ayudan los dos frentes en paralelo y que varias tareas son
pequeñas; no hay con qué absorber un ensayo fallido ni una tarea que qa devuelva dos veces.

**Lo que no cabe el lunes** es abrir Documentos a otros componentes en Producción **después de verificar de
verdad** lo anterior: habría horas, no un día de uso.

| Opción | El lunes en Producción | A cambio |
|---|---|---|
| **A (recomendada)** | Entrega 1 y Documentos amarrado a Calle. En Pruebas, todo, también abierto a otros | Abrirlo en Producción pasa al martes 22 |
| B | Todo: despliegue 1 temprano y el 2 al final del día | La verificación es de horas. Sirve si la mañana sale perfecta. Un error aquí muestra documentos a quien no debe |
| C | Solo la entrega 1. Documentos, desde el 22 | Es la salida si el viernes al cierre Documentos no está terminado **y con qa**, o si el ensayo no pasa |

Como Documentos va en su propia rama hasta el viernes, pasar a C no exige deshacer nada. En ninguna opción
se recortan qa ni el ensayo.

## Consulta de apoyo para PA-06 (solo lectura)

La corre **Edwar en Producción, el jueves 17**. Muestra cada carpeta principal, quién la creó, de qué equipo
es hoy esa persona y si guarda evidencias de otro componente. Trae nombres: el resultado no se copia a un
agente ni a otra IA.

```sql
SET SESSION TRANSACTION READ ONLY;

WITH RECURSIVE arbol AS (
    SELECT id, id AS raiz FROM carpetas WHERE carpeta_id IS NULL
    UNION ALL
    SELECT c.id, a.raiz FROM carpetas c JOIN arbol a ON c.carpeta_id = a.id
),
evidencias AS (
    SELECT documento_id AS doc, componente_id AS comp FROM marcaciones
    UNION SELECT soporte_documento_id, componente_id FROM derivaciones
    UNION SELECT evidencia1_documento_id, componente_id FROM derivaciones
    UNION SELECT evidencia2_documento_id, componente_id FROM derivaciones
    UNION SELECT evidencia3_documento_id, componente_id FROM derivaciones
    UNION SELECT evidencia1_documento_id, componente_id FROM supervisiones
    UNION SELECT evidencia2_documento_id, componente_id FROM supervisiones
    UNION SELECT soporte_documento_id, componente_id FROM casos_cctv
    UNION SELECT evidencia1_documento_id, componente_id FROM casos_cctv
    UNION SELECT evidencia2_documento_id, componente_id FROM casos_cctv
    UNION SELECT evidencia3_documento_id, componente_id FROM casos_cctv
)
SELECT r.id, r.uuid, r.nombre AS carpeta, IF(r.activa, 'sí', 'no') AS activa,
       u.name AS la_creo, cu.nombre AS componente_de_quien_la_creo,
       COUNT(DISTINCT a.id) - 1 AS subcarpetas,
       COUNT(DISTINCT d.id) AS documentos,
       COUNT(DISTINCT e.doc) AS evidencias_de_modulos,
       GROUP_CONCAT(DISTINCT ce.nombre ORDER BY ce.nombre) AS componentes_de_esas_evidencias
FROM arbol a
JOIN carpetas r ON r.id = a.raiz
LEFT JOIN documentos d ON d.carpeta_id = a.id
LEFT JOIN evidencias e ON e.doc = d.id
LEFT JOIN componentes ce ON ce.id = e.comp
LEFT JOIN users u ON u.id = r.creado_por
LEFT JOIN dependencia_usuario du ON du.user_id = u.id AND du.dependencia_id = r.dependencia_id
LEFT JOIN componentes cu ON cu.id = du.componente_id
GROUP BY r.id, r.uuid, r.nombre, r.activa, u.name, cu.nombre
ORDER BY r.nombre;
```

**Qué mirar:** una carpeta creada por alguien de otro equipo, o que por su nombre no es de Calle. «Turnos ·
Básica» y similares no hay que listarlas si la última columna dice un solo componente: pasan solas. **Qué
entregar, antes del viernes al mediodía:** el `id` de cada carpeta y su componente, o «ninguna».

Una carpeta de otro componente no puede quedar **dentro** de una de Calle. Si la hay, primero se saca a la
raíz.

## Preguntas para Edwar

| P | Pregunta | Recomendación |
|---|---|---|
| 1 | ¿«Entregar el lunes 21» es en Pruebas o en Producción, y con Documentos ya abierto a otros? | **Producción con la opción A:** entrega 1 y Documentos amarrado a Calle. Abierto a otros: el lunes en Pruebas y el martes 22 en Producción |
| 2 | Un componente que ya usa Turnos tiene la carpeta «Turnos · Básica», hecha por el sistema. Al encender Documentos, ¿recibe las cuatro iniciales? CA-22 dice que si ya tiene carpetas no se crea nada | **Sí, las recibe.** Cuentan solo las hechas por una persona. Si no, casi ningún equipo que ya trabaja las recibiría |
| 3 | ¿Las carpetas sin documentos impiden eliminar un componente creado por error? | **No**, se tratan como los nodos. Si hay un documento, un enlace, una recepción o un grupo, no se elimina |
| 4 | La spec pide el ensayo en el servidor de Pruebas; la copia no debe salir de su equipo. ¿Dónde se hace? | **En su equipo**, con el mismo MySQL 8.4. En Pruebas se repite el procedimiento con los datos que ya tiene |
| 5 | ¿Se puede poner Producción en mantenimiento mientras se llena? | **Sí, de noche, después de las 11 p. m.** (Edwar, 2026-12-17). El sábado se mide cuánto dura |
| 6 | ¿La auditoría vieja sin componente queda marcada como de Calle? Se escribe solo ese dato | **Sí.** La alternativa es una regla especial para siempre |
| 7 | Si el viernes al cierre Documentos no está terminado y con qa, ¿el lunes sale solo la entrega 1? | **Sí** (opción C), y decidirlo el viernes, no el lunes |

## Riesgos, del más grave al menos grave

| R | Riesgo | Qué se hace |
|---|---|---|
| R1 | Un componente ve documentos de otro | Filtro en el modelo, exigencia al guardar, pruebas por dirección directa para cada ruta, qa dedicada y puerta cerrada hasta el despliegue 2 |
| R2 | Calle deja de ver algo suyo | Lo pendiente se sigue viendo, y huella idéntica antes y después como condición para pasar |
| R3 | Los datos personales y de salud de la copia se filtran | Lugar, acceso y borrado descritos arriba; los agentes solo ven cantidades |
| R4 | La «obligatorio» corre antes de llenar | Su archivo no está en `eduDev`; además se niega si hay vacíos |
| R5 | El calendario obliga a correr la verificación | Dos despliegues, decisión el viernes y la opción C lista. No se recortan qa ni el ensayo |
| R6 | Producción tiene un caso que no conocemos: evidencias mezcladas, CCTV en dos componentes, gente de otro equipo en un grupo | El comando se detiene. La consulta de PA-06 muestra parte el jueves, con tiempo |
| R7 | Hay que devolverse cuando otro componente ya usa Documentos | No se puede sin exponerlos: se apaga el módulo ahí y se corrige hacia adelante. Por eso el primer encendido es con Edwar mirando |
| R8 | Un punto público que no pasa el componente guarda la foto de Básica en Calle, sin error, durante la ventana | Una prueba por cada fila del inventario con un componente distinto de Calle |
| R9 | MySQL rechaza lo que SQLite acepta (llaves, índices, columna obligatoria) | CLI-33 en MySQL 8.4 y el ensayo con datos reales |
| R10 | 39 archivos de prueba crean documentos o carpetas sin componente | Las fábricas le ponen uno por defecto (CLI-19). La rama «obligatorio» corre la suite completa con el dato exigido |
| R11 | Los dos frentes chocan al juntarse | Archivos repartidos en las tareas; solo tres esperan a la entrega 1 (CLI-23, CLI-28 y una vista de CLI-27) |
| R12 | Los avisos de la campana no coinciden con la versión, porque son dos despliegues y el número sale de contar fusiones | Comprobar qué número calcula `main` antes de cada fusión y poner esa sección en el CHANGELOG |

## Diferencias con la spec que conviene conocer

1. **§5 y CA-16.** Las evidencias pasan al componente de su registro, pero Calle debe ver «exactamente lo
   mismo». Si hay evidencias de otro componente, hoy Calle las ve en Documentos y dejará de verlas. Se
   sigue §5; CA-16 se lee como «lo mismo, salvo esas evidencias, listadas».
2. **§5.1, paso 1 («solo agregar»).** También se cambia un índice de `grupos_custodia`, sin tocar datos.
   Esperar al despliegue 2 haría fallar CCTV en un segundo componente entre los dos despliegues.
3. **§3 y CA-22** (pregunta 2), **D-2 y D-11** (pregunta 3), y **§5.1, paso 6** (pregunta 4).

## Documentación (CLI-31)

- `domain.md`: RN-01, RN-08, RN-09, RN-12, RN-51 (se reemplaza) y RN-73 (nueva).
- Manual: Documentos por componente, carpetas iniciales, custodia y enlaces.
- `CHANGELOG.md`: el despliegue 1 anuncia la entrega 1; que Documentos se puede usar en otros componentes se
  anuncia con el 2, que es cuando es cierto.
- `docs/INICIO.md`: el comando de llenado y las reversas.
