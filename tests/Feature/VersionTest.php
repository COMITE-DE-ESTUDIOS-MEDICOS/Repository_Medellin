<?php

namespace Tests\Feature;

use App\Enums\RolDependencia;
use App\Models\Aviso;
use App\Models\Dependencia;
use App\Services\Avisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** DOC-38: el número de versión sale del CHANGELOG.md y el aviso dice qué pasó. */
class VersionTest extends TestCase
{
    use RefreshDatabase;

    private array $archivos = [];

    protected function tearDown(): void
    {
        foreach ($this->archivos as $archivo) {
            @unlink($archivo);
        }

        parent::tearDown();
    }

    private function changelog(string $secciones, string $sinPublicar = "- Algo nuevo.\n- Otra cosa."): string
    {
        return "# Cambios\n\nIntroducción.\n\n## Sin publicar\n\n{$sinPublicar}\n\n{$secciones}\n";
    }

    private function tmp(string $contenido): string
    {
        return $this->archivos[] = tap(tempnam(sys_get_temp_dir(), 'chg'), fn ($ruta) => file_put_contents($ruta, $contenido));
    }

    public function test_doc38_ca01_la_version_es_la_primera_seccion_con_numero_y_anuncia_solo_esa(): void
    {
        Notification::fake();
        $this->usuarioCon(RolDependencia::Lectura, Dependencia::factory()->create());
        $changelog = $this->changelog("## v2.7\n\n- Lo de la 2.7.\n\n## v2.6\n\n- Lo de la 2.6.");
        $avisos = app(Avisos::class);

        $this->assertSame('v2.7', $avisos->versionDe($changelog));

        $aviso = $avisos->anunciarVersion('v2.7', $changelog);
        $this->assertSame('Lo de la 2.7.', $aviso->mensaje);

        // El CHANGELOG.md real de este proyecto también tiene una versión.
        $this->assertMatchesRegularExpression('/^v\d+\.\d+$/', $avisos->versionDe(file_get_contents(base_path('CHANGELOG.md'))));
    }

    public function test_doc38_ca02_pruebas_muestra_la_que_viene_con_beta(): void
    {
        $avisos = app(Avisos::class);
        $produccion = $this->changelog("## v2.6\n\n- Algo.");

        $this->assertSame('v2.7-beta.5', $avisos->versionDePruebas($produccion, $produccion, 5));
        $this->assertSame('v2.8-beta.2', $avisos->versionDePruebas($this->changelog("## v2.8\n\n- Algo.\n\n## v2.6\n\n- Algo."), $produccion, 2));
        // La propia menor que la de producción (eduDev sin traer main): la siguiente a producción.
        $this->assertSame('v2.7-beta.1', $avisos->versionDePruebas($this->changelog("## v2.5\n\n- Algo."), $produccion, 1));
        $this->assertNull($avisos->versionDePruebas($produccion, 'sin secciones', 1));

        $this->artisan('version:calcular', ['--produccion' => $this->tmp($produccion), '--k' => 5, '--changelog' => $this->tmp($produccion)])
            ->expectsOutput('v2.7-beta.5')->assertExitCode(0);
    }

    public function test_doc38_ca03_los_numeros_se_comparan_como_numeros(): void
    {
        $avisos = app(Avisos::class);

        $this->assertSame('v2.10', $avisos->versionDe($this->changelog("## v2.10\n\n- A.\n\n## v2.9\n\n- B.")));
        $this->assertSame('v2.10-beta.1', $avisos->versionDePruebas($this->changelog('## v2.9'), $this->changelog('## v2.9'), 1));

        Aviso::create(['titulo' => 'a', 'mensaje' => 'a', 'version' => 'v2.9']);
        Aviso::create(['titulo' => 'b', 'mensaje' => 'b', 'version' => 'v2.10']);
        Aviso::create(['titulo' => 'c', 'mensaje' => 'c', 'version' => 'v2.8']);
        $this->assertSame('v2.10', $avisos->ultimaAnunciada());
    }

    public function test_doc38_ca05_menu_manual_pdf_y_aviso_muestran_el_mismo_numero(): void
    {
        Notification::fake();
        config(['app.version' => 'v2.7']);
        $usuario = $this->usuarioCon(RolDependencia::Lectura, Dependencia::factory()->create());

        $this->actingAs($usuario)->get(route('documentos.index'))->assertSee('v2.7');
        $this->actingAs($usuario)->get(route('manual'))->assertSee('Versión v2.7');
        $this->assertStringContainsString('Versión v2.7', view('manual.pdf')->render());

        $aviso = app(Avisos::class)->anunciarVersion('v2.7', $this->changelog("## v2.7\n\n- Algo."));
        $this->assertSame('Documenta se actualizó a v2.7', $aviso->titulo);
    }

