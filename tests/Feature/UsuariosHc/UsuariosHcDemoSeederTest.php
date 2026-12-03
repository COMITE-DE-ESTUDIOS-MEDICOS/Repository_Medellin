<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\AccionAuditoria;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\CaracterizacionUsuarioHc;
use App\Models\Cie10;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\FotoUsuarioHc;
use App\Models\IdentidadUsuarioHc;
use App\Models\Pais;
use App\Models\RespuestaUsuarioHc;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\ContextoDependencia;
use Database\Seeders\DemoUsuariosHcSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** DOC-26 (UHC-16): los datos de demostración de Usuarios HC. */
class UsuariosHcDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        $this->dependencia = Dependencia::factory()->create(['slug' => 'inclusion-social']);
        User::factory()->create(['es_superadmin' => true]);
    }

    private function sembrar(): void
    {
        $this->seed(DemoUsuariosHcSeeder::class);
        app(ContextoDependencia::class)->establecer($this->dependencia);
    }

    private function conteos(): array
    {
        return [
            UsuarioHc::count(), IdentidadUsuarioHc::count(), RespuestaUsuarioHc::count(), FotoUsuarioHc::count(),
            CambioUsuarioHc::count(), CaracterizacionUsuarioHc::count(), Componente::withoutGlobalScopes()->count(),
        ];
    }

    public function test_doc26_uhc16_corre_y_deja_fichas_demo_con_caracterizacion_e_historial(): void
    {
        $this->sembrar();

        $n = UsuarioHc::count();
        $this->assertGreaterThanOrEqual(8, $n);
        $this->assertLessThanOrEqual(12, $n);
        // v1.3 (D18): dos fallecidas, una con causa y otra sin ella.
        $this->assertSame(2, UsuarioHc::where('estado_vital', UsuarioHc::FALLECIDA)->count());
        $this->assertSame(1, CaracterizacionUsuarioHc::whereNotNull('causa_fallecimiento')->count());
        $this->assertSame($n, UsuarioHc::where('nombre_completo', 'like', '%(DEMO)%')->count());
        $this->assertSame(1, UsuarioHc::where('tipo_documento', UsuarioHc::SIN_DOCUMENTO)->count());
        $this->assertNotNull(UsuarioHc::where('numero_ficha', 'DEMO-120')->first());
        $this->assertSame(2, UsuarioHc::where('primer_nombre', 'Nubia')->where('primer_apellido', 'Peña')->count());
        $this->assertSame(1, UsuarioHc::where('alias', 'Chepe')->count());
        $this->assertGreaterThan(3, UsuarioHc::distinct()->count('tipo_documento'));
        $this->assertGreaterThan(0, RespuestaUsuarioHc::count());
        $this->assertGreaterThan(0, CambioUsuarioHc::count());
        $this->assertSame(UsuarioHc::count() - 1, CaracterizacionUsuarioHc::count()); // una queda vacía
        $this->assertSame(0, UsuarioHc::where('creado_por', null)->count());
        $this->assertCount(1, UsuarioHc::buscar('demo120')->get());
        $this->assertCount(2, UsuarioHc::buscar('pena')->get());
    }

    public function test_doc26_uhc16_dos_veces_no_duplica_nada(): void
    {
        $this->sembrar();
        $antes = $this->conteos();
        $archivos = count(Storage::disk(config('repositorio.disco'))->allFiles());

        $this->sembrar();

        $this->assertSame($antes, $this->conteos());
        $this->assertCount($archivos, Storage::disk(config('repositorio.disco'))->allFiles());
    }

    public function test_doc26_uhc16_deja_una_identidad_anterior_que_buscar_encuentra(): void
    {
        $this->sembrar();

        $ficha = UsuarioHc::where('numero_documento', '920000008')->sole();
        $this->assertSame('Wilmer', $ficha->primer_nombre);
        $this->assertSame($ficha->id, UsuarioHc::buscar('wilson')->sole()->id);
        $encontrada = UsuarioHc::buscar('920000081')->with('identidades')->sole();
        $this->assertSame(IdentidadUsuarioHc::DOCUMENTO, $encontrada->coincidenciaAnterior('920000081'));
    }

    public function test_doc26_uhc16_deja_una_foto_vigente(): void
    {
        $this->sembrar();

        $ficha = UsuarioHc::where('numero_documento', '920000009')->sole();
        $this->assertNotNull($ficha->foto);
        $this->assertTrue(Storage::disk(config('repositorio.disco'))->exists($ficha->foto->ruta));
        $this->assertSame(1, FotoUsuarioHc::count());
    }

    public function test_doc26_uhc16_los_componentes_demo_conservan_sus_modulos(): void
    {
        foreach (['basica' => 'Básica', 'estabilizacion' => 'Estabilización'] as $slug => $nombre) {
            Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'slug' => "demo-{$slug}",
                'nombre' => "DEMO · {$nombre}", 'modulos' => ['ingresos_egresos', 'turnos']]);
        }

        $this->sembrar();

        foreach (['demo-basica', 'demo-estabilizacion'] as $slug) {
            $modulos = Componente::withoutGlobalScopes()->where('slug', $slug)->sole()->modulos;
            $this->assertEqualsCanonicalizing(['ingresos_egresos', 'turnos', 'usuarios_hc'], $modulos);
        }
        $this->assertSame(2, Componente::withoutGlobalScopes()->where('slug', 'like', 'demo-%')->count());
    }

    public function test_doc26_uhc16_con_los_catalogos_llenos_guarda_nacionalidad(): void
    {
        Pais::create(['codigo' => 'CO', 'nombre' => 'Colombia', 'nombre_oficial' => 'República de Colombia', 'habilitado' => true]);

        $this->sembrar();

        $this->assertTrue(RespuestaUsuarioHc::where('campo', 'nacionalidad')->where('opcion', 'CO')->exists());
    }

    public function test_doc26_uhc16_con_los_catalogos_vacios_no_falla_y_omite_esos_campos(): void
    {
        $this->sembrar();

        $this->assertGreaterThan(0, UsuarioHc::count());
        $this->assertFalse(RespuestaUsuarioHc::whereIn('campo', ['nacionalidad', 'diagnostico_psiquiatria', 'diagnosticos_medicina_general'])->exists());
    }

    public function test_doc26_uhc16_sin_superadministrador_no_crea_nada(): void
    {
        User::query()->update(['es_superadmin' => false]);

        $this->seed(DemoUsuariosHcSeeder::class);

        $this->assertSame(0, UsuarioHc::withoutGlobalScopes()->count());
    }

    /** Directo, sin db:seed: su confirmación en producción se salta con --force. */
    public function test_doc26_uhc16_en_produccion_no_crea_nada(): void
    {
        $this->app['env'] = 'production';

        $seeder = new DemoUsuariosHcSeeder;
        $seeder->setContainer($this->app);
        $seeder->__invoke();

        $this->assertSame(0, UsuarioHc::withoutGlobalScopes()->count());
        $this->assertSame(0, Componente::withoutGlobalScopes()->where('slug', 'like', 'demo-%')->count());
    }

    /** Si alguien corrigió a mano el documento de una ficha demo, o el nombre de la que no tiene documento. */
    public function test_doc26_uhc16_volver_a_correr_despues_de_corregir_una_ficha_demo_no_la_duplica(): void
    {
        $this->sembrar();
        UsuarioHc::where('numero_documento', '920000008')->sole()->forceFill(['numero_documento' => '920000099'])->save();
        IdentidadUsuarioHc::create(['usuario_hc_id' => UsuarioHc::where('numero_documento', '920000099')->value('id'),
            'campo' => IdentidadUsuarioHc::DOCUMENTO, 'valor' => '920000008']);
        $sinDocumento = UsuarioHc::where('tipo_documento', UsuarioHc::SIN_DOCUMENTO)->sole();
        IdentidadUsuarioHc::create(['usuario_hc_id' => $sinDocumento->id, 'campo' => IdentidadUsuarioHc::NOMBRE, 'valor' => $sinDocumento->nombre_completo]);
        $sinDocumento->forceFill(['primer_nombre' => 'Josué'])->save();
        $antes = UsuarioHc::withoutGlobalScopes()->count();

        $this->sembrar();

        $this->assertSame($antes, UsuarioHc::withoutGlobalScopes()->count());
    }

    /** Sin un país con ese nombre en el catálogo, la nacionalidad se omite: no se pone otro país. */
    public function test_doc26_uhc16_la_nacionalidad_sin_coincidencia_no_toma_otro_pais(): void
    {
        Pais::create(['codigo' => 'AF', 'nombre' => 'Afganistán', 'nombre_oficial' => 'Afganistán', 'habilitado' => true]);
        Pais::create(['codigo' => 'CO', 'nombre' => 'Colombia', 'nombre_oficial' => 'República de Colombia', 'habilitado' => true]);

        $this->sembrar();

        $this->assertFalse(RespuestaUsuarioHc::where('campo', 'nacionalidad')->where('opcion', 'AF')->exists());
        $this->assertSame(1, RespuestaUsuarioHc::where('campo', 'nacionalidad')->count());
    }

    public function test_doc26_uhc16_con_cie10_guarda_diagnosticos_y_la_principal(): void
    {
        foreach (['A00' => 'Cólera', 'F20' => 'Esquizofrenia', 'F31' => 'Trastorno bipolar', 'G40' => 'Epilepsia'] as $codigo => $nombre) {
            Cie10::create(['codigo' => $codigo, 'nombre' => $nombre, 'habilitado' => true]);
        }

        $this->sembrar();

        // Dos fichas con diagnósticos (Nubia Estela y Óscar): 3 de medicina general cada una.
        $this->assertSame(6, RespuestaUsuarioHc::where('campo', 'diagnosticos_medicina_general')->count());
        $this->assertSame(2, RespuestaUsuarioHc::where('campo', 'diagnosticos_medicina_general')->where('principal', true)->count());
        $this->assertSame(2, RespuestaUsuarioHc::where('campo', 'diagnostico_psiquiatria')->count());
    }

    public function test_doc26_uhc16_la_correccion_de_demo120_deja_historial_con_motivo_y_auditoria_a_nombre_del_superadmin(): void
    {
        $this->sembrar();

        $ficha = UsuarioHc::where('numero_ficha', 'DEMO-120')->sole();
        $this->assertTrue(CambioUsuarioHc::where('usuario_hc_id', $ficha->id)->where('motivo', 'like', 'Actualización de demostración%')->exists());

        $creaciones = Auditoria::where('accion', AccionAuditoria::UsuarioHcCreado->value);
        $this->assertSame(UsuarioHc::withoutGlobalScopes()->count(), $creaciones->count());
        $this->assertSame(0, (clone $creaciones)->where('user_id', '!=', User::where('es_superadmin', true)->value('id'))->count());
        $this->assertSame(0, Auditoria::where('descripcion', 'like', '%(DEMO) (DEMO)%')->count());
        $this->assertFalse(Auth::check(), 'No deja puesta la sesión del superadministrador.');
    }

    public function test_doc26_uhc16_si_el_numero_de_ficha_ya_esta_ocupado_la_crea_sin_el(): void
    {
        app(ContextoDependencia::class)->establecer($this->dependencia);
        UsuarioHc::factory()->create(['dependencia_id' => $this->dependencia->id, 'numero_ficha' => 'DEMO-120']);

        $this->sembrar();

        $this->assertSame(1, UsuarioHc::where('numero_ficha', 'DEMO-120')->count());
        $this->assertNull(UsuarioHc::where('numero_documento', '920000001')->sole()->numero_ficha);
    }

    /** La demo no cambia el nombre ni reactiva un componente que ya existe. */
    public function test_doc26_uhc16_no_reactiva_un_componente_demo_desactivado(): void
    {
        Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'slug' => 'demo-basica',
            'nombre' => 'DEMO · Básica', 'activo' => false, 'modulos' => []]);

        $this->sembrar();

        $this->assertFalse((bool) Componente::withoutGlobalScopes()->where('slug', 'demo-basica')->value('activo'));
    }
}
