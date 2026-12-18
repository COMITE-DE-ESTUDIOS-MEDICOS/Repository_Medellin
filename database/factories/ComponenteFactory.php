<?php

namespace Database\Factories;

use App\Models\Componente;
use App\Models\Carpeta;
use App\Models\Dependencia;
use App\Models\Scopes\ComponenteScope;
use App\Services\ContextoDependencia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Componente>
 */
class ComponenteFactory extends Factory
{
    protected $model = Componente::class;

    public function definition(): array
    {
        $nombre = 'Componente '.fake()->unique()->numberBetween(1, 99999);

        return [
            'dependencia_id' => Dependencia::factory(),
            'nombre' => $nombre,
            'slug' => str($nombre)->slug()->toString(),
            'activo' => true,
            'config' => null,
            'modulos' => array_keys(Componente::MODULOS),
        ];
    }

    /**
     * DOC-37: el componente por defecto de lo que nace en Documentos (carpeta, documento, enlace,
     * recepción): el de su carpeta; si no, donde está parado el usuario; si no, el primero de la
     * dependencia, y si no hay ninguno, «Calle». Lo usan las fábricas, como el modelo en producción.
     *
     * @param  array<string, mixed>  $atributos  los ya resueltos (dependencia_id, carpeta_id...)
     */
    public static function porDefecto(array $atributos, ?int $carpetaId = null): int
    {
        $dependenciaId = $atributos['dependencia_id'];
        $contexto = app(ContextoDependencia::class);

        return ($carpetaId ? Carpeta::withoutGlobalScopes()->whereKey($carpetaId)->value('componente_id') : null)
            ?? ($contexto->filtraComponente() && $contexto->componente()?->dependencia_id === $dependenciaId ? $contexto->componenteId() : null)
            ?? Componente::withoutGlobalScope(ComponenteScope::class)->where('dependencia_id', $dependenciaId)->orderBy('id')->value('id')
            ?? Componente::factory()->create(['dependencia_id' => $dependenciaId, 'nombre' => 'Calle', 'slug' => 'calle'])->id;
    }

    /** DOC-25: como Básica y Estabilización hoy, sin ningún módulo. */
    public function sinModulos(): static
    {
        return $this->state(fn () => ['modulos' => []]);
    }

    /** Reglas propias de este componente, encima de Componente::REGLAS. */
    public function conReglas(array $reglas): static
    {
        return $this->state(fn () => ['config' => $reglas]);
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
