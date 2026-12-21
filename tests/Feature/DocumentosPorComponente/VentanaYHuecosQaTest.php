<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\EnlaceCarga;
use App\Models\GrupoCustodia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * QA de CLI-19/20: confirma que las rutas de enlaces y grupos de otro componente no existen
 * por su dirección, aunque CLI-21 y CLI-24 aún no se hayan construido.
 */
class VentanaYHuecosQaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Rutas de enlaces y grupos (tareas CLI-21/24 aún no hechas): el filtro del modelo de CLI-19 ya las cubre
     * por dirección directa. Esta prueba lo confirma (debe PASAR) y avisa si alguien lo quita.
     */
    public function test_doc37_ca08_qa_enlaces_y_grupos_de_otro_componente_no_existen_por_su_direccion(): void
    {
        Storage::fake(config('repositorio.disco'));
        $dep = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $basica = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Básica', 'slug' => 'basica']);
        $carpetaAjena = Carpeta::factory()->create(['dependencia_id' => $dep->id, 'componente_id' => $basica->id, 'nombre' => 'Carpeta oculta de Básica']);
        $enlace = EnlaceCarga::factory()->hacia($carpetaAjena)->create(['proposito' => 'Propósito secreto de Básica']);
        $grupo = GrupoCustodia::withoutGlobalScopes()->create(['dependencia_id' => $dep->id, 'componente_id' => $basica->id, 'nombre' => 'Grupo secreto de Básica']);

        $this->actingAs($this->usuarioCon(RolDependencia::Coordinacion, $dep, $calle));

        $this->patch(route('admin.enlaces.revocar', $enlace))->assertNotFound();
        $this->patch(route('admin.enlaces.fecha-envio', $enlace), ['fecha_envio' => now()->format('Y-m-d\TH:i')])->assertNotFound();
        $this->put(route('admin.custodia.update', $grupo), ['nombre' => 'Tomado'])->assertNotFound();
        $this->get(route('admin.enlaces.index'))->assertDontSee('Propósito secreto de Básica');
        $this->get(route('admin.custodia.index'))->assertDontSee('Grupo secreto de Básica');
        $this->assertTrue($enlace->fresh()->activo);
    }
}
