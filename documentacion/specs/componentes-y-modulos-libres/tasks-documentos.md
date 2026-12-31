# Tareas: Documentos por componente, entrega 3+4 (DOC-37)

> **Estado: Aprobado (Edwar, 2026-12-17).** Plan: [plan-documentos.md](plan-documentos.md). Spec v0.8.
> El llenado en Producción (CLI-34) es de noche, después de las 11 p. m.

Prefijo `CLI`, después de CLI-18 ([tasks.md](tasks.md)). Pruebas en
`tests/Feature/DocumentosPorComponente/`, con nombres `test_doc37_caNN_…`. Ninguna toca `spec.md`,
`plan.md` ni `tasks.md`.

**Dónde se trabaja:** rama `feature/doc37-documentos`, en un worktree aparte, para no correr dos suites en
la misma carpeta. Se junta con `eduDev` el viernes. La base `documenta_pruebas_mysql` es una sola: las
corridas contra MySQL van de a una.

**Cada tarea** termina con su prueba, la suite completa y la revisión de `qa` antes del commit.

## Tareas

| Tarea | Qué | CA | Quién | Espera a | Estado |
|---|---|---|---|---|---|
| CLI-19 | **Base: migración, filtro y modelos.** `2026_12_17_000001_componente_en_documentos` (D2: cinco columnas opcionales, `restrictOnDelete`, índice de grupos, reversa que se niega si otro componente ya usó Documentos; con datos, la prueba usa `DatabaseMigrations`). Trait `PerteneceAComponente` y la opción «con pendientes» de `ComponenteScope` (D3). `Carpeta::deModulo()` y `Documento::pertenenciaObligatoria()`. Fábricas con componente por defecto; `DatabaseSeeder` crea Calle antes que las carpetas. Pruebas: subir y bajar; con todo vacío, Documentos se ve como hoy | CA-24, CA-26 | Backend | Aprobación | Pendiente |
| CLI-20 | **Aislamiento en Documentos.** Una prueba por cada ruta de `documentos` y `carpetas` con algo de otro componente: «No encontrado», también a Coordinación. Crear, copiar, mover y lote hacia una carpeta ajena, a mano. Copiar en la raíz conserva el componente. Ajustar lo que falle | CA-07, CA-08, CA-09, CA-11 | Backend | CLI-19 | Pendiente |
| CLI-21 | **Enlaces, recepciones, auditoría nueva y avisos (D4).** `componente_dueno_id` al crear; `Auditor` lo usa; `enlace:crear --componente=`; avisos solo a quien es del componente. Pruebas: un enlace anterior sin dueño y otro con dueño reciben con la misma dirección y el mismo formulario; recibe con Documentos apagado (PA-05) | CA-12, CA-17 (lo nuevo) | Backend | CLI-19 | Pendiente |
| CLI-22 | **Módulos, parte 1.** `Carpeta::deModulo()` en `Marcador`, `CasoDerivacionController` y `CasoCctv::carpetaPara` (con el grupo del componente). Una prueba por punto con un componente que **no** es Calle, y otra en la ventana: no duplica «Turnos · Calle» | CA-13, CA-10 (CCTV) | Backend | CLI-19 | Pendiente |
| CLI-23 | **Módulos, parte 2** (archivos que también toca la entrega 1). Lo mismo en `Derivacion::carpetaPara`, `Publico\DerivacionController`, `Publico\SupervisionController` y `CargaMasivaCasosController`. Prueba de las filas 4 a 11 del inventario con un componente distinto de Calle | CA-13 | Backend | CLI-22, **CLI-11, CLI-12, CLI-14** | Pendiente |
| CLI-24 | **Grupos de custodia (D5).** Pantalla, validación y selector solo con grupos y personas del componente; `sincronizarCustodiaCctv` usa el grupo del componente del usuario y lo saca de los demás al cambiarlo. Pruebas: mismo nombre en dos componentes; un responsable no ve las imágenes de otro | CA-10, CA-27 | Backend | CLI-19 | Pendiente |
| CLI-25 | **Comando de llenado.** `documentos:asignar-componente`, con todo lo del plan: revisión que deshace, transacción, mantenimiento obligatorio, lista de PA-06, los cuatro motivos para detenerse, salida sin nombres y auditoría (`AccionAuditoria::DocumentosAsignados`). Una prueba por regla y por motivo, la segunda corrida en cero y un fallo a la mitad que no deja nada | CA-14, CA-15, CA-25, CA-27 | Backend | CLI-19 | Pendiente |
| CLI-26 | **Auditoría vieja.** `AuditoriaController` muestra lo que no tiene componente solo mientras el dato no es obligatorio. Prueba: Coordinación de Calle ve lo mismo antes y después de llenar. La de «otro componente con Documentos no ve nada viejo» necesita el dato obligatorio y va en CLI-29 | CA-17 | Backend | CLI-25 | Pendiente |
| CLI-27 | **Fotos desde su módulo (D6).** Rutas de foto de marcación y de supervisión en `EvidenciaFichaController`, con permiso y auditoría; vistas de marcaciones, supervisión, persona y ficha de Derivaciones; «Abrir en el repositorio» solo con Documentos. La ficha de Derivaciones se deja para el final: espera a la entrega 1 | CA-13 | Frontend | CLI-22; **CLI-15** (solo `derivaciones/show`) | Pendiente |
| CLI-28 | **Puerta y carpetas iniciales.** En `Componentes.php`, RN-51 se exige solo mientras el dato no es obligatorio; al encender Documentos, las cuatro carpetas de `config/repositorio.php` (D8), con auditoría. Pruebas con la puerta cerrada: ningún rol lo enciende en un segundo componente | CA-06 (puerta cerrada), CA-22 | Backend | CLI-19, **CLI-10** | Pendiente |
| CLI-29 | **Migración «obligatorio», en su propia rama** `feature/doc37-obligatorio`, que sale de la anterior. `2026_12_22_000001_componente_obligatorio_en_documentos`: se niega si hay vacíos, `documentos` de última, con reversa. Aquí van las pruebas con la puerta abierta (encender en dos, carpetas iniciales, apagar y encender otra vez, y la auditoría vieja de CLI-26). **Suite completa con el dato obligatorio.** No se junta con `eduDev` | CA-06, CA-17, CA-22, CA-26 | Backend | CLI-28, CLI-30 | Pendiente |
| CLI-30 | **Juntar con la entrega 1.** Traer `eduDev` terminada a la rama, resolver, agregar las tablas nuevas a `registrosPropios()` y excluir `carpetas` (D9). Suite completa. Edwar o la sesión principal hace la fusión | CA-30 (sigue cumpliéndose) | Backend | CLI-20 a CLI-28, **CLI-09** | Pendiente |
| CLI-31 | **Documentación.** `domain.md` (RN-01, RN-08, RN-09, RN-12, RN-51, RN-73), manual, `CHANGELOG.md` (dos secciones, una por despliegue), `docs/INICIO.md` y el estado de DOC-37 en `documentacion/README.md` | Todas (texto) | Frontend (docs) | CLI-30, **CLI-16** | Pendiente |
| CLI-32 | **QA de conjunto.** Recibe la spec y los archivos cambiados, no este informe. Intenta ver, tocar y deducir algo de otro componente por cada ruta, rol y aviso; repite todo en los tres momentos: sin llenar, llenado y obligatorio | CA-06 a CA-17, CA-22, CA-24 a CA-27 | QA | CLI-29, CLI-30 | Pendiente |
| CLI-33 | **MySQL 8.4 y ensayo.** Suite completa en MySQL, migraciones de ida y vuelta, y el ensayo del plan con la copia de Producción: conteos, huella, recorrido, pasa o no pasa, y **borrado de la copia** | CA-14, CA-16, CA-25, CA-26 | Edwar y QA | CLI-32, lista de PA-06 | Pendiente |
| CLI-34 | **Pruebas completo y despliegue 1 en Producción.** Copia de seguridad comprobada, fusión, revisión, mantenimiento, llenado, conteos y recorrido | CA-12, CA-14, CA-16 | Edwar | CLI-33 pasa | Pendiente |
| CLI-35 | **Despliegue 2 en Producción.** Revisión en cero, fusión de `feature/doc37-obligatorio` y primer componente nuevo con Documentos | CA-06, CA-07, CA-22 | Edwar | CLI-34 y la comprobación | Pendiente |

