<?php

namespace Tests\Feature\Mudanza;

use FilesystemIterator;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * DOC-39 (CA-53): la marca que impide desplegar. `bin/deploy.sh` corre sobre una copia
 * temporal, con `php`, `composer`, `git` y lo demás que cambia cosas, falsos.
 */
class MarcaTest extends TestCase
{
    /** Lo que hoy corre un despliegue en `main`, en orden. */
    private const LLAMADAS = [
        'php artisan down --retry=15',
        'composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist',
        'php artisan migrate --force',
        'git rev-parse -q --verify refs/tags/v2.0',
        'git rev-list --count --merges v2.0..origin/main',
        'git branch --show-current',
        'php artisan storage:link',
        'php artisan optimize:clear',
        'php artisan config:cache',
        'php artisan route:cache',
        'php artisan view:cache',
        'php artisan avisos:version',
        'php artisan queue:restart',
        'chown -R www-data:www-data .',
        'chmod -R ug+rwX storage bootstrap/cache',
        'systemctl is-active --quiet php8.3-fpm',
        'systemctl reload php8.3-fpm',
        'systemctl is-active --quiet apache2',
        'systemctl reload apache2',
        'systemctl is-active --quiet nginx',
        'systemctl reload nginx',
        'php artisan up',
    ];

    /** Con qué corre cada orden: el `umask` y las variables que cambian lo que hacen `composer` y `artisan`. */
    private const ENTORNO = 'COMPOSER_ALLOW_SUPERUSER=1 HOME=/nonexistente umask=0022';

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->carpeta = str_replace('\\', '/', sys_get_temp_dir()).'/marca-'.uniqid();
        File::makeDirectory($this->carpeta.'/falsos', 0755, true);
        File::makeDirectory($this->carpeta.'/sitio/bin', 0755, true);
        // Desde aquí se lanza el guion: lo que escriba antes del `cd` cae aquí y no en el repositorio.
        File::makeDirectory($this->carpeta.'/desde');
        File::copy(base_path('bin/deploy.sh'), $this->carpeta.'/sitio/bin/deploy.sh');

        // Lo que ya hay en un servidor: nada de esto se puede borrar ni reescribir.
        foreach (['.oculto', 'VERSION', 'storage/app/archivo', 'bootstrap/cache/config.php', 'public/build/manifest.json'] as $ruta) {
            File::ensureDirectoryExists(dirname($this->carpeta.'/sitio/'.$ruta));
            File::put($this->carpeta.'/sitio/'.$ruta, "versión anterior\n");
        }

        // `php` y `composer` escriben en las dos salidas: así se ve qué redirige el guion.
        $this->falso('php', 'echo "salida: php $*"; echo "error: php $*" >&2');
        $this->falso('composer', 'echo "salida: composer $*"; echo "error: composer $*" >&2');

