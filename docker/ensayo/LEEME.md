# Documenta sobre PostgreSQL 18: versión de ensayo en Docker

## Qué es
Una copia de Documenta que corre en tu equipo con **PostgreSQL 18** y datos de demostración
inventados. Sirve para recorrerla y ver que todo funciona igual que con MySQL.

**No es producción ni el servidor de pruebas.** No tiene datos reales, ni Authentik, ni
correos. Las contraseñas del compose son de usar y tirar.

## Cómo se abre
Necesitas Docker Desktop encendido. Desde la carpeta del proyecto, en la rama `ensayo/postgresql`:

```
docker compose -f compose.ensayo.yaml up --build
```

La primera vez tarda unos minutos (compila la imagen y siembra los datos). Cuando veas
«Server running», abre **http://localhost:8080**.

Entra con:
- Documento: `1234567890`
- Contraseña: `Cambiar2026`

Si el puerto 8080 ya lo usa otro programa, elige otro: `DOCUMENTA_PUERTO=8090 docker compose -f compose.ensayo.yaml up --build`
(en PowerShell: `$env:DOCUMENTA_PUERTO=8090; docker compose -f compose.ensayo.yaml up --build`).

## Cómo se apaga
- `Ctrl+C` si lo dejaste en primer plano, o `docker compose -f compose.ensayo.yaml down`.
- Los datos se conservan. Al volver a encenderlo todo sigue igual y no se siembra dos veces.

## Cómo se borra todo
`docker compose -f compose.ensayo.yaml down -v` borra la base, los archivos y la llave.
La próxima vez empieza de cero.

## Qué probar
Usa el selector de componente (arriba) para cambiar entre:
- **DEMO · Calle**: Turnos, Marcaciones, Derivaciones (listar y crear), Supervisiones y Seguridad CCTV.
- **DEMO · Básica** y **DEMO · Estabilización**: Usuarios HC e Ingresos y egresos
  (busca «peña» y «pena», «demo120», «chepe»; mira el aviso de capacidad de San Cristóbal).
- Sin componente: Documentos, Carpetas, Usuarios del sistema y Auditoría.

Lo que importa: que ninguna pantalla muestre un error, que las búsquedas con tildes y
mayúsculas encuentren lo mismo que en MySQL, y que guardar y listar funcione.
Si algo falla, anota la pantalla y la hora.

## Detalles técnicos
- Servicios: `db` (postgres:18) y `app` (PHP 8.3, `php artisan serve` en el 8000, publicado en el 8080).
- La llave de la aplicación se genera sola la primera vez y queda en un volumen.
- Los datos de demostración se siembran solo si no hay usuarios.
- Ver los registros: `docker compose -f compose.ensayo.yaml logs -f app`.
