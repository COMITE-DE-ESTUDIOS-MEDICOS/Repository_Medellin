<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\User;
use App\Models\UsuarioHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** DOC-26 (UHC-13): la pantalla de corregir una ficha (CA-14, CA-15). */
class UsuariosHcCorregirPantallaTest extends TestCase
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

    private function abrir(): string
    {
        return $this->actingAs($this->editor)->get(route('usuarios-hc.edit', $this->ficha))->assertOk()->getContent();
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

    public function test_doc26_ca14_la_pantalla_trae_los_valores_actuales_y_el_motivo_obligatorio(): void
    {
        $html = $this->abrir();

        $this->assertStringContainsString('value="1001"', $html);
        $this->assertStringContainsString('value="F-120"', $html);
        $this->assertStringContainsString('value="Ana"', $html);
        $this->assertStringContainsString('Corregir la ficha de', $html);
        $this->assertStringContainsString('Motivo de la corrección', $html);
        $this->assertMatchesRegularExpression('/<textarea id="motivo"[^>]*required/', $html);
        $this->assertMatchesRegularExpression('/<textarea id="motivo"[^>]*maxlength="1000"/', $html);
        $this->assertStringContainsString('name="revision" value="'.$this->ficha->revision.'"', $html);
        $this->assertStringNotContainsString('Recargar la ficha', $html);
    }

    public function test_doc26_ca15_con_revision_vieja_se_ve_el_aviso_y_se_conserva_la_revision_enviada(): void
    {
        $vieja = $this->ficha->revision;
        $this->ficha->forceFill(['revision' => $vieja + 3])->saveQuietly();

        $this->actingAs($this->editor)->from(route('usuarios-hc.edit', $this->ficha))
            ->put(route('usuarios-hc.update', $this->ficha), $this->datos(['revision' => $vieja, 'primer_nombre' => 'Beatriz']))
            ->assertSessionHasErrors('revision')->assertRedirect(route('usuarios-hc.edit', $this->ficha));
        $html = $this->get(route('usuarios-hc.edit', $this->ficha))->assertOk()->getContent();

        $this->assertStringContainsString('Otra persona cambió esta ficha', $html);
        $this->assertStringContainsString('Recargar la ficha', $html);
        $this->assertStringContainsString('href="'.route('usuarios-hc.edit', $this->ficha).'"', $html);
        $this->assertStringContainsString('name="revision" value="'.$vieja.'"', $html);
    }

    public function test_doc26_ca14_la_fecha_de_fallecimiento_solo_se_ve_con_fallecida(): void
    {
        $viva = $this->abrir();
        $this->assertMatchesRegularExpression('/<div data-fecha-fallecimiento class="hidden">/', $viva);
        $this->assertMatchesRegularExpression('/<input id="fecha_fallecimiento"[^>]*disabled/', $viva);

        $this->ficha->forceFill(['estado_vital' => UsuarioHc::FALLECIDA, 'fecha_fallecimiento' => '2026-03-04'])->saveQuietly();
        $muerta = $this->abrir();
        $this->assertStringNotContainsString('<div data-fecha-fallecimiento class="hidden">', $muerta);
        $this->assertDoesNotMatchRegularExpression('/<input id="fecha_fallecimiento"[^>]*disabled/', $muerta);
        $this->assertStringContainsString('value="2026-03-04"', $muerta);
    }

    public function test_doc26_ca14_el_aviso_de_sin_cambios_se_ve_en_pantalla(): void
    {
        $this->actingAs($this->editor)->from(route('usuarios-hc.edit', $this->ficha))
            ->put(route('usuarios-hc.update', $this->ficha), $this->datos())
            ->assertRedirect(route('usuarios-hc.edit', $this->ficha));

        $this->get(route('usuarios-hc.edit', $this->ficha))->assertOk()->assertSee('No cambiaste ningún dato');
    }
}
