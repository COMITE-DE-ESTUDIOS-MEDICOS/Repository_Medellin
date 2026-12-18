<?php

namespace Tests\Feature\ComponentesLibres;

use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** DOC-37 (CLI-11): las derivaciones piden nodo solo si el componente tiene un nodo activo. */
class NodosDerivacionesTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->dependencia = Dependencia::factory()->create();
        $this->superadmin = User::factory()->superadmin()->create();
    }

    /** @return array{0: Componente, 1: string, 2: Colaborador} */
    private function componente(bool $conNodo, string $documento = '1017000111'): array
    {
        // Solo el primero lleva Documentos: con dos, el componente de las evidencias no se podría saber (DOC-37, CLI-19).
        $componente = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'modulos' => $documento === '1017000111' ? array_keys(Componente::MODULOS) : ['derivaciones', 'turnos']]);
        $conNodo && Nodo::factory()->create(['componente_id' => $componente->id, 'activo' => true]);
        $persona = Colaborador::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $componente->id, 'documento' => $documento, 'nodo_id' => null,
        ]);
        Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHours(3)]);
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($componente)->conToken($token)->create(['tipo' => 'derivacion']);

        return [$componente, $token, $persona];
    }

    private function caso(Componente $componente, array $datos = []): Derivacion
    {
        return Derivacion::withoutGlobalScopes()->create($datos + [
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $componente->id,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Ciudadano en riesgo.', 'ubicacion' => 'Parque',
            'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00',
            'estado' => Derivacion::PENDIENTE, 'creado_por' => $this->superadmin->id,
        ] + ['numero' => (int) Derivacion::withoutGlobalScopes()->max('numero') + 1]);
    }

    private function atender(string $token, array $datos = [])
    {
        return $this->post(route('derivacion.atender', ['token' => $token]), $datos + [
            'cedula' => '1017000111', 'numero' => (string) Derivacion::withoutGlobalScopes()->max('numero'),
            'gestion_realizada' => 'Se habló con el ciudadano y se trasladó al hogar.', 'cumplio_requerimiento' => '1',
            'evidencia1' => $this->archivoJpg('1.jpg'), 'evidencia2' => $this->archivoJpg('2.jpg'), 'evidencia3' => $this->archivoJpg('3.jpg'),
        ]);
    }

    private function comoSuperadmin()
    {
        return $this->actingAs($this->superadmin)->withSession(['dependencia_id' => $this->dependencia->id]);
    }

    public function test_doc37_ca18_derivacion_sin_nodos_no_piden_nodo_y_guardan_null(): void
    {
        [$sin, $token, $persona] = $this->componente(false);
        $otroNodo = Nodo::factory()->create(['componente_id' => $this->componente(true, '999')[0]->id]);

        // Vía pública: no pide el campo y guarda null, aunque la petición traiga uno ajeno armado a mano.
        $caso = $this->caso($sin);
        $this->get(route('derivacion.enlace', ['token' => $token]))->assertOk()->assertDontSee('Nodo que atiende');
        $this->atender($token, ['nodo_id' => $otroNodo->id])->assertSessionHasNoErrors();
        $caso->refresh();
        $this->assertTrue($caso->estado === Derivacion::SOLUCIONADA);
        $this->assertNull($caso->nodo_id);

        // Contingencia.
        $caso = $this->caso($sin);
        $cierre = ['colaborador_id' => $persona->id, 'atendida_at' => now()->format('Y-m-d').'T10:40', 'cumplio_requerimiento' => '1',
            'motivo' => 'Sin batería', 'gestion_realizada' => 'Se trasladó al hogar de paso.'];
        $this->comoSuperadmin()->get(route('admin.turnos.derivaciones.show', $caso))->assertOk()->assertDontSee('Nodo que atiende *');
        $this->comoSuperadmin()->patch(route('admin.turnos.derivaciones.contingencia', $caso), $cierre + ['nodo_id' => $otroNodo->id])->assertSessionHasNoErrors();
        $this->assertSame([Derivacion::SOLUCIONADA, null], [$caso->fresh()->estado, $caso->fresh()->nodo_id]);

        // Edición de un requerimiento: no muestra el campo, no pide nodo y no guarda uno ajeno.
        $req = $this->caso($sin, ['numero' => null, 'remitente' => null]);
        $this->comoSuperadmin()->get(route('admin.turnos.derivaciones.edit', $req))->assertOk()->assertDontSee('Nodo que atiende');
        $this->comoSuperadmin()->put(route('admin.turnos.derivaciones.update', $req), [
            'entidad' => 'Personería', 'descripcion' => 'Corregido', 'ubicacion' => 'Castilla', 'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00', 'nodo_id' => $otroNodo->id,
        ])->assertSessionHasNoErrors();
        $this->assertNull($req->fresh()->nodo_id);
    }

    public function test_doc37_ca19_derivacion_con_nodos_activos_el_nodo_sigue_siendo_obligatorio(): void
    {
        [$con, $token, $persona] = $this->componente(true);
        $nodo = $con->nodos()->first();
        $inactivo = Nodo::factory()->create(['componente_id' => $con->id, 'activo' => false]);
        $ajeno = Nodo::factory()->create(['componente_id' => $this->componente(true, '999')[0]->id]);

        $caso = $this->caso($con);
        $this->get(route('derivacion.enlace', ['token' => $token]))->assertOk()->assertSee('Nodo que atiende');
        foreach (['', $inactivo->id, $ajeno->id] as $malo) {
            $this->atender($token, ['nodo_id' => $malo])->assertSessionHasErrors('nodo_id');
        }
        $this->assertTrue($caso->fresh()->estaPendiente());
        $this->atender($token, ['nodo_id' => $nodo->id])->assertSessionHasNoErrors();
        $this->assertSame($nodo->id, $caso->fresh()->nodo_id);

        $caso = $this->caso($con);
        $cierre = ['colaborador_id' => $persona->id, 'atendida_at' => now()->format('Y-m-d').'T10:40', 'cumplio_requerimiento' => '1',
            'motivo' => 'Sin batería', 'gestion_realizada' => 'Se trasladó al hogar de paso.'];
        $this->comoSuperadmin()->get(route('admin.turnos.derivaciones.show', $caso))->assertOk()->assertSee('Nodo que atiende *');
        $this->comoSuperadmin()->patch(route('admin.turnos.derivaciones.contingencia', $caso), $cierre)->assertSessionHasErrors('nodo_id');
        $this->comoSuperadmin()->patch(route('admin.turnos.derivaciones.contingencia', $caso), $cierre + ['nodo_id' => $nodo->id])->assertSessionHasNoErrors();

        $req = $this->caso($con, ['numero' => null, 'remitente' => null, 'nodo_id' => $nodo->id]);
        $datos = ['entidad' => 'Personería', 'descripcion' => 'Corregido', 'ubicacion' => 'Castilla', 'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00'];
        $this->comoSuperadmin()->get(route('admin.turnos.derivaciones.edit', $req))->assertOk()->assertSee('Nodo que atiende *');
        $this->comoSuperadmin()->put(route('admin.turnos.derivaciones.update', $req), $datos)->assertSessionHasErrors('nodo_id');
        $this->comoSuperadmin()->put(route('admin.turnos.derivaciones.update', $req), $datos + ['nodo_id' => $nodo->id])->assertSessionHasNoErrors();
    }
}
