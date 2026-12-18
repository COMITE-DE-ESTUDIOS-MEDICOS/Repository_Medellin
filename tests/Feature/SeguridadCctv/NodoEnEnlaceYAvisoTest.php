<?php

namespace Tests\Feature\SeguridadCctv;

use App\Enums\RolDependencia;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\User;
use App\Notifications\CasoCctvAtendido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** DOC-33 v1.3 (CCTV-16): nodo obligatorio en el enlace y aviso por la campana. */
class NodoEnEnlaceYAvisoTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($this->token)->create(['tipo' => 'seguridad_cctv']);
    }

    private function persona(?Nodo $nodo = null): Colaborador
    {
        $persona = Colaborador::factory()->en($this->calle, $nodo)->create(['documento' => '1017000111', 'nombre' => 'José Amaya Pérez']);
        Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHours(3)]);

        return $persona;
    }

    private function nodo(array $datos = [], ?Componente $componente = null): Nodo
    {
        return Nodo::factory()->create($datos + ['componente_id' => ($componente ?? $this->calle)->id]);
    }

    private function caso(array $datos = []): CasoCctv
    {
        return CasoCctv::factory()->de($this->calle)->create($datos + ['numero' => 1, 'requerido_at' => now()->subMinutes(30)]);
    }

    private function atender(array $datos = [])
    {
        return $this->post(route('cctv.atender', ['token' => $this->token]), $datos + [
            'cedula' => '1017000111', 'numero' => '1', 'evidencia1' => $this->archivoJpg('uno.jpg'), 'derivacion_realizada' => 'si',
        ]);
    }

    private function usuario(RolDependencia $rol, ?Componente $componente = null, bool $casilla = false): User
    {
        $usuario = $this->usuarioCon($rol, $this->dependencia, $componente ?? $this->calle);
        $usuario->dependencias()->updateExistingPivot($this->dependencia->id, ['responsable_cctv' => $casilla]);

        return $usuario;
    }

    public function test_ca31_sin_nodo_en_caso_ni_persona_se_ofrece_la_lista_y_se_exige_y_guarda(): void
    {
        $this->persona();
        $this->caso();
        $activo = $this->nodo(['nombre' => 'Nodo Norte']);
        $this->nodo(['nombre' => 'Nodo Viejo', 'activo' => false]);
        $this->nodo(['nombre' => 'Nodo Ajeno'], Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id]));

        $respuesta = $this->postJson(route('cctv.caso', ['token' => $this->token]), ['cedula' => '1017000111', 'numero' => '1'])->assertOk();
        $this->assertSame([['id' => $activo->id, 'nombre' => 'Nodo Norte']], $respuesta->json('nodos'));

        $this->atender()->assertSessionHasErrors('nodo_id');
        $this->assertSame(CasoCctv::ABIERTO, CasoCctv::first()->estado);

        $this->atender(['nodo_id' => $activo->id])->assertSessionHasNoErrors();
        $caso = CasoCctv::first();
        $this->assertSame(CasoCctv::ATENDIDO, $caso->estado);
        $this->assertSame($activo->id, $caso->nodo_id);
    }

    public function test_ca31_un_nodo_inactivo_o_de_otro_componente_se_rechaza(): void
    {
        $this->persona();
        $this->caso();
        $this->nodo(); // con un nodo activo el nodo es obligatorio (CA-19)
        $inactivo = $this->nodo(['activo' => false]);
        $ajeno = $this->nodo([], Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id]));

        foreach ([$inactivo->id, $ajeno->id, 99999, 'x'] as $id) {
            $this->atender(['nodo_id' => $id])->assertSessionHasErrors('nodo_id');
        }

        $this->assertSame(CasoCctv::ABIERTO, CasoCctv::first()->estado);
    }

    public function test_ca31_con_nodo_en_el_caso_o_en_la_persona_no_se_pregunta_y_se_ignora_el_enviado(): void
    {
        $delCaso = $this->nodo();
        $delaPersona = $this->nodo();
        $otro = $this->nodo();
        $this->persona($delaPersona);
        $this->caso(['nodo_id' => $delCaso->id]);

        $this->postJson(route('cctv.caso', ['token' => $this->token]), ['cedula' => '1017000111', 'numero' => '1'])
            ->assertOk()->assertJsonMissingPath('nodos');
        $this->atender(['nodo_id' => $otro->id])->assertSessionHasNoErrors();
        $this->assertSame($delCaso->id, CasoCctv::first()->nodo_id);

        $this->caso(['numero' => 2, 'nodo_id' => null]);
        $this->postJson(route('cctv.caso', ['token' => $this->token]), ['cedula' => '1017000111', 'numero' => '2'])
            ->assertOk()->assertJsonMissingPath('nodos');
        $this->atender(['numero' => '2', 'nodo_id' => $otro->id])->assertSessionHasNoErrors();
        $this->assertSame($delaPersona->id, CasoCctv::where('numero', 2)->first()->nodo_id);
    }

    public function test_ca32_el_aviso_llega_a_responsable_coordinacion_y_lider_del_componente(): void
    {
        Notification::fake();
        $this->persona($this->nodo());
        $caso = $this->caso();
        $otroComponente = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id]);

        $responsable = $this->usuario(RolDependencia::Edicion, casilla: true);
        $coordinacion = $this->usuario(RolDependencia::Coordinacion);
        $lider = $this->usuario(RolDependencia::Administracion);
        $sinCasilla = $this->usuario(RolDependencia::Edicion);
        $deOtro = $this->usuario(RolDependencia::Coordinacion, $otroComponente);
        $responsableOtro = $this->usuario(RolDependencia::Edicion, $otroComponente, casilla: true);

        $this->atender()->assertSessionHasNoErrors();

        Notification::assertSentTo([$responsable, $coordinacion, $lider], CasoCctvAtendido::class);
        Notification::assertNotSentTo([$sinCasilla, $deOtro, $responsableOtro], CasoCctvAtendido::class);

        $dato = (new CasoCctvAtendido($caso->fresh()))->toArray($responsable);
        $this->assertSame('Caso CCTV n.º 1 atendido por José Amaya Pérez', $dato['mensaje']);
        $this->assertSame(route('admin.turnos.cctv.show', $caso, false), $dato['url']);
    }

    public function test_ca32_no_se_envia_si_la_atencion_se_rechaza(): void
    {
        Notification::fake();
        $this->persona();
        $this->caso();
        $this->nodo(); // con nodos activos el nodo es obligatorio (CA-19)
        $this->usuario(RolDependencia::Coordinacion);

        $this->atender()->assertSessionHasErrors('nodo_id');

        Notification::assertNothingSent();
    }

    public function test_ca32_la_pestana_seguridad_cctv_filtra(): void
    {
        $this->persona($this->nodo());
        $this->caso();
        $coordinacion = $this->usuario(RolDependencia::Coordinacion);
        $this->atender()->assertSessionHasNoErrors();

        $this->assertSame(1, $coordinacion->notifications()->where('type', CasoCctvAtendido::class)->count());

        $this->actingAs($coordinacion)->withSession(['dependencia_id' => $this->dependencia->id])
            ->get(route('notificaciones.index', ['tipo' => 'seguridad_cctv']))
            ->assertOk()->assertSee('Caso CCTV n.º 1 atendido por José Amaya Pérez');
        $this->actingAs($coordinacion)->withSession(['dependencia_id' => $this->dependencia->id])
            ->get(route('notificaciones.index', ['tipo' => 'turnos']))
            ->assertOk()->assertDontSee('atendido por José Amaya Pérez');
    }
}
