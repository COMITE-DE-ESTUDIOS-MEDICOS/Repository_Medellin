# Formatos oficiales de la secretaría: inventario (diciembre de 2026)

**Código de fuente:** F-14. **Qué es:** el inventario de los 19 formatos oficiales (Word, Excel y
Excel antiguo) que la secretaría usa en el componente de Habitante de Calle. Los archivos vienen
de la carpeta «Formatos isolucion / Enviar a la jefe». Son evidencia: **no se modifican** y no se
versionan (no se copian a este repositorio).

**Privacidad:** en las hojas visibles no encontré datos personales reales: los formatos traen
rótulos, casillas y filas vacías. La excepción es el **FO-GESR-1803**, que tiene una hoja oculta
sin título con columnas de números (posiblemente códigos o documentos). No se copió ni se revisó
a fondo. Aun así, el archivo de registro de usuarios debe tratarse como dato personal.

**Qué se leyó:** los 19 archivos. Se leyó la estructura de cada uno (encabezados, campos, tablas,
firmas). No se midieron márgenes, orientación de página ni tipos de letra. Esa parte de «impresión
idéntica» queda pendiente (ver §5).

---

## 1. Tabla de formatos

Frecuencia «no indicada» significa que el formato no dice cuándo se llena. Eso es una pregunta
para la PO, no un dato.

| Código y versión | Nombre | Para qué sirve | Quién lo diligencia | Frecuencia | Por persona o grupal |
|---|---|---|---|---|---|
| FO-GESR-1197 V9 | Ficha de ingreso | Caracterizar a la persona al ingresar: identificación, hábitos de vida, salud, consumo, ocupación y clasificación | Entrevistador (no se indica profesión) | Al ingreso | Por persona |
| FO-GESR-992 V12 | Valoración socio-familiar | Historia familiar, vivienda, red de apoyo y concepto de trabajo social | Trabajo social | No indicada (probablemente al ingreso) | Por persona |
| FO-GESR-1362 V9 | Historia clínica de psicología | Antecedentes personales (infancia, adolescencia, adultez) y examen mental | Psicólogo(a) | No indicada | Por persona |
| FO-GESR-989 V10 | Historia nutricional | Hábitos alimentarios, antecedentes, signos clínicos y medidas corporales en 5 revisiones | Nutricionista | Inicial y 4 revisiones | Por persona |
| FO-GESR-1413 V9 | Evaluación fisioterapéutica | Diagnóstico médico, reflejos, tono, sensibilidad, equilibrio, fuerza y movilidad articular | Fisioterapeuta | Ingreso, seguimiento y egreso (el formato lo indica) | Por persona |
| FO-GESR-1009 V11 | Evaluación ocupacional | Historia académica y laboral, habilidades para el trabajo y diagnóstico ocupacional | Profesional del área ocupacional | No indicada | Por persona |
| FO-GESR-1340 V9 | Evaluación del área de deportes | Antecedentes médicos, hábitos, actividad física y preferencias deportivas | Profesional de deportes | No indicada | Por persona |
| FO-GESR-977 V12 | Evaluación de discapacidad | Diagnóstico, adherencia al sistema y 6 dimensiones (habilidades intelectuales, comportamiento adaptativo, etc.) con SI/NO | Profesional de educación especial | No indicada («fecha de realización») | Por persona |
| FO-GESR-990 V11 | Plan de tratamiento | Plan por área (diagnóstico, estrategias, seguimiento), factores de riesgo y protección, firmas de todas las áreas y del usuario | Cada área, coordinación y la persona usuaria | Periódica (el formato no fija intervalo) | Por persona |
| FO-GESR-1741 V13 (hoja «Seguimiento» V12) | Indicadores de logro | Medir el avance por etapas (resignificación, resocialización, seguimiento al egresado), con porcentajes y reglas de paso | Profesional (firma al pie) | Por etapa (desde 15 días hasta 12 semanas, según la etapa) | Por persona |
| FO-GESR-985 V12 | Seguimiento y evolución | Anotaciones de evolución por fecha, hora, área y funcionario | Funcionarios de cualquier área (en educación, sin registro profesional, según la nota del formato) | Cada contacto (diaria) | Por persona |
| FO-GESR-1633 V8 | Registro diario de medicación | Medicamentos por día (1 a 31) y turno (mañana, tarde, noche), con vía y presentación; también curaciones | Profesional o auxiliar (firma por día) | Diaria | Por persona |
| FO-GESR-1742 V9 | Registro diario de móviles | Lo que pasó en cada móvil: día, hora, usuario, quién reportó, a dónde se remitió | No se indica (equipo del móvil) | Diaria | Varias personas por hoja (una fila por usuario) |
| FO-GESR-987 V9 | Actividades | Ficha de una actividad grupal: objetivos, descripción, recursos, logros y lista de asistentes con firma | Funcionario responsable (firma) | Por actividad | Grupal |
| FO-GESR-1363 V6 | Registro de sensibilización de la comunidad | Contactos de sensibilización en calle: institución, negocio, residente u otro | Responsable (campo del formato, sin profesión) | Por jornada | Mixto (una fila por persona o institución) |
| FO-GESR-1803 V5 | Registro de usuarios | Listado general: ficha, nombres, sexo, edad, cédula, código SIBIS, fechas, clasificación y observaciones | No se indica (registro administrativo) | Continua | Por persona (listado) |
| FO-GESR-1806 V10 | Remisión UPSE | Remitir a una persona a otra institución o unidad, con motivo y seguimiento | Quien remite (nombre y cargo) | Por remisión | Por persona |
| FO-GESR-1883 V8 | Encuesta de satisfacción | Medir la satisfacción con la atención en resocialización y seguimiento, con CUMPLE / NO CUMPLE | La persona atendida (opcional: quien la diligencia) | No indicada | Por persona |
| FO-SECI-030 V12 | Hoja de vida del servicio | Describir el servicio: propósito, requisitos, pasos, sedes, población, normativa y recursos | Secretaría / UPSE (no es para una persona) | No aplica (ficha del servicio) | No aplica (catálogo) |

