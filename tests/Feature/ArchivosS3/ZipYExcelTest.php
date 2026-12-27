<?php

namespace Tests\Feature\ArchivosS3;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Http\Controllers\Admin\Turnos\DerivacionController;
use App\Http\Controllers\Admin\Turnos\SupervisionController;
use App\Models\Auditoria;
use App\Models\Carpeta;
use App\Models\CasoCctv;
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
use App\Models\Supervision;
use App\Models\TipoTurno;
use App\Models\User;
use App\Services\AlmacenamientoDocumentos;
use App\Support\Xlsx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery;
use RuntimeException;
use Tests\TestCase;
use Throwable;
use ZipArchive;

require_once __DIR__.'/TemporalesAnotados.php';

/** DOC-39, CA-41 y CA-42: con el disco como S3, los ZIP y los Excel con fotos salen completos y sin restos. */
class ZipYExcelTest extends TestCase
{
    use DiscoComoS3;
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private User $coordinador;

    /** @var object{rutas: list<string>} el servicio, anotando los temporales que entrega */
    private object $almacenamiento;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usarDiscoComoS3();
        Carbon::setTestNow(Carbon::today()->setTime(11, 0));

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id,
            'nombre' => 'Calle',
            'slug' => 'calle',
            'config' => ['cargos' => ['Educador', 'Apoyo al control territorial'], 'cargos_supervision' => ['Apoyo al control territorial']],
        ]);
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);

        $this->almacenamiento = new class extends AlmacenamientoDocumentos
        {
            public array $rutas = [];

            /** Al traer un archivo desaparece el anterior, ya anotado en el ZIP: falla close(). */
            public bool $rompeElZip = false;

            /** Igual, con las miniaturas de un Excel. */
            public bool $rompeElExcel = false;

            private ?string $anterior = null;

            public function rutaLocal(DocumentoVersion $version): string
            {
                $ruta = parent::rutaLocal($version);

                if ($this->rompeElZip) {
                    if ($this->anterior !== null) {
                        @unlink($this->anterior);
                    }
                    $this->anterior = $ruta;
                }

                return $this->rutas[] = $ruta;
            }

            public function miniatura(DocumentoVersion $version): ?array
            {
                $miniatura = parent::miniatura($version);

                if ($miniatura && $this->rompeElExcel) {
                    if ($this->anterior !== null) {
                        @unlink($this->anterior);
                    }
                    $this->anterior = $miniatura['archivo'];
                }

                if ($miniatura) {
                    $this->rutas[] = $miniatura['archivo'];
                }

                return $miniatura;
            }
        };
        $this->app->instance(AlmacenamientoDocumentos::class, $this->almacenamiento);
    }

    /*
    |--------------------------------------------------------------------------
    | ZIP de una carpeta
    |--------------------------------------------------------------------------
    */

    private function carpeta(string $nombre, ?Carpeta $padre = null): Carpeta
    {
        return Carpeta::create(['dependencia_id' => $this->dependencia->id, 'carpeta_id' => $padre?->id, 'nombre' => $nombre]);
    }

    private function subir(string $nombre, Carpeta $carpeta, UploadedFile $archivo): Documento
    {
        $this->actingAs($this->coordinador)
            ->post(route('documentos.store'), ['nombre' => $nombre, 'carpeta_id' => $carpeta->id, 'archivo' => $archivo])
            ->assertSessionHasNoErrors();

        return Documento::latest('id')->firstOrFail();
    }

    public function test_ca42_el_zip_de_la_carpeta_trae_cada_archivo_con_su_contenido_y_la_auditoria_los_cuenta(): void
    {
        $raiz = $this->carpeta('Evidencias');
        $sub = $this->carpeta('Octubre', $raiz);
        $acta = $this->archivoPdf('acta.pdf', 'ACTA DE LA RAIZ');
        $foto = $this->jpg(200, 0, 0);
        $informe = $this->archivoPdf('informe.pdf', 'INFORME DE OCTUBRE');
        $esperado = [
            'Evidencias/Acta.pdf' => $acta->getContent(),
            'Evidencias/Foto.jpg' => $foto->getContent(),
            'Evidencias/Octubre/Informe.pdf' => $informe->getContent(),
        ];

        $this->subir('Acta', $raiz, $acta);
        $this->subir('Foto', $raiz, $foto);
        $this->subir('Informe', $sub, $informe);
        $this->subir('Retirado', $raiz, $this->archivoPdf('r.pdf', 'RETIRADO'))->update(['activo' => false]);
        // Registrado pero sin objeto en el bucket: no va y no se cuenta.
        $perdido = $this->subir('Perdido', $raiz, $this->archivoPdf('p.pdf', 'PERDIDO'));
        Storage::disk('s3')->delete($perdido->versionActual->ruta);

        $zip = $this->zip($this->actingAs($this->coordinador)->get(route('carpetas.descargar', $raiz))->assertOk());

        $this->assertEquals($esperado, $this->contenidos($zip));
        $this->assertSame(['documentos' => 3], Auditoria::where('accion', AccionAuditoria::CarpetaDescargada->value)->sole()->datos);
        $this->assertTemporalesBorrados(3);
    }

    public function test_ca42_si_un_archivo_no_se_puede_traer_no_hay_zip_ni_auditoria(): void
    {
        $raiz = $this->carpeta('Evidencias');
        $this->subir('Acta', $raiz, $this->archivoPdf());

        // El archivo existe pero la lectura falla (S3 sin responder).
        $disco = Mockery::mock(Storage::disk('s3'));
        $disco->shouldReceive('readStream')->andReturn(null);
        Storage::set('s3', $disco);

        $this->actingAs($this->coordinador)->get(route('carpetas.descargar', $raiz))->assertStatus(503);

        $this->assertFalse(Auditoria::where('accion', AccionAuditoria::CarpetaDescargada->value)->exists());
    }

    public function test_ca41_el_temporal_se_borra_al_terminar_la_peticion(): void
    {
        $version = $this->subir('Acta', $this->carpeta('Evidencias'), $this->archivoPdf())->versionActual;

        $local = app(AlmacenamientoDocumentos::class)->rutaLocal($version);
        $this->assertSame(Storage::disk('s3')->get($version->ruta), file_get_contents($local));

        $this->app->terminate();

        $this->assertFileDoesNotExist($local);
    }

    public function test_ca42_una_lectura_cortada_no_entrega_zip_ni_auditoria(): void
    {
        $raiz = $this->carpeta('Evidencias');
        $this->subir('Acta', $raiz, $this->archivoPdf());

        // La conexión se corta: llegan menos bytes de los que pesa el archivo.
        $disco = Mockery::mock(Storage::disk('s3'));
        $disco->shouldReceive('readStream')->andReturnUsing(function () {
            $medio = fopen('php://memory', 'w+');
            fwrite($medio, '%PDF');
            rewind($medio);

            return $medio;
        });
        Storage::set('s3', $disco);

        $this->assertFallaSinTemporales(route('carpetas.descargar', $raiz), 'leer a medias', 503);
        $this->assertFalse(Auditoria::where('accion', AccionAuditoria::CarpetaDescargada->value)->exists());
    }

    public function test_ca42_el_zip_de_la_carpeta_amplia_el_tiempo_de_php(): void
    {
        $raiz = $this->carpeta('Evidencias');
        $antes = ini_get('max_execution_time');
        config(['repositorio.zip_reportes.segundos' => 1234]);

        try {
            $this->actingAs($this->coordinador)->get(route('carpetas.descargar', $raiz))->assertOk();

            $this->assertSame('1234', ini_get('max_execution_time'));
        } finally {
            set_time_limit((int) $antes);
        }
    }

    public function test_ca41_con_disco_local_se_usa_el_archivo_real_sin_temporal(): void
    {
        Storage::fake('local');
        config(['repositorio.disco' => 'local']);
        $version = $this->subir('Acta', $this->carpeta('Evidencias'), $this->archivoPdf())->versionActual;

        $local = app(AlmacenamientoDocumentos::class)->rutaLocal($version);
        $this->app->terminate();

        $this->assertSame(Storage::disk('local')->path($version->ruta), $local);
        $this->assertFileExists($local);
    }

    /*
    |--------------------------------------------------------------------------
    | ZIP del reporte de derivaciones
    |--------------------------------------------------------------------------
    */

    public function test_ca42_el_zip_de_derivaciones_trae_el_excel_y_por_caso_sus_fotos_y_soporte(): void
    {
        $colores = [[255, 0, 0], [0, 255, 0], [0, 0, 255]];
        $esperado = [];

        foreach (['Ana Ruiz', 'Luis Mora'] as $caso => $nombre) {
            $d = Derivacion::create([
                'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id,
                'colaborador_id' => Colaborador::factory()->en($this->calle)->create()->id,
                'cedula' => "101700{$caso}", 'nombre' => $nombre, 'cargo' => 'Educador',
                'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00',
                'entidad' => 'ICBF', 'descripcion' => 'Traslado', 'ubicacion' => 'Castilla', 'estado' => Derivacion::PENDIENTE,
            ]);
            $carpeta = sprintf('%04d', $d->id).' '.now()->format('Y-m-d').' '.str($nombre)->slug();

            $soporte = $this->archivoPdf('oficio.pdf', "OFICIO {$nombre}");
            $esperado["{$carpeta}/Soporte.pdf"] = $soporte->getContent();
            $d->update(['soporte_documento_id' => $this->adjuntar($soporte)]);

            foreach ($colores as $i => [$r, $g, $b]) {
                $foto = $this->jpg($r, $g, $b, 40 + $caso);
                $n = $i + 1;
                $esperado["{$carpeta}/Evidencia {$n}.jpg"] = $foto->getContent();
                $d->update(["evidencia{$n}_documento_id" => $this->adjuntar($foto)]);
            }
        }

        $zip = $this->zip($this->actingAs($this->coordinador)->get(route('admin.turnos.derivaciones.fotos'))->assertOk());
        $contenidos = $this->contenidos($zip);

        $this->assertStringStartsWith('PK', $contenidos['derivaciones.xlsx']);
        unset($contenidos['derivaciones.xlsx']);
        $this->assertEquals($esperado, $contenidos);
        $this->assertTemporalesBorrados(8);
    }

    /*
    |--------------------------------------------------------------------------
    | ZIP de Seguridad CCTV y su Excel con miniaturas
    |--------------------------------------------------------------------------
    */

    public function test_ca42_el_zip_de_cctv_trae_las_imagenes_y_el_excel_con_miniaturas_dos_veces(): void
    {
        $caso = CasoCctv::factory()->de($this->calle)->atendido()->create(['numero' => 7]);
        $carpeta = 'CCTV-007 '.$caso->requerido_at->format('Y-m-d').'/';
        $esperado = [];
        $fotos = [];

        foreach (['soporte' => [255, 0, 0], 'evidencia1' => [0, 255, 0], 'evidencia2' => [0, 0, 255]] as $campo => [$r, $g, $b]) {
            $bytes = $this->jpg($r, $g, $b)->getContent();
            $version = DocumentoVersion::factory()->tipo('image/jpeg', 'jpg')->conArchivoEnDisco($bytes)->create([
                'documento_id' => Documento::factory()->create(['dependencia_id' => $this->dependencia->id])->id,
            ]);
            $caso->update(["{$campo}_documento_id" => $version->documento_id]);
            $esperado["{$carpeta}{$campo}.jpg"] = $bytes;
            $fotos[] = $version->id;
        }

        $nombreExcel = 'seguridad-cctv_'.now()->startOfMonth()->toDateString().'_'.now()->endOfMonth()->toDateString().'.xlsx';

        foreach ([1, 2] as $vez) {
            $zip = $this->zip($this->actingAs($this->coordinador)->get(route('admin.turnos.cctv.imagenes'))->assertOk());
            $contenidos = $this->contenidos($zip);
            $excel = $contenidos[$nombreExcel];
            unset($contenidos[$nombreExcel]);

            $this->assertEquals($esperado, $contenidos, "Descarga {$vez}");
            $this->assertSame(
                array_map(fn (int $id): string => Storage::disk('s3')->get("miniaturas/{$id}.jpg"), $fotos),
                $this->fotosDelExcel($excel),
                "Descarga {$vez}",
            );
        }

        $auditorias = Auditoria::where('accion', AccionAuditoria::CasoCctvImagenesDescargadas->value)->get();
        $this->assertSame([3, 3], $auditorias->pluck('datos.archivos')->all());
        // Dos descargas, cada una con 3 miniaturas y 3 originales.
        $this->assertTemporalesBorrados(12);
    }

    /*
    |--------------------------------------------------------------------------
    | Un ZIP que falla no deja temporales
    |--------------------------------------------------------------------------
    */

    public function test_ca42_un_zip_de_carpeta_que_falla_no_deja_temporales(): void
    {
        $raiz = $this->carpeta('Evidencias');
        $this->subir('Acta', $raiz, $this->archivoPdf('a.pdf', 'UNO'));
        $this->subir('Informe', $raiz, $this->archivoPdf('i.pdf', 'DOS'));
        $real = Storage::disk('s3');

        // El primero llega y ya está anotado en el ZIP; el segundo no.
        $veces = 0;
        $disco = Mockery::mock($real);
        $disco->shouldReceive('readStream')->andReturnUsing(function (string $ruta) use ($real, &$veces) {
            return ++$veces === 1 ? $real->readStream($ruta) : null;
        });
        Storage::set('s3', $disco);
        $this->assertFallaSinTemporales(route('carpetas.descargar', $raiz), 'traer el archivo', 503);

        // close() falso.
        Storage::set('s3', $real);
        $this->almacenamiento->rompeElZip = true;
        $this->assertFallaSinTemporales(route('carpetas.descargar', $raiz), 'close()');

        $this->assertFalse(Auditoria::where('accion', AccionAuditoria::CarpetaDescargada->value)->exists());
    }

    public function test_ca42_un_zip_de_derivaciones_que_falla_no_deja_temporales(): void
    {
        Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id,
            'cedula' => '1017000000', 'nombre' => 'Ana Ruiz', 'fecha_requerimiento' => now()->toDateString(),
            'hora_requerimiento' => '10:00', 'entidad' => 'ICBF', 'descripcion' => 'Traslado', 'ubicacion' => 'Castilla',
            'estado' => Derivacion::PENDIENTE,
            'soporte_documento_id' => $this->adjuntar($this->jpg(255, 0, 0)),
            'evidencia1_documento_id' => $this->adjuntar($this->jpg(0, 255, 0)),
        ]);
        $url = route('admin.turnos.derivaciones.fotos');
        $real = Storage::disk('s3');

        $disco = Mockery::mock($real);
        $disco->shouldReceive('readStream')->andReturn(null);
        Storage::set('s3', $disco);
        $this->assertFallaSinTemporales($url, 'traer el archivo', 503);

        // Falla el Excel: S3 no contesta si el archivo existe.
        $disco = Mockery::mock($real);
        $disco->shouldReceive('exists')->andThrow(new RuntimeException('S3 sin responder'));
        Storage::set('s3', $disco);
        $this->assertFallaSinTemporales($url, 'Excel');

        Storage::set('s3', $real);
        $this->almacenamiento->rompeElZip = true;
        $this->assertFallaSinTemporales($url, 'close()');
    }

    public function test_ca42_un_zip_de_cctv_que_falla_no_deja_temporales(): void
    {
        CasoCctv::factory()->de($this->calle)->atendido()->create([
            'soporte_documento_id' => $this->adjuntar($this->jpg(255, 0, 0)),
            'evidencia1_documento_id' => $this->adjuntar($this->jpg(0, 255, 0)),
        ]);
        $url = route('admin.turnos.cctv.imagenes');
        $real = Storage::disk('s3');

        // Falla el Excel: la miniatura no se puede guardar.
        $this->fallaAlGuardarEnS3();
        $this->assertFallaSinTemporales($url, 'Excel', 503);
        $this->fallaAlGuardarEnS3(false);

        // El Excel sale (las miniaturas ya quedan hechas) y después no llega una imagen.
        $this->actingAs($this->coordinador)->get($url)->assertOk();
        $disco = Mockery::mock($real);
        $disco->shouldReceive('readStream')->andReturnUsing(
            fn (string $ruta) => str_starts_with($ruta, 'miniaturas/') ? $real->readStream($ruta) : null,
        );
        Storage::set('s3', $disco);
        $this->assertFallaSinTemporales($url, 'traer el archivo', 503);

        Storage::set('s3', $real);
        $this->almacenamiento->rompeElZip = true;
        $this->assertFallaSinTemporales($url, 'close()');

        // Solo queda auditada la descarga que sí salió.
        $this->assertSame(1, Auditoria::where('accion', AccionAuditoria::CasoCctvImagenesDescargadas->value)->count());
    }

    /*
    |--------------------------------------------------------------------------
    | Excel sueltos que fallan
    |--------------------------------------------------------------------------
    */

    public function test_ca42_un_excel_de_derivaciones_o_de_cctv_que_falla_no_deja_temporales(): void
    {
        Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id,
            'cedula' => '1017000000', 'nombre' => 'Ana Ruiz', 'fecha_requerimiento' => now()->toDateString(),
            'hora_requerimiento' => '10:00', 'entidad' => 'ICBF', 'descripcion' => 'Traslado', 'ubicacion' => 'Castilla',
            'estado' => Derivacion::PENDIENTE, 'soporte_documento_id' => $this->adjuntar($this->jpg(255, 0, 0)),
        ]);
        CasoCctv::factory()->de($this->calle)->atendido()->create(['soporte_documento_id' => $this->adjuntar($this->jpg(0, 255, 0))]);

        $disco = Mockery::mock(Storage::disk('s3'));
        $disco->shouldReceive('exists')->andThrow(new RuntimeException('S3 sin responder'));
        Storage::set('s3', $disco);

        $this->assertFallaSinTemporales(route('admin.turnos.derivaciones.exportar'), 'Excel de derivaciones');
        $this->assertFallaSinTemporales(route('admin.turnos.cctv.exportar'), 'Excel de CCTV');
    }

    public function test_ca42_un_excel_de_supervision_que_falla_no_deja_temporales(): void
    {
        $this->supervisionConFotos();
        $url = route('admin.turnos.supervisiones.exportar');

        // La miniatura no se puede guardar.
        $this->fallaAlGuardarEnS3();
        $this->assertFallaSinTemporales($url, 'guardar la miniatura', 503);
        $this->fallaAlGuardarEnS3(false);

        // close(): al traer la segunda foto desaparece la primera, ya anotada en el Excel.
        $this->almacenamiento->rompeElExcel = true;
        $this->assertFallaSinTemporales($url, 'close()');
    }

    public function test_ca42_si_falla_antes_de_armar_el_libro_el_controlador_borra_el_temporal(): void
    {
        // Las dos fallas ocurren fuera de Xlsx::libro, donde solo limpia el controlador.
        $this->app->bind(DerivacionController::class, fn () => new class(...$this->dependenciasDe(DerivacionController::class)) extends DerivacionController
        {
            protected function consulta(Request $request): Builder
            {
                throw new RuntimeException('falla la consulta');
            }
        });
        $this->assertFallaSinTemporales(route('admin.turnos.derivaciones.exportar'), 'consultar las derivaciones');

        $this->supervisionConFotos();
        $this->app->bind(SupervisionController::class, fn () => new class(...$this->dependenciasDe(SupervisionController::class)) extends SupervisionController
        {
            protected function nota(?float $valor): mixed
            {
                throw new RuntimeException('falla una hoja de cifras');
            }
        });
        $this->assertFallaSinTemporales(route('admin.turnos.supervisiones.exportar'), 'armar las hojas de cifras');
    }

    /*
    |--------------------------------------------------------------------------
    | El libro, para quien lo llama sin proteger su temporal
    |--------------------------------------------------------------------------
    */

    public function test_ca42_un_libro_que_falla_al_armarse_no_deja_su_temporal(): void
    {
        $ruta = TemporalesAnotados::crear('xlsx');
        $filas = (function () {
            yield ['Ana Ruiz'];
            throw new RuntimeException('falla una fila');
        })();

        // La primera hoja ya quedó anotada: sin descartarla, al soltar el ZIP se escribiría.
        $this->assertLibroFalla($ruta, ['Uno' => [['Nombre'], [['Luis Mora']]], 'Dos' => [['Nombre'], $filas]], 'falla una fila');
    }

    public function test_ca42_un_libro_que_no_se_puede_cerrar_no_deja_su_temporal(): void
    {
        $ruta = TemporalesAnotados::crear('xlsx');
        $foto = TemporalesAnotados::crear('foto');
        file_put_contents($foto, 'FOTO');
        // Al armar la segunda hoja desaparece la foto ya anotada en la primera.
        $filas = (function () use ($foto) {
            unlink($foto);
            yield ['Luis Mora'];
        })();

        $this->assertLibroFalla($ruta, [
            'Uno' => [['Foto'], [[['archivo' => $foto, 'ancho' => 10, 'alto' => 10]]]],
            'Dos' => [['Nombre'], $filas],
        ], 'ZipArchive::close()');
    }

    public function test_ca42_un_libro_que_no_se_puede_crear_lo_dice(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No se pudo crear el Excel.');

        // Una carpeta no se puede abrir como ZIP.
        Xlsx::guardar(sys_get_temp_dir(), 'Uno', ['Nombre'], []);
    }

    /*
    |--------------------------------------------------------------------------
    | Excel de supervisión
    |--------------------------------------------------------------------------
    */

    public function test_ca42_el_excel_de_supervision_trae_las_fotos_tambien_la_segunda_vez(): void
    {
        $s = $this->supervisionConFotos();

        foreach ([1, 2] as $vez) {
            $respuesta = $this->actingAs($this->coordinador)->get(route('admin.turnos.supervisiones.exportar'))->assertOk();
            $fotos = $this->fotosDelExcel(file_get_contents($respuesta->baseResponse->getFile()->getPathname()));
            $miniaturas = array_map(
                fn (int $documento): string => Storage::disk('s3')->get('miniaturas/'.Documento::findOrFail($documento)->versionActual->id.'.jpg'),
                [$s->evidencia1_documento_id, $s->evidencia2_documento_id],
            );

            $this->assertNotSame($miniaturas[0], $miniaturas[1]);
            $this->assertSame($miniaturas, $fotos, "Descarga {$vez}");
        }

        $this->assertTemporalesBorrados(4);
    }

    public function test_ca42_si_la_miniatura_no_se_guarda_se_detiene(): void
    {
        $version = DocumentoVersion::factory()->tipo('image/jpeg', 'jpg')
            ->conArchivoEnDisco($this->jpg(255, 0, 0)->getContent())->create();
        $this->fallaAlGuardarEnS3();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No se pudo guardar la miniatura');
        app(AlmacenamientoDocumentos::class)->miniatura($version);
    }

    /*
    |--------------------------------------------------------------------------
    | Ayudas
    |--------------------------------------------------------------------------
    */

    private function supervisionConFotos(): Supervision
    {
        $nodo = Nodo::factory()->create(['componente_id' => $this->calle->id]);
        $punto = PuntoCritico::create(['componente_id' => $this->calle->id, 'nombre' => 'Parque Bolívar', 'activo' => true]);
        $turno = TipoTurno::create(['componente_id' => $this->calle->id, 'codigo' => 'N1', 'nombre' => 'Mañana', 'es_turno' => true, 'hora_inicio' => '05:00', 'hora_fin' => '12:30', 'horas_nomina' => 7, 'activo' => true]);

        foreach (['1001' => 'Apoyo al control territorial', '2001' => 'Educador'] as $cedula => $cargo) {
            $persona = Colaborador::factory()->en($this->calle)->create(['documento' => (string) $cedula, 'cargo' => $cargo, 'nodo_id' => $nodo->id]);
            Marcacion::factory()->de($persona)->create(['marcada_at' => now()->subHours(2)]);
        }

        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($this->calle)->conToken($token)->create(['tipo' => 'supervision']);

        $this->post(route('supervision.registrar', ['token' => $token]), [
            'cedula' => '1001', 'punto_critico_id' => $punto->id, 'nodo_id' => $nodo->id,
            'fecha_visita' => now()->toDateString(), 'hora_visita' => '10:15',
            'dinamizador1' => '2001', 'tipo_turno_id' => $turno->id, 'descripcion_punto' => 'Consumo activo.',
            ...array_fill_keys(array_keys(Supervision::CRITERIOS), 5),
            'calificacion_global' => 4, 'incidencia' => 'leve', 'casos_escalados' => 'no', 'recomendaciones' => 'Ninguna.',
            'evidencia1' => $this->jpg(255, 0, 0), 'evidencia2' => $this->jpg(0, 0, 255),
        ])->assertSessionHasNoErrors();

        return Supervision::withoutGlobalScopes()->sole();
    }

    /** Un JPEG de verdad y distinto según el color. */
    private function jpg(int $r, int $g, int $b, int $lado = 40): UploadedFile
    {
        $imagen = imagecreatetruecolor($lado, $lado);
        imagefill($imagen, 0, 0, imagecolorallocate($imagen, $r, $g, $b));
        ob_start();
        imagejpeg($imagen);

        return $this->archivo('foto.jpg', ob_get_clean(), 'image/jpeg');
    }

    private function adjuntar(UploadedFile $archivo): int
    {
        $documento = Documento::factory()->create(['dependencia_id' => $this->dependencia->id]);
        app(AlmacenamientoDocumentos::class)->guardarVersion($documento, $archivo);

        return $documento->id;
    }

    private function zip(TestResponse $respuesta): ZipArchive
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($respuesta->baseResponse->getFile()->getPathname()));

        return $zip;
    }

    /** @return array<string, string> nombre => bytes, sin las carpetas */
    private function contenidos(ZipArchive $zip): array
    {
        $contenidos = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombre = $zip->getNameIndex($i);

            if (! str_ends_with($nombre, '/')) {
                $contenidos[$nombre] = $zip->getFromIndex($i);
            }
        }

        $zip->close();

        return $contenidos;
    }

    /** @return list<string> las imágenes de xl/media de la primera hoja, en orden */
    private function fotosDelExcel(string $excel): array
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($ruta, $excel);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($ruta));

        $fotos = [];
        for ($i = 1; ($foto = $zip->getFromName("xl/media/hoja1-image{$i}.jpeg")) !== false; $i++) {
            $fotos[] = $foto;
        }

        $zip->close();
        @unlink($ruta);

        return $fotos;
    }

    /** La descarga falla (503 si es el disco el que no deja leer o guardar) y no queda ningún temporal. */
    private function assertFallaSinTemporales(string $url, string $caso, int $estado = 500): void
    {
        TemporalesAnotados::$rutas = [];

        $this->actingAs($this->coordinador)->get($url)->assertStatus($estado);
        gc_collect_cycles();
        clearstatcache();

        $this->assertNotEmpty(TemporalesAnotados::$rutas, "Falla al {$caso}: no se anotó ningún temporal");
        // Con el comodín entra también el que libzip deja al lado mientras escribe.
        $quedan = array_merge(...array_map(fn (string $ruta): array => glob($ruta.'*'), TemporalesAnotados::$rutas));
        $this->assertSame([], $quedan, "Falla al {$caso}");
    }

    private function assertLibroFalla(string $ruta, array $hojas, string $mensaje): void
    {
        $error = null;

        try {
            Xlsx::libro($ruta, $hojas);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        // La excepción retiene el ZIP en su traza: hay que soltarla para ver si escribe al final.
        unset($e);
        gc_collect_cycles();
        clearstatcache();

        $this->assertStringContainsString($mensaje, (string) $error);
        $this->assertSame([], glob($ruta.'*'));
    }

    /** @return list<object> lo que pide el constructor, para las subclases de prueba */
    private function dependenciasDe(string $clase): array
    {
        return array_map(
            fn ($parametro) => $this->app->make($parametro->getType()->getName()),
            (new \ReflectionClass($clase))->getConstructor()?->getParameters() ?? [],
        );
    }

    private function assertTemporalesBorrados(int $cuantos): void
    {
        $this->assertCount($cuantos, $this->almacenamiento->rutas);

        foreach ($this->almacenamiento->rutas as $ruta) {
            $this->assertFileDoesNotExist($ruta);
        }
    }
}
