# Documenta

Repositorio documental centralizado para la dependencia de **Inclusión Social**
(Comité de Estudios Médicos), diseñado desde el inicio para replicarse a otras
dependencias como Salud Mental sin abrir la plataforma a todo el Comité.

**Stack:** Laravel 12 · Blade · Tailwind 4 (Vite) · MariaDB/MySQL o PostgreSQL · almacenamiento local abstraído

Las fotos que entran por un enlace de carga llevan hora y lugar estampados:
cómo funciona, qué se guarda y hasta dónde sirve como prueba está en
[`GEOLOCALIZACION.md`](GEOLOCALIZACION.md). Las convenciones de la capa visual
—responsivo, avatar por rol, cabecera— están en [`INTERFAZ.md`](INTERFAZ.md).

---

## Puesta en marcha

Para armar Documenta de cero en un equipo de desarrollo (Windows con Laragon).
Las órdenes se escriben en la terminal de Laragon (o en `cmd`), dentro de la
carpeta del proyecto y en este orden.

**La base de datos tiene dos caminos.** Lo publicado hoy usa MariaDB y se está
pasando a PostgreSQL (DOC-39). Mientras dure el cambio, sirven los dos: escoge
uno en el paso 3. Todo lo demás es igual.

### 0. Qué tener instalado

- PHP 8.3 con las extensiones `intl`, `zip`, `gd` y `xmlreader`, y la de tu base
  de datos: `pdo_mysql` (camino A) o `pdo_pgsql` (camino B).
- Composer y Node.js (20.19 o posterior, o 22.12 o posterior).
- MariaDB o MySQL (camino A), o PostgreSQL 18 (camino B).

Las extensiones se activan en el `php.ini` (en Laragon: menú → PHP → php.ini),
quitando el `;` de la línea `extension=…`. `php -m` muestra las que están activas.

### 1. Bajar las librerías de PHP

```bash
composer install
```

### 2. Configurar el entorno

```bash
copy /Y .env.example .env
php artisan key:generate
```

`.env` es la configuración de tu equipo, con tus claves: no se sube al repositorio.

### 3. Crear la base de datos

Sigue **solo uno** de los dos caminos.

#### Camino A: MariaDB o MySQL

```bash
mysql -u root -p -e "CREATE DATABASE repository_medellin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php -m | findstr pdo_mysql
```

Si `pdo_mysql` no aparece, descoméntalo en tu `php.ini` y reinicia.

Ajusta `DB_USERNAME` y `DB_PASSWORD` en `.env` según tu MySQL.

#### Camino B: PostgreSQL

Comprueba la extensión de PHP:

```bash
php -m | findstr pdo_pgsql
```

Si no aparece, quita el `;` de `extension=pdo_pgsql` en tu `php.ini` y abre una
terminal nueva.

Entra a PostgreSQL con su administrador (pide la clave que pusiste al instalarlo).
Si la terminal no encuentra `psql`, usa «SQL Shell (psql)» del menú de inicio:

```bash
psql -h 127.0.0.1 -U postgres
```

Y ahí crea una cuenta para Documenta y su base, con una clave tuya (sin espacios, comillas ni `#`) en lugar de
`escribe-tu-clave` (para salir: `\q`):

```sql
CREATE ROLE documenta LOGIN PASSWORD 'escribe-tu-clave';
CREATE DATABASE documenta OWNER documenta ENCODING 'UTF8' TEMPLATE template0;
```

La cuenta **no** necesita ser administradora: le basta con ser dueña de su base.

