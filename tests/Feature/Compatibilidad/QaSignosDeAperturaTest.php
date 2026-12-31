<?php

namespace Tests\Feature\Compatibilidad;

use App\Enums\RolDependencia;
use App\Models\Dependencia;
use App\Models\Documento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QA DOC-39 (CMP-06, CA-02): `unaccent` convierte «¡» en «!», que es el carácter de escape de la
 * búsqueda de documentos. Lo tecleado deja de buscarse como texto.
 */
class QaSignosDeAperturaTest extends TestCase
{
    use RefreshDatabase;

    public function test_ca02_el_signo_de_apertura_se_busca_como_texto(): void
    {
        $dependencia = Dependencia::factory()->create();
        foreach (['¡Atención! comité', 'Avance del 50% logrado', 'Acta corriente'] as $nombre) {
            Documento::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => $nombre, 'descripcion' => null]);
        }
        $this->actingAs($this->usuarioCon(RolDependencia::Lectura, $dependencia));

        $encuentra = fn (string $q) => $this->get(route('documentos.index', ['q' => $q]))->assertOk()
            ->viewData('documentos')->pluck('nombre')->all();

        $this->assertSame(['¡Atención! comité'], $encuentra('¡'), 'Buscar «¡»');
        $this->assertSame([], $encuentra('50¡'), 'Buscar «50¡»');
    }
}