**Nota sobre los nombres:** el encabezado de cada formato repite «Cód. … | Formato … | Versión N».
En el mismo formato a veces el encabezado y el nombre del archivo tienen versiones distintas (ver §5).

---

## 2. Por formato: secciones y campos principales

Tipos: **t** texto, **f** fecha, **sn** sí/no, **l** lista de opciones (una o varias), **tr** tabla
repetible, **fi** firma o nombre del profesional, **n** número o cálculo.

### FO-GESR-1197 Ficha de ingreso (4 hojas más convenciones)
- **Localización:** departamento, municipio, comuna o localidad, barrio (t, l).
- **Identificación:** tipo de documento (l, 15 tipos), posee documento físico (sn), número (t),
  nacionalidad y procedencia (país, municipio, comuna, barrio) (t, l), nombres y apellidos (t),
  apodo (t), fecha de nacimiento y años (f, n), lugar de nacimiento (t), sexo (l), identidad de
  género (l, varias opciones), orientación sexual (l), discapacidad permanente (l, con varias
  opciones), víctima del conflicto (l), pertenencia étnica con nombre del pueblo (l, t),
  campesino (sn), estado civil (l), antecedentes judiciales (sn).
- **Hábitos de vida:** permanencia en calle el último mes (l), lugar para autocuidado (l),
  noches en la calle (l), tiempo viviendo en calle (rangos: menos de 15 días a más de 5 años),
  espacio donde durmió (l), razón de vivir en calle (l), motivo para seguir (l), tenencia de
  mascota (sn, t).
- **Redes y contactos (hoja 2):** con quién mantiene contacto (l, varias), nombre y teléfono de
  dos contactos (tr corta), frecuencia de contacto (l), con quién comparte el lugar donde duerme
  (l), fuente principal de ingreso (l), actividades a las que dedica más tiempo (l, dos),
  dónde acude para cada necesidad (l), servicios a los que accede (l, varias).
- **Salud (hoja 3):** EPS (t), régimen de salud (l), municipio de afiliación (t), problema grave
  de salud reciente (l), qué hizo (l), condiciones de salud con SI/NO y tratamiento (tr, sn),
  consumo actual de SPA (sn), tratamientos recibidos (l), tabla de hasta 8 sustancias con tipo,
  frecuencia, vía y edad de inicio (tr), sobredosis en el último año (sn), tratamiento por la
  sobredosis (sn), consumo inyectado (sn).
- **Otros aspectos:** lugar de la entrevista (l), apoyos recibidos el último mes (l, varias),
  municipio anterior (t), sabe leer y escribir (sn), último nivel educativo (l, 14 opciones),
  dificultades para 6 actividades (tr sn), apoyos de programas (sn, t).
- **Hoja 4:** ocupación actual (l) y actividad (t), observaciones (t), clasificación (l: habitante
  DE calle, habitante EN calle, persona en riesgo), actualización (f), declaración de voluntariedad
  con firma del ciudadano y del entrevistador (fi).
- **Convenciones:** hoja de definiciones (tipos de documento, sexo, identidad, orientación, etnia,
  clasificación).

### FO-GESR-992 Valoración socio-familiar
- **Datos generales:** número de ficha y fecha (t, f); nombres, fecha y lugar de nacimiento, edad,
  documento (tipo y número) (t, f), tenencia de cédula (l: original, fotocopia, duplicado,
  contraseña, plena identidad con fecha), libreta militar (sn, t), discapacidad (sn, t), seguridad
  social (sn, régimen, entidad), beneficios de otra institución (sn, t), escolaridad (l, 9
  niveles), antecedentes delictivos (sn, t), antecedentes de procesos terapéuticos o de protección
  (sn, tr de 5 instituciones con tiempo y año), tiempo en calle y zona de permanencia (t),
  motivos de no convivencia (l), situación frente a las adicciones (sn, t).
- **Ciclo individual:** infancia, adolescencia, adultez (t largo).
- **Aspectos familiares:** tipología de origen (l), historia familiar (t), **composición familiar**
  (tr: nombre, edad, parentesco, ocupación, actitud frente al usuario).
