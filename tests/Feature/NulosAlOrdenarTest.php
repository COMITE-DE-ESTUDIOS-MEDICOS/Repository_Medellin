<?php

namespace Tests\Feature;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Nodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * DOC-39: MySQL pone los NULL al final en DESC y PostgreSQL al principio.
 * Los casos anteriores a la numeración tienen `numero = null` y no deben
 * reiniciar el consecutivo (RN-29, CA-09).
 */
class NulosAlOrdenarTest extends TestCase
{
    use RefreshDatabase;

    private function base(Dependencia $dependencia, Componente $componente, Nodo $nodo): array
    {
        return [
            'dependencia_id' => $dependencia->id, 'componente_id' => $componente->id, 'cedula' => '1017000111',
            'nombre' => 'Ana', 'cargo' => 'Monitor', 'nodo_id' => $nodo->id, 'fecha_requerimiento' => now()->toDateString(),
            'hora_requerimiento' => '10:00', 'entidad' => 'Policía Nacional', 'descripcion' => 'Traslado.',
            'ubicacion' => 'Castilla', 'estado' => Derivacion::PENDIENTE,
        ];
    }

    public function test_el_ultimo_numero_ignora_los_casos_viejos_sin_numero(): void
    {
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $nodo = Nodo::factory()->create(['componente_id' => $calle->id]);

        Derivacion::create($this->base($dependencia, $calle, $nodo) + ['numero' => null]);
        Derivacion::create($this->base($dependencia, $calle, $nodo) + ['numero' => 5]);

        $this->assertSame(5, Dependencia::ultimoNumero($dependencia->id, Derivacion::class));
    }

    public function test_crear_un_caso_con_un_caso_viejo_sin_numero_sigue_el_consecutivo(): void
    {
        Storage::fake(config('repositorio.disco'));

        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $nodo = Nodo::factory()->create(['componente_id' => $calle->id]);
        $usuario = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $calle);

        Derivacion::create($this->base($dependencia, $calle, $nodo) + ['numero' => null]);
        Derivacion::create($this->base($dependencia, $calle, $nodo) + ['numero' => 7]);

        $this->actingAs($usuario)->post(route('admin.turnos.derivaciones.store'), [
            'clave_formulario' => (string) Str::uuid(), 'componente_id' => $calle->id,
            'descripcion' => 'Habitante de calle requiere traslado.', 'remitente' => 'alcaldia',
            'ubicacion' => 'Cra. 65 #97-121', 'comuna' => 5,
        ])->assertSessionHas('caso.creado.codigo', 'DC-008');
    }

    public function test_el_archivo_de_una_derivacion_con_un_uuid_mal_formado_da_404(): void
    {
        $enlace = URL::temporarySignedRoute('derivaciones.archivo', now()->addDay(), ['documento' => 'no-es-un-uuid']);

        $this->get($enlace)->assertNotFound();
    }
}
