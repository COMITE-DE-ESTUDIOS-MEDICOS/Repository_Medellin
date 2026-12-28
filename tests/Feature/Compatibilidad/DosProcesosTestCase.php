<?php

namespace Tests\Feature\Compatibilidad;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Para lo que solo se ve con dos procesos a la vez: filas confirmadas (sin la transacción de
 * RefreshDatabase) y un segundo PHP contra la misma base. SQLite no bloquea filas: se omite.
 */
abstract class DosProcesosTestCase extends TestCase
{
    /** Segundos como máximo para cada espera: pasado eso, el otro proceso se mata y la prueba falla. */
    protected int $limite = 60;

    /** @var resource|null */
    private $proceso = null;

    private ?string $guion = null;

    private ?string $salida = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite no tiene bloqueo de filas: corre contra MariaDB y PostgreSQL.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        RefreshDatabaseState::$migrated = false;

        // Si el otro se cuelga con un bloqueo tomado, este tampoco espera para siempre (MariaDB ya corta a los 50 s).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("set lock_timeout = '{$this->limite}s'");
        }

        // Conexión aparte para mirar quién espera: dentro de una transacción PostgreSQL repite la primera respuesta.
        config(['database.connections.espia' => config('database.connections.'.DB::getDefaultConnection())]);
    }

    protected function tearDown(): void
    {
        $this->cerrar();
        DB::purge('espia');

        parent::tearDown();
    }

    /**
     * Arranca el otro proceso y vuelve cuando terminó o quedó detenido por un bloqueo. $codigo es
     * PHP que devuelve el texto que se lee en resultado().
     *
     * @return bool true si quedó esperando un bloqueo
     */
    protected function lanzar(string $codigo): bool
    {
        $this->cerrar();
        $this->guion = tempnam(sys_get_temp_dir(), 'doc39');
        $this->salida = tempnam(sys_get_temp_dir(), 'doc39');
        file_put_contents($this->guion, '<?php
            require '.var_export(base_path('vendor/autoload.php'), true).';
            $app = require '.var_export(base_path('bootstrap/app.php'), true).';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            echo "LISTO\n";
            try {
                echo (function () { '.$codigo.' })();
            } catch (Throwable $e) {
                echo "FALLA ".$e->getMessage();
            }');

        // La salida va a un archivo: en Windows una tubería no se puede leer sin quedarse esperando.
        $delMotor = DB::getDriverName() === 'pgsql' ? ['-d', 'extension=pdo_pgsql'] : [];
        $this->proceso = proc_open([PHP_BINARY, ...$delMotor, $this->guion], [1 => ['file', $this->salida, 'w'], 2 => ['redirect', 1]], $tubos);
        $this->assertIsResource($this->proceso);

        $seDetuvo = false;
        $this->esperar(function () use (&$seDetuvo) {
            if (! proc_get_status($this->proceso)['running']) {
                return true;
            }

            return $seDetuvo = str_starts_with((string) file_get_contents($this->salida), "LISTO\n") && $this->hayAlguienEsperando();
        }, 'El otro proceso ni terminó ni quedó esperando un bloqueo');

        $this->assertStringStartsWith("LISTO\n", (string) file_get_contents($this->salida), 'El otro proceso no arrancó.');

        return $seDetuvo;
    }

    /** Espera a que el otro proceso termine y devuelve lo que imprimió. */
    protected function resultado(): string
    {
        $this->esperar(fn () => ! proc_get_status($this->proceso)['running'], 'El otro proceso no terminó');

        return trim(substr((string) file_get_contents($this->salida), strlen("LISTO\n")));
    }

    private function esperar(callable $listo, string $mensaje): void
    {
        $fin = microtime(true) + $this->limite;

        while (! $listo()) {
            if (microtime(true) >= $fin) {
                $dicho = trim((string) file_get_contents($this->salida));
                $this->cerrar();
                $this->fail("{$mensaje} en {$this->limite} s: se mató. Alcanzó a imprimir: {$dicho}");
            }

            usleep(200_000); // innodb_trx no se refresca si se consulta más seguido que cada 100 ms.
        }
    }

    /** En MariaDB leer innodb_trx pide el permiso PROCESS. */
    private function hayAlguienEsperando(): bool
    {
        $sql = DB::getDriverName() === 'pgsql'
            ? "select count(*) as n from pg_stat_activity where datname = current_database() and wait_event_type = 'Lock'"
            : "select count(*) as n from information_schema.innodb_trx t join information_schema.processlist p
                on p.id = t.trx_mysql_thread_id where t.trx_state = 'LOCK WAIT' and p.db = database()";

        return DB::connection('espia')->selectOne($sql)->n > 0;
    }

    private function cerrar(): void
    {
        if ($this->proceso !== null) {
            proc_terminate($this->proceso);
            proc_close($this->proceso);
            $this->proceso = null;
        }

        foreach ([$this->guion, $this->salida] as $archivo) {
            if ($archivo !== null) {
                @unlink($archivo);
            }
        }

        $this->guion = $this->salida = null;
    }
}
