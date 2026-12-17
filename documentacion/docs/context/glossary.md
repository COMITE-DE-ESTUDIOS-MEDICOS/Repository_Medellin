# Glosario

> Un término, un significado. Si el código usa otro nombre, va entre paréntesis.

| Término | Significado |
|---|---|
| **Dependencia** | Unidad del Comité que usa Documenta con sus propios datos (Inclusión Social; Salud Mental, inactiva). Nada se ve entre dependencias |
| **Componente** | Programa dentro de una dependencia: Calle, Básica, Estabilización. Tiene sus reglas de turno, cargos y catálogo, y desde DOC-25 **sus módulos**: cada usuario pertenece a uno y ve solo sus módulos y sus datos (`componentes`, RN-01, RN-49) |
| **Módulo** | Parte de Documenta que un componente usa o no: Documentos, Turnos, Derivaciones, Supervisión, Seguridad CCTV, y los de Habitante de Calle (Usuarios HC, Ingresos y egresos). Calle nace con los cuatro primeros y los demás sin ninguno; el superadministrador enciende **Usuarios HC** (DOC-26) e **Ingresos y egresos** (DOC-27, un módulo aparte; `ingresos_egresos`) en Estabilización, Resignificación y Atención y Cuidado. Básica no tiene módulos (RN-69). Los decide solo el superadministrador (`componentes.modulos`, `Componente::MODULOS`, RN-49, DOC-25) |
| **Nodo** | Equipo o zona de un componente (Nodo 1…). Puede tener centro y radio para saber si una marca quedó lejos (`nodos`) |
| **Punto crítico** | Lugar de la calle que se cubre en un turno (Parque Bolívar, Terminal del Norte…), con enlace al mapa (`puntos_criticos`) |
| **Persona de campo** | Quien trabaja en la calle y se identifica solo con su cédula; no tiene cuenta (`colaboradores`) |
| **Usuario** | Quien entra a Documenta con cuenta (`users`). El documento de origen de Habitante de Calle lo llama «Funcionario». Desde DOC-25 pertenece a un componente en cada dependencia, salvo con rol Administración (`dependencia_usuario.componente_id`) |
| **Coordinador líder** | Quien tiene el rol **Administración**: no pertenece a ningún componente, trabaja todos los de la dependencia (elige en el menú en cuál está parado) y da los permisos. No es un rol ni una marca aparte. El documento de origen lo llama «Coordinador general» (RN-50, DOC-25) |
| **Usuario HC** | Habitante de calle atendido en un componente con el módulo (Estabilización, Resignificación y Atención y Cuidado; Básica no tiene el módulo). Su módulo es «Usuarios HC» (DOC-26). No es un usuario con cuenta ni una persona de campo (`usuarios_hc`, RN-52) |
| **Ficha** | El registro único de un Usuario HC en la dependencia: identificación, foto, estado vital y componente de registro. Nada se borra de ella (RN-52, RN-55) |
| **Caracterización** | Datos de salud y de situación social de un Usuario HC (EPS, diagnósticos, sustancias, discapacidad, tiempo en calle…). Es opcional: vacío es «no informado». La ven solo los componentes que conocen a la persona (RN-54, RN-56) |
| **Estado vital** | Si el Usuario HC está **viva** o **fallecida**. Cambiarlo es una corrección con motivo y queda en el historial (`estado_vital`). Al marcar «fallecida» se pide la causa de fallecimiento (v1.3) |
| **Causa de fallecimiento** | Texto libre (hasta 500 caracteres; «No se conoce» si no se sabe) que se pide al marcar «Fallecida» desde la ficha. Es un dato de salud: la ven quienes ven la caracterización, no Lectura. Volver a «viva» la quita (v1.3, por ratificar por Edwar; RN-55, RN-56) |
| **Componente de registro** | El componente donde se creó la ficha (para el coordinador líder, el que tenía elegido). No cambia al editarla (`componente_registro_id`, RN-52) |
| **Identidad anterior** | Nombre, documento o número de ficha que se corrigió. Sigue sirviendo para buscar y lleva a la ficha vigente (`usuario_hc_identidades`, RN-53) |
| **Sede** | Lugar de un componente donde se recibe a los Usuarios HC (Centro 24 Horas, Buenos Aires…). Tiene nombre, estado (activa o inactiva) y capacidad. No es un nodo ni se borra: se desactiva, y solo si no tiene personas dentro. La maneja solo el superadministrador (`sedes`, RN-59, DOC-27) |
| **Capacidad** | Número de cupos de una sede, de 1 a 99.999, con la fecha desde la que vale. Cada cambio pide motivo y conserva los anteriores. Al alcanzarla o pasarla se avisa, pero se deja guardar (`sede_capacidades`, RN-59) |
| **Estadía** | El periodo que un Usuario HC pasa en una sede, de su ingreso a su egreso. Estados: activa, egresada y anulada. Una persona tiene a lo más una activa en toda la dependencia (`estadias`, RN-57) |
| **Ingreso** | Cuando la persona llega a una sede; abre la estadía. Su fecha y hora las escribe quien registra, al minuto y sin sugerencia (RN-57, RN-58) |
| **Egreso** | Cuando la persona sale de la sede, con su motivo (evasión, reintegro familiar, derivación, traslado de sede, fallecimiento…); cierra la estadía. Derivar o trasladar no crea el ingreso en el destino: lo registra quien recibe (RN-57, RN-61) |
| **Reabrir** | Anular el egreso de una estadía: vuelve a Activa y el egreso queda completo en el historial. Pide motivo y solo Coordinación en adelante; se bloquea si la persona ya tiene otra activa, si habría un cruce o si la sede está inactiva. En el documento de origen se llama «Anular egreso» (RN-60) |
| **Anular** (una estadía) | Invalidar la estadía entera, activa o egresada, con motivo y sin borrar nada: no cuenta en días ni da acceso a la caracterización, y solo se ve con el filtro «Anuladas». Solo Coordinación en adelante (RN-60) |
| **Días de estadía** | Días calendario en que la persona estuvo dentro algún momento, contando el de entrada y el de salida (o hasta hoy si sigue activa), en hora de Colombia. Entrar el 3 a las 11:50 p. m. y salir el 4 a las 12:10 a. m. son 2 días (`Estadia::diasDeEstadia`, RN-58) |
| **Líder** | Usuario con rol Edición que gestiona turnos y derivaciones de su componente o nodo |
| **Documento** | Ficha de un archivo del repositorio; el archivo físico está en sus versiones |
| **Versión** | Cada carga física de un documento. Nunca se sobrescribe (`documento_versiones`) |
| **Inactivar** | Retirar de la vista con motivo, sin borrar. Lo inactivo se puede reactivar |
| **Custodia** | Restricción de una carpeta a un grupo: solo sus miembros la ven y la trabajan (`grupos_custodia`) |
| **Enlace de carga** | Enlace temporal para que alguien de fuera envíe documentos sin cuenta (`enlaces_carga`) |
| **Recepción** | Lo que llega por un enlace de carga, con su cadena de custodia (`recepciones`) |
| **Enlace por cédula** | Enlace o QR de un componente donde las personas de campo se identifican con la cédula. Sirve para **turnos** (`/t/…`), **derivaciones** (`/d/…`) o **Seguridad CCTV** (`enlaces_turno`, columna `tipo`) |
| **Marcación** | Una entrada o una salida. Inmutable: corregir la anula y crea otra (`marcaciones`) |
| **Turno** (de una persona) | Una entrada con su salida |
| **Tipo de turno** | Código de la malla con horario y horas de nómina: N1, N1., T3, N7, T4, C13, AP… (`tipos_turno`, `es_turno = true`) |
| **Ausencia** | Día en que no se espera a la persona: D, VAC, I, P, PNR, F, EVENT (`ausencias`, con un tipo de turno `es_turno = false`) |
| **Malla** | La programación mensual de turnos por persona (hoy en Excel de Calle, F-08) |
| **Turno habitual** | El tipo de turno, punto crítico y días de descanso de siempre de una persona; con eso se la espera |
| **Permanencia** | Tiempo entre la entrada y la salida |
| **Descanso no remunerado** | Lo que se descuenta de la permanencia por tramos (desayuno, almuerzo) |
| **Trabajo real** (horas trabajadas) | Permanencia menos descanso. Es lo que se compara con la jornada |
| **Jornada esperada** | Trabajo neto que debería tener un turno (regla del componente `jornada_horas`) |
| **Tolerancia** | Margen en minutos antes de contar tardanza, turno corto u horas extra |
| **Novedad** (de turno) | Algo que se salió de lo esperado y se valida: tardanza, turno corto, horas extra, sin salida, sin ubicación, fuera de zona, no registró entrada (`novedades_turno`) |
| **Derivación** | Caso que una persona de campo escala (lo pide una entidad: Policía, Línea 123…) y que se debe responder en máximo 3 h. En el Excel heredado se llama «novedad» («quien escala la novedad») (`derivaciones`) |
| **Solucionada** | Derivación que un líder ya respondió; su tiempo quedó detenido |
| **Vencida** | Derivación pendiente que ya pasó la meta de 3 h |
| **Caso CCTV** | Requerimiento de seguridad (cámaras, 123 Telegram, Policía, Espacio público) que la oficina registra con su número CCTV-001 y una persona de campo atiende por su enlace. Sin meta de tiempo (`casos_cctv`, RN-67, RN-68) |
| **Responsable de Seguridad CCTV** | Casilla del usuario (rol Edición o mayor) que le permite registrar, compartir el enlace y cerrar casos de Seguridad CCTV; solo sirve en ese módulo. La marcan Coordinación o Administración (RN-67) |
| **Supervisión** | Visita del Apoyo al control territorial a una dupla de dinamizadores en un punto crítico, calificada de 1 a 5 (`supervisiones`) |
| **Dinamizador** | Persona de campo que atiende un punto crítico, normalmente en dupla; es a quien se supervisa |
| **EPP** | Elementos de protección personal. Al marcar entrada se responde si se recibieron |
| **Evidencia** | Foto con sello de hora y lugar, de un envío, una marcación o una derivación |
| **Sello** | Franja estampada en la foto: hora grande, fecha, dirección y coordenadas (D-01) |
| **Aviso** | Mensaje por la campana a usuarios: de versión, para todos, o enviado por Administración a los componentes que elija (DOC-25) |
| **RN / RFD / RFN** | Recargo nocturno / festivo-dominical diurno / festivo-dominical nocturno (Nómina, F-09) |
