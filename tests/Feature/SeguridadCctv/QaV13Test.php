<?php

namespace Tests\Feature\SeguridadCctv;

use App\Enums\RolDependencia;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\User;
use App\Notifications\CasoCctvAtendido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** QA de la v1.3 (CCTV-15 y CCTV-16). Pruebas que demuestran fallos o fijan lo que no debe romperse. */
class QaV13Test extends TestCase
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
        $this->responsable = $this->usuario(RolDependencia::Edicion, casilla: true);

        $this->token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($this->token)->create(['tipo' => 'seguridad_cctv']);
    }

    private function usuario(RolDependencia $rol, ?Componente $componente = null, bool $casilla = false): User
    {
        $usuario = $this->usuarioCon($rol, $this->dependencia, $componente ?? $this->calle);
        $usuario->dependencias()->updateExistingPivot($this->dependencia->id, ['responsable_cctv' => $casilla]);

        return $usuario;
    }

    private function persona(?Nodo $nodo = null): Colaborador
    {
        $persona = Colaborador::factory()->en($this->calle, $nodo)->create(['documento' => '1017000111', 'nombre' => 'José Amaya Pérez']);
        Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHours(3)]);

        return $persona;
    }

    private function nodo(array $datos = []): Nodo
    {
        return Nodo::factory()->create($datos + ['componente_id' => $this->calle->id]);
    }

    private function caso(array $datos = []): CasoCctv
    {
        return CasoCctv::factory()->de($this->calle)->create($datos + ['numero' => 1, 'requerido_at' => now()->subMinutes(30)]);
    }

    /** @param  array<string, mixed>  $datos */
    private function atender(array $datos = []): TestResponse
    {
        return $this->post(route('cctv.atender', ['token' => $this->token]), $datos + [
            'cedula' => '1017000111', 'numero' => '1', 'evidencia1' => $this->archivoJpg('uno.jpg'), 'derivacion_realizada' => 'si',
        ]);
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

    /**
     * FALLO ESPERADO. El aviso se envía a todo usuario con la casilla «responsable_cctv» en el
     * componente, sin mirar el rol. La casilla de Lectura no tiene efecto (spec §3, CA-04), así
     * que Lectura no debería recibir el aviso con el nombre de la persona de campo: no entra al
     * módulo y la ficha le daría 403. Reproducción: un Lectura con la casilla guardada (lo que
     * UsuarioController::casilla() deja, porque solo mira el módulo, no el rol).
     */
    public function test_qa_lectura_con_casilla_no_recibe_el_aviso_de_cctv(): void
    {
        Notification::fake();
        $this->persona($this->nodo());
        $this->caso();
        $lectura = $this->usuario(RolDependencia::Lectura, casilla: true);

        $this->atender()->assertSessionHasNoErrors();

        Notification::assertNotSentTo($lectura, CasoCctvAtendido::class);
    }

    /**
     * FALLO ESPERADO. CA-30 trata un nodo inactivo como «sin nodo» (persona() solo devuelve el
     * activo). En el enlace, $colaborador->nodo_id se toma sin mirar si está activo: el caso
     * queda con un nodo inactivo y no se pregunta el nodo activo del componente. Spec §11 pide
     * elegir un nodo «activo» cuando ninguno «tiene» nodo; un nodo inactivo no cuenta.
     */
    public function test_qa_persona_con_nodo_inactivo_no_deja_el_caso_con_ese_nodo(): void
    {
        $inactivo = $this->nodo(['activo' => false]);
        $this->persona($inactivo);
        $this->caso();

        $this->atender();

        $caso = CasoCctv::first();
        $this->assertNotSame($inactivo->id, $caso->nodo_id, 'El caso quedó con un nodo inactivo.');
    }

    /** Un usuario inactivo con la casilla no recibe el aviso (pasa: lo fijamos). */
    public function test_qa_usuario_inactivo_no_recibe_el_aviso(): void
    {
        Notification::fake();
        $this->persona($this->nodo());
        $this->caso();
        $inactivo = $this->usuario(RolDependencia::Coordinacion);
        $inactivo->update(['activo' => false]);

        $this->atender()->assertSessionHasNoErrors();

        Notification::assertNotSentTo($inactivo, CasoCctvAtendido::class);
    }

    /** Un error de nodo no deja documentos ni archivos físicos (pasa: lo fijamos). */
    public function test_qa_error_de_nodo_no_deja_fotos_ni_archivos(): void
    {
        $this->persona();
        $this->caso();
        $this->nodo(); // con nodos activos el nodo es obligatorio (CA-19)

        $this->atender([
            'evidencia2' => $this->archivoJpg('dos.jpg'),
            'evidencia3' => $this->archivoJpg('tres.jpg'),
        ])->assertSessionHasErrors('nodo_id');

        $this->assertSame(0, Documento::count());
        $this->assertSame([], Storage::disk(config('repositorio.disco'))->allFiles());
        $this->assertSame(CasoCctv::ABIERTO, CasoCctv::first()->estado);
    }

    /** El texto de «Otro» no se guarda junto a un punto de la lista (pasa: lo fijamos). */
    public function test_qa_texto_de_otro_con_un_punto_de_la_lista_no_se_guarda(): void
    {
        $punto = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque de Berrío', 'activo' => true]);

        $this->registrar(['punto_critico' => (string) $punto->id, 'punto_critico_otro' => 'Texto que sobra'])
            ->assertSessionHasNoErrors();

        $caso = CasoCctv::first();
        $this->assertSame($punto->id, $caso->punto_critico_id);
        $this->assertNull($caso->punto_critico_otro);
    }

    /** «Otro» con solo espacios no pasa (pasa: lo fijamos). Y tampoco pasan más de 255 caracteres. */
    public function test_qa_otro_con_solo_espacios_o_muy_largo_se_rechaza(): void
    {
        $this->registrar(['punto_critico' => 'otro', 'punto_critico_otro' => '     '])
            ->assertSessionHasErrors('punto_critico_otro');
        $this->registrar(['punto_critico' => 'otro', 'punto_critico_otro' => str_repeat('a', 256)])
            ->assertSessionHasErrors('punto_critico_otro');

        $this->assertSame(0, CasoCctv::count());
    }

    /** Al corregir, cambiar de «Otro» a un punto de la lista limpia el texto, y al revés (pasa). */
    public function test_qa_corregir_de_otro_a_lista_y_de_lista_a_otro_limpia_el_campo_contrario(): void
    {
        $punto = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque de Berrío', 'activo' => true]);
        $caso = $this->caso(['punto_critico_otro' => 'Esquina de la 65']);

        $this->corregir($caso, ['punto_critico' => (string) $punto->id])->assertSessionHasNoErrors();
        $caso->refresh();
        $this->assertSame($punto->id, $caso->punto_critico_id);
        $this->assertNull($caso->punto_critico_otro);

        $this->corregir($caso, ['punto_critico' => 'otro', 'punto_critico_otro' => 'Otra esquina'])->assertSessionHasNoErrors();
        $caso->refresh();
        $this->assertNull($caso->punto_critico_id);
        $this->assertSame('Otra esquina', $caso->punto_critico_otro);
    }

    /** Al corregir, un punto de otro componente o inactivo nuevo se rechaza (pasa: lo fijamos). */
    public function test_qa_corregir_no_acepta_punto_de_otro_componente_ni_inactivo(): void
    {
        $otro = Componente::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $ajeno = PuntoCritico::create(['componente_id' => $otro->id, 'nombre' => 'Ajeno', 'activo' => true]);
        $inactivo = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Viejo', 'activo' => false]);
        $caso = $this->caso();

        $this->corregir($caso, ['punto_critico' => (string) $ajeno->id])->assertSessionHasErrors('punto_critico');
        $this->corregir($caso, ['punto_critico' => (string) $inactivo->id])->assertSessionHasErrors('punto_critico');

        $this->assertNull($caso->fresh()->punto_critico_id);
    }

    /** La respuesta pública del caso solo trae claves de atención y nombres de nodo (pasa: lo fijamos). */
    public function test_qa_la_respuesta_publica_del_caso_no_trae_datos_personales(): void
    {
        $this->persona();
        $this->caso();
        $this->nodo(['nombre' => 'Nodo Norte']);

        $json = $this->postJson(route('cctv.caso', ['token' => $this->token]), ['cedula' => '1017000111', 'numero' => '1'])
            ->assertOk()->json();

        $this->assertSame(['codigo', 'descripcion', 'ubicacion', 'comuna', 'nodos', 'soporte'], array_keys($json));
        $this->assertSame(['id', 'nombre'], array_keys($json['nodos'][0]));
        $this->assertStringNotContainsString('José Amaya', json_encode($json));
        $this->assertStringNotContainsString('1017000111', json_encode($json));
    }

    /** La ficha del aviso abre para quien lo recibe, y el Lectura recibe 403 (pasa: lo fijamos). */
    public function test_qa_el_enlace_del_aviso_abre_la_ficha_para_quien_lo_recibe(): void
    {
        $this->persona($this->nodo());
        $caso = $this->caso();
        $lider = $this->usuario(RolDependencia::Administracion);
        $lectura = $this->usuario(RolDependencia::Lectura, casilla: true);

        $this->atender()->assertSessionHasNoErrors();

        $this->actingAs($lider)->withSession(['dependencia_id' => $this->dependencia->id])
            ->get(route('admin.turnos.cctv.show', $caso))->assertOk();
        $this->actingAs($this->responsable)->withSession(['dependencia_id' => $this->dependencia->id])
            ->get(route('admin.turnos.cctv.show', $caso))->assertOk();
        $this->actingAs($lectura)->withSession(['dependencia_id' => $this->dependencia->id])
            ->get(route('admin.turnos.cctv.show', $caso))->assertForbidden();
    }
}
