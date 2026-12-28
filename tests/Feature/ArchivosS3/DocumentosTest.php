<?php

namespace Tests\Feature\ArchivosS3;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\Carpeta;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\EnlaceCarga;
use App\Models\Recepcion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * DOC-39 (ARC-08, CA-41): documentos y enlaces de carga con el disco como S3. Se
 * compara el contenido de lo que se abre con lo que se subió, no solo el código.
 */
class DocumentosTest extends TestCase
{
    use DiscoComoS3, RefreshDatabase;

    private Dependencia $dependencia;

    private User $editor;

    private User $coordinador;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->usarDiscoComoS3();
        Notification::fake();

        $this->dependencia = Dependencia::factory()->create();
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia);
    }

    public function test_ca41_todo_archivo_nuevo_queda_en_s3_y_no_en_el_disco_de_la_tarea(): void
    {
        $documento = $this->subir($this->archivoPdf('acta.pdf', 'UNO'), 'Acta');
        $this->subirVersion($documento, $this->archivoPdf('acta-v2.pdf', 'DOS'));
        $this->actingAs($this->editor)
            ->post(route('documentos.copiar', $documento), ['carpeta_id' => $this->carpeta('Destino')->id])
            ->assertSessionHasNoErrors();

        [, $token] = $this->enlace($this->carpeta('Recibidos'));
        $this->post(route('envio.recibir', ['token' => $token]), $this->envio([$this->archivoPdf('externo.pdf', 'TRES')]))
            ->assertRedirect(route('envio.confirmacion'));

        $rutas = DocumentoVersion::pluck('ruta')->sort()->values()->all();

        $this->assertCount(4, $rutas);
        $this->assertSame($rutas, collect(Storage::disk('s3')->allFiles())->sort()->values()->all());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Se abren sin que haya nada en el disco de la tarea.
        foreach (Documento::withoutGlobalScopes()->with('versionActual')->get() as $cada) {
            $this->assertSame(
                Storage::disk('s3')->get($cada->versionActual->ruta),
                $this->descargar($cada)->streamedContent(),
            );
        }
    }

    public function test_ca41_subir_y_reemplazar_no_pisa_y_cada_version_se_descarga_igual(): void
    {
        $primera = $this->archivoPdf('manual.pdf', 'PRIMERA VERSION');
        $segunda = $this->archivoPdf('manual-v2.pdf', 'SEGUNDA VERSION, más larga');
        [$uno, $dos] = [$this->bytes($primera), $this->bytes($segunda)];

        $documento = $this->subir($primera, 'Manual');
        $this->assertSame($uno, $this->descargar($documento)->streamedContent());

        $this->subirVersion($documento, $segunda);

        [$v1, $v2] = $documento->versiones()->get()->sortBy('numero')->values()->all();
        $this->assertNotSame($v1->ruta, $v2->ruta);
        $this->assertSame($uno, Storage::disk('s3')->get($v1->ruta));
        $this->assertSame($dos, Storage::disk('s3')->get($v2->ruta));

        $actual = $this->descargar($documento);
        $this->assertSame($dos, $actual->streamedContent());
        $this->assertStringContainsString('manual-v2.pdf', $actual->headers->get('content-disposition'));

        $anterior = $this->actingAs($this->coordinador)
            ->get(route('documentos.versiones.descargar', [$documento, $v1]))->assertOk();
        $this->assertSame($uno, $anterior->streamedContent());
        $this->assertStringContainsString('manual.pdf', $anterior->headers->get('content-disposition'));
    }

    public function test_ca41_la_vista_previa_entrega_el_mismo_contenido(): void
    {
        foreach (['Un PDF' => $this->archivoPdf('a.pdf', 'VISTA'), 'Una imagen' => $this->archivoJpg('b.jpg')] as $nombre => $archivo) {
            $bytes = $this->bytes($archivo);
            $documento = $this->subir($archivo, $nombre);

            $respuesta = $this->actingAs($this->editor)
                ->get(route('documentos.previsualizar', $documento))->assertOk();

            $this->assertSame($bytes, $respuesta->getContent());
            $this->assertSame($documento->versionActual->mime, $respuesta->headers->get('content-type'));
            $this->assertStringStartsWith('inline;', $respuesta->headers->get('content-disposition'));
        }
    }

    public function test_ca41_copiar_un_documento_deja_un_archivo_propio_con_el_mismo_contenido(): void
    {
        $archivo = $this->archivoPdf('acta.pdf', 'CONTENIDO ORIGINAL');
        $bytes = $this->bytes($archivo);
        $documento = $this->subir($archivo, 'Acta', $this->carpeta('Origen'));
        $destino = $this->carpeta('Destino');

        $this->actingAs($this->editor)
            ->post(route('documentos.copiar', $documento), ['carpeta_id' => $destino->id])
            ->assertSessionHasNoErrors();

        $copia = Documento::where('carpeta_id', $destino->id)->sole();

        $this->assertNotSame($documento->versionActual->ruta, $copia->versionActual->ruta);
        $this->assertSame($bytes, $this->descargar($copia)->streamedContent());
        $this->assertSame($bytes, $this->descargar($documento)->streamedContent());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ca41_copiar_una_carpeta_copia_cada_archivo_con_su_contenido(): void
    {
        $origen = $this->carpeta('Actas');
        $destino = $this->carpeta('Archivo');
        $contenidos = [];

        foreach (['Enero' => $origen, 'Febrero' => $this->carpeta('Sub', $origen)] as $nombre => $carpeta) {
            $archivo = $this->archivoPdf("{$nombre}.pdf", "CONTENIDO DE {$nombre}");
            $contenidos[$nombre] = $this->bytes($archivo);
            $this->subir($archivo, $nombre, $carpeta);
        }

        $originales = Documento::pluck('id');

        $this->actingAs($this->editor)
            ->post(route('carpetas.copiar', $origen), ['carpeta_id' => $destino->id])
            ->assertSessionHasNoErrors();

        $copias = Documento::whereNotIn('id', $originales)->with('versionActual', 'carpeta')->get();

        $this->assertCount(2, $copias);
        $this->assertSame(['Actas', 'Sub'], $copias->pluck('carpeta.nombre')->sort()->values()->all());
        $this->assertCount(4, DocumentoVersion::pluck('ruta')->unique());
        $this->assertCount(4, Storage::disk('s3')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());

        foreach ($copias as $copia) {
            $this->assertSame($contenidos[$copia->nombre], $this->descargar($copia)->streamedContent());
        }
    }

    public function test_ca41_un_enlace_recibe_varios_archivos_y_quien_tiene_permiso_los_descarga(): void
    {
        [, $token] = $this->enlace($this->carpeta('Recibidos'));
        $archivos = [$this->archivoPdf('uno.pdf', 'ARCHIVO UNO'), $this->archivoJpg('dos.jpg')];
        $esperado = ['uno' => $this->bytes($archivos[0]), 'dos' => $this->bytes($archivos[1])];

        $this->post(route('envio.recibir', ['token' => $token]), $this->envio($archivos))
            ->assertRedirect(route('envio.confirmacion'));

        $documentos = Documento::withoutGlobalScopes()->with('versionActual')->get();
        $this->assertCount(2, $documentos);
        $this->assertCount(2, Storage::disk('s3')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Sin sesión no hay archivo, y desde otra dependencia tampoco.
        $this->get(route('documentos.descargar', $documentos[0]))->assertRedirect(route('login'));

        $ajeno = $this->usuarioCon(RolDependencia::Coordinacion);
        $this->assertNoDejaVer(
            $this->actingAs($ajeno)->get(route('documentos.descargar', $documentos[0])),
            'ARCHIVO UNO',
            'La descarga desde otra dependencia',
        );

        foreach ($documentos as $documento) {
            $this->assertSame($esperado[$documento->nombre], $this->descargar($documento)->streamedContent());
            $this->assertDatabaseHas('auditorias', [
                'accion' => AccionAuditoria::DocumentoDescargado->value,
                'user_id' => $this->editor->id,
                'auditable_id' => $documento->id,
            ]);
        }
    }

    public function test_ca41_por_tandas_llegan_todos_y_reintentar_no_duplica(): void
    {
        [, $token] = $this->enlace($this->carpeta('Recibidos'), ['max_usos' => 1]);
        $lote = (string) Str::uuid();
        $esperado = [];

        foreach ([1, 2, 3] as $i) {
            $esperado["parte-{$i}"] = $this->bytes($this->archivoPdf("parte-{$i}.pdf", "TANDA {$i}"));
        }

        $tanda = fn (int $parte, array $numeros) => $this->postJson(
            route('envio.recibir', ['token' => $token]),
            $this->envio(array_map(fn ($i) => $this->archivoPdf("parte-{$i}.pdf", "TANDA {$i}"), $numeros)) + [
                'lote' => $lote,
                'lote_parte' => $parte,
                'lote_partes' => 2,
                'lote_archivos' => 3,
            ],
        );

        $tanda(1, [1, 2])->assertOk()->assertExactJson(['recibidos' => 2]);
        // Se cortó la red justo al responder: el navegador la manda otra vez.
        $tanda(1, [1, 2])->assertOk()->assertExactJson(['recibidos' => 0]);
        $tanda(2, [3])->assertOk()->assertJson(['recibidos' => 1, 'redirect' => route('envio.confirmacion')]);

        $this->assertSame(3, Recepcion::withoutGlobalScopes()->count());
        $this->assertSame(3, Documento::withoutGlobalScopes()->count());
        $this->assertCount(3, Storage::disk('s3')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());

        foreach (Documento::withoutGlobalScopes()->with('versionActual')->get() as $documento) {
            $this->assertSame($esperado[$documento->nombre], $this->descargar($documento)->streamedContent());
        }
    }

    public function test_ca41_permisos_y_auditoria_son_los_mismos_que_con_el_disco_local(): void
    {
        $recorrido = function (string $disco): array {
            config(['repositorio.disco' => $disco]);
            $desde = (int) Auditoria::max('id');
            $carpeta = $this->carpeta("Actas {$disco}");

            $documento = $this->subir($this->archivoPdf('acta.pdf', 'UNO'), "Acta {$disco}", $carpeta);
            $this->subirVersion($documento, $this->archivoPdf('acta-v2.pdf', 'DOS'));
            $this->descargar($documento);
            $this->actingAs($this->editor)->get(route('documentos.previsualizar', $documento))->assertOk();
            $this->actingAs($this->editor)
                ->post(route('documentos.copiar', $documento), ['carpeta_id' => $this->carpeta("Destino {$disco}")->id])
                ->assertSessionHasNoErrors();
            $this->actingAs($this->editor)->get(route('carpetas.descargar', $carpeta))->assertOk();

            $lector = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia);
            $ajeno = $this->usuarioCon(RolDependencia::Coordinacion);
            $subirComoLector = $this->actingAs($lector)->post(
                route('documentos.versiones.store', $documento),
                ['archivo' => $this->archivoPdf('no.pdf', 'NO')],
            )->getStatusCode();
            $verDeOtra = $this->actingAs($ajeno)->get(route('documentos.descargar', $documento))->getStatusCode();

            $this->assertSame(403, $subirComoLector);
            $this->assertContains($verDeOtra, [403, 404]);

            return [
                'permisos' => [$subirComoLector, $verDeOtra],
                'auditoria' => Auditoria::where('id', '>', $desde)->orderBy('id')->pluck('accion')->all(),
            ];
        };

        $conLocal = $recorrido('local');
        $conS3 = $recorrido('s3');

        $this->assertContains(AccionAuditoria::DocumentoDescargado->value, $conS3['auditoria']);
        $this->assertContains(AccionAuditoria::CarpetaDescargada->value, $conS3['auditoria']);
        $this->assertSame($conLocal, $conS3);
    }

    private function carpeta(string $nombre, ?Carpeta $padre = null): Carpeta
    {
        return Carpeta::factory()->create([
            'dependencia_id' => $this->dependencia->id,
            'carpeta_id' => $padre?->id,
            'nombre' => $nombre,
        ]);
    }

    private function bytes(UploadedFile $archivo): string
    {
        return file_get_contents($archivo->getRealPath());
    }

    private function subir(UploadedFile $archivo, string $nombre, ?Carpeta $carpeta = null): Documento
    {
        $this->actingAs($this->editor)
            ->post(route('documentos.store'), [
                'nombre' => $nombre,
                'carpeta_id' => $carpeta?->id,
                'archivo' => $archivo,
            ])
            ->assertSessionHasNoErrors();

        return Documento::latest('id')->firstOrFail();
    }

    private function subirVersion(Documento $documento, UploadedFile $archivo): void
    {
        $this->actingAs($this->editor)
            ->post(route('documentos.versiones.store', $documento), ['archivo' => $archivo])
            ->assertSessionHasNoErrors();
    }

    private function descargar(Documento $documento): TestResponse
    {
        return $this->actingAs($this->editor)->get(route('documentos.descargar', $documento))->assertOk();
    }

    /** @return array{0: EnlaceCarga, 1: string} */
    private function enlace(Carpeta $carpeta, array $atributos = []): array
    {
        $token = EnlaceCarga::generarToken();
        $enlace = EnlaceCarga::factory()->conToken($token)->hacia($carpeta)
            ->creadoPor($this->coordinador)->create($atributos);

        return [$enlace, $token];
    }

    /**
     * @param  list<UploadedFile>  $archivos
     * @return array<string, mixed>
     */
    private function envio(array $archivos): array
    {
        return [
            'remitente_nombre' => 'Persona de prueba',
            'remitente_email' => 'prueba@ejemplo.co',
            'remitente_entidad' => 'Entidad de prueba',
            'nodo' => 1,
            'archivo' => $archivos,
        ];
    }
}
