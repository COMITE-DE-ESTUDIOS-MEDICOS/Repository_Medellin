<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Dependencia;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * DOC-37 (CLI-26, CA-17): la auditoría anterior sin componente se ve solo mientras el dato no es obligatorio.
 * Pendiente en CLI-29 (necesita el dato obligatorio): otro componente con Documentos no ve nada viejo de Calle,
 * y sí ve la de sus propios documentos y enlaces.
 */
class AuditoriaViejaTest extends TestCase
{
    use RefreshDatabase;

    private function fila(Dependencia $dep, string $descripcion, ?int $componente): void
    {
        DB::table('auditorias')->insert([
            'dependencia_id' => $dep->id, 'componente_id' => $componente, 'accion' => 'documento.creado',
            'descripcion' => $descripcion, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function mantenimiento(bool $activo): MaintenanceMode
    {
        return new class($activo) implements MaintenanceMode
        {
            public function __construct(private bool $activo) {}

            public function activate(array $payload): void {}

            public function deactivate(): void {}

            public function active(): bool
            {
                return $this->activo;
            }

            public function data(): array
            {
                return [];
            }
        };
    }

    public function test_doc37_ca17_coordinacion_de_calle_ve_lo_mismo_antes_y_despues_de_llenar(): void
    {
        $dep = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $dep->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $this->fila($dep, 'Vieja sin componente', null);
        $this->fila($dep, 'De Calle', $calle->id);
        $this->fila($dep, 'De Básica', $basica->id);

        // Algo pendiente en Documentos, para que el llenado corra (la auditoría sola no cuenta).
        $carpeta = Carpeta::factory()->create(['dependencia_id' => $dep->id, 'componente_id' => $calle->id]);
        DB::table('carpetas')->where('id', $carpeta->id)->update(['componente_id' => null]);

        $coordCalle = $this->usuarioCon(RolDependencia::Coordinacion, $dep, $calle);
        $coordBasica = $this->usuarioCon(RolDependencia::Coordinacion, $dep, $basica);

        $this->actingAs($coordCalle)->get(route('auditoria.index'))->assertOk()
            ->assertSee('Vieja sin componente')->assertSee('De Calle')->assertDontSee('De Básica');
        // En la ventana, el componente sin Documentos no ve lo viejo de Calle.
        $this->actingAs($coordBasica)->get(route('auditoria.index'))->assertOk()
            ->assertSee('De Básica')->assertDontSee('Vieja sin componente')->assertDontSee('De Calle');

        $this->app->instance(MaintenanceMode::class, $this->mantenimiento(true));
        Artisan::call('documentos:asignar-componente', ['--aplicar' => true]);
        $this->assertSame(0, DB::table('auditorias')->whereNull('componente_id')->count());
        $this->app->instance(MaintenanceMode::class, $this->mantenimiento(false));

        $this->actingAs($coordCalle)->get(route('auditoria.index'))->assertOk()
            ->assertSee('Vieja sin componente')->assertSee('De Calle')->assertDontSee('De Básica');
        $this->actingAs($coordBasica)->get(route('auditoria.index'))->assertOk()
            ->assertSee('De Básica')->assertDontSee('Vieja sin componente')->assertDontSee('De Calle');
    }
}
