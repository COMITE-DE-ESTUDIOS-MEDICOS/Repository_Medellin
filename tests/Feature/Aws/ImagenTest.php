<?php

namespace Tests\Feature\Aws;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * DOC-39 (CA-48, CA-49): lo que dicen los archivos de la imagen de producción y su guía
 * (CA-29, CA-55). Que la imagen funcione se comprueba construyéndola (AWS-09).
 */
class ImagenTest extends TestCase
{
    private const GUIA = 'docs/DESPLIEGUE-AWS.md';

    /**
     * Una llave o un secreto con valor, un correo, un ARN, un host de RDS, un número de cuenta o una IP.
     * En orden: un nombre de secreto seguido de «=» o «:» y algo (si va entre comillas invertidas, lo que
     * sigue va también entre comillas o trae un número: «`APP_KEY`: la…» es prosa); ese nombre en una
     * fila de tabla con un valor de una sola palabra en otra celda; llaves de AWS y de Laravel; 40 o más caracteres base64 con
     * mayúsculas, minúsculas y números (una llave suelta); correo; ARN; RDS; cuenta; IPv4; IPv6.
     */
    private const VALOR_SENSIBLE = '/\b[A-Z0-9_]*_(KEY|SECRET|TOKEN|PASSWORD)(_ID)?["\']?[ \t]*[=:][ \t]*["\'`]?[^\s"\'`$}]'
        .'|\b[A-Z0-9_]*_(KEY|SECRET|TOKEN|PASSWORD)(_ID)?`[ \t]*[=:][ \t]*(["\'`]|\S*\d)'
        .'|^\|(?=[^\n]*_(KEY|SECRET|TOKEN|PASSWORD))([^|\n]*\|)*?[ \t]*(?!`?[A-Z0-9_]+`?[ \t]*\|)[^\s|]{4,}[ \t]*\|'
        .'|\b(AKIA|ASIA)[0-9A-Z]{16}\b|base64:[A-Za-z0-9+\/]{40}'
        .'|(?<![A-Za-z0-9+\/])(?=[A-Za-z0-9+\/]*[a-z])(?=[A-Za-z0-9+\/]*[A-Z])(?=[A-Za-z0-9+\/]*\d)[A-Za-z0-9+\/]{40,}'
        .'|[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}'
        .'|arn:aws|[A-Za-z0-9-]\.rds\.amazonaws\.com|\b\d{12}\b|\b\d{4}-\d{4}-\d{4}\b|\b(\d{1,3}\.){3}\d{1,3}\b'
        .'|(?<![\w:])(([0-9A-Fa-f]{1,4}:){7}[0-9A-Fa-f]{1,4}'
        .'|[0-9A-Fa-f]{1,4}(:[0-9A-Fa-f]{1,4})*::([0-9A-Fa-f]{1,4}(:[0-9A-Fa-f]{1,4})*)?'
        .'|::[0-9A-Fa-f]{1,4}(:[0-9A-Fa-f]{1,4})*)(?![\w:])/m';

