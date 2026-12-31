<?php

namespace Tests\Feature\ArchivosS3;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CasoCctv;
use App\Models\Cierre;
use App\Models\Colaborador;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\Nodo;
use App\Models\Sede;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\AlmacenamientoDocumentos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * DOC-39, CA-44 (PA-31): la descarga se audita solo si el archivo se pudo abrir y entregar. Son los
 * seis lugares del plan de la entrega 3, §4.2, con disco `local` y con `s3`.
 */
class AuditoriaDeEntregaTest extends TestCase
{
    use DiscoComoS3;
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private User $coordinador;

    public static function discos(): array
    {
        return ['local' => ['local'], 's3' => ['s3']];
    }

    #[DataProvider('discos')]
    public function test_ca44_una_entrega_buena_queda_auditada_una_vez(string $disco): void
    {
        foreach ($this->lugares($disco) as $lugar => [$usuario, $url, $accion]) {
            $antes = $this->auditadas($accion);

            $respuesta = $this->actingAs($usuario)->get($url)->assertOk();
            if ($respuesta->baseResponse instanceof StreamedResponse) {
                $this->assertNotSame('', $respuesta->streamedContent(), $lugar);
            }

            $this->assertSame($antes + 1, $this->auditadas($accion), $lugar);
        }
    }

    #[DataProvider('discos')]
    public function test_ca44_lo_que_no_se_puede_abrir_no_queda_auditado(string $disco): void
    {
        $lugares = $this->lugares($disco);

        if ($disco === 's3') {
            $this->fallaAlLeerEnS3();
        } else {
            // El disco dice que está, pero la lectura no entrega nada.
            $roto = Mockery::mock(Storage::disk('local'));
            $roto->shouldReceive('readStream')->andReturn(null);
            $roto->shouldReceive('get')->andReturn(null);
            Storage::set('local', $roto);
        }

        $this->assertNingunaAuditada($lugares, 503);

        // Tampoco si el disco no contesta si el archivo está.
        if ($disco === 's3') {
            $this->fallaAlLeerEnS3(null);
            $this->fallaAlPreguntarEnS3();
            $this->assertNingunaAuditada($lugares, 503);
        }
    }

    #[DataProvider('discos')]
    public function test_ca44_un_archivo_que_no_esta_da_404_sin_auditoria(string $disco): void
    {
        $lugares = $this->lugares($disco);
        Storage::disk($disco)->delete(Storage::disk($disco)->allFiles());

        $this->assertNingunaAuditada($lugares, 404);
    }

    private function assertNingunaAuditada(array $lugares, int $estado): void
    {
        foreach ($lugares as $lugar => [$usuario, $url, $accion]) {
            $antes = $this->auditadas($accion);

            $this->assertSame($estado, $this->actingAs($usuario)->get($url)->getStatusCode(), $lugar);
            $this->assertSame($antes, $this->auditadas($accion), $lugar);
        }
    }

    private function auditadas(AccionAuditoria $accion): int
    {
        return Auditoria::withoutGlobalScopes()->where('accion', $accion->value)->count();
    }

    /** Los seis lugares, con sus archivos ya en el disco pedido: [usuario, dirección, acción]. */
    private function lugares(string $disco): array
    {
        if ($disco === 's3') {
            $this->usarDiscoComoS3();
        } else {
            Storage::fake('local');
            config(['repositorio.disco' => 'local']);
        }

        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle',
        ]);
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);
        $persona = Colaborador::factory()->en($this->calle, Nodo::factory()->conZona()->create(['componente_id' => $this->calle->id]))->create();

        $version = $this->version(UploadedFile::fake()->createWithContent('acta.pdf', '%PDF-1.4 acta'));
        $documento = $version->documento;

        $derivacion = Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $this->calle->id,
            'colaborador_id' => $persona->id, 'cedula' => $persona->documento, 'nombre' => $persona->nombre,
            'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00', 'entidad' => 'ICBF',
            'descripcion' => 'Traslado', 'ubicacion' => 'Castilla', 'estado' => Derivacion::SOLUCIONADA,
            'evidencia1_documento_id' => $this->version(UploadedFile::fake()->image('foto.jpg'))->documento_id,
        ]);
        $caso = CasoCctv::factory()->de($this->calle)->atendido()->create([
            'soporte_documento_id' => $this->version(UploadedFile::fake()->image('soporte.jpg'))->documento_id,
        ]);
        $cierre = Cierre::factory()->en(Sede::factory()->en($this->calle)->create())->create();

        $basica = Componente::factory()->create([
            'dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc'],
        ]);
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $basica);
        $this->actingAs($editor)->post(route('usuarios-hc.store'), [
            'tipo_documento' => 'CC', 'numero_documento' => '5005', 'primer_nombre' => 'Luz', 'primer_apellido' => 'Pérez',
            'foto' => UploadedFile::fake()->image('cara.jpg'),
        ])->assertSessionHasNoErrors();
        $ficha = UsuarioHc::withoutGlobalScopes()->where('numero_documento', '5005')->sole();

        return [
            'descargar' => [$this->coordinador, route('documentos.descargar', $documento), AccionAuditoria::DocumentoDescargado],
            'descargar versión' => [$this->coordinador, route('documentos.versiones.descargar', [$documento, $version]), AccionAuditoria::DocumentoDescargado],
            'archivo de la ficha CCTV' => [$this->coordinador, route('admin.turnos.cctv.archivo', [$caso, 'soporte']), AccionAuditoria::CasoCctvArchivoAbierto],
            'foto de derivación' => [$this->coordinador, route('admin.turnos.derivaciones.foto', [$derivacion, 1]), AccionAuditoria::DerivacionFotoAbierta],
            'cierre' => [$this->coordinador, route('ingresos-egresos.cierres.descargar', $cierre->id), AccionAuditoria::CierreDescargado],
            'foto de Usuarios HC' => [$editor, route('usuarios-hc.foto', $ficha), AccionAuditoria::UsuarioHcFotoVista],
        ];
    }

    private function version(UploadedFile $archivo): DocumentoVersion
    {
        $documento = Documento::factory()->create(['dependencia_id' => $this->dependencia->id]);

        return app(AlmacenamientoDocumentos::class)->guardarVersion($documento, $archivo);
    }
}
