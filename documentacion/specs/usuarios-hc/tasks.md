# Tareas: Usuarios HC (DOC-26)

> **Estado: Aprobadas con la spec DOC-26 v1.1 (Edwar, 2026-11-24).** PA-09 y PA-18 bloquean solo
> el paso a producción. **UHC-23 y UHC-24** (v1.3, causa de fallecimiento) siguen decisiones de
> José del 2026-12-02, **pendientes de ratificación de Edwar en el PR a `develop`**.

Prefijo `UHC`. Plan: [plan.md](plan.md). Spec: [spec.md](spec.md) v1.1, aprobada. Pruebas en
`tests/Feature/UsuariosHc/`, con nombres `test_doc26_caNN_…`. Una tarea a la vez, cada una con la
suite completa pasando.

**Reparto:** Edwar es el Dueño de Producto y toma lo que toca archivos de DOC-25 (UHC-01) y la
Policy (UHC-04), que DOC-27 usa desde el primer día; desde el 1/12 está en DOC-27, donde también
caben UHC-19 y UHC-21. José lleva el resto. José tiene además ACC-15 (~0,5 días) y ayuda en
DOC-27 el 7, el 9 y el 10/12.

**Entrega del 30/11 a `develop`** (la necesita DOC-27): UHC-01, UHC-02, UHC-04 y UHC-05 (más
UHC-03 y UHC-10, que ya estarán). Columna **Entrega**.

Estimación en días-persona. La columna **PA** dice de qué pregunta depende la tarea (de la spec,
PA-NN; de este plan, P-NN); se construye con la respuesta por defecto.

## Con DOC-26 sola

