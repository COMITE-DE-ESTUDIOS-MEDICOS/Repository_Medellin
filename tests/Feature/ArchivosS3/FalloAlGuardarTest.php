<?php

namespace Tests\Feature\ArchivosS3;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\EnlaceCarga;
use App\Models\EnlaceTurno;
use App\Models\Marcacion;
use App\Models\Nodo;
use App\Models\Recepcion;
use App\Models\User;
use App\Models\UsuarioHc;
use Aws\CommandInterface;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use League\Flysystem\UnableToCheckExistence;
use League\Flysystem\UnableToCheckFileExistence;
use Mockery;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Tests\TestCase;

/**
 * DOC-39, CA-44: si el archivo no se puede guardar o copiar, la pantalla lo dice, no queda
 * ningún registro sin archivo y no se audita lo que no ocurrió. Vale con `s3` y con `local`.
 */
class FalloAlGuardarTest extends TestCase
{
    use DiscoComoS3, RefreshDatabase;

    private const AVISO = 'No se pudo guardar el archivo. Inténtalo de nuevo.';

    private const AVISO_FOTO = 'No se pudo guardar la foto. Inténtalo de nuevo.';

    private Dependencia $dependencia;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->usarDiscoComoS3();
        Notification::fake();

        $this->dependencia = Dependencia::factory()->create();
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
    }

    public function test_ca44_si_falla_el_guardado_no_queda_documento_y_se_ve_el_aviso(): void
    {
        $this->fallaAlGuardarEnS3();

        $this->assertAvisaEnPantalla($this->subir(), route('documentos.create'));

        $this->assertNadaRegistrado();
    }

    public function test_ca44_si_falla_el_guardado_no_queda_version_nueva(): void
    {
        $documento = $this->subido();
        $antes = [DocumentoVersion::count(), DB::table('auditorias')->count(), $documento->fresh()->updated_at->toJSON()];
        $this->fallaAlGuardarEnS3();

        $respuesta = $this->actingAs($this->editor)->from(route('documentos.show', $documento))
            ->post(route('documentos.versiones.store', $documento), ['archivo' => $this->archivoPdf('v2.pdf', 'DOS')]);

        $this->assertAvisaEnPantalla($respuesta, route('documentos.show', $documento));
        $this->assertSame($antes, [DocumentoVersion::count(), DB::table('auditorias')->count(), $documento->fresh()->updated_at->toJSON()]);
    }

    public function test_ca44_un_enlace_de_carga_responde_422_con_el_aviso_y_no_registra_ni_gasta_el_uso(): void
    {
        $token = EnlaceCarga::generarToken();
        $enlace = EnlaceCarga::factory()->conToken($token)
            ->hacia(Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]))
            ->creadoPor($this->editor)->create(['max_usos' => 1]);
        $this->fallaAlGuardarEnS3();

        // Así lo pide la carga por tandas, que muestra el primer error del 422.
        $this->postJson(route('envio.recibir', ['token' => $token]), [
            'remitente_nombre' => 'Persona de prueba', 'remitente_email' => 'prueba@ejemplo.co',
            'remitente_entidad' => 'Entidad de prueba', 'nodo' => 1,
            'archivo' => [$this->archivoPdf('externo.pdf', 'TRES')],
            'lote' => (string) Str::uuid(), 'lote_parte' => 1, 'lote_partes' => 1, 'lote_archivos' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['archivo' => self::AVISO]);

        $this->assertNadaRegistrado();
        $this->assertSame(0, Recepcion::withoutGlobalScopes()->count());
        $this->assertSame(0, (int) $enlace->fresh()->usos);
    }

    public function test_ca44_si_falla_la_foto_no_queda_la_marca_de_turno_y_se_puede_repetir(): void
    {
        $calle = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Territorio', 'slug' => 'territorio',
        ]);
        $nodo = Nodo::factory()->conZona()->create(['componente_id' => $calle->id]);
        Colaborador::factory()->en($calle, $nodo)->create(['documento' => '1017000111']);
        $token = EnlaceTurno::generarToken();
        EnlaceTurno::factory()->de($calle)->conToken($token)->create(['tipo' => 'turno']);

        $marcar = fn () => $this->from(route('turno.enlace', ['token' => $token]))
            ->post(route('turno.marcar', ['token' => $token]), [
                'cedula' => '1017000111', 'lat' => 6.2476, 'lng' => -75.5658, 'precision_m' => 15,
                'municipio' => 'Medellín, Antioquia', 'epp' => 'si', 'foto' => $this->archivoJpg('selfie.jpg'),
            ]);

        $this->fallaAlGuardarEnS3();
        $this->assertAvisaEnPantalla($marcar(), route('turno.enlace', ['token' => $token]));

        $this->assertSame(0, Marcacion::withoutGlobalScopes()->count());
        $this->assertNadaRegistrado();

        $this->fallaAlGuardarEnS3(false);
        $marcar()->assertSessionHasNoErrors();
        $this->assertSame(1, Marcacion::withoutGlobalScopes()->count());
    }

    public function test_ca44_si_falla_la_copia_no_queda_documento_ni_carpeta_copiados(): void
    {
        $origen = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $destino = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $documento = $this->subido($origen);
        $antes = $this->conteos();
        $this->fallaAlCopiarEnS3();

        foreach ([
            [route('documentos.copiar', $documento), ['carpeta_id' => $destino->id], route('documentos.show', $documento)],
            [route('carpetas.copiar', $origen), ['carpeta_id' => $destino->id], route('documentos.index')],
            [route('documentos.lote'), ['accion' => 'copiar', 'documentos' => [$documento->uuid], 'destino' => $destino->id], route('documentos.index')],
        ] as [$url, $datos, $pantalla]) {
            $respuesta = $this->actingAs($this->editor)->from($pantalla)->post($url, $datos);

            $this->assertAvisaEnPantalla($respuesta, $pantalla);
            $this->assertSame($antes, $this->conteos());
        }
    }

    public function test_ca44_copiar_un_documento_con_s3_sin_responder_avisa_y_no_queda_nada(): void
    {
        $destino = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $documento = $this->subido();
        $antes = $this->conteos();
        $this->alPreguntarSiExisteS3Lanza(UnableToCheckExistence::forLocation('x'));
        $pantalla = route('documentos.show', $documento);

        $respuesta = $this->actingAs($this->editor)->from($pantalla)
            ->post(route('documentos.copiar', $documento), ['carpeta_id' => $destino->id]);

        $this->assertAvisaEnPantalla($respuesta, $pantalla);
        $this->assertSame($antes, $this->conteos());
    }

    public function test_ca44_copiar_una_carpeta_con_s3_sin_responder_avisa_y_no_queda_nada(): void
    {
        $origen = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $destino = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $this->subido($origen);
        $antes = $this->conteos();
        $this->alPreguntarSiExisteS3Lanza(UnableToCheckExistence::forLocation('x'));
        $pantalla = route('documentos.index');

        $respuesta = $this->actingAs($this->editor)->from($pantalla)
            ->post(route('carpetas.copiar', $origen), ['carpeta_id' => $destino->id]);

        $this->assertAvisaEnPantalla($respuesta, $pantalla);
        $this->assertSame($antes, $this->conteos());
    }

    public function test_ca44_copiar_por_lote_con_s3_negando_el_acceso_avisa_y_no_queda_nada(): void
    {
        $origen = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $destino = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $documento = $this->subido();
        $this->subido($origen);
        $antes = $this->conteos();
        $this->alPreguntarSiExisteS3Lanza(
            UnableToCheckFileExistence::forLocation('x', new RuntimeException('403 Forbidden')),
        );
        $pantalla = route('documentos.index');

        foreach ([['documentos' => [$documento->uuid]], ['carpetas' => [$origen->uuid]]] as $seleccion) {
            $respuesta = $this->actingAs($this->editor)->from($pantalla)
                ->post(route('documentos.lote'), ['accion' => 'copiar', 'destino' => $destino->id] + $seleccion);

            $this->assertAvisaEnPantalla($respuesta, $pantalla);
            $this->assertSame($antes, $this->conteos());
        }
    }

    public function test_ca44_con_local_si_no_se_puede_escribir_el_archivo_no_queda_version(): void
    {
        config(['repositorio.disco' => 'local']);
        $documento = $this->subido();
        $antes = $this->conteos();

        // Una carpeta donde iría el archivo: la escritura falla de verdad y el disco dice false.
        Str::createUuidsUsing(fn () => Uuid::fromString('00000000-0000-4000-8000-000000000001'));
        Storage::disk('local')->makeDirectory(sprintf(
            'documentos/%d/%d/v2-00000000-0000-4000-8000-000000000001.pdf', $this->dependencia->id, $documento->id,
        ));

        $respuesta = $this->actingAs($this->editor)->from(route('documentos.show', $documento))
            ->post(route('documentos.versiones.store', $documento), ['archivo' => $this->archivoPdf('v2.pdf', 'DOS')]);
        Str::createUuidsNormally();

        $this->assertAvisaEnPantalla($respuesta, route('documentos.show', $documento));
        $this->assertSame($antes, $this->conteos());
    }

    public function test_ca44_con_local_si_no_se_puede_crear_la_carpeta_no_queda_documento_ni_copia(): void
    {
        config(['repositorio.disco' => 'local']);

        // Un archivo donde iría la carpeta «documentos»: como un disco sin permiso de escritura.
        Storage::disk('local')->put('documentos', 'estorbo');
        $this->assertAvisaEnPantalla($this->subir(), route('documentos.create'));
        $this->assertNadaRegistrado();

        Storage::disk('local')->delete('documentos');
        $documento = $this->subido();
        $antes = $this->conteos();
        Storage::disk('local')->put(sprintf('documentos/%d/%d', $this->dependencia->id, $documento->id + 1), 'estorbo');

        $respuesta = $this->actingAs($this->editor)->from(route('documentos.show', $documento))
            ->post(route('documentos.copiar', $documento), []);

        $this->assertAvisaEnPantalla($respuesta, route('documentos.show', $documento));
        $this->assertSame($antes, $this->conteos());
    }

    /** El adaptador real de S3, sin red: sin conexión o con 403, subir y copiar avisan. */
    public function test_ca44_con_el_adaptador_real_sin_red_o_con_403_avisa_y_no_queda_nada(): void
    {
        $origen = Carpeta::factory()->create(['dependencia_id' => $this->dependencia->id]);
        $documento = $this->subido($origen);
        $antes = $this->conteos();
        $pantalla = route('documentos.show', $documento);

        foreach ([['connection_error' => true], ['response' => new Response(403), 'code' => 'AccessDenied']] as $fallo) {
            $this->s3Caido($fallo);

            foreach ([
                [route('documentos.store'), ['nombre' => 'Otra', 'archivo' => $this->archivoPdf('o.pdf', 'O')]],
                [route('documentos.versiones.store', $documento), ['archivo' => $this->archivoPdf('v2.pdf', 'DOS')]],
                [route('documentos.copiar', $documento), []],
                [route('carpetas.copiar', $origen), []],
            ] as [$url, $datos]) {
                $this->actingAs($this->editor)->from($pantalla)->post($url, $datos)
                    ->assertRedirect($pantalla)
                    ->assertSessionHasErrors(['archivo' => self::AVISO]);

                $this->assertSame($antes, $this->conteos(), $url);
            }
        }
    }

    public function test_ca44_si_falla_la_evidencia_desde_la_ficha_el_caso_queda_igual_y_se_ve_el_aviso(): void
    {
        $calle = Componente::where('slug', 'calle')->firstOrFail();
        $coordinacion = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $calle);
        $caso = CasoCctv::factory()->de($calle)->atendido()->create(['nombre' => 'Persona de prueba', 'cedula' => '123']);
        $pantalla = route('admin.turnos.cctv.show', $caso);
        $antes = $this->conteos();
        $this->fallaAlGuardarEnS3();

        $respuesta = $this->actingAs($coordinacion)->from($pantalla)
            ->post(route('admin.turnos.cctv.evidencia', [$caso, 1]), ['evidencia1' => $this->archivoJpg()]);

        $this->assertAvisaEnPantalla($respuesta, $pantalla);
        $this->assertSame($antes, $this->conteos());
        $this->assertNull($caso->fresh()->evidencia1_documento_id);
    }

    public function test_ca44_con_s3_caido_no_se_crea_la_ficha_de_usuarios_hc_con_foto(): void
    {
        $editor = $this->editorDeUsuariosHc();
        $pantalla = route('usuarios-hc.create');
        $antes = [UsuarioHc::count(), DB::table('usuario_hc_fotos')->count(), DB::table('auditorias')->count()];
        $this->s3Caido(['connection_error' => true]);

        $this->actingAs($editor)->from($pantalla)->post(route('usuarios-hc.store'), [
            'tipo_documento' => 'CC', 'numero_documento' => '5005', 'primer_nombre' => 'Luz', 'primer_apellido' => 'Pérez',
            'foto' => $this->foto(),
        ])->assertRedirect($pantalla)->assertSessionHasErrors(['foto' => self::AVISO_FOTO]);

        $this->assertSame($antes, [UsuarioHc::count(), DB::table('usuario_hc_fotos')->count(), DB::table('auditorias')->count()]);
        $this->get($pantalla)->assertOk()->assertSee(self::AVISO_FOTO);
    }

    public function test_ca44_con_s3_caido_la_ficha_de_usuarios_hc_no_cambia_de_foto(): void
    {
        $editor = $this->editorDeUsuariosHc();
        $ficha = UsuarioHc::factory()->en(Componente::where('slug', 'basica')->firstOrFail())->create();
        $pantalla = route('usuarios-hc.edit', $ficha);
        $estado = fn () => [
            $ficha->fresh()->only(['foto_id', 'revision', 'primer_nombre']),
            DB::table('usuario_hc_fotos')->count(), DB::table('usuario_hc_cambios')->count(), DB::table('auditorias')->count(),
        ];
        $antes = $estado();
        $this->s3Caido(['response' => new Response(403), 'code' => 'AccessDenied']);

        $this->actingAs($editor)->from($pantalla)->put(route('usuarios-hc.update', $ficha), [
            'tipo_documento' => $ficha->tipo_documento, 'numero_documento' => $ficha->numero_documento,
            'numero_ficha' => $ficha->numero_ficha, 'primer_nombre' => 'Otro', 'primer_apellido' => $ficha->primer_apellido,
            'estado_vital' => $ficha->estado_vital, 'revision' => $ficha->revision, 'motivo' => 'Foto de prueba',
            'foto' => $this->foto(),
        ])->assertRedirect($pantalla)->assertSessionHasErrors(['foto' => self::AVISO_FOTO]);

        $this->assertSame($antes, $estado());
    }

    private function editorDeUsuariosHc(): User
    {
        $basica = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc'],
        ]);

        return $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $basica);
    }

    /** Una imagen válida hecha con GD: la de 1 × 1 de TestCase no pasa por el recodificador de la ficha. */
    private function foto(): UploadedFile
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(40, 40));

        return $this->archivo('foto.jpg', (string) ob_get_clean(), 'image/jpeg');
    }

    /** El disco `s3` de verdad, contestando cada orden con el fallo pedido (sin red). */
    private function s3Caido(array $fallo): void
    {
        Storage::set('s3', Storage::build([
            'region' => 'us-east-2', 'bucket' => 'pruebas', 'credentials' => false, 'retries' => 0,
            'handler' => fn (CommandInterface $orden) => Create::rejectionFor(new S3Exception('fallo', $orden, $fallo)),
        ] + config('filesystems.disks.s3')));
    }

    /** Como S3 sin red o con un 403: el disco no dice false, lanza. */
    private function alPreguntarSiExisteS3Lanza(UnableToCheckExistence $fallo): void
    {
        $disco = Mockery::mock(Storage::disk('s3'));
        $disco->shouldReceive('exists')->atLeast()->once()->andThrow($fallo);
        Storage::set('s3', $disco);
    }

    private function subir(?Carpeta $carpeta = null): TestResponse
    {
        return $this->actingAs($this->editor)->from(route('documentos.create'))
            ->post(route('documentos.store'), [
                'nombre' => 'Acta', 'carpeta_id' => $carpeta?->id, 'archivo' => $this->archivoPdf('acta.pdf', 'UNO'),
            ]);
    }

    private function subido(?Carpeta $carpeta = null): Documento
    {
        $this->subir($carpeta)->assertSessionHasNoErrors();

        return Documento::latest('id')->firstOrFail();
    }

    /** @return list<int> documentos, versiones, carpetas y auditorías */
    private function conteos(): array
    {
        return array_map(fn ($tabla) => DB::table($tabla)->count(), ['documentos', 'documento_versiones', 'carpetas', 'auditorias']);
    }

    private function assertNadaRegistrado(): void
    {
        $this->assertSame(0, DB::table('documentos')->count());
        $this->assertSame(0, DB::table('documento_versiones')->count());
    }

    private function assertAvisaEnPantalla(TestResponse $respuesta, string $pantalla): void
    {
        $respuesta->assertRedirect($pantalla)->assertSessionHasErrors(['archivo' => self::AVISO]);

        $this->get($pantalla)->assertOk()->assertSee(self::AVISO);
    }
}
