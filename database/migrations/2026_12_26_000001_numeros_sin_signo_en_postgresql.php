<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DOC-39 (CA-31): PostgreSQL no tiene números «sin signo». Cada columna `unsigned` de MariaDB
 * (sin contar llaves) recibe un CHECK con los mismos límites. Solo actúa en pgsql.
 * Las `int` y `bigint` conservan su tipo y su tope de PostgreSQL: solo se les prohíben los negativos.
 */
return new class extends Migration
{
    /** unsignedSmallInteger: `smallint` llega a 32 767, así que pasan a `integer` con tope 65 535. */
    private const PEQUENAS = [
        'usuario_hc_caracterizaciones' => ['calle_anios', 'calle_meses', 'calle_semanas'],
        'marcaciones' => ['minutos_tarde'],
        'nodos' => ['orden'],
        'tipos_turno' => ['orden'],
    ];

    /** unsignedTinyInteger: quedan en `smallint` con tope 255. */
    private const MINIMAS = [
        'jobs' => ['attempts'],
        'recepciones' => ['nodo'],
        'derivaciones' => ['comuna'],
        'casos_cctv' => ['comuna'],
        'supervisiones' => ['c_horario', 'c_presencia', 'c_territorio', 'c_aplicativos', 'c_protocolos', 'c_epp',
            'c_comunidad', 'c_mediacion', 'c_presentacion', 'calificacion_global'],
    ];

    /** unsignedInteger y unsignedBigInteger. */
    private const DEMAS = [
        'sessions' => ['user_id'],
        'jobs' => ['reserved_at', 'available_at', 'created_at'],
        'notifications' => ['notifiable_id'],
        'documento_versiones' => ['numero', 'tamano'],
        'auditorias' => ['auditable_id'],
        'enlaces_carga' => ['max_usos', 'usos'],
        'recepciones' => ['tamano'],
        'nodos' => ['radio_m'],
        'marcaciones' => ['precision_m'],
        'novedades_turno' => ['minutos'],
        'avisos' => ['destinatarios'],
        'derivaciones' => ['tiempo_respuesta_min', 'numero'],
        'supervisiones' => ['precision_m'],
        'usuarios_hc' => ['foto_id', 'revision'],
        'usuario_hc_fotos' => ['tamano'],
        'casos_cctv' => ['numero', 'tiempo_respuesta_min'],
        'sede_capacidades' => ['capacidad'],
        'estadias' => ['activa_usuario_hc_id', 'revision'],
        'cierres' => ['version', 'tamano', 'desactualizado_estadia_id'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::PEQUENAS as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                DB::statement("ALTER TABLE {$tabla} ALTER COLUMN {$columna} TYPE integer");
            }
        }

        foreach ([[self::PEQUENAS, 65535], [self::MINIMAS, 255], [self::DEMAS, null]] as [$grupo, $tope]) {
            foreach ($grupo as $tabla => $columnas) {
                foreach ($columnas as $columna) {
                    $limites = "{$columna} >= 0".($tope ? " AND {$columna} <= {$tope}" : '');
                    DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT ck_{$tabla}_{$columna}_sin_signo CHECK ({$limites})");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([self::PEQUENAS, self::MINIMAS, self::DEMAS] as $grupo) {
            foreach ($grupo as $tabla => $columnas) {
                foreach ($columnas as $columna) {
                    DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT ck_{$tabla}_{$columna}_sin_signo");
                }
            }
        }

        // Si algún valor pasa de 32 767, volver a smallint falla a propósito.
        foreach (self::PEQUENAS as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                DB::statement("ALTER TABLE {$tabla} ALTER COLUMN {$columna} TYPE smallint");
            }
        }
    }
};
