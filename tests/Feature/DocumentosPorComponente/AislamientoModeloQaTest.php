<?php

namespace Tests\Feature\DocumentosPorComponente;

use App\Models\Carpeta;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Documento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** QA de CLI-19: pruebas que DEMUESTRAN un fallo del trait PerteneceAComponente (no corrigen la aplicación). */
class AislamientoModeloQaTest extends TestCase
{
    use RefreshDatabase;

    public function test_doc37_ca09_qa_un_documento_pendiente_no_puede_entrar_a_una_carpeta_de_otro_componente(): void
    {
        $dependencia = Dependencia::factory()->create();
        $calle = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Calle', 'slug' => 'calle']);
        $basica = Componente::factory()->sinModulos()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica']);

        $pendiente = Documento::factory()->create(['dependencia_id' => $dependencia->id]);
        DB::table('documentos')->where('id', $pendiente->id)->update(['componente_id' => null]);
        $pendiente->refresh();

        $deBasica = Carpeta::factory()->create(['dependencia_id' => $dependencia->id, 'componente_id' => $basica->id]);

        // Un documento sin componente movido a la carpeta de Básica: o se niega o toma el componente de la carpeta.
        try {
            $pendiente->update(['carpeta_id' => $deBasica->id]);
        } catch (HttpException) {
            $this->assertTrue(true);

            return;
        }

        $this->assertSame($basica->id, $pendiente->fresh()->componente_id, 'Queda sin componente dentro de una carpeta de Básica y lo ven todos.');
    }
}
