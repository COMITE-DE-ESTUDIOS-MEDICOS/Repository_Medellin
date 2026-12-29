<?php

namespace Tests\Feature\ComponentesLibres;

use App\Livewire\Turnos\Componentes;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Nodo;
use App\Models\User;
use App\Services\ContextoDependencia;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-37, CLI-07: los nodos son opcionales en el formulario y el aviso de los módulos que necesitan Turnos. */
class FormularioDeNodosYTurnosTest extends TestCase
{
    use RefreshDatabase;

    private const AVISO = 'Sin Turnos, las personas de campo no podrán atender desde su enlace: tienen que estar en turno.';

    private const NODO = ['nombre' => 'Nodo nuevo', 'activo' => true, 'lat' => null, 'lng' => null, 'radio_m' => null];

    private Dependencia $dependencia;

    private Componente $calle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->actingAs(User::factory()->superadmin()->create());
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($this->calle);
    }

    private function crear(): TestAction
    {
        return TestAction::make(CreateAction::class)->table();
    }

    private function quitar(string $fila): TestAction
    {
        return TestAction::make('delete')->schemaComponent('nodos')->arguments(['item' => $fila]);
    }

    /** @return list<string> las claves de las filas de nodos del formulario abierto */
    private function filas(Testable $pantalla): array
    {
        return array_keys($pantalla->get('mountedActions.0.data.nodos') ?? []);
    }

    public function test_doc37_ca02_el_formulario_abre_sin_nodos_y_se_crea_solo_con_el_nombre(): void
    {
        $pantalla = Livewire::test(Componentes::class)->mountAction($this->crear());
        $this->assertSame([], $this->filas($pantalla), 'No abre con una fila vacía que haya que llenar.');

        $pantalla->set('mountedActions.0.data.nombre', 'Prevención')
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $nuevo = Componente::withoutGlobalScopes()->where('nombre', 'Prevención')->sole();
        $this->assertSame(0, Nodo::withoutGlobalScopes()->where('componente_id', $nuevo->id)->count());
        $this->assertFalse($nuevo->usaNodos());
    }

    public function test_doc37_ca02_una_fila_nueva_se_puede_quitar_y_no_se_guarda(): void
    {
        $pantalla = Livewire::test(Componentes::class)->mountAction($this->crear())
            ->set('mountedActions.0.data.nombre', 'Prevención')
            ->set('mountedActions.0.data.nodos', ['a' => ['nombre' => 'Se queda'] + self::NODO, 'b' => ['nombre' => 'Se va'] + self::NODO]);

        $pantalla->callAction($this->quitar('b'));
        $this->assertSame(['a'], $this->filas($pantalla));

        $pantalla->callMountedAction()->assertHasNoFormErrors();

        $nuevo = Componente::withoutGlobalScopes()->where('nombre', 'Prevención')->sole();
        $this->assertSame(['Se queda'], Nodo::withoutGlobalScopes()->where('componente_id', $nuevo->id)->pluck('nombre')->all());
    }

    public function test_doc37_ca35_quitar_un_nodo_nuevo_pregunta_y_cancelar_no_cambia_nada(): void
    {
        $pantalla = Livewire::test(Componentes::class)->mountAction($this->crear())
            ->set('mountedActions.0.data.nodos', ['a' => self::NODO])
            ->mountAction($this->quitar('a'))
            ->assertMountedActionModalSee(['¿Estás seguro de quitar este nodo?', 'Sí, quitar', 'Cancelar']);
        $this->assertSame(['a'], $this->filas($pantalla), 'Preguntar no quita nada.');

        $pantalla->unmountAction();
        $this->assertSame(['a'], $this->filas($pantalla), 'Cancelar deja la fila y el formulario abierto.');
    }

    public function test_doc37_ca02_un_nodo_guardado_no_se_puede_quitar_ni_a_mano(): void
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => 'Nodo 1', 'orden' => 1]);
        $fila = "record-{$nodo->id}";

        $pantalla = Livewire::test(Componentes::class)
            ->mountAction(TestAction::make(EditAction::class)->table($this->calle))
            ->set('mountedActions.0.data.nodos.nuevo', self::NODO)
            ->assertActionHidden($this->quitar($fila))
            ->assertActionVisible($this->quitar('nuevo'));

        // La petición armada a mano, sin pasar por el botón: la pregunta ni se abre.
        $aMano = fn (string $item) => $pantalla->call('mountAction', 'delete', ['item' => $item], ['schemaComponent' => 'mountedActionSchema0.nodos']);
        $aMano($fila);
        $this->assertCount(1, $pantalla->get('mountedActions'), 'Sigue abierto solo «Reglas y nodos».');
        $this->assertSame([$fila, 'nuevo'], $this->filas($pantalla));

        // Control: la misma petición con la fila nueva sí la abre.
        $aMano('nuevo');
        $this->assertCount(2, $pantalla->get('mountedActions'));
        $pantalla->call('callMountedAction');
        $this->assertSame([$fila], $this->filas($pantalla));

        $pantalla->callMountedAction()->assertHasNoFormErrors();
        $this->assertDatabaseHas('nodos', ['id' => $nodo->id, 'nombre' => 'Nodo 1']);
    }

    public function test_doc37_ca04_derivaciones_supervision_o_cctv_sin_turnos_avisa_y_deja_guardar(): void
    {
        foreach (['derivaciones', 'supervisiones', 'seguridad_cctv'] as $i => $modulo) {
            Livewire::test(Componentes::class)->mountAction($this->crear())
                ->assertMountedActionModalDontSee(self::AVISO)
                ->set('mountedActions.0.data.modulos', [$modulo])
                ->assertMountedActionModalSee(self::AVISO)
                ->set('mountedActions.0.data.nombre', "Equipo {$i}")
                ->callMountedAction()
                ->assertHasNoFormErrors();

            $this->assertSame([$modulo], Componente::withoutGlobalScopes()->where('nombre', "Equipo {$i}")->sole()->modulos);
        }
    }

    public function test_doc37_ca04_con_turnos_o_sin_esos_modulos_no_avisa(): void
    {
        Livewire::test(Componentes::class)->mountAction($this->crear())
            ->set('mountedActions.0.data.modulos', ['derivaciones', 'turnos'])
            ->assertMountedActionModalDontSee(self::AVISO)
            ->set('mountedActions.0.data.modulos', ['usuarios_hc'])
            ->assertMountedActionModalDontSee(self::AVISO);
    }

    public function test_doc37_ca04_tambien_avisa_en_nombre_y_modulos(): void
    {
        $otro = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);

        Livewire::test(Componentes::class)
            ->mountAction(TestAction::make('nombreModulos')->table($otro))
            ->set('mountedActions.0.data.modulos', ['supervisiones'])
            ->assertMountedActionModalSee(self::AVISO)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(['supervisiones'], $otro->fresh()->modulos);
    }
}
