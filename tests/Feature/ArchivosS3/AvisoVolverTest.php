<?php

namespace Tests\Feature\ArchivosS3;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\Derivacion;
use App\Models\Documento;
use App\Models\User;
use App\Services\AlmacenamientoDocumentos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * DOC-39, CA-44: a dónde lleva «Volver» en el aviso de archivo que no se pudo abrir. Solo a una
 * página de este sitio de la que venga la persona; nunca a la dirección guardada en la sesión.
 */
class AvisoVolverTest extends TestCase
{
    use DiscoComoS3;
    use RefreshDatabase;

    private Documento $documento;

    private User $coordinador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usarDiscoComoS3();

        $dependencia = Dependencia::factory()->create();
        $this->coordinador = $this->usuarioCon(RolDependencia::Coordinacion, $dependencia);
        $this->documento = Documento::factory()->create(['dependencia_id' => $dependencia->id]);
        app(AlmacenamientoDocumentos::class)->guardarVersion($this->documento, $this->archivoPdf());

        $this->fallaAlLeerEnS3();
    }

    public function test_ca44_con_una_pagina_de_este_sitio_volver_lleva_alli(): void
    {
        $origen = url('/carpetas?buscar=acta&page=2');

        $this->assertVuelveA($origen, $this->pedir($origen));
    }

    public function test_ca44_sin_referer_va_al_inicio_y_no_a_la_descarga_guardada_en_la_sesion(): void
    {
        $anterior = route('admin.turnos.derivaciones.exportar');

        $respuesta = $this->actingAs($this->coordinador)
            ->withSession(['_previous' => ['url' => $anterior]])
            ->get(route('documentos.descargar', $this->documento));

        $this->assertVuelveA(route('inicio'), $respuesta);
        $respuesta->assertDontSee($anterior);
    }

    public function test_ca44_si_el_referer_es_la_direccion_actual_va_al_inicio(): void
    {
        $respuesta = $this->pedir(route('documentos.descargar', $this->documento));

        $this->assertVuelveA(route('inicio'), $respuesta);
    }

    public function test_ca44_un_referer_de_otro_sitio_no_se_usa(): void
    {
        $sitio = url('/');
        $ajenos = [
            'https://otro.example/pagina',
            $sitio.'.otro.example/pagina',
            $sitio.'@otro.example/pagina',
            preg_replace('/^http:/', 'https:', $sitio).'/carpetas',
        ];

        foreach ($ajenos as $ajeno) {
            $respuesta = $this->pedir($ajeno);

            $this->assertVuelveA(route('inicio'), $respuesta);
            $respuesta->assertDontSee($ajeno);
        }
    }

    public function test_ca44_sin_sesion_y_sin_referer_no_hay_enlace(): void
    {
        // El enlace firmado solo entrega archivos de una derivación.
        $dependencia = $this->documento->dependencia_id;
        Derivacion::create([
            'dependencia_id' => $dependencia,
            'componente_id' => Componente::factory()->create(['dependencia_id' => $dependencia])->id,
            'fecha_requerimiento' => now()->toDateString(), 'hora_requerimiento' => '10:00', 'entidad' => 'ICBF',
            'descripcion' => 'Traslado', 'ubicacion' => 'Castilla', 'estado' => Derivacion::PENDIENTE,
            'soporte_documento_id' => $this->documento->id,
        ]);
        $firmada = URL::temporarySignedRoute(
            'derivaciones.archivo', now()->addDay(), ['documento' => $this->documento->uuid],
        );

        foreach ([[], ['referer' => $firmada]] as $cabeceras) {
            $respuesta = $this->withSession(['_previous' => ['url' => route('admin.turnos.derivaciones.exportar')]])
                ->get($firmada, $cabeceras);

            $respuesta->assertStatus(503)->assertSee('Puedes cerrar esta pestaña.');
            $this->assertStringNotContainsString('<a ', $respuesta->getContent());
        }
    }

    public function test_ca44_volver_sale_del_marco_de_la_vista_previa(): void
    {
        $origen = route('inicio');

        $respuesta = $this->actingAs($this->coordinador)
            ->get(route('documentos.previsualizar', $this->documento), ['referer' => $origen]);

        $this->assertVuelveA($origen, $respuesta);
    }

    private function pedir(string $referer): TestResponse
    {
        return $this->actingAs($this->coordinador)
            ->get(route('documentos.descargar', $this->documento), ['referer' => $referer]);
    }

    private function assertVuelveA(string $destino, TestResponse $respuesta): void
    {
        $respuesta->assertStatus(503);
        $this->assertSame(1, preg_match_all('/<a href="([^"]*)" target="_top"/', $respuesta->getContent(), $enlaces));
        $this->assertSame($destino, html_entity_decode($enlaces[1][0]));
    }
}
