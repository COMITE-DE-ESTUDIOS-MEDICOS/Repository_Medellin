<?php

namespace Tests\Feature\Aws;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * DOC-39 (CA-48, CA-49): el arranque de la imagen de producción, con `php`, `chown` y
 * `apache2-foreground` falsos. No necesita contenedor.
 */
class ArranqueTest extends TestCase
{
    /** Lo mínimo que la tarea tiene que entregar. */
    private const VARIABLES = [
        'APP_KEY' => 'x', 'APP_URL' => 'https://ejemplo.test', 'DB_HOST' => 'x', 'DB_NAME' => 'base',
        'DB_USER' => 'usuario', 'DB_PASSWORD' => 'x', 'REPOSITORIO_DISCO' => 's3',
        'S3_BUCKET' => 'cubo', 'AWS_REGION' => 'us-east-2',
    ];

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arranque-'.uniqid();
        File::makeDirectory($this->carpeta.'/falsos', 0755, true);
        File::makeDirectory($this->carpeta.'/app/storage', 0755, true);
        File::makeDirectory($this->carpeta.'/app/bootstrap/cache', 0755, true);

        $this->falso('php', <<<'SH'
            echo "php $*" >> "$REGISTRO"
            # La parada puede llegar mientras se generan las cachés.
            if [ -n "$PARAR_AL_CACHEAR" ] && [ "$1 $2" = "artisan config:cache" ]; then
              kill -"$PARAR_AL_CACHEAR" "$PPID"
            fi
            # Manda la señal de parada de la imagen a quien lo arrancó y espera la suya.
            if [ -n "$PARAR" ] && [ "$1 $2" != "artisan config:cache" ] && [ "$1 $2" != "artisan route:cache" ] \
              && [ "$1 $2" != "artisan view:cache" ]; then
              if [ "$PARAR" = "atrapa" ]; then
                trap 'sleep 1; echo "hijo: SIGTERM" >> "$REGISTRO"; exit 0' TERM
              fi
              kill -WINCH "$PPID"
              for i in 1 2 3 4 5 6 7 8 9 10; do sleep 1; done
              echo "hijo: no le llegó nada" >> "$REGISTRO"
              exit 9
            fi
            if [ "$2" = "orden:de-prueba" ]; then
              for v in "$DB_CONNECTION" "$DB_DATABASE" "$DB_USERNAME" "$AWS_BUCKET" "$AWS_DEFAULT_REGION" \
                "$APP_ENV" "$APP_DEBUG" "$LOG_CHANNEL" "$APP_TIMEZONE" "$APP_LOCALE" "$3"; do echo "$v"; done
            fi
            SH);
        $this->falso('chown', 'echo "chown $*" >> "$REGISTRO"');
        $this->falso('apache2-foreground', 'echo "apache2-foreground" >> "$REGISTRO"');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);

        parent::tearDown();
    }

    public function test_ca48_se_detiene_si_falta_un_dato_o_el_disco_no_es_s3(): void
    {
        foreach (['APP_KEY', 'APP_URL', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'S3_BUCKET', 'AWS_REGION'] as $falta) {
            $arranque = $this->arrancar([$falta => false]);

            $this->assertSame(1, $arranque->getExitCode(), $falta);
            $this->assertStringContainsString('ERROR: falta la variable '.$falta, $arranque->getErrorOutput());
            $this->assertSame([], $this->registro(), "Sin {$falta} no se corre nada.");
        }

        foreach ([false, '', 'local'] as $disco) {
            $arranque = $this->arrancar(['REPOSITORIO_DISCO' => $disco]);

            $this->assertSame(1, $arranque->getExitCode());
            $this->assertStringContainsString('REPOSITORIO_DISCO tiene que ser s3', $arranque->getErrorOutput());
            $this->assertSame([], $this->registro());
        }
    }

    public function test_ca48_respeta_la_conexion_puesta_y_corre_la_orden_recibida(): void
    {
        $orden = ['php', 'artisan', 'orden:de-prueba', 'con espacios'];

        // Lo que no cambia aunque la tarea pida otra cosa.
        $arranque = $this->arrancar(['APP_ENV' => 'local', 'APP_DEBUG' => 'true', 'LOG_CHANNEL' => 'single'], $orden);

        $this->assertSame(0, $arranque->getExitCode(), $arranque->getErrorOutput());
        $this->assertSame(
            ['pgsql', 'base', 'usuario', 'cubo', 'us-east-2', 'production', 'false', 'stderr', 'America/Bogota', 'es', 'con espacios'],
            explode("\n", trim($arranque->getOutput())),
        );
        $this->assertNotContains('apache2-foreground', $this->registro());

        // La conexión y los nombres de Laravel que ya vengan puestos se respetan.
        $arranque = $this->arrancar([
            'DB_CONNECTION' => 'mariadb', 'DB_DATABASE' => 'clon', 'DB_USERNAME' => 'otro',
            'AWS_BUCKET' => 'otro-cubo', 'AWS_DEFAULT_REGION' => 'us-east-1',
        ], $orden);

        $this->assertSame(
            ['mariadb', 'clon', 'otro', 'otro-cubo', 'us-east-1'],
            array_slice(explode("\n", trim($arranque->getOutput())), 0, 5),
        );
    }

    public function test_ca49_al_arrancar_no_siembra_ni_migra(): void
    {
        // Ni pidiéndolo como en el ensayo.
        $arranque = $this->arrancar(['SEMBRAR_DEMO' => 'si']);

        $this->assertSame(0, $arranque->getExitCode(), $arranque->getErrorOutput());
        $this->assertSame([
            'php artisan config:cache',
            'php artisan route:cache',
            'php artisan view:cache',
            'chown -R www-data:www-data storage bootstrap/cache',
            'apache2-foreground',
        ], $this->registro());

        $this->assertDoesNotMatchRegularExpression(
            '/^(?!\s*#).*(db:seed|migrate|avisos:version)/m',
            File::get(base_path('docker/produccion/entrypoint.sh'))."\n".File::get(base_path('docker/produccion/Dockerfile')),
        );
    }

    public function test_ca12_la_parada_le_llega_al_programador_como_sigterm_y_sale_limpio(): void
    {
        $programador = ['php', 'artisan', 'schedule:work'];

        // El hijo recibe SIGTERM, y el arranque lo espera hasta que termina.
        $arranque = $this->arrancar(['PARAR' => 'atrapa'], $programador);

        $this->assertSame(0, $arranque->getExitCode(), $arranque->getErrorOutput());
        $this->assertContains('hijo: SIGTERM', $this->registro());
        $this->assertNotContains('hijo: no le llegó nada', $this->registro());

        // Como el PHP de la imagen, que no la atrapa: muere por SIGTERM y la parada cuenta como normal.
        $arranque = $this->arrancar(['PARAR' => 'muere'], $programador);

        $this->assertSame(0, $arranque->getExitCode(), $arranque->getErrorOutput());
        $this->assertNotContains('hijo: no le llegó nada', $this->registro());

        // Una tarea suelta cortada no puede salir como buena.
        $arranque = $this->arrancar(['PARAR' => 'muere'], ['php', 'artisan', 'migrate', '--force']);

        $this->assertSame(143, $arranque->getExitCode(), $arranque->getErrorOutput());
    }

    public function test_ca12_una_parada_durante_las_caches_no_se_pierde(): void
    {
        foreach (['WINCH', 'TERM'] as $senal) {
            // El sitio y el programador no llegan a arrancar, y es una salida normal.
            foreach ([[], ['php', 'artisan', 'schedule:work']] as $orden) {
                $arranque = $this->arrancar(['PARAR_AL_CACHEAR' => $senal], $orden);

                $this->assertSame(0, $arranque->getExitCode(), $arranque->getErrorOutput());
                $this->assertNotContains('apache2-foreground', $this->registro(), $senal);
                $this->assertNotContains('php artisan schedule:work', $this->registro(), $senal);
            }

            // Una tarea suelta que no corrió no puede salir como buena.
            $arranque = $this->arrancar(['PARAR_AL_CACHEAR' => $senal], ['php', 'artisan', 'migrate', '--force']);

            $this->assertSame(143, $arranque->getExitCode(), $arranque->getErrorOutput());
            $this->assertNotContains('php artisan migrate --force', $this->registro(), $senal);
        }
    }

    public function test_ca49_al_arrancar_no_imprime_los_secretos(): void
    {
        $secretos = [];
        foreach (['APP_KEY', 'DB_PASSWORD', 'AUTHENTIK_CLIENT_SECRET', 'AUTHENTIK_API_TOKEN', 'AUTHENTIK_PASSWORD_TOKEN'] as $variable) {
            $secretos[$variable] = 'inventado-'.strtolower($variable).'-'.uniqid();
        }

        // Todos los caminos: el sitio, el programador, una tarea suelta y cada mensaje de error.
        $casos = [
            [[], []],
            [[], ['php', 'artisan', 'schedule:work']],
            [[], ['php', 'artisan', 'migrate', '--force']],
        ];
        foreach (['APP_KEY', 'APP_URL', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'REPOSITORIO_DISCO', 'S3_BUCKET', 'AWS_REGION'] as $falta) {
            $casos[] = [[$falta => false], []];
        }

        foreach ($casos as [$cambios, $orden]) {
            $arranque = $this->arrancar(array_merge($secretos, $cambios), $orden);
            $salida = $arranque->getOutput().$arranque->getErrorOutput().implode("\n", $this->registro());

            foreach ($secretos as $variable => $valor) {
                $this->assertStringNotContainsString($valor, $salida, "Se imprimió {$variable}.");
            }
        }

        // Ni con la traza de órdenes, que los mostraría al comprobarlos.
        $this->assertDoesNotMatchRegularExpression(
            '/^(#!.*|[ \t]*set)[ \t]+(-[a-z]*[xv]|-o[ \t]+(xtrace|verbose))/m',
            File::get(base_path('docker/produccion/entrypoint.sh')),
        );
    }

    private function falso(string $nombre, string $cuerpo): void
    {
        File::put("{$this->carpeta}/falsos/{$nombre}", "#!/bin/sh\n".str_replace("\r", '', $cuerpo)."\n");
        chmod("{$this->carpeta}/falsos/{$nombre}", 0755);
    }

    /** @return list<string> lo que se llamó, en orden */
    private function registro(): array
    {
        $ruta = $this->carpeta.'/registro';

        return is_file($ruta) ? array_values(array_filter(explode("\n", File::get($ruta)))) : [];
    }

    /**
     * @param  array<string, string|false>  $variables  `false` quita la variable
     * @param  list<string>  $orden
     */
    private function arrancar(array $variables, array $orden = []): Process
    {
        // En Windows `sh` viene con Git y no siempre está en el PATH.
        $sh = (new ExecutableFinder)->find('sh', null, ['C:\\Program Files\\Git\\usr\\bin', 'C:\\laragon\\bin\\git\\usr\\bin']);

        if ($sh === null) {
            $this->markTestSkipped('No hay «sh» para correr el arranque.');
        }

        $guion = base_path('docker/produccion/entrypoint.sh');
        $this->assertStringNotContainsString("\r", File::get($guion), 'El arranque tiene que estar en LF.');

        File::delete($this->carpeta.'/registro');

        // Las variables que el equipo tenga puestas no cuentan.
        $limpias = array_fill_keys([
            ...array_keys(self::VARIABLES), 'DB_CONNECTION', 'DB_DATABASE', 'DB_USERNAME', 'AWS_BUCKET',
            'AWS_DEFAULT_REGION', 'APP_ENV', 'APP_DEBUG', 'LOG_CHANNEL', 'APP_TIMEZONE', 'APP_LOCALE', 'SEMBRAR_DEMO', 'PARAR',
            'PARAR_AL_CACHEAR',
        ], false);

        // Los falsos van primero en el PATH; `pwd` da la ruta como la entiende `sh`.
        $proceso = new Process(
            [$sh, '-c', 'PATH="$(cd "$1" && pwd):$PATH"; export PATH; guion="$2"; shift 2; . "$guion"', 'sh',
                $this->carpeta.'/falsos', $guion, ...$orden],
            null,
            array_merge($limpias, self::VARIABLES, [
                'APP_RAIZ' => $this->carpeta.'/app',
                'REGISTRO' => $this->carpeta.'/registro',
            ], $variables),
        );
        $proceso->run();

        return $proceso;
    }
}
