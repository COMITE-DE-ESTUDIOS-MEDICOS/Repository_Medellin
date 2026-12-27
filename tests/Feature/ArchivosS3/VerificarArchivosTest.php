<?php

namespace Tests\Feature\ArchivosS3;

use App\Models\Cierre;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\FotoUsuarioHc;
use App\Models\Recepcion;
use App\Models\UsuarioHc;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** `archivos:verificar`: la base contra lo que hay en el disco `s3`. */
class VerificarArchivosTest extends TestCase
{
    use DiscoComoS3;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usarDiscoComoS3();
    }

    public function test_ca47_con_todo_en_el_bucket_termina_bien_y_no_cambia_nada(): void
    {
        $version = DocumentoVersion::factory()->conArchivoEnDisco()->create();
        // La recepción apunta al mismo archivo que la versión: cuenta una vez.
        Recepcion::factory()->create(['ruta' => $version->ruta, 'tamano' => $version->tamano]);
        $cierre = Cierre::factory()->create();
        $foto = $this->foto('usuarios-hc/1/1/foto.jpg', 'foto');
        Storage::disk('s3')->put($foto->ruta, 'foto');
        $antes = Storage::disk('s3')->allFiles();

        [$codigo, $salida] = $this->verificar();

        $this->assertSame(0, $codigo, $salida);
        $this->assertStringContainsString('Archivos revisados: 3. Faltan: 0. Con otro tamaño: 0.', $salida);
        $this->assertSame($antes, Storage::disk('s3')->allFiles());
        $this->assertTrue(Storage::disk('s3')->exists($cierre->ruta));
    }

    public function test_ca47_informa_el_archivo_que_falta_en_cada_tabla(): void
    {
        $version = DocumentoVersion::factory()->create();
        $recepcion = Recepcion::factory()->create();
        $cierre = Cierre::factory()->create();
        Storage::disk('s3')->delete($cierre->ruta);
        $foto = $this->foto('usuarios-hc/1/1/foto.jpg', 'foto');

        [$codigo, $salida] = $this->verificar();

        $this->assertSame(1, $codigo);
        foreach ([$version->ruta, $recepcion->ruta, $cierre->ruta, $foto->ruta] as $ruta) {
            $this->assertStringContainsString("Falta: {$ruta}", $salida);
        }
        $this->assertStringContainsString('Faltan: 4. Con otro tamaño: 0.', $salida);
    }

    public function test_ca47_informa_el_archivo_con_otro_tamano(): void
    {
        $version = DocumentoVersion::factory()->conArchivoEnDisco('completo')->create();
        Storage::disk('s3')->put($version->ruta, 'corto');

        [$codigo, $salida] = $this->verificar();

        $this->assertSame(1, $codigo);
        $this->assertStringContainsString("Otro tamaño: {$version->ruta} (la base dice 8 bytes; en S3 hay 5)", $salida);
        $this->assertStringContainsString('Faltan: 0. Con otro tamaño: 1.', $salida);
    }

    public function test_ca47_incluye_los_documentos_inactivos(): void
    {
        $version = DocumentoVersion::factory()
            ->for(Documento::factory()->inactivo(), 'documento')
            ->create();

        [$codigo, $salida] = $this->verificar();

        $this->assertSame(1, $codigo);
        $this->assertStringContainsString("Falta: {$version->ruta}", $salida);
    }

    public function test_ca47_mira_el_bucket_aunque_la_aplicacion_siga_en_disco_local(): void
    {
        Storage::fake('local');
        config(['repositorio.disco' => 'local']);
        $version = DocumentoVersion::factory()->conArchivoEnDisco()->create();

        [$codigo, $salida] = $this->verificar();

        $this->assertSame(1, $codigo);
        $this->assertStringContainsString("Falta: {$version->ruta}", $salida);
    }

    public function test_ca47_recorre_todas_las_paginas_del_listado_y_compara_el_tamano_de_cada_objeto(): void
    {
        [$a, $b, $c] = $this->tresVersiones();
        $this->s3QueResponde([
            $this->pagina($a->ruta, 10, 'pagina-2'),
            $this->pagina($b->ruta, 20, 'pagina-3'),
            $this->pagina($c->ruta, 7),
        ]);

        [$codigo, $salida] = $this->verificar();

        $this->assertSame(1, $codigo, $salida);
        $this->assertStringContainsString("Otro tamaño: {$c->ruta} (la base dice 30 bytes; en S3 hay 7)", $salida);
        $this->assertStringContainsString('Archivos revisados: 3. Faltan: 0. Con otro tamaño: 1.', $salida);
        $this->assertSame([
            ['ListObjectsV2', 'documentos/', null],
            ['ListObjectsV2', 'documentos/', 'pagina-2'],
            ['ListObjectsV2', 'documentos/', 'pagina-3'],
        ], $this->pedidos);
    }

    public function test_ca47_si_no_se_puede_listar_la_primera_pagina_sale_con_error_y_dice_donde_ver_el_motivo(): void
    {
        $this->tresVersiones();
        $this->s3QueResponde([$this->negado()]);

        $this->assertListadoFallido();
        $this->assertCount(1, $this->pedidos);
    }

    public function test_ca47_si_falla_una_pagina_intermedia_no_da_resultado_y_sale_con_error(): void
    {
        [$a, , $c] = $this->tresVersiones();
        $this->s3QueResponde([
            $this->pagina($a->ruta, 10, 'pagina-2'),
            $this->negado(),
            $this->pagina($c->ruta, 30),
        ]);

        $this->assertListadoFallido();
        $this->assertCount(2, $this->pedidos);
    }

    public function test_ca47_informa_la_fila_sin_ruta_y_nunca_lista_el_bucket_entero(): void
    {
        [$a, $b, $c] = $this->tresVersiones();
        // La columna no admite nulos: el caso posible es la ruta vacía (o que empiece en «/»).
        DB::table('documento_versiones')->where('id', $a->id)->update(['ruta' => '']);
        DB::table('documento_versiones')->where('id', $b->id)->update(['ruta' => '/suelto.pdf']);
        $this->s3QueResponde([$this->pagina($c->ruta, 30)]);

        [$codigo, $salida] = $this->verificar();

        $this->assertSame(1, $codigo, $salida);
        $this->assertStringContainsString("Sin ruta válida: tabla documento_versiones, id {$a->id}", $salida);
        $this->assertStringContainsString("Sin ruta válida: tabla documento_versiones, id {$b->id}", $salida);
        $this->assertStringContainsString('Archivos revisados: 1. Faltan: 0. Con otro tamaño: 0. Filas sin ruta válida: 2.', $salida);
        $this->assertStringNotContainsString('suelto.pdf', $salida);
        $this->assertSame([['ListObjectsV2', 'documentos/', null]], $this->pedidos);
    }

    /** @var list<array{string, ?string, ?string}> Lo que se le pidió a S3. */
    private array $pedidos = [];

    /** @return list<DocumentoVersion> de 10, 20 y 30 bytes según la base. */
    private function tresVersiones(): array
    {
        return array_map(fn (int $tamano) => DocumentoVersion::factory()->create(['tamano' => $tamano]), [10, 20, 30]);
    }

    /** El disco `s3` de verdad, con su cliente, y respuestas en orden: no hay red. */
    private function s3QueResponde(array $respuestas): void
    {
        $simulado = new MockHandler;
        foreach ($respuestas as $respuesta) {
            $simulado->append(function (CommandInterface $orden) use ($respuesta) {
                $this->pedidos[] = [$orden->getName(), $orden['Prefix'], $orden['ContinuationToken']];

                return $respuesta instanceof Result ? $respuesta : $respuesta($orden);
            });
        }

        config(['filesystems.disks.s3' => array_merge(config('filesystems.disks.s3'), [
            'key' => 'LLAVE-INVENTADA', 'secret' => 'SECRETO-INVENTADO',
            'region' => 'us-east-2', 'bucket' => 'bucket-inventado', 'handler' => $simulado,
        ])]);
        Storage::forgetDisk('s3');
    }

    private function pagina(string $ruta, int $tamano, ?string $siguiente = null): Result
    {
        return new Result([
            'Contents' => [['Key' => $ruta, 'Size' => $tamano]],
            'IsTruncated' => $siguiente !== null,
        ] + ($siguiente === null ? [] : ['NextContinuationToken' => $siguiente]));
    }

    private function negado(): \Closure
    {
        return fn (CommandInterface $orden) => new S3Exception(
            'AccessDenied en https://bucket-inventado.s3.us-east-2.amazonaws.com',
            $orden,
            ['code' => 'AccessDenied'],
        );
    }

    private function assertListadoFallido(): void
    {
        $registro = tempnam(sys_get_temp_dir(), 'arc-log-');
        $this->beforeApplicationDestroyed(fn () => @unlink($registro));
        config(['logging.default' => 'single', 'logging.channels.single.path' => $registro]);
        Log::forgetChannel('single');

        [$codigo, $salida] = $this->verificar();

        $this->assertSame(1, $codigo, $salida);
        $this->assertStringContainsString('No se pudo revisar la carpeta «documentos» en S3. La verificación no se completó.', $salida);
        $this->assertStringContainsString('El detalle del motivo quedó en storage/logs.', $salida);
        foreach (['Archivos revisados', 'Falta:', 'bucket-inventado', 'amazonaws', 'LLAVE-INVENTADA', 'SECRETO-INVENTADO'] as $ausente) {
            $this->assertStringNotContainsString($ausente, $salida);
        }
        $this->assertStringContainsString('AccessDenied', file_get_contents($registro));
        $this->assertStringNotContainsString('SECRETO-INVENTADO', file_get_contents($registro));
    }

    private function foto(string $ruta, string $contenido): FotoUsuarioHc
    {
        return FotoUsuarioHc::create([
            'usuario_hc_id' => UsuarioHc::factory()->create()->id,
            'ruta' => $ruta,
            'tamano' => strlen($contenido),
        ]);
    }

    /** @return array{int, string} */
    private function verificar(): array
    {
        return [Artisan::call('archivos:verificar'), Artisan::output()];
    }
}