En `.env`, **reemplaza** estas líneas (no las repitas):

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=documenta
DB_USERNAME=documenta
DB_PASSWORD=escribe-tu-clave
```

**La extensión `unaccent`** (hace que las búsquedas ignoren las tildes) la crea
sola la migración del paso 4: con la base creada como arriba no hay que hacer
nada. Solo si la base ya existía y es de **otra** cuenta, la migración se detiene
(«No se pudo crear la extensión «unaccent»», o antes, «permission denied for
schema public»). Entonces corre esto con el administrador y repite el paso 4:

```bash
psql -h 127.0.0.1 -U postgres -d documenta -c "GRANT CREATE, USAGE ON SCHEMA public TO documenta;"
psql -h 127.0.0.1 -U postgres -d documenta -c "CREATE EXTENSION IF NOT EXISTS unaccent;"
```

### 4. Migrar, sembrar y compilar

```bash
php artisan migrate --seed
php artisan storage:link
npm install
npm run build
```

El seeder crea la dependencia Inclusión Social, cuatro carpetas base,
los tipos de documento generales y el usuario inicial. Se entra con el
documento, no con el correo:

```
Documento: 1234567890 / Contraseña: Cambiar2026
```

> Cambia esa contraseña antes de exponer la plataforma.

**Solo en el camino B**, comprueba que la migración dejó apagado el «JIT» (una
opción de PostgreSQL que aquí hace lentas las búsquedas):

```bash
psql -h 127.0.0.1 -U documenta -d documenta -c "show jit;"
```

Debe responder `off`. Si responde `on`, mira
[`COMPATIBILIDAD-MOTORES.md`](COMPATIBILIDAD-MOTORES.md), sección «El JIT».

### 5. Datos de demostración (opcional)

Personas y marcaciones inventadas, en el componente «DEMO · Calle», para ver los
turnos con contenido. **Nunca en producción.**

```bash
php artisan db:seed --class=DemoTurnosSeeder
php artisan turnos:simular-dia 2026-10-20 --personas=400
```

La primera llena septiembre de 2026; la segunda simula el 20 de octubre de 2026
con 400 personas y termina con una tabla de lo que pasó. Puede tardar varios
minutos. Si vuelves a correr la primera, borra lo que hizo la segunda.

### 6. Levantar

```bash
composer run dev
```

http://localhost:8000 (para detenerlo: `Ctrl + C`).

---

## Decisiones de arquitectura

Cada una responde a un punto explícito de la propuesta técnica.

### Inactivación en vez de borrado

No se usa `SoftDeletes`. Los documentos tienen una columna booleana `activo`:
cuando pasa a `false`, lectores y editores dejan de verlo, pero el registro
permanece íntegro en la base de datos y administración conserva la
trazabilidad y la opción de reactivarlo. Toda inactivación exige un motivo y
queda en la auditoría con autor, fecha e IP.

### Aislamiento entre dependencias

`app/Models/Scopes/DependenciaScope.php` es un **Global Scope** aplicado a
`Documento` y `Carpeta`. Aunque un controlador olvidara filtrar, un usuario de
Inclusión Social nunca vería documentos de Salud Mental: el filtro va en la
consulta SQL, no en la vista. El scope no actúa en consola ni en seeders, para
no romper el mantenimiento.

### UUID en las URLs

Documentos y carpetas se resuelven por `uuid`, no por `id` autoincremental.
Las URLs no son enumerables, pero las llaves foráneas siguen siendo enteros.

### Roles sin paquete externo

La propuesta sugería `spatie/laravel-permission`; para tres roles fijos
resultaba más maquinaria de la necesaria. El rol vive en la tabla pivote
`dependencia_usuario`, así que **una misma persona puede ser lectora en una
dependencia y administradora en otra**. La autorización se resuelve con
Policies nativas de Laravel.

| Rol | Puede |
|---|---|
| **Solo lectura** | Consultar y descargar documentos activos |
| **Edición** | Lo anterior + crear carpetas, subir documentos y versiones |
| **Administración** | Lo anterior + inactivar/reactivar, gestionar usuarios y ver auditoría |

### Versionado

Subir un archivo nuevo **nunca sobrescribe** el anterior: crea una versión con
su propio archivo físico, su autor y un comentario de qué cambió. El historial
completo queda consultable y descargable. Esto es lo que ataca directamente el
problema de pérdida de información que motiva el proyecto.

### Almacenamiento

Los archivos viven fuera del directorio público y **jamás se sirven por URL
directa**: cada descarga y cada previsualización pasa por un controlador que
valida permisos y registra la acción. Migrar a S3 o MinIO es cambiar `disco`
en `config/repositorio.php`.

### Sin registro público

No se instaló Breeze. En una plataforma institucional los usuarios los crea un
administrador, no se auto-registran, y no hay recuperación de contraseña por
correo. La autenticación es propia y mínima: login, logout y cambio de
contraseña propia.

---

## Mapa del código

```
app/
├── Enums/
│   ├── RolDependencia.php          Los 3 roles y qué puede cada uno
│   └── AccionAuditoria.php         Catálogo de acciones auditables
├── Models/
│   ├── Dependencia.php             La unidad multitenant
│   ├── Carpeta.php                 Árbol de carpetas (auto-referenciado)
│   ├── Documento.php               Metadatos; el archivo vive en las versiones
│   ├── DocumentoVersion.php        Cada carga física, nunca se sobrescribe
│   ├── TipoDocumento.php           Catálogo, global o por dependencia
│   ├── Etiqueta.php                Etiquetas de búsqueda libre
│   ├── Auditoria.php               Quién hizo qué y cuándo
│   └── Scopes/DependenciaScope.php Aislamiento multitenant
├── Policies/                       Quién puede ver, editar e inactivar
├── Services/
│   ├── ContextoDependencia.php     Dependencia activa de la petición
│   ├── AlmacenamientoDocumentos.php Única puerta a los archivos físicos
│   └── Auditor.php                 Registro de auditoría
└── Http/
    ├── Middleware/                 Dependencia activa · usuario activo
    ├── Requests/                   Validación de entrada
    └── Controllers/                Explorador, versiones, descargas, admin
```

---

## Fronteras del software

Deliberadamente **fuera de alcance**, para mantenerlo ligero: edición en línea
de documentos, chats internos, firmas digitales y flujos de aprobación.

---

## Fase 2: agregar una dependencia

El seeder ya deja creada Salud Mental, inactiva. Para habilitarla:

1. Marcar `activa = true` en la tabla `dependencias`.
2. Crear su usuario administrador y asignarle el rol en esa dependencia.
3. Ese administrador da acceso a su propio equipo desde la interfaz.

No se toca código. Los usuarios con varias dependencias asignadas cambian
entre ellas con el selector del encabezado.

---

## Pendientes antes de producción

- [ ] Cambiar la contraseña del usuario inicial
- [ ] `APP_DEBUG=false` y `APP_ENV=production`
- [ ] Ajustar `upload_max_filesize` y `post_max_size` en `php.ini` para que
      acompañen a `tamano_maximo_kb` (25 MB por defecto)
- [ ] `max_file_uploads = 50` en `php.ini` (tandas de hasta 50 archivos) y,
      si hay nginx, `client_max_body_size` acorde a 50 × 25 MB
- [ ] Respaldos de la base de datos y de `storage/app/private/documentos`
- [ ] Pruebas automatizadas de las Policies (es donde vive la seguridad)
