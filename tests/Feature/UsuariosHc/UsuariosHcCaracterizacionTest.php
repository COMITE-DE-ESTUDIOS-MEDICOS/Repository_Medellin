<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\CaracterizacionUsuarioHc;
use App\Models\Cie10;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Pais;
use App\Models\RespuestaUsuarioHc;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use App\Services\FichasUsuariosHc;
use Carbon\Carbon;
use Database\Seeders\AccesoPorComponenteSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** DOC-26 (UHC-14, plan D7 y D8): guardar y leer la caracterización, con historial y auditoría. */
class UsuariosHcCaracterizacionTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $basica;

    private Componente $estabilizacion;

    private Componente $calle;

    private User $editor;

    private UsuarioHc $ficha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->basica = $this->componente('Básica', 'basica', ['usuarios_hc']);
        $this->estabilizacion = $this->componente('Estabilización', 'estabilizacion', ['usuarios_hc']);
        $this->calle = $this->componente('Calle', 'calle', AccesoPorComponenteSeeder::MODULOS_CALLE);
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez']);
    }

    private function componente(string $nombre, string $slug, array $modulos): Componente
    {
        return Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => $nombre, 'slug' => $slug, 'modulos' => $modulos]);
    }

    /** Lo que hace el middleware en una petición: la dependencia y el componente donde está parado. */
    private function parado(User $usuario, Componente $componente): void
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($componente);

        $this->actingAs($usuario);
    }

    /** Guarda con la ficha tal como está y su revisión, como lo haría el formulario recién abierto. */
    private function guardar(array $datos, ?string $motivo = null, ?int $revision = null, ?User $usuario = null, ?Componente $en = null): array
    {
        $ficha = $this->ficha->fresh();
        $this->parado($usuario ?? $this->editor, $en ?? $this->basica);

        return app(FichasUsuariosHc::class)->guardarCaracterizacion($ficha, $datos, $revision ?? $ficha->revision, $motivo);
    }

    private function errores(callable $trabajo): array
    {
        try {
            $trabajo();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Debía rechazarse.');
    }

    private function respuesta(string $campo, string $opcion, string $texto, bool $principal = false, ?UsuarioHc $ficha = null): RespuestaUsuarioHc
    {
        return RespuestaUsuarioHc::create(['usuario_hc_id' => ($ficha ?? $this->ficha)->id, 'campo' => $campo, 'fuente' => 'x',
            'opcion' => $opcion, 'texto' => $texto, 'principal' => $principal]);
    }

    private function cie10(string $codigo, string $nombre, bool $habilitado = true): Cie10
    {
        return Cie10::create(['codigo' => $codigo, 'nombre' => $nombre, 'habilitado' => $habilitado]);
    }

    private function opciones(string $campo): array
    {
        return RespuestaUsuarioHc::where('usuario_hc_id', $this->ficha->id)->where('campo', $campo)->orderBy('opcion')->pluck('texto', 'opcion')->all();
    }

    public function test_doc26_ca09_se_guarda_con_todo_vacio_y_con_solo_algunos_campos(): void
    {
        // Todo vacío: nada que guardar, nada se escribe.
        $this->assertSame([], $this->guardar(['escolaridad' => null, 'sustancias' => [], 'fecha_nacimiento' => '', 'calle_anios' => null]));
        $this->assertSame(0, CaracterizacionUsuarioHc::count() + RespuestaUsuarioHc::count() + CambioUsuarioHc::count());
        $this->assertSame(0, $this->ficha->fresh()->revision);

        // Solo algunos.
        $this->assertSame(['Escolaridad', 'Comuna o corregimiento donde permanece o vive'],
            $this->guardar(['escolaridad' => 'tecnico', 'comuna' => '5']));

        $this->parado($this->editor, $this->basica);
        $estado = app(FichasUsuariosHc::class)->caracterizacion($this->ficha->fresh());
        $this->assertSame('tecnico', $estado['valores']['escolaridad']);
        $this->assertSame('5', $estado['valores']['comuna']);
        // Lo vacío queda «no informado»: ni «No», ni cero, ni lista vacía con texto.
        $this->assertNull($estado['valores']['red_apoyo']);
        $this->assertSame([], $estado['valores']['sustancias']);
        $this->assertNull($estado['valores']['calle_anios']);
        $this->assertSame('Sin información', $estado['edad']);
        $this->assertSame(1, $estado['revision']);
    }

    public function test_doc26_ca10_no_consume_y_ninguna_no_se_guardan_con_otras(): void
    {
        $e = $this->errores(fn () => $this->guardar(['sustancias' => ['no_consume', 'alcohol']]));
        $this->assertArrayHasKey('sustancias', $e);
        $this->assertStringContainsString('No consume', $e['sustancias'][0]);

        $this->assertArrayHasKey('discapacidad', $this->errores(fn () => $this->guardar(['discapacidad' => ['ninguna', 'visual']])));
        $this->assertArrayHasKey('discapacidad', $this->errores(fn () => $this->guardar(['discapacidad' => ['ninguna', 'sin_informacion']])));
        $this->assertSame(0, RespuestaUsuarioHc::count());

        // Solas sí.
        $this->guardar(['sustancias' => ['no_consume'], 'discapacidad' => ['sin_informacion']]);
        $this->assertSame(2, RespuestaUsuarioHc::count());
    }

    public function test_doc26_ca11_el_tiempo_en_calle_se_guarda_por_separado_sin_convertir(): void
    {
        $this->guardar(['calle_anios' => '2', 'calle_meses' => '', 'calle_semanas' => 0]);

        $car = CaracterizacionUsuarioHc::firstOrFail();
        $this->assertSame(2, $car->calle_anios);
        $this->assertNull($car->calle_meses);   // no informado, no 0
        $this->assertSame(0, $car->calle_semanas);

        foreach (['-1', '1.5', 'abc', 70000, '99999'] as $malo) {
            $this->assertArrayHasKey('calle_meses', $this->errores(fn () => $this->guardar(['calle_meses' => $malo])), (string) $malo);
        }
        $this->assertNull($car->fresh()->calle_meses);
    }

    public function test_doc26_ca12_la_edad_se_calcula_y_una_fecha_futura_se_rechaza(): void
    {
        $zona = config('repositorio.horario.zona');
        $manana = Carbon::tomorrow($zona)->toDateString();
        $this->assertArrayHasKey('fecha_nacimiento', $this->errores(fn () => $this->guardar(['fecha_nacimiento' => $manana])));
        $this->assertArrayHasKey('fecha_nacimiento', $this->errores(fn () => $this->guardar(['fecha_nacimiento' => '2020-02-31'])));
        $this->assertArrayHasKey('fecha_nacimiento', $this->errores(fn () => $this->guardar(['fecha_nacimiento' => 'ayer'])));

        // La de ingreso no tiene regla de fecha: una futura se acepta (PA-24).
        $this->guardar(['fecha_nacimiento' => Carbon::today($zona)->subYears(30)->subDay()->toDateString(), 'fecha_ingreso_sistema' => $manana]);

        $this->parado($this->editor, $this->basica);
        $estado = app(FichasUsuariosHc::class)->caracterizacion($this->ficha->fresh());
        $this->assertSame(30, $estado['edad']);
        $this->assertSame($manana, $estado['valores']['fecha_ingreso_sistema']);
    }

    public function test_doc26_ca13_solo_quien_edita_su_componente_guarda_y_abre(): void
    {
        $otroComponente = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->estabilizacion);
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $deCalle = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);

        foreach ([$otroComponente, $lectura, $deCalle] as $usuario) {
            $this->actingAs($usuario)->get(route('usuarios-hc.caracterizacion', $this->ficha))->assertForbidden();
        }
        foreach ([[$otroComponente, $this->estabilizacion], [$lectura, $this->basica]] as [$usuario, $en]) {
            try {
                $this->guardar(['escolaridad' => 'tecnico'], null, null, $usuario, $en);
                $this->fail('Debía rechazarse.');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame(0, RespuestaUsuarioHc::count());

        // Quien sí puede: Edición del componente de registro y el coordinador líder, parado en cualquiera.
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->actingAs($this->editor)->get(route('usuarios-hc.caracterizacion', $this->ficha))->assertOk()->assertSee('Ana Gómez');
        $this->actingAs($lider)->withSession(['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->estabilizacion->id])
            ->get(route('usuarios-hc.caracterizacion', $this->ficha))->assertOk();
        $this->guardar(['escolaridad' => 'tecnico']);
        $this->guardar(['escolaridad' => 'tecnico', 'red_apoyo' => 'si'], null, null, $lider, $this->estabilizacion);
        $this->assertSame(2, RespuestaUsuarioHc::count());
    }

    public function test_doc26_ca31_ficha_de_otra_dependencia_da_no_encontrado_en_la_ruta(): void
    {
        $otra = Dependencia::factory()->create();
        $componenteAjeno = Componente::factory()->create(['dependencia_id' => $otra->id, 'modulos' => ['usuarios_hc']]);
        $ajena = UsuarioHc::factory()->en($componenteAjeno)->create();

        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->darRol($lider, RolDependencia::Administracion, $otra);
        $sesion = ['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id];

        $this->actingAs($this->editor)->get(route('usuarios-hc.caracterizacion', $ajena))->assertNotFound();
        $this->actingAs($lider)->withSession($sesion)->get(route('usuarios-hc.caracterizacion', $ajena))->assertNotFound();
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::UsuarioHcConsultado->value)->count());

        // La ruta lleva su permiso y el módulo, y solo recibe números.
        $ruta = Route::getRoutes()->getByName('usuarios-hc.caracterizacion');
        $this->assertContains('can:verCaracterizacion,usuarioHc', $ruta->gatherMiddleware());
        $this->assertContains('can:modulo,usuarios_hc', array_map(fn ($m) => is_string($m) ? str_replace("'", '', $m) : '', $ruta->gatherMiddleware()));
        $this->actingAs($this->editor)->get('/usuarios-hc/abc/caracterizacion')->assertNotFound();
    }

    public function test_doc26_ca17_abrir_la_caracterizacion_queda_en_la_auditoria_una_vez_y_sin_valores(): void
    {
        $this->respuesta('escolaridad', 'tecnico', 'Técnico');

        $this->actingAs($this->editor)->get(route('usuarios-hc.caracterizacion', $this->ficha))->assertOk();

        $auditoria = Auditoria::where('accion', AccionAuditoria::UsuarioHcConsultado->value)->get();
        $this->assertCount(1, $auditoria);
        $this->assertSame(['parte' => 'caracterizacion'], $auditoria->first()->datos);
        $this->assertSame($this->ficha->id, (int) $auditoria->first()->auditable_id);
        $this->assertStringNotContainsString('Técnico', json_encode($auditoria->first()->toArray()));
    }

    public function test_doc26_ca14_ca37_llenar_un_vacio_no_pide_motivo_pero_cambiar_o_quitar_si(): void
    {
        // Llenar por primera vez: sin motivo, y queda en el historial.
        $this->assertSame(['Fecha de nacimiento', 'Escolaridad'], $this->guardar(['escolaridad' => 'tecnico', 'fecha_nacimiento' => '1990-05-01']));
        $cambios = CambioUsuarioHc::orderBy('id')->get();
        $this->assertCount(2, $cambios);
        $this->assertNull($cambios[0]->motivo);
        $this->assertSame('caracterizacion', $cambios[0]->seccion);
        $this->assertSame('fecha_nacimiento', $cambios[0]->campo);
        $this->assertNull($cambios[0]->antes);
        $this->assertSame('1990-05-01', $cambios[0]->despues);
        $this->assertSame(['escolaridad', null, 'tecnico', null, 'Técnico'], [$cambios[1]->campo, $cambios[1]->codigo_antes, $cambios[1]->codigo_despues, $cambios[1]->antes, $cambios[1]->despues]);
        $this->assertSame($this->editor->id, $cambios[1]->user_id);
        $this->assertSame($this->basica->id, $cambios[1]->componente_id);

        // Cambiar o quitar uno que ya tenía: sin motivo no se guarda (también uno con solo espacios).
        foreach ([['escolaridad' => 'bachiller'], ['escolaridad' => null], ['fecha_nacimiento' => '1991-01-01'], ['fecha_nacimiento' => '']] as $datos) {
            $this->assertArrayHasKey('motivo', $this->errores(fn () => $this->guardar($datos)));
            $this->assertArrayHasKey('motivo', $this->errores(fn () => $this->guardar($datos, " \u{00A0} ")));
        }
        $this->assertSame(2, CambioUsuarioHc::count());
        $this->assertSame(['tecnico'], array_keys($this->opciones('escolaridad')));

        // Con motivo: se guarda y el historial dice por qué, con el valor anterior y el nuevo.
        $this->guardar(['escolaridad' => 'bachiller'], 'Se confirmó con su documento');
        $ultimo = CambioUsuarioHc::latest('id')->first();
        $this->assertSame(['tecnico', 'bachiller', 'Técnico', 'Bachiller', 'Se confirmó con su documento'],
            [$ultimo->codigo_antes, $ultimo->codigo_despues, $ultimo->antes, $ultimo->despues, $ultimo->motivo]);
        $this->assertSame(['bachiller'], array_keys($this->opciones('escolaridad')));
        $this->assertSame(2, $this->ficha->fresh()->revision);

        // Quitar con motivo.
        $this->guardar(['escolaridad' => null], 'Estaba mal');
        $this->assertSame([], $this->opciones('escolaridad'));
        $this->assertNull(CambioUsuarioHc::latest('id')->first()->codigo_despues);
    }

    public function test_doc26_ca14_un_motivo_dado_sin_pedirlo_tambien_queda(): void
    {
        $this->guardar(['red_apoyo' => 'si'], '  Dato de la visita  ');

        $this->assertSame('Dato de la visita', CambioUsuarioHc::firstOrFail()->motivo);
        $this->assertMismosDatos(['cambios' => ['Red de apoyo'], 'motivo' => 'Dato de la visita'], Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->firstOrFail()->datos);
    }

    public function test_doc26_ca15_una_revision_vieja_se_rechaza_sin_guardar_nada(): void
    {
        $abierta = $this->ficha->fresh()->revision;
        $this->guardar(['escolaridad' => 'tecnico']);   // otra persona guardó primero

        $this->assertArrayHasKey('revision', $this->errores(fn () => $this->guardar(['red_apoyo' => 'si'], null, $abierta)));
        $this->assertSame(['escolaridad'], RespuestaUsuarioHc::pluck('campo')->all());
        $this->assertSame(1, $this->ficha->fresh()->revision);

        // Y con una instancia vieja del modelo (revisión en memoria igual a la enviada) la base manda.
        $vieja = $this->ficha->fresh();
        UsuarioHc::whereKey($vieja->id)->increment('revision');
        $this->parado($this->editor, $this->basica);
        $this->assertArrayHasKey('revision', $this->errores(fn () => app(FichasUsuariosHc::class)->guardarCaracterizacion(
            $vieja->setAttribute('revision', 1)->syncOriginal(), ['red_apoyo' => 'si'], 1, null)));
        $this->assertSame(1, RespuestaUsuarioHc::count());
    }

    public function test_doc26_ca18_ca33_una_opcion_retirada_que_la_ficha_tiene_se_acepta_con_su_texto(): void
    {
        config(['repositorio.usuarios_hc.escolaridad.retiradas' => ['primaria'],
            'repositorio.usuarios_hc.escolaridad.opciones.secundaria' => 'Básica secundaria']);
        $this->respuesta('escolaridad', 'primaria', 'Primaria (como se llamaba)');
        $this->respuesta('sustancias', 'tabaco', 'Tabaco viejo');
        $this->respuesta('sustancias', 'alcohol', 'Alcohol');

        // Guardar sin tocar esos campos, aunque la de una opción esté retirada y la de varias renombrada.
        $this->assertSame([], $this->guardar(['escolaridad' => 'primaria', 'sustancias' => ['tabaco', 'alcohol']]));
        $this->assertSame(['primaria' => 'Primaria (como se llamaba)'], $this->opciones('escolaridad'));

        // Se ofrece con su texto guardado y marcada; una retirada que la ficha no tiene, no.
        $this->parado($this->editor, $this->basica);
        $estado = app(FichasUsuariosHc::class)->caracterizacion($this->ficha->fresh());
        $this->assertSame('Primaria (como se llamaba) (retirada)', $estado['opciones']['escolaridad']['primaria']);
        $this->assertSame('Tabaco viejo', $estado['opciones']['sustancias']['tabaco']);
        $this->assertSame('Básica secundaria', $estado['opciones']['escolaridad']['secundaria']);
        $this->assertSame(['primaria' => 'Primaria (como se llamaba)'], $estado['textos']['escolaridad']);

        // Al cambiar de la retirada a otra vigente, el historial guarda el texto con que se registró.
        $this->guardar(['escolaridad' => 'secundaria'], 'Corrección');
        $this->assertSame('Primaria (como se llamaba)', CambioUsuarioHc::firstOrFail()->antes);
        $this->assertSame('Básica secundaria', CambioUsuarioHc::firstOrFail()->despues);

        // Una ficha que no la tiene no puede elegirla; ni un código que no existe.
        $otra = UsuarioHc::factory()->en($this->basica)->create();
        $this->parado($this->editor, $this->basica);
        $this->assertArrayHasKey('escolaridad', $this->errores(fn () => app(FichasUsuariosHc::class)->guardarCaracterizacion($otra, ['escolaridad' => 'primaria'], 0, null)));
        $this->assertArrayHasKey('escolaridad', $this->errores(fn () => app(FichasUsuariosHc::class)->guardarCaracterizacion($otra, ['escolaridad' => 'inventada'], 0, null)));
        $this->assertArrayHasKey('comuna', $this->errores(fn () => app(FichasUsuariosHc::class)->guardarCaracterizacion($otra, ['comuna' => '99'], 0, null)));
    }

    public function test_doc26_ca33_un_codigo_de_catalogo_renombrado_o_deshabilitado_conserva_su_texto(): void
    {
        $this->cie10('F200', 'Nombre nuevo', false);   // deshabilitado y renombrado
        $this->cie10('F319', 'Trastorno bipolar');
        $this->cie10('F410', 'Pánico', false);
        $this->respuesta('diagnostico_psiquiatria', 'F200', 'F200 - Esquizofrenia paranoide');
        $this->respuesta('otros_diagnosticos_psiquiatria', 'F200', 'F200 - Esquizofrenia paranoide');
        Pais::create(['codigo' => '170', 'nombre' => 'Colombia nueva', 'nombre_oficial' => 'Colombia', 'habilitado' => false]);
        $this->respuesta('nacionalidad', '170', 'Colombia');

        // Sin tocarlos: no cambia nada, ni el texto.
        $this->assertSame([], $this->guardar(['diagnostico_psiquiatria' => 'F200', 'otros_diagnosticos_psiquiatria' => ['F200'], 'nacionalidad' => '170']));
        $this->assertSame(['F200' => 'F200 - Esquizofrenia paranoide'], $this->opciones('diagnostico_psiquiatria'));
        $this->assertSame(['170' => 'Colombia'], $this->opciones('nacionalidad'));

        $this->parado($this->editor, $this->basica);
        $estado = app(FichasUsuariosHc::class)->caracterizacion($this->ficha->fresh());
        $this->assertSame(['F200' => 'F200 - Esquizofrenia paranoide'], $estado['opciones']['diagnostico_psiquiatria']);
        $this->assertSame('F200', $estado['valores']['diagnostico_psiquiatria']);
        $this->assertSame([], $estado['ocultos']);

        // Uno deshabilitado que la ficha no tiene, no; uno habilitado, sí, con el texto del catálogo.
        $this->assertArrayHasKey('otros_diagnosticos_psiquiatria', $this->errores(fn () => $this->guardar(['otros_diagnosticos_psiquiatria' => ['F200', 'F410']])));
        $this->assertArrayHasKey('nacionalidad', $this->errores(fn () => $this->guardar(['nacionalidad' => '999'])));
        // Agregar a un campo que ya tenía algo es cambiarlo: pide motivo (PA-04).
        $this->assertArrayHasKey('motivo', $this->errores(fn () => $this->guardar(['otros_diagnosticos_psiquiatria' => ['F200', 'F319']])));
        $this->guardar(['otros_diagnosticos_psiquiatria' => ['F200', 'F319']], 'Se agregó uno');
        $this->assertSame(['F200' => 'F200 - Esquizofrenia paranoide', 'F319' => 'F319 - Trastorno bipolar'], $this->opciones('otros_diagnosticos_psiquiatria'));
    }

    public function test_doc26_los_campos_de_catalogo_se_ocultan_si_el_catalogo_esta_vacio(): void
    {
        $this->parado($this->editor, $this->basica);
        $servicio = app(FichasUsuariosHc::class);
        $this->assertEqualsCanonicalizing(['nacionalidad', 'diagnostico_psiquiatria', 'otros_diagnosticos_psiquiatria', 'diagnosticos_medicina_general'],
            $servicio->caracterizacion($this->ficha)['ocultos']);

        $this->cie10('F200', 'Esquizofrenia');
        $this->assertSame(['nacionalidad'], $servicio->caracterizacion($this->ficha)['ocultos']);
    }

    public function test_doc26_medicina_general_exige_un_principal_entre_los_elegidos_y_psiquiatria_otros_no(): void
    {
        $this->cie10('I10X', 'Hipertensión');
        $this->cie10('E119', 'Diabetes');

        $this->assertArrayHasKey('diagnosticos_medicina_general_principal', $this->errores(fn () => $this->guardar(['diagnosticos_medicina_general' => ['I10X', 'E119']])));
        $this->assertArrayHasKey('diagnosticos_medicina_general_principal', $this->errores(fn () => $this->guardar(['diagnosticos_medicina_general' => ['I10X'], 'diagnosticos_medicina_general_principal' => 'E119'])));

        // «Otros de psiquiatría» no pide principal (PA-08).
        $this->guardar(['otros_diagnosticos_psiquiatria' => []]);
        $this->cie10('F200', 'Esquizofrenia');
        $this->guardar(['otros_diagnosticos_psiquiatria' => ['F200']]);

        $this->guardar(['diagnosticos_medicina_general' => ['I10X', 'E119'], 'diagnosticos_medicina_general_principal' => 'E119']);
        $this->assertSame(['E119'], RespuestaUsuarioHc::where('campo', 'diagnosticos_medicina_general')->where('principal', true)->pluck('opcion')->all());

        // Cambiar solo el principal deja su fila de historial y pide motivo (ya tenía uno).
        $this->assertArrayHasKey('motivo', $this->errores(fn () => $this->guardar(['diagnosticos_medicina_general' => ['I10X', 'E119'], 'diagnosticos_medicina_general_principal' => 'I10X'])));
        $this->guardar(['diagnosticos_medicina_general' => ['I10X', 'E119'], 'diagnosticos_medicina_general_principal' => 'I10X'], 'El médico lo corrigió');
        $fila = CambioUsuarioHc::latest('id')->first();
        $this->assertSame(['diagnosticos_medicina_general_principal', 'E119', 'I10X'], [$fila->campo, $fila->codigo_antes, $fila->codigo_despues]);
        $this->assertSame(['I10X'], RespuestaUsuarioHc::where('campo', 'diagnosticos_medicina_general')->where('principal', true)->pluck('opcion')->all());
    }

    public function test_doc26_ca34_en_las_de_varias_opciones_hay_una_fila_por_opcion_que_sale_o_entra(): void
    {
        $this->guardar(['sustancias' => ['alcohol', 'basuco']]);
        $this->assertSame(2, CambioUsuarioHc::count());   // entran dos
        $idAlcohol = RespuestaUsuarioHc::where('opcion', 'alcohol')->value('id');

        $this->guardar(['sustancias' => ['alcohol', 'tusi']], 'Ya no usa basuco');

        $nuevas = CambioUsuarioHc::latest('id')->take(2)->get()->sortBy('id')->values();
        $this->assertCount(2, $nuevas);
        $this->assertSame(['basuco', null, 'Basuco', null], [$nuevas[0]->codigo_antes, $nuevas[0]->codigo_despues, $nuevas[0]->antes, $nuevas[0]->despues]);
        $this->assertSame([null, 'tusi', null, 'Tusi'], [$nuevas[1]->codigo_antes, $nuevas[1]->codigo_despues, $nuevas[1]->antes, $nuevas[1]->despues]);
        $this->assertSame(['Ya no usa basuco'], $nuevas->pluck('motivo')->unique()->values()->all());
        $this->assertSame(['sustancias'], $nuevas->pluck('campo')->unique()->values()->all());

        // La vigente se reemplaza; la que sigue conserva su fila.
        $this->assertSame(['alcohol' => 'Alcohol', 'tusi' => 'Tusi'], $this->opciones('sustancias'));
        $this->assertSame($idAlcohol, RespuestaUsuarioHc::where('opcion', 'alcohol')->value('id'));

        // Quitar todas: una fila por cada una.
        $antes = CambioUsuarioHc::count();
        $this->guardar(['sustancias' => []], 'Dejó el consumo');
        $this->assertSame($antes + 2, CambioUsuarioHc::count());
        $this->assertSame([], $this->opciones('sustancias'));
    }

    public function test_doc26_ca30_la_auditoria_trae_las_etiquetas_y_el_motivo_sin_valores(): void
    {
        $this->guardar(['escolaridad' => 'tecnico', 'sustancias' => ['alcohol', 'tusi'], 'fecha_nacimiento' => '1990-05-01', 'calle_anios' => 3]);
        $this->guardar(['escolaridad' => 'profesional', 'sustancias' => ['tusi']], 'Corrección sensible');

        $registros = Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->orderBy('id')->get();
        $this->assertCount(2, $registros);
        $this->assertSame(['cambios' => ['Fecha de nacimiento', 'Tiempo en calle: años', 'Escolaridad', 'Sustancias de impacto']], $registros[0]->datos);
        $this->assertMismosDatos(['cambios' => ['Escolaridad', 'Sustancias de impacto'], 'motivo' => 'Corrección sensible'], $registros[1]->datos);

        foreach ($registros as $r) {
            $todo = json_encode($r->toArray(), JSON_UNESCAPED_UNICODE);
            foreach (['Técnico', 'tecnico', 'Profesional', 'Alcohol', 'Tusi', '1990', 'alcohol'] as $valor) {
                $this->assertStringNotContainsString($valor, $todo, $valor);
            }
        }
    }

    public function test_doc26_el_texto_se_guarda_de_la_lista_y_no_del_formulario(): void
    {
        $this->guardar(['escolaridad' => 'tecnico', 'comuna' => 70]);

        $this->assertSame(['tecnico' => 'Técnico'], $this->opciones('escolaridad'));
        $this->assertSame(['70' => 'Altavista'], $this->opciones('comuna'));
        $this->assertSame('comunas', RespuestaUsuarioHc::where('campo', 'comuna')->value('fuente'));
        $this->assertSame('escolaridad', RespuestaUsuarioHc::where('campo', 'escolaridad')->value('fuente'));
    }

    public function test_doc26_buscar_en_el_catalogo_por_nombre_o_codigo_solo_habilitados(): void
    {
        $this->cie10('F200', 'Esquizofrenia paranoide');
        $this->cie10('F201', 'Esquizofrenia hebefrénica');
        $this->cie10('F900', 'Trastorno de la actividad y de la atención');
        $this->cie10('F999', 'Esquizofrenia retirada', false);
        Pais::create(['codigo' => '170', 'nombre' => 'Colombia', 'nombre_oficial' => 'Colombia', 'habilitado' => true]);
        Pais::create(['codigo' => '004', 'nombre' => 'Afganistán', 'nombre_oficial' => 'Afganistán', 'habilitado' => true]);

        $servicio = app(FichasUsuariosHc::class);
        $this->assertSame(['F200' => 'F200 - Esquizofrenia paranoide', 'F201' => 'F201 - Esquizofrenia hebefrénica'], $servicio->buscarCatalogo('cie10', 'ESQUIZOFRENIA'));
        $this->assertSame(['F200' => 'F200 - Esquizofrenia paranoide'], $servicio->buscarCatalogo('cie10', 'paranoide esquizo'));
        $this->assertSame(['F900' => 'F900 - Trastorno de la actividad y de la atención'], $servicio->buscarCatalogo('cie10', 'f90'));
        $this->assertSame(['F200', 'F201'], array_keys($servicio->buscarCatalogo('cie10', 'esquizofrenia', 2)));
        $this->assertSame(1, count($servicio->buscarCatalogo('cie10', 'esquizofrenia', 1)));
        $this->assertSame([], $servicio->buscarCatalogo('cie10', '  % _ '));
        $this->assertSame([], $servicio->buscarCatalogo('cie10', ''));
        $this->assertSame(['004' => 'Afganistán'], $servicio->buscarCatalogo('paises', 'afganistan'));
        $this->assertSame(['170' => 'Colombia'], $servicio->buscarCatalogo('paises', 'col'));
    }
}
