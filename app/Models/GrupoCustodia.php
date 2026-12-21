<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAComponente;
use App\Models\Scopes\ComponenteScope;
use App\Models\Scopes\DependenciaScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Las personas que custodian unas carpetas (por ejemplo, «Líderes Nodo 6»).
 * Solo ellas —y Coordinación y Administración— ven y trabajan esas carpetas.
 * Lo que cada miembro puede hacer dentro lo sigue decidiendo su rol: un
 * miembro con Lectura revisa sin modificar.
 */
#[ScopedBy([DependenciaScope::class])]
class GrupoCustodia extends Model
{
    use PerteneceAComponente;

    protected $table = 'grupos_custodia';

    protected $fillable = ['dependencia_id', 'componente_id', 'nombre', 'descripcion'];

    protected function camposDelContenedor(): array
    {
        return [];
    }

    protected function componenteContenedor(): ?int
    {
        return null;
    }

    /**
     * El grupo «Responsables de Seguridad CCTV» del componente (D5); lo crea si no existe.
     * Un grupo anterior sin componente solo lo adopta el único componente con Documentos
     * (la ventana antes del llenado) o el que ya lo usa en su carpeta de CCTV; los demás
     * crean el suyo, para no custodiar con el grupo de Calle.
     */
    public static function cctvDe(Componente $componente): self
    {
        $buscar = fn () => static::withoutGlobalScopes()
            ->where(['dependencia_id' => $componente->dependencia_id, 'nombre' => CasoCctv::GRUPO_CUSTODIA]);

        $grupo = $buscar()->where('componente_id', $componente->id)->first();

        if ($grupo === null && ($anterior = $buscar()->whereNull('componente_id')->first()) && $anterior->puedeAdoptarlo($componente)) {
            $grupo = $anterior;
        }

        return $grupo ?? static::withoutGlobalScopes()->create([
            'dependencia_id' => $componente->dependencia_id, 'componente_id' => $componente->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA,
        ]);
    }

    private function puedeAdoptarlo(Componente $componente): bool
    {
        $conDocumentos = Componente::withoutGlobalScope(ComponenteScope::class)
            ->where('dependencia_id', $componente->dependencia_id)->get()
            ->filter(fn (Componente $c) => $c->tieneModulo('documentos'));

        return (! Documento::pertenenciaObligatoria() && $conDocumentos->count() === 1 && $conDocumentos->first()->is($componente))
            || Carpeta::withoutGlobalScopes()->where('grupo_custodia_id', $this->id)
                ->where('nombre', 'Seguridad CCTV · '.$componente->nombre)
                ->where(fn ($q) => $q->where('componente_id', $componente->id)->orWhereNull('componente_id'))->exists();
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'grupo_custodia_usuario')->withTimestamps();
    }

    public function carpetas(): HasMany
    {
        return $this->hasMany(Carpeta::class);
    }

    public function tieneA(User $usuario): bool
    {
        return $this->usuarios()->whereKey($usuario->id)->exists();
    }
}
