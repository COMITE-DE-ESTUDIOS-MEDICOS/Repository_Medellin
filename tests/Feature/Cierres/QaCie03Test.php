<?php

namespace Tests\Feature\Cierres;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Cierre;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Notifications\CierreDePeriodo;
use App\Services\CierresDePeriodo;
use App\Services\ContextoDependencia;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** QA de DOC-30 (CIE-03): busca fallos en reabrir, Desactualizado y avisos. No corrige código de la app. */
class QaCie03Test extends TestCase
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
        $this->lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->como($this->coordinacion);
    }

    private function reabrir(Cierre $cierre, string $motivo = 'Faltaba un egreso'): Cierre
    {
        return app(CierresDePeriodo::class)->reabrir($cierre->id, $motivo);
    }

    private function avisos(User $usuario): Collection
    {
        return $usuario->notifications()->where('type', CierreDePeriodo::class)->get()->pluck('data.mensaje');
    }

    /** Solo los avisos de Desactualizado (los de reapertura empiezan por el nombre de quien reabrió). */
    private function desactualizados(User $usuario): Collection
    {
        return $this->avisos($usuario)->filter(fn (string $m) => str_contains($m, 'Cambió'))->values();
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

    private function inactivo(User $usuario): User
    {
        $usuario->forceFill(['activo' => false])->save();

        return $usuario;
    }

    public function test_qa_cie03_coordinacion_de_otro_componente_no_reabre_el_cierre(): void
    {
        $estabilizacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion);
        $this->como($estabilizacion, $this->estabilizacion);

        $this->expectException(ModelNotFoundException::class);
        try {
            $this->reabrir($this->diciembre);
        } finally {
            $this->assertNull(Cierre::withoutGlobalScopes()->find($this->diciembre->id)->reabierto_en);
            $this->assertSame(0, Auditoria::withoutGlobalScopes()->where('accion', AccionAuditoria::CierreReabierto->value)->count());
        }
    }

    public function test_qa_cie03_coordinacion_de_otra_dependencia_no_reabre_el_cierre(): void
    {
        $otra = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $otra->id, 'nombre' => 'Calle', 'slug' => 'calle', 'modulos' => ['ingresos_egresos']]);
        $usuario = $this->usuarioCon(RolDependencia::Coordinacion, $otra, $calle);
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($otra);
        $contexto->establecerComponente($calle);
        $this->actingAs($usuario);

        $this->expectException(ModelNotFoundException::class);
        $this->reabrir($this->diciembre);
    }

    public function test_qa_cie03_lectura_y_edicion_no_reabren(): void
    {
        foreach ([RolDependencia::Lectura, RolDependencia::Edicion] as $rol) {
            $this->como($this->usuarioCon($rol, $this->dependencia, $this->basica));
            try {
                $this->reabrir($this->diciembre);
                $this->fail("{$rol->value} reabrió el cierre.");
            } catch (AuthorizationException) {
                // esperado
            }
        }
        $this->assertNull(Cierre::find($this->diciembre->id)->reabierto_en);
        $this->assertCount(0, $this->avisos($this->lider));
    }

    public function test_qa_cie03_motivo_de_501_se_rechaza_y_de_500_con_espacios_y_tildes_se_acepta(): void
    {
        try {
            $this->reabrir($this->diciembre, str_repeat('ñ', 501));
            $this->fail('501 caracteres no se rechazó.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('motivo', $e->errors());
        }

        $cierre = $this->reabrir($this->diciembre, '  '.str_repeat('ñ', 500).'  ');
        $this->assertSame(str_repeat('ñ', 500), Cierre::find($cierre->id)->motivo_reapertura);
    }

    public function test_qa_cie03_un_fallo_despues_de_marcar_no_deja_marcas_ni_avisos(): void
    {
        $this->reabrir($this->diciembre);
        $activa = $this->estadia('2026-12-20 08:00');

        // La marca y el aviso se escriben antes de que falle la fecha de fallecimiento.
        try {
            $this->servicio()->registrarEgreso($activa->id, 0, ['egreso_en' => '2026-12-28T10:00',
                'motivo_egreso' => Estadia::MOTIVO_FALLECIMIENTO, 'fecha_fallecimiento' => '2099-01-01']);
            $this->fail('La fecha futura no se rechazó.');
        } catch (ValidationException) {
            // esperado
        }

        $this->assertNull(Cierre::find($this->diciembre->id)->desactualizado_en);
        $this->assertCount(0, $this->desactualizados($this->lider));
        $this->assertNull(Estadia::find($activa->id)->egreso_en);
    }

    public function test_qa_cie03_desactualizado_solo_va_a_coordinacion_activa_del_componente_y_al_lider_activo(): void
    {
        $this->reabrir($this->diciembre);
        $otraCoordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica);
        $coordEstabilizacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion);
        $edicion = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $coordInactiva = $this->inactivo($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
        $liderInactivo = $this->inactivo($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));

        $this->egresar($this->estadia('2026-12-20 08:00'), '2026-12-28T10:00');

        $this->assertCount(1, $this->desactualizados($otraCoordinacion));
        $this->assertCount(1, $this->desactualizados($this->lider));
        $this->assertCount(0, $this->desactualizados($this->coordinacion), 'quien hizo el cambio');
        $this->assertCount(0, $this->desactualizados($coordEstabilizacion), 'otro componente');
        $this->assertCount(0, $this->desactualizados($edicion), 'Edición');
        $this->assertCount(0, $this->desactualizados($lectura), 'Lectura');
        $this->assertCount(0, $this->desactualizados($coordInactiva), 'inactiva');
        $this->assertCount(0, $this->desactualizados($liderInactivo), 'líder inactivo');
    }

    public function test_qa_cie03_reabrir_avisa_solo_al_lider_activo_y_no_a_quien_reabre(): void
    {
        $liderInactivo = $this->inactivo($this->usuarioCon(RolDependencia::Administracion, $this->dependencia));
        $coordEstabilizacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion);

        $this->reabrir($this->diciembre);
        $this->assertCount(1, $this->avisos($this->lider));
        $this->assertCount(0, $this->avisos($liderInactivo));
        $this->assertCount(0, $this->avisos($coordEstabilizacion));
    }

    public function test_qa_cie03_el_lider_que_reabre_no_recibe_su_propio_aviso(): void
    {
        $this->como($this->lider);
        $this->reabrir($this->diciembre);

        $this->assertCount(0, $this->avisos($this->lider));
    }

    public function test_qa_cie03_un_cambio_que_toca_dos_periodos_reabiertos_los_marca_y_avisa_cada_uno_una_vez(): void
    {
        $enero = Cierre::factory()->en($this->sede)->create(['periodo' => '2027-01']);
        $this->reabrir($this->diciembre);
        $this->reabrir($enero, 'Otro motivo');
        $estadia = $this->estadia('2026-12-20 08:00', '2027-01-05 10:00');

        $this->servicio()->anular($estadia->id, 0, 'Error de digitación');

        $this->assertNotNull(Cierre::find($this->diciembre->id)->desactualizado_en);
        $this->assertNotNull(Cierre::find($enero->id)->desactualizado_en);
        $mensajes = $this->desactualizados($this->lider);
        $this->assertCount(2, $mensajes);
        $this->assertCount(1, $mensajes->filter(fn (string $m) => str_contains($m, 'diciembre de 2026')));
        $this->assertCount(1, $mensajes->filter(fn (string $m) => str_contains($m, 'enero de 2027')));
    }

    public function test_qa_cie03_cada_reapertura_avisa_una_vez_y_solo_marca_la_version_nueva(): void
    {
        $this->reabrir($this->diciembre);
        $this->egresar($this->estadia('2026-12-20 08:00'), '2026-12-28T10:00');
        $marcaV1 = Cierre::find($this->diciembre->id)->desactualizado_en;

        $v2 = Cierre::factory()->en($this->sede)->create(['version' => 2]);
        $this->reabrir($v2);
        $this->egresar($this->estadia('2026-12-21 08:00'), '2026-12-29T10:00');

        // Los dos avisos caen en el mismo segundo y las notificaciones (id uuid) no tienen desempate: se ordenan por texto.
        $mensajes = $this->desactualizados($this->lider)->sort()->values();
        $this->assertCount(2, $mensajes);
        $this->assertStringContainsString('el cierre v1 quedó desactualizado', $mensajes[0]);
        $this->assertStringContainsString('el cierre v2 quedó desactualizado', $mensajes[1]);
        $this->assertEquals($marcaV1, Cierre::find($this->diciembre->id)->desactualizado_en);
    }
}
