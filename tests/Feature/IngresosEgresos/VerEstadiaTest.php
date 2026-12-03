<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Models\Auditoria;
use App\Models\CambioEstadia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\RespuestaEstadia;
use App\Models\User;
use App\Models\UsuarioHc;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** DOC-27 (IYE-08): «Ver estadía». Permiso de Edición, aislamiento y auditoría en cada apertura. */
class VerEstadiaTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    private function estadia(array $atributos = []): Estadia
    {
        return Estadia::factory()->en($this->basica)->create($atributos + [
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
        ]);
    }

    private function url(Estadia|int|string $estadia): string
    {
        return route('ingresos-egresos.estadias.show', $estadia instanceof Estadia ? $estadia : ['estadia' => $estadia]);
    }

    private function consultas(): int
    {
        return Auditoria::where('accion', AccionAuditoria::EstadiaConsultada->value)->count();
    }

    private function cambio(Estadia $estadia, string $despues, array $extra = []): CambioEstadia
    {
        return CambioEstadia::create($extra + ['estadia_id' => $estadia->id, 'user_id' => $this->edicion->id, 'accion' => 'corregir_ingreso',
            'campo' => 'observacion_ingreso', 'antes' => 'x', 'despues' => $despues, 'motivo' => 'Corrección']);
    }

    private function sinSesion(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    public function test_doc27_ca19_cada_apertura_deja_su_auditoria_sin_datos_personales(): void
    {
        $estadia = $this->estadia();

        $this->get($this->url($estadia))->assertOk();
        $this->get($this->url($estadia))->assertOk();

        $registros = Auditoria::where('accion', AccionAuditoria::EstadiaConsultada->value)->get();
        $this->assertCount(2, $registros);
        foreach ($registros as $registro) {
            $this->assertEmpty($registro->datos);
            $this->assertSame($estadia->id, (int) $registro->auditable_id);
            $this->assertSame((int) $this->edicion->id, (int) $registro->user_id);
            // La dependencia y el componente salen de la estadía.
            $this->assertSame((int) $this->dependencia->id, (int) $registro->dependencia_id);
            $this->assertSame((int) $this->basica->id, (int) $registro->componente_id);
            $this->assertStringNotContainsString($this->persona->nombre_completo, (string) $registro->descripcion);
        }
    }

    public function test_doc27_ca18_lectura_recibe_403_y_no_deja_auditoria(): void
    {
        $estadia = $this->estadia();
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));

        $this->get($this->url($estadia))->assertForbidden();
        $this->assertSame(0, $this->consultas());
    }

    public function test_doc27_ca18_edicion_coordinacion_y_administracion_la_abren(): void
    {
        $estadia = $this->estadia();

        foreach ([RolDependencia::Edicion, RolDependencia::Coordinacion, RolDependencia::Administracion] as $rol) {
            $this->como($this->usuarioCon($rol, $this->dependencia, $this->basica));
            $this->get($this->url($estadia))->assertOk()->assertSee($this->persona->nombre_completo);
        }
        $this->assertSame(3, $this->consultas());
    }

    public function test_doc27_ca18_el_enlace_de_la_tabla_aparece_para_edicion_y_no_para_lectura(): void
    {
        $estadia = $this->estadia();
        $accion = TestAction::make('verEstadia')->table($estadia);

        Livewire::test(Estadias::class)->assertActionVisible($accion)
            ->assertActionHasUrl($accion, $this->url($estadia));

        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));
        Livewire::test(Estadias::class)->assertActionHidden($accion);
    }

    public function test_doc27_ca18_una_estadia_de_otro_componente_de_la_dependencia_da_404(): void
    {
        $ajena = $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)->create());

        $this->get($this->url($ajena))->assertNotFound();
        $this->assertSame(0, $this->consultas());
    }

    public function test_doc27_ca32_otra_dependencia_da_404_y_sin_sesion_va_al_inicio_de_sesion(): void
    {
        $otra = Componente::factory()->create(['dependencia_id' => Dependencia::factory()->create()->id]);
        $ajena = $this->dentroDe($otra, fn () => Estadia::factory()->en($otra)->create());

        $this->get($this->url($ajena))->assertNotFound();
        $this->assertSame(0, $this->consultas());

        $propia = $this->estadia();
        $this->sinSesion();
        $this->get($this->url($propia))->assertRedirect(route('login'));
        $this->assertSame(0, $this->consultas());
    }

    public function test_doc27_ca32_una_direccion_que_no_es_un_numero_da_404(): void
    {
        foreach (['abc', '1abc', '0', '-1', '1.5', '%20', '9999999999999999999999'] as $id) {
            $this->get('/ingresos-egresos/estadias/'.$id)->assertNotFound();
        }
        $this->assertSame(0, $this->consultas());
    }

    public function test_doc27_iye08_muestra_ingreso_con_su_texto_guardado_y_la_sede_con_el_nombre_guardado(): void
    {
        $estadia = $this->estadia([
            'ingreso_en' => '2026-12-09 10:05:00', 'registrado_por' => $this->edicion->id,
            'procedencia_texto' => 'Texto viejo de procedencia', 'observacion_ingreso' => 'Llegó con frío',
        ]);
        RespuestaEstadia::create(['estadia_id' => $estadia->id, 'campo' => 'condiciones', 'fuente' => 'condiciones', 'opcion' => 'consumo_activo', 'texto' => 'Consumo guardado así']);
        $this->sede->update(['nombre' => 'Sede Renombrada']);

        $this->get($this->url($estadia))
            ->assertOk()
            ->assertSee('Consumo guardado así')
            ->assertSee('Texto viejo de procedencia')
            ->assertSee('Llegó con frío')
            ->assertSee('San Cristóbal')
            ->assertDontSee('Sede Renombrada')
            ->assertSeeInOrder([$this->persona->nombre_completo, 'Activa', 'Sede', 'San Cristóbal'])
            ->assertSee('09/12/2026 10:05 a. m.')
            ->assertSee('Registró: '.$this->edicion->name)
            ->assertSee('Sigue dentro: todavía no tiene egreso.');
    }

    public function test_doc27_iye08_el_enlace_a_la_ficha_sale_con_permiso(): void
    {
        $this->get($this->url($this->estadia()))
            ->assertOk()
            ->assertSee(route('usuarios-hc.show', $this->persona), false);
    }

    public function test_doc27_iye08_las_horas_del_sistema_se_muestran_en_colombia(): void
    {
        // 20:00 en UTC son las 3:00 p. m. en Colombia.
        $this->travelTo(now('UTC')->setDate(2026, 12, 10)->setTime(20, 0));
        $estadia = $this->estadia()->forceFill([
            'estado' => Estadia::EGRESADA, 'activa_usuario_hc_id' => null,
            'egreso_en' => '2026-12-10 14:00:00', 'motivo_egreso' => 'egreso_voluntario', 'motivo_egreso_texto' => 'Egreso voluntario',
            'egreso_registrado_por' => $this->edicion->id, 'egreso_registrado_en' => now(),
        ]);
        $estadia->save();

        $this->get($this->url($estadia))
            ->assertOk()
            ->assertSee('10/12/2026 3:00 p. m.')
            ->assertDontSee('10/12/2026 8:00 p. m.');
    }

    public function test_doc27_iye08_muestra_el_egreso_y_el_historial_del_mas_nuevo_al_mas_viejo(): void
    {
        $estadia = $this->estadia()->forceFill(['estado' => Estadia::EGRESADA, 'activa_usuario_hc_id' => null,
            'egreso_en' => '2026-12-09 18:30:00', 'motivo_egreso' => 'egreso_voluntario', 'motivo_egreso_texto' => 'Egreso voluntario',
            'observacion_egreso' => 'Se fue tranquilo', 'egreso_registrado_por' => $this->edicion->id, 'egreso_registrado_en' => now()]);
        $estadia->save();

        foreach (['Primer cambio viejo' => '2026-12-09 10:00:00', 'Segundo cambio nuevo' => '2026-12-10 10:00:00'] as $despues => $cuando) {
            $this->cambio($estadia, $despues, ['motivo' => 'Error de digitación'])->forceFill(['created_at' => $cuando])->save();
        }

        $this->get($this->url($estadia))
            ->assertOk()
            ->assertSee('Egreso voluntario')
            ->assertSee('Se fue tranquilo')
            ->assertSee('09/12/2026 6:30 p. m.')
            ->assertSeeInOrder(['Segundo cambio nuevo', 'Primer cambio viejo'])
            ->assertSee('Motivo: Error de digitación');
    }

    public function test_doc27_iye08_el_historial_nombra_la_reapertura_y_la_anulacion(): void
    {
        $estadia = $this->estadia();
        $this->cambio($estadia, '', ['accion' => 'reabrir', 'campo' => 'motivo_egreso', 'antes' => 'Egreso voluntario', 'despues' => null, 'motivo' => 'Salida por error'])
            ->forceFill(['created_at' => now()->subHour()])->save();
        $this->cambio($estadia, 'Anulada', ['accion' => 'anular', 'campo' => null, 'antes' => 'Activa', 'motivo' => 'Registrada dos veces']);

        $this->get($this->url($estadia))->assertOk()
            ->assertSeeInOrder(['Anulación', 'Activa', 'Anulada', 'Motivo: Registrada dos veces',
                'Reapertura · Motivo de egreso', 'Egreso voluntario', 'Se quitó al reabrir', 'Motivo: Salida por error']);
    }

    public function test_doc27_iye08_el_historial_va_por_paginas_de_50(): void
    {
        $estadia = $this->estadia();
        foreach (range(1, 51) as $i) {
            $this->cambio($estadia, "Cambio número {$i}.")->forceFill(['created_at' => now()->subMinutes(100 - $i)])->save();
        }

        $this->get($this->url($estadia))->assertOk()->assertSee('Cambio número 51.')->assertDontSee('Cambio número 1.');
        $this->get($this->url($estadia).'?page=2')->assertOk()->assertSee('Cambio número 1.')->assertDontSee('Cambio número 51.');
    }

    public function test_doc27_iye08_una_anulada_muestra_la_anulacion(): void
    {
        $estadia = Estadia::factory()->en($this->basica)->anulada()->create([
            'usuario_hc_id' => $this->persona->id, 'sede_id' => $this->sede->id, 'sede_nombre' => $this->sede->nombre,
            'registrado_por' => $this->edicion->id, 'motivo_anulacion' => 'Se registró dos veces', 'anulada_por' => $this->edicion->id,
        ]);

        $this->get($this->url($estadia))
            ->assertOk()
            ->assertSeeInOrder(['Anulada', 'Estadía anulada', 'Motivo: Se registró dos veces', $this->edicion->name]);
    }

    public function test_doc27_iye08_observaciones_motivos_e_historial_salen_escapados(): void
    {
        $estadia = $this->estadia(['observacion_ingreso' => '<img src=x onerror=alert(1)>']);
        $estadia->forceFill([
            'estado' => Estadia::ANULADA, 'motivo_anulacion' => '<script>alert(2)</script>',
            'anulada_por' => $this->edicion->id, 'anulada_en' => now(),
        ])->save();
        $this->cambio($estadia, '"><svg onload=alert(3)>', ['antes' => '<b>x</b>', 'motivo' => '<i>m</i>']);

        $html = $this->get($this->url($estadia))->assertOk()->getContent();

        foreach (['<img src=x', '<script>alert(2)', '<svg onload', '<b>x</b>', '<i>m</i>'] as $crudo) {
            $this->assertStringNotContainsString($crudo, $html);
        }
    }

    public function test_doc27_iye08_las_consultas_no_crecen_con_el_historial(): void
    {
        $estadia = $this->estadia();
        $url = $this->url($estadia);
        $this->cambio($estadia, 'base');
        $this->get($url)->assertOk();

        $contar = function () use ($url) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $pocas = $contar();

        $usuarios = User::factory()->count(5)->create();
        foreach (range(1, 30) as $i) {
            $this->cambio($estadia, "cambio {$i}", ['user_id' => $usuarios[$i % 5]->id]);
            RespuestaEstadia::create(['estadia_id' => $estadia->id, 'campo' => 'condiciones', 'fuente' => 'condiciones',
                'opcion' => "op_{$i}", 'texto' => "Condición {$i}"]);
        }

        $this->assertSame($pocas, $contar());
    }

    public function test_doc27_iye08_sin_documento_no_repite_el_tipo(): void
    {
        $this->persona->forceFill(['tipo_documento' => UsuarioHc::SIN_DOCUMENTO, 'tipo_documento_texto' => 'Sin documento', 'numero_documento' => null])->save();

        $this->get($this->url($this->estadia()))
            ->assertOk()
            ->assertSee('Sin documento')
            ->assertDontSee('Sin documento Sin documento');
    }
}
