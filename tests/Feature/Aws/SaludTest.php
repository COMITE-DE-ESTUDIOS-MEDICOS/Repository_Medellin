<?php

namespace Tests\Feature\Aws;

use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToCheckDirectoryExistence;
use League\Flysystem\UnableToCheckFileExistence;
use PDO;
use Tests\Feature\ArchivosS3\DiscoComoS3;
use Tests\TestCase;

/** DOC-39, AWS-01 (CA-48): `/health` avisa si no llega a la base o al bucket. */
class SaludTest extends TestCase
{
    use DiscoComoS3;

    public function test_ca48_con_base_y_disco_responde_ok(): void
    {
        Storage::fake('local');

        $this->get('/health')->assertOk()->assertContent('ok');

        $this->usarDiscoComoS3();
        $this->get('/health')->assertOk()->assertContent('ok');
    }

    public function test_ca48_sin_base_responde_503_sin_detalle_y_up_sigue_bien(): void
    {
        config(['app.debug' => true]);
        $this->dejarSinBase();
        Exceptions::fake();

        $this->get('/health')->assertStatus(503)->assertContent('error');
        $this->get('/up')->assertOk();

        Exceptions::assertReported(fn (QueryException $e) => str_contains($e->getMessage(), 'no-existe.sqlite'));
    }

    public function test_ca48_sin_permiso_sobre_el_bucket_responde_503_sin_detalle(): void
    {
        config(['app.debug' => true]);
        $this->usarDiscoComoS3();
        $this->fallaAlPreguntarEnS3();
        Exceptions::fake();

        $this->get('/health')->assertStatus(503)->assertContent('error');
        $this->get('/up')->assertOk();

        Exceptions::assertReported(UnableToCheckFileExistence::class);
    }

    public function test_ca48_un_bucket_que_falta_responde_503(): void
    {
        // Como S3: preguntar por el objeto da 404 (igual que si solo faltara el archivo) y listar falla.
        $this->usarBucketSimulado(fn (CommandInterface $orden) => $this->errorDeS3($orden, 'NoSuchBucket'));
        Exceptions::fake();

        $this->get('/health')->assertStatus(503)->assertContent('error');

        Exceptions::assertReported(UnableToCheckDirectoryExistence::class);
    }

    public function test_ca48_un_bucket_que_esta_y_no_tiene_el_archivo_responde_ok(): void
    {
        $this->usarBucketSimulado(fn () => new Result([]));

        $this->get('/health')->assertOk();
    }

    public function test_ca48_responde_en_mantenimiento(): void
    {
        Storage::fake('local');
        // En memoria: el controlador de archivos dejaría `storage/framework/down` en este equipo.
        config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        $this->app->maintenanceMode()->activate(['status' => 503]);

        $this->get('/ingresar')->assertStatus(503);
        $this->get('/health')->assertOk()->assertContent('ok');
        $this->get('/up')->assertOk();
    }

    public function test_ca48_no_pide_sesion_ni_consulta_mas_que_select_1(): void
    {
        Storage::fake('local');
        config(['session.driver' => 'database']);
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas) {
            $consultas[] = $consulta->sql;
        });

        $respuesta = $this->get('/health')->assertOk();

        $this->assertSame(['select 1'], $consultas);
        $this->assertSame([], $respuesta->headers->getCookies());
    }

    public function test_ca48_con_sesion_en_la_base_y_sin_base_da_503_y_no_500(): void
    {
        config(['session.driver' => 'database']);
        $this->dejarSinBase();
        Exceptions::fake();

        $this->get('/health')->assertStatus(503)->assertContent('error');
    }

    public function test_ca48_la_conexion_a_postgresql_espera_maximo_5_segundos(): void
    {
        $this->assertSame(5, config('database.connections.pgsql.options')[PDO::ATTR_TIMEOUT]);
    }

    /** Una base a la que no se llega, con cualquier motor de las pruebas. */
    private function dejarSinBase(): void
    {
        config([
            'database.connections.sin_base' => ['driver' => 'sqlite', 'database' => storage_path('no-existe.sqlite')],
            'database.default' => 'sin_base',
        ]);
    }

    /**
     * El disco S3 de verdad (el mismo adaptador de producción) con las respuestas de AWS simuladas,
     * sin red. HeadObject responde siempre 404; `$alListar` dice qué pasa al listar.
     */
    private function usarBucketSimulado(callable $alListar): void
    {
        $simulado = new MockHandler;
        $responder = fn (CommandInterface $orden) => $orden->getName() === 'HeadObject'
            ? $this->errorDeS3($orden, 'NotFound')
            : $alListar($orden);
        $simulado->append($responder, $responder);

        config([
            'repositorio.disco' => 's3',
            'filesystems.disks.s3.region' => 'us-east-1',
            'filesystems.disks.s3.bucket' => 'bucket-de-prueba',
            'filesystems.disks.s3.key' => 'de-mentira',
            'filesystems.disks.s3.secret' => 'de-mentira',
            'filesystems.disks.s3.handler' => $simulado,
        ]);
        Storage::forgetDisk('s3');
    }

    private function errorDeS3(CommandInterface $orden, string $codigo): S3Exception
    {
        return new S3Exception($codigo, $orden, ['code' => $codigo, 'response' => new Response(404)]);
    }
}