- **Dinámica familiar:** subsistemas parental, fraterno y de pareja (t), límites (l), redes de
  apoyo (l, tipo de apoyo), contacto familiar actual (sn, tr corta con nombres y teléfonos),
  expectativas (t).
- **Concepto y plan:** concepto de trabajo social (t), plan de tratamiento (t).
- **Visita:** requiere visita de acompañamiento (sn y por qué no), quién recibe la visita y
  parentesco (t), fecha (f).
- **Lugar y vivienda:** dirección, teléfono, barrio, zona, comuna, sector rural o urbano (t, l);
  tipo de vivienda (l), tenencia (l, «hace cuánto»), materiales de paredes, pisos y techos (l),
  servicios: energía, gas, acueducto, alcantarillado, teléfono, con tipo (sn, l).
- **Características familiares:** ciclo vital (l), comunicación (l), autoridad (l), tipología (l),
  relación entre subsistemas (l), tiempo de convivencia (f), red de apoyo (sn, t), economía
  familiar (t), observaciones (t).
- **Firma:** nombre del profesional (fi).

### FO-GESR-1362 Historia clínica de psicología
- **Identificación:** número de ficha y fecha (t, f); nombres (t); sexo (l); tipo y número de
  documento (l, t); fecha y lugar de nacimiento, edad (f, t, n).
- **Antecedentes personales:** infancia, adolescencia, edad adulta (t largo).
- **Examen mental:** apariencia, orientación, juicio y raciocinio, lenguaje y pensamiento, atención,
  memoria, alteraciones sensoperceptuales y afecto (t largo, un bloque).
- **Firma:** nombre del profesional (fi).

### FO-GESR-989 Historia nutricional
- **Identificación:** fecha y ficha (f, t); primer y segundo nombre, apellidos (t); género (l);
  documento (tipo y número) (l, t); fecha de nacimiento (f).
- **Hábitos:** fuma (sn, cigarrillos al día, frecuencia), sustancias psicoactivas (sn, cantidad,
  frecuencia), licor (sn, cantidad, frecuencia).
- **Antecedentes:** colesterol, triglicéridos, diabetes, hipertensión, cirugías, gastritis,
  cardiovascular, hipotiroidismo, hipertiroidismo, sobrepeso, obesidad, VIH/SIDA, anemia (sn en
  cada una; t para «¿cuáles?»), otras enfermedades (t), antecedentes familiares (t).
- **Síntomas en la consulta:** estreñimiento, diarrea, inapetencia, vómito, reflujo, distensión
  abdominal (sn), otros (t).
- **Signos clínicos:** cabello, ojos, piel, labios, mucosas, uñas (t).
- **Hábitos alimentarios:** 7 preguntas con SÍ / NO y observación (sn, t), más cuántos vasos de
  agua al día (n).
- **Antropometría:** tabla de 5 revisiones (tr, una columna por revisión): fecha, talla, peso, cuatro pliegues,
  sumatoria, % de grasa, IMC, circunferencia muscular del brazo, clasificación, diagnóstico
  nutricional (n y t).
- **Firma:** nombre del profesional (fi).

### FO-GESR-1413 Evaluación fisioterapéutica (hoja única)
- **Encabezado:** fecha de evaluación (f), momento: ingreso, seguimiento o egreso (l), nombre,
  documento, fecha de nacimiento, edad, sexo, diagnóstico médico (t, f, n, l).
- **Antecedentes:** médicos, farmacológicos, quirúrgicos y condición actual (t largo).
- **Reflejos osteomusculares:** tabla por miembro (superior e inferior) con escala N, A, H, D, X
  (tr). Signos patológicos: Babinski, Hoffman, clonus, Gordon, Shaffer, Openhaim, rueda dentada,
  signo de navaja, tubo de plomo (l, sn).
- **Tono y compromiso:** eutonía, hipotonía, hipertonía, distonía (l); extremidades comprometidas,
  paresia y plejía (l, tr corta).
- **Sensibilidad:** superficial y profunda (t).
- **Equilibrio y coordinación:** posición, estático, dinámico, rodillas, talones, salto, manual,
  pedal, atrapa, lanza, recepciona (l por cada prueba, con observación).
- **Postura:** vistas anterior, lateral y posterior (t, con imagen o dibujo).
- **Fuerza y arcos de movilidad (AMA):** tabla por articulación (hombro, codo, antebrazo, muñeca,
  manos, dedos, cadera, rodillas, tobillos, columna, abdomen, tronco) con fuerza de 0 a 5 y AMA
  completo, disminuido, mínimo o ausente (tr, n, l).
- **Firma:** no se ve firma en la hoja (pendiente de revisar al final de la hoja).

### FO-GESR-1009 Evaluación ocupacional
- **Encabezado:** número de ficha, fecha (t, f); nombre, fecha de nacimiento, número de
  identificación, tenencia de documento (sn), libreta militar (sn), edad (t, f, n).
- **Historia académica:** primaria y secundaria terminadas (sn), último grado (t), institución
  (t), certificado (sn), tipo de formación (t), interés de formación (t largo).
- **Historia laboral:** tabla o bloques repetidos por empleo: empresa, cargo, tipo de vinculación,
  tiempo, funciones (tr).
