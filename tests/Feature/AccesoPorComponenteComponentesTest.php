<?php

namespace Tests\Feature;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Livewire\Turnos\Componentes;
use App\Models\Auditoria;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Nodo;
use App\Models\User;
use App\Services\ContextoDependencia;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DOC-25, ACC-09: «Componentes y nodos». Crear un componente y cambiar sus
 * módulos es solo del superadministrador (CA-10); Documentos en un solo
 * componente (CA-11, RN-51); el nombre no se repite en toda la dependencia.
 */
class AccesoPorComponenteComponentesTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $basica;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
    }

    /** Livewire::test no pasa por los middlewares: dependencia y componente a mano. */
    private function como(User $usuario, Componente $componente): void
    {
        $this->actingAs($usuario);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($componente);
    }

    private function modulos(Componente $componente): array
    {
        return Componente::withoutGlobalScopes()->findOrFail($componente->id)->modulos ?? [];
    }

    public function test_doc25_ca10_administracion_y_coordinacion_crean_componentes_y_edicion_y_lectura_no(): void
    {
        $administracion = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
        $super = User::factory()->superadmin()->create();

        foreach ([$administracion, $coordinacion] as $usuario) {
            $this->como($usuario, $this->calle);
            $this->assertTrue($usuario->can('create', Componente::class));
            Livewire::test(Componentes::class)->assertActionVisible(TestAction::make(CreateAction::class)->table());
        }

        foreach ([RolDependencia::Edicion, RolDependencia::Lectura] as $rol) {
            $this->como($this->usuarioCon($rol, $this->dependencia, $this->calle), $this->calle);
            $this->assertFalse(auth()->user()->can('create', Componente::class));
        }

        $this->como($super, $this->calle);
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Estabilización', 'modulos' => ['turnos'], 'nodos' => []])
            ->assertHasNoFormErrors();

        $nuevo = Componente::withoutGlobalScopes()->where('slug', 'estabilizacion')->sole();
        $this->assertSame(['turnos'], $nuevo->modulos);
        $this->assertTrue(Auditoria::where('accion', AccionAuditoria::ComponenteGuardado)->where('auditable_id', $nuevo->id)->exists());
    }

    /** Parado en Calle, el nodo del componente nuevo daba 403 y el componente quedaba creado a medias. */
    public function test_doc25_ca10_el_componente_nuevo_se_crea_con_sus_nodos_parado_en_otro(): void
    {
        $this->como(User::factory()->superadmin()->create(), $this->calle);

        $tabla = Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Intervención', 'modulos' => ['derivaciones'], 'nodos' => [['nombre' => 'Nodo 1', 'activo' => true]]])
            ->assertOk()
            ->assertHasNoFormErrors();

        $nuevo = Componente::withoutGlobalScopes()->where('slug', 'intervencion')->sole();
        $this->assertSame(['Nodo 1'], Nodo::withoutGlobalScopes()->where('componente_id', $nuevo->id)->pluck('nombre')->all());
        $this->assertTrue(Auditoria::where('accion', AccionAuditoria::ComponenteGuardado)->where('auditable_id', $nuevo->id)->exists());

        // Sigue parado en Calle.
        $this->assertSame($this->calle->id, app(ContextoDependencia::class)->componenteId());
        // DOC-37 (CA-32): la lista trae todos los componentes; el nuevo también se ve.
        $tabla->assertCanSeeTableRecords([$this->calle, $nuevo]);
    }

    /** Si los nodos no se pueden guardar, el nombre queda libre para volver a intentarlo. */
    public function test_doc25_ca10_si_falla_un_nodo_no_queda_el_componente_a_medias(): void
    {
        $this->como(User::factory()->superadmin()->create(), $this->calle);
        Nodo::creating(fn () => abort(500));

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Intervención', 'modulos' => [], 'nodos' => [['nombre' => 'Nodo 1', 'activo' => true]]])
            ->assertStatus(500);

        $this->assertFalse(Componente::withoutGlobalScopes()->where('slug', 'intervencion')->exists());
    }

    /** Una excepción que la pantalla maneja no deja el contexto apuntando al componente que ya no existe. */
    public function test_doc25_ca10_si_falla_un_nodo_el_contexto_vuelve_al_componente_de_antes(): void
    {
        $this->como(User::factory()->superadmin()->create(), $this->calle);
        Nodo::creating(fn () => throw ValidationException::withMessages(['nodos' => 'No se pudo guardar el nodo.']));

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Intervención', 'modulos' => [], 'nodos' => [['nombre' => 'Nodo 1', 'activo' => true]]]);

        $this->assertFalse(Componente::withoutGlobalScopes()->where('slug', 'intervencion')->exists());
        $this->assertSame($this->calle->id, app(ContextoDependencia::class)->componenteId());
    }

    public function test_doc25_ca10_el_superadministrador_cambia_los_modulos_y_queda_en_la_auditoria(): void
    {
        $this->como(User::factory()->superadmin()->create(), $this->basica);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->basica), ['nombre' => 'Básica', 'modulos' => ['turnos', 'derivaciones']])
            ->assertHasNoFormErrors();

        $this->assertSame(['turnos', 'derivaciones'], $this->modulos($this->basica));
        $auditoria = Auditoria::where('accion', AccionAuditoria::ComponenteGuardado)->where('auditable_id', $this->basica->id)->sole();
        $this->assertContains('modulos', $auditoria->datos['cambios']);
    }

    /** Coordinación y Administración editan reglas y nodos, pero los módulos no, aunque los metan en la petición. */
    public function test_doc25_ca10_administracion_y_coordinacion_editan_lo_suyo_sin_tocar_los_modulos(): void
    {
        $administracion = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);

        foreach ([[$administracion, 20], [$coordinacion, 25]] as [$usuario, $tolerancia]) {
            $this->como($usuario, $this->basica);

            Livewire::test(Componentes::class)
                ->mountAction(TestAction::make(EditAction::class)->table($this->basica))
                ->set('mountedActions.0.data.modulos', ['documentos', 'turnos'])
                ->set('mountedActions.0.data.nombre', 'Cambiado')
                ->set('mountedActions.0.data.activo', false)
                ->set('mountedActions.0.data.config.tolerancia_min', $tolerancia)
                ->set('mountedActions.0.data.config.cargos', ['Educador'])
                ->callMountedAction()
                ->assertHasNoFormErrors();

            $basica = Componente::withoutGlobalScopes()->findOrFail($this->basica->id);
            $this->assertSame($tolerancia, $basica->regla('tolerancia_min'), 'Sus reglas sí se guardan.');
            $this->assertSame(['Educador'], $basica->cargos());
            $this->assertSame([], $basica->modulos, 'Los módulos no cambian.');
            $this->assertSame(['Básica', true], [$basica->nombre, $basica->activo], 'Nombre y estado tampoco.');
        }
    }

    public function test_doc25_ca10_nombre_y_modulos_es_solo_para_el_superadministrador(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Administracion, $this->dependencia), $this->calle);
        Livewire::test(Componentes::class)
            ->assertActionHidden(TestAction::make('nombreModulos')->table($this->calle))
            ->mountAction(TestAction::make(EditAction::class)->table($this->calle))
            ->assertFormFieldDoesNotExist('modulos');

        $this->como(User::factory()->superadmin()->create(), $this->calle);
        Livewire::test(Componentes::class)
            ->mountAction(TestAction::make('nombreModulos')->table($this->calle))
            ->assertFormFieldVisible('modulos');
    }

    public function test_doc25_ca10_coordinacion_solo_ve_su_componente(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica), $this->basica);

        Livewire::test(Componentes::class)
            ->assertCanSeeTableRecords([$this->basica])
            ->assertCanNotSeeTableRecords([$this->calle]);
    }

    public function test_doc25_ca11_documentos_no_se_enciende_en_un_segundo_componente(): void
    {
        $this->como(User::factory()->superadmin()->create(), $this->basica);

        $prueba = Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->basica), ['nombre' => 'Básica', 'modulos' => ['documentos']])
            ->assertHasFormErrors(['modulos']);
        $this->assertSame('Documentos ya es de Calle: no se puede usar en dos componentes.', $prueba->errors()->first('mountedActions.0.data.modulos'));

        $this->assertSame([], $this->modulos($this->basica));

        // Calle, que ya lo tiene, lo conserva al guardar.
        $this->como(User::factory()->superadmin()->create(), $this->calle);
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(EditAction::class)->table($this->calle), ['config' => ['tolerancia_min' => 20]])
            ->assertHasNoFormErrors();
        $this->assertContains('documentos', $this->modulos($this->calle));
    }

    public function test_doc25_ca11_encender_un_modulo_desde_el_panel_abre_sus_pantallas(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->actingAs($editor)->get(route('admin.turnos.enlaces.index'))->assertForbidden();

        $this->como(User::factory()->superadmin()->create(), $this->basica);
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->basica), ['nombre' => 'Básica', 'modulos' => ['turnos']])
            ->assertHasNoFormErrors();
        $this->actingAs($editor)->get(route('admin.turnos.enlaces.index'))->assertOk();

        $this->como(User::factory()->superadmin()->create(), $this->basica);
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->basica), ['nombre' => 'Básica', 'modulos' => []])
            ->assertHasNoFormErrors();
        $this->actingAs($editor)->get(route('admin.turnos.enlaces.index'))->assertForbidden();
    }

    /** D4: parado en Básica, el nombre de Calle (que el scope esconde) tampoco se repite. */
    public function test_doc25_ca10_el_nombre_no_se_repite_en_ningun_componente_de_la_dependencia(): void
    {
        $this->como(User::factory()->superadmin()->create(), $this->basica);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'calle', 'nodos' => []])
            ->assertHasFormErrors(['nombre'])
            ->assertHasNoFormErrors(['modulos']);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->basica), ['nombre' => 'Calle', 'modulos' => []])
            ->assertHasFormErrors(['nombre']);
    }
}
