<?php

use App\Support\IntercalacionPostgres;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use function Laravel\Prompts\warning;

/**
 * DOC-39 (PA-04, PA-05, PA-06): en PostgreSQL, buscar, comparar, ordenar y repetir ignoran
 * mayúsculas, tildes y «ñ»: la intercalación para comparar, ordenar y repetir, y la extensión
 * `unaccent` para buscar. Además apaga el JIT para la cuenta de Documenta en su base, que en estas
 * búsquedas cuesta más de lo que ahorra. En los demás motores no hace nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        try {
            DB::statement('create extension if not exists unaccent');
        } catch (QueryException $e) {
            $base = DB::getDatabaseName();

            throw new RuntimeException("No se pudo crear la extensión «unaccent» en la base «{$base}», que las búsquedas necesitan. "
                .'Da a la cuenta de Documenta el permiso CREATE sobre esa base, o pide a un administrador que corra en ella '
                .'CREATE EXTENSION unaccent; y vuelve a correr la migración.', 0, $e);
        }

        IntercalacionPostgres::aplicar();
        $this->cambiarJit('set jit = off');
    }

    // La extensión se queda: puede haberla creado un administrador, y dejarla no cambia nada.
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->cambiarJit('reset jit');
        }

        IntercalacionPostgres::revertir();
    }

    /**
     * El JIT de la cuenta conectada en la base conectada (vale para conexiones nuevas). Solo afecta
     * la velocidad: si no se puede, avisa y la migración sigue.
     */
    private function cambiarJit(string $cambio): void
    {
        try {
            // Punto de guardado: sin él, PostgreSQL deja abortada la migración entera aunque se atrape el fallo.
            DB::transaction(fn () => DB::unprepared(<<<SQL
                do \$\$ begin
                    execute format('alter role current_user in database %I {$cambio}', current_database());
                end \$\$
                SQL));
        } catch (QueryException $e) {
            $donde = DB::selectOne('select current_user as cuenta, current_database() as base');
            $comillas = fn (string $nombre) => '"'.str_replace('"', '""', $nombre).'"';
            $mensaje = "No se pudo cambiar el JIT de la cuenta «{$donde->cuenta}» en la base «{$donde->base}»; la migración sigue."
                .PHP_EOL.'Que un administrador corra:'
                .PHP_EOL."ALTER ROLE {$comillas($donde->cuenta)} IN DATABASE {$comillas($donde->base)} {$cambio};"
                .PHP_EOL.'y lo compruebe con «show jit;» desde una conexión nueva con esa cuenta.';

            warning($mensaje);
            Log::warning($mensaje, ['error' => $e->getMessage()]);
        }
    }
};
