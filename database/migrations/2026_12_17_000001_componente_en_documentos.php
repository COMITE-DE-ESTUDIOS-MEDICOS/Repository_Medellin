<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DOC-37 (plan-documentos D2): Documentos por componente, despliegue 1. SOLO AGREGA:
 * el componente de carpetas, documentos, grupos de custodia y recepciones (opcional) y el
 * dueño de los enlaces de carga. 'enlaces_carga.componente_id' ya existe y significa otra
 * cosa (quien envía se identifica con su cédula): no se toca.
 *
 * - restrictOnDelete, no nullOnDelete: con nullOnDelete MySQL no deja volver obligatoria la columna.
 * - El índice de grupos_custodia pasa a (dependencia, componente, nombre): se crea el nuevo
 *   ANTES de quitar el viejo, porque MySQL usa ese índice para la llave de la dependencia.
 * - Cada paso se hace solo si falta: MySQL no deshace una migración a medias y así se repite.
 * - La que lo vuelve obligatorio NO está aquí: va en otra rama y solo después del llenado.
 */
return new class extends Migration
{
    /** tabla => columna */
    private const COLUMNAS = [
        'carpetas' => 'componente_id',
        'documentos' => 'componente_id',
        'grupos_custodia' => 'componente_id',
        'recepciones' => 'componente_id',
        'enlaces_carga' => 'componente_dueno_id',
    ];

    public function up(): void
    {
        foreach (self::COLUMNAS as $tabla => $columna) {
            if (! Schema::hasColumn($tabla, $columna)) {
                Schema::table($tabla, fn (Blueprint $t) => $t->foreignId($columna)->nullable()->constrained('componentes')->restrictOnDelete());
            } elseif (! $this->tieneLlave($tabla, $columna)) {
                Schema::table($tabla, fn (Blueprint $t) => $t->foreign($columna)->references('id')->on('componentes')->restrictOnDelete());
            }
        }

        if (! Schema::hasIndex('grupos_custodia', 'grupos_custodia_dependencia_id_componente_id_nombre_unique')) {
            Schema::table('grupos_custodia', fn (Blueprint $t) => $t->unique(['dependencia_id', 'componente_id', 'nombre']));
        }

        if (Schema::hasIndex('grupos_custodia', 'grupos_custodia_dependencia_id_nombre_unique')) {
            Schema::table('grupos_custodia', fn (Blueprint $t) => $t->dropUnique(['dependencia_id', 'nombre']));
        }
    }

    /**
     * Se NIEGA si quitar las columnas dejaría a otro componente sin sus datos: eso ya no es
     * volver atrás, es perder lo que hizo. Lo único que se pierde si se deja pasar es la marca,
     * que el comando de llenado reconstruye.
     */
    public function down(): void
    {
        $this->negarSiOtroComponenteYaUsaDocumentos();

        if (! Schema::hasIndex('grupos_custodia', 'grupos_custodia_dependencia_id_nombre_unique')) {
            Schema::table('grupos_custodia', fn (Blueprint $t) => $t->unique(['dependencia_id', 'nombre']));
        }

        if (Schema::hasIndex('grupos_custodia', 'grupos_custodia_dependencia_id_componente_id_nombre_unique')) {
            Schema::table('grupos_custodia', fn (Blueprint $t) => $t->dropUnique(['dependencia_id', 'componente_id', 'nombre']));
        }

        foreach (self::COLUMNAS as $tabla => $columna) {
            if (Schema::hasColumn($tabla, $columna)) {
                Schema::table($tabla, function (Blueprint $t) use ($tabla, $columna) {
                    if ($this->tieneLlave($tabla, $columna)) {
                        $t->dropForeign([$columna]);
                    }

                    $t->dropColumn($columna);
                });
            }
        }
    }

    private function tieneLlave(string $tabla, string $columna): bool
    {
        return collect(Schema::getForeignKeys($tabla))->contains(fn ($llave) => $llave['columns'] === [$columna]);
    }

    private function negarSiOtroComponenteYaUsaDocumentos(): void
    {
        $conDocumentos = DB::table('componentes')->whereNull('deleted_at')->get(['id', 'dependencia_id', 'modulos'])
            ->filter(fn ($c) => in_array('documentos', json_decode($c->modulos ?? '[]', true) ?? [], true));

        if ($conDocumentos->groupBy('dependencia_id')->contains(fn ($grupo) => $grupo->count() > 1)) {
            $this->negar('hay más de un componente con Documentos en una misma dependencia');
        }

        $duenos = $conDocumentos->pluck('id')->all();
        $ajeno = fn ($q, string $columna) => $q->whereNotNull($columna)->whereNotIn($columna, $duenos);

        $hallazgos = [
            'carpetas hechas por una persona' => $ajeno(DB::table('carpetas')->whereNotNull('creado_por'), 'componente_id'),
            'documentos en la raíz' => $ajeno(DB::table('documentos')->whereNull('carpeta_id'), 'componente_id'),
            'enlaces de carga' => $ajeno(DB::table('enlaces_carga'), 'componente_dueno_id'),
            'recepciones' => $ajeno(DB::table('recepciones'), 'componente_id'),
            'grupos de custodia' => $ajeno(DB::table('grupos_custodia'), 'componente_id'),
        ];

        foreach ($hallazgos as $que => $consulta) {
            if ($consulta->exists()) {
                $this->negar("hay {$que} de un componente distinto del que tiene Documentos");
            }
        }
    }

    private function negar(string $motivo): never
    {
        throw new RuntimeException(
            "No se puede devolver esta migración: {$motivo}. Quitar la marca de componente los dejaría "
            .'a la vista de Calle. Apaga Documentos en ese componente y corrige hacia adelante; no se borra nada.'
        );
    }
};