    public function test_ca48_la_imagen_trae_extensiones_y_limites_y_no_registra_accesos(): void
    {
        $dockerfile = $this->sinComentarios('docker/produccion/Dockerfile');
        $apache = $this->sinComentarios('docker/produccion/apache.conf');

        $this->assertStringContainsString('php:8.3-apache-bookworm AS base', $dockerfile);
        preg_match('/docker-php-ext-install [^;\n]+/', $dockerfile, $instala);
        foreach (['intl', 'zip', 'gd', 'pdo_mysql', 'pdo_pgsql', 'opcache'] as $extension) {
            $this->assertMatchesRegularExpression("/ {$extension}( |$)/", $instala[0]);
        }
        // xmlreader ya viene en la imagen de PHP: la construcción se detiene si faltara.
        $this->assertStringContainsString('"xmlreader"', $dockerfile);

        foreach ([
            "echo 'Listen 8080'", 'a2enmod rewrite', 'a2disconf other-vhosts-access-log', 'EXPOSE 8080',
            'ENTRYPOINT ["entrypoint.sh"]', 'CMD ["apache2-foreground"]',
        ] as $linea) {
            $this->assertStringContainsString($linea, $dockerfile);
        }

        foreach ([
            '<VirtualHost *:8080>', 'DocumentRoot /var/www/html/public', 'AllowOverride All',
            'MaxRequestWorkers 20', 'KeepAlive Off', 'ErrorLogFormat',
        ] as $linea) {
            $this->assertStringContainsString($linea, $apache);
        }
        $this->assertDoesNotMatchRegularExpression('/CustomLog|TransferLog|Referer/i', $apache);

        $ini = parse_ini_file(base_path('docker/produccion/php.ini'), false, INI_SCANNER_RAW);
        $bytes = fn (string $clave): int => ini_parse_quantity($ini[$clave]);
        $carga = config('repositorio.carga');

        $this->assertGreaterThan(config('repositorio.tamano_maximo_kb') * 1024, $bytes('upload_max_filesize'));
        $this->assertGreaterThan($carga['mb_por_tanda'] * 1024 * 1024, $bytes('post_max_size'));
        $this->assertSame($carga['por_tanda'], (int) $ini['max_file_uploads']);
        $this->assertSame('512M', $ini['memory_limit']);
        $this->assertSame('120', $ini['max_execution_time']);
        $this->assertSame('Off', $ini['display_errors']);

        $fuera = explode("\n", $this->sinComentarios('.dockerignore'));
        foreach (['**/.env', '**/.env.*', 'tests', 'storage', 'bootstrap/cache/*.php', 'VERSION'] as $patron) {
            $this->assertContains($patron, $fuera);
        }
    }

    public function test_ca48_el_registro_de_errores_no_lleva_la_ip_de_quien_visita(): void
    {
        preg_match_all('/^\s*ErrorLogFormat\s.*$/mi', $this->sinComentarios('docker/produccion/apache.conf'), $formatos);
        $this->assertNotEmpty($formatos[0]);

        // Lista de lo permitido: hora, módulo, nivel, proceso y mensaje. Cualquier otro dato
        // (%a, %h, %{c}a, un encabezado) hay que sumarlo aquí a propósito.
        foreach ($formatos[0] as $formato) {
            $this->assertStringNotContainsString('%', str_replace(['%{u}t', '%-m', '%l', '%P', '%M'], '', $formato));
        }
    }

    public function test_ca49_las_trazas_no_llevan_los_argumentos(): void
    {
        $ini = parse_ini_file(base_path('docker/produccion/php.ini'), false, INI_SCANNER_RAW);

        $this->assertSame('On', $ini['zend.exception_ignore_args'] ?? null);
    }

    public function test_ca48_la_imagen_no_queda_con_compilador(): void
    {
        $dockerfile = $this->sinComentarios('docker/produccion/Dockerfile');

        // Con «set -e», un «! orden» que falla no detiene nada.
        $this->assertDoesNotMatchRegularExpression('/!\s*command -v/', $dockerfile);
        $this->assertMatchesRegularExpression('/if command -v gcc; then [^\n]*exit 1; fi;/', $dockerfile);
    }

    public function test_ca48_el_css_se_compila_sin_rastrear_lo_que_git_ignora(): void
    {
        preg_match('/ AS assets$(.*?)^FROM /ms', $this->sinComentarios('docker/produccion/Dockerfile'), $etapa);

        // Copiando carpetas sueltas faltan clases; sin .gitignore sobran las de vendor/.
        $this->assertMatchesRegularExpression('/^COPY \. \.$.*^RUN npm run build$/ms', $etapa[1]);
        $this->assertFalse($this->quedaFuera('.gitignore'));
        // Lo instalado dentro de la imagen no lo pisa lo del equipo.
        $this->assertTrue($this->quedaFuera('vendor/autoload.php'));
        $this->assertTrue($this->quedaFuera('node_modules/vite/package.json'));

        $ignorado = explode("\n", $this->sinComentarios('.gitignore'));
        $this->assertContains('/vendor', array_map('trim', $ignorado));
        $this->assertContains('/node_modules', array_map('trim', $ignorado));
    }

