<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Estadias;
use App\Livewire\UsuariosHc\Listado;
use App\Models\Componente;
use App\Models\Estadia;
use App\Models\UsuarioHc;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-26 CA-27 y DOC-27 (UHC-22, plan D7): «Registrar ingreso» desde la lista de Usuarios HC. */
class UsuariosHcRegistrarIngresoTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
    }

    private function accion(UsuarioHc $persona): TestAction
    {
        return TestAction::make('registrarIngreso')->table($persona);
    }

    private function activaEn(Componente $componente, UsuarioHc $persona): Estadia
    {
        return $this->dentroDe($componente, fn () => Estadia::factory()->en($componente)->activa()->create([
            'usuario_hc_id' => $persona->id, 'ingreso_en' => '2026-12-08 08:00:00',
        ]));
    }

    public function test_doc26_ca27_edicion_con_el_modulo_ve_la_accion_con_la_url_del_plan(): void
    {
        $esperada = route('ingresos-egresos.index', [
            'tableAction' => 'registrarIngreso',
            'tableActionArguments' => ['usuario_hc' => $this->persona->id],
            'actionComponent' => 'estadias',
        ]);

        Livewire::test(Listado::class)
            ->assertActionVisible($this->accion($this->persona))
            ->assertActionHasUrl($this->accion($this->persona), $esperada);

        $consulta = urldecode(parse_url($esperada, PHP_URL_QUERY));
        $this->assertStringContainsString('tableAction=registrarIngreso', $consulta);
        $this->assertStringContainsString('tableActionArguments[usuario_hc]='.$this->persona->id, $consulta);
        $this->assertStringContainsString('actionComponent=estadias', $consulta);
    }

    public function test_doc26_ca27_lectura_no_ve_la_accion(): void
    {
        $this->como($this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica));

        Livewire::test(Listado::class)->assertActionHidden($this->accion($this->persona));
    }

    public function test_doc26_ca27_si_el_componente_no_tiene_el_modulo_no_se_ve(): void
    {
        $soloHc = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Solo HC', 'slug' => 'solo-hc', 'modulos' => ['usuarios_hc'],
        ]);
        $this->como($this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $soloHc), $soloHc);

        Livewire::test(Listado::class)->assertActionHidden($this->accion($this->persona));
    }

    public function test_doc26_ca27_fallecida_no_tiene_la_accion(): void
    {
        $fallecida = UsuarioHc::factory()->en($this->basica)->create(['estado_vital' => UsuarioHc::FALLECIDA]);

        Livewire::test(Listado::class)
            ->assertActionVisible($this->accion($this->persona))
            ->assertActionHidden($this->accion($fallecida));
    }

    public function test_doc26_ca27_con_estadia_activa_en_este_o_en_otro_componente_no_tiene_la_accion(): void
    {
        $aqui = UsuarioHc::factory()->en($this->basica)->create();
        $this->activaEn($this->basica, $aqui);
        $this->activaEn($this->estabilizacion, $this->persona);
        $egresada = UsuarioHc::factory()->en($this->basica)->create();
        $this->dentroDe($this->estabilizacion, fn () => Estadia::factory()->en($this->estabilizacion)->egresada()->create(['usuario_hc_id' => $egresada->id]));

        Livewire::test(Listado::class)
            ->assertActionHidden($this->accion($aqui))
            ->assertActionHidden($this->accion($this->persona))
            ->assertActionVisible($this->accion($egresada));
    }

    public function test_doc26_ca27_el_enlace_abre_la_ventana_con_la_persona_puesta(): void
    {
        Livewire::withQueryParams(['tableAction' => 'registrarIngreso', 'tableActionArguments' => ['usuario_hc' => $this->persona->id], 'actionComponent' => 'estadias'])
            ->test(Estadias::class)
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'registrarIngreso')
            ->assertSchemaStateSet(['usuario_hc_id' => $this->persona->id])
            ->assertNotNotified('Elige la persona')
            // La dirección queda limpia: recargar no vuelve a abrir la ventana ni muestra el ID.
            ->assertSet('defaultTableAction', null)
            ->assertSet('defaultTableActionArguments', null)
            ->assertSet('defaultActionComponent', null);
    }

    public function test_doc26_ca27_otra_dependencia_fallecida_o_con_activa_dejan_el_campo_vacio(): void
    {
        $ajena = UsuarioHc::factory()->create();
        $fallecida = UsuarioHc::factory()->en($this->basica)->create(['estado_vital' => UsuarioHc::FALLECIDA]);
        $conActiva = UsuarioHc::factory()->en($this->basica)->create();
        $this->activaEn($this->estabilizacion, $conActiva);

        // La ventana sí se abre (si no, «null» no probaría nada), con el campo vacío y el aviso.
        foreach ([$ajena, $fallecida, $conActiva] as $persona) {
            Livewire::withQueryParams(['tableAction' => 'registrarIngreso', 'tableActionArguments' => ['usuario_hc' => $persona->id], 'actionComponent' => 'estadias'])
                ->test(Estadias::class)
                ->call('mountDefaultActions')
                ->assertSet('mountedActions.0.name', 'registrarIngreso')
                ->assertSchemaStateSet(['usuario_hc_id' => null])
                ->assertNotified('Elige la persona');
        }
    }

    public function test_doc26_ca27_la_consulta_de_la_lista_no_crece_con_las_filas(): void
    {
        $consultas = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(Listado::class)->assertSuccessful();
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };

        $consultas(); // la primera vez carga además las dependencias del usuario

        // Dos filas, una con estadía: UHC-20 carga el nombre del componente de las estadías (una consulta
        // más desde que hay alguna), y de ahí en adelante no crece con las filas.
        $this->activaEn($this->estabilizacion, UsuarioHc::factory()->en($this->basica)->create());
        $conDos = $consultas();

        foreach (range(1, 8) as $i) {
            $p = UsuarioHc::factory()->en($this->basica)->create();
            if ($i % 2 === 0) {
                $this->activaEn($this->estabilizacion, $p);
            }
        }
        $conDiez = $consultas();

        $this->assertSame($conDos, $conDiez);
    }
}
