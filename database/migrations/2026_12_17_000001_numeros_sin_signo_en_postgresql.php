<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DOC-39 (CA-31): PostgreSQL no tiene números «sin signo». Solo actúa en pgsql:
 * - las columnas pequeñas que en MySQL llegaban a 65 535 pasan a integer (llegan a 2 147 483 647);
 * - todas las columnas `unsigned` del esquema reciben CHECK (col >= 0), como MySQL que no guarda negativos.
 * En MySQL y SQLite no hace nada.
 */
return new class extends Migration
{
    /** Antes unsignedSmallInteger (0 a 65 535 en MySQL; smallint llega a 32 767 en PostgreSQL). */
    private const AMPLIAR = [
        'usuario_hc_caracterizaciones' => ['calle_anios', 'calle_meses', 'calle_semanas'],
        'marcaciones' => ['minutos_tarde'],
        'nodos' => ['orden'],
        'tipos_turno' => ['orden'],
    ];

    /** Todas las columnas `unsigned*` de las migraciones (las de AMPLIAR se agregan abajo). */
    private const SIN_SIGNO = [
        'jobs' => ['attempts', 'reserved_at', 'available_at', 'created_at'],
        'documento_versiones' => ['numero', 'tamano'],
        'auditorias' => ['auditable_id'],
        'enlaces_carga' => ['max_usos', 'usos'],
        'recepciones' => ['tamano', 'nodo'],
        'nodos' => ['radio_m'],
        'marcaciones' => ['precision_m'],
        'novedades_turno' => ['minutos'],
        'avisos' => ['destinatarios'],
        'derivaciones' => ['tiempo_respuesta_min', 'numero', 'comuna'],
        'supervisiones' => ['c_horario', 'c_presencia', 'c_territorio', 'c_aplicativos', 'c_protocolos', 'c_epp',
            'c_comunidad', 'c_mediacion', 'c_presentacion', 'calificacion_global', 'precision_m'],
        'usuarios_hc' => ['foto_id', 'revision'],
        'usuario_hc_fotos' => ['tamano'],
        'casos_cctv' => ['numero', 'comuna', 'tiempo_respuesta_min', 'colaborador_asignado_id'],
        'sede_capacidades' => ['capacidad'],
        'estadias' => ['activa_usuario_hc_id', 'revision'],
        'cierres' => ['version', 'tamano', 'desactualizado_estadia_id'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::columnas() as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                if (! Schema::hasColumn($tabla, $columna)) {
                    continue;
                }
                if (in_array($columna, self::AMPLIAR[$tabla] ?? [], true)) {
                    DB::statement("ALTER TABLE \"{$tabla}\" ALTER COLUMN \"{$columna}\" TYPE integer");
                }
                DB::statement("ALTER TABLE \"{$tabla}\" DROP CONSTRAINT IF EXISTS \"{$this->nombre($tabla, $columna)}\"");
                DB::statement("ALTER TABLE \"{$tabla}\" ADD CONSTRAINT \"{$this->nombre($tabla, $columna)}\" CHECK (\"{$columna}\" >= 0)");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::columnas() as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                if (! Schema::hasColumn($tabla, $columna)) {
                    continue;
                }
                DB::statement("ALTER TABLE \"{$tabla}\" DROP CONSTRAINT IF EXISTS \"{$this->nombre($tabla, $columna)}\"");
                // Volver a smallint solo es posible si ningún valor pasa de 32 767; si pasa, falla a propósito.
                if (in_array($columna, self::AMPLIAR[$tabla] ?? [], true)) {
                    DB::statement("ALTER TABLE \"{$tabla}\" ALTER COLUMN \"{$columna}\" TYPE smallint");
                }
            }
        }
    }

    private static function columnas(): array
    {
        return array_merge_recursive(self::AMPLIAR, self::SIN_SIGNO);
    }

    private function nombre(string $tabla, string $columna): string
    {
        return substr("ck_{$tabla}_{$columna}_sin_signo", 0, 63);
    }
};
