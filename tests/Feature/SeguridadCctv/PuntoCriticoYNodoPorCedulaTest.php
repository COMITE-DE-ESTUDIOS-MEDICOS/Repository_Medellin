<?php

namespace Tests\Feature\SeguridadCctv;

use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;use ZipArchive;

/** CCTV-15 (spec v1.3): punto crítico con «Otro» (CA-29) y nodo de la persona por cédula (CA-30). */
class PuntoCriticoYNodoPorCedulaTest extends TestCase
{
    use RefreshDatabase;

    private Componente $calle;

    private User $responsable;

    private PuntoCritico $parque;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::today()->setTime(11, 0));
        $dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->parque = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque de Berrío', 'activo' => true]);

        $this->responsable = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $this->calle);
        $this->responsable->dependencias()->updateExistingPivot($dependencia->id, ['responsable_cctv' => true]);
        $this->responsable->unsetRelation('dependencias');
    }

    /** @param  array<string, mixed>  $datos */
    private function registrar(array $datos = []): TestResponse
    {
        return $this->actingAs($this->responsable)->post(route('admin.turnos.cctv.store'), $datos + [
            'clave_formulario' => (string) Str::uuid(),
            'entidad' => 'policia',
            'requerido_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'descripcion' => 'Persona sospechosa frente al CAI.',
            'ubicacion' => 'Cra. 65 #97-121',
            'comuna' => 5,
        ]);
    }

    /** @param  array<string, mixed>  $datos */
    private function corregir(CasoCctv $caso, array $datos = []): TestResponse
    {
        return $this->actingAs($this->responsable)->put(route('admin.turnos.cctv.update', $caso), $datos + [
            'entidad' => 'policia',
            'requerido_at' => $caso->requerido_at->format('Y-m-d\TH:i'),
            'descripcion' => $caso->descripcion,
            'ubicacion' => $caso->ubicacion,
            'comuna' => 5,
        ]);
    }

    private function excel(): string
    {
        $ruta = $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.exportar'))->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $zip->open($ruta);

        return $zip->getFromName('xl/worksheets/sheet1.xml');
    }

    public function test_ca29_un_punto_activo_del_componente_se_acepta_y_es_opcional(): void
    {
        $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.create'))
            ->assertOk()->assertSee('Parque de Berrío')->assertSee('Otro');

        $this->registrar(['punto_critico' => (string) $this->parque->id])->assertSessionHasNoErrors();
        $this->registrar()->assertSessionHasNoErrors();

        $this->assertSame($this->parque->id, CasoCctv::where('numero', 1)->sole()->punto_critico_id);
        $this->assertNull(CasoCctv::where('numero', 2)->sole()->punto_critico_id);
    }

    public function test_ca29_otro_exige_cual_y_se_guarda_el_texto(): void
    {
        $this->registrar(['punto_critico' => 'otro'])->assertSessionHasErrors('punto_critico_otro');
        $this->registrar(['punto_critico' => 'otro', 'punto_critico_otro' => '  Estación Poblado '])->assertSessionHasNoErrors();

        $caso = CasoCctv::sole();
        $this->assertNull($caso->punto_critico_id);
        $this->assertSame('Estación Poblado', $caso->punto_critico_otro);

        // Con un punto de la lista, el texto de «Otro» no se guarda.
        $this->registrar(['punto_critico' => (string) $this->parque->id, 'punto_critico_otro' => 'sobra'])->assertSessionHasNoErrors();
        $this->assertNull(CasoCctv::where('numero', 2)->sole()->punto_critico_otro);
    }

    public function test_ca29_un_punto_de_otro_componente_o_inactivo_se_rechaza(): void
    {
        $basica = Componente::factory()->create(['dependencia_id' => $this->calle->dependencia_id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $ajeno = PuntoCritico::create(['componente_id' => $basica->id, 'nombre' => 'Punto de Básica', 'activo' => true]);
        $inactivo = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Punto cerrado', 'activo' => false]);

        $this->registrar(['punto_critico' => (string) $ajeno->id])->assertSessionHasErrors('punto_critico');
        $this->registrar(['punto_critico' => (string) $inactivo->id])->assertSessionHasErrors('punto_critico');
        $this->registrar(['punto_critico' => '99999'])->assertSessionHasErrors('punto_critico');
        $this->assertSame(0, CasoCctv::count());

        $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.create'))
            ->assertDontSee('Punto de Básica')->assertDontSee('Punto cerrado');
    }

    public function test_ca29_la_ficha_y_el_excel_muestran_el_punto_o_sin_punto_critico(): void
    {
        $con = CasoCctv::factory()->de($this->calle)->create(['numero' => 1, 'punto_critico_id' => $this->parque->id]);
        $otro = CasoCctv::factory()->de($this->calle)->create(['numero' => 2, 'punto_critico_otro' => 'Estación Poblado']);
        $sin = CasoCctv::factory()->de($this->calle)->create(['numero' => 3]);

        foreach ([[$con, 'Parque de Berrío'], [$otro, 'Estación Poblado'], [$sin, 'Sin punto crítico']] as [$caso, $texto]) {
            $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.show', $caso))
                ->assertOk()->assertSee('Punto crítico')->assertSee($texto);
        }

        $hoja = $this->excel();
        $this->assertStringContainsString('Punto crítico', $hoja);
        $this->assertStringContainsString('Parque de Berrío', $hoja);
        $this->assertStringContainsString('Estación Poblado', $hoja);
        $this->assertStringContainsString('Sin punto crítico', $hoja);
    }

    public function test_ca29_corregir_cambia_el_punto_y_lo_audita_con_antes_y_despues(): void
    {
        $caso = CasoCctv::factory()->de($this->calle)->create(['numero' => 1, 'punto_critico_id' => $this->parque->id]);

        $this->corregir($caso, ['punto_critico' => 'otro', 'punto_critico_otro' => 'Estación Poblado'])->assertSessionHasNoErrors();

        $caso->refresh();
        $this->assertNull($caso->punto_critico_id);
        $this->assertSame('Estación Poblado', $caso->punto_critico_otro);

        $cambios = Auditoria::latest('id')->first()->datos['cambios'];
        $this->assertSame($this->parque->id, $cambios['punto_critico_id']['antes']);
        $this->assertNull($cambios['punto_critico_id']['despues']);
        $this->assertSame('Estación Poblado', $cambios['punto_critico_otro']['despues']);

        // Un punto que se inactiva después sigue en el caso al corregir otra cosa.
        $this->corregir($caso, ['punto_critico' => (string) $this->parque->id])->assertSessionHasNoErrors();
        $this->parque->update(['activo' => false]);
        $this->corregir($caso->refresh(), ['punto_critico' => (string) $this->parque->id, 'ubicacion' => 'Otra'])->assertSessionHasNoErrors();
    }

    public function test_ca30_la_cedula_devuelve_el_nodo_activo_de_la_persona_y_nada_de_otro_componente(): void
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id]);
        $sinNodo = Colaborador::factory()->en($this->calle)->create(['documento' => '1017000555', 'nodo_id' => null]);
        Colaborador::factory()->en($this->calle, $nodo)->create(['documento' => '1017000111', 'nombre' => 'José Amaya Pérez']);
        $basica = Componente::factory()->create(['dependencia_id' => $this->calle->dependencia_id, 'nombre' => 'Básica', 'slug' => 'basica']);
        Colaborador::factory()->en($basica, Nodo::factory()->create(['componente_id' => $basica->id]))->create(['documento' => '1017000333']);
        $ruta = route('admin.turnos.cctv.persona');

        $this->actingAs($this->responsable)->postJson($ruta, ['cedula' => '1.017.000.111'])
            ->assertOk()->assertExactJson(['nombre' => 'José Amaya Pérez', 'nodo' => ['id' => $nodo->id, 'nombre' => $nodo->nombre]]);
        $this->actingAs($this->responsable)->postJson($ruta, ['cedula' => $sinNodo->documento])
            ->assertOk()->assertJsonPath('nodo', null);
        $this->actingAs($this->responsable)->postJson($ruta, ['cedula' => '1017000333'])
            ->assertOk()->assertExactJson(['nombre' => null, 'nodo' => null]);

        $nodo->update(['activo' => false]);
        $this->actingAs($this->responsable)->postJson($ruta, ['cedula' => '1017000111'])->assertJsonPath('nodo', null);

        // La pantalla lleva el script que llena el nodo solo si está vacío.
    }
}
