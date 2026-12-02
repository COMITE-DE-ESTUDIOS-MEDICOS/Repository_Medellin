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
use Tests\TestCase;

/** DOC-27 (IYE-09, plan D5): RegistroEstadias::corregirIngreso y corregirEgreso. */
class CorregirEstadiaTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private Estadia $estadia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        $this->estadia = $this->estadia(['ingreso_en' => '2026-12-09 08:00', 'egreso_en' => '2026-12-09 12:00']);
    }

    /** Estadía egresada de la persona, con sus condiciones. */
    private function estadia(array $cambios = []): Estadia
    {
        $estadia = Estadia::factory()->en($this->basica)->egresada()->create($cambios + [
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
            'procedencia' => 'estabilizacion', 'procedencia_texto' => 'Estabilización',
        ]);
        $estadia->respuestas()->create(['campo' => 'condiciones', 'fuente' => 'condiciones', 'opcion' => 'agitacion', 'texto' => 'Agitación o inquietud marcada']);

        return $estadia;
    }

    private function fila(?Estadia $estadia = null): Estadia
    {
        return Estadia::withoutGlobalScopes()->findOrFail(($estadia ?? $this->estadia)->id);
    }

    private function corregirIngreso(array $datos, string $motivo = 'Error de digitación', ?Estadia $estadia = null, int $revision = 0): array
    {
        return $this->servicio()->corregirIngreso(($estadia ?? $this->estadia)->id, $revision, $motivo, $datos);
    }

    private function corregirEgreso(array $datos, string $motivo = 'Error de digitación', ?Estadia $estadia = null, int $revision = 0): Estadia
    {
        return $this->servicio()->corregirEgreso(($estadia ?? $this->estadia)->id, $revision, $motivo, $datos);
    }

    private function fichaDe(): UsuarioHc
    {
        return UsuarioHc::withoutGlobalScopes()->find($this->persona->id);
    }

    public function test_doc27_ca12_corregir_exige_motivo_y_deja_antes_y_despues_en_el_historial(): void
    {
        $this->assertRechazo(fn () => $this->corregirIngreso(['orientacion' => 'orientada'], '  '), 'motivo', 'Escribe el motivo');
        $this->assertRechazo(fn () => $this->corregirEgreso(['observacion_egreso' => 'x'], ''), 'motivo', 'Escribe el motivo');
        $this->assertSame(0, CambioEstadia::count());

        $creada = $this->fila()->created_at;
        $registrado = $this->fila()->egreso_registrado_por;
        $ingreso = $this->fila()->ingreso_en;
        $this->corregirIngreso(['orientacion' => 'orientada', 'procedencia' => 'albergue']);

        $fila = $this->fila();
        $this->assertSame('orientada', $fila->orientacion);
        $this->assertTrue($ingreso->equalTo($fila->ingreso_en), 'Completar un dato opcional no cambia la fecha real.');
        $this->assertTrue($creada->equalTo($fila->created_at));
        $this->assertSame(1, $fila->revision);

        $cambios = CambioEstadia::orderBy('id')->get();
        $this->assertEqualsCanonicalizing(['orientacion', 'procedencia'], $cambios->pluck('campo')->all());
        $procedencia = $cambios->firstWhere('campo', 'procedencia');
        $this->assertSame(['corregir_ingreso', 'estabilizacion', 'albergue', 'Estabilización', 'Albergue', 'Error de digitación', $this->edicion->id],
            [$procedencia->accion, $procedencia->codigo_antes, $procedencia->codigo_despues, $procedencia->antes, $procedencia->despues, $procedencia->motivo, $procedencia->user_id]);
        $this->assertNotNull($procedencia->created_at);
        $this->assertNull($cambios->firstWhere('campo', 'orientacion')->antes);

        $this->corregirEgreso(['egreso_en' => '2026-12-09T13:30', 'observacion_egreso' => 'Se fue'], 'Hora mal escrita', null, 1);
        $hora = CambioEstadia::where('campo', 'egreso_en')->sole();
        $this->assertSame(['corregir_egreso', '9/12/2026 12:00 p. m.', '9/12/2026 1:30 p. m.'], [$hora->accion, $this->sinCeros($hora->antes), $this->sinCeros($hora->despues)]);
        $this->assertSame('2026-12-09 13:30', $this->fila()->egreso_en->format('Y-m-d H:i'));
        $this->assertSame($registrado, $this->fila()->egreso_registrado_por, 'Quién registró el egreso no cambia al corregir.');
    }

    private function sinCeros(string $fecha): string
    {
        return ltrim($fecha, '0');
    }

    public function test_doc27_ca12_las_condiciones_salen_y_entran_con_su_fila_cada_una(): void
    {
        $this->corregirIngreso(['condiciones' => ['agitacion', 'consumo_activo']]);
        $this->corregirIngreso(['condiciones' => ['consumo_activo']], 'Otra', null, 1);

        $this->assertSame(['consumo_activo'], $this->estadia->respuestas()->pluck('opcion')->all());
        $this->assertSame(
            [[null, 'consumo_activo'], ['agitacion', null]],
            CambioEstadia::where('campo', 'condiciones')->orderBy('id')->get()->map(fn ($c) => [$c->codigo_antes, $c->codigo_despues])->all(),
        );
        $this->assertRechazo(fn () => $this->corregirIngreso(['condiciones' => ['no_valoradas', 'consumo_activo']], 'x', null, 2), 'condiciones', 'no se combinan');
    }

    public function test_doc27_ca12_sin_ningun_cambio_se_rechaza(): void
    {
        $this->assertRechazo(fn () => $this->corregirIngreso(['procedencia' => 'estabilizacion']), 'motivo', 'nada que corregir');
        $this->assertSame(0, $this->fila()->revision);
    }

    public function test_doc27_ca10_cambiar_el_motivo_quita_el_destino_y_queda_en_el_historial(): void
    {
        $this->estadia->forceFill(['motivo_egreso' => 'derivacion', 'motivo_egreso_texto' => 'Derivación a otro componente',
            'destino' => 'albergue', 'destino_texto' => 'Albergue'])->save();

        $this->assertRechazo(fn () => $this->corregirEgreso(['motivo_egreso' => 'evasion', 'destino' => 'albergue']), 'destino', 'solo se pide con «Derivación');
        $this->corregirEgreso(['motivo_egreso' => 'evasion']);

        $fila = $this->fila();
        $this->assertNull($fila->destino);
        $this->assertNull($fila->destino_texto);
        $destino = CambioEstadia::where('campo', 'destino')->sole();
        $this->assertSame(['albergue', null, 'Albergue', null], [$destino->codigo_antes, $destino->codigo_despues, $destino->antes, $destino->despues]);
        $this->assertTrue(CambioEstadia::where('campo', 'motivo_egreso')->exists());

        $this->assertRechazo(fn () => $this->corregirEgreso(['motivo_egreso' => 'derivacion'], 'x', null, 1), 'destino', 'Elige el componente destino');
    }

    public function test_doc27_ca10_la_comuna_solo_con_calle_y_se_vacia_al_cambiar_la_procedencia(): void
    {
        $this->assertRechazo(fn () => $this->corregirIngreso(['comuna' => '1']), 'comuna', 'solo se pide con la procedencia');

        $this->corregirIngreso(['procedencia' => 'intervencion_calle', 'comuna' => '1']);
        $this->assertSame('1', $this->fila()->comuna);

        $this->corregirIngreso(['procedencia' => 'albergue'], 'Cambió', null, 1);
        $this->assertNull($this->fila()->comuna);
        $this->assertTrue(CambioEstadia::where('campo', 'comuna')->whereNull('codigo_despues')->exists());
    }

    public function test_doc27_ca13_el_segundo_guardado_se_rechaza_con_aviso(): void
    {
        $this->corregirIngreso(['orientacion' => 'orientada']);

        $this->assertRechazo(fn () => $this->corregirIngreso(['orientacion' => 'desorientada']), 'revision', 'Alguien guardó un cambio');
        $this->assertRechazo(fn () => $this->corregirEgreso(['observacion_egreso' => 'x']), 'revision', 'Alguien guardó un cambio');
        $this->assertSame('orientada', $this->fila()->orientacion);
        $this->assertSame(1, $this->fila()->revision);
    }

    public function test_doc27_ca17_corregir_a_fallecimiento_deja_fallecida_y_la_fecha_de_la_ficha_es_independiente(): void
    {
        $this->corregirEgreso(['motivo_egreso' => 'fallecimiento', 'fecha_fallecimiento' => '2026-12-08']);

        $ficha = $this->fichaDe();
        $this->assertSame(UsuarioHc::FALLECIDA, $ficha->estado_vital);
        $this->assertSame('2026-12-08', $ficha->fecha_fallecimiento->format('Y-m-d'));
        $cambio = CambioUsuarioHc::where('usuario_hc_id', $this->persona->id)->where('campo', 'estado_vital')->sole();
        $this->assertSame('Corrección del egreso: Error de digitación', $cambio->motivo);

        // Cambiar la hora del egreso no mueve la fecha de fallecimiento.
        $this->corregirEgreso(['egreso_en' => '2026-12-09T14:00'], 'Hora', null, 1);
        $this->assertSame('2026-12-08', $this->fichaDe()->fecha_fallecimiento->format('Y-m-d'));

        // Mientras siga en Fallecimiento, la fecha de la ficha se edita (y se puede borrar).
        $this->corregirEgreso(['fecha_fallecimiento' => '2026-12-07'], 'Fecha', null, 2);
        $this->assertSame('2026-12-07', $this->fichaDe()->fecha_fallecimiento->format('Y-m-d'));
        $this->corregirEgreso(['fecha_fallecimiento' => null], 'Sin fecha', null, 3);
        $this->assertNull($this->fichaDe()->fecha_fallecimiento);
        $this->assertSame(UsuarioHc::FALLECIDA, $this->fichaDe()->estado_vital);
    }

    public function test_doc27_ca17_corregir_desde_fallecimiento_pregunta_si_esta_viva(): void
    {
        $this->corregirEgreso(['motivo_egreso' => 'fallecimiento']);

        $this->assertRechazo(fn () => $this->corregirEgreso(['motivo_egreso' => 'evasion'], 'x', null, 1), 'persona_viva', 'Responde si la persona está viva');
        $this->assertRechazo(fn () => $this->corregirEgreso(['motivo_egreso' => 'evasion', 'persona_viva' => false], 'x', null, 1), 'persona_viva', 'el egreso es por fallecimiento y la persona no está viva');
        $this->assertSame('fallecimiento', $this->fila()->motivo_egreso);
        $this->assertSame(UsuarioHc::FALLECIDA, $this->fichaDe()->estado_vital);

        $this->corregirEgreso(['motivo_egreso' => 'evasion', 'persona_viva' => true], 'Estaba viva', null, 1);

        $this->assertSame('evasion', $this->fila()->motivo_egreso);
        $this->assertSame(UsuarioHc::VIVA, $this->fichaDe()->estado_vital);
        $this->assertNull($this->fichaDe()->fecha_fallecimiento);
        $this->assertSame('Corrección del egreso: Estaba viva', CambioUsuarioHc::where('campo', 'estado_vital')->latest('id')->first()->motivo);
    }

    public function test_doc27_ca24_la_auditoria_lleva_campos_y_motivo_sin_valores(): void
    {
        $this->corregirIngreso(['observacion_ingreso' => 'Llegó con mucha lluvia', 'orientacion' => 'desorientada'], 'Faltaba la observación');

        $registro = Auditoria::where('accion', AccionAuditoria::EstadiaCorregida->value)->sole();
        $this->assertSame($this->estadia->id, $registro->auditable_id);
        $this->assertEqualsCanonicalizing(['observación del ingreso', 'orientación'], $registro->datos['campos']);
        $this->assertSame('Faltaba la observación', $registro->datos['motivo']);
        $this->assertStringNotContainsString('lluvia', json_encode($registro->datos).$registro->descripcion);
        $this->assertStringNotContainsString('desorientada', json_encode($registro->datos).$registro->descripcion);

        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
        $this->get(route('auditoria.index'))->assertOk()
            ->assertSee('Corrigió el ingreso de la estadía n.º '.$this->estadia->id)
            ->assertSee('orientación, observación del ingreso')
            ->assertSee('Faltaba la observación')
            ->assertDontSee('lluvia')
            ->assertDontSee('Desorientada');
    }

    public function test_doc27_ca28_edicion_no_corrige_una_fecha_de_hace_mas_de_un_mes(): void
    {
        // Límite el 10/12: desde el 10/11 a las 12:00 a. m.
        $vieja = $this->estadia(['ingreso_en' => '2026-10-20 08:00', 'egreso_en' => '2026-10-20 12:00', 'usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id]);

        // La fecha vieja es de hace más de un mes, aunque la nueva sea reciente.
        $this->assertRechazo(fn () => $this->corregirIngreso(['ingreso_en' => '2026-12-01T08:00', 'egreso_en' => null], 'x', $vieja), 'ingreso_en', 'Solo Coordinación');
        $this->assertRechazo(fn () => $this->corregirEgreso(['egreso_en' => '2026-12-01T12:00'], 'x', $vieja), 'egreso_en', 'Solo Coordinación');
        // Y la fecha nueva de hace más de un mes tampoco.
        $this->assertRechazo(fn () => $this->corregirIngreso(['ingreso_en' => '2026-11-09T23:59']), 'ingreso_en', 'Solo Coordinación');

        // Sin cambiar una fecha, el límite no aplica.
        $this->corregirIngreso(['observacion_ingreso' => 'Completada'], 'Dato', $vieja);
        $this->assertSame('Completada', $this->fila($vieja)->observacion_ingreso);

        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
        $this->corregirEgreso(['egreso_en' => '2026-10-20T14:00'], 'Coordinación corrige', $vieja, 1);
        $this->assertSame('2026-10-20 14:00', $this->fila($vieja)->egreso_en->format('Y-m-d H:i'));
    }

    public function test_doc27_ca28_ni_fecha_futura_ni_salida_antes_de_la_llegada_ni_cruce(): void
    {
        $this->assertRechazo(fn () => $this->corregirEgreso(['egreso_en' => '2026-12-11T09:00']), 'egreso_en', 'futuras');
        $this->assertRechazo(fn () => $this->corregirEgreso(['egreso_en' => '2026-12-09T07:00']), 'egreso_en', 'anterior a la llegada');
        $this->assertRechazo(fn () => $this->corregirIngreso(['ingreso_en' => '2026-12-09T13:00']), 'ingreso_en', 'posterior a la salida');

        $otra = $this->estadia(['ingreso_en' => '2026-12-09 12:00', 'egreso_en' => '2026-12-09 15:00']);
        $this->assertRechazo(fn () => $this->corregirEgreso(['egreso_en' => '2026-12-09T13:00']), 'egreso_en', 'Se cruza con otra estadía');
        $this->assertRechazo(fn () => $this->corregirIngreso(['ingreso_en' => '2026-12-09T11:00'], 'x', $otra), 'ingreso_en', 'Se cruza con otra estadía');
        // Salir a la hora exacta en que llega la otra pasa (CA-25).
        $this->corregirEgreso(['egreso_en' => '2026-12-09T12:00', 'observacion_egreso' => 'ok']);
        $this->assertSame(0, CambioEstadia::where('campo', 'egreso_en')->count());
    }

    public function test_doc27_ca12_cambiar_de_sede_bloquea_la_nueva_exige_que_este_activa_y_avisa_la_capacidad(): void
    {
        $inactiva = Sede::factory()->en($this->basica)->inactiva()->create(['nombre' => 'Cerrada']);
        $nueva = Sede::factory()->en($this->basica)->create(['nombre' => 'La Candelaria']);
        $nueva->capacidades()->update(['capacidad' => 1]);

        $this->assertRechazo(fn () => $this->corregirIngreso(['sede_id' => $inactiva->id]), 'sede_id', 'inactiva');

        [$estadia, $aviso] = $this->corregirIngreso(['sede_id' => $nueva->id]);

        $this->assertSame('La Candelaria quedó con 1 persona; su capacidad es 1.', $aviso);
        $this->assertSame([$nueva->id, 'La Candelaria'], [$this->fila()->sede_id, $this->fila()->sede_nombre]);
        $cambio = CambioEstadia::where('campo', 'sede')->sole();
        $this->assertSame(['San Cristóbal', 'La Candelaria'], [$cambio->antes, $cambio->despues]);

        [, $sinAviso] = $this->corregirIngreso(['orientacion' => 'orientada'], 'x', null, 1);
        $this->assertNull($sinAviso);
    }

    public function test_doc27_ca33_opcion_renombrada_o_retirada_conserva_su_texto(): void
    {
        config([
            'repositorio.ingresos_egresos.componentes_hc.retiradas' => ['estabilizacion'],
            'repositorio.ingresos_egresos.motivos_egreso.retiradas' => ['egreso_voluntario'],
            'repositorio.ingresos_egresos.condiciones.retiradas' => ['agitacion'],
            'repositorio.ingresos_egresos.condiciones.opciones.agitacion' => 'Agitación renombrada',
        ]);

        // Lo retirado que la estadía ya tiene se acepta, sin cambiarlo ni tocar su texto.
        $this->corregirIngreso(['procedencia' => 'estabilizacion', 'condiciones' => ['agitacion', 'consumo_activo'], 'orientacion' => 'orientada']);
        $this->corregirEgreso(['motivo_egreso' => 'egreso_voluntario', 'observacion_egreso' => 'Nota'], 'x', null, 1);

        $fila = $this->fila();
        $this->assertSame(['Estabilización', 'Egreso voluntario'], [$fila->procedencia_texto, $fila->motivo_egreso_texto]);
        $this->assertSame('Agitación o inquietud marcada', $this->estadia->respuestas()->where('opcion', 'agitacion')->value('texto'));
        $this->assertSame(['orientacion'], CambioEstadia::where('accion', 'corregir_ingreso')->where('campo', '<>', 'condiciones')->pluck('campo')->all());

        // Lo retirado no se ofrece como opción nueva.
        $otra = $this->estadia(['ingreso_en' => '2026-12-08 08:00', 'egreso_en' => '2026-12-08 12:00', 'procedencia' => 'albergue', 'motivo_egreso' => 'evasion', 'motivo_egreso_texto' => 'Evasión']);
        $this->assertRechazo(fn () => $this->corregirIngreso(['procedencia' => 'estabilizacion'], 'x', $otra), 'procedencia', 'ya no está disponible');
        $this->assertRechazo(fn () => $this->corregirEgreso(['motivo_egreso' => 'egreso_voluntario'], 'x', $otra), 'motivo_egreso', 'ya no está disponible');
    }

    public function test_doc27_ca32_otra_dependencia_da_no_encontrado_lectura_y_anulada_se_rechazan(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        foreach ([
            fn () => $this->corregirIngreso(['orientacion' => 'orientada']),
            fn () => $this->corregirEgreso(['observacion_egreso' => 'x']),
        ] as $accion) {
            try {
                $accion();
                $this->fail('Lectura no corrige.');
            } catch (AuthorizationException) {
            }
        }

        $this->como($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        try {
            $this->corregirIngreso(['orientacion' => 'orientada']);
            $this->fail('La estadía es de otro componente.');
        } catch (ModelNotFoundException) {
        }

        $this->como($this->edicion);
        $this->estadia->forceFill(['estado' => Estadia::ANULADA])->save();
        $this->assertRechazo(fn () => $this->corregirEgreso(['observacion_egreso' => 'x']), 'revision', 'fue anulada');

        $this->assertSame(0, CambioEstadia::count());
        $this->assertSame(0, $this->fila()->revision);
    }

    public function test_doc27_ca32_una_estadia_de_otra_dependencia_da_no_encontrado(): void
    {
        $persona = UsuarioHc::factory()->create()->id;
        $ajena = Estadia::withoutEvents(fn () => Estadia::factory()->egresada()->create(['usuario_hc_id' => $persona, 'sede_id' => Sede::factory()->create()->id]));
        $this->expectException(ModelNotFoundException::class);
        $this->corregirIngreso(['orientacion' => 'orientada'], 'x', $ajena);
    }

    public function test_doc27_ca12_el_egreso_solo_se_corrige_en_una_estadia_egresada(): void
    {
        $activa = Estadia::factory()->en($this->basica)->create([
            'usuario_hc_id' => UsuarioHc::factory()->en($this->basica)->create()->id, 'sede_id' => $this->sede->id,
        ]);

        $this->assertRechazo(fn () => $this->corregirEgreso(['observacion_egreso' => 'x'], 'x', $activa), 'egreso_en', 'todavía no tiene egreso');
        // Una activa sí corrige su ingreso.
        $this->corregirIngreso(['orientacion' => 'orientada'], 'x', $activa);
        $this->assertSame(Estadia::ACTIVA, $this->fila($activa)->estado);
    }
}
