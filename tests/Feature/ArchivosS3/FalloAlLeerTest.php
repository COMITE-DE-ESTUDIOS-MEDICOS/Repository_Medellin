<?php

namespace Tests\Feature\ArchivosS3;

use App\Enums\RolDependencia;
use App\Exceptions\ArchivoNoLegible;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Cierre;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\PuntoCritico;
use App\Models\Sede;
use App\Models\Supervision;
use App\Models\TipoTurno;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\AlmacenamientoDocumentos;
use Aws\CommandInterface;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;
use ZipArchive;

require_once __DIR__.'/TemporalesAnotados.php';

/**
 * DOC-39, CA-44 y CA-42: si el disco no contesta o no deja leer, sale un aviso en español, sin
 * error del servidor y sin un ZIP o un Excel incompleto. Un archivo que no está sigue como antes.
 */
class FalloAlLeerTest extends TestCase
{
    use DiscoComoS3;
    use RefreshDatabase;

    private const AVISO = 'No se pudo abrir el archivo. Inténtalo de nuevo en un momento.';

    private const CEDULA = '1017000111';

    private Dependencia $dependencia;

    private Componente $calle;

    private Nodo $nodo;

    private Colaborador $persona;

    private User $coordinador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usarDiscoComoS3();
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle',
            'config' => ['cargos' => ['Educador', 'Apoyo al control territorial'], 'cargos_supervision' => ['Apoyo al control territorial']],
        ]);
        $this->nodo = Nodo::factory()->conZona()->create(['componente_id' => $this->calle->id]);
        $this->persona = Colaborador::factory()->en($this->calle, $this->nodo)->create([
            'documento' => self::CEDULA, 'cargo' => 'Apoyo al control territorial',
        ]);
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
    }

    /*
    |--------------------------------------------------------------------------
    | Repositorio: descargar, versión, vista previa y ZIP de carpeta
    |--------------------------------------------------------------------------
    */

    public function test_ca44_descargar_la_version_y_la_vista_previa_avisan(): void
    {
        $version = $this->version($this->archivoPdf());
        $documento = $version->documento;
        $urls = [
            route('documentos.descargar', $documento),
            route('documentos.versiones.descargar', [$documento, $version]),
            route('documentos.previsualizar', $documento),
        ];

        $this->assertCadaUnaAvisa($urls);
    }

    public function test_ca44_con_el_adaptador_real_sin_red_o_con_403_descargar_y_la_vista_previa_avisan(): void
    {
        $documento = $this->version($this->archivoPdf())->documento;

        foreach ([['connection_error' => true], ['response' => new Response(403), 'code' => 'AccessDenied']] as $fallo) {
            Storage::set('s3', Storage::build([
                'region' => 'us-east-2', 'bucket' => 'pruebas', 'credentials' => false, 'retries' => 0,
                'handler' => fn (CommandInterface $orden) => Create::rejectionFor(new S3Exception('fallo', $orden, $fallo)),
            ] + config('filesystems.disks.s3')));

            $this->assertAvisa($this->actingAs($this->coordinador)->get(route('documentos.descargar', $documento)));
            $this->assertAvisa($this->actingAs($this->coordinador)->get(route('documentos.previsualizar', $documento)));
        }
    }

    public function test_ca44_el_fallo_queda_en_el_registro(): void
    {
        $documento = $this->version($this->archivoPdf())->documento;
        $this->fallaAlLeerEnS3();
        Exceptions::fake();

        $this->actingAs($this->coordinador)->get(route('documentos.descargar', $documento))->assertStatus(503);

        Exceptions::assertReported(ArchivoNoLegible::class);
    }

    public function test_ca42_el_zip_de_una_carpeta_no_sale_a_medias(): void
    {
        $carpeta = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $this->version($this->archivoPdf('a.pdf', 'UNO'), $carpeta);
        $segunda = $this->version($this->archivoPdf('b.pdf', 'DOS'), $carpeta);
        $url = route('carpetas.descargar', $carpeta);

        // Falla solo el segundo: el primero ya estaba en el ZIP.
        $this->assertCadaUnaAvisa([$url], $segunda->ruta);
    }

    public function test_ca44_un_archivo_que_no_esta_sigue_como_antes(): void
    {
        $carpeta = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $version = $this->version($this->archivoPdf(), $carpeta);
        $this->version($this->archivoPdf('b.pdf', 'DOS'), $carpeta);
        $documento = $version->documento;
        Storage::disk('s3')->delete($version->ruta);

        $this->actingAs($this->coordinador)->get(route('documentos.descargar', $documento))->assertNotFound();
        $this->actingAs($this->coordinador)->get(route('documentos.previsualizar', $documento))->assertNotFound();

        $zip = new ZipArchive;
        $zip->open($this->actingAs($this->coordinador)->get(route('carpetas.descargar', $carpeta))
            ->assertOk()->baseResponse->getFile()->getPathname());
        $this->assertSame(2, $zip->numFiles); // la carpeta y el que sí está
        $zip->close();
    }

    public function test_ca44_la_descarga_lleva_las_mismas_cabeceras_y_el_mismo_contenido(): void
    {
        $version = $this->version($this->archivoPdf('Acta número 1.pdf', 'CONTENIDO'));
        $esperada = Storage::disk('s3')->download($version->ruta, $version->nombre_original);

        $respuesta = $this->actingAs($this->coordinador)->get(route('documentos.descargar', $version->documento))->assertOk();

        foreach (['content-type', 'content-length', 'content-disposition'] as $cabecera) {
            $this->assertSame($esperada->headers->get($cabecera), $respuesta->headers->get($cabecera), $cabecera);
        }
        $this->assertSame(Storage::disk('s3')->get($version->ruta), $respuesta->streamedContent());
    }

    /*
    |--------------------------------------------------------------------------
    | Derivaciones y Seguridad CCTV: fotos, archivos, ZIP y Excel
    |--------------------------------------------------------------------------
    */

    public function test_ca44_la_foto_y_el_archivo_firmado_de_una_derivacion_avisan(): void
    {
        $derivacion = $this->derivacion([
            'soporte_documento_id' => $this->version($this->archivoPdf())->documento_id,
            'evidencia1_documento_id' => $this->version($this->jpg())->documento_id,
        ]);
        $this->assertCadaUnaAvisa([route('admin.turnos.derivaciones.foto', [$derivacion, 1])]);

        $firmada = URL::temporarySignedRoute(
            'derivaciones.archivo', now()->addDay(), ['documento' => $derivacion->soporte->uuid],
        );
        $this->fallaAlLeerEnS3(null);
        $this->fallaAlPreguntarEnS3(false);
        $this->app['auth']->forgetGuards();
        $this->get($firmada)->assertOk();

        $this->fallaAlLeerEnS3();
        $this->assertAvisa($this->get($firmada));
    }

    public function test_ca42_el_zip_y_el_excel_de_derivaciones_avisan(): void
    {
        $this->derivacion(['evidencia1_documento_id' => $this->version($this->jpg())->documento_id]);
        $zip = route('admin.turnos.derivaciones.fotos');
        $excel = route('admin.turnos.derivaciones.exportar');

        $this->fallaAlLeerEnS3();
        $this->assertAvisaSinTemporales($zip);

        // El Excel solo pregunta si el archivo está.
        $this->fallaAlLeerEnS3(null);
        $this->fallaAlPreguntarEnS3();
        $this->assertAvisaSinTemporales($zip);
        $this->assertAvisaSinTemporales($excel);
    }

    public function test_ca44_un_archivo_de_la_ficha_cctv_avisa(): void
    {
        $caso = CasoCctv::factory()->de($this->calle)->atendido()->create([
            'soporte_documento_id' => $this->version($this->jpg())->documento_id,
        ]);

        $this->assertCadaUnaAvisa([route('admin.turnos.cctv.archivo', [$caso, 'soporte'])]);
    }

    public function test_ca42_el_zip_y_el_excel_de_cctv_avisan(): void
    {
        CasoCctv::factory()->de($this->calle)->atendido()->create([
            'soporte_documento_id' => $this->version($this->jpg())->documento_id,
        ]);
        $zip = route('admin.turnos.cctv.imagenes');

        // Falla la lectura de la foto para hacer su miniatura.
        $this->fallaAlLeerEnS3('documentos/');
        $this->assertAvisaSinTemporales($zip);

        // La miniatura ya está hecha y lo que no llega es la imagen para el ZIP.
        $this->fallaAlLeerEnS3(null);
        $this->actingAs($this->coordinador)->get($zip)->assertOk();
        $this->fallaAlLeerEnS3('documentos/');
        $this->assertAvisaSinTemporales($zip);

        $this->fallaAlLeerEnS3(null);
        $this->fallaAlPreguntarEnS3();
        // Aquí el ZIP pregunta antes de crear ningún temporal.
        $this->assertAvisa($this->actingAs($this->coordinador)->get($zip));
        $this->assertAvisaSinTemporales(route('admin.turnos.cctv.exportar'));
    }

    /*
    |--------------------------------------------------------------------------
    | Excel de supervisión y miniaturas
    |--------------------------------------------------------------------------
    */

    public function test_ca42_el_excel_de_supervision_no_sale_sin_fotos(): void
    {
        $this->supervision();
        $url = route('admin.turnos.supervisiones.exportar');

        // Ni la foto original, ni la miniatura ya guardada, ni la pregunta de si está.
        $this->fallaAlLeerEnS3('documentos/');
        $this->assertAvisaSinTemporales($url);

        $this->fallaAlLeerEnS3(null);
        $this->fallaAlGuardarEnS3();
        $this->assertAvisaSinTemporales($url);
        $this->fallaAlGuardarEnS3(false);

        $this->actingAs($this->coordinador)->get($url)->assertOk();
        $this->fallaAlLeerEnS3('miniaturas/');
        $this->assertAvisaSinTemporales($url);

        $this->fallaAlLeerEnS3(null);
        $this->fallaAlPreguntarEnS3();
        $this->assertAvisaSinTemporales($url);
    }

    public function test_ca42_una_foto_que_llega_cortada_no_deja_un_excel_con_la_foto_a_medias(): void
    {
        $this->supervision();
        $real = Storage::disk('s3');
        $disco = Mockery::mock($real);
        $disco->shouldReceive('get')->andReturnUsing(fn (string $ruta) => substr($real->get($ruta), 0, -20));
        Storage::set('s3', $disco);

        $this->assertAvisaSinTemporales(route('admin.turnos.supervisiones.exportar'));
        $this->assertSame([], $real->allFiles('miniaturas'));
    }

    public function test_ca44_generar_miniaturas_sigue_con_las_demas_si_una_foto_no_se_puede_leer(): void
    {
        $mala = $this->version($this->jpg());
        $buena = $this->version($this->jpg());
        $this->fallaAlLeerEnS3($mala->ruta);

        $this->artisan('miniaturas:generar')->expectsOutput('Fotos con miniatura: 1')->assertSuccessful();

        $this->assertSame(["miniaturas/{$buena->id}.jpg"], Storage::disk('s3')->allFiles('miniaturas'));
    }

    /*
    |--------------------------------------------------------------------------
    | Vía pública, ficha de Usuarios HC y cierre
    |--------------------------------------------------------------------------
    */

    public function test_ca44_el_soporte_de_la_via_publica_avisa_sin_mostrar_datos(): void
    {
        Marcacion::factory()->de($this->persona)->create(['marcada_at' => now()->subHours(3)]);

        $derivacion = $this->derivacion([
            'numero' => 1, 'estado' => Derivacion::PENDIENTE, 'colaborador_id' => null, 'cedula' => null, 'nombre' => null,
            'soporte_documento_id' => $this->version($this->archivoPdf())->documento_id,
        ]);
        $caso = CasoCctv::factory()->de($this->calle)->create([
            'soporte_documento_id' => $this->version($this->archivoPdf())->documento_id,
            'colaborador_id' => $this->persona->id, 'nodo_id' => $this->nodo->id,
        ]);

        $pedidos = [
            ['derivacion', 'derivacion.caso', $derivacion->numero],
            ['seguridad_cctv', 'cctv.caso', $caso->numero],
        ];

        foreach ($pedidos as [$tipo, $ruta, $numero]) {
            $token = EnlaceTurno::generarToken();
            EnlaceTurno::factory()->de($this->calle)->conToken($token)->create(['tipo' => $tipo]);
            $url = $this->postJson(route($ruta, ['token' => $token]), ['cedula' => self::CEDULA, 'numero' => (string) $numero])
                ->assertOk()->json('soporte.url');

            foreach ([false, true] as $alPreguntar) {
                $this->fallaAlLeerEnS3($alPreguntar ? null : '');
                $this->fallaAlPreguntarEnS3($alPreguntar);
                $respuesta = $this->get($url);
                $this->assertAvisa($respuesta);
                $respuesta->assertDontSee(self::CEDULA)->assertDontSee($this->persona->nombre)->assertDontSee('documentos/');
            }

            $this->fallaAlLeerEnS3(null);
            $this->fallaAlPreguntarEnS3(false);
            $this->get($url)->assertOk();
        }
    }

    public function test_ca44_la_foto_de_la_ficha_de_usuarios_hc_avisa(): void
    {
        $basica = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc'],
        ]);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $basica);
        $this->actingAs($editor)->post(route('usuarios-hc.store'), [
            'tipo_documento' => 'CC', 'numero_documento' => '5005', 'primer_nombre' => 'Luz', 'primer_apellido' => 'Pérez',
            'foto' => $this->jpg(),
        ])->assertSessionHasNoErrors();
        $ficha = UsuarioHc::withoutGlobalScopes()->where('numero_documento', '5005')->sole();

        $this->assertCadaUnaAvisa([route('usuarios-hc.foto', $ficha)], usuario: $editor);

        $this->fallaAlLeerEnS3(null);
        $this->fallaAlPreguntarEnS3(false);
        Storage::disk('s3')->delete($ficha->foto->ruta);
        $this->actingAs($editor)->get(route('usuarios-hc.foto', $ficha))->assertNotFound();
    }

    public function test_ca44_el_archivo_de_un_cierre_avisa(): void
    {
        $cierre = Cierre::factory()->en(Sede::factory()->en($this->calle)->create())->create();
        $url = route('ingresos-egresos.cierres.descargar', $cierre->id);

        $this->assertCadaUnaAvisa([$url]);

        $this->fallaAlLeerEnS3(null);
        $this->fallaAlPreguntarEnS3(false);
        Storage::disk('s3')->delete($cierre->ruta);
        $this->actingAs($this->coordinador)->get($url)->assertNotFound();
    }

    public function test_ca44_con_disco_local_un_archivo_que_no_se_puede_leer_tambien_avisa(): void
    {
        Storage::fake('local');
        config(['repositorio.disco' => 'local']);
        $version = $this->version($this->archivoPdf());

        // El disco dice que está, pero la lectura no entrega nada.
        $disco = Mockery::mock(Storage::disk('local'));
        $disco->shouldReceive('readStream')->andReturn(null);
        $disco->shouldReceive('get')->andReturn(null);
        Storage::set('local', $disco);

        $this->assertAvisa($this->actingAs($this->coordinador)->get(route('documentos.descargar', $version->documento)));
        $this->assertAvisa($this->actingAs($this->coordinador)->get(route('documentos.previsualizar', $version->documento)));
    }

    /*
    |--------------------------------------------------------------------------
    | Ayudas
    |--------------------------------------------------------------------------
    */

    /** Cada dirección avisa si el disco no deja leer y también si no contesta si el archivo está. */
    private function assertCadaUnaAvisa(array $urls, string $prefijo = '', ?User $usuario = null): void
    {
        $usuario ??= $this->coordinador;

        foreach ($urls as $url) {
            $this->fallaAlPreguntarEnS3(false);
            $this->fallaAlLeerEnS3($prefijo);
            $this->assertAvisa($this->actingAs($usuario)->get($url));

            $this->fallaAlLeerEnS3(null);
            $this->fallaAlPreguntarEnS3();
            $this->assertAvisa($this->actingAs($usuario)->get($url));
        }
    }

    private function assertAvisa(TestResponse $respuesta): void
    {
        $respuesta->assertStatus(503)->assertSee(self::AVISO);
        // Es la página del aviso, no un archivo ni un ZIP o un Excel a medias.
        $this->assertStringContainsString('text/html', (string) $respuesta->headers->get('content-type'));
        $this->assertNull($respuesta->headers->get('content-disposition'));
    }

    private function assertAvisaSinTemporales(string $url): void
    {
        TemporalesAnotados::$rutas = [];

        $this->assertAvisa($this->actingAs($this->coordinador)->get($url));
        gc_collect_cycles();
        clearstatcache();

        $this->assertNotEmpty(TemporalesAnotados::$rutas);
        $this->assertSame([], array_merge(...array_map(fn (string $ruta): array => glob($ruta.'*'), TemporalesAnotados::$rutas)), $url);
    }

    private function version(UploadedFile $archivo, ?Carpeta $carpeta = null): DocumentoVersion
    {
        $documento = Documento::factory()->create(['dependencia_id' => $this->dependencia->id, 'carpeta_id' => $carpeta?->id]);

        return app(AlmacenamientoDocumentos::class)->guardarVersion($documento, $archivo);
    }

    private function jpg(): UploadedFile
    {
        $imagen = imagecreatetruecolor(40, 40);
        ob_start();
        imagejpeg($imagen);

        return $this->archivo('foto.jpg', (string) ob_get_clean(), 'image/jpeg');
    }

    private function derivacion(array $datos): Derivacion
    {
        return Derivacion::create($datos + [
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id,
            'colaborador_id' => $this->persona->id, 'cedula' => self::CEDULA, 'nombre' => 'Ana Ruiz',
            'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00', 'entidad' => 'ICBF',
            'descripcion' => 'Traslado', 'ubicacion' => 'Castilla', 'estado' => Derivacion::SOLUCIONADA,
        ]);
    }

    private function supervision(): void
    {
        $punto = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque Bolívar', 'activo' => true]);
        $turno = TipoTurno::create(['componente_id' => $this->calle->id, 'codigo' => 'N1', 'nombre' => 'Mañana', 'es_turno' => true, 'hora_inicio' => '05:00', 'hora_fin' => '12:30', 'horas_nomina' => 7, 'activo' => true]);
        $dinamizador = Colaborador::factory()->en($this->calle, $this->nodo)->create(['documento' => '2001', 'cargo' => 'Educador']);

        foreach ([$this->persona, $dinamizador] as $persona) {
            Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHours(2)]);
        }

        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($token)->create(['tipo' => 'supervision']);

        $this->post(route('supervision.registrar', ['token' => $token]), [
            'cedula' => self::CEDULA, 'punto_critico_id' => $punto->id, 'nodo_id' => $this->nodo->id,
            'fecha_visita' => now()->toDateString(), 'hora_visita' => '10:15',
            'dinamizador1' => '2001', 'tipo_turno_id' => $turno->id, 'descripcion_punto' => 'Consumo activo.',
            ...array_fill_keys(array_keys(Supervision::CRITERIOS), 5),
            'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => 'no', 'recomendaciones' => 'Ninguna.',
            'evidencia1' => $this->jpg(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Supervision::withoutGlobalScopes()->count());
    }
}
