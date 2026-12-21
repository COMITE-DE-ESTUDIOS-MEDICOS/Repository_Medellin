# Spec: Número de versión y texto del aviso de versión

| | |
|---|---|
| Historia | DOC-38 |
| Tipo | Arreglo · versión del sistema (menú, manual y campana) · cambia RN-37 (ver «Reglas que cambian») |
| Estado | **Aprobada (Edwar, 2026-12-16)** |
| Versión | 1.0 |
| Fuentes | Pedido de Edwar del 2026-12-16: «el arreglo del conteo de la versión (que no cuente las fusiones internas) y de la negrita en la campana. Propón cómo calcular la versión y espera mi aprobación» |
| Base | DOC-7 (notificaciones, avisos y manual), RN-37, RN-38, constitución VI y VIII; `docs/turnos/PLAN.md` §8.2 y §8.4 (F-03), `docs/turnos/README.md` §4 (F-04) |
| Redactó | Claude |
| Aprobó (Dueño de Producto) | Edwar, 2026-12-16, con el número tomado del `CHANGELOG.md` (opción B) |

## Problema

**1. El número no coincide con lo que se publica.** Hoy la versión es la cantidad de fusiones
desde la etiqueta `v2.0`, y cuenta también las internas de cada rama:

- El PR #115 subió el número en dos, porque su rama traía dentro una fusión de `main`.
- Llevar `eduDev` a `main` por `develop` da v2.18. El `CHANGELOG.md` diría otra cosa y **no se
  anunciaría nada**.
- Un PR fusionado con «Squash» no suma.

**2. Cuando falla, nadie se entera.** La etiqueta `v2.0` no estaba en GitHub. Los ocho
despliegues revisados (cuatro de `main` y cuatro de `develop`) decían «v2.0» y «Nada que
anunciar», y terminaban en verde. Con la etiqueta, creada el 2026-12-16, producción dice v2.6 y
la anunció a 23 personas.

**3. El aviso muestra marcas sueltas.** La campana quita los dos asteriscos con que empieza una
viñeta y deja los de cierre: «Auditoría:** la página…». Las demás marcas de formato (`**` y
acentos graves) también se ven tal cual.

## Propuesta: cómo calcular la versión

**Se recomienda la opción B: el número se lee del `CHANGELOG.md`.**

- **Opción A, contar los PR.** Se cuentan solo los pasos directos de `main` desde una etiqueta
  nueva, `v2.6`, puesta en la versión publicada hoy. La etiqueta nueva es indispensable: contar
  así desde `v2.0` da v2.4, y el número retrocedería.
- **Opción B, leer el `CHANGELOG.md`.** La versión es la primera sección con número
  (`## v2.6`). No se cuenta nada.

| Situación | A. Contar los PR a `main` | B. Leer el `CHANGELOG.md` (recomendada) |
|---|---|---|
| Producción hoy | v2.6 | v2.6 |
| Pruebas hoy | v2.7-beta.5 | v2.7-beta.5 |
| `eduDev` llega a `main` por `develop` | v2.7, si ningún otro PR llega antes. Se anuncia solo si la sección se llama igual | v2.7, si se crea la sección «v2.7» con lo que se publica. Se anuncia siempre, porque el número y el texto salen del mismo lugar |
| Nadie crea la sección nueva y todo queda en «Sin publicar» | Sube a v2.7 y no se anuncia | Sigue en v2.6 y no se anuncia; el despliegue advierte cuántas novedades siguen sin anunciar (punto 3). Al crear la sección en otro PR, se anuncia |
| PR sin sección (por ejemplo, del servidor) | Gasta un número que no está en el `CHANGELOG.md`; hay que renumerar lo pendiente | El número no cambia: sin novedades para el usuario no hay versión nueva |
| «Squash» | Suma uno, si se cuentan todos los pasos y no solo las fusiones | No afecta |
| Falta la etiqueta | No se puede calcular: hay que detectarlo y avisar | No afecta: no usa etiquetas |
| Qué hay que cuidar | La etiqueta, la forma de fusionar y que el título coincida con la cuenta | Crear la sección con su número y pasar a ella lo que se publica |

