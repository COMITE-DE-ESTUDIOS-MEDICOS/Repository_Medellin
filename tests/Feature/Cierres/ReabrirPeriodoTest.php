<?php

namespace Tests\Feature\Cierres;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Cierre;
use App\Models\Estadia;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Notifications\CierreDePeriodo;
use App\Services\CierresDePeriodo;
use Carbon\Carbon;
use Database\Factories\CierreFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-30 (CIE-03, plan D5): reabrir un periodo, marca de Desactualizado y avisos por la campana. */
class ReabrirPeriodoTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private User $coordinacion;

    private User $lider;

    private Cierre $diciembre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::parse('2027-01-10 15:00', 'America/Bogota'));
        $this->diciembre = Cierre::factory()->en($this->sede)->create();
        $this->coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);
        $this->lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia); // sin componente: lo elige por sesión
        $this->como($this->coordinacion);
    }

    private function reabrir(?Cierre $cierre = null, string $motivo = 'Faltaba un egreso'): Cierre
    {
        return app(CierresDePeriodo::class)->reabrir(($cierre ?? $this->diciembre)->id, $motivo);
    }

    /** Avisos de cierres que recibió alguien, con el mensaje. */
    private function avisos(User $usuario): Collection
    {
        return $usuario->notifications()->where('type', CierreDePeriodo::class)->get()->pluck('data.mensaje');
    }

    private function estadia(string $ingreso, ?string $egreso = null): Estadia
    {
        $datos = ['usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id, 'sede_id' => $this->sede->id,
            'sede_nombre' => $this->sede->nombre, 'ingreso_en' => $ingreso, 'procedencia' => 'estabilizacion', 'procedencia_texto' => 'Estabilización'];
        $fabrica = Estadia::factory()->en($this->basica);

        return $egreso ? $fabrica->egresada()->create($datos + ['egreso_en' => $egreso]) : $fabrica->activa()->create($datos);
    }

    private function egresar(Estadia $estadia, string $egreso): void
    {
        $this->servicio()->registrarEgreso($estadia->id, 0, ['egreso_en' => $egreso, 'motivo_egreso' => 'evasion']);
    }

    public function test_doc30_ca17_reabrir_exige_motivo_conserva_la_version_y_avisa_al_lider(): void
    {
        $original = Cierre::find($this->diciembre->id)->getAttributes();

        foreach (['', '   ', str_repeat('a', 501)] as $malo) {
            $this->assertRechazo(fn () => $this->reabrir(motivo: $malo), 'motivo', 'motivo');
        }
        $this->assertNull(Cierre::find($this->diciembre->id)->reabierto_en);

        $cierre = $this->reabrir(motivo: '  Faltaba un egreso  ');

        $this->assertNotNull($cierre->reabierto_en);
        $this->assertSame($this->coordinacion->id, $cierre->reabierto_por);
        $this->assertSame('Faltaba un egreso', $cierre->motivo_reapertura);
        // La versión se conserva: mismo archivo, versión y estado Vigente.
        $despues = Cierre::find($this->diciembre->id)->getAttributes();
        foreach (['version', 'ruta', 'tamano', 'periodo', 'desactualizado_en'] as $campo) {
            $this->assertSame($original[$campo], $despues[$campo], $campo);
        }
        $this->assertSame(CierreFactory::BYTES, Storage::disk(config('repositorio.disco'))->get($cierre->ruta));

        // Aviso al coordinador líder, con url relativa; no a quien reabrió.
        $this->assertSame([$this->coordinacion->name.' reabrió diciembre de 2026 de San Cristóbal: Faltaba un egreso'], $this->avisos($this->lider)->all());
        $this->assertSame(route('ingresos-egresos.cierres', [], false), $this->lider->notifications()->first()->data['url']);
        $this->assertCount(0, $this->avisos($this->coordinacion));
    }

    public function test_doc30_ca17_un_doble_envio_no_reabre_dos_veces_y_edicion_no_puede(): void
    {
        $this->reabrir();
        $this->assertRechazo(fn () => $this->reabrir(), 'periodo', 'Este cierre ya se reabrió');
        $this->assertCount(1, $this->avisos($this->lider));

        $noviembre = Cierre::factory()->en($this->sede)->create(['periodo' => '2026-11']);
        $this->como($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica));
        $this->expectException(AuthorizationException::class);
        $this->reabrir($noviembre);
    }

    public function test_doc30_ca18_el_primer_cambio_tras_reabrir_desactualiza_y_avisa_una_sola_vez(): void
    {
        $v1 = $this->diciembre;
        $this->reabrir($v1);
        $v2 = Cierre::factory()->en($this->sede)->reabierto()->create(['version' => 2]);
        $otraCoordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);
        $activa = $this->estadia('2026-12-20 08:00');
        $otra = $this->estadia('2026-12-21 08:00');

        $this->egresar($activa, '2026-12-28T10:00');

        foreach ([$v1, $v2] as $v) {
            $v = Cierre::find($v->id);
            $this->assertNotNull($v->desactualizado_en);
            $this->assertSame('registrar_egreso', $v->desactualizado_accion);
            $this->assertSame($activa->id, $v->desactualizado_estadia_id);
        }
        // Un solo aviso a Coordinación del componente y al líder; no a quien hizo el cambio (P-03).
        $mensaje = 'Cambió diciembre de 2026 de San Cristóbal después de cerrarlo: los cierres v1 y v2 quedaron desactualizados';
        $this->assertContains($mensaje, $this->avisos($this->lider));
        $this->assertSame([$mensaje], $this->avisos($otraCoordinacion)->all());
        $this->assertCount(0, $this->avisos($this->coordinacion));

        // Un segundo cambio no repite el aviso ni cambia la marca.
        $marca = Cierre::find($v1->id)->desactualizado_en;
        $this->egresar($otra, '2026-12-29T10:00');
        $this->assertCount(2, $this->avisos($this->lider)); // la reapertura y un solo «desactualizado»
        $this->assertCount(1, $this->avisos($otraCoordinacion));
        $this->assertEquals($marca, Cierre::find($v1->id)->desactualizado_en);
        $this->assertSame($activa->id, Cierre::find($v1->id)->desactualizado_estadia_id);
    }

    public function test_doc30_ca18_un_cambio_que_no_toca_el_periodo_no_marca_nada(): void
    {
        $this->reabrir();
        $enero = $this->estadia('2027-01-02 08:00');

        // Otro mes y un dato que no sale en el archivo: nada.
        $this->egresar($enero, '2027-01-05T10:00');
        $this->servicio()->corregirIngreso($enero->id, 1, 'Corrección', ['observacion_ingreso' => 'nota']);

        $this->assertNull(Cierre::find($this->diciembre->id)->desactualizado_en);
        $this->assertCount(1, $this->avisos($this->lider)); // solo la reapertura
    }

    public function test_doc30_ca18_un_cambio_rechazado_no_deja_marca_ni_aviso(): void
    {
        $this->reabrir();
        Cierre::factory()->en($this->sede)->create(['periodo' => '2027-01']);
        $activa = $this->estadia('2026-12-20 08:00');

        // Toca diciembre (reabierto) y enero (cerrado): se rechaza todo.
        $this->assertRechazo(fn () => $this->egresar($activa, '2026-12-28T10:00'), 'periodo', 'No se guardó');
        $this->assertRechazo(fn () => $this->servicio()->anular($activa->id, 0, 'Error'), 'periodo', 'enero de 2027 de San Cristóbal está cerrado');

        $this->assertNull(Cierre::find($this->diciembre->id)->desactualizado_en);
        $this->assertCount(1, $this->avisos($this->lider));
    }

    public function test_doc30_ca19_reabrir_sin_cambios_no_marca_nada(): void
    {
        $this->reabrir();

        $v = Cierre::find($this->diciembre->id);
        $this->assertNull($v->desactualizado_en);
        $this->assertNull($v->desactualizado_accion);
        $this->assertNull($v->desactualizado_estadia_id);
        $this->assertCount(1, $this->avisos($this->lider)); // solo el de la reapertura
    }

    public function test_doc30_ca23_reabrir_queda_en_la_auditoria_con_el_motivo(): void
    {
        $this->reabrir(motivo: 'Faltaba un egreso');

        $fila = Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::CierreReabierto->value)->sole();
        $this->assertSame($this->coordinacion->id, $fila->user_id);
        $this->assertSame($this->diciembre->id, (int) $fila->auditable_id);
        $this->assertSame($this->basica->id, (int) $fila->componente_id);
        $this->assertEquals(['sede' => 'San Cristóbal', 'mes' => '2026-12', 'version' => 1, 'motivo' => 'Faltaba un egreso'], $fila->datos);
        $this->assertNotNull($fila->created_at);

        // Un rechazo no audita.
        $this->assertRechazo(fn () => $this->reabrir(), 'periodo', 'ya se reabrió');
        $this->assertSame(1, Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::CierreReabierto->value)->count());
    }
}
