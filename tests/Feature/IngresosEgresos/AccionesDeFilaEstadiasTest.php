<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Models\CambioEstadia;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DOC-27 (IYE-09 e IYE-10): corregir, reabrir y anular desde la fila de la tabla.
 * Livewire::test no pasa por los middlewares: la dependencia y el componente los fija el trait.
 */
class AccionesDeFilaEstadiasTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    /** Reabrir y anular son de Coordinación en adelante. */
    private function comoCoordinacion(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
    }

    private function accion(string $nombre, Estadia $estadia): TestAction
    {
        return TestAction::make($nombre)->table($estadia);
    }

    private function estadia(string $estado = 'egresada', array $cambios = []): Estadia
    {
        return Estadia::factory()->en($this->basica)->{$estado}()->create($cambios + [
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
            'ingreso_en' => '2026-12-09 08:00', 'egreso_en' => $estado === 'egresada' ? '2026-12-09 12:00' : null,
        ]);
    }

    private function fallecida(): Estadia
    {
        $this->persona->forceFill(['estado_vital' => UsuarioHc::FALLECIDA])->save();

        return $this->estadia('egresada', ['motivo_egreso' => 'fallecimiento', 'motivo_egreso_texto' => 'Fallecimiento']);
    }

    private function fila(Estadia $estadia): Estadia
    {
        return Estadia::withoutGlobalScopes()->findOrFail($estadia->id);
    }

    public function test_doc27_ca12_corregir_ingreso_abre_con_lo_actual_y_guarda(): void
    {
        $estadia = $this->estadia('activa');
        $estadia->respuestas()->create(['campo' => 'condiciones', 'fuente' => 'condiciones', 'opcion' => 'agitacion', 'texto' => 'Agitación o inquietud marcada']);

        Livewire::test(Estadias::class)
            ->mountAction($this->accion('corregirIngreso', $estadia))
            ->assertSchemaStateSet(['revision' => 0, 'ingreso_en' => '2026-12-09T08:00', 'sede_id' => $this->sede->id, 'condiciones' => ['agitacion']])
            ->unmountAction()
            ->callAction($this->accion('corregirIngreso', $estadia), [
                'ingreso_en' => '2026-12-09T09:30', 'sede_id' => $this->sede->id, 'procedencia' => 'estabilizacion',
                'condiciones' => ['agitacion'], 'motivo' => 'La hora estaba mal',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Ingreso corregido');

        $this->assertSame('2026-12-09 09:30:00', $this->fila($estadia)->ingreso_en->format('Y-m-d H:i:s'));
        $this->assertSame('La hora estaba mal', CambioEstadia::where('campo', 'ingreso_en')->sole()->motivo);
    }

    public function test_doc27_ca12_corregir_exige_motivo(): void
    {
        $estadia = $this->estadia('activa');

        Livewire::test(Estadias::class)
            ->callAction($this->accion('corregirIngreso', $estadia), ['ingreso_en' => '2026-12-09T09:30', 'sede_id' => $this->sede->id, 'procedencia' => 'estabilizacion'])
            ->assertHasActionErrors(['motivo' => 'required']);
    }

    public function test_doc27_corregir_egreso_guarda_y_solo_se_ofrece_en_egresadas(): void
    {
        $egresada = $this->estadia();
        $activa = $this->estadia('activa', ['usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id]);

        Livewire::test(Estadias::class)
            ->assertActionHidden($this->accion('corregirEgreso', $activa))
            ->assertActionVisible($this->accion('corregirIngreso', $activa))
            ->mountAction($this->accion('corregirEgreso', $egresada))
            ->assertSchemaStateSet(['revision' => 0, 'egreso_en' => '2026-12-09T12:00', 'motivo_egreso' => 'egreso_voluntario'])
            ->unmountAction()
            ->callAction($this->accion('corregirEgreso', $egresada), ['egreso_en' => '2026-12-09T13:00', 'motivo_egreso' => 'egreso_voluntario', 'motivo' => 'Salió más tarde'])
            ->assertHasNoActionErrors()
            ->assertNotified('Egreso corregido');

        $this->assertSame('2026-12-09 13:00:00', $this->fila($egresada)->egreso_en->format('Y-m-d H:i:s'));
    }

    public function test_doc27_ca33_la_opcion_retirada_que_la_estadia_ya_tiene_sigue_en_el_selector(): void
    {
        config(['repositorio.ingresos_egresos.motivos_egreso.retiradas' => ['egreso_voluntario']]);
        $egresada = $this->estadia();

        Livewire::test(Estadias::class)
            ->mountAction($this->accion('corregirEgreso', $egresada))
            ->assertFormFieldExists('motivo_egreso', fn ($campo) => ($campo->getOptions()['egreso_voluntario'] ?? null) === 'Egreso voluntario (retirada)')
            ->unmountAction()
            ->callAction($this->accion('corregirEgreso', $egresada), ['egreso_en' => '2026-12-09T13:00', 'motivo_egreso' => 'egreso_voluntario', 'motivo' => 'Hora'])
            ->assertNotified('Egreso corregido');

        $this->assertSame('Egreso voluntario', $this->fila($egresada)->motivo_egreso_texto);
    }

    public function test_doc27_ca17_corregir_egreso_pregunta_si_esta_viva_solo_al_dejar_fallecimiento(): void
    {
        $fallecida = $this->fallecida();
        $normal = $this->estadia('egresada', ['usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id]);

        Livewire::test(Estadias::class)
            ->mountAction($this->accion('corregirEgreso', $fallecida))
            ->assertFormFieldHidden('persona_viva')
            ->fillForm(['motivo_egreso' => 'egreso_voluntario'])
            ->assertFormFieldVisible('persona_viva')
            ->unmountAction()
            ->mountAction($this->accion('corregirEgreso', $normal))
            ->fillForm(['motivo_egreso' => 'evasion'])
            ->assertFormFieldHidden('persona_viva')
            ->unmountAction()
            ->callAction($this->accion('corregirEgreso', $fallecida), ['egreso_en' => '2026-12-09T12:00', 'motivo_egreso' => 'egreso_voluntario', 'motivo' => 'Estaba viva'])
            ->assertHasActionErrors(['persona_viva' => 'required']);

        Livewire::test(Estadias::class)
            ->callAction($this->accion('corregirEgreso', $fallecida), ['egreso_en' => '2026-12-09T12:00', 'motivo_egreso' => 'egreso_voluntario', 'motivo' => 'Estaba viva', 'persona_viva' => 1])
            ->assertNotified('Egreso corregido');

        $this->assertSame(UsuarioHc::VIVA, UsuarioHc::withoutGlobalScopes()->find($this->persona->id)->estado_vital);
    }

    public function test_doc27_ca14_reabrir_pide_confirmacion_y_guarda(): void
    {
        $this->comoCoordinacion();
        $egresada = $this->estadia();

        Livewire::test(Estadias::class)
            ->mountAction($this->accion('reabrir', $egresada))
            ->assertSchemaStateSet(['revision' => 0])
            ->assertFormFieldHidden('persona_viva')
            ->unmountAction()
            ->callAction($this->accion('reabrir', $egresada), ['motivo' => 'Se registró la salida por error'])
            ->assertHasNoActionErrors()
            ->assertNotified('Estadía reabierta');

        $this->assertSame(Estadia::ACTIVA, $this->fila($egresada)->estado);
    }

    public function test_doc27_ca15_anular_guarda(): void
    {
        $this->comoCoordinacion();
        $activa = $this->estadia('activa');

        Livewire::test(Estadias::class)
            ->callAction($this->accion('anular', $activa), ['motivo' => 'Registrada por error'])
            ->assertHasNoActionErrors()
            ->assertNotified('Estadía anulada');

        $this->assertSame(Estadia::ANULADA, $this->fila($activa)->estado);
    }

    public function test_doc27_ca17_reabrir_y_anular_preguntan_si_esta_viva_solo_con_fallecimiento(): void
    {
        $this->comoCoordinacion();
        $fallecida = $this->fallecida();

        foreach (['reabrir', 'anular'] as $nombre) {
            Livewire::test(Estadias::class)
                ->mountAction($this->accion($nombre, $fallecida))
                ->assertFormFieldVisible('persona_viva');
        }

        Livewire::test(Estadias::class)
            ->callAction($this->accion('anular', $fallecida), ['motivo' => 'Error', 'persona_viva' => 0])
            ->assertHasNoActionErrors()
            ->assertNotified(Notification::make()->danger()->title('No se guardó')->body('No se anuló: el egreso es por fallecimiento y la persona no está viva.'));
        $this->assertSame(Estadia::EGRESADA, $this->fila($fallecida)->estado);

        Livewire::test(Estadias::class)
            ->callAction($this->accion('anular', $fallecida), ['motivo' => 'Error', 'persona_viva' => 1])
            ->assertNotified('Estadía anulada');
        $this->assertSame(UsuarioHc::VIVA, UsuarioHc::withoutGlobalScopes()->find($this->persona->id)->estado_vital);
    }

    public function test_doc27_ca20_un_error_del_servicio_avisa_y_no_guarda_nada(): void
    {
        $this->comoCoordinacion();
        $estadia = $this->estadia();

        Livewire::test(Estadias::class)
            ->callAction($this->accion('corregirEgreso', $estadia), ['egreso_en' => '2026-12-09T07:00', 'motivo_egreso' => 'egreso_voluntario', 'motivo' => 'Hora'])
            ->assertNotified(Notification::make()->danger()->title('No se guardó')->body('La salida no puede ser anterior a la llegada.'))
            ->assertActionMounted($this->accion('corregirEgreso', $estadia));

        $this->sede->update(['activa' => false]);
        Livewire::test(Estadias::class)
            ->callAction($this->accion('reabrir', $estadia), ['motivo' => 'Error'])
            ->assertNotified(Notification::make()->danger()->title('No se guardó')->body('San Cristóbal está inactiva: actívala antes de reabrir.'));

        $fila = $this->fila($estadia);
        $this->assertSame([Estadia::EGRESADA, 0], [$fila->estado, $fila->revision]);
        $this->assertSame(0, CambioEstadia::count());
    }

    public function test_doc27_ca13_el_segundo_guardado_se_rechaza_con_aviso(): void
    {
        $estadia = $this->estadia();

        Estadia::whereKey($estadia->id)->increment('revision');

        Livewire::test(Estadias::class)
            ->callAction($this->accion('corregirEgreso', $estadia), ['revision' => 0, 'egreso_en' => '2026-12-09T13:00', 'motivo_egreso' => 'egreso_voluntario', 'motivo' => 'Hora'])
            ->assertNotified(Notification::make()->danger()->title('No se guardó')->body('Alguien guardó un cambio en esta estadía mientras la tenías abierta. Recarga para ver cómo quedó.'));
    }

    public function test_doc27_ca32_las_acciones_se_ven_segun_rol_y_estado(): void
    {
        $egresada = $this->estadia();
        $activa = $this->estadia('activa', ['usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id]);
        $anulada = $this->estadia('anulada', ['usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id]);

        // Edición: corrige, pero no reabre ni anula.
        Livewire::test(Estadias::class)
            ->assertActionVisible($this->accion('corregirIngreso', $egresada))
            ->assertActionVisible($this->accion('corregirEgreso', $egresada))
            ->assertActionHidden($this->accion('reabrir', $egresada))
            ->assertActionHidden($this->accion('anular', $egresada))
            ->assertActionHidden($this->accion('anular', $activa));

        // Lectura: ninguna.
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        Livewire::test(Estadias::class)
            ->assertActionHidden($this->accion('corregirIngreso', $egresada))
            ->assertActionHidden($this->accion('corregirEgreso', $egresada));

        // Coordinación: todas, según el estado; una anulada no tiene ninguna.
        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
        Livewire::test(Estadias::class)
            ->assertActionVisible($this->accion('reabrir', $egresada))
            ->assertActionVisible($this->accion('anular', $egresada))
            ->assertActionVisible($this->accion('anular', $activa))
            ->assertActionHidden($this->accion('reabrir', $activa))
            ->filterTable('estado', Estadia::ANULADA)
            ->assertActionHidden($this->accion('corregirIngreso', $anulada))
            ->assertActionHidden($this->accion('anular', $anulada));
    }
}