La K de pruebas es la cantidad de PR que están en `develop` y todavía no en `main`: 5. Hoy
pruebas dice 7, porque cuenta también las fusiones internas.

Comprobado con git el 2026-12-16:

| Rama | Primera sección con número | Viñetas en «Sin publicar» |
|---|---|---|
| `main` | v2.6 | 7 |
| `develop` | v2.6 | 16 |
| `eduDev` | v2.5 (le falta traer `main`; se une sin conflictos) | 23 |

**Por qué B.** La sección del `CHANGELOG.md` ya es obligatoria (constitución VI), así que no hay
trabajo nuevo. Queda un solo lugar que decide el número y el texto, y no pueden contradecirse. A
cambio, el número ya no sube solo: alguien lo escribe. También se descartó mezclar las dos
(contar y comparar con el `CHANGELOG.md`): serían dos números que mantener iguales.

## Comportamiento

Escrito con la opción B. Si Edwar elige la A, los puntos 1 a 3 se reescriben.

### 1. El número

- **Producción** muestra el número de la primera sección `## vN.N` del `CHANGELOG.md`. «Sin
  publicar» no es un número y se salta.
- **Pruebas** muestra la versión que viene, con `-beta.K`:
  - si la primera sección con número es mayor que la de producción, usa ese número;
  - si no, usa el siguiente al de producción (v2.6 → v2.7).
- Los números se comparan como números: v2.10 va después de v2.9.
- El menú, el manual (en pantalla y en PDF) y el aviso muestran **siempre el mismo número**.
- La copia local sigue diciendo `v2.x-dev`.

### 2. Cómo se publica una versión

1. Mientras se trabaja, las novedades se escriben en «Sin publicar».
2. Antes del PR a `main`, se crea debajo la sección con el número que muestra pruebas, sin
   `-beta.K`, y **se pasan a ella solo las viñetas que se publican**.
3. Las novedades de módulos apagados **se quedan en «Sin publicar»**, también en `main`. Cuando el
   módulo se encienda, pasan a la sección de la siguiente versión.
4. Al desplegar producción, la versión se anuncia una sola vez a todos los usuarios activos,
   como hoy. Lo que sigue en «Sin publicar» no se anuncia. Pruebas no anuncia.
5. Una sección que ya se anunció queda cerrada: lo nuevo va en otra. Si se le agrega algo, no se
   vuelve a anunciar.

La cabecera del `CHANGELOG.md` y `docs/turnos/README.md` §4 explican estos pasos y dejan de pedir
la etiqueta `v2.0`. La etiqueta no se borra.

### 3. Que no falle en silencio

El despliegue de producción siempre dice qué versión quedó y qué pasó con el aviso:

| Qué pasó | Qué hace | Cómo termina |
|---|---|---|
| Versión nueva | La anuncia y dice a cuántas personas | Verde |
| La versión ya se había anunciado | «v2.6 ya se había anunciado. Este despliegue no trae una versión nueva.» | Verde |
| «Sin publicar» tiene viñetas (además de lo anterior) | Advertencia visible en GitHub: «7 novedades siguen en «Sin publicar» y no se anunciaron.» | Verde, con advertencia |
| No hay ninguna sección con número, o es menor que la última anunciada | Actualiza el sitio, conserva el número que tenía, no anuncia y dice la causa | **Rojo** |
| El envío del aviso falló | Actualiza el sitio y dice que el aviso no salió | **Rojo** |

Rojo quiere decir que GitHub marca el despliegue como fallido para que alguien lo mire. El sitio
ya quedó actualizado y funcionando, y el mensaje lo dice.

Tener viñetas en «Sin publicar» **no es un fallo**: hoy `main` tiene 7 a propósito, las de
Usuarios HC, que esperan a que se encienda el módulo. Si diera rojo, todos los despliegues
saldrían en rojo y nadie lo miraría. La cantidad sirve para notar un olvido: si es mayor de lo
esperado, faltó pasar viñetas a la sección nueva. Con «Sin publicar» vacía no hay advertencia, y
en pruebas tampoco.

### 4. El texto en la campana

- El aviso se ve como **texto corrido, sin marcas de formato**: ni `**`, ni acentos graves, ni el
  guion de la viñeta. «**Auditoría:** la página…» se lee «Auditoría: la página…».
