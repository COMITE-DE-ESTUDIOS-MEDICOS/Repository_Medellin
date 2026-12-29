<?php

namespace Tests\Feature\Mudanza;

use Tests\TestCase;

/**
 * DOC-39: el guion de la mudanza (`docs/MUDANZA-AWS.md`). Se lee como texto: lo que se copia y se
 * pega está en los bloques de órdenes, y ahí no puede haber nada que escriba en la base real.
 */
class GuionTest extends TestCase
{
    /**
     * Cada línea de orden del guion, entera. Una orden nueva o cambiada se agrega aquí a propósito:
     * lo que no esté, falla. Antes de comparar se quitan `entrypoint.sh` y `--defaults-extra-file`.
     */
    private const ORDENES = [
        // §1.3 y §1.10
        'COPIA_DB_CONNECTION=mariadb',
        'COPIA_DB_HOST=<puente>',
        'COPIA_DB_PORT=<puerto>',
        'COPIA_DB_DATABASE=documenta_clon',
        'COPIA_DB_USERNAME=<usuario_clon>',
        '<ip_ensayo> <dominio>',
        // El clon y la copia
        'mariadb -e "CREATE DATABASE documenta_clon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"',
        'set -o pipefail',
        'mysqldump --single-transaction --default-character-set=utf8mb4 repository_medellin | mysql documenta_clon',
        'echo $?',
        'mariadb -N -e "SELECT COUNT(*) FROM migrations" documenta_clon',
        'sh -c "ls database/migrations | wc -l"',
        'php artisan migrate --force',
        'php artisan migrate:status --database=copia',
        'php artisan migrate:status',
        'php artisan migrate --database=copia --force',
        'php artisan datos:copiar copia --force',
        'php artisan datos:copiar copia --solo-verificar',
        // Conteos del origen
        "cat > /root/conteos.sql <<'SQL'",
        'SQL',
        'umask 077',
        'set -o noclobber',
        'mariadb -t repository_medellin < /root/conteos.sql > /root/conteos-<momento>.txt',
        'test -s /root/conteos-<momento>.txt; echo $?',
        'set +o noclobber',
        "find /root -maxdepth 1 -name 'conteos-<momento>.txt' -empty -delete",
        'diff /root/conteos-cierre.txt /root/conteos-semana.txt',
        'diff /root/conteos-cierre.txt /root/conteos-final.txt',
        // Derivaciones eliminadas
        'mariadb -N -e "SELECT COUNT(*) FROM derivaciones WHERE deleted_at IS NOT NULL" documenta_clon',
        'php artisan tinker --execute=\'echo DB::selectOne("SELECT COUNT(*) AS n FROM derivaciones WHERE deleted_at IS NOT NULL")->n, PHP_EOL;\'',
        // Rapidez y borrado
        'install -d -m 700 /root/documenta-medicion',
        'nano /root/documenta-medicion/consulta.sql',
        'for i in 1 2 3 4 5; do mariadb -vvv documenta_clon < /root/documenta-medicion/consulta.sql | grep "sec)"; done | sed -E \'s/.*\(([0-9.]+) sec\).*/\1/\' | sort -n',
        'php artisan tinker --execute=\'$t=[]; foreach (range(1,5) as $i) { $a=hrtime(true); DB::select(getenv("CONSULTA")); $t[]=(hrtime(true)-$a)/1e6; } sort($t); echo round($t[2]), " ms", PHP_EOL;\'',
        'php artisan tinker --execute=\'echo DB::selectOne("show jit")->jit, PHP_EOL;\'',
        'rm -rf /root/documenta-medicion',
    ];

