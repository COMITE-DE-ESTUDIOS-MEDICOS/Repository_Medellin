<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** DOC-27 (IYE-04, plan D5): RegistroEstadias::registrarEgreso. */
class RegistrarEgresoTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private Estadia $estadia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        $this->estadia = Estadia::factory()->en($this->basica)->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'ingreso_en' => '2026-12-09 08:00',
        ]);
    }

    private function egresar(array $cambios = [], ?Estadia $estadia = null, int $revision = 0): Estadia
    {
        return $this->servicio()->registrarEgreso(($estadia ?? $this->estadia)->id, $revision, $cambios + [
            'egreso_en' => '2026-12-09T12:00',
            'motivo_egreso' => 'egreso_voluntario',
        ]);
    }

    private function estadiaDe(Estadia $estadia): Estadia
    {
        return Estadia::withoutGlobalScopes()->findOrFail($estadia->id);
    }

    public function test_doc27_ca11_el_egreso_deja_la_estadia_egresada_con_su_motivo_y_la_derivacion_no_crea_ingreso(): void
    {
        $egresada = $this->egresar([
            'motivo_egreso' => 'derivacion', 'destino' => 'albergue', 'observacion_egreso' => ' Va con su familia ',
        ]);

        $fila = $this->estadiaDe($this->estadia);
        $this->assertSame(Estadia::EGRESADA, $fila->estado);
        $this->assertNull($fila->activa_usuario_hc_id);
        $this->assertSame('2026-12-09 12:00', $fila->egreso_en->format('Y-m-d H:i'));
        $this->assertSame(['derivacion', 'Derivación a otro componente', 'albergue', 'Albergue'],
            [$fila->motivo_egreso, $fila->motivo_egreso_texto, $fila->destino, $fila->destino_texto]);
        $this->assertSame('Va con su familia', $fila->observacion_egreso);
        $this->assertSame($this->edicion->id, $fila->egreso_registrado_por);
        $this->assertNotNull($fila->egreso_registrado_en);
        $this->assertSame(1, $fila->revision);
        $this->assertSame(1, $egresada->revision);
        $this->assertSame(1, Estadia::withoutGlobalScopes()->count(), 'Derivar no crea el ingreso en el otro componente.');

        $auditoria = Auditoria::where('accion', AccionAuditoria::EstadiaEgreso->value)->sole();
        $this->assertSame($this->estadia->id, $auditoria->auditable_id);
        $this->assertSame(['motivo' => 'Derivación a otro componente'], $auditoria->datos);
    }

    public function test_doc27_ca10_el_destino_solo_se_pide_con_derivacion(): void
    {
        $this->assertRechazo(fn () => $this->egresar(['motivo_egreso' => 'derivacion']), 'destino', 'Elige el componente destino');
        $this->assertRechazo(fn () => $this->egresar(['motivo_egreso' => 'derivacion', 'destino' => 'inventado']), 'destino', 'ya no está disponible');
        $this->assertRechazo(fn () => $this->egresar(['destino' => 'albergue']), 'destino', 'solo se pide con «Derivación');

        $this->assertSame(Estadia::ACTIVA, $this->estadiaDe($this->estadia)->estado);
    }

    public function test_doc27_ca25_el_traslado_cierra_sin_crear_ingreso_y_el_ingreso_a_la_misma_hora_se_acepta(): void
    {
        $otraSede = Sede::factory()->en($this->basica)->create(['nombre' => 'Buenos Aires']);

        $this->egresar(['motivo_egreso' => 'traslado_sede', 'egreso_en' => '2026-12-09T12:00']);
        $this->assertSame(1, Estadia::withoutGlobalScopes()->count());

        [$nueva] = $this->ingresar(['sede_id' => $otraSede->id, 'ingreso_en' => '2026-12-09T12:00']);

        $this->assertSame('Buenos Aires', $nueva->sede_nombre);
        $this->assertSame(2, Estadia::withoutGlobalScopes()->count());
    }

    public function test_doc27_ca04_un_egreso_que_cruza_otra_estadia_se_rechaza_y_la_hora_exacta_se_acepta(): void
    {
        $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)->egresada()->create([
            'usuario_hc_id' => $this->persona->id, 'ingreso_en' => '2026-12-09 10:00', 'egreso_en' => '2026-12-09 11:00',
            'sede_nombre' => 'Sede Secreta',
        ]));

        try {
            $this->egresar(['egreso_en' => '2026-12-09T10:30']);
            $this->fail('Debió rechazarse.');
        } catch (ValidationException $e) {
            $mensaje = $e->errors()['egreso_en'][0];
        }
        $this->assertStringContainsString('de otro componente: Estabilización', $mensaje);
        $this->assertStringNotContainsString('Sede Secreta', $mensaje);

        $this->egresar(['egreso_en' => '2026-12-09T10:00']);
        $this->assertSame(Estadia::EGRESADA, $this->estadiaDe($this->estadia)->estado);
    }

    public function test_doc27_ca04_una_estadia_de_duracion_cero_dentro_de_otra_choca(): void
    {
        Estadia::factory()->en($this->basica)->egresada()->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'ingreso_en' => '2026-12-09 10:00', 'egreso_en' => '2026-12-09 10:00',
        ]);

        $this->assertRechazo(fn () => $this->egresar(['egreso_en' => '2026-12-09T11:00']), 'egreso_en', 'Se cruza');
    }

    public function test_doc27_ca05_salida_antes_de_la_llegada_futura_y_mes_para_edicion_se_rechazan(): void
    {
        $this->assertRechazo(fn () => $this->egresar(['egreso_en' => '2026-12-09T07:59']), 'egreso_en', 'anterior a la llegada');
        $this->assertRechazo(fn () => $this->egresar(['egreso_en' => '2026-12-10T15:01']), 'egreso_en', 'futuras');

        $vieja = Estadia::factory()->en($this->basica)->create([
            'usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id,
            'ingreso_en' => '2026-10-20 08:00',
        ]);
        $this->assertRechazo(fn () => $this->egresar(['egreso_en' => '2026-11-05T09:00'], $vieja), 'egreso_en', 'anteriores al 10/11/2026');
        $this->egresar(['egreso_en' => '2026-12-09T09:00'], $vieja);
        $this->assertSame(Estadia::EGRESADA, $this->estadiaDe($vieja)->estado, 'Solo cuenta la fecha del egreso, no la del ingreso.');

        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
        $coordinada = Estadia::factory()->en($this->basica)->create([
            'usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id,
            'ingreso_en' => '2026-10-20 08:00',
        ]);
        $this->egresar(['egreso_en' => '2026-11-05T09:00'], $coordinada);
        $this->assertSame(Estadia::EGRESADA, $this->estadiaDe($coordinada)->estado);
    }

    public function test_doc27_ca05_salida_igual_a_la_llegada_dura_cero_y_se_acepta(): void
    {
        $this->egresar(['egreso_en' => '2026-12-09T08:00']);

        $this->assertSame(0, $this->estadiaDe($this->estadia)->dias);
    }

    public function test_doc27_ca08_un_segundo_egreso_o_con_revision_vieja_no_se_guarda(): void
    {
        $this->egresar();

        try {
            $this->egresar(['egreso_en' => '2026-12-09T13:00']);
            $this->fail('Ya está egresada.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('ya no está activa', $e->errors()['revision'][0]);
        }
        $this->assertSame('2026-12-09 12:00', $this->estadiaDe($this->estadia)->egreso_en->format('Y-m-d H:i'));

        $otra = Estadia::factory()->en($this->basica)->create([
            'usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id, 'ingreso_en' => '2026-12-09 08:00', 'revision' => 3,
        ]);
        $this->assertRechazo(fn () => $this->egresar([], $otra, 2), 'revision', 'Alguien guardó un cambio en esta estadía');
        $this->assertSame(3, $this->estadiaDe($otra)->revision);
        $this->egresar([], $otra, 3);
        $this->assertSame(4, $this->estadiaDe($otra)->revision);
        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::EstadiaEgreso->value)->where('auditable_id', $otra->id)->count());
    }

    public function test_doc27_ca17_el_egreso_por_fallecimiento_deja_fallecida_a_la_persona_sin_avisos(): void
    {
        Notification::fake();

        $this->egresar(['motivo_egreso' => 'fallecimiento', 'fecha_fallecimiento' => '2026-12-08']);

        $ficha = UsuarioHc::withoutGlobalScopes()->find($this->persona->id);
        $this->assertSame(UsuarioHc::FALLECIDA, $ficha->estado_vital);
        $this->assertSame('2026-12-08', $ficha->fecha_fallecimiento->format('Y-m-d'));
        $this->assertSame(Estadia::EGRESADA, $this->estadiaDe($this->estadia)->estado);

        $cambios = CambioUsuarioHc::where('usuario_hc_id', $this->persona->id)->get();
        $this->assertEqualsCanonicalizing(['estado_vital', 'fecha_fallecimiento'], $cambios->pluck('campo')->all());
        $this->assertSame('Egreso por fallecimiento en San Cristóbal (Ingresos y egresos)', $cambios->first()->motivo);
        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->count());

        Notification::assertNothingSent();
    }

    public function test_doc27_ca17_la_fecha_de_fallecimiento_es_independiente_y_puede_faltar(): void
    {
        $this->egresar(['motivo_egreso' => 'fallecimiento', 'egreso_en' => '2026-12-09T12:00']);

        $ficha = UsuarioHc::withoutGlobalScopes()->find($this->persona->id);
        $this->assertSame(UsuarioHc::FALLECIDA, $ficha->estado_vital);
        $this->assertNull($ficha->fecha_fallecimiento);
    }

    public function test_doc27_ca17_otro_motivo_no_toca_la_ficha(): void
    {
        $this->egresar();

        $this->assertSame(UsuarioHc::VIVA, UsuarioHc::withoutGlobalScopes()->find($this->persona->id)->estado_vital);
        $this->assertSame(0, CambioUsuarioHc::count());
    }

    public function test_doc27_ca20_si_falla_una_regla_no_se_guarda_nada_ni_sube_la_revision(): void
    {
        $this->assertRechazo(fn () => $this->egresar(['motivo_egreso' => 'fallecimiento', 'egreso_en' => '2026-12-11T09:00']), 'egreso_en', 'futuras');
        $this->assertRechazo(fn () => $this->egresar(['motivo_egreso' => null]), 'motivo_egreso', 'Elige el motivo de egreso');

        $fila = $this->estadiaDe($this->estadia);
        $this->assertSame([Estadia::ACTIVA, 0, null], [$fila->estado, $fila->revision, $fila->egreso_en]);
        $this->assertSame(UsuarioHc::VIVA, UsuarioHc::withoutGlobalScopes()->find($this->persona->id)->estado_vital);
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::EstadiaEgreso->value)->count());
    }

    public function test_doc27_ca33_un_motivo_retirado_no_se_ofrece_y_uno_renombrado_guarda_el_texto_nuevo(): void
    {
        config(['repositorio.ingresos_egresos.motivos_egreso.retiradas' => ['expulsion']]);
        $this->assertRechazo(fn () => $this->egresar(['motivo_egreso' => 'expulsion']), 'motivo_egreso', 'ya no está disponible');

        config(['repositorio.ingresos_egresos.motivos_egreso.opciones.egreso_voluntario' => 'Salida voluntaria']);
        $this->egresar();

        $this->assertSame('Salida voluntaria', $this->estadiaDe($this->estadia)->motivo_egreso_texto);
    }

    public function test_doc27_ca34_cuenta_desactivada_lectura_y_otro_componente_se_rechazan(): void
    {
        $this->edicion->forceFill(['activo' => false])->save();
        $this->assertRechazo(fn () => $this->egresar(), 'usuario', 'cuenta está desactivada');
        $this->edicion->forceFill(['activo' => true])->save();

        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        try {
            $this->egresar();
            $this->fail('Lectura no registra egresos.');
        } catch (AuthorizationException) {
        }

        $this->como($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        try {
            $this->egresar();
            $this->fail('La estadía es de otro componente.');
        } catch (ModelNotFoundException) {
        }

        $this->assertSame(Estadia::ACTIVA, $this->estadiaDe($this->estadia)->estado);
    }
}
