<?php

namespace Tests\Feature\ArchivosS3;

use App\Models\Cierre;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\FotoUsuarioHc;
use App\Models\Recepcion;
use App\Models\UsuarioHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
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
