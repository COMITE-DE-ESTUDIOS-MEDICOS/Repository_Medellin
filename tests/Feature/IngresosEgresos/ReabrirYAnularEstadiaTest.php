<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioEstadia;
use App\Models\CambioUsuarioHc;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** DOC-27 (IYE-10, plan D5): RegistroEstadias::reabrir y anular. */
class ReabrirYAnularEstadiaTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private Estadia $estadia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
        $this->estadia = $this->egresada();
    }

    private function egresada(array $cambios = [], ?UsuarioHc $persona = null, ?Sede $sede = null): Estadia
    {
        $sede ??= $this->sede;

        return Estadia::factory()->en($this->basica)->egresada()->create($cambios + [
            'usuario_hc_id' => ($persona ?? $this->persona)->id, 'sede_id' => $sede->id, 'sede_nombre' => $sede->nombre,
            'ingreso_en' => '2026-12-09 08:00', 'egreso_en' => '2026-12-09 12:00', 'observacion_egreso' => 'Salió por su cuenta',
        ]);
    }

    private function fila(?Estadia $estadia = null): Estadia
    {
        return Estadia::withoutGlobalScopes()->findOrFail(($estadia ?? $this->estadia)->id);
    }

    private function estadoVital(): string
    {
        return UsuarioHc::withoutGlobalScopes()->find($this->persona->id)->estado_vital;
    }

    private function reabrir(?Estadia $estadia = null, string $motivo = 'Se registró la salida por error', ?bool $viva = null): array
    {
        return $this->servicio()->reabrir(($estadia ?? $this->estadia)->id, 0, $motivo, $viva);
    }

    private function anular(?Estadia $estadia = null, string $motivo = 'Registrada por error', ?bool $viva = null): Estadia
    {
        return $this->servicio()->anular(($estadia ?? $this->estadia)->id, 0, $motivo, $viva);
    }

    public function test_doc27_ca14_reabrir_conserva_el_egreso_y_se_bloquea_con_conflicto(): void
    {
        $this->assertRechazo(fn () => $this->reabrir(null, ' '), 'motivo', 'Escribe el motivo');

        [$estadia, $aviso] = $this->reabrir();

        $fila = $this->fila();
        $this->assertSame([Estadia::ACTIVA, $this->persona->id, null, null, 1], [$fila->estado, $fila->activa_usuario_hc_id, $fila->egreso_en, $fila->motivo_egreso, $fila->revision]);
        $this->assertNull($fila->egreso_registrado_en);
        $this->assertNull($aviso);

        $historial = CambioEstadia::where('accion', 'reabrir')->pluck('antes', 'campo');
        $this->assertSame('09/12/2026 12:00 p. m.', $historial['egreso_en']);
        $this->assertSame('Egreso voluntario', $historial['motivo_egreso']);
        $this->assertSame('Salió por su cuenta', $historial['observacion_egreso']);
        $this->assertArrayHasKey('egreso_registrado_en', $historial->all());
        $this->assertSame(['Se registró la salida por error'], CambioEstadia::pluck('motivo')->unique()->values()->all());

        $auditoria = Auditoria::where('accion', AccionAuditoria::EstadiaReabierta->value)->sole();
        $this->assertSame(['motivo' => 'Se registró la salida por error'], $auditoria->datos);

        // Una activa que ya existe, y un cruce: se bloquean diciendo cuál.
        $this->fila()->forceFill(['estado' => Estadia::EGRESADA, 'activa_usuario_hc_id' => null, 'egreso_en' => '2026-12-09 12:00'])->save();
        $otra = $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)->activa()->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'ingreso_en' => '2026-12-09 13:00',
        ]));
        $this->assertRechazo(fn () => $this->servicio()->reabrir($this->estadia->id, 1, 'x'), 'usuario_hc_id', 'ya tiene un ingreso activo en Estabilización');

        $this->dentroDe($this->estabilizacion, fn () => $otra->forceFill(['estado' => Estadia::EGRESADA, 'activa_usuario_hc_id' => null, 'egreso_en' => '2026-12-09 14:00'])->save());
        $this->assertRechazo(fn () => $this->servicio()->reabrir($this->estadia->id, 1, 'x'), 'motivo', 'otro componente: Estabilización');
        $this->assertSame(Estadia::EGRESADA, $this->fila()->estado);
        $this->assertSame(1, $this->fila()->revision);
    }

    public function test_doc27_ca14_el_aviso_de_capacidad_al_reabrir(): void
    {
        $this->sede->capacidades()->delete();
        $this->sede->capacidades()->create(['capacidad' => 1, 'vigente_desde' => '2026-01-01']);
        $otra = UsuarioHc::factory()->en($this->basica)->create();
        $this->egresada(['egreso_en' => null, 'estado' => Estadia::ACTIVA, 'activa_usuario_hc_id' => $otra->id, 'ingreso_en' => '2026-12-01 08:00'], $otra);

        [, $aviso] = $this->reabrir();

        $this->assertSame('San Cristóbal quedó con 2 personas; su capacidad es 1.', $aviso);
    }

    public function test_doc27_ca26_reabrir_en_una_sede_inactiva_se_rechaza(): void
    {
        $this->sede->forceFill(['activa' => false])->save();

        $this->assertRechazo(fn () => $this->reabrir(), 'sede_id', 'San Cristóbal está inactiva: actívala antes de reabrir');

        $this->assertSame([Estadia::EGRESADA, 0], [$this->fila()->estado, $this->fila()->revision]);
        $this->assertSame(0, CambioEstadia::count());
    }

    public function test_doc27_ca15_anular_una_activa_la_saca_de_activas_y_de_la_lista(): void
    {
        $otra = UsuarioHc::factory()->en($this->basica)->create();
        $activa = $this->egresada(['egreso_en' => null, 'estado' => Estadia::ACTIVA, 'activa_usuario_hc_id' => $otra->id], $otra);
        $this->assertRechazo(fn () => $this->anular($activa, ''), 'motivo', 'Escribe el motivo');

        $this->anular($activa);

        $fila = $this->fila($activa);
        $this->assertSame([Estadia::ANULADA, null, 'Registrada por error'], [$fila->estado, $fila->activa_usuario_hc_id, $fila->motivo_anulacion]);
        $this->assertNotNull($fila->anulada_en);
        $this->assertSame($fila->anulada_por, auth()->id());
        $this->assertSame(0, Estadia::where('estado', Estadia::ACTIVA)->count());
        $this->assertSame(0, Estadia::where('estado', '<>', Estadia::ANULADA)->whereKey($activa->id)->count());
        $this->assertSame(1, Estadia::where('estado', Estadia::ANULADA)->count());
        $this->assertSame(1, CambioEstadia::where(['accion' => 'anular', 'campo' => null, 'motivo' => 'Registrada por error'])->count());
        $this->assertSame(['motivo' => 'Registrada por error'], Auditoria::where('accion', AccionAuditoria::EstadiaAnulada->value)->sole()->datos);

        // La persona puede volver a ingresar y la anulada ya no se reabre ni se vuelve a anular.
        $this->ingresar(['usuario_hc_id' => $otra->id, 'ingreso_en' => '2026-12-10T10:00']);
        $this->assertRechazo(fn () => $this->anular($activa), 'revision', 'fue anulada');
        $this->assertRechazo(fn () => $this->reabrir($activa), 'revision', 'fue anulada');
    }

    public function test_doc27_ca16_edicion_y_coordinacion_de_otro_componente_no_reabren_ni_anulan(): void
    {
        $this->como($this->edicion);
        foreach ([fn () => $this->reabrir(), fn () => $this->anular()] as $accion) {
            try {
                $accion();
                $this->fail('Edición no reabre ni anula.');
            } catch (AuthorizationException) {
            }
        }

        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        foreach ([fn () => $this->reabrir(), fn () => $this->anular()] as $accion) {
            try {
                $accion();
                $this->fail('La estadía es de otro componente.');
            } catch (ModelNotFoundException) {
            }
        }

        $this->assertSame([Estadia::EGRESADA, 0], [$this->fila()->estado, $this->fila()->revision]);
        $this->assertSame(0, CambioEstadia::count());
    }

    public function test_doc27_ca17_reabrir_un_fallecimiento_pregunta_si_esta_viva(): void
    {
        Notification::fake();
        $estadia = $this->egresada(['motivo_egreso' => 'fallecimiento', 'motivo_egreso_texto' => 'Fallecimiento', 'ingreso_en' => '2026-12-09 13:00', 'egreso_en' => '2026-12-09 14:00']);
        $this->persona->forceFill(['estado_vital' => UsuarioHc::FALLECIDA])->save();

        $this->assertRechazo(fn () => $this->reabrir($estadia), 'persona_viva', 'Responde si la persona está viva');
        $this->assertRechazo(fn () => $this->reabrir($estadia, 'x', false), 'persona_viva', 'No se reabrió: el egreso es por fallecimiento y la persona no está viva');
        $this->assertSame([Estadia::EGRESADA, 0, UsuarioHc::FALLECIDA], [$this->fila($estadia)->estado, $this->fila($estadia)->revision, $this->estadoVital()]);

        $this->reabrir($estadia, 'Estaba viva', true);

        $this->assertSame([Estadia::ACTIVA, UsuarioHc::VIVA], [$this->fila($estadia)->estado, $this->estadoVital()]);
        $this->assertSame('Reabrió la estadía: Estaba viva', CambioUsuarioHc::where('campo', 'estado_vital')->sole()->motivo);
        Notification::assertNothingSent();
    }

    public function test_doc27_ca17_anular_un_fallecimiento_pregunta_si_esta_viva(): void
    {
        $estadia = $this->egresada(['motivo_egreso' => 'fallecimiento', 'motivo_egreso_texto' => 'Fallecimiento', 'ingreso_en' => '2026-12-09 13:00', 'egreso_en' => '2026-12-09 14:00']);
        $this->persona->forceFill(['estado_vital' => UsuarioHc::FALLECIDA])->save();

        $this->assertRechazo(fn () => $this->anular($estadia), 'persona_viva', 'Responde si la persona está viva');
        $this->assertRechazo(fn () => $this->anular($estadia, 'x', false), 'persona_viva', 'No se anuló: el egreso es por fallecimiento y la persona no está viva');
        $this->assertSame([Estadia::EGRESADA, UsuarioHc::FALLECIDA], [$this->fila($estadia)->estado, $this->estadoVital()]);

        $this->anular($estadia, 'Error de registro', true);

        $this->assertSame([Estadia::ANULADA, UsuarioHc::VIVA], [$this->fila($estadia)->estado, $this->estadoVital()]);
        $this->assertSame('Anuló la estadía: Error de registro', CambioUsuarioHc::where('campo', 'estado_vital')->sole()->motivo);
    }

    public function test_doc27_ca27_coordinacion_anula_una_egresada_y_quita_el_acceso_a_la_caracterizacion(): void
    {
        $estadia = $this->dentroDe($this->estabilizacion, function () {
            $sede = Sede::factory()->en($this->estabilizacion)->create(['nombre' => 'Sede E']);

            return Estadia::factory()->en($this->estabilizacion)->egresada()->create([
                'usuario_hc_id' => $this->persona->id, 'sede_id' => $sede->id, 'sede_nombre' => $sede->nombre,
                'ingreso_en' => '2026-12-01 08:00', 'egreso_en' => '2026-12-02 08:00',
            ]);
        });
        $this->assertTrue($this->persona->fresh()->conocidaPor($this->estabilizacion));

        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        $this->anular($estadia);

        $this->assertFalse(UsuarioHc::withoutGlobalScopes()->find($this->persona->id)->conocidaPor($this->estabilizacion));
        $this->assertTrue(UsuarioHc::withoutGlobalScopes()->find($this->persona->id)->conocidaPor($this->basica), 'El componente de registro la sigue conociendo.');
        $this->assertSame(Estadia::ANULADA, $this->fila($estadia)->estado);
        $this->assertSame('2026-12-02', $this->fila($estadia)->egreso_en->format('Y-m-d'), 'Nada se borra.');
    }

    public function test_doc27_ca32_otra_dependencia_da_no_encontrado_al_reabrir_y_anular(): void
    {
        $persona = UsuarioHc::factory()->create()->id;
        $ajena = Estadia::withoutEvents(fn () => Estadia::factory()->egresada()->create(['usuario_hc_id' => $persona, 'sede_id' => Sede::factory()->create()->id]));

        foreach ([fn () => $this->reabrir($ajena), fn () => $this->anular($ajena)] as $accion) {
            try {
                $accion();
                $this->fail('La estadía es de otra dependencia.');
            } catch (ModelNotFoundException) {
            }
        }

        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        foreach ([fn () => $this->reabrir(), fn () => $this->anular()] as $accion) {
            try {
                $accion();
                $this->fail('Lectura no reabre ni anula.');
            } catch (AuthorizationException) {
            }
        }

        $this->assertSame(0, CambioEstadia::count());
    }

    public function test_doc27_anular_guarda_la_etiqueta_legible_del_estado(): void
    {
        $this->anular();

        $fila = CambioEstadia::where('accion', 'anular')->sole();
        $this->assertSame(['Egresada', 'Anulada'], [$fila->antes, $fila->despues]);
    }

    public function test_doc27_el_motivo_de_mas_de_500_caracteres_se_rechaza(): void
    {
        $this->assertRechazo(fn () => $this->anular(null, str_repeat('a', 501)), 'motivo', '500 caracteres');
        $this->assertRechazo(fn () => $this->reabrir(null, str_repeat('a', 501)), 'motivo', '500 caracteres');
        $this->assertSame([Estadia::EGRESADA, 0], [$this->fila()->estado, $this->fila()->revision]);
    }
}
