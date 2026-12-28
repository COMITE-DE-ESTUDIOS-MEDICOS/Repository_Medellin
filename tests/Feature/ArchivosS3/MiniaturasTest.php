<?php

namespace Tests\Feature\ArchivosS3;

use App\Models\DocumentoVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/**
 * DOC-39, CA-46: generar miniaturas lista una vez las que hay, no baja nada de las ya hechas
 * y una foto que falla no detiene las demás.
 */
class MiniaturasTest extends TestCase
{
    use DiscoComoS3;
    use RefreshDatabase;

    /** @var list<string> Lo que se le pidió al disco, como «método ruta». */
    private array $pedidos = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->usarDiscoComoS3();
    }

    public function test_ca46_no_baja_nada_de_las_que_ya_tienen_miniatura(): void
    {
        [$hecha, $otraHecha, $nueva] = [$this->foto(), $this->foto(), $this->foto()];
        Storage::disk('s3')->put("miniaturas/{$hecha->id}.jpg", 'ya estaba');
        Storage::disk('s3')->put("miniaturas/{$otraHecha->id}.jpg", 'ya estaba');
        $this->anotarPedidos();

        $this->artisan('miniaturas:generar')->expectsOutput('Fotos con miniatura: 3')->assertSuccessful();

        $this->assertSame(["get {$nueva->ruta}"], $this->pedidos('get', 'readStream'));
        $this->assertSame(["put miniaturas/{$nueva->id}.jpg"], $this->pedidos('put'));
        $this->assertSame('ya estaba', Storage::disk('s3')->get("miniaturas/{$hecha->id}.jpg"));
    }

    public function test_ca46_lista_una_sola_vez_y_no_pregunta_miniatura_por_miniatura(): void
    {
        [$primera, $segunda] = [$this->foto(), $this->foto()];
        $this->anotarPedidos();

        $this->artisan('miniaturas:generar')->expectsOutput('Fotos con miniatura: 2')->assertSuccessful();

        $this->assertSame(['files miniaturas'], $this->pedidos('files'));
        $this->assertSame(["exists {$primera->ruta}", "exists {$segunda->ruta}"], $this->pedidos('exists'));
    }

    public function test_ca46_una_foto_que_falla_no_detiene_las_demas(): void
    {
        Exceptions::fake();
        $ilegible = $this->foto();
        $sinArchivo = $this->foto();
        Storage::disk('s3')->delete($sinArchivo->ruta);
        $danada = DocumentoVersion::factory()->tipo('image/jpeg', 'jpg')->conArchivoEnDisco('no es una foto')->create();
        $buena = $this->foto();
        $this->fallaAlLeerEnS3($ilegible->ruta);

        $this->artisan('miniaturas:generar')->expectsOutput('Fotos con miniatura: 1')->assertSuccessful();

        $this->assertSame(["miniaturas/{$buena->id}.jpg"], Storage::disk('s3')->allFiles('miniaturas'));
        Exceptions::assertReportedCount(1);
    }

    public function test_ca46_una_segunda_pasada_no_hace_nada_nuevo(): void
    {
        $this->foto();
        $this->foto();
        $this->artisan('miniaturas:generar')->assertSuccessful();
        $this->anotarPedidos();

        $this->artisan('miniaturas:generar')->expectsOutput('Fotos con miniatura: 2')->assertSuccessful();

        $this->assertSame(['files miniaturas'], $this->pedidos);
    }

    public function test_ca46_con_el_disco_local_tambien_salta_las_hechas(): void
    {
        config(['repositorio.disco' => 'local']);
        Storage::fake('local');
        $hecha = $this->foto();
        $nueva = $this->foto();
        Storage::disk('local')->put("miniaturas/{$hecha->id}.jpg", 'ya estaba');

        $this->artisan('miniaturas:generar')->expectsOutput('Fotos con miniatura: 2')->assertSuccessful();

        $this->assertSame('ya estaba', Storage::disk('local')->get("miniaturas/{$hecha->id}.jpg"));
        Storage::disk('local')->assertExists("miniaturas/{$nueva->id}.jpg");
    }

    private function foto(): DocumentoVersion
    {
        return DocumentoVersion::factory()->tipo('image/jpeg', 'jpg')
            ->conArchivoEnDisco(UploadedFile::fake()->image('foto.jpg', 400, 300)->getContent())->create();
    }

    /** Desde aquí, lo que se le pida al disco queda anotado y sigue su curso. */
    private function anotarPedidos(): void
    {
        $real = Storage::disk('s3');
        $disco = Mockery::mock($real);

        foreach (['get', 'readStream', 'exists', 'put', 'files', 'size'] as $metodo) {
            $disco->shouldReceive($metodo)->andReturnUsing(function (...$argumentos) use ($real, $metodo) {
                // size solo acompaña a una lectura: no se anota.
                if ($metodo !== 'size') {
                    $this->pedidos[] = "{$metodo} {$argumentos[0]}";
                }

                return $real->{$metodo}(...$argumentos);
            });
        }

        Storage::set('s3', $disco);
    }

    /** @return list<string> */
    private function pedidos(string ...$metodos): array
    {
        return array_values(array_filter(
            $this->pedidos,
            fn (string $pedido) => in_array(strstr($pedido, ' ', true), $metodos, true),
        ));
    }
}
