<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * DOC-39 (CA-36): en PostgreSQL, comparar, ordenar y repetir ignoran mayúsculas, tildes y «ñ»,
 * como hace MariaDB con `utf8mb4_unicode_ci`. Lo da una intercalación ICU no determinista
 * (nivel 1: «José» = «JOSE», «Peña» = «pena») puesta en las columnas de texto del negocio, así que
 * las igualdades, los `unique` y el `order by` no cambian. Buscar es aparte: sobre ella un `like`
 * es muy lento, y toda búsqueda pasa por las macros `whereTexto` y `orWhereTexto`
 * (`AppServiceProvider`). Exige PostgreSQL 18 y no admite `ilike` ni expresiones regulares.
 *
 * Toda migración futura que cree columnas de texto, o les haga `->change()` (la quita), termina con
 * `IntercalacionPostgres::aplicar()`. Fuera de PostgreSQL no hace nada. No usar
 * `->collation(...)`: en MariaDB fallaría.
 */
class IntercalacionPostgres
{
    private const NOMBRE = 'documenta_ci_ai';

    /** Tablas del framework. */
    private const TABLAS_FUERA = [
        'migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches',
        'failed_jobs', 'password_reset_tokens', 'notifications',
    ];

    /** Contraseñas, tokens, identificadores de Authentik, huellas y rutas: se comparan exactas. */
    private const COLUMNAS_FUERA = [
        'password', 'remember_token', 'authentik_id', 'authentik_sub',
        'hash', 'token_hash', 'token_cifrado', 'ruta',
    ];

    /** Crea la intercalación y la pone donde falte; repetirlo no reescribe nada. */
    public static function aplicar(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('create collation if not exists '.self::NOMBRE." (provider = icu, locale = 'und-u-ks-level1', deterministic = false)");

        self::cambiar(self::pendientes(), self::NOMBRE);
    }

    /** Devuelve a la intercalación de la base todas las columnas que la llevan y la borra. */
    public static function revertir(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        self::cambiar(array_filter(self::columnasDeTexto(), fn (object $c): bool => $c->intercalacion === self::NOMBRE), '"default"');

        DB::statement('drop collation if exists '.self::NOMBRE);
    }

    /**
     * Las columnas de texto del negocio que deberían llevar la regla y no la llevan.
     *
     * @return list<string> «tabla.columna»
     */
    public static function columnasSinRegla(): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            return [];
        }

        return array_map(fn (object $c): string => "{$c->tabla}.{$c->columna}", self::pendientes());
    }

    /** @return list<object> */
    private static function pendientes(): array
    {
        return array_values(array_filter(self::columnasDeTexto(), fn (object $c): bool => $c->intercalacion !== self::NOMBRE
            && ! in_array($c->tabla, self::TABLAS_FUERA, true)
            && ! in_array($c->columna, self::COLUMNAS_FUERA, true)));
    }

    /**
     * Todas las columnas `varchar`, `char` y `text` de las tablas del esquema en uso.
     *
     * @return list<object{tabla: string, columna: string, tipo: string, intercalacion: ?string}>
     */
    private static function columnasDeTexto(): array
    {
        return DB::select(
            "select c.relname as tabla, a.attname as columna, format_type(a.atttypid, a.atttypmod) as tipo, o.collname as intercalacion
               from pg_attribute a
               join pg_class c on c.oid = a.attrelid and c.relkind in ('r', 'p') and c.relnamespace = current_schema()::regnamespace
               join pg_type t on t.oid = a.atttypid and t.typname in ('varchar', 'bpchar', 'text')
               left join pg_collation o on o.oid = a.attcollation
              where a.attnum > 0 and not a.attisdropped
              order by c.relname, a.attnum"
        );
    }

    /** Una sola sentencia por tabla, para reescribirla una vez. */
    private static function cambiar(array $columnas, string $intercalacion): void
    {
        $porTabla = [];

        foreach ($columnas as $c) {
            $porTabla[$c->tabla][] = 'alter column "'.$c->columna.'" type '.$c->tipo.' collate '.$intercalacion;
        }

        foreach ($porTabla as $tabla => $cambios) {
            DB::statement('alter table "'.$tabla.'" '.implode(', ', $cambios));
        }
    }
}
