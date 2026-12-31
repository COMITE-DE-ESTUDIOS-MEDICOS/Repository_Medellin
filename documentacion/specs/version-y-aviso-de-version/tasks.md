# Tareas: Número de versión y texto del aviso de versión (DOC-38)

> **Estado: Aprobado (Edwar, 2026-12-17).** Plan: [plan.md](plan.md). Spec v1.0, aprobada (2026-12-16).

Prefijo `VER`. Pruebas con nombres `test_doc38_caNN_…`. VER-01 a VER-04 deben estar listas antes del PR de
`eduDev` a `develop` (sábado 2026-12-19). `qa` revisa antes de cada commit; ningún agente hace commit.

## Tareas

| Tarea | Qué | CA | Quién | Estado |
|---|---|---|---|---|
| VER-01 | **El número y el aviso, en PHP** (plan D1, D4, D5). En `Avisos`: `versionDe`, `versionDePruebas`, `ultimaAnunciada` y `sinPublicar`; `seccionDe` sin marcas y sin dañar letras; `anunciarVersion` todo o nada. Comando `version:calcular` y mensajes y códigos de `avisos:version`. Comentario de `config/app.php`. Archivos: `app/Services/Avisos.php`, `routes/console.php`, `config/app.php`, `tests/Feature/AvisosTest.php`, `tests/Feature/VersionTest.php` (nuevo) | CA-01, 02, 03, 05, 06, 10, 11 y la parte de PHP de 07, 08 y 09 | Backend | Pendiente |
| VER-02 | **El despliegue** (plan D2, D3, D6). `deploy.sh`: versión, aviso y salida en rojo al final; `deploy.yml`: `if: ${{ !cancelled() }}` en «Verificar que el sitio responde». Prueba que corre el script real con programas simulados. Archivos: `bin/deploy.sh`, `.github/workflows/deploy.yml`, `tests/Feature/DespliegueTest.php` (nuevo) | CA-04 y la parte del script de 07, 08 y 09 | Backend | Pendiente |
| VER-03 | **Documentación** (plan D7). RN-37 con el texto de la spec; cabecera del `CHANGELOG.md`, quitar la viñeta de Auditoría y agregar la de este cambio; `docs/turnos/README.md` §4; estado de DOC-38 en `documentacion/README.md`; columna «Prueba» de la spec. Comprobar que `version:calcular` sigue dando un número con la cabecera nueva. Archivos: esos cinco | Todas (texto) | Frontend (docs) | Pendiente |
| VER-04 | **QA.** Recibe la spec y los archivos cambiados, no este plan. Revisa CA-01 a CA-11 e intenta: base sin avisos, «Sin publicar» ausente o vacía, sección vacía, `CHANGELOG.md` de `main` ilegible, viñeta que empieza por `“`, y que falle cada comando del script sin dejar el sitio en mantenimiento ni sin permisos. Suite completa | CA-01 a CA-11 | QA | Pendiente |
| VER-05 | **Publicar y comprobar.** (a) Antes del PR del sábado: traer `main` y `develop` a `eduDev` y crear la sección «v2.7» con las viñetas que apruebe Edwar. (b) En Pruebas, el sábado: número, K, menú, manual y PDF, sin aviso ni advertencia. (c) En Producción, el lunes: CA-12. Cada commit, push y PR, cuando Edwar lo pida | CA-12 | Sesión principal, con Edwar | Pendiente |

## Orden

```
Aprobación ─┬─ VER-01 ─┬─ VER-03 ─ VER-04 ─ VER-05
            └─ VER-02 ─┘
```

VER-01 y VER-02 no comparten archivos: el plan ya fija los comandos, sus opciones y sus códigos. Se pueden
hacer a la vez.

## En paralelo con DOC-37

| Tarea | ¿Con la entrega 1 (CLI-02 a CLI-15)? | ¿Con Documentos (CLI-19 a CLI-30)? |
|---|---|---|
| VER-01 | **Sí**, ningún archivo en común | Sí, con cuidado: CLI-21 también toca `routes/console.php`, en otro bloque (`enlace:crear`) y en otra rama. Git lo une solo |
| VER-02 | **Sí** | **Sí** |
| VER-03 | **Sí**, pero **no con CLI-16** | Sí, pero **no con CLI-31** |

**Archivos compartidos:** `CHANGELOG.md`, `domain.md` y `documentacion/README.md` los tocan VER-03, CLI-16 y
CLI-31. Van de a una: **primero VER-03**, que deja la cabecera y RN-37; después CLI-16 y CLI-31, que
escriben sus viñetas en «Sin publicar». La sección «v2.7» (VER-05) se crea de última.

