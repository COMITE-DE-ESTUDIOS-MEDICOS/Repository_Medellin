<?php

namespace App\Models;

use App\Enums\RolDependencia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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
     * Último número usado por los casos de la dependencia (RN-29), contando los eliminados y sin contar
     * los que no tienen número. Se llama siempre dentro de una transacción: quien numera espera su turno
     * hasta que la anterior confirme. La fila de la dependencia no se bloquea: daba bloqueo mutuo con
     * quien atiende un caso, que lo bloquea y después inserta filas con llave foránea a ella.
     * PostgreSQL no admite FOR UPDATE con max(): usa un bloqueo consultivo por tabla y dependencia.
     * MariaDB bloquea al leer el máximo; SQLite no bloquea.
     *
     * @param  class-string<Model>  $modelo
     */
    public static function ultimoNumero(int $id, string $modelo): int
    {
        $casos = $modelo::withoutGlobalScopes()->where('dependencia_id', $id);

        if (DB::getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtext(?::text), ?::int)', [(new $modelo)->getTable(), $id]);
        } else {
            $casos->lockForUpdate();
        }

        return (int) $casos->max('numero');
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
