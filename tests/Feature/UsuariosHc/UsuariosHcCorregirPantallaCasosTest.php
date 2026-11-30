<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\User;
use App\Models\UsuarioHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DOC-26 (UHC-13): casos del QA de la pantalla de corregir. Las 01 a 04 fueron hallazgos ya corregidos; las demás
 * dejan constancia de lo revisado.
 */
class UsuariosHcCorregirPantallaCasosTest extends TestCase
{
    use RefreshDatabase;

    private Componente $basica;

    private User $editor;

    private UsuarioHc $ficha;

    protected function setUp(): void
    {
        parent::setUp();

        $dependencia = Dependencia::factory()->create();
        $this->basica = Componente::factory()->create(['dependencia_id' => $dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc']]);
        $this->editor = $this->usuarioCon(RolDependencia::Edicion, $dependencia, $this->basica);
        $this->ficha = UsuarioHc::factory()->en($this->basica)->create([
            'numero_documento' => '1001', 'numero_ficha' => 'F-120', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Gómez',
        ]);
    }

    private function datos(array $cambios = []): array
    {
        $f = $this->ficha->fresh();

        return $cambios + [
            'tipo_documento' => $f->tipo_documento, 'numero_documento' => $f->numero_documento, 'numero_ficha' => $f->numero_ficha,
            'primer_nombre' => $f->primer_nombre, 'primer_apellido' => $f->primer_apellido,
            'estado_vital' => $f->estado_vital, 'revision' => $f->revision, 'motivo' => 'Prueba',
        ];
    }

    /** Envía y vuelve a la pantalla de corregir, como lo haría el navegador. */
    private function enviarYVolver(array $datos): string
    {
        $this->actingAs($this->editor)->from(route('usuarios-hc.edit', $this->ficha))
            ->put(route('usuarios-hc.update', $this->ficha), $datos)
            ->assertRedirect(route('usuarios-hc.edit', $this->ficha));

        return $this->actingAs($this->editor)->get(route('usuarios-hc.edit', $this->ficha))->assertOk()->getContent();
    }

    /**
     * Caso del QA (corregido): el aviso salía tres veces (recuadro, lista «Revisa los siguientes puntos»
     * del layout y toast). La pantalla lo declara en @section('errores_propios') y sale solo en el recuadro.
     */
    public function test_doc26_ca15_el_aviso_de_revision_sale_una_sola_vez(): void
    {
        $vieja = $this->ficha->revision;
        $this->ficha->forceFill(['revision' => $vieja + 1])->saveQuietly();

        $html = $this->enviarYVolver($this->datos(['revision' => $vieja, 'primer_nombre' => 'Beatriz']));

        $this->assertSame(1, substr_count($html, 'Otra persona cambió esta ficha mientras la editabas'),
            'El mismo aviso de revisión aparece varias veces en la pantalla (banner, lista del layout y toast).');
    }

    /**
     * Caso del QA (corregido): el recuadro decía «Otra persona cambió esta ficha» con cualquier error de
     * la revisión. Ahora el título es general y el mensaje del servidor dice qué pasó.
     */
    public function test_doc26_ca15_una_revision_que_falta_no_se_presenta_como_cambio_de_otra_persona(): void
    {
        $datos = $this->datos();
        unset($datos['revision']);

        $html = $this->enviarYVolver($datos);

        $this->assertStringNotContainsString('Otra persona cambió esta ficha', $html,
            'Un error de revisión que no es de conflicto muestra el banner de «otra persona cambió la ficha».');
        $this->assertStringContainsString('El formulario llegó incompleto', $html);
        $this->assertStringContainsString('Recargar la ficha', $html);
    }

    /** Caso del QA (corregido): una revisión que no es un número mostraba «El campo revision…». */
    public function test_doc26_ca15_el_error_de_revision_no_muestra_el_nombre_tecnico_del_campo(): void
    {
        $html = $this->enviarYVolver($this->datos(['revision' => 'abc']));

        $this->assertStringNotContainsString('El campo revision', $html);
        $this->assertStringContainsString('El formulario llegó incompleto', $html);
    }

    /** Caso del QA (corregido): el error del motivo queda enlazado al campo (aria-invalid y aria-describedby). */
    public function test_doc26_ca14_el_motivo_con_error_queda_marcado_como_no_valido(): void
    {
        // Con un cambio: sin cambios el servidor no pide motivo (dice «No cambiaste ningún dato»).
        $html = $this->enviarYVolver($this->datos(['primer_nombre' => 'Beatriz', 'motivo' => '   ']));

        $this->assertMatchesRegularExpression('/<textarea id="motivo"[^>]*aria-invalid="true"/', $html);
        $this->assertMatchesRegularExpression('/<textarea id="motivo"[^>]*aria-describedby="motivo-ayuda\s+motivo-error\s*"/', $html);
        $this->assertStringContainsString('id="motivo-error"', $html);
    }

    /** Debe pasar: el tipo retirado sigue seleccionado y con su texto tras un error de validación (CA-18). */
    public function test_doc26_ca18_tipo_retirado_sigue_seleccionado_tras_un_error(): void
    {
        config(['repositorio.usuarios_hc.tipos_documento.retiradas' => ['PAS']]);
        $this->ficha->forceFill(['tipo_documento' => 'PAS', 'tipo_documento_texto' => 'Pasaporte'])->save();

        $html = $this->enviarYVolver($this->datos(['primer_nombre' => '']));

        $this->assertMatchesRegularExpression('/<option value="PAS"[^>]*selected[^>]*>Pasaporte \(retirada\)<\/option>/', $html);
    }

    /** Debe pasar: con «Sin documento» tras un error, el número sigue oculto y deshabilitado (y vacío). */
    public function test_doc26_ca14_sin_documento_sigue_oculto_tras_un_error(): void
    {
        $html = $this->enviarYVolver($this->datos(['tipo_documento' => 'SD', 'numero_documento' => '', 'primer_nombre' => '']));

        $this->assertStringContainsString('<div data-numero-documento class="hidden">', $html);
        $this->assertMatchesRegularExpression('/<input id="numero_documento"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input id="numero_documento"[^>]*value="1001"/', $html);
    }

    /**
     * Debe pasar: con «Viva», la fecha que llegara al servidor se borra igual. Lo que guarda el
     * servidor no depende de que el campo viaje o no (CA-14, §5).
     */
    public function test_doc26_ca14_viva_borra_la_fecha_aunque_llegue(): void
    {
        $this->ficha->forceFill(['estado_vital' => UsuarioHc::FALLECIDA, 'fecha_fallecimiento' => '2026-03-04'])->save();

        $this->actingAs($this->editor)->from(route('usuarios-hc.edit', $this->ficha))
            ->put(route('usuarios-hc.update', $this->ficha), $this->datos(['estado_vital' => UsuarioHc::VIVA, 'fecha_fallecimiento' => '2026-05-05']))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->ficha->fresh()->fecha_fallecimiento);
    }
}