    public function test_ca49_la_documentacion_no_entra_en_la_imagen(): void
    {
        $this->assertTrue($this->quedaFuera('documentacion/fuentes/acta.md'));
    }

    public function test_ca49_ni_la_historia_de_git_ni_el_servidor_de_vite_entran_en_la_imagen(): void
    {
        foreach (['.git/HEAD', '.git/objects/ab/cdef', 'public/hot'] as $ruta) {
            $this->assertTrue($this->quedaFuera($ruta), $ruta);
        }
    }

    public function test_ca49_los_archivos_de_datos_no_entran_en_la_imagen_desde_ninguna_carpeta(): void
    {
        foreach (['xlsx', 'XLSX', 'xls', 'xlsm', 'xlsb', 'ods', 'csv', 'CSV', 'pdf', 'PDF', 'doc', 'docx', 'sql', 'zip'] as $extension) {
            foreach (['', 'public/', 'resources/views/', 'app/a/b/'] as $carpeta) {
                $ruta = "{$carpeta}Nomina de prueba.{$extension}";

                $this->assertTrue($this->quedaFuera($ruta), $ruta);
            }
        }

        // Lo que la aplicación sí necesita sigue entrando.
        foreach ([
            '.gitignore', 'composer.json', 'CHANGELOG.md', 'public/.htaccess', 'public/img/favicon.svg',
            'resources/views/manual/index.blade.php', 'docker/produccion/php.ini',
        ] as $ruta) {
            $this->assertFalse($this->quedaFuera($ruta), $ruta);
        }
    }

    public function test_ca49_en_docker_no_hay_llaves(): void
    {
        $archivos = [base_path('.dockerignore')];
        foreach (File::allFiles(base_path('docker'), true) as $archivo) {
            $archivos[] = $archivo->getPathname();
        }

        foreach ($archivos as $archivo) {
            $texto = str_replace(['0.0.0.0', '127.0.0.1'], '', File::get($archivo));

            $this->assertDoesNotMatchRegularExpression(self::VALOR_SENSIBLE, $texto, $archivo);
        }
    }

    public function test_ca49_la_guia_no_trae_ip_arn_ni_llaves(): void
    {
        $this->assertDoesNotMatchRegularExpression(self::VALOR_SENSIBLE, File::get(base_path(self::GUIA)));
    }

    public function test_ca49_el_detector_de_valores_ve_lo_sensible_y_deja_lo_demas(): void
    {
        // Todo inventado. Se arma por partes para no dejar aquí nada con forma de llave.
        $largo = str_repeat('aB3/', 10);

        foreach ([
            'APP_KEY=abc', 'DB_PASSWORD: "abc"', 'AUTHENTIK_API_TOKEN=abc', 'AUTHENTIK_CLIENT_SECRET: abc',
            '`AUTHENTIK_PASSWORD_TOKEN`: `abc`', 'AWS_SECRET_ACCESS_KEY = abc', 'AWS_SESSION_TOKEN=abc', '`APP_KEY`: abc123',
            '| `APP_KEY` | abc123xyz |', '| `AUTHENTIK_API_TOKEN` | Del almacén | `abc123xyz` |',
            '| Token | `AUTHENTIK_CLIENT_SECRET` | abc123xyz |',
            'AKIA'.str_repeat('A', 16), "La llave es {$largo}.", "| Llave | `{$largo}` |",
            'alguien@ejemplo.org', 'mi-base.abc123.us-east-2.rds.amazonaws.com', 'arn:aws:iam',
            '123456789012', '1234-5678-9012', '10.0.3.25', '2001:db8::1', '2001:0db8:0000:0000:0000:ff00:0042:8329',
            'fd00:ec2::/32',
        ] as $valor) {
            $this->assertMatchesRegularExpression(self::VALOR_SENSIBLE, "Antes\n{$valor}\ndespués", $valor);
        }

        foreach ([
            '| `APP_KEY` | Puesta a mano. Producción usa **la misma de hoy** |', '| `DB_PASSWORD` | La de la cuenta |',
            'Sin `AWS_ACCESS_KEY_ID` ni `AWS_SECRET_ACCESS_KEY`: entra a AWS', '[ -n "$DB_PASSWORD" ] || falta',
            '/proc/1/fd/1', 'PHP 8.3', 'v2.0', '2027-03-31', 'a las 12:00:00', '`ecr:GetAuthorizationToken`',
            '`php artisan migrate --force`', 'Illuminate\Support::class', '`composer:2`', 'AUTHENTIK_CLIENT_ID',
            'docker/produccion/vulnerabilidades-aceptadas.txt', str_repeat('0a', 20),
        ] as $texto) {
            $this->assertDoesNotMatchRegularExpression(self::VALOR_SENSIBLE, $texto, $texto);
        }
    }

