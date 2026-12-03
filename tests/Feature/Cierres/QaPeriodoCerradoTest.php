<?php

namespace Tests\Feature\Cierres;

use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Models\Cierre;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use Carbon\Carbon;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** QA de DOC-30 (CIE-02): pruebas que buscan lo que se rompe en el bloqueo por periodo cerrado. */
class QaPeriodoCerradoTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private const DICIEMBRE_SC = 'diciembre de 2026 de San Cristóbal está cerrado';

    private Cierre $diciembre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::parse('2027-01-10 15:00', 'America/Bogota'));
        $this->diciembre = Cierre::factory()->en($this->sede)->create();
        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
    }

    private function estadia(string $ingreso, ?string $egreso = null, ?Sede $sede = null, array $extra = []): Estadia
    {
        $sede ??= $this->sede;
        $persona = UsuarioHc::factory()->en($this->basica)->create();
        $datos = ['usuario_hc_id' => $persona->id, 'sede_id' => $sede->id, 'sede_nombre' => $sede->nombre,
            'ingreso_en' => $ingreso, 'procedencia' => 'estabilizacion', 'procedencia_texto' => 'Estabilización'] + $extra;
        $fabrica = Estadia::factory()->en($this->basica);

        return $egreso
            ? $fabrica->egresada()->create($datos + ['egreso_en' => $egreso])
            : $fabrica->activa()->create($datos);
    }

    private function reabrirDiciembreSc(): void
    {
        Cierre::withoutGlobalScopes()->whereKey($this->diciembre->id)->update(['reabierto_en' => now()]);
    }

    /** Un cierre de diciembre de otra sede del mismo componente. */
    private function sedeConDiciembreCerrado(string $nombre): Sede
    {
        $sede = Sede::factory()->en($this->basica)->create(['nombre' => $nombre]);
        Cierre::factory()->en($sede)->create();

        return $sede;
    }

    public function test_doc30_ventana_registrar_ingreso_en_mes_cerrado_muestra_no_se_guardo_y_queda_abierta(): void
    {
        $persona = UsuarioHc::factory()->en($this->basica)->create();

        Livewire::test(Estadias::class)
            ->callAction(TestAction::make('registrarIngreso'), [
                'usuario_hc_id' => $persona->id, 'sede_id' => $this->sede->id,
                'ingreso_en' => '2026-12-20T10:00', 'procedencia' => 'estabilizacion',
            ])
            ->assertNotified(Notification::make()->danger()->title('No se guardó')
                ->body('No se guardó: diciembre de 2026 de San Cristóbal está cerrado. Para cambiarlo, la coordinación tiene que reabrirlo.'))
            ->assertActionMounted('registrarIngreso');

        $this->assertSame(0, Estadia::withoutGlobalScopes()->where('usuario_hc_id', $persona->id)->count());
    }

    public function test_doc30_mensaje_de_mes_cerrado_usa_el_texto_de_la_spec(): void
    {
        // Spec §3: «No se guardó: diciembre de 2026 de San Cristóbal está cerrado. Para cambiarlo, la coordinación tiene que reabrirlo».
        $estadia = $this->estadia('2026-12-20 08:00');

        $this->assertRechazo(fn () => $this->servicio()->anular($estadia->id, 0, 'Error'), 'periodo',
            'No se guardó: diciembre de 2026 de San Cristóbal está cerrado. Para cambiarlo, la coordinación tiene que reabrirlo');
    }

    public function test_doc30_rechazo_no_deja_condiciones_a_medias(): void
    {
        $estadia = $this->estadia('2026-12-20 08:00');
        $estadia->respuestas()->create(['campo' => 'condiciones', 'fuente' => 'condiciones', 'opcion' => 'agitacion', 'texto' => 'Agitación o inquietud marcada']);

        $this->assertRechazo(fn () => $this->servicio()->corregirIngreso($estadia->id, 0, 'Cambio', [
            'ingreso_en' => '2026-12-21T08:00', 'condiciones' => ['consumo_activo'],
        ]), 'periodo', self::DICIEMBRE_SC);

        $this->assertSame(['agitacion'], $estadia->respuestas()->where('campo', 'condiciones')->pluck('opcion')->all());
    }

    public function test_doc30_cambiar_de_sede_abierta_a_cerrada_nombra_solo_la_cerrada(): void
    {
        // A (San Cristóbal) abierta en diciembre; B (Buenos Aires) cerrada en diciembre.
        $this->reabrirDiciembreSc();
        $b = $this->sedeConDiciembreCerrado('Buenos Aires');
        $estadia = $this->estadia('2026-12-05 10:00', '2026-12-10 10:00');

        $this->assertRechazo(fn () => $this->servicio()->corregirIngreso($estadia->id, 0, 'Cambio', ['sede_id' => $b->id]),
            'periodo', 'diciembre de 2026 de Buenos Aires está cerrado');
        $this->assertSame($this->sede->id, Estadia::withoutGlobalScopes()->find($estadia->id)->sede_id);
    }

    public function test_doc30_cierres_de_otra_sede_y_de_otro_componente_no_bloquean(): void
    {
        // Diciembre de San Cristóbal reabierto; hay diciembre cerrado en otra sede de Básica y en una sede de Estabilización.
        $this->reabrirDiciembreSc();
        $this->sedeConDiciembreCerrado('Buenos Aires');
        $sedeEstabilizacion = $this->dentroDe($this->estabilizacion, fn () => Sede::factory()->en($this->estabilizacion)->create(['nombre' => 'Otra']));
        $this->dentroDe($this->estabilizacion, fn () => Cierre::factory()->en($sedeEstabilizacion)->create());

        $estadia = $this->servicio()->registrarIngreso([
            'usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id, 'sede_id' => $this->sede->id,
            'ingreso_en' => '2026-12-20T10:00', 'procedencia' => 'estabilizacion',
        ])[0];

        $this->assertSame($this->sede->id, $estadia->sede_id);
    }

    public function test_doc30_motivo_de_egreso_de_enero_de_quien_entro_en_diciembre_se_rechaza(): void
    {
        // Entró el 20 de diciembre y salió el 3 de enero: el motivo afecta a diciembre, que está cerrado.
        $estadia = $this->estadia('2026-12-20 08:00', '2027-01-03 10:00');

        $this->assertRechazo(fn () => $this->servicio()->corregirEgreso($estadia->id, 0, 'Cambio', ['motivo_egreso' => 'expulsion']),
            'periodo', self::DICIEMBRE_SC);
    }

    public function test_doc30_reabrir_un_egreso_de_enero_de_quien_entro_en_diciembre_se_acepta(): void
    {
        // Reabrir vuelve a poner a la persona dentro desde el 3 de enero: diciembre no cambia (spec §3).
        $estadia = $this->estadia('2026-12-20 08:00', '2027-01-03 10:00');

        [$reabierta] = $this->servicio()->reabrir($estadia->id, 0, 'Se registró la salida por error');

        $this->assertSame(Estadia::ACTIVA, $reabierta->estado);
    }

    public function test_doc30_corregir_ingreso_que_cruza_la_medianoche_de_fin_de_ano_se_rechaza_en_los_dos_sentidos(): void
    {
        $desdeEnero = $this->estadia('2027-01-01 00:00');
        $this->assertRechazo(fn () => $this->servicio()->corregirIngreso($desdeEnero->id, 0, 'Cambio', ['ingreso_en' => '2026-12-31T23:59']),
            'periodo', self::DICIEMBRE_SC);

        $desdeDiciembre = $this->estadia('2026-12-31 23:30');
        $this->assertRechazo(fn () => $this->servicio()->corregirIngreso($desdeDiciembre->id, 0, 'Cambio', ['ingreso_en' => '2027-01-01T00:00']),
            'periodo', self::DICIEMBRE_SC);
    }

    public function test_doc30_anular_una_fallecida_en_mes_cerrado_no_cambia_su_ficha(): void
    {
        $estadia = $this->estadia('2026-12-20 08:00', '2026-12-25 12:00', null,
            ['motivo_egreso' => Estadia::MOTIVO_FALLECIMIENTO, 'motivo_egreso_texto' => 'Fallecimiento']);
        $persona = UsuarioHc::withoutGlobalScopes()->find($estadia->usuario_hc_id);
        $persona->forceFill(['estado_vital' => UsuarioHc::FALLECIDA])->save();

        $this->assertRechazo(fn () => $this->servicio()->anular($estadia->id, 0, 'Error', true), 'periodo', self::DICIEMBRE_SC);

        $this->assertSame(UsuarioHc::FALLECIDA, UsuarioHc::withoutGlobalScopes()->find($persona->id)->estado_vital);
        $this->assertSame(Estadia::EGRESADA, Estadia::withoutGlobalScopes()->find($estadia->id)->estado);
    }

}
