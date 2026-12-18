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

    /**
     * Último número usado por los casos de la dependencia (RN-29), contando los eliminados.
     * Bloquea primero la fila de la dependencia: dos registros a la vez hacen cola aquí, igual en MySQL y
     * PostgreSQL (este no admite FOR UPDATE con max()). El máximo se lee con bloqueo para ver lo último
     * confirmado, no la foto que MySQL tomó al abrir la transacción.
     *
     * @param  class-string<Model>  $modelo
     */
    public static function ultimoNumero(int $id, string $modelo): int
    {
        static::whereKey($id)->lockForUpdate()->firstOrFail();

        return (int) $modelo::withoutGlobalScopes()->where('dependencia_id', $id)
            ->whereNotNull('numero')->orderByDesc('numero')->lockForUpdate()->value('numero');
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
