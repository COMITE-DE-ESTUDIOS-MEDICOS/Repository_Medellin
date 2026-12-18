<?php

namespace Tests\Feature\ComponentesLibres;

use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** DOC-37 (CLI-13): atender un caso de CCTV por el enlace con y sin nodos. */
class NodosCctvTest extends TestCase
{
    use RefreshDatabase;

    private Componente $componente;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->componente = Componente::factory()->create(['dependencia_id' => Dependencia::factory()->create()->id, 'slug' => 'vigilancia']);
        $this->token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->componente)->conToken($this->token)->create(['tipo' => 'seguridad_cctv']);
        CasoCctv::factory()->de($this->componente)->create(['numero' => 1, 'requerido_at' => now()->subMinutes(30)]);
    }

    private function persona(?Nodo $nodo = null): void
    {
        $persona = Colaborador::factory()->en($this->componente, $nodo)->create(['documento' => '1017000111']);
        Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHours(3)]);
    }

    private function nodo(array $datos = []): Nodo
    {
        return Nodo::factory()->create($datos + ['componente_id' => $this->componente->id]);
    }

    private function consultar()
    {
        return $this->postJson(route('cctv.caso', ['token' => $this->token]), ['cedula' => '1017000111', 'numero' => '1']);
    }

    private function atender(array $datos = [])
    {
        return $this->post(route('cctv.atender', ['token' => $this->token]), $datos + [
            'cedula' => '1017000111', 'numero' => '1', 'evidencia1' => $this->archivoJpg('uno.jpg'), 'derivacion_realizada' => 'si',
        ]);
    }

    public function test_doc37_ca18_cctv_sin_nodos_activos_no_manda_lista_no_pide_nodo_y_guarda_null(): void
    {
        $this->persona();
        $this->nodo(['activo' => false]); // un nodo inactivo no cuenta

        $this->consultar()->assertOk()->assertJsonMissingPath('nodos');
        $this->atender()->assertSessionHasNoErrors();

        $caso = CasoCctv::first();
        $this->assertSame(CasoCctv::ATENDIDO, $caso->estado);
        $this->assertNull($caso->nodo_id);
    }

    public function test_doc37_ca18_sin_nodos_un_nodo_armado_a_mano_no_se_guarda(): void
    {
        $this->persona();
        $inactivo = $this->nodo(['activo' => false]);
        $ajeno = Nodo::factory()->create(['componente_id' => Componente::factory()->sinModulos()->create(['dependencia_id' => $this->componente->dependencia_id])->id]);

        $this->atender(['nodo_id' => $inactivo->id])->assertSessionHasNoErrors();
        $this->assertNull(CasoCctv::first()->nodo_id);

        CasoCctv::factory()->de($this->componente)->create(['numero' => 2, 'requerido_at' => now()->subMinutes(30)]);
        $this->atender(['numero' => '2', 'nodo_id' => $ajeno->id])->assertSessionHasNoErrors();
        $this->assertNull(CasoCctv::where('numero', 2)->first()->nodo_id);
    }

    public function test_doc37_ca19_con_un_nodo_activo_sigue_la_lista_y_el_nodo_obligatorio(): void
    {
        // La persona tiene un nodo habitual inactivo: cuenta como sin nodo.
        $this->persona($this->nodo(['activo' => false]));
        $activo = $this->nodo(['nombre' => 'Nodo Norte']);
        $ajeno = Nodo::factory()->create(['componente_id' => Componente::factory()->sinModulos()->create(['dependencia_id' => $this->componente->dependencia_id])->id]);

        $this->assertSame([['id' => $activo->id, 'nombre' => 'Nodo Norte']], $this->consultar()->assertOk()->json('nodos'));

        $this->atender()->assertSessionHasErrors('nodo_id');
        $this->atender(['nodo_id' => $ajeno->id])->assertSessionHasErrors('nodo_id');
        $this->assertSame(CasoCctv::ABIERTO, CasoCctv::first()->estado);

        $this->atender(['nodo_id' => $activo->id])->assertSessionHasNoErrors();
        $this->assertSame($activo->id, CasoCctv::first()->nodo_id);
    }
}