## Archivos de cada tarea y choques con la entrega 1

«Paralelo: sí» significa que ningún archivo coincide con los de CLI-03 a CLI-17. Las pruebas existentes que
haya que ajustar se anotan en la tarea que las rompa.

| Tarea | Archivos | Paralelo con la entrega 1 |
|---|---|---|
| CLI-19 | La migración; `app/Models/Scopes/ComponenteScope.php`; `app/Models/Concerns/PerteneceAComponente.php` (nuevo); `app/Models/{Carpeta,Documento,EnlaceCarga,Recepcion,GrupoCustodia}.php`; `database/factories/{Carpeta,Documento,EnlaceCarga,Recepcion}Factory.php`; `database/seeders/DatabaseSeeder.php`; `MigracionTest.php` | **Sí** |
| CLI-20 | `app/Services/AlmacenamientoDocumentos.php`; si hace falta, `app/Http/Controllers/{Documento,Carpeta,Lote,Descarga}Controller.php`; `AislamientoDocumentosTest.php` | **Sí** |
| CLI-21 | `app/Http/Controllers/{EnvioPublico,ComentarioDocumento}Controller.php`; `app/Http/Controllers/Admin/EnlaceCargaController.php`; `app/Services/Auditor.php`; `routes/console.php`; `EnlacesDeCargaTest.php` | **Sí** |
| CLI-22 | `app/Services/Turnos/Marcador.php`; `app/Http/Controllers/Admin/Turnos/CasoDerivacionController.php`; `app/Models/CasoCctv.php`; `EvidenciasDeModulosTest.php` | **Sí** (si CLI-11 llega a tocar `CasoDerivacionController`, avisar) |
| CLI-23 | `app/Models/Derivacion.php`; `app/Http/Controllers/Publico/{Derivacion,Supervision}Controller.php`; `app/Http/Controllers/Admin/Turnos/CargaMasivaCasosController.php`; `EvidenciasDeModulosTest.php` | **No**: después de CLI-11, CLI-12 y CLI-14 |
| CLI-24 | `app/Http/Controllers/Admin/{GrupoCustodia,Usuario}Controller.php`; `app/Http/Requests/GuardarCarpetaRequest.php`; `CustodiaPorComponenteTest.php` | **Sí** |
| CLI-25 | `app/Console/Commands/AsignarComponenteADocumentos.php` (nuevo); `app/Enums/AccionAuditoria.php`; `LlenadoTest.php` | **Sí**, con CLI-02 ya terminada (comparte el enum) |
| CLI-26 | `app/Http/Controllers/AuditoriaController.php`; `AuditoriaViejaTest.php` | **Sí** |
| CLI-27 | `app/Http/Controllers/Admin/EvidenciaFichaController.php`; `routes/turnos-admin.php`; `app/Enums/AccionAuditoria.php`; `resources/views/admin/turnos/{marcaciones/index,supervisiones/show,colaboradores/show}.blade.php`; al final, `resources/views/admin/turnos/derivaciones/show.blade.php`; `FotosDesdeElModuloTest.php` | **Sí**, menos `derivaciones/show`: después de CLI-15 |
| CLI-28 | `app/Livewire/Turnos/Componentes.php`; `app/Models/Componente.php`; `config/repositorio.php`; `database/seeders/DatabaseSeeder.php`; `CarpetasInicialesTest.php` | **No**: después de CLI-10 |
| CLI-29 | La migración «obligatorio»; `PuertaAbiertaTest.php` | Aparte, en su rama |
| CLI-30 | `app/Models/Componente.php`; `tests/Feature/ComponentesLibres/EliminarComponenteTest.php` | **No**: es la unión |
| CLI-31 | `domain.md`, manual, `CHANGELOG.md`, `docs/INICIO.md`, `documentacion/README.md` | **No**: después de CLI-16 |