    public function test_ca29_la_guia_nombra_cada_alarma(): void
    {
        foreach ([
            'Salud', 'Sitio caído', 'Errores', 'Pasada de archivos', 'Base encendida', 'Base: espacio',
            'Base: conexiones', 'Gasto',
        ] as $alarma) {
            $this->filaDeAlarma($alarma);
        }

        // Una por cada tarea programada, con la línea de éxito que de verdad escribe routes/console.php
        // y el plazo del plan §5.6.
        $consola = File::get(base_path('routes/console.php'));
        preg_match_all('/\$programar\(\'([^\']+)\'/', $consola, $tareas);
        $this->assertSame(1, preg_match('/Log::info\("([^"]+)"\)/', $consola, $exito));
        $this->assertSame(1, preg_match('/Log::error\("([^"]+)"\)/', $consola, $fallo));

        $plazos = [
            'derivaciones:recordar' => '15 minutos', 'turnos:revisar-entradas' => '1 hora',
            'miniaturas:generar' => '1 hora', 'turnos:cerrar-abiertas' => '3 horas',
        ];
        $this->assertEqualsCanonicalizing(array_keys($plazos), $tareas[1]);

        foreach ($tareas[1] as $comando) {
            $fila = $this->filaDeAlarma("Tarea {$comando}");

            $this->assertStringContainsString('Filtro: `'.str_replace('{$comando}', $comando, $exito[1]).'`', $fila);
            $this->assertStringContainsString("| {$plazos[$comando]} sin éxito |", $fila);
            $this->assertStringContainsString('La falta de datos cuenta como falla', $fila);
        }
        // La guía nombra las dos terminaciones que puede dejar una tarea.
        foreach ([$exito[1], $fallo[1]] as $linea) {
            $this->assertStringContainsString('`'.trim(strrchr($linea, ':'), ': ').'`', $this->seccion('8. Alarmas'));
        }
    }

    public function test_ca29_cada_alarma_dice_como_se_configura(): void
    {
        foreach ([
            'Salud' => ['`/health` responde `503` o no responde', 'Comprobación desde fuera'],
            'Sitio caído' => ['sin tareas sanas', 'destinos sanos'],
            'Errores' => ['respuestas 5xx o líneas de error', 'Métricas 5xx del balanceador y filtro de registros'],
            'Base encendida' => ['deja de responder', 'RDS'],
            'Base: espacio' => ['espacio libre baja de `<umbral>`', 'Métrica de RDS'],
            'Base: conexiones' => ['conexiones pasan de `<umbral>`', 'Métrica de RDS'],
            'Gasto' => ['pasa de `<presupuesto>`', 'Alerta de presupuesto'],
        ] as $alarma => $datos) {
            foreach ($datos as $dato) {
                $this->assertStringContainsString($dato, $this->filaDeAlarma($alarma), $alarma);
            }
        }

        $seccion = $this->seccion('8. Alarmas');
        $this->assertStringContainsString('a un canal por correo', $seccion);
        $this->assertStringContainsString('**los dos servicios y de las tareas sueltas**', $seccion);
        // El filtro del plan §5.6, entero.
        $this->assertStringContainsString(
            "```\n".'?".ERROR:" ?".CRITICAL:" ?".ALERT:" ?".EMERGENCY:" ?"ERROR:" ?"[php:error]" ?"PHP Fatal error"'."\n```",
            $seccion,
        );
        // «ERROR:» está ahí por la línea con que se detiene el arranque.
        $this->assertStringContainsString('echo "ERROR: ', File::get(base_path('docker/produccion/entrypoint.sh')));
    }

