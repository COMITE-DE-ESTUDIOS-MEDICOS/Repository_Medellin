<?php

namespace App\Models;

use App\Enums\AccionAuditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Auditoria extends Model
{
    protected $table = 'auditorias';

    protected $fillable = [
        'dependencia_id',
        'componente_id',
        'user_id',
        'accion',
        'auditable_type',
        'auditable_id',
        'descripcion',
        'datos',
        'ip',
        'agente',
    ];

    protected function casts(): array
    {
        return ['datos' => 'array'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function dependencia(): BelongsTo
    {
        return $this->belongsTo(Dependencia::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function getEtiquetaAccionAttribute(): string
    {
        return AccionAuditoria::tryFrom($this->accion)?->etiqueta() ?? $this->accion;
    }

    /**
     * Los datos como una línea para la lista de Auditoría: «clave: valor · …», sin «origen» ni
     * «carpeta» (tienen su columna). Acepta cualquier profundidad: la corrección de un caso de
     * Seguridad CCTV guarda «cambios» como campo → {antes, despues}, y unirlo con implode()
     * tumbaba la página (error 500).
     */
    public function datosLegibles(): string
    {
        return collect($this->datos)->except(['origen', 'carpeta'])
            ->map(fn (mixed $valor, string|int $clave): string => $clave.': '.self::legible($valor))
            ->join(' · ');
    }

    private static function legible(mixed $valor, bool $dentro = false): string
    {
        if (is_bool($valor)) {
            return $valor ? 'Sí' : 'No';
        }

        if (! is_array($valor)) {
            return (string) $valor;
        }

        // Un cambio: «antes → después».
        if (count($valor) === 2 && array_key_exists('antes', $valor) && array_key_exists('despues', $valor)) {
            $lado = fn (mixed $v): string => $v === null || $v === '' ? '(vacío)' : self::legible($v, true);

            return $lado($valor['antes']).' → '.$lado($valor['despues']);
        }

        // Una lista: separada por comas, como antes.
        if (array_is_list($valor)) {
            return implode(', ', array_map(fn (mixed $v): string => self::legible($v, true), $valor));
        }

        // Clave → valor: separados por «;», y entre paréntesis si va dentro de otro.
        $texto = collect($valor)->map(fn (mixed $v, string|int $k): string => $k.': '.self::legible($v, true))->join('; ');

        return $dentro ? "({$texto})" : $texto;
    }
}
