<?php

namespace Tests\Feature\ArchivosS3;

use Aws\CommandInterface;
use Aws\Result;
use GuzzleHttp\Promise\Create;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * El paquete y la configuración del disco `s3`. El cliente de AWS es el real con
 * el `handler` simulado: no hay red.
 */
class ConfiguracionTest extends TestCase
{
    /** @var list<CommandInterface> órdenes que habrían salido hacia AWS */
    private array $ordenes = [];

    public function test_ca41_el_disco_s3_se_construye_con_el_paquete(): void
    {
        $disco = $this->discoS3Simulado();

        $this->assertInstanceOf(AwsS3V3Adapter::class, $disco);
        $this->assertSame('documentos/1/5/v1.pdf', $disco->path('documentos/1/5/v1.pdf'));

        $config = config('filesystems.disks.s3');
        $this->assertSame('s3', $config['driver']);
        $this->assertFalse($config['retain_visibility']);
        $this->assertTrue($config['report']);
        $this->assertSame(['connect_timeout' => 5], $config['http']);
        $this->assertArrayNotHasKey('options', $config);
    }

    public function test_ca41_copiar_no_pide_la_acl_del_original(): void
    {
        $this->assertTrue($this->discoS3Simulado()->copy('documentos/1/1/a.pdf', 'documentos/1/2/b.pdf'));

        $this->assertSame(['HeadObject', 'CopyObject'], $this->nombres());
        $this->assertSame('private', $this->ordenes[1]['ACL']);

        // Control: sin el ajuste sí la pediría.
        $this->ordenes = [];
        $this->discoS3Simulado(['retain_visibility' => true])->copy('documentos/1/1/a.pdf', 'documentos/1/2/b.pdf');

        $this->assertContains('GetObjectAcl', $this->nombres());
    }

    public function test_ca41_el_disco_por_defecto_es_local(): void
    {
        $this->assertSame('local', config('repositorio.disco'));
        $this->assertStringContainsString("env('REPOSITORIO_DISCO', 'local')", File::get(config_path('repositorio.php')));
        $this->assertMatchesRegularExpression('/^REPOSITORIO_DISCO=local\r?$/m', File::get(base_path('.env.example')));
    }

    public function test_ca43_no_hay_llaves_de_acceso_en_el_codigo(): void
    {
        $config = File::get(config_path('filesystems.php'));
        $this->assertStringContainsString("'key' => env('AWS_ACCESS_KEY_ID'),", $config);
        $this->assertStringContainsString("'secret' => env('AWS_SECRET_ACCESS_KEY'),", $config);

        $archivos = [base_path('.env.example'), base_path('bootstrap/app.php')];
        foreach (['app', 'bin', 'config', 'database', 'docs', 'resources', 'routes'] as $carpeta) {
            foreach (File::allFiles(base_path($carpeta), true) as $archivo) {
                $archivos[] = $archivo->getPathname();
            }
        }

        foreach ($archivos as $archivo) {
            // Un nombre de variable con un valor, o una llave de AWS escrita tal cual.
            $this->assertDoesNotMatchRegularExpression(
                '/AWS_(ACCESS_KEY_ID|SECRET_ACCESS_KEY|SESSION_TOKEN)[ \t]*[=:][ \t]*["\']?[^\s"\']|\b(AKIA|ASIA)[0-9A-Z]{16}\b/',
                File::get($archivo),
                $archivo,
            );
        }
    }

    /** El disco `s3` de la configuración, con un cliente que anota las órdenes y no sale a la red. */
    private function discoS3Simulado(array $ajustes = []): AwsS3V3Adapter
    {
        return Storage::build($ajustes + [
            'bucket' => 'pruebas',
            'region' => 'us-east-2',
            'key' => null,
            'secret' => null,
            'credentials' => false,
            'handler' => function (CommandInterface $orden) {
                $this->ordenes[] = $orden;

                return Create::promiseFor(new Result(['ContentLength' => 1, 'Grants' => []]));
            },
        ] + config('filesystems.disks.s3'));
    }

    /** @return list<string> */
    private function nombres(): array
    {
        return array_map(fn (CommandInterface $o) => $o->getName(), $this->ordenes);
    }
}