    public function test_ca29_los_registros_duran_30_dias_y_no_llevan_direcciones(): void
    {
        $seccion = $this->seccion('7. Registros');

        foreach ([
            '**No queda registro de las direcciones visitadas**', 'Apache: sin registro de acceso',
            'Balanceador: **registros de acceso apagados**', 'sin registro y sin muestras de peticiones',
            '**30 días** de plazo', '**solo de quien administra AWS y de José**',
            // PA-54, mientras José no responda.
            "**no se activa la\n  exportación de los registros de RDS a CloudWatch ni las consultas lentas, y no se hace el primer ensayo\n  con copia real**",
        ] as $dato) {
            $this->assertStringContainsString($dato, $seccion);
        }
    }

    public function test_ca55_la_guia_trae_la_alarma_de_la_pasada(): void
    {
        $fila = $this->filaDeAlarma('Pasada de archivos');

        foreach (['26 horas', '`PasadaCorrecta`', '`Documenta`', 'falta de datos cuenta como incumplimiento'] as $dato) {
            $this->assertStringContainsString($dato, $fila);
        }
        foreach ([
            '| Métrica | `PasadaCorrecta`, espacio `Documenta`, sin dimensiones |', '| Estadística | `Sum` |',
            '| Periodo | 1 hora (3600 s) |', '| Periodos evaluados y puntos para alarmar | 26 de 26 |',
            '| Condición | Menor que 1 |', '| Datos que faltan | `breaching` (cuentan como incumplimiento) |',
            'En la región del bucket',
        ] as $ajuste) {
            $this->assertStringContainsString($ajuste, $this->seccion('8. Alarmas'));
        }
        $this->assertStringContainsString(
            '--namespace Documenta --metric-name PasadaCorrecta',
            File::get(base_path('bin/subir-archivos-s3.sh')),
        );
    }

    /** Lo que va bajo ese título de la guía, hasta el siguiente del mismo nivel. */
    private function seccion(string $titulo): string
    {
        $guia = str_replace("\r", '', File::get(base_path(self::GUIA)));
        $patron = '/^## '.preg_quote($titulo, '/').'$.*?(?=^## |\z)/msu';
        $this->assertSame(1, preg_match($patron, $guia, $seccion), "Falta la sección «{$titulo}».");

        return $seccion[0];
    }

    /** La fila de la tabla de alarmas de la guía que lleva ese nombre. */
    private function filaDeAlarma(string $nombre): string
    {
        $patron = '/^\| \*\*'.preg_quote($nombre, '/').'\*\* \|.*$/mu';
        $this->assertSame(1, preg_match($patron, File::get(base_path(self::GUIA)), $fila), "Falta la alarma «{$nombre}».");

        return $fila[0];
    }

    /** Si .dockerignore deja esa ruta fuera: manda el último patrón que la toca, como en Docker. */
    private function quedaFuera(string $ruta): bool
    {
        $fuera = false;
        foreach (array_filter(array_map('trim', explode("\n", $this->sinComentarios('.dockerignore')))) as $patron) {
            $excepcion = str_starts_with($patron, '!');
            $regex = strtr(ltrim($patron, '!'), [
                '**/' => '(.*/)?', '**' => '.*', '*' => '[^/]*', '?' => '[^/]', '.' => '\.',
            ]);

            // Un patrón que nombra una carpeta se lleva también lo de adentro.
            if (preg_match("#^{$regex}(/.*)?$#", $ruta)) {
                $fuera = ! $excepcion;
            }
        }

        return $fuera;
    }

    private function sinComentarios(string $ruta): string
    {
        return preg_replace('/^\s*#.*\n/m', '', str_replace("\r", '', File::get(base_path($ruta))));
    }
}
