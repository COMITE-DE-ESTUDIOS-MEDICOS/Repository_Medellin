<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CambioUsuarioHc;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\FotoUsuarioHc;
use App\Models\User;
use App\Models\UsuarioHc;
use App\Services\Auditor;
use Database\Seeders\AccesoPorComponenteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * DOC-26 (UHC-09, plan D10): la foto de la ficha. Las imágenes se generan aquí con GD (nunca fotos reales).
 * Sin GD no se puede probar el rechazo: function_exists no se simula; se revisó a mano.
 */
class UsuariosHcFotosTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $basica;

    private Componente $calle;

    private User $editor;

    private UsuarioHc $ficha;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        $this->dependencia = Dependencia::factory()->create();
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc']]);
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle', 'modulos' => AccesoPorComponenteSeeder::MODULOS_CALLE]);
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create(['numero_documento' => '1001', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez']);
    }

    private function disco()
    {
        return Storage::disk(config('repositorio.disco'));
    }

    /** Una imagen de GD en el formato pedido. */
    private function imagen(string $formato = 'jpeg', string $nombre = 'foto.jpg', int $lado = 40): UploadedFile
    {
        $gd = imagecreatetruecolor($lado, $lado);
        imagefill($gd, 0, 0, imagecolorallocate($gd, 200, 30, 30));
        ob_start();
        match ($formato) {
            'png' => imagepng($gd),
            'webp' => imagewebp($gd),
            'gif' => imagegif($gd),
            default => imagejpeg($gd),
        };

        return $this->archivo($nombre, (string) ob_get_clean());
    }

    /** Un JPEG con un segmento APP1 «Exif» (con unas coordenadas de mentira) pegado tras FFD8. */
    private function jpegConGps(): UploadedFile
    {
        $base = file_get_contents($this->imagen()->getRealPath());
        $carga = "Exif\0\0MM\0*GPSLatitudeRef N GPSLatitude 6.2442 GPSLongitude -75.5812";
        $segmento = "\xFF\xE1".pack('n', strlen($carga) + 2).$carga;

        return $this->archivo('con-gps.jpg', substr($base, 0, 2).$segmento.substr($base, 2));
    }

    /** Solo la cabecera de un PNG que dice medir 5000 × 10: getimagesize no lee más. */
    private function pngGrande(): UploadedFile
    {
        $ihdr = pack('N', 5000).pack('N', 10)."\x08\x02\x00\x00\x00";
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));

        return $this->archivo('enorme.png', $png);
    }

    private function datosNuevos(array $cambios = []): array
    {
        return $cambios + ['tipo_documento' => 'CC', 'numero_documento' => '5005', 'primer_nombre' => 'Luz', 'primer_apellido' => 'Pérez'];
    }

    private function crear(array $cambios = [])
    {
        return $this->actingAs($this->editor)->post(route('usuarios-hc.store'), $this->datosNuevos($cambios));
    }

    private function corregir(array $cambios = [], ?UsuarioHc $ficha = null, ?User $usuario = null)
    {
        $ficha = ($ficha ?? $this->ficha)->fresh();

        return $this->actingAs($usuario ?? $this->editor)->put(route('usuarios-hc.update', $ficha), $cambios + [
            'tipo_documento' => $ficha->tipo_documento, 'numero_documento' => $ficha->numero_documento,
            'numero_ficha' => $ficha->numero_ficha, 'primer_nombre' => $ficha->primer_nombre,
            'primer_apellido' => $ficha->primer_apellido, 'estado_vital' => $ficha->estado_vital,
            'revision' => $ficha->revision, 'motivo' => 'Foto de prueba',
        ]);
    }

    /** Una ficha con foto ya puesta (por el camino de corregir). */
    private function conFoto(): UsuarioHc
    {
        $this->corregir(['foto' => $this->imagen()])->assertSessionHasNoErrors();

        return $this->ficha->fresh();
    }

    public function test_doc26_ca22_acepta_jpg_jpeg_jfif_png_y_webp_y_siempre_guarda_jpeg(): void
    {
        $casos = [
            ['jpeg', 'a.jpg'], ['jpeg', 'b.jpeg'], ['jpeg', 'c.jfif'], ['png', 'd.png'], ['webp', 'e.webp'],
        ];

        foreach ($casos as $i => [$formato, $nombre]) {
            $this->crear(['numero_documento' => (string) (7000 + $i), 'foto' => $this->imagen($formato, $nombre)])
                ->assertSessionHasNoErrors()->assertRedirectContains('/usuarios-hc/');

            $foto = UsuarioHc::where('numero_documento', (string) (7000 + $i))->firstOrFail()->foto;
            $this->assertNotNull($foto, $nombre);
            $this->assertSame("\xFF\xD8", substr($this->disco()->get($foto->ruta), 0, 2), "$nombre se guarda como JPEG");
            $this->assertSame(strlen($this->disco()->get($foto->ruta)), $foto->tamano);
        }
    }

    public function test_doc26_ca22_rechaza_otros_formatos_y_lo_que_no_es_una_foto(): void
    {
        $malos = [
            'gif' => $this->imagen('gif', 'a.gif'),
            'pdf' => $this->archivoPdf('a.pdf'),
            'texto disfrazado' => $this->archivo('b.jpg', '<html>no soy una foto</html>'),
        ];

        foreach ($malos as $archivo) {
            $this->crear(['foto' => $archivo])->assertSessionHasErrors('foto');
            $this->corregir(['foto' => $archivo])->assertSessionHasErrors('foto');
        }
        $this->assertSame(1, UsuarioHc::count());
        $this->assertSame([], $this->disco()->allFiles());
    }

    public function test_doc26_ca22_rechaza_mas_de_4096_px_de_lado(): void
    {
        $this->crear(['foto' => $this->pngGrande()])->assertSessionHasErrors(['foto' => 'La imagen mide 5000 × 10 px y el máximo es 4096 px por lado. Reduce su tamaño o envíala con menos resolución.']);
        $this->assertSame(1, UsuarioHc::count());
    }

    public function test_doc26_ca22_rechaza_lo_que_pasa_del_tamano_maximo(): void
    {
        config(['repositorio.tamano_maximo_kb' => 1]);
        $grande = $this->archivo('grande.jpg', file_get_contents($this->imagen('jpeg', 'x.jpg', 600)->getRealPath()));

        $this->crear(['foto' => $grande])->assertSessionHasErrors('foto');
    }

    public function test_doc26_ca32_la_foto_se_guarda_sin_exif_ni_coordenadas_aunque_no_pase_por_el_navegador(): void
    {
        $original = file_get_contents($this->jpegConGps()->getRealPath());
        $this->assertStringContainsString('Exif', $original);
        $this->assertStringContainsString('GPSLatitude', $original);

        $this->crear(['foto' => $this->jpegConGps()])->assertSessionHasNoErrors();

        $guardada = $this->disco()->get(UsuarioHc::where('numero_documento', '5005')->firstOrFail()->foto->ruta);
        $this->assertStringNotContainsString('Exif', $guardada);
        $this->assertStringNotContainsString('GPS', $guardada);
        $this->assertNotFalse(@imagecreatefromstring($guardada), 'sigue siendo una imagen válida');
    }

    public function test_doc26_ca22_crear_con_foto_la_guarda_fuera_de_documentos_y_sin_motivo(): void
    {
        $this->crear(['foto' => $this->imagen()])->assertSessionHasNoErrors();

        $ficha = UsuarioHc::where('numero_documento', '5005')->firstOrFail();
        $foto = FotoUsuarioHc::sole();
        $this->assertSame($foto->id, $ficha->foto_id);
        $this->assertSame($ficha->id, $foto->usuario_hc_id);
        $this->assertSame($this->editor->id, $foto->subida_por);
        $this->assertMatchesRegularExpression("#^usuarios-hc/{$this->dependencia->id}/{$ficha->id}/[0-9a-f-]{36}\\.jpg$#", $foto->ruta);
        $this->assertSame([$foto->ruta], $this->disco()->allFiles());
        $this->assertSame(0, $ficha->revision);
        $this->assertSame(0, CambioUsuarioHc::count());

        // No es un documento, ni está en las carpetas de Documentos.
        $this->assertSame(0, Documento::withoutGlobalScopes()->count());
        $this->assertSame([], $this->disco()->allFiles('documentos'));
    }

    public function test_doc26_ca22_si_crear_falla_no_quedan_archivos_huerfanos(): void
    {
        $this->mock(Auditor::class, fn ($m) => $m->shouldReceive('registrar')->andThrow(new \RuntimeException('falló')));
        $this->withoutExceptionHandling();

        try {
            $this->crear(['foto' => $this->imagen()]);
            $this->fail('Debía fallar.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(1, UsuarioHc::count());
        $this->assertSame(0, FotoUsuarioHc::count());
        $this->assertSame([], $this->disco()->allFiles());
    }

    public function test_doc26_ca22_cambiar_la_foto_conserva_la_anterior_y_deja_historial_con_motivo(): void
    {
        $ficha = $this->conFoto();
        $primera = $ficha->foto;
        $this->assertSame(1, $ficha->revision);

        $this->corregir(['foto' => $this->imagen('png', 'n.png'), 'motivo' => 'Foto más clara'])->assertSessionHasNoErrors();

        $ficha = $ficha->fresh();
        $this->assertSame(2, $ficha->revision);
        $this->assertSame(2, FotoUsuarioHc::count());
        $this->assertNotSame($primera->id, $ficha->foto_id);
        $this->assertCount(2, $this->disco()->allFiles());
        $this->assertTrue($this->disco()->exists($primera->ruta), 'la anterior no se borra');

        $cambio = CambioUsuarioHc::where('seccion', 'foto')->latest('id')->firstOrFail();
        $this->assertSame('foto', $cambio->campo);
        $this->assertSame('Con foto', $cambio->antes);
        $this->assertSame('Foto nueva', $cambio->despues);
        $this->assertSame('Foto más clara', $cambio->motivo);
        $this->assertSame($this->editor->id, $cambio->user_id);
        $this->assertSame($this->basica->id, $cambio->componente_id);
    }

    public function test_doc26_ca22_la_foto_pide_motivo_y_sin_el_no_guarda_nada(): void
    {
        $this->corregir(['foto' => $this->imagen(), 'motivo' => '  '])->assertSessionHasErrors('motivo');

        $this->assertSame(0, FotoUsuarioHc::count());
        $this->assertNull($this->ficha->fresh()->foto_id);
        $this->assertSame(0, $this->ficha->fresh()->revision);
        $this->assertSame([], $this->disco()->allFiles());
        $this->assertSame(0, CambioUsuarioHc::count());
    }

    public function test_doc26_ca22_quitar_la_foto_pide_motivo_la_deja_en_nulo_y_no_borra_nada(): void
    {
        $ficha = $this->conFoto();
        $ruta = $ficha->foto->ruta;

        $this->corregir(['quitar_foto' => '1', 'motivo' => ''])->assertSessionHasErrors('motivo');
        $this->assertNotNull($ficha->fresh()->foto_id);

        $this->corregir(['quitar_foto' => '1', 'motivo' => 'Pidió retirarla'])->assertSessionHasNoErrors();

        $ficha = $ficha->fresh();
        $this->assertNull($ficha->foto_id);
        $this->assertNull($ficha->foto);
        $this->assertSame(2, $ficha->revision);
        $this->assertSame(1, FotoUsuarioHc::count());
        $this->assertTrue($this->disco()->exists($ruta));

        $cambio = CambioUsuarioHc::where('seccion', 'foto')->latest('id')->firstOrFail();
        $this->assertSame(['Con foto', 'Sin foto', 'Pidió retirarla'], [$cambio->antes, $cambio->despues, $cambio->motivo]);

        // Sin foto vigente, «quitar» no cambia nada.
        $this->corregir(['quitar_foto' => '1'])->assertSessionHas('error');
        $this->assertSame(2, $ficha->fresh()->revision);
    }

    public function test_doc26_ca30_la_auditoria_de_la_foto_lleva_la_etiqueta_y_el_motivo_sin_valores(): void
    {
        $this->corregir(['foto' => $this->imagen(), 'motivo' => 'Primera foto'])->assertSessionHasNoErrors();

        $auditoria = Auditoria::where('accion', AccionAuditoria::UsuarioHcActualizado->value)->sole();
        $this->assertMismosDatos(['cambios' => ['Foto'], 'motivo' => 'Primera foto'], $auditoria->datos);
        $this->assertStringNotContainsString($this->disco()->allFiles()[0], json_encode($auditoria->toArray()));
        $this->assertStringNotContainsString('Ana', json_encode($auditoria->toArray()));
    }

    public function test_doc26_ca15_una_revision_vieja_no_guarda_la_foto(): void
    {
        $this->ficha->forceFill(['revision' => 3])->save();

        $this->actingAs($this->editor)->put(route('usuarios-hc.update', $this->ficha), [
            'tipo_documento' => 'CC', 'numero_documento' => '1001', 'primer_nombre' => 'Ana', 'estado_vital' => 'viva',
            'revision' => 1, 'motivo' => 'x', 'foto' => $this->imagen(),
        ])->assertSessionHasErrors('revision');

        $this->assertSame(0, FotoUsuarioHc::count());
        $this->assertSame([], $this->disco()->allFiles());
    }

    public function test_doc26_ca17_ver_la_foto_la_sirve_sin_cache_y_la_audita_cada_vez(): void
    {
        $ficha = $this->conFoto();
        $guardada = $this->disco()->get($ficha->foto->ruta);

        foreach ([1, 2] as $vez) {
            $r = $this->actingAs($this->editor)->get(route('usuarios-hc.foto', $ficha))->assertOk();
            $this->assertSame($guardada, $r->getContent());
            $r->assertHeader('Content-Type', 'image/jpeg')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Content-Security-Policy', "default-src 'none'; object-src 'self'; img-src 'self'");
            $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
            $this->assertStringStartsWith('inline', $r->headers->get('Content-Disposition'));
            $this->assertSame($vez, Auditoria::where('accion', AccionAuditoria::UsuarioHcFotoVista->value)->count());
        }

        $registro = Auditoria::where('accion', AccionAuditoria::UsuarioHcFotoVista->value)->latest('id')->first();
        $this->assertSame($this->editor->id, $registro->user_id);
        $this->assertStringNotContainsString('Ana', json_encode($registro->toArray()));
    }

    public function test_doc26_ca17_sin_sesion_no_se_abre_y_lectura_si(): void
    {
        $ficha = $this->conFoto();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get(route('usuarios-hc.foto', $ficha))->assertRedirect(route('login'));

        $lector = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);
        $this->actingAs($lector)->get(route('usuarios-hc.foto', $ficha))->assertOk();
    }

    public function test_doc26_ca01_un_usuario_de_calle_no_abre_la_foto(): void
    {
        $ficha = $this->conFoto();
        $deCalle = $this->usuarioCon(RolDependencia::Coordinacion, $this->dependencia, $this->calle);

        $this->actingAs($deCalle)->get(route('usuarios-hc.foto', $ficha))->assertForbidden();
        $this->assertSame(0, Auditoria::where('accion', AccionAuditoria::UsuarioHcFotoVista->value)->count());
    }

    public function test_doc26_ca31_ficha_de_otra_dependencia_da_no_encontrado_al_ver_y_al_guardar_foto(): void
    {
        $otra = Dependencia::factory()->create();
        $ajeno = Componente::factory()->create(['dependencia_id' => $otra->id, 'modulos' => ['usuarios_hc']]);
        $ajena = UsuarioHc::factory()->en($ajeno)->create(['primer_nombre' => 'Eva']);
        $lider = $this->usuarioCon(RolDependencia::Administracion, $this->dependencia);
        $this->darRol($lider, RolDependencia::Administracion, $otra);

        foreach ([[$this->editor, []], [$lider, ['dependencia_id' => $this->dependencia->id, 'componente_id' => $this->basica->id]]] as [$usuario, $sesion]) {
            $this->actingAs($usuario)->withSession($sesion)->get(route('usuarios-hc.foto', $ajena))->assertNotFound();
            $this->actingAs($usuario)->withSession($sesion)->put(route('usuarios-hc.update', $ajena), [
                'tipo_documento' => 'CC', 'numero_documento' => '9', 'primer_nombre' => 'Eva', 'estado_vital' => 'viva',
                'revision' => 0, 'motivo' => 'x', 'foto' => $this->imagen(),
            ])->assertNotFound();
        }
        $this->assertSame(0, FotoUsuarioHc::count());
        $this->assertSame([], $this->disco()->allFiles());
    }

    public function test_doc26_ca17_sin_foto_vigente_o_con_foto_de_otra_ficha_da_no_encontrado(): void
    {
        $this->actingAs($this->editor)->get(route('usuarios-hc.foto', $this->ficha))->assertNotFound();

        $otra = UsuarioHc::factory()->en($this->basica)->create(['numero_documento' => '3003']);
        $this->corregir(['foto' => $this->imagen()], $otra)->assertSessionHasNoErrors();

        // foto_id apunta a la foto de otra ficha: no se sirve.
        $this->ficha->forceFill(['foto_id' => $otra->fresh()->foto_id])->save();
        $this->actingAs($this->editor)->get(route('usuarios-hc.foto', $this->ficha))->assertNotFound();

        // Tampoco si el archivo falta.
        $this->disco()->delete($otra->fresh()->foto->ruta);
        $this->actingAs($this->editor)->get(route('usuarios-hc.foto', $otra))->assertNotFound();
    }

    public function test_doc26_ca22_los_formularios_traen_el_campo_de_foto_sin_sello(): void
    {
        $this->actingAs($this->editor)->get(route('usuarios-hc.create'))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)->assertSee('name="foto"', false)
            ->assertDontSee('data-sello', false)->assertDontSee('Quitar la foto');

        // Sin foto vigente, el formulario de corregir no ofrece quitar.
        $this->actingAs($this->editor)->get(route('usuarios-hc.edit', $this->ficha))->assertOk()
            ->assertSee('name="foto"', false)->assertDontSee('Quitar la foto');

        $ficha = $this->conFoto();
        $this->actingAs($this->editor)->get(route('usuarios-hc.edit', $ficha))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('src="'.route('usuarios-hc.foto', $ficha).'"', false)
            ->assertSee('name="quitar_foto"', false)->assertSee('Quitar la foto')
            ->assertDontSee('data-sello', false);
    }
}
