<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Livewire\UsuariosHc\Caracterizacion;
use App\Livewire\UsuariosHc\Listado;
use App\Models\Cie10;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\RespuestaUsuarioHc;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\Auditor;
use App\Services\ContextoDependencia;
use App\Services\FichasUsuariosHc;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * DOC-26 (UHC-14): casos del QA de la caracterización (bordes revisados; las dos primeras fueron hallazgos ya corregidos).
 */
class UsuariosHcCaracterizacionCasosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $basica;

    private Componente $calle;

    private User $editor;

    private UsuarioHc $ficha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc']]);
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle', 'modulos' => ['calle']]);
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez']);
    }

    /** Lo que hace el middleware: dependencia y componente donde está parado. */
    private function parado(User $usuario, Componente $componente): void
    {
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($componente);
        $this->actingAs($usuario);
    }

    private function guardar(array $datos, ?string $motivo = null, ?int $revision = null, ?User $usuario = null): array
    {
        $ficha = $this->ficha->fresh();
        $this->parado($usuario ?? $this->editor, $this->basica);

        return app(FichasUsuariosHc::class)->guardarCaracterizacion($ficha, $datos, $revision ?? $ficha->revision, $motivo);
    }

    private function pantalla()
    {
        $this->parado($this->editor, $this->basica);

        return Livewire::test(Caracterizacion::class, ['fichaId' => $this->ficha->id]);
    }

    private function respuesta(string $campo, string $opcion, string $texto, bool $principal = false, ?UsuarioHc $ficha = null): void
    {
        RespuestaUsuarioHc::create(['usuario_hc_id' => ($ficha ?? $this->ficha)->id, 'campo' => $campo, 'fuente' => 'x',
            'opcion' => $opcion, 'texto' => $texto, 'principal' => $principal]);
    }

    private function cie10(string $codigo, string $nombre): void
    {
        Cie10::create(['codigo' => $codigo, 'nombre' => $nombre, 'habilitado' => true]);
    }

    /** Caso del QA (corregido): el tope de 1000 del motivo existía solo en la pantalla; ahora también en el servidor. */
    public function test_doc26_ca14_motivo_de_mas_de_1000_caracteres_se_rechaza_en_el_servidor(): void
    {
        $this->respuesta('escolaridad', 'tecnico', 'Técnico');

        $this->expectException(ValidationException::class);
        $this->guardar(['escolaridad' => 'primaria'], str_repeat('a', 1001));
    }

    /** Caso del QA (corregido): un motivo que llegaba como arreglo (petición armada a mano) daba un error 500. */
    public function test_doc26_ca14_motivo_que_llega_como_arreglo_no_da_error_del_servidor(): void
    {
        $this->pantalla()->set('data.motivo', ['x'])->call('guardarCambios')->assertOk()->assertHasErrors(['data.motivo']);
    }

    /** CA-15 / atomicidad: si la auditoría falla, no queda respuesta, historial, ni revisión subida. */
    public function test_doc26_ca14_si_falla_la_auditoria_no_queda_nada_a_medias(): void
    {
        $this->respuesta('escolaridad', 'tecnico', 'Técnico');
        $this->mock(Auditor::class, fn ($m) => $m->shouldReceive('registrar')->andThrow(new \RuntimeException('Falla simulada')));

        try {
            $this->guardar(['escolaridad' => 'primaria', 'calle_anios' => 3], 'Motivo de prueba');
            $this->fail('Debía fallar la auditoría.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, $this->ficha->fresh()->revision);
        $this->assertSame(['tecnico'], RespuestaUsuarioHc::where('usuario_hc_id', $this->ficha->id)->pluck('opcion')->all());
        $this->assertSame(0, \App\Models\CambioUsuarioHc::where('usuario_hc_id', $this->ficha->id)->count());
        $this->assertSame(0, \App\Models\CaracterizacionUsuarioHc::where('usuario_hc_id', $this->ficha->id)->count());
    }

    /** Medianoche en Bogotá: a las 23:30 del 30/11 (ya es 01/12 en UTC), el 01/12 es futura. */
    public function test_doc26_ca12_fecha_de_nacimiento_futura_se_mide_en_bogota_cerca_de_medianoche(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 30, 23, 30, 0, 'America/Bogota'));
        try {
            $e = $this->errores(fn () => $this->guardar(['fecha_nacimiento' => '2026-12-01']));
            $this->assertArrayHasKey('fecha_nacimiento', $e);

            $this->assertSame(['Fecha de nacimiento'], $this->guardar(['fecha_nacimiento' => '2026-11-30']));
        } finally {
            Carbon::setTestNow();
        }
    }

    /** Tiempo en calle: negativos, decimales, notación, enormes y los que sí se aceptan. */
    public function test_doc26_ca11_tiempo_en_calle_rechaza_negativos_decimales_y_enormes(): void
    {
        foreach (['-1', '1.5', '1e3', '65536', '99999', 'abc', 1.5, -3] as $malo) {
            $e = $this->errores(fn () => $this->guardar(['calle_anios' => $malo]));
            $this->assertArrayHasKey('calle_anios', $e, 'Debía rechazar: '.var_export($malo, true));
        }

        $this->guardar(['calle_semanas' => ' 7 ', 'calle_meses' => '65535']);
        $car = \App\Models\CaracterizacionUsuarioHc::where('usuario_hc_id', $this->ficha->id)->first();
        $this->assertSame(7, $car->calle_semanas);
        $this->assertSame(65535, $car->calle_meses);
    }

    /** Revisión cruzada (CA-15): corregir la identificación sube la revisión y la caracterización abierta antes se rechaza. */
    public function test_doc26_ca15_corregir_identificacion_hace_viejo_el_formulario_de_caracterizacion(): void
    {
        $this->parado($this->editor, $this->basica);
        app(FichasUsuariosHc::class)->corregir($this->ficha->fresh(), ['primer_nombre' => 'Ana María'], 0, 'Corrección de prueba');

        $e = $this->errores(fn () => $this->guardar(['escolaridad' => 'primaria'], null, 0));
        $this->assertArrayHasKey('revision', $e);
    }

    public function test_doc26_ca15_caracterizar_hace_viejo_el_formulario_de_identificacion(): void
    {
        $this->guardar(['escolaridad' => 'primaria']);
        $this->parado($this->editor, $this->basica);

        $this->expectException(ValidationException::class);
        app(FichasUsuariosHc::class)->corregir($this->ficha->fresh(), ['primer_nombre' => 'Ana María'], 0, 'Corrección de prueba');
    }

    /** Lectura llamando el servicio directo (sin pasar por la pantalla). */
    public function test_doc26_ca13_lectura_no_guarda_ni_por_el_servicio(): void
    {
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);

        $this->expectException(AuthorizationException::class);
        $this->guardar(['escolaridad' => 'primaria'], null, null, $lectura);
    }

    /** Campos que no son de la caracterización no se escriben (usuario_hc_id, numero_documento, revision...). */
    public function test_doc26_ca13_claves_que_no_son_campos_no_tocan_la_ficha(): void
    {
        $antes = $this->ficha->fresh()->only(['numero_documento', 'tipo_documento', 'componente_registro_id', 'revision']);

        $cambios = $this->guardar(['numero_documento' => 'HACK', 'tipo_documento' => 'PAS', 'revision' => 99,
            'usuario_hc_id' => 5, 'componente_registro_id' => 999, 'foto_id' => 1]);

        $this->assertSame([], $cambios);
        $this->assertSame($antes, $this->ficha->fresh()->only(['numero_documento', 'tipo_documento', 'componente_registro_id', 'revision']));
    }

    /** Un campo de catálogo oculto porque el catálogo está vacío no se puede colar desde el navegador. */
    public function test_doc26_ca09_campo_de_catalogo_vacio_no_se_puede_colar(): void
    {
        $e = $this->errores(fn () => $this->guardar(['diagnostico_psiquiatria' => 'F20']));

        $this->assertArrayHasKey('diagnostico_psiquiatria', $e);
        $this->assertSame(0, RespuestaUsuarioHc::count());
    }

    /** Medicina general: el principal tiene que ser uno de los elegidos; en «otros de psiquiatría» no hay principal. */
    public function test_doc26_ca09_principal_de_medicina_general_debe_ser_uno_de_los_elegidos(): void
    {
        $this->cie10('F200', 'Esquizofrenia paranoide');
        $this->cie10('F201', 'Esquizofrenia hebefrénica');

        $this->assertArrayHasKey('diagnosticos_medicina_general_principal',
            $this->errores(fn () => $this->guardar(['diagnosticos_medicina_general' => ['F200', 'F201'], 'diagnosticos_medicina_general_principal' => 'F999'])));
        $this->assertArrayHasKey('diagnosticos_medicina_general_principal',
            $this->errores(fn () => $this->guardar(['diagnosticos_medicina_general' => ['F200', 'F201'], 'diagnosticos_medicina_general_principal' => ''])));
        $this->assertSame(0, RespuestaUsuarioHc::count());

        $this->guardar(['diagnosticos_medicina_general' => ['F200', 'F201'], 'diagnosticos_medicina_general_principal' => 'F201',
            'otros_diagnosticos_psiquiatria' => ['F200'], 'otros_diagnosticos_psiquiatria_principal' => 'F200']);

        $this->assertSame(['F201'], RespuestaUsuarioHc::where('usuario_hc_id', $this->ficha->id)->where('campo', 'diagnosticos_medicina_general')->where('principal', true)->pluck('opcion')->all());
        $this->assertSame(0, RespuestaUsuarioHc::where('campo', 'otros_diagnosticos_psiquiatria')->where('principal', true)->count());
    }

    /** Cambiar solo el principal de un dato ya informado es un cambio: pide motivo (PA-04). */
    public function test_doc26_ca37_cambiar_solo_el_principal_pide_motivo(): void
    {
        $this->cie10('F200', 'Esquizofrenia paranoide');
        $this->cie10('F201', 'Esquizofrenia hebefrénica');
        $this->respuesta('diagnosticos_medicina_general', 'F200', 'F200 - Esquizofrenia paranoide', true);
        $this->respuesta('diagnosticos_medicina_general', 'F201', 'F201 - Esquizofrenia hebefrénica', false);

        $e = $this->errores(fn () => $this->guardar(['diagnosticos_medicina_general' => ['F200', 'F201'], 'diagnosticos_medicina_general_principal' => 'F201']));
        $this->assertArrayHasKey('motivo', $e);
    }

    /** Búsqueda de catálogo con comodines y textos raros: no devuelve de más ni rompe. */
    public function test_doc26_ca09_busqueda_de_catalogo_con_comodines(): void
    {
        $this->cie10('F200', 'Esquizofrenia paranoide');
        $this->cie10('F201', 'Esquizofrenia hebefrénica');

        $servicio = app(FichasUsuariosHc::class);
        $this->assertSame([], $servicio->buscarCatalogo('cie10', '%'));
        $this->assertSame([], $servicio->buscarCatalogo('cie10', '_'));
        $this->assertSame([], $servicio->buscarCatalogo('cie10', '%%'));
        $this->assertSame([], $servicio->buscarCatalogo('cie10', "' OR 1=1 --"));
        $this->assertSame(['F200', 'F201'], array_keys($servicio->buscarCatalogo('cie10', 'F20')));
        $this->assertSame(['F200', 'F201'], array_keys($servicio->buscarCatalogo('cie10', 'esquizofrenia')));
        $this->assertSame(['F201'], array_keys($servicio->buscarCatalogo('cie10', 'hebefrenica')));
    }

    /** Una opción retirada que la ficha ya tiene se acepta; una nueva no. */
    public function test_doc26_ca18_opcion_retirada_solo_se_acepta_si_la_ficha_ya_la_tiene(): void
    {
        config(['repositorio.usuarios_hc.escolaridad.retiradas' => ['ninguno']]);
        $this->respuesta('escolaridad', 'ninguno', 'Ninguno');

        $this->assertSame([], $this->guardar(['escolaridad' => 'ninguno']));

        $otra = UsuarioHc::factory()->en($this->basica)->create();
        $this->parado($this->editor, $this->basica);
        $e = $this->errores(fn () => app(FichasUsuariosHc::class)->guardarCaracterizacion($otra->fresh(), ['escolaridad' => 'ninguno'], 0, null));
        $this->assertArrayHasKey('escolaridad', $e);
    }

    /** El identificador de la ficha va bloqueado en Livewire: el navegador no puede apuntar a otra. */
    public function test_doc26_ca31_fichaId_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $otra = UsuarioHc::factory()->en($this->basica)->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $this->pantalla()->set('fichaId', $otra->id);
    }

    /** Llamar guardarCambios directo como Lectura: la pantalla no lo deja, pero el método tampoco. */
    public function test_doc26_ca13_quien_pierde_el_permiso_no_guarda_por_llamada_directa(): void
    {
        $this->respuesta('escolaridad', 'tecnico', 'Técnico');
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);

        $this->parado($this->editor, $this->basica);
        $pantalla = Livewire::test(Caracterizacion::class, ['fichaId' => $this->ficha->id]);

        // Mismo componente de Livewire, ahora con un usuario que solo tiene Lectura.
        $this->parado($lectura, $this->basica);
        try {
            $pantalla->set('data.escolaridad', 'primaria')->set('data.motivo', 'Intento sin permiso')->call('guardarCambios');
        } catch (\Throwable) {
        }

        $this->assertSame(['tecnico'], RespuestaUsuarioHc::where('usuario_hc_id', $this->ficha->id)->pluck('opcion')->all());
        $this->assertSame(0, $this->ficha->fresh()->revision);
    }

    /** Códigos numéricos (países y comunas): se guardan y vuelven como texto, y el texto de la ficha sale con su nombre. */
    public function test_doc26_ca33_pais_y_comuna_con_codigos_numericos_vuelven_como_texto(): void
    {
        \App\Models\Pais::create(['codigo' => '170', 'nombre' => 'Colombia', 'nombre_oficial' => 'República de Colombia', 'habilitado' => true]);
        $this->guardar(['nacionalidad' => '170', 'comuna' => 5]);

        $this->parado($this->editor, $this->basica);
        $estado = app(FichasUsuariosHc::class)->caracterizacion($this->ficha->fresh());

        $this->assertSame('170', $estado['valores']['nacionalidad']);
        $this->assertSame('5', $estado['valores']['comuna']);
        $this->assertSame(['170' => 'Colombia'], $estado['textos']['nacionalidad']);
    }

    /** CA-31 al guardar: una ficha de otra dependencia no se guarda ni por el servicio ni por Livewire, aunque sea líder. */
    public function test_doc26_ca31_ficha_de_otra_dependencia_no_se_guarda_ni_por_servicio_ni_por_livewire(): void
    {
        $otra = Dependencia::factory()->create();
        $componenteAjeno = Componente::factory()->create(['dependencia_id' => $otra->id, 'modulos' => ['usuarios_hc']]);
        $ajena = UsuarioHc::factory()->en($componenteAjeno)->create();
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->darRol($lider, RolDependencia::Administracion, $otra);

        $this->parado($lider, $this->basica);
        $this->expectException(AuthorizationException::class);
        app(FichasUsuariosHc::class)->guardarCaracterizacion($ajena->fresh(), ['escolaridad' => 'primaria'], 0, null);
    }

    public function test_doc26_ca31_ficha_de_otra_dependencia_en_livewire_da_no_encontrado(): void
    {
        $otra = Dependencia::factory()->create();
        $componenteAjeno = Componente::factory()->create(['dependencia_id' => $otra->id, 'modulos' => ['usuarios_hc']]);
        $ajena = UsuarioHc::factory()->en($componenteAjeno)->create();
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->darRol($lider, RolDependencia::Administracion, $otra);

        $this->parado($lider, $this->basica);
        Livewire::test(Caracterizacion::class, ['fichaId' => $ajena->id])->assertNotFound();
    }

    public function test_doc26_ca13_lectura_no_abre_el_componente_de_caracterizacion(): void
    {
        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $this->parado($lectura, $this->basica);

        Livewire::test(Caracterizacion::class, ['fichaId' => $this->ficha->id])->assertForbidden();
    }

    /** UHC-14: una vez por apertura; las peticiones de Livewire no registran otra consulta. */
    public function test_doc26_ca17_las_peticiones_de_livewire_no_registran_consultas_de_auditoria(): void
    {
        $this->actingAs($this->editor)->get(route('usuarios-hc.caracterizacion', $this->ficha))->assertOk();

        $this->parado($this->editor, $this->basica);
        Livewire::test(Caracterizacion::class, ['fichaId' => $this->ficha->id])->call('guardarCambios');

        $this->assertSame(1, \App\Models\Auditoria::where('accion', \App\Enums\AccionAuditoria::UsuarioHcConsultado->value)->count());
    }

    /** La acción «Caracterización» de la lista: se ve con Edición y no con Lectura. */
    public function test_doc26_ca13_accion_caracterizacion_de_la_lista_depende_del_rol(): void
    {
        $this->parado($this->editor, $this->basica);
        Livewire::test(Listado::class)->assertTableActionVisible('caracterizacion', $this->ficha);

        $lectura = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $this->parado($lectura, $this->basica);
        Livewire::test(Listado::class)->assertTableActionHidden('caracterizacion', $this->ficha);
    }

    /** La pantalla de Auditoría abre con un registro de caracterización (CA-30, formato plano). */
    public function test_doc26_ca30_pantalla_de_auditoria_abre_despues_de_caracterizar(): void
    {
        $this->guardar(['escolaridad' => 'primaria', 'calle_anios' => 2], 'Motivo de prueba');

        $admin = User::factory()->create(['es_superadmin' => true]);
        $this->actingAs($admin);
        $this->get(route('auditoria.index'))->assertOk();
    }

    /** Un dato sin valor en la caracterización no sube la revisión y tampoco deja auditoría. */
    public function test_doc26_ca14_guardar_lo_mismo_no_sube_revision_ni_audita(): void
    {
        $this->respuesta('escolaridad', 'primaria', 'Primaria');
        $this->assertSame([], $this->guardar(['escolaridad' => 'primaria']));
        $this->assertSame(0, $this->ficha->fresh()->revision);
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
}
