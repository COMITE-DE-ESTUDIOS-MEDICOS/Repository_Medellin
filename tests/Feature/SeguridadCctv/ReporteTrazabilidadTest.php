<?php

namespace Tests\Feature\SeguridadCctv;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Models\Auditoria;
use App\Models\CasoCctv;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** DOC-33 v1.4 (CCTV-17, §12): filtros, columnas de trazabilidad y «Excel + imágenes (ZIP)». */
class ReporteTrazabilidadTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
    }

    private function usuario(RolDependencia $rol, bool $casilla = false): User
    {
        $usuario = $this->usuarioCon($rol, $this->dependencia, $this->calle);
        $usuario->dependencias()->updateExistingPivot($this->dependencia->id, ['responsable_cctv' => $casilla]);

        return $usuario->unsetRelation('dependencias');
    }

    private function conFoto(CasoCctv $caso, string $campo = 'soporte'): CasoCctv
    {
        ob_start();
        imagepng(imagecreatetruecolor(8, 8));
        $png = ob_get_clean();

        $documento = Documento::factory()->create(['dependencia_id' => $this->dependencia->id]);
        DocumentoVersion::factory()->conArchivoEnDisco($png)->create(['documento_id' => $documento->id]);
        $caso->update(["{$campo}_documento_id" => $documento->id]);

        return $caso;
    }

    /** La hoja «Casos» y la «Resumen», en texto. */
    private function excel(User $usuario, array $consulta = []): string
    {
        $ruta = $this->actingAs($usuario)->get(route('admin.turnos.cctv.exportar', $consulta))->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $zip->open($ruta);

        return $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/worksheets/sheet2.xml');
    }

    /** @return list<string> los nombres dentro del ZIP */
    private function nombresDelZip(User $usuario, array $consulta = []): array
    {
        $ruta = $this->actingAs($usuario)->get(route('admin.turnos.cctv.imagenes', $consulta))->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $zip->open($ruta);

        return array_map(fn (int $i): string => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
    }

    public function test_doc33_ca33_los_filtros_cambian_el_excel_y_sin_estado_no_salen_anulados(): void
    {
        CasoCctv::factory()->de($this->calle)->atendido(30)->create(['numero' => 7, 'entidad' => 'policia', 'comuna' => 10, 'nombre' => 'Ana Ruiz', 'cedula' => '1020304050']);
        CasoCctv::factory()->de($this->calle)->create(['numero' => 8, 'entidad' => 'camaras', 'comuna' => 1]);
        CasoCctv::factory()->de($this->calle)->create(['numero' => 9, 'estado' => CasoCctv::ANULADO]);
        CasoCctv::factory()->de($this->calle)->create(['numero' => 10, 'entidad' => 'telegram_123', 'comuna' => null, 'descripcion' => 'Riña frente al parque']);

        $usuario = $this->usuario(RolDependencia::Edicion);
        $casos = fn (array $consulta): array => array_values(array_filter(
            ['CCTV-007', 'CCTV-008', 'CCTV-009', 'CCTV-010'],
            fn (string $codigo): bool => str_contains($this->excel($usuario, $consulta), $codigo),
        ));

        $this->assertSame(['CCTV-007', 'CCTV-008', 'CCTV-010'], $casos([]));
        $this->assertSame(['CCTV-007'], $casos(['estado' => CasoCctv::ATENDIDO]));
        $this->assertSame(['CCTV-009'], $casos(['estado' => CasoCctv::ANULADO]));
        $this->assertSame(['CCTV-008'], $casos(['entidad' => 'camaras']));
        $this->assertSame(['CCTV-007'], $casos(['comuna' => '10']));
        $this->assertSame(['CCTV-010'], $casos(['comuna' => 'sin']));
        $this->assertSame(['CCTV-008'], $casos(['q' => 'cctv-8']));
        $this->assertSame(['CCTV-007'], $casos(['q' => '1020304050']));
        $this->assertSame(['CCTV-010'], $casos(['q' => 'parque']));
    }

    public function test_doc33_ca33_las_cifras_no_cuentan_anulados_aunque_el_filtro_los_pida(): void
    {
        CasoCctv::factory()->de($this->calle)->create(['numero' => 9, 'estado' => CasoCctv::ANULADO]);
        CasoCctv::factory()->de($this->calle)->create(['numero' => 10]);

        $usuario = $this->usuario(RolDependencia::Edicion);

        $this->assertSame(1, $this->actingAs($usuario)->get(route('admin.turnos.cctv.reporte'))->assertOk()->viewData('resumen')['total']);
        $this->assertSame(0, $this->actingAs($usuario)->get(route('admin.turnos.cctv.reporte', ['estado' => CasoCctv::ANULADO]))->assertOk()->viewData('resumen')['total']);
    }

    public function test_doc33_ca35_la_hoja_casos_trae_quien_registro_cerro_y_anulo_con_sus_motivos(): void
    {
        $oficina = User::factory()->create(['name' => 'Freddy Oficina']);
        CasoCctv::factory()->de($this->calle)->atendido()->create([
            'numero' => 7, 'estado' => CasoCctv::CERRADO, 'creado_por' => $oficina->id, 'cerrado_por' => $oficina->id,
            'cerrado_at' => now(), 'motivo_cierre_sin_enlace' => 'Se atendió por radio',
        ]);
        CasoCctv::factory()->de($this->calle)->create([
            'numero' => 8, 'estado' => CasoCctv::ANULADO, 'anulado_por' => $oficina->id, 'anulado_at' => now(), 'motivo_anulacion' => 'Caso duplicado',
        ]);

        $usuario = $this->usuario(RolDependencia::Coordinacion);
        $todos = $this->excel($usuario);
        $anulados = $this->excel($usuario, ['estado' => CasoCctv::ANULADO]);

        foreach (['Registró', 'Cerró', 'Motivo del cierre sin enlace', 'Anuló', 'Motivo de anulación', 'Freddy Oficina', 'Se atendió por radio'] as $texto) {
            $this->assertStringContainsString($texto, $todos);
        }
        $this->assertStringContainsString('Caso duplicado', $anulados);
    }

    public function test_doc33_ca36_el_zip_trae_el_excel_y_una_carpeta_por_caso_y_deja_auditoria(): void
    {
        $caso = $this->conFoto($this->conFoto(CasoCctv::factory()->de($this->calle)->atendido()->create(['numero' => 7])), 'evidencia1');
        CasoCctv::factory()->de($this->calle)->create(['numero' => 8]);
        $carpeta = 'CCTV-007 '.$caso->requerido_at->format('Y-m-d').'/';

        $nombres = $this->nombresDelZip($this->usuario(RolDependencia::Coordinacion));

        $this->assertContains('seguridad-cctv_'.now()->startOfMonth()->toDateString().'_'.now()->endOfMonth()->toDateString().'.xlsx', $nombres);
        $this->assertCount(1, array_filter($nombres, fn (string $n): bool => str_starts_with($n, $carpeta.'soporte.')));
        $this->assertCount(1, array_filter($nombres, fn (string $n): bool => str_starts_with($n, $carpeta.'evidencia1.')));
        $this->assertCount(3, $nombres);
        $this->assertTrue(Auditoria::where('accion', AccionAuditoria::CasoCctvImagenesDescargadas->value)->exists());
    }

    public function test_doc33_ca36_el_excel_del_zip_trae_miniatura_y_enlace_a_la_imagen_de_su_carpeta(): void
    {
        $caso = $this->conFoto(CasoCctv::factory()->de($this->calle)->atendido()->create(['numero' => 7]));
        $ruta = $this->actingAs($this->usuario(RolDependencia::Coordinacion))->get(route('admin.turnos.cctv.imagenes'))
            ->assertOk()->baseResponse->getFile()->getPathname();

        $zip = new ZipArchive;
        $zip->open($ruta);
        $soporte = collect(range(0, $zip->numFiles - 1))->map(fn (int $i): string => $zip->getNameIndex($i))
            ->first(fn (string $n): bool => str_starts_with($n, 'CCTV-007 '.$caso->requerido_at->format('Y-m-d').'/soporte.'));
        $excel = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($excel, $zip->getFromName('seguridad-cctv_'.now()->startOfMonth()->toDateString().'_'.now()->endOfMonth()->toDateString().'.xlsx'));
        $interno = new ZipArchive;
        $interno->open($excel);

        // El enlace apunta a la imagen dentro del ZIP (relativo al Excel), no a Documenta.
        $this->assertNotNull($soporte);
        $this->assertStringContainsString('HYPERLINK(&quot;'.$soporte.'&quot;,&quot;Ver imagen&quot;)', $interno->getFromName('xl/worksheets/sheet1.xml'));
        $this->assertStringNotContainsString('/archivo/', $interno->getFromName('xl/worksheets/sheet1.xml'));
        // Y la miniatura va incrustada en la hoja.
        $this->assertNotFalse($interno->getFromName('xl/media/hoja1-image1.jpeg'));
        // v1.5: la pregunta de la derivación es la última columna también en el Excel del ZIP.
        $this->assertMatchesRegularExpression('/<t[^>]*>¿Se hizo la derivación\?<\/t><\/is><\/c><\/row>/', $interno->getFromName('xl/worksheets/sheet1.xml'));

        $interno->close();
        @unlink($excel);
    }

    public function test_doc33_ca36_el_zip_lo_descargan_responsable_coordinacion_y_administracion_y_nadie_mas(): void
    {
        $this->conFoto(CasoCctv::factory()->de($this->calle)->atendido()->create(['numero' => 7]));

        $this->actingAs($this->usuario(RolDependencia::Edicion))->get(route('admin.turnos.cctv.imagenes'))->assertForbidden();
        $this->actingAs($this->usuario(RolDependencia::Lectura))->get(route('admin.turnos.cctv.imagenes'))->assertForbidden();
        $this->actingAs($this->usuario(RolDependencia::Edicion, true))->get(route('admin.turnos.cctv.imagenes'))->assertOk();
        $this->actingAs($this->usuario(RolDependencia::Administracion))->get(route('admin.turnos.cctv.imagenes'))->assertOk();

        // El botón solo sale a quien puede.
        $this->actingAs($this->usuario(RolDependencia::Edicion))->get(route('admin.turnos.cctv.reporte'))->assertDontSee('Excel + imágenes (ZIP)');
        $this->actingAs($this->usuario(RolDependencia::Coordinacion))->get(route('admin.turnos.cctv.reporte'))->assertSee('Excel + imágenes (ZIP)');
    }

    public function test_doc33_ca37_si_el_rango_pasa_del_tope_no_se_arma_el_zip_y_se_pide_acortarlo(): void
    {
        $this->conFoto(CasoCctv::factory()->de($this->calle)->atendido()->create(['numero' => 7]));
        $usuario = $this->usuario(RolDependencia::Coordinacion);

        config(['repositorio.zip_reportes.mb_maximo' => 0]);
        $this->actingAs($usuario)->get(route('admin.turnos.cctv.imagenes', ['entidad' => 'camaras']))
            ->assertRedirect(route('admin.turnos.cctv.reporte', ['entidad' => 'camaras']))
            ->assertSessionHasErrors('zip');

        config(['repositorio.zip_reportes.mb_maximo' => 1024, 'repositorio.zip_reportes.archivos_maximo' => 0]);
        $this->actingAs($usuario)->get(route('admin.turnos.cctv.imagenes'))->assertSessionHasErrors('zip');

        $this->assertFalse(Auditoria::where('accion', AccionAuditoria::CasoCctvImagenesDescargadas->value)->exists());
    }
}
