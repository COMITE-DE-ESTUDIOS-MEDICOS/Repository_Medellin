<?php

namespace Tests\Feature\Derivaciones;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\User;
use App\Services\AlmacenamientoDocumentos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Edwar, 2026-12-04 (RN-36): en el Excel de derivaciones las fotos son enlaces que piden sesión y permiso. */
class FotoDesdeElExcelTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Derivacion $caso;

    private User $edicion;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('repositorio.disco'));

        $this->dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->edicion = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia);

        $this->caso = Derivacion::create([
            'dependencia_id' => $this->dependencia->id, 'componente_id' => $calle->id, 'numero' => 1,
            'remitente' => 'alcaldia', 'entidad' => 'Alcaldía', 'descripcion' => 'Requiere traslado.',
            'ubicacion' => 'Cra. 65 #97-121', 'estado' => Derivacion::PENDIENTE,
            'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00',
        ]);
        $this->caso->update([
            'evidencia1_documento_id' => $this->documento('foto.png', $this->png())->id,
            'soporte_documento_id' => $this->documento('soporte.pdf', '%PDF-1.4 soporte')->id,
        ]);
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(40, 40));

        return ob_get_clean();
    }

    private function documento(string $nombre, string $contenido): Documento
    {
        $this->actingAs($this->edicion);
        $documento = Documento::create(['dependencia_id' => $this->dependencia->id, 'nombre' => $nombre, 'fecha_documento' => now()]);
        app(AlmacenamientoDocumentos::class)->guardarVersion($documento, UploadedFile::fake()->createWithContent($nombre, $contenido));

        return $documento;
    }

    private function hoja(): string
    {
        $excel = $this->actingAs($this->edicion)->get(route('admin.turnos.derivaciones.exportar'))->assertOk();
        $zip = new ZipArchive;
        $zip->open($excel->getFile()->getPathname());
        $hoja = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertFalse($zip->getFromName('xl/media/hoja1-image1.jpeg'), 'El Excel ya no lleva fotos incrustadas.');
        $zip->close();

        return $hoja;
    }

    public function test_la_foto_va_como_enlace_y_el_pdf_sigue_con_enlace_firmado(): void
    {
        $hoja = $this->hoja();

        $this->assertStringContainsString(e(route('admin.turnos.derivaciones.foto', [$this->caso, 1])), $hoja);
        $this->assertStringContainsString('Ver foto', $hoja);
        $this->assertStringNotContainsString(e(route('admin.turnos.derivaciones.foto', [$this->caso, 0])), $hoja);
        $this->assertStringContainsString('Abrir PDF', $hoja);
    }

    public function test_el_enlace_abre_la_foto_con_sesion_y_queda_en_la_auditoria(): void
    {
        $this->actingAs($this->edicion)->get(route('admin.turnos.derivaciones.foto', [$this->caso, 1]))
            ->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertDatabaseHas('auditorias', ['accion' => 'derivacion.foto_abierta', 'user_id' => $this->edicion->id]);
    }

    public function test_sin_sesion_sin_permiso_o_de_otra_dependencia_no_se_abre(): void
    {
        $url = route('admin.turnos.derivaciones.foto', [$this->caso, 1]);

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect();

        $this->actingAs($this->usuarioCon(RolDependencia::Lectura, $this->dependencia))->get($url)->assertForbidden();
        $this->actingAs($this->usuarioCon(RolDependencia::Edicion, Dependencia::factory()->create()))->get($url)->assertNotFound();

        $this->assertDatabaseMissing('auditorias', ['accion' => 'derivacion.foto_abierta']);
    }

    public function test_el_soporte_en_pdf_y_una_evidencia_vacia_no_salen_por_esta_ruta(): void
    {
        $this->actingAs($this->edicion)->get(route('admin.turnos.derivaciones.foto', [$this->caso, 0]))->assertNotFound();
        $this->actingAs($this->edicion)->get(route('admin.turnos.derivaciones.foto', [$this->caso, 2]))->assertNotFound();
        $this->actingAs($this->edicion)->get(route('admin.turnos.derivaciones.foto', [$this->caso, 4]))->assertNotFound();
    }
}