- **La negrita se quita, no se muestra.** Es lo más simple: todas las notificaciones son texto
  sin formato, y los dos puntos ya separan el tema. En el `CHANGELOG.md` se puede seguir usando.
- Las viñetas se siguen uniendo con « · ».
- Se ve igual en «Notificaciones» y en «Enviados».
- Los avisos ya enviados no se tocan. Los que escribe Administración a mano salen tal como los
  escribió.

### 5. Cuándo empieza a valer

El arreglo debe estar en `eduDev` antes de que `eduDev` llegue a `main`: ese mismo despliegue ya
usa el método nuevo. Hasta entonces, cualquier otro PR a `main` se numera con el método de hoy.

## Preguntas abiertas

| PA | Pregunta | Propuesta | Bloquea |
|---|---|---|---|
| PA-01 | ¿El número sale de contar los PR (A) o del `CHANGELOG.md` (B)? | **B.** El número y el aviso salen del mismo lugar, y no depende de etiquetas ni de la forma de fusionar | **Resuelta: B** (D-1) |

## Criterios de aceptación

| CA | Criterio | Prueba |
|---|---|---|
| CA-01 | En producción, con viñetas en «Sin publicar» arriba y después `## v2.7` y `## v2.6`, la versión es v2.7 y el aviso trae solo las viñetas de v2.7 | `test_doc38_ca01_la_version_es_la_primera_seccion_con_numero_y_anuncia_solo_esa` (`VersionTest`) |
| CA-02 | En pruebas, con producción en v2.6: si la primera sección con número es v2.6, muestra v2.7-beta.K; si es v2.8, muestra v2.8-beta.K | `test_doc38_ca02_pruebas_muestra_la_que_viene_con_beta` (`VersionTest`) |
| CA-03 | v2.10 se toma como mayor que v2.9, y después de v2.9 sigue v2.10 | `test_doc38_ca03_los_numeros_se_comparan_como_numeros` (`VersionTest`) |
| CA-04 | Con el mismo `CHANGELOG.md`, la versión de producción es la misma con fusiones internas, con «Squash» y sin la etiqueta `v2.0`. En pruebas, un PR con fusiones internas sube K en uno | `test_doc38_ca04_la_version_no_depende_de_las_fusiones_y_un_pr_sube_k_en_uno` (`DespliegueTest`) |
| CA-05 | El menú, el manual en pantalla, el manual en PDF y el título del aviso muestran el mismo número | `test_doc38_ca05_menu_manual_pdf_y_aviso_muestran_el_mismo_numero` (`VersionTest`) |
| CA-06 | Una versión se anuncia una sola vez, aunque se despliegue de nuevo o se agregue texto a su sección; el segundo despliegue dice que ya se había anunciado. Una `-beta` no se anuncia | `test_doc38_ca06_se_anuncia_una_sola_vez_y_la_beta_no` (`VersionTest`) |
| CA-07 | En producción, con 7 viñetas en «Sin publicar», el despliegue termina en verde con una advertencia visible en GitHub que dice 7, haya o no versión nueva. Con «Sin publicar» vacía o sin esa sección, o en pruebas, no hay advertencia | `test_doc38_ca07_advierte_cuantas_siguen_sin_publicar` (`VersionTest`) y `test_doc38_ca07_con_advertencia_el_despliegue_termina_en_verde` (`DespliegueTest`) |
| CA-08 | Sin ninguna sección con número, o con uno menor que el último anunciado, la versión anterior se conserva, no se anuncia nada y el despliegue termina en rojo con la causa | `test_doc38_ca08_sin_numero_o_menor_que_la_ultima_dice_la_causa` (`VersionTest`) y `test_doc38_ca08_si_no_se_puede_calcular_conserva_la_version_termina_todo_y_sale_en_rojo` (`DespliegueTest`) |
| CA-09 | Si el envío del aviso falla, el sitio queda funcionando y el despliegue termina en rojo diciendo que el aviso no salió | `test_doc38_ca09_si_el_envio_falla_no_queda_como_anunciada` (`VersionTest`) y `test_doc38_ca09_si_el_aviso_falla_el_sitio_queda_arriba_y_sale_en_rojo` (`DespliegueTest`) |
| CA-10 | Una sección con viñetas que empiezan en negrita, negrita en medio y acentos graves se anuncia sin ningún `**` ni acento grave, con las palabras completas y las viñetas unidas con « · » | `test_doc38_ca10_el_aviso_sale_sin_marcas_y_con_las_palabras_completas` (`AvisosTest`) |
| CA-11 | Los avisos enviados antes conservan su texto, y un aviso escrito por Administración sale tal como se escribió | `test_doc38_ca11_los_avisos_de_administracion_salen_como_se_escribieron` (`AvisosTest`) |
| CA-12 | Al llegar `eduDev` a `main` con la sección «v2.7», producción muestra v2.7 y la anuncia sin las novedades de módulos apagados; el despliegue termina en verde y advierte cuántas siguen en «Sin publicar» | Verificación en Producción (VER-05) |

