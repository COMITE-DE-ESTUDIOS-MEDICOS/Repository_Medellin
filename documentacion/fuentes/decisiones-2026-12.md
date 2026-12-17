# Decisiones de diciembre de 2026

> Registro de lo que Edwar decidió en las sesiones de desarrollo con Claude. **Lo transcribió
> Claude a partir de las conversaciones: Edwar debe revisarlo** y corregir lo que no refleje
> bien lo decidido.

## Habitante de Calle

**D-31 · Sedes reales por componente (respuesta parcial a DOC-27 PA-01).** Edwar entregó la
lista de componentes de Habitante de Calle con sus sedes y cupos (tabla y mensaje del
2 de diciembre):

| Componente | Sede | Dirección | Cupos |
|---|---|---|---|
| Centros de Atención Básica (Básica) | Centro 24 Horas | Calle 57B # 52 - 99, Candelaria | Sin dato |
| Centros de Atención Básica (Básica) | Diagnóstico y Derivación | Carrera 60 # 48 - 37, Barrio Triste | Sin dato |
| Centros de Atención Básica (Básica) | Transitorio San Juan | Calle 44 # 46 - 15, Candelaria | Sin dato |
| Estabilización | Buenos Aires | Calle 45 # 22A - 67, Buenos Aires | 150 |
| Resignificación | Santa Elena | Cra. 6a # 55H - 138, Santa Elena, Medellín | 150 |
| Atención y Cuidado | San Cristóbal | Sin dato | 300 |
| Intervención calle | — | — | — |
| Resocialización | — | — | — |
| Albergue | — | — | — |
| Altas necesidades de apoyo | — | — | — |
| Reducción de riesgos y daños | — | — | — |

- Resignificación «aguanta tenerlo mapeado»: es otro componente con sede y cupos, además de
  Básica y Estabilización.
- Falta: los cupos de las tres sedes de Básica, la dirección de San Cristóbal y la fecha
  «vigente desde» de cada capacidad. Los componentes sin sede no reciben personas en sede por
  ahora.
- **Idea para la analítica (DOC-28):** cuando una persona sale de una sede (egreso o
  fallecimiento) se libera un cupo; el tablero debería mostrar los cupos disponibles por sede.
  *(2 de diciembre)*

**D-32 · DOC-30 Cierres aprobada con las propuestas.** Edwar aprobó la spec de cierres de
periodo (v0.2) aceptando la propuesta de cada pregunta abierta, PA-01 a PA-14. *(2 de diciembre)*

**D-33 · Fotos del Excel de derivaciones como enlaces.** En «Descargar Excel» de Derivaciones
(no el ZIP), las fotos dejan de ir dentro de la celda y van como enlace a Documenta, que solo
abre quien tiene acceso al sistema y permiso de ver la derivación. El soporte en PDF sigue con
el enlace firmado de 30 días. El enlace abre la foto, no la ficha. Supervisión y Seguridad CCTV
no cambian. Cambia RN-36. *(4 de diciembre)*

**D-34 · Reunión con la PO de Inclusión Social (4 de diciembre).** Lo que Edwar entendió y
confirmó el 7 de diciembre:

- **Básica no lleva módulos por ahora.** Funciona en el CISP de la secretaría. En Documenta
  solo importa como **trazabilidad**: de qué lugar de atención de Básica viene cada persona
  de Usuarios HC (Centro 24 Horas, Diagnóstico y Derivación, Transitorio San Juan; D-31).
- **Foto al ingresar.** Es importante que la persona tenga foto cuando se le registra un
  ingreso, tomada con la cámara o subida como archivo.
- **Contraseña personalizada.** Authentik entrega una contraseña inicial genérica; cada
  persona debe poder ponerse una propia desde Documenta para entrar. El inicio de sesión
  sigue con Authentik, sin Google.
- **Un módulo de cupos para Estabilización, Resignificación y Atención y cuidado**, con sus
  sedes Buenos Aires, Santa Elena y San Cristóbal. Renombrar Estabilización a «Cupos» queda
  solo como propuesta.
- Usuarios HC: solo el primer nombre es obligatorio; el tiempo en calle pasará a un selector
  con los rangos de la alcaldía cuando lleguen.
- **Cargo del usuario por lista.** Guardar los cargos de cada componente (empezando por
  Estabilización, que enviará la PO) y usarlos en el desplegable de cargo del formulario de
  usuario. Edwar lo pidió el 7 de diciembre: «dependiendo de los cargos creados en cada
  componente salga un select al crear el usuario para darle ese cargo».
- Specs entre Edwar y José. *(4 y 7 de diciembre)*

**D-35 · DOC-35 Contraseña personalizada y DOC-27 v1.2 aprobadas con las propuestas.** Edwar
aprobó las dos specs aceptando la propuesta de cada pregunta abierta. *(7 de diciembre)*

- **DOC-35 (v1.0).** Precisiones: las personas que ya tienen acceso hoy **no** quedan marcadas
  para cambiar la contraseña; la marca se pone sola al crear una cuenta en Authentik y, en
  adelante, la pone Coordinación con «Pedir cambio de contraseña» (PA-10). La contraseña genérica
  la pone Edwar en Authentik, siempre con cambio obligatorio y distinta por tanda (PA-02).
  Reautenticación reciente en Authentik, 10 minutos (PA-11). Una llave para local y Pruebas y otra
  distinta para Producción; las cuentas de servicio, con un solo permiso. PA-09 sigue siendo
  condición antes de Producción. Cambian RN-03 y DOC-22.
- **DOC-27 (v1.2).** PA-12 a PA-19 con su propuesta: Básica sin módulos (tampoco Usuarios HC;
  RN-49 se reescribe); el lugar de atención básica es obligatorio; foto en todo ingreso, con «No
  se pudo tomar la foto» y motivo; la foto pasa a la ficha solo si no tiene foto, con motivo
  puesto por el sistema; el «módulo de cupos» es este módulo; la foto de ingreso deja de ser
  recorte del 15/12; la de egreso no cambia. PA-17 (Ley 1581) sigue bloqueando Producción.
  Cambian RN-13, RN-49, RN-55 y RN-56; nuevas RN-69 y RN-70; se ajustan DOC-25 y DOC-26.

