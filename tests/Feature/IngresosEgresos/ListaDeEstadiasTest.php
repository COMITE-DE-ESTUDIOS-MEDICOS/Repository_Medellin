<?php

namespace Tests\Feature\IngresosEgresos;

use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Models\Componente;
use App\Models\Estadia;
use App\Models\Sede;
use App\Models\UsuarioHc;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DOC-27 (IYE-06, CA-22): la lista completa de estadías. Con el reloj fijo al 10/12/2026
 * 3:00 p. m. el filtro de fechas arranca en 1/12 – 10/12. Las horas se guardan como hora de
 * pared de Colombia (HoraColombia), y los límites del día se comparan así.
 */
class ListaDeEstadiasTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    private function estadia(array $datos = [], ?UsuarioHc $persona = null, string $estado = 'activa'): Estadia
    {
        $persona ??= UsuarioHc::factory()->en($this->basica)->create();

        return Estadia::factory()->en($this->basica)->{$estado}()->create($datos + [
            'usuario_hc_id' => $persona->id,
            'sede_id' => $this->sede->id,
            'sede_nombre' => $this->sede->nombre,
            'ingreso_en' => '2026-12-05 10:00:00',
        ]);
    }

    /** Una estadía de una dependencia ajena, creada parada en su propio componente. */
    private function deOtraDependencia(): Estadia
    {
        $ajeno = Componente::factory()->create();

        return $this->dentroDe($ajeno, fn () => Estadia::factory()->en($ajeno)->create(['ingreso_en' => '2026-12-05 10:00:00']));
    }

    private function fechas(string $desde, string $hasta): array
    {
        return ['desde' => $desde, 'hasta' => $hasta];
    }

    public function test_doc27_ca22_solo_el_componente_de_la_sesion_y_nunca_otra_dependencia(): void
    {
        $propia = $this->estadia();
        $deEstabilizacion = $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)->create(['ingreso_en' => '2026-12-05 10:00:00']));
        $deOtraDependencia = $this->deOtraDependencia();

        Livewire::test(Estadias::class)
            ->assertCanSeeTableRecords([$propia])
            ->assertCanNotSeeTableRecords([$deEstabilizacion, $deOtraDependencia]);

        // El coordinador líder parado en Estabilización ve las de Estabilización y no las de Básica.
        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        Livewire::test(Estadias::class)
            ->assertCanSeeTableRecords([$deEstabilizacion])
            ->assertCanNotSeeTableRecords([$propia, $deOtraDependencia]);
    }

    public function test_doc27_ca22_el_rango_trae_lo_que_ya_estaba_adentro_y_deja_fuera_lo_demas(): void
    {
        $empezoAntesYSigue = $this->estadia(['ingreso_en' => '2026-11-20 08:00:00']);
        $empezoAntesYEgresoDentro = $this->estadia(['ingreso_en' => '2026-11-20 08:00:00', 'egreso_en' => '2026-12-04 09:00:00'], null, 'egresada');
        $dentro = $this->estadia(['ingreso_en' => '2026-12-03 08:00:00', 'egreso_en' => '2026-12-04 09:00:00'], null, 'egresada');
        $egresoAntes = $this->estadia(['ingreso_en' => '2026-11-10 08:00:00', 'egreso_en' => '2026-11-30 23:59:00'], null, 'egresada');
        $ingresoDespues = $this->estadia(['ingreso_en' => '2026-12-08 00:00:00']);

        Livewire::test(Estadias::class)
            ->filterTable('fechas', $this->fechas('2026-12-01', '2026-12-07'))
            ->assertCanSeeTableRecords([$empezoAntesYSigue, $empezoAntesYEgresoDentro, $dentro])
            ->assertCanNotSeeTableRecords([$egresoAntes, $ingresoDespues]);
    }

    public function test_doc27_ca22_los_limites_del_dia_entran(): void
    {
        $tardeDelHasta = $this->estadia(['ingreso_en' => '2026-12-07 23:30:00']);
        $diaSiguiente = $this->estadia(['ingreso_en' => '2026-12-08 00:00:00']);
        $egresoALaMedianoche = $this->estadia(['ingreso_en' => '2026-11-01 08:00:00', 'egreso_en' => '2026-12-01 00:00:00'], null, 'egresada');
        $egresoUnMinutoAntes = $this->estadia(['ingreso_en' => '2026-11-01 08:00:00', 'egreso_en' => '2026-11-30 23:59:00'], null, 'egresada');

        Livewire::test(Estadias::class)
            ->filterTable('fechas', $this->fechas('2026-12-01', '2026-12-07'))
            ->assertCanSeeTableRecords([$tardeDelHasta, $egresoALaMedianoche])
            ->assertCanNotSeeTableRecords([$diaSiguiente, $egresoUnMinutoAntes]);
    }

    public function test_doc27_iye06_por_defecto_las_fechas_van_del_1_del_mes_a_hoy_en_colombia(): void
    {
        // 10/12 3:00 p. m. en Bogotá. Hoy a las 11:30 p. m. entra; mañana no.
        $hoyTarde = $this->estadia(['ingreso_en' => '2026-12-10 23:30:00']);
        $manana = $this->estadia(['ingreso_en' => '2026-12-11 00:00:00']);
        $mesPasado = $this->estadia(['ingreso_en' => '2026-11-01 08:00:00', 'egreso_en' => '2026-11-30 10:00:00'], null, 'egresada');

        Livewire::test(Estadias::class)
            ->assertSet('tableFilters.fechas', $this->fechas('2026-12-01', '2026-12-10'))
            ->assertCanSeeTableRecords([$hoyTarde])
            ->assertCanNotSeeTableRecords([$manana, $mesPasado]);
    }

    public function test_doc27_ca22_todas_no_trae_anuladas_y_anuladas_las_muestra(): void
    {
        $activa = $this->estadia();
        $egresada = $this->estadia(['egreso_en' => '2026-12-06 10:00:00'], null, 'egresada');
        $anulada = $this->estadia([], null, 'anulada');

        Livewire::test(Estadias::class)
            ->assertCanSeeTableRecords([$activa, $egresada])
            ->assertCanNotSeeTableRecords([$anulada])
            ->filterTable('estado', 'activa')
            ->assertCanSeeTableRecords([$activa])
            ->assertCanNotSeeTableRecords([$egresada, $anulada])
            ->filterTable('estado', 'egresada')
            ->assertCanSeeTableRecords([$egresada])
            ->assertCanNotSeeTableRecords([$activa, $anulada])
            ->filterTable('estado', 'anulada')
            ->assertCanSeeTableRecords([$anulada])
            ->assertCanNotSeeTableRecords([$activa, $egresada]);
    }

    public function test_doc27_ca22_la_sede_inactiva_sigue_en_el_filtro_y_filtra(): void
    {
        $inactiva = Sede::factory()->en($this->basica)->create(['nombre' => 'Sede cerrada', 'activa' => false]);
        $enInactiva = $this->estadia(['sede_id' => $inactiva->id, 'sede_nombre' => $inactiva->nombre]);
        $enActiva = $this->estadia();

        $prueba = Livewire::test(Estadias::class);
        $opciones = $prueba->instance()->getTable()->getFilter('sede_id')->getOptions();
        $this->assertArrayHasKey($inactiva->id, $opciones);
        $this->assertArrayHasKey($this->sede->id, $opciones);

        $prueba->filterTable('sede_id', $inactiva->id)
            ->assertCanSeeTableRecords([$enInactiva])
            ->assertCanNotSeeTableRecords([$enActiva]);
    }

    public function test_doc27_ca22_la_busqueda_encuentra_por_nombre_con_tilde_documento_y_alias(): void
    {
        $pena = UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Peña', 'primer_apellido' => 'Álvarez', 'segundo_apellido' => 'Muñoz', 'alias' => 'El Flaco', 'numero_documento' => '98765432']);
        $otra = UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Carlos', 'primer_apellido' => 'Gómez', 'alias' => null, 'numero_documento' => '11223344']);
        $dePena = $this->estadia([], $pena);
        $deOtra = $this->estadia([], $otra);

        foreach (['pena alvarez', 'Peña', 'muñoz', '98765432', 'flaco'] as $texto) {
            Livewire::test(Estadias::class)
                ->searchTable($texto)
                ->assertCanSeeTableRecords([$dePena])
                ->assertCanNotSeeTableRecords([$deOtra]);
        }
    }

    public function test_doc27_ca22_la_busqueda_y_el_filtro_van_juntos(): void
    {
        $persona = UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Restrepo']);
        $activa = $this->estadia([], $persona);
        $anulada = $this->estadia([], $persona, 'anulada');
        $otra = $this->estadia([], UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Luis', 'primer_apellido' => 'Mora']));

        Livewire::test(Estadias::class)
            ->searchTable('restrepo')
            ->assertCanSeeTableRecords([$activa])
            ->assertCanNotSeeTableRecords([$anulada, $otra])
            ->filterTable('estado', 'anulada')
            ->assertCanSeeTableRecords([$anulada])
            ->assertCanNotSeeTableRecords([$activa, $otra]);
    }

    public function test_doc27_ca22_la_busqueda_no_trae_estadias_de_una_persona_de_otra_dependencia(): void
    {
        UsuarioHc::factory()->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Restrepo']);
        $this->deOtraDependencia();
        $propia = $this->estadia([], UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Restrepo']));

        Livewire::test(Estadias::class)
            ->searchTable('restrepo')
            ->assertCanSeeTableRecords([$propia])
            ->assertCountTableRecords(1);
    }

    public function test_doc27_iye06_una_anulada_muestra_raya_en_dias_y_una_egresada_su_numero(): void
    {
        $anulada = $this->estadia([], null, 'anulada');
        $egresada = $this->estadia(['ingreso_en' => '2026-12-05 10:00:00', 'egreso_en' => '2026-12-07 10:00:00'], null, 'egresada');

        Livewire::test(Estadias::class)
            ->assertTableColumnStateSet('dias', 3, $egresada)
            ->filterTable('estado', 'anulada')
            ->assertTableColumnStateSet('dias', null, $anulada);
    }

    public function test_doc27_ca22_la_busqueda_encuentra_por_numero_de_ficha(): void
    {
        $deFicha = $this->estadia([], UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Lucia', 'primer_apellido' => 'Ramos', 'numero_ficha' => 'AB-4471']));
        $deOtra = $this->estadia([], UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Pedro', 'primer_apellido' => 'Ruiz', 'numero_ficha' => 'ZZ-0001']));

        Livewire::test(Estadias::class)
            ->searchTable('AB-4471')
            ->assertCanSeeTableRecords([$deFicha])
            ->assertCanNotSeeTableRecords([$deOtra]);
    }

    public function test_doc27_iye06_la_busqueda_y_los_filtros_vuelven_al_entrar_otra_vez_el_mismo_dia(): void
    {
        Livewire::test(Estadias::class)
            ->searchTable('restrepo')
            ->filterTable('estado', 'anulada')
            ->filterTable('fechas', $this->fechas('2026-11-01', '2026-12-05'));

        Livewire::test(Estadias::class)
            ->assertSet('tableSearch', 'restrepo')
            ->assertSet('tableFilters.estado.value', 'anulada')
            ->assertSet('tableFilters.fechas', $this->fechas('2026-11-01', '2026-12-05'));
    }

    public function test_doc27_iye06_al_dia_siguiente_las_fechas_vuelven_a_ser_del_1_del_mes_a_hoy(): void
    {
        $deHoy = $this->estadia(['ingreso_en' => '2026-12-11 09:00:00']);
        Livewire::test(Estadias::class)->filterTable('fechas', $this->fechas('2026-11-01', '2026-12-05'));

        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00', 'America/Bogota'));

        Livewire::test(Estadias::class)
            ->assertSet('tableFilters.fechas', $this->fechas('2026-12-01', '2026-12-11'))
            ->assertCanSeeTableRecords([$deHoy]);
    }

    public function test_doc27_iye06_lo_guardado_en_un_componente_no_se_aplica_en_otro(): void
    {
        $sedeEst = $this->dentroDe($this->estabilizacion, fn () => Sede::factory()->en($this->estabilizacion)->create(['nombre' => 'Sede Estabilización']));
        $deEstabilizacion = $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)->create([
            'sede_id' => $sedeEst->id, 'sede_nombre' => $sedeEst->nombre, 'ingreso_en' => '2026-12-05 10:00:00',
        ]));

        Livewire::test(Estadias::class)->searchTable('nadie se llama asi')->filterTable('sede_id', $this->sede->id);

        $this->como($this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion), $this->estabilizacion);
        Livewire::test(Estadias::class)
            ->assertSet('tableSearch', '')
            ->assertCanSeeTableRecords([$deEstabilizacion]);
    }

    public function test_doc27_iye06_la_pagina_queda_en_la_direccion(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->estadia();
        }

        $pagina = Livewire::withQueryParams(['page' => 2])->test(Estadias::class)->instance()->getTableRecords();

        $this->assertSame(2, $pagina->currentPage());
        $this->assertCount(5, $pagina->items());
    }

    public function test_doc27_iye06_una_fecha_que_no_existe_se_ignora(): void
    {
        $propia = $this->estadia();

        Livewire::test(Estadias::class)
            ->filterTable('fechas', $this->fechas('2026-12-01', '2026-02-30'))
            ->assertCanSeeTableRecords([$propia])
            ->filterTable('fechas', $this->fechas('no-es-fecha', '2026-12-31'))
            ->assertCanSeeTableRecords([$propia]);
    }

    public function test_doc27_iye06_lectura_ve_la_lista_y_el_enlace_a_la_ficha_pero_no_registra(): void
    {
        $propia = $this->estadia();
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica), $this->basica);

        Livewire::test(Estadias::class)
            ->assertCanSeeTableRecords([$propia])
            ->assertTableActionVisible('verUsuario', $propia)
            ->assertTableActionHidden('registrarEgreso', $propia)
            ->assertActionHidden('registrarIngreso');
    }
}