- **Otros estudios:** tabla de estudios con institución, año, aprobado y certificado (tr).
- **Habilidades y competencias:** 15 habilidades (atención, memoria, trabajo en equipo, lectura,
  escritura, manejo del dinero, etc.) con nivel bajo, medio o alto (tr, l).
- **Diagnóstico ocupacional, diagnóstico médico y recomendaciones:** t largo.
- **Firma:** nombre del profesional y registro profesional, si aplica (fi).

### FO-GESR-1340 Evaluación del área de deportes
- **Encabezado:** componente (t), fecha (f), nombres y apellidos (t), sexo (l, H/M), cédula, ficha,
  fecha de nacimiento (t, f).
- **Bloques con «especificaciones»:** antecedentes médicos personales, hábitos nocivos, actividades
  del área en las que participa, actividades de tiempo libre y ocio, valoración físico-deportiva,
  preferencias deportivas (t largo cada uno).
- **Actividad física:** horas a la semana (n).
- **Observaciones generales:** t largo.
- **Firma:** no se ve firma en la hoja.

### FO-GESR-977 Evaluación de discapacidad
- **Componente y ficha:** componente (l), número de ficha (t).
- **Información personal:** primer y segundo nombre, primer y segundo apellido (t), sexo (l),
  fecha de nacimiento y edad (f, n), escolaridad (l, 8 niveles), documento (l, 10 tipos, y número, t).
- **Diagnóstico:** cognitiva, trastorno mental, física, sensorial, otra (l, t) y observaciones.
- **Adherencia al sistema:** completa, parcial o no se adhiere (l).
- **Dimensión I, habilidades intelectuales:** 10 subáreas (razonamiento, planificación, solución de
  problemas, atención, motivación, percepción, memoria, gnosias, habilidad numérica, orientación
  en tiempo y espacio), cada una con varias preguntas SÍ / NO y observaciones (sn, t).
- **Dimensión II, comportamiento adaptativo:** lenguaje (comprensión, expresivo, problemas del
  lenguaje, lenguaje hablado), escritura (etapa, vías, legibilidad, errores), lectura (fluidez,
  errores), reglas y normas (disfemia, logorrea, ecolalia, seseo, etc.) con SÍ / NO (sn, l).
- **Firma:** fecha de realización y profesional de educación especial (f, fi).
- No revisé en detalle la dimensión II completa; la lectura llegó a sus títulos y cuadros de
  respuesta. Pendiente, si hace falta más detalle.

### FO-GESR-990 Plan de tratamiento
- **Aviso de privacidad y autorización:** texto legal sobre el tratamiento de datos personales
  (Ley 1581 de 2012 y Decreto 0268 de 2025) (texto fijo).
- **Encabezado:** fecha de inicio del plan y de ingreso al componente (f), nombre, cédula, fecha
  de nacimiento (t, f), escolaridad (t), tiempo en calle (t), sustancia preferente (t).
- **Bloque por área** (trabajo social, psicología, ocupacional, deportes, neuropsicología, nutrición,
  fisioterapia, salud, educación): fecha de elaboración (f), diagnóstico (t largo), seguimiento a
  estrategias (t), estrategias a seguir (t). Son 9 bloques iguales.
- **Factores de riesgo y de protección:** cada uno con logros (t).
- **Componente que elabora:** (t).
- **Firmas:** trabajador social, psicólogo, profesional de área ocupacional, nutricionista,
  profesional en deportes, auxiliar o profesional en salud, fisioterapia, educador o pedagogía,
  neuropsicología, coordinador, usuario (fi, 11 firmas).

### FO-GESR-1741 Indicadores de logro
- **Encabezado:** nombre completo y número de documento del usuario (t).
- **Tabla de indicadores (hoja principal):** componente, etapa, duración, peso porcentual de la
  etapa, nivel de cumplimiento del usuario (%), indicador de logro, evaluación de cumplimiento (n),
  fecha de inicio y fin, observaciones (tr con cálculo). Tres componentes en la misma hoja:
  resignificación (3 etapas de 30, 30 y 40 %), resocialización (5 etapas de 20 % cada una) y
  seguimiento al egresado (1 indicador).
- **Reglas escritas en el formato:** para egresar de resignificación, 70 % como mínimo, con al
  menos 20 %, 20 % y 30 % en cada etapa; para pasar a resocialización, 45 % de los logros de
  resignificación. En resocialización, el paso a la etapa siguiente exige 14 % como mínimo.
- **Totales:** por componente (n).
- **Observaciones y firma:** recomendaciones generales (t), nombre y firma del profesional (fi).

### FO-GESR-985 Seguimiento y evolución (hoja de dos bloques)
- **Datos del usuario:** nombre completo, número de identificación, número de ficha (t).
- **Tabla de evolución:** fecha y hora (f, hora), área o componente (l o t), observaciones y nombre
  del funcionario (t largo, fi). Se repite la tabla en el mismo papel.
- **Nota aclaratoria:** los funcionarios del área educativa no requieren registro profesional, pero
  deben dejar constancia de su concepto.

