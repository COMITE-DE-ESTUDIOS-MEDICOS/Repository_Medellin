<?php

namespace App\Models;

use App\Enums\RolDependencia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dependencia extends Model
{
    use HasFactory;

    protected $table = 'dependencias';

    protected $fillable = ['nombre', 'slug', 'descripcion', 'activa'];

    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'dependencia_usuario')
            ->withPivot('rol', 'aprueba_novedades', 'responsable_cctv', 'componente_id')
            ->withTimestamps();
    }

    /** DOC-25 (CA-12): los usuarios de un componente más Administración (el coordinador líder). */
    public function usuariosDelComponente(int $componenteId): BelongsToMany
    {
        return $this->usuarios()->where(fn ($q) => $q->where('dependencia_usuario.componente_id', $componenteId)
            ->orWhere('dependencia_usuario.rol', RolDependencia::Administracion->value));
    }

    /**
     * DOC-37 (D4): a quién avisar de algo de Documentos de un componente: quien hoy es de ese componente,
     * el coordinador líder y el superadministrador, activos. Sin componente (lo pendiente), toda la dependencia.
     */
    public function puedeEnterarseDelComponente(User $usuario, ?int $componenteId): bool
    {
        if (! $usuario->activo) {
            return false;
        }

        if ($usuario->es_superadmin || $componenteId === null) {
            return true;
        }

        $pivote = $usuario->dependencias()->whereKey($this->id)->first()?->pivot;

        return $pivote !== null
            && ($pivote->rol === RolDependencia::Administracion->value || (int) $pivote->componente_id === $componenteId);
    }

    public function carpetas(): HasMany
    {
        return $this->hasMany(Carpeta::class);
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class);
    }

    public function tiposDocumento(): HasMany
    {
        return $this->hasMany(TipoDocumento::class);
    }

    public function etiquetas(): HasMany
    {
        return $this->hasMany(Etiqueta::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