| Tarea | Qué | CA | Tipo | Quién | Est. | Depende | PA | Entrega | Estado |
|---|---|---|---|---|---|---|---|---|---|
| UHC-01 | **Módulo y llegada.** `usuarios_hc` al final de `Componente::MODULOS`; `InicioController` deja llegar a Lectura a `documentos` y `usuarios_hc`; `routes/usuarios-hc.php` con solo la lista (página vacía) y su carga en `bootstrap/app.php` con `"can:modulo,'usuarios_hc'"`. **Sin migración ni seeder de encendido** (PA-29). Ajustar las pruebas de DOC-25: quitar `AccesoPorComponenteTest.php:45` (la 44 ya fija los cuatro de Calle; cambia lo que verifica, plan D2) y agregar `usuarioHc` a `ModulosPorComponenteTest::parametrosEn()` y `UsuarioHc::class` a su lista de Policies (esto último al llegar UHC-02) | CA-01 (llegada, rechazo de Calle), CA-35 | Backend | Edwar | 0,5 | — | PA-29 | 30/11 | Hecha (2026-11-25; los ajustes de `ModulosPorComponenteTest` con `UsuarioHc` esperan a UHC-02) |
| UHC-02 | **Esquema y modelos.** Una migración, `2026_11_25_000001_crear_usuarios_hc` (antes que las de DOC-27), con `usuarios_hc`, `usuario_hc_identidades`, `usuario_hc_caracterizaciones`, `usuario_hc_respuestas`, `usuario_hc_cambios` (con `codigo_antes`/`codigo_despues`), `usuario_hc_fotos`, `catalogo_cie10` y `catalogo_paises` (vacíos) e índices únicos; modelos y relaciones (`componenteRegistro` sin `ComponenteScope`); `DependenciaScope` en `UsuarioHc`; `normalizarTexto` y `normalizarCodigo` (uno solo para documento y ficha, sin guion: «F-120» y «F120» dan `F120`; `numero_ficha` guarda lo escrito con sus guiones; plan D5); `saving` arma `nombre_completo` y las columnas normalizadas; accessor de edad; `UsuarioHcFactory`. **Primero esquema y modelo a `develop` el 26/11 a mediodía**, para que Edwar arranque UHC-04 | CA-12 (edad) | Backend | José | 1,25 | — | PA-03, PA-20, PA-28 (P-17 resuelta: sin columna de estado en las respuestas) | 30/11 | Hecha (2026-11-25; probada también en MariaDB local. Las tablas que cuelgan de la ficha impiden borrarla: `restrictOnDelete`. Pruebas en `UsuariosHcModeloTest`. La línea de `UsuarioHc` en `ModulosPorComponenteTest` prueba algo de verdad desde UHC-04) |
| UHC-03 | **Listas cortas.** Bloque `usuarios_hc` en `config/repositorio.php` (opciones, `retiradas`, `excluyentes`); `UsuarioHc::CAMPOS`; **firma genérica, que usa DOC-27 (plan D8):** `UsuarioHc::opciones(array $lista, array $yaTiene = []): array` (vigentes más las retiradas que el registro ya tiene, con su texto) y `UsuarioHc::chocanExcluyentes(array $lista, array $codigos): bool`, sin atarse a `CAMPOS` ni a la ficha; lo de la ficha las llama con su bloque y sus respuestas. Prueba: `test_doc26_ca18_opciones_y_excluyentes_funcionan_con_cualquier_lista` (lista armada en la prueba) | CA-18 (opciones) | Backend | José | 0,5 | UHC-02 | PA-05, PA-07 | 30/11 | Hecha (2026-11-25; 12 listas en `repositorio.usuarios_hc`, 22 campos en `CAMPOS`, `SIN_DOCUMENTO = SD`. El texto de `opciones()` es para mostrar: para guardar, el texto guardado o el de la configuración. La comuna se pasa como `[opciones => repositorio.comunas]`. Pruebas en `UsuariosHcListasTest`) |
| UHC-04 | **Permisos y auditoría.** `UsuarioHcPolicy`: `before` con el módulo **y la dependencia de la ficha para todos los métodos**; `viewAny`, `view`, `create`, `verCaracterizacion`, `update`; `conocidaPor`/`editablePor` en el modelo; las cuatro acciones de `AccionAuditoria` (sin `CatalogoHcCargado`). Pruebas de la Policy: Calle sin módulo, Lectura sin caracterización, otro componente sin caracterización ni edición, líder y superadministrador sí, ficha de otra dependencia negada en cada método aunque sea el líder | CA-13 y CA-16 (Policy), CA-31 (Policy) | Backend | Edwar | 1 | UHC-02 | PA-02, PA-03, PA-11 | 30/11 | Hecha (2026-11-26; pruebas en `UsuarioHcPolicyTest`. `conocidaPor`/`editablePor` reciben `Componente\|int\|null`, como el plan) |
| UHC-05 | **Búsqueda.** `scopeBuscar` (cada palabra en nombre o alias, documento por parte, ficha exacta, identidades anteriores con la regla de la ficha vigente, término vacío no filtra) y la marca «coincide con un dato anterior». Pruebas con tildes, mayúsculas, «ñ», signos, alias, documento escrito con puntos, ficha exacta (sin guion: «F120» y «f-120» encuentran «F-120») y reasignada; **la misma clase corrida también contra MySQL** (plan D5) | CA-03, CA-04 (búsqueda) | Backend | José | 1 | UHC-02 | PA-01, PA-21 a PA-23 | 30/11 | Hecha en SQLite (2026-11-26; `scopeBuscar` y `coincidenciaAnterior` en `UsuarioHc`, pruebas en `UsuariosHcBusquedaTest`; la ficha anterior se esconde solo si la tiene vigente alguien de la misma dependencia, en la consulta; topes de 100 caracteres y 10 palabras, contados después de normalizar; casos de borde en `UsuariosHcBusquedaCasosTest`; dos revisiones de QA). Corrida en MySQL el 2026-11-26 (Edwar): 25 pruebas pasan; se ajustó una prueba que comparaba el SQL con las comillas de SQLite |
| UHC-06 | **Lista.** `Livewire\UsuariosHc\Listado` (tabla Filament): columnas **sin foto**, búsqueda con el scope, filtro de componente (salto de scope por escrito), páginas de 25, búsqueda, filtros y página que se conservan, «Ver» y «Editar» con `->authorize()`; vista `usuarios-hc/index`; entrada en el menú para todos los roles (`sidebar.blade.php`, archivo compartido: avisar a Edwar) | CA-01 (menú), CA-02, CA-17 (sin fotos), CA-21 (lista) | Frontend | José | 0,75 | UHC-01, UHC-04, UHC-05 | PA-01, PA-17 | 1/12 | Hecha (2026-11-26; búsqueda con `searchUsing` de la tabla, no por columna, para pasarle a `buscar()` el texto entero; columnas nombre (alias y marca debajo), documento, ficha, componente de registro y estado vital; «Ver» y «Editar» con `->authorize()` y solo si existen `usuarios-hc.show` (UHC-11) y `usuarios-hc.edit` (UHC-12): hasta entonces no se pintan; búsqueda recortada a 100 en el servidor, también la que vuelve de la sesión (Filament fija `maxlength` en 1000); tamaño de página solo 25, 50 o 100; el filtro de componente quita un valor que no esté entre sus opciones; búsqueda y filtros en la sesión por dependencia; menú: grupo propio «Personas atendidas» en `sidebar.blade.php` (José, 2026-11-26; el plan D11 decía el grupo `principal`: IYE-01 de DOC-27 va dentro de este grupo, debajo de Usuarios HC). Pruebas en `UsuariosHcListadoTest` y `UsuariosHcListadoCasosTest`; revisada por QA. El 403 de `can:` salía en inglés: «Forbidden» y «This action is unauthorized.» traducidos en `lang/es.json` (vale para toda la aplicación); la página propia `errors/403` queda como candidata) |
| UHC-07 | **Crear, servidor.** `UsuarioHcController@create/store`; `GuardarUsuarioHcRequest`: documento obligatorio salvo «Sin documento», `regex:/^[0-9A-Z]{1,20}$/` sobre el texto en mayúsculas y recortado (**no** `alpha_num`), ficha `regex:/^[0-9A-Z-]{1,30}$/` sobre el texto en mayúsculas y recortado, más al menos una letra o número («---» se rechaza) (PA-20), unicidad en toda la dependencia sobre la ficha normalizada sin guion («F120» choca con «F-120»); `QueryException` del índice → mismo mensaje; componente de registro del contexto; auditoría; **`POST usuarios-hc/coincidencias` con `throttle`** (HTML parcial, solo identificación). Agrega sus rutas a la prueba de CA-31 | CA-05, CA-06, CA-07 (servidor), CA-08, CA-20 (al crear), CA-21 (mensajes), CA-28, CA-29, CA-31 (rutas) | Backend | José | 1 | UHC-03, UHC-04 | PA-19, PA-20, PA-21 | 2/12 | Hecha (2026-11-27; rutas `usuarios-hc.create` (`GET nueva`), `store` y `coincidencias` (`throttle:60,1`), las tres con `can:create`. El documento se guarda como se escribió, solo recortado (§2, CA-08); la regla del plan queda como `/^[0-9A-Za-z]{1,20}$/` sobre el texto sin pasarlo a mayúsculas, que es lo mismo. Mensajes de repetido y aviso con el texto del tipo («Cédula de ciudadanía 900», «Sin documento»), sin enlace a la ficha hasta UHC-11. Después de guardar vuelve a la lista con mensaje. El aviso busca primero documento, ficha y alias exactos, y después el nombre por tandas, sin tope antes de comparar. Un nombre o alias cuya búsqueda normalizada no cabe en su columna se rechaza con mensaje. `crear.blade.php` es un formulario mínimo: UHC-08 lo completa y pone «Nueva ficha» en la lista. Pruebas en `UsuariosHcCrearTest` y `UsuariosHcCrearCasosTest`; tres revisiones de QA. Límites conocidos: con más de 10 coincidencias por nombre salen las de menor id, ordenadas por nombre (la spec no fija cuáles); los `LIKE` del aviso por nombre no usan índice, así que si en una dependencia grande se mide lento, un índice o una tabla de palabras) |
| UHC-08 | **Crear, pantalla.** Formulario (parcial común con la corrección), número que se oculta con «Sin documento», aviso de coincidencias mientras se escribe (por `POST`). Sin el campo de foto si UHC-09 todavía no está. En claro y oscuro, en celular | CA-05, CA-07 (pantalla) | Frontend | José | 0,75 | UHC-07 | — | 4/12 | Hecha (2026-11-30; parcial `_identificacion` en dos grupos, dos columnas desde `sm`; con «Sin documento» el número sale oculto y deshabilitado desde el servidor (también con `old()` y al editar una ficha SD) y `resources/js/usuario-hc.js` lo mantiene sin borrar lo escrito; aviso por `POST` con espera de 400 ms, `AbortController`, sin pintar redirecciones, consulta al cargar si vuelve con errores y errores en silencio; un solo envío del formulario (doble clic); botón «Nueva ficha» con `@can('create')`. QA: el aviso decía «igual puedes crear» con documento o ficha repetidos → ahora `coincidencias` marca las que bloquean (mismo tipo y número, o misma ficha) y el aviso dice que no se puede crear; el número oculto ya no viaja en el aviso. Pruebas en `UsuariosHcCrearPantallaTest`. **Falta:** el enlace a la ficha en el aviso y en el mensaje de repetido (CA-21) cuando exista UHC-11; el JS no tiene pruebas automáticas, se prueba a mano) |
| UHC-09 | **Fotos, servidor y formularios.** `App\Rules\LadoMaximoImagen` sacada de `EnvioPublicoController` (que pasa a usarla); recodificar con GD a JPEG bajo `function_exists` (sin GD se rechaza, P-18); `FichasUsuariosHc::cambiarFoto` y quitar (versiones, nada se borra, motivo, historial, revisión); `UsuarioHcFotoController@ver` con `no-store`, la CSP de `previsualizar` y auditoría cada vez; el campo en los formularios de crear y corregir (`x-campo-archivo` sin sello). Pruebas: formatos, más de 4096 px, JPEG con EXIF y GPS subido sin navegador, sin sesión, Calle, otra dependencia, no aparece en Documentos | CA-01 (foto), CA-17 (foto), CA-22, CA-31 (foto), CA-32 | Backend | José | 1 | UHC-07, UHC-10, UHC-12 | PA-10, PA-15, PA-17, P-18 | 11/12 (se queda, Edwar 2026-11-24; ver «Calendario») | Hecha (2026-11-30; `App\Rules\LadoMaximoImagen`, que usa también `EnvioPublicoController`; en `FichasUsuariosHc` la foto entra en `corregir()` (un motivo, una revisión, una auditoría; historial sección `foto` «Con foto / Sin foto / Foto nueva») y al crear con `prepararFoto()` + `ponerFotoInicial()` (recodifica fuera de la transacción); `protegiendoArchivos()` quita lo escrito si algo falla; recodifica con GD a JPEG (sin EXIF ni GPS); nada se borra. `UsuarioHcFotoController@ver`: `no-store`, CSP, `nosniff`, auditoría cada vez; 404 sin foto vigente o con foto de otra ficha. Campo sin sello en crear y corregir, con «Quitar la foto». QA: un PNG de 4096 px daba error 500 con 128 MB → presupuesto de memoria antes de decodificar (medido: JPEG ~5 bytes por píxel, PNG ~12), que sube `memory_limit` solo para esa petición hasta `repositorio.memoria_maxima_foto_mb` (512) o rechaza con mensaje; regla `extensions` además de `mimes` («.exe» con contenido de foto pasaba). Pruebas en `UsuariosHcFotosTest` y `UsuariosHcFotosCasosTest`. **Sin prueba automática:** el rechazo sin GD y el tope de memoria; el JS se prueba a mano) |
| UHC-10 | **Cámara sin sello.** Hoy `x-campo-archivo` sella aunque reciba `:sello="null"` (`campo-archivo.js:381`, `dataset.sello \|\| 'Evidencia'`). Cambiar: la vista no escribe `data-sello` si es `null`; sin él, no se estampa, el botón de cámara no pide ubicación y `reducirImagen` vuelve a codificar siempre (quita el EXIF en el navegador). Turnos, derivaciones y supervisión siguen igual. **La prueba automática solo revisa el HTML** (que no lleva `data-sello`); el JS se comprueba a mano en UHC-17. Archivo compartido: avisar a Edwar (`campo-archivo.blade.php`, `campo-archivo.js`) | CA-22 (sin sello, solo HTML) | Frontend | José | 0,5 | — | PA-15 | 30/11 | Hecha (2026-11-26; `:sello="null"` llegaba como «Evidencia» porque `@props` aplica el valor por defecto con `??`: el «Evidencia» se pone ahora solo si no se pasó la prop. Sin `data-sello`, un campo con cámara no estampa, no pide ubicación, envía `tomadas[]` vacío (UHC-09 no lo exige ni lo rechaza) y recodifica toda imagen con `reducirImagen(…, { siempre: true })`. Pruebas en `UsuariosHcFotoCampoTest` y `UsuariosHcFotoCampoCasosTest`; revisada por QA; el JS, a mano en UHC-17) |
| UHC-11 | **Ver la ficha e historial.** Ficha con identificación, foto (si hay), estado vital y componente de registro; botones a caracterización e historial solo con `@can('verCaracterizacion')`; ruta del historial con `can:verCaracterizacion` y `UsuarioHcConsultado`; horas con `->fechaHora()`; vacío = «No informado», edad = «Sin información». Agrega sus rutas a CA-31 | CA-12 (pantalla), CA-14 (se ve), CA-16, CA-17 (historial), CA-31 (rutas) | Backend + frontend | Edwar | 0,5 | UHC-04 | PA-11 | 11/12 (movida por Edwar 2026-11-24) | Hecha (2026-11-30; rutas `usuarios-hc.show` (`can:view`) y `usuarios-hc.historial` (`can:verCaracterizacion`, audita `UsuarioHcConsultado` con `parte = historial` en cada apertura; la etiqueta de la acción pasa a «Abrió la caracterización o el historial…»). Vistas `ver` e `historial` (50 por página, lo más reciente primero). **Decisión:** la edad va solo con `@can('verCaracterizacion')`, porque sale de la fecha de nacimiento (caracterización): Lectura y otro componente ven identificación, foto y estado vital. La lista y «Ver usuario HC» de Estadías ya apuntaban a `usuarios-hc.show`; la notificación de fallecida con estadía activa ahora lleva la URL relativa a la ficha. El enlace a la ficha en el aviso de coincidencias y en el mensaje de repetido (CA-21) sigue pendiente. CA-31: las dos rutas entran solas en `ModulosPorComponenteTest` (comparten `{usuarioHc}`). Pruebas en `UsuariosHcFichaTest`)|
| UHC-12 | **Corregir identificación, servidor.** Servicio `FichasUsuariosHc` (autorizar, revisión atómica, comparar, motivo, historial por campo, identidades anteriores, auditoría **solo con campos y motivo**); `edit/update`; **acepta el tipo de documento retirado que la ficha ya tenía**; estado vital y fecha de fallecimiento sin avisos; el componente de registro no cambia. **Firma que usa DOC-27 (plan D7):** `FichasUsuariosHc::cambiarEstadoVital(UsuarioHc $ficha, string $estado, ?CarbonInterface $fecha, string $motivo): void`, sin autorizar ni comparar la revisión del formulario adentro (la autoriza quien la llama), en la transacción de quien llama: historial por campo, `revision` +1, `UsuarioHcActualizado` sin valores; si nada cambia, no escribe. Prueba: `test_doc26_ca19_cambiar_estado_vital_escribe_historial_revision_y_auditoria_sin_autorizar_adentro`. La prueba de CA-30 abre además la pantalla de Auditoría con el registro (el formato anidado daba 500). Agrega sus rutas a CA-31 | CA-04 (de punta a punta), CA-13 (rutas y guardado), CA-14, CA-15, CA-18 (tipo de documento), CA-19, CA-20, CA-30, CA-31 (rutas), CA-37 (identificación) | Backend | José | 1,25 | UHC-07 | PA-04 | 3/12 | Hecha (2026-11-27; `App\Services\FichasUsuariosHc`: `corregir()` y `cambiarEstadoVital()` con la firma de D7. Los dos exigen motivo (también contra el espacio duro) y un estado «viva» o «fallecida», y suben la revisión con un `UPDATE` atómico. Rutas `usuarios-hc.edit` (`GET {usuarioHc}/editar`) y `usuarios-hc.update` (`PUT {usuarioHc}`) con `can:update`; «Editar» de la lista aparece solo. **Ficha de otra dependencia → 404:** lo da el arreglo general de Edwar en `bootstrap/app.php` (27/11: `EstablecerDependencia` antes de `SubstituteBindings`, así el scope actúa al resolver `{usuarioHc}`); sin él daba 403. Auditoría «Corrigió la ficha n.º {id}», sin el nombre (sería un valor). Sin cambios, no escribe nada y lo dice. El formulario guarda la revisión con que se abrió también al volver con un error, para no pisar un cambio ajeno al reenviar. Fecha de fallecimiento: solo formato, sin regla de fecha futura (la spec no la fija). Vistas mínimas `editar.blade.php` y el parcial común `_identificacion.blade.php`: UHC-13 las completa. Pruebas en `UsuariosHcCorregirTest` y `UsuariosHcCorregirCasosTest`; revisada por QA) |
| UHC-13 | **Corregir identificación, pantalla.** El parcial de UHC-08 con valores, motivo y el aviso de «otra persona cambió la ficha» | CA-14, CA-15 (pantalla) | Frontend | José | 0,5 | UHC-08, UHC-12 | PA-04 | 11/12 | Hecha (2026-11-30; `editar.blade.php` completa: encabezado con el componente de registro y la última actualización en 12 h; el parcial `_identificacion` con los valores y la foto; estado vital en su sección, con la fecha de fallecimiento oculta y deshabilitada con «Viva» desde el servidor y con `iniciarEstadoVital` en `resources/js/usuario-hc.js` (el servidor ya la borraba con «Viva», no cambia lo guardado); motivo `required` con `maxlength` 1000 y errores enlazados (`aria-invalid`, `aria-describedby`). **Aviso de revisión (CA-15):** recuadro arriba «No se guardó: recarga la ficha» con el mensaje del servidor y el botón «Recargar la ficha»; sale una sola vez porque la pantalla lo declara con `@section('errores_propios', 'revision')` y `partials/alertas` ya no lo repite en la lista ni en el toast (`docs/INTERFAZ.md`). Revisión que falta o no es número: «El formulario llegó incompleto…», sin el nombre técnico del campo. Sin JavaScript la fecha no se puede llenar (riesgo bajo: `app.js` siempre carga). El manual aún no tiene sección de Usuarios HC: va con la última tarea del módulo. Pruebas en `UsuariosHcCorregirPantallaTest` y `UsuariosHcCorregirPantallaCasosTest`; revisada por QA) |
| UHC-14 | **Caracterización, una sola pantalla.** Ruta `…/caracterizacion` con `can:verCaracterizacion` y `UsuarioHcConsultado`; `Livewire\UsuariosHc\Caracterizacion` con `$fichaId` (busca con scope en cada petición) y formulario Filament desde `CAMPOS`, **deshabilitado si no puede `update`**; guardar con `->authorize('update')` y el servicio de UHC-12; selecciones que se limpian, varias, excluyentes, principal en medicina general, tiempo en calle en tres números, fecha no futura en Bogotá; motivo solo al cambiar un dato informado; historial con código y texto por opción que sale o entra; países y CIE-10 buscados en el servidor y **con el texto guardado** (`getOptionLabelUsing`, `getOptionLabelsUsing` en `Select::multiple()`); campos del catálogo ocultos si está vacío. Las pruebas crean los códigos del catálogo que necesitan (no dependen de UHC-15) | CA-09, CA-10, CA-11, CA-12 (fecha), CA-13 (guardar), CA-14, CA-15, CA-18, CA-30 (caracterización), CA-31 (Livewire), CA-33, CA-34, CA-37 | Backend + frontend | José | 2 | UHC-03, UHC-12 | PA-04, PA-06, PA-07, PA-08, PA-25, PA-28 | 15/12 | Hecha (2026-11-30, adelantada. **Servidor** en `FichasUsuariosHc`: `guardarCaracterizacion()` (autoriza `update`; revisión atómica; valida dentro de la transacción: códigos vigentes o los que la ficha ya tiene, excluyentes, principal de medicina general entre los elegidos, fecha de nacimiento no futura en Bogotá, tiempo en calle 0–65535; historial `seccion = caracterizacion` con una fila por campo y por opción que sale o entra; auditoría con etiquetas y motivo, sin valores), `caracterizacion()` (valores, textos guardados, opciones, campos ocultos por catálogo vacío) y `buscarCatalogo()`. Motivo con tope de 1000 también en el servidor (`MOTIVO_MAXIMO`, lo usan el Request y las dos pantallas). Ruta `usuarios-hc.caracterizacion` con `UsuarioHcCaracterizacionController` (audita una vez por apertura, no por cada petición de Livewire). **Pantalla** `App\Livewire\UsuariosHc\Caracterizacion`: `fichaId` y `revision` con `#[Locked]`; `boot()` exige `verCaracterizacion` en cada petición; formulario desde `CAMPOS` y `COLUMNAS` en secciones (`SECCIONES`); deshabilitado y sin botón si no puede `update`; aviso de revisión con «Recargar la caracterización». Acción de fila «Caracterización» en la lista. **Para Edwar:** (1) agregar una opción a un campo de varias que ya tenía otra pide motivo (PA-04, «cambiar un dato ya informado»); si prefiere que no, es una línea en `compararCaracterizacion()`; (2) cambiar o quitar una respuesta reemplaza la fila vigente y la anterior queda en el historial (PA-28): anotarlo en `domain.md` como excepción a «nada se borra» en UHC-18. Candidatos: buscar «F20 esquizofrenia» (código y nombre juntos) no devuelve nada; la edad no se recalcula en vivo al cambiar la fecha. Sin probar en navegador ni contra MySQL (sin consultas con agrupación, juntas ni JSON): va a UHC-17. Pruebas en `UsuariosHcCaracterizacionTest`, `UsuariosHcCaracterizacionPantallaTest` y `UsuariosHcCaracterizacionCasosTest`; revisada por QA) |
| UHC-15 | **Catálogos CIE-10 y países, comando de carga única.** `php artisan catalogos-hc:cargar {cie10\|paises} {archivo}` (`App\Console\Commands\CargarCatalogoHc`), que Edwar corre en cada servidor con la ruta del archivo; **el archivo no entra al repositorio** (PA-27): ni `database/data/catalogos/` ni migración que cargue datos. Se niega si la tabla ya tiene filas; lee `.xlsx` o CSV con OpenSpout; columnas por contenido; **comprueba F200, 170 y la cantidad mínima antes de escribir**; texto oficial tal cual; tandas de 500 en una transacción; correcciones de nombres de países (P-15); al terminar, `Log::info` con el archivo, la cantidad de códigos y la fecha. `CatalogosHcTest` con CSV que escribe la prueba en un directorio temporal. **Estimación sujeta al archivo:** sigue pendiente su formato real; puede llegar `.xls` o HTML y habría que convertirlo. **No se escribe hasta tener el archivo en la mano** | CA-36 (habilita además en uso real los diagnósticos y la nacionalidad de CA-09 y CA-33, que se prueban sin él) | Backend | José | 0,75 (sujeta al archivo) | UHC-02, archivo de SISPRO | PA-06, PA-13, PA-27, P-15 | Recortada (Edwar, 2026-11-24): después del 15/12, cuando llegue el archivo | Pendiente · fuente elegida (investigación del 24/11); falta el archivo |
| UHC-16 | **Datos de demostración.** `DemoUsuariosHcSeeder` con fichas ficticias en Básica y Estabilización (nunca personas reales), alguna con identidad anterior y, si UHC-09 está, con foto de muestra | — (demostración, sin criterio) | Backend | José | 0,25 | UHC-12, UHC-14 | — | Recortada (Edwar, 2026-11-24): después del 15/12; mientras tanto, fichas a mano en pruebas | Hecha (2026-12-01, adelantada. `Database\Seeders\DemoUsuariosHcSeeder` (`php artisan db:seed --class=DemoUsuariosHcSeeder`): 10 fichas ficticias (documentos 92000000x, «(DEMO)» en el apellido) en «DEMO · Básica» y «DEMO · Estabilización», los mismos componentes del `DemoIngresosEgresosSeeder` de Edwar (DOC-27, documentos 91000000x), en cualquier orden; agrega `usuarios_hc` a los módulos sin quitar ninguno y no cambia el nombre ni reactiva un componente que ya existe. Cubre: ficha con guion (`DEMO-120`), dos «Nubia Peña» (aviso de parecidos), «Sin documento» con alias, tildes y «ñ», siete tipos de documento, una identidad anterior (Wilmer, creado como «Wilson» y corregido), foto de muestra (silueta dibujada con GD; sin GD se omite) y caracterización llena con una corrección con motivo (historial); una sin caracterización. Usa `FichasUsuariosHc` (corregir, caracterizar, foto) actuando como el superadministrador, así que el historial, las identidades y la auditoría quedan como en el uso real; crear repite lo del controlador (no hay servicio de creación). Catálogos: solo si el país o el CIE-10 existen. Idempotente también si una ficha se corrigió a mano (busca el documento o el nombre anteriores). **No corre en producción** (`app()->isProduction()`). No está en `DatabaseSeeder`. Corrido dos veces en MySQL local. Pruebas en `UsuariosHcDemoSeederTest`; revisada por QA. De paso: `test_el_reporte_suma_bien_un_turno_de_noche` fallaba el 1 y el 2 de cada mes (el reporte por defecto empieza el 1 del mes): ahora pasa el rango. **Para Edwar:** su `DemoIngresosEgresosSeeder` (en `eduDev`) reemplaza los módulos del componente por los suyos; si se corre después de otro seeder, le quita módulos (conviene fusionarlos, como este)) |
| UHC-17 | **Verificación.** Suite completa; contra MySQL con una base aparte: crear e índices únicos (CA-28, CA-29, con «F-120» y «F120» chocando), lista, respuestas e historial; recorrido en el navegador con un usuario de cada rol en Básica, Estabilización y Calle, en celular; **a mano, la cámara sin sello ni pedido de ubicación** (UHC-10); encender el módulo desde «Componentes y nodos» en el servidor de pruebas; `memory_limit` de producción para GD | — (verificación; repite CA-03, CA-28 y CA-29 en MySQL) | Backend | Edwar | 0,75 | UHC-01 a UHC-14 | — | 15/12 (Edwar, con la verificación de DOC-27) | Pendiente |
| UHC-18 | **Documentación.** La lista del plan («Documentación»): RN-52 a RN-56; en `domain.md`, que el historial es el registro de verdad y así se cumple «nada se borra» (P-17, resuelta); RN-49, RN-04, RN-06, RN-13, RN-38; «Parámetros del negocio»; glosario; constitución V si PA-07, PA-09 o PA-18 lo piden (texto propuesto a Edwar); `docs/FILAMENT.md`; `CHANGELOG.md` (y la línea de cada catálogo cuando se cargue); referencia de SISPRO en fuentes (sin el archivo); estado de la spec y `README`. **El manual, después del 15/12** | — (documentación, sin criterio) | Frontend (docs) | José | 0,25 (0,5 con el manual) | UHC-14 | — | 16/12 (mañana); el manual, después del 15/12 (recorte 5, Edwar 2026-11-24) | Hecha sin el manual (2026-11-30, adelantada. `domain.md`: RN-52 a RN-56 en «Usuarios HC», con lo que rige hasta DOC-27 (`editablePor` = `conocidaPor`); RN-01 (excepción de la búsqueda, ver RN-52), RN-04, RN-06, RN-13, RN-49, área «Personas atendidas» y «Parámetros del negocio» (los catálogos, «aún no construido»). RN-38 queda para UHC-21. Glosario (Ficha, Caracterización, Estado vital, Componente de registro, Identidad anterior), `docs/FILAMENT.md` (regla 6: `#[Locked]` y `boot()`; columnas de una sección con `gridContainer()`; pantalla de la caracterización), `CHANGELOG.md` en «Sin publicar», estados de los criterios en `spec.md` y `documentacion/README.md`. **Para Edwar:** (1) el plan decía que reemplazar la respuesta vigente «no es una excepción» a «nada se borra», pero el código borra la fila (`usuario_hc_respuestas`) y la constitución IV pide nombrar las excepciones en `domain.md`: quedó nombrada como **excepción explícita**, sin cambiar lo decidido en P-17; (2) el plan pedía la referencia de SISPRO y el documento v1.6 como F-12 en `documentacion/fuentes/`, que CLAUDE.md dice que no se modifica: no se hizo; decidir dónde va (el archivo de SISPRO además no existe aún); (3) CA-38 y PA-30 (mínimo de 3 letras al buscar, spec v1.2) siguen por aprobar y no tienen tarea; (4) constitución V: PA-07 ya se cumple sin cambiar el texto (texto opcional en la spec); PA-09 y PA-18 siguen abiertas. Revisada por QA. **Falta:** el manual, y con UHC-11 actualizar la foto en RN-56 y en el CHANGELOG (hoy se ve solo al corregir)) |