### FO-GESR-1633 Registro diario de medicación (2 hojas: registro y «hoja de oficio»)
- **Encabezado:** nombre del usuario, identificación, servicio, número de historia clínica (t);
  mes y año (f).
- **Cuadrícula:** por cada medicamento, presentación (t), vía (t) y turno (mañana, tarde, noche)
  con una casilla por día del 1 al 31 (tr, 3 filas por medicamento). En la «hoja de oficio» se
  añaden otras atenciones (dextrómetro, curaciones grandes, «otra atención»).
- **Firmas:** nombre del profesional o auxiliar, por día (fi).

### FO-GESR-1742 Registro diario de móviles
- **Encabezado:** móvil, año, mes (t, f).
- **Tabla diaria:** día, hora, nombre del usuario, reportado por, remitido a, observaciones (tr,
  una fila por persona). Tiene 22 filas, una por día.

### FO-GESR-987 Actividades (grupal)
- **Encabezado de la actividad:** fecha, componente, lugar, hora (f, t), tipo de atención (l),
  temática (t).
- **Cuerpo:** objetivos, descripción de la actividad, recursos, logros, oportunidades de mejora (t largo).
- **Asistentes:** tabla de unas 70 filas: número, nombres y apellidos, número de identificación,
  firma u observación (tr).
- **Cierre:** número de asistentes (n), nombre del funcionario (fi).

### FO-GESR-1363 Registro de sensibilización de la comunidad (Word antiguo, 15 columnas)
- **Encabezado:** fecha, barrio, comuna, responsable (f, t, t).
- **Tabla de contactos (30 filas):** número; tipo de contacto (l: institución, negocio, residente,
  otro); tipo de documento (l); número; nombres; apellidos; edad; sexo (H/M); nombre del negocio
  o institución; dirección; población LGBTIQ (sn); desplazado (sn); etnia (l: afro, indígena,
  rom, raizal, mestizo); firma.

### FO-GESR-1803 Registro de usuarios (Excel, con hojas ocultas)
- **Hoja principal (una fila por persona):** ficha, nombres y apellidos, sexo, fecha de nacimiento,
  edad, cédula, código SIBIS-SGSSS, fecha de ingreso, fecha de actualización, clasificación,
  observaciones, observaciones del componente (citas, comunicados, situación) (tr).
- **Hoja oculta «equivalencia de colores»:** qué significa cada color de la base de datos general
  (fallecido, datos de identificación inconsistentes, habitante en calle joven en casa de acogida,
  diagnóstico de tuberculosis con alerta epidemiológica, adulto mayor recurrente, necesidades
  especiales).
- **Hoja oculta sin título:** una tabla de números sin rótulo; no la revisé en detalle.

### FO-GESR-1806 Remisión UPSE
- **Tipo de remisión:** interna de proyecto o interna de unidad (l).
- **Datos de la persona remitida:** tipo y número de documento (l, t), nombres (t), sexo (l), fecha
  de nacimiento y edad (f, n), orientación sexual y identidad de género (l), nacionalidad (l con
  «otra»), dirección, barrio, teléfono (t), comuna o corregimiento, zona, estrato (l, t), puntaje
  y ficha SISBÉN (n, t), EPS y régimen (t, l), red de apoyo y su teléfono (t).
- **Motivo de atención:** condiciones físicas, mentales, aptitudes y actitudes (t largo).
- **Institución destino:** institución, servicio, dirección, teléfonos, profesional y cargo (t).
- **Motivo de la remisión:** criterios que cumple la persona (t largo).
- **Quien remite:** nombre, cargo, fecha (fi, f).
- **Seguimiento:** sí o no, con observaciones (sn, t).

### FO-GESR-1883 Encuesta de satisfacción
- **Encabezado:** fecha, quien diligencia (opcional), componente (f, t, l).
- **Preguntas:** tabla de afirmaciones con CUMPLE / NO CUMPLE, en tres grupos para resocialización
  (atención psicosocial, acciones para la resocialización, acciones para la inclusión social) y dos
  para seguimiento al egresado (sn).
- **Observaciones:** tabla de pregunta y observación, y sugerencias (t).

### FO-SECI-030 Hoja de vida del servicio (catálogo, no es para una persona)
- **Identificación:** nombre del servicio y propósito (t largo).
- **Requisitos y documentos:** por cada modalidad (atención básica, re-significación,
  albergue, altas necesidades de apoyo, discapacidad, resocialización, seguimiento) (t largo).
- **Pasos para el beneficiario y para la entidad** (t).
- **Fecha de ejecución:** cualquier fecha, fechas específicas, fechas especiales (l).
- **Lugar de prestación:** sedes por modalidad (t).
- **¿A quién va dirigido?:** 14 poblaciones (adulto, adulto mayor, cabeza de familia, desplazado,
  étnicos, infancia, juventud, fuerza pública, discapacidad, víctima, otra) y 4 tipos de
  organización (sn, con X).
- **Normatividad:** leyes, decretos y acuerdos aplicables (t largo).
- **Recursos:** ordinarios y de presupuesto participativo; si es viable priorizar; si se ha ejecutado
  con presupuesto participativo (sn).
- **Observaciones de la entidad:** dependencia, dirección y horario de atención (t).

