<?php

namespace Tests\Feature\ComponentesLibres;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Livewire\Turnos\Componentes;
use App\Models\Auditoria;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Nodo;
use App\Models\Supervision;
use App\Models\User;
use App\Services\ContextoDependencia;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use Throwable;

/** QA de CLI-17 (DOC-37): peticiones armadas a mano y pantallas con nodo_id nulo. */
class QaCli17Test extends TestCase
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

    /** Lo que el servidor haga con la acción: un 403 cuenta como rechazo; cualquier otra excepción se deja pasar. */
    private function intentar(callable $accion): void
    {
        try {
            $accion();
        } catch (AuthorizationException|HttpException|ActionNotResolvableException $e) {
            // Rechazada por la política, o el registro ya no se resuelve en la tabla: es lo esperado.
        }
    }

    /** Nodos de un componente, incluidos los que el scope de componente oculta. */
    private function nodosDe(Componente $componente): array
    {
        return Nodo::withoutGlobalScopes()->where('componente_id', $componente->id)->orderBy('id')
            ->get(['nombre', 'activo'])->map(fn ($n) => [$n->nombre, (bool) $n->activo])->all();
    }

    /** Coordinación sobre Calle: «Reglas y nodos» con el nodo ya guardado y la lista de nodos vaciada a mano. */
    public function test_qa_cli17_omitir_todos_los_nodos_de_calle_no_los_apaga(): void
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => 'Centro', 'activo' => true]);
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        $prueba = Livewire::test(Componentes::class)->mountAction(TestAction::make(EditAction::class)->table($this->calle));
        $prueba->set('mountedActions.0.data.nodos', []);
        $prueba->call('callMountedAction');

        // Calle sigue exigiendo nodo en derivaciones, supervisión y CCTV (RN-72): el nodo no se apagó.
        $this->assertSame([['Centro', true]], $this->nodosDe($this->calle));
        $this->assertTrue($this->calle->fresh()->usaNodos());
    }

    /** Clave «record-» de un nodo de OTRO componente: no cambia el nodo ajeno. */
    public function test_qa_cli17_clave_record_de_nodo_ajeno_no_cambia_el_ajeno(): void
    {
        $ajeno = Nodo::factory()->create(['componente_id' => $this->otro->id, 'nombre' => 'Nodo ajeno', 'activo' => true]);
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        $prueba = Livewire::test(Componentes::class)->mountAction(TestAction::make(EditAction::class)->table($this->calle));
        $prueba->set("mountedActions.0.data.nodos.record-{$ajeno->id}", ['nombre' => 'Robado', 'activo' => false]);
        $prueba->call('callMountedAction');

        $this->assertSame(['Nodo ajeno', true], [$ajeno->fresh()->nombre, (bool) $ajeno->fresh()->activo]);
    }

    /** Claves de fila raras en el Repeater (ya sin deletable(false)): no tumban la pantalla ni tocan el nodo propio. */
    public function test_qa_cli17_claves_de_fila_raras_en_nodos_no_tumban_ni_tocan_el_propio(): void
    {
        $propio = Nodo::factory()->create(['componente_id' => $this->calle->id, 'nombre' => 'Centro', 'activo' => true]);
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        foreach (['record-abc', 'record-', '0', 'x y'] as $clave) {
            $prueba = Livewire::test(Componentes::class)->mountAction(TestAction::make(EditAction::class)->table($this->calle));
            $prueba->set("mountedActions.0.data.nodos.{$clave}", ['nombre' => 'Rara', 'activo' => true]);
            $prueba->call('callMountedAction');
        }

        $this->assertSame(['Centro', true], [$propio->fresh()->nombre, (bool) $propio->fresh()->activo]);
    }

    /** Coordinación en su componente: «Reglas y nodos» no cambia nombre, módulos ni estado aunque los mande. */
    public function test_qa_cli17_reglas_y_nodos_de_coordinacion_no_cambia_nombre_modulos_ni_activo(): void
    {
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->otro), $this->otro);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(EditAction::class)->table($this->otro), [
                'config' => ['tolerancia_min' => 20],
            ]);
        $prueba = Livewire::test(Componentes::class)->mountAction(TestAction::make(EditAction::class)->table($this->otro));
        $prueba->set('mountedActions.0.data.nombre', 'Hackeado');
        $prueba->set('mountedActions.0.data.activo', false);
        $prueba->set('mountedActions.0.data.modulos', ['documentos', 'turnos']);
        $prueba->call('callMountedAction');

        $fresco = $this->otro->fresh();
        $this->assertSame(['Básica', true, []], [$fresco->nombre, $fresco->activo, $fresco->modulos]);
        $this->assertSame(20, $fresco->regla('tolerancia_min'));
    }

    /** Coordinación parado en Calle: «Nombre y módulos» sobre Básica (otro componente) no hace nada. */
    public function test_qa_cli17_coordinacion_no_renombra_ni_cambia_modulos_de_otro_componente(): void
    {
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        // A mano, sin pasar por la pantalla (la acción no es visible para Coordinación, así que no usamos callAction).
        $montarAMano = function (string $accion, Componente $componente, array $datos = []) {
            $prueba = Livewire::test(Componentes::class);
            $prueba->call('mountAction', $accion, [], ['table' => true, 'recordKey' => (string) $componente->id]);
            foreach ($datos as $campo => $valor) {
                $prueba->set("mountedActions.0.data.{$campo}", $valor);
            }
            $prueba->call('callMountedAction');
        };
        $this->intentar(fn () => $montarAMano('nombreModulos', $this->otro, ['nombre' => 'Hackeado', 'modulos' => ['turnos']]));
        $this->intentar(fn () => $montarAMano('desactivar', $this->calle));

        $this->assertSame(['Básica', []], [$this->otro->fresh()->nombre, $this->otro->fresh()->modulos]);
        $this->assertTrue($this->calle->fresh()->activo);
    }

    /** Coordinación crea con «documentos» cuando Calle ya lo tiene: error de formulario, no se crea. */
    public function test_qa_cli17_documentos_al_crear_por_coordinacion_choca_con_calle(): void
    {
        $this->calle->forceFill(['modulos' => ['documentos', 'turnos']])->save();
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Intervención', 'modulos' => ['documentos'], 'nodos' => []])
            ->assertHasFormErrors(['modulos']);

        $this->assertFalse(Componente::withoutGlobalScopes()->where('slug', 'intervencion')->exists());
    }

    /** Un módulo dentro de otro arreglo al crear: error de formulario, no 500 ni componente a medias. */
    public function test_qa_cli17_modulos_anidados_al_crear_no_tumban_la_pantalla(): void
    {
        $this->parado($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['nombre' => 'Nuevo', 'modulos' => [['turnos']], 'nodos' => []])
            ->assertHasFormErrors(['modulos']);

        $this->assertFalse(Componente::withoutGlobalScopes()->where('slug', 'nuevo')->exists());
    }

    /** Un módulo dentro de otro arreglo en «Nombre y módulos»: error de formulario, no 500. */
    public function test_qa_cli17_modulos_anidados_en_nombre_y_modulos_no_tumban_la_pantalla(): void
    {
        $this->parado(User::factory()->superadmin()->create(), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->otro), ['nombre' => 'Básica', 'modulos' => [['turnos']]])
            ->assertHasFormErrors(['modulos']);

        $this->assertSame([], $this->otro->fresh()->modulos);
    }

    /** CA-20: cambiar solo el nombre no anota «Encendió» ni «Apagó». */
    public function test_qa_cli17_ca20_cambiar_solo_el_nombre_no_anota_modulos(): void
    {
        $this->otro->forceFill(['modulos' => ['turnos']])->save();
        $this->parado(User::factory()->superadmin()->create(), $this->calle);

        Livewire::test(Componentes::class)
            ->callAction(TestAction::make('nombreModulos')->table($this->otro), ['nombre' => 'Básica dos', 'modulos' => ['turnos']])
            ->assertHasNoFormErrors();

        $this->assertSame('Actualizó el componente Básica dos', Auditoria::where('accion', AccionAuditoria::ComponenteGuardado)
            ->where('auditable_id', $this->otro->id)->latest('id')->value('descripcion'));
    }

    /**
     * Sin nodos: derivación y supervisión con nodo_id nulo deben abrir en pantalla y en Excel
     * (lo de «Sin nodo» es CLI-15; aquí solo se mira que no se rompan).
     */
    public function test_qa_cli17_derivacion_y_supervision_sin_nodo_abren_y_exportan(): void
    {
        $this->otro->forceFill(['modulos' => ['turnos', 'derivaciones', 'supervisiones']])->save();
        $superadmin = User::factory()->superadmin()->create();
        $persona = Colaborador::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->otro->id, 'nodo_id' => null,
        ]);

        $derivacion = Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->otro->id, 'numero' => 1,
            'creado_por' => $superadmin->id, 'remitente' => 'alcaldia', 'entidad' => 'Alcaldía',
            'descripcion' => 'Requiere traslado.', 'ubicacion' => 'Parque', 'comuna' => 5,
            'estado' => Derivacion::PENDIENTE, 'fecha_requerimiento' => today()->toDateString(), 'hora_requerimiento' => '10:00',
            'colaborador_id' => $persona->id, 'cedula' => $persona->documento, 'nombre' => $persona->nombre, 'nodo_id' => null,
        ]);
        $supervision = Supervision::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->otro->id,
            'supervisor_id' => $persona->id, 'supervisor_nombre' => 'Persona', 'supervisor_cedula' => $persona->documento,
            'dinamizador1_id' => $persona->id, 'nodo_id' => null, 'visita_at' => now()->subHour(),
            'descripcion_punto' => 'Visita sin nodo', ...array_fill_keys(array_keys(Supervision::CRITERIOS), 4),
            'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => false, 'recomendaciones' => 'Ninguna',
        ]);

        $sesion = fn () => $this->actingAs($superadmin)->withSession(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->otro->id]);
        foreach ([
            route('admin.turnos.derivaciones.index'),
            route('admin.turnos.derivaciones.show', $derivacion),
            route('admin.turnos.derivaciones.exportar'),
            route('admin.turnos.supervisiones.index'),
            route('admin.turnos.supervisiones.show', $supervision),
            route('admin.turnos.supervisiones.exportar'),
        ] as $url) {
            $sesion()->get($url)->assertOk();
        }
    }

    /** Control del punto anterior: el contexto de componente en sesión sí llega a la pantalla (con nodo). */
    public function test_qa_cli17_en_calle_la_derivacion_sigue_pidiendo_nodo(): void
    {
        Nodo::factory()->create(['componente_id' => $this->calle->id, 'activo' => true]);

        $this->assertTrue($this->calle->fresh()->usaNodos());
        $this->assertContains('required', Derivacion::reglaNodo($this->calle->id));
    }
}