**Suma con DOC-26 sola: 14,75 días-persona** (Edwar 1,5; José 13,25). **Tras los recortes y el
reparto del 2026-11-24: 13,5 hasta el 15/12** (Edwar 2,75; José 10,75), más 1,25 después del
15/12 (UHC-15, UHC-16 y el manual). La cuenta, en «Calendario». La estimación anterior,
10,5, no contaba los cambios de la v0.3 (GD, CSP, Policy con dependencia, texto guardado en los
selectores, historial con códigos, JS del sello) y se quedaba corta en la caracterización (≈ 2
días, no 1).

## Con DOC-27 (esperan a las estadías)

| Tarea | Qué | CA | Tipo | Quién | Est. | Depende | PA | Estado |
|---|---|---|---|---|---|---|---|---|
| UHC-19 | `conocidaPor` y `editablePor` con estadías válidas (activa o egresada; anulada no cuenta) | CA-24, CA-25 | Backend | Edwar (dentro de DOC-27) | 0,5 | DOC-27 (estadías), UHC-04 | PA-03 | Hecha (2026-11-30; `UsuarioHc::estadiasValidas()` (activa o egresada, por `entreComponentes()`, columnas mínimas) y `conocidaPor`/`editablePor` según CA-24 y CA-25: edita solo el componente de la estadía activa; sin estadías válidas, el de registro; solo egresadas, nadie salvo el líder y el superadministrador, que ya salían de `UsuarioHcPolicy::desdeEdicion` sin cambios. La lista carga `estadiasValidas` con `with()` para no hacer una consulta por fila. Pruebas en `UsuarioHcEstadiasAccesoTest`; las de `UsuarioHcPolicyTest` siguen igual) |
| UHC-20 | Lista: «componente o estado» (estadía activa o «Inactivo») y filtro de estado (Todos, Activos, Inactivos) | CA-23 | Frontend | José (días de DOC-27) | 0,5 | DOC-27, UHC-06 | — | **Hecha 2026-12-07.** Ver la fila UHC-20 de `ingresos-y-egresos-hc/tasks.md`. Columna «Componente o estado», filtro «Estado» y el filtro «Componente» ahora por donde está activa (§8). Pruebas en `UsuariosHcComponenteOEstadoTest` y `UsuariosHcComponenteOEstadoCasosTest` |
| UHC-21 | Aviso por la campana al marcar «Fallecida» con estadía activa, a la Coordinación de ese componente y al líder (ACC-10, hecha); tipo nuevo en la campana; no egresa | CA-26 | Backend | Edwar (dentro de DOC-27) | 0,25 | DOC-27, UHC-12 | PA-16 | Hecha (2026-11-30; `Notifications\FallecidaConEstadiaActiva`, a la Coordinación del componente de la estadía y a Administración, canal `database`, `url` relativa a la lista (la ficha no tiene ruta); pestaña «Usuarios HC» en la campana. Se dispara en `FichasUsuariosHc::corregir()` (el formulario), no en `cambiarEstadoVital()`, así el egreso por fallecimiento de DOC-27 no avisa y no egresa. Pruebas en `UsuarioHcEstadiasAccesoTest`) |
| UHC-22 | Acción «Registrar ingreso» en la lista, solo para quien puede y para personas vivas sin estadía activa | CA-27 | Frontend | José (días de DOC-27) | 0,25 | DOC-27, UHC-06 | — | **Hecha 2026-12-02.** Acción de fila «Registrar ingreso» en `Livewire\UsuariosHc\Listado` (enlace con `tableAction`, `tableActionArguments[usuario_hc]` y `actionComponent=estadias`; `aria-label` con el nombre), autorizada por módulo `ingresos_egresos` + `create` de `Estadia` (calculado una vez por petición) y visible solo para vivas sin activa en ningún componente (con `estadiasValidas` ya cargadas: sin consultas nuevas). En `Estadias.php`, `personaDeLaDireccion()`: solo dígitos (MySQL convertiría «1abc» en 1), si la persona no puede ingresar el campo queda vacío con el aviso «Elige la persona», y limpia los parámetros de la dirección (Filament no lo hace: recargar volvía a abrir la ventana y dejaba el ID a la vista). Pruebas en `UsuariosHcRegistrarIngresoTest` y `UsuariosHcRegistrarIngresoCasosTest` |

