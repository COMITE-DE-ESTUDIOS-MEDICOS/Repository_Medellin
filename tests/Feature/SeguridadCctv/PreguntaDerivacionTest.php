<?php

namespace Tests\Feature\SeguridadCctv;

use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** DOC-33 v1.5: pregunta «¿Se hizo la derivación?». */
class PreguntaDerivacionTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private User $responsable;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $jose = Colaborador::factory()->en($this->calle, Nodo::factory()->create(['componente_id' => $this->calle->id]))->create(['documento' => '1017000111']);
        Marcacion::factory()->de($jose)->create(['marcada_at' => now()->subHours(3)]);

        $this->token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($this->token)->create(['tipo' => 'seguridad_cctv']);

        $this->responsable = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->calle);
        $this->responsable->dependencias()->updateExistingPivot($this->dependencia->id, ['responsable_cctv' => true]);
        $this->responsable->unsetRelation('dependencias');
    }

    private function caso(array $datos = []): CasoCctv
    {
        return CasoCctv::factory()->de($this->calle)->create($datos + ['numero' => 1, 'requerido_at' => now()->subMinutes(85)]);
    }

    private function atender(array $datos = []): TestResponse
    {
        return $this->post(route('cctv.atender', ['token' => $this->token]), $datos + [
            'cedula' => '1017000111', 'numero' => '1', 'evidencia1' => $this->archivoJpg('uno.jpg'),
        ]);
    }

    private function cerrarSinEnlace(CasoCctv $caso, array $datos = []): TestResponse
    {
        return $this->actingAs($this->responsable)->patch(route('admin.turnos.cctv.cerrar-sin-enlace', $caso), $datos + [
            'atendido_at' => now()->subMinutes(5)->format('Y-m-d\TH:i'),
            'motivo_cierre_sin_enlace' => 'Se resolvió por radio.',
        ]);
    }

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

    private function derivacion(CasoCctv $caso): ?bool
    {
        return CasoCctv::withoutGlobalScopes()->find($caso->id)->derivacion_realizada;
    }

    public function test_doc33_ca38_el_enlace_rechaza_sin_respuesta_o_con_otro_valor(): void
    {
        $caso = $this->caso();

        foreach ([[], ['derivacion_realizada' => ''], ['derivacion_realizada' => '1'], ['derivacion_realizada' => 'quizas']] as $datos) {
            $this->atender($datos)->assertSessionHasErrors('derivacion_realizada');
            $this->assertSame(CasoCctv::ABIERTO, $caso->fresh()->estado);
            $this->assertNull($this->derivacion($caso));
        }

        $this->atender()->assertSessionHasErrors(['derivacion_realizada' => 'Responde si se hizo la derivación.']);
    }

    public function test_doc33_ca39_si_y_no_guardan_sin_crear_nada_mas(): void
    {
        foreach (['si' => true, 'no' => false] as $envio => $esperado) {
            $caso = $this->caso(['numero' => $envio === 'si' ? 1 : 2]);

            $this->atender(['numero' => (string) $caso->numero, 'derivacion_realizada' => $envio])->assertSessionHasNoErrors();

            $this->assertSame($esperado, $this->derivacion($caso));
            $this->assertSame(CasoCctv::ATENDIDO, CasoCctv::withoutGlobalScopes()->find($caso->id)->estado);
        }

        $this->assertDatabaseCount('derivaciones', 0);
    }

    public function test_doc33_ca41_cerrar_sin_enlace_exige_la_respuesta_y_cerrar_caso_deja_guion(): void
    {
        $caso = $this->caso();

        foreach ([[], ['derivacion_realizada' => ''], ['derivacion_realizada' => '1']] as $datos) {
            $this->cerrarSinEnlace($caso, $datos)->assertSessionHasErrorsIn('cierreSinEnlace', 'derivacion_realizada');
            $this->assertSame(CasoCctv::ABIERTO, $caso->fresh()->estado);
        }

        $this->cerrarSinEnlace($caso, ['derivacion_realizada' => 'no'])->assertSessionHasNoErrors();
        $this->assertSame([CasoCctv::CERRADO, false], [$caso->fresh()->estado, $this->derivacion($caso)]);

        $atendido = $this->caso(['numero' => 2, 'estado' => CasoCctv::ATENDIDO, 'atendido_at' => now()->subMinutes(10)]);
        $this->actingAs($this->responsable)->patch(route('admin.turnos.cctv.cerrar', $atendido))->assertSessionHasNoErrors();
        $this->assertSame([CasoCctv::CERRADO, null], [$atendido->fresh()->estado, $this->derivacion($atendido)]);
    }

    public function test_doc33_ca42_corregir_cambia_la_respuesta_solo_en_atendido_y_audita(): void
    {
        $caso = $this->caso(['estado' => CasoCctv::ATENDIDO, 'atendido_at' => now()->subMinutes(10), 'derivacion_realizada' => true]);

        // Mismo valor: no es un cambio.
        $this->corregir($caso, ['derivacion_realizada' => 'si'])->assertSessionHasNoErrors();
        $this->assertSame(0, Auditoria::where('accion', 'caso_cctv.corregido')->whereNotNull('datos->cambios->derivacion_realizada')->count());

        // Valor inválido: se rechaza.
        $this->corregir($caso, ['derivacion_realizada' => '1'])->assertSessionHasErrors('derivacion_realizada');

        $this->corregir($caso, ['derivacion_realizada' => 'no'])->assertSessionHasNoErrors();
        $this->assertFalse($this->derivacion($caso));
        $cambio = Auditoria::where('accion', 'caso_cctv.corregido')->latest('id')->first()->datos['cambios']['derivacion_realizada'];
        $this->assertSame(['antes' => 'Sí', 'despues' => 'No'], $cambio);

        // Vacío o ausente: no cambia.
        $this->corregir($caso, ['derivacion_realizada' => ''])->assertSessionHasNoErrors();
        $this->corregir($caso)->assertSessionHasNoErrors();
        $this->assertFalse($this->derivacion($caso));

        // Atendido sin respuesta: se corrige otro campo sin contestarla, y contestarla se ve como «—» → «Sí».
        $viejo = $this->caso(['numero' => 2, 'estado' => CasoCctv::ATENDIDO, 'atendido_at' => now()->subMinutes(10)]);
        $this->corregir($viejo, ['ubicacion' => 'Otro lugar'])->assertSessionHasNoErrors();
        $this->assertNull($this->derivacion($viejo));
        $this->corregir($viejo, ['derivacion_realizada' => 'si'])->assertSessionHasNoErrors();
        $this->assertSame(['antes' => '—', 'despues' => 'Sí'], Auditoria::where('accion', 'caso_cctv.corregido')->latest('id')->first()->datos['cambios']['derivacion_realizada']);

        // Abierto, Cerrado o Anulado: no cambia (en Cerrado y Anulado la política lo impide).
        $abierto = $this->caso(['numero' => 3]);
        $this->corregir($abierto, ['derivacion_realizada' => 'si'])->assertSessionHasNoErrors();
        $this->assertNull($this->derivacion($abierto));
        foreach ([CasoCctv::CERRADO, CasoCctv::ANULADO] as $n => $estado) {
            $otro = $this->caso(['numero' => 4 + $n, 'estado' => $estado, 'derivacion_realizada' => true]);
            $this->corregir($otro, ['derivacion_realizada' => 'no'])->assertForbidden();
            $this->assertTrue($this->derivacion($otro));
        }
    }

    public function test_doc33_ca42_registrar_un_caso_ignora_el_campo(): void
    {
        $this->actingAs($this->responsable)->post(route('admin.turnos.cctv.store'), [
            'clave_formulario' => (string) Str::uuid(),
            'entidad' => 'policia',
            'requerido_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'descripcion' => 'Persona sospechosa.',
            'ubicacion' => 'Cra. 65 #97-121',
            'comuna' => 5,
            'derivacion_realizada' => 'si',
        ])->assertSessionHasNoErrors();

        $this->assertNull(CasoCctv::withoutGlobalScopes()->latest('id')->first()->derivacion_realizada);
    }

    public function test_doc33_ca40_derivacion_legible_si_no_y_guion(): void
    {
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);

        $textos = [];
        foreach ([true, false, null] as $valor) {
            $caso = CasoCctv::factory()->de($calle)->create(['derivacion_realizada' => $valor]);
            $textos[] = CasoCctv::withoutGlobalScopes()->find($caso->id)->derivacionLegible();
        }

        $this->assertSame(['Sí', 'No', '—'], $textos);
    }

    public function test_doc33_ca40_la_ficha_y_el_excel_muestran_si_no_y_guion(): void
    {
        $esperado = [];
        foreach ([[true, 'Sí'], [false, 'No'], [null, '—']] as $i => [$valor, $texto]) {
            $caso = $this->caso(['numero' => $i + 1, 'requerido_at' => now()->subHours(5 - $i), 'derivacion_realizada' => $valor]);
            $esperado[$caso->codigo()] = $texto;

            $html = $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.show', $caso))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<dt[^>]*>¿Se hizo la derivación\?<\/dt><dd[^>]*>'.preg_quote($texto, '/').'<\/dd>/u', $html);
        }

        $ruta = $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.exportar'))->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($ruta);
        preg_match_all('/<row [^>]*>.*?<\/row>/s', $zip->getFromName('xl/worksheets/sheet1.xml'), $filas);

        $ultimas = [];
        foreach ($filas[0] as $fila) {
            preg_match_all('/<t[^>]*>(.*?)<\/t>/s', $fila, $celdas);
            $ultimas[$celdas[1][0]] = end($celdas[1]);
        }

        $this->assertSame('¿Se hizo la derivación?', $ultimas['Caso']);
        unset($ultimas['Caso']);
        $this->assertSame($esperado, $ultimas);
    }

    public function test_doc33_ca38_ca41_ca42_los_formularios_traen_el_select(): void
    {
        $abierto = $this->caso();
        $enlace = $this->get(route('cctv.enlace', ['token' => $this->token]))->assertSee('name="derivacion_realizada" required', false)->getContent();
        $this->assertSame(
            [true, true],
            [strpos($enlace, 'data-titulo="Evidencias"') < strpos($enlace, 'name="derivacion_realizada"'), strpos($enlace, 'name="derivacion_realizada"') < strpos($enlace, 'Evidencia #1')],
        );
        $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.show', $abierto))->assertSee('name="derivacion_realizada" required', false);
        $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.edit', $abierto))->assertDontSee('name="derivacion_realizada"', false);

        $atendido = $this->caso(['numero' => 2, 'estado' => CasoCctv::ATENDIDO, 'atendido_at' => now()->subMinutes(10)]);
        $this->actingAs($this->responsable)->get(route('admin.turnos.cctv.edit', $atendido))->assertSee('name="derivacion_realizada"', false);
    }
}