---

## 3. Cruce con Documenta

Comparación con la spec de **DOC-26** (`documentacion/specs/usuarios-hc/spec.md`: ficha,
identificación y caracterización) y **DOC-27** (`documentacion/specs/ingresos-y-egresos-hc/spec.md`:
ingreso y egreso).

### 3.1 Lo que ya existe y se cruza con DOC-26 y DOC-27

| Tema | Formato | DOC-26 / DOC-27 | Diferencia |
|---|---|---|---|
| Identificación: tipo y número de documento | 1197, 1806, 977, 992, 1362, 989 | DOC-26 tiene 9 tipos (CC, TI, CE, PPT, PEP, PAS, RC, Sin documento, Otro) | Los formatos tienen más tipos: NUIP, NIT, NIP, DNI, CV, AN, SD, NT, SALVOCONDUCTO. TI y RC están en DOC-26 pero no en 1197 |
| Número de ficha | 1009, 1197, 1340, 1362, 977, 992, 985, 1741 | DOC-26: número de ficha con regla de formato | El formato lo pide en casi todas las hojas. Coincide con la idea |
| Nombres y apellidos | Casi todos | DOC-26: nombre completo y primer nombre obligatorio | Coincide |
| Fecha de nacimiento y edad | Casi todos | DOC-26: edad calculada a partir de la fecha | Coincide |
| Sexo | 1197, 1362, 1340, 977, 1806, 1363, 1803 | DOC-26: F, M, NB, T | 1197 usa «hombre» y «mujer», no F/M; 1340 usa H/M |
| Orientación sexual | 1197, 1806 | DOC-26: 7 opciones | 1197 tiene otras opciones (lesbiana, gay, travesti…). DOC-26 no tiene «lesbiana» ni «gay» |
| Identidad de género | 1197, 1806 | No existe en DOC-26 | **Nuevo** |
| Etnia | 1197, 1363 | No existe en DOC-26 | **Nuevo** (1363 tiene «mestizo» y 1197 no) |
| Escolaridad | 1197 (último nivel, varias opciones), 992 (9 niveles), 977 (8 niveles), 1009 | DOC-26: 7 opciones (primaria, secundaria, bachiller, técnico, tecnólogo, profesional, ninguno) | Tres listas distintas. DOC-26 es la más corta |
| Sustancias de impacto | 1197 (38 sustancias con frecuencia y vía), 989, 992 | DOC-26: 9 opciones | El formato es mucho más largo |
| Tiempo en calle | 1197 (rangos), 992 (texto libre) | DOC-26: años, meses y semanas, cada uno por separado | 1197 usa rangos (menos de 15 días, de 1 a 5 años…). Otra forma de medir |
| Red de apoyo | 1197 (contactos y frecuencia), 992 (tipo de apoyo), 1806 (nombre y teléfono) | DOC-26: sí o no, y nivel de apoyo | El formato guarda nombres y teléfonos de contactos. DOC-26 no |
| Clasificación | 1197: habitante DE calle, habitante EN calle, riesgo | DOC-26: habitante EN calle, habitante DE calle, riesgo, sin clasificación, matrícula en resocialización, pendiente | **Contradicción de nombre:** DOC-26 tiene «en» y «de» como dos opciones aparte. El formato los describe como dos definiciones distintas (ver §5) |
| Comuna o corregimiento | 1197, 1806 | DOC-26: lista de comunas 1 a 16 y corregimientos 50 a 90 | Coincide |
| EPS | 1197 (EPS y régimen), 1806 (EPS libre) | DOC-26: lista de EPS, sin régimen | El formato pide el régimen: **falta en DOC-26** |
| Código SIBIS | 1803 | No existe | **Nuevo** |
| Tipo de discapacidad | 1197 (incluye «Múltiple»), 977 (categorías diferentes), 992 | DOC-26: 8 opciones y **sin «Múltiple»** | **Contradicción:** 1197 tiene «Múltiple». DOC-26 dice que no hay opción «Múltiple» |
| Diagnósticos | 1197 (lista de condiciones de salud con SÍ / NO), 989, 1413 | DOC-26: CIE-10 de SISPRO | El formato usa una lista corta de condiciones, no CIE-10. Son dos enfoques |
| Fecha de ingreso al Sistema | 1197 (fecha de diligenciamiento), 1803 (fecha de ingreso) | DOC-26: fecha de ingreso al Sistema | Coincide en concepto |
| Ingreso a una estadía | 1197 (ficha completa) | DOC-27: sede, fecha y hora, componente de procedencia, diagnósticos, foto | El formato no tiene sede ni componente de procedencia. DOC-27 tampoco tiene la mayoría de los campos del formato (ver abajo) |
| Procedencia | 1197 (municipio, comuna, barrio de procedencia) | DOC-27: componente de procedencia y comuna solo con «Intervención calle» | El formato pide barrio y municipio de procedencia. **Falta en DOC-27** |
| Orientación al ingreso | No aparece en 1197 | DOC-27: orientada, desorientada, no valorada | Solo en DOC-27 |
| Condiciones al ingreso | 1197 (condiciones de salud, SPA, hábitos) | DOC-27: varias condiciones (lista propia) | Parecido en intención, distinto en lista |
| Foto | 1197 (no tiene) | DOC-27: foto al ingreso y al egreso | Solo en DOC-27 |
| Declaración y firma del ciudadano | 1197 | No aparece | **Nuevo** (la declaración de voluntariedad) |
| Motivo de egreso | No aparece | DOC-27: 10 motivos | Solo en DOC-27. No está en los formatos |

