# Piloto local: Documenta en PostgreSQL 18

| | |
|---|---|
| Para | Brandon |
| Pide | Edwar, 2026-12-17 |
| Spec | `spec.md` de esta carpeta (rama `brandondev`) |
| Estado | En curso. El resultado se revisa la semana del 21 de diciembre |

Queremos saber qué pasaría si migramos, incluso en los peores casos. Este piloto no aprueba la
migración ni su fecha, y no toca la entrega del lunes 21.

## Reglas

- Todo en tu equipo, con PostgreSQL 18 en Docker y datos de demostración. **Nunca con una copia de
  producción.**
- Rama `ensayo/postgresql`, sacada de `develop`. No se fusiona ni se le abre PR.
- No uses «Desplegar» en GitHub con esa rama: reemplazaría el sitio de pruebas.
- No te conectes al RDS de AWS.
- No arregles el código todavía. Si necesitas un cambio mínimo para seguir probando, déjalo solo en
  la rama de ensayo y anótalo.

## Ya hecho (diagnóstico del 2026-12-17, v0.3 de la spec)

- [x] Las 65 migraciones corren desde cero.
- [x] Suite completa: 50 de 1.326 pruebas fallan solo en PostgreSQL, por 8 causas.
- [x] Confirmado el fallo de `DerivacionPendiente`, que busca dentro de `notifications.data` (texto).

## 1. Ajustes en la spec (en `brandondev`)

- [ ] Cambiar el número a **DOC-39**, también en `documentacion/README.md`. DOC-35 ya es «Cambio de
  contraseña».
- [ ] En «Fuentes», agregar: «En AWS ya hay un RDS PostgreSQL. El orden de la mudanza (motor primero
  en pruebas, o junto con AWS) lo decide Edwar con el resultado del piloto». Ajustar la PA-01 para
  que diga lo mismo.
- [ ] Las pruebas en GitHub van solo en PR a `main`: ajustar el punto 7, la PA-07, el CA-21 y la
  enmienda al principio VII. Si crees que también hacen falta en `develop`, dejarlo como pregunta.
- [ ] Incluir DOC-37 y DOC-38 en el punto 9 y en el CA-27.

## 2. Migraciones nuevas

- [ ] Probar las dos que llegaron a `develop` el 2026-12-17: `debe_cambiar_password_en_users` y
  `componentes_creado_por_y_borrado`.
- [ ] Repetirlo cuando llegue a `develop` el resto de DOC-37 y DOC-38 (DOC-38 todavía no tiene
  código).

## 3. Recorrido a mano

- [ ] Crear casos de derivación y de CCTV, hacer una carga masiva, atender una derivación y
  desactivar una sede. Anotar qué ve la persona en cada fallo.
- [ ] Reportes y Excel: las mismas cifras en MySQL y en PostgreSQL con los mismos datos.

## 4. Copiar los datos de demostración de MySQL a PostgreSQL

- [ ] **Filas:** la misma cantidad en cada tabla.
- [ ] **Secuencias:** el siguiente id no choca con uno copiado.
- [ ] **Consecutivos:** los códigos DC y CCTV siguen donde iban.
- [ ] **Fechas:** la misma hora de Bogotá antes y después.
- [ ] **Búsquedas con LIKE:** «jose» encuentra «José», y «belen» no se puede crear si ya existe
  «Belén».
- [ ] **JSON guardado como texto:** lista completa de campos, además de `notifications.data`.

## 5. ¿Qué pasa si…? (peores casos, provocados a propósito)

- [ ] 1. La copia se corta a la mitad. ¿Se repite desde cero sin duplicar?
- [ ] 2. Las secuencias quedan atrasadas. ¿Qué ve la persona al guardar?
- [ ] 3. Las horas quedan corridas cinco horas. ¿Cómo se detecta antes de abrir?
- [ ] 4. Las tildes se dañan al copiar («BÃ¡sica»). Ya pasó en una base local.
- [ ] 5. Hay un dato que PostgreSQL no acepta. ¿Se detiene la copia o se pierde sin avisar?
- [ ] 6. Dos personas crean un caso, o la misma sede, a la vez.
- [ ] 7. Una migración falla a la mitad. ¿Cómo queda la base?
- [ ] 8. PostgreSQL se apaga mientras alguien marca turno. ¿Queda algo a medias?
- [ ] 9. Se agotan las conexiones, o entran 400 personas (`turnos:simular-dia`). ¿Va más lento que
  con MySQL?
- [ ] 10. Ya se abrió, hay registros nuevos y toca volver a MySQL. ¿Cómo regresan sin perder ninguno?

## Entrega

Esta tabla, al final de `spec.md`. Incluye también lo que no alcances a probar.

| Qué probé | Qué pasó | ¿Se pierden datos? | Cómo se arregla o se evita | ¿Impide migrar? |
|---|---|---|---|---|
