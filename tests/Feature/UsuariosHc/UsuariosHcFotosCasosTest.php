<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\FotoUsuarioHc;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\UsuarioHc;
use App\Services\Auditor;
use Database\Seeders\AccesoPorComponenteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * DOC-26 (UHC-09): casos del QA de las fotos (memoria, formatos, archivos huérfanos, permisos).
 * Las imágenes grandes se generan en streaming para que el generador no gaste la memoria que se mide.
 */
class UsuariosHcFotosCasosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $basica;

    private Componente $estabilizacion;

    private Componente $calle;

    private \App\Models\User $editor;

    private UsuarioHc $ficha;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        $this->dependencia = Dependencia::factory()->create();
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc']]);
        $this->estabilizacion = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Estabilización', 'slug' => 'estabilizacion', 'modulos' => ['usuarios_hc']]);
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle', 'modulos' => AccesoPorComponenteSeeder::MODULOS_CALLE]);
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create(['numero_documento' => '1001', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez']);
    }

    private function disco()
    {
        return Storage::disk(config('repositorio.disco'));
    }

    /** PNG de color plano en streaming: la memoria del generador es de unos KB, no del tamaño de la imagen. */
    private function pngPlano(int $ancho, int $alto, bool $alfa = false): string
    {
        $tipo = $alfa ? 6 : 2;
        $bpp = $alfa ? 4 : 3;
        $ihdr = pack('N', $ancho).pack('N', $alto)."\x08".chr($tipo)."\x00\x00\x00";
        $fila = "\x00".str_repeat("\x00", $ancho * $bpp);
        $z = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
        $idat = '';
        for ($y = 0; $y < $alto; $y++) {
            $idat .= deflate_add($z, $fila, $y === $alto - 1 ? ZLIB_FINISH : ZLIB_NO_FLUSH);
        }
        $chunk = fn (string $tipoChunk, string $datos) => pack('N', strlen($datos)).$tipoChunk.$datos.pack('N', crc32($tipoChunk.$datos));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', $ihdr).$chunk('IDAT', $idat).$chunk('IEND', '');
    }

    private function crear(array $cambios = [])
    {
        return $this->actingAs($this->editor)->post(route('usuarios-hc.store'), $cambios + [
            'tipo_documento' => 'CC', 'numero_documento' => '5005', 'primer_nombre' => 'Luz', 'primer_apellido' => 'Pérez',
        ]);
    }

    private function corregir(array $cambios = [], ?UsuarioHc $ficha = null, ?\App\Models\User $usuario = null)
    {
        $ficha = ($ficha ?? $this->ficha)->fresh();

        return $this->actingAs($usuario ?? $this->editor)->put(route('usuarios-hc.update', $ficha), $cambios + [
            'tipo_documento' => $ficha->tipo_documento, 'numero_documento' => $ficha->numero_documento,
            'numero_ficha' => $ficha->numero_ficha, 'primer_nombre' => $ficha->primer_nombre,
            'primer_apellido' => $ficha->primer_apellido, 'estado_vital' => $ficha->estado_vital,
            'revision' => $ficha->revision, 'motivo' => 'QA',
        ]);
    }

    public function test_doc26_ca22_png_de_4096_px_se_guarda_sin_error_de_memoria(): void
    {
        $png = $this->archivo('grande.png', $this->pngPlano(4096, 4096));
        $this->crear(['foto' => $png])->assertSessionHasNoErrors();
        $this->assertSame(1, FotoUsuarioHc::count());
    }

    public function test_doc26_ca22_png_de_4096_px_con_transparencia_se_guarda(): void
    {
        $png = $this->archivo('alfa.png', $this->pngPlano(4096, 4096, true));
        $this->crear(['foto' => $png])->assertSessionHasNoErrors();
        $this->assertSame(1, FotoUsuarioHc::count());
    }

    public function test_doc26_ca22_extension_exe_con_contenido_de_foto_se_rechaza(): void
    {
        $gd = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($gd);
        $jpeg = (string) ob_get_clean();

        $this->crear(['foto' => $this->archivo('ejecutable.exe', $jpeg)])->assertSessionHasErrors('foto');
        $this->assertSame(0, FotoUsuarioHc::count());
    }

    public function test_doc26_ca32_jpeg_con_codigo_al_final_se_guarda_sin_el(): void
    {
        $gd = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($gd);
        $jpeg = (string) ob_get_clean();

        $this->crear(['foto' => $this->archivo('mezcla.jpg', $jpeg."<?php echo 'x'; ?>")])->assertSessionHasNoErrors();

        $guardada = $this->disco()->get(FotoUsuarioHc::sole()->ruta);
        $this->assertStringNotContainsString('<?php', $guardada);
    }

    public function test_doc26_ca22_jpeg_cortado_vuelve_con_mensaje(): void
    {
        $gd = imagecreatetruecolor(200, 200);
        ob_start();
        imagejpeg($gd);
        $jpeg = (string) ob_get_clean();

        $respuesta = $this->crear(['foto' => $this->archivo('cortada.jpg', substr($jpeg, 0, (int) (strlen($jpeg) / 2)))]);
        $this->assertTrue($respuesta->isRedirect(), 'debe volver con mensaje, no con error del servidor');
    }

    public function test_doc26_ca22_si_falla_la_auditoria_no_queda_archivo_ni_cambio(): void
    {
        $this->mock(Auditor::class, fn ($m) => $m->shouldReceive('registrar')->andThrow(new \RuntimeException('falló')));
        $this->withoutExceptionHandling();

        try {
            $this->corregir(['foto' => $this->imagen(), 'motivo' => 'Prueba']);
            $this->fail('Debía fallar.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, FotoUsuarioHc::count());
        $this->assertSame([], $this->disco()->allFiles());
        $this->assertNull($this->ficha->fresh()->foto_id);
        $this->assertSame(0, $this->ficha->fresh()->revision);
        $this->assertSame(0, CambioUsuarioHc::count());
    }

    public function test_doc26_ca22_quitar_con_foto_nueva_en_el_mismo_envio_manda_la_nueva(): void
    {
        $this->corregir(['foto' => $this->imagen(), 'motivo' => 'Primera'])->assertSessionHasNoErrors();
        $primera = $this->ficha->fresh()->foto;

        $this->corregir(['foto' => $this->imagen('png', 'n.png'), 'quitar_foto' => '1', 'motivo' => 'Cambio'])->assertSessionHasNoErrors();

        $ficha = $this->ficha->fresh();
        $this->assertNotNull($ficha->foto_id);
        $this->assertNotSame($primera->id, $ficha->foto_id);
        $this->assertTrue($this->disco()->exists($primera->ruta));
    }

    public function test_doc26_ca31_lectura_otro_componente_y_calle_no_cambian_la_foto(): void
    {
        $lector = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $otroComponente = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->estabilizacion);
        $deCalle = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->calle);

        foreach ([$lector, $otroComponente, $deCalle] as $usuario) {
            $this->corregir(['foto' => $this->imagen(), 'motivo' => 'x'], null, $usuario)->assertForbidden();
        }

        $this->assertSame(0, FotoUsuarioHc::count());
        $this->assertSame([], $this->disco()->allFiles());
    }

    public function test_doc26_ca22_crear_con_documento_repetido_no_deja_archivo(): void
    {
        $this->crear(['numero_documento' => '1001', 'foto' => $this->imagen()])->assertSessionHasErrors();

        $this->assertSame(0, FotoUsuarioHc::count());
        $this->assertSame([], $this->disco()->allFiles());
    }

    public function test_doc26_ca17_la_auditoria_de_ver_la_foto_no_guarda_la_ruta(): void
    {
        $this->corregir(['foto' => $this->imagen(), 'motivo' => 'Primera'])->assertSessionHasNoErrors();
        $ruta = $this->ficha->fresh()->foto->ruta;

        $this->actingAs($this->editor)->get(route('usuarios-hc.foto', $this->ficha))->assertOk();

        $registro = Auditoria::where('accion', \App\Enums\AccionAuditoria::UsuarioHcFotoVista->value)->sole();
        $this->assertStringNotContainsString('usuarios-hc/', json_encode($registro->toArray()));
        $this->assertStringNotContainsString($ruta, json_encode($registro->toArray()));
    }

    public function test_doc26_ca22_foto_que_no_llega_completa_da_el_mensaje_de_subida(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'qa');
        file_put_contents($ruta, 'x');
        $this->temporales[] = $ruta;
        $incompleta = new UploadedFile($ruta, 'grande.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

        $this->crear(['foto' => $incompleta])->assertSessionHasErrors(['foto' => 'La foto no se pudo subir. Prueba con una más liviana.']);
    }

    /** Un JPEG de 40 px, como en las pruebas de la tarea. */
    private function imagen(string $formato = 'jpeg', string $nombre = 'foto.jpg'): UploadedFile
    {
        $gd = imagecreatetruecolor(40, 40);
        ob_start();
        match ($formato) {
            'png' => imagepng($gd),
            default => imagejpeg($gd),
        };

        return $this->archivo($nombre, (string) ob_get_clean());
    }
}