    /**
     * Las únicas sentencias SQL, sin el `;`. Las bases son las temporales y el `_` de un GRANT va
     * como `\_` (es un comodín).
     */
    private const SENTENCIAS = [
        '/^select\s/i',
        '/^SET SESSION group_concat_max_len = \d+$/',
        '/^(PREPARE conteo FROM @todo|EXECUTE conteo)$/',
        '/^DROP DATABASE IF EXISTS documenta_(clon|vuelta|inventada)$/',
        "/^CREATE USER '<usuario_(clon|copia|vuelta)>'@'<origen>' IDENTIFIED BY '<clave>'$/",
        "/^DROP USER IF EXISTS '<usuario_(clon|copia|vuelta)>'@'<origen>'$/",
        "/^GRANT ALL PRIVILEGES ON `documenta\\\\_clon`\.\* TO '<usuario_clon>'@'<origen>'$/",
        "/^GRANT SELECT ON `(documenta\\\\_clon|repository\\\\_medellin)`\.\* TO '<usuario_copia>'@'<origen>'$/",
        "/^GRANT ALL PRIVILEGES ON `documenta\\\\_vuelta`\.\* TO '<usuario_vuelta>'@'<origen>'$/",
    ];

    public function test_ca18_el_guion_no_escribe_en_la_base_real(): void
    {
        // Un bloque escrito de otra forma no se revisaría: solo ``` y ```sql, sin sangría.
        preg_match_all('/^[ \t>]*(?:```|~~~).*$/m', $this->guion(), $cercas);
        foreach ($cercas[0] as $cerca) {
            $this->assertMatchesRegularExpression('/^```(sql)?$/', $cerca, 'Bloque que la prueba no sabe leer.');
        }
        $this->assertDoesNotMatchRegularExpression(
            '/^(?: {4}|\t)/m',
            preg_replace('/^```[a-z]*\n.*?^```$/ms', '', $this->guion()),
            'Texto con sangría de bloque de código.',
        );

        $ordenes = [];

        preg_match_all('/^```(sql)?\n(.*?)^```$/ms', $this->guion(), $bloques, PREG_SET_ORDER);
        foreach ($bloques as [, $lenguaje, $contenido]) {
            $sql = $lenguaje === 'sql' ? $contenido : '';

            if ($lenguaje === '') {
                // Lo que va entre <<'SQL' y SQL es SQL; lo demás, órdenes.
                if (preg_match("/<<'SQL'\n(.*?)^SQL$/ms", $contenido, $m)) {
                    $sql = $m[1];
                    $contenido = str_replace($m[1], '', $contenido);
                }

                foreach (preg_split('/\n/', $contenido, -1, PREG_SPLIT_NO_EMPTY) as $linea) {
                    $orden = $this->normalizar($linea);
                    $this->assertContains($orden, self::ORDENES, "Orden no prevista: {$linea}");
                    $ordenes[] = $orden;
                }
            }

            foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $sql)) as $sentencia) {
                if (($sentencia = trim($sentencia)) !== '') {
                    $this->assertTrue(
                        (bool) array_filter(self::SENTENCIAS, fn ($patron) => preg_match($patron, $sentencia)),
                        "Sentencia no prevista: {$sentencia}",
                    );
                }
            }
        }

        $this->assertContains('php artisan migrate --database=copia --force', $ordenes, 'El guion no dice cómo migrar el clon.');
        $this->assertStringContainsString("GRANT SELECT ON `repository\_medellin`.* TO '<usuario_copia>'@'<origen>';", $this->guion());
    }

    public function test_ca18_un_volcado_cortado_no_pasa_inadvertido(): void
    {
        $bloques = array_map(fn ($b) => implode("\n", array_map($this->normalizar(...), explode("\n", $b))), $this->bloques());
        $volcados = array_filter($bloques, fn ($b) => preg_match('/^mysqldump /m', $b));
        $this->assertNotEmpty($volcados);

        foreach ($volcados as $bloque) {
            $this->assertMatchesRegularExpression(
                '/\Aset -o pipefail\nmysqldump [^\n]*\| mysql documenta_clon\necho \$\?\z/',
                $bloque,
                'El volcado va con pipefail y se mira su resultado justo después.',
            );
        }

        $seccion = $this->seccion('### 1.6 ');
        $this->assertStringContainsString('**Tiene que dar 0.**', $seccion);
        $this->assertStringContainsString('borrar `documenta_clon`', $seccion);
    }

    public function test_ca06_el_ensayo_no_marca_en_produccion(): void
    {
        $seccion = preg_replace('/\s+/', ' ', $this->seccion('### 1.10 '));

        foreach ([
            '<ip_ensayo> <dominio>',
            '`ping -n 1 <dominio>` muestra `<ip_ensayo>`',
            'la «dirección remota» de esa petición es `<ip_ensayo>`',
            'quitar la línea y comprobar',
            'se navega por `https://<subdominio>`, no por `<dominio>`',
            '**Antes de escanear**',
            'empieza por `https://<subdominio>/`. Si empieza por otra cosa, no se escanea',
            '**En la base del corte no se crea ningún dato inventado**',
            '**ninguno se abre ni se envía a un equipo sin la línea de `hosts`**',
            'producción se mira desde **otro equipo, sin esa línea**, solo para leer',
            'la línea **no se quita ni se pone durante la comparación**',
        ] as $comprobacion) {
            $this->assertStringContainsString($comprobacion, $seccion);
        }
    }

    public function test_ca18_repetir_el_conteo_no_pisa_el_del_cierre(): void
    {
        $this->assertStringContainsString(
            "set -o noclobber\nmariadb -t repository_medellin < /root/conteos.sql > /root/conteos-<momento>.txt\ntest -s /root/conteos-<momento>.txt; echo \$?\n",
            implode("\n", array_map($this->normalizar(...), explode("\n", $this->seccion('### 1.9 ')))),
        );
    }

    public function test_ca13_los_componentes_eliminados_quedan_pendientes_antes_del_corte(): void
    {
        $seccion = preg_replace('/\s+/', ' ', $this->seccion('### 1.10 '));

        $this->assertStringContainsString('**Comprobación pendiente:** CA-13 pide además que los componentes eliminados', $seccion);
        $this->assertStringContainsString('**tiene que estar resuelta antes del corte**', $seccion);
    }

    public function test_ca20_los_archivos_de_la_medicion_se_protegen_y_se_borran(): void
    {
        $medicion = $this->seccion('### 1.12 ');

        $this->assertMatchesRegularExpression('#^install -d -m 700 /root/documenta-medicion\numask 077\n#m', $medicion);
        $this->assertStringNotContainsString('< consulta.sql', $medicion);
        $this->assertStringContainsString('**La variable `CONSULTA` queda registrada en AWS**', $medicion);
        $this->assertMatchesRegularExpression('#^rm -rf /root/documenta-medicion$#m', $this->seccion('### 1.11 '));
    }

    public function test_ca20_el_guion_no_trae_secretos_ni_direcciones(): void
    {
        $bloques = $this->bloques();
        $this->assertNotEmpty($bloques);

        foreach ($bloques as $bloque) {
            $this->assertDoesNotMatchRegularExpression(
                '/db:seed|--databases|--all-databases|mysqldump\b.*\s-[AB]\b|SEMBRAR_DEMO=si/',
                $bloque,
            );
            $this->assertDoesNotMatchRegularExpression('/\b\d{1,3}(\.\d{1,3}){3}\b/', $bloque, 'Hay una dirección IP.');
        }

        foreach ([
            'una dirección IP' => '/\b\d{1,3}(\.\d{1,3}){3}\b/',
            'una llave de AWS' => '/\b(AKIA|ASIA)[0-9A-Z]{16}\b/',
            'un ARN o un número de cuenta' => '/arn:aws|\b\d{12}\b/',
            'una contraseña en una variable' => '/(PASSWORD|SECRET|APP_KEY)=(?!<)\S/',
            'una contraseña en una orden' => "/IDENTIFIED BY '(?!<clave>')|--password=|\bbase64:[A-Za-z0-9+\/]{20}/",
        ] as $que => $patron) {
            $this->assertDoesNotMatchRegularExpression($patron, $this->guion(), "El guion trae {$que}.");
        }
    }

    public function test_ca54_el_guion_dice_las_migraciones_pendientes_en_los_dos_casos(): void
    {
        $seccion = $this->seccion('### 1.7 ');

        // El número se calcula antes de cada ensayo: la prueba no fija cuántas son hoy.
        $this->assertStringContainsString('**pendientes esperadas = migraciones de la imagen que se va a usar − filas de `migrations` en el origen**', $seccion);
        $this->assertStringContainsString('se calcula antes de cada ensayo', $seccion);
        $this->assertMatchesRegularExpression('/^\| Producción \*\*antes\*\* de desplegar `main` \| El número calculado/m', $seccion);
        $this->assertMatchesRegularExpression('/^\| Producción \*\*ya migrada\*\*[^|]*\| \*\*0\*\* \(ninguna\)/m', $seccion);
        $this->assertStringContainsString('Si sale otro número, parar', $seccion);
        $this->assertStringContainsString('php artisan migrate:status --database=copia', $this->guion());
    }

    public function test_ca13_el_guion_trae_las_consultas_de_cada_pantalla(): void
    {
        // Pantalla => [tablas que se consultan, si tiene buscador].
        $pantallas = [
            'En todas las pantallas (menú y campana)' => [['notifications', 'novedades_turno', 'colaboradores'], false],
            'Documentos y carpetas' => [['documentos', 'carpetas'], true],
            'Auditoría' => [['auditorias'], true],
            'Personas de campo' => [['colaboradores'], true],
            'Marcaciones' => [['marcaciones'], false],
            'En turno' => [['marcaciones'], true],
            'Derivaciones' => [['derivaciones'], true],
            'Supervisión' => [['supervisiones'], false],
            'Usuarios' => [['users'], true],
            'Seguridad CCTV' => [['casos_cctv'], false],
            'Usuarios HC' => [['usuarios_hc'], true],
            'Ingresos y egresos' => [['estadias'], true],
            'Tablas con buscador de los catálogos' => [['componentes', 'puntos_criticos', 'tipos_turno'], true],
        ];

        foreach ($pantallas as $pantalla => [$tablas, $busca]) {
            $seccion = $this->seccion("#### {$pantalla}\n");

            foreach (['MariaDB' => '`', 'PostgreSQL' => '"'] as $motor => $c) {
                $this->assertSame(1, preg_match("/^{$motor}\n\n```sql\n(.*?)\n```$/ms", $seccion, $m), "{$pantalla}: faltan las de {$motor}.");

                foreach ($tablas as $tabla) {
                    $this->assertStringContainsString("from {$c}{$tabla}{$c}", $m[1], "{$pantalla} ({$motor}): falta {$tabla}.");
                }

                if ($busca) {
                    $this->assertStringContainsString('<termino>', $m[1], "{$pantalla} ({$motor}): falta la búsqueda.");
                }

                $this->assertStringNotContainsString('?', $m[1], "{$pantalla} ({$motor}): quedó un parámetro sin poner.");
            }
        }
    }

    /** Lo que el guion permite añadir a una orden sin cambiarla. */
    private function normalizar(string $linea): string
    {
        $linea = preg_replace('/^entrypoint\.sh (?=php artisan )/', '', rtrim($linea));

        return preg_replace('/\b(mariadb|mysql|mysqldump) --defaults-extra-file=[^\s;|]+(?= )/', '$1', $linea);
    }

    private function guion(): string
    {
        return str_replace("\r", '', file_get_contents(base_path('docs/MUDANZA-AWS.md')));
    }

    /** @return list<string> el contenido de cada bloque de órdenes */
    private function bloques(): array
    {
        preg_match_all('/^```[a-z]*\n(.*?)^```$/ms', $this->guion(), $m);

        return array_map('rtrim', $m[1]);
    }

    /** Desde el título hasta el siguiente del mismo nivel o de uno superior. */
    private function seccion(string $titulo): string
    {
        $guion = $this->guion();
        $inicio = strpos($guion, "\n".$titulo);
        $this->assertNotFalse($inicio, "Falta la sección «{$titulo}».");

        $nivel = strspn($titulo, '#');
        $resto = substr($guion, $inicio + 1 + strlen($titulo));

        // Solo encabezados de markdown: dentro de un bloque, «#» no lleva a otro título de estos niveles.
        return preg_split('/^#{2,'.$nivel.'} /m', $resto)[0];
    }
}
