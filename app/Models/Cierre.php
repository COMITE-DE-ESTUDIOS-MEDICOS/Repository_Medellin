<?php

namespace App\Models;

use App\Models\Concerns\DelComponente;
use App\Models\Scopes\DependenciaScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DOC-30: una versión del cierre de un mes de una sede, con su archivo. No hay
 * método que la borre ni que cambie el archivo (CA-25): reabrir marca, cerrar de
 * nuevo crea otra versión. Las columnas las pone el servicio, no un formulario.
 */
#[ScopedBy([DependenciaScope::class])]
class Cierre extends Model
{
    use DelComponente, HasFactory;

    protected $table = 'cierres';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'tamano' => 'integer',
            'reabierto_en' => 'datetime',
            'desactualizado_en' => 'datetime',
        ];
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }

    public function reabiertoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reabierto_por');
    }

    /** «2026-12» -> «diciembre de 2026», sin depender de APP_LOCALE. */
    public static function nombrePeriodo(string $periodo): string
    {
        return Carbon::createFromFormat('!Y-m', $periodo)->locale('es')->translatedFormat('F \d\e Y');
    }
}