**Entre sí:** con CLI-19 hecha, CLI-20, CLI-21, CLI-22, CLI-24 y CLI-25 no comparten archivos. CLI-25 y
CLI-27 comparten el enum: van en ese orden. En un mismo worktree se corre una suite a la vez.

## Orden

```
Aprobación ─ CLI-19 ─┬─ CLI-20 ───────────────────────────┐
                     ├─ CLI-21 ───────────────────────────┤
                     ├─ CLI-22 ─┬─ CLI-23 (tras 11,12,14) ┤
                     │          └─ CLI-27 (ficha tras 15) ┼─ CLI-30 ─┬─ CLI-29 ─┐
                     ├─ CLI-24 ───────────────────────────┤          └─ CLI-31  ├─ CLI-32 ─ CLI-33 ─ CLI-34 ─ CLI-35
                     ├─ CLI-25 ─── CLI-26 ────────────────┤                     │
                     └─ CLI-28 (tras CLI-10) ─────────────┘─────────────────────┘
```

Si el viernes al cierre CLI-19 a CLI-30 no están con qa, el lunes sale solo la entrega 1 (opción C del
plan). Como la rama no se juntó con `eduDev`, no hay que deshacer nada.

## Pruebas por CA

| CA | Tarea | Prueba |
|---|---|---|
| CA-06 | CLI-28, CLI-29 | `test_doc37_ca06_sin_el_dato_obligatorio_nadie_enciende_documentos_en_otro` y `test_doc37_ca06_documentos_en_dos_componentes_a_la_vez` |
| CA-07 | CLI-20 | `test_doc37_ca07_lista_busqueda_filtros_y_contadores_solo_del_componente` |
| CA-08 | CLI-20 | `test_doc37_ca08_por_direccion_directa_lo_de_otro_componente_no_existe` (una por ruta) |
| CA-09 | CLI-20 | `test_doc37_ca09_no_se_crea_copia_ni_mueve_hacia_otro_componente` |
| CA-10 | CLI-22, CLI-24 | `test_doc37_ca10_el_grupo_de_custodia_es_de_su_componente` y `…_un_responsable_de_cctv_no_ve_las_imagenes_de_otro` |
| CA-11 | CLI-20 | `test_doc37_ca11_el_coordinador_lider_ve_los_documentos_del_componente_elegido` |
| CA-12 | CLI-21 | `test_doc37_ca12_un_enlace_ya_entregado_recibe_igual_y_queda_en_su_componente` |
| CA-13 | CLI-22, CLI-23, CLI-27 | `test_doc37_ca13_las_evidencias_quedan_en_el_componente_del_registro` (una por punto) y `…_se_ven_desde_el_modulo_sin_documentos` |
| CA-14 | CLI-25 | `test_doc37_ca14_mismos_totales_y_cada_evidencia_con_su_registro` |
| CA-15 | CLI-25 | `test_doc37_ca15_si_algo_no_es_claro_se_detiene_y_no_cambia_nada` (una por motivo) |
| CA-16 | CLI-25, CLI-33 | `test_doc37_ca16_calle_ve_lo_mismo_antes_y_despues`, más la huella del ensayo |
| CA-17 | CLI-21, CLI-26, CLI-29 | `test_doc37_ca17_otro_componente_no_ve_la_auditoria_vieja_de_calle_y_si_la_suya` |
| CA-22 | CLI-28, CLI-29 | `test_doc37_ca22_carpetas_iniciales_una_sola_vez_y_solo_en_ese_componente` |
| CA-24 | CLI-19 | `test_doc37_ca24_sin_llenar_todo_funciona_como_antes` |
| CA-25 | CLI-25 | `test_doc37_ca25_si_no_cuadra_deshace_todo_y_repetido_no_cambia_nada` |
| CA-26 | CLI-19, CLI-29 | `test_doc37_ca26_cada_migracion_se_revierte_sin_perder_datos` y `…_se_niega_si_otro_componente_ya_usa_documentos` |
| CA-27 | CLI-24, CLI-25 | `test_doc37_ca27_el_grupo_de_cctv_queda_en_calle_con_sus_usuarios` |

## Solo Edwar

| Qué | Cuándo |
|---|---|
| Aprobar el plan y responder las siete preguntas | Jueves 17, temprano |
| Correr en Producción la consulta de PA-06 (solo lectura) | Jueves 17 |
| Entregar la lista de PA-06: `id` de carpeta y componente, o «ninguna» | Viernes 18, al mediodía |
| Decidir si Documentos va el lunes o sale solo la entrega 1 | Viernes 18, al cierre |
| Traer la copia de Producción, recorrer Calle y borrar la copia | Sábado 19 |
| Pedir la fusión a `develop` | Después de que el ensayo pase |
| Copia de seguridad de Producción, comprobada | Lunes 21, antes de fusionar a `main` |

**Registro del borrado de la copia:** fecha ______ · quién ______ · base, carpeta, worktree y registros
binarios borrados: sí / no
