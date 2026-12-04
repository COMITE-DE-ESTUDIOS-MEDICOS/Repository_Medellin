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
