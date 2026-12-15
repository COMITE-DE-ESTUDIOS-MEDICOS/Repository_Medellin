<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Livewire\UsuariosHc\Listado;
use App\Models\Dependencia;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-26 CA-23 (UHC-20): columna «Componente o estado» y los filtros Estado y Componente. */
class UsuariosHcComponenteOEstadoTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    private function persona(?string $estadia = null, $en = null, array $ficha = []): UsuarioHc
    {
        $p = UsuarioHc::factory()->en($this->basica)->create($ficha);
        if ($estadia !== null) {
            $en ??= $this->basica;
            $this->dentroDe($en, fn () => Estadia::factory()->en($en)->{$estadia}()->create(['usuario_hc_id' => $p->id]));
        }

        return $p;
    }

    public function test_doc26_ca23_activa_en_el_mismo_y_en_otro_componente_muestra_ese_componente(): void
    {
        $aqui = $this->persona('activa', $this->basica);
        $alla = $this->persona('activa', $this->estabilizacion);

        Livewire::test(Listado::class)
            ->assertTableColumnStateSet('componente_o_estado', 'Básica', $aqui)
            ->assertTableColumnStateSet('componente_o_estado', 'Estabilización', $alla);
    }

    public function test_doc26_ca23_egresada_anulada_o_sin_estadias_dice_inactivo(): void
    {
        $egresada = $this->persona('egresada', $this->estabilizacion);
        $anulada = $this->persona('anulada');
        $nunca = $this->persona();

        Livewire::test(Listado::class)
            ->assertTableColumnStateSet('componente_o_estado', 'Inactivo', $egresada)
            ->assertTableColumnStateSet('componente_o_estado', 'Inactivo', $anulada)
            ->assertTableColumnStateSet('componente_o_estado', 'Inactivo', $nunca);
    }

    public function test_doc26_ca23_fallecida_con_estadia_activa_muestra_el_componente(): void
    {
        $fallecida = $this->persona('activa', $this->estabilizacion, ['estado_vital' => UsuarioHc::FALLECIDA]);

        Livewire::test(Listado::class)
            ->assertTableColumnStateSet('componente_o_estado', 'Estabilización', $fallecida)
            ->assertTableColumnStateSet('estado_vital', UsuarioHc::FALLECIDA, $fallecida);
    }

    public function test_doc26_ca23_la_columna_se_llama_componente_o_estado(): void
    {
        Livewire::test(Listado::class)->assertSee('Componente o estado');
    }

    public function test_doc26_ca23_filtro_de_estado_activos_inactivos_y_todos(): void
    {
        $activa = $this->persona('activa', $this->estabilizacion);
        $egresada = $this->persona('egresada');
        $nunca = $this->persona();

        Livewire::test(Listado::class)
            ->assertCanSeeTableRecords([$activa, $egresada, $nunca, $this->persona])
            ->filterTable('estado_ingreso', 'activos')
            ->assertCanSeeTableRecords([$activa])
            ->assertCanNotSeeTableRecords([$egresada, $nunca, $this->persona])
            ->filterTable('estado_ingreso', 'inactivos')
            ->assertCanSeeTableRecords([$egresada, $nunca, $this->persona])
            ->assertCanNotSeeTableRecords([$activa])
            ->removeTableFilter('estado_ingreso')
            ->assertCanSeeTableRecords([$activa, $egresada, $nunca, $this->persona]);
    }

    public function test_doc26_ca23_filtro_de_componente_es_por_donde_esta_activa(): void
    {
        // Registrada en Básica, activa en Estabilización: sale en Estabilización y no en Básica.
        $enEstab = $this->persona('activa', $this->estabilizacion);
        $enBasica = $this->persona('activa', $this->basica);
        $inactiva = $this->persona('egresada', $this->estabilizacion);

        Livewire::test(Listado::class)
            ->filterTable('componente_activo_id', $this->estabilizacion->id)
            ->assertCanSeeTableRecords([$enEstab])
            ->assertCanNotSeeTableRecords([$enBasica, $inactiva, $this->persona])
            ->filterTable('componente_activo_id', $this->basica->id)
            ->assertCanSeeTableRecords([$enBasica])
            ->assertCanNotSeeTableRecords([$enEstab, $inactiva]);
    }

    public function test_doc26_ca23_valores_invalidos_de_los_filtros_se_quitan_y_no_dan_error(): void
    {
        $otra = Dependencia::factory()->create();
        $ajeno = $this->componente2($otra);
        $this->persona('activa', $this->estabilizacion);

        foreach (['estado_ingreso' => [['x' => 'y'], 'raro', 99, $ajeno->id], 'componente_activo_id' => [['x' => 'y'], 'raro', 99999, $ajeno->id]] as $filtro => $valores) {
            foreach ($valores as $valor) {
                $lista = Livewire::test(Listado::class)
                    ->set("tableFilters.$filtro.value", $valor)
                    ->assertOk()
                    ->assertCountTableRecords(UsuarioHc::count());

                $this->assertNull(data_get($lista->get('tableFilters'), "$filtro.value"));
            }
        }
    }

    private function componente2(Dependencia $dependencia)
    {
        return \App\Models\Componente::factory()->create(['dependencia_id' => $dependencia->id, 'slug' => 'ajeno', 'modulos' => ['usuarios_hc']]);
    }

    public function test_doc26_ca23_una_estadia_activa_de_otra_dependencia_no_cuenta(): void
    {
        $otra = Dependencia::factory()->create();
        $componenteAjeno = $this->componente2($otra);
        // Mismo id de persona no puede repetirse: la estadía ajena apunta a una ficha ajena.
        $ficha = UsuarioHc::factory()->en($componenteAjeno)->create();
        $this->dentroDe($componenteAjeno, fn () => Estadia::factory()->en($componenteAjeno)->activa()->create(["usuario_hc_id" => $ficha->id]));

        Livewire::test(Listado::class)
            ->assertCanNotSeeTableRecords([$ficha])
            ->assertTableColumnStateSet('componente_o_estado', 'Inactivo', $this->persona)
            ->filterTable('estado_ingreso', 'activos')
            ->assertCountTableRecords(0);
    }

    public function test_doc26_ca23_lectura_tambien_ve_la_columna(): void
    {
        $alla = $this->persona('activa', $this->estabilizacion);
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));

        Livewire::test(Listado::class)
            ->assertTableColumnStateSet('componente_o_estado', 'Estabilización', $alla)
            ->assertTableColumnStateSet('componente_o_estado', 'Inactivo', $this->persona);
    }

    public function test_doc26_ca23_las_consultas_no_crecen_con_las_filas(): void
    {
        $consultas = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(Listado::class)->assertSuccessful();
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };

        $consultas();

        $this->persona('activa', $this->estabilizacion);
        $conDos = $consultas();

        foreach (range(1, 8) as $i) {
            $this->persona(['activa', 'egresada', 'anulada', null][$i % 4], $i % 2 ? $this->estabilizacion : $this->basica);
        }
        $conDiez = $consultas();

        $this->assertSame($conDos, $conDiez);
    }
}
