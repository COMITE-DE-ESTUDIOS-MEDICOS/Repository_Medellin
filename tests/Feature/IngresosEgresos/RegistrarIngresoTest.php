<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Componente;
use App\Models\Estadia;
use App\Models\RespuestaEstadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** DOC-27 (IYE-04, plan D5): RegistroEstadias::registrarIngreso. */
class RegistrarIngresoTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    /** Una estadía ya cerrada de la persona, en el componente que se quiera (por defecto Estabilización). */
    private function previa(string $ingreso, string $egreso, ?Componente $componente = null): Estadia
    {
        $componente ??= $this->estabilizacion;

        return $this->dentroDe($componente, fn () => Estadia::factory()->en($componente)->egresada()->create([
            'usuario_hc_id' => $this->persona->id, 'ingreso_en' => $ingreso, 'egreso_en' => $egreso,
        ]));
    }

    private function filas(): int
    {
        return Estadia::withoutGlobalScopes()->count();
    }

    public function test_doc27_ca02_el_ingreso_se_guarda_al_minuto_y_en_hora_de_colombia_con_cualquier_zona(): void
    {
        $zonaDelServidor = date_default_timezone_get();
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');

        try {
            [$estadia, $aviso] = $this->ingresar(['ingreso_en' => '2026-12-09T23:50:42', 'observacion_ingreso' => '  Llegó con frío ']);
        } finally {
            date_default_timezone_set($zonaDelServidor);
        }

        $this->assertNull($aviso);
        $this->assertSame('2026-12-09 23:50:00', DB::table('estadias')->value('ingreso_en'));
        $this->assertSame(Estadia::ACTIVA, $estadia->estado);
        $this->assertSame($this->basica->id, $estadia->componente_id);
        $this->assertSame($this->persona->id, $estadia->activa_usuario_hc_id);
        $this->assertSame($this->edicion->id, $estadia->registrado_por);
        $this->assertSame('San Cristóbal', $estadia->sede_nombre);
        $this->assertSame('Estabilización', $estadia->procedencia_texto);
        $this->assertSame('Llegó con frío', $estadia->observacion_ingreso);
    }

    public function test_doc27_ca03_activa_en_otro_componente_o_fallecida_no_ingresa_y_solo_dice_el_componente(): void
    {
        $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)
            ->create(['usuario_hc_id' => $this->persona->id, 'sede_nombre' => 'Sede Secreta']));

        try {
            $this->ingresar();
            $this->fail('Debió rechazarse.');
        } catch (ValidationException $e) {
            $mensaje = $e->errors()['usuario_hc_id'][0];
        }
        $this->assertSame('Esta persona ya tiene un ingreso activo en Estabilización.', $mensaje);

        $fallecida = UsuarioHc::factory()->en($this->basica)->create(['estado_vital' => UsuarioHc::FALLECIDA]);
        $this->assertRechazo(fn () => $this->ingresar(['usuario_hc_id' => $fallecida->id]), 'usuario_hc_id', 'fallecida');
        $this->assertSame(1, $this->filas());
    }

    public function test_doc27_ca04_la_hora_exacta_de_la_salida_anterior_se_acepta_y_un_minuto_antes_choca(): void
    {
        $this->previa('2026-12-08 08:00', '2026-12-09 10:00');

        $this->assertRechazo(fn () => $this->ingresar(['ingreso_en' => '2026-12-09T09:59']), 'ingreso_en', 'antes del egreso');

        [$estadia] = $this->ingresar(['ingreso_en' => '2026-12-09T10:00']);
        $this->assertSame('2026-12-09 10:00', $estadia->ingreso_en->format('Y-m-d H:i'));
    }

    public function test_doc27_ca29_ingreso_antes_del_ultimo_egreso_se_rechaza_y_dice_de_cual_si_es_del_componente(): void
    {
        $this->previa('2026-12-05 08:00', '2026-12-06 10:00', $this->basica);
        $this->previa('2026-12-07 08:00', '2026-12-08 10:00', $this->estabilizacion);

        $this->assertRechazo(fn () => $this->ingresar(['ingreso_en' => '2026-12-07T12:00']), 'ingreso_en', 'de otro componente: Estabilización');

        $otro = UsuarioHc::factory()->en($this->basica)->create();
        Estadia::factory()->en($this->basica)->egresada()->create([
            'usuario_hc_id' => $otro->id, 'sede_id' => $this->sede->id, 'ingreso_en' => '2026-12-05 08:00', 'egreso_en' => '2026-12-06 10:00',
        ]);
        $this->assertRechazo(fn () => $this->ingresar(['usuario_hc_id' => $otro->id, 'ingreso_en' => '2026-12-06T09:00']), 'ingreso_en', 'San Cristóbal');
    }

    public function test_doc27_ca29_una_estadia_anulada_no_cuenta(): void
    {
        Estadia::factory()->en($this->basica)->anulada()->create([
            'usuario_hc_id' => $this->persona->id, 'ingreso_en' => '2026-12-09 08:00', 'egreso_en' => '2026-12-09 20:00',
        ]);

        [$estadia] = $this->ingresar(['ingreso_en' => '2026-12-09T09:00']);

        $this->assertSame(Estadia::ACTIVA, $estadia->estado);
    }

    public function test_doc27_ca05_futuro_y_mes_para_edicion_se_rechazan_y_coordinacion_solo_pasa_del_mes(): void
    {
        $this->assertRechazo(fn () => $this->ingresar(['ingreso_en' => '2026-12-10T15:01']), 'ingreso_en', 'futuras');
        $this->assertRechazo(fn () => $this->ingresar(['ingreso_en' => '2026-11-09T23:59']), 'ingreso_en', 'anteriores al 10/11/2026');

        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->basica));
        $this->assertRechazo(fn () => $this->ingresar(['ingreso_en' => '2026-12-10T15:01']), 'ingreso_en', 'futuras');

        [$estadia] = $this->ingresar(['ingreso_en' => '2026-11-01T08:00']);
        $this->assertSame(Estadia::ACTIVA, $estadia->estado);
        $this->assertSame(1, $this->filas());
    }

    public function test_doc27_ca05_la_hora_de_ahora_se_acepta_aunque_el_reloj_lleve_segundos(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:00:45', 'America/Bogota'));

        [$estadia] = $this->ingresar(['ingreso_en' => '2026-12-10T15:00']);

        $this->assertSame('2026-12-10 15:00', $estadia->ingreso_en->format('Y-m-d H:i'));
    }

    public function test_doc27_ca06_el_mes_cuenta_el_dia_completo_y_el_ultimo_dia_del_mes_corto(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-31 12:00', 'America/Bogota'));
        $this->assertRechazo(fn () => $this->ingresar(['ingreso_en' => '2026-02-27T23:59']), 'ingreso_en', 'anteriores al 28/02/2026');
        $this->ingresar(['ingreso_en' => '2026-02-28T00:00']);

        Carbon::setTestNow(Carbon::parse('2026-11-03 09:00', 'America/Bogota'));
        $otro = UsuarioHc::factory()->en($this->basica)->create();
        $this->assertRechazo(fn () => $this->ingresar(['usuario_hc_id' => $otro->id, 'ingreso_en' => '2026-10-02T23:59']), 'ingreso_en', 'anteriores al 03/10/2026');
        [$estadia] = $this->ingresar(['usuario_hc_id' => $otro->id, 'ingreso_en' => '2026-10-03T00:00']);
        $this->assertSame('2026-10-03 00:00', $estadia->ingreso_en->format('Y-m-d H:i'));
    }

    public function test_doc27_ca07_la_capacidad_avisa_y_deja_guardar_sin_cambiarla(): void
    {
        $this->sede->capacidades()->update(['capacidad' => 3]);
        Estadia::factory()->en($this->basica)->count(2)->create(['sede_id' => $this->sede->id, 'ingreso_en' => '2026-12-08 08:00']);

        [$estadia, $aviso] = $this->ingresar();

        $this->assertSame('San Cristóbal quedó con 3 personas; su capacidad es 3.', $aviso);
        $this->assertSame(Estadia::ACTIVA, $estadia->estado);
        $this->assertSame(3, $this->sede->capacidadEn(Carbon::parse('2026-12-10')));

        $otra = UsuarioHc::factory()->en($this->basica)->create();
        [, $aviso] = $this->ingresar(['usuario_hc_id' => $otra->id]);
        $this->assertSame('San Cristóbal quedó con 4 personas; su capacidad es 3.', $aviso);
    }

    public function test_doc27_ca07_sin_aviso_bajo_la_capacidad_ni_antes_de_la_primera_capacidad(): void
    {
        [, $aviso] = $this->ingresar();
        $this->assertNull($aviso, 'Capacidad 20, una persona.');

        $this->sede->capacidades()->update(['capacidad' => 1, 'vigente_desde' => '2026-12-20']);
        $otra = UsuarioHc::factory()->en($this->basica)->create();
        [, $aviso] = $this->ingresar(['usuario_hc_id' => $otra->id]);
        $this->assertNull($aviso, 'PA-11: sin capacidad ese día no hay aviso.');
    }

    public function test_doc27_ca07_los_egresados_antes_del_ingreso_no_cuentan_en_la_ocupacion(): void
    {
        $this->sede->capacidades()->update(['capacidad' => 1]);
        Estadia::factory()->en($this->basica)->egresada()->create([
            'sede_id' => $this->sede->id, 'ingreso_en' => '2026-12-08 08:00', 'egreso_en' => '2026-12-09 09:00',
        ]);

        [, $aviso] = $this->ingresar();

        $this->assertSame('San Cristóbal quedó con 1 persona; su capacidad es 1.', $aviso);
    }

    public function test_doc27_ca08_dos_envios_crean_un_solo_ingreso(): void
    {
        $this->ingresar();

        $this->assertRechazo(fn () => $this->ingresar(), 'usuario_hc_id', 'ya tiene un ingreso activo en Básica');
        $this->assertSame(1, $this->filas());
    }

    public function test_doc27_ca08_si_otro_guardado_gana_la_carrera_el_indice_unico_da_el_mismo_mensaje(): void
    {
        Estadia::creating(function () {
            DB::table('estadias')->insert([
                'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id,
                'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => 'San Cristóbal',
                'estado' => 'activa', 'activa_usuario_hc_id' => $this->persona->id, 'ingreso_en' => '2026-12-09 08:00:00',
                'procedencia' => 'albergue', 'procedencia_texto' => 'Albergue',
            ]);
        });

        $this->assertRechazo(fn () => $this->ingresar(), 'usuario_hc_id', 'ya tiene un ingreso activo');
    }

    public function test_doc27_ca09_condiciones_excluyentes_no_se_combinan(): void
    {
        $this->assertRechazo(fn () => $this->ingresar(['condiciones' => ['no_valoradas', 'consumo_activo']]), 'condiciones', '«No valoradas»');
        $this->assertRechazo(fn () => $this->ingresar(['condiciones' => ['no_valoradas', 'sin_manifestaciones']]), 'condiciones', 'no se combinan');
        $this->assertSame(0, $this->filas());

        [$estadia] = $this->ingresar(['condiciones' => ['consumo_activo', 'agitacion', 'agitacion']]);
        $this->assertEqualsCanonicalizing(['consumo_activo', 'agitacion'], $estadia->respuestas()->pluck('opcion')->all());
        $this->assertSame('Consumo activo de sustancias', RespuestaEstadia::where('opcion', 'consumo_activo')->value('texto'));
    }

    public function test_doc27_ca10_la_comuna_solo_se_acepta_con_intervencion_calle(): void
    {
        $this->assertRechazo(fn () => $this->ingresar(['comuna' => '9']), 'comuna', 'Intervención calle');
        $this->assertRechazo(fn () => $this->ingresar(['procedencia' => 'intervencion_calle', 'comuna' => '999']), 'comuna', 'lista');

        [$estadia] = $this->ingresar(['procedencia' => 'intervencion_calle', 'comuna' => '9']);

        $this->assertSame(['9', 'Buenos Aires'], [$estadia->comuna, $estadia->comuna_texto]);
    }

    public function test_doc27_ca20_si_falla_una_regla_no_se_guarda_nada(): void
    {
        $this->assertRechazo(fn () => $this->ingresar(['procedencia' => null]), 'procedencia', 'Elige la procedencia');
        $this->assertRechazo(fn () => $this->ingresar(['ingreso_en' => '2026-12-11T10:00', 'condiciones' => ['agitacion']]), 'ingreso_en', 'futuras');

        $this->assertSame(0, $this->filas());
        $this->assertSame(0, RespuestaEstadia::count());
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::EstadiaIngreso->value)->count());
    }

    public function test_doc27_ca30_otro_componente_registra_el_ingreso_de_una_ficha_ajena_y_queda_auditado(): void
    {
        $ajena = UsuarioHc::factory()->en($this->estabilizacion)->create();

        [$estadia] = $this->ingresar(['usuario_hc_id' => $ajena->id]);
        $this->ingresar();

        $auditorias = Auditoria::where('accion', AccionAuditoria::EstadiaIngreso->value)->orderBy('id')->get();
        $this->assertCount(2, $auditorias);
        $this->assertStringContainsString('ficha creada por otro componente', $auditorias[0]->descripcion);
        $this->assertStringNotContainsString('otro componente', $auditorias[1]->descripcion);
        $this->assertSame($estadia->id, $auditorias[0]->auditable_id);
        $this->assertSame($this->basica->id, $auditorias[0]->componente_id);
        $this->assertSame(['sede' => 'San Cristóbal'], $auditorias[0]->datos);
    }

    public function test_doc27_ca33_una_opcion_retirada_no_se_ofrece_y_una_renombrada_guarda_el_texto_nuevo(): void
    {
        config(['repositorio.ingresos_egresos.condiciones.retiradas' => ['agitacion']]);
        $this->assertRechazo(fn () => $this->ingresar(['condiciones' => ['agitacion']]), 'condiciones', 'ya no está disponible');

        config(['repositorio.ingresos_egresos.componentes_hc.retiradas' => ['albergue']]);
        $this->assertRechazo(fn () => $this->ingresar(['procedencia' => 'albergue']), 'procedencia', 'ya no está disponible');

        config(['repositorio.ingresos_egresos.componentes_hc.opciones.atencion_basica' => 'Atención básica (nuevo nombre)']);
        [$estadia] = $this->ingresar(['procedencia' => 'atencion_basica']);

        $this->assertSame('Atención básica (nuevo nombre)', $estadia->procedencia_texto);
    }

    public function test_doc27_ca34_cambios_entre_abrir_y_guardar_rechazan_con_el_motivo(): void
    {
        $this->sede->update(['activa' => false]);
        $this->assertRechazo(fn () => $this->ingresar(), 'sede_id', 'inactiva');

        $this->sede->update(['activa' => true]);
        $this->persona->forceFill(['estado_vital' => UsuarioHc::FALLECIDA])->save();
        $this->assertRechazo(fn () => $this->ingresar(), 'usuario_hc_id', 'fallecida');

        $this->persona->forceFill(['estado_vital' => UsuarioHc::VIVA])->save();
        $this->edicion->forceFill(['activo' => false])->save();
        $this->assertRechazo(fn () => $this->ingresar(), 'usuario', 'cuenta está desactivada');

        $this->assertSame(0, $this->filas());
    }

    public function test_doc27_ca34_lectura_otro_componente_y_otra_dependencia_se_rechazan(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        try {
            $this->ingresar();
            $this->fail('Lectura no registra.');
        } catch (AuthorizationException) {
            $this->assertSame(0, $this->filas());
        }

        $this->como($this->edicion);
        $sedeAjena = $this->dentroDe($this->estabilizacion, fn () => Sede::factory()->en($this->estabilizacion)->create());
        try {
            $this->ingresar(['sede_id' => $sedeAjena->id]);
            $this->fail('La sede es de otro componente.');
        } catch (ModelNotFoundException) {
        }

        $ajena = UsuarioHc::factory()->create();
        try {
            $this->ingresar(['usuario_hc_id' => $ajena->id]);
            $this->fail('La persona es de otra dependencia.');
        } catch (ModelNotFoundException) {
        }
        $this->assertSame(0, $this->filas());
    }
}