### 3.2 Lo que se repite entre formatos (diseño común)

- **Encabezado:** código del formato, nombre y versión (casi todas las hojas). Con número de
  ficha y fecha en la mayoría.
- **Bloque de identificación:** nombres, documento, fecha de nacimiento, sexo y número de ficha
  (aparece en la mayoría de los formatos por persona, con variaciones).
- **Firma del profesional:** «nombre del profesional» y, en algunos, «registro profesional (si aplica)».
- **Tabla de días o de filas:** cuadrícula de 31 días (1633, 1742), lista de asistentes (987),
  contactos (1363), revisiones (989), composición familiar (992), indicadores (1741).
- **Campos largos de observación:** en casi todos.

### 3.3 Lo que es nuevo para Documenta

- **Historias clínicas por disciplina:** psicología (1362), nutrición (989), fisioterapia (1413),
  ocupacional (1009), deportes (1340) y trabajo social (992). Documenta hoy solo tiene caracterización
  y estadías. Estas hojas traen diagnósticos y datos de salud por disciplina.
- **Plan de tratamiento por áreas** (990), con nueve áreas y once firmas.
- **Indicadores de logro** (1741): porcentajes, pesos por etapa y reglas de paso (70 %, 45 %, 14 %).
  Hay que decidir si el sistema calcula o solo guarda.
- **Medicación diaria** (1633): cuadrícula por día y turno. Es dato clínico y de seguridad.
- **Evolución** (985): la «evolución» es lo que más se repite en el día, con fecha, hora, área y
  funcionario.
- **Actividades grupales con asistencia y firma** (987) y **encuesta de satisfacción** (1883).
- **Registro de sensibilización** (1363) y **registro diario de móviles** (1742): registros
  operativos, con datos de terceros (instituciones, negocios y personas de la calle).
- **Evaluación de discapacidad** (977): dimensiones con SÍ / NO, más detallada que la discapacidad de DOC-26.

### 3.4 Lo que se solapa con otra función de Documenta

- **Remisión UPSE** (1806) se parece a las **derivaciones** que ya existen. Hay que decidir si
  el formato es la misma cosa o algo distinto.
- **Registro de usuarios** (1803) es el listado de usuarios que ya existe en DOC-26
  (búsqueda y listado). El código SIBIS y la clasificación de colores son lo que falta.

---

## 4. Qué tienen en común y qué tan distinta es la impresión

### 4.1 Para un diseño reutilizable

1. **Encabezado fijo**: código, nombre del formato, versión y fecha. Hoy el código tiene
   variaciones de forma («FO-GESR- 1197», «Cód-FO-GESR-1741»). Conviene guardar el código y la
   versión como datos (en la configuración del formato), no escribirlos en la plantilla.
2. **Bloque de identificación repetido**: un bloque común (nombres, documento, fecha de nacimiento,
   sexo, ficha) para todos los formatos por persona. Se llena una vez y se imprime en cada hoja.
3. **Firmas**: una o varias firmas con nombre, cargo y registro profesional opcional. Algunos
   formatos tienen 11 firmas (990); otros, 1 (1362) o ninguna (1340, 1413).
4. **Tablas repetibles**: tres tipos: grilla por día y turno (1633, 1742), lista de filas con
   nombre y firma (987, 1363), y tabla de campos con SÍ / NO (977, 989, 1883).
5. **Campos de texto largos**: diagnóstico, observaciones, historia.
6. **Listas de opciones con sí o no**: se repiten con poca variación; conviene una sola lista
   de opciones en la configuración (lo que el proyecto ya hace con `Componente::REGLAS`).

### 4.2 Qué tan distinta es la impresión

- **Word (docx):** casi todos usan una tabla de una columna que ocupa la página, con campos
  como líneas de guiones bajos. Eso se parece entre sí. Son los más fáciles de reproducir.
- **Excel (xlsx):** cada hoja es una cuadrícula con su propio tamaño, sus combinaciones de
  celdas y sus casillas. Es lo más difícil de reproducir exacto. El 1197 tiene 4 hojas y
  convenciones; el 1741 tiene 2 hojas, con cálculos de porcentajes.
- **Excel antiguo (xls):** 977, 985 y 1633. El 1633 tiene una «hoja de oficio», con otro tamaño.
- **Catálogo (SECI-030):** una hoja de texto con recuadros, distinta de todas.
- **Lo que no medí:** márgenes, orientación (vertical u horizontal), tipografía, tamaño de hoja
  y casillas. Para que la impresión coincida exacta hay que medirlo con los archivos
  originales antes de hacer la spec de impresión.

---

## 5. Propuesta de prioridad y preguntas abiertas

### 5.1 Antes de cualquier spec: contradicciones que hay que resolver