## Reglas que cambian

Se aplican al aprobar esta spec; `domain.md` no se ha tocado.

**RN-37** (`documentacion/docs/context/domain.md`, sección «Comunicación») cambia. Texto propuesto:

> **RN-37. Versión y aviso de versión.** La versión es la primera sección con número de
> `CHANGELOG.md`; no se cuentan fusiones. Pruebas muestra la que viene, con `-beta.K`. El menú, el
> manual y el aviso muestran el mismo número. Al desplegar producción, esa versión se anuncia una
> sola vez por la campana a todos los usuarios activos, en texto sin marcas de formato. Lo que
> está en «Sin publicar» (por ejemplo, módulos apagados) no se anuncia: el despliegue termina en
> verde y advierte cuántas novedades son. Si no hay sección con número, si es menor que el último
> anunciado o si el aviso no sale, el despliegue termina en rojo y dice la causa.
> *Origen:* F-03 §8.4, F-04 §4, DOC-38.

**RN-38** no cambia.

## Decisiones

| D | Decisión |
|---|---|
| D-1 | (Edwar, 2026-12-16) El número de versión sale del `CHANGELOG.md`: opción B. Resuelve PA-01 |

## Contradicciones encontradas

- **«Sube sola, sin commits nuevos»** (`docs/turnos/PLAN.md` §8.2, F-03): la opción B cambia esa
  decisión. Aprobar esta spec la reemplaza; el plan queda como historia.
- **El `CHANGELOG.md` da dos instrucciones:** la cabecera pide escribir la sección con su número y
  la nota de DOC-25 pide escribirla en «Sin publicar» y cambiarle el título al fusionar. El
  punto 2 deja una sola: se pasan las viñetas que se publican, no se cambia el título.
- **El arreglo de Auditoría está repetido:** sigue en «Sin publicar» de `eduDev`, pero ya se
  anunció en la v2.6. Hay que quitarlo antes de publicar la v2.7.
- **Usuarios HC e Ingresos y egresos comparten la sección «Sin publicar» con lo que sí se
  publica** (resuelta en el punto 2): sus viñetas se quedan ahí hasta que se enciendan los
  módulos, y la v2.7 no los anuncia. Sus condiciones para salir a producción (DOC-26: PA-09 y
  PA-18; DOC-27: PA-01, PA-09 y PA-17) siguen iguales; esta spec no las cambia.

## Candidatos para la siguiente versión

| C | Candidato |
|---|---|
| C-01 | Mostrar el aviso de versión como lista o resumido. Hoy sale en un solo párrafo (la sección v2.3 tiene unos 3.400 caracteres). Mientras tanto, conviene acortar las viñetas antes de publicar |
| C-02 | Revisar en el propio PR a `main`, antes de fusionar, si falta la sección con número |

## Historial de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 0.1 | 2026-12-16 | Borrador: comparación de las dos formas de calcular la versión, recomendación de leerla del `CHANGELOG.md`, despliegue que no falla en silencio y aviso sin marcas de formato |
| 0.2 | 2026-12-16 | «Sin publicar» con viñetas en `main` es normal: da advertencia con la cantidad, no rojo (se retira PA-02). Al publicar se crea la sección con número y se pasan solo las viñetas que salen; las de módulos apagados se quedan. Números comprobados con git |
| 1.0 | 2026-12-16 | **Aprobada por Edwar**, con la opción B (D-1) |
