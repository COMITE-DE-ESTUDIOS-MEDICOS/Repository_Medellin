<?php

namespace Tests\Feature\UsuariosHc;

use App\Enums\RolDependencia;
use App\Models\Componente;
use App\Models\Dependencia;
use App\Models\UsuarioHc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** DOC-26 (UHC-08): la pantalla de crear y el botón «Nueva ficha». */
class UsuariosHcCrearPantallaTest extends TestCase
{
    use RefreshDatabase;

    private Dependencia $dependencia;

    private Componente $basica;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dependencia = Dependencia::factory()->create();
        $this->basica = Componente::factory()->create(['dependencia_id' => $this->dependencia->id, 'nombre' => 'Básica', 'slug' => 'basica', 'modulos' => ['usuarios_hc']]);
    }

    public function test_doc26_ca05_el_boton_nueva_ficha_sale_con_edicion_y_no_con_lectura(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $lector = $this->usuarioCon(RolDependencia::Lectura, $this->dependencia, $this->basica);

        $this->actingAs($editor)->get(route('usuarios-hc.index'))->assertOk()
            ->assertSee('Nueva ficha')->assertSee(route('usuarios-hc.create'), false);
        $this->actingAs($lector)->get(route('usuarios-hc.index'))->assertOk()
            ->assertDontSee(route('usuarios-hc.create'), false);
    }

    public function test_doc26_ca07_la_pantalla_trae_el_aviso_con_la_url_de_coincidencias(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);

        $this->actingAs($editor)->get(route('usuarios-hc.create'))->assertOk()
            ->assertSee('data-coincidencias-url="'.route('usuarios-hc.coincidencias').'"', false)
            ->assertSee('data-coincidencias', false)
            ->assertSee('aria-live="polite"', false);
    }

    public function test_doc26_ca05_con_sin_documento_el_numero_sale_oculto_y_sin_enviarse(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);

        $html = $this->actingAs($editor)->withSession(['_old_input' => ['tipo_documento' => 'SD', 'numero_documento' => '999']])
            ->get(route('usuarios-hc.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div data-numero-documento class="hidden">/', $html);
        $this->assertMatchesRegularExpression('/<input id="numero_documento"[^>]*disabled/', $html);
        $this->assertStringNotContainsString('value="999"', $html);
    }

    public function test_doc26_ca05_con_otro_tipo_el_numero_se_ve(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);

        $html = $this->actingAs($editor)->get(route('usuarios-hc.create'))->assertOk()->getContent();

        $this->assertStringNotContainsString('<div data-numero-documento class="hidden">', $html);
        $this->assertDoesNotMatchRegularExpression('/<input id="numero_documento"[^>]*disabled/', $html);
    }

    public function test_doc26_ca05_la_pantalla_de_editar_sigue_cargando(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        $ficha = UsuarioHc::factory()->en($this->basica)->create(['primer_nombre' => 'Ana']);

        $this->actingAs($editor)->get(route('usuarios-hc.edit', $ficha))->assertOk()->assertSee('Corregir la ficha de');
    }

    /** QA de UHC-08: con el mismo tipo y número, el guardado se rechaza (CA-06); el aviso no puede decir que igual se puede crear. */
    public function test_doc26_ca07_aviso_con_documento_repetido_dice_que_no_se_puede_crear(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        UsuarioHc::factory()->en($this->basica)->create(['tipo_documento' => 'CC', 'numero_documento' => '555', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Pérez']);
        $datos = ['tipo_documento' => 'CC', 'numero_documento' => '555', 'primer_nombre' => 'Otra', 'primer_apellido' => 'Persona'];

        $this->actingAs($editor)->post(route('usuarios-hc.store'), $datos)->assertSessionHasErrors('numero_documento');
        $this->actingAs($editor)->post(route('usuarios-hc.coincidencias'), $datos)->assertOk()
            ->assertSee('Ana Pérez')
            ->assertSee('no se puede crear otra')
            ->assertDontSee('igual puedes crear la ficha');
    }

    /** Lo mismo con la ficha, comparada sin guiones ni mayúsculas: «f120» choca con «F-120». */
    public function test_doc26_ca07_aviso_con_ficha_repetida_dice_que_no_se_puede_crear(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        UsuarioHc::factory()->en($this->basica)->create(['tipo_documento' => 'CC', 'numero_documento' => '777', 'numero_ficha' => 'F-120', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Pérez']);
        $datos = ['tipo_documento' => 'TI', 'numero_documento' => '888', 'numero_ficha' => 'f120', 'primer_nombre' => 'Otra', 'primer_apellido' => 'Persona'];

        $this->actingAs($editor)->post(route('usuarios-hc.store'), $datos)->assertSessionHasErrors('numero_ficha');
        $this->actingAs($editor)->post(route('usuarios-hc.coincidencias'), $datos)->assertOk()
            ->assertSee('Ana Pérez')
            ->assertSee('no se puede crear otra')
            ->assertDontSee('igual puedes crear la ficha');
    }

    /** El mismo número con otro tipo solo avisa (PA-21): el guardado pasa y el aviso lo dice. */
    public function test_doc26_ca07_mismo_numero_con_otro_tipo_avisa_y_deja_crear(): void
    {
        $editor = $this->usuarioCon(RolDependencia::Edicion, $this->dependencia, $this->basica);
        UsuarioHc::factory()->en($this->basica)->create(['tipo_documento' => 'CC', 'numero_documento' => '555', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Pérez']);
        $datos = ['tipo_documento' => 'TI', 'numero_documento' => '555', 'primer_nombre' => 'Otra', 'primer_apellido' => 'Persona'];

        $this->actingAs($editor)->post(route('usuarios-hc.coincidencias'), $datos)->assertOk()
            ->assertSee('Ana Pérez')
            ->assertSee('igual puedes crear la ficha')
            ->assertDontSee('no se puede crear otra');
        $this->actingAs($editor)->post(route('usuarios-hc.store'), $datos)->assertSessionHasNoErrors();
    }
}
