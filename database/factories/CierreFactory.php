<?php

namespace Database\Factories;

use App\Models\Cierre;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;

/**
 * Cierres de prueba (diciembre de 2026, v1, Cerrado y Vigente). Escribe un archivo de
 * bytes fijos en el disco de la plataforma: la prueba usa Storage::fake(config('repositorio.disco')).
 *
 * @extends Factory<Cierre>
 */
class CierreFactory extends Factory
{
    public const BYTES = 'BYTES-FIJOS-DEL-CIERRE';

    protected $model = Cierre::class;

    public function definition(): array
    {
        return [
            'sede_id' => Sede::factory(),
            'dependencia_id' => fn (array $a) => Sede::withoutGlobalScopes()->find($a['sede_id'])->dependencia_id,
            'componente_id' => fn (array $a) => Sede::withoutGlobalScopes()->find($a['sede_id'])->componente_id,
            'periodo' => '2026-12',
            'version' => 1,
            'ruta' => fn (array $a) => "cierres/{$a['dependencia_id']}/{$a['sede_id']}/{$a['periodo']}-v{$a['version']}-".fake()->uuid().'.xlsx',
            'tamano' => strlen(self::BYTES),
            'cerrado_por' => User::factory(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (Cierre $cierre) => Storage::disk(config('repositorio.disco'))->put($cierre->ruta, self::BYTES));
    }

    public function en(Sede $sede): static
    {
        return $this->state(fn () => ['sede_id' => $sede->id, 'dependencia_id' => $sede->dependencia_id, 'componente_id' => $sede->componente_id]);
    }

    public function reabierto(): static
    {
        return $this->state(fn () => [
            'reabierto_por' => User::factory(),
            'reabierto_en' => now(),
            'motivo_reapertura' => 'Faltaba un egreso',
        ]);
    }

    public function desactualizado(): static
    {
        return $this->reabierto()->state(fn () => ['desactualizado_en' => now(), 'desactualizado_accion' => 'corregir_egreso']);
    }
}