**1,5 días-persona más**, contados dentro de DOC-27, que es la que las habilita.

## v1.3: causa de fallecimiento

Spec v1.3 (§5.1, PA-31 a PA-36, CA-39 a CA-47): decisiones de José del 2026-12-02, **pendientes de
ratificación de Edwar en el PR a `develop`**. Plan: [«v1.3: causa de fallecimiento»](plan.md#v13-causa-de-fallecimiento-uhc-23-uhc-24)
(D13 a D18). Dos tareas, en orden, cada una con la suite completa pasando. Pruebas nuevas en
`tests/Feature/UsuariosHc/UsuariosHcCausaFallecimientoTest.php` (UHC-23) y
`UsuariosHcCausaFallecimientoPantallaTest.php` (UHC-24).

| Tarea | Qué | CA | Tipo | Quién | Est. | Depende | PA | Estado |
|---|---|---|---|---|---|---|---|---|
| UHC-23 | **Causa de fallecimiento, servidor.** Migración nueva `2026_12_02_000001_causa_de_fallecimiento`: `usuario_hc_caracterizaciones.causa_fallecimiento`, `string(500)` nula, sin carga de datos (D13); docblock de `CaracterizacionUsuarioHc`. En `FichasUsuariosHc` (D14, D15): `IDENTIFICACION` con «Causa de fallecimiento»; `CAUSA_MAXIMO = 500`; recorte en `nuevosValores()` (vacía con «Viva»; si no llega, no cambia); la vigente leída fresca en `comparar()`; la regla de PA-31 entre `exigirEstado()` y `exigirMotivo()`, con los mensajes de la spec; `escribirCausa()` (crea la caracterización si falta; la causa sale de `$nuevos` antes del `forceFill()` de la ficha); `cambiarEstadoVital()` la quita con «Viva» y no la toca con «Fallecida», **con la misma firma** (no se toca `RegistroEstadias`). `GuardarUsuarioHcRequest`: `causa_fallecimiento` `nullable\|string` al corregir. Arreglar las pruebas que se rompen (plan, «Pruebas que se rompen»: dos son de Edwar, en `UsuarioHcEstadiasAccesoTest`). `DemoUsuariosHcSeeder`: dos fichas nuevas «Fallecidas», con causa y sin ella (D18). Pruebas de CA-39 a CA-44 por el servicio y por la ruta `PUT`; las de CA-44, también por `RegistroEstadias` (egreso y corrección del egreso) | CA-39 (servidor), CA-40, CA-41, CA-42, CA-43, CA-44 (salvo reabrir y anular), CA-46 (ningún registro con el texto) | Backend | José | 0,75 | UHC-12, UHC-21, IYE-04, IYE-09 servidor (hechas) | PA-31, PA-32, PA-33, PA-35, PA-36 | **Hecha 2026-12-02** (por ratificar por Edwar). Migración, `FichasUsuariosHc` (regla de PA-31 en `exigirCausa`; saltos de línea CRLF guardados y contados como uno; `cambiarEstadoVital` con «viva» la borra con historial), `GuardarUsuarioHcRequest` (`max:5000` como primera barrera; el tope de 500 lo cuenta el servicio), seeder demo (Gloria Patiño con causa, Hernando Quintero sin causa). Pruebas en `UsuariosHcCausaFallecimientoTest` y casos de borde del QA en `UsuariosHcCausaFallecimientoCasosTest`. CA-44 completa al juntarse con IYE-10: reabrir y anular con «Sí, está viva» pasan por `cambiarEstadoVital` y quitan la causa (`test_doc26_ca44_reabrir_o_anular_con_la_persona_viva_quita_la_causa`) |
| UHC-24 | **Causa de fallecimiento, pantallas y documentación.** `editar.blade.php`: el `textarea` dentro del `div data-fecha-fallecimiento` sin cambiar sus atributos, con `@can('verCaracterizacion', $ficha)`, `maxlength` de `CAUSA_MAXIMO`, ayuda «Si no se conoce, escribe “No se conoce”» y error accesible; sin `disabled` ni `required`; **sin JS nuevo ni `npm run build`** (D16). `ver.blade.php`: «Causa de fallecimiento» en la tarjeta «Atención», después de «Estado vital», solo con `verCaracterizacion` y «Fallecida»; «No informada» si está vacía; a lo ancho de la tarjeta y con sus saltos de línea. En claro y oscuro, en celular. Documentación del plan («Documentación (UHC-24)»): RN-55 y RN-56 en `domain.md` en el mismo PR, glosario, `CHANGELOG.md`, estados en `spec.md`, aquí y en `documentacion/README.md` | CA-39 (pantalla), CA-45, CA-46 (ver no deja registro), CA-47 | Frontend (+ docs) | José | 0,5 | UHC-23; IYE-08 (ver estadía, para CA-45) | PA-34, PA-35, PA-36 | **Hecha 2026-12-02** (por ratificar por Edwar). `editar.blade.php` (campo con `@can`, placeholder «No informada» en una fallecida sin causa; la ayuda del motivo advierte no escribir ahí la causa ni otros datos de salud, porque el motivo va a la auditoría), `ver.blade.php` (tarjeta «Atención»), `UsuarioHcController` (carga la caracterización solo con permiso), historial con `break-words` y saltos de línea, RN-55/RN-56, glosario y CHANGELOG. Manual: con UHC-18. Pruebas en `UsuariosHcCausaFallecimientoPantallaTest` |

**1,25 días-persona** (José). Caben antes del 15/12 sin mover nada: UHC-14, UHC-16 y UHC-18 se
adelantaron (hechas el 30/11 y el 1/12).

```
UHC-12, UHC-21, IYE-04, IYE-09 servidor (hechas) ─ UHC-23 ─ UHC-24
IYE-10 (Edwar, pendiente) ─ completa CA-44 con reabrir y anular
```

**Para Edwar, en IYE-10 (reabrir y anular):** «¿La persona está viva? → Sí» tiene que pasar por
`FichasUsuariosHc::cambiarEstadoVital($persona, UsuarioHc::VIVA, null, $motivo)`, como ya dice el
plan de DOC-27; así la causa se quita sola, con su fila de historial. La prueba de CA-17 de DOC-27
para reabrir y anular agrega una persona con causa y comprueba que queda vacía y en el historial: con
eso CA-44 queda completa.

**Archivos compartidos con Edwar:** `app/Services/FichasUsuariosHc.php` (UHC-21 es suyo; la firma de
`cambiarEstadoVital` no cambia), `resources/views/usuarios-hc/ver.blade.php` (UHC-11) y
`tests/Feature/UsuariosHc/UsuarioHcEstadiasAccesoTest.php` (dos líneas: la causa en las dos llamadas
a `corregir()`). **No se tocan** `RegistroEstadias.php`, `Estadias.php` ni las pruebas de DOC-27: las
de CA-44 van en el archivo nuevo de UHC-23 y solo llaman a `RegistroEstadias`.

### Criterios y pruebas (v1.3)

| CA | Tarea | Prueba |
|---|---|---|
| CA-39 | UHC-23, UHC-24 | `test_doc26_ca39_pasar_a_fallecida_exige_la_causa_y_con_ella_se_guarda` (vacía, solo espacios y espacio duro se rechazan con el mensaje; «No se conoce» se guarda) · pantalla: `test_doc26_ca39_el_campo_va_con_la_fecha_y_con_viva_queda_oculto` |
| CA-40 | UHC-23 | `test_doc26_ca40_hasta_500_caracteres_recortada_y_no_sirve_para_buscar` (500 sí, 501 no; «  Paro cardíaco  » queda «Paro cardíaco»; `UsuarioHc::buscar('cardiaco')` no la trae) |
| CA-41 | UHC-23 | `test_doc26_ca41_fallecida_sin_causa_se_corrige_sin_escribirla` (fecha, nombre y foto; la causa sola, con motivo) · `test_doc26_ca41_la_causa_escrita_no_se_vacia_y_se_cambia_con_motivo` (sin motivo no se guarda) |
| CA-42 | UHC-23 | `test_doc26_ca42_historial_con_la_causa_y_auditoria_solo_con_el_nombre_del_campo` (abre también la pantalla de Auditoría) |
| CA-43 | UHC-23 | `test_doc26_ca43_volver_a_viva_quita_causa_y_fecha_y_no_vuelve_sola` (con un texto que llega con «Viva») |
| CA-44 | UHC-23, IYE-10 | `test_doc26_ca44_reabrir_o_anular_con_la_persona_viva_quita_la_causa` · `test_doc26_ca44_el_egreso_por_fallecimiento_no_pide_ni_cambia_la_causa` (egreso; corregir a Fallecimiento y su fecha) · `test_doc26_ca44_volver_a_viva_desde_ingresos_y_egresos_quita_la_causa_con_historial` (`corregirEgreso` con `persona_viva = true`, y `cambiarEstadoVital(viva)` directo, que es el camino de IYE-10) |
| CA-45 | UHC-24 | `test_doc26_ca45_la_ficha_y_corregir_muestran_la_causa_solo_con_el_permiso` (Edición y Coordinación del componente que la conoce, líder y superadministrador sí; Lectura y otro componente: la ficha sin la causa ni la etiqueta) · `test_doc26_ca45_lista_busqueda_coincidencias_e_ingresos_no_contienen_la_causa` · `test_doc26_ca45_repetido_y_campana_no_contienen_la_causa` · casos en `UsuariosHcCausaFallecimientoCasosTest` (historial, estadía egresada y anulada, otra dependencia, aviso de coincidencias, escape) |
| CA-46 | UHC-23, UHC-24 | `test_doc26_ca46_ningun_registro_de_la_auditoria_contiene_la_causa` (UHC-23) · `test_doc26_ca46_abrir_la_ficha_y_corregir_no_deja_registro_en_la_auditoria` (UHC-24) · `test_doc26_ca46_el_formulario_advierte_no_escribir_la_causa_en_el_motivo` (el motivo es texto libre: se advierte, no se filtra) |
| CA-47 | UHC-24 | `test_doc26_ca47_una_fallecida_de_antes_muestra_no_informada_y_se_corrige` |

## Criterios y pruebas

Cada criterio de la v1.0 con su tarea y su prueba. Donde hay varias tareas, la primera es la
dueña de la prueba principal y las demás agregan casos.

| CA | Tarea | Prueba |
|---|---|---|
| CA-01 | UHC-01, UHC-06, UHC-09 | `test_doc26_ca01_basica_y_estabilizacion_llegan_con_cualquier_rol_y_calle_recibe_rechazo` (además, `ModulosPorComponenteTest` recorre cada ruta `GET`) · `test_doc26_ca01_el_menu_muestra_usuarios_hc_segun_el_componente` · `test_doc26_ca01_un_usuario_de_calle_no_abre_la_foto` |
| CA-02 | UHC-06 | `test_doc26_ca02_la_lista_incluye_fichas_del_otro_componente_y_nunca_de_otra_dependencia` |
| CA-03 | UHC-05 (+ MySQL) | `test_doc26_ca03_busca_por_palabras_documento_y_ficha_normalizados` |
| CA-04 | UHC-05, UHC-12 | `test_doc26_ca04_un_dato_anterior_lleva_a_la_ficha_vigente` · `test_doc26_ca04_corregir_el_nombre_deja_buscable_el_anterior` |
| CA-05 | UHC-07 | `test_doc26_ca05_se_crea_sin_documento_con_nombre_provisional` |
| CA-06 | UHC-07 | `test_doc26_ca06_no_se_repite_documento_ni_ficha_en_la_dependencia` |
| CA-07 | UHC-07, UHC-08 | `test_doc26_ca07_nombre_parecido_avisa_con_solo_identificacion_y_deja_crear`; pantalla: `test_doc26_ca07_aviso_con_documento_repetido_dice_que_no_se_puede_crear`, `…_ficha_repetida_…`, `…_mismo_numero_con_otro_tipo_avisa_y_deja_crear` |
| CA-08 | UHC-07 | `test_doc26_ca08_documento_con_letras_y_ceros_se_guarda_tal_cual` |
| CA-09 | UHC-14 | `test_doc26_ca09_se_guarda_con_todo_vacio_y_con_solo_algunos_campos` |
| CA-10 | UHC-14 | `test_doc26_ca10_no_consume_y_ninguna_no_se_guardan_con_otras` · pantalla: `test_doc26_ca10_las_excluyentes_se_rechazan_con_el_mensaje_en_el_campo` |
| CA-11 | UHC-14 | `test_doc26_ca11_el_tiempo_en_calle_se_guarda_por_separado_sin_convertir` |
| CA-12 | UHC-02, UHC-14, UHC-11 | `test_doc26_ca12_edad_en_anios_cumplidos_o_sin_informacion` · `test_doc26_ca12_la_edad_se_calcula_y_una_fecha_futura_se_rechaza` (UHC-14) |
| CA-13 | UHC-04, UHC-12, UHC-14 | `test_doc26_ca13_solo_el_componente_de_registro_el_lider_y_el_superadministrador_editan` · `test_doc26_ca13_otro_componente_y_lectura_rechazados_al_abrir_y_al_guardar` (UHC-12) · UHC-14: `test_doc26_ca13_solo_quien_edita_su_componente_guarda_y_abre`, `test_doc26_ca13_sin_permiso_de_editar_el_formulario_sale_deshabilitado_y_no_guarda` |
| CA-14 | UHC-12, UHC-13, UHC-11, UHC-14 | `test_doc26_ca14_cada_correccion_deja_historial_y_sin_motivo_no_se_guarda`; pantalla: `test_doc26_ca14_la_pantalla_trae_los_valores_actuales_y_el_motivo_obligatorio`; caracterización: `test_doc26_ca14_ca37_llenar_un_vacio_no_pide_motivo_pero_cambiar_o_quitar_si` |
| CA-15 | UHC-12, UHC-13, UHC-14 | `test_doc26_ca15_el_segundo_guardado_se_rechaza_con_aviso`; pantalla: `test_doc26_ca15_con_revision_vieja_se_ve_el_aviso_y_se_conserva_la_revision_enviada`; caracterización: `test_doc26_ca15_una_revision_vieja_se_rechaza_sin_guardar_nada`, `test_doc26_ca15_con_revision_vieja_sale_el_aviso_con_el_enlace_y_no_se_guarda` |
| CA-16 | UHC-04, UHC-11 | `test_doc26_ca16_otro_componente_y_lectura_no_ven_caracterizacion_ni_historial` |
| CA-17 | UHC-11, UHC-09, UHC-06 | `test_doc26_ca17_abrir_caracterizacion_e_historial_queda_auditado_cada_vez` · `test_doc26_ca17_ver_la_foto_la_sirve_sin_cache_y_la_audita_cada_vez` · `test_doc26_ca17_sin_sesion_no_se_abre_y_lectura_si` · `test_doc26_ca17_la_lista_no_muestra_fotos` |
| CA-18 | UHC-03, UHC-12, UHC-14 | `test_doc26_ca18_ca33_una_opcion_retirada_que_la_ficha_tiene_se_acepta_con_su_texto` (UHC-14) · `test_doc26_ca18_tipo_de_documento_retirado_se_conserva_al_corregir` |
| CA-19 | UHC-12 | `test_doc26_ca19_fallecida_sin_estadias_pide_motivo_y_no_avisa` |
| CA-20 | UHC-07, UHC-12 | `test_doc26_ca20_la_ficha_guarda_el_componente_de_registro_y_editar_no_lo_cambia` (UHC-07 dejó `test_doc26_ca20_la_ficha_guarda_el_componente_de_registro`; UHC-12 la completa con «editar no lo cambia») |
| CA-21 | UHC-06, UHC-07 | `test_doc26_ca21_lista_coincidencias_y_mensajes_solo_muestran_identificacion` |
| CA-22 | UHC-09, UHC-10 | `test_doc26_ca22_acepta_…` · `…_rechaza_otros_formatos_…` · `…_rechaza_mas_de_4096_px_de_lado` · `…_cambiar_la_foto_conserva_la_anterior_…` (UsuariosHcFotosTest) y los casos del QA en UsuariosHcFotosCasosTest · `test_doc26_ca22_el_campo_de_foto_va_sin_sello` (solo HTML) |
| CA-23 a CA-27 | UHC-19 a UHC-22 | Con DOC-27 |
| CA-28 | UHC-07 (+ MySQL en UHC-17) | `test_doc26_ca28_documento_solo_letras_y_numeros_ascii_de_1_a_20` |
| CA-29 | UHC-07 (+ MySQL en UHC-17) | `test_doc26_ca29_ficha_igual_sin_mayusculas_espacios_ni_guion` («a12» = « A12 »; «f-120», «F-120» y «F120» chocan; buscar «F120» encuentra «F-120»; se muestra «F-120»; «---», «F.120» y tildes se rechazan; también en MySQL, UHC-17) |
| CA-30 | UHC-12, UHC-14 | `test_doc26_ca30_la_auditoria_lleva_campos_y_motivo_sin_valores` (abre también la pantalla de Auditoría) · UHC-14: `test_doc26_ca30_la_auditoria_trae_las_etiquetas_y_el_motivo_sin_valores` |
| CA-31 | UHC-04, UHC-07, UHC-09, UHC-11, UHC-12, UHC-14 | `test_doc26_ca31_la_policy_niega_todo_sobre_una_ficha_de_otra_dependencia` · `test_doc26_ca31_ficha_de_otra_dependencia_da_no_encontrado` (cada tarea agrega sus rutas; llega con las rutas que abren una ficha, UHC-11 y UHC-12) · `test_doc26_ca31_crear_y_el_aviso_no_tocan_fichas_de_otra_dependencia` (UHC-07) · UHC-14: `test_doc26_ca31_ficha_de_otra_dependencia_da_no_encontrado_en_la_ruta`, `test_doc26_ca31_ficha_de_otra_dependencia_no_se_guarda_ni_por_servicio_ni_por_livewire` |
| CA-32 | UHC-09 | `test_doc26_ca32_la_foto_se_guarda_sin_exif_ni_coordenadas_aunque_no_pase_por_el_navegador` · `test_doc26_ca32_jpeg_con_codigo_al_final_se_guarda_sin_el` |
| CA-33 | UHC-14 | `test_doc26_ca33_un_codigo_de_catalogo_renombrado_o_deshabilitado_conserva_su_texto` · pantalla: `test_doc26_ca33_un_codigo_deshabilitado_sale_con_su_texto_guardado` |
| CA-34 | UHC-14 | `test_doc26_ca34_en_las_de_varias_opciones_hay_una_fila_por_opcion_que_sale_o_entra` |
| CA-35 | UHC-01 | `test_doc26_ca35_el_modulo_aparece_solo_cuando_el_superadministrador_lo_enciende` |
| CA-36 | UHC-15 (después del 15/12) | `test_doc26_ca36_el_comando_carga_una_vez_comprueba_y_deja_su_linea_en_el_log` (`CatalogosHcTest`) |
| CA-37 | UHC-14, UHC-12 | `test_doc26_ca14_ca37_llenar_un_vacio_no_pide_motivo_pero_cambiar_o_quitar_si` · pantalla: `test_doc26_ca14_ca37_llenar_vacio_no_pide_motivo_y_cambiar_uno_informado_si` · en UHC-12, la identificación siempre pide motivo: `test_doc26_ca37_corregir_la_identificacion_siempre_pide_motivo` |
| CA-39 a CA-47 | UHC-23, UHC-24 | En [«v1.3: causa de fallecimiento»](#v13-causa-de-fallecimiento), «Criterios y pruebas (v1.3)» |

## Solo Edwar

| Qué | Para qué | Cuándo |
|---|---|---|
| ~~Aprobar la spec y responder P-17~~ | Hecho: spec v1.0 aprobada y P-17 resuelta (2026-11-24) | — |
| Confirmar P-19 (dos días antes del 1/12) | Si son menos, UHC-04 pasa a José | 25/11 |
| Bajar el Excel de SISPRO con un correo institucional y guardarlo **fuera** del repositorio | UHC-15 (sigue pendiente ver su formato real) | Cuando pueda; no bloquea el resto |
| Correr `php artisan catalogos-hc:cargar cie10 <archivo>` y `… paises <archivo>` en cada servidor, y anotar la carga en `CHANGELOG.md` | Diagnósticos y nacionalidad (después del 15/12) | Al desplegar UHC-15 |
| Encender Usuarios HC en Básica y Estabilización desde «Componentes y nodos» | Servidor de pruebas (después del 30/11) y producción (con DOC-27) | Al desplegar |
| Fusionar a `develop` el 30/11 y desplegar; producción junto con DOC-27 (PA-14) | DOC-27 arranca sobre esto | 30/11 |

## Orden y paralelo

```
(spec v1.0 aprobada, 24/11)
UHC-02 ─┬─ UHC-04 (Edwar) ─┐
        ├─ UHC-05 ─────────┼─ UHC-06
        └─ UHC-03 ─────────┴─ UHC-07 ─┬─ UHC-08 ─ UHC-13
UHC-01 (Edwar)                        ├─ UHC-12 ─┬─ UHC-13
UHC-10 (sin dependencias)             │          ├─ UHC-14 ─ UHC-16
UHC-04 ─ UHC-11                       │          └─ UHC-09 (con UHC-10)
UHC-02 + archivo de SISPRO ─ UHC-15 (después del 15/12)
UHC-14 ─ UHC-18 (sin manual) · todo ─ UHC-17 (Edwar)
DOC-27 ─ UHC-19, UHC-20, UHC-21, UHC-22
UHC-12, UHC-21, DOC-27 (egreso) ─ UHC-23 ─ UHC-24   (v1.3, por ratificar)
```

## Calendario

Días hábiles del 25/11 al 15/12: 25, 26, 27 y 30/11; 1, 2, 3, 4, 7, 9, 10, 11, 14 y 15/12 (el
8/12 es festivo) = **14 días**. José: 14 − ACC-15 (0,5) − DOC-27 (7, 9 y 10/12) = **10,5 días**
para DOC-26. Edwar: **2 días** antes del 1/12 (P-19), después en DOC-27.

| Fecha | José | Edwar |
|---|---|---|
| 25/11 | UHC-02 (1) | Aprueba la spec; UHC-01 (0,5) |
| 26/11 | UHC-02 (0,25: esquema y modelo a `develop` a mediodía), UHC-05 (0,75) | UHC-04 (desde la tarde) |
| 27/11 | UHC-05 (0,25: su corrida en MySQL), UHC-03 (0,5), UHC-10 (0,25) | UHC-04 |
| **30/11** | UHC-10 (0,25), UHC-07 (0,75) | **Fusiona a `develop`: UHC-01 a UHC-05 y UHC-10.** DOC-27 parte de ahí |
| 1/12 | UHC-07 (0,25), UHC-06 (0,75) | DOC-27 |
| 2/12 | UHC-12 (1) | DOC-27 |
| 3/12 | UHC-12 (0,25), UHC-08 (0,75) | DOC-27 |
| 4/12 | ACC-15 (0,5), UHC-09 (0,5) | DOC-27 |
| 7, 9 y 10/12 | DOC-27 (puede tomar UHC-20 y UHC-22) | DOC-27 (UHC-19, UHC-21) |
| 11/12 | UHC-09 (0,5), UHC-13 (0,5) | UHC-11 (0,5, movida desde el 3/12 para el punto de control de DOC-27); DOC-27 |
| 14/12 | UHC-14 (1) | DOC-27 |
| 15/12 | UHC-14 (1) | DOC-27; UHC-17 (0,75, verificación de DOC-26 con la de DOC-27) |
| 16/12, mañana | UHC-18 sin el manual (0,25) | Cierra UHC-17 si UHC-14 termina al final del 15/12 |

**Lo que sale el 30/11:** el módulo (encendible desde «Componentes y nodos»), el esquema completo
de DOC-26, las listas cortas, la Policy con sus pruebas, la búsqueda probada en SQLite y MySQL y
el campo de foto sin sello. Todavía no se crea ni se ve una ficha desde la pantalla: DOC-27
trabaja con la fábrica de fichas.

**Lo que no cabía:** José tiene 10,5 días y su parte sumaba 13,25. Faltaban **2,75 días**. Sin
recortes, DOC-26 completa (sin el catálogo, que depende del archivo) terminaba hacia el **18/12**.

**Recortes propuestos**, en este orden (los decidió Edwar, abajo). Los controles (rechazos,
auditoría, historial) no se recortan:

1. **Catálogos (UHC-15, −0,75).** PA-06 ya lo permite: los diagnósticos y la nacionalidad salen
   después, y el archivo ni siquiera está.
2. **Datos de demostración (UHC-16, −0,25).** Se crean fichas a mano en el servidor de pruebas.
3. **Fotos (UHC-09, −1).** La ficha sale sin foto; UHC-10 ya queda hecho. Es lo único recortado
   que la spec pone en lo que entrega DOC-26 sola (§8): Edwar decide.
4. **La corrida de UHC-17 contra MySQL la hace Edwar** junto con la verificación de DOC-27
   (−0,5 para José).
5. **El manual de usuario de UHC-18 después del 15/12**, antes de producción (−0,25).

**Decisión de Edwar (2026-11-24):** se aceptan los recortes **1, 2 y 5** (después del 15/12);
**las fotos (3) se quedan** y se entregan el 11/12. Edwar toma además **UHC-11 (0,5) y toda la
verificación UHC-17 (0,75)**, que cubre el recorte 4 y algo más.

**La cuenta, con UHC-09 dentro:**

| José | Días |
|---|---|
| Parte original | 13,25 |
| − UHC-15 (catálogos), UHC-16 (demostración), manual de UHC-18 | − 1,25 |
| − UHC-11 y UHC-17, a Edwar | − 1,25 |
| **Trabajo hasta el cierre** (UHC-02, 03, 05 a 10, 12 a 14 y UHC-18 sin manual; UHC-09 incluida, 1 día) | **10,75** |
| Disponible (14 − ACC-15 0,5 − DOC-27 3) | 10,5 |
| **Falta** | **0,25** |

Edwar: UHC-01 (0,5) + UHC-04 (1) + UHC-11 (0,5) + UHC-17 (0,75) = **2,75**.

Cierre el **15/12 o el 16/12 en la mañana, sin holgura**: cualquier imprevisto (un día de José
en otra cosa) lo lleva al 16 o 17/12. Como DOC-26 sale a producción con DOC-27 y la producción
espera además PA-09 y PA-18, unos días de más en DOC-26 no la retrasan si DOC-27 tampoco está
lista.
## Pendiente para salir a producción

- Respuestas a P-15, P-18 y P-19 del plan (tienen respuesta por defecto).
- PA-09 y PA-18 (jurídica): bloquean producción.
- El archivo de SISPRO y el comando corrido en producción, si los diagnósticos y la nacionalidad
  salen con esta versión.
- DOC-27 (PA-14).
- Encender el módulo en producción desde «Componentes y nodos» (Edwar).
- `CHANGELOG.md` con la sección de la versión.

## Candidatos

En el plan, «Candidatos»: recarga de los catálogos con el tope del 95 %, CIE-11, aviso por edad
o sexo del CIE-10, solo el capítulo F en psiquiatría, fotos en la lista, fotos anteriores,
orientación de las fotos en el servidor, búsqueda fonética.

De UHC-18: renombrar `test_doc26_ca16_otro_componente_y_lectura_no_ven_caracterizacion_ni_historial` (`UsuarioHcPolicyTest`), que hoy solo prueba la caracterización, cuando UHC-11 agregue el historial.

## Verificación en PostgreSQL 18 (COR-06 de DOC-39, 2026-12-28)

Informe de `qa` sobre el árbol de `feature/doc39-entregas-2-y-5` (`3d8e891` más cambios sin commit), en
una base local de usar y tirar (`documenta_cor06`, ya borrada). Sin datos reales. Comprobaciones comunes:
las 69 migraciones suben de cero, se revierten todas y vuelven a subir sin errores; los cuatro seeders de
demostración corren en PostgreSQL; las pantallas por GET como superadministrador dan 200 (solo se miró el
código de respuesta). **No es una verificación contra MySQL.** El estado de las tareas no cambia. Resumen en
la fila COR-06 de [tasks-entregas-2-y-5.md](../migracion-postgresql/tasks-entregas-2-y-5.md).

**Lo que pide UHC-17, en PostgreSQL:**

- `php artisan test --filter=UsuariosHc`: 350 de 350. Incluye la búsqueda (CA-03), los índices únicos y el
  choque de «F-120» con «F120» (CA-28, CA-29), la lista, las respuestas y el historial.
- Migraciones de ida y vuelta, y GET de lista, nueva, ficha, editar, caracterización e historial.

**Queda manual (Edwar):** recorrido en navegador y celular con cada rol en Básica, Estabilización y Calle;
la cámara sin sello ni pedido de ubicación; encender el módulo en el servidor de pruebas; `memory_limit` de
producción.
