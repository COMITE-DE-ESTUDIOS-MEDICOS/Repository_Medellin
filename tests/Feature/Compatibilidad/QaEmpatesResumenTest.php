<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QA, DOC-39 CA-37: la hoja «Resumen mensual» del Excel de marcaciones ordena por nombre. Dos personas
 * con el mismo nombre deben salir siempre igual (por `id`), no como la base entregue las filas.
 */
class QaEmpatesResumenTest extends TestCase
{
    use RefreshDatabase;

    public function test_ca37_el_resumen_mensual_desempata_dos_personas_con_el_mismo_nombre(): void
    {
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'slug' => 'calle']);
        $this->actingAs($this->usuarioCon(RolDependencia::Coordinacion, $dependencia, $calle));

        // El id menor lleva la cédula mayor: sin pedir el orden, la base las entrega como diga el
        // índice que use (aquí, por cédula), no por `id`.
        foreach ([901 => '1000002', 902 => '1000001'] as $id => $documento) {
            Colaborador::factory()->en($calle)->create(['id' => $id, 'nombre' => 'Repetido Igual', 'documento' => (string) $documento]);
        }

        $filas = $this->hojaXlsx($this->get(route('admin.turnos.marcaciones.exportar'))->assertOk(), 'Resumen mensual');
        $cedulas = collect($filas)->flatMap(fn (array $fila) => array_values($fila))
            ->filter(fn ($celda) => in_array((string) $celda, ['1000001', '1000002'], true))
            ->map(fn ($celda) => (string) $celda)->values()->all();

        $this->assertSame(['1000002', '1000001'], $cedulas);
    }
}
