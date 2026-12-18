<?php

namespace App\Models\Concerns;

use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Documento;
use App\Models\Scopes\ComponenteScope;
use App\Services\ContextoDependencia;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * DOC-37 (plan-documentos D3): carpeta, documento, enlace, recepción y grupo de custodia son
 * de un componente. El componente se pone en un solo lugar, aquí.
 *
 * - Lee solo lo del componente donde está parado el usuario y, mientras el dato es opcional,
 *   lo que aún no tiene componente (CA-24: Documentos se ve como hoy hasta el llenado).
 * - Al crear lo toma, en este orden: el que se le pasó, el de lo que lo contiene, donde está
 *   parado el usuario y, solo en la ventana, el único componente con Documentos. Sin ninguno,
 *   falla y no guarda.
 * - Al guardar exige ser del mismo componente que lo contiene (CA-09), aunque la petición
 *   se arme a mano.
 *
 * La columna es 'componente_id'; un modelo con otra (EnlaceCarga) redefine columnaComponente().
 */
trait PerteneceAComponente
{
    public static function bootPerteneceAComponente(): void
    {
        static::addGlobalScope(new ComponenteScope(static::columnaComponente(), true));

        static::saving(function (Model $registro) {
            $columna = static::columnaComponente();

            if ($registro->{$columna} === null && ! $registro->exists) {
                $registro->{$columna} = $registro->componenteContenedor()
                    ?? $registro->componenteDondeEstaParado()
                    ?? $registro->componenteUnicoConDocumentos();

                if ($registro->{$columna} === null) {
                    throw new RuntimeException('No se pudo saber de qué componente es este registro de '.$registro->getTable().'.');
                }
            }

            if ($registro->exists && ! $registro->isDirty([$columna, ...$registro->camposDelContenedor()])) {
                return;
            }

            $contenedor = $registro->componenteContenedor();

            // Un registro pendiente (sin componente) que entra a algo que sí lo tiene lo hereda: no se pierde nada
            // y no queda a la vista de todos. Un contenedor pendiente se tolera durante la ventana.
            if ($registro->{$columna} === null) {
                $registro->{$columna} = $contenedor;

                return;
            }

            abort_if($contenedor !== null && $contenedor !== (int) $registro->{$columna}, 403, 'Ese registro es de otro componente.');
        });
    }

    public static function columnaComponente(): string
    {
        return 'componente_id';
    }

    /** @return list<string> columnas que dicen qué lo contiene */
    protected function camposDelContenedor(): array
    {
        return ['carpeta_id'];
    }

    /** El componente de lo que lo contiene (por defecto, su carpeta); null si no tiene o aún no lo tiene. */
    protected function componenteContenedor(): ?int
    {
        return $this->carpeta_id
            ? Carpeta::withoutGlobalScopes()->whereKey($this->carpeta_id)->value('componente_id')
            : null;
    }

    private function componenteDondeEstaParado(): ?int
    {
        $contexto = app(ContextoDependencia::class);
        $componente = $contexto->filtraComponente() ? $contexto->componente() : null;

        return $componente && ($this->dependencia_id === null || $componente->dependencia_id === (int) $this->dependencia_id)
            ? $componente->id
            : null;
    }

    /** Solo mientras Documentos admite vacío: el único componente de la dependencia que lo tiene. */
    private function componenteUnicoConDocumentos(): ?int
    {
        if (Documento::pertenenciaObligatoria()) {
            return null;
        }

        $con = Componente::withoutGlobalScope(ComponenteScope::class)
            ->where('dependencia_id', $this->dependencia_id)
            ->get()
            ->filter(fn (Componente $c) => $c->tieneModulo('documentos'));

        return $con->count() === 1 ? $con->first()->id : null;
    }
}
