<?php

namespace App\Models;

use App\Enums\EstadoEscaneo;
use App\Models\Concerns\PerteneceAComponente;
use App\Models\Concerns\TamanoLegible;
use App\Models\Scopes\DependenciaScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Cadena de custodia de un archivo que entró por un enlace de carga.
 *
 * Ya no es una bandeja: el documento se crea en el acto, en la carpeta que
 * el enlace tiene asignada. Esta fila guarda lo que el documento por sí solo
 * no puede contar —quién dijo ser, desde qué IP, con qué navegador y con qué
 * huella llegó el archivo— y queda enlazada a él.
 */
#[ScopedBy([DependenciaScope::class])]
class Recepcion extends Model
{
    use HasFactory, PerteneceAComponente, TamanoLegible;

    /** El plural que toca: Eloquent adivinaría 'recepcions'. */
    protected $table = 'recepciones';

    protected $fillable = [
        'dependencia_id',
        'componente_id',
        'enlace_carga_id',
        'colaborador_id',
        'carpeta_sugerida_id',
        'remitente_nombre',
        'remitente_email',
        'remitente_entidad',
        'nodo',
        'tomada_at',
        'nombre_original',
        'ruta',
        'mime',
        'extension',
        'tamano',
        'hash',
        'mensaje',
        'estado',
        'estado_escaneo',
        'escaneado_at',
        'documento_id',
        'ip_remitente',
        'agente',
        'fuera_de_horario',
    ];

    protected function casts(): array
    {
        return [
            'estado' => \App\Enums\EstadoRecepcion::class,
            'estado_escaneo' => EstadoEscaneo::class,
            'tamano' => 'integer',
            'escaneado_at' => 'datetime',
            'tomada_at' => 'datetime',
            'fuera_de_horario' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $recepcion) {
            $recepcion->uuid ??= (string) Str::uuid();
        });
    }

    protected function camposDelContenedor(): array
    {
        return ['documento_id', 'enlace_carga_id', 'carpeta_sugerida_id'];
    }

    /** El de su documento o, si no lo tiene, el de su enlace o su carpeta. */
    protected function componenteContenedor(): ?int
    {
        return ($this->documento_id ? Documento::withoutGlobalScopes()->whereKey($this->documento_id)->value('componente_id') : null)
            ?? ($this->enlace_carga_id ? EnlaceCarga::withoutGlobalScopes()->whereKey($this->enlace_carga_id)->value('componente_dueno_id') : null)
            ?? ($this->carpeta_sugerida_id ? Carpeta::withoutGlobalScopes()->whereKey($this->carpeta_sugerida_id)->value('componente_id') : null);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Cuánto tardó el remitente en responder, en minutos, desde que se le
     * entregó el enlace hasta que llegó el archivo.
     *
     * No es columna a propósito: es una resta de dos fechas que ya están
     * guardadas, y tenerla duplicada solo abre la puerta a que un día no
     * coincidan. Devuelve null cuando no hay con qué restar: el enlace se
     * borró —la recepción le sobrevive por 'nullOnDelete'— o es anterior a
     * que se registrara la fecha de envío.
     */
    public function minutosDesdeEnvio(): ?int
    {
        $enviado = $this->enlace?->enviado_at;

        if ($enviado === null || $this->created_at === null) {
            return null;
        }

        // Sin signo: un enlace con la fecha corregida hacia adelante no
        // debe producir tiempos de respuesta negativos.
        return (int) abs($enviado->diffInMinutes($this->created_at));
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function dependencia(): BelongsTo
    {
        return $this->belongsTo(Dependencia::class);
    }

    public function enlace(): BelongsTo
    {
        return $this->belongsTo(EnlaceCarga::class, 'enlace_carga_id');
    }

    /** La persona de campo que envió, si se identificó con su cédula. */
    public function colaborador(): BelongsTo
    {
        return $this->belongsTo(Colaborador::class);
    }

    public function carpetaSugerida(): BelongsTo
    {
        return $this->belongsTo(Carpeta::class, 'carpeta_sugerida_id');
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class);
    }
}
