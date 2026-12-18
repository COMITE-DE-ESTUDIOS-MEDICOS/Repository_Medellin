<?php

namespace App\Models\Scopes;

use App\Services\ContextoDependencia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * DOC-25: cada usuario ve solo los datos de su componente, como DependenciaScope
 * con la dependencia. Sin contexto establecido (consola, colas, vía pública,
 * seeders) no filtra; establecido sin componente no deja ver nada (CA-15).
 *
 * Quien se lo salte a propósito usa withoutGlobalScope(ComponenteScope::class),
 * nunca withoutGlobalScopes(), para no perder también el de dependencia.
 */
class ComponenteScope implements Scope
{
    /**
     * $conPendientes (DOC-37, CA-24): deja pasar también lo que aún no tiene componente,
     * mientras el dato es opcional (Documentos antes del llenado). Con el dato obligatorio
     * ya no hay pendientes y no cambia nada.
     */
    public function __construct(protected string $columna = 'componente_id', protected bool $conPendientes = false) {}

    public function apply(Builder $builder, Model $model): void
    {
        $contexto = app(ContextoDependencia::class);

        if (! $contexto->filtraComponente()) {
            return;
        }

        $id = $contexto->componenteId();

        // Calificada con la tabla: las consultas con juntas fallan en MySQL si no.
        $columna = $model->getTable().'.'.$this->columna;

        if ($id === null) {
            $builder->whereRaw('1 = 0');
        } elseif ($this->conPendientes) {
            $builder->where(fn (Builder $q) => $q->where($columna, $id)->orWhereNull($columna));
        } else {
            $builder->where($columna, $id);
        }
    }
}
