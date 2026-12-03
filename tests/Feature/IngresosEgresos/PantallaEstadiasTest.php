<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DOC-27 (IYE-05): la tabla de estadías y las ventanas de ingreso y egreso.
 * Livewire::test no pasa por los middlewares: la dependencia y el componente los fija el trait.
 */
class PantallaEstadiasTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    private function ingresoAccion(): TestAction
    {
        return TestAction::make('registrarIngreso')->table();
    }

    private function egresoAccion(Estadia $estadia): TestAction
    {
        return TestAction::make('registrarEgreso')->table($estadia);
    }

    private function activa(?UsuarioHc $persona = null): Estadia
    {
        return Estadia::factory()->en($this->basica)->activa()->create([
            'usuario_hc_id' => ($persona ?? $this->persona)->id,
            'sede_id' => $this->sede->id,
            'sede_nombre' => $this->sede->nombre,
            'ingreso_en' => '2026-12-09 10:00:00',
        ]);
    }

    public function test_doc27_ca02_el_ingreso_abre_vacio_y_se_guarda_al_minuto(): void
    {
        Livewire::test(Estadias::class)
            ->mountAction($this->ingresoAccion())
            ->assertSchemaStateSet(['ingreso_en' => null, 'usuario_hc_id' => null, 'sede_id' => $this->sede->id])
            ->unmountAction()
            ->callAction($this->ingresoAccion(), [
                'usuario_hc_id' => $this->persona->id,
                'sede_id' => $this->sede->id,
                'ingreso_en' => '2026-12-09T10:00:45',
                'procedencia' => 'estabilizacion',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Ingreso registrado');

        $estadia = Estadia::withoutGlobalScopes()->sole();
        $this->assertSame('2026-12-09 10:00:00', $estadia->ingreso_en->format('Y-m-d H:i:s'));
    }

    public function test_doc27_ca03_activa_en_otro_componente_o_fallecida_no_ingresa_y_solo_dice_el_componente(): void
    {
        $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)->activa()->create(['usuario_hc_id' => $this->persona->id, 'ingreso_en' => '2026-12-08 08:00:00']));
        $fallecida = UsuarioHc::factory()->en($this->basica)->create(['estado_vital' => UsuarioHc::FALLECIDA]);

        foreach ([$this->persona, $fallecida] as $persona) {
            Livewire::withQueryParams(['tableAction' => 'registrarIngreso', 'tableActionArguments' => ['usuario_hc' => $persona->id], 'actionComponent' => 'estadias'])
                ->test(Estadias::class)
                ->call('mountDefaultActions')
                ->assertSchemaStateSet(['usuario_hc_id' => null]);
        }

        Livewire::test(Estadias::class)
            ->callAction($this->ingresoAccion(), $this->datosDelFormulario())
            ->assertNotified(Notification::make()->danger()->title('No se guardó')->body('Esta persona ya tiene un ingreso activo en Estabilización.'));
        $this->assertSame(1, Estadia::withoutGlobalScopes()->count());
    }

    public function test_doc27_ca20_si_falla_una_regla_no_se_guarda_nada_y_se_conserva_lo_escrito(): void
    {
        $datos = $this->datosDelFormulario(['ingreso_en' => '2026-12-11T10:00']);

        Livewire::test(Estadias::class)
            ->callAction($this->ingresoAccion(), $datos)
            ->assertNotified(Notification::make()->danger()->title('No se guardó')->body('La fecha y hora no pueden ser futuras.'))
            ->assertActionMounted($this->ingresoAccion())
            ->assertSchemaStateSet(['ingreso_en' => '2026-12-11T10:00', 'procedencia' => 'estabilizacion']);

        $this->assertSame(0, Estadia::withoutGlobalScopes()->count());
    }

    public function test_doc27_ca20_un_egreso_rechazado_deja_la_ventana_abierta_con_lo_escrito(): void
    {
        $estadia = $this->activa();

        Livewire::test(Estadias::class)
            ->callAction($this->egresoAccion($estadia), ['egreso_en' => '2026-12-09T09:00', 'motivo_egreso' => 'egreso_voluntario'])
            ->assertNotified(Notification::make()->danger()->title('No se guardó')->body('La salida no puede ser anterior a la llegada.'))
            ->assertActionMounted($this->egresoAccion($estadia))
            ->assertSchemaStateSet(['egreso_en' => '2026-12-09T09:00']);

        $this->assertSame(Estadia::ACTIVA, $estadia->fresh()->estado);
    }

    public function test_doc27_egreso_se_guarda_y_el_aviso_de_capacidad_sale_al_ingresar(): void
    {
        $estadia = $this->activa();

        Livewire::test(Estadias::class)
            ->mountAction($this->egresoAccion($estadia))
            ->assertSchemaStateSet(['egreso_en' => null, 'motivo_egreso' => null])
            ->unmountAction()
            ->callAction($this->egresoAccion($estadia), ['egreso_en' => '2026-12-09T18:30', 'motivo_egreso' => 'egreso_voluntario'])
            ->assertNotified('Egreso registrado');
        $this->assertSame(Estadia::EGRESADA, $estadia->fresh()->estado);

        $this->sede->capacidades()->update(['capacidad' => 1]);
        Livewire::test(Estadias::class)
            ->callAction($this->ingresoAccion(), $this->datosDelFormulario(['ingreso_en' => '2026-12-09T19:00']))
            ->assertNotified(Notification::make()->warning()->title('Sede llena')->body('San Cristóbal quedó con 1 persona; su capacidad es 1.'));
    }

    public function test_doc27_ca22_solo_el_componente_de_la_sesion(): void
    {
        $propia = $this->activa();
        $ajena = $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)->create());

        Livewire::test(Estadias::class)
            ->assertCanSeeTableRecords([$propia])
            ->assertCanNotSeeTableRecords([$ajena]);
    }

    public function test_doc27_lectura_ve_la_lista_pero_no_las_acciones_y_edicion_si(): void
    {
        $estadia = $this->activa();

        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        Livewire::test(Estadias::class)
            ->assertCanSeeTableRecords([$estadia])
            ->assertActionHidden($this->ingresoAccion())
            ->assertActionHidden($this->egresoAccion($estadia));

        $this->como($this->edicion);
        Livewire::test(Estadias::class)
            ->assertActionVisible($this->ingresoAccion())
            ->assertActionVisible($this->egresoAccion($estadia));
    }

    public function test_doc27_registrar_egreso_no_se_ofrece_en_una_estadia_egresada(): void
    {
        $egresada = Estadia::factory()->en($this->basica)->egresada()->create();

        Livewire::test(Estadias::class)->assertActionHidden($this->egresoAccion($egresada));
    }

    public function test_doc27_ca02_abierto_desde_la_direccion_trae_a_la_persona_si_puede_ingresar(): void
    {
        $otraDependencia = UsuarioHc::factory()->create();

        Livewire::withQueryParams(['tableAction' => 'registrarIngreso', 'tableActionArguments' => ['usuario_hc' => $this->persona->id], 'actionComponent' => 'estadias'])
            ->test(Estadias::class)
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'registrarIngreso')
            ->assertSchemaStateSet(['usuario_hc_id' => $this->persona->id, 'ingreso_en' => null]);

        Livewire::withQueryParams(['tableAction' => 'registrarIngreso', 'tableActionArguments' => ['usuario_hc' => $otraDependencia->id], 'actionComponent' => 'estadias'])
            ->test(Estadias::class)
            ->call('mountDefaultActions')
            ->assertSchemaStateSet(['usuario_hc_id' => null]);
    }

    public function test_doc27_la_pagina_pinta_la_tabla_dentro_de_documenta(): void
    {
        $this->activa();

        $this->get(route('ingresos-egresos.index'))->assertOk()->assertSee('Ingresos y egresos')->assertSeeLivewire(Estadias::class);
    }

    private function datosDelFormulario(array $cambios = []): array
    {
        return $cambios + [
            'usuario_hc_id' => $this->persona->id,
            'sede_id' => $this->sede->id,
            'ingreso_en' => '2026-12-09T10:00',
            'procedencia' => 'estabilizacion',
        ];
    }
}