        // Lo que el guion le pregunta a git para armar la versión: cada rango da un número distinto.
        $this->falso('git', <<<'SH'
            case "$*" in
              "rev-parse -q --verify refs/tags/v2.0") [ -z "$SIN_ETIQUETA" ] || exit 1; echo 0123abc ;;
              "rev-list --count --merges v2.0..origin/main") echo 5 ;;
              "rev-list --count --merges origin/main..HEAD") echo 2 ;;
              "rev-list"*) echo 99 ;;
              "branch --show-current") echo "$RAMA" ;;
            esac
            SH);

        // El resto de lo que cambia cosas: si el guion llega a llamarlo, queda anotado.
        foreach (['npm', 'chown', 'chmod', 'systemctl', 'rm', 'rmdir', 'mv', 'cp', 'ln', 'mkdir', 'touch', 'tee',
            'truncate', 'sed', 'find', 'rsync', 'curl', 'service', 'mysql', 'sudo', 'apt', 'apt-get', 'install', 'dd',
            'apache2ctl'] as $nombre) {
            $this->falso($nombre);
        }
    }

    protected function tearDown(): void
    {
        // El enlace roto se quita antes: borrar la carpeta no debe depender de a dónde apunta.
        if (is_link($this->carpeta.'/marca')) {
            @unlink($this->carpeta.'/marca') || @rmdir($this->carpeta.'/marca');
        }

        File::deleteDirectory($this->carpeta);

        parent::tearDown();
    }

    #[TestWith(['archivo'])]
    #[TestWith(['carpeta'])]
    #[TestWith(['enlace roto'])]
    public function test_ca53_con_la_marca_el_despliegue_no_toca_nada(string $clase): void
    {
        $marca = $this->carpeta.'/marca';

        if ($clase === 'archivo') {
            File::put($marca, '');
        } elseif ($clase === 'carpeta') {
            File::makeDirectory($marca);
        } elseif (! @symlink($this->carpeta.'/no-existe', $marca)) {
            $this->markTestSkipped('Este usuario no tiene permiso para crear enlaces simbólicos (en Windows, sin modo de desarrollador).');
        }

        $antes = $this->foto();

        $despliegue = $this->desplegar();

        $this->assertSame(1, $despliegue->getExitCode(), $despliegue->getErrorOutput());
        $this->assertSame('', $despliegue->getOutput());
        $this->assertStringContainsString('despliegue detenido', $despliegue->getErrorOutput());
        $this->assertStringContainsString($marca, $despliegue->getErrorOutput());
        $this->assertStringContainsString('bin/deploy.sh no hizo ningún cambio', $despliegue->getErrorOutput());
        $this->assertStringContainsString('public/build/ sí pudieron cambiar', $despliegue->getErrorOutput());
        // Ni siquiera el `php artisan up` del trap.
        $this->assertSame([], $this->registro());
        $this->assertSame($antes, $this->foto());
    }

    public function test_ca53_sin_la_marca_el_despliegue_sigue_igual(): void
    {
        $antes = $this->foto();

        $despliegue = $this->desplegar();

        $this->assertSame(0, $despliegue->getExitCode(), $despliegue->getErrorOutput());
        $this->assertSame(self::LLAMADAS, $this->registro());
        $this->assertSame(
            array_fill(0, count(self::LLAMADAS), self::ENTORNO),
            $this->entornos(),
        );
        $this->assertSame(<<<'TXT'
            ==> Desplegando
            ==> Modo mantenimiento
            salida: php artisan down --retry=15
            ==> Dependencias PHP
            salida: composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
            ==> Migraciones
            salida: php artisan migrate --force
            ==> Versión
               v2.5
            ==> Enlace de storage
            salida: php artisan storage:link
            ==> Regenerando caches
            salida: php artisan optimize:clear
            salida: php artisan config:cache
            salida: php artisan route:cache
            salida: php artisan view:cache
            ==> Aviso de versión
            salida: php artisan avisos:version
            ==> Reiniciando trabajadores de cola
            salida: php artisan queue:restart
            ==> Devolviendo la propiedad a www-data
            ==> Recargando servicios web
               php-fpm
               apache2
               nginx
            ==> Despliegue completado

            TXT, $this->salida($despliegue));
        $this->assertSame(<<<'TXT'
            error: php artisan down --retry=15
            error: composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
            error: php artisan migrate --force
            error: php artisan optimize:clear
            error: php artisan config:cache
            error: php artisan route:cache
            error: php artisan view:cache
            error: php artisan avisos:version
            error: php artisan queue:restart

            TXT, $despliegue->getErrorOutput());

        // Lo único que el guion escribe por sí mismo es VERSION, y la reemplaza entera.
        $this->assertSame(array_replace($antes, ['sitio/VERSION' => "v2.5\n"]), $this->foto());

        // En el servidor nadie pone la variable: la marca es la de /etc, fuera del repositorio.
        $this->assertStringContainsString(
            'MARCA="${DOCUMENTA_MARCA:-/etc/documenta/no-desplegar}"',
            File::get(base_path('bin/deploy.sh')),
        );
    }

    #[TestWith(['develop', false, 'v2.6-beta.2', ['v2.0..origin/main', 'origin/main..HEAD']])]
    #[TestWith(['main', true, 'v2.0', []])]
    public function test_ca53_sin_la_marca_la_version_se_calcula_como_hoy(string $rama, bool $sinEtiqueta, string $version, array $rangos): void
    {
        $despliegue = $this->desplegar(['RAMA' => $rama, 'SIN_ETIQUETA' => $sinEtiqueta ? '1' : '']);

        $this->assertSame(0, $despliegue->getExitCode(), $despliegue->getErrorOutput());
        $this->assertSame($version."\n", File::get($this->carpeta.'/sitio/VERSION'));
        $this->assertStringContainsString("==> Versión\n   {$version}\n", $this->salida($despliegue));
        $this->assertSame(
            array_map(fn ($rango) => 'git rev-list --count --merges '.$rango, $rangos),
            array_values(preg_grep('/^git rev-list/', $this->registro())),
        );
    }

    #[TestWith(['composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist'])]
    #[TestWith(['php artisan migrate --force'])]
    #[TestWith(['git rev-list --count --merges v2.0..origin/main'])]
    #[TestWith(['git rev-list --count --merges origin/main..HEAD'])]
    #[TestWith(['php artisan optimize:clear'])]
    #[TestWith(['php artisan config:cache'])]
    #[TestWith(['php artisan route:cache'])]
    #[TestWith(['php artisan view:cache'])]
    #[TestWith(['chown -R www-data:www-data .'])]
    #[TestWith(['chmod -R ug+rwX storage bootstrap/cache'])]
    public function test_ca53_sin_la_marca_si_falla_un_paso_obligatorio_se_detiene(string $orden): void
    {
        $despliegue = $this->desplegar(['FALLAN' => "|{$orden}|", 'RAMA' => 'develop']);

        $this->assertNotSame(0, $despliegue->getExitCode());
        $this->assertStringNotContainsString('==> Despliegue completado', $despliegue->getOutput());

        // Después de la que falló solo corre el `up` del trap.
        $registro = $this->registro();
        $posicion = array_search($orden, $registro, true);
        $this->assertNotFalse($posicion);
        $this->assertSame(['php artisan up'], array_slice($registro, $posicion + 1));
    }

    public function test_ca53_sin_la_marca_las_ordenes_toleradas_pueden_fallar(): void
    {
        $despliegue = $this->desplegar(['FALLAN' => '|'.implode('|', [
            'php artisan down --retry=15',
            'php artisan storage:link',
            'php artisan avisos:version',
            'php artisan queue:restart',
            'systemctl reload php8.3-fpm',
            'systemctl reload apache2',
            'systemctl reload nginx',
            'php artisan up',
        ]).'|']);

        $this->assertSame(0, $despliegue->getExitCode(), $despliegue->getErrorOutput());
        $this->assertStringContainsString('==> Despliegue completado', $despliegue->getOutput());
        $this->assertSame(self::LLAMADAS, $this->registro());
    }

    public function test_ca53_sin_la_marca_no_recarga_lo_que_no_esta_corriendo(): void
    {
        $despliegue = $this->desplegar(['FALLAN' => '|'.implode('|', [
            'systemctl is-active --quiet php8.3-fpm',
            'systemctl is-active --quiet apache2',
            'systemctl is-active --quiet nginx',
        ]).'|']);

        $this->assertSame(0, $despliegue->getExitCode(), $despliegue->getErrorOutput());
        $this->assertStringContainsString("==> Recargando servicios web\n==> Despliegue completado\n", $this->salida($despliegue));
        $this->assertSame([], preg_grep('/^systemctl reload/', $this->registro()));
    }

    /** Un programa falso: anota la llamada y, si está en `FALLAN`, sale con error. */
    private function falso(string $nombre, string $cuerpo = ''): void
    {
        $guion = implode("\n", [
            '#!/bin/sh',
            'echo "'.$nombre.' $*" >> "$REGISTRO"',
            // El ambiente solo trae lo que pone la prueba y lo que exporte el guion: nada de quien la corre.
            // Con órdenes internas de la consola: abrir un proceso por cada dato alarga mucho la prueba en Windows.
            '{ printf umask=; umask; export -p; echo; } >> "${REGISTRO%/*}/entorno"',
            str_replace("\r", '', $cuerpo),
            'case "$FALLAN" in *"|'.$nombre.' $*|"*) exit 7 ;; esac',
            'exit 0',
        ]);

        File::put("{$this->carpeta}/falsos/{$nombre}", $guion."\n");
        chmod("{$this->carpeta}/falsos/{$nombre}", 0755);
    }

    /** @return list<string> lo que se llamó, en orden */
    private function registro(): array
    {
        $ruta = $this->carpeta.'/registro';

        return is_file($ruta) ? array_values(array_filter(explode("\n", File::get($ruta)))) : [];
    }

    /** @return list<string> con qué corrió cada orden, en el mismo orden que las llamadas */
    private function entornos(): array
    {
        $bloques = explode("\n\n", trim(str_replace("\r", '', File::get($this->carpeta.'/entorno'))));

        return array_map(function ($bloque) {
            // `export -p` escribe `export A='x'` en `dash` y `export A="x"` en `bash`.
            $lineas = preg_replace('/^(?:export |declare -x )(\w+)=([\'"])(.*)\2$/', '$1=$3', explode("\n", $bloque));
            $lineas = preg_grep(
                '/^(umask|HOME|(APP|AWS|BROADCAST|CACHE|COMPOSER|DB|FILESYSTEM|LARAVEL|LOG|MAIL|PHP|QUEUE|REDIS|SESSION|VIEW)\w*)=/',
                $lineas,
            );
            sort($lineas);

            return implode(' ', $lineas);
        }, $bloques);
    }

    /** @return array<string, string> todo lo que hay, con ocultos y enlaces, menos lo que anotan los falsos */
    private function foto(): array
    {
        $foto = [];
        $todo = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->carpeta, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($todo as $ruta => $cosa) {
            $nombre = substr(str_replace('\\', '/', $ruta), strlen($this->carpeta) + 1);

            if (! in_array($nombre, ['registro', 'entorno'], true)) {
                $foto[$nombre] = $cosa->isLink() ? 'enlace' : ($cosa->isDir() ? 'carpeta' : File::get($ruta));
            }
        }

        ksort($foto);

        return $foto;
    }

    /** La salida, sin la ruta ni la hora de la primera línea. */
    private function salida(Process $despliegue): string
    {
        return preg_replace(
            '/^==> Desplegando en .*\/sitio — \d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/m',
            '==> Desplegando',
            $despliegue->getOutput(),
        );
    }

    /** @param array<string, string> $entorno */
    private function desplegar(array $entorno = []): Process
    {
        // En Windows, el `bash` del PATH puede ser el de WSL: se busca el de Git.
        $bash = PHP_OS_FAMILY === 'Windows'
            ? collect(['C:\\Program Files\\Git\\bin\\bash.exe', 'C:\\laragon\\bin\\git\\bin\\bash.exe'])->first(fn ($ruta) => is_file($ruta))
            : (new ExecutableFinder)->find('bash');

        if ($bash === null) {
            $this->markTestSkipped('No hay «bash» para correr el despliegue.');
        }

        // Los falsos van primero en el PATH; `pwd` da la ruta como la entiende `bash`. El guion arranca con
        // un ambiente vacío y el `umask` fijo, para que no dependa de lo que tenga puesto quien corre la prueba.
        $arranque = 'PATH="$(cd "$1" && pwd):/usr/bin:/bin"; umask 022; exec env -i PATH="$PATH" HOME=/nonexistente'
            .' DOCUMENTA_MARCA="$DOCUMENTA_MARCA" REGISTRO="$REGISTRO" RAMA="$RAMA" SIN_ETIQUETA="$SIN_ETIQUETA"'
            .' FALLAN="$FALLAN" "$BASH" "$2"';

        $proceso = new Process(
            [$bash, '-c', $arranque, 'bash', $this->carpeta.'/falsos', $this->carpeta.'/sitio/bin/deploy.sh'],
            $this->carpeta.'/desde',
            $entorno + [
                'DOCUMENTA_MARCA' => $this->carpeta.'/marca',
                'REGISTRO' => $this->carpeta.'/registro',
                'RAMA' => 'main',
                'SIN_ETIQUETA' => '',
                'FALLAN' => '',
                'BASH_ENV' => false,
            ],
        );
        $proceso->run();

        return $proceso;
    }
}