**Pruebas:** nunca dos suites a la vez en la misma carpeta. Si se construye al tiempo que DOC-37, va en un
worktree aparte o se turnan las corridas.

## Pruebas por CA

| CA | Tarea | Prueba |
|---|---|---|
| CA-01 | VER-01 | `test_doc38_ca01_la_version_es_la_primera_seccion_con_numero_y_anuncia_solo_esa` (también lee el `CHANGELOG.md` real) |
| CA-02 | VER-01 | `test_doc38_ca02_pruebas_muestra_la_que_viene_con_beta` (v2.6 → v2.7; v2.8 → v2.8; propia menor, como `eduDev` hoy → v2.7) |
| CA-03 | VER-01 | `test_doc38_ca03_los_numeros_se_comparan_como_numeros` (incluye la última anunciada entre v2.9 y v2.10) |
| CA-04 | VER-02 | `test_doc38_ca04_la_version_no_depende_de_las_fusiones_y_un_pr_sube_k_en_uno` |
| CA-05 | VER-01 | `test_doc38_ca05_menu_manual_pdf_y_aviso_muestran_el_mismo_numero` |
| CA-06 | VER-01 | `test_doc38_ca06_se_anuncia_una_sola_vez_y_la_beta_no` |
| CA-07 | VER-01, VER-02 | `test_doc38_ca07_advierte_cuantas_siguen_sin_publicar` (7, 1, vacía, sin sección y beta) y `…_con_advertencia_el_despliegue_termina_en_verde` |
| CA-08 | VER-01, VER-02 | `test_doc38_ca08_sin_numero_o_menor_que_la_ultima_dice_la_causa` (y una base sin avisos no falla) y `…_conserva_la_version_termina_todo_y_sale_en_rojo` |
| CA-09 | VER-01, VER-02 | `test_doc38_ca09_si_el_envio_falla_no_queda_como_anunciada` y `…_el_sitio_queda_arriba_y_sale_en_rojo` |
| CA-10 | VER-01 | `test_doc38_ca10_el_aviso_sale_sin_marcas_y_con_las_palabras_completas` |
| CA-11 | VER-01 | `test_doc38_ca11_los_avisos_de_administracion_salen_como_se_escribieron` |
| CA-12 | VER-05 | Verificación en Producción |

Sin consultas con agrupación, juntas ni JSON: no hace falta una corrida aparte en MySQL. La cubre la de
DOC-37 (CLI-18).

## Pregunta para Edwar

No frena la construcción; se necesita para VER-05, antes del PR del sábado.

| P | Pregunta | Recomendación |
|---|---|---|
| 1 | ¿Qué viñetas pasan a la sección «v2.7»? La duda son las seis de **contraseña** (DOC-35): su tarea PWD-12 (la llave de Producción) está pendiente y dice «no se fusiona a `main` sin esto» | Terminar PWD-10 y PWD-12 antes del lunes y pasarlas. Sin eso, `eduDev` no debería llegar a `main`, con o sin viñetas. Pasan también la de este cambio y las de la entrega 1 de DOC-37. Usuarios HC e Ingresos y egresos se quedan |

## Verificación en PostgreSQL 18 (COR-06 de DOC-39, 2026-12-28)

Informe de `qa` sobre el árbol de `feature/doc39-entregas-2-y-5` (`3d8e891` más cambios sin commit), en
una base local de usar y tirar (`documenta_cor06`, ya borrada). Sin datos reales. Comprobaciones comunes:
las 69 migraciones suben de cero, se revierten todas y vuelven a subir sin errores; los cuatro seeders de
demostración corren en PostgreSQL; las pantallas por GET como superadministrador dan 200 (solo se miró el
código de respuesta). **No es una verificación contra MySQL.** El estado de las tareas no cambia. Resumen en
la fila COR-06 de [tasks-entregas-2-y-5.md](../migracion-postgresql/tasks-entregas-2-y-5.md).

**DOC-38 no está construido en esta rama:** VER-01 a VER-05 siguen «Pendiente», no existe `versionDe` ni hay
pruebas `test_doc38_`. Solo se corrió lo anterior que DOC-38 toca: `AvisosTest` y `ManualTest`, 8 de 8.

**Queda pendiente:** correr las pruebas de DOC-38 en PostgreSQL cuando esté construido (lo que pide CA-27 de
DOC-39). DOC-38 no cambia la base.
