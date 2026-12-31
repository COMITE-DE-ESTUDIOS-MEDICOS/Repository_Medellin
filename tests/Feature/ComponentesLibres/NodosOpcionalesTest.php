<?php

namespace Tests\Feature\ComponentesLibres;

use App\Enums\RolDependencia;
use App\Livewire\Turnos\Componentes;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Nodo;
use App\Models\User;
use App\Services\ContextoDependencia;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-37, base de CA-18 y CA-19: ¿el componente usa nodos? y los nodos no se borran. */
class NodosOpcionalesTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
    }

    private function componente(): Componente
    {
        return Componente::factory()->create(['dependencia_id' => $this->dependencia->id]);
    }

    public function test_doc37_ca18_usa_nodos_solo_con_un_nodo_activo_propio(): void
    {
        $sin = $this->componente();
        $this->assertFalse($sin->usaNodos());

        // Uno inactivo no cuenta; uno de otro componente tampoco.
        Nodo::factory()->create(['componente_id' => $sin->id, 'activo' => false]);
        Nodo::factory()->create(['componente_id' => $this->componente()->id, 'activo' => true]);
        $this->assertFalse($sin->fresh()->usaNodos());

        Nodo::factory()->create(['componente_id' => $sin->id, 'activo' => true]);
        $this->assertTrue($sin->fresh()->usaNodos());
    }

    /** Vía pública y consola: sin contexto, y con un usuario parado en otro componente. */
    public function test_doc37_ca18_usa_nodos_no_depende_del_componente_donde_se_esta_parado(): void
    {
        $con = $this->componente();
        $sin = $this->componente();
        Nodo::factory()->create(['componente_id' => $con->id, 'activo' => true]);
        $contexto = app(ContextoDependencia::class);

        // Sin contexto establecido (vía pública, consola).
        $this->assertFalse($contexto->filtraComponente());
        $this->assertTrue($con->usaNodos());
        $this->assertFalse($sin->usaNodos());

        // Parado en `sin`, el scope de Nodo no deja ver los de `con`; la pregunta no cambia.
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($sin);
        $this->assertTrue($con->usaNodos());
        $this->assertFalse($sin->usaNodos());

        // Establecido sin componente (CA-15): el scope no deja ver nada, y aun así responde bien.
        $contexto->establecerComponente(null);
        $this->assertTrue($con->usaNodos());
    }

    public function test_doc37_ca18_un_nodo_no_se_borra(): void
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->componente()->id]);

        $this->assertFalse($nodo->delete());
        $this->assertDatabaseHas('nodos', ['id' => $nodo->id]);
    }

    /** Petición armada a mano que omite un nodo: el Repeater lo borraría; no debe. */
    public function test_doc37_ca18_una_peticion_que_omite_un_nodo_no_lo_borra(): void
    {
        $calle = $this->componente();
        $uno = Nodo::factory()->create(['componente_id' => $calle->id, 'nombre' => 'Nodo 1', 'orden' => 1]);
        $dos = Nodo::factory()->create(['componente_id' => $calle->id, 'nombre' => 'Nodo 2', 'orden' => 2]);
        $admin = User::factory()->create();
        $admin->dependencias()->attach($this->dependencia->id, ['rol' => RolDependencia::Administracion->value]);
        $this->actingAs($admin);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($calle);

        $datos = ['nombre' => 'Nodo 1', 'activo' => true, 'lat' => null, 'lng' => null, 'radio_m' => null];

        Livewire::test(Componentes::class)->mountAction(TestAction::make(EditAction::class)->table($calle))
            ->set('mountedActions.0.data.nodos', ['record-'.$uno->id => $datos])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertHasNoErrors(); // la persona ve un guardado normal, sin error 500 ni mensaje

        $this->assertDatabaseHas('nodos', ['id' => $dos->id, 'nombre' => 'Nodo 2']);
        $this->assertSame(2, $calle->nodos()->count());
    }
}
