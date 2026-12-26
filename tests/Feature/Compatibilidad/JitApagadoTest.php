<?php

namespace Tests\Feature\Compatibilidad;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Prompts\Prompt;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\TestCase;

/**
 * DOC-39 (PA-04): la migración de la intercalación apaga el JIT para la cuenta de Documenta en su
 * base. Sin la transacción de RefreshDatabase: el ajuste solo lo ve una conexión nueva.
 */
class JitApagadoTest extends TestCase
{
    private const MIGRACION = 'migrations/2026_12_26_000002_pgsql_intercalacion_sin_mayusculas_ni_tildes.php';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('El JIT solo se apaga en PostgreSQL.');
        }

        // Estas pruebas dejan la base a su manera: la siguiente con RefreshDatabase la vuelve a crear.
        RefreshDatabaseState::$migrated = false;
    }

    public function test_ca01_la_cuenta_de_documenta_busca_sin_jit(): void
    {
        // El ajuste sobrevive a migrate:fresh: sin quitarlo antes, la prueba pasaría sola.
        $this->quitarElAjuste();
        $this->assertSame([], $this->ajustesDeJit());

        Artisan::call('migrate:fresh', ['--force' => true]);

        $this->assertSame(['jit=off'], $this->ajustesDeJit());
        config(['database.connections.nueva' => config('database.connections.'.DB::getDefaultConnection())]);
        $this->assertSame('off', DB::connection('nueva')->scalar('show jit'));
        DB::purge('nueva');

        (require database_path(self::MIGRACION))->down();

        $this->assertSame([], $this->ajustesDeJit());
    }

    public function test_ca01_sin_permiso_para_apagar_el_jit_la_migracion_avisa_y_sigue(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $migracion = require database_path(self::MIGRACION);
        $migracion->down();

        // La cuenta siempre puede cambiar sus propios valores: el fallo se provoca haciendo de solo
        // lectura el punto de guardado de esa sentencia.
        DB::connection()->beforeExecuting(function (string $sql, array $valores, Connection $conexion) {
            if (str_contains($sql, 'set jit = off')) {
                $conexion->getPdo()->exec('set local transaction_read_only = on');
            }
        });
        Log::spy();
        Prompt::setOutput($consola = new BufferedOutput);

        try {
            DB::transaction(fn () => $migracion->up()); // como la corre el migrador
        } finally {
            Prompt::setOutput(new ConsoleOutput);
        }

        $donde = DB::selectOne('select current_user as cuenta, current_database() as base');
        $sentencia = "ALTER ROLE \"{$donde->cuenta}\" IN DATABASE \"{$donde->base}\" set jit = off;";
        $dicho = $consola->fetch();
        $this->assertStringContainsString($sentencia, $dicho);
        $this->assertStringContainsString('show jit;', $dicho);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $mensaje) => str_contains($mensaje, $sentencia));

        $this->assertSame([], $this->ajustesDeJit());
        $this->assertNotNull(DB::scalar("select collname from pg_collation where collname = 'documenta_ci_ai'"));
        $this->assertGreaterThan(0, DB::scalar("select count(*) from pg_attribute a join pg_collation c on c.oid = a.attcollation where c.collname = 'documenta_ci_ai'"));
    }

    private function quitarElAjuste(): void
    {
        DB::unprepared(<<<'SQL'
            do $$ begin
                execute format('alter role current_user in database %I reset jit', current_database());
            end $$
            SQL);
    }

    /** @return list<string> lo que la base guarda sobre el JIT para esta cuenta en esta base */
    private function ajustesDeJit(): array
    {
        return array_column(DB::select("select c from pg_db_role_setting s
            join pg_database d on d.oid = s.setdatabase
            join pg_roles r on r.oid = s.setrole
            cross join unnest(s.setconfig) as c
            where d.datname = current_database() and r.rolname = current_user and c like 'jit=%'"), 'c');
    }
}
