<?php

namespace Tests\Feature\Cierres;

use App\Enums\RolDependencia;
use App\Livewire\IngresosEgresos\Cierres;
use App\Models\Cierre;
use App\Models\Componente;
use App\Models\Sede;
use App\Models\User;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\IngresosEgresos\PreparaEstadias;
use Tests\TestCase;

/** DOC-30 (CIE-05, plan D7): la pantalla «Cierres». Sin «Cerrar periodo» (CIE-06). */
class PantallaCierresTest extends TestCase
{
    use PreparaEstadias, RefreshDatabase;

    private Cierre $cierre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEstadias();
        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::parse('2027-01-10 15:00', 'America/Bogota'));
        $this->cierre = Cierre::factory()->en($this->sede)->create();
    }

    private function como_(RolDependencia $rol): User
    {
        return $this->como($this->usuarioCon($rol, $this->dependencia, $this->basica));
    }

    public function test_doc30_ca20_coordinacion_reabre_desde_la_tabla(): void
    {
        $this->como_(RolDependencia::Coordinacion);

        Livewire::test(Cierres::class)
            ->assertTableActionVisible('reabrir', $this->cierre)
            ->callTableAction('reabrir', $this->cierre, ['motivo' => 'Faltaba un egreso'])
            ->assertNotified();

        $this->assertNotNull($this->cierre->fresh()->reabierto_en);
        $this->assertSame('Faltaba un egreso', $this->cierre->fresh()->motivo_reapertura);
    }

    public function test_doc30_ca20_edicion_y_lectura_no_ven_reabrir_y_su_llamada_es_rechazada(): void
    {
        foreach ([RolDependencia::Edicion, RolDependencia::Lectura] as $rol) {
            $this->como_($rol);

            // callTableAction exige una acción visible: se llama a mano, como lo haría una petición manipulada.
            Livewire::test(Cierres::class)
                ->assertCanSeeTableRecords([$this->cierre])
                ->assertTableActionHidden('reabrir', $this->cierre)
                ->call('mountTableAction', 'reabrir', (string) $this->cierre->id)
                ->assertSet('mountedActions', [])
                ->call('callMountedAction');

            $this->assertNull($this->cierre->fresh()->reabierto_en, $rol->name);
        }
    }

    public function test_doc30_ca20_un_cierre_ya_reabierto_no_ofrece_reabrir(): void
    {
        $this->como_(RolDependencia::Coordinacion);
        $reabierto = Cierre::factory()->en($this->sede)->reabierto()->create(['periodo' => '2026-11']);

        Livewire::test(Cierres::class)
            ->assertTableActionHidden('reabrir', $reabierto)
            ->assertTableActionVisible('reabrir', $this->cierre);
    }

    public function test_doc30_ca20_si_el_servicio_rechaza_se_avisa_y_la_ventana_no_se_cierra(): void
    {
        $usuario = $this->como_(RolDependencia::Coordinacion);

        $prueba = Livewire::test(Cierres::class)->mountTableAction('reabrir', $this->cierre);
        $usuario->forceFill(['activo' => false])->save(); // el servicio lo rechaza: «Tu cuenta está desactivada»
        $prueba->setTableActionData(['motivo' => 'Faltaba un egreso'])
            ->callMountedTableAction()
            ->assertNotified(Notification::make()->danger()->title('No se reabrió')->body('Tu cuenta está desactivada: no se guardó nada.'))
            ->assertNotSet('mountedActions', []); // sigue abierta con lo escrito

        $this->assertNull($this->cierre->fresh()->reabierto_en);
    }

    public function test_doc30_ca21_la_lista_trae_solo_el_componente_de_la_sesion(): void
    {
        $this->como_(RolDependencia::Lectura);
        $deEstabilizacion = $this->dentroDe($this->estabilizacion, fn () => Cierre::factory()->en(Sede::factory()->en($this->estabilizacion)->create())->create());
        $ajeno = Componente::factory()->create();
        $otraDependencia = $this->dentroDe($ajeno, fn () => Cierre::factory()->en(Sede::factory()->en($ajeno)->create())->create());

        Livewire::test(Cierres::class)
            ->assertCanSeeTableRecords([$this->cierre])
            ->assertCanNotSeeTableRecords([$deEstabilizacion, $otraDependencia]);
    }

    public function test_doc30_ca21_la_pantalla_y_el_menu_salen_con_el_modulo(): void
    {
        $this->como_(RolDependencia::Lectura);
        $url = route('ingresos-egresos.cierres');

        $this->get($url)->assertOk()->assertSee('Cierres')->assertSeeLivewire(Cierres::class);
        $this->get(route('ingresos-egresos.index'))->assertOk()->assertSee('href="'.$url.'"', false);
    }

    public function test_doc30_ca21_filtros_de_sede_anio_y_mes_con_la_sede_inactiva(): void
    {
        $this->como_(RolDependencia::Lectura);
        $inactiva = Sede::factory()->en($this->basica)->create(['nombre' => 'Sede cerrada', 'activa' => false]);
        $enInactiva = Cierre::factory()->en($inactiva)->create(['periodo' => '2025-03']);

        $prueba = Livewire::test(Cierres::class);
        $this->assertArrayHasKey($inactiva->id, $prueba->instance()->getTable()->getFilter('sede_id')->getOptions());

        $prueba->filterTable('sede_id', $inactiva->id)->assertCanSeeTableRecords([$enInactiva])->assertCanNotSeeTableRecords([$this->cierre])
            ->removeTableFilter('sede_id')
            ->filterTable('anio', '2025')->assertCanSeeTableRecords([$enInactiva])->assertCanNotSeeTableRecords([$this->cierre])
            ->removeTableFilter('anio')
            ->filterTable('mes', '12')->assertCanSeeTableRecords([$this->cierre])->assertCanNotSeeTableRecords([$enInactiva]);
    }

    public function test_doc30_estado_del_periodo_y_del_archivo_y_la_mas_reciente_arriba(): void
    {
        $this->como_(RolDependencia::Lectura);
        $v1 = $this->cierre;
        $v1->forceFill(['reabierto_en' => now(), 'reabierto_por' => User::factory()->create()->id, 'desactualizado_en' => now()])->save();
        $v2 = Cierre::factory()->en($this->sede)->create(['version' => 2]);
        $nov = Cierre::factory()->en($this->sede)->reabierto()->create(['periodo' => '2026-11']);

        Livewire::test(Cierres::class)
            ->assertCanSeeTableRecords([$v2, $v1, $nov], inOrder: true)
            ->assertTableColumnStateSet('periodo_cerrado', 1, $v2)
            ->assertTableColumnStateSet('periodo_cerrado', 1, $v1) // el periodo está Cerrado por la v2
            ->assertTableColumnStateSet('periodo_cerrado', null, $nov)
            ->assertTableColumnFormattedStateSet('desactualizado_en', 'Desactualizado', $v1)
            ->assertTableColumnFormattedStateSet('desactualizado_en', 'Vigente', $v2)
            ->assertTableColumnFormattedStateSet('periodo', 'diciembre de 2026', $v2)
            ->assertTableColumnFormattedStateSet('version', 'v2', $v2);
    }

    public function test_doc30_ca24_el_historial_muestra_en_orden_sin_valores_y_en_12_horas(): void
    {
        $this->como_(RolDependencia::Lectura);
        // created_at y las marcas se guardan en la zona de la aplicación; la pantalla las lleva a Colombia.
        $hora = fn (string $texto) => Carbon::parse($texto, 'America/Bogota')->setTimezone(config('app.timezone'));
        $ana = User::factory()->create(['name' => 'Ana Cierra']);
        $luis = User::factory()->create(['name' => 'Luis Reabre']);

        $this->cierre->forceFill(['created_at' => $hora('2027-01-02 09:05'), 'cerrado_por' => $ana->id, 'reabierto_por' => $luis->id,
            'reabierto_en' => $hora('2027-01-05 14:30'), 'motivo_reapertura' => 'Faltaba un egreso',
            'desactualizado_en' => $hora('2027-01-06 08:00'), 'desactualizado_accion' => 'corregir_egreso', 'desactualizado_estadia_id' => 123])->save();
        $v2 = Cierre::factory()->en($this->sede)->create(['version' => 2, 'cerrado_por' => $ana->id, 'created_at' => $hora('2027-01-08 17:09')]);
        Cierre::factory()->en($this->sede)->create(['periodo' => '2026-11']); // otro mes: no entra

        $eventos = Livewire::test(Cierres::class)->instance()->eventos($v2);

        $this->assertSame([
            ['02/01/2027 9:05 a. m.', 'Cerró v1 · Ana Cierra', null],
            ['05/01/2027 2:30 p. m.', 'Reabrió · Luis Reabre', 'Faltaba un egreso'],
            ['06/01/2027 8:00 a. m.', 'Quedó desactualizada v1', 'Corregir egreso de la estadía n.º 123'],
            ['08/01/2027 5:09 p. m.', 'Cerró v2 · Ana Cierra', null],
        ], $eventos->map(fn ($e) => [$e['cuando'], $e['titulo'], $e['detalle']])->all());

        // La ventana se pinta por un parcial de Livewire que la prueba no ve: se comprueba su título y su vista.
        $prueba = Livewire::test(Cierres::class)->mountTableAction('historial', $v2);
        $this->assertSame('Historial de diciembre de 2026 de San Cristóbal', $prueba->instance()->getMountedAction()->getModalHeading());
        $this->view('ingresos-egresos.cierre-historial', ['eventos' => $eventos])
            ->assertSeeInOrder(['9:05 a. m.', 'Cerró v1', '2:30 p. m.', 'Reabrió', 'Faltaba un egreso', 'Quedó desactualizada v1', 'estadía n.º 123', '5:09 p. m.', 'Cerró v2']);
    }

    public function test_doc30_ca24_las_versiones_marcadas_juntas_van_en_una_linea(): void
    {
        $this->como_(RolDependencia::Lectura);
        $marca = ['desactualizado_en' => now(), 'desactualizado_accion' => 'capacidad'];
        $this->cierre->forceFill($marca)->save();
        $v2 = Cierre::factory()->en($this->sede)->create(['version' => 2] + $marca);

        $desactualizadas = Livewire::test(Cierres::class)->instance()->eventos($v2)->where('titulo', 'Quedaron desactualizadas v1 y v2');
        $this->assertCount(1, $desactualizadas);
        $this->assertSame('Cambiar la capacidad de la sede', $desactualizadas->first()['detalle']);
    }

    public function test_doc30_ca25_no_hay_accion_ni_direccion_para_cerrar_borrar_o_reemplazar(): void
    {
        $this->como_(RolDependencia::Administracion);

        $tabla = Livewire::test(Cierres::class)->instance()->getTable();
        $this->assertSame([], array_keys($tabla->getHeaderActions()));
        $this->assertEqualsCanonicalizing(['descargar', 'historial', 'reabrir'], array_keys($tabla->getFlatActions()));
        $this->assertSame([], array_keys($tabla->getBulkActions()));

        // Con {cierre} solo hay una dirección, de lectura; la de la pantalla es otra GET.
        $conCierre = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->getName() ?? '', 'ingresos-egresos.cierres'));
        $this->assertSame(['ingresos-egresos.cierres', 'ingresos-egresos.cierres.descargar'], $conCierre->map->getName()->sort()->values()->all());
        $conCierre->each(fn ($r) => $this->assertSame(['GET', 'HEAD'], $r->methods()));
    }
}