    public function test_doc38_ca06_se_anuncia_una_sola_vez_y_la_beta_no(): void
    {
        Notification::fake();
        $this->usuarioCon(RolDependencia::Lectura, Dependencia::factory()->create());
        $archivo = $this->tmp($this->changelog("## v2.7\n\n- Algo.", ''));

        config(['app.version' => 'v2.7-beta.3']);
        $this->artisan('avisos:version', ['--changelog' => $archivo])
            ->expectsOutput('v2.7-beta.3 no se anuncia: solo se anuncian las versiones de producción.')->assertExitCode(0);
        $this->assertSame(0, Aviso::count());

        config(['app.version' => 'v2.7']);
        $this->artisan('avisos:version', ['--changelog' => $archivo])->expectsOutput('v2.7 se anunció a 1 personas.')->assertExitCode(0);
        // Se le agrega texto a la sección: no se vuelve a anunciar.
        file_put_contents($archivo, $this->changelog("## v2.7\n\n- Algo.\n- Más.", ''));
        $this->artisan('avisos:version', ['--changelog' => $archivo])
            ->expectsOutput('v2.7 ya se había anunciado. Este despliegue no trae una versión nueva.')->assertExitCode(0);
        $this->assertSame(1, Aviso::count());
    }

    public function test_doc38_ca07_advierte_cuantas_siguen_sin_publicar(): void
    {
        $avisos = app(Avisos::class);
        $siete = collect(range(1, 7))->map(fn ($i) => "- Novedad {$i}.")->join("\n");

        $this->assertSame(7, $avisos->sinPublicar($this->changelog('## v2.6', "{$siete}")));
        $this->assertSame(1, $avisos->sinPublicar($this->changelog('## v2.6', "Subtítulo (se publica luego):\n\n- **Una.**")));
        $this->assertSame(0, $avisos->sinPublicar($this->changelog('## v2.6', '')));
        $this->assertSame(0, $avisos->sinPublicar("# Cambios\n\n## v2.6\n\n- Algo."));

        Notification::fake();
        $this->usuarioCon(RolDependencia::Lectura, Dependencia::factory()->create());
        config(['app.version' => 'v2.6']);

        $this->artisan('avisos:version', ['--changelog' => $this->tmp($this->changelog("## v2.6\n\n- Algo.", $siete))])
            ->expectsOutput('::warning::7 novedades siguen en «Sin publicar» y no se anunciaron.')
            ->expectsOutput('v2.6 se anunció a 1 personas.')->assertExitCode(0);

        $this->artisan('avisos:version', ['--changelog' => $this->tmp($this->changelog("## v2.6\n\n- Algo.", '- Una sola.'))])
            ->expectsOutput('::warning::1 novedad sigue en «Sin publicar» y no se anunciaron.')
            ->expectsOutput('v2.6 ya se había anunciado. Este despliegue no trae una versión nueva.')->assertExitCode(0);

        // Sin viñetas pendientes no hay advertencia (ni en pruebas).
        $this->artisan('avisos:version', ['--changelog' => $this->tmp($this->changelog("## v2.6\n\n- Algo.", ''))])
            ->doesntExpectOutputToContain('::warning::')->assertExitCode(0);
        config(['app.version' => 'v2.7-beta.1']);
        $this->artisan('avisos:version', ['--changelog' => $this->tmp($this->changelog('## v2.6', $siete))])
            ->doesntExpectOutputToContain('::warning::')->assertExitCode(0);
    }

    public function test_doc38_ca08_sin_numero_o_menor_que_la_ultima_dice_la_causa(): void
    {
        // Una base sin avisos no falla.
        $this->artisan('version:calcular', ['--changelog' => $this->tmp($this->changelog('## v2.6'))])
            ->expectsOutput('v2.6')->assertExitCode(0);

        $this->artisan('version:calcular', ['--changelog' => $this->tmp("# Cambios\n\n## Sin publicar\n\n- Algo.")])
            ->expectsOutput('CHANGELOG.md no tiene ninguna sección con número (## vN.N).')->assertExitCode(1);

        Aviso::create(['titulo' => 'a', 'mensaje' => 'a', 'version' => 'v2.7']);
        $this->artisan('version:calcular', ['--changelog' => $this->tmp($this->changelog('## v2.6'))])
            ->expectsOutput('La primera sección de CHANGELOG.md (v2.6) es menor que la última anunciada (v2.7).')->assertExitCode(1);

        // Pruebas: el CHANGELOG.md de main ilegible o ausente.
        $this->artisan('version:calcular', ['--produccion' => '/no/existe.md', '--changelog' => $this->tmp($this->changelog('## v2.6'))])
            ->assertExitCode(1);

        // Sección vacía o ausente: el aviso no sale y falla.
        config(['app.version' => 'v2.8']);
        $this->artisan('avisos:version', ['--changelog' => $this->tmp($this->changelog("## v2.8\n\n## v2.7\n\n- Algo."))])
            ->expectsOutput('La sección v2.8 de CHANGELOG.md no existe o está vacía: no hay qué anunciar.')->assertExitCode(1);
    }

    public function test_doc38_ca09_si_el_envio_falla_no_queda_como_anunciada(): void
    {
        $this->usuarioCon(RolDependencia::Lectura, Dependencia::factory()->create());
        config(['app.version' => 'v2.7']);
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('Falló el envío.'));

        $this->artisan('avisos:version', ['--changelog' => $this->tmp($this->changelog("## v2.7\n\n- Algo.", ''))])
            ->expectsOutput('Falló el envío.')->assertExitCode(1);

        $this->assertSame(0, Aviso::count(), 'Si el reparto falla, el siguiente despliegue lo vuelve a intentar.');
    }
}
