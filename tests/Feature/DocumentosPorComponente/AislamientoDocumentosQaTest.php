<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Enums\RolDependencia;
use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sondeos de QA para CLI-20 (rutas y bordes que AislamientoDocumentosTest no cubre). */
class AislamientoDocumentosQaTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dep;

    private Componente $calle;

    private Componente $basica;

    private Carpeta $cAjena;

    private Documento $dAjeno;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('repositorio.disco'));
        $this->dep = Dependencia::factory()->create();
        $this->calle = Componente::factory()->create(['dependencia_id' => $this->dep->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dep->id, 'nombre' => 'Basica', 'slug' => 'basica']);
        $this->cAjena = Carpeta::factory()->create(['dependencia_id' => $this->dep->id, 'componente_id' => $this->basica->id, 'nombre' => 'Carpeta Secreta Basica']);
        $this->dAjeno = Documento::factory()->en($this->cAjena)->create(['nombre' => 'Doc Secreto Basica']);
        DocumentoVersion::factory()->conArchivoEnDisco('x')->create(['documento_id' => $this->dAjeno->id]);
    }

    public function test_qa_selectores_de_carpeta_en_formularios_no_listan_las_de_otro_componente(): void
    {
        $c = Carpeta::factory()->create(['dependencia_id' => $this->dep->id, 'componente_id' => $this->calle->id, 'nombre' => 'Carpeta de Calle']);
        $d = Documento::factory()->en($c)->create(['nombre' => 'Doc Calle']);
        $u = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $this->actingAs($u);
        foreach ([route('documentos.create'), route('documentos.edit', $d), route('carpetas.create'), route('carpetas.edit', $c),
            route('documentos.create', ['carpeta' => $this->cAjena->uuid]), route('carpetas.create', ['carpeta' => $this->cAjena->uuid]),
            route('documentos.show', $d), route('admin.enlaces.create')] as $url) {
            $r = $this->get($url);
            $this->assertContains($r->getStatusCode(), [200, 403], $url);
            if ($r->getStatusCode() === 200) {
                $r->assertDontSee('Carpeta Secreta Basica');
                $r->assertDontSee('Doc Secreto Basica');
            }
        }
    }

    public function test_qa_no_se_puede_forzar_componente_por_la_peticion(): void
    {
        $c = Carpeta::factory()->create(['dependencia_id' => $this->dep->id, 'componente_id' => $this->calle->id]);
        $d = Documento::factory()->en($c)->create();
        $u = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $this->actingAs($u);
        $this->put(route('documentos.update', $d), ['nombre' => 'n', 'componente_id' => $this->basica->id]);
        $this->assertSame($this->calle->id, $d->fresh()->componente_id);
        $this->put(route('carpetas.update', $c), ['nombre' => 'n', 'componente_id' => $this->basica->id]);
        $this->assertSame($this->calle->id, $c->fresh()->componente_id);
        $this->post(route('carpetas.store'), ['nombre' => 'nueva', 'componente_id' => $this->basica->id]);
        $this->assertSame($this->calle->id, Carpeta::withoutGlobalScopes()->where('nombre', 'nueva')->value('componente_id'));
    }

    public function test_qa_mover_una_carpeta_de_calle_dentro_de_otra_de_calle_no_rompe(): void
    {
        $a = Carpeta::factory()->create(['dependencia_id' => $this->dep->id, 'componente_id' => $this->calle->id]);
        $b = Carpeta::factory()->create(['dependencia_id' => $this->dep->id, 'componente_id' => $this->calle->id]);
        $u = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $this->actingAs($u)->put(route('carpetas.update', $a), ['nombre' => 'a', 'carpeta_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $a->fresh()->carpeta_id);
    }

    public function test_qa_componente_sin_documentos_no_alcanza_nada(): void
    {
        $otro = Componente::factory()->sinModulos()->create(['dependencia_id' => $this->dep->id, 'nombre' => 'Otro', 'slug' => 'otro']);
        $u = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $otro);
        $this->actingAs($u);
        $this->get(route('documentos.show', $this->dAjeno))->assertNotFound();
        $this->get(route('documentos.index'))->assertStatus(403);
        $this->get(route('documentos.descargar', $this->dAjeno))->assertNotFound();
    }

    public function test_qa_peticiones_raras_no_dan_500(): void
    {
        $c = Carpeta::factory()->create(['dependencia_id' => $this->dep->id, 'componente_id' => $this->calle->id]);
        $d = Documento::factory()->en($c)->create();
        $u = $this->usuarioCon(RolDependencia::Coordinacion, $this->dep, $this->calle);
        $this->actingAs($u);
        foreach (['abc', '999999', [$this->cAjena->id], (string) $this->cAjena->id, 0, -1] as $destino) {
            foreach (['copiar', 'mover'] as $accion) {
                $this->assertLessThan(500, $this->post(route('documentos.lote'), ['accion' => $accion, 'documentos' => [$d->uuid], 'destino' => $destino])->getStatusCode());
            }
            $this->assertLessThan(500, $this->post(route('documentos.copiar', $d), ['carpeta_id' => $destino])->getStatusCode());
            $this->assertLessThan(500, $this->post(route('carpetas.copiar', $c), ['carpeta_id' => $destino])->getStatusCode());
            $this->assertLessThan(500, $this->put(route('carpetas.update', $c), ['nombre' => 'x', 'carpeta_id' => $destino])->getStatusCode());
        }
        $this->assertSame(1, Carpeta::withoutGlobalScopes()->where('componente_id', $this->calle->id)->count());
        $this->assertSame(1, Documento::withoutGlobalScopes()->where('componente_id', $this->calle->id)->count());
    }
}
