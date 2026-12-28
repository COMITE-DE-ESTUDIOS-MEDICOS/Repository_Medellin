<?php

namespace Tests\Feature\ComponentesLibres;

use App\Enums\RolDependencia;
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
use Livewire\Livewire;
use Tests\TestCase;

/** QA de CLI-06 (DOC-37): datos raros y peticiones armadas a mano en «Componentes y nodos». */
class QaCli06Test extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $otro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->otro = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
    }

    private function parado(User $usuario, Componente $componente): void
    {
        $this->actingAs($usuario);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($componente);
    }

    /** Petición armada a mano: montar la acción y mandar datos sin que la pantalla los muestre. */
    private function montar($prueba, string $accion, Componente $componente, array $datos = []): void
    {
        $prueba->call('mountAction', $accion, [], ['table' => true, 'recordKey' => (string) $componente->id]);
        foreach ($datos as $campo => $valor) {
            $prueba->set("mountedActions.0.data.{$campo}", $valor);
        }
        $prueba->call('callMountedAction');
    }

    /** Una clave que no existe en Componente::MODULOS se rechaza. */
    public function test_qa_modulos_con_clave_inexistente_no_se_guardan(): void
    {
        $this->parado(User::factory()->superadmin()->create(), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->otro), ['nombre' => 'Básica', 'modulos' => ['inventada']])
            ->assertHasFormErrors(['modulos']);
        $this->assertSame([], $this->otro->fresh()->modulos);
    }

    /** ['turnos', 'turnos'] se guarda una sola vez. */
    public function test_qa_modulos_repetidos_se_guardan_una_vez(): void
    {
        $this->parado(User::factory()->superadmin()->create(), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->otro), ['nombre' => 'Básica', 'modulos' => ['turnos', 'turnos']])
            ->assertHasNoFormErrors();
        $this->assertSame(['turnos'], $this->otro->fresh()->modulos);
    }

    /** Control: un valor que no es arreglo da error de formulario, no 500. */
    public function test_qa_modulos_que_no_es_arreglo_no_tumba_la_pantalla(): void
    {
        $this->parado(User::factory()->superadmin()->create(), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->otro), ['nombre' => 'Básica', 'modulos' => 'turnos'])
            ->assertHasFormErrors(['modulos']);
    }

    /** Control: dependencia_id a mano en «Nuevo componente» no crea nada en otra dependencia. */
    public function test_qa_coordinacion_no_crea_componente_en_otra_dependencia_con_dependencia_id_a_mano(): void
    {
        $ajena = Dependencia::factory()->create();
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Ajena', 'dependencia_id' => $ajena->id, 'nodos' => []]);

        $this->assertFalse(Componente::withoutGlobalScopes()->where('dependencia_id', $ajena->id)->exists());
    }

    /** Control: activo = false a mano en «Nuevo componente» no crea un componente inactivo. */
    public function test_qa_coordinacion_no_crea_componente_inactivo_con_activo_a_mano(): void
    {
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Nuevo', 'activo' => false, 'nodos' => []]);

        $nuevo = Componente::withoutGlobalScopes()->where('slug', 'nuevo')->first();
        $this->assertNotNull($nuevo);
        $this->assertTrue($nuevo->activo);
    }

    /** Un nombre sin letras ni números («¿?!») daría un slug vacío: se rechaza. */
    public function test_qa_nombre_sin_letras_no_da_slug_vacio(): void
    {
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => '¿?!', 'nodos' => []])
            ->assertHasFormErrors(['nombre']);
        $this->assertFalse(Componente::withoutGlobalScopes()->where('slug', '')->exists());
    }

    /** Control: desactivar el componente donde está parado no rompe la pantalla. */
    public function test_qa_superadmin_desactiva_el_componente_donde_esta_parado_y_la_pantalla_sigue_abriendo(): void
    {
        $super = User::factory()->superadmin()->create();
        $this->parado($super, $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('desactivar')->table($this->calle));

        $this->assertFalse($this->calle->fresh()->activo);
        $this->actingAs($super)->get(route('admin.turnos.componentes.index'))->assertOk();
    }

    /** Control: Administración, con peticiones a mano, no cambia nombre, módulos ni estado. */
    public function test_qa_administracion_no_puede_administrar_a_mano(): void
    {
        $admin = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia, $this->calle);
        $this->parado($admin, $this->calle);
        $prueba = Livewire::test(Componentes::class);

        $this->montar($prueba, 'nombreModulos', $this->otro, ['nombre' => 'Hackeado', 'modulos' => ['turnos']]);
        $this->montar($prueba, 'desactivar', $this->otro);

        $this->assertSame(['Básica', true, []], [$this->otro->fresh()->nombre, $this->otro->fresh()->activo, $this->otro->fresh()->modulos]);
    }

    /** Control: Edición y Lectura, con peticiones a mano, no cambian nada. */
    public function test_qa_edicion_y_lectura_no_cambian_nada_a_mano(): void
    {
        foreach ([RolDependencia::Edicion, RolDependencia::Lectura] as $rol) {
            $this->parado($this->usuarioCon($rol, $this->dependencia, $this->calle), $this->calle);
            $prueba = Livewire::test(Componentes::class);

            $this->montar($prueba, 'nombreModulos', $this->otro, ['nombre' => 'Hackeado', 'modulos' => ['turnos']]);
            $this->montar($prueba, 'desactivar', $this->otro);
            $this->montar($prueba, 'activar', $this->otro);
            $this->montar($prueba, 'desactivar', $this->calle);

            $this->assertSame(['Básica', true, []], [$this->otro->fresh()->nombre, $this->otro->fresh()->activo, $this->otro->fresh()->modulos], $rol->value);
            $this->assertSame(['Calle', true], [$this->calle->fresh()->nombre, $this->calle->fresh()->activo], $rol->value);
        }
    }

    /** Control: un nodo de otro componente no se modifica con «Reglas y nodos» de Coordinación. */
    public function test_qa_reglas_y_nodos_de_coordinacion_no_tocan_nodo_de_otro_componente(): void
    {
        $ajeno = Nodo::factory()->create(['componente_id' => $this->otro->id, 'nombre' => 'Nodo ajeno']);
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        $prueba = Livewire::test(Componentes::class)
            ->mountAction(TestAction::make(EditAction::class)->table($this->calle));
        // Clave del nodo ajeno a mano (Filament solo actualiza los nodos de la relación del componente).
        $prueba->set("mountedActions.0.data.nodos.{$ajeno->id}", ['nombre' => 'Robado', 'activo' => false]);
        $prueba->call('callMountedAction');

        $this->assertSame(['Nodo ajeno', true], [$ajeno->fresh()->nombre, (bool) $ajeno->fresh()->activo]);
    }

    /** Control de la prueba anterior: el mismo montaje sí cambia un nodo propio. */
    public function test_qa_control_reglas_y_nodos_cambia_nodo_propio(): void
    {
        $propio = Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => 'Nodo propio']);
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        $prueba = Livewire::test(Componentes::class)
            ->mountAction(TestAction::make(EditAction::class)->table($this->calle));
        $clave = array_key_first($prueba->get('mountedActions.0.data.nodos'));
        $prueba->set("mountedActions.0.data.nodos.{$clave}.nombre", 'Nodo cambiado');
        $prueba->call('callMountedAction');

        $this->assertSame('Nodo cambiado', $propio->fresh()->nombre);
    }

    /** Control: superadministrador en «Reglas y nodos» conserva nombre, módulos y estado. */
    public function test_qa_superadmin_reglas_y_nodos_conserva_nombre_modulos_y_activo(): void
    {
        $this->calle->forceFill(['modulos' => ['turnos', 'documentos']])->save();
        $this->parado(User::factory()->superadmin()->create(), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(EditAction::class)->table($this->calle), ['config' => ['tolerancia_min' => 25]])
            ->assertHasNoFormErrors();

        $calle = $this->calle->fresh();
        $this->assertSame(['Calle', 'calle', true, 25], [$calle->nombre, $calle->slug, $calle->activo, $calle->regla('tolerancia_min')]);
        $this->assertSame(['turnos', 'documentos'], $calle->modulos);
    }
}
