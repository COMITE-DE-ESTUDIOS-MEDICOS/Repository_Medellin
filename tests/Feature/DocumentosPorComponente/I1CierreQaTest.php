<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Models\Carpeta;
use App\Models\CasoCctv;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\GrupoCustodia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** QA: verificación del cierre de I-1 (sondas de borde de GrupoCustodia::cctvDe). */
class I1CierreQaTest extends TestCase
{
    use RefreshDatabase;

    private function escenario(array $modulosBasica): array
    {
        $dep = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $basica = Componente::factory()->create(['dependencia_id' => $dep->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => $modulosBasica]);
        $viejo = GrupoCustodia::withoutGlobalScopes()->find(DB::table('grupos_custodia')->insertGetId([
            'dependencia_id' => $dep->id, 'nombre' => CasoCctv::GRUPO_CUSTODIA, 'created_at' => now(), 'updated_at' => now(),
        ]));

        return [$dep, $calle, $basica, $viejo];
    }

    public function test_sonda_real_solo_calle_con_documentos_adopta_y_basica_crea_el_suyo(): void
    {
        [$dep, $calle, $basica, $viejo] = $this->escenario([]);
        $this->assertTrue($calle->tieneModulo('documentos'));
        $this->assertFalse($basica->tieneModulo('documentos'));

        $this->assertSame($viejo->id, GrupoCustodia::cctvDe($calle)->id);
        $this->assertNotSame($viejo->id, GrupoCustodia::cctvDe($basica)->id);
        $this->assertSame(2, GrupoCustodia::withoutGlobalScopes()->where('nombre', CasoCctv::GRUPO_CUSTODIA)->count());
    }

    public function test_sonda_carpeta_de_basica_ya_sobre_el_grupo_anterior_lo_adopta(): void
    {
        [$dep, $calle, $basica, $viejo] = $this->escenario(['documentos']);
        Carpeta::withoutGlobalScopes()->create(['dependencia_id' => $dep->id, 'componente_id' => $basica->id, 'nombre' => 'Seguridad CCTV · Básica', 'grupo_custodia_id' => $viejo->id]);

        $this->assertSame($viejo->id, GrupoCustodia::cctvDe($basica)->id, 'Legado: Básica conserva el grupo que ya custodiaba su carpeta (comparte con Calle).');
    }
}
