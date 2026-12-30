<?php

namespace Tests\Feature\Mudanza;

use App\Services\Avisos;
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
        'mariadb -t <<\'SQL\'',
        'mariadb -e "CREATE DATABASE documenta_clon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"',
        'set -o pipefail',
        'mysqldump --single-transaction --default-character-set=utf8mb4 repository_medellin | mysql documenta_clon',
        'echo $?',
        'mariadb -N -e "SELECT COUNT(*) FROM migrations" documenta_clon',
        'sh -c "ls database/migrations | wc -l"',
        'mariadb -N -e "SELECT COUNT(*) FROM componentes WHERE deleted_at IS NOT NULL" documenta_clon',
        'php artisan tinker --execute=\'echo DB::selectOne("SELECT COUNT(*) AS n FROM componentes WHERE deleted_at IS NOT NULL")->n, PHP_EOL;\'',
        'php artisan config:show app.timezone',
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
        // §1.5: mirar el servicio de AWS (solo lectura)
        'aws ecs describe-services --cluster <cluster> --services <servicio-web> --query "services[0].{deseadas:desiredCount,corriendo:runningCount,pendientes:pendingCount,definicion:taskDefinition,despliegues:deployments[].[status,taskDefinition]}"',
        'aws ecs list-tasks --cluster <cluster> --service-name <servicio-web>',
        'aws ecs describe-tasks --cluster <cluster> --tasks <tarea> --query "tasks[].[taskDefinitionArn,lastStatus]"',
        // §1.6: la base de la conexión `copia`
        'php artisan config:show database.connections.copia.database',
    ];

    /**
     * La parte 2, paso por paso: las líneas de sus bloques, todas y en su orden. Una orden que se
     * mueve, sobra o cambia de paso falla aquí, aunque sea válida en otro.
     */
    private const PARTE_2 = [
        '2.2' => [
            'mariadb -e "SHOW COLUMNS FROM documentos LIKE \'uuid\'" repository_medellin',
        ],
        'a)' => [
            'pgrep -af bin/deploy.sh',
            'cd <ruta>',
            'sudo -u www-data php artisan down',
            'sudo -u www-data php artisan up',
        ],
        'b)' => [
            'hostname',
            'cd <ruta_pruebas> && grep -c no-desplegar bin/deploy.sh',
            'pgrep -af bin/deploy.sh',
            'install -d -m 755 /etc/documenta',
            'touch /etc/documenta/no-desplegar',
            'cd <ruta_pruebas> && bash bin/deploy.sh; echo $?',
            'rm /etc/documenta/no-desplegar',
            'ls /etc/documenta/no-desplegar',
        ],
        'd)' => [
            'install -d -o root -g www-data -m 750 /opt/documenta-vuelta',
            'install -d -o www-data -g www-data -m 700 /opt/documenta-vuelta/archivos',
            'export AWS_BUCKET=<bucket_pruebas> AWS_DEFAULT_REGION=us-east-2',
            'echo "$AWS_BUCKET"',
            'aws sts get-caller-identity',
            'aws s3 ls "s3://$AWS_BUCKET/documentos/"',
            'echo prueba | aws s3 cp - "s3://$AWS_BUCKET/documentos/comprobar-solo-lectura"',
            'aws s3 rm "s3://$AWS_BUCKET/documentos/comprobar-solo-lectura"',
            'aws s3 ls s3://<bucket>/documentos/',
            'aws s3api get-object --bucket <bucket> --key <clave_de_un_archivo_real> /dev/null',
            'aws s3 ls "s3://$AWS_BUCKET/documentos/"',
            'exit',
            'ls ~www-data/.aws',
            'rm -rf /opt/documenta-vuelta',
            'cd <ruta>',
            'sudo -u www-data php artisan db:show',
            'DROP DATABASE IF EXISTS documenta_vuelta;',
        ],
        '2.4' => [
            'git fetch origin',
            'git diff --name-only origin/main...origin/develop -- database/migrations',
            'git rev-list --count --merges origin/main origin/develop --not v2.0',
            'git show origin/develop:docker/produccion/vulnerabilidades-aceptadas.txt',
            'git show origin/develop:CHANGELOG.md | grep -E -A3 "^##[[:space:]]+v2\\.$(($(git rev-list --count --merges origin/main origin/develop --not v2.0)+1))([[:space:]]|\\$)"',
            'mariadb -e "SHOW DATABASES LIKE \'documenta%\'"',
            'cd <ruta>',
            'sudo -u www-data php artisan config:show app.timezone',
            'pgrep -l \'mysqldump|mariadb-dump|mariadb-backup|mariabackup\'',
            'cd <ruta>',
            'sudo -u www-data php artisan down',
            'cd <ruta>',
            'sudo -u www-data php artisan migrate:status',
        ],
        'El jueves 31: el usuario de solo lectura entra' => [
            'php artisan config:show database.connections.copia.database',
            'php artisan migrate:status --database=copia',
        ],
        'aws.yml' => [
            'php artisan migrate --force',
            'php artisan tinker --execute=\'foreach (Schema::getTables(schema: "public") as $t) if (! in_array($t["name"], ["migrations", "sessions", "cache", "cache_locks", "jobs", "job_batches", "failed_jobs"]) && DB::table($t["name"])->exists()) echo "con datos: ", $t["name"], PHP_EOL; echo "revisada: ", DB::getDatabaseName(), PHP_EOL;\'',
            'aws ecs describe-services --cluster <cluster> --services <servicio-web> <servicio-programador> --query "services[].{servicio:serviceName,deseadas:desiredCount,despliegues:deployments[].[status,taskDefinition]}"',
            'aws ecs describe-task-definition --task-definition <revision> --query "taskDefinition.containerDefinitions[].image" --output text',
            'git fetch origin',
            'git rev-parse origin/main',
            'php artisan config:show app.version',
            'cat <ruta>/VERSION',
        ],
        '22:15' => [
            'COPIA_DB_CONNECTION=mariadb',
            'COPIA_DB_HOST=<puente>',
            'COPIA_DB_PORT=<puerto>',
            'COPIA_DB_DATABASE=repository_medellin',
            'COPIA_DB_USERNAME=<usuario_copia>',
            'php artisan tinker --execute=\'foreach (["database.connections.copia.password", "app.key"] as $c) echo $c, ": ", config($c) ? "puesta" : "SIN PONER", PHP_EOL;\'',
        ],
        '22:30' => [
            'php artisan down --secret=<palabra>',
        ],
        '22:45' => [
            'git fetch origin',
            'git rev-parse origin/main',
            'php artisan config:show app.version',
            'php artisan config:show app.timezone',
            'cat <ruta>/VERSION',
            'pgrep -af subir-archivos-s3',
            'grep -c no-desplegar <ruta>/bin/deploy.sh',
            'ls -l /etc/documenta/no-desplegar',
        ],
        '23:00' => [
            'pgrep -af bin/deploy.sh',
            'cd <ruta>',
            'sudo -u www-data php artisan down --retry=60',
            'install -d -m 755 /etc/documenta',
            'touch /etc/documenta/no-desplegar',
            'ls -l /etc/documenta/no-desplegar',
            'pgrep -af bin/deploy.sh',
            'crontab -l',
            'crontab -u www-data -l',
        ],
        '23:02' => [
            'mv /root/conteos-cierre.txt /root/conteos-cierre-<fecha>.txt',
            'install -d -m 700 /root/documenta-respaldos',
            'umask 077',
            'set -o noclobber',
            'set -o pipefail',
            'mysqldump --single-transaction --default-character-set=utf8mb4 repository_medellin | gzip > /root/documenta-respaldos/corte-<fecha>.sql.gz',
            'echo $?',
            'set +o noclobber',
            'gzip -t /root/documenta-respaldos/corte-<fecha>.sql.gz; echo $?',
            'zcat /root/documenta-respaldos/corte-<fecha>.sql.gz | tail -n 1',
            'ls -l /root/documenta-respaldos/',
        ],
        '23:03' => [
            'sudo -H env DOCUMENTA_DIR="<ruta>" AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2 bash -c \'bash /usr/local/sbin/subir-archivos-s3.sh >> /var/log/documenta/subir-archivos-s3.log 2>&1\'',
            'sudo tail -n 20 /var/log/documenta/subir-archivos-s3.log',
        ],
        '23:05' => [
            'php artisan config:show database.connections.copia.database',
            'php artisan migrate:status --database=copia',
            'php artisan migrate:status',
        ],
        '23:07' => [
            'php artisan datos:copiar copia',
            'php artisan datos:copiar copia --force',
        ],
        '23:20' => [
            'php artisan archivos:verificar',
            'find <ruta>/storage/app/private -type f \\( -path \'*/private/documentos/*\' -o -path \'*/private/usuarios-hc/*\' -o -path \'*/private/cierres/*\' \\) | wc -l',
            'aws s3 ls s3://<bucket>/documentos/ --recursive --summarize',
            'aws s3 ls s3://<bucket>/usuarios-hc/ --recursive --summarize',
            'aws s3 ls s3://<bucket>/cierres/ --recursive --summarize',
        ],
        '23:25' => [
            '<ip_aws> <dominio>',
        ],
        '23:55' => [
            'php artisan up',
        ],
        '00:00' => [
            'umask 077',
            'set -o noclobber',
            'mariadb -t repository_medellin < /root/conteos.sql > /root/conteos-apertura.txt',
            'test -s /root/conteos-apertura.txt; echo $?',
            'set +o noclobber',
            'diff /root/conteos-cierre.txt /root/conteos-apertura.txt',
            'php artisan miniaturas:generar',
        ],
        '2.7' => [
            'php artisan down',
            'rm /etc/documenta/no-desplegar',
            'cd <ruta>',
            'sudo -u www-data php artisan up',
            'rm /root/documenta-respaldos/corte-<fecha>.sql.gz',
        ],
        '2.8 Paso 1.' => [
            'php artisan down',
        ],
        '2.8 Paso 2.' => [
            'mariadb -e "CREATE DATABASE documenta_vuelta CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"',
            'GRANT ALL PRIVILEGES ON `documenta\\_vuelta`.* TO \'<usuario_app>\'@\'<origen_app>\';',
        ],
        '2.8 Paso 3.' => [
            'COPIA_DB_DATABASE=documenta_vuelta',
            'COPIA_DB_USERNAME=<usuario_vuelta>',
            'COPIA_DB_CONNECTION=mysql',
            'COPIA_DB_DATABASE=documenta_vuelta',
            'COPIA_DB_USERNAME=<usuario_vuelta>',
            'COPIA_DB_CONNECTION=mariadb',
            'php artisan config:show database.connections.copia.database',
            'php artisan migrate --database=copia --force',
            'mariadb -e "SHOW COLUMNS FROM documentos LIKE \'uuid\'" documenta_vuelta',
        ],
        '2.8 Paso 4.' => [
            'php artisan datos:copiar pgsql --hacia=copia',
            'php artisan datos:copiar pgsql --hacia=copia --force',
            'php artisan datos:copiar pgsql --hacia=copia --solo-verificar',
        ],
        '2.8 Paso 6.' => [
            'install -d -o root -g www-data -m 750 /opt/documenta-vuelta',
            'nano /opt/documenta-vuelta/consulta.sql',
            'mariadb --batch --skip-column-names documenta_vuelta < /opt/documenta-vuelta/consulta.sql > /opt/documenta-vuelta/lista.tsv',
            'chmod 644 /opt/documenta-vuelta/consulta.sql /opt/documenta-vuelta/lista.tsv /opt/documenta-vuelta/bajar-archivos-s3.sh',
        ],
        '2.8 Paso 7.' => [
            'DB_DATABASE=documenta_vuelta',
            'pgrep -af bin/deploy.sh',
            'cd <ruta>',
            'sudo -u www-data php artisan down --secret=<palabra>',
            'sudo -u www-data php artisan config:cache',
            'sudo -u www-data php artisan db:show',
            '<ip_vps> <dominio>',
        ],
        '2.8 Paso 8.' => [
            'sudo -u www-data php artisan up',
            'rm /etc/documenta/no-desplegar',
        ],
        '2.8 Paso 10.' => [
            'DROP USER IF EXISTS \'<usuario_vuelta>\'@\'<origen>\';',
            'DROP USER IF EXISTS \'<usuario_copia>\'@\'<origen>\';',
            'DROP USER IF EXISTS \'<usuario_clon>\'@\'<origen>\';',
            'rm -rf /opt/documenta-vuelta',
        ],
        '2.9' => [
            'git status --short',
            'git fetch origin',
            'git checkout <commit>',
            'composer install',
            'npm ci',
            'npm run build',
            'tar -czf ../build-<commit>.tar.gz -C public build',
            'scp ../build-<commit>.tar.gz <usuario>@<servidor>:',
            'cd <ruta>',
            'git -C <ruta> fetch origin',
            'git -C <ruta> reset --hard <commit>',
            'composer install --no-dev --optimize-autoloader',
            '[ ! -d <ruta>/public/build ] || rm -rf <ruta>/public/build.viejo',
            'rm -rf <ruta>/public/build.nuevo',
            'mkdir <ruta>/public/build.nuevo',
            'tar -xzf <carpeta_usuario>/build-<commit>.tar.gz -C <ruta>/public/build.nuevo --strip-components=1 --no-same-owner && chmod -R u=rwX,go=rX <ruta>/public/build.nuevo && test -s <ruta>/public/build.nuevo/manifest.json && { [ ! -d <ruta>/public/build ] || mv <ruta>/public/build <ruta>/public/build.viejo; } && mv <ruta>/public/build.nuevo <ruta>/public/build && rm -rf <ruta>/public/build.viejo; echo $?',
            'chown -R www-data:www-data <ruta>',
            'chmod -R ug+rwX <ruta>/storage <ruta>/bootstrap/cache',
            'sudo -u www-data php artisan optimize:clear',
            'sudo -u www-data php artisan config:cache',
            'sudo -u www-data php artisan route:cache',
            'sudo -u www-data php artisan view:cache',
            'systemctl reload apache2',
        ],
        'Probarlo antes del corte' => [
            'composer install',
            'npm ci',
            'npm run build',
            'tar -czf ../build-prueba.tar.gz -C public build',
            'scp ../build-prueba.tar.gz <usuario>@<servidor>:',
            'mkdir /root/prueba-build',
            'tar -xzf <carpeta_usuario>/build-prueba.tar.gz -C /root/prueba-build --no-same-owner && test -s /root/prueba-build/build/manifest.json; echo $?',
            'rm -rf /root/prueba-build <carpeta_usuario>/build-prueba.tar.gz',
        ],
        '2.10' => [
            'git fetch origin',
            'git diff --name-status origin/main...origin/develop',
            'php artisan programador:pendientes',
            'diff /root/conteos-cierre.txt /root/conteos-semana.txt',
        ],
        '2.12' => [
            'install -d -m 700 /root/documenta-respaldos',
            'umask 077',
            'set -o noclobber',
            'set -o pipefail',
            'mysqldump --single-transaction --default-character-set=utf8mb4 repository_medellin | gzip > /root/documenta-respaldos/final-<fecha>.sql.gz',
            'echo $?',
            'set +o noclobber',
            'gzip -t /root/documenta-respaldos/final-<fecha>.sql.gz; echo $?',
            'zcat /root/documenta-respaldos/final-<fecha>.sql.gz | tail -n 1',
            'rm /root/documenta-respaldos/corte-<fecha>.sql.gz',
        ],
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
        "/^GRANT ALL PRIVILEGES ON `documenta\\\\_vuelta`\.\* TO '<usuario_app>'@'<origen_app>'$/",
    ];

    public function test_ca18_el_guion_no_escribe_en_la_base_real(): void
    {
        // Un bloque escrito de otra forma no se revisaría: solo ``` y ```sql, sin sangría y cerrados.
        preg_match_all('/^[ \t>]*(?:```|~~~).*$/m', $this->guion(), $cercas);
        $abierto = false;
        foreach ($cercas[0] as $cerca) {
            $this->assertMatchesRegularExpression('/^```(sql)?$/', $cerca, 'Bloque que la prueba no sabe leer.');
            $this->assertFalse($abierto && $cerca !== '```', 'Hay un bloque sin cerrar.');
            $abierto = ! $abierto;
        }
        $this->assertFalse($abierto, 'Hay un bloque sin cerrar.');
        $this->assertDoesNotMatchRegularExpression('/<\/?(pre|code)\b/i', $this->guion(), 'Un bloque en HTML no se revisa.');
        $this->assertDoesNotMatchRegularExpression(
            '/^(?: {4}|\t)/m',
            preg_replace('/^```[a-z]*\n.*?^```$/ms', '', $this->guion()),
            'Texto con sangría de bloque de código.',
        );

        $ordenes = [];
        $previstas = [...self::ORDENES, ...array_merge(...array_values(self::PARTE_2))];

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
                    $this->assertContains($orden, $previstas, "Orden no prevista: {$linea}");
                    $ordenes[] = $orden;
                }
            }

            foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $sql)) as $sentencia) {
                if (($sentencia = trim($sentencia)) !== '') {
                    // La barra invertida manda órdenes al cliente (`\!`, `\.`): solo vale dentro de un texto
                    // entre comillas y en el `\_` de un GRANT.
                    $sinTextos = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/", "''", $sentencia);
                    if (str_starts_with($sentencia, 'GRANT ')) {
                        $sinTextos = str_replace('\_', '_', $sinTextos);
                    }
                    $this->assertStringNotContainsString('\\', $sinTextos, "Sentencia con barra invertida: {$sentencia}");
                    // Un `select` también escribe: solo se admite `INTO @variable`.
                    $this->assertDoesNotMatchRegularExpression('/\binto\b(?!\s+@)/i', $sentencia, "Sentencia que escribe: {$sentencia}");
                    $this->assertTrue(
                        (bool) array_filter(self::SENTENCIAS, fn ($patron) => preg_match($patron, $sentencia)),
                        "Sentencia no prevista: {$sentencia}",
                    );
                }
            }
        }

        $this->assertContains('php artisan migrate --database=copia --force', $ordenes, 'El guion no dice cómo migrar el clon.');
        $this->assertStringContainsString("GRANT SELECT ON `repository\_medellin`.* TO '<usuario_copia>'@'<origen>';", $this->guion());

        // A la base real solo se entra con el usuario que no puede escribir, y la aplicación nunca.
        foreach ($this->bloques() as $bloque) {
            if (str_contains($bloque, 'COPIA_DB_DATABASE=repository_medellin')) {
                $this->assertStringContainsString('COPIA_DB_USERNAME=<usuario_copia>', $bloque);
            }
            $this->assertDoesNotMatchRegularExpression('/^DB_DATABASE=repository_medellin/m', $bloque);
        }
        $this->assertNotContains('php artisan migrate --database=copia --force', $this->lineas('### 2.6 '), 'En el corte no se migra el origen.');
    }

    public function test_ca18_un_volcado_cortado_no_pasa_inadvertido(): void
    {
        $bloques = array_map(fn ($b) => implode("\n", array_map($this->normalizar(...), explode("\n", $b))), $this->bloques());
        $volcados = array_filter($bloques, fn ($b) => preg_match('/^mysqldump /m', $b));
        $this->assertNotEmpty($volcados);

        foreach ($volcados as $bloque) {
            $this->assertMatchesRegularExpression(
                '#\Aset -o pipefail\nmysqldump [^\n]*\| (mysql documenta_clon|gzip > /root/documenta-respaldos/(corte|final)-<fecha>\.sql\.gz)\necho \$\?\z#',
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
            '**En el ensayo no se escanea ningún QR, ni impreso ni creado allí:**',
            '**En la base del corte no se crea ningún dato inventado**',
            '**ninguno se abre ni se envía a un equipo sin la línea de `hosts`**',
            'producción se mira desde **otro equipo, sin esa línea**, solo para leer',
            'la línea **no se quita ni se pone durante la comparación**',
        ] as $comprobacion) {
            $this->assertStringContainsString($comprobacion, $seccion);
        }
        // Sin subdominio de ensayo (José, 2026-12-30): el celular se prueba en el corte, con el DNS cambiado.
        $this->assertStringNotContainsString('<subdominio>', $this->guion());
        $celular = preg_replace('/\s+/', ' ', $this->seccion('#### 23:50'));
        foreach (['CA-52', '**no se abre**', 'devolver el DNS', '1:00 a. m.'] as $dato) {
            $this->assertStringContainsString($dato, $celular);
        }
    }

    public function test_ca18_repetir_el_conteo_no_pisa_el_del_cierre(): void
    {
        $this->assertStringContainsString('**Si sale «cannot overwrite existing file», no se corrió nada, aunque después salga `0`:**', $this->seccion('### 1.9 '));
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

        // La de la copia sí está, con la misma cuenta en las dos bases.
        $cuentas = preg_grep('/FROM componentes WHERE deleted_at IS NOT NULL/', $this->lineas('### 1.10 '));
        $this->assertCount(2, $cuentas);
        $this->assertStringContainsString('documenta_clon', implode(' ', $cuentas));
        $this->assertStringContainsString('artisan tinker', implode(' ', $cuentas));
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

    public function test_ca17_el_guion_tiene_aviso_franja_y_hora_limite(): void
    {
        $antes = $this->seccion('### 2.5 ');
        $this->assertMatchesRegularExpression('/^\| Mié 30, noche \| José \| \*\*Propuesta, pendiente de José:\*\* aviso por la campana.*todos vuelven a iniciar sesión.*nadie marca/m', $antes);

        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.6 '));
        $this->assertStringContainsString('Todas las horas son de **Colombia**', $this->seccion('## Parte 2.'));
        $this->assertStringContainsString('**Franja: de 23:00 a 03:00**', $noche);
        $this->assertStringContainsString('**La decisión de abrir o volver se toma a más tardar a la 1:00 a. m. (hora de Colombia)**, las 06:00 UTC.', $noche);
        $this->assertStringContainsString('**Quién:** José. **A más tardar a la 1:00 a. m. (hora de Colombia).**', $noche);

        // Los pasos van en el orden de la noche, y la tabla de arriba dice las mismas horas.
        $horas = ['Antes de las 22:15', '22:15', '22:30', '22:45', '23:00', '23:02', '23:03', '23:05', '23:07', '23:17', '23:18', '23:20', '23:25', '23:45', '23:47', '23:50', '23:55', '00:00'];
        preg_match_all('/^#### (Antes de las \d\d:\d\d|\d\d:\d\d):/m', $this->seccion('### 2.6 '), $pasos);
        preg_match_all('/^\| (Antes de las \d\d:\d\d|\d\d:\d\d) \|/m', $this->seccion('### 2.6 '), $tabla);
        $this->assertSame($horas, $pasos[1]);
        $this->assertSame($horas, $tabla[1]);
    }

    public function test_ca19_el_guion_tiene_las_dos_vueltas_y_prueba_la_marca_solo_en_pruebas(): void
    {
        // Antes de abrir: se quita la marca y se abre el VPS.
        $antes = $this->lineas('### 2.7 ');
        $this->assertContains('rm /etc/documenta/no-desplegar', $antes);
        $this->assertContains('sudo -u www-data php artisan up', $antes);

        // Después de abrir: la base aparte, los datos, los archivos y reabrir, en ese orden.
        $this->assertEnOrden($this->lineas('### 2.8 '), [
            'php artisan down',
            'mariadb -e "CREATE DATABASE documenta_vuelta CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"',
            'php artisan migrate --database=copia --force',
            'mariadb -e "SHOW COLUMNS FROM documentos LIKE \'uuid\'" documenta_vuelta',
            'php artisan datos:copiar pgsql --hacia=copia',
            'php artisan datos:copiar pgsql --hacia=copia --force',
            'mariadb --batch --skip-column-names documenta_vuelta < /opt/documenta-vuelta/consulta.sql > /opt/documenta-vuelta/lista.tsv',
            'DB_DATABASE=documenta_vuelta',
            'sudo -u www-data php artisan up',
            'rm /etc/documenta/no-desplegar',
        ]);
        $this->assertStringContainsString('**temporal y de solo lectura**', $this->seccion('### 2.8 '));
        $this->assertCount(1, array_keys($this->lineas('### 2.8 '), 'sudo -u www-data php artisan up', true), 'El VPS se reabre una sola vez, al final.');

        // La conexión de la vuelta sale de lo que tenga producción: los dos casos, y el dato ya leído.
        $conexion = $this->seccion('### 2.2 ');
        $this->assertContains('mariadb -e "SHOW COLUMNS FROM documentos LIKE \'uuid\'" repository_medellin', $this->lineas('### 2.2 '));
        $this->assertStringContainsString("| `char(36)` | `COPIA_DB_CONNECTION=mysql` |\n| `uuid` | `COPIA_DB_CONNECTION=mariadb` |", $conexion);
        $this->assertStringContainsString('**En producción es `char(36)`**', $conexion);

        $ensayos = $this->seccion('### 2.3 ');
        foreach (['#### a) Vuelta de antes de abrir', '#### c) Vuelta de los datos', '#### d) Vuelta de los archivos'] as $ensayo) {
            $this->assertStringContainsString($ensayo, $ensayos);
        }

        // El guion de despliegue solo se llama en el ensayo de la marca, en el servidor de pruebas.
        $marca = $this->seccion('#### b) ');
        $this->assertStringContainsString('**Nunca en producción.**', $marca);
        $this->assertStringContainsString('en el **servidor de pruebas**', $marca);
        $llamadas = fn (array $lineas) => array_values(preg_grep('/\b(bash|sh|\.\/)\s*\S*deploy\.sh/', $lineas));
        $this->assertSame(['cd <ruta_pruebas> && bash bin/deploy.sh; echo $?'], $llamadas($this->lineas('#### b) ')));
        $this->assertSame($llamadas($this->lineas('#### b) ')), $llamadas(explode("\n", implode("\n", $this->bloques()))));
    }

    public function test_ca47_el_guion_hace_la_ultima_pasada_y_verifica_antes_de_abrir(): void
    {
        $this->assertEnOrden($this->lineas('### 2.6 '), [
            'sudo -u www-data php artisan down --retry=60',
            'touch /etc/documenta/no-desplegar',
            'sudo -H env DOCUMENTA_DIR="<ruta>" AWS_BUCKET=<bucket> AWS_DEFAULT_REGION=us-east-2 bash -c \'bash /usr/local/sbin/subir-archivos-s3.sh >> /var/log/documenta/subir-archivos-s3.log 2>&1\'',
            'php artisan datos:copiar copia',
            'php artisan datos:copiar copia --force',
            'php artisan archivos:verificar',
            'aws s3 ls s3://<bucket>/documentos/ --recursive --summarize',
            'php artisan up',
        ]);

        $this->assertCount(1, array_keys($this->lineas('### 2.6 '), 'php artisan up', true), 'Se abre una sola vez.');

        $verificar = preg_replace('/\s+/', ' ', $this->seccion('#### 23:20'));
        $this->assertStringContainsString('La última pasada tiene que haber terminado.', $verificar);
        $this->assertStringContainsString('«Faltan: 0. Con otro tamaño: 0.», sin «Sin ruta válida», y código 0.', $verificar);
        $this->assertStringContainsString('si sigue, §2.7', $verificar);
    }

    public function test_ca54_el_guion_enciende_el_servicio_sin_dejar_que_migre_la_version_vieja(): void
    {
        $plano = fn (string $titulo) => preg_replace('/\s+/', ' ', $this->seccion($titulo));

        $reglas = $plano('#### Encender o cambiar el servicio');
        foreach ([
            '1. **Nunca cambiar de versión y subir de 0 en el mismo paso.**',
            '**Si** ya se hizo junto: poner el servicio en 0',
            '2. **Antes de subir:** el servicio tiene **un solo despliegue** y **apunta a la revisión nueva**',
            '**Si no:** no se sube',
            '3. **Al encender desde 0, vigilar que no aparezca una segunda tarea.** **Si aparece:** detener todo',
            '**Con el servicio ya encendido, dos tareas a la vez son lo normal**',
            '**no se sigue sobre esa base.** Se recrea (en el corte, `<base_prod_2>`) y se repite',
            '**para volver a subir en una vuelta atrás**',
            '**Estas órdenes no se han probado**',
        ] as $regla) {
            $this->assertStringContainsString($regla, $reglas);
        }

        // Lo que el guion manda a AWS sobre ECS solo mira.
        foreach (preg_grep('/\baws ecs\b/', explode("\n", implode("\n", $this->bloques()))) as $orden) {
            $this->assertMatchesRegularExpression('/^aws ecs (describe|list)-/', $orden);
        }

        // En el corte, en pasos separados y en este orden: en 0, revisión, mantenimiento y subir.
        $paso = $plano('#### 22:15').$plano('#### 22:30');
        $antes = -1;
        foreach (['El servicio web en **0**', 'Cambiar la revisión, **todavía en 0**', '**un solo despliegue**, con la **revisión nueva**', '**Todavía no se sube:**', 'php artisan down --secret=<palabra>', '**en otro paso, subir a una tarea**', '**Si aparece una segunda tarea:** detener todo'] as $parte) {
            $donde = strpos($paso, $parte);
            $this->assertNotFalse($donde, "Falta entre las 22:15 y las 22:30: {$parte}");
            $this->assertGreaterThan($antes, $donde, "Fuera de orden: {$parte}");
            $antes = $donde;
        }

        // Si hay que repetir sobre la segunda base, lo mismo: el mantenimiento antes de subir.
        $repetir = $plano('#### 23:17');
        $this->assertMatchesRegularExpression('/web en 0; .*`down --secret`.*un solo despliegue; y \*\*después\*\* subir/', $repetir);

        // Donde se vuelve a encender o a cambiar el servicio, las reglas se nombran.
        foreach (['#### 22:45', '#### 23:17', '### 2.7 ', '### 2.8 ', '### 2.10 '] as $titulo) {
            $this->assertStringContainsString('tres reglas', $plano($titulo), "{$titulo}: faltan las tres reglas de §1.5.");
        }
        $this->assertStringContainsString('las tres reglas de §1.5', $plano('### 1.6 '));
    }

    public function test_ca18_cada_paso_del_corte_y_de_la_vuelta_trae_solo_sus_ordenes(): void
    {
        $guion = $this->guion();
        $pasos = [];
        $titulo = '';
        $dentro = false;

        foreach (explode("\n", substr($guion, strpos($guion, "\n## Parte 2.") + 1)) as $linea) {
            if (str_starts_with($linea, '```')) {
                $dentro = ! $dentro;
            } elseif ($dentro) {
                if ($linea !== '') {
                    $pasos[$titulo][] = $this->normalizar($linea);
                }
            } elseif (preg_match('/^\*\*(Paso \d+\.)/', $linea, $m)) {
                $titulo = "2.8 {$m[1]}";
            } elseif (preg_match('/^#{2,4} (.+)$/', $linea, $m)) {
                $titulo = preg_match('/^(Antes de las \d\d:\d\d|\d\d:\d\d|2\.\d+|[a-d]\)|`aws\.yml`)/', $m[1], $n) ? str_replace('`', '', $n[1]) : $m[1];
            }
        }

        $this->assertSame(array_keys(self::PARTE_2), array_keys($pasos));
        foreach (self::PARTE_2 as $paso => $ordenes) {
            $this->assertSame($ordenes, $pasos[$paso], "Las órdenes de «{$paso}» no son las previstas.");
        }
    }

    public function test_ca18_nada_corre_contra_la_copia_sin_ver_antes_que_base_es(): void
    {
        $conCopia = preg_grep('/--database=copia/', $this->bloques());
        $this->assertNotEmpty($conCopia);

        foreach ($conCopia as $bloque) {
            $this->assertMatchesRegularExpression('/\A(entrypoint\.sh )?php artisan config:show database\.connections\.copia\.database\n/', $bloque);
        }

        foreach (['### 1.6 ' => 'documenta_clon', '#### 23:05' => 'repository_medellin', '### 2.8 ' => 'documenta_vuelta'] as $titulo => $base) {
            $this->assertMatchesRegularExpression("/(tiene que decir|primero) \*{0,2}`{$base}`/", $this->seccion($titulo));
        }
    }

    public function test_ca19_volver_no_deja_a_nadie_escribiendo_en_aws_ni_nada_abierto(): void
    {
        $plano = fn (string $titulo) => preg_replace('/\s+/', ' ', $this->seccion($titulo));

        foreach ([
            // Antes de abrir: la palabra deja de servir y ningún equipo sigue apuntando a AWS.
            '### 2.7 ' => ['sin `--secret`, para que la palabra deje de servir', '**En cada equipo** que puso `<ip_aws> <dominio>`: quitarla', '**Pasadas las 23:47**, con el DNS ya cambiado', '**Si salió bien, el paso 5 no va**', '**volver a poner la marca** (`touch /etc/documenta/no-desplegar`), §2.9 y después el paso 5', 'borrar las cookies', '**ya no** muestra `<ip_aws>`', '**Migra la base real y abre el sitio él solo**', '**también si falla**'],
            // Después de una vuelta de verdad, lo que el guion nombra quedó viejo y no se borra la base en uso.
            '### 2.8 ' => ['**Desde aquí, producción es `documenta_vuelta`.** La parte 2 **no se reutiliza sin reescribirla**', '**No se corre ningún `DROP DATABASE` de este guion.**', 'AWS apaga el puente y José cierra el túnel.', '`DocumentaFotosReales` en «no»', 'quita las variables `AWS_ANUNCIAR_VERSION` y `AWS_URL_PUBLICA`', 'sus secretos `COPIA_DB_*`', '**`<usuario_app>` no:**', 'borra la carpeta de trabajo'],
            '#### d) ' => ['**Si dice `documenta_vuelta`, o no se ve claro, no se borra.**'],
        ] as $titulo => $frases) {
            foreach ($frases as $frase) {
                $this->assertStringContainsString($frase, $plano($titulo), $titulo);
            }
        }
    }

    public function test_ca49_no_se_abre_con_vulnerabilidades_sin_atender(): void
    {
        foreach (['### 2.1 ', '#### 22:45', '#### 23:45'] as $titulo) {
            $seccion = preg_replace('/\s+/', ' ', $this->seccion($titulo));
            $this->assertStringContainsString('CA-49', $seccion, $titulo);
            $this->assertMatchesRegularExpression('/ninguna (vulnerabilidad )?alta o crítica sin atender o sin aceptar por escrito/', $seccion, $titulo);
            $this->assertStringContainsString('PA-37', $seccion, $titulo);
        }
    }

    public function test_ca18_se_comprueba_el_origen_al_abrir_y_a_la_semana(): void
    {
        $this->assertStringContainsString('**Primero: el origen sigue igual, «al abrir» (CA-18).**', $this->seccion('#### 00:00'));
        $this->assertContains('diff /root/conteos-cierre.txt /root/conteos-apertura.txt', $this->lineas('#### 00:00'));
        $this->assertMatchesRegularExpression('/^\| A la semana \| José \|.*`semana`.*CA-18/m', $this->seccion('### 2.10 '));
    }

    public function test_ca49_aws_yml_a_mano_dice_que_sale_y_como_se_ve_el_commit(): void
    {
        $seccion = preg_replace('/\s+/', ' ', $this->seccion('#### `aws.yml` a mano'));

        foreach ([
            '| **0** | Termina en verde, con el aviso «El servicio web pide 0 tareas»',
            '**Verde no prueba que la tarea arranque**',
            '**Si el `main` que se corre todavía no tiene COR-09**',
            '**rojo en «Esperar y comprobar la version en servicio»**, con «El balanceador no ve sanas las tareas.».',
            '| **1 o más** | Termina en verde.',
            'la **última revisión registrada**',
            '**El miércoles 30 en la noche**, solo para construir',
            '**Esa es la imagen del corte**',
            '**eso no permite abrir producción**',
            'Ya no se publica `ensayo/aws-4` ni hace falta el commit vacío',
            '**Propuesta, pendiente de José (CAL-35):** apunta a **`<base_ensayo>`**',
            'El flujo **no migra `<base_prod>` ni `<base_prod_2>`**',
            '`AWS_ANUNCIAR_VERSION` **sin poner**',
            'Cualquier otro rojo no se da por bueno',
            'puede salir con él ya desplegado',
            'escribe en `avisos`, y `datos:copiar` se negaría',
            '**un solo despliegue**',
            '**el mismo commit**, completo',
        ] as $frase) {
            $this->assertStringContainsString($frase, $seccion);
        }

        // Lo que dice del flujo, contra el flujo.
        $flujo = file_get_contents(base_path('.github/workflows/aws.yml'));
        $this->assertStringContainsString('Esperar y comprobar la version en servicio', $flujo);
        $this->assertStringContainsString('El balanceador no ve sanas las tareas.', $flujo);
        $this->assertStringContainsString('El servicio web pide 0 tareas', $flujo);
        $this->assertStringContainsString('--task-definition "$familia"', $flujo);
        $this->assertStringNotContainsString('--desired-count', $flujo);
    }

    public function test_ca05_en_el_corte_las_horas_se_comparan_a_ojo_antes_de_abrir(): void
    {
        $antes = $this->normalizar($this->seccion('### 2.5 '));
        foreach ([
            'antes de las 23:00',
            'Escoger **una marcación y un registro de auditoría**',
            '**la hora que muestra el VPS** (CA-05)',
            '**El papel no lleva nombres ni cédulas**',
        ] as $frase) {
            $this->assertStringContainsString($frase, $antes);
        }

        // La comparación va en la lista de las 23:25, antes de la decisión de abrir.
        $this->assertStringContainsString(
            'comparar la hora. **Las dos tienen que coincidir. Si no coincide una, no se abre:** §2.7.',
            $this->normalizar($this->seccion('#### 23:25')),
        );
        $this->assertStringContainsString('(CA-05)', $this->seccion('#### 23:45'));
    }

    public function test_ca49_la_noche_del_corte_solo_se_acepta_lo_que_jose_dijo(): void
    {
        $seccion = preg_replace('/\s+/', ' ', $this->seccion('#### 22:45'));
        foreach ([
            '**No se abre sin aceptación escrita.**',
            'esa noche no se reconstruye',
            '| Alta nueva del sistema base y sin arreglo publicado | José puede aceptarla por escrito esa noche |',
            '**antes de las 23:00**, con el VPS todavía abierto, **no se empieza**; **después de las 23:00**, **se vuelve atrás (§2.7)**',
            '| De un paquete de la aplicación y con arreglo publicado | **No se abre** |',
            '| Crítica | **No se acepta esa noche: no se abre** |',
            '| Alta de la aplicación sin arreglo, o del sistema base con arreglo | **PA-55, abierta. Mientras tanto, no se abre** |',
            '| Cualquier otro caso | **No se abre** |',
        ] as $frase) {
            $this->assertStringContainsString($frase, $seccion);
        }

        $pendientes = $this->seccion('### 2.1 ');
        $this->assertMatchesRegularExpression('/\| \*\*PA-55\*\*:[^\n]*\*\*Mientras esté abierta, si esa noche sale una alta nueva de ese tipo, no se abre\*\*/u', $pendientes);
        $this->assertMatchesRegularExpression('/\| \*\*PA-56\*\*:[^\n]*componentes eliminados[^\n]*\*\*Condición para fijar la fecha del corte\*\*/u', $pendientes);
    }

    public function test_ca56_cada_encendido_desde_cero_se_anota(): void
    {
        $this->assertStringContainsString(
            '**Cada encendido desde 0 se anota** (CA-56), con la **hora** y el **resultado** (cuántas tareas aparecieron, de qué revisión y si quedó estable): en cada ensayo, en el corte a las 22:30 y al volver a subir en una vuelta.',
            preg_replace('/\s+/', ' ', $this->seccion('#### Encender o cambiar el servicio')),
        );

        foreach (['#### 22:30', '### 2.7 ', '### 2.8 '] as $titulo) {
            $this->assertMatchesRegularExpression(
                '/[Aa]not[^.]*hora y el resultado[^.]*\(CA-56\)/u',
                preg_replace('/\s+/', ' ', $this->seccion($titulo)),
                $titulo,
            );
        }
    }

    public function test_ca53_no_se_cierra_ni_se_marca_con_un_despliegue_en_curso(): void
    {
        $mirar = 'pgrep -af bin/deploy.sh';

        $this->assertEnOrden($this->lineas('#### a) '), [$mirar, 'sudo -u www-data php artisan down']);
        $this->assertEnOrden($this->lineas('#### b) '), [$mirar, 'touch /etc/documenta/no-desplegar']);
        // Antes de cerrar y otra vez con la marca puesta: uno que arrancó entre las dos reabriría.
        $this->assertEnOrden($this->lineas('#### 23:00'), [$mirar, 'sudo -u www-data php artisan down --retry=60', 'touch /etc/documenta/no-desplegar', $mirar]);
        $this->assertEnOrden($this->lineas('### 2.8 '), [$mirar, 'sudo -u www-data php artisan down --secret=<palabra>']);

        $seccion = preg_replace('/\s+/', ' ', $this->seccion('#### 23:00'));
        foreach (['En GitHub, ningún «Desplegar» corriendo ni en cola', 'esperar a que termine y mirar otra vez', '**repetir el `down`**'] as $frase) {
            $this->assertStringContainsString($frase, $seccion);
        }
    }

    public function test_ca18_la_aplicacion_del_vps_no_apunta_a_la_vuelta_antes_de_copiar(): void
    {
        // Ni en un bloque ni en el texto: antes de «Todo coincide» el VPS no usa la base nueva.
        $vuelta = $this->seccion('### 2.8 ');
        $this->assertSame(1, preg_match('/(?<!COPIA_)DB_DATABASE=documenta_vuelta/', $vuelta, $m, PREG_OFFSET_CAPTURE));
        $copia = strpos($vuelta, 'php artisan datos:copiar pgsql --hacia=copia --force');
        $this->assertNotFalse($copia);
        $this->assertGreaterThan($copia, $m[0][1]);
    }

    public function test_ca54_la_clave_de_la_copia_se_carga_antes_y_se_comprueba_sin_mostrarla(): void
    {
        $antes = preg_replace('/\s+/', ' ', $this->seccion('### 2.5 '));
        $this->assertStringContainsString('**con su clave puesta por José en el secreto `COPIA_DB_PASSWORD`**', $antes);
        $this->assertStringContainsString('**después del último ensayo y de su borrado**', $antes);
        $this->assertContains('php artisan migrate:status --database=copia', $this->lineas('#### El jueves 31'));

        // La comprobación solo dice si está: nunca imprime el valor.
        $orden = implode("\n", preg_grep('/tinker/', $this->lineas('#### 22:15')));
        $this->assertStringContainsString('"database.connections.copia.password"', $orden);
        $this->assertStringContainsString('config($c) ? "puesta" : "SIN PONER"', $orden);
        $this->assertStringContainsString('**el secreto `COPIA_DB_PASSWORD`**', $this->seccion('#### 22:15'));
    }

    public function test_ca19_publicar_a_mano_no_necesita_rsync_y_se_prueba_antes(): void
    {
        $this->assertDoesNotMatchRegularExpression('/^rsync /m', implode("\n", $this->bloques()));

        // La carpeta se cambia entera y la vieja solo se borra si la nueva quedó puesta.
        $cambio = implode("\n", preg_grep('/^tar -xzf .*-C <ruta>/', $this->lineas('### 2.9 ')));
        $this->assertMatchesRegularExpression(
            '/^tar .*&& test -s <ruta>\/public\/build\.nuevo\/manifest\.json && \{ \[ ! -d <ruta>\/public\/build \] \|\| mv <ruta>\/public\/build <ruta>\/public\/build\.viejo; \} && mv <ruta>\/public\/build\.nuevo <ruta>\/public\/build && rm -rf <ruta>\/public\/build\.viejo; echo \$\?$/',
            $cambio,
        );

        // La prueba no escribe en el sitio.
        $prueba = implode("\n", $this->lineas('#### Probarlo antes'));
        $this->assertStringContainsString('scp ../build-prueba.tar.gz', $prueba);
        $this->assertDoesNotMatchRegularExpression('/public\/build|<ruta>|\bmv /', $prueba);
        $this->assertStringContainsString('Probar la copia de `public/build` de §2.9', $this->seccion('### 2.5 '));
    }

    public function test_ca57_la_direccion_publica_no_se_pone_hasta_que_el_dns_apunte_a_aws(): void
    {
        $this->assertStringContainsString('La variable `AWS_URL_PUBLICA` **sin poner** hasta que el DNS', $this->seccion('#### `aws.yml` a mano'));
        $this->assertStringContainsString('La variable `AWS_URL_PUBLICA` sin poner', $this->seccion('#### 22:45'));
        $this->assertStringContainsString('José pone en GitHub la variable `AWS_URL_PUBLICA` = `https://<dominio>`', $this->seccion('#### 00:00'));
        $this->assertStringContainsString('quitar `AWS_ANUNCIAR_VERSION` y `AWS_URL_PUBLICA`', preg_replace('/\s+/', ' ', $this->seccion('### 2.7 ')));
        // No antes: en toda la noche solo se pone después de abrir.
        $this->assertSame(1, substr_count($this->guion(), 'variable `AWS_URL_PUBLICA` = '));
        $this->assertStringContainsString(
            'sin poner hasta que el DNS apunte a AWS',
            file_get_contents(base_path('docs/DESPLIEGUE-AWS.md')),
        );
    }

    public function test_ca19_repetir_la_copia_de_build_no_pierde_la_unica_que_queda(): void
    {
        // Cortado entre los dos `mv` no hay `public/build`: la anterior no se borra y el cambio se puede repetir.
        $this->assertEnOrden($this->lineas('### 2.9 '), ['cd <ruta>', '[ ! -d <ruta>/public/build ] || rm -rf <ruta>/public/build.viejo', 'rm -rf <ruta>/public/build.nuevo', 'mkdir <ruta>/public/build.nuevo']);
        $this->assertSame([], preg_grep('/^rm\b.*build\.viejo/', $this->lineas('### 2.9 ')), 'Borra la anterior sin mirar si hay otra.');
        $this->assertStringContainsString(
            'volver a entrar como `root` y **repetir el bloque entero, desde `cd <ruta>`**',
            preg_replace('/\s+/', ' ', $this->seccion('### 2.9 ')),
        );
    }

    public function test_ca19_el_paquete_de_build_no_ensucia_el_repositorio(): void
    {
        // La noche de publicar empieza exigiendo que `git status --short` no diga nada.
        foreach (['### 2.9 ', '#### Probarlo antes'] as $titulo) {
            $paquete = preg_grep('/^(tar -czf|scp) /', $this->lineas($titulo));
            $this->assertNotEmpty($paquete, $titulo);
            foreach ($paquete as $orden) {
                $this->assertMatchesRegularExpression('/^(tar -czf|scp) \.\.\/build-/', $orden, $titulo);
            }
        }
    }

    public function test_ca19_lo_que_borra_o_cambia_duenos_no_depende_de_la_carpeta_actual(): void
    {
        // Pegado desde `/root`, o tras un `cd` que falló, un `chown -R .` le cambia el dueño a las llaves.
        preg_match_all('/(?<!`)`([^`\n]+)`(?!`)/', preg_replace('/^```[a-z]*\n.*?^```$/ms', '', $this->guion()), $sueltas);
        $lineas = [...explode("\n", implode("\n", $this->bloques())), ...$sueltas[1]];

        foreach ($lineas as $linea) {
            foreach (preg_split('/&&|\|\||[;|{}]/', $linea) as $orden) {
                $orden = preg_replace('/^\s*(sudo (-H )?(-u \S+ )?)?/', '', $orden);
                $palabras = preg_split('/\s+/', trim($orden));
                $opciones = preg_grep('/^-/', $palabras);
                $rutas = array_values(array_diff(array_slice($palabras, 1), $opciones));

                if (in_array($palabras[0], ['chown', 'chmod'], true) && preg_grep('/^-[a-zA-Z]*R|^--recursive$/', $opciones)) {
                    array_shift($rutas); // el dueño o el modo
                } elseif (! ($palabras[0] === 'mv' || ($palabras[0] === 'rm' && preg_grep('/^-[a-zA-Z]*[rR]|^--recursive$/', $opciones)))) {
                    $this->assertDoesNotMatchRegularExpression('/^git reset( -\S+)* [^-]/', $orden, "`git reset` sin decir dónde: {$linea}");

                    continue;
                }

                foreach ($rutas as $ruta) {
                    $this->assertMatchesRegularExpression('#^(/[^/]|<ruta>(/|$)|<carpeta_usuario>/)#', $ruta, "Ruta relativa: {$linea}");
                }
            }
        }
    }

    public function test_ca49_no_se_empieza_si_produccion_saldria_como_beta(): void
    {
        // El día antes y a las 22:45: antes de las 23:00 parar no cuesta nada.
        foreach (['#### `aws.yml` a mano', '#### 22:45'] as $titulo) {
            $this->assertEnOrden($this->lineas($titulo), ['php artisan config:show app.version', 'cat <ruta>/VERSION']);
            $seccion = preg_replace('/\s+/', ' ', $this->seccion($titulo));
            $this->assertMatchesRegularExpression('/la misma versión( en las dos)?\*{0,2}, `v2\.` y un número, \*\*sin `-beta`\*\*/u', $seccion, $titulo);
            // El «Si no» de esta comprobación, no el de otra de la misma sección.
            $this->assertMatchesRegularExpression('/\*\*sin `-beta`\*\*(?:(?!\*\*Sale:).)*?\*\*Si no:\*\* (\*\*)?no se empieza/u', $seccion, $titulo);
        }

        // Las dos órdenes leen lo mismo: el archivo `VERSION`, que escriben la imagen y el despliegue.
        $this->assertStringContainsString("base_path('VERSION')", file_get_contents(base_path('config/app.php')));
        $this->assertStringContainsString('echo "$VERSION" > VERSION', file_get_contents(base_path('bin/deploy.sh')));
        $this->assertStringContainsString('echo "$VERSION" > VERSION', file_get_contents(base_path('docker/produccion/Dockerfile')));
        $this->assertStringContainsString('VERSION="v2.$((N + 1))-beta.$K"', file_get_contents(base_path('.github/workflows/aws.yml')));
    }

    public function test_ca26_las_cuentas_con_acceso_se_listan_sin_escribir_ni_mostrar_claves(): void
    {
        $this->assertContains('mariadb -t <<\'SQL\'', $this->lineas('### 1.6 '));
        $orden = implode("\n", preg_grep('/USER_PRIVILEGES/', $this->bloques()));
        foreach (['USER_PRIVILEGES', 'SCHEMA_PRIVILEGES', 'TABLE_PRIVILEGES', 'COLUMN_PRIVILEGES', 'mysql.roles_mapping'] as $de) {
            $this->assertStringContainsString($de, $orden);
        }
        // Los permisos de la base pueden estar dados con comodín: se compara al revés.
        $this->assertStringContainsString("'repository_medellin' LIKE TABLE_SCHEMA", $orden);
        // Un rol que lee todo el servidor no sale en `information_schema`. A `mysql.user` solo se entra así.
        $roles = "SELECT User AS rol_que_lee_todo FROM mysql.user WHERE is_role = 'Y' AND Select_priv = 'Y';";
        $this->assertSame(1, substr_count($orden, $roles));
        $this->assertDoesNotMatchRegularExpression('/password|authentication_string|global_priv|mysql\.user\b|SHOW GRANTS/i', str_replace($roles, '', $orden));

        // Vistas y procedimientos que leen con los permisos de quien los creó: la lista de cuentas no los ve.
        foreach (['information_schema.VIEWS', 'information_schema.ROUTINES'] as $de) {
            $this->assertStringContainsString("FROM {$de} WHERE SECURITY_TYPE = 'DEFINER'", $orden);
        }

        $seccion = preg_replace('/\s+/', ' ', $this->seccion('### 1.6 '));
        foreach ([
            "menos `'PUBLIC'@''`: **quiere decir todas las cuentas del servidor**. Si sale, José lo lleva a Edwar.",
            '**La lista de cuentas no los cubre.**',
            '**Toda cuenta con alcance «todo el servidor» se revisa aunque diga «no lee»**',
            'Cada cuenta que la segunda tabla dé con uno de ellos lee la base.',
        ] as $frase) {
            $this->assertStringContainsString($frase, $seccion);
        }
        $this->assertStringContainsString('**Si aparece una cuenta que nadie reconoce:** **no se borra ni se cambia**', $seccion);
        $this->assertStringContainsString('**el corte no se decide** hasta saber de quién es', $seccion);
    }

    public function test_ca54_probar_el_puente_antes_es_una_propuesta_con_camino_si_no(): void
    {
        $antes = preg_replace('/\s+/', ' ', $this->seccion('### 2.5 '));
        $this->assertStringContainsString('**Propuesta, pendiente de José:** comprobar que ese usuario entra', $antes);
        $this->assertStringContainsString('**Si José dice que no** a probarlo, se estrena a las 23:05 con el VPS cerrado', $antes);

        $paso = preg_replace('/\s+/', ' ', $this->seccion('#### El jueves 31'));
        $this->assertStringContainsString('**Propuesta, pendiente de José.**', $paso);
        $this->assertStringContainsString('**Si José dice que no**, este paso no se hace', $paso);
        $this->assertStringContainsString('antes solo se comprueba a las 22:15 que el secreto está puesto', $paso);
    }

    public function test_ca19_el_down_y_up_va_despues_de_comprobar_el_despliegue(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        $this->assertMatchesRegularExpression('/snapshot del VPS\*\*.*\*\*comprobar el despliegue\*\*.*\*\*Solo con el despliegue bien:\*\* el `down` y `up` de §2\.3 a\), con ese mismo snapshot/u', $noche);
        $this->assertStringContainsString('**Si el despliegue falla,** esa noche no se hace y **no queda noche de reserva** (CAL-40): decide José', $noche);

        $ensayo = preg_replace('/\s+/', ' ', $this->seccion('#### a) '));
        $this->assertStringContainsString('el **miércoles 30, después de comprobar el despliegue a `main`**', $ensayo);
        $this->assertStringContainsString('**no queda noche de reserva**, porque el jueves es la del corte (CAL-40): decide José.', $ensayo);
        $this->assertDoesNotMatchRegularExpression('/jueves 31 en la noche/u', $noche.$ensayo);
        $this->assertStringContainsString('**Corte del 31 de diciembre:** a), el **miércoles 30**', $this->seccion('### 2.3 '));
    }

    public function test_ca20_no_se_saca_snapshot_con_una_base_temporal_con_datos_reales(): void
    {
        foreach (['### 1.11 ', '### 2.4 ', '#### Antes de las 22:15'] as $titulo) {
            $this->assertMatchesRegularExpression(
                '/No se saca( snapshot| ninguno)? mientras exista una base temporal con datos reales; se borran antes/u',
                preg_replace('/\s+/', ' ', $this->seccion($titulo)),
                $titulo,
            );
        }
        $this->assertDoesNotMatchRegularExpression('/propuesta:?,? (PA-5[023]|no sacar|la noche del)/iu', $this->guion());
    }

    public function test_ca53_la_identidad_de_lectura_se_comprueba_y_la_llave_se_borra(): void
    {
        $this->assertEnOrden($this->lineas('#### d) '), [
            'export AWS_BUCKET=<bucket_pruebas> AWS_DEFAULT_REGION=us-east-2',
            'aws sts get-caller-identity',
            'echo prueba | aws s3 cp - "s3://$AWS_BUCKET/documentos/comprobar-solo-lectura"',
            'aws s3 rm "s3://$AWS_BUCKET/documentos/comprobar-solo-lectura"',
            'aws s3 ls s3://<bucket>/documentos/',
            'aws s3api get-object --bucket <bucket> --key <clave_de_un_archivo_real> /dev/null',
            'aws s3 ls "s3://$AWS_BUCKET/documentos/"',
            'exit',
            'ls ~www-data/.aws',
        ]);
        $paso = preg_replace('/\s+/', ' ', $this->seccion('#### d) '));
        foreach ([
            '**directo al VPS**',
            '**nunca por el chat ni por correo**',
            '| `get-caller-identity` | La identidad temporal que AWS acaba de crear (la respuesta no se copia) | La de subida del VPS u otra |',
            '| `cp` (escribir) | Sale un error con «AccessDenied» | No sale ningún error: puede escribir |',
            '| `rm` (borrar) | «AccessDenied» | «delete:»: puede borrar |',
            '| `ls` de `<bucket>` | «AccessDenied» | Lista: ve el bucket real |',
            '| `get-object` de `<bucket>` | «AccessDenied» | Devuelve los datos del objeto: lee el bucket real |',
            '**Sale:** «InvalidAccessKeyId» o «AccessDenied». **Si lista,** la identidad sigue viva',
            'Cualquier otro mensaje no prueba nada',
            'AWS confirma desde su consola que borró la identidad, y la constancia lo dice',
            '**Al terminar, el mismo día.**',
            'AWS **borra la identidad**',
            '**La constancia anota**',
            '**La llave no se anota.**',
        ] as $frase) {
            $this->assertStringContainsString($frase, $paso);
        }
        // En las dos ramas «Si no»: se borran el mismo día aunque algo falle.
        $this->assertSame(2, substr_count($paso, '**La identidad y la llave se borran hoy, salga como salga.**'));
        // Pegado junto con el `exit`, el `ls` fallaría por falta de credenciales con la identidad viva.
        $this->assertContains('aws s3 ls "s3://$AWS_BUCKET/documentos/"', $this->bloques());
        $this->assertContains('exit', $this->bloques());
    }

    public function test_ca19_publicar_a_mano_avisa_que_esta_sin_probar_antes_del_bloque_del_vps(): void
    {
        $seccion = $this->seccion('### 2.9 ');
        $aviso = strpos($seccion, '> **SIN PROBAR** (José, 2026-12-29)');
        $bloque = strpos($seccion, 'git -C <ruta> reset --hard <commit>');
        $this->assertNotFalse($aviso);
        $this->assertNotFalse($bloque);
        $this->assertLessThan($bloque, $aviso);

        $texto = preg_replace('/\s*\n> ?/', ' ', substr($seccion, $aviso, $bloque - $aviso));
        $this->assertStringContainsString('hasta que José lo pruebe', $texto);
        $this->assertStringContainsString('**No pasa** por las líneas que cambian `public/build` del sitio', $texto);
        $this->assertStringContainsString('`git fetch`, `git reset`', $texto);
    }

    public function test_ca49_cor08_no_se_fusiona_la_noche_del_corte(): void
    {
        $this->assertStringContainsString('**no la noche del corte** | José | **COR-08**', $this->seccion('### 2.10 '));
        $this->assertStringContainsString(
            '| El día que José decida, confirmado que se sigue, con la copia verificada y antes del primer cambio que se publique; **no antes del lunes 4**',
            $this->seccion('### 2.10 '),
        );
        $this->assertStringContainsString('**Puede ir en el PR de COR-08**', $this->seccion('#### 22:45'));
    }

    public function test_ca19_el_miercoles_no_se_fusiona_sin_snapshot_ni_con_un_respaldo_corriendo(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        $antes = strpos($noche, 'Fusionar `develop` a `main`');
        $this->assertNotFalse($antes);

        foreach ([
            'DOC-35, con sus llaves en el `.env` de producción, y DOC-37. Sin las dos no se fusiona.',
            "SHOW DATABASES LIKE 'documenta%'",
            '**comprobar que aparece en la lista**. Sin verlo, no se fusiona.',
            "pgrep -l 'mysqldump|mariadb-dump|mariadb-backup|mariabackup'",
            '**24 horas**',
            'git diff --name-only origin/main...origin/develop -- database/migrations',
            '**Si sale alguno más,** lo de «las cuatro» de abajo ya no vale: **no se fusiona todavía** y decide José.',
            'se borra antes (§1.11)',
            '**Si** sale un proceso: esperar a que termine antes de fusionar.',
        ] as $frase) {
            $donde = strpos($noche, $frase);
            $this->assertNotFalse($donde, $frase);
            $this->assertLessThan($antes, $donde, $frase);
        }
        $this->assertStringContainsString('SHOW DATABASES LIKE \'documenta%\'" ``` **Sale:** nada. **Si sale** `documenta_clon`', $noche);
        $this->assertStringContainsString('Nunca se muestra el `.env`.', $noche);
        $this->assertFileExists(base_path('documentacion/fuentes/2026-12-28-respuesta-edwar-doc35-doc37.md'));
    }

    public function test_ca19_si_el_despliegue_del_miercoles_falla_se_mira_en_orden_y_decide_jose(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        $this->assertMatchesRegularExpression('/\*\*abierto a medias\*\*.*\*\*Primero cerrar, después mirar\.\*\*.*\*\*a\)\*\*.*\*\*en qué paso\*\*.*\*\*b\) Cerrar ya\*\*.*artisan down.*\*\*c\)\*\* Con el sitio cerrado.*migrate:status.*\*\*Decide José\*\* qué se hace/u', $noche);
        foreach ([
            '**Sale:** «Desplegar» en verde, el registro termina en «==> Despliegue completado», las cuatro migraciones en «DONE» y el sitio abre.',
            'Si falta una de las cuatro cosas, no se pasa al paso 7.',
            '**mirar el registro de «Desplegar»**',
            '**Si fue antes de «Traer el codigo nuevo»,** en el servidor no cambió nada: **no se cierra** y aquí termina.',
            'También si salió en verde pero alguna de las cuatro no sale «Ran» o el sitio no abre.',
            'No hay otra forma segura escrita de cerrar: **decide José**.',
            '**No volver a correr «Desplegar»** sin que José lo decida: al salir hace `up` aunque falle y reabre el sitio.',
            'Con una migración a medias, además, vuelve a fallar.',
            'una migración puede salir «Pending» y haber dejado ya una columna creada. `migrate:rollback` no la quita, y volver a migrar falla con «Duplicate column name».',
            '`migrate:rollback` deshace **el último lote registrado**',
            'Con las cuatro en «Pending», **nunca**: desharía un lote **anterior** de producción.',
            'Solo si alguna de las cuatro salió «Ran», y si el número de lote más alto de `migrate:status` (entre corchetes) lo tienen ellas y ninguna otra.',
            'Se **pierden** las marcas de cambio de contraseña y quién creó o eliminó cada componente.',
            'Deshace la base, no el código: **el sitio sigue cerrado** hasta que el código y la base correspondan.',
        ] as $frase) {
            $this->assertStringContainsString($frase, $noche);
        }
        // Los pasos que tocan el servidor son los del flujo de despliegue, con su nombre.
        $flujo = file_get_contents(base_path('.github/workflows/deploy.yml'));
        foreach (['Traer el codigo nuevo', 'Subir los assets compilados', 'Ejecutar el despliegue', 'Verificar que el sitio responde'] as $paso) {
            $this->assertStringContainsString("- name: {$paso}\n", str_replace("\r", '', $flujo));
            $this->assertStringContainsString("«{$paso}»", $noche);
        }
        $this->assertStringContainsString('==> Despliegue completado', file_get_contents(base_path('bin/deploy.sh')));
        // Deshacer no es una orden del guion: lo decide José.
        $this->assertSame([], preg_grep('/rollback/', $this->bloques()));

        foreach (['2026_12_07_000001', '2026_12_16_000001', '2026_12_26_000001', '2026_12_26_000002'] as $migracion) {
            $this->assertStringContainsString("`{$migracion}`", $noche);
            $this->assertCount(1, glob(base_path("database/migrations/{$migracion}_*.php")), $migracion);
        }
        $this->assertStringContainsString("trap 'php artisan up", file_get_contents(base_path('bin/deploy.sh')));
    }

    public function test_ca19_el_miercoles_se_sabe_antes_que_version_va_a_salir(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        $antes = strpos($noche, 'Fusionar `develop` a `main`');

        foreach ([
            'git fetch origin git diff --name-only origin/main...origin/develop -- database/migrations git rev-list --count --merges origin/main origin/develop --not v2.0',
            'la versión será `v2.` y **ese número más 1**',
        ] as $frase) {
            $donde = strpos($noche, $frase);
            $this->assertNotFalse($donde, $frase);
            $this->assertLessThan($antes, $donde, $frase);
        }
        $this->assertStringContainsString('El menú muestra la versión del paso 2, **sin `-beta`**. **No será v2.8**', $noche);
        // La cuenta es la de bin/deploy.sh: fusiones desde v2.0, más la de esta noche.
        $this->assertStringContainsString('git rev-list --count --merges v2.0..origin/main', file_get_contents(base_path('bin/deploy.sh')));
    }

    public function test_ca49_el_miercoles_se_mira_la_aceptacion_firmada_antes_de_fusionar(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        // Los tres PR de hoy, en el orden de José, y el número contado con los tres dentro.
        $this->assertMatchesRegularExpression('/1\) `feature\/doc39-decisiones-del-30`.*2\) los documentos de DOC-35 y DOC-37.*3\) de último.*`feature\/doc39-vulnerabilidades-aceptadas`.*\*\*con los tres ya en `develop`\*\*/u', $noche);
        $this->assertStringNotContainsString('**no** entra a `develop`', $noche);
        $antes = strpos($noche, 'Fusionar `develop` a `main`');

        foreach ([
            'el PR de `feature/doc39-vulnerabilidades-aceptadas`, con la firma de José, fusionado en `develop`',
            'git show origin/develop:docker/produccion/vulnerabilidades-aceptadas.txt',
            'las 27 líneas que firma José (2 críticas de `perl` y 25 altas), **sin `#` delante**',
            '**Si no están,** no se detiene el paso a `main`; pero el flujo de AWS de esta noche se detiene, y la línea necesita otra fusión a `main` con su propio snapshot. Decide José si espera.',
        ] as $frase) {
            $donde = strpos($noche, $frase);
            $this->assertNotFalse($donde, $frase);
            $this->assertLessThan($antes, $donde, $frase);
        }
        $this->assertFileExists(base_path('docker/produccion/vulnerabilidades-aceptadas.txt'));
        $this->assertStringContainsString(
            '**Si muestra otro número o sale con `-beta`:** no es motivo para cerrar el sitio. Se anota y se reporta, y no se empieza el corte sin aclararlo (§2.5).',
            $noche,
        );
        $this->assertStringContainsString(
            'La aceptación va **en su propia rama** (José, 2026-12-30): en `main` el **miércoles 30**, y esa noche el flujo se corre sobre `main` (ya no se publica `ensayo/aws-4`).',
            $this->seccion('### 2.1 '),
        );
    }

    public function test_ca19_publicar_a_mano_se_prueba_antes_del_corte_del_jueves_y_sigue_sin_probar(): void
    {
        $prueba = preg_replace('/\s+/', ' ', $this->seccion('#### Probarlo antes del corte'));
        $this->assertStringContainsString('**Propuesta, pendiente de José:** el **jueves 31 a las 3:00 p. m.**, en el VPS, en la carpeta aparte.', $prueba);
        $this->assertStringContainsString('**No pasa por los `rm`** de la publicación ni cambia `public/build`: ese bloque sigue «sin probar» hasta que José diga otra cosa.', $prueba);
    }

    public function test_ca19_en_produccion_la_vuelta_se_crea_con_mysql_y_el_origen_sigue_en_mariadb(): void
    {
        $this->assertStringContainsString(
            '**En producción es `char(36)`** (leído por José, 2026-12-30, 8:05 a. m.). Para crear `documenta_vuelta` va **`COPIA_DB_CONNECTION=mysql`**.',
            preg_replace('/\s+/', ' ', $this->seccion('### 2.2 ')),
        );

        $guion = $this->guion();
        $desde = strpos($guion, '**En producción va la primera, `mysql`**');
        $this->assertNotFalse($desde);
        // «La primera» es el primer bloque que sigue a la frase.
        $this->assertSame(1, preg_match('/```\n(.*?)```/s', substr($guion, $desde), $primero));
        $this->assertStringContainsString('COPIA_DB_CONNECTION=mysql', $primero[1]);
        $this->assertStringContainsString('COPIA_DB_DATABASE=documenta_vuelta', $primero[1]);

        // La que lee el origen en la copia no cambia.
        $this->assertStringContainsString("COPIA_DB_CONNECTION=mariadb\nCOPIA_DB_HOST=<puente>\nCOPIA_DB_PORT=<puerto>\nCOPIA_DB_DATABASE=repository_medellin", $guion);
        $this->assertStringContainsString('aquí se lee el origen: va `mariadb`', $guion);
    }

    public function test_ca19_no_queda_viva_ninguna_fecha_del_calendario_anterior(): void
    {
        $guion = $this->guion();

        // El corte ya no es un domingo 3 ni 10, ni hay nada «con el corte el 3».
        foreach (['/\bdomingo\s+(3|10)\b/iu', '/\bdom\s+(3|10)\b/iu', '/\bcorte\s+(es\s+|pasa\s+a[l]?\s+)?(del?\s+|el\s+)?(3|10)\b/iu', '/\b(17 o 18|24 o 25)\b/u'] as $viejo) {
            $this->assertDoesNotMatchRegularExpression($viejo, $guion);
        }

        // El sábado 2 solo aparece si el corte pasa al viernes: ese día se amanece en AWS y se cuenta la semana.
        foreach (preg_split('/\n{2,}|\n(?=\||\d\. |- )/', $guion) as $parrafo) {
            if (preg_match('/\bs[áa]b(ado)?\s+2\b/iu', $parrafo)) {
                $this->assertMatchesRegularExpression('/amanecer|del sábado 2 al/u', $parrafo);
            }
        }

        // Ni nada del calendario que tenía el corte el viernes 1.
        foreach ([
            '/Con el corte el viernes/iu', '/\*\*Viernes 1 de enero\*\*/u', '/corte del 1 de enero/iu',
            '/jueves 31 en la (mañana|tarde|noche)/iu', '/\bVie 1, (de|en|al)\b/u', '/ensayo de la tarde/iu',
        ] as $viejo) {
            $this->assertDoesNotMatchRegularExpression($viejo, $guion);
        }
        $this->assertMatchesRegularExpression('/\*\*Jueves 31 de diciembre\*\*[^.]*viernes 1/u', preg_replace('/\s+/', ' ', $this->seccion('### 2.6 ')));
        $this->assertStringContainsString('**un solo ensayo, el jueves 31, de 7:00 a. m. a 2:00 p. m.**', preg_replace('/\s+/', ' ', $this->seccion('### 1.6 ')));
    }

    public function test_ca19_el_jueves_se_borra_en_el_vps_antes_del_respaldo_y_la_rapidez_se_mide_antes(): void
    {
        $clon = preg_replace('/\s+/', ' ', $this->seccion('### 1.6 '));
        $this->assertStringContainsString('**mientras corre no existe ninguna base temporal.**', $clon);
        $this->assertStringContainsString('(CAL-33)', $clon);
        $this->assertStringContainsString('**no se saca snapshot** (PA-52)', $clon);
        $this->assertStringContainsString('**Excepción propuesta, pendiente de José (CAL-34):**', $this->seccion('### 1.1 '));

        // Las horas de la tabla, en orden, y en cada una lo suyo.
        preg_match_all('/^\| (\d\d?:\d\d) \| (.*) \|$/m', $this->seccion('### 1.6 '), $m);
        $this->assertSame(['6:00', '7:00', '8:00', '8:45', '9:15', '9:45', '10:30', '11:30', '12:00', '13:00', '14:00'], $m[1]);
        $hora = array_combine($m[1], $m[2]);
        $this->assertStringContainsString('`aws.yml`', $hora['6:00']);
        foreach (['el clon', 'pasada', 'fotos'] as $dato) {
            $this->assertStringContainsString($dato, $hora['7:00']);
        }
        $this->assertStringContainsString('**antes de crear datos inventados**', $hora['8:45']);
        $this->assertStringContainsString('**no se siembra nada**', $hora['9:45']);
        // La rapidez de MariaDB usa el clon: va antes de borrarlo.
        $this->assertStringContainsString('mariadb -vvv documenta_clon', $this->seccion('### 1.12 '));
        $this->assertStringContainsString('La rapidez en los dos motores', $hora['9:15']);
        $this->assertStringContainsString('`documenta_clon`', $hora['11:30']);
        $this->assertStringContainsString('antes del respaldo', $hora['11:30']);
        $this->assertStringContainsString('antes** de las 11:30', preg_replace('/\s+/', ' ', $this->seccion('### 1.11 ')));
    }

    public function test_ca20_los_registros_de_la_base_como_los_decidio_jose(): void
    {
        $reglas = preg_replace('/\s+/', ' ', $this->seccion('### 1.1 '));

        $this->assertStringContainsString('«apagar esos registros solo para las cuentas de Documenta. Si RDS no lo permite, vuelvo a decidir»', $reglas);
        $this->assertStringContainsString('**No se ha comprobado que RDS lo permita.**', $reglas);
        // Lo que José no dijo va como propuesta, después de su decisión.
        $this->assertMatchesRegularExpression('/vuelvo a decidir».*\*\*Propuesta, pendiente de José:\*\*.*error provocado/u', $reglas);
    }

    public function test_ca51_el_jueves_no_se_siembra_nada_y_la_base_de_la_copia_llega_vacia(): void
    {
        // Sembrar no es una orden del guion, y la base que se propone sembrar no entra en el jueves.
        $this->assertSame([], preg_grep('/db:seed/', $this->bloques()));
        foreach (['### 1.6 ', '### 1.11 ', '#### `aws.yml` a mano'] as $titulo) {
            $this->assertStringNotContainsString('<base_imagen>', $this->seccion($titulo), $titulo);
        }
        $this->assertDoesNotMatchRegularExpression('/Jue 31[^\n]*<base_imagen>/u', $this->seccion('### 2.5 '));
        $this->assertStringContainsString('`<base_imagen>` no se usa el jueves 31', $this->seccion('## Marcadores'));

        $flujo = preg_replace('/\s+/', ' ', $this->seccion('#### `aws.yml` a mano'));
        $this->assertStringContainsString('**No se siembra** y nadie entra antes de la copia', $flujo);
        $this->assertMatchesRegularExpression('/`<base_prod_2>` sigan vacías.*22:45/u', $flujo);
        $borrado = preg_replace('/\s+/', ' ', $this->seccion('### 1.11 '));
        $this->assertMatchesRegularExpression('/El web y el programador, en 0\..*Después se borra `<base_ensayo>`.*AWS la cambia antes de otra corrida/u', $borrado);

        // La guía de despliegue: sembrar es solo para probar las tareas, después del corte y fuera de la copia.
        $imagen = preg_replace('/\s+/', ' ', file_get_contents(base_path('docs/DESPLIEGUE-AWS.md')));
        $this->assertSame(1, preg_match('/## 11\. El ensayo de la imagen(.*?)## 12\./u', $imagen, $m));
        $this->assertMatchesRegularExpression('/sin sembrar nada.*después del corte.*db:seed/u', $m[1]);
    }

    public function test_ca51_el_programador_no_se_enciende_contra_una_base_borrada(): void
    {
        $this->assertMatchesRegularExpression(
            '/la revisión del programador\*\* con `<base_prod>`; \*\*sigue en 0\*\*/u',
            preg_replace('/\s+/', ' ', $this->seccion('#### 22:15')),
        );
        $this->assertMatchesRegularExpression(
            '/comprobar que la revisión del programador apunta a la base que quedó en producción \(`<base_prod>`[^)]*`<base_prod_2>`\).*programador a \*\*una\*\* tarea/u',
            $this->seccion('### 2.10 '),
        );
    }

    public function test_ca49_las_dos_criticas_de_perl_salen_donde_se_decide(): void
    {
        foreach (['### 2.1 ', '### 2.4 ', '#### `aws.yml` a mano'] as $titulo) {
            $texto = preg_replace('/\s+/', ' ', $this->seccion($titulo));
            // Sin atar a «sin aceptar»: cuando se firmen, el guion lo dirá y esto sigue valiendo.
            foreach (['CVE-2026-151128', 'CVE-2026-151129', 'Edwar'] as $dato) {
                $this->assertStringContainsStringIgnoringCase($dato, $texto, "{$titulo}: {$dato}");
            }
        }
    }

    public function test_ca19_cada_cosa_del_calendario_tiene_su_dia(): void
    {
        $antes = $this->seccion('### 2.5 ');

        foreach ([
            '/^\| Mié 30, noche \|.*PA-12.*no se copia/m',
            '/^\| Mié 30, noche \|.*esa es la imagen del corte/m',
            '/^\| Jue 31, antes de las 6:00 \| AWS \|.*`<base_ensayo>`/m',
            '/^\| Jue 31, 6:00 \|.*se ensaya, pero no se abre/m',
            '/^\| Jue 31, 2:00 p\. m\. \| José \|.*PA-12.*PA-09.*viernes 1/m',
            '/^\| Desde la imagen del mié 30 \|/m',
        ] as $fila) {
            $this->assertMatchesRegularExpression($fila, $antes);
        }

        // De las 14:30 a las 22:15, en este orden.
        preg_match_all('/^\| (\d)\. Jue 31, (\d\d:\d\d) \|[^|]*\| (.*?) \|/m', $antes, $m);
        $this->assertSame(range('1', '8'), $m[1]);
        $this->assertSame(['14:30', '14:30', '14:30', '15:00', '16:00', '16:00', '21:30', '21:30'], $m[2]);
        foreach (['solo lectura', '`<base_prod_2>`', 'secretos', '§2.9', 'Coordinación', 'Pasada corta', 'Inspector', 'snapshot'] as $i => $dato) {
            $this->assertStringContainsString($dato, $m[3][$i], "Paso {$m[1][$i]}");
        }
        // «Salió limpio» vive en el plan: se cita como propuesta, sin copiar la lista.
        $this->assertMatchesRegularExpression('/plan-entregas-2-y-5\.md\) §0\.3\): es \*\*propuesta, pendiente de José\*\* \(PA-57\)/u', preg_replace('/\s+/', ' ', $antes));

        $this->assertMatchesRegularExpression('/a la semana[^.]*\b7\b[^.]*\b8\b/iu', preg_replace('/\s+/', ' ', $this->seccion('### 2.10 ')));
        $this->assertStringContainsString('el jueves 14 o el viernes 15 de enero', preg_replace('/\s+/', ' ', $this->seccion('### 2.12 ')));
    }

    public function test_ca19_si_el_jueves_es_no_el_corte_pasa_al_viernes_con_sus_plazos(): void
    {
        $si_no = preg_replace('/\s+/', ' ', $this->seccion('#### Si el jueves a las 2:00 p. m. es «no»'));
        foreach (['**viernes 1 de enero, a las mismas horas**', 'sábado 2', 'PA-57', '**El borrado de las 11:30 y las 13:00 se hace igual.**', 'viernes 8 o el sábado 9', 'viernes 15 o el sábado 16', 'CAL-43'] as $dato) {
            $this->assertStringContainsString($dato, $si_no);
        }
    }

    public function test_ca19_el_jueves_dice_quien_no_entra_que_se_suelta_y_hasta_cuando(): void
    {
        $orden = preg_replace('/\s+/', ' ', $this->seccion('### 1.6 '));
        $this->assertStringContainsString('El programador, en **0** todo el jueves.', $orden);
        $this->assertMatchesRegularExpression('/\| 6:00 \|[^|]*\*\*Nadie entra a la aplicación hasta que la copia esté verificada\*\*[^|]*`\/up`/u', $orden);
        $this->assertMatchesRegularExpression('/\| 8:45 \| \*\*Primer ingreso a la aplicación\*\*/u', $orden);
        $this->assertMatchesRegularExpression('/\| 9:45 \|[^|]*anotar el instante, en UTC\*\*.*\*\*después\*\* los datos inventados/u', $orden);
        // Qué se suelta, en orden, hasta qué hora y cuál de las diez se pierde.
        preg_match_all('/^\| ([1-4]) \| ([^|]+?) \| (\d\d:\d\d) \| la (\d) \|$/m', $this->seccion('### 1.6 '), $m);
        $this->assertSame(['1', '2', '3', '4'], $m[1]);
        $this->assertSame(['12:45', '10:30', '11:00', '10:30'], $m[3]);
        $this->assertSame(['7', '6', '8', '4'], $m[4]);
        foreach (['cargas grandes', 'rapidez', 'vuelta de archivos', 'lado a lado'] as $i => $dato) {
            $this->assertStringContainsString($dato, $m[2][$i]);
        }
        $this->assertStringContainsString('acepta cortar sin ella', $orden);
        $this->assertStringContainsString('antes del respaldo semanal del proveedor', preg_replace('/\s+/', ' ', $this->seccion('### 1.11 ')));
    }

    public function test_ca49_sin_las_firmas_se_ensaya_a_mano_y_no_se_abre(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        $this->assertStringContainsString('con eso se ensaya (§2.5), pero **no se abre producción**', $noche);
        $this->assertStringNotContainsString('ni ensayo ni corte', $noche);
        $this->assertStringContainsString('**nada más entra a `main`** (CAL-43)', $noche);
        // El rojo esperado es uno solo: esos dos identificadores y la firma que falta.
        $this->assertMatchesRegularExpression('/exactamente `CVE-2026-151128` y `CVE-2026-151129`.*firma de Edwar.*se atiende esta noche.*AWS vuelva a leer la lista/u', $noche);
        $this->assertStringContainsString('falta la firma de %s', file_get_contents(base_path('bin/revisar-vulnerabilidades.php')));

        $this->assertStringContainsString('**Sin las firmas de Edwar esa segunda corrida también sale en rojo:**', preg_replace('/\s+/', ' ', $this->seccion('#### `aws.yml` a mano')));
        $this->assertMatchesRegularExpression('/\| Jue 31, 6:00 \|.*el corte sigue siendo posible.*falta de firmas.*no la falta de esta corrida \|/u', $this->seccion('### 2.5 '));
    }

    public function test_ca19_las_tareas_programadas_se_prueban_despues_del_corte_y_nunca_en_produccion(): void
    {
        $despues = preg_replace('/\s+/', ' ', $this->seccion('### 2.10 '));
        $this->assertStringContainsString('**nunca sobre producción**', $despues);
        $this->assertStringContainsString('CAL-41', $despues);
        $this->assertMatchesRegularExpression('/\| Antes de encender el programador \|.*No se enciende.*\| Después, a más tardar la primera semana \|/u', $despues);
    }

    public function test_ca19_esta_noche_las_variables_de_github_y_la_imagen_sin_desplegar(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        $flujo = str_replace("\r", '', file_get_contents(base_path('.github/workflows/aws.yml')));

        // Van después del down y up.
        $this->assertMatchesRegularExpression('/\*\*7\.\*\*.*`down` y `up`.*\*\*8\. Las variables.*\*\*9\. `aws\.yml` a mano sobre `main`\*\*/u', $noche);
        // Las obligatorias son las que el flujo exige.
        $this->assertSame(1, preg_match('/for v in (.*?); do/s', $flujo, $m));
        preg_match_all('/AWS_[A-Z_]+/', $m[1], $obligatorias);
        $this->assertCount(10, $obligatorias[0]);
        foreach ($obligatorias[0] as $variable) {
            $this->assertStringContainsString("`{$variable}`", $noche);
        }
        $this->assertStringContainsString('`AWS_SOLO_CONSTRUIR` = `si`', $noche);
        $this->assertStringContainsString('**Sin poner:** `AWS_ANUNCIAR_VERSION` y `AWS_URL_PUBLICA`', $noche);

        // Lo que dice del flujo: se sube antes de revisar, y con la variable no se despliega.
        $this->assertLessThan(strpos($flujo, '- name: Decidir sobre las vulnerabilidades'), strpos($flujo, '- name: Subir la imagen'));
        $this->assertStringContainsString("- name: Migrar\n        if: vars.AWS_SOLO_CONSTRUIR != 'si'", $flujo);
        $this->assertStringContainsString('**Rojo en «Decidir sobre las vulnerabilidades»**', $noche);
        $this->assertStringContainsString('**La imagen ya quedó subida**', $noche);
        $this->assertStringContainsString('**no la reconstruye**', $noche);
        $this->assertStringContainsString('**Propuestas para esta noche, pendientes de José:**', $noche);
        // El número de la versión se calcula, no se escribe.
        $this->assertDoesNotMatchRegularExpression('/v2\.3[5-9]/', $noche);
    }

    public function test_ca05_la_zona_horaria_se_lee_esta_noche_y_aws_lleva_la_misma(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        foreach (['PA-12', '`APP_TIMEZONE`', '**Si sale `UTC`**', 'no se copia; decide José', 'sin convertirla', 'CA-05'] as $dato) {
            $this->assertStringContainsString($dato, $noche);
        }
        foreach (['### 1.6 ', '#### 22:45'] as $titulo) {
            $this->assertContains('php artisan config:show app.timezone', $this->lineas($titulo), $titulo);
        }

        // De dónde sale: sin la variable, UTC; la imagen pone Bogotá; y ninguna columna lleva zona.
        $this->assertStringContainsString("env('APP_TIMEZONE', 'UTC')", file_get_contents(base_path('config/app.php')));
        $this->assertStringContainsString('APP_TIMEZONE="${APP_TIMEZONE:-America/Bogota}"', file_get_contents(base_path('docker/produccion/entrypoint.sh')));
        $this->assertDoesNotMatchRegularExpression('/timestampTz|dateTimeTz|timestampsTz/', implode('', array_map('file_get_contents', glob(base_path('database/migrations/*.php')))));

        $guia = file_get_contents(base_path('docs/DESPLIEGUE-AWS.md'));
        foreach (['APP_TIMEZONE', 'APP_LOCALE'] as $variable) {
            $this->assertMatchesRegularExpression("/^\\| `{$variable}` \\|/m", $guia);
        }
    }

    public function test_ca47_antes_del_corte_no_se_pone_la_linea_de_cron(): void
    {
        $this->assertStringContainsString('Antes del corte no se pone la línea de cron', preg_replace('/\s+/', ' ', $this->seccion('### 1.6 ')));

        $archivos = preg_replace('/\s+/', ' ', file_get_contents(base_path('docs/ARCHIVOS-S3.md')));
        $this->assertStringContainsString('9. **Antes del corte no se pone la línea de cron**', $archivos);
        $this->assertStringNotContainsString('Añadir la línea de cron', $archivos);
    }

    public function test_ca19_el_miercoles_el_titulo_del_changelog_es_el_de_la_version(): void
    {
        $noche = preg_replace('/\s+/', ' ', $this->seccion('### 2.4 '));
        $antes = strpos($noche, 'Fusionar `develop` a `main`');
        foreach (['git show origin/develop:CHANGELOG.md', '**Si no sale nada, no se fusiona**', '**suma uno** al número'] as $frase) {
            $donde = strpos($noche, $frase);
            $this->assertNotFalse($donde, $frase);
            $this->assertLessThan($antes, $donde, $frase);
        }
        $this->assertMatchesRegularExpression('/\*\*Si dice «Nada que anunciar para v2\.N\.»\*\*.*\*\*No es motivo para cerrar el sitio:\*\*/u', $noche);

        // Los mensajes son los de la orden, y el título que busca el guion es el que anuncia `Avisos`.
        $orden = file_get_contents(base_path('routes/console.php'));
        $this->assertStringContainsString('"Aviso de {$version} enviado a {$aviso->destinatarios} personas."', $orden);
        $this->assertStringContainsString('"Nada que anunciar para {$version}."', $orden);
        $this->assertStringContainsString('==> Aviso de versión', file_get_contents(base_path('bin/deploy.sh')));

        $busca = current(preg_grep('/CHANGELOG/', $this->lineas('### 2.4 ')));
        $this->assertStringContainsString('"^##[[:space:]]+v2\.', $busca);
        $this->assertStringContainsString('([[:space:]]|\$)"', $busca);
        $avisos = new Avisos;
        $this->assertNotNull($avisos->seccionDe('v2.35', "## v2.35 — corte\n\n- algo\n"));
        foreach (['## v2.350', '## v2.35:', '### v2.35', '## Sin publicar'] as $titulo) {
            $this->assertNull($avisos->seccionDe('v2.35', "{$titulo}\n\n- algo\n"), $titulo);
        }
    }

    public function test_ca49_la_lista_de_inspector_se_vuelve_a_leer_el_jueves_y_a_las_2245(): void
    {
        $this->assertMatchesRegularExpression('/^\| 7\. Jue 31, 21:30 \| AWS \| \*\*Volver a leer la lista de Inspector\*\*/m', $this->seccion('### 2.5 '));
        $this->assertStringContainsString('AWS vuelve a leer ahora la lista de Inspector', preg_replace('/\s+/', ' ', $this->seccion('#### 22:45')));
    }

    /** @return list<string> las líneas de orden de una sección, sin lo que se puede añadir a una orden */
    private function lineas(string $titulo): array
    {
        preg_match_all('/^```[a-z]*\n(.*?)^```$/ms', $this->seccion($titulo), $m);

        return array_map($this->normalizar(...), preg_split('/\n/', implode('', $m[1]), -1, PREG_SPLIT_NO_EMPTY));
    }

    private function assertEnOrden(array $lineas, array $ordenes): void
    {
        $desde = 0;
        foreach ($ordenes as $orden) {
            $donde = array_search($orden, array_slice($lineas, $desde), true);
            $this->assertNotFalse($donde, "Falta, o está antes de tiempo: {$orden}");
            $desde += $donde + 1;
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
