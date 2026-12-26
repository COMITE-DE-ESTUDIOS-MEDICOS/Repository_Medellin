<?php

namespace Tests\Feature\Compatibilidad;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** DOC-39 (CA-32): las migraciones de la compatibilidad no hacen nada fuera de PostgreSQL. */
class MigracionesSoloPostgresqlTest extends TestCase
{
    private const MIGRACIONES = [
        '2026_12_26_000001_numeros_sin_signo_en_postgresql',
        '2026_12_26_000002_pgsql_intercalacion_sin_mayusculas_ni_tildes',
    ];

    public function test_ca32_las_migraciones_no_hacen_nada_fuera_de_postgresql(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->markTestSkipped('En PostgreSQL las dos migraciones sí actúan.');
        }

        foreach (self::MIGRACIONES as $nombre) {
            $archivo = database_path("migrations/{$nombre}.php");
            $this->assertFileExists($archivo, "Falta la migración {$nombre}.");
            $migracion = require $archivo;

            foreach (['up', 'down'] as $metodo) {
                // pretend() anota las sentencias sin ejecutarlas.
                $sentencias = DB::pretend(fn () => $migracion->{$metodo}());

                $this->assertSame([], array_column($sentencias, 'query'), "{$nombre}::{$metodo}() hace algo fuera de PostgreSQL.");
            }
        }
    }
}
