<?php

namespace Tests\Feature\ComponentesLibres;

use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\Supervision;
use App\Models\TipoTurno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** DOC-37, CLI-12: la supervisión pública pide nodo solo si el componente del enlace usa nodos. */
class NodosSupervisionTest extends TestCase
{
    use RefreshDatabase;

    private Componente $componente;

    private PuntoCritico $punto;

    private TipoTurno $turno;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->componente = Componente::factory()->create([
            'dependencia_id' => Dependencia::factory()->create()->id,
            'config' => ['cargos' => ['Educador', 'Apoyo al control territorial'], 'cargos_supervision' => ['Apoyo al control territorial']],
        ]);
        $this->punto = PuntoCritico::create(['componente_id' => $this->componente->id, 'nombre' => 'Parque', 'activo' => true]);
        $this->turno = TipoTurno::create(['componente_id' => $this->componente->id, 'codigo' => 'N1', 'nombre' => 'Mañana', 'es_turno' => true, 'hora_inicio' => '05:00', 'hora_fin' => '12:30', 'horas_nomina' => 7, 'activo' => true]);

        foreach ([['1001', 'Apoyo al control territorial'], ['2001', 'Educador']] as [$cc, $cargo]) {
            $p = Colaborador::factory()->en($this->componente)->create(['documento' => $cc, 'cargo' => $cargo, 'nodo_id' => null]);
            Marcacion::factory()->de($p)->create(['marcada_at' => now()->subHours(2)]);
        }

        $this->token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->componente)->conToken($this->token)->create(['tipo' => 'supervision']);
    }

    private function registrar(array $cambios = [])
    {
        return $this->post(route('supervision.registrar', ['token' => $this->token]), $cambios + [
            'cedula' => '1001',
            'punto_critico_id' => $this->punto->id,
            'fecha_visita' => now()->toDateString(),
            'hora_visita' => '10:15',
            'dinamizador1' => '2001',
            'tipo_turno_id' => $this->turno->id,
            'descripcion_punto' => 'Punto con 12 personas.',
            ...array_fill_keys(array_keys(Supervision::CRITERIOS), 5),
            'calificacion_global' => 4,
            'incidencia' => 'leve',
            'casos_escalados' => 'no',
            'recomendaciones' => 'Reforzar la ruta.',
            'evidencia1' => $this->archivoJpg('uno.jpg'),
        ]);
    }

    public function test_doc37_ca18_supervision_sin_nodos_no_pide_nodo(): void
    {
        $this->assertFalse($this->componente->usaNodos());

        $this->get(route('supervision.enlace', ['token' => $this->token]))->assertOk()->assertDontSee('name="nodo_id"', false);

        $this->registrar()->assertSessionHasNoErrors()->assertSessionHas('supervision.registrada');
        $this->assertNull(Supervision::withoutGlobalScopes()->sole()->nodo_id);
    }

    public function test_doc37_ca19_con_nodos_activos_el_nodo_sigue_siendo_obligatorio(): void
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->componente->id]);
        $inactivo = Nodo::factory()->create(['componente_id' => $this->componente->id, 'activo' => false]);
        $ajeno = Nodo::factory()->create(['componente_id' => Componente::factory()->create()->id]);

        $this->get(route('supervision.enlace', ['token' => $this->token]))->assertOk()->assertSee('name="nodo_id"', false);

        $this->registrar()->assertSessionHasErrors('nodo_id');
        $this->registrar(['nodo_id' => $ajeno->id])->assertSessionHasErrors('nodo_id');
        $this->assertSame(0, Supervision::withoutGlobalScopes()->count());

        // Como hoy: un nodo inactivo del componente se acepta.
        $this->registrar(['nodo_id' => $inactivo->id])->assertSessionHasNoErrors();
        $this->assertSame($inactivo->id, Supervision::withoutGlobalScopes()->sole()->nodo_id);
        $this->assertNotNull($nodo);
    }
}
