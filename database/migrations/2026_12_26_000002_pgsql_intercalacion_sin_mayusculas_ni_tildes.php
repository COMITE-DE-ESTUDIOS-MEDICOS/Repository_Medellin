<?php

use App\Support\IntercalacionPostgres;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * DOC-39 (PA-04, PA-05, PA-06): en PostgreSQL, buscar, comparar, ordenar y repetir ignoran
 * mayúsculas, tildes y «ñ»: la intercalación para comparar, ordenar y repetir, y la extensión
 * `unaccent` para buscar. En los demás motores no hace nada.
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
    }

    // La extensión se queda: puede haberla creado un administrador, y dejarla no cambia nada.
    public function down(): void
    {
        IntercalacionPostgres::revertir();
    }
};
