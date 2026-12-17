<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DOC-39 (PA-04, PA-05, PA-06): en PostgreSQL, buscar, comparar, ordenar y
 * repetir ignoran mayúsculas, tildes y «ñ», como hace MySQL con
 * `utf8mb4_unicode_ci`. Solo actúa en `pgsql`.
 *
 * Se crea una intercalación ICU no determinista (nivel 1: «José» = «JOSE»,
 * «Peña» = «pena») y se pone en las columnas de texto del negocio. Así los
 * `LIKE`, el `lower(col) like` de Filament, los `unique` y el `ORDER BY`
 * se comportan sin tocar el código. No funciona con `ILIKE` (el código no lo usa).
 *
 * Quedan fuera las tablas del framework y las columnas que deben compararse
 * tal cual (contraseñas, tokens, `sub` de Authentik, huellas y rutas).
 * Las tablas que se creen después con columnas de texto deben llevarla también:
 * `->collation(...)` o una migración como esta.
 */
return new class extends Migration
{
    private const NOMBRE = 'documenta_ci_ai';

    private const TABLAS_FUERA = [
        'migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches',
        'failed_jobs', 'password_reset_tokens', 'notifications',
    ];

    private const COLUMNAS_FUERA = [
        'password', 'remember_token', 'authentik_id', 'authentik_sub',
        'hash', 'ruta', 'token_cifrado',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $nombre = self::NOMBRE;
        DB::statement("create collation if not exists {$nombre} (provider = icu, locale = 'und-u-ks-level1', deterministic = false)");

        $this->cambiar(
            "select c.table_name t, c.column_name c, format_type(a.atttypid, a.atttypmod) tipo
               from information_schema.columns c
               join pg_attribute a on a.attrelid = format('%I.%I', c.table_schema, c.table_name)::regclass and a.attname = c.column_name
               join information_schema.tables t on t.table_schema = c.table_schema and t.table_name = c.table_name and t.table_type = 'BASE TABLE'
              where c.table_schema = current_schema() and c.data_type in ('character varying', 'text')",
            $nombre,
            true,
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $nombre = self::NOMBRE;

        $this->cambiar(
            "select c.relname t, a.attname c, format_type(a.atttypid, a.atttypmod) tipo
               from pg_attribute a
               join pg_class c on c.oid = a.attrelid and c.relnamespace = current_schema()::regnamespace and c.relkind = 'r'
               join pg_collation o on o.oid = a.attcollation
              where o.collname = '{$nombre}' and not a.attisdropped",
            '"default"',
            false,
        );

        DB::statement("drop collation if exists {$nombre}");
    }

    /** Una sola sentencia por tabla, para reescribirla una vez. */
    private function cambiar(string $consulta, string $intercalacion, bool $filtrar): void
    {
        $porTabla = [];

        foreach (DB::select($consulta) as $f) {
            if ($filtrar && (in_array($f->t, self::TABLAS_FUERA, true) || in_array($f->c, self::COLUMNAS_FUERA, true))) {
                continue;
            }
            $porTabla[$f->t][] = 'alter column "'.$f->c.'" type '.$f->tipo.' collate '.$intercalacion;
        }

        foreach ($porTabla as $tabla => $cambios) {
            DB::statement('alter table "'.$tabla.'" '.implode(', ', $cambios));
        }
    }
};
