<?php

namespace Tests\Feature\ComponentesLibres;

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
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-37, CLI-03: quién puede qué sobre los componentes (la política manda, no la vista). */
class AdministrarComponentesTest extends TestCase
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

    /** @return array<string, array{User, bool, bool, bool}> usuario, crea, administra, edita reglas del propio */
    private function roles(): array
    {
        $con = fn (RolDependencia $r) => $this->usuarioCon($r, $this->dependencia, $this->calle);

        return [
            'superadministrador' => [User::factory()->superadmin()->create(), true, true, true],
            'Administración' => [$con(RolDependencia::Administracion), true, false, true],
            'Coordinación' => [$con(RolDependencia::Coordinacion), true, false, true],
            'Edición' => [$con(RolDependencia::Edicion), false, false, false],
            'Lectura' => [$con(RolDependencia::Lectura), false, false, false],
        ];
    }

    private function parado(User $usuario, Componente $componente): void
    {
        $this->actingAs($usuario);
        app(ContextoDependencia::class)->establecer($this->dependencia);
        app(ContextoDependencia::class)->establecerComponente($componente);
    }

    public function test_doc37_ca01_superadministrador_y_coordinacion_crean_un_componente_solo_con_el_nombre(): void
    {
        foreach ($this->roles() as $rol => [$usuario, $crea]) {
            $this->parado($usuario, $this->calle);
            $this->assertSame($crea, $usuario->can('create', Componente::class), $rol);
        }

        // Con la acción de la pantalla: crea solo con el nombre y sigue parado donde estaba.
        foreach (['superadministrador' => 'Uno', 'Coordinación' => 'Dos'] as $rol => $nombre) {
            $this->parado($this->roles()[$rol][0], $this->calle);
            Livewire::test(Componentes::class)
                ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => $nombre, 'nodos' => []])
                ->assertHasNoFormErrors();

            $nuevo = Componente::withoutGlobalScopes()->where('nombre', $nombre)->sole();
            $this->assertSame($this->calle->id, app(ContextoDependencia::class)->componenteId(), $rol);
            // El superadministrador lo puede asignar a cualquiera; Coordinación, solo su propio componente.
            $this->assertSame($rol === 'superadministrador', auth()->user()->componentesAsignablesEn($this->dependencia)->contains('id', $nuevo->id), $rol);
        }

        foreach (['Edición', 'Lectura'] as $rol) {
            $this->parado($this->roles()[$rol][0], $this->calle);
            Livewire::test(Componentes::class)->assertActionHidden(TestAction::make(CreateAction::class)->table());
        }
    }

    public function test_doc37_ca21_coordinacion_crea_con_modulos_y_edicion_y_lectura_no(): void
    {
        $roles = $this->roles();
        $this->parado($roles['Coordinación'][0], $this->calle);
        $this->assertTrue($roles['Coordinación'][0]->can('create', Componente::class));

        foreach (['Edición', 'Lectura'] as $rol) {
            $this->parado($roles[$rol][0], $this->calle);
            $this->assertFalse($roles[$rol][0]->can('create', Componente::class), $rol);
        }

        // Coordinación marca módulos al crear y se guardan de verdad.
        $this->parado($roles['Coordinación'][0], $this->calle);
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Nuevo', 'modulos' => ['turnos', 'derivaciones'], 'nodos' => []])
            ->assertHasNoFormErrors();
        $this->assertSame(['turnos', 'derivaciones'], Componente::withoutGlobalScopes()->where('slug', 'nuevo')->sole()->modulos);

        // Documentos ya es de Calle: RN-51 sigue valiendo al crear (hasta la entrega 4).
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Otro', 'modulos' => ['documentos'], 'nodos' => []])
            ->assertHasFormErrors(['modulos']);
        $this->assertFalse(Componente::withoutGlobalScopes()->where('slug', 'otro')->exists());

        foreach (['Edición', 'Lectura'] as $rol) {
            $this->parado($roles[$rol][0], $this->calle);
            Livewire::test(Componentes::class)->assertActionHidden(TestAction::make(CreateAction::class)->table());
        }
    }

    public function test_doc37_ca21_crear_no_cuenta_en_otra_dependencia(): void
    {
        $roles = $this->roles();
        $ajena = Dependencia::factory()->create();
        $this->actingAs($roles['Coordinación'][0]);
        app(ContextoDependencia::class)->establecer($ajena);

        $this->assertFalse($roles['Coordinación'][0]->can('create', Componente::class));
    }

    public function test_doc37_ca28_solo_el_superadministrador_administra_y_elimina_solo_inactivos(): void
    {
        $inactivo = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'slug' => 'viejo', 'nombre' => 'Viejo', 'activo' => false]);

        foreach ($this->roles() as $rol => [$usuario, , $administra]) {
            foreach ([$this->calle, $this->otro] as $componente) {
                $this->parado($usuario, $this->calle);
                $this->assertSame($administra, $usuario->can('administrar', $componente), "$rol administrar");
                $this->assertFalse($usuario->can('delete', $componente), "$rol delete activo");
            }
            $this->assertSame($administra, $usuario->can('delete', $inactivo), "$rol delete inactivo");
        }
    }

    public function test_doc37_ca28_administrar_y_eliminar_no_cruzan_de_dependencia(): void
    {
        $ajeno = Componente::factory()->create(['dependencia_id' => Dependencia::factory()->create()->id, 'slug' => 'x', 'nombre' => 'X', 'activo' => false]);
        $super = User::factory()->superadmin()->create();
        $this->parado($super, $this->calle);

        $this->assertFalse($super->can('administrar', $ajeno));
        $this->assertFalse($super->can('delete', $ajeno));
    }

    public function test_doc37_ca31_reglas_y_nodos_solo_en_el_componente_donde_se_esta_parado(): void
    {
        foreach ($this->roles() as $rol => [$usuario, , , $edita]) {
            $this->parado($usuario, $this->calle);
            $this->assertSame($edita, $usuario->can('update', $this->calle), "$rol propio");
            $this->assertFalse($usuario->can('update', $this->otro), "$rol otro componente");
        }
    }

    public function test_doc37_ca31_update_no_vale_en_otra_dependencia(): void
    {
        $roles = $this->roles();
        $ajeno = Componente::factory()->create(['dependencia_id' => Dependencia::factory()->create()->id, 'slug' => 'y', 'nombre' => 'Y']);
        $this->parado($roles['Coordinación'][0], $ajeno);

        $this->assertFalse($roles['Coordinación'][0]->can('update', $ajeno));
    }

    public function test_doc37_ca03_modulos_muestra_todos_los_del_sistema_y_uno_nuevo_esta_apagado(): void
    {
        $this->parado(User::factory()->superadmin()->create(), $this->calle);

        Livewire::test(Componentes::class)
            ->mountAction(TestAction::make('nombreModulos')->table($this->otro))
            ->assertFormFieldExists('modulos', fn ($campo) => array_keys($campo->getOptions()) === array_keys(Componente::MODULOS));

        // Documentos en un segundo componente sigue bloqueado por RN-51 hasta la entrega 4.
        $this->assertFalse($this->otro->tieneModulo('turnos'));
        $this->assertTrue($this->calle->tieneModulo('turnos'));
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->otro), ['nombre' => 'Básica', 'modulos' => ['documentos']])
            ->assertHasFormErrors(['modulos']);
    }

    public function test_doc37_ca05_apagar_un_modulo_da_403_y_encenderlo_conserva_los_datos(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->calle);
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id]);
        $super = User::factory()->superadmin()->create();

        $this->parado($super, $this->calle);
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->calle), ['nombre' => 'Calle', 'modulos' => ['documentos']])
            ->assertHasNoFormErrors();
        $this->actingAs($editor)->get(route('admin.turnos.enlaces.index'))->assertForbidden();

        $this->parado($super, $this->calle);
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->calle), ['nombre' => 'Calle', 'modulos' => ['documentos', 'turnos']])
            ->assertHasNoFormErrors();
        $this->actingAs($editor)->get(route('admin.turnos.enlaces.index'))->assertOk();
        $this->assertSame(1, Nodo::withoutGlobalScopes()->where('componente_id', $this->calle->id)->count());
        $this->assertTrue(Nodo::withoutGlobalScopes()->whereKey($nodo->id)->exists());
    }

    public function test_doc37_ca20_la_auditoria_dice_que_modulos_se_encendieron_y_cuales_se_apagaron(): void
    {
        $this->parado(User::factory()->superadmin()->create(), $this->calle);
        $this->otro->forceFill(['modulos' => ['turnos', 'seguridad_cctv']])->save();
        $descripciones = fn () => Auditoria::where('accion', AccionAuditoria::ComponenteGuardado)->where('auditable_id', $this->otro->id)->orderBy('id')->pluck('descripcion')->all();
        $guardar = fn (array $modulos) => Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->otro->fresh()), ['nombre' => 'Básica', 'modulos' => $modulos])
            ->assertHasNoFormErrors();

        $guardar(['turnos', 'derivaciones']);
        $guardar(['turnos', 'derivaciones']);
        $guardar(['derivaciones', 'turnos']);

        $this->assertSame([
            'Actualizó el componente Básica. Encendió: '.Componente::MODULOS['derivaciones'][0].'. Apagó: '.Componente::MODULOS['seguridad_cctv'][0].'.',
            'Actualizó el componente Básica',
            'Actualizó el componente Básica',
        ], $descripciones());
        $this->assertContains('modulos', Auditoria::where('auditable_id', $this->otro->id)->orderBy('id')->first()->datos['cambios']);

        // Al crear con módulos: todo lo marcado es «Encendió»; «Reglas y nodos» nunca los menciona.
        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Nuevo', 'modulos' => ['turnos'], 'nodos' => []]);
        $nuevo = Componente::withoutGlobalScopes()->where('slug', 'nuevo')->sole();
        $this->assertSame('Creó el componente Nuevo. Encendió: '.Componente::MODULOS['turnos'][0].'.', Auditoria::where('auditable_id', $nuevo->id)->value('descripcion'));

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(EditAction::class)->table($this->calle), ['config' => ['tolerancia_min' => 20]]);
        $this->assertSame('Actualizó el componente Calle', Auditoria::where('auditable_id', $this->calle->id)->latest('id')->value('descripcion'));
    }

    public function test_doc37_ca28_coordinacion_no_ve_las_acciones_del_superadministrador_y_el_servidor_las_rechaza(): void
    {
        $this->parado($this->roles()['Coordinación'][0], $this->calle);
        $inactivo = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'slug' => 'viejo', 'nombre' => 'Viejo', 'activo' => false, 'creado_por' => auth()->id()]);

        $prueba = Livewire::test(Componentes::class)
            ->assertActionHidden(TestAction::make('nombreModulos')->table($this->calle))
            ->assertActionHidden(TestAction::make('desactivar')->table($this->calle))
            ->assertActionHidden(TestAction::make('activar')->table($inactivo));

        // Petición armada a mano: montar y llamar sin que la pantalla la muestre.
        $montar = function ($prueba, string $accion, Componente $componente, array $datos = []) {
            $prueba->call('mountAction', $accion, [], ['table' => true, 'recordKey' => (string) $componente->id]);
            foreach ($datos as $campo => $valor) {
                $prueba->set("mountedActions.0.data.{$campo}", $valor);
            }
            $prueba->call('callMountedAction');
        };
        $montar($prueba, 'nombreModulos', $this->calle, ['nombre' => 'Hackeado', 'modulos' => []]);
        $montar($prueba, 'desactivar', $this->calle);
        $montar($prueba, 'activar', $inactivo);
        $this->assertSame(['Calle', true, false], [$this->calle->fresh()->nombre, $this->calle->fresh()->activo, $inactivo->fresh()->activo]);
        $this->assertContains('documentos', $this->calle->fresh()->modulos);

        // Control positivo: con la misma forma de montaje, el superadministrador sí logra el cambio.
        $this->parado(User::factory()->superadmin()->create(), $this->calle);
        $super = Livewire::test(Componentes::class);
        $montar($super, 'nombreModulos', $this->calle, ['nombre' => 'Calle 2', 'modulos' => ['turnos']]);
        $montar($super, 'activar', $inactivo);
        $this->assertSame(['Calle 2', true], [$this->calle->fresh()->nombre, $inactivo->fresh()->activo]);
        $this->calle->fresh()->forceFill(['nombre' => 'Calle', 'slug' => 'calle', 'modulos' => array_keys(Componente::MODULOS)])->save();
        $inactivo->fresh()->forceFill(['activo' => false])->save();
        $this->parado($this->roles()['Coordinación'][0], $this->calle);

        // «Reglas y nodos» descarta nombre, estado y módulos que se cuelen.
        Livewire::test(Componentes::class)
            ->mountAction(TestAction::make(EditAction::class)->table($this->calle))
            ->assertFormFieldDoesNotExist('nombre')
            ->assertFormFieldDoesNotExist('modulos')
            ->set('mountedActions.0.data.nombre', 'Hackeado')
            ->set('mountedActions.0.data.activo', false)
            ->set('mountedActions.0.data.modulos', [])
            ->set('mountedActions.0.data.config.tolerancia_min', 22)
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $calle = $this->calle->fresh();
        $this->assertSame(['Calle', 'calle', true, 22], [$calle->nombre, $calle->slug, $calle->activo, $calle->regla('tolerancia_min')]);
        $this->assertContains('documentos', $calle->modulos);

        // Aunque llegue a guardar() directamente.
        $guardar = new \ReflectionMethod(Componentes::class, 'guardar');
        $guardar->invoke(null, $this->calle->fresh(), ['nombre' => 'Hackeado', 'slug' => 'hackeado', 'activo' => false, 'modulos' => [], 'config' => ['tolerancia_min' => 23]]);
        $calle = $this->calle->fresh();
        $this->assertSame(['Calle', 'calle', true, true], [$calle->nombre, $calle->slug, $calle->activo, $calle->tieneModulo('documentos')]);
    }

    public function test_doc37_ca28_el_superadministrador_administra_desde_cualquier_componente_y_el_nombre_conserva_la_config(): void
    {
        $this->parado(User::factory()->superadmin()->create(), $this->calle);
        $this->otro->forceFill(['config' => ['tolerancia_min' => 33]])->save();

        // «Reglas y nodos» no aplica a otro componente: se ve, pero deshabilitada con su mensaje.
        Livewire::test(Componentes::class)
            ->assertActionDisabled(TestAction::make(EditAction::class)->table($this->otro))
            ->callAction(TestAction::make(EditAction::class)->table($this->otro), ['config' => ['tolerancia_min' => 44]]);
        $this->assertSame(33, $this->otro->fresh()->regla('tolerancia_min'));

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->otro), ['nombre' => ' Primaria ', 'modulos' => ['turnos']])
            ->assertHasNoFormErrors();

        $otro = $this->otro->fresh();
        $this->assertSame(['Primaria', 'primaria', ['turnos'], 33], [$otro->nombre, $otro->slug, $otro->modulos, $otro->regla('tolerancia_min')]);
    }

    public function test_doc37_ca29_desactivar_saca_del_selector_y_de_usuarios_y_activar_lo_devuelve(): void
    {
        $super = User::factory()->superadmin()->create();
        $this->otro->forceFill(['modulos' => ['turnos']])->save();
        $usuario = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->otro);
        $nodo = Nodo::factory()->create(['componente_id' => $this->otro->id]);
        $this->parado($super, $this->calle);
        $this->actingAs($usuario)->get(route('admin.turnos.enlaces.index'))->assertOk();

        $this->parado($super, $this->calle);
        $tabla = Livewire::test(Componentes::class)
            ->assertActionVisible(TestAction::make('desactivar')->table($this->otro))
            ->assertActionHidden(TestAction::make('activar')->table($this->otro))
            ->mountAction(TestAction::make('desactivar')->table($this->otro));

        $accion = $tabla->instance()->getMountedAction();
        $this->assertTrue($accion->isConfirmationRequired());
        $this->assertSame('¿Estás seguro de desactivar el componente «Básica»?', $accion->getModalHeading());
        $this->assertSame('Sí, desactivar', $accion->getModalSubmitActionLabel());
        $this->assertSame('Cancelar', $accion->getModalCancelActionLabel());
        $this->assertTrue($this->otro->fresh()->activo, 'Sin confirmar no cambia nada.');
        $tabla->callMountedAction();

        $this->assertFalse($this->otro->fresh()->activo);
        $this->assertFalse($super->componentesAsignablesEn($this->dependencia)->contains('id', $this->otro->id));
        $this->actingAs($usuario)->get(route('admin.turnos.enlaces.index'))->assertForbidden();
        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::ComponenteEstado)->where('auditable_id', $this->otro->id)->count());

        // Inactivo sigue en la lista, y el superadministrador lo reactiva desde ahí.
        $this->parado($super, $this->calle);
        Livewire::test(Componentes::class)
            ->assertCanSeeTableRecords([$this->otro])
            ->assertActionHidden(TestAction::make('desactivar')->table($this->otro))
            ->callAction(TestAction::make('activar')->table($this->otro));

        $this->assertTrue($this->otro->fresh()->activo);
        $this->assertTrue($super->componentesAsignablesEn($this->dependencia)->contains('id', $this->otro->id));
        $this->actingAs($usuario)->get(route('admin.turnos.enlaces.index'))->assertOk();
        $this->assertTrue(Nodo::withoutGlobalScopes()->whereKey($nodo->id)->exists());
        $this->assertSame(2, Auditoria::where('accion', AccionAuditoria::ComponenteEstado)->where('auditable_id', $this->otro->id)->count());
    }

    public function test_doc37_ca31_crear_no_da_acceso_y_asignarlo_en_usuarios_si(): void
    {
        $coordinacion = $this->roles()['Coordinación'][0];
        $this->parado($coordinacion, $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Intervención', 'modulos' => ['turnos'], 'nodos' => []]);

        $nuevo = Componente::withoutGlobalScopes()->where('slug', 'intervencion')->sole();
        $this->assertSame($this->calle->id, app(ContextoDependencia::class)->componenteId());
        $this->assertSame($this->calle->id, $coordinacion->componenteEn($this->dependencia));
        $this->assertFalse($coordinacion->componentesAsignablesEn($this->dependencia)->contains('id', $nuevo->id));
        // Su creador lo ve en la lista, pero la fila no abre datos ni reglas (no está parado ahí).
        Livewire::test(Componentes::class)->assertCanSeeTableRecords([$nuevo])->assertActionDisabled(TestAction::make(EditAction::class)->table($nuevo));

        // Antes de asignarlo, una persona sin acceso a la dependencia no abre sus pantallas.
        $persona = User::factory()->create(['documento' => '1122334455']);
        $this->actingAs($persona)->get(route('admin.turnos.enlaces.index'))->assertForbidden();

        // Administración lo asigna en «Usuarios» y entonces sí entra al módulo encendido.
        $admin = $this->roles()['Administración'][0];
        $this->parado($admin, $this->calle);
        $this->assertTrue($admin->componentesAsignablesEn($this->dependencia)->contains('id', $nuevo->id));
        $this->actingAs($admin)->withSession(['dependencia_id' => $this->dependencia->id])->post(route('admin.usuarios.store'), [
            'name' => 'Persona Nueva', 'documento' => '5566778899', 'rol' => 'edicion',
            'componente_id' => $nuevo->id,
        ])->assertSessionHasNoErrors();

        $asignada = User::where('documento', '5566778899')->sole();
        $this->assertSame($nuevo->id, $asignada->componenteEn($this->dependencia));
        $this->actingAs($asignada)->withSession(['dependencia_id' => $this->dependencia->id])->get(route('admin.turnos.enlaces.index'))->assertOk();
    }

    public function test_doc37_ca34_al_crear_confirma_con_el_nombre_y_aparece_en_la_lista(): void
    {
        $this->parado($this->roles()['Coordinación'][0], $this->calle);

        $prueba = Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Intervención', 'nodos' => []])
            ->assertNotified('Componente «Intervención» creado.');

        $prueba->assertCanSeeTableRecords([Componente::withoutGlobalScopes()->where('slug', 'intervencion')->sole()]);
    }
}