Estas no cambian una regla todavía, pero cambian lo que se construye. Conviene resolverlas
antes de escribir specs de formularios:

1. **Tipos de documento:** DOC-26 tiene 9; los formatos tienen 15. ¿Cuál lista vale?
2. **«Múltiple» en discapacidad:** el FO-GESR-1197 lo tiene; DOC-26 dice que no hay. ¿Cuál vale?
3. **Clasificación «en» y «de» calle:** DOC-26 las trata como dos opciones; el formato las
   describe como dos definiciones que se excluyen. ¿Cuál es la regla?
4. **Sustancias y escolaridad:** el formato tiene listas más largas que DOC-26. ¿Se amplía DOC-26?
5. **Versiones:** el FO-GESR-1197 dice V9 en la portada y V8 en las hojas 2 a 4. El FO-GESR-1741
   dice V13 en la hoja principal y V12 en «Seguimiento». ¿Qué versión se imprime?

### 5.2 Propuesta de prioridad

| Prioridad | Qué | Por qué |
|---|---|---|
| 1 | **Seguimiento y evolución (FO-GESR-985)**, junto con el **registro de actividades (987)** y el **registro diario de móviles (1742)** | Son formatos diarios y de todas las áreas. Son tablas simples de fecha, hora, área y firma, sin cálculos. Sirven para probar la plantilla de impresión y el bloque de identificación. Riesgo bajo |
| 2 | **Registro diario de medicación (FO-GESR-1633)** | Se llena cada día y tiene alto riesgo de error clínico. Hay que definir quién puede escribir y quién corrige. Es una decisión de seguridad. Riesgo alto de datos |
| 3 | **Historias clínicas por disciplina** (1362 psicología, 989 nutrición, 1413 fisioterapia, 1009 ocupacional, 1340 deportes) | Son el grueso de lo nuevo. Se pueden hacer como una plantilla con secciones y firma. Hay que definir acceso por área (datos de salud) |
| 4 | **Plan de tratamiento (990)** y **valoración socio-familiar (992)** | Dependen de las historias de cada área y de la caracterización de DOC-26. Son los más largos |
| 5 | **Indicadores de logro (1741)** | Tiene reglas de cálculo (70 %, 45 %, 14 %). Antes hay que confirmar las reglas con la PO |
| 6 | **Ficha de ingreso (1197)** | Cruza con DOC-26 y DOC-27 en casi todos sus campos. Conviene ajustar DOC-26 y DOC-27 antes de hacer una spec nueva |
| 7 | **Remisión UPSE (1806)**, **encuesta (1883)**, **sensibilización (1363)**, **evaluación de discapacidad (977)** | Hay que confirmar si la remisión es una derivación existente. La encuesta y la discapacidad son menos urgentes |
| — | **Catálogo del servicio (SECI-030)** y **registro de usuarios (1803)** | No son formularios de evolución. El 1803 ya tiene equivalente en DOC-26 |

### 5.3 Preguntas abiertas para la PO

1. ¿Qué formato de evolución se usa primero? ¿Diario por área (985) o por historia completa?
2. ¿La impresión tiene que ser idéntica al papel (mismos márgenes, misma hoja, mismas casillas)
   o basta con el mismo contenido y orden? Hace falta un original medido para la spec de impresión.
3. ¿Qué versión de cada formato vale? ¿Se actualiza el número cuando cambia el formato?
4. ¿Quién firma cada formato? ¿La firma es manuscrita (se imprime y se escanea) o digital?
   ¿El registro profesional es obligatorio?
5. Frecuencia: los formatos de historia clínica, de valoración y de discapacidad no dicen cuándo se
   llenan. ¿Al ingreso, cada cierto tiempo o al egreso?
6. ¿Qué área puede ver cada formato? Los formatos traen diagnósticos, medicación, identidad de
   género y condición de discapacidad.
7. ¿La medicación (1633) la registra solo personal de salud o también auxiliares? ¿Quién corrige
   un error de un día ya registrado?
8. ¿Los indicadores de logro (1741) los calcula el sistema o solo se guardan? Las reglas de paso
   están escritas en el formato. ¿Son las vigentes?
9. ¿La remisión UPSE (1806) es lo mismo que una derivación de Documenta?
10. ¿El registro de sensibilización (1363) y el de móviles (1742) guardan datos de personas que
    no son usuarios? ¿Qué privacidad aplica?
11. ¿Hay formatos que van a dejar de usarse? Por ejemplo, el 1803 y el 1197 tienen dos versiones.

---

## 6. Revisión de la extracción

- Se leyeron los 19 archivos: 8 Word, 5 Excel, 3 Excel antiguo (xls) y 3 Word antiguo (doc). Los
  tres Word antiguos se convirtieron solo en copias de trabajo, que se borraron al terminar.
- Lecturas parciales: 1413 (la hoja tiene más filas de reflejos y AMA que no se detallaron),
  977 (dimensión II solo hasta sus títulos y cuadros), 1803 (encabezados y hoja oculta sin valores),
  1633 y 985 (filas repetidas, sin todos los valores).
- No se copió ningún dato personal. Los nombres de campos son los del formato.
