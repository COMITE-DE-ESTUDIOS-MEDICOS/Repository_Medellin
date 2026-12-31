<?php

namespace Tests\Feature\SeguridadCctv;

use App\Enums\AccionAuditoria;
use App\Enums\RolDependencia;
use App\Livewire\SeguridadCctv\Casos;
use App\Models\Auditoria;
use App\Models\CasoCctv;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\User;
use App\Services\ContextoDependencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** DOC-40: el filtro «Registró» (quien registró el caso) en el reporte y en la lista. */
class FiltroPorQuienRegistroTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $calle;

    private Componente $basica;

    private User $ana;

    private User $beto;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('repositorio.disco'));
        $this->dependencia = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $this->ana = User::factory()->create(['name' => 'Ana Oficina']);
        $this->beto = User::factory()->create(['name' => 'Beto Oficina']);
    }

    private function usuario(RolDependencia $rol = RolDependencia::Coordinacion, ?Componente $componente = null, ?Dependencia $dependencia = null): User
    {
        $dependencia ??= $this->dependencia;
        $usuario = $this->usuarioCon($rol, $dependencia, $componente ?? $this->calle);

        return $usuario->unsetRelation('dependencias');
    }

    private function caso(?User $creador, array $atributos = [], ?Componente $componente = null): CasoCctv
    {
        return CasoCctv::factory()->de($componente ?? $this->calle)->create(['creado_por' => $creador?->id] + $atributos);
    }

    private function conFoto(CasoCctv $caso): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(8, 8));
        $png = ob_get_clean();

        $documento = Documento::factory()->create(['dependencia_id' => $this->dependencia->id]);
        DocumentoVersion::factory()->conArchivoEnDisco($png)->create(['documento_id' => $documento->id]);
        $caso->update(['soporte_documento_id' => $documento->id]);
    }

    private function excel(User $usuario, array $consulta = []): string
    {
        $ruta = $this->actingAs($usuario)->get(route('admin.turnos.cctv.exportar', $consulta))->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $zip->open($ruta);

        return $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/worksheets/sheet2.xml');
    }

    /** @return list<string> */
    private function nombresDelZip(User $usuario, array $consulta = []): array
    {
        $ruta = $this->actingAs($usuario)->get(route('admin.turnos.cctv.imagenes', $consulta))->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $zip->open($ruta);

        return array_map(fn (int $i): string => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
    }

    private function total(User $usuario, array $consulta = []): int
    {
        return $this->actingAs($usuario)->get(route('admin.turnos.cctv.reporte', $consulta))->assertOk()->viewData('resumen')['total'];
    }

    /** Livewire::test no pasa por los middlewares: dependencia y componente a mano. */
    private function entrarALaLista(User $usuario, ?Componente $componente = null): void
    {
        $this->actingAs($usuario);
        $contexto = app(ContextoDependencia::class);
        $contexto->establecer($this->dependencia);
        $contexto->establecerComponente($componente ?? $this->calle);
    }

    public function test_doc40_ca01_las_cifras_se_filtran_por_quien_registro(): void
    {
        $this->caso($this->ana);
        $this->caso($this->ana);
        $this->caso($this->beto);
        $usuario = $this->usuario();

        $this->assertSame(3, $this->total($usuario));
        $this->assertSame(2, $this->total($usuario, ['creador' => $this->ana->id]));
        $this->assertSame(1, $this->total($usuario, ['creador' => $this->beto->id]));
    }

    public function test_doc40_ca02_el_excel_se_filtra_y_dice_el_filtro(): void
    {
        $this->caso($this->ana, ['numero' => 7]);
        $this->caso($this->beto, ['numero' => 8]);

        $texto = $this->excel($this->usuario(), ['creador' => $this->ana->id]);

        $this->assertStringContainsString('CCTV-007', $texto);
        $this->assertStringNotContainsString('CCTV-008', $texto);
        $this->assertStringContainsString('Registró: Ana Oficina', $texto);
    }

    public function test_doc40_ca03_el_zip_se_filtra_y_audita_el_filtro(): void
    {
        $deAna = $this->caso($this->ana, ['numero' => 7]);
        $deBeto = $this->caso($this->beto, ['numero' => 8]);
        $this->conFoto($deAna);
        $this->conFoto($deBeto);

        $nombres = $this->nombresDelZip($this->usuario(), ['creador' => $this->ana->id]);

        $this->assertNotEmpty(array_filter($nombres, fn (string $n): bool => str_contains($n, 'CCTV-007')));
        $this->assertEmpty(array_filter($nombres, fn (string $n): bool => str_contains($n, 'CCTV-008')));
        $auditoria = Auditoria::where('accion', AccionAuditoria::CasoCctvImagenesDescargadas->value)->latest('id')->first();
        $this->assertSame((string) $this->ana->id, (string) $auditoria->datos['filtros']['creador']);
    }

    public function test_doc40_ca04_las_opciones_son_solo_creadores_visibles(): void
    {
        $solo_basica = User::factory()->create(['name' => 'Zoe Básica']);
        User::factory()->create(['name' => 'Nunca Registró']);
        $this->caso($this->beto);
        $this->caso($this->ana);
        $this->caso($solo_basica, [], $this->basica);
        $usuario = $this->usuario();

        $opciones = $this->actingAs($usuario)->get(route('admin.turnos.cctv.reporte'))->assertOk()->viewData('opcionesCreador');
        $this->assertSame([$this->ana->id => 'Ana Oficina', $this->beto->id => 'Beto Oficina'], $opciones);

        $this->entrarALaLista($usuario);
        $filtro = Livewire::test(Casos::class)->instance()->getTable()->getFilter('creado_por');
        $this->assertSame([$this->ana->id => 'Ana Oficina', $this->beto->id => 'Beto Oficina'], $filtro->getOptions());
    }

    public function test_doc40_ca05_un_creador_de_otro_componente_no_se_puede_filtrar(): void
    {
        $ajeno = User::factory()->create(['name' => 'Zoe Básica']);
        $this->caso($this->ana);
        $this->caso($ajeno, [], $this->basica);
        $usuario = $this->usuario();

        $mensaje = fn (int $id): string => $this->actingAs($usuario)->get(route('admin.turnos.cctv.reporte', ['creador' => $id]))
            ->assertSessionHasErrors('creador')->baseResponse->getSession()->get('errors')->first('creador');
        $this->assertSame($mensaje(999999), $mensaje($ajeno->id));

        // Otra dependencia: tampoco puede filtrar por la persona de la primera.
        $otra = Dependencia::factory()->create();
        $otroComponente = Componente::factory()->create(['dependencia_id' => $otra->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->actingAs($this->usuario(RolDependencia::Coordinacion, $otroComponente, $otra))
            ->get(route('admin.turnos.cctv.reporte', ['creador' => $this->ana->id]))
            ->assertSessionHasErrors('creador');
    }

    public function test_doc40_ca06_una_opcion_invalida_da_error_en_pantalla_excel_y_zip(): void
    {
        $this->caso($this->ana);
        $sinCasos = User::factory()->create();
        $usuario = $this->usuario();

        foreach (['abc', '999999', (string) $sinCasos->id] as $valor) {
            foreach (['reporte', 'exportar', 'imagenes'] as $ruta) {
                $this->actingAs($usuario)->get(route("admin.turnos.cctv.{$ruta}", ['creador' => $valor]))
                    ->assertSessionHasErrors('creador');
            }
        }
    }

    public function test_doc40_ca07_casos_sin_creador(): void
    {
        $this->caso($this->ana, ['numero' => 7]);
        $usuario = $this->usuario();

        $this->assertArrayNotHasKey('sin', $this->actingAs($usuario)->get(route('admin.turnos.cctv.reporte'))->viewData('opcionesCreador'));
        $this->actingAs($usuario)->get(route('admin.turnos.cctv.reporte', ['creador' => 'sin']))->assertSessionHasErrors('creador');

        $this->caso(null, ['numero' => 8]);
        $opciones = $this->actingAs($usuario)->get(route('admin.turnos.cctv.reporte'))->viewData('opcionesCreador');
        $this->assertSame('Sin usuario (cuenta eliminada)', $opciones['sin']);
        $this->assertSame('sin', array_key_last($opciones));
        $this->assertSame(1, $this->total($usuario, ['creador' => 'sin']));

        $texto = $this->excel($usuario, ['creador' => 'sin']);
        $this->assertStringContainsString('CCTV-008', $texto);
        $this->assertStringNotContainsString('CCTV-007', $texto);
        $this->assertStringContainsString('Registró: sin usuario', $texto);
    }

    public function test_doc40_ca08_se_combina_con_los_otros_filtros(): void
    {
        $this->caso($this->ana, ['numero' => 7, 'entidad' => 'policia', 'comuna' => 10, 'descripcion' => 'Riña']);
        $this->caso($this->ana, ['numero' => 8, 'entidad' => 'camaras', 'comuna' => 1]);
        $this->caso($this->beto, ['numero' => 9, 'entidad' => 'policia', 'comuna' => 10, 'descripcion' => 'Riña']);
        $this->caso($this->ana, ['numero' => 10, 'entidad' => 'policia', 'comuna' => 10, 'descripcion' => 'Riña', 'requerido_at' => now()->subMonths(2)]);
        $usuario = $this->usuario();

        $texto = $this->excel($usuario, ['creador' => $this->ana->id, 'entidad' => 'policia', 'comuna' => '10', 'q' => 'Riña', 'estado' => CasoCctv::ABIERTO]);
        $this->assertStringContainsString('CCTV-007', $texto);
        foreach (['CCTV-008', 'CCTV-009', 'CCTV-010'] as $fuera) {
            $this->assertStringNotContainsString($fuera, $texto);
        }
        $this->assertSame(1, $this->total($usuario, ['creador' => $this->ana->id, 'entidad' => 'policia']));
        $this->assertSame(2, $this->total($usuario, ['creador' => $this->ana->id]));
    }

    public function test_doc40_ca09_los_anulados_siguen_fuera_de_las_cifras(): void
    {
        $this->caso($this->ana, ['numero' => 7]);
        $this->caso($this->ana, ['numero' => 8, 'estado' => CasoCctv::ANULADO]);
        $usuario = $this->usuario();

        $this->assertSame(1, $this->total($usuario, ['creador' => $this->ana->id]));
        $this->assertSame(0, $this->total($usuario, ['creador' => $this->ana->id, 'estado' => CasoCctv::ANULADO]));
        $texto = $this->excel($usuario, ['creador' => $this->ana->id, 'estado' => CasoCctv::ANULADO]);
        $this->assertStringContainsString('CCTV-008', $texto);
        $this->assertStringNotContainsString('CCTV-007', $texto);
    }

    public function test_doc40_ca10_la_lista_filtra_por_quien_registro(): void
    {
        $deAna = $this->caso($this->ana);
        $deBeto = $this->caso($this->beto);
        $sinUsuario = $this->caso(null);
        $ajeno = $this->caso($this->ana, [], $this->basica);
        $this->entrarALaLista($this->usuario());

        Livewire::test(Casos::class)
            ->filterTable('creado_por', (string) $this->ana->id)
            ->assertCanSeeTableRecords([$deAna])->assertCanNotSeeTableRecords([$deBeto, $sinUsuario, $ajeno])
            ->removeTableFilters()
            ->filterTable('creado_por', 'sin')
            ->assertCanSeeTableRecords([$sinUsuario])->assertCanNotSeeTableRecords([$deAna, $deBeto])
            ->removeTableFilters()
            ->filterTable('creado_por', (string) $this->ana->id)
            ->assertCanNotSeeTableRecords([$ajeno]);
    }

    public function test_doc40_ca11_sin_filtro_todo_sigue_igual(): void
    {
        $this->caso($this->ana, ['numero' => 7]);
        $this->caso(null, ['numero' => 8]);
        $usuario = $this->usuario();

        $this->assertSame(2, $this->total($usuario));
        $texto = $this->excel($usuario);
        $this->assertStringContainsString('CCTV-007', $texto);
        $this->assertStringContainsString('CCTV-008', $texto);
        $this->assertStringNotContainsString('Registró:', $texto);

        $this->entrarALaLista($usuario);
        Livewire::test(Casos::class)->assertCountTableRecords(2);

        $this->actingAs($this->usuario(RolDependencia::Lectura))->get(route('admin.turnos.cctv.reporte'))->assertForbidden();
    }
}
